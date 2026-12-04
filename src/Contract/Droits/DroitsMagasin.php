<?php

declare(strict_types=1);

namespace Kintai\Contract\Droits;

/**
 * Droits d'un utilisateur par magasin (révision 6), calculés par le noyau (rôles globaux ou propres à un magasin, clés des
 * bundles inactifs écartées). Un bundle la résout par le conteneur (`app(DroitsMagasin::class)`) au lieu de lire
 * `role_assignments` / `role_permissions` lui-même, et n'importe jamais de classe du noyau.
 *
 * Seul un utilisateur ACTIF de l'organisation courante a des droits : un identifiant inconnu, inactif ou d'une autre
 * organisation n'en a aucun, et hors organisation (aucune organisation initialisée) personne n'en a.
 */
interface DroitsMagasin
{
    /**
     * Vrai si l'utilisateur détient la clé sur ce magasin (rôle global ou propre à ce magasin). Sans `$storeId` : rôle
     * GLOBAL seulement (toute l'organisation), jamais « dans au moins un magasin » ; pour cela, voir `magasinsPour()`.
     */
    public function peut(int $utilisateurId, string $cle, ?int $storeId = null): bool;

    /**
     * Périmètre de la clé : `null` = toute l'organisation, sinon la liste des identifiants de magasins concernés
     * (éventuellement vide : aucun droit).
     *
     * @return list<int>|null
     */
    public function magasinsPour(int $utilisateurId, string $cle): ?array;
}
