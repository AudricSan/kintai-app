<?php

declare(strict_types=1);

namespace Tests\Feature\Shifts;

use App\Exceptions\ActionRefusee;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\DatabaseUserHasUpcomingShifts;
use App\Services\UserDeactivator;
use App\Services\UserHasUpcomingShifts;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Les garde-fous « shifts à venir » (désactivation d'un utilisateur, suppression d'un magasin) lisent les vrais shifts. */
final class ShiftsAVenirTest extends TenancyTestCase
{
    use GereRoles;

    private Store $store;

    private User $employe;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $this->store = Store::factory()->create();
        $this->employe = User::factory()->create();
        $this->donnerRole(User::factory()->create(), 'owner');
    }

    private function shift(string $debut, string $fin): Shift
    {
        return Shift::factory()->create([
            'store_id' => $this->store->id,
            'user_id' => $this->employe->id,
            'debut_utc' => $debut,
            'fin_utc' => $fin,
        ]);
    }

    public function test_l_implementation_reelle_est_liee_dans_le_conteneur(): void
    {
        $this->assertInstanceOf(DatabaseUserHasUpcomingShifts::class, app(UserHasUpcomingShifts::class));
    }

    public function test_un_shift_a_venir_bloque_la_desactivation(): void
    {
        $this->shift(now('UTC')->addDay()->format('Y-m-d H:i:s'), now('UTC')->addDay()->addHours(4)->format('Y-m-d H:i:s'));

        try {
            app(UserDeactivator::class)->deactivate($this->employe);
            $this->fail('Désactivation acceptée malgré un shift à venir.');
        } catch (ActionRefusee) {
            $this->assertTrue($this->employe->fresh()?->actif);
        }
    }

    public function test_un_shift_passe_ou_supprime_ne_bloque_pas(): void
    {
        $this->shift(now('UTC')->subDays(2)->format('Y-m-d H:i:s'), now('UTC')->subDays(2)->addHours(4)->format('Y-m-d H:i:s'));
        $futur = $this->shift(now('UTC')->addDay()->format('Y-m-d H:i:s'), now('UTC')->addDay()->addHours(4)->format('Y-m-d H:i:s'));
        $futur->delete();

        app(UserDeactivator::class)->deactivate($this->employe);

        $this->assertFalse($this->employe->fresh()?->actif);
    }

    public function test_un_shift_en_cours_compte_comme_a_venir(): void
    {
        $this->shift(now('UTC')->subHour()->format('Y-m-d H:i:s'), now('UTC')->addHour()->format('Y-m-d H:i:s'));

        $this->assertTrue($this->store->aDesShiftsFuturs());
        $this->assertTrue((app(UserHasUpcomingShifts::class))($this->employe));
    }

    public function test_les_shifts_d_un_autre_magasin_ou_utilisateur_ne_comptent_pas(): void
    {
        $autre = Store::factory()->create();
        Shift::factory()->create([
            'store_id' => $autre->id,
            'user_id' => User::factory()->create()->id,
            'debut_utc' => now('UTC')->addDay()->format('Y-m-d H:i:s'),
            'fin_utc' => now('UTC')->addDay()->addHours(4)->format('Y-m-d H:i:s'),
        ]);

        $this->assertFalse($this->store->aDesShiftsFuturs());
        $this->assertFalse((app(UserHasUpcomingShifts::class))($this->employe));
    }
}
