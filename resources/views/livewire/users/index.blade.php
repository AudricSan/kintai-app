<div>
    <h1>{{ __('users.title') }}</h1>

    <div class="toolbar">
        <div class="field">
            <label for="recherche">{{ __('ui.search') }}</label>
            <input id="recherche" type="search" wire:model.live.debounce.300ms="recherche">
        </div>

        <div class="field">
            <label for="magasin">{{ __('users.stores') }}</label>
            <select id="magasin" wire:model.live="magasin">
                <option value="">{{ __('users.all_stores') }}</option>
                @foreach ($magasins as $store)
                    <option value="{{ $store->id }}">{{ $store->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="role">{{ __('users.roles') }}</label>
            <select id="role" wire:model.live="role">
                <option value="">{{ __('users.all_roles') }}</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->id }}">{{ $role->nom }}</option>
                @endforeach
            </select>
        </div>

        @if ($peutCreer)
            <a class="button" href="{{ route('users.create') }}">{{ __('users.create_button') }}</a>
        @endif
    </div>

    @if ($users->isEmpty())
        <p>{{ __('users.empty') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('users.name') }}</th>
                    <th scope="col">{{ __('users.email') }}</th>
                    <th scope="col">{{ __('users.stores') }}</th>
                    <th scope="col">{{ __('users.roles') }}</th>
                    <th scope="col">{{ __('users.status') }}</th>
                    <th scope="col">{{ __('ui.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr wire:key="user-{{ $user->id }}">
                        <td><span class="user-chip"><x-avatar :user="$user" /> {{ $user->nom }}</span></td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->stores->pluck('nom')->implode(', ') }}</td>
                        <td>{{ $user->roles->pluck('nom')->unique()->implode(', ') }}</td>
                        <td>{{ $user->actif ? __('users.status_active') : __('users.status_inactive') }}</td>
                        <td>
                            @if (in_array($user->id, $modifiables, true))
                                <a href="{{ route('users.edit', $user) }}">{{ __('ui.edit') }}</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
