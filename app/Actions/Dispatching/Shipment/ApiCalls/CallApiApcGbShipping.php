<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 16-05-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Dispatching\Shipment\ApiCalls;

use App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData;
use App\Actions\OrgAction;
use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Http\Resources\Dispatching\ShippingPalletReturnResource;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipper;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Sentry;

class CallApiApcGbShipping extends OrgAction
{
    use AsAction;
    use WithAttributes;

    public function getAccessToken(Shipper $shipper): string
    {
        if (app()->environment('production')) {
            return Arr::get($shipper->settings, 'access_token');
        } else {
            return config('app.sandbox.shipper_apc_token');
        }
    }

    public function getBaseUrl(): string
    {
        if (app()->environment('production')) {
            return 'https://apc.hypaship.com';
        } else {
            return 'https://apc-training.hypaship.com';
        }
    }

    public function getHeaders(Shipper $shipper): array
    {
        return [
            'remote-user'  => 'Basic '.$this->getAccessToken($shipper),
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function handle(DeliveryNote|PalletReturn $parent, Shipper $shipper): array
    {
        $url = '/api/3.0/Orders.json';


        if ($parent instanceof PalletReturn) {
            $parentResource = ShippingPalletReturnResource::make($parent)->getArray();
        } else {
            $parentResource = GetShippingDeliveryNoteData::run($parent);
        }

        $parcels = $parent->parcels;

        $shipTo   = Arr::get($parentResource, 'to_address');
        $address2 = Arr::get($shipTo, 'address_line_2');

        if (in_array(
            Arr::get($parentResource, 'to_address.country_code'),
            [
                'GB',
                'IM',
                'JE',
                'GG'
            ]
        )) {
            $postalCode = Arr::get($parentResource, 'to_address.postal_code');
        } else {
            $postalCode = 'INT';
            $address2   = trim($address2.' '.trim(Arr::get($shipTo, 'sorting_code').' '.Arr::get($shipTo, 'postal_code')));
        }

        $items = [];
        foreach ($parcels as $parcel) {
            // apc measures its limits against the longest dimension, so send the box that way round
            [$length, $width, $height] = $this->sortedDimensions($parcel);

            $items[] = [
                'Type'   => 'ALL',
                'Weight' => $parcel['weight'], // apc weight in kg
                'Length' => $length, // cm
                'Width'  => $width, // cm
                'Height' => $height // cm
            ];
        }

        $pickupDate = Carbon::createFromFormat('H:i', '17:30');

        $readyAt  = Carbon::createFromFormat('H:i', '16:00');
        $closedAt = Carbon::createFromFormat('H:i', '16:30');


        // if ($pickupDate->gt($closedAt)) {
        //     $pickupDate = $pickupDate->addDay();
        // }

        $contactName = Str::limit(Arr::get($parentResource, 'to_contact_name'), 60);
        $companyName = Str::limit(Arr::get($parentResource, 'to_company_name'), 30);

        if ($companyName == '') {
            $companyName = $contactName;
        }


        $prepareParams = [
            'CollectionDate'  => $pickupDate->format('d/m/Y'),
            'ReadyAt'         => $readyAt->format('H:i'),
            'ClosedAt'        => $closedAt->format('H:i'),
            'Reference'       => $this->reference($parent),
            'Delivery'        => [
                'CompanyName'  => $companyName,
                'AddressLine1' => Str::limit(Arr::get($parentResource, 'to_address.address_line_1'), 60),
                'AddressLine2' => Str::limit($address2, 60),
                'PostalCode'   => $postalCode,
                'City'         => Str::limit(Arr::get($parentResource, 'to_address.locality'), 31, ''),
                'County'       => Str::limit(Arr::get($parentResource, 'to_address.administrative_area'), 31, ''),
                'CountryCode'  => Arr::get($parentResource, 'to_address.country_code'),
                'Contact'      => [
                    'PersonName'  => $contactName,
                    'PhoneNumber' => Str::limit(Arr::get($parentResource, 'to_phone'), 15, ''),
                    'Email'       => Arr::get($parentResource, 'to_email'),
                ],
                'Instructions' => Str::limit(preg_replace("/[^A-Za-z0-9 \-]/", '', strip_tags($parent->shipping_notes)), 60),

            ],
            'ShipmentDetails' => [
                'NumberOfPieces' => count($parcels),
                'Items'          => ['Item' => $items]
            ]
        ];

        if ($shipper->allowsSafePlace()) {
            $prepareParams['Delivery']['Safeplace'] = 'Allowed';
        }

        $isDangerousGoods = $parent instanceof DeliveryNote && $parent->hasDangerousGoods();

        if ($isDangerousGoods) {
            if (!$this->fitsStandardNextDayParcel($parcels)) {
                return $this->sizeFailure();
            }
            $productCode = 'LQ16';
        } elseif ($this->fitsLightweightParcel($parcels)) {
            $productCode = 'LW16';
        } elseif ($this->fitsStandardNextDayParcel($parcels)) {
            $productCode = 'ND16';
        } elseif ($this->fitsNonConveyableParcel($parcels)) {
            $productCode = 'NC16';
        } elseif ($this->fitsExcessParcel($parcels)) {
            $productCode = 'XS16';
        } else {
            return $this->sizeFailure();
        }

        $productCode = $this->productCodeForPostcode($postalCode, $productCode);


        $prepareParams['ProductCode'] = $productCode;


        if (str_starts_with($postalCode, 'BT')) {
            $components = preg_split('/\s/', $postalCode);
            $postalCode = 'RD1';
            if (count($components) == 2) {
                $number = preg_replace('/\D/', '', $components[0]);
                if ($number > 17) {
                    $postalCode = 'RD2';
                }
            }
            $prepareParams['Delivery']['PostalCode'] = $postalCode;
            $prepareParams['ProductCode']            = 'ROAD';
        }
        // end product code

        $params = [
            'Orders' => [
                'Order' => $prepareParams
            ]
        ];


        $response    = Http::withHeaders($this->getHeaders($shipper))->retry(3, 100)->post($this->getBaseUrl().$url, $params);
        $apiResponse = $response->json();
        $statusCode  = $response->status();


        $modelData = [
            'api_response' => $apiResponse,
        ];
        $errorData = [];

        $dataFlat = array_filter(Arr::flatten($apiResponse));


        if (in_array('DutyItems', $dataFlat)) {
            $errorData['address'][] = 'Address must be in United Kingdom';
            $errorData['message'][] = 'Address must be in United Kingdom';
        }

        if ($statusCode == 200 && Arr::get($apiResponse, 'Orders.Messages.Code') == 'SUCCESS') {
            $status                      = 'success';
            $orderNumber                 = Arr::get($apiResponse, 'Orders.Order.OrderNumber');
            $modelData['label']          = $this->getLabel($orderNumber, $shipper);
            $modelData['label_type']     = ShipmentLabelTypeEnum::PDF;
            $modelData['number_parcels'] = (int)Arr::get($apiResponse, 'Orders.Order.ShipmentDetails.NumberOfPieces');

            $modelData['trackings']     = [];
            $modelData['tracking_urls'] = [];

            $wayBill = Arr::get($apiResponse, 'Orders.Order.WayBill');
            if ($wayBill) {
                $modelData['trackings'][] = $wayBill;
            } else {
                $itemsData = Arr::get($apiResponse, 'Orders.Order.ShipmentDetails.Items.Item', []);
                if (Arr::has($itemsData, 'TrackingNumber')) {
                    $modelData['trackings'][] = Arr::get($itemsData, 'TrackingNumber');
                } else {
                    foreach ($itemsData as $item) {
                        $modelData['trackings'][] = Arr::get($item, 'TrackingNumber');
                    }
                }
            }

            $modelData['tracking'] = implode(' ', $modelData['trackings']);
        } else {
            $status = 'fail';

            $errFields = Arr::get($apiResponse, 'Orders.Order.Messages.ErrorFields.ErrorField');

            if ($errFields) {
                if (!isset($errFields[0])) {
                    $errFields = [$errFields];
                }
                foreach ($errFields as $error) {
                    if ($error['FieldName'] == 'Delivery PostalCode') {
                        $errorData['address'][] = 'Invalid address';
                        $errorData['message'][] = 'Invalid address';
                    } else {
                        $fieldParts = explode(' ', $error['FieldName']);

                        if (count($fieldParts) > 1) {
                            if (Str::contains($fieldParts[0], 'Delivery')) {
                                $errorData['address'][] = Str::headline($fieldParts[1]).' '.$error['ErrorMessage'].',';
                                if (!isset($errorData['message'])) {
                                    $errorData['message'][] = Str::headline($fieldParts[1]).' '.$error['ErrorMessage'].',';
                                }
                                continue;
                            }
                            $errorData[strtolower($fieldParts[0])] .= Str::headline($fieldParts[1]).' '.$error['ErrorMessage'].',';
                            continue;
                        }

                        $errorData['others'][] = Str::headline($error['FieldName']).' '.$error['ErrorMessage'].',';
                        if (!isset($errorData['message'])) {
                            $errorData['message'][] = Str::headline($error['FieldName']).' '.$error['ErrorMessage'].',';
                        }
                    }
                }

                foreach ($errorData as $key => $value) {
                    $errorData[$key] = strtolower(rtrim(implode(' ', $value), ','));
                }
            }
            if (empty($errorData)) {
                $failMessage = Arr::get($apiResponse, 'Orders.Order.Messages.Description')
                    ?: Arr::get($apiResponse, 'Orders.Messages.Description')
                    ?: 'Shipping request failed';

                $errorData['message'] = strtolower($failMessage);
                $errorData['others']  = strtolower($failMessage);
            }
        }

        return [
            'status'    => $status,
            'modelData' => $modelData,
            'errorData' => $errorData,
        ];
    }

    /**
     * HELP-5270: a fulfilment return goes out as "CAHM 8E9Z28766Q Zenergy": the customer's courier label name, then their own
     * order reference (ours when they gave none; the word is not repeated when their reference starts with it), so the parcel
     * and the courier's invoice line say whose it is. APC takes 30 characters; the end of a long reference is cut. Delivery
     * notes keep our reference.
     */
    public function reference(DeliveryNote|PalletReturn $parent): string
    {
        if (!$parent instanceof PalletReturn) {
            return Str::limit($parent->reference, 30, '');
        }

        $reference = trim($parent->customer_reference ?? '') ?: $parent->reference;
        $labelName = Str::ascii((string) $parent->fulfilmentCustomer?->courierLabelName());

        if ($labelName && Str::lower(Str::before($reference, ' ')) !== Str::lower($labelName)) {
            $reference = $labelName.' '.$reference;
        }

        return Str::limit($reference, 30, '');
    }

    public function isTwoToFiveDayPostcode(string $postalCode): bool
    {
        if ($this->requiresTdayProductCode($postalCode)) {
            return true;
        }

        if (!preg_match('/^([A-Z]{1,2})(\d{1,2})/', strtoupper(trim($postalCode)), $matches)) {
            return false;
        }
        return in_array($matches[1], ['JE', 'GG', 'IM']);
    }

    public function productCodeForPostcode(string $postalCode, string $productCode): string
    {
        if ($this->requiresTdayProductCode($postalCode)) {
            return 'TDAY';
        }

        if (!$this->isTwoToFiveDayPostcode($postalCode)) {
            return $productCode;
        }

        return match ($productCode) {
            'LW16' => 'TDLW',
            'ND16' => 'TDAY',
            'NC16' => 'TDNC',
            default => $productCode,
        };
    }

    public function requiresTdayProductCode(string $postalCode): bool
    {
        if (!preg_match('/^([A-Z]{1,2})(\d{1,2})/', strtoupper(trim($postalCode)), $matches)) {
            return false;
        }

        $area     = $matches[1];
        $district = (int)$matches[2];

        return match ($area) {
            'AB' => ($district >= 30 && $district <= 39)
                || ($district >= 41 && $district <= 45)
                || ($district >= 51 && $district <= 56),
            'IV' => ($district >= 1 && $district <= 28)
                || ($district >= 30 && $district <= 32)
                || $district === 36
                || ($district >= 40 && $district <= 49)
                || ($district >= 51 && $district <= 56)
                || $district === 63,
            'PH' => ($district >= 3 && $district <= 13)
                || ($district >= 15 && $district <= 26)
                || ($district >= 30 && $district <= 44)
                || ($district >= 49 && $district <= 50),
            'PA' => ($district >= 20 && $district <= 38)
                || ($district >= 41 && $district <= 49)
                || ($district >= 60 && $district <= 78)
                || $district === 80,
            'DD' => $district >= 8 && $district <= 11,
            'FK' => $district >= 7 && $district <= 21,
            'KY' => $district === 66,
            'KA' => $district >= 27 && $district <= 28,
            'KW' => $district >= 1 && $district <= 17,
            'HS' => $district >= 1 && $district <= 9,
            'ZE' => $district >= 1 && $district <= 3,
            default => false,
        };
    }

    public function sizeFailure(): array
    {
        return [
            'status'    => 'fail',
            'modelData' => [],
            'errorData' => [
                'message' => 'parcel exceeds apc maximum size or weight',
                'others'  => 'parcel exceeds apc maximum size or weight',
            ],
        ];
    }

    /**
     * @return array{0: float, 1: float, 2: float} longest to shortest, in cm
     */
    public function sortedDimensions(array $parcel): array
    {
        $dimensions = array_pad(array_slice(Arr::get($parcel, 'dimensions', []), 0, 3), 3, 0);
        rsort($dimensions);

        return $dimensions;
    }

    public function fitsLightweightParcel(array $parcels): bool
    {
        if (count($parcels) != 1) {
            return false;
        }

        [$longest, $middle, $shortest] = $this->sortedDimensions($parcels[0]);

        return Arr::get($parcels[0], 'weight', 0) <= 5 && $longest <= 45 && $middle <= 35 && $shortest <= 20;
    }

    public function fitsStandardNextDayParcel(array $parcels): bool
    {
        if (count($parcels) > 20) {
            return false;
        }

        foreach ($parcels as $parcel) {
            [$longest, $middle, $shortest] = $this->sortedDimensions($parcel);

            if (Arr::get($parcel, 'weight', 0) > 30) {
                return false;
            }

            if ($longest > 60 && !($longest <= 120 && $middle <= 55 && $shortest <= 50)) {
                return false;
            }
        }

        return true;
    }

    public function fitsNonConveyableParcel(array $parcels): bool
    {
        if (count($parcels) > 2) {
            return false;
        }

        foreach ($parcels as $parcel) {
            [$longest, $middle, $shortest] = $this->sortedDimensions($parcel);

            if (Arr::get($parcel, 'weight', 0) > 30 || $longest > 160 || $middle > 60 || $shortest > 60) {
                return false;
            }
        }

        return true;
    }

    public function fitsExcessParcel(array $parcels): bool
    {
        if (count($parcels) > 2) {
            return false;
        }

        foreach ($parcels as $parcel) {
            [$longest, $middle, $shortest] = $this->sortedDimensions($parcel);

            if (Arr::get($parcel, 'weight', 0) > 30 || $longest > 205 || $middle > 30 || $shortest > 30) {
                return false;
            }
        }

        return true;
    }

    public function getLabel(string $labelID, Shipper $shipper): string
    {
        $count = 0;
        do {
            try {
                $apiResponse = Http::withHeaders($this->getHeaders($shipper))
                    ->timeout(120)
                    ->get($this->getBaseUrl().'/api/3.0/Orders/'.$labelID.'.json')
                    ->json();
                $content     = Arr::get($apiResponse, 'Orders.Order.Label.Content', '');
            } catch (\Exception $e) {
                Sentry::captureException($e);
                $content = '';
            }
            $count++;
            if (empty($content) && $count < 3) {
                sleep(2);
            }
        } while (empty($content) && $count < 3);

        return $content;
    }
}
