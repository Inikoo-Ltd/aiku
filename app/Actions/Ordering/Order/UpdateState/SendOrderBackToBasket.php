<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:12 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\Ordering\Order\HasOrderHydrators;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Order\OrderChargesEngineEnum;
use App\Enums\Ordering\Order\OrderShippingEngineEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Enums\Ordering\Transaction\TransactionStatusEnum;
use App\Models\Dropshipping\Platform;
use App\Models\Ordering\Order;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class SendOrderBackToBasket extends OrgAction
{
    use WithOrderingEditAuthorisation;
    use WithActionUpdate;
    use HasOrderHydrators;

    private Order $order;

    public function handle(Order $order): Order
    {
        $oldState = $order->state;
        $order->transactions()->update([
            'state'  => TransactionStateEnum::CREATING,
            'status' => TransactionStatusEnum::CREATING
        ]);

        $this->update($order, [
            'state'  => OrderStateEnum::CREATING,
            'status' => OrderStatusEnum::CREATING
        ]);
        $this->releaseSplitPinnedShippingAndCharges($order);
        SendOrderToWarehouse::forgetOtherWarehouseHold($order);

        if ($order->shop?->type == ShopTypeEnum::B2B) {
            // Patch for sending order back to basket. You did not update the customer current_order_in_basket_id previously Raul.
            $order->customer?->update([
                'current_order_in_basket_id' => $order->id
            ]);
        }


        SubmitOrder::make()->removeSameProductGiftLines($order);

        $this->orderHydrators($order);
        $this->orderHandlingHydrators($order, $oldState);
        $this->orderHandlingHydrators($order, OrderStateEnum::CREATING);

        return $order;
    }

    /**
     * The pre-order split pins shipping and charges at the paid basket's (HELP-5321); back in the basket
     * they price again with the next change of lines, and stay as paid when nothing changes.
     */
    private function releaseSplitPinnedShippingAndCharges(Order $order): void
    {
        if (!$order->splitPreOrder()->exists()) {
            return;
        }

        $order->update([
            'shipping_engine' => OrderShippingEngineEnum::AUTO,
            'charges_engine'  => OrderChargesEngineEnum::AUTO,
        ]);
    }


    public function afterValidator(Validator $validator, ActionRequest $request): void
    {
        if ($this->order->state != OrderStateEnum::SUBMITTED) {
            $validator->errors()->add('state', 'You only can return to basket if current status is submitted');
        }

        $shop = $this->shop ?? $this->order->shop;

        if ($shop->type == ShopTypeEnum::EXTERNAL) {
            $validator->errors()->add('message', 'Unable to send external shop order back to basket');
        }

        $platform = Platform::where('type', PlatformTypeEnum::MANUAL)->first();

        if ($shop->type != ShopTypeEnum::DROPSHIPPING) {
            $count = Order::where('customer_id', $this->order->customer_id)
                ->where('state', OrderStateEnum::CREATING)
                ->count();

            if ($count > 0) {
                $validator->errors()->add('message', 'Customer already has an order in basket');
            }
        } elseif ($shop->type == ShopTypeEnum::DROPSHIPPING && $this->order->platform_id != $platform->id) {
            $validator->errors()->add('message', 'Unable to send platform order back to basket');
        }
    }

    public function action(Order $order): Order
    {
        $this->asAction = true;
        $this->order    = $order;
        $this->initialisationFromShop($order->shop, []);

        return $this->handle($order);
    }

    public function asController(Order $order, ActionRequest $request): Order
    {
        $this->order = $order;
        $this->initialisationFromShop($order->shop, $request);

        return $this->handle($order);
    }
}
