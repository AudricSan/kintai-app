<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Taux horaire d'un employé dans un magasin pour un type de shift, à partir d'une date d'effet (une ligne par changement).
 * Se lit par App\Services\Shifts\CoutShift, jamais directement pour un calcul.
 *
 * @property int $id
 * @property int $user_id
 * @property int $store_id
 * @property int $shift_type_id
 * @property int $montant Par heure, entier, dans la devise de l'instance
 * @property string $effectif_du Y-m-d, comparé à shifts.date_locale
 * @property int|null $created_by
 */
#[Fillable(['user_id', 'store_id', 'shift_type_id', 'montant', 'effectif_du', 'created_by'])]
class TauxHoraireType extends Model
{
    protected $table = 'taux_horaires_types';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['montant' => 'integer'];
    }
}
