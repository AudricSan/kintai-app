<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

/**
 * Optionnel, pour un {@see TypeDeDemande} (révision 4) : un utilisateur sans permission d'approbation peut refuser la
 * demande (ex. le collègue qui décline un échange de shifts). Le noyau lui donne la vue de la demande (hors brouillon)
 * et l'action « refuser » tant qu'elle est en attente ; jamais « approuver » ni « annuler ». Le demandeur ne peut pas être
 * son propre délégué. La demande n'apparaît pas pour autant dans « à traiter ».
 */
interface RefusDelegue
{
    public function peutRefuser(DemandeVue $demande, int $acteurId): bool;
}
