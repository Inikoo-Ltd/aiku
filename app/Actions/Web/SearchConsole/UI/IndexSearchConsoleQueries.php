<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\SearchConsole\UI;

use App\Actions\OrgAction;
use App\InertiaTable\InertiaTable;
use App\Models\Web\SearchConsolePageQuery;
use App\Models\Web\SeoSearchConsoleQuery;
use App\Models\Web\SeoSite;
use App\Models\Web\Website;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Spatie\QueryBuilder\AllowedFilter;

class IndexSearchConsoleQueries extends OrgAction
{
    public const int OPPORTUNITY_MIN_IMPRESSIONS = 100;

    public const int OPPORTUNITY_MAX_POSITION = 10;

    public const int OPPORTUNITY_MAX_CTR = 2;

    private const int PAGE_URLS_PER_QUERY = 5;

    public function handle(Website|SeoSite $website, ?string $fromDate = null, ?string $toDate = null, ?string $prefix = null, bool $lowCtrOnly = false): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where('query', 'ilike', '%'.addcslashes(strip_tags($value), '%_\\').'%');
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for($website instanceof SeoSite ? SeoSearchConsoleQuery::class : SearchConsolePageQuery::class)
            ->where($website instanceof SeoSite ? 'seo_site_id' : 'website_id', $website->id)
            ->when($fromDate, fn ($query) => $query->where('date', '>=', Carbon::parse($fromDate)->toDateString()))
            ->when($toDate, fn ($query) => $query->where('date', '<=', Carbon::parse($toDate)->toDateString()))
            ->groupBy('query')
            ->select('query')
            ->selectRaw('SUM(clicks) as clicks')
            ->selectRaw('SUM(impressions) as impressions')
            ->selectRaw('ROUND(SUM(clicks) * 100.0 / NULLIF(SUM(impressions), 0), 2) as ctr')
            ->selectRaw('ROUND(SUM(position * impressions) / NULLIF(SUM(impressions), 0), 1) as position')
            ->selectRaw('COUNT(DISTINCT page_url) as pages')
            ->when($lowCtrOnly, function ($query) {
                $query->havingRaw('SUM(impressions) >= ?', [self::OPPORTUNITY_MIN_IMPRESSIONS])
                    ->havingRaw('SUM(position * impressions) / NULLIF(SUM(impressions), 0) <= ?', [self::OPPORTUNITY_MAX_POSITION])
                    ->havingRaw('SUM(clicks) * 100.0 / NULLIF(SUM(impressions), 0) < ?', [self::OPPORTUNITY_MAX_CTR]);
            });

        $queries = $queryBuilder
            ->defaultSort($lowCtrOnly ? '-impressions' : '-clicks')
            ->allowedSorts(['query', 'clicks', 'impressions', 'ctr', 'position', 'pages'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        $this->attachPageUrls($queries, $website, $fromDate, $toDate);

        return $queries;
    }

    /**
     * Sets `page_urls` on every query of the page: the pages Google showed for it, the one with the
     * most clicks first, then the most impressions.
     */
    private function attachPageUrls(LengthAwarePaginator $queries, Website|SeoSite $website, ?string $fromDate, ?string $toDate): void
    {
        $pageUrls = ($website instanceof SeoSite ? SeoSearchConsoleQuery::query() : SearchConsolePageQuery::query())
            ->where($website instanceof SeoSite ? 'seo_site_id' : 'website_id', $website->id)
            ->whereIn('query', $queries->getCollection()->pluck('query'))
            ->when($fromDate, fn ($query) => $query->where('date', '>=', Carbon::parse($fromDate)->toDateString()))
            ->when($toDate, fn ($query) => $query->where('date', '<=', Carbon::parse($toDate)->toDateString()))
            ->groupBy('query', 'page_url')
            ->select('query', 'page_url')
            ->selectRaw('SUM(clicks) as clicks')
            ->selectRaw('SUM(impressions) as impressions')
            ->orderByDesc('clicks')
            ->orderByDesc('impressions')
            ->get()
            ->groupBy('query')
            ->map(fn ($pages) => $pages->take(self::PAGE_URLS_PER_QUERY)->pluck('page_url')->all());

        $queries->getCollection()->each(fn ($query) => $query->setAttribute('page_urls', $pageUrls->get($query->query, [])));
    }

    public function tableStructure(?string $prefix = null, bool $lowCtrOnly = false): Closure
    {
        return function (InertiaTable $table) use ($prefix, $lowCtrOnly) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $emptyState = $lowCtrOnly
                ? [
                    'title'       => __('No low CTR queries in this period'),
                    'description' => __('A query is listed when it has at least :impressions impressions, an average position of :position or better, and a CTR under :ctr%.', [
                        'impressions' => self::OPPORTUNITY_MIN_IMPRESSIONS,
                        'position'    => self::OPPORTUNITY_MAX_POSITION,
                        'ctr'         => self::OPPORTUNITY_MAX_CTR,
                    ]),
                ]
                : [
                    'title'       => __('No search queries in this period'),
                    'description' => __('Google Search Console data arrives two to three days late. Pick a longer interval above to see older days.'),
                ];

            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('query'), __('queries')])
                ->withEmptyState($emptyState)
                ->column(key: 'query', label: __('Query'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'clicks', label: __('Clicks'), tooltip: __('Clicks from Google Search to this website'), canBeHidden: false, sortable: true, align: 'right', tooltipIcon: true)
                ->column(key: 'impressions', label: __('Impressions'), tooltip: __('Times this website was shown in Google results for the query'), sortable: true, align: 'right', tooltipIcon: true)
                ->column(key: 'ctr', label: __('CTR'), tooltip: __('Clicks per 100 impressions'), sortable: true, align: 'right', tooltipIcon: true)
                ->column(key: 'position', label: __('Position'), tooltip: __('Average position in Google results, weighted by impressions. 1 is the top result'), sortable: true, align: 'right', tooltipIcon: true)
                ->column(key: 'page_urls', label: __('Page'), tooltip: __('The page of this website Google showed most for the query, by clicks. When Google showed more than one, the rest are listed under it'))
                ->column(key: 'pages', label: __('Pages'), tooltip: __('Pages of this website that Google showed for the query'), sortable: true, align: 'right', tooltipIcon: true)
                ->defaultSort($lowCtrOnly ? '-impressions' : '-clicks');
        };
    }
}
