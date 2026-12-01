<?php

declare(strict_types=1);

namespace App\Tenancy;

use RuntimeException;

/**
 * Vérifie au démarrage que la configuration préserve l'isolation entre organisations.
 *
 * - SaaS : le cache et les sessions doivent être en `database` (tables dans la base de
 *   chaque organisation). Un pilote partagé (file, array, redis sans préfixe...) mélangerait
 *   les données des organisations. L'auto-hébergé n'a qu'une organisation : tout pilote convient.
 * - Toujours : si la file d'attente est en `database`, sa connexion doit être la base centrale,
 *   sinon les jobs partiraient dans la base du tenant courant.
 */
final class IsolationGuard
{
    public static function verifier(): void
    {
        if (config('kintai.mode') === 'saas') {
            foreach ([
                'CACHE_STORE' => [(string) config('cache.default'), 'cache.default'],
                'SESSION_DRIVER' => [(string) config('session.driver'), 'session.driver'],
            ] as $variable => [$valeur, $cle]) {
                // Le magasin de cache est désigné par son nom ; on vérifie son pilote.
                $pilote = $cle === 'cache.default'
                    ? (string) config("cache.stores.{$valeur}.driver")
                    : $valeur;

                if ($pilote !== 'database') {
                    throw new RuntimeException(
                        "Mode saas : {$variable} doit valoir « database » (actuellement « {$valeur} »). "
                        .'Tout autre pilote partagerait les données entre organisations.'
                    );
                }
            }
        }

        if (config('queue.default') === 'database') {
            $centrale = (string) config('tenancy.database.central_connection');
            $connexions = [
                'queue.connections.database.connection' => config('queue.connections.database.connection'),
                'queue.batching.database' => config('queue.batching.database'),
                'queue.failed.database' => config('queue.failed.database'),
            ];

            foreach ($connexions as $cle => $connexion) {
                if ($connexion !== $centrale) {
                    throw new RuntimeException(
                        "La file d'attente doit utiliser la connexion centrale « {$centrale} » ({$cle} = « ".(string) $connexion.' »).'
                    );
                }
            }
        }
    }
}
