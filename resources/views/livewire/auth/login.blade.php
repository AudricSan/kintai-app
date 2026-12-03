<div>
    <h1>{{ __('auth.login_title') }}</h1>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    <form wire:submit="login">
        <div>
            <label for="identifiant">{{ __('auth.identifier') }}</label>
            <input id="identifiant" type="text" wire:model="identifiant" autocomplete="username" autofocus>
            @error('identifiant') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password">{{ __('auth.password') }}</label>
            <input id="password" type="password" wire:model="password" autocomplete="current-password">
            @error('password') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div>
            <label>
                <input type="checkbox" wire:model="remember">
                {{ __('auth.remember') }}
            </label>
        </div>

        <button type="submit">{{ __('auth.login_button') }}</button>
    </form>

    <p><a href="{{ route('password.request') }}">{{ __('auth.forgot_link') }}</a></p>
</div>
