<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Permissions;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accès à un écran : l'utilisateur détient la permission dans au moins un périmètre (global ou un magasin).
 * Le détail par magasin est revérifié par chaque composant à chaque action. À placer après `auth`.
 */
final class RequirePermission
{
    public function handle(Request $request, Closure $next, string $cle): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && Permissions::allowsAnywhere($user, $cle), 403);

        return $next($request);
    }
}
