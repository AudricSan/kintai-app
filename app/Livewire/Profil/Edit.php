<?php

declare(strict_types=1);

namespace App\Livewire\Profil;

use App\Http\Middleware\SetLocale;
use App\Livewire\Concerns\AutorisePermissions;
use App\Livewire\Concerns\GereAvatar;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Profil de l'utilisateur de la session (aucun identifiant d'utilisateur dans le composant) : nom d'affichage,
 * langue et avatar. E-mail et code employé restent gérés par les managers ; le thème est un choix du navigateur
 * (bouton de l'en-tête).
 */
class Edit extends Component
{
    use AutorisePermissions;
    use GereAvatar;

    public string $nom = '';

    /** Code de langue, '' = langue par défaut. */
    public string $locale = '';

    public function mount(): void
    {
        $user = $this->utilisateur();
        $this->nom = $user->nom;
        $this->locale = (string) $user->locale;
    }

    protected function utilisateurAvatar(): User
    {
        // Toujours la session : on ne peut changer que son propre avatar ici.
        return User::query()->findOrFail($this->utilisateur()->id);
    }

    public function enregistrer(): void
    {
        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'locale' => ['nullable', 'string', Rule::in(array_keys(SetLocale::supported()))],
        ], [], ['nom' => __('users.name'), 'locale' => __('ui.language')]);

        $user = $this->utilisateurAvatar();
        $user->forceFill(['nom' => trim($donnees['nom']), 'locale' => $donnees['locale'] === '' ? null : $donnees['locale']])->save();

        if ($user->locale !== null) {
            session()->put('locale', $user->locale);
            app()->setLocale($user->locale);
        }

        session()->flash('statut', __('profile.saved'));
    }

    public function render(): View
    {
        return view('livewire.profil.edit', ['user' => $this->utilisateurAvatar(), 'langues' => SetLocale::supported()])
            ->layout('layouts.app', ['titre' => __('profile.title')]);
    }
}
