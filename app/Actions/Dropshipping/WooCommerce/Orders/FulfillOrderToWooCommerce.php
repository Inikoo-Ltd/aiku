<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Feb 2025 16:53:36 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Orders;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dropshipping\WooCommerceUser;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class FulfillOrderToWooCommerce extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;

    public string $jobQueue = 'woo';

    public function handle(Order $order): void
    {
        if ($order->is_bypass_platform_update) {
            return;
        }

        $fulfillOrderId = Arr::get($order->data, 'woo_order.id');

        if (!$fulfillOrderId) {
            $fulfillOrderId = $order->platform_order_id;
        }

        /** @var WooCommerceUser $wooCommerceUser */
        $wooCommerceUser = $order->customerSalesChannel->user;

        if (!$wooCommerceUser) {
            return;
        }

        $isCustomerNote = !Arr::get($order->customerSalesChannel->settings, 'woocommerce.private_tracking_notes');

        try {
            /** @var DeliveryNote $deliveryNote */
            $deliveryNote = $order->currentDeliveryNote();

            $shipments = [];
            foreach ($deliveryNote->shipments as $shipment) {
                $trackingUrl = Arr::first($shipment->tracking_urls ?? []) ?: ($shipment->shipper?->tracking_url ?: null);

                $shipments[] = [
                    'tracking_provider'    => $shipment->trade_as,
                    'tracking_number'      => $shipment->tracking,
                    'custom_tracking_link' => $trackingUrl,
                    'date_shipped'         => now()->timestamp // current timestamp
                ];

                $shippingNote = __("Shipping Tracking (:shipmentTracking): :shipmentTradeAs :shipmentLabelUrl", ['shipmentTracking' => $shipment->tracking, 'shipmentTradeAs' => $shipment->trade_as, 'shipmentLabelUrl' => $trackingUrl]);
                $wooCommerceUser->createCustomerOrderNote($fulfillOrderId, $shippingNote, $isCustomerNote);
            }

            $wooCommerceUser->updateWooCommerceOrder($fulfillOrderId, [
                'status' => 'completed', // or 'processing', 'on-hold', etc.
                'meta_data' => [
                    [
                        'key'   => '_wc_shipment_tracking_items',
                        'value' => $shipments
                    ]
                ]
            ]);
        } catch (\Throwable $th) {
            \Sentry::captureException($th);
        }
    }
}
