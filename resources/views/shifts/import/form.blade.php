@component('layouts.app', ['titre' => __('shifts_import.title')])
    <h1>{{ __('shifts_import.title') }}</h1>
    <p>{{ __('shifts_import.intro') }}</p>

    @if ($errors->any())
        @foreach ($errors->all() as $message)
            <p role="alert">{{ $message }}</p>
        @endforeach
    @endif

    <form method="POST" action="{{ route('shifts.import.upload') }}" enctype="multipart/form-data">
        @csrf
        <div class="field">
            <label for="magasin">{{ __('shifts.store') }}</label>
            <select id="magasin" name="magasin" required>
                @foreach ($magasins as $option)
                    <option value="{{ $option->id }}" @selected((int) old('magasin') === $option->id)>{{ $option->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="fichier">{{ __('shifts_import.file') }}</label>
            <input id="fichier" name="fichier" type="file" accept=".xlsx" required>
            <p>{{ __('shifts_import.file_hint') }}</p>
        </div>

        <button class="button" type="submit">{{ __('shifts_import.preview_button') }}</button>
        <a href="{{ route('shifts.index') }}">{{ __('ui.cancel') }}</a>
    </form>
@endcomponent
