<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Plugins\BundleLoader;
use App\Plugins\LoadedBundle;
use Illuminate\Support\Facades\File;

/**
 * Aides de test du moteur de plugins. Les fournisseurs démarrent avant setUp() : un test charge ses
 * bundles avec le même chargeur que le démarrage réel (dossier d'exemple ou bundle temporaire).
 */
trait ChargeBundles
{
    protected function dossierExemple(): string
    {
        return base_path('bundles-exemple/exemple');
    }

    /** Ajoute des slugs à la liste blanche « validés » (utile quand le test tourne en mode saas). */
    protected function autoriser(string ...$slugs): void
    {
        config(['kintai.plugins.valides' => array_values(array_unique([...(array) config('kintai.plugins.valides'), ...$slugs]))]);
    }

    /** Charge le bundle d'exemple, déclaré officiel pour le test (donc aussi chargé en mode saas). */
    protected function chargerExemple(): LoadedBundle
    {
        config(['kintai.plugins.officiels' => array_values(array_unique([...(array) config('kintai.plugins.officiels'), 'exemple']))]);

        return $this->app->make(BundleLoader::class)->chargerUn($this->dossierExemple());
    }

    /**
     * Crée un bundle temporaire (supprimé en fin de test) et renvoie son dossier.
     *
     * @param  array<string, mixed>  $manifest  champs de bundle.json à écraser (null supprime le champ)
     * @param  array<string, string>|null  $fichiers  chemin relatif => contenu ; `src/TestBundle.php` par défaut
     * @param  string  $corps  méthodes PHP ajoutées à la classe du bundle par défaut
     */
    protected function creerBundle(string $slug, array $manifest = [], ?array $fichiers = null, string $corps = ''): string
    {
        $dossier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-bundle-'.uniqid('', true).DIRECTORY_SEPARATOR.$slug;
        File::makeDirectory($dossier, 0777, true);

        $espace = 'Kintai\\Tmp\\B'.str_replace('.', '', uniqid('', true));
        $defaut = [
            'slug' => $slug,
            'nom' => ucfirst($slug),
            'version' => '1.0.0',
            'noyau_min' => '0.3.0',
            'auteur' => 'Test',
            'confiance' => 'tiers',
            'classe' => $espace.'\\TestBundle',
            'autoload' => [$espace.'\\' => 'src/'],
            'contrat' => 1,
        ];

        $json = array_filter(array_merge($defaut, $manifest), fn (mixed $v): bool => $v !== null);
        File::put($dossier.'/bundle.json', (string) json_encode($json));

        $fichiers ??= [
            'src/TestBundle.php' => "<?php\n\nnamespace {$espace};\n\nfinal class TestBundle extends \\Kintai\\Contract\\Bundle {\n{$corps}\n}\n",
        ];

        foreach ($fichiers as $relatif => $contenu) {
            File::ensureDirectoryExists(dirname($dossier.'/'.$relatif));
            File::put($dossier.'/'.$relatif, $contenu);
        }

        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(dirname($dossier)));

        return $dossier;
    }
}
