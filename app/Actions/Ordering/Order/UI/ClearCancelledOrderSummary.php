<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UI;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Ordering\Order;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * HELP-5167. When nothing could be picked, the items go to zero but the order keeps its shipping and
 * charges, and the summary of the cancelled order read as if the customer still owed them (AWD203632:
 * items £0, total £3.35, with the £75.91 paid fully returned). A cancelled order with no items charges
 * nothing, so its summary shows every amount as zero. A services-only order, or one that kept money
 * (a pre-order deposit), shows what it was. The stored amounts are left as they are.
 */
class ClearCancelledOrderSummary
{
    use AsObject;

    public function handle(Order $order, array $orderSummary): array
    {
        if ($order->state !== OrderStateEnum::CANCELLED
            || (float)$order->goods_amount != 0
            || (float)$order->services_amount != 0
            || (float)$order->payment_amount != 0) {
            return $orderSummary;
        }

        foreach ($orderSummary as $groupIndex => $group) {
            if (!is_array($group)) {
                continue;
            }
            foreach ($group as $rowIndex => $row) {
                if (is_array($row) && array_key_exists('price_total', $row)) {
                    $orderSummary[$groupIndex][$rowIndex]['price_total']     = 0;
                    $orderSummary[$groupIndex][$rowIndex]['price_total_old'] = null;
                    $orderSummary[$groupIndex][$rowIndex]['is_tbc']          = false;
                    unset($orderSummary[$groupIndex][$rowIndex]['information_icon']);
                }
            }
        }

        return $orderSummary;
    }

    public static function totalAmountSql(): string
    {
        return "case when orders.state = '".OrderStateEnum::CANCELLED->value."' and orders.goods_amount = 0 and orders.services_amount = 0 and orders.payment_amount = 0 then 0 else orders.total_amount end";
    }
}
