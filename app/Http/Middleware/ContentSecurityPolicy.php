<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Politique de sécurité du contenu : un nonce aléatoire par requête.
 *
 * Les scripts ne sont autorisés que depuis le site lui-même ou avec ce nonce ;
 * `'unsafe-inline'` n'est jamais accordé aux scripts. Vite et Livewire reçoivent
 * le même nonce (Vite::useCspNonce), ainsi que les scripts inline du layout.
 */
final class ContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));

        app()->instance('csp.nonce', $nonce);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        // Une réponse peut poser sa propre politique (ex. image servie avec `default-src 'none'`) : on la respecte.
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->politique($nonce));
        }

        return $response;
    }

    private function politique(string $nonce): string
    {
        $source = "'self' 'nonce-{$nonce}'";
        $connexion = "'self'";

        // Serveur de développement Vite (fichier `public/hot`) : seulement en local.
        $hot = public_path('hot');
        if (app()->isLocal() && is_file($hot)) {
            $origine = trim((string) file_get_contents($hot));
            $source .= ' '.$origine;
            $connexion .= ' '.$origine.' '.preg_replace('#^http#', 'ws', $origine);
        }

        $directives = [
            "default-src 'self'",
            "script-src {$source}",
            "style-src {$source}",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src {$connexion}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];

        return implode('; ', $directives);
    }
}
