<?php

declare(strict_types=1);

namespace App\Ventes;

use App\Plugins\BundleActivations;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Ventes\FournisseurVentes;
use Kintai\Contract\Ventes\Vente;
use Throwable;

/**
 * Ventes de l'organisation courante, agrégées auprès des fournisseurs des bundles actifs. Un fournisseur qui
 * échoue est journalisé et ignoré : les autres répondent. Sans fournisseur, liste vide (le noyau ne connaît aucune vente).
 */
final class Ventes
{
    public function __construct(private readonly BundleActivations $activations) {}

    /**
     * Ventes du magasin pour ce jour local.
     *
     * @return list<Vente>
     */
    public function pour(int $magasinId, CarbonInterface $jour): array
    {
        $ventes = [];

        foreach ($this->activations->bundlesActifs() as $bundle) {
            /** @var list<FournisseurVentes> $fournisseurs */
            $fournisseurs = $bundle->declarations['ventes'] ?? [];

            foreach ($fournisseurs as $fournisseur) {
                try {
                    foreach ($fournisseur->ventesDu($magasinId, $jour) as $vente) {
                        if ($vente->magasinId === $magasinId) {
                            $ventes[] = $vente;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning("Fournisseur de ventes du bundle {$bundle->slug()} ignoré : {$e->getMessage()}");
                }
            }
        }

        return $ventes;
    }
}
