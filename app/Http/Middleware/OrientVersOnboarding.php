<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Permissions;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Oriente le propriétaire vers l'assistant d'initialisation à sa première navigation, une seule fois par session
 * (drapeau posé au moment de la redirection, pour qu'il puisse quitter l'assistant). Ne touche ni aux requêtes
 * Livewire/AJAX/API ni aux routes de déconnexion, de profil, de langue ou PWA. L'URL « prévue » du login
 * (redirectIntended) est intacte : on ne redirige que la navigation GET qui suit.
 */
final class OrientVersOnboarding
{
    private const DRAPEAU = 'onboarding.oriente';

    /** Routes jamais redirigées (l'assistant lui-même, déconnexion, profil, langue, manifeste, service worker, page hors ligne). */
    private const ROUTES_EXCLUES = ['admin.onboarding', 'logout', 'super.logout', 'profile.edit', 'locale.update', 'pwa.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->doitRediriger($request)) {
            $request->session()->put(self::DRAPEAU, true);

            return redirect()->route('admin.onboarding');
        }

        return $next($request);
    }

    /** Vrai si l'utilisateur doit finir la configuration : permission globale et assistant ni terminé ni ignoré. */
    public static function configurationAFinir(?User $utilisateur): bool
    {
        if ($utilisateur === null || ! Permissions::allows($utilisateur, 'admin.onboarding')) {
            return false;
        }

        $etat = new EtatOnboarding;

        return ! $etat->termine() && ! $etat->ignore();
    }

    private function doitRediriger(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()
            || $request->hasHeader('X-Livewire') || $request->is('api/*')
            || $request->routeIs(...self::ROUTES_EXCLUES)
            || ! $request->hasSession() || $request->session()->has(self::DRAPEAU)) {
            return false;
        }

        /** @var User|null $utilisateur */
        $utilisateur = $request->user();

        return self::configurationAFinir($utilisateur);
    }
}
