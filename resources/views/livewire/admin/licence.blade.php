<div>
    <h1>{{ __('licence.title') }}</h1>

    @if ($message !== '')
        <p role="{{ $erreur ? 'alert' : 'status' }}">{{ $message }}</p>
    @endif

    <section aria-labelledby="licence-etat">
        <h2 id="licence-etat">{{ __('licence.state_title') }}</h2>

        <dl class="details">
            <dt>{{ __('licence.state') }}</dt>
            <dd><span class="badge">{{ __('licence.etat.'.$etat->etat) }}</span></dd>

            @if ($cleMasquee !== '')
                <dt>{{ __('licence.key') }}</dt>
                <dd>{{ $cleMasquee }}</dd>
            @endif

            @if ($etat->palier() !== null)
                <dt>{{ __('licence.tier') }}</dt>
                <dd>{{ $etat->palier() }}</dd>
            @endif

            @if ($etat->expireLe() !== null)
                <dt>{{ __('licence.expires') }}</dt>
                <dd>{{ $etat->expireLe()->isoFormat('LL') }}</dd>
            @endif

            @if ($etat->valideLe !== null)
                <dt>{{ __('licence.last_check') }}</dt>
                <dd>{{ $etat->valideLe->isoFormat('LLL') }}</dd>
            @endif

            @if ($etat->jetonExpireLe() !== null)
                <dt>{{ __('licence.offline_until') }}</dt>
                <dd>{{ $etat->jetonExpireLe()->isoFormat('LL') }}</dd>
            @endif
        </dl>

        @if ($etat->etat === \App\Licence\LicenceEtat::DEGRADEE)
            <p role="status">{{ __('licence.degraded_help') }}</p>
        @elseif ($etat->estProbleme())
            <p role="alert">{{ __('licence.problem_help') }}</p>
        @elseif ($etat->etat === \App\Licence\LicenceEtat::GRATUITE)
            <p>{{ __('licence.free_help') }}</p>
        @endif

        @if ($etat->diagnostic === \App\Licence\LicenceEtat::DIAGNOSTIC_CLE_PRODUIT_REFUSEE)
            <p role="alert">{{ __('licence.message_cle_produit') }}</p>
        @endif
    </section>

    <section aria-labelledby="licence-plafonds">
        <h2 id="licence-plafonds">{{ __('licence.limits_title') }}</h2>

        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('licence.resource') }}</th>
                    <th scope="col">{{ __('licence.used') }}</th>
                    <th scope="col">{{ __('licence.limit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($quotas as $ligne)
                    <tr wire:key="quota-{{ $ligne['ressource'] }}">
                        <th scope="row">{{ __('licence.resource_'.$ligne['ressource']) }}</th>
                        <td>{{ $ligne['utilise'] }}@if ($ligne['depasse']) <span class="badge badge--refusee">{{ __('licence.over_limit') }}</span>@endif</td>
                        <td>{{ $ligne['limite'] ?? __('licence.unlimited') }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th scope="row">{{ __('licence.resource_bundles') }}</th>
                    <td>{{ $bundlesActifs }}@if ($bundlesDepasses) <span class="badge badge--refusee">{{ __('licence.over_limit') }}</span>@endif</td>
                    <td>
                        {{ $bundlesLimite ?? __('licence.unlimited') }}
                        @if ($bundlesAccordes === [])
                            ({{ __('licence.no_bundles') }})
                        @elseif ($bundlesAccordes !== null)
                            ({{ implode(', ', $bundlesAccordes) }})
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>
        <p>{{ __('licence.limits_help') }}</p>
    </section>

    <section aria-labelledby="licence-actions">
        <h2 id="licence-actions">{{ __('licence.actions_title') }}</h2>

        <form wire:submit="activer">
            <div class="field">
                <label for="cle">{{ __('licence.key_input') }}</label>
                <input id="cle" type="text" wire:model="cle" autocomplete="off" maxlength="64">
                @error('cle') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <button class="button" type="submit">{{ __('licence.activate') }}</button>
        </form>

        <div class="toolbar">
            <button class="button" type="button" wire:click="verifier">{{ __('licence.check_now') }}</button>
            @if ($cleMasquee !== '')
                <button class="button" type="button" wire:click="oublier" wire:confirm="{{ __('licence.confirm_forget') }}">{{ __('licence.forget') }}</button>
            @endif
        </div>

        <p>{{ __('licence.server', ['url' => $serveur]) }}</p>
    </section>
</div>
