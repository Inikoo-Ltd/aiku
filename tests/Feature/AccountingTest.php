<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 27 Mar 2024 21:34:44 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Helpers\Brand\ProcessBrandTimeSeriesRecords;
use App\Actions\SysAdmin\Organisation\GetOrganisationTimeSeriesStats;
use App\Enums\UI\Dashboard\PartnerSalesTypeEnum;
use App\Actions\Accounting\Payment\CancelPayment;
use App\Actions\Ordering\Order\PayOrder;
use App\Actions\Accounting\Payment\RefundPaymentManual;
use App\Actions\Accounting\Payment\RefundPaymentToBalance;
use Illuminate\Validation\ValidationException;
use App\Actions\Accounting\Reports\Intrastat\ExportIntrastatAeat;
use App\Actions\Accounting\CreditTransaction\DeleteCreditTransaction;
use App\Actions\Accounting\CreditTransaction\IncreaseCreditTransactionCustomer;
use App\Actions\Accounting\CreditTransaction\UpdateCreditTransaction;
use App\Actions\Accounting\Invoice\DeleteInvoice;
use App\Actions\Accounting\Invoice\ISDocInvoice;
use App\Actions\Accounting\Invoice\OmegaInvoice;
use App\Actions\Accounting\Invoice\OmegaManyInvoice;
use App\Actions\Accounting\Invoice\PayInvoice;
use App\Actions\Accounting\Invoice\CategoriseInvoice;
use App\Actions\Accounting\Invoice\StoreInvoice;
use App\Actions\Accounting\Invoice\StoreRefund;
use App\Actions\Accounting\Invoice\UpdateInvoice;
use App\Actions\Accounting\Invoice\UI\ForceDeleteRefund;
use App\Actions\Accounting\InvoiceCategory\GetInvoiceCategoryTimeSeriesStats;
use App\Actions\Accounting\InvoiceCategory\HydrateInvoiceCategories;
use App\Actions\Accounting\InvoiceCategory\ProcessInvoiceCategoryTimeSeriesRecords;
use App\Actions\Accounting\InvoiceCategory\RedoInvoiceCategoryTimeSeries;
use App\Actions\Accounting\InvoiceCategory\StoreInvoiceCategory;
use App\Actions\Catalogue\SalesAnalysis\GetShopSalesAnalysis;
use App\Actions\Catalogue\Shop\ProcessShopTimeSeriesRecords;
use App\Actions\SysAdmin\Organisation\ProcessOrganisationTimeSeriesRecords;
use App\Actions\Catalogue\Shop\UI\GetFormatedShopTimeSeriesStats;
use App\Actions\UI\Dashboards\GetGroupDashboardTimeSeriesData;
use App\Actions\Accounting\InvoiceCategory\UpdateInvoiceCategory;
use App\Actions\Accounting\Invoice\CalculateInvoiceTotals;
use App\Actions\Accounting\Invoice\StoreStandaloneCreditNote;
use App\Actions\Accounting\InvoiceTransaction\RefundTaxTransactions;
use App\Actions\Accounting\Invoice\PdfInvoice;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransactionFromCharge;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransactionFromShipping;
use App\Actions\Billables\ShippingZone\StoreShippingZone;
use App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema;
use App\Actions\Billables\Charge\StoreCharge;
use App\Enums\Catalogue\Charge\ChargeStateEnum;
use App\Enums\Catalogue\Charge\ChargeTriggerEnum;
use App\Enums\Catalogue\Charge\ChargeTypeEnum;
use App\Actions\Accounting\InvoiceTransaction\StoreRefundInvoiceTransaction;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProvider;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProviderAccount;
use App\Actions\Accounting\Invoice\AttachPaymentToInvoice;
use App\Actions\Accounting\Payment\StorePayment;
use App\Actions\Accounting\Payment\UpdatePayment;
use App\Actions\Accounting\PaymentAccount\StorePaymentAccount;
use App\Actions\Accounting\PaymentAccount\UpdatePaymentAccount;
use App\Actions\Accounting\PaymentAccountShop\StorePaymentAccountShop;
use App\Actions\Accounting\PaymentAccountShop\UpdatePaymentAccountShop;
use App\Actions\Accounting\PaymentServiceProvider\DeletePaymentServiceProvider;
use App\Actions\Accounting\PaymentServiceProvider\UpdatePaymentServiceProvider;
use App\Actions\Accounting\TopUp\SetTopUpStatusToSuccess;
use App\Actions\Accounting\TopUp\StoreTopUp;
use App\Actions\Accounting\TopUp\UpdateTopUp;
use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\CRM\Customer\ProcessCustomerTimeSeriesRecords;
use App\Actions\Accounting\CreditTransaction\StoreCreditTransaction;
use App\Actions\Maintenance\Accounting\SplitExcessPaymentOverCreditNote;
use App\Actions\Ordering\Order\AddBalanceFromExcessPaymentOrder;
use App\Actions\Ordering\Order\AttachPaymentToOrder;
use App\Actions\Ordering\Order\UpdateOrderPaymentsStatus;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use Illuminate\Support\Str;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\GetOrderBacklog;
use App\Actions\Dashboard\GetOrganisationDashboardTimeSeriesData;
use App\Enums\Dashboards\OrganisationDashboardSalesTableTabsEnum;
use App\Actions\SysAdmin\Organisation\RedoOrganisationTimeSeries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use App\Actions\Accounting\InvoiceCategory\GetInvoiceCategoryOverview;
use App\Actions\Accounting\InvoiceCategory\UI\ShowInvoiceCategory;
use App\Http\Resources\Dashboards\DashboardInvoiceCategoriesInOrganisationSalesResource;
use App\Http\Resources\Dashboards\DashboardTotalGroupInvoiceCategoriesSalesResource;
use App\Http\Resources\Dashboards\DashboardTotalInvoiceCategoriesSalesResource;
use App\Enums\Dashboards\ShopDashboardSectionsEnum;
use Illuminate\Support\Facades\Event;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Models\Helpers\TaxCategory;
use App\Enums\Accounting\InvoiceCategory\InvoiceCategoryStateEnum;
use App\Enums\Accounting\InvoiceCategory\InvoiceCategoryTypeEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\Accounting\PaymentAccountShop\PaymentAccountShopStateEnum;
use App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderTypeEnum;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Accounting\CreditTransaction;
use App\Enums\Accounting\Invoice\InvoicePayStatusEnum;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\InvoiceCategory;
use App\Models\Accounting\InvoiceTransaction;
use App\Models\Accounting\OrgPaymentServiceProvider;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PaymentAccount;
use App\Models\Accounting\PaymentAccountShop;
use App\Models\Accounting\PaymentServiceProvider;
use App\Models\Accounting\TopUp;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses()->group('base');

beforeAll(function () {
    loadDB();
});


beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->group        = $this->organisation->group;
    $this->adminGuest   = createAdminGuest($this->organisation->group);


    $tradeUnits       = createTradeUnits($this->group);
    $this->tradeUnit1 = $tradeUnits[0];
    $this->tradeUnit2 = $tradeUnits[1];

    $this->adminGuest->refresh();

    $shop = Shop::where('type', '!=', ShopTypeEnum::FULFILMENT)->first();
    if (!$shop) {
        $shop = StoreShop::run(
            $this->organisation,
            Shop::factory()->definition()
        );
    }
    $this->shop = $shop;

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->adminGuest->getUser());
});

test('payment service providers seeder works', function () {
    expect(PaymentServiceProvider::count())->toBe(11)->
    and(
        $this->group->accountingStats->number_payment_service_providers
    )->toBe(11);
});

test('add payment service provider to organisation', function () {
    expect($this->organisation->accountingStats->number_org_payment_service_providers)->toBe(1)
        ->and($this->organisation->accountingStats->number_org_payment_service_providers_type_account)->toBe(1)
        ->and($this->group->accountingStats->number_payment_service_providers)->toBe(11);

    $modelData = PaymentServiceProvider::factory()->definition();
    data_set($modelData, 'type', PaymentServiceProviderTypeEnum::CASH->value);


    $paymentServiceProvider    = PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first();
    $orgPaymentServiceProvider = StoreOrgPaymentServiceProvider::make()->action(
        paymentServiceProvider: $paymentServiceProvider,
        organisation: $this->organisation,
        modelData: $modelData
    );
    $this->organisation->refresh();
    expect($orgPaymentServiceProvider)->toBeInstanceOf(OrgPaymentServiceProvider::class)
        ->and($this->organisation->accountingStats->number_org_payment_service_providers)->toBe(2)
        ->and($this->organisation->accountingStats->number_org_payment_service_providers_type_cash)->toBe(1);

    return $orgPaymentServiceProvider;
});


test('update payment service provider name', function () {
    $paymentServiceProvider = PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first();

    $paymentServiceProvider = UpdatePaymentServiceProvider::make()->action(
        $paymentServiceProvider,
        ['name' => 'new name']
    );
    expect($paymentServiceProvider->name)->toBe('new name');
});


test('create other org payment service provider', function () {
    $modelData = PaymentServiceProvider::factory()->definition();
    data_set($modelData, 'type', PaymentServiceProviderTypeEnum::BANK->value);
    data_set($modelData, 'code', 'test123');


    $paymentServiceProvider    = PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first();
    $orgPaymentServiceProvider = StoreOrgPaymentServiceProvider::make()->action(
        paymentServiceProvider: $paymentServiceProvider,
        organisation: $this->organisation,
        modelData: $modelData
    );
    $this->organisation->refresh();
    expect($orgPaymentServiceProvider)->toBeInstanceOf(OrgPaymentServiceProvider::class)
        ->and($this->organisation->accountingStats->number_org_payment_service_providers)->toBe(3);

    return $orgPaymentServiceProvider;
});

test('create other org payment service provider account', function () {
    /** @var Organisation $organisation */
    $organisation = $this->organisation;

    expect($organisation->accountingStats->number_payment_accounts)->toBe(1);

    $paymentServiceProvider = PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first();
    $paymentAccount         = StoreOrgPaymentServiceProviderAccount::make()->action(
        $organisation,
        $paymentServiceProvider,
        [
            'code' => 'Acc2',
            'name' => 'Account 2'
        ]
    );

    $this->organisation->refresh();

    expect($paymentAccount)->toBeInstanceOf(PaymentAccount::class)
        ->and($organisation->accountingStats->number_payment_accounts)->toBe(2);

    return $paymentAccount;
});


test('create payment account', function ($orgPaymentServiceProvider) {
    $modelData = PaymentAccount::factory()->definition();
    data_set($modelData, 'type', PaymentAccountTypeEnum::BANK->value);

    $paymentAccount = StorePaymentAccount::make()->action(
        $orgPaymentServiceProvider,
        $modelData
    );
    $orgPaymentServiceProvider->refresh();
    expect($paymentAccount)->toBeInstanceOf(PaymentAccount::class)
        ->and($orgPaymentServiceProvider->stats->number_payment_accounts)->toBe(1)
        ->and($orgPaymentServiceProvider->stats->number_payment_accounts_type_bank)->toBe(1);

    return $paymentAccount;
})->depends('add payment service provider to organisation');

test('update payment account shop', function (PaymentAccount $paymentAccount) {
    $shop               = $this->shop;
    $paymentAccountShop = StorePaymentAccountShop::make()->action(
        $paymentAccount,
        $shop,
        [
            'currency_id' => $shop->currency_id,
            'state'       => PaymentAccountShopStateEnum::ACTIVE
        ]
    );

    $paymentAccountShop->refresh();
    expect($paymentAccountShop)->toBeInstanceOf(PaymentAccountShop::class);

    $paymentAccountShop = UpdatePaymentAccountShop::make()->action(
        $paymentAccountShop,
        [
            'state'            => PaymentAccountShopStateEnum::INACTIVE,
            'show_in_checkout' => true,
        ]
    );

    expect($paymentAccountShop)->toBeInstanceOf(PaymentAccountShop::class)
        ->and($paymentAccountShop->show_in_checkout)->toBeTrue();

    return $paymentAccount;
})->depends('create payment account');

test('retina bank transfer checkout data shows note only when set', function (PaymentAccount $paymentAccount) {
    $paymentAccount->update(['data' => ['bank' => ['name' => 'Wise', 'iban' => 'BE89 9670 6463 3385', 'swift' => 'TRWIBEB1XXX', 'recipient' => 'Ancient Wisdom s.r.o.', 'account' => '']]]);
    $paymentAccountShop = $paymentAccount->paymentAccountShops()->first();
    $paymentAccountShop->update(['state' => PaymentAccountShopStateEnum::ACTIVE]);

    $order        = new \App\Models\Ordering\Order();
    $apiPoint     = new \App\Models\Accounting\OrderPaymentApiPoint();
    $checkoutData = \App\Actions\Accounting\PaymentAccountShop\UI\GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop->fresh(), $apiPoint);

    expect($checkoutData['key'])->toBe('bank_transfer')
        ->and($checkoutData['data'])->not->toHaveKeys(['note', 'swift', 'recipient']);

    $paymentAccountShop->update(['data' => ['note' => 'Оплата здійснюється в євро (EUR).']]);
    $checkoutData = \App\Actions\Accounting\PaymentAccountShop\UI\GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop->fresh(), $apiPoint);

    expect($checkoutData['data']['note'])->toBe('Оплата здійснюється в євро (EUR).')
        ->and($checkoutData['data']['swift'])->toBe('TRWIBEB1XXX')
        ->and($checkoutData['data']['recipient'])->toBe('Ancient Wisdom s.r.o.');
})->depends('update payment account shop');

test('retina bank transfer checkout data shows sort code only for GB accounts', function (PaymentAccount $paymentAccount) {
    $paymentAccountShop = $paymentAccount->paymentAccountShops()->first();
    $paymentAccountShop->update(['state' => PaymentAccountShopStateEnum::ACTIVE]);
    $order    = new \App\Models\Ordering\Order();
    $apiPoint = new \App\Models\Accounting\OrderPaymentApiPoint();

    $paymentAccount->update(['data' => ['bank' => ['name' => 'Tatra Banka a.s.', 'iban' => 'SK35 1100 0000 0029 4803 8424', 'account' => '2948038424', 'sort_code' => '1100']]]);
    $checkoutData = \App\Actions\Accounting\PaymentAccountShop\UI\GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop->fresh(), $apiPoint);
    expect($checkoutData['data'])->not->toHaveKey('sort_code');

    $paymentAccount->update(['data' => ['bank' => ['name' => 'HSBC', 'iban' => 'GB74HBUK40415780719102', 'account' => '80719102', 'sort_code' => '404157']]]);
    $checkoutData = \App\Actions\Accounting\PaymentAccountShop\UI\GetRetinaPaymentAccountShopData::run($order, $paymentAccountShop->fresh(), $apiPoint);
    expect($checkoutData['data']['sort_code'])->toBe('404157');
})->depends('update payment account shop');

test('bank payment account create and edit write the fields checkout reads', function () {
    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('code', 'bank')->firstOrFail(),
        [
            'code'            => 'bank-sort-code',
            'name'            => 'HSBC GBP',
            'bank_name'       => 'HSBC',
            'bank_iban'       => 'GB74HBUK40415780719102',
            'bank_swift_code' => 'HBUKGB4B',
        ]
    );

    expect($paymentAccount->data['bank'])->not->toHaveKey('sort_code');

    $paymentAccount = UpdatePaymentAccount::make()->action($paymentAccount, [
        'bank_name'      => 'HSBC UK',
        'bank_sort_code' => '404157',
    ]);

    expect($paymentAccount->data['bank'])->toMatchArray([
        'name'      => 'HSBC UK',
        'sort_code' => '404157',
        'iban'      => 'GB74HBUK40415780719102',
        'swift'     => 'HBUKGB4B',
    ]);
});

test('update payment account', function ($paymentAccount) {
    $paymentAccount = UpdatePaymentAccount::make()->action(
        $paymentAccount,
        ['name' => 'Pika Ltd']
    );
    expect($paymentAccount->name)->toBe('Pika Ltd');
})->depends('create payment account');


test(
    'create payment',
    function ($paymentAccount) {
        GetCurrencyExchange::shouldRun()
            ->andReturn(2);

        $shop     = $this->shop;
        $customer = StoreCustomer::make()->action(
            $shop,
            Customer::factory()->definition()
        );

        $modelData = Payment::factory()->definition();
        $payment   = StorePayment::make()->action(
            customer: $customer,
            paymentAccount: $paymentAccount,
            modelData: $modelData
        );

        $this->organisation->refresh();

        expect($payment)->toBeInstanceOf(Payment::class)
            ->and($payment->shop_id)->toBe($shop->id)
            ->and($payment->currency_id)->toBe($shop->currency_id)
            ->and($payment->group_id)->toBe($this->group->id)
            ->and($payment->organisation_id)->toBe($this->organisation->id)
            ->and($this->group->accountingStats->number_payments)->toBe(1)
            ->and($this->group->accountingStats->number_payments_type_payment)->toBe(1)
            ->and($this->group->accountingStats->number_payments_state_in_process)->toBe(1)
            ->and($this->organisation->accountingStats->number_payments)->toBe(1)
            ->and($this->organisation->accountingStats->number_payments_type_payment)->toBe(1)
            ->and($this->organisation->accountingStats->number_payments_state_in_process)->toBe(1);

        return $payment;
    }
)->depends('create payment account');

test('UI create payment', function () {
    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.org.accounting.payments.create',
            [$this->organisation->slug]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has('breadcrumbs', 1)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'New payment')
                    ->etc()
            )
            ->has('formData');
    });
});

test('UI show payment', function (Payment $payment) {
    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.org.accounting.payments.show',
            [$this->organisation->slug, $payment->id]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($payment) {
        $page
            ->component('Org/Accounting/Payment')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $payment->reference)
                    ->has('actions', 1)
                    ->where('actions.0.style', 'edit')
                    ->etc()
            )
            ->has('tabs');
    });
})->depends('create payment');

test('UI edit payment', function (Payment $payment) {
    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.org.accounting.payments.edit',
            [$this->organisation->slug, $payment->id]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($payment) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $payment->reference)
                    ->etc()
            )
            ->has('formData');
    });
})->depends('create payment');

test(
    'update payment',
    function (Payment $payment) {
        $modelData      = [
            'reference' => 'TST1010'
        ];
        $updatedPayment = UpdatePayment::make()->action($payment, $modelData);

        expect($updatedPayment)->toBeInstanceOf(Payment::class)
            ->and($updatedPayment->reference)->toBe('TST1010');

        return $updatedPayment;
    }
)->depends('create payment');

test('update manually settled payment via route', function (Payment $payment) {
    expect($payment->paymentAccount->type->isManuallySettled())->toBeTrue();

    $response = patch(
        route('grp.models.payment.update', $payment->id),
        [
            'amount' => 123.45,
            'date'   => '2026-08-07',
        ]
    );

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();
    expect((float)$payment->refresh()->amount)->toBe(123.45);
})->depends('create payment');

test('payment on non manually settled account cannot be edited', function () {
    GetCurrencyExchange::shouldRun()->andReturn(2);

    $paymentAccount = $this->shop->paymentAccountShops()
        ->where('type', PaymentAccountTypeEnum::ACCOUNT)
        ->first()->paymentAccount;

    $customer = StoreCustomer::make()->action(
        $this->shop,
        Customer::factory()->definition()
    );

    $payment = StorePayment::make()->action(
        customer: $customer,
        paymentAccount: $paymentAccount,
        modelData: Payment::factory()->definition()
    );

    expect($payment->paymentAccount->type->isManuallySettled())->toBeFalse();

    get(
        route(
            'grp.org.accounting.payments.edit',
            [$this->organisation->slug, $payment->id]
        )
    )->assertForbidden();

    patch(
        route('grp.models.payment.update', $payment->id),
        ['amount' => 999.99]
    )->assertForbidden();

    expect((float)$payment->refresh()->amount)->not->toBe(999.99);
});

test('create and set success 1st top up', function ($payment) {
    $topUp = StoreTopUp::make()->action($payment, [
        'amount'    => 100,
        'reference' => 'ASA01'
    ]);

    $topUp->refresh();

    expect($topUp)->toBeInstanceOf(TopUp::class)
        ->and($topUp->amount)->toBe('100.00');

    SetTopUpStatusToSuccess::make()->action($topUp);

    $topUp->refresh();

    expect($topUp->creditTransaction->amount)->toBe('100.00')
        ->and($topUp->creditTransaction->running_amount)->toBe('100.00')
        ->and($topUp->creditTransaction->type)->toBe(CreditTransactionTypeEnum::TOP_UP);

    return $topUp;
})->depends('create payment');

test('check customer balance and stats', function ($topUp) {
    $customer = $topUp->customer;

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->balance)->toBe('100.00')
        ->and($customer->stats->number_top_ups)->toBe(1)
        ->and($customer->stats->number_top_ups_status_in_process)->toBe(0)
        ->and($customer->stats->number_top_ups_status_success)->toBe(1)
        ->and($customer->stats->number_top_ups_status_fail)->toBe(0)
        ->and($customer->stats->number_credit_transactions)->toBe(1);
})->depends('create and set success 1st top up');

