<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:26:20 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\Ordering;

use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Ordering\Order\OrderChargesEngineEnum;
use App\Enums\Ordering\Order\OrderHandingTypeEnum;
use App\Enums\Ordering\Order\OrderPayDetailedStatusEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderShippingEngineEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use Illuminate\Support\Arr;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Enums\Ordering\Order\OrderToBePaidByEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\OrderPaymentApiPoint;
use App\Models\Accounting\Payment;
use App\Models\Billables\ShippingZone;
use App\Models\Billables\Packaging;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\Comms\DispatchedEmail;
use App\Models\CRM\TrafficSource;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipper;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Platform;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Helpers\Address;
use App\Models\Helpers\Currency;
use App\Actions\Traits\WithLineTaxCategories;
use App\Models\Helpers\TaxCategory;
use App\Models\Reviews\OrderReviewStat;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasAddresses;
use App\Models\Traits\HasAttachments;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasSearch;
use App\Models\Traits\InCustomer;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use App\Audits\Transformer\OrderSubmitSummaryTransformer;
use App\Audits\Transformer\RelationTransformer;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property int $shop_id
 * @property int $customer_id
 * @property int|null $sales_channel_id
 * @property int|null $customer_client_id
 * @property string|null $reference
 * @property string|null $customer_reference Customers own order reference
 * @property OrderStateEnum $state
 * @property OrderStatusEnum $status
 * @property OrderHandingTypeEnum $handing_type
 * @property bool $handled_in_aurora
 * @property bool $customer_locked
 * @property bool $billing_locked
 * @property bool $delivery_locked
 * @property int|null $estimated_weight grams
 * @property int|null $weight actual weight, grams
 * @property array<array-key, mixed> $payment_data
 * @property int|null $billing_address_id
 * @property int|null $delivery_address_id
 * @property int|null $collection_address_id
 * @property int|null $billing_country_id
 * @property int|null $delivery_country_id
 * @property Carbon $date
 * @property Carbon|null $submitted_at
 * @property Carbon|null $production_reviewed_at
 * @property int|null $production_reviewed_by
 * @property Carbon|null $in_warehouse_at
 * @property Carbon|null $handling_at
 * @property Carbon|null $packed_at
 * @property Carbon|null $finalised_at
 * @property Carbon|null $dispatched_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $settled_at dispatched_at|cancelled_at
 * @property bool|null $is_handling_on_hold
 * @property bool|null $can_dispatch
 * @property string|null $customer_notes
 * @property string|null $public_notes
 * @property string|null $internal_notes
 * @property int $currency_id
 * @property numeric|null $grp_exchange
 * @property numeric|null $org_exchange
 * @property numeric $gross_amount Total asserts amount (excluding charges and shipping) before discounts
 * @property numeric $goods_amount
 * @property numeric $services_amount
 * @property numeric $charges_amount
 * @property numeric|null $shipping_amount
 * @property numeric|null $insurance_amount
 * @property numeric $net_amount
 * @property numeric|null $grp_net_amount
 * @property numeric|null $org_net_amount
 * @property int $tax_category_id
 * @property numeric $tax_amount
 * @property numeric $total_amount
 * @property numeric $payment_amount
 * @property array<array-key, mixed> $data
 * @property Carbon|null $fetched_at
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property string|null $source_id
 * @property bool $is_vip Indicate if an order is for a VIP customer
 * @property int|null $as_organisation_id Indicate if an order is for an organisation in this group
 * @property int|null $as_employee_id Indicate if an order is for an employee
 * @property int|null $platform_id
 * @property OrderPayStatusEnum|null $pay_status
 * @property Carbon|null $updated_by_customer_at
 * @property OrderShippingEngineEnum $shipping_engine
 * @property OrderChargesEngineEnum $charges_engine
 * @property int|null $customer_sales_channel_id
 * @property string|null $platform_order_id
 * @property \Illuminate\Support\Carbon|null $platform_order_created_at
 * @property string|null $ga_client_id
 * @property string|null $ga_session_id
 * @property \Illuminate\Support\Carbon|null $ga_purchase_sent_at
 * @property string|null $shipping_notes
 * @property string|null $traffic_sources
 * @property string|null $google_ads_click_id
 * @property string|null $google_ads_click_id_type
 * @property \Illuminate\Support\Carbon|null $google_ads_clicked_at
 * @property bool|null $google_ads_ad_user_data_consent
 * @property string|null $google_ads_campaign_ref
 * @property int|null $master_shop_id
 * @property OrderPayDetailedStatusEnum|null $pay_detailed_status
 * @property bool $is_premium_dispatch
 * @property bool|null $has_extra_packing
 * @property bool|null $has_gift_message
 * @property string|null $gift_message
 * @property array<array-key, mixed>|null $post_submit_modification_data
 * @property int|null $shipping_zone_schema_id
 * @property int|null $shipping_zone_id
 * @property OrderToBePaidByEnum|null $to_be_paid_by
 * @property bool|null $has_insurance
 * @property bool $is_re recargo de equivalencia
 * @property int $number_item_transactions Count of product item transactions in the order
 * @property array<array-key, mixed>|null $offer_meters
 * @property bool $is_shipping_tbc
 * @property numeric|null $shipping_tbc_amount
 * @property string|null $external_id
 * @property string|null $tracking_number for search purposes
 * @property array<array-key, mixed> $shipping_data for UI purposes
 * @property array<array-key, mixed> $categories_data
 * @property bool $with_replacement
 * @property array<array-key, mixed> $discretionary_offers_data
 * @property string|null $marketplace_id
 * @property numeric $commission_amount
 * @property numeric $profit_amount
 * @property numeric|null $margin
 * @property bool $is_shipping_by_external
 * @property Carbon|null $picked_at
 * @property string|null $packing_at
 * @property numeric $amount_off
 * @property string|null $handling_blocked_at
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $contact_name
 * @property string|null $company_name
 * @property int|null $offer_voucher_id
 * @property int|null $discounted_shipping_offer_id
 * @property bool $is_pastpay
 * @property bool $is_bypass_platform_update
 * @property string|null $private_warehouse_note
 * @property-read Collection<int, Address> $addresses
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $attachments
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Address|null $billingAddress
 * @property-read Address|null $collectionAddress
 * @property-read Currency $currency
 * @property-read \App\Models\CRM\Customer|null $customer
 * @property-read CustomerClient|null $customerClient
 * @property-read CustomerSalesChannel|null $customerSalesChannel
 * @property-read Address|null $deliveryAddress
 * @property-read Collection<int, DeliveryNote> $deliveryNotes
 * @property-read Collection<int, DispatchedEmail> $dispatchedEmails
 * @property-read Collection<int, Address> $fixedAddresses
 * @property-read Group|null $group
 * @property-read Collection<int, Invoice> $invoices
 * @property-read Collection<int, \App\Models\Ordering\Transaction> $itemTransactions
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read Collection<int, OrderPaymentApiPoint> $orderPaymentApiPoint
 * @property-read Organisation $organisation
 * @property-read Collection<int, Payment> $payments
 * @property-read Platform|null $platform
 * @property-read Collection<int, ReturnDeliveryNote> $returnedDeliveryNote
 * @property-read OrderReviewStat|null $reviewStats
 * @property-read \App\Models\Ordering\SalesChannel|null $salesChannel
 * @property-read ShippingZone|null $shippingZone
 * @property-read Shop|null $shop
 * @property-read \App\Models\Ordering\OrderStats|null $stats
 * @property-read TaxCategory $taxCategory
 * @property-read Collection<int, TrafficSource> $trafficSources
 * @property-read Collection<int, \App\Models\Ordering\Transaction> $transactions
 * @method static \Database\Factories\Ordering\OrderFactory factory($count = null, $state = [])
 * @method static Builder<static>|Order newModelQuery()
 * @method static Builder<static>|Order newQuery()
 * @method static Builder<static>|Order onlyTrashed()
 * @method static Builder<static>|Order query()
 * @method static Builder<static>|Order withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Order withoutTrashed()
 * @mixin Eloquent
 */
