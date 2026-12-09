<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 20 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Dispatching\CrossDispatch;

use App\Enums\EnumHelperTrait;

enum CrossDispatchRefusalEnum: string
{
    use EnumHelperTrait;

    case SAME_ORGANISATION = 'same_organisation';
    case NOT_ENABLED = 'not_enabled';
    case SHOP_TYPE = 'shop_type';
    case ORDER_STATE = 'order_state';
    case ORDER_HELD = 'order_held';
    case REFERENCE_TAKEN = 'reference_taken';
    case NOTHING_TO_DISPATCH = 'nothing_to_dispatch';
    case TIKTOK = 'tiktok';
    case CASH_ON_DELIVERY = 'cash_on_delivery';
    case COLLECTION = 'collection';
    case PRE_ORDER = 'pre_order';
    case LOCKED_SHIPPER = 'locked_shipper';
    case REPLACEMENT = 'replacement';
    case PICKED = 'picked';
    case SHIPMENT_EXISTS = 'shipment_exists';
    case CUSTOMS_CROSSING = 'customs_crossing';
    case FILL_TO_ORDER = 'fill_to_order';
    case PRODUCT_WITHOUT_SKO = 'product_without_sko';
    case SKO_MISSING = 'sko_missing';
    case SKO_DUPLICATE = 'sko_duplicate';
    case SKO_INACTIVE = 'sko_inactive';
    case SKO_CONTENT_DIFFERS = 'sko_content_differs';
    case SKO_WITHOUT_COMMERCIAL_VALUE = 'sko_without_commercial_value';
    case NOT_ENOUGH_STOCK = 'not_enough_stock';
    case SHIPPER_OF_ANOTHER_COMPANY = 'shipper_of_another_company';
    case WAREHOUSE_WITHOUT_ADDRESS = 'warehouse_without_address';
    case SHIPPING_OVER_LIMIT = 'shipping_over_limit';
    case NO_CARRIER_RATE = 'no_carrier_rate';
    case ALL_LINES = 'all_lines';
    case TO_PRODUCE = 'to_produce';
    case GIFT = 'gift';
    case CHANNEL_ORDER = 'channel_order';
    case SHIPPING_TBC = 'shipping_tbc';
    case PAID_ON_INVOICE = 'paid_on_invoice';
}
