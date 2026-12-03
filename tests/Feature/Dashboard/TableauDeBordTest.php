<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Dashboard\TableauDeBord;
use App\Demandes\MoteurDemandes;
use App\Http\Middleware\ResolveOrganization;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Kintai\Bundles\DemandeTest\Etat;
use Tests\Concerns\ChargeBundleDemandes;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Tableau de bord : widgets du noyau filtrés par droits, jour local du magasin, widgets des bundles. */
final class TableauDeBordTest extends TenancyTestCase
{
    use ChargeBundleDemandes;
    use ChargeBundles;
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleDemandes();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'demande-test');
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function aujourdhui(Store $magasin): string
    {
        return CarbonImmutable::now($magasin->fuseau)->format('Y-m-d');
    }

    private function shiftAujourdhui(Store $magasin, User $employe, string $jour, string $debut = '2027-01-01 08:00:00'): Shift
    {
        return Shift::factory()->create([
            'store_id' => $magasin->id, 'user_id' => $employe->id, 'date_locale' => $jour,
            'debut_utc' => $debut, 'fin_utc' => '2027-01-01 16:00:00',
        ]);
    }

    private function affecter(User $user, Store $magasin): User
    {
        DB::table('store_user')->insert(['store_id' => $magasin->id, 'user_id' => $user->id, 'actif' => true]);

        return $user;
    }

    public function test_un_invite_voit_le_lien_de_connexion_et_aucun_widget(): void
    {
        $this->get('/')->assertOk()->assertSee(route('login'), false)->assertDontSee(__('dashboard.shifts_today'));
    }

    public function test_les_shifts_du_jour_suivent_le_perimetre_et_le_fuseau_de_chaque_magasin(): void
    {
        // Deux magasins aux fuseaux opposés : leur « aujourd'hui » diffère.
        $kiritimati = Store::factory()->create(['nom' => 'Kiri', 'fuseau' => 'Pacific/Kiritimati']);
        $pagoPago = Store::factory()->create(['nom' => 'Pago', 'fuseau' => 'Pacific/Pago_Pago']);
        $autre = Store::factory()->create(['nom' => 'Hors perimetre', 'fuseau' => 'Europe/Paris']);
        $employe = User::factory()->create(['nom' => 'Emma']);
        $this->shiftAujourdhui($kiritimati, $employe, $this->aujourdhui($kiritimati));
        $this->shiftAujourdhui($pagoPago, $employe, $this->aujourdhui($pagoPago), '2027-01-01 09:00:00');
        // Un shift sur le jour d'un autre fuseau : pas « aujourd'hui » dans ce magasin.
        $this->shiftAujourdhui($pagoPago, User::factory()->create(['nom' => 'Hier']), CarbonImmutable::now('Pacific/Pago_Pago')->subDay()->format('Y-m-d'), '2027-01-02 08:00:00');
        $this->shiftAujourdhui($autre, User::factory()->create(['nom' => 'Cachée']), $this->aujourdhui($autre));

        $gerant = $this->avecDroits(User::factory()->create(), ['shifts.view'], null);
        $groupes = app(TableauDeBord::class)->shiftsDuJour($gerant);

        $this->assertEqualsCanonicalizing(['Kiri', 'Pago', 'Hors perimetre'], array_column($groupes, 'magasin'));

        $limite = $this->avecDroits(User::factory()->create(), ['shifts.view'], $kiritimati);
        $groupes = app(TableauDeBord::class)->shiftsDuJour($limite);

        $this->assertSame(['Kiri'], array_column($groupes, 'magasin'));
        $this->assertSame('Emma', $groupes[0]['shifts'][0]['employe']);
        $this->assertSame($this->aujourdhui($kiritimati), $groupes[0]['jour']);
    }

    public function test_sans_shifts_view_on_ne_voit_que_les_siens(): void
    {
        $magasin = Store::factory()->create(['fuseau' => 'Europe/Paris']);
        $moi = $this->affecter(User::factory()->create(['nom' => 'Moi']), $magasin);
        $collegue = $this->affecter(User::factory()->create(['nom' => 'Collegue']), $magasin);
        $this->shiftAujourdhui($magasin, $moi, $this->aujourdhui($magasin));
        $this->shiftAujourdhui($magasin, $collegue, $this->aujourdhui($magasin), '2027-01-01 10:00:00');

        $groupes = app(TableauDeBord::class)->shiftsDuJour($moi);

        $this->assertCount(1, $groupes);
        $this->assertSame(['Moi'], array_column($groupes[0]['shifts'], 'employe'));
        $this->assertTrue($groupes[0]['shifts'][0]['moi']);
    }

    public function test_la_page_d_accueil_affiche_les_widgets_du_noyau(): void
    {
        $magasin = Store::factory()->create(['nom' => 'Boutique centre', 'fuseau' => 'Europe/Paris']);
        $employe = $this->affecter(User::factory()->create(['nom' => 'Emma']), $magasin);
        $this->shiftAujourdhui($magasin, $employe, $this->aujourdhui($magasin));
        $this->actingAs($this->donnerRole($employe, 'employee', $magasin));

        $this->get('/')->assertOk()
            ->assertSee(__('dashboard.shifts_today'))
            ->assertSee('Boutique centre')
            ->assertSee('data-widget="shifts-today"', false)
            // Un employé ne traite aucune demande : pas de widget « à traiter ».
            ->assertDontSee('data-widget="requests-pending"', false);
    }

    public function test_les_demandes_a_traiter_n_apparaissent_que_pour_un_approbateur(): void
    {
        $magasin = Store::factory()->create(['nom' => 'Boutique', 'fuseau' => 'Europe/Paris']);
        $employe = $this->avecDroits($this->affecter(User::factory()->create(['nom' => 'Emma']), $magasin), ['demande_test.request'], $magasin);
        $manager = $this->avecDroits(User::factory()->create(['nom' => 'Marc']), ['demande_test.approve'], $magasin);
        $moteur = app(MoteurDemandes::class);
        $demande = $moteur->creer($employe, 'demande-test.conge', $magasin->id, ['debut' => '2027-06-14', 'fin' => '2027-06-16', 'motif' => 'Vacances']);
        $moteur->soumettre($employe, $demande->id);

        $donnees = app(TableauDeBord::class)->demandesATraiter($manager);
        $this->assertSame(1, $donnees['total']);
        $this->assertSame('Emma', $donnees['demandes'][0]['demandeur']);
        $this->assertSame(0, app(TableauDeBord::class)->demandesATraiter($employe)['total']);

        $this->actingAs($manager)->get('/')->assertOk()->assertSee('data-widget="requests-pending"', false)->assertSee('Emma');
    }

    public function test_les_absences_du_jour_viennent_des_bundles_actifs_et_suivent_le_perimetre(): void
    {
        $magasin = Store::factory()->create(['nom' => 'Boutique', 'fuseau' => 'Europe/Paris']);
        $absente = $this->affecter(User::factory()->create(['nom' => 'Ana']), $magasin);
        $jour = $this->aujourdhui($magasin);
        Etat::$absences[1] = [$absente->id, $jour, $jour];
        $gerant = $this->avecDroits(User::factory()->create(), ['shifts.view'], $magasin);

        $absences = app(TableauDeBord::class)->absencesDuJour($gerant);
        $this->assertCount(1, $absences);
        $this->assertSame('Ana', $absences[0]['employe']);

        // Un collègue sans droit de lecture ne voit pas l'absence d'autrui.
        $collegue = $this->affecter(User::factory()->create(['nom' => 'Cam']), $magasin);
        $this->assertSame([], app(TableauDeBord::class)->absencesDuJour($collegue));

        // Bundle désactivé : plus aucune absence.
        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'demande-test');
        tenancy()->initialize($this->alpha);
        $this->assertSame([], app(TableauDeBord::class)->absencesDuJour($gerant));
    }
}
