<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Tenancy\SchemaEnRetard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Bundles actifs pour l'organisation courante. Seule source de vérité du « actif ou non » : routes,
 * menu, widgets, écouteurs et permissions passent tous par ici.
 *
 * Un bundle n'est actif que s'il est activé dans la base de l'organisation ET chargé sur ce serveur :
 * une ligne active dont le bundle n'est pas (ou plus) chargé est ignorée avec un avertissement.
 * Mémorisé par requête et par organisation (instance « scoped », clé de tenant comme Permissions).
 */
final class BundleActivations
{
    /** @var array<string, list<string>> */
    private array $cache = [];

    public function __construct(private readonly BundleLoader $chargeur) {}

    /** @return list<string> slugs actifs de l'organisation courante (vide hors organisation) */
    public function actifs(): array
    {
        $organisation = tenant();

        if ($organisation === null) {
            return [];
        }

        $cle = (string) $organisation->getTenantKey();

        return $this->cache[$cle] ??= $this->lire($cle);
    }

    /** @return list<LoadedBundle> bundles chargés ET actifs sur l'organisation courante */
    public function bundlesActifs(): array
    {
        $bundles = [];

        foreach ($this->actifs() as $slug) {
            if (($charge = $this->chargeur->charge($slug)) !== null) {
                $bundles[] = $charge;
            }
        }

        return $bundles;
    }

    public function estActif(string $slug): bool
    {
        return in_array($slug, $this->actifs(), true);
    }

    /** À appeler après toute écriture sur `bundle_activations` ou chargement tardif d'un bundle. */
    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return list<string> */
    private function lire(string $organisation): array
    {
        try {
            /** @var list<string> $lignes */
            $lignes = DB::table('bundle_activations')->where('actif', true)->orderBy('slug')->pluck('slug')->all();
        } catch (QueryException $e) {
            // Schéma en retard (migration non lancée) : aucun bundle, le reste de l'application répond.
            if (SchemaEnRetard::concerne($e)) {
                Log::warning('Bundles ignorés : table bundle_activations absente (kintai:tenants:migrate).', ['organization' => $organisation]);

                return [];
            }

            throw $e;
        }

        $actifs = [];

        foreach ($lignes as $slug) {
            if ($this->chargeur->charge($slug) === null) {
                Log::warning("Bundle « {$slug} » activé pour l'organisation mais indisponible sur ce serveur : ignoré.", [
                    'bundle' => $slug,
                    'organization' => $organisation,
                ]);

                continue;
            }

            $actifs[] = $slug;
        }

        return $actifs;
    }
}
