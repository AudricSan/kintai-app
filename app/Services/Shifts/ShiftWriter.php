<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Absences\Absences;
use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Webhooks\Webhooks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Evenements\ShiftEnregistre;
use Throwable;

/**
 * Unique point d'écriture des shifts : les écrans et, plus tard, l'API passent tous par ici.
 *
 * Il autorise (permission sur le magasin du shift tel qu'en base, jamais tel que porté par un modèle ou un
 * identifiant venu du client), valide, résout les horaires, vérifie les chevauchements dans la transaction
 * puis écrit. Les disponibilités ne bloquent jamais : elles produisent des avertissements (lastWarnings()) ;
 * `forcerDisponibilite` signale que l'appelant les a déjà montrés et fait confirmer.
 *
 * `$donnees` : store_id, user_id, date (Y-m-d, jour local du début), heure_debut, heure_fin (H:i),
 * et facultatifs shift_type_id, pause_minutes (défaut : celle du type), notes.
 * Une instance par opération : lastWarnings() est propre à l'instance.
 */
final class ShiftWriter
{
    /** @var list<string> */
    private array $avertissements = [];

    public function __construct(
        private readonly ShiftTimeResolver $resolveur,
        private readonly ConflictDetector $conflits,
        private readonly AvailabilityChecker $disponibilites,
        private readonly Absences $absences,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(User $acteur, array $donnees, bool $forcerDisponibilite = false): Shift
    {
        $this->avertissements = [];
        $this->autoriser($acteur, 'shifts.create', (int) ($donnees['store_id'] ?? 0));

        $shift = $this->enregistrer($acteur, new Shift, $donnees, $forcerDisponibilite);
        $this->emettre('shift.created', $shift, Actions::SHIFT_CREE, $acteur);
        $this->notifierBundles($shift, true);

        return $shift;
    }

    /**
     * @param  array<string, mixed>  $donnees
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(User $acteur, Shift $shift, array $donnees, bool $forcerDisponibilite = false): Shift
    {
        $this->avertissements = [];

        // Seule la base fait foi : le modèle reçu peut avoir été hydraté ou modifié côté client.
        $actuel = Shift::query()->findOrFail($shift->getKey());

        $this->autoriser($acteur, 'shifts.update', $actuel->store_id);
        // Déplacer un shift vers un autre magasin demande aussi le droit sur le magasin d'arrivée.
        $this->autoriser($acteur, 'shifts.update', (int) ($donnees['store_id'] ?? $actuel->store_id));

        $shift = $this->enregistrer($acteur, $actuel, $donnees, $forcerDisponibilite);
        $this->emettre('shift.updated', $shift, Actions::SHIFT_MODIFIE, $acteur);
        $this->notifierBundles($shift, false);

        return $shift;
    }

    /**
     * Échange les employés de deux shifts (révision 6) en une seule transaction. Mêmes contrôles qu'une réassignation (droit
     * `shifts.update` sur le magasin de chacun des deux shifts, employé actif et affecté au magasin d'arrivée, chevauchement,
     * absences bloquantes) mais évalués sur l'ÉTAT FINAL : chaque shift est comparé aux autres shifts de son nouvel employé,
     * hors l'autre shift de l'échange (qui le quitte), donc deux shifts qui se chevauchent le même jour peuvent s'échanger.
     * Le journal, le webhook et `ShiftEnregistre` partent après la validation de la transaction (`DB::afterCommit`), jamais
     * si l'échange échoue.
     *
     * @return array{Shift, Shift} les deux shifts après échange
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function echanger(User $acteur, int $idA, int $idB): array
    {
        $this->avertissements = [];

        if ($idA === $idB) {
            throw ValidationException::withMessages(['shift' => __('shifts.error_swap_same')]);
        }

        return DB::transaction(function () use ($acteur, $idA, $idB): array {
            // Seule la base fait foi : les deux shifts sont relus par identifiant (introuvable = ModelNotFoundException).
            $a = Shift::query()->findOrFail($idA);
            $b = Shift::query()->findOrFail($idB);

            $this->autoriser($acteur, 'shifts.update', $a->store_id);
            $this->autoriser($acteur, 'shifts.update', $b->store_id);

            $userA = $a->user_id;
            $userB = $b->user_id;

            if ($userA === $userB) {
                throw ValidationException::withMessages(['user_id' => __('shifts.error_swap_same_employee')]);
            }

            // Verrous des deux employés dans l'ordre des identifiants : deux échanges croisés ne s'interbloquent pas.
            foreach (collect([$userA, $userB])->sort()->all() as $id) {
                User::query()->whereKey($id)->lockForUpdate()->first();
            }

            // Relecture sous verrou : un écrit concurrent a pu déplacer l'un des deux shifts entre-temps.
            $a = Shift::query()->with('store')->findOrFail($idA);
            $b = Shift::query()->with('store')->findOrFail($idB);

            if ($a->user_id !== $userA || $b->user_id !== $userB) {
                throw ValidationException::withMessages(['shift' => __('shifts.error_swap_changed')]);
            }

            /** @var Store $storeA */
            $storeA = $a->store;
            /** @var Store $storeB */
            $storeB = $b->store;

            $this->verifierEmploye($storeA, $userB);
            $this->verifierEmploye($storeB, $userA);

            // État final : A chez l'employé B, B chez l'employé A (l'autre shift de l'échange est ignoré : il part).
            if ($this->conflits->overlapping($userB, $a->debutUtc(), $a->finUtc(), $b->id)->isNotEmpty()
                || $this->conflits->overlapping($userA, $b->debutUtc(), $b->finUtc(), $a->id)->isNotEmpty()) {
                throw ValidationException::withMessages(['chevauchement' => __('shifts.error_overlap')]);
            }

            $this->refuserSiAbsent($userB, $storeA, $a);
            $this->refuserSiAbsent($userA, $storeB, $b);

            $a->forceFill(['user_id' => $userB])->save();
            $b->forceFill(['user_id' => $userA])->save();

            DB::afterCommit(function () use ($a, $b, $acteur): void {
                foreach ([$a, $b] as $shift) {
                    $shift->unsetRelation('employe');
                    $this->emettre('shift.updated', $shift, Actions::SHIFT_MODIFIE, $acteur);
                    $this->notifierBundles($shift, false);
                }
            });

            return [$a, $b];
        });
    }

    /**
     * Événement du noyau pour les bundles (révision 3), après l'écriture : sans écouteur déclaré il ne fait rien, et
     * l'échec d'un écouteur est journalisé sans jamais défaire ni faire échouer un shift déjà enregistré.
     */
    private function notifierBundles(Shift $shift, bool $creation): void
    {
        try {
            event(new ShiftEnregistre($shift->id, $shift->user_id, $shift->store_id, $creation));
        } catch (Throwable $e) {
            Log::warning("Écouteur de ShiftEnregistre en échec : {$e->getMessage()}");
        }
    }

    /** @throws AuthorizationException */
    public function delete(User $acteur, Shift $shift): void
    {
        $actuel = Shift::query()->findOrFail($shift->getKey());

        $this->autoriser($acteur, 'shifts.delete', $actuel->store_id);

        $actuel->delete();
        $this->emettre('shift.deleted', $actuel, Actions::SHIFT_SUPPRIME, $acteur);
    }

    /**
     * Après chaque écriture réussie : journal d'activité (un seul point pour les écrans, l'API et l'import), puis webhook
     * sortant (hors transaction, jamais bloquant) dont l'horaire est celui du magasin, sans les notes.
     */
    private function emettre(string $evenement, Shift $shift, string $action, User $acteur): void
    {
        app(Journal::class)->enregistrer($action, $acteur, $shift, $shift->store_id, ['employe' => $shift->user_id, 'date' => $shift->date_locale]);

        $shift->loadMissing(['store', 'employe']);

        app(Webhooks::class)->emettre($evenement, (new ShiftPresenter)->toArray($shift));
    }

    /**
     * Avertissements de la dernière écriture (clés de traduction).
     *
     * @return list<string>
     */
    public function lastWarnings(): array
    {
        return $this->avertissements;
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function enregistrer(User $acteur, Shift $shift, array $donnees, bool $forcerDisponibilite): Shift
    {
        $store = Store::query()->find((int) ($donnees['store_id'] ?? 0));

        if ($store === null) {
            throw ValidationException::withMessages(['store_id' => __('shifts.error_store')]);
        }

        $userId = (int) ($donnees['user_id'] ?? 0);
        $this->verifierEmploye($store, $userId);

        $type = $this->typeVisible($store, $donnees['shift_type_id'] ?? null);
        $pause = (int) ($donnees['pause_minutes'] ?? $type->pause_minutes ?? 0);

        $horaire = $this->resolveur->resolve(
            $store->fuseau,
            (string) ($donnees['date'] ?? ''),
            (string) ($donnees['heure_debut'] ?? ''),
            (string) ($donnees['heure_fin'] ?? ''),
        );
        $shift->definirHoraire($horaire);

        $brut = intdiv($shift->finUtc()->getTimestamp() - $shift->debutUtc()->getTimestamp(), 60);

        if ($pause < 0 || $pause >= $brut) {
            throw ValidationException::withMessages(['pause_minutes' => __('shifts.error_break')]);
        }

        $notes = trim((string) ($donnees['notes'] ?? ''));

        DB::transaction(function () use ($shift, $store, $userId, $type, $pause, $brut, $notes, $acteur): void {
            // Sérialise les écritures concernant cet employé (MySQL : verrou de ligne ; SQLite sérialise déjà
            // les écritures) : le chevauchement est vérifié et le shift écrit sans qu'un autre envoi s'intercale.
            User::query()->whereKey($userId)->lockForUpdate()->first();

            if ($this->conflits->overlapping($userId, $shift->debutUtc(), $shift->finUtc(), $shift->exists ? $shift->id : null)->isNotEmpty()) {
                throw ValidationException::withMessages(['chevauchement' => __('shifts.error_overlap')]);
            }

            // Sous le verrou de la ligne employé, comme le chevauchement : MoteurDemandes verrouille la même ligne pour
            // décider d'une demande, donc un congé approuvé en même temps qu'un shift ne passe pas entre les deux (MySQL).
            $this->refuserSiAbsent($userId, $store, $shift);

            $shift->fill([
                'store_id' => $store->id,
                'user_id' => $userId,
                'shift_type_id' => $type?->id,
                'pause_minutes' => $pause,
                'duree_minutes' => $brut - $pause,
                'notes' => $notes === '' ? null : $notes,
            ]);

            if (! $shift->exists) {
                $shift->created_by = $acteur->id;
            }

            $shift->save();
        });

        $this->avertissements = $forcerDisponibilite ? [] : $this->disponibilites->warnings($userId, $store->id, $shift->date_locale);

        return $shift;
    }

    /**
     * Une absence bloquante (fournie par un bundle actif) sur un des jours locaux du shift l'interdit. Un shift de
     * nuit touche deux jours ; fin à minuit pile ne touche pas le lendemain.
     *
     * @throws ValidationException
     */
    private function refuserSiAbsent(int $userId, Store $store, Shift $shift): void
    {
        $du = $shift->date_locale;
        $au = $shift->finUtc()->subMinute()->setTimezone($store->fuseau)->format('Y-m-d');

        foreach ($this->absences->pour([$userId], $du, max($du, $au)) as $absence) {
            if ($absence->bloquante) {
                throw ValidationException::withMessages(['absence' => __('shifts.error_absence', [
                    'libelle' => $absence->libelle,
                    'debut' => $absence->debut,
                    'fin' => $absence->fin,
                ])]);
            }
        }
    }

    /** @throws AuthorizationException */
    private function autoriser(User $acteur, string $cle, int $storeId): void
    {
        if (! Permissions::allows($acteur, $cle, $storeId)) {
            throw new AuthorizationException;
        }
    }

    /** L'employé est actif et affecté (actif) au magasin. */
    private function verifierEmploye(Store $store, int $userId): void
    {
        $affecte = User::query()->actifs()->whereKey($userId)->exists()
            && DB::table('store_user')->where('store_id', $store->id)->where('user_id', $userId)->where('actif', true)->exists();

        if (! $affecte) {
            throw ValidationException::withMessages(['user_id' => __('shifts.error_employee')]);
        }
    }

    /** Le type choisi doit être actif et proposé dans ce magasin. */
    private function typeVisible(Store $store, mixed $id): ?ShiftType
    {
        if ($id === null || $id === '') {
            return null;
        }

        $type = ShiftType::query()->visiblesPour($store->id)->whereKey((int) $id)->first();

        if ($type === null) {
            throw ValidationException::withMessages(['shift_type_id' => __('shifts.error_type')]);
        }

        return $type;
    }
}
