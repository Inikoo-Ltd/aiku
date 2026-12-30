<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Wed, 15 Mar 2023 14:14:56 Central European Standard Time, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

namespace App\Actions\GoodsIn\StockDelivery\UI;

use App\Actions\Procurement\WithParentSiblingsNavigation;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgAgent\UI\ShowOrgAgent;
use App\Actions\Procurement\OrgAgent\WithOrgAgentSubNavigation;
use App\Actions\Procurement\OrgPartner\UI\ShowOrgPartner;
use App\Actions\Procurement\OrgPartner\WithOrgPartnerSubNavigation;
use App\Actions\Procurement\OrgSupplier\UI\ShowOrgSupplier;
use App\Actions\Procurement\OrgSupplier\WithOrgSupplierSubNavigation;
use App\Actions\Procurement\UI\ShowProcurementDashboard;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\SupplyChain\Agent\WithAgentSubNavigation;
use App\Actions\SupplyChain\Supplier\WithSupplierSubNavigation;
use App\Actions\SupplyChain\UI\ShowSupplyChainDashboard;
use App\Actions\UI\Incoming\ShowIncomingHub;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Http\Resources\Procurement\StockDeliveriesResource;
use App\Http\Resources\Procurement\StockDeliveryResource;
use App\InertiaTable\InertiaTable;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\Warehouse;
use App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;
use App\Support\AgentOrganisationSelection;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexStockDeliveries extends OrgAction
{
    use WithParentSiblingsNavigation;
    use WithOrgAgentSubNavigation;
    use WithOrgPartnerSubNavigation;
    use WithOrgSupplierSubNavigation;
    use WithAgentSubNavigation;
    use WithSupplierSubNavigation;
    use WithAgentOrganisation;

    private const string SUPPLIER_COMPANY_NAME_SQL = "(select suppliers.full_name from org_suppliers join suppliers on suppliers.id = org_suppliers.supplier_id where stock_deliveries.parent_type = 'OrgSupplier' and org_suppliers.id = stock_deliveries.parent_id)";

    private Warehouse|Organisation|OrgAgent|OrgPartner|OrgSupplier|OrgSupplierProduct|Agent|Supplier $parent;

    private const array STAGED_STATES = [
        StockDeliveryStateEnum::IN_PROCESS,
        StockDeliveryStateEnum::CONFIRMED,
        StockDeliveryStateEnum::READY_TO_SHIP,
    ];

    private ?bool $onlyStagedContainers = null;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $routeName = $request->route()->getName();

        if (str_starts_with($routeName, 'grp.org.warehouses.')) {
            return ShowIncomingHub::canViewGoodsIn($request->user(), $this->warehouse);
        }

        if (str_starts_with($routeName, 'grp.org.')) {
            $this->canEdit = $request->user()->authTo("procurement.{$this->organisation->id}.edit");

            return $request->user()->authTo("procurement.{$this->organisation->id}.view");
        }

        $this->canEdit = $request->user()->authTo('supply-chain.edit');

        return $request->user()->authTo('supply-chain.view');
    }

    protected function getElementGroups(?string $prefix = null): array
    {
        $filters = $this->elementFilters();

        $countBy = function (string $key, string $column) use ($filters, $prefix): array {
            if (!isset($this->parent)) {
                return [];
            }

            return $this->facetQuery($key, $filters, $prefix)
                ->selectRaw("$column as element, count(*) as total")
                ->groupBy($column)
                ->pluck('total', 'element')
                ->all();
        };

        $stateCounts = $countBy('state', 'stock_deliveries.state');
        $elements    = [];
        foreach (StockDeliveryStateEnum::cases() as $case) {
            $elements[$case->value] = [
                __(ucfirst(str_replace('_', ' ', $case->value))),
                $stateCounts[$case->value] ?? 0,
            ];
        }

        $elementGroups = [
            'state' => [
                'label'    => __('State'),
                'elements' => $elements,
                'engine'   => $filters['state']['engine'],
            ],
        ];

        if (isset($filters['source'])) {
            $sourceCounts = $countBy('source', 'stock_deliveries.parent_type');

            $elementGroups['source'] = [
                'label'    => __('Source'),
                'elements' => [
                    'OrgSupplier' => [__('Suppliers'), $sourceCounts['OrgSupplier'] ?? 0],
                    'Production'  => [__('Production'), $sourceCounts['Production'] ?? 0],
                    'OrgPartner'  => [__('Partners'), $sourceCounts['OrgPartner'] ?? 0],
                    'OrgAgent'    => [__('Agents'), $sourceCounts['OrgAgent'] ?? 0],
                ],
                'engine'   => $filters['source']['engine'],
            ];
        }

        if (isset($filters['costing'])) {
            $costedCounts = $countBy('costing', 'stock_deliveries.is_costed');

            $elementGroups['costing'] = [
                'label'    => __('Costing'),
                'elements' => [
                    'costed'        => [__('Costed'), $costedCounts[1] ?? 0],
                    'not_costed'    => [__('Not costed'), $costedCounts[0] ?? 0],
                    'to_cost'       => [__('To cost'), $this->facetQuery('costing', $filters, $prefix)->toCost()->count()],
                    'costs_missing' => [__('Costs missing'), $this->facetQuery('costing', $filters, $prefix)->withCostsMissing()->count()],
                    'estimated'     => [__('Costed with an estimate'), $this->facetQuery('costing', $filters, $prefix)->where('stock_deliveries.is_costed', true)->whereHas('costs', fn ($query) => $query->where('is_estimate', true))->count()],
                ],
                'engine'   => $filters['costing']['engine'],
            ];
        }

        return $elementGroups;
    }

    /**
     * @return array<string, array{allowed: array<int, string>, engine: callable}>
     */
    private function elementFilters(): array
    {
        $filters = [
            'state' => [
                'allowed' => array_map(fn (StockDeliveryStateEnum $state) => $state->value, StockDeliveryStateEnum::cases()),
                'engine'  => function ($query, $elements) {
                    $query->whereIn('stock_deliveries.state', $elements);
                },
            ],
        ];

        if (isset($this->parent) && ($this->parent instanceof Warehouse || $this->parent instanceof Organisation)) {
            $filters['source'] = [
                'allowed' => ['OrgSupplier', 'Production', 'OrgPartner', 'OrgAgent'],
                'engine'  => function ($query, $elements) {
                    $query->whereIn('stock_deliveries.parent_type', $elements);
                },
            ];
        }

        if (isset($this->parent) && $this->parent instanceof Organisation) {
            $filters['costing'] = [
                'allowed' => ['costed', 'not_costed', 'to_cost', 'costs_missing', 'estimated'],
                'engine'  => function ($query, $elements) {
                    $query->where(function ($query) use ($elements) {
                        if (in_array('costed', $elements)) {
                            $query->orWhere('stock_deliveries.is_costed', true);
                        }
                        if (in_array('not_costed', $elements)) {
                            $query->orWhere('stock_deliveries.is_costed', false);
                        }
                        if (in_array('to_cost', $elements)) {
                            $query->orWhere(fn ($query) => $query->toCost());
                        }
                        if (in_array('estimated', $elements)) {
                            $query->orWhere(fn ($query) => $query->where('stock_deliveries.is_costed', true)->whereHas('costs', fn ($query) => $query->where('is_estimate', true)));
                        }
                        if (in_array('costs_missing', $elements)) {
                            $query->orWhere(fn ($query) => $query->withCostsMissing());
                        }
                    });
                },
            ];
        }

        return $filters;
    }

    private function facetQuery(string $countedKey, array $filters, ?string $prefix): QueryBuilder
    {
        $query = QueryBuilder::for(StockDelivery::class);
        $this->applyParentFilter($query);
        $this->applyStagedFilter($query);
        if ($countedKey !== 'organisation' && ($this->isAgentOwnOrganisation() || $this->agentViewingSupplier()) && $organisationSlug = request()->input('filter.organisation')) {
            $this->whereOrganisation($query, $organisationSlug);
        }

        foreach ($filters as $key => $filter) {
            if ($key !== $countedKey) {
                $query->whereElementGroup(
                    key: $key,
                    allowedElements: $filter['allowed'],
                    engine: $filter['engine'],
                    prefix: $prefix,
                );
            }
        }

        return $query;
    }

    private function applyStagedFilter($query): void
    {
        if ($this->onlyStagedContainers === null) {
            return;
        }

        $stagedStates = array_map(fn (StockDeliveryStateEnum $state) => $state->value, self::STAGED_STATES);
        $this->onlyStagedContainers
            ? $query->whereIn('stock_deliveries.state', $stagedStates)
            : $query->whereNotIn('stock_deliveries.state', $stagedStates);
    }

    /**
     * How the organisations are told apart in the agent's sheets (Order Cartons UK, SK, ES, Aroma): the UK one is UK, not AW.
     */
    private function organisationShortCodeSql(): string
    {
        return "case when organisation_countries.code = 'GB' and upper(organisations.code) <> 'AROMA' then 'UK' else upper(organisations.code) end";
    }

    /**
     * @return array<int, array{label: string, value: string, count: int, tooltip: string}>
     */
    private function getOrganisationFilterOptions(): array
    {
        return $this->facetQuery('organisation', $this->elementFilters(), null)
            ->join('organisations', 'organisations.id', 'stock_deliveries.organisation_id')
            ->leftJoin('countries as organisation_countries', 'organisation_countries.id', 'organisations.country_id')
            ->selectRaw('organisations.slug, organisations.name, organisation_countries.name as country_name, '.$this->organisationShortCodeSql().' as short_code, count(*) as total')
            ->groupBy('organisations.slug', 'organisations.name', 'organisation_countries.name', 'organisation_countries.code', 'organisations.code')
            ->orderBy('short_code')
            ->toBase()
            ->get()
            ->map(fn ($organisation) => [
                'label'   => $organisation->short_code.' · '.$organisation->name,
                'value'   => $organisation->slug,
                'count'   => (int) $organisation->total,
                'tooltip' => $organisation->country_name ? "$organisation->name ($organisation->country_name)" : $organisation->name,
            ])
            ->all();
    }

    private function whereOrganisation($query, mixed $slug): void
    {
        $query->whereIn('stock_deliveries.organisation_id', Organisation::where('slug', is_string($slug) ? $slug : '')->select('id'));
    }

    private function isAgentOwnOrganisation(): bool
    {
        return (bool) $this->getParentOrganisationAgent($this->parent);
    }

    /**
     * Whichever list it opens, an agent organisation sees the goods amount, never what the buyer pays locally.
     */
    private function isViewedByAgent(): bool
    {
        return $this->isAgentOwnOrganisation() || (isset($this->organisation) && $this->getOrganisationAgent($this->organisation));
    }

    private function isAgentContext(): bool
    {
        return $this->parent instanceof OrgAgent
            || $this->parent instanceof Agent
            || (bool) $this->getParentOrganisationAgent($this->parent)
            || (bool) $this->agentViewingSupplier();
    }

    /**
     * The agent's shipments carrying the supplier's orders, plus the deliveries buyers received straight
     * from the supplier with no agent on them.
     */
    public static function whereAgentSupplierDelivery($query, Agent $agent, int $supplierId): void
    {
        $query->where(fn ($query) => $query->where('stock_deliveries.agent_id', $agent->id)
            ->whereIn('stock_deliveries.id', function ($query) use ($supplierId) {
                $query->select('purchase_order_stock_delivery.stock_delivery_id')
                    ->from('purchase_order_stock_delivery')
                    ->join('purchase_orders', 'purchase_orders.id', 'purchase_order_stock_delivery.purchase_order_id')
                    ->where('purchase_orders.supplier_id', $supplierId)
                    ->whereNull('purchase_orders.deleted_at');
            }))
            ->orWhere(fn ($query) => $query->whereNull('stock_deliveries.agent_id')
                ->where('stock_deliveries.supplier_id', $supplierId)
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('suppliers')
                    ->where('suppliers.id', $supplierId)
                    ->where('suppliers.agent_id', $agent->id)));
    }

    /**
     * An agent organisation opens a supplier through one buyer's org supplier, but sees the
     * supplier's shipments for every buyer.
     */
    private function agentViewingSupplier(): ?Agent
    {
        return $this->parent instanceof OrgSupplier || $this->parent instanceof OrgSupplierProduct ? $this->getOrganisationAgent($this->organisation) : null;
    }

    private function applyParentFilter($query)
    {
        $organisationAgent = $this->getParentOrganisationAgent($this->parent);

        if ($this->parent instanceof OrgAgent) {
            $query->where('stock_deliveries.organisation_id', $this->parent->organisation_id)
                ->where('stock_deliveries.agent_id', $this->parent->agent_id);
        } elseif ($this->parent instanceof OrgPartner) {
            $query->where('stock_deliveries.parent_type', 'OrgPartner')->where('stock_deliveries.parent_id', $this->parent->id);
        } elseif ($this->parent instanceof OrgSupplierProduct && $agent = $this->agentViewingSupplier()) {
            $query->where(fn ($query) => $this->whereAgentSupplierDelivery($query, $agent, $this->parent->supplierProduct->supplier_id))
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('stock_delivery_items')
                    ->whereColumn('stock_delivery_items.stock_delivery_id', 'stock_deliveries.id')
                    ->where('stock_delivery_items.supplier_product_id', $this->parent->supplier_product_id));
            if ($selected = AgentOrganisationSelection::fromRequest()?->selected) {
                $query->where('stock_deliveries.organisation_id', $selected->id);
            }
        } elseif ($this->parent instanceof OrgSupplier && $agent = $this->agentViewingSupplier()) {
            $query->where(fn ($query) => $this->whereAgentSupplierDelivery($query, $agent, $this->parent->supplier_id));
            if ($selected = AgentOrganisationSelection::fromRequest()?->selected) {
                $query->where('stock_deliveries.organisation_id', $selected->id);
            }
        } elseif ($this->parent instanceof OrgSupplier) {
            $query->where('stock_deliveries.parent_type', 'OrgSupplier')->where('stock_deliveries.parent_id', $this->parent->id);
        } elseif ($this->parent instanceof Warehouse) {
            $query->where('stock_deliveries.organisation_id', $this->parent->organisation_id);
        } elseif ($this->parent instanceof Agent) {
            $query->where('stock_deliveries.agent_id', $this->parent->id);
        } elseif ($this->parent instanceof Supplier) {
            $query->where('stock_deliveries.supplier_id', $this->parent->id);
        } elseif ($organisationAgent) {
            $query->where('stock_deliveries.agent_id', $organisationAgent->id);
        } elseif ($this->parent instanceof Organisation) {
            $query->where('stock_deliveries.organisation_id', $this->parent->id);
        }

        return $query;
    }

    public static function whereGlobalSearch($query, mixed $value): void
    {
        $query->where(function ($query) use ($value) {
            $query->whereAnyWordStartWith('stock_deliveries.reference', $value)
                ->orWhereAnyWordStartWith('stock_deliveries.agent_reference', $value)
                ->orWhereAnyWordStartWith('stock_deliveries.parent_name', $value)
                ->orWhereAnyWordStartWith("(stock_deliveries.data->>'shipper_reference')", $value)
                ->orWhereAnyWordStartWith(self::SUPPLIER_COMPANY_NAME_SQL, $value);
        });
    }

    public function handle($prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            self::whereGlobalSearch($query, $value);
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $organisationAgent = $this->getParentOrganisationAgent($this->parent);

        $query = QueryBuilder::for(StockDelivery::class);

        $this->applyParentFilter($query);

        $this->applyStagedFilter($query);

        foreach ($this->getElementGroups($prefix) as $key => $elementGroup) {
            $query->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix,
            );
        }

        $query->select([
            'stock_deliveries.id',
            'stock_deliveries.slug',
            'stock_deliveries.reference',
            'stock_deliveries.agent_reference',
            'stock_deliveries.parent_type',
            'stock_deliveries.state',
            'stock_deliveries.date',
        ])->selectRaw('coalesce('.self::SUPPLIER_COMPANY_NAME_SQL.', stock_deliveries.parent_name) as parent_name')
            ->selectRaw("stock_deliveries.data->>'estimated_receiving_date' as estimated_receiving_date")
            ->selectRaw("(select count(distinct stock_delivery_items.org_stock_id) from stock_delivery_items
                join org_stocks on org_stocks.id = stock_delivery_items.org_stock_id
                where stock_delivery_items.stock_delivery_id = stock_deliveries.id
                and stock_delivery_items.deleted_at is null
                and stock_delivery_items.state not in ('cancelled', 'not_received')
                and not org_stocks.has_been_in_warehouse) as number_new_org_stocks")
            ->selectRaw("case stock_deliveries.parent_type
                when 'OrgSupplier' then (select org_suppliers.slug from org_suppliers where org_suppliers.id = stock_deliveries.parent_id)
                when 'OrgAgent' then (select org_agents.slug from org_agents where org_agents.id = stock_deliveries.parent_id)
                when 'OrgPartner' then stock_deliveries.parent_id::text
            end as parent_route_key");

        if ($organisationAgent || $this->agentViewingSupplier() || $this->parent instanceof Agent || $this->parent instanceof Supplier) {
            $query
                ->leftJoin('organisations', 'stock_deliveries.organisation_id', 'organisations.id')
                ->leftJoin('countries as organisation_countries', 'organisation_countries.id', 'organisations.country_id')
                ->addSelect(['organisations.name as organisation_name', 'organisations.slug as organisation_slug'])
                ->selectRaw($this->organisationShortCodeSql().' as organisation_short_code');
        }

        if ($this->isAgentContext()) {
            $query
                ->leftJoin('currencies', 'currencies.id', 'stock_deliveries.currency_id')
                ->leftJoin('organisations as delivery_organisations', 'delivery_organisations.id', 'stock_deliveries.organisation_id')
                ->leftJoin('currencies as org_currencies', 'org_currencies.id', 'delivery_organisations.currency_id')
                ->leftJoin('groups as delivery_groups', 'delivery_groups.id', 'stock_deliveries.group_id')
                ->leftJoin('currencies as grp_currencies', 'grp_currencies.id', 'delivery_groups.currency_id')
                ->addSelect([
                    'stock_deliveries.number_stock_delivery_items_except_cancelled',
                    'stock_deliveries.number_stock_delivery_items',
                    'stock_deliveries.cbm',
                    'stock_deliveries.gross_weight',
                    $this->isViewedByAgent() ? 'stock_deliveries.cost_items as cost_total' : 'stock_deliveries.cost_total',
                    'stock_deliveries.grp_exchange',
                    'stock_deliveries.org_exchange',
                    'currencies.code as currency_code',
                    'org_currencies.code as org_currency_code',
                    'grp_currencies.code as grp_currency_code',
                ]);
        }

        return $query
            ->defaultSort('-stock_deliveries.date')
            ->allowedSorts(['reference', 'agent_reference', 'parent_name', 'date', 'estimated_receiving_date'])
            ->allowedFilters([
                $globalSearch,
                ...($organisationAgent || $this->agentViewingSupplier() ? [AllowedFilter::callback('organisation', fn ($query, $value) => $this->whereOrganisation($query, $value))] : []),
            ])
            ->withBetweenDates(['date', 'booked_in_at', 'placed_at'])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(?array $modelOperations = null, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($modelOperations, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table->betweenDates(['date', 'booked_in_at', 'placed_at']);

            $table
                ->withModelOperations($modelOperations)
                ->withGlobalSearch()
                ->withLabelRecord(match (true) {
                    $this->isAgentOwnOrganisation() => [__('Shipment'), __('Shipments')],
                    $this->isAgentContext()         => [__('Container'), __('Containers')],
                    default                         => [__('Stock Delivery'), __('Stock Deliveries')],
                });

            foreach ($this->getElementGroups($prefix) as $key => $elementGroup) {
                $table->elementGroup(
                    key: $key,
                    label: $elementGroup['label'],
                    elements: $elementGroup['elements'],
                );
            }

            $table->column(key: 'state', label: __('State'), canBeHidden: false, sortable: true);

            if ($this->isAgentOwnOrganisation()) {
                $table->column(key: 'agent_reference', label: __('Name'), canBeHidden: false, sortable: true, searchable: true);
            }

            $table
                ->column(key: 'reference', label: $this->isAgentOwnOrganisation() ? __('Organisation reference') : __('Reference'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'date', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right')
                ->column(key: 'estimated_receiving_date', label: __('Expected received date'), sortable: true, align: 'right');

            if (!$this->isAgentContext() || $this->agentViewingSupplier()) {
                $table->column(key: 'parent_name', label: $this->agentViewingSupplier() ? __('From') : __('Supplier'), canBeHidden: false, sortable: true, searchable: true);
            }

            if ($this->getParentOrganisationAgent($this->parent) || $this->agentViewingSupplier()) {
                $table->column(key: 'organisation_name', label: __('Organisation'), canBeHidden: false, searchable: true);
            }

            if ($this->isAgentContext()) {
                $table
                    ->column(key: 'items', label: __('Items'), canBeHidden: false, align: 'right')
                    ->column(key: 'cbm', label: __('CBM'), canBeHidden: false, align: 'right')
                    ->column(key: 'gross_weight', label: __('Weight'), canBeHidden: false, align: 'right')
                    ->column(key: 'amount', label: __('Amount'), canBeHidden: false, align: 'right')
                    ->column(key: 'converted_amount', label: __('Converted amount'), canBeHidden: false, align: 'right');
            }

            $table->defaultSort('-date');
        };
    }

    public function asController(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $organisation;
        $this->initialisation($organisation, $request);

        return $this->handle();
    }

    public function inAgentCurrent(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->onlyStagedContainers = true;

        return $this->asController($organisation, $request);
    }

    public function inAgentPast(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->onlyStagedContainers = false;

        return $this->asController($organisation, $request);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouse(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $warehouse;
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle();
    }

    public function inOrgAgent(Organisation $organisation, OrgAgent $orgAgent, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $orgAgent;
        $this->initialisation($organisation, $request);

        return $this->handle();
    }

    public function inOrgPartner(Organisation $organisation, OrgPartner $orgPartner, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $orgPartner;
        $this->initialisation($organisation, $request);

        return $this->handle();
    }

    /**
     * The Containers tab of an agent's supplier product: the agent's deliveries carrying it, for every buying
     * organisation or the one selected.
     */
    public function withAgentSupplierProduct(Organisation $organisation, OrgSupplierProduct $orgSupplierProduct): static
    {
        $this->organisation = $organisation;
        $this->parent       = $orgSupplierProduct;

        return $this;
    }

    public function inOrgSupplier(Organisation $organisation, OrgSupplier $orgSupplier, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $orgSupplier;
        $this->initialisation($organisation, $request);
        $this->authorizeProcurementRecord($orgSupplier);

        return $this->handle();
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inOrgSupplierInOrgAgent(Organisation $organisation, OrgAgent $orgAgent, OrgSupplier $orgSupplier, ActionRequest $request): LengthAwarePaginator
    {
        return $this->inOrgSupplier($organisation, $orgSupplier, $request);
    }

    public function inAgent(Agent $agent, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $agent;
        $this->initialisationFromGroup(group(), $request);

        return $this->handle();
    }

    public function inSupplier(Supplier $supplier, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $supplier;
        $this->initialisationFromGroup(group(), $request);

        return $this->handle();
    }

    public function htmlResponse(LengthAwarePaginator $suppliers, ActionRequest $request): Response
    {
        $indexLabel    = match (true) {
            $this->isAgentOwnOrganisation() => __('Shipments'),
            $this->isAgentContext()         => __('Containers'),
            default                         => __('Stock Deliveries'),
        };
        $title         = $indexLabel;
        $icon          = [
            'icon'  => ['fal', 'fa-truck-container'],
            'title' => $indexLabel,
        ];
        $model         = '';
        $afterTitle    = null;
        $iconRight     = null;
        $subNavigation = null;

        if ($this->onlyStagedContainers !== null) {
            $title = $this->onlyStagedContainers ? __('Current shipments') : __('Past shipments');
        } elseif ($this->parent instanceof Organisation && $this->getParentOrganisationAgent($this->parent)) {
            $title = __('Shipments');
            $organisationSlug = $request->input('filter.organisation');
            $model            = is_string($organisationSlug)
                ? (Organisation::where('slug', $organisationSlug)
                    ->whereIn('id', StockDelivery::where('agent_id', $this->getParentOrganisationAgent($this->parent)->id)->select('organisation_id'))
                    ->value('name') ?? '')
                : '';
        }

        if ($this->parent instanceof OrgAgent) {
            $title         = $this->parent->agent->organisation->name;
            $icon          = [
                'icon'  => ['fal', 'fa-people-arrows'],
                'title' => $indexLabel,
            ];
            $afterTitle    = ['label' => $indexLabel];
            $iconRight     = ['icon' => 'fal fa-truck-container'];
            $subNavigation = $this->getOrgAgentNavigation($this->parent);
        } elseif ($this->parent instanceof OrgPartner) {
            $title         = $this->parent->partner->name;
            $icon          = [
                'icon'  => ['fal', 'fa-users-class'],
                'title' => $indexLabel,
            ];
            $afterTitle    = ['label' => $indexLabel];
            $iconRight     = ['icon' => 'fal fa-truck-container'];
            $subNavigation = $this->getOrgPartnerNavigation($this->parent);
        } elseif ($this->parent instanceof OrgSupplier) {
            $title         = $this->parent->supplier->full_name;
            $model         = __('Supplier');
            $icon          = [
                'icon'  => ['fal', 'fa-person-dolly'],
                'title' => $indexLabel,
            ];
            $afterTitle    = ['label' => $indexLabel];
            $iconRight     = ['icon' => 'fal fa-truck-container'];
            $subNavigation = $this->getOrgSupplierNavigation($this->parent);
        } elseif ($this->parent instanceof Agent) {
            $title         = $this->parent->organisation->name;
            $icon          = [
                'icon'  => ['fal', 'fa-people-arrows'],
                'title' => $indexLabel,
            ];
            $afterTitle    = ['label' => $indexLabel];
            $iconRight     = ['icon' => 'fal fa-truck-container'];
            $subNavigation = $this->getAgentNavigation($this->parent);
        } elseif ($this->parent instanceof Supplier) {
            $title         = $this->parent->full_name;
            $model         = __('Supplier');
            $icon          = [
                'icon'  => ['fal', 'fa-person-dolly'],
                'title' => $indexLabel,
            ];
            $afterTitle    = ['label' => $indexLabel];
            $iconRight     = ['icon' => 'fal fa-truck-container'];
            $subNavigation = $this->getSupplierNavigation($this->parent);
        } elseif ($this->parent instanceof Warehouse) {
            $model = __('Goods in');
        }

        return Inertia::render(
            'Procurement/StockDeliveries',
            [
                'breadcrumbs' => $this->getBreadcrumbs($this->onlyStagedContainers === null ? $request->route()->getName() : 'grp.org.procurement.stock_deliveries.index', $request->route()->originalParameters()),
                'title'       => $this->onlyStagedContainers === null ? $indexLabel : $title,
                'navigation'  => $this->getParentSiblingsNavigation($this->parent, $request),
                'pageHead'    => [
                    'title'         => $title,
                    'icon'          => $icon,
                    'model'         => $model,
                    'afterTitle'    => $afterTitle,
                    'iconRight'     => $iconRight,
                    'actions'       => match (true) {
                        $this->parent instanceof OrgSupplier => [$this->getOrgSupplierPurchaseOrderAction($this->parent)],
                        $this->canEdit && $this->onlyStagedContainers !== false && (bool) $this->getParentOrganisationAgent($this->parent) => [
                            [
                                'type'  => 'button',
                                'style' => 'create',
                                'label' => __('Shipment'),
                                'route' => [
                                    'name'       => 'grp.org.agent.stock_deliveries.create',
                                    'parameters' => [$this->organisation->slug],
                                ],
                            ],
                        ],
                        default => [],
                    },
                    'create'        => $this->canEdit && !$this->getParentOrganisationAgent($this->parent) && $request->route()->getName() == 'grp.org.procurement.stock_deliveries.index' ? [
                        'route' => [
                            'name'       => 'grp.org.procurement.stock_deliveries.create',
                            'parameters' => array_values($request->route()->originalParameters()),
                        ],
                        'label' => $indexLabel,
                    ] : false,
                    'subNavigation' => $subNavigation,
                ],
                'data'        => StockDeliveryResource::collection($suppliers),
                'filterOptions' => $this->isAgentOwnOrganisation() || $this->agentViewingSupplier() ? ['organisation' => $this->getOrganisationFilterOptions()] : [],
                'receiveSupplierParcel' => $this->parent instanceof Warehouse && ReceiveSupplierParcel::userCanBookIn($request->user(), $this->organisation, 'incoming.%d.edit') ? [
                    'options' => ['name' => 'grp.org.warehouses.show.incoming.supplier_parcel.options', 'parameters' => [$this->organisation->slug, $this->parent->slug]],
                    'receive' => ['name' => 'grp.org.warehouses.show.incoming.supplier_parcel.receive', 'parameters' => [$this->organisation->slug, $this->parent->slug]],
                ] : null,
            ]
        )->table($this->tableStructure());
    }

    public function jsonResponse(LengthAwarePaginator $suppliers): AnonymousResourceCollection
    {
        return StockDeliveriesResource::collection($suppliers);
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $indexLabel = match (true) {
            isset($this->parent) && $this->isAgentOwnOrganisation() => __('Shipments'),
            isset($this->parent) && $this->isAgentContext()         => __('Containers'),
            default                                                 => __('Stock deliveries'),
        };

        return match ($routeName) {
            'grp.org.procurement.stock_deliveries.index' => array_merge(
                ShowProcurementDashboard::make()->getBreadcrumbs($routeParameters),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $indexLabel,
                            'icon'  => 'fal fa-bars',
                            'route' => [
                                'name'       => 'grp.org.procurement.stock_deliveries.index',
                                'parameters' => $routeParameters,
                            ],
                        ]
                    ]
                ]
            ),
            'grp.org.warehouses.show.incoming.stock_deliveries.index',
            'grp.org.warehouses.show.agent_incoming.stock_deliveries.index' => array_merge(
                ShowProcurementDashboard::make()->getBreadcrumbs($routeParameters),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $indexLabel,
                            'icon'  => 'fal fa-bars',
                            'route' => [
                                'name'       => $routeName,
                                'parameters' => $routeParameters,
                            ],
                        ]
                    ]
                ]
            ),
            'grp.org.procurement.org_agents.show.stock-deliveries.index' => array_merge(
                ShowOrgAgent::make()->getBreadcrumbs($routeName, $routeParameters),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $indexLabel,
                            'icon'  => 'fal fa-bars',
                            'route' => [
                                'name'       => 'grp.org.procurement.org_agents.show.stock-deliveries.index',
                                'parameters' => $routeParameters,
                            ],
                        ]
                    ]
                ]
            ),
            'grp.org.procurement.org_partners.show.stock-deliveries.index' => array_merge(
                ShowOrgPartner::make()->getBreadcrumbs($this->parent, $routeParameters),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $indexLabel,
                            'icon'  => 'fal fa-bars',
                            'route' => [
                                'name'       => 'grp.org.procurement.org_partners.show.stock-deliveries.index',
                                'parameters' => $routeParameters,
                            ],
                        ]
                    ]
                ]
            ),
            'grp.org.procurement.org_suppliers.show.stock_deliveries.index',
            'grp.org.procurement.org_agents.show.suppliers.show.stock_deliveries.index' => array_merge(
                ShowOrgSupplier::make()->getBreadcrumbs($routeName, $routeParameters),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $indexLabel,
                            'icon'  => 'fal fa-bars',
                            'route' => [
                                'name'       => $routeName,
                                'parameters' => $routeParameters,
                            ],
                        ]
                    ]
                ]
            ),
            'grp.supply-chain.agents.show.stock_deliveries.index' => array_merge(
                ShowSupplyChainDashboard::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $indexLabel,
                            'icon'  => 'fal fa-bars',
                            'route' => [
                                'name'       => 'grp.supply-chain.agents.show.stock_deliveries.index',
                                'parameters' => $routeParameters,
                            ],
                        ]
                    ]
                ]
            ),
            'grp.supply-chain.suppliers.stock_deliveries.index' => array_merge(
                ShowSupplyChainDashboard::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $indexLabel,
                            'icon'  => 'fal fa-bars',
                            'route' => [
                                'name'       => 'grp.supply-chain.suppliers.stock_deliveries.index',
                                'parameters' => $routeParameters,
                            ],
                        ]
                    ]
                ]
            ),
        };
    }
}
