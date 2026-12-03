<?php

declare(strict_types=1);

namespace App\Demandes;

use App\Auth\Permissions;
use App\Demandes\Events\DemandeChangee;
use App\Models\Demande;
use App\Models\DemandeEvenement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Demandes\Champ;
use Kintai\Contract\Demandes\DonneesInvalides;
use Kintai\Contract\Demandes\RefusDelegue;
use Kintai\Contract\Demandes\Statut;
use Kintai\Contract\Demandes\TypeDeDemande;
use Kintai\Contract\Evenements\DemandeModifiee;
use Throwable;

/**
 * Cycle de vie des demandes : unique point d'écriture (écrans, plus tard API).
 *
 * À chaque action la demande est RECHARGÉE en base (dans la transaction, ligne verrouillée), le type doit être
 * toujours disponible (bundle actif sur l'organisation) et le droit est revérifié sur le magasin de la demande
 * tel qu'en base : un identifiant ou un statut venu du client ne prouve rien. Le changement de statut est une
 * mise à jour conditionnelle sur l'ancien statut : deux décisions simultanées, une seule passe (le verrou de ligne
 * ne protège que MySQL ; la condition protège aussi SQLite). Historique et hook du type (`apresChangement`) sont
 * dans la même transaction ; l'événement `DemandeChangee` (notifications) part après elle.
 *
 * Droits : déposer, modifier, soumettre = permission « demander » du type sur le magasin. Approuver et refuser =
 * permission « approuver » du type sur le magasin, jamais sur sa propre demande. Annuler : le demandeur (brouillon,
 * en attente, approuvée) ou un approbateur (approuvée seulement). Un demandeur peut toujours annuler la sienne,
 * même s'il a perdu le droit d'en déposer.
 */
final class MoteurDemandes
{
    public function __construct(private readonly TypesDeDemande $types) {}

    /**
     * Crée un brouillon.
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function creer(User $acteur, string $typeId, int $storeId, array $donnees): Demande
    {
        $type = $this->types->trouver($typeId) ?? throw ValidationException::withMessages(['type' => __('requests.error_type')]);

        $this->autoriserDepot($acteur, $type, $storeId);
        $propres = $this->normaliser($type, $donnees, $acteur->id, $storeId, null);

        $demande = DB::transaction(function () use ($acteur, $type, $typeId, $storeId, $propres): Demande {
            $demande = Demande::query()->create([
                'type' => $typeId,
                'user_id' => $acteur->id,
                'store_id' => $storeId,
                'statut' => Statut::Brouillon,
                'donnees' => $propres,
            ]);

            $this->tracer($demande, null, Statut::Brouillon, $acteur, null);
            $type->apresChangement($demande->vue(), null);

            return $demande;
        });

        $this->annoncer($demande, null, $acteur);

        return $demande;
    }

    /**
     * Modifie un brouillon (jamais une demande déjà soumise).
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws TransitionInvalide
     */
    public function modifier(User $acteur, int $id, int $storeId, array $donnees): Demande
    {
        return DB::transaction(function () use ($acteur, $id, $storeId, $donnees): Demande {
            [$demande, $type] = $this->charger($id, verrou: true);

            $this->exigerDemandeur($acteur, $demande);
            $this->exigerStatut($demande, Statut::Brouillon);
            $this->autoriserDepot($acteur, $type, $storeId);

            $demande->forceFill([
                'store_id' => $storeId,
                'donnees' => $this->normaliser($type, $donnees, $acteur->id, $storeId, $demande->id),
            ])->save();

            return $demande;
        });
    }

    /**
     * Soumet un brouillon à l'approbation.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws TransitionInvalide
     */
    public function soumettre(User $acteur, int $id): Demande
    {
        return $this->changer($acteur, $id, Statut::EnAttente, null, function (Demande $demande, TypeDeDemande $type) use ($acteur): array {
            $this->exigerDemandeur($acteur, $demande);
            $this->autoriserDepot($acteur, $type, $demande->store_id);

            // Les règles ont pu changer depuis la création (solde, chevauchement avec une autre demande).
            return [
                'donnees' => $this->normaliser($type, $demande->donnees, $acteur->id, $demande->store_id, $demande->id),
                'soumise_le' => now(),
            ];
        });
    }

