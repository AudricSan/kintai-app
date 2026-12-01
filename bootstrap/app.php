<?php

use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'organization' => ResolveOrganization::class,
        ]);

        // Toute route web est tenant par défaut ; une route centrale doit
        // s'exclure explicitement (->withoutMiddleware) et être listée dans le test de garde.
        $middleware->appendToGroup('web', ResolveOrganization::class);

        // La langue dépend de la session et de l'utilisateur : après StartSession et l'authentification.
        $middleware->appendToGroup('web', SetLocale::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, SetLocale::class);

        // Nonce CSP sur toutes les réponses, pages d'erreur comprises.
        $middleware->append(ContentSecurityPolicy::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
