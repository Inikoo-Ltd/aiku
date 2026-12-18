<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\Json;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Web\Seo\FetchBacklinks;
use App\Actions\Web\Seo\FetchDomainKeywords;
use App\Actions\Web\Seo\FetchDomainProfile;
use App\Actions\Web\Seo\FetchDomainTraffic;
use App\Actions\Web\Seo\GetKeywordIdeas;
use App\Actions\Web\Seo\GetSeoCannibalisation;
use App\Actions\Web\Seo\RunSeoAudit;
use App\Actions\Web\Seo\StoreSerpResult;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Web\SeoAiMention;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoDomainOverview;
use App\Models\Web\SeoDomainProfile;
use App\Models\Web\SeoDomainTraffic;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\DataForSeo\DataForSeoException;
use App\Services\SeoApi\SeoApiBudget;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * What an audit of an SEO site will cost before it runs (INI-685): per module, only for the site
 * and competitor domains whose data is not fresh, scaled to each domain's size where it is known.
 */
class GetSeoAuditEstimate extends OrgAction
{
    use WithShopPpcPermissions;

    private const float KEYWORDS_TASK = 0.012;

    private const float KEYWORDS_ROW = 0.00012;

    private const float RANK_OVERVIEW_TASK = 0.012;

    private const float TRAFFIC_TASK = 0.12;

    private const float BACKLINK_SUMMARY = 0.024;

    private const float REFERRING_DOMAINS_PAGE = 0.06;

    private const float AI_MENTIONS_PLATFORM = 0.101;

    private const float TECHNOLOGIES = 0.012;

    private const float WHOIS = 0.121;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    public function handle(SeoSite $site): array
    {
        $site->loadMissing('competitors');

        $country  = $site->country_code;
        $language = strtolower((string) $site->language_code);
        $domains  = collect([$site->domain, ...$site->competitors->pluck('domain')->map(fn ($domain) => StoreSerpResult::normaliseDomain($domain))])
            ->filter()->unique()->values();

        $keywordMarket = $country && $this->hasKeywordData($country, $language);

        $keywordsDue = $keywordMarket ? $domains->reject(fn (string $domain) => SeoDomainOverview::where('domain', $domain)->where('country_code', $country)->where('language_code', $language)
            ->where('date', '>=', today()->subDays(FetchDomainKeywords::FRESH_DAYS))
            ->whereRaw('stored_keywords >= LEAST(?, organic_keywords)', [$site->keywordLimit()])->whereNotNull('ai_overview_keywords')->exists()) : collect();

        $siblingsDue = $keywordMarket ? GetSeoCannibalisation::siblings($site)->diff($domains)->reject(fn (string $domain) => SeoDomainOverview::where('domain', $domain)->where('country_code', $country)->where('language_code', $language)
            ->where('date', '>=', today()->subDays(FetchDomainKeywords::FRESH_DAYS))
            ->whereRaw('stored_keywords >= LEAST(?, organic_keywords)', [GetSeoCannibalisation::SIBLING_KEYWORDS])->whereNotNull('ai_overview_keywords')->exists()) : collect();

        $trafficDue = $country ? $domains->reject(fn (string $domain) => SeoDomainTraffic::where('domain', $domain)->where('country_code', $country)->where('language_code', $language)
            ->where('updated_at', '>=', now()->subDays(FetchDomainTraffic::FRESH_DAYS))->exists()) : collect();

        $backlinksDue = $domains->reject(fn (string $domain) => SeoBacklinkSummary::where('domain', $domain)
            ->whereDate('date', '>=', today()->subDays(RunSeoAudit::FRESH_DAYS - 1))->exists());

        $aiPlatforms = SeoAiMention::where('seo_site_id', $site->id)->where('date', '>=', today()->subDays(RunSeoAudit::FRESH_DAYS - 1))->exists() || !$country
            ? 0
            : 1 + ($language === 'en' ? 1 : 0);

        $profile         = SeoDomainProfile::where('domain', $site->domain)->first();
        $technologiesDue = FetchDomainProfile::isDue($profile?->technologies_date, FetchDomainProfile::TECHNOLOGIES_FRESH_DAYS);
        $whoisDue = $site->hasPaidFeatures() && FetchDomainProfile::isDue($profile?->whois_date, FetchDomainProfile::WHOIS_FRESH_DAYS);
        $linkListDue = $site->hasPaidFeatures() && FetchBacklinks::areBacklinksDue($site);

        $modules = [
            [
                'module'  => 'keywords',
                'label'   => __('Keywords and overview'),
                'domains' => $keywordsDue->count() + $siblingsDue->count(),
                'cost'    => $keywordsDue->sum(fn (string $domain) => self::KEYWORDS_TASK + self::RANK_OVERVIEW_TASK + self::KEYWORDS_ROW * min($site->keywordLimit(), $this->lastKeywordCount($domain, $country, $language)))
                    + $siblingsDue->sum(fn (string $domain) => self::KEYWORDS_TASK + self::RANK_OVERVIEW_TASK + self::KEYWORDS_ROW * min(max(GetSeoCannibalisation::SIBLING_KEYWORDS, $this->storedKeywordCount($domain, $country, $language)), $this->lastKeywordCount($domain, $country, $language))),
            ],
            [
                'module'  => 'traffic',
                'label'   => __('Traffic trend'),
                'domains' => $trafficDue->count(),
                'cost'    => $trafficDue->isEmpty() ? 0 : self::TRAFFIC_TASK,
            ],
            [
                'module'  => 'backlinks',
                'label'   => __('Backlinks and referring domains'),
                'domains' => $backlinksDue->concat($linkListDue ? [$site->domain] : [])->unique()->count(),
                'cost'    => $backlinksDue->sum(fn (string $domain) => self::BACKLINK_SUMMARY + self::REFERRING_DOMAINS_PAGE * $this->referringPages($domain, $domain === $site->domain && $site->ownership === SeoSiteOwnershipEnum::INTERNAL))
                    + ($linkListDue ? self::REFERRING_DOMAINS_PAGE * FetchBacklinks::LINK_LIST_REQUESTS : 0),
            ],
            [
                'module'  => 'domain_profile',
                'label'   => __('Technologies and WHOIS'),
                'domains' => (int) ($technologiesDue || $whoisDue),
                'cost'    => ($technologiesDue ? self::TECHNOLOGIES : 0) + ($whoisDue ? self::WHOIS : 0),
            ],
            [
                'module'  => 'ai_mentions',
                'label'   => __('AI mentions'),
                'domains' => $aiPlatforms ? $domains->count() : 0,
                'cost'    => self::AI_MENTIONS_PLATFORM * $aiPlatforms,
            ],
        ];

        $total = round(collect($modules)->sum('cost'), 2);

        return [
            'domains'      => $domains->count(),
            'competitors'  => $site->competitors->count(),
            'modules'      => array_map(fn (array $module) => [...$module, 'cost' => round($module['cost'], 2)], $modules),
            'total'        => $total,
            'budget_left'  => round(max(0, SeoApiBudget::monthlyBudget() - SeoApiBudget::monthSpend()), 2),
            'budget_spent' => SeoApiBudget::isReached(),
        ];
    }

