<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Organization;
use App\Reglages\ConfigMail;
use App\Reglages\ReglagesInstance;
use App\Rules\FuseauHoraire;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Écran « Réglages » (rôle global avec `admin.settings`), en onglets : identité (nom, langue par défaut), fuseau par
 * défaut des nouveaux magasins, maintenance, e-mail (expéditeur, SMTP en auto-hébergé, envoi de test). Chaque action
 * revérifie le droit. Le mot de passe SMTP n'est jamais relu dans le composant (champ toujours vide) ni journalisé.
 */
class Reglages extends Component
{
    use AutorisePermissions;

    public const ONGLETS = ['identite', 'fuseau', 'maintenance', 'mail'];

    private const TESTS_PAR_MINUTE = 5;

    #[Url(as: 'onglet')]
    public string $onglet = 'identite';

    public string $nom = '';

    public string $langue = '';

    public string $fuseau = '';

    public bool $maintenanceActive = false;

    public string $maintenanceMessage = '';

    public string $expediteurAdresse = '';

    public string $expediteurNom = '';

    public string $smtpHote = '';

    public string $smtpPort = '587';

    public string $smtpChiffrement = 'tls';

    public string $smtpUtilisateur = '';

    /** Saisie seule : jamais pré-remplie. Vide à l'enregistrement = on garde l'actuel. */
    public string $smtpMotDePasse = '';

    public bool $smtpEffacerMotDePasse = false;

    public string $message = '';

    public bool $erreur = false;

    public function mount(ReglagesInstance $reglages): void
    {
        $this->autoriser('admin.settings');

        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = self::ONGLETS[0];
        }

