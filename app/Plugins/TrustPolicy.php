<?php

declare(strict_types=1);

namespace App\Plugins;

use Kintai\Contract\Manifest;

/**
 * Niveau de confiance d'un bundle, décidé par le serveur (configuration) : le champ `confiance`
 * de son `bundle.json` est une simple déclaration, jamais une preuve.
 *
 * Auto-hébergé : tout bundle présent est chargé (l'administrateur répond de ce qu'il installe).
 * SaaS : seuls les bundles officiels ou validés (listes blanches par slug) sont chargés.
 */
final class TrustPolicy
{
    public function niveau(Manifest $manifest): string
    {
        if (in_array($manifest->slug, $this->liste('officiels'), true)) {
            return 'officiel';
        }

        return in_array($manifest->slug, $this->liste('valides'), true) ? 'valide' : 'tiers';
    }

    /** Raison du refus, ou null si le bundle peut être chargé. */
    public function refus(Manifest $manifest): ?string
    {
        if (config('kintai.mode') === 'saas' && $this->niveau($manifest) === 'tiers') {
            return 'Bundle non autorisé en mode SaaS (ni officiel, ni validé).';
        }

        return null;
    }

    /** @return list<string> */
    private function liste(string $nom): array
    {
        /** @var list<string> */
        return array_values((array) config('kintai.plugins.'.$nom, []));
    }
}
