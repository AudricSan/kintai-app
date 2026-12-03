<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Kintai\Contract\Demandes\DemandeVue;
use Kintai\Contract\Demandes\Statut;

/**
 * Demande générique d'un employé (congé, échange...). Le statut ne change que par `MoteurDemandes`.
 *
 * @property int $id
 * @property string $type Identifiant global `<slug>.<cle>`
 * @property int $user_id Demandeur
 * @property int $store_id
 * @property Statut $statut
 * @property array<string, mixed> $donnees
 * @property Carbon|null $soumise_le
 * @property Carbon|null $decide_le
 * @property int|null $decide_par
 * @property string|null $commentaire_decision
 */
#[Fillable(['type', 'user_id', 'store_id', 'statut', 'donnees', 'decide_par', 'soumise_le', 'decide_le', 'commentaire_decision'])]
class Demande extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'statut' => Statut::class,
            'donnees' => 'array',
            'soumise_le' => 'datetime',
            'decide_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par');
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /** @return HasMany<DemandeEvenement, $this> */
    public function evenements(): HasMany
    {
        return $this->hasMany(DemandeEvenement::class)->orderBy('id');
    }

    /** Ce que le noyau montre à un type de demande : un instantané, jamais le modèle. */
    public function vue(): DemandeVue
    {
        return new DemandeVue($this->id, $this->type, $this->user_id, $this->store_id, $this->statut, $this->donnees);
    }
}
