<?php

declare(strict_types=1);

namespace App\Livewire\ShiftTypes;

use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\ShiftType;
use App\Models\Store;
use App\Services\ShiftTypeAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Création et édition d'un type de shift et de ses magasins. */
class Form extends Component
{
    use AutorisePermissions;

    /** Identifiant du type édité : toujours rechargé en base à l'enregistrement. */
    #[Locked]
    public ?int $shiftTypeId = null;

    public string $nom = '';

    public string $code = '';

    public string $heure_debut = '09:00';

    public string $heure_fin = '17:00';

    public int $pause_minutes = 0;

    public string $couleur = '#3366CC';

    public int $ordre = 0;

    public bool $actif = true;

    /** @var list<string> Identifiants des magasins cochés. */
    public array $magasins = [];

    public function mount(ShiftTypeAccess $acces, ?ShiftType $shiftType = null): void
    {
        if ($shiftType === null || ! $shiftType->exists) {
            $this->autoriserQuelquePart('shift_types.manage');

            return;
        }

        $this->autoriserEdition($acces, $shiftType);

        $this->shiftTypeId = $shiftType->id;
        $this->nom = $shiftType->nom;
        $this->code = $shiftType->code;
        $this->heure_debut = $shiftType->heure_debut;
        $this->heure_fin = $shiftType->heure_fin;
        $this->pause_minutes = $shiftType->pause_minutes;
        $this->couleur = $shiftType->couleur;
        $this->ordre = $shiftType->ordre;
        $this->actif = $shiftType->actif;
        $this->magasins = array_map('strval', $shiftType->magasins()->pluck('stores.id')->all());
    }

    public function enregistrer(ShiftTypeAccess $acces): void
    {
        $acteur = $this->utilisateur();

        // Réautorisation à chaque action, sur le type rechargé dans la base de l'organisation.
        if ($this->shiftTypeId === null) {
            $this->autoriserQuelquePart('shift_types.manage');
            $type = new ShiftType;
        } else {
            $type = ShiftType::query()->findOrFail($this->shiftTypeId);
            $this->autoriserEdition($acces, $type);
        }

        $gerables = $this->magasinsGerables();
        $global = Permissions::storeIdsFor($acteur, 'shift_types.manage') === null;

        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('shift_types', 'code')->ignore($type->exists ? $type->id : null)],
            'heure_debut' => ['required', 'date_format:H:i'],
            // Fin avant début = shift de nuit (finit le lendemain) ; fin = début n'a pas de durée.
            'heure_fin' => ['required', 'date_format:H:i', 'different:heure_debut'],
            'pause_minutes' => ['required', 'integer', 'between:0,1440'],
            'couleur' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'ordre' => ['required', 'integer', 'between:0,65535'],
            'actif' => ['boolean'],
            'magasins' => ['array'],
            'magasins.*' => ['string', Rule::in($gerables->modelKeys())],
        ]);

        $choisis = array_values(array_unique(array_map('intval', $donnees['magasins'] ?? [])));

        // Un acteur limité à des magasins garde au moins un de ses magasins : sinon il ne verrait plus le type.
        if (! $global && $choisis === []) {
            $this->addError('magasins', __('shift_types.error_store_required'));

            return;
        }

        DB::transaction(function () use ($type, $donnees, $choisis, $gerables): void {
            $type->fill([
                'nom' => $donnees['nom'],
                'code' => $donnees['code'],
                'heure_debut' => $donnees['heure_debut'],
                'heure_fin' => $donnees['heure_fin'],
                'pause_minutes' => $donnees['pause_minutes'],
                'couleur' => strtoupper($donnees['couleur']),
                'ordre' => $donnees['ordre'],
                'actif' => $donnees['actif'],
            ])->save();

            // On ne touche qu'aux magasins du périmètre de l'acteur : les autres liens restent en place.
            $perimetre = array_map('intval', $gerables->modelKeys());
            $actuels = array_map('intval', $type->magasins()->pluck('stores.id')->all());
            $type->magasins()->attach(array_diff($choisis, $actuels));
            $type->magasins()->detach(array_diff(array_intersect($actuels, $perimetre), $choisis));
        });

        $this->redirectRoute('shift-types.index', navigate: false);
    }

    private function autoriserEdition(ShiftTypeAccess $acces, ShiftType $type): void
    {
        $this->autoriserQuelquePart('shift_types.manage');
        abort_unless($acces->peutGerer($this->utilisateur(), $type), 403);
    }

    /**
     * Magasins que l'acteur peut lier (périmètre de shift_types.manage).
     *
     * @return Collection<int, Store>
     */
    private function magasinsGerables(): Collection
    {
        $perimetre = Permissions::storeIdsFor($this->utilisateur(), 'shift_types.manage');

        return Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'nom' => __('shift_types.name'),
            'code' => __('shift_types.code'),
            'heure_debut' => __('shift_types.start_time'),
            'heure_fin' => __('shift_types.end_time'),
            'pause_minutes' => __('shift_types.break_minutes'),
            'couleur' => __('shift_types.color'),
            'ordre' => __('shift_types.order'),
            'magasins' => __('shift_types.stores'),
            'magasins.*' => __('shift_types.stores'),
        ];
    }

    public function render(): View
    {
        return view('livewire.shift-types.form', ['gerables' => $this->magasinsGerables()])
            ->layout('layouts.app', ['titre' => $this->shiftTypeId === null ? __('shift_types.create_title') : __('shift_types.edit_title')]);
    }
}
