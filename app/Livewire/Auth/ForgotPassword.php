<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Livewire\Component;

/** Demande de lien de réinitialisation du mot de passe. */
class ForgotPassword extends Component
{
    public string $email = '';

    public bool $envoye = false;

    public function envoyer(): void
    {
        $this->validate(['email' => ['required', 'email']]);

        // Réponse identique que l'adresse existe ou non : pas d'énumération des comptes.
        Password::sendResetLink(['email' => strtolower(trim($this->email))]);

        $this->envoye = true;
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['email' => __('auth.attr.email')];
    }

    public function render(): View
    {
        return view('livewire.auth.forgot-password')->layout('layouts.app', ['titre' => __('auth.forgot_title')]);
    }
}
