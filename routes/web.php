<?php

use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\ApparenceController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PlanningApiController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\SauvegardeTelechargementController;
use App\Http\Controllers\ShiftImportController;
use App\Http\Controllers\SuperAdmin\ConnexionController as SuperAdminConnexionController;
use App\Http\Controllers\SuperAdmin\OrganisationsController as SuperAdminOrganisationsController;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\Bundles as AdminBundles;
use App\Livewire\Admin\JetonsApi as AdminJetonsApi;
use App\Livewire\Admin\JournalActivite as AdminJournalActivite;
use App\Livewire\Admin\Licence as AdminLicence;
use App\Livewire\Admin\MisesAJour as AdminMisesAJour;
use App\Livewire\Admin\Onboarding as AdminOnboarding;
use App\Livewire\Admin\ReglagesCout as AdminReglagesCout;
use App\Livewire\Admin\SauvegardesEcran as AdminSauvegardes;
use App\Livewire\Admin\Webhooks as AdminWebhooks;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Availabilities\Edit as AvailabilitiesEdit;
use App\Livewire\Demandes\ATraiter as DemandesATraiter;
use App\Livewire\Demandes\Form as DemandesForm;
use App\Livewire\Demandes\Index as DemandesIndex;
use App\Livewire\Demandes\Show as DemandesShow;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Livewire\Notifications\Preferences as NotificationsPreferences;
use App\Livewire\Profil\Edit as ProfilEdit;
use App\Livewire\Roles\Form as RolesForm;
use App\Livewire\Roles\Index as RolesIndex;
use App\Livewire\Shifts\Form as ShiftsForm;
use App\Livewire\Shifts\Index as ShiftsIndex;
use App\Livewire\ShiftTypes\Form as ShiftTypesForm;
use App\Livewire\ShiftTypes\Index as ShiftTypesIndex;
use App\Livewire\Stores\Form as StoresForm;
use App\Livewire\Stores\Index as StoresIndex;
use App\Livewire\Users\Form as UsersForm;
use App\Livewire\Users\Index as UsersIndex;
use Illuminate\Support\Facades\Route;

// Espace du super-admin SaaS : routes centrales (aucune organisation résolue), domaines centraux et mode SaaS seulement
// (middleware `central`, 404 ailleurs). Contrôleurs Blade sans Livewire : les endpoints Livewire sont des routes d'organisation.
// Listées dans RouteGuardTest.
Route::prefix('super-admin')->name('super.')->middleware('central')->withoutMiddleware(ResolveOrganization::class)->group(function (): void {
    Route::get('/connexion', [SuperAdminConnexionController::class, 'show'])->name('login');
    Route::post('/connexion', [SuperAdminConnexionController::class, 'store'])->name('login.store');

    Route::middleware('super-admin')->group(function (): void {
        Route::get('/', fn () => redirect()->route('super.organisations'))->name('home');
        Route::post('/deconnexion', [SuperAdminConnexionController::class, 'destroy'])->name('logout');
        Route::get('/organisations', [SuperAdminOrganisationsController::class, 'index'])->name('organisations');
        Route::get('/organisations/creer', [SuperAdminOrganisationsController::class, 'create'])->name('organisations.create');
        Route::post('/organisations', [SuperAdminOrganisationsController::class, 'store'])->name('organisations.store');
        Route::get('/organisations/{organisation}/suspendre', [SuperAdminOrganisationsController::class, 'confirmerSuspension'])->name('organisations.suspend');
        Route::post('/organisations/{organisation}/suspendre', [SuperAdminOrganisationsController::class, 'suspendre'])->name('organisations.suspend.confirm');
        Route::post('/organisations/{organisation}/reactiver', [SuperAdminOrganisationsController::class, 'reactiver'])->name('organisations.reactivate');
    });
});

// PWA : manifeste, service worker (portée racine, servi par une route) et page hors ligne publique.
Route::get('/manifest.webmanifest', [PwaController::class, 'manifeste'])->name('pwa.manifest');
Route::get('/sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');
Route::get('/hors-ligne', [PwaController::class, 'horsLigne'])->name('pwa.offline');

