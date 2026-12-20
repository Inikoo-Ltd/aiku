<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 20 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\UI\Group;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum DropshippingCommandCentreTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case OVERVIEW   = 'overview';
    case CUSTOMERS  = 'customers';
    case CHANNELS   = 'channels';
    case LANGUAGES  = 'languages';
    case CURRENCIES = 'currencies';
    case SALES      = 'sales';

    public function blueprint(): array
    {
        return match ($this) {
            DropshippingCommandCentreTabsEnum::OVERVIEW => [
                'title' => __('Overview'),
                'icon'  => 'fal fa-tachometer-alt',
            ],
            DropshippingCommandCentreTabsEnum::CUSTOMERS => [
                'title' => __('Customers'),
                'icon'  => 'fal fa-users',
            ],
            DropshippingCommandCentreTabsEnum::CHANNELS => [
                'title' => __('Channels'),
                'icon'  => 'fal fa-plug',
            ],
            DropshippingCommandCentreTabsEnum::LANGUAGES => [
                'title' => __('Languages'),
                'icon'  => 'fal fa-language',
            ],
            DropshippingCommandCentreTabsEnum::CURRENCIES => [
                'title' => __('Currencies'),
                'icon'  => 'fal fa-coins',
            ],
            DropshippingCommandCentreTabsEnum::SALES => [
                'title' => __('Orders and sales'),
                'icon'  => 'fal fa-chart-line',
            ],
        };
    }
}
