<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Fri, 26 Aug 2022 01:29:30 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia F
 */

namespace App\Models\Catalogue;

use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Dispatching\CrossDispatch\ResolveCrossDispatch;
use App\Actions\Catalogue\Shop\Traits\WithAnkorstoreApi;
use App\Actions\Catalogue\Shop\Traits\WithFaireApi;
use App\Actions\Catalogue\Shop\Traits\WithOrderchampApi;
use App\Actions\Catalogue\Shop\Traits\WithReviewIOApi;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Enums\Catalogue\Packaging\PackagingStateEnum;
use App\Enums\Catalogue\Review\ReviewContextEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\CrossDispatch\WarehouseRouterRuleEnum;
use App\Models\Web\SeoSite;
use Illuminate\Support\Arr;
use App\Models\Accounting\CreditTransaction;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\OrgPaymentServiceProvider;
use App\Models\Accounting\OrgPaymentServiceProviderShop;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PaymentAccount;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Accounting\TopUp;
use App\Models\Analytics\AikuSection;
use App\Models\Billables\Charge;
use App\Models\Billables\Leaflet;
use App\Models\Billables\Packaging;
use App\Models\Billables\Rental;
use App\Models\Billables\Service;
use App\Models\Billables\ShippingZone;
use App\Models\Billables\ShippingZoneSchema;
use App\Models\Comms\BackInStockReminder;
use App\Models\Comms\EmailTemplate;
use App\Models\Comms\ChatEmailRecipient;
use App\Models\Comms\Mailshot;
use App\Models\Comms\Outbox;
use App\Models\Comms\SenderEmail;
use App\Models\Comms\TestEmailRecipient;
use App\Models\Comms\WhatsappCampaign;
use App\Models\Comms\WhatsappOutbox;
use App\Models\CRM\Customer;
use App\Models\CRM\CustomerEmailTemplate;
use App\Models\CRM\Appointment;
use App\Models\CRM\AppointmentBlock;
use App\Models\CRM\AppointmentType;
use App\Models\CRM\Poll;
use App\Models\CRM\Prospect;
use App\Models\CRM\SocialMediaAccount;
use App\Models\CRM\TrafficSource;
use App\Models\CRM\WebUser;
use App\Models\Discounts\Offer;
use App\Models\Discounts\OfferCampaign;
use App\Models\Discounts\OfferAllowance;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Packing;
use App\Models\Dispatching\Picking;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Dropshipping\WixUser;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\Portfolio;
use App\Models\Fulfilment\Fulfilment;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Helpers\Address;
use App\Models\Helpers\Brand;
use App\Models\Helpers\Country;
use App\Models\Helpers\Currency;
use App\Models\Helpers\CurrencyExchange;
use App\Models\Helpers\InvoiceTransactionHasFeedback;
use App\Models\Helpers\Language;
use App\Models\Helpers\Query;
use App\Models\Helpers\SerialReference;
use App\Models\Helpers\Tag;
use App\Models\Helpers\TaxNumber;
use App\Models\Helpers\Timezone;
use App\Models\Helpers\Upload;
use App\Models\Masters\MasterShop;
use App\Models\Ordering\Adjustment;
use App\Models\Ordering\CheckoutAbandonment;
use App\Models\Ordering\Order;
use App\Models\Ordering\Purge;
use App\Models\Ordering\ShippingCountry;
use App\Models\Procurement\OrgPartner;
use App\Models\Ordering\Transaction;
use App\Models\Reviews\Review;
use App\Models\Reviews\ShopReviewStat;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\Role;
use App\Models\Traits\HasAddress;
use App\Models\Traits\HasAddresses;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasImage;
use App\Models\Traits\InOrganisation;
use App\Models\Web\Redirect;
use App\Models\Web\SeoAiPrompt;
use App\Models\Web\SeoCompetitor;
use App\Models\Web\SeoContentBrief;
use App\Models\Web\SeoKeywordTag;
use App\Models\Web\SeoTrackedKeyword;
use App\Models\Web\Website;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as LaravelCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use App\Models\Ordering\SalesChannel;
use App\Models\HumanResources\WorkSchedule;

