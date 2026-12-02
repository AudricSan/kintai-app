@component('layouts.super-admin', ['titre' => __('super.login_title')])
    <h1>{{ __('super.login_title') }}</h1>

    <form method="post" action="{{ route('super.login.store') }}">
        @csrf

        <div class="field">
            <label for="email">{{ __('super.email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" autofocus required>
            @error('email') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="password">{{ __('super.password') }}</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
            @error('password') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <button class="button" type="submit">{{ __('super.login_button') }}</button>
    </form>
@endcomponent
