<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * Base d'organisation dont le schéma est en retard (table manquante après une mise à jour
 * dont `php artisan kintai:tenants:migrate` n'a pas encore été lancé pour cette organisation).
 * Réponse 503 explicite pour cette organisation, au lieu d'une 500 générale.
 */
final class SchemaEnRetard
{
    /** Vrai si l'erreur vient d'une table absente pendant qu'une organisation est initialisée. */
    public static function concerne(Throwable $e): bool
    {
        if (! $e instanceof QueryException || ! tenancy()->initialized) {
            return false;
        }

        // 42S02 : MySQL/MariaDB ; 42P01 : PostgreSQL ; SQLite : HY000 avec ce message.
        return in_array($e->getCode(), ['42S02', '42P01'], true)
            || str_contains($e->getMessage(), 'no such table');
    }

    public static function reponse(Request $request, ?Throwable $e = null): SymfonyResponse
    {
        Log::warning('Schéma de la base de l\'organisation en retard : migrer avec kintai:tenants:migrate.', [
            'organization' => tenant()?->getTenantKey(),
            // Le message contient la table manquante : indispensable pour distinguer un retard de migration d'un vrai bug.
            'erreur' => $e?->getMessage(),
        ]);

        $message = __('tenancy.updating');
        $entetes = ['Retry-After' => '60'];

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 503, $entetes);
        }

        return response($message, 503, $entetes + ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
