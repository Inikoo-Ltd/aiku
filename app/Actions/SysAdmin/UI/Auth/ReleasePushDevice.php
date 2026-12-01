<?php

/*
 * Author: YudhistiraA <dev@aw-advantage.com>
 * Created: Tue, 01 Dec 2026 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\SysAdmin\UI\Auth;

use App\Models\SysAdmin\UserPushSubscription;
use Illuminate\Http\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The login page calls this: nobody is logged in on this device any more, so the last person's private messages stop
 * here. Only the browser itself knows its endpoint, which is why no login is needed.
 */
class ReleasePushDevice
{
    use AsAction;

    public function handle(string $endpoint): void
    {
        UserPushSubscription::where('endpoint', $endpoint)->delete();
    }

    public function rules(): array
    {
        return ['endpoint' => ['required', 'string', 'max:2000']];
    }

    public function asController(ActionRequest $request): Response
    {
        $this->handle($request->validated('endpoint'));

        return response()->noContent();
    }
}
