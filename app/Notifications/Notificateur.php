<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;

/**
 * Envoie une notification à un utilisateur selon ses préférences : in-app tout de suite (table `notifications`),
 * e-mail par la file d'attente de l'organisation. Un compte désactivé ne reçoit rien. Le type est une valeur du noyau
 * ({@see TypeNotification}) ou la clé globale `<slug>:<cle>` d'un type de bundle.
 */
final class Notificateur
{
    public function __construct(private readonly Preferences $preferences) {}

    /** @param  array<string, mixed>  $params */
    public function envoyer(User $destinataire, TypeNotification|string $type, string $titre, array $params, string $chemin): void
    {
        if (! $destinataire->actif) {
            return;
        }

        $cle = $type instanceof TypeNotification ? $type->value : $type;
        $choix = $this->preferences->pour($destinataire, $cle);

        if ($choix['in_app']) {
            $destinataire->notifyNow(new NotificationKintai($cle, $titre, $params, $chemin));
        }

        if ($choix['email']) {
            $destinataire->notify(new NotificationKintaiMail($cle, $titre, $params, $chemin));
        }
    }
}
