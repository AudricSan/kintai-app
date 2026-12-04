<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\Paginateur;
use App\Auth\Permissions;
use App\Models\Shift;
use App\Services\Shifts\CoutsVisibles;
use App\Services\Shifts\ShiftPresenter;
use App\Services\Shifts\ShiftWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shifts. Lecture : magasins où l'utilisateur du jeton détient `shifts.view`. Écriture : uniquement par
 * ShiftWriter (autorisation par magasin, validation, chevauchements) ; la réponse porte les avertissements
 * de disponibilité, qui ne bloquent jamais.
 */
final class ShiftsController extends ApiController
{
    public function __construct(private readonly ShiftPresenter $presentateur, private readonly CoutsVisibles $couts) {}

    public function index(Request $request): JsonResponse
    {
        $acteur = $this->acteur($request);
        $filtres = $request->validate([
            'store_id' => ['sometimes', 'integer'],
            'user_id' => ['sometimes', 'integer'],
            'du' => ['sometimes', 'date_format:Y-m-d'],
            'au' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $perimetre = Permissions::storeIdsFor($acteur, 'shifts.view');

        $requete = Shift::query()->with(['store', 'employe'])
            ->when($perimetre !== null, fn ($q) => $q->whereIn('store_id', $perimetre))
            ->when(isset($filtres['store_id']), fn ($q) => $q->where('store_id', (int) $filtres['store_id']))
            ->when(isset($filtres['user_id']), fn ($q) => $q->where('user_id', (int) $filtres['user_id']))
            ->when(isset($filtres['du']), fn ($q) => $q->where('date_locale', '>=', $filtres['du']))
            ->when(isset($filtres['au']), fn ($q) => $q->where('date_locale', '<=', $filtres['au']))
            ->ordonnes();

        // Coûts de la page en une passe (jamais un calcul par shift) ; absents des magasins sans `salaries.view`.
        $couts = [];

        return Paginateur::repondre(
            $request,
            $requete,
            function (Shift $shift) use ($request, &$couts): array {
                return $this->forme($request, $shift, $couts);
            },
            function ($page) use ($acteur, &$couts): void {
                $couts = $this->couts->pour($acteur, $page);
            },
        );
    }

    /**
     * Totaux de coût d'une fenêtre (`du` et `au` obligatoires, bornes incluses) : `par_devise` (devise du magasin du shift, code => total,
     * par jour, par employé ; jamais d'addition entre devises) et `sans_taux` global.
     * Mêmes filtres que l'index, mais seuls les shifts des magasins où le jeton détient `salaries.view` sont comptés
     * (jamais d'erreur 403 : sans ce droit nulle part, les totaux sont vides). Calcul en une passe, sans pagination.
     */
    public function couts(Request $request): JsonResponse
    {
        $acteur = $this->acteur($request);
        $filtres = $request->validate([
            'store_id' => ['sometimes', 'integer'],
            'user_id' => ['sometimes', 'integer'],
            'du' => ['required', 'date_format:Y-m-d'],
            'au' => ['required', 'date_format:Y-m-d', 'after_or_equal:du'],
        ]);

        $perimetre = Permissions::storeIdsFor($acteur, 'shifts.view');

        $shifts = Shift::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('store_id', $perimetre))
            ->when(isset($filtres['store_id']), fn ($q) => $q->where('store_id', (int) $filtres['store_id']))
            ->when(isset($filtres['user_id']), fn ($q) => $q->where('user_id', (int) $filtres['user_id']))
            ->where('date_locale', '>=', $filtres['du'])
            ->where('date_locale', '<=', $filtres['au'])
            ->get();

        $totaux = CoutsVisibles::totaux($shifts, $this->couts->pour($acteur, $shifts), $filtres['du'], $filtres['au']);

        // Objet JSON même vide (aucun coût visible) : `{}` et non `[]`.
        return response()->json(['data' => ['par_devise' => $totaux['par_devise'] === [] ? (object) [] : $totaux['par_devise'], 'sans_taux' => $totaux['sans_taux']]]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->forme($request, $this->visible($request, $id))]);
    }

