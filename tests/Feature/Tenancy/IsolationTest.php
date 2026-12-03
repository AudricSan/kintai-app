<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;

final class IsolationTest extends TenancyTestCase
{
    /** Deux organisations ont deux bases distinctes, sans fuite de données. */
    public function test_data_is_isolated_between_tenants(): void
    {
        $this->exigerSqlite();

        $a = $this->organisation('alpha', 'alpha.example.test');
        $b = $this->organisation('beta', 'beta.example.test');

        $this->assertFileExists($this->cheminBase($a));
        $this->assertFileExists($this->cheminBase($b));
        $this->assertNotSame($this->cheminBase($a), $this->cheminBase($b));

        $a->run(function (): void {
            DB::table('settings')->insert(['key' => 'couleur', 'value' => 'rouge']);
        });

        $a->run(fn () => $this->assertSame(1, DB::table('settings')->count()));
        $b->run(fn () => $this->assertSame(0, DB::table('settings')->count()));

        // La base centrale ne contient pas les tables des tenants.
        $this->assertFalse(Schema::hasTable('settings'));
    }

    /** Un domaine inconnu répond 404 (revue ciblée n°5). */
    public function test_unknown_domain_returns_404(): void
    {
        $this->organisation('alpha', 'alpha.example.test');
        Route::middleware('organization')->get('/login', fn () => 'ok');

        $this->get('http://inconnu.example.test/login')->assertNotFound();
    }

    /** Une organisation suspendue ne peut plus accéder à la connexion (revue ciblée n°1). */
    public function test_suspended_organization_cannot_login(): void
    {
        $this->organisation('alpha', 'alpha.example.test', Organization::STATUT_SUSPENDED);
        Route::middleware('organization')->get('/login', fn () => 'ok');

        $this->get('http://alpha.example.test/login')->assertForbidden();
    }

    /** Le domaine résout la bonne organisation, sans tenir compte de la casse. */
    public function test_domain_resolves_the_matching_organization(): void
    {
        $this->organisation('alpha', 'Alpha.Example.Test');
        $this->organisation('beta', 'beta.example.test');
        Route::middleware('organization')->get('/login', fn () => tenant('slug'));

        $this->get('http://ALPHA.example.test/login')->assertOk()->assertSee('alpha');
        $this->get('http://beta.example.test/login')->assertOk()->assertSee('beta');
        $this->assertNull(tenant());
    }

    /** Une route tenant sur un domaine central répond 404, sans toucher à la base centrale. */
    public function test_tenant_route_on_central_domain_returns_404(): void
    {
        $this->organisation('alpha', 'alpha.example.test');
        Route::middleware('organization')->get('/login', fn () => 'ok');

        $this->get('http://localhost/login')->assertNotFound();
    }

    /** Les domaines centraux se lisent dans KINTAI_CENTRAL_DOMAINS (liste séparée par des virgules). */
    public function test_central_domains_are_read_from_env(): void
    {
        putenv('KINTAI_CENTRAL_DOMAINS= app.example.test , admin.example.test');

        try {
            $config = require config_path('tenancy.php');
        } finally {
            putenv('KINTAI_CENTRAL_DOMAINS');
        }

        $this->assertSame(['app.example.test', 'admin.example.test'], $config['central_domains']);
    }

    /** Le statut vaut « active » par défaut. */
    public function test_status_defaults_to_active(): void
    {
        $organization = Organization::create(['nom' => 'Alpha', 'slug' => 'alpha']);

        $this->assertTrue($organization->isActive());
        $this->assertSame('active', $organization->fresh()?->statut);
        $organization->delete();
    }

    /** Le mode auto-hébergé démarre avec une seule organisation, sans domaine configuré. */
    public function test_single_tenant_mode_boots_without_domain_config(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        $this->organisation('maison');
        Route::middleware('organization')->get('/login', fn () => tenant('slug'));

        $this->get('http://nimporte.quoi.test/login')->assertOk()->assertSee('maison');
    }

    /** Le mode auto-hébergé refuse une seconde organisation. */
    public function test_single_tenant_mode_rejects_a_second_organization(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        $this->organisation('maison');

        $this->expectException(LogicException::class);
        $this->organisation('autre');
    }

    /** Auto-hébergé sans organisation installée : 503, pas de devinette. */
    public function test_single_tenant_mode_without_organization_returns_503(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        Route::middleware('organization')->get('/login', fn () => 'ok');

        $this->get('http://x.example.test/login')->assertStatus(503);
    }
}
