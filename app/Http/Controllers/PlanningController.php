<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Absences\Absences;
use App\Auth\Permissions;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\SemaineMagasin;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * Pages du planning (HTML). La grille semaine/jour est un îlot Vue monté depuis la vue Blade ;
 * les données et les écritures passent par PlanningApiController, qui s'appuie sur ShiftWriter.
 */
final class PlanningController extends Controller
{
    public function __construct(
        private readonly SemaineMagasin $semaines,
        private readonly Absences $absences,
    ) {}

    public function index(Request $request): View
    {
        $acteur = $this->acteur($request);
        $store = $this->magasin($acteur, $request->query('magasin'));
        $vue = $request->query('vue') === 'jour' ? 'jour' : 'semaine';

        $config = [
            'langue' => app()->getLocale(),
            'messages' => $this->messages(),
            'csrf' => csrf_token(),
            'magasin' => $store->id,
            'vue' => $vue,
            'date' => $this->semaines->jourOuAujourdhui($this->texte($request->query('date')), $store),
            'aujourdhui' => $this->semaines->aujourdhui($store),
            'urls' => [
                'donnees' => route('planning.api.donnees', [], false),
                'shifts' => route('planning.api.shifts.creer', [], false),
                'impression' => route('planning.print', [], false),
                'mois' => route('planning.month', [], false),
                'liste' => route('shifts.index', [], false),
            ],
        ];

        return view('planning.index', ['config' => $config]);
    }

    /**
     * Calendrier mensuel, rendu côté serveur : le mois du jour demandé, complété par les semaines entières
     * (selon le premier jour du magasin). Les shifts sont rangés au jour local de leur début.
     */
    public function mois(Request $request): View
    {
        $acteur = $this->acteur($request);
        $store = $this->magasin($acteur, $request->query('magasin'));
        $jour = $this->semaines->jourOuAujourdhui($this->texte($request->query('date')), $store);

        $premier = CarbonImmutable::parse($jour)->startOfMonth();
        $dernier = $premier->endOfMonth()->startOfDay();
        [$debut] = $this->semaines->bornes($store, $premier->format('Y-m-d'));
        [, $fin] = $this->semaines->bornes($store, $dernier->format('Y-m-d'));

        $employe = (int) $this->texte($request->query('employe'));
        $type = (int) $this->texte($request->query('type'));

        $shifts = Shift::query()
            ->with(['store', 'employe', 'type'])
            ->where('store_id', $store->id)
            ->whereBetween('date_locale', [$debut->format('Y-m-d'), $fin->format('Y-m-d')])
            ->when($employe > 0, fn ($q) => $q->where('user_id', $employe))
            ->when($type > 0, fn ($q) => $q->where('shift_type_id', $type))
            ->ordonnes()
            ->get()
            ->groupBy('date_locale');

        // Absences (bundles actifs) des employés du magasin sur les semaines affichées : nom et libellé par jour.
        $employesDuMagasin = $this->employesDuMagasin($store);
        $noms = $employesDuMagasin->pluck('nom', 'id');
        $absencesParJour = [];

        foreach ($this->absences->pour($employesDuMagasin->modelKeys(), $debut->format('Y-m-d'), $fin->format('Y-m-d')) as $absence) {
            if ($employe > 0 && $absence->utilisateurId !== $employe) {
                continue;
            }

            for ($j = max($absence->debut, $debut->format('Y-m-d')); $j <= min($absence->fin, $fin->format('Y-m-d')); $j = CarbonImmutable::parse($j)->addDay()->format('Y-m-d')) {
                $absencesParJour[$j][] = $noms->get($absence->utilisateurId, '').' : '.$absence->libelle;
            }
        }

        $semaines = [];
        for ($ligne = $debut; $ligne->lessThanOrEqualTo($fin); $ligne = $ligne->addDays(7)) {
            $semaines[] = array_map(fn (int $i): CarbonImmutable => $ligne->addDays($i), range(0, 6));
        }

        return view('planning.mois', [
            'store' => $store,
            'magasins' => $this->magasinsLisibles($acteur),
            'employes' => $this->employesDuMagasin($store),
            'types' => ShiftType::query()->visiblesPour($store->id)->orderBy('ordre')->orderBy('nom')->get(),
            'employe' => $employe,
            'type' => $type,
            'premier' => $premier,
            'precedent' => $premier->subMonth()->format('Y-m-d'),
            'suivant' => $premier->addMonth()->format('Y-m-d'),
            'aujourdhui' => $this->semaines->aujourdhui($store),
            'semaines' => $semaines,
            'shifts' => $shifts,
            'absences' => $absencesParJour,
            'jours' => array_map(fn (int $i): int => (($store->semaine_debut - 1 + $i) % 7) + 1, range(0, 6)),
        ]);
    }

