<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Tue, 06 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Website\UI;

use App\Actions\Helpers\Dashboard\DashboardIntervalFilters;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Traits\Dashboards\WithDashboardIntervalOption;
use App\Actions\Traits\Dashboards\WithPerformanceDateResolution;
use App\Actions\Web\Webpage\UI\IndexWebpagesPerformance;
use App\Actions\Web\Website\PruneWebsitePageViews;
use App\Actions\Web\Website\PruneWebsiteVisitors;
use App\Actions\Web\WebsitePageView\GetWebsiteOrderJourney;
use App\Actions\Web\WebsitePageView\GetWebsiteOrderJourneys;
use App\Actions\Web\WebsitePageView\UI\IndexWebsitePageViews;
use App\Actions\Web\WebsiteVisitor\UI\IndexWebsiteVisitors;
use App\Http\Resources\Web\WebsitePageViewResource;
use App\Http\Resources\Web\WebsiteVisitorResource;
use App\Actions\Web\Website\GetWebsitePerformanceStats;
use App\Actions\Web\Website\WithWebsiteAnalyticsSubNavigation;
use App\Actions\Web\WebsiteConversionEvent\GetWebsiteCustomerConversions;
use App\Actions\Web\WebsiteConversionEvent\UI\IndexWebsiteConversionCustomers;
use App\Enums\UI\Web\SeoDashboardPageTabsEnum;
use App\Enums\UI\Web\SeoDashboardTabsEnum;
use App\Http\Resources\Web\WebpagePerformanceResource;
use App\Http\Resources\Web\WebsiteConversionCustomerResource;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Enums\Helpers\Period\ComparePeriodEnum;
use App\Helpers\ComparePeriod;
use App\Enums\Web\WebsiteConversionEvent\WebsiteConversionEventTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Website;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * Traffic of a website: visitors, page views, customer journeys and conversions, moved as they were
 * from the shop SEO dashboard (INI-717). Its SEO parts are tabs of the SEO site (INI-715).
 */
class ShowWebsiteTraffic extends OrgAction
{
    use WithWebsiteAnalyticsSubNavigation;
    use WithDashboardIntervalOption;
    use WithPerformanceDateResolution;
    use WithWebAuthorisation;

    private SeoDashboardTabsEnum $tableTab = SeoDashboardTabsEnum::WEBPAGES;

    private int $journeyDays = GetWebsiteOrderJourneys::DAY_OPTIONS[0];

    private int $journeyPurchaseId = 0;

    private int $journeyPage = 1;

    private int $conversionCustomerId = 0;

    private ?WebsiteConversionEventTypeEnum $conversionType = null;

    private ComparePeriod $compare;

    /**
     * @var array{sources: array<int, string>, visits: string|null, min: float|null, max: float|null, landing: string|null, search: string|null}
     */
    private array $journeyFilters = [];

    public const array PAGE_TABS = ['overview', 'visitors', 'page_views', 'journey'];

    public const array TABLE_TABS = ['webpages', 'conversions'];

    public function handle(Website $website): Website
    {
        return $website;
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): Website
    {
        $this->initialisationFromShop($shop, $request)->withTab(self::PAGE_TABS);

        $this->compare  = ComparePeriod::fromRequest($request, ComparePeriodEnum::PREVIOUS_PERIOD);
        $this->tableTab = in_array($request->query('table'), self::TABLE_TABS, true) ? SeoDashboardTabsEnum::from($request->query('table')) : SeoDashboardTabsEnum::WEBPAGES;

        $journeyDays             = (int) $request->query('journey_days');
        $this->journeyDays       = in_array($journeyDays, GetWebsiteOrderJourneys::DAY_OPTIONS, true) ? $journeyDays : GetWebsiteOrderJourneys::DAY_OPTIONS[0];
        $this->journeyPurchaseId = (int) $request->query('journey_order');
        $this->journeyPage       = max(1, (int) $request->query('journey_page'));
        $this->conversionCustomerId = (int) $request->query('conversion_customer');
        $this->conversionType       = WebsiteConversionEventTypeEnum::tryFrom((string) $request->query('conversion_type'));
        $this->journeyFilters    = GetWebsiteOrderJourneys::normaliseFilters([
            'sources' => $request->query('journey_sources'),
            'visits'  => $request->query('journey_visits'),
            'min'     => $request->query('journey_min'),
            'max'     => $request->query('journey_max'),
            'landing' => $request->query('journey_landing'),
            'search'  => $request->query('journey_search'),
        ]);

        return $this->handle($website);
    }

