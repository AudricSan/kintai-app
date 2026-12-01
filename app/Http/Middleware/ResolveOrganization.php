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

        try {
            return $next($request);
        } finally {
            tenancy()->end();
        }
    }
}
