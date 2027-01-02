<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 02 Jan 2027 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Throwable;
use Tighten\Ziggy\Ziggy;

/**
 * Ziggy works out its list for every named route of the application before it filters it to one group, and to do so it
 * reflects on the action of each route. That loads about 5,000 classes and took 0.8 s and 180 MB on the first page of
 * every Octane worker. A deploy writes the list once (ziggy-routes:cache) and each worker reads it when it starts.
 * Without a list, or with one older than the cached routes, Ziggy works it out as before.
 */
class SavedZiggyRoutes extends Ziggy
{
    public static function path(): string
    {
        return getenv('APP_ZIGGY_ROUTES_CACHE') ?: app()->bootstrapPath('cache/ziggy-routes.php');
    }

    public static function write(): ?int
    {
        static::$cache = null;
        new Ziggy();

        $path    = self::path();
        $content = '<?php return '.var_export(static::$cache->toArray(), true).';'.PHP_EOL;

        File::replace($path, $content);

        if (File::get($path) !== $content) {
            File::delete($path);

            return null;
        }

        return static::$cache->count();
    }

    public static function read(): bool
    {
        $path        = self::path();
        $routesCache = app()->getCachedRoutesPath();

        try {
            if (!is_file($path) || !is_file($routesCache) || filemtime($path) < filemtime($routesCache)) {
                return false;
            }

            $listed = require $path;
        } catch (Throwable) {
            return false;
        }

        if (!is_array($listed) || !$listed) {
            return false;
        }

        static::$cache = new Collection($listed);

        return true;
    }
}
