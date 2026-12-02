<div>
    <h1>{{ __('requests.my_title') }}</h1>

    @if ($peutDeposer)
        <p><a class="button" href="{{ route('demandes.create') }}">{{ __('requests.new') }}</a></p>
    @endif

    @if ($demandes->isEmpty())
        <p>{{ __('requests.my_empty') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('requests.type') }}</th>
                    <th scope="col">{{ __('requests.summary') }}</th>
                    <th scope="col">{{ __('requests.store') }}</th>
                    <th scope="col">{{ __('requests.status') }}</th>
                    <th scope="col">{{ __('ui.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($demandes as $demande)
                    <tr wire:key="demande-{{ $demande->id }}">
                        <td>{{ __($types[$demande->type]->libelle()) }}</td>
                        <td>{{ $types[$demande->type]->resume($demande->vue()) }}</td>
                        <td>{{ $demande->store->nom }}</td>
                        <td><span class="badge badge--{{ $demande->statut->value }}">{{ __('requests.status.'.$demande->statut->value) }}</span></td>
                        <td><a href="{{ route('demandes.show', $demande->id) }}">{{ __('requests.open') }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
