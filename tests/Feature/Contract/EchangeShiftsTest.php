<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Kintai\Bundles\DemandeTest\Etat;
use Kintai\Contract\Evenements\ShiftEnregistre;
use Kintai\Contract\Shifts\EcritureRefusee;
use Kintai\Contract\Shifts\EcritureShifts;
use Tests\Concerns\ChargeBundleDemandes;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Révision 6 : EcritureShifts::echanger (échange atomique, chevauchement évalué sur l'état final, effets après commit). */
final class EchangeShiftsTest extends TenancyTestCase
{
    use ChargeBundleDemandes;
    use ChargeBundles;
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $manager;

    private User $e1;

    private User $e2;

    /** @var list<array{int, bool}> */
    private array $evenements = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        [$this->a, $this->b, $this->manager, $this->e1, $this->e2] = $this->peupler();

        Event::listen(ShiftEnregistre::class, function (ShiftEnregistre $e): void {
            $this->evenements[] = [$e->shiftId, $e->creation];
        });
    }

    /** @return array{Store, Store, User, User, User} */
    private function peupler(): array
    {
        $a = Store::factory()->create(['fuseau' => 'Europe/Paris']);
        $b = Store::factory()->create(['fuseau' => 'Europe/Paris']);
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $a);
        $e1 = User::factory()->create();
        $e2 = User::factory()->create();

        foreach ([$e1, $e2] as $employe) {
            $employe->stores()->attach($a->id);
        }

        return [$a, $b, $manager, $e1, $e2];
    }

    private function service(): EcritureShifts
    {
        return $this->app->make(EcritureShifts::class);
    }

    private function shift(User $employe, string $debut, string $fin, ?Store $store = null): int
    {
        return $this->service()->creer($this->manager->id, [
            'store_id' => ($store ?? $this->a)->id, 'user_id' => $employe->id, 'date' => '2027-06-14',
            'heure_debut' => $debut, 'heure_fin' => $fin, 'pause_minutes' => 0,
        ]);
    }

    private function proprietaire(int $shiftId): int
    {
        return Shift::query()->findOrFail($shiftId)->user_id;
    }

    private function purger(): void
    {
        ActivityLog::query()->delete();
        $this->evenements = [];
    }

    public function test_echange_simple_journalise_et_emet_apres_coup(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $s2 = $this->shift($this->e2, '14:00', '18:00');
        $this->purger();

        $this->service()->echanger($this->manager->id, $s1, $s2);

        $this->assertSame($this->e2->id, $this->proprietaire($s1));
        $this->assertSame($this->e1->id, $this->proprietaire($s2));
        $this->assertSame(2, ActivityLog::query()->where('action', 'shift.updated')->count());
        $this->assertSame([[$s1, false], [$s2, false]], $this->evenements);
    }

    public function test_deux_shifts_qui_se_chevauchent_le_meme_jour_s_echangent_alors_que_reassigner_echoue(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '17:00');
        $s2 = $this->shift($this->e2, '12:00', '20:00');

        try {
            $this->service()->reassigner($this->manager->id, $s1, $this->e2->id);
            $this->fail('Réassignation en deux temps acceptée.');
        } catch (EcritureRefusee $e) {
            $this->assertArrayHasKey('chevauchement', $e->erreurs);
        }

        $this->service()->echanger($this->manager->id, $s1, $s2);

        $this->assertSame($this->e2->id, $this->proprietaire($s1));
        $this->assertSame($this->e1->id, $this->proprietaire($s2));
    }

    public function test_un_chevauchement_avec_un_troisieme_shift_est_refuse_sans_rien_emettre(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $s2 = $this->shift($this->e2, '14:00', '18:00');
        $this->shift($this->e2, '10:00', '11:00');
        $this->purger();

        try {
            $this->service()->echanger($this->manager->id, $s1, $s2);
            $this->fail('Chevauchement accepté.');
        } catch (EcritureRefusee $e) {
            $this->assertArrayHasKey('chevauchement', $e->erreurs);
        }

        $this->assertSame($this->e1->id, $this->proprietaire($s1));
        $this->assertSame($this->e2->id, $this->proprietaire($s2));
        $this->assertSame(0, ActivityLog::query()->count());
        $this->assertSame([], $this->evenements);
    }

    public function test_le_droit_est_exige_sur_les_deux_magasins(): void
    {
        $this->e1->stores()->attach($this->b->id);
        $this->e2->stores()->attach($this->b->id);
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $s2 = $this->service()->creer($this->donnerRole(User::factory()->create(), 'manager', $this->b)->id, [
            'store_id' => $this->b->id, 'user_id' => $this->e2->id, 'date' => '2027-06-14', 'heure_debut' => '14:00', 'heure_fin' => '18:00',
        ]);
        $this->purger();

        try {
            $this->service()->echanger($this->manager->id, $s1, $s2);
            $this->fail('Échange sans droit sur le second magasin accepté.');
        } catch (EcritureRefusee $e) {
            $this->assertTrue($e->nonAutorise);
        }

        $this->assertSame($this->e1->id, $this->proprietaire($s1));
        $this->assertSame([], $this->evenements);
    }

    public function test_employe_non_affecte_au_magasin_d_arrivee_refuse(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $this->e2->stores()->detach($this->a->id);
        $autre = User::factory()->create();
        $autre->stores()->attach($this->a->id);
        $s2 = $this->shift($autre, '14:00', '18:00');
        $this->e2->stores()->attach($this->b->id);
        Shift::query()->whereKey($s2)->update(['user_id' => $this->e2->id]);

        $this->expectException(EcritureRefusee::class);
        $this->service()->echanger($this->manager->id, $s1, $s2);
    }

    public function test_refus_meme_shift_meme_employe_ou_shift_inconnu(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $s2 = $this->shift($this->e1, '14:00', '18:00');

        foreach ([[$s1, $s1], [$s1, $s2], [$s1, 987654]] as [$x, $y]) {
            try {
                $this->service()->echanger($this->manager->id, $x, $y);
                $this->fail('Échange invalide accepté.');
            } catch (EcritureRefusee $e) {
                $this->assertFalse($e->nonAutorise);
            }
        }

        $this->assertSame([], array_values(array_filter($this->evenements, fn (array $e): bool => $e[0] === 987654)));
    }

    public function test_acteur_inconnu_ou_inactif_refuse(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $s2 = $this->shift($this->e2, '14:00', '18:00');
        $inactif = $this->donnerRole(User::factory()->create(['actif' => false]), 'manager', $this->a);

        foreach ([987654, $inactif->id] as $acteur) {
            try {
                $this->service()->echanger($acteur, $s1, $s2);
                $this->fail('Acteur invalide accepté.');
            } catch (EcritureRefusee $e) {
                $this->assertTrue($e->nonAutorise);
            }
        }
    }

    public function test_une_absence_bloquante_du_nouvel_employe_refuse_l_echange(): void
    {
        $this->chargerBundleDemandes();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'demande-test');
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $s2 = $this->shift($this->e2, '14:00', '18:00');
        Etat::$absences = [[$this->e2->id, '2027-06-14', '2027-06-14']];
        Etat::$bloquante = true;
        $this->purger();

        try {
            $this->service()->echanger($this->manager->id, $s1, $s2);
            $this->fail('Absence bloquante ignorée.');
        } catch (EcritureRefusee $e) {
            $this->assertArrayHasKey('absence', $e->erreurs);
        }

        $this->assertSame($this->e1->id, $this->proprietaire($s1));
        $this->assertSame([], $this->evenements);
    }

    public function test_dans_une_transaction_externe_les_effets_attendent_le_commit_et_disparaissent_au_rollback(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '12:00');
        $s2 = $this->shift($this->e2, '14:00', '18:00');
        $this->purger();

        // Le gestionnaire de transactions des tests compte déjà un niveau : un niveau de plus joue le rôle de la transaction d'un appelant.
        DB::transaction(fn () => DB::transaction(function () use ($s1, $s2): void {
            $this->service()->echanger($this->manager->id, $s1, $s2);
            $this->assertSame([], $this->evenements);
            $this->assertSame(0, ActivityLog::query()->count());
        }));
        $this->assertCount(2, $this->evenements);
        $this->assertSame(2, ActivityLog::query()->count());

        $this->purger();

        try {
            DB::transaction(fn () => DB::transaction(function () use ($s1, $s2): void {
                $this->service()->echanger($this->manager->id, $s1, $s2);
                throw new \RuntimeException('annulé');
            }));
        } catch (\RuntimeException) {
        }

        $this->assertSame([], $this->evenements);
        $this->assertSame(0, ActivityLog::query()->count());
        $this->assertSame($this->e2->id, $this->proprietaire($s1));
    }

    public function test_isolation_entre_organisations_aux_identifiants_identiques(): void
    {
        $s1 = $this->shift($this->e1, '09:00', '17:00');
        $s2 = $this->shift($this->e2, '12:00', '20:00');
        $ids = [$this->manager->id, $this->e1->id, $this->e2->id, $s1, $s2];

        $beta = $this->organisation('beta', 'beta.example.test');
        tenancy()->initialize($beta);
        [$a, , $manager, $e1, $e2] = $this->peupler();
        $this->manager = $manager;
        $this->a = $a;
        $t1 = $this->shift($e1, '09:00', '17:00');
        $t2 = $this->shift($e2, '12:00', '20:00');
        $this->assertSame($ids, [$manager->id, $e1->id, $e2->id, $t1, $t2]);

        $this->service()->echanger($manager->id, $t1, $t2);
        $this->assertSame($e2->id, $this->proprietaire($t1));

        tenancy()->initialize($this->alpha);
        $this->assertSame($this->e1->id, $this->proprietaire($s1));
        $this->assertSame($this->e2->id, $this->proprietaire($s2));

        // Un identifiant qui n'existe que dans l'autre organisation est inconnu ici.
        $this->expectException(EcritureRefusee::class);
        $this->service()->echanger($this->manager->id, $s1, 999);
    }
}
