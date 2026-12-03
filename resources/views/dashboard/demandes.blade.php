{{-- Widget « Demandes à traiter » : les plus anciennes d'abord, lien vers la file complète. --}}
<div class="widget" data-widget="requests-pending">
    <h2>{{ __('dashboard.requests_pending') }} ({{ $total }})</h2>

    @if ($demandes === [])
        <p>{{ __('dashboard.requests_none') }}</p>
    @else
        <ul class="widget__list">
            @foreach ($demandes as $demande)
                <li>
                    <a href="{{ route('demandes.show', $demande['id']) }}">{{ $demande['demandeur'] }} : {{ $demande['type'] }}</a>
                    <span>{{ $demande['resume'] }} ({{ $demande['magasin'] }})</span>
                </li>
            @endforeach
        </ul>
    @endif

    <p><a href="{{ route('demandes.pending') }}">{{ __('dashboard.open_requests') }}</a></p>
</div>
