<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 25 Dec 2024 02:15:29 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Masters;

use App\Enums\Catalogue\HealthRankEnum;
use App\Enums\Masters\MasterAsset\MasterAssetProductsStatusEnum;
use App\Enums\Masters\MasterAsset\MasterAssetStocksStatusEnum;
use App\Enums\Masters\MasterAsset\MasterAssetTypeEnum;
use App\Models\Catalogue\Asset;
use App\Models\Catalogue\Product;
use App\Models\Goods\Stock;
use App\Models\Goods\TradeUnit;
use App\Models\Helpers\Brand;
use App\Models\Helpers\Currency;
use App\Models\Helpers\Media;
use App\Models\Helpers\Tag;
use App\Models\Reviews\MasterAssetReviewStat;
use App\Models\SysAdmin\Group;
use App\Models\Traits\HasEffectiveStockPackedIn;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasImage;
use App\Models\Traits\InMasterShop;
use Illuminate\Database\Eloquent\Collection as LaravelCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Spatie\Translatable\HasTranslations;
use App\Models\Traits\HasSearch;

/**
 * @property int $id
 * @property int $group_id
 * @property int|null $master_shop_id
 * @property int|null $master_family_id
 * @property int|null $master_sub_department_id
 * @property int|null $customs_trade_unit_id
 * @property int|null $master_department_id
 * @property MasterAssetTypeEnum $type
 * @property bool $is_main
 * @property bool $status
 * @property string $slug
 * @property string $code
 * @property string|null $name
 * @property string|null $description
 * @property numeric|null $price price per outer in grp currency
 * @property numeric $units
 * @property string|null $unit
 * @property array<array-key, mixed> $data
 * @property int|null $gross_weight outer weight including packing, grams
 * @property int|null $marketing_weight to be shown in website, grams
 * @property string|null $barcode mirror from trade_unit
 * @property numeric|null $rrp RRP per outer grp currency
 * @property int|null $image_id
 * @property numeric $variant_ratio
 * @property bool $variant_is_visible
 * @property int|null $main_master_asset_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $source_id
 * @property array<array-key, mixed>|null $name_i8n
 * @property array<array-key, mixed>|null $description_i8n
 * @property array<array-key, mixed>|null $description_title_i8n
 * @property array<array-key, mixed>|null $description_extra_i8n
 * @property bool $is_single_trade_unit Indicates if the master asset has a single trade unit
 * @property bool $in_process
 * @property bool $mark_for_discontinued
 * @property string|null $mark_for_discontinued_at
 * @property \Illuminate\Support\Carbon|null $discontinued_at
 * @property int|null $front_image_id
 * @property int|null $34_image_id
 * @property int|null $left_image_id
 * @property int|null $right_image_id
 * @property int|null $back_image_id
 * @property int|null $top_image_id
 * @property int|null $bottom_image_id
 * @property int|null $size_comparison_image_id
 * @property string|null $video_url
 * @property int|null $lifestyle_image_id
 * @property bool|null $bucket_images images following the buckets
 * @property string|null $description_title
 * @property string|null $description_extra
 * @property string|null $meta_description
 * @property int|null $seo_image_id
 * @property string|null $seo_image_url
 * @property string|null $seo_image_alt
 * @property int|null $art1_image_id
 * @property int|null $art2_image_id
 * @property int|null $art3_image_id
 * @property int|null $art4_image_id
 * @property int|null $art5_image_id
 * @property array<array-key, mixed>|null $marketing_dimensions
 * @property MasterAssetStocksStatusEnum|null $stocks_status
 * @property MasterAssetProductsStatusEnum|null $products_status
 * @property array<array-key, mixed>|null $offers_data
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
 * @property string|null $cpnp_number
 * @property string|null $scpn_number
 * @property string|null $ufi_number
 * @property string|null $country_of_origin
 * @property string|null $tariff_code
 * @property string|null $duty_rate
 * @property string|null $hts_us
 * @property string|null $marketing_ingredients
 * @property int|null $origin_country_id
 * @property bool|null $is_for_sale
 * @property bool $is_back_order
 * @property bool $is_made_to_order
 * @property string|null $pre_order_deposit_percentage
 * @property int|null $pre_order_lead_time_days
 * @property int|null $max_quantity_per_order
 * @property string|null $not_for_sale_since
 * @property bool $not_for_sale_from_trade_unit
 * @property array<array-key, mixed>|null $web_images
 * @property array<array-key, mixed> $tax_category
 * @property int|null $master_variant_id
 * @property bool $is_variant_leader
 * @property bool $is_minion_variant
 * @property bool $follow_trade_unit_media
 * @property bool $mismatch_detected Have a mismatch trade unit data (picking quantity, linked trade unit) with one or more of its children product
 * @property HealthRankEnum|null $health_rank
 * @property bool|null $mismatch_with_seeder_detected
 * @property int|null $index_under_master_family
 * @property bool $has_missing_child_description True when at least one linked product has a null or empty description
 * @property array<array-key, mixed> $master_prices
 * @property array<array-key, mixed> $master_rrps
 * @property string|null $units_review
 * @property string|null $price_review Set when the composition changed and the prices were not saved since
 * @property numeric|null $effective_cost avg cost across the organisations selling it, weighted by their outside sales (FIFO first, outliers left out), group currency, per outer; breakdown in data.effective_cost_breakdown
 * @property string|null $tax_preset Named tax preset this master follows (standard, food, ...); null is a custom map; tax_category holds the expansion the money path reads
 * @property bool $has_independent_units Units are set by hand instead of being read off the trade unit composition
 * @property bool $is_golden_product
 * @property bool $is_indivisible
 * @property-read Media|null $art1Image
 * @property-read Media|null $art2Image
 * @property-read Media|null $art3Image
 * @property-read Media|null $art4Image
 * @property-read Media|null $art5Image
 * @property-read LaravelCollection<int, Asset> $assets
 * @property-read LaravelCollection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Media|null $backImage
 * @property-read Media|null $bottomImage
 * @property-read Media|null $frontImage
 * @property-read array $translatable_columns_from
 * @property-read Group|null $group
 * @property-read Media|null $image
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $images
 * @property-read Media|null $leftImage
 * @property-read Media|null $lifestyleImage
 * @property-read MasterAsset|null $mainMasterProduct
 * @property-read \App\Models\Masters\MasterProductCategory|null $masterDepartment
 * @property-read \App\Models\Masters\MasterProductCategory|null $masterFamily
 * @property-read LaravelCollection<int, MasterAsset> $masterProductVariants
 * @property-read \App\Models\Masters\MasterShop|null $masterShop
 * @property-read \App\Models\Masters\MasterProductCategory|null $masterSubDepartment
 * @property-read \App\Models\Masters\MasterVariant|null $masterVariant
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $media
 * @property-read LaravelCollection<int, Product> $products
 * @property-read MasterAssetReviewStat|null $reviewStats
 * @property-read Media|null $rightImage
 * @property-read Media|null $seoImage
 * @property-read Media|null $sizeComparisonImage
 * @property-read \App\Models\Masters\MasterAssetStats|null $stats
 * @property-read LaravelCollection<int, Stock> $stocks
 * @property-read LaravelCollection<int, Tag> $tags
 * @property-read Media|null $threeQuarterImage
 * @property-read LaravelCollection<int, \App\Models\Masters\MasterAssetTimeSeries> $timeSeries
 * @property-read Media|null $topImage
 * @property-read LaravelCollection<int, TradeUnit> $tradeUnits
 * @property-read mixed $translations
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset whereJsonContainsLocale(string $column, string $locale, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset whereJsonContainsLocales(string $column, array $locales, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset whereLocale(string $column, string $locale)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset whereLocales(string $column, array $locales)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MasterAsset withoutTrashed()
 * @mixin \Eloquent
 */
