<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 16:47:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote\UpdateState;

use App\Actions\Dispatching\CrossDispatch\StoreCrossDispatchCharge;
use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Actions\Inventory\PalletMovement\StorePalletsDispatched;
use App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteShipmentAuthorisation;
use App\Actions\Catalogue\Shop\Hydrators\HasDeliveryNoteHydrators;
use App\Actions\Comms\Email\SendDispatchedReplacementOrderEmailToCustomer;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateDispatchTotals;
use App\Actions\Dispatching\PickedBay\DetachDeliveryNoteFromPickedBays;
use App\Actions\Ordering\Order\UpdateState\DispatchOrderFromDeliveryNote;
use App\Actions\OrgAction;
use App\Actions\Procurement\PartnerShoppingListItem\SyncPartnerStockDeliveryOnDispatch;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Dispatching\DeliveryNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

class DispatchDeliveryNote extends OrgAction
{
    use WithDeliveryNoteShipmentAuthorisation;
    use WithActionUpdate;
    use HasDeliveryNoteHydrators;
    use WithUnprintedLeafletsGuard;
    use WithAlreadyDispatchedGuard;
    use WithCancelledMeanwhileGuard;

    /**
     * @throws \Throwable
     */
    public function handle(DeliveryNote $deliveryNote, ?string $dispatchedAt = null, bool $repair = false): DeliveryNote
    {
        if (!$repair && $deliveryNote->state === DeliveryNoteStateEnum::DISPATCHED) {
            return $deliveryNote;
        }

        $oldState     = $deliveryNote->state;
        $dispatchedAt = $dispatchedAt ?? now();
        $alreadyDispatched = false;

        if (!$repair && $deliveryNote->hasUnprintedLeaflets()) {
            abort(422, __('Cannot dispatch: every insert must be printed first'));
        }

        $deliveryNote = DB::transaction(function () use ($deliveryNote, $dispatchedAt, $repair, &$alreadyDispatched) {
            if (!$repair && $this->isDispatchedUnderLock($deliveryNote)) {
                $alreadyDispatched = true;

                return $deliveryNote->refresh();
            }

            if (!$repair) {
                $this->ensureNotCancelledMeanwhile($deliveryNote);
            }

            data_set($modelData, 'dispatched_at', $dispatchedAt);
            data_set($modelData, 'state', DeliveryNoteStateEnum::DISPATCHED->value);

            foreach ($deliveryNote->deliveryNoteItems as $item) {
                $this->update($item, [
                    'state'               => DeliveryNoteItemStateEnum::DISPATCHED,
                    'dispatched_at'       => $dispatchedAt,
                    'quantity_dispatched' => $item->quantity_packed
                ]);
            }

            $deliveryNote = $this->update($deliveryNote, $modelData);
            DetachDeliveryNoteFromPickedBays::run($deliveryNote);

            $deliveryNote->refresh();
            if ($deliveryNote->type != DeliveryNoteTypeEnum::REPLACEMENT) {
                foreach ($deliveryNote->orders as $order) {
                    if ($repair && $order->state == OrderStateEnum::DISPATCHED) {
                        continue;
                    }
                    DispatchOrderFromDeliveryNote::make()->action($order, $deliveryNote, $repair ? $dispatchedAt : null, $repair);
                }
            } elseif (!$repair) {
                SendDispatchedReplacementOrderEmailToCustomer::dispatch($deliveryNote);
            }

            StoreCrossDispatchCharge::run($deliveryNote, $repair);

            StorePalletsDispatched::run($deliveryNote, PalletMovementTypeEnum::DISPATCHED, request()->user()?->id);

            return $deliveryNote;
        });

        if ($alreadyDispatched) {
            return $deliveryNote;
        }

        $this->deliveryNoteHandlingHydrators($deliveryNote, $oldState);
        $this->deliveryNoteHandlingHydrators($deliveryNote, DeliveryNoteStateEnum::DISPATCHED);
        $this->intrastatHydrators($deliveryNote);

        DeliveryNoteHydrateDispatchTotals::dispatch($deliveryNote);

        SyncPartnerStockDeliveryOnDispatch::run($deliveryNote);

        return $deliveryNote;
    }

    /**
     * @throws \Throwable
     */
    public function asController(DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote|RedirectResponse
    {
        $this->initialisationFromShop($deliveryNote->shop, $request);

        if ($deliveryNote->state === DeliveryNoteStateEnum::DISPATCHED) {
            return $deliveryNote;
        }

        if ($notification = $this->unprintedLeafletsNotification($deliveryNote, __('Every insert must be printed before dispatching.'))) {
            return $notification;
        }

        return $this->handle($deliveryNote);
    }

    /**
     * @throws \Throwable
     */
    public function action(DeliveryNote $deliveryNote, ?string $dispatchedAt = null, bool $repair = false): DeliveryNote
    {
        $this->initialisationFromShop($deliveryNote->shop, []);

        return $this->handle($deliveryNote, $dispatchedAt, $repair);
    }
}
