<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 08 Apr 2026 00:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Dispatching;

use App\Actions\Dispatching\PartnerStaging\PartnerBayPickingOrder;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Http\Resources\Inventory\LocationOrgStocksForPickingActionsResource;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Dispatching\Picking;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property mixed $id
 * @property mixed $state
 * @property mixed $delivery_note_id
 * @property mixed $delivery_note_slug
 * @property mixed $delivery_note_reference
 * @property mixed $delivery_note_state
 * @property mixed $delivery_note_customer_notes
 * @property mixed $delivery_note_public_notes
 * @property mixed $delivery_note_private_warehouse_note
 * @property mixed $delivery_note_shipping_notes
 * @property mixed $delivery_note_is_premium_dispatch
 * @property mixed $delivery_note_has_extra_packing
 * @property mixed $shop_type
 * @property mixed $org_stock_id
 * @property mixed $org_stock_code
 * @property mixed $org_stock_name
 * @property mixed $org_stock_slug
 * @property mixed $packed_in
 * @property mixed $quantity_required
 * @property mixed $quantity_picked
 * @property mixed $quantity_not_picked
 * @property mixed $quantity_packed
 * @property mixed $quantity_dispatched
 * @property mixed $quantity_waiting_warehouse
 * @property mixed $quantity_waiting_crm
 * @property mixed $is_handled
 * @property mixed $batch_code
 * @property mixed $expiry_date
 * @property mixed $picking_position
 * @property mixed $warehouse_area_code
 * @property mixed $warehouse_area_picking_position
 * @property mixed $shop_name
 * @property mixed $shop_code
 * @property mixed $notes
 * @property mixed $trolley_names
 * @property mixed $trolleys_data
 * @property mixed $picked_bay_codes
 * @property mixed $opposite_waiting_count
 */
class WaitingDNItemsTabsItemizedResource extends JsonResource
{
    private ?DeliveryNoteItem $preloadedDeliveryNoteItem = null;

    public static function collection($resource)
    {
        $collection = parent::collection($resource);
        $rows       = $collection->collection;

        if ($rows->isNotEmpty()) {
            $deliveryNoteItems = DeliveryNoteItem::with(['pickings', 'packings'])->whereIn('id', $rows->pluck('id'))->get()->keyBy('id');

            $rows->each(function (self $row) use ($deliveryNoteItems): void {
                $row->preloadedDeliveryNoteItem = $deliveryNoteItems->get($row->id);
            });
        }

        return $collection;
    }

