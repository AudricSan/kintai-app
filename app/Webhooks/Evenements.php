<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Plugins\BundleActivations;

/** Catalogue des événements de webhook : ceux du noyau, plus ceux des bundles actifs sur l'organisation courante. */
final class Evenements
{
    /** @var list<string> */
    public const NOYAU = ['shift.created', 'shift.updated', 'shift.deleted', 'demande.decided'];

    public const FORME = '/^[a-z][a-z0-9_-]*\.[a-z0-9_.-]+$/';

    public function __construct(private readonly BundleActivations $activations) {}

    /** @return list<string> */
    public function tous(): array
    {
        $noms = self::NOYAU;

        foreach ($this->activations->bundlesActifs() as $bundle) {
            /** @var list<string> $declares */
            $declares = $bundle->declarations['webhooks'] ?? [];

            foreach ($declares as $nom) {
                $noms[] = $nom;
            }
        }

        return array_values(array_unique($noms));
    }

    public function existe(string $nom): bool
    {
        return in_array($nom, $this->tous(), true);
    }
}
