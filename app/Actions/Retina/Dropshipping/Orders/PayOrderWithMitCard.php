<?php

/*
 * author Arya Permana - Kirin
 * created on 02-07-2025-17h-39m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\Dropshipping\Orders;

use App\Actions\Accounting\Payment\CheckoutCom\ProcessCheckoutComPaymentGatewayLog;
use App\Actions\Accounting\Payment\StorePayment;
use App\Actions\Accounting\WithCheckoutCom;
use App\Actions\Ordering\Order\AttachPaymentToOrder;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Accounting\PaymentAccountShop\PaymentAccountShopStateEnum;
use App\Models\Accounting\MitSavedCard;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Ordering\Order;
use Checkout\CheckoutApiException;
use Checkout\Payments\Request\PaymentRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;
use Throwable;

class PayOrderWithMitCard
{
    use AsAction;
    use WithCheckoutCom;

    /** The money may have been taken: never charge another card, the capture webhook records the payment */
    public const string STATUS_UNKNOWN = 'unknown';
    public const int SEARCH_DELAY_MINUTES = 10;


    /**
     * @throws \Checkout\CheckoutArgumentException
     */
    public function handle(Order $order, MitSavedCard $mitSavedCard): array
    {
        if ($mitSavedCard->state != 'success') {
            return [];
        }

        $paymentAccountShop = $this->checkoutPaymentAccountShop($order);


        $secretKey = $paymentAccountShop->getCredentials()[1];


        /** Round to cents: raw float subtraction of the DB decimals yields values like
         * 0.039999999999999 which StorePayment's decimal:0,2 rule rejects */
        $toPay = round($order->total_amount - $order->payment_amount, 2);

        if ($toPay < 0) {
            $toPay = 0;
        }

        $toPay = (int)round($toPay * 100);


        if ($toPay == 0) {
            return [
                'status' => 'ok',
            ];
        }

        $channelID = $paymentAccountShop->getCheckoutComChannel();


        $request                        = new PaymentRequest();
        $request->source                = [
            'type' => 'id',
            'id'   => Arr::get($mitSavedCard->data, 'payment.source.id'),
        ];
        $request->processing_channel_id = $channelID;

        $request->amount              = $toPay;
        $request->currency            = $order->currency->code;
        $request->reference           = $order->reference;
        $request->payment_type        = 'Unscheduled';
        $request->merchant_initiated  = true;
        $request->previous_payment_id = $mitSavedCard->token;
        $request->processing          = [
            'merchant_initiated_reason' => 'delayed_charge'
        ];

        $request->metadata = [
            'origin'      => 'aiku',
            'operation'   => 'mit',
            'order_id'    => $order->id,
            'environment' => app()->environment(),
            'server'      => config('app.server_name') ?? ''
        ];

        try {
            $response = $this->requestMitPayment($secretKey, $request, $this->idempotencyKey($order, $mitSavedCard, $toPay));
        } catch (CheckoutApiException $e) {
            $httpStatusCode = $e->http_metadata?->getStatusCode();
            $isRefused      = $httpStatusCode >= 400 && $httpStatusCode < 500 && !in_array($httpStatusCode, [408, 409]);

            if (!$isRefused) {
                Sentry::captureException($e);
            }

            return [
                'debug'            => 'PayOrderWithMitCard.php',
                'status'           => $isRefused ? 'error' : self::STATUS_UNKNOWN,
                'message'          => $e->getMessage(),
                'error_details'    => $e->error_details,
                'http_status_code' => $httpStatusCode,
            ];
        }

        $isPaid     = in_array(Arr::get($response, 'status'), ['Authorized', 'Paid', 'Captured']) && Arr::get($response, 'approved');
        $isDeclined = in_array(Arr::get($response, 'status'), self::CHECKOUT_COM_FAILURE_STATUSES);

        if (!$isPaid && !$isDeclined) {
            Sentry::captureMessage('Saved card charge '.Arr::get($response, 'id').' of order '.$order->id.' answered '.Arr::get($response, 'status').', neither paid nor declined');

            return [
                'status'           => self::STATUS_UNKNOWN,
                'debug_mit_status' => Arr::get($response, 'status'),
            ];
        }

        try {
            $this->recordCharge($order, $paymentAccountShop, $response, $isPaid);
        } catch (Throwable $e) {
            Sentry::captureException($e);

            return [
                'status'           => $isPaid ? self::STATUS_UNKNOWN : 'declined',
                'debug_mit_status' => Arr::get($response, 'status'),
            ];
        }

        return [
            'status'           => $isPaid ? 'ok' : 'declined',
            'debug_mit_status' => Arr::get($response, 'status'),
        ];
    }

    /**
     * A repeated charge that was never answered sends the same key, and Checkout.com returns the payment it already
     * made. It also repeats a decline for 72 hours, so each decline of this card on the order gives its next try a new key.
     */
    public function idempotencyKey(Order $order, MitSavedCard $mitSavedCard, int $toPay): string
    {
        $declined = $order->payments()
            ->where('payments.status', PaymentStatusEnum::FAIL)
            ->where('payments.data->checkout_com->source->id', Arr::get($mitSavedCard->data, 'payment.source.id'))
            ->count();

        return "aiku-mit-$order->id-$mitSavedCard->id-$toPay-$declined";
    }

    /**
     * @throws Throwable
     */
    private function recordCharge(Order $order, PaymentAccountShop $paymentAccountShop, array $response, bool $isPaid): void
    {
        $status = $isPaid ? PaymentStatusEnum::SUCCESS : PaymentStatusEnum::FAIL;

        /** The webhook, or an earlier try with the same idempotency key, may have recorded this payment already */
        if (Payment::where('payment_account_shop_id', $paymentAccountShop->id)->where('reference', Arr::get($response, 'id'))->where('status', $status)->exists()) {
            return;
        }

        DB::transaction(function () use ($order, $paymentAccountShop, $response, $isPaid, $status) {
            $payment = StorePayment::make()->action($order->customer, $paymentAccountShop->paymentAccount, [
                'reference'               => Arr::get($response, 'id'),
                'amount'                  => Arr::get($response, 'amount', 0) / 100,
                'status'                  => $status,
                'state'                   => $isPaid ? PaymentStateEnum::COMPLETED : PaymentStateEnum::DECLINED,
                'type'                    => PaymentTypeEnum::PAYMENT,
                'is_mit'                  => true,
                'debug_mit_status'        => Arr::get($response, 'status'),
                'debug_mit_is_approved'   => (bool)Arr::get($response, 'approved', false),
                'payment_account_shop_id' => $paymentAccountShop->id,
                'source'                  => Arr::get($response, 'source'),
                'data'                    => [
                    'checkout_com' => $response
                ]
            ]);

            AttachPaymentToOrder::make()->action($order, $payment, [
                'amount' => $payment->amount
            ]);
        });
    }

    /**
     * Looks up at Checkout.com the charge of an order that never got a clear answer, and records it when the money was
     * taken: true unless Checkout.com says that no charge of this order went through. References are only unique per
     * shop, so the order id decides. A new payment takes some seconds to show in their search, so soon after the charge
     * the search is not trusted.
     *
     * @throws Throwable
     */
    public function recoverUnansweredCharge(Order $order): bool
    {
        $paymentAccountShop = $this->checkoutPaymentAccountShop($order);
        $chargedAt          = Carbon::parse(Arr::get($order->data, 'unanswered_card_charge_at'));
        if (!$paymentAccountShop || $chargedAt->gt(now()->subMinutes(self::SEARCH_DELAY_MINUTES))) {
            return true;
        }

        $checkoutComPayments = $this->getCheckOutPaymentsByReference($paymentAccountShop, $order->reference);
        if (Arr::get($checkoutComPayments, 'error')) {
            return true;
        }

        $charges = collect(Arr::get($checkoutComPayments, 'data', []))->filter(
            fn (array $payment) => Arr::get($payment, 'metadata.operation') == 'mit'
                && Arr::get($payment, 'metadata.order_id') == $order->id
                && !in_array(Arr::get($payment, 'status'), self::CHECKOUT_COM_FAILURE_STATUSES)
        );

        foreach ($charges->whereIn('status', self::CHECKOUT_COM_CAPTURED_STATUSES) as $charge) {
            $this->recordCharge($order, $paymentAccountShop, $charge, true);
        }
        ProcessCheckoutComPaymentGatewayLog::make()->sendLatePaidOrderToWarehouse($order);

        return $charges->isNotEmpty();
    }

    private function checkoutPaymentAccountShop(Order $order): ?PaymentAccountShop
    {
        return $order->shop->paymentAccountShops()
            ->where('type', PaymentAccountTypeEnum::CHECKOUT)
            ->where('state', PaymentAccountShopStateEnum::ACTIVE)->first();
    }

    /**
     * @throws \Checkout\CheckoutArgumentException
     */
    public function requestMitPayment(?string $secretKey, PaymentRequest $request, string $idempotencyKey): array
    {
        return $this->buildCheckoutApi(null, $secretKey)->getPaymentsClient()->requestPayment($request, $idempotencyKey);
    }

    public string $commandSignature = 'test_pay';


    /**
     * @throws \Checkout\CheckoutArgumentException
     */
    public function asCommand(): int
    {
        $order = Order::find(1195254);

        $mitSavedCard = MitSavedCard::where('customer_id', $order->customer_id)->first();


        $this->handle($order, $mitSavedCard);


        return 1;
    }

}
