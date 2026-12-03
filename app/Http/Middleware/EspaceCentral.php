<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde de l'espace du super-admin : n'existe qu'en mode SaaS et sur un **domaine central**
 * (`KINTAI_CENTRAL_DOMAINS`) ; partout ailleurs (domaine d'une organisation, auto-hébergé) la réponse est
 * un 404, comme si ces pages n'existaient pas. Donne aussi à la session de cet espace son propre nom de
 * cookie et sa propre table (centrale) : ce middleware passe avant StartSession (priorité déclarée dans
 * TenancyServiceProvider).
 */
final class EspaceCentral
{
    public const COOKIE = '_super_admin';

    /** Table de sessions de la base centrale (la table `sessions` n'existe que dans les bases des organisations). */
    public const TABLE_SESSIONS = 'super_admin_sessions';

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('kintai.mode') === 'saas', 404);
        abort_unless(in_array(strtolower($request->getHost()), array_map('strtolower', (array) config('tenancy.central_domains')), true), 404);

        $cookieInitial = (string) config('session.cookie');
        $tableInitiale = (string) config('session.table');
        config(['session.cookie' => $cookieInitial.self::COOKIE, 'session.table' => self::TABLE_SESSIONS]);
        $this->reinitialiserSession();

        try {
            return $next($request);
        } finally {
            config(['session.cookie' => $cookieInitial, 'session.table' => $tableInitiale]);
            $this->reinitialiserSession();
        }
    }

    /** Le Store de session et les gardes mémorisent le nom du cookie : on les reconstruit (voir ResolveOrganization). */
    private function reinitialiserSession(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        // Le redirecteur garde le Store de session de sa création : sans cela, les messages flash (erreurs, statut)
        // d'une requête suivante partiraient dans le Store de la précédente (processus long, tests).
        app()->forgetInstance('redirect');
        app('auth')->forgetGuards();
    }
}
