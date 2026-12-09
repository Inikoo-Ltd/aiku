<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\AgentMonthlyInvoice;

use App\Enums\EnumHelperTrait;

enum AgentFeeBillingEnum: string
{
    use EnumHelperTrait;

    case CONTAINER = 'container';
    case MONTHLY = 'monthly';

    public static function labels(): array
    {
        return [
            'container' => __('A. On each container invoice'),
            'monthly'   => __('B. On a monthly invoice'),
        ];
    }
}
