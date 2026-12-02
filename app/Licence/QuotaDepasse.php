<?php

declare(strict_types=1);

namespace App\Licence;

use RuntimeException;

/** Création refusée : le plafond de la licence est atteint. Le message est traduit et montrable tel quel. */
final class QuotaDepasse extends RuntimeException
{
    public static function pour(string $ressource, int $limite): self
    {
        return new self(__('licence.quota_'.$ressource, ['max' => $limite]));
    }

    public static function pourBundle(string $slug): self
    {
        return new self(__('licence.quota_bundle', ['bundle' => $slug]));
    }
}
