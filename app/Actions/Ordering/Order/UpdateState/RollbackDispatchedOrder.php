<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:11 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\Dispatching\CrossDispatch\ReverseCrossDispatchCharge;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote;
use App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItem;
use App\Actions\Ordering\Order\UpdateOrder;
use App\Actions\Ordering\Transaction\UpdateTransaction;
use App\Actions\OrgAction;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Models\Ordering\Order;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class RollbackDispatchedOrder extends OrgAction
{
    private Order $order;

    public function handle(Order $order, $fromDeliveryNote = false): void
    {
        DB::transaction(function () use ($order, $fromDeliveryNote) {
            if ($order->deliveryNotes && !$fromDeliveryNote) {
                ReverseCrossDispatchCharge::refuseIfInvoiced(...$order->deliveryNotes->where('state', DeliveryNoteStateEnum::DISPATCHED)->all());
                foreach ($order->deliveryNotes as $deliveryNote) {
                    if ($deliveryNote->state == DeliveryNoteStateEnum::DISPATCHED) {
                        UpdateDeliveryNote::make()->action($deliveryNote, [
                            'state' => DeliveryNoteStateEnum::FINALISED,
                            'dispatched_at' => null,
                        ]);
                        ReverseCrossDispatchCharge::run($deliveryNote);

                        foreach ($deliveryNote->deliveryNoteItems as $item) {
                            if ($item->state == DeliveryNoteItemStateEnum::DISPATCHED) {
                                UpdateDeliveryNoteItem::make()->action($item, [
                                    'state' => DeliveryNoteItemStateEnum::FINALISED,
                                    'dispatched_at' => null,
                                ]);
                            }
                        }
                    }
                }
            }

            if ($order->state == OrderStateEnum::DISPATCHED) {
                $order = UpdateOrder::make()->action($order, [
                    'state' => $order->invoices()->exists() ? OrderStateEnum::FINALISED : OrderStateEnum::PACKED,
                    'dispatched_at' => null,
                    'finalised_at' => null
                ]);
                foreach ($order->transactions as $transaction) {
                    if ($transaction->state == TransactionStateEnum::DISPATCHED->value) {
                        UpdateTransaction::make()->action($transaction, [
                            'state' =>  $order->invoices()->exists() ? TransactionStateEnum::FINALISED : TransactionStateEnum::PACKED,
                        ]);
                    }
                }
            }
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->order->canBeUndispatchedBy($request->user());
    }

    public function asController(Order $order, ActionRequest $request): void
    {
        $this->order = $order;
        $this->initialisationFromShop($order->shop, $request);

        $this->handle($order);
    }

    public function action(Order $order, $fromDeliveryNote = false): void
    {
        $this->asAction = true;
        $this->initialisationFromShop($order->shop, []);

        $this->handle($order, $fromDeliveryNote);
    }
}
