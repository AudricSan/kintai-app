<?php

declare(strict_types=1);

namespace App\Models;

use App\Licence\Quotas;
use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Magasin d'une organisation (table dans la base du tenant).
 *
 * @property int $id
 * @property string $nom
 * @property string $code
 * @property string $fuseau Identifiant IANA
 * @property string $devise
 * @property int $semaine_debut 1 (lundi) à 7 (dimanche)
 * @property bool $actif
 * @property string|null $adresse_rue
 * @property string|null $adresse_ville
 * @property string|null $adresse_code_postal
 * @property string|null $adresse_pays
 */
#[Fillable(['nom', 'code', 'fuseau', 'devise', 'semaine_debut', 'actif', 'adresse_rue', 'adresse_ville', 'adresse_code_postal', 'adresse_pays'])]
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory, SoftDeletes;

    /** Un seul point d'application du plafond de magasins de la licence : toute création (écran, import, API) y passe. */
    protected static function booted(): void
    {
        static::creating(fn () => app(Quotas::class)->exigerCreation(Quotas::MAGASINS));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['actif' => 'boolean', 'semaine_debut' => 'integer'];
    }

    /** @return BelongsToMany<User, $this> */
    public function utilisateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_user')
            ->withPivot(['code_employe_magasin', 'actif']);
    }

    /** Vrai si le magasin porte des shifts pas encore terminés (la suppression est alors refusée). */
    public function aDesShiftsFuturs(): bool
    {
        return Shift::query()->where('store_id', $this->id)->aVenir()->exists();
    }
}