class Order extends Model implements HasMedia, Auditable
{
    use WithLineTaxCategories;
    use HasSlug;
    use SoftDeletes;
    use HasFactory;
    use InCustomer;
    use HasAddresses;
    use HasAttachments;
    use HasHistory;
    use HasSearch;
    /** @see Order::scopePaySettled() - the only statuses that owe nothing */
    public const PAY_SETTLED_STATUSES = [OrderPayStatusEnum::PAID, OrderPayStatusEnum::NO_NEED];

    public const EXPORT_PROOF_ATTACHMENT_SCOPE = 'export_proof';

    /** Northern Ireland is GB in our addresses; the Isle of Man is in the UK VAT area, Jersey and Guernsey are not */
    public const UK_VAT_AREA_COUNTRY_CODES = ['GB', 'IM'];

    protected $casts = [
        'handled_in_aurora'             => 'boolean',
        'data'                          => 'array',
        'payment_data'                  => 'array',
        'post_submit_modification_data' => 'array',
        'offer_meters'                  => 'array',
        'shipping_data'                 => 'array',
        'categories_data'               => 'array',
        'discretionary_offers_data'     => 'array',
        'insert_types'                  => 'array',
        'date'                          => 'datetime',
        'updated_by_customer_at'        => 'datetime',
        'submitted_at'                  => 'datetime',
        'production_reviewed_at'        => 'datetime',
        'in_warehouse_at'               => 'datetime',
        'at_gate_at'                    => 'datetime',
        'handling_at'                   => 'datetime',
        'picked_at'                     => 'datetime',
        'packed_at'                     => 'datetime',
        'finalised_at'                  => 'datetime',
        'dispatched_at'                 => 'datetime',
        'cancelled_at'                  => 'datetime',
        'platform_order_created_at'     => 'datetime',
        'ga_purchase_sent_at'           => 'datetime',
        'google_ads_clicked_at'         => 'datetime',
        'google_ads_ad_user_data_consent' => 'boolean',
        'settled_at'                    => 'datetime',
        'fetched_at'                    => 'datetime',
        'last_fetched_at'               => 'datetime',
        'grp_exchange'                  => 'decimal:10',
        'org_exchange'                  => 'decimal:10',
        'gross_amount'                  => 'decimal:2',
        'goods_amount'                  => 'decimal:2',
        'services_amount'               => 'decimal:2',
        'charges_amount'                => 'decimal:2',
        'shipping_amount'               => 'decimal:2',
        'is_shipper_locked'             => 'boolean',
        'insurance_amount'              => 'decimal:2',
        'packaging_amount'              => 'decimal:2',
        'leaflet_amount'                => 'decimal:2',
        'net_amount'                    => 'decimal:2',
        'grp_net_amount'                => 'decimal:2',
        'org_net_amount'                => 'decimal:2',
        'tax_amount'                    => 'decimal:2',
        'total_amount'                  => 'decimal:2',
        'payment_amount'                => 'decimal:2',
        'commission_amount'             => 'decimal:2',
        'state'                         => OrderStateEnum::class,
        'status'                        => OrderStatusEnum::class,
        'handing_type'                  => OrderHandingTypeEnum::class,
        'pay_status'                    => OrderPayStatusEnum::class,
        'pay_detailed_status'           => OrderPayDetailedStatusEnum::class,
        'shipping_engine'               => OrderShippingEngineEnum::class,
        'charges_engine'                => OrderChargesEngineEnum::class,
        'to_be_paid_by'                 => OrderToBePaidByEnum::class,
        'with_replacement'              => 'boolean',
        'is_shipping_by_external'       => 'boolean'
    ];

