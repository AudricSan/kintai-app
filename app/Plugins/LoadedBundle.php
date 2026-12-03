<?php

declare(strict_types=1);

namespace App\Plugins;

use Kintai\Contract\Bundle;
use Kintai\Contract\Manifest;

/** Un dossier de bundle examiné au démarrage : son état, la raison en cas d'échec, et le bundle si chargé. */
final class LoadedBundle
{
    public function __construct(
        public readonly string $chemin,
        public Etat $etat,
        public ?string $raison = null,
        public readonly ?Manifest $manifest = null,
        public ?Bundle $bundle = null,
        /** @var array<string, mixed> */
        public array $declarations = [],
        public readonly string $niveau = 'tiers',
    ) {}

    public function estCharge(): bool
    {
        return $this->etat === Etat::Charge;
    }

    public function slug(): string
    {
        return $this->manifest->slug ?? basename($this->chemin);
    }
}
