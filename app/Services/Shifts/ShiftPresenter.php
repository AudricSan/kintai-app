<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Shift;

/**
 * Forme d'un shift pour l'interface de planning : uniquement des chaînes LOCALES du magasin
 * (le navigateur ne convertit jamais de fuseau).
 */
final class ShiftPresenter
{
    /**
     * Le shift doit avoir sa relation `store` chargée (fuseau). Les notes ne sont exposées qu'à qui peut modifier
     * le shift : la liste n'a jamais affiché les notes à un simple lecteur.
     *
     * @return array<string, mixed>
     */
    public function toArray(Shift $shift, bool $avecNotes = false): array
    {
        $debut = $shift->debutLocal();
        $fin = $shift->finLocal();

        return [
            'id' => $shift->id,
            'store_id' => $shift->store_id,
            'user_id' => $shift->user_id,
            'employe' => $shift->employe?->nom,
            'type_id' => $shift->shift_type_id,
            'date' => $shift->date_locale,
            'debut' => $debut->format('H:i'),
            'fin_date' => $fin->format('Y-m-d'),
            'fin' => $fin->format('H:i'),
            'pause_minutes' => $shift->pause_minutes,
            'duree_minutes' => $shift->duree_minutes,
            'notes' => $avecNotes ? $shift->notes : null,
        ];
    }
}
