<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\RoleAssignment;
use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Gestion des organisations par le super-admin SaaS : liste, création (avec son premier propriétaire),
 * suspension et réactivation. Jamais de suppression (destructive : hors périmètre) ni d'accès aux données
 * d'une organisation. Chaque action est journalisée avec l'identité du super-admin.
 */
final class OrganisationsController extends Controller
{
    public function index(Request $request): View
    {
        $creee = is_string($request->query('cree')) ? Organization::query()->find($request->query('cree')) : null;

        return view('super-admin.organisations.index', [
            'organisations' => Organization::query()->orderBy('nom')->get(),
            'creee' => $creee instanceof Organization ? __($request->query('courriel') === '1' ? 'super.created_mail_sent' : 'super.created_mail_failed', ['nom' => $creee->nom]) : null,
        ]);
    }

    public function create(): View
    {
        return view('super-admin.organisations.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{1,39}$/', Rule::unique('organizations', 'slug')],
            'domaine' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', Rule::unique('organizations', 'domaine'), Rule::notIn(array_map('strtolower', (array) config('tenancy.central_domains')))],
            'proprietaire_nom' => ['required', 'string', 'max:255'],
            'proprietaire_email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $organisation = Organization::create([
            'nom' => $donnees['nom'],
            'slug' => $donnees['slug'],
            'domaine' => $donnees['domaine'],
        ]);

        $this->journaliser('organisation créée', $organisation);

        // Premier propriétaire : compte sans mot de passe connu, qui choisit le sien par le lien reçu par e-mail.
        $envoye = $organisation->run(function () use ($donnees): bool {
            $proprietaire = User::query()->create([
                'nom' => $donnees['proprietaire_nom'],
                'email' => Str::lower($donnees['proprietaire_email']),
                'password' => Str::random(64),
            ]);
            RoleAssignment::grantOwner($proprietaire);

            try {
                return Password::sendResetLink(['email' => $proprietaire->email]) === Password::RESET_LINK_SENT;
            } catch (Throwable $e) {
                // Une panne d'envoi n'annule pas la création : le propriétaire peut demander le lien depuis la page de connexion.
                Log::warning("Lien de réinitialisation non envoyé au premier propriétaire : {$e->getMessage()}");

                return false;
            }
        });

        // Pas de message flash ici : créer une organisation puis y entrer (`run()`) fait oublier le Store de session de la
        // requête (StoresTenancyBootstrapper), donc un flash ne serait jamais enregistré. Le résultat passe dans l'adresse
        // (identifiant de l'organisation créée, lu en base à l'affichage : aucun texte venu du client n'est affiché).
        return redirect()->route('super.organisations', ['cree' => $organisation->getTenantKey(), 'courriel' => $envoye ? 1 : 0]);
    }

    /** Page de confirmation (sans JavaScript) : suspendre coupe l'accès de tous les utilisateurs de l'organisation. */
    public function confirmerSuspension(string $organisation): View
    {
        return view('super-admin.organisations.suspendre', ['organisation' => $this->trouver($organisation)]);
    }

    public function suspendre(Request $request, string $organisation): RedirectResponse
    {
        $cible = $this->trouver($organisation);
        $cible->update(['statut' => Organization::STATUT_SUSPENDED]);
        $this->journaliser('organisation suspendue', $cible);

        $request->session()->flash('statut', __('super.suspended', ['nom' => $cible->nom]));

        return redirect()->route('super.organisations');
    }

    public function reactiver(Request $request, string $organisation): RedirectResponse
    {
        $cible = $this->trouver($organisation);
        $cible->update(['statut' => Organization::STATUT_ACTIVE]);
        $this->journaliser('organisation réactivée', $cible);

        $request->session()->flash('statut', __('super.reactivated', ['nom' => $cible->nom]));

        return redirect()->route('super.organisations');
    }

    /** Une organisation inexistante répond 404 (l'identifiant vient de l'URL, jamais d'une confiance implicite). */
    private function trouver(string $identifiant): Organization
    {
        return Organization::query()->findOrFail($identifiant);
    }

    private function journaliser(string $action, Organization $organisation): void
    {
        $admin = Auth::guard('super_admin')->user();

        Log::info("Super-admin : {$action}.", [
            'super_admin' => $admin instanceof SuperAdmin ? $admin->id : null,
            'organisation' => $organisation->getTenantKey(),
            'slug' => $organisation->slug,
        ]);
    }
}
