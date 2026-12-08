<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Desktop;

use App\Actions\Api\Group\Auth\LoginMobileApp;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * Verba Desktop asks every few seconds whether its browser sign-in was approved. Pending until then; once approved it
 * gets its key, exactly once, as if the person had typed their password in the app.
 */
class ClaimVerbaDesktopBrowserSignIn
{
    use AsController;

    public function handle(string $requestId, string $pollSecret, ActionRequest $request): JsonResponse
    {
        return VerbaDesktopBrowserSignIn::locked($requestId, function () use ($requestId, $pollSecret, $request) {
            $entry = VerbaDesktopBrowserSignIn::find($requestId);

            if (!$entry || !hash_equals($entry['poll_secret_hash'], hash('sha256', $pollSecret))) {
                return response()->json(['code' => 'expired', 'message' => __('This sign-in has expired. Start again.')], 410);
            }

            if ($entry['user_id'] === null) {
                return response()->json(['status' => 'pending'], 202);
            }

            VerbaDesktopBrowserSignIn::forget($requestId);

            $user = User::where('id', $entry['user_id'])->where('status', true)->first();
            if (!$user) {
                return response()->json(['code' => 'expired', 'message' => __('This sign-in has expired. Start again.')], 410);
            }

            return app(LoginMobileApp::class)->signedIn($user, $entry['device_name'], $request);
        });
    }

    public function rules(): array
    {
        return [
            'request_id'  => ['required', 'string', 'max:64'],
            'poll_secret' => ['required', 'string', 'max:64'],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        return $this->handle($request->validated('request_id'), $request->validated('poll_secret'), $request);
    }
}