    /**
     * @throws AuthorizationException
     * @throws TransitionInvalide
     */
    public function approuver(User $acteur, int $id, ?string $commentaire = null): Demande
    {
        return $this->decider($acteur, $id, Statut::Approuvee, $commentaire);
    }

    /**
     * @throws AuthorizationException
     * @throws TransitionInvalide
     */
    public function refuser(User $acteur, int $id, ?string $commentaire = null): Demande
    {
        return $this->decider($acteur, $id, Statut::Refusee, $commentaire);
    }

    /**
     * @throws AuthorizationException
     * @throws TransitionInvalide
     */
    public function annuler(User $acteur, int $id, ?string $commentaire = null): Demande
    {
        return $this->changer($acteur, $id, Statut::Annulee, $commentaire, function (Demande $demande, TypeDeDemande $type) use ($acteur): array {
            if ($demande->user_id === $acteur->id) {
                return [];
            }

            // Un tiers n'annule qu'une demande déjà approuvée (la révoquer) : refuser une demande en attente, c'est refuser.
            if ($demande->statut !== Statut::Approuvee || ! $this->peutApprouver($acteur, $type, $demande)) {
                throw new AuthorizationException;
            }

            return [];
        });
    }

    /**
     * La demande si l'acteur peut la voir (le demandeur, ou un approbateur du type sur son magasin, hors brouillon).
     * Sinon 404 : on ne révèle pas l'existence d'une demande qu'on ne peut pas voir.
     */
    public function voir(User $acteur, int $id): Demande
    {
        $demande = Demande::query()->find($id);
        $type = $demande === null ? null : $this->types->trouver($demande->type);

        abort_if($demande === null || $type === null, 404);

        $proprietaire = $demande->user_id === $acteur->id;
        $approbateur = $demande->statut !== Statut::Brouillon && $this->peutApprouver($acteur, $type, $demande);

        abort_unless($proprietaire || $approbateur || $this->estDelegue($acteur, $type, $demande), 404);

        return $demande;
    }

    /**
     * Refus délégué (révision 4) : le type désigne cet acteur (jamais le demandeur) pour une demande déjà soumise. Il voit la
     * demande et peut la refuser tant qu'elle est en attente, rien d'autre.
     */
    private function estDelegue(User $acteur, TypeDeDemande $type, Demande $demande): bool
    {
        if (! $type instanceof RefusDelegue || $demande->user_id === $acteur->id || $demande->statut === Statut::Brouillon) {
            return false;
        }

        // Code d'un bundle : s'il lève, ce tiers n'a simplement pas de droit (jamais une erreur 500 pour lui).
        try {
            return $type->peutRefuser($demande->vue(), $acteur->id);
        } catch (Throwable $e) {
            Log::warning("RefusDelegue::peutRefuser en échec (demande {$demande->id}) : {$e->getMessage()}");

            return false;
        }
    }

    public function peutApprouver(User $acteur, TypeDeDemande $type, Demande $demande): bool
    {
        return $demande->user_id !== $acteur->id && Permissions::allows($acteur, $type->permissionApprouver(), $demande->store_id);
    }

    /**
     * Demandes de l'acteur (types encore disponibles seulement).
     *
     * @return Builder<Demande>
     */
    public function mesDemandes(User $acteur): Builder
    {
        return Demande::query()
            ->where('user_id', $acteur->id)
            ->whereIn('type', array_keys($this->types->actifs()))
            ->latest('id');
    }

