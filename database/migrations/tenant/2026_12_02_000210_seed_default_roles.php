<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rôles par défaut. Listes de clés figées ici (et non lues dans le catalogue) : une migration
 * doit rester identique dans le temps ; les clés ajoutées plus tard auront leur propre migration.
 */
return new class extends Migration
{
    private const TOUTES = [
        'stores.view', 'stores.create', 'stores.update', 'stores.delete',
        'users.view', 'users.create', 'users.update', 'users.delete',
        'shifts.view', 'shifts.create', 'shifts.update', 'shifts.delete',
        'shift_types.view', 'shift_types.manage',
        'roles.manage',
    ];

    public function up(): void
    {
        $maintenant = now();
        $manager = array_values(array_diff(self::TOUTES, ['roles.manage', 'stores.create', 'stores.delete']));

        $roles = [
            ['nom' => 'Propriétaire', 'slug' => 'owner', 'systeme' => true, 'cles' => self::TOUTES],
            ['nom' => 'Manager', 'slug' => 'manager', 'systeme' => false, 'cles' => $manager],
            ['nom' => 'Employé', 'slug' => 'employee', 'systeme' => false, 'cles' => ['shifts.view', 'shift_types.view']],
        ];

        foreach ($roles as $role) {
            $id = DB::table('roles')->insertGetId([
                'nom' => $role['nom'],
                'slug' => $role['slug'],
                'systeme' => $role['systeme'],
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);

            DB::table('role_permissions')->insert(array_map(
                fn (string $cle): array => ['role_id' => $id, 'cle' => $cle],
                $role['cles'],
            ));
        }
    }

    public function down(): void
    {
        DB::table('roles')->whereIn('slug', ['owner', 'manager', 'employee'])->delete();
    }
};
