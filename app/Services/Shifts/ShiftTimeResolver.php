<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

/**
 * Convertit un horaire saisi en heures locales du magasin en instants UTC. Seul point de conversion
 * de fuseau pour les shifts : la durée est celle de l'écart réel entre deux instants (une nuit de
 * changement d'heure ne dure pas 8 h) et le jour de référence est celui du DÉBUT, en local.
 *
 * Heure locale inexistante (saut de printemps) : décalée vers l'avant, comme PHP. Heure ambiguë
 * (retour d'hiver) : première occurrence (heure d'été).
 */
final class ShiftTimeResolver
{
    /**
     * @param  string  $fuseau  Identifiant IANA du magasin
     * @param  string  $date  Jour local du début (Y-m-d)
     * @param  string  $debut  Heure locale de début (H:i)
     * @param  string  $fin  Heure locale de fin (H:i) ; fin avant début = le lendemain
     * @return array{debut_utc: CarbonImmutable, fin_utc: CarbonImmutable, date_locale: string}
     *
     * @throws ValidationException
     */
    public function resolve(string $fuseau, string $date, string $debut, string $fin): array
    {
        $jour = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if ($jour === false || $jour->format('Y-m-d') !== $date) {
            throw ValidationException::withMessages(['date' => __('shifts.error_invalid_date')]);
        }

        foreach (['heure_debut' => $debut, 'heure_fin' => $fin] as $champ => $heure) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure) !== 1) {
                throw ValidationException::withMessages([$champ => __('shifts.error_invalid_time')]);
            }
        }

        if ($fin === $debut) {
            throw ValidationException::withMessages(['heure_fin' => __('shifts.error_zero_duration')]);
        }

        $zone = new DateTimeZone($fuseau);
        $jourFin = $fin < $debut ? $jour->modify('+1 day') : $jour;

        $debutUtc = CarbonImmutable::parse($jour->format('Y-m-d').' '.$debut, $zone)->utc();
        $finUtc = CarbonImmutable::parse($jourFin->format('Y-m-d').' '.$fin, $zone)->utc();

        // Garde-fou : un saut d'heure peut faire passer la fin avant le début réel.
        if ($finUtc->lessThanOrEqualTo($debutUtc)) {
            throw ValidationException::withMessages(['heure_fin' => __('shifts.error_zero_duration')]);
        }

        return [
            'debut_utc' => $debutUtc,
            'fin_utc' => $finUtc,
            // Jour local du début : celui saisi, avant tout décalage dû à un saut d'heure.
            'date_locale' => $debutUtc->setTimezone($zone)->format('Y-m-d'),
        ];
    }
}
