<?php

declare(strict_types=1);

namespace Kintai\Contract\Cron;

/**
 * Organisation pour laquelle une tâche cron s'exécute. Le noyau a déjà initialisé l'organisation : la base,
 * le stockage et les modèles du noyau pointent sur elle pendant `TacheCron::executer()`.
 */
final class TenantContext
{
    public function __construct(
        public readonly string $id,
        public readonly string $slug,
    ) {}
}
