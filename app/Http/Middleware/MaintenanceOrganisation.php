<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Permissions;
use App\Models\User;
use App\Reglages\ReglagesInstance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mode maintenance de l'organisation (réglage « maintenance.actif ») : 503 pour tous, sauf pour qui détient
 * `admin.settings` (le propriétaire par défaut : pas de verrouillage possible). Les invités gardent la connexion
 * (page, Livewire) pour que le propriétaire puisse se connecter ; un utilisateur connecté sans le droit est déconnecté.
 * Distinct de `ModeMaintenance` (mises à jour : `artisan down`, toute l'installation).
 * Paramètre facultatif : la garde (`maintenance:api`).
 */
final class MaintenanceOrganisation
{
    public function __construct(private readonly ReglagesInstance $reglages) {}

    public function handle(Request $request, Closure $next, ?string $garde = null): Response
    {
        // Routes centrales (super-admin) : aucune organisation, rien à bloquer.
        if (! tenancy()->initialized || ! $this->reglages->maintenanceActive()) {
            return $next($request);
        }

        $utilisateur = $request->user($garde);

        if ($utilisateur instanceof User && Permissions::allows($utilisateur, 'admin.settings')) {
            return $next($request);
        }

        if ($garde === null) {
            if ($request->routeIs('pwa.*', 'locale.update')) {
                return $next($request);
            }

            if ($utilisateur === null && ($request->routeIs('login', 'password.*') || $request->hasHeader('X-Livewire'))) {
                return $next($request);
            }

            if ($utilisateur !== null) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        $message = $this->reglages->texte(ReglagesInstance::MAINTENANCE_MESSAGE, __('settings.maintenance_default'));

        if ($garde !== null || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json(['message' => $message], 503, ['Retry-After' => '300']);
        }

        return response()->view('maintenance', ['message' => $message], 503, ['Retry-After' => '300']);
    }
}
