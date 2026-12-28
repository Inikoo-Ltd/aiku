<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 06 Jun 2025 14:00:22 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Dispatching;

use App\Actions\Dispatching\PartnerStaging\PartnerBayPickingOrder;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Http\Resources\Inventory\LocationOrgStocksForPickingActionsResource;
use App\Models\Dispatching\DeliveryNoteItem;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\DB;

/**
 * @property mixed $org_stock_id
 * @property mixed $id
 * @property mixed $state
 * @property mixed $quantity_required
 * @property mixed $quantity_picked
 * @property mixed $org_stock_code
 * @property mixed $org_stock_name
 * @property mixed $barcode
 * @property mixed $is_handled
 * @property mixed $is_dirty
 * @property mixed $quantity_packed
 * @property mixed $quantity_not_picked
 * @property mixed $quantity_waiting_warehouse
 * @property mixed $quantity_waiting_crm
 * @property mixed $notes
 * @property mixed $quantity_dispatched
 * @property mixed $org_stock_slug
 * @property mixed $packed_in
 * @property mixed $delivery_note_reference
 * @property mixed $delivery_note_slug
 * @property mixed $delivery_note_id
 * @property mixed $delivery_note_state
 * @property mixed $picking_position
 * @property mixed $warehouse_area_code
 * @property mixed $warehouse_area_picking_position
 * @property mixed $delivery_note_customer_notes
 * @property mixed $delivery_note_public_notes
 * @property mixed $delivery_note_private_warehouse_note
 * @property mixed $delivery_note_shipping_notes
 * @property mixed $delivery_note_is_premium_dispatch
 * @property mixed $delivery_note_has_extra_packing
 * @property mixed $batch_code
 * @property mixed $expiry_date
 * @property mixed $transaction_id
 * @property mixed $indivisible_set
 */
class PickingSessionDeliveryNoteItemsStateHandlingResource extends JsonResource
{
    use WithOrderedAsset;

    private const array RELATIONS = [
        'organisation',
        'packings.packer',
        'pickings.picker',
        'pickings.location',
        'pickings.batchCode',
        'pickings.orgStock.mainBatchCode',
    ];

    public static function collection($resource)
    {
        $items = $resource instanceof AbstractPaginator ? $resource->getCollection() : collect($resource);

        EloquentCollection::make($items->whereInstanceOf(DeliveryNoteItem::class)->all())->loadMissing(self::RELATIONS);

        return parent::collection($resource);
    }

