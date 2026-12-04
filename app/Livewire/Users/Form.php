<?php

declare(strict_types=1);

namespace App\Livewire\Users;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Exceptions\ActionRefusee;
use App\Licence\QuotaDepasse;
use App\Livewire\Concerns\AutorisePermissions;
use App\Livewire\Concerns\GereAvatar;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\TauxHoraireType;
use App\Models\User;
use App\Services\RoleAssigner;
use App\Services\Shifts\CoutShift;
use App\Services\Shifts\SemaineMagasin;
use App\Services\Shifts\TauxHoraires;
use App\Services\UserAccess;
use App\Services\UserDeactivator;
use Carbon\Carbon;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Kintai\Contract\Evenements\EmployeCree;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * Création et édition d'un utilisateur : identité, magasins et rôles.
 * Le mot de passe n'est jamais saisi par le manager : un lien de réinitialisation est envoyé à la création.
 */
class Form extends Component
{
    use AutorisePermissions;
    use GereAvatar;

    /** Identifiant de l'utilisateur édité : toujours rechargé en base à l'enregistrement. */
    #[Locked]
    public ?int $userId = null;

    public string $nom = '';

    public string $email = '';

    public string $code_employe = '';

    public bool $actif = true;

    /** @var list<string> Identifiants des magasins cochés. */
    public array $magasins = [];

    /** @var array<int|string, string> Magasin => identifiant du rôle choisi ('' = aucun). */
    public array $roles_magasin = [];

    /** Rôle sur toute l'organisation ('' = aucun) : réservé aux acteurs qui ont eux-mêmes un périmètre global. */
    public string $role_global = '';

    /** @var array<int|string, string> Magasin => taux horaire saisi ; seulement les magasins où l'acteur a `salaries.manage`. */
    public array $taux = [];

    /** @var array<int|string, string> Magasin => date d'effet (Y-m-d) du taux saisi. */
    public array $taux_date = [];

    /** Taux par type de shift : magasin choisi (identifiant), type, montant et date d'effet (Y-m-d). */
    public string $tt_magasin = '';

    public string $tt_type = '';

    public string $tt_montant = '';

    public string $tt_date = '';

    public function mount(UserAccess $acces, ?User $user = null): void
    {
        if ($user === null || ! $user->exists) {
            $this->autoriserQuelquePart('users.create');
            $this->preparerTaux(null);

            return;
        }

        abort_unless($acces->peutGerer($this->utilisateur(), $user, 'users.update'), 403);

        $this->userId = $user->id;
        $this->nom = $user->nom;
        $this->email = $user->email;
        $this->code_employe = (string) $user->code_employe;
        $this->actif = $user->actif;

        $gerables = $this->magasinsGerables('users.update')->modelKeys();
        $this->magasins = array_map('strval', array_values(array_intersect($user->stores()->pluck('stores.id')->all(), $gerables)));

        foreach (RoleAssignment::query()->where('user_id', $user->id)->get() as $attribution) {
            if ($attribution->store_id === null) {
                $this->role_global = (string) $attribution->role_id;
            } elseif (in_array($attribution->store_id, $gerables, true)) {
                $this->roles_magasin[$attribution->store_id] = (string) $attribution->role_id;
            }
        }

        $this->preparerTaux($user);
    }

    /** Avatar d'un employé : réservé à qui peut modifier cet employé (même règle que l'enregistrement). */
    protected function utilisateurAvatar(): User
    {
        abort_if($this->userId === null, 404);

        $cible = User::query()->findOrFail($this->userId);
        abort_unless(app(UserAccess::class)->peutGerer($this->utilisateur(), $cible, 'users.update'), 403);

        return $cible;
    }

    public function enregistrer(UserAccess $acces, RoleAssigner $assigner, UserDeactivator $deactivator, TauxHoraires $tauxHoraires): void
    {
        $acteur = $this->utilisateur();

        // Réautorisation à chaque action, sur l'enregistrement rechargé dans la base de l'organisation.
        if ($this->userId === null) {
            $this->autoriserQuelquePart('users.create');
            $cible = new User;
        } else {
            $cible = User::query()->findOrFail($this->userId);
            abort_unless($acces->peutGerer($acteur, $cible, 'users.update'), 403);
        }

        $creation = ! $cible->exists;
        $cle = $creation ? 'users.create' : 'users.update';
        $gerables = $this->magasinsGerables($cle);
        $global = Permissions::storeIdsFor($acteur, $cle) === null;

        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($cible->exists ? $cible->id : null)],
            'code_employe' => ['nullable', 'string', 'max:50', Rule::unique('users', 'code_employe')->ignore($cible->exists ? $cible->id : null)],
            'actif' => ['boolean'],
            'magasins' => ['array'],
            'magasins.*' => ['string', Rule::in($gerables->modelKeys())],
            'roles_magasin' => ['array'],
            'roles_magasin.*' => ['nullable', 'string', Rule::exists('roles', 'id')],
            'role_global' => ['nullable', 'string', Rule::exists('roles', 'id')],
            'taux' => ['array'],
            'taux.*' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'taux_date' => ['array'],
            'taux_date.*' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $choisis = array_values(array_unique(array_map('intval', $donnees['magasins'] ?? [])));

