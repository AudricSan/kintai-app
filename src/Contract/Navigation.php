<?php

declare(strict_types=1);

namespace Kintai\Contract;

/** Entrée de menu d'un bundle : `$route` est relatif au bundle (`index` = `bundle.<slug>.index`). */
final class Navigation
{
    public function __construct(
        public readonly string $libelle,
        public readonly string $route,
        public readonly ?string $permission = null,
        public readonly int $ordre = 100,
    ) {}
}
