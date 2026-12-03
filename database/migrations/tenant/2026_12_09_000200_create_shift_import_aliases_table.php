<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alias d'import Excel : par magasin, un nom tel qu'écrit dans la grille renvoie à un employé. Table du tenant
 * (base de l'organisation), comme toutes les données métier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_import_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // Nom tel que lu (affichage) et sa forme normalisée (clé de recherche).
            $table->string('nom_excel');
            $table->string('nom_normalise');
            $table->timestamps();

            $table->unique(['store_id', 'nom_normalise']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_import_aliases');
    }
};
