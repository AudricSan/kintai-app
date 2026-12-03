<?php

declare(strict_types=1);

namespace App\Livewire\Users;

use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\UserAccess;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Liste des utilisateurs du périmètre de l'acteur, filtrée instantanément (nom, magasin, rôle). */
class Index extends Component
{
    use AutorisePermissions;

    public string $recherche = '';

    public string $magasin = '';

    public string $role = '';

    public function mount(): void
    {
        $this->autoriserQuelquePart('users.view');
    }

    public function render(UserAccess $acces): View
    {
        $this->autoriserQuelquePart('users.view');

        $acteur = $this->utilisateur();
        $perimetre = Permissions::storeIdsFor($acteur, 'users.view');
        $recherche = trim($this->recherche);

        $magasins = Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();

        // Un identifiant de magasin hors périmètre (forgé) ne filtre rien et n'élargit rien.
        $magasinFiltre = $magasins->firstWhere('id', (int) $this->magasin);

        $users = User::query()
            ->with(['stores', 'roles'])
            ->when($perimetre !== null, fn ($q) => $q->whereHas('stores', fn ($q) => $q->whereIn('stores.id', $perimetre)))
            ->when($magasinFiltre !== null, fn ($q) => $q->whereHas('stores', fn ($q) => $q->where('stores.id', $magasinFiltre?->id)))
            ->when($this->role !== '', fn ($q) => $q->whereHas('roles', fn ($q) => $q->where('roles.id', (int) $this->role)))
            ->when($recherche !== '', function ($q) use ($recherche): void {
                $motif = '%'.addcslashes($recherche, '%_\\').'%';
                $q->where(fn ($q) => $q->where('nom', 'like', $motif)
                    ->orWhere('email', 'like', $motif)
                    ->orWhere('code_employe', 'like', $motif));
            })
            ->orderBy('nom')
            ->limit(200)
            ->get();

        $modifiables = $users
            ->filter(fn (User $user): bool => $acces->peutGerer($acteur, $user, 'users.update'))
            ->pluck('id')
            ->all();

        return view('livewire.users.index', [
            'users' => $users,
            'magasins' => $magasins,
            'roles' => Role::query()->orderBy('nom')->get(),
            'modifiables' => $modifiables,
            'peutCreer' => Permissions::allowsAnywhere($acteur, 'users.create'),
        ])->layout('layouts.app', ['titre' => __('users.title')]);
    }
}
