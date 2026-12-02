<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Http\Middleware\EspaceCentral;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Routing\Router;
use Tests\TestCase;

final class RouteGuardTest extends TestCase
{
    /** URIs des routes centrales déclarées (sans résolution d'organisation). */
    private const ROUTES_CENTRALES = [
        'up', // sonde de santé, exemptée dans le middleware
        'api/cron/sauvegarde', // ordonnanceur externe : toute l'installation, jeton Bearer (CronController)
    ];

    /** Toute route qui n'est pas déclarée centrale doit passer par ResolveOrganization. */
    public function test_every_non_central_route_has_the_tenant_middleware(): void
    {
        $router = $this->app->make(Router::class);
        $sansMiddleware = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            // Assets statiques de Livewire (scripts, cartes, CSS/JS de composants) : pas de tenant.
            // Update, upload-file et preview-file restent soumis à la règle (ils touchent aux données).
            if (in_array($route->uri(), self::ROUTES_CENTRALES, true) || $this->estAssetLivewire($route->uri())) {
                continue;
            }

            // Espace du super-admin : routes centrales, mais jamais sans la garde de domaine central et de mode SaaS.
            if (str_starts_with($route->uri(), 'super-admin')) {
                $this->assertContains(
                    EspaceCentral::class,
                    $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()),
                    'Route du super-admin sans garde de domaine central : '.$route->uri(),
                );
                $this->assertNotContains(ResolveOrganization::class, $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()));

                continue;
            }

            $middlewares = $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());

            if (! in_array(ResolveOrganization::class, $middlewares, true)) {
                $sansMiddleware[] = $route->uri();
            }
        }

        $this->assertSame([], $sansMiddleware, 'Routes sans résolution d\'organisation : '.implode(', ', $sansMiddleware));
    }

    /** Les endpoints Livewire qui exécutent du code ou lisent des fichiers doivent être tenant. */
    public function test_livewire_data_endpoints_are_tenant_routes(): void
    {
        $router = $this->app->make(Router::class);
        $trouves = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            foreach (['/update', '/upload-file', '/preview-file/'] as $fin) {
                if (str_starts_with($route->uri(), 'livewire-') && str_contains($route->uri(), $fin)) {
                    $trouves[$fin] = in_array(
                        ResolveOrganization::class,
                        $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()),
                        true,
                    );
                }
            }
        }

        $this->assertSame(['/update' => true, '/upload-file' => true, '/preview-file/' => true], $trouves);
    }

    private function estAssetLivewire(string $uri): bool
    {
        return str_starts_with($uri, 'livewire-')
            && (preg_match('/\.(js|map|css)$/', $uri) === 1 || str_contains($uri, '/css/') || str_contains($uri, '/js/'));
    }
}
