@component('layouts.app', ['titre' => __('appearance.title')])
    <h1>{{ __('appearance.title') }}</h1>
    <p>{{ __('appearance.intro') }}</p>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    <section aria-labelledby="apparence-palette">
        <h2 id="apparence-palette">{{ __('appearance.palette_title') }}</h2>
        <p>{{ __('appearance.palette_help', ['minimum' => '4.5']) }}</p>

        <form method="get" action="{{ route('admin.appearance') }}">
            <input type="hidden" name="apercu" value="1">
            <div class="field">
                <label for="clair">{{ __('appearance.accent_light') }}</label>
                <input id="clair" name="clair" type="text" value="{{ $clair }}" maxlength="7" pattern="#[0-9a-fA-F]{6}" placeholder="#1d4ed8" required>
                @isset($erreurs['clair']) <p role="alert">{{ __($erreurs['clair']['cle'], $erreurs['clair']['parametres']) }}</p> @endisset
            </div>
            <div class="field">
                <label for="sombre">{{ __('appearance.accent_dark') }}</label>
                <input id="sombre" name="sombre" type="text" value="{{ $sombre }}" maxlength="7" pattern="#[0-9a-fA-F]{6}" placeholder="#7da2ff" required>
                @isset($erreurs['sombre']) <p role="alert">{{ __($erreurs['sombre']['cle'], $erreurs['sombre']['parametres']) }}</p> @endisset
            </div>
            <button class="button" type="submit">{{ __('appearance.preview') }}</button>
        </form>

        @if ($apercu)
            <div class="widget">
                <h3>{{ __('appearance.preview_title') }}</h3>
                <p>{{ __('appearance.preview_text') }} <a href="{{ route('admin.appearance') }}">{{ __('appearance.preview_link') }}</a></p>
                <button class="button" type="button">{{ __('appearance.preview_button') }}</button>
            </div>

            <form method="post" action="{{ route('admin.appearance.palette') }}">
                @csrf
                <input type="hidden" name="clair" value="{{ $clair }}">
                <input type="hidden" name="sombre" value="{{ $sombre }}">
                <button class="button" type="submit">{{ __('appearance.save_palette') }}</button>
            </form>
        @endif

        <form method="post" action="{{ route('admin.appearance.palette.reset') }}">
            @csrf
            <button class="button button--ghost" type="submit">{{ __('appearance.reset_palette') }}</button>
        </form>
    </section>

    <section aria-labelledby="apparence-menu">
        <h2 id="apparence-menu">{{ __('appearance.menu_title') }}</h2>
        <p>{{ __('appearance.menu_help') }}</p>

        <form method="post" action="{{ route('admin.appearance.menu') }}">
            @csrf
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('appearance.entry') }}</th>
                        <th scope="col">{{ __('appearance.position') }}</th>
                        <th scope="col">{{ __('appearance.visible') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entrees as $entree)
                        <tr>
                            <td>{{ $entree['libelle'] }}@if ($entree['obligatoire']) <small>({{ __('appearance.mandatory') }})</small>@endif</td>
                            <td><input type="number" min="1" max="999" name="position[{{ $entree['cle'] }}]" value="{{ $entree['position'] }}" aria-label="{{ __('appearance.position') }} : {{ $entree['libelle'] }}"></td>
                            <td><input type="checkbox" name="visible[{{ $entree['cle'] }}]" value="1" @checked($entree['visible']) @disabled($entree['obligatoire']) aria-label="{{ __('appearance.visible') }} : {{ $entree['libelle'] }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button class="button" type="submit">{{ __('appearance.save_menu') }}</button>
        </form>

        <form method="post" action="{{ route('admin.appearance.menu.reset') }}">
            @csrf
            <button class="button button--ghost" type="submit">{{ __('appearance.reset_menu') }}</button>
        </form>
    </section>
@endcomponent
