<?php

declare(strict_types=1);

namespace App\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pagination commune de l'API : `?page=&limit=` (20 par défaut, 200 au plus), réponse `{data, meta}`. */
final class Paginateur
{
    public const DEFAUT = 20;

    public const MAX = 200;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $requete  déjà filtrée et triée (un tri stable est nécessaire)
     * @param  callable(TModel): array<string, mixed>  $transformer
     * @param  (callable(Collection<int, TModel>): void)|null  $preparer  appelé une fois avec la page lue,
     *                                                                    avant la transformation (calculs groupés, sans N+1)
     */
    public static function repondre(Request $request, Builder $requete, callable $transformer, ?callable $preparer = null): JsonResponse
    {
        $limite = self::entier($request->query('limit'), self::DEFAUT, 1, self::MAX);
        $page = self::entier($request->query('page'), 1, 1, 1_000_000);

        $total = (clone $requete)->toBase()->getCountForPagination();
        $lignes = $requete->forPage($page, $limite)->get();

        if ($preparer !== null) {
            $preparer($lignes);
        }

        return response()->json([
            'data' => $lignes->map(fn ($ligne): array => $transformer($ligne))->all(),
            'meta' => ['total' => $total, 'page' => $page, 'limit' => $limite, 'pages' => max(1, (int) ceil($total / $limite))],
        ]);
    }

    private static function entier(mixed $valeur, int $defaut, int $min, int $max): int
    {
        if (! is_string($valeur) || preg_match('/^\d{1,9}$/', $valeur) !== 1) {
            return $defaut;
        }

        return max($min, min($max, (int) $valeur));
    }
}
