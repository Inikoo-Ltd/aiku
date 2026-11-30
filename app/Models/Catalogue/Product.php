<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 08 Apr 2024 09:52:43 Central Indonesia Time, Bali Office, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Catalogue;

use App\Actions\Web\Webpage\Hydrators\HydrateIsInWebsite;
use App\Actions\Search\SearchCatalogue;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\Product\ProductTradeConfigEnum;
use App\Enums\Catalogue\Product\ProductUnitRelationshipType;
use App\Models\Comms\BackInStockReminder;
use App\Models\CRM\Customer;
use App\Models\CRM\Favourite;
use App\Models\Dropshipping\Bundle;
use App\Models\Dropshipping\Portfolio;
use App\Models\Goods\TradeUnit;
use App\Models\Helpers\Brand;
use App\Models\Helpers\Currency;
use App\Models\Helpers\Media;
use App\Models\Helpers\Tag;
use App\Models\Inventory\OrgStock;
use App\Models\Masters\MasterAsset;
use App\Models\Reviews\ProductReviewStat;
use App\Models\Reviews\Review;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasAttachments;
use App\Models\Traits\HasEffectiveStockPackedIn;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasImage;
use App\Models\Traits\HasSearch;
use App\Models\Web\ModelHasContent;
use App\Models\Web\Webpage;
use App\Models\Web\WebpageHasProduct;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int|null $shop_id
 * @property int|null $asset_id
 * @property int|null $family_id
 * @property int|null $sub_department_id
 * @property int|null $department_id
 * @property bool $is_main
 * @property ProductStatusEnum $status
 * @property ProductStateEnum $state
 * @property ProductTradeConfigEnum $trade_config
 * @property string $slug
 * @property string $code
 * @property string|null $name
 * @property string|null $description
 * @property numeric|null $price
 * @property numeric $units
 * @property string $unit
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property int $currency_id
 * @property int|null $current_historic_asset_id
 * @property int|null $gross_weight outer weight including packing, grams
 * @property int|null $marketing_weight to be shown in website, grams
 * @property string|null $barcode mirror from trade_unit
 * @property numeric|null $rrp RRP per outer
 * @property int|null $image_id
 * @property ProductUnitRelationshipType|null $unit_relationship_type
 * @property int|null $available_quantity outer available quantity for sale
 * @property int $available_quantity_elsewhere part of available_quantity only another company's warehouse holds (INI-485)
 * @property numeric $variant_ratio
 * @property bool $variant_is_visible
 * @property int|null $main_product_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $fetched_at
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $deleted_at
 * @property string|null $source_id
 * @property string|null $historic_source_id
 * @property bool $is_for_sale For-sale products including out of stock
 * @property int|null $exclusive_for_customer_id
 * @property int|null $webpage_id
 * @property string|null $url
 * @property array<array-key, mixed> $web_images
 * @property int|null $top_seller
 * @property string|null $description_title
 * @property string|null $description_extra
 * @property string|null $un_number
 * @property string|null $un_class
 * @property string|null $packing_group
 * @property string|null $proper_shipping_name
 * @property string|null $hazard_identification_number
 * @property string|null $gpsr_manufacturer
 * @property string|null $gpsr_eu_responsible
 * @property string|null $gpsr_warnings
 * @property string|null $gpsr_manual
 * @property string|null $gpsr_class_category_danger
 * @property string|null $gpsr_class_languages
 * @property bool $pictogram_toxic
 * @property bool $pictogram_corrosive
 * @property bool $pictogram_explosive
 * @property bool $pictogram_flammable
 * @property bool $pictogram_gas
 * @property bool $pictogram_environment
 * @property bool $pictogram_health
 * @property bool $pictogram_oxidising
 * @property bool $pictogram_danger
 * @property array<array-key, mixed>|null $marketing_dimensions
 * @property int|null $front_image_id
 * @property int|null $34_image_id
 * @property int|null $left_image_id
 * @property int|null $right_image_id
 * @property int|null $back_image_id
 * @property int|null $top_image_id
 * @property int|null $bottom_image_id
 * @property int|null $size_comparison_image_id
 * @property string|null $video_url
 * @property string|null $cpnp_number
 * @property string|null $country_of_origin
 * @property string|null $tariff_code
 * @property int|null $customs_trade_unit_id
 * @property string|null $duty_rate
 * @property string|null $hts_us
 * @property string|null $marketing_ingredients
 * @property string|null $price_updated_at
 * @property Carbon|null $available_quantity_updated_at
 * @property string|null $images_updated_at
 * @property array<array-key, mixed>|null $name_i8n
 * @property array<array-key, mixed>|null $description_i8n
 * @property array<array-key, mixed>|null $description_title_i8n
 * @property array<array-key, mixed>|null $description_extra_i8n
 * @property bool $is_single_trade_unit Indicates if the product has a single trade unit
 * @property int|null $master_product_id
 * @property Carbon|null $mark_for_discontinued_at
 * @property Carbon|null $discontinued_at
 * @property int|null $lifestyle_image_id
 * @property bool|null $bucket_images images following the buckets
 * @property int|null $art1_image_id
 * @property int|null $art2_image_id
 * @property int|null $art3_image_id
 * @property int|null $art4_image_id
 * @property int|null $art5_image_id
 * @property bool|null $is_name_reviewed
 * @property bool|null $is_description_title_reviewed
 * @property bool|null $is_description_reviewed
 * @property bool|null $is_description_extra_reviewed
 * @property bool|null $is_gpsr_warnings_reviewed
 * @property bool|null $is_gpsr_manual_reviewed
 * @property string|null $out_of_stock_since
 * @property string|null $back_in_stock_since
 * @property string|null $estimated_back_in_stock_at
 * @property Carbon|null $first_available_at
 * @property int|null $estimated_to_be_delivered_quantity
 * @property int|null $origin_country_id
 * @property string|null $ufi_number
 * @property string|null $scpn_number
 * @property array<array-key, mixed>|null $offers_data
 * @property Carbon|null $not_for_sale_since
 * @property bool $not_for_sale_from_master
 * @property bool $not_for_sale_from_trade_unit
 * @property bool|null $is_unit_reviewed
 * @property int|null $variant_id
 * @property bool $is_variant_leader
 * @property bool $is_minion_variant
 * @property bool $has_live_webpage
 * @property string|null $marketplace_id
 * @property numeric|null $margin
 * @property string|null $marketplace_second_id
 * @property bool $is_bundle
 * @property bool|null $mismatch_with_master_detected
 * @property bool $not_follow_master_trade_units
 * @property int|null $index_under_family
 * @property bool $is_on_demand
 * @property bool $not_follow_master_prices
 * @property string|null $units_review
 * @property bool $is_in_website
 * @property bool $has_independent_units Units are set by hand instead of being read off the trade unit composition
 * @property bool $not_follow_master_media
 * @property bool $is_golden_product
 * @property bool $is_indivisible
 * @property bool $is_back_order Offered for pre-order while out of stock, dispatched when the next delivery arrives
 * @property bool $is_made_to_order Not stocked, ordered from the supplier when a customer buys it
 * @property string|null $pre_order_deposit_percentage Deposit taken at checkout on made-to-order lines, null uses the shop default
 * @property int|null $pre_order_lead_time_days Overrides the supplier's pre-order lead time
 * @property int|null $max_quantity_per_order
 * @property-read Media|null $art1Image
 * @property-read Media|null $art2Image
 * @property-read Media|null $art3Image
 * @property-read Media|null $art4Image
 * @property-read Media|null $art5Image
 * @property-read \App\Models\Catalogue\Asset|null $asset
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $attachments
 * @property-read LaravelCollection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Media|null $backImage
 * @property-read LaravelCollection<int, BackInStockReminder> $backInStockReminders
 * @property-read Media|null $bottomImage
 * @property-read LaravelCollection<int, Brand> $brands
 * @property-read Bundle|null $bundle
 * @property-read LaravelCollection<int, \App\Models\Catalogue\Collection> $collections
 * @property-read LaravelCollection<int, \App\Models\Catalogue\Collection> $containedByCollections
 * @property-read LaravelCollection<int, ModelHasContent> $contents
 * @property-read Currency $currency
 * @property-read \App\Models\Catalogue\HistoricAsset|null $currentHistoricProduct
 * @property-read \App\Models\Catalogue\ProductCategory|null $department
 * @property-read LaravelCollection<int, Customer> $exclusiveCustomers
 * @property-read Customer|null $exclusiveForCustomer
 * @property-read \App\Models\Catalogue\ProductCategory|null $family
 * @property-read LaravelCollection<int, Favourite> $favourites
 * @property-read Media|null $frontImage
 * @property-read array $translatable_columns_from
 * @property-read Group|null $group
 * @property-read \App\Models\Catalogue\HistoricAsset|null $historicAsset
 * @property-read LaravelCollection<int, \App\Models\Catalogue\HistoricAsset> $historicAssets
 * @property-read Media|null $image
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $images
 * @property-read Media|null $leftImage
 * @property-read Media|null $lifestyleImage
 * @property-read Product|null $mainProduct
 * @property-read MasterAsset|null $masterProduct
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $media
 * @property-read LaravelCollection<int, OrgStock> $orgStocks
 * @property-read Organisation $organisation
 * @property-read LaravelCollection<int, Portfolio> $portfolios
 * @property-read LaravelCollection<int, Product> $productVariants
 * @property-read ProductReviewStat|null $reviewStats
 * @property-read LaravelCollection<int, Review> $reviews
 * @property-read Media|null $rightImage
 * @property-read Media|null $seoImage
 * @property-read \App\Models\Catalogue\Shop|null $shop
 * @property-read Media|null $sizeComparisonImage
 * @property-read \App\Models\Catalogue\ProductStats|null $stats
 * @property-read \App\Models\Catalogue\ProductCategory|null $subDepartment
 * @property-read LaravelCollection<int, Tag> $tags
 * @property-read Media|null $threeQuarterImage
 * @property-read Media|null $topImage
 * @property-read LaravelCollection<int, TradeUnit> $tradeUnits
 * @property-read mixed $translations
 * @property-read \App\Models\Catalogue\Variant|null $variant
 * @property-read Webpage|null $webpage
 * @property-read LaravelCollection<int, WebpageHasProduct> $webpageHasProducts
 * @method static \Database\Factories\Catalogue\ProductFactory factory($count = null, $state = [])
 * @method static Builder<static>|Product newModelQuery()
 * @method static Builder<static>|Product newQuery()
 * @method static Builder<static>|Product onlyTrashed()
 * @method static Builder<static>|Product query()
 * @method static Builder<static>|Product visibleToCustomer(?int $customerId)
 * @method static Builder<static>|Product offeredToPartners()
 * @method static Builder<static>|Product sellableToCustomer(?int $customerId)
 * @method static Builder<static>|Product whereJsonContainsLocale(string $column, string $locale, ?mixed $value, string $operand = '=')
 * @method static Builder<static>|Product whereJsonContainsLocales(string $column, array $locales, ?mixed $value, string $operand = '=')
 * @method static Builder<static>|Product whereLocale(string $column, string $locale)
 * @method static Builder<static>|Product whereLocales(string $column, array $locales)
 * @method static Builder<static>|Product withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Product withoutTrashed()
 * @mixin \Eloquent
 */
