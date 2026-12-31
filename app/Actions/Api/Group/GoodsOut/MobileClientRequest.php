<?php

/*
 * Author Louis Perez
 * Created on 20-11-2026-10h-05m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsOut;

use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * One write of a phone, named by the client_request_id it made up, is done once. The id is "busy" while the first copy
 * works and "done" for a day after it worked. A second copy waits for a busy one, and is only told "already done" when
 * it is. A first copy that was stopped halfway stays busy for BUSY_SECONDS, then the write may be sent again.
 */
final class MobileClientRequest
{
    private const string BUSY = 'busy';

    private const int BUSY_SECONDS = 120;
    private const int WAIT_MILLISECONDS = 8000;
    private const int WAIT_STEP_MILLISECONDS = 250;

    public static function key(User $user, string $clientRequestId): string
    {
        return self::keyOf($user->id, $clientRequestId);
    }

    public static function keyOf(int $userId, string $clientRequestId): string
    {
        return 'mobile-write:'.$userId.':'.strtolower($clientRequestId);
    }

    /**
     * @template T
     * @param Closure(): T $write
     * @param Closure(): T $alreadyDone
     * @param (Closure(mixed): T)|null $respond builds the answer from what $write returned; a failure in it keeps the request done
     * @return T
     * @throws Throwable
     */
    public static function once(User $user, ?string $clientRequestId, Closure $write, Closure $alreadyDone, ?Closure $respond = null): mixed
    {
        if (!$clientRequestId) {
            return $respond ? $respond($write()) : $write();
        }

        if (!self::claim($user, $clientRequestId)) {
            return $alreadyDone();
        }

        try {
            $written = $write();
        } catch (Throwable $exception) {
            self::release($user, $clientRequestId);

            throw $exception;
        }

        Cache::put(self::key($user, $clientRequestId), true, now()->addDay());

        return $respond ? $respond($written) : $written;
    }

    /**
     * True when the caller may do the write now, false when it is already done. While another copy is busy with it this
     * waits a moment, then answers 503 so the phone keeps the write and sends it again.
     *
     * @throws HttpResponseException
     */
    public static function claim(User $user, string $clientRequestId): bool
    {
        $key = self::key($user, $clientRequestId);

        for ($waited = 0; !Cache::add($key, self::BUSY, self::BUSY_SECONDS); $waited += self::WAIT_STEP_MILLISECONDS) {
            if (self::isDone($user, $clientRequestId)) {
                return false;
            }

            if ($waited >= self::WAIT_MILLISECONDS) {
                throw new HttpResponseException(new JsonResponse(
                    ['message' => __('This is still being saved. Try again in a moment.')],
                    JsonResponse::HTTP_SERVICE_UNAVAILABLE
                ));
            }

            Sleep::for(self::WAIT_STEP_MILLISECONDS)->milliseconds();
        }

        return true;
    }

    /**
     * Frees a claimed write that was not done, so it may be sent again.
     */
    public static function release(User $user, string $clientRequestId): void
    {
        $key = self::key($user, $clientRequestId);
        if (Cache::get($key) === self::BUSY) {
            Cache::forget($key);
        }
    }

    public static function isDone(User $user, ?string $clientRequestId): bool
    {
        return $clientRequestId && !in_array(Cache::get(self::key($user, $clientRequestId)), [null, self::BUSY], true);
    }

    public static function markDoneAfterCommit(User $user, ?string $clientRequestId): void
    {
        if (!$clientRequestId) {
            return;
        }

        $key = self::key($user, $clientRequestId);
        DB::afterCommit(fn () => Cache::put($key, true, now()->addDay()));
    }
}
