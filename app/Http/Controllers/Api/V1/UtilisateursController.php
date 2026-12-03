<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\Paginateur;
use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Utilisateurs visibles par l'utilisateur du jeton (`users.view`, global ou membres de ses magasins). Lecture seule. */
final class UtilisateursController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $requete = $this->visibles($request)
            ->with('stores:id')
            ->when($request->query('actif') !== null, fn ($q) => $q->where('actif', $request->boolean('actif')))
            ->when(is_string($request->query('store_id')) && ctype_digit((string) $request->query('store_id')), fn ($q) => $q->whereHas(
                'stores',
                fn ($q) => $q->where('stores.id', (int) $request->query('store_id')),
            ))
            ->orderBy('nom')->orderBy('id');

        return Paginateur::repondre($request, $requete, fn (User $user): array => $this->forme($user));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $this->visibles($request)->with('stores:id')->find($id);

        abort_if($user === null, 404);

        return response()->json(['data' => $this->forme($user)]);
    }

    /** @return Builder<User> */
    private function visibles(Request $request)
    {
        $perimetre = Permissions::storeIdsFor($this->acteur($request), 'users.view');

        return User::query()
            ->when($perimetre !== null, fn ($q) => $q->whereHas('stores', fn ($q) => $q->whereIn('stores.id', $perimetre)));
    }

    /** @return array<string, mixed> */
    private function forme(User $user): array
    {
        return [
            'id' => $user->id,
            'nom' => $user->nom,
            'email' => $user->email,
            'code_employe' => $user->code_employe,
            'actif' => $user->actif,
            'locale' => $user->locale,
            'magasins' => $user->stores->pluck('id')->values()->all(),
        ];
    }
}