    public function toArray($request): array
    {
        $packedIn = $this->packed_in;
        if ($packedIn == null) {
            $packedIn = 1;
        }

        $requiredFactionalData = riseDivisor(
            divideWithRemainder(
                findSmallestFactors($this->quantity_required)
            ),
            $this->packed_in
        );


        /** @var DeliveryNoteItem $deliveryNoteItem */
        $deliveryNoteItem = $this->resource->loadMissing(self::RELATIONS);
        $fullWarning      = [
            'disabled' => false,
            'message'  => ''
        ];
        if ($this->quantity_picked == $this->quantity_required) {
            $fullWarning = [
                'disabled' => true,
                'message'  => __('The required quantity has already been fully picked.')
            ];
        }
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
            ->selectRaw('\''.$this->packed_in.'\' as org_stock_packed_in')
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
            ->orderBy('picking_priority')->get();


        $quantityRemaining = max(0, $this->quantity_required - $this->quantity_picked);
        $quantityToPick    = max(0, $quantityRemaining - $this->quantity_not_picked - $this->quantity_waiting_warehouse - $this->quantity_waiting_crm);


        $isPicked = $quantityRemaining == 0;
        $isPacked = $isPicked && $this->quantity_packed == $this->quantity_picked;


        $pickings = $deliveryNoteItem->pickings;


        $warehouseArea = '';
        if ($this->warehouse_area_picking_position) {
            $warehouseArea = __('Sort:').': '.$this->warehouse_area_picking_position.' ';
        }

        if ($this->warehouse_area_code) {
            $warehouseArea .= __('Area').': '.$this->warehouse_area_code;
        }
        if ($warehouseArea == '') {
            $warehouseArea = __('No Area');
        }

        $packedInMessage = '';
        if ($packedIn == 1) {
            $packedInMessage = '('.__('Individually packed').')';
        } elseif ($packedIn > 1) {
            $packedInMessage = '('.__('Pack of').": $packedIn".")";
        }

        $quantityToPickFractional   = riseDivisor(divideWithRemainder(findSmallestFactors($quantityToPick)), $this->packed_in);
        $quantityToPickFractionalDS = $quantityToPickFractional;


        $waitingWarehouseFractionalDS = riseDivisor(divideWithRemainder(findSmallestFactors($this->quantity_waiting_warehouse ?? 0)), $packedIn);

        $waitingCrmFractionalDS = riseDivisor(divideWithRemainder(findSmallestFactors($this->quantity_waiting_crm ?? 0)), $packedIn);

        return [
            'id'                                => $this->id,
            'is_picked'                         => $isPicked,
            'state'                             => $this->state,
            'state_icon'                        => $this->state->stateIcon()[$this->state->value],
            'quantity_required'                 => $this->quantity_required,
            'quantity_to_pick'                  => $quantityToPick,
            'quantity_to_pick_fractional'       => $quantityToPickFractional,
            'quantity_to_pick_fractional_ds'    => $quantityToPickFractionalDS,
            'quantity_picked'                   => $this->quantity_picked,
            'quantity_not_picked'               => $this->quantity_not_picked,
            'quantity_packed'                   => $this->quantity_packed,
            'quantity_dispatched'               => $this->quantity_dispatched,
            'quantity_waiting_warehouse'                => $this->quantity_waiting_warehouse,
            'quantity_waiting_warehouse_fractional_ds'  => $waitingWarehouseFractionalDS,
            'quantity_waiting_crm'                      => $this->quantity_waiting_crm,
            'quantity_waiting_crm_fractional_ds'        => $waitingCrmFractionalDS,
            'notes'                                     => $this->notes,
            'org_stock_id'                      => $this->org_stock_id,
            'org_stock_code'                    => $this->org_stock_code,
            'org_stock_slug'                    => $this->org_stock_slug,
            'org_stock_name'                    => $this->org_stock_name,
            'replacement_reason_label'          => $this->replacement_reason?->label(),
            'barcode'                           => $this->barcode,
            'locations'                         => $pickingLocations->isNotEmpty() ? LocationOrgStocksForPickingActionsResource::collectionForPicking($pickingLocations, $deliveryNoteItem?->organisation_id) : [],
            'pickings'                          => PickingResource::collection($pickings),
            'packings'                          => $deliveryNoteItem->packings ? PackingsResource::collection($deliveryNoteItem->packings) : [],
            'warning'                           => $fullWarning,
            'is_handled'                        => $this->is_handled,
            'is_dirty'                          => $this->is_dirty,
            'indivisible_set'                   => $this->getOrderedAssetIndivisibleSet(),
            'delivery_note_reference'           => $this->delivery_note_reference,
            'delivery_note_slug'                => $this->delivery_note_slug,
            'delivery_note_id'                  => $this->delivery_note_id,
            'delivery_note_state'               => $this->delivery_note_state,
            'delivery_note_has_waiting_items'   => (bool)$this->delivery_note_has_waiting_items,
            'delivery_note_customer_notes'      => $this->delivery_note_customer_notes,
            'delivery_note_public_notes'        => $this->delivery_note_public_notes,
            'delivery_note_private_warehouse_note'      => $this->delivery_note_private_warehouse_note,
            'delivery_note_shipping_notes'      => $this->delivery_note_shipping_notes,
            'delivery_note_is_premium_dispatch' => $this->delivery_note_is_premium_dispatch,
            'delivery_note_has_extra_packing'   => $this->delivery_note_has_extra_packing,
            'is_packed'                         => $isPacked,
            'quantity_required_fractional'      => $requiredFactionalData,
            'batch_code'                        => $this->batch_code,
            'expiry_date'                       => $this->expiry_date,
            'delivery_note_shop_type'           => $this->shop_type,

            'warehouse_area'    => $warehouseArea,
            'packed_in_message' => $packedInMessage,

            'upsert_picking_route' => [
                'name'       => 'grp.models.delivery_note_item.picking.upsert',
                'parameters' => [
                    'deliveryNoteItem' => $this->id
                ],
                'method'     => 'post'
            ],

            'picking_route'      => [
                'name'       => 'grp.models.delivery_note_item.picking.store',
                'parameters' => [
                    'deliveryNoteItem' => $this->id
                ],
                'method'     => 'post'
            ],
            'picking_all_route'  => [
                'name'       => 'grp.models.delivery_note_item.picking_all.store',
                'parameters' => [
                    'deliveryNoteItem' => $this->id
                ],
                'method'     => 'post'
            ],
            'not_picking_route'  => [
                'name'       => 'grp.models.delivery_note_item.not_picking.store',
                'parameters' => [
                    'deliveryNoteItem' => $this->id
                ],
                'method'     => 'post'
            ],
            'packing_route'      => [
                'name'       => 'grp.models.delivery_note_item.packing.store',
                'parameters' => [
                    'deliveryNoteItem' => $this->id
                ],
                'method'     => 'post'
            ],
            'pickers_list_route' => [
                'name'       => 'grp.json.employees.picker_users',
                'parameters' => [
                    'organisation' => $deliveryNoteItem->organisation->slug
                ]
            ],
            'packers_list_route' => [
                'name'       => 'grp.json.employees.packers',
                'parameters' => [
                    'organisation' => $deliveryNoteItem->organisation->slug
                ]
            ],
        ];
    }
}
