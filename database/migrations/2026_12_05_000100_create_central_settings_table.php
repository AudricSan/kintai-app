<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réglages de l'installation (et non d'une organisation) : état de la licence, mises à jour.
 * Base centrale : une installation auto-hébergée a une seule licence, quel que soit le tenant courant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_settings');
    }
};
