<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Maj\DemandeMaj;
use App\Maj\SourceReleases;
use Illuminate\Console\Command;

/**
 * Détecte la dernière release (tâche planifiée quotidienne). Avec `KINTAI_MAJ_AUTO`, elle devient aussi une
 * demande : la commande d'application la prendra à la minute suivante.
 */
class MajVerifier extends Command
{
    protected $signature = 'kintai:maj:verifier';

    protected $description = 'Détecte une nouvelle version publiée (releases GitHub)';

    public function handle(SourceReleases $source, DemandeMaj $demande): int
    {
        if (config('kintai.mode') !== 'selfhosted') {
            $this->line('Mises à jour par l\'application réservées à l\'auto-hébergé.');

            return self::SUCCESS;
        }

        if ($source->urlApi() === null) {
            $this->line('Aucune source de mises à jour configurée (KINTAI_MAJ_DEPOT ou KINTAI_MAJ_URL).');

            return self::SUCCESS;
        }

        $release = $source->disponible();
        $demande->enregistrerDetection($release);

        if ($release === null) {
            $this->line('Aucune version plus récente que '.config('kintai.version').'.');

            return self::SUCCESS;
        }

        $this->info("Version {$release->version} disponible (installée : ".config('kintai.version').').');

        if ((bool) config('kintai.maj.automatique') && $demande->demande() === null) {
            $demande->demander($release, null);
            $this->line('Mise à jour automatique demandée.');
        }

        return self::SUCCESS;
    }
}
