<?php

declare(strict_types=1);

namespace Kintai\Bundles\DemandeTest;

use Kintai\Contract\Absences\Absence;
use Kintai\Contract\Absences\FournisseurAbsences;

final class FournisseurConges implements FournisseurAbsences
{
    public function absences(array $utilisateurs, string $du, string $au): array
    {
        $absences = [];

        foreach (Etat::$absences as [$employe, $debut, $fin]) {
            $absences[] = new Absence($employe, $debut, $fin, 'Congé', Etat::$bloquante);
        }

        return $absences;
    }
}
