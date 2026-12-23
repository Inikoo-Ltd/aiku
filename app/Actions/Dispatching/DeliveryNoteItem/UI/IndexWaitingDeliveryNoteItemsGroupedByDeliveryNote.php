<?php

/*
 * Author: Vika Aqordi
 * Created: Thu, 09 Apr 2026 10:51 Malaysia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNoteItem\UI;

use App\Actions\Dispatching\DeliveryNote\UI\WithDeliveryNotesChannel;
use App\Actions\Dispatching\DeliveryNote\UI\WithWaitingSinceSort;
use App\Actions\OrgAction;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Inventory\Warehouse;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;

class IndexWaitingDeliveryNoteItemsGroupedByDeliveryNote extends OrgAction
{
    use WithDeliveryNotesChannel;
    use WithWaitingSinceSort;

    public function handle(Warehouse $warehouse, string $waitingType, DeliveryNoteStateEnum $state, string $shopType = 'all', ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereWith('delivery_notes.reference', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $oppositeWaitingColumn = $waitingType == 'warehouse' ? 'has_waiting_crm' : 'has_waiting_warehouse';

        $query = QueryBuilder::for(DeliveryNote::class);
        $query->leftJoin('shops', 'delivery_notes.shop_id', '=', 'shops.id');
        $query->leftJoin('organisations', 'delivery_notes.organisation_id', '=', 'organisations.id');
        $query->leftJoin('delivery_note_order', 'delivery_note_order.delivery_note_id', '=', 'delivery_notes.id');
        $query->leftJoin('orders', 'orders.id', '=', 'delivery_note_order.order_id');

        $query->where('delivery_notes.warehouse_id', $warehouse->id)
            ->whereHas('deliveryNoteItems', function ($q) use ($waitingType) {
                if ($waitingType == 'warehouse') {
                    $q->where('delivery_note_items.has_waiting_warehouse', true)
                        ->whereNull('delivery_note_items.waiting_production_at');
                } else {
                    $q->where('delivery_note_items.has_waiting_crm', true);
                }
            });

        $query->where('delivery_notes.state', $state);

        $this->whereDeliveryNotesChannel($query, $shopType);

        $query->orderByRaw('delivery_note_is_premium_dispatch DESC NULLS LAST');
        $query->orderByRaw('waiting_warehouse_released_at ASC NULLS LAST');

        $waitingSinceSort = $this->waitingSinceSort('waiting_since', 'delivery_note_id');

        return $query->defaultSort($waitingSinceSort)
            ->distinct()
            ->select([
                'delivery_notes.id as delivery_note_id',
                'delivery_notes.slug as delivery_note_slug',
                'delivery_notes.reference as delivery_note_reference',
                'delivery_notes.state as delivery_note_state',
                'delivery_notes.customer_notes as delivery_note_customer_notes',
                'delivery_notes.public_notes as delivery_note_public_notes',
                'delivery_notes.private_warehouse_note as delivery_note_private_warehouse_note',
                'delivery_notes.shipping_notes as delivery_note_shipping_notes',
                'delivery_notes.is_premium_dispatch as delivery_note_is_premium_dispatch',
                'delivery_notes.has_extra_packing as delivery_note_has_extra_packing',
                'orders.id as order_id',
                'orders.slug as order_slug',
                'orders.reference as order_reference',
                'shops.slug as shop_slug',
                'shops.type as shop_type',
                'shops.engine as shop_engine',
                'organisations.slug as organisation_slug',
            ])
            ->selectRaw(DeliveryNote::WAITING_SINCE_SQL.' as waiting_since')
            ->selectRaw('(SELECT min(dni_rel.waiting_warehouse_released_at) FROM delivery_note_items dni_rel WHERE dni_rel.delivery_note_id = delivery_notes.id AND dni_rel.has_waiting_warehouse = true AND dni_rel.waiting_production_at IS NULL) as waiting_warehouse_released_at')
            ->selectRaw("(SELECT count(*) FROM delivery_note_items dni_opp WHERE dni_opp.delivery_note_id = delivery_notes.id AND dni_opp.$oppositeWaitingColumn = true) as opposite_waiting_count")
            ->allowedSorts(['delivery_note_reference', $waitingSinceSort])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    public function tableStructure(?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $emptyStateData = [
                'icons'  => ['fal', 'fa-hourglass-start'],
                'title'  => __('No waiting items found'),
                'count'  => 0,
            ];

            $table->withEmptyState($emptyStateData)->defaultSort('waiting_since');

            $table->column(key: 'waiting_since', label: __('Waiting since'), canBeHidden: false, sortable: true);
            $table->column(key: 'delivery_note_reference', label: __('Delivery Note'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'items', label: __('Items'), canBeHidden: false);
        };
    }
}
