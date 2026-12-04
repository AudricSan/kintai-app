<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Taux par type de shift (tranches horaires) : même historique par date d'effet que `taux_horaires`, mais pour un type.
 * Une minute couverte par un type qui a un taux ici est payée à ce taux ; sinon au taux de base de l'employé.
 * Table à part (et non une colonne de `taux_horaires`) : le taux de base n'est jamais touché par ces lignes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taux_horaires_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('shift_type_id')->constrained('shift_types')->cascadeOnDelete();
            $table->unsignedInteger('montant');
            // Premier jour (local au magasin) où le taux s'applique ; comparé à shifts.date_locale.
            $table->date('effectif_du');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'store_id', 'shift_type_id', 'effectif_du'], 'taux_types_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taux_horaires_types');
    }
};
