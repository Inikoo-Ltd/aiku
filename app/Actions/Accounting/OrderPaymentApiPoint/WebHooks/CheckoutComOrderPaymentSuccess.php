<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 07 May 2025 12:38:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\OrderPaymentApiPoint\WebHooks;

use App\Actions\Accounting\OrderPaymentApiPoint\UpdateOrderPaymentApiPoint;
use App\Actions\Accounting\Payment\StorePayment;
use App\Actions\Accounting\WithCheckoutCom;
use App\Actions\DevOps\SendDeveloperAlert;
use App\Actions\IrisAction;
use App\Actions\Ordering\PreOrder\GetOrderAmountToPayNow;
use App\Actions\Ordering\Order\AttachPaymentToOrder;
use App\Actions\Ordering\Order\Traits\WithPayAndSubmitOrder;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Retina\Dropshipping\Orders\SettleRetinaOrderWithBalance;
use App\Actions\Retina\Dropshipping\Orders\WithRetinaOrderPlacedRedirection;
use App\Enums\Accounting\OrderPaymentApiPoint\OrderPaymentApiPointStateEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Accounting\OrderPaymentApiPoint;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;

class CheckoutComOrderPaymentSuccess extends IrisAction
{
    use AsAction;
    use WithCheckoutCom;
    use WithRetinaOrderPlacedRedirection;
    use WithPayAndSubmitOrder;

    public const int PENDING_PAYMENT_WAIT_MINUTES = 10;


    /**
     * @throws \Throwable
     */
    public function handle(OrderPaymentApiPoint $orderPaymentApiPoint, array $modelData): array
    {
        if ($orderPaymentApiPoint->state == OrderPaymentApiPointStateEnum::SUCCESS) {
            return [
                'status'   => 'success',
                'success'  => true,
                'reason'   => 'Order paid successfully',
                'order'    => $orderPaymentApiPoint->order,
                'order_id' => $orderPaymentApiPoint->order->id,

            ];
        }

        $paymentAccountShopID = Arr::get($orderPaymentApiPoint->data, 'payment_methods.checkout');
        $paymentAccountShop   = PaymentAccountShop::find($paymentAccountShopID);

        $checkoutComPayment = $this->getCheckOutPayment(
            $paymentAccountShop,
            $modelData['cko-payment-id']
        );

        $status = Arr::get($checkoutComPayment, 'status');

        $paymentApiPointId = Arr::get($checkoutComPayment, 'metadata.api_point_id');
        if (!Arr::get($checkoutComPayment, 'error') && $paymentApiPointId != $orderPaymentApiPoint->id) {
            return [
                'status'   => 'failure',
                'success'  => false,
                'reason'   => __('The payment does not belong to this order.'),
                'order'    => $orderPaymentApiPoint->order,
                'order_id' => $orderPaymentApiPoint->order->id,
            ];
        }

        if (in_array($status, self::CHECKOUT_COM_FAILURE_STATUSES)) {
            CheckoutComOrderPaymentFailure::make()->processFailure($orderPaymentApiPoint, $checkoutComPayment);

            return [
                'status'   => 'failure',
                'success'  => false,
                'reason'   => $this->getFailureMessage($status),
                'order'    => $orderPaymentApiPoint->order,
                'order_id' => $orderPaymentApiPoint->order->id,
            ];
        }

        if (in_array($status, self::CHECKOUT_COM_CAPTURED_STATUSES)) {
            return $this->processSuccessfulPayment($orderPaymentApiPoint, $paymentAccountShop, $checkoutComPayment);
        }

        /** Anything else (API error, Pending, Authorized-before-capture, unknown) waits for the
         * capture webhook: money must be captured before the order is marked as paid */
        if (!Arr::get($checkoutComPayment, 'error')) {
            $this->rememberPendingPayment($orderPaymentApiPoint, $modelData['cko-payment-id'], Arr::get($checkoutComPayment, 'source.type'));
        }

        return [
            'status'         => 'pending',
            'success'        => false,
            'reason'         => __('Your payment is still being confirmed. Your order will be submitted automatically once the payment is confirmed.'),
            'order'          => $orderPaymentApiPoint->order,
            'order_id'       => $orderPaymentApiPoint->order->id,
            'cko_payment_id' => $modelData['cko-payment-id'],
        ];
    }

