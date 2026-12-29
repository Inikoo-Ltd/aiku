<?php

/*
 * Author: Vika Aqordi
 * Created: Thu, 09 Apr 2026 10:51 Malaysia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNoteItem\UI;

use App\Actions\Dispatching\DeliveryNoteItem\UI\Traits\WithDeliveryNoteItemUI;
use App\Actions\Dispatching\DeliveryNote\UI\WithDeliveryNotesChannel;
use App\Actions\Dispatching\DeliveryNote\UI\WithWaitingSinceSort;
use App\Actions\OrgAction;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Inventory\Warehouse;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class IndexWaitingDeliveryNoteItemsItemized extends OrgAction
{
    use WithDeliveryNotesChannel;
    use WithDeliveryNoteItemUI;
    use WithWaitingSinceSort;

    public function handle(Warehouse $warehouse, string $waitingType, DeliveryNoteStateEnum $state, string $shopType = 'all', ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = $this->getGlobalSearchFilter();

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $trolleysInUseCondition = 't.id IN (SELECT dnt.trolley_id FROM delivery_note_has_trolleys dnt WHERE dnt.delivery_note_id = delivery_notes.id)'
            .' OR t.picking_session_id IN (SELECT pshdn.picking_session_id FROM picking_session_has_delivery_notes pshdn WHERE pshdn.delivery_note_id = delivery_notes.id)';

        $oppositeWaitingColumn = $waitingType == 'crm' ? 'has_waiting_warehouse' : 'has_waiting_crm';

        $query = QueryBuilder::for(DeliveryNoteItem::class);

        $query->join('delivery_notes', 'delivery_note_items.delivery_note_id', '=', 'delivery_notes.id');
        $this->applyDeliveryNoteItemBaseJoins($query);
        $this->applyDeliveryNoteItemPickingJoins($query);

        $query->leftJoin('shops', 'shops.id', '=', 'delivery_notes.shop_id')
            ->where('delivery_notes.warehouse_id', $warehouse->id);

        if ($waitingType == 'warehouse') {
            $query->where('delivery_note_items.has_waiting_warehouse', true)
                ->whereNull('delivery_note_items.waiting_production_at');
        } elseif ($waitingType == 'production') {
            $query->where('delivery_note_items.has_waiting_warehouse', true)
                ->whereNotNull('delivery_note_items.waiting_production_at');
        } else {
            $query->where('delivery_note_items.has_waiting_crm', true);
        }

        if ($waitingType == 'production') {
            $query->whereIn('delivery_notes.state', [DeliveryNoteStateEnum::HANDLING_BLOCKED, DeliveryNoteStateEnum::HANDLING]);
        } else {
            $query->where('delivery_notes.state', $state);
        }


        $this->whereDeliveryNotesChannel($query, $shopType);

        $query->where('delivery_note_items.quantity_required', '>', 0);

        $query->orderByRaw('delivery_notes.is_premium_dispatch DESC NULLS LAST');
        $query->orderByRaw('delivery_note_items.waiting_warehouse_released_at ASC NULLS LAST');

        return $query->defaultSort('locations.sort_code', 'org_stocks.code')
            ->select(array_merge(
                $this->getDeliveryNoteItemBaseSelect(),
                $this->getDeliveryNoteItemPickingSelect(),
                [
                    'delivery_note_items.notes',
                    'delivery_note_items.waiting_warehouse_released_at',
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
                    'delivery_notes.shop_type',
                    'shops.name as shop_name',
                    'shops.code as shop_code',
                    'shops.slug as shop_slug',
                ]
            ))
            ->selectRaw(DeliveryNote::WAITING_SINCE_SQL.' as waiting_since')
            ->selectRaw("(SELECT string_agg(t.name, ', ' ORDER BY t.name) FROM trolleys t WHERE ($trolleysInUseCondition)) as trolley_names")
            ->selectRaw("(SELECT json_agg(json_build_object('id', t.id, 'name', t.name, 'is_picking_session_trolley', t.picking_session_id IS NOT NULL) ORDER BY t.name) FROM trolleys t WHERE ($trolleysInUseCondition)) as trolleys_data")
            ->selectRaw('(SELECT string_agg(pb.code, \', \' ORDER BY pb.code) FROM picked_bay_has_delivery_notes pbdn JOIN picked_bays pb ON pb.id = pbdn.picked_bay_id WHERE pbdn.delivery_note_id = delivery_notes.id) as picked_bay_codes')
            ->selectRaw("(SELECT count(*) FROM delivery_note_items dni_opp WHERE dni_opp.delivery_note_id = delivery_notes.id AND dni_opp.$oppositeWaitingColumn = true) as opposite_waiting_count")
            ->allowedSorts(['org_stock_name', 'org_stock_code', 'picking_position', $this->waitingSinceSort(DeliveryNote::WAITING_SINCE_SQL, 'delivery_note_items.id')])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    public function tableStructure(?string $prefix = null, bool $readOnly = false): Closure
    {
        return function (InertiaTable $table) use ($prefix, $readOnly) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $emptyStateData = [
                'icons'  => ['fal', 'fa-hourglass-start'],
                'title'  => __('No waiting items found'),
                'count'  => 0,
            ];

            $table->withEmptyState($emptyStateData)->defaultSort('picking_position');

            $table->column(key: 'delivery_note_reference', label: __('Delivery Note'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'waiting_since', label: __('Waiting'), canBeHidden: false, sortable: true);
            $table->column(key: 'org_stock_code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'pickings', label: __('Pickings'), canBeHidden: false);
            if (!$readOnly) {
                $table->column(key: 'picking_position', label: __('Actions'), canBeHidden: false, sortable: true);
            }
        };
    }
}
