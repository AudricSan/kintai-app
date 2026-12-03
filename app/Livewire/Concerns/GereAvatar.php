<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Fichiers\Avatars;
use App\Fichiers\ImageAvatar;
use App\Fichiers\ImageInvalide;
use App\Models\User;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Envoi et retrait d'un avatar depuis un composant. Chaque action recharge la cible et réautorise
 * (`utilisateurAvatar()` doit lever un 403 si l'acteur n'a pas le droit) : l'identifiant public n'est jamais une preuve.
 */
trait GereAvatar
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $avatar = null;

    /** Cible de l'avatar, rechargée en base ; abort(403) sans droit. */
    abstract protected function utilisateurAvatar(): User;

    public function envoyerAvatar(Avatars $avatars): void
    {
        $cible = $this->utilisateurAvatar();

        $this->validate(['avatar' => ['required', 'file', 'max:'.(int) (ImageAvatar::TAILLE_MAX_OCTETS / 1024)]], [], ['avatar' => __('profile.avatar')]);

        try {
            $avatars->remplacer($cible, (string) file_get_contents((string) $this->avatar?->getRealPath()));
        } catch (ImageInvalide $e) {
            $this->addError('avatar', $e->getMessage());

            return;
        } finally {
            // Le fichier temporaire de Livewire ne doit pas survivre.
            $this->avatar?->delete();
            $this->avatar = null;
        }

        session()->flash('statut', __('profile.avatar_saved'));
        $this->avatarMisAJour($cible);
    }

    public function retirerAvatar(Avatars $avatars): void
    {
        $cible = $this->utilisateurAvatar();
        $avatars->retirer($cible);

        session()->flash('statut', __('profile.avatar_removed'));
        $this->avatarMisAJour($cible);
    }

    /** Point d'extension : rafraîchir ce que le composant garde de la cible. */
    protected function avatarMisAJour(User $cible): void {}
}
