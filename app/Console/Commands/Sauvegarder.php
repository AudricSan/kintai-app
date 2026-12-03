<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Sauvegardes\Sauvegardes;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sauvegarde les bases de toutes les organisations et leurs fichiers dans une archive, puis applique la rétention.
 * Planifiée chaque nuit ; appelable aussi par l'écran d'administration et par l'endpoint cron protégé par jeton.
 */
class Sauvegarder extends Command
{
    protected $signature = 'kintai:backup';

    protected $description = 'Sauvegarde les bases et les fichiers de toutes les organisations (archive zip, rétention)';

    public function handle(Sauvegardes $sauvegardes): int
    {
        try {
            $archive = $sauvegardes->creer();
        } catch (Throwable $e) {
            $this->error('Sauvegarde échouée : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Sauvegarde créée : '.basename($archive));

        return self::SUCCESS;
    }
}
