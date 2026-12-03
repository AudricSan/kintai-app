<?php

declare(strict_types=1);

namespace Kintai\Contract;

/**
 * Ce que l'application hôte offre à un gestionnaire de bundles : rien d'autre n'est garanti.
 */
interface PluginHost
{
    /** Version du noyau installé. */
    public function versionNoyau(): string;

    /** Dossier où installer un bundle (un sous-dossier par slug). */
    public function dossierInstallation(): string;

    /** Raison pour laquelle ce bundle ne serait pas chargé (compatibilité, confiance), ou null s'il peut l'être. */
    public function refus(Manifest $manifest): ?string;
}
