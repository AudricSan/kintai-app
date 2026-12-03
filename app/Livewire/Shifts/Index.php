<?php

declare(strict_types=1);

namespace App\Livewire\Shifts;

use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\CoutShift;
use App\Services\Shifts\SemaineMagasin;
use App\Services\Shifts\ShiftWriter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Liste d'une semaine de shifts pour un magasin (ce n'est pas la grille). Filtres appliqués instantanément :
 * magasin, semaine (n'importe quel jour de la semaine voulue), employé et type.
 */
class Index extends Component
{
    use AutorisePermissions;

    public string $magasin = '';

    public string $semaine = '';

    public string $employe = '';

    public string $type = '';

    public function mount(): void
    {
        $this->autoriserQuelquePart('shifts.view');
        $this->semaine = CarbonImmutable::now()->format('Y-m-d');
    }

    public function updatedMagasin(): void
    {
        // Employé et type appartiennent au magasin précédent.
        $this->employe = '';
        $this->type = '';
    }

    public function supprimer(int $id, ShiftWriter $ecrivain): void
    {
        // Recharge par identifiant ; le writer autorise sur le magasin du shift tel qu'en base.
        $shift = Shift::query()->findOrFail($id);

        try {
            $ecrivain->delete($this->utilisateur(), $shift);
        } catch (AuthorizationException) {
            abort(403);
        }
    }

    public function render(): View
    {
        $this->autoriserQuelquePart('shifts.view');

        $acteur = $this->utilisateur();
        $perimetre = Permissions::storeIdsFor($acteur, 'shifts.view');

        $magasins = Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();

        // Un magasin hors périmètre (identifiant forgé) retombe sur le premier magasin permis.
        $store = $magasins->firstWhere('id', (int) $this->magasin) ?? $magasins->first();
        $shifts = collect();
        $types = collect();
        $employes = collect();
        $debut = $fin = null;

        if ($store !== null) {
            [$debut, $fin] = app(SemaineMagasin::class)->bornes($store, $this->semaine);

            $employes = User::query()
                ->whereIn('id', DB::table('store_user')->where('store_id', $store->id)->select('user_id'))
                ->orderBy('nom')
                ->get();

            $types = ShiftType::query()->visiblesPour($store->id)->orderBy('ordre')->orderBy('nom')->get();

            $shifts = Shift::query()
                ->with(['employe', 'type', 'store'])
                ->where('store_id', $store->id)
                ->whereBetween('date_locale', [$debut->format('Y-m-d'), $fin->format('Y-m-d')])
                ->when((int) $this->employe > 0, fn ($q) => $q->where('user_id', (int) $this->employe))
                ->when((int) $this->type > 0, fn ($q) => $q->where('shift_type_id', (int) $this->type))
                ->ordonnes()
                ->get();
        }

        // Coûts : seulement avec `salaries.view` sur CE magasin ; sinon rien n'est calculé ni envoyé à la vue.
        $couts = null;
        if ($store !== null && Permissions::allows($acteur, 'salaries.view', $store->id)) {
            $service = app(CoutShift::class);
            $couts = $service->resume($shifts) + ['service' => $service];
        }

        return view('livewire.shifts.index', [
            'couts' => $couts,
            'magasins' => $magasins,
            'store' => $store,
            'employes' => $employes,
            'types' => $types,
            'shifts' => $shifts,
            'debut' => $debut,
            'fin' => $fin,
            'peutCreer' => Permissions::allowsAnywhere($acteur, 'shifts.create'),
            'peutImporter' => Permissions::allowsAnywhere($acteur, 'shifts.import'),
            'peutModifier' => $store !== null && Permissions::allows($acteur, 'shifts.update', $store->id),
            'peutSupprimer' => $store !== null && Permissions::allows($acteur, 'shifts.delete', $store->id),
        ])->layout('layouts.app', ['titre' => __('shifts.title')]);
    }
}
