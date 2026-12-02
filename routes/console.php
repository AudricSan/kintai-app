<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Licence : revalidation quotidienne (sans objet en SaaS ou sans clé). Une panne du serveur ne fait rien perdre.
Schedule::command('kintai:licence:verifier')->daily()->withoutOverlapping();
