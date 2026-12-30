<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 17 Jul 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Accounting\OrderPaymentApiPoint\StoreOrderPaymentApiPoint;
use App\Actions\Accounting\OrderPaymentApiPoint\WebHooks\PastpayOrderPaymentFailure;
use App\Actions\Accounting\OrderPaymentApiPoint\WebHooks\PastpayOrderPaymentSuccess;
use App\Actions\Accounting\Invoice\StoreInvoice;
use App\Actions\Accounting\Invoice\StoreRefund;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProvider;
use App\Actions\Accounting\CreditTransaction\StoreCreditTransaction;
use App\Actions\Accounting\Payment\PastPay\FinalizeOrderWithPastpay;
use App\Actions\Accounting\Payment\PastPay\PayOrderWithPastpay;
use App\Actions\Accounting\Payment\RefundPaymentByApi;
use App\Actions\Accounting\Payment\RefundPaymentToBalance;
use App\Actions\Accounting\PaymentAccount\StorePaymentAccount;
use App\Actions\Accounting\PaymentAccountShop\StorePaymentAccountShop;
use App\Actions\Accounting\PaymentAccountShop\UI\GetRetinaPaymentAccountShopData;
use App\Actions\Accounting\PaymentAccountShop\UpdatePaymentAccountShop;
use App\Actions\Billables\Charge\StoreCharge;
use App\Actions\Ordering\Adjustment\StoreAdjustment;
use App\Actions\Ordering\Order\AddBalanceFromExcessPaymentOrder;
use App\Actions\Ordering\Order\GenerateInvoiceFromOrder;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\UpdateState\CancelOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Ordering\Transaction\StoreTransactionFromAdjustment;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Accounting\OrderPaymentApiPoint\OrderPaymentApiPointStateEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Accounting\PaymentAccountShop\PaymentAccountShopStateEnum;
use App\Enums\Catalogue\Charge\ChargeStateEnum;
use App\Enums\Catalogue\Charge\ChargeTriggerEnum;
use App\Enums\Catalogue\Charge\ChargeTypeEnum;
use App\Enums\Ordering\Adjustment\AdjustmentTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\PaymentAccount;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Accounting\PaymentServiceProvider;
use App\Models\Helpers\Address;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Facade as Sentry;

use function Pest\Laravel\actingAs;

uses()->group('base');

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    list(
        $this->organisation,
        $this->user,
        $this->shop
    ) = createShop();

    $this->group = $this->organisation->group;

    list(
        $this->tradeUnit,
        $this->product
    ) = createProduct($this->shop);

    $this->customer = createCustomer($this->shop);

    actingAs($this->user);
});

function createPastpayPaymentAccountShop($organisation, $shop): PaymentAccountShop
{
    $paymentServiceProvider = PaymentServiceProvider::where('code', 'pastpay')->first();

    $orgPaymentServiceProvider = StoreOrgPaymentServiceProvider::make()->action(
        paymentServiceProvider: $paymentServiceProvider,
        organisation: $organisation,
        modelData: PaymentServiceProvider::factory()->definition()
    );

    $paymentAccountData = PaymentAccount::factory()->definition();
    data_set($paymentAccountData, 'type', PaymentAccountTypeEnum::PASTPAY->value);

    $paymentAccount = StorePaymentAccount::make()->action($orgPaymentServiceProvider, $paymentAccountData);

    return StorePaymentAccountShop::make()->action(
        $paymentAccount,
        $shop,
        [
            'currency_id' => $shop->currency_id,
            'state'       => PaymentAccountShopStateEnum::ACTIVE
        ]
    );
}

