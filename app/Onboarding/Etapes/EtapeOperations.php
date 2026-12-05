<?php

declare(strict_types=1);

namespace App\Onboarding\Etapes;

use App\Auth\Permissions;
use App\Models\User;
use App\Onboarding\EtapeOnboarding;
use App\Onboarding\ReglagesOperations;
use Illuminate\Support\Facades\Auth;

/**
 * Étape « Opérations » (auto-hébergé seulement) : sauvegarde automatique, nombre d'archives conservées et canal de mises à
 * jour, plus la commande à planifier. Une sauvegarde contient les données de toutes les organisations : en SaaS,
 * l'étape n'existe pas et l'enregistrement est refusé.
 */
final class EtapeOperations implements EtapeOnboarding
{
    public function id(): string
    {
        return 'operations';
    }

    public function titre(): string
    {
        return __('onboarding.ops_title');
    }

    public function donnees(): array
    {
        $reglages = ReglagesOperations::lire();

        return [
            'sauvegarde_auto' => $reglages['auto'] ? '1' : '0',
            'retention' => (string) $reglages['retention'],
            'canal' => $reglages['preversions'] ? 'preversions' : 'stable',
        ];
    }

    public function enregistrer(array $saisie): array
    {
        abort_unless($this->disponible(), 403);
        $user = Auth::user();
        abort_unless($user instanceof User && Permissions::allowsAll($user, ['admin.backups', 'admin.updates']), 403);

        $auto = is_string($saisie['sauvegarde_auto'] ?? null) ? $saisie['sauvegarde_auto'] : '';
        $retention = is_scalar($saisie['retention'] ?? null) ? trim((string) $saisie['retention']) : '';
        $canal = is_string($saisie['canal'] ?? null) ? $saisie['canal'] : '';

        $erreurs = [];

        if (! in_array($auto, ['0', '1'], true)) {
            $erreurs['sauvegarde_auto'] = 'onboarding.error_invalid';
        }

        // Entier de 1 à 365 : c'est un nombre d'archives, et la purge en garde toujours au moins une.
        if ($retention === '' || preg_match('/^\d{1,3}$/', $retention) !== 1 || (int) $retention < 1 || (int) $retention > ReglagesOperations::RETENTION_MAX) {
            $erreurs['retention'] = 'onboarding.ops_error_retention';
        }

        if (! in_array($canal, ['stable', 'preversions'], true)) {
            $erreurs['canal'] = 'onboarding.error_invalid';
        }

        if ($erreurs !== []) {
            return $erreurs;
        }

        ReglagesOperations::enregistrer($auto === '1', (int) $retention, $canal === 'preversions');

        return [];
    }

    public function resume(): ?string
    {
        if (! $this->disponible()) {
            return null;
        }

        $reglages = ReglagesOperations::lire();

        return __('onboarding.ops_summary', [
            'auto' => __($reglages['auto'] ? 'onboarding.ops_auto_on' : 'onboarding.ops_auto_off'),
            'nombre' => $reglages['retention'],
            'canal' => __($reglages['preversions'] ? 'onboarding.ops_channel_preversions' : 'onboarding.ops_channel_stable'),
        ]);
    }

    /** Auto-hébergé seulement : même condition que l'entrée de menu, les écrans Sauvegardes et Mises à jour. */
    public function disponible(): bool
    {
        return config('kintai.mode') === 'selfhosted';
    }

    /** Ligne de crontab qui fait tourner le planificateur (sauvegarde nocturne, détection et application des mises à jour). */
    public function commandeCron(): string
    {
        return '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1';
    }
}
