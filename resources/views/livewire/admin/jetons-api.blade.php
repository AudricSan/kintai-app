<div>
    <h1>{{ __('api.title') }}</h1>
    <p>{{ __('api.intro') }}</p>

    @if ($jetonClair !== '')
        <section role="status" aria-labelledby="jeton-nouveau">
            <h2 id="jeton-nouveau">{{ __('api.new_token') }}</h2>
            <p>{{ __('api.copy_now') }}</p>
            <p><code>{{ $jetonClair }}</code></p>
            <button class="button" type="button" wire:click="masquer">{{ __('api.hide_token') }}</button>
        </section>
    @endif

    <section aria-labelledby="jeton-creer">
        <h2 id="jeton-creer">{{ __('api.create_title') }}</h2>

        <form wire:submit="creer">
            <div class="field">
                <label for="nom">{{ __('api.name') }}</label>
                <input id="nom" type="text" wire:model="nom" maxlength="100" autocomplete="off">
                @error('nom') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label><input type="checkbox" wire:model="lectureSeule"> {{ __('api.read_only') }}</label>
            </div>
            <div class="field">
                <label for="expire">{{ __('api.expires') }}</label>
                <input id="expire" type="date" wire:model="expire">
                @error('expire') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <button class="button" type="submit">{{ __('api.create_button') }}</button>
        </form>
    </section>

    <section aria-labelledby="jeton-liste">
        <h2 id="jeton-liste">{{ __('api.list_title') }}</h2>

        @if ($jetons->isEmpty())
            <p>{{ __('api.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('api.name') }}</th>
                        <th scope="col">{{ __('api.owner') }}</th>
                        <th scope="col">{{ __('api.access') }}</th>
                        <th scope="col">{{ __('api.last_use') }}</th>
                        <th scope="col">{{ __('api.expires') }}</th>
                        <th scope="col">{{ __('ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jetons as $jeton)
                        <tr wire:key="jeton-{{ $jeton->id }}">
                            <td>{{ $jeton->nom }}</td>
                            <td>{{ $jeton->utilisateur?->nom }}</td>
                            <td>{{ $jeton->lecture_seule ? __('api.access_read') : __('api.access_write') }}</td>
                            <td>{{ $jeton->dernier_usage_le?->isoFormat('LLL') ?? __('api.never') }}</td>
                            <td>
                                @if ($jeton->expire_le === null)
                                    {{ __('api.no_expiry') }}
                                @elseif ($jeton->estExpire())
                                    <span class="badge badge--refusee">{{ __('api.expired') }}</span>
                                @else
                                    {{ $jeton->expire_le->isoFormat('LL') }}
                                @endif
                            </td>
                            <td>
                                <button class="button" type="button" wire:click="revoquer({{ $jeton->id }})" wire:confirm="{{ __('api.confirm_revoke') }}">{{ __('api.revoke') }}</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <p>{{ __('api.doc_help') }}</p>
</div>
