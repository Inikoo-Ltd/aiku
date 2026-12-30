<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:12 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\Production\JobOrder\FillToOrder;
use App\Actions\Production\PartnerShippingList\AssignToProduceLinesAutomatically;
use App\Actions\Ordering\PreOrder\HydratePreOrderReservedStock;
use App\Enums\Ordering\PreOrder\PreOrderStateEnum;
use App\Actions\Accounting\CreditTransaction\StoreCreditTransaction;
use App\Actions\Accounting\Invoice\StoreRefund;
use App\Actions\Accounting\Invoice\UI\FinaliseRefund;
use App\Actions\Accounting\Invoice\UpdateInvoicePaymentState;
use App\Actions\Accounting\InvoiceTransaction\StoreRefundInvoiceTransaction;
use App\Actions\Accounting\Payment\CancelPayment;
use App\Actions\Accounting\Payment\RefundPaymentByApi;
use App\Actions\Accounting\Payment\StorePayment;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateBasket;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\CRM\TrafficSource\Hydrator\TrafficSourceHydrateCustomers;
use App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote;
use App\Actions\Dropshipping\Allegro\Order\CancelFulfillOrderAllegro;
use App\Actions\Dropshipping\Wix\Order\CancelFulfillOrderWix;
use App\Actions\Dropshipping\Shopify\Fulfilment\CloseFulfillOrderToShopify;
use App\Actions\Dropshipping\Tiktok\Order\CancelFulfillOrderTiktok;
use App\Actions\Ordering\Order\AttachPaymentToOrder;
use App\Actions\Ordering\Order\RefundExcessToCard;
use App\Actions\Ordering\Order\HasOrderHydrators;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateTransactions;
use App\Actions\Ordering\Order\UpdateOrder;
use App\Actions\OrgAction;
use App\Actions\Procurement\PartnerShoppingListItem\ReopenPartnerShoppingListItemsOfTransactions;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Ordering\Order\OrderCancellationReasonEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Ordering\Order;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Ordering\Transaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class CancelOrder extends OrgAction
{
    use WithActionUpdate;
    use HasOrderHydrators;
    use WithOrderingEditAuthorisation;


    private Order $order;


    /**
     * @throws \Throwable
     */
    public function handle(Order $order, array $modelData = []): Order
    {
        $oldState = $order->state;

        $date = now();

        $reason = $this->getCancellationReason($modelData);
        $notes  = trim((string)Arr::get($modelData, 'cancellation_notes'));
        $staffMode                 = Arr::get($modelData, 'refund_instead');
        $isRefundToOriginalPayment = self::isRefundToCard($order, $staffMode);

        $orderData = [
            'state' => OrderStateEnum::CANCELLED,
        ];

        if ($order->cancelled_at == null) {
            data_set($orderData, 'cancelled_at', $date);
        }

        if ($reason || $notes !== '') {
            data_set($orderData, 'data', array_merge((array)$order->data, [
                'cancellation' => [
                    'reason' => $reason?->value,
                    'notes'  => $notes !== '' ? $notes : null,
                ],
            ]));
        }

        DB::transaction(function () use ($order, $orderData, $date, $modelData, $reason, $notes, $isRefundToOriginalPayment, $staffMode) {
            $this->update($order, $orderData);
            SendOrderToWarehouse::forgetOtherWarehouseHold($order);

            $this->cancelTransactions($order, $date);

            ReopenPartnerShoppingListItemsOfTransactions::run($order->transactions()->pluck('id')->all());
            FillToOrder::make()->dismissForCancelledOrder($order);
            $this->releaseOwnToProduceLines($order);

            /** A bank fee we absorbed and a PastPay reservation were never received, so they are cancelled rather than given back */
            $neverReceivedPayments = $order->absorbedBankFeePayments()->concat($order->pastpayReservationPayments());
            foreach ($neverReceivedPayments as $neverReceivedPayment) {
                CancelPayment::make()->handle($neverReceivedPayment);
            }
            if ($neverReceivedPayments->isNotEmpty()) {
                $order->refresh();
            }

            /** A cancelled pre-order may keep its deposit (HELP-3432): only the rest goes back */
            $refundAmount = round(min((float)$order->payment_amount, (float)Arr::get($modelData, 'refund_amount', $order->payment_amount)), 2);

            if ($refundAmount > 0) {
                /** Only what the cards can take back goes to them; the rest is store credit and the customer is emailed about it. The card part is the latest credit, so a refund that fails can still email it */
                $toCard = $isRefundToOriginalPayment ? round(min($refundAmount, self::cardRefundableLeft($order)), 2) : 0;
                foreach ([[round($refundAmount - $toCard, 2), false], [$toCard, true]] as [$creditAmount, $isToCard]) {
                    if ($creditAmount > 0) {
                        StoreCreditTransaction::make()->action($order->customer, [
                            'amount' => $creditAmount,
                            'type'   => CreditTransactionTypeEnum::MONEY_BACK,
                            'reason' => CreditTransactionReasonEnum::ORDER_CANCELLED,
                            'notes'  => $this->getCreditTransactionNotes($order, $reason, $notes, $isToCard),
                        ], notifyCustomer: !$isToCard);
                    }
                }


                $paymentAccountShop = PaymentAccountShop::where('shop_id', $order->shop_id)->where('type', 'account')->where('state', 'active')->first();

                $paymentData = [
                    'reference'               => 'cu-'.$order->customer->id.'-return-bal-'.Str::random(10),
                    'amount'                  => -$refundAmount,
                    'status'                  => PaymentStatusEnum::SUCCESS,
                    'payment_account_shop_id' => $paymentAccountShop->id,
                    'state'                   => PaymentStateEnum::COMPLETED,
                    'type'                    => PaymentTypeEnum::REFUND
                ];


                $payment = StorePayment::make()->action($order->customer, $paymentAccountShop->paymentAccount, $paymentData);

                AttachPaymentToOrder::make()->action($order, $payment, [
                    'amount' => $payment->amount
                ]);

                $sharedInvoice = $order->sharedBillingInvoice();
                if ($sharedInvoice) {
                    $this->creditSharedInvoice($order, $sharedInvoice, $payment);
                }

                if ($toCard > 0) {
                    $this->setAsideFinishedInvoiceExcessRefund($order);
                    RefundExcessToCard::dispatchIfRefund($order, $toCard, $staffMode);
                }
            }

            /** Cancelled from the order itself rather than its pre-order panel: the goods kept for it go back on sale */
            $preOrder = $order->preOrder;
            if ($preOrder && in_array($preOrder->state, PreOrderStateEnum::open())) {
                $wasHoldingStock = in_array($preOrder->state, PreOrderStateEnum::holdingStock());
                $preOrder->update(['state' => PreOrderStateEnum::CANCELLED, 'cancelled_at' => $date]);
                if ($wasHoldingStock) {
                    HydratePreOrderReservedStock::run(HydratePreOrderReservedStock::make()->orgStockIds($preOrder));
                }
            }

            $deliveryNotes = $order->deliveryNotes;
            foreach ($deliveryNotes as $deliveryNote) {
                if ($deliveryNote->state != DeliveryNoteStateEnum::CANCELLED) {
                    CancelDeliveryNote::make()->action($deliveryNote, null, false, createReturn: true);
                }
            }
        });

        if ($staffMode && Arr::get($modelData, 'save_for_customer')) {
            UpdateCustomer::make()->action($order->customer, ['excess_refund_mode' => $staffMode]);
        }

        if ($oldState == OrderStateEnum::CREATING) {
            CustomerHydrateBasket::run($order->customer_id);
        }

        $this->orderHydrators($order);
        $this->orderHandlingHydrators($order, $oldState);
        $this->orderHandlingHydrators($order, OrderStateEnum::CANCELLED);

        $this->refreshTrafficSourceStats($order);

        if ($order->shop->type == ShopTypeEnum::DROPSHIPPING && app()->isProduction()) {
            if ($order->customerSalesChannel?->user) {
                match ($order->customerSalesChannel->platform->type) {
                    PlatformTypeEnum::SHOPIFY => CloseFulfillOrderToShopify::run($order),
                    PlatformTypeEnum::TIKTOK => CancelFulfillOrderTiktok::run($order),
                    PlatformTypeEnum::ALLEGRO => CancelFulfillOrderAllegro::run($order),
                    PlatformTypeEnum::WIX => CancelFulfillOrderWix::run($order),
                    default => null,
                };
            } elseif ($order->customerSalesChannel?->platform?->type !== PlatformTypeEnum::MANUAL) {
                UpdateOrder::run($order, [
                    'public_notes' => __('We\'re unable update order to customer\'s sales channel due to their sales channel are not found or already deleted.')
                ]);
            }
        }


        return $order;
    }

    /**
     * Every line not already gone out goes with the order, whatever stage it had reached (INI-123).
     */
    public function cancelTransactions(Order $order, Carbon $date): void
    {
        $transactions = $order->transactions()
            ->whereNotIn('state', [TransactionStateEnum::CANCELLED, TransactionStateEnum::DISPATCHED])
            ->get();

        /** @var Transaction $transaction */
        foreach ($transactions as $transaction) {
            $transaction->update([
                'state'              => TransactionStateEnum::CANCELLED,
                'cancelled_at'       => $date,
                'quantity_cancelled' => $transaction->quantity_ordered,
            ]);
        }

        OrderHydrateTransactions::run($order);
    }

    /**
     * TrafficSourceHydrateCustomers re-sums the orders and invoices of every customer a traffic source
     * is credited with, and cancelling this order changes this customer's totals, so every source
     * crediting either the order or the customer holds a stale figure until it is rehydrated.
     *
     * The pivot attribution rows themselves are preserved as an audit trail of what originally
     * acquired the order.
     *
     * ponytail: the extra delay keeps this from reading the customer's rollups before the order
     * hydrators above have written them. Chain it after CustomerHydrateOrderStats if queue depth ever
     * makes a fixed offset unreliable.
     */
    private function refreshTrafficSourceStats(Order $order): void
    {
        $trafficSources = $order->trafficSources
            ->merge($order->customer?->trafficSources ?? [])
            ->unique('id');

        foreach ($trafficSources as $trafficSource) {
            TrafficSourceHydrateCustomers::dispatch($trafficSource)->delay($this->hydratorsDelay + 120);
        }
    }

    private function getCancellationReason(array $modelData): ?OrderCancellationReasonEnum
    {
        $reason = Arr::get($modelData, 'cancellation_reason');

        if ($reason instanceof OrderCancellationReasonEnum) {
            return $reason;
        }

        return OrderCancellationReasonEnum::tryFrom((string)$reason);
    }

    /**
     * Staff's choice for this order, else the customer's setting, else the shop's, decides whether the money goes back
     * to the card, which only a card payment refundable by API can take; anything else stays as store credit and the
     * customer is told about it.
     */
    public static function isRefundToCard(Order $order, ?string $staffMode = null): bool
    {
        return ($staffMode ?? RefundExcessToCard::effectiveSetting($order)[0]) === 'refund'
            && !in_array(Arr::get($order->data, 'excess_refund.state'), ['pending', 'unknown'], true)
            && self::hasCardRefundableByApi($order);
    }

    public static function cardRefundableLeft(Order $order): float
    {
        return round(self::cardPayments($order)->sum(fn (Payment $payment) => max(0, (float) $payment->amount - RefundPaymentByApi::alreadyRefunded($payment))), 2);
    }

    public static function hasCardRefundableByApi(Order $order): bool
    {
        return self::cardPayments($order)->isNotEmpty();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Payment>
     */
    private static function cardPayments(Order $order): \Illuminate\Support\Collection
    {
        return $order->payments()
            ->where('payments.type', PaymentTypeEnum::PAYMENT)
            ->where('payments.status', PaymentStatusEnum::SUCCESS)
            ->whereNot('payments.state', PaymentStateEnum::CANCELLED)
            ->get()
            ->filter(fn (Payment $payment) => RefundPaymentByApi::canRefundByApi($payment->paymentAccount?->type?->value, $payment->reference))
            ->values();
    }

    /**
     * An invoice deleted before the cancel may have left its excess refund record, which would stop the money of the
     * cancel going back to the card. A refund still unconfirmed keeps its record, so nothing is refunded twice.
     */
    private function setAsideFinishedInvoiceExcessRefund(Order $order): void
    {
        $data = $order->refresh()->data ?? [];
        if (!in_array(Arr::get($data, 'excess_refund.state'), ['refunded', 'kept_as_credit', 'failed'], true)) {
            return;
        }

        $data['invoice_excess_refund'] = Arr::pull($data, 'excess_refund');
        $this->update($order, ['data' => $data]);
    }

    private function getCreditTransactionNotes(Order $order, ?OrderCancellationReasonEnum $reason, string $notes, bool $isRefundToOriginalPayment): string
    {
        $outcome = $isRefundToOriginalPayment
            ? 'Money to be refunded to the original payment method.'
            : 'Money returned as store credit.';

        $explanation = rtrim(
            collect([$reason?->label(), $notes])->filter()->implode('. '),
            " \t\n."
        );

        if ($explanation === '') {
            return "Order #$order->reference cancelled. $outcome";
        }

        return "Order #$order->reference cancelled: $explanation. $outcome";
    }

    public function rules(): array
    {
        return [
            'cancellation_reason' => ['sometimes', 'nullable', Rule::enum(OrderCancellationReasonEnum::class)],
            'cancellation_notes'  => ['sometimes', 'nullable', 'string', 'max:4000'],
            'refund_instead'      => ['sometimes', 'nullable', Rule::in(['refund', 'credit'])],
            'save_for_customer'   => ['sometimes', 'boolean'],
            ...($this->asAction ? ['refund_amount' => ['sometimes', 'numeric', 'min:0']] : []),
        ];
    }

    /**
     * HELP-4853. A pre-order invoiced with the rest of its basket comes off that invoice with a
     * credit note for exactly the money given back, settled by that money. The note belongs to the
     * pre-order's order, so the in-stock order and its payments are untouched.
     */
    private function creditSharedInvoice(Order $order, Invoice $invoice, Payment $moneyBack): void
    {
        $refundAmount = round(abs((float)$moneyBack->amount), 2);
        $ratio        = (float)$order->total_amount > 0 ? min(1, $refundAmount / (float)$order->total_amount) : 1;

        $refund = StoreRefund::make()->action($invoice, []);
        $refund->update([
            'order_id' => $order->id,
            'data'     => array_merge($refund->data ?? [], ['credit_note_amount' => $refundAmount]),
        ]);

        $lines     = $invoice->invoiceTransactions()->where('order_id', $order->id)->orderBy('id')->get();
        $target    = round((float)$lines->sum('net_amount') * $ratio, 2);
        $credited  = 0.0;
        $lastIndex = $lines->keys()->last();
        foreach ($lines as $index => $invoiceTransaction) {
            $netAmount = $index === $lastIndex
                ? round($target - $credited, 2)
                : round((float)$invoiceTransaction->net_amount * $ratio, 2);
            $credited  = round($credited + $netAmount, 2);
            if (abs($netAmount) >= 0.01) {
                StoreRefundInvoiceTransaction::make()->action($refund, $invoiceTransaction, ['net_amount' => $netAmount]);
            }
        }

        $refund = FinaliseRefund::make()->action($refund->refresh(), []);
        $refund->payments()->attach($moneyBack);
        UpdateInvoicePaymentState::run($refund);
    }

    public function afterValidator(Validator $validator): void
    {
        $order = $this->order;
        if ($order->state === OrderStateEnum::CANCELLED) {
            $validator->errors()->add('messages', __('Order is already cancelled.'));
        } elseif (in_array($order->state, [OrderStateEnum::DISPATCHED, OrderStateEnum::FINALISED])) {
            $validator->errors()->add('messages', __("Cannot cancel an order in ':state' state.", ['state' => OrderStateEnum::labels()[$order->state->value]]));
        } elseif ($order->invoices()->count() > 0) {
            $validator->errors()->add('messages', __('Cannot cancel an order with invoices. Please delete the invoices first.'));
        } elseif ($order->isPastpayAlreadyInvoiced()) {
            $validator->errors()->add('messages', __('PastPay already has an invoice for this order. Cancel it with PastPay first, then cancel the PastPay payment in Aiku, and then cancel the order.'));
        } elseif (!$this->asAction && in_array($order->preOrder?->state, PreOrderStateEnum::open(), true)) {
            $validator->errors()->add('messages', __('This is a pre-order: cancel it from the pre-order panel, so the refund and any deposit follow the terms the customer accepted.'));
        }

        $deliveryNotes = $order->deliveryNotes()->get();
        if ($deliveryNotes->count() > 0) {
            /** @var \App\Models\Dispatching\DeliveryNote $deliveryNote */
            foreach ($deliveryNotes as $deliveryNote) {
                if ($deliveryNote->state === DeliveryNoteStateEnum::DISPATCHED) {
                    $validator->errors()->add('messages', __('Cannot cancel an order with dispatched delivery notes. Please cancel the delivery notes first.'));
                }
            }
        }
    }

    public function action(Order $order, array $modelData = []): Order
    {
        $this->asAction = true;
        $this->order    = $order;
        $this->initialisationFromShop($order->shop, $modelData);

        return $this->handle($order, $this->validatedData);
    }

    public function asController(Order $order, ActionRequest $request): Order
    {
        $this->order = $order;
        $this->initialisationFromShop($order->shop, $request);

        return $this->handle($order, $this->validatedData);
    }

    /**
     * A To Produce line raised for the order's own shortfall is not needed once the order is cancelled. Nobody would
     * close it: an untouched one is dismissed, one already on a job becomes a plain restock line, which the job
     * closes when it is received (INI-762). Untouched automatic jobs are taken back first, as for fill lines.
     */
    private function releaseOwnToProduceLines(Order $order): void
    {
        $ownLines = fn () => PartnerShoppingListItem::whereIn('transaction_id', $order->transactions()->select('id'))
            ->whereNull('partner_organisation_id')
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->get();

        rescue(fn () => AssignToProduceLinesAutomatically::make()->takeBackUntouched($order, $ownLines()->pluck('transaction_id')->unique()->values()->all(), true));
        $lines = $ownLines();

        foreach ($lines as $line) {
            $line->update($line->job_order_id
                ? ['transaction_id' => null]
                : ['state' => ShoppingListItemStateEnum::DISMISSED, 'dismiss_reason' => 'order cancelled', 'dismissed_at' => now()]);
        }
    }
}
