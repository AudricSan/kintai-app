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
 */
final class ContractVersion
{
    public const COURANTE = 1;

    public const REVISION = 3;
}
