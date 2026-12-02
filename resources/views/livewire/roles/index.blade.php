<div>
    <h1>{{ __('roles.title') }}</h1>

    <div class="toolbar">
        <a class="button" href="{{ route('roles.create') }}">{{ __('roles.create_button') }}</a>
    </div>

    @error('suppression') <p role="alert">{{ $message }}</p> @enderror

    <table class="table">
        <thead>
            <tr>
                <th scope="col">{{ __('roles.name') }}</th>
                <th scope="col">{{ __('roles.slug') }}</th>
                <th scope="col">{{ __('ui.actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($roles as $role)
                <tr wire:key="role-{{ $role->id }}">
                    <td>{{ $role->nom }}</td>
                    <td>{{ $role->slug }}</td>
                    <td>
                        @if (! $role->systeme)
                            <a href="{{ route('roles.edit', $role) }}">{{ __('ui.edit') }}</a>
                            <button class="button" type="button" wire:click="supprimer({{ $role->id }})" wire:confirm="{{ __('roles.confirm_delete') }}">{{ __('ui.delete') }}</button>
                        @else
                            {{ __('roles.system') }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
