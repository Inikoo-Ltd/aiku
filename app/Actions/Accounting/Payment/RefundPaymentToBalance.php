<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 30 Sept 2025 12:49:19 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Payment;

use App\Actions\Accounting\CreditTransaction\StoreCreditTransaction;
use App\Actions\Accounting\Invoice\AttachPaymentToInvoice;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateCreditTransactions;
use App\Actions\Ordering\Order\AttachPaymentToOrder;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Accounting\CreditTransaction;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class RefundPaymentToBalance extends OrgAction
{
    use WithActionUpdate;


    private Payment $payment;


    /**
     * @throws \Throwable
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(Payment $payment, array $modelData): Payment|array
    {
        /** @var PaymentAccountShop $paymentAccountShop */
        $paymentAccountShop = $payment->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first();

        $refundAmount = -Arr::get($modelData, 'amount');

        $invoice = null;
        if (Arr::has($modelData, 'invoice_id')) {
            $invoice = Invoice::find(Arr::get($modelData, 'invoice_id'));
        }

        return DB::transaction(function () use ($refundAmount, $payment, $paymentAccountShop, $invoice) {
            $payment = self::lockForRefund($payment, $invoice, $refundAmount);
            if (!$invoice && RefundPaymentByApi::creditRefundableLeft($payment) > 0) {
                throw ValidationException::withMessages(['amount' => __('The money of this payment is already in the customer credit')]);
            }
            $order = $invoice ? null : self::lockOrderToRefundWithoutInvoice($payment, $refundAmount);

            $refundPayment = StorePayment::make()->action($payment->customer, $paymentAccountShop->paymentAccount, [
                'amount'              => $refundAmount,
                'reference'           => 'ref-bal-'.Str::ulid(),
                'status'              => PaymentStatusEnum::SUCCESS->value,
                'state'               => PaymentStateEnum::COMPLETED->value,
                'type'                => PaymentTypeEnum::REFUND,
                'original_payment_id' => $payment->id
            ]);

            StoreCreditTransaction::make()->action($refundPayment->customer, [
                'payment_id' => $refundPayment->id,
                'amount'     => -$refundAmount,
                'date'       => now(),
                'type'       => CreditTransactionTypeEnum::PAY_RETURN,
                'notes'      => $invoice?->order ? 'Refund for order #'.$invoice->order->reference.'. Money returned as store credit.' : null,
            ]);
            CustomerHydrateCreditTransactions::run($refundPayment->customer_id);

            $this->update($payment, [
                'total_refund' => $payment->total_refund - $refundAmount,
                'with_refund'  => true
            ]);

            if ($invoice) {
                AttachPaymentToInvoice::make()->action($invoice, $refundPayment, []);
                if ($invoice->order) {
                    AttachPaymentToOrder::make()->action($invoice->order, $refundPayment, []);
                }
            } elseif ($order) {
                AttachPaymentToOrder::make()->action($order, $refundPayment, []);
            }

            return $refundPayment;
        });
    }

    /**
     * A refund with no refund invoice of a payment that pays live orders can only take what an order was paid over
     * its total, and it lowers that order, so the same money is not left on the order to be refunded again.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function lockOrderToRefundWithoutInvoice(Payment $payment, float $amount): ?Order
    {
        $amount = round(abs($amount), 2);
        $orders = Order::whereIn('id', $payment->orders()->select('orders.id'))
            ->where('state', '!=', OrderStateEnum::CANCELLED)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($orders->isEmpty()) {
            return null;
        }

        $order = $orders->first(fn (Order $order) => RefundPaymentByApi::orderExcess($order) >= $amount);
        if (!$order) {
            throw ValidationException::withMessages(['amount' => __('This payment pays order :reference, paid :excess over its total: refund more against a refund invoice, or cancel the order', [
                'reference' => $orders->first()->reference,
                'excess'    => number_format(RefundPaymentByApi::orderExcess($orders->first()), 2),
            ])]);
        }

        return $order;
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function lockForRefund(Payment $payment, ?Invoice $invoice, float $amount): Payment
    {
        $amount  = round(abs($amount), 2);
        $payment = Payment::lockForUpdate()->findOrFail($payment->id);

        if ($payment->type !== PaymentTypeEnum::PAYMENT) {
            throw ValidationException::withMessages(['amount' => __('Only a payment can be refunded, not a refund')]);
        }

        if ($payment->state === PaymentStateEnum::CANCELLED) {
            throw ValidationException::withMessages(['amount' => __('A cancelled payment cannot be refunded')]);
        }

        if ($payment->paymentAccount->type === PaymentAccountTypeEnum::BANK_FEE) {
            throw ValidationException::withMessages(['amount' => __('A bank fee we absorbed was never received, so it cannot be refunded')]);
        }

        if (CreditTransaction::where('payment_id', $payment->id)->where('type', CreditTransactionTypeEnum::TOP_UP)->exists()) {
            throw ValidationException::withMessages(['amount' => __('This payment went to the customer credit: take the money from the credit instead')]);
        }

        if ($payment->status !== PaymentStatusEnum::SUCCESS) {
            throw ValidationException::withMessages(['amount' => __('Only a successful payment can be refunded, this one is :state', ['state' => PaymentStateEnum::labels()[$payment->state->value] ?? $payment->state->value])]);
        }

        if ($amount > round((float) $payment->amount - RefundPaymentByApi::alreadyRefunded($payment), 2)) {
            throw ValidationException::withMessages(['amount' => __('The amount is more than is left to refund on this payment')]);
        }

        if (!$invoice) {
            return $payment;
        }

        if ((int) $invoice->customer_id !== (int) $payment->customer_id) {
            throw ValidationException::withMessages(['invoice_id' => __('The invoice belongs to another customer')]);
        }

        if ($invoice->order_id) {
            Order::lockForUpdate()->findOrFail($invoice->order_id);
        }

        AttachPaymentToInvoice::lockRefundToPay($invoice, $amount);

        return $payment;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "crm.{$this->payment->shop_id}.edit",
            "accounting.{$this->payment->organisation_id}.edit",
        ]);
    }

    public function rules(): array
    {
        return [
            'amount'     => ['required', 'numeric', 'gt:0', 'lte:'.$this->payment->amount - $this->payment->total_refund],
            'invoice_id' => [
                'sometimes',
                'nullable',
                Rule::exists('invoices', 'id')
                    ->where('customer_id', $this->payment->customer_id)
            ]
        ];
    }


    /**
     * @throws \Throwable
     * @throws \Illuminate\Validation\ValidationException
     */
    public function asController(Payment $payment, ActionRequest $request): Payment
    {
        $this->payment = $payment;
        $this->initialisation($payment->organisation, $request);

        return $this->handle($payment, $this->validatedData);
    }
}
