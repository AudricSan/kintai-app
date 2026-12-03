<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <title>{{ __('pwa.offline_title') }}</title>
        @vite(['resources/css/app.css'])
    </head>
    <body>
        {{-- Page mise en cache par le service worker : publique, identique pour tous, sans donnée d'utilisateur. --}}
        <main class="site-main">
            <h1>{{ __('pwa.offline_title') }}</h1>
            <p>{{ __('pwa.offline_text') }}</p>
            <p><a class="button" href="{{ route('home', [], false) }}">{{ __('pwa.offline_retry') }}</a></p>
        </main>
    </body>
</html>
