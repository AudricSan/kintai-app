<?php

declare(strict_types=1);

namespace App\Maj;

/**
 * Sauvegarde MySQL/MariaDB par `mysqldump` (un fichier `.sql` par base : centrale et une par organisation) et
 * restauration par `mysql`. Les mots de passe passent par la variable d'environnement `MYSQL_PWD`, jamais en
 * argument. Non couvert par un vrai serveur dans les tests (l'exécuteur est simulé).
 */
final class SauvegardeMysql implements SauvegardeBase
{
    /**
     * @param  list<array{base: string, hote: string, port: string, utilisateur: string, mot_de_passe: string}>  $cibles
     */
    public function __construct(
        private readonly ExecuteurCommandes $executeur,
        private readonly array $cibles,
        private readonly string $dump = 'mysqldump',
        private readonly string $client = 'mysql',
        private readonly string $dossierDeTravail = '.',
    ) {}

    public function verifier(): void
    {
        foreach ([$this->dump, $this->client] as $binaire) {
            if (! $this->executeur->executer([$binaire, '--version'], $this->dossierDeTravail)->reussie()) {
                throw new MajRefusee("« {$binaire} » est introuvable : sauvegarde de la base impossible, mise à jour refusée.");
            }
        }
    }

    public function sauvegarder(string $dossier): void
    {
        foreach ($this->cibles as $cible) {
            $resultat = $this->executeur->executer(
                [$this->dump, ...$this->connexion($cible), '--single-transaction', '--routines', '--result-file='.$this->fichier($dossier, $cible), $cible['base']],
                $this->dossierDeTravail,
                ['MYSQL_PWD' => $cible['mot_de_passe']],
            );

            if (! $resultat->reussie()) {
                throw new MajEchouee("Sauvegarde de la base {$cible['base']} impossible.");
            }
        }
    }

    public function restaurer(string $dossier): void
    {
        foreach ($this->cibles as $cible) {
            $resultat = $this->executeur->executer(
                [$this->client, ...$this->connexion($cible), $cible['base']],
                $this->dossierDeTravail,
                ['MYSQL_PWD' => $cible['mot_de_passe']],
                $this->fichier($dossier, $cible),
            );

            if (! $resultat->reussie()) {
                throw new MajEchouee("Restauration de la base {$cible['base']} impossible.");
            }
        }
    }

    /**
     * @param  array{base: string, hote: string, port: string, utilisateur: string, mot_de_passe: string}  $cible
     * @return list<string>
     */
    private function connexion(array $cible): array
    {
        return ['--host='.$cible['hote'], '--port='.$cible['port'], '--user='.$cible['utilisateur']];
    }

    /** @param  array{base: string, hote: string, port: string, utilisateur: string, mot_de_passe: string}  $cible */
    private function fichier(string $dossier, array $cible): string
    {
        return $dossier.'/'.preg_replace('/[^A-Za-z0-9_.-]/', '_', $cible['base']).'.sql';
    }
}
