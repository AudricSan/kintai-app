<div>
    <h1>{{ $storeId === null ? __('stores.create_title') : __('stores.edit_title') }}</h1>

    @error('quota') <p role="alert">{{ $message }}</p> @enderror

    <form wire:submit="enregistrer">
        <div class="field">
            <label for="nom">{{ __('stores.name') }}</label>
            <input id="nom" type="text" wire:model="nom" autofocus>
            @error('nom') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="code">{{ __('stores.code') }}</label>
            <input id="code" type="text" wire:model="code">
            @error('code') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="fuseau">{{ __('stores.timezone') }}</label>
            <input id="fuseau" type="text" list="fuseaux" wire:model="fuseau">
            <datalist id="fuseaux">
                @foreach (\DateTimeZone::listIdentifiers() as $identifiant)
                    <option value="{{ $identifiant }}"></option>
                @endforeach
            </datalist>
            @error('fuseau') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="devise">{{ __('stores.currency') }}</label>
            <select id="devise" wire:model="devise">
                @foreach (\App\Stores\Devises::codes($devise) as $code_devise)
                    <option value="{{ $code_devise }}">{{ $code_devise }}</option>
                @endforeach
            </select>
            @error('devise') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="semaine_debut">{{ __('stores.week_start') }}</label>
            <select id="semaine_debut" wire:model="semaine_debut">
                @foreach (range(1, 7) as $jour)
                    <option value="{{ $jour }}">{{ __('ui.weekday_'.$jour) }}</option>
                @endforeach
            </select>
            @error('semaine_debut') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label>
                <input type="checkbox" wire:model="actif">
                {{ __('stores.active') }}
            </label>
        </div>

        <button class="button" type="submit">{{ __('ui.save') }}</button>
        <a href="{{ route('stores.index') }}">{{ __('ui.cancel') }}</a>
    </form>
</div>
