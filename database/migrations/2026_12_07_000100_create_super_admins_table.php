<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super-administrateurs de la plateforme SaaS : identité **centrale**, sans lien avec les utilisateurs
 * des organisations (qui vivent dans leurs propres bases). Ils gèrent les organisations, jamais leurs données.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('actif')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        // Sessions de l'espace central, dans une table à part : la table `sessions` n'existe que dans la base de chaque
        // organisation (isolation), jamais dans la centrale. EspaceCentral pointe `session.table` ici.
        Schema::create('super_admin_sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('super_admin_sessions');
        Schema::dropIfExists('super_admins');
    }
};
