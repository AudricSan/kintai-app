<?php

declare(strict_types=1);

namespace App\Notifications;

/** Types de notification du noyau que l'utilisateur peut régler (canal in-app et canal e-mail), libellés `notifications.type.<valeur>`. */
enum TypeNotification: string
{
    case DemandeATraiter = 'demande_a_traiter';
    case DemandeDecidee = 'demande_decidee';
    case DemandeAnnulee = 'demande_annulee';
    case DemandeConcernee = 'demande_concernee';
}
