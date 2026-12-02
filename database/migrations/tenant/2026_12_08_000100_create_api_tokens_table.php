<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jetons de l'API REST : un jeton appartient à un utilisateur de l'organisation (la table vit dans la base du
 * tenant, l'isolation est donc structurelle). Seul le hachage sha256 est conservé ; le jeton en clair n'est
 * montré qu'à la création.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nom', 100);
            $table->char('token_hash', 64)->unique();
            $table->boolean('lecture_seule')->default(false);
            $table->timestamp('expire_le')->nullable();
            $table->timestamp('dernier_usage_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
