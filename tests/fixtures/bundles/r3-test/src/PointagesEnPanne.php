<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Carbon\CarbonInterface;
use Kintai\Contract\Pointage\FournisseurPointages;
use RuntimeException;

final class PointagesEnPanne implements FournisseurPointages
{
    public function pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au): array
    {
        throw new RuntimeException('panne pointages');
    }
}
