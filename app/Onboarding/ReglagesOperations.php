<?php

declare(strict_types=1);

namespace App\Onboarding;

use App\Models\Organization;
use App\Models\Setting;
use Throwable;

/**
 * Réglages d'exploitation de l'installation (auto-hébergé seulement) : sauvegarde automatique, nombre d'archives conservées,
 * canal de mises à jour. Ils vivent dans la table tenant `settings` de l'unique organisation (jamais dans le `.env`).
 *
 * Les commandes planifiées (sauvegarde, détection de mise à jour) tournent hors de toute organisation et lisent
 * `config()` : {@see self::appliquer()} y reporte les valeurs enregistrées (le `.env` reste la valeur par défaut) et
 * est appelé là où elles sont consommées, que l'organisation soit initialisée (écran) ou non (cron).
 */
final class ReglagesOperations
{
    public const AUTO = 'operations.sauvegarde_auto';

    public const RETENTION = 'operations.archives_conservees';

    public const PREVERSIONS = 'operations.maj_preversions';

    public const RETENTION_MAX = 365;

    private const CLES = [self::AUTO, self::RETENTION, self::PREVERSIONS];

    /**
     * Valeurs effectives (enregistrées, sinon issues de la configuration).
     *
     * @return array{auto: bool, retention: int, preversions: bool}
     */
    public static function lire(): array
    {
        return self::depuis(self::stockes());
    }

    /**
     * @param  bool  $auto  sauvegarde nocturne
     * @param  int  $retention  nombre d'archives gardées (1 à 365), une créée par nuit ; les plus récentes sont conservées
     */
    public static function enregistrer(bool $auto, int $retention, bool $preversions): void
    {
        $valeurs = [self::AUTO => $auto ? '1' : '0', self::RETENTION => (string) $retention, self::PREVERSIONS => $preversions ? '1' : '0'];

        foreach ($valeurs as $cle => $valeur) {
            Setting::query()->updateOrCreate(['key' => $cle], ['value' => $valeur]);
        }

        self::appliquer();
    }

    /** La sauvegarde nocturne est-elle activée ? (activée tant que rien n'est réglé : comportement d'origine) */
    public static function sauvegardeAuto(): bool
    {
        return self::depuis(self::stockes())['auto'];
    }

    /** Reporte dans `config()` les valeurs enregistrées ; sans effet hors auto-hébergé ou sans réglage. */
    public static function appliquer(): void
    {
        $stockes = self::stockes();

        if (isset($stockes[self::RETENTION])) {
            config(['kintai.sauvegardes.conserver' => max(1, (int) $stockes[self::RETENTION])]);
        }

        if (isset($stockes[self::PREVERSIONS])) {
            config(['kintai.maj.prereleases' => $stockes[self::PREVERSIONS] === '1']);
        }
    }

    /**
     * @param  array<string, string|null>  $stockes
     * @return array{auto: bool, retention: int, preversions: bool}
     */
    private static function depuis(array $stockes): array
    {
        return [
            'auto' => ($stockes[self::AUTO] ?? '1') === '1',
            'retention' => isset($stockes[self::RETENTION]) ? (int) $stockes[self::RETENTION] : (int) config('kintai.sauvegardes.conserver'),
            'preversions' => isset($stockes[self::PREVERSIONS]) ? $stockes[self::PREVERSIONS] === '1' : (bool) config('kintai.maj.prereleases'),
        ];
    }

    /**
     * Réglages enregistrés par l'unique organisation de l'installation (lecture directe si elle est déjà initialisée).
     * Vide hors auto-hébergé, sans organisation, ou si sa base n'est pas encore prête.
     *
     * @return array<string, string|null>
     */
    private static function stockes(): array
    {
        if (config('kintai.mode') !== 'selfhosted') {
            return [];
        }

        try {
            if (tenancy()->initialized) {
                return self::charger();
            }

            $organisation = Organization::query()->orderBy('id')->first();

            return $organisation instanceof Organization ? $organisation->run(static fn (): array => self::charger()) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string, string|null> */
    private static function charger(): array
    {
        /** @var array<string, string|null> $valeurs */
        $valeurs = Setting::query()->whereIn('key', self::CLES)->pluck('value', 'key')->all();

        return $valeurs;
    }
}