// L'accueil est public mais c'est l'arrivée après la connexion (redirectIntended('/')) : il oriente aussi vers l'assistant.
Route::view('/', 'welcome')->middleware('onboarding')->name('home');
Route::post('/langue', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware('guest')->group(function (): void {
    Route::livewire('/connexion', Login::class)->name('login');
    Route::livewire('/mot-de-passe-oublie', ForgotPassword::class)->name('password.request');
    Route::livewire('/reinitialisation/{token}', ResetPassword::class)->name('password.reset');
});

Route::middleware(['auth', 'onboarding'])->group(function (): void {
    // `permission:` = détenue dans au moins un périmètre ; chaque composant revérifie par magasin.
    Route::livewire('/magasins', StoresIndex::class)->middleware('permission:stores.view')->name('stores.index');
    Route::livewire('/magasins/creer', StoresForm::class)->middleware('permission:stores.create')->name('stores.create');
    Route::livewire('/magasins/{store}', StoresForm::class)->middleware('permission:stores.update')->name('stores.edit');

    Route::livewire('/utilisateurs', UsersIndex::class)->middleware('permission:users.view')->name('users.index');
    Route::livewire('/utilisateurs/creer', UsersForm::class)->middleware('permission:users.create')->name('users.create');
    Route::livewire('/utilisateurs/{user}', UsersForm::class)->middleware('permission:users.update')->name('users.edit');

    // Avatar : fichier privé de l'organisation, servi après contrôle d'accès (aucun chemin fourni par le client).
    Route::get('/utilisateurs/{user}/avatar/{taille}', AvatarController::class)->whereNumber('user')->whereIn('taille', ['64', '256'])->name('avatars.show');

    // Profil : chacun ne modifie que le sien (l'utilisateur est celui de la session).
    Route::livewire('/profil', ProfilEdit::class)->name('profile.edit');

    Route::livewire('/types-de-shift', ShiftTypesIndex::class)->middleware('permission:shift_types.view')->name('shift-types.index');
    Route::livewire('/types-de-shift/creer', ShiftTypesForm::class)->middleware('permission:shift_types.manage')->name('shift-types.create');
    Route::livewire('/types-de-shift/{shiftType}', ShiftTypesForm::class)->middleware('permission:shift_types.manage')->name('shift-types.edit');

    Route::livewire('/shifts', ShiftsIndex::class)->middleware('permission:shifts.view')->name('shifts.index');
    Route::livewire('/shifts/creer', ShiftsForm::class)->middleware('permission:shifts.create')->name('shifts.create');
    // Import Excel : avant `/shifts/{shift}`, sinon « importer » serait lu comme un identifiant. Le magasin est revérifié (shifts.import) à chaque requête.
    Route::prefix('shifts/importer')->name('shifts.import.')->middleware('permission:shifts.import')->group(function (): void {
        Route::get('/', [ShiftImportController::class, 'formulaire'])->name('form');
        Route::post('/', [ShiftImportController::class, 'envoyer'])->name('upload');
        Route::get('/apercu', [ShiftImportController::class, 'apercu'])->name('preview');
        Route::post('/alias', [ShiftImportController::class, 'alias'])->name('alias');
        Route::post('/confirmer', [ShiftImportController::class, 'confirmer'])->name('confirm');
        Route::post('/annuler', [ShiftImportController::class, 'annuler'])->name('cancel');
    });

    Route::livewire('/shifts/{shift}', ShiftsForm::class)->middleware('permission:shifts.update')->name('shifts.edit');

    Route::get('/planning', [PlanningController::class, 'index'])->middleware('permission:shifts.view')->name('planning.index');
    Route::get('/planning/mois', [PlanningController::class, 'mois'])->middleware('permission:shifts.view')->name('planning.month');
    Route::get('/planning/impression', [PlanningController::class, 'impression'])->middleware('permission:shifts.view')->name('planning.print');

    // API interne de la grille de planning : session + CSRF, JSON. Le writer réautorise par magasin.
    Route::prefix('planning/api')->name('planning.api.')->group(function (): void {
        Route::get('/donnees', [PlanningApiController::class, 'donnees'])->middleware('permission:shifts.view')->name('donnees');
        Route::post('/shifts', [PlanningApiController::class, 'creer'])->middleware('permission:shifts.create')->name('shifts.creer');
        Route::patch('/shifts/{id}', [PlanningApiController::class, 'modifier'])->middleware('permission:shifts.update')->whereNumber('id')->name('shifts.modifier');
        Route::delete('/shifts/{id}', [PlanningApiController::class, 'supprimer'])->middleware('permission:shifts.delete')->whereNumber('id')->name('shifts.supprimer');
    });

    // Chacun ne modifie que ses propres disponibilités : pas de permission, l'utilisateur est celui de la session.
    Route::livewire('/disponibilites', AvailabilitiesEdit::class)->name('availabilities.edit');

    // Demandes (congés, échanges...) : pas de permission de route, elles dépendent du type et du magasin.
    // Chaque composant et le moteur revérifient à chaque action ; une demande invisible répond 404.
    Route::livewire('/demandes', DemandesIndex::class)->name('demandes.index');
    Route::livewire('/demandes/creer', DemandesForm::class)->name('demandes.create');
    Route::livewire('/demandes/a-traiter', DemandesATraiter::class)->name('demandes.pending');
    Route::livewire('/demandes/{id}', DemandesShow::class)->whereNumber('id')->name('demandes.show');
    Route::livewire('/demandes/{id}/modifier', DemandesForm::class)->whereNumber('id')->name('demandes.edit');

    // Notifications : chacun ne voit et ne règle que les siennes (l'utilisateur est celui de la session).
    Route::livewire('/notifications', NotificationsIndex::class)->name('notifications.index');
    Route::livewire('/notifications/preferences', NotificationsPreferences::class)->name('notifications.preferences');

    // Administration de l'installation : rôle global exigé par chaque composant, en plus de la permission de route.
    Route::prefix('administration')->name('admin.')->group(function (): void {
        Route::get('/', [AdministrationController::class, 'index'])->name('home');
        Route::middleware('permission:admin.appearance')->prefix('apparence')->name('appearance')->group(function (): void {
            Route::get('/', [ApparenceController::class, 'index'])->name('');
            Route::post('/palette', [ApparenceController::class, 'enregistrerPalette'])->name('.palette');
            Route::post('/palette/reinitialiser', [ApparenceController::class, 'reinitialiserPalette'])->name('.palette.reset');
            Route::post('/menu', [ApparenceController::class, 'enregistrerMenu'])->name('.menu');
            Route::post('/menu/reinitialiser', [ApparenceController::class, 'reinitialiserMenu'])->name('.menu.reset');
        });
        // Réglage d'organisation : la route admet `salaries.manage` n'importe où, le composant exige le rôle global.
        Route::livewire('/couts', AdminReglagesCout::class)->middleware('permission:salaries.manage')->name('costs');
        Route::livewire('/onboarding', AdminOnboarding::class)->middleware('permission:admin.onboarding')->name('onboarding');
        Route::livewire('/bundles', AdminBundles::class)->middleware('permission:admin.bundles')->name('bundles');
        Route::livewire('/sauvegardes', AdminSauvegardes::class)->middleware('permission:admin.backups')->name('backups');
        Route::get('/sauvegardes/{nom}/telecharger', SauvegardeTelechargementController::class)->middleware('permission:admin.backups')->name('backups.download');
        Route::livewire('/api', AdminJetonsApi::class)->middleware('permission:admin.api')->name('api');
        Route::livewire('/journal', AdminJournalActivite::class)->middleware('permission:admin.activity')->name('activity');
        Route::livewire('/webhooks', AdminWebhooks::class)->middleware('permission:admin.webhooks')->name('webhooks');
        Route::livewire('/licence', AdminLicence::class)->middleware('permission:admin.license')->name('license');
        Route::livewire('/mises-a-jour', AdminMisesAJour::class)->middleware('permission:admin.updates')->name('updates');
    });

    Route::middleware('permission:roles.manage')->group(function (): void {
        Route::livewire('/roles', RolesIndex::class)->name('roles.index');
        Route::livewire('/roles/creer', RolesForm::class)->name('roles.create');
        Route::livewire('/roles/{role}', RolesForm::class)->name('roles.edit');
    });
});
