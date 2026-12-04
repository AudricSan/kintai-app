<?php

declare(strict_types=1);

namespace Tests\Feature\Salaires;

use App\Activite\Actions;
use App\Livewire\Shifts\Form;
use App\Livewire\Shifts\Index;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\User;
use App\Services\Shifts\AjustementsShift;
use App\Services\Shifts\CoutShift;
use App\Services\Shifts\ShiftWriter;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Saisie de l'ajustement du coût (taux, minutes) dans le formulaire de modification d'un shift. */
final class AjustementShiftFormulaireTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $employe;

    private User $proprio;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Asia/Tokyo']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B', 'fuseau' => 'Asia/Tokyo']);
        $this->employe = User::factory()->create(['nom' => 'Employé A']);
        $this->employe->stores()->attach([$this->a->id, $this->b->id]);
        TauxHoraire::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'montant' => 1000, 'effectif_du' => '2027-01-01']);

        $this->proprio = $this->donnerRole(User::factory()->create(), 'owner');
        $this->shift = $this->creer($this->a);
        $this->actingAs($this->proprio);
    }

    private function creer(Store $store, ?User $employe = null): Shift
    {
        return app(ShiftWriter::class)->create($this->proprio, [
            'store_id' => $store->id,
            'user_id' => ($employe ?? $this->employe)->id,
            'date' => '2027-06-14',
            'heure_debut' => '09:00',
            'heure_fin' => '17:00',
            'pause_minutes' => 60,
        ]);
    }

    private function cout(Shift $shift): ?int
    {
        return app(CoutShift::class)->pour($shift->fresh());
    }

    public function test_la_section_est_absente_a_la_creation(): void
    {
        Livewire::test(Form::class)->assertDontSee('ajustement_taux');
    }

    public function test_taux_seul(): void
    {
        Livewire::test(Form::class, ['shift' => $this->shift])
            ->assertSet('ajustement_taux', '')
            ->assertSee('ajustement_taux')
            ->set('ajustement_taux', '2000')
            ->call('enregistrerAjustement')
            ->assertHasNoErrors();

        $this->assertSame(2000, $this->shift->fresh()->taux_ajuste);
        $this->assertNull($this->shift->fresh()->minutes_ajustees);
        $this->assertSame(14000, $this->cout($this->shift));
        $this->assertSame(1, ActivityLog::query()->where('action', Actions::SHIFT_COUT_AJUSTE)->count());
    }

    public function test_minutes_seules(): void
    {
        Livewire::test(Form::class, ['shift' => $this->shift])
            ->set('ajustement_minutes', '360')
            ->call('enregistrerAjustement')
            ->assertHasNoErrors();

        $this->assertNull($this->shift->fresh()->taux_ajuste);
        $this->assertSame(360, $this->shift->fresh()->minutes_ajustees);
        $this->assertSame(6000, $this->cout($this->shift));
    }

    public function test_les_deux_et_prereglage_a_la_reouverture(): void
    {
        Livewire::test(Form::class, ['shift' => $this->shift])
            ->set('ajustement_taux', '3000')
            ->set('ajustement_minutes', '120')
            ->call('enregistrerAjustement')
            ->assertHasNoErrors();

        $this->assertSame(6000, $this->cout($this->shift));

        Livewire::test(Form::class, ['shift' => $this->shift->fresh()])
            ->assertSet('ajustement_taux', '3000')
            ->assertSet('ajustement_minutes', '120');
    }

    public function test_champs_vides_effacent_l_ajustement(): void
    {
        app(AjustementsShift::class)->definir($this->proprio, $this->shift, 3000, 120);

        Livewire::test(Form::class, ['shift' => $this->shift->fresh()])
            ->set('ajustement_taux', '')
            ->set('ajustement_minutes', '')
            ->call('enregistrerAjustement')
            ->assertHasNoErrors();

        $apres = $this->shift->fresh();
        $this->assertNull($apres->taux_ajuste);
        $this->assertNull($apres->minutes_ajustees);
        $this->assertSame(7000, $this->cout($apres));
    }

    /** @return array<string, array{string, string}> */
    public static function valeursInvalides(): array
    {
        return [
            'texte' => ['ajustement_taux', 'abc'],
            'negatif' => ['ajustement_taux', '-1'],
            'decimal' => ['ajustement_taux', '12.5'],
            'trop grand' => ['ajustement_taux', '99999999999'],
            'minutes texte' => ['ajustement_minutes', 'x'],
            'minutes negatives' => ['ajustement_minutes', '-5'],
            'minutes trop grandes' => ['ajustement_minutes', '1441'],
        ];
    }

    #[DataProvider('valeursInvalides')]
    public function test_validation(string $champ, string $valeur): void
    {
        Livewire::test(Form::class, ['shift' => $this->shift])
            ->set($champ, $valeur)
            ->call('enregistrerAjustement')
            ->assertHasErrors([$champ]);

        $this->assertNull($this->shift->fresh()->taux_ajuste);
        $this->assertNull($this->shift->fresh()->minutes_ajustees);
    }

    public function test_sans_salaries_manage_la_section_est_absente_et_l_action_refusee(): void
    {
        app(AjustementsShift::class)->definir($this->proprio, $this->shift, 3000, 120);
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->actingAs($manager);

        $composant = Livewire::test(Form::class, ['shift' => $this->shift->fresh()])
            ->assertDontSee('ajustement_taux')
            ->assertSet('ajustement_taux', '');

        $composant->set('ajustement_taux', '1')->call('enregistrerAjustement')->assertForbidden();

        $this->assertSame(3000, $this->shift->fresh()->taux_ajuste);
    }

    public function test_magasin_hors_perimetre(): void
    {
        $autreEmploye = User::factory()->create();
        $autreEmploye->stores()->attach($this->b->id);
        $autre = $this->creer($this->b, $autreEmploye);

        // Gérant des shifts partout mais `salaries.manage` seulement sur le magasin A.
        $gerant = $this->donnerRole(User::factory()->create(), 'manager');
        $this->donnerRole($gerant, 'owner', $this->a);
        $this->actingAs($gerant);

        Livewire::test(Form::class, ['shift' => $autre])
            ->assertDontSee('ajustement_taux')
            ->set('ajustement_taux', '1')
            ->call('enregistrerAjustement')
            ->assertForbidden();

        $this->assertNull($autre->fresh()->taux_ajuste);

        Livewire::test(Form::class, ['shift' => $this->shift])->assertSee('ajustement_taux');
    }

    public function test_l_ajustement_est_conserve_apres_modification_du_shift(): void
    {
        app(AjustementsShift::class)->definir($this->proprio, $this->shift, 3000, 120);

        Livewire::test(Form::class, ['shift' => $this->shift->fresh()])
            ->set('heure_fin', '18:00')
            ->set('notes', 'modifié')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $apres = $this->shift->fresh();
        $this->assertSame('modifié', $apres->notes);
        $this->assertSame(3000, $apres->taux_ajuste);
        $this->assertSame(120, $apres->minutes_ajustees);

        app(ShiftWriter::class)->update($this->proprio, $apres, [
            'store_id' => $this->a->id, 'user_id' => $this->employe->id, 'date' => '2027-06-15',
            'heure_debut' => '10:00', 'heure_fin' => '14:00',
        ]);

        $this->assertSame(3000, $this->shift->fresh()->taux_ajuste);
        $this->assertSame(120, $this->shift->fresh()->minutes_ajustees);
    }

    public function test_le_repere_d_ajustement_apparait_dans_la_liste(): void
    {
        $this->actingAs($this->proprio);
        Livewire::test(Index::class)->set('semaine', '2027-06-14')->assertDontSee('(ajusté)');

        app(AjustementsShift::class)->definir($this->proprio, $this->shift, 3000, null);

        Livewire::test(Index::class)->set('semaine', '2027-06-14')->assertSee('(ajusté)');
    }
}
