<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Http\Middleware\ResolveOrganization;
use App\Webhooks\Evenements;
use Cron\CronExpression;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Kintai\Contract\Absences\FournisseurAbsences;
use Kintai\Contract\Bundle;
use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Demandes\Champ;
use Kintai\Contract\Demandes\DestinatairesSupplementaires;
use Kintai\Contract\Demandes\RefusDelegue;
use Kintai\Contract\Demandes\TypeDeDemande;
use Kintai\Contract\Magasins\FonctionMagasin;
use Kintai\Contract\Manifest;
use Kintai\Contract\ManifestInvalide;
use Kintai\Contract\Navigation;
use Kintai\Contract\Notifications\TypeDeNotification;
use Kintai\Contract\Pointage\FournisseurPointages;
use Kintai\Contract\Profil\SectionProfil;
use Kintai\Contract\Ventes\FournisseurVentes;
use Kintai\Contract\Widget;
use RuntimeException;
use Throwable;

/**
 * Découvre et charge les bundles au démarrage de l'application (global, indépendant de l'organisation).
 *
 * Chaque phase est isolée : un bundle qui échoue est marqué (Etat), un avertissement est journalisé, et
 * l'application démarre quand même. Le code d'un bundle n'est jamais chargé avant que son manifeste, sa
 * compatibilité et sa confiance aient été validés.
 */
final class BundleLoader
{
    /** Forme d'une clé locale (tâche, section, fonction) : minuscules, chiffres, `_` et `-`. */
    private const CLE = '/^[a-z0-9][a-z0-9_-]*$/';

    /** @var list<LoadedBundle> */
    private array $liste = [];

    /** @var array<string, LoadedBundle> bundles chargés, par slug */
    private array $parSlug = [];

    /** @var array<string, true> préfixes d'autoload déjà enregistrés (préfixe + dossier) */
    private static array $autoloads = [];

    public function __construct(private readonly TrustPolicy $confiance) {}

