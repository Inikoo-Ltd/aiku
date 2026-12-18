<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Web\SeoAiMention;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoDomainKeyword;
use App\Models\Web\SeoDomainOverview;
use App\Models\Web\SeoDomainProfile;
use App\Models\Web\SeoDomainTraffic;
use App\Models\Web\SeoPageSpeed;
use App\Models\Web\SeoReferringDomain;
use App\Models\Web\SeoSite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The figures an audit keeps for its site and competitors (INI-686), read from the domain data
 * Aiku stores, so a snapshot stays the same when that data is refreshed later.
 */
class TakeSeoAuditSnapshot
{
    use AsObject;

    /** Keywords and pages kept in a snapshot for the Overview (INI-681) */
    public const int TOP_KEYWORDS = 100;

    public const int TOP_PAGES = 20;

    /** Months of traffic history kept for the Overview's trend (INI-687) */
    public const int TREND_MONTHS = 24;

    /** Figures compared between snapshots; the order is the order on the page */
    public const array SITE_FIGURES = [
        'keywords', 'estimated_traffic', 'traffic_value', 'top_3', 'top_10',
        'new_keywords', 'up_keywords', 'down_keywords', 'lost_keywords',
        'paid_keywords', 'paid_traffic', 'paid_traffic_value',
        'rank', 'backlinks', 'referring_domains', 'referring_main_domains', 'broken_backlinks', 'spam_score',
        'ai_mentions', 'ai_search_volume',
        'ai_overview_keywords', 'ai_overview_traffic', 'chatgpt_mention_rate', 'chatgpt_citation_rate',
        'cannibalised_keywords', 'cannibalised_traffic',
        'ga4_organic_sessions', 'ga4_organic_conversions',
    ];

    public function handle(SeoSite $site): array
    {
        $site->loadMissing('competitors');

        $mentions = SeoAiMention::where('seo_site_id', $site->id)
            ->where('date', SeoAiMention::where('seo_site_id', $site->id)->max('date'))
            ->get()
            ->groupBy('domain');

        $cannibalisation = GetSeoCannibalisation::run($site);

        return [
            'country_code'  => $site->country_code,
            'language_code' => $site->language_code,
            'site'          => [
                ...$this->domain($site, $site->domain, $mentions),
                ...$this->chatgpt($site),
                'cannibalised_keywords' => $cannibalisation['keywords'],
                'cannibalised_traffic'  => $cannibalisation['traffic'],
                ...$this->ga4($site),
            ],
            'cannibalisation' => array_slice($cannibalisation['rows'], 0, GetSeoCannibalisation::TOP_ROWS),
            ...$this->topKeywordsAndPages($site),
            'performance'   => $this->performance($site),
            'profile'       => $this->profile($site),
            'traffic_trend'   => $this->trafficTrend($site),
            'authority'       => $this->authority($site),
            'search_console'  => $this->searchConsole($site),
            'keyword_overlap' => $this->keywordOverlap($site),
            'competitors'   => $site->competitors
                ->map(fn ($competitor) => $this->domain($site, StoreSerpResult::normaliseDomain($competitor->domain), $mentions))
                ->values()
                ->all(),
        ];
    }

    /**
     * The site's keywords that bring the most visitors, and its pages ranked by the visitors their keywords bring.
     */
    private function topKeywordsAndPages(SeoSite $site): array
    {
        $keywords = SeoDomainKeyword::where('domain', $site->domain)
            ->where('country_code', $site->country_code)
            ->where('language_code', strtolower((string) $site->language_code))
            ->orderByRaw('estimated_traffic DESC NULLS LAST')
            ->get(['keyword', 'position', 'search_volume', 'estimated_traffic', 'url', 'intent', 'serp_features', 'in_ai_overview']);

        return [
            'top_keywords' => $keywords->take(self::TOP_KEYWORDS)->map(fn ($row) => [
                'keyword'           => $row->keyword,
                'position'          => $row->position,
                'search_volume'     => $row->search_volume,
                'estimated_traffic' => $row->estimated_traffic !== null ? round((float) $row->estimated_traffic, 2) : null,
                'url'               => $row->url,
                'intent'            => $row->intent,
                'serp_features'     => $row->serp_features ?? [],
                'in_ai_overview'    => $row->in_ai_overview,
            ])->values()->all(),
            'top_pages'    => $keywords->whereNotNull('url')->groupBy('url')
                ->map(fn ($rows, $url) => ['url' => $url, 'keywords' => $rows->count(), 'estimated_traffic' => round($rows->sum('estimated_traffic'), 2)])
                ->sortByDesc('estimated_traffic')->take(self::TOP_PAGES)->values()->all(),
        ];
    }

