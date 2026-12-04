<?php

declare(strict_types=1);

namespace App\Reglages;

use Illuminate\Database\QueryException;

/**
 * Applique à la configuration de messagerie les réglages de l'organisation courante (expéditeur, SMTP) par-dessus
 * ceux de l'installation (`.env`), capturés au démarrage (`kintai.mail_defaut`). Appelé à chaque bascule de tenant
 * (`ReglagesMailBootstrapper`) et après l'enregistrement des réglages ; ne journalise jamais de valeur.
 */
final class ConfigMail
{
    public function __construct(private readonly ReglagesInstance $reglages) {}

    public function appliquer(): void
    {
        $avant = config('mail');
        $this->poserDefauts();

        try {
            $r = $this->reglages->tous();
        } catch (QueryException) {
            // Base d'organisation pas encore migrée (création) : on garde la configuration de l'installation.
            $this->oublierSiChange($avant);

            return;
        }

        $adresse = $r[ReglagesInstance::MAIL_ADRESSE] ?? '';

        if ($adresse !== '') {
            config(['mail.from.address' => $adresse]);
        }

        if (($nom = $r[ReglagesInstance::MAIL_NOM] ?? '') !== '') {
            config(['mail.from.name' => $nom]);
        }

        $hote = $r[ReglagesInstance::SMTP_HOTE] ?? '';

        if ($hote !== '' && ReglagesInstance::smtpAutorise()) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp' => [
                    'transport' => 'smtp',
                    'scheme' => ($r[ReglagesInstance::SMTP_CHIFFREMENT] ?? '') === 'ssl' ? 'smtps' : 'smtp',
                    'url' => null,
                    'host' => $hote,
                    'port' => (int) ($r[ReglagesInstance::SMTP_PORT] ?? 587),
                    'username' => ($r[ReglagesInstance::SMTP_UTILISATEUR] ?? '') ?: null,
                    'password' => $this->reglages->motDePasseSmtp($r),
                    'timeout' => 15,
                    'local_domain' => config('mail.mailers.smtp.local_domain'),
                ],
            ]);
        }

        $this->oublierSiChange($avant);
    }

    public function restaurer(): void
    {
        $avant = config('mail');
        $this->poserDefauts();
        $this->oublierSiChange($avant);
    }

    private function poserDefauts(): void
    {
        /** @var array{from: array<string, mixed>, default: string, smtp: array<string, mixed>} $defaut */
        $defaut = app('kintai.mail_defaut');

        config(['mail.from' => $defaut['from'], 'mail.default' => $defaut['default'], 'mail.mailers.smtp' => $defaut['smtp']]);
    }

    /** Les transports déjà construits gardent l'ancienne configuration : on ne les oublie que si elle a changé. */
    private function oublierSiChange(mixed $avant): void
    {
        if (config('mail') !== $avant) {
            app('mail.manager')->forgetMailers();
        }
    }
}
