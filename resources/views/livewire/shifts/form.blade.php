<div>
    <h1>{{ $shiftId === null ? __('shifts.create_title') : __('shifts.edit_title') }}</h1>

    @error('chevauchement') <p role="alert">{{ $message }}</p> @enderror
    @error('absence') <p role="alert">{{ $message }}</p> @enderror

    <form wire:submit="enregistrer">
        <div class="field">
            <label for="store_id">{{ __('shifts.store') }}</label>
            <select id="store_id" wire:model.live="store_id">
                <option value="">{{ __('shifts.choose') }}</option>
                @foreach ($gerables as $option)
                    <option value="{{ $option->id }}">{{ $option->nom }}</option>
                @endforeach
            </select>
            @error('store_id') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="user_id">{{ __('shifts.employee') }}</label>
            <select id="user_id" wire:model="user_id">
                <option value="">{{ __('shifts.choose') }}</option>
                @foreach ($employes as $option)
                    <option value="{{ $option->id }}">{{ $option->nom }}</option>
                @endforeach
            </select>
            @error('user_id') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="shift_type_id">{{ __('shifts.type') }}</label>
            <select id="shift_type_id" wire:model="shift_type_id">
                <option value="">{{ __('shifts.no_type') }}</option>
                @foreach ($types as $option)
                    <option value="{{ $option->id }}">{{ $option->nom }} ({{ $option->heure_debut }} – {{ $option->heure_fin }})</option>
                @endforeach
            </select>
            @error('shift_type_id') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="date">{{ __('shifts.date') }}</label>
            <input id="date" type="date" wire:model="date">
            @error('date') <p role="alert">{{ $message }}</p> @enderror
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
            <small>{{ __('shifts.break_hint') }}</small>
            @error('pause_minutes') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="notes">{{ __('shifts.notes') }}</label>
            <textarea id="notes" wire:model="notes" rows="3"></textarea>
        </div>

        @if ($confirmationRequise)
            <div class="confirm-box" role="alert">
                @foreach ($avertissements as $message)
                    <p>{{ $message }}</p>
                @endforeach
                <button class="button" type="button" wire:click="confirmer">{{ __('shifts.confirm_save') }}</button>
            </div>
        @else
            <button class="button" type="submit">{{ __('ui.save') }}</button>
        @endif
        <a href="{{ route('shifts.index') }}">{{ __('ui.cancel') }}</a>
    </form>

    @if ($ajustable !== null)
        <form wire:submit="enregistrerAjustement">
            <h2>{{ __('shifts.adjust_title') }}</h2>
            <p>{{ __('shifts.adjust_hint') }}</p>
            @if ($serviceCout !== null)
                <p>{{ __('shifts.adjust_current_cost') }} {{ $coutActuel === null ? __('shifts.cost_unknown') : $serviceCout->formater($coutActuel, $serviceCout->devisePour($ajustable)) }}</p>
            @endif
            @if ($ajustementEnregistre)
                <p role="status">{{ __('shifts.adjust_saved') }}</p>
            @endif

            <div class="field">
                <label for="ajustement_taux">{{ __('shifts.adjust_rate') }}</label>
                <input id="ajustement_taux" type="number" min="0" step="1" inputmode="numeric" wire:model="ajustement_taux">
                @error('ajustement_taux') <p role="alert">{{ $message }}</p> @enderror
            </div>

            <div class="field">
                <label for="ajustement_minutes">{{ __('shifts.adjust_minutes') }}</label>
                <input id="ajustement_minutes" type="number" min="0" max="1440" step="1" inputmode="numeric" wire:model="ajustement_minutes">
                @error('ajustement_minutes') <p role="alert">{{ $message }}</p> @enderror
            </div>

            <button class="button" type="submit">{{ __('shifts.adjust_save') }}</button>
        </form>
    @endif
</div>