    /**
     * The site's estimated organic and paid visits per month in its market, from DataForSEO Labs (INI-687).
     */
    private function trafficTrend(SeoSite $site): array
    {
        return SeoDomainTraffic::where('domain', $site->domain)
            ->where('country_code', $site->country_code)
            ->where('language_code', strtolower((string) $site->language_code))
            ->where('month', '>=', today()->startOfMonth()->subMonths(self::TREND_MONTHS)->toDateString())
            ->orderBy('month')
            ->get(['month', 'organic_traffic', 'paid_traffic'])
            ->map(fn (SeoDomainTraffic $row) => [
                'month'           => $row->month->toDateString(),
                'organic_traffic' => $row->organic_traffic !== null ? round((float) $row->organic_traffic) : null,
                'paid_traffic'    => $row->paid_traffic !== null ? round((float) $row->paid_traffic) : null,
            ])->all();
    }

    /**
     * What the Authority Rating card shows besides the score (INI-687): the live referring domains outside our
     * group, those first seen and lost in the last 30 days, the ten strongest, and the share of backlinks from our sites.
     */
    private function authority(SeoSite $site): ?array
    {
        $live = SeoReferringDomain::where('domain', $site->domain)->whereNull('lost_at');

        $totals = (clone $live)
            ->selectRaw('COUNT(*) AS live, COUNT(*) FILTER (WHERE NOT is_own_website) AS external, COUNT(*) FILTER (WHERE NOT is_own_website AND first_seen >= ?) AS new_30, SUM(backlinks) AS backlinks, SUM(backlinks) FILTER (WHERE is_own_website) AS own_backlinks, MAX(last_fetched_at) AS fetched_at', [now()->subDays(30)])
            ->first();

        if (!$totals?->fetched_at) {
            return null;
        }

        $mainDomains = SeoBacklinkSummary::where('domain', $site->domain)->orderByDesc('date')->value('referring_main_domains');

        return [
            'is_partial'                 => $mainDomains !== null && $totals->live < 0.9 * $mainDomains,
            'stored_referring_domains'   => (int) $totals->live,
            'external_referring_domains' => (int) $totals->external,
            'new_30'                     => (int) $totals->new_30,
            'lost_30'                    => SeoReferringDomain::where('domain', $site->domain)->where('is_own_website', false)->where('lost_at', '>=', now()->subDays(30))->count(),
            'own_backlinks_share'        => $totals->backlinks > 0 ? round(100 * $totals->own_backlinks / $totals->backlinks, 1) : null,
            'top_referring_domains'      => (clone $live)->where('is_own_website', false)
                ->orderByRaw('rank DESC NULLS LAST')->orderByDesc('backlinks')->limit(10)
                ->get(['referring_domain', 'rank', 'backlinks'])
                ->map(fn (SeoReferringDomain $row) => ['domain' => $row->referring_domain, 'rank' => $row->rank, 'backlinks' => $row->backlinks])
                ->all(),
            'date'                       => Carbon::parse($totals->fetched_at)->toDateString(),
        ];
    }

    /**
     * Google Search Console clicks, impressions and average position of the 28 days up to the last day Google
     * reported, for our own sites only (INI-687): read from the website's days, or the SEO site's own connection.
     */
    private function searchConsole(SeoSite $site): ?array
    {
        if ($site->ownership !== SeoSiteOwnershipEnum::INTERNAL) {
            return null;
        }

        $days = $site->website_id
            ? DB::table('search_console_website_days')->where('website_id', $site->website_id)
            : DB::table('seo_search_console_days')->where('seo_site_id', $site->id);

        $to = (clone $days)->max('date');
        if (!$to) {
            return null;
        }

        $from = Carbon::parse($to)->subDays(27)->toDateString();
        $row  = (clone $days)->whereBetween('date', [$from, $to])
            ->selectRaw('SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / NULLIF(SUM(impressions), 0) AS position')
            ->first();

        return [
            'clicks'      => (int) $row->clicks,
            'impressions' => (int) $row->impressions,
            'position'    => $row->position !== null ? round((float) $row->position, 1) : null,
            'from'        => $from,
            'to'          => Carbon::parse($to)->toDateString(),
        ];
    }

    /**
     * For each competitor, how many of its stored ranked keywords the site also ranks for in the same market (INI-687).
     * Only the keywords stored for both domains count, so it is the overlap of their top keywords, not of all of them.
     */
    private function keywordOverlap(SeoSite $site): array
    {
        $language   = strtolower((string) $site->language_code);
        $domains    = $site->competitors->map(fn ($competitor) => StoreSerpResult::normaliseDomain($competitor->domain))->all();

        return SeoDomainKeyword::query()->from('seo_domain_keywords as theirs')
            ->leftJoin('seo_domain_keywords as ours', fn ($join) => $join->on('ours.keyword', '=', 'theirs.keyword')
                ->on('ours.country_code', '=', 'theirs.country_code')
                ->on('ours.language_code', '=', 'theirs.language_code')
                ->where('ours.domain', $site->domain))
            ->whereIn('theirs.domain', $domains)
            ->where('theirs.country_code', $site->country_code)
            ->where('theirs.language_code', $language)
            ->groupBy('theirs.domain')
            ->selectRaw('theirs.domain, COUNT(*) AS keywords, COUNT(ours.id) AS shared')
            ->orderByDesc('shared')
            ->get()
            ->map(fn ($row) => ['domain' => $row->domain, 'keywords' => (int) $row->keywords, 'shared' => (int) $row->shared])
            ->all();
    }

