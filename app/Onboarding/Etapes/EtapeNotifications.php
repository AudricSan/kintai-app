<?php

declare(strict_types=1);

namespace App\Onboarding\Etapes;

use App\Auth\Permissions;
use App\Models\User;
use App\Notifications\Notificateur;
use App\Notifications\Preferences;
use App\Onboarding\EtapeAvecEssai;
use Illuminate\Support\Facades\Auth;

/**
 * Étape « Notifications » : lecture seule de l'état des canaux, plus l'envoi d'une notification de test à
 * l'Owner connecté (jamais à un autre utilisateur), par le service existant, donc selon ses préférences.
 * Aucune saisie : l'enregistrer la marque simplement « faite ».
 */
final class EtapeNotifications implements EtapeAvecEssai
{
    /** Clé de type de l'essai : hors du noyau, donc absente de l'écran des préférences (préférences par défaut). */
    public const TYPE_ESSAI = 'onboarding_essai';

    public function __construct(private readonly Notificateur $notificateur, private readonly Preferences $preferences) {}

    public function id(): string
    {
        return 'notifications';
    }

    public function titre(): string
    {
        return __('onboarding.notif_title');
    }

    public function donnees(): array
    {
        return [];
    }

    public function enregistrer(array $saisie): array
    {
        return [];
    }

    /**
     * État de chaque canal : `actif`, `inactif` (disponible mais non réglé) ou `indisponible` (aucune prise en charge).
     *
     * @return array<string, string>
     */
    public function canaux(): array
    {
        // Le pilote `log` (ou `array`) n'envoie rien : l'e-mail est alors à régler (étape Mail).
        $courrier = in_array((string) config('mail.default'), ['log', 'array', ''], true) ? 'inactif' : 'actif';

        return ['in_app' => 'actif', 'email' => $courrier, 'web_push' => 'indisponible', 'mobile' => 'indisponible'];
    }

    public function resume(): ?string
    {
        $actifs = array_keys(array_filter($this->canaux(), static fn (string $etat): bool => $etat === 'actif'));

        return __('onboarding.notif_summary', [
            'canaux' => implode(', ', array_map(static fn (string $canal): string => __('onboarding.notif_channel_'.$canal), $actifs)),
        ]);
    }

    public function disponible(): bool
    {
        return true;
    }

    public function essayer(): array
    {
        $user = Auth::user();

        abort_unless($user instanceof User && Permissions::allows($user, 'admin.onboarding'), 403);

        $choix = $this->preferences->pour($user, self::TYPE_ESSAI);

        if (! $choix['in_app'] && ! $choix['email']) {
            return ['message' => 'onboarding.notif_test_muted', 'erreur' => true];
        }

        $this->notificateur->envoyer($user, self::TYPE_ESSAI, 'onboarding.notif_test_title', [], '/notifications');

        return ['message' => 'onboarding.notif_test_sent', 'erreur' => false];
    }
}
