<?php

declare(strict_types=1);

namespace App\Livewire\Availabilities;

use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Availability;
use App\Models\Store;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * « Mes disponibilités » : chacun ne voit et ne modifie que les siennes. Aucun identifiant d'utilisateur
 * n'est porté par le composant : l'utilisateur est toujours celui de la session.
 */
class Edit extends Component
{
    use AutorisePermissions;

    public string $store_id = '';

    /** @var array<int, array{disponible: bool, heure_debut: string, heure_fin: string}> Jour de semaine (1 à 7) => saisie. */
    public array $jours = [];

    public function mount(): void
    {
        $this->utilisateur();
        $ids = $this->mesMagasins()->modelKeys();
        $this->store_id = isset($ids[0]) ? (string) $ids[0] : '';
        $this->charger();
    }

    public function updatedStoreId(): void
    {
        $this->charger();
    }

    public function enregistrer(): void
    {
        $moi = $this->utilisateur();
        $ids = $this->mesMagasins()->modelKeys();

        $this->validate([
            'store_id' => ['required', 'string', Rule::in($ids)],
            'jours' => ['array'],
            'jours.*.disponible' => ['boolean'],
            'jours.*.heure_debut' => ['nullable', 'date_format:H:i'],
            'jours.*.heure_fin' => ['nullable', 'date_format:H:i'],
        ]);

        foreach (range(1, 7) as $jour) {
            $saisie = $this->jours[$jour] ?? ['disponible' => true, 'heure_debut' => '', 'heure_fin' => ''];
            $disponible = (bool) $saisie['disponible'];
            // Indisponible = toute la journée : les heures n'ont alors pas de sens.
            $debut = $disponible && $saisie['heure_debut'] !== '' ? $saisie['heure_debut'] : null;
            $fin = $disponible && $saisie['heure_fin'] !== '' ? $saisie['heure_fin'] : null;

            $cle = ['user_id' => $moi->id, 'store_id' => (int) $this->store_id, 'jour_semaine' => $jour];
            $existante = Availability::query()->where($cle)->first();

            // Pas de ligne pour un jour laissé par défaut (disponible, sans heures) : rien n'est déclaré.
            if ($existante === null && $disponible && $debut === null && $fin === null) {
                continue;
            }

            Availability::query()->updateOrCreate($cle, ['disponible' => $disponible, 'heure_debut' => $debut, 'heure_fin' => $fin]);
        }

        session()->flash('statut', __('availabilities.saved'));
    }

    private function charger(): void
    {
        $this->jours = [];

        foreach (range(1, 7) as $jour) {
            $this->jours[$jour] = ['disponible' => true, 'heure_debut' => '', 'heure_fin' => ''];
        }

        if ($this->store_id === '') {
            return;
        }

        $lignes = Availability::query()
            ->where('user_id', $this->utilisateur()->id)
            ->where('store_id', (int) $this->store_id)
            ->get();

        foreach ($lignes as $ligne) {
            $this->jours[$ligne->jour_semaine] = [
                'disponible' => $ligne->disponible,
                'heure_debut' => (string) $ligne->heure_debut,
                'heure_fin' => (string) $ligne->heure_fin,
            ];
        }
    }

    /**
     * Magasins auxquels l'utilisateur de la session est affecté.
     *
     * @return Collection<int, Store>
     */
    private function mesMagasins(): Collection
    {
        return $this->utilisateur()->stores()->orderBy('nom')->get();
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'store_id' => __('availabilities.store'),
            'jours.*.heure_debut' => __('shift_types.start_time'),
            'jours.*.heure_fin' => __('shift_types.end_time'),
        ];
    }

    public function render(): View
    {
        return view('livewire.availabilities.edit', ['magasins' => $this->mesMagasins()])
            ->layout('layouts.app', ['titre' => __('availabilities.title')]);
    }
}
