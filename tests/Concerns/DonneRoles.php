<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Auth\Permissions;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Aide de test : un rôle sur mesure (liste de clés de permission), global ou propre à un magasin, attribué directement en base. */
trait DonneRoles
{
    /** @param  list<string>  $cles */
    protected function avecDroits(User $user, array $cles, ?Store $store): User
    {
        $role = Role::query()->create(['nom' => 'R'.uniqid(), 'slug' => 'r'.uniqid()]);

        foreach ($cles as $cle) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'cle' => $cle]);
        }

        DB::table('role_assignments')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store?->id]);
        Permissions::flush();

        return $user;
    }
}
