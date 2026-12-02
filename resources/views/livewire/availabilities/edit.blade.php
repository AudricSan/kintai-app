<div>
    <h1>{{ __('availabilities.title') }}</h1>

    @if ($magasins->isEmpty())
        <p>{{ __('availabilities.no_store') }}</p>
    @else
        <p>{{ __('availabilities.hint') }}</p>

        @if (session('statut'))
            <p role="status">{{ session('statut') }}</p>
        @endif

        <form wire:submit="enregistrer">
            <div class="field">
                <label for="store_id">{{ __('availabilities.store') }}</label>
                <select id="store_id" wire:model.live="store_id">
                    @foreach ($magasins as $option)
                        <option value="{{ $option->id }}">{{ $option->nom }}</option>
                    @endforeach
                </select>
                @error('store_id') <p role="alert">{{ $message }}</p> @enderror
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('availabilities.day') }}</th>
                        <th scope="col">{{ __('availabilities.available') }}</th>
                        <th scope="col">{{ __('availabilities.from') }}</th>
                        <th scope="col">{{ __('availabilities.until') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (range(1, 7) as $jour)
                        <tr wire:key="jour-{{ $jour }}">
                            <th scope="row">{{ __('ui.weekday_'.$jour) }}</th>
                            <td><input type="checkbox" wire:model="jours.{{ $jour }}.disponible" aria-label="{{ __('availabilities.available') }} {{ __('ui.weekday_'.$jour) }}"></td>
                            <td>
                                <input type="time" wire:model="jours.{{ $jour }}.heure_debut" aria-label="{{ __('availabilities.from') }} {{ __('ui.weekday_'.$jour) }}">
                                @error('jours.'.$jour.'.heure_debut') <p role="alert">{{ $message }}</p> @enderror
                            </td>
                            <td>
                                <input type="time" wire:model="jours.{{ $jour }}.heure_fin" aria-label="{{ __('availabilities.until') }} {{ __('ui.weekday_'.$jour) }}">
                                @error('jours.'.$jour.'.heure_fin') <p role="alert">{{ $message }}</p> @enderror
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <button class="button" type="submit">{{ __('ui.save') }}</button>
        </form>
    @endif
</div>
