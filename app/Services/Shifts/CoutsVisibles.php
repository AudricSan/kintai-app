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
