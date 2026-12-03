<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Tenancy\TenancyTestCase;

/**
 * Comportement ACTUEL (règle documentée dans docs/dev.md) : un snapshot Livewire n'est pas lié à
 * l'organisation, son checksum repose sur l'APP_KEY partagée. Seul garde-fou : Livewire mémorise
 * l'origine (schéma + hôte) dans le snapshot signé et refuse un rejeu depuis un autre hôte (404).
 * Ce n'est pas une liaison à l'organisation : les composants du jalon 2 ne doivent jamais
 * faire confiance à un identifiant hydraté.
 */
final class SnapshotReplayTest extends TenancyTestCase
{
    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->alpha->run(fn () => User::factory()->create(['email' => 'jean@example.test', 'password' => 'mdp-alpha-1']));
        $this->beta->run(fn () => User::factory()->create(['email' => 'paul@example.test', 'password' => 'mdp-beta-1']));
    }

    /** Snapshot du composant de connexion servi par l'organisation A. */
    private function snapshotDeAlpha(): string
    {
        $html = (string) $this->get('http://alpha.example.test/connexion')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $html, $snapshot));

        return html_entity_decode($snapshot[1]);
    }

    /** @return TestResponse<Response> */
    private function rejouer(string $hote, string $snapshot, string $email, string $motDePasse): TestResponse
    {
        return $this->postJson("http://{$hote}/".ltrim(EndpointResolver::updatePath(), '/'), [
            '_token' => 'sans-objet-en-test',
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => ['identifiant' => $email, 'password' => $motDePasse],
                'calls' => [['path' => '', 'method' => 'login', 'params' => []]],
            ]],
        ], ['X-Livewire' => '1']);
    }

    public function test_snapshot_of_organization_a_replayed_on_b_is_rejected_only_by_the_origin_check(): void
    {
        $snapshot = $this->snapshotDeAlpha();

        // Rejeu sur B, avec des identifiants valides de B : refusé par la vérification d'origine de Livewire.
        $this->rejouer('beta.example.test', $snapshot, 'paul@example.test', 'mdp-beta-1')->assertNotFound();
        $this->assertGuest();
    }

    public function test_snapshot_replayed_on_its_own_origin_is_accepted(): void
    {
        $snapshot = $this->snapshotDeAlpha();

        // Contrôle : le même snapshot est valide sur son hôte d'origine (l'échec ci-dessus vient bien de l'hôte).
        $this->assertStringContainsString('redirect', (string) $this->rejouer('alpha.example.test', $snapshot, 'jean@example.test', 'mdp-alpha-1')->assertOk()->getContent());
    }

    public function test_organization_is_traced_in_the_log_context_during_the_request_only(): void
    {
        Route::middleware('web')->get('/_contexte', fn () => (string) Context::get('organization'));

        $this->get('http://alpha.example.test/_contexte')->assertOk()->assertSeeText((string) $this->alpha->getTenantKey());
        $this->assertFalse(Context::has('organization'));
    }
}
