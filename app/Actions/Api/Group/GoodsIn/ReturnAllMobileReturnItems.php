<?php

/*
 * Author Louis Perez
 * Created on 30-12-2026-12h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsIn;

use App\Actions\GoodsIn\ReturnDeliveryNote\SetAllItemsReturnedReturnDeliveryNote;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\GoodsIn\ReturnDeliveryNoteItem;
use App\Models\GoodsIn\Sowing;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class ReturnAllMobileReturnItems
{
    use AsController;
    use WithMobileReturns;

    /**
     * @throws \Throwable
     */
    public function handle(ReturnDeliveryNote $returnDeliveryNote): bool
    {
        return DB::transaction(function () use ($returnDeliveryNote) {
            $returnDeliveryNote = ReturnDeliveryNote::lockForUpdate()->findOrFail($returnDeliveryNote->id);
            $this->ensureReturnState($returnDeliveryNote, ReturnDeliveryNoteStateEnum::RETURNING);

            ReturnDeliveryNoteItem::where('return_delivery_note_id', $returnDeliveryNote->id)->orderBy('id')->lockForUpdate()->get();

            $putsBefore = Sowing::where('return_id', $returnDeliveryNote->id)->count();
            SetAllItemsReturnedReturnDeliveryNote::make()->handle($returnDeliveryNote);

            return Sowing::where('return_id', $returnDeliveryNote->id)->count() > $putsBefore;
        });
    }

    /**
     * @throws \Throwable
     */
    public function asController(Warehouse $warehouse, ReturnDeliveryNote $returnDeliveryNote, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanHandleReturn($user, $warehouse, $returnDeliveryNote);

        $hasPutBack = $this->handle($returnDeliveryNote);

        return $this->respondWithReturn($warehouse, $returnDeliveryNote, $user, $hasPutBack ? 'done' : 'nothing_changed', $hasPutBack ? __('Put back') : __('Nothing changed.'));
    }
}
