<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\TauxHoraire;
use App\Models\TauxHoraireType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Seule source du coût d'un shift. Sans majoration, tranche ni ajustement, coût = taux horaire x durée nette
 * (`duree_minutes`, pause déjà déduite par ShiftTimeResolver ; un shift de nuit est une durée réelle entre deux instants
 * UTC, sans cas particulier).
 *
 * Taux : la ligne la plus récente de (employé, magasin) dont `effectif_du` <= `date_locale` du shift, donc un shift
 * de nuit prend le taux de son jour de début, et ajouter un taux plus récent ne change jamais le coût du passé.
 * Aucun taux applicable : le coût est null (inconnu), jamais 0. Montants entiers (yen), arrondi au demi vers le haut,
 * sans calcul flottant.
 *
 * Calcul détaillé (seulement si une règle s'applique, sinon le calcul simple ci-dessus, identique à l'ancien) : chaque minute
 * réelle du shift, en heure locale du magasin, a un taux et un coefficient.
 *  - Taux : celui du shift s'il est ajusté (`taux_ajuste`, plat, remplace tout autre taux) ; sinon le taux de l'employé pour le
 *    type de shift dont la tranche couvre la minute (premier par `ordre` puis id, une minute n'a qu'un type) s'il en a un à cette
 *    date ; sinon le taux de base. Un taux de base manquant pour une minute qui en a besoin rend le coût inconnu.
 *  - Coefficient (pourcent, 100 = aucun) : 100 + majoration de nuit (coefficient - 100) si la minute est dans la plage de
 *    nuit + majoration férié (coefficient - 100) si le jour local de cette minute est férié. Les majorations s'additionnent ;
 *    un shift qui chevauche minuit est donc majoré jour par jour.
 *  - Durée : la pause (ou `minutes_ajustees`) réduit les minutes au prorata de toutes les minutes du shift. Une seule
 *    division arrondie à la fin, jamais par tranche. L'heure locale est supposée sans changement d'heure d'été dans le shift.
 *
 * Devise : celle du magasin du shift (`devisePour`) ; la config globale ne sert que de repli. Les montants de deux
 * devises ne s'additionnent jamais.
 *
 * Ce service ne vérifie aucun droit : l'appelant n'y recourt qu'avec `salaries.view` sur le magasin du shift.
 */
final class CoutShift
{
    public function __construct(private readonly ReglagesCout $reglages) {}

    /** Devise globale de l'instance (code ISO), repli quand le magasin n'est pas connu ; montants dans son unité entière. */
    public function devise(): string
    {
        return (string) config('kintai.devise', 'JPY');
    }

    /**
     * Devise du magasin du shift (`stores.devise`), repli sur la devise globale si le magasin est introuvable.
     * Le magasin est chargé à la demande : l'appelant qui traite plusieurs shifts le charge avant (`loadMissing('store')`).
     */
    public function devisePour(Shift $shift): string
    {
        $devise = $shift->loadMissing('store')->store?->devise;

        return is_string($devise) && $devise !== '' ? $devise : $this->devise();
    }

    /** « 12 000 JPY » en français, « 12,000 JPY » sinon : entier, séparateur de milliers selon la langue courante. */
    public function formater(int $montant, ?string $devise = null): string
    {
        $separateur = app()->getLocale() === 'fr' ? "\u{202F}" : ',';

        return number_format($montant, 0, '', $separateur).' '.($devise ?? $this->devise());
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
        $historiquesTypes = $this->historiquesTypes($shifts);
        $majorations = $this->reglages->lire();
        $typesParMagasin = [];
        $couts = [];

        // Fuseau des magasins chargé en une fois : le calcul détaillé en a besoin pour chaque shift.
        if ($majorations->actives() || $historiquesTypes !== [] || array_filter($shifts, fn (Shift $s): bool => $s->taux_ajuste !== null || $s->minutes_ajustees !== null) !== []) {
            (new EloquentCollection($shifts))->loadMissing('store');
        }

        foreach ($shifts as $shift) {
            $cle = $shift->user_id.'|'.$shift->store_id;
            $taux = $this->appliquer($historiques[$cle] ?? [], $shift->date_locale);

            // Calcul simple : aucune règle ne s'applique à ce shift (cas d'avant les majorations, résultat identique).
            if ($shift->taux_ajuste === null && $shift->minutes_ajustees === null && ! $majorations->actives() && ! isset($historiquesTypes[$cle])) {
                $couts[$shift->id] = $taux === null ? null : self::calculer($taux, $shift->duree_minutes);

                continue;
            }

            $typesParMagasin[$shift->store_id] ??= ShiftType::query()->visiblesPour($shift->store_id)->orderBy('ordre')->orderBy('id')->get(['id', 'heure_debut', 'heure_fin']);
            $couts[$shift->id] = $this->detaille($shift, $taux, $majorations, $typesParMagasin[$shift->store_id], $historiquesTypes[$cle] ?? []);
        }

        return $couts;
    }

