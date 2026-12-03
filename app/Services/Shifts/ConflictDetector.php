<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Shift;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/** Chevauchements d'un employé, tous magasins confondus. */
final class ConflictDetector
{
    /**
     * Shifts de l'employé qui chevauchent l'intervalle. Chevauchement strict : un shift qui finit
     * quand l'autre commence ne gêne pas. Les shifts supprimés sont ignorés.
     *
     * @return Collection<int, Shift>
     */
    public function overlapping(int $userId, CarbonInterface $debutUtc, CarbonInterface $finUtc, ?int $ignoreShiftId = null): Collection
    {
        return Shift::query()
            ->where('user_id', $userId)
            ->chevauchant($debutUtc, $finUtc)
            ->when($ignoreShiftId !== null, fn ($q) => $q->whereKeyNot($ignoreShiftId))
            ->get();
    }
}
