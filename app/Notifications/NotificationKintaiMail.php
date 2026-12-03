<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Providers\AppServiceProvider;
use App\Tenancy\RequiresTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Même notification, canal e-mail, par la file d'attente : le job porte l'organisation (le worker l'initialise)
 * et le message est rendu dans la langue du destinataire (`User::preferredLocale()`), pas celle de l'auteur de l'action.
 */
final class NotificationKintaiMail extends NotificationKintai implements RequiresTenant, ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sujet = config('app.name').' : '.__(app(TypesNotification::class)->libelle($this->cle()));
        $commentaire = $this->params['commentaire'] ?? '';

        // Vues du noyau, sans ressource distante (pas le gabarit Markdown de Laravel, qui charge un logo externe).
        return (new MailMessage)
            ->subject($sujet)
            ->view(['mail.notification', 'mail.notification-text'], [
                'sujet' => $sujet,
                'texte' => Rendu::texte($this->titre, $this->params),
                'commentaire' => is_string($commentaire) ? $commentaire : '',
                'url' => AppServiceProvider::baseUrlPublique().$this->chemin,
            ]);
    }
}
