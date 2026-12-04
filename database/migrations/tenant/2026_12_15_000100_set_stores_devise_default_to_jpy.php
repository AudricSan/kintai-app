<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le coût d'un shift s'affiche dans la devise de son magasin, et les montants de coût sont saisis en yens : le défaut
 * « EUR » de `stores.devise` faussait l'affichage. Le défaut devient « JPY » et les magasins encore en « EUR » (valeur
 * par défaut jamais choisie) passent à « JPY », suppressions douces comprises. Un magasin qui a une autre devise
 * est laissé tel quel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('devise', 3)->default('JPY')->change();
        });

        DB::table('stores')->where('devise', 'EUR')->update(['devise' => 'JPY']);
    }

    /** Remet l'ancien défaut ; les devises déjà converties ne sont pas rétablies (on ne sait plus lesquelles valaient « EUR »). */
    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('devise', 3)->default('EUR')->change();
        });
    }
};
