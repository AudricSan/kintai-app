<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\JetonsApi;
use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Models\ApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** `GET /api/v1/moi` : l'utilisateur du jeton, le jeton et les permissions détenues (global ou par magasin). */
final class MoiController extends ApiController
{
    public function show(Request $request): JsonResponse
    {
        $acteur = $this->acteur($request);
        $jeton = $request->attributes->get(JetonsApi::ATTRIBUT);

        $permissions = [];

        foreach (PermissionCatalog::all() as $cle) {
            $perimetre = Permissions::storeIdsFor($acteur, $cle);

            if ($perimetre === null) {
                $permissions[$cle] = 'global';
            } elseif ($perimetre !== []) {
                $permissions[$cle] = $perimetre;
            }
        }

        return response()->json(['data' => [
            'id' => $acteur->id,
            'nom' => $acteur->nom,
            'email' => $acteur->email,
            'organisation' => tenant()?->getTenantKey(),
            'jeton' => $jeton instanceof ApiToken ? ['id' => $jeton->id, 'nom' => $jeton->nom, 'lecture_seule' => $jeton->lecture_seule] : null,
            'permissions' => $permissions,
        ]]);
    }
}
