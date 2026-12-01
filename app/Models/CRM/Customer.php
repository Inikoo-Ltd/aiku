<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:21:10 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\CRM;

use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCustomerInvoices;
use App\Enums\CRM\Customer\CustomerRejectReasonEnum;
use App\Enums\CRM\Customer\CustomerShopTypeEnum;
use App\Enums\CRM\Customer\CustomerShopTypeSourceEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\CRM\Customer\CustomerTradeStateEnum;
use App\Models\Accounting\CreditTransaction;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\MitSavedCard;
use App\Models\Accounting\Payment;
use App\Models\Accounting\TopUp;
use App\Models\Accounting\TopUpPaymentApiPoint;
use App\Models\Catalogue\Asset;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\Comms\BackInStockReminder;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\SubscriptionEvent;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\WixUser;
use App\Models\Dropshipping\AmazonUser;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\MagentoUser;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Dropshipping\TiktokUser;
use App\Models\Dropshipping\WooCommerceUser;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\StoredItem;
use App\Models\Goods\Stock;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Helpers\Address;
use App\Models\Helpers\Language;
use Illuminate\Support\Arr;
use App\Models\Helpers\Media;
use App\Models\Helpers\Tag;
use App\Models\Helpers\TaxNumber;
use App\Models\Ordering\CheckoutAbandonment;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\Ordering\UpcomingTransaction;
use App\Models\Reviews\Review;
use App\Models\Reviews\ReviewReaction;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasAddress;
use App\Models\Traits\HasAddresses;
use App\Models\Traits\HasAttachments;
use App\Models\Traits\HasEmail;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasImage;
use App\Models\Traits\HasSearchableText;
use App\Models\Traits\InShop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Traits\HasSearch;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * App\Models\CRM\Customer
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int|null $shop_id
 * @property string $slug
 * @property string|null $reference customer public id
 * @property string|null $name
 * @property string|null $contact_name
 * @property string|null $company_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $marketing_whatsapp_phone
 * @property string|null $identity_document_type
 * @property string|null $identity_document_number
 * @property string|null $contact_website
 * @property int|null $address_id
 * @property array<array-key, mixed> $location
 * @property int|null $delivery_address_id
 * @property CustomerStatusEnum $status
 * @property CustomerStateEnum $state
 * @property numeric $balance
 * @property CustomerTradeStateEnum $trade_state number of invoices
 * @property CustomerShopTypeEnum|null $shop_type
 * @property CustomerShopTypeSourceEnum|null $shop_type_source
 * @property string|null $shop_profile
 * @property bool $is_fulfilment
 * @property bool $is_dropshipping
 * @property Carbon|null $last_submitted_order_at
 * @property Carbon|null $last_dispatched_delivery_at
 * @property Carbon|null $last_invoiced_at
 * @property Carbon|null $gr_extended_until
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property string|null $internal_notes
 * @property string|null $warehouse_internal_notes
 * @property string|null $warehouse_public_notes
 * @property int|null $prospects_sender_email_id
 * @property int|null $image_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $fetched_at
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $deleted_at
 * @property string|null $delete_comment
 * @property string|null $source_id
 * @property array<array-key, mixed> $migration_data
 * @property string|null $registered_at
 * @property CustomerRejectReasonEnum|null $rejected_reason
 * @property string|null $rejected_notes
 * @property Carbon|null $rejected_at
 * @property bool $is_vip VIP customer
 * @property int|null $as_organisation_id Indicate customer is an organisation in this group
 * @property int|null $as_employee_id Indicate customer is an employee
 * @property string|null $approved_at
 * @property numeric $amount_in_basket
 * @property int|null $current_order_in_basket_id
 * @property int $number_exclusive_products
 * @property array<array-key, mixed>|null $contact_name_components
 * @property string|null $traffic_sources
 * @property string|null $google_ads_click_id
 * @property string|null $google_ads_click_id_type
 * @property \Illuminate\Support\Carbon|null $google_ads_clicked_at
 * @property bool|null $google_ads_ad_user_data_consent
 * @property int|null $master_shop_id
 * @property bool $is_re recargo de equivalencia
 * @property string|null $post_source_id
 * @property bool $is_credit_customer Sage credit customer flag
 * @property numeric $credit_limit How far below zero the balance may go when ordering on account
 * @property int|null $payment_terms_days Agreed days to settle credit, informative only
 * @property string|null $accounting_reference Sage customer number
 * @property string|null $external_id
 * @property string|null $searchable_text Normalized search cache for ILIKE queries
 * @property string|null $identity_document_number_alt
 * @property string|null $fiscal_name
 * @property string|null $peppol_id Peppol participant id scheme:value; null = derived from the tax number
 * @property-read Address|null $address
 * @property-read Collection<int, Address> $addresses
 * @property-read Collection<int, Product> $allExclusiveProducts
 * @property-read Collection<int, AllegroUser> $allegroUsers
 * @property-read Collection<int, WixUser> $wixUsers
 * @property-read Collection<int, AmazonUser> $amazonUsers
 * @property-read MediaCollection<int, Media> $attachments
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Collection<int, BackInStockReminder> $backInStockReminder
 * @property-read Collection<int, CheckoutAbandonment> $checkoutAbandonments
 * @property-read Collection<int, CustomerClient> $clients
 * @property-read \App\Models\CRM\CustomerComms|null $comms
 * @property-read Collection<int, CreditTransaction> $creditTransactions
 * @property-read Collection<int, \App\Models\CRM\CustomerNote> $customerNotes
 * @property-read Collection<int, CustomerSalesChannel> $customerSalesChannels
 * @property-read Address|null $deliveryAddress
 * @property-read Collection<int, DeliveryNote> $deliveryNotes
 * @property-read Collection<int, ReviewReaction> $dislikeReactions
 * @property-read Collection<int, DispatchedEmail> $dispatchedEmails
 * @property-read EbayUser|null $ebayUser
 * @property-read Collection<int, Product> $exclusiveProducts
 * @property-read Collection<int, \App\Models\CRM\Favourite> $favourites
 * @property-read FulfilmentCustomer|null $fulfilmentCustomer
 * @property-read Group|null $group
 * @property-read Media|null $image
 * @property-read MediaCollection<int, Media> $images
 * @property-read \App\Models\CRM\CustomerInterest|null $interests
 * @property-read Collection<int, Invoice> $invoices
 * @property-read Collection<int, ReviewReaction> $likeReactions
 * @property-read Collection<int, MagentoUser> $magentoUsers
 * @property-read MediaCollection<int, Media> $media
 * @property-read Collection<int, MitSavedCard> $mitSavedCard
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read Order|null $orderInBasket
 * @property-read Collection<int, Order> $orders
 * @property-read Organisation $organisation
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, \App\Models\CRM\PollReply> $pollReplies
 * @property-read Collection<int, Portfolio> $portfolios
 * @property-read Collection<int, Asset> $products
 * @property-read Collection<int, \App\Models\CRM\Prospect> $prospects
 * @property-read Collection<int, ReturnDeliveryNote> $returnDeliveryNotes
 * @property-read Collection<int, ReviewReaction> $reviewReactions
 * @property-read Collection<int, Review> $reviews
 * @property-read Media|null $seoImage
 * @property-read Shop|null $shop
 * @property-read ShopifyUser|null $shopifyUser
 * @property-read \App\Models\CRM\CustomerStats|null $stats
 * @property-read Collection<int, Stock> $stocks
 * @property-read Collection<int, StoredItem> $storedItems
 * @property-read Collection<int, SubscriptionEvent> $subscriptionEvents
 * @property-read Collection<int, Tag> $tags
 * @property-read TaxNumber|null $taxNumber
 * @property-read Collection<int, TiktokUser> $tiktokUsers
 * @property-read Collection<int, \App\Models\CRM\CustomerTimeSeries> $timeSeries
 * @property-read Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read Collection<int, TopUpPaymentApiPoint> $topUpPaymentApiPoint
 * @property-read Collection<int, TopUp> $topUps
 * @property-read \App\Models\CRM\TrafficSource|null $trafficSource
 * @property-read Collection<int, \App\Models\CRM\TrafficSource> $trafficSources
 * @property-read Collection<int, Transaction> $transactions
 * @property-read Collection<int, UpcomingTransaction> $upcomingTransactions
 * @property-read Collection<int, \App\Models\CRM\WebUser> $webUsers
 * @property-read WooCommerceUser|null $wooCommerceUser
 * @method static \Database\Factories\CRM\CustomerFactory factory($count = null, $state = [])
 * @method static Builder<static>|Customer newModelQuery()
 * @method static Builder<static>|Customer newQuery()
 * @method static Builder<static>|Customer onlyTrashed()
 * @method static Builder<static>|Customer query()
 * @method static Builder<static>|Customer withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Customer withoutTrashed()
 * @mixin \Eloquent
 */
