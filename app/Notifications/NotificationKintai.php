<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notification in-app (table `notifications`). Elle porte une clé de langue et des paramètres, rendus à
 * l'affichage dans la langue du lecteur (voir {@see Rendu}) ; `chemin` est une URL relative de l'application.
 */
class NotificationKintai extends Notification
{
    // Pas de `readonly` : la version e-mail (NotificationKintaiMail) est mise en file, et sa désérialisation
    // réinitialise ces propriétés depuis la sous-classe, ce que PHP 8.3 refuse pour une propriété readonly
    // héritée (PHP 8.4 l'autorise). Le projet déclare PHP ^8.3.

    // Le type reste `TypeNotification|string` : un e-mail déjà en file d'attente, sérialisé avant la révision 4, porte encore
    // l'énumération. On ne lit jamais la propriété brute : voir {@see self::cle()}.

    /** @param  array<string, mixed>  $params */
    public function __construct(
        public TypeNotification|string $type,
        public string $titre,
        public array $params,
        public string $chemin,
    ) {}

    /** Clé du type : valeur du noyau ({@see TypeNotification}) ou `<slug>:<cle>` d'un bundle. */
    public function cle(): string
    {
        return $this->type instanceof TypeNotification ? $this->type->value : $this->type;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return ['type' => $this->cle(), 'titre' => $this->titre, 'params' => $this->params, 'chemin' => $this->chemin];
    }
}
