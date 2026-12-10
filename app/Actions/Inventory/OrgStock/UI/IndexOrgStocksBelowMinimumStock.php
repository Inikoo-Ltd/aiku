<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 19 Oct 2026 10:00:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock\UI;

use App\Actions\Inventory\UI\ShowInventoryDashboard;
use App\Actions\Inventory\Warehouse\Hydrators\WarehouseHydrateOrgStocksBelowMinimumStock;
use App\Actions\OrgAction;
use App\Actions\Procurement\UI\ShowProcurementDashboard;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Http\Resources\Inventory\OrgStockMinimumStockResource;
use App\InertiaTable\InertiaTable;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;

class IndexOrgStocksBelowMinimumStock extends OrgAction
{
    use WithInventoryAuthorisation, WithProcurementAuthorisation {
        WithInventoryAuthorisation::authorize insteadof WithProcurementAuthorisation;
        WithInventoryAuthorisation::authorize as inventoryAuthorize;
        WithProcurementAuthorisation::authorize as procurementAuthorize;
    }

    public const string SCOPE_BELOW_MINIMUM = 'below_minimum';
    public const string SCOPE_LEVELS = 'levels';

    private const string WAREHOUSE_ROUTES = 'grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock';
    private const string PROCUREMENT_ROUTES = 'grp.org.procurement.below_minimum_stock';

    private string $scope = self::SCOPE_BELOW_MINIMUM;

    private string $routePrefix = self::WAREHOUSE_ROUTES;

    private bool $canViewInventory = true;

    /**
     * Buyers reach the list from procurement; the minimums are still saved through the warehouse's SKO update
     * and the SKO links open warehouse pages, so editing and links follow the inventory permissions.
     */
    public function authorize(ActionRequest $request): bool
    {
        if ($this->routePrefix !== self::PROCUREMENT_ROUTES) {
            return $this->inventoryAuthorize($request);
        }

        $canView                = $this->procurementAuthorize($request);
        $this->canViewInventory = $this->inventoryAuthorize($request);

        return $canView;
    }

    public function inProcurement(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        return $this->fromProcurement($organisation, self::SCOPE_BELOW_MINIMUM, $request);
    }

    public function levelsInProcurement(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        return $this->fromProcurement($organisation, self::SCOPE_LEVELS, $request);
    }

    /**
     * ponytail: the list is per organisation; links and saving go through its first warehouse, as every buying organisation has one.
     */
    private function fromProcurement(Organisation $organisation, string $scope, ActionRequest $request): LengthAwarePaginator
    {
        $this->scope       = $scope;
        $this->routePrefix = self::PROCUREMENT_ROUTES;
        $this->warehouse   = $organisation->warehouses()->orderBy('id')->firstOrFail();
        $this->initialisation($organisation, $request);

        return $this->handle($organisation, $this->scope);
    }

