<div>
    <h1>{{ __('stores.title') }}</h1>

    <div class="toolbar">
        <div class="field">
            <label for="recherche">{{ __('ui.search') }}</label>
            <input id="recherche" type="search" wire:model.live.debounce.300ms="recherche">
        </div>

        @can('stores.create')
            <a class="button" href="{{ route('stores.create') }}">{{ __('stores.create_button') }}</a>
        @endcan
    </div>

    @error('suppression') <p role="alert">{{ $message }}</p> @enderror

    @if ($stores->isEmpty())
        <p>{{ __('stores.empty') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('stores.name') }}</th>
                    <th scope="col">{{ __('stores.code') }}</th>
                    <th scope="col">{{ __('stores.timezone') }}</th>
                    <th scope="col">{{ __('ui.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($stores as $store)
                    <tr wire:key="store-{{ $store->id }}">
                        <td>{{ $store->nom }}</td>
                        <td>{{ $store->code }}</td>
                        <td>{{ $store->fuseau }}</td>
                        <td>
                            @can('stores.update', $store)
                                <a href="{{ route('stores.edit', $store) }}">{{ __('ui.edit') }}</a>
                            @endcan
                            @can('stores.delete', $store)
                                <button class="button" type="button" wire:click="supprimer({{ $store->id }})" wire:confirm="{{ __('stores.confirm_delete') }}">{{ __('ui.delete') }}</button>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
