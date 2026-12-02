<?php

declare(strict_types=1);

namespace App\Maj;

use App\Models\Organization;

/** Choisit la sauvegarde selon le pilote de la base centrale (SQLite : fichiers ; MySQL/MariaDB : mysqldump). */
final class FabriqueSauvegarde
{
    public static function creer(ExecuteurCommandes $executeur): SauvegardeBase
    {
        $connexion = (string) config('tenancy.database.central_connection');
        /** @var array<string, mixed> $config */
        $config = (array) config("database.connections.{$connexion}", []);
        $pilote = (string) ($config['driver'] ?? '');

        return match ($pilote) {
            'sqlite' => self::sqlite($config),
            'mysql', 'mariadb' => self::mysql($executeur, $config),
            default => throw new MajRefusee("Pilote de base non pris en charge par la mise à jour : {$pilote}."),
        };
    }

    /** @return list<Organization> */
    private static function organisations(): array
    {
        $liste = [];

        foreach (Organization::query()->orderBy('slug')->get() as $organisation) {
            if ($organisation instanceof Organization) {
                $liste[] = $organisation;
            }
        }

        return $liste;
    }

    /** @param  array<string, mixed>  $config */
    private static function sqlite(array $config): SauvegardeSqlite
    {
        $fichiers = [];
        $central = (string) ($config['database'] ?? '');

        if ($central !== '' && $central !== ':memory:') {
            $fichiers[] = $central;
        }

        $dossier = config('tenancy.database.sqlite_directory');
        $dossier = is_string($dossier) && $dossier !== '' ? rtrim($dossier, '/\\') : database_path();

        foreach (self::organisations() as $organisation) {
            $nom = $organisation->database()->getName();

            if ($nom !== null) {
                $fichiers[] = $dossier.DIRECTORY_SEPARATOR.$nom;
            }
        }

        return new SauvegardeSqlite($fichiers);
    }

    /** @param  array<string, mixed>  $config */
    private static function mysql(ExecuteurCommandes $executeur, array $config): SauvegardeMysql
    {
        $identifiants = [
            'hote' => (string) ($config['host'] ?? '127.0.0.1'),
            'port' => (string) ($config['port'] ?? '3306'),
            'utilisateur' => (string) ($config['username'] ?? ''),
            'mot_de_passe' => (string) ($config['password'] ?? ''),
        ];

        $cibles = [['base' => (string) ($config['database'] ?? '')] + $identifiants];

        foreach (self::organisations() as $organisation) {
            $nom = $organisation->database()->getName();

            if ($nom !== null) {
                $cibles[] = ['base' => $nom] + $identifiants;
            }
        }

        return new SauvegardeMysql($executeur, $cibles, (string) config('kintai.maj.mysqldump'), (string) config('kintai.maj.mysql'), base_path());
    }
}
