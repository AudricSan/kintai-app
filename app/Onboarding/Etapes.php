<?php

declare(strict_types=1);

namespace App\Onboarding;

use App\Onboarding\Etapes\EtapeMagasin;
use App\Onboarding\Etapes\EtapeMail;
use App\Onboarding\Etapes\EtapeNotifications;
use App\Onboarding\Etapes\EtapeOperations;
use App\Onboarding\Etapes\EtapeOrganisation;

/**
 * Registre des étapes de l'assistant, dans l'ordre d'affichage. Les classes sont résolues par le
 * conteneur ; ajouter une étape = ajouter sa classe à {@see self::CLASSES}.
 */
final class Etapes
{
    /**
     * Ordre : organisation, magasin, mail, notifications, operations, licence, bundles, utilisateurs.
     *
     * @var list<class-string<EtapeOnboarding>>
     */
    private const CLASSES = [
        EtapeOrganisation::class,
        EtapeMagasin::class,
        EtapeMail::class,
        EtapeNotifications::class,
        EtapeOperations::class,
    ];

    /**
     * Liste de remplacement (tests), null en fonctionnement normal.
     *
     * @var list<class-string<EtapeOnboarding>>|null
     */
    private static ?array $surcharge = null;

    /**
     * Remplace la liste des classes d'étapes (tests) ; null rétablit la liste d'origine.
     *
     * @param  list<class-string<EtapeOnboarding>>|null  $classes
     */
    public static function remplacer(?array $classes): void
    {
        self::$surcharge = $classes;
    }

    /** @return list<EtapeOnboarding> */
    public static function toutes(): array
    {
        return array_map(
            static fn (string $classe): EtapeOnboarding => app($classe),
            self::$surcharge ?? self::CLASSES,
        );
    }

    public static function trouver(string $id): ?EtapeOnboarding
    {
        foreach (self::toutes() as $etape) {
            if ($etape->id() === $id) {
                return $etape;
            }
        }

        return null;
    }

    /** @return list<EtapeOnboarding> */
    public static function disponibles(): array
    {
        return array_values(array_filter(self::toutes(), static fn (EtapeOnboarding $e): bool => $e->disponible()));
    }
}
