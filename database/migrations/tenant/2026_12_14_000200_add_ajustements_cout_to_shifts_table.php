<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajustement du coût d'un shift : taux horaire plat et/ou minutes payées imposés. Nuls = aucun ajustement,
 * le coût vient alors des taux de l'employé et de la durée nette (comportement d'avant cette colonne).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->unsignedInteger('taux_ajuste')->nullable();
            $table->unsignedInteger('minutes_ajustees')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['taux_ajuste', 'minutes_ajustees']);
        });
    }
};
