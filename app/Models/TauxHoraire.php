<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Taux horaire d'un employé dans un magasin à partir d'une date d'effet (historique : une ligne par changement).
 * Se lit par App\Services\Shifts\CoutShift, jamais directement pour un calcul.
 *
 * @property int $id
 * @property int $user_id
 * @property int $store_id
 * @property int $montant Par heure, entier, dans la devise de l'instance
 * @property string $effectif_du Y-m-d, comparé à shifts.date_locale
 * @property int|null $created_by
 */
#[Fillable(['user_id', 'store_id', 'montant', 'effectif_du', 'created_by'])]
class TauxHoraire extends Model
{
    protected $table = 'taux_horaires';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['montant' => 'integer'];
    }
}
