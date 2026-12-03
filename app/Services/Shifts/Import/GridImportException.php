<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

use RuntimeException;

/** Erreur bloquante de lecture : fichier illisible ou nom de fichier sans « YYYY年MM月 ». */
final class GridImportException extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self('The Excel file cannot be read.');
    }

    public static function invalidFileName(): self
    {
        return new self('The file name must contain the period as "YYYY年MM月" (for example 2025年01月).');
    }

    public static function invalidPeriod(int $year, int $month): self
    {
        return new self("Invalid period: {$year}-{$month}.");
    }
}
