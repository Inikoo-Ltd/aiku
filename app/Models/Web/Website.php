<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Tue, 18 Oct 2022 11:32:29 British Summer Time, Sheffield, UK
 *  Copyright (c) 2022, Raul A Perusquia Flores
 */

namespace App\Models\Web;

use App\Actions\Helpers\Images\GetPictureSources;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Website\WebsiteCloudflareStatusEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Enums\Web\Website\WebsiteTypeEnum;
use App\Models\Analytics\WebUserRequest;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Deployment;
use App\Models\Helpers\Media;
use App\Models\Helpers\Snapshot;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InShop;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Actions\Web\Website\BreakWebsiteIrisCache;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * App\Models\Web\Website
 *
 * @property int $id
 * @property string $slug
 * @property int $group_id
 * @property int $organisation_id
 * @property int $shop_id
 * @property WebsiteTypeEnum $type
 * @property string $code
 * @property string $name
 * @property WebsiteStateEnum $state
 * @property bool $status
 * @property string $domain
 * @property array<array-key, mixed> $settings
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $structure
 * @property array<array-key, mixed> $layout
 * @property array<array-key, mixed> $published_layout
 * @property int|null $unpublished_header_snapshot_id
 * @property int|null $live_header_snapshot_id
 * @property string|null $published_header_checksum
 * @property bool $header_is_dirty
 * @property int|null $unpublished_footer_snapshot_id
 * @property int|null $live_footer_snapshot_id
 * @property string|null $published_footer_checksum
 * @property bool $footer_is_dirty
 * @property int|null $current_layout_id
 * @property int|null $logo_id
 * @property \Illuminate\Support\Carbon|null $launched_at
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property int|null $storefront_id
 * @property string|null $cloudflare_zone_id
 * @property WebsiteCloudflareStatusEnum|null $cloudflare_status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $delete_comment
 * @property string|null $source_id
 * @property int|null $favicon_id
 * @property int|null $unpublished_menu_snapshot_id
 * @property int|null $live_menu_snapshot_id
 * @property string|null $published_menu_checksum
 * @property int|null $unpublished_department_snapshot_id
 * @property int|null $live_department_snapshot_id
 * @property string|null $published_department_checksum
 * @property int|null $unpublished_sub_department_snapshot_id
 * @property int|null $live_sub_department_snapshot_id
 * @property string|null $published_sub_department_checksum
 * @property int|null $unpublished_family_snapshot_id
 * @property int|null $live_family_snapshot_id
 * @property string|null $published_family_checksum
 * @property int|null $unpublished_product_snapshot_id
 * @property int|null $live_product_snapshot_id
 * @property string|null $published_product_checksum
 * @property int|null $unpublished_products_snapshot_id
 * @property int|null $live_products_snapshot_id
 * @property string|null $published_products_checksum
 * @property int|null $unpublished_collection_snapshot_id
 * @property int|null $live_collection_snapshot_id
 * @property string|null $published_collection_checksum
 * @property bool $is_migrating
 * @property bool $migrated
 * @property int|null $unpublished_sidebar_snapshot_id
 * @property int|null $live_sidebar_snapshot_id
 * @property string|null $published_sidebar_checksum
 * @property int|null $unpublished_families_overview_snapshot_id
 * @property int|null $live_families_overview_snapshot_id
 * @property string|null $published_families_overview_checksum
 * @property int|null $unpublished_family_description_snapshot_id
 * @property int|null $live_family_description_snapshot_id
 * @property string|null $published_family_description_checksum
 * @property int|null $landing_page_id
 * @property \Illuminate\Support\Carbon|null $last_visited_at
 * @property int|null $unpublished_department_description_snapshot_id
 * @property int|null $live_department_description_snapshot_id
 * @property string|null $published_department_description_checksum
 * @property string|null $cloudflare_token
 * @property array<array-key, mixed> $blocked_country_regions
 * @property-read Collection<int, \App\Models\Web\Announcement> $announcements
 * @property-read Collection<int, \App\Models\Web\WebsiteDialog> $websiteDialogs
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Collection<int, \App\Models\Web\Crawl> $crawls
 * @property-read Collection<int, Deployment> $deployments
 * @property-read Collection<int, \App\Models\Web\ExternalLink> $externalLinks
 * @property-read Media|null $favicon
 * @property-read Group|null $group
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $images
 * @property-read \App\Models\Web\Webpage|null $landingPage
 * @property-read Snapshot|null $liveCollectionSnapshot
 * @property-read Snapshot|null $liveDepartmentDescriptionSnapshot
 * @property-read Snapshot|null $liveDepartmentSnapshot
 * @property-read Snapshot|null $liveFamiliesOverviewSnapshot
 * @property-read Snapshot|null $liveFamilyDescriptionSnapshot
 * @property-read Snapshot|null $liveFamilySnapshot
 * @property-read Snapshot|null $liveFooterSnapshot
 * @property-read Snapshot|null $liveHeaderSnapshot
 * @property-read Snapshot|null $liveMenuSnapshot
 * @property-read Snapshot|null $liveProductSnapshot
 * @property-read Snapshot|null $liveProductsSnapshot
 * @property-read Snapshot|null $liveSidebarSnapshot
 * @property-read Snapshot|null $liveSnapshot
 * @property-read Snapshot|null $liveSubDepartmentSnapshot
 * @property-read Collection<int, \App\Models\Web\WebsiteLlmsTxt> $llmsTxt
 * @property-read Media|null $logo
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $media
 * @property-read Organisation $organisation
 * @property-read Collection<int, \App\Models\Web\Redirect> $redirects
 * @property-read Shop|null $shop
 * @property-read Collection<int, Snapshot> $snapshots
 * @property-read \App\Models\Web\Webpage|null $storefront
 * @property-read Collection<int, \App\Models\Web\WebsiteTimeSeries> $timeSeries
 * @property-read Snapshot|null $unpublishedCollectionSnapshot
 * @property-read Snapshot|null $unpublishedDepartmentDescriptionSnapshot
 * @property-read Snapshot|null $unpublishedDepartmentSnapshot
 * @property-read Snapshot|null $unpublishedFamiliesOverviewSnapshot
 * @property-read Snapshot|null $unpublishedFamilyDescriptionSnapshot
 * @property-read Snapshot|null $unpublishedFamilySnapshot
 * @property-read Snapshot|null $unpublishedFooterSnapshot
 * @property-read Snapshot|null $unpublishedHeaderSnapshot
 * @property-read Snapshot|null $unpublishedMenuSnapshot
 * @property-read Snapshot|null $unpublishedProductSnapshot
 * @property-read Snapshot|null $unpublishedProductsSnapshot
 * @property-read Snapshot|null $unpublishedSidebarSnapshot
 * @property-read Snapshot|null $unpublishedSubDepartmentSnapshot
 * @property-read Collection<int, \App\Models\Web\WebsiteVisitor> $visitors
 * @property-read Collection<int, \App\Models\Web\WebBlock> $webBlocks
 * @property-read \App\Models\Web\WebsiteStats|null $webStats
 * @property-read Collection<int, WebUserRequest> $webUserRequests
 * @property-read Collection<int, \App\Models\Web\Webpage> $webpages
 * @method static \Database\Factories\Web\WebsiteFactory factory($count = null, $state = [])
 * @method static Builder<static>|Website newModelQuery()
 * @method static Builder<static>|Website newQuery()
 * @method static Builder<static>|Website onlyTrashed()
 * @method static Builder<static>|Website query()
 * @method static Builder<static>|Website withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Website withoutTrashed()
 * @mixin Eloquent
 */
