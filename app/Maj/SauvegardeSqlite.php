<?php

declare(strict_types=1);

namespace App\Maj;

/**
 * Sauvegarde SQLite par copie des fichiers (base centrale et une par organisation), avec leurs fichiers
 * `-wal` et `-shm` s'ils existent. L'application est en maintenance pendant la copie.
 */
final class SauvegardeSqlite implements SauvegardeBase
{
    private const MANIFESTE = 'manifeste.json';

    /** @param  list<string>  $fichiers  chemins absolus des bases */
    public function __construct(private readonly array $fichiers) {}

    public function verifier(): void
    {
        foreach ($this->fichiers as $fichier) {
            if (! is_file($fichier) || ! is_readable($fichier)) {
                throw new MajRefusee("Base SQLite illisible : {$fichier}.");
            }
        }
    }

    public function sauvegarder(string $dossier): void
    {
        $manifeste = [];

        foreach ($this->fichiers as $i => $fichier) {
            foreach (['', '-wal', '-shm'] as $suffixe) {
                if ($suffixe !== '' && ! is_file($fichier.$suffixe)) {
                    continue;
                }

                $copie = sprintf('%03d-%s%s', $i, basename($fichier), $suffixe);

                if (! copy($fichier.$suffixe, $dossier.'/'.$copie)) {
                    throw new MajEchouee("Sauvegarde impossible : {$fichier}{$suffixe}.");
                }

                $manifeste[$copie] = $fichier.$suffixe;
            }
        }

        file_put_contents($dossier.'/'.self::MANIFESTE, (string) json_encode($manifeste, JSON_UNESCAPED_SLASHES));
    }

    public function restaurer(string $dossier): void
    {
        $manifeste = json_decode((string) @file_get_contents($dossier.'/'.self::MANIFESTE), true);

        if (! is_array($manifeste)) {
            throw new MajEchouee('Manifeste de sauvegarde illisible : restauration impossible.');
        }

        foreach ($manifeste as $copie => $origine) {
            if (! is_string($copie) || ! is_string($origine) || ! copy($dossier.'/'.$copie, $origine)) {
                throw new MajEchouee('Restauration impossible : '.(is_string($origine) ? $origine : '?').'.');
            }
        }
    }
}
