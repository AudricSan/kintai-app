<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rôles, leurs permissions (clés du catalogue) et leur attribution aux utilisateurs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('slug')->unique();
            // Rôle système : ni supprimable ni modifiable (owner).
            $table->boolean('systeme')->default(false);
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            // Clé du catalogue : categorie.action (voir App\Auth\PermissionCatalog).
            $table->string('cle');
            $table->primary(['role_id', 'cle']);
        });

        Schema::create('role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            // Null = tous les magasins de l'organisation.
            $table->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $table->unique(['user_id', 'role_id', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_assignments');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
    }
};
