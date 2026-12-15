<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\UI\Fulfilment;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum FulfilmentLabourTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case DASHBOARD = 'dashboard';
    case SESSIONS  = 'sessions';

    public function blueprint(): array
    {
        return match ($this) {
            FulfilmentLabourTabsEnum::DASHBOARD => [
                'title' => __('Dashboard'),
                'icon'  => 'fal fa-tachometer-alt',
            ],
            FulfilmentLabourTabsEnum::SESSIONS => [
                'title' => __('Work recorded'),
                'icon'  => 'fal fa-list',
            ],
        };
    }
}
