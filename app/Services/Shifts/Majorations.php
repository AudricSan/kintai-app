<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use InvalidArgumentException;

/**
 * Majorations de coût d'une organisation : plage de nuit et jours fériés, chacun avec un coefficient en pourcentage
 * du taux (100 = aucune majoration, 125 = +25 %). Valeurs par défaut : aucune majoration, donc le coût reste durée x taux.
 *
 * Les heures sont locales au magasin du shift. Un jour férié est un jour local Y-m-d.
 */
final class Majorations
{
    public const POURCENT_MAX = 500;

    /** @param  list<string>  $feries  jours Y-m-d */
    public function __construct(
        public readonly string $nuitDebut = '22:00',
        public readonly string $nuitFin = '05:00',
        public readonly int $nuitPourcent = 100,
        public readonly int $feriePourcent = 100,
        public readonly array $feries = [],
    ) {
        foreach ([$nuitDebut, $nuitFin] as $heure) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure) !== 1) {
                throw new InvalidArgumentException('Heure de nuit invalide (H:i attendu).');
            }
        }

        foreach ([$nuitPourcent, $feriePourcent] as $pourcent) {
            if ($pourcent < 100 || $pourcent > self::POURCENT_MAX) {
                throw new InvalidArgumentException('Coefficient invalide (entre 100 et '.self::POURCENT_MAX.' %).');
            }
        }

        foreach ($feries as $jour) {
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $jour) !== 1 || ! checkdate((int) substr($jour, 5, 2), (int) substr($jour, 8, 2), (int) substr($jour, 0, 4))) {
                throw new InvalidArgumentException('Jour férié invalide (Y-m-d attendu).');
            }
        }
    }

    /** Vrai si au moins une majoration change le coût (sinon le calcul simple suffit). */
    public function actives(): bool
    {
        return $this->nuitPourcent !== 100 || ($this->feriePourcent !== 100 && $this->feries !== []);
    }

    /** Minute du jour (0-1439) de début de la plage de nuit. */
    public function nuitDebutMinute(): int
    {
        return self::enMinutes($this->nuitDebut);
    }

    public function nuitFinMinute(): int
    {
        return self::enMinutes($this->nuitFin);
    }

    public static function enMinutes(string $heure): int
    {
        return (int) substr($heure, 0, 2) * 60 + (int) substr($heure, 3, 2);
    }
}