class MasterAsset extends Model implements Auditable, HasMedia
{
    use HasSearch;
    use SoftDeletes;
    use HasSlug;
    use HasHistory;
    use HasImage;
    use HasTranslations;
    use InMasterShop;
    use HasEffectiveStockPackedIn;

    public array $translatable = ['name_i8n', 'description_i8n', 'description_title_i8n', 'description_extra_i8n', 'gpsr_warnings_i8n', 'gpsr_manual_i8n'];

    protected $guarded = [];

    protected $casts = [
        'type'                    => MasterAssetTypeEnum::class,
        'health_rank'             => HealthRankEnum::class,
        'marketing_dimensions'    => 'array',
        'variant_ratio'           => 'decimal:3',
        'price'                   => 'decimal:2',
        'rrp'                     => 'decimal:2',
        'data'                    => 'array',
        'label_info'              => 'array',
        'status'                  => 'boolean',
        'has_independent_units'   => 'boolean',
        'variant_is_visible'      => 'boolean',
        'is_golden_product'       => 'boolean',
        'is_indivisible'          => 'boolean',
        'fetched_at'              => 'datetime',
        'last_fetched_at'         => 'datetime',
        'discontinued_at'         => 'datetime',
        'stocks_status'           => MasterAssetStocksStatusEnum::class,
        'products_status'         => MasterAssetProductsStatusEnum::class,
        'offers_data'             => 'array',
        'web_images'              => 'array',
        'tax_category'            => 'array',
        'follow_trade_unit_media' => 'boolean',
        'is_back_order'           => 'boolean',
        'is_made_to_order'        => 'boolean',
        'pre_order_deposit_percentage' => 'decimal:2',
        'independent_barcode'     => 'boolean',
        'master_prices'           => 'array',
        'master_rrps'             => 'array',
    ];