    protected $attributes = [
        'data'                          => '{}',
        'payment_data'                  => '{}',
        'post_submit_modification_data' => '{}',
        'offer_meters'                  => '{}',
        'shipping_data'                 => '{}',
        'categories_data'               => '{}',
        'discretionary_offers_data'     => '{}',
    ];

    protected $guarded = [];

    public function searchIndexShouldBeUpdated(): bool
    {
        return $this->wasRecentlyCreated
            || $this->wasChanged([
                'organisation_id',
                'shop_id',
                'customer_id',
                'state',
                'reference',
                'customer_reference',
                'email',
                'phone',
                'company_name',
                'contact_name',
                'date',
            ]);
    }

    public function toSearchableArray(): array
    {
        return [
            'id'                 => (string)$this->id,
            'organisation_id'    => $this->organisation_id,
            'shop_id'            => $this->shop_id,
            'customer_id'        => $this->customer_id,
            'state'              => $this->state->value,
            'reference'          => $this->reference,
            'customer_reference' => $this->customer_reference,
            'email'              => (string)$this->email,
            'phone'              => (string)$this->phone,
            'company_name'       => (string)$this->company_name,
            'contact_name'       => (string)$this->contact_name,
            'date'               => is_string($this->date) ? Carbon::parse($this->date)->timestamp : $this->date->timestamp,
        ];
    }

