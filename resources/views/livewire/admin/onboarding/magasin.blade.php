<div class="field">
    <label for="onb-magasin-nom">{{ __('stores.name') }}</label>
    <input id="onb-magasin-nom" type="text" @if (isset($erreurs['nom'])) aria-invalid="true" aria-describedby="onb-erreur-nom" @endif wire:model="saisie.nom" autofocus>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'nom'])
</div>

<div class="field">
    <label for="onb-magasin-code">{{ __('stores.code') }}</label>
    <input id="onb-magasin-code" type="text" @if (isset($erreurs['code'])) aria-invalid="true" aria-describedby="onb-erreur-code" @endif wire:model="saisie.code">
    <p>{{ __('onboarding.store_code_hint') }}</p>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'code'])
</div>

<div class="field">
    <label for="onb-magasin-fuseau">{{ __('stores.timezone') }}</label>
    <select id="onb-magasin-fuseau" @if (isset($erreurs['fuseau'])) aria-invalid="true" aria-describedby="onb-erreur-fuseau" @endif wire:model="saisie.fuseau">
        @foreach (\DateTimeZone::listIdentifiers() as $identifiant)
            <option value="{{ $identifiant }}">{{ $identifiant }}</option>
        @endforeach
    </select>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'fuseau'])
</div>

<div class="field">
    <label for="onb-magasin-devise">{{ __('stores.currency') }}</label>
    <select id="onb-magasin-devise" @if (isset($erreurs['devise'])) aria-invalid="true" aria-describedby="onb-erreur-devise" @endif wire:model="saisie.devise">
        @foreach (\App\Stores\Devises::codes(is_string($saisie['devise'] ?? null) ? $saisie['devise'] : null) as $code_devise)
            <option value="{{ $code_devise }}">{{ $code_devise }}</option>
        @endforeach
    </select>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'devise'])
</div>

<div class="field">
    <label for="onb-magasin-rue">{{ __('onboarding.store_street') }}</label>
    <input id="onb-magasin-rue" type="text" @if (isset($erreurs['rue'])) aria-invalid="true" aria-describedby="onb-erreur-rue" @endif wire:model="saisie.rue">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'rue'])
</div>

<div class="field">
    <label for="onb-magasin-ville">{{ __('onboarding.store_city') }}</label>
    <input id="onb-magasin-ville" type="text" @if (isset($erreurs['ville'])) aria-invalid="true" aria-describedby="onb-erreur-ville" @endif wire:model="saisie.ville">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'ville'])
</div>

<div class="field">
    <label for="onb-magasin-code-postal">{{ __('onboarding.store_postal_code') }}</label>
    <input id="onb-magasin-code-postal" type="text" maxlength="20" @if (isset($erreurs['code_postal'])) aria-invalid="true" aria-describedby="onb-erreur-code_postal" @endif wire:model="saisie.code_postal">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'code_postal'])
</div>

<div class="field">
    <label for="onb-magasin-pays">{{ __('onboarding.store_country') }}</label>
    <input id="onb-magasin-pays" type="text" @if (isset($erreurs['pays'])) aria-invalid="true" aria-describedby="onb-erreur-pays" @endif wire:model="saisie.pays">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'pays'])
</div>
