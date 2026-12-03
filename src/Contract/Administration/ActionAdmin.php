<?php

declare(strict_types=1);

namespace Kintai\Contract\Administration;

use InvalidArgumentException;

/**
 * Bouton ajouté à l'écran d'administration des bundles par un composant optionnel (marché, installation...).
 * `$url` est un chemin de l'application (`/administration/marche`) ou une adresse https : jamais `javascript:`
 * ni schéma relatif. `$permission` : clé de permission requise (rôle global) pour voir le bouton, ou null.
 */
final class ActionAdmin
{
    public function __construct(
        public readonly string $libelle,
        public readonly string $url,
        public readonly ?string $permission = null,
        public readonly int $ordre = 100,
    ) {
        if (trim($libelle) === '') {
            throw new InvalidArgumentException('Libellé d\'action vide.');
        }

        $relatif = str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\');

        if (! $relatif && preg_match('#^https://[^\s]+$#i', $url) !== 1) {
            throw new InvalidArgumentException("Adresse d'action refusée : {$url}");
        }
    }
}
