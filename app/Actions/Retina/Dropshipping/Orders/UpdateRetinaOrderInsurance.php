<?php

namespace App\Actions\Retina\Dropshipping\Orders;

/*
 * Author: Vika Aqordi
 * Created on: 01-10-2025-11h-46m
 * Github: https://github.com/aqordeon
 * Copyright: 2025
*/

use App\Actions\Ordering\Order\UpdateOrderInsurance;
use App\Actions\RetinaAction;
use App\Actions\Retina\Traits\WithRetinaBasketOnlyOrder;
use App\Models\Ordering\Order;
use Lorisleiva\Actions\ActionRequest;

class UpdateRetinaOrderInsurance extends RetinaAction
{
    use WithRetinaBasketOnlyOrder;

    /**
     * @throws \Throwable
     */
    public function handle(Order $order, array $modelData): void
    {
        $this->changeBasket($order, fn () => UpdateOrderInsurance::run($order, $modelData));
    }

    public function authorize(ActionRequest $request): bool
    {
        $order = $request->route('order');

        return $order->customer_id == $this->customer->id;
    }

    public function rules(): array
    {
        return [
            'has_insurance' => ['required', 'boolean'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, ActionRequest $request): void
    {
        $this->initialisation($request);

        $this->handle($order, $this->validatedData);
    }
}
