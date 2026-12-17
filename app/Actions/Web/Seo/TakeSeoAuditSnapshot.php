<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoAiMention;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoDomainKeyword;
use App\Models\Web\SeoDomainOverview;
use App\Models\Web\SeoDomainProfile;
use App\Models\Web\SeoPageSpeed;
use App\Models\Web\SeoSite;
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
