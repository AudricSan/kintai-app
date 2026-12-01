<?php

namespace App\Providers;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Langue par défaut figée au démarrage : app()->setLocale() réécrit config('app.locale'),
        // on ne peut donc pas la relire plus tard (SetLocale la restaure à chaque requête).
        $this->app->instance('kintai.default_locale', (string) config('app.locale'));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Laravel ne replie pas les clés JSON manquantes sur la langue de repli (seuls les
        // fichiers PHP le sont) : une clé absente de en.json ou ja.json doit afficher le français.
        Lang::handleMissingKeysUsing(function (string $cle, array $remplacements, ?string $locale, bool $avecRepli): string {
            $langueRepli = (string) config('app.fallback_locale');

            if (! $avecRepli || $locale === null || $locale === $langueRepli) {
                return $cle;
            }

            // Le repli ne boucle pas : demandé sans repli, il renvoie la clé si elle manque aussi.
            return Lang::get($cle, [], $langueRepli, false);
        });
    }
}
