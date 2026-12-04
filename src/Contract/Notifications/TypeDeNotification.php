<?php

declare(strict_types=1);

namespace Kintai\Contract\Notifications;

/**
 * Type de notification déclaré par un bundle (révision 4) : l'utilisateur règle ses canaux (in-app, e-mail) pour ce
 * type dans ses préférences. L'identifiant global est `<slug>:<cle>` ; c'est lui qu'on passe à {@see Notificateur}.
 * Aucun effet de bord : ces méthodes sont appelées à chaque affichage des préférences.
 */
interface TypeDeNotification
{
    /** Identifiant local au bundle (`^[a-z][a-z0-9_]*$`). */
    public function cle(): string;

    /** Clé de langue du libellé affiché dans les préférences et le sujet des e-mails. */
    public function libelle(): string;
}