    /**
     * Charge tous les bundles des dossiers donnés (un sous-dossier = un bundle).
     *
     * @param  list<string>  $dossiers
     */
    public function charger(array $dossiers): void
    {
        foreach ($dossiers as $dossier) {
            if (! is_dir($dossier)) {
                continue;
            }

            $sousDossiers = glob(rtrim($dossier, '/\\').DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [];
            sort($sousDossiers);

            foreach ($sousDossiers as $sousDossier) {
                if (is_file($sousDossier.DIRECTORY_SEPARATOR.'bundle.json')) {
                    $this->chargerUn($sousDossier);
                }
            }
        }
    }

    /** Charge un bundle depuis son dossier ; ne lève jamais d'exception. */
    public function chargerUn(string $dossier): LoadedBundle
    {
        $chemin = realpath($dossier) ?: $dossier;

        foreach ($this->liste as $deja) {
            if ($deja->chemin === $chemin) {
                return $deja;
            }
        }

        $resultat = $this->examiner($chemin);
        $this->liste[] = $resultat;

        if ($resultat->estCharge()) {
            $this->parSlug[$resultat->slug()] = $resultat;
        } else {
            Log::warning("Bundle désactivé ({$resultat->etat->value}) : {$resultat->raison}", [
                'bundle' => $resultat->slug(),
                'dossier' => $chemin,
            ]);
        }

        return $resultat;
    }

    /** @return list<LoadedBundle> */
    public function tous(): array
    {
        return $this->liste;
    }

    public function charge(string $slug): ?LoadedBundle
    {
        return $this->parSlug[$slug] ?? null;
    }

    private function examiner(string $chemin): LoadedBundle
    {
        try {
            $manifest = Manifest::fromFile($chemin.DIRECTORY_SEPARATOR.'bundle.json');
        } catch (ManifestInvalide $e) {
            return new LoadedBundle($chemin, Etat::Invalide, $e->getMessage());
        }

        $niveau = $this->confiance->niveau($manifest);

        if (($raison = $manifest->compatibleAvec((string) config('kintai.version'))) !== null) {
            return new LoadedBundle($chemin, Etat::Incompatible, $raison, $manifest, niveau: $niveau);
        }

        // Avant tout chargement du code du bundle : la confiance est une décision du serveur.
        if (($raison = $this->confiance->refus($manifest)) !== null) {
            return new LoadedBundle($chemin, Etat::Refuse, $raison, $manifest, niveau: $niveau);
        }

        if (isset($this->parSlug[$manifest->slug])) {
            return new LoadedBundle($chemin, Etat::Invalide, "Slug « {$manifest->slug} » déjà utilisé par {$this->parSlug[$manifest->slug]->chemin}.", $manifest, niveau: $niveau);
        }

        $resultat = new LoadedBundle($chemin, Etat::Charge, null, $manifest, niveau: $niveau);

        try {
            $resultat->bundle = $this->instancier($manifest, $chemin);
            $resultat->declarations = $this->collecter($manifest, $resultat->bundle, $chemin);
            $this->enregistrer($manifest, $resultat->declarations);
        } catch (Throwable $e) {
            $resultat->etat = Etat::EnErreur;
            $resultat->raison = $e::class.' : '.$e->getMessage();
        }

        return $resultat;
    }

    /**
     * Lit et valide toutes les déclarations du bundle AVANT d'en enregistrer une : pas de demi-bundle.
     *
     * @return array{routes: ?string, vues: ?string, langues: ?string, permissions: array<string, list<string>>, navigation: list<Navigation>, widgets: list<Widget>, ecouteurs: array<string, list<string>>, migrations: ?string, routesApi: ?string, webhooks: list<string>, demandes: list<TypeDeDemande>, absences: list<FournisseurAbsences>, pointages: list<FournisseurPointages>, ventes: list<FournisseurVentes>, taches: list<TacheCron>, profil: list<SectionProfil>, magasin: list<FonctionMagasin>, notifications: list<TypeDeNotification>}
     */
    private function collecter(Manifest $manifest, Bundle $bundle, string $racine): array
    {
        $permissions = $bundle->permissions();
        PermissionCatalog::valider($manifest->slug, $permissions);

        $connues = [...PermissionCatalog::clesDuNoyau(), ...PermissionCatalog::cles($permissions)];
        $navigation = [];
        $widgets = [];
        $ids = [];

        foreach ($this->elements($bundle->navigation()) as $entree) {
            if (! $entree instanceof Navigation || trim($entree->libelle) === '' || preg_match('/^[a-z0-9_.-]+$/', $entree->route) !== 1) {
                throw new RuntimeException('Entrée de navigation invalide.');
            }

            $this->verifierPermission($entree->permission, $connues, 'navigation');
            $navigation[] = $entree;
        }

        foreach ($this->elements($bundle->widgets()) as $widget) {
            if (! $widget instanceof Widget || preg_match('/^[a-z0-9_-]+$/', $widget->id) !== 1 || isset($ids[$widget->id]) || preg_match('/^[A-Za-z0-9_.-]+$/', $widget->vue) !== 1) {
                throw new RuntimeException('Widget invalide ou en double.');
            }

            $this->verifierPermission($widget->permission, $connues, 'widget');
            $ids[$widget->id] = true;
            $widgets[] = $widget;
        }

        $ecouteurs = [];

        foreach ($this->elements($bundle->ecouteurs()) as $evenement => $classes) {
            foreach ($this->elements($classes) as $classe) {
                if (! is_string($evenement) || ! is_string($classe) || ! class_exists($classe) || ! method_exists($classe, 'handle')) {
                    throw new RuntimeException('Écouteur invalide : une classe avec une méthode handle() est attendue.');
                }

                $ecouteurs[$evenement][] = $classe;
            }
        }

        $demandes = $this->collecterDemandes($bundle, $connues);
        $absences = [];

        foreach ($this->elements($bundle->fournisseursAbsences()) as $fournisseur) {
            if (! $fournisseur instanceof FournisseurAbsences) {
                throw new RuntimeException("Fournisseur d'absences invalide.");
            }

            $absences[] = $fournisseur;
        }

        // Un bundle qui s'appuie sur la révision 1 du contrat le dit dans son manifeste (jamais de dépendance implicite).
        if (($demandes !== [] || $absences !== []) && $manifest->contratRevision < 1) {
            throw new RuntimeException('Types de demande et absences exigent « contrat_revision »: 1 dans bundle.json.');
        }

        $routesApi = $this->resoudre($racine, $bundle->routesApi(), true, 'routesApi');
        $webhooks = [];

        foreach ($this->elements($bundle->evenementsWebhook()) as $nom) {
            if (! is_string($nom) || preg_match(Evenements::FORME, $nom) !== 1 || ! str_starts_with($nom, $manifest->slug.'.') || in_array($nom, $webhooks, true)) {
                throw new RuntimeException("Événement de webhook invalide ou en double (« {$manifest->slug}.<nom> » attendu).");
            }

            $webhooks[] = $nom;
        }

        // Révision 2 du contrat : API et webhooks des bundles.
        if (($routesApi !== null || $webhooks !== []) && $manifest->contratRevision < 2) {
            throw new RuntimeException('Routes API et webhooks exigent « contrat_revision »: 2 dans bundle.json.');
        }

        $migrations = $this->resoudre($racine, $bundle->migrations(), false, 'migrations');

        if ($migrations !== null) {
            BundleMigrator::verifierNoms($manifest->slug, $migrations);
        }

        $revision3 = $this->collecterRevision3($bundle, $connues);

        if (in_array(true, array_map(fn (array $liste): bool => $liste !== [], $revision3), true) && $manifest->contratRevision < 3) {
            throw new RuntimeException('Pointages, ventes, tâches cron, sections de profil et fonctions de magasin exigent « contrat_revision »: 3 dans bundle.json.');
        }

        $notifications = $this->collecterNotifications($bundle, $manifest->slug);
        $usageRevision4 = $notifications !== [] || array_filter($demandes, fn (TypeDeDemande $type): bool => $type instanceof DestinatairesSupplementaires || $type instanceof RefusDelegue) !== [];

        if ($usageRevision4 && $manifest->contratRevision < 4) {
            throw new RuntimeException('Types de notification, destinataires supplémentaires et refus délégué exigent « contrat_revision »: 4 dans bundle.json.');
        }

        return [
            ...$revision3,
            'notifications' => $notifications,
            'migrations' => $migrations,
            'routesApi' => $routesApi,
            'webhooks' => $webhooks,
            'demandes' => $demandes,
            'absences' => $absences,
            'ecouteurs' => $ecouteurs,
            'navigation' => $navigation,
            'widgets' => $widgets,
            'permissions' => $permissions,
            'routes' => $this->resoudre($racine, $bundle->routes(), true, 'routes'),
            'vues' => $this->resoudre($racine, $bundle->vues(), false, 'vues'),
            'langues' => $this->resoudre($racine, $bundle->langues(), false, 'langues'),
        ];
    }

    /**
     * Déclarations de la révision 3 : fournisseurs de pointages et de ventes, tâches cron, sections de profil et
     * fonctions de magasin. Mêmes règles que le reste : types vérifiés, clés valides et uniques, permissions connues.
     *
     * @param  list<string>  $connues
     * @return array{pointages: list<FournisseurPointages>, ventes: list<FournisseurVentes>, taches: list<TacheCron>, profil: list<SectionProfil>, magasin: list<FonctionMagasin>}
     */
    private function collecterRevision3(Bundle $bundle, array $connues): array
    {
        $pointages = [];
        $ventes = [];
        $taches = [];
        $profil = [];
        $magasin = [];

        foreach ($this->elements($bundle->fournisseursPointages()) as $fournisseur) {
            $pointages[] = $fournisseur instanceof FournisseurPointages ? $fournisseur : throw new RuntimeException('Fournisseur de pointages invalide.');
        }

        foreach ($this->elements($bundle->fournisseursVentes()) as $fournisseur) {
            $ventes[] = $fournisseur instanceof FournisseurVentes ? $fournisseur : throw new RuntimeException('Fournisseur de ventes invalide.');
        }

        $cles = [];

        foreach ($this->elements($bundle->tachesCron()) as $tache) {
            if (! $tache instanceof TacheCron || preg_match(self::CLE, $tache->cle()) !== 1 || isset($cles[$tache->cle()]) || ! CronExpression::isValidExpression($tache->frequence())) {
                throw new RuntimeException('Tâche cron invalide, en double ou de fréquence invalide.');
            }

            $cles[$tache->cle()] = true;
            $taches[] = $tache;
        }

        $cles = [];

        foreach ($this->elements($bundle->sectionsProfil()) as $section) {
            if (! $section instanceof SectionProfil || preg_match(self::CLE, $section->cle()) !== 1 || isset($cles[$section->cle()]) || preg_match('/^[A-Za-z0-9_.-]+$/', $section->vue()) !== 1) {
                throw new RuntimeException('Section de profil invalide ou en double.');
            }

            $this->verifierPermission($section->permission(), $connues, 'section de profil');
            $cles[$section->cle()] = true;
            $profil[] = $section;
        }

        $cles = [];

        foreach ($this->elements($bundle->fonctionsMagasin()) as $fonction) {
            if (! $fonction instanceof FonctionMagasin || preg_match(self::CLE, $fonction->cle()) !== 1 || isset($cles[$fonction->cle()]) || trim($fonction->libelle()) === '') {
                throw new RuntimeException('Fonction de magasin invalide ou en double.');
            }

            $this->verifierPermission($fonction->permission(), $connues, 'fonction de magasin');
            $cles[$fonction->cle()] = true;
            $magasin[] = $fonction;
        }

        return ['pointages' => $pointages, 'ventes' => $ventes, 'taches' => $taches, 'profil' => $profil, 'magasin' => $magasin];
    }

    /**
     * Types de notification (révision 4) : clé locale valide et unique, libellé non vide ; l'identifiant global
     * `<slug>:<cle>` tient dans la colonne des préférences (60 caractères).
     *
     * @return list<TypeDeNotification>
     */
    private function collecterNotifications(Bundle $bundle, string $slug): array
    {
        $types = [];
        $cles = [];

        foreach ($this->elements($bundle->typesNotification()) as $type) {
            if (! $type instanceof TypeDeNotification || preg_match('/^[a-z][a-z0-9_]*$/', $type->cle()) !== 1 || isset($cles[$type->cle()]) || trim($type->libelle()) === '' || strlen($slug.':'.$type->cle()) > 60) {
                throw new RuntimeException('Type de notification invalide, en double ou trop long.');
            }

            $cles[$type->cle()] = true;
            $types[] = $type;
        }

        return $types;
    }

    /**
     * Types de demande : clé locale unique, champs uniques et valides, permissions du noyau ou du bundle.
     *
     * @param  list<string>  $connues
     * @return list<TypeDeDemande>
     */
    private function collecterDemandes(Bundle $bundle, array $connues): array
    {
        $types = [];
        $cles = [];

        foreach ($this->elements($bundle->typesDeDemande()) as $type) {
            if (! $type instanceof TypeDeDemande || preg_match('/^[a-z][a-z0-9_]*$/', $type->cle()) !== 1 || isset($cles[$type->cle()]) || trim($type->libelle()) === '') {
                throw new RuntimeException('Type de demande invalide ou en double.');
            }

            foreach ([$type->permissionDemander(), $type->permissionApprouver()] as $permission) {
                if (! in_array($permission, $connues, true)) {
                    throw new RuntimeException("Permission inconnue pour le type de demande {$type->cle()} : {$permission} (noyau ou propre au bundle seulement).");
                }
            }

            $noms = [];

            foreach ($this->elements($type->champs()) as $champ) {
                if (! $champ instanceof Champ || isset($noms[$champ->nom])) {
                    throw new RuntimeException("Champ invalide ou en double pour le type de demande {$type->cle()}.");
                }

                $noms[$champ->nom] = true;
            }

            $cles[$type->cle()] = true;
            $types[] = $type;
        }

        return $types;
    }

    /**
     * Le code d'un bundle n'est pas de confiance : le type déclaré d'une liste ne garantit pas ses éléments.
     *
     * @return array<mixed>
     */
    private function elements(mixed $liste): array
    {
        return is_array($liste) ? $liste : throw new RuntimeException('Une liste était attendue.');
    }

    /** @param  list<string>  $connues */
    private function verifierPermission(?string $permission, array $connues, string $contexte): void
    {
        if ($permission !== null && ! in_array($permission, $connues, true)) {
            throw new RuntimeException("Permission inconnue dans « {$contexte} » : {$permission} (noyau ou propre au bundle seulement).");
        }
    }

    /** Chemin déclaré par le bundle : relatif, existant, et réellement à l'intérieur du dossier du bundle. */
    private function resoudre(string $racine, ?string $relatif, bool $fichier, string $nom): ?string
    {
        if ($relatif === null) {
            return null;
        }

        if (! Manifest::cheminRelatifSur($relatif)) {
            throw new RuntimeException("Chemin « {$nom} » invalide : {$relatif}");
        }

        $reel = realpath($racine.DIRECTORY_SEPARATOR.$relatif);

        if ($reel === false || ! ($fichier ? is_file($reel) : is_dir($reel))) {
            throw new RuntimeException("Chemin « {$nom} » introuvable : {$relatif}");
        }

        if (! str_starts_with($reel, rtrim($racine, '/\\').DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("Chemin « {$nom} » hors du bundle : {$relatif}");
        }

        return $reel;
    }

    /**
     * Enregistre ce que le bundle déclare. Global : l'état par organisation est vérifié à chaque usage
     * (middleware `bundle:`, BundleActivations), pas ici.
     *
     * @param  array{routes: ?string, vues: ?string, langues: ?string, permissions: array<string, list<string>>, navigation: list<Navigation>, widgets: list<Widget>, ecouteurs: array<string, list<string>>, migrations: ?string, routesApi: ?string, webhooks: list<string>, demandes: list<TypeDeDemande>, absences: list<FournisseurAbsences>, pointages: list<FournisseurPointages>, ventes: list<FournisseurVentes>, taches: list<TacheCron>, profil: list<SectionProfil>, magasin: list<FonctionMagasin>, notifications: list<TypeDeNotification>}  $declarations
     */
    private function enregistrer(Manifest $manifest, array $declarations): void
    {
        $slug = $manifest->slug;

        if ($declarations['permissions'] !== []) {
            PermissionCatalog::etendre($slug, $declarations['permissions']);

            // Une capacité Gate par clé, comme pour le noyau (indépendant de l'ordre des fournisseurs de services).
            foreach (PermissionCatalog::clesDuBundle($slug) as $cle) {
                Permissions::definirGate($cle);
            }
        }

        // Écouteurs globaux, mais n'agissent que pour une organisation où le bundle est actif (jamais hors organisation).
        foreach ($declarations['ecouteurs'] as $evenement => $classes) {
            foreach ($classes as $classe) {
                Event::listen($evenement, function (mixed ...$arguments) use ($slug, $classe): void {
                    if (app(BundleActivations::class)->estActif($slug)) {
                        app($classe)->handle(...$arguments);
                    }
                });
            }
        }

        if ($declarations['vues'] !== null) {
            View::addNamespace($slug, $declarations['vues']);
        }

        if ($declarations['langues'] !== null) {
            Lang::addJsonPath($declarations['langues']);
            // Les traductions déjà lues pour une langue ne verraient pas le nouveau dossier.
            Lang::setLoaded([]);
        }

        if ($declarations['routes'] !== null) {
            Route::middleware(['web', 'auth', 'bundle:'.$slug])
                ->prefix('extensions/'.$slug)
                ->name('bundle.'.$slug.'.')
                ->group($declarations['routes']);

            // Chargé après le démarrage (tests, installation à chaud) : les index de noms doivent suivre.
            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->refreshActionLookups();
        }

        if ($declarations['routesApi'] !== null) {
            // Sans session : résolution de l'organisation d'abord (le jeton vit dans sa base), puis jeton, plafond,
            // refus d'écriture d'un jeton en lecture seule et enfin l'activation du bundle (404 sinon).
            Route::middleware(['api', ResolveOrganization::class, 'auth:api', 'throttle:api', 'jeton.ecriture', 'bundle:'.$slug])
                ->prefix('api/v1/extensions/'.$slug)
                ->name('api.v1.bundle.'.$slug.'.')
                ->group($declarations['routesApi']);

            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->refreshActionLookups();
        }

        // Ce que le menu et le tableau de bord référencent doit exister (sinon page cassée pour toute l'organisation).
        foreach ($declarations['navigation'] as $entree) {
            if (! Route::has('bundle.'.$slug.'.'.$entree->route)) {
                throw new RuntimeException("Navigation : route introuvable bundle.{$slug}.{$entree->route}");
            }
        }

        foreach ($declarations['widgets'] as $widget) {
            if (! View::exists($slug.'::'.$widget->vue)) {
                throw new RuntimeException("Widget « {$widget->id} » : vue introuvable {$widget->vue}");
            }
        }
    }

    private function instancier(Manifest $manifest, string $chemin): Bundle
    {
        foreach ($manifest->autoload as $espace => $dossier) {
            $this->enregistrerAutoload($espace, $chemin.DIRECTORY_SEPARATOR.$dossier);
        }

        $classe = $manifest->classe;

        if (! class_exists($classe)) {
            throw new RuntimeException("Classe {$classe} introuvable.");
        }

        if (! is_subclass_of($classe, Bundle::class)) {
            throw new RuntimeException("La classe {$classe} doit étendre ".Bundle::class.'.');
        }

        $bundle = new $classe;
        $bundle->installerDans($chemin);

        return $bundle;
    }

    /** Autoload PSR-4 limité au dossier déclaré : le nom de classe ne peut pas en sortir. */
    private function enregistrerAutoload(string $espace, string $dossier): void
    {
        $cle = $espace."\0".$dossier;

        if (isset(self::$autoloads[$cle])) {
            return;
        }

        self::$autoloads[$cle] = true;

        spl_autoload_register(static function (string $classe) use ($espace, $dossier): void {
            if (! str_starts_with($classe, $espace)) {
                return;
            }

            $relatif = substr($classe, strlen($espace));

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relatif) !== 1) {
                return;
            }

            $fichier = $dossier.DIRECTORY_SEPARATOR.str_replace('\\', DIRECTORY_SEPARATOR, $relatif).'.php';

            if (is_file($fichier)) {
                require $fichier;
            }
        });
    }
}
