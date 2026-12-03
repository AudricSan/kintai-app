<?php

declare(strict_types=1);

namespace App\Maj;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Fabrique l'archive de release à partir d'un arbre construit (`composer install --no-dev`, `npm run build`).
 * Ne met dedans que ce que {@see Archive} accepte d'extraire : mêmes racines, mêmes exclusions (stockage, caches,
 * `public/hot`, `public/storage`, bundles), jamais de `.env`, `.git` ni de base SQLite. L'archive produite est donc
 * toujours recevable par l'updater (testé).
 */
final class ConstructeurArchive
{
    /**
     * @return int nombre de fichiers archivés
     *
     * @throws RuntimeException
     */
    public function construire(string $racine, string $sortie): int
    {
        $racine = rtrim(str_replace('\\', '/', $racine), '/');
        $zip = new ZipArchive;

        if ($zip->open($sortie, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Impossible de créer l'archive : {$sortie}");
        }

        $nombre = 0;

        foreach (Archive::RACINES as $element) {
            $chemin = $racine.'/'.$element;

            if (is_file($chemin)) {
                $this->ajouter($zip, $chemin, $element);
                $nombre++;
            } elseif (is_dir($chemin)) {
                $nombre += $this->ajouterDossier($zip, $racine, $chemin);
            }
        }

        $zip->close();

        return $nombre;
    }

    private function ajouterDossier(ZipArchive $zip, string $racine, string $dossier): int
    {
        $nombre = 0;
        $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS));

        foreach ($iterateur as $fichier) {
            // Les liens symboliques ne sont jamais archivés (l'updater les refuse).
            if ($fichier->isLink() || ! $fichier->isFile()) {
                continue;
            }

            $relatif = substr(str_replace('\\', '/', $fichier->getPathname()), strlen($racine) + 1);

            if ($this->exclu($relatif)) {
                continue;
            }

            $this->ajouter($zip, $fichier->getPathname(), $relatif);
            $nombre++;
        }

        return $nombre;
    }

    private function ajouter(ZipArchive $zip, string $chemin, string $nom): void
    {
        $zip->addFile($chemin, $nom);
        // Droits explicites : lisible partout, exécutable seulement pour le point d'entrée en ligne de commande.
        $zip->setExternalAttributesName($nom, ZipArchive::OPSYS_UNIX, ($nom === 'artisan' ? 0100755 : 0100644) << 16);
    }

    private function exclu(string $relatif): bool
    {
        foreach (Archive::PROTEGES as $protege) {
            if ($relatif === $protege || str_starts_with($relatif, $protege.'/')) {
                return true;
            }
        }

        $segments = explode('/', $relatif);
        $dernier = $segments[count($segments) - 1];

        return str_starts_with($segments[0], '.env') || str_starts_with($segments[0], '.git') || str_contains($dernier, '.sqlite')
            || in_array('node_modules', $segments, true) || $dernier === '.DS_Store' || $dernier === 'Thumbs.db';
    }
}
