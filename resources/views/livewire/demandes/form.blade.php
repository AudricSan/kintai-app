<div>
    <h1>{{ $demandeId === null ? __('requests.create_title') : __('requests.edit_title') }}</h1>

    @error('action') <p role="alert">{{ $message }}</p> @enderror

    <form wire:submit="enregistrer">
        <div class="field">
            <label for="type">{{ __('requests.type') }}</label>
            <select id="type" wire:model.live="type" @disabled($demandeId !== null)>
                <option value="">{{ __('requests.choose') }}</option>
                @foreach ($depotables as $id => $option)
                    <option value="{{ $id }}">{{ __($option->libelle()) }}</option>
                @endforeach
            </select>
            @error('type') <p role="alert">{{ $message }}</p> @enderror
        </div>

        @if ($definition !== null)
            <div class="field">
                <label for="store_id">{{ __('requests.store') }}</label>
                <select id="store_id" wire:model="store_id">
                    <option value="">{{ __('requests.choose') }}</option>
                    @foreach ($magasins as $option)
                        <option value="{{ $option->id }}">{{ $option->nom }}</option>
                    @endforeach
                </select>
                @error('store_id') <p role="alert">{{ $message }}</p> @enderror
            </div>

            @foreach ($definition->champs() as $champ)
                <div class="field" wire:key="champ-{{ $champ->nom }}">
                    <label for="champ-{{ $champ->nom }}">{{ __($champ->libelle) }}@if ($champ->requis) <span aria-hidden="true">*</span>@endif</label>
                    @if ($champ->type === 'texte_long')
                        <textarea id="champ-{{ $champ->nom }}" wire:model="donnees.{{ $champ->nom }}" rows="3"></textarea>
                    @else
                        <input id="champ-{{ $champ->nom }}" wire:model="donnees.{{ $champ->nom }}" type="{{ match ($champ->type) { 'date' => 'date', 'entier' => 'number', default => 'text' } }}" @required($champ->requis)>
                    @endif
                    @error('donnees.'.$champ->nom) <p role="alert">{{ $message }}</p> @enderror
                </div>
            @endforeach

            <button class="button button--ghost" type="submit">{{ __('requests.save_draft') }}</button>
            <button class="button" type="button" wire:click="soumettre">{{ __('requests.submit') }}</button>
        @endif
    </form>
</div>
