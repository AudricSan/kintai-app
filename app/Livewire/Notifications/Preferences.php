<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Livewire\Concerns\AutorisePermissions;
use App\Notifications\Preferences as ServicePreferences;
use App\Notifications\TypeNotification;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Préférences de notification de l'utilisateur de la session (aucun identifiant d'utilisateur dans le composant). */
class Preferences extends Component
{
    use AutorisePermissions;

    /** @var array<string, array{in_app: bool, email: bool}> */
    public array $prefs = [];

    public function mount(ServicePreferences $service): void
    {
        $this->prefs = $service->toutes($this->utilisateur());
    }

    public function enregistrer(ServicePreferences $service): void
    {
        $this->validate([
            'prefs' => ['array'],
            'prefs.*.in_app' => ['boolean'],
            'prefs.*.email' => ['boolean'],
        ]);

        $service->enregistrer($this->utilisateur(), $this->prefs);
        session()->flash('statut', __('notifications.saved'));
    }

    public function render(): View
    {
        return view('livewire.notifications.preferences', ['types' => TypeNotification::cases()])
            ->layout('layouts.app', ['titre' => __('notifications.preferences_title')]);
    }
}
