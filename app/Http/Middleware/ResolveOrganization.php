<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifie l'organisation de la requête et bascule sur sa base.
 *
 * - auto-hébergé : l'unique organisation, sans condition de domaine ;
 * - saas : résolution par domaine ; domaine central = pas de tenant ;
 *   domaine inconnu = 404 ; organisation suspendue = 403.
 */
final class ResolveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('kintai.mode') === 'selfhosted') {
            $organization = Organization::query()->first();

            // Pas encore installé : on ne devine rien.
            abort_if($organization === null, 503, 'Aucune organisation installée.');
        } else {
            $host = strtolower($request->getHost());

            if (in_array($host, (array) config('tenancy.central_domains'), true)) {
                return $next($request);
            }

            $organization = Organization::query()->where('domaine', $host)->first();

            abort_if($organization === null, 404);
        }

        abort_unless($organization->isActive(), 403, 'Organisation suspendue.');

        tenancy()->initialize($organization);

        try {
            return $next($request);
        } finally {
            tenancy()->end();
        }
    }
}