class Product extends Model implements Auditable, HasMedia
{
    use SoftDeletes;
    use HasSlug;
    use InAssetModel;
    use HasEffectiveStockPackedIn;
    use HasHistory;
    use HasFactory;
    use HasImage;
    use HasTranslations;
    use HasAttachments;
    use HasSearch;
    protected static function booted(): void
    {
        static::saved(function (Product $product) {
            if ($product->wasChanged(['is_for_sale', 'is_variant_leader', 'is_minion_variant', 'webpage_id'])) {
                HydrateIsInWebsite::run($product);
            }

            if ($product->wasChanged(['code', 'name', 'is_for_sale', 'variant_id', 'is_variant_leader'])) {
                $product->reindexVariantLeaders();
            }
        });
    }

    public const array PRE_ORDER_FIELDS = [
        'is_back_order',
        'is_made_to_order',
        'pre_order_deposit_percentage',
        'pre_order_lead_time_days',
        'max_quantity_per_order',
    ];

    protected $guarded = [];

    public array $translatable = ['name_i8n', 'description_i8n', 'description_title_i8n', 'description_extra_i8n', 'gpsr_warnings_i8n', 'gpsr_manual_i8n'];


    protected $casts = [
        'units'                         => 'decimal:3',
        'variant_ratio'                 => 'decimal:3',
        'price'                         => 'decimal:2',
        'rrp'                           => 'decimal:2',
        'data'                          => 'array',
        'label_info'                    => 'array',
        'settings'                      => 'array',
        'web_images'                    => 'array',
        'marketing_dimensions'          => 'array',
        'variant_is_visible'            => 'boolean',
        'has_independent_units'         => 'boolean',
        'state'                         => ProductStateEnum::class,
        'status'                        => ProductStatusEnum::class,
        'trade_config'                  => ProductTradeConfigEnum::class,
        'unit_relationship_type'        => ProductUnitRelationshipType::class,
        'fetched_at'                    => 'datetime',
        'last_fetched_at'               => 'datetime',
        'available_quantity_updated_at' => 'datetime',
        'discontinued_at'               => 'datetime',
        'mark_for_discontinued_at'      => 'datetime',
        'cpnp_number'                   => 'string',
        'ufi_number'                    => 'string',
        'scpn_number'                   => 'string',
        'offers_data'                   => 'array',
        'not_for_sale_since'            => 'datetime',
        'first_available_at'            => 'datetime',
        'is_for_sale'                   => 'boolean',
        'not_for_sale_from_master'      => 'boolean',
        'mismatch_with_master_detected' => 'boolean',
        'is_on_demand'                  => 'boolean',
        'not_follow_master_prices'      => 'boolean',
        'not_follow_master_trade_units' => 'boolean',
        'not_follow_master_media'       => 'boolean',
        'independent_barcode'           => 'boolean',
        'is_golden_product'             => 'boolean',
        'is_indivisible'                => 'boolean',
        'is_back_order'                 => 'boolean',
        'is_made_to_order'              => 'boolean',
        'pre_order_deposit_percentage'  => 'decimal:2',
    ];

