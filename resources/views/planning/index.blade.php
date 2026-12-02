@component('layouts.app', ['titre' => __('planning.title'), 'large' => true])
    <h1>{{ __('planning.title') }}</h1>

    <x-planning.onglets actif="grille" :magasin="$config['magasin']" :date="$config['date']" />

    {{-- Îlot Vue (grille semaine/jour) : configuration et libellés en data-*, aucun script inline. --}}
    <div data-planning data-config="{{ json_encode($config, JSON_THROW_ON_ERROR) }}">
        <noscript><p>{{ __('planning.needs_script') }}</p></noscript>
    </div>
@endcomponent
