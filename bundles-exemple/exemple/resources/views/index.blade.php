@component('layouts.app', ['titre' => __('exemple.title')])
    <h1>{{ __('exemple.title') }}</h1>
    <p>{{ __('exemple.intro') }}</p>

    <ul>
        @forelse ($notes as $note)
            <li>{{ $note->texte }}</li>
        @empty
            <li>{{ __('exemple.empty') }}</li>
        @endforelse
    </ul>
@endcomponent
