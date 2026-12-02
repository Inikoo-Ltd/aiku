<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Production\ManufactureDayPlan;

use App\Enums\EnumHelperTrait;

enum ManufactureDayPlanMinutesSourceEnum: string
{
    use EnumHelperTrait;

    case ARTISAN = 'artisan';
    case TARGET  = 'target';
    case TEAM    = 'team';
    case SO_FAR  = 'so_far';
    case MANUAL  = 'manual';
    case UNTIMED = 'untimed';

    public static function labels(): array
    {
        return [
            'artisan' => __('Own speed'),
            'target'  => __('Target'),
            'team'    => __('Team average'),
            'so_far'  => __('Pace so far on this product step'),
            'manual'  => __('Entered by hand'),
            'untimed' => __('No timer'),
        ];
    }
}
