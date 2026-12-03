<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Organization;
use App\Plugins\BundleMigrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Migre la base de chaque organisation. Un échec sur un tenant n'empêche
 * pas de migrer les suivants : il est rapporté dans le récapitulatif et
 * la commande se termine avec un code non nul.
 */
class MigrateTenants extends Command
{
    protected $signature = 'kintai:tenants:migrate';

    protected $description = 'Migre la base de toutes les organisations (continue après un échec)';

    public function handle(BundleMigrator $migrateur): int
    {
        /** @var array<string, mixed> $parametres */
        $parametres = (array) config('tenancy.migration_parameters');

        $lignes = [];
        $echecs = 0;

        foreach (Organization::query()->orderBy('slug')->lazy() as $organization) {
            try {
                $code = $organization->run(function () use ($parametres, $migrateur): int {
                    $code = Artisan::call('migrate', $parametres);

                    if ($code === 0) {
                        // Puis les bundles actifs de l'organisation (la table des activations vient peut-être d'être créée).
                        $migrateur->migrerOrganisationCourante();
                    }

                    return $code;
                });

                if ($code !== 0) {
                    throw new \RuntimeException("La migration a retourné le code {$code}.");
                }

                $lignes[] = [$organization->slug, 'OK', ''];
            } catch (Throwable $e) {
                $echecs++;
                $lignes[] = [$organization->slug, 'ÉCHEC', $e->getMessage()];
            } finally {
                // Ne jamais laisser un tenant initialisé pour l'organisation suivante.
                tenancy()->end();
            }
        }

        $this->table(['Organisation', 'Résultat', 'Détail'], $lignes);
        $this->line(sprintf('%d organisation(s), %d échec(s).', count($lignes), $echecs));

        return $echecs > 0 ? self::FAILURE : self::SUCCESS;
    }
}
