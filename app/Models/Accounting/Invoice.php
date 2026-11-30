<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 25 Mar 2023 01:37:07 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\Accounting;

use App\Enums\Accounting\Invoice\InvoicePayDetailedStatusEnum;
use App\Enums\Accounting\Invoice\InvoicePayStatusEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Fulfilment\RecurringBill;
use App\Models\Helpers\Address;
use App\Models\Helpers\Currency;
use App\Models\Helpers\Feedback;
use App\Models\Helpers\TaxCategory;
use App\Models\Helpers\TaxNumber;
use App\Models\Ordering\Order;
use App\Models\Ordering\SalesChannel;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Actions\Traits\WithLineTaxCategories;
use App\Models\Traits\HasAttachments;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InCustomer;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use App\Models\Traits\HasSearch;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property string $reference
 * @property int $shop_id
 * @property int $customer_id
 * @property int|null $customer_client_id
 * @property int|null $order_id
 * @property int|null $recurring_bill_id
 * @property int|null $address_id
 * @property int|null $billing_country_id
 * @property int|null $sales_channel_id
 * @property InvoiceTypeEnum $type
 * @property int $currency_id
 * @property numeric|null $grp_exchange
 * @property numeric|null $org_exchange
 * @property numeric $gross_amount Total asserts amount (excluding charges and shipping) before discounts
 * @property numeric $goods_amount
 * @property numeric $services_amount
 * @property numeric $rental_amount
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
 * @property Carbon|null $date
 * @property Carbon|null $tax_liability_at
 * @property Carbon|null $paid_at
 * @property array<array-key, mixed> $payment_data
 * @property array<array-key, mixed> $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $fetched_at
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $deleted_at
 * @property string|null $source_id
 * @property InvoicePayStatusEnum|null $pay_status
 * @property bool $in_process Used for refunds only
 * @property int|null $original_invoice_id For refunds link to original invoice
 * @property string|null $footer
 * @property int|null $invoice_category_id
 * @property bool $is_vip Indicate if invoice is for a VIP customer
 * @property int|null $as_organisation_id Indicate if invoice is for an organisation in this group
 * @property int|null $as_employee_id Indicate if invoice is for an employee
 * @property string|null $deleted_note
 * @property int|null $deleted_by
 * @property bool $deleted_from_deleted_invoice_fetch This is used to prevent the invoice from being fetched and updated again in FetchAuroraDeletedInvoices
 * @property int|null $external_invoicer_id
 * @property string|null $uuid
 * @property string|null $customer_name
 * @property string|null $customer_contact_name
 * @property string|null $tax_number
 * @property bool|null $tax_number_status
 * @property bool|null $tax_number_valid
 * @property string|null $identity_document_type
 * @property string|null $identity_document_number
 * @property int|null $platform_id
 * @property int|null $customer_sales_channel_id
 * @property int|null $delivery_address_id
 * @property int|null $delivery_country_id
 * @property string|null $ulid
 * @property int|null $master_shop_id
 * @property InvoicePayDetailedStatusEnum|null $pay_detailed_status
 * @property numeric $effective_total effective total to pay
 * @property bool $is_cash_on_delivery
 * @property int|null $shipping_zone_schema_id
 * @property int|null $shipping_zone_id
 * @property string|null $source_invoice_category_id
 * @property bool|null $has_insurance
 * @property bool $is_re recargo de equivalencia
 * @property string|null $external_id
 * @property bool $is_tax_only
 * @property numeric $commission_amount
 * @property numeric $profit_amount
 * @property numeric|null $margin
 * @property numeric $amount_off
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $identity_document_number_alt
 * @property bool $is_pastpay
 * @property string|null $fiscal_name
 * @property-read Address|null $address
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $attachments
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Address|null $billingAddress
 * @property-read Currency $currency
 * @property-read Customer|null $customer
 * @property-read CustomerClient|null $customerClient
 * @property-read Address|null $deliveryAddress
 * @property-read Collection<int, Feedback> $feedbacks
 * @property-read Collection<int, Address> $fixedAddresses
 * @property-read Group|null $group
 * @property-read \App\Models\Accounting\InvoiceCategory|null $invoiceCategory
 * @property-read Collection<int, \App\Models\Accounting\InvoiceTransaction> $invoiceTransactions
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read Order|null $order
 * @property-read Collection<int, Order> $orders
 * @property-read Organisation $organisation
 * @property-read Invoice|null $originalInvoice
 * @property-read Collection<int, \App\Models\Accounting\Payment> $payments
 * @property-read RecurringBill|null $recurringBill
 * @property-read Collection<int, Invoice> $refunds
 * @property-read SalesChannel|null $salesChannel
 * @property-read Shop|null $shop
 * @property-read \App\Models\Accounting\InvoiceStats|null $stats
 * @property-read TaxCategory $taxCategory
 * @property-read TaxNumber|null $taxNumber
 * @method static \Database\Factories\Accounting\InvoiceFactory factory($count = null, $state = [])
 * @method static Builder<static>|Invoice newModelQuery()
 * @method static Builder<static>|Invoice newQuery()
 * @method static Builder<static>|Invoice onlyTrashed()
 * @method static Builder<static>|Invoice query()
 * @method static Builder<static>|Invoice withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Invoice withoutTrashed()
 * @mixin Eloquent
 */
