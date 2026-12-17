<?php

namespace App\Enums\Web\WebpageAbTest;

use App\Enums\EnumHelperTrait;

enum WebpageAbTestDeviceClassEnum: string
{
    use EnumHelperTrait;

    case MOBILE = 'mobile';
    case TABLET = 'tablet';
    case DESKTOP = 'desktop';

    public static function fromBrowserDevice(?string $device): self
    {
        return match (strtolower((string) $device)) {
            'smartphone', 'phablet', 'feature phone', 'wearable' => self::MOBILE,
            'tablet' => self::TABLET,
            default  => self::DESKTOP,
        };
    }

    public static function labels(): array
    {
        return [
            'mobile'  => __('Phones'),
            'tablet'  => __('Tablets'),
            'desktop' => __('Computers'),
        ];
    }
}
