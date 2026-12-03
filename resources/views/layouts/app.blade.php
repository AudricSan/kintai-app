<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <title>{{ $titre ?? config('app.name') }}</title>
        {{-- Vite et Livewire reçoivent le nonce CSP de la requête (Vite::useCspNonce). --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body>
        <a class="skip-link" href="#contenu">{{ __('ui.skip_to_content') }}</a>

        <header class="site-header">
            <a class="site-header__brand" href="{{ route('home') }}">{{ config('app.name') }}</a>

            <nav class="site-header__tools" aria-label="{{ __('ui.main_nav') }}">
                <x-language-switcher />
                <button class="button button--ghost" type="button" data-theme-toggle>{{ __('ui.theme_toggle') }}</button>
            </nav>
        </header>

        <main id="contenu" class="site-main">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