function createOrderWithPastpayApiPoint($customer, $product, PaymentAccountShop $paymentAccountShop): array
{
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($customer, $modelData);

    StoreTransaction::make()->action($order, $product->historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 2]
    ));
    $order->refresh();

    $orderPaymentApiPoint = StoreOrderPaymentApiPoint::run($order);
    $orderPaymentApiPoint->update([
        'data' => [
            'pastpay' => [
                'payment_account_shop_id' => $paymentAccountShop->id,
                'charges'                 => 0,
                'term_days'               => 30,
                'to_pay'                  => 25.00,
            ]
        ]
    ]);

    return [$order, $orderPaymentApiPoint];
}

function fakePastpayOrder(Order $order, string $status): array
{
    return [
        'data' => [
            'orderId'         => $order->reference,
            'debtorTaxNumber' => '10307078',
            'totalPrice'      => [
                'amount'   => 25.00,
                'currency' => $order->currency->code,
            ],
            'createdAt'       => now()->toIso8601String(),
            'status'          => $status,
        ]
    ];
}

test('approved pastpay order stores payment, marks api point success and submits order', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'reserved'));

    $result = PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);

    $orderPaymentApiPoint->refresh();
    $order->refresh();

    expect($result['status'])->toBe('success')
        ->and($orderPaymentApiPoint->state)->toBe(OrderPaymentApiPointStateEnum::SUCCESS)
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->payments()->where('reference', $order->reference)->count())->toBe(1);
});

test('pastpay term charge is added to the order on success', function () {
    createWarehouse();
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    $charge = StoreCharge::make()->action($this->shop, [
        'code'        => 'Pastpay-30-'.$this->shop->code,
        'name'        => 'Pastpay charge (30 days)',
        'description' => 'Pastpay charge (30 days)',
        'state'       => ChargeStateEnum::ACTIVE,
        'trigger'     => ChargeTriggerEnum::PAYMENT_ACCOUNT,
        'type'        => ChargeTypeEnum::PAYMENT,
    ]);

    $orderPaymentApiPoint->update([
        'data' => [
            'pastpay' => [
                'payment_account_shop_id' => $paymentAccountShop->id,
                'charges'                 => 0.55,
                'term_days'               => 30,
                'to_pay'                  => 25.55,
            ]
        ]
    ]);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'reserved'));

    $result = PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);

    $order->refresh();

    $chargeTransaction = $order->transactions()
        ->where('model_type', 'Charge')
        ->where('model_id', $charge->id)
        ->first();

    $expectedNet = round(0.55 / (1 + (float) $order->taxCategory->rate), 2);

    expect($result['status'])->toBe('success')
        ->and($chargeTransaction)->not->toBeNull()
        ->and((float) $chargeTransaction->net_amount)->toBe($expectedNet);
});

test('success redirect is idempotent', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'reserved'));

    PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);
    $result = PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint->refresh());

    $order->refresh();

    expect($result['status'])->toBe('success')
        ->and($order->payments()->where('reference', $order->reference)->count())->toBe(1);
});

test('non approved pastpay status marks api point as failure and does not submit order', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'rejected'));

    $result = PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);

    $orderPaymentApiPoint->refresh();
    $order->refresh();

    expect($result['status'])->toBe('failure')
        ->and($orderPaymentApiPoint->state)->toBe(OrderPaymentApiPointStateEnum::FAILURE)
        ->and($order->state)->toBe(OrderStateEnum::CREATING)
        ->and($order->payments()->count())->toBe(0);
});

test('failure redirect recovers an approved pastpay order', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    PastpayOrderPaymentFailure::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'reserved'));

    $resultApiPoint = PastpayOrderPaymentFailure::make()->handle($orderPaymentApiPoint);

    $order->refresh();

    expect($resultApiPoint->state)->toBe(OrderPaymentApiPointStateEnum::SUCCESS)
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->payments()->where('reference', $order->reference)->count())->toBe(1);
});

test('failure redirect never clobbers a successful api point', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    $orderPaymentApiPoint->update(['state' => OrderPaymentApiPointStateEnum::SUCCESS]);

    $resultApiPoint = PastpayOrderPaymentFailure::make()->handle($orderPaymentApiPoint);

    expect($resultApiPoint->state)->toBe(OrderPaymentApiPointStateEnum::SUCCESS);
});

