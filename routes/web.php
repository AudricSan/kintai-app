<?php

use Illuminate\Support\Facades\Route;

// Le groupe `web` applique déjà la résolution de l'organisation (bootstrap/app.php).
Route::get('/', function () {
    return view('welcome');
});
