<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Absences\Absences;
use App\Auth\Permissions;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\AvailabilityChecker;
use App\Services\Shifts\CoutShift;
use App\Services\Shifts\CoutsVisibles;
use App\Services\Shifts\SemaineMagasin;
use App\Services\Shifts\ShiftPresenter;
use App\Services\Shifts\ShiftWriter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Kintai\Contract\Absences\Absence;

/**
 * Endpoints internes de la grille de planning (session + CSRF, JSON). Ils ne font qu'autoriser, fusionner
 * et passer la main à ShiftWriter : aucune règle d'écriture (horaires, UTC, durée, chevauchement,
 * employé affecté, type visible) n'est dupliquée ici.
 */
final class PlanningApiController extends Controller
{
    /** Fenêtre de lecture maximale (jours) : un mois de calendrier et ses semaines partielles. */
    private const FENETRE_MAX = 45;

    public function __construct(
        private readonly ShiftPresenter $presentateur,
        private readonly SemaineMagasin $semaines,
        private readonly Absences $absences,
        private readonly CoutsVisibles $couts,
        private readonly CoutShift $coutShift,
    ) {}

    /** Magasins, employés, types et shifts d'une fenêtre de dates locales du magasin. */
    public function donnees(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'magasin' => ['nullable', 'integer'],
            'debut' => ['required', 'date_format:Y-m-d'],
            'fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:debut'],
        ]);

        $acteur = $this->acteur($request);
        $perimetre = Permissions::storeIdsFor($acteur, 'shifts.view');
        $magasins = Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();

        $store = isset($donnees['magasin']) ? $magasins->firstWhere('id', (int) $donnees['magasin']) : $magasins->first();

        // Un magasin hors périmètre (ou inexistant) est refusé, jamais remplacé en silence.
        abort_if($store === null && isset($donnees['magasin']), 403);
        abort_if($store === null, 404);

        $debut = CarbonImmutable::parse($donnees['debut']);
        $fin = CarbonImmutable::parse($donnees['fin']);
        abort_if($debut->diffInDays($fin) > self::FENETRE_MAX, 422);

        $employes = User::query()
            ->actifs()
            ->whereIn('id', DB::table('store_user')->where('store_id', $store->id)->where('actif', true)->select('user_id'))
            ->orderBy('nom')
            ->get(['id', 'nom']);

        $types = ShiftType::query()->visiblesPour($store->id)->orderBy('ordre')->orderBy('nom')->get();

        // Un jour de plus avant : la nuit commencée la veille déborde sur le premier jour de la fenêtre.
        $shifts = Shift::query()
            ->with(['store', 'employe'])
            ->where('store_id', $store->id)
            ->whereBetween('date_locale', [$debut->subDay()->format('Y-m-d'), $fin->format('Y-m-d')])
            ->ordonnes()
            ->get();

        $peutModifier = Permissions::allows($acteur, 'shifts.update', $store->id);

        // Coût visible seulement avec `salaries.view` sur le magasin du shift ; calculé en une passe, hors ShiftPresenter.
        $couts = $this->couts->pour($acteur, $shifts);

        // Totaux (jour, employé, fenêtre) déduits des mêmes coûts, sans nouveau calcul ; absents si le coût n'est pas visible.
        $totauxCout = null;

        if ($couts !== []) {
            $totaux = CoutsVisibles::totaux($shifts, $couts, $debut->format('Y-m-d'), $fin->format('Y-m-d'));
            $totauxCout = $this->totauxCout($totaux['par_devise'], $store->devise, $totaux['sans_taux']);
        }

        // Absences fournies par les bundles actifs (congés...) des employés du magasin sur la fenêtre, en jours locaux.
        $absences = $this->absences->pour($employes->modelKeys(), $donnees['debut'], $donnees['fin']);

        return response()->json(($totauxCout === null ? [] : ['totaux_cout' => $totauxCout]) + [
            'magasin' => [
                'id' => $store->id,
                'nom' => $store->nom,
                'fuseau' => $store->fuseau,
                'semaine_debut' => $store->semaine_debut,
                'aujourdhui' => $this->semaines->aujourdhui($store),
            ],
            'magasins' => $magasins->map(fn (Store $m): array => ['id' => $m->id, 'nom' => $m->nom])->values(),
            'employes' => $employes->map(fn (User $u): array => ['id' => $u->id, 'nom' => $u->nom])->values(),
            'types' => $types->map(fn (ShiftType $t): array => [
                'id' => $t->id,
                'nom' => $t->nom,
                'couleur' => $t->couleur,
                'heure_debut' => $t->heure_debut,
                'heure_fin' => $t->heure_fin,
                'pause_minutes' => $t->pause_minutes,
            ])->values(),
            'shifts' => $shifts->map(function (Shift $s) use ($peutModifier, $couts): array {
                $forme = CoutsVisibles::ajouter($this->presentateur->toArray($s, $peutModifier), $s, $couts);

                // Libellé prêt à afficher (devise du magasin du shift, séparateurs selon la langue) : la grille ne formate aucun montant.
                if (isset($couts[$s->id])) {
                    $forme['cout_libelle'] = $couts[$s->id]['cout'] === null ? null : $this->coutShift->formater($couts[$s->id]['cout'], $couts[$s->id]['devise']);
                }

                return $forme;
            })->values(),
            'absences' => array_map(fn (Absence $a): array => [
                'user_id' => $a->utilisateurId,
                'debut' => $a->debut,
                'fin' => $a->fin,
                'libelle' => $a->libelle,
                'bloquante' => $a->bloquante,
            ], $absences),
            'droits' => [
                'creer' => Permissions::allows($acteur, 'shifts.create', $store->id),
                'modifier' => $peutModifier,
                'supprimer' => Permissions::allows($acteur, 'shifts.delete', $store->id),
            ],
        ]);
    }

    /**
     * Totaux de coût de la grille, calculés par devise puis mis en libellés : le libellé d'un jour, d'un employé ou de la
     * fenêtre concatène ses montants par devise, triés par code (« 10 000 JPY + 50 EUR »). Une seule devise donne « 10 000 JPY ».
     * `total` (entier) n'a de sens que pour une devise : null s'il y en a plusieurs, lire alors `par_devise`.
     *
     * @param  array<string, array{total: int, par_jour: array<string, int>, par_employe: array<int, int>}>  $parDevise
     * @return array{total: int|null, total_libelle: string, sans_taux: int, par_devise: array<string, int>, par_jour: array<string, string>, par_employe: array<int, string>}
     */
    private function totauxCout(array $parDevise, string $deviseVide, int $sansTaux): array
    {
        $libelles = [];
        $jours = [];
        $employes = [];

        foreach ($parDevise as $devise => $totaux) {
            $libelles[] = $this->coutShift->formater($totaux['total'], $devise);

            foreach ($totaux['par_jour'] as $jour => $montant) {
                $jours[$jour][] = $this->coutShift->formater($montant, $devise);
            }

            foreach ($totaux['par_employe'] as $id => $montant) {
                $employes[$id][] = $this->coutShift->formater($montant, $devise);
            }
        }

        return [
            'total' => count($parDevise) > 1 ? null : (int) (array_values($parDevise)[0]['total'] ?? 0),
            // Aucun coût connu : « 0 » dans la devise du magasin affiché.
            'total_libelle' => $libelles === [] ? $this->coutShift->formater(0, $deviseVide) : implode(' + ', $libelles),
            'sans_taux' => $sansTaux,
            'par_devise' => array_map(fn (array $t): int => $t['total'], $parDevise),
            'par_jour' => array_map(fn (array $l): string => implode(' + ', $l), $jours),
            'par_employe' => array_map(fn (array $l): string => implode(' + ', $l), $employes),
        ];
    }

    public function creer(Request $request, ShiftWriter $ecrivain, AvailabilityChecker $disponibilites): JsonResponse
    {
        $acteur = $this->acteur($request);
        $donnees = $request->validate($this->regles(creation: true));

        if (! Permissions::allows($acteur, 'shifts.create', (int) $donnees['store_id'])) {
            throw new AuthorizationException;
        }

        $confirme = $request->boolean('confirmer');

        if (! $confirme) {
            $reponse = $this->confirmationRequise($disponibilites, (int) $donnees['user_id'], (int) $donnees['store_id'], (string) $donnees['date']);

            if ($reponse !== null) {
                return $reponse;
            }
        }

        $shift = $ecrivain->create($acteur, $donnees, $confirme);

        return response()->json(['shift' => $this->presenter($acteur, $shift)], 201);
    }

    /**
     * Déplacement ou édition. Le shift est rechargé en base et ses valeurs actuelles sont reprises :
     * seuls les champs envoyés sont écrasés (sinon type, pause et notes seraient perdus ou réinitialisés).
     * Le magasin ne change jamais.
     */
    public function modifier(Request $request, int $id, ShiftWriter $ecrivain, AvailabilityChecker $disponibilites): JsonResponse
    {
        $acteur = $this->acteur($request);
        $actuel = $this->shiftVisible($acteur, $id);
        $envoye = $request->validate($this->regles(creation: false));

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

        foreach (['user_id', 'shift_type_id', 'date', 'heure_debut', 'heure_fin', 'pause_minutes', 'notes'] as $champ) {
            if (array_key_exists($champ, $envoye)) {
                $fusion[$champ] = $envoye[$champ];
            }
        }

        // Réautorisation sur le magasin tel qu'en base (le writer la refait ; ceci évite de révéler des disponibilités).
        if (! Permissions::allows($acteur, 'shifts.update', $actuel->store_id)) {
            throw new AuthorizationException;
        }

        $confirme = $request->boolean('confirmer');
        // La disponibilité dépend de l'employé et du jour : un simple changement d'heure ne redemande rien.
        $changeLeJourOuLEmploye = (int) $fusion['user_id'] !== $actuel->user_id || (string) $fusion['date'] !== $actuel->date_locale;

        if (! $confirme && $changeLeJourOuLEmploye) {
            $reponse = $this->confirmationRequise($disponibilites, (int) $fusion['user_id'], $actuel->store_id, (string) $fusion['date']);

            if ($reponse !== null) {
                return $reponse;
            }
        }

        $shift = $ecrivain->update($acteur, $actuel, $fusion, $confirme);

        return response()->json(['shift' => $this->presenter($acteur, $shift)]);
    }

    public function supprimer(Request $request, int $id, ShiftWriter $ecrivain): JsonResponse
    {
        $acteur = $this->acteur($request);
        $shift = $this->shiftVisible($acteur, $id);

        $ecrivain->delete($acteur, $shift);

        return response()->json(null, 204);
    }

    /** @return array<string, list<string>> */
    private function regles(bool $creation): array
    {
        $obligatoire = $creation ? 'required' : 'sometimes';

        return [
            'store_id' => $creation ? ['required', 'integer'] : ['prohibited'],
            'user_id' => [$obligatoire, 'integer'],
            'date' => [$obligatoire, 'string'],
            'heure_debut' => [$obligatoire, 'string'],
            'heure_fin' => [$obligatoire, 'string'],
            'shift_type_id' => ['nullable', 'integer'],
            'pause_minutes' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirmer' => ['sometimes', 'boolean'],
        ];
    }

    /** 409 sans rien écrire si l'employé a déclaré ne pas être disponible : le client confirme puis renvoie `confirmer`. */
    private function confirmationRequise(AvailabilityChecker $disponibilites, int $userId, int $storeId, string $date): ?JsonResponse
    {
        $avertissements = $disponibilites->warnings($userId, $storeId, $date);

        if ($avertissements === []) {
            return null;
        }

        return response()->json([
            'confirmation_requise' => true,
            'avertissements' => array_map(fn (string $cle): string => __($cle), $avertissements),
        ], 409);
    }

    /** Shift existant que l'acteur a le droit de voir ; sinon 404 (on ne révèle pas l'existence d'un autre magasin). */
    private function shiftVisible(User $acteur, int $id): Shift
    {
        $shift = Shift::query()->find($id);

        abort_if($shift === null || ! Permissions::allows($acteur, 'shifts.view', $shift->store_id), 404);

        return $shift;
    }

    /** @return array<string, mixed> */
    private function presenter(User $acteur, Shift $shift): array
    {
        $shift->load(['store', 'employe']);

        return $this->presentateur->toArray($shift, Permissions::allows($acteur, 'shifts.update', $shift->store_id));
    }

    private function acteur(Request $request): User
    {
        $acteur = $request->user();
        abort_unless($acteur instanceof User, 401);

        return $acteur;
    }
}
