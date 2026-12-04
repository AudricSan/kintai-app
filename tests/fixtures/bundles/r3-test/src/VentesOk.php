<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Carbon\CarbonInterface;
use Kintai\Contract\Ventes\FournisseurVentes;
use Kintai\Contract\Ventes\Vente;

final class VentesOk implements FournisseurVentes
{
    public function ventesDu(int $magasinId, CarbonInterface $jour): array
    {
        return [new Vente($magasinId, $jour->copy()->startOfDay(), 12500)];
    }
}
