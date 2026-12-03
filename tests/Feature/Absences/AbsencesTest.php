<?php

declare(strict_types=1);

namespace Tests\Feature\Absences;

use App\Absences\Absences;
use App\Http\Middleware\ResolveOrganization;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use App\Services\Shifts\AvailabilityChecker;
use App\Services\Shifts\ShiftWriter;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\DemandeTest\Etat;
use Tests\Concerns\ChargeBundleDemandes;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Absences fournies par un bundle actif : agrégation isolée, blocage et avertissement à l'écriture des shifts, planning. */
final class AbsencesTest extends TenancyTestCase
{
    use ChargeBundleDemandes;
    use ChargeBundles;
    use GereRoles;

    private const HOTE = 'http://alpha.example.test';

    private Organization $alpha;

    private Organization $beta;

    private Store $a;

    private User $manager;

    private User $ana;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleDemandes();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'demande-test');
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->ana = $this->employe('Ana');
        $this->bob = $this->employe('Bob');
        $this->actingAs($this->manager);
    }

    private function employe(string $nom): User
    {
        $user = User::factory()->create(['nom' => $nom]);
        $user->stores()->attach($this->a->id);

        return $user;
    }

    /** Ana est absente du mardi 30 au mercredi 31 mars 2027 (inclus). */
    private function absenceDAna(bool $bloquante = true): void
    {
        Etat::$absences[1] = [$this->ana->id, '2027-03-30', '2027-03-31'];
        Etat::$bloquante = $bloquante;
    }

    /** @return array<string, mixed> */
    private function donnees(User $employe, string $date, string $debut = '09:00', string $fin = '17:00'): array
    {
        return ['store_id' => $this->a->id, 'user_id' => $employe->id, 'date' => $date, 'heure_debut' => $debut, 'heure_fin' => $fin];
    }

    private function ecrivain(): ShiftWriter
    {
        return $this->app->make(ShiftWriter::class);
    }

    public function test_l_agregateur_filtre_par_employe_et_par_fenetre(): void
    {
        $this->absenceDAna();
        $absences = $this->app->make(Absences::class);

        $this->assertCount(1, $absences->pour([$this->ana->id, $this->bob->id], '2027-03-29', '2027-04-04'));
        $this->assertSame([], $absences->pour([$this->bob->id], '2027-03-29', '2027-04-04'));
        $this->assertSame([], $absences->pour([$this->ana->id], '2027-04-01', '2027-04-04'));
        $this->assertCount(1, $absences->pour([$this->ana->id], '2027-03-31', '2027-03-31'));
        $this->assertSame([], $absences->pour([], '2027-03-29', '2027-04-04'));
    }

    public function test_sans_le_bundle_actif_aucune_absence(): void
    {
        $this->absenceDAna();

        $this->beta->run(function (): void {
            $this->assertSame([], $this->app->make(Absences::class)->pour([1, 2, 3], '2027-03-01', '2027-04-30'));
        });

        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'demande-test');
        $this->assertSame([], $this->app->make(Absences::class)->pour([$this->ana->id], '2027-03-29', '2027-04-04'));
    }

    public function test_un_fournisseur_en_panne_est_ignore_avec_un_avertissement(): void
    {
        $journal = Log::spy();
        $this->absenceDAna();
        // Une date invalide fait lever le fournisseur de test à la construction de l'absence.
        Etat::$absences[2] = [$this->bob->id, 'pas-une-date', '2027-03-31'];

        $this->assertSame([], $this->app->make(Absences::class)->pour([$this->ana->id, $this->bob->id], '2027-03-29', '2027-04-04'));
        $journal->shouldHaveReceived('warning')->once();
    }

    public function test_un_shift_pendant_une_absence_bloquante_est_refuse(): void
    {
        $this->absenceDAna();

        foreach (['2027-03-30', '2027-03-31'] as $jour) {
            try {
                $this->ecrivain()->create($this->manager, $this->donnees($this->ana, $jour));
                $this->fail("Shift accepté pendant l'absence le {$jour}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('absence', $e->errors());
                $this->assertStringContainsString('Congé', $e->errors()['absence'][0]);
            }
        }

        $this->assertSame(0, Shift::query()->count());
    }

    public function test_les_jours_voisins_et_les_autres_employes_ne_sont_pas_touches(): void
    {
        $this->absenceDAna();

        $this->ecrivain()->create($this->manager, $this->donnees($this->ana, '2027-03-29'));
        $this->ecrivain()->create($this->manager, $this->donnees($this->ana, '2027-04-01'));
        $this->ecrivain()->create($this->manager, $this->donnees($this->bob, '2027-03-30'));

        $this->assertSame(3, Shift::query()->count());
    }

    public function test_une_nuit_qui_deborde_sur_un_jour_d_absence_est_refusee(): void
    {
        $this->absenceDAna();

        // Lundi 29 22:00 -> mardi 30 06:00 : le lundi est libre, mais la nuit touche le mardi.
        $this->expectException(ValidationException::class);
        $this->ecrivain()->create($this->manager, $this->donnees($this->ana, '2027-03-29', '22:00', '06:00'));
    }

    public function test_une_fin_a_minuit_pile_ne_touche_pas_le_lendemain(): void
    {
        $this->absenceDAna();

        $shift = $this->ecrivain()->create($this->manager, $this->donnees($this->ana, '2027-03-29', '16:00', '00:00'));

        $this->assertTrue($shift->exists);
    }

    public function test_deplacer_un_shift_sur_une_absence_est_refuse(): void
    {
        $this->absenceDAna();
        $shift = $this->ecrivain()->create($this->manager, $this->donnees($this->ana, '2027-03-29'));

        $this->expectException(ValidationException::class);
        $this->ecrivain()->update($this->manager, $shift, $this->donnees($this->ana, '2027-03-30'));
    }

    public function test_une_absence_non_bloquante_est_un_avertissement_a_confirmer(): void
    {
        $this->absenceDAna(bloquante: false);

        $this->assertSame(['shifts.warning_absence'], $this->app->make(AvailabilityChecker::class)->warnings($this->ana->id, $this->a->id, '2027-03-30'));
        $this->assertSame([], $this->app->make(AvailabilityChecker::class)->warnings($this->ana->id, $this->a->id, '2027-03-29'));
        $this->assertSame([], $this->app->make(AvailabilityChecker::class)->warnings($this->bob->id, $this->a->id, '2027-03-30'));

        // L'écriture reste possible (information, pas blocage).
        $this->assertTrue($this->ecrivain()->create($this->manager, $this->donnees($this->ana, '2027-03-30'), true)->exists);
    }

    public function test_une_absence_bloquante_n_est_pas_un_avertissement(): void
    {
        $this->absenceDAna();

        $this->assertSame([], $this->app->make(AvailabilityChecker::class)->warnings($this->ana->id, $this->a->id, '2027-03-30'));
    }

    public function test_l_api_du_planning_expose_les_absences_de_la_fenetre(): void
    {
        $this->absenceDAna();
        $this->absenceDAna();
        Etat::$absences[2] = [$this->bob->id, '2027-04-20', '2027-04-21'];

        $this->getJson(self::HOTE.'/planning/api/donnees?magasin='.$this->a->id.'&debut=2027-03-29&fin=2027-04-04')
            ->assertOk()
            ->assertJsonCount(1, 'absences')
            ->assertJsonPath('absences.0.user_id', $this->ana->id)
            ->assertJsonPath('absences.0.debut', '2027-03-30')
            ->assertJsonPath('absences.0.fin', '2027-03-31')
            ->assertJsonPath('absences.0.libelle', 'Congé');
    }

    public function test_l_api_du_planning_refuse_la_creation_pendant_une_absence(): void
    {
        $this->absenceDAna();

        $this->postJson(self::HOTE.'/planning/api/shifts', $this->donnees($this->ana, '2027-03-30'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['absence']);

        $this->postJson(self::HOTE.'/planning/api/shifts', $this->donnees($this->ana, '2027-04-02'))->assertCreated();
    }

    public function test_une_autre_organisation_sans_le_bundle_ne_voit_aucune_absence_et_planifie_librement(): void
    {
        $this->absenceDAna();

        tenancy()->end();
        tenancy()->initialize($this->beta);
        $magasin = Store::factory()->create(['fuseau' => 'Europe/Paris']);
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $magasin);
        $employe = User::factory()->create();
        $employe->stores()->attach($magasin->id);
        $this->actingAs($manager);

        $this->getJson('http://beta.example.test/planning/api/donnees?magasin='.$magasin->id.'&debut=2027-03-29&fin=2027-04-04')
            ->assertOk()
            ->assertJsonCount(0, 'absences');

        $this->postJson('http://beta.example.test/planning/api/shifts', [
            'store_id' => $magasin->id, 'user_id' => $employe->id, 'date' => '2027-03-30', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
        ])->assertCreated();
    }

    public function test_le_calendrier_mensuel_montre_les_absences(): void
    {
        $this->absenceDAna();

        $html = (string) $this->get(self::HOTE.'/planning/mois?date=2027-03-10&magasin='.$this->a->id)->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'Ana : Congé'));
        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html);
    }
}
