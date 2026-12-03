<?php

declare(strict_types=1);

namespace Kintai\Contract\Absences;

use InvalidArgumentException;

/** Absence d'un employé sur une période de jours locaux (bornes incluses, `Y-m-d`). */
final class Absence
{
    public function __construct(
        public readonly int $utilisateurId,
        public readonly string $debut,
        public readonly string $fin,
        /** Texte déjà traduit, montré dans le planning. */
        public readonly string $libelle,
        /** Vrai : le noyau refuse de planifier un shift ce jour-là ; faux : simple avertissement à confirmer. */
        public readonly bool $bloquante = true,
    ) {
        foreach ([$debut, $fin] as $jour) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) !== 1) {
                throw new InvalidArgumentException("Date d'absence invalide : {$jour}");
            }
        }

        if ($fin < $debut) {
            throw new InvalidArgumentException('Une absence ne finit pas avant son début.');
        }
    }
}
