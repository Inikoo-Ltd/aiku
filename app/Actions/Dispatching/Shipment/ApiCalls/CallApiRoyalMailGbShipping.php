<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment\ApiCalls;

use App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData;
use App\Actions\OrgAction;
use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Http\Resources\Dispatching\ShippingPalletReturnResource;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipper;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Sentry;
use Throwable;

class CallApiRoyalMailGbShipping extends OrgAction
{
    use AsAction;

    public const string BASE_URL = 'https://api.parcel.royalmail.com/api/v1';

    public function getAccessToken(Shipper $shipper): string
    {
        if (app()->environment('production') || Arr::get($shipper->settings, 'customer_account')) {
            return (string) Arr::get($shipper->settings, 'access_token');
        }

        return (string) config('app.sandbox.shipper_royal_mail_token');
    }

    public function client(Shipper $shipper): PendingRequest
    {
        return Http::withToken($this->getAccessToken($shipper))->acceptJson()->timeout(15)->baseUrl(self::BASE_URL);
    }

    public function accountShipper(DeliveryNote|PalletReturn $parent, Shipper $shipper): Shipper
    {
        $customerAccount = $parent instanceof PalletReturn ? $parent->fulfilmentCustomer?->clickAndDropAccount() : null;
        if (!$customerAccount) {
            return $shipper;
        }

        $accountShipper           = clone $shipper;
        $accountShipper->settings = array_merge((array) $shipper->settings, [
            'access_token'          => $customerAccount['api_key'],
            'service_code'          => $customerAccount['service_code'],
            'shipping_account_name' => $customerAccount['shipping_account_name'],
            'customer_account'      => true,
        ]);

        return $accountShipper;
    }

    public function handle(DeliveryNote|PalletReturn $parent, Shipper $shipper): array
    {
        try {
            $shipper = $this->accountShipper($parent, $shipper);
        } catch (DecryptException) {
            return $this->failure("the customer's click & drop api key cannot be read, enter it again on their edit page");
        }

        $serviceCode = Arr::get($shipper->settings, 'service_code');
        if (blank($serviceCode)) {
            return $this->failure('royal mail service code is not set on this shipper');
        }

        $parentResource = $parent instanceof PalletReturn
            ? ShippingPalletReturnResource::make($parent)->getArray()
            : GetShippingDeliveryNoteData::run($parent);

        if ($refusal = $this->refusal($parent, $parentResource)) {
            return $this->failure($refusal);
        }

        $reference = $this->clickAndDropReference($parent);

        try {
            if ($leftOver = $this->leftOverOrderRefusal($parent, $shipper, $reference)) {
                return $this->failure($leftOver);
            }

            $response    = $this->client($shipper)->post('/orders', [
                'items' => [$this->orderPayload($parent, $shipper, $parentResource, $serviceCode, $reference)],
            ]);
            $apiResponse = (array) $response->json();
            $orderId     = Arr::get($apiResponse, 'createdOrders.0.orderIdentifier');

            if (!$orderId) {
                $messages = collect(Arr::get($apiResponse, 'failedOrders.0.errors', []))->pluck('errorMessage')->filter()->implode(', ');

                return $this->failure($messages ?: (string) (Arr::get($apiResponse, 'message') ?: 'royal mail order request failed ('.$response->status().')'));
            }
        } catch (ConnectionException) {
            return $this->failure('royal mail did not answer, try again');
        }

        try {
            $shipmentData = $this->labelledShipment($parent, $shipper, (int) $orderId);
            data_set($shipmentData, 'modelData.api_response.click_and_drop_account', Arr::get($shipper->settings, 'customer_account') ? 'customer' : 'ours');

            return $shipmentData;
        } catch (Throwable $exception) {
            Sentry::captureException($exception);

            $message = $exception->getMessage();
            if (!$this->deleteOrder($shipper, (int) $orderId)) {
                $message .= '. '.$this->stillInClickAndDrop((int) $orderId);
            }

            return $this->failure($message);
        }
    }