    protected $attributes = [
        'data'          => '{}',
        'label_info'    => '{}',
        'offers_data'   => '{}',
        'web_images'    => '{}',
        'tax_category'  => '{}',
        'master_prices' => '{}',
        'master_rrps'   => '{}'
    ];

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
        'description_title',
        'description_extra',
        'status',
        'state',
        'price',
        'rrp',
        'unit',
        'is_main',
        'barcode',
        'independent_barcode',
        'is_for_sale',
        'follow_trade_unit_media',
        'is_golden_product',
        'is_indivisible',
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
                $suffix = $this->masterShop?->code;
                if (!$suffix) {
                    $suffix = $this->group->code;
                }

                return $this->code.'-'.$suffix;
            })
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate()
            ->slugsShouldBeNoLongerThan(128);
    }

    public function getPriceFromCurrency(Currency $currency): float
    {
        return data_get($this->master_prices, "$currency->code.value", 0);
    }

    public function getRrpFromCurrency(Currency $currency): float
    {
        return data_get($this->master_rrps, "$currency->code.value", 0);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'master_asset_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'master_product_id');
    }

    public function partnerPrices(): HasMany
    {
        return $this->hasMany(MasterAssetPartnerPrice::class);
    }

    public function masterProductVariants(): HasMany
    {
        return $this->hasMany(MasterAsset::class, 'main_master_product_id');
    }

    public function mainMasterProduct(): BelongsTo
    {
        return $this->belongsTo(MasterAsset::class, 'main_master_product_id');
    }

    public function masterDepartment(): BelongsTo
    {
        return $this->belongsTo(MasterProductCategory::class, 'master_department_id');
    }

    public function masterSubDepartment(): BelongsTo
    {
        return $this->belongsTo(MasterProductCategory::class, 'master_sub_department_id');
    }

    public function masterFamily(): BelongsTo
    {
        return $this->belongsTo(MasterProductCategory::class, 'master_family_id');
    }

    public function stats(): HasOne
    {
        return $this->hasOne(MasterAssetStats::class);
    }

    public function reviewStats(): HasOne
    {
        return $this->hasOne(MasterAssetReviewStat::class);
    }

    public function timeSeries(): HasMany
    {
        return $this->hasMany(MasterAssetTimeSeries::class);
    }

    public function stocks(): BelongsToMany
    {
        return $this->belongsToMany(
            Stock::class,
            'master_asset_has_stocks',
        )->withPivot(['quantity', 'notes'])->withTimestamps();
    }

    public function tradeUnits(): MorphToMany
    {
        return $this->morphToMany(TradeUnit::class, 'model', 'model_has_trade_units')->withPivot(['quantity', 'notes'])->withTimestamps();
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

    public function lifestyleImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'lifestyle_image_id');
    }

    public function bottomImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'bottom_image_id');
    }

    public function sizeComparisonImage(): HasOne
    {
        return $this->hasOne(Media::class, 'id', 'size_comparison_image_id');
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

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'model', 'model_has_tags')->withTimestamps();
    }

    public function tradeUnitTagsViaTradeUnits(): LaravelCollection
    {
        return Tag::whereHas('tradeUnits', function ($query) {
            $query->whereIn('trade_units.id', $this->tradeUnits()->pluck('trade_units.id'));
        })->get();
    }

    public function getStockPackedInByTradeUnit(): array
    {
        return DB::table('model_has_trade_units')
            ->where('model_type', 'Stock')
            ->whereIn('trade_unit_id', $this->tradeUnits->pluck('id'))
            ->pluck('quantity', 'trade_unit_id')
            ->toArray();
    }

    public function getBrand(): ?Brand
    {
        return Brand::whereHas('tradeUnits', function ($query) {
            $query->whereIn('trade_units.id', $this->tradeUnits()->pluck('trade_units.id'));
        })->first();
    }

    public function masterVariant(): BelongsTo
    {
        return $this->belongsTo(MasterVariant::class, 'master_variant_id');
    }


    public function toSearchableArray(): array
    {
        return [
            'id'             => (string)$this->id,
            'group_id'       => $this->group_id,
            'master_shop_id' => $this->master_shop_id,
            'code'           => $this->code,
            'name'           => (string)$this->name,
            'description'    => (string)$this->description,
            'state'          => $this->status ? 'active' : 'inactive',
            'created_at'     => $this->created_at?->timestamp ?? 0,
        ];
    }


    public function priceTips(): HasMany
    {
        return $this->hasMany(MasterAssetPriceTip::class);
    }

    public function competitorProducts(): HasMany
    {
        return $this->hasMany(MasterAssetCompetitorProduct::class);
    }
}
