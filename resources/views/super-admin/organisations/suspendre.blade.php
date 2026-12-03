@component('layouts.super-admin', ['titre' => __('super.suspend_title')])
    <h1>{{ __('super.suspend_title') }}</h1>

    <p>{{ __('super.suspend_warning', ['nom' => $organisation->nom, 'domaine' => (string) $organisation->domaine]) }}</p>

    <form method="post" action="{{ route('super.organisations.suspend.confirm', $organisation->getTenantKey()) }}">
        @csrf
        <button class="button" type="submit">{{ __('super.suspend_confirm') }}</button>
        <a href="{{ route('super.organisations') }}">{{ __('ui.cancel') }}</a>
    </form>
@endcomponent
