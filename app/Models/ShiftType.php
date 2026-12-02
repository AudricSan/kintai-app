<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ShiftTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Type de shift : horaires modèles (heures locales du magasin), pause et couleur.
 * Un type sans magasin lié n'est proposé nulle part.
 *
 * @property int $id
 * @property string $nom
 * @property string $code
 * @property string $heure_debut H:i
 * @property string $heure_fin H:i
 * @property int $pause_minutes
 * @property string $couleur #RRGGBB
 * @property int $ordre
 * @property bool $actif
 */
#[Fillable(['nom', 'code', 'heure_debut', 'heure_fin', 'pause_minutes', 'couleur', 'ordre', 'actif'])]
class ShiftType extends Model
{
    /** @use HasFactory<ShiftTypeFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pause_minutes' => 'integer', 'ordre' => 'integer', 'actif' => 'boolean'];
    }

    /** @return BelongsToMany<Store, $this> */
    public function magasins(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'shift_type_store');
    }

    /**
     * Types actifs proposés dans ce magasin.
     *
     * @param  Builder<ShiftType>  $query
     */
    #[Scope]
    protected function visiblesPour(Builder $query, int $storeId): void
    {
        $query->where('actif', true)
            ->whereHas('magasins', fn (Builder $q) => $q->where('stores.id', $storeId));
    }
}