test('pastpay invoice uses payment account shop footer and finalizes after commit with a base64 pdf of its lines', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    PaymentAccountShop::where('shop_id', $this->shop->id)
        ->where('type', PaymentAccountTypeEnum::PASTPAY)
        ->update(['invoice_footer' => 'Pay to PastPay bank account XYZ']);

    if (!$this->customer->taxNumber) {
        $this->customer->taxNumber()->create([
            'number'       => '10307078',
            'country_code' => 'HU',
        ]);
        $this->customer->refresh();
    }

    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'reserved'));
    PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);
    $order->refresh();

    expect($order->is_pastpay)->toBeTrue();

    $finalizePayload = null;
    $whenPdfWasBuilt = null;
    FinalizeOrderWithPastpay::partialMock()
        ->shouldReceive('getInvoicePdfContent')
        ->andReturnUsing(function (Invoice $invoice) use (&$whenPdfWasBuilt) {
            $whenPdfWasBuilt = [
                'product_lines' => FinalizeOrderWithPastpay::make()->getInvoicePdfTransactions($invoice)->where('model_type', 'Product')->count(),
                'total_amount'  => (float) $invoice->total_amount,
                'pay_status'    => $invoice->pay_status,
                'payments'      => $invoice->payments->count(),
            ];

            return 'PDFBYTES';
        })
        ->shouldReceive('pastpayPost')
        ->withArgs(function ($endpoint, $payload) use (&$finalizePayload) {
            $finalizePayload = $payload;

            return str_contains($endpoint, '/finalize');
        })
        ->andReturn(['message' => 'Order created']);

    expect(fn () => DB::transaction(function () use ($order) {
        GenerateInvoiceFromOrder::make()->action($order->fresh());

        throw new RuntimeException('dispatch failed');
    }))->toThrow(RuntimeException::class, 'dispatch failed')
        ->and($finalizePayload)->toBeNull()
        ->and($order->invoices()->count())->toBe(0);

    $invoice = DB::transaction(function () use ($order, &$finalizePayload) {
        $invoice = GenerateInvoiceFromOrder::make()->action($order->fresh());

        expect($finalizePayload)->toBeNull();

        return $invoice;
    });
    $invoice->refresh();

    expect($whenPdfWasBuilt)->toBe([
        'product_lines' => $invoice->invoiceTransactions()->where('model_type', 'Product')->count(),
        'total_amount'  => (float) $invoice->total_amount,
        'pay_status'    => $invoice->pay_status,
        'payments'      => $invoice->payments()->count(),
    ])
        ->and($whenPdfWasBuilt['product_lines'])->toBeGreaterThan(0)
        ->and($whenPdfWasBuilt['payments'])->toBeGreaterThan(0)
        ->and($invoice->is_pastpay)->toBeTrue()
        ->and($finalizePayload)->not->toBeNull()
        ->and($invoice->footer)->toBe('Pay to PastPay bank account XYZ')
        ->and($finalizePayload['invoicePdf'])->toBe('data:application/pdf;base64,'.base64_encode('PDFBYTES'))
        ->and($finalizePayload['invoiceNo'])->toBe($invoice->reference)
        ->and($finalizePayload['totalPrice']['amount'])->toBe((float) $invoice->total_amount)
        ->and($finalizePayload['dueDate'])->toBe($invoice->date->copy()->addDays(30)->toDateString())
        ->and(isset($finalizePayload['termDays']))->toBeFalse();
});

