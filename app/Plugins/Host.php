<?php

declare(strict_types=1);

namespace App\Plugins;

use Kintai\Contract\Manifest;
use Kintai\Contract\PluginHost;

/** Ce que le noyau expose à un gestionnaire de bundles installé en option. */
final class Host implements PluginHost
{
    public function __construct(private readonly TrustPolicy $confiance) {}

    public function versionNoyau(): string
    {
        return (string) config('kintai.version');
    }

    public function dossierInstallation(): string
    {
        /** @var list<string> $dossiers */
        $dossiers = array_values((array) config('kintai.plugins.dossiers'));

        return $dossiers[0] ?? storage_path('bundles');
    }

    public function refus(Manifest $manifest): ?string
    {
        return $manifest->compatibleAvec($this->versionNoyau()) ?? $this->confiance->refus($manifest);
    }
}
