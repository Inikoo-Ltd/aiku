<?php

namespace App\Enums\Web\WebpageAbTest;

use App\Enums\EnumHelperTrait;

enum WebpageAbTestDeviceScopeEnum: string
{
    use EnumHelperTrait;

    case ALL = 'all';
    case MOBILE = 'mobile';
    case DESKTOP = 'desktop';

    public static function labels(): array
    {
        return [
            'all'     => __('Every device'),
            'mobile'  => __('Phones only'),
            'desktop' => __('Computers only'),
        ];
    }
}
