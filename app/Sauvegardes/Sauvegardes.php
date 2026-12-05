<?php

declare(strict_types=1);

namespace App\Sauvegardes;

use App\Maj\ExecuteurCommandes;
use App\Maj\FabriqueSauvegarde;
use App\Maj\SauvegardeBase;
use App\Models\Organization;
use App\Onboarding\ReglagesOperations;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Sauvegardes de l'installation : une archive zip par sauvegarde (bases de toutes les organisations via
 * `SauvegardeBase`, fichiers de chaque organisation, manifeste), rangée dans un dossier hors de toute racine
 * d'organisation (`kintai.sauvegardes.dossier`, par défaut `storage/app/backups`).
 *
 * Le dossier est toujours désigné par un chemin absolu : le disque `local` est déraciné par organisation pendant une
 * requête d'organisation, il pointerait sur les fichiers d'un client. L'archive contient les données de TOUTES les
 * organisations : à ne jamais exposer à une organisation en SaaS (l'écran et le téléchargement sont réservés à l'auto-hébergé).
 * La rétention garde les N archives les plus récentes.
 */
final class Sauvegardes
{
    /** Nom d'une archive : seule forme acceptée pour un téléchargement ou une suppression (aucun chemin venu du client). */
    public const MOTIF_NOM = '/^kintai-\d{8}-\d{6}\.zip$/';

    public function __construct(private readonly ExecuteurCommandes $executeur, private readonly ?SauvegardeBase $bases = null) {}

    public function dossier(): string
    {
        return rtrim((string) config('kintai.sauvegardes.dossier'), '/\\');
    }

    /**
     * Crée l'archive puis applique la rétention.
     *
     * @return string chemin absolu de l'archive
     *
     * @throws RuntimeException
     */
    public function creer(): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException("L'extension PHP zip est nécessaire aux sauvegardes.");
        }

        $dossier = $this->dossier();

        if (! is_dir($dossier) && ! @mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            throw new RuntimeException("Dossier de sauvegardes impossible à créer : {$dossier}.");
        }

        $verrou = fopen($dossier.DIRECTORY_SEPARATOR.'.verrou', 'c');

        if ($verrou === false || ! flock($verrou, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Une sauvegarde est déjà en cours.');
        }

        $travail = $dossier.DIRECTORY_SEPARATOR.'.tmp-'.bin2hex(random_bytes(6));

        try {
            mkdir($travail, 0775, true);

            // Appelée depuis une requête d'organisation (écran d'administration), `run()` de chaque organisation restaure
            // ensuite l'organisation courante : la table des organisations est centrale (modèle Tenant).
            $archive = $this->assembler($dossier, $travail);
        } finally {
            $this->supprimerDossier($travail);
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }

        $this->purger();

        return $archive;
    }

    /**
     * Archives existantes, de la plus récente à la plus ancienne.
     *
     * @return list<array{nom: string, taille: int, date: int}>
     */
    public function liste(): array
    {
        $archives = [];

        foreach (glob($this->dossier().DIRECTORY_SEPARATOR.'kintai-*.zip') ?: [] as $chemin) {
            $nom = basename($chemin);

            if (preg_match(self::MOTIF_NOM, $nom) === 1 && is_file($chemin)) {
                $archives[] = ['nom' => $nom, 'taille' => (int) filesize($chemin), 'date' => (int) filemtime($chemin)];
            }
        }

        usort($archives, fn (array $a, array $b): int => strcmp($b['nom'], $a['nom']));

        return $archives;
    }

    /** Chemin d'une archive existante, ou null (nom invalide ou inconnu : aucun chemin n'est jamais construit depuis une saisie). */
    public function chemin(string $nom): ?string
    {
        if (preg_match(self::MOTIF_NOM, $nom) !== 1) {
            return null;
        }

        $chemin = $this->dossier().DIRECTORY_SEPARATOR.$nom;

        return is_file($chemin) ? $chemin : null;
    }

    public function supprimer(string $nom): bool
    {
        $chemin = $this->chemin($nom);

        return $chemin !== null && @unlink($chemin);
    }

    /** Garde les N archives les plus récentes (`kintai.sauvegardes.conserver`, au moins 1). */
    public function purger(): void
    {
        // Rétention réglée dans l'assistant d'initialisation : reportée dans la configuration, même hors organisation (cron).
        ReglagesOperations::appliquer();
        $conserver = max(1, (int) config('kintai.sauvegardes.conserver'));

        foreach (array_slice($this->liste(), $conserver) as $ancienne) {
            $this->supprimer($ancienne['nom']);
        }
    }

    private function assembler(string $dossier, string $travail): string
    {
        $bases = $this->bases ?? FabriqueSauvegarde::creer($this->executeur);
        $bases->verifier();
        $bases->sauvegarder($travail);

        $nom = 'kintai-'.date('Ymd-His').'.zip';
        $final = $dossier.DIRECTORY_SEPARATOR.$nom;
        $provisoire = $final.'.part';
        $zip = new ZipArchive;

        if ($zip->open($provisoire, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Archive impossible à créer : {$nom}.");
        }

        $organisations = [];

        foreach (glob($travail.DIRECTORY_SEPARATOR.'*') ?: [] as $fichier) {
            if (is_file($fichier)) {
                $zip->addFile($fichier, 'bases/'.basename($fichier));
            }
        }

        foreach (Organization::query()->orderBy('id')->get() as $organisation) {
            if (! $organisation instanceof Organization) {
                continue;
            }

            $organisations[] = (string) $organisation->getTenantKey();

            // Racines des disques de CETTE organisation (le déracinement suit le tenant initialisé).
            $racines = $organisation->run(fn (): array => [
                'prive' => Storage::disk('local')->path(''),
                'public' => Storage::disk('public')->path(''),
            ]);

            foreach ($racines as $type => $racine) {
                $this->ajouterDossier($zip, (string) $racine, 'fichiers/'.$organisation->getTenantKey().'/'.$type);
            }
        }

        $zip->addFromString('kintai-sauvegarde.json', (string) json_encode([
            'version' => config('kintai.version'),
            'date' => date('c'),
            'organisations' => $organisations,
        ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        if (! $zip->close()) {
            throw new RuntimeException("Écriture de l'archive impossible : {$nom}.");
        }

        if (! rename($provisoire, $final)) {
            throw new RuntimeException("Archive impossible à finaliser : {$nom}.");
        }

        @chmod($final, 0600);

        return $final;
    }

    private function ajouterDossier(ZipArchive $zip, string $racine, string $prefixe): void
    {
        $racine = rtrim($racine, '/\\');

        if ($racine === '' || ! is_dir($racine)) {
            return;
        }

        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterateur as $fichier) {
            if ($fichier instanceof \SplFileInfo && $fichier->isFile() && ! $fichier->isLink()) {
                $relatif = str_replace('\\', '/', substr($fichier->getPathname(), strlen($racine) + 1));
                $zip->addFile($fichier->getPathname(), $prefixe.'/'.$relatif);
            }
        }
    }

    private function supprimerDossier(string $dossier): void
    {
        if (! is_dir($dossier)) {
            return;
        }

        foreach (glob($dossier.DIRECTORY_SEPARATOR.'*') ?: [] as $fichier) {
            is_dir($fichier) ? $this->supprimerDossier($fichier) : @unlink($fichier);
        }

        @rmdir($dossier);
    }
}
