<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\Order;

use App\Actions\Dropshipping\Tiktok\Fulfilment\StoreTiktokFulfilmentOrder;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\TiktokUser;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ValidateIncomingTiktokOrder extends RetinaAction
{
    use WithActionUpdate;

    private const int LOCK_SECONDS = 120;

    private const int LOCK_WAIT_SECONDS = 15;

    /**
     * @return bool true when a dropshipping order awaiting shipment was left out because none of its
     *              listings is linked in My Products, so Fetch orders can tell the customer (PRE-224)
     */
    public function handle(TiktokUser $tiktokUser, $order = []): bool
    {
        $platformOrderId = Arr::get($order, 'id');

        if (blank($platformOrderId)) {
            return false;
        }

        $lock = Cache::lock('tiktok_order_'.$tiktokUser->id.'_'.$platformOrderId, self::LOCK_SECONDS);

        try {
            return $lock->block(self::LOCK_WAIT_SECONDS, fn () => $this->processOrder($tiktokUser, $order));
        } catch (LockTimeoutException) {
            return false;
        }
    }

    private function processOrder(TiktokUser $tiktokUser, array $order): bool
    {
        if ($tiktokUser->customer->is_fulfilment) {
            $this->forFulfilment($tiktokUser, $order);
        } elseif ($tiktokUser->customer->is_dropshipping) {
            return $this->forDropshipping($tiktokUser, $order);
        }

        return false;
    }

    public function forDropshipping(TiktokUser $tiktokUser, $order = []): bool
    {
        $existingOrder = Order::where('customer_id', $tiktokUser->customer_id)
            ->where('platform_order_id', Arr::get($order, 'id'))
            ->exists();

        if ($existingOrder) {
            return false;
        }

        if (Arr::get($order, 'status') !== 'AWAITING_SHIPMENT') {
            return false;
        }

        $lineItems = collect(Arr::get($order, 'line_items', []))
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        $externalProductIds = [];

        foreach ($lineItems as $lineItemId) {
            $product = $tiktokUser->getProduct($lineItemId);
            $externalProductIds[] = Arr::get($product, 'data.external_product_id');
        }

        $hasOutProducts = DB::table('portfolios')
            ->where('customer_sales_channel_id', $tiktokUser->customer_sales_channel_id)
            ->where(function ($query) use ($lineItems, $externalProductIds) {
                $query->whereIn('platform_product_id', $lineItems)
                    ->orWhereIn('id', array_filter($externalProductIds, fn ($id) => is_string($id) && ctype_digit($id)));
            })
            ->first();

        if ($hasOutProducts) {
            $tiktokUser->debugWebhooks()->create([
                'data' => $order
            ]);

            StoreTiktokOrder::run($tiktokUser, $order);

            return false;
        }

        return true;
    }

    public function forFulfilment(TiktokUser $tiktokUser, $order = []): void
    {
        $existingReturn = PalletReturn::where('fulfilment_customer_id', $tiktokUser->customer->fulfilmentCustomer->id)
            ->where('platform_order_id', Arr::get($order, 'id'))
            ->exists();

        if ($existingReturn) {
            return;
        }

        if (Arr::get($order, 'status') !== 'AWAITING_SHIPMENT') {
            return;
        }

        $lineItems = collect(Arr::get($order, 'line_items', []))
            ->pluck('sku_id')
            ->filter()
            ->toArray();

        $portfolios = Portfolio::with('item')
            ->where('customer_sales_channel_id', $tiktokUser->customer_sales_channel_id)
            ->whereIn('platform_product_variant_id', $lineItems)
            ->where('item_type', class_basename(StoredItem::class))
            ->get();

        $hasPallet = false;
        foreach ($portfolios as $portfolio) {
            /** @var StoredItem $storedItem */
            $storedItem = $portfolio->item;

            if ($storedItem->pallets->count() > 0) {
                $hasPallet = true;
            }
        }

        if (!blank($portfolios) && $hasPallet) {
            $tiktokUser->debugWebhooks()->create([
                'data' => $order
            ]);

            StoreTiktokFulfilmentOrder::run($tiktokUser, $order);
        }
    }
}
