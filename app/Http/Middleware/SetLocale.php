<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Reglages\ReglagesInstance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fixe la langue de la requête : préférence de l'utilisateur connecté,
 * à défaut session, à défaut cookie, à défaut langue par défaut de l'application.
 */
final class SetLocale
{
    public const COOKIE = 'kintai_locale';

    public function handle(Request $request, Closure $next): Response
    {
        // Repart toujours de la langue par défaut : en worker long (Octane, tests), la langue
        // d'une requête précédente ne doit pas fuiter sur celle-ci.
        // Langue par défaut : celle réglée par l'organisation (Administration > Réglages), sinon celle de l'installation.
        $defaut = tenancy()->initialized ? app(ReglagesInstance::class)->texte(ReglagesInstance::LANGUE) : '';
        app()->setLocale(self::isSupported($defaut) ? $defaut : (string) app('kintai.default_locale'));

        $user = $request->user();
        $candidates = [
            $user instanceof User ? $user->locale : null,
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->cookie(self::COOKIE),
        ];

        foreach ($candidates as $locale) {
            if (is_string($locale) && self::isSupported($locale)) {
                app()->setLocale($locale);
                break;
            }
        }

        return $next($request);
    }

    public static function isSupported(string $locale): bool
    {
        return array_key_exists($locale, self::supported());
    }

    /** @return array<string, string> code => nom natif */
    public static function supported(): array
    {
        /** @var array<string, string> */
        return config('kintai.locales');
    }
}
