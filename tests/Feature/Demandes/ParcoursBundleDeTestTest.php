<?php

declare(strict_types=1);

namespace Tests\Feature\Demandes;

use Tests\Concerns\ChargeBundleDemandes;

/** Parcours complet avec le bundle de test du dépôt (toujours exécuté, y compris en intégration continue). */
final class ParcoursBundleDeTestTest extends ParcoursDemandesTestCase
{
    use ChargeBundleDemandes;

    protected function chargerBundle(): void
    {
        $this->chargerBundleDemandes();
    }

    protected function slug(): string
    {
        return 'demande-test';
    }

    protected function typeId(): string
    {
        return 'demande-test.conge';
    }

    protected function cleDemander(): string
    {
        return 'demande_test.request';
    }

    protected function cleApprouver(): string
    {
        return 'demande_test.approve';
    }
}
