<?php

/*
 * author Arya Permana - Kirin
 * created on 07-02-2025-13h-43m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Http\Resources\Fulfilment;

use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Enums\Fulfilment\PalletStoredItem\PalletStoredItemStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\PalletStoredItem;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @property mixed $id
 * @property mixed $reference
 * @property mixed $customer_reference
 * @property mixed $fulfilment_customer_id
 * @property mixed $slug
 * @property mixed $notes
 * @property mixed $state
 * @property mixed $type
 * @property mixed $pivot
 * @property mixed $status
 * @property mixed $location_slug
 * @property mixed $location_code
 * @property mixed $location_id
 * @property mixed $warehouse_id
 * @property mixed $pallet_delivery_id
 * @property mixed $pallet_return_id
 * @property mixed $pallet_id
 * @property mixed $warehouse_slug
 * @property mixed $fulfilment_customer_name
 * @property mixed $fulfilment_customer_slug
 */
class PalletReturnItemsWithStoredItemsResource extends JsonResource
{
    public function toArray($request): array
    {
        $storedItem = $this->resource instanceof StoredItem ? $this->resource : StoredItem::find($this->id);

        return [
            'id'                     => $this->id,
            'slug'                   => $this->slug,
            'reference'              => $this->reference,
            'name'                   => $this->name,
            'warehouse_slug'         => $this->warehouse_slug ?? null,
            'pallet_return_id'        => $this->pallet_return_id ?? null,
            'pallet_return_reference' => $this->pallet_return_reference ?? null,
            'pallet_return_slug'      => $this->pallet_return_slug ?? null,
            'pallet_return_type'      => $this->pallet_return_type ?? null,
            'state_icon'              => $this->pallet_return_state
                ? PalletReturnStateEnum::stateIcon()[$this->pallet_return_state]
                : null,
            'total_quantity_ordered' => (int) ($this->total_quantity_ordered ?? 0),
            'is_checked'             => (bool) $this->pallet_return_state === PalletReturnStateEnum::IN_PROCESS->value ? $this->pallet_return_id : false,
            'pallet_return_state'    => $this->pallet_return_state ?? null,
            'pallet_stored_items'    => $this->getReturnablePalletStoredItems($storedItem)
                ->map(function ($palletStoredItem) {
                    $palletReturnItem = $palletStoredItem->palletReturnItems
                        ->where('pallet_return_id', $this->pallet_return_id)
                        ->first();
                    $quantityOrdered = (float) ($palletReturnItem->quantity_ordered ?? 0);
                    $quantityPicked = (float) ($palletReturnItem->quantity_picked ?? 0);
                    $quantityNotPicked = (float) ($palletReturnItem->quantity_not_picked ?? 0);
                    $stockReservations = $palletStoredItem->getStockReservations($this->pallet_return_id);
                    $maxQuantity = PalletStoredItem::calculateMaxQuantityForReturn(
                        (float) $palletStoredItem->quantity,
                        (float) $stockReservations['reserved_quantity'],
                        $quantityOrdered
                    );

                    return [
                        'ordered_quantity'              => (int) $palletStoredItem->quantity_ordered,
                        'id'                         => $palletStoredItem->id,
                        'reference'                  => $palletStoredItem->pallet->reference ?? null,
                        'pallet_slug'                => $palletStoredItem->pallet?->slug ?? null,
                        'selected_quantity'          => (int) ($palletReturnItem->quantity_ordered ?? 0),
                        'available_quantity'         => $stockReservations['available_quantity'],
                        'reserved_quantity'          => $stockReservations['reserved_quantity'],
                        'reserved_in_other_returns'  => $stockReservations['reserved_in_other_returns'],
                        'max_quantity'               => (int) $maxQuantity,
                        'quantity_in_pallet'         => (int) $palletStoredItem->quantity,
                        'available_to_pick_quantity' => (int) max(0, $quantityOrdered - $quantityPicked - $quantityNotPicked),
                        'picked_quantity'            => (int) ($palletReturnItem->quantity_picked ?? 0),
                        'not_picked_quantity'        => (int) ($palletReturnItem->quantity_not_picked ?? 0),
                        'pallet_id'                  => $palletStoredItem->pallet_id,
                        'state'                      => $palletReturnItem->state ?? null,
                        'pallet_return_item_id'      => $palletReturnItem->id ?? null,
                        'picking_session_id'         => $palletReturnItem->picking_session_id ?? null,
                        'all_items_returned' => $palletStoredItem->pallet?->palletStoredItems?->every(fn ($item) => $item->state == PalletStoredItemStateEnum::RETURNED),
                        'is_pallet_returned' => $palletStoredItem->pallet?->status == PalletStatusEnum::RETURNED,

                        'syncRoute' => match (request()->routeIs('retina.*')) {
                            true => [
                                'name'       => 'retina.models.pallet-return.stored_item.attach',
                                'parameters' => [
                                    'palletReturn'     => $this->pallet_return_id,
                                    'palletStoredItem' => $palletStoredItem->id
                                ],
                                'method'    => 'post'
                            ],
                            default => [
                                'name'       => 'grp.models.pallet-return.stored_item.store',
                                'parameters' => [
                                    'palletReturn'     => $this->pallet_return_id,
                                    'palletStoredItem' => $palletStoredItem->id
                                ],
                                'method'    => 'post'
                            ]
                        },
                        'newPickRoute' => [
                            'name'       => 'grp.models.pallet-return.pallet_return_item.new_pick',
                            'parameters' => [
                                'palletReturn'     => $this->pallet_return_id,
                                'palletStoredItem' => $palletStoredItem->id
                            ],
                            'method'    => 'post'
                        ],
                        'updateRoute' => [
                            'name'       => 'grp.models.pallet-return-item.pick',
                            'parameters' => [
                                'palletReturnItem' => $palletReturnItem->id ?? null
                            ],
                            'method'    => 'patch'
                        ],
                        'undoRoute' => [
                            'name'      => 'grp.models.pallet-return-item.undo-picking-stored-item',
                            'parameters' => [
                                'palletReturnItem' => $palletReturnItem->id ?? null
                            ],
                            'method'    => 'patch'
                        ],
                        'notPickedRoute' => [
                            'name'      => 'grp.models.pallet-return-item.not-picked',
                            'parameters' => [
                                'palletReturnItem' => $palletReturnItem->id ?? null
                            ],
                            'method'    => 'patch'
                        ],
                        'location' => isset($palletStoredItem->pallet, $palletStoredItem->pallet->location) ? [
                            'slug' => $palletStoredItem->pallet->location->slug ?? null,
                            'code' => $palletStoredItem->pallet->location->code ?? null
                        ] : null
                    ];
                })
                ->pipe(fn (Collection $palletStoredItems) => self::sortPalletStoredItems($palletStoredItems, $this->pallet_return_state)),
            'total_quantity' => (int) $this->total_quantity,
            'setQuantityRoute' => request()->routeIs('retina.*') ? [
                'name'       => 'retina.models.pallet-return.stored_item.quantity',
                'parameters' => [
                    'palletReturn' => $this->pallet_return_id,
                    'storedItem'   => $this->id,
                ],
                'method'     => 'post'
            ] : null,
        ];
    }

