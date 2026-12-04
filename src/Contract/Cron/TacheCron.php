<?php

declare(strict_types=1);

namespace Kintai\Contract\Cron;

/**
 * Tâche périodique d'un bundle (révision 3). Le noyau l'exécute, à la fréquence demandée, pour chaque organisation
 * active où le bundle est activé. L'échec sur une organisation est journalisé et n'arrête ni les autres organisations
 * ni les autres tâches ; la tâche doit donc être idempotente (elle peut être relancée).
 */
interface TacheCron
{
    /** Identifiant stable de la tâche dans le bundle (minuscules, chiffres, `_` et `-`). */
    public function cle(): string;

    /** Expression cron à cinq champs (ex. `0 3 * * *` pour chaque nuit à 3 h), évaluée dans le fuseau de l'application. */
    public function frequence(): string;

    public function executer(TenantContext $tenant): void;
}