    protected $attributes = [
        'data'                 => '{}',
        'label_info'           => '{}',
        'settings'             => '{}',
        'web_images'           => '{}',
        'marketing_dimensions' => '{}',
        'offers_data'          => '{}',
    ];


    /**
     * INI-485. What the home warehouse alone holds: the customer figure less the part only another company's warehouse holds. TikTok is told this one, since TikTok orders never ship from another company.
     */
    public function homeAvailableQuantity(): ?int
    {
        return $this->available_quantity === null ? null : max(0, $this->available_quantity - (int) $this->available_quantity_elsewhere);
    }

    /**
     * INI-485 D6. Sold only from another company's warehouse: such stock sells the product but makes it new only when the shop says so.
     */
    public function isStockedOnlyElsewhere(): bool
    {
        return $this->available_quantity_elsewhere > 0
            && $this->available_quantity <= $this->available_quantity_elsewhere
            && !$this->shop->stockElsewhereSetting('marks_new');
    }
    public function searchIndexShouldBeUpdated(): bool
    {
        return $this->wasRecentlyCreated
            || $this->wasChanged([
                'code',
                'name',
                'description',
                'description_extra',
                'name_i8n',
                'description_i8n',
                'state',
                'is_for_sale',
                'is_in_website',
                'is_on_demand',
                'barcode',
                'variant_id',
                'is_variant_leader',
                'web_images',
                'created_at'
            ]);
    }


