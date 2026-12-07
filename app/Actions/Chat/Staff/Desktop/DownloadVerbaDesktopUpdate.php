<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Desktop;

use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * Where Verba Desktop's updater downloads the update file from. The updater sends the same headers on the download as on
 * the check, including the bearer token, and the private bucket refuses a short link that also carries an Authorization
 * header. So the update answer points here, aiku checks the token, and the redirect to the short link goes to another
 * host, where the HTTP client leaves the Authorization header behind.
 */
class DownloadVerbaDesktopUpdate
{
    use AsController;

    public function asController(string $platform): RedirectResponse
    {
        abort_unless(in_array($platform, VerbaDesktopReleases::PLATFORMS, true), 404);
        $files = VerbaDesktopReleases::platform($platform);
        abort_unless($files !== null, 404);

        return redirect()->away(VerbaDesktopReleases::link($files['updater'], basename($files['updater'])));
    }
}
