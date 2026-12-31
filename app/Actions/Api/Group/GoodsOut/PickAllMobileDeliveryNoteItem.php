<?php

/*
 * Author Louis Perez
 * Created on 12-11-2026-13h-56m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsOut;

use App\Actions\Dispatching\DeliveryNoteItem\PickDeliveryNoteItemByScan;
use App\Actions\Dispatching\Picking\PickAllItem;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Inventory\LocationOrgStock;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class PickAllMobileDeliveryNoteItem
{
    use AsController;
    use WithMobilePickingGuards;

    public function asController(DeliveryNote $deliveryNote, DeliveryNoteItem $deliveryNoteItem, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanWork($deliveryNote, $user);
        $this->ensureLineOfNote($deliveryNote, $deliveryNoteItem);

        $data = Validator::make($request->all(), [
            'location_org_stock_id' => ['sometimes', 'nullable', 'integer'],
            'client_request_id'     => ['sometimes', 'nullable', 'uuid'],
        ])->validate();

        return MobileClientRequest::once(
            $user,
            $data['client_request_id'] ?? null,
            fn () => $this->pickAll($deliveryNote, $deliveryNoteItem, (int) ($data['location_org_stock_id'] ?? 0), $user),
            fn () => $this->respondWith($deliveryNote, $user, 'nothing_changed', __('Already done.'))
        );
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    private function pickAll(DeliveryNote $deliveryNote, DeliveryNoteItem $deliveryNoteItem, int $locationOrgStockId, User $user): JsonResponse
    {
        $this->ensureLineCanBePicked($deliveryNote);

        $lineLocations    = app(GetMobileDeliveryNote::class)->pickingLocations($deliveryNoteItem);
        $locationOrgStock = $locationOrgStockId
            ? $this->pickableLocation($deliveryNote, $deliveryNoteItem, $locationOrgStockId, $lineLocations)
            : $this->locationToPickFrom($lineLocations);

        if (!$locationOrgStock) {
            return $this->respondWith($deliveryNote, $user, 'nothing_changed', __('No location of this line holds stock.'));
        }

        $before     = $this->lineSnapshot($deliveryNoteItem);
        $leftToPick = PickDeliveryNoteItemByScan::quantityLeftToPick($deliveryNoteItem->refresh());

        PickAllItem::run($deliveryNoteItem, [
            'location_org_stock_id' => $locationOrgStock->id,
            'picker_user_id'        => $user->id,
        ]);

        $picked = (float) $deliveryNoteItem->refresh()->quantity_picked - $before['quantity_picked'];

        return $this->respond(
            $deliveryNote,
            $user,
            $before,
            $this->lineSnapshot($deliveryNoteItem),
            __(':quantity picked from :location', [
                'quantity' => $this->formatScanQuantity($deliveryNoteItem, $picked),
                'location' => $locationOrgStock->location?->code,
            ]),
            $leftToPick > 0
                ? __(':location has no stock of this item.', ['location' => $locationOrgStock->location?->code])
                : __('Nothing left to pick on this line.'),
            array_filter(['warning' => $picked > 0 ? $this->savedLessWarning($deliveryNoteItem, $leftToPick, $picked, $locationOrgStock->location?->code) : null])
        );
    }

    /**
     * The picker goes on where the line was started while that location still holds stock.
     *
     * @param array<int, array<string, mixed>> $lineLocations
     */
    private function locationToPickFrom(array $lineLocations): ?LocationOrgStock
    {
        $locationsWithStock = collect($lineLocations)->filter(fn (array $location) => $location['stock'] > 0);
        $location           = $locationsWithStock->first(fn (array $location) => $location['quantity_picked'] > 0) ?? $locationsWithStock->first();

        return $location ? LocationOrgStock::find($location['location_org_stock_id']) : null;
    }
}
