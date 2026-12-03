<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

/** Géométrie de la grille japonaise (valeurs de l'ancien Kintai : colonnes D→AZ, 30 min depuis 06:00, blocs de 9 lignes). */
final readonly class GridLayout
{
    public function __construct(
        public int $firstColumn = 4,
        public int $lastColumn = 52,
        public int $baseHour = 6,
        public int $minutesPerColumn = 30,
        public int $blockSize = 9,
        public int $shiftRows = 7,
        /** @var list<int> Décalages (depuis la 1re ligne du bloc) où chercher le jour, par ordre de priorité. */
        public array $dateRowOffsets = [2, 0, 1, 3],
        public string $sheetPattern = '/^\d{4}$/',
        /** Segments plus courts : bruit visuel, ignorés (ou fusionnés s'ils sont encadrés par la même couleur). */
        public int $noiseMinutes = 30,
        /** Durée minimale d'un shift à fond blanc (bordures haut et bas + nom requis). */
        public int $whiteMinMinutes = 240,
    ) {}
}
