<?php

declare(strict_types=1);

/**
 * Affiche la version déclarée par config/kintai.php, sans charger Laravel : le workflow de release l'exécute avant
 * `composer install` (le fichier de configuration appelle `env()`, indisponible à ce stade). Même lecture que
 * App\Maj\Archive::versionDuCode().
 */
$contenu = @file_get_contents(__DIR__.'/../config/kintai.php');

if (! is_string($contenu) || preg_match("/'version'\s*=>\s*'([^']+)'/", $contenu, $correspondance) !== 1) {
    fwrite(STDERR, "Version introuvable dans config/kintai.php.\n");
    exit(1);
}

fwrite(STDOUT, $correspondance[1]);
