<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\SuperAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige un super-admin connecté **et actif** (garde `super_admin`, distincte de la garde des utilisateurs
 * d'organisation : une session d'organisation n'ouvre jamais cet espace). Un compte désactivé depuis la
 * connexion est déconnecté à la requête suivante.
 */
final class SuperAdminConnecte
{
    public function handle(Request $request, Closure $next): Response
    {
        $garde = Auth::guard('super_admin');
        $admin = $garde->user();

        if (! $admin instanceof SuperAdmin || ! $admin->actif) {
            if ($admin instanceof SuperAdmin) {
                $garde->logout();
                $request->session()->invalidate();
            }

            return redirect()->route('super.login');
        }

        return $next($request);
    }
}
