<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notes du bundle d'exemple, dans la base de chaque organisation où il est activé. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exemple_notes', function (Blueprint $table) {
            $table->id();
            $table->string('texte');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exemple_notes');
    }
};
