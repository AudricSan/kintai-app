<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

/** État statique du bundle de test de la révision 3 (remis à zéro à chaque test). */
final class Etat
{
    /** @var list<string> événements reçus : « classe:identifiant » */
    public static array $vus = [];

    /** @var list<string> organisations où la tâche cron a tourné */
    public static array $cron = [];

    /** @var list<string> organisations où la tâche cron doit échouer */
    public static array $cronEchoue = [];

    /** @var string fréquence de la tâche de test */
    public static string $frequence = '* * * * *';

    public static function reset(): void
    {
        self::$vus = [];
        self::$cron = [];
        self::$cronEchoue = [];
        self::$frequence = '* * * * *';
    }
}
