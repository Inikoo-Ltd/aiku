<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:12 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\Catalogue\Shop\External\Faire\UpdateFaireOrder;
use App\Actions\Comms\Outbox\CreditBalanceNotification\ProcessCreditBalanceNotification;
use App\Actions\Dispatching\CrossDispatch\RouteNotPickedLinesToOtherWarehouse;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote;
use App\Actions\Ordering\Order\GenerateInvoiceFromOrder;
use App\Actions\Ordering\Order\HasOrderHydrators;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Traits\Authorisations\Ordering\WithOrderPaymentAuthorisation;

class FinaliseOrder extends OrgAction
{
    use WithActionUpdate;
    use HasOrderHydrators;
    use WithOrderPaymentAuthorisation;

    /**
     * @throws \Illuminate\Validation\ValidationException
     * @throws \Throwable
     */
    public function handle(Order $order, $fromDeliveryNote = false): Order
    {
        $oldState = $order->state;

        rescue(fn () => DB::transaction(fn () => UpdateFaireOrder::make()->syncFaireAmountsBeforeInvoicing($order)));

        DB::transaction(function () use ($order) {
            Order::whereKey($order->id)->lockForUpdate()->first();

            $currentInvoicesInOrder = $order->invoices()->where('type', InvoiceTypeEnum::INVOICE)->count();
            if ($currentInvoicesInOrder > 0) {
                throw ValidationException::withMessages(['status' => 'You can not change the status to finalized, because there are invoices in this order']);
            }
            $sharedInvoice = $order->sharedBillingInvoice();
            if ($sharedInvoice) {
                $deliveryNote = $order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::ORDER)->where('state', '!=', DeliveryNoteStateEnum::CANCELLED)->first();
                if ($deliveryNote) {
                    UpdateDeliveryNoteStatePacked::make()->ensurePicksMatchInvoice($deliveryNote, $order, $sharedInvoice);
                }
            } else {
                $invoiceGenerator                   = GenerateInvoiceFromOrder::make();
                $invoiceGenerator->holdCreditNotice = !Arr::has($order->data ?? [], 'pick_route_order_id') && rescue(function () use ($order) {
                    $decision = RouteNotPickedLinesToOtherWarehouse::make()->handle($order, live: true);

                    return ($decision['decision'] ?? null) === 'send' && count($decision['lines']) === $decision['missing_lines'];
                }, false, false);
                $invoice                            = $invoiceGenerator->action($order);
                rescue(
                    fn () => DB::transaction(fn () => RouteNotPickedLinesToOtherWarehouse::make()->send($order->refresh(), $invoice)),
                    report: fn (Throwable $exception) => !$exception instanceof ValidationException
                );
                $order->refresh();
                $heldCredit = $invoiceGenerator->heldCreditTransaction;
                if ($heldCredit && round((float) Arr::get($order->data ?? [], 'pick_route_paid', 0), 2) < round((float) $heldCredit->amount, 2)) {
                    ProcessCreditBalanceNotification::run($order->customer, notifyUser: false, creditTransaction: $heldCredit);
                }
            }
        });

        $data = [
            'state' => OrderStateEnum::FINALISED
        ];

        if (in_array($order->state, [OrderStateEnum::HANDLING, OrderStateEnum::PACKED]) || $fromDeliveryNote) {
            $order->transactions()->update([
                'state' => TransactionStateEnum::FINALISED
            ]);

            $data['finalised_at'] = now();

            $this->update($order, $data);

            $this->orderHydrators($order);
            $this->orderHandlingHydrators($order, $oldState);
            $this->orderHandlingHydrators($order, OrderStateEnum::FINALISED);

            rescue(fn () => DB::transaction(fn () => RouteNotPickedLinesToOtherWarehouse::make()->recordShadow($order)));

            if (!$fromDeliveryNote) {
                /** @var DeliveryNote $deliveryNote */
                $deliveryNote = $order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::ORDER)->where('state', '!=', DeliveryNoteStateEnum::CANCELLED)->first();
                if ($deliveryNote && ($deliveryNote->shipments()->exists() || $deliveryNote->collection_address_id)) {
                    FinaliseDeliveryNote::make()->action($deliveryNote, true);
                }
            }


            return $order;
        }

        throw ValidationException::withMessages(['status' => 'You can not change the status to finalized']);
    }


    /**
     * @throws \Throwable
     * @throws \Illuminate\Validation\ValidationException
     */
    public function action(Order $order, $fromDeliveryNote = false): Order
    {
        $this->asAction = true;
        $this->initialisationFromShop($order->shop, []);

        return $this->handle($order, $fromDeliveryNote);
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, ActionRequest $request): Order
    {
        $this->initialisationFromShop($order->shop, $request);

        return $this->handle($order);
    }


}
