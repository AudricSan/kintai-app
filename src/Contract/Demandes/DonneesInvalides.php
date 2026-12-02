<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

use RuntimeException;

/** Les données d'une demande sont refusées par son type : `$erreurs` = champ => message (déjà traduit). */
final class DonneesInvalides extends RuntimeException
{
    /** @param  array<string, string>  $erreurs */
    public function __construct(public readonly array $erreurs)
    {
        parent::__construct('Données de demande invalides.');
    }
}
