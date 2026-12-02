<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\Paginateur;
use App\Auth\Permissions;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Magasins visibles par l'utilisateur du jeton (`stores.view`, global ou par magasin). Lecture seule. */
final class MagasinsController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $perimetre = Permissions::storeIdsFor($this->acteur($request), 'stores.view');

        $requete = Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->when($request->query('actif') !== null, fn ($q) => $q->where('actif', $request->boolean('actif')))
            ->orderBy('nom')->orderBy('id');

        return Paginateur::repondre($request, $requete, fn (Store $store): array => $this->forme($store));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $store = Store::query()->find($id);

        abort_if($store === null || ! Permissions::allows($this->acteur($request), 'stores.view', $store->id), 404);

        return response()->json(['data' => $this->forme($store)]);
    }

    /** @return array<string, mixed> */
    private function forme(Store $store): array
    {
        return [
            'id' => $store->id,
            'nom' => $store->nom,
            'code' => $store->code,
            'fuseau' => $store->fuseau,
            'devise' => $store->devise,
            'semaine_debut' => $store->semaine_debut,
            'actif' => $store->actif,
        ];
    }
}
