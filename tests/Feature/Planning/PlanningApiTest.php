<?php

declare(strict_types=1);

namespace Tests\Feature\Planning;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Availability;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class PlanningApiTest extends TenancyTestCase
{
    use GereRoles;

    private const HOTE = 'http://alpha.example.test';

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $manager;

    private User $employe;

    private User $employeB;

    private ShiftType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B', 'fuseau' => 'Europe/Paris']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->employe = User::factory()->create(['nom' => 'Employé A']);
        $this->employe->stores()->attach($this->a->id);
        $this->employeB = User::factory()->create(['nom' => 'Employé B']);
        $this->employeB->stores()->attach($this->b->id);

        $this->type = ShiftType::factory()->create(['nom' => 'Matin', 'pause_minutes' => 60, 'couleur' => '#112233']);
        $this->type->magasins()->attach($this->a->id);

        // ResolveOrganization oublie les gardes en fin de requête (actingAs serait perdu) : l'organisation
        // est déjà initialisée ci-dessus (même méthode que PermissionsTest).
        $this->withoutMiddleware(ResolveOrganization::class);
        $this->actingAs($this->manager);
    }

    /**
     * @param  array<string, mixed>  $surcharge
     * @return array<string, mixed>
     */
    private function corps(array $surcharge = []): array
    {
        return $surcharge + [
            'store_id' => $this->a->id,
            'user_id' => $this->employe->id,
            'date' => '2027-03-29',
            'heure_debut' => '09:00',
            'heure_fin' => '17:00',
        ];
    }

    private function shiftExistant(): Shift
    {
        // Lundi 29 mars 2027 : heure d'été en Europe/Paris (UTC+2), 09:00 locale = 07:00 UTC.
        return Shift::factory()->create([
            'store_id' => $this->a->id,
            'user_id' => $this->employe->id,
            'shift_type_id' => $this->type->id,
            'debut_utc' => '2027-03-29 07:00:00',
            'fin_utc' => '2027-03-29 15:00:00',
            'date_locale' => '2027-03-29',
            'pause_minutes' => 30,
            'duree_minutes' => 450,
            'notes' => 'à garder',
        ]);
    }

    // --- Lecture ---

    public function test_les_donnees_sont_bornees_au_magasin_et_en_heures_locales(): void
    {
        $this->shiftExistant();
        Shift::factory()->create(['store_id' => $this->b->id, 'user_id' => $this->employeB->id, 'date_locale' => '2027-03-29']);

        $reponse = $this->getJson(self::HOTE.'/planning/api/donnees?magasin='.$this->a->id.'&debut=2027-03-29&fin=2027-04-04')->assertOk();

        $reponse->assertJsonPath('magasin.id', $this->a->id)
            ->assertJsonPath('magasin.fuseau', 'Europe/Paris')
            ->assertJsonCount(1, 'shifts')
            ->assertJsonPath('shifts.0.date', '2027-03-29')
            ->assertJsonPath('shifts.0.debut', '09:00')
            ->assertJsonPath('shifts.0.fin', '17:00')
            ->assertJsonPath('shifts.0.fin_date', '2027-03-29')
            ->assertJsonPath('shifts.0.employe', 'Employé A')
            ->assertJsonPath('shifts.0.notes', 'à garder')
            ->assertJsonPath('droits.modifier', true)
            ->assertJsonPath('types.0.couleur', '#112233')
            ->assertJsonCount(1, 'employes')
            ->assertJsonCount(1, 'magasins');
    }

    public function test_un_magasin_hors_perimetre_est_refuse(): void
    {
        $this->getJson(self::HOTE.'/planning/api/donnees?magasin='.$this->b->id.'&debut=2027-03-29&fin=2027-04-04')->assertForbidden();
    }

    public function test_une_nuit_commencee_la_veille_de_la_fenetre_est_incluse(): void
    {
        // 14 mars 2027, 22:00 -> 15 mars 06:00 locales (UTC+1) : 21:00 -> 05:00 UTC.
        Shift::factory()->create([
            'store_id' => $this->a->id,
            'user_id' => $this->employe->id,
            'debut_utc' => '2027-03-14 21:00:00',
            'fin_utc' => '2027-03-15 05:00:00',
            'date_locale' => '2027-03-14',
        ]);

        $this->getJson(self::HOTE.'/planning/api/donnees?magasin='.$this->a->id.'&debut=2027-03-15&fin=2027-03-21')
            ->assertOk()
            ->assertJsonCount(1, 'shifts')
            ->assertJsonPath('shifts.0.date', '2027-03-14')
            ->assertJsonPath('shifts.0.debut', '22:00')
            ->assertJsonPath('shifts.0.fin_date', '2027-03-15')
            ->assertJsonPath('shifts.0.fin', '06:00');
    }

    public function test_la_fenetre_est_validee_et_limitee(): void
    {
        $this->getJson(self::HOTE.'/planning/api/donnees?debut=2027-03-29&fin=2027-03-01')->assertUnprocessable();
        $this->getJson(self::HOTE.'/planning/api/donnees?debut=2027-01-01&fin=2027-12-31')->assertUnprocessable();
        $this->getJson(self::HOTE.'/planning/api/donnees?debut=pas-une-date&fin=2027-03-01')->assertUnprocessable();
    }

    public function test_aujourdhui_est_calcule_dans_le_fuseau_du_magasin(): void
    {
        $this->a->update(['fuseau' => 'Pacific/Auckland']);
        $this->travelTo(now()->setDate(2027, 6, 1)->setTime(23, 30)->utc());

        // 23:30 UTC le 1er juin : déjà le 2 juin à Auckland (UTC+12).
        $this->getJson(self::HOTE.'/planning/api/donnees?magasin='.$this->a->id.'&debut=2027-06-01&fin=2027-06-07')
            ->assertJsonPath('magasin.aujourdhui', '2027-06-02');
    }

    public function test_sans_connexion_l_api_repond_401(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson(self::HOTE.'/planning/api/donnees?debut=2027-03-29&fin=2027-04-04')->assertUnauthorized();
    }

    // --- Création ---

    public function test_la_creation_passe_par_le_writer_et_respecte_le_jour_local(): void
    {
        // 00:30 locale le 27 mars 2027 = 23:30 UTC la veille : le jour de référence reste le 27.
        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps(['date' => '2027-03-27', 'heure_debut' => '00:30', 'heure_fin' => '08:30', 'shift_type_id' => $this->type->id]))
            ->assertCreated()
            ->assertJsonPath('shift.date', '2027-03-27')
            ->assertJsonPath('shift.debut', '00:30')
            ->assertJsonPath('shift.pause_minutes', 60)
            ->assertJsonPath('shift.duree_minutes', 420);

        $shift = Shift::query()->firstOrFail();
        $this->assertSame('2027-03-26 23:30:00', $shift->debutUtc()->format('Y-m-d H:i:s'));
        $this->assertSame($this->manager->id, $shift->created_by);
    }

    public function test_une_nuit_a_cheval_sur_minuit_se_cree_et_se_relit(): void
    {
        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps(['date' => '2027-03-30', 'heure_debut' => '22:00', 'heure_fin' => '06:00']))
            ->assertCreated()
            ->assertJsonPath('shift.date', '2027-03-30')
            ->assertJsonPath('shift.fin_date', '2027-03-31')
            ->assertJsonPath('shift.fin', '06:00');
    }

    public function test_la_creation_dans_un_autre_magasin_est_refusee(): void
    {
        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps(['store_id' => $this->b->id, 'user_id' => $this->employeB->id]))->assertForbidden();

        $this->assertSame(0, Shift::query()->count());
    }

    public function test_un_employe_d_un_autre_magasin_ou_un_type_non_propose_est_refuse(): void
    {
        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps(['user_id' => $this->employeB->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['user_id']);

        $typeB = ShiftType::factory()->create();
        $typeB->magasins()->attach($this->b->id);
        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps(['shift_type_id' => $typeB->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['shift_type_id']);

        $this->assertSame(0, Shift::query()->count());
    }

    public function test_un_chevauchement_est_refuse_en_422(): void
    {
        $this->shiftExistant();

        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps(['heure_debut' => '12:00', 'heure_fin' => '20:00']))
            ->assertUnprocessable()->assertJsonValidationErrors(['chevauchement']);

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_une_indisponibilite_demande_confirmation_sans_rien_ecrire(): void
    {
        // 2027-03-29 est un lundi (1).
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'jour_semaine' => 1, 'disponible' => false]);

        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps())
            ->assertStatus(409)
            ->assertJsonPath('confirmation_requise', true)
            ->assertJsonPath('avertissements.0', __('shifts.warning_unavailable'));
        $this->assertSame(0, Shift::query()->count());

        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps(['confirmer' => true]))->assertCreated();
        $this->assertSame(1, Shift::query()->count());
    }

    public function test_un_role_sans_droit_d_ecriture_ne_peut_rien_creer_ni_modifier_ni_supprimer(): void
    {
        $shift = $this->shiftExistant();
        $lecteur = $this->donnerRole(User::factory()->create(), 'employee', $this->a);
        $this->actingAs($lecteur);

        $this->getJson(self::HOTE.'/planning/api/donnees?debut=2027-03-29&fin=2027-04-04')
            ->assertOk()
            ->assertJsonPath('droits.modifier', false)
            // Les notes ne sont exposées qu'à qui peut modifier le shift.
            ->assertJsonPath('shifts.0.notes', null);
        $this->postJson(self::HOTE.'/planning/api/shifts', $this->corps())->assertForbidden();
        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, ['heure_debut' => '10:00', 'heure_fin' => '18:00'])->assertForbidden();
        $this->deleteJson(self::HOTE.'/planning/api/shifts/'.$shift->id)->assertForbidden();

        $this->assertNull($shift->fresh()->deleted_at);
    }

    // --- Déplacement ---

    public function test_deplacer_conserve_le_type_la_pause_et_les_notes(): void
    {
        $shift = $this->shiftExistant();
        $autre = User::factory()->create(['nom' => 'Autre']);
        $autre->stores()->attach($this->a->id);

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, [
            'date' => '2027-03-30', 'heure_debut' => '10:00', 'heure_fin' => '18:00', 'user_id' => $autre->id,
        ])->assertOk()->assertJsonPath('shift.date', '2027-03-30')->assertJsonPath('shift.debut', '10:00');

        $apres = $shift->fresh();
        $this->assertNotNull($apres);
        $this->assertSame($autre->id, $apres->user_id);
        $this->assertSame($this->type->id, $apres->shift_type_id);
        $this->assertSame(30, $apres->pause_minutes);
        $this->assertSame(450, $apres->duree_minutes);
        $this->assertSame('à garder', $apres->notes);
        $this->assertSame($this->a->id, $apres->store_id);
        $this->assertSame('2027-03-30 08:00:00', $apres->debutUtc()->format('Y-m-d H:i:s'));
    }

    public function test_deplacer_seulement_l_heure_conserve_aussi_les_autres_champs(): void
    {
        $shift = $this->shiftExistant();

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, ['heure_debut' => '09:15', 'heure_fin' => '17:15'])->assertOk();

        $apres = $shift->fresh();
        $this->assertSame('à garder', $apres->notes);
        $this->assertSame(30, $apres->pause_minutes);
        $this->assertSame($this->type->id, $apres->shift_type_id);
        $this->assertSame($this->employe->id, $apres->user_id);
    }

    public function test_deplacer_ne_change_jamais_de_magasin(): void
    {
        $shift = $this->shiftExistant();

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, ['store_id' => $this->b->id])->assertUnprocessable();

        $this->assertSame($this->a->id, $shift->fresh()->store_id);
    }

    public function test_deplacer_sur_un_creneau_deja_pris_est_refuse(): void
    {
        $shift = $this->shiftExistant();
        $autre = Shift::factory()->create([
            'store_id' => $this->a->id,
            'user_id' => $this->employe->id,
            'debut_utc' => '2027-03-30 07:00:00',
            'fin_utc' => '2027-03-30 15:00:00',
            'date_locale' => '2027-03-30',
        ]);

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, ['date' => '2027-03-30'])
            ->assertUnprocessable()->assertJsonValidationErrors(['chevauchement']);

        $this->assertSame('2027-03-29', $shift->fresh()->date_locale);
        $this->assertSame('2027-03-30', $autre->fresh()->date_locale);
    }

    public function test_changer_de_jour_vers_une_indisponibilite_demande_confirmation_avant_d_ecrire(): void
    {
        $shift = $this->shiftExistant();
        // Mardi (2) : indisponible.
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'jour_semaine' => 2, 'disponible' => false]);

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, ['date' => '2027-03-30'])
            ->assertStatus(409)->assertJsonPath('confirmation_requise', true);
        $this->assertSame('2027-03-29', $shift->fresh()->date_locale);

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, ['date' => '2027-03-30', 'confirmer' => true])->assertOk();
        $this->assertSame('2027-03-30', $shift->fresh()->date_locale);
    }

    public function test_un_simple_changement_d_heure_ne_redemande_pas_de_confirmation(): void
    {
        $shift = $this->shiftExistant();
        // Lundi (1) : indisponible, mais le shift y est déjà.
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'jour_semaine' => 1, 'disponible' => false]);

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shift->id, ['heure_debut' => '10:00', 'heure_fin' => '18:00'])->assertOk();
    }

    public function test_un_manager_ne_touche_pas_un_shift_d_un_autre_magasin(): void
    {
        $shiftB = Shift::factory()->create(['store_id' => $this->b->id, 'user_id' => $this->employeB->id, 'notes' => 'intact']);

        $this->patchJson(self::HOTE.'/planning/api/shifts/'.$shiftB->id, ['notes' => 'pirate'])->assertNotFound();
        $this->deleteJson(self::HOTE.'/planning/api/shifts/'.$shiftB->id)->assertNotFound();

        $this->assertSame('intact', $shiftB->fresh()->notes);
        $this->assertNull($shiftB->fresh()->deleted_at);
    }

    public function test_un_shift_inexistant_repond_404(): void
    {
        $this->patchJson(self::HOTE.'/planning/api/shifts/9999', ['notes' => 'x'])->assertNotFound();
        $this->deleteJson(self::HOTE.'/planning/api/shifts/9999')->assertNotFound();
    }

    // --- Suppression ---

    public function test_la_suppression_passe_par_le_writer(): void
    {
        $shift = $this->shiftExistant();

        $this->deleteJson(self::HOTE.'/planning/api/shifts/'.$shift->id)->assertNoContent();

        $this->assertSoftDeleted($shift);
    }
}
