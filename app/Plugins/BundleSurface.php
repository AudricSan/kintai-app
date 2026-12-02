<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Kintai\Contract\Navigation;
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

    /** @return list<array{libelle: string, url: string}> */
    public function navigationPour(User $user): array
    {
        $entrees = [];

        foreach ($this->actifs() as $bundle) {
            /** @var list<Navigation> $declarees */
            $declarees = $bundle->declarations['navigation'] ?? [];

            foreach ($declarees as $entree) {
                if ($entree->permission !== null && ! Permissions::allowsAnywhere($user, $entree->permission)) {
                    continue;
                }

                try {
                    $url = route('bundle.'.$bundle->slug().'.'.$entree->route);
                } catch (Throwable $e) {
                    Log::warning("Entrée de menu du bundle {$bundle->slug()} ignorée : {$e->getMessage()}");

                    continue;
                }

                $entrees[] = ['ordre' => $entree->ordre, 'libelle' => __($entree->libelle), 'url' => $url];
            }
        }

        usort($entrees, fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        return array_map(fn (array $e): array => ['libelle' => $e['libelle'], 'url' => $e['url']], $entrees);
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
