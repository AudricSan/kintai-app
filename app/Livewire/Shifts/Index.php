<?php

declare(strict_types=1);

namespace App\Livewire\Shifts;

use App\Auth\Permissions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\ShiftWriter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Liste d'une semaine de shifts pour un magasin (ce n'est pas la grille). Filtres appliqués instantanément :
 * magasin, semaine (n'importe quel jour de la semaine voulue) et employé.
 */
class Index extends Component
{
    use AutorisePermissions;

    public string $magasin = '';

    public string $semaine = '';

    public string $employe = '';

    public function mount(): void
    {
        $this->autoriserQuelquePart('shifts.view');
        $this->semaine = CarbonImmutable::now()->format('Y-m-d');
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
        $employes = collect();
        $debut = $fin = null;

        if ($store !== null) {
            [$debut, $fin] = $this->bornesDeSemaine($store);

            $employes = User::query()
                ->whereIn('id', DB::table('store_user')->where('store_id', $store->id)->select('user_id'))
                ->orderBy('nom')
                ->get();

            $shifts = Shift::query()
                ->with(['employe', 'type', 'store'])
                ->where('store_id', $store->id)
                ->whereBetween('date_locale', [$debut->format('Y-m-d'), $fin->format('Y-m-d')])
                ->when((int) $this->employe > 0, fn ($q) => $q->where('user_id', (int) $this->employe))
                ->ordonnes()
                ->get();
        }

        return view('livewire.shifts.index', [
            'magasins' => $magasins,
            'store' => $store,
            'employes' => $employes,
            'shifts' => $shifts,
            'debut' => $debut,
            'fin' => $fin,
            'peutCreer' => Permissions::allowsAnywhere($acteur, 'shifts.create'),
            'peutModifier' => $store !== null && Permissions::allows($acteur, 'shifts.update', $store->id),
            'peutSupprimer' => $store !== null && Permissions::allows($acteur, 'shifts.delete', $store->id),
        ])->layout('layouts.app', ['titre' => __('shifts.title')]);
    }

    /**
     * Premier et dernier jour de la semaine contenant le jour choisi, selon le premier jour du magasin.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function bornesDeSemaine(Store $store): array
    {
        // hasFormat vérifie aussi l'aller-retour : « 2027-02-30 » est refusé.
        $jour = CarbonImmutable::hasFormat($this->semaine, 'Y-m-d')
            ? CarbonImmutable::parse($this->semaine)->startOfDay()
            : CarbonImmutable::now($store->fuseau)->startOfDay();

        $ecart = ($jour->isoWeekday() - $store->semaine_debut + 7) % 7;
        $debut = $jour->subDays($ecart);

        return [$debut, $debut->addDays(6)];
    }
}
