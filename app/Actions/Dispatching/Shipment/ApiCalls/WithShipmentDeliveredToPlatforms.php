<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment\ApiCalls;

use App\Actions\Dropshipping\Shopify\Fulfilment\MarkShopifyFulfilmentDelivered;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dispatching\Shipment;
use Carbon\CarbonInterface;

/**
 * Once a carrier says a shipment is delivered, the dropshipping Shopify orders it carries are marked
 * delivered in the merchant's store, when every shipment of their delivery note is. Only a delivery
 * from the last day reaches the store: an older one, such as the backlog a first run finds, is
 * recorded in aiku but would make Shopify email shoppers about long-delivered orders.
 */
trait WithShipmentDeliveredToPlatforms
{
    protected function tellPlatformsIfNewlyDelivered(Shipment $shipment, bool $isNewlyDelivered): void
    {
        if (!$isNewlyDelivered || !$shipment->delivered_at || $shipment->delivered_at->lte(now()->subDay())) {
            return;
        }

        $this->tellPlatforms($shipment, $shipment->delivered_at);
    }

    protected function tellPlatforms(Shipment $shipment, CarbonInterface $deliveredAt): void
    {
        foreach ($shipment->deliveryNotes as $deliveryNote) {
            if ($deliveryNote->shipments()->whereNull('delivered_at')->exists()) {
                continue;
            }

            foreach ($deliveryNote->orders as $order) {
                if ($order->shop->type == ShopTypeEnum::DROPSHIPPING
                    && $order->customerSalesChannel?->platform?->type == PlatformTypeEnum::SHOPIFY) {
                    MarkShopifyFulfilmentDelivered::dispatch($order, $deliveredAt);
                }
            }
        }
    }
}
