<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Adresse postale (facultative) d'un magasin, saisie par l'assistant d'initialisation. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('adresse_rue')->nullable();
            $table->string('adresse_ville')->nullable();
            $table->string('adresse_code_postal', 20)->nullable();
            $table->string('adresse_pays', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['adresse_rue', 'adresse_ville', 'adresse_code_postal', 'adresse_pays']);
        });
    }
};
