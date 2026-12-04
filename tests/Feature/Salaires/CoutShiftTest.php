<?php

declare(strict_types=1);

namespace Tests\Feature\Salaires;

use App\Activite\Actions;
use App\Auth\Permissions;
use App\Http\Controllers\PlanningApiController;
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
use App\Services\Shifts\CoutsVisibles;
use App\Services\Shifts\ShiftPresenter;
use App\Services\Shifts\ShiftWriter;
use App\Services\Shifts\TauxHoraires;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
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

    /** @return array<string, mixed> JSON de la grille de planning du magasin pour la semaine du 2027-06-14. */
    private function grille(Store $store): array
    {
        $json = $this->getJson('http://alpha.example.test/planning/api/donnees?magasin='.$store->id.'&debut=2027-06-13&fin=2027-06-20');
        $json->assertOk();

        return $json->json();
    }

    private function proprietaire(): User
    {
        $this->withoutMiddleware(ResolveOrganization::class);

        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    public function test_la_grille_n_expose_aucun_cout_sans_salaries_view(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->withoutMiddleware(ResolveOrganization::class);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager', $this->a));

        $json = $this->getJson('http://alpha.example.test/planning/api/donnees?magasin='.$this->a->id.'&debut=2027-06-13&fin=2027-06-20');

        $json->assertOk();
        $this->assertStringContainsString('"pause_minutes"', (string) $json->getContent());
        $this->assertStringNotContainsString('cout', (string) $json->getContent());
        $this->assertStringNotContainsString('10000', (string) $json->getContent());
    }

    public function test_la_grille_expose_le_cout_avec_salaries_view(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->actingAs($this->proprietaire());

        $shift = $this->grille($this->a)['shifts'][0];

        $this->assertSame(10000, $shift['cout']);
        $this->assertFalse($shift['cout_ajuste']);
        $this->assertSame(app(CoutShift::class)->formater(10000), $shift['cout_libelle']);
    }

    public function test_la_grille_expose_les_totaux_par_jour_et_par_employe_avec_salaries_view(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->shift('2027-06-14', '18:00', '19:00');
        $this->actingAs($this->proprietaire());

        $totaux = $this->grille($this->a)['totaux_cout'];
        $formater = fn (int $m): string => app(CoutShift::class)->formater($m);

        $this->assertSame(11250, $totaux['total']);
        $this->assertSame($formater(11250), $totaux['total_libelle']);
        $this->assertSame(0, $totaux['sans_taux']);
        $this->assertSame(['2027-06-14' => $formater(11250)], $totaux['par_jour']);
    }

    public function test_la_grille_formate_le_cout_dans_la_devise_du_magasin(): void
    {
        $this->b->forceFill(['devise' => 'EUR'])->save();
        $this->taux(1250, '2027-01-01');
        $this->taux(50, '2027-01-01', $this->b);
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->shift('2027-06-14', '18:00', '19:00', 0, $this->b);
        $this->actingAs($this->proprietaire());
        $formater = fn (int $m, string $d): string => app(CoutShift::class)->formater($m, $d);

        $grilleA = $this->grille($this->a);
        $grilleB = $this->grille($this->b);

        $this->assertSame($formater(10000, 'JPY'), $grilleA['shifts'][0]['cout_libelle']);
        $this->assertSame($formater(10000, 'JPY'), $grilleA['totaux_cout']['total_libelle']);
        $this->assertSame([$this->employe->id => $formater(10000, 'JPY')], $grilleA['totaux_cout']['par_employe']);
        $this->assertSame($formater(50, 'EUR'), $grilleB['shifts'][0]['cout_libelle']);
        $this->assertSame(['2027-06-14' => $formater(50, 'EUR')], $grilleB['totaux_cout']['par_jour']);
        $this->assertSame(['EUR' => 50], $grilleB['totaux_cout']['par_devise']);
        $this->assertStringContainsString('EUR', $grilleB['totaux_cout']['total_libelle']);
        $this->assertStringNotContainsString('JPY', $grilleB['totaux_cout']['total_libelle']);
    }

    public function test_les_libelles_de_totaux_concatenent_les_devises_triees_par_code(): void
    {
        $methode = new \ReflectionMethod(PlanningApiController::class, 'totauxCout');
        $totaux = $methode->invoke(app(PlanningApiController::class), [
            'EUR' => ['total' => 50, 'par_jour' => ['2027-06-14' => 50], 'par_employe' => [7 => 50]],
            'JPY' => ['total' => 10000, 'par_jour' => ['2027-06-14' => 10000, '2027-06-15' => 300], 'par_employe' => [7 => 10300]],
        ], 'JPY', 2);
        $formater = fn (int $m, string $d): string => app(CoutShift::class)->formater($m, $d);

        $this->assertSame($formater(50, 'EUR').' + '.$formater(10000, 'JPY'), $totaux['par_jour']['2027-06-14']);
        $this->assertSame($formater(300, 'JPY'), $totaux['par_jour']['2027-06-15']);
        $this->assertSame([7 => $formater(50, 'EUR').' + '.$formater(10300, 'JPY')], $totaux['par_employe']);
        $this->assertSame($formater(50, 'EUR').' + '.$formater(10000, 'JPY'), $totaux['total_libelle']);
        $this->assertNull($totaux['total']);
        $this->assertSame(['EUR' => 50, 'JPY' => 10000], $totaux['par_devise']);
        $this->assertSame(2, $totaux['sans_taux']);
    }

    public function test_formater_prend_une_devise_explicite_et_devise_pour_lit_le_magasin(): void
    {
        $this->b->forceFill(['devise' => 'EUR'])->save();
        $service = app(CoutShift::class);

        $this->assertStringEndsWith(' JPY', $service->formater(1000));
        $this->assertStringEndsWith(' EUR', $service->formater(1000, 'EUR'));
        $this->assertSame('JPY', $service->devisePour($this->shift('2027-06-14', '09:00', '10:00')));
        $this->assertSame('EUR', $service->devisePour($this->shift('2027-06-14', '11:00', '12:00', 0, $this->b)));
    }

    public function test_la_grille_n_expose_aucun_total_sans_salaries_view(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->withoutMiddleware(ResolveOrganization::class);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager', $this->a));

        $this->assertArrayNotHasKey('totaux_cout', $this->grille($this->a));
    }

    public function test_salaries_view_sur_un_autre_magasin_seulement_ne_donne_aucun_cout_dans_la_grille(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->withoutMiddleware(ResolveOrganization::class);
        $user = $this->donnerRole(User::factory()->create(), 'manager');
        $this->donnerRole($user, 'manager', $this->b);
        $role = Role::query()->create(['nom' => 'Compta B', 'slug' => 'compta-b']);
        $role->definirPermissions(['salaries.view']);
        RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $this->b->id]);
        Permissions::flush();
        $this->actingAs($user);

        $shift = $this->grille($this->a)['shifts'][0];

        $this->assertArrayNotHasKey('cout', $shift);
        $this->assertArrayNotHasKey('cout_ajuste', $shift);
        $this->assertArrayNotHasKey('cout_libelle', $shift);
    }

    public function test_un_shift_sans_taux_a_un_cout_null_mais_present(): void
    {
        $this->shift('2027-06-14', '09:00', '17:00');
        $this->actingAs($this->proprietaire());

        $shift = $this->grille($this->a)['shifts'][0];

        $this->assertArrayHasKey('cout', $shift);
        $this->assertNull($shift['cout']);
        $this->assertNull($shift['cout_libelle']);
    }

    public function test_un_shift_ajuste_est_signale_dans_la_grille(): void
    {
        $this->taux(1250, '2027-01-01');
        $shift = $this->shift('2027-06-14', '09:00', '17:00');
        $shift->forceFill(['taux_ajuste' => 2000])->save();
        $this->actingAs($this->proprietaire());

        $json = $this->grille($this->a)['shifts'][0];

        $this->assertSame(16000, $json['cout']);
        $this->assertTrue($json['cout_ajuste']);
    }

    public function test_un_shift_de_nuit_est_chiffre_au_taux_de_son_jour_dans_la_grille(): void
    {
        $this->taux(1000, '2027-01-01');
        $this->taux(2000, '2027-06-15');
        $this->shift('2027-06-14', '22:00', '06:00');
        $this->actingAs($this->proprietaire());

        $this->assertSame(8000, $this->grille($this->a)['shifts'][0]['cout']);
    }

    public function test_la_grille_vide_n_a_aucun_cout(): void
    {
        $this->actingAs($this->proprietaire());

        $this->assertSame([], $this->grille($this->a)['shifts']);
    }

    public function test_le_nombre_de_requetes_de_la_grille_ne_depend_pas_du_nombre_de_shifts(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->shift('2027-06-14', '09:00', '10:00');
        $this->actingAs($this->proprietaire());
        $this->grille($this->a);

        $compter = function (): int {
            $n = 0;
            // Droits relus à chaque mesure : l'aide `shift()` les invalide, la mesure resterait faussée.
            Permissions::flush();
            DB::listen(function () use (&$n): void {
                $n++;
            });
            $this->grille($this->a);

            return $n;
        };

        $avant = $compter();

        foreach (['15', '16', '17', '18', '19'] as $jour) {
            $this->shift('2027-06-'.$jour, '09:00', '10:00');
        }

        $this->assertSame($avant, $compter());
    }

    public function test_le_helper_ignore_les_magasins_non_autorises_et_les_magasins_supprimes(): void
    {
        $this->taux(1250, '2027-01-01');
        $this->taux(1000, '2027-01-01', $this->b);
        $surA = $this->shift('2027-06-14', '22:00', '06:00');
        $surB = $this->shift('2027-06-14', '09:00', '17:00', 0, $this->b);
        $surB->forceFill(['taux_ajuste' => 3000])->save();
        $helper = app(CoutsVisibles::class);

        $this->assertSame([], $helper->pour($this->compta($this->b), []));

        $visibles = $helper->pour($this->compta($this->a), [$surA, $surB]);
        $this->assertSame([$surA->id => ['cout' => 10000, 'ajuste' => false, 'devise' => 'JPY']], $visibles);

        // Magasin supprimé : Shift::store reste lisible (withTrashed), le coût détaillé se calcule.
        $this->b->delete();
        $global = $this->compta(null);
        $tous = $helper->pour($global, [$surA->fresh(), $surB->fresh()]);
        $this->assertSame(24000, $tous[$surB->id]['cout']);
        $this->assertTrue($tous[$surB->id]['ajuste']);
    }

    public function test_le_presentateur_n_expose_jamais_de_cout(): void
    {
        $this->taux(1250, '2027-01-01');
        $shift = $this->shift('2027-06-14', '09:00', '17:00');

        $this->assertStringNotContainsString('cout', json_encode((new ShiftPresenter)->toArray($shift->load(['store', 'employe']), true), JSON_THROW_ON_ERROR));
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
