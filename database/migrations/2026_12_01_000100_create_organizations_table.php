<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Table centrale : une ligne par organisation (tenant). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('nom');
            $table->string('slug')->unique();
            $table->string('domaine')->nullable()->unique();
            $table->string('statut')->default('active'); // active | suspended
            $table->timestamps();
            // Données internes de stancl/tenancy (nom de la base, etc.).
            $table->json('data')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
