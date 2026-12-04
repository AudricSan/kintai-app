<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Models\Organization;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Cron\TenantContext;
use Throwable;

/**
 * Exécute les tâches cron déclarées par les bundles : chaque organisation active x chaque bundle activé chez elle.
 * L'échec d'une tâche sur une organisation est journalisé et n'arrête ni les autres organisations ni les autres tâches.
 * Appelé chaque minute par le planificateur : une tâche ne tourne que si sa fréquence est échue à cette minute.
 */
final class ExecuteurCron
{
    /**
     * @return int nombre de tâches en échec
     */
    public function lancerTout(?CarbonInterface $maintenant = null): int
    {
        $maintenant ??= now();
        $echecs = 0;

        foreach (Organization::query()->where('statut', Organization::STATUT_ACTIVE)->orderBy('slug')->lazy() as $organisation) {
            try {
                $echecs += $organisation->run(fn (): int => $this->lancerPourOrganisation($organisation, $maintenant));
            } catch (Throwable $e) {
                // Hors tâche : organisation injoignable (base absente, schéma en retard...).
                $echecs++;
                Log::error("Cron des bundles : organisation {$organisation->slug} ignorée : {$e->getMessage()}");
            } finally {
                // Ne jamais laisser une organisation initialisée pour la suivante.
                tenancy()->end();
            }
        }

        return $echecs;
    }

    private function lancerPourOrganisation(Organization $organisation, CarbonInterface $maintenant): int
    {
        $contexte = new TenantContext((string) $organisation->getTenantKey(), $organisation->slug);
        $echecs = 0;

        foreach (app(BundleActivations::class)->bundlesActifs() as $bundle) {
            /** @var list<TacheCron> $taches */
            $taches = $bundle->declarations['taches'] ?? [];

            foreach ($taches as $tache) {
                try {
                    if ((new CronExpression($tache->frequence()))->isDue($maintenant)) {
                        $tache->executer($contexte);
                    }
                } catch (Throwable $e) {
                    $echecs++;
                    Log::error("Cron du bundle {$bundle->slug()} (tâche {$tache->cle()}) en échec pour {$organisation->slug} : {$e->getMessage()}");
                }
            }
        }

        return $echecs;
    }
}
