<?php

declare(strict_types=1);

namespace Kintai\Contract;

/**
 * Version du contrat entre le noyau et les bundles.
 *
 * COURANTE (majeure) ne change que si le contrat casse la compatibilité : un bundle déclare celle pour laquelle
 * il a été écrit. REVISION compte les ajouts compatibles (méthodes optionnelles de `Bundle`, nouvelles classes) :
 * un bundle qui s'en sert déclare `contrat_revision` dans son manifeste ; un bundle qui n'en déclare pas n'est jamais
 * affecté, et le noyau refuse un bundle qui exige une révision qu'il ne connaît pas.
 *
 * Révision 1 : `Bundle::typesDeDemande()` (moteur de demandes) et `Bundle::fournisseursAbsences()`.
 * Révision 2 : `Bundle::routesApi()` (routes de l'API REST) et `Bundle::evenementsWebhook()` (événements de webhook sortant).
 * Révision 3 : `Bundle::fournisseursPointages()`, `fournisseursVentes()`, `tachesCron()`, `sectionsProfil()`, `fonctionsMagasin()`, et les événements
 * du noyau `Evenements\EmployeCree`, `Evenements\ShiftEnregistre` et `Evenements\ShiftOuvertClos` (écoutables via `Bundle::ecouteurs()`).
 * Révision 4 : `Bundle::typesNotification()` et la façade `Notifications\Notificateur`, l'événement `Evenements\DemandeModifiee`, le service
 * `Shifts\EcritureShifts`, et les interfaces optionnelles de type de demande `Demandes\DestinatairesSupplementaires` et `Demandes\RefusDelegue`.
 * Révision 5 : le service `Salaires\CalculCout` (coût d'un shift et d'une période, avec majorations, tranches et ajustements du noyau) et son
 * exception `Salaires\CalculRefuse`.
 * Révision 6 : `Shifts\EcritureShifts::echanger()` (échange atomique des employés de deux shifts), le service `Droits\DroitsMagasin` (droits d'un
 * utilisateur par magasin, calculés par le noyau) et le service `Demandes\ClotureDemandes` (refus en lot de demandes en attente par le moteur) avec
 * son exception `Demandes\ClotureRefusee`.
 * Révision 7 : le service `Droits\DetenteursMagasin` (utilisateurs actifs qui détiennent une clé sur un magasin, recherche inverse de `DroitsMagasin`).
 * Révision 8 : le champ `par_devise` du résultat de `Salaires\CalculCout` (totaux d'une période par devise du magasin ; les champs à devise unique restent).
 */
final class ContractVersion
{
    public const COURANTE = 1;

    public const REVISION = 8;
}
