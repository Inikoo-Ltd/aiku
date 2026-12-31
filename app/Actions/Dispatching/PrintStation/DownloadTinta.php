<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-17h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use Lorisleiva\Actions\Concerns\AsController;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadTinta
{
    use AsController;

    public function asController(string $platform): StreamedResponse
    {
        $path = TintaInstallers::newest($platform);
        abort_if($path === null, 404);

        return TintaInstallers::disk()->download($path);
    }
}
