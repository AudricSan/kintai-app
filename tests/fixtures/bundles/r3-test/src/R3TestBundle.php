<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Kintai\Contract\Bundle;
use Kintai\Contract\Evenements\EmployeCree;
use Kintai\Contract\Evenements\ShiftEnregistre;

/** Bundle de test de la révision 3 : un élément de chaque nouveau point d'extension, sans table. */
final class R3TestBundle extends Bundle
{
    public function vues(): string
    {
        return 'views';
    }

    /** @return array<string, list<string>> */
    public function permissions(): array
    {
        return ['r3_test' => ['voir']];
    }

    /** @return array<string, list<string>> */
    public function ecouteurs(): array
    {
        return [
            EmployeCree::class => [Ecouteur::class],
            ShiftEnregistre::class => [Ecouteur::class],
        ];
    }

    public function fournisseursPointages(): array
    {
        return [new PointagesEnPanne, new PointagesOk];
    }

    public function fournisseursVentes(): array
    {
        return [new VentesEnPanne, new VentesOk];
    }

    public function tachesCron(): array
    {
        return [new TacheTest];
    }

    public function sectionsProfil(): array
    {
        return [new SectionTest];
    }

    public function fonctionsMagasin(): array
    {
        return [new FonctionTest];
    }
}