    /**
     * Checkout.com can take about a minute to capture a payment the customer has already made.
     * A checkout page reloaded in that minute used to offer the card form again and the customer
     * paid twice (PRE-170), so the payment is remembered on its api point and the page waits for it.
     */
    public function rememberPendingPayment(OrderPaymentApiPoint $orderPaymentApiPoint, string $checkoutComPaymentId, ?string $sourceType = null): void
    {
        if (Arr::get($orderPaymentApiPoint->data, 'pending_payment.id') == $checkoutComPaymentId) {
            return;
        }

        UpdateOrderPaymentApiPoint::run($orderPaymentApiPoint, [
            'data' => [
                'pending_payment' => [
                    'id'     => $checkoutComPaymentId,
                    'at'     => now()->toIso8601String(),
                    'method' => $sourceType ? strtolower($sourceType) : null,
                ]
            ]
        ]);
    }

    /**
     * The payment a checkout page must wait for instead of taking a new one. A declined payment
     * moves its api point out of in process, and one that never captures stops counting after
     * PENDING_PAYMENT_WAIT_MINUTES so the customer is not locked out of paying.
     */
    public function pendingPaymentId(Order $order): ?string
    {
        $pendingPayment = $this->rememberedPendingPayment($order);

        if (!$pendingPayment || $this->isPastPendingPaymentWait($pendingPayment)) {
            return null;
        }

        return $pendingPayment['id'];
    }

    /**
     * A PayPal payment funded from a bank can stay pending for a week and then be captured. Once the
     * wait runs out the checkout page tells the customer that paying another way now pays twice
     * (AWD209712 paid again by card and the PayPal money was captured a week later).
     */
    public function hasPayPalPaymentPendingPastWait(Order $order): bool
    {
        $pendingPayment = $this->rememberedPendingPayment($order);

        return $pendingPayment
            && Arr::get($pendingPayment, 'method') === 'paypal'
            && $this->isPastPendingPaymentWait($pendingPayment);
    }

    private function rememberedPendingPayment(Order $order): ?array
    {
        return Arr::get(
            $order->orderPaymentApiPoint()
                ->where('state', OrderPaymentApiPointStateEnum::IN_PROCESS)
                ->whereNotNull('data->pending_payment')
                ->latest('id')
                ->first()?->data,
            'pending_payment'
        );
    }

    private function isPastPendingPaymentWait(array $pendingPayment): bool
    {
        return Carbon::parse($pendingPayment['at'])->lt(now()->subMinutes(self::PENDING_PAYMENT_WAIT_MINUTES));
    }

    /**
     * Nothing stops Checkout.com capturing a second payment for an order that owed nothing (two
     * tabs, or paid again after the wait ran out): it is booked, and staff are told to refund it
     * instead of waiting for the customer to find it on their bank statement (PRE-170).
     */
    private function alertOrderPaidTwice(Order $order, array $paymentData, ?int $paymentId): void
    {
        $message = 'Order '.$order->reference.' ('.$order->id.') was already paid in full and another card payment of '
            .$paymentData['amount'].' '.$order->currency->code.' ('.$paymentData['reference'].') was captured: refund it to the customer'
            .rescue(fn () => $paymentId ? ' with Refund by Checkout.com on its payment page: '.route('grp.org.accounting.payments.show', [$order->organisation->slug, $paymentId]) : '.', '.', false);

        try {
            Sentry::captureMessage($message);
            SendDeveloperAlert::dispatch('💸 **Order paid twice by card** 💸', $message)->afterCommit();
        } catch (\Throwable $e) {
            Sentry::captureException($e);
        }
    }