    /**
     * Whether DataForSEO Labs has keywords for the market: FetchDomainKeywords stops on the same check, so
     * a market it cannot fetch (English in SK or ES) is never priced.
     */
    private function hasKeywordData(string $country, string $language): bool
    {
        $client = DataForSeoClient::make();

        if (!$client) {
            return true;
        }

        try {
            GetKeywordIdeas::make()->location($client, $country, $language);

            return true;
        } catch (ValidationException) {
            return false;
        } catch (DataForSeoException) {
            return true;
        }
    }

    /**
     * Rows already stored for the domain: a sibling fetch never asks for fewer (FetchDomainKeywords).
     */
    private function storedKeywordCount(string $domain, ?string $country, string $language): int
    {
        return (int) SeoDomainOverview::where('domain', $domain)->where('country_code', $country)->where('language_code', $language)
            ->orderByDesc('date')->value('stored_keywords');
    }

    /**
     * Rows ranked_keywords returns: the domain's last known keyword count, or the maximum when unknown.
     */
    private function lastKeywordCount(string $domain, ?string $country, string $language): int
    {
        return (int) (SeoDomainOverview::where('domain', $domain)->where('country_code', $country)->where('language_code', $language)
            ->orderByDesc('date')->value('organic_keywords') ?? FetchDomainKeywords::MAX_KEYWORDS);
    }

    /**
     * Pages of 1,000 referring domains: up to 3 for our own site, 1 for external sites and competitors (FetchBacklinks).
     */
    private function referringPages(string $domain, bool $isOwnSite): int
    {
        $max   = intdiv($isOwnSite ? FetchBacklinks::OWN_REFERRING_DOMAINS : FetchBacklinks::COMPETITOR_REFERRING_DOMAINS, 1000);
        $known = SeoBacklinkSummary::where('domain', $domain)->orderByDesc('date')->value('referring_main_domains');

        return $known === null ? $max : max(1, min($max, (int) ceil($known / 1000)));
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($seoSite);
    }
}
