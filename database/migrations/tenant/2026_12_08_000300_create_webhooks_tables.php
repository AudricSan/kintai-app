<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks sortants : points de terminaison de l'organisation (secret chiffré, événements abonnés) et journal
 * de leurs livraisons (statut, tentatives, code HTTP), purgé après 30 jours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100);
            $table->string('url', 500);
            $table->text('secret');
            // Liste JSON de noms d'événements, ou ["*"] pour tous.
            $table->text('evenements');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('evenement', 80);
            $table->text('charge');
            $table->string('statut', 20)->default('en_attente');
            $table->unsignedSmallInteger('tentatives')->default(0);
            $table->unsignedSmallInteger('code_http')->nullable();
            $table->string('erreur', 300)->nullable();
            $table->timestamps();
            $table->index(['webhook_endpoint_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};
