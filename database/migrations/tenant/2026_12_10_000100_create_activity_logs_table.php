<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'activité de l'organisation : qui (user_id), quoi (action), sur quoi (sujet), dans quel magasin, quand.
 * Volontairement sans clé étrangère : l'historique survit à la suppression d'un magasin ou d'un utilisateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 60);
            $table->string('sujet_type', 30)->nullable();
            $table->unsignedBigInteger('sujet_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->text('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('created_at');
            $table->index('user_id');
            $table->index('action');
            $table->index('store_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