    /**
     * A card form charges the price it was opened with. The paid order is left short when that price
     * no longer stands at capture, for one of two reasons the alert tells apart, because who settles
     * differs. The balance taken off the card amount is not held, so another order can spend it first
     * (PRE-176): staff settle it, the customer paid as instructed. Or the amount to pay went up after
     * the form was opened, on a page that missed the reload (AR27712 changed its address from Ireland
     * to Northern Ireland, which added VAT): the customer owes the difference. A form whose price was
     * not kept (a staff payment link) gets neither claim.
     */
    private function alertOrderLeftShort(Order $order, array $paymentData, OrderPaymentApiPoint $orderPaymentApiPoint, float $amountDueBeforePayment): void
    {
        try {
            $shortfall = GetOrderAmountToPayNow::run($order);
            if ($shortfall <= 0) {
                return;
            }

            $currencyCode = $order->currency->code;
            $pricedTotal  = Arr::get($orderPaymentApiPoint->data, 'priced.total');
            $pricedCard   = Arr::get($orderPaymentApiPoint->data, 'priced.card');

            $cause = match (true) {
                $pricedTotal !== null && round($amountDueBeforePayment - $pricedTotal, 2) > 0 => 'the amount to pay went up from '.number_format($pricedTotal, 2, '.', '').' to '.number_format($amountDueBeforePayment, 2, '.', '').' '.$currencyCode
                    .' after the card form was opened (address, tax or basket change). The customer owes the difference.',
                $pricedTotal !== null && round($pricedTotal - $pricedCard, 2) > 0 => 'the balance checkout counted on was spent elsewhere before the capture. Settle it for the customer.',
                default => 'either the amount to pay went up after the card form was opened, or the balance checkout counted on was spent elsewhere. Check which before settling it.',
            };

            $message = 'Order '.$order->reference.' ('.$order->id.') was paid '.$paymentData['amount'].' '.$currencyCode.' by card ('.$paymentData['reference']
            .') as checkout asked, but is still short '.$shortfall.' '.$currencyCode.': '.$cause;

            Sentry::captureMessage($message);
            SendDeveloperAlert::dispatch('🪙 **Card paid order left short** 🪙', $message)->afterCommit();
        } catch (\Throwable $e) {
            Sentry::captureException($e);
        }
    }

