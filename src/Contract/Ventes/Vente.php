<?php

declare(strict_types=1);

namespace Kintai\Contract\Ventes;

use Carbon\CarbonInterface;

/** Vente (ou chiffre d'affaires saisi) d'un magasin, en centimes de la devise de l'organisation. */
final class Vente
{
    public function __construct(
        public readonly int $magasinId,
        public readonly CarbonInterface $realiseeLe,
        public readonly int $montantCentimes,
        public readonly ?string $libelle = null,
    ) {}
}
