<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Maj\ExecuteurCommandes;
use App\Maj\ResultatCommande;
use Closure;

/** Exécuteur simulé : enregistre les commandes, répond par une fonction (réussite par défaut). */
final class ExecuteurFictif implements ExecuteurCommandes
{
    /** @var list<array{commande: list<string>, dossier: string, environnement: array<string, string>, entree: ?string}> */
    public array $appels = [];

    /** @param  Closure(list<string>): ?ResultatCommande|null  $reponse */
    public function __construct(private readonly ?Closure $reponse = null) {}

    public function executer(array $commande, string $dossier, array $environnement = [], ?string $fichierEntree = null): ResultatCommande
    {
        $this->appels[] = ['commande' => $commande, 'dossier' => $dossier, 'environnement' => $environnement, 'entree' => $fichierEntree];

        return ($this->reponse !== null ? ($this->reponse)($commande) : null) ?? new ResultatCommande(0, 'ok');
    }

    /** @return list<string> arguments artisan des commandes lancées (sans `-v`) */
    public function commandesArtisan(): array
    {
        $liste = [];

        foreach ($this->appels as $appel) {
            if (($appel['commande'][1] ?? '') === 'artisan') {
                $liste[] = implode(' ', array_slice($appel['commande'], 2));
            }
        }

        return $liste;
    }
}
