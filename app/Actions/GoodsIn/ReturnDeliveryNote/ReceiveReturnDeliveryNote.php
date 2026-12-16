<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\GoodsIn\ReturnDeliveryNote;

use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote;
use App\Actions\GoodsIn\ReturnDeliveryNote\Traits\WithHydrateReturnDeliveryNotes;
use App\Actions\GoodsIn\ReturnDeliveryNote\Traits\WithReturnDeliveryNoteController;
use App\Actions\GoodsIn\ReturnDeliveryNote\Traits\WithReturnDeliveryNoteTransition;
use App\Actions\OrgAction;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Models\GoodsIn\ReturnDeliveryNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class ReceiveReturnDeliveryNote extends OrgAction
{
    use WithHydrateReturnDeliveryNotes;
    use WithReturnDeliveryNoteController;
    use WithReturnDeliveryNoteTransition;

    /**
     * A return the customer announced from their account becomes a normal received return once its parcel is in.
     *
     * @throws \Throwable
     */
    public function handle(ReturnDeliveryNote $returnDeliveryNote, array $modelData = []): ReturnDeliveryNote
    {
        $this->validateReturnDeliveryNoteState($returnDeliveryNote, ReturnDeliveryNoteStateEnum::EXPECTED, 'Only an expected return can be received.');

        $returnDeliveryNote = DB::transaction(function () use ($returnDeliveryNote) {
            $returnDeliveryNote = UpdateReturnDeliveryNote::make()->action($returnDeliveryNote, [
                'state'       => ReturnDeliveryNoteStateEnum::RECEIVED,
                'received_at' => now(),
            ]);

            UpdateDeliveryNote::make()->action($returnDeliveryNote->deliveryNote, [
                'is_returned' => true,
            ]);

            return $returnDeliveryNote;
        });

        $this->hydrateReturnDeliveryNotes($returnDeliveryNote);

        return $returnDeliveryNote;
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int, state: string}
     */
    public function jsonResponse(ReturnDeliveryNote $returnDeliveryNote): array
    {
        return ['id' => $returnDeliveryNote->id, 'state' => $returnDeliveryNote->state->value];
    }

    public function action(ReturnDeliveryNote $returnDeliveryNote): ReturnDeliveryNote
    {
        $this->asAction = true;
        $this->initialisationFromWarehouse($returnDeliveryNote->warehouse, []);

        return $this->handle($returnDeliveryNote);
    }
}
