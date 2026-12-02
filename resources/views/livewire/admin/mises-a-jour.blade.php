<div @if ($demande !== null || ($statut['etat'] ?? '') === 'en_cours') wire:poll.10s @endif>
    <h1>{{ __('maj.title') }}</h1>

    @if ($message !== '')
        <p role="{{ $erreur ? 'alert' : 'status' }}">{{ $message }}</p>
    @endif

    <section aria-labelledby="maj-versions">
        <h2 id="maj-versions">{{ __('maj.versions_title') }}</h2>

        <dl class="details">
            <dt>{{ __('maj.installed') }}</dt>
            <dd>{{ $installee }}</dd>

            <dt>{{ __('maj.available') }}</dt>
            <dd>{{ $disponible?->version ?? __('maj.none') }}</dd>

            @if ($verifieeLe !== null)
                <dt>{{ __('maj.last_check') }}</dt>
                <dd>{{ \Illuminate\Support\Carbon::parse($verifieeLe)->isoFormat('LLL') }}</dd>
            @endif

            <dt>{{ __('maj.source') }}</dt>
            <dd>{{ $source ?? __('maj.no_source') }}</dd>
        </dl>

        @if ($disponible !== null && $disponible->notes !== '')
            <h3>{{ __('maj.notes') }}</h3>
            <pre>{{ $disponible->notes }}</pre>
        @endif

        @if (! $cleEmbarquee)
            <p role="alert">{{ __('maj.message_cle_absente') }}</p>
        @endif
    </section>

    <section aria-labelledby="maj-actions">
        <h2 id="maj-actions">{{ __('maj.actions_title') }}</h2>

        <div class="toolbar">
            <button class="button" type="button" wire:click="verifier">{{ __('maj.check_now') }}</button>
            @if ($disponible !== null && $demande === null && ($statut['etat'] ?? '') !== 'en_cours')
                <button class="button" type="button" wire:click="demander" wire:confirm="{{ __('maj.confirm_request', ['version' => $disponible->version]) }}">{{ __('maj.request', ['version' => $disponible->version]) }}</button>
            @endif
            @if ($demande !== null && ($statut['etat'] ?? '') !== 'en_cours')
                <button class="button" type="button" wire:click="annuler">{{ __('maj.cancel') }}</button>
            @endif
        </div>

        @if ($demande !== null)
            <p role="status">{{ __('maj.pending', ['version' => $demande['version']]) }}</p>
        @endif

        <p>{{ __('maj.help_cron') }}</p>
    </section>

    @if ($statut !== null)
        <section aria-labelledby="maj-statut">
            <h2 id="maj-statut">{{ __('maj.last_update') }}</h2>

            <p>
                <span class="badge">{{ __('maj.state.'.$statut['etat']) }}</span>
                {{ __('maj.to_version', ['version' => $statut['version']]) }}
            </p>

            @if ($statut['erreur'] !== null)
                <p role="alert">{{ $statut['erreur'] }}</p>
            @endif

            <ol class="history">
                @foreach ($statut['journal'] as $ligne)
                    <li wire:key="journal-{{ $loop->index }}">{{ $ligne }}</li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
