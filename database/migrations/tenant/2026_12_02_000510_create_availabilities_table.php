<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Disponibilités déclarées par un employé, par magasin et jour de la semaine. Information seulement : jamais bloquante. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            // 1 (lundi) à 7 (dimanche).
            $table->unsignedTinyInteger('jour_semaine');
            $table->boolean('disponible')->default(true);
            // Plage indicative (H:i) quand disponible ; vide = toute la journée.
            $table->string('heure_debut', 5)->nullable();
            $table->string('heure_fin', 5)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'store_id', 'jour_semaine']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availabilities');
    }
};
