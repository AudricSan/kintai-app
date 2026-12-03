<?php

declare(strict_types=1);

namespace App\Livewire\Roles;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\PermissionCatalog;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Création et édition d'un rôle : un nom et des clés du catalogue. */
class Form extends Component
{
    use AutorisePermissions;

    /** Identifiant du rôle édité : toujours rechargé en base à l'enregistrement. */
    #[Locked]
    public ?int $roleId = null;

    public string $nom = '';

    public string $slug = '';

    /** @var list<string> */
    public array $permissions = [];

    public function mount(?Role $role = null): void
    {
        $this->autoriser('roles.manage');

        if ($role === null || ! $role->exists) {
            return;
        }

        $this->roleId = $role->id;
        $this->nom = $role->nom;
        $this->slug = $role->slug;
        $this->permissions = $role->permissions();
    }

    public function enregistrer(): void
    {
        $this->autoriser('roles.manage');

        $role = $this->roleId === null ? new Role : Role::query()->findOrFail($this->roleId);

        // Un rôle système (owner) ne se modifie pas : il garantit qu'il reste un accès complet.
        if ($role->systeme) {
            $this->addError('nom', __('roles.error_system_role'));

            return;
        }

        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/', Rule::unique('roles', 'slug')->ignore($role->exists ? $role->id : null)],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::all())],
        ]);

        $creation = ! $role->exists;
        $avant = $creation ? [] : $role->permissions();

        $role->fill(['nom' => $donnees['nom'], 'slug' => $donnees['slug']])->save();
        $champs = array_values(array_diff(array_keys($role->getChanges()), ['updated_at']));
        $role->definirPermissions(array_values($donnees['permissions'] ?? []));

        $ajoutees = array_values(array_diff($role->permissions(), $avant));
        $retirees = array_values(array_diff($avant, $role->permissions()));

        if ($creation || $champs !== [] || $ajoutees !== [] || $retirees !== []) {
            // Clés de permission du catalogue (pas des données personnelles) : l'ajout et le retrait suffisent à l'audit.
            app(Journal::class)->enregistrer(
                $creation ? Actions::ROLE_CREE : Actions::ROLE_MODIFIE,
                $this->utilisateur(),
                $role,
                null,
                ['slug' => $role->slug, 'ajoutees' => $ajoutees, 'retirees' => $retirees],
            );
        }

        $this->redirectRoute('roles.index', navigate: false);
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'nom' => __('roles.name'),
            'slug' => __('roles.slug'),
            'permissions' => __('roles.permissions'),
            'permissions.*' => __('roles.permissions'),
        ];
    }

    public function render(): View
    {
        return view('livewire.roles.form', ['categories' => PermissionCatalog::categories()])
            ->layout('layouts.app', ['titre' => $this->roleId === null ? __('roles.create_title') : __('roles.edit_title')]);
    }
}
