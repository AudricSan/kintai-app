<div>
    <h1>{{ __('cost_settings.title') }}</h1>
    <p>{{ __('cost_settings.intro') }}</p>

    @if ($enregistre)
        <p role="status">{{ __('cost_settings.saved') }}</p>
    @endif

    <section aria-labelledby="cout-holidays-add">
        <h2 id="cout-holidays-add">{{ __('cost_settings.holidays') }}</h2>

        <form wire:submit="ajouterFerie">
            <div class="field">
                <label for="nouveauJour">{{ __('cost_settings.new_holiday') }}</label>
                <input id="nouveauJour" type="date" wire:model="nouveauJour">
                @error('nouveauJour') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <button class="button" type="submit">{{ __('cost_settings.add_holiday') }}</button>
        </form>

        @if ($feries === [])
            <p>{{ __('cost_settings.no_holiday') }}</p>
        @else
            <ul>
                @foreach ($feries as $jour)
                    <li wire:key="ferie-{{ $jour }}">
                        {{ $jour }}
                        <button class="button" type="button" wire:click="retirerFerie('{{ $jour }}')">{{ __('cost_settings.remove_holiday') }}</button>
                    </li>
                @endforeach
            </ul>
        @endif
        @error('feries') <p role="alert">{{ $message }}</p> @enderror
        @error('feries.*') <p role="alert">{{ $message }}</p> @enderror
    </section>

    <form wire:submit="enregistrer">
        <section aria-labelledby="cout-night">
            <h2 id="cout-night">{{ __('cost_settings.night_title') }}</h2>

            <div class="field">
                <label for="nuitDebut">{{ __('cost_settings.night_start') }}</label>
                <input id="nuitDebut" type="time" wire:model="nuitDebut">
                @error('nuitDebut') <p role="alert">{{ $message }}</p> @enderror
            </div>

            <div class="field">
                <label for="nuitFin">{{ __('cost_settings.night_end') }}</label>
                <input id="nuitFin" type="time" wire:model="nuitFin">
                <small>{{ __('cost_settings.night_hint') }}</small>
                @error('nuitFin') <p role="alert">{{ $message }}</p> @enderror
            </div>

            <div class="field">
                <label for="nuitPourcent">{{ __('cost_settings.night_percent') }}</label>
                <input id="nuitPourcent" type="number" min="100" max="{{ \App\Services\Shifts\Majorations::POURCENT_MAX }}" step="1" wire:model="nuitPourcent">
                <small>{{ __('cost_settings.percent_hint') }}</small>
                @error('nuitPourcent') <p role="alert">{{ $message }}</p> @enderror
            </div>
        </section>

        <section aria-labelledby="cout-holiday-rate">
            <h2 id="cout-holiday-rate">{{ __('cost_settings.holiday_title') }}</h2>

            <div class="field">
                <label for="feriePourcent">{{ __('cost_settings.holiday_percent') }}</label>
                <input id="feriePourcent" type="number" min="100" max="{{ \App\Services\Shifts\Majorations::POURCENT_MAX }}" step="1" wire:model="feriePourcent">
                <small>{{ __('cost_settings.percent_hint') }}</small>
                @error('feriePourcent') <p role="alert">{{ $message }}</p> @enderror
            </div>
        </section>

        <button class="button" type="submit">{{ __('ui.save') }}</button>
    </form>
</div>
