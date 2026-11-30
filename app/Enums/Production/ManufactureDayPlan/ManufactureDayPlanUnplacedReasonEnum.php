<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Production\ManufactureDayPlan;

use App\Enums\EnumHelperTrait;

enum ManufactureDayPlanUnplacedReasonEnum: string
{
    use EnumHelperTrait;

    case ADDED       = 'added';
    case REMOVED     = 'removed';
    case NO_TIME     = 'no_time';
    case MATERIALS   = 'materials';
    case WAITS       = 'waits';
    case NO_ARTISAN  = 'no_artisan';
    case DAY_FULL    = 'day_full';
    case DEVELOPMENT = 'development';

    public static function labels(): array
    {
        return [
            'added'       => __('New since it was approved'),
            'removed'     => __('Taken off by the manager'),
            'no_time'     => __('No time estimate'),
            'materials'   => __('Materials short'),
            'waits'       => __('Waits for an earlier step'),
            'no_artisan'  => __('No artisan to suggest'),
            'day_full'    => __('No time left in the day'),
            'development' => __('In development'),
        ];
    }
}