        // Un acteur limité à des magasins ne crée pas d'utilisateur hors de son périmètre (il ne le verrait plus).
        if ($creation && ! $global && $choisis === []) {
            $this->addError('magasins', __('users.error_store_required'));

            return;
        }

        $champs = [];
        $etat = null;

        try {
            DB::transaction(function () use ($cible, $creation, $donnees, $choisis, $gerables, $global, $acteur, $assigner, $deactivator, $tauxHoraires, &$champs, &$etat): void {
                $cible->fill([
                    'nom' => $donnees['nom'],
                    'email' => $donnees['email'],
                    'code_employe' => $this->nullSiVide($donnees['code_employe'] ?? null),
                ]);

                if ($creation) {
                    // Mot de passe aléatoire inconnu de tous : l'employé choisit le sien via le lien reçu par e-mail.
                    $cible->password = Str::random(64);
                }

                $cible->save();
                // Noms des champs modifiés seulement : jamais les valeurs (adresse e-mail, code employé).
                $champs = array_values(array_diff(array_keys($cible->getChanges()), ['updated_at']));

                $this->synchroniserMagasinsEtRoles($acteur, $cible, $assigner, $gerables, $choisis, $donnees['roles_magasin'] ?? []);

                $this->enregistrerTaux($acteur, $cible, $tauxHoraires, $gerables, $choisis, $donnees['taux'] ?? [], $donnees['taux_date'] ?? []);

                if ($global) {
                    $this->reconcilier($assigner, $acteur, $cible, null, $donnees['role_global'] ?? '');
                }

                if (! $creation) {
                    $actif = (bool) $donnees['actif'];

                    if (! $actif && $cible->actif) {
                        $deactivator->deactivate($cible);
                        $etat = Actions::UTILISATEUR_DESACTIVE;
                    } elseif ($actif && ! $cible->actif) {
                        $deactivator->reactivate($cible);
                        $etat = Actions::UTILISATEUR_REACTIVE;
                    }
                }
            });
        } catch (ActionRefusee|QuotaDepasse $e) {
            $this->addError('enregistrement', $e->getMessage());

            return;
        } finally {
            Permissions::flush();
        }

        // Après la transaction : un refus (dernier propriétaire, shifts à venir) rétablit tout et ne journalise rien.
        $journal = app(Journal::class);

        if ($creation) {
            $journal->enregistrer(Actions::UTILISATEUR_CREE, $acteur, $cible);

            // Événement pour les bundles (révision 3) : l'échec d'un écouteur ne défait pas la création.
            try {
                event(new EmployeCree($cible->id));
            } catch (Throwable $e) {
                Log::warning("Écouteur de EmployeCree en échec : {$e->getMessage()}");
            }
        } elseif ($champs !== []) {
            $journal->enregistrer(Actions::UTILISATEUR_MODIFIE, $acteur, $cible, null, ['champs' => $champs]);
        }

        if ($etat !== null) {
            $journal->enregistrer($etat, $acteur, $cible);
        }

        if ($creation) {
            // Réponse du broker ignorée : l'utilisateur est créé, le manager peut renvoyer le lien depuis « mot de passe oublié ».
            Password::sendResetLink(['email' => $cible->email]);
        }

