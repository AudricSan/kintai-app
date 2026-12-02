<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Appartenance d'un utilisateur à un magasin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_user', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // Code propre au magasin (badge, pointeuse), unique dans ce magasin.
            $table->string('code_employe_magasin')->nullable();
            $table->boolean('actif')->default(true);
            $table->primary(['store_id', 'user_id']);
            $table->unique(['store_id', 'code_employe_magasin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_user');
    }
};
