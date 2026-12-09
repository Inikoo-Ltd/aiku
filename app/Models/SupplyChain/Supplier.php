<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 18 Jan 2024 19:32:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\SupplyChain;

use App\Actions\SupplyChain\Supplier\SyncSupplierNameOnOrders;
use App\Enums\SupplyChain\Agent\AgentSupplierPaymentRouteEnum;
use App\Enums\Goods\TradeUnit\TradeUnitPackagingMaterialEnum;
use App\Enums\SupplyChain\Supplier\SupplierPackingMethodEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Helpers\Currency;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasAddress;
use App\Models\Traits\HasAddresses;
use App\Models\Traits\HasAttachments;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasImage;
use App\Models\Traits\InGroup;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use App\Models\Traits\HasSearch;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * App\Models\SupplyChain\Supplier
 *
 * @property int $id
 * @property int $group_id
 * @property int|null $agent_id
 * @property string|null $advance_percentage share of an order the agent asks the client for in advance; null is the default 30
 * @property string|null $agent_fee_percentage share of this supplier's goods the agent charges as its fee; null is the client's agent fee
 * @property AgentSupplierPaymentRouteEnum|null $supplier_payment_route who pays this supplier; null is its agent's route
 * @property string $scope_type Group|Organisation used to indicate private org suppliers
 * @property int $scope_id
 * @property bool $status
 * @property string $slug
 * @property string $code
 * @property string|null $name
 * @property string|null $full_name official name, then the nickname in brackets when staff set one (generated column)
 * @property int|null $image_id
 * @property string|null $contact_name
 * @property string|null $company_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $wechat
 * @property string|null $whatsapp
 * @property array<int, array{from: string, to: string, note?: string|null}> $factory_holidays
 * @property string|null $identity_document_type
 * @property string|null $identity_document_number
 * @property string|null $contact_website
 * @property string|null $peppol_id Peppol participant id scheme:value; null = derived from the tax number
 * @property int|null $address_id
 * @property array<array-key, mixed> $location
 * @property int $currency_id
 * @property array<array-key, mixed> $settings
 * @property array<array-key, mixed> $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $archived_at
 * @property SupplierPackingMethodEnum|null $packing_method
 * @property TradeUnitPackagingMaterialEnum|null $packing_material
 * @property int|null $packaging_supplier_id
 * @property Carbon|null $fetched_at
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $deleted_at
 * @property string|null $source_slug
 * @property string|null $source_id
 * @property array<array-key, mixed> $sources
 * @property-read \App\Models\Helpers\Address|null $address
 * @property-read Collection<int, \App\Models\Helpers\Address> $addresses
 * @property-read \App\Models\SupplyChain\Agent|null $agent
 * @property-read Collection<int, \App\Models\SupplyChain\AgentSupplierPurchaseOrder> $agentSupplierPurchaseOrder
 * @property-read MediaCollection<int, \App\Models\Helpers\Media> $attachments
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Currency $currency
 * @property-read Group|null $group
 * @property-read \App\Models\Helpers\Media|null $image
 * @property-read MediaCollection<int, \App\Models\Helpers\Media> $images
 * @property-read MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read Collection<int, OrgSupplier> $orgSuppliers
 * @property-read Collection<int, PurchaseOrder> $purchaseOrders
 * @property-read \App\Models\Helpers\Media|null $seoImage
 * @property-read \App\Models\SupplyChain\SupplierStats|null $stats
 * @property-read Collection<int, StockDelivery> $stockDeliveries
 * @property-read Collection<int, \App\Models\SupplyChain\SupplierProduct> $supplierProducts
 * @property-read Collection<int, \App\Models\SupplyChain\SupplierTimeSeries> $timeSeries
 * @property int|null $relationship_contact_user_id
 * @property-read User|null $relationshipContact
 * @method static \Database\Factories\SupplyChain\SupplierFactory factory($count = null, $state = [])
 * @method static Builder<static>|Supplier newModelQuery()
 * @method static Builder<static>|Supplier newQuery()
 * @method static Builder<static>|Supplier onlyTrashed()
 * @method static Builder<static>|Supplier query()
 * @method static Builder<static>|Supplier withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Supplier withoutTrashed()
 * @mixin Eloquent
 */
class Supplier extends Model implements HasMedia, Auditable
{
    use SoftDeletes;
    use HasAddress;
    use HasAddresses;
    use HasSlug;
    use HasImage;
    use HasFactory;
    use HasHistory;
    use HasAttachments;
    use InGroup;
    use HasSearch;

    protected $casts = [
        'data'            => 'array',
        'settings'        => 'array',
        'location'        => 'array',
        'sources'         => 'array',
        'status'          => 'boolean',
        'factory_holidays' => 'array',
        'archived_at'     => 'datetime',
        'packing_method'   => SupplierPackingMethodEnum::class,
        'supplier_payment_route' => AgentSupplierPaymentRouteEnum::class,
        'packing_material' => TradeUnitPackagingMaterialEnum::class,
        'fetched_at'      => 'datetime',
        'last_fetched_at' => 'datetime',
    ];

    protected $attributes = [
        'data'     => '{}',
        'settings' => '{}',
        'location' => '{}',
        'sources'  => '{}',
        'factory_holidays' => '[]',
    ];

    protected $guarded = [];