class Website extends Model implements Auditable, HasMedia
{
    use HasSlug;
    use SoftDeletes;
    use HasHistory;
    use HasFactory;
    use InShop;
    use InteractsWithMedia;

    /**
     * Settings the storefront renders from cache; a change to any of them has to invalidate
     * it or visitors keep the old behaviour for hours while the admin UI shows the new value.
     */
    public const DEFAULT_PRIVACY_POLICY_URL = 'https://aw-advantage.com/whatsapp-messaging-terms-of-service-privacy-policy-data-deletion';

    private const IRIS_CACHED_SETTINGS = [
        'google_tag_id',
        'google_tag_gateway_path',
        'webpage.show_price',
        'hreflang',
        'shopping_assistant.enabled',
        'shopping_assistant.name',
        'search_keep_exploring',
    ];

    protected static function booted(): void
    {
        static::saved(function (Website $website) {
            if (!$website->wasChanged(['settings', 'domain'])) {
                return;
            }

            // getOriginal() returns the already-cast new value for json columns, getRawOriginal
            // is the pre-save database value
            $previous = $website->getRawOriginal('settings');
            $previous = is_string($previous) ? json_decode($previous, true) : $previous;

            foreach (self::IRIS_CACHED_SETTINGS as $key) {
                if (data_get($previous, $key) !== data_get($website->settings, $key)) {
                    BreakWebsiteIrisCache::run($website);

                    return;
                }
            }

            if ($website->wasChanged('domain')) {
                BreakWebsiteIrisCache::run($website);
            }
        });
    }

