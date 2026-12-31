<?php

/*
 * Author Louis Perez
 * Created on 30-12-2026-16h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Auth;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Which phone a sign-in is on. The staff apps on one phone send the same X-Aiku-Phone (a hash on Android, a UUID on
 * iPhone), and two phones of the same model send different ones. It is kept with the sign-in as an ability, so its name
 * stays "mobile|<device name>". Older apps and Verba Desktop do not send it: their sign-ins have no phone.
 */
final class MobilePhone
{
    public const string HEADER = 'X-Aiku-Phone';

    private const string ABILITY_PREFIX = 'phone:';

    public static function abilityFrom(Request $request): ?string
    {
        $phone = strtolower(trim((string) $request->header(self::HEADER)));

        return preg_match('/^[a-f0-9]{64}$/', $phone) || Str::isUuid($phone) ? self::ABILITY_PREFIX.$phone : null;
    }

    public static function abilityOf(PersonalAccessToken $token): ?string
    {
        return collect($token->abilities ?? [])->first(fn (mixed $ability) => is_string($ability) && str_starts_with($ability, self::ABILITY_PREFIX));
    }

    /**
     * A phone that signed in before its app sent X-Aiku-Phone gets it on its next request.
     */
    public static function remember(Request $request): void
    {
        $phone = self::abilityFrom($request);
        $token = $request->user()?->currentAccessToken();

        if ($phone === null || !$token instanceof PersonalAccessToken || !$token->exists || !str_starts_with((string) $token->name, 'mobile|') || self::abilityOf($token) === $phone) {
            return;
        }

        $token->forceFill([
            'abilities' => [...array_diff($token->abilities ?? [], [self::abilityOf($token)]), $phone],
        ])->save();
    }

    /**
     * The sign-ins that a new one with the same name takes over: those of the same phone, and those without a phone.
     */
    public static function whereReplacedBy(Builder $tokens, ?string $phone): void
    {
        $tokens->where(function (Builder $query) use ($phone) {
            $query->where('abilities', 'not like', '%"'.self::ABILITY_PREFIX.'%');
            if ($phone !== null) {
                $query->orWhere('abilities', 'like', '%"'.$phone.'"%');
            }
        });
    }

    public static function whereOnAnotherPhone(Builder $tokens, string $phone): void
    {
        $tokens->where('abilities', 'not like', '%"'.$phone.'"%');
    }
}
