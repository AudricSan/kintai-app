<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Permissions;
use App\Models\User;
use App\Sauvegardes\Sauvegardes;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Téléchargement d'une archive de sauvegarde : auto-hébergé seulement (l'archive contient TOUTES les organisations),
 * rôle global avec `admin.backups`. Le nom est filtré par expression régulière : aucun chemin venu du client.
 */
final class SauvegardeTelechargementController extends Controller
{
    public function __invoke(Request $request, Sauvegardes $sauvegardes, string $nom): BinaryFileResponse
    {
        abort_unless(config('kintai.mode') === 'selfhosted', 404);

        $utilisateur = $request->user();
        abort_unless($utilisateur instanceof User && Permissions::allows($utilisateur, 'admin.backups'), 403);

        $chemin = $sauvegardes->chemin($nom);
        abort_if($chemin === null, 404);

        return response()->download($chemin, $nom, ['Cache-Control' => 'no-store']);
    }
}
