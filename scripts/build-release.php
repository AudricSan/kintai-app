<?php

declare(strict_types=1);

/**
 * Construit l'archive de release depuis l'arbre courant (après `composer install --no-dev` et `npm run build`).
 *
 *   php scripts/build-release.php dist/kintai-1.2.0.zip
 */

use App\Maj\ConstructeurArchive;

require __DIR__.'/../vendor/autoload.php';

$sortie = $argv[1] ?? '';

if ($sortie === '') {
    fwrite(STDERR, "Usage : php scripts/build-release.php <archive.zip>\n");
    exit(2);
}

if (! is_dir(dirname($sortie))) {
    mkdir(dirname($sortie), 0775, true);
}

$nombre = (new ConstructeurArchive)->construire(dirname(__DIR__), $sortie);

fwrite(STDOUT, "{$nombre} fichiers archivés dans {$sortie}\n");