test('check shop stats', function (TopUp $topUp) {
    $shop = $topUp->shop;

    expect($shop)->toBeInstanceOf(Shop::class)
        ->and($shop->accountingStats->number_top_ups)->toBe(1)
        ->and($shop->accountingStats->number_top_ups_status_in_process)->toBe(0)
        ->and($shop->accountingStats->number_top_ups_status_success)->toBe(1)
        ->and($shop->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($shop->accountingStats->number_credit_transactions)->toBe(1);
})->depends('create and set success 1st top up');

test('check organisation stats', function ($topUp) {
    $organisation = $topUp->organisation;

    expect($organisation)->toBeInstanceOf(Organisation::class)
        ->and($organisation->accountingStats->number_top_ups)->toBe(1)
        ->and($organisation->accountingStats->number_top_ups_status_in_process)->toBe(0)
        ->and($organisation->accountingStats->number_top_ups_status_success)->toBe(1)
        ->and($organisation->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($organisation->accountingStats->number_credit_transactions)->toBe(1);
})->depends('create and set success 1st top up');

test('check Group stats', function ($topUp) {
    $group = $topUp->group;

    expect($group)->toBeInstanceOf(Group::class)
        ->and($group->accountingStats->number_top_ups)->toBe(1)
        ->and($group->accountingStats->number_top_ups_status_in_process)->toBe(0)
        ->and($group->accountingStats->number_top_ups_status_success)->toBe(1)
        ->and($group->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($group->accountingStats->number_credit_transactions)->toBe(1);
})->depends('create and set success 1st top up');

test('create and set success 2nd top up', function ($payment) {
    $topUp = StoreTopUp::make()->action($payment, [
        'amount'    => 150,
        'reference' => 'ASA02'
    ]);

    $topUp->refresh();

    expect($topUp)->toBeInstanceOf(TopUp::class)
        ->and($topUp->amount)->toBe('150.00');

    SetTopUpStatusToSuccess::make()->action($topUp);

    $topUp->refresh();

    expect($topUp->creditTransaction->amount)->toBe('150.00')
        ->and($topUp->creditTransaction->running_amount)->toBe('250.00')
        ->and($topUp->creditTransaction->type)->toBe(CreditTransactionTypeEnum::TOP_UP);

    return $topUp;
})->depends('create payment');

test('check customer balance and stats 2nd time', function ($topUp) {
    $customer = $topUp->customer;

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->balance)->toBe('250.00')
        ->and($customer->stats->number_top_ups)->toBe(2)
        ->and($customer->stats->number_top_ups_status_in_process)->toBe(0)
        ->and($customer->stats->number_top_ups_status_success)->toBe(2)
        ->and($customer->stats->number_top_ups_status_fail)->toBe(0)
        ->and($customer->stats->number_credit_transactions)->toBe(2);
})->depends('create and set success 2nd top up');

test('check shop stats 2nd time', function (TopUp $topUp) {
    $shop = $topUp->shop;

    expect($shop)->toBeInstanceOf(Shop::class)
        ->and($shop->accountingStats->number_top_ups)->toBe(2)
        ->and($shop->accountingStats->number_top_ups_status_in_process)->toBe(0)
        ->and($shop->accountingStats->number_top_ups_status_success)->toBe(2)
        ->and($shop->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($shop->accountingStats->number_credit_transactions)->toBe(2);
})->depends('create and set success 2nd top up');

test('check organisation stats 2nd time', function ($topUp) {
    $organisation = $topUp->organisation;

    expect($organisation)->toBeInstanceOf(Organisation::class)
        ->and($organisation->accountingStats->number_top_ups)->toBe(2)
        ->and($organisation->accountingStats->number_top_ups_status_in_process)->toBe(0)
        ->and($organisation->accountingStats->number_top_ups_status_success)->toBe(2)
        ->and($organisation->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($organisation->accountingStats->number_credit_transactions)->toBe(2);
})->depends('create and set success 2nd top up');

test('check Group stats 2nd time', function ($topUp) {
    $group = $topUp->group;

    expect($group)->toBeInstanceOf(Group::class)
        ->and($group->accountingStats->number_top_ups)->toBe(2)
        ->and($group->accountingStats->number_top_ups_status_in_process)->toBe(0)
        ->and($group->accountingStats->number_top_ups_status_success)->toBe(2)
        ->and($group->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($group->accountingStats->number_credit_transactions)->toBe(2);
})->depends('create and set success 2nd top up');

test('create 3rd top up', function ($payment) {
    $topUp = StoreTopUp::make()->action($payment, [
        'amount'    => 200,
        'reference' => 'ASA03'
    ]);

    $topUp->refresh();

    expect($topUp)->toBeInstanceOf(TopUp::class)
        ->and($topUp->amount)->toBe('200.00');

    return $topUp;
})->depends('create payment');

test('check customer balance 3rd time', function ($topUp) {
    $customer = $topUp->customer;

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->balance)->toBe('250.00')
        ->and($customer->stats->number_top_ups)->toBe(3)
        ->and($customer->stats->number_top_ups_status_in_process)->toBe(1)
        ->and($customer->stats->number_top_ups_status_success)->toBe(2)
        ->and($customer->stats->number_top_ups_status_fail)->toBe(0)
        ->and($customer->stats->number_credit_transactions)->toBe(2);
})->depends('create 3rd top up');

test('check shop stats 3rd time', function (TopUp $topUp) {
    $shop = $topUp->shop;

    expect($shop)->toBeInstanceOf(Shop::class)
        ->and($shop->accountingStats->number_top_ups)->toBe(3)
        ->and($shop->accountingStats->number_top_ups_status_in_process)->toBe(1)
        ->and($shop->accountingStats->number_top_ups_status_success)->toBe(2)
        ->and($shop->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($shop->accountingStats->number_credit_transactions)->toBe(2);
})->depends('create 3rd top up');

test('check organisation stats 3rd time', function ($topUp) {
    $organisation = $topUp->organisation;

    expect($organisation)->toBeInstanceOf(Organisation::class)
        ->and($organisation->accountingStats->number_top_ups)->toBe(3)
        ->and($organisation->accountingStats->number_top_ups_status_in_process)->toBe(1)
        ->and($organisation->accountingStats->number_top_ups_status_success)->toBe(2)
        ->and($organisation->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($organisation->accountingStats->number_credit_transactions)->toBe(2);
})->depends('create 3rd top up');

test('check Group stats 3rd time', function ($topUp) {
    $group = $topUp->group;

    expect($group)->toBeInstanceOf(Group::class)
        ->and($group->accountingStats->number_top_ups)->toBe(3)
        ->and($group->accountingStats->number_top_ups_status_in_process)->toBe(1)
        ->and($group->accountingStats->number_top_ups_status_success)->toBe(2)
        ->and($group->accountingStats->number_top_ups_status_fail)->toBe(0)
        ->and($group->accountingStats->number_credit_transactions)->toBe(2);

    return $topUp;
})->depends('create 3rd top up');

test('update top up', function (TopUp $topUp) {
    $modelData    = [
        'amount' => 100000
    ];
    $updatedTopUp = UpdateTopUp::make()->action($topUp, $modelData);

    expect($updatedTopUp)->toBeInstanceOf(TopUp::class)
        ->and($updatedTopUp->amount)->toBe('100000.00');

    return $updatedTopUp;
})->depends('check Group stats 3rd time');

test('update credit transaction', function (TopUp $topUp) {
    $creditTransaction        = $topUp->customer->creditTransactions->first();
    $modelData                = [
        'amount' => 120000
    ];
    $updatedCreditTransaction = UpdateCreditTransaction::make()->action($creditTransaction, $modelData);

    expect($updatedCreditTransaction)->toBeInstanceOf(CreditTransaction::class)
        ->and($updatedCreditTransaction->amount)->toBe('120000.00');

    return $updatedCreditTransaction;
})->depends('check Group stats 3rd time');

test('delete credit transaction', function (CreditTransaction $creditTransaction) {
    $deletedCreditTransaction = DeleteCreditTransaction::make()->action($creditTransaction);

    expect(CreditTransaction::find($deletedCreditTransaction->id))->toBeNull();

    return $deletedCreditTransaction;
})->depends('update credit transaction');

test('UI index invoice categories', function () {
    $response = get(route('grp.org.accounting.invoice-categories.index', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/InvoiceCategories')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoice Categories')
                    ->etc()
            )
            ->has('data');
    });
});


test('store invoice category', function () {
    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'Test Inv Cate',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SHOP_FALLBACK,
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 1
    ]);

    $invoiceCategory->refresh();

    expect($invoiceCategory)->toBeInstanceOf(InvoiceCategory::class)
        ->and($invoiceCategory->name)->toBe('Test Inv Cate');

    return $invoiceCategory;
});

test('UI show invoice category', function (InvoiceCategory $invoiceCategory) {
    $response = get(route('grp.org.accounting.invoice-categories.show', [$this->organisation->slug, $invoiceCategory->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($invoiceCategory) {
        $page
            ->component('Org/Accounting/InvoiceCategory')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $invoiceCategory->name)
                    ->etc()
            )
            ->has('overview.month')
            ->has('overview.year')
            ->has('overview.monthly')
            ->missing('tabs');
    });
})->depends('store invoice category');

test('invoice category overview adds partner sales and compares with the same days last year', function (InvoiceCategory $invoiceCategory) {
    $today  = Carbon::parse('2026-09-15', 'UTC');
    $record = fn (TimeSeriesFrequencyEnum $frequency, string $from, string $period, float $external, float $internal, int $invoices) => [
        'invoice_category_time_series_id' => $invoiceCategory->timeSeries()->firstOrCreate(['frequency' => $frequency->value])->id,
        'frequency'                       => $frequency->singleLetter(),
        'from'                            => $from,
        'to'                              => $from,
        'period'                          => $period,
        'sales_external'                  => $external,
        'sales_internal'                  => $internal,
        'invoices'                        => $invoices,
        'refunds'                         => 0,
    ];

    DB::table('invoice_category_time_series_records')->insert([
        $record(TimeSeriesFrequencyEnum::DAILY, '2026-09-10 00:00:00', '2026-09-10', 100, 20, 2),
        $record(TimeSeriesFrequencyEnum::DAILY, '2026-09-16 00:00:00', '2026-09-16', 999, 0, 9),
        $record(TimeSeriesFrequencyEnum::DAILY, '2026-02-01 00:00:00', '2026-02-01', 50, 0, 1),
        $record(TimeSeriesFrequencyEnum::DAILY, '2025-09-15 00:00:00', '2025-09-15', 60, 0, 1),
        $record(TimeSeriesFrequencyEnum::DAILY, '2025-09-20 00:00:00', '2025-09-20', 999, 0, 9),
        $record(TimeSeriesFrequencyEnum::MONTHLY, '2025-08-01 00:00:00', '2025-08', 999, 0, 9),
        $record(TimeSeriesFrequencyEnum::MONTHLY, '2025-09-01 00:00:00', '2025-09', 60, 0, 1),
        $record(TimeSeriesFrequencyEnum::MONTHLY, '2026-09-01 00:00:00', '2026-09', 120, 0, 2),
    ]);

    $overview = GetInvoiceCategoryOverview::run($invoiceCategory, $today);

    expect($overview['month'])->toMatchArray(['sales' => 120.0, 'invoices' => 2, 'sales_last_year' => 60.0, 'invoices_last_year' => 1])
        ->and($overview['year'])->toMatchArray(['sales' => 170.0, 'invoices' => 3, 'sales_last_year' => 60.0])
        ->and(array_column($overview['monthly'], 'period'))->toBe(['2025-09', '2026-09'])
        ->and($overview['monthly'][1])->toMatchArray(['invoices' => 2, 'refunds' => 0]);
})->depends('store invoice category');

test('shop fallback invoice category links to its shop dashboard target tab', function (InvoiceCategory $invoiceCategory) {
    $invoiceCategory->settings = ['shop_id' => $this->shop->id];

    expect(ShowInvoiceCategory::make()->getShopTarget($invoiceCategory))->toMatchArray([
        'shop_name' => $this->shop->name,
        'url'       => route('grp.org.shops.show.dashboard.show', [$this->shop->organisation->slug, $this->shop->slug, 'section' => ShopDashboardSectionsEnum::TARGET->value]),
    ])->toHaveKey('month.target')->toHaveKey('month.sales_so_far')->toHaveKey('month.remaining_days');

    $invoiceCategory->type = InvoiceCategoryTypeEnum::IN_COUNTRY;
    expect(ShowInvoiceCategory::make()->getShopTarget($invoiceCategory))->toBeNull();
})->depends('store invoice category');

test('dashboard invoice category row of a shop links to the shop dashboard target tab', function () {
    $row = ['slug' => 'awgifts-romania', 'name' => 'AWGifts Romania', 'organisation_slug' => 'sk', 'shop_slug' => 'ro', 'shop_code' => 'RO'];

    $columns = DashboardInvoiceCategoriesInOrganisationSalesResource::make($row)->resolve()['columns'];

    expect($columns['label']['shop_link']['label'])->toBe('RO')
        ->and(route($columns['label']['shop_link']['route']['name'], $columns['label']['shop_link']['route']['parameters'], false))->toBe('/org/sk/shops/ro/dashboard?section=target')
        ->and(DashboardInvoiceCategoriesInOrganisationSalesResource::make([...$row, 'shop_slug' => null])->resolve()['columns']['label'])->not->toHaveKey('shop_link');
});

test('UI show invoice in invoice category', function (InvoiceCategory $invoiceCategory) {
    $response = get(route('grp.org.accounting.invoice-categories.show.invoices.index', [$this->organisation->slug, $invoiceCategory->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($invoiceCategory) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $invoiceCategory->name)
                    ->etc()
            );
    });
})->depends('store invoice category');


test('customer services open the invoices and refunds of an invoice category, limited to the shops they work in', function () {
    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'CS Visible Category',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SHOP_FALLBACK,
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 1
    ]);
    $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    DB::table('invoices')->where('id', $invoice->id)->update(['invoice_category_id' => $invoiceCategory->id, 'in_process' => false]);

    $otherShop = StoreShop::run($this->organisation, Shop::factory()->definition());

    setPermissionsTeamId($this->group->id);
    $newStaffUser = fn () => \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    )->getUser();

    $invoicesRoute = route('grp.org.accounting.invoice-categories.show.invoices.index', [$this->organisation->slug, $invoiceCategory->slug]);
    $refundsRoute  = route('grp.org.accounting.invoice-categories.show.refunds.index', [$this->organisation->slug, $invoiceCategory->slug]);

    actingAs($newStaffUser());
    get($invoicesRoute)->assertForbidden();
    get($refundsRoute)->assertForbidden();

    $customerServices = $newStaffUser();
    $customerServices->givePermissionTo("crm.{$this->shop->id}.view");
    actingAs($customerServices->refresh());
    get($invoicesRoute)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('data.data', 1)->where('data.data.0.reference', $invoice->reference));
    get($refundsRoute)->assertOk();

    $otherShopStaff = $newStaffUser();
    $otherShopStaff->givePermissionTo("orders.$otherShop->id.view");
    actingAs($otherShopStaff->refresh());
    get($invoicesRoute)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('data.data', 0));
});

test('invoice category invoices list and download the delivery country, within the dates and shops the user can see', function () {
    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'Export By Country Category',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SHOP_FALLBACK,
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 1
    ]);
    $country = \App\Models\Helpers\Country::where('code', 'DE')->firstOrFail();

    $inRange = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    $outOfRange = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    DB::table('invoices')->whereIn('id', [$inRange->id, $outOfRange->id])->update(['invoice_category_id' => $invoiceCategory->id, 'in_process' => false, 'delivery_country_id' => $country->id]);
    DB::table('invoices')->where('id', $inRange->id)->update(['date' => '2026-03-15 10:00:00']);
    DB::table('invoices')->where('id', $outOfRange->id)->update(['date' => '2025-03-15 10:00:00']);
    $customerWithOrder = createCustomer($this->shop);
    $invoiceWithoutDeliveryCountry = StoreInvoice::make()->action($customerWithOrder, Invoice::factory()->definition());
    [, $product] = createProduct($this->shop);
    $order = createOrder($customerWithOrder, $product);
    DB::table('invoices')->where('id', $invoiceWithoutDeliveryCountry->id)->update(['invoice_category_id' => $invoiceCategory->id, 'in_process' => false, 'delivery_country_id' => null, 'order_id' => $order->id, 'date' => '2026-03-16 10:00:00']);
    DB::table('addresses')->where('id', $order->delivery_address_id)->update(['country_id' => $country->id]);

    $otherShop = StoreShop::run($this->organisation, Shop::factory()->definition());
    $otherShopInvoice = StoreInvoice::make()->action(createCustomer($otherShop), Invoice::factory()->definition());
    DB::table('invoices')->where('id', $otherShopInvoice->id)->update(['invoice_category_id' => $invoiceCategory->id, 'in_process' => false, 'date' => '2026-03-15 10:00:00']);

    get(route('grp.org.accounting.invoice-categories.show.invoices.index', [$this->organisation->slug, $invoiceCategory->slug, 'between' => ['date' => '20260101-20261231']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invoiceExportOptions.0.name', 'grp.org.accounting.invoice-categories.show.invoices.index.export')
            ->where('invoiceExportOptions.0.parameters.between.date', '20260101-20261231'));

    get(route('grp.org.accounting.invoice-categories.show.countries.index', [$this->organisation->slug, $invoiceCategory->slug, 'between' => ['date' => '20260101-20261231']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Accounting/InvoicesByCountry')
            ->where('data.data', fn ($rows) => collect($rows)->firstWhere('country_code', 'DE')['number_invoices'] == 2
                && collect($rows)->whereNull('country_code')->first()['number_invoices'] == 1));

    get(route('grp.org.accounting.invoice-categories.show.countries.show.invoices.index', [$this->organisation->slug, $invoiceCategory->slug, 'DE', 'between' => ['date' => '20260101-20261231']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('data.data', 2)
            ->where('invoiceExportOptions.0.parameters.country', 'DE'));

    get(route('grp.org.accounting.invoices_by_country.index', [$this->organisation->slug, 'between' => ['date' => '20260101-20261231']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.data', fn ($rows) => collect($rows)->firstWhere('country_code', 'DE')['number_invoices'] >= 2));

    get(route('grp.org.accounting.invoices_by_country.show.invoices.index', [$this->organisation->slug, 'DE', 'between' => ['date' => '20260101-20261231']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.data', fn ($rows) => collect($rows)->pluck('reference')->contains($inRange->reference)
                && !collect($rows)->pluck('reference')->contains($otherShopInvoice->reference)));

    setPermissionsTeamId($this->group->id);
    $customerServices = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    )->getUser();
    $customerServices->givePermissionTo("crm.{$this->shop->id}.view");
    actingAs($customerServices->refresh());

    $csv = get(route('grp.org.accounting.invoice-categories.show.invoices.index.export', [$this->organisation->slug, $invoiceCategory->slug, 'between' => ['date' => '20260101-20261231']]))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('Delivery country')
        ->and($csv)->toContain($inRange->reference.',2026-03-15')
        ->and($csv)->toContain($country->name.',DE')
        ->and(collect(explode("\n", $csv))->first(fn ($line) => str_starts_with($line, $invoiceWithoutDeliveryCountry->reference.',')))->toContain($country->name.',DE')
        ->and($csv)->not->toContain($outOfRange->reference)
        ->and($csv)->not->toContain($otherShopInvoice->reference);
});

test('billing region and tax code report groups invoices and refunds like Aurora, and opens the invoices behind a row', function () {
    $originalCountryId = $this->organisation->country_id;
    $countryId         = fn (string $code) => \App\Models\Helpers\Country::where('code', $code)->value('id');
    DB::table('organisations')->where('id', $this->organisation->id)->update(['country_id' => $countryId('GB')]);
    [$standardTax, $euTax] = \App\Models\Helpers\TaxCategory::orderBy('id')->limit(2)->get()->all();

    $newInvoice = function (string $billingCountryCode, int $taxCategoryId, string $type, string $date) use ($countryId) {
        $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
        DB::table('invoices')->where('id', $invoice->id)->update([
            'billing_country_id' => $countryId($billingCountryCode),
            'tax_category_id'    => $taxCategoryId,
            'type'               => $type,
            'in_process'         => false,
            'date'               => $date,
            'org_net_amount'     => 100,
            'tax_amount'         => 20,
            'total_amount'       => 120,
            'org_exchange'       => 1,
        ]);

        return $invoice;
    };

    try {
        $gbInvoice   = $newInvoice('GB', $standardTax->id, 'invoice', '2031-02-10 10:00:00');
        $manxRefund  = $newInvoice('IM', $standardTax->id, 'refund', '2031-02-11 10:00:00');
        $newInvoice('DE', $euTax->id, 'invoice', '2031-02-12 10:00:00');
        $newInvoice('GB', $standardTax->id, 'invoice', '2031-04-10 10:00:00');
        $between     = ['date' => '20310201-20310228'];

        get(route('grp.org.reports.billing-region-tax-code', [$this->organisation->slug, 'between' => $between]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Org/Reports/BillingRegionTaxCategoryReport')
                ->where('data.data', function ($rows) use ($standardTax, $euTax) {
                    $gbim = collect($rows)->first(fn ($row) => $row['billing_region'] === 'GBIM' && $row['tax_category_id'] === $standardTax->id);
                    $eu   = collect($rows)->first(fn ($row) => $row['billing_region'] === 'EU' && $row['tax_category_id'] === $euTax->id);

                    return count($rows) === 2
                        && $gbim['number_invoices'] === 1 && $gbim['number_refunds'] === 1 && (float) $gbim['org_total_amount'] === 240.0
                        && $eu['number_invoices'] === 1 && $eu['number_refunds'] === 0;
                })
                ->where('queryBuilderProps.default.footerRows.data.0.number_invoices', 2)
                ->where('queryBuilderProps.default.footerRows.data.0.number_refunds', 1)
                ->where('billing_region_labels.GBIM', 'GB+IM'));

        get(route('grp.org.reports.billing-region-tax-code.invoices', [$this->organisation->slug, 'GBIM', $standardTax->id, 'between' => $between]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Org/Reports/BillingRegionTaxCategoryInvoices')
                ->where('data.data', fn ($rows) => collect($rows)->pluck('reference')->sort()->values()->all() === collect([$gbInvoice->reference, $manxRefund->reference])->sort()->values()->all()));

        get(route('grp.org.reports.billing-region-tax-code.invoices', [$this->organisation->slug, 'Mars', $standardTax->id]))->assertNotFound();
    } finally {
        DB::table('organisations')->where('id', $this->organisation->id)->update(['country_id' => $originalCountryId]);
    }
});

test('UI Edit invoice categories', function (InvoiceCategory $invoiceCategory) {
    $response = get(route('grp.org.accounting.invoice-categories.edit', [$this->organisation->slug, $invoiceCategory->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData')
            ->has('pageHead')
            ->has('breadcrumbs', 3);
    });
})->depends('store invoice category');

test('update invoice category', function (InvoiceCategory $invoiceCategory) {
    $invoiceCategory = UpdateInvoiceCategory::make()->action($invoiceCategory, [
        'name'  => 'Test Up Inv Cate',
        'state' => InvoiceCategoryStateEnum::CLOSED
    ]);

    $invoiceCategory->refresh();

    expect($invoiceCategory)->toBeInstanceOf(InvoiceCategory::class)
        ->and($invoiceCategory->name)->toBe('Test Up Inv Cate')
        ->and($invoiceCategory->state)->toBe(InvoiceCategoryStateEnum::CLOSED);

    return $invoiceCategory;
})->depends('store invoice category');

test('UI show accounting dashboard', function () {
    $response = get(route('grp.org.accounting.dashboard', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/AccountingDashboard')
            ->has('title')
            ->has('breadcrumbs', 2)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Accounting')
                    ->etc()
            )
            ->has('flatTreeMaps')
            ->has('payment_methods.periods.1m.summary.methods')
            ->has('payment_methods.periods.1q.summary.methods')
            ->has('payment_methods.periods.1y.summary.methods')
            ->has('invoice_countries.periods.1m.countries')
            ->has('invoice_countries.periods.1y.between')
            ->where('invoice_countries.route.name', 'grp.org.accounting.invoices_by_country.index')
            ->where('invoice_countries.route.parameters.organisation', $this->organisation->slug)
            ->where('routes.cash_flow.name', 'grp.org.accounting.cash_flow.index')
            ->missing('financials')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->has('financials.cash.amount')
                ->has('financials.receivables.ageing', 5)
                ->has('financials.forecast.horizons', 3)
                ->has('cashFlow.periods', \App\Actions\Accounting\BankBalance\UI\ShowCashFlow::PERIODS)
                ->has('profitAndLoss.months', \App\Actions\Accounting\ProfitAndLoss\UI\ShowProfitAndLoss::MONTHS))
            ->where('intervals.value', '1m');
    });
});

test('UI show list payment service providers', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.accounting.org_payment_service_providers.index', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/SelectPaymentServiceProviders')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Payment Service Providers')
                    ->etc()
            )
            ->has('data')
            ->has('paymentAccountTypes');
    });
});

test('UI show organisation payment service provider', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();

    $response = get(route('grp.org.accounting.org_payment_service_providers.show', [$this->organisation->slug, $orgPaymentServiceProvider->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($orgPaymentServiceProvider) {
        $page
            ->component('Org/Accounting/OrgPaymentServiceProvider')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $orgPaymentServiceProvider->slug)
                    ->etc()
            )
            ->has('navigation')
            ->has('tabs');
    });
});

test('UI show organisation payment service provider (payment accounts tab)', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();

    $response = get('http://app.aiku.test/org/'.$this->organisation->slug.'/accounting/providers/'.$orgPaymentServiceProvider->slug.'?tab=payment_accounts');

    $response->assertInertia(function (AssertableInertia $page) use ($orgPaymentServiceProvider) {
        $page
            ->component('Org/Accounting/OrgPaymentServiceProvider')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $orgPaymentServiceProvider->slug)
                    ->etc()
            )
            ->has('navigation')
            ->has('tabs');
    });
});

test('UI show organisation payment service provider (payments tab)', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();
    $response                  = get('http://app.aiku.test/org/'.$this->organisation->slug.'/accounting/providers/'.$orgPaymentServiceProvider->slug.'?tab=payments');

    $response->assertInertia(function (AssertableInertia $page) use ($orgPaymentServiceProvider) {
        $page
            ->component('Org/Accounting/OrgPaymentServiceProvider')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $orgPaymentServiceProvider->slug)
                    ->etc()
            )
            ->has('navigation')
            ->has('tabs');
    });
});

test('UI index payment account shops', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();
    $paymentAccount            = $orgPaymentServiceProvider->paymentAccounts->first();
    $response                  = get(
        route(
            'grp.org.accounting.payment-accounts.show.shops.index',
            [$this->organisation->slug, $paymentAccount->slug]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($orgPaymentServiceProvider) {
        $page
            ->component('Org/Accounting/PaymentAccountShops')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->has('subNavigation')
                    ->where('title', 'Payment Account Shops')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show organisation payment service provider (history tab)', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();
    $response                  = get('http://app.aiku.test/org/'.$this->organisation->slug.'/accounting/providers/'.$orgPaymentServiceProvider->slug.'?tab=history');

    $response->assertInertia(function (AssertableInertia $page) use ($orgPaymentServiceProvider) {
        $page
            ->component('Org/Accounting/OrgPaymentServiceProvider')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $orgPaymentServiceProvider->slug)
                    ->etc()
            )
            ->has('navigation')
            ->has('tabs');
    });
});

