<?php

declare(strict_types=1);

namespace Kintai\Bundles\R4Test;

use Kintai\Contract\Bundle;
use Kintai\Contract\Evenements\DemandeModifiee;

/** Bundle de test de la révision 4 : un type de notification, un type de demande « échange » et un écouteur de DemandeModifiee. */
final class R4TestBundle extends Bundle
{
    /** @return array<string, list<string>> */
    public function permissions(): array
    {
        return ['r4_test' => ['request', 'approve']];
    }

    /** @return array<string, list<string>> */
    public function ecouteurs(): array
    {
        return [DemandeModifiee::class => [Ecouteur::class]];
    }

    public function typesNotification(): array
    {
        return [new TypeAvis];
    }

    public function typesDeDemande(): array
    {
        return [new TypeEchange];
    }
}
