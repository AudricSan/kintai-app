<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Absences\Absences;
use App\Auth\Permissions;
use App\Demandes\MoteurDemandes;
use App\Demandes\TypesDeDemande;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\SemaineMagasin;
use Illuminate\Support\Facades\DB;

/**
 * Données des widgets du noyau du tableau de bord : shifts du jour, demandes à traiter, absences du jour. Chaque
 * widget n'expose que ce que l'utilisateur a le droit de voir (mêmes périmètres que les écrans de liste) ; « aujourd'hui »
 * est celui de chaque magasin, dans son fuseau (jamais celui de l'application). Les widgets des bundles sont ajoutés
 * à côté par `BundleSurface`.
 */
final class TableauDeBord
{
    /** Au plus ce nombre de shifts par magasin sur le tableau de bord (la liste complète est dans le planning). */
    private const MAX_SHIFTS = 30;

    private const MAX_DEMANDES = 5;

    public function __construct(
        private readonly SemaineMagasin $semaine,
        private readonly MoteurDemandes $moteur,
        private readonly TypesDeDemande $types,
        private readonly Absences $absences,
    ) {}

    /**
     * Shifts du jour par magasin. Avec `shifts.view` (global ou par magasin) : tous ceux des magasins concernés ;
     * sinon : les siens seulement, dans les magasins où l'utilisateur est affecté.
     *
     * @return list<array{magasin: string, jour: string, shifts: list<array{employe: string, debut: string, fin: string, moi: bool}>}>
     */
    public function shiftsDuJour(User $user): array
    {
        $resultat = [];

        foreach ($this->magasinsVisibles($user) as $magasin) {
            $jour = $this->semaine->aujourdhui($magasin);
            $requete = Shift::query()->with(['store', 'employe'])->where('store_id', $magasin->id)->where('date_locale', $jour);

            if (! $this->voitToutLeMagasin($user)) {
                $requete->where('user_id', $user->id);
            }

            $shifts = $requete->ordonnes()->limit(self::MAX_SHIFTS)->get();

            if ($shifts->isEmpty()) {
                continue;
            }

            $resultat[] = [
                'magasin' => $magasin->nom,
                'jour' => $jour,
                'shifts' => $shifts->map(fn (Shift $shift): array => [
                    'employe' => (string) $shift->employe?->nom,
                    'debut' => $shift->debutLocal()->format('H:i'),
                    'fin' => $shift->finLocal()->format('H:i'),
                    'moi' => $shift->user_id === $user->id,
                ])->all(),
            ];
        }

        return $resultat;
    }

    /**
     * Demandes que l'utilisateur peut traiter (types actifs, périmètre d'approbation), les plus anciennes d'abord.
     *
     * @return array{total: int, demandes: list<array{id: int, demandeur: string, type: string, resume: string, magasin: string}>}
     */
    public function demandesATraiter(User $user): array
    {
        if (! $this->moteur->peutTraiterQuelqueChose($user)) {
            return ['total' => 0, 'demandes' => []];
        }

        $requete = $this->moteur->aTraiter($user);
        $total = (clone $requete)->count();
        $types = $this->types->actifs();
        $demandes = [];

        foreach ($requete->with(['demandeur', 'store'])->limit(self::MAX_DEMANDES)->get() as $demande) {
            $type = $types[$demande->type] ?? null;

            if ($type === null) {
                continue;
            }

            $demandes[] = [
                'id' => $demande->id,
                'demandeur' => $demande->demandeur->nom,
                'type' => __($type->libelle()),
                'resume' => $type->resume($demande->vue()),
                'magasin' => $demande->store->nom,
            ];
        }

        return ['total' => $total, 'demandes' => $demandes];
    }

    /**
     * Absences du jour (fournies par les bundles actifs) des employés des magasins visibles ; les siennes seulement
     * sans `shifts.view`. Vide sans bundle d'absences.
     *
     * @return list<array{employe: string, libelle: string, debut: string, fin: string, magasin: string}>
     */
    public function absencesDuJour(User $user): array
    {
        $resultat = [];
        $vus = [];

        foreach ($this->magasinsVisibles($user) as $magasin) {
            $jour = $this->semaine->aujourdhui($magasin);
            $ids = DB::table('store_user')->where('store_id', $magasin->id)->where('actif', true)->pluck('user_id')->map(fn ($id): int => (int) $id)->all();

            if (! $this->voitToutLeMagasin($user)) {
                $ids = array_values(array_intersect($ids, [$user->id]));
            }

            $noms = User::query()->whereIn('id', $ids)->pluck('nom', 'id');

            foreach ($this->absences->pour($ids, $jour, $jour) as $absence) {
                $cle = $absence->utilisateurId.'|'.$absence->debut.'|'.$absence->fin.'|'.$magasin->id;

                if (isset($vus[$cle])) {
                    continue;
                }

                $vus[$cle] = true;
                $resultat[] = [
                    'employe' => (string) ($noms[$absence->utilisateurId] ?? ''),
                    'libelle' => $absence->libelle,
                    'debut' => $absence->debut,
                    'fin' => $absence->fin,
                    'magasin' => $magasin->nom,
                ];
            }
        }

        return $resultat;
    }

    /** `shifts.view` détenue quelque part : on voit les shifts de tous les employés des magasins concernés. */
    private function voitToutLeMagasin(User $user): bool
    {
        return Permissions::allowsAnywhere($user, 'shifts.view');
    }

    /**
     * Magasins actifs dont on montre le jour : ceux du périmètre `shifts.view`, ou ceux où l'on est affecté.
     *
     * @return list<Store>
     */
    private function magasinsVisibles(User $user): array
    {
        $requete = Store::query()->where('actif', true)->orderBy('nom');

        if ($this->voitToutLeMagasin($user)) {
            $perimetre = Permissions::storeIdsFor($user, 'shifts.view');

            if ($perimetre !== null) {
                $requete->whereIn('id', $perimetre);
            }
        } else {
            $requete->whereIn('id', DB::table('store_user')->where('user_id', $user->id)->where('actif', true)->select('store_id'));
        }

        return array_values($requete->get()->all());
    }
}
