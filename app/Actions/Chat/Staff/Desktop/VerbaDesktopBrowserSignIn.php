<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Desktop;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * A Verba Desktop sign-in waiting to be approved in the browser, where the person can use their passkey. The request id
 * travels in the approval link; only the app holds the poll secret that turns an approval into its key. Kept for
 * ten minutes in the cache, and taken out when the app collects the key, so each approval signs in one app once.
 */
final class VerbaDesktopBrowserSignIn
{
    public const int SECONDS = 600;

    public const int MAX_WRONG_CODES = 5;

    /**
     * @return array{poll_secret_hash: string, device_name: string, place: string|null, code: string, user_id: int|null, wrong_codes: int, expires_at: int}|null
     */
    public static function find(string $requestId): ?array
    {
        $entry = Cache::get(self::key($requestId));

        return is_array($entry) && $entry['expires_at'] > now()->getTimestamp() ? $entry : null;
    }

    /**
     * @param array<string, mixed> $entry
     */
    public static function put(string $requestId, array $entry): void
    {
        Cache::put(self::key($requestId), $entry, max(1, $entry['expires_at'] - now()->getTimestamp()));
    }

    public static function forget(string $requestId): void
    {
        Cache::forget(self::key($requestId));
    }

    /**
     * @template T
     * @param Closure(): T $change
     * @return T
     */
    public static function locked(string $requestId, Closure $change): mixed
    {
        return Cache::lock(self::key($requestId).':lock', 10)->block(5, $change);
    }

    private static function key(string $requestId): string
    {
        return 'verba-desktop-sign-in:'.hash('sha256', $requestId);
    }
}