/**
 * App\Models\Catalogue\Shop
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int|null $master_shop_id
 * @property string $slug
 * @property string $code
 * @property string $name
 * @property string|null $short_name
 * @property string|null $company_name
 * @property string|null $contact_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $identity_document_type
 * @property string|null $identity_document_number
 * @property int|null $address_id
 * @property array<array-key, mixed> $location
 * @property int|null $collection_address_id
 * @property ShopStateEnum $state
 * @property ShopTypeEnum $type
 * @property string|null $open_at
 * @property string|null $closed_at
 * @property int $country_id
 * @property int $language_id
 * @property int $currency_id
 * @property int $timezone_id
 * @property int|null $image_id
 * @property int|null $shipping_zone_schema_id
 * @property int|null $discount_shipping_zone_schema_id
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property int|null $sender_email_id
 * @property int|null $prospects_sender_email_id
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $delete_comment
 * @property string|null $source_id
 * @property string|null $invoice_footer
 * @property string|null $zero_tax_invoice_footer
 * @property string|null $colour
 * @property bool $registration_needs_approval
 * @property array<array-key, mixed>|null $extra_languages
 * @property bool $is_aiku
 * @property array<array-key, mixed>|null $forbidden_dispatch_countries
 * @property bool $is_migrating_to_aiku
 * @property array<array-key, mixed>|null $offers_data
 * @property ShopEngineEnum $engine
 * @property array<array-key, mixed> $opening_hours
 * @property string|null $last_external_shop_products_fetched_at
 * @property bool $external_shop_platform_status
 * @property string|null $external_shop_connection_failed_at
 * @property string|null $external_shop_connection_error
 * @property int|null $migration_pivot
 * @property numeric|null $product_price_currency_exchange
 * @property int|null $seeder_shop_id
 * @property string|null $proforma_footer
 * @property \Illuminate\Support\Carbon|null $migrated_to_aiku_on
 * @property array<array-key, mixed> $banned_country_regions
 * @property bool $send_chat_ai_suggestions
 * @property-read \App\Models\Catalogue\ShopAccountingStats|null $accountingStats
 * @property-read Address|null $address
 * @property-read LaravelCollection<int, Address> $addresses
 * @property-read LaravelCollection<int, Adjustment> $adjustments
 * @property-read LaravelCollection<int, AikuSection> $aikuScopedSections
 * @property-read LaravelCollection<int, \App\Models\Catalogue\Asset> $assets
 * @property-read LaravelCollection<int, \App\Models\Helpers\Audit> $audits
 * @property-read LaravelCollection<int, BackInStockReminder> $backInStockReminders
 * @property-read LaravelCollection<int, Brand> $brands
 * @property-read LaravelCollection<int, Charge> $charges
 * @property-read LaravelCollection<int, ChatEmailRecipient> $chatEmailRecipients
 * @property-read LaravelCollection<int, CheckoutAbandonment> $checkoutAbandonments
 * @property-read LaravelCollection<int, CustomerClient> $clients
 * @property-read Address|null $collectionAddress
 * @property-read LaravelCollection<int, \App\Models\Catalogue\Collection> $collections
 * @property-read \App\Models\Catalogue\ShopCommsStats|null $commsStats
 * @property-read Country|null $country
 * @property-read LaravelCollection<int, CreditTransaction> $creditTransactions
 * @property-read \App\Models\Catalogue\ShopCRMStats|null $crmStats
 * @property-read Currency $currency
 * @property-read ShippingZoneSchema|null $currentShippingZoneSchema
 * @property-read LaravelCollection<int, Customer> $customers
 * @property-read LaravelCollection<int, DeliveryNote> $deliveryNotes
 * @property-read ShippingZoneSchema|null $discountShippingZoneSchema
 * @property-read \App\Models\Catalogue\ShopDiscountsStats|null $discountsStats
 * @property-read \App\Models\Catalogue\ShopDropshippingStat|null $dropshippingStats
 * @property-read LaravelCollection<int, EmailTemplate> $emailTemplates
 * @property-read LaravelCollection<int, InvoiceTransactionHasFeedback> $feedbackBridges
 * @property-read Fulfilment|null $fulfilment
 * @property-read Group|null $group
 * @property-read \App\Models\Helpers\Media|null $image
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $images
 * @property-read LaravelCollection<int, Invoice> $invoices
 * @property-read Language $language
 * @property-read LaravelCollection<int, Mailshot> $mailshots
 * @property-read MasterShop|null $masterShop
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read LaravelCollection<int, OfferAllowance> $offerAllowances
 * @property-read LaravelCollection<int, OfferCampaign> $offerCampaigns
 * @property-read LaravelCollection<int, Offer> $offers
 * @property-read \App\Models\Catalogue\ShopOrderHandlingStats|null $orderHandlingStats
 * @property-read \App\Models\Catalogue\ShopOrderingStats|null $orderingStats
 * @property-read LaravelCollection<int, Order> $orders
 * @property-read OrgPaymentServiceProviderShop|null $pivot
 * @property-read LaravelCollection<int, OrgPaymentServiceProvider> $orgPaymentServiceProviders
 * @property-read Organisation $organisation
 * @property-read LaravelCollection<int, Outbox> $outboxes
 * @property-read LaravelCollection<int, WhatsappOutbox> $whatsappOutboxes
 * @property-read LaravelCollection<int, Packing> $packings
 * @property-read LaravelCollection<int, PaymentAccountShop> $paymentAccountShops
 * @property-read LaravelCollection<int, Payment> $payments
 * @property-read LaravelCollection<int, Picking> $pickings
 * @property-read LaravelCollection<int, \App\Models\Catalogue\ShopPlatformStats> $platformStats
 * @property-read LaravelCollection<int, Poll> $polls
 * @property-read LaravelCollection<int, Portfolio> $portfolios
 * @property-read LaravelCollection<int, \App\Models\Catalogue\ProductCategory> $productCategories
 * @property-read LaravelCollection<int, \App\Models\Catalogue\Product> $products
 * @property-read LaravelCollection<int, \App\Models\Catalogue\Product> $productsInStock
 * @property-read LaravelCollection<int, Prospect> $prospects
 * @property-read LaravelCollection<int, Purge> $purges
 * @property-read LaravelCollection<int, Query> $queries
 * @property-read LaravelCollection<int, Redirect> $redirects
 * @property-read LaravelCollection<int, Rental> $rentals
 * @property-read LaravelCollection<int, ReturnDeliveryNote> $returnDeliveryNotes
 * @property-read ShopReviewStat|null $reviewStats
 * @property-read LaravelCollection<int, Review> $reviews
 * @property-read LaravelCollection<int, Role> $roles
 * @property-read LaravelCollection<int, SalesChannel> $salesChannels
 * @property-read Shop|null $seederShop
 * @property-read SenderEmail|null $senderEmail
 * @property-read \App\Models\Helpers\Media|null $seoImage
 * @property-read LaravelCollection<int, SerialReference> $serialReferences
 * @property-read LaravelCollection<int, Service> $services
 * @property-read LaravelCollection<int, ShippingCountry> $shippingCountries
 * @property-read LaravelCollection<int, ShippingZoneSchema> $shippingZoneSchemas
 * @property-read LaravelCollection<int, ShippingZone> $shippingZones
 * @property-read LaravelCollection<int, \App\Models\Catalogue\Collection> $shopCollections
 * @property-read \App\Models\Catalogue\ShopStats|null $stats
 * @property-read LaravelCollection<int, Tag> $tags
 * @property-read TaxNumber|null $taxNumber
 * @property-read LaravelCollection<int, TestEmailRecipient> $testEmailRecipients
 * @property-read LaravelCollection<int, \App\Models\Catalogue\ShopTimeSeries> $timeSeries
 * @property-read Timezone $timezone
 * @property-read LaravelCollection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read LaravelCollection<int, TopUp> $topUps
 * @property-read LaravelCollection<int, TrafficSource> $trafficSources
 * @property-read LaravelCollection<int, Transaction> $transactions
 * @property-read LaravelCollection<int, Upload> $uploads
 * @property-read LaravelCollection<int, WebUser> $webUsers
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoAiPrompt> $seoAiPrompts
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoCompetitor> $seoCompetitors
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoContentBrief> $seoContentBriefs
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoTrackedKeyword> $seoTrackedKeywords
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoKeywordTag> $seoKeywordTags
 * @property-read Website|null $website
 * @property-read LaravelCollection<int, WorkSchedule> $workSchedules
 * @method static \Database\Factories\Catalogue\ShopFactory factory($count = null, $state = [])
 * @method static Builder<static>|Shop newModelQuery()
 * @method static Builder<static>|Shop newQuery()
 * @method static Builder<static>|Shop onlyTrashed()
 * @method static Builder<static>|Shop query()
 * @method static Builder<static>|Shop withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Shop withoutTrashed()
 * @mixin Eloquent
 */
