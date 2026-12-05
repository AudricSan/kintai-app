<p>{{ __('onboarding.mail_intro') }}</p>

<div class="field">
    <label for="onb-mail-pilote">{{ __('onboarding.mail_driver') }}</label>
    <select id="onb-mail-pilote" @if (isset($erreurs['pilote'])) aria-invalid="true" aria-describedby="onb-erreur-pilote" @endif wire:model.live="saisie.pilote">
        <option value="log">{{ __('onboarding.mail_driver_log') }}</option>
        <option value="smtp">{{ __('onboarding.mail_driver_smtp') }}</option>
    </select>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'pilote'])
</div>

<div class="field">
    <label for="onb-mail-adresse">{{ __('onboarding.mail_from_address') }}</label>
    <input id="onb-mail-adresse" type="email" @if (isset($erreurs['adresse'])) aria-invalid="true" aria-describedby="onb-erreur-adresse" @endif wire:model="saisie.adresse">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'adresse'])
</div>

<div class="field">
    <label for="onb-mail-nom">{{ __('onboarding.mail_from_name') }}</label>
    <input id="onb-mail-nom" type="text" @if (isset($erreurs['nom'])) aria-invalid="true" aria-describedby="onb-erreur-nom" @endif wire:model="saisie.nom">
    @include('livewire.admin.onboarding._erreur', ['champ' => 'nom'])
</div>

@if (($saisie['pilote'] ?? 'log') === 'smtp')
    <div class="field">
        <label for="onb-mail-hote">{{ __('onboarding.mail_host') }}</label>
        <input id="onb-mail-hote" type="text" autocomplete="off" @if (isset($erreurs['hote'])) aria-invalid="true" aria-describedby="onb-erreur-hote" @endif wire:model="saisie.hote">
        @include('livewire.admin.onboarding._erreur', ['champ' => 'hote'])
    </div>

    <div class="field">
        <label for="onb-mail-port">{{ __('onboarding.mail_port') }}</label>
        <input id="onb-mail-port" type="number" min="1" max="65535" @if (isset($erreurs['port'])) aria-invalid="true" aria-describedby="onb-erreur-port" @endif wire:model="saisie.port">
        @include('livewire.admin.onboarding._erreur', ['champ' => 'port'])
    </div>

    <div class="field">
        <label for="onb-mail-chiffrement">{{ __('onboarding.mail_encryption') }}</label>
        <select id="onb-mail-chiffrement" @if (isset($erreurs['chiffrement'])) aria-invalid="true" aria-describedby="onb-erreur-chiffrement" @endif wire:model="saisie.chiffrement">
            <option value="smtps">{{ __('onboarding.mail_encryption_smtps') }}</option>
            <option value="smtp">{{ __('onboarding.mail_encryption_smtp') }}</option>
        </select>
        @include('livewire.admin.onboarding._erreur', ['champ' => 'chiffrement'])
    </div>

    <div class="field">
        <label for="onb-mail-utilisateur">{{ __('onboarding.mail_username') }}</label>
        <input id="onb-mail-utilisateur" type="text" autocomplete="off" @if (isset($erreurs['utilisateur'])) aria-invalid="true" aria-describedby="onb-erreur-utilisateur" @endif wire:model="saisie.utilisateur">
        @include('livewire.admin.onboarding._erreur', ['champ' => 'utilisateur'])
    </div>

    <div class="field">
        <label for="onb-mail-mot-de-passe">{{ __('onboarding.mail_password') }}</label>
        <input id="onb-mail-mot-de-passe" type="password" autocomplete="new-password" @if (isset($erreurs['mot_de_passe'])) aria-invalid="true" aria-describedby="onb-erreur-mot_de_passe" @endif wire:model="saisie.mot_de_passe">
        <p>{{ ($saisie['mot_de_passe_defini'] ?? false) ? __('onboarding.mail_password_kept') : __('onboarding.mail_password_none') }}</p>
        @include('livewire.admin.onboarding._erreur', ['champ' => 'mot_de_passe'])
    </div>

    @if ($saisie['mot_de_passe_defini'] ?? false)
        <div class="field">
            <label for="onb-mail-effacer">
                <input id="onb-mail-effacer" type="checkbox" wire:model="saisie.effacer_mot_de_passe">
                {{ __('onboarding.mail_password_clear') }}
            </label>
        </div>
    @endif
@endif

<p>{{ __('onboarding.mail_test_help') }}</p>
<div class="toolbar">
    <button class="button" type="button" wire:click="essayer">{{ __('onboarding.mail_test_button') }}</button>
</div>
@if ($retour !== '')
    <p role="{{ $retourErreur ? 'alert' : 'status' }}">{{ __($retour) }}</p>
@endif
