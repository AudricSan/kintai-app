<?php

use App\Onboarding\ReglagesOperations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Licence : revalidation quotidienne (sans objet en SaaS ou sans clé). Une panne du serveur ne fait rien perdre.
Schedule::command('kintai:licence:verifier')->daily()->withoutOverlapping();

// Mises à jour (auto-hébergé) : détection quotidienne ; application chaque minute, sans effet tant qu'aucune
// demande n'existe (écran d'administration ou KINTAI_MAJ_AUTO). Le code n'est jamais remplacé dans une requête web.
Schedule::command('kintai:maj:verifier')->daily()->withoutOverlapping();
Schedule::command('kintai:maj:appliquer')->everyMinute()->withoutOverlapping(120)->when(fn (): bool => config('kintai.mode') === 'selfhosted');

// Sauvegardes : chaque nuit (bases de toutes les organisations + fichiers, rétention). Un ordonnanceur externe peut
// aussi appeler POST /api/cron/sauvegarde avec le jeton KINTAI_CRON_TOKEN.
// L'assistant d'initialisation peut la désactiver (auto-hébergé) ; le déclenchement externe et l'écran restent possibles.
Schedule::command('kintai:backup')->dailyAt('02:30')->withoutOverlapping()->when(fn (): bool => ReglagesOperations::sauvegardeAuto());

// Journal d'activité : purge nocturne des lignes au-delà de la rétention (KINTAI_ACTIVITE_RETENTION_JOURS), organisation par organisation.
Schedule::command('kintai:activite:purger')->dailyAt('03:10')->withoutOverlapping();

// Bundles : tâches cron déclarées (révision 3 du contrat), chaque minute ; la fréquence propre à chaque tâche est évaluée par l'exécuteur.
Schedule::command('kintai:bundles:cron')->everyMinute()->withoutOverlapping(10);
