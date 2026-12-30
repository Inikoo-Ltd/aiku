<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Models\Dispatching\PrintStation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A print station signs in with its own token, which opens the print station calls and nothing else:
 * it is not a Sanctum token, so no route behind auth:sanctum knows it.
 */
class AuthenticatePrintStation
{
    public const string REQUEST_ATTRIBUTE = 'printStation';

    private const int REMEMBER_SEEN_EVERY_SECONDS = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $token   = (string) $request->bearerToken();
        $station = $token === '' ? null : PrintStation::where('token_hash', PrintStation::hashSecret($token))->first();

        abort_if($station === null, 401, 'This print station is not paired');

        if ($station->last_seen_at === null || $station->last_seen_at->lt(now()->subSeconds(self::REMEMBER_SEEN_EVERY_SECONDS))) {
            $station->update(['last_seen_at' => now()]);
        }

        $request->attributes->set(self::REQUEST_ATTRIBUTE, $station);

        return $next($request);
    }
}
