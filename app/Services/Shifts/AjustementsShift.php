<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * Ajustement du coût d'un shift : taux horaire plat et/ou minutes payées imposées (nul = pas d'ajustement). N'a d'effet que
 * sur le coût (CoutShift) : l'horaire, la durée et le planning ne changent pas. Droit `salaries.manage` sur le magasin du shift.
 */
final class AjustementsShift
{
    public function __construct(private readonly Journal $journal) {}

    /**
     * @param  int|null  $taux  taux par heure, entier >= 0 ; null retire l'ajustement du taux
     * @param  int|null  $minutes  minutes payées, entier >= 0 ; null retire l'ajustement des minutes
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function definir(User $acteur, Shift $shift, ?int $taux, ?int $minutes): void
    {
        if (! Permissions::allows($acteur, 'salaries.manage', $shift->store_id)) {
            throw new AuthorizationException;
        }

        if (($taux !== null && $taux < 0) || ($minutes !== null && $minutes < 0)) {
            throw new InvalidArgumentException('Un ajustement ne peut pas être négatif.');
        }

        if ($shift->taux_ajuste === $taux && $shift->minutes_ajustees === $minutes) {
            return;
        }

        $shift->forceFill(['taux_ajuste' => $taux, 'minutes_ajustees' => $minutes])->save();

        // Magasin et valeurs seulement : aucun nom (le sujet est le shift par son identifiant).
        $this->journal->enregistrer(Actions::SHIFT_COUT_AJUSTE, $acteur, $shift, $shift->store_id, [
            'taux' => $taux,
            'minutes' => $minutes,
        ]);
    }
}