test('UI show list payment accounts in organisation payment service provider', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();
    $response                  = get(
        route(
            'grp.org.accounting.org_payment_service_providers.show.payment-accounts.index',
            [$this->organisation->slug, $orgPaymentServiceProvider->slug]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($orgPaymentServiceProvider) {
        $page
            ->component('Org/Accounting/PaymentAccounts')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Payment Accounts')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show payment account in organisation payment service provider', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();
    $paymentAccount            = $orgPaymentServiceProvider->paymentAccounts->first();
    $response                  = get(route('grp.org.accounting.org_payment_service_providers.show.payment-accounts.show', [
        $this->organisation->slug,
        $orgPaymentServiceProvider->slug,
        $paymentAccount->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) use ($paymentAccount) {
        $page
            ->component('Org/Accounting/PaymentAccount')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $paymentAccount->name)
                    ->has('actions')
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show payment account in organisation payment service provider (stats tab)', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();
    $paymentAccount            = $orgPaymentServiceProvider->paymentAccounts->first();
    $response                  = get('http://app.aiku.test/org/'.$this->organisation->slug.'/accounting/providers/'.$orgPaymentServiceProvider->slug.'/accounts/'.$paymentAccount->slug.'?tab=stats');

    $response->assertInertia(function (AssertableInertia $page) use ($paymentAccount) {
        $page
            ->component('Org/Accounting/PaymentAccount')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $paymentAccount->name)
                    ->has('actions')
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show payment account in organisation payment service provider (history tab)', function () {
    $orgPaymentServiceProvider = $this->organisation->orgPaymentServiceProviders->first();
    $paymentAccount            = $orgPaymentServiceProvider->paymentAccounts->first();
    $response                  = get('http://app.aiku.test/org/'.$this->organisation->slug.'/accounting/providers/'.$orgPaymentServiceProvider->slug.'/accounts/'.$paymentAccount->slug.'?tab=history');

    $response->assertInertia(function (AssertableInertia $page) use ($paymentAccount) {
        $page
            ->component('Org/Accounting/PaymentAccount')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $paymentAccount->name)
                    ->has('actions')
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show list payment accounts', function () {
    $response = get(route('grp.org.accounting.payment-accounts.index', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/PaymentAccounts')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Payment Accounts')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI create payment account', function () {
    $response = get(route('grp.org.accounting.payment-accounts.create', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has('breadcrumbs', 1)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'New payment account')
                    ->has('actions')
                    ->etc()
            )
            ->has('formData.blueprint.0.fields', 6);
    });
});

test('UI edit payment account', function () {
    $paymentAccount = $this->organisation->paymentAccounts->first();
    $response       = get(route('grp.org.accounting.payment-accounts.edit', [$this->organisation->slug, $paymentAccount->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($paymentAccount) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $paymentAccount->code)
                    ->etc()
            )
            ->has('formData.blueprint.0.fields', 2);
    });
});

test('UI show shop payment methods', function () {
    $response = get(route('grp.org.shops.show.dashboard.payments.accounting.payments.methods.index', [$this->organisation->slug, $this->shop->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/PaymentMethods')
            ->has('title')
            ->has('pageHead.subNavigation')
            ->has('data.currency_code')
            ->has('data.rows');
    });
});

test('UI show list payments', function () {
    $response = get(route('grp.org.accounting.payments.index', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Payments')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Payments')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show list invoices in group', function () {
    $response = get(route('grp.overview.accounting.invoices.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show list invoices', function () {
    $response = get(route('grp.org.accounting.invoices.index', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show list paid invoices', function () {
    $response = get(route('grp.org.accounting.paid_invoices.index', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show list unpaid invoices', function () {
    $response = get(route('grp.org.accounting.unpaid_invoices.index', $this->organisation->slug));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show list invoices in shop', function () {
    $this->withoutExceptionHandling();
    $shop     = $this->shop;
    $response = get(route('grp.org.shops.show.dashboard.invoices.index', [$this->organisation->slug, $shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show list unpaid invoices in shop', function () {
    $this->withoutExceptionHandling();
    $shop     = $this->shop;
    $response = get(route('grp.org.shops.show.dashboard.invoices.unpaid.index', [$this->organisation->slug, $shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show list invoices in customer', function () {
    $this->withoutExceptionHandling();
    $shop     = $this->shop;
    $customer = createCustomer($shop);
    $response = get(route('grp.org.shops.show.crm.customers.show.invoices.index', [$this->organisation->slug, $shop->slug, $customer->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($customer) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has('breadcrumbs')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('tabs')
            ->has('invoices');
    });
});


test('UI show invoice in Organisation', function () {
    $this->withoutExceptionHandling();
    $shop     = $this->shop;
    $customer = createCustomer($shop);
    $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $response = get(route('grp.org.accounting.invoices.show', [$this->organisation->slug, $invoice->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($invoice) {
        $page->component('Org/Accounting/Invoice')
            ->has('title')
            ->has('breadcrumbs')
            ->has(
                'navigation',
                fn (AssertableInertia $page) => $page
                    ->has('previous')
                    ->has('next')
            )
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('model', 'Invoice')
                    ->where('title', $invoice->reference)
                    ->etc()
            )
            ->has(
                'tabs',
                fn (AssertableInertia $page) => $page
                    ->has('current')
                    ->has('navigation')
            )
            ->has('order_summary', 4)
            ->has('invoiceExportOptions')
            ->has(
                'box_stats',
                fn (AssertableInertia $page) => $page
                    ->has('delivery_notes')
                    ->has(
                        'customer',
                        fn (AssertableInertia $page) => $page
                            ->has('slug')
                            ->has('reference')
                            ->has('route')
                            ->has('contact_name')
                            ->has('name')
                            ->has('location')
                            ->has('phone')
                            ->has('fiscal_name')
                    )
                    ->has(
                        'information',
                        fn (AssertableInertia $page) => $page
                            ->has('paid_amount')
                            ->has('pay_amount')
                    )
            )
            ->has('invoice');
    });
});

test('UI show invoice in Shop', function () {
    $this->withoutExceptionHandling();
    $shop     = $this->shop;
    $customer = createCustomer($shop);
    $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $response = get(route('grp.org.shops.show.dashboard.invoices.show', [$this->organisation->slug, $shop->slug, $invoice->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($invoice) {
        $page->component('Org/Accounting/Invoice')
            ->has('title')
            ->has('breadcrumbs')
            ->has(
                'navigation',
                fn (AssertableInertia $page) => $page
                    ->has('previous')
                    ->has('next')
            )
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('model', 'Invoice')
                    ->where('title', $invoice->reference)
                    ->etc()
            )
            ->has(
                'tabs',
                fn (AssertableInertia $page) => $page
                    ->has('current')
                    ->has('navigation')
            )
            ->has('order_summary', 4)
            ->has('invoiceExportOptions')
            ->has(
                'box_stats',
                fn (AssertableInertia $page) => $page
                    ->has('delivery_notes')
                    ->has(
                        'customer',
                        fn (AssertableInertia $page) => $page
                            ->has('slug')
                            ->has('reference')
                            ->has('route')
                            ->has('contact_name')
                            ->has('name')
                            ->has('location')
                            ->has('phone')
                            ->has('fiscal_name')
                    )
                    ->has(
                        'information',
                        fn (AssertableInertia $page) => $page
                            ->has('paid_amount')
                            ->has('pay_amount')
                    )
            )
            ->has('invoice');
    });
});

test('UI show invoice navigation follows the bucket it was opened from', function () {
    $this->withoutExceptionHandling();

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $makeInvoice = function (string $date, InvoicePayStatusEnum $payStatus) use ($customer) {
        $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        $invoice->update(['date' => $date, 'pay_status' => $payStatus, 'in_process' => false]);

        return $invoice->refresh();
    };

    // Anchored to this month, not fixed dates. These only ever need to be ordered relative
    // to each other, and a hardcoded date drifts into a neighbouring month as the calendar
    // moves: 2026-07-18/19/20 sat harmlessly in July and on the first of August landed in
    // now()->subMonth(), inflating the period totals another test in this file asserts on.
    // The window also must not contain now(): records other tests create at now() would land
    // between these and become the neighbours, as on CI at 02:39 UTC on the 1st.
    $anchor = now()->day > 15 ? now()->startOfMonth() : now()->startOfMonth()->addDays(20);

    $newest = $makeInvoice($anchor->copy()->addHours(4)->toDateTimeString(), InvoicePayStatusEnum::UNPAID);
    $paid   = $makeInvoice($anchor->copy()->addHours(3)->toDateTimeString(), InvoicePayStatusEnum::PAID);
    $middle = $makeInvoice($anchor->copy()->addHours(2)->toDateTimeString(), InvoicePayStatusEnum::UNPAID);
    $oldest = $makeInvoice($anchor->copy()->addHours(1)->toDateTimeString(), InvoicePayStatusEnum::UNPAID);

    $showRoute = fn ($invoice) => route('grp.org.shops.show.dashboard.invoices.show', [$this->organisation->slug, $this->shop->slug, $invoice->slug]);

    get($showRoute($middle).'?bucket=unpaid')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $newest->reference)
            ->where('navigation.next.label', $oldest->reference)
            ->etc()
    );

    get($showRoute($middle).'?bucket=unpaid&bucket_sort=date')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $oldest->reference)
            ->where('navigation.next.label', $newest->reference)
            ->etc()
    );

    expect($paid->pay_status)->toBe(InvoicePayStatusEnum::PAID);
});

test('Delete invoice', function () {
    $this->withoutExceptionHandling();
    $shop     = $this->shop;
    $customer       = createCustomer($shop);
    $invoicesBefore = $customer->stats->number_invoices;
    $invoice        = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    expect($customer->refresh()->stats->number_invoices)->toBe($invoicesBefore + 1);

    $invoice = DeleteInvoice::make()->action($invoice, [
        'deleted_note' => 'test'
    ]);
    $customer->refresh();
    expect($invoice->trashed())->toBeTrue()
        ->and($customer->stats->number_invoices)->toBe($invoicesBefore);

    return $invoice;
});

test('UI index invoices deleted', function (Invoice $invoice) {
    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.org.shops.show.dashboard.invoices.deleted.index',
            [$this->organisation->slug, $invoice->shop->slug]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/DeletedInvoices')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->has('subNavigation')
                    ->where('title', 'Deleted Invoices')
                    ->etc()
            )
            ->has('data');
    });
})->depends('Delete invoice');

test('UI show invoices deleted', function (Invoice $invoice) {
    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.org.accounting.deleted_invoices.show',
            [$this->organisation->slug, $invoice->slug]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($invoice) {
        $page
            ->component('Org/Accounting/InvoiceDeleted')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $invoice->reference)
                    ->etc()
            )
            ->has('exportPdfRoute')
            ->has('invoice')
            ->has('tabs')
            ->has('order_summary')
            ->has('box_stats');
    });
})->depends('Delete invoice');


test('Store invoice refund', function () {
    $this->withoutExceptionHandling();
    $shop     = $this->shop;
    $customer = createCustomer($shop);


    $tradeUnits = [
        [
            'id'       => $this->tradeUnit1->id,
            'quantity' => 1,
        ]
    ];

    $productData        = array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => $tradeUnits,
            'price'       => 100,
            'unit'        => 'unit'
        ]
    );
    $product            = StoreProduct::make()->action($shop, $productData);
    $invoice            = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoiceTransaction = StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 10,
        'gross_amount'    => 1000,
        'net_amount'      => 1000,
    ]);
    expect($invoiceTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and($invoice)->toBeInstanceOf(Invoice::class);

    $refund = StoreRefund::make()->action($invoice, []);
    expect($refund)->toBeInstanceOf(Invoice::class)
        ->and($refund->type)->toBe(InvoiceTypeEnum::REFUND);

    return $refund;
});

test('Store invoice refund transaction', function (Invoice $refund) {
    $this->withoutExceptionHandling();

    $originalInvoice = $refund->originalInvoice;

    $transaction = $originalInvoice->invoiceTransactions()->first();

    $refundTransaction = StoreRefundInvoiceTransaction::make()->action($refund, $transaction, [
        'net_amount' => $transaction->net_amount,
    ]);

    $refund->refresh();
    expect($refundTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and((float) $refundTransaction->net_amount)->toBe(-1000.0)
        ->and((float) $refundTransaction->gross_amount)->toBe((float) $refundTransaction->net_amount);

    return $refund;
})->depends('Store invoice refund');

test('refund keeps the tax number of the original invoice', function () {
    $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    $invoice->update([
        'tax_number'        => 'GB123456789',
        'tax_number_status' => 'valid',
        'tax_number_valid'  => true,
        'identity_document_number' => '12345678Z',
        'fiscal_name'       => 'Fiscal Name SL',
    ]);

    $refund = StoreRefund::make()->action($invoice, []);

    expect($refund->tax_number)->toBe('GB123456789')
        ->and($refund->getRawOriginal('tax_number_status'))->toBe('valid')
        ->and($refund->tax_number_valid)->toBeTrue()
        ->and($refund->identity_document_number)->toBe('12345678Z')
        ->and($refund->fiscal_name)->toBe('Fiscal Name SL');
});

test('a refund of the whole net credits the VAT its invoice charged, even a marketplace figure off Aiku rounding', function () {
    $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    $invoice->update(['tax_category_id' => TaxCategory::where('rate', 0.2)->firstOrFail()->id]);
    $line = StoreInvoiceTransactionFromShipping::make()->action($invoice, null, [
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 62.52,
        'net_amount'      => 62.52,
    ]);
    // HELP-5218: Faire charged 12.51 (rounded per line), not 20% of 62.52
    $invoice->update(['net_amount' => 62.52, 'tax_amount' => 12.51, 'total_amount' => 75.03]);

    $partial = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($partial, $line, ['net_amount' => 62.51]);
    expect((float) $partial->refresh()->tax_amount)->not->toBe(-12.51);
    $partial->invoiceTransactions()->forceDelete();
    $partial->forceDelete();

    $refund = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($refund, $line->refresh(), ['net_amount' => 62.52]);
    $refund->refresh();

    expect((float) $refund->net_amount)->toBe(-62.52)
        ->and((float) $refund->tax_amount)->toBe(-12.51)
        ->and((float) $refund->total_amount)->toBe(-75.03);

    $invoice->update(['tax_amount' => 50]);
    CalculateInvoiceTotals::make()->action($refund->fresh());
    expect((float) $refund->refresh()->tax_amount)->toBe(-12.5);
});

test('refund pdf lines include shipping and charge refunds', function () {
    $this->withoutExceptionHandling();
    $customer = createCustomer($this->shop);
    $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

    $noProductData = [
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 10,
        'net_amount'      => 10,
    ];
    $shippingTransaction = StoreInvoiceTransactionFromShipping::make()->action($invoice, null, $noProductData);
    $chargeTransaction   = StoreInvoiceTransactionFromCharge::make()->action($invoice, null, $noProductData);

    $refund = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($refund, $shippingTransaction, ['net_amount' => 10]);
    StoreRefundInvoiceTransaction::make()->action($refund, $chargeTransaction, ['net_amount' => 10]);

    $invoiceLineTypes = PdfInvoice::make()->getInvoicePdfTransactions($invoice->refresh())->pluck('model_type')->all();
    $refundLineTypes  = PdfInvoice::make()->getInvoicePdfTransactions($refund->refresh())->pluck('model_type')->all();

    expect($invoiceLineTypes)->not->toContain('ShippingZone')
        ->and($invoiceLineTypes)->not->toContain('Charge')
        ->and($refundLineTypes)->toContain('ShippingZone')
        ->and($refundLineTypes)->toContain('Charge');

    $renderedPdfHtml = function (Invoice $document): string {
        $viewData = null;
        Event::listen('composing: invoices.templates.pdf.invoice', function ($view) use (&$viewData) {
            $viewData ??= $view->getData();
        });
        PdfInvoice::make()->getInvoicePdfContent($document);

        return view('invoices.templates.pdf.invoice', $viewData)->render();
    };

    expect($renderedPdfHtml($refund->refresh()))->not->toContain(__('Discount').'</td>')
        ->and(PdfInvoice::make()->processDataExportPdf($invoice)->headers->get('Content-Disposition'))->toBe('inline; filename="'.$invoice->slug.'-invoice.pdf"')
        ->and(PdfInvoice::make()->processDataExportPdf($refund)->headers->get('Content-Disposition'))->toBe('inline; filename="'.$refund->slug.'-credit-note.pdf"');

    expect($renderedPdfHtml($invoice->refresh()))->not->toContain(__('Incoterms'))->not->toContain(__('Net Weight'));

    PdfInvoice::make()->handle($invoice, ['incoterms' => 'DAP', 'net_weight' => 107.5, 'weight' => true]);
    $exportHtml = $renderedPdfHtml($invoice->refresh());

    expect($exportHtml)->toContain(__('Incoterms').': <b>DAP</b>')
        ->and($exportHtml)->toContain(__('Net Weight').': <b>107.5 kg</b>')
        ->and($invoice->data['pdf_columns']['weight'])->toBeTrue();

    PdfInvoice::make()->handle($invoice, ['incoterms' => null]);
    $clearedHtml = $renderedPdfHtml($invoice->refresh());

    expect($clearedHtml)->not->toContain(__('Incoterms'))
        ->and($clearedHtml)->toContain(__('Net Weight').': <b>107.5 kg</b>');

    PdfInvoice::make()->handle($invoice, ['net_weight' => '1234.567']);
    expect($renderedPdfHtml($invoice->refresh()))->toContain(__('Net Weight').': <b>1234.567 kg</b>');

    PdfInvoice::make()->handle($invoice, ['net_weight' => '0.0']);
    expect($renderedPdfHtml($invoice->refresh()))->not->toContain(__('Net Weight'));
});

test('shipping and charge invoice lines point to the asset of the zone and of the charge, not to their ids', function () {
    $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());

    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'invoice asset schema']);
    $shippingZone       = StoreShippingZone::make()->action($shippingZoneSchema, [
        'code'        => 'ZONE-INV-ASSET',
        'name'        => 'Invoice asset zone',
        'status'      => true,
        'price'       => ['type' => 'TBC'],
        'territories' => [],
        'position'    => 1,
        'is_failover' => false,
    ]);
    $charge = StoreCharge::make()->action($this->shop, [
        'code'        => 'INV-ASSET-'.$this->shop->code,
        'name'        => 'Invoice asset charge',
        'description' => 'Invoice asset charge',
        'state'       => ChargeStateEnum::ACTIVE,
        'trigger'     => ChargeTriggerEnum::PAYMENT_ACCOUNT,
        'type'        => ChargeTypeEnum::PAYMENT,
    ]);

    $noProductData = [
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 10,
        'net_amount'      => 10,
    ];
    $shippingLine = StoreInvoiceTransactionFromShipping::make()->action($invoice, $shippingZone, $noProductData);
    $chargeLine   = StoreInvoiceTransactionFromCharge::make()->action($invoice, $charge, $noProductData);

    expect($shippingZone->asset_id)->not->toBe($shippingZone->id)
        ->and($charge->asset_id)->not->toBe($charge->id)
        ->and($shippingLine->asset_id)->toBe($shippingZone->asset_id)
        ->and($shippingLine->historic_asset_id)->toBe($shippingZone->current_historic_asset_id)
        ->and($chargeLine->asset_id)->toBe($charge->asset_id)
        ->and($chargeLine->historic_asset_id)->toBe($charge->current_historic_asset_id);
});

test('the invoice of an export order leaves free lines such as gold reward gifts off the pdf (HELP-5152)', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);
    $customer      = createCustomer($this->shop);
    [, $product]   = createProduct($this->shop);
    $order         = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id]);

    foreach ([20, 0] as $amount) {
        StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
            'date'            => now(),
            'tax_category_id' => $invoice->tax_category_id,
            'quantity'        => 1,
            'gross_amount'    => $amount,
            'net_amount'      => $amount,
        ]);
    }

    $lineAmounts = fn () => PdfInvoice::make()->getInvoicePdfTransactions($invoice->refresh())->map(fn ($line) => (float) $line->net_amount)->values()->all();

    $order->update(['is_export' => false]);
    expect($lineAmounts())->toEqualCanonicalizing([20.0, 0.0]);

    $order->update(['is_export' => true]);
    expect($lineAmounts())->toBe([20.0]);
});

test('refunding a line already refunded in full totals the refund at zero and refuses to finalise it', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);
    $customer    = createCustomer($this->shop);
    [, $product] = createProduct($this->shop);
    $invoice     = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $transaction = StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 2,
        'gross_amount'    => 200,
        'net_amount'      => 200,
    ]);

    $firstRefund = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($firstRefund, $transaction, ['net_amount' => 200]);
    \App\Actions\Accounting\Invoice\UI\FinaliseRefund::make()->action($firstRefund->refresh(), []);

    $secondRefund = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($secondRefund, $transaction->refresh(), ['net_amount' => 200]);
    $secondRefund->refresh();

    expect($secondRefund->invoiceTransactions()->count())->toBe(0)
        ->and((float) $secondRefund->net_amount)->toBe(0.0)
        ->and((float) $secondRefund->total_amount)->toBe(0.0);

    \Pest\Laravel\post(route('grp.models.refund.finalise', [$secondRefund]))
        ->assertSessionHasErrors('message');
    expect($secondRefund->refresh()->in_process)->toBeTrue();
});

test('Delete Refund', function (Invoice $refund) {
    $this->withoutExceptionHandling();
    $customer = $refund->customer;
    $refundsBefore = $customer->stats->number_invoices_type_refund;
    expect($refund->in_process)->toBeTrue();

    ForceDeleteRefund::make()->handle($refund);
    $customer->refresh();
    expect($customer->stats->number_invoices_type_refund)->toBe($refundsBefore)
        ->and(Invoice::withTrashed()->find($refund->id))->toBeNull();
})->depends('Store invoice refund');

test('UI index customer balances', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $customer->updateQuietly(['balance' => 12.5]);

    $response = get(route('grp.org.accounting.balances.index', [$this->organisation->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($customer) {
        $page->component('Org/Accounting/CustomerBalances')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Customer Balances')
                    ->etc()
            )
            ->where('data.data', fn ($rows) => collect($rows)->firstWhere('id', $customer->id)['shop_type'] === $customer->shop->type->value);
    });
});

test('UI get section route accounting balance index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.accounting.balances.index', [
        'organisation' => $this->organisation->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_ACCOUNTING->value)
        ->and($sectionScope->model_slug)->toBe($this->organisation->slug);
});

test('UI get section route group overview hub (accounting)', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.overview.hub', []);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::GROUP_OVERVIEW->value)
        ->and($sectionScope->model_slug)->toBe($this->organisation->group->slug);
});


test('delete payment service provider', function () {
    /** @var Group $group */
    $group = $this->group;
    expect($group->paymentServiceProviders()->count())->toBe(11);
    $paymentServiceProvider = PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first();
    DeletePaymentServiceProvider::make()->action($paymentServiceProvider);
    $group->refresh();
    expect($group->paymentServiceProviders()->count())->toBe(10);
});

test('hydrate invoice categories', function () {
    $this->artisan('hydrate:invoice_categories')->assertExitCode(0);
    HydrateInvoiceCategories::run(InvoiceCategory::first());
});


test('export isdoc invoice', function () {
    $invoice = Invoice::first();
    $invoice->update([
        'uuid' => Str::uuid(),
    ]);
    $customer = $invoice->customer;
    $customer->updateQuietly(['contact_name' => 'Jana Kontaktna']);
    $customer->taxNumber ?? $customer->taxNumber()->create(['number' => '2021965990', 'country_code' => 'SK']);

    DB::listen(fn () => gc_collect_cycles());
    $result = ISDocInvoice::run($invoice->fresh());

    $document = new DOMDocument();
    $document->loadXML($result);
    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('i', 'http://isdoc.cz/namespace/2013');
    $children   = fn (string $path) => array_map(fn (DOMNode $node) => $node->localName, iterator_to_array($xpath->query($path.'/*')));
    $lineTotals = array_map(fn (DOMNode $node) => (float) $node->textContent, iterator_to_array($xpath->query('/i:Invoice/i:InvoiceLines/i:InvoiceLine/i:LineExtensionAmountTaxInclusive')));

    expect($result)->toStartWith('<?xml')
        ->and($children('/i:Invoice/i:AccountingCustomerParty/i:Party'))->toBe(['PartyIdentification', 'PartyName', 'PostalAddress', 'PartyTaxScheme', 'Contact'])
        ->and($children('/i:Invoice/i:LegalMonetaryTotal'))->toBe([
            'TaxExclusiveAmount',
            'TaxInclusiveAmount',
            'AlreadyClaimedTaxExclusiveAmount',
            'AlreadyClaimedTaxInclusiveAmount',
            'DifferenceTaxExclusiveAmount',
            'DifferenceTaxInclusiveAmount',
            'PaidDepositsAmount',
            'PayableAmount',
        ])
        ->and($children('/i:Invoice/i:TaxTotal'))->toContain('TaxAmount')
        ->and(round((float) $xpath->evaluate('string(/i:Invoice/i:LegalMonetaryTotal/i:TaxInclusiveAmount)'), 4))->toBe(round(array_sum($lineTotals), 4))
        ->and((float) $xpath->evaluate('string(/i:Invoice/i:LegalMonetaryTotal/i:TaxExclusiveAmount)'))->toBe((float) $invoice->net_amount)
        ->and((float) $xpath->evaluate('string(/i:Invoice/i:TaxTotal/i:TaxAmount)'))->toBe((float) $invoice->tax_amount);

    $number = new ReflectionMethod(ISDocInvoice::class, 'number');

    expect((string) $number->invoke(new ISDocInvoice(), '18.60'))->toBe('18.60')
        ->and((string) $number->invoke(new ISDocInvoice(), -3.72))->toBe('-3.72')
        ->and(fn () => $number->invoke(new ISDocInvoice(), null))->toThrow(UnexpectedValueException::class)
        ->and(fn () => $number->invoke(new ISDocInvoice(), ''))->toThrow(UnexpectedValueException::class)
        ->and(fn () => $number->invoke(new ISDocInvoice(), 0.00005))->toThrow(UnexpectedValueException::class)
        ->and(fn () => $number->invoke(new ISDocInvoice(), '+5.00'))->toThrow(UnexpectedValueException::class);
});

test('export omega invoice', function () {
    $invoice = Invoice::first();
    $result  = OmegaInvoice::run($invoice);
    expect($result)->toStartWith('R00');
});

test('export omega invoice (many)', function () {
    $shop     = $this->shop;
    $customer = createCustomer($shop);
    $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

    $result = OmegaManyInvoice::run($invoice->organisation, [
        'filter' => $invoice->date->format('Ymd').'-'.$invoice->date->format('Ymd'),
        'bucket' => 'all',
        'type'   => 'invoice',
    ], $invoice->shop);

    expect($result)->toBeInstanceOf(StreamedResponse::class);
});

/*
|--------------------------------------------------------------------------
| Enums: exercise every case through every public method
|--------------------------------------------------------------------------
*/

test('accounting enums: cases and instance/static methods', function () {
    $enums = [
        \App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::class,
        \App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum::class,
        \App\Enums\Accounting\Intrastat\IntrastatDeliveryTermsEnum::class,
        \App\Enums\Accounting\Intrastat\IntrastatNatureOfTransactionEnum::class,
        \App\Enums\Accounting\Intrastat\IntrastatTransportModeEnum::class,
        \App\Enums\Accounting\Invoice\InvoicePayDetailedStatusEnum::class,
        \App\Enums\Accounting\Invoice\InvoicePayStatusEnum::class,
        \App\Enums\Accounting\Invoice\InvoiceTypeEnum::class,
        \App\Enums\Accounting\InvoiceCategory\InvoiceCategoryStateEnum::class,
        \App\Enums\Accounting\InvoiceCategory\InvoiceCategoryTypeEnum::class,
        \App\Enums\Accounting\MitSavedCard\MitSavedCardStateEnum::class,
        \App\Enums\Accounting\OrderPaymentApiPoint\OrderPaymentApiPointStateEnum::class,
        \App\Enums\Accounting\Payment\PaymentClassEnum::class,
        \App\Enums\Accounting\Payment\PaymentStateEnum::class,
        \App\Enums\Accounting\Payment\PaymentStatusEnum::class,
        \App\Enums\Accounting\Payment\PaymentSubsequentStatusEnum::class,
        \App\Enums\Accounting\Payment\PaymentTypeEnum::class,
        \App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum::class,
        \App\Enums\Accounting\PaymentAccountShop\PaymentAccountShopStateEnum::class,
        \App\Enums\Accounting\PaymentGatewayLog\PaymentGatewayLogStateEnum::class,
        \App\Enums\Accounting\PaymentGatewayLog\PaymentGatewayLogStatusEnum::class,
        \App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderEnum::class,
        \App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderStateEnum::class,
        \App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderTypeEnum::class,
        \App\Enums\Accounting\TopUp\TopUpStatusEnum::class,
        \App\Enums\Accounting\TopUpPaymentApiPoint\TopUpPaymentApiPointStateEnum::class,
    ];

    $noArgInstanceMethods = ['label', 'stateIcon', 'typeIcon', 'snake'];
    $noArgStaticMethods   = ['labels', 'capitalizedLabels', 'typeIcon', 'stateIcon', 'getOptions',
        'getDecreaseReasons', 'getIncreaseReasons', 'shortLabels', 'values'];

    foreach ($enums as $enum) {
        expect($enum::cases())->not->toBeEmpty();

        foreach ($enum::cases() as $case) {
            expect($case->value)->toBeString();
            foreach ($noArgInstanceMethods as $m) {
                if (method_exists($case, $m) && !(new ReflectionMethod($case, $m))->isStatic()) {
                    expect($case->$m())->not->toBeNull();
                }
            }
        }

        foreach ($noArgStaticMethods as $m) {
            if (method_exists($enum, $m) && (new ReflectionMethod($enum, $m))->isStatic()) {
                expect($enum::$m())->toBeArray();
            }
        }
    }

    expect(\App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::getStaticLabel(
        \App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::OTHER->value
    ))->toBeString();

    expect(\App\Enums\Accounting\Payment\PaymentStateEnum::count($this->group))
        ->toHaveKeys(['in_process', 'approving', 'completed', 'cancelled', 'error', 'declined'])
        ->and(\App\Enums\Accounting\Payment\PaymentStateEnum::count($this->organisation))->toBeArray();
});

/*
|--------------------------------------------------------------------------
| Models: relations execute, info methods return expected shapes
|--------------------------------------------------------------------------
*/

test('accounting models: relations resolve on real graph', function () {
    $shop     = $this->shop;
    $customer = createCustomer($shop);
    [, $product] = createProduct($shop);

    $invoice     = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $transaction = StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 2,
        'gross_amount'    => 200,
        'net_amount'      => 200,
    ]);

    $orgPsp         = $this->organisation->orgPaymentServiceProviders()->first();
    $paymentAccount = StorePaymentAccount::make()->action(
        $orgPsp,
        array_merge(PaymentAccount::factory()->definition(), ['type' => PaymentAccountTypeEnum::BANK->value])
    );
    $paymentAccountShop = StorePaymentAccountShop::make()->action($paymentAccount, $shop, [
        'currency_id' => $shop->currency_id,
        'state'       => PaymentAccountShopStateEnum::ACTIVE,
    ]);

    $exerciseRelations = function (object $model) {
        $relationBases = ['BelongsTo', 'HasMany', 'HasOne', 'MorphTo', 'MorphMany', 'MorphOne', 'BelongsToMany', 'MorphToMany'];
        $ref           = new ReflectionClass($model);
        $called        = 0;
        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
                continue;
            }
            if ($method->getDeclaringClass()->getName() !== $ref->getName()) {
                continue;
            }
            $rt = $method->getReturnType();
            if (!$rt instanceof ReflectionNamedType || !in_array(class_basename($rt->getName()), $relationBases)) {
                continue;
            }
            expect($model->{$method->getName()}())->toBeInstanceOf(
                \Illuminate\Database\Eloquent\Relations\Relation::class
            );
            $called++;
        }

        return $called;
    };

    foreach ([$invoice, $transaction, $paymentAccount, $paymentAccountShop, $orgPsp, $customer->creditTransactions()->getRelated()] as $model) {
        expect($exerciseRelations($model))->toBeGreaterThan(0);
    }

    foreach ([
        new \App\Models\Accounting\Payment(),
        new \App\Models\Accounting\TopUp(),
        new \App\Models\Accounting\MitSavedCard(),
        new \App\Models\Accounting\OrderPaymentApiPoint(),
        new \App\Models\Accounting\TopUpPaymentApiPoint(),
        new \App\Models\Accounting\PaymentGatewayLog(),
        new \App\Models\Accounting\PaymentServiceProvider(),
        new \App\Models\Accounting\OrgPaymentServiceProviderShop(),
        new \App\Models\Accounting\InvoiceCategory(),
        new \App\Models\Accounting\InvoiceCategoryTimeSeries(),
        new \App\Models\Accounting\InvoiceCategoryTimeSeriesRecord(),
        new \App\Models\Accounting\IntrastatExportTimeSeries(),
        new \App\Models\Accounting\IntrastatExportTimeSeriesRecord(),
        new \App\Models\Accounting\IntrastatImportTimeSeries(),
        new \App\Models\Accounting\IntrastatImportTimeSeriesRecord(),
        new \App\Models\Accounting\InvoiceTransactionHasOrgStock(),
        new \App\Models\Accounting\InvoiceTransactionHasStock(),
        new \App\Models\Accounting\InvoiceTransactionHasTradeUnit(),
        new \App\Models\Accounting\InvoiceStats(),
        new \App\Models\Accounting\OrgPaymentServiceProviderStats(),
        new \App\Models\Accounting\PaymentAccountStats(),
        new \App\Models\Accounting\PaymentAccountShopStats(),
        new \App\Models\Accounting\PaymentServiceProviderStats(),
    ] as $model) {
        $exerciseRelations($model);
    }
});

test('accounting models: info and searchable methods', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $shop     = $this->shop;
    $customer = createCustomer($shop);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

    expect($invoice->generateTags())->toBe(['accounting'])
        ->and($invoice->getRouteKeyName())->toBe('slug')
        ->and($invoice->searchIndexShouldBeUpdated())->toBeBool()
        ->and($invoice->toSearchableArray())->toHaveKeys(['id', 'reference', 'type', 'date'])
        ->and($invoice->getSlugOptions())->toBeInstanceOf(\Spatie\Sluggable\SlugOptions::class);

    $orgPsp        = $this->organisation->orgPaymentServiceProviders()->first();
    $paymentAccount = $orgPsp->paymentAccounts()->firstOr(
        fn () => StorePaymentAccount::make()->action(
            $orgPsp,
            array_merge(PaymentAccount::factory()->definition(), ['type' => PaymentAccountTypeEnum::BANK->value])
        )
    );
    $modelData = array_merge(Payment::factory()->definition(), [
        'status' => \App\Enums\Accounting\Payment\PaymentStatusEnum::SUCCESS->value,
        'state'  => \App\Enums\Accounting\Payment\PaymentStateEnum::COMPLETED->value,
        'type'   => \App\Enums\Accounting\Payment\PaymentTypeEnum::PAYMENT->value,
    ]);
    $payment   = StorePayment::make()->action(
        customer: $customer,
        paymentAccount: $paymentAccount,
        modelData: $modelData
    );

    expect($payment->generateTags())->toBe(['accounting'])
        ->and($payment->searchIndexShouldBeUpdated())->toBeBool()
        ->and($payment->toSearchableArray())->toHaveKey('id');

    $paymentAccountShop = $paymentAccount->paymentAccountShops()->where('shop_id', $shop->id)->first()
        ?? StorePaymentAccountShop::make()->action($paymentAccount, $shop, [
            'currency_id' => $shop->currency_id,
            'state'       => PaymentAccountShopStateEnum::ACTIVE,
        ]);

    expect($paymentAccountShop->generateTags())->toBeArray()
        ->and($paymentAccountShop->getCredentials())->toBeArray()
        ->and($paymentAccountShop->getCheckoutComCredentials())->toBeArray();
});

/*
|--------------------------------------------------------------------------
| Actions: invoice lifecycle (totals, categorise, updates, transaction)
|--------------------------------------------------------------------------
*/

