<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppelleApi;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Ressources de l'API : périmètre par magasin, pagination, écriture des shifts, jeton en lecture seule. */
final class ApiRessourcesTest extends TenancyTestCase
{
    use AppelleApi;

    private Store $paris;

    private Store $lyon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerApi();

        $this->dans(function (): void {
            $this->paris = Store::factory()->create(['nom' => 'Paris', 'fuseau' => 'Europe/Paris']);
            $this->lyon = Store::factory()->create(['nom' => 'Lyon', 'fuseau' => 'Europe/Paris']);
        });
    }

    /** Employé affecté au magasin. */
    private function employe(Store $store): User
    {
        return $this->dans(function () use ($store): User {
            $user = User::factory()->create();
            DB::table('store_user')->insert(['store_id' => $store->id, 'user_id' => $user->id, 'actif' => true]);

            return $user;
        });
    }

    private function manager(Store $store): string
    {
        $user = $this->dans(fn () => $this->donnerRole(User::factory()->create(), 'manager', $store));

        return $this->jetonPour($user);
    }

    private function proprietaire(bool $lectureSeule = false): string
    {
        return $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')), $lectureSeule);
    }

    public function test_un_manager_ne_voit_que_son_magasin(): void
    {
        $jeton = $this->manager($this->paris);

        $this->getJson('/api/v1/magasins', $this->entete($jeton))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nom', 'Paris');
        $this->getJson('/api/v1/magasins/'.$this->paris->id, $this->entete($jeton))->assertOk();
        $this->getJson('/api/v1/magasins/'.$this->lyon->id, $this->entete($jeton))->assertNotFound();
    }

    public function test_un_employe_sans_droit_sur_les_magasins_recoit_403(): void
    {
        $user = $this->dans(fn () => $this->donnerRole(User::factory()->create(), 'employee', $this->paris));

        $this->getJson('/api/v1/magasins', $this->entete($this->jetonPour($user)))->assertForbidden();
    }

    public function test_la_pagination_borne_limit_et_renseigne_meta(): void
    {
        $this->dans(fn () => Store::factory()->count(25)->create());
        $jeton = $this->proprietaire();

        $reponse = $this->getJson('/api/v1/magasins', $this->entete($jeton))->assertOk();
        $reponse->assertJsonPath('meta.limit', 20)->assertJsonPath('meta.total', 27)->assertJsonPath('meta.pages', 2)->assertJsonCount(20, 'data');

        $this->getJson('/api/v1/magasins?limit=9999&page=2', $this->entete($jeton))->assertJsonPath('meta.limit', 200)->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/magasins?limit=0', $this->entete($jeton))->assertJsonPath('meta.limit', 1);
        $this->getJson('/api/v1/magasins?limit=abc&page=-3', $this->entete($jeton))->assertJsonPath('meta.limit', 20)->assertJsonPath('meta.page', 1);
    }

    public function test_les_utilisateurs_et_types_de_shift_sont_filtres_par_perimetre(): void
    {
        $dansParis = $this->employe($this->paris);
        $this->employe($this->lyon);
        $this->dans(function (): void {
            $type = ShiftType::factory()->create();
            $type->magasins()->attach($this->lyon->id);
        });
        $jeton = $this->manager($this->paris);

        $reponse = $this->getJson('/api/v1/utilisateurs', $this->entete($jeton))->assertOk();
        $this->assertSame([$dansParis->id], array_column($reponse->json('data'), 'id'));
        $this->getJson('/api/v1/types-de-shift', $this->entete($jeton))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/types-de-shift', $this->entete($this->proprietaire()))->assertJsonCount(1, 'data');
    }

    public function test_creation_modification_suppression_d_un_shift(): void
    {
        $employe = $this->employe($this->paris);
        $jeton = $this->manager($this->paris);

        $id = $this->postJson('/api/v1/shifts', [
            'store_id' => $this->paris->id, 'user_id' => $employe->id, 'date' => '2027-06-14', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
        ], $this->entete($jeton))->assertCreated()->assertJsonPath('data.debut', '09:00')->json('data.id');

        // Chevauchement : refusé par le writer (422).
        $this->postJson('/api/v1/shifts', [
            'store_id' => $this->paris->id, 'user_id' => $employe->id, 'date' => '2027-06-14', 'heure_debut' => '10:00', 'heure_fin' => '12:00',
        ], $this->entete($jeton))->assertUnprocessable();

        $this->patchJson('/api/v1/shifts/'.$id, ['heure_fin' => '18:00'], $this->entete($jeton))
            ->assertOk()->assertJsonPath('data.fin', '18:00')->assertJsonPath('data.debut', '09:00');

        $this->getJson('/api/v1/shifts?du=2027-06-01&au=2027-06-30&store_id='.$this->paris->id, $this->entete($jeton))->assertJsonCount(1, 'data');

        $this->deleteJson('/api/v1/shifts/'.$id, [], $this->entete($jeton))->assertNoContent();
        $this->assertSame(0, $this->dans(fn () => Shift::query()->count()));
    }

    public function test_on_ne_cree_pas_de_shift_dans_un_magasin_hors_perimetre(): void
    {
        $employe = $this->employe($this->lyon);

        $this->postJson('/api/v1/shifts', [
            'store_id' => $this->lyon->id, 'user_id' => $employe->id, 'date' => '2027-06-14', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
        ], $this->entete($this->manager($this->paris)))->assertForbidden();
    }

    public function test_un_shift_d_un_autre_magasin_est_introuvable(): void
    {
        $employe = $this->employe($this->lyon);
        $shift = $this->dans(fn () => Shift::factory()->create(['store_id' => $this->lyon->id, 'user_id' => $employe->id]));
        $jeton = $this->manager($this->paris);

        $this->getJson('/api/v1/shifts/'.$shift->id, $this->entete($jeton))->assertNotFound();
        $this->deleteJson('/api/v1/shifts/'.$shift->id, [], $this->entete($jeton))->assertNotFound();
    }

    public function test_un_jeton_en_lecture_seule_ne_peut_rien_ecrire(): void
    {
        $employe = $this->employe($this->paris);
        $jeton = $this->proprietaire(lectureSeule: true);

        $this->getJson('/api/v1/shifts', $this->entete($jeton))->assertOk();
        $this->postJson('/api/v1/shifts', [
            'store_id' => $this->paris->id, 'user_id' => $employe->id, 'date' => '2027-06-14', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
        ], $this->entete($jeton))->assertForbidden();
        $this->assertSame(0, $this->dans(fn () => Shift::query()->count()));
    }

    public function test_les_disponibilites_d_un_autre_employe_suivent_le_perimetre(): void
    {
        $dansLyon = $this->employe($this->lyon);
        $this->dans(fn () => DB::table('availabilities')->insert([
            'user_id' => $dansLyon->id, 'store_id' => $this->lyon->id, 'jour_semaine' => 1, 'disponible' => false,
        ]));

        $this->getJson('/api/v1/disponibilites?user_id='.$dansLyon->id, $this->entete($this->manager($this->paris)))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/disponibilites?user_id='.$dansLyon->id, $this->entete($this->proprietaire()))->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/disponibilites', $this->entete($this->jetonPour($dansLyon)))->assertJsonCount(1, 'data');
    }

    public function test_les_demandes_inconnues_ou_invisibles_repondent_404(): void
    {
        $jeton = $this->proprietaire();

        $this->getJson('/api/v1/demandes', $this->entete($jeton))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/demandes/999', $this->entete($jeton))->assertNotFound();
        $this->postJson('/api/v1/demandes/999/approuver', [], $this->entete($jeton))->assertNotFound();
    }
}
