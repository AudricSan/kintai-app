@component('layouts.app', ['titre' => config('app.name')])
    <h1>{{ config('app.name') }}</h1>

    @auth
        <p>{{ __('auth.welcome', ['nom' => auth()->user()->nom]) }}</p>
        <livewire:auth.logout />
    @else
        <p><a href="{{ route('login') }}">{{ __('auth.login_button') }}</a></p>
    @endauth
@endcomponent
