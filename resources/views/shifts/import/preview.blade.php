@component('layouts.app', ['titre' => __('shifts_import.preview_title')])
    <h1>{{ __('shifts_import.preview_title') }}</h1>
    <p>{{ $store->nom }} – {{ $annee }}-{{ str_pad((string) $mois, 2, '0', STR_PAD_LEFT) }}</p>
    <p>{{ __('shifts_import.preview_notice') }}</p>

    @foreach ($avertissements as $avertissement)
        <p role="status">
            {{ __('shifts_import.warning.'.$avertissement->code) }}
            ({{ $avertissement->feuille }}@if ($avertissement->ligne !== null), {{ __('shifts_import.line') }} {{ $avertissement->ligne }}@endif @if ($avertissement->date !== null), {{ $avertissement->date }}@endif)
        </p>
    @endforeach

    @if ($inconnus !== [])
        <h2>{{ __('shifts_import.aliases_title') }}</h2>
        <p>{{ __('shifts_import.aliases_intro') }}</p>
        <form method="POST" action="{{ route('shifts.import.alias') }}">
            @csrf
            @foreach ($inconnus as $empreinte => $nom)
                <div class="field">
                    <label for="alias-{{ $empreinte }}">{{ $nom }}</label>
                    <select id="alias-{{ $empreinte }}" name="alias[{{ $empreinte }}]">
                        <option value="">{{ __('shifts_import.alias_none') }}</option>
                        @foreach ($employes as $employe)
                            <option value="{{ $employe->id }}">{{ $employe->nom }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <button class="button" type="submit">{{ __('shifts_import.alias_save') }}</button>
        </form>
    @endif

    @if ($lignes === [])
        <p>{{ __('shifts_import.no_rows') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('shifts.date') }}</th>
                    <th scope="col">{{ __('shifts_import.excel_name') }}</th>
                    <th scope="col">{{ __('shifts.employee') }}</th>
                    <th scope="col">{{ __('shifts.hours') }}</th>
                    <th scope="col">{{ __('shifts_import.sheet_line') }}</th>
                    <th scope="col">{{ __('shifts_import.status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lignes as $ligne)
                    <tr>
                        <td>{{ $ligne->shift->date }}</td>
                        <td>{{ $ligne->shift->nomExcel }}</td>
                        <td>{{ $ligne->userName }}</td>
                        <td>{{ $ligne->shift->debut }} – {{ $ligne->shift->fin }}@if ($ligne->shift->finLendemain) (+1)@endif</td>
                        <td>{{ $ligne->shift->feuille }} / {{ $ligne->shift->ligne }}</td>
                        <td>{{ __('shifts_import.status_'.$ligne->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p>{{ __('shifts_import.no_deletion') }}</p>

    <form method="POST" action="{{ route('shifts.import.confirm') }}">
        @csrf
        @if ($importables > 0)
            <button class="button" type="submit">{{ __('shifts_import.confirm_button', ['count' => $importables]) }}</button>
        @endif
    </form>
    <form method="POST" action="{{ route('shifts.import.cancel') }}">
        @csrf
        <button class="button" type="submit">{{ __('ui.cancel') }}</button>
    </form>
@endcomponent
