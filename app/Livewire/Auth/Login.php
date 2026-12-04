<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** Connexion par e-mail ou par code employé, dans l'organisation courante. */
class Login extends Component
{
    /** Nombre d'essais avant blocage temporaire. */
    public const MAX_TENTATIVES = 5;

    /** Durée du blocage, en secondes. */
    public const DUREE_BLOCAGE = 60;

    public string $identifiant = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate([
            'identifiant' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $cle = $this->cleLimitation();

        $cleIp = $this->cleLimitationIp();
        $maxIp = (int) config('kintai.auth.ip_max_echecs');

        if (RateLimiter::tooManyAttempts($cle, self::MAX_TENTATIVES)) {
            throw ValidationException::withMessages([
                'identifiant' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($cle)]),
            ]);
        }

        // Plafond par IP, tous identifiants confondus (password spraying).
        if (RateLimiter::tooManyAttempts($cleIp, $maxIp)) {
            throw ValidationException::withMessages([
                'identifiant' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($cleIp)]),
            ]);
        }

        $identifiant = trim($this->identifiant);
        $credentials = str_contains($identifiant, '@')
            ? ['email' => strtolower($identifiant)]
            : ['code_employe' => $identifiant];

        // Un compte désactivé est refusé avec le même message qu'un mauvais mot de passe (pas d'énumération).
        if (! Auth::attempt($credentials + ['password' => $this->password, 'actif' => true], $this->remember)) {
            RateLimiter::hit($cle, self::DUREE_BLOCAGE);
            RateLimiter::hit($cleIp, (int) config('kintai.auth.ip_fenetre'));

            // Jamais l'identifiant saisi (il peut contenir un mot de passe) : le compte visé, s'il existe, suffit.
            app(Journal::class)->enregistrer(Actions::CONNEXION_ECHEC, null, User::query()->where($credentials)->first());

            throw ValidationException::withMessages([
                'identifiant' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($cle);
        session()->regenerate();
        $utilisateur = Auth::user();
        app(Journal::class)->enregistrer(Actions::CONNEXION, $utilisateur instanceof User ? $utilisateur : null);

        $this->redirectIntended('/', navigate: false);
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['identifiant' => __('auth.attr.identifiant'), 'password' => __('auth.attr.password')];
    }

    public function render(): View
    {
        return view('livewire.auth.login')->layout('layouts.app', ['titre' => __('auth.login_title')]);
    }

    /** Clé du plafond par IP : organisation + IP, sans l'identifiant. */
    private function cleLimitationIp(): string
    {
        return 'ip|'.(string) tenant()?->getTenantKey().'|'.request()->ip();
    }

    /** Clé de limitation : organisation + identifiant + IP (préfixe d'organisation en plus de l'isolation du cache). */
    private function cleLimitation(): string
    {
        $organisation = (string) tenant()?->getTenantKey();

        return Str::transliterate(Str::lower($organisation.'|'.trim($this->identifiant).'|'.request()->ip()));
    }
}
