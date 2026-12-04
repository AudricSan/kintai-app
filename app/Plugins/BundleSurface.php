<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Kintai\Contract\Magasins\FonctionMagasin;
use Kintai\Contract\Navigation;
use Kintai\Contract\Profil\SectionProfil;
use Kintai\Contract\Widget;
use Throwable;

/**
 * Ce que les bundles actifs de l'organisation courante ajoutent à l'interface : entrées de menu et
 * widgets de tableau de bord, filtrés par les permissions de l'utilisateur. Un bundle défaillant à
 * l'affichage est ignoré (avertissement) : il ne casse jamais la page qui l'héberge.
 */
final class BundleSurface
{
    public function __construct(
        private readonly BundleLoader $chargeur,
        private readonly BundleActivations $activations,
    ) {}

    /** @return list<array{cle: string, libelle: string, url: string}> */
    public function navigationPour(User $user): array
    {
        $entrees = [];

        foreach ($this->entreesDeNavigation() as $entree) {
            if ($entree['permission'] !== null && ! Permissions::allowsAnywhere($user, $entree['permission'])) {
                continue;
            }

            try {
                $url = route($entree['route']);
            } catch (Throwable $e) {
                Log::warning("Entrée de menu du bundle {$entree['bundle']} ignorée : {$e->getMessage()}");

                continue;
            }

            $entrees[] = ['cle' => $entree['cle'], 'libelle' => $entree['libelle'], 'url' => $url];
        }

        return $entrees;
    }

    /**
     * Entrées de menu déclarées par les bundles actifs (triées par `ordre`), sans filtre de permission : sert aussi à
     * l'écran de configuration du menu. La clé `bundle.{slug}.{route}` est stable.
     *
     * @return list<array{cle: string, libelle: string, bundle: string, route: string, permission: string|null}>
     */
    public function entreesDeNavigation(): array
    {
        $entrees = [];

        foreach ($this->actifs() as $bundle) {
            /** @var list<Navigation> $declarees */
            $declarees = $bundle->declarations['navigation'] ?? [];

            foreach ($declarees as $entree) {
                $route = 'bundle.'.$bundle->slug().'.'.$entree->route;
                $entrees[] = [
                    'ordre' => $entree->ordre,
                    'cle' => $route,
                    'libelle' => __($entree->libelle),
                    'bundle' => $bundle->slug(),
                    'route' => $route,
                    'permission' => $entree->permission,
                ];
            }
        }

        usort($entrees, fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        return array_map(fn (array $e): array => [
            'cle' => $e['cle'], 'libelle' => $e['libelle'], 'bundle' => $e['bundle'], 'route' => $e['route'], 'permission' => $e['permission'],
        ], $entrees);
    }

    /**
     * Widgets rendus (HTML) pour cet utilisateur.
     *
     * @return list<HtmlString>
     */
    public function widgetsPour(User $user): array
    {
        $widgets = [];

        foreach ($this->actifs() as $bundle) {
            /** @var list<Widget> $declares */
            $declares = $bundle->declarations['widgets'] ?? [];

            foreach ($declares as $widget) {
                if ($widget->permission !== null && ! Permissions::allowsAnywhere($user, $widget->permission)) {
                    continue;
                }

                try {
                    $donnees = $widget->donnees === null ? [] : ($widget->donnees)();
                    $html = View::make($bundle->slug().'::'.$widget->vue, $donnees)->render();
                } catch (Throwable $e) {
                    Log::warning("Widget {$widget->id} du bundle {$bundle->slug()} ignoré : {$e->getMessage()}");

                    continue;
                }

                $widgets[] = ['ordre' => $widget->ordre, 'html' => new HtmlString($html)];
            }
        }

        usort($widgets, fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        return array_map(fn (array $w): HtmlString => $w['html'], $widgets);
    }

    /**
     * Sections de profil des bundles actifs que cet utilisateur a le droit de voir (révision 3). `vue` est le nom
     * complet (`<slug>::<vue>`) à inclure dans la fiche d'un employé.
     *
     * @return list<array{cle: string, bundle: string, vue: string}>
     */
    public function sectionsProfilPour(User $user): array
    {
        $sections = [];

        foreach ($this->actifs() as $bundle) {
            /** @var list<SectionProfil> $declarees */
            $declarees = $bundle->declarations['profil'] ?? [];

            foreach ($declarees as $section) {
                if ($section->permission() !== null && ! Permissions::allowsAnywhere($user, $section->permission())) {
                    continue;
                }

                $sections[] = ['cle' => $section->cle(), 'bundle' => $bundle->slug(), 'vue' => $bundle->slug().'::'.$section->vue()];
            }
        }

        return $sections;
    }

    /**
     * Fonctions de magasin des bundles actifs que cet utilisateur a le droit de voir (révision 3), libellés traduits.
     *
     * @return list<array{cle: string, bundle: string, libelle: string}>
     */
    public function fonctionsMagasinPour(User $user): array
    {
        $fonctions = [];

        foreach ($this->actifs() as $bundle) {
            /** @var list<FonctionMagasin> $declarees */
            $declarees = $bundle->declarations['magasin'] ?? [];

            foreach ($declarees as $fonction) {
                if ($fonction->permission() !== null && ! Permissions::allowsAnywhere($user, $fonction->permission())) {
                    continue;
                }

                $fonctions[] = ['cle' => $fonction->cle(), 'bundle' => $bundle->slug(), 'libelle' => __($fonction->libelle())];
            }
        }

        return $fonctions;
    }

    /** @return list<LoadedBundle> bundles chargés ET actifs sur l'organisation courante */
    private function actifs(): array
    {
        $bundles = [];

        foreach ($this->activations->actifs() as $slug) {
            if (($charge = $this->chargeur->charge($slug)) !== null) {
                $bundles[] = $charge;
            }
        }

        return $bundles;
    }
}
