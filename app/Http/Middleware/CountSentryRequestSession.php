<?php

/*
 * Author: Raul Perusquia
 * Created: Sat, 02 Jan 2027 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts, per release and UTC minute, every request Laravel answers as one Sentry session, crashed when the
 * status is 500 or above. The PHP SDK cannot send sessions, so a scheduled command posts these totals to
 * Sentry for Crash Free Sessions. It runs after the response is sent and never fails a request.
 */
class CountSentryRequestSession
{
    public const int KEEP_SECONDS = 7200;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $release = config('sentry.release');
        if (empty(config('sentry.dsn')) || empty($release)) {
            return;
        }

        $key   = self::key(now('UTC'));
        $field = $release.'|'.($response->getStatusCode() >= 500 ? 'crashed' : 'exited');
        try {
            Redis::connection()->pipeline(function ($pipe) use ($key, $field) {
                $pipe->hincrby($key, $field, 1);
                $pipe->expire($key, self::KEEP_SECONDS);
            });
        } catch (Throwable) {
            return;
        }
    }

    public static function key(Carbon $minute): string
    {
        return 'sentry_request_sessions:'.$minute->format('YmdHi');
    }
}