class Shop extends Model implements HasMedia, Auditable
{
    use HasAddress;
    use HasAddresses;
    use SoftDeletes;
    use HasSlug;
    use HasFactory;
    use InOrganisation;
    use HasHistory;
    use HasImage;
    use WithAnkorstoreApi;
    use WithFaireApi;
    use WithOrderchampApi;
    use WithReviewIOApi;
    use HasApiTokens;

    protected $casts = [
        'data'                         => 'array',
        'settings'                     => 'array',
        'location'                     => 'array',
        'extra_languages'              => 'array',
        'forbidden_dispatch_countries' => 'array',
        'banned_country_regions'       => 'array',
        'type'                         => ShopTypeEnum::class,
        'state'                        => ShopStateEnum::class,
        'engine'                       => ShopEngineEnum::class,
        'fetched_at'                   => 'datetime',
        'last_fetched_at'              => 'datetime',
        'migrated_to_aiku_on'          => 'date',
        'offers_data'                  => 'array',
        'opening_hours'                => 'array'
    ];

    protected $attributes = [
        'data'                         => '{}',
        'settings'                     => '{}',
        'location'                     => '{}',
        'extra_languages'              => '{}',
        'forbidden_dispatch_countries' => '{}',
        'banned_country_regions'       => '{}',
        'offers_data'                  => '{}',
        'opening_hours'                => '{}',
    ];

    protected $guarded = [];

