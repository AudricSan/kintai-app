<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Auth\Permissions;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Store;
use App\Models\User;

/** Aides de test : attribuer un rôle directement en base (sans le contrôle d'escalade). */
trait GereRoles
{
    protected function donnerRole(User $user, string $slug, ?Store $store = null): User
    {
        RoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => Role::query()->where('slug', $slug)->firstOrFail()->id,
            'store_id' => $store?->id,
        ]);
        Permissions::flush();

        return $user;
    }
}
