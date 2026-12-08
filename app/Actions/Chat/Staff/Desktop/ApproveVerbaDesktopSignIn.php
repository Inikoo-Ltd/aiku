<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Desktop;

use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * The signed-in person lets a waiting Verba Desktop sign in as them by typing the code that app shows, so a link sent by
 * somebody else, even from the same office, cannot sign their app in as you.
 */
class ApproveVerbaDesktopSignIn
{
    use AsController;

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(User $user, string $requestId, ?string $code): void
    {
        StaffHelpGrant::refuseLastingChange([$user]);

        VerbaDesktopBrowserSignIn::locked($requestId, function () use ($user, $requestId, $code) {
            $entry = VerbaDesktopBrowserSignIn::find($requestId);

            if (!$entry) {
                throw ValidationException::withMessages(['code' => __('This sign-in has expired. Start again from Verba Desktop.')]);
            }

            if ($entry['user_id'] !== null) {
                if ($entry['user_id'] === $user->id) {
                    return;
                }
                throw ValidationException::withMessages(['code' => __('This sign-in has expired. Start again from Verba Desktop.')]);
            }

            if (!hash_equals($entry['code'], trim((string) $code))) {
                $entry['wrong_codes']++;
                if ($entry['wrong_codes'] >= VerbaDesktopBrowserSignIn::MAX_WRONG_CODES) {
                    VerbaDesktopBrowserSignIn::forget($requestId);

                    throw ValidationException::withMessages(['code' => __('Too many wrong codes. Start again from Verba Desktop.')]);
                }
                VerbaDesktopBrowserSignIn::put($requestId, $entry);

                throw ValidationException::withMessages(['code' => __('That is not the code Verba Desktop shows.')]);
            }

            $entry['user_id'] = $user->id;
            VerbaDesktopBrowserSignIn::put($requestId, $entry);
        });
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:12'],
        ];
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asController(string $requestId, ActionRequest $request): RedirectResponse
    {
        $this->handle($request->user(), $requestId, $request->validated('code'));

        return back();
    }
}
