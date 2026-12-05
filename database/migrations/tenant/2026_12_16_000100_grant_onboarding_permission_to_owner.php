<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permission `admin.onboarding` (assistant d'initialisation) : le rôle système « propriétaire » la reçoit, aussi dans les
 * organisations existantes. Clés figées ici : une migration doit rester identique dans le temps.
 */
return new class extends Migration
{
    private const CLES = ['admin.onboarding'];

    public function up(): void
    {
        $owner = DB::table('roles')->where('slug', 'owner')->value('id');

        if ($owner === null) {
            return;
        }

        foreach (self::CLES as $cle) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $owner, 'cle' => $cle]);
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->whereIn('cle', self::CLES)->delete();
    }
};
