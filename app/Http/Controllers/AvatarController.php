<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Fichiers\Avatars;
use App\Fichiers\ImageAvatar;
use App\Models\User;
use App\Services\UserAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Affiche l'avatar d'un utilisateur de l'organisation courante (route tenant, session obligatoire).
 * Le fichier est déduit de la base (jamais d'un chemin fourni), le type de contenu est fixe et dérivé de l'extension
 * que le serveur a lui-même écrite. Le cache est privé et revalidé (ETag) : un droit retiré prend effet immédiatement.
 */
final class AvatarController extends Controller
{
    public function __invoke(Request $request, Avatars $avatars, UserAccess $acces, User $user, string $taille): Response
    {
        $acteur = $request->user();
        abort_unless($acteur instanceof User && $acces->peutVoirAvatar($acteur, $user), 403);

        $chemin = $avatars->cheminDe($user, $taille === (string) ImageAvatar::TAILLE_MINIATURE);
        $disque = Storage::disk(Avatars::DISQUE);
        abort_if($chemin === null || ! $disque->exists($chemin), 404);

        $reponse = response($disque->get($chemin), 200, [
            'Content-Type' => ImageAvatar::typeMime(pathinfo($chemin, PATHINFO_EXTENSION)),
            'Content-Disposition' => 'inline; filename="avatar.'.pathinfo($chemin, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Cache-Control' => 'private, no-cache',
        ]);
        $reponse->setEtag(sha1($chemin));
        $reponse->isNotModified($request);

        return $reponse;
    }
}