    /**
     * @throws \Throwable
     */
    public function processSuccessfulPayment(OrderPaymentApiPoint $orderPaymentApiPoint, PaymentAccountShop $paymentAccountShop, array $checkoutComPayment): array
    {
        $amount = Arr::get($checkoutComPayment, 'amount', 0) / 100;

        $paymentData = [
            'reference'               => Arr::get($checkoutComPayment, 'id'),
            'amount'                  => $amount,
            'status'                  => PaymentStatusEnum::SUCCESS,
            'state'                   => PaymentStateEnum::COMPLETED,
            'type'                    => PaymentTypeEnum::PAYMENT,
            'payment_account_shop_id' => $paymentAccountShop->id,
            'api_point_type'          => class_basename($orderPaymentApiPoint),
            'api_point_id'            => $orderPaymentApiPoint->id,
            'source'                  => Arr::get($checkoutComPayment, 'source'),
        ];


        $paymentStored = false;

        $storedPaymentId = null;

        $amountDueBeforePayment = 0.0;

        $order = DB::transaction(function () use ($orderPaymentApiPoint, $paymentAccountShop, $paymentData, &$paymentStored, &$storedPaymentId, &$amountDueBeforePayment) {
            /** @var OrderPaymentApiPoint $orderPaymentApiPoint locked to stop the client callback, the redirect and the webhook processing the same payment twice */
            $orderPaymentApiPoint = OrderPaymentApiPoint::lockForUpdate()->find($orderPaymentApiPoint->id);

            $paymentAlreadyStored = Payment::where('payment_account_shop_id', $paymentAccountShop->id)
                ->where('reference', $paymentData['reference'])
                ->where('status', '!=', PaymentStatusEnum::FAIL)
                ->exists();

            if ($paymentAlreadyStored) {
                return $orderPaymentApiPoint->order;
            }

            $payment = StorePayment::make()->action($orderPaymentApiPoint->order->customer, $paymentAccountShop->paymentAccount, $paymentData);
            $paymentStored   = true;
            $storedPaymentId = $payment->id;

            $order = $orderPaymentApiPoint->order;

            $amountDueBeforePayment = GetOrderAmountToPayNow::run($order);

            AttachPaymentToOrder::make()->action($order, $payment, [
                'amount' => $payment->amount
            ]);


            if ($order->total_amount > $order->payment_amount && $order->customer->balance > 0) {
                SettleRetinaOrderWithBalance::run($order);
            }

            UpdateOrderPaymentApiPoint::run(
                $orderPaymentApiPoint,
                [
                    'state'        => OrderPaymentApiPointStateEnum::SUCCESS,
                    'processed_at' => now(),
                    'data'         => [
                        'payment_id' => $payment->id,
                    ]
                ]
            );


            $order->refresh();

            return $order;
        });

        if ($paymentStored && round($order->payment_amount - $amount, 2) >= round($order->total_amount, 2)) {
            $this->alertOrderPaidTwice($order, $paymentData, $storedPaymentId);
        }

        if ($paymentStored && $order->state == OrderStateEnum::CREATING) {
            $this->alertOrderLeftShort($order, $paymentData, $orderPaymentApiPoint, $amountDueBeforePayment);
        }

        /** Submit runs AFTER the payment transaction commits: a submit failure must never roll
         * back the payment record — that 422s the webhook, checkout.com retries for hours and
         * the customer retries paying. Failed submit = paid order in basket, so staff are alerted
         * in the developer alerts: Sentry alone left GB581687 unseen for 35 hours (INI-590).
         * The order row lock serialises racing submitters (client callback vs webhook): the
         * loser re-reads the state as submitted and skips instead of failing on duplicates. */
        if ($order->state == OrderStateEnum::CREATING) {
            try {
                $order = DB::transaction(function () use ($order) {
                    $lockedOrder = Order::lockForUpdate()->find($order->id);

                    if ($lockedOrder->state == OrderStateEnum::CREATING) {
                        return SubmitOrder::run($lockedOrder);
                    }

                    return $lockedOrder;
                });
            } catch (\Throwable $e) {
                Sentry::captureException($e);
                try {
                    $this->alertPaidOrderNotSubmitted($order, $e);
                } catch (\Throwable $alertException) {
                    Sentry::captureException($alertException);
                }
            }
        } elseif ($order->state == OrderStateEnum::CANCELLED) {
            Sentry::captureMessage(
                'Captured checkout.com payment recorded on cancelled order '.$order->id.' — refund may be needed'
            );
        }

        /** An order already submitted to be paid by bank, or submitted by a racing pay-by-bank
         * while this payment was being stored, is paid now and must go to the warehouse (HELP-4633). */
        $order->refresh();
        if ($order->state == OrderStateEnum::SUBMITTED && $order->pay_status == OrderPayStatusEnum::PAID) {
            try {
                DB::transaction(function () use ($order) {
                    $lockedOrder = Order::lockForUpdate()->find($order->id);

                    if ($lockedOrder->state == OrderStateEnum::SUBMITTED) {
                        SendOrderToWarehouse::make()->action($lockedOrder, []);
                    }
                });
                $order->refresh();
            } catch (\Throwable $e) {
                Sentry::captureException($e);
            }
        }

        return [
            'status'   => 'success',
            'success'  => true,
            'reason'   => 'Order paid successfully',
            'order'    => $order,
            'order_id' => $order->id,

        ];
    }


    public function rules(): array
    {
        return [
            'cko-payment-id' => ['required', 'string'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(OrderPaymentApiPoint $orderPaymentApiPoint, ActionRequest $request): array
    {
        $this->initialisation($request);

        return $this->handle($orderPaymentApiPoint, $this->validatedData);
    }

}
