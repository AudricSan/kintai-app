<?php

declare(strict_types=1);

namespace App\Livewire\Stores;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Store;
use App\Stores\RegleMagasin;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Création et édition d'un magasin. */
class Form extends Component
{
    use AutorisePermissions;

    /** Identifiant du magasin édité : toujours rechargé en base à l'enregistrement. */
    #[Locked]
    public ?int $storeId = null;

    public string $nom = '';

    public string $code = '';

    public string $fuseau = '';

    public string $devise = 'JPY';

    public int $semaine_debut = 1;

    public bool $actif = true;

    public function mount(?Store $store = null): void
    {
        if ($store === null || ! $store->exists) {
            $this->autoriser('stores.create');
            $this->fuseau = (string) config('app.timezone');

            return;
        }

        $this->autoriser('stores.update', $store->id);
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
        // Réautorisation à chaque action, sur l'enregistrement rechargé en base.
        if ($this->storeId === null) {
            $this->autoriser('stores.create');
            $store = new Store;
        } else {
            $store = Store::query()->findOrFail($this->storeId);
            $this->autoriser('stores.update', $store->id);
        }

        $donnees = $this->validate([
            ...RegleMagasin::regles($store->exists ? $store->id : null, $store->exists ? $store->devise : null),
            'semaine_debut' => ['required', 'integer', 'between:1,7'],
            'actif' => ['boolean'],
        ]);

        $creation = ! $store->exists;

        if (($quota = RegleMagasin::enregistrer($store, $donnees)) !== null) {
            $this->addError('quota', $quota);

            return;
        }

        $champs = array_values(array_diff(array_keys($store->getChanges()), ['updated_at']));

        if ($creation) {
            app(Journal::class)->enregistrer(Actions::MAGASIN_CREE, $this->utilisateur(), $store, $store->id);
        } elseif ($champs !== []) {
            app(Journal::class)->enregistrer(Actions::MAGASIN_MODIFIE, $this->utilisateur(), $store, $store->id, ['champs' => $champs]);
        }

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
