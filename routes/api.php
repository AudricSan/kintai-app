<?php

use App\Http\Controllers\Api\V1\ActiviteController;
use App\Http\Controllers\Api\V1\DemandesController;
use App\Http\Controllers\Api\V1\DisponibilitesController;
use App\Http\Controllers\Api\V1\MagasinsController;
use App\Http\Controllers\Api\V1\MoiController;
use App\Http\Controllers\Api\V1\ShiftsController;
use App\Http\Controllers\Api\V1\TypesDeShiftController;
use App\Http\Controllers\Api\V1\UtilisateursController;
use App\Http\Controllers\CronController;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

// API REST v1 : sans session, jeton Bearer d'un utilisateur de l'organisation (résolue d'abord : le jeton vit dans
// sa base). Les droits sont ceux, vivants, de l'utilisateur du jeton ; un jeton « lecture seule » ne peut rien écrire.
// Doc : docs/api-v1.md. Les bundles ajoutent leurs routes sous /api/v1/extensions/<slug> (contrat, révision 2).
Route::prefix('v1')->name('api.v1.')->middleware([ResolveOrganization::class, 'auth:api', 'throttle:api', 'jeton.ecriture'])->group(function (): void {
    Route::get('/moi', [MoiController::class, 'show'])->name('moi');

    // Journal d'activité : lecture seule, rôle global `admin.activity` (revérifié par le contrôleur).
    Route::get('/activity', [ActiviteController::class, 'index'])->middleware('permission:admin.activity')->name('activity.index');

    Route::get('/magasins', [MagasinsController::class, 'index'])->middleware('permission:stores.view')->name('stores.index');
    Route::get('/magasins/{id}', [MagasinsController::class, 'show'])->middleware('permission:stores.view')->whereNumber('id')->name('stores.show');

    Route::get('/utilisateurs', [UtilisateursController::class, 'index'])->middleware('permission:users.view')->name('users.index');
    Route::get('/utilisateurs/{id}', [UtilisateursController::class, 'show'])->middleware('permission:users.view')->whereNumber('id')->name('users.show');

    Route::get('/types-de-shift', [TypesDeShiftController::class, 'index'])->middleware('permission:shift_types.view')->name('shift-types.index');
    Route::get('/types-de-shift/{id}', [TypesDeShiftController::class, 'show'])->middleware('permission:shift_types.view')->whereNumber('id')->name('shift-types.show');

    Route::get('/shifts', [ShiftsController::class, 'index'])->middleware('permission:shifts.view')->name('shifts.index');
    Route::get('/shifts/couts', [ShiftsController::class, 'couts'])->middleware('permission:shifts.view')->name('shifts.couts');
    Route::post('/shifts', [ShiftsController::class, 'store'])->middleware('permission:shifts.create')->name('shifts.store');
    Route::get('/shifts/{id}', [ShiftsController::class, 'show'])->middleware('permission:shifts.view')->whereNumber('id')->name('shifts.show');
    Route::patch('/shifts/{id}', [ShiftsController::class, 'update'])->middleware('permission:shifts.update')->whereNumber('id')->name('shifts.update');
    Route::delete('/shifts/{id}', [ShiftsController::class, 'destroy'])->middleware('permission:shifts.delete')->whereNumber('id')->name('shifts.destroy');

    // Chacun lit ses propres disponibilités ; celles des autres selon `shifts.view` (voir le contrôleur).
    Route::get('/disponibilites', [DisponibilitesController::class, 'index'])->name('availabilities.index');

    // Demandes : pas de permission de route (elles dépendent du type et du magasin), le moteur revérifie.
    Route::get('/demandes', [DemandesController::class, 'index'])->name('requests.index');
    Route::get('/demandes/{id}', [DemandesController::class, 'show'])->whereNumber('id')->name('requests.show');
    Route::post('/demandes/{id}/approuver', [DemandesController::class, 'approuver'])->whereNumber('id')->name('requests.approve');
    Route::post('/demandes/{id}/refuser', [DemandesController::class, 'refuser'])->whereNumber('id')->name('requests.refuse');
});

// Ordonnanceur externe : route CENTRALE (aucune organisation, la sauvegarde couvre toute l'installation), jeton Bearer
// KINTAI_CRON_TOKEN seulement, 404 s'il n'est pas réglé. Listée dans RouteGuardTest.
Route::post('/cron/sauvegarde', [CronController::class, 'sauvegarde'])->middleware('throttle:10,1')->name('api.cron.backup');
