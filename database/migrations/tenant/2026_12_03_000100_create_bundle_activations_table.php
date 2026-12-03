<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bundles activés pour cette organisation. Une ligne par bundle (jamais supprimée : désactiver
 * passe `actif` à faux, les données du bundle restent). Le bundle peut ne plus être installé sur le
 * serveur : la ligne est alors ignorée avec un avertissement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bundle_activations', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->boolean('actif')->default(true);
            // Version du bundle au moment de l'activation (information, pas de contrainte).
            $table->string('version', 50)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bundle_activations');
    }
};
