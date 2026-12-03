<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ActionRefusee;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Désactivation d'un compte : refusée pour le dernier propriétaire ou si des shifts à venir existent. */
final class UserDeactivator
{
    public function __construct(private readonly UserHasUpcomingShifts $aDesShiftsFuturs) {}

    /** @throws ActionRefusee */
    public function deactivate(User $user): void
    {
        $estProprietaire = RoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('role_id', Role::owner()->id)
            ->whereNull('store_id')
            ->exists();

        if ($estProprietaire && RoleAssignment::autresProprietaires($user) === 0) {
            throw new ActionRefusee(__('users.error_last_owner'));
        }

        if (($this->aDesShiftsFuturs)($user)) {
            throw new ActionRefusee(__('users.error_has_future_shifts'));
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill(['actif' => false, 'remember_token' => null])->save();
            // Ferme les sessions ouvertes : la désactivation est immédiate.
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
    }

    public function reactivate(User $user): void
    {
        $user->forceFill(['actif' => true])->save();
    }
}
