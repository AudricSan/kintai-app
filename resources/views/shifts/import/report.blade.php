@component('layouts.app', ['titre' => __('shifts_import.report_title')])
    <h1>{{ __('shifts_import.report_title') }}</h1>
    <p>{{ $store->nom }}</p>

    <ul>
        <li>{{ __('shifts_import.report_created', ['count' => count($rapport->created)]) }}</li>
        <li>{{ __('shifts_import.report_reassigned', ['count' => count($rapport->reassigned)]) }}</li>
        <li>{{ __('shifts_import.report_skipped', ['count' => count($rapport->skipped)]) }}</li>
    </ul>

    @if ($rapport->skipped !== [])
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('shifts.date') }}</th>
                    <th scope="col">{{ __('shifts_import.excel_name') }}</th>
                    <th scope="col">{{ __('shifts.hours') }}</th>
                    <th scope="col">{{ __('shifts_import.sheet_line') }}</th>
                    <th scope="col">{{ __('shifts_import.reason') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rapport->skipped as $ignore)
                    <tr>
                        <td>{{ $ignore['shift']->date }}</td>
                        <td>{{ $ignore['shift']->nomExcel }}</td>
                        <td>{{ $ignore['shift']->debut }} – {{ $ignore['shift']->fin }}</td>
                        <td>{{ $ignore['shift']->feuille }} / {{ $ignore['shift']->ligne }}</td>
                        <td>{{ $ignore['message'] ?? __('shifts_import.status_'.$ignore['reason']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <a class="button" href="{{ route('shifts.index') }}">{{ __('shifts_import.back') }}</a>
@endcomponent
