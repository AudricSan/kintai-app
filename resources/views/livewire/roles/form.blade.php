<div>
    <h1>{{ $roleId === null ? __('roles.create_title') : __('roles.edit_title') }}</h1>

    <form wire:submit="enregistrer">
        <div class="field">
            <label for="nom">{{ __('roles.name') }}</label>
            <input id="nom" type="text" wire:model="nom" autofocus>
            @error('nom') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="slug">{{ __('roles.slug') }}</label>
            <input id="slug" type="text" wire:model="slug">
            @error('slug') <p role="alert">{{ $message }}</p> @enderror
        </div>

        @foreach ($categories as $categorie => $actions)
            <fieldset class="field">
                <legend>{{ __('permissions.category.'.$categorie) }}</legend>
                @foreach ($actions as $action)
                    <label>
                        <input type="checkbox" value="{{ $categorie.'.'.$action }}" wire:model="permissions">
                        {{ __('permissions.action.'.$action) }}
                    </label>
                @endforeach
            </fieldset>
        @endforeach
        @error('permissions') <p role="alert">{{ $message }}</p> @enderror
        @error('permissions.*') <p role="alert">{{ $message }}</p> @enderror

        <button class="button" type="submit">{{ __('ui.save') }}</button>
        <a href="{{ route('roles.index') }}">{{ __('ui.cancel') }}</a>
    </form>
</div>
