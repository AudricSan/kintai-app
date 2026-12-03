<?php

declare(strict_types=1);

namespace Kintai\Bundles\DemandeTest;

/** État partagé du bundle de test (remis à zéro par chaque test). */
final class Etat
{
    /** @var list<array{int, ?string, string}> */
    public static array $journal = [];

    /** @var array<int, array{int, string, string}> demande => [employé, début, fin] approuvées */
    public static array $absences = [];

    public static bool $echouer = false;

    public static bool $bloquante = true;

    public static function reset(): void
    {
        self::$journal = [];
        self::$absences = [];
        self::$echouer = false;
        self::$bloquante = true;
    }
}
