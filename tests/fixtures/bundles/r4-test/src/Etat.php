<?php

declare(strict_types=1);

namespace Kintai\Bundles\R4Test;

/** État statique du bundle de test de la révision 4 (remis à zéro à chaque test). */
final class Etat
{
    /** @var list<string> événements reçus : « demande:ancien>nouveau » */
    public static array $vus = [];

    public static bool $ecouteurLeve = false;

    public static bool $delegueLeve = false;

    public static function reset(): void
    {
        self::$vus = [];
        self::$ecouteurLeve = false;
        self::$delegueLeve = false;
    }
}
