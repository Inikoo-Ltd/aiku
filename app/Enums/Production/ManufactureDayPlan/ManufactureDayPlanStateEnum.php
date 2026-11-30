<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Production\ManufactureDayPlan;

use App\Enums\EnumHelperTrait;

enum ManufactureDayPlanStateEnum: string
{
    use EnumHelperTrait;

    case DRAFT    = 'draft';
    case APPROVED = 'approved';

    public static function labels(): array
    {
        return [
            'draft'    => __('Draft'),
            'approved' => __('Approved'),
        ];
    }
}
