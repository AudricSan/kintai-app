<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Middleware\ResolveOrganization;
use App\Licence\ReglagesCentraux;
use App\Livewire\Admin\MisesAJour as Ecran;
use App\Maj\DemandeMaj;
use App\Maj\Release;
use App\Maj\VerificateurSignature;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Concerns\SigneReleases;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Écran « Mises à jour » : il demande seulement ; droits revérifiés à chaque action ; jamais en SaaS. */
final class MisesAJourScreenTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;
    use SigneReleases;

    private const API = 'https://api.github.com/repos/acme/kintai/releases';

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));

        // Ces écrans ne testent pas l’assistant : on évite sa redirection initiale.

        (new EtatOnboarding)->ignorer();
        config([
            'kintai.mode' => 'selfhosted', 'kintai.version' => '1.0.0',
            'kintai.maj.depot' => 'acme/kintai', 'kintai.maj.url' => '',
        ]);
        $this->app->instance(VerificateurSignature::class, $this->verificateurDeTest());
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    private function publier(string $version = '1.1.0'): void
    {
        Http::swap(new Factory);
        Http::fake([self::API => Http::response([[
            'tag_name' => 'v'.$version, 'draft' => false, 'prerelease' => false, 'body' => 'Corrections diverses',
            'assets' => [
                ['name' => Release::nomArchive($version), 'browser_download_url' => "https://github.com/acme/kintai/releases/download/v{$version}/".Release::nomArchive($version)],
                ['name' => Release::nomSignature($version), 'browser_download_url' => "https://github.com/acme/kintai/releases/download/v{$version}/".Release::nomSignature($version)],
            ],
        ]])]);
    }

    private function demande(): DemandeMaj
    {
        return new DemandeMaj(new ReglagesCentraux);
    }

    public function test_le_proprietaire_voit_les_versions_et_les_notes(): void
    {
        $this->actingAs($this->proprietaire());
        $this->publier();

        Livewire::test(Ecran::class)
            ->call('verifier')
            ->assertSee(__('maj.message_disponible'))
            ->assertSee('1.1.0')
            ->assertSee('Corrections diverses');

        $this->get(route('admin.updates'))->assertOk()->assertSee(__('maj.title'));
    }

    public function test_acces_refuse_aux_invites_employes_et_managers_de_magasin(): void
    {
        $this->get(route('admin.updates'))->assertRedirect(route('login'));

        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));
        $this->get(route('admin.updates'))->assertForbidden();

        $gerant = $this->avecDroits(User::factory()->create(), ['admin.updates'], Store::factory()->create());
        $this->actingAs($gerant);
        $this->get(route('admin.updates'))->assertForbidden();
        Livewire::test(Ecran::class)->assertForbidden();
    }

    public function test_les_actions_sont_refusees_si_le_compte_perd_ses_droits_apres_le_montage(): void
    {
        $this->publier();
        $intrus = $this->donnerRole(User::factory()->create(), 'employee');

        foreach (['verifier', 'demander', 'annuler'] as $action) {
            $this->actingAs($this->proprietaire());
            $composant = Livewire::test(Ecran::class);
            $this->actingAs($intrus);

            $composant->call($action)->assertForbidden();
        }

        $this->assertNull($this->demande()->demande());
        $this->assertNull($this->demande()->verifieeLe());
    }

    public function test_l_ecran_n_existe_pas_en_saas(): void
    {
        $this->actingAs($this->proprietaire());
        config(['kintai.mode' => 'saas']);

        $this->get(route('admin.updates'))->assertNotFound();
        Livewire::test(Ecran::class)->assertNotFound();
    }

    public function test_demander_enregistre_une_demande_sans_rien_appliquer(): void
    {
        $utilisateur = $this->proprietaire();
        $this->actingAs($utilisateur);
        $this->publier();

        Livewire::test(Ecran::class)
            ->call('verifier')
            ->call('demander')
            ->assertSee(__('maj.message_demandee'))
            ->assertSee(__('maj.pending', ['version' => '1.1.0']));

        $demande = $this->demande()->demande();
        $this->assertSame('1.1.0', $demande['version'] ?? null);
        $this->assertSame($utilisateur->id, $demande['par'] ?? null);
        // Aucune requête de téléchargement : l'écran ne fait que demander.
        Http::assertSentCount(1);
    }

    public function test_demander_est_refuse_sans_cle_de_release_sans_version_ou_si_deja_demande(): void
    {
        $this->actingAs($this->proprietaire());
        $this->publier();

        // Rien n'a été détecté.
        Livewire::test(Ecran::class)->call('demander')->assertSee(__('maj.message_rien_a_installer'));

        // Clé publique non embarquée : l'installation depuis l'interface est impossible.
        $this->app->instance(VerificateurSignature::class, new VerificateurSignature(''));
        Livewire::test(Ecran::class)->call('verifier')->call('demander')->assertSee(__('maj.message_cle_absente'));
        $this->assertNull($this->demande()->demande());

        // Déjà demandée.
        $this->app->instance(VerificateurSignature::class, $this->verificateurDeTest());
        Livewire::test(Ecran::class)->call('verifier')->call('demander')->call('demander')->assertSee(__('maj.message_deja_demandee'));
    }

    public function test_annuler_efface_la_demande(): void
    {
        $this->actingAs($this->proprietaire());
        $this->publier();

        Livewire::test(Ecran::class)->call('verifier')->call('demander')->call('annuler')->assertSee(__('maj.message_annulee'));

        $this->assertNull($this->demande()->demande());
    }

    public function test_la_detection_sans_source_ne_fait_aucun_appel_et_est_limitee_par_utilisateur(): void
    {
        $utilisateur = $this->proprietaire();
        $this->actingAs($utilisateur);
        RateLimiter::clear('maj-appel:'.$utilisateur->id);

        config(['kintai.maj.depot' => '']);
        Http::swap(new Factory);
        Http::fake();
        Livewire::test(Ecran::class)->call('verifier')->assertSee(__('maj.message_pas_de_source'));
        Http::assertNothingSent();

        config(['kintai.maj.depot' => 'acme/kintai']);
        $this->publier();
        $composant = Livewire::test(Ecran::class);
        for ($i = 0; $i < 4; $i++) {
            $composant->call('verifier');
        }
        $composant->call('verifier')->assertSee(__('maj.message_trop_de_requetes'));
    }
}
