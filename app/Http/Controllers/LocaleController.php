<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/** Changement de langue : mémorisé sur l'utilisateur connecté, en session et en cookie. */
final class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $locale = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(SetLocale::supported()))],
        ])['locale'];

        $user = $request->user();
        if ($user instanceof User) {
            $user->forceFill(['locale' => $locale])->save();
        }

        $request->session()->put('locale', $locale);

        // Cookie d'un an, pour retrouver la langue d'un visiteur non connecté.
        return back()->withCookie(Cookie::make(SetLocale::COOKIE, $locale, 60 * 24 * 365));
    }
}
