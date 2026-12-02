<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Availability;
use DateTimeImmutable;

/** Avertissements de disponibilité : de l'information, jamais un blocage. */
final class AvailabilityChecker
{
    /**
     * Clés de traduction des avertissements pour cet employé, ce magasin et ce jour local.
     * Vide si l'employé n'a rien déclaré pour ce jour dans ce magasin.
     *
     * @return list<string>
     */
    public function warnings(int $userId, int $storeId, string $dateLocale): array
    {
        $jour = DateTimeImmutable::createFromFormat('!Y-m-d', $dateLocale);

        if ($jour === false) {
            return [];
        }

        $indisponible = Availability::query()
            ->where('user_id', $userId)
            ->where('store_id', $storeId)
            ->where('jour_semaine', (int) $jour->format('N'))
            ->where('disponible', false)
            ->exists();

        return $indisponible ? ['shifts.warning_unavailable'] : [];
    }
}
