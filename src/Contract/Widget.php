<?php

declare(strict_types=1);

namespace Kintai\Contract;

use Closure;

/** Widget de tableau de bord : `$vue` est relative au bundle (rendue dans son espace de noms de vues). */
final class Widget
{
    /** @param  Closure(): array<string, mixed>|null  $donnees */
    public function __construct(
        public readonly string $id,
        public readonly string $vue,
        public readonly ?string $permission = null,
        public readonly int $ordre = 100,
        public readonly ?Closure $donnees = null,
    ) {}
}
