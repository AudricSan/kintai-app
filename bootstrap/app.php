<?php

use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EspaceCentral;
use App\Http\Middleware\MaintenanceOrganisation;
use App\Http\Middleware\RefuserEcritureLectureSeule;
use App\Http\Middleware\RequireBundle;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SuperAdminConnecte;
use App\Http\Middleware\TrustProxies;
use App\Tenancy\SchemaEnRetard;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'organization' => ResolveOrganization::class,
            'permission' => RequirePermission::class,
            'bundle' => RequireBundle::class,
            'maintenance' => MaintenanceOrganisation::class,
            'central' => EspaceCentral::class,
            'super-admin' => SuperAdminConnecte::class,
            'jeton.ecriture' => RefuserEcritureLectureSeule::class,
        ]);

        // Proxys de confiance : configurables (KINTAI_TRUSTED_PROXIES), aucun par défaut.
        $middleware->replace(BaseTrustProxies::class, TrustProxies::class);

        // Toute route web est tenant par défaut ; une route centrale doit
        // s'exclure explicitement (->withoutMiddleware) et être listée dans le test de garde.
        $middleware->appendToGroup('web', ResolveOrganization::class);

        // La langue dépend de la session et de l'utilisateur : après StartSession et l'authentification.
        $middleware->appendToGroup('web', SetLocale::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, SetLocale::class);

        // Maintenance de l'organisation : après la session (utilisateur connu) et la langue (message traduit).
        $middleware->appendToGroup('web', MaintenanceOrganisation::class);

        // Auto-hébergé : seul l'hôte d'APP_URL est accepté (pas d'empoisonnement par en-tête Host forgé).
        // SaaS : les hôtes sont les domaines des organisations, déjà filtrés par ResolveOrganization (404).
        // Inactif en environnement local et en tests (comportement de Laravel).
        $middleware->trustHosts(
            at: function (): array {
                $hote = parse_url((string) config('app.url'), PHP_URL_HOST);

                return config('kintai.mode') === 'selfhosted' && is_string($hote) ? ['^'.preg_quote($hote).'$'] : [];
            },
            subdomains: false,
        );

        // Nonce CSP sur toutes les réponses, pages d'erreur comprises.
        $middleware->append(ContentSecurityPolicy::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Schéma d'une organisation en retard (table manquante) : 503 explicite pour elle, pas une 500.
        $exceptions->render(
            fn (QueryException $e, Request $request) => SchemaEnRetard::concerne($e) ? SchemaEnRetard::reponse($request, $e) : null,
        );

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
