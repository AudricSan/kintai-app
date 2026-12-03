<?php

declare(strict_types=1);

namespace Tests\Feature\Salaires;

use App\Activite\Actions;
use App\Auth\Permissions;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Shifts\Index;
use App\Livewire\Users\Form;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Shift;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\User;
use App\Services\Shifts\CoutShift;
use App\Services\Shifts\ShiftWriter;
use App\Services\Shifts\TauxHoraires;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class CoutShiftTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $employe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Asia/Tokyo']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B', 'fuseau' => 'Asia/Tokyo']);
        $this->employe = User::factory()->create(['nom' => 'Employé A']);
        $this->employe->stores()->attach([$this->a->id, $this->b->id]);
    }

    /**
     * Rôle « compta » : salaires et droits de lecture, sur un magasin ou globalement.
     *
     * @param  list<string>  $cles
     */
    private function compta(?Store $store, array $cles = ['salaries.view', 'salaries.manage', 'shifts.view', 'users.view', 'users.update']): User
    {
        $role = Role::query()->create(['nom' => 'Compta '.count(Role::all()), 'slug' => 'compta-'.count(Role::all())]);
        $role->definirPermissions($cles);

        $user = User::factory()->create();
        RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store?->id]);
        Permissions::flush();

        return $user;
    }

    private function taux(int $montant, string $jour, ?Store $store = null, ?User $employe = null): void
    {
        TauxHoraire::query()->create(['user_id' => ($employe ?? $this->employe)->id, 'store_id' => ($store ?? $this->a)->id, 'montant' => $montant, 'effectif_du' => $jour]);
    }

    /** Shift créé par ShiftWriter (durée nette réelle), jamais par la fabrique. */
    private function shift(string $date, string $debut, string $fin, int $pause = 0, ?Store $store = null, ?User $employe = null): Shift
    {
        $proprio = $this->donnerRole(User::factory()->create(), 'owner');

        return app(ShiftWriter::class)->create($proprio, [
            'store_id' => ($store ?? $this->a)->id,
            'user_id' => ($employe ?? $this->employe)->id,
            'date' => $date,
            'heure_debut' => $debut,
            'heure_fin' => $fin,
            'pause_minutes' => $pause,
        ]);
    }

    public function test_le_cout_deduit_la_pause_une_seule_fois(): void
    {
        $this->taux(1200, '2027-01-01');

        $shift = $this->shift('2027-06-14', '09:00', '17:00', 60);

        $this->assertSame(420, $shift->duree_minutes);
        $this->assertSame(8400, app(CoutShift::class)->pour($shift));
    }

    public function test_un_shift_de_nuit_passant_minuit_coute_sa_duree_reelle(): void
    {
        $this->taux(1000, '2027-01-01');

        $shift = $this->shift('2027-06-14', '22:00', '06:00');

        $this->assertSame(8000, app(CoutShift::class)->pour($shift));
    }

    public function test_le_changement_de_taux_ne_touche_pas_le_passe(): void
    {
        $this->taux(1000, '2027-01-01');
        $ancien = $this->shift('2027-06-14', '09:00', '17:00');
        $service = app(CoutShift::class);
        $avant = $service->pour($ancien);

        $this->taux(1500, '2027-07-01');
        $dernierJourAncienTaux = $this->shift('2027-06-30', '09:00', '17:00');
        $premierJourNouveauTaux = $this->shift('2027-07-01', '09:00', '17:00');

        $this->assertSame(8000, $avant);
        $this->assertSame($avant, $service->pour($ancien));
        $this->assertSame(8000, $service->pour($dernierJourAncienTaux));
        $this->assertSame(12000, $service->pour($premierJourNouveauTaux));
    }

    public function test_un_shift_de_nuit_prend_le_taux_de_son_jour_de_debut(): void
    {
        $this->taux(1000, '2027-01-01');
        $this->taux(2000, '2027-07-01');

        $shift = $this->shift('2027-06-30', '22:00', '06:00');

        $this->assertSame(8000, app(CoutShift::class)->pour($shift));
    }

    public function test_arrondi_au_demi_vers_le_haut_en_entiers(): void
    {
        $this->assertSame(501, CoutShift::calculer(1001, 30));
        $this->assertSame(500, CoutShift::calculer(1000, 30));
        $this->assertSame(17, CoutShift::calculer(1000, 1));
        $this->assertSame(0, CoutShift::calculer(0, 480));
    }

    public function test_sans_taux_le_cout_est_inconnu_et_hors_total(): void
    {
        $this->taux(1000, '2027-01-01');
        $autre = User::factory()->create();
        $autre->stores()->attach($this->a->id);

        $avecTaux = $this->shift('2027-06-14', '09:00', '10:00');
        $sansTaux = $this->shift('2027-06-14', '12:00', '13:00', 0, null, $autre);
        $resume = app(CoutShift::class)->resume([$avecTaux, $sansTaux]);

        $this->assertNull($resume['couts'][$sansTaux->id]);
        $this->assertSame(1000, $resume['total']);
        $this->assertSame(1, $resume['sans_taux']);
        $this->assertSame([$this->employe->id => 1000], $resume['par_employe']);
    }

    public function test_le_taux_est_propre_au_magasin(): void
    {
        $this->taux(1000, '2027-01-01', $this->a);

        $this->assertNull(app(CoutShift::class)->pour($this->shift('2027-06-14', '09:00', '10:00', 0, $this->b)));
    }

    public function test_la_liste_affiche_les_couts_avec_salaries_view(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->actingAs($this->compta($this->a));

        Livewire::test(Index::class)->set('semaine', '2027-06-14')
            ->assertSee(app(CoutShift::class)->formater(10000))
            ->assertSee('Magasin A');
    }

    public function test_aucun_montant_sans_salaries_view(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');

        foreach ([$this->donnerRole(User::factory()->create(), 'manager', $this->a), $this->donnerRole(User::factory()->create(), 'employee', $this->a)] as $user) {
            $this->actingAs($user);
            Livewire::test(Index::class)->set('semaine', '2027-06-14')
                ->assertSee('Employé A')
                ->assertDontSee(app(CoutShift::class)->formater(10000))
                ->assertDontSee('JPY');
        }
    }

    public function test_salaries_view_sur_un_autre_magasin_ne_montre_rien(): void
    {
        $this->taux(1250, '2027-01-01', $this->b);
        $this->shift('2027-06-14', '09:00', '17:00', 0, $this->b);
        $this->actingAs($this->compta($this->a, ['salaries.view', 'shifts.view']));

        Livewire::test(Index::class)->set('magasin', (string) $this->b->id)->set('semaine', '2027-06-14')->assertDontSee('JPY');
    }

    public function test_le_json_de_la_grille_et_l_api_n_exposent_aucun_cout(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->withoutMiddleware(ResolveOrganization::class);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));

        $json = $this->getJson('http://alpha.example.test/planning/api/donnees?magasin='.$this->a->id.'&debut=2027-06-13&fin=2027-06-20');

        $json->assertOk();
        $this->assertStringContainsString('"pause_minutes"', (string) $json->getContent());
        $this->assertStringNotContainsString('cout', (string) $json->getContent());
        $this->assertStringNotContainsString('10000', (string) $json->getContent());
    }

    public function test_le_formulaire_fixe_un_taux_avec_salaries_manage(): void
    {
        $gerant = $this->compta($this->a);
        $this->donnerRole($gerant, 'manager', $this->a);
        $this->actingAs($gerant);

        Livewire::test(Form::class, ['user' => $this->employe])
            ->set('magasins', [(string) $this->a->id])
            ->set('taux.'.$this->a->id, '1300')
            ->set('taux_date.'.$this->a->id, '2027-05-01')
            ->call('enregistrer')->assertHasNoErrors();

        $this->assertSame(1300, app(CoutShift::class)->tauxAu($this->employe->id, $this->a->id, '2027-05-01'));
        $this->assertNull(app(CoutShift::class)->tauxAu($this->employe->id, $this->a->id, '2027-04-30'));
    }

    public function test_un_changement_de_taux_ajoute_une_ligne_d_historique(): void
    {
        $this->taux(1000, '2026-01-01');
        $gerant = $this->compta($this->a);
        $this->donnerRole($gerant, 'manager', $this->a);
        $this->actingAs($gerant);

        Livewire::test(Form::class, ['user' => $this->employe])
            ->assertSet('taux.'.$this->a->id, '1000')
            ->set('magasins', [(string) $this->a->id])
            ->set('taux.'.$this->a->id, '1100')
            ->set('taux_date.'.$this->a->id, '2027-08-01')
            ->call('enregistrer')->assertHasNoErrors();

        $this->assertSame(2, TauxHoraire::query()->count());
        $this->assertSame(1000, app(CoutShift::class)->tauxAu($this->employe->id, $this->a->id, '2027-07-31'));
    }

    public function test_sans_salaries_manage_le_champ_est_absent_et_une_saisie_forcee_est_ignoree(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->actingAs($manager);

        Livewire::test(Form::class, ['user' => $this->employe])
            ->assertDontSee(__('users.hourly_rate'))
            ->set('magasins', [(string) $this->a->id])
            ->set('taux.'.$this->a->id, '9999')
            ->call('enregistrer');

        $this->assertSame(0, TauxHoraire::query()->count());
    }

    public function test_salaries_manage_limite_a_un_magasin_n_ecrit_pas_dans_l_autre(): void
    {
        $gerant = $this->compta($this->a);
        $this->donnerRole($gerant, 'manager');
        $this->actingAs($gerant);

        Livewire::test(Form::class, ['user' => $this->employe])
            ->set('magasins', [(string) $this->a->id, (string) $this->b->id])
            ->set('taux.'.$this->a->id, '1000')
            ->set('taux.'.$this->b->id, '5000')
            ->call('enregistrer')->assertHasNoErrors();

        $this->assertSame(1000, app(CoutShift::class)->tauxAu($this->employe->id, $this->a->id, '2099-01-01'));
        $this->assertNull(app(CoutShift::class)->tauxAu($this->employe->id, $this->b->id, '2099-01-01'));
    }

    public function test_un_changement_de_taux_est_journalise_sans_nom(): void
    {
        $compta = $this->compta($this->a);

        app(TauxHoraires::class)->definir($compta, $this->employe, $this->a, 1200, '2027-06-01');
        // Même taux déjà applicable : aucune écriture, aucune ligne de journal.
        app(TauxHoraires::class)->definir($compta, $this->employe, $this->a, 1200, '2027-07-01');

        $ligne = ActivityLog::query()->where('action', Actions::TAUX_HORAIRE_DEFINI)->sole();
        $this->assertSame([$compta->id, $this->a->id, $this->employe->id], [$ligne->user_id, $ligne->store_id, $ligne->sujet_id]);
        $this->assertSame(['magasin' => $this->a->id, 'effectif_du' => '2027-06-01', 'montant' => 1200], $ligne->meta);
        $this->assertStringNotContainsString('Employé A', json_encode($ligne->getAttributes(), JSON_UNESCAPED_UNICODE));
    }

    public function test_sans_salaries_manage_le_taux_n_est_pas_journalise(): void
    {
        $lecteur = $this->compta($this->a, ['salaries.view']);

        try {
            app(TauxHoraires::class)->definir($lecteur, $this->employe, $this->a, 1200, '2027-06-01');
            $this->fail('Refus attendu.');
        } catch (AuthorizationException) {
            $this->assertSame(0, ActivityLog::query()->count());
        }
    }

    public function test_isolation_entre_organisations(): void
    {
        $this->taux(1000, '2027-01-01');
        $this->assertSame(1, TauxHoraire::query()->count());

        $beta = $this->organisation('beta', 'beta.example.test');
        tenancy()->end();
        tenancy()->initialize($beta);

        $this->assertSame(0, TauxHoraire::query()->count());
    }
}
