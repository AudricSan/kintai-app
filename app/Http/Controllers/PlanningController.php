<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Permissions;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\SemaineMagasin;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;

/**
 * Pages du planning (HTML). La grille semaine/jour est un îlot Vue monté depuis la vue Blade ;
 * les données et les écritures passent par PlanningApiController, qui s'appuie sur ShiftWriter.
 */
final class PlanningController extends Controller
{
    public function __construct(private readonly SemaineMagasin $semaines) {}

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
                'impression' => '/planning/impression',
                'mois' => '/planning/mois',
                'liste' => route('shifts.index', [], false),
            ],
        ];

        return view('planning.index', ['config' => $config]);
    }

    /**
     * Magasin demandé s'il est dans le périmètre de lecture ; sinon le premier magasin permis.
     * Un identifiant explicite hors périmètre est refusé (jamais remplacé en silence).
     */
    private function magasin(User $acteur, mixed $demande): Store
    {
        $perimetre = Permissions::storeIdsFor($acteur, 'shifts.view');
        $magasins = Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();

        if (is_scalar($demande) && (string) $demande !== '') {
            $store = $magasins->firstWhere('id', (int) $demande);
            abort_if($store === null, 403);

            return $store;
        }

        $premier = $magasins->first();
        abort_if($premier === null, 404);

        return $premier;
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
