<?php

declare(strict_types=1);

namespace App\Licence;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * État de la licence à un instant donné (voir {@see Licence}). `claims` ne contient que les revendications
 * d'un jeton dont la signature, l'échéance, le produit et l'instance ont été vérifiés (sinon vide).
 */
final class LicenceEtat
{
    /** Licence sans objet : mode SaaS, ou installation sans serveur de licences configuré (aucun plafond). */
    public const INACTIVE = 'inactive';

    /** Serveur configuré, aucune clé saisie : palier gratuit. */
    public const GRATUITE = 'gratuite';

    /** Licence valable, dernier contact réussi. */
    public const ACTIVE = 'active';

    /** Mode dégradé : le serveur est injoignable, les droits du dernier jeton valide sont gardés jusqu'à son échéance. */
    public const DEGRADEE = 'degradee';

    /** Licence arrivée à échéance (refus du serveur, ou jeton expiré hors ligne) : palier gratuit. */
    public const EXPIREE = 'expiree';

    public const SUSPENDUE = 'suspendue';

    public const REVOQUEE = 'revoquee';

    /** Refus d'un autre ordre (non activée, introuvable, plus de siège, jeton invalide). */
    public const REFUSEE = 'refusee';

    /** Une clé est réglée, le serveur est injoignable et aucun jeton valable ne couvre la licence. */
    public const INJOIGNABLE = 'injoignable';

    /** Diagnostics du dernier appel qui n'a pas abouti. */
    public const DIAGNOSTIC_INJOIGNABLE = 'injoignable';

    public const DIAGNOSTIC_CLE_PRODUIT_REFUSEE = 'cle_produit_refusee';

    /** @param  array<string, mixed>  $claims */
    public function __construct(
        public readonly string $etat,
        public readonly array $claims = [],
        public readonly ?string $refus = null,
        public readonly ?CarbonImmutable $valideLe = null,
        public readonly string $diagnostic = '',
    ) {}

    /** La licence accorde-t-elle ses droits (limites du jeton) ? */
    public function accordeLesDroits(): bool
    {
        return $this->etat === self::ACTIVE || $this->etat === self::DEGRADEE;
    }

    /** Une clé est réglée mais ne vaut rien (expirée, suspendue, révoquée, refusée, injoignable sans jeton). */
    public function estProbleme(): bool
    {
        return in_array($this->etat, [self::EXPIREE, self::SUSPENDUE, self::REVOQUEE, self::REFUSEE, self::INJOIGNABLE], true);
    }

    public function palier(): ?string
    {
        $palier = $this->claims['plan_tier'] ?? null;

        return is_string($palier) && $palier !== '' ? $palier : null;
    }

    /** Fin de la licence elle-même (pas celle du jeton) ; null = sans fin ou inconnue. */
    public function expireLe(): ?CarbonImmutable
    {
        return $this->date($this->claims['expires_at'] ?? null);
    }

    /** Fin de validité du jeton : hors ligne, les droits s'arrêtent là (délai de grâce). */
    public function jetonExpireLe(): ?CarbonImmutable
    {
        $exp = $this->claims['exp'] ?? null;

        return is_int($exp) ? CarbonImmutable::createFromTimestamp($exp) : null;
    }

    /**
     * Limites numériques du jeton (`null` = illimité n'apparaît pas : la clé est absente).
     *
     * @return array<string, int>
     */
    public function limites(): array
    {
        $limites = $this->claims['limits'] ?? null;

        return is_array($limites)
            ? array_filter($limites, fn (mixed $valeur, mixed $cle): bool => is_string($cle) && is_int($valeur), ARRAY_FILTER_USE_BOTH)
            : [];
    }

    private function date(mixed $valeur): ?CarbonImmutable
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($valeur);
        } catch (Throwable) {
            return null;
        }
    }
}
