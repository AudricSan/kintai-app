<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connexion du super-admin (garde `super_admin`, identité centrale). Même discipline que la connexion des
 * organisations : plafond par identifiant et par IP, même message pour un compte inconnu, désactivé ou au
 * mauvais mot de passe (pas d'énumération), session régénérée.
 */
final class ConnexionController extends Controller
{
    public const MAX_TENTATIVES = 5;

    public const MAX_TENTATIVES_IP = 20;

    public function show(): View|RedirectResponse
    {
        if (Auth::guard('super_admin')->check()) {
            return redirect()->route('super.organisations');
        }

        return view('super-admin.connexion');
    }

    public function store(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = Str::lower(trim($donnees['email']));
        $cle = 'super-admin|'.Str::transliterate($email).'|'.$request->ip();
        $cleIp = 'super-admin-ip|'.$request->ip();

        foreach ([[$cle, self::MAX_TENTATIVES], [$cleIp, self::MAX_TENTATIVES_IP]] as [$limite, $maximum]) {
            if (RateLimiter::tooManyAttempts($limite, $maximum)) {
                throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($limite)])]);
            }
        }

        if (! Auth::guard('super_admin')->attempt(['email' => $email, 'password' => $donnees['password'], 'actif' => true])) {
            RateLimiter::hit($cle, 60);
            RateLimiter::hit($cleIp, 900);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($cle);
        $request->session()->regenerate();

        return redirect()->intended(route('super.organisations'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('super_admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('super.login');
    }
}
