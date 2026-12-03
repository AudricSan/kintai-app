<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Api\JetonsApi;
use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API : un jeton « lecture seule » ne peut ni créer, ni modifier, ni supprimer, ni décider. À placer après `auth:api`. */
final class RefuserEcritureLectureSeule
{
    public function handle(Request $request, Closure $next): Response
    {
        $jeton = $request->attributes->get(JetonsApi::ATTRIBUT);

        if ($jeton instanceof ApiToken && $jeton->lecture_seule && ! $request->isMethodSafe()) {
            return response()->json(['message' => __('api.read_only_token')], 403);
        }

        return $next($request);
    }
}
