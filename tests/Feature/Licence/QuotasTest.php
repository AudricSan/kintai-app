<?php

declare(strict_types=1);

namespace Tests\Feature\Licence;

use App\Licence\Licence;
use App\Licence\QuotaDepasse;
use App\Licence\Quotas;
use App\Licence\ReglagesCentraux;
use App\Livewire\Stores\Form as StoresForm;
use App\Livewire\Users\Form as UsersForm;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Concerns\SigneLicences;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Plafonds de la licence : on refuse de créer, jamais de bloquer ni de supprimer l'existant. */
final class QuotasTest extends TenancyTestCase
{
    use ChargeBundles;
    use GereRoles;
    use SigneLicences;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->chargerExemple();
    }

    /** Auto-hébergé avec un serveur de licences : palier gratuit tant qu'aucune licence n'est installée. */
    private function licenceActive(): void
    {
        config([
            'kintai.mode' => 'selfhosted',
            'kintai.licence.url' => 'https://licences.test/api/v1',
            'kintai.licence.cle_publique_b64' => base64_encode($this->clePubliqueLicence()),
        ]);
    }

    /** @param  array<string, mixed>  $limites */
    private function installerLicence(array $limites): void
    {
        $licence = new Licence(new ReglagesCentraux);
        (new ReglagesCentraux)->definirPlusieurs([
            'licence.cle' => 'CLE',
            'licence.jeton' => $this->jetonLicence($licence->instanceId(), ['limits' => $limites]),
        ]);
    }

    private function magasin(string $code): Store
    {
        return Store::query()->create(['nom' => $code, 'code' => $code, 'fuseau' => 'Europe/Paris', 'devise' => 'EUR', 'semaine_debut' => 1, 'actif' => true]);
    }

    public function test_sans_licence_applicable_rien_n_est_plafonne(): void
    {
        // Mode saas du banc d'essai : la licence est sans objet.
        foreach (['A', 'B', 'C'] as $code) {
            $this->magasin($code);
        }

        $this->assertSame(3, Store::query()->count());

        // Auto-hébergé sans serveur de licences configuré : pas de plafond non plus.
        config(['kintai.mode' => 'selfhosted']);
        $this->magasin('D');
        $this->assertSame(4, Store::query()->count());
    }

    public function test_le_palier_gratuit_refuse_le_magasin_en_trop(): void
    {
        $this->licenceActive();
        $this->magasin('A');

        try {
            $this->magasin('B');
            $this->fail('Le plafond de magasins aurait dû refuser la création.');
        } catch (QuotaDepasse $e) {
            $this->assertStringContainsString('1', $e->getMessage());
        }

        $this->assertSame(1, Store::query()->count());
    }

    public function test_une_licence_valide_releve_le_plafond(): void
    {
        $this->licenceActive();
        $this->installerLicence(['max_stores' => 2, 'max_employees' => null, 'bundles' => '*']);

        $this->magasin('A');
        $this->magasin('B');

        $this->expectException(QuotaDepasse::class);
        $this->magasin('C');
    }

    public function test_le_depassement_ne_bloque_que_les_creations(): void
    {
        // 3 magasins existent (avant licence), puis on repasse au palier gratuit (1 magasin).
        foreach (['A', 'B', 'C'] as $code) {
            $this->magasin($code);
        }
        $this->licenceActive();

        $quotas = $this->app->make(Quotas::class);
        $this->assertTrue($quotas->depasse(Quotas::MAGASINS));
        $this->assertSame(3, $quotas->utilise(Quotas::MAGASINS));

        // L'existant reste lisible et modifiable, et peut même être supprimé : seule la création est refusée.
        $a = Store::query()->where('code', 'A')->firstOrFail();
        $a->update(['nom' => 'Renommé']);
        $this->assertSame('Renommé', $a->fresh()?->nom);
        $this->assertSame(3, Store::query()->count());
        $a->delete();
        $this->assertSame(2, Store::query()->count());

        $this->expectException(QuotaDepasse::class);
        $this->magasin('D');
    }

    public function test_seuls_les_utilisateurs_actifs_comptent(): void
    {
        $this->licenceActive();
        $this->installerLicence(['max_employees' => 2]);

        $premier = User::factory()->create();
        User::factory()->create();

        try {
            User::factory()->create();
            $this->fail('Le plafond d\'utilisateurs aurait dû refuser la création.');
        } catch (QuotaDepasse) {
            // attendu
        }

        // Désactiver un compte libère une place ; le compte désactivé reste en base.
        $premier->update(['actif' => false]);
        User::factory()->create();

        $this->assertSame(3, User::query()->count());
    }

    public function test_le_formulaire_de_magasin_affiche_le_refus_au_lieu_d_une_erreur(): void
    {
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($proprietaire);
        $this->licenceActive();
        $this->magasin('A');

        Livewire::test(StoresForm::class)
            ->set('nom', 'Lyon')->set('code', 'LYO01')->set('fuseau', 'Europe/Paris')
            ->call('enregistrer')
            ->assertHasErrors(['quota'])
            ->assertNoRedirect();

        $this->assertSame(1, Store::query()->count());
    }

    public function test_le_formulaire_d_utilisateur_affiche_le_refus_au_lieu_d_une_erreur(): void
    {
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($proprietaire);
        $this->licenceActive();
        $this->installerLicence(['max_employees' => 1]);

        Livewire::test(UsersForm::class)
            ->set('nom', 'Nouvel Employé')->set('email', 'nouveau@example.test')
            ->call('enregistrer')
            ->assertHasErrors(['enregistrement'])
            ->assertNoRedirect();

        $this->assertSame(1, User::query()->count());
    }

    /** Simule des bundles déjà actifs (le quota compte les lignes d'activation). */
    private function activerFictifs(int $nombre): void
    {
        $this->alpha->run(function () use ($nombre): void {
            for ($i = 1; $i <= $nombre; $i++) {
                DB::table('bundle_activations')->insert(['slug' => 'fictif-'.$i, 'actif' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    private function actifs(): int
    {
        return $this->alpha->run(fn (): int => DB::table('bundle_activations')->where('actif', true)->count());
    }

    public function test_le_palier_gratuit_donne_15_utilisateurs_et_5_bundles(): void
    {
        $this->licenceActive();
        $quotas = $this->app->make(Quotas::class);

        $this->assertSame(15, $quotas->limite(Quotas::UTILISATEURS));
        $this->assertSame(5, $quotas->limiteBundles());
    }

    public function test_le_palier_gratuit_autorise_5_bundles_au_choix(): void
    {
        $this->licenceActive();
        $this->activerFictifs(4);

        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->assertSame(5, $this->actifs());
    }

    public function test_le_6e_bundle_est_refuse_en_gratuit_sans_toucher_aux_autres(): void
    {
        $this->licenceActive();
        $this->activerFictifs(5);

        try {
            $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');
            $this->fail('Le plafond de 5 bundles actifs est atteint.');
        } catch (QuotaDepasse $e) {
            $this->assertStringContainsString('5', $e->getMessage());
        }

        $this->assertSame(5, $this->actifs());
    }

    public function test_les_bundles_actifs_sont_conserves_apres_retour_au_gratuit(): void
    {
        $this->licenceActive();
        $this->installerLicence(['bundles' => '*']);
        $activateur = $this->app->make(BundleActivator::class);
        $this->activerFictifs(6);
        $activateur->activer($this->alpha, 'exemple');

        (new ReglagesCentraux)->oublier('licence.cle');
        $activateur->activer($this->alpha, 'exemple'); // idempotent : pas refusé

        $this->assertSame(7, $this->actifs());
        $this->assertTrue($this->app->make(Quotas::class)->bundlesDepasses());

        $activateur->desactiver($this->alpha, 'exemple');
        $this->expectException(QuotaDepasse::class);
        $activateur->activer($this->alpha, 'exemple');
    }

    public function test_une_licence_payante_sans_plafond_de_bundles_reste_inchangee(): void
    {
        $this->licenceActive();
        $this->installerLicence(['bundles' => '*']);
        $this->activerFictifs(8);

        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->assertNull($this->app->make(Quotas::class)->limiteBundles());
        $this->assertSame(9, $this->actifs());
    }

    public function test_une_liste_blanche_gratuite_refuse_un_slug_hors_liste(): void
    {
        $this->licenceActive();
        config(['kintai.licence.gratuit.bundles' => ['autre']]);

        try {
            $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');
            $this->fail('Le slug est hors de la liste blanche.');
        } catch (QuotaDepasse $e) {
            $this->assertStringContainsString('exemple', $e->getMessage());
        }

        $this->assertSame(0, $this->actifs());
    }

    public function test_un_bundle_accorde_s_active_et_reste_actif_apres_la_perte_de_la_licence(): void
    {
        $this->licenceActive();
        $this->installerLicence(['bundles' => ['exemple']]);
        $activateur = $this->app->make(BundleActivator::class);
        $activateur->activer($this->alpha, 'exemple');

        // La licence n'accorde plus rien : le bundle déjà actif continue de tourner (pas de blocage) ;
        // une réactivation idempotente n'est pas refusée non plus.
        config(['kintai.licence.gratuit.bundles' => ['autre']]);
        (new ReglagesCentraux)->oublier('licence.cle');
        $activateur->activer($this->alpha, 'exemple');

        $this->assertSame(1, $this->actifs());

        // Mais après désactivation, la liste blanche du gratuit le refuse.
        $activateur->desactiver($this->alpha, 'exemple');
        $this->expectException(QuotaDepasse::class);
        $activateur->activer($this->alpha, 'exemple');
    }
}
