<?php

declare(strict_types=1);

namespace App\Webhooks;

/**
 * Contrôle de l'adresse d'un webhook (protection contre les requêtes vers l'infrastructure interne, SSRF).
 *
 *  - SaaS : `https` obligatoire, aucun identifiant dans l'URL, et TOUTES les adresses résolues doivent être publiques
 *    (ni privées, ni locales, ni de liaison locale, ni de métadonnées cloud). L'adresse contrôlée est celle utilisée
 *    pour l'envoi (voir `adressePublique`), ce qui ferme la réécriture DNS entre contrôle et envoi.
 *  - Auto-hébergé : l'administrateur répond de son réseau ; le réseau local est autorisé (décision documentée) et
 *    `http` est toléré. Le schéma et la forme de l'URL restent contrôlés.
 */
final class CibleWebhook
{
    public function __construct(private readonly Resolveur $resolveur) {}

    /**
     * @return string|null clé de traduction de l'erreur, ou null si l'adresse est acceptable
     */
    public function erreur(string $url): ?string
    {
        $partie = parse_url($url);

        if ($partie === false || ! isset($partie['scheme'], $partie['host']) || isset($partie['user']) || isset($partie['pass'])) {
            return 'webhooks.error_url';
        }

        $saas = config('kintai.mode') === 'saas';
        $schema = strtolower($partie['scheme']);

        if (! in_array($schema, $saas ? ['https'] : ['https', 'http'], true)) {
            return $saas ? 'webhooks.error_https' : 'webhooks.error_url';
        }

        if ($saas && $this->adressePublique($partie['host']) === null) {
            return 'webhooks.error_private';
        }

        return null;
    }

    /**
     * Première adresse publique de l'hôte, ou null si l'hôte ne résout pas ou si UNE adresse résolue n'est pas publique.
     */
    public function adressePublique(string $hote): ?string
    {
        $hote = trim($hote, '[]');
        $adresses = $this->resolveur->adresses($hote);

        if ($adresses === []) {
            return null;
        }

        foreach ($adresses as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || $this->estLocaleIpv6($ip)) {
                return null;
            }
        }

        return $adresses[0];
    }

    /** Adresses IPv6 locales que le filtre de PHP laisse passer (liaison locale fe80::/10, mappées IPv4 ::ffff:0:0/96). */
    private function estLocaleIpv6(string $ip): bool
    {
        if (! str_contains($ip, ':')) {
            return false;
        }

        $binaire = inet_pton($ip);

        if ($binaire === false) {
            return true;
        }

        $premier = ord($binaire[0]);
        $second = ord($binaire[1]);

        // fe80::/10, fec0::/10 (obsolète), ::ffff:a.b.c.d (IPv4 mappée : la vérification IPv4 ne s'applique pas).
        return ($premier === 0xFE && ($second & 0xC0) >= 0x80)
            || str_starts_with($binaire, str_repeat("\0", 10)."\xff\xff");
    }
}
