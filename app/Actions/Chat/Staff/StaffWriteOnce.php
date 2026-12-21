<?php

/*
 * Author Louis Perez
 * Created on 21-12-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff;

use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A message, or a "Send later" one, that a person tries again because the answer was lost is saved once: the app sends
 * the same idempotency_key and gets back what the first try saved. A try that is still being saved is waited for.
 */
final class StaffWriteOnce
{
    public const array RULES = ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'];

    private const int HELD_SECONDS = 300;

    private const int WAIT_SECONDS = 15;

    /**
     * @template T of Model
     * @param Closure(): T $write
     * @param Closure(int): (T|null) $find
     * @return T
     */
    public static function run(User $user, Model $target, string $what, ?string $idempotencyKey, Closure $write, Closure $find): Model
    {
        if (!$idempotencyKey) {
            return $write();
        }

        $key = implode(':', ['staff-write-once', $what, $user->id, $target->getTable(), $target->getKey(), $idempotencyKey]);

        try {
            return Cache::lock($key.':lock', self::HELD_SECONDS)->block(self::WAIT_SECONDS, function () use ($key, $write, $find) {
                $savedId = Cache::get($key);
                $saved   = $savedId ? $find((int) $savedId) : null;
                if ($saved) {
                    return $saved;
                }

                $written = $write();
                Cache::put($key, $written->getKey(), now()->addDay());

                return $written;
            });
        } catch (LockTimeoutException) {
            abort(409, __('This message is already being sent.'));
        }
    }
}
