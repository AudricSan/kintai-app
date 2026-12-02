<?php

declare(strict_types=1);

namespace App\Livewire\Stores;

use App\Models\Store;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Liste des magasins, avec recherche instantanée (sans bouton « Filtrer »). */
class Index extends Component
{
    public string $recherche = '';

    public function supprimer(int $id): void
    {
        // Recharge par identifiant dans la base de l'organisation courante.
        $store = Store::query()->findOrFail($id);

        if ($store->aDesShiftsFuturs()) {
            $this->addError('suppression', __('stores.error_has_future_shifts'));

            return;
        }

        $store->delete();
    }

    public function render(): View
    {
        $recherche = trim($this->recherche);

        $stores = Store::query()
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
