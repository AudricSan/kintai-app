<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Kintai\Contract\Evenements\EmployeCree;
use Kintai\Contract\Evenements\ShiftEnregistre;

/** Note les événements reçus. */
final class Ecouteur
{
    public function handle(EmployeCree|ShiftEnregistre $evenement): void
    {
        $id = $evenement instanceof EmployeCree ? $evenement->utilisateurId : $evenement->shiftId;
        Etat::$vus[] = class_basename($evenement).':'.$id;
    }
}
