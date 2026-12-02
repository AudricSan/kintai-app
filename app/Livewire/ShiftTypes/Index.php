<?php

declare(strict_types=1);

namespace App\Livewire\ShiftTypes;

use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\ShiftType;
use App\Services\ShiftTypeAccess;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Liste des types de shift proposés dans le périmètre de l'utilisateur. */
class Index extends Component
{
    use AutorisePermissions;

    public string $recherche = '';

    public function mount(): void
    {
        $this->autoriserQuelquePart('shift_types.view');
    }

    public function render(ShiftTypeAccess $acces): View
    {
        $this->autoriserQuelquePart('shift_types.view');

        $acteur = $this->utilisateur();
        $perimetre = Permissions::storeIdsFor($acteur, 'shift_types.view');
        $recherche = trim($this->recherche);

        $types = ShiftType::query()
            ->with('magasins')
            ->when($perimetre !== null, fn ($q) => $q->whereHas('magasins', fn ($q) => $q->whereIn('stores.id', $perimetre)))
            ->when($recherche !== '', function ($q) use ($recherche): void {
                $motif = '%'.addcslashes($recherche, '%_\\').'%';
                $q->where(fn ($q) => $q->where('nom', 'like', $motif)->orWhere('code', 'like', $motif));
            })
            ->orderBy('ordre')
            ->orderBy('nom')
            ->get();

        return view('livewire.shift-types.index', [
            'types' => $types,
            'modifiables' => $types->filter(fn (ShiftType $type): bool => $acces->peutGerer($acteur, $type))->pluck('id')->all(),
            'peutCreer' => Permissions::allowsAnywhere($acteur, 'shift_types.manage'),
        ])->layout('layouts.app', ['titre' => __('shift_types.title')]);
    }
}