class Customer extends Model implements HasMedia, Auditable
{
    use SoftDeletes;
    use HasAddress;
    use HasAddresses;
    use HasSlug;
    use HasImage;
    use HasFactory;
    use HasHistory;
    use InShop;
    use HasAttachments;
    use HasEmail;
    use HasApiTokens;
    use Notifiable;
    use HasSearchableText;
    use HasSearch;
    /* A recorded marketing touch is telemetry, not an edit someone made; auditing it would write an
       audit row for every tracked email click. */
    protected array $auditExclude = ['traffic_sources', 'shop_profile'];

    protected $casts = [
        'data'                        => 'array',
        'contact_name_components'     => 'array',
        'settings'                    => 'array',
        'location'                    => 'array',
        'migration_data'              => 'array',
        'state'                       => CustomerStateEnum::class,
        'status'                      => CustomerStatusEnum::class,
        'trade_state'                 => CustomerTradeStateEnum::class,
        'shop_type'                   => CustomerShopTypeEnum::class,
        'shop_type_source'            => CustomerShopTypeSourceEnum::class,
        'rejected_reason'             => CustomerRejectReasonEnum::class,
        'last_submitted_order_at'     => 'datetime',
        'last_dispatched_delivery_at' => 'datetime',
        'last_invoiced_at'            => 'datetime',
        'gr_extended_until'           => 'datetime',
        'fetched_at'                  => 'datetime',
        'rejected_at'                 => 'datetime',
        'last_fetched_at'             => 'datetime',
        'google_ads_clicked_at'       => 'datetime',
        'google_ads_ad_user_data_consent' => 'boolean',
        'amount_in_basket'            => 'decimal:2',
        'is_credit_customer'          => 'boolean',
        'credit_limit'                => 'decimal:2',
    ];


