<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permission `shifts.import` (import Excel de shifts) : les rôles système « propriétaire » et « manager » la reçoivent
 * s'ils peuvent déjà créer et modifier des shifts, aussi dans les organisations existantes. Les rôles personnalisés
 * ne la reçoivent pas : leur propriétaire l'accorde à la main. Clés figées ici : une migration doit rester identique.
 */
return new class extends Migration
{
    private const CLE = 'shifts.import';

    public function up(): void
    {
        $roles = DB::table('roles')->whereIn('slug', ['owner', 'manager'])->pluck('id');

        foreach ($roles as $id) {
            $possede = DB::table('role_permissions')->where('role_id', $id)->whereIn('cle', ['shifts.create', 'shifts.update'])->distinct()->count('cle');

            if ($possede === 2) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $id, 'cle' => self::CLE]);
            }
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('cle', self::CLE)->delete();
    }
};
