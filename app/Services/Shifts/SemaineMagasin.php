<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Store;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

/** Notions de calendrier propres à un magasin : jour local et semaine selon son premier jour. */
final class SemaineMagasin
{
    /** Jour d'aujourd'hui dans le fuseau du magasin (Y-m-d). */
    public function aujourdhui(Store $store): string
    {
        return CarbonImmutable::now($store->fuseau)->format('Y-m-d');
    }

    /** Le jour demandé s'il est valide (Y-m-d réel), sinon aujourd'hui chez le magasin. */
    public function jourOuAujourdhui(?string $jour, Store $store): string
    {
        return $jour !== null && $this->estUnJour($jour) ? $jour : $this->aujourdhui($store);
    }

    /**
     * Premier et dernier jour de la semaine contenant le jour choisi, selon le premier jour du magasin.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function bornes(Store $store, ?string $jour): array
    {
        $reference = CarbonImmutable::parse($this->jourOuAujourdhui($jour, $store))->startOfDay();

        $ecart = ($reference->isoWeekday() - $store->semaine_debut + 7) % 7;
        $debut = $reference->subDays($ecart);

        return [$debut, $debut->addDays(6)];
    }

    /** Y-m-d et jour réel : « 2027-02-30 » est refusé (aller-retour du format). */
    private function estUnJour(string $jour): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $jour);

        return $date !== false && $date->format('Y-m-d') === $jour;
    }
}
