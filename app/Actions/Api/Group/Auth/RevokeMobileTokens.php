<?php

/*
 * Author Louis Perez
 * Created on 12-11-2026-09h-08m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Auth;

use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateApiTokens;
use App\Actions\SysAdmin\User\Hydrators\UserHydrateApiTokens;
use App\Models\SysAdmin\User;
use Laravel\Sanctum\PersonalAccessToken;
use Lorisleiva\Actions\Concerns\AsObject;

class RevokeMobileTokens
{
    use AsObject;

    /**
     * @param string|null $keepPhone the phone whose apps stay signed in, as MobilePhone gives it
     * @param string|null $reason why, as EndedMobileSignIn names it, for the text on the phones that are signed out
     */
    public function handle(User $user, ?int $keepTokenId = null, ?string $keepPhone = null, ?string $reason = null): void
    {
        $tokens = $user->tokens()
            ->where('name', 'like', 'mobile|%')
            ->when($keepTokenId !== null, fn ($query) => $query->whereKeyNot($keepTokenId))
            ->when($keepPhone !== null, fn ($query) => MobilePhone::whereOnAnotherPhone($query, $keepPhone))
            ->get();

        if ($reason !== null) {
            $tokens->each(fn (PersonalAccessToken $token) => EndedMobileSignIn::remember($token, $reason));
        }

        $user->tokens()->whereKey($tokens->modelKeys())->delete();

        UserHydrateApiTokens::run($user);
        GroupHydrateApiTokens::dispatch($user->group);
    }

    /**
     * Every action that saves a password calls this right after saving.
     */
    public static function afterPasswordChange(User $user, ?int $keepTokenId = null, ?string $keepPhone = null): void
    {
        if ($user->wasChanged('password')) {
            self::run($user, $keepTokenId, $keepPhone, EndedMobileSignIn::PASSWORD_CHANGED);
        }
    }
}
