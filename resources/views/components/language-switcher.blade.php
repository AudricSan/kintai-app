{{-- Sélecteur de langue : un bouton par langue, sans JavaScript (POST + redirection). --}}
<form class="language-switcher" method="POST" action="{{ route('locale.update') }}" aria-label="{{ __('ui.language') }}">
    @csrf
    @foreach (config('kintai.locales') as $code => $nom)
        <button
            class="language-switcher__item"
            type="submit"
            name="locale"
            value="{{ $code }}"
            lang="{{ $code }}"
            @if (app()->getLocale() === $code) aria-current="true" @endif
        >{{ $nom }}</button>
    @endforeach
</form>
