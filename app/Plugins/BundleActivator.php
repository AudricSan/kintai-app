<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Auth\Permissions;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/** Active ou désactive un bundle pour une organisation (commandes artisan, plus tard un écran d'administration). */
final class BundleActivator
{
    public function __construct(
        private readonly BundleLoader $chargeur,
        private readonly BundleActivations $activations,
        private readonly BundleMigrator $migrateur,
        private readonly DroitsProprietaire $droits,
    ) {}

    /** @throws BundleIndisponible si le bundle n'est pas chargé sur ce serveur */
    public function activer(Organization $organisation, string $slug): void
    {
        $charge = $this->chargeur->charge($slug) ?? throw $this->indisponible($slug);

        $organisation->run(function () use ($charge, $slug): void {
            // D'abord le schéma : un échec ici n'active rien.
            $this->migrateur->migrerBundle($slug);

            $maintenant = now();

            DB::table('bundle_activations')->updateOrInsert(
                ['slug' => $slug],
                ['actif' => true, 'version' => $charge->manifest?->version, 'created_at' => $maintenant, 'updated_at' => $maintenant],
            );

            $this->activations->flush();
            $this->droits->accorderAuProprietaire($slug);
            Permissions::flush();
        });
    }

    public function desactiver(Organization $organisation, string $slug): void
    {
        $organisation->run(function () use ($slug): void {
            DB::table('bundle_activations')->where('slug', $slug)->update(['actif' => false, 'updated_at' => now()]);

            $this->activations->flush();
            Permissions::flush();
        });
    }

    private function indisponible(string $slug): BundleIndisponible
    {
        foreach ($this->chargeur->tous() as $bundle) {
            if ($bundle->slug() === $slug) {
                return new BundleIndisponible("Bundle « {$slug} » indisponible ({$bundle->etat->value}) : {$bundle->raison}");
            }
        }

        return new BundleIndisponible("Bundle « {$slug} » introuvable sur ce serveur.");
    }
}
