<?php

namespace App\Enums\Web\WebsiteFeaturedLine;

use App\Enums\EnumHelperTrait;

enum WebsiteFeaturedLineReasonEnum: string
{
    use EnumHelperTrait;

    case TRENDING = 'trending';
    case SEASONAL = 'seasonal';
    case TOP_SELLER = 'top_seller';
    case NEW_ARRIVAL = 'new_arrival';
    case WEBMASTER = 'webmaster';

    public static function labels(): array
    {
        return [
            'trending'    => __('Trending'),
            'seasonal'    => __('Seasonal'),
            'top_seller'  => __('Best seller'),
            'new_arrival' => __('New'),
            'webmaster'   => __('Chosen'),
        ];
    }
}
