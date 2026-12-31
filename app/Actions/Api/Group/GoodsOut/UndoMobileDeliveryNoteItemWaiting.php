<?php

/*
 * Author Louis Perez
 * Created on 30-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsOut;

use App\Actions\Dispatching\Picking\UndoSetAsWaitingWarehouse;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class UndoMobileDeliveryNoteItemWaiting
{
    use AsController;
    use WithMobilePickingGuards;

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asController(DeliveryNote $deliveryNote, DeliveryNoteItem $deliveryNoteItem, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanWork($deliveryNote, $user);
        $this->ensureState($deliveryNote, [DeliveryNoteStateEnum::HANDLING, DeliveryNoteStateEnum::HANDLING_BLOCKED]);
        $this->ensureCanHandle($deliveryNote);
        $this->ensureLineOfNote($deliveryNote, $deliveryNoteItem);

        $before = $this->lineSnapshot($deliveryNoteItem);
        $this->passingWebRefusals(fn () => UndoSetAsWaitingWarehouse::run($deliveryNoteItem->refresh()), 'quantity');

        return $this->respond(
            $deliveryNote,
            $user,
            $before,
            $this->lineSnapshot($deliveryNoteItem),
            __('No longer waiting for the warehouse.'),
            __('Nothing changed on this line.')
        );
    }
}
