{{-- Envoi d'un avatar : fichier choisi puis action dédiée (indépendante de l'enregistrement du reste du formulaire). --}}
<div class="avatar-editor">
    <x-avatar :user="$user" taille="lg" />

    <form wire:submit="envoyerAvatar">
        <div class="field">
            <label for="avatar">{{ __('profile.avatar_choose') }}</label>
            <input id="avatar" type="file" wire:model="avatar" accept="image/jpeg,image/png,image/webp">
            <p>{{ __('profile.avatar_hint', ['max' => 5, 'min' => 64]) }}</p>
            @error('avatar') <p role="alert">{{ $message }}</p> @enderror
        </div>
        <button class="button" type="submit">{{ __('profile.avatar_upload') }}</button>
        @if ($user->avatar !== null)
            <button class="button button--ghost" type="button" wire:click="retirerAvatar">{{ __('profile.avatar_remove') }}</button>
        @endif
    </form>
</div>
