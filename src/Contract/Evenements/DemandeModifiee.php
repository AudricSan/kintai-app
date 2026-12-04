<?php

declare(strict_types=1);

namespace Kintai\Contract\Evenements;

use Kintai\Contract\Demandes\Statut;

/**
 * Événement du noyau (révision 4) : une demande vient d'être créée ou de changer de statut. Émis APRÈS validation de
 * la transaction, pour tous les types de demande : l'écouteur filtre sur `$type`. L'échec d'un écouteur est
 * journalisé et n'annule jamais la décision.
 */
final class DemandeModifiee
{
    public function __construct(
        public readonly int $demandeId,
        /** Identifiant global du type, `<slug>.<cle>`. */
        public readonly string $type,
        /** Statut précédent ; nul à la création. */
        public readonly ?Statut $ancien,
        public readonly Statut $nouveau,
        /** Utilisateur qui a agi (nul si inconnu). */
        public readonly ?int $acteurId,
        public readonly int $demandeurId,
        public readonly int $magasinId,
    ) {}
}
