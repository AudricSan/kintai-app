<?php

declare(strict_types=1);

namespace Kintai\Contract\Notifications;

/**
 * Notifier des utilisateurs précis depuis un bundle (révision 4). Le noyau fournit l'implémentation : un bundle la
 * résout par le conteneur (`app(Notificateur::class)`) et n'importe jamais de classe du noyau.
 *
 * Le noyau respecte les préférences de chaque destinataire (canaux in-app et e-mail par type) et ignore les comptes
 * désactivés. Les destinataires sont cherchés dans l'organisation courante seulement : un identifiant d'une autre
 * organisation est ignoré sans erreur.
 */
interface Notificateur
{
    /**
     * @param  list<int>  $destinataires  identifiants d'utilisateurs de l'organisation courante
     * @param  string  $type  identifiant global `<slug>:<cle>` d'un type déclaré par un bundle actif sur l'organisation
     * @param  string  $titre  clé de langue du message, rendue dans la langue du lecteur ; les paramètres `xxx_cle` sont traduits
     * @param  array<string, scalar|null>  $params  paramètres du message (`:nom`)
     * @param  string  $chemin  URL relative de l'application (commence par `/`, jamais `//`)
     * @return int nombre de destinataires notifiés (compte désactivé, inconnu ou en panne d'envoi : non compté)
     *
     * @throws \LogicException hors organisation
     * @throws \InvalidArgumentException type non déclaré par un bundle actif, ou chemin invalide
     */
    public function envoyer(array $destinataires, string $type, string $titre, array $params, string $chemin): int;
}
