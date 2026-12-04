<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Majorations de l'organisation courante, dans la table tenant `settings` (rien n'est partagé entre organisations).
 * Sans réglage enregistré : aucune majoration. Écrire exige `salaries.manage` en rôle global (réglage d'organisation,
 * pas d'un magasin).
 */
final class ReglagesCout
{
    private const CLE = 'salaires.majorations';

    public function __construct(private readonly Journal $journal) {}

    public function lire(): Majorations
    {
        $brut = DB::table('settings')->where('key', self::CLE)->value('value');
        $donnees = is_string($brut) ? json_decode($brut, true) : null;

        if (! is_array($donnees)) {
            return new Majorations;
        }

        try {
            return new Majorations(
                (string) ($donnees['nuit_debut'] ?? '22:00'),
                (string) ($donnees['nuit_fin'] ?? '05:00'),
                (int) ($donnees['nuit_pourcent'] ?? 100),
                (int) ($donnees['ferie_pourcent'] ?? 100),
                array_values(array_map('strval', (array) ($donnees['feries'] ?? []))),
            );
        } catch (\InvalidArgumentException) {
            // Valeur corrompue en base : repli sûr sur « aucune majoration » plutôt qu'un coût faux.
            return new Majorations;
        }
    }

    /** @throws AuthorizationException */
    public function definir(User $acteur, Majorations $majorations): void
    {
        if (! Permissions::allows($acteur, 'salaries.manage')) {
            throw new AuthorizationException;
        }

        $feries = array_values(array_unique($majorations->feries));
        sort($feries);
        $maintenant = now();

        DB::table('settings')->upsert(
            [['key' => self::CLE, 'value' => json_encode([
                'nuit_debut' => $majorations->nuitDebut,
                'nuit_fin' => $majorations->nuitFin,
                'nuit_pourcent' => $majorations->nuitPourcent,
                'ferie_pourcent' => $majorations->feriePourcent,
                'feries' => $feries,
            ], JSON_THROW_ON_ERROR), 'created_at' => $maintenant, 'updated_at' => $maintenant]],
            ['key'],
            ['value', 'updated_at'],
        );

        // Coefficients seulement (aucun nom) ; la portée dit de quel réglage il s'agit.
        $this->journal->enregistrer(Actions::REGLAGES_MODIFIES, $acteur, null, null, [
            'portee' => 'salaires',
            'nuit_pourcent' => $majorations->nuitPourcent,
            'ferie_pourcent' => $majorations->feriePourcent,
            'feries' => count($feries),
        ]);
    }
}
