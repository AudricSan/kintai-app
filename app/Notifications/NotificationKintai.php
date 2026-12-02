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
    /** @param  array<string, mixed>  $params */
    public function __construct(
        public readonly TypeNotification $type,
        public readonly string $titre,
        public readonly array $params,
        public readonly string $chemin,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return ['type' => $this->type->value, 'titre' => $this->titre, 'params' => $this->params, 'chemin' => $this->chemin];
    }
}
