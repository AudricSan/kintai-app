<div>
    <h1>{{ $shiftTypeId === null ? __('shift_types.create_title') : __('shift_types.edit_title') }}</h1>

    <form wire:submit="enregistrer">
        <div class="field">
            <label for="nom">{{ __('shift_types.name') }}</label>
            <input id="nom" type="text" wire:model="nom" autofocus>
            @error('nom') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="code">{{ __('shift_types.code') }}</label>
            <input id="code" type="text" wire:model="code">
            @error('code') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="heure_debut">{{ __('shift_types.start_time') }}</label>
            <input id="heure_debut" type="time" wire:model="heure_debut">
            @error('heure_debut') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="heure_fin">{{ __('shift_types.end_time') }}</label>
            <input id="heure_fin" type="time" wire:model="heure_fin">
            <small>{{ __('shift_types.night_hint') }}</small>
            @error('heure_fin') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="pause_minutes">{{ __('shift_types.break_minutes') }}</label>
            <input id="pause_minutes" type="number" min="0" max="1440" wire:model="pause_minutes">
            @error('pause_minutes') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="couleur">{{ __('shift_types.color') }}</label>
            <input id="couleur" type="color" wire:model="couleur">
            @error('couleur') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="ordre">{{ __('shift_types.order') }}</label>
            <input id="ordre" type="number" min="0" max="65535" wire:model="ordre">
            @error('ordre') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <fieldset class="field">
            <legend>{{ __('shift_types.stores') }}</legend>
            @foreach ($gerables as $store)
                <label wire:key="store-{{ $store->id }}">
                    <input type="checkbox" value="{{ $store->id }}" wire:model="magasins">
                    {{ $store->nom }}
                </label>
            @endforeach
            <small>{{ __('shift_types.stores_hint') }}</small>
            @error('magasins') <p role="alert">{{ $message }}</p> @enderror
            @error('magasins.*') <p role="alert">{{ $message }}</p> @enderror
        </fieldset>

        <div class="field">
            <label>
                <input type="checkbox" wire:model="actif">
                {{ __('shift_types.active') }}
            </label>
        </div>

        <button class="button" type="submit">{{ __('ui.save') }}</button>
        <a href="{{ route('shift-types.index') }}">{{ __('ui.cancel') }}</a>
    </form>
</div>
