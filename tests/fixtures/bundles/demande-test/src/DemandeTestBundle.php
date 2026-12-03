<?php

declare(strict_types=1);

namespace Kintai\Bundles\DemandeTest;

use Kintai\Contract\Bundle;

/** Bundle de test du moteur de demandes : un type « congé » et un fournisseur d'absences, sans table (état statique). */
final class DemandeTestBundle extends Bundle
{
    /** @return array<string, list<string>> */
    public function permissions(): array
    {
        return ['demande_test' => ['request', 'approve']];
    }

    public function typesDeDemande(): array
    {
        return [new TypeConge];
    }

    public function fournisseursAbsences(): array
    {
        return [new FournisseurConges];
    }
}
