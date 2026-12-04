<div>
    <h1>{{ __('notifications.preferences_title') }}</h1>

    <p>{{ __('notifications.preferences_hint') }}</p>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    <form wire:submit="enregistrer">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('notifications.preference_type') }}</th>
                    <th scope="col">{{ __('notifications.channel_app') }}</th>
                    <th scope="col">{{ __('notifications.channel_email') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($types as $cle => $libelle)
                    <tr wire:key="type-{{ $cle }}">
                        <th scope="row">{{ __($libelle) }}</th>
                        <td><input type="checkbox" wire:model="prefs.{{ $cle }}.in_app" aria-label="{{ __('notifications.channel_app') }} : {{ __($libelle) }}"></td>
                        <td><input type="checkbox" wire:model="prefs.{{ $cle }}.email" aria-label="{{ __('notifications.channel_email') }} : {{ __($libelle) }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <button class="button" type="submit">{{ __('ui.save') }}</button>
    </form>
</div>
