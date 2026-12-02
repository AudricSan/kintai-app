<?php

declare(strict_types=1);

namespace App\Maj;

use ZipArchive;

/**
 * Lecture sûre d'une archive de release. N'est appelée **qu'après** la vérification de la signature, mais ne
 * fait pas confiance pour autant : tout est validé avant la moindre écriture, puis chaque entrée est copiée
 * une à une (jamais `extractTo`).
 *
 * Refus : chemin avec `..`, `.`, segment vide, antislash, octet nul, chemin absolu ou lettre de lecteur
 * (zip-slip) ; lien symbolique ou fichier spécial ; trop d'entrées, entrée ou total trop gros, taux de
 * compression de bombe ; `.env`, `.git` ou base SQLite dans l'archive ; fichiers indispensables absents.
 * Ignorés sans erreur : tout ce qui n'est pas du code de l'application (voir {@see self::RACINES}) et les
 * chemins protégés (voir {@see self::PROTEGES}), qui ne sont jamais remplacés par une mise à jour.
 */
class Archive
{
    /** Éléments racine que la mise à jour remplace. */
    public const RACINES = ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'src', 'vendor', 'artisan', 'composer.json', 'composer.lock'];

    /** Dossiers dont on remplace les enfants un par un, jamais le dossier entier (ils contiennent des données locales). */
    public const PARENTS_PARTIELS = ['bootstrap', 'database', 'public'];

    /** Chemins locaux : jamais écrasés, jamais extraits (stockage, secrets, caches, bundles installés). */
    public const PROTEGES = ['storage', 'bootstrap/cache', 'public/storage', 'public/hot', 'bundles'];

    /** Fichiers sans lesquels la nouvelle version ne peut pas démarrer. */
    public const REQUIS = ['artisan', 'vendor/autoload.php', 'config/kintai.php', 'public/index.php', 'public/build/manifest.json'];

    public function __construct(
        private readonly int $entreesMax = 30000,
        private readonly int $tailleTotaleMax = 600 * 1024 * 1024,
        private readonly int $tailleEntreeMax = 150 * 1024 * 1024,
    ) {}

    /**
     * Extrait le code de l'archive dans `$destination` (dossier vide créé par l'appelant).
     *
     * @return list<string> unités à échanger, relatives à la racine (ex. `app`, `vendor`, `public/build`)
     *
     * @throws ArchiveRefusee
     */
    public function extraire(string $archive, string $destination): array
    {
        $zip = new ZipArchive;

        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new ArchiveRefusee('Archive illisible.');
        }

        try {
            $entrees = $this->valider($zip);

            foreach ($entrees as $entree) {
                $this->copier($zip, $entree, $destination);
            }
        } finally {
            $zip->close();
        }

        foreach (self::REQUIS as $requis) {
            if (! is_file($destination.'/'.$requis)) {
                throw new ArchiveRefusee("Fichier indispensable absent de l'archive : {$requis}.");
            }
        }

        return $this->unites($destination);
    }

    /** Version déclarée par le code livré (`config/kintai.php`) ; null si illisible. */
    public function versionDuCode(string $dossier): ?string
    {
        $contenu = @file_get_contents($dossier.'/config/kintai.php');

        return is_string($contenu) && preg_match("/'version'\s*=>\s*'([^']+)'/", $contenu, $m) === 1 ? $m[1] : null;
    }

    /**
     * Valide toutes les entrées avant toute écriture.
     *
     * @return list<array{index: int, nom: string, dossier: bool, taille: int}> entrées à extraire
     */
    private function valider(ZipArchive $zip): array
    {
        if ($zip->numFiles > $this->entreesMax) {
            throw new ArchiveRefusee('Archive trop volumineuse (trop d\'entrées).');
        }

        $retenues = [];
        $total = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);

            if ($stat === false) {
                throw new ArchiveRefusee('Entrée illisible.');
            }

            $nom = $stat['name'];
            $dossier = str_ends_with($nom, '/');
            $segments = $this->segmentsSurs($nom);

            $this->refuserSpecial($zip, $i, $nom);

            $taille = (int) $stat['size'];
            $compresse = (int) $stat['comp_size'];
            $total += $taille;

            if ($taille > $this->tailleEntreeMax || $total > $this->tailleTotaleMax) {
                throw new ArchiveRefusee('Archive trop volumineuse (taille décompressée).');
            }

            if ($compresse > 0 && $taille > 10 * 1024 * 1024 && intdiv($taille, $compresse) > 200) {
                throw new ArchiveRefusee('Taux de compression suspect (bombe de décompression).');
            }

            $this->refuserSensible($segments, $nom);

            if (! $this->aExtraire($segments)) {
                continue;
            }

            $retenues[] = ['index' => $i, 'nom' => implode('/', $segments), 'dossier' => $dossier, 'taille' => $taille];
        }

        return $retenues;
    }

    /**
     * Segments d'un chemin d'entrée, après les contrôles anti zip-slip.
     *
     * @return list<string>
     */
    private function segmentsSurs(string $nom): array
    {
        if ($nom === '' || str_contains($nom, "\0") || str_contains($nom, '\\') || str_starts_with($nom, '/') || preg_match('/^[A-Za-z]:/', $nom) === 1) {
            throw new ArchiveRefusee("Chemin refusé dans l'archive : {$nom}");
        }

        $segments = explode('/', rtrim($nom, '/'));

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new ArchiveRefusee("Chemin refusé dans l'archive : {$nom}");
            }
        }

        return $segments;
    }

    private function refuserSpecial(ZipArchive $zip, int $index, string $nom): void
    {
        $systeme = 0;
        $attributs = 0;

        if (! $zip->getExternalAttributesIndex($index, $systeme, $attributs) || $systeme !== ZipArchive::OPSYS_UNIX) {
            return;
        }

        $type = ($attributs >> 16) & 0xF000;

        // 0x8000 fichier ordinaire, 0x4000 dossier, 0 non renseigné ; tout le reste (lien 0xA000, périphérique...) est refusé.
        if (! in_array($type, [0x8000, 0x4000, 0], true)) {
            throw new ArchiveRefusee("Lien symbolique ou fichier spécial refusé : {$nom}");
        }
    }

    /** @param  list<string>  $segments */
    private function refuserSensible(array $segments, string $nom): void
    {
        $premier = $segments[0];
        $dernier = $segments[count($segments) - 1];

        if (str_starts_with($premier, '.env') || str_starts_with($premier, '.git') || str_contains($dernier, '.sqlite')) {
            throw new ArchiveRefusee("Fichier sensible dans l'archive : {$nom}");
        }
    }

    /** @param  list<string>  $segments */
    private function aExtraire(array $segments): bool
    {
        if (! in_array($segments[0], self::RACINES, true)) {
            return false;
        }

        $chemin = implode('/', $segments);

        foreach (self::PROTEGES as $protege) {
            if ($chemin === $protege || str_starts_with($chemin, $protege.'/')) {
                return false;
            }
        }

        return true;
    }

    /** @param  array{index: int, nom: string, dossier: bool, taille: int}  $entree */
    private function copier(ZipArchive $zip, array $entree, string $destination): void
    {
        $cible = rtrim($destination, '/\\').'/'.$entree['nom'];

        if ($entree['dossier']) {
            if (! is_dir($cible) && ! mkdir($cible, 0775, true) && ! is_dir($cible)) {
                throw new ArchiveRefusee("Dossier impossible à créer : {$entree['nom']}");
            }

            return;
        }

        $dossierParent = dirname($cible);

        if (! is_dir($dossierParent) && ! mkdir($dossierParent, 0775, true) && ! is_dir($dossierParent)) {
            throw new ArchiveRefusee("Dossier impossible à créer : {$entree['nom']}");
        }

        $source = $zip->getStream($zip->getNameIndex($entree['index']) ?: '');
        $sortie = fopen($cible, 'wb');

        if ($source === false || $sortie === false) {
            throw new ArchiveRefusee("Entrée impossible à extraire : {$entree['nom']}");
        }

        // Plafond sur les octets réellement lus : la taille annoncée par l'archive n'est qu'une déclaration.
        $ecrits = 0;

        while (! feof($source)) {
            $bloc = fread($source, 65536);

            if ($bloc === false) {
                break;
            }

            $ecrits += strlen($bloc);

            if ($ecrits > $this->tailleEntreeMax || $ecrits > $entree['taille'] + 1024) {
                fclose($source);
                fclose($sortie);

                throw new ArchiveRefusee("Entrée plus grosse que déclarée : {$entree['nom']}");
            }

            fwrite($sortie, $bloc);
        }

        fclose($source);
        fclose($sortie);
    }

    /**
     * Unités à échanger : chaque élément racine, sauf les parents partiels dont on prend les enfants.
     *
     * @return list<string>
     */
    private function unites(string $destination): array
    {
        $unites = [];

        foreach (self::RACINES as $racine) {
            $chemin = $destination.'/'.$racine;

            if (! file_exists($chemin)) {
                continue;
            }

            if (! in_array($racine, self::PARENTS_PARTIELS, true)) {
                $unites[] = $racine;

                continue;
            }

            $enfants = array_values(array_diff(scandir($chemin) ?: [], ['.', '..']));
            sort($enfants);

            foreach ($enfants as $enfant) {
                $unites[] = $racine.'/'.$enfant;
            }
        }

        return $unites;
    }
}
