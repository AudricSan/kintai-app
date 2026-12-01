<?php

namespace App\Providers;

use App\Models\Organization;
use Illuminate\Auth\Notifications\ResetPassword;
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
        // Lien de réinitialisation : jamais construit depuis l'en-tête Host de la requête (url() s'y fie,
        // et en auto-hébergé n'importe quel Host est accepté). Base = domaine de l'organisation en SaaS,
        // APP_URL en auto-hébergé.
        ResetPassword::createUrlUsing(function (object $user, string $token): string {
            $email = method_exists($user, 'getEmailForPasswordReset') ? (string) $user->getEmailForPasswordReset() : '';

            return self::baseUrlPublique().route('password.reset', ['token' => $token, 'email' => $email], false);
        });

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

    /** URL publique de base (sans slash final) pour les liens envoyés par e-mail. */
    public static function baseUrlPublique(): string
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $organisation = tenant();
        $domaine = $organisation instanceof Organization ? $organisation->domaine : null;

        if (config('kintai.mode') === 'saas' && $domaine !== null && $domaine !== '') {
            $schema = parse_url($appUrl, PHP_URL_SCHEME) ?: 'https';

            return $schema.'://'.$domaine;
        }

        return $appUrl;
    }
}
