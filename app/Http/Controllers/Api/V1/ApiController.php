<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/** Base des contrôleurs de l'API v1 : l'utilisateur est celui du jeton (garde `api`). */
abstract class ApiController extends Controller
{
    protected function acteur(Request $request): User
    {
        $acteur = $request->user();
        abort_unless($acteur instanceof User, 401);

        return $acteur;
    }
}
