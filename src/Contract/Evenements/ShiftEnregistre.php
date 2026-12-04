<?php

declare(strict_types=1);

namespace Kintai\Contract\Evenements;

/**
 * Événement du noyau (révision 3) : un shift vient d'être créé ou modifié. Émis par le point d'écriture unique des
 * shifts, donc aussi pour l'API et l'import. Les erreurs d'un écouteur n'annulent pas l'écriture.
 */
final class ShiftEnregistre
{
    public function __construct(
        public readonly int $shiftId,
        public readonly int $utilisateurId,
        public readonly int $magasinId,
        /** Vrai à la création, faux à la modification. */
        public readonly bool $creation,
    ) {}
}
