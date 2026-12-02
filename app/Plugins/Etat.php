<?php

declare(strict_types=1);

namespace App\Plugins;

/** Résultat du chargement d'un bundle au démarrage de l'application. */
enum Etat: string
{
    case Charge = 'charge';
    case Invalide = 'invalide';
    case Incompatible = 'incompatible';
    case Refuse = 'refuse';
    case EnErreur = 'en_erreur';
}
