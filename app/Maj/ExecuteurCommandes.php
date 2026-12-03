<?php

declare(strict_types=1);

namespace App\Maj;

/**
 * Lance une commande dans un **nouveau processus**. Indispensable pour migrer avec le nouveau code : le
 * processus courant a encore l'ancien en mémoire. Interface pour que les tests simulent réussite et échec.
 */
interface ExecuteurCommandes
{
    /**
     * @param  list<string>  $commande  programme et arguments (jamais une chaîne passée à un shell)
     * @param  array<string, string>  $environnement  variables ajoutées (ex. mot de passe MySQL, jamais en argument)
     * @param  string|null  $fichierEntree  fichier envoyé sur l'entrée standard (restauration d'un dump)
     */
    public function executer(array $commande, string $dossier, array $environnement = [], ?string $fichierEntree = null): ResultatCommande;
}
