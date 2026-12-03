<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Disponibilité déclarée par un employé pour un magasin et un jour de la semaine.
 * Information seulement : elle ne bloque jamais la création d'un shift.
 *
 * @property int $id
 * @property int $user_id
 * @property int $store_id
 * @property int $jour_semaine 1 (lundi) à 7 (dimanche)
 * @property bool $disponible
 * @property string|null $heure_debut
 * @property string|null $heure_fin
 */
#[Fillable(['user_id', 'store_id', 'jour_semaine', 'disponible', 'heure_debut', 'heure_fin'])]
class Availability extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jour_semaine' => 'integer', 'disponible' => 'boolean'];
    }
}
