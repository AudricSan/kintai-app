<?php

declare(strict_types=1);

namespace App\Maj;

/** Code de sortie et sortie combinée d'une commande. */
final class ResultatCommande
{
    public function __construct(public readonly int $code, public readonly string $sortie = '') {}

    public function reussie(): bool
    {
        return $this->code === 0;
    }
}
