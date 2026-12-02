<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

/** Implémentation provisoire : aucun shift n'existe encore. Remplacée en Task 5. */
final class NoUpcomingShifts implements UserHasUpcomingShifts
{
    public function __invoke(User $user): bool
    {
        return false;
    }
}
