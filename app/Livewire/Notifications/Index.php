<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Livewire\Concerns\AutorisePermissions;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Boîte de notifications de l'utilisateur de la session : toujours lue à travers sa propre relation
 * (`$user->notifications()`), donc l'identifiant d'une notification d'un autre ne la retrouve jamais.
 */
class Index extends Component
{
    use AutorisePermissions;

    public function marquerLue(string $id): void
    {
        $this->utilisateur()->notifications()->whereKey($id)->first()?->markAsRead();
    }

    public function toutMarquerLu(): void
    {
        $this->utilisateur()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        return view('livewire.notifications.index', [
            'notifications' => $this->utilisateur()->notifications()->latest()->limit(50)->get(),
        ])->layout('layouts.app', ['titre' => __('notifications.title')]);
    }
}
