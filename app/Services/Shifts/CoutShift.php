<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Shift;
use App\Models\TauxHoraire;

/**
 * Seule source du coût d'un shift. Coût = taux horaire x durée nette (`duree_minutes`, pause déjà déduite par
 * ShiftTimeResolver ; un shift de nuit est une durée réelle entre deux instants UTC, sans cas particulier).
 *
 * Taux : la ligne la plus récente de (employé, magasin) dont `effectif_du` <= `date_locale` du shift, donc un shift
 * de nuit prend le taux de son jour de début, et ajouter un taux plus récent ne change jamais le coût du passé.
 * Aucun taux applicable : le coût est null (inconnu), jamais 0. Montants entiers (yen), arrondi au demi vers le haut,
 * sans calcul flottant. Hors périmètre : majorations nuit/jour férié, taux par type de shift, ajustement par shift.
 *
 * Ce service ne vérifie aucun droit : l'appelant n'y recourt qu'avec `salaries.view` sur le magasin du shift.
 */
final class CoutShift
{
    /** Devise de l'instance (code ISO) ; montants dans son unité entière. */
    public function devise(): string
    {
        return (string) config('kintai.devise', 'JPY');
    }

    /** « 12 000 JPY » en français, « 12,000 JPY » sinon : entier, séparateur de milliers selon la langue courante. */
    public function formater(int $montant): string
    {
        $separateur = app()->getLocale() === 'fr' ? "\u{202F}" : ',';

        return number_format($montant, 0, '', $separateur).' '.$this->devise();
    }

    /** Montant entier = taux x minutes / 60, arrondi au demi vers le haut. */
    public static function calculer(int $tauxHoraire, int $dureeMinutes): int
    {
        return intdiv($tauxHoraire * max(0, $dureeMinutes) + 30, 60);
    }

    /** Coût d'un shift, ou null s'il n'a aucun taux applicable. */
    public function pour(Shift $shift): ?int
    {
        return $this->parShift([$shift])[$shift->id];
    }

    /**
     * Coûts de plusieurs shifts (taux chargés en une requête).
     *
     * @param  iterable<Shift>  $shifts
     * @return array<int, int|null> coût par identifiant de shift
     */
    public function parShift(iterable $shifts): array
    {
        $shifts = is_array($shifts) ? $shifts : iterator_to_array($shifts, false);
        $historiques = $this->historiques($shifts);
        $couts = [];

        foreach ($shifts as $shift) {
            $taux = $this->appliquer($historiques[$shift->user_id.'|'.$shift->store_id] ?? [], $shift->date_locale);
            $couts[$shift->id] = $taux === null ? null : self::calculer($taux, $shift->duree_minutes);
        }

        return $couts;
    }

    /**
     * Totaux d'un ensemble de shifts (la vue ne calcule rien).
     *
     * @param  iterable<Shift>  $shifts
     * @return array{couts: array<int, int|null>, total: int, par_employe: array<int, int>, sans_taux: int}
     */
    public function resume(iterable $shifts): array
    {
        $shifts = is_array($shifts) ? $shifts : iterator_to_array($shifts, false);
        $couts = $this->parShift($shifts);
        $total = 0;
        $parEmploye = [];
        $sansTaux = 0;

        foreach ($shifts as $shift) {
            $cout = $couts[$shift->id];

            if ($cout === null) {
                $sansTaux++;

                continue;
            }

            $total += $cout;
            $parEmploye[$shift->user_id] = ($parEmploye[$shift->user_id] ?? 0) + $cout;
        }

        return ['couts' => $couts, 'total' => $total, 'par_employe' => $parEmploye, 'sans_taux' => $sansTaux];
    }

    /** Taux en vigueur ce jour-là (Y-m-d) pour un employé dans un magasin, ou null. */
    public function tauxAu(int $userId, int $storeId, string $jour): ?int
    {
        return $this->appliquer($this->historiques([], [$userId], [$storeId])[$userId.'|'.$storeId] ?? [], $jour);
    }

    /**
     * Historique trié du plus récent au plus ancien : le premier dont la date d'effet est atteinte s'applique.
     *
     * @param  list<array{0: string, 1: int}>  $historique
     */
    private function appliquer(array $historique, string $jour): ?int
    {
        foreach ($historique as [$effectifDu, $montant]) {
            if ($effectifDu <= $jour) {
                return $montant;
            }
        }

        return null;
    }

    /**
     * @param  list<Shift>  $shifts
     * @param  list<int>  $userIds
     * @param  list<int>  $storeIds
     * @return array<string, list<array{0: string, 1: int}>> [date d'effet, montant] décroissant, par « employé|magasin »
     */
    private function historiques(array $shifts, array $userIds = [], array $storeIds = []): array
    {
        foreach ($shifts as $shift) {
            $userIds[] = $shift->user_id;
            $storeIds[] = $shift->store_id;
        }

        if ($userIds === [] || $storeIds === []) {
            return [];
        }

        $historiques = [];

        $lignes = TauxHoraire::query()
            ->whereIn('user_id', array_unique($userIds))
            ->whereIn('store_id', array_unique($storeIds))
            ->orderByDesc('effectif_du')
            ->get(['user_id', 'store_id', 'montant', 'effectif_du']);

        foreach ($lignes as $ligne) {
            $historiques[$ligne->user_id.'|'.$ligne->store_id][] = [(string) $ligne->getRawOriginal('effectif_du'), $ligne->montant];
        }

        return $historiques;
    }
}