    public function toSearchableArray(): array
    {
        return [
            'id'                => (string)$this->id,
            'shop_id'           => $this->shop_id,
            'code'              => $this->code,
            'name'              => (string)$this->name,
            'description'       => (string)$this->description,
            'description_extra' => (string)$this->description_extra,
            'name_translations'        => SearchCatalogue::searchableTranslations($this->getTranslations('name_i8n')),
            'description_translations' => SearchCatalogue::searchableTranslations($this->getTranslations('description_i8n')),
            'state'             => $this->state->value,
            'is_for_sale'       => $this->is_for_sale,
            'is_in_website'     => (bool) $this->is_in_website,
            'barcode'           => (string) $this->barcode,
            'variant_codes'     => $this->searchableVariantCodes(),
            'is_on_demand'      => $this->is_on_demand,
            'image'             => json_encode(Arr::get($this->web_images, 'main.gallery')),
            'created_at'        => is_string($this->created_at) ? Carbon::parse($this->created_at)->timestamp : $this->created_at->timestamp,
        ];
    }

    /**
     * The leader of a variant group carries the codes and names of its other options, so searching
     * any option's code finds the leader page those options are sold from.
     */
    public function reindexVariantLeaders(): void
    {
        $variantIds = array_filter(array_unique([$this->variant_id, $this->getOriginal('variant_id')]));
        if (!$variantIds) {
            return;
        }

        Product::whereIn('variant_id', $variantIds)
            ->where('is_variant_leader', true)
            ->where('id', '!=', $this->id)
            ->get()
            ->searchable();
    }

