<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 10 Sept 2024 21:54:57 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Discounts;

use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Enums\Discounts\OfferAllowance\OfferAllowanceTargetTypeEnum;
use App\Enums\Discounts\Offer\OfferDurationEnum;
use App\Enums\Discounts\OfferCampaign\OfferCampaignTypeEnum;
use App\Models\Accounting\InvoiceTransaction;
use App\Models\Ordering\Transaction;
use App\Models\Traits\HasHistory;
use Carbon\Carbon;
use App\Models\Traits\InShop;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use App\Models\Traits\HasSearch;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $shop_id
 * @property int $offer_campaign_id
 * @property OfferStateEnum $state
 * @property bool $status
 * @property string $slug
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string|null $trigger_type
 * @property int|null $trigger_id
 * @property array<array-key, mixed> $trigger_data
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property bool $is_discretionary
 * @property bool $is_locked
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $start_at
 * @property \Illuminate\Support\Carbon|null $end_at
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $source_id
 * @property array<array-key, mixed> $source_data
 * @property OfferDurationEnum|null $duration
 * @property string|null $allowance_signature
 * @property string|null $bracket
 * @property string|null $trigger_sub_type
 * @property \Illuminate\Support\Carbon|null $last_suspended_at
 * @property string|null $label
 * @property string|null $voucher
 * @property int|null $customer_id exclusive customer offer
 * @property string|null $allowance_type Used for performance, to avoid load offer_allowances
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Discounts\OfferHasCustomer> $customerList
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \Illuminate\Database\Eloquent\Collection<int, InvoiceTransaction> $invoiceTransactions
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Discounts\OfferAllowance> $offerAllowances
 * @property-read \App\Models\Discounts\OfferCampaign|null $offerCampaign
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read \App\Models\Catalogue\Shop|null $shop
 * @property-read \App\Models\Discounts\OfferStats|null $stats
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Discounts\OfferTimeSeries> $timeSeries
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Transaction> $transactions
 * @property-read Model|\Eloquent|null $trigger
 * @method static \Database\Factories\Discounts\OfferFactory factory($count = null, $state = [])
 * @method static Builder<static>|Offer newModelQuery()
 * @method static Builder<static>|Offer newQuery()
 * @method static Builder<static>|Offer onlyTrashed()
 * @method static Builder<static>|Offer query()
 * @method static Builder<static>|Offer withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Offer withoutTrashed()
 * @mixin Eloquent
 */
class Offer extends Model implements Auditable
{
    use HasSearch;
    use SoftDeletes;
    use HasSlug;
    use HasFactory;
    use InShop;
    use HasHistory;

    public const array FAMILY_OFFER_CAMPAIGNS = [OfferCampaignTypeEnum::CATEGORY_OFFERS, OfferCampaignTypeEnum::GIFT];

    protected $casts = [
        'data'              => 'array',
        'settings'          => 'array',
        'trigger_data'      => 'array',
        'source_data'       => 'array',
        'start_at'          => 'datetime',
        'end_at'            => 'datetime',
        'last_suspended_at' => 'datetime',
        'fetched_at'        => 'datetime',
        'last_fetched_at'   => 'datetime',
        'status'            => 'boolean',
        'state'             => OfferStateEnum::class,
        'duration'          => OfferDurationEnum::class,
    ];

    protected $attributes = [
        'data'         => '{}',
        'settings'     => '{}',
        'trigger_data' => '{}',
        'source_data'  => '{}',
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (Offer $offer) {
            $offer->status = $offer->state == OfferStateEnum::ACTIVE && !$offer->trashed();
        });
    }

    public static function stateForDates(Carbon|string|null $startAt, Carbon|string|null $endAt): OfferStateEnum
    {
        $startAt = $startAt ? Carbon::parse($startAt) : null;
        $endAt   = $endAt ? Carbon::parse($endAt) : null;

        if ($endAt && $endAt->lte(now())) {
            return OfferStateEnum::FINISHED;
        }

        if ($startAt && $startAt->isFuture()) {
            return OfferStateEnum::IN_PROCESS;
        }

        return OfferStateEnum::ACTIVE;
    }

    public function stateFromDates(): OfferStateEnum
    {
        return self::stateForDates($this->start_at, $this->end_at);
    }

    public function generateTags(): array
    {
        return ['discounts'];
    }

    protected array $auditInclude = [
        'code',
        'name',
        'label',
        'type',
        'status',
        'state',
        'voucher',
        'customer_id',
        'start_at',
        'end_at'
    ];


    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('code')
            ->doNotGenerateSlugsOnUpdate()
            ->saveSlugsTo('slug')
            ->slugsShouldBeNoLongerThan(128);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function stats(): HasOne
    {
        return $this->hasOne(OfferStats::class);
    }

    public function timeSeries(): HasMany
    {
        return $this->hasMany(OfferTimeSeries::class);
    }

    public function offerCampaign(): BelongsTo
    {
        return $this->belongsTo(OfferCampaign::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Discounts\OfferAllowance>|\Illuminate\Database\Eloquent\Builder
     */
    public function offerAllowances(): HasMany
    {
        return $this->hasMany(OfferAllowance::class);
    }

    public function customerList(): HasMany
    {
        return $this->hasMany(OfferHasCustomer::class);
    }

    public function hasCustomerList(): bool
    {
        return (bool) data_get($this->settings, 'has_customer_list', false);
    }

    public function hasUniqueCustomerCodes(): bool
    {
        return (bool) data_get($this->settings, 'unique_customer_codes', false);
    }

    public function targetCollectionIds(): array
    {
        return $this->offerAllowances()->where('target_type', OfferAllowanceTargetTypeEnum::ALL_PRODUCTS_IN_COLLECTION)->pluck('target_id')->all();
    }

    /**
     * @return array<int, int>
     */
    public function triggerCategoryIds(): array
    {
        if ($this->trigger_type != 'ProductCategory') {
            return [];
        }

        return Arr::get($this->trigger_data, 'category_ids') ?: [$this->trigger_id];
    }

    public function hydratesCatalogueOffersData(): bool
    {
        return $this->trigger_type == 'ProductCategory' || $this->isProductPercentageOffDiscount() || $this->targetCollectionIds() !== [];
    }

    public function isProductPercentageOffDiscount(): bool
    {
        if ($this->trigger_type != 'Product') {
            return false;
        }

        return $this->offerAllowances()
            ->whereNotNull('data->percentage_off')
            ->exists();
    }

    public function transactions(): BelongsToMany
    {
        return $this->belongsToMany(Transaction::class, 'transaction_has_offer_allowances');
    }

    public function invoiceTransactions(): BelongsToMany
    {
        return $this->belongsToMany(InvoiceTransaction::class, 'invoice_transaction_has_offer_allowances');
    }

    public function trigger(): MorphTo
    {
        return $this->morphTo();
    }


    public function toSearchableArray(): array
    {
        return [
            'id'         => (string)$this->id,
            'group_id'   => $this->group_id,
            'shop_id'    => $this->shop_id,
            'code'       => $this->code,
            'name'       => (string)$this->name,
            'state'      => $this->state->value,
            'created_at' => $this->created_at?->timestamp ?? 0,
        ];
    }

}