        $this->redirectRoute('users.index', navigate: false);
    }

    /**
     * Magasins où l'acteur fixe les taux : `salaries.manage` (rôle global ou sur le magasin) dans son périmètre
     * de gestion des utilisateurs. Aucun autre magasin n'est affiché ni écrit, quoi que le client envoie.
     *
     * @return list<int>
     */
    private function magasinsTaux(): array
    {
        $perimetre = Permissions::storeIdsFor($this->utilisateur(), 'salaries.manage');
        $gerables = array_map('intval', $this->magasinsGerables($this->userId === null ? 'users.create' : 'users.update')->modelKeys());

        return $perimetre === null ? $gerables : array_values(array_intersect($gerables, $perimetre));
    }

    /** Préremplit le taux en vigueur aujourd'hui de chaque magasin géré (la date d'effet proposée est aujourd'hui). */
    private function preparerTaux(?User $cible): void
    {
        $couts = app(CoutShift::class);
        $semaines = app(SemaineMagasin::class);

        foreach (Store::query()->whereIn('id', $this->magasinsTaux())->get() as $store) {
            $aujourdhui = $semaines->aujourdhui($store);
            $actuel = $cible === null ? null : $couts->tauxAu($cible->id, $store->id, $aujourdhui);

            $this->taux[$store->id] = $actuel === null ? '' : (string) $actuel;
            $this->taux_date[$store->id] = $aujourdhui;

            if ($this->tt_magasin === '') {
                $this->tt_magasin = (string) $store->id;
                $this->tt_date = $aujourdhui;
            }
        }
    }

    /**
     * @param  Collection<int, Store>  $gerables
     * @param  list<int>  $choisis
     * @param  array<int|string, string|null>  $montants
     * @param  array<int|string, string|null>  $dates
     */
    private function enregistrerTaux(User $acteur, User $cible, TauxHoraires $tauxHoraires, Collection $gerables, array $choisis, array $montants, array $dates): void
    {
        $permis = $this->magasinsTaux();

        foreach ($gerables as $store) {
            $montant = trim((string) ($montants[$store->id] ?? ''));

            if (! in_array($store->id, $choisis, true) || ! in_array($store->id, $permis, true) || $montant === '') {
                continue;
            }

            $jour = trim((string) ($dates[$store->id] ?? ''));
            $tauxHoraires->definir($acteur, $cible, $store, (int) $montant, $jour !== '' ? $jour : app(SemaineMagasin::class)->aujourdhui($store));
        }
    }

    /**
     * Fixe le taux d'un type de shift pour l'employé édité (action distincte de l'enregistrement du formulaire).
     * Réautorisé ici : employé rechargé en base, magasin dans le périmètre `salaries.manage`, type actif proposé dans ce magasin.
     */
    public function enregistrerTauxType(UserAccess $acces, TauxHoraires $tauxHoraires): void
    {
        abort_if($this->userId === null, 404);

        $acteur = $this->utilisateur();
        $cible = User::query()->findOrFail($this->userId);
        abort_unless($acces->peutGerer($acteur, $cible, 'users.update'), 403);

        $permis = $this->magasinsTaux();
        abort_if($permis === [], 403);

        $this->validate([
            'tt_magasin' => ['required', Rule::in(array_map('strval', $permis))],
            'tt_type' => ['required', 'integer'],
            'tt_montant' => ['required', 'integer', 'min:0', 'max:10000000'],
            'tt_date' => ['bail', 'required', 'date_format:Y-m-d', function (string $attribut, mixed $valeur, Closure $echec): void {
                if (Carbon::createFromFormat('Y-m-d', (string) $valeur)->format('Y-m-d') !== $valeur) {
                    $echec(__('validation.date_format', ['attribute' => $attribut, 'format' => 'Y-m-d']));
                }
            }],
        ]);

        $store = Store::query()->findOrFail((int) $this->tt_magasin);
        $type = ShiftType::query()->visiblesPour($store->id)->find((int) $this->tt_type);

        if ($type === null || ! $cible->stores()->whereKey($store->id)->exists()) {
            $this->addError('tt_type', __('users.type_rate_invalid'));

            return;
        }

        try {
            $tauxHoraires->definirPourType($acteur, $cible, $store, $type, (int) $this->tt_montant, $this->tt_date);
        } catch (AuthorizationException) {
            abort(403);
        } finally {
            Permissions::flush();
        }

        $this->tt_montant = '';
        session()->flash('statut-taux-type', __('users.type_rate_saved'));
    }

    /**
     * Types proposés pour le magasin choisi, et derniers taux par type (lecture seule).
     *
     * @return array{0: \Illuminate\Support\Collection<int, ShiftType>, 1: Collection<int, TauxHoraireType>}
     */
    private function tauxParType(): array
    {
        $magasin = (int) $this->tt_magasin;

        if ($this->userId === null || ! in_array($magasin, $this->magasinsTaux(), true)) {
            return [collect(), new Collection];
        }

        $store = Store::query()->findOrFail($magasin);
        $types = ShiftType::query()->visiblesPour($store->id)->orderBy('ordre')->orderBy('id')->get();

        return [$types, app(TauxHoraires::class)->historiqueParType(User::query()->findOrFail($this->userId), $store)];
    }

    /**
     * Affecte aux magasins choisis (dans le périmètre de l'acteur seulement) et aligne les rôles.
     *
     * @param  Collection<int, Store>  $gerables
     * @param  list<int>  $choisis
     * @param  array<int|string, string|null>  $rolesChoisis
     */
    private function synchroniserMagasinsEtRoles(User $acteur, User $cible, RoleAssigner $assigner, Collection $gerables, array $choisis, array $rolesChoisis): void
    {
        $actuels = array_map('intval', $cible->stores()->pluck('stores.id')->all());
        $perimetre = array_map('intval', $gerables->modelKeys());

        $aAjouter = array_diff($choisis, $actuels);
        $aRetirer = array_diff(array_intersect($actuels, $perimetre), $choisis);

        if ($aAjouter !== []) {
            $cible->stores()->attach($aAjouter);
        }
        if ($aRetirer !== []) {
            $cible->stores()->detach($aRetirer);
        }

        foreach ($choisis as $storeId) {
            $this->reconcilier($assigner, $acteur, $cible, $storeId, (string) ($rolesChoisis[$storeId] ?? ''));
        }
        // Un magasin retiré emporte ses rôles.
        foreach ($aRetirer as $storeId) {
            $this->reconcilier($assigner, $acteur, $cible, $storeId, '');
        }
    }

    /** Aligne les rôles de la cible sur le périmètre donné (null = global) : au plus le rôle voulu. */
    private function reconcilier(RoleAssigner $assigner, User $acteur, User $cible, ?int $storeId, string $roleVoulu): void
    {
        $existants = RoleAssignment::query()
            ->where('user_id', $cible->id)
            ->when($storeId === null, fn ($q) => $q->whereNull('store_id'), fn ($q) => $q->where('store_id', $storeId))
            ->pluck('role_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $voulu = $roleVoulu === '' ? null : (int) $roleVoulu;

        foreach ($existants as $roleId) {
            if ($roleId !== $voulu) {
                $assigner->retirer($acteur, $cible, Role::query()->findOrFail($roleId), $storeId);
            }
        }

        if ($voulu !== null && ! in_array($voulu, $existants, true)) {
            $assigner->attribuer($acteur, $cible, Role::query()->findOrFail($voulu), $storeId);
        }
    }

    private function nullSiVide(mixed $valeur): ?string
    {
        $texte = trim((string) $valeur);

        return $texte === '' ? null : $texte;
    }

    /**
     * Magasins que l'acteur peut affecter (périmètre de la permission).
     *
     * @return Collection<int, Store>
     */
    private function magasinsGerables(string $cle): Collection
    {
        $perimetre = Permissions::storeIdsFor($this->utilisateur(), $cle);

        return Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();
    }

    /**
     * Derniers taux par magasin (lecture seule), pour les magasins où l'acteur gère les taux.
     *
     * @param  Collection<int, Store>  $gerables
     * @return array<int, Collection<int, TauxHoraire>>
     */
    private function historiques(Collection $gerables): array
    {
        if ($this->userId === null) {
            return [];
        }

        $cible = User::query()->findOrFail($this->userId);
        $historiques = [];

        foreach ($gerables->whereIn('id', $this->magasinsTaux()) as $store) {
            $historiques[$store->id] = app(TauxHoraires::class)->historique($cible, $store);
        }

        return $historiques;
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'nom' => __('users.name'),
            'email' => __('users.email'),
            'code_employe' => __('users.employee_code'),
            'magasins' => __('users.stores'),
            'magasins.*' => __('users.stores'),
            'roles_magasin.*' => __('users.roles'),
            'role_global' => __('users.role_global'),
            'taux.*' => __('users.hourly_rate'),
            'taux_date.*' => __('users.rate_effective_from'),
            'tt_magasin' => __('users.stores'),
            'tt_type' => __('users.type_rate_type'),
            'tt_montant' => __('users.hourly_rate'),
            'tt_date' => __('users.rate_effective_from'),
        ];
    }

    public function render(): View
    {
        $acteur = $this->utilisateur();
        $cle = $this->userId === null ? 'users.create' : 'users.update';
        $gerables = $this->magasinsGerables($cle);
        $tousRoles = Role::query()->orderBy('nom')->get();

        // Seuls les rôles que l'acteur détient lui-même dans le périmètre visé sont proposés (pas d'escalade).
        $rolesParMagasin = [];
        foreach ($gerables as $store) {
            $rolesParMagasin[$store->id] = $tousRoles->filter(fn (Role $role): bool => Permissions::allowsAll($acteur, $role->permissions(), $store->id))->values();
        }

        $global = Permissions::storeIdsFor($acteur, $cle) === null;
        [$typesTaux, $historiqueTypes] = $this->tauxParType();

        return view('livewire.users.form', [
            'cible' => $this->userId === null ? null : User::query()->find($this->userId),
            'gerables' => $gerables,
            'rolesParMagasin' => $rolesParMagasin,
            'rolesGlobaux' => $global ? $tousRoles->filter(fn (Role $role): bool => Permissions::allowsAll($acteur, $role->permissions(), null))->values() : collect(),
            'global' => $global,
            'magasinsTaux' => $this->magasinsTaux(),
            'historiques' => $this->historiques($gerables),
            'typesTaux' => $typesTaux,
            'historiqueTypes' => $historiqueTypes,
        ])->layout('layouts.app', ['titre' => $this->userId === null ? __('users.create_title') : __('users.edit_title')]);
    }
}