    public function generateTags(): array
    {
        return ['ordering'];
    }

    protected array $auditInclude = [
        // States & Statuses
        'state',
        'status',
        'pay_status',
        'pay_detailed_status',

        // Handling & Locks
        'handing_type',
        'is_handling_on_hold',
        'can_dispatch',
        'customer_locked',
        'billing_locked',
        'delivery_locked',

        // Timestamps
        'submitted_at',
        'in_warehouse_at',
        'at_gate_at',
        'handling_at',
        'picked_at',
        'packed_at',
        'finalised_at',
        'dispatched_at',
        'cancelled_at',
        'settled_at',
        'handling_blocked_at',

        // Shipping & Delivery
        'shipping_engine',
        'charges_engine',
        'to_be_paid_by',
        'is_premium_dispatch',
        'has_extra_packing',
        'has_insurance',
        'has_gift_message',
        'is_shipping_tbc',
        'is_shipping_by_external',
        'with_replacement',
        'collection_address_id',
        'delivery_address_id',
        'billing_address_id',
        'shipping_zone_id',

        // Notes
        'customer_notes',
        'gift_message',
        'public_notes',
        'internal_notes',
        'shipping_notes',
        'private_warehouse_note',

        // Totals & Quantities
        'number_item_transactions',
        'gross_amount',
        'net_amount',
        'total_amount',
        'tax_category_id',
        'weight',
    ];

