<?php

declare(strict_types=1);

namespace Tests\Feature\Salaires;

use App\Activite\Actions;
use App\Auth\Permissions;
use App\Livewire\Users\Form;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\TauxHoraireType;
use App\Models\User;
use App\Services\Shifts\CoutShift;
use App\Services\Shifts\ShiftWriter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Saisie des taux horaires par type de shift (par employé et par magasin) dans le formulaire utilisateur. */
final class TauxParTypeFormulaireTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $employe;

    private ShiftType $soir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Asia/Tokyo']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B', 'fuseau' => 'Asia/Tokyo']);
        $this->employe = User::factory()->create(['nom' => 'Employé A']);
        $this->employe->stores()->attach([$this->a->id, $this->b->id]);

        $this->soir = ShiftType::factory()->create(['nom' => 'Soir', 'heure_debut' => '17:00', 'heure_fin' => '22:00']);
        $this->soir->magasins()->attach([$this->a->id, $this->b->id]);
    }

    /** Gérant : `salaries.manage` et `users.update` sur un magasin (ou globalement si null). */
    private function gerant(?Store $store): User
    {
        $role = Role::query()->create(['nom' => 'Compta', 'slug' => 'compta']);
        $role->definirPermissions(['salaries.view', 'salaries.manage', 'shifts.view', 'users.view', 'users.update']);

        $user = User::factory()->create();
        RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store?->id]);
        Permissions::flush();

        return $user;
    }

    /** @return Testable<Form> */
    private function saisie(string $magasin, string $type, string $montant, string $jour): Testable
    {
        return Livewire::test(Form::class, ['user' => $this->employe])
            ->set('tt_magasin', $magasin)
            ->set('tt_type', $type)
            ->set('tt_montant', $montant)
            ->set('tt_date', $jour)
            ->call('enregistrerTauxType');
    }

    public function test_une_saisie_valide_ecrit_le_taux_du_type_et_le_journalise(): void
    {
        $gerant = $this->gerant($this->a);
        $this->actingAs($gerant);

        $this->saisie((string) $this->a->id, (string) $this->soir->id, '1500', '2027-05-01')->assertHasNoErrors();

        $ligne = TauxHoraireType::query()->sole();
        $this->assertSame([$this->employe->id, $this->a->id, $this->soir->id, 1500, '2027-05-01', $gerant->id], [
            $ligne->user_id, $ligne->store_id, $ligne->shift_type_id, $ligne->montant, $ligne->getRawOriginal('effectif_du'), $ligne->created_by,
        ]);
        $this->assertSame(0, TauxHoraire::query()->count());
        $this->assertSame(1, ActivityLog::query()->where('action', Actions::TAUX_TYPE_DEFINI)->count());
    }

    public function test_un_taux_zero_est_accepte(): void
    {
        $this->actingAs($this->gerant($this->a));

        $this->saisie((string) $this->a->id, (string) $this->soir->id, '0', '2027-05-01')->assertHasNoErrors();

        $this->assertSame(0, TauxHoraireType::query()->sole()->montant);
    }

    public function test_la_saisie_invalide_donne_une_erreur_de_validation(): void
    {
        $this->actingAs($this->gerant($this->a));
        $a = (string) $this->a->id;
        $type = (string) $this->soir->id;

        $this->saisie($a, $type, '', '2027-05-01')->assertHasErrors(['tt_montant']);
        $this->saisie($a, $type, '-5', '2027-05-01')->assertHasErrors(['tt_montant']);
        $this->saisie($a, $type, 'abc', '2027-05-01')->assertHasErrors(['tt_montant']);
        $this->saisie($a, $type, '12.5', '2027-05-01')->assertHasErrors(['tt_montant']);
        $this->saisie($a, $type, '1500', '')->assertHasErrors(['tt_date']);
        $this->saisie($a, $type, '1500', 'pas-une-date')->assertHasErrors(['tt_date']);
        $this->saisie($a, $type, '1500', '2027-02-31')->assertHasErrors(['tt_date']);
        $this->saisie($a, '', '1500', '2027-05-01')->assertHasErrors(['tt_type']);
        $this->saisie($a, 'abc', '1500', '2027-05-01')->assertHasErrors(['tt_type']);

        $this->assertSame(0, TauxHoraireType::query()->count());
    }

    public function test_un_magasin_hors_perimetre_est_refuse(): void
    {
        $this->actingAs($this->gerant($this->a));

        $this->saisie((string) $this->b->id, (string) $this->soir->id, '1500', '2027-05-01')->assertHasErrors(['tt_magasin']);
        $this->saisie('999999', (string) $this->soir->id, '1500', '2027-05-01')->assertHasErrors(['tt_magasin']);

        $this->assertSame(0, TauxHoraireType::query()->count());
    }

    public function test_sans_salaries_manage_la_section_est_absente_et_l_action_refusee(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->actingAs($manager);

        Livewire::test(Form::class, ['user' => $this->employe])
            ->assertDontSee(__('users.type_rate_title'))
            ->set('tt_magasin', (string) $this->a->id)
            ->set('tt_type', (string) $this->soir->id)
            ->set('tt_montant', '1500')
            ->set('tt_date', '2027-05-01')
            ->call('enregistrerTauxType')
            ->assertForbidden();

        $this->assertSame(0, TauxHoraireType::query()->count());
    }

    public function test_la_section_est_visible_avec_salaries_manage(): void
    {
        $this->actingAs($this->gerant($this->a));

        Livewire::test(Form::class, ['user' => $this->employe])
            ->assertSee(__('users.type_rate_title'))
            ->assertSee('Soir');
    }

    public function test_un_type_d_une_autre_organisation_est_refuse(): void
    {
        $beta = $this->organisation('beta', 'beta.example.test');
        tenancy()->end();
        tenancy()->initialize($beta);
        $etranger = ShiftType::factory()->count(3)->create()->last();
        tenancy()->end();
        tenancy()->initialize($this->alpha);

        $this->actingAs($this->gerant($this->a));

        $this->saisie((string) $this->a->id, (string) $etranger->id, '1500', '2027-05-01')->assertHasErrors(['tt_type']);
        $this->assertSame(0, TauxHoraireType::query()->count());
    }

    public function test_un_type_inactif_ou_non_propose_dans_le_magasin_est_refuse(): void
    {
        $inactif = ShiftType::factory()->create(['actif' => false]);
        $inactif->magasins()->attach($this->a->id);
        $horsMagasin = ShiftType::factory()->create();
        $horsMagasin->magasins()->attach($this->b->id);
        $this->actingAs($this->gerant(null));

        $this->saisie((string) $this->a->id, (string) $inactif->id, '1500', '2027-05-01')->assertHasErrors(['tt_type']);
        $this->saisie((string) $this->a->id, (string) $horsMagasin->id, '1500', '2027-05-01')->assertHasErrors(['tt_type']);
        $this->assertSame(0, TauxHoraireType::query()->count());
    }

    public function test_un_employe_hors_du_magasin_est_refuse(): void
    {
        $this->employe->stores()->detach($this->a->id);
        $this->actingAs($this->gerant(null));

        $this->saisie((string) $this->a->id, (string) $this->soir->id, '1500', '2027-05-01')->assertHasErrors(['tt_type']);
        $this->assertSame(0, TauxHoraireType::query()->count());
    }

    public function test_l_historique_des_taux_par_type_est_affiche(): void
    {
        $this->actingAs($this->gerant($this->a));

        $this->saisie((string) $this->a->id, (string) $this->soir->id, '1500', '2027-05-01')->assertHasNoErrors();
        $this->saisie((string) $this->a->id, (string) $this->soir->id, '1700', '2027-09-01')
            ->assertSee(__('users.type_rate_history_line', ['type' => 'Soir', 'date' => '2027-05-01', 'montant' => 1500]))
            ->assertSee(__('users.type_rate_history_line', ['type' => 'Soir', 'date' => '2027-09-01', 'montant' => 1700]));

        $this->assertSame(2, TauxHoraireType::query()->count());
    }

    public function test_le_taux_saisi_change_le_cout_d_un_shift_de_ce_type(): void
    {
        TauxHoraire::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'montant' => 1000, 'effectif_du' => '2027-01-01']);
        $proprio = $this->donnerRole(User::factory()->create(), 'owner');
        $shift = app(ShiftWriter::class)->create($proprio, [
            'store_id' => $this->a->id,
            'user_id' => $this->employe->id,
            'date' => '2027-06-14',
            'heure_debut' => '17:00',
            'heure_fin' => '19:00',
            'pause_minutes' => 0,
            'shift_type_id' => $this->soir->id,
        ]);
        $this->assertSame(2000, app(CoutShift::class)->pour($shift->fresh()));

        $this->actingAs($this->gerant($this->a));
        $this->saisie((string) $this->a->id, (string) $this->soir->id, '1500', '2027-06-01')->assertHasNoErrors();

        $this->assertSame(3000, app(CoutShift::class)->pour($shift->fresh()));
    }
}