    protected $attributes = [
        'data'                    => '{}',
        'settings'                => '{}',
        'location'                => '{}',
        'migration_data'          => '{}',
        'contact_name_components' => '{}'
    ];

    protected $guarded = [];

    public function hasActiveGrExtension(): bool
    {
        return $this->gr_extended_until !== null && $this->gr_extended_until->endOfDay()->isFuture();
    }

    public function searchIndexShouldBeUpdated(): bool
    {
        return $this->wasRecentlyCreated
            || $this->wasChanged([
                'shop_id',
                'status',
                'state',
                'reference',
                'name',
                'contact_name',
                'company_name',
                'fiscal_name',
                'email',
                'phone',
                'contact_website',
                'identity_document_number',
                'internal_notes',
                'warehouse_internal_notes',
                'warehouse_public_notes',
                'shipping_notes',
                'created_at'
            ]);
    }

    public function toSearchableArray(): array
    {
        return [
            'id'                       => (string)$this->id,
            'shop_id'                  => $this->shop_id,
            'slug'                     => (string)$this->slug,
            'status'                   => $this->status->value,
            'state'                    => $this->state->value,
            'reference'                => $this->reference,
            'location'                 => json_encode($this->location),
            'name'                     => (string)$this->name,
            'contact_name'             => (string)$this->contact_name,
            'company_name'             => (string)$this->company_name,
            'fiscal_name'              => (string)$this->fiscal_name,
            'email'                    => (string)$this->email,
            'phone'                    => (string)$this->phone,
            'contact_website'          => (string)$this->contact_website,
            'identity_document_number' => (string)$this->identity_document_number,
            'notes'                    => preg_replace('/\s+/', ' ', trim($this->internal_notes.' '.$this->warehouse_internal_notes.' '.$this->warehouse_public_notes)),
            'created_at'               => is_string($this->created_at) ? Carbon::parse($this->created_at)->timestamp : $this->created_at->timestamp,
        ];
    }

    public function generateTags(): array
    {
        $tags = ['crm'];
        if ($this->is_fulfilment) {
            $tags[] = 'fulfilment';
        }

        return $tags;
    }

