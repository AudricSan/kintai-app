<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Types de shift (Matin, Nuit…) et magasins où chacun est proposé. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_types', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('code', 50)->unique();
            // Heures locales du magasin au format H:i ; fin <= début = le shift finit le lendemain.
            $table->string('heure_debut', 5);
            $table->string('heure_fin', 5);
            $table->unsignedSmallInteger('pause_minutes')->default(0);
            // Couleur #RRGGBB (validée à l'écriture).
            $table->string('couleur', 7);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        // Aucune ligne pour un type = visible dans aucun magasin (jamais « tous »).
        Schema::create('shift_type_store', function (Blueprint $table) {
            $table->foreignId('shift_type_id')->constrained('shift_types')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->primary(['shift_type_id', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_type_store');
        Schema::dropIfExists('shift_types');
    }
};