    protected $casts = [
        'type'                    => WebsiteTypeEnum::class,
        'data'                    => 'array',
        'settings'                => 'array',
        'structure'               => 'array',
        'layout'                  => 'array',
        'published_layout'        => 'array',
        'blocked_country_regions' => 'array',
        'state'                   => WebsiteStateEnum::class,
        'status'                  => 'boolean',
        'cloudflare_status'       => WebsiteCloudflareStatusEnum::class,
        'launched_at'             => 'datetime',
        'closed_at'               => 'datetime',
        'fetched_at'              => 'datetime',
        'last_fetched_at'         => 'datetime',
        'last_visited_at'         => 'datetime',

    ];

    protected $attributes = [
        'data'                    => '{}',
        'settings'                => '{}',
        'structure'               => '{}',
        'layout'                  => '{}',
        'published_layout'        => '{}',
        'blocked_country_regions' => '{}',
    ];

    protected $guarded = [];

    protected $hidden = ['settings', 'cloudflare_token'];

    public function generateTags(): array
    {
        return [
            'websites'
        ];
    }

    protected array $auditInclude = [
        'code',
        'name',
        'domain',
        'state',
        'status',
    ];


    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('code')
            ->doNotGenerateSlugsOnUpdate()
            ->saveSlugsTo('slug');
    }

    public function webpages(): HasMany
    {
        return $this->hasMany(Webpage::class);
    }

    public function webStats(): HasOne
    {
        return $this->hasOne(WebsiteStats::class);
    }

    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Webpage::class, 'storefront_id');
    }

    public function landingPage(): HasOne
    {
        return $this->hasOne(Webpage::class, 'id', 'landing_page_id');
    }

    public function loginPage(): HasOne
    {
        return $this->hasOne(Webpage::class, 'id', 'login_page_id');
    }

    public function registerPage(): HasOne
    {
        return $this->hasOne(Webpage::class, 'id', 'register_page_id');
    }

    public function registerDashboardPage(): HasOne
    {
        return $this->hasOne(Webpage::class, 'id', 'register_dashboard_page_id');
    }

    public function forgotPasswordPage(): HasOne
    {
        return $this->hasOne(Webpage::class, 'id', 'forgot_password_page_id');
    }

    public function blogDashboardPage(): HasOne
    {
        return $this->hasOne(Webpage::class, 'id', 'blog_dashboard_page_id');
    }

    public function newInPage(): HasOne
    {
        return $this->hasOne(Webpage::class, 'id', 'new_in_page_id');
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_id');
    }

    public function favicon(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'favicon_id');
    }

    public function imageSources($width = 800, $height = 800)
    {
        if ($this->logo) {
            $avatarThumbnail = $this->logo->getImage()->resize($width, $height);

            return GetPictureSources::run($avatarThumbnail);
        }

        return null;
    }

    public function faviconSources($width = 0, $height = 0)
    {
        if ($this->favicon) {
            $avatarThumbnail = $this->favicon->getImage()->resize($width, $height);

            return GetPictureSources::run($avatarThumbnail);
        }

        return null;
    }

    public function images(): MorphToMany
    {
        return $this->morphToMany(Media::class, 'model', 'model_has_media');
    }

    public function snapshots(): MorphMany
    {
        return $this->morphMany(Snapshot::class, 'parent');
    }

    public function unpublishedHeaderSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_header_snapshot_id');
    }

    public function liveHeaderSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_header_snapshot_id');
    }

    public function unpublishedFooterSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_footer_snapshot_id');
    }

    public function liveFooterSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_footer_snapshot_id');
    }

    public function unpublishedMenuSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_menu_snapshot_id');
    }

    public function liveMenuSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_menu_snapshot_id');
    }

    public function unpublishedSidebarSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_sidebar_snapshot_id');
    }

    public function liveSidebarSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_sidebar_snapshot_id');
    }

    public function unpublishedCollectionSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_collection_snapshot_id');
    }

    public function liveCollectionSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_collection_snapshot_id');
    }

    public function unpublishedDepartmentSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_department_snapshot_id');
    }

    public function liveDepartmentSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_department_snapshot_id');
    }

    public function unpublishedSubDepartmentSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_sub_department_snapshot_id');
    }

    public function liveSubDepartmentSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_sub_department_snapshot_id');
    }

    public function unpublishedFamilySnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_family_snapshot_id');
    }

    public function liveFamilySnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_family_snapshot_id');
    }

    public function unpublishedProductSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_product_snapshot_id');
    }

    public function liveProductSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_product_snapshot_id');
    }

    public function unpublishedProductsSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_products_snapshot_id');
    }

    public function liveProductsSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_products_snapshot_id');
    }

    public function unpublishedFamiliesOverviewSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_families_overview_snapshot_id');
    }

    public function liveFamiliesOverviewSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_families_overview_snapshot_id');
    }

    public function unpublishedFamilyDescriptionSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_family_description_snapshot_id');
    }

    public function liveFamilyDescriptionSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_family_description_snapshot_id');
    }

    public function unpublishedDepartmentDescriptionSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'unpublished_department_description_snapshot_id');
    }

    public function liveDepartmentDescriptionSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_department_description_snapshot_id');
    }

    public function liveSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'live_snapshot_id');
    }

    public function deployments(): MorphMany
    {
        return $this->morphMany(Deployment::class, 'model');
    }

    public function getUrl(): string
    {
        $scheme = app()->environment('production') ? 'https' : 'http';


        if (app()->environment('local')) {
            if ($this->shop->type == ShopTypeEnum::DROPSHIPPING) {
                return 'https://ds.test';
            } elseif ($this->shop->type == ShopTypeEnum::FULFILMENT) {
                return 'https://fulfilment.test';
            } elseif ($this->shop->type == ShopTypeEnum::B2B) {
                return 'https://ecom.test';
            }
        }

        return $scheme.'://'.$this->domain;
    }

    public function getPrivacyPolicyUrl(): string
    {
        return Arr::get($this->settings, 'privacy_policy_url') ?: self::DEFAULT_PRIVACY_POLICY_URL;
    }

    public function getTermsAndConditionsUrl(): ?string
    {
        return $this->webpages()
            ->where('sub_type', WebpageSubTypeEnum::TERMS_AND_CONDITIONS)
            ->where('state', WebpageStateEnum::LIVE)
            ->orderBy('id')
            ->first()
            ?->getCanonicalUrl();
    }

    public function webBlocks(): MorphMany
    {
        return $this->morphMany(WebBlock::class, 'model');
    }

    public function redirects(): HasMany
    {
        return $this->hasMany(Redirect::class);
    }

    public function externalLinks()
    {
        return $this->belongsToMany(ExternalLink::class, 'web_block_has_external_link')
            ->withPivot('webpage_id', 'web_block_id', 'show')
            ->withTimestamps();
    }

    public function timeSeries(): HasMany
    {
        return $this->hasMany(WebsiteTimeSeries::class);
    }

    public function getFullUrl(): string
    {
        return match (app()->environment()) {
            'production' => 'https://'.$this->domain.'/app',
            'staging' => 'https://canary.'.$this->domain.'/app',
            default => match ($this->shop->type) {
                ShopTypeEnum::DROPSHIPPING => 'https://ds.test/app',
                default => 'https://fulfilment.test/app'
            }
        };
    }

    public function webUserRequests(): HasMany
    {
        return $this->hasMany(WebUserRequest::class);
    }

    public function visitors(): HasMany
    {
        return $this->hasMany(WebsiteVisitor::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }

    public function websiteDialogs(): HasMany
    {
        return $this->hasMany(WebsiteDialog::class);
    }

    public function crawls(): HasMany
    {
        return $this->hasMany(Crawl::class);
    }

    public function crawlSchedule(): HasOne
    {
        return $this->hasOne(CrawlSchedule::class);
    }

    public function seoSite(): HasOne
    {
        return $this->hasOne(SeoSite::class);
    }

    public function llmsTxt(): HasMany
    {
        return $this->hasMany(WebsiteLlmsTxt::class);
    }

    public function activeLlmsTxt(): ?WebsiteLlmsTxt
    {
        return WebsiteLlmsTxt::getActiveForWebsite($this);
    }

}
