<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

/**
 * Optionnel, pour un {@see TypeDeDemande} (révision 4) : désigne d'autres utilisateurs à notifier d'un changement
 * de la demande (ex. le collègue d'un échange de shifts). Le noyau écarte le demandeur, l'acteur, les approbateurs déjà
 * notifiés et les comptes inactifs ; rien n'est envoyé pour un brouillon.
 */
interface DestinatairesSupplementaires
{
    /** @return list<int> identifiants d'utilisateurs de l'organisation */
    public function destinatairesSupplementaires(DemandeVue $demande, Statut $nouveau): array;
}
