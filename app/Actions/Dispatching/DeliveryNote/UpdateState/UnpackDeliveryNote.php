<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 16:47:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote\UpdateState;

use App\Actions\Dispatching\CrossDispatch\ReverseCrossDispatchCharge;
use App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteWorkAuthorisation;
use App\Actions\Catalogue\Shop\Hydrators\HasDeliveryNoteHydrators;
use App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked;
use App\Actions\Dispatching\Packing\DeletePacking;
use App\Actions\Dispatching\PickingSession\AutoFinishPackingPickingSession;
use App\Actions\Ordering\Order\UpdateState\UpdateOrderStateToPacking;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class UnpackDeliveryNote extends OrgAction
{
    use WithDeliveryNoteWorkAuthorisation;
    use WithActionUpdate;
    use HasDeliveryNoteHydrators;
    use WithCancelledMeanwhileGuard;

    private DeliveryNote $deliveryNote;
    protected ?User $user;

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(DeliveryNote $deliveryNote): DeliveryNote
    {
        return DB::transaction(function () use ($deliveryNote) {
            $this->ensureNotCancelledMeanwhile($deliveryNote);

            return $this->unpack($deliveryNote);
        });
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    private function unpack(DeliveryNote $deliveryNote): DeliveryNote
    {
        $oldState = $deliveryNote->state;
        if ($oldState === DeliveryNoteStateEnum::DISPATCHED) {
            ReverseCrossDispatchCharge::run($deliveryNote);
        }
        data_set($modelData, 'packed_at', null);
        data_set($modelData, 'packer_user_id', null);
        data_set($modelData, 'state', DeliveryNoteStateEnum::PACKING->value);

        // data_set($modelData, 'parcels', []);

        foreach ($deliveryNote->deliveryNoteItems as $item) {
            $item->update([
                'state'           => DeliveryNoteItemStateEnum::HANDLING->value,
                'is_packed'       => false,
                'end_packing'     => null,
                'quantity_packed' => 0

            ]);

            foreach ($item->packings as $packing) {
                DeletePacking::run($packing);
            }

            CalculateDeliveryNoteItemTotalPicked::run($item);
        }

        if ($deliveryNote->type != DeliveryNoteTypeEnum::REPLACEMENT) {
            $order = $deliveryNote->orders->first();

            UpdateOrderStateToPacking::make()->action($order);
        }

        $deliveryNote = $this->update($deliveryNote, $modelData);

        if ($deliveryNote->pickingSessions) {
            foreach ($deliveryNote->pickingSessions as $pickingSession) {
                AutoFinishPackingPickingSession::run($pickingSession);
            }
        }

        $this->deliveryNoteHandlingHydrators($deliveryNote, $oldState);
        $this->deliveryNoteHandlingHydrators($deliveryNote, DeliveryNoteStateEnum::PACKING);

        return $deliveryNote;
    }


    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asController(DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->user         = $request->user();
        $this->deliveryNote = $deliveryNote;
        $this->initialisationFromShop($deliveryNote->shop, $request);

        return $this->handle($deliveryNote);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function action(DeliveryNote $deliveryNote, ?User $user): DeliveryNote
    {
        $this->user         = $user;
        $this->deliveryNote = $deliveryNote;
        $this->initialisationFromShop($deliveryNote->shop, []);

        return $this->handle($deliveryNote);
    }

    public string $commandSignature = 'delivery-note:unpack {deliveryNote}';

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asCommand(Command $command): void
    {
        $deliveryNote = DeliveryNote::where('slug', $command->argument('deliveryNote'))->first();

        $this->handle($deliveryNote);
    }
}
