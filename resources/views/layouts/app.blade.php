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
    </head>
    <body>
        <a class="skip-link" href="#contenu">{{ __('ui.skip_to_content') }}</a>

        <header class="site-header">
            <a class="site-header__brand" href="{{ route('home') }}">{{ tenant()?->nom ?? config('app.name') }}</a>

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
                @permission('shifts.view')<a href="{{ route('planning.index') }}">{{ __('planning.title') }}</a>@endpermission
                @permission('shifts.view')<a href="{{ route('shifts.index') }}">{{ __('shifts.title') }}</a>@endpermission
                <a href="{{ route('availabilities.edit') }}">{{ __('availabilities.title') }}</a>
                {{-- Demandes : seulement si l'utilisateur peut en déposer ou en traiter (types des bundles actifs). --}}
                @php($moteurDemandes = app(\App\Demandes\MoteurDemandes::class))
                @if ($moteurDemandes->typesDepotables(auth()->user()) !== [])<a href="{{ route('demandes.index') }}">{{ __('requests.my_title') }}</a>@endif
                @if ($moteurDemandes->peutTraiterQuelqueChose(auth()->user()))<a href="{{ route('demandes.pending') }}">{{ __('requests.pending_title') }} ({{ $moteurDemandes->aTraiter(auth()->user())->count() }})</a>@endif
                @php($nonLues = auth()->user()->unreadNotifications()->count())
                <a href="{{ route('notifications.index') }}">{{ __('notifications.title') }}@if ($nonLues > 0) ({{ $nonLues }})@endif</a>
                {{-- Entrées déclarées par les bundles actifs sur l'organisation, filtrées par permission. --}}
                @foreach (app(\App\Plugins\BundleSurface::class)->navigationPour(auth()->user()) as $entree)
                    <a href="{{ $entree['url'] }}">{{ $entree['libelle'] }}</a>
                @endforeach
                {{-- Administration regroupée par tâche (magasins, utilisateurs, rôles, bundles, licence...) : une seule entrée. --}}
                @if (app(\App\Admin\MenuAdministration::class)->aDesEntrees(auth()->user()))<a href="{{ route('admin.home') }}">{{ __('admin.title') }}</a>@endif
            </nav>
        @endauth

        <main id="contenu" class="site-main{{ ($large ?? false) ? ' site-main--large' : '' }}">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