test('invoice lifecycle: totals, categorise, updates', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $shop     = $this->shop;
    $customer = createCustomer($shop);
    [, $product] = createProduct($shop);

    $invoice     = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $transaction = StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 3,
        'gross_amount'    => 300,
        'net_amount'      => 300,
    ]);

    $invoice = \App\Actions\Accounting\Invoice\CalculateInvoiceTotals::make()->action($invoice);
    expect((float) $invoice->net_amount)->toBe(300.0);

    \App\Actions\Accounting\Invoice\CalculateInvoiceTotalsTaxOnly::make()->action($invoice);

    $categorised = \App\Actions\Accounting\Invoice\CategoriseInvoice::run($invoice);
    expect($categorised)->toBeInstanceOf(Invoice::class);

    $invoice = \App\Actions\Accounting\Invoice\UpdateInvoice::make()->action($invoice, [
        'footer'      => 'thank you',
        'fiscal_name' => 'Fiscal Co',
    ]);
    expect($invoice->fiscal_name)->toBe('Fiscal Co');

    $invoice = \App\Actions\Accounting\Invoice\UpdateInvoice::make()->action($invoice, [
        'is_re' => true,
    ]);
    expect($invoice->is_re)->toBeTrue()
        ->and($invoice->tax_category_id)->not->toBeNull();

    $netBefore = (float) $invoice->net_amount;
    $esReTaxCategory = \App\Models\Helpers\TaxCategory::where('type', 'special')
        ->where('data->is_re', true)->where('status', true)->first();
    $invoice->update(['tax_category_id' => $esReTaxCategory->id]);
    \App\Actions\Accounting\Invoice\UpdateInvoice::make()->applyInvoiceLineTaxCategories($invoice);
    $invoice = \App\Actions\Accounting\Invoice\CalculateInvoiceTotals::make()->action($invoice);

    expect((float) $invoice->net_amount)->toBe($netBefore)
        ->and($invoice->invoiceTransactions()->first()->tax_category_id)->toBe($esReTaxCategory->id)
        ->and((float) $invoice->tax_amount)->toBe(round($netBefore * $esReTaxCategory->rate, 2));

    $newDate = now()->subDays(2);
    $invoice = \App\Actions\Accounting\Invoice\UpdateInvoiceDate::make()->handle($invoice, [
        'date' => $newDate,
    ]);
    expect($invoice->date->toDateString())->toBe($newDate->toDateString());

    $transaction = \App\Actions\Accounting\InvoiceTransaction\UpdateInvoiceTransaction::make()->action($transaction, [
        'quantity'   => 5,
        'net_amount' => 500,
    ]);
    expect((float) $transaction->net_amount)->toBe(500.0);

    $deleted = \App\Actions\Accounting\InvoiceTransaction\DeleteInvoiceTransaction::make()->action($transaction);
    expect($deleted->exists)->toBeTrue()
        ->and($invoice->fresh()->invoiceTransactions()->count())->toBe(0);
});

test('invoice non-strict update overrides amounts', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

    $invoice = \App\Actions\Accounting\Invoice\UpdateInvoice::make()->action($invoice, [
        'net_amount'   => 111,
        'total_amount' => 111,
        'gross_amount' => 111,
        'tax_amount'   => 0,
    ], strict: false);

    expect((float) $invoice->net_amount)->toBe(111.0);
});

test('only accounting managers change an invoice tax number, on the invoice alone or with the customer, audited', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);
    Invoice::enableAuditing();
    Customer::enableAuditing();

    $customer                = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $invoice                 = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $customerTaxNumberBefore = $customer->taxNumber?->getFormattedTaxNumber();

    setPermissionsTeamId($this->group->id);
    $guest = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    );
    $user = $guest->getUser();
    $user->givePermissionTo("accounting.{$this->organisation->id}.edit");
    $user->refresh();
    actingAs($user);

    patch(route('grp.models.invoice.update.tax_number', $invoice->id), ['formatted_tax_number' => 'ESB12345678', 'update_customer' => true])->assertForbidden();
    patch(route('grp.models.invoice.update', $invoice->id), ['formatted_tax_number' => 'ESB12345678'])->assertSessionHasErrors('formatted_tax_number');
    $invoice->update(['tax_number' => 'ESA11111111']);
    patch(route('grp.models.invoice.update', $invoice->id), ['formatted_tax_number' => ''])->assertSessionHasErrors('formatted_tax_number');
    patch(route('grp.models.invoice.update', $invoice->id), ['formatted_tax_number' => null])->assertSessionHasErrors('formatted_tax_number');
    expect($invoice->refresh()->tax_number)->toBe('ESA11111111');

    $user->givePermissionTo("org-supervisor.{$this->organisation->id}.accounting");
    $user->refresh();
    actingAs($user);

    $invoiceTaxNumberBefore = $invoice->refresh()->tax_number;
    patch(route('grp.models.invoice.update', $invoice->id), ['formatted_tax_number' => '53098426M'])->assertSessionHasErrors('formatted_tax_number');
    expect($invoice->refresh()->tax_number)->toBe($invoiceTaxNumberBefore);

    patch(route('grp.models.invoice.update', $invoice->id), ['formatted_tax_number' => 'ES B12345678'], ['X-Inertia' => 'true'])->assertSessionHasNoErrors();
    expect($invoice->refresh()->tax_number)->toContain('B12345678')
        ->and($customer->refresh()->taxNumber?->getFormattedTaxNumber())->toBe($customerTaxNumberBefore);

    patch(route('grp.models.invoice.update.tax_number', $invoice->id), ['formatted_tax_number' => '53098426M', 'update_customer' => true])->assertSessionHasErrors('formatted_tax_number');
    expect($invoice->refresh()->tax_number)->toContain('B12345678');

    patch(route('grp.models.invoice.update.tax_number', $invoice->id), ['formatted_tax_number' => 'ES 53098426M', 'update_customer' => true], ['X-Inertia' => 'true'])->assertSessionHasNoErrors();
    $invoice->refresh();
    $customer->refresh();
    expect($invoice->tax_number)->toContain('53098426M')
        ->and($customer->taxNumber->number)->toBe('53098426M');

    $invoiceAudits = $invoice->audits()->where('event', 'invoice_tax_number_update')->orderBy('id')->get();
    $customerAudit = $customer->audits()->where('event', 'invoice_tax_number_update')->latest('id')->first();
    expect($invoiceAudits)->toHaveCount(2)
        ->and($invoiceAudits->pluck('user_id')->unique()->all())->toBe([$user->id])
        ->and($invoiceAudits->last()->old_values['tax_number'])->toContain('B12345678')
        ->and($invoiceAudits->last()->new_values['tax_number'])->toContain('53098426M')
        ->and($customerAudit->user_id)->toBe($user->id)
        ->and($customerAudit->new_values['affected_invoice'])->toBe($invoice->reference);
});

test('customer tax number change left unticked keeps current orders as they are', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);
    \App\Actions\Helpers\TaxNumber\ValidateEuropeanTaxNumber::shouldRun()->andReturnUsing(fn ($taxNumber) => $taxNumber);
    $spainId = \App\Models\Helpers\Country::where('code', 'ES')->value('id');

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    [, $product] = createProduct($this->shop);
    createOrder($customer, $product);
    \App\Actions\Helpers\TaxNumber\StoreTaxNumber::run(owner: $customer, modelData: ['number' => 'B11111111', 'country_id' => $spainId], strict: false);
    DB::table('tax_numbers')->where('id', $customer->refresh()->taxNumber->id)->update(['valid' => true]);

    \App\Actions\Ordering\Order\CalculateOrderTotalAmounts::mock()->shouldReceive('handle')->never();
    \App\Actions\Ordering\Order\ResetOrderTaxCategory::mock()->shouldReceive('handle')->never();

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->refresh(), ['tax_number' => ['number' => 'B22222228', 'country_id' => $spainId], 'update_current_orders' => false]);
    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->refresh(), ['tax_number' => ['number' => null], 'update_current_orders' => false]);

    expect($customer->refresh()->taxNumber)->toBeNull()
        ->and(\Illuminate\Support\Facades\Context::getHidden(\App\Models\Helpers\TaxNumber::KEEP_CURRENT_ORDERS))->toBeNull();
});

test('customer tax number change updates current orders by default', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);
    \App\Actions\Helpers\TaxNumber\ValidateEuropeanTaxNumber::shouldRun()->andReturnUsing(fn ($taxNumber) => $taxNumber);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    [, $product] = createProduct($this->shop);
    createOrder($customer, $product);

    \App\Actions\Ordering\Order\CalculateOrderTotalAmounts::mock()->shouldReceive('handle')->atLeast()->once();

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer, [
        'tax_number' => ['number' => 'B22222228', 'country_id' => \App\Models\Helpers\Country::where('code', 'ES')->value('id')],
    ]);

    expect($customer->refresh()->taxNumber->number)->toBe('B22222228');
});

test('an invoiced order shows the tax number it was billed with, not the customer profile one', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);
    \App\Actions\Helpers\TaxNumber\ValidateEuropeanTaxNumber::shouldRun()->andReturnUsing(fn ($taxNumber) => $taxNumber);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    [, $product] = createProduct($this->shop);
    $order   = createOrder($customer, $product);
    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    DB::table('invoices')->where('id', $invoice->id)->update(['order_id' => $order->id, 'tax_number' => 'ESB22222228', 'in_process' => false]);

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->refresh(), [
        'tax_number' => ['number' => 'B33333337', 'country_id' => \App\Models\Helpers\Country::where('code', 'ES')->value('id')],
    ]);

    get(route('grp.org.shops.show.ordering.orders.show', [$this->organisation->slug, $this->shop->slug, $order->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('box_stats.customer.tax_number.number', 'ESB22222228'));
});

/*
|--------------------------------------------------------------------------
| Actions: credit transactions increase / decrease
|--------------------------------------------------------------------------
*/

test('increase and decrease customer credit', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $increase = \App\Actions\Accounting\CreditTransaction\IncreaseCreditTransactionCustomer::make()->action($customer, [
        'amount' => 500,
        'reason' => \App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::COMPENSATE_CUSTOMER->value,
        'type'   => CreditTransactionTypeEnum::COMPENSATION->value,
    ]);
    expect($increase)->toBeInstanceOf(CreditTransaction::class)
        ->and($increase->type)->toBe(CreditTransactionTypeEnum::COMPENSATION);

    $decrease = \App\Actions\Accounting\CreditTransaction\DecreaseCreditTransactionCustomer::make()->action($customer, [
        'amount' => -100,
        'reason' => \App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::MONEY_BACK->value,
        'type'   => CreditTransactionTypeEnum::MONEY_BACK->value,
    ]);
    expect($decrease)->toBeInstanceOf(CreditTransaction::class)
        ->and($decrease->type)->toBe(CreditTransactionTypeEnum::MONEY_BACK);

    $customer->refresh();
    expect($customer->balance)->toBe('400.00');
});

test('accounting clerk without crm edit can decrease customer balance', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    \App\Actions\Accounting\CreditTransaction\IncreaseCreditTransactionCustomer::make()->action($customer, [
        'amount' => 220.43,
        'reason' => \App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::COMPENSATE_CUSTOMER->value,
        'type'   => CreditTransactionTypeEnum::COMPENSATION->value,
    ]);

    setPermissionsTeamId($this->group->id);
    $guest = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    );
    $user = $guest->getUser();
    $user->givePermissionTo(\Spatie\Permission\Models\Permission::findByName("accounting.{$this->organisation->id}.edit"));
    $user->refresh();
    actingAs($user);

    $response = patch(
        route('grp.models.credit_transaction.decrease', $customer->id),
        [
            'amount' => -220.43,
            'notes'  => 'Refund of excess payment',
            'type'   => CreditTransactionTypeEnum::RETURN->value,
            'reason' => \App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::MONEY_BACK->value,
        ]
    );

    $response->assertSuccessful();
    expect((float)$customer->refresh()->balance)->toBe(0.0);
});

test('only accounting managers set a customer credit line', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    setPermissionsTeamId($this->group->id);
    $guest = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    );
    $user = $guest->getUser();
    $user->givePermissionTo([
        "accounting.{$this->organisation->id}.edit",
        "crm.{$this->shop->id}.edit",
    ]);
    $user->refresh();
    actingAs($user);

    patch(route('grp.models.customer.credit_line.update', $customer->id), ['credit_limit' => 500])->assertForbidden();
    patch(route('grp.models.customer.update', $customer->id), ['credit_limit' => 500])->assertSessionHasErrors('credit_limit');
    expect((float)$customer->refresh()->credit_limit)->toBe(0.0);

    $user->givePermissionTo("org-supervisor.{$this->organisation->id}.accounting");
    $user->refresh();
    actingAs($user);

    patch(route('grp.models.customer.credit_line.update', $customer->id), ['credit_limit' => 500, 'payment_terms_days' => 30], ['X-Inertia' => 'true'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    patch(route('grp.models.customer.update', $customer->id), ['contact_name' => 'Credit Line Test'], ['X-Inertia' => 'true'])
        ->assertRedirect();
    $customer->refresh();
    expect((float)$customer->credit_limit)->toBe(500.0)
        ->and($customer->payment_terms_days)->toBe(30)
        ->and($customer->spendableBalance())->toBe(500.0);
});

/*
|--------------------------------------------------------------------------
| Actions: MIT saved card store + update
|--------------------------------------------------------------------------
*/

test('update mit saved card', function () {
    // ponytail: create the card directly to exercise UpdateMitSavedCard on its own,
    // without dragging StoreMitSavedCard's sales channel side effects into this test.
    $shop     = $this->shop;
    $customer = createCustomer($shop);

    $orgPsp         = $this->organisation->orgPaymentServiceProviders()->first();
    $paymentAccount = $orgPsp->paymentAccounts()->firstOr(
        fn () => StorePaymentAccount::make()->action(
            $orgPsp,
            array_merge(PaymentAccount::factory()->definition(), ['type' => PaymentAccountTypeEnum::BANK->value])
        )
    );
    $paymentAccountShop = $paymentAccount->paymentAccountShops()->where('shop_id', $shop->id)->first()
        ?? StorePaymentAccountShop::make()->action($paymentAccount, $shop, [
            'currency_id' => $shop->currency_id,
            'state'       => PaymentAccountShopStateEnum::ACTIVE,
        ]);

    $card = $customer->mitSavedCard()->create([
        'group_id'                => $customer->group_id,
        'organisation_id'         => $customer->organisation_id,
        'shop_id'                 => $customer->shop_id,
        'payment_account_shop_id' => $paymentAccountShop->id,
        'ulid'                    => Str::ulid(),
        'state'                   => \App\Enums\Accounting\MitSavedCard\MitSavedCardStateEnum::SUCCESS->value,
        'token'                   => 'tok_123',
        'priority'                => 1,
    ]);

    $card = \App\Actions\Accounting\MitSavedCard\UpdateMitSavedCard::make()->asAction($card, [
        'last_four_digits' => '4242',
        'card_type'        => 'visa',
        'state'            => \App\Enums\Accounting\MitSavedCard\MitSavedCardStateEnum::EXPIRED->value,
    ]);
    expect($card->last_four_digits)->toBe('4242')
        ->and($card->card_type)->toBe('visa');
});

/*
|--------------------------------------------------------------------------
| Actions: payment account type-specific updates
|--------------------------------------------------------------------------
*/

test('update payment account by type', function () {
    $shop   = $this->shop;
    $orgPsp = $this->organisation->orgPaymentServiceProviders()->first();
    $account = $orgPsp->paymentAccounts()->firstOr(
        fn () => StorePaymentAccount::make()->action(
            $orgPsp,
            array_merge(PaymentAccount::factory()->definition(), ['type' => PaymentAccountTypeEnum::BANK->value])
        )
    );

    $account = \App\Actions\Accounting\PaymentAccount\Types\UpdateBankPaymentAccount::make()->action($account, [
        'bank_name'         => 'Big Bank',
        'bank_account_name' => 'Ops',
    ]);
    expect(\Illuminate\Support\Arr::get($account->data, 'bank.name'))->toBe('Big Bank')
        ->and(\Illuminate\Support\Arr::get($account->data, 'bank.recipient'))->toBe('Ops');

    $account = \App\Actions\Accounting\PaymentAccount\Types\UpdateCashPaymentAccount::make()->action($account, [
        'name' => 'Petty Cash',
    ]);
    expect($account->name)->toBe('Petty Cash');

    $account = \App\Actions\Accounting\PaymentAccount\Types\UpdateBraintreePaymentAccount::make()->action($account, [
        'braintree_client_id'     => 'bt_id',
        'braintree_client_secret' => 'bt_secret',
    ]);
    expect(\Illuminate\Support\Arr::get($account->data, 'braintree_client_id'))->toBe('bt_id');
});

/*
|--------------------------------------------------------------------------
| Actions: invoice category delete
|--------------------------------------------------------------------------
*/

test('an invoice that becomes a partner invoice moves to the partner category and redoes both categories on its date', function () {
    $shopCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'HELP-4349 shop',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SHOP_FALLBACK,
        'settings'    => ['shop_id' => $this->shop->id],
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 9998,
    ]);
    $partnerCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'HELP-4349 partners',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::IN_ORGANISATION,
        'settings'    => ['mode' => 'in_array', 'organisation_ids' => [$this->organisation->id]],
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 9999,
    ]);

    $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    expect($invoice->invoice_category_id)->toBe($shopCategory->id);

    Queue::fake();
    $invoice = UpdateInvoice::make()->action($invoice, ['as_organisation_id' => $this->organisation->id], strict: false);
    $invoiceDate = $invoice->date->toDateString();

    expect($invoice->invoice_category_id)->toBe($partnerCategory->id);
    RedoInvoiceCategoryTimeSeries::assertPushedWith([$shopCategory->id, $invoiceDate, $invoiceDate]);
    RedoInvoiceCategoryTimeSeries::assertPushedWith([$partnerCategory->id, $invoiceDate, $invoiceDate]);

    $shopCategory->update(['state' => InvoiceCategoryStateEnum::CLOSED]);
    $partnerCategory->update(['state' => InvoiceCategoryStateEnum::CLOSED]);
});

/*
|--------------------------------------------------------------------------
| UI: organisation-level index & report pages (render, no external calls)
|--------------------------------------------------------------------------
*/

test('UI accounting org-level index and report pages render', function () {
    $org = $this->organisation->slug;

    $routes = [
        'grp.org.accounting.credit_transactions.index',
        'grp.org.accounting.invoices-shop',
        'grp.org.accounting.payments.methods.index',
        'grp.org.accounting.refunds.index',
        'grp.org.overview.invoices.index',
        'grp.org.overview.refunds.index',
        'grp.org.reports.customer-credit',
        'grp.org.reports.intrastat.exports',
        'grp.org.reports.intrastat.imports',
        'grp.org.reports.montana-invoices',
        'grp.org.reports.sage-invoices',
    ];

    foreach ($routes as $routeName) {
        get(route($routeName, [$org]))->assertOk();
    }
});

/*
|--------------------------------------------------------------------------
| UI: invoice edit + refund show/index
|--------------------------------------------------------------------------
*/

test('UI invoice edit and refund pages render', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $shop     = $this->shop;
    $customer = createCustomer($shop);
    [, $product] = createProduct($shop);

    $invoice     = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $transaction = StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 2,
        'gross_amount'    => 200,
        'net_amount'      => 200,
    ]);

    get(route('grp.org.accounting.invoices.edit', [$this->organisation->slug, $invoice->slug]))->assertOk();

    $refund = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($refund, $transaction, [
        'net_amount' => $transaction->net_amount,
    ]);

    get(route('grp.org.accounting.refunds.show', [$this->organisation->slug, $refund->slug]))->assertOk();
    get(route('grp.org.accounting.invoices.show.refunds.index', [$this->organisation->slug, $invoice->slug]))->assertOk();
});

test('UI show refund navigation walks refunds only', function () {
    $this->withoutExceptionHandling();

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $makeRefund = function (string $date) use ($customer) {
        $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        $refund  = StoreRefund::make()->action($invoice, []);
        $refund->update(['date' => $date]);

        return $refund->refresh();
    };

    // Anchored to this month for the same reason as the invoice navigation test above:
    // only the ordering matters, and a fixed date eventually drifts into a month some
    // other test asserts totals on.
    $anchor = now()->day > 15 ? now()->startOfMonth() : now()->startOfMonth()->addDays(20);

    $newest = $makeRefund($anchor->copy()->addHours(3)->toDateTimeString());
    $middle = $makeRefund($anchor->copy()->addHours(2)->toDateTimeString());
    $oldest = $makeRefund($anchor->copy()->addHours(1)->toDateTimeString());

    get(route('grp.org.accounting.refunds.show', [$this->organisation->slug, $middle->slug]))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $newest->reference)
            ->where('navigation.next.label', $oldest->reference)
            ->etc()
    );

    expect(Invoice::whereIn('reference', [
        $newest->reference,
        $middle->reference,
        $oldest->reference
    ])->where('type', InvoiceTypeEnum::REFUND)->count())->toBe(3);
});

/*
|--------------------------------------------------------------------------
| UI: payment account customers/shops sub-pages
|--------------------------------------------------------------------------
*/

test('UI payment account sub-pages render', function () {
    $shop   = $this->shop;
    $orgPsp = $this->organisation->orgPaymentServiceProviders()->first();
    $account = StorePaymentAccount::make()->action(
        $orgPsp,
        array_merge(PaymentAccount::factory()->definition(), ['type' => PaymentAccountTypeEnum::BANK->value])
    );
    $paymentAccountShop = StorePaymentAccountShop::make()->action($account, $shop, [
        'currency_id' => $shop->currency_id,
        'state'       => PaymentAccountShopStateEnum::ACTIVE,
    ]);

    $org = $this->organisation->slug;

    get(route('grp.org.accounting.payment-accounts.show.customers.index', [$org, $account->slug]))->assertOk();
    get(route('grp.org.accounting.payment-accounts.show.shops.index', [$org, $account->slug]))->assertOk();
    get(route('grp.org.accounting.payment-accounts.show.shops.show', [$org, $account->slug, $paymentAccountShop]))->assertOk();
    get(route('grp.org.accounting.payment-accounts.show.shops.edit', [$org, $account->slug, $paymentAccountShop]))->assertOk();
});

/*
|--------------------------------------------------------------------------
| UI: top-ups and credit transactions in shop dashboard
|--------------------------------------------------------------------------
*/

test('UI shop top-up and credit transaction pages render', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $shop   = $this->shop;
    $orgPsp = $this->organisation->orgPaymentServiceProviders()->first();
    $account = $orgPsp->paymentAccounts()->firstOr(
        fn () => StorePaymentAccount::make()->action(
            $orgPsp,
            array_merge(PaymentAccount::factory()->definition(), ['type' => PaymentAccountTypeEnum::BANK->value])
        )
    );
    $customer = createCustomer($shop);
    $payment  = StorePayment::make()->action(
        customer: $customer,
        paymentAccount: $account,
        modelData: Payment::factory()->definition()
    );
    $topUp = StoreTopUp::make()->action($payment, ['amount' => 100, 'reference' => 'UITOP01']);

    $org = $this->organisation->slug;

    get(route('grp.org.shops.show.dashboard.payments.accounting.top_ups.index', [$org, $shop->slug]))->assertOk();
    get(route('grp.org.shops.show.dashboard.payments.accounting.top_ups.show', [$org, $shop->slug, $topUp]))->assertOk();
    get(route('grp.org.shops.show.dashboard.payments.accounting.credit_transactions.index', [$org, $shop->slug]))->assertOk();
    get(route('grp.org.shops.show.dashboard.payments.accounting.dashboard', [$org, $shop->slug]))->assertOk();
});

/*
|--------------------------------------------------------------------------
| UI: group overview + product invoices pages
|--------------------------------------------------------------------------
*/

test('UI group overview and product invoice pages render', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $shop     = $this->shop;
    $customer = createCustomer($shop);
    [, $product] = createProduct($shop);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 100,
        'net_amount'      => 100,
    ]);

    get(route('grp.overview.accounting.invoices.index'))->assertOk();
    get(route('grp.overview.accounting.refunds.index'))->assertOk();
    get(route('grp.overview.ordering.transactions.index'))->assertOk();

    get(route('grp.org.shops.show.catalogue.products.current_products.invoices', [
        $this->organisation->slug, $shop->slug, $product->slug,
    ]))->assertOk();
});

/*
|--------------------------------------------------------------------------
| UI: fulfilment accounting, statements and standalone invoice pages
|--------------------------------------------------------------------------
*/

test('UI fulfilment accounting and invoice pages render', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $fulfilment = createFulfilment($this->organisation);
    $org        = $fulfilment->organisation->slug;

    $fulfilmentCustomer = \App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'contact_name'    => 'Contact FC',
            'company_name'    => 'Company FC',
            'interest'        => ['pallets_storage', 'items_storage'],
            'contact_address' => \App\Models\Helpers\Address::factory()->definition(),
        ]
    );

    $service = \App\Actions\Billables\Service\StoreService::make()->action(
        $fulfilment->shop,
        [
            'price' => 100,
            'unit'  => 'job',
            'code'  => 'ACC-SER-01',
            'name'  => 'Acc Service',
            'state' => \App\Enums\Billables\Service\ServiceStateEnum::ACTIVE,
        ]
    );

    $inProcess = \App\Actions\Accounting\StandaloneFulfilmentInvoice\StoreStandaloneFulfilmentInvoice::make()->action($fulfilmentCustomer, []);
    \App\Actions\Accounting\StandaloneFulfilmentInvoiceTransaction\StoreStandaloneFulfilmentInvoiceTransaction::make()
        ->action($inProcess, $service->historicAsset, ['quantity' => 5]);

    $completed = \App\Actions\Accounting\StandaloneFulfilmentInvoice\StoreStandaloneFulfilmentInvoice::make()->action($fulfilmentCustomer, []);
    \App\Actions\Accounting\StandaloneFulfilmentInvoiceTransaction\StoreStandaloneFulfilmentInvoiceTransaction::make()
        ->action($completed, $service->historicAsset, ['quantity' => 3]);
    $completed = \App\Actions\Accounting\StandaloneFulfilmentInvoice\CompleteStandaloneFulfilmentInvoice::make()->action($completed);

    $f = $fulfilment->slug;

    // operations / accounting dashboard
    get(route('grp.org.fulfilments.show.operations.accounting.dashboard', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.accounting.customer_balances.index', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.accounting.payments.index', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.accounting.accounts.index', [$org, $f]))->assertOk();

    // statements
    get(route('grp.org.fulfilments.show.operations.invoices.all.index', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.invoices.deleted_invoices.index', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.invoices.paid_invoices.index', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.invoices.unpaid_invoices.index', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.invoices.refunds.index', [$org, $f]))->assertOk();
    get(route('grp.org.fulfilments.show.operations.invoices.show', [$org, $f, $completed]))->assertOk();

    // crm customer invoices + standalone in-process
    get(route('grp.org.fulfilments.show.crm.customers.show.invoices.index', [$org, $f, $fulfilmentCustomer]))->assertOk();
    get(route('grp.org.fulfilments.show.crm.customers.show.invoices.show', [$org, $f, $fulfilmentCustomer, $completed]))->assertOk();
    get(route('grp.org.fulfilments.show.crm.customers.show.invoices.in-process.show', [$org, $f, $fulfilmentCustomer, $inProcess]))->assertOk();
});

/*
|--------------------------------------------------------------------------
| UI: refund action endpoints (create / tax / finalise / delete)
|--------------------------------------------------------------------------
*/