    /**
     * What is still coming from suppliers: lines not settled yet of open purchase orders (submitted up to arrived), less what was cancelled.
     */
    public static function onOrderSql(string $orgStockId = 'org_stocks.id'): string
    {
        return "(select coalesce(sum(pot.quantity_ordered - coalesce(pot.quantity_cancelled, 0)), 0) from purchase_order_transactions pot
            join purchase_orders po on po.id = pot.purchase_order_id and po.deleted_at is null
            where pot.org_stock_id = $orgStockId and pot.deleted_at is null
                and po.state in (".PurchaseOrderStateEnum::openSql().")
                and pot.state not in ('".PurchaseOrderTransactionStateEnum::CANCELLED->value."', '".PurchaseOrderTransactionStateEnum::NOT_RECEIVED->value."', '".PurchaseOrderTransactionStateEnum::SETTLED->value."'))";
    }

    public function asController(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->scope = self::SCOPE_BELOW_MINIMUM;
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($organisation, $this->scope);
    }

    public function levels(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->scope = self::SCOPE_LEVELS;
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($organisation, $this->scope);
    }

    public function handle(Organisation $organisation, string $scope = self::SCOPE_BELOW_MINIMUM, string $prefix = 'minimum_stocks'): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('org_stocks.code', $value)
                    ->orWhereStartWith('org_stock_families.code', $value)
                    ->orWhereAnyWordStartWith('org_stocks.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(OrgStock::class);

        if ($scope === self::SCOPE_LEVELS) {
            $queryBuilder->where('org_stocks.organisation_id', $organisation->id)
                ->where('org_stocks.state', OrgStockStateEnum::ACTIVE);
        } else {
            WarehouseHydrateOrgStocksBelowMinimumStock::belowMinimumStock($queryBuilder->getEloquentBuilder(), $organisation->id);
        }

        return $queryBuilder
            ->defaultSort($scope === self::SCOPE_LEVELS ? 'org_stocks.code' : '-shortfall')
            ->select([
                'org_stocks.id',
                'org_stocks.slug',
                'org_stocks.code',
                'org_stocks.name',
                'org_stocks.quantity_in_locations as stock',
                'org_stocks.minimum_stock',
                'org_stock_families.code as family_code',
                'org_stock_families.slug as family_slug',
            ])
            ->selectRaw('org_stocks.minimum_stock - org_stocks.quantity_in_locations as shortfall')
            ->selectRaw(self::onOrderSql().' as on_order')
            ->leftJoin('org_stock_families', 'org_stocks.org_stock_family_id', 'org_stock_families.id')
            ->allowedSorts([
                'code',
                'name',
                'family_code',
                'stock',
                AllowedSort::callback('minimum_stock', fn ($query, bool $descending) => $query->orderByRaw('org_stocks.minimum_stock '.($descending ? 'desc' : 'asc').' nulls last')),
                AllowedSort::callback('shortfall', fn ($query, bool $descending) => $query->orderByRaw('org_stocks.minimum_stock - org_stocks.quantity_in_locations '.($descending ? 'desc' : 'asc').' nulls last')),
            ])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(?array $modelOperations = null, ?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($modelOperations, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withModelOperations($modelOperations)
                ->withLabelRecord([__('SKO'), __('SKOs')])
                ->defaultSort($this->scope === self::SCOPE_LEVELS ? 'code' : '-shortfall')
                ->column(key: 'code', label: __('Part'), sortable: true, searchable: true)
                ->column(key: 'family_code', label: __('Family'), sortable: true, searchable: true)
                ->column(key: 'name', label: __('Name'), sortable: true, searchable: true)
                ->column(key: 'stock', label: __('Stock'), sortable: true, align: 'right')
                ->column(key: 'minimum_stock', label: __('Minimum'), sortable: true, align: 'right')
                ->column(key: 'shortfall', label: __('Shortfall'), sortable: true, align: 'right')
                ->column(key: 'on_order', label: __('On order'), align: 'right');
        };
    }

    public function jsonResponse(LengthAwarePaginator $orgStocks): AnonymousResourceCollection
    {
        return OrgStockMinimumStockResource::collection($orgStocks);
    }

    public function getSubNavigation(array $routeParameters): array
    {
        return [
            [
                'label'    => __('Below minimum'),
                'leftIcon' => ['icon' => 'fal fa-arrow-to-bottom'],
                'root'     => $this->routePrefix.'.index',
                'route'    => [
                    'name'       => $this->routePrefix.'.index',
                    'parameters' => $routeParameters,
                ],
                'number'   => $this->warehouse->stats->number_org_stocks_below_minimum_stock,
            ],
            [
                'label'    => __('Set minimum levels'),
                'leftIcon' => ['icon' => 'fal fa-sliders-h'],
                'root'     => $this->routePrefix.'.levels',
                'route'    => [
                    'name'       => $this->routePrefix.'.levels',
                    'parameters' => $routeParameters,
                ],
            ],
        ];
    }

    public function htmlResponse(LengthAwarePaginator $orgStocks, ActionRequest $request): Response
    {
        $routeParameters = $request->route()->originalParameters();

        $title = $this->scope === self::SCOPE_LEVELS ? __('Minimum stock levels') : __('Below minimum stock');

        return Inertia::render(
            'Org/Inventory/OrgStocksBelowMinimumStock',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->getName(), $routeParameters),
                'title'       => $title,
                'pageHead'    => [
                    'title'         => $title,
                    'icon'          => [
                        'icon'  => ['fal', 'fa-arrow-to-bottom'],
                        'title' => $title,
                    ],
                    'afterTitle'    => [
                        'label' => $this->scope === self::SCOPE_LEVELS
                            ? __('Set the stock each SKO should not fall below, e.g. packaging or parts of sets')
                            : __('SKOs with stock in all locations below their minimum, to reorder'),
                    ],
                    'subNavigation' => $this->getSubNavigation($routeParameters),
                ],
                'orgStocks'   => OrgStockMinimumStockResource::collection($orgStocks),
                'canEdit'     => $this->canEdit,
                'warehouse'   => $this->warehouse->slug,
                'canViewSkos' => $this->canViewInventory,
            ]
        )->table($this->tableStructure(prefix: 'minimum_stocks'));
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $parentBreadcrumbs = $this->routePrefix === self::PROCUREMENT_ROUTES
            ? ShowProcurementDashboard::make()->getBreadcrumbs($routeParameters)
            : ShowInventoryDashboard::make()->getBreadcrumbs($routeParameters);

        return array_merge(
            $parentBreadcrumbs,
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => $routeName,
                            'parameters' => $routeParameters,
                        ],
                        'label' => $routeName === $this->routePrefix.'.levels'
                            ? __('Minimum stock levels')
                            : __('Below minimum stock'),
                        'icon'  => 'fal fa-arrow-to-bottom',
                    ],
                ],
            ]
        );
    }
}
