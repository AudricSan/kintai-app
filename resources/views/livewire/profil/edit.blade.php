<div>
    <h1>{{ __('profile.title') }}</h1>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    <section aria-labelledby="titre-avatar">
        <h2 id="titre-avatar">{{ __('profile.avatar') }}</h2>
        @include('livewire.profil.avatar-editor', ['user' => $user])
    </section>

    <form wire:submit="enregistrer">
        <div class="field">
            <label for="nom">{{ __('users.name') }}</label>
            <input id="nom" type="text" wire:model="nom">
            @error('nom') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="locale">{{ __('ui.language') }}</label>
            <select id="locale" wire:model="locale">
                <option value="">{{ __('profile.default_language') }}</option>
                @foreach ($langues as $code => $nomLangue)
                    <option value="{{ $code }}" lang="{{ $code }}">{{ $nomLangue }}</option>
                @endforeach
            </select>
            @error('locale') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <p>{{ __('profile.theme_hint') }}</p>

        <button class="button" type="submit">{{ __('ui.save') }}</button>
    </form>

    @foreach ($sectionsBundles as $section)
        {{ $section }}
    @endforeach
</div>
