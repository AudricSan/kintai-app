@component('layouts.app', ['titre' => __('settings.maintenance_title')])
    <h1>{{ __('settings.maintenance_title') }}</h1>
    <p role="status">{{ $message }}</p>
    <p><a href="{{ route('login') }}">{{ __('settings.maintenance_login') }}</a></p>
@endcomponent
