<?php

declare(strict_types=1);

namespace Kintai\Contract\Evenements;

/**
 * Événement du contrat (révision 3) : un shift ouvert vient d'être clos (pourvu ou retiré). Le noyau n'a pas la notion
 * de shift ouvert : il ne l'émet pas lui-même, c'est le bundle qui la porte (shift-claim) qui le dispatche.
 */
final class ShiftOuvertClos
{
    public function __construct(
        public readonly int $shiftId,
        public readonly int $magasinId,
        /** Employé à qui le shift a été attribué, null si retiré sans preneur. */
        public readonly ?int $utilisateurId = null,
    ) {}
}
