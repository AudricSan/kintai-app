<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Http\Middleware\ResolveOrganization;
use App\Licence\QuotaDepasse;
use App\Licence\Quotas;
use App\Livewire\Admin\Onboarding;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtapeOnboarding;
use App\Onboarding\Etapes;
use App\Onboarding\Etapes\EtapeMagasin;
use App\Onboarding\Etapes\EtapeOrganisation;
use App\Onboarding\EtatOnboarding;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Étapes Organisation et Magasin de l'assistant : validation, écriture, idempotence, quota et isolation. */
final class EtapesBaseTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        (new EtatOnboarding)->ignorer();
        config(['kintai.mode' => 'selfhosted']);
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($owner);

        return $owner;
    }

    /** Deuxième organisation : le mode auto-hébergé n'en autorise qu'une, on repasse brièvement en SaaS. */
    private function autreOrganisation(): Organization
    {
        config(['kintai.mode' => 'saas']);
        $beta = $this->organisation('beta', 'beta.example.test');
        config(['kintai.mode' => 'selfhosted']);

        return $beta;
    }

    /**
     * @param  array<string, string>  $surcharge
     * @return array<string, mixed>
     */
    private function saisieMagasin(array $surcharge = []): array
    {
        return [...[
            'nom' => 'Boutique Shibuya',
            'code' => 'SHIBU1',
            'fuseau' => 'Asia/Tokyo',
            'devise' => 'jpy',
            'rue' => '1-2-3 Dogenzaka',
            'ville' => 'Tokyo',
            'code_postal' => '150-0043',
            'pays' => 'Japon',
        ], ...$surcharge];
    }

    public function test_les_deux_etapes_sont_enregistrees_dans_l_ordre(): void
    {
        $ids = array_map(static fn (EtapeOnboarding $e): string => $e->id(), Etapes::toutes());

        $this->assertSame(['organisation', 'magasin', 'mail', 'notifications', 'operations'], $ids);
        $this->assertTrue((new EtapeOrganisation)->disponible());
        $this->assertTrue((new EtapeMagasin)->disponible());
    }

    public function test_organisation_nom_vide_refuse_avec_la_cle_d_erreur(): void
    {
        $this->proprietaire();

        $erreurs = (new EtapeOrganisation)->enregistrer(['nom' => '   ']);

        $this->assertSame(['nom' => 'onboarding.error_required'], $erreurs);
        $this->assertSame('Alpha', Organization::query()->findOrFail($this->alpha->id)->nom);
    }

    public function test_organisation_nom_trop_long_ou_email_invalide_refuses(): void
    {
        $this->proprietaire();

        $erreurs = (new EtapeOrganisation)->enregistrer([
            'nom' => str_repeat('a', 101),
            'email_support' => 'pas-un-email',
            'url_publique' => 'ftp://exemple.test',
        ]);

        $this->assertSame(['nom', 'email_support', 'url_publique'], array_keys($erreurs));
    }

    public function test_organisation_ecrit_le_nom_et_les_donnees_normalisees(): void
    {
        $this->proprietaire();
        $etape = new EtapeOrganisation;

        $this->assertSame([], $etape->enregistrer([
            'nom' => '  Acme KK ',
            'email_support' => 'aide@acme.test',
            'url_publique' => 'https://acme.test/fr//',
        ]));

        $org = Organization::query()->findOrFail($this->alpha->id);
        $this->assertSame('Acme KK', $org->nom);
        $this->assertSame('aide@acme.test', $org->email_support);
        $this->assertSame('https://acme.test/fr', $org->url_publique);
        $this->assertSame(
            ['nom' => 'Acme KK', 'email_support' => 'aide@acme.test', 'url_publique' => 'https://acme.test/fr'],
            $etape->donnees(),
        );
        $this->assertSame('Acme KK', $etape->resume());
    }

    public function test_organisation_champs_optionnels_vides_sont_effaces(): void
    {
        $this->proprietaire();
        $etape = new EtapeOrganisation;
        $etape->enregistrer(['nom' => 'Acme', 'email_support' => 'aide@acme.test', 'url_publique' => 'https://acme.test']);

        $this->assertSame([], $etape->enregistrer(['nom' => 'Acme', 'email_support' => '', 'url_publique' => '']));

        $this->assertSame('', $etape->donnees()['email_support']);
        $this->assertSame('', $etape->donnees()['url_publique']);
    }

    public function test_organisation_ignore_un_identifiant_venu_du_client(): void
    {
        $this->proprietaire();
        $beta = $this->autreOrganisation();

        (new EtapeOrganisation)->enregistrer(['nom' => 'Acme', 'id' => $beta->id, 'slug' => 'pirate', 'statut' => 'suspended']);

        $this->assertSame('Beta', Organization::query()->findOrFail($beta->id)->nom);
        $alpha = Organization::query()->findOrFail($this->alpha->id);
        $this->assertSame('Acme', $alpha->nom);
        $this->assertSame('active', $alpha->statut);
    }

    public function test_magasin_nom_vide_refuse_avec_la_cle_d_erreur(): void
    {
        $this->proprietaire();

        $erreurs = (new EtapeMagasin)->enregistrer($this->saisieMagasin(['nom' => '']));

        $this->assertSame(['nom' => 'onboarding.error_required'], $erreurs);
        $this->assertSame(0, Store::query()->count());
    }

    public function test_magasin_fuseau_et_devise_invalides_refuses(): void
    {
        $this->proprietaire();

        $erreurs = (new EtapeMagasin)->enregistrer($this->saisieMagasin(['fuseau' => 'Mars/Olympus', 'devise' => 'EURO']));

        $this->assertSame(['fuseau', 'devise'], array_keys($erreurs));
        $this->assertSame('stores.error_timezone', $erreurs['fuseau']);
        $this->assertSame(0, Store::query()->count());
    }

    public function test_magasin_devise_hors_liste_refusee_et_devises_courantes_acceptees(): void
    {
        $this->proprietaire();

        $erreurs = (new EtapeMagasin)->enregistrer($this->saisieMagasin(['devise' => 'XXX']));
        $this->assertSame(['devise' => 'onboarding.error_currency'], $erreurs);
        $this->assertSame(0, Store::query()->count());

        $this->assertSame([], (new EtapeMagasin)->enregistrer($this->saisieMagasin(['devise' => 'EUR', 'fuseau' => 'Europe/Paris'])));
        $store = Store::query()->firstOrFail();
        $this->assertSame('EUR', $store->devise);
        $this->assertSame('Europe/Paris', $store->fuseau);
    }

    public function test_une_erreur_de_champ_n_est_affichee_qu_une_fois_et_le_champ_est_signale(): void
    {
        $this->proprietaire();

        $html = Livewire::test(Onboarding::class)
            ->set('saisie.nom', '')
            ->call('enregistrer')
            ->html();

        $this->assertSame(1, substr_count($html, __('onboarding.error_required')));
        $this->assertSame(1, substr_count($html, 'role="alert"'));
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('aria-describedby="onb-erreur-nom"', $html);
        $this->assertStringContainsString('id="onb-erreur-nom"', $html);
    }

    public function test_le_magasin_propose_des_listes_de_choix_pour_le_fuseau_et_la_devise(): void
    {
        $this->proprietaire();

        $html = Livewire::test(Onboarding::class)
            ->set('saisie.nom', 'Acme KK')
            ->call('enregistrer')
            ->assertSet('etape', 'magasin')
            ->html();

        $this->assertStringContainsString('<select id="onb-magasin-fuseau"', $html);
        $this->assertStringContainsString('<select id="onb-magasin-devise"', $html);
        $this->assertStringContainsString('<option value="JPY"', $html);
    }

    public function test_magasin_code_propose_depuis_le_nom_sur_six_caracteres(): void
    {
        $this->proprietaire();

        (new EtapeMagasin)->enregistrer($this->saisieMagasin(['nom' => 'Café Ginza Est', 'code' => '']));

        $this->assertSame('CAFEGI', Store::query()->firstOrFail()->code);
    }

    public function test_magasin_code_propose_deja_pris_reste_unique(): void
    {
        $this->proprietaire();
        Store::factory()->create(['code' => 'CAFEGI']);

        (new EtapeMagasin)->enregistrer($this->saisieMagasin(['nom' => 'Café Ginza Est', 'code' => '']));

        $codes = Store::query()->pluck('code')->all();
        $this->assertCount(2, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertLessThanOrEqual(6, strlen($code));
        }
    }

    public function test_magasin_cree_avec_adresse_et_proprietaire_membre(): void
    {
        $owner = $this->proprietaire();

        $this->assertSame([], (new EtapeMagasin)->enregistrer($this->saisieMagasin()));

        $store = Store::query()->firstOrFail();
        $this->assertSame('Boutique Shibuya', $store->nom);
        $this->assertSame('JPY', $store->devise);
        $this->assertSame('Asia/Tokyo', $store->fuseau);
        $this->assertSame('Tokyo', $store->adresse_ville);
        $this->assertSame('150-0043', $store->adresse_code_postal);
        $this->assertTrue(DB::table('store_user')->where('store_id', $store->id)->where('user_id', $owner->id)->where('actif', true)->exists());
    }

    public function test_magasin_cree_une_seule_fois_apres_deux_soumissions(): void
    {
        $this->proprietaire();
        $etape = new EtapeMagasin;

        $this->assertSame([], $etape->enregistrer($this->saisieMagasin()));
        (new EtatOnboarding)->marquer('magasin', EtatOnboarding::FAITE);
        $this->assertSame([], $etape->enregistrer($this->saisieMagasin(['nom' => 'Shibuya Nord'])));

        $this->assertSame(1, Store::query()->count());
        $this->assertSame('Shibuya Nord', Store::query()->firstOrFail()->nom);
        $this->assertSame(1, DB::table('store_user')->count());
        $this->assertSame('Shibuya Nord', $etape->resume());
        $this->assertSame('Shibuya Nord', $etape->donnees()['nom']);
    }

    public function test_magasin_supprime_par_ailleurs_peut_etre_recree(): void
    {
        $this->proprietaire();
        $etape = new EtapeMagasin;
        $etape->enregistrer($this->saisieMagasin());
        Store::query()->firstOrFail()->delete();

        $this->assertSame([], $etape->enregistrer($this->saisieMagasin(['code' => 'SHIBU2'])));

        $this->assertSame(1, Store::query()->count());
        $this->assertSame('SHIBU2', Store::query()->firstOrFail()->code);
    }

    public function test_quota_depasse_renvoie_une_erreur_et_n_ecrit_rien(): void
    {
        $this->proprietaire();
        $this->mock(Quotas::class, function ($mock): void {
            $mock->shouldReceive('exigerCreation')->andThrow(QuotaDepasse::pour(Quotas::MAGASINS, 1));
        });

        $erreurs = (new EtapeMagasin)->enregistrer($this->saisieMagasin());

        $this->assertSame(['quota'], array_keys($erreurs));
        $this->assertSame(0, Store::query()->count());
        $this->assertSame(0, DB::table('store_user')->count());
        $this->assertNull((new EtapeMagasin)->resume());
    }

    public function test_les_donnees_d_une_organisation_sont_absentes_de_l_autre(): void
    {
        $this->proprietaire();
        (new EtapeOrganisation)->enregistrer(['nom' => 'Acme', 'email_support' => 'aide@acme.test']);
        (new EtapeMagasin)->enregistrer($this->saisieMagasin());

        $beta = $this->autreOrganisation();
        tenancy()->end();
        tenancy()->initialize($beta);

        $this->assertSame(0, Store::query()->count());
        $this->assertNull((new EtapeMagasin)->resume());
        $this->assertSame('', (new EtapeMagasin)->donnees()['nom']);
        $this->assertSame('Beta', (new EtapeOrganisation)->resume());
        $this->assertSame('', (new EtapeOrganisation)->donnees()['email_support']);
    }

    public function test_le_composant_parcourt_organisation_puis_magasin_jusqu_au_recapitulatif(): void
    {
        // Seules ces deux étapes : les suivantes ont leurs propres tests.
        Etapes::remplacer([EtapeOrganisation::class, EtapeMagasin::class]);
        $this->proprietaire();

        Livewire::test(Onboarding::class)
            ->assertSet('etape', 'organisation')
            ->assertSee('wire:model="saisie.nom"', false)
            ->set('saisie.nom', '')
            ->call('enregistrer')
            ->assertSet('etape', 'organisation')
            ->assertSet('erreurs', ['nom' => 'onboarding.error_required'])
            ->set('saisie.nom', 'Acme KK')
            ->set('saisie.email_support', 'aide@acme.test')
            ->call('enregistrer')
            ->assertSet('etape', 'magasin')
            ->assertSee('wire:model="saisie.fuseau"', false)
            ->set('saisie.nom', 'Boutique Shibuya')
            ->set('saisie.code', 'SHIBU1')
            ->set('saisie.fuseau', 'Asia/Tokyo')
            ->set('saisie.devise', 'JPY')
            ->call('enregistrer')
            ->assertSet('etape', 'recap')
            ->assertSee('Acme KK')
            ->assertSee('Boutique Shibuya');
        Etapes::remplacer(null);

        $this->assertSame('Acme KK', Organization::query()->findOrFail($this->alpha->id)->nom);
        $this->assertSame(1, Store::query()->count());
        $etat = new EtatOnboarding;
        $this->assertSame(EtatOnboarding::FAITE, $etat->statut('organisation'));
        $this->assertSame(EtatOnboarding::FAITE, $etat->statut('magasin'));
    }
}
