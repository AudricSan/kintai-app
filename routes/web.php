<?php

use Illuminate\Support\Facades\Route;

// Toutes les routes applicatives passent par la résolution de l'organisation.
Route::middleware('organization')->group(function () {
    Route::get('/', function () {
        return view('welcome');
    });
});
