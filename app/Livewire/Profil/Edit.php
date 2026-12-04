<?php

declare(strict_types=1);

namespace App\Livewire\Profil;

use App\Http\Middleware\SetLocale;
use App\Livewire\Concerns\AutorisePermissions;
use App\Livewire\Concerns\GereAvatar;
use App\Models\User;
use App\Plugins\BundleSurface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View as Vues;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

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
        $user = $this->utilisateurAvatar();

        return view('livewire.profil.edit', ['user' => $user, 'langues' => SetLocale::supported(), 'sectionsBundles' => $this->sectionsBundles($user)])
            ->layout('layouts.app', ['titre' => __('profile.title')]);
    }

    /**
     * Sections de profil des bundles actifs de l'organisation (déjà filtrées par permission). Chaque vue reçoit
     * uniquement `$user` (l'utilisateur de la session) ; une section en erreur est ignorée sans casser la page.
     *
     * @return list<HtmlString>
     */
    private function sectionsBundles(User $user): array
    {
        $html = [];

        foreach (app(BundleSurface::class)->sectionsProfilPour($user) as $section) {
            try {
                $html[] = new HtmlString(Vues::make($section['vue'], ['user' => $user])->render());
            } catch (Throwable $e) {
                Log::warning("Section de profil {$section['cle']} du bundle {$section['bundle']} ignorée : {$e->getMessage()}");
            }
        }

        return $html;
    }
}
