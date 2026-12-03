@component('layouts.app', ['titre' => config('app.name')])
    <h1>{{ config('app.name') }}</h1>

    @auth
        <p>{{ __('auth.welcome', ['nom' => auth()->user()->nom]) }}</p>
        <livewire:auth.logout />

        {{-- Tableau de bord : widgets du noyau (filtrés par les droits de l'utilisateur), puis ceux des bundles actifs. --}}
        @php($tableau = app(\App\Dashboard\TableauDeBord::class))
        @php($absences = $tableau->absencesDuJour(auth()->user()))
        @php($aTraiter = $tableau->demandesATraiter(auth()->user()))
        @php($widgets = app(\App\Plugins\BundleSurface::class)->widgetsPour(auth()->user()))
        <section class="widgets" aria-label="{{ __('ui.widgets') }}">
            @include('dashboard.shifts', ['groupes' => $tableau->shiftsDuJour(auth()->user())])
            @if (app(\App\Demandes\MoteurDemandes::class)->peutTraiterQuelqueChose(auth()->user()))
                @include('dashboard.demandes', $aTraiter)
            @endif
            @if ($absences !== [])
                @include('dashboard.absences', ['absences' => $absences])
            @endif
            @foreach ($widgets as $widget)
                <div class="widget">{{ $widget }}</div>
            @endforeach
        </section>
    @else
        <p><a href="{{ route('login') }}">{{ __('auth.login_button') }}</a></p>
    @endauth
@endcomponent