    public function refusal(DeliveryNote|PalletReturn $parent, array $parentResource): ?string
    {
        $parcels = $parent->parcels ?? [];

        if (!$parcels) {
            return 'add the parcels before asking royal mail for a label';
        }

        if (collect($parcels)->contains(fn (array $parcel) => (float) Arr::get($parcel, 'weight', 0) > 30)) {
            return 'royal mail takes parcels up to 30 kg';
        }

        if (Arr::get($parentResource, 'to_address.country_code') != 'GB') {
            return 'royal mail from aiku is for uk addresses only';
        }

        if ($parent instanceof DeliveryNote && $parent->hasDangerousGoods()) {
            return 'dangerous goods cannot go by royal mail from aiku';
        }

        return null;
    }

    public function clickAndDropReference(DeliveryNote|PalletReturn $parent): string
    {
        return Str::limit($parent->reference, 28, '').' #'.($parent instanceof PalletReturn ? 'r' : 'd').$parent->id;
    }

    /**
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function leftOverOrderRefusal(DeliveryNote|PalletReturn $parent, Shipper $shipper, string $reference): ?string
    {
        $response = $this->client($shipper)->get('/orders/%22'.rawurlencode($reference).'%22');

        if ($response->status() == 404) {
            return null;
        }

        if (in_array($response->status(), [401, 403])) {
            return Arr::get($shipper->settings, 'customer_account') ? "royal mail refused the customer's click & drop api key" : 'royal mail refused the api key of this shipper';
        }

        if (!$response->successful()) {
            return 'royal mail order lookup failed ('.$response->status().')';
        }

        $orders = collect((array) $response->json())->filter(fn ($order) => Arr::get($order, 'orderReference') === $reference);

        $heldByAiku = $parent->shipments()->get(['shipments.api_response'])
            ->map(fn ($shipment) => (int) Arr::get((array) $shipment->api_response, 'order_info.orderIdentifier'))
            ->filter()->all();

        foreach ($orders as $order) {
            $orderId = (int) Arr::get($order, 'orderIdentifier');
            if (in_array($orderId, $heldByAiku) || Arr::get($order, 'printedOn') || Arr::get($order, 'shippedOn') || Arr::get($order, 'manifestedOn')) {
                return "a royal mail label already exists for this in click & drop (order $orderId): cancel it there, or delete its shipment in aiku and cancel it there, before asking for a new one";
            }
        }

        foreach ($orders as $order) {
            $orderId = (int) Arr::get($order, 'orderIdentifier');
            if (!$this->deleteOrder($shipper, $orderId)) {
                return $this->stillInClickAndDrop($orderId);
            }
        }

        return null;
    }

    /**
     * @throws \RuntimeException
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function labelledShipment(DeliveryNote|PalletReturn $parent, Shipper $shipper, int $orderId): array
    {
        $labelResponse = $this->client($shipper)->accept('application/pdf')->get("/orders/$orderId/label", [
            'documentType'        => 'postageLabel',
            'includeReturnsLabel' => 'false',
        ]);

        if ($labelResponse->status() == 403) {
            throw new RuntimeException('royal mail only gives labels to OBA accounts, this account cannot print from aiku');
        }

        if (!$labelResponse->successful() || !str_starts_with($labelResponse->body(), '%PDF')) {
            throw new RuntimeException('royal mail did not return a label: '.Str::limit((string) (Arr::get((array) $labelResponse->json(), '0.message') ?: $labelResponse->body()), 200));
        }

        $orderInfoResponse = $this->client($shipper)->get("/orders/$orderId");
        $orderInfo         = (array) $orderInfoResponse->json('0');

        if (!$orderInfoResponse->successful() || Arr::get($orderInfo, 'orderIdentifier') != $orderId) {
            throw new RuntimeException('royal mail did not return the order tracking ('.$orderInfoResponse->status().')');
        }

        $trackings = collect(Arr::get($orderInfo, 'packages', []))->pluck('trackingNumber')->filter()->values()->all();
        if (!$trackings && Arr::get($orderInfo, 'trackingNumber')) {
            $trackings = [Arr::get($orderInfo, 'trackingNumber')];
        }

        return [
            'status'    => 'success',
            'modelData' => [
                'api_response'   => ['order_info' => $orderInfo],
                'label'          => base64_encode($labelResponse->body()),
                'label_type'     => ShipmentLabelTypeEnum::PDF,
                'number_parcels' => count($parent->parcels),
                'trackings'      => $trackings,
                'tracking_urls'  => [],
                'tracking'       => implode(' ', $trackings),
            ],
            'errorData' => [],
        ];
    }

    public function deleteOrder(Shipper $shipper, int $orderId): bool
    {
        try {
            $response = $this->client($shipper)->delete("/orders/$orderId");

            return $response->successful() && !Arr::get((array) $response->json(), 'errors');
        } catch (Throwable $exception) {
            Sentry::captureException($exception);

            return false;
        }
    }

    public function stillInClickAndDrop(int $orderId): string
    {
        return "royal mail order $orderId is still in click & drop, delete it there before trying again";
    }

    public function orderPayload(DeliveryNote|PalletReturn $parent, Shipper $shipper, array $parentResource, string $serviceCode, string $reference): array
    {
        $postageDetails = array_filter([
            'serviceCode'         => $serviceCode,
            'shippingAccountName' => Arr::get($shipper->settings, 'shipping_account_name'),
        ]);

        return [
            'orderReference'      => $reference,
            'orderDate'           => now()->toIso8601String(),
            'subtotal'            => 0,
            'shippingCostCharged' => 0,
            'total'               => 0,
            'currencyCode'        => 'GBP',
            'specialInstructions' => Str::limit(trim(strip_tags((string) $parent->shipping_notes)), 500, ''),
            'recipient'           => [
                'address'      => [
                    'fullName'     => Str::limit((string) Arr::get($parentResource, 'to_contact_name'), 210, ''),
                    'companyName'  => Str::limit((string) Arr::get($parentResource, 'to_company_name'), 100, ''),
                    'addressLine1' => Str::limit((string) Arr::get($parentResource, 'to_address.address_line_1'), 100, ''),
                    'addressLine2' => Str::limit((string) Arr::get($parentResource, 'to_address.address_line_2'), 100, ''),
                    'city'         => Str::limit((string) Arr::get($parentResource, 'to_address.locality'), 100, ''),
                    'county'       => Str::limit((string) Arr::get($parentResource, 'to_address.administrative_area'), 100, ''),
                    'postcode'     => Str::limit((string) Arr::get($parentResource, 'to_address.postal_code'), 20, ''),
                    'countryCode'  => Arr::get($parentResource, 'to_address.country_code'),
                ],
                ...array_filter([
                    'phoneNumber'  => Str::limit((string) Arr::get($parentResource, 'to_phone'), 25, ''),
                    'emailAddress' => Arr::get($parentResource, 'to_email'),
                ]),
            ],
            'sender'              => array_filter([
                'tradingName'  => Str::limit((string) Arr::get($parentResource, 'from_company_name'), 250, ''),
                'phoneNumber'  => Str::limit((string) Arr::get($parentResource, 'from_phone'), 25, ''),
                'emailAddress' => Arr::get($parentResource, 'from_email'),
            ]),
            'packages'            => $this->packages($parent->parcels ?? [], (string) Arr::get($shipper->settings, 'package_format', 'parcel')),
            'postageDetails'      => $postageDetails,
        ];
    }

    public function packages(array $parcels, string $packageFormat): array
    {
        return collect($parcels)->map(function (array $parcel) use ($packageFormat) {
            $package = [
                'weightInGrams'           => (int) max(1, round((float) Arr::get($parcel, 'weight', 0) * 1000)),
                'packageFormatIdentifier' => $packageFormat,
            ];

            $dimensions = array_map(fn ($cm) => (int) round((float) $cm * 10), array_slice(Arr::get($parcel, 'dimensions', []), 0, 3));
            if (count($dimensions) == 3 && min($dimensions) > 0) {
                $package['dimensions'] = [
                    'depthInMms'  => $dimensions[0],
                    'widthInMms'  => $dimensions[1],
                    'heightInMms' => $dimensions[2],
                ];
            }

            return $package;
        })->values()->all();
    }

    public function failure(string $message): array
    {
        return [
            'status'    => 'fail',
            'modelData' => [],
            'errorData' => [
                'message' => strtolower($message),
                'others'  => strtolower($message),
            ],
        ];
    }
}
