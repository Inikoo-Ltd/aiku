<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Apr 2024 06:43:05 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Catalogue;

use App\Enums\Catalogue\Collection\CollectionProductsStatusEnum;
use App\Enums\Catalogue\Collection\CollectionStateEnum;
use App\Enums\Catalogue\HealthRankEnum;
use App\Models\Masters\MasterCollection;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasHistory;
use App\Models\Traits\HasImage;
use App\Models\Traits\InShop;
use App\Models\Web\Webpage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use App\Models\Traits\HasSearch;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property string $code
 * @property string|null $name
 * @property string|null $description
 * @property int|null $image_id
 * @property int|null $shop_id
 * @property array<array-key, mixed> $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property string|null $delete_comment
 * @property CollectionStateEnum $state
 * @property string|null $source_id
 * @property string|null $fetched_at
 * @property string|null $last_fetched_at
 * @property int|null $webpage_id
 * @property string|null $url
 * @property array<array-key, mixed> $web_images
 * @property int|null $master_collection_id
 * @property string|null $description_title
 * @property string|null $description_extra
 * @property CollectionProductsStatusEnum $products_status
 * @property array<array-key, mixed>|null $offers_data
 * @property Carbon|null $inactivated_at
 * @property array<array-key, mixed>|null $name_i8n
 * @property array<array-key, mixed>|null $description_i8n
 * @property array<array-key, mixed>|null $description_title_i8n
 * @property array<array-key, mixed>|null $description_extra_i8n
 * @property HealthRankEnum|null $health_rank
 * @property bool $is_in_website
 * @property bool $not_follow_master_items
 * @property bool $not_follow_master_content
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Collection> $collections
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Catalogue\ProductCategory> $families
 * @property-read Group|null $group
 * @property-read \App\Models\Helpers\Media|null $image
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $images
 * @property-read MasterCollection|null $masterCollection
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read \App\Models\Catalogue\CollectionsOrderingStats|null $orderingStats
 * @property-read Organisation $organisation
 * @property-read Model|\Eloquent $parent
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Catalogue\ProductCategory> $parentDepartments
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Catalogue\Shop> $parentShops
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Catalogue\ProductCategory> $parentSubDepartments
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Catalogue\Product> $products
 * @property-read \App\Models\Helpers\Media|null $seoImage
 * @property-read \App\Models\Catalogue\Shop|null $shop
 * @property-read \App\Models\Catalogue\CollectionStats|null $stats
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Catalogue\CollectionTimeSeries> $timeSeries
 * @property-read Webpage|null $webpage
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Collection newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Collection newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Collection onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Collection query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Collection withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Collection withoutTrashed()
 * @mixin \Eloquent
 */
class Collection extends Model implements Auditable, HasMedia
{
    use HasSlug;
    use SoftDeletes;
    use HasHistory;
    use InShop;
    use HasImage;
    use HasSearch;

    private const int MAX_SMALLINT_ID = 32767;

    protected static function booted(): void
    {
        static::saved(function (Collection $collection) {
            if ($collection->wasChanged('webpage_id')) {
                \App\Actions\Web\Webpage\Hydrators\HydrateIsInWebsite::run($collection);
            }
        });
    }

    protected $guarded = [];

    protected $casts = [
        'data'            => 'array',
        'web_images'      => 'array',
        'state'           => CollectionStateEnum::class,
        'health_rank'     => HealthRankEnum::class,
        'products_status' => CollectionProductsStatusEnum::class,
        'offers_data'     => 'array',
        'inactivated_at'  => 'datetime',

        'name_i8n'              => 'array',
        'description_i8n'       => 'array',
        'description_title_i8n' => 'array',
        'description_extra_i8n' => 'array',

        'not_follow_master_items'   => 'boolean',
        'not_follow_master_content' => 'boolean',
    ];

    protected $attributes = [
        'data'        => '{}',
        'web_images'  => '{}',
        'offers_data' => '{}',
    ];

    protected array $auditInclude = [
        'code',
        'name',
        'description',
        'description_title',
        'description_extra',
        'state',
        'url',
        'is_in_website',
        'not_follow_master_items',
        'not_follow_master_content',
    ];

    public function toSearchableArray(): array
    {
        return [
            'id'                => (string)$this->id,
            'shop_id'           => $this->shop_id,
            'code'              => $this->code,
            'name'              => (string)$this->name,
            'description'       => (string)$this->description,
            'state'             => $this->state->value,
            'is_in_website'     => (bool) $this->is_in_website,
            'image'             => json_encode(Arr::get($this->web_images, 'main.thumbnail')),
            'created_at'   => is_string($this->created_at) ? Carbon::parse($this->created_at)->timestamp : $this->created_at->timestamp,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field === 'id' && (int) $value > self::MAX_SMALLINT_ID) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('code')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate()
            ->slugsShouldBeNoLongerThan(128);
    }

    public function parent(): MorphTo
    {
        return $this->morphTo();
    }

    public function stats(): HasOne
    {
        return $this->hasOne(CollectionStats::class);
    }

    public function orderingStats(): HasOne
    {
        return $this->hasOne(CollectionsOrderingStats::class);
    }

    public function parentShops(): MorphToMany
    {
        return $this->morphedByMany(Shop::class, 'model', 'model_has_collections')->withTimestamps();
    }

    public function parentDepartments(): MorphToMany
    {
        return $this->morphedByMany(ProductCategory::class, 'model', 'model_has_collections')
            ->wherePivot('type', 'department')
            ->withTimestamps();
    }

    public function parentSubDepartments(): MorphToMany
    {
        return $this->morphedByMany(ProductCategory::class, 'model', 'model_has_collections')
            ->wherePivot('type', 'sub_department')
            ->withTimestamps();
    }

    // Warning this includes both direct products and products in families
    public function products(): MorphToMany
    {
        return $this->morphedByMany(Product::class, 'model', 'collection_has_models')
            ->withTimestamps()->withPivot('type', 'position');
    }

    public function families(): MorphToMany
    {
        return $this->morphedByMany(ProductCategory::class, 'model', 'collection_has_models')
            ->withTimestamps()->withPivot('position');
    }

    public function collections(): MorphToMany
    {
        return $this->morphedByMany(Collection::class, 'model', 'collection_has_models')
            ->withTimestamps();
    }


    public function webpage(): MorphOne
    {
        return $this->morphOne(Webpage::class, 'model');
    }

    public function timeSeries(): HasMany
    {
        return $this->hasMany(CollectionTimeSeries::class);
    }

    public function masterCollection(): BelongsTo
    {
        return $this->belongsTo(MasterCollection::class);
    }

    // Families and products attached to this collection mirror the master collection
    public function followsMasterItems(): bool
    {
        return $this->master_collection_id && !$this->not_follow_master_items;
    }

    public function followsMasterWebsiteOrder(): bool
    {
        return $this->master_collection_id && data_get($this->shop->settings, 'catalog.collection_product_order_follow_master', true);
    }

    // Name and descriptions follow (and translate) the master collection
    public function followsMasterContent(): bool
    {
        return $this->master_collection_id && !$this->not_follow_master_content;
    }

}
