<?php

declare(strict_types=1);

namespace App\Onboarding\Etapes;

use App\Auth\Permissions;
use App\Models\User;
use App\Onboarding\EtapeAvecEssai;
use App\Onboarding\EtapeAvecSecrets;
use App\Onboarding\ReglagesMail;
use Illuminate\Support\Facades\Auth;

/**
 * Étape « Mail » : pilote d'envoi (journal ou SMTP), expéditeur et serveur SMTP de l'organisation.
 * Passable ; avec le pilote « journal » aucune saisie n'est obligatoire. Le mot de passe SMTP n'est jamais
 * renvoyé : `donnees()` ne contient qu'un booléen « défini », et un mot de passe laissé vide est conservé.
 */
final class EtapeMail implements EtapeAvecEssai, EtapeAvecSecrets
{
    public function __construct(private readonly ReglagesMail $reglages) {}

    public function id(): string
    {
        return 'mail';
    }

    public function titre(): string
    {
        return __('onboarding.mail_title');
    }

    public function donnees(): array
    {
        // `mot_de_passe` est toujours vide : la clé existe pour que le champ et ses erreurs se rattachent à la saisie.
        return [...$this->reglages->lire(), 'mot_de_passe' => '', 'effacer_mot_de_passe' => false];
    }

    public function enregistrer(array $saisie): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User && Permissions::allows($user, 'admin.onboarding'), 403);

        return $this->reglages->enregistrer($saisie);
    }

    public function champsSecrets(): array
    {
        return ['mot_de_passe'];
    }

    public function resume(): ?string
    {
        if (! $this->reglages->estEnregistre()) {
            return null;
        }

        $r = $this->reglages->lire();

        if ($r['pilote'] === ReglagesMail::PILOTE_SMTP) {
            return __('onboarding.mail_summary_smtp', ['hote' => $r['hote'], 'adresse' => $r['adresse']]);
        }

        return $r['adresse'] === ''
            ? __('onboarding.mail_summary_log')
            : __('onboarding.mail_summary_log_from', ['adresse' => $r['adresse']]);
    }

    /** Essai d'envoi avec les réglages enregistrés, à l'adresse de l'utilisateur connecté (jamais une adresse saisie). */
    public function essayer(): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User && Permissions::allows($user, 'admin.onboarding'), 403);

        return $this->reglages->envoyerEssai($user->email)
            ? ['message' => 'onboarding.mail_test_sent', 'erreur' => false]
            : ['message' => 'onboarding.mail_test_failed', 'erreur' => true];
    }

    public function disponible(): bool
    {
        return true;
    }
}