test('a pastpay invoice of 0 or less is reported to sentry and never sent', function (float $netAmount) {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    $order->transactions()->delete();
    $order->update(['is_pastpay' => true, 'amount_off' => 0]);

    if ($netAmount < 0) {
        $adjustment = StoreAdjustment::make()->action($this->shop, [
            'type'       => AdjustmentTypeEnum::CREDIT,
            'net_amount' => $netAmount,
        ]);
        StoreTransactionFromAdjustment::make()->action($order, $adjustment, ['quantity_ordered' => 1], strict: false);
    }

    if (!$this->customer->taxNumber) {
        $this->customer->taxNumber()->create(['number' => '10307078', 'country_code' => 'HU']);
    }

    $sent     = false;
    $reported = [];
    FinalizeOrderWithPastpay::partialMock()
        ->shouldReceive('getInvoicePdfContent')->andReturn('PDFBYTES')
        ->shouldReceive('pastpayPost')
        ->andReturnUsing(function () use (&$sent) {
            $sent = true;

            return [];
        });
    Sentry::spy();
    Sentry::shouldReceive('captureException')
        ->andReturnUsing(function (Throwable $exception) use (&$reported) {
            $reported[] = $exception->getMessage();

            return null;
        });

    $invoice = GenerateInvoiceFromOrder::make()->action($order->fresh());

    expect((float) $invoice->total_amount <=> 0.0)->toBe($netAmount <=> 0.0)
        ->and($invoice->is_pastpay)->toBeTrue()
        ->and($sent)->toBeFalse()
        ->and($reported)->toBe(["[PastPay] Invoice $invoice->reference was not sent: its total is $invoice->total_amount"]);
})->with([0.0, -5.0]);

test('updating pastpay shop account stores creditor tax number on parent payment account', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    $paymentAccountShop->update(['data' => ['charges' => ['options' => [['days' => 30, 'charge' => '1']]]]]);

    UpdatePaymentAccountShop::make()->action($paymentAccountShop, [
        'pastpay_tax_number' => 'SK2120525440',
        'is_active'          => false,
    ]);

    $paymentAccountShop->refresh();

    expect(Arr::get($paymentAccountShop->paymentAccount->data, 'tax_number'))->toBe('SK2120525440')
        ->and(Arr::get($paymentAccountShop->data, 'charges.options.0.days'))->toBe(30)
        ->and($paymentAccountShop->state)->toBe(PaymentAccountShopStateEnum::INACTIVE);

    expect(fn () => UpdatePaymentAccountShop::make()->action($paymentAccountShop, [
        'is_active' => true,
    ]))->toThrow(Illuminate\Validation\ValidationException::class);

    UpdatePaymentAccountShop::make()->action($paymentAccountShop, [
        'is_active'      => true,
        'invoice_footer' => '<p>Pay to PastPay</p>',
    ]);

    expect($paymentAccountShop->refresh()->state)->toBe(PaymentAccountShopStateEnum::ACTIVE);
});

test('editing pastpay credit terms upserts the per-term charges', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);

    expect($this->shop->charges()->where('code', 'like', 'Pastpay-45-%')->exists())->toBeFalse();

    UpdatePaymentAccountShop::make()->action($paymentAccountShop, [
        'pastpay_charges' => [
            ['days' => 45, 'charge' => '2'],
        ],
    ]);

    $charge = $this->shop->charges()->where('code', 'like', 'Pastpay-45-%')->first();

    expect($charge)->not->toBeNull()
        ->and($charge->state)->toBe(ChargeStateEnum::ACTIVE)
        ->and($charge->type)->toBe(ChargeTypeEnum::PAYMENT->value);

    $charge->update(['state' => ChargeStateEnum::DISCONTINUED]);

    UpdatePaymentAccountShop::make()->action($paymentAccountShop, [
        'pastpay_charges' => [
            ['days' => 45, 'charge' => '2.5'],
        ],
    ]);

    expect($charge->refresh()->state)->toBe(ChargeStateEnum::ACTIVE)
        ->and($this->shop->charges()->where('code', 'like', 'Pastpay-45-%')->count())->toBe(1);
});

