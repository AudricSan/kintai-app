<div>
    <h1>{{ $userId === null ? __('users.create_title') : __('users.edit_title') }}</h1>

    @error('enregistrement') <p role="alert">{{ $message }}</p> @enderror

    @if ($cible !== null)
        <section aria-labelledby="titre-avatar">
            <h2 id="titre-avatar">{{ __('profile.avatar') }}</h2>
            @if (session('statut'))
                <p role="status">{{ session('statut') }}</p>
            @endif
            @include('livewire.profil.avatar-editor', ['user' => $cible])
        </section>
    @endif

    <form wire:submit="enregistrer">
        <div class="field">
            <label for="nom">{{ __('users.name') }}</label>
            <input id="nom" type="text" wire:model="nom" autofocus>
            @error('nom') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="email">{{ __('users.email') }}</label>
            <input id="email" type="email" wire:model="email" autocomplete="off">
            @error('email') <p role="alert">{{ $message }}</p> @enderror
        </div>

        <div class="field">
            <label for="code_employe">{{ __('users.employee_code') }}</label>
            <input id="code_employe" type="text" wire:model="code_employe" autocomplete="off">
            @error('code_employe') <p role="alert">{{ $message }}</p> @enderror
        </div>

        @if ($userId === null)
            <p>{{ __('users.password_by_email') }}</p>
        @else
            <div class="field">
                <label>
                    <input type="checkbox" wire:model="actif">
                    {{ __('users.active') }}
                </label>
            </div>
        @endif

        <fieldset class="field">
            <legend>{{ __('users.stores') }}</legend>
            @foreach ($gerables as $store)
                <div wire:key="magasin-{{ $store->id }}">
                    <label>
                        <input type="checkbox" value="{{ $store->id }}" wire:model="magasins">
                        {{ $store->nom }}
                    </label>
                    <label for="role-magasin-{{ $store->id }}">{{ __('users.role_in_store') }}</label>
                    <select id="role-magasin-{{ $store->id }}" wire:model="roles_magasin.{{ $store->id }}">
                        <option value="">{{ __('users.no_role') }}</option>
                        @foreach ($rolesParMagasin[$store->id] as $role)
                            <option value="{{ $role->id }}">{{ $role->nom }}</option>
                        @endforeach
                    </select>
                    @if (in_array($store->id, $magasinsTaux, true))
                        <label for="taux-{{ $store->id }}">{{ __('users.hourly_rate') }}</label>
                        <input id="taux-{{ $store->id }}" type="number" min="0" step="1" inputmode="numeric" wire:model="taux.{{ $store->id }}">
                        <label for="taux-date-{{ $store->id }}">{{ __('users.rate_effective_from') }}</label>
                        <input id="taux-date-{{ $store->id }}" type="date" wire:model="taux_date.{{ $store->id }}">
                        @error('taux.'.$store->id) <p role="alert">{{ $message }}</p> @enderror
                        @error('taux_date.'.$store->id) <p role="alert">{{ $message }}</p> @enderror
                        @if (! empty($historiques[$store->id]) && count($historiques[$store->id]) > 0)
                            <ul>
                                @foreach ($historiques[$store->id] as $ligne)
                                    <li>{{ __('users.rate_history_line', ['date' => $ligne->getRawOriginal('effectif_du'), 'montant' => $ligne->montant]) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>
            @endforeach
            @error('magasins') <p role="alert">{{ $message }}</p> @enderror
            @error('magasins.*') <p role="alert">{{ $message }}</p> @enderror
            @error('roles_magasin.*') <p role="alert">{{ $message }}</p> @enderror
        </fieldset>

        @if ($global)
            <div class="field">
                <label for="role_global">{{ __('users.role_global') }}</label>
                <select id="role_global" wire:model="role_global">
                    <option value="">{{ __('users.no_role') }}</option>
                    @foreach ($rolesGlobaux as $role)
                        <option value="{{ $role->id }}">{{ $role->nom }}</option>
                    @endforeach
                </select>
                @error('role_global') <p role="alert">{{ $message }}</p> @enderror
            </div>
        @endif

        <button class="button" type="submit">{{ __('ui.save') }}</button>
        <a href="{{ route('users.index') }}">{{ __('ui.cancel') }}</a>
    </form>
</div>
