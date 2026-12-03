<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Taux horaire d'un employé dans un magasin, historisé par date d'effet : on ajoute une ligne à chaque
 * changement, on n'écrase jamais l'ancien taux (le coût d'un shift passé ne bouge donc pas).
 * Montant entier dans la plus petite unité de la devise (le yen n'a pas de décimales).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taux_horaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->unsignedInteger('montant');
            // Premier jour (local au magasin) où le taux s'applique ; comparé à shifts.date_locale.
            $table->date('effectif_du');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'store_id', 'effectif_du']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taux_horaires');
    }
};
