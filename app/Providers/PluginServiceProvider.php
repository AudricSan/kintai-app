<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\PermissionCatalog;
use App\Plugins\BundleActivations;
use App\Plugins\BundleLoader;
use App\Plugins\Host;
use App\Plugins\TrustPolicy;
use Illuminate\Support\ServiceProvider;
use Kintai\Contract\PluginHost;

/**
 * Point d'extension minimal : découvre et charge les bundles. Un bundle en échec est désactivé et
 * journalisé, il ne fait jamais échouer le démarrage (voir BundleLoader).
 */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Nouvelle application = nouveau catalogue (les extensions de permissions sont statiques).
        PermissionCatalog::reinitialiser();

        $this->app->singleton(TrustPolicy::class);
        $this->app->singleton(BundleLoader::class);
        $this->app->singleton(PluginHost::class, Host::class);

        // Activations lues dans la base de l'organisation : mémorisées par requête seulement.
        $this->app->scoped(BundleActivations::class);
    }

    public function boot(): void
    {
        /** @var list<string> $dossiers */
        $dossiers = array_values((array) config('kintai.plugins.dossiers'));

        $this->app->make(BundleLoader::class)->charger($dossiers);
    }
}