    public function htmlResponse(Website $website, ActionRequest $request): Response
    {
        $shop         = $website->shop;
        $title        = __('Traffic');
        $userSettings = $request->user()->settings;
        $interval     = DateIntervalEnum::tryFrom(Arr::get($userSettings, 'selected_interval', 'all')) ?? DateIntervalEnum::ALL;

        [$fromDate, $toDate] = $this->resolvePerformanceDates($interval, $userSettings);

        $visitorsIndex = IndexWebsiteVisitors::make();

        $inertiaResponse = Inertia::render(
            'Org/Web/WebsiteTraffic',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => $title,
                'pageHead'    => [
                    'icon'          => [
                        'icon'  => ['fal', 'fa-chart-line'],
                        'title' => __('Traffic')
                    ],
                    'title'         => $title,
                    'subNavigation' => $this->getWebsiteAnalyticsNavigation($website),
                ],
                'intervals'   => [
                    'options'        => $this->dashboardIntervalOption(),
                    'value'          => $interval->value,
                    'range_interval' => DashboardIntervalFilters::run($interval, $userSettings),
                ],
                'settings'    => [],
                'compare'     => $this->compare->prop(
                    $fromDate ? Carbon::parse($fromDate)->startOfDay() : null,
                    $fromDate ? Carbon::parse($toDate ?? today())->startOfDay() : null,
                    ComparePeriodEnum::PREVIOUS_PERIOD
                ),
                'website'     => $website ? [
                    'name'   => $website->name,
                    'domain' => $website->domain,
                    'url'    => $website->getUrl(),
                    'route'  => [
                        'name'       => 'grp.org.shops.show.web.websites.show',
                        'parameters' => [$shop->organisation->slug, $shop->slug, $website->slug],
                    ],
                ] : null,
                'pageTabs'    => [
                    'current'    => $this->tab,
                    'navigation' => SeoDashboardPageTabsEnum::navigationOnly(self::PAGE_TABS),
                ],
                'tabs'        => [
                    'current'    => $this->tableTab->value,
                    'navigation' => SeoDashboardTabsEnum::navigationOnly(self::TABLE_TABS),
                ],
                'performance' => $this->overviewProp(fn () => $website
                    ? GetWebsitePerformanceStats::run($website, $fromDate, $toDate, $this->compare)
                    : null),
                SeoDashboardTabsEnum::WEBPAGES->value => $this->tabProp(
                    SeoDashboardTabsEnum::WEBPAGES,
                    $website,
                    fn (Website $website) => WebpagePerformanceResource::collection(IndexWebpagesPerformance::run($website, $fromDate, $toDate, SeoDashboardTabsEnum::WEBPAGES->value))
                        ->additional([
                            'periods'         => IndexWebpagesPerformance::periods($website, $fromDate, $toDate),
                            'min_for_percent' => IndexWebpagesPerformance::MIN_FOR_PERCENT,
                        ])
                ),

                SeoDashboardPageTabsEnum::VISITORS->value => $this->tabProp(
                    SeoDashboardPageTabsEnum::VISITORS,
                    $website,
                    fn (Website $website) => [
                        'table'          => WebsiteVisitorResource::collection($visitorsIndex->handle($website, SeoDashboardPageTabsEnum::VISITORS->value)),
                        'retention_days' => PruneWebsiteVisitors::RETENTION_DAYS,
                    ]
                ),

                SeoDashboardPageTabsEnum::PAGE_VIEWS->value => $this->tabProp(
                    SeoDashboardPageTabsEnum::PAGE_VIEWS,
                    $website,
                    fn (Website $website) => [
                        'table'          => WebsitePageViewResource::collection(IndexWebsitePageViews::make()->handle($website, prefix: SeoDashboardPageTabsEnum::PAGE_VIEWS->value)),
                        'retention_days' => PruneWebsitePageViews::RETENTION_DAYS,
                    ]
                ),

                SeoDashboardPageTabsEnum::JOURNEY->value => $this->journeyProp($website),

                'journey_order' => Inertia::optional(fn () => $website && $this->journeyPurchaseId
                    ? GetWebsiteOrderJourney::run($website, $this->journeyPurchaseId)
                    : null),

                SeoDashboardTabsEnum::CONVERSIONS->value => $this->tabProp(
                    SeoDashboardTabsEnum::CONVERSIONS,
                    $website,
                    function (Website $website) use ($fromDate, $toDate) {
                        $index     = IndexWebsiteConversionCustomers::make();
                        $customers = $index->handle($website, $fromDate, $toDate, SeoDashboardTabsEnum::CONVERSIONS->value, withTotals: true);

                        return WebsiteConversionCustomerResource::collection($customers)->additional(['totals' => $index->totals]);
                    }
                ),

                'conversion_detail' => Inertia::optional(fn () => $website && $this->conversionCustomerId && $this->conversionType
                    ? GetWebsiteCustomerConversions::run($website, $this->conversionCustomerId, $this->conversionType, $fromDate, $toDate)
                    : null),
            ]
        );

