<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Desktop\UI;

use App\Actions\Chat\Staff\Desktop\VerbaDesktopBrowserSignIn;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * The page Verba Desktop opens in the browser: the person, already signed in to aiku (with their passkey if they like),
 * confirms that this Verba Desktop may sign in as them by typing the code the app shows.
 */
class ShowVerbaDesktopSignIn
{
    use AsController;

    public function asController(string $requestId, ActionRequest $request): Response
    {
        $entry = VerbaDesktopBrowserSignIn::find($requestId);

        return Inertia::render('Chat/VerbaDesktopSignIn', [
            'title'       => __('Sign in to Verba Desktop'),
            'state'       => !$entry ? 'expired' : ($entry['user_id'] === null ? 'pending' : 'approved'),
            'device_name' => $entry['device_name'] ?? null,
            'place'       => $entry['place'] ?? null,
            'user_name'   => $request->user()->contact_name ?: $request->user()->username,
            'approve_url' => route('grp.chat.staff.desktop.sign_in.approve', ['requestId' => $requestId]),
        ]);
    }
}
