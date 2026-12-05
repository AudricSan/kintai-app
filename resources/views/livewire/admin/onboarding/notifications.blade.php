<p>{{ __('onboarding.notif_intro') }}</p>

<table class="table">
    <tbody>
        @foreach ($courante->canaux() as $canal => $etat)
            <tr wire:key="canal-{{ $canal }}">
                <th scope="row">{{ __('onboarding.notif_channel_'.$canal) }}</th>
                <td><span class="badge">{{ __('onboarding.notif_state_'.$etat) }}</span></td>
            </tr>
        @endforeach
    </tbody>
</table>

<p>{{ __('onboarding.notif_test_help') }}</p>
<div class="toolbar">
    <button class="button" type="button" wire:click="essayer">{{ __('onboarding.notif_test_button') }}</button>
</div>
@if ($retour !== '')
    <p role="{{ $retourErreur ? 'alert' : 'status' }}">{{ __($retour) }}</p>
@endif
