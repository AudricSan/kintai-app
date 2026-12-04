<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Auth\Permissions;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Shift;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\User;
use App\Services\Shifts\Majorations;
use App\Services\Shifts\ReglagesCout;
use App\Services\Shifts\ShiftWriter;
use Kintai\Contract\Salaires\CalculCout;
use Kintai\Contract\Salaires\CalculRefuse;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Contrat `CalculCout` (révision 5) : résolu par le conteneur, mêmes montants que le noyau, droits par magasin. */
final class CalculCoutTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $employe;

    private User $proprio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['fuseau' => 'Asia/Tokyo']);
        $this->b = Store::factory()->create(['fuseau' => 'Asia/Tokyo']);
        $this->employe = User::factory()->create();
        $this->employe->stores()->attach([$this->a->id, $this->b->id]);
        $this->proprio = $this->donnerRole(User::factory()->create(), 'owner');

        foreach ([$this->a, $this->b] as $magasin) {
            TauxHoraire::query()->create(['user_id' => $this->employe->id, 'store_id' => $magasin->id, 'montant' => 1000, 'effectif_du' => '2027-01-01']);
        }
    }

    private function shift(Store $store, string $date, string $debut, string $fin, ?User $employe = null): Shift
    {
        return app(ShiftWriter::class)->create($this->proprio, [
            'store_id' => $store->id, 'user_id' => ($employe ?? $this->employe)->id, 'date' => $date, 'heure_debut' => $debut, 'heure_fin' => $fin,
        ]);
    }

    /** @param  list<string>  $cles */
    private function acteur(?Store $store, array $cles): User
    {
        $role = Role::query()->create(['nom' => 'R'.Role::query()->count(), 'slug' => 'r'.Role::query()->count()]);
        $role->definirPermissions($cles);
        $user = User::factory()->create();
        RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store?->id]);
        Permissions::flush();

        return $user;
    }

    private function service(): CalculCout
    {
        return app(CalculCout::class);
    }

    public function test_le_contrat_est_lie_au_noyau_et_donne_la_devise(): void
    {
        $this->assertSame('JPY', $this->service()->devise());
    }

    public function test_cout_d_un_shift_avec_majoration_de_nuit(): void
    {
        app(ReglagesCout::class)->definir($this->proprio, new Majorations(nuitPourcent: 125));
        $shift = $this->shift($this->a, '2027-06-14', '20:00', '02:00');

        $this->assertSame(7000, $this->service()->coutShift($this->proprio->id, $shift->id));
    }

    public function test_un_shift_sans_taux_a_un_cout_null(): void
    {
        $autre = User::factory()->create();
        $autre->stores()->attach($this->a->id);
        $shift = $this->shift($this->a, '2027-06-14', '09:00', '10:00', $autre);

        $this->assertNull($this->service()->coutShift($this->proprio->id, $shift->id));
    }

    public function test_cout_d_un_shift_refuse_sans_salaries_view_sur_son_magasin(): void
    {
        $shift = $this->shift($this->b, '2027-06-14', '09:00', '10:00');

        foreach ([$this->acteur($this->a, ['salaries.view']), $this->acteur($this->b, ['shifts.view'])] as $acteur) {
            try {
                $this->service()->coutShift($acteur->id, $shift->id);
                $this->fail('Refus attendu.');
            } catch (CalculRefuse $e) {
                $this->assertTrue($e->nonAutorise);
            }
        }

        $this->assertSame(1000, $this->service()->coutShift($this->acteur($this->b, ['salaries.view'])->id, $shift->id));
    }

    public function test_acteur_inconnu_ou_inactif_et_shift_introuvable_sont_refuses(): void
    {
        $shift = $this->shift($this->a, '2027-06-14', '09:00', '10:00');
        $inactif = User::factory()->create(['actif' => false]);

        foreach ([[999999, $shift->id], [$inactif->id, $shift->id], [$this->proprio->id, 999999]] as [$acteur, $id]) {
            try {
                $this->service()->coutShift($acteur, $id);
                $this->fail('Refus attendu.');
            } catch (CalculRefuse) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_cout_d_une_periode_par_employe_et_par_magasin(): void
    {
        $autre = User::factory()->create();
        $autre->stores()->attach($this->a->id);
        TauxHoraire::query()->create(['user_id' => $autre->id, 'store_id' => $this->a->id, 'montant' => 2000, 'effectif_du' => '2027-01-01']);
        $this->shift($this->a, '2027-06-14', '09:00', '11:00');
        $this->shift($this->b, '2027-06-15', '09:00', '10:00');
        $this->shift($this->a, '2027-06-15', '09:00', '10:00', $autre);
        $this->shift($this->a, '2027-06-16', '09:00', '10:00');
        $this->shift($this->a, '2027-06-30', '09:00', '10:00');
        $sansTaux = User::factory()->create();
        $sansTaux->stores()->attach($this->a->id);
        $this->shift($this->a, '2027-06-15', '12:00', '13:00', $sansTaux);

        $r = $this->service()->coutPeriode($this->proprio->id, '2027-06-14', '2027-06-16');

        $this->assertSame(
            ['devise' => 'JPY', 'total' => 2000 + 1000 + 2000 + 1000, 'par_employe' => [$this->employe->id => 4000, $autre->id => 2000], 'par_magasin' => [$this->a->id => 5000, $this->b->id => 1000], 'sans_taux' => 1,
                'par_devise' => ['JPY' => ['total' => 6000, 'par_employe' => [$this->employe->id => 4000, $autre->id => 2000], 'par_magasin' => [$this->a->id => 5000, $this->b->id => 1000]]]],
            $r,
        );

        $this->assertSame(3000, $this->service()->coutPeriode($this->proprio->id, '2027-06-14', '2027-06-16', $this->employe->id, $this->a->id)['total']);
        $this->assertSame(2000, $this->service()->coutPeriode($this->proprio->id, '2027-06-14', '2027-06-16', $autre->id)['total']);
    }

    public function test_la_periode_se_limite_aux_magasins_visibles_de_l_acteur(): void
    {
        $this->shift($this->a, '2027-06-14', '09:00', '10:00');
        $this->shift($this->b, '2027-06-14', '11:00', '12:00');
        $acteur = $this->acteur($this->a, ['salaries.view']);

        $r = $this->service()->coutPeriode($acteur->id, '2027-06-14', '2027-06-14');

        $this->assertSame([$this->a->id => 1000], $r['par_magasin']);
        $this->assertSame(1000, $r['total']);

        $this->expectException(CalculRefuse::class);
        $this->service()->coutPeriode($acteur->id, '2027-06-14', '2027-06-14', null, $this->b->id);
    }

    public function test_sans_aucun_droit_salaries_view_la_periode_est_vide(): void
    {
        $this->shift($this->a, '2027-06-14', '09:00', '10:00');
        $acteur = $this->acteur($this->a, ['shifts.view']);

        $this->assertSame(
            ['devise' => 'JPY', 'total' => 0, 'par_employe' => [], 'par_magasin' => [], 'sans_taux' => 0, 'par_devise' => []],
            $this->service()->coutPeriode($acteur->id, '2027-06-01', '2027-06-30'),
        );
    }

    public function test_une_periode_invalide_est_refusee(): void
    {
        foreach ([['demain', '2027-06-30'], ['2027-06-30', '2027-06-01'], ['2027-02-30', '2027-03-01']] as [$du, $au]) {
            try {
                $this->service()->coutPeriode($this->proprio->id, $du, $au);
                $this->fail('Refus attendu.');
            } catch (CalculRefuse $e) {
                $this->assertFalse($e->nonAutorise);
            }
        }
    }

    public function test_un_shift_supprime_est_ignore(): void
    {
        $shift = $this->shift($this->a, '2027-06-14', '09:00', '10:00');
        $shift->delete();

        $this->assertSame(0, $this->service()->coutPeriode($this->proprio->id, '2027-06-14', '2027-06-14')['total']);
    }

    public function test_la_periode_separe_les_totaux_par_devise_de_magasin(): void
    {
        $this->b->forceFill(['devise' => 'EUR'])->save();
        $this->shift($this->a, '2027-06-14', '09:00', '11:00');
        $this->shift($this->b, '2027-06-15', '09:00', '10:00');

        $r = $this->service()->coutPeriode($this->proprio->id, '2027-06-14', '2027-06-16');

        // Plusieurs devises : `devise` retombe sur la devise globale, la vérité est dans `par_devise` (triée par code).
        $this->assertSame('JPY', $r['devise']);
        $this->assertSame(['EUR', 'JPY'], array_keys($r['par_devise']));
        $this->assertSame(['total' => 1000, 'par_employe' => [$this->employe->id => 1000], 'par_magasin' => [$this->b->id => 1000]], $r['par_devise']['EUR']);
        $this->assertSame(['total' => 2000, 'par_employe' => [$this->employe->id => 2000], 'par_magasin' => [$this->a->id => 2000]], $r['par_devise']['JPY']);
    }

    public function test_la_devise_est_celle_du_magasin_quand_elle_est_unique(): void
    {
        $this->b->forceFill(['devise' => 'EUR'])->save();
        $this->shift($this->b, '2027-06-15', '09:00', '10:00');

        $this->assertSame('EUR', $this->service()->coutPeriode($this->proprio->id, '2027-06-14', '2027-06-16')['devise']);
        // Rien de compté mais un magasin demandé : sa devise.
        $this->assertSame('EUR', $this->service()->coutPeriode($this->proprio->id, '2027-07-01', '2027-07-02', null, $this->b->id)['devise']);
        // La devise globale du service ne change pas.
        $this->assertSame('JPY', $this->service()->devise());
    }
}
