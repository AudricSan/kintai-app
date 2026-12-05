<div class="field">
    <label for="onb-ops-auto">{{ __('onboarding.ops_auto') }}</label>
    <select id="onb-ops-auto" @if (isset($erreurs['sauvegarde_auto'])) aria-invalid="true" aria-describedby="onb-erreur-sauvegarde_auto" @endif wire:model="saisie.sauvegarde_auto">
        <option value="1">{{ __('onboarding.ops_auto_on') }}</option>
        <option value="0">{{ __('onboarding.ops_auto_off') }}</option>
    </select>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'sauvegarde_auto'])
</div>

<div class="field">
    <label for="onb-ops-retention">{{ __('onboarding.ops_retention') }}</label>
    <input id="onb-ops-retention" type="number" min="1" max="365" step="1" @if (isset($erreurs['retention'])) aria-invalid="true" aria-describedby="onb-erreur-retention" @endif wire:model="saisie.retention">
    <p>{{ __('onboarding.ops_retention_hint') }}</p>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'retention'])
</div>

<div class="field">
    <label for="onb-ops-canal">{{ __('onboarding.ops_channel') }}</label>
    <select id="onb-ops-canal" @if (isset($erreurs['canal'])) aria-invalid="true" aria-describedby="onb-erreur-canal" @endif wire:model="saisie.canal">
        <option value="stable">{{ __('onboarding.ops_channel_stable') }}</option>
        <option value="preversions">{{ __('onboarding.ops_channel_preversions') }}</option>
    </select>
    @include('livewire.admin.onboarding._erreur', ['champ' => 'canal'])
</div>

<p>{{ __('onboarding.ops_cron_help') }}</p>
<p><code>{{ $courante->commandeCron() }}</code></p>
