<?php

namespace App\Enums\Web\WebsiteFeaturedLine;

use App\Enums\EnumHelperTrait;

enum WebsiteFeaturedLineAudienceEnum: string
{
    use EnumHelperTrait;

    case LOGGED_OUT = 'out';
    case LOGGED_IN = 'in';

    public static function labels(): array
    {
        return [
            'out' => __('Logged-out homepage'),
            'in'  => __('Logged-in homepage'),
        ];
    }
}
