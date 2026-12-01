<?php

declare(strict_types=1);

namespace App\Tenancy;

use Stancl\Tenancy\Contracts\TenantDatabaseManager;
use Stancl\Tenancy\Contracts\TenantWithDatabase;

/**
 * Gestionnaire SQLite : une base fichier par organisation, dans un dossier
 * configurable (`tenancy.database.sqlite_directory`, par défaut database_path()).
 */
class SqliteDatabaseManager implements TenantDatabaseManager
{
    public function createDatabase(TenantWithDatabase $tenant): bool
    {
        $dossier = $this->directory();

        if (! is_dir($dossier) && ! @mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            return false;
        }

        return file_put_contents($this->path($tenant->database()->getName() ?? ''), '') !== false;
    }

    public function deleteDatabase(TenantWithDatabase $tenant): bool
    {
        $chemin = $this->path($tenant->database()->getName() ?? '');

        return file_exists($chemin) && unlink($chemin);
    }

    public function databaseExists(string $name): bool
    {
        return file_exists($this->path($name));
    }

    /**
     * @param  array<string, mixed>  $baseConfig
     * @return array<string, mixed>
     */
    public function makeConnectionConfig(array $baseConfig, string $databaseName): array
    {
        $baseConfig['database'] = $this->path($databaseName);

        return $baseConfig;
    }

    public function setConnection(string $connection): void
    {
        //
    }

    private function directory(): string
    {
        $dossier = config('tenancy.database.sqlite_directory');

        return is_string($dossier) && $dossier !== '' ? rtrim($dossier, '/\\') : database_path();
    }

    private function path(string $name): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.$name;
    }
}
