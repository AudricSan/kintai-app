<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Émission des webhooks sortants de l'organisation courante : un enregistrement de livraison par abonné, puis un job
 * d'envoi (signé, voir EnvoyerWebhook). Offert aux bundles (`app(Webhooks::class)->emettre('mon-slug.evenement', [...])`).
 * Une panne d'émission est journalisée et ne défait jamais l'écriture qui l'a déclenchée.
 */
final class Webhooks
{
    /** Durée de conservation du journal des livraisons. */
    private const JOURS_JOURNAL = 30;

    /** @param  array<string, mixed>  $donnees */
    public function emettre(string $evenement, array $donnees): void
    {
        if (tenant() === null || preg_match(Evenements::FORME, $evenement) !== 1) {
            return;
        }

        try {
            $abonnes = WebhookEndpoint::query()->where('actif', true)->get()->filter(fn (WebhookEndpoint $e): bool => $e->ecoute($evenement));

            if ($abonnes->isEmpty()) {
                return;
            }

            $this->purger();

            foreach ($abonnes as $point) {
                $uuid = (string) Str::uuid();
                $livraison = WebhookDelivery::query()->create([
                    'webhook_endpoint_id' => $point->id,
                    'uuid' => $uuid,
                    'evenement' => $evenement,
                    'charge' => json_encode([
                        'id' => $uuid,
                        'evenement' => $evenement,
                        'organisation' => tenant('id'),
                        'date' => now()->toIso8601String(),
                        'donnees' => $donnees,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'statut' => WebhookDelivery::EN_ATTENTE,
                ]);

                // Envoyé pendant que le tenant est initialisé (le job porte son identifiant).
                EnvoyerWebhook::dispatch($livraison->id);
            }
        } catch (Throwable $e) {
            Log::warning("Émission du webhook {$evenement} impossible : {$e->getMessage()}");
        }
    }

    private function purger(): void
    {
        if (random_int(1, 20) === 1) {
            WebhookDelivery::query()->where('created_at', '<', now()->subDays(self::JOURS_JOURNAL))->delete();
        }
    }
}
