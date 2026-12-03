<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Models\WebhookDelivery;
use App\Tenancy\RequiresTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Envoie une livraison de webhook. Signature : HMAC-SHA256 de « horodatage.corps » avec le secret du point de
 * terminaison (en-têtes `X-Kintai-Timestamp` et `X-Kintai-Signature: sha256=...`) : le destinataire recalcule et refuse
 * un horodatage ancien (anti-rejeu). Aucune redirection suivie ; 3 tentatives (1, 5 puis 30 minutes).
 */
final class EnvoyerWebhook implements RequiresTenant, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $livraisonId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(CibleWebhook $cible): void
    {
        $livraison = WebhookDelivery::query()->with('pointDeTerminaison')->find($this->livraisonId);
        $point = $livraison?->pointDeTerminaison;

        if ($livraison === null || $livraison->statut !== WebhookDelivery::EN_ATTENTE) {
            return;
        }

        if ($point === null || ! $point->actif) {
            $this->terminer($livraison, WebhookDelivery::ECHEC, null, 'inactive');

            return;
        }

        // L'adresse est recontrôlée à chaque envoi (elle a pu changer de DNS depuis l'enregistrement).
        if ($cible->erreur($point->url) !== null) {
            $this->terminer($livraison, WebhookDelivery::ECHEC, null, 'adresse refusée');

            return;
        }

        $livraison->increment('tentatives');
        $horodatage = (string) time();
        $signature = 'sha256='.hash_hmac('sha256', $horodatage.'.'.$livraison->charge, $point->secret);

        $partie = (array) parse_url($point->url);
        $hote = (string) ($partie['host'] ?? '');
        $port = (int) ($partie['port'] ?? (($partie['scheme'] ?? 'https') === 'https' ? 443 : 80));
        $requete = Http::withoutRedirecting()
            ->timeout(10)
            ->connectTimeout(5)
            ->withHeaders([
                'User-Agent' => 'Kintai-Webhook',
                'X-Kintai-Evenement' => $livraison->evenement,
                'X-Kintai-Livraison' => $livraison->uuid,
                'X-Kintai-Timestamp' => $horodatage,
                'X-Kintai-Signature' => $signature,
            ])
            ->withBody($livraison->charge, 'application/json');

        // SaaS : on se connecte à l'adresse contrôlée, pas à celle qu'un second appel DNS donnerait.
        if (config('kintai.mode') === 'saas' && ($ip = $cible->adressePublique($hote)) !== null) {
            $requete = $requete->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$hote}:{$port}:{$ip}"]]]);
        }

        try {
            $reponse = $requete->post($point->url);
        } catch (Throwable $e) {
            $livraison->forceFill(['erreur' => 'réseau'])->save();

            throw new RuntimeException('Webhook injoignable.', previous: $e);
        }

        if ($reponse->successful()) {
            $this->terminer($livraison, WebhookDelivery::REUSSI, $reponse->status(), null);

            return;
        }

        $livraison->forceFill(['code_http' => $reponse->status(), 'erreur' => 'HTTP '.$reponse->status()])->save();

        throw new RuntimeException('Réponse HTTP '.$reponse->status());
    }

    /** Dernière tentative épuisée. */
    public function failed(Throwable $e): void
    {
        $livraison = WebhookDelivery::query()->find($this->livraisonId);

        if ($livraison !== null && $livraison->statut === WebhookDelivery::EN_ATTENTE) {
            $this->terminer($livraison, WebhookDelivery::ECHEC, $livraison->code_http, $livraison->erreur ?? 'échec');
        }
    }

    private function terminer(WebhookDelivery $livraison, string $statut, ?int $code, ?string $erreur): void
    {
        $livraison->forceFill(['statut' => $statut, 'code_http' => $code, 'erreur' => $erreur])->save();
    }
}
