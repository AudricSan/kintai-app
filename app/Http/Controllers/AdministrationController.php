<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\MenuAdministration;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Accueil de l'espace d'administration de l'organisation : les tâches regroupées, selon les droits de chacun. */
final class AdministrationController extends Controller
{
    public function index(Request $request, MenuAdministration $menu): View
    {
        $utilisateur = $request->user();

        abort_unless($utilisateur instanceof User, 403);

        $groupes = $menu->groupes($utilisateur);

        // Rien à administrer avec ces droits : l'espace n'existe pas pour cet utilisateur.
        abort_if($groupes === [], 403);

        return view('admin.index', ['groupes' => $groupes]);
    }
}
