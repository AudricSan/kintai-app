<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

/**
 * Clôture en lot de demandes (révision 6) par le moteur de demandes du noyau : chaque demande est REFUSÉE par le moteur
 * (historique, notifications, événement `DemandeModifiee`), jamais modifiée directement. Cas d'usage : un shift ouvert est
 * pourvu, les autres candidatures sont closes.
 *
 * Droits : ceux du moteur, par demande. L'acteur doit être un utilisateur actif de l'organisation courante qui peut refuser
 * chaque demande visée : détenir la permission d'approbation du type sur son magasin (et n'en être pas le demandeur), ou
 * être le délégué désigné par `RefusDelegue`. Les droits sont vérifiés pour TOUTES les demandes avant d'en clore une seule :
 * si l'une n'est pas refusable par l'acteur, rien n'est clos et `ClotureRefusee` (`nonAutorise` vrai) est levée.
 */
interface ClotureDemandes
{
    /**
     * Refuse toutes les demandes `en_attente` du type dont `donnees[$cleDonnee]` vaut `$valeur` (comparaison de texte :
     * 12 et « 12 » sont égaux), sauf la demande `$sauf`, dans l'organisation courante. Une demande décidée entre-temps par
     * quelqu'un d'autre est ignorée.
     *
     * @return int nombre de demandes closes
     *
     * @throws ClotureRefusee
     */
    public function clore(int $acteurId, string $typeId, string $cleDonnee, int|string $valeur, ?int $sauf = null, ?string $commentaire = null): int;
}
