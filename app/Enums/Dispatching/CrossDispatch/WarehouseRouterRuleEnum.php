<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Dispatching\CrossDispatch;

enum WarehouseRouterRuleEnum: string
{
    case CUSTOMS_SIDE = 'customs_side';
    case WHOLE_ORDER = 'whole_order';
    case CHEAPEST_SHIPPING = 'cheapest_shipping';
    case MOST_COVER = 'most_cover';

    public function label(): string
    {
        return match ($this) {
            self::CUSTOMS_SIDE      => __('Same side of the UK/EU customs border as the delivery address'),
            self::WHOLE_ORDER       => __('Has the whole order in stock'),
            self::CHEAPEST_SHIPPING => __('Cheapest shipping to the address'),
            self::MOST_COVER        => __('Most days of stock left for these products'),
        };
    }

    public function unknownLabel(): string
    {
        return match ($this) {
            self::CHEAPEST_SHIPPING => __('Shipping cost is not known for every warehouse'),
            self::MOST_COVER        => __('Days of stock are not known for every warehouse'),
            default                 => $this->label(),
        };
    }
}