        return $inertiaResponse->table($this->tableStructure($website, $fromDate, $toDate, $visitorsIndex));
    }

    /**
     * Only the table of the open tab is built: the Visitors and Missing pages tables count their
     * filters when they are built, which every other tab would pay for. A change of the table tab
     * asks for `queryBuilderProps` along with the tab.
     */
    private function tableStructure(Website $website, ?string $fromDate, ?string $toDate, IndexWebsiteVisitors $visitorsIndex): ?Closure
    {
        return match (SeoDashboardPageTabsEnum::tryFrom((string) $this->tab)) {
            SeoDashboardPageTabsEnum::VISITORS      => $visitorsIndex->tableStructure($website, prefix: SeoDashboardPageTabsEnum::VISITORS->value),
            SeoDashboardPageTabsEnum::PAGE_VIEWS    => IndexWebsitePageViews::make()->tableStructure(prefix: SeoDashboardPageTabsEnum::PAGE_VIEWS->value),
            SeoDashboardPageTabsEnum::OVERVIEW      => match ($this->tableTab) {
                SeoDashboardTabsEnum::WEBPAGES             => IndexWebpagesPerformance::make()->tableStructure(prefix: SeoDashboardTabsEnum::WEBPAGES->value),
                SeoDashboardTabsEnum::CONVERSIONS          => IndexWebsiteConversionCustomers::make()->tableStructure($website, $fromDate, $toDate, prefix: SeoDashboardTabsEnum::CONVERSIONS->value),
                default                                    => null,
            },
            default                                 => null,
        };
    }

    private function tabProp(SeoDashboardTabsEnum|SeoDashboardPageTabsEnum $tab, ?Website $website, Closure $resolver): mixed
    {
        $prop = fn () => $website ? $resolver($website) : null;

        $isOpen = $tab instanceof SeoDashboardPageTabsEnum
            ? $this->tab === $tab->value
            : $this->tab === SeoDashboardPageTabsEnum::OVERVIEW->value && $this->tableTab === $tab;

        return $isOpen ? $prop : Inertia::optional($prop);
    }

    private function journeyProp(?Website $website): mixed
    {
        $resolver = fn () => $website ? [
            'days'    => $this->journeyDays,
            'filters' => $this->journeyFilters,
            ...GetWebsiteOrderJourneys::run($website, now()->subDays($this->journeyDays)->startOfDay(), now(), $this->journeyFilters, $this->journeyPage),
        ] : null;

        return $this->tab === SeoDashboardPageTabsEnum::JOURNEY->value ? Inertia::defer($resolver) : Inertia::optional($resolver);
    }

    private function overviewProp(Closure $resolver): mixed
    {
        return $this->tab === SeoDashboardPageTabsEnum::OVERVIEW->value ? $resolver : Inertia::optional($resolver);
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowWebsiteAnalyticsDashboard::make()->getBreadcrumbs('grp.org.shops.show.web.analytics.dashboard', Arr::only($routeParameters, ['organisation', 'shop', 'website'])),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.shops.show.web.analytics.traffic',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'website']),
                        ],
                        'label' => __('Traffic'),
                    ]
                ]
            ]
        );
    }
}
