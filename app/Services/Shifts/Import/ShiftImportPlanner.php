<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

use App\Models\Shift;
use App\Models\ShiftImportAlias;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\ConflictDetector;
use App\Services\Shifts\ShiftTimeResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Compare les lignes lues à la base (sans rien écrire) : employé résolu (alias du magasin puis nom exact parmi les
 * employés actifs du magasin), doublon, shift à réaffecter, conflit, chevauchement dans le fichier.
 *
 * « Employé supprimé » : l'application ne supprime jamais un utilisateur, elle le désactive (ou le retire du magasin).
 */
final class ShiftImportPlanner
{
    public function __construct(
        private readonly ShiftTimeResolver $resolveur,
        private readonly ConflictDetector $conflits,
    ) {}

    /**
     * Employés actifs et affectés (actif) au magasin, pour la saisie d'alias et la résolution des noms.
     *
     * @return Collection<int, User>
     */
    public function activeEmployees(Store $store): Collection
    {
        return User::query()->actifs()
            ->whereIn('id', DB::table('store_user')->where('store_id', $store->id)->where('actif', true)->select('user_id'))
            ->orderBy('nom')
            ->get();
    }

    /**
     * @return list<PlannedRow>
     */
    public function plan(Store $store, GridParseResult $parsed): array
    {
        $actifs = $this->activeEmployees($store);
        $parNom = [];
        foreach ($actifs as $user) {
            $parNom[NameNormalizer::normalize($user->nom)][] = $user;
        }
        $actifsParId = $actifs->keyBy('id');

        $alias = ShiftImportAlias::query()->where('store_id', $store->id)->pluck('user_id', 'nom_normalise');
        $types = ShiftType::query()->visiblesPour($store->id)->orderBy('ordre')->orderBy('id')->get();

        $dates = array_values(array_unique(array_map(fn (ParsedShift $s): string => $s->date, $parsed->shifts)));
        $existants = Shift::query()->with('employe')->where('store_id', $store->id)->whereIn('date_locale', $dates)->get();
        /** @var array<string, list<Shift>> $existantsParJour */
        $existantsParJour = [];
        foreach ($existants as $existant) {
            $existant->setRelation('store', $store);
            $existantsParJour[$existant->date_locale][] = $existant;
        }

        $lignes = [];
        /** @var array<int, list<array{0: int, 1: int}>> intervalles déjà retenus dans le fichier, par employé */
        $retenus = [];

        foreach ($parsed->shifts as $ligne) {
            $cle = NameNormalizer::normalize($ligne->nomExcel);
            $user = $this->resoudre($cle, $alias[$cle] ?? null, $actifsParId, $parNom);

            if ($user === null) {
                $lignes[] = new PlannedRow($ligne, PlannedRow::UNKNOWN_EMPLOYEE);

                continue;
            }

            $horaire = $this->horaire($store, $ligne);
            if ($horaire === null) {
                $lignes[] = new PlannedRow($ligne, PlannedRow::INVALID, $user->id, $user->nom);

                continue;
            }

            $debut = $horaire->debutUtc();
            $fin = $horaire->finUtc();
            $meme = fn (Shift $s): bool => $s->debutLocal()->format('H:i') === $ligne->debut && $s->finLocal()->format('H:i') === $ligne->fin;
            $dujour = collect($existantsParJour[$ligne->date] ?? [])->filter($meme);

            if ($dujour->contains(fn (Shift $s): bool => $s->user_id === $user->id)) {
                $lignes[] = new PlannedRow($ligne, PlannedRow::DUPLICATE, $user->id, $user->nom);

                continue;
            }

            $type = $types->first(fn (ShiftType $t): bool => substr($t->heure_debut, 0, 5) === $ligne->debut && substr($t->heure_fin, 0, 5) === $ligne->fin);
            $typeId = $type?->id;
            $enConflit = $this->conflits->overlapping($user->id, $debut, $fin)->isNotEmpty();

            $orphelins = $dujour->filter(fn (Shift $s): bool => ! $actifsParId->has($s->user_id)
                && $s->employe !== null
                && NameNormalizer::normalize($s->employe->nom) === NameNormalizer::normalize($ligne->nomExcel))->values()->all();
            $reaffecteId = null;

            if ($enConflit) {
                $statut = PlannedRow::CONFLICT;
            } elseif ($this->chevaucheLeFichier($retenus[$user->id] ?? [], $debut->getTimestamp(), $fin->getTimestamp())) {
                $statut = PlannedRow::OVERLAP;
            } else {
                $reaffecteId = $orphelins === [] ? null : $orphelins[0]->id;
                $statut = $reaffecteId !== null ? PlannedRow::REASSIGN : PlannedRow::OK;
                $retenus[$user->id][] = [$debut->getTimestamp(), $fin->getTimestamp()];
            }

            $lignes[] = new PlannedRow($ligne, $statut, $user->id, $user->nom, $reaffecteId, $typeId);
        }

        return $lignes;
    }

    /**
     * @param  Collection<int|string, User>  $actifsParId
     * @param  array<string, list<User>>  $parNom
     */
    private function resoudre(string $cle, mixed $aliasUserId, Collection $actifsParId, array $parNom): ?User
    {
        if ($aliasUserId !== null && $actifsParId->has((int) $aliasUserId)) {
            return $actifsParId->get((int) $aliasUserId);
        }

        $candidats = $parNom[$cle] ?? [];

        // Deux employés de même nom : impossible de choisir seul, l'alias tranche.
        return count($candidats) === 1 ? $candidats[0] : null;
    }

    /** Instants du shift via un Shift jetable (le résolveur et le modèle sont les seuls à toucher aux instants UTC). */
    private function horaire(Store $store, ParsedShift $ligne): ?Shift
    {
        // finLendemain sans fin < début = 24 h ou plus : le writer le lirait comme un shift du jour.
        if ($ligne->finLendemain !== ($ligne->fin < $ligne->debut)) {
            return null;
        }

        try {
            $shift = new Shift;
            $shift->definirHoraire($this->resolveur->resolve($store->fuseau, $ligne->date, $ligne->debut, $ligne->fin));

            return $shift;
        } catch (ValidationException) {
            return null;
        }
    }

    /** @param  list<array{0: int, 1: int}>  $intervalles */
    private function chevaucheLeFichier(array $intervalles, int $debut, int $fin): bool
    {
        foreach ($intervalles as [$d, $f]) {
            if ($d < $fin && $f > $debut) {
                return true;
            }
        }

        return false;
    }
}
