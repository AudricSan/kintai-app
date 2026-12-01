<div>
    <h1>{{ __('auth.forgot_title') }}</h1>

    @if ($envoye)
        <p role="status">{{ __('auth.forgot_sent') }}</p>
    @else
        <form wire:submit="envoyer">
            <div>
                <label for="email">{{ __('auth.email') }}</label>
                <input id="email" type="email" wire:model="email" autocomplete="email" autofocus>
                @error('email') <p role="alert">{{ $message }}</p> @enderror
            </div>

            <button type="submit">{{ __('auth.forgot_button') }}</button>
        </form>
    @endif

    <p><a href="{{ route('login') }}">{{ __('auth.back_to_login') }}</a></p>
</div>
