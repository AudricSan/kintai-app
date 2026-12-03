<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Magasins d'une organisation. Suppression douce : l'historique garde son magasin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('code')->unique();
            // Identifiant IANA (Europe/Paris) : sert à convertir les horaires saisis en UTC.
            $table->string('fuseau', 64);
            $table->string('devise', 3)->default('EUR');
            // Premier jour de la semaine : 1 (lundi) à 7 (dimanche).
            $table->unsignedTinyInteger('semaine_debut')->default(1);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
