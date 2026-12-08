<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Seo\SeoKeywordDeviceEnum;
use App\Models\Web\SeoAudit;
use App\Models\Web\SeoSite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * One row per SEO site, ours and external (INI-674), with its labels and the SEO figures the team
 * compares across the portfolio: site
 * health, visitors and Google Search clicks of the last 28 days against the 28 before, tracked
 * keywords in the top 10, referring domains with their weekly change, and how often ChatGPT names
 * the shop in the answers to its prompts. Every figure comes from data Aiku already stores; nothing
 * here calls a provider.
 */
class GetSeoPortfolio
{
    use AsObject;

    public const int DAYS = 28;

    public function handle(): array
    {
        $sites = SeoSite::query()
            ->with(['website:id,name,domain', 'shop:id,slug,name,organisation_id', 'shop.organisation:id,slug'])
            ->orderBy('domain')
            ->get();

        $websiteIds = $sites->pluck('website_id')->filter()->values()->all();
        $shopIds    = $sites->pluck('shop_id')->filter()->values()->all();

        $trafficTo   = today()->subDay();
        $searchTo    = ($lastSearchDay = DB::table('search_console_website_days')->max('date')) ? Carbon::parse($lastSearchDay) : null;
        $visitors    = $this->visitors($websiteIds, $trafficTo);
        $search      = $searchTo ? $this->search($websiteIds, $searchTo) : collect();
        $audits      = $this->audits($websiteIds);
        $keywords    = $this->trackedKeywords($shopIds);
        $backlinks   = $this->backlinks($sites->pluck('domain')->all());
        $ai          = $this->aiAnswers($shopIds);
        $lastAudits  = SeoAudit::query()->distinct('seo_site_id')->orderBy('seo_site_id')->orderByDesc('id')
            ->get(['seo_site_id', 'state', 'cost', 'started_at', 'finished_at'])->keyBy('seo_site_id');

        return [
            'days'      => self::DAYS,
            'traffic'   => $this->period($trafficTo),
            'search'    => $searchTo ? $this->period($searchTo) : null,
            'websites'  => $sites->map(function (SeoSite $site) use ($visitors, $search, $audits, $keywords, $backlinks, $ai, $lastAudits) {
                $websiteId = $site->website_id;

                return [
                    'id'                => $site->id,
                    'name'              => $site->website?->name ?? $site->domain,
                    'domain'            => $site->website?->domain ?? $site->domain,
                    'shop'              => $site->shop?->name,
                    'ownership'         => $site->ownership->value,
                    'status'            => $site->status->value,
                    'plan'              => $site->plan?->value,
                    'country_code'      => $site->country_code,
                    'brand_terms'       => $site->brand_terms,
                    'update_route'      => ['name' => 'grp.models.group.seo_site.update', 'parameters' => [$site->id]],
                    'overview_route'    => ['name' => 'grp.websites.seo.sites.overview', 'parameters' => [$site->id]],
                    'audit_routes'      => [
                        'estimate' => ['name' => 'grp.json.seo_site.audit_estimate', 'parameters' => [$site->id]],
                        'start'    => ['name' => 'grp.models.group.seo_site.audit.store', 'parameters' => [$site->id]],
                    ],
                    'last_audit'        => ($audit = $lastAudits->get($site->id)) ? [
                        'state'       => $audit->state->value,
                        'cost'        => $audit->cost !== null ? (float) $audit->cost : null,
                        'started_at'  => $audit->started_at,
                        'finished_at' => $audit->finished_at,
                    ] : null,
                    'route'             => $site->shop ? [
                        'name'       => 'grp.org.shops.show.seo.dashboard',
                        'parameters' => [$site->shop->organisation->slug, $site->shop->slug],
                    ] : null,
                    'health'            => $audits->get($websiteId)['health'] ?? null,
                    'previous_health'   => $audits->get($websiteId)['previous_health'] ?? null,
                    'visitors'          => $websiteId ? (int) ($visitors->get($websiteId)->current ?? 0) : null,
                    'previous_visitors' => $websiteId ? (int) ($visitors->get($websiteId)->previous ?? 0) : null,
                    'clicks'            => isset($search[$websiteId]) ? (int) $search[$websiteId]->clicks : null,
                    'previous_clicks'   => isset($search[$websiteId]) ? (int) $search[$websiteId]->previous_clicks : null,
                    'position'          => isset($search[$websiteId]) && $search[$websiteId]->position !== null ? round((float) $search[$websiteId]->position, 1) : null,
                    'tracked_keywords'  => (int) ($keywords->get($site->shop_id)->tracked ?? 0),
                    'checked_keywords'  => (int) ($keywords->get($site->shop_id)->checked ?? 0),
                    'top_10'            => (int) ($keywords->get($site->shop_id)->top_10 ?? 0),
                    'referring_domains' => $backlinks->get($site->domain)?->referring_domains,
                    'new_referring'     => $backlinks->get($site->domain)?->new_referring_domains,
                    'lost_referring'    => $backlinks->get($site->domain)?->lost_referring_domains,
                    'rank'              => $backlinks->get($site->domain)?->rank,
                    'ai_answers'        => (int) ($ai->get($site->shop_id)->answers ?? 0),
                    'ai_mentioned'      => (int) ($ai->get($site->shop_id)->mentioned ?? 0),
                ];
            })->all(),
        ];
    }

