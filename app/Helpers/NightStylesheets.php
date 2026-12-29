<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Helpers;

/**
 * Dark view of the back office (INI-791). The build keeps beside every stylesheet a twin that carries the dark
 * colours as well (x.css -> x.night.css, nightStylesheetTwins in vite.app-plugins.mjs), so that a light page
 * loads exactly the stylesheet it loaded before the dark view existed. Only a page known to be dark is sent the
 * twins: the person chose dark, or chose to follow a device that said it is dark the last time it loaded a page.
 * A device seen for the first time is corrected in the page itself (app-grp.blade.php, useAppearance.ts).
 */
final class NightStylesheets
{
    public const string DEVICE_COOKIE = 'aiku_device_scheme';

    public static function wanted(?string $appearance, ?string $cookieHeader): bool
    {
        return $appearance === 'dark'
            || ($appearance === 'system' && str_contains((string) $cookieHeader, self::DEVICE_COOKIE.'=dark'));
    }

    public static function tags(string $tags): string
    {
        return preg_replace('/(?<!\.night)\.css"/', '.night.css"', $tags);
    }
}
