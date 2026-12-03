<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;

/**
 * Écriture et lecture de l'historique des taux horaires d'un employé dans un magasin. L'autorisation
 * (`salaries.manage` sur ce magasin, tel qu'en base) se vérifie ici, à chaque écriture.
 */
final class TauxHoraires
{
    public function __construct(private readonly CoutShift $cout, private readonly Journal $journal) {}

    /**
     * Fixe le taux à partir d'un jour (Y-m-d, local au magasin). Sans effet si ce taux s'applique déjà ce jour-là.
     * Une ligne existante au même jour est corrigée ; une date passée change donc le coût des shifts postérieurs
     * (c'est une correction voulue, pas un changement de taux : pour un changement, on donne la date d'effet).
     *
     * @throws AuthorizationException
     */
    public function definir(User $acteur, User $employe, Store $store, int $montant, string $jour): void
    {
        if (! Permissions::allows($acteur, 'salaries.manage', $store->id)) {
            throw new AuthorizationException;
        }

        if ($this->cout->tauxAu($employe->id, $store->id, $jour) === $montant) {
            return;
        }

        TauxHoraire::query()->updateOrCreate(
            ['user_id' => $employe->id, 'store_id' => $store->id, 'effectif_du' => $jour],
            ['montant' => $montant, 'created_by' => $acteur->id],
        );

        // Magasin, date d'effet et montant seulement : aucun nom (le sujet est l'employé par son identifiant).
        $this->journal->enregistrer(Actions::TAUX_HORAIRE_DEFINI, $acteur, $employe, $store->id, [
            'magasin' => $store->id,
            'effectif_du' => $jour,
            'montant' => $montant,
        ]);
    }

    /**
     * Historique, du plus récent au plus ancien.
     *
     * @return Collection<int, TauxHoraire>
     */
    public function historique(User $employe, Store $store, int $limite = 5): Collection
    {
        return TauxHoraire::query()
            ->where('user_id', $employe->id)
            ->where('store_id', $store->id)
            ->orderByDesc('effectif_du')
            ->limit($limite)
            ->get();
    }
}
