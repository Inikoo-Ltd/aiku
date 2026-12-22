<?php

/*
 * author Louis Perez
 * created on 15-01-2026-10h-19m
 * github: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Http\Middleware;

use App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey;
use Closure;

class EnforcesTwoFAMiddleware
{
    public function handle($request, Closure $next)
    {
        // Ignore in Local
        if (app()->isLocal()) {
            return $next($request);
        }

        $user = $request->user();
        if (!$user || $user->google2fa_secret) {
            return $next($request);
        }

        $state = ConfirmSecondStepWithPasskey::state($request, $user);
        if ($state['has_passkeys'] || !$state['must_have']) {
            return $next($request);
        }

        return redirect()->route('grp.login.require2fa');
    }
}
