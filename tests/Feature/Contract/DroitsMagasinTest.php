<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use Kintai\Contract\Droits\DroitsMagasin;
use Tests\Concerns\DonneRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Révision 6 : service DroitsMagasin (droits par magasin calculés par le noyau, organisation courante seulement). */
final class DroitsMagasinTest extends TenancyTestCase
{
    use DonneRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->a = Store::factory()->create();
        $this->b = Store::factory()->create();
    }

    private function droits(): DroitsMagasin
    {
        return $this->app->make(DroitsMagasin::class);
    }

    public function test_un_role_de_magasin_ne_vaut_que_pour_ce_magasin(): void
    {
        $user = $this->avecDroits(User::factory()->create(), ['shifts.view'], $this->a);

        $this->assertTrue($this->droits()->peut($user->id, 'shifts.view', $this->a->id));
        $this->assertFalse($this->droits()->peut($user->id, 'shifts.view', $this->b->id));
        $this->assertFalse($this->droits()->peut($user->id, 'shifts.view'));
        $this->assertFalse($this->droits()->peut($user->id, 'shifts.update', $this->a->id));
        $this->assertSame([$this->a->id], $this->droits()->magasinsPour($user->id, 'shifts.view'));
        $this->assertSame([], $this->droits()->magasinsPour($user->id, 'shifts.update'));
    }

    public function test_un_role_global_vaut_pour_toute_l_organisation(): void
    {
        $user = $this->avecDroits(User::factory()->create(), ['shifts.view'], null);

        $this->assertTrue($this->droits()->peut($user->id, 'shifts.view'));
        $this->assertTrue($this->droits()->peut($user->id, 'shifts.view', $this->b->id));
        $this->assertNull($this->droits()->magasinsPour($user->id, 'shifts.view'));
    }

    public function test_plusieurs_magasins_sont_listes_sans_doublon(): void
    {
        $user = $this->avecDroits(User::factory()->create(), ['shifts.view'], $this->a);
        $this->avecDroits($user, ['shifts.view'], $this->b);

        $this->assertEqualsCanonicalizing([$this->a->id, $this->b->id], $this->droits()->magasinsPour($user->id, 'shifts.view'));
    }

    public function test_inconnu_ou_inactif_n_a_aucun_droit_et_jamais_toute_l_organisation(): void
    {
        $inactif = $this->avecDroits(User::factory()->create(['actif' => false]), ['shifts.view'], null);

        foreach ([987654, $inactif->id] as $id) {
            $this->assertFalse($this->droits()->peut($id, 'shifts.view'));
            $this->assertSame([], $this->droits()->magasinsPour($id, 'shifts.view'));
        }
    }

    public function test_hors_organisation_personne_n_a_de_droit(): void
    {
        $user = $this->avecDroits(User::factory()->create(), ['shifts.view'], null);
        $service = $this->droits();
        tenancy()->end();

        $this->assertFalse($service->peut($user->id, 'shifts.view'));
        $this->assertSame([], $service->magasinsPour($user->id, 'shifts.view'));
    }

    public function test_isolation_entre_organisations_aux_identifiants_identiques(): void
    {
        $user = $this->avecDroits(User::factory()->create(), ['shifts.view'], null);

        $beta = $this->organisation('beta', 'beta.example.test');
        tenancy()->initialize($beta);
        $autre = User::factory()->create();
        $this->assertSame($user->id, $autre->id);

        // Même identifiant d'utilisateur, mais le rôle global n'existe que chez alpha : le droit ne traverse pas.
        $this->assertFalse($this->droits()->peut($autre->id, 'shifts.view'));
        $this->assertSame([], $this->droits()->magasinsPour($autre->id, 'shifts.view'));

        tenancy()->initialize($this->alpha);
        $this->assertTrue($this->droits()->peut($user->id, 'shifts.view'));
    }
}
