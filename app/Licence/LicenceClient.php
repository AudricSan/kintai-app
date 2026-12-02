<?php

declare(strict_types=1);

namespace App\Licence;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Appels au serveur de licences : `POST {url}/activate|validate|deactivate`, JSON, clé produit en jeton
 * Bearer (protocole du SDK du serveur). Ne lève jamais : toute panne de réseau, réponse 5xx ou JSON
 * illisible devient un résultat `injoignable`. Aucune décision ici : voir {@see ActionsLicence}.
 */
class LicenceClient
{
    private const LONGUEUR_MAX_ERREUR = 64;

    public function __construct(private readonly Licence $licence) {}

    public function activer(string $cle, string $instance, ?string $libelle = null): ReponseLicence
    {
        return $this->appeler('activate', $cle, $instance, $libelle);
    }

    public function valider(string $cle, string $instance): ReponseLicence
    {
        return $this->appeler('validate', $cle, $instance, null);
    }

    public function desactiver(string $cle, string $instance): ReponseLicence
    {
        return $this->appeler('deactivate', $cle, $instance, null);
    }

    private function appeler(string $point, string $cle, string $instance, ?string $libelle): ReponseLicence
    {
        $base = $this->licence->urlServeur();
        $cleProduit = trim((string) config('kintai.licence.cle_produit'));

        if ($base === null || $cleProduit === '') {
            return ReponseLicence::rejetee('not_configured');
        }

        $corps = ['license_key' => $cle, 'instance_id' => $instance];

        if ($libelle !== null && $libelle !== '') {
            $corps['instance_label'] = mb_substr($libelle, 0, 120);
        }

        try {
            $reponse = $this->requete($cleProduit)->post($base.'/'.$point, $corps);
        } catch (Throwable) {
            return ReponseLicence::injoignable();
        }

        return $this->interpreter($reponse);
    }

    private function requete(string $cleProduit): PendingRequest
    {
        return Http::withHeaders(['User-Agent' => 'Kintai-Licence/1.0'])
            ->withToken($cleProduit)
            ->acceptJson()
            ->asJson()
            ->timeout(max(1, (int) config('kintai.licence.delai', 8)))
            // Nouvel essai seulement sur une panne de connexion ou une réponse 5xx (jamais sur 401, 422 ou 429).
            ->retry(2, 200, fn (Throwable $e): bool => $e instanceof ConnectionException || ($e instanceof RequestException && $e->response->serverError()), false);
    }

    private function interpreter(Response $reponse): ReponseLicence
    {
        $statut = $reponse->status();

        if ($statut === 401 || $statut === 422 || $statut === 429) {
            return ReponseLicence::rejetee($this->codeErreur($reponse->json('error')) ?? 'rejected', $statut);
        }

        if ($statut !== 200) {
            return ReponseLicence::injoignable($statut);
        }

        $donnees = json_decode($reponse->body(), true);

        if (! is_array($donnees) || ! is_bool($donnees['valid'] ?? null)) {
            return ReponseLicence::injoignable($statut);
        }

        if ($donnees['valid'] === false) {
            return new ReponseLicence(
                ReponseLicence::REFUSEE,
                $this->codeErreur($donnees['error'] ?? null) ?? 'refused',
                statutHttp: $statut,
                maxActivations: is_int($donnees['max_activations'] ?? null) ? $donnees['max_activations'] : null,
            );
        }

        $jeton = $donnees['license_token'] ?? null;

        return new ReponseLicence(ReponseLicence::VALIDE, null, is_string($jeton) && $jeton !== '' ? $jeton : null, $statut);
    }

    private function codeErreur(mixed $valeur): ?string
    {
        return is_string($valeur) && preg_match('/^[a-z0-9_]{1,'.self::LONGUEUR_MAX_ERREUR.'}$/', $valeur) === 1 ? $valeur : null;
    }
}
