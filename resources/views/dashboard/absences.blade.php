{{-- Widget « Absences du jour » : affiché seulement quand un bundle en déclare. --}}
<div class="widget" data-widget="absences-today">
    <h2>{{ __('dashboard.absences_today') }}</h2>

    <ul class="widget__list">
        @foreach ($absences as $absence)
            <li>
                <strong>{{ $absence['employe'] }}</strong>
                {{ $absence['libelle'] }}
                <span>({{ $absence['debut'] }} → {{ $absence['fin'] }}, {{ $absence['magasin'] }})</span>
            </li>
        @endforeach
    </ul>
</div>
