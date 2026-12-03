<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;

/**
 * Proxys de confiance lus dans la config (`kintai.trusted_proxies`, variable KINTAI_TRUSTED_PROXIES)
 * au moment de la requête : la config n'est pas encore chargée quand les middlewares sont déclarés.
 * Aucun proxy de confiance par défaut : request()->ip() est alors l'IP de la connexion.
 */
final class TrustProxies extends BaseTrustProxies
{
    /** @return array<int, string>|string|null */
    protected function proxies()
    {
        $proxies = config('kintai.trusted_proxies');

        return $proxies === [] ? null : $proxies;
    }
}
