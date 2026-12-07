<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-11h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Desktop;

use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * Sends a signed-in staff member to a short link for the newest Verba Desktop installer of one platform.
 */
class DownloadVerbaDesktop
{
    use AsController;

    public function asController(string $platform): RedirectResponse
    {
        abort_unless(in_array($platform, VerbaDesktopReleases::PLATFORMS, true), 404);
        $files = VerbaDesktopReleases::platform($platform);
        abort_unless($files !== null, 404);

        return redirect()->away(VerbaDesktopReleases::link($files['installer'], basename($files['installer'])));
    }
}
