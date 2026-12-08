<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Desktop;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * Verba Desktop asks to be signed in from the browser: it gets a link to open there and a poll secret it keeps to itself.
 */
class StartVerbaDesktopBrowserSignIn
{
    use AsController;

    public function handle(string $deviceName, ?string $place): array
    {
        $requestId  = Str::random(40);
        $pollSecret = Str::random(48);
        $code       = (string) random_int(100000, 999999);

        VerbaDesktopBrowserSignIn::put($requestId, [
            'poll_secret_hash' => hash('sha256', $pollSecret),
            'device_name'      => $deviceName,
            'place'            => $place,
            'code'             => $code,
            'user_id'          => null,
            'wrong_codes'      => 0,
            'expires_at'       => now()->addSeconds(VerbaDesktopBrowserSignIn::SECONDS)->getTimestamp(),
        ]);

        return [
            'request_id'  => $requestId,
            'poll_secret' => $pollSecret,
            'code'        => $code,
            'approve_url' => route('grp.chat.staff.desktop.sign_in.show', ['requestId' => $requestId]),
            'expires_in'  => VerbaDesktopBrowserSignIn::SECONDS,
        ];
    }

    public function rules(): array
    {
        return [
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $place = collect([$request->header('CF-IPCity'), $request->header('CF-IPCountry')])->filter(fn ($part) => filled($part) && $part !== 'XX')->implode(', ');

        return response()->json($this->handle($request->validated('device_name'), $place ?: null));
    }
}
