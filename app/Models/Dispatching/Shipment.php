<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 22:27:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Actions\Dispatching\Shipment\ApiCalls\CallApiCttEsShipping;
use App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum;
use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Fulfilment\PalletReturn;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\InCustomer;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\Dispatching\Shipment
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int|null $shop_id
 * @property int|null $shipper_id
 * @property int|null $shipper_account_id
 * @property int|null $customer_id
 * @property string|null $reference
 * @property string $tracking
 * @property string|null $error_message
 * @property array<array-key, mixed> $data
 * @property string|null $shipped_at
 * @property \Illuminate\Support\Carbon|null $tracked_at
 * @property \Illuminate\Support\Carbon|null $delivered_at
 * @property string|null $carrier_status
 * @property int $number_shipment_trackings
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $source_id
 * @property int|null $number_parcels
 * @property array<array-key, mixed>|null $api_response
 * @property string|null $combined_label_url
 * @property array<array-key, mixed>|null $trackings
 * @property array<array-key, mixed>|null $tracking_urls
 * @property array<array-key, mixed>|null $label_urls
 * @property string|null $label
 * @property ShipmentLabelTypeEnum $label_type
 * @property ShipmentDeliveryTypeEnum|null $delivery_type
 * @property string|null $pickup_point_code
 * @property string|null $trade_as
 * @property numeric|null $cost
 * @property-read Customer|null $customer
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Dispatching\DeliveryNote> $deliveryNotes
 * @property-read Group|null $group
 * @property-read Organisation $organisation
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PalletReturn> $palletReturns
 * @property-read \App\Models\Dispatching\Shipper|null $shipper
 * @property-read Shop|null $shop
 * @method static \Database\Factories\Dispatch\ShipmentFactory factory($count = null, $state = [])
 * @method static Builder<static>|Shipment newModelQuery()
 * @method static Builder<static>|Shipment newQuery()
 * @method static Builder<static>|Shipment onlyTrashed()
 * @method static Builder<static>|Shipment query()
 * @method static Builder<static>|Shipment withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Shipment withoutTrashed()
 * @mixin Eloquent
 */
class Shipment extends Model
{
    use SoftDeletes;
    use HasFactory;
    use InCustomer;

    public const string NUMBER_TO_FOLLOW = 'Number to follow';

    protected $casts = [
        'data'          => 'array',
        'api_response'  => 'array',
        'trackings'     => 'array',
        'tracking_urls' => 'array',
        'label_urls'    => 'array',
        'label_type'    => ShipmentLabelTypeEnum::class,
        'delivery_type' => ShipmentDeliveryTypeEnum::class,
        'delivered_at'  => 'datetime',
        'tracked_at'    => 'datetime',
    ];

    protected $attributes = [
        'data'          => '{}',
        'api_response'  => '{}',
        'trackings'     => '{}',
        'tracking_urls' => '{}',
        'label_urls'    => '{}',
    ];

    protected $guarded = [];

    /**
     * CTT Spain shipments booked before PRE-192 have no stored link, so it is built from their trackings.
     */
    protected function trackingUrls(): Attribute
    {
        return Attribute::get(function (?string $value): ?array {
            $urls = $this->fromJson($value);

            if (!$urls && $this->shipper?->api_shipper == 'ctt-es') {
                return CallApiCttEsShipping::trackingUrls($this->trackings ?? []);
            }

            return $urls;
        });
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(Shipper::class);
    }


    public function carrierInvoiceLines(): HasMany
    {
        return $this->hasMany(CarrierInvoiceLine::class);
    }

    public function deliveryNotes(): MorphToMany
    {
        return $this->morphedByMany(DeliveryNote::class, 'model', 'model_has_shipments');
    }

    public function palletReturns(): MorphToMany
    {
        return $this->morphedByMany(PalletReturn::class, 'model', 'model_has_shipments');
    }

    protected static function newFactory()
    {
        return \Database\Factories\Dispatch\ShipmentFactory::new();
    }


}