test('pastpay is hidden at checkout unless account is active and fully configured', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    if (!$this->customer->taxNumber) {
        $this->customer->taxNumber()->create(['number' => '10307078', 'country_code' => 'HU']);
        $order->customer->refresh();
    }

    expect(GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop, $orderPaymentApiPoint))->toBeNull();

    $paymentAccountShop->update([
        'data'           => ['charges' => ['options' => [['days' => 30, 'charge' => '1']]]],
        'invoice_footer' => '<p>Pay to PastPay</p>',
    ]);
    $paymentAccount = $paymentAccountShop->paymentAccount;
    $paymentAccount->update(['data' => array_merge($paymentAccount->data ?? [], ['tax_number' => 'SK2120525440'])]);

    expect(GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop->refresh(), $orderPaymentApiPoint))
        ->toBeArray()
        ->and(GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop, $orderPaymentApiPoint)['key'])->toBe('pastpay');

    $paymentAccountShop->update(['state' => PaymentAccountShopStateEnum::INACTIVE]);

    expect(GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop->refresh(), $orderPaymentApiPoint))->toBeNull();
});

test('european decimal comma charges are normalised when saving credit terms', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);

    UpdatePaymentAccountShop::make()->action($paymentAccountShop, [
        'pastpay_charges' => [
            ['days' => '30', 'charge' => '3,1'],
            ['days' => '60', 'charge' => '5,7'],
            ['days' => '', 'charge' => ''],
        ],
    ]);

    $options = Arr::get($paymentAccountShop->refresh()->data, 'charges.options');

    expect($options)->toBe([
        ['days' => 30, 'charge' => '3.1'],
        ['days' => 60, 'charge' => '5.7'],
    ]);
});

test('cancelling an order reserved with pastpay cancels its payment and gives no store credit', function () {
    createWarehouse();
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);

    if ((float) $this->customer->balance != 0.0) {
        StoreCreditTransaction::make()->action($this->customer, [
            'amount' => -(float) $this->customer->balance,
            'type'   => CreditTransactionTypeEnum::REMOVE_FUNDS_OTHER,
        ]);
        $this->customer->refresh();
    }

    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'reserved'));
    PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);
    $order->refresh();

    $payment            = $order->payments()->where('reference', $order->reference)->firstOrFail();
    $balance            = (float) $this->customer->refresh()->balance;
    $creditTransactions = $this->customer->creditTransactions()->count();

    expect((float) $order->payment_amount)->toBe(25.0)
        ->and($order->hasMoneyToGiveBackOnCancel())->toBeFalse();

    $invoice = StoreInvoice::make()->action($order, Invoice::factory()->definition());
    $invoice->update(['is_pastpay' => true, 'in_process' => false]);
    $invoice->delete();

    expect(fn () => CancelOrder::make()->action($order->fresh()))->toThrow(ValidationException::class, 'PastPay already has an invoice')
        ->and($order->fresh()->state)->not->toBe(OrderStateEnum::CANCELLED)
        ->and($payment->fresh()->state)->toBe(PaymentStateEnum::COMPLETED);

    $invoice->forceDelete();

    $order = CancelOrder::make()->action($order)->refresh();

    expect($order->state)->toBe(OrderStateEnum::CANCELLED)
        ->and((float) $order->payment_amount)->toBe(0.0)
        ->and($order->payments()->count())->toBe(1)
        ->and($payment->refresh()->state)->toBe(PaymentStateEnum::CANCELLED)
        ->and((float) $this->customer->refresh()->balance)->toBe($balance)
        ->and($this->customer->creditTransactions()->count())->toBe($creditTransactions);
});

