<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\Paginateur;
use App\Auth\Permissions;
use App\Models\Availability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Disponibilités : celles de l'utilisateur du jeton par défaut ; `?user_id=` pour celles d'un autre employé, limitées
 * aux magasins où l'utilisateur du jeton détient `shifts.view`. Lecture seule (la saisie reste dans l'application).
 */
final class DisponibilitesController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $acteur = $this->acteur($request);
        $filtres = $request->validate([
            'user_id' => ['sometimes', 'integer'],
            'store_id' => ['sometimes', 'integer'],
        ]);

        $cible = (int) ($filtres['user_id'] ?? $acteur->id);
        $perimetre = $cible === $acteur->id ? null : Permissions::storeIdsFor($acteur, 'shifts.view');

        $requete = Availability::query()
            ->where('user_id', $cible)
            // Un autre employé : seulement les magasins visibles (liste vide = rien). Soi-même : tout.
            ->when($cible !== $acteur->id && $perimetre !== null, fn ($q) => $q->whereIn('store_id', $perimetre ?? []))
            ->when(isset($filtres['store_id']), fn ($q) => $q->where('store_id', (int) $filtres['store_id']))
            ->orderBy('store_id')->orderBy('jour_semaine')->orderBy('id');

        return Paginateur::repondre($request, $requete, fn (Availability $d): array => [
            'id' => $d->id,
            'user_id' => $d->user_id,
            'store_id' => $d->store_id,
            'jour_semaine' => $d->jour_semaine,
            'disponible' => $d->disponible,
            'heure_debut' => $d->heure_debut,
            'heure_fin' => $d->heure_fin,
        ]);
    }
}
