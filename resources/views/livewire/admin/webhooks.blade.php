<div>
    <h1>{{ __('webhooks.title') }}</h1>
    <p>{{ __('webhooks.intro') }}</p>

    @if ($secretClair !== '')
        <section role="status" aria-labelledby="webhook-secret">
            <h2 id="webhook-secret">{{ __('webhooks.new_secret') }}</h2>
            <p>{{ __('webhooks.copy_now') }}</p>
            <p><code>{{ $secretClair }}</code></p>
            <button class="button" type="button" wire:click="masquer">{{ __('webhooks.hide_secret') }}</button>
        </section>
    @endif

    <section aria-labelledby="webhook-creer">
        <h2 id="webhook-creer">{{ __('webhooks.create_title') }}</h2>

        <form wire:submit="creer">
            <div class="field">
                <label for="nom">{{ __('webhooks.name') }}</label>
                <input id="nom" type="text" wire:model="nom" maxlength="100" autocomplete="off">
                @error('nom') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="url">{{ __('webhooks.url') }}</label>
                <input id="url" type="url" wire:model="url" maxlength="500" autocomplete="off">
                @error('url') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <fieldset class="field">
                <legend>{{ __('webhooks.events') }}</legend>
                <label><input type="checkbox" wire:model="evenements" value="*"> {{ __('webhooks.all_events') }}</label>
                @foreach ($catalogue as $nom)
                    <label wire:key="evt-{{ $nom }}"><input type="checkbox" wire:model="evenements" value="{{ $nom }}"> <code>{{ $nom }}</code></label>
                @endforeach
                @error('evenements') <p role="alert">{{ $message }}</p> @enderror
            </fieldset>
            <button class="button" type="submit">{{ __('webhooks.create_button') }}</button>
        </form>
    </section>

    <section aria-labelledby="webhook-liste">
        <h2 id="webhook-liste">{{ __('webhooks.list_title') }}</h2>

        @if ($points->isEmpty())
            <p>{{ __('webhooks.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('webhooks.name') }}</th>
                        <th scope="col">{{ __('webhooks.url') }}</th>
                        <th scope="col">{{ __('webhooks.events') }}</th>
                        <th scope="col">{{ __('webhooks.last_deliveries') }}</th>
                        <th scope="col">{{ __('ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($points as $point)
                        <tr wire:key="webhook-{{ $point->id }}">
                            <td>{{ $point->nom }} @unless ($point->actif)<span class="badge">{{ __('webhooks.disabled') }}</span>@endunless</td>
                            <td>{{ $point->url }}</td>
                            <td>{{ implode(', ', $point->evenements) }}</td>
                            <td>
                                @forelse ($point->livraisons as $livraison)
                                    <span class="badge">{{ $livraison->evenement }} : {{ __('webhooks.status_'.$livraison->statut) }}@if ($livraison->code_http) ({{ $livraison->code_http }})@endif</span>
                                @empty
                                    {{ __('webhooks.no_delivery') }}
                                @endforelse
                            </td>
                            <td>
                                <button class="button" type="button" wire:click="basculer({{ $point->id }})">{{ $point->actif ? __('webhooks.disable') : __('webhooks.enable') }}</button>
                                <button class="button" type="button" wire:click="supprimer({{ $point->id }})" wire:confirm="{{ __('webhooks.confirm_delete') }}">{{ __('ui.delete') }}</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <p>{{ __('webhooks.doc_help') }}</p>
</div>
