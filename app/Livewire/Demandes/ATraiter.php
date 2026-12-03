<?php

declare(strict_types=1);

namespace App\Livewire\Demandes;

use App\Demandes\MoteurDemandes;
use App\Demandes\TypesDeDemande;
use App\Livewire\Concerns\AutorisePermissions;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * « À traiter » : demandes en attente dans le périmètre de l'utilisateur (permission d'approbation du type sur le
 * magasin), jamais les siennes. La décision se prend sur la page de la demande, qui réautorise.
 */
class ATraiter extends Component
{
    use AutorisePermissions;

    public function render(MoteurDemandes $moteur, TypesDeDemande $types): View
    {
        $acteur = $this->utilisateur();

        abort_unless($moteur->peutTraiterQuelqueChose($acteur), 403);

        return view('livewire.demandes.a-traiter', [
            'demandes' => $moteur->aTraiter($acteur)->with(['demandeur', 'store'])->limit(100)->get(),
            'types' => $types->actifs(),
        ])->layout('layouts.app', ['titre' => __('requests.pending_title')]);
    }
}