test('UI refund action endpoints create tax finalise and delete', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $org      = $this->organisation->slug;
    $shop     = $this->shop;
    $customer = createCustomer($shop);
    [, $product] = createProduct($shop);

    $makeInvoiceWithTransaction = function () use ($customer, $product) {
        $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
            'date'            => now(),
            'tax_category_id' => $invoice->tax_category_id,
            'quantity'        => 2,
            'gross_amount'    => 200,
            'net_amount'      => 200,
        ]);

        return $invoice->refresh();
    };

    // CreateRefund (POST) -> redirects to the referral route's refunds.show
    $invoiceA = $makeInvoiceWithTransaction();
    \Pest\Laravel\post(route('grp.models.refund.create', [$invoiceA]), [
        'referral_route' => [
            'name'       => 'grp.org.accounting.invoices.show',
            'parameters' => [$org, $invoiceA->slug],
        ],
    ])->assertRedirect();
    expect($invoiceA->refunds()->count())->toBe(1);

    // CreateTaxRefund (POST)
    $invoiceB = $makeInvoiceWithTransaction();
    \Pest\Laravel\post(route('grp.models.refund.create_tax_refund', [$invoiceB]), [
        'referral_route' => [
            'name'       => 'grp.org.accounting.invoices.show',
            'parameters' => [$org, $invoiceB->slug],
        ],
    ])->assertRedirect();
    $taxRefund = $invoiceB->refunds()->first();
    expect($taxRefund->is_tax_only)->toBeTrue();

    // FinaliseRefund (::action) on the in-process refund of invoice A
    $refundA      = $invoiceA->refunds()->first();
    $transactionA = $invoiceA->invoiceTransactions()->first();
    StoreRefundInvoiceTransaction::make()->action($refundA, $transactionA, [
        'net_amount' => $transactionA->net_amount,
    ]);
    $finalised = \App\Actions\Accounting\Invoice\UI\FinaliseRefund::make()->action($refundA, []);
    expect($finalised->in_process)->toBeFalse();

    // DeleteRefund (PATCH) on the tax refund of invoice B, refused without accounting edit
    $user          = $this->adminGuest->getUser();
    $originalRoles = $user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($user, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName('procurement-clerk', $this->organisation)]);
    \Pest\Laravel\patch(route('grp.models.refund.delete', [$taxRefund]), ['deleted_note' => 'test delete'])->assertForbidden();
    expect($taxRefund->refresh()->trashed())->toBeFalse();
    actingAsUserWithRoles($user, $originalRoles);

    \Pest\Laravel\patch(route('grp.models.refund.delete', [$taxRefund]), [
        'deleted_note' => 'test delete',
    ])->assertRedirect();
    expect($taxRefund->refresh()->trashed())->toBeTrue();
});

test('a single day customer redo keeps the whole period totals in the organisation time series', function () {
    $customer   = createCustomer($this->shop);
    $monthStart = now()->subMonthNoOverflow()->startOfMonth();

    foreach ([[3, 100], [21, 250]] as [$dayOffset, $amount]) {
        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $customer->id,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => DB::table('tax_categories')->value('id'),
            'slug'            => 'ts-inv-'.uniqid(),
            'reference'       => 'TS-INV-'.uniqid(),
            'type'            => 'invoice',
            'in_process'      => false,
            'date'            => $monthStart->copy()->addDays($dayOffset),
            'net_amount'      => $amount,
            'grp_net_amount'  => $amount,
            'payment_data'    => '{}',
            'data'            => '{}',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    $registrationDay = $monthStart->copy()->addDays(3)->toDateString();

    RedoOrganisationTimeSeries::make()->handle($this->organisation->id, $registrationDay, $registrationDay);

    $record = DB::table('organisation_time_series as ts')
        ->join('organisation_time_series_records as r', 'r.organisation_time_series_id', '=', 'ts.id')
        ->where('ts.organisation_id', $this->organisation->id)
        ->where('ts.frequency', TimeSeriesFrequencyEnum::MONTHLY->value)
        ->where('r.period', $monthStart->format('Y-m'))
        ->first();

    // Compared against what the month actually holds, not a constant: other tests in this
    // file leave invoices in it — some of them dated by hand — and which month that is
    // moves with the calendar, so a hardcoded 350.0 only held while those dates happened
    // to sit outside the asserted month.
    $periodInvoices = DB::table('invoices')
        ->where('organisation_id', $this->organisation->id)
        ->whereBetween('date', [$monthStart, $monthStart->copy()->endOfMonth()]);

    // sales_grp_currency_external sums every row, the invoices counter only counts
    // type=invoice — refunds are counted separately — so the two read differently.
    expect((float) $record->sales_grp_currency_external)->toBe((float) (clone $periodInvoices)->sum('grp_net_amount'))
        ->and((int) $record->invoices)->toBe((int) (clone $periodInvoices)->where('type', 'invoice')->count())
        ->and((float) $record->sales_grp_currency_external)->toBeGreaterThanOrEqual(350.0)
        ->and((int) $record->invoices)->toBeGreaterThanOrEqual(2);
});

test('customer time series merges grouped metrics with invoice periods and metric-only periods', function () {
    $customer       = StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    $invoiceMonth   = now()->startOfMonth()->subMonths(2);
    $basketMonth    = now()->startOfMonth()->subMonth();
    $insertInvoice  = function ($date, $amount) use ($customer) {
        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $customer->id,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => DB::table('tax_categories')->value('id'),
            'slug'            => 'cts-inv-'.uniqid(),
            'reference'       => 'CTS-INV-'.uniqid(),
            'type'            => 'invoice',
            'in_process'      => false,
            'date'            => $date,
            'net_amount'      => $amount,
            'grp_net_amount'  => $amount,
            'payment_data'    => '{}',
            'data'            => '{}',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    };

    $insertInvoice($invoiceMonth->copy()->addDays(5), 120);

    $order = StoreOrder::make()->action($customer, []);
    DB::table('orders')->where('id', $order->id)->update([
        'date'       => $basketMonth->copy()->addDays(10),
        'created_at' => $basketMonth->copy()->addDays(10),
        'updated_at' => $basketMonth->copy()->addDays(10),
        'net_amount' => 55,
    ]);

    ProcessCustomerTimeSeriesRecords::run(
        $customer->id,
        TimeSeriesFrequencyEnum::MONTHLY,
        $invoiceMonth->toDateString(),
        $basketMonth->copy()->endOfMonth()->toDateString()
    );

    $records = DB::table('customer_time_series as ts')
        ->join('customer_time_series_records as r', 'r.customer_time_series_id', '=', 'ts.id')
        ->where('ts.customer_id', $customer->id)
        ->where('ts.frequency', TimeSeriesFrequencyEnum::MONTHLY->value)
        ->get()
        ->keyBy('period');

    $invoiceRecord = $records[$invoiceMonth->format('Y-m')];
    $basketRecord  = $records[$basketMonth->format('Y-m')];

    expect((float) $invoiceRecord->sales)->toBe(120.0)
        ->and((int) $invoiceRecord->invoices)->toBe(1)
        ->and((int) $invoiceRecord->orders)->toBe(0)
        ->and((float) $basketRecord->sales)->toBe(0.0)
        ->and((float) $basketRecord->baskets_created)->toBe(55.0)
        ->and((float) $basketRecord->baskets_updated)->toBe(55.0)
        ->and((int) $basketRecord->orders)->toBe(1);
});

test('invoice categories index uses time series aggregation', function () {
    request()->setRouteResolver(fn () => new \Illuminate\Routing\Route('GET', 'test', []));
    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'Time Series IC',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SHOP_FALLBACK,
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 1
    ]);

    $result = \App\Actions\Accounting\InvoiceCategory\UI\IndexInvoiceCategories::make()->handle($this->organisation);

    expect($result->total())->toBeGreaterThanOrEqual(1)
        ->and(collect($result->items())->firstWhere('id', $invoiceCategory->id)->amount)->not->toBeNull();
});

test('a tax only refund gives back exactly the tax the invoice charged', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    [, $product] = createProduct($this->shop);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['tax_category_id' => TaxCategory::where('rate', 0.2)->firstOrFail()->id]);

    // Three of these lines shed a rounding fraction and one gains it, so the tax of each
    // line added up is a penny short of the tax charged on the total of 1901.04.
    foreach ([260.00, 260.00, 260.00, 59.28, 353.92, 353.92, 353.92] as $netAmount) {
        StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
            'date'            => now(),
            'tax_category_id' => $invoice->tax_category_id,
            'quantity'        => 1,
            'gross_amount'    => $netAmount,
            'net_amount'      => $netAmount,
        ]);
    }

    $invoice = CalculateInvoiceTotals::make()->action($invoice->refresh());

    expect((float) $invoice->net_amount)->toBe(1901.04)
        ->and((float) $invoice->tax_amount)->toBe(380.21);

    $refund = RefundTaxTransactions::make()->handle($invoice)->refresh();

    expect((float) $refund->tax_amount)->toBe(-380.21)
        ->and((float) $refund->total_amount)->toBe(-380.21)
        ->and(round($refund->invoiceTransactions->sum('tax_amount'), 2))->toBe(380.21);
});

test('returning excess payment as balance pays off the order refund', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $order    = StoreOrder::make()->action($customer, []);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 774.23]);

    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -39.04, 'in_process' => false]);

    DB::table('orders')->where('id', $order->id)->update([
        'total_amount'   => 774.23,
        'payment_amount' => 756.23,
    ]);

    request()->setLaravelSession(app('session.store'));
    AddBalanceFromExcessPaymentOrder::make()->handle($order->refresh());

    expect((float) $refund->refresh()->payment_amount)->toBe(-21.04);
});

test('excess bigger than the refund pays it in full and keeps the rest as balance', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $order    = StoreOrder::make()->action($customer, []);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 500]);

    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -176.97, 'in_process' => false]);

    DB::table('orders')->where('id', $order->id)->update([
        'total_amount'   => 500,
        'payment_amount' => 660.32,
    ]);

    request()->setLaravelSession(app('session.store'));
    AddBalanceFromExcessPaymentOrder::make()->handle($order->refresh());

    expect((float) $refund->refresh()->payment_amount)->toBe(-176.97)
        ->and(round($order->refresh()->payments()->where('payments.type', PaymentTypeEnum::REFUND)->sum('payments.amount'), 2))->toBe(-337.29);
});

test('repair command attaches order only excess refunds to their credit note', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $order    = StoreOrder::make()->action($customer, []);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 774.23]);

    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -39.04, 'in_process' => false]);

    $payment = StorePayment::make()->action(
        $customer,
        $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount,
        [
            'amount'    => -21.04,
            'reference' => 'ref-bal-'.Str::ulid(),
            'status'    => PaymentStatusEnum::SUCCESS->value,
            'state'     => PaymentStateEnum::COMPLETED->value,
            'type'      => PaymentTypeEnum::REFUND,
        ]
    );
    AttachPaymentToOrder::make()->action($order, $payment, []);

    $this->artisan('repair:excess_payment_refunds_not_attached_to_invoice --apply')->assertOk();

    expect((float) $refund->refresh()->payment_amount)->toBe(-21.04);
});

test('a credit note leaves the order paid, not a fraction of a penny short', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $order    = StoreOrder::make()->action($customer, []);
    $order->update(['total_amount' => 181.02]);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 181.02]);

    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -4.98, 'in_process' => false]);

    $payment = StorePayment::make()->action(
        $customer,
        $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount,
        [
            'amount'    => 176.04,
            'reference' => 'ref-paid-'.Str::ulid(),
            'status'    => PaymentStatusEnum::SUCCESS->value,
            'state'     => PaymentStateEnum::COMPLETED->value,
            'type'      => PaymentTypeEnum::PAYMENT,
        ]
    );
    AttachPaymentToOrder::make()->action($order, $payment, []);

    UpdateOrderPaymentsStatus::run($order->refresh());

    expect($order->refresh()->pay_status)->toBe(OrderPayStatusEnum::PAID);
});

test('splitting an oversized excess payment settles the credit note and keeps the balance', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $order    = StoreOrder::make()->action($customer, []);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 9378.22]);

    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -176.97, 'in_process' => false]);

    $payment = StorePayment::make()->action(
        $customer,
        $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount,
        [
            'amount'    => -337.29,
            'reference' => 'ref-bal-'.Str::ulid(),
            'status'    => PaymentStatusEnum::SUCCESS->value,
            'state'     => PaymentStateEnum::COMPLETED->value,
            'type'      => PaymentTypeEnum::REFUND,
        ]
    );
    AttachPaymentToOrder::make()->action($order, $payment, []);
    StoreCreditTransaction::make()->action($customer, [
        'payment_id' => $payment->id,
        'amount'     => 337.29,
        'date'       => now(),
        'type'       => CreditTransactionTypeEnum::FROM_EXCESS,
    ]);

    $balanceBefore = round($customer->creditTransactions()->sum('amount'), 2);

    SplitExcessPaymentOverCreditNote::make()->asCommand(
        new class ($payment->id) extends \Illuminate\Console\Command {
            public function __construct(private int $paymentId)
            {
                parent::__construct();
                $this->setLaravel(app());
            }

            public function argument($key = null)
            {
                return $this->paymentId;
            }

            public function option($key = null)
            {
                return true;
            }

            public function line($string, $style = null, $verbosity = null): void
            {
            }

            public function info($string, $verbosity = null): void
            {
            }
        }
    );

    expect((float) $refund->refresh()->payment_amount)->toBe(-176.97)
        ->and((float) $payment->refresh()->amount)->toBe(-160.32)
        ->and(round($customer->refresh()->creditTransactions()->sum('amount'), 2))->toBe($balanceBefore);
});

test('repair command attaches order only payments to their invoice, and only when they add up', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $account  = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;

    $storePayment = fn (float $amount, PaymentTypeEnum $type) => StorePayment::make()->action(
        $customer,
        $account,
        [
            'amount'    => $amount,
            'reference' => 'ref-afr-'.Str::ulid(),
            'status'    => PaymentStatusEnum::SUCCESS->value,
            'state'     => PaymentStateEnum::COMPLETED->value,
            'type'      => $type,
        ]
    );

    $this->shop->update(['migrated_to_aiku_on' => now()->addYear()]);

    $settles = StoreOrder::make()->action($customer, []);
    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $settles->id, 'total_amount' => 3433.49, 'in_process' => false, 'pay_status' => InvoicePayStatusEnum::UNPAID]);
    AttachPaymentToOrder::make()->action($settles, $storePayment(3560.12, PaymentTypeEnum::PAYMENT), []);
    AttachPaymentToOrder::make()->action($settles, $storePayment(-126.63, PaymentTypeEnum::REFUND), []);

    $short        = StoreOrder::make()->action($customer, []);
    $shortInvoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $shortInvoice->update(['order_id' => $short->id, 'total_amount' => 500.00, 'in_process' => false, 'pay_status' => InvoicePayStatusEnum::UNPAID]);
    AttachPaymentToOrder::make()->action($short, $storePayment(499.99, PaymentTypeEnum::PAYMENT), []);

    $native        = StoreOrder::make()->action($customer, []);
    $nativeInvoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $nativeInvoice->update(['order_id' => $native->id, 'total_amount' => 210.00, 'in_process' => false, 'pay_status' => InvoicePayStatusEnum::UNPAID]);
    AttachPaymentToOrder::make()->action($native, $storePayment(210.00, PaymentTypeEnum::PAYMENT), []);

    $this->artisan('repair:invoice_payments_not_attached --slug='.$invoice->slug.' --slug='.$shortInvoice->slug.' --apply')->assertOk();

    expect($invoice->refresh()->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and((float) $invoice->payment_amount)->toBe(3433.49)
        ->and($shortInvoice->refresh()->pay_status)->toBe(InvoicePayStatusEnum::UNPAID)
        ->and($shortInvoice->payments()->count())->toBe(0);

    // dated after the shop moved to aiku, and paid by a payment raised in aiku rather
    // than imported from aurora, so the command must not decide this one on its own
    $this->shop->update(['migrated_to_aiku_on' => now()->subYear()]);
    $this->artisan('repair:invoice_payments_not_attached --slug='.$nativeInvoice->slug.' --apply')->assertOk();

    expect($nativeInvoice->refresh()->pay_status)->toBe(InvoicePayStatusEnum::UNPAID)
        ->and($nativeInvoice->payments()->count())->toBe(0);
});

test('an invoice settled by two payments still records the date it was paid', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $account  = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $order    = StoreOrder::make()->action($customer, []);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 372.72, 'in_process' => false, 'pay_status' => InvoicePayStatusEnum::UNPAID]);

    // taken from ACAi02240: 351.84 + 20.88 sums to 372.71999999999997 as a float,
    // a hair under the total, so the >= test inside the loop never fires
    foreach ([351.84, 20.88] as $amount) {
        $payment = StorePayment::make()->action($customer, $account, [
            'amount'    => $amount,
            'reference' => 'ref-two-'.Str::ulid(),
            'status'    => PaymentStatusEnum::SUCCESS->value,
            'state'     => PaymentStateEnum::COMPLETED->value,
            'type'      => PaymentTypeEnum::PAYMENT,
        ]);
        AttachPaymentToInvoice::make()->action($invoice, $payment, []);
    }

    expect($invoice->refresh()->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and($invoice->paid_at)->not->toBeNull();
});

test('a payment already spoken for by one invoice is not offered to another on the same order', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    $account  = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $this->shop->update(['migrated_to_aiku_on' => now()->addYear()]);

    $pay = fn (float $amount) => StorePayment::make()->action($customer, $account, [
        'amount'    => $amount,
        'reference' => 'ref-multi-'.Str::ulid(),
        'status'    => PaymentStatusEnum::SUCCESS->value,
        'state'     => PaymentStateEnum::COMPLETED->value,
        'type'      => PaymentTypeEnum::PAYMENT,
    ]);

    $order = StoreOrder::make()->action($customer, []);

    $settled = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $settled->update(['order_id' => $order->id, 'total_amount' => 300.00, 'in_process' => false]);
    $spokenFor = $pay(300.00);
    AttachPaymentToOrder::make()->action($order, $spokenFor, []);
    AttachPaymentToInvoice::make()->action($settled, $spokenFor, []);

    $open = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $open->update(['order_id' => $order->id, 'total_amount' => 120.00, 'in_process' => false, 'pay_status' => InvoicePayStatusEnum::UNPAID]);
    AttachPaymentToOrder::make()->action($order, $pay(120.00), []);

    $this->artisan('repair:invoice_payments_not_attached --slug='.$open->slug.' --apply')->assertOk();

    // the 120.00 is the only payment left over, so it settles the open invoice and the
    // 300.00 already sitting on the settled one is never double counted
    expect($open->refresh()->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and((float) $open->payment_amount)->toBe(120.00)
        ->and($open->payments()->count())->toBe(1)
        ->and((float) $settled->refresh()->payment_amount)->toBe(300.00);
});

describe('payment method from checkout.com source', function () {
    test('method is the instrument family and the card scheme is the sub method', function () {
        $checkout = new PaymentAccount(['type' => PaymentAccountTypeEnum::CHECKOUT]);

        expect(StorePayment::methodFromSource(['type' => 'klarna'], $checkout))->toBe(['method' => 'klarna', 'sub_method' => null])
            ->and(StorePayment::methodFromSource(['type' => 'paypal'], $checkout))->toBe(['method' => 'paypal', 'sub_method' => null])
            ->and(StorePayment::methodFromSource(['type' => 'card', 'scheme' => 'VISA'], $checkout))->toBe(['method' => 'card', 'sub_method' => 'visa'])
            ->and(StorePayment::methodFromSource(['type' => 'card', 'scheme' => 'American Express'], $checkout))->toBe(['method' => 'card', 'sub_method' => 'american express'])
            ->and(StorePayment::methodFromSource(['type' => 'card', 'scheme' => 'AMEX'], $checkout))->toBe(['method' => 'card', 'sub_method' => 'american express'])
            ->and(StorePayment::methodFromSource(['type' => 'card', 'scheme' => 'VISA', 'card_wallet_type' => 'applepay'], $checkout))->toBe(['method' => 'applepay', 'sub_method' => 'visa'])
            ->and(StorePayment::methodFromSource(['type' => 'card', 'scheme' => ''], $checkout))->toBe(['method' => 'card', 'sub_method' => null])
            ->and(StorePayment::methodFromSource([], $checkout))->toBe(['method' => 'checkout', 'sub_method' => null])
            ->and(StorePayment::methodFromSource(null, $checkout))->toBe(['method' => 'checkout', 'sub_method' => null]);
    });

    test('stored payment keeps method and sub method and drops the raw source', function () {
        GetCurrencyExchange::shouldRun()->andReturn(1);

        $paymentAccount = $this->shop->paymentAccountShops()
            ->where('type', PaymentAccountTypeEnum::ACCOUNT)
            ->first()->paymentAccount;
        $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

        $klarna = StorePayment::make()->action($customer, $paymentAccount, array_merge(Payment::factory()->definition(), [
            'source' => ['type' => 'klarna', 'id' => 'src_x'],
        ]));
        $visa   = StorePayment::make()->action($customer, $paymentAccount, array_merge(Payment::factory()->definition(), [
            'source' => ['type' => 'card', 'scheme' => 'VISA'],
        ]));
        $plain  = StorePayment::make()->action($customer, $paymentAccount, Payment::factory()->definition());

        expect($klarna->method)->toBe('klarna')
            ->and($klarna->sub_method)->toBeNull()
            ->and($klarna->data)->not->toHaveKey('source')
            ->and($visa->method)->toBe('card')
            ->and($visa->sub_method)->toBe('visa')
            ->and($plain->method)->toBe('account')
            ->and($plain->sub_method)->toBeNull();
    });

    test('method labels read well for staff', function () {
        expect(Payment::methodLabel('klarna'))->toBe('Klarna')
            ->and(Payment::methodLabel('paypal'))->toBe('PayPal')
            ->and(Payment::methodLabel('card', 'american express'))->toBe('Card · American Express')
            ->and(Payment::methodLabel('applepay', 'visa'))->toBe('Apple Pay · Visa')
            ->and(Payment::methodLabel('checkout'))->toBe('Checkout.com')
            ->and(Payment::methodLabel('cash_on_delivery'))->toBe('Cash on delivery')
            ->and(Payment::methodLabel('blik'))->toBe('BLIK')
            ->and(Payment::methodLabel('swish'))->toBe('Swish')
            ->and(Payment::methodLabel(null))->toBe('');
    });
});

