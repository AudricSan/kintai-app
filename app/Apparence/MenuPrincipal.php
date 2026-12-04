<?php

declare(strict_types=1);

namespace App\Apparence;

use App\Admin\MenuAdministration;
use App\Auth\Permissions;
use App\Demandes\MoteurDemandes;
use App\Models\User;
use App\Plugins\BundleSurface;
use Throwable;

/**
 * Menu principal : entrées permises à l'utilisateur, puis ordre et visibilité choisis par l'organisation.
 *
 * Masquer une entrée ne retire aucun droit : seule l'affichage du lien change, la route garde son middleware de
 * permission. Les entrées **obligatoires** (aujourd'hui l'accès à l'administration, d'où l'on rouvre ce réglage)
 * ne peuvent jamais être masquées, pour que personne ne se verrouille hors de l'interface.
 */
final class MenuPrincipal
{
    public const CLE_ORDRE = 'appearance.nav_order';

    public const CLE_MASQUEES = 'appearance.nav_hidden';

    /** @var list<string> */
    public const OBLIGATOIRES = ['admin'];

    public function __construct(
        private readonly ReglagesApparence $reglages,
        private readonly BundleSurface $bundles,
        private readonly MoteurDemandes $demandes,
        private readonly MenuAdministration $administration,
    ) {}

    /**
     * Entrées affichées à cet utilisateur, dans l'ordre configuré.
     *
     * @return list<array{cle: string, url: string, libelle: string}>
     */
    public function pour(User $utilisateur): array
    {
        $entrees = $this->permises($utilisateur);
        [$ordre, $masquees] = [$this->ordre(), $this->masquees()];

        $entrees = array_values(array_filter(
            $entrees,
            fn (array $e): bool => in_array($e['cle'], self::OBLIGATOIRES, true) || ! in_array($e['cle'], $masquees, true),
        ));

        return $this->trier($entrees, $ordre);
    }

    /**
     * Toutes les entrées possibles de l'organisation (sans filtre de permission), pour l'écran de réglage.
     *
     * @return list<array{cle: string, libelle: string, obligatoire: bool}>
     */
    public function catalogue(): array
    {
        $entrees = [];

        foreach ([
            'planning' => 'planning.title',
            'shifts' => 'shifts.title',
            'availabilities' => 'availabilities.title',
            'requests' => 'requests.my_title',
            'pending' => 'requests.pending_title',
            'notifications' => 'notifications.title',
        ] as $cle => $libelle) {
            $entrees[] = ['cle' => $cle, 'libelle' => __($libelle)];
        }

        foreach ($this->bundles->entreesDeNavigation() as $entree) {
            $entrees[] = ['cle' => $entree['cle'], 'libelle' => $entree['libelle']];
        }

        $entrees[] = ['cle' => 'admin', 'libelle' => __('admin.title')];

        return array_map(fn (array $e): array => $e + ['obligatoire' => in_array($e['cle'], self::OBLIGATOIRES, true)], $entrees);
    }

    /** @return list<string> clés dans l'ordre configuré (vide : ordre par défaut) */
    public function ordre(): array
    {
        return $this->liste(self::CLE_ORDRE);
    }

    /** @return list<string> */
    public function masquees(): array
    {
        return $this->liste(self::CLE_MASQUEES);
    }

    /**
     * Enregistre ordre et visibilité. Les clés inconnues sont ignorées et une entrée obligatoire reste visible.
     *
     * @param  list<string>  $ordre
     * @param  list<string>  $masquees
     */
    public function definir(array $ordre, array $masquees): void
    {
        $connues = array_column($this->catalogue(), 'cle');
        $ordre = array_values(array_unique(array_filter($ordre, fn (string $cle): bool => in_array($cle, $connues, true))));
        $masquees = array_values(array_unique(array_filter(
            $masquees,
            fn (string $cle): bool => in_array($cle, $connues, true) && ! in_array($cle, self::OBLIGATOIRES, true),
        )));

        $this->reglages->definir(self::CLE_ORDRE, json_encode($ordre, JSON_THROW_ON_ERROR));
        $this->reglages->definir(self::CLE_MASQUEES, json_encode($masquees, JSON_THROW_ON_ERROR));
    }

    public function reinitialiser(): void
    {
        $this->reglages->oublier(self::CLE_ORDRE, self::CLE_MASQUEES);
    }

    /** @return list<array{cle: string, url: string, libelle: string}> */
    private function permises(User $utilisateur): array
    {
        $entrees = [];
        $voir = Permissions::allowsAnywhere($utilisateur, 'shifts.view');

        if ($voir) {
            $entrees[] = ['cle' => 'planning', 'url' => route('planning.index'), 'libelle' => __('planning.title')];
            $entrees[] = ['cle' => 'shifts', 'url' => route('shifts.index'), 'libelle' => __('shifts.title')];
        }

        $entrees[] = ['cle' => 'availabilities', 'url' => route('availabilities.edit'), 'libelle' => __('availabilities.title')];

        // Demandes : seulement si l'utilisateur peut en déposer ou en traiter (types des bundles actifs).
        if ($this->demandes->typesDepotables($utilisateur) !== []) {
            $entrees[] = ['cle' => 'requests', 'url' => route('demandes.index'), 'libelle' => __('requests.my_title')];
        }

        if ($this->demandes->peutTraiterQuelqueChose($utilisateur)) {
            $entrees[] = ['cle' => 'pending', 'url' => route('demandes.pending'), 'libelle' => __('requests.pending_title').' ('.$this->demandes->aTraiter($utilisateur)->count().')'];
        }

        $nonLues = $utilisateur->unreadNotifications()->count();
        $entrees[] = ['cle' => 'notifications', 'url' => route('notifications.index'), 'libelle' => __('notifications.title').($nonLues > 0 ? " ({$nonLues})" : '')];

        // Entrées déclarées par les bundles actifs sur l'organisation, filtrées par permission.
        foreach ($this->bundles->navigationPour($utilisateur) as $entree) {
            $entrees[] = $entree;
        }

        if ($this->administration->aDesEntrees($utilisateur)) {
            $entrees[] = ['cle' => 'admin', 'url' => route('admin.home'), 'libelle' => __('admin.title')];
        }

        return $entrees;
    }

    /**
     * @param  list<array{cle: string, url: string, libelle: string}>  $entrees
     * @param  list<string>  $ordre
     * @return list<array{cle: string, url: string, libelle: string}>
     */
    private function trier(array $entrees, array $ordre): array
    {
        if ($ordre === []) {
            return $entrees;
        }

        // Tri stable : une entrée absente de l'ordre enregistré (nouvelle) passe après les autres, dans l'ordre par défaut.
        $rang = array_flip($ordre);
        $defaut = 0;
        $classees = array_map(function (array $e) use ($rang, &$defaut): array {
            return ['rang' => $rang[$e['cle']] ?? PHP_INT_MAX, 'pos' => $defaut++, 'entree' => $e];
        }, $entrees);

        usort($classees, fn (array $a, array $b): int => [$a['rang'], $a['pos']] <=> [$b['rang'], $b['pos']]);

        return array_map(fn (array $c): array => $c['entree'], $classees);
    }

    /** @return list<string> */
    private function liste(string $cle): array
    {
        try {
            $brut = $this->reglages->lire($cle);
        } catch (Throwable) {
            return [];
        }

        $donnees = $brut === null ? null : json_decode($brut, true);

        return is_array($donnees) ? array_values(array_filter($donnees, 'is_string')) : [];
    }
}
