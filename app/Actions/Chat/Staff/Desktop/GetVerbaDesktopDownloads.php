<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-11h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Desktop;

use Lorisleiva\Actions\Concerns\AsController;

/**
 * The Verba Desktop installers staff can download from Verba Home, with the newest version. Empty until the build
 * workflow has published a release, so the Home card stays hidden until there is something to download.
 */
class GetVerbaDesktopDownloads
{
    use AsController;

    public const array LABELS = [
        'windows-x86_64' => 'Windows',
        'darwin-aarch64' => 'Mac with Apple silicon',
        'darwin-x86_64'  => 'Mac with Intel',
        'linux-x86_64'   => 'Linux',
    ];

    /**
     * @return array{version: string|null, downloads: list<array{platform: string, label: string, size: int|null, url: string}>}
     */
    public function handle(): array
    {
        $release   = VerbaDesktopReleases::latest();
        $downloads = [];
        foreach (VerbaDesktopReleases::PLATFORMS as $platform) {
            $files = VerbaDesktopReleases::platform($platform);
            if ($files) {
                $downloads[] = [
                    'platform' => $platform,
                    'label'    => __(self::LABELS[$platform]),
                    'size'     => isset($files['size']) ? (int) $files['size'] : null,
                    'url'      => route('grp.chat.staff.desktop.download', ['platform' => $platform]),
                ];
            }
        }

        return ['version' => $downloads ? $release['version'] : null, 'downloads' => $downloads];
    }

    /**
     * @return array{version: string|null, downloads: list<array{platform: string, label: string, size: int|null, url: string}>}
     */
    public function asController(): array
    {
        return $this->handle();
    }
}
