<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Une organisation dont le schéma est en retard répond 503, pas une 500 ; les autres ne sont pas touchées. */
final class SchemaEnRetardTest extends TenancyTestCase
{
    public function test_missing_sessions_table_gives_a_503_for_that_organization_only(): void
    {
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->organisation('beta', 'beta.example.test');
        Route::middleware('web')->get('/_page', fn () => 'ok');

        // Base d'une organisation antérieure à la mise à jour : pas de table sessions.
        $alpha->run(fn () => Schema::dropIfExists('sessions'));

        $this->get('http://alpha.example.test/_page')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '60')
            ->assertSee('Mise à jour en cours');

        $this->get('http://beta.example.test/_page')->assertOk();
    }

    public function test_other_database_errors_are_not_masked(): void
    {
        $this->organisation('alpha', 'alpha.example.test');
        Route::middleware('web')->get('/_boom', fn () => DB::select('select * from table_inexistante_ailleurs where'));

        // Une erreur SQL qui n'est pas une table manquante reste une 500.
        $this->get('http://alpha.example.test/_boom')->assertStatus(500);
    }
}
