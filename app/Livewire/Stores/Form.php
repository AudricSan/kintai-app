<?php

declare(strict_types=1);

namespace App\Livewire\Stores;

use App\Models\Store;
use App\Rules\FuseauHoraire;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Création et édition d'un magasin. */
class Form extends Component
{
    /** Identifiant du magasin édité : toujours rechargé en base à l'enregistrement. */
    #[Locked]
    public ?int $storeId = null;

    public string $nom = '';

    public string $code = '';

    public string $fuseau = '';

    public string $devise = 'EUR';

    public int $semaine_debut = 1;

    public bool $actif = true;

    public function mount(?Store $store = null): void
    {
        if ($store === null || ! $store->exists) {
            $this->fuseau = (string) config('app.timezone');

            return;
        }

        $this->storeId = $store->id;
        $this->nom = $store->nom;
        $this->code = $store->code;
        $this->fuseau = $store->fuseau;
        $this->devise = $store->devise;
        $this->semaine_debut = $store->semaine_debut;
        $this->actif = $store->actif;
    }

    public function enregistrer(): void
    {
        $store = $this->storeId === null ? new Store : Store::query()->findOrFail($this->storeId);

        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('stores', 'code')->ignore($store->exists ? $store->id : null)],
            'fuseau' => ['required', 'string', new FuseauHoraire],
            'devise' => ['required', 'string', 'size:3', 'alpha'],
            'semaine_debut' => ['required', 'integer', 'between:1,7'],
            'actif' => ['boolean'],
        ]);

        $donnees['devise'] = strtoupper($donnees['devise']);
        $store->fill($donnees)->save();

        $this->redirectRoute('stores.index', navigate: false);
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'nom' => __('stores.name'),
            'code' => __('stores.code'),
            'fuseau' => __('stores.timezone'),
            'devise' => __('stores.currency'),
            'semaine_debut' => __('stores.week_start'),
        ];
    }

    public function render(): View
    {
        return view('livewire.stores.form')->layout('layouts.app', [
            'titre' => $this->storeId === null ? __('stores.create_title') : __('stores.edit_title'),
        ]);
    }
}