describe('checkout.com payment session customer phone', function () {
    $checkoutCom = fn () => new class () {
        use \App\Actions\Accounting\WithCheckoutCom;

        public function phoneFor(\Checkout\Payments\Sessions\PaymentSessionsRequest $request, string $currency, \App\Models\CRM\Customer $customer, ?string $code): \Checkout\Payments\Sessions\PaymentSessionsRequest
        {
            return $this->setCustomerPhone($request, $currency, $customer, $code);
        }

        public function session(\Checkout\Payments\Sessions\PaymentSessionsClient $client, \Checkout\Payments\Sessions\PaymentSessionsRequest $request): array
        {
            return $this->createPaymentSession($client, $request);
        }

        public function billing(\Checkout\Payments\Sessions\PaymentSessionsRequest $request, ?\App\Models\Helpers\Address $address): \Checkout\Payments\Sessions\PaymentSessionsRequest
        {
            return $this->setBillingInformation($request, $address);
        }

        public function payment(\App\Models\Accounting\PaymentAccountShop $paymentAccountShop, string $paymentId): array
        {
            return $this->getCheckOutPayment($paymentAccountShop, $paymentId);
        }
    };

    test('a missing billing address or rejected credentials degrade instead of crashing', function () use ($checkoutCom) {
        $request = $checkoutCom()->billing(new \Checkout\Payments\Sessions\PaymentSessionsRequest(), null);
        expect($request->billing)->toBeNull();

        $addressWithoutCountry = new \App\Models\Helpers\Address();
        $request               = $checkoutCom()->billing(new \Checkout\Payments\Sessions\PaymentSessionsRequest(), $addressWithoutCountry);
        expect($request->billing)->toBeNull();

        expect($checkoutCom()->getCheckoutApi('', ''))->toBeNull()
            ->and($checkoutCom()->getCheckoutApi('not-a-key', 'nope'))->toBeNull();
    });

    test('the checkout.com client reaches the shared address without a time limit and an unusable payment id returns an error', function () use ($checkoutCom) {
        $keys     = ['pk_sbox_'.str_repeat('a', 27), 'sk_sbox_'.str_repeat('a', 27)];
        $payments = $checkoutCom()->getCheckoutApi(...$keys)?->getPaymentsClient();
        expect($payments)->not->toBeNull();

        $apiClient            = (fn () => $this->apiClient)->call($payments);
        [$address, $http]     = (fn () => [$this->baseUri, $this->client])->call($apiClient);
        expect($address)->toBe('https://api.sandbox.checkout.com/')
            ->and($http->getConfig('timeout'))->toBeNull()
            ->and($http->getConfig('connect_timeout'))->toBeNull();

        $paymentAccountShop = \Mockery::mock(\App\Models\Accounting\PaymentAccountShop::class);
        $paymentAccountShop->shouldReceive('getCredentials')->andReturn($keys);
        expect($checkoutCom()->payment($paymentAccountShop, ''))->toMatchArray(['error' => true, 'http_status_code' => null]);

        $payment = new Payment(['reference' => 'pay_test 10/11']);
        $payment->setRelation('paymentAccount', new PaymentAccount(['type' => PaymentAccountTypeEnum::CHECKOUT]));
        $payment->setRelation('paymentAccountShop', $paymentAccountShop);
        expect(fn () => \App\Actions\Accounting\Payment\RefundPaymentByApi::make()->refundAtCheckout($payment, 1, 'RF-1', 'key-1'))
            ->toThrow(\Illuminate\Validation\ValidationException::class, 'refused the refund');
    });

    $sessionRequestWithPhone = function (): \Checkout\Payments\Sessions\PaymentSessionsRequest {
        $request                          = new \Checkout\Payments\Sessions\PaymentSessionsRequest();
        $request->customer                = new \Checkout\Customers\CustomerRequest();
        $request->customer->phone         = new \Checkout\Common\Phone();
        $request->customer->phone->number = '737589344';

        return $request;
    };

    $phoneRejected                = new \Checkout\CheckoutApiException('422');
    $phoneRejected->http_metadata = new \Checkout\HttpMetadata('Unprocessable Entity', 422, [], '1.1');
    $phoneRejected->error_details = ['error_codes' => ['customer_phone_number_invalid']];

    test('stored phones are split using the billing country dialing code', function () use ($checkoutCom) {
        $parse = fn (?string $phone, ?string $code = '46') => $checkoutCom()->getCustomerPhone($phone, $code);

        $compact = $parse('+46737589344');
        expect($compact->country_code)->toBe('+46')->and($compact->number)->toBe('737589344');

        $spaced = $parse('+46 73 758 93 44');
        expect($spaced->country_code)->toBe('+46')->and($spaced->number)->toBe('737589344');

        $national = $parse('0737589344');
        expect($national->country_code)->toBe('+46')->and($national->number)->toBe('737589344');

        $doubleZero = $parse('0046737589344');
        expect($doubleZero->country_code)->toBe('+46')->and($doubleZero->number)->toBe('737589344');

        $alreadyPrefixed = $parse('46737589344');
        expect($alreadyPrefixed->country_code)->toBe('+46')->and($alreadyPrefixed->number)->toBe('737589344');

        $polishPrefixed = $parse('48123456789', '48');
        expect($polishPrefixed->country_code)->toBe('+48')->and($polishPrefixed->number)->toBe('123456789');

        $lundLandlineWithoutTrunkZero = $parse('46123456');
        expect($lundLandlineWithoutTrunkZero->country_code)->toBe('+46')->and($lundLandlineWithoutTrunkZero->number)->toBe('46123456');

        $trunkZeroAfterCode = $parse('+46 073 758 93 44');
        expect($trunkZeroAfterCode->country_code)->toBe('+46')->and($trunkZeroAfterCode->number)->toBe('737589344');

        $trunkZero = $parse('+44 (0)1142 729 165', '44');
        expect($trunkZero->country_code)->toBe('+44')->and($trunkZero->number)->toBe('1142729165');

        $foreign = $parse('+358400915168');
        expect($foreign->country_code)->toBeNull()->and($foreign->number)->toBe('+358400915168');

        $compoundDialingCode = $parse('7371234567', '+1-809 and 1-829');
        expect($compoundDialingCode->country_code)->toBe('+1')->and($compoundDialingCode->number)->toBe('7371234567');

        $shortestAccepted = $parse('+46123456');
        expect($shortestAccepted->number)->toBe('123456');

        expect($parse('+46'))->toBeNull()
            ->and($parse('+421000'))->toBeNull()
            ->and($parse('+4612345'))->toBeNull()
            ->and($parse('+46'.str_repeat('7', 26)))->toBeNull()
            ->and($parse('+358'.str_repeat('7', 22)))->toBeNull()
            ->and($parse('+3581234'))->toBeNull()
            ->and($parse(''))->toBeNull()
            ->and($parse(null))->toBeNull()
            ->and($parse('+46737589344', ''))->toBeNull()
            ->and($parse('+46737589344', ' '))->toBeNull()
            ->and($parse('+46737589344', null))->toBeNull();
    });

    test('phone only travels on SEK sessions until BLIK is verified for PLN, other shops keep their payload', function () use ($checkoutCom) {
        $customer        = new \App\Models\CRM\Customer();
        $customer->name  = 'Test Swish';
        $customer->email = 'swish@example.com';
        $customer->phone = '+46737589344';

        $orderFlow                 = new \Checkout\Payments\Sessions\PaymentSessionsRequest();
        $orderFlow->customer       = new \Checkout\Customers\CustomerRequest();
        $orderFlow->customer->name = 'Already there';
        $orderFlow                 = $checkoutCom()->phoneFor($orderFlow, 'SEK', $customer, '46');
        expect($orderFlow->customer->name)->toBe('Already there')
            ->and($orderFlow->customer->phone->country_code)->toBe('+46')
            ->and($orderFlow->customer->phone->number)->toBe('737589344');

        $topUp = $checkoutCom()->phoneFor(new \Checkout\Payments\Sessions\PaymentSessionsRequest(), 'SEK', $customer, '46');
        expect($topUp->customer)->toBeInstanceOf(\Checkout\Customers\CustomerRequest::class)
            ->and($topUp->customer->name)->toBe('Test Swish')
            ->and($topUp->customer->email)->toBe('swish@example.com')
            ->and($topUp->customer->phone->number)->toBe('737589344');

        $unparseable        = new \App\Models\CRM\Customer();
        $unparseable->name  = 'No phone';
        $unparseable->phone = '+46';
        expect($checkoutCom()->phoneFor(new \Checkout\Payments\Sessions\PaymentSessionsRequest(), 'SEK', $unparseable, '46')->customer)->toBeNull();

        $polish        = new \App\Models\CRM\Customer();
        $polish->phone = '+48123456789';
        expect($checkoutCom()->phoneFor(new \Checkout\Payments\Sessions\PaymentSessionsRequest(), 'PLN', $polish, '48')->customer)->toBeNull();

        $euro           = new \Checkout\Payments\Sessions\PaymentSessionsRequest();
        $euro->customer = new \Checkout\Customers\CustomerRequest();
        $euro           = $checkoutCom()->phoneFor($euro, 'EUR', $customer, '46');
        expect($euro->customer->phone)->toBeNull();

        $sterling        = new \App\Models\CRM\Customer();
        $sterling->phone = '+44 7984 903265';
        expect($checkoutCom()->phoneFor(new \Checkout\Payments\Sessions\PaymentSessionsRequest(), 'GBP', $sterling, '44')->customer)->toBeNull();
    });

    test('a phone rejected by checkout.com is dropped and the session created again once', function () use ($checkoutCom, $sessionRequestWithPhone, $phoneRejected) {
        $request = $sessionRequestWithPhone();
        $client  = \Mockery::mock(\Checkout\Payments\Sessions\PaymentSessionsClient::class);
        $client->shouldReceive('createPaymentSessions')->once()->andThrow($phoneRejected);
        $client->shouldReceive('createPaymentSessions')->once()->andReturn(['id' => 'ps_retry']);

        expect($checkoutCom()->session($client, $request))->toBe(['id' => 'ps_retry'])
            ->and($request->customer->phone)->toBeNull();
    });

    test('other failures are never retried and keep the error shape', function () use ($checkoutCom, $sessionRequestWithPhone, $phoneRejected) {
        $serverError                = new \Checkout\CheckoutApiException('500');
        $serverError->http_metadata = new \Checkout\HttpMetadata('Internal Server Error', 500, [], '1.1');

        $request = $sessionRequestWithPhone();
        $client  = \Mockery::mock(\Checkout\Payments\Sessions\PaymentSessionsClient::class);
        $client->shouldReceive('createPaymentSessions')->once()->andThrow($serverError);
        expect($checkoutCom()->session($client, $request))->toBe(['error' => '500'])
            ->and($request->customer->phone->number)->toBe('737589344');

        $timeout = \Mockery::mock(\Checkout\Payments\Sessions\PaymentSessionsClient::class);
        $timeout->shouldReceive('createPaymentSessions')->once()->andThrow(new \Exception('timeout'));
        expect($checkoutCom()->session($timeout, $sessionRequestWithPhone()))->toBe(['error' => 'timeout']);

        $noPhone           = new \Checkout\Payments\Sessions\PaymentSessionsRequest();
        $noPhone->customer = new \Checkout\Customers\CustomerRequest();
        $rejectedWithoutPhone = \Mockery::mock(\Checkout\Payments\Sessions\PaymentSessionsClient::class);
        $rejectedWithoutPhone->shouldReceive('createPaymentSessions')->once()->andThrow($phoneRejected);
        expect($checkoutCom()->session($rejectedWithoutPhone, $noPhone))->toBe(['error' => '422']);

        $noCustomer = new \Checkout\Payments\Sessions\PaymentSessionsRequest();
        $rejectedWithoutCustomer = \Mockery::mock(\Checkout\Payments\Sessions\PaymentSessionsClient::class);
        $rejectedWithoutCustomer->shouldReceive('createPaymentSessions')->once()->andThrow($phoneRejected);
        expect($checkoutCom()->session($rejectedWithoutCustomer, $noCustomer))->toBe(['error' => '422']);
    });

    test('a refused payment session reports the codes Checkout.com gave and nothing personal, and only when the customer got no session', function () use ($checkoutCom, $sessionRequestWithPhone, $phoneRejected) {
        $events = new \ArrayObject();
        \Sentry\Laravel\Facade::swap(new \Sentry\State\Hub(\Sentry\ClientBuilder::create([
            'default_integrations' => false,
            'before_send'          => function (\Sentry\Event $event) use ($events) {
                $events->append($event);

                return null;
            },
        ])->getClient()));

        $refused                = new \Checkout\CheckoutApiException('422');
        $refused->http_metadata = new \Checkout\HttpMetadata('Unprocessable Entity', 422, [], '1.1');
        $refused->error_details = [
            'request_id'  => 'made-up-request',
            'error_type'  => 'request_invalid',
            'error_codes' => ['billing_address_invalid'],
            'customer'    => ['email' => 'decoy@example.com'],
        ];
        $unreadable                = new \Checkout\CheckoutApiException('502');
        $unreadable->error_details = null;

        $session = function (array $answers, \Checkout\Payments\Sessions\PaymentSessionsRequest $request) use ($checkoutCom, $events) {
            $events->exchangeArray([]);
            $client = \Mockery::mock(\Checkout\Payments\Sessions\PaymentSessionsClient::class);
            foreach ($answers as $answer) {
                $expectation = $client->shouldReceive('createPaymentSessions')->once();
                $answer instanceof \Exception ? $expectation->andThrow($answer) : $expectation->andReturn($answer);
            }

            return $checkoutCom()->session($client, $request);
        };
        $reported = fn () => array_map(fn (\Sentry\Event $event) => $event->getContexts()['checkout_error'] ?? null, $events->getArrayCopy());
        $codes    = ['request_id' => 'made-up-request', 'error_type' => 'request_invalid', 'error_codes' => ['billing_address_invalid']];

        expect($session([$refused], new \Checkout\Payments\Sessions\PaymentSessionsRequest()))->toBe(['error' => '422'])
            ->and($reported())->toBe([$codes]);

        expect($session([$unreadable], new \Checkout\Payments\Sessions\PaymentSessionsRequest()))->toBe(['error' => '502'])
            ->and($events)->toHaveCount(1);

        expect($session([$phoneRejected, ['id' => 'ps_retry']], $sessionRequestWithPhone()))->toBe(['id' => 'ps_retry'])
            ->and($events)->toHaveCount(0);

        expect($session([$phoneRejected, $refused], $sessionRequestWithPhone()))->toBe(['error' => '422'])
            ->and($reported())->toBe([
                ['request_id' => null, 'error_type' => null, 'error_codes' => ['customer_phone_number_invalid']],
                $codes,
            ]);
    });
});

describe('invoice pdf tax number display', function () {
    $renderInvoiceTemplate = function ($invoice, $deliveryAddress = null, $isCollection = false, array $viewData = []) {
        return view('invoices.templates.pdf.invoice', $viewData + [
            'shop'                 => $invoice->shop,
            'invoice'              => $invoice,
            'deliveryNote'         => null,
            'isCollection'         => $isCollection,
            'deliveryAddress'      => $deliveryAddress,
            'recipientName'        => null,
            'invoiceNumberLabel'   => 'Invoice number',
            'dateLabel'            => 'Invoice date',
            'typeLabel'            => 'Invoice',
            'transactions'         => collect(),
            'totalNet'             => '0.00',
            'refunds'              => [],
            'pro_mode'             => false,
            'country_of_origin'    => false,
            'rrp'                  => false,
            'parts'                => false,
            'commodity_codes'      => false,
            'weight'               => false,
            'barcode'              => false,
            'cpnp'                 => false,
            'hide_payment_status'  => true,
            'group_by_tariff_code' => false,
            'show_dispatch_totals' => false,
            'show_batch_code'      => false,
            'dispatch_total_skos'  => null,
            'dispatch_total_units' => null,
        ])->render();
    };

    test('an export invoice whose lines were all out of stock or free keeps the export layout and does not list them', function () use ($renderInvoiceTemplate) {
        $customer = createCustomer($this->shop);
        $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

        $outOfStockLine = (object) ['historicAsset' => (object) ['code' => 'OOS-HELP4116', 'name' => 'Never shipped'], 'quantity' => 0, 'net_amount' => 0];

        $html = $renderInvoiceTemplate($invoice, viewData: [
            'transactions'          => collect([$outOfStockLine]),
            'export_by_tariff_code' => true,
            'tariffExportRows'      => collect(),
        ]);

        expect($html)->toContain('Origin')->not->toContain('OOS-HELP4116');
    });

    test('spanish customer tax number shows even when VIES-invalid', function () use ($renderInvoiceTemplate) {
        $customer = createCustomer($this->shop);
        $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

        $spain   = \App\Models\Helpers\Country::where('code', 'ES')->firstOrFail();
        $address = \App\Models\Helpers\Address::create(
            array_merge(\App\Models\Helpers\Address::factory()->definition(), ['country_id' => $spain->id, 'country_code' => 'ES', 'group_id' => $invoice->group_id])
        );
        $invoice->update([
            'address_id'       => $address->id,
            'tax_number'       => 'ES42232363Q',
            'tax_number_valid' => false,
        ]);
        $invoice->refresh();

        expect($renderInvoiceTemplate($invoice))->toContain('ES42232363Q');
    });

    test('non-spanish invalid tax number stays hidden', function () use ($renderInvoiceTemplate) {
        $customer = createCustomer($this->shop);
        $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

        $france  = \App\Models\Helpers\Country::where('code', 'FR')->firstOrFail();
        $address = \App\Models\Helpers\Address::create(
            array_merge(\App\Models\Helpers\Address::factory()->definition(), ['country_id' => $france->id, 'country_code' => 'FR', 'group_id' => $invoice->group_id])
        );
        $invoice->update([
            'address_id'       => $address->id,
            'tax_number'       => 'FR123INVALID',
            'tax_number_valid' => false,
        ]);
        $invoice->refresh();

        expect($renderInvoiceTemplate($invoice))->not->toContain('FR123INVALID');
    });

    test('the aurora zero placeholder does not print as an address line', function () use ($renderInvoiceTemplate) {
        $customer = createCustomer($this->shop);
        $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

        $invoice->billingAddress->update(['address_line_1' => '0', 'locality' => '0', 'postal_code' => '0']);
        $invoice->refresh();

        expect($renderInvoiceTemplate($invoice))->not->toContain('<div>0</div>');
    });

    test('a collection order says collection instead of the customer delivery address', function () use ($renderInvoiceTemplate) {
        $customer = createCustomer($this->shop);
        $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());

        expect($renderInvoiceTemplate($invoice->refresh(), null, true))
            ->toContain('Collection address')
            ->and($renderInvoiceTemplate($invoice->refresh(), null, true))->not->toContain('Delivery address');
    });

    test('invoice dates print the month in the shop language', function () use ($renderInvoiceTemplate) {
        $customer = createCustomer($this->shop);
        $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        $invoice->update(['date' => '2026-07-29 10:00:00']);

        app()->setLocale('pl');
        $html = $renderInvoiceTemplate($invoice->refresh());
        app()->setLocale('en');

        expect($html)->toContain('29 lipca 2026')->not->toContain('29 July 2026');
    });
});

test('a pdf whose html is larger than the default pcre backtrack limit still renders', function () {
    $html = '<p>'.str_repeat('a', 1_100_000).'</p>';
    $mpdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir()]);

    expect(strlen($html))->toBeGreaterThan(1_000_000)
        ->and($mpdf->AdjustHTML($html))->toContain('aaaa');
});

test('UI intrastat exports page and AEAT export accept between[from] date filter', function () {
    $org = $this->organisation->slug;

    get(route('grp.org.reports.intrastat.exports', [$org, 'between' => ['from' => '20250101-20250131']]))->assertOk();
    get(route('grp.org.reports.intrastat.exports.export-aeat', [$org, 'between' => ['from' => '20250101-20250131']]))->assertOk();
    get(route('grp.org.reports.intrastat.exports.export-aeat', [$org, 'check' => 1]))->assertOk()->assertJson(['errors' => [], 'rows' => 0]);
    get(route('grp.org.reports.intrastat.exports.export-aeat', [$org, 'force' => 1]))->assertOk()->assertHeader('Content-Type', 'application/zip');
});

test('AEAT intrastat export keeps invalid rows only when forced', function () {
    $series = new \App\Models\Accounting\IntrastatExportTimeSeries(['tariff_code' => '3304990000', 'partner_tax_number' => 'ESB12345678']);
    $record = new \App\Models\Accounting\IntrastatExportTimeSeriesRecord(['id' => 1, 'from' => '2026-02-01', 'weight' => 0, 'quantity' => 1, 'value_org_currency' => 0]);
    $record->setRelation('intrastatExportTimeSeries', $series);

    $strict = ExportIntrastatAeat::make()->build(new \Illuminate\Database\Eloquent\Collection([$record]));
    $forced = ExportIntrastatAeat::make()->build(new \Illuminate\Database\Eloquent\Collection([$record]), ['weight_kg' => '1', 'origin' => 'es']);

    expect($strict['errors'])->not->toBeEmpty()
        ->and($strict['lines'])->toBeEmpty()
        ->and($forced['lines'])->toHaveCount(1)
        ->and($strict['summary'])->toHaveKey('net mass is zero', 1)
        ->and($forced['errors'])->not->toContain('record 1 2026-02-01 3304990000 : net mass is zero')
        ->and($forced['lines'][0])->toContain(';1;')
        ->and($forced['lines'][0])->toContain(';ES;')
        ->and($forced['errors'])->not->toContain('record 1 2026-02-01 3304990000 : country of origin missing on the product');

    $series->tariff_code = '123';
    $odd                 = ExportIntrastatAeat::make()->build(new \Illuminate\Database\Eloquent\Collection([$record]));

    expect(implode(' ', $odd['errors']))->toContain("commodity code '123' is not eight digits")
        ->and($odd['summary'])->toHaveKey('commodity code is not eight digits', 1);
});

test('AEAT intrastat export forced with an empty origin falls back to the organisation country', function () {
    $series = new \App\Models\Accounting\IntrastatExportTimeSeries(['tariff_code' => '3304990000', 'partner_tax_number' => 'ESB12345678']);
    $record = new \App\Models\Accounting\IntrastatExportTimeSeriesRecord(['id' => 1, 'from' => '2026-02-01', 'weight' => 0, 'quantity' => 1, 'value_org_currency' => 0]);
    $record->setRelation('intrastatExportTimeSeries', $series);

    $action = new class () extends ExportIntrastatAeat {
        public static \Illuminate\Database\Eloquent\Collection $records;

        protected function getRecords(\App\Models\SysAdmin\Organisation $organisation, array $filters): \Illuminate\Database\Eloquent\Collection
        {
            return static::$records;
        }
    };
    $action::$records = new \Illuminate\Database\Eloquent\Collection([$record]);

    $result = $action->handle($this->organisation, [], ['weight_kg' => '1', 'origin' => '']);

    expect($result['lines'][0])->toContain(';'.$this->organisation->country->code.';');
});

test('balance increase for compensation issues a settled credit note', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $creditTransaction = IncreaseCreditTransactionCustomer::make()->action($customer, [
        'amount'            => 12,
        'reason'            => CreditTransactionReasonEnum::COMPENSATE_CUSTOMER->value,
        'notes'             => 'Broken jar in parcel',
        'issue_credit_note' => true,
        'requested_by'      => 'Aimee',
    ]);

    $creditNote = Invoice::where('customer_id', $customer->id)->where('type', InvoiceTypeEnum::REFUND)->first();
    $rate       = (float)$creditNote->taxCategory->rate;

    expect($creditNote)->not->toBeNull()
        ->and($creditNote->original_invoice_id)->toBeNull()
        ->and($creditNote->in_process)->toBeFalse()
        ->and($creditNote->reference)->not->toContain('-refund-')
        ->and((float)$creditNote->total_amount)->toBe(-12.0)
        ->and(round((float)$creditNote->net_amount * $rate, 2))->toBe((float)$creditNote->tax_amount)
        ->and($creditNote->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and($creditNote->footer)->toBe(CreditTransactionReasonEnum::COMPENSATE_CUSTOMER->label())
        ->and($creditTransaction->type)->toBe(CreditTransactionTypeEnum::COMPENSATION)
        ->and((float)$creditTransaction->amount)->toBe(12.0)
        ->and($creditTransaction->data['requested_by'])->toBe('Aimee')
        ->and($creditNote->payments()->pluck('payments.id')->all())->toBe([$creditTransaction->payment_id])
        ->and((float)$customer->refresh()->balance)->toBe(12.0);

    $plain = IncreaseCreditTransactionCustomer::make()->action($customer, [
        'amount' => 5,
        'reason' => CreditTransactionReasonEnum::OTHER->value,
        'notes'  => 'no paperwork',
    ]);

    expect($plain->payment_id)->toBeNull()
        ->and(Invoice::where('customer_id', $customer->id)->where('type', InvoiceTypeEnum::REFUND)->count())->toBe(1);
});

test('a compensation credit note totals exactly what was credited even when no penny net reaches it', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $creditTransaction = IncreaseCreditTransactionCustomer::make()->action($customer, [
        'amount'            => 13.65,
        'reason'            => CreditTransactionReasonEnum::COMPENSATE_CUSTOMER->value,
        'issue_credit_note' => true,
    ]);

    $creditNote = Invoice::where('customer_id', $customer->id)->where('type', InvoiceTypeEnum::REFUND)->first();
    $payment    = Payment::find($creditTransaction->payment_id);

    expect((float)$creditNote->total_amount)->toBe(-13.65)
        ->and(round((float)$creditNote->net_amount + (float)$creditNote->tax_amount, 2))->toBe(-13.65)
        ->and((float)$payment->amount)->toBe(-13.65)
        ->and((float)$creditTransaction->amount)->toBe(13.65)
        ->and(array_sum(array_column($creditNote->taxBreakdown(), 'tax_amount')))->toBe((float)$creditNote->tax_amount);

    $recalculated = CalculateInvoiceTotals::make()->action($creditNote->refresh());

    expect((float)$recalculated->total_amount)->toBe(-13.65);

    $vat20 = TaxCategory::where('rate', 0.2)->firstOrFail();
    $recalculated->update(['tax_category_id' => $vat20->id]);

    foreach ([[13.65, 11.38, 2.27], [2.01, 1.68, 0.33], [0.21, 0.18, 0.03], [0.57, 0.48, 0.09], [12.0, 10.0, 2.0]] as [$amount, $net, $tax]) {
        expect(StoreStandaloneCreditNote::make()->netForGross($amount, 0.2))->toBe($net);

        $recalculated->update(['data' => ['credit_note_amount' => $amount]]);
        $recalculated->invoiceTransactions()->update(['tax_category_id' => $vat20->id, 'net_amount' => -$net, 'gross_amount' => -$net]);

        $atVat20 = CalculateInvoiceTotals::make()->action($recalculated->refresh());

        expect((float)$atVat20->net_amount)->toBe(-$net)
            ->and((float)$atVat20->tax_amount)->toBe(-$tax)
            ->and((float)$atVat20->total_amount)->toBe(-$amount)
            ->and(array_column($atVat20->taxBreakdown(), 'tax_amount'))->toBe([-$tax]);
    }
});

test('credit transaction exchange rates keep their precision below four decimals', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $creditTransaction = StoreCreditTransaction::make()->action($customer, [
        'amount'       => 30784.30,
        'type'         => CreditTransactionTypeEnum::PAYMENT->value,
        'org_exchange' => 0.0026650912,
        'grp_exchange' => 0.0023071834,
    ], strict: false, notifyCustomer: false)->refresh();

    expect($creditTransaction->org_exchange)->toBe('0.0026650912')
        ->and($creditTransaction->grp_exchange)->toBe('0.0023071834')
        ->and((float)$creditTransaction->org_amount)->toBe(82.04)
        ->and((float)$creditTransaction->grp_amount)->toBe(71.03);
});

test('invoice category time series keep partner invoices and refunds apart and the dashboard can add them back', function () {
    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'Partner split category',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SHOP_FALLBACK,
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 1
    ]);

    $customer = createCustomer($this->shop);
    $date     = now()->startOfDay()->addHour();

    $invoiceSpecs = [
        ['type' => InvoiceTypeEnum::INVOICE, 'amount' => 100, 'partner' => false],
        ['type' => InvoiceTypeEnum::INVOICE, 'amount' => 300, 'partner' => true],
        ['type' => InvoiceTypeEnum::INVOICE, 'amount' => 200, 'partner' => true],
        ['type' => InvoiceTypeEnum::REFUND, 'amount' => -50, 'partner' => true],
    ];

    foreach ($invoiceSpecs as $spec) {
        $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        DB::table('invoices')->where('id', $invoice->id)->update([
            'invoice_category_id' => $invoiceCategory->id,
            'type'                => $spec['type']->value,
            'in_process'          => false,
            'date'                => $date,
            'net_amount'          => $spec['amount'],
            'org_net_amount'      => $spec['amount'],
            'grp_net_amount'      => $spec['amount'],
            'as_organisation_id'  => $spec['partner'] ? $this->organisation->id : null,
        ]);
    }

    ProcessInvoiceCategoryTimeSeriesRecords::run($invoiceCategory->id, TimeSeriesFrequencyEnum::DAILY, $date->toDateString(), $date->toDateString());

    $record = DB::table('invoice_category_time_series_records')
        ->join('invoice_category_time_series', 'invoice_category_time_series.id', '=', 'invoice_category_time_series_records.invoice_category_time_series_id')
        ->where('invoice_category_time_series.invoice_category_id', $invoiceCategory->id)
        ->where('invoice_category_time_series_records.from', '>=', $date->copy()->startOfDay())
        ->first();

    expect((int)$record->invoices)->toBe(1)
        ->and((int)$record->refunds)->toBe(0)
        ->and((int)$record->invoices_internal)->toBe(2)
        ->and((int)$record->refunds_internal)->toBe(1)
        ->and((float)$record->sales_org_currency_external)->toBe(100.0)
        ->and((float)$record->sales_org_currency_internal)->toBe(450.0);

    $statsFor = fn (PartnerSalesTypeEnum $partnerSales) => collect(GetInvoiceCategoryTimeSeriesStats::run($this->organisation, $date, $date, $partnerSales))
        ->firstWhere('id', $invoiceCategory->id);

    $withoutPartners = $statsFor(PartnerSalesTypeEnum::EXTERNAL);
    $withPartners    = $statsFor(PartnerSalesTypeEnum::ALL);

    expect((int)$withoutPartners['invoices_ctm'])->toBe(1)
        ->and((float)$withoutPartners['sales_org_currency_external_ctm'])->toBe(100.0)
        ->and((int)$withPartners['invoices_ctm'])->toBe(3)
        ->and((int)$withPartners['refunds_ctm'])->toBe(1)
        ->and((float)$withPartners['sales_org_currency_external_ctm'])->toBe(550.0);

    ProcessShopTimeSeriesRecords::run($this->shop->id, TimeSeriesFrequencyEnum::DAILY, $date->toDateString(), $date->toDateString());

    $shopWithoutPartners = GetFormatedShopTimeSeriesStats::run($this->shop->fresh(), null, null, PartnerSalesTypeEnum::EXTERNAL);
    $shopWithPartners    = GetFormatedShopTimeSeriesStats::run($this->shop->fresh(), null, null, PartnerSalesTypeEnum::ALL);

    expect($shopWithPartners['invoices']['tdy']['raw_value'] - $shopWithoutPartners['invoices']['tdy']['raw_value'])->toEqual(2)
        ->and($shopWithPartners['refunds']['tdy']['raw_value'] - $shopWithoutPartners['refunds']['tdy']['raw_value'])->toEqual(1)
        ->and($shopWithPartners['sales_org_currency_external']['tdy']['raw_value'] - $shopWithoutPartners['sales_org_currency_external']['tdy']['raw_value'])->toEqual(450);

    $groupCategory = fn (PartnerSalesTypeEnum $partnerSales) => collect(GetGroupDashboardTimeSeriesData::run($this->group, null, null, false, $partnerSales)['invoiceCategories'])
        ->firstWhere('id', $invoiceCategory->id);

    expect((int)$groupCategory(PartnerSalesTypeEnum::EXTERNAL)['invoices_tdy'])->toBe(1)
        ->and((int)$groupCategory(PartnerSalesTypeEnum::ALL)['invoices_tdy'])->toBe(3)
        ->and((int)$groupCategory(PartnerSalesTypeEnum::ALL)['refunds_tdy'])->toBe(1);
});

test('dashboards show the backlog of orders not invoiced yet', function () {
    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'Backlog category',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SHOP_FALLBACK,
        'currency_id' => $this->organisation->currency_id,
        'settings'    => ['shop_id' => $this->shop->id],
        'priority'    => 30000
    ]);

    $customer    = createCustomer($this->shop);
    $orderSpecs  = [
        ['state' => OrderStateEnum::IN_WAREHOUSE, 'pay_status' => OrderPayStatusEnum::PAID, 'amount' => 100, 'partner' => false],
        ['state' => OrderStateEnum::PACKED, 'pay_status' => OrderPayStatusEnum::PAID, 'amount' => 40, 'partner' => false],
        ['state' => OrderStateEnum::PICKED, 'pay_status' => OrderPayStatusEnum::PAID, 'amount' => 25, 'partner' => true],
        ['state' => OrderStateEnum::SUBMITTED, 'pay_status' => OrderPayStatusEnum::UNPAID, 'amount' => 500, 'partner' => false],
        ['state' => OrderStateEnum::FINALISED, 'pay_status' => OrderPayStatusEnum::PAID, 'amount' => 700, 'partner' => false],
    ];

    foreach ($orderSpecs as $spec) {
        $order = StoreOrder::make()->action($customer, []);
        DB::table('orders')->where('id', $order->id)->update([
            'state'              => $spec['state']->value,
            'pay_status'         => $spec['pay_status']->value,
            'net_amount'         => $spec['amount'],
            'org_net_amount'     => $spec['amount'],
            'grp_net_amount'     => $spec['amount'],
            'as_organisation_id' => $spec['partner'] ? $this->organisation->id : null,
        ]);
    }

    $backlogFor = fn (PartnerSalesTypeEnum $partnerSales) => GetOrderBacklog::run($this->organisation, $partnerSales);

    expect((float)$backlogFor(PartnerSalesTypeEnum::EXTERNAL)['invoiceCategories'][$invoiceCategory->id]['backlog_org_currency_external_all'])->toBe(640.0)
        ->and((float)$backlogFor(PartnerSalesTypeEnum::EXTERNAL)['shops'][$this->shop->id]['backlog_tdy'])->toBe(640.0)
        ->and((float)$backlogFor(PartnerSalesTypeEnum::ALL)['invoiceCategories'][$invoiceCategory->id]['backlog_org_currency_external_mtd'])->toBe(665.0);

    $timeSeriesData = GetOrganisationDashboardTimeSeriesData::run($this->organisation, null, null, false);
    $table          = OrganisationDashboardSalesTableTabsEnum::SHOPS->table($this->organisation, $timeSeriesData);
    $bodyRow        = collect($table['body'])->firstWhere('slug', $this->shop->slug);

    expect($table['header']['columns'])->toHaveKeys(['backlog', 'backlog_org_currency_external_minified'])
        ->and($bodyRow['columns']['backlog_org_currency_external']['all']['raw_value'])->toEqual(640)
        ->and($bodyRow['columns']['backlog_org_currency_external']['route_target'])->toBe([
            'name'       => 'grp.org.shops.show.ordering.backlog',
            'parameters' => ['organisation' => $this->organisation->slug, 'shop' => $this->shop->slug],
        ]);

    $categoryTable = OrganisationDashboardSalesTableTabsEnum::INVOICE_CATEGORIES->table($this->organisation, $timeSeriesData);
    $categoryRow   = collect($categoryTable['body'])->firstWhere('slug', $invoiceCategory->slug);

    expect($categoryRow['columns']['backlog_org_currency_external']['all']['raw_value'])->toEqual(640);

    $invoiceCategory->update(['state' => InvoiceCategoryStateEnum::CLOSED]);
});

