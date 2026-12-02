<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Api\Paginateur;
use App\Demandes\MoteurDemandes;
use App\Demandes\TransitionInvalide;
use App\Models\Demande;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Demandes (congés, échanges... fournis par les bundles) par le moteur du noyau : les siennes par défaut,
 * `?a_traiter=1` pour celles qu'on peut décider. Une demande invisible répond 404. Décision (approuver, refuser)
 * par le moteur, qui revérifie droits, périmètre et statut.
 */
final class DemandesController extends ApiController
{
    public function __construct(private readonly MoteurDemandes $moteur) {}

    public function index(Request $request): JsonResponse
    {
        $acteur = $this->acteur($request);

        $requete = $request->boolean('a_traiter') ? $this->moteur->aTraiter($acteur) : $this->moteur->mesDemandes($acteur);

        return Paginateur::repondre($request, $requete, fn (Demande $d): array => $this->forme($d));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->forme($this->moteur->voir($this->acteur($request), $id))]);
    }

    public function approuver(Request $request, int $id): JsonResponse
    {
        return $this->decider($request, $id, true);
    }

    public function refuser(Request $request, int $id): JsonResponse
    {
        return $this->decider($request, $id, false);
    }

    private function decider(Request $request, int $id, bool $approuver): JsonResponse
    {
        $acteur = $this->acteur($request);
        $donnees = $request->validate(['commentaire' => ['nullable', 'string', 'max:1000']]);

        // 404 d'abord pour une demande invisible : on ne révèle rien à qui ne peut pas la voir.
        $this->moteur->voir($acteur, $id);

        try {
            $demande = $approuver
                ? $this->moteur->approuver($acteur, $id, $donnees['commentaire'] ?? null)
                : $this->moteur->refuser($acteur, $id, $donnees['commentaire'] ?? null);
        } catch (TransitionInvalide $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => $this->forme($demande)]);
    }

    /** @return array<string, mixed> */
    private function forme(Demande $demande): array
    {
        return [
            'id' => $demande->id,
            'type' => $demande->type,
            'user_id' => $demande->user_id,
            'store_id' => $demande->store_id,
            'statut' => $demande->statut->value,
            'donnees' => $demande->donnees,
            'soumise_le' => $demande->soumise_le?->toIso8601String(),
            'decide_le' => $demande->decide_le?->toIso8601String(),
            'decide_par' => $demande->decide_par,
            'commentaire_decision' => $demande->commentaire_decision,
        ];
    }
}
