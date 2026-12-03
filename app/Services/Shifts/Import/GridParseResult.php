<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

final readonly class GridParseResult
{
    /**
     * @param  list<ParsedShift>  $shifts
     * @param  list<ImportWarning>  $warnings
     */
    public function __construct(
        public array $shifts,
        public array $warnings,
    ) {}
}
