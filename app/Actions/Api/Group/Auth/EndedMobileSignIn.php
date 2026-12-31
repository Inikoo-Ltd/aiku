<?php

/*
 * Author Louis Perez
 * Created on 30-12-2026-16h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Auth;

use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Why a sign-in ended, so the phone can say it the next time it asks something. Only whoever holds the old sign-in
 * gets the answer.
 */
final class EndedMobileSignIn
{
    public const string PASSWORD_CHANGED = 'password_changed';

    private const int REMEMBERED_DAYS = 30;

    public static function remember(PersonalAccessToken $token, string $reason): void
    {
        Cache::put(self::key((string) $token->getKey()), ['token' => $token->token, 'reason' => $reason], now()->addDays(self::REMEMBERED_DAYS));
    }

    public static function reasonFor(?string $bearerToken): ?string
    {
        [$id, $secret] = [...explode('|', (string) $bearerToken, 2), null];
        if (!ctype_digit($id) || $secret === null) {
            return null;
        }

        $ended = Cache::get(self::key($id));

        return is_array($ended) && hash_equals($ended['token'], hash('sha256', $secret)) ? $ended['reason'] : null;
    }

    private static function key(string $tokenId): string
    {
        return 'mobile-sign-in-ended:'.$tokenId;
    }
}