    /**
     * Calcul détaillé minute par minute (voir la description de la classe).
     *
     * @param  iterable<ShiftType>  $types  types actifs du magasin, par ordre
     * @param  array<int, list<array{0: string, 1: int}>>  $historiquesTypes  par type : [date d'effet, montant] décroissant
     */
    private function detaille(Shift $shift, ?int $tauxBase, Majorations $majorations, iterable $types, array $historiquesTypes): ?int
    {
        $debut = $shift->debutUtc();
        $brut = intdiv($shift->finUtc()->getTimestamp() - $debut->getTimestamp(), 60);
        $net = $shift->minutes_ajustees ?? $shift->duree_minutes;

        if ($brut <= 0) {
            return 0;
        }

        $tauxAjuste = $shift->taux_ajuste;
        $tranches = [];

        if ($tauxAjuste === null) {
            foreach ($types as $type) {
                $tranches[] = [
                    Majorations::enMinutes($type->heure_debut),
                    Majorations::enMinutes($type->heure_fin),
                    $this->appliquer($historiquesTypes[$type->id] ?? [], $shift->date_locale),
                ];
            }
        }

        $locale = $debut->setTimezone($shift->loadMissing('store')->store->fuseau);
        $depart = (int) $locale->format('G') * 60 + (int) $locale->format('i');
        $jourDebut = CarbonImmutable::createFromFormat('!Y-m-d', $shift->date_locale, 'UTC');
        $feries = array_flip($majorations->feries);
        $nuitDebut = $majorations->nuitDebutMinute();
        $nuitFin = $majorations->nuitFinMinute();
        $joursFeries = [];
        $somme = 0;

        for ($i = 0; $i < $brut; $i++) {
            $minute = $depart + $i;
            $heure = $minute % 1440;
            $rang = intdiv($minute, 1440);
            $taux = $tauxAjuste ?? $tauxBase;

            if ($tauxAjuste === null) {
                foreach ($tranches as [$de, $a, $tauxType]) {
                    if (self::dans($heure, $de, $a)) {
                        $taux = $tauxType ?? $tauxBase;

                        break;
                    }
                }
            }

            if ($taux === null) {
                return null;
            }

            $pourcent = 100;

            if ($majorations->nuitPourcent !== 100 && self::dans($heure, $nuitDebut, $nuitFin)) {
                $pourcent += $majorations->nuitPourcent - 100;
            }

            if ($feries !== [] && $majorations->feriePourcent !== 100) {
                $joursFeries[$rang] ??= isset($feries[$jourDebut->addDays($rang)->format('Y-m-d')]);

                if ($joursFeries[$rang]) {
                    $pourcent += $majorations->feriePourcent - 100;
                }
            }

            $somme += $taux * $pourcent;
        }

        // coût = somme x net / (brut x 100 x 60), arrondi au demi vers le haut : une seule division, en entiers.
        $diviseur = $brut * 6000;

        return intdiv(2 * $somme * max(0, $net) + $diviseur, 2 * $diviseur);
    }

    /** Minute du jour dans une plage [de, a[ qui passe minuit si a <= de (début = fin : toute la journée). */
    private static function dans(int $heure, int $de, int $a): bool
    {
        return $de < $a ? ($heure >= $de && $heure < $a) : ($heure >= $de || $heure < $a);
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

    /**
     * Historiques de taux par type, pour les employés et magasins des shifts.
     *
     * @param  list<Shift>  $shifts
     * @return array<string, array<int, list<array{0: string, 1: int}>>> « employé|magasin » => type => [date d'effet, montant] décroissant
     */
    private function historiquesTypes(array $shifts): array
    {
        if ($shifts === []) {
            return [];
        }

        $historiques = [];

        $lignes = TauxHoraireType::query()
            ->whereIn('user_id', array_unique(array_map(fn (Shift $s): int => $s->user_id, $shifts)))
            ->whereIn('store_id', array_unique(array_map(fn (Shift $s): int => $s->store_id, $shifts)))
            ->orderByDesc('effectif_du')
            ->get(['user_id', 'store_id', 'shift_type_id', 'montant', 'effectif_du']);

        foreach ($lignes as $ligne) {
            $historiques[$ligne->user_id.'|'.$ligne->store_id][$ligne->shift_type_id][] = [(string) $ligne->getRawOriginal('effectif_du'), $ligne->montant];
        }

        return $historiques;
    }
}
