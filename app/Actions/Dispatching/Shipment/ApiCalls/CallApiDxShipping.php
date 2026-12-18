<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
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
use Throwable;

class CallApiDxShipping extends OrgAction
{
    use AsAction;

    public const string UAT_URL = 'https://uat.dxfreight.co.uk/DespatchManager.API.Service.DM6Lite/DM6LiteService.svc';

    public const array CONTENT_DESCRIPTIONS = [
        1  => 'CartonKG',
        2  => 'Kilos',
        3  => 'Length',
        4  => 'LengthGreaterThan3Metres',
        5  => 'IDW',
        6  => 'Pallet',
        7  => 'Nightpak',
        8  => 'Docpak',
        9  => 'CartonCA',
        10 => 'Eurobag',
    ];

    /**
     * @return array{account?: string, depot?: string, password?: string, base_url?: string, service?: string, content_description_id?: int}
     */
    public function getSettings(Shipper $shipper): array
    {
        $settings = app()->environment('production')
            ? Arr::get($shipper->settings, 'access_token')
            : config('app.sandbox.shipper_dx_token');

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
        $settings    = $this->getSettings($shipper);
        $baseUrl     = $this->getBaseUrl($settings);
        $consignment = $this->consignment($parent, $settings);

        if (Arr::get($consignment, 'DeliveryCountry') !== 'GB') {
            return $this->fail([], 'DX only delivers within Great Britain');
        }
        if (blank(Arr::get($consignment, 'DeliveryPhoneNumber'))) {
            return $this->fail([], 'DX needs a phone number for the delivery, please add one to the delivery note');
        }

        try {
            $sessionResponse = $this->post(Http::acceptJson()->timeout(60), $baseUrl.'/GetSessionKey', [
                'DXAccountNumber'   => Arr::get($settings, 'account'),
                'OrigServiceCentre' => Arr::get($settings, 'depot'),
                'Password'          => Arr::get($settings, 'password'),
            ]);
        } catch (Throwable) {
            return $this->fail([], 'DX is not answering, please try again later');
        }

        if (Arr::get($sessionResponse, 'Status') !== 0 || blank(Arr::get($sessionResponse, 'SessionKey'))) {
            return $this->fail($sessionResponse, 'DX login failed, please check the DX shipper credentials');
        }

        $api = Http::acceptJson()->timeout(60)->withHeaders([
            'AuthHeader' => '<AuthHeader><SessionKey>'.Arr::get($sessionResponse, 'SessionKey').'</SessionKey></AuthHeader>',
        ]);

        try {
            $apiResponse = $this->post($api, $baseUrl.'/AddConsignment', $consignment);
        } catch (Throwable) {
            return $this->fail([], 'DX did not answer the booking. Check in DX that there is no consignment with reference '.$consignment['ConsignmentReference1'].' before trying again');
        }

        $consignmentNumber = Arr::get($apiResponse, 'ConsignmentNumber');

        if (Arr::get($apiResponse, 'Status') !== 0 || blank($consignmentNumber)) {
            return $this->fail($apiResponse);
        }

        $routingStream = Arr::get($apiResponse, 'RoutingStream') ?: 'F';

        try {
            $labelResponse = $this->post($api, $baseUrl.'/GetLabels', [
                'ConsignmentNumber' => $consignmentNumber,
                'LabelReturnType'   => 0,
                'PrintSelection'    => 2,
                'RoutingStream'     => $routingStream,
                'PDFLabelConfig'    => ['labelSetup' => 1, 'startingPosition' => 1],
            ]);
        } catch (Throwable) {
            $labelResponse = [];
        }
        $pdf = base64_decode((string) Arr::get($labelResponse, 'label'), true);

        if (Arr::get($labelResponse, 'Status') !== 0 || !is_string($pdf) || !str_starts_with($pdf, '%PDF')) {
            return $this->fail($labelResponse, $this->deleteConsignment($api, $baseUrl, $consignmentNumber, $routingStream)
                ? 'DX label not available, the booking was cancelled, please try again'
                : 'DX label not available and the booking could not be cancelled: delete consignment '.$consignmentNumber.' in DX before trying again');
        }

        return [
            'status'    => 'success',
            'modelData' => [
                'api_response'              => ['consignment' => $apiResponse, 'label' => Arr::except($labelResponse, 'label')],
                'reference'                 => $consignmentNumber,
                'tracking'                  => $consignmentNumber,
                'trackings'                 => [$consignmentNumber],
                'tracking_urls'             => [],
                'number_shipment_trackings' => 1,
                'label'                     => base64_encode($pdf),
                'label_type'                => ShipmentLabelTypeEnum::PDF,
                'number_parcels'            => max(1, count($parent->parcels ?? [])),
            ],
            'errorData' => [],
        ];
    }