    public function searchableVariantCodes(): string
    {
        if (!$this->is_variant_leader || !$this->variant_id) {
            return '';
        }

        return Product::where('variant_id', $this->variant_id)
            ->where('id', '!=', $this->id)
            ->where('is_for_sale', true)
            ->orderBy('code')
            ->get(['code', 'name'])
            ->map(fn (Product $option) => trim($option->code.' '.$option->name))
            ->implode(' | ');
    }

    public function generateTags(): array
    {
        return [
            'catalogue',
        ];
    }

    protected array $auditInclude = [
        'code',
        'name',
        'description',
        'status',
        'state',
        'trade_config',
        'price',
        'rrp',
        'currency_id',
        'units',
        'unit',
        'is_auto_assign',
        'auto_assign_trigger',
        'auto_assign_subject',
        'auto_assign_subject_type',
        'auto_assign_status',
        'is_main',
        'is_on_demand',
        'not_follow_master_prices',
        'not_follow_master_media',
        'not_follow_master_trade_units',
        'is_golden_product',
        'is_indivisible',
        'barcode',
        'independent_barcode',
        'is_for_sale',
        'exclusive_for_customer_id',
        'is_back_order',
        'is_made_to_order',
        'pre_order_deposit_percentage',
        'pre_order_lead_time_days',
        'max_quantity_per_order',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return $this->code.'-'.$this->shop->code;
            })
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate()
            ->slugsShouldBeNoLongerThan(128);
    }

    public function stats(): HasOne
    {
        return $this->hasOne(ProductStats::class);
    }

    public function reviewStats(): HasOne
    {
        return $this->hasOne(ProductReviewStat::class);
    }

    public function contents(): MorphMany
    {
        return $this->morphMany(ModelHasContent::class, 'model');
    }

    public function orgStocks(): BelongsToMany
    {
        return $this->belongsToMany(
            OrgStock::class,
            'product_has_org_stocks',
        )->withPivot(['quantity', 'notes'])->withTimestamps();
    }

    public function tradeUnits(): MorphToMany
    {
        return $this->morphToMany(TradeUnit::class, 'model', 'model_has_trade_units')->withPivot(['quantity', 'notes'])->withTimestamps();
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'model', 'model_has_tags')->withTimestamps();
    }

    public function brands(): MorphToMany
    {
        return $this->morphToMany(Brand::class, 'model', 'model_has_brands');
    }

    public function brand(): ?Brand
    {
        /** @var Brand $brand */
        $brand = $this->relationLoaded('brands') ? $this->brands->first() : $this->brands()->first();

        return $brand;
    }

    public function productVariants(): HasMany
    {
        return $this->hasMany(Product::class, 'main_product_id');
    }

    public function mainProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'main_product_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'department_id');
    }

    /**
     * The name on a document in another language. A product renamed since its name was put on the document, or
     * without a translation, keeps that name. A null locale is the shop's own language.
     */
    public function nameIn(?string $locale, ?string $documentName): ?string
    {
        if (!$locale || $documentName !== $this->name) {
            return $documentName;
        }

        $translation = $this->getTranslation('name_i8n', $locale, false);

        return filled($translation) ? $translation : $documentName;
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function getGpsrEuResponsibleOverride(): ?string
    {
        $tradeUnits = $this->tradeUnits;

        return $tradeUnits->count() === 1 ? $tradeUnits->first()->gpsr_eu_responsible : null;
    }

    public function getEffectiveGpsrEuResponsible(): ?string
    {
        return $this->getGpsrEuResponsibleOverride() ?: Organisation::formatGpsrOperator($this->organisation->getGpsrResponsiblePerson('eu'));
    }

    public function subDepartment(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'sub_department_id');
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'family_id');
    }

    public function collections(): MorphToMany
    {
        return $this->morphToMany(Collection::class, 'model', 'model_has_collections')->withTimestamps();
    }

    public function webpage(): MorphOne
    {
        return $this->morphOne(Webpage::class, 'model');
    }

    public function portfolios(): MorphMany
    {
        return $this->morphMany(Portfolio::class, 'item');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'product_id');
    }

    public function favourites(): HasMany
    {
        return $this->hasMany(Favourite::class);
    }

    public function webpageHasProducts(): HasMany
    {
        return $this->hasMany(WebpageHasProduct::class);
    }

    public function backInStockReminders(): HasMany
    {
        return $this->hasMany(BackInStockReminder::class);
    }

    public function tradeUnitTagsViaTradeUnits(): LaravelCollection
    {
        return Tag::whereHas('tradeUnits', function ($query) {
            $query->whereIn('trade_units.id', $this->tradeUnits()->pluck('trade_units.id'));
        })->get();
    }

    public function getBrand(): ?Brand
    {
        return Brand::whereHas('tradeUnits', function ($query) {
            $query->whereIn('trade_units.id', $this->tradeUnits()->pluck('trade_units.id'));
        })->first();
    }

    public function exclusiveForCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Every customer allowed to buy this product. exclusive_for_customer_id holds the primary one
     * and marks the product as exclusive at all; this is the full list.
     */
    public function exclusiveCustomers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'product_has_exclusive_customers')
            ->withTimestamps();
    }

    /**
     * Products a given customer may see: everything public, plus the ones sold exclusively to them.
     * Pass null for an anonymous visitor, who sees only public products.
     */
    public function scopeVisibleToCustomer(Builder $query, ?int $customerId): Builder
    {
        return $query->where(function (Builder $query) use ($customerId) {
            $query->whereNotExists(function ($sub) {
                $sub->from('product_has_exclusive_customers')
                    ->whereColumn('product_has_exclusive_customers.product_id', 'products.id');
            });

            if ($customerId) {
                $query->orWhereExists(function ($sub) use ($customerId) {
                    $sub->from('product_has_exclusive_customers')
                        ->whereColumn('product_has_exclusive_customers.product_id', 'products.id')
                        ->where('product_has_exclusive_customers.customer_id', $customerId);
                });
            }
        });
    }

    /**
     * Products a given customer may be sold: everything on sale, plus the active products sold
     * exclusively to them. An exclusive product is not for sale because it is not shown on the
     * website, which says nothing about whether this customer can buy it.
     */
    public function scopeSellableToCustomer(Builder $query, ?int $customerId): Builder
    {
        return $query->where(function (Builder $query) use ($customerId) {
            $query->where('products.is_for_sale', true);

            if ($customerId) {
                $query->orWhere(function (Builder $query) use ($customerId) {
                    $query->whereIn('products.state', [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING])
                        ->whereExists(function ($sub) use ($customerId) {
                            $sub->from('product_has_exclusive_customers')
                                ->whereColumn('product_has_exclusive_customers.product_id', 'products.id')
                                ->where('product_has_exclusive_customers.customer_id', $customerId);
                        });
                });
            }
        });
    }

    /**
     * Products staff may put on an order for one of the group's partner companies: everything
     * active that is not private, plus the ranges private to the partner companies. Another
     * customer's private label is never offered to them.
     */
    public function scopeOfferedToPartners(Builder $query): Builder
    {
        return $query->whereIn('products.state', [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING])
            ->where(function (Builder $query) {
                $query->whereNotExists(function ($sub) {
                    $sub->from('product_has_exclusive_customers')
                        ->whereColumn('product_has_exclusive_customers.product_id', 'products.id');
                })->orWhereExists(function ($sub) {
                    $sub->from('product_has_exclusive_customers')
                        ->whereColumn('product_has_exclusive_customers.product_id', 'products.id')
                        ->whereIn('product_has_exclusive_customers.customer_id', function ($partners) {
                            $partners->from('org_partners')->whereNotNull('customer_id')->select('customer_id');
                        });
                });
            });
    }

    /**
     * Read from the pivot, never from exclusive_for_customer_id. Aurora rewrites that column on
     * every product fetch from its own single-customer field, and it holds nothing for the ranges
     * sold to the AW group companies, so trusting it would quietly make those products public.
     */
    public function isExclusive(): bool
    {
        return $this->exclusiveCustomers()->exists();
    }

    /**
     * Whether stock may be advertised on a customer's sales channel. Exclusive products (bundles and
     * private label ranges) never carry is_for_sale, that flag keeps them off the public site, yet the
     * customer they belong to must still receive their real stock.
     */
    public function isSellableThroughSalesChannels(): bool
    {
        if ($this->is_for_sale) {
            return true;
        }

        return (bool) $this->exclusive_for_customer_id
            && in_array($this->state, [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING]);
    }

    /**
     * isSellableThroughSalesChannels() as SQL over a joined products table, for listings of a
     * customer's own portfolio: there an exclusive product is theirs, so it is for sale to them.
     */
    public static function sellableThroughSalesChannelsSql(string $table = 'products'): string
    {
        return "($table.is_for_sale or ($table.exclusive_for_customer_id is not null and $table.state in ('"
            .ProductStateEnum::ACTIVE->value."', '".ProductStateEnum::DISCONTINUING->value."')))";
    }

    public function isExclusiveFor(?int $customerId): bool
    {
        if (!$this->isExclusive()) {
            return true;
        }

        if (!$customerId) {
            return false;
        }

        return $this->exclusiveCustomers()->whereKey($customerId)->exists();
    }

    public function containedByCollections(): MorphToMany
    {
        return $this->morphToMany(Collection::class, 'model', 'collection_has_models')
            ->withTimestamps();
    }

    public function currentHistoricProduct(): HasOne
    {
        return $this->hasOne(HistoricAsset::class, 'id', 'current_historic_asset_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function masterProduct(): BelongsTo
    {
        return $this->belongsTo(MasterAsset::class, 'master_product_id');
    }

    public function frontImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'front_image_id');
    }

    public function threeQuarterImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', '34_image_id');
    }

    public function leftImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'left_image_id');
    }

    public function rightImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'right_image_id');
    }

    public function backImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'back_image_id');
    }

    public function topImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'top_image_id');
    }

    public function bottomImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'bottom_image_id');
    }

    public function sizeComparisonImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'size_comparison_image_id');
    }

    public function lifestyleImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'lifestyle_image_id');
    }

    public function art1Image(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'art1_image_id');
    }

    public function art2Image(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'art2_image_id');
    }

    public function art3Image(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'art3_image_id');
    }

    public function art4Image(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'art4_image_id');
    }

    public function art5Image(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'art5_image_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_id');
    }

    public function dropshippingBasePrice(): float
    {
        return (float) ($this->rrp > 0 ? $this->rrp : $this->price);
    }

    public function bundle(): MorphOne
    {
        return $this->morphOne(Bundle::class, 'bundleable');
    }
}