test('the unused part of a pastpay reservation is never moved to the customer balance, a credit note is', function () {
    createWarehouse();
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);

    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);
    $order->customer->update(['balance' => 0]);
    $orderPaymentApiPoint->setRelation('order', $order);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'reserved'));
    PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);

    $payment = $order->payments()->where('reference', $order->reference)->firstOrFail();
    $order->payments()->where('payments.id', '!=', $payment->id)->get()->each->update(['state' => PaymentStateEnum::CANCELLED]);
    DB::table('orders')->where('id', $order->id)->update(['total_amount' => 20, 'payment_amount' => 25]);
    $order->refresh();

    $creditTransactions = $this->customer->creditTransactions()->count();
    AddBalanceFromExcessPaymentOrder::make()->action($order);

    expect($order->unusedPastpayReservation())->toBe(5.0)
        ->and(RefundPaymentByApi::orderExcess($order->fresh()))->toEqual(0)
        ->and(fn () => RefundPaymentToBalance::make()->handle($payment, ['amount' => 5]))->toThrow(ValidationException::class)
        ->and($this->customer->creditTransactions()->count())->toBe($creditTransactions);

    $invoice = StoreInvoice::make()->action($order, Invoice::factory()->definition());
    $invoice->update(['total_amount' => 20, 'in_process' => false]);
    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -3, 'in_process' => false]);

    AddBalanceFromExcessPaymentOrder::make()->action($order->fresh());

    expect($this->customer->creditTransactions()->count())->toBe($creditTransactions + 1)
        ->and((float) $this->customer->creditTransactions()->latest('id')->first()->amount)->toBe(3.0)
        ->and(RefundPaymentByApi::orderExcess($order->fresh()))->toEqual(0);
});

test('order partially paid with balance is financed by pastpay only for the remainder', function () {
    createWarehouse();
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    $paymentAccountShop->update(['data' => ['charges' => ['options' => [['days' => 30, 'charge' => '1']]]]]);
    PaymentAccountShop::where('shop_id', $this->shop->id)
        ->where('type', PaymentAccountTypeEnum::PASTPAY)
        ->where('id', '!=', $paymentAccountShop->id)
        ->update(['state' => PaymentAccountShopStateEnum::INACTIVE]);

    $accountsProvider = PaymentServiceProvider::where('code', 'accounts')->first();
    if (!PaymentAccountShop::where('shop_id', $this->shop->id)->where('type', PaymentAccountTypeEnum::ACCOUNT)->exists()) {
        $orgAccountsProvider = StoreOrgPaymentServiceProvider::make()->action(
            paymentServiceProvider: $accountsProvider,
            organisation: $this->organisation,
            modelData: PaymentServiceProvider::factory()->definition()
        );
        $accountsPaymentAccountData = PaymentAccount::factory()->definition();
        data_set($accountsPaymentAccountData, 'type', PaymentAccountTypeEnum::ACCOUNT->value);
        $accountsPaymentAccount = StorePaymentAccount::make()->action($orgAccountsProvider, $accountsPaymentAccountData);
        StorePaymentAccountShop::make()->action($accountsPaymentAccount, $this->shop, [
            'currency_id' => $this->shop->currency_id,
            'state'       => PaymentAccountShopStateEnum::ACTIVE
        ]);
    }

    if (!$this->customer->taxNumber) {
        $this->customer->taxNumber()->create(['number' => '10307078', 'country_code' => 'HU']);
        $this->customer->refresh();
    }

    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    $startingBalance = (float) $this->customer->balance;
    if ($startingBalance != 0.0) {
        StoreCreditTransaction::make()->action($this->customer, [
            'amount' => -$startingBalance,
            'type'   => CreditTransactionTypeEnum::REMOVE_FUNDS_OTHER,
        ]);
        $this->customer->refresh();
        $startingBalance = (float) $this->customer->balance;
    }
    StoreCreditTransaction::make()->action($this->customer, [
        'amount' => 5,
        'type'   => CreditTransactionTypeEnum::ADD_FUNDS_OTHER,
    ]);
    $this->customer->refresh();
    $balance = (float) $this->customer->balance;

    $orderTotal      = (float) $order->total_amount;
    $expectedByOther = round($orderTotal - min($orderTotal, $balance), 2);
    $expectedFee     = round($expectedByOther * 0.01, 2);
    $expectedToPay   = round($expectedByOther + $expectedFee, 2);

    $initiatePayload = null;
    PayOrderWithPastpay::partialMock()
        ->shouldReceive('pastpayInitiateOrder')
        ->withArgs(function ($initiateOrder, $initiateApiPoint, $extra) use (&$initiatePayload) {
            $initiatePayload = $extra;

            return true;
        })
        ->andReturn(['data' => ['redirectUrl' => 'https://app.demo.pastpay.com/buy/test']]);

    $order->unsetRelation('customer');
    $result = PayOrderWithPastpay::make()->handle($order, $orderPaymentApiPoint, ['days' => 30]);

    expect($result['status'])->toBe('ok')
        ->and((float) $initiatePayload['totalPrice']['amount'])->toBe($expectedToPay)
        ->and((float) Arr::get($orderPaymentApiPoint->refresh()->data, 'pastpay.to_pay'))->toBe($expectedToPay);

    PastpayOrderPaymentSuccess::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn([
            'data' => [
                'orderId'    => $order->reference,
                'totalPrice' => ['amount' => $expectedToPay, 'currency' => $order->currency->code],
                'status'     => 'reserved',
            ]
        ]);

    $successResult = PastpayOrderPaymentSuccess::make()->handle($orderPaymentApiPoint);

    $order->refresh();
    $this->customer->refresh();

    $pastpayPayment = $order->payments()->where('reference', $order->reference)->first();

    expect($successResult['status'])->toBe('success')
        ->and($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE)
        ->and((float) $pastpayPayment->amount)->toBe($expectedToPay)
        ->and((float) $order->payment_amount)->toBeGreaterThanOrEqual((float) $order->total_amount)
        ->and((float) $this->customer->balance)->toBe($startingBalance)
        ->and($order->hasMoneyToGiveBackOnCancel())->toBeTrue();

    $order = CancelOrder::make()->action($order->fresh())->refresh();

    expect($order->state)->toBe(OrderStateEnum::CANCELLED)
        ->and((float) $order->payment_amount)->toBe(0.0)
        ->and($pastpayPayment->refresh()->state)->toBe(PaymentStateEnum::CANCELLED)
        ->and((float) $this->customer->refresh()->balance)->toBe($balance);
});

