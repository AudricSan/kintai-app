<?php

declare(strict_types=1);

namespace App\Models;

use App\Auth\Permissions;
use App\Fichiers\Avatars;
use App\Fichiers\ImageAvatar;
use App\Licence\Quotas;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Utilisateur d'une organisation (table dans la base du tenant).
 *
 * @property int $id
 * @property string $nom
 * @property string $email
 * @property string|null $code_employe
 * @property string|null $locale Langue préférée (code de config('kintai.locales')), null = défaut
 * @property bool $actif Faux = compte désactivé, connexion refusée
 * @property string|null $avatar Jeton de l'avatar (fichiers du disque privé de l'organisation), écrit par App\Fichiers\Avatars seulement
 */
#[Fillable(['nom', 'email', 'code_employe', 'password', 'locale', 'actif'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = ['actif' => true];

    /** Un seul point d'application du plafond d'utilisateurs de la licence (les comptes désactivés ne comptent pas). */
    protected static function booted(): void
    {
        // Pas de fichier orphelin : l'effacement d'un utilisateur emporte son avatar.
        static::deleted(fn (self $user) => app(Avatars::class)->purger($user));

        static::creating(function (self $user): void {
            if ($user->actif) {
                app(Quotas::class)->exigerCreation(Quotas::UTILISATEURS);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'actif' => 'boolean',
        ];
    }

    /**
     * Utilisateurs autorisés à se connecter.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function actifs(Builder $query): void
    {
        $query->where('actif', true);
    }

    /** @return BelongsToMany<Store, $this> */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'store_user')
            ->withPivot(['code_employe_magasin', 'actif']);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_assignments')->withPivot('store_id');
    }

    /** Permission détenue globalement (sans magasin) ou sur le magasin donné. */
    public function aPermission(string $cle, ?Store $store = null): bool
    {
        return Permissions::allows($this, $cle, $store?->id);
    }

    /** Langue des e-mails et notifications envoyés à cet utilisateur (null : langue par défaut). */
    public function preferredLocale(): ?string
    {
        return array_key_exists((string) $this->locale, (array) config('kintai.locales')) ? $this->locale : null;
    }

    /** URL de l'avatar (route tenant authentifiée), null sans avatar ; le jeton dans l'URL casse le cache au remplacement. */
    public function urlAvatar(bool $miniature = false): ?string
    {
        if ($this->avatar === null) {
            return null;
        }

        return route('avatars.show', ['user' => $this->id, 'taille' => $miniature ? ImageAvatar::TAILLE_MINIATURE : ImageAvatar::TAILLE_AVATAR, 'v' => substr($this->avatar, 0, 8)], false);
    }

    /** Une ou deux initiales du nom (repli sans avatar) ; fonctionne aussi pour les noms japonais. */
    public function initiales(): string
    {
        $mots = preg_split('/\s+/u', trim($this->nom), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($mots === []) {
            return '?';
        }

        return mb_strtoupper(mb_substr($mots[0], 0, 1).(count($mots) > 1 ? mb_substr($mots[count($mots) - 1], 0, 1) : ''));
    }

    /** Les e-mails sont insensibles à la casse : on les stocke en minuscules. */
    public function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = strtolower(trim($value));
    }
}