    protected array $auditInclude = [
        'reference',
        'contact_name',
        'company_name',
        'fiscal_name',
        'peppol_id',
        'email',
        'phone',
        'contact_website',
        'identity_document_type',
        'identity_document_number',
        'status',
        'state',
        'trade_state',
        'balance',
        'address_id',
        'delivery_address_id',
        'is_credit_customer',
        'credit_limit',
        'payment_terms_days',
    ];

    protected array $searchable_columns = [
        'reference',
        'name',
        'contact_name',
        'company_name',
        'email',
        'phone',
    ];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return $this->reference.'-'.$this->shop->slug;
            })
            ->saveSlugsTo('slug')
            ->slugsShouldBeNoLongerThan(128)
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::creating(
            function (Customer $customer) {
                $name = $customer->company_name == '' ? $customer->contact_name : $customer->company_name;
                $name = trim($name);
                if ($name == '') {
                    $emailData = explode('@', $customer->email);
                    $name      = $emailData[0] ?? $customer->email;
                }
                $customer->name = $name;
            }
        );

        static::updated(function (Customer $customer) {
            if ($customer->wasChanged('trade_state')) {
                ShopHydrateCustomerInvoices::dispatch($customer->shop);
            }
            if ($customer->wasChanged(['contact_name', 'company_name', 'email'])) {
                $name = $customer->company_name == '' ? $customer->contact_name : $customer->company_name;
                $name = trim($name);
                if ($name == '') {
                    $emailData = explode('@', $customer->email);
                    $name      = $emailData[0] ?? $customer->email;
                }

                $customer->updateQuietly(
                    [
                        'name' => $name
                    ]
                );
            }
        });


        static::saving(function ($model) {
            $model->syncSearchableText();
        });
    }

    public function clients(): HasMany
    {
        return $this->hasMany(CustomerClient::class);
    }

    public function spendableBalance(): float
    {
        return round((float)$this->balance + (float)$this->credit_limit, 2);
    }

    public function stats(): HasOne
    {
        return $this->hasOne(CustomerStats::class);
    }

    public function comms(): HasOne
    {
        return $this->hasOne(CustomerComms::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function interests(): HasOne
    {
        return $this->hasOne(CustomerInterest::class);
    }

    public function webUsers(): HasMany
    {
        return $this->hasMany(WebUser::class);
    }

    /**
     * The main web user's language when the shop offers it to this customer, otherwise the shop's. It does not
     * depend on the request, so queued jobs and staff get the same answer as the customer.
     */
    public function languageCode(): string
    {
        $languageId = $this->webUsers()->orderByDesc('is_root')->orderBy('id')->value('language_id');

        if (!$languageId || $languageId == $this->shop->language_id || !in_array($languageId, $this->shop->languageIdsFor($this))) {
            return $this->shop->language->code;
        }

        return Language::whereKey($languageId)->value('code') ?? $this->shop->language->code;
    }

    /**
     * Emails follow the website language the customer uses, when the shop sends emails in it (INI-581).
     */
    public function emailsLocale(): string
    {
        if (!$this->shop->sendsEmailsInCustomerLanguage()) {
            return $this->shop->language->code;
        }

        $code = $this->languageCode();

        return $this->shop->offersLanguageTo($this, $code) ? $code : $this->shop->language->code;
    }

    /**
     * The language the customer chose for invoices and documents, never the website switch: a customer trying a
     * language on the website must not get invoices in it.
     */
    public function documentsLocale(): string
    {
        $code = Arr::get($this->settings, 'document_language');

        if (!$this->shop->issuesDocumentsInCustomerLanguage() || !$this->shop->offersLanguageTo($this, $code)) {
            return $this->shop->language->code;
        }

        return $code;
    }


    public function products(): MorphMany
    {
        return $this->morphMany(Asset::class, 'model', 'model_type', 'model_id', 'id');
    }

    public function stocks(): MorphMany
    {
        return $this->morphMany(Stock::class, 'owner', 'owner_type', 'owner_id', 'id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function upcomingTransactions(): HasMany
    {
        return $this->hasMany(UpcomingTransaction::class);
    }

    public function checkoutAbandonments(): HasMany
    {
        return $this->hasMany(CheckoutAbandonment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function storedItems(): HasMany
    {
        return $this->hasMany(StoredItem::class, 'fulfilment_customer_id');
    }

    public function taxNumber(): MorphOne
    {
        return $this->morphOne(TaxNumber::class, 'owner');
    }

    public function fulfilmentCustomer(): HasOne
    {
        return $this->hasOne(FulfilmentCustomer::class);
    }

    public function hasUsers(): bool
    {
        return (bool)$this->webUsers->count();
    }

    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'delivery_address_id');
    }

    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class);
    }

    public function packagingPreferences(): HasMany
    {
        return $this->hasMany(CustomerHasPackaging::class);
    }

    public function customerSalesChannels(): HasMany
    {
        return $this->hasMany(CustomerSalesChannel::class);
    }


    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function topUps(): HasMany
    {
        return $this->hasMany(TopUp::class);
    }

    public function shopifyUser(): HasOne
    {
        return $this->hasOne(ShopifyUser::class);
    }

    public function wooCommerceUser(): HasOne
    {
        return $this->hasOne(WooCommerceUser::class);
    }

    public function ebayUser(): HasOne
    {
        return $this->hasOne(EbayUser::class);
    }

    public function tiktokUsers(): HasMany
    {
        return $this->hasMany(TiktokUser::class);
    }

    public function wixUsers(): HasMany
    {
        return $this->hasMany(WixUser::class);
    }

    public function allegroUsers(): HasMany
    {
        return $this->hasMany(AllegroUser::class);
    }

    public function amazonUsers(): HasMany
    {
        return $this->hasMany(AmazonUser::class);
    }

    public function magentoUsers(): HasMany
    {
        return $this->hasMany(MagentoUser::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    public function customerNotes(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
    }

    public function favourites(): HasMany
    {
        return $this->hasMany(Favourite::class);
    }

    public function backInStockReminder(): HasMany
    {
        return $this->hasMany(BackInStockReminder::class);
    }

    public function timeSeries(): HasMany
    {
        return $this->hasMany(CustomerTimeSeries::class);
    }

    public function pollReplies(): HasMany
    {
        return $this->hasMany(PollReply::class);
    }

    public function subscriptionEvents(): MorphMany
    {
        return $this->morphMany(SubscriptionEvent::class, 'model');
    }

    public function orderInBasket(): HasOne
    {
        return $this->hasOne(Order::class, 'id', 'current_order_in_basket_id');
    }

    public function topUpPaymentApiPoint(): HasMany
    {
        return $this->hasMany(TopUpPaymentApiPoint::class);
    }

    public function mitSavedCard(): HasMany
    {
        return $this->hasMany(MitSavedCard::class);
    }

    public function prospects(): HasMany
    {
        return $this->hasMany(Prospect::class, 'customer_id');
    }

    public function exclusiveProducts(): HasMany
    {
        return $this->hasMany(Product::class, 'exclusive_for_customer_id');
    }

    /**
     * Every product this customer may buy exclusively. exclusiveProducts() only finds the ones
     * where they are the primary customer, which undercounts anything shared with another customer.
     */
    public function allExclusiveProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_has_exclusive_customers')
            ->withTimestamps();
    }

    public function trafficSource(): BelongsTo
    {
        return $this->belongsTo(TrafficSource::class, 'traffic_source_id');
    }

    public function trafficSources(): MorphToMany
    {
        return $this->morphToMany(TrafficSource::class, 'model', 'model_has_traffic_sources')
            ->withPivot(['share', 'traffic_source_campaign_id', 'attribution_model', 'first_touch_at', 'last_touch_at'])
            ->withTimestamps();
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'model', 'model_has_tags')->withTimestamps();
    }

    public function dispatchedEmails(): BelongsToMany
    {
        return $this->belongsToMany(DispatchedEmail::class, 'customer_has_dispatched_emails');
    }

    public function returnDeliveryNotes(): HasMany
    {
        return $this->hasMany(ReturnDeliveryNote::class, 'customer_id', 'id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function reviewReactions(): HasMany
    {
        return $this->hasMany(ReviewReaction::class);
    }

    public function likeReactions(): HasMany
    {
        return $this->hasMany(ReviewReaction::class);
    }

    public function dislikeReactions(): HasMany
    {
        return $this->hasMany(ReviewReaction::class);
    }

    public function appointments(): MorphMany
    {
        return $this->morphMany(Appointment::class, 'visitor');
    }
}
