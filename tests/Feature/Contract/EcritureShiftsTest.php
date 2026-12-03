<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Kintai\Contract\Evenements\ShiftEnregistre;
use Kintai\Contract\Shifts\EcritureRefusee;
use Kintai\Contract\Shifts\EcritureShifts;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Service d'écriture de shifts du contrat : délègue à ShiftWriter (droits, chevauchement, journal, événement). */
final class EcritureShiftsTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private User $manager;

    private User $employe;

    private User $autre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->a = Store::factory()->create(['fuseau' => 'Europe/Paris']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->employe = User::factory()->create();
        $this->employe->stores()->attach($this->a->id);
        $this->autre = User::factory()->create();
        $this->autre->stores()->attach($this->a->id);
    }

    private function service(): EcritureShifts
    {
        return $this->app->make(EcritureShifts::class);
    }

    /**
     * @param  array<string, mixed>  $surcharge
     * @return array<string, mixed>
     */
    private function donnees(array $surcharge = []): array
    {
        return [...[
            'store_id' => $this->a->id, 'user_id' => $this->employe->id, 'date' => '2027-06-14',
            'heure_debut' => '09:00', 'heure_fin' => '17:00', 'pause_minutes' => 30, 'notes' => 'Caisse',
        ], ...$surcharge];
    }

    public function test_creer_ecrit_le_shift_journalise_et_emet_l_evenement(): void
    {
        $vus = [];
        Event::listen(ShiftEnregistre::class, function (ShiftEnregistre $e) use (&$vus): void {
            $vus[] = [$e->shiftId, $e->creation];
        });

        $id = $this->service()->creer($this->manager->id, $this->donnees());

        $shift = Shift::query()->findOrFail($id);
        $this->assertSame($this->employe->id, $shift->user_id);
        $this->assertSame(450, $shift->duree_minutes);
        $this->assertSame($this->manager->id, $shift->created_by);
        $this->assertSame([[$id, true]], $vus);
        $this->assertSame(1, ActivityLog::query()->where('action', 'shift.created')->count());
    }

    public function test_un_chevauchement_est_refuse_avec_les_erreurs_du_noyau(): void
    {
        $this->service()->creer($this->manager->id, $this->donnees());

        try {
            $this->service()->creer($this->manager->id, $this->donnees(['heure_debut' => '16:00', 'heure_fin' => '20:00']));
            $this->fail('Chevauchement accepté.');
        } catch (EcritureRefusee $e) {
            $this->assertFalse($e->nonAutorise);
            $this->assertArrayHasKey('chevauchement', $e->erreurs);
        }
    }

    public function test_un_acteur_sans_droit_est_refuse(): void
    {
        $simple = User::factory()->create();

        try {
            $this->service()->creer($simple->id, $this->donnees());
            $this->fail('Écriture sans droit acceptée.');
        } catch (EcritureRefusee $e) {
            $this->assertTrue($e->nonAutorise);
        }

        $this->assertSame(0, Shift::query()->count());
    }

    public function test_un_acteur_inconnu_ou_inactif_est_refuse(): void
    {
        $inactif = $this->donnerRole(User::factory()->create(['actif' => false]), 'manager', $this->a);

        foreach ([987654, $inactif->id] as $acteur) {
            try {
                $this->service()->creer($acteur, $this->donnees());
                $this->fail('Acteur invalide accepté.');
            } catch (EcritureRefusee $e) {
                $this->assertTrue($e->nonAutorise);
            }
        }
    }

    public function test_hors_organisation_rien_n_est_ecrit(): void
    {
        $service = $this->service();
        tenancy()->end();

        $this->expectException(EcritureRefusee::class);
        $service->creer($this->manager->id, $this->donnees());
    }

    public function test_modifier_garde_les_valeurs_non_fournies(): void
    {
        $id = $this->service()->creer($this->manager->id, $this->donnees());

        $this->service()->modifier($this->manager->id, $id, ['heure_fin' => '18:00']);

        $shift = Shift::query()->findOrFail($id);
        $this->assertSame(30, $shift->pause_minutes);
        $this->assertSame('Caisse', $shift->notes);
        $this->assertSame('18:00', $shift->finLocal()->format('H:i'));
        $this->assertSame('09:00', $shift->debutLocal()->format('H:i'));
        $this->assertSame(1, ActivityLog::query()->where('action', 'shift.updated')->count());
    }

    private function pause(int $id): int
    {
        return Shift::query()->findOrFail($id)->pause_minutes;
    }

    public function test_changer_de_type_sans_pause_prend_la_pause_du_nouveau_type(): void
    {
        $type = ShiftType::factory()->create(['pause_minutes' => 60]);
        $type->magasins()->attach($this->a->id);
        $id = $this->service()->creer($this->manager->id, $this->donnees());

        $this->service()->modifier($this->manager->id, $id, ['shift_type_id' => $type->id]);
        $pause = $this->pause($id);
        $this->assertSame(60, $pause);

        // Pause fournie : elle prime sur celle du type.
        $this->service()->modifier($this->manager->id, $id, ['shift_type_id' => null, 'pause_minutes' => 15]);
        $pause = $this->pause($id);
        $this->assertSame(15, $pause);

        // Même type, pas de pause fournie : la pause actuelle est gardée.
        $this->service()->modifier($this->manager->id, $id, ['notes' => 'x']);
        $pause = $this->pause($id);
        $this->assertSame(15, $pause);
    }

    public function test_modifier_un_shift_de_nuit_garde_ses_horaires(): void
    {
        $id = $this->service()->creer($this->manager->id, $this->donnees(['heure_debut' => '22:00', 'heure_fin' => '06:00']));

        $this->service()->modifier($this->manager->id, $id, ['notes' => 'Nuit']);

        $shift = Shift::query()->findOrFail($id);
        $this->assertSame('2027-06-14', $shift->date_locale);
        $this->assertSame('22:00', $shift->debutLocal()->format('H:i'));
        $this->assertSame('2027-06-15 06:00', $shift->finLocal()->format('Y-m-d H:i'));
        $this->assertSame('Nuit', $shift->notes);
    }

    public function test_reassigner_donne_le_meme_horaire_a_un_autre_employe(): void
    {
        $id = $this->service()->creer($this->manager->id, $this->donnees());

        $this->service()->reassigner($this->manager->id, $id, $this->autre->id);

        $shift = Shift::query()->findOrFail($id);
        $this->assertSame($this->autre->id, $shift->user_id);
        $this->assertSame(450, $shift->duree_minutes);
    }

    public function test_reassigner_vers_un_employe_non_affecte_ou_en_chevauchement_est_refuse(): void
    {
        $id = $this->service()->creer($this->manager->id, $this->donnees());
        $this->service()->creer($this->manager->id, $this->donnees(['user_id' => $this->autre->id, 'heure_debut' => '10:00', 'heure_fin' => '12:00']));

        foreach ([User::factory()->create()->id => 'user_id', $this->autre->id => 'chevauchement'] as $cible => $champ) {
            try {
                $this->service()->reassigner($this->manager->id, $id, $cible);
                $this->fail('Réaffectation invalide acceptée.');
            } catch (EcritureRefusee $e) {
                $this->assertArrayHasKey($champ, $e->erreurs);
            }
        }

        $this->assertSame($this->employe->id, Shift::query()->findOrFail($id)->user_id);
    }

    public function test_supprimer_et_shift_introuvable(): void
    {
        $id = $this->service()->creer($this->manager->id, $this->donnees());

        $this->service()->supprimer($this->manager->id, $id);

        $this->assertSame(0, Shift::query()->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'shift.deleted')->count());

        $this->expectException(EcritureRefusee::class);
        $this->service()->supprimer($this->manager->id, $id);
    }

    public function test_un_shift_introuvable_en_modification_est_signale(): void
    {
        try {
            $this->service()->modifier($this->manager->id, 987654, ['notes' => 'x']);
            $this->fail('Shift inexistant accepté.');
        } catch (EcritureRefusee $e) {
            $this->assertFalse($e->nonAutorise);
            $this->assertArrayHasKey('shift', $e->erreurs);
        }
    }
}
