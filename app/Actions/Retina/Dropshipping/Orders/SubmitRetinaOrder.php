<?php

/*
 * author Arya Permana - Kirin
 * created on 15-04-2025-16h-38m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\Dropshipping\Orders;

use App\Actions\Ordering\Order\CaptureOrderGoogleAnalyticsClient;
use App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint;
use App\Actions\Ordering\PreOrder\GetBasketPreOrders;
use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydrateOrders;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Ordering\Order;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class SubmitRetinaOrder extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || $this->retinaCustomerOwnsRouteModels($request);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(Order $order): Order
    {
        GetBasketPreOrders::make()->ensureTermsAccepted($order);

        $chosenPickupPoint = data_get($order->data, UpdateOrderPacketaPickupPoint::DATA_KEY);
        if ($chosenPickupPoint && $error = UpdateOrderPacketaPickupPoint::make()->getPointError($order, $chosenPickupPoint)) {
            throw ValidationException::withMessages(['pickup_point_id' => $error]);
        }

        $order = SubmitOrder::run($order);


        if (!$order->customer_id && !$order->platform) {
            return $order;
        }

        $customerSalesChannel = CustomerSalesChannel::where('customer_id', $order->customer_id)
        ->where('platform_id', $order->platform_id)
        ->first();

        if ($customerSalesChannel) {
            CustomerSalesChannelsHydrateOrders::dispatch($customerSalesChannel);
        }

        return $order;
    }

    public function asController(Order $order, ActionRequest $request): Order
    {
        $this->initialisation($request);

        CaptureOrderGoogleAnalyticsClient::run($order, $request);

        return $this->handle($order, $this->validatedData);
    }
}
