<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 28 May 2024 12:08:07 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\UI;

use App\Actions\Inventory\OrgStock\UI\IndexOrgStocksBelowMinimumStock;
use App\Actions\Inventory\Warehouse\Hydrators\WarehouseHydrateOrgStocksBelowMinimumStock;
use App\Models\Inventory\OrgStock;
use App\Actions\Procurement\SupplierPlanReview\UI\IndexSupplierPlanReviews;
use App\Enums\Ordering\PreOrder\PreOrderStateEnum;
use App\Models\Ordering\PreOrder;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Actions\Dashboard\ShowOrganisationDashboard;
use App\Actions\OrgAction;
use App\Actions\Procurement\GetOrganisationStockCoverBuckets;
use App\Actions\Procurement\GetStockOutsHistory;
use App\Actions\Procurement\GetStockOutsPipeline;
use App\Actions\Procurement\GetUncostedStockDeliveriesCard;
use App\Actions\GoodsIn\StockDeliveryFollowUp\UI\IndexBuyerDeliveryDiscrepancies;
use App\Actions\Procurement\PurchaseOrder\UI\IndexPurchaseOrders;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\SupplyChain\DepositRequest\DepositRequestStateEnum;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\UI\WithInertia;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Dispatching\Shipper;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryServiceInvoice;
use App\Enums\Procurement\ProcurementNote\ProcurementNoteCategoryEnum;
use App\Enums\Procurement\ProcurementNote\ProcurementNoteIncidentOutcomeEnum;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\ProcurementNote;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowProcurementDashboard extends OrgAction
{
    use WithProcurementAuthorisation;
    use AsAction;
    use WithInertia;
    use WithAgentOrganisation;

    private const array STOCK_LEVELS_FRESH_AND_STALE_SECONDS = [120, 600];



    public function asController(Organisation $organisation, ActionRequest $request): ActionRequest
    {
        $this->initialisation($organisation, $request);

        return $request;
    }


    private function getDashboardNumbers(): array
    {
        $agent = $this->getOrganisationAgent($this->organisation);

        if (!$agent) {
            $procurementStats = $this->organisation->procurementStats;

            return [
                'suppliers'         => $procurementStats->number_active_independent_org_suppliers,
                'supplier_products' => $procurementStats->number_current_org_supplier_products,
                'purchase_orders'   => $procurementStats->number_purchase_orders,
                'stock_deliveries'  => $procurementStats->number_stock_deliveries,
            ];
        }

        return [
            'suppliers'        => Supplier::where('agent_id', $agent->id)->where('status', true)->count(),
            'purchase_orders'  => PurchaseOrder::where('agent_id', $agent->id)->where('parent_type', 'OrgSupplier')->count(),
            'stock_deliveries' => StockDelivery::where('agent_id', $agent->id)->count(),
        ];
    }

    private function getDashboardCards(array $numbers): array
    {
        $organisation = $this->organisation;

        if ($organisation->type === OrganisationTypeEnum::AGENT) {
            return [
                $this->dashboardCard(__('Purchase Orders'), __('Orders our organisations place with us, one per supplier, for products from our suppliers'), 'fal fa-clipboard-list', $numbers['purchase_orders'], 'indigo', 'grp.org.procurement.purchase_orders.index'),
                $this->dashboardCard(__('Stock Deliveries'), __('Shipments of the ordered goods to our organisations'), 'fal fa-truck-container', $numbers['stock_deliveries'], 'sky', 'grp.org.procurement.stock_deliveries.index'),
                $this->dashboardCard(__('Suppliers'), __('Active suppliers we source products from'), 'fal fa-person-dolly', $numbers['suppliers'], 'emerald', 'grp.org.procurement.org_suppliers.index'),
            ];
        }

        if ($organisation->type !== OrganisationTypeEnum::SHOP) {
            return [
                $this->dashboardCard(__('Suppliers'), __('Active suppliers we buy from directly'), 'fal fa-person-dolly', $numbers['suppliers'], 'emerald', 'grp.org.procurement.org_suppliers.index'),
                $this->dashboardCard(__('Supplier Products'), __('Products we can buy from our suppliers'), 'fal fa-box-usd', $numbers['supplier_products'], 'amber', 'grp.org.procurement.org_supplier_products.index'),
                $this->dashboardCard(__('Purchase Orders'), __('Orders we place with suppliers and agents'), 'fal fa-clipboard-list', $numbers['purchase_orders'], 'indigo', 'grp.org.procurement.purchase_orders.index'),
                $this->dashboardCard(__('Stock Deliveries'), __('Incoming goods from suppliers and agents'), 'fal fa-truck-container', $numbers['stock_deliveries'], 'sky', 'grp.org.procurement.stock_deliveries.index'),
                $this->supplierPlanningRequestsCard(),
            ];
        }

        $stats = $organisation->procurementStats;
        $agreedPurchaseOrders = collect(PurchaseOrderStateEnum::agreed())->sum(fn (PurchaseOrderStateEnum $state) => $stats->{'number_purchase_orders_state_'.$state->snake()});
        $openPurchaseOrders   = $stats->number_purchase_orders_state_in_process
            + $stats->number_purchase_orders_state_submitted
            + $agreedPurchaseOrders;
        $preparingDeliveries = $stats->number_stock_deliveries_state_in_process
            + $stats->number_stock_deliveries_state_confirmed
            + $stats->number_stock_deliveries_state_ready_to_ship;
        $receivingDeliveries = $stats->number_stock_deliveries_state_received
            + $stats->number_stock_deliveries_state_checked
            + $stats->number_stock_deliveries_state_booking_in
            + $stats->number_stock_deliveries_state_booked_in;
        $activeDeliveries = $preparingDeliveries
            + $stats->number_stock_deliveries_state_dispatched
            + $receivingDeliveries;

        $preOrdersWaiting = PreOrder::where('organisation_id', $organisation->id)->where('state', PreOrderStateEnum::WAITING_FOR_GOODS)->count();

        return array_filter([
            $this->dashboardCard(
                __('Open purchase orders'),
                __('Purchase orders in process, submitted or agreed and not booked in yet'),
                'fal fa-clipboard-list',
                $openPurchaseOrders,
                'indigo',
                'grp.org.procurement.purchase_orders.index',
                [
                    $this->dashboardMetric(__('In process'), $stats->number_purchase_orders_state_in_process, 'grp.org.procurement.purchase_orders.index', ['elements[state]' => 'in_process']),
                    $this->dashboardMetric(__('Submitted'), $stats->number_purchase_orders_state_submitted, 'grp.org.procurement.purchase_orders.index', ['elements[state]' => 'submitted']),
                    $this->dashboardMetric(__('Agreed'), $agreedPurchaseOrders, 'grp.org.procurement.purchase_orders.index', ['elements[state]' => implode(',', PurchaseOrderStateEnum::agreedValues())]),
                ],
                ['elements[state]' => implode(',', PurchaseOrderStateEnum::liveValues())]
            ),
            $this->dashboardCard(
                __('Deliveries in progress'),
                __('Stock deliveries from preparing to booked in'),
                'fal fa-truck-container',
                $activeDeliveries,
                'sky',
                'grp.org.procurement.stock_deliveries.index',
                [
                    $this->dashboardMetric(__('Preparing'), $preparingDeliveries, 'grp.org.procurement.stock_deliveries.index', ['elements[state]' => 'in_process,confirmed,ready_to_ship']),
                    $this->dashboardMetric(__('In transit'), $stats->number_stock_deliveries_state_dispatched, 'grp.org.procurement.stock_deliveries.index', ['elements[state]' => 'dispatched']),
                    $this->dashboardMetric(__('Receiving'), $receivingDeliveries, 'grp.org.procurement.stock_deliveries.index', ['elements[state]' => 'received,checked,booking_in,booked_in']),
                ],
                ['elements[state]' => 'in_process,confirmed,ready_to_ship,dispatched,received,checked,booking_in,booked_in']
            ),
            $preOrdersWaiting ? $this->dashboardCard(
                __('Pre-orders'),
                __('Customer pre-orders waiting for goods, by supplier'),
                'fal fa-hourglass-half',
                $preOrdersWaiting,
                'amber',
                'grp.org.procurement.pre_orders.index'
            ) : null,
            $this->dashboardCard(
                __('Unpaid service invoices'),
                __('Freight, customs and other local bills for the containers'),
                'fal fa-file-invoice-dollar',
                StockDeliveryServiceInvoice::where('organisation_id', $organisation->id)->whereNull('paid_at')->count(),
                'amber',
                'grp.org.procurement.service_invoices.index',
                [],
                ['paid' => 'unpaid']
            ),
            $this->supplierPlanningRequestsCard(),
            $this->dashboardCard(
                __('Supplier incidents'),
                __('Open incidents per supplier, with what was disputed and recovered'),
                'fal fa-exclamation-triangle',
                $this->openSupplierIncidents(),
                'amber',
                'grp.org.procurement.supplier_incidents.index'
            ),
        ]);
    }

    private function supplierPlanningRequestsCard(): array
    {
        return $this->dashboardCard(
            __('Supplier planning requests'),
            __('Suppliers waiting for a buyer to review their plan for next orders'),
            'fal fa-calendar-check',
            IndexSupplierPlanReviews::awaitingCount($this->organisation),
            'amber',
            'grp.org.procurement.supplier_plan_reviews.index'
        );
    }

    private function getStockLevels(?string $source): array
    {
        $stockOuts    = GetStockOutsPipeline::make();
        $coverBuckets = GetOrganisationStockCoverBuckets::make();
        $bucketOf     = $stockOuts->bucketOf($this->organisation, $source);
        $counts       = array_count_values($bucketOf);
        $pipeline     = $stockOuts->summarise($bucketOf, $stockOuts->inboundLines(array_keys($bucketOf)));

        return collect(GetOrganisationStockCoverBuckets::BUCKETS)
            ->map(fn (array $meta, string $bucket) => [
                'bucket' => $bucket,
                'label'  => $coverBuckets->bucketLabel($bucket),
                'description' => $coverBuckets->bucketDescription($bucket),
                'tone'   => $meta['tone'],
                'count'  => $counts[$bucket] ?? 0,
                ...($pipeline[$bucket] ?? ['in_transit' => 0, 'arrivals' => []]),
                'route'  => $this->dashboardRoute('grp.org.procurement.stock_cover.index', ['elements[cover]' => $bucket]),
            ])->values()->all();
    }

    private function dashboardCard(
        string $label,
        string $description,
        string $icon,
        int $value,
        string $tone,
        string $routeName,
        array $metrics = [],
        array $query = []
    ): array {
        return [
            'label'       => $label,
            'description' => $description,
            'icon'        => $icon,
            'value'       => $value,
            'tone'        => $tone,
            'route'       => $this->dashboardRoute($routeName, $query),
            'metrics'     => $metrics,
        ];
    }

    private function dashboardMetric(string $label, int $value, string $routeName, array $query = []): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'route' => $this->dashboardRoute($routeName, $query),
        ];
    }

    /**
     * SKOs under the minimum stock set on them (raw materials such as citric acid), with what is already on order,
     * so the buyer sees them on the first page they open.
     */
    private function getBelowMinimumStockCard(): ?array
    {
        if (!$this->hasMinimumStockPages()) {
            return null;
        }

        $counts = WarehouseHydrateOrgStocksBelowMinimumStock::belowMinimumStock(OrgStock::query(), $this->organisation->id)
            ->toBase()
            ->selectRaw('count(*) as below_minimum, count(*) filter (where '.IndexOrgStocksBelowMinimumStock::onOrderSql().' > 0) as on_order')
            ->first();

        $belowMinimum = (int) $counts->below_minimum;
        if ($belowMinimum === 0) {
            return null;
        }

        $notOnOrder = $belowMinimum - (int) $counts->on_order;

        return $this->dashboardCard(
            __('Below minimum stock'),
            __('SKOs whose stock fell below the minimum set on them'),
            'fal fa-arrow-to-bottom',
            $belowMinimum,
            'amber',
            'grp.org.procurement.below_minimum_stock.index',
            [
                $this->dashboardMetric(__('Below minimum, not on order'), $notOnOrder, 'grp.org.procurement.below_minimum_stock.index'),
                $this->dashboardMetric(__('Below minimum, on order'), (int) $counts->on_order, 'grp.org.procurement.below_minimum_stock.index'),
            ]
        ) + ['attention' => true, 'ping' => $notOnOrder > 0];
    }

    private function hasMinimumStockPages(): bool
    {
        return $this->organisation->type !== OrganisationTypeEnum::AGENT && $this->organisation->warehouses()->exists();
    }

    private function getDeliveriesToCostCard(): ?array
    {
        if ($this->organisation->type !== OrganisationTypeEnum::SHOP) {
            return null;
        }

        $toCost = StockDelivery::where('organisation_id', $this->organisation->id)->toCost()->count();

        return $toCost ? $this->dashboardCard(
            __('Deliveries to cost'),
            __('Stock deliveries whose costing is still open'),
            'fal fa-box-usd',
            $toCost,
            'amber',
            'grp.org.procurement.stock_deliveries.index',
            [],
            ['elements[costing]' => 'to_cost']
        ) + ['attention' => true] : null;
    }

    /**
     * Purchase orders with a new price or quantity the agent asked for, waiting for this organisation to answer.
     */
    private function getAgentRequestsToAnswerCard(): ?array
    {
        if ($this->organisation->type === OrganisationTypeEnum::AGENT) {
            return null;
        }

        $toAnswer = PurchaseOrder::where('organisation_id', $this->organisation->id)
            ->whereIn('state', PurchaseOrderStateEnum::open())
            ->whereExists(IndexPurchaseOrders::pendingLineAnswersQuery()->select(DB::raw(1)))
            ->count();

        return $toAnswer ? $this->dashboardCard(
            __('Agent requests to answer'),
            __('Purchase orders where the agent asks for a new price or quantity'),
            'fal fa-comments',
            $toAnswer,
            'amber',
            'grp.org.procurement.purchase_orders.index',
            [],
            ['elements[attention]' => 'waiting_price_answer']
        ) + ['attention' => true] : null;
    }

    /**
     * Money the agents asked this organisation for, still waiting to be approved or paid, with a link to each agent's
     * Money tab where it is approved and paid.
     */
    private function getMoneyRequestsToPayCard(): ?array
    {
        if ($this->organisation->type === OrganisationTypeEnum::AGENT) {
            return null;
        }

        $openByAgent = OrgAgent::where('org_agents.organisation_id', $this->organisation->id)
            ->join('agents', 'agents.id', 'org_agents.agent_id')
            ->join('deposit_requests', fn ($join) => $join->on('deposit_requests.agent_id', 'org_agents.agent_id')
                ->on('deposit_requests.organisation_id', 'org_agents.organisation_id'))
            ->where('deposit_requests.state', DepositRequestStateEnum::REQUESTED->value)
            ->groupBy('org_agents.id', 'org_agents.slug', 'agents.code')
            ->orderBy('agents.code')
            ->get(['org_agents.slug', 'agents.code', DB::raw('count(*) as open_requests')]);

        if ($openByAgent->isEmpty()) {
            return null;
        }

        $moneyTab = fn (string $orgAgentSlug) => [
            'name'       => 'grp.org.procurement.org_agents.show',
            'parameters' => ['organisation' => $this->organisation->slug, 'orgAgent' => $orgAgentSlug, '_query' => ['tab' => 'money']],
        ];

        return [
            'label'       => __('Money requests to pay'),
            'description' => __('Money the agents asked for, waiting to be approved or paid'),
            'icon'        => 'fal fa-money-check-alt',
            'value'       => (int) $openByAgent->sum('open_requests'),
            'tone'        => 'amber',
            'route'       => $openByAgent->count() === 1 ? $moneyTab($openByAgent->first()->slug) : $this->dashboardRoute('grp.org.procurement.org_agents.index'),
            'metrics'     => $openByAgent->map(fn (OrgAgent $orgAgent) => [
                'label' => __(':agent money requests', ['agent' => $orgAgent->code]),
                'value' => (int) $orgAgent->open_requests,
                'route' => $moneyTab($orgAgent->slug),
            ])->values()->all(),
            'attention'   => true,
            'ping'        => true,
        ];
    }

    private function dashboardRoute(string $routeName, array $query = []): array
    {
        $parameters = ['organisation' => $this->organisation->slug];

        if ($query !== []) {
            $parameters['_query'] = $query;
        }

        return [
            'name'       => $routeName,
            'parameters' => $parameters,
        ];
    }

    public function htmlResponse(ActionRequest $request): Response
    {
        $numbers = $this->getDashboardNumbers();
        $source  = GetOrganisationStockCoverBuckets::make()->source($request->input('source'));

        return Inertia::render(
            'Procurement/ProcurementDashboard',
            [
                'breadcrumbs'  => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'        => __('Procurement'),
                'pageHead'     => [
                    'icon'      => [
                        'icon'  => ['fal', 'fa-box-usd'],
                        'title' => __('Procurement')
                    ],
                    'iconRight' => [
                        'icon'  => ['fal', 'fa-chart-network'],
                        'title' => __('Procurement')
                    ],
                    'title' => __('Procurement'),
                ],

                'quickLinks' => $this->getQuickLinks(),
                'shippers' => Shipper::query()->get(),
                'dashboardCards' => array_values(array_filter([$this->getBelowMinimumStockCard(), $this->getMoneyRequestsToPayCard(), $this->getAgentRequestsToAnswerCard(), $this->getDeliveriesToCostCard(),GetUncostedStockDeliveriesCard::run($this->organisation), ...$this->getDashboardCards($numbers)])),
                'stockLevels' => $this->organisation->type === OrganisationTypeEnum::SHOP
                    ? Cache::flexible("procurement-dashboard:stock-levels:{$this->organisation->id}:".($source ?? 'all'), self::STOCK_LEVELS_FRESH_AND_STALE_SECONDS, fn () => $this->getStockLevels($source))
                    : [],
                'counterparties' => $this->organisation->type === OrganisationTypeEnum::SHOP
                    ? Inertia::defer(fn () => [
                        'currency' => $this->organisation->currency->code,
                        'cards'    => GetProcurementCounterpartyCards::run($this->organisation),
                    ])
                    : null,
                'stockOuts' => $this->organisation->type === OrganisationTypeEnum::SHOP ? GetStockOutsHistory::run($this->organisation, GetStockOutsHistory::make()->period($request->input('period')), $source) : null,

            ]
        );
    }

    private function openSupplierIncidents(): int
    {
        return ProcurementNote::where('group_id', $this->organisation->group_id)
            ->forOrganisation($this->organisation)
            ->where('category', ProcurementNoteCategoryEnum::INCIDENT)
            ->where('incident_outcome', ProcurementNoteIncidentOutcomeEnum::OPEN)
            ->active()
            ->count();
    }

    private function getQuickLinks(): array
    {
        if ($this->organisation->type === OrganisationTypeEnum::AGENT) {
            return [];
        }

        $stats = $this->organisation->procurementStats;

        return collect([
            ['label' => __('Purchase orders'), 'icon' => 'fal fa-clipboard-list', 'route' => 'grp.org.procurement.purchase_orders.index', 'number' => $stats?->number_purchase_orders],
            ['label' => __('Stock deliveries'), 'icon' => 'fal fa-truck-container', 'route' => 'grp.org.procurement.stock_deliveries.index', 'number' => $stats?->number_stock_deliveries],
            ['label' => __('Delivery discrepancies'), 'icon' => 'fal fa-clipboard-check', 'route' => 'grp.org.procurement.delivery_discrepancies.index', 'number' => array_sum(Arr::except(IndexBuyerDeliveryDiscrepancies::summary($this->organisation, 'all', null)['counts'], 'closed'))],
            ['label' => __('Supplier products'), 'icon' => 'fal fa-box-usd', 'route' => 'grp.org.procurement.org_supplier_products.index', 'number' => $stats?->number_current_org_supplier_products],
            ['label' => __('Pre-orders'), 'icon' => 'fal fa-hourglass-half', 'route' => 'grp.org.procurement.pre_orders.index', 'number' => PreOrder::where('organisation_id', $this->organisation->id)->where('state', PreOrderStateEnum::WAITING_FOR_GOODS)->count()],
            ['label' => __('Service invoices'), 'icon' => 'fal fa-file-invoice-dollar', 'route' => 'grp.org.procurement.service_invoices.index', 'number' => StockDeliveryServiceInvoice::where('organisation_id', $this->organisation->id)->count()],
            ['label' => __('Supplier incidents'), 'icon' => 'fal fa-exclamation-triangle', 'route' => 'grp.org.procurement.supplier_incidents.index', 'number' => $this->openSupplierIncidents()],
            $this->hasMinimumStockPages() ? ['label' => __('Minimum stock'), 'icon' => 'fal fa-arrow-to-bottom', 'route' => 'grp.org.procurement.below_minimum_stock.levels', 'number' => null] : null,
        ])->filter()->values()->map(fn (array $link) => [
            'label'  => $link['label'],
            'icon'   => $link['icon'],
            'number' => $link['number'] ?? null,
            'route'  => ['name' => $link['route'], 'parameters' => [$this->organisation->slug]],
        ])->all();
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        $organisation = Arr::get($routeParameters, 'organisation');
        $organisation = $organisation instanceof Organisation ? $organisation : Organisation::where('slug', $organisation)->first();

        if ($organisation?->type === OrganisationTypeEnum::AGENT) {
            return ShowOrganisationDashboard::make()->getBreadcrumbs(Arr::only($routeParameters, 'organisation'));
        }

        return
            array_merge(
                ShowOrganisationDashboard::make()->getBreadcrumbs(Arr::only($routeParameters, 'organisation')),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'grp.org.procurement.dashboard',
                                'parameters' => Arr::only($routeParameters, 'organisation')
                            ],
                            'label' => __('Procurement'),
                        ]
                    ]
                ]
            );
    }


}
