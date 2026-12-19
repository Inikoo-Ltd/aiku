<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Desktop\UI;

use App\Actions\Chat\Staff\Desktop\GetVerbaDesktopDownloads;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * What a computer's window of the old Verba web app installed from Chrome shows instead of the chat: Verba is now only
 * Verba Desktop, so it offers the download and says how to remove the old window.
 */
class ShowVerbaOldChromeApp
{
    use AsController;

    public function asController(): Response
    {
        return Inertia::render('Chat/VerbaOldChromeApp', [
            'title'     => __('Verba is now Verba Desktop'),
            'downloads' => app(GetVerbaDesktopDownloads::class)->handle()['downloads'],
        ]);
    }
}
