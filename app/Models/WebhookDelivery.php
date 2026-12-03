<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Livraison d'un événement à un point de terminaison (journal).
 *
 * @property int $id
 * @property int $webhook_endpoint_id
 * @property string $uuid
 * @property string $evenement
 * @property string $charge Corps JSON exact envoyé (la signature en dépend)
 * @property string $statut en_attente | reussi | echec
 * @property int $tentatives
 * @property int|null $code_http
 * @property string|null $erreur
 */
#[Fillable(['webhook_endpoint_id', 'uuid', 'evenement', 'charge', 'statut', 'tentatives', 'code_http', 'erreur'])]
class WebhookDelivery extends Model
{
    public const EN_ATTENTE = 'en_attente';

    public const REUSSI = 'reussi';

    public const ECHEC = 'echec';

    /** @return BelongsTo<WebhookEndpoint, $this> */
    public function pointDeTerminaison(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
