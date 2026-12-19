<?php

namespace App\Actions\UI\Dashboards;

use App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn;
use App\Actions\Masters\Competitor\UI\ShowCompetitorsDashboard;
use App\Actions\Catalogue\Shop\SalesTarget\GetShopMonthSalesTarget;
use App\Actions\Catalogue\Shop\SalesTarget\GetShopYearSalesTarget;
use App\Actions\Helpers\Dashboard\DashboardIntervalFilters;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGroupDashboardSalesAuthorisation;
use App\Actions\Traits\Dashboards\Settings\WithDashboardCurrencyTypeSettings;
use App\Actions\Traits\Dashboards\WithDashboardIntervalOption;
use App\Actions\Traits\Dashboards\WithDashboardSettings;
use App\Actions\Traits\Dashboards\WithDashboardTableTabResolution;
use App\Actions\Traits\Dashboards\WithLatestStockHistory;
use App\Actions\Traits\Dashboards\WithPerformanceDateResolution;
use App\Actions\Traits\WithDashboard;
use App\Actions\Traits\WithTabsBox;
use App\Enums\Dashboards\GroupDashboardSalesTableTabsEnum;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowGroupDashboard extends OrgAction
{
    use WithDashboard;
    use WithDashboardSettings;
    use WithDashboardIntervalOption;
    use WithDashboardCurrencyTypeSettings;
    use WithDashboardTableTabResolution;
    use WithLatestStockHistory;
    use WithTabsBox;
    use WithPerformanceDateResolution;
    use WithGroupDashboardSalesAuthorisation;

    public function handle(Group $group, ActionRequest $request): Response
    {
        $user       = $request->user();
        $operations = fn () => $this->operations($user);

        if (!$this->canViewGroupDashboardSales($user)) {
            return Inertia::render(
                'Dashboard/GrpDashboard',
                [
                    'title'       => __('Dashboard Group'),
                    'breadcrumbs' => $this->getBreadcrumbs(__('Dashboard')),
                    'dashboard'   => [
                        'super_blocks' => []
                    ],
                    'operations'  => $operations,
                    'productDevelopmentsWaiting' => ProductDevelopmentWaitingOn::dashboardWidget($user),
                ]
            );
        }

        return Inertia::render(
            'Dashboard/GrpDashboard',
            [
                'title'              => __('Dashboard Group'),
                'breadcrumbs'        => $this->getBreadcrumbs(__('Dashboard')),
                'dashboard'          => fn () => $this->dashboard($group, $user),
                'salesTargets'       => Inertia::defer(fn () => [
                    'month' => GetShopMonthSalesTarget::run($group, $user),
                    'year'  => GetShopYearSalesTarget::run($group, $user),
                ]),
                'competitors'        => $user->authTo('masters.view') ? Inertia::optional(fn () => ShowCompetitorsDashboard::summary($group)) : null,
                'stockHistoryGroup'  => fn () => $this->getGroupStockHistoryData($group),
                'warehouseOverview'  => Inertia::defer(fn () => GetGroupWarehouseDashboardData::run($group)),
                'operations'         => $operations,
                'productDevelopmentsWaiting' => ProductDevelopmentWaitingOn::dashboardWidget($user),
            ]
        );
    }

    private function dashboard(Group $group, User $user): array
    {
        $userSettings = $user->settings;

        $tabValues      = GroupDashboardSalesTableTabsEnum::values();
        $currentTab     = $this->resolveDashboardTableTab($tabValues, $userSettings, 'group_dashboard_tab');
        $currentTabEnum = GroupDashboardSalesTableTabsEnum::from($currentTab);

        $saved_interval   = DateIntervalEnum::tryFrom(Arr::get($userSettings, 'selected_interval', 'all')) ?? DateIntervalEnum::ALL;
        $performanceDates = $this->resolveSalesTableDates($saved_interval, $userSettings);

        $timeSeriesData  = GetGroupDashboardTimeSeriesData::run($group, $performanceDates[0], $performanceDates[1], null, $this->dashboardPartnerSales($userSettings));
        $tabNavigation   = GroupDashboardSalesTableTabsEnum::navigation();
        $primaryTables   = GroupDashboardSalesTableTabsEnum::tablesForTabs($group, $timeSeriesData, [$currentTabEnum]);
        $secondaryTables = GroupDashboardSalesTableTabsEnum::tablesForTabs($group, $timeSeriesData, [$currentTabEnum], true);

        return [
            'super_blocks' => [
                [
                    'id'        => 'group_dashboard_tab',
                    'intervals' => [
                        'options'        => $this->dashboardIntervalOption(),
                        'value'          => $saved_interval,
                        'range_interval' => DashboardIntervalFilters::run($saved_interval, $userSettings)
                    ],
                    'settings'  => [
                        'model_state_type'    => $this->dashboardModelStateTypeSettings($userSettings, 'left'),
                        'partners_type'       => $this->dashboardPartnersTypeSettings($userSettings),
                        'data_display_type'   => $this->dashboardDataDisplayTypeSettings($userSettings),
                        'currency_type'       => $this->dashboardCurrencyTypeSettings($group, $userSettings),
                    ],
                    'blocks'    => [
                        [
                            'id'          => 'sales_table',
                            'type'        => 'table',
                            'current_tab' => $currentTab,
                            'tabs'        => $tabNavigation,
                            'tables'      => $primaryTables,
                            'tab_fetch_route' => [
                                'name' => 'grp.dashboard.tab-data',
                            ],
                            'charts'      => [],
                        ]
                    ],
                    'blocks_2'    => [
                        [
                            'id'          => 'sales_table_2',
                            'type'        => 'table',
                            'tabs'        => $tabNavigation,
                            'tables'      => $secondaryTables,
                        ]
                    ],
                    'tabs_box'    => [
                        'current'    => $this->tab,
                        'navigation' => $this->getTabsBox($group)
                    ],
                ]
            ],
        ];
    }

    /**
     * Goods in, goods out and fulfilment staff open on Operations unless they chose another tab;
     * the choice is kept in the user's settings.
     */
    private function operations(User $user): ?array
    {
        if (GetOperationsDashboardData::warehousesFor($user)->isEmpty()) {
            return null;
        }

        $saved = Arr::get($user->settings ?? [], 'group_dashboard_section');

        return [
            'section' => in_array($saved, ['sales', 'warehouse', 'operations'], true)
                ? $saved
                : (GetOperationsDashboardData::isOperationsLanding($user) || !$this->canViewGroupDashboardSales($user) ? 'operations' : 'sales'),
            'route'   => ['name' => 'grp.dashboard.operations'],
        ];
    }

    public function asController(ActionRequest $request): Response|RedirectResponse
    {
        $group = group();

        if (!$request->user()->hasGroupAccess() && !$request->user()->canViewSales() && GetOperationsDashboardData::warehousesFor($request->user())->isEmpty()) {
            $organisation = $request->user()->authorisedOrganisations()->first();
            abort_unless($organisation, 403);

            return redirect()->route('grp.org.dashboard.show', $organisation->slug);
        }

        $this->initialisationFromGroup($group, $request);

        return $this->handle($group, $request);
    }

    public function getBreadcrumbs($label = null): array
    {
        return [
            [
                'type'   => 'simple',
                'simple' => [
                    'icon'  => 'fal fa-tachometer-alt-fast',
                    'label' => $label,
                    'route' => [
                        'name' => 'grp.dashboard.show'
                    ]
                ]
            ],
        ];
    }
}
