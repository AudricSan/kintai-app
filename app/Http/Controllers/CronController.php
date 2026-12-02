<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * Endpoint pour ordonnanceur externe (cron-job.org, UptimeRobot, cron d'hébergeur) : route CENTRALE (aucune organisation
 * résolue, la sauvegarde couvre toute l'installation), sans session ni CSRF. Authentification par jeton Bearer uniquement
 * (jamais dans l'URL, qui finit dans les journaux), comparé en temps constant ; jeton non réglé = l'endpoint n'existe pas.
 */
final class CronController extends Controller
{
    public function sauvegarde(Request $request): JsonResponse
    {
        $attendu = (string) config('kintai.cron.token');

        abort_if($attendu === '', 404);

        $fourni = (string) $request->bearerToken();

        if ($fourni === '' || ! hash_equals($attendu, $fourni)) {
            return response()->json(['message' => 'Unauthenticated.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $code = Artisan::call('kintai:backup');

        return response()->json(['ok' => $code === 0, 'message' => trim(Artisan::output())], $code === 0 ? 200 : 500);
    }
}
