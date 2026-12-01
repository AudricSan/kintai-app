<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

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

        if (RateLimiter::tooManyAttempts($cle, self::MAX_TENTATIVES)) {
            throw ValidationException::withMessages([
                'identifiant' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($cle)]),
            ]);
        }

        $identifiant = trim($this->identifiant);
        $credentials = str_contains($identifiant, '@')
            ? ['email' => strtolower($identifiant)]
            : ['code_employe' => $identifiant];

        if (! Auth::attempt($credentials + ['password' => $this->password], $this->remember)) {
            RateLimiter::hit($cle, self::DUREE_BLOCAGE);

            throw ValidationException::withMessages([
                'identifiant' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($cle);
        session()->regenerate();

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

    /** Clé de limitation : organisation + identifiant + IP (le cache n'est pas isolé par tenant). */
    private function cleLimitation(): string
    {
        $organisation = (string) tenant()?->getTenantKey();

        return Str::transliterate(Str::lower($organisation.'|'.trim($this->identifiant).'|'.request()->ip()));
    }
}
