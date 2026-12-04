<?php

declare(strict_types=1);

namespace App\Activite;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Écriture du journal d'activité de l'organisation courante (qui, quoi, sur quoi, quel magasin, quand).
 *
 * Offert aux écrans, services et bundles : `app(Journal::class)->enregistrer(Actions::..., $acteur, $sujet, $storeId, $meta)`.
 * L'acteur est toujours passé par l'appelant (la garde `api` n'est pas la garde par défaut). Les métadonnées restent
 * minimales : valeurs scalaires courtes seulement, jamais de secret ni de texte libre (notes, identifiant saisi) ; les clés
 * qui évoquent un secret sont écartées. Journaliser n'échoue jamais : l'action métier a déjà réussi.
 */
final class Journal
{
    private const MAX_TEXTE = 200;

    /**
     * Sans effet hors d'une organisation initialisée (aucune base où écrire).
     *
     * @param  array<string, mixed>  $meta
     */
    public function enregistrer(string $action, ?User $acteur, ?Model $sujet = null, ?int $storeId = null, array $meta = []): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        try {
            ActivityLog::query()->create([
                'user_id' => $acteur?->getKey(),
                'action' => $action,
                'sujet_type' => $sujet === null ? null : self::typeDe($sujet),
                'sujet_id' => $sujet?->getKey(),
                'store_id' => $storeId,
                'meta' => $meta === [] ? null : $this->nettoyer($meta),
                // L'adresse n'est conservée que pour les connexions (détection d'abus), pas pour le reste.
                'ip' => str_starts_with($action, 'auth.') ? request()->ip() : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            // Aucune donnée personnelle dans le message : la classe de l'erreur suffit.
            Log::warning('Journal d\'activité : écriture impossible ('.$e::class.').', ['action' => $action]);
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, scalar|list<scalar>|null>
     */
    private function nettoyer(array $meta): array
    {
        $propre = [];

        foreach ($meta as $cle => $valeur) {
            if (preg_match('/pass|secret|token|notes?$/i', (string) $cle) === 1) {
                continue;
            }

            if (is_array($valeur)) {
                $propre[$cle] = array_values(array_map(
                    fn ($v): string => mb_substr((string) $v, 0, self::MAX_TEXTE),
                    array_filter($valeur, 'is_scalar'),
                ));
            } elseif (is_scalar($valeur) || $valeur === null) {
                $propre[$cle] = is_string($valeur) ? mb_substr($valeur, 0, self::MAX_TEXTE) : $valeur;
            }
        }

        return $propre;
    }

    /** `shift_type` pour App\Models\ShiftType, `user` pour App\Models\User… */
    private static function typeDe(Model $sujet): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', class_basename($sujet)));
    }
}
