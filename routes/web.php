<?php

use App\Http\Controllers\LocaleController;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Stores\Form as StoresForm;
use App\Livewire\Stores\Index as StoresIndex;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::post('/langue', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware('guest')->group(function (): void {
    Route::livewire('/connexion', Login::class)->name('login');
    Route::livewire('/mot-de-passe-oublie', ForgotPassword::class)->name('password.request');
    Route::livewire('/reinitialisation/{token}', ResetPassword::class)->name('password.reset');
});

Route::middleware('auth')->group(function (): void {
    Route::livewire('/magasins', StoresIndex::class)->name('stores.index');
    Route::livewire('/magasins/creer', StoresForm::class)->name('stores.create');
    Route::livewire('/magasins/{store}', StoresForm::class)->name('stores.edit');
});
