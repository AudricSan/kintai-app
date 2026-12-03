<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

/**
 * Bilan d'un import. Chaque ligne ignorée porte sa raison : un statut de {@see PlannedRow} ou, pour une erreur du
 * ShiftWriter, le message de validation (`message`).
 */
final readonly class ImportReport
{
    /**
     * @param  list<ParsedShift>  $created
     * @param  list<ParsedShift>  $reassigned
     * @param  list<array{shift: ParsedShift, reason: string, message: ?string}>  $skipped
     */
    public function __construct(
        public array $created,
        public array $reassigned,
        public array $skipped,
    ) {}
}
