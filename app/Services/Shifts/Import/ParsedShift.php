<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

/**
 * Un shift lu dans la grille Excel, en heure locale du magasin (la conversion UTC se fait à l'écriture).
 * `date` est le jour de la grille (Y-m-d) ; si `finLendemain` est vrai, `fin` tombe le lendemain.
 */
final readonly class ParsedShift
{
    public function __construct(
        public string $nomExcel,
        public string $date,
        public string $debut,
        public string $fin,
        public bool $finLendemain,
        public string $feuille,
        public int $ligne,
    ) {}
}
