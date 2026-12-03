<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Maj\DemandeMaj;
use App\Maj\MajEchouee;
use App\Maj\MajRefusee;
use App\Maj\SourceReleases;
use App\Maj\Updater;
use Illuminate\Console\Command;

/**
 * Applique la mise à jour demandée (écran d'administration, détection automatique) ; planifiée chaque minute,
 * sans effet tant qu'aucune demande n'existe. `--maintenant` l'applique depuis un terminal sans demande.
 * La release est toujours relue à la source au moment d'appliquer : la demande ne porte qu'un numéro de version.
 */
class MajAppliquer extends Command
{
    protected $signature = 'kintai:maj:appliquer {--maintenant : applique la dernière version publiée sans attendre de demande}';

    protected $description = 'Applique la mise à jour demandée (archive signée, sauvegarde, migrations, retour arrière)';

    public function handle(SourceReleases $source, DemandeMaj $demande): int
    {
        if (config('kintai.mode') !== 'selfhosted') {
            // Planifiée chaque minute : silencieuse hors auto-hébergé ; ne refuse bruyamment que si on le demande explicitement.
            if (! $this->option('maintenant')) {
                return self::SUCCESS;
            }

            $this->error('Mises à jour par l\'application réservées à l\'auto-hébergé.');

            return self::FAILURE;
        }

        $demandee = $demande->demande();

        if ($demandee === null && ! $this->option('maintenant')) {
            return self::SUCCESS;
        }

        $release = $source->derniere();

        if ($release === null || ($demandee !== null && $release->version !== $demandee['version'])) {
            // Une release plus récente a été publiée depuis la demande, ou la source ne répond pas : on ne devine pas.
            $demande->annuler();
            $this->error('La version demandée n\'est plus disponible à la source : demande annulée.');

            return self::FAILURE;
        }

        // Résolu seulement maintenant : l'updater construit la sauvegarde (requête sur les organisations, pilote de base),
        // ce qui n'a rien à faire à chaque minute sans demande.
        try {
            app(Updater::class)->appliquer($release, (int) config('kintai.maj.conserver', 2));
        } catch (MajRefusee $e) {
            $demande->annuler();
            $this->error('Mise à jour refusée : '.$e->getMessage());

            return self::FAILURE;
        } catch (MajEchouee $e) {
            $demande->annuler();
            $this->error('Mise à jour échouée : '.$e->getMessage());

            return self::FAILURE;
        }

        $demande->annuler();
        $this->info("Mise à jour vers {$release->version} terminée.");

        return self::SUCCESS;
    }
}