test('unprocessed pastpay status marks api point as failure', function () {
    $paymentAccountShop = createPastpayPaymentAccountShop($this->organisation, $this->shop);
    list($order, $orderPaymentApiPoint) = createOrderWithPastpayApiPoint($this->customer, $this->product, $paymentAccountShop);

    PastpayOrderPaymentFailure::partialMock()
        ->shouldReceive('pastpayGetOrder')
        ->andReturn(fakePastpayOrder($order, 'timeout'));

    $resultApiPoint = PastpayOrderPaymentFailure::make()->handle($orderPaymentApiPoint);

    expect($resultApiPoint->state)->toBe(OrderPaymentApiPointStateEnum::FAILURE)
        ->and($order->refresh()->payments()->count())->toBe(0);
});

test('invoices with no VAT use the shop zero tax footer when one is set', function () {
    $storeInvoice = function (float $taxAmount): Invoice {
        $invoiceData = Invoice::factory()->definition();
        data_set($invoiceData, 'billing_address', new Address(Address::factory()->definition()));
        data_set($invoiceData, 'tax_amount', $taxAmount);
        unset($invoiceData['reference']);

        return StoreInvoice::make()->action($this->customer, $invoiceData);
    };

    $this->customer->shop->update(['invoice_footer' => 'Standard footer', 'zero_tax_invoice_footer' => null]);

    expect($storeInvoice(0)->footer)->toBe('Standard footer');

    $this->customer->shop->update(['zero_tax_invoice_footer' => 'Reverse charge']);

    expect($storeInvoice(0)->footer)->toBe('Reverse charge')
        ->and($storeInvoice(21)->footer)->toBe('Standard footer');

    $this->customer->shop->update(['zero_tax_invoice_footer' => null]);
});
