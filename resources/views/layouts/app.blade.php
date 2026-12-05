<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <title>{{ $titre ?? config('app.name') }}</title>
        {{-- Application installable : manifeste, couleur de barre et adresse du service worker (enregistré par app.js). --}}
        <link rel="manifest" href="{{ route('pwa.manifest', [], false) }}">
        <meta name="theme-color" content="#1d4ed8">
        <link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
        <meta name="kintai-sw" content="{{ route('pwa.sw', [], false) }}">
        {{-- Vite et Livewire reçoivent le nonce CSP de la requête (Vite::useCspNonce). --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
        {{-- Palette de l'organisation : valeurs #rrggbb validées, feuille servie avec le nonce CSP (aucun attribut de style en ligne). --}}
        @if ($paletteCss = app(\App\Apparence\Palette::class)->css())<style nonce="{{ csp_nonce() }}">{!! $paletteCss !!}</style>@endif
    </head>
    <body>
        <a class="skip-link" href="#contenu">{{ __('ui.skip_to_content') }}</a>

        <header class="site-header">
            <a class="site-header__brand" href="{{ route('home') }}">{{ config('app.name') }}</a>

            <nav class="site-header__tools" aria-label="{{ __('ui.main_nav') }}">
                @auth
                    <a class="user-chip" href="{{ route('profile.edit') }}" title="{{ __('profile.title') }}"><x-avatar :user="auth()->user()" /> <span>{{ auth()->user()->nom }}</span></a>
                @endauth
                <x-language-switcher />
                <button class="button button--ghost" type="button" data-theme-toggle>{{ __('ui.theme_toggle') }}</button>
            </nav>
        </header>

        @auth
            {{-- Entrées filtrées par permission détenue dans au moins un périmètre ; chaque écran revérifie par magasin. --}}
            <nav class="site-nav" aria-label="{{ __('ui.menu') }}">
                @foreach (app(\App\Apparence\MenuPrincipal::class)->pour(auth()->user()) as $entree)
                    <a href="{{ $entree['url'] }}">{{ $entree['libelle'] }}</a>
                @endforeach
            </nav>
        @endauth

        @if (! request()->routeIs('admin.onboarding') && \App\Http\Middleware\OrientVersOnboarding::configurationAFinir(auth()->user()))
            <aside class="onboarding-banner" role="status" aria-label="{{ __('onboarding.banner_label') }}">
                <p class="onboarding-banner__text">{{ __('onboarding.banner_text') }}</p>
                <a class="button onboarding-banner__action" href="{{ route('admin.onboarding') }}">{{ __('onboarding.banner_action') }}</a>
            </aside>
        @endif

        <main id="contenu" class="site-main{{ ($large ?? false) ? ' site-main--large' : '' }}">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
