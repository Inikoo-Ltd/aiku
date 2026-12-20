<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 31-12-2024, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2024
 *
*/

namespace App\Actions\Inventory\OrgStockMovement\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementClassEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementFlowEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Enums\Inventory\OrgStock\OrgStockValuationMethodEnum;
use App\Http\Resources\Inventory\OrgStockMovementsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Dispatching\DeliveryNote;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Production\JobOrder;
use App\Models\Inventory\Location;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockMovement;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexOrgStockMovements extends OrgAction
{
    use WithInventoryAuthorisation;

    private string $bucket;
    private Organisation|OrgStock|Location $parent;

    public function asController(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($organisation);
    }

    protected function getElementGroups(Organisation $organisation): array
    {
        return [
            'state' => [
                'label'    => __('State'),
                'elements' => array_merge_recursive(
                    OrgStockMovementFlowEnum::labels(),
                    OrgStockMovementFlowEnum::count($organisation)
                ),

                'engine' => function ($query, $elements) {
                    $query->whereIn('org_stock_movements.flow', $elements);
                }
            ],
        ];
    }

    public function handle(Organisation|OrgStock|Location $parent, $prefix = null, $bucket = null, OrgStockMovementTypeEnum|null $type = null, ?Warehouse $onlyWarehouse = null): LengthAwarePaginator
    {
        $this->parent = $parent;

        if ($bucket) {
            $this->bucket = $bucket;
        }

        if ($parent instanceof OrgStock || $parent instanceof Location) {
            $organisation = $parent->organisation;
        } else {
            $organisation = $parent;
        }

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('org_stocks.name', $value);
            });
        });
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }
        $queryBuilder = QueryBuilder::for(OrgStockMovement::class);

        foreach ($this->getElementGroups($organisation) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix
            );
        }

        if ($parent instanceof OrgStock) {
            $queryBuilder->where('org_stock_movements.org_stock_id', $parent->id);

            $queryBuilder->when(
                $type,
                function ($q) use ($type) {
                    $q->where('org_stock_movements.type', $type);
                },
                function ($q) {
                    $q->whereNot('org_stock_movements.class', OrgStockMovementClassEnum::GARBAGE);
                }
            );
        } elseif ($parent instanceof Location) {
            $queryBuilder->where('org_stock_movements.location_id', $parent->id);
        } else {
            $queryBuilder->where('org_stock_movements.organisation_id', $organisation->id);
        }

        if ($onlyWarehouse) {
            $queryBuilder->where('org_stock_movements.warehouse_id', $onlyWarehouse->id);
        }

        $queryBuilder
            ->leftJoin('return_delivery_notes as rdn', function ($join) {
                $join->on('rdn.id', 'org_stock_movements.parent_id')
                    ->where('org_stock_movements.parent_type', class_basename(ReturnDeliveryNote::class));
            })
            ->leftJoin('delivery_notes as dn', function ($join) {
                $join->on('dn.id', 'org_stock_movements.parent_id')
                    ->where('org_stock_movements.parent_type', class_basename(DeliveryNote::class));
            })
            ->leftJoin('stock_deliveries as sd', function ($join) {
                $join->on('sd.id', 'org_stock_movements.parent_id')
                    ->where('org_stock_movements.parent_type', class_basename(StockDelivery::class));
            })
            ->leftJoin('job_orders as jo', function ($join) {
                $join->on('jo.id', 'org_stock_movements.parent_id')
                    ->where('org_stock_movements.parent_type', class_basename(JobOrder::class));
            });


        return $queryBuilder
            ->defaultSort('-org_stock_movements.date')
            ->select([
                'org_stock_movements.id',
                'org_stock_movements.date',
                'org_stock_movements.flow',
                'org_stock_movements.type',
                'org_stock_movements.class',
                'org_stock_movements.quantity',
                'org_stock_movements.audited_quantity',
                'org_stock_movements.org_amount',
                'org_stock_movements.grp_amount',
                'org_stock_movements.operation_type',
                'org_stock_movements.operation_id',
                'org_stock_movements.running_quantity',
                'org_stock_movements.running_quantity_org_stock',
                DB::raw('org_stock_movements.'.OrgStockValuationMethodEnum::official()->runningValueColumn().' as running_value'),
                'organisations.name as organisation_name',
                'organisations.slug as organisation_slug',
                'warehouses.slug as warehouse_slug',
                'warehouses.name as warehouse_name',
                'locations.slug as location_slug',
                'locations.code as location_code',
                'org_stocks.slug as org_stock_slug',
                'org_stocks.name as org_stock_name',
                'org_stocks.packed_in',
                'org_stock_movements.user_id',
                'org_stock_movements.is_migration_point',
                'org_stock_movements.reason',
                'org_stock_movements.note',
                'org_stock_movements.data',
                'org_stock_movements.parent_type',
                DB::raw('COALESCE(dn.reference, rdn.reference, sd.reference, jo.reference) as parent_reference'),
            ])
            ->selectRaw("'{$organisation->currency->code}'  as currency_code")
            ->leftJoin('organisations', 'org_stock_movements.organisation_id', 'organisations.id')
            ->leftJoin('warehouses', 'warehouses.id', 'org_stock_movements.warehouse_id')
            ->leftJoin('locations', 'locations.id', 'org_stock_movements.location_id')
            ->leftJoin('org_stocks', 'org_stocks.id', 'org_stock_movements.org_stock_id')
            ->with('user')
            ->allowedSorts(['date', 'flow', 'type', 'class', 'quantity', 'org_amount', 'grp_amount', 'org_stock_name', 'organisation_name', 'user', 'reason'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(Organisation|OrgStock|Location $parent, $prefix = null): Closure
    {
        if ($parent instanceof OrgStock || $parent instanceof Location) {
            $organisation = $parent->organisation;
        } else {
            $organisation = $parent;
        }

        return function (InertiaTable $table) use ($parent, $organisation, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            foreach ($this->getElementGroups($organisation) as $key => $elementGroup) {
                $table->elementGroup(
                    key: $key,
                    label: $elementGroup['label'],
                    elements: $elementGroup['elements']
                );
            }

            $table
                ->withGlobalSearch()
                ->column(key: 'date', label: __('Date'), sortable: true, type: 'date_hms')
                ->column(key: 'user', label: __('User'), sortable: true);

            if (!($parent instanceof OrgStock)) {
                $table->column(key: 'org_stock_name', label: __('Stock'), sortable: true);
            }

            $table
                ->column(key: 'type', label: __('Type'), sortable: true);

            $table
                ->column(key: 'reason', label: __('Reason'), align: 'left', searchable: true, sortable: true);

            if (!($parent instanceof Location)) {
                $table->column(key: 'location_code', label: __('Location'));
            }

            $table->column(key: 'quantity', label: __('Delta'), align: 'right');

            if (!($parent instanceof Location)) {
                $table->column(key: 'running_quantity_org_stock', label: __('Running Quantity'), align: 'right');
                $table->column(key: 'running_value', label: __('Running Value').' ('.OrgStockValuationMethodEnum::official()->label().')', tooltip: __('Total stock value right after this movement.').' '.OrgStockValuationMethodEnum::official()->legend(), tooltipIcon: true, align: 'right', type: 'currency');
            } else {
                $table->column(key: 'running_quantity_location', label: __('Running Quantity'), align: 'right');
            }

        };
    }

    public function jsonResponse(LengthAwarePaginator $orgStockMovements): AnonymousResourceCollection
    {
        return OrgStockMovementsResource::collection($orgStockMovements);
    }
}
