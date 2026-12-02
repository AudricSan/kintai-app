<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Pwa\ServiceWorker;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Application installable (PWA) : manifeste, service worker (une route, pas un fichier : le nom du cache suit le build)
 * et page hors ligne. Routes d'organisation (le nom de l'application est celui de l'organisation).
 */
final class PwaController extends Controller
{
    public function manifeste(): JsonResponse
    {
        $nom = tenant('nom');
        $nom = is_string($nom) && $nom !== '' ? $nom : (string) config('app.name');

        return response()->json([
            'id' => '/',
            'name' => $nom,
            'short_name' => mb_substr($nom, 0, 12),
            'lang' => app()->getLocale(),
            'start_url' => route('home', [], false),
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#1d4ed8',
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }

    public function serviceWorker(ServiceWorker $worker): Response
    {
        return response($worker->contenu(route('pwa.offline', [], false)), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            // Toujours revalidé : c'est lui qui annonce le nouveau nom de cache après un déploiement.
            'Cache-Control' => 'no-cache, must-revalidate',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    /** Page publique et identique pour tous (elle est mise en cache par le worker) : aucune donnée d'utilisateur. */
    public function horsLigne(): View
    {
        return view('pwa.offline');
    }
}
