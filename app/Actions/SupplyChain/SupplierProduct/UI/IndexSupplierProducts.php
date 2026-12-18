<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 11 Aug 2024 14:53:58 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierProduct\UI;

use App\Actions\Goods\UI\ShowGoodsDashboard;
use App\Actions\Helpers\Upload\UI\IndexUploadReports;
use App\Actions\Procurement\WithParentSiblingsNavigation;
use App\Actions\OrgAction;
use App\Actions\SupplyChain\SupplierProduct\MoveSupplierProductsToSupplier;
use App\Actions\Traits\Authorisations\WithSupplyChainAuthorisation;
use App\Actions\Overview\ShowGroupOverviewHub;
use App\Actions\SupplyChain\Agent\UI\ShowAgent;
use App\Actions\SupplyChain\Agent\WithAgentSubNavigation;
use App\Actions\SupplyChain\Supplier\UI\ShowSupplier;
use App\Actions\SupplyChain\Supplier\WithSupplierSubNavigation;
use App\Actions\SupplyChain\SupplierProduct\CopySupplierProductsToSupplier;
use App\Actions\SupplyChain\SupplierShareLink\UI\IndexSupplierPortalProducts;
use App\Actions\SupplyChain\UI\ShowSupplyChainDashboard;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductStateEnum;
use App\Enums\UI\SupplyChain\SupplierProductsTabsEnum;
use App\Exports\SupplyChain\SupplierProductTemplateExport;
use App\Http\Resources\SupplyChain\SupplierProductsResource;
use App\InertiaTable\InertiaTable;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\Group;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexSupplierProducts extends OrgAction
{
    use WithParentSiblingsNavigation;
    use WithSupplyChainAuthorisation;
    use WithAgentSubNavigation;
    use WithSupplierSubNavigation;

    private Group|Agent|Supplier $scope;

    private string $bucket = 'all';

    protected function getElementGroups(Group|Agent|Supplier $parent): array
    {
        if ($parent instanceof Group && $this->bucket != 'all') {
            $bucketCounts = SupplierProduct::where('group_id', $parent->id)
                ->when($this->bucket == 'free', fn ($query) => $query->whereNull('agent_id'))
                ->when($this->bucket == 'in_agents', fn ($query) => $query->whereNotNull('agent_id'))
                ->selectRaw('state, count(*) as count')
                ->groupBy('state')
                ->pluck('count', 'state')->all();
            $stateCounts = array_map(fn ($state) => $bucketCounts[$state->value] ?? 0, array_column(SupplierProductStateEnum::cases(), null, 'value'));
        } else {
            $stateCounts = SupplierProductStateEnum::count($parent);
        }

        return [
            'state' => [
                'label'    => __('State'),
                'default'  => SupplierProductStateEnum::ACTIVE->value,
                'elements' => array_merge_recursive(
                    SupplierProductStateEnum::labels(),
                    $stateCounts
                ),
                'engine'   => function ($query, $elements) {
                    $query->whereIn('supplier_products.state', $elements);
                },
            ],
        ];
    }

    public function handle(Group|Agent|Supplier $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('supplier_products.code', $value)
                    ->orWhereAnyWordStartWith('supplier_products.name', $value)
                    ->orWhereAnyWordStartWith('suppliers.full_name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(SupplierProduct::class);
        $queryBuilder->leftJoin('currencies', 'supplier_products.currency_id', 'currencies.id');
        $queryBuilder->leftJoin('suppliers', 'supplier_products.supplier_id', 'suppliers.id');

        foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix,
                default: $elementGroup['default'] ?? null
            );
        }

        $supplierProducts = $queryBuilder
            ->defaultSort('supplier_products.code')
            ->select([
                'supplier_products.id',
                'supplier_products.code',
                'supplier_products.slug',
                'supplier_products.name',
                'supplier_products.state',
                'supplier_products.cost',
                'supplier_products.units_per_carton',
                'supplier_products.minimum_carton_order',
                'supplier_products.is_available',
                'suppliers.status as supplier_status',
                'currencies.code as currency_code',
                'suppliers.slug as supplier_slug',
                'suppliers.full_name as supplier_name',
            ])
            ->leftJoin('supplier_product_stats', 'supplier_product_stats.supplier_product_id', 'supplier_products.id')
            ->when($parent, function ($query) use ($parent) {
                if (class_basename($parent) == 'Agent') {
                    $query->leftJoin('agents', 'agents.id', 'supplier_products.agent_id');
                    $query->where('supplier_products.agent_id', $parent->id);
                    $query->addSelect('agents.slug as agent_slug');
                } elseif (class_basename($parent) == 'Supplier') {
                    $query->where('supplier_products.supplier_id', $parent->id);
                } else {
                    $query->where('supplier_products.group_id', $this->group->id);
                    if ($this->bucket == 'free') {
                        $query->whereNull('supplier_products.agent_id');
                    } elseif ($this->bucket == 'in_agents') {
                        $query->whereNotNull('supplier_products.agent_id');
                    }
                }
            })
            ->allowedSorts(['code', 'name', 'state', 'cost', 'minimum_carton_order', 'supplier_name'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        $this->attachGoodsStates($supplierProducts);
        $this->attachStockCodes($supplierProducts);
        $this->attachPreferences($supplierProducts);

        return $supplierProducts;
    }

    /**
     * Per row: whether the group prefers it for its master SKO, the organisations that prefer it when the group does
     * not (preferred_in), those buying it that prefer another supplier now (prefer_others_in), which follow it when it
     * is made preferred unless they are kept, whether it is on hold for another preferred supplier, and whether it can
     * be made preferred at all (live product of an active supplier).
     */
    private function attachPreferences(LengthAwarePaginator $supplierProducts): void
    {
        $ids = $supplierProducts->getCollection()->pluck('id');

        $groupLinks = DB::table('stock_has_supplier_products')
            ->whereIn('supplier_product_id', $ids)
            ->get(['supplier_product_id', 'stock_id', 'priority'])
            ->groupBy('supplier_product_id');

        ['rows' => $allOrgRows, 'preferred' => $preferredByOrgStock] = $orgPreferences = self::orgPreferences($ids);
        $held       = SupplierProduct::whereIn('id', $ids)
            ->selectRaw('id, '.IndexSupplierPortalProducts::heldForPreferredSql().' as is_held')
            ->pluck('is_held', 'id');

        foreach ($supplierProducts->getCollection() as $supplierProduct) {
            $mine    = $groupLinks->get($supplierProduct->id) ?? collect();
            $orgRows = $allOrgRows->where('supplier_product_id', $supplierProduct->id);

            $supplierProduct->stock_ids        = $mine->pluck('stock_id')->unique()->values()->all();
            $supplierProduct->is_preferred     = $mine->contains(fn ($link) => $link->priority > 0);
            $supplierProduct->preferred_in     = $supplierProduct->is_preferred ? [] : $orgRows
                ->filter(fn ($row) => $preferredByOrgStock->get($row->org_stock_id) === $supplierProduct->id)
                ->pluck('organisation_code')->unique()->values()->all();
            $supplierProduct->prefer_others_in = self::preferOthersIn($supplierProduct->id, $orgPreferences);
            $supplierProduct->is_held_for_preferred = (bool) ($held[$supplierProduct->id] ?? false);
            $supplierProduct->can_be_preferred      = $supplierProduct->is_available && $supplierProduct->supplier_status
                && !in_array($supplierProduct->state, [SupplierProductStateEnum::DISCONTINUING, SupplierProductStateEnum::DISCONTINUED], true);
        }
    }

    /**
     * The active organisation SKO links around the given supplier products, each organisation SKO's single preferred
     * supplier product (null when none or a tie) and the supplier of each of those.
     *
     * @param  Collection<int, int>  $supplierProductIds
     * @return array{rows: Collection<int, object>, preferred: Collection<int, int|null>, suppliers: Collection<int, object>}
     */
    public static function orgPreferences(Collection $supplierProductIds): array
    {
        $orgLinks = DB::table('org_stock_has_org_supplier_products as link')
            ->join('org_supplier_products as osp', 'osp.id', 'link.org_supplier_product_id')
            ->join('org_stocks', 'org_stocks.id', 'link.org_stock_id')
            ->join('organisations', 'organisations.id', 'org_stocks.organisation_id')
            ->where('link.status', true)
            ->whereIn('link.org_stock_id', DB::table('org_stock_has_org_supplier_products as mine')
                ->join('org_supplier_products as mine_osp', 'mine_osp.id', 'mine.org_supplier_product_id')
                ->whereIn('mine_osp.supplier_product_id', $supplierProductIds)
                ->where('mine.status', true)
                ->select('mine.org_stock_id'))
            ->orderBy('organisations.code')
            ->get(['link.org_stock_id', 'link.local_priority', 'osp.supplier_product_id', 'org_stocks.has_own_preferred_supplier', 'organisations.id as organisation_id', 'organisations.code as organisation_code'])
            ->groupBy('org_stock_id');

        $preferred = $orgLinks->map(function ($links) {
            $top = $links->max('local_priority');

            return $links->where('local_priority', $top)->count() === 1 && $top > 0 ? $links->firstWhere('local_priority', $top)->supplier_product_id : null;
        });

        return [
            'rows'      => $orgLinks->flatten(1),
            'preferred' => $preferred,
            'suppliers' => DB::table('supplier_products')
                ->join('suppliers', 'suppliers.id', 'supplier_products.supplier_id')
                ->whereIn('supplier_products.id', $preferred->filter()->unique()->values())
                ->get(['supplier_products.id', 'suppliers.code', 'suppliers.slug'])
                ->keyBy('id'),
        ];
    }

    /**
     * The organisations buying this supplier product that prefer another supplier now, with that supplier: the
     * choices of the Set as preferred dialog, those already keeping their own ticked.
     *
     * @param  array{rows: Collection<int, object>, preferred: Collection<int, int|null>, suppliers: Collection<int, object>}  $orgPreferences
     * @return list<array{id: int, code: string, supplier_code: string|null, supplier_slug: string|null, keeps_own: bool}>
     */
    public static function preferOthersIn(int $supplierProductId, array $orgPreferences): array
    {
        ['rows' => $rows, 'preferred' => $preferred, 'suppliers' => $suppliers] = $orgPreferences;

        return $rows->where('supplier_product_id', $supplierProductId)
            ->filter(fn ($row) => !in_array($preferred->get($row->org_stock_id), [null, $supplierProductId], true))
            ->map(fn ($row) => [
                'id'            => $row->organisation_id,
                'code'          => $row->organisation_code,
                'supplier_code' => $suppliers[$preferred->get($row->org_stock_id)]->code ?? null,
                'supplier_slug' => $suppliers[$preferred->get($row->org_stock_id)]->slug ?? null,
                'keeps_own'     => (bool) $row->has_own_preferred_supplier,
            ])
            ->unique('id')->values()->all();
    }

    private function attachGoodsStates(LengthAwarePaginator $supplierProducts): void
    {
        $orgStockStates = DB::table('stock_has_supplier_products')
            ->join('stocks', 'stocks.id', 'stock_has_supplier_products.stock_id')
            ->join('org_stocks', 'org_stocks.stock_id', 'stock_has_supplier_products.stock_id')
            ->whereIn('stock_has_supplier_products.supplier_product_id', $supplierProducts->getCollection()->pluck('id'))
            ->select(['stock_has_supplier_products.supplier_product_id', 'stocks.code as stock_code', 'org_stocks.state'])
            ->orderBy('stocks.code')
            ->get()
            ->groupBy('supplier_product_id');

        foreach ($supplierProducts->getCollection() as $supplierProduct) {
            $supplierProduct->goods_states = ($orgStockStates->get($supplierProduct->id) ?? collect())
                ->groupBy('stock_code')
                ->map(fn ($cells, $stockCode) => [
                    'stock_code' => $stockCode,
                    'state'      => ShowGoodsDashboard::groupState($cells->all())[0],
                ])
                ->values()
                ->all();
        }
    }

    private function attachStockCodes(LengthAwarePaginator $supplierProducts): void
    {
        $stockCodes = DB::table('stock_has_supplier_products')
            ->join('stocks', 'stocks.id', 'stock_has_supplier_products.stock_id')
            ->whereIn('stock_has_supplier_products.supplier_product_id', $supplierProducts->getCollection()->pluck('id'))
            ->select(['stock_has_supplier_products.supplier_product_id', 'stocks.code'])
            ->orderBy('stocks.code')
            ->get()
            ->groupBy('supplier_product_id');

        foreach ($supplierProducts->getCollection() as $supplierProduct) {
            $supplierProduct->stock_codes = ($stockCodes->get($supplierProduct->id) ?? collect())
                ->pluck('code')
                ->unique()
                ->values()
                ->all();
        }
    }

    public function tableStructure(Group|Agent|Supplier|null $parent = null, ?array $modelOperations = null, $prefix = null): Closure
    {
        $parent ??= $this->scope ?? group();

        return function (InertiaTable $table) use ($modelOperations, $prefix, $parent) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }
            foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                $table->elementGroup(
                    key: $key,
                    label: $elementGroup['label'],
                    elements: $elementGroup['elements'],
                    default: $elementGroup['default'] ?? null
                );
            }

            $table
                ->withModelOperations($modelOperations)
                ->withGlobalSearch()
                ->withLabelRecord([__('Supplier Product'), __('Supplier Products')])
                ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true);
            if (!$parent instanceof Supplier) {
                $table->column(key: 'supplier_name', label: __('Supplier'), sortable: true);
            }
            $table
                ->column(key: 'state', label: __('State'), sortable: true)
                ->column(key: 'cost', label: __('Cost'), canBeHidden: false, sortable: true, type: 'currency')
                ->column(key: 'minimum_carton_order', label: __('MOQ (cartons)'), sortable: true, type: 'number')
                ->defaultSort('code');
        };
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->scope = app('group');
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function inAgent(Agent $agent, ActionRequest $request): LengthAwarePaginator
    {
        $this->scope = $agent;
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($agent);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inSupplierInAgent(Agent $agent, Supplier $supplier, ActionRequest $request): LengthAwarePaginator
    {
        $this->scope = $supplier;
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($supplier);
    }

    public function inAgents(ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'in_agents';
        $this->scope  = app('group');
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function inSupplier(Supplier $supplier, ActionRequest $request): LengthAwarePaginator
    {
        $this->scope = $supplier;
        $this->initialisationFromGroup(app('group'), $request)->withTab(SupplierProductsTabsEnum::values());

        return $this->handle($supplier);
    }

    public function inOverview(ActionRequest $request): LengthAwarePaginator
    {
        $this->scope = app('group');
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function free(ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'free';
        $this->scope  = app('group');
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function jsonResponse(LengthAwarePaginator $supplier_products): AnonymousResourceCollection
    {
        return SupplierProductsResource::collection($supplier_products);
    }

    public function htmlResponse(LengthAwarePaginator $supplier_products, ActionRequest $request): Response
    {
        $title         = match ($this->bucket) {
            'free'       => __('Free Supplier Products'),
            'in_agents'  => __('Agents Supplier Products'),
            default      => __('Supplier Products'),
        };
        $icon          = [
            'icon'  => ['fal', 'fa-box-usd'],
            'title' => __('Supplier Products'),
        ];
        $subNavigation = null;

        if ($this->scope instanceof Group) {
            $subNavigation = $this->getSupplierProductsSubNavigation();
        }

        if ($this->scope instanceof Agent) {
            $title         = $this->scope->organisation->name;
            $icon          = [
                'icon'  => ['fal', 'fa-people-arrows'],
                'title' => __('Supplier Products'),
            ];
            $subNavigation = $this->getAgentNavigation($this->scope);
            $afterTitle    = ['label' => __('Supplier Products')];
            $iconRight     = ['icon' => 'fal fa-box-usd'];
        } elseif ($this->scope instanceof Supplier) {
            $title         = $this->scope->full_name;
            $model         = __('Supplier');
            $icon          = [
                'icon'  => ['fal', 'fa-person-dolly'],
                'title' => __('Supplier Products'),
            ];
            $subNavigation = $this->getSupplierNavigation($this->scope);
            $afterTitle    = ['label' => __('Supplier Products')];
            $iconRight     = ['icon' => 'fal fa-box-usd'];
            $actions       = [
                [
                    'type'    => 'button',
                    'style'   => 'create',
                    'tooltip' => __('New Supplier Product'),
                    'label'   => __('New Supplier Product'),
                    'route'   => [
                        'name'       => 'grp.supply-chain.suppliers.supplier_products.create',
                        'parameters' => $request->route()->originalParameters(),
                    ],
                ],
            ];
            $spreadsheetRoutes = [
                'event'           => 'action-progress',
                'channel'         => 'grp.personal.'.$this->group->id,
                'required_fields' => array_map(
                    fn (string $heading) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($heading))), '_'),
                    SupplierProductTemplateExport::headings()
                ),
                'template'        => [
                    'label' => __('Download template (.xlsx)'),
                ],
                'route'           => [
                    'upload'   => [
                        'name'       => 'grp.models.supplier.supplier-product.import',
                        'parameters' => [
                            'supplier' => $this->scope->id,
                        ],
                    ],
                    'download' => [
                        'name'       => 'grp.supply-chain.suppliers.supplier_products.uploads.templates',
                        'parameters' => [
                            'supplier' => $this->scope->slug,
                        ],
                    ],
                ],
            ];

            $supplier     = $this->scope;
            $copyProducts = CopySupplierProductsToSupplier::make()->getCopyProductsProps($supplier, $request->user());
            $tabs         = [
                'copy_products'                       => $copyProducts,
                'copy_targets'                        => Inertia::optional(fn () => $copyProducts ? CopySupplierProductsToSupplier::make()->getCopyTargetsProps($supplier, $request->user()) : []),
                'tabs'                                => [
                    'current'    => $this->tab ?: SupplierProductsTabsEnum::PRODUCTS->value,
                    'navigation' => SupplierProductsTabsEnum::navigation(),
                ],
                SupplierProductsTabsEnum::UPLOADS->value => $this->tab == SupplierProductsTabsEnum::UPLOADS->value
                    ? fn () => $this->supplierProductUploads($supplier)
                    : Inertia::optional(fn () => $this->supplierProductUploads($supplier)),
            ];
        }

        return Inertia::render(
            'SupplyChain/SupplierProducts',
            [
                'breadcrumbs'       => $this->getBreadcrumbs(
                    $this->scope,
                    $request->route()->getName(),
                    $request->route()->originalParameters(),
                ),
                'navigation'        => $this->getParentSiblingsNavigation($this->scope, $request),
                'title'             => $title,
                'pageHead'          => [
                    'title'         => $title,
                    'model'         => $model ?? null,
                    'icon'          => $icon,
                    'afterTitle'    => $afterTitle ?? null,
                    'iconRight'     => $iconRight ?? null,
                    'subNavigation' => $subNavigation,
                    'actions'       => $actions ?? null,
                ],
                'upload_spreadsheet' => $spreadsheetRoutes ?? null,
                'move_products'      => $this->getMoveProductsProps($request),
                'can_set_preferred'  => $request->user()->authTo('goods.edit'),
                'can_set_minimum_carton_order' => $this->canEdit,
                'labels_print'       => [
                    'plan_route' => ['name' => 'grp.supply-chain.supplier_products.labels.plan'],
                    'pdf_route'  => ['name' => 'grp.supply-chain.supplier_products.labels'],
                ],
                'state_options'      => $this->canEdit
                    ? collect(SupplierProductStateEnum::labels())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all()
                    : null,
                'data'               => SupplierProductsResource::collection($supplier_products),
                ...($tabs ?? []),
            ],
        )->table($this->tableStructure($this->scope));
    }

    /**
     * @return array{targets_route: array{name: string, parameters: array<string, int>}}|null
     */
    private function getMoveProductsProps(ActionRequest $request): ?array
    {
        $agent = match (true) {
            $this->scope instanceof Agent    => $this->scope,
            $this->scope instanceof Supplier => $this->scope->agent,
            default                          => null,
        };

        if (!$agent || !MoveSupplierProductsToSupplier::canMove($request->user())) {
            return null;
        }

        return [
            'targets_route' => [
                'name'       => 'grp.json.agent.supplier_products.move_targets',
                'parameters' => ['agent' => $agent->id],
            ],
        ];
    }

    private function supplierProductUploads(Supplier $supplier): AnonymousResourceCollection
    {
        return IndexUploadReports::run(
            parent: $supplier,
            model: class_basename(SupplierProduct::class),
            prefix: SupplierProductsTabsEnum::UPLOADS->value
        );
    }

    public function getBreadcrumbs(Group|Agent|Supplier $scope, string $routeName, array $routeParameters): array
    {
        $headCrumb = function (array $routeParameters = []) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'label' => __('Supplier Products'),
                        'icon'  => 'fal fa-bars',
                        'route' => $routeParameters,
                    ],
                ],
            ];
        };

        return match ($routeName) {
            'grp.supply-chain.supplier_products.index',
            'grp.supply-chain.supplier_products.free',
            'grp.supply-chain.supplier_products.in_agents' =>
            array_merge(
                ShowSupplyChainDashboard::make()->getBreadcrumbs(),
                $headCrumb(
                    [
                        'name' => $routeName,
                        null,
                    ],
                ),
            ),
            'grp.supply-chain.suppliers.supplier_products.index' =>
            array_merge(
                ShowSupplier::make()->getBreadcrumbs($scope, $routeName, $routeParameters),
                $headCrumb(
                    [
                        'name'       => 'grp.supply-chain.suppliers.supplier_products.index',
                        'parameters' => $routeParameters,
                    ],
                ),
            ),
            'grp.supply-chain.agents.show.supplier_products.index' =>
            array_merge(
                ShowAgent::make()->getBreadcrumbs($scope, $routeName, $routeParameters),
                $headCrumb(
                    [
                        'name'       => 'grp.supply-chain.agents.show.supplier_products.index',
                        'parameters' => $routeParameters,
                    ],
                ),
            ),
            'grp.overview.procurement.supplier-products.index' =>
            array_merge(
                ShowGroupOverviewHub::make()->getBreadcrumbs(),
                $headCrumb(
                    [
                        'name'       => $routeName,
                        'parameters' => $routeParameters,
                    ],
                ),
            ),
            default => [],
        };
    }

    public function getSupplierProductsSubNavigation(): array
    {
        return [
            [
                'label'  => __('No agent'),
                'root'   => 'grp.supply-chain.supplier_products.free',
                'route'  => [
                    'name'       => 'grp.supply-chain.supplier_products.free',
                    'parameters' => [],
                ],
                'number' => $this->group->supplyChainStats->number_independent_supplier_products,
            ],
            [
                'label'  => __('Agents'),
                'root'   => 'grp.supply-chain.supplier_products.in_agents',
                'route'  => [
                    'name'       => 'grp.supply-chain.supplier_products.in_agents',
                    'parameters' => [],
                ],
                'number' => $this->group->supplyChainStats->number_supplier_products_in_agents,
            ],
            [
                'label'  => __('All'),
                'icon'   => 'fal fa-bars',
                'align'  => 'right',
                'root'   => 'grp.supply-chain.supplier_products.index',
                'route'  => [
                    'name'       => 'grp.supply-chain.supplier_products.index',
                    'parameters' => [],
                ],
                'number' => $this->group->supplyChainStats->number_supplier_products,
            ],
        ];
    }
}
