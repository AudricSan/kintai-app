<?php

declare(strict_types=1);

namespace App\Pointage;

use App\Plugins\BundleActivations;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Pointage\FournisseurPointages;
use Kintai\Contract\Pointage\Pointage;
use Throwable;

/**
 * Pointages de l'organisation courante, agrégés auprès des fournisseurs des bundles actifs. Un fournisseur qui
 * échoue est journalisé et ignoré : les autres répondent. Sans fournisseur, liste vide (le noyau ne pointe pas lui-même).
 */
final class Pointages
{
    public function __construct(private readonly BundleActivations $activations) {}

    /**
     * Pointages du magasin qui commencent dans la fenêtre [`$du`, `$au`].
     *
     * @return list<Pointage>
     */
    public function pour(int $magasinId, CarbonInterface $du, CarbonInterface $au): array
    {
        if ($au->lt($du)) {
            return [];
        }

        $pointages = [];

        foreach ($this->activations->bundlesActifs() as $bundle) {
            /** @var list<FournisseurPointages> $fournisseurs */
            $fournisseurs = $bundle->declarations['pointages'] ?? [];

            foreach ($fournisseurs as $fournisseur) {
                try {
                    foreach ($fournisseur->pointagesDu($magasinId, $du, $au) as $pointage) {
                        // Le fournisseur peut renvoyer plus large que la demande : le noyau filtre.
                        if ($pointage->magasinId === $magasinId && $pointage->debut->betweenIncluded($du, $au)) {
                            $pointages[] = $pointage;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning("Fournisseur de pointages du bundle {$bundle->slug()} ignoré : {$e->getMessage()}");
                }
            }
        }

        return $pointages;
    }
}
