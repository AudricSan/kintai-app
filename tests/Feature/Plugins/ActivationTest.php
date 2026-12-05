<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Organization;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use App\Plugins\BundleActivations;
use App\Plugins\BundleActivator;
use App\Plugins\BundleIndisponible;
use App\Plugins\BundleLoader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class ActivationTest extends TenancyTestCase
{
    use ChargeBundles;
    use GereRoles;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->chargerExemple();
    }

    /** @return list<string> */
    private function actifs(Organization $organisation): array
    {
        return $organisation->run(function (): array {
            $this->app->make(BundleActivations::class)->flush();

            return $this->app->make(BundleActivations::class)->actifs();
        });
    }

    public function test_un_bundle_active_sur_alpha_reste_inactif_sur_beta(): void
    {
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->assertSame(['exemple'], $this->actifs($this->alpha));
        $this->assertSame([], $this->actifs($this->beta));
    }

    public function test_desactiver_conserve_la_ligne_mais_retire_le_bundle(): void
    {
        $activateur = $this->app->make(BundleActivator::class);
        $activateur->activer($this->alpha, 'exemple');
        $activateur->desactiver($this->alpha, 'exemple');

        $this->assertSame([], $this->actifs($this->alpha));
        $this->alpha->run(fn () => $this->assertSame(1, DB::table('bundle_activations')->where('actif', false)->count()));
    }

    public function test_activer_deux_fois_ne_cree_pas_de_doublon(): void
    {
        $activateur = $this->app->make(BundleActivator::class);
        $activateur->activer($this->alpha, 'exemple');
        $activateur->activer($this->alpha, 'exemple');

        $this->alpha->run(fn () => $this->assertSame(1, DB::table('bundle_activations')->count()));
    }

    public function test_pas_de_fuite_du_cache_entre_organisations_ni_hors_organisation(): void
    {
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');
        $activations = $this->app->make(BundleActivations::class);

        $this->alpha->run(fn () => $this->assertTrue($activations->estActif('exemple')));
        // Même instance, autre organisation, sans flush : la clé de tenant sépare les mémos.
        $this->beta->run(fn () => $this->assertFalse($activations->estActif('exemple')));
        $this->assertSame([], $activations->actifs());
    }

    public function test_activer_un_bundle_inconnu_ou_en_erreur_est_refuse(): void
    {
        $this->expectException(BundleIndisponible::class);

        $this->app->make(BundleActivator::class)->activer($this->alpha, 'fantome');
    }

    /** Revue ciblée n°3 : activé en base mais non installé ou incompatible, l'accueil connecté répond et un avertissement est journalisé. */
    public function test_une_ligne_active_d_un_bundle_non_installe_ou_incompatible_est_ignoree_avec_avertissement(): void
    {
        $this->autoriser('futur');
        $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('futur', ['noyau_min' => '99.0.0']));
        $this->alpha->run(function (): void {
            foreach (['disparu', 'futur', 'exemple'] as $slug) {
                DB::table('bundle_activations')->insert(['slug' => $slug, 'actif' => true, 'version' => '1.0.0', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->withoutMiddleware(ResolveOrganization::class);
        tenancy()->initialize($this->alpha);
        // Hors sujet ici : on évite la redirection initiale vers l’assistant.
        (new EtatOnboarding)->ignorer();
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');
        $journal = Log::spy();

        // « exemple » est installé et chargé : lui seul reste actif ; les deux autres sont ignorés.
        $this->actingAs($proprietaire)->get('http://alpha.example.test/')->assertOk();

        $journal->shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'disparu'))->once();
        $journal->shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'futur'))->once();
        tenancy()->end();
        $this->assertSame(['exemple'], $this->actifs($this->alpha));
    }

    public function test_les_commandes_activent_et_listent(): void
    {
        $this->artisan('kintai:bundles:activate', ['bundle' => 'exemple', 'organisation' => 'alpha'])->assertExitCode(0);
        $this->assertSame(['exemple'], $this->actifs($this->alpha));

        $this->artisan('kintai:bundles:list')->expectsOutputToContain('exemple')->assertExitCode(0);
        $this->artisan('kintai:bundles:activate', ['bundle' => 'exemple', 'organisation' => 'inconnue'])->assertExitCode(1);
        $this->artisan('kintai:bundles:activate', ['bundle' => 'fantome', 'organisation' => 'alpha'])->assertExitCode(1);

        $this->artisan('kintai:bundles:deactivate', ['bundle' => 'exemple', 'organisation' => 'alpha'])->assertExitCode(0);
        $this->assertSame([], $this->actifs($this->alpha));
    }
}
