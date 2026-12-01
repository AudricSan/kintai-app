<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Définition d'un nouveau mot de passe à partir du lien reçu par e-mail. */
class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function reinitialiser(): void
    {
        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string', PasswordRule::defaults(), 'confirmed'],
        ]);

        $statut = Password::reset(
            [
                'email' => strtolower(trim($this->email)),
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
            },
        );

        if ($statut !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($statut)]);
        }

        session()->flash('statut', __('auth.reset_done'));

        $this->redirect(route('login'), navigate: false);
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['email' => __('auth.attr.email'), 'password' => __('auth.attr.password')];
    }

    public function render(): View
    {
        return view('livewire.auth.reset-password')->layout('layouts.app', ['titre' => __('auth.reset_title')]);
    }
}