    /**
     * Demandes en attente que l'acteur peut traiter : types dont il détient la permission d'approbation, sur le
     * périmètre correspondant, hors les siennes.
     *
     * @return Builder<Demande>
     */
    public function aTraiter(User $acteur): Builder
    {
        $requete = Demande::query()->where('statut', Statut::EnAttente)->where('user_id', '!=', $acteur->id);
        $perimetres = [];

        foreach ($this->types->actifs() as $id => $type) {
            $magasins = Permissions::storeIdsFor($acteur, $type->permissionApprouver());

            if ($magasins !== []) {
                $perimetres[] = [$id, $magasins];
            }
        }

        if ($perimetres === []) {
            return $requete->whereRaw('1 = 0');
        }

        return $requete->where(function (Builder $q) use ($perimetres): void {
            foreach ($perimetres as [$id, $magasins]) {
                $q->orWhere(function (Builder $q) use ($id, $magasins): void {
                    $q->where('type', $id);

                    if ($magasins !== null) {
                        $q->whereIn('store_id', $magasins);
                    }
                });
            }
        })->oldest('id');
    }

    /** Vrai si l'acteur peut traiter des demandes d'au moins un type disponible (entrée de menu). */
    public function peutTraiterQuelqueChose(User $acteur): bool
    {
        foreach ($this->types->actifs() as $type) {
            if (Permissions::allowsAnywhere($acteur, $type->permissionApprouver())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Types disponibles que l'acteur peut déposer (permission détenue dans au moins un périmètre).
     *
     * @return array<string, TypeDeDemande>
     */
    public function typesDepotables(User $acteur): array
    {
        return array_filter(
            $this->types->actifs(),
            fn (TypeDeDemande $type): bool => Permissions::allowsAnywhere($acteur, $type->permissionDemander()),
        );
    }

    /**
     * Magasins où l'acteur peut déposer ce type : permission du type sur le magasin ET affectation active.
     *
     * @return Collection<int, Store>
     */
    public function magasinsPour(User $acteur, TypeDeDemande $type): Collection
    {
        $perimetre = Permissions::storeIdsFor($acteur, $type->permissionDemander());

        return Store::query()
            ->whereIn('id', DB::table('store_user')->where('user_id', $acteur->id)->where('actif', true)->select('store_id'))
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();
    }

    /**
     * Actions que l'interface propose à l'acteur sur cette demande (le moteur les revérifie à l'exécution).
     *
     * @return list<'modifier'|'soumettre'|'annuler'|'approuver'|'refuser'>
     */
    public function actions(User $acteur, Demande $demande): array
    {
        $type = $this->types->trouver($demande->type);

        if ($type === null) {
            return [];
        }

        $actions = [];

        if ($demande->user_id === $acteur->id) {
            if ($demande->statut === Statut::Brouillon && Permissions::allows($acteur, $type->permissionDemander(), $demande->store_id)) {
                $actions[] = 'modifier';
                $actions[] = 'soumettre';
            }

            if ($demande->statut->peutPasserA(Statut::Annulee)) {
                $actions[] = 'annuler';
            }

            return $actions;
        }

        if ($this->peutApprouver($acteur, $type, $demande)) {
            if ($demande->statut === Statut::EnAttente) {
                $actions[] = 'approuver';
                $actions[] = 'refuser';
            }

            if ($demande->statut === Statut::Approuvee) {
                $actions[] = 'annuler';
            }
        } elseif ($demande->statut === Statut::EnAttente && $this->estDelegue($acteur, $type, $demande)) {
            $actions[] = 'refuser';
        }

        return $actions;
    }

    /**
     * Utilisateurs actifs qui peuvent traiter cette demande (jamais son auteur).
     *
     * @return Collection<int, User>
     */
    public function approbateurs(Demande $demande): Collection
    {
        $type = $this->types->trouver($demande->type);

        if ($type === null) {
            return new Collection;
        }

        return User::query()
            ->actifs()
            ->where('id', '!=', $demande->user_id)
            ->whereIn('id', DB::table('role_assignments as ra')
                ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
                ->where('rp.cle', $type->permissionApprouver())
                ->where(fn ($q) => $q->whereNull('ra.store_id')->orWhere('ra.store_id', $demande->store_id))
                ->select('ra.user_id'))
            ->get();
    }

    private function decider(User $acteur, int $id, Statut $vers, ?string $commentaire): Demande
    {
        return $this->changer($acteur, $id, $vers, $commentaire, function (Demande $demande, TypeDeDemande $type) use ($acteur, $vers): array {
            // Le refus délégué ne vaut que pour « refusé » : un délégué n'approuve jamais.
            $delegue = $vers === Statut::Refusee && $this->estDelegue($acteur, $type, $demande);

            if (! $delegue && ! $this->peutApprouver($acteur, $type, $demande)) {
                throw new AuthorizationException;
            }

            return ['decide_par' => $acteur->id, 'decide_le' => now()];
        });
    }

    /**
     * Transition atomique : recharge et verrouille, autorise (le rappel lève AuthorizationException), vérifie la
     * transition, met à jour sous condition sur l'ancien statut, trace, appelle le hook du type, puis annonce.
     *
     * @param  callable(Demande, TypeDeDemande): array<string, mixed>  $autoriser  renvoie les colonnes à écrire en plus du statut
     */
    private function changer(User $acteur, int $id, Statut $vers, ?string $commentaire, callable $autoriser): Demande
    {
        $commentaire = $commentaire === null || trim($commentaire) === '' ? null : mb_substr(trim($commentaire), 0, 1000);

        [$demande, $ancien] = DB::transaction(function () use ($acteur, $id, $vers, $commentaire, $autoriser): array {
            [$demande, $type] = $this->charger($id, verrou: true);
            $ancien = $demande->statut;

            // Même verrou que ShiftWriter (ligne de l'employé) : une décision et l'écriture d'un shift du demandeur, ou deux
            // dépôts simultanés du même employé, passent l'un après l'autre (MySQL ; SQLite sérialise déjà les écritures).
            User::query()->whereKey($demande->user_id)->lockForUpdate()->first();

            $colonnes = $autoriser($demande, $type);

            if (! $ancien->peutPasserA($vers)) {
                throw new TransitionInvalide(__('requests.error_transition'));
            }

            if ($vers === Statut::Approuvee || $vers === Statut::Refusee) {
                $colonnes['commentaire_decision'] = $commentaire;
            }

            // Mise à jour conditionnelle : si le statut a bougé entre la lecture et l'écriture, personne n'est écrasé.
            $touchees = Demande::query()->whereKey($demande->id)->where('statut', $ancien->value)->update([
                ...$this->enColonnes($colonnes),
                'statut' => $vers->value,
                'updated_at' => now(),
            ]);

            if ($touchees !== 1) {
                throw new TransitionInvalide(__('requests.error_transition'));
            }

            $demande = Demande::query()->findOrFail($demande->id);
            $this->tracer($demande, $ancien, $vers, $acteur, $commentaire);
            $type->apresChangement($demande->vue(), $ancien);

            return [$demande, $ancien];
        });

        $this->annoncer($demande, $ancien, $acteur);

        return $demande;
    }

    /**
     * @param  array<string, mixed>  $colonnes
     * @return array<string, mixed>
     */
    private function enColonnes(array $colonnes): array
    {
        if (isset($colonnes['donnees'])) {
            $colonnes['donnees'] = json_encode($colonnes['donnees'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        return $colonnes;
    }

    /**
     * Recharge la demande par identifiant (jamais un modèle venu du client). Type retiré ou bundle inactif = introuvable.
     *
     * @return array{Demande, TypeDeDemande}
     */
    private function charger(int $id, bool $verrou): array
    {
        $requete = Demande::query();

        if ($verrou) {
            $requete->lockForUpdate();
        }

        $demande = $requete->find($id);
        $type = $demande === null ? null : $this->types->trouver($demande->type);

        abort_if($demande === null || $type === null, 404);

        return [$demande, $type];
    }

    /** @throws AuthorizationException */
    private function exigerDemandeur(User $acteur, Demande $demande): void
    {
        if ($demande->user_id !== $acteur->id) {
            throw new AuthorizationException;
        }
    }

    /** @throws TransitionInvalide */
    private function exigerStatut(Demande $demande, Statut $attendu): void
    {
        if ($demande->statut !== $attendu) {
            throw new TransitionInvalide(__('requests.error_transition'));
        }
    }

    /**
     * Déposer exige la permission du type sur le magasin, un compte actif et une affectation active à ce magasin.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    private function autoriserDepot(User $acteur, TypeDeDemande $type, int $storeId): void
    {
        if (! Permissions::allows($acteur, $type->permissionDemander(), $storeId)) {
            throw new AuthorizationException;
        }

        $affecte = User::query()->actifs()->whereKey($acteur->id)->exists()
            && DB::table('store_user')->where('store_id', $storeId)->where('user_id', $acteur->id)->where('actif', true)->exists();

        if (! $affecte) {
            throw ValidationException::withMessages(['store_id' => __('requests.error_store')]);
        }
    }

    /**
     * Forme (champs déclarés, formats, longueurs) puis règles du type. Les clés non déclarées sont écartées.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function normaliser(TypeDeDemande $type, array $donnees, int $demandeurId, int $storeId, ?int $demandeId): array
    {
        $regles = [];
        $noms = [];

        foreach ($type->champs() as $champ) {
            $regles['donnees.'.$champ->nom] = $this->reglesDuChamp($champ);
            $noms['donnees.'.$champ->nom] = __($champ->libelle);
        }

        $valides = Validator::make(['donnees' => $donnees], $regles, ['date_format' => __('requests.error_date')], $noms)->validate();
        /** @var array<string, mixed> $propres */
        $propres = $valides['donnees'] ?? [];

        try {
            return $type->valider($propres, $demandeurId, $storeId, $demandeId);
        } catch (DonneesInvalides $e) {
            $messages = [];

            foreach ($e->erreurs as $champ => $message) {
                $messages['donnees.'.$champ] = $message;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /** @return list<string> */
    private function reglesDuChamp(Champ $champ): array
    {
        $regles = [$champ->requis ? 'required' : 'nullable'];

        return match ($champ->type) {
            Champ::DATE => [...$regles, 'date_format:Y-m-d'],
            Champ::ENTIER => [...$regles, 'integer', 'min:0', 'max:'.$champ->max],
            default => [...$regles, 'string', 'max:'.$champ->max],
        };
    }

    private function tracer(Demande $demande, ?Statut $ancien, Statut $vers, User $acteur, ?string $commentaire): void
    {
        DemandeEvenement::query()->create([
            'demande_id' => $demande->id,
            'acteur_id' => $acteur->id,
            'de_statut' => $ancien,
            'vers_statut' => $vers,
            'commentaire' => $commentaire,
        ]);
    }

    /** Après la transaction : une panne de notification ne défait jamais une décision. */
    private function annoncer(Demande $demande, ?Statut $ancien, User $acteur): void
    {
        try {
            Event::dispatch(new DemandeChangee($demande->id, $ancien, $demande->statut, $acteur->id));
        } catch (Throwable $e) {
            Log::warning("Notification de la demande {$demande->id} non envoyée : {$e->getMessage()}");
        }

        // Événement de contrat pour les bundles (révision 4), à part : un écouteur de bundle en échec ne gêne pas les notifications du noyau.
        try {
            Event::dispatch(new DemandeModifiee($demande->id, $demande->type, $ancien, $demande->statut, $acteur->id, $demande->user_id, $demande->store_id));
        } catch (Throwable $e) {
            Log::warning("Écouteur de DemandeModifiee en échec (demande {$demande->id}) : {$e->getMessage()}");
        }
    }
}
