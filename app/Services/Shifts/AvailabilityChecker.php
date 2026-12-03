<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Absences\Absences;
use App\Models\Availability;
use DateTimeImmutable;

/** Avertissements de disponibilité et d'absence non bloquante : de l'information, jamais un blocage. */
final class AvailabilityChecker
{
    public function __construct(private readonly Absences $absences) {}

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

        $avertissements = $indisponible ? ['shifts.warning_unavailable'] : [];

        // Absence non bloquante déclarée par un bundle : à confirmer comme une indisponibilité.
        foreach ($this->absences->pour([$userId], $dateLocale, $dateLocale) as $absence) {
            if (! $absence->bloquante) {
                $avertissements[] = 'shifts.warning_absence';

                break;
            }
        }

        return $avertissements;
    }
}
