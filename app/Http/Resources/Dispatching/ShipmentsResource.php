<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 15-05-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Http\Resources\Dispatching;

use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Http\Resources\HasSelfCall;
use App\Models\Dispatching\Shipment;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class ShipmentsResource extends JsonResource
{
    use HasSelfCall;

    public static $wrap = null;

    public function toArray($request): array
    {
        /** @var Shipment $shipment */
        $shipment    = $this->resource;
        $isPrintable = (bool)$shipment->shipper->api_shipper;

        if ($shipment->combined_label_url) {
            $isPrintable = true;
        }

        $formattedTrackingURls = [];
        foreach ($shipment->trackings as $key => $tracking) {
            $url = Arr::get($shipment->tracking_urls, $key);
            if ($url) {
                $formattedTrackingURls[] = [
                    'url'      => Arr::get($shipment->tracking_urls, $key),
                    'tracking' => $tracking
                ];
            }
        }

        return [
            'id'                      => $shipment->id,
            'name'                    => $shipment->shipper->name,
            'shipper_id'              => $shipment->shipper_id,
            'shipper_slug'            => $shipment->shipper->slug,
            'shipper_code'            => $shipment->shipper->code,
            'reference'               => $shipment->reference,
            'tracking'                => $shipment->tracking,
            'trackings'               => $shipment->trackings,
            'tracking_urls'           => $shipment->tracking_urls,
            'formatted_tracking_urls' => $formattedTrackingURls,
            'tracking_url'            => $shipment->shipper->tracking_url,
            'combined_label_url'      => $shipment->combined_label_url,
            'label'                   => $shipment->label_type === ShipmentLabelTypeEnum::HTML ? $shipment->label : null,
            'label_url'               => $shipment->label_type === ShipmentLabelTypeEnum::PDF && $shipment->label ? route('grp.pdfs.shipment-label', $shipment->id) : null,
            'data'                    => $shipment->data,   //  faire_feedback.msg, faire_feedback.status
            'label_type'              => $shipment->label_type,
            'is_printable'            => $isPrintable,
            'carrier_status'          => $shipment->carrier_status,
            'delivered_at'            => $shipment->delivered_at,
            'carrier_cost'            => $shipment->getAttribute('carrier_cost'),
            'carrier_cost_currency'   => $shipment->getAttribute('carrier_cost') !== null ? $shipment->organisation->currency->code : null,
        ];
    }
}
