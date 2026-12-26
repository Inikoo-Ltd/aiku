<?php

/*
 * author Arya Permana - Kirin
 * created on 20-06-2025-15h-59m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\Dropshipping\Orders;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Ordering\Order;

trait WithBasketStateWarning
{
    public function getWarnings(Order $order): ?array
    {
        return match ($order->state) {
            OrderStateEnum::SUBMITTED => [
                'success' => false,
                'message' => __('Order has been submitted'),
                'order'   => $order,
            ],
            OrderStateEnum::IN_WAREHOUSE => [
                'success' => false,
                'message' => __('Order is in the warehouse, waiting to be picked'),
                'order'   => $order,
            ],
            OrderStateEnum::HANDLING => [
                'success' => false,
                'message' => __('Order is currently being picked'),
                'order'   => $order,
            ],
            OrderStateEnum::HANDLING_BLOCKED => [
                'success' => false,
                'message' => __('Order picking is currently blocked'),
                'order'   => $order,
            ],
            OrderStateEnum::PACKED => [
                'success' => false,
                'message' => __('Order is packed and ready for dispatch'),
                'order'   => $order,
            ],
            OrderStateEnum::FINALISED => [
                'success' => false,
                'message' => __('Order has been invoiced and is ready to be dispatched'),
                'order'   => $order,
            ],
            OrderStateEnum::DISPATCHED => [
                'success' => false,
                'message' => __('Order has been dispatched'),
                'order'   => $order,
            ],
            OrderStateEnum::CANCELLED => [
                'success' => false,
                'reason'  => 'Order has been cancelled',
                'order'   => $order,
            ],
            default => null
        };
    }
}
