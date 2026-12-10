<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use App\Actions\Web\Seo\FetchDomainKeywords;
use App\Actions\Web\Seo\StoreSerpResult;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Enums\Web\Seo\SeoSitePlanEnum;
use App\Enums\Web\Seo\SeoSiteStatusEnum;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A website SEO works on, internal (ours) or external (client, prospect, competitor).
 *
 * @property int $id
 * @property int $group_id
 * @property string $domain
 * @property SeoSiteOwnershipEnum $ownership
 * @property SeoSiteStatusEnum $status
 * @property SeoSitePlanEnum|null $plan
 * @property string|null $country_code
 * @property string|null $language_code
 * @property int|null $website_id
 * @property int|null $shop_id
 * @property array $brand_terms
 * @property array|null $ai_brand_names
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Group $group
 * @property-read Website|null $website
 * @property-read Shop|null $shop
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoCompetitor> $competitors
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoAudit> $audits
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSite newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSite newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSite query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSite onSchedule()
 * @mixin \Eloquent
 */
class SeoSite extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'brand_terms' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'ownership'   => SeoSiteOwnershipEnum::class,
            'status'      => SeoSiteStatusEnum::class,
            'plan'        => SeoSitePlanEnum::class,
            'brand_terms'    => 'array',
            'ai_brand_names' => 'array',
        ];
    }

    /**
     * Our own domains, active or closed: links between them never count as external.
     *
     * @return array<int, string>
     */
    public static function ownDomains(): array
    {
        return static::where('ownership', SeoSiteOwnershipEnum::INTERNAL)->pluck('domain')
            ->map(fn ($domain) => StoreSerpResult::normaliseDomain($domain))->filter()->unique()->values()->all();
    }

    /**
     * The SEO site of a shop or a website, for code that still writes shop_id / website_id.
     */
    public static function idFor(?int $shopId = null, ?int $websiteId = null): ?int
    {
        return match (true) {
            $websiteId !== null => static::where('website_id', $websiteId)->value('id'),
            $shopId !== null    => static::where('shop_id', $shopId)->orderBy('id')->value('id'),
            default             => null,
        };
    }

    /**
     * The sites the scheduled fetches cover: our live websites. External sites are audited on demand (INI-669).
     */
    public function scopeOnSchedule(Builder $query): Builder
    {
        return $query->where('ownership', SeoSiteOwnershipEnum::INTERNAL)
            ->where('status', SeoSiteStatusEnum::ACTIVE)
            ->whereNotNull('website_id');
    }

    /**
     * Keywords an audit fetches per domain: 100 for a Free external site, 1,000 otherwise (INI-676, INI-681).
     */
    /**
     * Paid-only modules (INI-676): our own sites get everything, external sites on the Paid plan.
     */
    public function hasPaidFeatures(): bool
    {
        return $this->ownership === SeoSiteOwnershipEnum::INTERNAL || $this->plan === SeoSitePlanEnum::PAID;
    }

    public function keywordLimit(): int
    {
        return $this->hasPaidFeatures() ? FetchDomainKeywords::MAX_KEYWORDS : 100;
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function competitors(): HasMany
    {
        return $this->hasMany(SeoCompetitor::class);
    }

    public function aiPrompts(): HasMany
    {
        return $this->hasMany(SeoAiPrompt::class);
    }

    public function trackedKeywords(): HasMany
    {
        return $this->hasMany(SeoTrackedKeyword::class);
    }

    public function keywordTags(): HasMany
    {
        return $this->hasMany(SeoKeywordTag::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(SeoAudit::class);
    }
}
