<?php

declare(strict_types=1);

namespace App\Absences;

use App\Plugins\BundleActivations;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Absences\Absence;
use Kintai\Contract\Absences\FournisseurAbsences;
use Throwable;

/**
 * Absences de l'organisation courante, agrégées auprès des fournisseurs des bundles actifs. Un fournisseur
 * qui échoue est ignoré (avertissement) : une panne d'un bundle ne casse ni le planning ni l'écriture des shifts.
 * Sans bundle actif, aucune absence : le noyau n'en connaît aucune par lui-même.
 */
final class Absences
{
    public function __construct(private readonly BundleActivations $activations) {}

    /**
     * Absences qui touchent la fenêtre (dates locales `Y-m-d`, bornes incluses) pour ces employés.
     *
     * @param  list<int>  $utilisateurs
     * @return list<Absence>
     */
    public function pour(array $utilisateurs, string $du, string $au): array
    {
        if ($utilisateurs === [] || $au < $du) {
            return [];
        }

        $absences = [];

        foreach ($this->activations->bundlesActifs() as $bundle) {
            /** @var list<FournisseurAbsences> $fournisseurs */
            $fournisseurs = $bundle->declarations['absences'] ?? [];

            foreach ($fournisseurs as $fournisseur) {
                try {
                    foreach ($fournisseur->absences($utilisateurs, $du, $au) as $absence) {
                        // Le fournisseur peut renvoyer plus large que la demande : le noyau filtre.
                        if (in_array($absence->utilisateurId, $utilisateurs, true) && $absence->debut <= $au && $absence->fin >= $du) {
                            $absences[] = $absence;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning("Fournisseur d'absences du bundle {$bundle->slug()} ignoré : {$e->getMessage()}");
                }
            }
        }

        return $absences;
    }
}
