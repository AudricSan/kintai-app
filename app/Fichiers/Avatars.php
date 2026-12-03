<?php

declare(strict_types=1);

namespace App\Fichiers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Avatars des utilisateurs, sur le disque privé `local` de l'organisation courante (jamais public).
 * Le chemin des fichiers est toujours déduit de l'identifiant et du jeton enregistré en base, jamais d'une saisie.
 */
final class Avatars
{
    public const DISQUE = 'local';

    public function __construct(private readonly ImageAvatar $images) {}

    /**
     * Remplace l'avatar : nouveaux fichiers écrits d'abord, base mise à jour, puis suppression des anciens.
     *
     * @throws ImageInvalide
     */
    public function remplacer(User $user, string $octets): void
    {
        $resultat = $this->images->traiter($octets);
        $ancien = $user->avatar;
        $jeton = bin2hex(random_bytes(16)).'.'.$resultat['extension'];

        $disque = Storage::disk(self::DISQUE);
        $ecrits = $disque->put($this->chemin($user, $jeton, false), $resultat['avatar'])
            && $disque->put($this->chemin($user, $jeton, true), $resultat['miniature']);

        if (! $ecrits) {
            $this->supprimerFichiers($user, $jeton);

            throw new ImageInvalide(__('profile.error_storage'));
        }

        try {
            $user->forceFill(['avatar' => $jeton])->save();
        } catch (\Throwable $e) {
            $this->supprimerFichiers($user, $jeton);

            throw $e;
        }

        if ($ancien !== null) {
            $this->supprimerFichiers($user, $ancien);
        }
    }

    /** Retire l'avatar (fichiers et colonne). */
    public function retirer(User $user): void
    {
        $ancien = $user->avatar;

        if ($ancien === null) {
            return;
        }

        $user->forceFill(['avatar' => null])->save();
        $this->supprimerFichiers($user, $ancien);
    }

    /** Supprime les fichiers d'un utilisateur effacé (colonne conservée : la ligne n'existe plus). */
    public function purger(User $user): void
    {
        if ($user->avatar !== null) {
            $this->supprimerFichiers($user, $user->avatar);
        }
    }

    /** Chemin relatif au disque, ou null si l'utilisateur n'a pas d'avatar. */
    public function cheminDe(User $user, bool $miniature): ?string
    {
        return $user->avatar === null || ! $this->jetonValide($user->avatar) ? null : $this->chemin($user, $user->avatar, $miniature);
    }

    private function chemin(User $user, string $jeton, bool $miniature): string
    {
        [$nom, $extension] = explode('.', $jeton, 2);

        return 'avatars/'.$user->id.'/'.$nom.($miniature ? '-'.ImageAvatar::TAILLE_MINIATURE : '-'.ImageAvatar::TAILLE_AVATAR).'.'.$extension;
    }

    private function jetonValide(string $jeton): bool
    {
        return preg_match('/^[a-f0-9]{32}\.(webp|jpg)$/', $jeton) === 1;
    }

    private function supprimerFichiers(User $user, string $jeton): void
    {
        if (! $this->jetonValide($jeton)) {
            return;
        }

        Storage::disk(self::DISQUE)->delete([$this->chemin($user, $jeton, false), $this->chemin($user, $jeton, true)]);
    }
}
