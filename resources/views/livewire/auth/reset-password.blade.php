<div>
    <h1>{{ __('auth.reset_title') }}</h1>

    <form wire:submit="reinitialiser">
        <div>
            <label for="email">{{ __('auth.email') }}</label>
            <input id="email" type="email" wire:model="email" autocomplete="email">
            @error('email') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password">{{ __('auth.new_password') }}</label>
            <input id="password" type="password" wire:model="password" autocomplete="new-password">
            @error('password') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password_confirmation">{{ __('auth.password_confirmation') }}</label>
            <input id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password">
        </div>

        <button type="submit">{{ __('auth.reset_button') }}</button>
    </form>
</div>
