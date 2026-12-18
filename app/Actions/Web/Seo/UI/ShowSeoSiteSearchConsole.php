<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\Helpers\Dashboard\DashboardIntervalFilters;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Traits\Dashboards\WithDashboardIntervalOption;
use App\Actions\Traits\Dashboards\WithPerformanceDateResolution;
use App\Actions\Web\SearchConsole\GetWebsiteSearchConsoleStats;
use App\Actions\Web\SearchConsole\UI\IndexSearchConsoleQueries;
use App\Actions\Web\Webpage\UI\IndexWebpagesPerformance;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Enums\Helpers\Period\ComparePeriodEnum;
use App\Enums\UI\Web\WebsitePerformanceTablesEnum;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Helpers\ComparePeriod;
use App\Http\Resources\Web\SearchConsoleQueryResource;
use App\Http\Resources\Web\WebpagePerformanceResource;
use App\Models\Web\SeoSite;
use App\Models\Web\Website;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Search Console tab of an SEO site: Google Search clicks, impressions and positions in the period, the
 * queries, the low CTR queries and, for our own websites, each webpage's performance (INI-715). A site without a
 * website of ours reads the property connected on it with Check access (INI-759).
 */
class ShowSeoSiteSearchConsole extends OrgAction
{
    use WithDashboardIntervalOption;
    use WithPerformanceDateResolution;
    use WithSeoSiteWorkspace;
    use WithWebAuthorisation;

    public const array TABS = [WebsitePerformanceTablesEnum::SEARCH_QUERIES->value, WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES->value, WebsitePerformanceTablesEnum::WEBPAGES->value];

    public const array SEO_SITE_TABS = [WebsitePerformanceTablesEnum::SEARCH_QUERIES->value, WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES->value];

    private ComparePeriod $compare;

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request)->withTab($seoSite->website ? self::TABS : self::SEO_SITE_TABS);
        $this->compare = ComparePeriod::fromRequest($request, ComparePeriodEnum::PREVIOUS_PERIOD);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $website      = $site->website ?? $site;
        $userSettings = $request->user()->settings;
        $interval     = DateIntervalEnum::tryFrom(Arr::get($userSettings, 'selected_interval', 'all')) ?? DateIntervalEnum::ALL;

        [$fromDate, $toDate] = $this->resolvePerformanceDates($interval, $userSettings);

        return Inertia::render(
            'Org/Web/SeoSiteSearchConsole',
            [
                ...$this->workspaceProps($site, SeoSiteTabsEnum::SEARCH_CONSOLE),
                'intervals' => [
                    'options'        => $this->dashboardIntervalOption(),
                    'value'          => $interval->value,
                    'range_interval' => DashboardIntervalFilters::run($interval, $userSettings),
                ],
                'settings'  => [],
                'compare'   => $this->compare->prop(
                    $fromDate ? Carbon::parse($fromDate)->startOfDay() : null,
                    $fromDate ? Carbon::parse($toDate ?? today())->startOfDay() : null,
                    ComparePeriodEnum::PREVIOUS_PERIOD
                ),
                'domain'     => $website->domain,
                'connection' => $site->website ? null : [
                    'connect'    => ['name' => 'grp.models.group.seo_site.search_console.connect', 'parameters' => [$site->id], 'method' => 'post'],
                    'disconnect' => ['name' => 'grp.models.group.seo_site.search_console.disconnect', 'parameters' => [$site->id], 'method' => 'delete'],
                ],
                'tabs'       => [
                    'current'    => $this->tab,
                    'navigation' => WebsitePerformanceTablesEnum::navigationOnly($site->website ? self::TABS : self::SEO_SITE_TABS),
                ],
                'search'    => fn () => GetWebsiteSearchConsoleStats::run($website, $fromDate, $toDate, $this->compare),
                'sitemaps'  => fn () => $site->website ? DB::table('search_console_sitemaps')
                    ->where('website_id', $site->website->id)
                    ->orderByDesc('is_sitemaps_index')
                    ->orderBy('path')
                    ->get(['path', 'is_sitemaps_index', 'is_pending', 'last_submitted_at', 'last_downloaded_at', 'submitted_pages', 'errors', 'warnings', 'updated_at']) : [],

                WebsitePerformanceTablesEnum::SEARCH_QUERIES->value => $this->tabProp(
                    WebsitePerformanceTablesEnum::SEARCH_QUERIES,
                    fn () => SearchConsoleQueryResource::collection(IndexSearchConsoleQueries::run($website, $fromDate, $toDate, WebsitePerformanceTablesEnum::SEARCH_QUERIES->value))
                ),

                WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES->value => $this->tabProp(
                    WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES,
                    fn () => SearchConsoleQueryResource::collection(IndexSearchConsoleQueries::run($website, $fromDate, $toDate, WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES->value, lowCtrOnly: true))
                ),

                WebsitePerformanceTablesEnum::WEBPAGES->value => $this->tabProp(
                    WebsitePerformanceTablesEnum::WEBPAGES,
                    fn () => WebpagePerformanceResource::collection(IndexWebpagesPerformance::run($website, $fromDate, $toDate, WebsitePerformanceTablesEnum::WEBPAGES->value))
                        ->additional([
                            'periods'         => IndexWebpagesPerformance::periods($website, $fromDate, $toDate),
                            'min_for_percent' => IndexWebpagesPerformance::MIN_FOR_PERCENT,
                        ])
                ),
            ]
        )->table($this->tableStructure($website));
    }

    /**
     * Only the table of the open tab is built.
     */
    private function tableStructure(Website|SeoSite $website): Closure
    {
        return match (WebsitePerformanceTablesEnum::from($this->tab)) {
            WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES => IndexSearchConsoleQueries::make()->tableStructure(prefix: WebsitePerformanceTablesEnum::SEARCH_OPPORTUNITIES->value, lowCtrOnly: true),
            WebsitePerformanceTablesEnum::WEBPAGES             => IndexWebpagesPerformance::make()->tableStructure(prefix: WebsitePerformanceTablesEnum::WEBPAGES->value),
            default                                    => IndexSearchConsoleQueries::make()->tableStructure(prefix: WebsitePerformanceTablesEnum::SEARCH_QUERIES->value),
        };
    }

    private function tabProp(WebsitePerformanceTablesEnum $tab, Closure $resolver): mixed
    {
        return $this->tab === $tab->value ? $resolver : Inertia::optional($resolver);
    }
}
