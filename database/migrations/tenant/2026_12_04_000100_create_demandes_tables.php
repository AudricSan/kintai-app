<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moteur de demandes : une demande générique (type fourni par un bundle, données libres validées par le type)
 * et son historique d'audit. Pas de suppression en cascade vers les utilisateurs et les magasins : une demande
 * décidée est une trace qui ne disparaît pas en silence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demandes', function (Blueprint $table) {
            $table->id();
            // Identifiant global du type : `<slug du bundle>.<clé du type>`.
            $table->string('type', 100);
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('store_id')->constrained('stores');
            $table->string('statut', 20);
            $table->json('donnees');
            $table->foreignId('decide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('soumise_le')->nullable();
            $table->dateTime('decide_le')->nullable();
            $table->text('commentaire_decision')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'statut']);
            $table->index(['store_id', 'statut', 'type']);
        });

        Schema::create('demande_evenements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demande_id')->constrained('demandes')->cascadeOnDelete();
            $table->foreignId('acteur_id')->nullable()->constrained('users')->nullOnDelete();
            // Nul à la création de la demande.
            $table->string('de_statut', 20)->nullable();
            $table->string('vers_statut', 20);
            $table->text('commentaire')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('demande_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demande_evenements');
        Schema::dropIfExists('demandes');
    }
};
