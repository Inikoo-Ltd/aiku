<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 16:47:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote\UpdateState;

use App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteWorkAuthorisation;
use App\Actions\Catalogue\Shop\Hydrators\HasDeliveryNoteHydrators;
use App\Actions\Ordering\Order\UpdateState\InvoiceOrderFromDeliveryNoteFinalisation;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Models\Dispatching\DeliveryNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

class FinaliseDeliveryNote extends OrgAction
{
    use WithDeliveryNoteWorkAuthorisation;
    use WithActionUpdate;
    use HasDeliveryNoteHydrators;
    use WithUnprintedLeafletsGuard;
    use WithAlreadyDispatchedGuard;
    use WithCancelledMeanwhileGuard;

    /**
     * @throws \Throwable
     */
    public function handle(DeliveryNote $deliveryNote, bool $fromOrder = false): DeliveryNote
    {
        if ($deliveryNote->state === DeliveryNoteStateEnum::DISPATCHED) {
            return $deliveryNote;
        }

        $oldState = $deliveryNote->state;
        $alreadyDispatched = false;
        if ($deliveryNote->shipments->isEmpty() && !$deliveryNote->collection_address_id) {
            throw ValidationException::withMessages([
                'shipment' => __('Shipment should be set before finalizing.')
            ]);
        }

        if ($deliveryNote->hasUnprintedLeaflets()) {
            throw ValidationException::withMessages([
                'leaflets' => __('Every insert must be printed before finalizing.')
            ]);
        }

        $deliveryNote = DB::transaction(function () use ($deliveryNote, $fromOrder, &$alreadyDispatched) {
            if ($this->isDispatchedUnderLock($deliveryNote)) {
                $alreadyDispatched = true;

                return $deliveryNote->refresh();
            }

            $this->ensureNotCancelledMeanwhile($deliveryNote);

            data_set($modelData, 'finalised_at', now());
            data_set($modelData, 'state', DeliveryNoteStateEnum::FINALISED->value);


            $deliveryNote->refresh();
            if ($deliveryNote->type != DeliveryNoteTypeEnum::REPLACEMENT && !$fromOrder) {
                foreach ($deliveryNote->orders as $order) {
                    if ($order->invoices()->where('type', InvoiceTypeEnum::INVOICE)->exists()) {
                        continue;
                    }
                    InvoiceOrderFromDeliveryNoteFinalisation::make()->action($order);
                }
            }

            return $this->update($deliveryNote, $modelData);
        });

        if ($alreadyDispatched) {
            return $deliveryNote;
        }

        $this->deliveryNoteHandlingHydrators($deliveryNote, $oldState);
        $this->deliveryNoteHandlingHydrators($deliveryNote, DeliveryNoteStateEnum::FINALISED);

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

        if ($notification = $this->unprintedLeafletsNotification($deliveryNote, __('Every insert must be printed before finalising.'))) {
            return $notification;
        }

        return $this->handle($deliveryNote);
    }

    /**
     * @throws \Throwable
     */
    public function action(DeliveryNote $deliveryNote, bool $fromOrder = false): DeliveryNote
    {
        $this->initialisationFromShop($deliveryNote->shop, []);

        return $this->handle($deliveryNote, $fromOrder);
    }
}
