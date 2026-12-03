<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shifts : instants en UTC (source de vérité) et jour local du début, dérivé du fuseau du magasin
 * et stocké pour l'indexation (grille par jour). Suppression douce : l'historique reste lisible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            // Pas de suppression en cascade : un magasin ou un employé qui a des shifts ne disparaît pas en silence.
            $table->foreignId('store_id')->constrained('stores');
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('shift_type_id')->nullable()->constrained('shift_types')->nullOnDelete();
            $table->dateTime('debut_utc');
            $table->dateTime('fin_utc');
            // Jour local du DÉBUT dans le fuseau du magasin (un shift de nuit reste sur son jour de début).
            $table->date('date_locale');
            $table->unsignedSmallInteger('pause_minutes')->default(0);
            // Durée nette en minutes réelles, pause déduite.
            $table->unsignedInteger('duree_minutes');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['store_id', 'date_locale']);
            $table->index(['user_id', 'debut_utc', 'fin_utc']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
