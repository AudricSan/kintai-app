<?php

declare(strict_types=1);

namespace App\Licence;

/** Résultat d'un appel au serveur de licences. Le client ne lève jamais : une panne devient `injoignable`. */
final class ReponseLicence
{
    /** Le serveur accepte (`valid: true`). */
    public const VALIDE = 'valide';

    /** Le serveur refuse explicitement (`valid: false` : expirée, suspendue, non activée...). */
    public const REFUSEE = 'refusee';

    /** Requête rejetée avant tout verdict métier (401 clé produit, 422 saisie, 429 trop de requêtes, non configurée). */
    public const REJETEE = 'rejetee';

    /** Réseau, 5xx ou réponse illisible. */
    public const INJOIGNABLE = 'injoignable';

    public function __construct(
        public readonly string $resultat,
        public readonly ?string $erreur = null,
        public readonly ?string $jeton = null,
        public readonly ?int $statutHttp = null,
        public readonly ?int $maxActivations = null,
    ) {}

    public static function injoignable(?int $statutHttp = null): self
    {
        return new self(self::INJOIGNABLE, null, null, $statutHttp);
    }

    public static function rejetee(string $erreur, ?int $statutHttp = null): self
    {
        return new self(self::REJETEE, $erreur, null, $statutHttp);
    }

    public function estValide(): bool
    {
        return $this->resultat === self::VALIDE;
    }

    public function estRefusee(): bool
    {
        return $this->resultat === self::REFUSEE;
    }

    /** La clé produit est refusée par le serveur (401) : à corriger dans la configuration, pas côté client final. */
    public function cleProduitRefusee(): bool
    {
        return $this->resultat === self::REJETEE && $this->statutHttp === 401;
    }
}
