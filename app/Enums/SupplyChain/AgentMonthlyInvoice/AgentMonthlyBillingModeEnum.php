<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SupplyChain\AgentMonthlyInvoice;

use App\Enums\EnumHelperTrait;

enum AgentMonthlyBillingModeEnum: string
{
    use EnumHelperTrait;

    case ONE_ORGANISATION = 'one_organisation';
    case EACH_ORGANISATION = 'each_organisation';

    public static function labels(): array
    {
        return [
            'one_organisation'  => __('A. One organisation gets all the invoices'),
            'each_organisation' => __('B. Distributed, each organisation gets its own invoices'),
        ];
    }
}