    public function toArray($request): array
    {
        $packedIn = $this->packed_in ?? 1;

        $quantityToPick = max(0, $this->quantity_required - $this->quantity_picked - ($this->quantity_not_picked ?? 0) - ($this->quantity_waiting_warehouse ?? 0) - ($this->quantity_waiting_crm ?? 0));

        $pickingLocations = DB::table('location_org_stocks')
            ->leftJoin('locations', 'location_org_stocks.location_id', '=', 'locations.id')
            ->where('org_stock_id', $this->org_stock_id)
            ->whereRaw('location_org_stocks.warehouse_id = (SELECT delivery_notes.warehouse_id FROM delivery_notes JOIN delivery_note_items ON delivery_note_items.delivery_note_id = delivery_notes.id WHERE delivery_note_items.id = ?)', [$this->id])
            ->select([
                'location_org_stocks.id',
                'location_org_stocks.quantity',
                'location_org_stocks.type',
                'locations.id as location_id',
                'locations.code as location_code',
                'locations.slug as location_slug',
            ])
            ->selectRaw('\''.$packedIn.'\' as org_stock_packed_in')
            ->selectRaw(
                '(
        SELECT concat(sum(quantity),\';\') FROM pickings
        WHERE pickings.location_id = location_org_stocks.location_id
        AND pickings.org_stock_id = location_org_stocks.org_stock_id
        AND pickings.type = ? AND pickings.delivery_note_item_id = ?
    ) as pickings_data',
                ['pick', $this->id]
            )
            ->orderByRaw(PartnerBayPickingOrder::sql((string) (int) $this->id))
            ->orderByRaw(
                $this->shop_type == ShopTypeEnum::B2B->value
                    ? 'location_org_stocks.default_wholesale_picking_location::int desc'
                    : 'location_org_stocks.default_dropshipping_picking_location::int desc'
            )
            ->orderBy('picking_priority')
            ->get();

        $pickings = $this->preloadedDeliveryNoteItem ? $this->preloadedDeliveryNoteItem->pickings : Picking::where('delivery_note_item_id', $this->id)->get();

        $warehouseArea = '';
        if ($this->warehouse_area_picking_position) {
            $warehouseArea = __('Sort:').': '.$this->warehouse_area_picking_position.' ';
        }
        if ($this->warehouse_area_code) {
            $warehouseArea .= __('Area').': '.$this->warehouse_area_code;
        }
        if ($warehouseArea === '') {
            $warehouseArea = __('No Area');
        }

        $packedInMessage = '';
        if ($packedIn == 1) {
            $packedInMessage = '('.__('Individually packed').')';
        } elseif ($packedIn > 1) {
            $packedInMessage = '('.__('Pack of').": $packedIn".')';
        }

        $quantityToPickFractional = riseDivisor(divideWithRemainder(findSmallestFactors($quantityToPick)), $packedIn);

        $waitingWarehouseFractionalDS = riseDivisor(divideWithRemainder(findSmallestFactors($this->quantity_waiting_warehouse ?? 0)), $packedIn);

        $waitingCrmFractionalDS = riseDivisor(divideWithRemainder(findSmallestFactors($this->quantity_waiting_crm ?? 0)), $packedIn);


        $deliveryNoteItem = $this->preloadedDeliveryNoteItem ?? DeliveryNoteItem::find($this->id);

        return [
            'id'                         => $this->id,
            'state'                      => $this->state,
            'state_icon'                 => $this->state->stateIcon()[$this->state->value],
            'delivery_note_id'           => $this->delivery_note_id,
            'delivery_note_slug'         => $this->delivery_note_slug,
            'delivery_note_reference'    => $this->delivery_note_reference,
            'waiting_since'              => $this->waiting_since ? Carbon::parse($this->waiting_since)->toIso8601String() : null,
            'delivery_note_state'        => $this->delivery_note_state,
            'opposite_waiting_count'     => (int) $this->opposite_waiting_count,
            'trolley_names'   => $this->trolley_names,
            'trolleys'        => json_decode($this->trolleys_data ?? '[]', true) ?? [],
            'picked_bay_codes' => $this->picked_bay_codes,

            'delivery_note_customer_notes' => $this->delivery_note_customer_notes,
            'delivery_note_public_notes'   => $this->delivery_note_public_notes,
            'delivery_note_private_warehouse_note' => $this->delivery_note_private_warehouse_note,
            'delivery_note_shipping_notes' => $this->delivery_note_shipping_notes,
            'notes'                        => $this->notes,
            'is_waiting_production'        => $this->waiting_production_at !== null,
            'is_made_in_house'             => (bool) $this->is_made_in_house,

            'delivery_note_is_premium_dispatch' => $this->delivery_note_is_premium_dispatch,
            'delivery_note_has_extra_packing'   => $this->delivery_note_has_extra_packing,
            'delivery_note_shop_type'           => $this->shop_type,

            'shop_name' => $this->shop_name,
            'shop_code' => $this->shop_code,
            'shop_slug' => $this->shop_slug,

            'org_stock_id'              => $this->org_stock_id,
            'org_stock_code'            => $this->org_stock_code,
            'org_stock_name'            => $this->org_stock_name,
            'org_stock_slug'            => $this->org_stock_slug,
            'org_stock_image_thumbnail' => null, // Using ajax call anyway

            'packed_in'         => $packedIn,
            'packed_in_message' => $packedInMessage,

            'quantity_required'           => $this->quantity_required,
            'quantity_to_pick'            => $quantityToPick,
            'quantity_to_pick_fractional' => $quantityToPickFractional,
            'quantity_picked'             => $this->quantity_picked,
            'quantity_not_picked'         => $this->quantity_not_picked,
            'quantity_waiting_warehouse'  => $this->quantity_waiting_warehouse,
            'quantity_waiting_warehouse_fractional_ds' => $waitingWarehouseFractionalDS,
            'quantity_waiting_crm'        => $this->quantity_waiting_crm,
            'quantity_waiting_crm_fractional_ds' => $waitingCrmFractionalDS,

            'is_handled'       => $this->is_handled,
            'picking_position' => $this->picking_position,
            'warehouse_area'   => $warehouseArea,
            'locations'        => $pickingLocations->isNotEmpty() ? LocationOrgStocksForPickingActionsResource::collectionForPicking($pickingLocations, $deliveryNoteItem?->organisation_id) : [],
            'pickings'         => PickingResource::collection($pickings),
            'packings'         => $deliveryNoteItem?->packings ? PackingsResource::collection($deliveryNoteItem->packings) : [],

            'upsert_picking_route' => [
                'name'       => 'grp.models.delivery_note_item.picking.upsert_from_waiting_warehouse',
                'parameters' => ['deliveryNoteItem' => $this->id],
                'method'     => 'post',
            ],
            'picking_all_route'    => [
                'name'       => 'grp.models.delivery_note_item.picking_all_from_waiting_warehouse.store',
                'parameters' => ['deliveryNoteItem' => $this->id],
                'method'     => 'post',
            ],
        ];
    }
}
