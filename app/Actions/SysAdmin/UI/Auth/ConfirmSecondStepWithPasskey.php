<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\UI\Auth;

use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse;

/**
 * Someone who has a passkey and no code app is in only once this login was confirmed by a passkey: the password alone,
 * or a remembered browser, is what a thief would have. The session carries PASSED after a passkey sign-in, a passkey
 * confirmation (this response) or adding a passkey in that session; without it TwoFAMiddleware keeps every page behind
 * the passkey screen. Whoever has a code app is asked for the code instead, as before.
 *
 * What this person has is read once and remembered in the session for STATE_SECONDS, so the check costs no query on
 * most requests, and a passkey added or reset from elsewhere is noticed within that time.
 */
class ConfirmSecondStepWithPasskey implements PasskeyConfirmationResponse
{
    public const string PASSED = 'second_step_passed';

    public const string STATE = 'second_step_state';

    public const int STATE_SECONDS = 300;

    /**
     * @return array{has_passkeys: bool, must_have: bool, at: int}
     */
    public static function state(Request $request, User $user): array
    {
        $state = $request->session()->get(self::STATE);
        if (!is_array($state) || ($state['at'] ?? 0) < now()->timestamp - self::STATE_SECONDS) {
            $state = [
                'has_passkeys' => $user->passkeys()->exists(),
                'must_have'    => $user->mustHaveSecondStep(),
                'at'           => now()->timestamp,
            ];
            $request->session()->put(self::STATE, $state);
        }

        return $state;
    }

    public static function mustConfirm(Request $request, User $user): bool
    {
        return !$user->google2fa_secret && !$request->session()->get(self::PASSED) && self::state($request, $user)['has_passkeys'];
    }

    public static function markPassed(Request $request): void
    {
        $request->session()->put(self::PASSED, true);
        $request->session()->forget(self::STATE);
    }

    public function toResponse($request): JsonResponse
    {
        self::markPassed($request);
        Session::put('reloadLayout', '1');

        return new JsonResponse([
            'redirect' => redirect()->intended(route('grp.dashboard.show'))->getTargetUrl(),
        ]);
    }
}
