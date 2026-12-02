<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\Paginateur;
use App\Auth\Permissions;
use App\Models\ShiftType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Types de shift visibles par l'utilisateur du jeton (`shift_types.view`, selon les magasins où ils sont proposés). Lecture seule. */
final class TypesDeShiftController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $requete = $this->visibles($request)->with('magasins:id')->orderBy('ordre')->orderBy('id');

        return Paginateur::repondre($request, $requete, fn (ShiftType $type): array => $this->forme($type));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $type = $this->visibles($request)->with('magasins:id')->find($id);

        abort_if($type === null, 404);

        return response()->json(['data' => $this->forme($type)]);
    }

    /** @return Builder<ShiftType> */
    private function visibles(Request $request)
    {
        $perimetre = Permissions::storeIdsFor($this->acteur($request), 'shift_types.view');

        return ShiftType::query()
            ->when($perimetre !== null, fn ($q) => $q->whereHas('magasins', fn ($q) => $q->whereIn('stores.id', $perimetre)));
    }

    /** @return array<string, mixed> */
    private function forme(ShiftType $type): array
    {
        return [
            'id' => $type->id,
            'nom' => $type->nom,
            'code' => $type->code,
            'heure_debut' => $type->heure_debut,
            'heure_fin' => $type->heure_fin,
            'pause_minutes' => $type->pause_minutes,
            'couleur' => $type->couleur,
            'ordre' => $type->ordre,
            'actif' => $type->actif,
            'magasins' => $type->magasins->pluck('id')->values()->all(),
        ];
    }
}
