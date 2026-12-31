<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-17h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Dispatching\PrintStation;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The installers of Tinta, the print station app (apps/print-station), that this aiku has in storage/app/tinta, where
 * "npm run installer" leaves the one it builds. Of each system the newest file is offered.
 */
class TintaInstallers
{
    public const string DISK = 'local';

    public const string DIRECTORY = 'tinta';

    public const array PLATFORMS = [
        'windows'     => ['label' => 'Windows', 'ending' => '-setup.exe'],
        'macos-arm'   => ['label' => 'Mac with Apple silicon', 'ending' => '_aarch64.dmg'],
        'macos-intel' => ['label' => 'Mac with Intel', 'ending' => '_x64.dmg'],
        'linux'       => ['label' => 'Linux', 'ending' => '.AppImage'],
    ];

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    public static function newest(string $platform): ?string
    {
        $ending = self::PLATFORMS[$platform]['ending'] ?? null;
        if ($ending === null) {
            return null;
        }

        return collect(self::disk()->files(self::DIRECTORY))
            ->filter(fn (string $path) => Str::endsWith($path, $ending))
            ->sortByDesc(fn (string $path) => self::disk()->lastModified($path))
            ->first();
    }

    /**
     * @return list<array{platform: string, label: string, size: int, url: string}>
     */
    public static function downloads(): array
    {
        $downloads = [];
        foreach (self::PLATFORMS as $platform => $system) {
            $path = self::newest($platform);
            if ($path !== null) {
                $downloads[] = [
                    'platform' => $platform,
                    'label'    => __($system['label']),
                    'size'     => self::disk()->size($path),
                    'url'      => route('grp.profile.tinta.download', ['platform' => $platform]),
                ];
            }
        }

        return $downloads;
    }
}
