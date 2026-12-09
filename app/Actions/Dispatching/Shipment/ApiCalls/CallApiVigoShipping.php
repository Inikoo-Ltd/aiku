<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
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
use App\Models\Helpers\Country;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class CallApiVigoShipping extends OrgAction
{
    use AsAction;

    public const string UAT_URL = 'https://api-uat.vigocloud.com/api/v1';

    /**
     * @return array{api_key?: string, base_url?: string, service?: string, unit_code?: string, item_type?: string, surcharges?: array<int, string>}
     */
    public function getSettings(Shipper $shipper): array
    {
        $settings = app()->environment('production')
            ? Arr::get($shipper->settings, 'access_token')
            : config('app.sandbox.shipper_vigo_token');

        return is_array($settings) ? $settings : (json_decode((string) $settings, true) ?? []);
    }

    public function getBaseUrl(array $settings): string
    {
        if (app()->environment('production')) {
            return rtrim((string) Arr::get($settings, 'base_url'), '/');
        }

        return rtrim(Arr::get($settings, 'base_url', self::UAT_URL), '/');
    }

    public function handle(DeliveryNote|PalletReturn $parent, Shipper $shipper): array
    {
        $settings = $this->getSettings($shipper);
        $baseUrl  = $this->getBaseUrl($settings);
        $query    = ['code' => Arr::get($settings, 'api_key')];

        $apiResponse = Http::acceptJson()->post($baseUrl.'/consignments?'.http_build_query($query), $this->consignment($parent, $settings))->json() ?? [];

        $trackingCode = Arr::get($apiResponse, 'TrackingCode');
        if (!Arr::get($apiResponse, 'Success') || blank($trackingCode)) {
            return $this->fail($apiResponse);
        }

        $labelResponse = Http::acceptJson()->get($baseUrl.'/consignments/'.$trackingCode.'/labels?'.http_build_query($query))->json() ?? [];
        $pdf           = base64_decode(rawurldecode((string) Arr::get($labelResponse, 'Document')), true);

        if (!Arr::get($labelResponse, 'Success') || !is_string($pdf) || !str_starts_with($pdf, '%PDF')) {
            Http::acceptJson()->delete($baseUrl.'/consignments/'.$trackingCode.'?'.http_build_query($query));

            return $this->fail($labelResponse, 'Pallet Track label not available, the booking was cancelled, please try again');
        }

        $numberPallets = max(1, count($parent->parcels ?? []));

        return [
            'status'    => 'success',
            'modelData' => [
                'api_response'              => ['consignment' => $apiResponse, 'label' => Arr::except($labelResponse, 'Document')],
                'reference'                 => Arr::get($apiResponse, 'ConsignmentNumber'),
                'tracking'                  => $trackingCode,
                'trackings'                 => [$trackingCode],
                'tracking_urls'             => [],
                'number_shipment_trackings' => 1,
                'label'                     => base64_encode($pdf),
                'label_type'                => ShipmentLabelTypeEnum::PDF,
                'number_parcels'            => $numberPallets,
            ],
            'errorData' => [],
        ];
    }

    public function consignment(DeliveryNote|PalletReturn $parent, array $settings): array
    {
        $shippingData = $parent instanceof PalletReturn
            ? ShippingPalletReturnResource::make($parent)->getArray()
            : GetShippingDeliveryNoteData::run($parent);

        $address  = Arr::get($shippingData, 'to_address', []);
        $country  = Country::where('code', Arr::get($address, 'country_code'))->first();
        $locality = (string) Arr::get($address, 'locality');
        $pallets  = $parent->parcels ?? [];

        return [
            'References'        => [
                'CustomerReference' => Str::limit((string) $parent->reference, 16, ''),
                'ConsignmentType'   => 2,
            ],
            'Collection'        => [
                'Date' => now()->format('Y-m-d'),
            ],
            'Delivery'          => [
                'Address'  => [
                    'Name'          => $this->field(Arr::get($shippingData, 'to_company_name') ?: Arr::get($shippingData, 'to_contact_name')),
                    'Address1'      => $this->field(Arr::get($address, 'address_line_1')),
                    'Address2'      => $this->field(Arr::get($address, 'address_line_2')),
                    'Address3'      => $this->field($locality),
                    'Address4'      => $this->field(Arr::get($address, 'administrative_area') ?: $locality),
                    'Postcode'      => Str::limit((string) Arr::get($address, 'postal_code'), 10, ''),
                    'Country'       => $country?->iso3 ?? 'GBR',
                    'IsResidential' => blank(Arr::get($shippingData, 'to_company_name')),
                ],
                'Contacts' => [
                    [
                        'Name'  => $this->field(Arr::get($shippingData, 'to_contact_name')),
                        'Phone' => Str::limit((string) Arr::get($shippingData, 'to_phone'), 16, ''),
                        'Email' => Str::limit((string) Arr::get($shippingData, 'to_email'), 50, ''),
                    ],
                ],
            ],
            'GoodsDefinition'   => [
                'TotalSpaces' => max(1, count($pallets)),
                'TotalKilos'  => (int) ceil(collect($pallets)->sum(fn ($pallet) => (float) Arr::get($pallet, 'weight', 0))),
                'UnitCode'    => Arr::get($settings, 'unit_code'),
                'Items'       => [
                    [
                        'ItemType' => Arr::get($settings, 'item_type'),
                        'Quantity' => max(1, count($pallets)),
                    ],
                ],
            ],
            'ServiceDefinition' => [
                'Service'    => Arr::get($settings, 'service'),
                'Surcharges' => Arr::get($settings, 'surcharges', []),
            ],
        ];
    }

    private function field(?string $value): string
    {
        return Str::limit(trim((string) $value), 30, '');
    }

    private function fail(array $apiResponse, ?string $fallback = null): array
    {
        $message = collect(Arr::get($apiResponse, 'Errors', []))->pluck('Description')->filter()->implode(', ');

        return [
            'status'    => 'fail',
            'modelData' => ['api_response' => Arr::except($apiResponse, 'Document')],
            'errorData' => ['message' => $message ?: ($fallback ?? 'Pallet Track booking failed, please try again later')],
        ];
    }
}
