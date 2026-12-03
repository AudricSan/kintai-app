<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Point de terminaison de webhook sortant.
 *
 * @property int $id
 * @property string $nom
 * @property string $url
 * @property string $secret Chiffré en base (cast `encrypted`) ; sert à signer chaque livraison
 * @property list<string> $evenements Noms d'événements ou `["*"]`
 * @property bool $actif
 */
#[Fillable(['nom', 'url', 'secret', 'evenements', 'actif'])]
#[Hidden(['secret'])]
class WebhookEndpoint extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'evenements' => 'array', 'actif' => 'boolean'];
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function livraisons(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->latest('id');
    }

    public function ecoute(string $evenement): bool
    {
        return in_array('*', $this->evenements, true) || in_array($evenement, $this->evenements, true);
    }
}
