<?php

declare(strict_types=1);

namespace App\Livewire\Demandes;

use App\Demandes\MoteurDemandes;
use App\Demandes\TransitionInvalide;
use App\Demandes\TypesDeDemande;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Demande;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Kintai\Contract\Demandes\Statut;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Dépôt ou modification d'un brouillon. Le formulaire est fabriqué par le noyau à partir des champs du type ;
 * à chaque action le moteur recharge, revérifie le droit sur le magasin et valide : rien de ce qui est
 * porté par le composant (type, magasin, identifiant) n'est cru.
 */
class Form extends Component
{
    use AutorisePermissions;

    #[Locked]
    public ?int $demandeId = null;

    public string $type = '';

    public string $store_id = '';

    /** @var array<string, string> */
    public array $donnees = [];

    public function mount(MoteurDemandes $moteur, ?int $id = null): void
    {
        $acteur = $this->utilisateur();

        if ($id === null) {
            abort_unless($moteur->typesDepotables($acteur) !== [], 403);
            $this->choisirParDefaut($moteur);

            return;
        }

        $demande = $moteur->voir($acteur, $id);
        abort_unless($demande->user_id === $acteur->id, 404);
        abort_unless(in_array('modifier', $moteur->actions($acteur, $demande), true), 403);

        $this->demandeId = $demande->id;
        $this->type = $demande->type;
        $this->store_id = (string) $demande->store_id;
        $this->donnees = array_map(fn (mixed $valeur): string => (string) $valeur, $demande->donnees);
    }

    public function updatedType(MoteurDemandes $moteur): void
    {
        // Champs et magasins appartiennent au type précédent.
        $this->donnees = [];
        $this->store_id = '';
        $this->choisirParDefaut($moteur);
    }

    public function enregistrer(MoteurDemandes $moteur): void
    {
        $this->ecrire($moteur, soumettre: false);
    }

    public function soumettre(MoteurDemandes $moteur): void
    {
        $this->ecrire($moteur, soumettre: true);
    }

    private function ecrire(MoteurDemandes $moteur, bool $soumettre): void
    {
        $acteur = $this->utilisateur();

        try {
            if ($this->demandeId === null) {
                $demande = $moteur->creer($acteur, $this->type, (int) $this->store_id, $this->donnees);
            } else {
                // Recharge : le brouillon est identifié par la base, pas par l'état du composant.
                $demande = Demande::query()->whereKey($this->demandeId)->where('user_id', $acteur->id)->firstOrFail();
                $demande = $moteur->modifier($acteur, $demande->id, (int) $this->store_id, $this->donnees);
            }

            if ($soumettre) {
                $demande = $moteur->soumettre($acteur, $demande->id);
            }
        } catch (AuthorizationException) {
            abort(403);
        } catch (TransitionInvalide $e) {
            $this->addError('action', $e->getMessage());

            return;
        }

        $this->redirectRoute('demandes.show', ['id' => $demande->id], navigate: false);
    }

    /** Un seul type, un seul magasin : on les présélectionne. */
    private function choisirParDefaut(MoteurDemandes $moteur): void
    {
        $depotables = $moteur->typesDepotables($this->utilisateur());

        if ($this->type === '' && count($depotables) === 1) {
            $this->type = (string) array_key_first($depotables);
        }

        $type = $depotables[$this->type] ?? null;

        if ($type !== null && $this->store_id === '') {
            $magasins = $moteur->magasinsPour($this->utilisateur(), $type);
            $this->store_id = $magasins->count() === 1 ? (string) $magasins->first()?->id : '';
        }
    }

    public function render(MoteurDemandes $moteur, TypesDeDemande $types): View
    {
        $acteur = $this->utilisateur();
        $depotables = $moteur->typesDepotables($acteur);

        // Un brouillon n'est modifiable que tant qu'il est un brouillon : sinon l'écran s'efface.
        if ($this->demandeId !== null) {
            $demande = Demande::query()->whereKey($this->demandeId)->where('user_id', $acteur->id)->first();
            abort_unless($demande !== null && $demande->statut === Statut::Brouillon, 404);
            $depotables = array_intersect_key($types->actifs(), [$demande->type => true]);
        }

        $type = $depotables[$this->type] ?? null;

        return view('livewire.demandes.form', [
            'depotables' => $depotables,
            'definition' => $type,
            'magasins' => $type === null ? collect() : $moteur->magasinsPour($acteur, $type),
        ])->layout('layouts.app', ['titre' => $this->demandeId === null ? __('requests.create_title') : __('requests.edit_title')]);
    }
}
