<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Models\ActivityLog;
use App\Models\Organization;
use Illuminate\Console\Command;
use Throwable;

/**
 * Purge les lignes du journal d'activité plus anciennes que la rétention (`KINTAI_ACTIVITE_RETENTION_JOURS`, 0 = tout
 * garder), dans la base de chaque organisation. Comme `kintai:tenants:migrate`, un échec n'empêche pas les suivantes.
 */
class PurgerActivite extends Command
{
    protected $signature = 'kintai:activite:purger {--jours= : Rétention en jours (défaut : la configuration ; 0 = tout garder)}';

    protected $description = 'Purge le journal d\'activité de chaque organisation au-delà de la rétention';

    public function handle(Journal $journal): int
    {
        $option = $this->option('jours');
        $jours = $option === null ? (int) config('kintai.activite.retention_jours') : (int) $option;

        if ($jours <= 0) {
            $this->line('Rétention illimitée : rien à purger.');

            return self::SUCCESS;
        }

        $total = 0;
        $echecs = 0;

        foreach (Organization::query()->orderBy('slug')->lazy() as $organisation) {
            try {
                $total += $organisation->run(function () use ($jours, $journal): int {
                    $supprimees = ActivityLog::query()->where('created_at', '<', now()->subDays($jours))->delete();

                    if ($supprimees > 0) {
                        $journal->enregistrer(Actions::JOURNAL_PURGE, null, null, null, ['lignes' => $supprimees, 'jours' => $jours]);
                    }

                    return $supprimees;
                });
            } catch (Throwable $e) {
                $echecs++;
                $this->error("{$organisation->slug} : {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        $this->line("{$total} ligne(s) purgée(s), {$echecs} échec(s).");

        return $echecs > 0 ? self::FAILURE : self::SUCCESS;
    }
}
