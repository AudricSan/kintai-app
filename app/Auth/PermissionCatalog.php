<?php

declare(strict_types=1);

namespace App\Auth;

use App\Plugins\BundleActivations;
use Illuminate\Container\Container;
use InvalidArgumentException;

/**
 * Catalogue des permissions : seule source des clés (categorie.action).
 *
 * Le noyau a ses catégories en code ({@see self::CATEGORIES}). Un bundle ajoute les siennes par
 * {@see self::etendre()} (point d'extension appelé par le chargeur de bundles au démarrage) ; elles ne
 * comptent que pour les organisations où le bundle est actif : `all()`, `categories()` et `exists()`
 * ne renvoient que le noyau et les bundles actifs de l'organisation courante.
 */
final class PermissionCatalog
{
    /** @var array<string, list<string>> */
    public const CATEGORIES = [
        'stores' => ['view', 'create', 'update', 'delete'],
        'users' => ['view', 'create', 'update', 'delete'],
        'shifts' => ['view', 'create', 'update', 'delete', 'import'],
        'shift_types' => ['view', 'manage'],
        'roles' => ['manage'],
        // Taux horaires et coût des shifts : voir les coûts, fixer les taux (par magasin, jamais aux employés par défaut).
        'salaries' => ['view', 'manage'],
        // Administration de l'installation : écran des bundles, licence, mises à jour et jetons d'API, réglages (rôle global).
        'admin' => ['bundles', 'license', 'updates', 'api', 'webhooks', 'backups', 'appearance', 'activity', 'settings'],
    ];

    /** @var array<string, array<string, list<string>>> catégories par slug de bundle */
    private static array $extensions = [];

    /** @var array<string, string> slug du bundle propriétaire, par clé de permission */
    private static array $proprietaires = [];

    /**
     * Vérifie les catégories d'un bundle sans rien enregistrer.
     *
     * @param  array<string, list<string>>  $categories
     *
     * @throws InvalidArgumentException
     */
    public static function valider(string $slug, array $categories): void
    {
        $prefixe = str_replace('-', '_', $slug);

        foreach ($categories as $categorie => $actions) {
            if (preg_match('/^[a-z][a-z0-9_]*$/', (string) $categorie) !== 1) {
                throw new InvalidArgumentException("Catégorie de permission invalide : {$categorie}");
            }

            if ($categorie !== $prefixe && ! str_starts_with($categorie, $prefixe.'_')) {
                throw new InvalidArgumentException("La catégorie « {$categorie} » doit être « {$prefixe} » ou commencer par « {$prefixe}_ ».");
            }

            if (isset(self::CATEGORIES[$categorie])) {
                throw new InvalidArgumentException("La catégorie « {$categorie} » appartient au noyau.");
            }

            foreach (self::$extensions as $autreSlug => $autres) {
                if ($autreSlug !== $slug && isset($autres[$categorie])) {
                    throw new InvalidArgumentException("La catégorie « {$categorie} » appartient déjà au bundle {$autreSlug}.");
                }
            }

            if ($actions === [] || array_unique($actions) !== $actions) {
                throw new InvalidArgumentException("Actions invalides pour la catégorie {$categorie}.");
            }

            foreach ($actions as $action) {
                if (preg_match('/^[a-z][a-z_]*$/', $action) !== 1) {
                    throw new InvalidArgumentException("Action invalide : {$categorie}.{$action}");
                }
            }
        }
    }

    /**
     * Point d'extension : ajoute les catégories d'un bundle (remplace celles déjà déclarées par ce slug).
     *
     * @param  array<string, list<string>>  $categories
     *
     * @throws InvalidArgumentException
     */
    public static function etendre(string $slug, array $categories): void
    {
        self::valider($slug, $categories);

        self::$extensions[$slug] = $categories;
        self::$proprietaires = array_filter(self::$proprietaires, fn (string $proprietaire): bool => $proprietaire !== $slug);

        foreach ($categories as $categorie => $actions) {
            foreach ($actions as $action) {
                self::$proprietaires[$categorie.'.'.$action] = $slug;
            }
        }
    }

    /** Oublie toutes les extensions (démarrage d'une nouvelle application, tests). */
    public static function reinitialiser(): void
    {
        self::$extensions = [];
        self::$proprietaires = [];
    }

    /**
     * Catégories du noyau et des bundles actifs sur l'organisation courante.
     *
     * @return array<string, list<string>>
     */
    public static function categories(): array
    {
        $categories = self::CATEGORIES;

        foreach (self::$extensions as $slug => $extension) {
            if (self::bundleActif($slug)) {
                $categories += $extension;
            }
        }

        return $categories;
    }

    /** @return list<string> clés disponibles (noyau et bundles actifs de l'organisation courante) */
    public static function all(): array
    {
        return self::cles(self::categories());
    }

    /** @return list<string> toutes les clés connues du serveur, actives ou non (pour définir les Gates) */
    public static function toutesConnues(): array
    {
        $categories = self::CATEGORIES;

        foreach (self::$extensions as $extension) {
            $categories += $extension;
        }

        return self::cles($categories);
    }

    public static function exists(string $cle): bool
    {
        return in_array($cle, self::all(), true);
    }

    /** Une clé du noyau est toujours disponible ; celle d'un bundle seulement s'il est actif sur l'organisation courante. */
    public static function disponible(string $cle): bool
    {
        $proprietaire = self::$proprietaires[$cle] ?? null;

        if ($proprietaire === null) {
            return self::estDuNoyau($cle);
        }

        return self::bundleActif($proprietaire);
    }

    /** Slug du bundle qui déclare cette clé, ou null pour une clé du noyau (ou inconnue). */
    public static function proprietaire(string $cle): ?string
    {
        return self::$proprietaires[$cle] ?? null;
    }

    /**
     * Clés déclarées par un bundle.
     *
     * @return list<string>
     */
    public static function clesDuBundle(string $slug): array
    {
        return self::cles(self::$extensions[$slug] ?? []);
    }

    private static function estDuNoyau(string $cle): bool
    {
        [$categorie, $action] = array_pad(explode('.', $cle, 2), 2, '');

        return in_array($action, self::CATEGORIES[$categorie] ?? [], true);
    }

    private static function bundleActif(string $slug): bool
    {
        $conteneur = Container::getInstance();

        return $conteneur->bound(BundleActivations::class) && $conteneur->make(BundleActivations::class)->estActif($slug);
    }

    /** @return list<string> */
    public static function clesDuNoyau(): array
    {
        return self::cles(self::CATEGORIES);
    }

    /**
     * @param  array<string, list<string>>  $categories
     * @return list<string>
     */
    public static function cles(array $categories): array
    {
        $cles = [];

        foreach ($categories as $categorie => $actions) {
            foreach ($actions as $action) {
                $cles[] = $categorie.'.'.$action;
            }
        }

        return $cles;
    }
}
