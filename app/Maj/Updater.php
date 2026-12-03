<?php

declare(strict_types=1);

namespace App\Maj;

use FilesystemIterator;
use Illuminate\Support\Facades\Http;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Applique une release : télécharger, **vérifier la signature avant d'ouvrir l'archive**, extraire en
 * mise en scène, maintenance, sauvegarde des bases, échange du code par `rename()`, migrations (dans un
 * sous-processus : le processus courant a encore l'ancien code), et **retour arrière automatique** (code et
 * bases) au moindre échec. Aucun code d'une archive non signée n'est jamais exécuté ni même extrait.
 *
 * Tout se passe dans `$racine` (injectable : les tests ne touchent jamais à la vraie application). La mise
 * en scène vit sous `storage/app/maj/` pour que `rename()` reste sur le même volume. Sont préservés, par
 * construction de {@see Archive} : `.env`, `storage/`, les bundles, les bases SQLite, `public/storage`.
 *
 * Pendant l'échange, le processus courant garde l'ancien code en mémoire mais lirait un `vendor` neuf : on ne
 * charge donc plus de classe nouvelle dans cette fenêtre (exécuteur et maintenance sont construits d'avance,
 * un `php -v` préalable charge les classes de processus, l'état n'est écrit qu'au début et à la fin).
 *
 * Limite assumée : le retour arrière ne couvre pas un échec **pendant** la restauration elle-même ; le site
 * reste alors en maintenance (voir {@see MajEchouee::$retourArriereComplet}) et le journal dit quoi faire.
 */
class Updater
{
    private const TAILLE_ARCHIVE_MAX = 700 * 1024 * 1024;

    public function __construct(
        private readonly string $racine,
        private readonly VerificateurSignature $signature,
        private readonly Archive $archive,
        private readonly SauvegardeBase $sauvegarde,
        private readonly ExecuteurCommandes $executeur,
        private readonly ModeMaintenance $maintenance,
        private readonly StatutMaj $statut,
    ) {}

    /**
     * @throws MajRefusee si la mise à jour est refusée avant toute modification
     * @throws MajEchouee si elle a échoué en cours de route (retour arrière tenté)
     */
    public function appliquer(Release $release, int $conserver = 2): void
    {
        $this->verifierPrerequis($release);

        $verrou = $this->verrouiller();
        $dossier = $this->racine.'/storage/app/maj/'.date('YmdHis').'-'.$release->version;

        try {
            $this->statut->debuter($release->version);

            try {
                mkdir($dossier.'/bases', 0775, true);
                $archive = $this->telecharger($release, $dossier);
                $unites = $this->preparer($release, $archive, $dossier);
            } catch (MajRefusee|ArchiveRefusee $e) {
                $this->supprimer($dossier);
                $this->statut->terminer(StatutMaj::REFUSEE, $e->getMessage());

                throw $e instanceof MajRefusee ? $e : new MajRefusee($e->getMessage(), 0, $e);
            }

            $this->installer($unites, $dossier);
            $this->nettoyer($dossier, $conserver);
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }

    /** @throws MajRefusee */
    private function verifierPrerequis(Release $release): void
    {
        if (config('kintai.mode') !== 'selfhosted') {
            throw new MajRefusee('Les mises à jour par l\'application sont réservées à l\'auto-hébergé (SaaS : déploiement par l\'exploitant).');
        }

        if (! $this->signature->disponible()) {
            throw new MajRefusee('Aucune clé publique de release n\'est embarquée : mise à jour refusée.');
        }

        if (! SourceReleases::plusRecente($release->version)) {
            throw new MajRefusee("La version {$release->version} n'est pas plus récente que la version installée : mise à jour refusée.");
        }

        if (preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $release->version) !== 1) {
            throw new MajRefusee('Numéro de version invalide.');
        }

        // Charge aussi les classes de processus avant l'échange du code, et vérifie que PHP est exécutable.
        if (! $this->executeur->executer([$this->binairePhp(), '-v'], $this->racine)->reussie()) {
            throw new MajRefusee('Impossible de lancer PHP en ligne de commande : migrations impossibles, mise à jour refusée.');
        }

        $this->sauvegarde->verifier();
    }

    /** @return resource */
    private function verrouiller()
    {
        $dossier = $this->racine.'/storage/app/maj';

        if (! is_dir($dossier) && ! mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            throw new MajRefusee('Dossier de mise à jour impossible à créer.');
        }

        $verrou = fopen($dossier.'/verrou', 'c');

        if ($verrou === false || ! flock($verrou, LOCK_EX | LOCK_NB)) {
            throw new MajRefusee('Une mise à jour est déjà en cours.');
        }

        return $verrou;
    }

    /** @throws MajRefusee */
    private function telecharger(Release $release, string $dossier): string
    {
        $archive = $dossier.'/archive.zip';

        $this->statut->etape('Téléchargement de l\'archive');
        $reponse = Http::withHeaders(['User-Agent' => 'Kintai-Updater/1.0'])
            ->timeout(max(10, (int) config('kintai.maj.delai_telechargement', 300)))
            ->withOptions(['sink' => $archive])
            ->get($release->urlArchive);

        if (! $reponse->successful() || ! is_file($archive)) {
            throw new MajRefusee('Téléchargement de l\'archive impossible.');
        }

        if (filesize($archive) > self::TAILLE_ARCHIVE_MAX) {
            throw new MajRefusee('Archive trop volumineuse.');
        }

        $this->statut->etape('Vérification de la signature');
        $signature = Http::withHeaders(['User-Agent' => 'Kintai-Updater/1.0'])->timeout(30)->get($release->urlSignature);
        $empreinte = hash_file('sha256', $archive);

        if (! $signature->successful() || strlen($signature->body()) > 1024 || $empreinte === false
            || ! $this->signature->verifier($release->version, $empreinte, $signature->body())) {
            throw new MajRefusee('Signature de l\'archive invalide : mise à jour refusée, rien n\'a été modifié.');
        }

        return $archive;
    }

    /**
     * Extrait l'archive **signée** en mise en scène et contrôle sa cohérence.
     *
     * @return list<string> unités à échanger
     *
     * @throws MajRefusee|ArchiveRefusee
     */
    private function preparer(Release $release, string $archive, string $dossier): array
    {
        $this->statut->etape('Extraction de l\'archive');
        $nouveau = $dossier.'/nouveau';
        mkdir($nouveau, 0775, true);

        $unites = $this->archive->extraire($archive, $nouveau);

        if ($this->archive->versionDuCode($nouveau) !== $release->version) {
            throw new MajRefusee('La version du code livré ne correspond pas à celle de la release.');
        }

        return $unites;
    }

    /**
     * @param  list<string>  $unites
     *
     * @throws MajEchouee
     */
    private function installer(array $unites, string $dossier): void
    {
        /** @var list<array{unite: string, existait: bool}> $echanges */
        $echanges = [];
        $migrationLancee = false;
        $retourArriereComplet = true;

        $this->statut->etape('Mode maintenance');
        $this->maintenance->activer();

        try {
            $this->statut->etape('Sauvegarde des bases');
            $this->sauvegarde->sauvegarder($dossier.'/bases');

            $this->statut->etape('Remplacement du code');
            $this->echanger($unites, $dossier, $echanges);
            $this->viderCaches();

            $this->statut->etape('Migrations');
            $migrationLancee = true;
            $this->migrer();
            $this->redemarrerFile();

            $this->statut->etape('Mise à jour terminée');
        } catch (Throwable $e) {
            $retourArriereComplet = $this->retourArriere($echanges, $dossier, $migrationLancee);
            $message = $e->getMessage().($retourArriereComplet
                ? ' Retour arrière effectué : l\'ancienne version est restaurée.'
                : ' RETOUR ARRIÈRE INCOMPLET : le site reste en maintenance, restaurez à la main depuis '.$dossier.'.');

            $this->statut->terminer(StatutMaj::ECHOUEE, $message, $retourArriereComplet);

            $echec = new MajEchouee($message, 0, $e);
            $echec->retourArriereComplet = $retourArriereComplet;

            throw $echec;
        } finally {
            // Sauf retour arrière incomplet : le site ne doit pas rouvrir sur un état incohérent.
            if ($retourArriereComplet) {
                $this->maintenance->desactiver();
            }
        }

        $this->statut->terminer(StatutMaj::REUSSIE);
    }

    /**
     * Remplace chaque unité par sa version neuve ; l'ancienne est rangée dans `ancien/` (rien n'est détruit).
     *
     * @param  list<string>  $unites
     * @param  list<array{unite: string, existait: bool}>  $echanges  rempli au fur et à mesure (pour le retour arrière)
     *
     * @throws MajEchouee
     */
    private function echanger(array $unites, string $dossier, array &$echanges): void
    {
        foreach ($unites as $unite) {
            $cible = $this->racine.'/'.$unite;
            $ancien = $dossier.'/ancien/'.$unite;
            $existait = file_exists($cible) || is_link($cible);

            if ($existait) {
                $this->creerDossier(dirname($ancien));

                if (! @rename($cible, $ancien)) {
                    throw new MajEchouee("Impossible de ranger l'ancienne version de {$unite}.");
                }
            }

            $echanges[] = ['unite' => $unite, 'existait' => $existait];
            $this->creerDossier(dirname($cible));

            if (! @rename($dossier.'/nouveau/'.$unite, $cible)) {
                throw new MajEchouee("Impossible de mettre en place la nouvelle version de {$unite}.");
            }
        }
    }

    /** Les caches de démarrage (paquets, services) décrivent l'ancien `vendor` : on les supprime, Laravel les reconstruit. */
    private function viderCaches(): void
    {
        foreach (glob($this->racine.'/bootstrap/cache/*.php') ?: [] as $fichier) {
            @unlink($fichier);
        }
    }

    /** @throws MajEchouee */
    private function migrer(): void
    {
        $php = $this->binairePhp();

        foreach ([['migrate', '--force', '--no-interaction'], ['kintai:tenants:migrate']] as $arguments) {
            $resultat = $this->executeur->executer([$php, 'artisan', ...$arguments], $this->racine);

            if (! $resultat->reussie()) {
                throw new MajEchouee("La commande « {$arguments[0]} » a échoué (code {$resultat->code}) : ".mb_substr($resultat->sortie, -400));
            }
        }
    }

    /**
     * Un `queue:work` déjà lancé garde l'ancien code en mémoire alors que `vendor` a changé : on lui demande de
     * redémarrer (il le fait après son job en cours). Au mieux : un échec ici n'annule pas une mise à jour réussie.
     */
    private function redemarrerFile(): void
    {
        $this->statut->etape('Redémarrage des workers de file');

        try {
            $this->executeur->executer([$this->binairePhp(), 'artisan', 'queue:restart'], $this->racine);
        } catch (Throwable) {
            // Sans importance pour la réussite de la mise à jour.
        }
    }

    /**
     * Remet le code (dans l'ordre inverse) puis, si les migrations ont commencé, les bases.
     *
     * @param  list<array{unite: string, existait: bool}>  $echanges
     */
    private function retourArriere(array $echanges, string $dossier, bool $migrationLancee): bool
    {
        $complet = true;

        foreach (array_reverse($echanges) as $echange) {
            $cible = $this->racine.'/'.$echange['unite'];

            try {
                if (file_exists($cible) || is_link($cible)) {
                    $this->creerDossier(dirname($dossier.'/echec/'.$echange['unite']));

                    if (! @rename($cible, $dossier.'/echec/'.$echange['unite'])) {
                        $complet = false;

                        continue;
                    }
                }

                if ($echange['existait'] && ! @rename($dossier.'/ancien/'.$echange['unite'], $cible)) {
                    $complet = false;
                }
            } catch (Throwable) {
                $complet = false;
            }
        }

        if ($migrationLancee) {
            try {
                $this->sauvegarde->restaurer($dossier.'/bases');
            } catch (Throwable) {
                $complet = false;
            }
        }

        return $complet;
    }

    /** Garde la sauvegarde de cette mise à jour (ancien code + bases), supprime le reste et les plus anciennes. */
    private function nettoyer(string $dossier, int $conserver): void
    {
        $this->supprimer($dossier.'/nouveau');
        @unlink($dossier.'/archive.zip');

        $anciens = glob($this->racine.'/storage/app/maj/[0-9]*-*', GLOB_ONLYDIR) ?: [];
        rsort($anciens);

        foreach (array_slice($anciens, max(1, $conserver)) as $ancien) {
            $this->supprimer($ancien);
        }
    }

    private function binairePhp(): string
    {
        // Sous PHP-FPM ou Apache, PHP_BINARY n'est pas le client en ligne de commande.
        return PHP_SAPI === 'cli' ? PHP_BINARY : (PHP_BINDIR.DIRECTORY_SEPARATOR.'php');
    }

    private function creerDossier(string $dossier): void
    {
        if (! is_dir($dossier) && ! @mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            throw new MajEchouee("Dossier impossible à créer : {$dossier}.");
        }
    }

    /** Suppression récursive sans suivre les liens symboliques (et sans dépendre d'une classe du framework). */
    private function supprimer(string $chemin): void
    {
        if (is_link($chemin) || is_file($chemin)) {
            @unlink($chemin);

            return;
        }

        if (! is_dir($chemin)) {
            return;
        }

        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($chemin, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterateur as $element) {
            if ($element->isLink() || $element->isFile()) {
                @unlink($element->getPathname());
            } else {
                @rmdir($element->getPathname());
            }
        }

        @rmdir($chemin);
    }
}
