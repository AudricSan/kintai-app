<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Plugins\BundleActivations;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les routes d'un bundle existent pour toutes les organisations (elles sont enregistrées au démarrage),
 * mais ne répondent que là où le bundle est actif : 404 sinon, comme si la page n'existait pas.
 * À placer après la résolution de l'organisation.
 */
final class RequireBundle
{
    public function __construct(private readonly BundleActivations $activations) {}

    public function handle(Request $request, Closure $next, string $slug): Response
    {
        abort_unless($this->activations->estActif($slug), 404);

        return $next($request);
    }
}
