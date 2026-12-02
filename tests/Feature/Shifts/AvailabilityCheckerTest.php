<?php

declare(strict_types=1);

namespace Tests\Feature\Shifts;

use App\Models\Availability;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\AvailabilityChecker;
use Tests\Feature\Tenancy\TenancyTestCase;

final class AvailabilityCheckerTest extends TenancyTestCase
{
    private User $employe;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $this->employe = User::factory()->create();
        $this->store = Store::factory()->create();
    }

    public function test_aucune_declaration_aucun_avertissement(): void
    {
        // 2027-06-14 est un lundi.
        $this->assertSame([], app(AvailabilityChecker::class)->warnings($this->employe->id, $this->store->id, '2027-06-14'));
    }

    public function test_jour_non_disponible_donne_un_avertissement(): void
    {
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->store->id, 'jour_semaine' => 1, 'disponible' => false]);

        $this->assertSame(['shifts.warning_unavailable'], app(AvailabilityChecker::class)->warnings($this->employe->id, $this->store->id, '2027-06-14'));
        // Le mardi n'est pas déclaré : rien à signaler.
        $this->assertSame([], app(AvailabilityChecker::class)->warnings($this->employe->id, $this->store->id, '2027-06-15'));
    }

    public function test_un_jour_disponible_ne_donne_aucun_avertissement(): void
    {
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->store->id, 'jour_semaine' => 1, 'disponible' => true]);

        $this->assertSame([], app(AvailabilityChecker::class)->warnings($this->employe->id, $this->store->id, '2027-06-14'));
    }

    public function test_les_disponibilites_d_un_autre_magasin_ou_utilisateur_sont_ignorees(): void
    {
        $autre = Store::factory()->create();
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $autre->id, 'jour_semaine' => 1, 'disponible' => false]);
        Availability::query()->create(['user_id' => User::factory()->create()->id, 'store_id' => $this->store->id, 'jour_semaine' => 1, 'disponible' => false]);

        $this->assertSame([], app(AvailabilityChecker::class)->warnings($this->employe->id, $this->store->id, '2027-06-14'));
    }
}
