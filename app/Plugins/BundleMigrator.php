<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Throwable;

/**
 * Migrations des bundles, dans la base de l'organisation courante (à appeler dans `$organisation->run()`).
 *
 * Les noms de migration sont des clés globales de la table `migrations` : chaque fichier d'un bundle doit
 * donc porter son slug (`AAAA_MM_JJ_HHMMSS_<slug_avec_underscores>_...php`), ce qui est vérifié au chargement.
 */
final class BundleMigrator
{
    public function __construct(
        private readonly BundleLoader $chargeur,
        private readonly BundleActivations $activations,
        private readonly DroitsProprietaire $droits,
    ) {}

    /** Migre le bundle donné (sans effet s'il ne déclare pas de migrations). @throws RuntimeException en cas d'échec */
    public function migrerBundle(string $slug): void
    {
        $dossier = $this->chargeur->charge($slug)?->declarations['migrations'] ?? null;

        if (! is_string($dossier)) {
            return;
        }

        try {
            $code = Artisan::call('migrate', ['--force' => true, '--path' => [$dossier], '--realpath' => true]);
        } catch (Throwable $e) {
            throw new RuntimeException("Migrations du bundle {$slug} en échec : {$e->getMessage()}", 0, $e);
        }

        if ($code !== 0) {
            throw new RuntimeException("Migrations du bundle {$slug} en échec : ".trim(Artisan::output()));
        }
    }

    /** Migre tous les bundles actifs de l'organisation courante. @throws RuntimeException au premier échec */
    public function migrerOrganisationCourante(): void
    {
        // La table des activations vient peut-être d'être créée par les migrations du noyau.
        $this->activations->flush();

        foreach ($this->activations->actifs() as $slug) {
            $this->migrerBundle($slug);
            // Une mise à jour du bundle a pu ajouter des clés de permission : le propriétaire doit les détenir.
            $this->droits->accorderAuProprietaire($slug);
        }
    }

    /** @throws RuntimeException si un fichier de migration ne porte pas le slug du bundle */
    public static function verifierNoms(string $slug, string $dossier): void
    {
        $prefixe = str_replace('-', '_', $slug);

        foreach (glob($dossier.DIRECTORY_SEPARATOR.'*.php') ?: [] as $fichier) {
            if (preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}_'.preg_quote($prefixe, '/').'_[a-z0-9_]+\.php$/', basename($fichier)) !== 1) {
                throw new RuntimeException('Migration « '.basename($fichier)." » : le nom doit être AAAA_MM_JJ_HHMMSS_{$prefixe}_....php.");
            }
        }
    }
}
