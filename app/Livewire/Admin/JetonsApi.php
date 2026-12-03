<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Api\JetonsApi as ServiceJetons;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\ApiToken;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Écran « Jetons d'API » (rôle global avec `admin.api`) : créer un jeton pour soi, lister ceux de toute l'organisation,
 * les révoquer. Le jeton en clair n'est montré qu'une fois ; il est effacé dès l'action suivante (il transite dans
 * l'état du composant, jamais en base). Chaque action revérifie les droits : un endpoint Livewire ne rejoue pas la route.
 */
class JetonsApi extends Component
{
    use AutorisePermissions;

    private const MAX_PAR_UTILISATEUR = 20;

    public string $nom = '';

    public bool $lectureSeule = true;

    public string $expire = '';

    /** Jeton en clair, affiché une seule fois ; verrouillé (jamais modifiable depuis le navigateur). */
    #[Locked]
    public string $jetonClair = '';

    public function mount(): void
    {
        $this->autoriser('admin.api');
    }

    public function creer(ServiceJetons $service): void
    {
        $this->autoriser('admin.api');
        $this->jetonClair = '';

        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:100'],
            'lectureSeule' => ['boolean'],
            'expire' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ]);

        $utilisateur = $this->utilisateur();

        if (ApiToken::query()->where('user_id', $utilisateur->id)->count() >= self::MAX_PAR_UTILISATEUR) {
            $this->addError('nom', __('api.error_too_many'));

            return;
        }

        $expireLe = $donnees['expire'] === null || $donnees['expire'] === '' ? null : CarbonImmutable::parse($donnees['expire'])->endOfDay();
        $this->jetonClair = $service->creer($utilisateur, trim($donnees['nom']), (bool) $donnees['lectureSeule'], $expireLe)['clair'];
        $this->reset('nom', 'expire');
        $this->lectureSeule = true;
    }

    public function revoquer(int $id): void
    {
        $this->autoriser('admin.api');
        $this->jetonClair = '';

        // Recherche dans la base de l'organisation courante : un identifiant d'une autre organisation n'existe pas ici.
        ApiToken::query()->findOrFail($id)->delete();
    }

    public function masquer(): void
    {
        $this->autoriser('admin.api');
        $this->jetonClair = '';
    }

    public function render(): View
    {
        $this->autoriser('admin.api');

        return view('livewire.admin.jetons-api', [
            'jetons' => ApiToken::query()->with('utilisateur:id,nom')->orderByDesc('id')->get(),
        ])->layout('layouts.app', ['titre' => __('api.title')]);
    }
}