    /**
     * @return array{from: string, to: string, previous_from: string, previous_to: string}
     */
    private function period(Carbon $to): array
    {
        $from = $to->copy()->subDays(self::DAYS - 1);

        return [
            'from'          => $from->toDateString(),
            'to'            => $to->toDateString(),
            'previous_from' => $from->copy()->subDays(self::DAYS)->toDateString(),
            'previous_to'   => $from->copy()->subDay()->toDateString(),
        ];
    }

    private function visitors(array $websiteIds, Carbon $to): Collection
    {
        $period = $this->period($to);

        return DB::connection('aiku_no_sticky')->table('website_time_series_records')
            ->join('website_time_series', 'website_time_series.id', '=', 'website_time_series_records.website_time_series_id')
            ->whereIn('website_time_series.website_id', $websiteIds)
            ->where('website_time_series.frequency', TimeSeriesFrequencyEnum::DAILY->value)
            ->where('website_time_series_records.frequency', TimeSeriesFrequencyEnum::DAILY->singleLetter())
            ->whereBetween('website_time_series_records.period', [$period['previous_from'], $period['to']])
            ->groupBy('website_time_series.website_id')
            ->select('website_time_series.website_id')
            ->selectRaw('SUM(website_time_series_records.visitors) FILTER (WHERE website_time_series_records.period >= ?) AS current', [$period['from']])
            ->selectRaw('SUM(website_time_series_records.visitors) FILTER (WHERE website_time_series_records.period < ?) AS previous', [$period['from']])
            ->get()
            ->keyBy('website_id');
    }

    private function search(array $websiteIds, Carbon $to): Collection
    {
        $period = $this->period($to);

        return DB::connection('aiku_no_sticky')->table('search_console_website_days')
            ->whereIn('website_id', $websiteIds)
            ->whereBetween('date', [$period['previous_from'], $period['to']])
            ->groupBy('website_id')
            ->select('website_id')
            ->selectRaw('SUM(clicks) FILTER (WHERE date >= ?) AS clicks', [$period['from']])
            ->selectRaw('SUM(clicks) FILTER (WHERE date < ?) AS previous_clicks', [$period['from']])
            ->selectRaw('SUM(position * impressions) FILTER (WHERE date >= ?) / NULLIF(SUM(impressions) FILTER (WHERE date >= ?), 0) AS position', [$period['from'], $period['from']])
            ->get()
            ->keyBy('website_id');
    }

    /**
     * @return Collection<int, array{health: float|null, previous_health: float|null}>
     */
    private function audits(array $websiteIds): Collection
    {
        return DB::table('crawls')
            ->whereIn('website_id', $websiteIds)
            ->where('type', CrawlTypeEnum::AUDIT->value)
            ->where('is_full_audit', true)
            ->whereNotNull('health_score')
            ->orderByDesc('id')
            ->get(['website_id', 'health_score'])
            ->groupBy('website_id')
            ->map(fn (Collection $audits) => [
                'health'          => round((float) $audits->first()->health_score, 1),
                'previous_health' => $audits->count() > 1 ? round((float) $audits->get(1)->health_score, 1) : null,
            ]);
    }

    private function trackedKeywords(array $shopIds): Collection
    {
        return DB::table('seo_tracked_keywords')
            ->whereIn('shop_id', $shopIds)
            ->where('is_active', true)
            ->whereIn('device', array_column(SeoKeywordDeviceEnum::tracked(), 'value'))
            ->groupBy('shop_id')
            ->select('shop_id')
            ->selectRaw('COUNT(*) AS tracked')
            ->selectRaw('COUNT(last_checked_at) AS checked')
            ->selectRaw('COUNT(*) FILTER (WHERE position <= 10) AS top_10')
            ->get()
            ->keyBy('shop_id');
    }

    private function aiAnswers(array $shopIds): Collection
    {
        return DB::table('seo_ai_answers')
            ->join('seo_ai_prompts', 'seo_ai_prompts.id', '=', 'seo_ai_answers.prompt_id')
            ->whereIn('seo_ai_prompts.shop_id', $shopIds)
            ->where('seo_ai_answers.date', '>=', today()->subDays(GetSeoAiVisibility::DAYS - 1)->toDateString())
            ->groupBy('seo_ai_prompts.shop_id')
            ->select('seo_ai_prompts.shop_id')
            ->selectRaw('COUNT(*) AS answers')
            ->selectRaw('COUNT(*) FILTER (WHERE seo_ai_answers.is_mentioned) AS mentioned')
            ->get()
            ->keyBy('shop_id');
    }

    /**
     * @param  array<int, string>  $domains  normalised, as SEO sites store them
     */
    private function backlinks(array $domains): Collection
    {
        return DB::table('seo_backlink_summaries')
            ->whereIn('domain', $domains)
            ->orderByDesc('date')
            ->get(['domain', 'rank', 'referring_domains', 'new_referring_domains', 'lost_referring_domains'])
            ->unique('domain')
            ->keyBy('domain');
    }
}
