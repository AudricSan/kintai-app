<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Plugins\ExecuteurCron;
use Illuminate\Console\Command;

/**
 * Lance les tâches cron des bundles (révision 3 du contrat) pour chaque organisation active où ils sont activés.
 * Planifiée chaque minute (routes/console.php) : chaque tâche ne tourne que quand sa fréquence est échue.
 */
class BundlesCron extends Command
{
    protected $signature = 'kintai:bundles:cron';

    protected $description = 'Exécute les tâches cron des bundles pour chaque organisation (continue après un échec)';

    public function handle(ExecuteurCron $executeur): int
    {
        $echecs = $executeur->lancerTout();

        if ($echecs > 0) {
            $this->error("{$echecs} tâche(s) en échec (voir le journal).");
        }

        return $echecs > 0 ? self::FAILURE : self::SUCCESS;
    }
}