    /**
     * Eager loaded by the index when it can, so the rows do not each fetch their own pallets.
     */
    private function getReturnablePalletStoredItems(StoredItem $storedItem): Collection
    {
        if ($storedItem->relationLoaded('palletStoredItems')) {
            return $storedItem->palletStoredItems;
        }

        return self::constrainReturnablePalletStoredItems(
            $storedItem->palletStoredItems()->with(self::PALLET_STORED_ITEM_RELATIONS),
            $this->pallet_return_state,
            $this->pallet_return_id
        )->get();
    }

    public const PALLET_STORED_ITEM_RELATIONS = ['palletReturnItems', 'reservingPalletReturnItems.palletReturn', 'pallet.location', 'pallet.palletStoredItems'];

    /**
     * Keeps the index eager load and the per row query filtering the same rows.
     */
    public static function constrainReturnablePalletStoredItems($query, ?string $palletReturnState, mixed $palletReturnId)
    {
        return $query
            ->whereHas(
                'pallet',
                fn ($q) => $q->where('state', PalletStateEnum::STORING)
            )
            ->when(
                self::isPickingStage($palletReturnState),
                fn ($query) => $query->where(function ($q) use ($palletReturnId) {
                    $q->where('state', '!=', PalletStoredItemStateEnum::RETURNED)
                        ->orWhereHas(
                            'palletReturnItems',
                            fn ($subQuery) => $subQuery->where('pallet_return_id', $palletReturnId)
                        );
                }),
                fn ($query) => $query->where('state', '!=', PalletStoredItemStateEnum::RETURNED)
            );
    }

    public static function isPickingStage(?string $palletReturnState): bool
    {
        return in_array($palletReturnState, [PalletReturnStateEnum::PICKING->value, PalletReturnStateEnum::PICKED->value, PalletReturnStateEnum::DISPATCHED->value]);
    }

    /**
     * While picking, pallets follow the warehouse walk order; before that, the pallets holding the fewest units come first so they can be cleared.
     *
     * @param  Collection<int, array{id: int, reference: string|null, quantity_in_pallet: int, location: array{code: string|null}|null}>  $palletStoredItems
     * @return Collection<int, array{id: int, reference: string|null, quantity_in_pallet: int, location: array{code: string|null}|null}>
     */
    public static function sortPalletStoredItems(Collection $palletStoredItems, ?string $palletReturnState = null): Collection
    {
        $byLocation = fn (array $palletStoredItem) => sprintf(
            '%s|%s|%012d',
            $palletStoredItem['location']['code'] ?? '~',
            $palletStoredItem['reference'] ?? '~',
            (int) $palletStoredItem['id']
        );

        if (self::isPickingStage($palletReturnState)) {
            return $palletStoredItems->sortBy($byLocation)->values();
        }

        return $palletStoredItems
            ->sortBy([
                fn (array $a, array $b) => (int) $a['quantity_in_pallet'] <=> (int) $b['quantity_in_pallet'],
                fn (array $a, array $b) => $byLocation($a) <=> $byLocation($b),
            ])
            ->values();
    }
}
