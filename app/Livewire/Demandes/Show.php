<?php

declare(strict_types=1);

namespace App\Livewire\Demandes;

use App\Demandes\MoteurDemandes;
use App\Demandes\TransitionInvalide;
use App\Demandes\TypesDeDemande;
use App\Livewire\Concerns\AutorisePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Page d'une demande : détail, historique et actions. Visible du demandeur et des approbateurs du type sur le
 * magasin (sinon 404). L'identifiant du composant ne prouve rien : chaque rendu et chaque action rechargent la
 * demande et revérifient les droits dans le moteur.
 */
class Show extends Component
{
    use AutorisePermissions;

    #[Locked]
    public int $demandeId = 0;

    public string $commentaire = '';

    public function mount(MoteurDemandes $moteur, int $id): void
    {
        $moteur->voir($this->utilisateur(), $id);
        $this->demandeId = $id;
    }

    public function soumettre(MoteurDemandes $moteur): void
    {
        $this->agir(fn () => $moteur->soumettre($this->utilisateur(), $this->demandeId));
    }

    public function annuler(MoteurDemandes $moteur): void
    {
        $this->agir(fn () => $moteur->annuler($this->utilisateur(), $this->demandeId, $this->commentaire));
    }

    public function approuver(MoteurDemandes $moteur): void
    {
        $this->agir(fn () => $moteur->approuver($this->utilisateur(), $this->demandeId, $this->commentaire));
    }

    public function refuser(MoteurDemandes $moteur): void
    {
        $this->agir(fn () => $moteur->refuser($this->utilisateur(), $this->demandeId, $this->commentaire));
    }

    /** @param  callable(): mixed  $action */
    private function agir(callable $action): void
    {
        try {
            $action();
            $this->commentaire = '';
        } catch (AuthorizationException) {
            abort(403);
        } catch (TransitionInvalide $e) {
            $this->addError('action', $e->getMessage());
        }
    }

    public function render(MoteurDemandes $moteur, TypesDeDemande $types): View
    {
        $acteur = $this->utilisateur();
        $demande = $moteur->voir($acteur, $this->demandeId);
        $type = $types->trouver($demande->type);

        abort_if($type === null, 404);

        return view('livewire.demandes.show', [
            'demande' => $demande->load(['demandeur', 'store', 'evenements.acteur']),
            'type' => $type,
            'actions' => $moteur->actions($acteur, $demande),
        ])->layout('layouts.app', ['titre' => __('requests.detail_title')]);
    }
}
