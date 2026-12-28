<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Notes;

use App\Actions\SysAdmin\User\AuthoriseUserWithLegacyPassword;
use App\Enums\SysAdmin\User\UserAuthTypeEnum;
use App\Models\SysAdmin\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The locked key is worth guessing at, so a stolen session or phone does not get it: the person gives their aiku password
 * first, which opens it for this one sign-in only.
 */
class StaffNotesAccess
{
    private const string SESSION_KEY = 'staff_notes_open';

    private const int OPEN_HOURS = 12;

    private const int ATTEMPTS = 5;

    private const int ATTEMPTS_SECONDS = 900;

    public static function isOpen(Request $request): bool
    {
        $token = $request->user()->currentAccessToken();
        $open  = match (true) {
            $token instanceof PersonalAccessToken => Cache::get(self::tokenKey($token)),
            $request->hasSession()                => $request->session()->get(self::SESSION_KEY),
            default                               => null,
        };

        return is_array($open) && $open['until'] > now()->timestamp && hash_equals(self::passwordMark($request->user()), $open['mark']);
    }

    public static function ensureOpen(Request $request): void
    {
        abort_unless(self::isOpen($request), 423, __('Confirm your password first.'));
    }

    /**
     * @throws ValidationException
     */
    public static function open(Request $request, string $password): void
    {
        /** @var User $user */
        $user    = $request->user();
        $limiter = 'staff-notes-password|'.$user->id;

        if (RateLimiter::hit($limiter, self::ATTEMPTS_SECONDS) > self::ATTEMPTS) {
            throw ValidationException::withMessages(['password' => trans('auth.throttle', ['seconds' => RateLimiter::availableIn($limiter), 'minutes' => ceil(RateLimiter::availableIn($limiter) / 60)])]);
        }
        if (!self::isPasswordOf($user, $password)) {
            throw ValidationException::withMessages(['password' => __('This is not your password.')]);
        }

        RateLimiter::clear($limiter);
        $open  = ['mark' => self::passwordMark($user), 'until' => now()->addHours(self::OPEN_HOURS)->timestamp];
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            Cache::put(self::tokenKey($token), $open, now()->addHours(self::OPEN_HOURS));

            return;
        }
        abort_unless($request->hasSession(), 403);
        $request->session()->put(self::SESSION_KEY, $open);
    }

    private static function isPasswordOf(User $user, string $password): bool
    {
        if (config('app.with_user_legacy_passwords') && $user->auth_type == UserAuthTypeEnum::AURORA) {
            return (bool) AuthoriseUserWithLegacyPassword::run($user, ['username' => $user->username, 'password' => $password]);
        }

        return Hash::check($password, (string) $user->password);
    }

    private static function tokenKey(PersonalAccessToken $token): string
    {
        return 'staff-notes-open|'.$token->id;
    }

    /**
     * A changed password closes every sign-in that was open.
     */
    private static function passwordMark(User $user): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->auth_type?->value.'|'.$user->password.'|'.$user->legacy_password, (string) config('app.key'));
    }
}
