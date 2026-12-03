<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <meta name="robots" content="noindex">
        <title>{{ $titre ?? __('super.title') }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#contenu">{{ __('ui.skip_to_content') }}</a>

        {{-- Espace central de la plateforme : aucune donnée d'organisation, pas de sélecteur de langue (route d'organisation). --}}
        <header class="site-header">
            <a class="site-header__brand" href="{{ route('super.organisations') }}">{{ config('app.name') }} · {{ __('super.title') }}</a>

            <nav class="site-header__tools" aria-label="{{ __('ui.main_nav') }}">
                <button class="button button--ghost" type="button" data-theme-toggle>{{ __('ui.theme_toggle') }}</button>
                @if (auth('super_admin')->check())
                    <form method="post" action="{{ route('super.logout') }}">
                        @csrf
                        <button class="button button--ghost" type="submit">{{ __('super.logout') }}</button>
                    </form>
                @endif
            </nav>
        </header>

        <main id="contenu" class="site-main">
            @if (session('statut'))
                <p role="status">{{ session('statut') }}</p>
            @endif

            {{ $slot }}
        </main>
    </body>
</html>
