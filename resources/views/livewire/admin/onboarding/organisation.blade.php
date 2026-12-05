<div class="field">
    <label for="onb-nom">{{ __('onboarding.org_name') }}</label>
    <input id="onb-nom" type="text" maxlength="100" @if (isset($erreurs['nom'])) aria-invalid="true" aria-describedby="onb-erreur-nom" @endif wire:model="saisie.nom" autofocus>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'nom'])
</div>

<div class="field">
    <label for="onb-email-support">{{ __('onboarding.org_support_email') }}</label>
    <input id="onb-email-support" type="email" @if (isset($erreurs['email_support'])) aria-invalid="true" aria-describedby="onb-erreur-email_support" @endif wire:model="saisie.email_support">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'email_support'])
</div>

<div class="field">
    <label for="onb-url-publique">{{ __('onboarding.org_public_url') }}</label>
    <input id="onb-url-publique" type="url" @if (isset($erreurs['url_publique'])) aria-invalid="true" aria-describedby="onb-erreur-url_publique" @endif wire:model="saisie.url_publique">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'url_publique'])
</div>
