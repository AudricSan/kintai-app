<?php

use App\Http\Controllers\LocaleController;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::post('/langue', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware('guest')->group(function (): void {
    Route::livewire('/connexion', Login::class)->name('login');
    Route::livewire('/mot-de-passe-oublie', ForgotPassword::class)->name('password.request');
    Route::livewire('/reinitialisation/{token}', ResetPassword::class)->name('password.reset');
});
