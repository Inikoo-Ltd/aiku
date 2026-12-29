<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 06 Mar 2023 18:40:57 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Dashboard;

use App\Actions\Masters\Competitor\UI\ShowCompetitorsDashboard;
use App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn;
use App\Actions\Catalogue\Shop\SalesTarget\GetShopMonthSalesTarget;
use App\Actions\Catalogue\Shop\SalesTarget\GetShopYearSalesTarget;
use App\Actions\Helpers\Dashboard\DashboardIntervalFilters;
use App\Actions\OrgAction;
use App\Actions\Production\Artefact\GetArtefactRecipeDoubts;
use App\Actions\Production\Artefact\UI\IndexArtefacts;
use App\Actions\Traits\Dashboards\Settings\WithDashboardCurrencyTypeSettings;
use App\Actions\Traits\Dashboards\WithDashboardIntervalOption;
use App\Actions\Traits\Dashboards\WithDashboardSettings;
use App\Actions\Traits\Dashboards\WithDashboardTableTabResolution;
use App\Actions\Traits\Dashboards\WithPerformanceDateResolution;
use App\Actions\Traits\WithDashboard;
use App\Actions\Traits\WithTabsBox;
use App\Enums\Dashboards\OrganisationDashboardSalesTableTabsEnum;
use App\Enums\DateIntervals\DateIntervalEnum;
use App\Actions\SupplyChain\Agent\UI\GetAgentCleanHandoverScore;
use App\Actions\SupplyChain\Agent\UI\GetAgentDashboardPurchaseOrders;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Enums\UI\Organisation\OrgDashboardIntervalTabsEnum;
use App\Models\SupplyChain\Agent;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Actions\UI\Grp\Layout\GetOrganisationNavigation;
use App\Models\Production\Production;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowOrganisationDashboard extends OrgAction
{
    use WithDashboard;
    use WithDashboardSettings;
    use WithDashboardIntervalOption;
    use WithDashboardCurrencyTypeSettings;
    use WithDashboardTableTabResolution;
    use WithTabsBox;
    use WithPerformanceDateResolution;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()
            ->authorisedOrganisations()
            ->whereKey($this->organisation->id)
            ->exists();
    }

    public function handle(Organisation $organisation, ActionRequest $request): Response
    {
        if ($organisation->type === OrganisationTypeEnum::AGENT || !$request->user()->canViewSales()) {
            return $this->render($organisation, $request, ['super_blocks' => []]);
        }

        return $this->render($organisation, $request, fn () => $this->dashboard($organisation, $request->user()), Inertia::defer(fn () => [
            'month' => GetShopMonthSalesTarget::run($organisation, $request->user()),
            'year'  => GetShopYearSalesTarget::run($organisation, $request->user()),
        ]));
    }

    private function dashboard(Organisation $organisation, User $user): array
    {
        $userSettings = $user->settings;

        $tabValues  = OrganisationDashboardSalesTableTabsEnum::values();
        $currentTab = $this->resolveDashboardTableTab($tabValues, $userSettings, 'organisation_dashboard_tab');

        $savedInterval = DateIntervalEnum::tryFrom(Arr::get($userSettings, 'selected_interval', 'all')) ?? DateIntervalEnum::ALL;
        [$fromDate, $toDate] = $this->resolveSalesTableDates($savedInterval, $userSettings);

        $timeSeriesData = GetOrganisationDashboardTimeSeriesData::run($organisation, $fromDate, $toDate, null, $this->dashboardPartnerSales($userSettings));

        $currentTabEnum = OrganisationDashboardSalesTableTabsEnum::from($currentTab);
        $primaryTables = OrganisationDashboardSalesTableTabsEnum::tablesForTabs($organisation, $timeSeriesData, [$currentTabEnum]);

        return [
            'super_blocks' => [
                [
                    'id'        => 'organisation_dashboard_tab',
                    'intervals' => [
                        'options'        => $this->dashboardIntervalOption(),
                        'value'          => $savedInterval,
                        'range_interval' => DashboardIntervalFilters::run($savedInterval, $userSettings)
                    ],
                    'settings'  => [
                        'model_state_type'    => $this->dashboardModelStateTypeSettings($userSettings, 'left'),
                        'partners_type'       => $this->dashboardPartnersTypeSettings($userSettings),
                        'data_display_type'   => $this->dashboardDataDisplayTypeSettings($userSettings),
                        'currency_type'       => $this->dashboardCurrencyTypeSettings($organisation, $userSettings),
                    ],
                    'blocks'    => [
                        [
                            'id'          => 'sales_table',
                            'type'        => 'table',
                            'current_tab' => $currentTab,
                            'tabs'        => OrganisationDashboardSalesTableTabsEnum::navigation(),
                            'tables'      => $primaryTables,
                            'charts'      => [],
                            'tab_fetch_route' => [
                                'name'       => 'grp.org.dashboard.tab-data',
                                'parameters' => ['organisation' => $organisation->slug],
                            ],
                        ],
                    ],
                    'tabs_box'  => [
                        'current'    => $this->tab,
                        'navigation' => $this->getTabsBox($organisation)
                    ],
                ]
            ]
        ];
    }

    private function render(Organisation $organisation, ActionRequest $request, array|Closure $dashboard, ?DeferProp $salesTargets = null): Response
    {
        return Inertia::render(
            'Dashboard/OrganisationDashboard',
            [
                'title'         => __('Dashboard').' '.$organisation->name,
                'breadcrumbs'   => $this->getBreadcrumbs($request->route()->originalParameters(), __('Dashboard')),
                'dashboard'     => $dashboard,
                'salesTargets'  => $salesTargets,
                'competitors'   => $salesTargets && $request->user()->authTo('masters.view')
                    ? Inertia::optional(fn () => ShowCompetitorsDashboard::summary($organisation->group, $organisation->shops()->whereNotNull('master_shop_id')->distinct()->pluck('master_shop_id')->all()))
                    : null,
                'cleanHandover' => fn () => $this->getCleanHandover($organisation, $request->user()),
                'isAgentOrganisation' => $organisation->type === OrganisationTypeEnum::AGENT,
                'agentPurchaseOrders' => $organisation->type === OrganisationTypeEnum::AGENT ? Inertia::defer(fn () => $this->getAgentPurchaseOrders($organisation)) : null,
                'recipesToCheck' => $this->getRecipesToCheck($organisation, $request->user()),
                'productDevelopmentsWaiting' => ProductDevelopmentWaitingOn::dashboardWidget($request->user()),
            ]
        );
    }

    /**
     * INI-787: shown to management and to whoever can fix the recipes.
     */
    private function getRecipesToCheck(Organisation $organisation, User $user): ?DeferProp
    {
        $productions = Production::where('organisation_id', $organisation->id)->get()
            ->filter(fn (Production $production) => $user->canViewSales() || IndexArtefacts::canSeeProductionArtefacts($user, $production));

        return $productions->isEmpty() ? null : Inertia::defer(fn () => $productions
            ->map(fn (Production $production) => GetArtefactRecipeDoubts::make()->forProduction($production, $user))
            ->where('number', '>', 0)
            ->values()
            ->all());
    }

    private function getAgentPurchaseOrders(Organisation $organisation): ?array
    {
        if ($organisation->type !== OrganisationTypeEnum::AGENT) {
            return null;
        }

        $agent = Agent::where('organisation_id', $organisation->id)->first();

        return $agent ? GetAgentDashboardPurchaseOrders::run($agent, $organisation) : null;
    }

    private function getCleanHandover(Organisation $organisation, User $user): ?array
    {
        if ($organisation->type !== OrganisationTypeEnum::AGENT) {
            return null;
        }

        $agent = Agent::where('organisation_id', $organisation->id)->first();
        if (!$agent) {
            return null;
        }

        $score = GetAgentCleanHandoverScore::run($agent);

        return $user->hasGroupAccess() ? $score : Arr::except($score, 'hygiene');
    }

    public function asController(Organisation $organisation, ActionRequest $request): Response|RedirectResponse
    {
        $this->initialisation($organisation, $request)->withTabDashboardInterval(OrgDashboardIntervalTabsEnum::values());

        if ($production = $this->onlyProductionReachable($organisation, $request->user())) {
            return redirect()->route('grp.org.productions.show.floor', [$organisation->slug, $production->slug]);
        }

        return $this->handle($organisation, $request);
    }

    private function onlyProductionReachable(Organisation $organisation, User $user): ?Production
    {
        if ($user->canViewSales()) {
            return null;
        }
        $navigation = GetOrganisationNavigation::run($user, $organisation);
        $sections   = Arr::except($navigation, ['shops_fulfilments_navigation', 'productions_navigation', 'warehouses_navigation']);
        $shops = collect(Arr::get($navigation, 'shops_fulfilments_navigation', []))->pluck('navigation')->flatten(1)->filter();
        if ($sections || $shops->isNotEmpty() || Arr::get($navigation, 'warehouses_navigation')) {
            return null;
        }
        $productions = $user->authorisedProductions()->where('productions.organisation_id', $organisation->id)->get();

        return $productions->count() == 1 ? $productions->first() : null;
    }

    public function getBreadcrumbs(array $routeParameters, $label = null): array
    {
        return [
            [
                'type'   => 'simple',
                'simple' => [
                    'icon'  => 'fal fa-tachometer-alt-fast',
                    'label' => $label,
                    'route' => [
                        'name'       => 'grp.org.dashboard.show',
                        'parameters' => $routeParameters
                    ]
                ]
            ],
        ];
    }
}
