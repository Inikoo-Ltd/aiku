<?php

/*
 * Author Louis Perez
 * Created on 12-11-2026-13h-56m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsOut;

use App\Actions\Dispatching\DeliveryNoteItem\PickDeliveryNoteItemByScan;
use App\Actions\Dispatching\Picking\UpsertPicking;
use App\Enums\Dispatching\Picking\PickingTypeEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Dispatching\Picking;
use App\Models\Inventory\LocationOrgStock;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class PickMobileDeliveryNoteItem
{
    use AsController;
    use WithMobilePickingGuards;

    public function asController(DeliveryNote $deliveryNote, DeliveryNoteItem $deliveryNoteItem, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureLineAction($deliveryNote, $user);
        $this->ensureLineOfNote($deliveryNote, $deliveryNoteItem);

        $data = Validator::make($request->all(), [
            'location_org_stock_id' => ['required', 'integer'],
            'quantity'              => ['required', 'numeric', 'min:0'],
            'client_request_id'     => ['sometimes', 'nullable', 'uuid'],
        ])->validate();

        $lineLocations    = app(GetMobileDeliveryNote::class)->pickingLocations($deliveryNoteItem);
        $locationOrgStock = $this->pickableLocation($deliveryNote, $deliveryNoteItem, (int) $data['location_org_stock_id'], $lineLocations);

        return MobileClientRequest::once(
            $user,
            $data['client_request_id'] ?? null,
            fn () => $this->pick($deliveryNote, $deliveryNoteItem, $locationOrgStock, $user, (float) $data['quantity']),
            fn () => $this->respondWith($deliveryNote, $user, 'nothing_changed', __('Already done.'))
        );
    }

    private function pick(DeliveryNote $deliveryNote, DeliveryNoteItem $deliveryNoteItem, LocationOrgStock $locationOrgStock, User $user, float $quantity): JsonResponse
    {
        $before         = $this->lineSnapshot($deliveryNoteItem);
        $leftBeforePick = PickDeliveryNoteItemByScan::quantityLeftToPick($deliveryNoteItem->refresh());

        $this->setTotalPickedAt($deliveryNoteItem, $locationOrgStock, $user, $quantity);

        return $this->respond(
            $deliveryNote,
            $user,
            $before,
            $this->lineSnapshot($deliveryNoteItem),
            __(':quantity picked from :location', [
                'quantity' => $this->formatScanQuantity($deliveryNoteItem, $this->pickedAt($deliveryNoteItem, $locationOrgStock)),
                'location' => $locationOrgStock->location?->code,
            ]),
            $leftBeforePick <= 0 && $quantity > 0 ? __('Nothing left to pick on this line.') : __('Nothing changed on this line.')
        );
    }

    private function setTotalPickedAt(DeliveryNoteItem $deliveryNoteItem, LocationOrgStock $locationOrgStock, User $user, float $total): void
    {
        $pickings = $deliveryNoteItem->pickings()
            ->where('type', PickingTypeEnum::PICK)
            ->where('location_id', $locationOrgStock->location_id)
            ->orderByDesc('id')
            ->get(['id', 'quantity']);

        $difference = round($total - (float) $pickings->sum('quantity'), 6);

        if ($difference > 0) {
            $newest = $pickings->first();
            $this->setPickingQuantity($deliveryNoteItem, $locationOrgStock, $user, $newest?->id, (float) $newest?->quantity + $difference);

            return;
        }

        $leftToTakeOff = -$difference;
        foreach ($pickings as $picking) {
            $pickedBefore = (float) $picking->quantity;
            if ($leftToTakeOff <= 0) {
                break;
            }
            if ($pickedBefore <= 0) {
                continue;
            }

            $this->setPickingQuantity($deliveryNoteItem, $locationOrgStock, $user, $picking->id, round($pickedBefore - min($pickedBefore, $leftToTakeOff), 6));

            $takenOff = round($pickedBefore - (float) Picking::whereKey($picking->id)->value('quantity'), 6);
            if ($takenOff <= 0) {
                break;
            }
            $leftToTakeOff = round($leftToTakeOff - $takenOff, 6);
        }
    }

    private function setPickingQuantity(DeliveryNoteItem $deliveryNoteItem, LocationOrgStock $locationOrgStock, User $user, ?int $pickingId, float $quantity): void
    {
        UpsertPicking::make()->action($deliveryNoteItem, $user, array_filter([
            'location_org_stock_id' => $locationOrgStock->id,
            'quantity'              => $quantity,
            'picking_id'            => $pickingId,
            'picker_user_id'        => $user->id,
        ], fn ($value) => $value !== null));
    }

    private function pickedAt(DeliveryNoteItem $deliveryNoteItem, LocationOrgStock $locationOrgStock): float
    {
        return (float) $deliveryNoteItem->pickings()
            ->whereIn('type', [PickingTypeEnum::PICK, PickingTypeEnum::MAGIC_PICK])
            ->where('location_id', $locationOrgStock->location_id)
            ->sum('quantity');
    }
}
