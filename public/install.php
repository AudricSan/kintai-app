<?php

/**
 * Installateur web de Kintai (auto-hébergé, sans Node). Enveloppe mince : toute la logique est dans App\Install\*.
 *
 * Verrouillé dès qu'une installation existe (fichier storage/installed.lock, ou .env portant déjà une APP_KEY) :
 * livré avec chaque version, il ne peut jamais recréer une instance. Après l'installation, supprimez ce fichier.
 */

declare(strict_types=1);
use App\Install\Page;

$base = dirname(__DIR__);

if (! is_file($base.'/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Dépendances absentes (dossier vendor/). Utilisez l'archive de publication, ou lancez « composer install --no-dev ».\n";
    exit;
}

require $base.'/vendor/autoload.php';

$reponse = (new Page($base))->repondre(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_GET,
    $_POST,
    $_COOKIE,
    // Environnement du processus inclus : une instance configurée par l'environnement (sans .env) doit rester verrouillée.
    array_merge(getenv(), $_ENV, $_SERVER),
);

http_response_code($reponse['statut']);

foreach ($reponse['entetes'] as $nom => $valeur) {
    header($nom.': '.$valeur);
}

echo $reponse['corps'];
