<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifie l'organisation de la requête et bascule sur sa base.
 *
 * - auto-hébergé : l'unique organisation, sans condition de domaine ;
 * - saas : résolution par domaine ; domaine central ou inconnu = 404 ;
 *   organisation suspendue = 403.
 */
final class ResolveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        // Sonde de santé : exception explicite, elle ne touche à aucune base.
        if ($request->is('up')) {
            return $next($request);
        }

        if (config('kintai.mode') === 'selfhosted') {
            $organization = Organization::query()->first();

            // Pas encore installé : on ne devine rien.
            abort_if($organization === null, 503, 'Aucune organisation installée.');
        } else {
            $host = strtolower($request->getHost());

            // Une route tenant n'a jamais à travailler sur la base centrale :
            // les routes centrales se déclarent avec ->withoutMiddleware(ResolveOrganization::class).
            abort_if(in_array($host, (array) config('tenancy.central_domains'), true), 404);

            $organization = Organization::query()->where('domaine', $host)->first();

            abort_if($organization === null, 404);
        }

        abort_unless($organization->isActive(), 403, 'Organisation suspendue.');

        tenancy()->initialize($organization);

        // Trace l'organisation dans tous les logs de la requête (les logs eux-mêmes restent partagés).
        Context::add('organization', $organization->getTenantKey());

        // Cookie de session propre à l'organisation (revue d'isolation) : le nom entre dans
        // la signature du cookie chiffré, donc un cookie d'une autre organisation est
        // illisible ici, même renommé. Ce middleware doit passer avant StartSession : ordre imposé par
        // prependToMiddlewarePriority() dans TenancyServiceProvider, vérifié par LoginTest.
        $cookieInitial = config('session.cookie');
        config(['session.cookie' => $cookieInitial.'_'.$organization->getTenantKey()]);
        $this->reinitialiserSession();

        try {
            return $next($request);
        } finally {
            config(['session.cookie' => $cookieInitial]);
            $this->reinitialiserSession();
            Context::forget('organization');
            tenancy()->end();
        }
    }

    /**
     * Le Store de session mémorise son nom à sa création, et les gardes d'authentification
     * mémorisent le Store : on les oublie pour qu'ils soient reconstruits avec le nom de cookie
     * de l'organisation (indispensable en worker long, ex. Octane, comme dans les tests).
     */
    private function reinitialiserSession(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        app('auth')->forgetGuards();
    }
}
