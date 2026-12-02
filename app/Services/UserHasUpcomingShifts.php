<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

/** Vrai si l'utilisateur a des shifts à venir (la désactivation est alors refusée). Implémentation : DatabaseUserHasUpcomingShifts. */
interface UserHasUpcomingShifts
{
    public function __invoke(User $user): bool;
}
