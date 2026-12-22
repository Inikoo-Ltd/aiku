<?php

/*
 * author Arya Permana - Kirin
 * created on 25-06-2025-12h-32m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\Tiktok\Order;

use App\Actions\Dropshipping\WithPlatformFulfilmentFailure;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipment;
use App\Models\Dropshipping\TiktokUser;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Sentry;
use Sentry\State\Scope;

class FulfillOrderToTiktok extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithPlatformFulfilmentFailure;

    public string $jobQueue = 'tiktok';

    public const array PACKETA_PARTNER_COURIERS = [
        9103 => 'BRT',
    ];

    public function handle(Order|PalletReturn $order): ?array
    {
        if ($order->is_shipping_by_external) {
            return null;
        }

        $fulfillOrderId = $order->platform_order_id;

        if (! $order->customerSalesChannel->platform_status) {
            return null;
        }

        /** @var TiktokUser $tiktokUser */
        $tiktokUser = $order->customerSalesChannel->user;

        if ($order instanceof PalletReturn) {
            $shipment = $order->shipments()->first();
        } else {
            /** @var DeliveryNote|null $deliveryNote */
            $deliveryNote = $order->currentDeliveryNote();

            /** @var Shipment|null $shipment */
            $shipment = $deliveryNote?->shipments()->first();
        }

        if (!$shipment) {
            Sentry::captureMessage('TikTok order '.$fulfillOrderId.' dispatched without a shipment, tracking not sent');

            return null;
        }

        return $this->fulfillBySeller($tiktokUser, $fulfillOrderId, $order, $shipment);
    }

    public function fulfillBySeller(TiktokUser $tiktokUser, string $fulfillOrderId, Order|PalletReturn $order, Shipment $shipment): array
    {
        $deliveryOptionId = Arr::get($order->data, 'tiktok_order.delivery_option_id');
        $shippingProviders = blank($deliveryOptionId) ? [] : $tiktokUser->getShippingProviders((string) $deliveryOptionId);

        $providers      = Arr::get($shippingProviders, 'data.shipping_providers', []);
        $carrierName    = $shipment->trade_as ?: $shipment->shipper?->trade_as ?: $shipment->shipper?->name;
        $trackingNumber = self::trackingNumber($shipment);

        $shippingProvider = self::pickShippingProvider($providers, $carrierName);

        if (! $shippingProvider && $courier = self::partnerCourier($shipment)) {
            $shippingProvider = self::pickShippingProvider($providers, $courier['name']);
            if ($shippingProvider) {
                $trackingNumber = $courier['number'];
            }
        }

        if (! $shippingProvider && $providers) {
            Sentry::withScope(function (Scope $scope) use ($fulfillOrderId, $providers, $carrierName) {
                $scope->setContext('tiktok_order', ['id' => $fulfillOrderId, 'providers' => Arr::pluck($providers, 'name')]);
                Sentry::captureMessage('TikTok has no carrier matching '.$carrierName.', tracking sent without a carrier');
            });
        }

        $response = $tiktokUser->updateShippingInfo($fulfillOrderId, [
            'tracking_number' => $trackingNumber,
            'shipping_provider_id' => Arr::get($shippingProvider, 'id')
        ]);

        if (Arr::get($response, 'error') === true) {
            Sentry::captureMessage('TikTok rejected the tracking for order '.$fulfillOrderId.': '.Arr::get($response, 'data'));
        }

        return $response;
    }

    /**
     * APC stores one item number per parcel (WayBill + 001, 002…), which APC's tracking does not find; its WayBill is the shipment's own reference.
     */
    public static function trackingNumber(Shipment $shipment): ?string
    {
        return Arr::get($shipment->api_response, 'Orders.Order.WayBill') ?: $shipment->tracking;
    }

    /**
     * Packeta hands some home deliveries to a local courier that prints its own label and number; TikTok lists that courier, not Packeta (PRE-219).
     *
     * @return array{name: string, number: string}|null
     */
    public static function partnerCourier(Shipment $shipment): ?array
    {
        $name   = Arr::get(self::PACKETA_PARTNER_COURIERS, (int) Arr::get($shipment->api_response, 'courierCarrierId'));
        $number = Arr::get($shipment->api_response, 'courierNumber');

        return $name && $number ? ['name' => $name, 'number' => (string) $number] : null;
    }

    /**
     * @param  array<int, array{id: string, name: string}>  $shippingProviders
     * @return array{id: string, name: string}|null
     */
    public static function pickShippingProvider(array $shippingProviders, ?string $needle): ?array
    {
        if (blank($needle)) {
            return null;
        }

        return collect($shippingProviders)
            ->first(fn ($provider) => stripos((string) Arr::get($provider, 'name'), $needle) !== false);
    }
}
