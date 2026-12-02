<div>
    <h1>{{ __($type->libelle()) }}</h1>

    @error('action') <p role="alert">{{ $message }}</p> @enderror

    <dl class="details">
        <dt>{{ __('requests.requester') }}</dt>
        <dd>{{ $demande->demandeur->nom }}</dd>
        <dt>{{ __('requests.store') }}</dt>
        <dd>{{ $demande->store->nom }}</dd>
        <dt>{{ __('requests.status') }}</dt>
        <dd><span class="badge badge--{{ $demande->statut->value }}">{{ __('requests.status.'.$demande->statut->value) }}</span></dd>
        @foreach ($type->champs() as $champ)
            @if (($demande->donnees[$champ->nom] ?? '') !== '')
                <dt>{{ __($champ->libelle) }}</dt>
                <dd>{{ $demande->donnees[$champ->nom] }}</dd>
            @endif
        @endforeach
        @if ($demande->commentaire_decision)
            <dt>{{ __('requests.decision_comment') }}</dt>
            <dd>{{ $demande->commentaire_decision }}</dd>
        @endif
    </dl>

    @if ($actions !== [])
        @if (in_array('approuver', $actions, true) || in_array('annuler', $actions, true))
            <div class="field">
                <label for="commentaire">{{ __('requests.comment') }}</label>
                <textarea id="commentaire" wire:model="commentaire" rows="2" maxlength="1000"></textarea>
            </div>
        @endif

        <p class="actions">
            @if (in_array('modifier', $actions, true))
                <a class="button button--ghost" href="{{ route('demandes.edit', $demande->id) }}">{{ __('ui.edit') }}</a>
            @endif
            @if (in_array('soumettre', $actions, true))
                <button class="button" type="button" wire:click="soumettre">{{ __('requests.submit') }}</button>
            @endif
            @if (in_array('approuver', $actions, true))
                <button class="button" type="button" wire:click="approuver">{{ __('requests.approve') }}</button>
            @endif
            @if (in_array('refuser', $actions, true))
                <button class="button button--ghost" type="button" wire:click="refuser">{{ __('requests.refuse') }}</button>
            @endif
            @if (in_array('annuler', $actions, true))
                <button class="button button--ghost" type="button" wire:click="annuler" wire:confirm="{{ __('requests.confirm_cancel') }}">{{ __('requests.cancel') }}</button>
            @endif
        </p>
    @endif

    <h2>{{ __('requests.history') }}</h2>
    <ol class="history">
        @foreach ($demande->evenements as $evenement)
            <li wire:key="evenement-{{ $evenement->id }}">
                {{ $evenement->created_at?->format('Y-m-d H:i') }} :
                {{ __('requests.status.'.$evenement->vers_statut->value) }}
                @if ($evenement->acteur) ({{ $evenement->acteur->nom }}) @endif
                @if ($evenement->commentaire) : {{ $evenement->commentaire }} @endif
            </li>
        @endforeach
    </ol>

    <p><a href="{{ $demande->user_id === auth()->id() ? route('demandes.index') : route('demandes.pending') }}">{{ __('requests.back') }}</a></p>
</div>
