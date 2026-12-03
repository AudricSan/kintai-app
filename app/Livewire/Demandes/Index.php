<?php

declare(strict_types=1);

namespace App\Livewire\Demandes;

use App\Demandes\MoteurDemandes;
use App\Demandes\TypesDeDemande;
use App\Livewire\Concerns\AutorisePermissions;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** « Mes demandes » : uniquement celles de l'utilisateur de la session, aucun identifiant n'est porté par le composant. */
class Index extends Component
{
    use AutorisePermissions;

    public function render(MoteurDemandes $moteur, TypesDeDemande $types): View
    {
        $acteur = $this->utilisateur();

        return view('livewire.demandes.index', [
            'demandes' => $moteur->mesDemandes($acteur)->with('store')->limit(100)->get(),
            'types' => $types->actifs(),
            'peutDeposer' => $moteur->typesDepotables($acteur) !== [],
        ])->layout('layouts.app', ['titre' => __('requests.my_title')]);
    }
}
