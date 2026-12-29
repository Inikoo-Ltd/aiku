<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 14 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Traits;

use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Ordering\Order;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

trait WithRetinaBasketOnlyOrder
{
    /**
     * @throws ValidationException
     */
    public function prepareForValidation(ActionRequest $request): void
    {
        $order = $request->route('order');

        if ($order instanceof Order) {
            $this->ensureOrderIsInBasket($order);
        }
    }

    /**
     * Runs the change with the order row locked, so a payment that is submitting the order at the same
     * moment either sees the change in its total or has it refused (PRE-233).
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     *
     * @return TResult
     *
     * @throws \Throwable
     */
    protected function changeBasket(Order $order, Closure $change): mixed
    {
        return DB::transaction(function () use ($order, $change) {
            Order::whereKey($order->id)->lockForUpdate()->first();
            $this->ensureOrderIsInBasket($order->refresh());

            return $change();
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureOrderIsInBasket(Order $order): void
    {
        if ($order->state !== OrderStateEnum::CREATING) {
            throw ValidationException::withMessages([
                'messages' => __('This order has been submitted and cannot be updated'),
            ]);
        }
    }
}
