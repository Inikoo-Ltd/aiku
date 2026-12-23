<?php

/*
 * Author: Vika Aqordi
 * Created on 09-04-2026-10h-52m
 * Github: https://github.com/aqordeon
 * Copyright: 2026
*/

namespace App\Http\Resources\Dispatching;

use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsStateHandling;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Models\Dispatching\DeliveryNote;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property mixed $delivery_note_id
 * @property mixed $delivery_note_slug
 * @property mixed $delivery_note_reference
 * @property mixed $delivery_note_customer_notes
 * @property mixed $delivery_note_public_notes
 * @property mixed $delivery_note_private_warehouse_note
 * @property mixed $delivery_note_shipping_notes
 * @property mixed $delivery_note_is_premium_dispatch
 * @property mixed $delivery_note_has_extra_packing
 * @property mixed $order_id
 * @property mixed $order_slug
 * @property mixed $order_reference
 * @property mixed $shop_slug
 * @property mixed $shop_type
 * @property mixed $shop_engine
 * @property mixed $organisation_slug
 * @property mixed $opposite_waiting_count
 */
class WaitingDNItemsGroupedByDeliveryNoteResource extends JsonResource
{
    public function toArray($request): array
    {
        $deliveryNote = DeliveryNote::find($this->delivery_note_id);

        return [
            'delivery_note_id'                  => $this->delivery_note_id,
            'delivery_note_slug'                => $this->delivery_note_slug,
            'delivery_note_reference'           => $this->delivery_note_reference,
            'waiting_since'                     => $this->waiting_since ? Carbon::parse($this->waiting_since)->toIso8601String() : null,
            'delivery_note_state_icon'          => $deliveryNote?->state->stateIcon()[$deliveryNote->state->value] ?? null,
            'trolleys'                          => $deliveryNote?->trolleysInUseForDisplay() ?? [],
            'picked_bays'                       => $deliveryNote?->pickedBays->sortBy('code')->map(fn ($pickedBay) => [
                'id'   => $pickedBay->id,
                'slug' => $pickedBay->slug,
                'name' => $pickedBay->code,
            ])->values()->toArray() ?? [],
            'delivery_note_is_premium_dispatch' => $this->delivery_note_is_premium_dispatch,
            'delivery_note_has_extra_packing'   => $this->delivery_note_has_extra_packing,
            'delivery_note_customer_notes'      => $this->delivery_note_customer_notes,
            'delivery_note_public_notes'        => $this->delivery_note_public_notes,
            'delivery_note_private_warehouse_note'      => $this->delivery_note_private_warehouse_note,
            'delivery_note_shipping_notes'      => $this->delivery_note_shipping_notes,
            'order_id'                          => $this->order_id,
            'order_slug'                        => $this->order_slug,
            'order_reference'                   => $this->order_reference,
            'shop_slug'                         => $this->shop_slug,
            'shop_type'                         => $this->shop_type,
            'shop_engine'                       => $this->shop_engine,
            'organisation_slug'                 => $this->organisation_slug,
            'opposite_waiting_count'            => (int) $this->opposite_waiting_count,
            'items'                             => $deliveryNote
                ? collect(WaitingDNItemsGroupedByDeliveryNoteForItemsResource::collection(
                    IndexDeliveryNoteItemsStateHandling::run(
                        $deliveryNote,
                        ignoreParentPagination: true,
                        stateFilter: [DeliveryNoteItemStateEnum::HANDLING_BLOCKED, DeliveryNoteItemStateEnum::QUEUED]
                    )
                )->resolve())->filter(fn ($item) => ($item['quantity_waiting_warehouse'] ?? 0) > 0 && !$item['is_waiting_production'])->values()->toArray()
                : [],
        ];
    }
}