    public function searchIndexShouldBeUpdated(): bool
    {
        return $this->wasRecentlyCreated || $this->wasChanged([
                'agent_id',
                'status',
                'code',
                'name',
                'contact_name',
                'company_name',
                'email',
                'phone',
                'contact_website',
                'identity_document_number',
                'created_at'
            ]);
    }

    public function toSearchableArray(): array
    {
        return [
            'id'                       => (string)$this->id,
            'agent_id'                 => $this->agent_id,
            'status'                   => $this->status,
            'code'                     => $this->code,
            'name'                     => (string)$this->name,
            'contact_name'             => (string)$this->contact_name,
            'company_name'             => (string)$this->company_name,
            'email'                    => (string)$this->email,
            'phone'                    => (string)$this->phone,
            'contact_website'          => (string)$this->contact_website,
            'identity_document_number' => (string)$this->identity_document_number,
            'created_at'               => is_string($this->created_at) ? Carbon::parse($this->created_at)->timestamp : $this->created_at->timestamp,
            'organisation_ids'         => $this->orgSuppliers()->pluck('organisation_id')->all(),
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::creating(
            function (Supplier $supplier) {
                $supplier->name = self::nameFromContact($supplier->company_name, $supplier->contact_name);
            }
        );

        static::updating(function (Supplier $supplier) {
            if ($supplier->isDirty('name')) {
                if (blank($supplier->name)) {
                    $supplier->name = self::nameFromContact($supplier->company_name, $supplier->contact_name);
                }

                return;
            }

            $hadNickname = $supplier->getOriginal('name') !== self::nameFromContact($supplier->getOriginal('company_name'), $supplier->getOriginal('contact_name'));
            if (!$hadNickname && $supplier->isDirty(['contact_name', 'company_name'])) {
                $supplier->name = self::nameFromContact($supplier->company_name, $supplier->contact_name);
            }
        });

        static::updated(function (Supplier $supplier) {
            if ($supplier->wasChanged(['name', 'company_name', 'contact_name'])) {
                SyncSupplierNameOnOrders::run($supplier);
            }
        });
    }

    public static function nameFromContact(?string $companyName, ?string $contactName): ?string
    {
        return $companyName == '' ? $contactName : $companyName;
    }

    public function nickname(): ?string
    {
        return $this->name !== self::nameFromContact($this->company_name, $this->contact_name) ? $this->name : null;
    }

    /**
     * The name the supplier knows itself by: the nickname is for our staff only, so anything the supplier reads uses this.
     */
    public function officialName(): string
    {
        return self::nameFromContact($this->company_name, $this->contact_name) ?: $this->name;
    }

    /**
     * What staff see: the official name, then the nickname in brackets. suppliers.full_name is generated by the database;
     * a supplier not read back since it was created has no value yet, so it is worked out here.
     */
    public function fullName(): Attribute
    {
        return Attribute::get(function (?string $value): ?string {
            if ($value !== null || $this->name === null) {
                return $value;
            }

            $officialName = $this->officialName();

            return strcasecmp(trim($this->name), trim($officialName)) === 0 ? $this->name : $officialName.' ('.$this->name.')';
        });
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('code')
            ->doNotGenerateSlugsOnUpdate()
            ->saveSlugsTo('slug');
    }

    public function generateTags(): array
    {
        return [
            'supply-chain'
        ];
    }

    protected array $auditInclude = [
        'code',
        'name',
        'email',
        'phone',
        'contact_name',
        'company_name',
        'identity_document_type',
        'identity_document_number',
        'peppol_id',
        'contact_website',
        'wechat',
        'whatsapp',
        'archived_at'
    ];

    public function stats(): HasOne
    {
        return $this->hasOne(SupplierStats::class);
    }

    public function declarations(): HasMany
    {
        return $this->hasMany(SupplierDeclaration::class);
    }

    public function supplierProducts(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }

    /**
     * Production plus delivery days, as set in the supplier settings; what its products take to reach us unless they or their family say otherwise.
     */
    public const string DEFAULT_LEAD_TIME_SQL = "nullif(coalesce(case when s.data->>'production_waiting_time' ~ '^[0-9]+$' then (s.data->>'production_waiting_time')::int end, 0) + coalesce(case when s.data->>'delivery_time' ~ '^[0-9]+$' then (s.data->>'delivery_time')::int end, 0), 0)";

    public function defaultLeadTimeDays(): ?int
    {
        $days = (int) Arr::get($this->data, 'production_waiting_time') + (int) Arr::get($this->data, 'delivery_time');

        return $days ?: null;
    }

    public function supplierStockFamilies(): HasMany
    {
        return $this->hasMany(SupplierStockFamily::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Who pays this supplier: its own route, else its agent's; null for a supplier without an agent.
     */
    public function paymentRoute(): ?AgentSupplierPaymentRouteEnum
    {
        return $this->supplier_payment_route ?? $this->agent?->supplier_payment_route;
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function relationshipContact(): BelongsTo
    {
        return $this->belongsTo(User::class, 'relationship_contact_user_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function stockDeliveries(): HasMany
    {
        return $this->hasMany(StockDelivery::class);
    }

    public function orgSuppliers(): HasMany
    {
        return $this->hasMany(OrgSupplier::class);
    }

    public function agentSupplierPurchaseOrder(): HasMany
    {
        return $this->hasMany(AgentSupplierPurchaseOrder::class);
    }

    public function timeSeries(): HasMany
    {
        return $this->hasMany(SupplierTimeSeries::class);
    }


}
