<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jeton d'accès à l'API REST d'une organisation. Il agit avec les droits vivants de son utilisateur.
 *
 * @property int $id
 * @property int $user_id
 * @property string $nom
 * @property string $token_hash sha256 du jeton (le jeton en clair n'est jamais conservé)
 * @property bool $lecture_seule
 * @property Carbon|null $expire_le
 * @property Carbon|null $dernier_usage_le
 */
#[Fillable(['user_id', 'nom', 'token_hash', 'lecture_seule', 'expire_le', 'dernier_usage_le'])]
#[Hidden(['token_hash'])]
class ApiToken extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lecture_seule' => 'boolean', 'expire_le' => 'datetime', 'dernier_usage_le' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function estExpire(): bool
    {
        return $this->expire_le !== null && $this->expire_le->isPast();
    }
}