class Invoice extends Model implements Auditable, HasMedia
{
    use WithLineTaxCategories;
    use SoftDeletes;
    use HasSlug;
    use HasFactory;
    use InCustomer;
    use HasHistory;
    use HasSearch;
    use HasAttachments;

    protected $casts = [
        'type'                => InvoiceTypeEnum::class,
        'pay_status'          => InvoicePayStatusEnum::class,
        'pay_detailed_status' => InvoicePayDetailedStatusEnum::class,
        'data'                => 'array',
        'payment_data'        => 'array',
        'date'                => 'datetime',
        'paid_at'             => 'datetime',
        'tax_liability_at'    => 'datetime',
        'fetched_at'          => 'datetime',
        'last_fetched_at'     => 'datetime',
        'grp_exchange'        => 'decimal:10',
        'org_exchange'        => 'decimal:10',
        'commission_amount'   => 'decimal:2',
        'tax_number_status'   => 'boolean',
    ];

    protected $attributes = [
        'data'         => '{}',
        'payment_data' => '{}',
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
                'customer_name',
                'fiscal_name',
                'customer_contact_name',
                'email',
                'phone',
                'date',
            ]);
    }

    public function toSearchableArray(): array
    {
        return [
            'id'                    => (string)$this->id,
            'organisation_id'       => $this->organisation_id,
            'shop_id'               => $this->shop_id,
            'customer_id'           => $this->customer_id,
            'type'                  => $this->type->value,
            'reference'             => $this->reference,
            'customer_name'         => (string)$this->customer_name,
            'fiscal_name'          => (string)$this->fiscal_name,
            'customer_contact_name' => (string)$this->customer_contact_name,
            'email'                 => (string)$this->email,
            'phone'                 => (string)$this->phone,
            'date'                  => is_string($this->date) ? Carbon::parse($this->date)->timestamp : $this->date->timestamp,
        ];
    }

    public function generateTags(): array
    {
        return ['accounting'];
    }

    protected array $auditInclude = [
        'reference',
        'type',
        'fiscal_name',
        'state',
        'status',
        'email',
        'phone',
        'commission_amount',
        'date',
        'total_amount',
        'net_amount',
        'tax_amount',
        'gross_amount',
        'pay_status',
        'address_id',
        'billing_country_id',
        'original_invoice_id',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('reference')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class);
    }

    /**
     * Relation to the main order, usually the only one, used no avoid looping over orders
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function invoiceTransactions(): HasMany
    {
        return $this->hasMany(InvoiceTransaction::class);
    }


    public function stats(): HasOne
    {
        return $this->hasOne(InvoiceStats::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function billingAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'address_id');
    }

    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'delivery_address_id');
    }

    public function fixedAddresses(): MorphToMany
    {
        return $this->morphToMany(Address::class, 'model', 'model_has_fixed_addresses')->withTimestamps();
    }

    public function payments(): MorphToMany
    {
        return $this->morphToMany(Payment::class, 'model', 'model_has_payments')->withTimestamps();
    }

    public function recurringBill(): BelongsTo
    {
        return $this->belongsTo(RecurringBill::class);
    }

    public function feedbacks(): MorphMany
    {
        return $this->morphMany(Feedback::class, 'origin');
    }

    public function salesChannel(): BelongsTo
    {
        return $this->belongsTo(SalesChannel::class);
    }

    /**
     * Get the original invoice that this invoice is related to (for refunds).
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * @noinspection PhpUnused
     */
    /**
     * The language saved when the invoice was issued (INI-582), otherwise the shop's.
     */
    public function documentLocale(): string
    {
        return Arr::get($this->data ?? [], 'language') ?? $this->shop->language->code;
    }

    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'original_invoice_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Invoice::class, 'original_invoice_id');
    }

    public function eInvoiceTransmissions(): HasMany
    {
        return $this->hasMany(InvoiceEInvoiceTransmission::class);
    }

    public function invoiceCategory(): BelongsTo
    {
        return $this->belongsTo(InvoiceCategory::class);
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
        return $this->breakdownMatchingHeader($this->getInvoiceTaxBreakdown($this), $this);
    }

    public function customerClient(): BelongsTo
    {
        return $this->belongsTo(CustomerClient::class);
    }

    public function taxNumber(): MorphOne
    {
        return $this->morphOne(TaxNumber::class, 'owner');
    }
}
