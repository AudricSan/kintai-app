<?php

declare(strict_types=1);

namespace App\Livewire\Roles;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** Liste des rôles de l'organisation. */
class Index extends Component
{
    use AutorisePermissions;

    public function mount(): void
    {
        $this->autoriser('roles.manage');
    }

    public function supprimer(int $id): void
    {
        $this->autoriser('roles.manage');

        // Rechargé par identifiant dans la base de l'organisation courante.
        $role = Role::query()->findOrFail($id);

        if ($role->systeme) {
            $this->addError('suppression', __('roles.error_system_role'));

            return;
        }

        DB::transaction(function () use ($role): void {
            // Suppression explicite : SQLite n'applique pas toujours les cascades.
            DB::table('role_assignments')->where('role_id', $role->id)->delete();
            DB::table('role_permissions')->where('role_id', $role->id)->delete();
            $role->delete();
        });

        Permissions::flush();
        app(Journal::class)->enregistrer(Actions::ROLE_SUPPRIME, $this->utilisateur(), $role, null, ['slug' => $role->slug]);
    }

    public function render(): View
    {
        $this->autoriser('roles.manage');

        return view('livewire.roles.index', ['roles' => Role::query()->orderBy('nom')->get()])
            ->layout('layouts.app', ['titre' => __('roles.title')]);
    }
}
