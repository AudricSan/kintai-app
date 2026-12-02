<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\Permissions;
use App\Models\ShiftType;
use App\Models\User;

/**
 * Qui peut modifier un type de shift. Un type est partagé entre ses magasins : le modifier change
 * ce que voient tous ces magasins. L'acteur doit donc détenir shift_types.manage sur chacun d'eux
 * (ou globalement) ; un type sans magasin n'est modifiable que globalement.
 */
final class ShiftTypeAccess
{
    public function peutGerer(User $acteur, ShiftType $type): bool
    {
        $perimetre = Permissions::storeIdsFor($acteur, 'shift_types.manage');

        if ($perimetre === null) {
            return true;
        }

        $magasins = array_map('intval', $type->magasins()->pluck('stores.id')->all());

        return $magasins !== [] && array_diff($magasins, $perimetre) === [];
    }
}
