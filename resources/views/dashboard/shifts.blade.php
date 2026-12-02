{{-- Widget « Shifts du jour » : un bloc par magasin, dans le jour local du magasin. --}}
<div class="widget" data-widget="shifts-today">
    <h2>{{ __('dashboard.shifts_today') }}</h2>

    @forelse ($groupes as $groupe)
        <h3>{{ $groupe['magasin'] }}</h3>
        <ul class="widget__list">
            @foreach ($groupe['shifts'] as $shift)
                <li>
                    <strong>{{ $shift['debut'] }} - {{ $shift['fin'] }}</strong>
                    {{ $shift['employe'] }}@if ($shift['moi']) <span class="badge">{{ __('dashboard.me') }}</span>@endif
                </li>
            @endforeach
        </ul>
    @empty
        <p>{{ __('dashboard.shifts_none') }}</p>
    @endforelse

    <p><a href="{{ route('planning.index') }}">{{ __('dashboard.open_planning') }}</a></p>
</div>