        $this->charger($reglages);
    }

    public function enregistrerIdentite(ReglagesInstance $reglages): void
    {
        $this->autoriser('admin.settings');

        $this->validate([
            'nom' => ['required', 'string', 'max:100'],
            'langue' => ['required', Rule::in(array_keys((array) config('kintai.locales')))],
        ], attributes: ['nom' => __('settings.org_name'), 'langue' => __('settings.default_language')]);

        $organisation = tenant();

        if ($organisation instanceof Organization) {
            $organisation->forceFill(['nom' => trim($this->nom)])->save();
        }

        $reglages->definir([ReglagesInstance::LANGUE => $this->langue]);
        $this->annoncer('settings.saved');
    }

    public function enregistrerFuseau(ReglagesInstance $reglages): void
    {
        $this->autoriser('admin.settings');

        $this->validate(['fuseau' => ['required', 'string', new FuseauHoraire]], attributes: ['fuseau' => __('settings.default_timezone')]);

        $reglages->definir([ReglagesInstance::FUSEAU => $this->fuseau]);
        $this->annoncer('settings.saved');
    }

    public function enregistrerMaintenance(ReglagesInstance $reglages): void
    {
        $this->autoriser('admin.settings');

        $this->validate(['maintenanceMessage' => ['nullable', 'string', 'max:500']], attributes: ['maintenanceMessage' => __('settings.maintenance_message')]);

        $reglages->definir([
            ReglagesInstance::MAINTENANCE_ACTIVE => $this->maintenanceActive ? '1' : null,
            ReglagesInstance::MAINTENANCE_MESSAGE => trim($this->maintenanceMessage),
        ]);
        $this->annoncer($this->maintenanceActive ? 'settings.maintenance_on' : 'settings.saved');
    }

    public function enregistrerMail(ReglagesInstance $reglages, ConfigMail $mail): void
    {
        $this->autoriser('admin.settings');

        $regles = [
            'expediteurAdresse' => ['nullable', 'email:rfc', 'max:190'],
            'expediteurNom' => ['nullable', 'string', 'max:100'],
        ];

        if (ReglagesInstance::smtpAutorise()) {
            $regles += [
                'smtpHote' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
                'smtpPort' => ['required_with:smtpHote', 'nullable', 'integer', 'between:1,65535'],
                'smtpChiffrement' => ['required', Rule::in(['tls', 'ssl'])],
                'smtpUtilisateur' => ['nullable', 'string', 'max:190'],
                'smtpMotDePasse' => ['nullable', 'string', 'max:500'],
            ];
        }

        $this->validate($regles, attributes: [
            'expediteurAdresse' => __('settings.from_address'),
            'expediteurNom' => __('settings.from_name'),
            'smtpHote' => __('settings.smtp_host'),
            'smtpPort' => __('settings.smtp_port'),
            'smtpUtilisateur' => __('settings.smtp_user'),
            'smtpMotDePasse' => __('settings.smtp_password'),
        ]);

        $valeurs = [
            ReglagesInstance::MAIL_ADRESSE => trim($this->expediteurAdresse),
            ReglagesInstance::MAIL_NOM => trim($this->expediteurNom),
        ];

        if (ReglagesInstance::smtpAutorise()) {
            $hote = trim($this->smtpHote);
            $valeurs += [
                ReglagesInstance::SMTP_HOTE => $hote,
                ReglagesInstance::SMTP_PORT => $hote === '' ? null : $this->smtpPort,
                ReglagesInstance::SMTP_CHIFFREMENT => $hote === '' ? null : $this->smtpChiffrement,
                ReglagesInstance::SMTP_UTILISATEUR => $hote === '' ? null : trim($this->smtpUtilisateur),
            ];

            if ($hote === '' || $this->smtpEffacerMotDePasse) {
                $reglages->definirMotDePasseSmtp(null);
            } elseif ($this->smtpMotDePasse !== '') {
                $reglages->definirMotDePasseSmtp($this->smtpMotDePasse);
            }
        }

        $reglages->definir($valeurs);
        $this->reset('smtpMotDePasse', 'smtpEffacerMotDePasse');
        $mail->appliquer();
        $this->annoncer('settings.saved');
    }

    /** Envoie un message de test à l'adresse de l'utilisateur connecté (jamais à une adresse libre : pas de relais de spam). */
    public function envoyerTest(): void
    {
        $this->autoriser('admin.settings');

        $cle = 'reglages-test-mail:'.$this->utilisateur()->getKey();

        if (RateLimiter::tooManyAttempts($cle, self::TESTS_PAR_MINUTE)) {
            $this->annoncer('settings.test_too_many', true);

            return;
        }

        RateLimiter::hit($cle, 60);

        $destinataire = $this->utilisateur()->email;

        try {
            Mail::raw(__('settings.test_body'), fn ($message) => $message->to($destinataire)->subject(__('settings.test_subject')));
        } catch (Throwable $e) {
            $this->message = __('settings.test_failed', ['erreur' => $this->erreurLisible($e)]);
            $this->erreur = true;

            return;
        }

        $this->message = __('settings.test_sent', ['adresse' => $destinataire]);
        $this->erreur = false;
    }

    public function render(ReglagesInstance $reglages): View
    {
        $this->autoriser('admin.settings');

        return view('livewire.admin.reglages', [
            'langues' => (array) config('kintai.locales'),
            'smtpAutorise' => ReglagesInstance::smtpAutorise(),
            'aUnMotDePasse' => $reglages->aUnMotDePasseSmtp(),
            'adresseTest' => $this->utilisateur()->email,
            'fuseauInstallation' => (string) config('app.timezone'),
        ])->layout('layouts.app', ['titre' => __('settings.title')]);
    }

    private function charger(ReglagesInstance $reglages): void
    {
        $tous = $reglages->tous();
        $tenant = tenant();

        $this->nom = $tenant instanceof Organization ? $tenant->nom : '';
        $this->langue = $tous[ReglagesInstance::LANGUE] ?? (string) app('kintai.default_locale');
        $this->fuseau = $tous[ReglagesInstance::FUSEAU] ?? (string) config('app.timezone');
        $this->maintenanceActive = ($tous[ReglagesInstance::MAINTENANCE_ACTIVE] ?? '') === '1';
        $this->maintenanceMessage = $tous[ReglagesInstance::MAINTENANCE_MESSAGE] ?? '';
        $this->expediteurAdresse = $tous[ReglagesInstance::MAIL_ADRESSE] ?? '';
        $this->expediteurNom = $tous[ReglagesInstance::MAIL_NOM] ?? '';
        $this->smtpHote = $tous[ReglagesInstance::SMTP_HOTE] ?? '';
        $this->smtpPort = $tous[ReglagesInstance::SMTP_PORT] ?? '587';
        $this->smtpChiffrement = $tous[ReglagesInstance::SMTP_CHIFFREMENT] ?? 'tls';
        $this->smtpUtilisateur = $tous[ReglagesInstance::SMTP_UTILISATEUR] ?? '';
    }

    /** Message d'erreur affichable : sans le mot de passe SMTP, sur une ligne, borné. */
    private function erreurLisible(Throwable $e): string
    {
        $texte = $e->getMessage();
        $secret = app(ReglagesInstance::class)->motDePasseSmtp();

        if ($secret !== null && $secret !== '') {
            $texte = str_replace($secret, '***', $texte);
        }

        $texte = trim((string) preg_replace('/\s+/', ' ', $texte));

        return mb_strimwidth($texte !== '' ? $texte : class_basename($e), 0, 300, '…');
    }

    private function annoncer(string $cle, bool $erreur = false): void
    {
        $this->message = __($cle);
        $this->erreur = $erreur;
    }
}
