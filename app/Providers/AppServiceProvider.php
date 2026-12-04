<?php

namespace App\Providers;

use App\Admin\RegistreActionsBundles;
use App\Api\JetonsApi;
use App\Auth\DetenteursMagasinNoyau;
use App\Auth\DroitsMagasinNoyau;
use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Auth\TenantSessionGuard;
use App\Demandes\ClotureDemandesNoyau;
use App\Demandes\Events\DemandeChangee;
use App\Demandes\NotifierChangement;
use App\Maj\Archive;
use App\Maj\ExecuteurCommandes;
use App\Maj\FabriqueSauvegarde;
use App\Maj\ModeMaintenance;
use App\Maj\ModeMaintenanceApplication;
use App\Maj\ProcessExecuteur;
use App\Maj\SauvegardeBase;
use App\Maj\StatutMaj;
use App\Maj\Updater;
use App\Maj\VerificateurSignature;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Notifications\NotificateurBundles;
use App\Services\Shifts\CalculCoutNoyau;
use App\Services\Shifts\DatabaseUserHasUpcomingShifts;
use App\Services\Shifts\EcritureShiftsNoyau;
use App\Services\UserHasUpcomingShifts;
use App\Webhooks\EmettreDemandeDecidee;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Kintai\Contract\Administration\ActionsAdminBundles;
use Kintai\Contract\Demandes\ClotureDemandes;
use Kintai\Contract\Droits\DetenteursMagasin;
use Kintai\Contract\Droits\DroitsMagasin;
use Kintai\Contract\Notifications\Notificateur as NotificateurContrat;
use Kintai\Contract\Salaires\CalculCout;
use Kintai\Contract\Shifts\EcritureShifts;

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

        // Messagerie de l'installation (.env), base sur laquelle `ConfigMail` superpose les réglages de chaque organisation.
        $this->app->instance('kintai.mail_defaut', [
            'from' => (array) config('mail.from'),
            'default' => (string) config('mail.default'),
            'smtp' => (array) config('mail.mailers.smtp'),
        ]);

        // Droits calculés une fois par requête (jamais dans le cache applicatif).
        $this->app->scoped(Permissions::class);

        // Point d'extension de l'écran des bundles : un gestionnaire optionnel y ajoute ses boutons (marché, installation).
        $this->app->singleton(ActionsAdminBundles::class, RegistreActionsBundles::class);

        // Services du contrat des bundles (révision 4) : un bundle les résout par le conteneur, sans importer le noyau.
        $this->app->bind(NotificateurContrat::class, NotificateurBundles::class);
        $this->app->bind(EcritureShifts::class, EcritureShiftsNoyau::class);

        // Service du contrat (révision 5) : coût des shifts, par la seule source de calcul du noyau.
        $this->app->bind(CalculCout::class, CalculCoutNoyau::class);

        // Services du contrat (révision 6) : droits par magasin et clôture de demandes, par le noyau.
        $this->app->bind(DroitsMagasin::class, DroitsMagasinNoyau::class);
        $this->app->bind(ClotureDemandes::class, ClotureDemandesNoyau::class);

        // Service du contrat (révision 7) : détenteurs d'une clé par magasin (recherche inverse de DroitsMagasin).
        $this->app->bind(DetenteursMagasin::class, DetenteursMagasinNoyau::class);

        // Mises à jour : exécuteur de commandes, maintenance, sauvegarde selon le pilote, vérification de signature.
        // Le code n'est remplacé que par la commande planifiée (jamais dans une requête web).
        $this->app->bind(ExecuteurCommandes::class, ProcessExecuteur::class);
        $this->app->bind(ModeMaintenance::class, ModeMaintenanceApplication::class);
        $this->app->bind(SauvegardeBase::class, fn (Application $app): SauvegardeBase => FabriqueSauvegarde::creer($app->make(ExecuteurCommandes::class)));
        $this->app->bind(VerificateurSignature::class, fn (): VerificateurSignature => new VerificateurSignature);
        $this->app->bind(Updater::class, fn (Application $app): Updater => new Updater(
            base_path(),
            $app->make(VerificateurSignature::class),
            new Archive,
            $app->make(SauvegardeBase::class),
            $app->make(ExecuteurCommandes::class),
            $app->make(ModeMaintenance::class),
            $app->make(StatutMaj::class),
        ));

        // Garde-fou de désactivation d'un employé : lit les vrais shifts à venir.
        $this->app->bind(UserHasUpcomingShifts::class, DatabaseUserHasUpcomingShifts::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Un seul contrôle d'accès : une capacité Gate par clé du catalogue. Sans magasin, seul un rôle
        // global compte ; avec un Store, un rôle global ou propre à ce magasin. Un invité est refusé
        // (le premier paramètre n'accepte pas null).
        // Les clés des bundles sont définies par le chargeur de bundles (BundleLoader), à leur enregistrement.
        foreach (PermissionCatalog::toutesConnues() as $cle) {
            Permissions::definirGate($cle);
        }

        // Notifications d'une demande : envoyées après validation de la transaction du moteur de demandes.
        Event::listen(DemandeChangee::class, [NotifierChangement::class, 'handle']);
        Event::listen(DemandeChangee::class, [EmettreDemandeDecidee::class, 'handle']);

        // @permission('cle') : permission détenue dans au moins un périmètre (global ou un magasin), pour le menu.
        // @can ne conviendrait pas : sans magasin il exige un rôle global et cacherait le menu aux managers d'un magasin.
        Blade::if('permission', fn (string $cle): bool => (($user = Auth::user()) instanceof User) && Permissions::allowsAnywhere($user, $cle));

        // Lien de réinitialisation : jamais construit depuis l'en-tête Host de la requête (url() s'y fie,
        // et en auto-hébergé n'importe quel Host est accepté). Base = domaine de l'organisation en SaaS,
        // APP_URL en auto-hébergé.
        ResetPassword::createUrlUsing(function (object $user, string $token): string {
            $email = method_exists($user, 'getEmailForPasswordReset') ? (string) $user->getEmailForPasswordReset() : '';

            return self::baseUrlPublique().route('password.reset', ['token' => $token, 'email' => $email], false);
        });

        // Mots de passe : 12 caractères minimum, casse mixte et chiffre ; contrôle des mots de passe
        // compromis (appel réseau à haveibeenpwned) seulement en production.
        PasswordRule::defaults(function (): PasswordRule {
            $regle = PasswordRule::min(12)->mixedCase()->numbers();

            return app()->isProduction() ? $regle->uncompromised() : $regle;
        });

        // Garde de session dont le cookie « se souvenir de moi » est propre à l'organisation.
        Auth::extend('session', function (Application $app, string $name, array $config): TenantSessionGuard {
            $garde = new TenantSessionGuard(
                $name,
                Auth::createUserProvider($config['provider'] ?? null),
                $app['session.store'],
                rehashOnLogin: (bool) $app['config']->get('hashing.rehash_on_login', true),
                timeboxDuration: (int) $app['config']->get('auth.timebox_duration', 200000),
                hashKey: (string) $app['config']->get('app.key'),
            );

            $garde->setCookieJar($app['cookie']);
            $garde->setDispatcher($app['events']);
            $garde->setRequest($app->refresh('request', $garde, 'setRequest'));

            if (isset($config['remember'])) {
                $garde->setRememberDuration($config['remember']);
            }

            return $garde;
        });

        // API REST : garde par jeton Bearer (sans session), puis plafond par organisation et par jeton (ou par IP).
        Auth::viaRequest('jeton', fn (Request $request): ?User => app(JetonsApi::class)->utilisateurDe($request));
        RateLimiter::for('api', function (Request $request): Limit {
            $jeton = $request->attributes->get(JetonsApi::ATTRIBUT);

            return Limit::perMinute((int) config('kintai.api.limite_par_minute'))
                ->by((string) tenant()?->getTenantKey().'|'.($jeton instanceof ApiToken ? 'jeton:'.$jeton->id : 'ip:'.$request->ip()));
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
