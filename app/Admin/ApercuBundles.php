<?php

declare(strict_types=1);

namespace App\Admin;

use App\Licence\Licence;
use App\Licence\Quotas;
use App\Plugins\BundleActivations;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Illuminate\Support\Facades\DB;

/**
 * Ce que l'écran d'administration montre des bundles pour l'organisation courante : ceux chargés sur ce serveur
 * (avec leur état et leurs avertissements) et les activations « orphelines » (actives en base, bundle absent).
 * Lecture seule ; les avertissements sont déjà traduits.
 */
final class ApercuBundles
{
    public function __construct(
        private readonly BundleLoader $chargeur,
        private readonly BundleActivations $activations,
        private readonly Licence $licence,
        private readonly Quotas $quotas,
    ) {}

    /**
     * @return list<array{slug: string, nom: string, version: string, auteur: string, niveau: string, etat: string, actif: bool, orphelin: bool, activable: bool, avertissements: list<string>}>
     */
    public function lignes(): array
    {
        $actifs = $this->activations->actifs();
        $limite = $this->quotas->limiteBundles();
        $plafondAtteint = $limite !== null && count($actifs) >= $limite;
        $lignes = [];
        $connus = [];

        foreach ($this->chargeur->tous() as $bundle) {
            $slug = $bundle->slug();
            $connus[] = $slug;
            $actif = in_array($slug, $actifs, true);
            $avertissements = [];

            if (! $bundle->estCharge()) {
                $avertissements[] = __('bundles.warning_state', ['etat' => __('bundles.state.'.$bundle->etat->value), 'raison' => (string) $bundle->raison]);
            }

            if ($bundle->niveau === 'tiers' && $bundle->estCharge()) {
                $avertissements[] = __('bundles.warning_third_party');
            }

            $accorde = $this->licence->accordeLeBundle($slug);

            if (! $accorde) {
                $avertissements[] = $actif ? __('bundles.warning_license_active') : __('bundles.warning_license');
            } elseif (! $actif && $plafondAtteint) {
                $avertissements[] = __('bundles.warning_quota', ['max' => $limite]);
            }

            $lignes[] = [
                'slug' => $slug,
                'nom' => $bundle->manifest->nom ?? $slug,
                'version' => $bundle->manifest->version ?? '',
                'auteur' => $bundle->manifest->auteur ?? '',
                'niveau' => $bundle->niveau,
                'etat' => $bundle->etat->value,
                'actif' => $actif,
                'orphelin' => false,
                'activable' => $bundle->etat === Etat::Charge && ! $actif && $accorde && ! $plafondAtteint,
                'avertissements' => $avertissements,
            ];
        }

        foreach ($this->activationsOrphelines($connus) as $slug) {
            $lignes[] = [
                'slug' => $slug,
                'nom' => $slug,
                'version' => '',
                'auteur' => '',
                'niveau' => 'tiers',
                'etat' => 'absent',
                'actif' => true,
                'orphelin' => true,
                'activable' => false,
                'avertissements' => [__('bundles.warning_orphan')],
            ];
        }

        usort($lignes, fn (array $a, array $b): int => strcmp($a['nom'], $b['nom']));

        return $lignes;
    }

    /** Un slug peut-il être désactivé ici ? (actif sur l'organisation courante, chargé ou non). */
    public function peutDesactiver(string $slug): bool
    {
        return DB::table('bundle_activations')->where('slug', $slug)->where('actif', true)->exists();
    }

    /**
     * @param  list<string>  $connus
     * @return list<string>
     */
    private function activationsOrphelines(array $connus): array
    {
        /** @var list<string> $slugs */
        $slugs = DB::table('bundle_activations')->where('actif', true)->orderBy('slug')->pluck('slug')->all();

        return array_values(array_diff($slugs, $connus));
    }
}
