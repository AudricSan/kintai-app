<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Auth\Permissions;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Kintai\Contract\Salaires\CalculCout;
use Kintai\Contract\Salaires\CalculRefuse;

/**
 * Service du contrat (révision 5) : coût des shifts pour un bundle. Il ne fait que déléguer à {@see CoutShift} (seule source
 * du calcul) après avoir relu l'acteur par identifiant dans l'organisation courante et vérifié `salaries.view` par magasin.
 */
final class CalculCoutNoyau implements CalculCout
{
    /** Shifts lus par lot : un employé x une longue période ne tient pas en mémoire d'un coup. */
    private const LOT = 500;

    public function __construct(private readonly CoutShift $cout) {}

    public function devise(): string
    {
        return $this->cout->devise();
    }

    public function coutShift(int $acteurId, int $shiftId): ?int
    {
        $acteur = $this->acteur($acteurId);
        $shift = Shift::query()->find($shiftId) ?? throw new CalculRefuse('Shift introuvable.');

        if (! Permissions::allows($acteur, 'salaries.view', $shift->store_id)) {
            throw new CalculRefuse('Coût non autorisé.', true);
        }

        return $this->cout->pour($shift);
    }

    public function coutPeriode(int $acteurId, string $du, string $au, ?int $employeId = null, ?int $magasinId = null): array
    {
        $acteur = $this->acteur($acteurId);

        if (! self::jourValide($du) || ! self::jourValide($au) || $au < $du) {
            throw new CalculRefuse('Période invalide (jours Y-m-d, début avant fin).');
        }

        // null = tous les magasins de l'organisation ; sinon la liste de ceux où l'acteur détient salaries.view.
        $visibles = Permissions::storeIdsFor($acteur, 'salaries.view');

        if ($magasinId !== null && $visibles !== null && ! in_array($magasinId, $visibles, true)) {
            throw new CalculRefuse('Coût non autorisé.', true);
        }

        $resultat = ['devise' => $this->cout->devise(), 'total' => 0, 'par_employe' => [], 'par_magasin' => [], 'sans_taux' => 0, 'par_devise' => []];

        if ($visibles === []) {
            return $resultat;
        }

        $requete = Shift::query()->with('store')->whereBetween('date_locale', [$du, $au])->orderBy('id');

        if ($magasinId !== null) {
            $requete->where('store_id', $magasinId);
        } elseif ($visibles !== null) {
            $requete->whereIn('store_id', $visibles);
        }

        if ($employeId !== null) {
            $requete->where('user_id', $employeId);
        }

        $requete->chunkById(self::LOT, function ($shifts) use (&$resultat): void {
            $resume = $this->cout->resume($shifts->all());

            foreach ($shifts as $shift) {
                $montant = $resume['couts'][$shift->id];

                if ($montant !== null) {
                    $devise = $this->cout->devisePour($shift);
                    $resultat['par_magasin'][$shift->store_id] = ($resultat['par_magasin'][$shift->store_id] ?? 0) + $montant;
                    $resultat['par_devise'][$devise] ??= ['total' => 0, 'par_employe' => [], 'par_magasin' => []];
                    $resultat['par_devise'][$devise]['total'] += $montant;
                    $resultat['par_devise'][$devise]['par_employe'][$shift->user_id] = ($resultat['par_devise'][$devise]['par_employe'][$shift->user_id] ?? 0) + $montant;
                    $resultat['par_devise'][$devise]['par_magasin'][$shift->store_id] = ($resultat['par_devise'][$devise]['par_magasin'][$shift->store_id] ?? 0) + $montant;
                }
            }

            $resultat['total'] += $resume['total'];
            $resultat['sans_taux'] += $resume['sans_taux'];

            foreach ($resume['par_employe'] as $id => $montant) {
                $resultat['par_employe'][$id] = ($resultat['par_employe'][$id] ?? 0) + $montant;
            }
        });

        ksort($resultat['par_devise']);

        // `devise` : celle des montants quand elle est unique (un seul magasin, ou plusieurs de même devise) ; sinon la devise
        // globale de l'instance, et `total` additionne alors des devises différentes : lire `par_devise`.
        if (count($resultat['par_devise']) === 1) {
            $resultat['devise'] = (string) array_key_first($resultat['par_devise']);
        } elseif ($resultat['par_devise'] === [] && $magasinId !== null) {
            $resultat['devise'] = Store::query()->whereKey($magasinId)->value('devise') ?? $resultat['devise'];
        }

        return $resultat;
    }

    /** L'acteur est un utilisateur actif de l'organisation courante (base de l'organisation : jamais celui d'une autre). */
    private function acteur(int $acteurId): User
    {
        $acteur = tenant() === null ? null : User::query()->actifs()->find($acteurId);

        return $acteur ?? throw new CalculRefuse('Acteur inconnu ou inactif.', true);
    }

    private static function jourValide(string $jour): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $jour, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
