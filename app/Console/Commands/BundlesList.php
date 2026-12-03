<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Organization;
use App\Plugins\BundleActivations;
use App\Plugins\BundleLoader;
use Illuminate\Console\Command;
use Throwable;

/** Liste les bundles du serveur, leur état de chargement et les organisations où ils sont actifs. */
class BundlesList extends Command
{
    protected $signature = 'kintai:bundles:list';

    protected $description = 'Liste les bundles installés, leur état et les organisations où ils sont actifs';

    public function handle(BundleLoader $chargeur, BundleActivations $activations): int
    {
        $parOrganisation = [];

        foreach (Organization::query()->orderBy('slug')->lazy() as $organisation) {
            try {
                $parOrganisation[$organisation->slug] = $organisation->run(function () use ($activations): array {
                    $activations->flush();

                    return $activations->actifs();
                });
            } catch (Throwable $e) {
                $parOrganisation[$organisation->slug] = [];
                $this->warn("{$organisation->slug} : lecture impossible ({$e->getMessage()}).");
            } finally {
                tenancy()->end();
                $activations->flush();
            }
        }

        $lignes = [];

        foreach ($chargeur->tous() as $bundle) {
            $actifs = array_keys(array_filter($parOrganisation, fn (array $slugs): bool => in_array($bundle->slug(), $slugs, true)));

            $lignes[] = [
                $bundle->slug(),
                $bundle->manifest->version ?? '-',
                $bundle->niveau,
                $bundle->etat->value,
                implode(', ', $actifs),
                (string) $bundle->raison,
            ];
        }

        $this->table(['Bundle', 'Version', 'Confiance', 'État', 'Actif sur', 'Détail'], $lignes);

        return self::SUCCESS;
    }
}
