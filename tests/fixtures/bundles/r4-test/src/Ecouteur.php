<?php

declare(strict_types=1);

namespace Kintai\Bundles\R4Test;

use Kintai\Contract\Evenements\DemandeModifiee;
use RuntimeException;

/** Note les changements de demandes de son propre type. */
final class Ecouteur
{
    public function handle(DemandeModifiee $evenement): void
    {
        if (Etat::$ecouteurLeve) {
            throw new RuntimeException('boum');
        }

        if ($evenement->type === 'r4-test.echange') {
            Etat::$vus[] = $evenement->demandeId.':'.($evenement->ancien === null ? '-' : $evenement->ancien->value).'>'.$evenement->nouveau->value;
        }
    }
}
