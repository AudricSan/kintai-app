@component('layouts.app', ['titre' => config('app.name')])
    <h1>{{ config('app.name') }}</h1>

    @auth
        <p>{{ __('auth.welcome', ['nom' => auth()->user()->nom]) }}</p>
        <livewire:auth.logout />

        {{-- Widgets déclarés par les bundles actifs sur l'organisation, filtrés par permission. --}}
        @php($widgets = app(\App\Plugins\BundleSurface::class)->widgetsPour(auth()->user()))
        @if ($widgets !== [])
            <section class="widgets" aria-label="{{ __('ui.widgets') }}">
                @foreach ($widgets as $widget)
                    <div class="widget">{{ $widget }}</div>
                @endforeach
            </section>
        @endif
    @else
        <p><a href="{{ route('login') }}">{{ __('auth.login_button') }}</a></p>
    @endauth
@endcomponent
