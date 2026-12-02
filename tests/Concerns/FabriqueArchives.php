<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Maj\Archive;
use Illuminate\Support\Facades\File;
use ZipArchive;

/** Fabrique de petites archives de release (valides ou piégées) dans un dossier temporaire supprimé en fin de test. */
trait FabriqueArchives
{
    private ?string $dossierArchives = null;

    protected function dossierTemporaire(string $suffixe = ''): string
    {
        $this->dossierArchives ??= sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-arch-'.uniqid('', true);
        $dossier = $this->dossierArchives.($suffixe === '' ? '' : DIRECTORY_SEPARATOR.$suffixe);
        File::ensureDirectoryExists($dossier);

        // Une seule fois par test : nettoyage de tout le dossier.
        if (! $this->nettoyageProgramme) {
            $this->nettoyageProgramme = true;
            $this->beforeApplicationDestroyed(fn () => File::deleteDirectory((string) $this->dossierArchives));
        }

        return $dossier;
    }

    private bool $nettoyageProgramme = false;

    /**
     * Contenu minimal d'une release valide : tout ce que {@see Archive::REQUIS} exige.
     *
     * @return array<string, string>
     */
    protected function contenuRelease(string $version = '1.1.0'): array
    {
        return [
            'artisan' => "<?php // artisan {$version}\n",
            'vendor/autoload.php' => "<?php // autoload {$version}\n",
            'config/kintai.php' => "<?php\n\nreturn [\n    'version' => '{$version}',\n];\n",
            'public/index.php' => "<?php // front {$version}\n",
            'public/build/manifest.json' => '{}',
            'app/Nouveau.php' => "<?php // app {$version}\n",
            'database/migrations/2027_01_01_000000_x.php' => "<?php // migration {$version}\n",
            'composer.json' => '{}',
        ];
    }

    /**
     * @param  array<string, string>  $fichiers  chemin => contenu (un nom finissant par `/` crée un dossier)
     * @param  array<string, int>  $attributsUnix  chemin => mode Unix complet (ex. 0120777 pour un lien)
     */
    protected function creerZip(array $fichiers, array $attributsUnix = [], ?string $chemin = null): string
    {
        $chemin ??= $this->dossierTemporaire().DIRECTORY_SEPARATOR.'release-'.uniqid().'.zip';
        File::ensureDirectoryExists(dirname($chemin));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        foreach ($fichiers as $nom => $contenu) {
            if (str_ends_with($nom, '/')) {
                $zip->addEmptyDir(rtrim($nom, '/'));
            } else {
                $zip->addFromString($nom, $contenu);
            }
        }

        foreach ($attributsUnix as $nom => $mode) {
            $zip->setExternalAttributesName($nom, ZipArchive::OPSYS_UNIX, $mode << 16);
        }

        $zip->close();

        return $chemin;
    }
}
