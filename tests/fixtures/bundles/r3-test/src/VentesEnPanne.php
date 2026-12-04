<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Carbon\CarbonInterface;
use Kintai\Contract\Ventes\FournisseurVentes;
use RuntimeException;

final class VentesEnPanne implements FournisseurVentes
{
    public function ventesDu(int $magasinId, CarbonInterface $jour): array
    {
        throw new RuntimeException('panne ventes');
    }
}
