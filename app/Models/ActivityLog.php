<?php

declare(strict_types=1);

namespace App\Models;

use App\Activite\Actions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une ligne du journal d'activité de l'organisation (voir `App\Activite\Journal`). Écrite une fois, jamais modifiée.
 *
 * @property int $id
 * @property int|null $user_id Acteur (null : système ou connexion échouée)
 * @property string $action Nom du catalogue `App\Activite\Actions`
 * @property string|null $sujet_type
 * @property int|null $sujet_id
 * @property int|null $store_id
 * @property array<string, scalar|list<scalar>|null>|null $meta
 * @property string|null $ip
 * @property Carbon|null $created_at
 */
#[Fillable(['user_id', 'action', 'sujet_type', 'sujet_id', 'store_id', 'meta', 'ip', 'created_at'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function acteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Filtres communs à l'écran et à l'API. Une valeur absente ou invalide ne filtre rien (elle n'élargit jamais
     * l'accès : le journal entier n'est lisible que par le rôle global `admin.activity`).
     * Jours (`du`, `au`, Y-m-d) lus dans le fuseau de l'application, bornes incluses.
     *
     * @param  Builder<ActivityLog>  $query
     * @param  array{du?: mixed, au?: mixed, user_id?: mixed, action?: mixed, store_id?: mixed}  $filtres
     */
    #[Scope]
    protected function filtres(Builder $query, array $filtres): void
    {
        $du = self::jour($filtres['du'] ?? null);
        $au = self::jour($filtres['au'] ?? null);
        $action = $filtres['action'] ?? null;

        $query
            ->when($du !== null, fn (Builder $q) => $q->where('created_at', '>=', $du.' 00:00:00'))
            ->when($au !== null, fn (Builder $q) => $q->where('created_at', '<=', $au.' 23:59:59'))
            ->when(self::entier($filtres['user_id'] ?? null) !== null, fn (Builder $q) => $q->where('user_id', self::entier($filtres['user_id'] ?? null)))
            ->when(self::entier($filtres['store_id'] ?? null) !== null, fn (Builder $q) => $q->where('store_id', self::entier($filtres['store_id'] ?? null)))
            ->when(is_string($action) && in_array($action, Actions::toutes(), true), fn (Builder $q) => $q->where('action', $action));
    }

    private static function jour(mixed $valeur): ?string
    {
        return is_string($valeur) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) === 1 && strtotime($valeur) !== false ? $valeur : null;
    }

    private static function entier(mixed $valeur): ?int
    {
        return (is_string($valeur) || is_int($valeur)) && preg_match('/^\d{1,18}$/', (string) $valeur) === 1 ? (int) $valeur : null;
    }
}
