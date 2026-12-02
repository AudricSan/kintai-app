<?php

declare(strict_types=1);

namespace Tests\Feature\Shifts;

use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\ConflictDetector;
use Carbon\CarbonImmutable;
use Tests\Feature\Tenancy\TenancyTestCase;

final class ConflictDetectorTest extends TenancyTestCase
{
    private User $employe;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $this->employe = User::factory()->create();
    }

    private function shift(string $debut, string $fin, ?Store $store = null, ?User $user = null): Shift
    {
        return Shift::factory()->create([
            'user_id' => ($user ?? $this->employe)->id,
            'store_id' => ($store ?? Store::factory()->create())->id,
            'debut_utc' => $debut,
            'fin_utc' => $fin,
        ]);
    }

    private function conflits(string $debut, string $fin, ?int $ignorer = null, ?User $user = null): int
    {
        return (new ConflictDetector)
            ->overlapping(($user ?? $this->employe)->id, CarbonImmutable::parse($debut, 'UTC'), CarbonImmutable::parse($fin, 'UTC'), $ignorer)
            ->count();
    }

    public function test_deux_shifts_qui_se_touchent_ne_sont_pas_en_conflit(): void
    {
        $this->shift('2027-06-14 08:00:00', '2027-06-14 12:00:00');

        // Fin = début, dans les deux sens : aucun chevauchement.
        $this->assertSame(0, $this->conflits('2027-06-14 12:00:00', '2027-06-14 16:00:00'));
        $this->assertSame(0, $this->conflits('2027-06-14 04:00:00', '2027-06-14 08:00:00'));
    }

    public function test_un_chevauchement_d_une_minute_est_un_conflit(): void
    {
        $this->shift('2027-06-14 08:00:00', '2027-06-14 12:00:00');

        $this->assertSame(1, $this->conflits('2027-06-14 11:59:00', '2027-06-14 16:00:00'));
        $this->assertSame(1, $this->conflits('2027-06-14 04:00:00', '2027-06-14 08:01:00'));
        // Inclus dans l'existant, et englobant l'existant.
        $this->assertSame(1, $this->conflits('2027-06-14 09:00:00', '2027-06-14 10:00:00'));
        $this->assertSame(1, $this->conflits('2027-06-14 06:00:00', '2027-06-14 18:00:00'));
    }

    public function test_chevauchement_detecte_entre_deux_magasins(): void
    {
        $this->shift('2027-06-14 08:00:00', '2027-06-14 12:00:00', Store::factory()->create());

        // Le conflit est cherché tous magasins confondus.
        $this->assertSame(1, $this->conflits('2027-06-14 10:00:00', '2027-06-14 14:00:00'));
    }

    public function test_un_shift_d_un_autre_utilisateur_n_est_pas_un_conflit(): void
    {
        $this->shift('2027-06-14 08:00:00', '2027-06-14 12:00:00', user: User::factory()->create());

        $this->assertSame(0, $this->conflits('2027-06-14 08:00:00', '2027-06-14 12:00:00'));
    }

    public function test_un_shift_supprime_n_est_pas_un_conflit(): void
    {
        $this->shift('2027-06-14 08:00:00', '2027-06-14 12:00:00')->delete();

        $this->assertSame(0, $this->conflits('2027-06-14 08:00:00', '2027-06-14 12:00:00'));
    }

    public function test_modifier_un_shift_l_ignore_lui_meme(): void
    {
        $shift = $this->shift('2027-06-14 08:00:00', '2027-06-14 12:00:00');

        $this->assertSame(1, $this->conflits('2027-06-14 09:00:00', '2027-06-14 13:00:00'));
        $this->assertSame(0, $this->conflits('2027-06-14 09:00:00', '2027-06-14 13:00:00', $shift->id));
    }
}
