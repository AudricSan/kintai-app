<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Auth\Permissions;
use App\Licence\QuotaDepasse;
use App\Licence\Quotas;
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
        private readonly Quotas $quotas,
    ) {}

    /**
     * @throws BundleIndisponible si le bundle n'est pas chargé sur ce serveur
     * @throws QuotaDepasse si la licence n'accorde pas ce bundle (sauf s'il est déjà actif : on ne coupe rien)
     */
    public function activer(Organization $organisation, string $slug): void
    {
        $charge = $this->chargeur->charge($slug) ?? throw $this->indisponible($slug);

        $organisation->run(function () use ($charge, $slug): void {
            // Un bundle déjà actif le reste (réactivation idempotente) ; un nouveau doit être accordé par la licence.
            if (! DB::table('bundle_activations')->where('slug', $slug)->where('actif', true)->exists()) {
                $this->quotas->exigerBundle($slug);
            }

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