    protected $hidden = ['settings'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function generateTags(): array
    {
        return [
            'catalogue'
        ];
    }

    protected array $auditInclude = [
        'code',
        'name',
        'email',
        'phone',
        'state',
        'country_id',
        'currency_id',
        'language_id',
        'timezone_id',
        'company_name',
        'contact_name',
        'identity_document_number'
    ];

    protected static function booted()
    {
        static::creating(function ($shop) {
            if ($shop->type === ShopTypeEnum::EXTERNAL) {
                $shop->external_shop_platform_status = true;
            }
        });
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('code')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate()
            ->slugsShouldBeNoLongerThan(664);
    }

    public function bannedBillingCountries(): array
    {
        return array_filter($this->banned_country_regions, fn ($item) => $item['billing']);
    }

    public function bannedDeliveryCountries(): array
    {
        return array_filter($this->banned_country_regions, fn ($item) => $item['delivery']);
    }

    public function bannedIPCountries(): array
    {
        return array_filter($this->banned_country_regions, fn ($item) => $item['ip_block']);
    }

    public function getCustomReviewCategoryLabel(): array
    {
        return collect(ReviewContextEnum::shortLabels())->mapWithKeys(fn ($item, $key) => [
            $key => data_get($this->settings, "reviews.rating_labels.$key.label_tab") ?? $item
        ])->toArray();
    }

    public function crmStats(): HasOne
    {
        return $this->hasOne(ShopCRMStats::class);
    }

    public function orderingStats(): HasOne
    {
        return $this->hasOne(ShopOrderingStats::class);
    }

    public function orderHandlingStats(): HasOne
    {
        return $this->hasOne(ShopOrderHandlingStats::class);
    }

    public function stats(): HasOne
    {
        return $this->hasOne(ShopStats::class);
    }

    public function reviewStats(): HasOne
    {
        return $this->hasOne(ShopReviewStat::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function accountingStats(): HasOne
    {
        return $this->hasOne(ShopAccountingStats::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function customerEmailTemplates(): HasMany
    {
        return $this->hasMany(CustomerEmailTemplate::class)->orderBy('position');
    }

    public function prospects(): HasMany
    {
        return $this->hasMany(Prospect::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function website(): HasOne
    {
        return $this->hasOne(Website::class);
    }

    public function seoTrackedKeywords(): HasMany
    {
        return $this->hasMany(SeoTrackedKeyword::class);
    }

    public function seoKeywordTags(): HasMany
    {
        return $this->hasMany(SeoKeywordTag::class);
    }

    public function seoCompetitors(): HasMany
    {
        return $this->hasMany(SeoCompetitor::class);
    }

    public function seoSite(): HasOne
    {
        return $this->hasOne(SeoSite::class);
    }

    public function seoAiPrompts(): HasMany
    {
        return $this->hasMany(SeoAiPrompt::class);
    }

    public function seoContentBriefs(): HasMany
    {
        return $this->hasMany(SeoContentBrief::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function productCategories(): HasMany
    {
        return $this->hasMany(ProductCategory::class);
    }

    public function departments(): LaravelCollection
    {
        return $this->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->get();
    }

    public function subDepartments(): LaravelCollection
    {
        return $this->productCategories()->where('type', ProductCategoryTypeEnum::SUB_DEPARTMENT)->get();
    }

    public function getFamilies(): LaravelCollection
    {
        return $this->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->get();
    }

    public function getDepartmentsRelation(): HasMany
    {
        return $this->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT);
    }

    public function getSubDepartmentsRelation(): HasMany
    {
        return $this->productCategories()->where('type', ProductCategoryTypeEnum::SUB_DEPARTMENT);
    }


    public function getFamiliesRelation(): HasMany
    {
        return $this->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function masterShop(): BelongsTo
    {
        return $this->belongsTo(MasterShop::class);
    }

    public function seederShop(): BelongsTo
    {
        return $this->belongsTo(self::class, 'seeder_shop_id');
    }

    public function wixUser(): HasOne
    {
        return $this->hasOne(WixUser::class, 'external_shop_id');
    }

    public function externalShopifyUser(): HasOne
    {
        return $this->hasOne(ShopifyUser::class, 'external_shop_id');
    }

    /**
     * Where goods out lists the shop's delivery notes. A Shopify external shop ships single parcels to end
     * customers like dropshipping does, so the warehouse finds its notes with the dropshipping ones; how a note is
     * picked and packed still follows the shop's own type.
     */
    public function dispatchingChannel(): ShopTypeEnum
    {
        return $this->type === ShopTypeEnum::EXTERNAL && $this->engine === ShopEngineEnum::SHOPIFY
            ? ShopTypeEnum::DROPSHIPPING
            : $this->type;
    }

    public static function dispatchingChannelSql(string $table = 'shops'): string
    {
        return "(case when $table.type = '".ShopTypeEnum::EXTERNAL->value."' and $table.engine = '".ShopEngineEnum::SHOPIFY->value."' then '"
            .ShopTypeEnum::DROPSHIPPING->value."' else $table.type end)";
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    public function timezone(): BelongsTo
    {
        return $this->belongsTo(Timezone::class);
    }

    /**
     * The timezone the shop trades in, which is the one its opening and closing dates are meant in.
     */
    public function timezoneName(): string
    {
        return $this->timezone?->name ?? $this->organisation?->timezone?->name ?? config('app.timezone');
    }

    public function orgPaymentServiceProviders(): BelongsToMany
    {
        return $this->belongsToMany(OrgPaymentServiceProvider::class)->using(OrgPaymentServiceProviderShop::class)
            ->withTimestamps();
    }

    public function paymentAccountShops(): HasMany
    {
        return $this->hasMany(PaymentAccountShop::class);
    }

    public function getPaymentAccountTypeAccount(): ?PaymentAccount
    {
        /** @var PaymentAccountShop $paymentAccountShop */
        $paymentAccountShop = $this->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first();

        return $paymentAccountShop?->paymentAccount;
    }

    public function salesChannels(): BelongsToMany
    {
        return $this->belongsToMany(SalesChannel::class, 'shop_has_sales_channels')->withTimestamps();
    }

    public function outboxes(): HasMany
    {
        return $this->hasMany(Outbox::class);
    }

    public function whatsappOutboxes(): HasMany
    {
        return $this->hasMany(WhatsappOutbox::class);
    }

    public function offerCampaigns(): HasMany
    {
        return $this->hasMany(OfferCampaign::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function offerAllowances(): HasMany
    {
        return $this->hasMany(OfferAllowance::class);
    }

    public function taxNumber(): MorphOne
    {
        return $this->morphOne(TaxNumber::class, 'owner');
    }

    public function commsStats(): HasOne
    {
        return $this->hasOne(ShopCommsStats::class);
    }

    public function discountsStats(): HasOne
    {
        return $this->hasOne(ShopDiscountsStats::class);
    }

    public function shippingZoneSchemas(): HasMany
    {
        return $this->hasMany(ShippingZoneSchema::class);
    }

    public function currentShippingZoneSchema(): BelongsTo
    {
        return $this->belongsTo(ShippingZoneSchema::class, 'shipping_zone_schema_id');
    }

    public function discountShippingZoneSchema(): BelongsTo
    {
        return $this->belongsTo(ShippingZoneSchema::class, 'discount_shipping_zone_schema_id');
    }

    public function shippingZones(): HasMany
    {
        return $this->hasMany(ShippingZone::class);
    }

    public function serialReferences(): MorphMany
    {
        return $this->morphMany(SerialReference::class, 'container');
    }

    public function roles(): MorphMany
    {
        return $this->morphMany(Role::class, 'scope');
    }

    public function fulfilment(): HasOne
    {
        return $this->hasOne(Fulfilment::class);
    }

    public function senderEmail(): BelongsTo
    {
        return $this->belongsTo(SenderEmail::class);
    }

    public function collections(): MorphToMany
    {
        return $this->morphToMany(Collection::class, 'model', 'model_has_collections')->withTimestamps();
    }


    public function shopCollections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function collectionAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'collection_address_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function dropshippingStats(): HasOne
    {
        return $this->hasOne(ShopDropshippingStat::class);
    }

    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(CustomerClient::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class);
    }

    public function mailshots(): HasMany
    {
        return $this->hasMany(Mailshot::class);
    }

    public function topUps(): HasMany
    {
        return $this->hasMany(TopUp::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(Upload::class);
    }

    public function redirects(): HasMany
    {
        return $this->hasMany(Redirect::class);
    }

    public function purges(): HasMany
    {
        return $this->hasMany(Purge::class);
    }

    public function checkoutAbandonments(): HasMany
    {
        return $this->hasMany(CheckoutAbandonment::class);
    }

    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    public function appointmentTypes(): HasMany
    {
        return $this->hasMany(AppointmentType::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function appointmentBlocks(): HasMany
    {
        return $this->hasMany(AppointmentBlock::class);
    }

    public function queries(): HasMany
    {
        return $this->hasMany(Query::class);
    }

    public function feedbackBridges(): HasMany
    {
        return $this->hasMany(InvoiceTransactionHasFeedback::class);
    }

    public function aikuScopedSections(): MorphToMany
    {
        return $this->morphToMany(AikuSection::class, 'model', 'aiku_scoped_sections');
    }

    public function pickings(): HasMany
    {
        return $this->hasMany(Picking::class);
    }

    public function packings(): HasMany
    {
        return $this->hasMany(Packing::class);
    }

    public function timeSeries(): HasMany
    {
        return $this->hasMany(ShopTimeSeries::class);
    }

    public function webUsers(): HasMany
    {
        return $this->hasMany(WebUser::class);
    }

    public function trafficSources(): HasMany
    {
        return $this->hasMany(TrafficSource::class);
    }

    public function socialMediaAccounts(): HasMany
    {
        return $this->hasMany(SocialMediaAccount::class);
    }

    public function platformStats(): HasMany
    {
        return $this->hasMany(ShopPlatformStats::class);
    }

    public function backInStockReminders(): HasMany
    {
        return $this->hasMany(BackInStockReminder::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(
            Tag::class,
            'model_has_tags'
        );
    }

    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(
            Brand::class,
            'model_has_brands'
        );
    }

    public function productsInStock(): HasMany
    {
        return $this->products()->where('available_quantity', '>', 0);
    }

    public function shippingCountries(): HasMany
    {
        return $this->hasMany(ShippingCountry::class);
    }

    public function preferredShippings(): HasMany
    {
        return $this->hasMany(PreferredShipping::class);
    }

    public function emailTemplates(): HasMany
    {
        return $this->hasMany(EmailTemplate::class);
    }

    public function whatsappCampaigns(): HasMany
    {
        return $this->hasMany(WhatsappCampaign::class);
    }

    public function workSchedules(): MorphMany
    {
        return $this->morphMany(WorkSchedule::class, 'schedulable');
    }

    public function returnDeliveryNotes(): HasMany
    {
        return $this->hasMany(ReturnDeliveryNote::class);
    }

    public function getEffectiveWorkSchedule(): array
    {
        $shopSchedule = $this->workSchedules()->where('is_active', true)->first();
        if ($shopSchedule) {
            return $this->formatSchedule($shopSchedule, $this->timezone->name);
        }

        $orgSchedule = $this->organisation->workSchedules()->where('is_active', true)->first();
        if ($orgSchedule) {
            return $this->formatSchedule($orgSchedule, $this->organisation->timezone->name);
        }

        return $this->formatSchedule(null, $this->timezone->name ?? $this->organisation->timezone->name);
    }

    protected function formatSchedule(?WorkSchedule $schedule, ?string $timezone): array
    {
        return [
            'schedule' => $schedule,
            'timezone' => $timezone ?? config('app.timezone'),
        ];
    }

    public function chatEmailRecipients(): HasMany
    {
        return $this->hasMany(ChatEmailRecipient::class);
    }

    public function testEmailRecipients(): HasMany
    {
        return $this->hasMany(TestEmailRecipient::class);
    }

    /**
     * HELP-3432 pre-order terms, every one editable per shop in Settings › Pre-orders.
     * Money thresholds are in the shop currency.
     */
    public const array PRE_ORDER_DEFAULTS = [
        'enabled'                         => false,
        'deposit_percentage'              => 30,
        'full_payment_below'              => 500,
        'default_lead_time_days'          => 60,
        'dispatch_range_weeks'            => 2,
        'balance_due_days'                => 7,
        'balance_first_reminder_day'      => 3,
        'balance_second_reminder_day'     => 6,
        'balance_cancel_after_days'       => 14,
        'free_cancellation_working_days'  => 2,
        'late_cancellation_days'          => 30,
        'pallet_weight_kg'                => null,
        'pallet_longest_side_cm'          => null,
        'pallet_quote_tolerance_percentage' => 20,
        'pallet_rates'                    => [],
    ];

    public function preOrderSetting(string $key): mixed
    {
        return Arr::get($this->settings, "pre_orders.$key") ?? self::PRE_ORDER_DEFAULTS[$key];
    }

    /**
     * Languages customers may choose on the shop's website; the shop's own language is always one of them.
     *
     * @return array<int, int>
     */
    public function enabledLanguageIds(): array
    {
        return array_values(array_unique(array_merge(
            [$this->language_id],
            array_map('intval', Arr::get($this->settings, 'enabled_languages') ?? [])
        )));
    }

    /**
     * @return array<int, string>
     */
    public function enabledLanguageCodes(): array
    {
        $languageIds = $this->enabledLanguageIds();

        if (count($languageIds) === 1) {
            return [$this->language->code];
        }

        return Language::whereIn('id', $languageIds)->pluck('code')->all();
    }

    /**
     * Until a manager saves the list, signed-in customers keep whatever language they had before.
     */
    public function restrictsLanguages(): bool
    {
        return Arr::get($this->settings, 'enabled_languages') !== null;
    }

    /**
     * Off until a manager switches it on: until then every channel gets the shop's own product texts.
     */
    public function customersChooseChannelLanguage(): bool
    {
        return (bool) Arr::get($this->settings, 'channel_languages');
    }

    /**
     * Off until a manager switches it on: until then invoices and the other documents are in the shop's language (INI-582).
     */
    public function issuesDocumentsInCustomerLanguage(): bool
    {
        return $this->type === ShopTypeEnum::DROPSHIPPING && Arr::get($this->settings, 'document_languages');
    }

    /**
     * Off until a manager switches it on: until then every email is in the shop's language (INI-581).
     */
    public function sendsEmailsInCustomerLanguage(): bool
    {
        return $this->type === ShopTypeEnum::DROPSHIPPING && Arr::get($this->settings, 'email_languages');
    }

    /**
     * INI-485. The other companies whose warehouse stock this dropshipping shop may count, in the order the shop lists
     * them, each with the SKOs kept back there. A company counts only while its cross dispatch direction for this shop's
     * company is on at both sides. Nothing is read when the shop lists none.
     *
     * @return list<array{organisation_id: int, safety_margin: int}>
     */
    public function stockFromOtherWarehouses(): array
    {
        $listed = self::wellFormedStockFromOtherWarehouses(Arr::get($this->settings, 'stock_from_other_warehouses'));
        if (!$listed || $this->type !== ShopTypeEnum::DROPSHIPPING || $this->state === ShopStateEnum::CLOSED) {
            return [];
        }

        $directions = $this->crossDispatchDirections();

        return array_values(array_filter(
            $listed,
            fn (array $entry) => $directions->get($entry['organisation_id'])?->isCrossDispatchEnabled()
                && $this->customsAllowsStockFrom($directions->get($entry['organisation_id']))
        ));
    }

    /**
     * INI-485 D1/D4/D6, editable on the shop settings: what an order does when only another warehouse can ship it whole
     * (send it there, or hold it for staff), when no single warehouse can (hold it, or send it home to wait for stock),
     * and whether stock in other warehouses alone can mark a product as new.
     */
    public const array STOCK_ELSEWHERE_DEFAULTS = [
        'only_elsewhere' => 'send',
        'mixed'          => 'hold',
        'marks_new'      => false,
    ];

    public function stockElsewhereSetting(string $key): mixed
    {
        $value = Arr::get($this->settings, "stock_elsewhere.$key");

        return match ($key) {
            'only_elsewhere' => in_array($value, ['send', 'hold'], true) ? $value : self::STOCK_ELSEWHERE_DEFAULTS[$key],
            'mixed'          => in_array($value, ['hold', 'home'], true) ? $value : self::STOCK_ELSEWHERE_DEFAULTS[$key],
            default          => $value === null || $value === '' ? self::STOCK_ELSEWHERE_DEFAULTS[$key] : (bool) $value,
        };
    }

    public const string WAREHOUSE_ROUTER_OFF = 'off';

    public const string WAREHOUSE_ROUTER_SUGGEST = 'suggest';

    public const string WAREHOUSE_ROUTER_AUTOMATIC = 'automatic';

    public const array WAREHOUSE_ROUTER_MODES = [self::WAREHOUSE_ROUTER_OFF, self::WAREHOUSE_ROUTER_SUGGEST, self::WAREHOUSE_ROUTER_AUTOMATIC];

    /**
     * INI-486. Whether the router chooses the warehouse of this shop's orders: off (every order goes as without it),
     * suggest (staff see its choice and can follow it) or automatic. Anything else stored there reads as off.
     */
    public function warehouseRouterMode(): string
    {
        $mode = Arr::get($this->settings, 'warehouse_router.mode');

        return $this->type === ShopTypeEnum::DROPSHIPPING && in_array($mode, self::WAREHOUSE_ROUTER_MODES, true) ? $mode : self::WAREHOUSE_ROUTER_OFF;
    }

    /**
     * Every rule of the router once, in the shop's order and on or off as it chose; a rule it has not saved is on, at the end.
     *
     * @return list<array{rule: string, enabled: bool}>
     */
    public function warehouseRouterRules(): array
    {
        $stored = Arr::get($this->settings, 'warehouse_router.rules');
        $rules  = [];
        foreach (is_array($stored) ? $stored : [] as $entry) {
            $rule = is_array($entry) && is_string($entry['rule'] ?? null) ? WarehouseRouterRuleEnum::tryFrom($entry['rule']) : null;
            if ($rule) {
                $rules[$rule->value] ??= ['rule' => $rule->value, 'enabled' => (bool) ($entry['enabled'] ?? true)];
            }
        }
        foreach (WarehouseRouterRuleEnum::cases() as $rule) {
            $rules[$rule->value] ??= ['rule' => $rule->value, 'enabled' => true];
        }

        return array_values($rules);
    }

    /**
     * The entries of a stored stock_from_other_warehouses list that name a company and a margin, as integers; anything
     * else written there by hand is skipped, so bad settings never break a stock movement.
     *
     * @return list<array{organisation_id: int, safety_margin: int}>
     */
    public static function wellFormedStockFromOtherWarehouses(mixed $listed): array
    {
        $entries = [];
        foreach (is_array($listed) ? $listed : [] as $entry) {
            $organisationId = is_array($entry) ? filter_var($entry['organisation_id'] ?? null, FILTER_VALIDATE_INT) : false;
            $safetyMargin   = is_array($entry) ? filter_var($entry['safety_margin'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;
            if ($organisationId !== false && $safetyMargin !== false) {
                $entries[] = ['organisation_id' => $organisationId, 'safety_margin' => $safetyMargin];
            }
        }

        return $entries;
    }

    /**
     * INI-485 D3: a company's stock counts only when its warehouse is in the same customs territory as this shop's home
     * warehouse, unless the pair of companies allows parcels to cross customs.
     */
    public function customsAllowsStockFrom(OrgPartner $direction): bool
    {
        return $direction->crossDispatchSettings()['allow_customs_crossing']
            || !ResolveCrossDispatch::crossesCustomsBorderBetween(
                ResolveCrossDispatch::warehouseCountryCode($direction->partner),
                ResolveCrossDispatch::warehouseCountryCode($this->organisation)
            );
    }

    /**
     * The cross dispatch directions from this shop's company to each other company, keyed by that company's id.
     *
     * @return LaravelCollection<int, OrgPartner>
     */
    public function crossDispatchDirections(): LaravelCollection
    {
        return OrgPartner::where('organisation_id', $this->organisation_id)
            ->whereColumn('partner_id', '!=', 'organisation_id')
            ->get()
            ->keyBy('partner_id');
    }

    /**
     * Shown as whole numbers, as WHOLE_NUMBER_PRACTICE_CURRENCIES in resources/js/Stores/locale.ts.
     */
    public const array DISPLAY_CURRENCY_WHOLE_NUMBERS = ['CZK', 'HUF', 'SEK', 'UAH', 'IDR'];

    /**
     * Currencies customers may see prices in; the shop's own currency is always one of them and is the only one they are charged in.
     *
     * @return array<int, string>
     */
    public function displayCurrencyCodes(): array
    {
        return array_values(array_unique(array_merge(
            [$this->currency->code],
            Arr::get($this->settings, 'display_currencies') ?? []
        )));
    }

    /**
     * A manager can only offer a currency we keep a daily exchange rate for and whose rounding we handle (2 decimals, or whole numbers).
     *
     * @return array<int, string>
     */
    public static function currencyCodesWithExchangeRate(): array
    {
        return Currency::query()
            ->where(fn ($query) => $query->where('code', config('app.currency_exchange.pivot'))
                ->orWhereIn('id', CurrencyExchange::query()->select('currency_id')))
            ->where(fn ($query) => $query->where('fraction_digits', 2)->orWhereIn('code', self::DISPLAY_CURRENCY_WHOLE_NUMBERS))
            ->orderBy('code')
            ->pluck('code')->all();
    }

    /**
     * Indicative rates from the shop currency, empty while the shop offers only its own currency.
     *
     * @return array<int, array{code: string, name: string, rate: float, fraction_digits: int}>
     */
    public function displayCurrencyRates(): array
    {
        $codes = $this->displayCurrencyCodes();
        if (count($codes) === 1) {
            return [];
        }

        return Currency::whereIn('code', $codes)->orderBy('code')->get()
            ->map(fn (Currency $currency) => [
                'code'            => $currency->code,
                'name'            => $currency->name,
                'rate'            => (float) GetCurrencyExchange::make()->cachedOrStored($this->currency, $currency),
                'fraction_digits' => in_array($currency->code, self::DISPLAY_CURRENCY_WHOLE_NUMBERS, true) ? 0 : 2,
            ])
            ->filter(fn (array $displayCurrency) => $displayCurrency['rate'] > 0)
            ->values()->all();
    }

    /**
     * The customer's own pick, else the currency of their billing country when the shop offers it; null shows shop prices.
     *
     * @param  array<int, array{code: string, name: string, rate: float, fraction_digits: int}>|null  $rates
     *
     * @return array{code: string, name: string, rate: float, fraction_digits: int}|null
     */
    public function displayCurrencyFor(?WebUser $webUser, ?array $rates = null): ?array
    {
        $rates ??= $webUser ? $this->displayCurrencyRates() : [];
        if (!$webUser || $rates === []) {
            return null;
        }

        $code = Arr::exists($webUser->settings ?? [], 'display_currency')
            ? $webUser->settings['display_currency']
            : Currency::whereIn('id', Country::whereIn('id', Address::where('id', $webUser->customer?->address_id)->select('country_id'))->select('currency_id'))->value('code');

        if (!$code || $code === $this->currency->code) {
            return null;
        }

        return collect($rates)->firstWhere('code', $code);
    }

    public function enablesLanguage(mixed $code): bool
    {
        return is_string($code) && in_array($code, $this->enabledLanguageCodes(), true);
    }

    /**
     * Languages staff try on the website before customers get them: they work in the address (?locale=de)
     * and in staff customers' profiles, but are never offered in the language switch or to other customers.
     *
     * @return array<int, string>
     */
    public function previewLanguageCodes(): array
    {
        $languageIds = $this->previewLanguageIds();

        return $languageIds ? Language::whereIn('id', $languageIds)->pluck('code')->all() : [];
    }

    /**
     * @return array<int, int>
     */
    public function previewLanguageIds(): array
    {
        return array_values(array_diff(array_map('intval', Arr::get($this->settings, 'preview_languages') ?? []), $this->enabledLanguageIds()));
    }

    /**
     * Staff customers also get the preview languages, so they can try them signed in.
     *
     * @return array<int, int>
     */
    public function languageIdsFor(?Customer $customer): array
    {
        return $customer?->is_staff ? array_merge($this->enabledLanguageIds(), $this->previewLanguageIds()) : $this->enabledLanguageIds();
    }

    public function offersLanguageTo(?Customer $customer, mixed $code): bool
    {
        return $customer?->is_staff ? $this->showsWebsiteIn($code) : $this->enablesLanguage($code);
    }

    /**
     * @return array<int, string>
     */
    public function websiteLanguageCodes(): array
    {
        return array_values(array_unique(array_merge($this->enabledLanguageCodes(), $this->previewLanguageCodes())));
    }

    public function showsWebsiteIn(mixed $code): bool
    {
        return is_string($code) && in_array($code, $this->websiteLanguageCodes(), true);
    }

    /**
     * Faire collects from the retailer and pays us each order later, less its commission.
     */
    public function isFaire(): bool
    {
        return $this->type === ShopTypeEnum::EXTERNAL && Arr::has($this->settings, 'faire');
    }

    public function hasPreOrders(): bool
    {
        return (bool) $this->preOrderSetting('enabled');
    }

    /** Opt-in per dropshipping shop (HELP-4426): unpaid channel orders are reminded, warned and cancelled. */
    public const array UNPAID_CHANNEL_ORDER_DEFAULTS = [
        'enabled'            => false,
        'reminder_day'       => 3,
        'final_reminder_day' => 7,
        'cancel_after_days'  => 8,
    ];

    public function unpaidChannelOrderSetting(string $key): mixed
    {
        return Arr::get($this->settings, "unpaid_channel_orders.$key") ?? self::UNPAID_CHANNEL_ORDER_DEFAULTS[$key];
    }

    public function cancelsUnpaidChannelOrders(): bool
    {
        return (bool) $this->unpaidChannelOrderSetting('enabled');
    }

    /** Opt-in per trade shop (INI-163): unpaid bank transfer orders are reminded every few days and cancelled. */
    public const array UNPAID_BANK_ORDER_DEFAULTS = [
        'enabled'             => false,
        'reminder_every_days' => 7,
        'cancel_after_days'   => 30,
    ];

    public function unpaidBankOrderSetting(string $key): mixed
    {
        return Arr::get($this->settings, "unpaid_bank_orders.$key") ?? self::UNPAID_BANK_ORDER_DEFAULTS[$key];
    }

    public function cancelsUnpaidBankOrders(): bool
    {
        return (bool) $this->unpaidBankOrderSetting('enabled');
    }

    public function sendsNewsletterToSuppliers(): bool
    {
        return (bool) Arr::get($this->settings, 'newsletter.send_to_suppliers', false);
    }

    public function hasPackagingAndInserts(): bool
    {
        return $this->type === ShopTypeEnum::DROPSHIPPING
            && (bool) Arr::get($this->settings, 'packaging_and_inserts.enabled', false);
    }

    /**
     * A personalised message is printed by the warehouse like any other insert, so a shop that
     * has switched every insert off cannot print it either.
     * ponytail: any active leaflet stands in for "can print", a per-shop personalised-message switch if shops ever print inserts but not messages.
     */
    public function offersPersonalisedMessage(): bool
    {
        return $this->hasPackagingAndInserts()
            && Leaflet::where('shop_id', $this->id)->where('state', LeafletStateEnum::ACTIVE)->exists();
    }


    public function defaultPackaging(): ?Packaging
    {
        $packagingId = Arr::get($this->settings, 'packaging_and_inserts.default_packaging_id');

        if (!$packagingId) {
            return null;
        }

        return Packaging::where('id', $packagingId)
            ->where('shop_id', $this->id)
            ->where('state', PackagingStateEnum::ACTIVE)
            ->first();
    }
}
