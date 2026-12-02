@component('layouts.super-admin', ['titre' => __('super.create_title')])
    <h1>{{ __('super.create_title') }}</h1>

    <form method="post" action="{{ route('super.organisations.store') }}">
        @csrf

        <div class="field">
            <label for="nom">{{ __('super.name') }}</label>
            <input id="nom" type="text" name="nom" value="{{ old('nom') }}" maxlength="255" required>
            @error('nom') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="slug">{{ __('super.slug') }}</label>
            <input id="slug" type="text" name="slug" value="{{ old('slug') }}" maxlength="40" pattern="[a-z][a-z0-9\-]{1,39}" required>
            @error('slug') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="domaine">{{ __('super.domain') }}</label>
            <input id="domaine" type="text" name="domaine" value="{{ old('domaine') }}" maxlength="253" required>
            @error('domaine') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="proprietaire_nom">{{ __('super.owner_name') }}</label>
            <input id="proprietaire_nom" type="text" name="proprietaire_nom" value="{{ old('proprietaire_nom') }}" maxlength="255" required>
            @error('proprietaire_nom') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="proprietaire_email">{{ __('super.owner_email') }}</label>
            <input id="proprietaire_email" type="email" name="proprietaire_email" value="{{ old('proprietaire_email') }}" maxlength="255" required>
            @error('proprietaire_email') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <p>{{ __('super.owner_help') }}</p>

        <button class="button" type="submit">{{ __('super.create_submit') }}</button>
        <a href="{{ route('super.organisations') }}">{{ __('ui.cancel') }}</a>
    </form>
@endcomponent
