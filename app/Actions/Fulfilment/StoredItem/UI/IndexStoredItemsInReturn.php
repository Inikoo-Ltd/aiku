<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 26 Jan 2024 18:40:36 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\StoredItem\UI;

use App\Actions\OrgAction;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Http\Resources\Fulfilment\PalletReturnItemsWithStoredItemsResource;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\InertiaTable\InertiaTable;
use Spatie\QueryBuilder\AllowedFilter;
use App\Services\QueryBuilder;
use Illuminate\Support\Facades\DB;

class IndexStoredItemsInReturn extends OrgAction
{
    public function handle(PalletReturn $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('stored_items.reference', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(StoredItem::class)
            ->leftJoin('pallet_return_items', function ($join) use ($parent) {
                $join->on('stored_items.id', '=', 'pallet_return_items.stored_item_id')
                    ->where('pallet_return_items.pallet_return_id', '=', $parent->id);
            })
            ->leftJoin('pallet_returns', function ($join) use ($parent) {
                $join->on('pallet_returns.id', '=', 'pallet_return_items.pallet_return_id')
                    ->where('pallet_returns.id', '=', $parent->id);
            })
            ->leftJoin('pallet_stored_items', function ($join) {
                $join->on('stored_items.id', '=', 'pallet_stored_items.stored_item_id');
            })
            ->leftJoin('pallets', function ($join) {
                $join->on('pallets.id', '=', 'pallet_stored_items.pallet_id');
            })
            ->where('stored_items.fulfilment_customer_id', $parent->fulfilment_customer_id);

        if ($parent->state === PalletReturnStateEnum::IN_PROCESS || self::canAddLinesAfterSubmit($parent)) {
            $queryBuilder->where('stored_items.total_quantity', '>', 0);
            $queryBuilder->where('stored_items.state', '!=', StoredItemStateEnum::DISCONTINUED->value);
        } else {
            $queryBuilder->where('pallet_returns.id', $parent->id);
        }

        $queryBuilder
            ->with([
                'palletStoredItems' => fn ($query) => PalletReturnItemsWithStoredItemsResource::constrainReturnablePalletStoredItems(
                    $query->with(PalletReturnItemsWithStoredItemsResource::PALLET_STORED_ITEM_RELATIONS),
                    $parent->state->value,
                    $parent->id
                ),
            ])
            ->defaultSort(...(self::canAddLinesAfterSubmit($parent) ? ['-total_quantity_ordered', 'stored_items.id'] : ['stored_items.id']))
            ->select([
                'stored_items.id',
                'stored_items.reference',
                'stored_items.slug',
                'stored_items.name',
                'stored_items.total_quantity',
                DB::raw("(
                    SELECT
                        warehouses.slug
                    FROM
                        fulfilment_warehouse
                    INNER JOIN
                        warehouses
                    ON
                        warehouses.id = fulfilment_warehouse.warehouse_id
                    WHERE
                        fulfilment_warehouse.fulfilment_id = stored_items.fulfilment_id
                    LIMIT 1
                ) AS warehouse_slug"),
                'pallet_returns.id as pallet_return_id',
                'pallet_returns.state as pallet_return_state',
                DB::raw("(
                    SELECT
                        COALESCE(SUM(quantity_ordered), 0)
                    FROM
                        pallet_return_items pri
                    WHERE
                        pri.stored_item_id = stored_items.id
                    AND
                        pri.pallet_return_id = {$parent->id}
                ) AS total_quantity_ordered"),
            ])
            ->groupBy([
                'stored_items.id',
                'stored_items.reference',
                'stored_items.slug',
                'stored_items.name',
                'stored_items.total_quantity',
                'pallet_returns.id'
            ]);

        return $queryBuilder->allowedSorts(['reference', 'code', 'price', 'name', 'state', 'total_quantity', 'total_quantity_ordered'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(PalletReturn $palletReturn, $request, $prefix = null, $modelOperations = []): Closure
    {
        return function (InertiaTable $table) use ($prefix, $modelOperations, $request, $palletReturn) {
            $currentRouteName = $request->route()?->getName();
            $isWarehouseDispatchingPalletReturnRoute = $currentRouteName === 'grp.org.warehouses.show.dispatching.pallet-return-with-stored-items.show';

            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix . 'Page');
            }

            $emptyStateData = [];

            $table->withGlobalSearch();

            $table->withEmptyState($emptyStateData)
                ->withModelOperations($modelOperations);

            $table->column(key: 'state', label: ['fal', 'fa-yin-yang'], type: 'icon');
            $table->column(key: 'reference', label: __('Reference'), canBeHidden: false, sortable: true, searchable: true);

            if (\in_array($palletReturn->state, [
                PalletReturnStateEnum::IN_PROCESS,
                PalletReturnStateEnum::CONFIRMED,
                PalletReturnStateEnum::SUBMITTED,
                PalletReturnStateEnum::CANCEL,
            ], true)) {
                $table->column(key: 'total_quantity', label: __('Current stock'), canBeHidden: false, sortable: true, searchable: true);
                $table->column(key: 'pallet_stored_items', label: __('Pallets [Location]'), canBeHidden: false, sortable: true, searchable: true);
                $table->column(key: 'total_quantity_ordered', label: __('Requested quantity'), canBeHidden: false, sortable: true, searchable: true);
            }

            if ($palletReturn->state === PalletReturnStateEnum::PICKING) {
                $table->column(key: 'pallet_stored_items', label: __('Pallets [Location]'), canBeHidden: false, sortable: true, searchable: true);
                $table->column(key: 'required', label: __('Required'), canBeHidden: false);
                $table->column(key: 'pickings', label: __('Pickings'), canBeHidden: false);
                if ($isWarehouseDispatchingPalletReturnRoute) {
                    $table->column(key: 'actions', label: __('To do actions'), canBeHidden: false);
                }
            }
            if (\in_array($palletReturn->state, [
                PalletReturnStateEnum::PICKED,
                PalletReturnStateEnum::DISPATCHED,
            ], true)) {
                $table->column(key: 'pallet_stored_items', label: __('Pallets [Location]'), canBeHidden: false, sortable: true, searchable: true);
                $table->column(key: 'pickings', label: __('Pickings'), canBeHidden: false, sortable: true, searchable: true);
                $table->column(key: 'required', label: __('Required'), canBeHidden: false);
                $table->column(key: 'picked', label: __('Picked'), canBeHidden: false);
            }

            if (self::canAddLinesAfterSubmit($palletReturn)) {
                $table->defaultSort('-total_quantity_ordered');
            } else {
                $table->defaultSort('reference');
            }
        };
    }

    /**
     * HELP-5053: until picking starts, staff and the customer can still add an SKO, so the
     * customer's whole stock is listed, with the SKOs already ordered first.
     */
    public static function canAddLinesAfterSubmit(PalletReturn $palletReturn): bool
    {
        return \in_array($palletReturn->state, [PalletReturnStateEnum::SUBMITTED, PalletReturnStateEnum::CONFIRMED], true);
    }
}
