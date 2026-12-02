<?php

declare(strict_types=1);

namespace App\Livewire\Shifts;

use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\AvailabilityChecker;
use App\Services\Shifts\ShiftWriter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Création et édition d'un shift. Toute écriture passe par ShiftWriter, qui autorise et valide ;
 * le formulaire ne fait que présenter les choix du magasin et demander confirmation d'un avertissement
 * de disponibilité avant d'écrire.
 */
class Form extends Component
{
    use AutorisePermissions;

    /** Identifiant du shift édité : toujours rechargé en base à chaque action. */
    #[Locked]
    public ?int $shiftId = null;

    public string $store_id = '';

    public string $user_id = '';

    public string $shift_type_id = '';

    public string $date = '';

    public string $heure_debut = '09:00';

    public string $heure_fin = '17:00';

    /** Vide = pause par défaut du type. */
    public string $pause_minutes = '';

    public string $notes = '';

    /** Vrai quand des avertissements attendent la confirmation de l'utilisateur. */
    public bool $confirmationRequise = false;

    /** @var list<string> Avertissements déjà traduits. */
    public array $avertissements = [];

    public function mount(?Shift $shift = null): void
    {
        if ($shift === null || ! $shift->exists) {
            $this->autoriserQuelquePart('shifts.create');
            $this->date = CarbonImmutable::now()->format('Y-m-d');
            $gerables = $this->magasinsGerables('shifts.create');
            $this->store_id = $gerables->count() === 1 ? (string) $gerables->first()?->id : '';

            return;
        }

        $this->autoriser('shifts.update', $shift->store_id);

        $this->shiftId = $shift->id;
        $this->store_id = (string) $shift->store_id;
        $this->user_id = (string) $shift->user_id;
        $this->shift_type_id = $shift->shift_type_id === null ? '' : (string) $shift->shift_type_id;
        $this->date = $shift->date_locale;
        $this->heure_debut = $shift->debutLocal()->format('H:i');
        $this->heure_fin = $shift->finLocal()->format('H:i');
        $this->pause_minutes = (string) $shift->pause_minutes;
        $this->notes = (string) $shift->notes;
    }

    public function updated(string $propriete): void
    {
        // Toute modification annule une confirmation en attente : elle portait sur d'autres valeurs.
        if ($propriete !== 'confirmationRequise') {
            $this->confirmationRequise = false;
            $this->avertissements = [];
        }
    }

    public function updatedStoreId(): void
    {
        // Employé et type appartiennent au magasin précédent : on les efface.
        $this->user_id = '';
        $this->shift_type_id = '';
    }

    public function enregistrer(ShiftWriter $ecrivain, AvailabilityChecker $disponibilites): void
    {
        $this->ecrire($ecrivain, $disponibilites, false);
    }

    /** Enregistre malgré les avertissements montrés. N'a d'effet que s'ils ont été demandés. */
    public function confirmer(ShiftWriter $ecrivain, AvailabilityChecker $disponibilites): void
    {
        if (! $this->confirmationRequise) {
            return;
        }

        $this->ecrire($ecrivain, $disponibilites, true);
    }

    private function ecrire(ShiftWriter $ecrivain, AvailabilityChecker $disponibilites, bool $confirme): void
    {
        $acteur = $this->utilisateur();

        // Réautorisation à chaque action, sur le shift rechargé en base (jamais sur une propriété publique).
        if ($this->shiftId === null) {
            $shift = null;
            $this->autoriser('shifts.create', (int) $this->store_id);
        } else {
            $shift = Shift::query()->findOrFail($this->shiftId);
            $this->autoriser('shifts.update', $shift->store_id);
            $this->autoriser('shifts.update', (int) $this->store_id);
        }

        if (! $confirme) {
            $avertissements = $disponibilites->warnings((int) $this->user_id, (int) $this->store_id, $this->date);

            if ($avertissements !== []) {
                $this->avertissements = array_map(fn (string $cle): string => __($cle), $avertissements);
                $this->confirmationRequise = true;

                return;
            }
        }

        $donnees = [
            'store_id' => (int) $this->store_id,
            'user_id' => (int) $this->user_id,
            'shift_type_id' => $this->shift_type_id === '' ? null : (int) $this->shift_type_id,
            'date' => $this->date,
            'heure_debut' => $this->heure_debut,
            'heure_fin' => $this->heure_fin,
            'pause_minutes' => $this->pause_minutes === '' ? null : (int) $this->pause_minutes,
            'notes' => $this->notes,
        ];

        try {
            // Les ValidationException (chevauchement, type, employé…) sont affichées par Livewire sur le formulaire.
            $shift === null ? $ecrivain->create($acteur, $donnees, $confirme) : $ecrivain->update($acteur, $shift, $donnees, $confirme);
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->redirectRoute('shifts.index', navigate: false);
    }

    /**
     * Magasins où l'acteur détient la permission.
     *
     * @return Collection<int, Store>
     */
    private function magasinsGerables(string $cle): Collection
    {
        $perimetre = Permissions::storeIdsFor($this->utilisateur(), $cle);

        return Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();
    }

    public function render(): View
    {
        $cle = $this->shiftId === null ? 'shifts.create' : 'shifts.update';
        $gerables = $this->magasinsGerables($cle);
        $store = $gerables->firstWhere('id', (int) $this->store_id);

        // Employés et types ne sont listés que pour un magasin du périmètre de l'acteur.
        $employes = $store === null ? collect() : User::query()
            ->actifs()
            ->whereIn('id', DB::table('store_user')->where('store_id', $store->id)->where('actif', true)->select('user_id'))
            ->orderBy('nom')
            ->get();
        $types = $store === null ? collect() : ShiftType::query()->visiblesPour($store->id)->orderBy('ordre')->orderBy('nom')->get();

        return view('livewire.shifts.form', ['gerables' => $gerables, 'employes' => $employes, 'types' => $types])
            ->layout('layouts.app', ['titre' => $this->shiftId === null ? __('shifts.create_title') : __('shifts.edit_title')]);
    }
}
