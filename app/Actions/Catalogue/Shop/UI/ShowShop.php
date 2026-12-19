<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Thu, 18 May 2023 14:27:38 Central European Summer, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

namespace App\Actions\Catalogue\Shop\UI;

use App\Actions\Masters\Competitor\UI\ShowCompetitorsDashboard;
use App\Actions\Catalogue\Shop\SalesTarget\GetShopMonthSalesTarget;
use App\Actions\Catalogue\Shop\SalesTarget\GetShopYearSalesTarget;
use App\Actions\CRM\Customer\GetShopCustomersDashboard;
use App\Enums\Dashboards\ShopDashboardSectionsEnum;
use App\Actions\Catalogue\SalesAnalysis\GetShopSalesAnalysis;
use App\Actions\Dashboard\ShowOrganisationDashboard;
use App\Actions\Helpers\Dashboard\DashboardIntervalFilters;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopDashboardAuthorisation;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Actions\Traits\Dashboards\Settings\WithDashboardCurrencyTypeSettings;
use App\Actions\Traits\Dashboards\WithDashboardIntervalOption;
use App\Actions\Traits\Dashboards\WithDashboardSettings;
use App\Actions\Traits\Dashboards\WithDashboardTableTabResolution;
use App\Actions\Traits\Dashboards\WithPerformanceDateResolution;
use App\Actions\Traits\WithDashboard;
use App\Actions\Traits\WithTabsBox;
use App\Enums\Dashboards\ShopDashboardSalesTableTabsEnum;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowShop extends OrgAction
{
    use WithShopDashboardAuthorisation;
    use WithDashboard;
    use WithDashboardCurrencyTypeSettings;
    use WithDashboardIntervalOption;
    use WithDashboardSettings;
    use WithDashboardTableTabResolution;
    use WithPerformanceDateResolution;
    use WithTabsBox;
    use GetPlatformLogo;

    public function handle(Shop $shop): Shop
    {
        return $shop;
    }

    public function htmlResponse(Shop $shop, ActionRequest $request): Response
    {
        return Inertia::render('Org/Catalogue/Shop', [
            'title'            => __('Shop').' '.$shop->code,
            'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
            'dashboard'   => fn () => $this->dashboard($shop, $request),
            'competitors' => $shop->master_shop_id && $request->user()->authTo('masters.view')
                ? Inertia::optional(fn () => ShowCompetitorsDashboard::summary($shop->group, [$shop->master_shop_id]))
                : null,
            'customers_dashboard'   => Inertia::optional(fn () => GetShopCustomersDashboard::run($shop)),
            'sales_analysis'        => Inertia::optional(fn () => GetShopSalesAnalysis::run($shop, $request->only(['from', 'to', 'compareFrom', 'compareTo', 'partners']))),
            'language_reach'        => $shop->type === ShopTypeEnum::DROPSHIPPING ? Inertia::optional(fn () => GetShopLanguageReach::run($shop)) : null,
        ]);
    }

    private function dashboard(Shop $shop, ActionRequest $request): array
    {
        $userSettings = $request->user()->settings;

        $tabsNavigation = ShopDashboardSalesTableTabsEnum::navigation($shop);
        $validTabs  = array_keys(array_filter($tabsNavigation, fn ($tab) => !isset($tab['route'])));
        $currentTab     = $this->resolveDashboardTableTab($validTabs, $userSettings, 'shop_dashboard_tab');
        $currentTabEnum = ShopDashboardSalesTableTabsEnum::from($currentTab);

        $savedInterval = DateIntervalEnum::tryFrom(Arr::get($userSettings, 'selected_interval', 'all')) ?? DateIntervalEnum::ALL;
        [$fromDate, $toDate] = $this->resolveSalesTableDates($savedInterval, $userSettings);

        $timeSeriesData      = GetShopDashboardTimeSeriesData::run($shop, ['shops', $currentTabEnum->dataKey()], $fromDate, $toDate, null, $this->dashboardPartnerSales($userSettings));
        $shopTimeSeriesStats = $timeSeriesData['shops'];

        $waitingItemsData = $this->buildWaitingItemsData($shop, $request);
        $tabsBox          = $this->getTabsBox($shop, $waitingItemsData);

        $dashboard = [
            'super_blocks' => [
                [
                    'id'        => 'shop_dashboard_tab',
                    'intervals' => [
                        'options'        => $this->dashboardIntervalOption(),
                        'value'          => $savedInterval,
                        'range_interval' => DashboardIntervalFilters::run($savedInterval, $userSettings)
                    ],
                    'settings'  => [
                        'model_state_type'    => $this->dashboardModelStateTypeSettings($userSettings, 'left'),
                        'partners_type'       => $this->dashboardPartnersTypeSettings($userSettings),
                        'data_display_type'   => $this->dashboardDataDisplayTypeSettings($userSettings),
                        'currency_type'       => $this->dashboardCurrencyTypeSettings($this->organisation, $userSettings),
                    ],
                    'sections'        => [
                        'navigation' => ShopDashboardSectionsEnum::navigation($shop),
                        'current'    => ShopDashboardSectionsEnum::current($shop, $userSettings, $request->query('section')),
                    ],
                    'month_target' => GetShopMonthSalesTarget::run($shop, $request->user()),
                    'year_target' => GetShopYearSalesTarget::run($shop, $request->user()),
                    'shop_blocks' => [
                        'interval_data'        => $shopTimeSeriesStats,
                        'currency_code'        => $shop->currency->code,
                        'average_clv'          => $shop->stats->average_clv ?? 0,
                        'average_historic_clv' => $shop->stats->average_historic_clv ?? 0,
                    ],
                    'tabs_box' => [
                        'current'    => $this->tab,
                        'navigation' => $tabsBox
                    ],
                    'widgets_route' => [
                        'name'       => 'grp.org.shops.show.dashboard.widgets',
                        'parameters' => ['organisation' => $this->organisation->slug, 'shop' => $shop->slug],
                    ],
                ],
            ],
        ];

        if ($shop->type->value === 'dropshipping') {
            $dashboard['super_blocks'][0]['channel_health'] = $this->getChannelHealthStats($shop);
            $dashboard['super_blocks'][0]['language_reach_enabled'] = true;
            $dashboard['super_blocks'][0]['brands_link']    = ShopDashboardSalesTableTabsEnum::brandsLink($shop);
        }

        $primaryTables  = ShopDashboardSalesTableTabsEnum::tablesForTabs($shop, $timeSeriesData, [$currentTabEnum]);

        $dashboard['super_blocks'][0]['blocks'] = [
            [
                'id'              => 'sales_table',
                'type'            => 'table',
                'current_tab'     => $currentTab,
                'tabs'            => $tabsNavigation,
                'tables'          => $primaryTables,
                'charts'          => [],
                'tab_fetch_route' => [
                    'name'       => 'grp.org.shops.show.dashboard.tab-data',
                    'parameters' => ['organisation' => $this->organisation->slug, 'shop' => $shop->slug],
                ],
            ],
        ];

        return $dashboard;
    }

    private function getChannelHealthStats(Shop $shop): array
    {
        $orgSlug  = $this->organisation->slug;
        $shopSlug = $shop->slug;

        return CustomerSalesChannel::query()
            ->join('platforms', 'customer_sales_channels.platform_id', '=', 'platforms.id')
            ->where('customer_sales_channels.shop_id', $shop->id)
            ->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN)
            ->whereNull('customer_sales_channels.deleted_at')
            ->where('platforms.type', '!=', PlatformTypeEnum::MANUAL->value)
            ->selectRaw("
                platforms.id,
                platforms.name,
                platforms.slug,
                platforms.type,
                CAST(SUM(CASE WHEN customer_sales_channels.platform_status = true THEN 1 ELSE 0 END) AS INTEGER) as ok,
                CAST(SUM(CASE WHEN customer_sales_channels.platform_status = false THEN 1 ELSE 0 END) AS INTEGER) as problem,
                CAST(SUM(CASE WHEN customer_sales_channels.platform_status = true AND customer_sales_channels.number_orders > 0 THEN 1 ELSE 0 END) AS INTEGER) as ok_with_invoices,
                CAST(SUM(CASE WHEN customer_sales_channels.platform_status = true AND customer_sales_channels.last_order_created_at >= NOW() - INTERVAL '30 days' THEN 1 ELSE 0 END) AS INTEGER) as ok_with_recent_invoices
            ")
            ->groupBy('platforms.id', 'platforms.name', 'platforms.slug', 'platforms.type')
            ->orderBy('platforms.name')
            ->get()
            ->map(function ($row) use ($orgSlug, $shopSlug) {
                $channelsRoute = [
                    'name'       => 'grp.org.shops.show.crm.platforms.show',
                    'parameters' => [
                        'organisation' => $orgSlug,
                        'shop'         => $shopSlug,
                        'platform'     => $row->slug,
                        'tab'          => 'channels',
                    ],
                ];

                return [
                    'name'                    => $row->name,
                    'type'                    => $row->type,
                    'logo'                    => $this->getPlatformLogo($row->type),
                    'ok'                      => (int) $row->ok,
                    'problem'                 => (int) $row->problem,
                    'ok_with_invoices'        => (int) $row->ok_with_invoices,
                    'ok_with_recent_invoices' => (int) $row->ok_with_recent_invoices,
                    'routes'                  => [
                        'problem'                 => array_merge($channelsRoute, ['parameters' => array_merge($channelsRoute['parameters'], ['bucket' => 'problem'])]),
                        'ok'                      => array_merge($channelsRoute, ['parameters' => array_merge($channelsRoute['parameters'], ['bucket' => 'ok'])]),
                        'ok_with_invoices'        => array_merge($channelsRoute, ['parameters' => array_merge($channelsRoute['parameters'], ['bucket' => 'ok_with_invoices'])]),
                        'ok_with_recent_invoices' => array_merge($channelsRoute, ['parameters' => array_merge($channelsRoute['parameters'], ['bucket' => 'ok_with_recent_invoices'])]),
                    ],
                ];
            })
            ->values()
            ->toArray();
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): Shop
    {
        $this->initialisationFromShop($shop, $request);

        return $this->handle($shop);
    }

    public function getBreadcrumbs(array $routeParameters, ?string $suffix = null): array
    {
        $shop = Shop::query()->select('code')->where('slug', $routeParameters['shop'])->firstOrFail();

        return array_merge(
            ShowOrganisationDashboard::make()->getBreadcrumbs(Arr::only($routeParameters, 'organisation')),
            [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => [
                                'name'       => 'grp.org.shops.index',
                                'parameters' => Arr::only($routeParameters, 'organisation')
                            ],
                            'label' => __('Shops'),
                            'icon'  => 'fal fa-bars'
                        ],
                        'model' => [
                            'route' => [
                                'name'       => 'grp.org.shops.show.dashboard.show',
                                'parameters' => Arr::only($routeParameters, ['organisation', 'shop']),
                            ],
                            'label' => $shop->code,
                            'icon'  => 'fal fa-bars',
                        ],
                    ],
                    'suffix' => $suffix,
                ],
            ],
        );
    }
}