    public function consignment(DeliveryNote|PalletReturn $parent, array $settings): array
    {
        $shippingData = $parent instanceof PalletReturn
            ? ShippingPalletReturnResource::make($parent)->getArray()
            : GetShippingDeliveryNoteData::run($parent);

        $address              = Arr::get($shippingData, 'to_address', []);
        $parcels              = $parent->parcels ?? [];
        $contentDescriptionId = (int) Arr::get($settings, 'content_description_id', 1);
        $contactName          = Arr::get($shippingData, 'to_contact_name') ?: Arr::get($shippingData, 'to_company_name');

        return [
            'DXAccountNumber'       => Arr::get($settings, 'account'),
            'OrigServiceCentre'     => Arr::get($settings, 'depot'),
            'ManifestDate'          => '/Date('.now()->getTimestampMs().'+0000)/',
            'ConsignmentReference1' => $this->field($parent->reference, 10),
            'ConsignmentReference2' => $this->field($parent->reference, 200),
            'ServiceCode'           => Arr::get($settings, 'service', 'ON'),
            'DeliveryName'          => $this->field(Arr::get($shippingData, 'to_company_name') ?: $contactName, 25),
            'DeliveryAddress1'      => $this->field(Arr::get($address, 'address_line_1'), 25),
            'DeliveryAddress2'      => $this->field(Arr::get($address, 'address_line_2'), 30),
            'DeliveryAddress3'      => $this->field(Arr::get($address, 'dependent_locality'), 30),
            'DeliveryAddress4'      => $this->field(Arr::get($address, 'locality'), 30),
            'DeliveryAddress5'      => $this->field(Arr::get($address, 'administrative_area'), 30),
            'DeliveryCountry'       => Arr::get($address, 'country_code'),
            'DeliveryPostcode'      => Str::limit(strtoupper(trim(preg_replace(['/[^a-zA-Z0-9 ]/', '/\s+/'], ['', ' '], (string) Arr::get($address, 'postal_code')))), 8, ''),
            'DeliveryPhoneNumber'   => Str::limit(preg_replace('/\D/', '', (string) Arr::get($shippingData, 'to_phone')), 14, ''),
            'DeliveryEmail'         => Str::limit((string) Arr::get($shippingData, 'to_email'), 100, ''),
            'DeliveryContact'       => $this->field($contactName, 25),
            'PrivateAddress'        => blank(Arr::get($shippingData, 'to_company_name')),
            'Contents'              => [
                [
                    'ContentDescriptionID' => $contentDescriptionId,
                    'ContentDescription'   => self::CONTENT_DESCRIPTIONS[$contentDescriptionId] ?? 'CartonKG',
                    'ContentQuantity'      => max(1, count($parcels)),
                    'ContentTotalWeight'   => max(1, (int) ceil(collect($parcels)->sum(fn ($parcel) => (float) Arr::get($parcel, 'weight', 0)))),
                ],
            ],
        ];
    }

    private function deleteConsignment(PendingRequest $api, string $baseUrl, string $consignmentNumber, string $routingStream): bool
    {
        try {
            return Arr::get($this->post($api, $baseUrl.'/DeleteConsignment', [
                'ConsignmentNumber' => $consignmentNumber,
                'RoutingStream'     => $routingStream,
            ]), 'Status') === 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function post(PendingRequest $api, string $url, array $data): array
    {
        $response = $api->post($url, $data)->json();

        return is_array($response) ? $response : [];
    }

    private function field(?string $value, int $length): string
    {
        $value = preg_replace("/[^a-zA-Z0-9.\-\\\\\/@ _'&,()]/", '', Str::ascii(trim((string) $value)));

        return Str::limit(trim($value), $length, '');
    }

    private function fail(array $apiResponse, ?string $fallback = null): array
    {
        return [
            'status'    => 'fail',
            'modelData' => ['api_response' => Arr::except($apiResponse, 'label')],
            'errorData' => ['message' => Arr::get($apiResponse, 'StatusMessage') ?: ($fallback ?? 'DX booking failed, please try again later')],
        ];
    }
}
