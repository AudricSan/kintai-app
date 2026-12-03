<?php

declare(strict_types=1);

namespace App\Livewire\Stores;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Store;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Liste des magasins visibles par l'utilisateur, avec recherche instantanée (sans bouton « Filtrer »). */
class Index extends Component
{
    use AutorisePermissions;

    public string $recherche = '';

    public function mount(): void
    {
        $this->autoriserQuelquePart('stores.view');
    }

    public function supprimer(int $id): void
    {
        // Recharge par identifiant dans la base de l'organisation courante, puis autorise sur ce magasin.
        $store = Store::query()->findOrFail($id);
        $this->autoriser('stores.delete', $store->id);

        if ($store->aDesShiftsFuturs()) {
            $this->addError('suppression', __('stores.error_has_future_shifts'));

            return;
        }

        $store->delete();
        app(Journal::class)->enregistrer(Actions::MAGASIN_SUPPRIME, $this->utilisateur(), $store, $store->id, ['code' => $store->code]);
    }

    public function render(): View
    {
        $this->autoriserQuelquePart('stores.view');

        $perimetre = Permissions::storeIdsFor($this->utilisateur(), 'stores.view');
        $recherche = trim($this->recherche);

        $stores = Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->when($recherche !== '', function ($q) use ($recherche): void {
                $motif = '%'.addcslashes($recherche, '%_\\').'%';
                $q->where(fn ($q) => $q->where('nom', 'like', $motif)->orWhere('code', 'like', $motif));
            })
            ->orderBy('nom')
            ->get();

        return view('livewire.stores.index', ['stores' => $stores])
            ->layout('layouts.app', ['titre' => __('stores.title')]);
    }
}
