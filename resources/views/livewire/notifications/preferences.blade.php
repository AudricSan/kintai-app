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
                @foreach ($types as $type)
                    <tr wire:key="type-{{ $type->value }}">
                        <th scope="row">{{ __('notifications.type.'.$type->value) }}</th>
                        <td><input type="checkbox" wire:model="prefs.{{ $type->value }}.in_app" aria-label="{{ __('notifications.channel_app') }} : {{ __('notifications.type.'.$type->value) }}"></td>
                        <td><input type="checkbox" wire:model="prefs.{{ $type->value }}.email" aria-label="{{ __('notifications.channel_email') }} : {{ __('notifications.type.'.$type->value) }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <button class="button" type="submit">{{ __('ui.save') }}</button>
    </form>
</div>
