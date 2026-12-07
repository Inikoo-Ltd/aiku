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
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class CallApiRoyalMailGbShipping extends OrgAction
{
    use AsAction;

    public const string BASE_URL = 'https://api.parcel.royalmail.com/api/v1';

    public function getAccessToken(Shipper $shipper): string
    {
        if (app()->environment('production')) {
            return (string) Arr::get($shipper->settings, 'access_token');
        }

        return (string) config('app.sandbox.shipper_royal_mail_token');
    }

    public function client(Shipper $shipper): PendingRequest
    {
        return Http::withToken($this->getAccessToken($shipper))->acceptJson()->timeout(60)->baseUrl(self::BASE_URL);
    }

    /**
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function handle(DeliveryNote|PalletReturn $parent, Shipper $shipper): array
    {
        $serviceCode = Arr::get($shipper->settings, 'service_code');
        if (blank($serviceCode)) {
            return $this->failure('royal mail service code is not set on this shipper');
        }

        $parentResource = $parent instanceof PalletReturn
            ? ShippingPalletReturnResource::make($parent)->getArray()
            : GetShippingDeliveryNoteData::run($parent);

        $response = $this->client($shipper)->post('/orders', [
            'items' => [$this->orderPayload($parent, $shipper, $parentResource, $serviceCode)],
        ]);

        $apiResponse = (array) $response->json();
        $orderId     = Arr::get($apiResponse, 'createdOrders.0.orderIdentifier');

        if (!$orderId) {
            $messages = collect(Arr::get($apiResponse, 'failedOrders.0.errors', []))->pluck('errorMessage')->filter()->implode(', ');

            return $this->failure($messages ?: (string) (Arr::get($apiResponse, 'message') ?: 'royal mail order request failed ('.$response->status().')'));
        }

        $labelResponse = $this->client($shipper)->accept('application/pdf')->get("/orders/$orderId/label", [
            'documentType'        => 'postageLabel',
            'includeReturnsLabel' => 'false',
        ]);

        if (!$labelResponse->successful() || !str_starts_with($labelResponse->body(), '%PDF')) {
            $this->client($shipper)->delete("/orders/$orderId");

            return $this->failure(
                $labelResponse->status() == 403
                    ? 'royal mail only gives labels to OBA accounts, this account cannot print from aiku'
                    : 'royal mail did not return a label: '.Str::limit((string) (Arr::get($labelResponse->json(), '0.message') ?: $labelResponse->body()), 200)
            );
        }

        $orderInfo = (array) $this->client($shipper)->get("/orders/$orderId")->json('0');

        $trackings = collect(Arr::get($orderInfo, 'packages', []))->pluck('trackingNumber')->filter()->values()->all();
        if (!$trackings && Arr::get($orderInfo, 'trackingNumber')) {
            $trackings = [Arr::get($orderInfo, 'trackingNumber')];
        }

        return [
            'status'    => 'success',
            'modelData' => [
                'api_response'   => ['order' => $apiResponse, 'order_info' => $orderInfo],
                'label'          => base64_encode($labelResponse->body()),
                'label_type'     => ShipmentLabelTypeEnum::PDF,
                'number_parcels' => max(1, count($parent->parcels ?? [])),
                'trackings'      => $trackings,
                'tracking_urls'  => [],
                'tracking'       => implode(' ', $trackings),
            ],
            'errorData' => [],
        ];
    }

    public function orderPayload(DeliveryNote|PalletReturn $parent, Shipper $shipper, array $parentResource, string $serviceCode): array
    {
        $postageDetails = array_filter([
            'serviceCode'         => $serviceCode,
            'shippingAccountName' => Arr::get($shipper->settings, 'shipping_account_name'),
        ]);

        return [
            'orderReference'      => Str::limit($parent->reference, 40, ''),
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
                'phoneNumber'  => Str::limit((string) Arr::get($parentResource, 'to_phone'), 25, ''),
                'emailAddress' => Arr::get($parentResource, 'to_email'),
            ],
            'sender'              => [
                'tradingName'  => Str::limit((string) Arr::get($parentResource, 'from_company_name'), 250, ''),
                'phoneNumber'  => Str::limit((string) Arr::get($parentResource, 'from_phone'), 25, ''),
                'emailAddress' => Arr::get($parentResource, 'from_email'),
            ],
            'packages'            => $this->packages($parent->parcels ?? [], (string) Arr::get($shipper->settings, 'package_format', 'parcel')),
            'postageDetails'      => $postageDetails,
        ];
    }

    public function packages(array $parcels, string $packageFormat): array
    {
        return collect($parcels ?: [[]])->map(function (array $parcel) use ($packageFormat) {
            $package = [
                'weightInGrams'           => (int) min(30000, max(1, round((float) Arr::get($parcel, 'weight', 0) * 1000))),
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