    /**
     * Impression A4 paysage : les 7 jours de la semaine du magasin sur une page, sans colonne de noms
     * (le nom est dans chaque entrée). Un shift de nuit apparaît à son jour de début avec « (+1) » et
     * sa suite apparaît le lendemain, pour que la page du jour montre aussi ceux qui finissent tôt.
     */
    public function impression(Request $request): View
    {
        $acteur = $this->acteur($request);
        $store = $this->magasin($acteur, $request->query('magasin'));
        [$debut, $fin] = $this->semaines->bornes($store, $this->texte($request->query('date')));

        $shifts = Shift::query()
            ->with(['store', 'employe', 'type'])
            ->where('store_id', $store->id)
            ->whereBetween('date_locale', [$debut->subDay()->format('Y-m-d'), $fin->format('Y-m-d')])
            ->ordonnes()
            ->get();

        $jours = [];
        for ($i = 0; $i < 7; $i++) {
            $jours[$debut->addDays($i)->format('Y-m-d')] = [];
        }

        foreach ($shifts as $shift) {
            $debutLocal = $shift->debutLocal();
            $finLocal = $shift->finLocal();
            $finJour = $finLocal->format('Y-m-d');
            $entree = [
                'nom' => (string) $shift->employe?->nom,
                'type' => $shift->type?->nom,
                'couleur' => $shift->type?->couleur,
            ];

            if (array_key_exists($shift->date_locale, $jours)) {
                $jours[$shift->date_locale][] = $entree + [
                    'tri' => $debutLocal->format('H:i'),
                    'heures' => $debutLocal->format('H:i').' – '.$finLocal->format('H:i').($finJour !== $shift->date_locale ? ' (+1)' : ''),
                    'suite' => false,
                ];
            }

            // La suite d'une nuit (de minuit à l'heure de fin) figure le lendemain, si la semaine l'affiche.
            if ($finJour !== $shift->date_locale && $finLocal->format('H:i') !== '00:00' && array_key_exists($finJour, $jours)) {
                $jours[$finJour][] = $entree + [
                    'tri' => '00:00',
                    'heures' => '00:00 – '.$finLocal->format('H:i'),
                    'suite' => true,
                ];
            }
        }

        foreach ($jours as $cle => $entrees) {
            usort($entrees, fn (array $a, array $b): int => [$a['tri'], $a['nom']] <=> [$b['tri'], $b['nom']]);
            $jours[$cle] = $entrees;
        }

        return view('planning.impression', [
            'store' => $store,
            'debut' => $debut,
            'fin' => $fin,
            'jours' => $jours,
            'autoprint' => $request->boolean('autoprint'),
            'retour' => route('planning.index', ['magasin' => $store->id, 'date' => $debut->format('Y-m-d')]),
        ]);
    }

    /**
     * Magasin demandé s'il est dans le périmètre de lecture ; sinon le premier magasin permis.
     * Un identifiant explicite hors périmètre est refusé (jamais remplacé en silence).
     */
    private function magasin(User $acteur, mixed $demande): Store
    {
        $magasins = $this->magasinsLisibles($acteur);

        if (is_scalar($demande) && (string) $demande !== '') {
            $store = $magasins->firstWhere('id', (int) $demande);
            abort_if($store === null, 403);

            return $store;
        }

        $premier = $magasins->first();
        abort_if($premier === null, 404);

        return $premier;
    }

    /** @return Collection<int, Store> */
    private function magasinsLisibles(User $acteur): Collection
    {
        $perimetre = Permissions::storeIdsFor($acteur, 'shifts.view');

        return Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();
    }

    /** @return Collection<int, User> */
    private function employesDuMagasin(Store $store): Collection
    {
        return User::query()
            ->whereIn('id', DB::table('store_user')->where('store_id', $store->id)->select('user_id'))
            ->orderBy('nom')
            ->get();
    }

    /**
     * Libellés de l'îlot : les clés planning.* dans la langue courante, le français en repli.
     *
     * @return array<string, string>
     */
    private function messages(): array
    {
        $charge = fn (string $langue): array => array_filter(
            Lang::getLoader()->load($langue, '*', '*'),
            fn ($valeur, $cle): bool => is_string($valeur) && str_starts_with((string) $cle, 'planning.'),
            ARRAY_FILTER_USE_BOTH,
        );

        return array_merge($charge('fr'), $charge(app()->getLocale()));
    }

    private function texte(mixed $valeur): ?string
    {
        return is_string($valeur) ? $valeur : null;
    }

    private function acteur(Request $request): User
    {
        $acteur = $request->user();
        abort_unless($acteur instanceof User, 401);

        return $acteur;
    }
}
