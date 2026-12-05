<?php

declare(strict_types=1);

namespace App\Onboarding;

/**
 * Résolution DNS d'un nom d'hôte (adresses IPv4 et IPv6). Classe à part pour que les tests
 * remplacent la résolution par une table fixe, sans jamais interroger un vrai serveur DNS.
 */
class ResolveurDns
{
    /** @return list<string> adresses IP du nom, liste vide si le nom ne se résout pas */
    public function adresses(string $hote): array
    {
        $adresses = [];

        $enregistrements = @dns_get_record($hote, DNS_A | DNS_AAAA);
        foreach (is_array($enregistrements) ? $enregistrements : [] as $enregistrement) {
            $ip = $enregistrement['ip'] ?? $enregistrement['ipv6'] ?? null;
            if (is_string($ip)) {
                $adresses[] = $ip;
            }
        }

        if ($adresses === []) {
            $ipv4 = @gethostbynamel($hote);
            $adresses = is_array($ipv4) ? $ipv4 : [];
        }

        return array_values(array_unique($adresses));
    }
}