    public function store(Request $request, ShiftWriter $ecrivain): JsonResponse
    {
        $acteur = $this->acteur($request);
        $donnees = $request->validate([
            'store_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
            'date' => ['required', 'string'],
            'heure_debut' => ['required', 'string'],
            'heure_fin' => ['required', 'string'],
            'shift_type_id' => ['nullable', 'integer'],
            'pause_minutes' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        // Les avertissements de disponibilité n'empêchent rien : un client API les lit dans la réponse.
        $shift = $ecrivain->create($acteur, $donnees, forcerDisponibilite: false);

        return response()->json(['data' => $this->forme($request, $shift), 'avertissements' => $this->avertissements($ecrivain)], 201);
    }

    /** Édition partielle : le shift est relu en base et seuls les champs envoyés sont écrasés ; le magasin ne change pas. */
    public function update(Request $request, int $id, ShiftWriter $ecrivain): JsonResponse
    {
        $acteur = $this->acteur($request);
        $actuel = $this->visible($request, $id);
        $envoye = $request->validate([
            'user_id' => ['sometimes', 'integer'],
            'date' => ['sometimes', 'string'],
            'heure_debut' => ['sometimes', 'string'],
            'heure_fin' => ['sometimes', 'string'],
            'shift_type_id' => ['nullable', 'integer'],
            'pause_minutes' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $fusion = [
            'store_id' => $actuel->store_id,
            'user_id' => $actuel->user_id,
            'shift_type_id' => $actuel->shift_type_id,
            'date' => $actuel->date_locale,
            'heure_debut' => $actuel->debutLocal()->format('H:i'),
            'heure_fin' => $actuel->finLocal()->format('H:i'),
            'pause_minutes' => $actuel->pause_minutes,
            'notes' => $actuel->notes,
        ];

        foreach ($envoye as $champ => $valeur) {
            $fusion[$champ] = $valeur;
        }

        $shift = $ecrivain->update($acteur, $actuel, $fusion);

        return response()->json(['data' => $this->forme($request, $shift), 'avertissements' => $this->avertissements($ecrivain)]);
    }

    public function destroy(Request $request, int $id, ShiftWriter $ecrivain): JsonResponse
    {
        $ecrivain->delete($this->acteur($request), $this->visible($request, $id));

        return response()->json(null, 204);
    }

    /** Shift existant visible par l'acteur ; sinon 404 (on ne révèle pas l'existence d'un autre magasin). */
    private function visible(Request $request, int $id): Shift
    {
        $shift = Shift::query()->find($id);

        abort_if($shift === null || ! Permissions::allows($this->acteur($request), 'shifts.view', $shift->store_id), 404);

        return $shift;
    }

    /**
     * @param  array<int, array{cout: int|null, ajuste: bool}>|null  $couts  coûts déjà calculés (index) ; null = calcul pour ce seul shift
     * @return array<string, mixed>
     */
    private function forme(Request $request, Shift $shift, ?array $couts = null): array
    {
        $shift->loadMissing(['store', 'employe']);
        $couts ??= $this->couts->pour($this->acteur($request), [$shift]);
        $forme = $this->presentateur->toArray($shift, Permissions::allows($this->acteur($request), 'shifts.update', $shift->store_id));

        // Le coût n'est jamais dans ShiftPresenter (partagé avec les webhooks) : ajouté ici si `salaries.view` sur ce magasin.
        return CoutsVisibles::ajouter($forme, $shift, $couts);
    }

    /** @return list<string> */
    private function avertissements(ShiftWriter $ecrivain): array
    {
        return array_map(fn (string $cle): string => __($cle), $ecrivain->lastWarnings());
    }
}
