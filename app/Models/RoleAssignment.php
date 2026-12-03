<?php

declare(strict_types=1);

namespace App\Models;

use App\Auth\Permissions;
use Illuminate\Database\Eloquent\Model;

/**
 * Attribution d'un rôle à un utilisateur ; store_id nul = toute l'organisation.
 *
 * @property int $id
 * @property int $user_id
 * @property int $role_id
 * @property int|null $store_id
 */
class RoleAssignment extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** Donne le rôle owner (toute l'organisation) : premier utilisateur d'une organisation, hors contrôle d'escalade. */
    public static function grantOwner(User $user): self
    {
        $attribution = self::query()->firstOrCreate([
            'user_id' => $user->id,
            'role_id' => Role::owner()->id,
            'store_id' => null,
        ]);

        Permissions::flush();

        return $attribution;
    }

    /** Nombre d'utilisateurs actifs, autres que celui-ci, qui détiennent le rôle owner sur toute l'organisation. */
    public static function autresProprietaires(User $user): int
    {
        return self::query()
            ->where('role_id', Role::owner()->id)
            ->whereNull('store_id')
            ->where('user_id', '!=', $user->id)
            ->whereIn('user_id', User::query()->actifs()->select('id'))
            ->distinct()
            ->count('user_id');
    }
}
