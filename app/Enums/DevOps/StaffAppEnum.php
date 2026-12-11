<?php

/*
 * Author Louis Perez
 * Created on 07-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Enums\DevOps;

use App\Enums\EnumHelperTrait;

enum StaffAppEnum: string
{
    use EnumHelperTrait;

    case PIKA          = 'pika';
    case HIRU          = 'hiru';
    case VERBA_MOBILE  = 'verba_mobile';
    case VERBA_DESKTOP = 'verba_desktop';

    public const array PLATFORM_LABELS = [
        'android' => 'Android',
        'ios'     => 'iOS',
        'windows' => 'Windows',
        'macos'   => 'macOS',
        'linux'   => 'Linux',
        'web_app' => 'Old Chrome app',
    ];

    public static function labels(): array
    {
        return [
            'pika'          => 'Pika',
            'hiru'          => 'Hiru',
            'verba_mobile'  => 'Verba',
            'verba_desktop' => 'Verba Desktop',
        ];
    }

    public function description(): string
    {
        return match ($this) {
            self::PIKA                              => __('Warehouse picking and packing'),
            self::HIRU                              => __('Staff and HR'),
            self::VERBA_MOBILE, self::VERBA_DESKTOP => __('Chat and calls'),
        };
    }

    public function kind(): string
    {
        return $this === self::VERBA_DESKTOP ? 'desktop' : 'mobile';
    }

    public function isLive(): bool
    {
        return $this === self::VERBA_DESKTOP;
    }

    /**
     * The app name the apps report and staff_app_devices keeps: Verba on a phone and on a computer is the same app.
     */
    public function appCode(): string
    {
        return match ($this) {
            self::PIKA                              => 'pika',
            self::HIRU                              => 'hiru',
            self::VERBA_MOBILE, self::VERBA_DESKTOP => 'verba',
        };
    }

    /**
     * @return array<int, string>
     */
    public function platforms(): array
    {
        return $this === self::VERBA_DESKTOP ? ['windows', 'macos', 'linux', 'web_app'] : ['android', 'ios'];
    }

    public function folder(string $platform): ?string
    {
        return match ($this) {
            self::PIKA          => ['android' => 'apps/aiku_droid', 'ios' => 'apps/staff-ios'][$platform] ?? null,
            self::VERBA_DESKTOP => 'apps/verba-desktop',
            default             => null,
        };
    }

    public function distribution(string $platform): string
    {
        return match (true) {
            $this === self::PIKA && $platform === 'android' => __('Firebase App Distribution, pilot testers'),
            $this === self::PIKA                            => __('Not distributed yet'),
            $this === self::VERBA_DESKTOP                   => [
                'windows' => __('Installer for one user, updates itself'),
                'macos'   => __('Disk image, updates itself'),
                'linux'   => __('AppImage, updates itself'),
                'web_app' => __('Installed from Chrome before Verba Desktop, no longer offered'),
            ][$platform] ?? '-',
            default                                         => __('Not started yet'),
        };
    }

    public function identifier(string $platform): ?string
    {
        return match (true) {
            $this === self::PIKA && $platform === 'android' => 'io.aiku.droid',
            $this === self::VERBA_DESKTOP && $platform !== 'web_app' => 'io.aiku.verba',
            default                                         => null,
        };
    }

    public function minimumSystem(string $platform): ?string
    {
        return match (true) {
            $this === self::PIKA && $platform === 'android' => __('Android 8.0 or newer'),
            $this === self::VERBA_DESKTOP                   => [
                'windows' => __('Windows 10 or newer'),
                'macos'   => __('macOS 10.13 or newer'),
                'linux'   => __('64-bit Linux'),
            ][$platform] ?? null,
            default                                         => null,
        };
    }

    public function buildWorkflow(): ?string
    {
        return $this === self::VERBA_DESKTOP ? 'verba-desktop.yml' : null;
    }

    /**
     * The Verba Desktop download keys in latest.json that serve this platform.
     *
     * @return array<int, string>
     */
    public static function desktopDownloads(string $platform): array
    {
        return [
            'windows' => ['windows-x86_64'],
            'macos'   => ['darwin-aarch64', 'darwin-x86_64'],
            'linux'   => ['linux-x86_64'],
        ][$platform] ?? [];
    }
}
