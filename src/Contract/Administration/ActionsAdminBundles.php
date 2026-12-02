<?php

declare(strict_types=1);

namespace Kintai\Contract\Administration;

/**
 * Point d'extension de l'écran d'administration des bundles. Le noyau en liste l'état et permet d'activer ou
 * de désactiver ; un gestionnaire de bundles optionnel (marché, téléchargement, installation) y ajoute ses
 * boutons, depuis le fournisseur de services de son paquet, s'il est installé. Le noyau ne le connaît pas.
 *
 * Disponible dans le conteneur : `app(ActionsAdminBundles::class)`.
 */
interface ActionsAdminBundles
{
    public function ajouter(ActionAdmin $action): void;

    /** @return list<ActionAdmin> par ordre croissant puis par ordre d'ajout */
    public function toutes(): array;
}
