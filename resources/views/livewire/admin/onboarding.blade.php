<div>
    <h1>{{ __('onboarding.title') }}</h1>
    <p>{{ __('onboarding.intro') }}</p>
    <p role="status">{{ __('onboarding.progress', ['courante' => $position, 'total' => $total]) }}</p>

    @if ($courante !== null)
        <h2>{{ $courante->titre() }}</h2>

        {{-- Les erreurs d'un champ s'affichent sous ce champ (partial) ; seules celles sans champ, comme le quota, sont listées ici. --}}
        @php($erreursGenerales = array_diff_key($erreurs, $saisie))
        @if ($erreursGenerales !== [])
            <div role="alert">
                <p>{{ __('onboarding.errors') }}</p>
                <ul>
                    @foreach ($erreursGenerales as $cle)
                        <li>{{ __($cle) }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Champs propres à l'étape : un partial par identifiant d'étape (absent pour une étape sans champ). --}}
        @includeIf('livewire.admin.onboarding.'.$courante->id())

        <div class="toolbar">
            @if ($peutPrecedente)
                <button class="button" type="button" wire:click="precedente">{{ __('onboarding.previous') }}</button>
            @endif
            <button class="button" type="button" wire:click="enregistrer">{{ __('ui.save') }}</button>
            <button class="button" type="button" wire:click="passer">{{ __('onboarding.skip') }}</button>
            <button class="button" type="button" wire:click="suivante">{{ __('onboarding.next') }}</button>
        </div>
    @else
        <h2>{{ __('onboarding.recap_title') }}</h2>
        <p>{{ __('onboarding.recap_intro') }}</p>

        @if ($recapitulatif === [])
            <p>{{ __('onboarding.none') }}</p>
        @else
            <table class="table">
                <tbody>
                    @foreach ($recapitulatif as $ligne)
                        <tr wire:key="recap-{{ $ligne['id'] }}">
                            <th scope="row">{{ $ligne['titre'] }}</th>
                            <td><span class="badge">{{ __('onboarding.status_'.$ligne['statut']) }}</span></td>
                            <td>{{ $ligne['resume'] ?? __('onboarding.not_configured') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="toolbar">
            @if ($peutPrecedente)
                <button class="button" type="button" wire:click="precedente">{{ __('onboarding.previous') }}</button>
            @endif
            <button class="button" type="button" wire:click="terminer">{{ __('onboarding.finish') }}</button>
        </div>
    @endif

    <div class="toolbar">
        <button class="button" type="button" wire:click="ignorer" wire:confirm="{{ __('onboarding.ignore') }} ?">{{ __('onboarding.ignore') }}</button>
    </div>
</div>
