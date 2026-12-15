<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 22:27:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\PreferredShipping;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasHistory;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * App\Models\Dispatching\Shipper
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property string $code
 * @property string|null $api_shipper
 * @property bool $status
 * @property string $name
 * @property string|null $contact_name
 * @property string|null $company_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $tracking_url
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $source_id
 * @property string|null $trade_as to be shown in retina UI
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Organisation $organisation
 * @property-read Collection<int, \App\Models\Dispatching\Shipment> $shipments
 * @property-read \App\Models\Dispatching\ShipperStats|null $stats
 * @method static \Database\Factories\Dispatch\ShipperFactory factory($count = null, $state = [])
 * @method static Builder<static>|Shipper newModelQuery()
 * @method static Builder<static>|Shipper newQuery()
 * @method static Builder<static>|Shipper onlyTrashed()
 * @method static Builder<static>|Shipper query()
 * @method static Builder<static>|Shipper withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Shipper withoutTrashed()
 * @mixin Eloquent
 */
class Shipper extends Model implements Auditable
{
    use HasSlug;
    use SoftDeletes;
    use HasHistory;
    use HasFactory;

    protected $casts = [
        'data'            => 'array',
        'settings'        => 'array',
        'status'          => 'boolean',
        'fetched_at'      => 'datetime',
        'last_fetched_at' => 'datetime',
    ];

    protected $attributes = [
        'data'        => '{}',
        'settings'    => '{}',
    ];

    protected $guarded = [];

    protected $hidden = ['settings'];

    public function generateTags(): array
    {
        return [
            'dispatching'
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected array $auditInclude = [
        'code',
        'api_shipper',
        'status',
        'name',
        'trade_as',
        'contact_name',
        'company_name',
        'email',
        'phone',
        'website',
        'tracking_url',
    ];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('code')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    /**
     * PRE-73. A manual shipper kept as a backup for a carrier's API (APC manual tracking) is easy
     * to pick by mistake next to the API one, so only dispatch supervisors see and use it.
     */
    public function isSupervisorOnly(): bool
    {
        return (bool) data_get($this->settings, 'supervisor_only');
    }

    /**
     * HELP-5195. A shipper can be kept for some kinds of shop only (the APC fulfilment account), so wholesale and
     * dropshipping never book on it. No shop types means every shop.
     */
    public function servesShopType(?ShopTypeEnum $shopType): bool
    {
        $shopTypes = (array) data_get($this->settings, 'shop_types', []);

        return $shopTypes === [] || in_array($shopType?->value, $shopTypes, true);
    }

    /**
     * HELP-5275. APC can leave a parcel in a safe place when nobody answers; the fulfilment account asks for it on
     * every label it books.
     */
    public function allowsSafePlace(): bool
    {
        return (bool) data_get($this->settings, 'safe_place');
    }

    public function scopeServingShopType(Builder $query, ShopTypeEnum $shopType): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereRaw("coalesce(settings->'shop_types', '[]'::jsonb) in ('[]'::jsonb, 'null'::jsonb)")
            ->orWhereRaw("settings->'shop_types' @> ?::jsonb", [json_encode([$shopType->value])]));
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function preferredShippings(): HasMany
    {
        return $this->hasMany(PreferredShipping::class);
    }

    public function stats(): HasOne
    {
        return $this->hasOne(ShipperStats::class);
    }

    protected static function newFactory()
    {
        return \Database\Factories\Dispatch\ShipperFactory::new();
    }
}
