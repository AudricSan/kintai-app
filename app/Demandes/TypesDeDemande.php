<?php

declare(strict_types=1);

namespace App\Demandes;

use App\Plugins\BundleActivations;
use Kintai\Contract\Demandes\TypeDeDemande;

/**
 * Registre des types de demande des bundles ACTIFS sur l'organisation courante. Le catalogue n'est jamais
 * figé : un bundle désactivé retire ses types à l'instant (les demandes déjà déposées restent en base mais
 * deviennent inaccessibles, comme les clés de permission du bundle). Identifiant global : `<slug>.<cle>`.
 */
final class TypesDeDemande
{
    public function __construct(private readonly BundleActivations $activations) {}

    /** @return array<string, TypeDeDemande> types disponibles, par identifiant global */
    public function actifs(): array
    {
        $types = [];

        foreach ($this->activations->bundlesActifs() as $bundle) {
            /** @var list<TypeDeDemande> $declares */
            $declares = $bundle->declarations['demandes'] ?? [];

            foreach ($declares as $type) {
                $types[$bundle->slug().'.'.$type->cle()] = $type;
            }
        }

        return $types;
    }

    public function trouver(string $id): ?TypeDeDemande
    {
        return $this->actifs()[$id] ?? null;
    }
}
