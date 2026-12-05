<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Middleware\ResolveOrganization;
use App\Licence\Licence;
use App\Licence\ReglagesCentraux;
use App\Livewire\Admin\Licence as Ecran;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Concerns\SigneLicences;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Écran « Licence » : droits (rôle global `admin.license`), mode auto-hébergé, actions revérifiées. */
final class LicenceScreenTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;
    use SigneLicences;

    private const URL = 'https://licences.test/api/v1';

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        // Ces écrans ne testent pas l’assistant : on évite sa redirection initiale.
        (new EtatOnboarding)->ignorer();

        config([
            'kintai.mode' => 'selfhosted',
            'kintai.licence.url' => self::URL,
            'kintai.licence.cle_produit' => '1|lm_test',
            'kintai.licence.cle_publique_b64' => base64_encode($this->clePubliqueLicence()),
        ]);
        // Voir PlanningPageTest : l'organisation est déjà initialisée, on garde l'utilisateur de actingAs.
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    /** @param  array<string, mixed>  $reponses */
    private function serveur(array $reponses): void
    {
        Http::swap(new Factory);
        Http::fake($reponses);
    }

    private function jeton(): string
    {
        return $this->jetonLicence((new Licence(new ReglagesCentraux))->instanceId());
    }

    public function test_le_proprietaire_voit_l_ecran_et_l_etat_gratuit(): void
    {
        $this->actingAs($this->proprietaire());

        $this->get(route('admin.license'))->assertOk()->assertSee(__('licence.etat.gratuite'))->assertSee(__('licence.free_help'));
    }

    public function test_acces_refuse_aux_invites_employes_et_managers_de_magasin(): void
    {
        $this->get(route('admin.license'))->assertRedirect(route('login'));

        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));
        $this->get(route('admin.license'))->assertForbidden();

        // Un manager (rôle Manager par défaut) n'a pas la permission ; avec la permission mais limité à un magasin,
        // l'écran reste fermé : la licence concerne l'organisation entière (rôle global exigé).
        $magasin = Store::factory()->create();
        $gerant = $this->avecDroits(User::factory()->create(), ['admin.license'], $magasin);
        $this->actingAs($gerant);
        $this->get(route('admin.license'))->assertForbidden();
        Livewire::test(Ecran::class)->assertForbidden();
    }

    public function test_les_actions_sont_refusees_sans_le_role_global_meme_si_le_composant_est_appele_directement(): void
    {
        $this->serveur([self::URL.'/*' => Http::response(['valid' => true, 'license_token' => $this->jeton()])]);

        // Un composant monté par un propriétaire puis rejoué par un autre compte reste protégé par les actions.
        $intrus = $this->donnerRole(User::factory()->create(), 'employee');

        foreach (['activer', 'oublier', 'verifier'] as $action) {
            $this->actingAs($this->proprietaire());
            $composant = Livewire::test(Ecran::class)->set('cle', 'CLE-PIRATE');
            $this->actingAs($intrus);

            $composant->call($action)->assertForbidden();
        }

        Http::assertNothingSent();
        $this->assertSame('', (new Licence(new ReglagesCentraux))->cle());
    }

    public function test_l_ecran_n_existe_pas_en_saas_ni_sans_serveur_de_licences(): void
    {
        $this->actingAs($this->proprietaire());

        config(['kintai.mode' => 'saas']);
        $this->get(route('admin.license'))->assertNotFound();
        Livewire::test(Ecran::class)->assertNotFound();

        config(['kintai.mode' => 'selfhosted', 'kintai.licence.url' => '']);
        $this->get(route('admin.license'))->assertNotFound();
    }

    public function test_activer_une_cle_affiche_l_etat_actif_et_les_plafonds(): void
    {
        $this->actingAs($this->proprietaire());
        $this->serveur([self::URL.'/activate' => Http::response(['valid' => true, 'license_token' => $this->jeton()])]);

        Livewire::test(Ecran::class)
            ->set('cle', 'MA-CLE-1234')
            ->call('activer')
            ->assertHasNoErrors()
            ->assertSet('cle', '')
            ->assertSee(__('licence.message_activee'))
            ->assertSee('•••••1234')
            ->assertSee(__('licence.etat.active'))
            ->assertDontSee('MA-CLE-1234');
    }

    public function test_une_activation_refusee_montre_le_motif_sans_changer_l_etat(): void
    {
        $this->actingAs($this->proprietaire());
        $this->serveur([self::URL.'/activate' => Http::response(['valid' => false, 'error' => 'max_activations_reached', 'max_activations' => 1])]);

        Livewire::test(Ecran::class)
            ->set('cle', 'CLE')
            ->call('activer')
            ->assertSee(__('licence.refus.max_activations_reached', ['max' => 1]))
            ->assertSet('erreur', true);

        $this->assertSame('', (new Licence(new ReglagesCentraux))->cle());
    }

    public function test_la_cle_est_obligatoire_et_bornee(): void
    {
        $this->actingAs($this->proprietaire());
        $this->serveur([]);

        Livewire::test(Ecran::class)->set('cle', '')->call('activer')->assertHasErrors(['cle' => 'required']);
        Livewire::test(Ecran::class)->set('cle', str_repeat('A', 65))->call('activer')->assertHasErrors(['cle' => 'max']);

        Http::assertNothingSent();
    }

    public function test_verifier_et_oublier(): void
    {
        $this->actingAs($this->proprietaire());
        $this->serveur([
            self::URL.'/activate' => Http::response(['valid' => true, 'license_token' => $this->jeton()]),
            self::URL.'/validate' => Http::response('', 503),
            self::URL.'/deactivate' => Http::response(['valid' => true, 'freed' => true]),
        ]);

        Livewire::test(Ecran::class)
            ->set('cle', 'CLE-ABCD')->call('activer')
            ->call('verifier')
            ->assertSee(__('licence.message_injoignable'))
            ->assertSee(__('licence.etat.degradee'))
            ->call('oublier')
            ->assertSee(__('licence.message_oubliee'))
            ->assertSee(__('licence.etat.gratuite'));

        $this->assertSame('', (new Licence(new ReglagesCentraux))->cle());
    }

    public function test_verifier_sans_cle_ne_contacte_pas_le_serveur(): void
    {
        $this->actingAs($this->proprietaire());
        $this->serveur([]);

        Livewire::test(Ecran::class)->call('verifier')->assertSee(__('licence.message_aucune_cle'));

        Http::assertNothingSent();
    }

    public function test_les_appels_au_serveur_sont_limites_par_utilisateur(): void
    {
        $utilisateur = $this->proprietaire();
        $this->actingAs($utilisateur);
        RateLimiter::clear('licence-appel:'.$utilisateur->id);
        $this->serveur([self::URL.'/activate' => Http::response(['valid' => false, 'error' => 'license_not_found'])]);

        $composant = Livewire::test(Ecran::class);

        for ($i = 0; $i < 5; $i++) {
            $composant->set('cle', 'X'.$i)->call('activer');
        }

        $composant->set('cle', 'X6')->call('activer')->assertSee(__('licence.message_trop_de_requetes'));
        Http::assertSentCount(5);
    }

    public function test_le_depassement_est_signale_sans_rien_masquer(): void
    {
        $this->actingAs($this->proprietaire());

        // Trois magasins existaient avant la licence : le palier gratuit n'en permet qu'un.
        config(['kintai.licence.url' => '']);
        Store::factory()->count(3)->create();
        config(['kintai.licence.url' => self::URL]);

        Livewire::test(Ecran::class)->assertSee(__('licence.over_limit'));

        $this->assertSame(3, Store::query()->count());
    }
}
