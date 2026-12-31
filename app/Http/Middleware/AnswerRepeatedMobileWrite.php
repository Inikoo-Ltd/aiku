<?php

/*
 * Author Louis Perez
 * Created on 30-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * A phone sends a write again when its answer got lost on the way back. Every write of the apps carries its own
 * X-Aiku-Request-Id, so the second copy gets the answer of the first instead of doing the work twice. It runs before
 * the route bindings, because the first copy may have deleted the record. Older apps send no id and are not touched.
 */
class AnswerRepeatedMobileWrite
{
    public const string HEADER = 'X-Aiku-Request-Id';

    private const int ANSWER_KEPT_SECONDS = 6 * 3600;
    private const int BUSY_SECONDS = 150;
    private const int WAIT_MILLISECONDS = 15000;
    private const int WAIT_STEP_MILLISECONDS = 250;
    private const int LARGEST_KEPT_ANSWER_BYTES = 2 * 1024 * 1024;

    /**
     * Their answer holds a sign-in token, which is never kept.
     */
    private const array NEVER_KEPT_ROUTES = [
        'grp.api.mobile.login',
        'grp.api.mobile.verba.desktop_sign_in.*',
        'grp.api.mobile.broadcasting.auth',
    ];

    public function handle(Request $request, Closure $next): BaseResponse
    {
        $requestId = strtolower((string) $request->header(self::HEADER));

        if ($request->isMethodSafe() || !Str::isUuid($requestId) || $request->routeIs(self::NEVER_KEPT_ROUTES)) {
            return $next($request);
        }

        $key     = $this->key($request, $requestId);
        $busyKey = $key.':busy';

        for ($waited = 0; !Cache::add($busyKey, true, self::BUSY_SECONDS); $waited += self::WAIT_STEP_MILLISECONDS) {
            if ($kept = $this->keptAnswer($key)) {
                return $kept;
            }

            if ($waited >= self::WAIT_MILLISECONDS) {
                return new JsonResponse(['message' => __('This is still being saved. Try again in a moment.', [], SetMobileApiLocale::requestedLocale($request->header('Accept-Language')))], BaseResponse::HTTP_SERVICE_UNAVAILABLE);
            }

            Sleep::for(self::WAIT_STEP_MILLISECONDS)->milliseconds();
        }

        try {
            if ($kept = $this->keptAnswer($key)) {
                return $kept;
            }

            $response = $next($request);
            $this->keep($key, $response);

            return $response;
        } finally {
            Cache::forget($busyKey);
        }
    }

    private function key(Request $request, string $requestId): string
    {
        return implode(':', [
            'mobile-answer',
            $request->user()?->getAuthIdentifier() ?? 'guest',
            $requestId,
            hash('xxh128', $request->method().' '.$request->path()),
        ]);
    }

    private function keptAnswer(string $key): ?BaseResponse
    {
        $kept = Cache::get($key);
        if (!is_array($kept)) {
            return null;
        }

        return new Response(
            gzuncompress(base64_decode(Crypt::decryptString($kept['content']))),
            $kept['status'],
            array_filter(['Content-Type' => $kept['content_type']])
        );
    }

    /**
     * A refusal or an error did nothing, so the next copy may try again.
     */
    private function keep(string $key, BaseResponse $response): void
    {
        $content = $response->getContent();

        if (!$response->isSuccessful() || $content === false || strlen($content) > self::LARGEST_KEPT_ANSWER_BYTES) {
            return;
        }

        Cache::put($key, [
            'status'       => $response->getStatusCode(),
            'content_type' => $response->headers->get('Content-Type'),
            'content'      => Crypt::encryptString(base64_encode(gzcompress($content))),
        ], self::ANSWER_KEPT_SECONDS);
    }
}
