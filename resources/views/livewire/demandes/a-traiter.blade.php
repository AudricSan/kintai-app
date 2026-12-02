<div>
    <h1>{{ __('requests.pending_title') }}</h1>

    @if ($demandes->isEmpty())
        <p>{{ __('requests.pending_empty') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('requests.requester') }}</th>
                    <th scope="col">{{ __('requests.type') }}</th>
                    <th scope="col">{{ __('requests.summary') }}</th>
                    <th scope="col">{{ __('requests.store') }}</th>
                    <th scope="col">{{ __('requests.submitted_on') }}</th>
                    <th scope="col">{{ __('ui.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($demandes as $demande)
                    <tr wire:key="demande-{{ $demande->id }}">
                        <td>{{ $demande->demandeur->nom }}</td>
                        <td>{{ __($types[$demande->type]->libelle()) }}</td>
                        <td>{{ $types[$demande->type]->resume($demande->vue()) }}</td>
                        <td>{{ $demande->store->nom }}</td>
                        <td>{{ $demande->soumise_le?->format('Y-m-d') }}</td>
                        <td><a href="{{ route('demandes.show', $demande->id) }}">{{ __('requests.handle') }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
