<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Traits\Dashboards\WithPerformanceDateResolution;
use App\Actions\Web\Crawl\UI\IndexSiteAuditIssuePages;
use App\Actions\Web\SearchConsole\UI\IndexSearchConsoleQueries;
use App\Actions\Web\Seo\UI\IndexSeoBacklinks;
use App\Actions\Web\Seo\UI\IndexSeoRankings;
use App\Actions\Web\Seo\UI\IndexSeoReferringDomains;
use App\Actions\Web\Seo\UI\IndexSeoTrackedKeywords;
use App\Actions\Web\Seo\UI\ShowSeoSiteKeywords;
use App\Actions\Web\Webpage\UI\IndexWebpagesPerformance;
use App\Actions\Web\WebsiteConversionEvent\UI\IndexWebsiteConversionCustomers;
use App\Actions\Web\WebsiteNotFoundPath\UI\IndexWebsiteNotFoundPaths;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Enums\UI\Web\WebsitePerformanceTablesEnum;
use App\Enums\Web\Crawl\CrawlIssueTypeEnum;
use App\Enums\Web\WebsiteConversionEvent\WebsiteConversionEventTypeEnum;
use App\Enums\Web\WebsiteVisitor\WebsiteVisitorChannelEnum;
use App\Exports\Web\Sheets\SiteAuditPagesSheet;
use App\Exports\Web\SeoTableExport;
use App\Exports\Web\SeoWorkbookExport;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\SeoBacklinkSummary;
use App\Models\Web\SeoDomainTraffic;
use App\Models\Web\SeoSite;
use App\Models\Web\Website;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Any SEO table of a shop as an Excel file, with the filters and the sort it has on screen: the same
 * index action is read in pages of `PAGE_SIZE` (above the screen's limit, for this request only), up
 * to `MAX_ROWS` rows.
 */
class ExportSeoTable extends OrgAction
{
    use WithPerformanceDateResolution;
    use WithWebAuthorisation;

    public const int MAX_ROWS = 20000;

    public const array TABLES = ['research', 'rankings', 'tracked_keywords', 'top_pages', 'conversions', 'missing_pages', 'referring_domains', 'backlinks', 'keyword_gap', 'search_queries', 'search_opportunities', 'site_audit_issue_pages', 'ranking_history', 'domain_traffic', 'cannibalisation'];

    private const int PAGE_SIZE = 2000;

    public function handle(Shop $shop, string $table, ActionRequest $request): BinaryFileResponse
    {
        $fileName = now()->format('Y-m-d').'-seo-'.str_replace('_', '-', $table).'-'.$shop->slug.'.xlsx';

        if ($table === 'conversions') {
            abort_unless($shop->website, 404);

            return Excel::download(new SeoWorkbookExport($this->conversions($shop->website, $request)), $fileName);
        }

        [$headings, $rows] = $this->table($shop, $table, $request);

        return Excel::download(new SeoTableExport($headings, $rows), $fileName);
    }

    /**
     * The headings and rows of one table, for the Excel file and for the Looker Studio API.
     *
     * @return array{0: array<int, string>, 1: array<int, array<int, mixed>>}
     */
    public function table(Shop $shop, string $table, ActionRequest $request): array
    {
        $website = $shop->website;

        abort_unless($website || in_array($table, ['research', 'rankings', 'tracked_keywords', 'ranking_history'], true), 404);

        return match ($table) {
            'research'          => $this->research($shop->seoSite, $request),
            'rankings'          => $this->rankings($shop->seoSite),
            'tracked_keywords'  => $this->trackedKeywords($shop->seoSite),
            'top_pages'         => $this->topPages($website, $request),
            'missing_pages'     => $this->missingPages($website),
            'referring_domains' => $this->referringDomains($shop->seoSite),
            'backlinks'         => $this->backlinks($shop->seoSite),
            'keyword_gap'       => $this->keywordGap($shop->seoSite, $request),
            'search_queries'    => $this->searchQueries($website, $request, false),
            'search_opportunities' => $this->searchQueries($website, $request, true),
            'site_audit_issue_pages' => $this->siteAuditIssuePages($shop->seoSite, $request),
            'ranking_history'   => $this->rankingHistory($shop->seoSite, $request),
            'domain_traffic'    => $this->domainTraffic($shop, $request),
            'cannibalisation'   => $this->cannibalisation($shop->seoSite),
        };
    }

    /**
     * The period of the request (`from`/`to`, sent by Looker Studio), else the one the user chose on
     * screen.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function dates(ActionRequest $request): array
    {
        if ($request->filled('from')) {
            return [$request->query('from'), $request->query('to')];
        }

        $userSettings = $request->user()->settings;
        $interval     = DateIntervalEnum::tryFrom(Arr::get($userSettings, 'selected_interval', 'all')) ?? DateIntervalEnum::ALL;

        return $this->resolvePerformanceDates($interval, $userSettings);
    }

    /**
     * @param  Closure(): LengthAwarePaginator  $page
     */
    private function allRows(string $prefix, Closure $page): Collection
    {
        $rows       = collect();
        $pageNumber = 1;

        config(['ui.table.max_records_per_page' => self::PAGE_SIZE]);

        do {
            request()->merge($prefix === ''
                ? ['perPage' => self::PAGE_SIZE, 'page' => $pageNumber]
                : [$prefix.'_perPage' => self::PAGE_SIZE, $prefix.'Page' => $pageNumber]);

            $paginator = $page();
            $rows->push(...$paginator->items());
            $pageNumber++;
        } while ($pageNumber <= $paginator->lastPage() && $rows->count() < self::MAX_ROWS);

        return $rows->take(self::MAX_ROWS);
    }

    private static function date(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }

    /**
     * The keyword ideas of the search on screen, repeated from the cache the search filled, so the
     * export costs no DataForSEO credit within 24 hours of it; the intent filter is applied on
     * screen, so the button sends it along.
     */
    private static function wordCount(string $keyword): int
    {
        return count(preg_split('/\s+/u', trim($keyword), -1, PREG_SPLIT_NO_EMPTY));
    }

    private function research(?SeoSite $site, ActionRequest $request): array
    {
        abort_unless((bool) $site, 404);

        $research = ShowSeoSiteKeywords::make()->research($site, ShowSeoSiteKeywords::make()->researchQuery($site, $request));
        $intent   = $request->query('intent');
        $wordsMin = is_numeric($request->query('words_min')) ? (int) $request->query('words_min') : null;
        $wordsMax = is_numeric($request->query('words_max')) ? (int) $request->query('words_max') : null;

        abort_if(!$research || $research['keyword_data']['error'], 404);

        return [
            ['Keyword', 'Words', 'Monthly searches', 'Trend (last 12 months)', 'Competition', 'CPC', 'Low top of page bid', 'High top of page bid', 'KD', 'Intent', 'Secondary intents', 'SERP features', 'SERP updated', 'Tracked'],
            collect($research['keyword_data']['ideas'])
                ->filter(fn (array $idea) => !$intent || $idea['intent'] === $intent)
                ->filter(fn (array $idea) => ($wordsMin === null || self::wordCount($idea['keyword']) >= $wordsMin) && ($wordsMax === null || self::wordCount($idea['keyword']) <= $wordsMax))
                ->map(fn (array $idea) => [
                    $idea['keyword'],
                    self::wordCount($idea['keyword']),
                    $idea['avg_monthly_searches'],
                    collect($idea['monthly_searches'])->take(-12)->pluck('searches')->implode(', '),
                    $idea['competition'],
                    $idea['cpc'],
                    $idea['low_top_of_page_bid'],
                    $idea['high_top_of_page_bid'],
                    $idea['keyword_difficulty'],
                    $idea['intent'],
                    implode(', ', $idea['secondary_intents']),
                    implode(', ', $idea['serp_features']),
                    $idea['serp_updated_at'],
                    $idea['is_tracked'] ? 'yes' : 'no',
                ])
                ->values()
                ->all(),
        ];
    }

    private function rankings(?SeoSite $site): array
    {
        abort_unless((bool) $site, 404);

        $rows = $this->allRows('rankings', fn () => IndexSeoRankings::make()->variants($site, 'rankings'));

        return [
            ['Keyword', 'Country', 'Check', 'Position', 'Previous position', 'Last checked', 'Ranking page', 'Monthly searches', 'KD', 'Intent', 'Tags', 'Search Console position (28 days)', 'On the results page', 'In AI Overview', 'Alert', 'Competitors'],
            $rows->map(fn ($row) => [
                $row->keyword,
                $row->country_code,
                $row->frequency?->value,
                $row->position,
                $row->previous_position,
                self::date($row->last_checked_at),
                $row->ranking_url,
                $row->avg_monthly_searches,
                $row->keyword_difficulty,
                $row->intent,
                collect($row->tags ?? [])->pluck('name')->implode(', '),
                $row->search_console_position,
                implode(', ', $row->serp_features ?? []),
                $row->in_ai_overview ? 'yes' : 'no',
                $row->alert,
                collect($row->competitor_positions ?? [])->filter(fn ($competitor) => $competitor['position'] !== null)->map(fn ($competitor) => $competitor['domain'].': '.$competitor['position'])->implode('; '),
            ])->all(),
        ];
    }

    private function trackedKeywords(?SeoSite $site): array
    {
        abort_unless((bool) $site, 404);

        $rows = $this->allRows('tracked_keywords', fn () => IndexSeoTrackedKeywords::make()->markets($site, 'tracked_keywords'));

        return [
            ['Keyword', 'Country', 'Language', 'Check', 'Active', 'Monthly searches', 'Tags', 'Target webpage', 'Added'],
            $rows->map(fn ($row) => [
                $row->keyword,
                $row->country_code,
                $row->language_code,
                $row->frequency?->value,
                $row->is_active ? 'yes' : 'no',
                $row->avg_monthly_searches,
                collect($row->tags ?? [])->pluck('name')->implode(', '),
                $row->target_webpage_code,
                self::date($row->created_at),
            ])->all(),
        ];
    }

    private function topPages(Website $website, ActionRequest $request): array
    {
        [$fromDate, $toDate] = $this->dates($request);

        $rows = $this->allRows('webpages', fn () => IndexWebpagesPerformance::make()->handle($website, $fromDate, $toDate, 'webpages'));

        return [
            ['Code', 'Title', 'URL', 'Visitors', 'Previous visitors', 'Page views', 'Previous page views', 'Avg. time on page (s)', 'Conversion %', 'Search clicks', 'Previous search clicks', 'Impressions', 'Previous impressions', 'Position', 'Previous position', 'Queries', 'Referring domains', 'Backlinks', 'AI prompts citing (28 days)', 'Google index', 'Google canonical', 'Declared canonical'],
            $rows->map(fn ($row) => [
                $row->code,
                $row->title,
                $row->canonical_url ?? $row->url,
                (int) $row->visitors,
                $row->previous_visitors,
                (int) $row->page_views,
                $row->previous_page_views,
                (int) $row->avg_time_on_page,
                (float) $row->conversion_rate,
                (int) $row->search_clicks,
                $row->previous_search_clicks,
                (int) $row->search_impressions,
                $row->previous_search_impressions,
                $row->search_position,
                $row->previous_search_position,
                (int) $row->search_queries,
                (int) $row->referring_domains,
                (int) $row->backlinks,
                (int) $row->ai_prompts,
                $row->google_coverage_state,
                $row->google_canonical,
                $row->user_canonical,
            ])->all(),
        ];
    }

    /**
     * The Performance tab as a workbook: the customers as on screen, then every product behind their
     * counts: each add to basket, and each product of the orders they checked out and submitted. A
     * product code on screen keeps only that product in every sheet.
     *
     * @return array<int, array{title: string, headings: array<int, string>, rows: array<int, array<int, mixed>>}>
     */
    private function conversions(Website $website, ActionRequest $request): array
    {
        [$fromDate, $toDate] = $this->dates($request);

        $prefix    = WebsitePerformanceTablesEnum::CONVERSIONS->value;
        $index     = IndexWebsiteConversionCustomers::make();
        $customers = $this->allRows($prefix, fn () => $index->handle($website, $fromDate, $toDate, $prefix));

        $matchingAssets = $index->matchingAssets($website, $index->productCode($prefix));
        $customerOrder  = $customers->pluck('id')->flip();
        $customerIds    = $customers->pluck('id')->all();

        $orderHeadings = fn (string $when) => ['Customer', 'Email', $when, 'Order', 'Order net amount', 'Currency', 'Product code', 'Product', 'Quantity', 'Line net amount'];

        return [
            [
                'title'    => 'Customers',
                'headings' => ['Customer', 'Email', 'Channel', 'Add to basket', 'Checkouts', 'Purchases', 'Revenue', 'Last activity'],
                'rows'     => $customers->map(fn ($row) => [
                    self::customerName($row),
                    $row->email,
                    self::channels($row->traffic_source_types),
                    (int) $row->add_to_baskets,
                    (int) $row->checkouts,
                    (int) $row->purchases,
                    (float) $row->revenue,
                    self::date($row->last_event_at),
                ])->all(),
            ],
            [
                'title'    => 'Add to basket',
                'headings' => ['Customer', 'Email', 'Added at', 'Product code', 'Product', 'Quantity', 'Page', 'Channel'],
                'rows'     => $this->basketEvents($website, $customerIds, $fromDate, $toDate, $matchingAssets)
                    ->sortBy(fn ($event) => [$customerOrder[$event->customer_id] ?? PHP_INT_MAX, -strtotime($event->created_at)])
                    ->map(fn ($event) => [
                        self::customerName($event),
                        $event->email,
                        self::dateTime($event->created_at),
                        $event->code,
                        $event->product_name,
                        (int) $event->quantity,
                        $event->page_path,
                        self::channels($event->traffic_source_type),
                    ])->values()->all(),
            ],
            [
                'title'    => 'Checkouts',
                'headings' => $orderHeadings('Checkout at'),
                'rows'     => $this->orderLines($website, WebsiteConversionEventTypeEnum::CHECKOUT, $customerIds, $customerOrder, $fromDate, $toDate, $matchingAssets),
            ],
            [
                'title'    => 'Purchases',
                'headings' => $orderHeadings('Purchased at'),
                'rows'     => $this->orderLines($website, WebsiteConversionEventTypeEnum::PURCHASE, $customerIds, $customerOrder, $fromDate, $toDate, $matchingAssets),
            ],
        ];
    }

    /**
     * @param  array<int, int>  $customerIds
     */
    private function basketEvents(Website $website, array $customerIds, ?string $fromDate, ?string $toDate, mixed $matchingAssets): Collection
    {
        $events = collect();

        foreach (array_chunk($customerIds, 1000) as $chunk) {
            $events->push(...DB::connection('aiku_no_sticky')->table('website_conversion_events as ce')
                ->join('website_visitors as v', 'v.id', '=', 'ce.website_visitor_id')
                ->join('web_users as wu', 'wu.id', '=', 'v.web_user_id')
                ->join('customers as c', 'c.id', '=', 'wu.customer_id')
                ->leftJoin('assets as a', 'a.id', '=', 'ce.product_id')
                ->where('ce.website_id', $website->id)
                ->where('ce.event_type', WebsiteConversionEventTypeEnum::ADD_TO_BASKET->value)
                ->whereIn('wu.customer_id', $chunk)
                ->when($fromDate, fn ($query) => $query->where('ce.event_date', '>=', Carbon::parse($fromDate)->toDateString()))
                ->when($toDate, fn ($query) => $query->where('ce.event_date', '<=', Carbon::parse($toDate)->toDateString()))
                ->when($matchingAssets, fn ($query) => $query->whereIn('ce.product_id', $matchingAssets))
                ->get([
                    'wu.customer_id',
                    'c.name',
                    'c.contact_name',
                    'c.email',
                    'ce.created_at',
                    'a.code',
                    'a.name as product_name',
                    'ce.quantity',
                    'ce.page_path',
                    'v.traffic_source_type',
                ])
                ->all());
        }

        return $events;
    }

    /**
     * One row per product of each order checked out or submitted; an order with no product left in it
     * keeps one row without a product, unless a product code is asked for.
     *
     * @param  array<int, int>  $customerIds
     * @param  Collection<int, int>  $customerOrder
     * @return array<int, array<int, mixed>>
     */
    private function orderLines(Website $website, WebsiteConversionEventTypeEnum $type, array $customerIds, Collection $customerOrder, ?string $fromDate, ?string $toDate, mixed $matchingAssets): array
    {
        $lines = collect();

        foreach (array_chunk($customerIds, 1000) as $chunk) {
            $lines->push(...DB::connection('aiku_no_sticky')->table('website_conversion_events as ce')
                ->join('orders as o', 'o.id', '=', 'ce.order_id')
                ->join('customers as c', 'c.id', '=', 'o.customer_id')
                ->leftJoin('currencies as cur', 'cur.id', '=', 'o.currency_id')
                ->{$matchingAssets ? 'join' : 'leftJoin'}('transactions as t', function ($join) use ($matchingAssets) {
                    $join->on('t.order_id', '=', 'o.id')
                        ->where('t.model_type', 'Product')
                        ->whereNull('t.deleted_at')
                        ->where('t.quantity_ordered', '>', 0);

                    if ($matchingAssets) {
                        $join->whereIn('t.asset_id', $matchingAssets);
                    }
                })
                ->leftJoin('assets as a', 'a.id', '=', 't.asset_id')
                ->where('ce.website_id', $website->id)
                ->where('ce.event_type', $type->value)
                ->whereIn('o.customer_id', $chunk)
                ->when($fromDate, fn ($query) => $query->where('ce.event_date', '>=', Carbon::parse($fromDate)->toDateString()))
                ->when($toDate, fn ($query) => $query->where('ce.event_date', '<=', Carbon::parse($toDate)->toDateString()))
                ->orderBy('t.id')
                ->get([
                    'o.customer_id',
                    'c.name',
                    'c.contact_name',
                    'c.email',
                    'ce.id as event_id',
                    'ce.created_at',
                    'o.reference',
                    DB::raw('COALESCE(ce.net_amount, o.net_amount) as order_net_amount'),
                    'cur.code as currency_code',
                    'a.code',
                    'a.name as product_name',
                    't.quantity_ordered',
                    't.net_amount',
                ])
                ->all());
        }

        return $lines
            ->sortBy(fn ($line) => [$customerOrder[$line->customer_id] ?? PHP_INT_MAX, -strtotime($line->created_at), $line->event_id])
            ->map(fn ($line) => [
                self::customerName($line),
                $line->email,
                self::dateTime($line->created_at),
                $line->reference,
                (float) $line->order_net_amount,
                $line->currency_code,
                $line->code,
                $line->product_name,
                $line->quantity_ordered !== null ? (float) $line->quantity_ordered : null,
                $line->net_amount !== null ? (float) $line->net_amount : null,
            ])
            ->values()
            ->all();
    }

    private static function customerName(object $row): ?string
    {
        return $row->name ?: ($row->contact_name ?: $row->email);
    }

    private static function channels(?string $trafficSourceTypes): string
    {
        return collect(explode(',', (string) $trafficSourceTypes))->filter()->map(fn (string $type) => WebsiteVisitorChannelEnum::typeLabel($type))->implode(', ');
    }

    private static function dateTime(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->format('Y-m-d H:i') : null;
    }

    private function missingPages(Website $website): array
    {
        $rows = $this->allRows('missing_pages', fn () => IndexWebsiteNotFoundPaths::make()->handle($website, 'missing_pages'));

        return [
            ['Path', 'Hits', 'Backlinks', 'Last seen', 'First seen', 'Last came from', 'State'],
            $rows->map(fn ($row) => [
                $row->path,
                (int) $row->hits,
                (int) $row->backlinks,
                self::date($row->last_seen_at),
                self::date($row->first_seen_at),
                $row->last_referrer,
                $row->is_ignored ? 'ignored' : ($row->is_fixed ? 'redirected' : 'open'),
            ])->all(),
        ];
    }

    private function referringDomains(?SeoSite $site): array
    {
        abort_unless((bool) $site, 404);

        $domain   = $site->domain;
        $runs     = SeoBacklinkSummary::where('domain', $domain)->orderByDesc('date')->limit(2)->pluck('date');
        $newSince = $runs->count() === 2 ? Carbon::parse($runs->first())->startOfDay() : null;

        $rows = $this->allRows('referring_domains', fn () => IndexSeoReferringDomains::make()->handle($site, $domain, $newSince, 'referring_domains'));

        return [
            ['Referring domain', 'Rank', 'Backlinks', 'Visits', 'Customers', 'Orders', 'Revenue', 'First seen', 'Our website', 'Lost'],
            $rows->map(fn ($row) => [
                $row->referring_domain,
                $row->rank,
                (int) $row->backlinks,
                (int) $row->visits,
                round((float) $row->customers, 2),
                round((float) $row->orders, 2),
                round((float) $row->revenue, 2),
                self::date($row->first_seen),
                $row->is_own_website ? 'yes' : 'no',
                self::date($row->lost_at),
            ])->all(),
        ];
    }

    private function backlinks(?SeoSite $site): array
    {
        abort_unless((bool) $site, 404);

        // Backlinks are a paid feature: without it the table is there, but empty
        $rows = $site->hasPaidFeatures() ? $this->allRows('backlinks', fn () => IndexSeoBacklinks::make()->handle($site, 'backlinks')) : collect();

        return [
            ['Linking page', 'Title', 'Linking domain', 'Domain rank', 'Our website', 'Anchor', 'Type', 'Dofollow', 'Our page', 'Our webpage', 'Broken', 'Status code', 'First seen', 'Last seen', 'Lost'],
            $rows->map(fn ($row) => [
                $row->source_url,
                $row->source_title,
                $row->source_domain,
                $row->domain_rank,
                $row->is_own_website ? 'yes' : 'no',
                $row->anchor,
                $row->link_type,
                $row->is_dofollow ? 'yes' : 'no',
                $row->target_url,
                $row->target_webpage_code,
                $row->is_broken ? 'yes' : 'no',
                $row->target_status_code,
                self::date($row->first_seen),
                self::date($row->last_seen),
                self::date($row->lost_at),
            ])->all(),
        ];
    }

    private function searchQueries(Website $website, ActionRequest $request, bool $lowCtrOnly): array
    {
        [$fromDate, $toDate] = $this->dates($request);

        $prefix = $lowCtrOnly ? WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES->value : WebsitePerformanceTablesEnum::SEARCH_QUERIES->value;
        $rows   = $this->allRows($prefix, fn () => IndexSearchConsoleQueries::make()->handle($website, $fromDate, $toDate, $prefix, $lowCtrOnly));

        return [
            ['Query', 'Clicks', 'Impressions', 'CTR %', 'Position', 'Pages', 'Pages shown (most clicks first)'],
            $rows->map(fn ($row) => [
                $row->query,
                (int) $row->clicks,
                (int) $row->impressions,
                (float) $row->ctr,
                $row->position !== null ? (float) $row->position : null,
                (int) $row->pages,
                implode('; ', $row->page_urls ?? []),
            ])->all(),
        ];
    }

    private function siteAuditIssuePages(?SeoSite $site, ActionRequest $request): array
    {
        abort_unless((bool) $site, 404);

        $issueType = CrawlIssueTypeEnum::tryFrom((string) $request->query('issue_type')) ?? abort(404);
        $audit     = IndexSiteAuditIssuePages::make()->latestAudit($site) ?? abort(404);

        $rows = $this->allRows('', fn () => IndexSiteAuditIssuePages::make()->handle($audit, $issueType));

        return [
            ['URL', 'Webpage', 'Status code', 'Internal links in', 'Response (ms)', 'Title', 'In sitemap', 'Details'],
            $rows->map(fn ($row) => [
                $row->url,
                $row->webpage_code,
                $row->status_code,
                (int) $row->inlinks,
                $row->response_ms,
                $row->title,
                $row->is_in_sitemap ? 'yes' : 'no',
                SiteAuditPagesSheet::detailsText($row->details ?? []),
            ])->all(),
        ];
    }

    /**
     * The keyword gap is filtered on screen, not on the server, so the button sends the group, the
     * intent and the best position along with the domains.
     */
    private function keywordGap(?SeoSite $site, ActionRequest $request): array
    {
        $domains = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('gap_domains', '')))));
        abort_if($domains === [], 404);

        abort_unless($site?->hasPaidFeatures(), 404);

        $gap          = GetKeywordGap::run($site, $domains);
        $group        = (string) $request->query('group', 'missing');
        $intent       = $request->query('intent');
        $bestPosition = $request->query('best') ? (int) $request->query('best') : null;

        $rows = collect($gap['rows'])
            ->filter(fn (array $row) => in_array($group, $row['groups'], true))
            ->filter(fn (array $row) => !$intent || $row['intent'] === $intent)
            ->filter(fn (array $row) => !$bestPosition || collect($row['positions'])->filter()->min() <= $bestPosition)
            ->take(self::MAX_ROWS);

        return [
            ['Keyword', 'Intent', 'Monthly searches', 'Difficulty', ...$gap['domains'], 'Groups'],
            $rows->map(fn (array $row) => [
                $row['keyword'],
                $row['intent'],
                $row['search_volume'],
                $row['keyword_difficulty'],
                ...array_map(fn ($domain) => $row['positions'][$domain], $gap['domains']),
                implode(', ', $row['groups']),
            ])->values()->all(),
        ];
    }

    /**
     * The keywords where another of our domains ranks above our site in its market (INI-756).
     */
    private function cannibalisation(?SeoSite $site): array
    {
        abort_unless($site && $site->ownership === SeoSiteOwnershipEnum::INTERNAL, 404);

        return [
            ['Keyword', 'Monthly searches', 'Our position', 'Our page', 'Our other domain', 'Its position', 'Its page', 'Traffic at stake'],
            collect(GetSeoCannibalisation::run($site)['rows'])->take(self::MAX_ROWS)->map(fn (array $row) => [
                $row['keyword'],
                $row['search_volume'],
                $row['position'],
                $row['url'],
                $row['sibling_domain'],
                $row['sibling_position'],
                $row['sibling_url'],
                $row['traffic'],
            ])->all(),
        ];
    }

    /**
     * Each check of each tracked keyword in the period: one row per keyword, country, device and day.
     */
    private function rankingHistory(?SeoSite $site, ActionRequest $request): array
    {
        abort_unless((bool) $site, 404);

        [$fromDate, $toDate] = $this->dates($request);

        $rows = DB::table('seo_keyword_rankings')
            ->join('seo_tracked_keywords', 'seo_tracked_keywords.id', '=', 'seo_keyword_rankings.tracked_keyword_id')
            ->where('seo_tracked_keywords.seo_site_id', $site->id)
            ->when($fromDate, fn ($query) => $query->where('seo_keyword_rankings.date', '>=', Carbon::parse($fromDate)->toDateString()))
            ->when($toDate, fn ($query) => $query->where('seo_keyword_rankings.date', '<=', Carbon::parse($toDate)->toDateString()))
            ->orderByDesc('seo_keyword_rankings.date')
            ->orderBy('seo_tracked_keywords.keyword')
            ->limit(self::MAX_ROWS)
            ->get(['seo_keyword_rankings.date', 'seo_tracked_keywords.keyword', 'seo_tracked_keywords.country_code', 'seo_tracked_keywords.device', 'seo_keyword_rankings.position', 'seo_keyword_rankings.ranking_url', 'seo_keyword_rankings.in_ai_overview']);

        return [
            ['Date', 'Keyword', 'Country', 'Device', 'Position', 'Ranking page', 'In AI Overview'],
            $rows->map(fn ($row) => [
                self::date($row->date),
                $row->keyword,
                $row->country_code,
                $row->device,
                $row->position,
                $row->ranking_url,
                $row->in_ai_overview ? 'yes' : 'no',
            ])->all(),
        ];
    }

    /**
     * The monthly search traffic of our domain and each competitor in the shop's market, as on the
     * Competitors page.
     */
    private function domainTraffic(Shop $shop, ActionRequest $request): array
    {
        $headings = ['Month', 'Domain', 'Our website', 'Organic traffic', 'Organic keywords', 'Paid traffic', 'Paid keywords'];

        if (!$shop->country || !$shop->language) {
            return [$headings, []];
        }

        [$fromDate, $toDate] = $this->dates($request);

        $ours    = StoreSerpResult::normaliseDomain($shop->website->domain);
        $domains = collect([$ours, ...($shop->seoSite?->competitors()->pluck('domain')->all() ?? [])])->map(fn ($domain) => StoreSerpResult::normaliseDomain($domain))->all();

        $rows = SeoDomainTraffic::query()
            ->whereIn('domain', $domains)
            ->where('country_code', $shop->country->code)
            ->where('language_code', strtolower($shop->language->code))
            ->when($fromDate, fn ($query) => $query->where('month', '>=', Carbon::parse($fromDate)->startOfMonth()->toDateString()))
            ->when($toDate, fn ($query) => $query->where('month', '<=', Carbon::parse($toDate)->toDateString()))
            ->orderByDesc('month')
            ->orderBy('domain')
            ->limit(self::MAX_ROWS)
            ->get();

        return [
            $headings,
            $rows->map(fn (SeoDomainTraffic $row) => [
                self::date($row->month),
                $row->domain,
                $row->domain === $ours ? 'yes' : 'no',
                (float) $row->organic_traffic,
                (int) $row->organic_keywords,
                (float) $row->paid_traffic,
                (int) $row->paid_keywords,
            ])->all(),
        ];
    }

    /**
     * An export from a tab of an SEO site (INI-711): our own sites export every table through their
     * shop; an external site has no shop or website data, so only its keyword tables.
     */
    public function inSite(SeoSite $seoSite, string $table, ActionRequest $request): BinaryFileResponse
    {
        abort_unless(in_array($table, self::TABLES, true), 404);

        $this->initialisationFromGroup(group(), $request);

        if ($seoSite->shop) {
            return $this->handle($seoSite->shop, $table, $request);
        }

        [$headings, $rows] = $this->siteTable($seoSite, $table, $request);

        return Excel::download(new SeoTableExport($headings, $rows), now()->format('Y-m-d').'-seo-'.str_replace('_', '-', $table).'-'.Str::slug($seoSite->domain).'.xlsx');
    }

    /**
     * The headings and rows of a table that needs only the SEO site, not a shop or website: for the
     * Excel export of an external site and for the Looker Studio API (HELP-5402).
     *
     * @return array{0: array<int, string>, 1: array<int, array<int, mixed>>}
     */
    public function siteTable(SeoSite $seoSite, string $table, ActionRequest $request): array
    {
        return match ($table) {
            'research'         => $this->research($seoSite, $request),
            'tracked_keywords' => $this->trackedKeywords($seoSite),
            'rankings'         => $this->rankings($seoSite),
            'ranking_history'  => $this->rankingHistory($seoSite, $request),
            'referring_domains' => $this->referringDomains($seoSite),
            'backlinks'        => $this->backlinks($seoSite),
            'site_audit_issue_pages' => $this->siteAuditIssuePages($seoSite, $request),
            'keyword_gap'      => $this->keywordGap($seoSite, $request),
            'cannibalisation'  => $this->cannibalisation($seoSite),
            default            => abort(404),
        };
    }

    /**
     * The Top pages and Performance tables of Website analytics > Traffic (INI-717, INI-719), with the
     * website's permissions.
     */
    public const array TRAFFIC_TABLES = ['top_pages', 'conversions'];

    /** @noinspection PhpUnusedParameterInspection */
    public function inTraffic(Organisation $organisation, Shop $shop, Website $website, string $table, ActionRequest $request): BinaryFileResponse
    {
        abort_unless(in_array($table, self::TRAFFIC_TABLES, true) && $shop->website?->id === $website->id, 404);

        $this->initialisationFromShop($shop, $request);

        return $this->handle($shop, $table, $request);
    }
}
