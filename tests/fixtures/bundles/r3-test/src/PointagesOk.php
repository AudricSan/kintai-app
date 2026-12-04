<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Carbon\CarbonInterface;
use Kintai\Contract\Pointage\FournisseurPointages;
use Kintai\Contract\Pointage\Pointage;

final class PointagesOk implements FournisseurPointages
{
    public function pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au): array
    {
        return [new Pointage(7, $magasinId, $du->copy()->setTime(9, 0), $du->copy()->setTime(17, 0))];
    }
}
