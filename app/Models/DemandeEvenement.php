<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Kintai\Contract\Demandes\Statut;

/**
 * Ligne de l'historique d'une demande : qui a fait passer la demande de quel statut à quel statut.
 * Écrite uniquement par `MoteurDemandes`, dans la transaction de la transition.
 *
 * @property int $id
 * @property int $demande_id
 * @property int|null $acteur_id
 * @property Statut|null $de_statut
 * @property Statut $vers_statut
 * @property string|null $commentaire
 */
#[Fillable(['demande_id', 'acteur_id', 'de_statut', 'vers_statut', 'commentaire'])]
class DemandeEvenement extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['de_statut' => Statut::class, 'vers_statut' => Statut::class];
    }

    /** @return BelongsTo<User, $this> */
    public function acteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acteur_id');
    }
}
