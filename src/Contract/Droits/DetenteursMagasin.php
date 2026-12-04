<?php

declare(strict_types=1);

namespace Kintai\Contract\Droits;

/**
 * Recherche inverse des droits (révision 7) : qui détient une clé sur un magasin. Sert aux bundles qui doivent notifier
 * les approbateurs ou les responsables, sans lire `role_assignments` / `role_permissions` eux-mêmes. Interface séparée de
 * {@see DroitsMagasin} pour ne pas casser les implémentations (faux de tests) écrites pour la révision 6.
 *
 * Mêmes règles que `DroitsMagasin` : seuls les utilisateurs ACTIFS de l'organisation courante comptent, les clés des
 * bundles inactifs ne donnent aucun droit, et hors organisation personne n'est renvoyé.
 */
interface DetenteursMagasin
{
    /**
     * Utilisateurs qui détiennent la clé sur ce magasin : rôle propre à ce magasin ou rôle global (un détenteur global n'est
     * pas forcément affecté au magasin). Sans doublon, triés par identifiant croissant.
     *
     * @return list<int>
     */
    public function detenteurs(string $cle, int $storeId): array;
}