    public function transformAudit(array $data): array
    {
        $data = RelationTransformer::execute(
            auditable: $this,
            data: $data,
            relationName: 'collection_address',
            relationModel: Address::class,
            attributes: ['address_line_1', 'address_line_2']
        );

        $data = RelationTransformer::execute(
            auditable: $this,
            data: $data,
            relationName: 'shipping_zone',
            relationModel: ShippingZone::class,
            attributes: ['name']
        );

        $data = OrderSubmitSummaryTransformer::execute($this, $data);

        return $data;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function giftMessagePdfName(): ?string
    {
        $caption = $this->attachments()->wherePivot('scope', 'GiftMessage')->first()?->pivot->caption;

        return $caption === 'Gift message' ? null : $caption;
    }

    public function isGiftMessageMissing(): bool
    {
        return $this->has_gift_message
            && !$this->gift_message
            && !$this->attachments()->wherePivot('scope', 'GiftMessage')->exists();
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('reference')
            ->doNotGenerateSlugsOnUpdate()
            ->saveSlugsTo('slug');
    }

    public function isPartnerOrder(): bool
    {
        return OrgPartner::where('customer_id', $this->customer_id)->exists();
    }

    public function customerClient(): BelongsTo
    {
        return $this->belongsTo(CustomerClient::class);
    }

    public function productionReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'production_reviewed_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function itemTransactions(): HasMany
    {
        return $this->hasMany(Transaction::class)->where('transactions.model_type', class_basename(Product::class));
    }

    public function deliveryNotes(): BelongsToMany
    {
        return $this->belongsToMany(DeliveryNote::class, 'delivery_note_order')->withTimestamps();
    }

    public function currentDeliveryNote(): ?DeliveryNote
    {
        return $this->deliveryNotes->sortBy([
            fn (DeliveryNote $a, DeliveryNote $b) => ($a->state === DeliveryNoteStateEnum::CANCELLED) <=> ($b->state === DeliveryNoteStateEnum::CANCELLED),
            fn (DeliveryNote $a, DeliveryNote $b) => $b->id <=> $a->id,
        ])->first();
    }

    /**
     * INI-484 C3. Cancelled notes go nowhere and are left out when the order has others, so an order whose home note
     * was cancelled for one shipped from another company's warehouse is undone with the right on that note alone.
     */
    public function canBeUndispatchedBy(User $user): bool
    {
        $deliveryNotes = $this->deliveryNotes->reject(fn (DeliveryNote $deliveryNote) => $deliveryNote->state === DeliveryNoteStateEnum::CANCELLED);
        if ($deliveryNotes->isEmpty()) {
            $deliveryNotes = $this->deliveryNotes;
        }
        if ($deliveryNotes->isEmpty()) {
            return $user->authTo("org-admin.$this->organisation_id");
        }

        return $deliveryNotes->every(fn (DeliveryNote $deliveryNote) => $deliveryNote->canBeUndispatchedBy($user));
    }

    public function payments(): MorphToMany
    {
        return $this->morphToMany(Payment::class, 'model', 'model_has_payments')->withTimestamps();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Set when this order is a pre-order held until its goods arrive (HELP-3432).
     */
    public function preOrder(): HasOne
    {
        return $this->hasOne(PreOrder::class);
    }

    /**
     * The invoice that bills this order: its own, or the in-stock order's when this paid pre-order
     * was invoiced together with it at its dispatch (HELP-4853).
     */
    public function billingInvoice(): ?Invoice
    {
        return $this->invoices()->where('type', InvoiceTypeEnum::INVOICE)->first() ?? $this->sharedBillingInvoice();
    }

    public function sharedBillingInvoice(): ?Invoice
    {
        $parentOrderId = $this->preOrder?->parent_order_id;
        if (!$parentOrderId) {
            return null;
        }

        return Invoice::where('type', InvoiceTypeEnum::INVOICE)
            ->where('order_id', $parentOrderId)
            ->whereHas('invoiceTransactions', fn (Builder $query) => $query->where('order_id', $this->id))
            ->first();
    }

    /**
     * The pre-order split off this order at submit, when the basket mixed in-stock and pre-order items.
     */
    public function splitPreOrder(): HasOne
    {
        return $this->hasOne(PreOrder::class, 'parent_order_id');
    }

    public function stats(): HasOne
    {
        return $this->hasOne(OrderStats::class);
    }

    public function fixedAddresses(): MorphToMany
    {
        return $this->morphToMany(Address::class, 'model', 'model_has_fixed_addresses')->withTimestamps();
    }

    /**
     * The one predicate for "this order has nowhere to send an invoice or a parcel to". A collection order
     * needs no delivery address; the Aurora placeholder "0" counts as nothing (HELP-3102). An address is
     * only missing when every line is blank: people type the street into the town field and that parcel
     * still arrives (HELP-3110).
     */
    public function isMissingARequiredAddress(): bool
    {
        return $this->missingRequiredAddress() !== null;
    }

    /** Which address stops the order, so staff are not sent looking at the one that is there (HELP-3102, HELP-3110) */
    public function missingRequiredAddress(): ?string
    {
        if (!$this->billingAddress?->hasAnyLine()) {
            return __('billing address');
        }

        if (!$this->collection_address_id && (!$this->deliveryAddress?->hasAnyLine() || !$this->deliveryAddress->country_code)) {
            return __('delivery address');
        }

        return null;
    }

    public function billingAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    /**
     * A collection order is handed over at the shop's premises, so its tax follows that address, not the customer's (HELP-3494).
     * A business taking the goods abroad is zero-rated only once the proof of export is attached to the order (HELP-4811)
     */
    public function taxableDeliveryAddress(): ?Address
    {
        return $this->isTaxedAtCollectionAddress() ? $this->shop->collectionAddress : $this->deliveryAddress;
    }

    public function isTaxedAtCollectionAddress(): bool
    {
        return $this->collection_address_id
            && $this->shop->collectionAddress
            && !($this->canBeZeroRatedWithExportProof() && $this->hasExportProof());
    }

    public function canBeZeroRatedWithExportProof(): bool
    {
        return $this->collection_address_id
            && $this->shop->collectionAddress
            && $this->customer?->taxNumber?->valid
            && $this->deliveryAddress?->country_id
            && $this->deliveryAddress->country_id != $this->shop->collectionAddress->country_id;
    }

    public function hasExportProof(): bool
    {
        return $this->attachments()->wherePivot('scope', self::EXPORT_PROOF_ATTACHMENT_SCOPE)->exists();
    }

    /**
     * Once invoiced (or closed) the tax was already charged to the customer, so it must not be recalculated on the order
     */
    public function canChangeTaxCategory(): bool
    {
        return !in_array($this->state, [OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED, OrderStateEnum::CANCELLED])
            && !$this->invoices()->exists()
            && !$this->sharedBillingInvoice();
    }

    /**
     * HELP-5342: accounts delete the invoice of a finalised or dispatched order to re-issue it with the right VAT
     * (e.g. after the customer moved the delivery to another country). Until it is re-issued, staff changes to its
     * addresses re-tax it, and the re-issued invoice follows them. Nothing automatic touches these orders.
     */
    public function awaitsReissuedInvoice(): bool
    {
        return in_array($this->state, [OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED])
            && $this->shop->type != ShopTypeEnum::EXTERNAL
            && !$this->invoices()->exists()
            && $this->invoices()->onlyTrashed()->exists()
            && !$this->sharedBillingInvoice();
    }

    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function collectionAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function addresses(): MorphToMany
    {
        return $this->morphToMany(Address::class, 'model', 'model_has_addresses')->withTimestamps();
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * The tax a marketplace (Faire, Wix) actually charged. When set it is the order's and its
     * invoice's tax, whatever Aiku's own per-line rates would add up to. A marketplace that also
     * records the net it taxed (Wix, which never updates an order after import) only gets its tax
     * on a document with that same net, so a short-picked invoice is taxed on what it bills.
     * Faire is read again later, so it records the goods it taxed instead: a document billing other
     * goods than those takes its share of Faire's tax on them (HELP-5363).
     */
    public function getMarketplaceTaxAmount(?float $netAmount = null, ?float $goodsNetAmount = null): ?float
    {
        $amount         = Arr::get($this->data, 'marketplace_tax_amount');
        $marketplaceNet = Arr::get($this->data, 'marketplace_net_amount');

        if (is_null($amount)) {
            return null;
        }

        if (!is_null($marketplaceNet) && (is_null($netAmount) || abs($netAmount - (float)$marketplaceNet) >= 0.005)) {
            return null;
        }

        return self::marketplaceTaxOn(
            (float)$amount,
            Arr::get($this->data, 'marketplace_goods_tax_amount'),
            Arr::get($this->data, 'marketplace_goods_net_amount'),
            $goodsNetAmount
        );
    }

    /**
     * A marketplace's tax on a document billing $documentGoodsNetAmount of goods, when the marketplace
     * charged $goodsTaxAmount on $goodsNetAmount of them: lines it still lists that we did not send are
     * not on our invoice, so its tax on the goods is taken in proportion and the rest (shipping) whole.
     */
    public static function marketplaceTaxOn(float $taxAmount, ?float $goodsTaxAmount, ?float $goodsNetAmount, ?float $documentGoodsNetAmount): float
    {
        if (is_null($goodsTaxAmount) || is_null($documentGoodsNetAmount) || $goodsNetAmount < 0.01 || abs($documentGoodsNetAmount - $goodsNetAmount) < 0.05) {
            return $taxAmount;
        }

        return round($taxAmount - $goodsTaxAmount + $goodsTaxAmount * max(0, $documentGoodsNetAmount) / $goodsNetAmount, 2);
    }

    /**
     * Imported from Orderchamp, which collects from the retailer and pays us its weekly settlement.
     */
    public function isFromOrderchamp(): bool
    {
        return Arr::has($this->data, 'orderchamp.number');
    }

    /**
     * Imported from Ankorstore, which collects from the retailer and pays us the order later.
     */
    public function isFromAnkorstore(): bool
    {
        return Arr::has($this->data, 'ankorstore.id');
    }

    /**
     * Imported from a Zentrada transaction: billed to a Zentrada account, delivered to the buyer named on the order.
     */
    public function isFromZentrada(): bool
    {
        return Arr::has($this->data, 'zentrada.transaction');
    }

    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    /**
     * @return array<int, array{tax_category_id: int, name: string, rate: float, net_amount: float, tax_amount: float}>
     */
    public function taxBreakdown(): array
    {
        return $this->breakdownMatchingHeader($this->getOrderTaxBreakdown($this), $this);
    }

    public function dispatchedEmails(): MorphToMany
    {
        return $this->morphToMany(DispatchedEmail::class, 'model', 'model_has_dispatched_emails')->withTimestamps();
    }

    public function salesChannel(): BelongsTo
    {
        return $this->belongsTo(SalesChannel::class);
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    public function customerSalesChannel(): BelongsTo
    {
        return $this->belongsTo(CustomerSalesChannel::class);
    }

    public function orderPaymentApiPoint(): HasMany
    {
        return $this->hasMany(OrderPaymentApiPoint::class);
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }

    public function packagingTransaction(): HasOne
    {
        return $this->hasOne(Transaction::class)->where('model_type', 'Packaging');
    }

    public function packaging(): BelongsTo
    {
        return $this->belongsTo(Packaging::class);
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(Shipper::class);
    }

    public function returnedDeliveryNote(): HasMany
    {
        return $this->hasMany(ReturnDeliveryNote::class);
    }

    public function reviewStats(): HasOne
    {
        return $this->hasOne(OrderReviewStat::class);
    }

    public function canBeReviewed(): bool
    {
        $hoursAfterDispatched = (int) Arr::get($this->shop->settings, 'reviews.data.hours_after_dispatched', 24);

        return Arr::get($this->shop->settings, 'reviews.enabled', false)
            && $this->state === OrderStateEnum::DISPATCHED
            && $this->dispatched_at?->lte(now()->subHours($hoursAfterDispatched));
    }

    /**
     * The link in the review reminder is the customer's only key to review this order without
     * signing in, so the stars in the email can open the review page directly (HELP-4098).
     */
    public function reviewToken(): string
    {
        return hash_hmac('sha256', 'order-review:'.$this->id, (string) config('app.key'));
    }

    /**
     * @param  array{product?: int, rating?: int}  $preselect
     */
    public function reviewUrl(array $preselect = []): ?string
    {
        $domain = $this->shop->website?->domain;

        if (!$domain) {
            return null;
        }

        $url = 'https://'.$domain.'/review/'.$this->id.'/'.$this->reviewToken();

        return $preselect ? $url.'?'.http_build_query($preselect) : $url;
    }

    /**
     * The two halves of a submitted order's payment state, and the only definition of them: the
     * backlog splits submitted orders between these two and staff work from that split alone, so
     * an order that fell between them was invisible (HELP-3116).
     *
     * Settled is the closed list, because there are only two ways an order needs no money taken.
     * Not settled is its complement rather than a list of its own, so a status nobody has thought
     * of yet - a new enum case, or the null of a status never computed - is chased by default
     * instead of disappearing. Money owed is the safe side to be wrong on.
     */
    /**
     * Placed on a platform without the customer watching, so nobody was at a checkout to see a
     * payment fail. These get the on-hold notice instead of a confirmation when unpaid (HELP-3116).
     */
    public function isDeclinedPlatformRequest(): bool
    {
        return $this->state === OrderStateEnum::CANCELLED && filled(Arr::get($this->data, 'declined_reason'));
    }

    public function isPlacedOnAChannel(): bool
    {
        return $this->shop->type === ShopTypeEnum::DROPSHIPPING
            && $this->platform !== null
            && $this->platform->type !== PlatformTypeEnum::MANUAL;
    }

    public function isDropshipping(): bool
    {
        return $this->customer_sales_channel_id !== null;
    }

    /**
     * Bank fees absorbed when a customer's transfer arrived short (HELP-4642): settled on the order but never received,
     * so never credited back or moved to another order.
     *
     * @return Collection<int, Payment>
     */
    public function absorbedBankFeePayments(): Collection
    {
        return $this->payments()
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->whereHas('paymentAccount', fn ($query) => $query->where('type', PaymentAccountTypeEnum::BANK_FEE))
            ->get();
    }

    public function absorbedBankFees(): float
    {
        return round((float)$this->absorbedBankFeePayments()->sum('amount'), 2);
    }

    /**
     * PastPay only reserves the amount when the order is placed and charges nothing until the invoice (PRE-236).
     *
     * @return Collection<int, Payment>
     */
    public function pastpayReservationPayments(): Collection
    {
        return $this->payments()
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->whereHas('paymentAccount', fn ($query) => $query->where('type', PaymentAccountTypeEnum::PASTPAY))
            ->get();
    }

    /**
     * PastPay reserves the amount of the order as placed and bills only the invoice, so what was reserved over it was
     * never paid by anybody and cannot be given back. Money owed on a credit note is real: PastPay billed it.
     */
    public function unusedPastpayReservation(?float $billedAmount = null): float
    {
        $reserved = (float)$this->pastpayReservationPayments()->where('type', PaymentTypeEnum::PAYMENT)->sum('amount');
        if ($reserved <= 0) {
            return 0;
        }

        $invoices       = $this->invoices()->where('type', InvoiceTypeEnum::INVOICE)->where('in_process', false)->get();
        $billedAmount ??= (float)($invoices->isNotEmpty() ? $invoices->sum('total_amount') : $this->total_amount);

        $paid = (float)$this->payments()
            ->where('payments.type', PaymentTypeEnum::PAYMENT)
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->sum('payments.amount') - $this->absorbedBankFees();

        return round(max(0, min($reserved, $paid - $billedAmount)), 2);
    }

    /** A deleted invoice had already gone to PastPay, which collects it from the customer whatever happens to it here */
    public function isPastpayAlreadyInvoiced(): bool
    {
        return $this->invoices()->withTrashed()->where('is_pastpay', true)->where('in_process', false)->exists()
            && $this->pastpayReservationPayments()->isNotEmpty();
    }

    public function hasMoneyToGiveBackOnCancel(): bool
    {
        return round((float)$this->payment_amount - (float)$this->pastpayReservationPayments()->sum('amount'), 2) > 0;
    }

    public function amountStillToPay(): float
    {
        $refunded = $this->invoices()->where('type', InvoiceTypeEnum::REFUND)->where('in_process', false)->sum('total_amount');

        return round($this->total_amount + $refunded - $this->payment_amount, 2);
    }

    public function scopePaySettled(Builder $query): Builder
    {
        return $query->whereIn('orders.pay_status', self::PAY_SETTLED_STATUSES);
    }

    /**
     * Zero-rated orders of a UK organisation that left for an address outside the UK without a shipment of ours,
     * so the customer's own courier took them: HMRC zero-rates them only with a proof of export (INI-726).
     * Orders imported from Aurora carry no shipments and our own group companies move goods on our pallets, so both are left out
     */
    public function scopeExportedWithoutOurShipment(Builder $query): Builder
    {
        return $query
            ->where('orders.state', OrderStateEnum::DISPATCHED)
            ->whereNull('orders.source_id')
            ->whereIn('orders.organisation_id', Organisation::whereHas('country', fn (Builder $country) => $country->where('code', 'GB'))->select('id'))
            ->whereIn('orders.tax_category_id', TaxCategory::where('rate', 0)->select('id'))
            ->whereIn('orders.delivery_address_id', Address::whereNotIn('country_code', self::UK_VAT_AREA_COUNTRY_CODES)->select('id'))
            ->whereNotIn('orders.customer_id', OrgPartner::whereNotNull('customer_id')->select('customer_id'))
            ->whereNotExists(
                fn ($shipments) => $shipments->selectRaw('1')
                    ->from('delivery_note_order')
                    ->join('model_has_shipments', fn ($join) => $join->on('model_has_shipments.model_id', 'delivery_note_order.delivery_note_id')->where('model_has_shipments.model_type', 'DeliveryNote'))
                    ->join('shipments', 'shipments.id', 'model_has_shipments.shipment_id')
                    ->whereNull('shipments.deleted_at')
                    ->whereColumn('delivery_note_order.order_id', 'orders.id')
            );
    }

    public function scopePayNotSettled(Builder $query): Builder
    {
        return $query->where(
            fn (Builder $query) => $query
                ->whereNotIn('orders.pay_status', self::PAY_SETTLED_STATUSES)
                ->orWhereNull('orders.pay_status')
        );
    }

    public function trafficSources(): MorphToMany
    {
        return $this->morphToMany(TrafficSource::class, 'model', 'model_has_traffic_sources')
            ->withPivot(['share', 'traffic_source_campaign_id', 'attribution_model', 'first_touch_at', 'last_touch_at'])
            ->withTimestamps();
    }


    public function isLockedInAurora(): bool
    {
        return $this->handled_in_aurora && !in_array($this->state, [OrderStateEnum::DISPATCHED, OrderStateEnum::CANCELLED]);
    }
}
