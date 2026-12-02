<?php

declare(strict_types=1);

namespace App\Maj;

use Symfony\Component\Process\Process;
use Throwable;

/** Exécuteur réel : un processus Symfony par commande, sans passer par un shell. */
final class ProcessExecuteur implements ExecuteurCommandes
{
    public function __construct(private readonly int $delai = 1800) {}

    public function executer(array $commande, string $dossier, array $environnement = [], ?string $fichierEntree = null): ResultatCommande
    {
        $process = new Process($commande, $dossier, $environnement === [] ? null : $environnement, null, $this->delai);

        $entree = null;

        if ($fichierEntree !== null) {
            $entree = fopen($fichierEntree, 'rb');

            if ($entree === false) {
                return new ResultatCommande(1, "Fichier d'entrée illisible : {$fichierEntree}");
            }

            $process->setInput($entree);
        }

        try {
            $process->run();
        } catch (Throwable $e) {
            return new ResultatCommande(1, $e->getMessage());
        } finally {
            if (is_resource($entree)) {
                fclose($entree);
            }
        }

        return new ResultatCommande((int) $process->getExitCode(), trim($process->getOutput()."\n".$process->getErrorOutput()));
    }
}
