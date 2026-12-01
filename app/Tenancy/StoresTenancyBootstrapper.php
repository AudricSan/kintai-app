<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Cache\CacheManager;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\RateLimiter as RateLimiterFacade;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Isole cache et sessions par organisation avec le pilote `database` : les tables
 * `cache`, `cache_locks` et `sessions` sont dans la base de chaque tenant.
 *
 * Les gestionnaires de cache et de session gardent en mémoire le magasin créé, et
 * donc l'objet de connexion qu'il a reçu. Sans oubli à chaque bascule, le magasin
 * d'une organisation resterait utilisé pour la suivante, ou pour le contexte central
 * (worker, tests, Octane). On les oublie ici, à l'entrée comme à la sortie, avec les
 * services construits dessus (limiteur de débit, gardes d'authentification).
 */
final class StoresTenancyBootstrapper implements TenancyBootstrapper
{
    public function __construct(private readonly CacheManager $cache) {}

    public function bootstrap(Tenant $tenant): void
    {
        $this->oublier();
    }

    public function revert(): void
    {
        $this->oublier();
    }

    private function oublier(): void
    {
        $magasin = (string) config('cache.default');

        // Les autres pilotes (array en tests, redis...) ne dépendent pas de la connexion du tenant.
        if (config("cache.stores.{$magasin}.driver") === 'database') {
            $this->cache->forgetDriver($magasin);
            app()->forgetInstance('cache.store');
            app()->forgetInstance(RateLimiter::class);
            RateLimiterFacade::clearResolvedInstance(RateLimiter::class);
        }

        if (config('session.driver') === 'database') {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            app('auth')->forgetGuards();
        }
    }
}
