<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoAiMention;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoDomainOverview;
use App\Models\Web\SeoSite;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The figures an audit keeps for its site and competitors (INI-686), read from the domain data
 * Aiku stores, so a snapshot stays the same when that data is refreshed later.
 */
class TakeSeoAuditSnapshot
{
    use AsObject;

    /** Figures compared between snapshots; the order is the order on the page */
    public const array SITE_FIGURES = [
        'keywords', 'estimated_traffic', 'top_3', 'top_10',
        'rank', 'backlinks', 'referring_domains', 'referring_main_domains', 'broken_backlinks', 'spam_score',
        'ai_mentions', 'ai_search_volume',
    ];

    public function handle(SeoSite $site): array
    {
        $site->loadMissing('competitors');

        $mentions = SeoAiMention::where('seo_site_id', $site->id)
            ->where('date', SeoAiMention::where('seo_site_id', $site->id)->max('date'))
            ->get()
            ->groupBy('domain');

        return [
            'country_code'  => $site->country_code,
            'language_code' => $site->language_code,
            'site'          => $this->domain($site, $site->domain, $mentions),
            'competitors'   => $site->competitors
                ->map(fn ($competitor) => $this->domain($site, StoreSerpResult::normaliseDomain($competitor->domain), $mentions))
                ->values()
                ->all(),
        ];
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
            'rank'                   => $backlinks?->rank,
            'backlinks'              => $backlinks?->backlinks,
            'referring_domains'      => $backlinks?->referring_domains,
            'referring_main_domains' => $backlinks?->referring_main_domains,
            'broken_backlinks'       => $backlinks?->broken_backlinks,
            'spam_score'             => $backlinks?->spam_score,
            'ai_mentions'            => $ai?->sum('mentions'),
            'ai_search_volume'       => $ai?->sum('ai_search_volume'),
            'data_dates'             => [
                'overview'  => $overview?->date?->toDateString(),
                'backlinks' => $backlinks?->date?->toDateString(),
                'ai'        => $ai?->first()?->date?->toDateString(),
            ],
        ];
    }
}
