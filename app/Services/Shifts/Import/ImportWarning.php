<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

/**
 * Avertissement non bloquant du parseur (l'import est partiel : le reste du fichier est lu).
 * Aucun nom d'employé n'y figure : feuille, ligne et date suffisent à localiser le problème.
 */
final readonly class ImportWarning
{
    public const BAD_DATE = 'bad_date';

    public const NO_NAME = 'segment_without_name';

    public const DUPLICATE = 'duplicate_shift';

    public const UNRECOGNIZED_SHEETS = 'unrecognized_sheets';

    public const NO_SHIFT = 'no_shift_found';

    public function __construct(
        public string $code,
        public string $feuille,
        public ?int $ligne = null,
        public ?string $date = null,
    ) {}
}
