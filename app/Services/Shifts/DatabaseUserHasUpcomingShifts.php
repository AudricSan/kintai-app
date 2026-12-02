<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Shift;
use App\Models\User;
use App\Services\UserHasUpcomingShifts;

/** Un shift pas encore terminé (à venir ou en cours) empêche de désactiver l'employé. */
final class DatabaseUserHasUpcomingShifts implements UserHasUpcomingShifts
{
    public function __invoke(User $user): bool
    {
        return Shift::query()->where('user_id', $user->id)->aVenir()->exists();
    }
}
