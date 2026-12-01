<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Http\Middleware\ResolveOrganization;
use Illuminate\Routing\Router;
use Tests\TestCase;

final class RouteGuardTest extends TestCase
{
    /** URIs des routes centrales déclarées (sans résolution d'organisation). */
    private const ROUTES_CENTRALES = [
        'up', // sonde de santé, exemptée dans le middleware
        'storage/{path}', // service des fichiers du disque local (hors tenant)
    ];

    /** Toute route qui n'est pas déclarée centrale doit passer par ResolveOrganization. */
    public function test_every_non_central_route_has_the_tenant_middleware(): void
    {
        $router = $this->app->make(Router::class);
        $sansMiddleware = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            // Assets statiques de Livewire (URI hachée `livewire-<hash>/...`) : pas de tenant.
            if (in_array($route->uri(), self::ROUTES_CENTRALES, true) || str_starts_with($route->uri(), 'livewire-')) {
                continue;
            }

            $middlewares = $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());

            if (! in_array(ResolveOrganization::class, $middlewares, true)) {
                $sansMiddleware[] = $route->uri();
            }
        }

        $this->assertSame([], $sansMiddleware, 'Routes sans résolution d\'organisation : '.implode(', ', $sansMiddleware));
    }
}
