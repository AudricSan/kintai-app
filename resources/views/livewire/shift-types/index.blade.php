<div>
    <h1>{{ __('shift_types.title') }}</h1>

    <div class="toolbar">
        <div class="field">
            <label for="recherche">{{ __('ui.search') }}</label>
            <input id="recherche" type="search" wire:model.live.debounce.300ms="recherche">
        </div>

        @if ($peutCreer)
            <a class="button" href="{{ route('shift-types.create') }}">{{ __('shift_types.create_button') }}</a>
        @endif
    </div>

    @if ($types->isEmpty())
        <p>{{ __('shift_types.empty') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('shift_types.name') }}</th>
                    <th scope="col">{{ __('shift_types.code') }}</th>
                    <th scope="col">{{ __('shift_types.hours') }}</th>
                    <th scope="col">{{ __('shift_types.stores') }}</th>
                    <th scope="col">{{ __('ui.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($types as $type)
                    <tr wire:key="shift-type-{{ $type->id }}">
                        <td><span class="color-chip" data-couleur="{{ $type->couleur }}" aria-hidden="true"></span> {{ $type->nom }}@if (! $type->actif) ({{ __('shift_types.inactive') }})@endif</td>
                        <td>{{ $type->code }}</td>
                        <td>{{ $type->heure_debut }} – {{ $type->heure_fin }}</td>
                        <td>{{ $type->magasins->pluck('nom')->implode(', ') }}</td>
                        <td>
                            @if (in_array($type->id, $modifiables, true))
                                <a href="{{ route('shift-types.edit', $type) }}">{{ __('ui.edit') }}</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
