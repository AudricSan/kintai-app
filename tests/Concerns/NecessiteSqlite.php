<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * Pour les tests qui manipulent directement des fichiers de base SQLite
 * (existence, remplacement par un dossier) : ils n'ont pas de sens sous MySQL/MariaDB,
 * où la tâche CI dédiée les ignore.
 */
trait NecessiteSqlite
{
    protected function exigerSqlite(): void
    {
        if (config('database.default') !== 'sqlite') {
            $this->markTestSkipped('Test propre à SQLite (fichiers de base) : ignoré sous '.config('database.default').'.');
        }
    }
}
