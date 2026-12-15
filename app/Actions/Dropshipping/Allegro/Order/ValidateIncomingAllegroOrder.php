<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Allegro\Order;

use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class ValidateIncomingAllegroOrder extends RetinaAction
{
    use WithActionUpdate;

    public const int EXTERNAL_ID_MATCH_MAX_AGE_DAYS = 3;

    public function handle(AllegroUser $allegroUser, $order = []): void
    {
        $existingOrder = Order::where('customer_id', $allegroUser->customer_id)
            ->where('platform_order_id', Arr::get($order, 'id'))
            ->exists();

        if ($existingOrder) {
            return;
        }

        if (Arr::get($order, 'status') !== 'READY_FOR_PROCESSING') {
            return;
        }

        if ($this->hasOurProducts($allegroUser, $order)) {
            $allegroUser->debugWebhooks()->create([
                'data' => $order
            ]);

            StoreAllegroOrder::run($allegroUser, $order);
        }
    }

    /**
     * Until PRE-197 a line was ours only by its offer id, so an order whose every line sits on a copied offer was skipped,
     * and the poller still sees it while it is READY_FOR_PROCESSING. The seller may have sent those by hand, so a match by
     * external id alone imports only an order Allegro shows untouched and bought within the last few days.
     */
    public function hasOurProducts(AllegroUser $allegroUser, array $order): bool
    {
        $lineItems         = Arr::get($order, 'lineItems', []);
        $storeAllegroOrder = StoreAllegroOrder::make();

        foreach ($lineItems as $lineItem) {
            if ($storeAllegroOrder->productIdByOfferId($allegroUser, $lineItem)) {
                return true;
            }
        }

        if (!$this->isUntouchedRecentOrder($order)) {
            return false;
        }

        foreach ($lineItems as $lineItem) {
            if ($storeAllegroOrder->productIdByExternalId($allegroUser, $lineItem)) {
                return true;
            }
        }

        return false;
    }

    public function isUntouchedRecentOrder(array $order): bool
    {
        if (Arr::get($order, 'fulfillment.status') !== 'NEW' || Arr::get($order, 'fulfillment.shipmentSummary.lineItemsSent', 'NONE') !== 'NONE') {
            return false;
        }

        $boughtAt = collect(Arr::get($order, 'lineItems', []))->pluck('boughtAt')->filter()->max();

        return $boughtAt && Carbon::parse($boughtAt)->greaterThanOrEqualTo(now()->subDays(self::EXTERNAL_ID_MATCH_MAX_AGE_DAYS));
    }
}