    /**
     * The latest Core Web Vitals of the site per device, from the Chrome UX Report or our visitors (INI-746).
     */
    private function performance(SeoSite $site): array
    {
        return collect(array_keys(FetchSeoPageSpeed::DEVICES))->mapWithKeys(function (string $strategy) use ($site) {
            $speed = SeoPageSpeed::where('seo_site_id', $site->id)->where('strategy', $strategy)->orderByDesc('date')->first();

            return [$strategy => $speed ? [
                'date'        => $speed->date->toDateString(),
                'url'         => $speed->url,
                'field_scope' => $speed->field_scope,
                'lcp_ms'      => $speed->lcp_ms,
                'inp_ms'      => $speed->inp_ms,
                'cls'         => $this->decimal($speed->cls),
            ] : null];
        })->all();
    }

    /**
     * Technologies and WHOIS of the site's domain (INI-682).
     */
    private function profile(SeoSite $site): ?array
    {
        $profile = SeoDomainProfile::where('domain', $site->domain)->first();
        $whois = $site->hasPaidFeatures() ? $profile : null;

        return $profile ? [
            'technologies'      => $profile->technologies,
            'technologies_date' => $profile->technologies_date?->toDateString(),
            'whois_included'    => $site->hasPaidFeatures(),
            'registrar'         => $whois?->registrar,
            'registered_at'     => $whois?->registered_at?->toDateString(),
            'expires_at'        => $whois?->expires_at?->toDateString(),
            'whois_date'        => $whois?->whois_date?->toDateString(),
        ] : null;
    }

    /**
     * ChatGPT's share of voice of our prompts for the site (INI-755).
     */
    private function chatgpt(SeoSite $site): array
    {
        $share = GetSeoAiVisibility::make()->ourShare($site);

        return [
            'chatgpt_answers'       => $share['answers'] ?? null,
            'chatgpt_mention_rate'  => $share['mention_rate'] ?? null,
            'chatgpt_citation_rate' => $share['citation_rate'] ?? null,
        ];
    }

    /**
     * Organic sessions and conversions of the last 28 days from the GA4 property connected on a site without a
     * website of ours (INI-760); null when none is connected.
     */
    private function ga4(SeoSite $site): array
    {
        $ga4 = GetSeoGa4Traffic::lastDays($site);

        return [
            'ga4_organic_sessions'    => $ga4['organic_sessions'] ?? null,
            'ga4_organic_conversions' => $ga4['organic_conversions'] ?? null,
        ];
    }

    private function decimal(?string $value): ?float
    {
        return $value !== null ? (float) $value : null;
    }

    private function domain(SeoSite $site, string $domain, $mentions): array
    {
        $overview = SeoDomainOverview::where('domain', $domain)
            ->where('country_code', $site->country_code)
            ->where('language_code', strtolower((string) $site->language_code))
            ->orderByDesc('date')
            ->first();

        $backlinks = SeoBacklinkSummary::where('domain', $domain)->orderByDesc('date')->first();
        $ai        = $mentions->get($domain);

        return [
            'domain'                 => $domain,
            'keywords'               => $overview?->organic_keywords,
            'estimated_traffic'      => $overview !== null ? (float) $overview->estimated_traffic : null,
            'top_3'                  => $overview?->top_3,
            'top_10'                 => $overview?->top_10,
            'traffic_value'          => $this->decimal($overview?->traffic_value),
            'positions'              => $overview?->positions,
            'new_keywords'           => $overview?->new_keywords,
            'up_keywords'            => $overview?->up_keywords,
            'down_keywords'          => $overview?->down_keywords,
            'lost_keywords'          => $overview?->lost_keywords,
            'paid_keywords'          => $overview?->paid_keywords,
            'paid_traffic'           => $this->decimal($overview?->paid_traffic),
            'paid_traffic_value'     => $this->decimal($overview?->paid_traffic_value),
            'rank'                   => $backlinks?->rank,
            'backlinks'              => $backlinks?->backlinks,
            'referring_domains'      => $backlinks?->referring_domains,
            'referring_main_domains' => $backlinks?->referring_main_domains,
            'broken_backlinks'       => $backlinks?->broken_backlinks,
            'spam_score'             => $backlinks?->spam_score,
            'ai_mentions'            => $ai?->sum('mentions'),
            'ai_search_volume'       => $ai?->sum('ai_search_volume'),
            'ai_overview_keywords'   => $overview?->ai_overview_keywords,
            'ai_overview_traffic'    => $this->decimal($overview?->ai_overview_traffic),
            'data_dates'             => [
                'overview'  => $overview?->date?->toDateString(),
                'backlinks' => $backlinks?->date?->toDateString(),
                'ai'        => $ai?->first()?->date?->toDateString(),
            ],
        ];
    }
}
