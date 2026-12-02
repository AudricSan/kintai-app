<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

/**
 * Type de demande fourni par un bundle (congés, échange de shifts, shift ouvert...). Le noyau porte le
 * cycle de vie (statuts, approbateurs, historique, notifications, écrans) ; le type décrit ses champs et ses règles.
 *
 * Aucun effet de bord dans les méthodes de description : elles peuvent être appelées à chaque affichage.
 */
interface TypeDeDemande
{
    /** Identifiant local au bundle (`^[a-z][a-z0-9_]*$`) ; l'identifiant global est `<slug>.<cle>`. */
    public function cle(): string;

    /** Clé de langue du nom du type. */
    public function libelle(): string;

    /** Permission (déclarée par le bundle ou du noyau) pour déposer une demande de ce type sur un magasin. */
    public function permissionDemander(): string;

    /** Permission pour traiter (approuver, refuser, annuler une demande approuvée) sur un magasin. */
    public function permissionApprouver(): string;

    /** @return list<Champ> */
    public function champs(): array;

    /**
     * Règles croisées sur des données déjà conformes aux champs (formes, longueurs). Renvoie les données
     * normalisées à enregistrer. `$demandeId` est la demande modifiée ou soumise (null à la création) : à exclure
     * des contrôles de chevauchement ou de quota.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     *
     * @throws DonneesInvalides
     */
    public function valider(array $donnees, int $demandeurId, int $storeId, ?int $demandeId): array;

    /** Ligne de résumé (déjà traduite) pour les listes et les notifications. */
    public function resume(DemandeVue $demande): string;

    /**
     * Appelé dans la transaction de chaque changement de statut (y compris la création, `$ancien` = null) :
     * le bundle tient ses propres tables à jour. Une exception annule le changement.
     */
    public function apresChangement(DemandeVue $demande, ?Statut $ancien): void;
}
