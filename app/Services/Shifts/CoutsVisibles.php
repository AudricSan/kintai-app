<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Auth\Permissions;
use App\Models\Shift;
use App\Models\User;

/**
 * Coûts des shifts qu'un utilisateur a le droit de voir (JSON de la grille et API REST v1, jamais ShiftPresenter ni les
 * webhooks). Le droit `salaries.view` est vérifié sur le magasin DU SHIFT, pas sur le périmètre global ; le coût de tous les
 * shifts autorisés est calculé en une seule passe (CoutShift::parShift), jamais shift par shift.
 */
final class CoutsVisibles
{
    public function __construct(private readonly CoutShift $coutShift) {}

    /**
     * @param  iterable<Shift>  $shifts
     * @return array<int, array{cout: int|null, ajuste: bool}> par identifiant de shift ; clé absente = coût non visible.
     *                                                         `cout` est null sans taux applicable, jamais 0.
     */
    public function pour(User $user, iterable $shifts): array
    {
        $autorises = [];
        $droits = [];

        foreach ($shifts as $shift) {
            $droits[$shift->store_id] ??= Permissions::allows($user, 'salaries.view', $shift->store_id);

            if ($droits[$shift->store_id]) {
                $autorises[] = $shift;
            }
        }

        if ($autorises === []) {
            return [];
        }

        $couts = $this->coutShift->parShift($autorises);
        $visibles = [];

        foreach ($autorises as $shift) {
            $visibles[$shift->id] = [
                'cout' => $couts[$shift->id] ?? null,
                // Même repère que la liste Livewire : taux ou minutes ajustés sur le shift.
                'ajuste' => $shift->taux_ajuste !== null || $shift->minutes_ajustees !== null,
            ];
        }

        return $visibles;
    }

    /**
     * Totaux de la fenêtre [$debut, $fin] (Y-m-d, bornes incluses), calculés à partir des coûts déjà visibles : aucun nouveau
     * calcul. Un shift est compté au jour de son `date_locale` (une nuit appartient à son jour de début) ; un shift sans taux
     * n'ajoute rien et est compté dans `sans_taux`, jamais comme 0. Les shifts dont le coût n'est pas visible sont ignorés.
     *
     * @param  iterable<Shift>  $shifts
     * @param  array<int, array{cout: int|null, ajuste: bool}>  $visibles  résultat de `pour()`
     * @return array{total: int, par_jour: array<string, int>, par_employe: array<int, int>, sans_taux: int}
     */
    public static function totaux(iterable $shifts, array $visibles, string $debut, string $fin): array
    {
        $total = 0;
        $parJour = [];
        $parEmploye = [];
        $sansTaux = 0;

        foreach ($shifts as $shift) {
            if (! isset($visibles[$shift->id]) || $shift->date_locale < $debut || $shift->date_locale > $fin) {
                continue;
            }

            $cout = $visibles[$shift->id]['cout'];

            if ($cout === null) {
                $sansTaux++;

                continue;
            }

            $total += $cout;
            $parJour[$shift->date_locale] = ($parJour[$shift->date_locale] ?? 0) + $cout;
            $parEmploye[$shift->user_id] = ($parEmploye[$shift->user_id] ?? 0) + $cout;
        }

        return ['total' => $total, 'par_jour' => $parJour, 'par_employe' => $parEmploye, 'sans_taux' => $sansTaux];
    }

    /**
     * Ajoute `cout` et `cout_ajuste` à la forme d'un shift si son coût est visible ; sinon la renvoie telle quelle.
     *
     * @param  array<string, mixed>  $forme
     * @param  array<int, array{cout: int|null, ajuste: bool}>  $visibles
     * @return array<string, mixed>
     */
    public static function ajouter(array $forme, Shift $shift, array $visibles): array
    {
        if (! isset($visibles[$shift->id])) {
            return $forme;
        }

        return $forme + [
            'cout' => $visibles[$shift->id]['cout'],
            'cout_ajuste' => $visibles[$shift->id]['ajuste'],
        ];
    }
}
