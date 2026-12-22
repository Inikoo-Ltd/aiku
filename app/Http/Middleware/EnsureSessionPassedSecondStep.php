<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey;
use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use PragmaRX\Google2FALaravel\Support\Authenticator;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staff JSON API also answers a browser session (Sanctum stateful), and that session may be one that only knew the
 * password. Such a session gets nothing here until the code app or the passkey confirmed it, the same rule the pages
 * follow (TwoFAMiddleware). Calls with an API token, and visitors with no account, are not touched.
 */
class EnsureSessionPassedSecondStep
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isLocal() || !$request->hasSession()) {
            return $next($request);
        }

        $user = auth('sanctum')->user();
        if (!$user instanceof User || !$user->currentAccessToken() instanceof TransientToken) {
            return $next($request);
        }

        abort_if(
            ConfirmSecondStepWithPasskey::mustConfirm($request, $user) || !(new Authenticator($request))->isAuthenticated(),
            423,
            __('Confirm with your passkey')
        );

        return $next($request);
    }
}
