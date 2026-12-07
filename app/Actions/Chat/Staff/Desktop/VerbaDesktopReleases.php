<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-11h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Desktop;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The Verba Desktop releases, as the build workflow (.github/workflows/verba-desktop.yml) leaves them on the private R2
 * bucket: each release under verba-desktop/releases/{version}/, and verba-desktop/latest.json naming the newest one.
 * latest.json holds, per platform (windows-x86_64, darwin-aarch64, darwin-x86_64), the installer people download, the
 * file the app's updater downloads and that file's updater signature. Files are only ever handed out as short links.
 *
 * @phpstan-type Platform array{installer: string, updater: string, signature: string, size?: int|null}
 * @phpstan-type Manifest array{version: string, notes?: string|null, pub_date?: string|null, platforms: array<string, Platform>}
 */
class VerbaDesktopReleases
{
    public const string DISK = 'verba-desktop-r2';

    public const string MANIFEST = 'verba-desktop/latest.json';

    public const string PREFIX = 'verba-desktop/';

    public const array PLATFORMS = ['windows-x86_64', 'darwin-aarch64', 'darwin-x86_64'];

    public const int CACHE_SECONDS = 300;

    public const int LINK_MINUTES = 30;

    public const string CACHE_KEY = 'verba-desktop:latest';

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /**
     * @return Manifest|null
     */
    public static function latest(): ?array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function () {
            try {
                $manifest = json_decode((string) self::disk()->get(self::MANIFEST), true);
            } catch (Throwable) {
                return null;
            }

            return self::isValid($manifest) ? $manifest : null;
        });
    }

    /**
     * @return Platform|null
     */
    public static function platform(string $platform): ?array
    {
        $files = Arr::get(self::latest() ?? [], 'platforms.'.$platform);

        return is_array($files) && self::isOwnPath($files['installer'] ?? null) && self::isOwnPath($files['updater'] ?? null) ? $files : null;
    }

    public static function link(string $path, string $name): string
    {
        return self::disk()->temporaryUrl($path, now()->addMinutes(self::LINK_MINUTES), [
            'ResponseContentDisposition' => 'attachment; filename="'.str_replace('"', '', $name).'"',
        ]);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function isValid(mixed $manifest): bool
    {
        return is_array($manifest)
            && is_string($manifest['version'] ?? null)
            && preg_match('/^\d+\.\d+\.\d+$/', $manifest['version']) === 1
            && is_array($manifest['platforms'] ?? null);
    }

    private static function isOwnPath(mixed $path): bool
    {
        return is_string($path) && str_starts_with($path, self::PREFIX.'releases/') && !str_contains($path, '..');
    }
}
