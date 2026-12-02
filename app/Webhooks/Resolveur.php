<?php

declare(strict_types=1);

namespace App\Webhooks;

/** Résolution DNS d'un nom d'hôte (A et AAAA). Isolée pour pouvoir la remplacer en test. */
class Resolveur
{
    /** @return list<string> adresses IP du nom d'hôte (vide si introuvable) */
    public function adresses(string $hote): array
    {
        if (filter_var($hote, FILTER_VALIDATE_IP) !== false) {
            return [$hote];
        }

        $adresses = [];

        foreach (@dns_get_record($hote, DNS_A | DNS_AAAA) ?: [] as $ligne) {
            $ip = $ligne['ip'] ?? $ligne['ipv6'] ?? null;

            if (is_string($ip)) {
                $adresses[] = $ip;
            }
        }

        return array_values(array_unique($adresses));
    }
}
