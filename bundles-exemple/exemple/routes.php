<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kintai\Bundles\Exemple\Http\ExempleController;

// Chargé dans le groupe du noyau : préfixe /extensions/exemple, noms bundle.exemple.*, middlewares web, auth et bundle.
Route::get('/', ExempleController::class)->middleware('permission:exemple.view')->name('index');
