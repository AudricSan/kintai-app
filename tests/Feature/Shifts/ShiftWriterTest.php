<?php

declare(strict_types=1);

namespace Tests\Feature\Shifts;

use App\Models\Availability;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\ShiftWriter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class ShiftWriterTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $manager;

    private User $employe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B', 'fuseau' => 'Europe/Paris']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->employe = User::factory()->create();
        $this->employe->stores()->attach($this->a->id);
    }

    /**
     * @param  array<string, mixed>  $surcharge
     * @return array<string, mixed>
     */
    private function donnees(array $surcharge = []): array
    {
        return array_merge([
            'store_id' => $this->a->id,
            'user_id' => $this->employe->id,
            'date' => '2027-06-14',
            'heure_debut' => '09:00',
            'heure_fin' => '17:00',
        ], $surcharge);
    }

    private function writer(): ShiftWriter
    {
        // Une instance par appel : lastWarnings() est propre à l'instance.
        return app()->make(ShiftWriter::class);
    }

    private function unShiftEnB(): Shift
    {
        $autre = User::factory()->create();
        $autre->stores()->attach($this->b->id);

        return Shift::factory()->create(['store_id' => $this->b->id, 'user_id' => $autre->id]);
    }

    public function test_un_manager_cree_un_shift(): void
    {
        $shift = $this->writer()->create($this->manager, $this->donnees(['notes' => 'Ouverture']));

        $this->assertTrue($shift->exists);
        $this->assertSame($this->a->id, $shift->store_id);
        $this->assertSame($this->employe->id, $shift->user_id);
        $this->assertSame($this->manager->id, $shift->created_by);
        $this->assertSame('2027-06-14', $shift->date_locale);
        $this->assertSame('2027-06-14 07:00:00', $shift->debutUtc()->format('Y-m-d H:i:s'));
        $this->assertSame(480, $shift->duree_minutes);
        $this->assertSame('Ouverture', $shift->notes);
    }

    public function test_la_duree_nette_deduit_la_pause(): void
    {
        $shift = $this->writer()->create($this->manager, $this->donnees(['pause_minutes' => 30]));

        $this->assertSame(30, $shift->pause_minutes);
        $this->assertSame(450, $shift->duree_minutes);
    }

    public function test_la_pause_par_defaut_vient_du_type_de_shift(): void
    {
        $type = ShiftType::factory()->create(['pause_minutes' => 45]);
        $type->magasins()->attach($this->a->id);

        $shift = $this->writer()->create($this->manager, $this->donnees(['shift_type_id' => $type->id]));

        $this->assertSame(45, $shift->pause_minutes);
        $this->assertSame(435, $shift->duree_minutes);
    }

    public function test_une_pause_plus_longue_que_le_shift_est_refusee(): void
    {
        $this->expectException(ValidationException::class);

        $this->writer()->create($this->manager, $this->donnees(['pause_minutes' => 600]));
    }

    public function test_un_shift_de_nuit_au_passage_a_l_heure_d_ete_dure_7h_et_reste_sur_le_jour_du_debut(): void
    {
        $shift = $this->writer()->create($this->manager, $this->donnees(['date' => '2027-03-27', 'heure_debut' => '22:00', 'heure_fin' => '06:00']));

        $this->assertSame(420, $shift->duree_minutes);
        $this->assertSame('2027-03-27', $shift->date_locale);
        $this->assertSame('2027-03-28 04:00:00', $shift->finUtc()->format('Y-m-d H:i:s'));
    }

    public function test_la_date_locale_suit_le_fuseau_du_magasin(): void
    {
        $tokyo = Store::factory()->create(['fuseau' => 'Asia/Tokyo']);
        $this->employe->stores()->attach($tokyo->id);
        $gerant = $this->donnerRole(User::factory()->create(), 'manager', $tokyo);

        $shift = $this->writer()->create($gerant, $this->donnees(['store_id' => $tokyo->id, 'heure_debut' => '00:30', 'heure_fin' => '06:00']));

        // 00:30 le 14 à Tokyo = 15:30 UTC le 13 : le jour est bien celui du magasin.
        $this->assertSame('2027-06-14', $shift->date_locale);
        $this->assertSame('2027-06-13 15:30:00', $shift->debutUtc()->format('Y-m-d H:i:s'));
    }

    public function test_un_manager_du_magasin_a_ne_peut_pas_ecrire_dans_le_magasin_b(): void
    {
        $this->employe->stores()->attach($this->b->id);

        try {
            $this->writer()->create($this->manager, $this->donnees(['store_id' => $this->b->id]));
            $this->fail('Création accordée dans un magasin hors périmètre.');
        } catch (AuthorizationException) {
            $this->assertSame(0, Shift::query()->count());
        }
    }

    public function test_un_manager_ne_modifie_ni_ne_supprime_un_shift_du_magasin_b(): void
    {
        $shiftB = $this->unShiftEnB();
        $ecrivain = $this->writer();

        try {
            $ecrivain->update($this->manager, $shiftB, $this->donnees(['user_id' => $shiftB->user_id, 'store_id' => $this->b->id, 'notes' => 'piraté']));
            $this->fail('Modification accordée hors périmètre.');
        } catch (AuthorizationException) {
        }

        try {
            $ecrivain->delete($this->manager, $shiftB);
            $this->fail('Suppression accordée hors périmètre.');
        } catch (AuthorizationException) {
        }

        $this->assertNull($shiftB->fresh()?->notes);
        $this->assertNull($shiftB->fresh()?->deleted_at);
    }

    public function test_un_modele_falsifie_en_memoire_ne_contourne_pas_le_controle(): void
    {
        $shiftB = $this->unShiftEnB();
        $falsifie = Shift::query()->findOrFail($shiftB->id);
        // Le modèle prétend appartenir au magasin A : seule la base fait foi.
        $falsifie->store_id = $this->a->id;

        $this->expectException(AuthorizationException::class);

        $this->writer()->delete($this->manager, $falsifie);
    }

    public function test_deplacer_un_shift_vers_un_magasin_hors_perimetre_est_refuse(): void
    {
        $shift = $this->writer()->create($this->manager, $this->donnees());
        $this->employe->stores()->attach($this->b->id);

        $this->expectException(AuthorizationException::class);

        $this->writer()->update($this->manager, $shift, $this->donnees(['store_id' => $this->b->id]));
    }

    public function test_un_employe_sans_shifts_create_est_refuse(): void
    {
        $simple = $this->donnerRole(User::factory()->create(), 'employee', $this->a);

        $this->expectException(AuthorizationException::class);

        $this->writer()->create($simple, $this->donnees());
    }

    public function test_un_type_non_visible_dans_le_magasin_est_refuse(): void
    {
        $type = ShiftType::factory()->create();
        $type->magasins()->attach($this->b->id);

        try {
            $this->writer()->create($this->manager, $this->donnees(['shift_type_id' => $type->id]));
            $this->fail('Type non visible accepté.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shift_type_id', $e->errors());
            $this->assertSame(0, Shift::query()->count());
        }
    }

    public function test_un_type_inactif_est_refuse(): void
    {
        $type = ShiftType::factory()->create(['actif' => false]);
        $type->magasins()->attach($this->a->id);

        $this->expectException(ValidationException::class);

        $this->writer()->create($this->manager, $this->donnees(['shift_type_id' => $type->id]));
    }

    public function test_un_employe_non_affecte_au_magasin_est_refuse(): void
    {
        $etranger = User::factory()->create();
        $etranger->stores()->attach($this->b->id);

        try {
            $this->writer()->create($this->manager, $this->donnees(['user_id' => $etranger->id]));
            $this->fail('Employé non affecté accepté.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('user_id', $e->errors());
        }
    }

    public function test_un_employe_desactive_est_refuse(): void
    {
        $this->employe->forceFill(['actif' => false])->save();

        $this->expectException(ValidationException::class);

        $this->writer()->create($this->manager, $this->donnees());
    }

    public function test_deux_envois_identiques_ne_creent_qu_un_shift(): void
    {
        $this->writer()->create($this->manager, $this->donnees());

        try {
            $this->writer()->create($this->manager, $this->donnees());
            $this->fail('Double envoi accepté.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('chevauchement', $e->errors());
        }

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_deux_shifts_qui_se_touchent_sont_acceptes(): void
    {
        $this->writer()->create($this->manager, $this->donnees(['heure_debut' => '09:00', 'heure_fin' => '13:00']));
        $this->writer()->create($this->manager, $this->donnees(['heure_debut' => '13:00', 'heure_fin' => '17:00']));

        $this->assertSame(2, Shift::query()->count());
    }

    public function test_le_conflit_est_detecte_entre_deux_magasins(): void
    {
        $this->employe->stores()->attach($this->b->id);
        $gerantB = $this->donnerRole(User::factory()->create(), 'manager', $this->b);
        $this->writer()->create($this->manager, $this->donnees());

        $this->expectException(ValidationException::class);

        $this->writer()->create($gerantB, $this->donnees(['store_id' => $this->b->id, 'heure_debut' => '16:00', 'heure_fin' => '20:00']));
    }

    public function test_une_indisponibilite_donne_un_avertissement_sans_bloquer(): void
    {
        // 2027-06-14 est un lundi.
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'jour_semaine' => 1, 'disponible' => false]);

        $ecrivain = $this->writer();
        $shift = $ecrivain->create($this->manager, $this->donnees());

        $this->assertTrue($shift->exists);
        $this->assertSame(['shifts.warning_unavailable'], $ecrivain->lastWarnings());
    }

    public function test_un_avertissement_deja_confirme_n_est_pas_repete(): void
    {
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'jour_semaine' => 1, 'disponible' => false]);

        $ecrivain = $this->writer();
        $ecrivain->create($this->manager, $this->donnees(), forcerDisponibilite: true);

        $this->assertSame([], $ecrivain->lastWarnings());
    }

    public function test_modifier_un_shift_l_ignore_lui_meme_et_refuse_un_vrai_conflit(): void
    {
        $premier = $this->writer()->create($this->manager, $this->donnees(['heure_debut' => '09:00', 'heure_fin' => '13:00']));
        $second = $this->writer()->create($this->manager, $this->donnees(['heure_debut' => '14:00', 'heure_fin' => '18:00']));

        $modifie = $this->writer()->update($this->manager, $premier, $this->donnees(['heure_debut' => '10:00', 'heure_fin' => '13:30']));
        $this->assertSame(210, $modifie->duree_minutes);

        $this->expectException(ValidationException::class);

        $this->writer()->update($this->manager, $second, $this->donnees(['heure_debut' => '13:00', 'heure_fin' => '18:00']));
    }

    public function test_supprimer_un_shift_le_supprime_en_douceur_et_libere_le_creneau(): void
    {
        $shift = $this->writer()->create($this->manager, $this->donnees());

        $this->writer()->delete($this->manager, $shift);

        $this->assertSoftDeleted($shift);
        $this->writer()->create($this->manager, $this->donnees());
        $this->assertSame(1, Shift::query()->count());
    }

    public function test_les_shifts_de_deux_organisations_sont_isoles(): void
    {
        $this->writer()->create($this->manager, $this->donnees());

        $beta = $this->organisation('beta', 'beta.example.test');
        $beta->run(function (): void {
            $this->assertSame(0, Shift::query()->count());
        });

        tenancy()->initialize($this->alpha);
        $this->assertSame(1, Shift::query()->count());
    }
}
