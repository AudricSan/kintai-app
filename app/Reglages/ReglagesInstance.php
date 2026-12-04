<?php

declare(strict_types=1);

namespace App\Reglages;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Réglages clé/valeur de l'organisation courante (table tenant `settings`) : langue et fuseau par défaut,
 * mode maintenance, expéditeur et SMTP. À distinguer de `App\Licence\ReglagesCentraux` (base centrale).
 * Le mot de passe SMTP n'est jamais stocké ni relu en clair : chiffré avec l'`APP_KEY` (`Crypt`).
 */
final class ReglagesInstance
{
    public const LANGUE = 'instance.langue';

    public const FUSEAU = 'instance.fuseau';

    public const MAINTENANCE_ACTIVE = 'maintenance.actif';

    public const MAINTENANCE_MESSAGE = 'maintenance.message';

    public const MAIL_ADRESSE = 'mail.expediteur_adresse';

    public const MAIL_NOM = 'mail.expediteur_nom';

    public const SMTP_HOTE = 'mail.smtp_hote';

    public const SMTP_PORT = 'mail.smtp_port';

    public const SMTP_CHIFFREMENT = 'mail.smtp_chiffrement';

    public const SMTP_UTILISATEUR = 'mail.smtp_utilisateur';

    public const SMTP_MOT_DE_PASSE = 'mail.smtp_mot_de_passe';

    /** @return array<string, string> */
    public function tous(): array
    {
        /** @var array<string, string> */
        return DB::table('settings')->pluck('value', 'key')->map(fn ($valeur): string => (string) $valeur)->all();
    }

    public function texte(string $cle, string $defaut = ''): string
    {
        $valeur = DB::table('settings')->where('key', $cle)->value('value');

        return is_string($valeur) && $valeur !== '' ? $valeur : $defaut;
    }

    /** @param  array<string, string|null>  $valeurs une valeur nulle ou vide efface le réglage */
    public function definir(array $valeurs): void
    {
        $maintenant = now();

        foreach ($valeurs as $cle => $valeur) {
            if ($valeur === null || $valeur === '') {
                DB::table('settings')->where('key', $cle)->delete();

                continue;
            }

            DB::table('settings')->upsert(
                [['key' => $cle, 'value' => $valeur, 'created_at' => $maintenant, 'updated_at' => $maintenant]],
                ['key'],
                ['value', 'updated_at'],
            );
        }
    }

    public function definirMotDePasseSmtp(?string $motDePasse): void
    {
        $this->definir([self::SMTP_MOT_DE_PASSE => $motDePasse === null || $motDePasse === '' ? null : Crypt::encryptString($motDePasse)]);
    }

    public function aUnMotDePasseSmtp(): bool
    {
        return $this->texte(self::SMTP_MOT_DE_PASSE) !== '';
    }

    /** @param  array<string, string>|null  $reglages valeurs déjà lues (évite une requête) */
    public function motDePasseSmtp(?array $reglages = null): ?string
    {
        $chiffre = ($reglages ?? $this->tous())[self::SMTP_MOT_DE_PASSE] ?? '';

        if ($chiffre === '') {
            return null;
        }

        try {
            return Crypt::decryptString($chiffre);
        } catch (DecryptException) {
            return null;
        }
    }

    public function maintenanceActive(): bool
    {
        return $this->texte(self::MAINTENANCE_ACTIVE) === '1';
    }

    /** SMTP propre à l'organisation : auto-hébergé seulement (en SaaS, l'hôte serait un vecteur SSRF et l'infrastructure est celle de l'hébergeur). */
    public static function smtpAutorise(): bool
    {
        return config('kintai.mode') === 'selfhosted';
    }
}
