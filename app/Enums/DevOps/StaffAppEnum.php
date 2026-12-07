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

    case AIKU_DROID    = 'aiku_droid';
    case AIKU_IOS      = 'aiku_ios';
    case VERBA_DESKTOP = 'verba_desktop';

    public static function labels(): array
    {
        return [
            'aiku_droid'    => __('Pika for Android'),
            'aiku_ios'      => __('Pika for iPhone'),
            'verba_desktop' => __('Verba Desktop'),
        ];
    }

    public function platform(): string
    {
        return match ($this) {
            self::AIKU_DROID    => 'Android',
            self::AIKU_IOS      => 'iOS',
            self::VERBA_DESKTOP => 'Windows · Mac · Linux',
        };
    }

    public function folder(): string
    {
        return match ($this) {
            self::AIKU_DROID    => 'apps/aiku_droid',
            self::AIKU_IOS      => 'apps/staff-ios',
            self::VERBA_DESKTOP => 'apps/verba-desktop',
        };
    }

    public function buildWorkflow(): ?string
    {
        return match ($this) {
            self::VERBA_DESKTOP => 'verba-desktop.yml',
            default             => null,
        };
    }

    public function mobilePlatform(): ?string
    {
        return match ($this) {
            self::AIKU_DROID => 'android',
            self::AIKU_IOS   => 'ios',
            default          => null,
        };
    }
}
