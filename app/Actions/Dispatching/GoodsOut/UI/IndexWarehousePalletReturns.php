<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Feb 2025 23:20:42 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\GoodsOut\UI;

use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Actions\Fulfilment\WithPalletReturnSubNavigation;
use App\Actions\Inventory\Warehouse\UI\ShowWarehouse;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithFulfilmentWarehouseAuthorisation;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Enums\UI\Fulfilment\PalletReturnsTabsEnum;
use App\Http\Resources\Fulfilment\PalletReturnsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Dispatching\Shipper;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use App\Actions\Fulfilment\PalletReturn\UI\IndexPalletReturns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexWarehousePalletReturns extends OrgAction
{
    use WithPalletReturnSubNavigation;
    use WithFulfilmentWarehouseAuthorisation;


    public const RETURN_ACTIVITY_AT = 'coalesce(pallet_returns.confirmed_at, pallet_returns.submitted_at, pallet_returns.created_at)';

    /**
     * Each bucket lists the timestamp of the state it holds, so the rows are ordered by the column they show.
     * The buckets that span several states fall back to the latest activity, their date column being always null.
     */
    public static function returnSortColumn(?string $restriction): string
    {
        return match ($restriction) {
            'dispatched' => 'pallet_returns.dispatched_at',
            'confirmed'  => 'pallet_returns.confirmed_at',
            'picking'    => 'pallet_returns.picking_at',
            'picked'     => 'pallet_returns.picked_at',
            'cancelled'  => 'pallet_returns.cancel_at',
            default      => self::RETURN_ACTIVITY_AT,
        };
    }

    private ?string $restriction = null;
    private ?string $type = null;


    public function asController(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'all';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehousePallet(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'all';
        $this->type = PalletReturnTypeEnum::PALLET->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehouseStoredItem(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'all';
        $this->type = PalletReturnTypeEnum::STORED_ITEM->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }


    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouseHandling(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'handling';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouseConfirmed(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'confirmed';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehouseConfirmedPallet(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'confirmed';
        $this->type = PalletReturnTypeEnum::PALLET->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehouseConfirmedStoredItem(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'confirmed';
        $this->type = PalletReturnTypeEnum::STORED_ITEM->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehousePicking(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'picking';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehousePickingPallet(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'picking';
        $this->type = PalletReturnTypeEnum::PALLET->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehousePickingStoredItem(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'picking';
        $this->type = PalletReturnTypeEnum::STORED_ITEM->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehousePicked(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'picked';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehousePickedPallet(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'picked';
        $this->type = PalletReturnTypeEnum::PALLET->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehousePickedStoredItem(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'picked';
        $this->type = PalletReturnTypeEnum::STORED_ITEM->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouseDispatched(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'dispatched';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehouseDispatchedPallet(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'dispatched';
        $this->type = PalletReturnTypeEnum::PALLET->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehouseDispatchedStoredItem(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'dispatched';
        $this->type = PalletReturnTypeEnum::STORED_ITEM->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouseCancelled(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'cancelled';
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehouseCancelledPallet(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'cancelled';
        $this->type = PalletReturnTypeEnum::PALLET->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    public function inWarehouseCancelledStoredItem(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->restriction = 'cancelled';
        $this->type = PalletReturnTypeEnum::STORED_ITEM->value;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(PalletReturnsTabsEnum::values());

        return $this->handle($warehouse, PalletReturnsTabsEnum::RETURNS->value);
    }

    protected function getElementGroups(Warehouse $warehouse): array
    {
        $allowedStates = PalletReturnStateEnum::labels(forElements: true);
        $countStates   = PalletReturnStateEnum::count($warehouse, forElements: true);

        if ($this->restriction === 'new') {
            $allowedStates = array_filter($allowedStates, fn ($key) => in_array($key, ['in_process', 'submitted', 'confirmed']), ARRAY_FILTER_USE_KEY);
            $countStates   = array_filter($countStates, fn ($key) => in_array($key, ['in_process', 'submitted', 'confirmed']), ARRAY_FILTER_USE_KEY);
        } elseif ($this->restriction === 'all') {
            $allowedStates = array_filter($allowedStates, fn ($key) => !in_array($key, ['in_process', 'submitted']), ARRAY_FILTER_USE_KEY);
            $countStates   = array_filter($countStates, fn ($key) => !in_array($key, ['in_process', 'submitted']), ARRAY_FILTER_USE_KEY);
        }

        return [
            'state' => [
                'label'    => __('State'),
                'elements' => array_merge_recursive($allowedStates, $countStates),
                'engine'   => function ($query, $elements) {
                    $query->whereIn('pallet_returns.state', $elements);
                }
            ],
        ];
    }

    public function handle(Warehouse $warehouse, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('pallet_returns.reference', $value)
                    ->orWhereStartWith('pallet_returns.customer_reference', $value)
                    ->orWhereStartWith('pallet_returns.slug', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $this->type ??= $this->resolveTypeFilterFromRequest($prefix) ?? PalletReturnTypeEnum::PALLET->value;

        $queryBuilder = QueryBuilder::for(PalletReturn::class);
        $queryBuilder->leftJoin('pallet_return_stats', 'pallet_return_stats.pallet_return_id', '=', 'pallet_returns.id');
        $queryBuilder->leftJoin('currencies', 'currencies.id', '=', 'pallet_returns.currency_id');
        $queryBuilder->leftJoin('platforms', 'platforms.id', '=', 'pallet_returns.platform_id');
        $queryBuilder->leftJoin('fulfilment_customers', 'fulfilment_customers.id', '=', 'pallet_returns.fulfilment_customer_id');
        $queryBuilder->leftJoin('customers', 'customers.id', '=', 'fulfilment_customers.customer_id');
        $queryBuilder->leftJoin('users as picker_users', 'picker_users.id', '=', 'pallet_returns.picker_user_id');
        $queryBuilder->leftJoin('users as packer_users', 'packer_users.id', '=', 'pallet_returns.packer_user_id');

        $queryBuilder->where('pallet_returns.warehouse_id', $warehouse->id);

        if ($this->type) {
            $queryBuilder->where('pallet_returns.type', $this->type);
        }

        if ($this->restriction == 'all' || $this->restriction == 'new') {
            foreach ($this->getElementGroups($warehouse) as $key => $elementGroup) {
                $queryBuilder->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }
        }

        if ($this->restriction) {
            switch ($this->restriction) {
                case 'dispatched':
                    $queryBuilder->where('pallet_returns.state', PalletReturnStateEnum::DISPATCHED);
                    break;
                case 'confirmed':
                    $queryBuilder->where('pallet_returns.state', PalletReturnStateEnum::CONFIRMED);
                    break;
                case 'picking':
                    $queryBuilder->where('pallet_returns.state', PalletReturnStateEnum::PICKING);
                    break;
                case 'picked':
                    $queryBuilder->where('pallet_returns.state', PalletReturnStateEnum::PICKED);
                    break;
                case 'cancelled':
                    $queryBuilder->where('pallet_returns.state', PalletReturnStateEnum::CANCEL);
                    break;
                case 'new':
                    $queryBuilder->whereIn('pallet_returns.state', [PalletReturnStateEnum::CONFIRMED, PalletReturnStateEnum::SUBMITTED, PalletReturnStateEnum::IN_PROCESS]);
                    break;
                case 'handling':
                    $queryBuilder->whereIn(
                        'pallet_returns.state',
                        [
                            PalletReturnStateEnum::CONFIRMED,
                            PalletReturnStateEnum::PICKING,
                            PalletReturnStateEnum::PICKED
                        ]
                    );
                    break;
                default:
                    //
            }
        }

        $sortColumn = self::returnSortColumn($this->restriction);

        $queryBuilder->defaultSort('-'.($sortColumn === self::RETURN_ACTIVITY_AT ? 'activity_at' : Str::afterLast($sortColumn, '.')));

        return $queryBuilder
            ->select([
                'pallet_returns.id',
                'pallet_returns.state as state',
                'pallet_returns.slug',
                'pallet_returns.reference as reference',
                'customers.name as cust_name',
                'pallet_returns.customer_reference as customer_reference',
                'pallet_return_stats.number_pallets as number_pallets',
                'pallet_return_stats.number_services as number_services',
                'pallet_return_stats.number_physical_goods as number_physical_goods',
                'pallet_returns.date as date',
                'pallet_returns.dispatched_at as dispatched_at',
                'pallet_returns.type',
                'pallet_return_stats.number_stored_items as number_stored_items',
                'pallet_returns.total_amount as total_amount',
                'pallet_returns.confirmed_at as confirmed_at',
                'pallet_returns.picked_at as picked_at',
                'pallet_returns.picking_at as picking_at',
                'pallet_returns.cancel_at as cancel_at',
                'platforms.name as platform_name',
                'platforms.type as platform_type',
                'currencies.code as currency_code',
                'picker_users.contact_name as picker_name',
                'packer_users.contact_name as packer_name',
            ])
            ->selectSub(function ($subQuery) {
                $subQuery
                    ->from('picking_session_has_pallet_returns as pshr')
                    ->join('picking_sessions as ps', 'ps.id', '=', 'pshr.picking_session_id')
                    ->whereColumn('pshr.pallet_return_id', 'pallet_returns.id')
                    ->orderByDesc('ps.id')
                    ->limit(1)
                    ->select('ps.slug');
            }, 'picking_session_slug')
            ->addSelect(DB::raw(self::RETURN_ACTIVITY_AT.' as activity_at'))
            ->addSelect(DB::raw(IndexPalletReturns::FROM_ORDER_EMAIL))
            ->allowedSorts(['reference', 'customer_reference', 'number_pallets', 'date', 'state', 'picking_at', 'picked_at', 'confirmed_at', 'cancel_at', 'dispatched_at', 'activity_at', 'number_stored_items', 'platform_name', 'cust_name', 'picker_name', 'packer_name'])
            ->allowedFilters([$globalSearch, 'type'])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    private function resolveTypeFilterFromRequest(?string $prefix): ?string
    {
        $rawType = null;

        if ($prefix) {
            $rawType = request()->input($prefix . '_filter.type');
        }

        $rawType ??= request()->input('filter.type');

        if (!is_string($rawType) || $rawType === '') {
            return null;
        }

        return PalletReturnTypeEnum::tryFrom($rawType)?->value;
    }

    public function tableStructure(Warehouse $warehouse, ?array $modelOperations = null, $prefix = null, string $restriction = 'all'): Closure
    {
        return function (InertiaTable $table) use ($warehouse, $modelOperations, $prefix, $restriction) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            if ($restriction == 'all' || ($warehouse instanceof Fulfilment && $restriction == 'new')) {
                foreach ($this->getElementGroups($warehouse) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements']
                    );
                }
            }

            $table
                ->withModelOperations($modelOperations)
                ->withGlobalSearch()
                ->withEmptyState(
                    [
                        'title'       => __('No pallet returns found for this warehouse'),
                        'description' => __('This warehouse has not received any pallet returns yet'),
                        'count'       => $warehouse->stats->number_pallet_returns
                    ]
                )
                ->column(key: 'state', label: ['fal', 'fa-yin-yang'], type: 'icon');

            if ($this->type === PalletReturnTypeEnum::STORED_ITEM->value) {
                $table->column(key: 'platform_name', label: __('Platform'), canBeHidden: false, sortable: true, searchable: true);
            }

            $table->column(key: 'reference', label: __('Reference'), canBeHidden: false, sortable: true, searchable: true);

            if ($this->restriction) {
                switch ($this->restriction) {
                    case 'dispatched':
                        $table->column(key: 'dispatched_at', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
                        break;
                    case 'confirmed':
                        $table->column(key: 'confirmed_at', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
                        break;
                    case 'picking':
                        $table->column(key: 'picking_at', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
                        break;
                    case 'picked':
                        $table->column(key: 'picked_at', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
                        break;
                    case 'cancelled':
                        $table->column(key: 'cancel_at', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
                        break;
                    default:
                        $table->column(key: 'activity_at', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
                }
            }

            $table->column(key: 'cust_name', label: __('Customer'), canBeHidden: false, sortable: true, searchable: true);

            if ($this->type === PalletReturnTypeEnum::PALLET->value) {
                $table->column(key: 'number_pallets', label: __('Pallets'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
            } elseif ($this->type === PalletReturnTypeEnum::STORED_ITEM->value) {
                $table->column(key: 'number_stored_items', label: __('Stored items'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
            } else {
                $table
                    ->column(key: 'number_pallets', label: __('Pallets'), canBeHidden: false, sortable: true, searchable: true, align: 'right')
                    ->column(key: 'number_stored_items', label: __('Stored items'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
            }

            $table->column(key: 'customer_reference', label: __('Customer reference'), canBeHidden: false, sortable: true, searchable: true);

            if ($this->restriction === 'picking') {
                $table->column(key: 'picker_name', label: __('Picker'), canBeHidden: false, sortable: true, searchable: true);
            } elseif ($this->restriction === 'picked') {
                $table->column(key: 'picker_name', label: __('Picker'), canBeHidden: false, sortable: true, searchable: true);
                if ($this->type === PalletReturnTypeEnum::STORED_ITEM->value) {
                    $table->column(key: 'packer_name', label: __('Packer'), canBeHidden: false, sortable: true, searchable: true);
                }
            }
        };
    }

    public function jsonResponse(LengthAwarePaginator $returns): AnonymousResourceCollection
    {
        return PalletReturnsResource::collection($returns);
    }

    public function htmlResponse(LengthAwarePaginator $returns, ActionRequest $request): Response
    {
        /** @var Warehouse $warehouse */
        $warehouse = $request->route()->parameter('warehouse');

        $navigation = PalletReturnsTabsEnum::navigation();
        unset($navigation[PalletReturnsTabsEnum::UPLOADS->value]);


        $title = match ($this->type) {
            PalletReturnTypeEnum::PALLET->value => __('Fulfillment Pallet Returns'),
            PalletReturnTypeEnum::STORED_ITEM->value => __('Fulfillment DS Returns'),
            default => __('Returns'),
        };
        $afterTitle = null;


        $icon          = ['fal', 'fa-arrow-from-left'];
        $model         = __('Goods Out');
        $iconRight     = ['fal', 'fa-sign-out-alt'];
        $allSubNavigation = $this->getPalletReturnSubNavigation($warehouse, $request);
        $subNavigationType = array_slice($allSubNavigation, 0, 2);
        $subNavigationState = array_slice($allSubNavigation, 2);


        $actions = [];

        $todo = $this->restriction === 'confirmed';

        $pickingSessionRoute = [
            'name'       => 'grp.models.warehouse.fulfilment_picking_session.store',
            'parameters' => [
                'warehouse' => $warehouse->id
            ]
        ];



        return Inertia::render(
            'Org/Fulfilment/PalletReturns',
            [
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'       => __('pallet returns'),
                'pageHead'    => [
                    'title'         => $title,
                    'model'         => $model,
                    'afterTitle'    => $afterTitle,
                    'iconRight'     => $iconRight,
                    'icon'          => $icon,
                    'subNavigation' => $subNavigationType,
                    'subNavigation2' => $subNavigationState,
                    'actions'       => $actions
                ],
                'data'        => PalletReturnsResource::collection($returns),
                'todo'        => $todo,
                'picking_session_route' => $pickingSessionRoute,
                'batch_labels'          => $this->batchLabels($warehouse),

                'tabs' => [
                    'current'    => $this->tab,
                    'navigation' => $navigation
                ],

                PalletReturnsTabsEnum::RETURNS->value => $this->tab == PalletReturnsTabsEnum::RETURNS->value ?
                    fn () => PalletReturnsResource::collection($returns)
                    : Inertia::optional(fn () => PalletReturnsResource::collection($returns))

            ]
        )->table($this->tableStructure(warehouse: $warehouse, prefix: PalletReturnsTabsEnum::RETURNS->value, restriction: $this->restriction));

    }

    /**
     * HELP-5055. Parcel labels in batch for the DS returns waiting to go out; whole pallets keep their manual tracking.
     *
     * @return array{shippers: array<int, array{id: int, name: string}>, plan_route: array, store_route: array, pdf_route: array}|null
     */
    private function batchLabels(Warehouse $warehouse): ?array
    {
        if ($this->type !== PalletReturnTypeEnum::STORED_ITEM->value
            || !in_array($this->restriction, ['confirmed', 'picking', 'picked'], true)
            || !$this->canEdit) {
            return null;
        }

        $shippers = Shipper::query()
            ->where('organisation_id', $warehouse->organisation_id)
            ->where('status', true)
            ->whereNotNull('api_shipper')
            ->servingShopType(ShopTypeEnum::FULFILMENT)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Shipper $shipper) => ['id' => $shipper->id, 'name' => $shipper->name])
            ->all();

        if (!$shippers) {
            return null;
        }

        return [
            'shippers'    => $shippers,
            'plan_route'  => ['name' => 'grp.models.warehouse.pallet_returns.shipper_plan', 'parameters' => ['warehouse' => $warehouse->id]],
            'store_route' => ['name' => 'grp.models.warehouse.pallet_returns.shipments.store', 'parameters' => ['warehouse' => $warehouse->id]],
            'pdf_route'   => ['name' => 'grp.models.warehouse.pallet_returns.labels.pdf', 'parameters' => ['warehouse' => $warehouse->id]],
        ];
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        $headCrumb = function (array $routeParameters = []) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Returns'),
                        'icon'  => 'fal fa-bars'
                    ],
                ],
            ];
        };

        return match ($routeName) {
            'grp.org.warehouses.show.dispatching.pallet-returns.index',
            'grp.org.warehouses.show.dispatching.pallet-returns.confirmed.index',
            'grp.org.warehouses.show.dispatching.pallet-returns.picking.index',
            'grp.org.warehouses.show.dispatching.pallet-returns.dispatched.index',
            'grp.org.warehouses.show.dispatching.pallet-returns.cancelled.index',
            'grp.org.warehouses.show.dispatching.pallet-returns.picked.index' => array_merge(
                ShowWarehouse::make()->getBreadcrumbs(
                    $routeParameters
                ),
                $headCrumb(
                    [
                        'name'       => 'grp.org.warehouses.show.dispatching.pallet-returns.index',
                        'parameters' => Arr::only($routeParameters, ['organisation', 'warehouse'])
                    ]
                )
            ),

        };
    }
}
