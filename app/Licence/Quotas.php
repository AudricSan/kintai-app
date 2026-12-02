<?php

declare(strict_types=1);

namespace App\Licence;

use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Plafonds de la licence appliqués à la **création** (organisations, magasins, utilisateurs, bundles).
 *
 * Règle absolue : on ne bloque jamais les données. Au plafond (ou au-delà, après un retour au palier
 * gratuit), on refuse seulement d'en créer un de plus : l'existant reste visible, modifiable et lisible,
 * rien n'est désactivé ni supprimé. Chaque ressource a un seul point d'application (événement `creating`
 * du modèle, ou l'activation pour les bundles), donc écrans, import et API futurs sont couverts.
 */
class Quotas
{
    public const ORGANISATIONS = 'organizations';

    public const MAGASINS = 'stores';

    public const UTILISATEURS = 'users';

    /** Ressource => clé de limite dans le jeton. */
    private const CLES = [
        self::ORGANISATIONS => 'max_organizations',
        self::MAGASINS => 'max_stores',
        self::UTILISATEURS => 'max_employees',
    ];

    public function __construct(private readonly Licence $licence) {}

    /** @return list<string> */
    public static function ressources(): array
    {
        return array_keys(self::CLES);
    }

    /** Plafond de la ressource ; null = illimité (ou licence sans objet). */
    public function limite(string $ressource): ?int
    {
        return $this->licence->limite(self::CLES[$ressource] ?? throw new InvalidArgumentException("Ressource inconnue : {$ressource}"));
    }

    public function utilise(string $ressource): int
    {
        return match ($ressource) {
            self::ORGANISATIONS => Organization::query()->count(),
            self::MAGASINS => Store::query()->count(),
            // Un compte désactivé ne prend pas de place.
            self::UTILISATEURS => User::query()->where('actif', true)->count(),
            default => throw new InvalidArgumentException("Ressource inconnue : {$ressource}"),
        };
    }

    /** Le plafond est-il atteint (ou dépassé) ? Faux si illimité. */
    public function atteint(string $ressource): bool
    {
        $limite = $this->limite($ressource);

        return $limite !== null && $this->utilise($ressource) >= $limite;
    }

    /** Dépassé strictement (plus que le plafond : retour à un palier inférieur) ? */
    public function depasse(string $ressource): bool
    {
        $limite = $this->limite($ressource);

        return $limite !== null && $this->utilise($ressource) > $limite;
    }

    /** @throws QuotaDepasse */
    public function exigerCreation(string $ressource): void
    {
        if ($this->atteint($ressource)) {
            throw QuotaDepasse::pour($ressource, (int) $this->limite($ressource));
        }
    }

    /** Plafond de bundles actifs simultanément (palier gratuit, ou `max_bundles` du jeton) ; null = illimité. */
    public function limiteBundles(): ?int
    {
        return $this->licence->limite('max_bundles');
    }

    /** Bundles actifs sur l'organisation courante (y compris ceux dont le code est absent de ce serveur). */
    public function bundlesActifs(): int
    {
        return DB::table('bundle_activations')->where('actif', true)->count();
    }

    /** Plus de bundles actifs que le plafond (retour à un palier inférieur) ? */
    public function bundlesDepasses(): bool
    {
        $limite = $this->limiteBundles();

        return $limite !== null && $this->bundlesActifs() > $limite;
    }

    /**
     * À appeler pour l'activation d'un bundle pas encore actif.
     *
     * @throws QuotaDepasse si la licence n'accorde pas ce bundle, ou si le plafond de bundles actifs est atteint
     */
    public function exigerBundle(string $slug): void
    {
        if (! $this->licence->accordeLeBundle($slug)) {
            throw QuotaDepasse::pourBundle($slug);
        }

        $limite = $this->limiteBundles();

        if ($limite !== null && $this->bundlesActifs() >= $limite) {
            throw QuotaDepasse::pour('bundles', $limite);
        }
    }
}