test('shop and organisation time series leave out services recharged to partners', function () {
    $servicesCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'Services to partners test',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SERVICES_TO_PARTNER,
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 2
    ]);

    $date      = now()->startOfDay()->addHour();
    $dayRecord = function (string $table, string $parentColumn, int $parentId) use ($date) {
        $seriesTable = str_replace('_records', '', $table);

        return DB::table($table)
            ->join($seriesTable, "$seriesTable.id", '=', "$table.{$seriesTable}_id")
            ->where("$seriesTable.$parentColumn", $parentId)
            ->where("$seriesTable.frequency", TimeSeriesFrequencyEnum::DAILY->value)
            ->where("$table.from", '>=', $date->copy()->startOfDay())
            ->first();
    };
    $process = function () use ($date) {
        ProcessShopTimeSeriesRecords::run($this->shop->id, TimeSeriesFrequencyEnum::DAILY, $date->toDateString(), $date->toDateString());
        ProcessOrganisationTimeSeriesRecords::run($this->organisation->id, TimeSeriesFrequencyEnum::DAILY, $date->toDateString(), $date->toDateString());
    };

    $process();
    $shopBefore         = (float)($dayRecord('shop_time_series_records', 'shop_id', $this->shop->id)->sales_org_currency_internal ?? 0);
    $organisationBefore = (float)($dayRecord('organisation_time_series_records', 'organisation_id', $this->organisation->id)->sales_org_currency_internal ?? 0);

    $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    DB::table('invoices')->where('id', $invoice->id)->update([
        'invoice_category_id' => $servicesCategory->id,
        'type'                => InvoiceTypeEnum::INVOICE->value,
        'in_process'          => false,
        'date'                => $date,
        'net_amount'          => 20000,
        'org_net_amount'      => 20000,
        'grp_net_amount'      => 20000,
        'as_organisation_id'  => $this->organisation->id,
    ]);

    $process();

    expect((float)$dayRecord('shop_time_series_records', 'shop_id', $this->shop->id)->sales_org_currency_internal)->toEqual($shopBefore)
        ->and((float)$dayRecord('organisation_time_series_records', 'organisation_id', $this->organisation->id)->sales_org_currency_internal)->toEqual($organisationBefore);

    $servicesCategory->update(['state' => InvoiceCategoryStateEnum::CLOSED]);
});

test('invoice categories total leaves out services to partners so recharges do not show as growth', function () {
    $row = fn (string $type, float $sales, float $salesLastYear) => [
        'type'                               => $type,
        'parent_type'                        => 'Organisation',
        'organisation_slug'                  => $this->organisation->slug,
        'organisation_currency_code'         => 'EUR',
        'invoices_tdy'                       => 1,
        'invoices_tdy_ly'                    => 1,
        'sales_org_currency_external_tdy'    => $sales,
        'sales_org_currency_external_tdy_ly' => $salesLastYear,
        'sales_grp_currency_external_tdy'    => $sales,
        'sales_grp_currency_external_tdy_ly' => $salesLastYear,
    ];

    $rows = [
        $row(InvoiceCategoryTypeEnum::SHOP_FALLBACK->value, 100, 200),
        $row(InvoiceCategoryTypeEnum::SERVICES_TO_PARTNER->value, 20000, 0),
    ];

    $organisationTotals = DashboardTotalInvoiceCategoriesSalesResource::make($rows)->toArray(request())['columns'];
    $groupTotals        = DashboardTotalGroupInvoiceCategoriesSalesResource::make($rows)->toArray(request())['columns'];

    expect($organisationTotals['sales_org_currency_external']['tdy']['raw_value'])->toEqual(100)
        ->and($organisationTotals['sales_org_currency_external_delta']['tdy']['raw_value'])->toEqual(0.5)
        ->and($organisationTotals['invoices']['tdy']['raw_value'])->toEqual(1)
        ->and($groupTotals['sales_grp_currency_external']['tdy']['raw_value'])->toEqual(100);
});

test('sales analysis follows the saved partner sales setting unless the page asks otherwise', function () {
    $user = $this->adminGuest->getUser();

    foreach (PartnerSalesTypeEnum::cases() as $saved) {
        $user->update(['settings' => array_merge($user->settings ?? [], ['partners_type' => $saved->value])]);
        actingAs($user->fresh());

        expect(GetShopSalesAnalysis::run($this->shop, [])['partners_type'])->toBe($saved->value);
    }

    expect(GetShopSalesAnalysis::run($this->shop, ['partners' => 'production'])['partners_type'])->toBe('production')
        ->and(GetShopSalesAnalysis::run($this->shop, ['partners' => '1'])['partners_type'])->toBe('all')
        ->and(GetShopSalesAnalysis::run($this->shop, ['partners' => '0'])['partners_type'])->toBe('external');

    $user->update(['settings' => array_merge($user->settings ?? [], ['partners_type' => 'external'])]);
});

test('production sales count the whole partner sale or only its production brands, never rescue lines', function () {
    $setOwnProduction = fn (?array $ownProduction) => DB::table('organisations')->where('id', $this->organisation->id)->update([
        'settings' => DB::raw($ownProduction === null
            ? "settings #- '{sales,own_production}'"
            : "settings || jsonb_build_object('sales', jsonb_build_object('own_production', '".json_encode($ownProduction)."'::jsonb))"),
    ]);
    $teaBrandId = DB::table('brands')->insertGetId([
        'group_id'   => $this->group->id,
        'slug'       => 'tea-'.Str::lower(Str::random(8)),
        'reference'  => 'tea-'.Str::lower(Str::random(8)),
        'name'       => 'Tea brand',
    ]);

    $date     = now()->startOfDay()->addHour();
    $customer = createCustomer($this->shop);

    $storeInvoice = function (InvoiceTypeEnum $type, ?int $buyerId, float $tea, float $rescue) use ($customer, $date, $teaBrandId) {
        $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        $amount  = $tea + $rescue;
        DB::table('invoices')->where('id', $invoice->id)->update([
            'type'               => $type->value,
            'in_process'         => false,
            'date'               => $date,
            'net_amount'         => $amount,
            'org_net_amount'     => $amount,
            'grp_net_amount'     => $amount,
            'as_organisation_id' => $buyerId,
        ]);
        foreach ([[$teaBrandId, $tea], [null, $rescue]] as [$brandId, $lineAmount]) {
            if (!$lineAmount) {
                continue;
            }

            DB::table('invoice_transactions')->insert([
                'group_id'        => $this->group->id,
                'organisation_id' => $this->organisation->id,
                'shop_id'         => $this->shop->id,
                'customer_id'     => $customer->id,
                'invoice_id'      => $invoice->id,
                'tax_category_id' => $invoice->tax_category_id,
                'date'            => $date,
                'brand_id'        => $brandId,
                'is_partner'      => $buyerId !== null,
                'is_refund'       => $type === InvoiceTypeEnum::REFUND,
                'in_process'      => false,
                'gross_amount'    => $lineAmount,
                'net_amount'      => $lineAmount,
                'org_net_amount'  => $lineAmount,
                'grp_net_amount'  => $lineAmount,
                'data'            => '{}',
            ]);
        }
    };

    $record = function () use ($date) {
        ProcessOrganisationTimeSeriesRecords::run($this->organisation->id, TimeSeriesFrequencyEnum::DAILY, $date->toDateString(), $date->toDateString());

        return DB::table('organisation_time_series_records as records')
            ->join('organisation_time_series as series', 'series.id', '=', 'records.organisation_time_series_id')
            ->where('series.organisation_id', $this->organisation->id)
            ->where('series.frequency', TimeSeriesFrequencyEnum::DAILY->value)
            ->where('records.from', '>=', $date->copy()->startOfDay())
            ->first();
    };

    $setOwnProduction(['brand_ids' => [$teaBrandId]]);
    $storeInvoice(InvoiceTypeEnum::INVOICE, null, 500, 100);
    $storeInvoice(InvoiceTypeEnum::INVOICE, $this->organisation->id, 70, 1000);
    $storeInvoice(InvoiceTypeEnum::INVOICE, $this->organisation->id, 0, 900);
    $storeInvoice(InvoiceTypeEnum::REFUND, $this->organisation->id, -20, -300);

    $byBrand = $record();

    expect((float)$byBrand->sales_org_currency_production)->toBe(50.0)
        ->and((float)$byBrand->sales_grp_currency_production)->toBe(50.0)
        ->and((int)$byBrand->refunds_production)->toBe(1);

    ProcessBrandTimeSeriesRecords::run($teaBrandId, $this->shop->id, TimeSeriesFrequencyEnum::DAILY, $date->toDateString(), $date->toDateString());
    $brandRecord = DB::table('brand_time_series_records as records')
        ->join('brand_time_series as series', 'series.id', '=', 'records.brand_time_series_id')
        ->where('series.brand_id', $teaBrandId)
        ->where('series.frequency', TimeSeriesFrequencyEnum::DAILY->value)
        ->select('records.*')
        ->first();

    expect((float)$brandRecord->sales_org_currency_external)->toBe(500.0)
        ->and((float)$brandRecord->sales_org_currency_production)->toBe(50.0)
        ->and((int)$brandRecord->invoices_production)->toBe(1);

    $stats = fn (PartnerSalesTypeEnum $partnerSales) => (float)collect(GetOrganisationTimeSeriesStats::run($this->group, $date, $date, $partnerSales))
        ->firstWhere('id', $this->organisation->id)['sales_org_currency_external_ctm'];

    expect($stats(PartnerSalesTypeEnum::PRODUCTION) - $stats(PartnerSalesTypeEnum::EXTERNAL))->toBe(50.0)
        ->and($stats(PartnerSalesTypeEnum::ALL) - $stats(PartnerSalesTypeEnum::EXTERNAL))->toBe((float)$byBrand->sales_org_currency_internal);

    $setOwnProduction(['all' => true]);
    $whole = $record();

    expect((float)$whole->sales_org_currency_production)->toBe((float)$whole->sales_org_currency_internal)
        ->and((int)$whole->invoices_production)->toBe((int)$whole->invoices_internal);

    $setOwnProduction(null);
    $none = $record();

    expect((float)$none->sales_org_currency_production)->toBe(0.0)
        ->and((int)$none->invoices_production)->toBe(0);
});

test('production backlog counts only the production products of a partner order', function () {
    $teaBrandId = DB::table('brands')->insertGetId([
        'group_id'   => $this->group->id,
        'slug'       => 'tea-'.Str::lower(Str::random(8)),
        'reference'  => 'tea-'.Str::lower(Str::random(8)),
        'name'       => 'Tea brand',
    ]);
    $setOwnProduction = fn (string $sql) => DB::table('organisations')->where('id', $this->organisation->id)->update(['settings' => DB::raw($sql)]);
    $setOwnProduction("settings || '{\"sales\": {\"own_production\": {\"brand_ids\": [$teaBrandId]}}}'::jsonb");

    $backlog = fn (PartnerSalesTypeEnum $partnerSales) => (float)(GetOrderBacklog::run($this->organisation, $partnerSales)['shops'][$this->shop->id]['backlog_org_currency_external_all'] ?? 0);
    $before  = collect(PartnerSalesTypeEnum::cases())->mapWithKeys(fn (PartnerSalesTypeEnum $type) => [$type->value => $backlog($type)]);

    $order = StoreOrder::make()->action(createCustomer($this->shop), []);
    DB::table('orders')->where('id', $order->id)->update([
        'state'              => OrderStateEnum::PACKED->value,
        'net_amount'         => 110,
        'org_net_amount'     => 110,
        'grp_net_amount'     => 110,
        'as_organisation_id' => $this->organisation->id,
    ]);

    $teaProductId = 900000001;
    DB::table('model_has_brands')->insert(['model_type' => 'Product', 'model_id' => $teaProductId, 'brand_id' => $teaBrandId]);
    foreach ([[$teaProductId, 30], [900000002, 80]] as [$productId, $amount]) {
        DB::table('transactions')->insert([
            'group_id'         => $this->group->id,
            'organisation_id'  => $this->organisation->id,
            'shop_id'          => $this->shop->id,
            'customer_id'      => $order->customer_id,
            'order_id'         => $order->id,
            'tax_category_id'  => $order->tax_category_id,
            'date'             => now(),
            'model_type'       => 'Product',
            'model_id'         => $productId,
            'state'            => 'packed',
            'status'           => 'processing',
            'quantity_ordered' => 1,
            'gross_amount'     => $amount,
            'net_amount'       => $amount,
            'org_net_amount'   => $amount * 3,
            'grp_net_amount'   => $amount * 3,
            'data'             => '{}',
        ]);
    }

    expect($backlog(PartnerSalesTypeEnum::EXTERNAL) - $before['external'])->toBe(0.0)
        ->and($backlog(PartnerSalesTypeEnum::PRODUCTION) - $before['production'])->toBe(30.0)
        ->and($backlog(PartnerSalesTypeEnum::ALL) - $before['all'])->toBe(110.0);

    $setOwnProduction("settings #- '{sales,own_production}'");
});

test('brands backlog takes the organisation and group amounts of discounted lines from their order', function () {
    $brandIds = collect(['tea', 'other'])->mapWithKeys(fn (string $name) => [$name => DB::table('brands')->insertGetId([
        'group_id'  => $this->group->id,
        'slug'      => $name.'-'.Str::lower(Str::random(8)),
        'reference' => $name.'-'.Str::lower(Str::random(8)),
        'name'      => "Brand $name",
    ])]);
    $productIds = ['tea' => 900000011, 'other' => 900000012];
    foreach ($productIds as $name => $productId) {
        DB::table('model_has_brands')->insert(['model_type' => 'Product', 'model_id' => $productId, 'brand_id' => $brandIds[$name]]);
    }

    DB::table('organisations')->where('id', $this->organisation->id)->update([
        'settings' => DB::raw("settings || '{\"sales\": {\"own_production\": {\"brand_ids\": [{$brandIds['tea']}]}}}'::jsonb")
    ]);

    $customer   = createCustomer($this->shop);
    $orderSpecs = [
        ['net' => 50, 'partner' => false, 'lines' => ['tea' => 40]],
        ['net' => 100, 'partner' => true, 'lines' => ['tea' => 30, 'other' => 60]],
        ['net' => 0, 'partner' => false, 'lines' => ['tea' => 5]],
    ];

    foreach ($orderSpecs as $spec) {
        $order = StoreOrder::make()->action($customer, []);
        DB::table('orders')->where('id', $order->id)->update([
            'state'              => OrderStateEnum::PACKED->value,
            'net_amount'         => $spec['net'],
            'org_net_amount'     => $spec['net'] * 2,
            'grp_net_amount'     => $spec['net'] / 2,
            'as_organisation_id' => $spec['partner'] ? $this->organisation->id : null,
        ]);

        foreach ($spec['lines'] as $name => $netAmount) {
            $grossAmount = $netAmount * 3;
            DB::table('transactions')->insert([
                'group_id'         => $this->group->id,
                'organisation_id'  => $this->organisation->id,
                'shop_id'          => $this->shop->id,
                'customer_id'      => $order->customer_id,
                'order_id'         => $order->id,
                'tax_category_id'  => $order->tax_category_id,
                'date'             => now(),
                'model_type'       => 'Product',
                'model_id'         => $productIds[$name],
                'state'            => 'packed',
                'status'           => 'processing',
                'quantity_ordered' => 1,
                'gross_amount'     => $grossAmount,
                'net_amount'       => $netAmount,
                'org_net_amount'   => $grossAmount * 2,
                'grp_net_amount'   => $grossAmount / 2,
                'data'             => '{}',
            ]);
        }
    }

    $backlog = function (PartnerSalesTypeEnum $partnerSales, string $name) use ($brandIds): ?array {
        $row = GetOrderBacklog::run($this->organisation, $partnerSales)['brands'][$brandIds[$name]] ?? null;

        return $row ? [
            round($row['backlog_all'], 2),
            round($row['backlog_org_currency_external_all'], 2),
            round($row['backlog_grp_currency_external_all'], 2),
        ] : null;
    };

    expect($backlog(PartnerSalesTypeEnum::EXTERNAL, 'tea'))->toBe([45.0, 80.0, 20.0])
        ->and($backlog(PartnerSalesTypeEnum::EXTERNAL, 'other'))->toBeNull()
        ->and($backlog(PartnerSalesTypeEnum::PRODUCTION, 'tea'))->toBe([75.0, 140.0, 35.0])
        ->and($backlog(PartnerSalesTypeEnum::PRODUCTION, 'other'))->toBeNull()
        ->and($backlog(PartnerSalesTypeEnum::ALL, 'tea'))->toBe([75.0, 140.0, 35.0])
        ->and($backlog(PartnerSalesTypeEnum::ALL, 'other'))->toBe([60.0, 120.0, 30.0]);

    DB::table('organisations')->where('id', $this->organisation->id)->update(['settings' => DB::raw("settings #- '{sales,own_production}'")]);
});

test('UI invoice pages are only open to staff who can see the invoice', function () {
    $customer = createCustomer($this->shop);
    $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $route    = route('grp.org.accounting.invoices.show', [$this->organisation->slug, $invoice->slug]);

    setPermissionsTeamId($this->group->id);
    $user = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    )->getUser();
    actingAs($user);

    get($route)->assertForbidden();

    $customer->update(['as_organisation_id' => $this->organisation->id]);
    $user->givePermissionTo("procurement.{$this->organisation->id}.view");
    actingAs($user->fresh());

    get($route)->assertOk();
    get(route('grp.org.accounting.invoices.edit', [$this->organisation->slug, $invoice->slug]))->assertForbidden();
});

test('only staff who can edit the customer or the accounts can refund a payment', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $payment        = StorePayment::make()->action($customer, $paymentAccount, array_merge(Payment::factory()->definition(), [
        'amount' => 50,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]));

    setPermissionsTeamId($this->group->id);
    $newStaffUser = fn () => \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    )->getUser();
    $user = $newStaffUser();
    actingAs($user);

    post(route('grp.models.payment.refund_to_balance', $payment->id), ['amount' => 5])->assertForbidden();
    post(route('grp.models.payment.refund_manual', $payment->id), ['amount' => 5, 'reference' => 'no-permission'])->assertForbidden();

    $otherShop = StoreShop::run($this->organisation, Shop::factory()->definition());
    $wrongScopeUser = $newStaffUser();
    $wrongScopeUser->givePermissionTo(["crm.{$otherShop->id}.edit", "accounting.{$this->organisation->id}.view"]);
    actingAs($wrongScopeUser->refresh());
    post(route('grp.models.payment.refund_to_balance', $payment->id), ['amount' => 5])->assertForbidden();
    post(route('grp.models.payment.refund_manual', $payment->id), ['amount' => 5, 'reference' => 'wrong-scope'])->assertForbidden();

    expect((float) $payment->refresh()->total_refund)->toBe(0.0);

    actingAs($user);

    $user->givePermissionTo("crm.{$this->shop->id}.edit");
    actingAs($user->refresh());
    post(route('grp.models.payment.refund_to_balance', $payment->id), ['amount' => 5])->assertSessionHasNoErrors()->assertRedirect();

    $accountsUser = $newStaffUser();
    $accountsUser->givePermissionTo("accounting.{$this->organisation->id}.edit");
    actingAs($accountsUser->refresh());
    post(route('grp.models.payment.refund_manual', $payment->id), ['amount' => 5, 'reference' => 'accounting-edit'])->assertSessionHasNoErrors()->assertRedirect();

    expect((float) $payment->refresh()->total_refund)->toBe(10.0);
});

test('a payment refund counts every refund already made, even from a copy of the payment read before them', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $payment        = StorePayment::make()->action($customer, $paymentAccount, array_merge(Payment::factory()->definition(), [
        'amount' => 50,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]));
    $staleCopy = Payment::find($payment->id);

    $toBalance = RefundPaymentToBalance::make()->handle($payment, ['amount' => 10]);
    $byHand    = RefundPaymentManual::make()->handle($staleCopy, ['amount' => 15, 'reference' => 'stale-copy']);

    expect($toBalance->invoices()->count())->toBe(0)
        ->and($byHand->invoices()->count())->toBe(0)
        ->and((float) $payment->refresh()->total_refund)->toBe(25.0)
        ->and(fn () => RefundPaymentToBalance::make()->handle($staleCopy, ['amount' => 25.01]))->toThrow(ValidationException::class, 'left to refund on this payment')
        ->and(fn () => RefundPaymentManual::make()->handle($staleCopy, ['amount' => 25.01, 'reference' => 'over']))->toThrow(ValidationException::class, 'left to refund on this payment');

    RefundPaymentToBalance::make()->handle($staleCopy, ['amount' => 25]);
    expect((float) $payment->refresh()->total_refund)->toBe(50.0);
});

test('a payment can not be refunded against another customer\'s invoice, when it did not succeed, or when it is itself a refund', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $otherCustomer  = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $newPayment     = fn (array $data) => StorePayment::make()->action($customer, $paymentAccount, array_merge(Payment::factory()->definition(), [
        'amount' => 50,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ], $data));

    $payment      = $newPayment([]);
    $otherInvoice = StoreInvoice::make()->action($otherCustomer, Invoice::factory()->definition());
    $pending      = $newPayment(['status' => PaymentStatusEnum::IN_PROCESS->value, 'state' => PaymentStateEnum::IN_PROCESS->value]);
    $refund       = RefundPaymentToBalance::make()->handle($payment, ['amount' => 5]);

    expect(fn () => RefundPaymentToBalance::make()->handle($payment->refresh(), ['amount' => 1, 'invoice_id' => $otherInvoice->id]))->toThrow(ValidationException::class, 'another customer')
        ->and(fn () => RefundPaymentManual::make()->handle($payment->refresh(), ['amount' => 1, 'reference' => 'other', 'invoice_id' => $otherInvoice->id]))->toThrow(ValidationException::class, 'another customer')
        ->and(fn () => RefundPaymentToBalance::make()->handle($pending, ['amount' => 1]))->toThrow(ValidationException::class, 'Only a successful payment can be refunded, this one is In Process')
        ->and(fn () => RefundPaymentManual::make()->handle($refund, ['amount' => 1, 'reference' => 'refund-of-refund']))->toThrow(ValidationException::class, 'not a refund')
        ->and((float) $payment->refresh()->total_refund)->toBe(5.0)
        ->and((float) $pending->refresh()->total_refund)->toBe(0.0);

    try {
        RefundPaymentToBalance::make()->handle($pending, ['amount' => 1]);
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['amount' => ['Only a successful payment can be refunded, this one is In Process']]);
    }
});

test('money paid out to a refund by any route stops at what the refund still owes, and a refused payment leaves nothing behind', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order          = StoreOrder::make()->action($customer, []);
    $invoice        = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 100]);
    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -20, 'in_process' => false]);

    $refundPayment = fn (float $amount) => [
        'amount' => -$amount,
        'type'   => PaymentTypeEnum::REFUND->value,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ];

    PayInvoice::make()->action($refund->refresh(), $paymentAccount, $refundPayment(12));

    $paymentsBefore           = Payment::count();
    $creditTransactionsBefore = CreditTransaction::count();
    $balanceBefore            = (float) $customer->refresh()->balance;

    expect(fn () => PayInvoice::make()->action($refund->refresh(), $paymentAccount, $refundPayment(8.01)))->toThrow(ValidationException::class, 'left to pay on this refund')
        ->and(Payment::count())->toBe($paymentsBefore)
        ->and(CreditTransaction::count())->toBe($creditTransactionsBefore)
        ->and((float) $customer->refresh()->balance)->toBe($balanceBefore)
        ->and(round(abs((float) $refund->refresh()->payment_amount), 2))->toBe(12.0);

    PayInvoice::make()->action($refund->refresh(), $paymentAccount, $refundPayment(8));

    expect(round(abs((float) $refund->refresh()->payment_amount), 2))->toBe(20.0)
        ->and($refund->pay_status)->toBe(InvoicePayStatusEnum::PAID);
});

test('money coming in to a refund, and money going out on an ordinary invoice, are not held back by the refund limit', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order          = StoreOrder::make()->action($customer, []);
    $invoice        = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id, 'total_amount' => 100]);
    $refund = StoreRefund::make()->action($invoice, []);
    $refund->update(['order_id' => $order->id, 'total_amount' => -20, 'in_process' => false]);

    $payment = fn (float $amount, PaymentTypeEnum $type) => [
        'amount' => $amount,
        'type'   => $type->value,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ];

    PayInvoice::make()->action($refund->refresh(), $paymentAccount, $payment(-20, PaymentTypeEnum::REFUND));
    PayInvoice::make()->action($refund->refresh(), $paymentAccount, $payment(5, PaymentTypeEnum::PAYMENT));
    PayInvoice::make()->action($invoice->refresh(), $paymentAccount, $payment(-150, PaymentTypeEnum::REFUND));

    expect(round((float) $refund->refresh()->payment_amount, 2))->toBe(-15.0)
        ->and(round((float) $invoice->refresh()->payment_amount, 2))->toBe(-150.0);
});

test('the repair of unlinked refunds lists a payment bigger than the refund owes instead of stopping, and still links the others', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $accountsPaymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $unlinkedRefund         = function (float $refundTotal, float $paid) use ($accountsPaymentAccount) {
        $customer = createCustomer($this->shop);
        $order    = StoreOrder::make()->action($customer, []);
        $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        $invoice->update(['order_id' => $order->id, 'total_amount' => 500]);
        $refund = StoreRefund::make()->action($invoice, []);
        $refund->update(['order_id' => $order->id, 'total_amount' => -$refundTotal, 'in_process' => false]);

        $payment = StorePayment::make()->action($customer, $accountsPaymentAccount, [
            'amount'    => -$paid,
            'reference' => 'ref-bal-'.Str::ulid(),
            'status'    => PaymentStatusEnum::SUCCESS->value,
            'state'     => PaymentStateEnum::COMPLETED->value,
            'type'      => PaymentTypeEnum::REFUND,
        ]);
        AttachPaymentToOrder::make()->action($order, $payment, []);

        return $refund;
    };

    $slightlyOverpaid = $unlinkedRefund(10.00, 10.04);
    $exact            = $unlinkedRefund(30.00, 30.00);

    $this->artisan('repair:excess_payment_refunds_not_attached_to_invoice --apply')
        ->expectsOutputToContain('Needs a human')
        ->assertOk();

    expect((float) $slightlyOverpaid->refresh()->payment_amount)->toBe(0.0)
        ->and((float) $exact->refresh()->payment_amount)->toBe(-30.0);
});

test('cancelling a refund to balance gives the money back to the payment once, even when the cancel is sent twice', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $payment        = StorePayment::make()->action($customer, $paymentAccount, array_merge(Payment::factory()->definition(), [
        'amount' => 50,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]));

    $refund       = RefundPaymentToBalance::make()->handle($payment, ['amount' => 20]);
    $balanceAfter = (float) $customer->refresh()->balance;
    $firstCopy    = Payment::find($refund->id);
    $secondCopy   = Payment::find($refund->id);

    CancelPayment::make()->handle($firstCopy);

    expect(fn () => CancelPayment::make()->handle($secondCopy))->toThrow(ValidationException::class, 'already cancelled')
        ->and($refund->refresh()->state)->toBe(PaymentStateEnum::CANCELLED)
        ->and((float) $payment->refresh()->total_refund)->toBe(0.0)
        ->and(round((float) $customer->refresh()->balance, 2))->toBe(round($balanceAfter - 20, 2));
});

