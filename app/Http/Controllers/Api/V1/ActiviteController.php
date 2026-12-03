<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\Paginateur;
use App\Auth\Permissions;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Journal d'activité, lecture seule. Réservé au rôle global `admin.activity` : le middleware de route accepte aussi un
 * rôle limité à un magasin, d'où la revérification ici (le journal couvre toute l'organisation).
 * Filtres : `du`, `au` (Y-m-d, fuseau de l'application), `user_id`, `action`, `store_id`.
 */
final class ActiviteController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(Permissions::allows($this->acteur($request), 'admin.activity'), 403);

        $requete = ActivityLog::query()
            ->filtres($request->query())
            ->orderByDesc('id');

        return Paginateur::repondre($request, $requete, fn (ActivityLog $ligne): array => [
            'id' => $ligne->id,
            'date' => $ligne->created_at?->toIso8601String(),
            'user_id' => $ligne->user_id,
            'action' => $ligne->action,
            'sujet' => $ligne->sujet_type === null ? null : ['type' => $ligne->sujet_type, 'id' => $ligne->sujet_id],
            'store_id' => $ligne->store_id,
            'meta' => $ligne->meta ?? (object) [],
        ]);
    }
}
