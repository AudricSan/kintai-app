<?php

declare(strict_types=1);

namespace Kintai\Contract\Pointage;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/** Pointage d'un employé dans un magasin : début, et fin si le pointage est clos. */
final class Pointage
{
    public function __construct(
        public readonly int $utilisateurId,
        public readonly int $magasinId,
        public readonly CarbonInterface $debut,
        public readonly ?CarbonInterface $fin = null,
    ) {
        if ($fin !== null && $fin->lt($debut)) {
            throw new InvalidArgumentException('Un pointage ne finit pas avant son début.');
        }
    }
}