test('a refund to balance against an order invoice tells the customer which order the credit is for', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order          = StoreOrder::make()->action($customer, []);
    $invoice        = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['order_id' => $order->id]);
    $payment = StorePayment::make()->action($customer, $paymentAccount, array_merge(Payment::factory()->definition(), [
        'amount' => 50,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]));

    $withOrder    = RefundPaymentToBalance::make()->handle($payment, ['amount' => 10, 'invoice_id' => $invoice->id]);
    $withoutOrder = RefundPaymentToBalance::make()->handle($payment->refresh(), ['amount' => 5]);

    expect(CreditTransaction::where('payment_id', $withOrder->id)->value('notes'))->toBe('Refund for order #'.$order->reference.'. Money returned as store credit.')
        ->and(CreditTransaction::where('payment_id', $withoutOrder->id)->value('notes'))->toBeNull();
});

test('a credit note whose balance entry fails leaves no credit note and no payment behind', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $invoices = Invoice::where('customer_id', $customer->id)->count();
    $payments = Payment::where('customer_id', $customer->id)->count();

    StoreCreditTransaction::mock()->shouldReceive('action')->andThrow(new RuntimeException('balance entry failed'));

    expect(fn () => IncreaseCreditTransactionCustomer::make()->action($customer, [
        'amount'            => 12,
        'reason'            => CreditTransactionReasonEnum::COMPENSATE_CUSTOMER->value,
        'issue_credit_note' => true,
    ]))->toThrow(RuntimeException::class, 'balance entry failed')
        ->and(Invoice::where('customer_id', $customer->id)->count())->toBe($invoices)
        ->and(Payment::where('customer_id', $customer->id)->count())->toBe($payments);
});

test('an order payment that can not be linked to its order leaves no payment behind', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order          = StoreOrder::make()->action($customer, []);
    $payments       = Payment::where('customer_id', $customer->id)->count();
    $entries        = CreditTransaction::where('customer_id', $customer->id)->count();

    AttachPaymentToOrder::mock()->shouldReceive('action')->andThrow(new RuntimeException('link failed'));

    expect(fn () => PayOrder::make()->action($order, $paymentAccount, ['amount' => 10]))->toThrow(RuntimeException::class, 'link failed')
        ->and(Payment::where('customer_id', $customer->id)->count())->toBe($payments)
        ->and(CreditTransaction::where('customer_id', $customer->id)->count())->toBe($entries);
});

test('cancelling a payment made from the balance gives the money back to the balance', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $customer       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order          = StoreOrder::make()->action($customer, []);
    $balanceBefore  = (float) $customer->refresh()->balance;

    $payment = PayOrder::make()->action($order, $paymentAccount, [
        'amount' => 15,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]);
    expect(round((float) $customer->refresh()->balance, 2))->toBe(round($balanceBefore - 15, 2));

    CancelPayment::make()->handle($payment);

    expect(round((float) $customer->refresh()->balance, 2))->toBe(round($balanceBefore, 2));
});

test('categorise invoices command dry run shows changes without saving them', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $invoice = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    $invoice->update(['invoice_category_id' => null]);

    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'     => 'Dry run fallback',
        'type'     => 'shop_fallback',
        'state'    => 'active',
        'priority' => 250,
        'settings' => ['shop_id' => $this->shop->id],
    ]);

    $this->artisan('categorise:invoices --dry-run --id='.$invoice->id)
        ->expectsOutputToContain('Dry run: nothing was saved')
        ->assertOk();
    expect($invoice->refresh()->invoice_category_id)->toBeNull();

    $this->artisan('categorise:invoices --id='.$invoice->id)
        ->doesntExpectOutputToContain('Dry run')
        ->assertOk();
    expect($invoice->refresh()->invoice_category_id)->toBe($invoiceCategory->id);
});

test('an issued invoice whose net changes later refreshes the sales figures of its own day', function () {
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $customer = createCustomer($this->shop);
    [, $product] = createProduct($this->shop);

    $invoice = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoice->update(['date' => now()->subDays(5), 'in_process' => false]);

    StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => $invoice->date,
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 15,
        'net_amount'      => 15,
    ]);

    \Illuminate\Support\Facades\Queue::fake();
    CalculateInvoiceTotals::make()->action($invoice->refresh());

    $invoiceDay = now()->subDays(5)->toDateString();
    ProcessShopTimeSeriesRecords::assertPushed(
        fn ($action, array $arguments) => $arguments[0] === $this->shop->id
            && $arguments[1] === TimeSeriesFrequencyEnum::DAILY
            && $arguments[2] === $invoiceDay
            && $arguments[3] === $invoiceDay
    );
});

test('payment methods dashboard figures are refreshed in the background', function () {
    $this->artisan('accounting:refresh-payment-methods-dashboard')->assertSuccessful();

    expect(Cache::get('accounting-dashboard-payment-methods:'.$this->organisation->id))
        ->toHaveKeys(['1m', '1q', '1y']);
});

test('payment account shops are updated only by accounting editors of the payment account organisation', function () {
    $shop           = $this->shop;
    $paymentAccount = StorePaymentAccount::make()->action(
        $this->organisation->orgPaymentServiceProviders()->firstOrFail(),
        array_merge(PaymentAccount::factory()->definition(), ['type' => PaymentAccountTypeEnum::BANK->value])
    );
    $paymentAccountShop = StorePaymentAccountShop::make()->action($paymentAccount, $shop, [
        'currency_id' => $shop->currency_id,
        'state'       => PaymentAccountShopStateEnum::ACTIVE,
    ]);
    $organisationId = $paymentAccount->organisation_id;

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $shop->group_id, 'status' => true]);
    actingAsUserWithOnlyPermissions($user, ["accounting.$organisationId.view"]);

    patch(route('grp.models.payment_account_shop.update', $paymentAccountShop->id), ['state' => PaymentAccountShopStateEnum::INACTIVE->value])->assertForbidden();

    expect($paymentAccountShop->refresh()->state)->toBe(PaymentAccountShopStateEnum::ACTIVE);

    actingAsUserWithOnlyPermissions($user, ["accounting.$organisationId.edit"]);

    patch(route('grp.models.payment_account_shop.update', $paymentAccountShop->id), ['state' => PaymentAccountShopStateEnum::INACTIVE->value])->assertSessionHasNoErrors();

    expect($paymentAccountShop->refresh()->state)->toBe(PaymentAccountShopStateEnum::INACTIVE);
});

test('shop payment accounts and refund original payments json refuse staff without accounting rights', function () {
    $shop     = $this->shop;
    $customer = createCustomer($shop);
    $invoice  = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $refund   = StoreRefund::make()->action($invoice, []);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $shop->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.$shop->id.view"]);
    $this->getJson(route('grp.json.shop.payment-accounts', $shop))->assertForbidden();
    $this->getJson(route('grp.json.refund.show.original_invoice_payments.index', $refund->id))->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["accounting.$shop->organisation_id.view"]);
    $this->getJson(route('grp.json.shop.payment-accounts', $shop))->assertOk();
    $this->getJson(route('grp.json.refund.show.original_invoice_payments.index', $refund->id))->assertOk();
});

test('accounting and organisation reports answer only report readers or accountants, INI-076', function () {
    $org  = $this->organisation;
    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    $accountingReports = [
        route('grp.org.reports.customer-credit', [$org->slug]),
        route('grp.org.reports.sage-invoices', [$org->slug]),
        route('grp.org.reports.montana-invoices', [$org->slug]),
        route('grp.org.reports.cogs', [$org->slug]),
    ];
    $shopReports = [
        route('grp.org.shops.show.dashboard.invoices.sage.index', [$org->slug, $this->shop->slug]),
        route('grp.org.shops.show.dashboard.invoices.montana.index', [$org->slug, $this->shop->slug]),
    ];
    $orgReports = [
        route('grp.org.reports.picker-performance', [$org->slug]),
        route('grp.org.reports.packer-performance', [$org->slug]),
        route('grp.org.reports.uk-manufacturing-survey', [$org->slug]),
    ];

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.view"]);
    foreach ([...$accountingReports, ...$shopReports, ...$orgReports] as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["accounting.$org->id.view"]);
    foreach ([...$accountingReports, ...$shopReports] as $url) {
        get($url)->assertOk();
    }
    foreach ($orgReports as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["org-reports.$org->id"]);
    foreach ([...$accountingReports, ...$orgReports] as $url) {
        get($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["orders.{$this->shop->id}.view"]);
    foreach ($shopReports as $url) {
        get($url)->assertOk()->assertInertia(fn ($page) => $page->where('can_export', false)->etc());
    }

    actingAsUserWithOnlyPermissions($user, ["accounting.$org->id.view"]);
    foreach ($shopReports as $url) {
        get($url)->assertOk()->assertInertia(fn ($page) => $page->where('can_export', true)->etc());
    }

    foreach ([route('grp.org.reports.sage-invoices', [$org->slug]), route('grp.org.reports.montana-invoices', [$org->slug])] as $url) {
        get($url)->assertOk()->assertInertia(fn ($page) => $page->where('can_export', true)->etc());
    }
});

test('accounting pages follow the overview, accounting module or shop they are opened from, INI-076', function () {
    $org  = $this->organisation;
    $shop = $this->shop;
    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    $accountingPages = [
        route('grp.org.accounting.deleted_invoices.index', [$org->slug]),
        route('grp.org.accounting.invoice-categories.index', [$org->slug]),
        route('grp.org.accounting.payments.methods.index', [$org->slug]),
    ];
    $shopPages = [
        route('grp.org.shops.show.dashboard.invoices.deleted.index', [$org->slug, $shop->slug]),
        route('grp.org.shops.show.dashboard.payments.accounting.payments.methods.index', [$org->slug, $shop->slug]),
        route('grp.org.shops.show.dashboard.payments.accounting.accounts.index', [$org->slug, $shop->slug]),
        route('grp.org.shops.show.dashboard.payments.accounting.top_ups.index', [$org->slug, $shop->slug]),
    ];
    $orgOverview   = [route('grp.org.overview.invoices.index', [$org->slug]), route('grp.org.overview.changelog.index', [$org->slug])];
    $groupOverview = [route('grp.overview.accounting.deleted_invoices.index')];

    actingAsUserWithOnlyPermissions($user, ["products.$shop->id.view"]);
    foreach ([...$accountingPages, ...$shopPages, ...$orgOverview, ...$groupOverview] as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["accounting.$org->id.view"]);
    foreach ([...$accountingPages, ...$shopPages] as $url) {
        get($url)->assertOk();
    }
    foreach ([...$orgOverview, ...$groupOverview] as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["orders.$shop->id.view"]);
    foreach ($shopPages as $url) {
        get($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["org-reports.$org->id"]);
    foreach ($orgOverview as $url) {
        get($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ['group-overview']);
    foreach ($groupOverview as $url) {
        get($url)->assertOk();
    }
});

test('cost of goods sold report splits an Aurora pick across shops by revenue and reports its margin, HELP-4274', function () {
    require_once __DIR__.'/../Support/InventoryHelpers.php';

    [$orgStock, $location] = \Tests\Feature\costFixStockInLocation($this->group, $this->organisation, 'COGS-'.Str::random(6));

    $product            = StoreProduct::make()->action($this->shop, array_merge(Product::factory()->definition(), [
        'trade_units' => [['id' => $this->tradeUnit1->id, 'quantity' => 1]],
        'price'       => 100,
        'unit'        => 'unit',
    ]));
    $invoice            = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    $invoiceTransaction = StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 10,
        'gross_amount'    => 1000,
        'net_amount'      => 1000,
    ]);
    DB::table('invoice_transactions')->where('id', $invoiceTransaction->id)->update(['date' => '2001-03-15']);
    DB::table('invoice_transaction_has_org_stocks')->where('invoice_transaction_id', $invoiceTransaction->id)->delete();
    DB::table('invoice_transaction_has_org_stocks')->insert([
        'invoice_transaction_id' => $invoiceTransaction->id,
        'org_stock_id'           => $orgStock->id,
        'org_stock_family_id'    => $orgStock->org_stock_family_id,
        'net_amount'             => 1000,
        'org_net_amount'         => 1000,
        'grp_net_amount'         => 1000,
    ]);

    \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::make()->action($orgStock, $location, [
        'quantity' => -4,
        'type'     => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PICKED,
    ]);
    DB::table('org_stock_movements')->where('org_stock_id', $orgStock->id)->where('type', 'picked')
        ->update(['date' => '2001-03-10', 'org_amount' => -400, 'parent_type' => null, 'parent_id' => null]);

    $rows = (new \App\Exports\Reports\CostOfGoodsSoldExport($this->organisation->id, '2001-03-01', '2001-03-31'))->collection()
        ->filter(fn ($row) => $row->shop === $this->shop->code)
        ->map(fn ($row) => (new \App\Exports\Reports\CostOfGoodsSoldExport($this->organisation->id, '2001-03-01', '2001-03-31'))->map($row))
        ->values();

    expect($rows)->toHaveCount(1)
        ->and($rows[0][0])->toBe('2001-03')
        ->and($rows[0][4])->toBe(1000.0)
        ->and($rows[0][5])->toBe(400.0)
        ->and($rows[0][6])->toBe(600.0)
        ->and($rows[0][7])->toBe(60.0)
        ->and($rows[0][8])->toBe(400.0);

    get(route('grp.org.reports.cogs.export', [$this->organisation->slug, 'start_date' => '2001-03-01', 'end_date' => '2001-03-31']))->assertOk();
    get(route('grp.org.reports.cogs', [$this->organisation->slug]))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Org/Reports/CostOfGoodsSoldReport'));
});

test('cost of goods sold by product costs each sale line from its picks, estimates what they miss and keeps uncostable lines out of the margin, HELP-5112', function () {
    require_once __DIR__.'/../Support/InventoryHelpers.php';
    require_once __DIR__.'/../Support/ProductionHelpers.php';

    $suffix     = strtoupper(Str::random(5));
    $production = \App\Models\Production\Production::where('organisation_id', $this->organisation->id)->orderBy('id')->first()
        ?? \App\Actions\Production\Production\StoreProduction::make()->action($this->organisation, ['code' => 'P'.$suffix, 'name' => 'HELP-5112']);
    $task       = \Tests\Feature\stepTestManufactureTask($production);
    $material   = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, [
        'type'        => \App\Enums\Production\RawMaterial\RawMaterialTypeEnum::CONSUMABLE->value,
        'code'        => 'RM'.$suffix,
        'description' => 'HELP-5112 material',
        'unit'        => \App\Enums\Production\RawMaterial\RawMaterialUnitEnum::UNIT->value,
        'unit_cost'   => 3,
    ]);

    $sko = function (string $code, float $stockValue, ?float $materialPerUnit = null) use ($suffix, $production, $task, $material) {
        [$orgStock, $location] = \Tests\Feature\costFixStockInLocation($this->group, $this->organisation, $code.$suffix);
        $orgStock->update(['sku_value' => $stockValue, 'lpp_per_sku' => $stockValue, 'packed_in' => 1]);
        if ($materialPerUnit !== null) {
            $artefact = \App\Actions\Production\Artefact\StoreArtefact::make()->action($production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code.$suffix, 'name' => $code, 'org_stock_id' => $orgStock->id]);
            $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => 1]]);
            \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action(\App\Models\Production\ArtefactManufactureTask::where('artefact_id', $artefact->id)->first(), ['raw_material_id' => $material->id, 'quantity_per_unit' => $materialPerUnit]);
        }

        return [$orgStock, $location];
    };
    [$bought, $boughtLocation] = $sko('BUY', 60);
    [$made, $madeLocation] = $sko('MADE', 4, 1);
    [$notSent] = $sko('NOSEND', 5);
    [$badRecipe] = $sko('BADRCP', 4, 10);

    $product            = StoreProduct::make()->action($this->shop, array_merge(Product::factory()->definition(), [
        'trade_units' => [['id' => $this->tradeUnit1->id, 'quantity' => 1]],
        'price'       => 160,
        'unit'        => 'unit',
    ]));
    $customer           = createCustomer($this->shop);
    $invoice            = StoreInvoice::make()->action($customer, Invoice::factory()->definition());
    $invoiceTransaction = StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 10,
        'gross_amount'    => 1600,
        'net_amount'      => 1600,
    ]);

    $common        = ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'shop_id' => $this->shop->id];
    $transactionId = DB::table('transactions')->insertGetId($common + [
        'customer_id' => $customer->id, 'tax_category_id' => $invoice->tax_category_id, 'date' => '2001-05-10', 'data' => '{}',
        'quantity_ordered' => 10, 'quantity_dispatched' => 10, 'grp_net_amount' => 1600, 'model_type' => 'Product', 'model_id' => $product->id,
    ]);
    DB::table('invoice_transactions')->where('id', $invoiceTransaction->id)->update(['date' => '2001-05-15', 'transaction_id' => $transactionId]);
    DB::table('invoice_transaction_has_org_stocks')->where('invoice_transaction_id', $invoiceTransaction->id)->delete();
    foreach ([[$bought, 1000], [$made, 100], [$notSent, 300], [$badRecipe, 200]] as [$orgStock, $revenue]) {
        DB::table('invoice_transaction_has_org_stocks')->insert([
            'invoice_transaction_id' => $invoiceTransaction->id,
            'org_stock_id'           => $orgStock->id,
            'org_stock_family_id'    => $orgStock->org_stock_family_id,
            'net_amount'             => $revenue,
            'org_net_amount'         => $revenue,
            'grp_net_amount'         => $revenue,
        ]);
    }

    $deliveryNoteId = DB::table('delivery_notes')->insertGetId($common + [
        'slug' => 'dn-'.Str::lower($suffix), 'reference' => 'DN-'.$suffix, 'type' => 'order', 'state' => 'dispatched', 'warehouse_id' => $boughtLocation->warehouse_id,
        'customer_id' => $customer->id, 'date' => '2001-05-12', 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ([$bought, $made, $badRecipe] as $orgStock) {
        DB::table('delivery_note_items')->insert($common + [
            'delivery_note_id' => $deliveryNoteId, 'transaction_id' => $transactionId, 'org_stock_id' => $orgStock->id,
            'quantity_required' => 10, 'quantity_dispatched' => 10, 'state' => 'dispatched', 'data' => '{}',
        ]);
    }

    \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::make()->action($bought, $boughtLocation, [
        'quantity' => -4,
        'type'     => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PICKED,
    ]);
    DB::table('org_stock_movements')->where('org_stock_id', $bought->id)->where('type', 'picked')
        ->update(['date' => '2001-05-11', 'org_amount' => -200, 'parent_type' => null, 'parent_id' => null]);

    $productRows = (new \App\Exports\Reports\CostOfGoodsSoldByProductExport($this->organisation->id, '2001-05-01', '2001-05-31'))->queryProductRows()
        ->where('product_code', $product->code)->values();
    $sheet       = fn (string $groupBy) => new \App\Exports\Reports\CostOfGoodsSoldByProductExport($this->organisation->id, '2001-05-01', '2001-05-31', $groupBy, $productRows);
    $mapped      = fn (string $groupBy) => $sheet($groupBy)->collection()->map(fn ($row) => $sheet($groupBy)->map($row))->values()->all();
    $metrics     = [1600.0, 1300.0, 0.0, 580.0, 580.0, 720.0, 55.4, 300.0, 1100.0, 530.0, 51.8, 500.0];

    expect($mapped('month'))->toBe([['2001-05', ...$metrics]])
        ->and($mapped('family'))->toBe([['2001-05', $this->shop->code, $productRows[0]->family_code, ...$metrics]])
        ->and($mapped('product'))->toBe([[$this->shop->code, $productRows[0]->family_code, $product->code, $product->name, ...$metrics]]);

    $toFix = (new \App\Exports\Reports\CostOfGoodsSoldCostsToFixExport($this->organisation->id, '2001-05-01', '2001-05-31'))->collection()
        ->whereIn('code', [$bought->code, $made->code, $notSent->code, $badRecipe->code]);
    expect($toFix->pluck('issue', 'code')->all())->toBe([$badRecipe->code => 'recipe_out_of_range']);

    DB::table('raw_materials')->where('id', $material->id)->update(['unit_cost' => 0]);
    $materialToFix = (new \App\Exports\Reports\CostOfGoodsSoldCostsToFixExport($this->organisation->id, '2001-05-01', '2001-05-31'))->collection()->firstWhere('code', $material->code);
    expect($materialToFix->name)->toBe('HELP-5112 material')->and($materialToFix->issue)->toBe('no_cost');

    \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::make()->action($made, $madeLocation, [
        'quantity' => -10,
        'type'     => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PICKED,
    ]);
    $madeDeliveryNoteItemId = DB::table('delivery_note_items')->where('delivery_note_id', $deliveryNoteId)->where('org_stock_id', $made->id)->value('id');
    DB::table('org_stock_movements')->where('org_stock_id', $made->id)->where('type', 'picked')->update([
        'date' => '2001-05-12', 'org_amount' => -45, 'parent_type' => 'DeliveryNote', 'parent_id' => $deliveryNoteId,
        'data' => json_encode(['rebuilt' => \App\Actions\Maintenance\Inventory\OrgStockMovement\RebuildMissingPickedOrgStockMovements::MARKER, 'delivery_note_item_id' => $madeDeliveryNoteItemId]),
    ]);
    $byMonth = new \App\Exports\Reports\CostOfGoodsSoldByProductExport($this->organisation->id, '2001-05-01', '2001-05-31', 'month', (new \App\Exports\Reports\CostOfGoodsSoldByProductExport($this->organisation->id, '2001-05-01', '2001-05-31'))->queryProductRows()
        ->where('product_code', $product->code)->values());
    expect($byMonth->collection()->map(fn ($row) => $byMonth->map($row))->values()->all())->toBe([['2001-05', 1600.0, 1300.0, 45.0, 540.0, 585.0, 715.0, 55.0, 300.0, 1000.0, 500.0, 50.0, 600.0]]);

    get(route('grp.org.reports.cogs.margin_export', [$this->organisation->slug, 'start_date' => '2001-05-01', 'end_date' => '2001-05-31']))->assertOk();
});

test('services to partner invoice category takes partner invoices whose lines are all services, judged by the order lines until the invoice has its own', function () {
    $invoiceCategory = StoreInvoiceCategory::make()->action($this->organisation, [
        'name'        => 'Services to partners',
        'state'       => InvoiceCategoryStateEnum::ACTIVE,
        'type'        => InvoiceCategoryTypeEnum::SERVICES_TO_PARTNER,
        'currency_id' => $this->organisation->currency_id,
        'priority'    => 10000,
    ]);

    $service = \App\Actions\Billables\Service\StoreService::make()->action($this->shop, [
        'price' => 250,
        'unit'  => 'job',
        'code'  => 'PARTNER-SER-'.uniqid(),
        'name'  => 'Partner recharge',
        'state' => \App\Enums\Billables\Service\ServiceStateEnum::ACTIVE,
    ]);
    $product = createProduct($this->shop)[1];

    $customer = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    DB::table('customers')->where('shop_id', $this->shop->id)->where('as_organisation_id', $this->organisation->id)->update(['as_organisation_id' => null]);
    DB::table('customers')->where('id', $customer->id)->update(['as_organisation_id' => $this->organisation->id]);
    $customer->refresh();

    $categoriser = CategoriseInvoice::make();

    $order = StoreOrder::make()->action($customer, []);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $service->historicAsset, ['quantity_ordered' => 1, 'gross_amount' => 250, 'net_amount' => 250]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, ['quantity_ordered' => 0, 'gross_amount' => 0, 'net_amount' => 0]);
    expect($categoriser->getInvoiceCategory($order->refresh())?->id)->toBe($invoiceCategory->id);

    $invoice = StoreInvoice::make()->action($order, Invoice::factory()->definition());
    expect($invoice->as_organisation_id)->toBe($this->organisation->id)
        ->and($invoice->invoice_category_id)->toBe($invoiceCategory->id);

    $mixedOrder = StoreOrder::make()->action($customer, []);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($mixedOrder, $service->historicAsset, ['quantity_ordered' => 1, 'gross_amount' => 250, 'net_amount' => 250]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($mixedOrder, $product->historicAsset, ['quantity_ordered' => 2, 'gross_amount' => 20, 'net_amount' => 20]);
    expect($categoriser->getInvoiceCategory($mixedOrder->refresh())?->id)->not->toBe($invoiceCategory->id);

    DB::table('customers')->where('id', $customer->id)->update(['as_organisation_id' => null]);
    $notPartnerOrder = StoreOrder::make()->action($customer->refresh(), []);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($notPartnerOrder, $service->historicAsset, ['quantity_ordered' => 1, 'gross_amount' => 250, 'net_amount' => 250]);
    expect($categoriser->getInvoiceCategory($notPartnerOrder->refresh())?->id)->not->toBe($invoiceCategory->id);

    $invoiceCategory->update(['state' => InvoiceCategoryStateEnum::CLOSED]);
});

test('an organisation lists the countries it sends Peppol e-invoices to', function () {
    $originalSettings = $this->organisation->settings;

    try {
        \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['e_invoice_countries' => ['SK', 'SK']]);
        expect(data_get($this->organisation->fresh()->settings, 'e_invoicing.countries'))->toBe(['SK']);

        expect(fn () => \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->fresh(), ['e_invoice_countries' => ['XX']]))
            ->toThrow(Illuminate\Validation\ValidationException::class);

        \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->fresh(), ['e_invoice_countries' => []]);
        expect(data_get($this->organisation->fresh()->settings, 'e_invoicing.countries'))->toBeEmpty();
    } finally {
        $this->organisation->update(['settings' => $originalSettings]);
    }
});

test('the reports index shows the cached report counts at once and refreshes them after the response', function () {
    $org  = $this->organisation;
    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
    actingAsUserWithOnlyPermissions($user, ["org-reports.$org->id"]);

    $key   = 'reports-index-counts:'.$org->id;
    $stale = [
        'intrastat_exports'  => 7001,
        'intrastat_imports'  => 7002,
        'sage_invoices'      => 7003,
        'montana_invoices'   => 7004,
        'picker_performance' => 7005,
        'packer_performance' => 7006,
    ];
    \Illuminate\Support\Facades\Cache::put($key, $stale, 7 * 86400);
    \Illuminate\Support\Facades\Cache::put('illuminate:cache:flexible:created:'.$key, now()->subHours(2)->getTimestamp(), 7 * 86400);

    get(route('grp.org.reports.index', [$org->slug]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('dashboard_stats.widgets.components.0.data.data.Reports.data.0.count', 7001)->etc());

    $refreshed = \Illuminate\Support\Facades\Cache::get($key);
    expect($refreshed)->toHaveKeys(array_keys($stale))
        ->and($refreshed['intrastat_exports'])->not->toBe(7001)
        ->and($refreshed['packer_performance'])->not->toBe(7006);
});

test('invoices export has the invoices of the organisation only', function () {
    $otherOrganisation = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        ...\App\Models\SysAdmin\Organisation::factory()->definition(),
        'code' => 'ix'.rand(1000, 9999),
        'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
    ]);
    $otherShop    = StoreShop::run($otherOrganisation, Shop::factory()->definition());
    $invoice      = StoreInvoice::make()->action(createCustomer($this->shop), Invoice::factory()->definition());
    $otherInvoice = StoreInvoice::make()->action(createCustomer($otherShop), Invoice::factory()->definition());

    DB::table('invoices')->where('id', $invoice->id)->update(['org_exchange' => 1.25, 'net_amount' => 101.5, 'total_amount' => 121.8, 'payment_amount' => 60.9]);

    expect($otherInvoice->organisation_id)->toBe($otherOrganisation->id);

    $csv = get(route('grp.org.accounting.invoices.export', [$this->organisation->slug, 'type' => 'csv']))->assertOk()->getFile()->getContent();

    expect($csv)->toContain('"'.$invoice->slug.'"')
        ->not->toContain('"'.$otherInvoice->slug.'"')
        ->and(collect(explode("\n", $csv))->first(fn (string $line) => str_contains($line, '"'.$invoice->slug.'"')))->toMatch('/"1\.250*","101\.50?","121\.80?","60\.90?"/');

    get(route('grp.org.accounting.invoices.export', [$this->organisation->slug, 'type' => 'xlsx']))->assertOk();
});
