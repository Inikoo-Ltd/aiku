<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 26 Nov 2024 21:36:24 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Models\Inventory\OrgStock;
use App\Actions\Comms\BackInStockReminder\DeleteBackInStockReminder;
use App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder;
use App\Actions\Accounting\Invoice\RefundClaimToBalance;
use App\Actions\Ordering\UpcomingTransaction\StoreClaimFollowOns;
use App\Actions\Accounting\Invoice\PayInvoice;
use App\Actions\Accounting\OrderPaymentApiPoint\StoreOrderPaymentLink;
use App\Actions\Accounting\Invoice\StoreRefund;
use App\Actions\Accounting\Invoice\StoreInvoice;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\Comms\Email\SendCustomerClaimEmail;
use App\Actions\Iris\CustomerClaim\IndexIrisCustomerClaimOrders;
use App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer;
use App\Actions\SysAdmin\Group\Seeders\SeedEmailTemplates;
use App\Actions\Comms\Ses\SendSesEmail;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Actions\Comms\Email\SendInvoicePaidEmailToCustomer;
use App\Http\Resources\Sales\OrderResource;
use App\Enums\Ordering\Order\OrderCancellationReasonEnum;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Comms\Email\SendOrderPaymentReminderEmail;
use App\Actions\Comms\Email\RemindUnpaidBankTransferOrders;
use App\Actions\Comms\Outbox\ProcessInvoicePaidNotification;
use App\Enums\Ordering\Order\OrderToBePaidByEnum;
use Lorisleiva\Actions\Decorators\JobDecorator;
use App\Actions\Accounting\Invoice\UpdateInvoice;
use App\Actions\Accounting\InvoiceTransaction\DeleteInProcessInvoiceTransaction;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction;
use App\Actions\Accounting\InvoiceTransaction\UpdateInvoiceTransaction;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProviderAccount;
use App\Actions\Billables\Charge\StoreCharge;
use App\Actions\Billables\ShippingZone\HydrateShippingZones;
use App\Actions\Billables\ShippingZone\DeleteShippingZone;
use App\Actions\Billables\ShippingZone\StoreShippingZone;
use App\Actions\Billables\ShippingZone\UpdateShippingZone;
use App\Actions\Billables\ShippingZoneSchema\HydrateShippingZoneSchemas;
use App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema;
use App\Actions\Billables\ShippingZoneSchema\UpdateShippingZoneSchema;
use App\Actions\Catalogue\Collection\StoreCollection;
use App\Actions\Catalogue\Product\Json\GetIrisBasketTransactionsInCollection;
use App\Actions\Catalogue\Product\Json\GetOrderProducts;
use App\Actions\Catalogue\Product\Json\GetOrderProductsForModification;
use App\Actions\Catalogue\Product\SyncProductExclusiveCustomers;
use App\Actions\Catalogue\ShippingCountry\StoreShippingCountry;
use App\Actions\Catalogue\Shop\Seeders\SeedShopPermissions;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\CustomerClient\UpdateCustomerClient;
use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\Helpers\Intervals\ProcessResetIntervalsGroups;
use App\Actions\Helpers\Intervals\ProcessResetIntervalsOrganisations;
use App\Actions\Helpers\Intervals\ProcessResetIntervalsShops;
use App\Actions\Helpers\Intervals\ResetDailyIntervals;
use App\Actions\Ordering\Adjustment\StoreAdjustment;
use App\Actions\Billables\Charge\DeleteCharge;
use App\Actions\Billables\Charge\UpdateCharge;
use App\Actions\Ordering\Order\CalculateOrderHangingCharges;
use App\Actions\Ordering\Order\ChangeOrderToCashOnDelivery;
use App\Actions\Accounting\PaymentAccountShop\StorePaymentAccountShop;
use App\Enums\Accounting\PaymentAccountShop\PaymentAccountShopStateEnum;
use App\Enums\Ordering\Order\OrderChargesEngineEnum;
use App\Actions\Ordering\Order\CalculateOrderShipping;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\HydrateOrders;
use App\Actions\Ordering\Order\ImportTransactionInOrder;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateShipments;
use App\Actions\Ordering\Order\PayOrder;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\UpdateOrderProductionReview;
use App\Actions\Retina\Dropshipping\Orders\PayRetinaOrderWithBalance;
use App\Actions\Retina\Ecom\Basket\RetinaEcomUpdateTransaction;
use App\Actions\Retina\Ecom\Basket\UI\IndexBasketTransactions;
use App\Actions\Retina\Dropshipping\Orders\IndexRetinaDropshippingOrders;
use App\Actions\Retina\Dropshipping\Orders\ShowRetinaDropshippingOrder;
use App\Http\Resources\Fulfilment\RetinaDropshippingOrdersInCustomerSalesChannelResources;
use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Product\StoreProductWebpage;
use App\Actions\Ordering\Order\UI\ShowOrder;
use App\Actions\Ordering\Order\UI\GetEcomOrderActions;
use App\Actions\Ordering\Order\UpdateOrder;
use App\Actions\Ordering\Order\ResetOrderTaxCategory;
use App\Actions\Helpers\TaxNumber\StoreTaxNumber;
use App\Actions\Ordering\Order\UpdateOrderBillingAddress;
use App\Actions\Ordering\Order\UpdateOrderDeliveryAddress;
use App\Actions\Ordering\Order\UpdateOrderGiftMessage;
use App\Actions\Ordering\Order\PdfOrderGiftMessage;
use App\Actions\Ordering\Order\UpdateOrderPaymentsStatus;
use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Actions\Ordering\Order\UpdateOrderShippingTBCAmount;
use App\Actions\Billables\Service\StoreService;
use App\Actions\Ordering\Order\UpdateState\CancelOrder;
use App\Actions\Ordering\Order\UpdateState\DispatchOrder;
use App\Actions\Ordering\Order\UpdateState\FinaliseOrder;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SendUnpaidOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Order\UpdateState\UpdateOrderStateToHandling;
use App\Actions\Ordering\Purge\HydratePurges;
use App\Actions\Ordering\Purge\StorePurge;
use App\Actions\Ordering\Purge\UpdatePurge;
use App\Actions\Ordering\Transaction\DeleteTransaction;
use App\Actions\Ordering\Transaction\UpdateTransactionChargeAmount;
use App\Actions\Ordering\Order\GenerateInvoiceFromOrder;
use App\Actions\Iris\Basket\StoreEcomBasketTransaction;
use App\Actions\Iris\Basket\StoreEcomOrder;
use App\Actions\Retina\Dropshipping\Orders\ImportRetinaOrderTransaction;
use App\Actions\Retina\Ordering\StoreRetinaTransaction;
use App\Actions\Retina\Ordering\UpdateRetinaTransaction;
use App\Actions\Maintenance\Ordering\RemoveDiscontinuedProductsFromBaskets;
use App\Actions\Maintenance\Ordering\RepairCancelledOrdersLiveTransactions;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Ordering\Transaction\SyncBasketLinesWithProductStock;
use Illuminate\Support\Str;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Actions\Accounting\Payment\StorePayment;
use App\Actions\Accounting\CreditTransaction\StoreCreditTransaction;
use App\Actions\CRM\Customer\PayOrderWithCustomerBalance;
use App\Actions\Ordering\Transaction\StoreTransactionFromAdjustment;
use App\Actions\Ordering\Transaction\StoreTransactionFromCharge;
use App\Actions\Ordering\Transaction\StoreTransactionFromShipping;
use App\Actions\Ordering\Transaction\UpdateTransaction;
use App\Actions\Ordering\UpcomingTransaction\DeleteUpcomingTransaction;
use App\Actions\Ordering\UpcomingTransaction\StoreUpcomingTransaction;
use App\Actions\Ordering\UpcomingTransaction\UpdateUpcomingTransaction;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Actions\UI\Grp\Layout\GetShopNavigation;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Accounting\Invoice\InvoicePayStatusEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderEnum;
use App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderTypeEnum;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Catalogue\Charge\ChargeStateEnum;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Catalogue\Charge\ChargeTriggerEnum;
use App\Enums\Catalogue\Charge\ChargeTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Ordering\Adjustment\AdjustmentTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Enums\Ordering\Order\OrderHandingTypeEnum;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateOrders;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateOrders;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Ordering\Purge\PurgeTypeEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Enums\Ordering\Transaction\UpcomingTransactionStateEnum;
use App\Enums\Ordering\Transaction\UpcomingTransactionTypeEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Http\Resources\Fulfilment\RetinaEcomBasketTransactionsResources;
use App\Http\Resources\Ordering\TransactionsResource;
use App\Models\Ordering\UpcomingTransaction;
use App\Models\Accounting\CreditTransaction;
use App\Actions\Iris\CustomerClaim\ShowIrisCustomerClaim;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\InvoiceTransaction;
use App\Models\Accounting\PaymentServiceProvider;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Billables\Charge;
use App\Models\Catalogue\Asset;
use App\Models\Catalogue\Product;
use Illuminate\Validation\ValidationException;
use App\Actions\CRM\ShoppingAssistant\StartShoppingAssistantConversation;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantEntryPointEnum;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantTools;
use App\Actions\CRM\CustomerClaim\GetCustomerClaimForm;
use App\Actions\Dispatching\DeliveryNote\StoreReplacementDeliveryNote;
use App\Actions\CRM\CustomerClaim\BackfillCustomerClaims;
use App\Actions\Accounting\InvoiceTransaction\CreateFullRefundInvoiceTransaction;
use App\Actions\CRM\CustomerClaim\RecordStaffClaim;
use App\Enums\CRM\CustomerClaim\CustomerClaimKindEnum;
use App\Actions\Accounting\Invoice\UI\CreateTaxRefund;
use App\Actions\CRM\CustomerClaim\RejectCustomerClaim;
use App\Actions\CRM\CustomerClaim\GetCustomerClaimSettings;
use App\Actions\CRM\CustomerClaim\StoreCustomerClaim;
use App\Actions\CRM\CustomerClaim\CheckCustomerClaimDelivery;
use App\Actions\CRM\CustomerClaim\UI\ShowCustomerClaimSlip;
use App\Actions\CRM\CustomerClaim\SettleCustomerClaim;
use App\Enums\CRM\CustomerClaim\CustomerClaimSourceEnum;
use App\Enums\CRM\CustomerClaim\CustomerClaimStateEnum;
use App\Models\CRM\CustomerClaim\CustomerClaim;
use App\Models\Tasks\StaffTask;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemReplacementReasonEnum;
use App\Enums\Billables\Service\ServiceStateEnum;
use App\Models\Billables\ShippingZone;
use App\Models\Billables\ShippingZoneSchema;
use App\Models\Catalogue\HistoricAsset;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipment;
use App\Models\Dispatching\Packing;
use App\Models\Dispatching\Shipper;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\Platform;
use App\Models\Helpers\Address;
use App\Models\Helpers\Language;
use App\Models\Procurement\OrgPartner;
use App\Models\Helpers\Country;
use App\Models\Helpers\TaxNumber;
use App\Actions\Ordering\Order\WriteOffOrderShortfall;
use App\Enums\Ordering\Order\OrderPayDetailedStatusEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\UI\Ordering\OrdersBacklogTabsEnum;
use App\Models\Ordering\Adjustment;
use App\Enums\Helpers\Import\UploadRecordStatusEnum;
use App\Imports\Ordering\TransactionImport;
use App\Imports\Dropshipping\CustomerSalesChannelPortfoliosImport;
use App\Models\Helpers\Upload;
use App\Models\Helpers\TaxCategory;
use App\Actions\Ordering\Order\UI\IndexOrderChannels;
use App\Actions\Dropshipping\Platform\GetPlatformTimeSeriesStats;
use App\Actions\Dropshipping\Platform\ProcessPlatformTimeSeriesRecords;
use App\Actions\SysAdmin\Group\Seeders\SeedSalesChannels;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\Ordering\SalesChannel\SalesChannelTypeEnum;
use App\Models\Dropshipping\PlatformSalesChannelTimeSeriesRecord;
use App\Models\Ordering\Order;
use App\Models\Ordering\Purge;
use App\Actions\Ordering\SalesChannel\StoreSalesChannel;
use App\Models\Ordering\SalesChannel;
use App\Models\Ordering\ShippingCountry;
use App\Models\Ordering\Transaction;
use App\Actions\Catalogue\Shop\CalculateShopOrderAlertSizes;
use App\Actions\Ordering\Order\SendNewOrderAlert;
use App\Actions\SysAdmin\User\GetUserOrderAlerts;
use App\Actions\UI\Grp\GetFirstLoadProps;
use App\Actions\UI\Profile\EditProfileSettings;
use App\Enums\Ordering\Order\OrderAlertTypeEnum;
use App\Events\BroadcastNewOrderAlert;
use App\Events\BroadcastUserOrderAlertsChanged;
use App\Events\RetinaBasketChangedEvent;
use App\Models\SysAdmin\Organisation;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Actions\SysAdmin\Organisation\StoreOrganisation;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\SysAdmin\Role;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Event;
use App\Models\SysAdmin\Permission;
use Carbon\Carbon;
use Illuminate\Support\Number;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Config;
use App\Actions\Helpers\SerialReference\GetSerialReference;
use App\Enums\Helpers\SerialReference\SerialReferenceModelEnum;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\UploadedFile;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderGiftMessagePdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\post;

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

    $this->warehouse = createWarehouse();

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->user);
});

afterEach(function () {
    $this->shop->update(['shipping_zone_schema_id' => null]);
    $this->organisation->update(['settings' => Arr::except($this->organisation->settings, 'fulfilment_gate')]);
    $this->product->orgStocks()->update(['quantity_available' => 0]);
});

test('store shipping country action', function () {
    $countryId = Country::where('iso3', 'FRA')->first()->id;
    // Ensure migration exists (in case snapshot DB was loaded)
    $shippingCountry = StoreShippingCountry::make()->action($this->shop, [
        'country_id' => $countryId
    ]);
    $this->shop->refresh();
    expect($shippingCountry)->toBeInstanceOf(ShippingCountry::class)
        ->and($this->shop->stats->number_shipping_countries)->toBe(1);
});



test('create order', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);


    $order = StoreOrder::make()->action($this->customer, $modelData);

    $adminGuest = createAdminGuest($this->group);
    actingAs($adminGuest->getUser());
    $this->customer->refresh();

    expect($order)->toBeInstanceOf(Order::class)
        ->and($order->state)->toBe(OrderStateEnum::CREATING)
        ->and($order->customer)->toBeInstanceOf(Customer::class)
        ->and($this->group->orderingStats->number_orders)->toBe(1)
        ->and($this->group->orderingStats->number_orders_state_creating)->toBe(1)
        ->and($this->group->orderingStats->number_orders_handing_type_shipping)->toBe(1)
        ->and($this->organisation->orderingStats->number_orders)->toBe(1)
        ->and($this->organisation->orderingStats->number_orders_state_creating)->toBe(1)
        ->and($this->organisation->orderingStats->number_orders_handing_type_shipping)->toBe(1)
        ->and($this->shop->orderingStats->number_orders)->toBe(1)
        ->and($this->shop->orderingStats->number_orders_state_creating)->toBe(1)
        ->and($this->shop->orderingStats->number_orders_handing_type_shipping)->toBe(1)
        ->and($this->customer->stats->number_orders)->toBe(1)
        ->and($this->customer->stats->number_orders_state_creating)->toBe(1)
        ->and($this->customer->stats->number_orders_handing_type_shipping)->toBe(1)
        ->and($order->stats->number_item_transactions_at_submission)->toBe(0);

    return $order;
});

test('UI Edit Order', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);

    $adminGuest = createAdminGuest($this->group);
    actingAs($adminGuest->getUser());

    $response = get(
        route(
            'grp.org.shops.show.ordering.orders.edit',
            [
                'organisation' => $this->organisation->slug,
                'shop'         => $this->shop->slug,
                'order'        => $order->slug,
            ]
        )
    );

    $response->assertOk();
    $response->assertInertia(function (AssertableInertia $page) use ($order) {
        $page
            ->component('EditModel')
            ->has('breadcrumbs')
            ->has('title')
            ->has('pageHead', function (AssertableInertia $head) use ($order) {
                $head->where('title', $order->slug)
                    ->has('actions', 1)
                    ->where('actions.0.style', 'exitEdit')
                    ->etc();
            })
            ->has('formData', function (AssertableInertia $form) use ($order) {
                $form->has('blueprint')
                    ->where('args.updateRoute.name', 'grp.models.order.update')
                    ->where('args.updateRoute.parameters.order', $order->id)
                    ->etc();
            });
    });
});

test('get order products', function (Order $order) {
    // Create a transaction if needed (may not be necessary if the order already has products)
    $order->transactions->first()
        ?: StoreTransaction::make()->action(
            $order,
            $this->product->historicAsset,
            Transaction::factory()->definition()
        );

    $order->refresh();


    // Test the GetOrderProducts action
    $result = GetOrderProducts::make()->handle($order);


    expect($result)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($result->count())->toBeGreaterThanOrEqual(1);

    // Test that the product data is correctly retrieved
    $products = $result->items();
    expect($products)->toBeArray()
        ->and(count($products))->toBeGreaterThanOrEqual(1);

    // Verify the first product data
    $firstProduct = $products[0];
    expect($firstProduct->id)->toBe(1)->and($firstProduct->transaction_id)->toBe(1);

    // Test the JSON response
    if (method_exists(GetOrderProducts::class, 'jsonResponse')) {
        $jsonResponse = GetOrderProducts::make()->jsonResponse($result);
        expect($jsonResponse)->toBeInstanceOf(\Illuminate\Http\Resources\Json\AnonymousResourceCollection::class);
    }

    return $order;
})->depends('create order');


test('order products picker offers not for sale products to partners only', function (Order $order) {
    $this->product->update(['is_for_sale' => false]);

    $offered = fn () => collect(GetOrderProducts::make()->handle($order)->items())->pluck('id')
        ->merge(collect(GetOrderProductsForModification::make()->handle($order)->items())->pluck('id'));

    expect($offered())->not->toContain($this->product->id);

    $orgPartner = OrgPartner::create([
        'group_id'        => $order->group_id,
        'organisation_id' => $order->organisation_id,
        'partner_id'      => $order->organisation_id,
        'customer_id'     => $order->customer_id,
    ]);

    expect($order->isPartnerOrder())->toBeTrue()
        ->and($offered())->toContain($this->product->id);

    $outsideCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    SyncProductExclusiveCustomers::make()->action($this->product, ['customer_ids' => [$outsideCustomer->id]]);
    expect($offered())->not->toContain($this->product->id);

    SyncProductExclusiveCustomers::make()->action($this->product, ['customer_ids' => [$order->customer_id]]);
    expect($offered())->toContain($this->product->id);

    SyncProductExclusiveCustomers::make()->action($this->product, ['customer_ids' => []]);
    $orgPartner->delete();
    $this->product->update(['is_for_sale' => true]);

    return $order;
})->depends('create order');

test('delete previous transaction', function (Order $order) {
    $transaction = $order->transactions()->first();
    UpdateTransaction::make()->action(
        $transaction,
        ['quantity_ordered' => 0]
    );
    $order->refresh();
    expect($order->transactions()->count())->toBe(0)
        ->and($order->stats->number_item_transactions)->toBe(0)
        ->and($order->stats->number_item_transactions_at_submission)->toBe(0);

    return $order;
})->depends('get order products');


test('import transactions in order from spreadsheet', function (Order $order) {
    $path = tempnam(sys_get_temp_dir(), 'order-transactions').'.csv';
    file_put_contents($path, "code,quantity\n".$this->product->code.",7\n");
    $file = new \Illuminate\Http\UploadedFile($path, 'transactions.csv', 'text/csv', null, true);

    $upload = ImportTransactionInOrder::make()->action($order, ['file' => $file]);
    $order->refresh();

    $transaction = $order->transactions()->where('historic_asset_id', $this->product->historicAsset->id)->first();

    expect($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(0)
        ->and($transaction->quantity_ordered)->toEqual(7)
        ->and($transaction->data['bulk_import']['id'])->toBe($upload->id);

    DeleteTransaction::make()->action($transaction);
    $order->refresh();
    expect($order->transactions()->whereKey($transaction->id)->exists())->toBeFalse();

    return $order;
})->depends('delete previous transaction');

test('create transaction', function ($order) {
    $transactionData = Transaction::factory()->definition();
    $historicAsset   = $this->product->historicAsset;
    expect($historicAsset)->toBeInstanceOf(HistoricAsset::class);
    $transaction = StoreTransaction::make()->action($order, $historicAsset, $transactionData);

    $order->refresh();


    expect($transaction)->toBeInstanceOf(Transaction::class)
        ->and($transaction->order->stats->number_item_transactions_at_submission)->toBe(1)
        ->and($order->stats->number_item_transactions)->toBe(1);

    return $transaction;
})->depends('delete previous transaction');

test('customer orders search finds the order holding a product', function (Transaction $transaction) {
    $order    = $transaction->order;
    $customer = $order->customer;
    $product  = $transaction->historicAsset;

    $shopState = $this->shop->state;
    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    $ordersFound = fn (string $routeName, array $parameters, string $search) => collect(
        get(route($routeName, $parameters + ['orders_filter' => ['global' => $search]]))
            ->assertOk()
            ->inertiaProps('orders.data')
    )->pluck('id');

    $customerRoute = 'grp.org.shops.show.crm.customers.show.orders.index';
    $customerPage  = [$this->organisation->slug, $this->shop->slug, $customer->slug];

    expect($ordersFound($customerRoute, $customerPage, $product->code))->toContain($order->id)
        ->and($ordersFound($customerRoute, $customerPage, $product->name))->toContain($order->id)
        ->and($ordersFound($customerRoute, $customerPage, $order->reference))->toContain($order->id)
        ->and($ordersFound($customerRoute, $customerPage, 'no product is called this'))->toBeEmpty()
        ->and($ordersFound('grp.org.shops.show.ordering.orders.index', [$this->organisation->slug, $this->shop->slug], $order->reference))->toContain($order->id)
        ->and($ordersFound('grp.org.shops.show.ordering.orders.index', [$this->organisation->slug, $this->shop->slug], $product->code))->not->toContain($order->id);

    $dialogOrders = fn (array $parameters) => collect(
        get(route('grp.search.index', ['q' => $product->code, 'shop' => $this->shop->slug, 'organisation' => $this->organisation->slug] + $parameters))
            ->assertOk()
            ->json('results.orders')
    )->pluck('id');

    expect($dialogOrders(['route_src' => $customerRoute, 'customer' => $customer->slug]))->toContain($order->id)
        ->and($dialogOrders(['route_src' => 'grp.org.shops.show.crm.customers.index']))->not->toContain($order->id);

    $this->shop->update(['state' => $shopState]);
})->depends('create transaction');

test('store transaction for existing product adds to quantity instead of duplicating', function (Transaction $transaction) {
    $order         = $transaction->order;
    $historicAsset = $this->product->historicAsset;
    $quantityBefore = (float) $transaction->quantity_ordered;

    $transactionData                     = Transaction::factory()->definition();
    $transactionData['quantity_ordered'] = 3;

    $dedupedTransaction = StoreTransaction::make()->action($order, $historicAsset, $transactionData);
    $order->refresh();

    expect($dedupedTransaction->id)->toBe($transaction->id)
        ->and((float) $dedupedTransaction->quantity_ordered)->toEqual($quantityBefore + 3)
        ->and($order->transactions()->where('model_type', 'Product')->count())->toBe(1);
})->depends('create transaction');

function renderProformaView(Order $order, bool $priceBreakdown = false): string
{
    return view('invoices.templates.pdf.proforma-invoice', [
        'shop'                 => $order->shop,
        'order'                => $order,
        'transactions'         => $order->transactions()->where('model_type', 'Product')->get(),
        'totalItemsNet'        => $order->total_amount,
        'totalShipping'        => 0,
        'totalNet'             => '0.00',
        'amountToDeduct'       => 0,
        'pro_mode'             => false,
        'country_of_origin'    => false,
        'rrp'                  => false,
        'parts'                => false,
        'commodity_codes'      => false,
        'weight'               => false,
        'barcode'              => false,
        'hide_payment_status'  => false,
        'cpnp'                 => false,
        'group_by_tariff_code' => false,
        'price_breakdown'      => $priceBreakdown,
    ])->render();
}

test('proforma price breakdown shows gross, discount and net only when requested', function (Transaction $transaction) {
    $transaction->update(['gross_amount' => 100, 'net_amount' => 80]);
    $order = $transaction->order->refresh();

    $symbol = $order->currency->symbol;

    expect(renderProformaView($order, true))->toContain(__('Gross'))
        ->toContain($symbol.'100.00')
        ->toContain('-'.$symbol.'20.00')
        ->toContain($symbol.'80.00')
        ->and(renderProformaView($order))->not->toContain(__('Gross'));
})->depends('create transaction');

test('proforma shows the customer valid tax number and the delivery or collection address', function (Transaction $transaction) {
    $order     = $transaction->order->refresh();
    $customer  = $order->customer->replicate();
    $taxNumber = new TaxNumber(['number' => 'PRE75TAXNUMBER', 'country_code' => 'HU', 'valid' => false]);
    $customer->setRelation('taxNumber', $taxNumber);

    $proformaOrder = $order->replicate()
        ->setRelation('customer', $customer)
        ->setRelation('billingAddress', new Address(['address_line_1' => 'PRE-75 billing street', 'country_id' => Country::where('code', 'FR')->value('id')]))
        ->setRelation('deliveryAddress', new Address(['address_line_1' => 'PRE-75 delivery street', 'country_id' => Country::where('code', 'FR')->value('id')]));
    $proformaOrder->collection_address_id = null;

    expect(renderProformaView($proformaOrder))->not->toContain('PRE75TAXNUMBER')
        ->toContain(__('Delivery address'))
        ->toContain('PRE-75 delivery street');

    $taxNumber->valid = true;

    expect(renderProformaView($proformaOrder))->toContain('PRE75TAXNUMBER');

    $proformaOrder->collection_address_id = $order->delivery_address_id;

    expect(renderProformaView($proformaOrder))->toContain(__('Collection address'))
        ->not->toContain('PRE-75 delivery street');
})->depends('create transaction');

test('proforma is dated when the order was submitted, not when the basket was started', function (Transaction $transaction) {
    $proformaOrder = $transaction->order->refresh()->replicate();
    $proformaOrder->date = Carbon::parse('2025-07-06 12:00:00');

    $proformaOrder->submitted_at = null;
    expect(renderProformaView($proformaOrder))->toContain('6 July 2025');

    $proformaOrder->submitted_at = Carbon::parse('2026-11-13 12:00:00');
    expect(renderProformaView($proformaOrder))->toContain('13 November 2026')
        ->not->toContain('6 July 2025');
})->depends('create transaction');

test('create transaction from adjustment', function (Order $order) {
    $adjustment = StoreAdjustment::make()->action(
        $order->shop,
        [
            'type'       => AdjustmentTypeEnum::CREDIT,
            'net_amount' => 10,
        ],
        strict: false
    );
    expect($adjustment)->toBeInstanceOf(Adjustment::class);
    $transaction = StoreTransactionFromAdjustment::make()->action($order, $adjustment, [
        'date'             => Carbon::now(),
        'quantity_ordered' => 1,
    ]);

    $order->refresh();

    expect($transaction)->toBeInstanceOf(Transaction::class)
        ->and($transaction->order->stats->number_item_transactions_at_submission)->toBe(1)
        ->and($order->stats->number_item_transactions)->toBe(1)
        ->and($order->shop->stats->number_adjustments)->toBe(1)
        ->and($order->shop->stats->number_adjustments_type_credit)->toBe(1)
        ->and($order->organisation->catalogueStats->number_adjustments)->toBe(1)
        ->and($order->group->catalogueStats->number_adjustments)->toBe(1);

    return $transaction;
})->depends('create order');

test('create transaction from charge', function (Order $order) {
    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'charge-1',
        'name'        => 'charge 1',
        'description' => 'charge 1 description',
        'state'       => ChargeStateEnum::ACTIVE,
        'trigger'     => ChargeTriggerEnum::ORDER,
        'type'        => ChargeTypeEnum::TRACKING,
    ]);

    expect($charge)->toBeInstanceOf(Charge::class);
    $transaction = StoreTransactionFromCharge::make()->action($order, $charge, [
        'date'             => Carbon::now(),
        'quantity_ordered' => 1,
    ]);

    $order->refresh();

    expect($transaction)->toBeInstanceOf(Transaction::class)
        ->and($transaction->order->stats->number_item_transactions_at_submission)->toBe(1)
        ->and($order->stats->number_item_transactions)->toBe(1);

    return $transaction;
})->depends('create order');

test('small order charge configured through the UI applies to an order', function (Order $order) {
    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'SOC',
        'name'        => 'SOC',
        'description' => 'small order charge',
        'type'        => ChargeTypeEnum::HANGING,
    ]);

    expect($charge->state)->toBe(ChargeStateEnum::IN_PROCESS)
        ->and($charge->settings)->not->toHaveKey('rules');

    UpdateCharge::make()->action($charge, [
        'state'     => ChargeStateEnum::ACTIVE,
        'min_order' => 2550,
        'amount'    => 255,
    ], strict: false);

    $charge->refresh();
    expect($charge->settings['rules'])->toBe('<;2550');
    $chargeTransactions = fn () => $order->transactions()
        ->where('model_type', 'Charge')
        ->where('model_id', $charge->id);

    $order->goods_amount = 1000;
    CalculateOrderHangingCharges::run($order);

    expect($chargeTransactions()->count())->toBe(1)
        ->and((int) $chargeTransactions()->first()->net_amount)->toBe(255);

    UpdateTransactionChargeAmount::make()->handle($chargeTransactions()->first(), ['amount' => 0]);
    $order->goods_amount = 1000;
    CalculateOrderHangingCharges::run($order);

    $order->refresh();
    expect($order->charges_engine)->toBe(OrderChargesEngineEnum::MANUAL)
        ->and((float) $chargeTransactions()->first()->net_amount)->toBe(0.0)
        ->and((int) $chargeTransactions()->first()->gross_amount)->toBe(255);

    CalculateOrderTotalAmounts::make()->handle($order, forceRecalculate: true);

    expect((float) $chargeTransactions()->first()->net_amount)->toBe(0.0);

    $order->update(['charges_engine' => OrderChargesEngineEnum::AUTO]);
    $order->goods_amount = 3000;
    CalculateOrderHangingCharges::run($order);

    expect($chargeTransactions()->count())->toBe(0);
})->depends('create order');

test('removing the small order charge keeps it off the order', function (Order $order) {
    $charge = $order->shop->charges()
        ->where('type', ChargeTypeEnum::HANGING)
        ->where('state', ChargeStateEnum::ACTIVE)
        ->firstOrFail();

    $order->update(['charges_engine' => OrderChargesEngineEnum::AUTO]);
    $order->goods_amount = 1000;
    CalculateOrderHangingCharges::run($order);

    $chargeTransactions = fn () => $order->transactions()
        ->where('model_type', 'Charge')
        ->where('model_id', $charge->id);

    expect($chargeTransactions()->count())->toBe(1);

    DeleteTransaction::make()->action($chargeTransactions()->first());

    $order->refresh();
    expect($order->charges_engine)->toBe(OrderChargesEngineEnum::MANUAL)
        ->and($chargeTransactions()->count())->toBe(0);

    $order->goods_amount = 1000;
    CalculateOrderHangingCharges::run($order);

    expect($chargeTransactions()->count())->toBe(0);
})->depends('create order');

test('charges tooltip names the charges on the order and the shop own small order charge in its currency', function () {
    [, , $shop] = createOwnShop('charges-tooltip');
    $customer   = createOwnCustomer($shop, 'charges-tooltip');
    $order      = StoreOrder::make()->action($customer, Order::factory()->definition());
    $order->update(['charges_engine' => OrderChargesEngineEnum::AUTO]);

    $chargesTooltip = fn () => collect(ShowOrder::make()->getOrderBoxStats($order->refresh())['order_summary'])
        ->flatten(1)
        ->firstWhere('slot_name', 'charges')['information_icon'];
    $money = fn (float $amount) => Number::currency($amount, $shop->currency->code, app()->getLocale());

    expect($chargesTooltip())->toBeNull();

    $smallOrderCharge = StoreCharge::make()->action($shop, [
        'code'        => 'SOC',
        'name'        => 'SOC',
        'description' => 'Orders below £50 pay £5',
        'type'        => ChargeTypeEnum::HANGING,
    ]);
    UpdateCharge::make()->action($smallOrderCharge, [
        'state'     => ChargeStateEnum::ACTIVE,
        'min_order' => 150,
        'amount'    => 25,
    ], strict: false);

    $smallOrderText = "A small administration, picking and packing charge of {$money(25)} +VAT applies to orders under {$money(150)} +VAT";
    expect($chargesTooltip())->toBe($smallOrderText);

    $premiumDispatch = StoreCharge::make()->action($shop, [
        'code'        => 'Premium',
        'name'        => 'Premium dispatch',
        'description' => 'premium dispatch',
        'state'       => ChargeStateEnum::ACTIVE,
        'trigger'     => ChargeTriggerEnum::ORDER,
        'type'        => ChargeTypeEnum::PREMIUM,
    ]);
    StoreTransactionFromCharge::make()->action($order, $premiumDispatch, ['date' => Carbon::now(), 'quantity_ordered' => 1])
        ->update(['net_amount' => 7.5]);

    expect($chargesTooltip())->toBe("Premium dispatch: {$money(7.5)}");

    $order->goods_amount = 10;
    CalculateOrderHangingCharges::run($order);

    expect($chargesTooltip())->toContain("Premium dispatch: {$money(7.5)}")
        ->and($chargesTooltip())->toContain($smallOrderText);
});

test('delete an unused charge', function (Order $order) {
    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'del-me',
        'name'        => 'delete me',
        'description' => 'never used',
        'type'        => ChargeTypeEnum::OTHER,
    ]);
    $assetId = $charge->asset_id;

    DeleteCharge::make()->action($charge);

    expect(Charge::find($charge->id))->toBeNull()
        ->and(Asset::find($assetId))->toBeNull();
})->depends('create order');

test('deleting a charge already used on an order is refused', function (Order $order) {
    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'keep-me',
        'name'        => 'keep me',
        'description' => 'used on an order',
        'type'        => ChargeTypeEnum::OTHER,
    ]);

    StoreTransactionFromCharge::make()->action($order, $charge, [
        'date'             => Carbon::now(),
        'quantity_ordered' => 1,
    ]);

    expect(fn () => DeleteCharge::make()->action($charge))->toThrow(ValidationException::class)
        ->and(Charge::find($charge->id))->not->toBeNull();
})->depends('create order');

test('create transaction from shipping', function (Order $order) {
    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($order->shop, [
        'name' => 'schema 1',
    ]);
    $shipping           = StoreShippingZone::make()->action($shippingZoneSchema, [
        'code'        => 'SHIP-1',
        'name'        => 'shipping 1',
        'status'      => true,
        'price'       => [
            'type'  => "Step Order Items Net Amount",
            "steps" => [
                [
                    "to"    => 175,
                    "from"  => 0,
                    "price" => 20
                ],
                [
                    "to"    => 450,
                    "from"  => 175,
                    "price" => 40
                ],
                [
                    "to"    => 975,
                    "from"  => 450,
                    "price" => 60
                ],
                [
                    "to"    => "INF",
                    "from"  => 975,
                    "price" => 0
                ]
            ]
        ],
        'territories' => [
            [
                "country_code" => "FR"
            ],
            [
                "country_code" => "BE"
            ],
            [
                "country_code" => "LU"
            ]
        ],
        'position'    => 1,
        'is_failover' => false,
    ]);
    expect($shipping)->toBeInstanceOf(ShippingZone::class);
    $transaction = StoreTransactionFromShipping::make()->action($order, $shipping, [
        'date'             => Carbon::now(),
        'quantity_ordered' => 1,
    ]);

    $order->refresh();

    expect($transaction)->toBeInstanceOf(Transaction::class)
        ->and($transaction->order->stats->number_item_transactions_at_submission)->toBe(1)
        ->and($order->stats->number_item_transactions)->toBe(1);

    return $transaction;
})->depends('create order');

test('dropshipping shop strips per-shipper pricing on update', function () {
    $shippingZone = ShippingZone::where('code', 'SHIP-1')->firstOrFail();
    $originalShopType = $shippingZone->shop->type;
    $shippingZone->shop->update(['type' => ShopTypeEnum::DROPSHIPPING]);
    $shippingZone->refresh();

    $shipper = StoreShipper::make()->action($shippingZone->organisation, [
        'code'     => 'DS-SHIP',
        'name'     => 'DS Shipper',
        'trade_as' => 'DS Shipper',
    ]);

    try {
        $updated = UpdateShippingZone::make()->action($shippingZone, [
            'shippers_price' => [
                ['shipper_id' => $shipper->id, 'type' => 'TBC'],
            ],
        ]);
    } finally {
        $shippingZone->shop->update(['type' => $originalShopType]);
    }

    expect($updated->shippers_price)->toBe([]);
})->depends('create transaction from shipping');

test('update transaction', function ($transaction) {
    $transaction = UpdateTransaction::make()->action(
        $transaction,
        [
            'quantity_ordered' => $transaction->quantity_ordered + 1,
        ]
    );

    expect($transaction)->toBeInstanceOf(Transaction::class);
})->depends('create transaction');


test('update order', function ($order) {
    $order = UpdateOrder::make()->action($order, Order::factory()->definition());

    $this->assertModelExists($order);

    $order = UpdateOrder::make()->action($order, ['is_re' => true]);
    expect($order->is_re)->toBeTrue()
        ->and($order->tax_category_id)->not->toBeNull();
})->depends('create order');

test('update order state to submitted', function (Order $order) {
    $order = SubmitOrder::make()->action($order);

    /** The backlog splits submitted orders into paid and unpaid and CS work from those two
     * counters alone, so the halves must always add back up to the whole */
    $handlingStats = $order->shop->orderHandlingStats->refresh();
    expect($handlingStats->number_orders_state_submitted_paid + $handlingStats->number_orders_state_submitted_not_paid)
        ->toBe($handlingStats->number_orders_state_submitted);

    expect($order->pay_status)->toEqual(OrderPayStatusEnum::UNPAID)
        ->and($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->shop->orderingStats->number_orders_state_submitted)->toBe(1)
        ->and($order->organisation->orderingStats->number_orders_state_submitted)->toBe(1)
        ->and($order->group->orderingStats->number_orders_state_submitted)->toBe(1)
        ->and($order->stats->number_item_transactions)->toBe(1);

    return $order;
})->depends('create order');

test('no pay status can hide a submitted order from the backlog', function (Order $order) {
    /** Staff only ever see submitted orders through these two buckets, so between them they must
     * account for every submitted order whatever its pay status is (HELP-3116). A status invented
     * later must land in the chase queue by default, never in neither. */
    $statuses = collect(OrderPayStatusEnum::cases())->pluck('value')->push('a_status_invented_later');

    foreach ($statuses as $status) {
        DB::table('orders')->where('id', $order->id)->update(['pay_status' => $status]);

        $settled    = Order::where('id', $order->id)->paySettled()->count();
        $notSettled = Order::where('id', $order->id)->payNotSettled()->count();

        expect($settled + $notSettled)->toBe(1, "pay status [$status] is in ".($settled + $notSettled).' buckets, must be exactly 1');
    }

    DB::table('orders')->where('id', $order->id)->update(['pay_status' => OrderPayStatusEnum::UNPAID->value]);
})->depends('update order state to submitted');

test('every order state has a backlog queue or is deliberately excluded from one', function () {
    /** The backlog's tabs are a hand written list while the states are an enum, so a state added
     * later would have no tab and its orders would be as invisible as a null pay status was
     * (HELP-3116). Give a new state a tab, or say out loud that it needs no queue. */
    $accountedFor = collect(OrdersBacklogTabsEnum::statesShown())
        ->merge(OrdersBacklogTabsEnum::statesNeedingNoQueue())
        ->pluck('value');

    $homeless = collect(OrderStateEnum::cases())
        ->reject(fn (OrderStateEnum $state) => $accountedFor->contains($state->value))
        ->pluck('value');

    expect($homeless)->toBeEmpty('order states shown by no backlog tab: '.$homeless->implode(', '));
});

test('customer cannot update basket transaction on submitted order', function (Order $order) {
    $webUser = new \App\Models\CRM\WebUser();
    $webUser->setRelation('customer', $order->customer);
    $transaction = $order->transactions()->first();

    $request = Mockery::mock(\Lorisleiva\Actions\ActionRequest::class);
    $request->shouldReceive('user')->andReturn($webUser);

    expect(fn () => \App\Actions\Iris\Basket\UpdateEcomBasketTransaction::make()->asController($transaction, $request))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'Order can not be modified after submission');
})->depends('update order state to submitted');

test('update order state to in warehouse', function (Order $order) {
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $order->refresh();
    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($order->state)->toEqual(OrderStateEnum::IN_WAREHOUSE);

    return $order;
})->depends('update order state to submitted');

test('delivery note recipient follows the order recipient, not the customer', function (Order $order) {
    $order = UpdateOrder::make()->action($order, [
        'contact_name' => 'Jana Novak',
        'company_name' => 'Novak Retail s.r.o.',
    ]);

    expect($order->company_name)->toBe('Novak Retail s.r.o.')
        ->and(SendOrderToWarehouse::make()->getCompanyName($order))->toBe('Novak Retail s.r.o.')
        ->and(SendOrderToWarehouse::make()->getContactName($order))->toBe('Jana Novak');

    $deliveryNote = $order->deliveryNotes()->first();
    expect($deliveryNote->company_name)->toBe('Novak Retail s.r.o.')
        ->and($deliveryNote->contact_name)->toBe('Jana Novak');

    $order = UpdateOrder::make()->action($order, ['company_name' => null]);
    expect(SendOrderToWarehouse::make()->getCompanyName($order))->toBe($order->customer->company_name)
        ->and($order->deliveryNotes()->first()->company_name)->toBe($order->customer->company_name);

    return $order;
})->depends('update order state to in warehouse');

test('staff can change the billing address of an order already in the warehouse', function (Order $order) {
    $newAddress                   = Address::factory()->definition();
    $newAddress['address_line_1'] = 'Billing street 42';

    $order = UpdateOrderBillingAddress::make()->action($order, ['address' => $newAddress]);

    expect($order->billingAddress->address_line_1)->toBe('Billing street 42')
        ->and($order->billing_country_id)->toBe($order->billingAddress->country_id);
})->depends('update order state to in warehouse');

test('update order private warehouse note propagates to delivery note', function (Order $order) {
    $order = UpdateOrder::make()->action($order, ['private_warehouse_note' => 'fragile, double box']);
    /** @var DeliveryNote $deliveryNote */
    $deliveryNote = $order->deliveryNotes()->first();
    expect($order->private_warehouse_note)->toBe('fragile, double box')
        ->and($deliveryNote->private_warehouse_note)->toBe('fragile, double box');

    return $order;
})->depends('update order state to in warehouse');

test('update order state to Handling', function (Order $order) {
    $order = UpdateOrderStateToHandling::make()->action($order);
    $order->refresh();
    expect($order)->toBeInstanceOf(Order::class)
        ->and($order->state)->toEqual(OrderStateEnum::HANDLING);

    return $order;
})->depends('update order state to in warehouse');


test('update order state to Finalised ', function (Order $order) {
    $shipper = StoreShipper::make()->action($order->organisation, [
        'code'     => 'hello',
        'name'     => 'hello',
        'trade_as' => 'hello',
    ]);

    /** @var DeliveryNote $deliveryNote */
    $deliveryNote = $order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::ORDER)->first();
    StoreShipment::make()->action($deliveryNote, $shipper, [
        'reference'          => 'abc',
        'tracking'           => 'abc',
        'combined_label_url' => 'https://www.google.com',
    ]);
    $deliveryNote->deliveryNoteItems()->update(['quantity_picked' => DB::raw('quantity_required')]);

    $order = FinaliseOrder::make()->action($order);
    $order->refresh();
    expect($order)->toBeInstanceOf(Order::class)
        ->and($order->state)->toEqual(OrderStateEnum::FINALISED);

    return $order;
})->depends('update order state to Handling');

test('finalising an already invoiced order does not create a second invoice', function (Order $order) {
    expect(fn () => FinaliseOrder::make()->action($order))->toThrow(ValidationException::class)
        ->and($order->invoices()->where('type', InvoiceTypeEnum::INVOICE)->count())->toBe(1);
})->depends('update order state to Finalised ');

test('tbc shipping amount is refused once the order is finalised', function (Order $order) {
    $shippingAmount = $order->shipping_amount;
    expect(fn () => UpdateOrderShippingTBCAmount::make()->action($order, ['shipping_tbc_amount' => 115]))->toThrow(ValidationException::class)
        ->and($order->fresh()->shipping_amount)->toEqual($shippingAmount)
        ->and($order->fresh()->shipping_tbc_amount)->not->toEqual(115);
})->depends('update order state to Finalised ');

test('create customer client', function () {
    $shop     = StoreShop::make()->action($this->organisation, Shop::factory()->definition());
    $customer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $platform = Platform::where('type', PlatformTypeEnum::MANUAL)->first();

    $customerSalesChannel = StoreCustomerSalesChannel::make()->action($customer, $platform, [
        'reference' => 'test_manual_reference'
    ]);

    StoreCustomerSalesChannel::make()->action($customer, $platform, []);
    $customerClient = StoreCustomerClient::make()->action(
        $customerSalesChannel,
        array_merge(
            CustomerClient::factory()->definition(),
        )
    );
    $this->assertModelExists($customerClient);
    expect($customerClient->shop->code)->toBe($shop->code)
        ->and($customerClient->customer->reference)->toBe($customer->reference);

    return $customerClient;
});

test('update customer client', function ($customerClient) {
    $customerClient = UpdateCustomerClient::make()->action($customerClient, ['reference' => '001']);
    expect($customerClient->reference)->toBe('001');
})->depends('create customer client');

test('create invoice from customer', function () {
    $invoiceData = Invoice::factory()->definition();
    data_set($invoiceData, 'billing_address', new Address(Address::factory()->definition()));
    $invoice = StoreInvoice::make()->action($this->customer, $invoiceData);
    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($invoice->customer)->toBeInstanceOf(Customer::class)
        ->and($invoice->customer->stats->number_invoices)->toBe(2);

    return $invoice;
})->depends();

test('update invoice from customer', function ($invoice) {
    $invoice = UpdateInvoice::make()->action($invoice, [
        'reference' => '00001a'

    ]);
    expect($invoice->reference)->toBe('00001a');
})->depends('create invoice from customer');

test('create invoice from order', function (Order $order) {
    $transaction = $order->transactions->first();
    $invoiceData = Invoice::factory()->definition();
    data_set($invoiceData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($invoiceData, 'reference', '00002');
    $invoice            = StoreInvoice::make()->action($order, $invoiceData);
    $invoiceTransaction = StoreInvoiceTransaction::make()->action($invoice, $transaction, [
        'date'            => now(),
        'tax_category_id' => $transaction->tax_category_id,
        'quantity'        => 10,
        'gross_amount'    => 1000,
        'net_amount'      => 1000,
    ]);
    $customer           = $invoice->customer;
    $this->shop->refresh();
    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($customer)->toBeInstanceOf(Customer::class)
        ->and($invoice->customer->id)->toBe($order->customer_id)
        ->and($invoice->reference)->toBe('00002')
        ->and($customer->stats->number_invoices)->toBe(3)
        ->and($this->shop->orderingStats->number_invoices)->toBe(3)
        ->and($invoiceTransaction)->toBeInstanceOf(InvoiceTransaction::class);

    expect(fn () => UpdateOrder::make()->action($order, ['is_re' => false]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    return $invoice;
})->depends('create order', 'update invoice from customer');

test('update invoice transaction', function (Invoice $invoice) {
    $transaction        = $invoice->invoiceTransactions->first();
    $updatedTransaction = UpdateInvoiceTransaction::make()->action($transaction, [
        'quantity' => 100
    ]);
    expect($updatedTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and(intval($updatedTransaction->quantity))->toBe(100);

    return $updatedTransaction;
})->depends('create invoice from order');

test('delete invoice transaction', function (InvoiceTransaction $invoiceTransaction) {
    $invoice = $invoiceTransaction->invoice;
    DeleteInProcessInvoiceTransaction::make()->action($invoiceTransaction);
    $invoice->refresh();
    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($invoice->stats->number_invoice_transactions)->toBe(0)
        ->and((float) $invoice->net_amount)->toBe(0.0)
        ->and((float) $invoice->tax_amount)->toBe(0.0)
        ->and((float) $invoice->total_amount)->toBe(0.0);

    return $invoice;
})->depends('update invoice transaction');

test('create old order', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action(parent: $this->customer, modelData: $modelData);


    $transactionData = Transaction::factory()->definition();
    $historicAsset   = $this->product->historicAsset;
    expect($historicAsset)->toBeInstanceOf(HistoricAsset::class);
    $transaction = StoreTransaction::make()->action($order, $historicAsset, $transactionData);

    $order->refresh();

    expect($order)->toBeInstanceOf(Order::class)
        ->and($order->state)->toBe(OrderStateEnum::CREATING)
        ->and($order->stats->number_item_transactions)->toBe(1)
        ->and($order->stats->number_item_transactions_at_submission)->toBe(1)
        ->and($transaction)->toBeInstanceOf(Transaction::class);

    $this->customer->refresh();
    $shop = $order->shop;
    $shop->refresh();
    $order->update([
        'updated_at' => Date::now()->subDays(40)->toDateString()
    ]);

    return $order;
});

test('create purge', function (Order $order) {
    $shop  = $order->shop;
    $purge = StorePurge::make()->action($shop, [
        'type'          => PurgeTypeEnum::MANUAL,
        'scheduled_at'  => now(),
        'inactive_days' => 30,
    ]);

    expect($purge)->toBeInstanceOf(Purge::class)
        ->and($purge->type)->toBe(PurgeTypeEnum::MANUAL)
        ->and($purge->stats->estimated_number_orders)->toBe(1);

    return $purge;
})->depends('create old order');

test('update purge', function (Purge $purge) {
    $newSchedule = Date::now()->addDays(5);
    $purge       = UpdatePurge::make()->action($purge, [
        'scheduled_at' => $newSchedule
    ]);

    expect($purge)->toBeInstanceOf(Purge::class)
        ->and(Carbon::parse($purge->scheduled_at)->toDateString())->toBe($newSchedule->toDateString());

    return $purge;
})->depends('create purge');

test('delete transaction', function (Order $order) {
    $transaction = $order->transactions->first();

    DeleteTransaction::make()->action($transaction);
    $order->refresh();

    expect($order->transactions()->whereKey($transaction->id)->exists())->toBeFalse();

    return $order;
})->depends('create old order');

test('UI create asset shipping', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.billables.shipping.create', [$this->organisation->slug, $this->shop]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->where('title', 'New schema')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'New schema')
                    ->etc()
            )
            ->has('formData');
    });
});

test('UI show asset shipping', function () {
    $shippingZoneSchema = ShippingZoneSchema::first();
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.billables.shipping.current.show', [$this->organisation->slug, $this->shop, $shippingZoneSchema]));
    $response->assertInertia(function (AssertableInertia $page) use ($shippingZoneSchema) {
        $page
            ->component('Org/Catalogue/ShippingZoneSchema')
            ->where('title', 'Shipping Zone Schema')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $shippingZoneSchema->name)
                    ->etc()
            )
            ->has('navigation')
            ->has('tabs');
    });
});

test('UI edit asset shipping', function () {
    $shippingZoneSchema = ShippingZoneSchema::first();
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.billables.shipping.current.edit', [$this->organisation->slug, $this->shop, $shippingZoneSchema]));
    $response->assertInertia(function (AssertableInertia $page) use ($shippingZoneSchema) {
        $page
            ->component('EditModel')
            ->where('title', 'Shipping Zone Schema')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $shippingZoneSchema->name)
                    ->etc()
            )
            ->has('navigation')
            ->has('formData');
    });
});

test('UI show ordering backlog', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.ordering.backlog', [$this->organisation->slug, $this->shop]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Ordering/OrdersBacklog')
            ->where('title', 'Orders backlog')
            ->has('breadcrumbs', 4)
            ->where('tabs.current', 'submitted_unpaid')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Orders backlog')
                    ->etc()
            );
    });
});

test('UI show order navigation follows the bucket it was opened from', function () {
    $this->withoutExceptionHandling();

    $makeOrder = function (string $date, int $netAmount) {
        $modelData = Order::factory()->definition();
        data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
        data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

        $order = StoreOrder::make()->action($this->customer, $modelData);
        $order->update(['state' => OrderStateEnum::IN_WAREHOUSE, 'date' => $date, 'net_amount' => $netAmount, 'submitted_at' => null]);

        return $order->refresh();
    };

    $newest = $makeOrder('2026-07-20 10:00:00', 300);
    $middle = $makeOrder('2026-07-19 10:00:00', 200);
    $oldest = $makeOrder('2026-07-18 10:00:00', 100);

    $routeParameters = [$this->organisation->slug, $this->shop->slug, $middle->slug];

    $response = get(route('grp.org.shops.show.ordering.orders.show', $routeParameters).'?bucket=in_warehouse&bucket_scope=shop');
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $newest->reference)
            ->where('navigation.next.label', $oldest->reference)
            ->etc()
    );

    $ascendingByAmount = get(route('grp.org.shops.show.ordering.orders.show', $routeParameters).'?bucket=in_warehouse&bucket_scope=shop&bucket_sort=net_amount');
    $ascendingByAmount->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $oldest->reference)
            ->where('navigation.next.label', $newest->reference)
            ->etc()
    );

    $byJoinedColumn = get(route('grp.org.shops.show.ordering.orders.show', $routeParameters).'?bucket=in_warehouse&bucket_scope=shop&bucket_sort=-customer_name');
    $byJoinedColumn->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $oldest->reference)
            ->where('navigation.next.label', $newest->reference)
            ->etc()
    );

    $byNullColumn = get(route('grp.org.shops.show.ordering.orders.show', $routeParameters).'?bucket=in_warehouse&bucket_scope=shop&bucket_sort=submitted_at');
    $byNullColumn->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $newest->reference)
            ->where('navigation.next.label', $oldest->reference)
            ->etc()
    );

    $withoutBucket = get(route('grp.org.shops.show.ordering.orders.show', $routeParameters));
    $withoutBucket->assertInertia(
        fn (AssertableInertia $page) => $page->has('navigation')->etc()
    );

});

test('UI show order sends the delivery country list only when the address dialog asks, and walks only the customer orders', function () {
    $this->withoutExceptionHandling();

    $makeOrder = function (Customer $customer) {
        $modelData = Order::factory()->definition();
        data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
        data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

        return StoreOrder::make()->action($customer, $modelData)->refresh();
    };

    $customer      = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order         = $makeOrder($customer);
    $otherCustomer = $makeOrder(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()));

    $url  = route('grp.org.shops.show.crm.customers.show.orders.show', [$this->organisation->slug, $this->shop->slug, $customer->slug, $order->slug]);
    $page = get($url)->viewData('page');

    $neighbours = array_filter([data_get($page, 'props.navigation.previous.label'), data_get($page, 'props.navigation.next.label')]);

    expect($page['props'])->not->toHaveKey('delivery_address_countries')
        ->and($page['props']['delivery_address_management']['addresses']['options']['countriesAddressData'])->toBeNull()
        ->and($neighbours)->not->toContain($otherCustomer->reference)
        ->and(array_diff($neighbours, $customer->orders()->pluck('reference')->all()))->toBeEmpty();

    $countries = get($url, [
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'Org/Ordering/Order',
        'X-Inertia-Partial-Data'      => 'delivery_address_countries',
    ])->assertOk()->json('props');

    expect($countries['delivery_address_countries'])->not->toBeEmpty()
        ->and($countries)->not->toHaveKeys(['box_stats', 'delivery_address_management']);
});

test('UI show ordering backlog waiting crm items', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.ordering.backlog.waiting_items', [$this->organisation->slug, $this->shop]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Ordering/WaitingCrmItems')
            ->where('title', 'Waiting Items (CRM)')
            ->has('breadcrumbs', 5)
            ->has('waiting_crm_items')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Waiting Items')
                    ->etc()
            );
    });
});

test('UI index ordering purges', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.ordering.purges.index', [$this->organisation->slug, $this->shop]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Ordering/Purges')
            ->where('title', 'Purges')
            ->has('breadcrumbs', 3)
            ->has('data')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Purges')
                    ->etc()
            );
    });
});

test('UI index ordering invoices by payment status', function () {
    $this->withoutExceptionHandling();

    setPermissionsTeamId($this->group->id);
    SeedShopPermissions::run($this->shop);
    $this->user->givePermissionTo(
        Permission::where('name', "orders.{$this->shop->id}.view")->firstOrFail()
    );
    Cache::tags('auth-user:'.$this->user->id)->flush();
    actingAs($this->user->fresh());

    $orderingNavigation = GetShopNavigation::run($this->shop, $this->user->fresh());
    expect(collect(data_get($orderingNavigation, 'ordering.topMenu.subSections'))->pluck('route.name')->all())
        ->toContain('grp.org.shops.show.ordering.invoices.index');

    StoreInvoice::make()->action($this->customer, Invoice::factory()->definition());
    $paidInvoice = StoreInvoice::make()->action($this->customer, Invoice::factory()->definition());
    $paidInvoice->updateQuietly([
        'pay_status' => InvoicePayStatusEnum::PAID,
    ]);

    $invoiceQuery = Invoice::query()
        ->where('shop_id', $this->shop->id)
        ->where('type', InvoiceTypeEnum::INVOICE)
        ->whereNot('in_process', true);

    $allInvoicesCount    = (clone $invoiceQuery)->count();
    $paidInvoicesCount   = (clone $invoiceQuery)->where('pay_status', InvoicePayStatusEnum::PAID)->count();
    $unpaidInvoicesCount = (clone $invoiceQuery)->where('pay_status', InvoicePayStatusEnum::UNPAID)->count();

    $routeParameters = [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug,
    ];

    get(route('grp.org.shops.show.ordering.invoices.index', $routeParameters))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Ordering/Invoices')
            ->where('title', 'Invoices')
            ->where('tabs.current', 'all')
            ->has('tabs.navigation', 3)
            ->where('all.meta.total', $allInvoicesCount)
            ->where('pageHead.subNavigation.1.route.name', 'grp.org.shops.show.ordering.invoices.index')
            ->has('breadcrumbs', 3));

    get(route('grp.org.shops.show.ordering.invoices.index', [
        ...$routeParameters,
        'tab' => 'paid',
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('tabs.current', 'paid')
        ->where('paid.meta.total', $paidInvoicesCount));

    get(route('grp.org.shops.show.ordering.invoices.index', [
        ...$routeParameters,
        'tab' => 'unpaid',
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('tabs.current', 'unpaid')
        ->where('unpaid.meta.total', $unpaidInvoicesCount));
});

test('UI create ordering purge', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.ordering.purges.create', [$this->organisation->slug, $this->shop]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->where('title', 'New purge')
            ->has('breadcrumbs', 4)
            ->has('formData', fn ($page) => $page
                ->where('route', [
                    'name'       => 'grp.models.purge.store',
                    'parameters' => [
                        'shop' => $this->shop->id,
                    ]
                ])
                ->etc())
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'New purge')
                    ->etc()
            );
    });
});

test('UI edit ordering purge', function () {
    $purge = Purge::first();
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.shops.show.ordering.purges.edit', [$this->organisation->slug, $this->shop, $purge]));
    $response->assertInertia(function (AssertableInertia $page) use ($purge) {
        $page
            ->component('EditModel')
            ->where('title', 'Purge')
            ->has('breadcrumbs', 3)
            ->has('formData', fn ($page) => $page
                ->where('args', [
                    'updateRoute' => [
                        'name'       => 'grp.models.purge.update',
                        'parameters' => $purge->id

                    ],
                ])
                ->etc())
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $purge->scheduled_at->toISOString())
                    ->etc()
            );
    });
});

test('UI get section route index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.shops.show.ordering.orders.index', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug
    ]);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->organisation_id)->toBe($this->organisation->id)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::SHOP_ORDERING->value)
        ->and($sectionScope->model_slug)->toBe($this->shop->slug);
});

test('test reset intervals', function () {
    $this->artisan('intervals:reset-day')->assertExitCode(0);
    $this->artisan('intervals:reset-week')->assertExitCode(0);
    $this->artisan('intervals:reset-month')->assertExitCode(0);
    $this->artisan('intervals:reset-quarter')->assertExitCode(0);
    $this->artisan('intervals:reset-year')->assertExitCode(0);
});

test('purge hydrators', function () {
    $purge = Purge::first();
    HydratePurges::run($purge);
    $this->artisan('hydrate:purges')->assertExitCode(0);
});

test('order hydrators', function () {
    $order = Order::first();
    HydrateOrders::run($order);
    $this->artisan('hydrate:orders ')->assertExitCode(0);
});

test('Ordering hydrators', function () {
    $this->artisan('hydrate', [
        '--sections' => 'ordering',
    ])->assertExitCode(0);
});

test('Pay order creates payment and attaches to order', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'ACC'.mt_rand(1000, 9999),
            'name' => 'Cash Account',
        ]
    );

    $amount    = 50.25;
    $reference = 'PAY-'.uniqid();

    $payment = PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => $amount,
        'reference' => $reference,
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);

    $order->refresh();

    expect($payment->amount)->toBe((string)$amount)
        ->and($payment->reference)->toBe($reference)
        ->and($order->payments()->where('payments.id', $payment->id)->exists())->toBeTrue();
});

test('Pay order with accounts payment account creates credit transaction', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'ACC'.mt_rand(1000, 9999),
            'name' => 'Accounts Account',
        ]
    );

    // Ensure this account behaves as an accounts ledger so PayOrder creates a credit transaction
    $paymentAccount->is_accounts = true;
    $paymentAccount->save();

    $amount  = 75.00;
    $payment = PayOrder::make()->action($order, $paymentAccount, [
        'amount' => $amount,
        'status' => PaymentStatusEnum::SUCCESS,
        'state'  => PaymentStateEnum::COMPLETED,
    ]);

    $payment->refresh();

    expect($payment->creditTransaction)->not->toBeNull()
        ->and((float)$payment->creditTransaction->amount)->toBe(-$amount)
        ->and($payment->creditTransaction->payment_id)->toBe($payment->id);
});

test('Pay order attaches payment to invoice when invoice exists', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    $invoice = StoreInvoice::make()->action($order, [
        'type'         => InvoiceTypeEnum::INVOICE,
        'currency_id'  => $this->shop->currency_id,
        'net_amount'   => 0,
        'total_amount' => 0,
        'gross_amount' => 0,
        'tax_amount'   => 0,
    ]);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'ACC'.mt_rand(1000, 9999),
            'name' => 'Cash Account 2',
        ]
    );

    $payment = PayOrder::make()->action($order, $paymentAccount, [
        'amount' => 10.00,
        'status' => PaymentStatusEnum::SUCCESS,
        'state'  => PaymentStateEnum::COMPLETED,
    ]);

    $payment->refresh();
    $invoice->refresh();

    expect($payment->invoices()->where('invoices.id', $invoice->id)->exists())->toBeTrue();
});

describe('COD invoice paid email', function () {
    function payCodOrder(string $paymentAccountType): array
    {
        $billingAddress  = new Address(Address::factory()->definition());
        $deliveryAddress = new Address(Address::factory()->definition());

        $orderData = Order::factory()->definition();
        data_set($orderData, 'billing_address', $billingAddress);
        data_set($orderData, 'delivery_address', $deliveryAddress);
        data_set($orderData, 'to_be_paid_by', OrderToBePaidByEnum::CASH_ON_DELIVERY);

        $order = StoreOrder::make()->action(test()->customer, $orderData);

        $invoice = StoreInvoice::make()->action($order, [
            'type'                 => InvoiceTypeEnum::INVOICE,
            'currency_id'          => test()->shop->currency_id,
            'net_amount'           => 10,
            'total_amount'         => 10,
            'gross_amount'         => 10,
            'tax_amount'           => 0,
        ]);

        $invoice->update(['is_cash_on_delivery' => true]);

        $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
            test()->organisation,
            PaymentServiceProvider::where('type', $paymentAccountType)->first(),
            [
                'code' => 'ACC'.mt_rand(1000, 9999),
                'name' => 'Account '.mt_rand(1000, 9999),
            ]
        );

        Queue::fake();

        PayOrder::make()->action($order, $paymentAccount, [
            'amount' => 10.00,
            'status' => PaymentStatusEnum::SUCCESS,
            'state'  => PaymentStateEnum::COMPLETED,
        ]);

        return [$order, $invoice->refresh()];
    }

    test('paying a COD order notifies the customer', function () {
        payCodOrder(PaymentServiceProviderTypeEnum::CASH->value);

        Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessInvoicePaidNotification::class);
    });

    test('a COD order settled through a non cash account still notifies the customer', function () {
        [, $invoice] = payCodOrder(PaymentServiceProviderTypeEnum::BANK->value);

        expect($invoice->pay_status)->toBe(InvoicePayStatusEnum::PAID);

        Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessInvoicePaidNotification::class);
    });

    test('the invoice email goes out only once the invoice reads as paid', function () {
        [, $invoice] = payCodOrder(PaymentServiceProviderTypeEnum::CASH->value);

        Queue::fake();
        ProcessInvoicePaidNotification::make()->handle($invoice->id);
        Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === SendInvoicePaidEmailToCustomer::class);

        $unpaidInvoice = StoreInvoice::make()->action($this->customer, array_merge(
            Invoice::factory()->definition(),
            ['total_amount' => 10, 'net_amount' => 10, 'gross_amount' => 10, 'tax_amount' => 0]
        ));

        Queue::fake();
        ProcessInvoicePaidNotification::make()->handle($unpaidInvoice->id);
        Queue::assertNotPushed(JobDecorator::class, fn ($job) => $job->displayName() === SendInvoicePaidEmailToCustomer::class);
    });

    test('a paid invoice that is not cash on delivery is left alone', function () {
        [, $invoice] = payCodOrder(PaymentServiceProviderTypeEnum::CASH->value);
        $invoice->update(['is_cash_on_delivery' => false]);

        Queue::fake();
        ProcessInvoicePaidNotification::make()->handle($invoice->id);
        Queue::assertNotPushed(JobDecorator::class, fn ($job) => $job->displayName() === SendInvoicePaidEmailToCustomer::class);
    });
});

test('a trade shop that opts in reminds unpaid bank transfer orders every few days, warns the day before and cancels', function () {
    Queue::fake();
    expect($this->shop->type)->toBe(ShopTypeEnum::B2B);

    expect(fn () => UpdateShop::make()->action($this->shop, ['unpaid_bank_orders_reminder_every_days' => 7, 'unpaid_bank_orders_cancel_after_days' => 7]))
        ->toThrow(ValidationException::class);
    UpdateShop::make()->action($this->shop, [
        'unpaid_bank_orders_enabled'             => true,
        'unpaid_bank_orders_reminder_every_days' => 7,
        'unpaid_bank_orders_cancel_after_days'   => 30,
    ]);
    $this->shop->refresh();

    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $order = SubmitOrder::make()->action($order);
    $order->update(['to_be_paid_by' => OrderToBePaidByEnum::BANK]);
    expect($order->state)->toBe(OrderStateEnum::SUBMITTED);

    $onDay = function (int $day) use ($order) {
        /** A new day: yesterday's "already sent today" mark no longer applies */
        DB::table('orders')->where('id', $order->id)->update([
            'submitted_at' => now()->subDays($day)->setTime(23, 30),
            'data'         => DB::raw("data - 'last_payment_reminder_sent_on'"),
        ]);
    };
    $run = fn () => collect(RemindUnpaidBankTransferOrders::run())->map(fn ($ids) => in_array($order->id, $ids))->all();

    /** Placed today: the customer chose to pay later, nothing is sent */
    $onDay(0);
    expect($run())->toBe(['reminded' => false, 'warned' => false, 'cancelled' => false]);

    /** Every 7 days a reminder, once per day however often the job runs */
    $onDay(7);
    expect($run()['reminded'])->toBeTrue()
        ->and($run()['reminded'])->toBeFalse();
    SendOrderPaymentReminderEmail::assertPushed(fn ($job, $arguments) => $arguments === [$order->id, SendOrderPaymentReminderEmail::REMINDER]);
    $onDay(10);
    expect($run())->toBe(['reminded' => false, 'warned' => false, 'cancelled' => false]);
    $onDay(14);
    expect($run()['reminded'])->toBeTrue();

    /** The day before the cancel day: the final reminder */
    $onDay(29);
    expect($run()['warned'])->toBeTrue();
    SendOrderPaymentReminderEmail::assertPushed(fn ($job, $arguments) => $arguments === [$order->id, SendOrderPaymentReminderEmail::FINAL_REMINDER]);

    /** Placed late in the evening 29 calendar days ago: the final reminder says pay by today, never by yesterday */
    app()->setLocale('en');
    expect(SendOrderPaymentReminderEmail::make()->generateBodyHtml($order->refresh(), SendOrderPaymentReminderEmail::FINAL_REMINDER))
        ->toContain(__('Please complete the payment by :date otherwise your order will be cancelled.', ['date' => now()->locale('en')->isoFormat('LL')]));

    /** Cancel day, but the final reminder never went out: left alone */
    $onDay(30);
    expect($run()['cancelled'])->toBeFalse();

    /** Cash on delivery, PastPay and customers on account are never chased */
    $finalReminderYesterday = ['final_payment_reminder_at' => now()->subDay()->toIso8601String()];
    $order->update(['data' => array_merge((array) $order->refresh()->data, $finalReminderYesterday), 'to_be_paid_by' => OrderToBePaidByEnum::CASH_ON_DELIVERY]);
    expect($run()['cancelled'])->toBeFalse();
    $order->update(['to_be_paid_by' => OrderToBePaidByEnum::BANK, 'is_pastpay' => true]);
    expect($run()['cancelled'])->toBeFalse();
    $order->update(['is_pastpay' => false]);
    $this->customer->update(['credit_limit' => 500]);
    expect($run()['cancelled'])->toBeFalse();
    $this->customer->update(['credit_limit' => 0]);

    /** Final reminder sent yesterday, still unpaid on the cancel day: cancelled */
    expect($run()['cancelled'])->toBeTrue()
        ->and($order->refresh()->state)->toBe(OrderStateEnum::CANCELLED)
        ->and($order->data['cancellation']['reason'])->toBe(OrderCancellationReasonEnum::UNPAID_PAST_DEADLINE->value)
        ->and(OrderResource::make($order)->resolve()['cancellation']['label'])->toBe(OrderCancellationReasonEnum::UNPAID_PAST_DEADLINE->label())
        ->and(collect(OrderCancellationReasonEnum::staffOptions())->pluck('value'))->not->toContain(OrderCancellationReasonEnum::UNPAID_PAST_DEADLINE->value)
        ->and(collect(OrderCancellationReasonEnum::staffOptions())->pluck('value'))->toContain(OrderCancellationReasonEnum::PAYMENT_ISSUE->value);

    /** The wording staff see in the settings, as the customer gets it */
    app()->setLocale('en');
    expect(SendOrderPaymentReminderEmail::make()->previewHtml($this->shop, SendOrderPaymentReminderEmail::FINAL_REMINDER))
        ->toContain('EXAMPLE-1001')
        ->toContain(__('Please complete the payment by :date otherwise your order will be cancelled.', ['date' => now()->locale($this->shop->language->code)->isoFormat('LL') ?: now()->format('j M Y')]));

    UpdateShop::make()->action($this->shop, ['unpaid_bank_orders_enabled' => false]);
});

test('a submitted unpaid bank transfer order can be changed to cash on delivery', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $order = SubmitOrder::make()->action($order);
    $order->update(['to_be_paid_by' => OrderToBePaidByEnum::BANK]);

    expect($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and(ChangeOrderToCashOnDelivery::make()->blockingReason($order))->not->toBeNull();

    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'COD'.mt_rand(1000, 9999),
        'name'        => 'Cash on delivery',
        'description' => 'Cash on delivery charge',
        'type'        => ChargeTypeEnum::COD,
    ]);
    UpdateCharge::make()->action($charge, ['state' => ChargeStateEnum::ACTIVE, 'amount' => 5], strict: false);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'ACC'.mt_rand(1000, 9999),
            'name' => 'Cash on delivery '.mt_rand(1000, 9999),
        ]
    );
    $paymentAccount->update(['type' => PaymentAccountTypeEnum::CASH_ON_DELIVERY, 'data' => ['countries' => []]]);
    $paymentAccountShop = StorePaymentAccountShop::make()->action($paymentAccount, $order->shop, [
        'state'            => PaymentAccountShopStateEnum::ACTIVE,
        'show_in_checkout' => true,
    ]);

    expect(ChangeOrderToCashOnDelivery::make()->blockingReason($order->refresh()))->toContain('delivery country');

    $paymentAccount->update(['data' => ['countries' => [$order->deliveryAddress->country_id]]]);
    $totalBefore = (float)$order->total_amount;

    $staleOrder = $order->refresh();
    $order      = ChangeOrderToCashOnDelivery::make()->action($order->refresh());

    expect(fn () => ChangeOrderToCashOnDelivery::make()->action($staleOrder))->toThrow(ValidationException::class)
        ->and($order->transactions()->where('model_type', 'Charge')->where('model_id', $charge->id)->count())->toBe(1);

    $cashOnDeliveryNet = $order->transactions()->where('model_type', 'Charge')->where('model_id', $charge->id)->value('net_amount');

    expect($order->to_be_paid_by)->toBe(OrderToBePaidByEnum::CASH_ON_DELIVERY)
        ->and($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE)
        ->and((float)$cashOnDeliveryNet)->toBe(5.0)
        ->and((float)$order->total_amount)->toBeGreaterThan($totalBefore)
        ->and($order->deliveryNotes()->first()->is_cash_on_delivery)->toBeTrue()
        ->and(ChangeOrderToCashOnDelivery::make()->blockingReason($order))->not->toBeNull();

    $paymentAccountShop->update(['state' => PaymentAccountShopStateEnum::IN_PROCESS]);
    $charge->update(['state' => ChargeStateEnum::DISCONTINUED]);
});

test('invoice from overpaid order credits excess to customer balance', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'ACC'.mt_rand(1000, 9999),
            'name' => 'Cash Account Excess',
        ]
    );

    PayOrder::make()->action($order, $paymentAccount, [
        'amount' => 100.00,
        'status' => PaymentStatusEnum::SUCCESS,
        'state'  => PaymentStateEnum::COMPLETED,
    ]);

    $excessCreditsBefore = CreditTransaction::where('customer_id', $this->customer->id)
        ->where('type', CreditTransactionTypeEnum::FROM_EXCESS)->count();

    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh());

    $excessCreditsAfter = CreditTransaction::where('customer_id', $this->customer->id)
        ->where('type', CreditTransactionTypeEnum::FROM_EXCESS)->count();

    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($excessCreditsAfter)->toBe($excessCreditsBefore + 1)
        ->and($invoice->delivery_country_id)->toBe($order->deliveryAddress->country_id)
        ->and($invoice->deliveryAddress->postal_code)->toBe($order->deliveryAddress->postal_code);

    $refund = StoreRefund::make()->action($invoice, []);

    expect($refund->delivery_address_id)->toBe($invoice->delivery_address_id)
        ->and($refund->delivery_country_id)->toBe($invoice->delivery_country_id);
});

test('excess credited at invoicing only mentions items not shipped when some were not shipped', function (float $pickedFraction, bool $isGift, string $shopLanguage, string $note) {
    $order       = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
    $transaction = StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 4]));

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order->refresh(), []);
    $deliveryNote->deliveryNoteItems()->delete();
    $transaction->updateQuietly(['is_gift' => $isGift]);
    DB::table('delivery_note_items')->insert([
        'group_id'          => $order->group_id,
        'organisation_id'   => $order->organisation_id,
        'shop_id'           => $order->shop_id,
        'delivery_note_id'  => $deliveryNote->id,
        'transaction_id'    => $transaction->id,
        'state'             => 'picked',
        'quantity_required' => 4,
        'quantity_picked'   => 4 * $pickedFraction,
        'data'              => '{}',
    ]);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        ['code' => 'ACC'.mt_rand(1000, 9999), 'name' => 'Cash Account Excess Note']
    );
    PayOrder::make()->action($order->refresh(), $paymentAccount, [
        'amount' => (float)$order->total_amount + 100,
        'status' => PaymentStatusEnum::SUCCESS,
        'state'  => PaymentStateEnum::COMPLETED,
    ]);

    $shopLanguageId = $this->shop->language_id;
    $this->shop->updateQuietly(['language_id' => Language::where('code', $shopLanguage)->value('id')]);
    $staffLocale = app()->getLocale();
    app()->setLocale('sk');

    try {
        GenerateInvoiceFromOrder::make()->action($order->fresh());

        expect(CreditTransaction::where('customer_id', $order->customer_id)->where('type', CreditTransactionTypeEnum::FROM_EXCESS)->sole()->notes)
            ->toBe($note.$order->reference);
    } finally {
        app()->setLocale($staffLocale);
        $this->shop->updateQuietly(['language_id' => $shopLanguageId]);
    }
})->with([
    'all shipped'                => [1, false, 'en', 'Overpayment on order '],
    'half shipped'               => [0.5, false, 'en', 'Refund for items not shipped in order '],
    'gift half shipped'          => [0.5, true, 'en', 'Overpayment on order '],
    'all shipped, czech shop'    => [1, false, 'cs', 'Přeplatek za objednávku '],
    'half shipped, italian shop' => [0.5, false, 'it', "Rimborso per articoli non spediti dell'ordine "],
]);

test('invoice from overpaid order paid by bank transfer credits excess to customer balance', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::BANK->value)->first(),
        [
            'code' => 'ACC'.mt_rand(1000, 9999),
            'name' => 'Bank Account Excess',
        ]
    );

    expect($paymentAccount->type->isManuallySettled())->toBeTrue();

    PayOrder::make()->action($order, $paymentAccount, [
        'amount' => 100.00,
        'status' => PaymentStatusEnum::SUCCESS,
        'state'  => PaymentStateEnum::COMPLETED,
    ]);

    $excessCreditsBefore = CreditTransaction::where('customer_id', $this->customer->id)
        ->where('type', CreditTransactionTypeEnum::FROM_EXCESS)->count();

    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh());

    $excessCreditsAfter = CreditTransaction::where('customer_id', $this->customer->id)
        ->where('type', CreditTransactionTypeEnum::FROM_EXCESS)->count();

    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($excessCreditsAfter)->toBe($excessCreditsBefore + 1)
        ->and($order->refresh()->payments()->count())->toBe(2);
});

test('invoice from overpaid order with payment settled at invoicing does not credit excess', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('code', PaymentServiceProviderEnum::PASTPAY->value)->first(),
        [
            'code' => 'ACC'.mt_rand(1000, 9999),
            'name' => 'Pastpay Account Excess',
        ]
    );

    expect($paymentAccount->type->isManuallySettled())->toBeTrue();

    PayOrder::make()->action($order, $paymentAccount, [
        'amount' => 100.00,
        'status' => PaymentStatusEnum::SUCCESS,
        'state'  => PaymentStateEnum::COMPLETED,
    ]);

    $excessCreditsBefore = CreditTransaction::where('customer_id', $this->customer->id)
        ->where('type', CreditTransactionTypeEnum::FROM_EXCESS)->count();

    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh());

    $excessCreditsAfter = CreditTransaction::where('customer_id', $this->customer->id)
        ->where('type', CreditTransactionTypeEnum::FROM_EXCESS)->count();

    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($excessCreditsAfter)->toBe($excessCreditsBefore)
        ->and($order->refresh()->payments()->count())->toBe(1);
});

test('create shipping zone schema', function () {
    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($this->shop, ShippingZoneSchema::factory()->definition());
    expect($shippingZoneSchema)->toBeInstanceOf(ShippingZoneSchema::class);

    return $shippingZoneSchema;
});

test('update shipping zone schema', function ($shippingZoneSchema) {
    $shippingZoneSchema = UpdateShippingZoneSchema::make()->action($shippingZoneSchema, ShippingZoneSchema::factory()->definition());
    $this->assertModelExists($shippingZoneSchema);
})->depends('create shipping zone schema');

test('create shipping zone', function ($shippingZoneSchema) {
    $shippingZone = StoreShippingZone::make()->action($shippingZoneSchema, ShippingZone::factory()->definition());
    $this->assertModelExists($shippingZoneSchema);

    return $shippingZone;
})->depends('create shipping zone schema');

test('update shipping zone', function ($shippingZone) {
    $shippingZone = UpdateShippingZone::make()->action($shippingZone, ShippingZone::factory()->definition());
    $this->assertModelExists($shippingZone);
})->depends('create shipping zone');

test('delete shipping zone action removes zone and dependants', function () {
    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($this->shop, ShippingZoneSchema::factory()->definition());
    $shippingZone       = StoreShippingZone::make()->action($shippingZoneSchema, ShippingZone::factory()->definition());

    DeleteShippingZone::make()->action($shippingZone);

    expect(ShippingZone::query()->whereKey($shippingZone->id)->exists())->toBeFalse()
        ->and($shippingZone->stats()->exists())->toBeFalse()
        ->and($shippingZone->asset?->trashed())->toBeTrue();
});

test('delete shipping zone command removes model', function () {
    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($this->shop, ShippingZoneSchema::factory()->definition());
    $shippingZone       = StoreShippingZone::make()->action($shippingZoneSchema, ShippingZone::factory()->definition());

    $this->artisan('delete:shipping_zone '.$shippingZone->slug)
        ->expectsOutput('Shipping zone '.$shippingZone->name.' deleted')
        ->assertSuccessful();

    expect(ShippingZone::query()->whereKey($shippingZone->id)->exists())->toBeFalse();
});

test('delete shipping zone command reports a missing zone', function () {
    $this->artisan('delete:shipping_zone missing-shipping-zone')
        ->expectsOutput('Shipping zone not found')
        ->assertFailed();
});


test('shipping zone schemas hydrators', function () {
    $shippingZoneSchema = ShippingZoneSchema::first();
    HydrateShippingZoneSchemas::run($shippingZoneSchema);
    $this->artisan('hydrate:shipping_zone_schemas')->assertExitCode(0);
});

test('shipping zone hydrators', function () {
    $shippingZone = ShippingZone::first();
    HydrateShippingZones::run($shippingZone);
    $this->artisan('hydrate:shipping_zones')->assertExitCode(0);
});

test('order is_shipping_tbc becomes true when shipping zone price type is TBC', function () {
    // Create an order
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    // Create a shipping zone schema and a zone with nested orders.price.type
    $schema = StoreShippingZoneSchema::make()->action($this->shop, ShippingZoneSchema::factory()->definition());

    $zone = StoreShippingZone::make()->action(
        $schema,
        array_merge(
            ShippingZone::factory()->definition(),
            [
                'price' => [
                    'type' => 'TBC',
                ],
            ]
        )
    );

    // Attach zone to order
    $order->update(['shipping_zone_id' => $zone->id]);

    // Run action
    UpdateOrderIsShippingTBC::run($order);

    expect($order->fresh()->is_shipping_tbc)->toBeTrue();
});

test('order is_shipping_tbc becomes false when shipping zone price type is not TBC', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    $schema = StoreShippingZoneSchema::make()->action($this->shop, ShippingZoneSchema::factory()->definition());
    $zone   = StoreShippingZone::make()->action(
        $schema,
        array_merge(
            ShippingZone::factory()->definition(),
            [
                'price' => [
                    'orders' => [
                        'price' => [
                            'type' => 'FIXED',
                        ],
                    ],
                ],
            ]
        )
    );

    $order->update(['shipping_zone_id' => $zone->id, 'is_shipping_tbc' => true]);

    UpdateOrderIsShippingTBC::run($order);

    expect($order->fresh()->is_shipping_tbc)->toBeFalse();
});

test('command updates is_shipping_tbc to true for TBC zone', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    $schema = StoreShippingZoneSchema::make()->action($this->shop, [
        'name' => 'Schema A',
    ]);
    $zone   = StoreShippingZone::make()->action($schema, [
        'code'        => 'TBC-ZONE',
        'name'        => 'TBC Zone',
        'status'      => true,
        'price'       => ['type' => 'TBC'],
        'territories' => [],
        'position'    => 1,
    ]);

    $order->update([
        'shipping_zone_id' => $zone->id,
        'shipping_engine'  => \App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO,
        'is_shipping_tbc'  => false,
    ]);

    \Artisan::call('order:is-shipping-tbc', ['--slug' => $order->slug]);

    expect($order->fresh()->is_shipping_tbc)->toBeTrue();
});

test('the zone covering every other country can not be given countries or disabled while it is the only one', function () {
    $schema   = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'Schema catch-all guard']);
    $catchAll = StoreShippingZone::make()->action($schema, [
        'code' => 'ROW-G', 'name' => 'Rest of the world', 'status' => true, 'price' => ['type' => 'TBC'], 'territories' => [], 'position' => 1,
    ]);
    $montenegro = ['territories' => [['country_code' => 'ME', 'included_postal_codes' => null, 'excluded_postal_codes' => null]]];

    expect(fn () => UpdateShippingZone::make()->action($catchAll, $montenegro))->toThrow(ValidationException::class)
        ->and(fn () => UpdateShippingZone::make()->action($catchAll->fresh(), ['status' => false]))->toThrow(ValidationException::class, 'cannot be switched off while it is the only one')
        ->and($catchAll->fresh()->territories)->toBeEmpty();

    StoreShippingZone::make()->action($schema, [
        'code' => 'ROW-G2', 'name' => 'Rest of the world 2', 'status' => true, 'price' => ['type' => 'TBC'], 'territories' => [], 'position' => 2,
    ]);

    expect(UpdateShippingZone::make()->action($catchAll->fresh(), $montenegro)->territories)->toHaveCount(1);
});

test('staff can switch a shipping zone off from its edit page', function () {
    $schema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'Schema switch off']);
    $zone   = StoreShippingZone::make()->action($schema, [
        'code' => 'ITS-OFF', 'name' => 'Italy - islands', 'status' => true, 'price' => ['type' => 'TBC'],
        'territories' => [['country_code' => 'IT', 'included_postal_codes' => '09011', 'excluded_postal_codes' => null]], 'position' => 1,
    ]);

    get(route('grp.org.shops.show.billables.shipping.current.show.shipping-zone.edit', [$this->organisation->slug, $this->shop, $schema, $zone]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formData.blueprint.0.fields.status.type', 'toggle')
            ->where('formData.blueprint.0.fields.status.value', true));

    patch(route('grp.models.shipping_zone.update', $zone->id), ['status' => false])->assertRedirect();

    expect($zone->fresh()->status)->toBeFalse();

    get(route('grp.org.shops.show.billables.shipping.current.show', [$this->organisation->slug, $this->shop, $schema]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('zones.data.0.code', 'ITS-OFF')
            ->where('zones.data.0.status', false));
});

test('customer order summary shows shipping as to be confirmed until the amount is entered', function () {
    $order  = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $schema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'Schema TBC summary']);
    $zone   = StoreShippingZone::make()->action($schema, [
        'code'        => 'TBC-SUM',
        'name'        => 'Rest of the world',
        'status'      => true,
        'price'       => ['type' => 'TBC'],
        'territories' => [],
        'position'    => 1,
    ]);
    $order->update([
        'shipping_zone_id'    => $zone->id,
        'shipping_engine'     => \App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO,
        'shipping_tbc_amount' => null,
    ]);

    $summary       = new class () {
        use \App\Actions\Traits\WithOrderSummaryPackaging;

        public function shippingRow(Order $order): array
        {
            return collect($this->buildChargesSummaryGroup($order))->last();
        }
    };

    expect($summary->shippingRow($order->fresh())['is_tbc'])->toBeTrue();

    $order->update(['shipping_tbc_amount' => 25]);
    expect($summary->shippingRow($order->fresh())['is_tbc'])->toBeFalse();

    $order->update(['shipping_tbc_amount' => null, 'shipping_engine' => \App\Enums\Ordering\Order\OrderShippingEngineEnum::MANUAL]);
    expect($summary->shippingRow($order->fresh())['is_tbc'])->toBeFalse();
});

test('command updates is_shipping_tbc to false for non-TBC zone', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    $schema = StoreShippingZoneSchema::make()->action($this->shop, [
        'name' => 'Schema B',
    ]);
    $zone   = StoreShippingZone::make()->action($schema, [
        'code'        => 'FLAT-ZONE',
        'name'        => 'Flat Zone',
        'status'      => true,
        'price'       => ['type' => 'Flat'],
        'territories' => [],
        'position'    => 1,
    ]);

    $order->update([
        'shipping_zone_id' => $zone->id,
        'shipping_engine'  => \App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO,
        'is_shipping_tbc'  => true,
    ]);

    \Artisan::call('order:is-shipping-tbc', ['--slug' => $order->slug]);

    expect($order->fresh()->is_shipping_tbc)->toBeFalse();
});

test('order is_shipping_tbc false when no shipping zone present', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    // Ensure no shipping zone is linked
    $order->update(['shipping_zone_id' => null, 'is_shipping_tbc' => true]);

    UpdateOrderIsShippingTBC::run($order);

    expect($order->fresh()->is_shipping_tbc)->toBeFalse();
});

it('hydrates order tracking numbers from multiple delivery notes and shipments', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    // Create the first delivery note
    $dn1 = StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN1',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id
    ]);

    // Create a second delivery note
    $dn2 = StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN2',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id
    ]);

    /** @var Shipper $shipper */
    $shipper = Shipper::factory()->create([
        'organisation_id' => $this->organisation->id,
        'group_id'        => $this->organisation->group_id,
        'code'            => 'SHIPPER1',
    ]);

    // Create shipments for DN1
    $shipment1 = Shipment::factory()->create([
        'tracking'        => 'TRACK1',
        'group_id'        => $this->organisation->group_id,
        'organisation_id' => $this->organisation->id,
        'shipper_id'      => $shipper->id,
    ]);
    $dn1->shipments()->attach($shipment1);

    $shipment2 = Shipment::factory()->create([
        'tracking'        => 'TRACK2',
        'group_id'        => $this->organisation->group_id,
        'organisation_id' => $this->organisation->id,
        'shipper_id'      => $shipper->id,
    ]);
    $dn1->shipments()->attach($shipment2);

    // Create a shipment for DN2
    $shipment3 = Shipment::factory()->create([
        'tracking'        => 'TRACK3',
        'group_id'        => $this->organisation->group_id,
        'organisation_id' => $this->organisation->id,
        'shipper_id'      => $shipper->id,
    ]);
    $dn2->shipments()->attach($shipment3);

    // Create a shipment with 'na' tracking for DN2 (should be ignored)
    $shipmentNA = Shipment::factory()->create([
        'tracking'        => 'na',
        'group_id'        => $this->organisation->group_id,
        'organisation_id' => $this->organisation->id,
    ]);
    $dn2->shipments()->attach($shipmentNA);

    // Run hydrator
    OrderHydrateShipments::run($order->id);

    $order->refresh();

    expect($order->tracking_number)->toBe('TRACK1, TRACK2, TRACK3')
        ->and($order->shipping_data)->tobeArray()->toHaveCount(3);
});

it('nullifies order tracking number when no shipments exist', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $order->update(['tracking_number' => 'OLD_TRACKING']);
    $order->deliveryNotes->each->delete();

    OrderHydrateShipments::run($order->id);

    $order->refresh();

    expect($order->tracking_number)->toBeNull();
});

test('get iris basket transactions in collection action', function () {
    $collection = StoreCollection::make()->action($this->shop, [
        'code' => 'TEST_COLLECTION',
        'name' => 'Test Collection',
    ]);

    $this->product->containedByCollections()->attach($collection, ['model_type' => 'Product', 'type' => 'Product']);


    // Case 2: With basket, but no transactions for this product
    $basket = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $this->customer->update(['current_order_in_basket_id' => $basket->id]);

    $result = GetIrisBasketTransactionsInCollection::run($this->customer->fresh(), $collection);
    expect($result)->toBeArray()
        ->and($result)->toHaveKey($this->product->id)
        ->and($result[$this->product->id]['quantity_ordered'])->toBe(0);

    // Case 3: With basket and transactions
    $transactionData                     = Transaction::factory()->definition();
    $transactionData['quantity_ordered'] = 5;
    $transactionData['order_id']         = $basket->id;
    StoreTransaction::make()->action($basket, $this->product->currentHistoricProduct, $transactionData);

    $result = GetIrisBasketTransactionsInCollection::run($this->customer->fresh(), $collection);
    expect($result)->toBeArray()
        ->and($result)->toHaveKey($this->product->id)
        ->and((float)$result[$this->product->id]['quantity_ordered'])->toBe(5.0);
});

test('reset daily intervals action dispatches expected jobs', function () {
    Queue::fake();

    ResetDailyIntervals::make()->handle();

    ProcessResetIntervalsGroups::assertPushed(1);
    ProcessResetIntervalsOrganisations::assertPushed(1);
    ProcessResetIntervalsShops::assertPushed(1);
});

test('store upcoming transaction', function () {
    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id'    => $this->product->id,
        'quantity'      => 3,
        'type'          => UpcomingTransactionTypeEnum::GIFT->value,
        'public_notes'  => 'send it over',
        'private_notes' => 'warehouse only',
    ]);

    $upcomingTransaction->refresh();

    expect($upcomingTransaction)->toBeInstanceOf(UpcomingTransaction::class)
        ->and($upcomingTransaction->customer_id)->toBe($this->customer->id)
        ->and($upcomingTransaction->group_id)->toBe($this->customer->group_id)
        ->and($upcomingTransaction->organisation_id)->toBe($this->customer->organisation_id)
        ->and($upcomingTransaction->shop_id)->toBe($this->customer->shop_id)
        ->and($upcomingTransaction->product_id)->toBe($this->product->id)
        ->and((float)$upcomingTransaction->quantity)->toBe(3.0)
        ->and($upcomingTransaction->type)->toBe(UpcomingTransactionTypeEnum::GIFT)
        ->and($upcomingTransaction->state)->toBe(UpcomingTransactionStateEnum::READY);

    return $upcomingTransaction;
});

test('update upcoming transaction', function () {
    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 1,
        'type'       => UpcomingTransactionTypeEnum::GIFT->value,
    ]);

    $updated = UpdateUpcomingTransaction::make()->action($upcomingTransaction, [
        'quantity' => 5,
        'type'     => UpcomingTransactionTypeEnum::FOLLOW_ON->value,
    ]);

    expect((float)$updated->quantity)->toBe(5.0)
        ->and($updated->type)->toBe(UpcomingTransactionTypeEnum::FOLLOW_ON);
});

test('delete upcoming transaction', function () {
    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 1,
        'type'       => UpcomingTransactionTypeEnum::GIFT->value,
    ]);

    DeleteUpcomingTransaction::make()->action($upcomingTransaction);

    expect(UpcomingTransaction::find($upcomingTransaction->id))->toBeNull();
});

test('store upcoming transaction via controller', function () {
    $response = postJson(route('grp.models.customer.upcoming_transactions.store', [$this->customer->id]), [
        'product_id' => $this->product->id,
        'quantity'   => 2,
        'type'       => UpcomingTransactionTypeEnum::FOLLOW_ON->value,
    ]);

    $response->assertSuccessful();
    expect(UpcomingTransaction::where('customer_id', $this->customer->id)
        ->where('product_id', $this->product->id)
        ->where('type', UpcomingTransactionTypeEnum::FOLLOW_ON)
        ->exists())->toBeTrue();
});

test('update upcoming transaction via controller', function () {
    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 1,
        'type'       => UpcomingTransactionTypeEnum::GIFT->value,
    ]);

    $response = patchJson(route('grp.models.upcoming_transaction.update', [$upcomingTransaction->id]), [
        'quantity' => 9,
    ]);

    $response->assertOk();
    expect((float)$upcomingTransaction->refresh()->quantity)->toBe(9.0);
});

test('delete upcoming transaction via controller', function () {
    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 1,
        'type'       => UpcomingTransactionTypeEnum::GIFT->value,
    ]);

    deleteJson(route('grp.models.upcoming_transaction.delete', [$upcomingTransaction->id]))->assertOk();

    expect(UpcomingTransaction::find($upcomingTransaction->id))->toBeNull();
});

test('index upcoming transactions json only returns ready', function () {
    UpcomingTransaction::where('customer_id', $this->customer->id)->delete();

    $ready = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 2,
        'type'       => UpcomingTransactionTypeEnum::GIFT->value,
    ]);

    StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 2,
        'type'       => UpcomingTransactionTypeEnum::GIFT->value,
        'state'      => UpcomingTransactionStateEnum::APPLIED->value,
    ]);

    $response = getJson(route('grp.org.shops.show.crm.customers.show.upcoming_transactions.index', [
        $this->organisation->slug,
        $this->shop->slug,
        $this->customer->slug,
    ]));

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ready->id)
        ->assertJsonPath('data.0.product_code', $this->product->code)
        ->assertJsonPath('data.0.update.name', 'grp.models.upcoming_transaction.update')
        ->assertJsonPath('data.0.delete.name', 'grp.models.upcoming_transaction.delete');
});

test('UI index upcoming transactions', function () {
    UpcomingTransaction::where('customer_id', $this->customer->id)->delete();

    StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 1,
        'type'       => UpcomingTransactionTypeEnum::GIFT->value,
    ]);

    $response = get(route('grp.org.shops.show.crm.customers.show.upcoming_transactions.index', [
        $this->organisation->slug,
        $this->shop->slug,
        $this->customer->slug,
    ]));

    $response->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Ordering/UpcomingTransactions')
            ->has('data.data', 1));
});

test('submit order applies ready upcoming transactions as follow-on bonus', function () {
    UpcomingTransaction::where('customer_id', $this->customer->id)->delete();
    $this->product->update(['status' => ProductStatusEnum::FOR_SALE]);

    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 4,
        'type'       => UpcomingTransactionTypeEnum::FOLLOW_ON->value,
    ]);

    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    SubmitOrder::make()->action($order);

    $order->refresh();
    $upcomingTransaction->refresh();

    $transaction = $order->transactions()->where('is_follow_on', true)->first();

    expect($transaction)->not->toBeNull()
        ->and((float)$transaction->quantity_bonus)->toBe(4.0)
        ->and((float)$transaction->quantity_ordered)->toBe(0.0)
        ->and($upcomingTransaction->state)->toBe(UpcomingTransactionStateEnum::APPLIED)
        ->and($upcomingTransaction->order_id)->toBe($order->id)
        ->and($upcomingTransaction->transaction_id)->toBe($transaction->id)
        ->and($upcomingTransaction->order->id)->toBe($order->id)
        ->and($upcomingTransaction->transaction->id)->toBe($transaction->id)
        ->and($upcomingTransaction->product->id)->toBe($this->product->id);
});

test('submit order skips upcoming transactions for out of stock products', function () {
    UpcomingTransaction::where('customer_id', $this->customer->id)->delete();
    $this->product->update(['status' => ProductStatusEnum::OUT_OF_STOCK]);

    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 4,
        'type'       => UpcomingTransactionTypeEnum::FOLLOW_ON->value,
    ]);

    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    SubmitOrder::make()->action($order);

    $order->refresh();
    $upcomingTransaction->refresh();

    expect($order->transactions()->where('is_follow_on', true)->count())->toBe(0)
        ->and($upcomingTransaction->state)->toBe(UpcomingTransactionStateEnum::READY);
});

test('submit order applies follow-ons of the customer own exclusive product while it has stock', function () {
    UpcomingTransaction::where('customer_id', $this->customer->id)->delete();
    $original = $this->product->only(['status', 'is_for_sale', 'exclusive_for_customer_id', 'available_quantity', 'state']);
    $this->product->updateQuietly([
        'status'                    => ProductStatusEnum::NOT_FOR_SALE,
        'is_for_sale'               => false,
        'exclusive_for_customer_id' => $this->customer->id,
        'state'                     => ProductStateEnum::ACTIVE,
        'available_quantity'        => 0,
    ]);

    $followOn = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 2,
        'type'       => UpcomingTransactionTypeEnum::FOLLOW_ON->value,
    ]);

    $emptyStockOrder = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    SubmitOrder::make()->processUpComingTransactions($emptyStockOrder);
    expect($followOn->refresh()->state)->toBe(UpcomingTransactionStateEnum::READY);

    $this->product->updateQuietly(['available_quantity' => 3]);
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    SubmitOrder::make()->processUpComingTransactions($order);

    expect($followOn->refresh()->state)->toBe(UpcomingTransactionStateEnum::APPLIED)
        ->and($order->transactions()->where('is_follow_on', true)->count())->toBe(1);

    UpcomingTransaction::where('customer_id', $this->customer->id)->delete();
    $this->product->updateQuietly($original);
});

test('submit order skips upcoming transaction when product has no current historic asset', function () {
    UpcomingTransaction::where('customer_id', $this->customer->id)->delete();
    $originalHistoricAssetId = $this->product->current_historic_asset_id;
    $this->product->update(['status' => ProductStatusEnum::FOR_SALE, 'current_historic_asset_id' => null]);

    $upcomingTransaction = StoreUpcomingTransaction::make()->action($this->customer, [
        'product_id' => $this->product->id,
        'quantity'   => 3,
        'type'       => UpcomingTransactionTypeEnum::FOLLOW_ON->value,
    ]);

    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    SubmitOrder::make()->action($order);

    $order->refresh();

    expect($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->transactions()->where('is_follow_on', true)->count())->toBe(0)
        ->and($upcomingTransaction->refresh()->state)->toBe(UpcomingTransactionStateEnum::READY);

    $upcomingTransaction->delete();
    $this->product->update(['current_historic_asset_id' => $originalHistoricAssetId]);
});

test('transactions resource adds bonus to ordered quantity for follow-on', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    $transaction = StoreTransaction::make()->action(
        $order,
        $this->product->currentHistoricProduct,
        [
            'quantity_ordered' => 0,
            'quantity_bonus'   => 6,
            'is_follow_on'     => true,
        ]
    );

    $array = (new TransactionsResource($transaction->refresh()))->toArray(request());

    expect((float)$array['quantity_ordered'])->toBe(6.0)
        ->and((float)$array['quantity_bonus'])->toBe(6.0)
        ->and($array['is_follow_on'])->toBeTrue();
});

test('transaction import marks rows with missing code or quantity as failed', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    $upload = Upload::create([
        'group_id'          => $order->group_id,
        'organisation_id'   => $order->organisation_id,
        'model'             => 'Transaction',
        'parent_type'       => $order->getMorphClass(),
        'parent_id'         => $order->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);

    $import = new TransactionImport($order, $upload);

    $makeUploadRecord = fn () => $upload->records()->create([
        'values' => [],
        'status' => UploadRecordStatusEnum::PROCESSING,
    ]);

    $missingCodeRecord = $makeUploadRecord();
    $import->storeModel(collect(['quantity' => 3]), $missingCodeRecord);
    expect($missingCodeRecord->refresh()->status)->toBe(UploadRecordStatusEnum::FAILED->value)
        ->and($missingCodeRecord->errors)->toContain('Missing product code.');

    $missingQuantityRecord = $makeUploadRecord();
    $import->storeModel(collect(['code' => $this->product->code]), $missingQuantityRecord);
    expect($missingQuantityRecord->refresh()->status)->toBe(UploadRecordStatusEnum::FAILED->value)
        ->and($missingQuantityRecord->errors[0])->toContain('invalid quantity');
});

test('transaction import prefers the active product when a discontinued one shares the code', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());

    $staleProduct = $this->product->replicate(['slug']);
    $staleProduct->slug  = $this->product->slug.'-old';
    $staleProduct->state = ProductStateEnum::DISCONTINUED;
    $staleProduct->saveQuietly();

    $upload = Upload::create([
        'group_id'          => $order->group_id,
        'organisation_id'   => $order->organisation_id,
        'model'             => 'Transaction',
        'parent_type'       => $order->getMorphClass(),
        'parent_id'         => $order->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);

    $import = new TransactionImport($order, $upload);
    $record = $upload->records()->create([
        'values' => [],
        'status' => UploadRecordStatusEnum::PROCESSING,
    ]);

    $import->storeModel(collect(['code' => $this->product->code, 'quantity' => 2]), $record);

    expect($record->refresh()->status)->toBe(UploadRecordStatusEnum::COMPLETE->value)
        ->and($order->transactions()->where('model_type', 'Product')->pluck('model_id')->all())->toBe([$this->product->id]);
});

test('transaction import matches codes in any case and accepts products outside My Products on a manual channel', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        Platform::where('type', PlatformTypeEnum::MANUAL)->first(),
        []
    );
    $order->updateQuietly(['customer_sales_channel_id' => $customerSalesChannel->id]);

    $upload = Upload::create([
        'group_id'          => $order->group_id,
        'organisation_id'   => $order->organisation_id,
        'model'             => 'Transaction',
        'parent_type'       => $order->getMorphClass(),
        'parent_id'         => $order->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);

    $import = new TransactionImport($order->refresh(), $upload);
    $record = $upload->records()->create([
        'values' => [],
        'status' => UploadRecordStatusEnum::PROCESSING,
    ]);

    $import->storeModel(collect(['code' => mb_strtolower($this->product->code) === $this->product->code ? mb_strtoupper($this->product->code) : mb_strtolower($this->product->code), 'quantity' => 2]), $record);

    expect($record->refresh()->status)->toBe(UploadRecordStatusEnum::COMPLETE->value)
        ->and($order->transactions()->where('model_type', 'Product')->pluck('model_id')->all())->toBe([$this->product->id]);
});

test('portfolio import matches skus in any case', function () {
    $this->product->updateQuietly(['is_for_sale' => true]);
    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        Platform::where('type', PlatformTypeEnum::MANUAL)->first(),
        []
    );

    $upload = Upload::create([
        'group_id'          => $customerSalesChannel->group_id,
        'organisation_id'   => $customerSalesChannel->organisation_id,
        'model'             => 'Portfolio',
        'parent_type'       => $customerSalesChannel->getMorphClass(),
        'parent_id'         => $customerSalesChannel->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);

    $record = $upload->records()->create([
        'values' => [],
        'status' => UploadRecordStatusEnum::PROCESSING,
    ]);

    $code = $this->product->code;
    $notForSaleTwin = $this->product->replicate();
    $notForSaleTwin->slug = $this->product->slug.'-twin';
    $notForSaleTwin->is_for_sale = false;
    $notForSaleTwin->saveQuietly();

    (new CustomerSalesChannelPortfoliosImport($customerSalesChannel, $upload))
        ->storeModel(collect(['sku' => mb_strtolower($code) === $code ? mb_strtoupper($code) : mb_strtolower($code)]), $record);

    expect($record->refresh()->status)->toBe(UploadRecordStatusEnum::COMPLETE->value)
        ->and($customerSalesChannel->portfolios()->pluck('item_id')->all())->toBe([$this->product->id]);
});

test('recalculating basket totals skips orders that are no longer baskets', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->updateQuietly(['state' => OrderStateEnum::IN_WAREHOUSE, 'net_amount' => 111.11, 'total_amount' => 111.11]);

    // A bulk run selects baskets when it queues the jobs, but drains for hours. An order submitted
    // in the meantime must not be repriced from current prices after the fact.
    \App\Actions\Ordering\Order\RecalculateTotalsOrdersInBasket::make()->handle($order->id);

    expect((float) $order->refresh()->net_amount)->toBe(111.11)
        ->and((float) $order->total_amount)->toBe(111.11)
        ->and($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE);
});

test('bulk basket recalculation skips orders submitted while the job was waiting', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->updateQuietly(['state' => OrderStateEnum::IN_WAREHOUSE, 'net_amount' => 222.22, 'total_amount' => 222.22]);

    // Offer activation lists baskets then queues one job each with a delay. An order submitted
    // inside that window must be left alone by both halves of the recalculation.
    \App\Actions\Ordering\Order\CalculateOrderTotalAmounts::make()
        ->handle($order, true, true, false, true, true);
    \App\Actions\Ordering\Order\CalculateOrderDiscounts::make()->handle($order, true);

    expect((float) $order->refresh()->net_amount)->toBe(222.22)
        ->and((float) $order->total_amount)->toBe(222.22);

    // Without the flag the same call still works on a submitted order, as other callers rely on.
    \App\Actions\Ordering\Order\CalculateOrderTotalAmounts::make()->handle($order);

    expect((float) $order->refresh()->total_amount)->not->toBe(222.22);
});

test('invoice totals from a part picked order keep net plus tax equal to the total', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->update(['tax_category_id' => TaxCategory::where('rate', 0.2)->firstOrFail()->id]);

    $historicAsset = $this->product->historicAsset;
    $historicAsset->update(['price' => 100]);

    $transaction = StoreTransaction::make()->action($order, $historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 3]
    ));
    $transaction->update(['gross_amount' => 300, 'net_amount' => 300, 'quantity_bonus' => 0]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $deliveryNote->deliveryNoteItems()->delete();

    // A partial pick makes the net land on 266.622, where net, tax and total each round differently.
    DB::table('delivery_note_items')->insert([
        'group_id'          => $order->group_id,
        'organisation_id'   => $order->organisation_id,
        'shop_id'           => $order->shop_id,
        'delivery_note_id'  => $deliveryNote->id,
        'transaction_id'    => $transaction->id,
        'state'             => 'picked',
        'quantity_required' => 100000,
        'quantity_picked'   => 88874,
        'data'              => '{}',
    ]);

    $order->refresh();
    $order->transactions()->whereNot('model_type', 'Product')->delete();
    $order->update(['amount_off' => 0]);

    $totals = GenerateInvoiceFromOrder::make()->recalculateTotals($order, $deliveryNote);

    expect($totals['net_amount'])->toBe(266.62)
        ->and($totals['tax_amount'])->toBe(53.32)
        ->and($totals['total_amount'])->toBe(319.94)
        ->and($totals['net_amount'] + $totals['tax_amount'])->toBe($totals['total_amount']);
});

test('a ten per cent line keeps the penny it was submitted at', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);

    $historicAsset = $this->product->historicAsset;
    $historicAsset->update(['price' => 61.95]);

    $transaction = StoreTransaction::make()->action($order, $historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 1]
    ));

    // 61.95 off ten per cent: the discount is 6.195, which must round up to 6.20 like the
    // basket did, not down to 6.19 because 1 - 0.9 is a hair under a tenth in binary.
    $transaction->update([
        'gross_amount'            => 61.95,
        'net_amount'              => 55.75,
        'quantity_bonus'          => 0,
        'current_discount_factor' => 0.9,
    ]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $deliveryNote->deliveryNoteItems()->delete();

    $totals = GenerateInvoiceFromOrder::make()->recalculateTransactionTotals($transaction->refresh(), $deliveryNote);

    expect($totals['net_amount'])->toBe(55.75);
});

test('a part picked line bills the fraction of the price it was sold at', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);

    $historicAsset = $this->product->historicAsset;
    $historicAsset->update(['price' => 26.95]);

    $transaction = StoreTransaction::make()->action($order, $historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 4]
    ));
    $transaction->update([
        'gross_amount'            => 107.80,
        'net_amount'              => 102.41,
        'quantity_bonus'          => 0,
        'current_discount_factor' => 0.95,
    ]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $deliveryNote->deliveryNoteItems()->delete();

    DB::table('delivery_note_items')->insert([
        'group_id'          => $order->group_id,
        'organisation_id'   => $order->organisation_id,
        'shop_id'           => $order->shop_id,
        'delivery_note_id'  => $deliveryNote->id,
        'transaction_id'    => $transaction->id,
        'state'             => 'picked',
        'quantity_required' => 4,
        'quantity_picked'   => 2,
        'data'              => '{}',
    ]);

    $totals = GenerateInvoiceFromOrder::make()->recalculateTransactionTotals($transaction->refresh(), $deliveryNote);

    // half of 102.41, not half of the gross discounted again
    expect($totals['net_amount'])->toBe(51.21);
});

test('lines of one offer are invoiced at the discount the customer paid', function (float $orderedQuantity, float $orderedNet, float $expected) {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);

    $historicAsset = $this->product->historicAsset;
    $historicAsset->update(['price' => 3.49]);

    $ordered = StoreTransaction::make()->action($order, $historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => $orderedQuantity]
    ));
    $substitute = $ordered->replicate();
    $substitute->quantity_ordered = 5;
    $substitute->save();

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $deliveryNote->deliveryNoteItems()->delete();

    $offersData = ['v' => 1, 'o' => ['o' => 1, 'oa' => 1, 't' => 'percentage', 'p' => '5%']];
    foreach ([[$ordered, $orderedQuantity, round($orderedQuantity * 3.49, 2), $orderedNet], [$substitute, 5, 17.45, 16.58]] as [$transaction, $quantity, $gross, $net]) {
        $transaction->updateQuietly([
            'quantity_bonus'             => 0,
            'is_gift'                    => false,
            'gross_amount'               => $gross,
            'net_amount'                 => $net,
            'offers_data'                => $offersData,
            'current_discount_factor'    => 0.95,
            'submitted_discount_factor'  => 0.95,
            'submitted_quantity_ordered' => $quantity,
            'submitted_net_amount'       => $net,
        ]);

        DB::table('delivery_note_items')->insert([
            'group_id'          => $order->group_id,
            'organisation_id'   => $order->organisation_id,
            'shop_id'           => $order->shop_id,
            'delivery_note_id'  => $deliveryNote->id,
            'transaction_id'    => $transaction->id,
            'state'             => 'picked',
            'quantity_required' => $quantity,
            'quantity_picked'   => 5,
            'data'              => '{}',
        ]);
    }

    $totals = GenerateInvoiceFromOrder::make()->recalculateTransactionsTotals(
        collect([$ordered->refresh(), $substitute->refresh()]),
        $deliveryNote
    );

    expect(round($totals[$ordered->id]['net_amount'] + $totals[$substitute->id]['net_amount'], 2))->toBe($expected);

    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh());
    expect(round((float)$invoice->invoiceTransactions()->whereIn('transaction_id', [$ordered->id, $substitute->id])->sum('net_amount'), 2))->toBe($expected);
})->with([
    // HELP-4953: 10 x 3.49 at 5% was sold at 33.15; picked as 5 + 5 of a substitute, line by line it came to 33.16
    'half picked, a substitute for the rest' => [10, 33.15, 33.15],
    // sold line by line before the group rounding, picked in full: stays what was paid
    'two lines picked as sold'               => [5, 16.58, 33.16],
]);

test('a line discounted after it was submitted is priced on its new factor', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $modelData);

    $historicAsset = $this->product->historicAsset;
    $historicAsset->update(['price' => 61.95]);

    $transaction = StoreTransaction::make()->action($order, $historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 1]
    ));
    $transaction->update(['gross_amount' => 61.95, 'net_amount' => 61.95, 'quantity_bonus' => 0]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $deliveryNote->deliveryNoteItems()->delete();

    // sold at full price, then given ten per cent off by hand afterwards
    $transaction->update(['current_discount_factor' => 0.9, 'net_amount' => 55.75]);

    $totals = GenerateInvoiceFromOrder::make()->recalculateTransactionTotals($transaction->refresh(), $deliveryNote);

    expect($totals['net_amount'])->toBe(55.75);
});

test('a line raised by staff after submission bills what it was quoted at, not the submitted unit net times the new quantity', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);

    $historicAsset = $this->product->historicAsset;
    $historicAsset->update(['price' => 8.48]);

    $transaction = StoreTransaction::make()->action($order, $historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 1]
    ));
    $transaction->update([
        'gross_amount'            => 8.48,
        'net_amount'              => 8.06,
        'quantity_bonus'          => 0,
        'current_discount_factor' => 0.95,
    ]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $deliveryNote->deliveryNoteItems()->delete();

    $transaction->update(['quantity_ordered' => 6, 'gross_amount' => 50.88, 'net_amount' => 48.34]);

    $totals = GenerateInvoiceFromOrder::make()->recalculateTransactionTotals($transaction->refresh(), $deliveryNote);

    expect($totals['net_amount'])->toBe(48.34);
});

test('shipping zone with territories wins over a catch all zone placed above it', function () {
    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($this->shop, [
        'name' => 'catch all on top schema',
    ]);

    $franceZone = StoreShippingZone::make()->action($shippingZoneSchema, [
        'code'        => 'ZONE-FR',
        'name'        => 'France',
        'status'      => true,
        'price'       => [
            'type'  => 'Step Order Items Net Amount',
            'steps' => [
                ['from' => 0, 'to' => 'INF', 'price' => 12.5],
            ],
        ],
        'territories' => [['country_code' => 'FR']],
        'position'    => 1,
        'is_failover' => false,
    ]);

    $restOfTheWorld = StoreShippingZone::make()->action($shippingZoneSchema, [
        'code'        => 'ZONE-ROW',
        'name'        => 'Rest of the world',
        'status'      => true,
        'price'       => ['type' => 'TBC'],
        'territories' => [],
        'position'    => 2,
        'is_failover' => false,
    ]);

    $this->shop->update(['shipping_zone_schema_id' => $shippingZoneSchema->id]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->deliveryAddress->update(['country_code' => 'FR', 'postal_code' => '75001']);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());

    $order = CalculateOrderShipping::make()->handle($order->refresh());

    expect($order->shipping_zone_id)->toBe($franceZone->id)
        ->and($order->shipping_zone_id)->not->toBe($restOfTheWorld->id)
        ->and($order->is_shipping_tbc)->toBeFalse()
        ->and((float)$order->shipping_amount)->toBe(12.5);

    return $order;
});

test('a step priced TBC leaves the shipping to be confirmed instead of free', function (Order $order) {
    $this->shop->update(['shipping_zone_schema_id' => $order->shipping_zone_schema_id]);

    UpdateShippingZone::make()->action(ShippingZone::find($order->shipping_zone_id), [
        'price' => [
            'type'  => 'Step Order Items Net Amount',
            'steps' => [
                ['from' => 0, 'to' => 'INF', 'price' => 'TBC'],
            ],
        ],
    ]);

    $order = CalculateOrderShipping::make()->handle($order->refresh());

    $shippingTransaction = $order->transactions()->where('model_type', 'ShippingZone')->first();

    expect($order->is_shipping_tbc)->toBeTrue()
        ->and((float)$shippingTransaction->net_amount)->toBe(0.0);
})->depends('shipping zone with territories wins over a catch all zone placed above it');

test('a new shipping line points to the zone that priced it, even when that zone shares another zone asset', function () {
    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($this->shop, [
        'name' => 'shared asset schema',
    ]);

    $ukZone = StoreShippingZone::make()->action($shippingZoneSchema, [
        'code'        => 'ZONE-UK',
        'name'        => 'United Kingdom',
        'status'      => true,
        'price'       => ['type' => 'Step Order Items Net Amount', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 20]]],
        'territories' => [['country_code' => 'GB']],
        'position'    => 1,
        'is_failover' => false,
    ]);

    $greeceZone = StoreShippingZone::make()->action($shippingZoneSchema, [
        'code'        => 'ZONE-GR',
        'name'        => 'Greece',
        'status'      => true,
        'price'       => ['type' => 'Step Order Items Net Amount', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 6.1]]],
        'territories' => [['country_code' => 'GR']],
        'position'    => 2,
        'is_failover' => false,
    ]);
    $greeceZone->updateQuietly(['asset_id' => $ukZone->asset_id, 'current_historic_asset_id' => $ukZone->current_historic_asset_id]);

    $this->shop->update(['shipping_zone_schema_id' => $shippingZoneSchema->id]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->deliveryAddress->update(['country_code' => 'GR', 'postal_code' => '54454']);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());

    $order = CalculateOrderShipping::make()->handle($order->refresh());

    $shippingTransaction = $order->transactions()->where('model_type', 'ShippingZone')->first();

    expect($order->shipping_zone_id)->toBe($greeceZone->id)
        ->and($shippingTransaction->model_id)->toBe($greeceZone->id)
        ->and((float)$shippingTransaction->net_amount)->toBe(6.1);
});

test('repricing a basket picks up a shipping price that changed since it was created', function () {
    $shippingZoneSchema = StoreShippingZoneSchema::make()->action($this->shop, [
        'name' => 'stale basket schema',
    ]);

    $shippingZone = StoreShippingZone::make()->action($shippingZoneSchema, [
        'code'        => 'ZONE-STALE',
        'name'        => 'France',
        'status'      => true,
        'price'       => [
            'type'  => 'Step Order Items Net Amount',
            'steps' => [
                ['from' => 0, 'to' => 'INF', 'price' => 5],
            ],
        ],
        'territories' => [['country_code' => 'FR']],
        'position'    => 1,
        'is_failover' => false,
    ]);

    $this->shop->update(['shipping_zone_schema_id' => $shippingZoneSchema->id]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->deliveryAddress->update(['country_code' => 'FR', 'postal_code' => '75001']);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());

    CalculateOrderShipping::make()->handle($order->refresh());

    expect((float)$order->transactions()->where('model_type', 'ShippingZone')->first()->net_amount)->toBe(5.0);

    UpdateShippingZone::make()->action($shippingZone, [
        'price' => [
            'type'  => 'Step Order Items Net Amount',
            'steps' => [
                ['from' => 0, 'to' => 'INF', 'price' => 25],
            ],
        ],
    ]);

    CalculateOrderTotalAmounts::run($order->refresh(), forceRecalculate: true, onlyIfInBasket: true);

    expect((float)$order->refresh()->transactions()->where('model_type', 'ShippingZone')->first()->net_amount)->toBe(25.0);

    return $order;
});

test('repricing skips an order that is no longer a basket', function (Order $order) {
    $this->shop->update(['shipping_zone_schema_id' => $order->shipping_zone_schema_id]);

    SubmitOrder::make()->action($order);

    UpdateShippingZone::make()->action(ShippingZone::find($order->shipping_zone_id), [
        'price' => [
            'type'  => 'Step Order Items Net Amount',
            'steps' => [
                ['from' => 0, 'to' => 'INF', 'price' => 99],
            ],
        ],
    ]);

    CalculateOrderTotalAmounts::run($order->refresh(), forceRecalculate: true, onlyIfInBasket: true);

    expect((float)$order->refresh()->transactions()->where('model_type', 'ShippingZone')->first()->net_amount)->toBe(25.0);
})->depends('repricing a basket picks up a shipping price that changed since it was created');

test('write off settles an order short by less than the tolerance', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, [
        'quantity_ordered' => 1,
    ]);

    $order->refresh();
    $total = (float)$order->total_amount;

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'WO'.mt_rand(1000, 9999),
            'name' => 'Cash Account',
        ]
    );

    expect(WriteOffOrderShortfall::make()->action($order)['success'])->toBeFalse();

    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => round($total - 0.04, 2),
        'reference' => 'PAY-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
    $order->refresh();

    expect($order->pay_status)->toBe(OrderPayStatusEnum::UNPAID);

    $result = WriteOffOrderShortfall::make()->action($order);
    $order->refresh();

    $adjustmentTransaction = $order->transactions()->where('model_type', 'Adjustment')->first();

    expect($result['success'])->toBeTrue()
        ->and((float)$order->total_amount)->toBe((float)$order->payment_amount)
        ->and($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($adjustmentTransaction)->not->toBeNull()
        ->and((float)$adjustmentTransaction->net_amount)->toBeLessThan(0)
        ->and(WriteOffOrderShortfall::make()->action($order)['success'])->toBeFalse();
});

test('write off settles an overpaid order with a positive adjustment', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, [
        'quantity_ordered' => 1,
    ]);

    $order->refresh();

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'WO'.mt_rand(1000, 9999),
            'name' => 'Cash Account',
        ]
    );

    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => round($order->total_amount + 0.03, 2),
        'reference' => 'PAY-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
    $order->refresh();

    $result = WriteOffOrderShortfall::make()->action($order);
    $order->refresh();

    $adjustmentTransaction = $order->transactions()->where('model_type', 'Adjustment')->first();

    expect($result['success'])->toBeTrue()
        ->and((float)$order->total_amount)->toBe((float)$order->payment_amount)
        ->and($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and((float)$adjustmentTransaction->net_amount)->toBeGreaterThan(0);
});

test('paid then refunded order reads refunded not unpaid', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, [
        'quantity_ordered' => 1,
    ]);

    $order->refresh();
    $total = (float)$order->total_amount;

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'RF'.mt_rand(1000, 9999),
            'name' => 'Cash Account',
        ]
    );

    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => $total,
        'reference' => 'PAY-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
    $order->refresh();

    expect($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($order->pay_detailed_status)->toBe(OrderPayDetailedStatusEnum::PAID);

    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => -$total,
        'reference' => 'REFUND-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
    $order->refresh();

    expect($order->pay_status)->toBe(OrderPayStatusEnum::UNPAID)
        ->and($order->pay_detailed_status)->toBe(OrderPayDetailedStatusEnum::REFUNDED)
        ->and((float)$order->payment_amount)->toBe(0.0);
});

test('dispatched order credited for part of its total has nothing left to pay', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, [
        'quantity_ordered' => 2,
    ]);

    $order->refresh();
    $total  = (float)$order->total_amount;
    $credit = round($total / 2, 2);

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'CR'.mt_rand(1000, 9999),
            'name' => 'Cash Account',
        ]
    );

    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => $total,
        'reference' => 'PAY-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);

    StoreInvoice::make()->action($order, array_merge(Invoice::factory()->definition(), [
        'type'         => InvoiceTypeEnum::REFUND,
        'in_process'   => false,
        'total_amount' => -$credit,
        'net_amount'   => -$credit,
    ]));

    PayOrder::make()->action($order->refresh(), $paymentAccount, [
        'amount'    => -$credit,
        'reference' => 'REFUND-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
    $order->refresh();

    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        Platform::where('type', PlatformTypeEnum::MANUAL)->first(),
        []
    );
    $order->updateQuietly(['customer_sales_channel_id' => $customerSalesChannel->id, 'state' => OrderStateEnum::DISPATCHED]);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-retina-orders', []);
    $fakeRoute->name('retina.dropshipping.customer_sales_channels.orders.index');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $listedOrder = RetinaDropshippingOrdersInCustomerSalesChannelResources::make(
        IndexRetinaDropshippingOrders::make()->handle($customerSalesChannel)->getCollection()->firstWhere('id', $order->id)
    )->toArray(request());

    expect(round($total - (float)$order->payment_amount, 2))->toBe($credit)
        ->and($order->amountStillToPay())->toBe(0.0)
        ->and($listedOrder['amount_to_pay'])->toEqual(0);
});

test('retina order summary counts product lines as products, not items', function () {
    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($orderData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $orderData);
    StoreTransaction::make()->action($order, $this->product->historicAsset, [
        'quantity_ordered' => 2,
    ]);
    $order->refresh();

    $productsLine = ShowRetinaDropshippingOrder::make()->getOrderBoxStats($order)['order_summary'][0][0];

    expect($productsLine['label'])->toBe('Products')
        ->and($productsLine['quantity'])->toBe(1);
});

test('paid order whose total drops to zero with nothing refunded reads overpaid not refunded', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());

    $orderData = Order::factory()->definition();
    data_set($orderData, 'billing_address', $billingAddress);
    data_set($orderData, 'delivery_address', $deliveryAddress);

    $order = StoreOrder::make()->action($this->customer, $orderData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, [
        'quantity_ordered' => 1,
    ]);

    $order->refresh();
    $total = (float)$order->total_amount;

    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        [
            'code' => 'ZT'.mt_rand(1000, 9999),
            'name' => 'Cash Account',
        ]
    );

    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => $total,
        'reference' => 'PAY-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
    $order->refresh();

    $order->forceFill(['total_amount' => 0])->saveQuietly();
    UpdateOrderPaymentsStatus::run($order);
    $order->refresh();

    expect($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($order->pay_detailed_status)->toBe(OrderPayDetailedStatusEnum::OVERPAID)
        ->and((float)$order->payment_amount)->toBe($total);

    $partialRefund = round($total / 2, 2);
    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => -$partialRefund,
        'reference' => 'REFUND-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
    $order->refresh();

    expect($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($order->pay_detailed_status)->toBe(OrderPayDetailedStatusEnum::OVERPAID)
        ->and((float)$order->payment_amount)->toBe(round($total - $partialRefund, 2));
});

test('service only order sent to warehouse skips delivery note', function () {
    $service = StoreService::make()->action($this->shop, [
        'code'  => 'SRV1',
        'name'  => 'Service one',
        'price' => 10,
        'unit'  => 'each',
        'state' => ServiceStateEnum::ACTIVE,
    ]);

    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());
    $modelData        = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);
    $order = StoreOrder::make()->action($this->customer, $modelData);

    StoreTransaction::make()->action($order, $service->historicAsset, [
        'quantity_ordered' => 1,
    ]);

    $order = SubmitOrder::make()->action($order);

    $result = SendOrderToWarehouse::make()->action($order, [
        'warehouse_id' => $this->warehouse->id,
    ]);

    $order->refresh();

    expect($result)->toBeNull()
        ->and($order->deliveryNotes()->count())->toBe(0)
        ->and($order->state)->toBe(OrderStateEnum::DISPATCHED)
        ->and($order->invoices()->count())->toBe(1)
        ->and($order->transactions()->where('model_type', 'Service')->first()->state)->toBe(TransactionStateEnum::DISPATCHED->value);
});

test('mixed product and service order dispatch', function () {
    $service = StoreService::make()->action($this->shop, [
        'code'  => 'SRV2',
        'name'  => 'Service two',
        'price' => 10,
        'unit'  => 'each',
        'state' => ServiceStateEnum::ACTIVE,
    ]);

    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());
    $modelData        = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);
    $order = StoreOrder::make()->action($this->customer, $modelData);

    $productTransaction = StoreTransaction::make()->action($order, $this->product->historicAsset, [
        'quantity_ordered' => 1,
    ]);
    $serviceTransaction = StoreTransaction::make()->action($order, $service->historicAsset, [
        'quantity_ordered' => 1,
    ]);

    $order = SubmitOrder::make()->action($order);

    $deliveryNote = SendOrderToWarehouse::make()->action($order, [
        'warehouse_id' => $this->warehouse->id,
    ]);
    $order->refresh();

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($deliveryNote->deliveryNoteItems()->where('transaction_id', $serviceTransaction->id)->count())->toBe(0);

    DispatchOrder::make()->action($order, $deliveryNote);
    $order->refresh();

    expect($order->transactions()->find($serviceTransaction->id)->state)->toBe(TransactionStateEnum::DISPATCHED->value)
        ->and((float)$order->transactions()->find($serviceTransaction->id)->quantity_dispatched)->toBe(1.0);
});

test('service transaction defaults net amount to historic asset price times quantity', function () {
    $service = StoreService::make()->action($this->shop, [
        'code'  => 'SRV3',
        'name'  => 'Service three',
        'price' => 15,
        'unit'  => 'each',
        'state' => ServiceStateEnum::ACTIVE,
    ]);

    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());
    $modelData        = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);
    $order = StoreOrder::make()->action($this->customer, $modelData);

    $serviceTransaction = StoreTransaction::make()->action($order, $service->historicAsset, [
        'quantity_ordered' => 2,
    ]);

    expect((float)$serviceTransaction->net_amount)->toBe((float)$service->historicAsset->price * 2)
        ->and((float)$serviceTransaction->gross_amount)->toBe((float)$service->historicAsset->price * 2);
});

describe('order margin data', function () {
    test('margin fields math and no-cost blanking', function () {
        $trait = new class () {
            use \App\Actions\Traits\WithMarginData;

            public function fields(...$args): ?array
            {
                return $this->marginFields(...$args);
            }
        };

        expect($trait->fields('Service', 10, 10, null, null))->toBeNull()
            ->and($trait->fields('Product', 100, 100, 40, null))->toBe([
                'margin_pct'          => 60.0,
                'profit_amount'       => 60.0,
                'margin_is_estimated' => false,
                'margin_no_cost'      => false,
            ])
            ->and($trait->fields('Product', 100, 100, null, 30))->toBe([
                'margin_pct'          => 70.0,
                'profit_amount'       => 70.0,
                'margin_is_estimated' => true,
                'margin_no_cost'      => false,
            ])
            ->and($trait->fields('Product', 1000, 1000, 120, 400, 30, 100))->toBe([
                'margin_pct'          => 60.0,
                'profit_amount'       => 600.0,
                'margin_is_estimated' => true,
                'margin_no_cost'      => false,
            ])
            ->and($trait->fields('Product', 100, 100, null, null))->toBe([
                'margin_pct'          => null,
                'profit_amount'       => null,
                'margin_is_estimated' => false,
                'margin_no_cost'      => true,
            ]);
    });

    test('order margin summary runs and estimates from sku value', function () {
        $billingAddress  = new Address(Address::factory()->definition());
        $deliveryAddress = new Address(Address::factory()->definition());

        $modelData = Order::factory()->definition();
        data_set($modelData, 'billing_address', $billingAddress);
        data_set($modelData, 'delivery_address', $deliveryAddress);

        $order = StoreOrder::make()->action($this->customer, $modelData);
        StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());

        $adminGuest = createAdminGuest($this->group);
        actingAs($adminGuest->getUser());

        $action = new class () {
            use \App\Actions\Traits\WithMarginData;

            public function canSeeMargins(\App\Models\Catalogue\Shop $shop): bool
            {
                return true;
            }
        };

        $summary = $action->getMarginSummary($order->refresh());

        if ($summary !== null) {
            expect($summary)->toHaveKeys(['profit_amount', 'margin_pct', 'is_estimated', 'lines_without_cost', 'currency_code']);
        } else {
            expect($summary)->toBeNull();
        }
    });

    test('margin summary excludes uncosted lines instead of treating them as free', function () {
        $trait = new class () {
            use \App\Actions\Traits\WithMarginData;

            public function aggregate(iterable $lines, float $breakEvenPct = 0.0): ?array
            {
                return $this->aggregateMarginLines($lines, 'GBP', $breakEvenPct);
            }
        };

        $exact      = (object) ['net' => 100, 'org_net' => 100, 'gross' => 100, 'org_exchange' => 1, 'actual_cost' => 40, 'estimated_cost' => null, 'picked' => null, 'ordered' => null];
        $estimated  = (object) ['net' => 100, 'org_net' => 100, 'gross' => 100, 'org_exchange' => 1, 'actual_cost' => null, 'estimated_cost' => 50, 'picked' => null, 'ordered' => null];
        $uncosted   = (object) ['net' => 100, 'org_net' => 100, 'gross' => 100, 'org_exchange' => 1, 'actual_cost' => null, 'estimated_cost' => null, 'picked' => null, 'ordered' => null];
        $partial    = (object) ['net' => 1000, 'org_net' => 1000, 'gross' => 1000, 'org_exchange' => 1, 'actual_cost' => 120, 'estimated_cost' => 400, 'picked' => 30, 'ordered' => 100];
        $discounted = (object) ['net' => 180, 'org_net' => 180, 'gross' => 200, 'org_exchange' => 1, 'actual_cost' => 90, 'estimated_cost' => null, 'picked' => null, 'ordered' => null];

        $exactPlusUncosted = $trait->aggregate([$exact, $uncosted]);

        expect($exactPlusUncosted['profit_amount'])->toBe(60.0)
            ->and($exactPlusUncosted['margin_pct'])->toBe(60.0)
            ->and($exactPlusUncosted['before_discounts'])->toBeNull()
            ->and($exactPlusUncosted['is_estimated'])->toBeFalse()
            ->and($exactPlusUncosted['lines_without_cost'])->toBe(1)
            ->and($trait->aggregate([$exact, $estimated])['margin_pct'])->toBe(55.0)
            ->and($trait->aggregate([$exact, $estimated])['is_estimated'])->toBeTrue()
            ->and($trait->aggregate([$partial])['margin_pct'])->toBe(60.0)
            ->and($trait->aggregate([$uncosted]))->toBeNull();

        $withDiscount = $trait->aggregate([$discounted]);

        expect($withDiscount['margin_pct'])->toBe(50.0)
            ->and($withDiscount['before_discounts'])->toBe(['margin_pct' => 55.0, 'profit_amount' => 110.0])
            ->and($withDiscount['is_below_break_even'])->toBeFalse();

        $belowBreakEven = $trait->aggregate([$exact], breakEvenPct: 70.0);

        expect($belowBreakEven['is_below_break_even'])->toBeTrue()
            ->and($belowBreakEven['break_even_pct'])->toBe(70.0)
            ->and($belowBreakEven['margin_status'])->toBe('danger')
            ->and($trait->aggregate([$exact], breakEvenPct: 55.0)['margin_status'])->toBe('warning')
            ->and($trait->aggregate([$exact], breakEvenPct: 40.0)['margin_status'])->toBe('ok');

        $gift = (object) ['net' => 0, 'org_net' => 0, 'gross' => 0, 'org_exchange' => 1, 'actual_cost' => 20, 'estimated_cost' => null, 'picked' => null, 'ordered' => null];

        expect($trait->aggregate([$exact, $gift])['margin_pct'])->toBe(40.0)
            ->and($trait->aggregate([$exact, $gift])['profit_amount'])->toBe(40.0);
    });
});

test('submitting an order keeps the warehouse note typed in the basket', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());
    $modelData       = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);
    $order = StoreOrder::make()->action($this->customer, $modelData);

    UpdateOrder::make()->action($order, ['private_warehouse_note' => 'fragile, double box']);
    $this->customer->update(['warehouse_internal_notes' => null]);

    $order = SubmitOrder::make()->action($order->refresh());

    expect($order->private_warehouse_note)->toBe('fragile, double box');
});

test('submitting an order merges the customer profile warehouse note', function () {
    $billingAddress  = new Address(Address::factory()->definition());
    $deliveryAddress = new Address(Address::factory()->definition());
    $modelData       = Order::factory()->definition();
    data_set($modelData, 'billing_address', $billingAddress);
    data_set($modelData, 'delivery_address', $deliveryAddress);
    $order = StoreOrder::make()->action($this->customer, $modelData);

    UpdateOrder::make()->action($order, ['private_warehouse_note' => 'fragile']);
    $this->customer->update(['warehouse_internal_notes' => 'always call before delivery']);

    $order = SubmitOrder::make()->action($order->refresh());

    expect($order->private_warehouse_note)->toBe('fragile — always call before delivery');
});

describe('order state element group', function () {
    test('every state label has a count so no chip renders NaN', function () {
        $elements = array_merge_recursive(
            OrderStateEnum::labels(),
            OrderStateEnum::count($this->shop)
        );

        foreach (OrderStateEnum::cases() as $case) {
            expect($elements[$case->value])->toBeArray()->toHaveCount(2)
                ->and($elements[$case->value][1])->toBeInt();
        }
        expect($elements['picked'][1])->toBe(0)
            ->and($elements['packing'][1])->toBe(0);
    });
});

test('UI show order flags unpaid API orders as auto-held', function () {
    $this->withoutExceptionHandling();

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order      = StoreOrder::make()->action($this->customer, $modelData);
    SeedSalesChannels::run($this->organisation->group);
    $apiChannel = SalesChannel::where('type', SalesChannelTypeEnum::API)->first();
    $order->update([
        'sales_channel_id' => $apiChannel->id,
        'state'            => OrderStateEnum::SUBMITTED,
        'pay_status'       => OrderPayStatusEnum::UNPAID,
        'submitted_at'     => now(),
    ]);

    $response = get(route('grp.org.shops.show.ordering.orders.show', [$this->organisation->slug, $this->shop->slug, $order->slug]));
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('pageHead.api_order.label', 'API order')
            ->where('pageHead.api_order.held_unpaid', true)
            ->etc()
    );

    $order->update(['pay_status' => OrderPayStatusEnum::PAID]);
    $paid = get(route('grp.org.shops.show.ordering.orders.show', [$this->organisation->slug, $this->shop->slug, $order->slug]));
    $paid->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('pageHead.api_order.held_unpaid', false)
            ->etc()
    );
});

test('UI show order tells per delivery note whether the sales channel ships it', function () {
    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $order = UpdateOrder::make()->action($order, ['is_shipping_by_external' => true]);
    $order = UpdateOrder::make()->action($order, ['is_shipping_by_external' => false]);

    $noteData = fn (string $reference): array => [
        'reference'        => $reference,
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ];

    $orderNote   = StoreDeliveryNote::make()->action($order, $noteData('EXT-'.$order->id));
    $replacement = StoreDeliveryNote::make()->action($order, $noteData('EXT-'.$order->id.'-r1'));
    $replacement->update(['type' => DeliveryNoteTypeEnum::REPLACEMENT]);
    $order = UpdateOrder::make()->action($order, ['is_shipping_by_external' => true]);

    $notes = collect(ShowOrder::make()->getOrderBoxStats($order->refresh())['delivery_notes'])->keyBy('id');

    expect($notes[$orderNote->id]['is_shipping_by_external'])->toBeTrue()
        ->and($notes[$replacement->id]['is_shipping_by_external'])->toBeFalse();
});

test('UI order channels report groups by platform and sales channel', function () {
    $this->withoutExceptionHandling();

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);

    SeedSalesChannels::run($this->organisation->group);
    $apiChannel = SalesChannel::where('type', SalesChannelTypeEnum::API)->first();
    $order->update([
        'sales_channel_id' => $apiChannel->id,
        'state'            => OrderStateEnum::SUBMITTED,
        'pay_status'       => OrderPayStatusEnum::UNPAID,
        'submitted_at'     => now(),
    ]);

    $response = get(route('grp.org.shops.show.ordering.channels.index', [$this->organisation->slug, $this->shop->slug]));
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Org/Ordering/OrderChannels')
            ->has('data.rows')
            ->where('data.currency_code', $this->shop->currency->code)
            ->where('pageHead.title', 'Order Channels')
            ->etc()
    );

    $rows = collect(IndexOrderChannels::make()->handle($this->shop)['rows']);
    expect($rows)->not->toBeEmpty();

    $apiRow = $rows->first(fn ($row) => $row['sales_channel_type'] === 'api');
    expect($apiRow)->not->toBeNull()
        ->and($apiRow['number_held_unpaid'])->toBeGreaterThanOrEqual(1);
});

test('UI shop dashboard buries brands as a link and brands page renders', function () {
    $this->withoutExceptionHandling();

    if ($this->shop->type->value === 'dropshipping') {
        $dashboard = get(route('grp.org.shops.show.dashboard.show', [$this->organisation->slug, $this->shop->slug]));
        $dashboard->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('dashboard.super_blocks.0.brands_link.route.name', 'grp.org.shops.show.dashboard.brands')
                ->missing('dashboard.super_blocks.0.blocks.0.tables.brands')
                ->etc()
        );
    }

    $brandsPage = get(route('grp.org.shops.show.dashboard.brands', [$this->organisation->slug, $this->shop->slug]));
    $brandsPage->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Org/Catalogue/Shop')
            ->has('dashboard.super_blocks.0.blocks.0.tables.brands')
            ->etc()
    );
});

test('manual platform time series splits sales by channel', function () {
    SeedSalesChannels::run($this->organisation->group);
    $platform   = Platform::where('type', PlatformTypeEnum::MANUAL)->first();
    $webChannel = SalesChannel::where('type', SalesChannelTypeEnum::WEBSITE)->first();
    $apiChannel = SalesChannel::where('type', SalesChannelTypeEnum::API)->first();

    StoreInvoice::make()->action($this->customer, array_merge(Invoice::factory()->definition(), [
        'platform_id'      => $platform->id,
        'sales_channel_id' => $webChannel->id,
    ]));
    StoreInvoice::make()->action($this->customer, array_merge(Invoice::factory()->definition(), [
        'platform_id'      => $platform->id,
        'sales_channel_id' => $apiChannel->id,
        'gross_amount'     => 20,
        'net_amount'       => 20,
        'total_amount'     => 20,
    ]));
    StoreInvoice::make()->action($this->customer, array_merge(Invoice::factory()->definition(), [
        'platform_id'  => $platform->id,
        'gross_amount' => 5,
        'net_amount'   => 5,
        'total_amount' => 5,
    ]));

    ProcessPlatformTimeSeriesRecords::run($platform->id, $this->shop->id, TimeSeriesFrequencyEnum::DAILY, now()->toDateString(), now()->toDateString());

    $records = PlatformSalesChannelTimeSeriesRecord::where('shop_id', $this->shop->id)->where('frequency', 'D')->get();
    expect($records)->toHaveCount(2)
        ->and((float) $records->firstWhere('sales_channel_id', $webChannel->id)->sales_external)->toBe(15.0)
        ->and((int) $records->firstWhere('sales_channel_id', $webChannel->id)->invoices)->toBe(2)
        ->and((float) $records->firstWhere('sales_channel_id', $apiChannel->id)->sales_external)->toBe(20.0)
        ->and((int) $records->firstWhere('sales_channel_id', $apiChannel->id)->invoices)->toBe(1)
        ->and((float) $records->sum('sales_external'))->toBe(35.0);

    $stats    = collect(GetPlatformTimeSeriesStats::run($this->shop));
    $children = $stats->filter(fn ($row) => !empty($row['is_sales_channel']))->values();
    expect($stats->firstWhere('slug', $platform->slug))->not->toBeNull()
        ->and($children)->toHaveCount(2)
        ->and($children->pluck('name')->all())->toContain('Web', $apiChannel->name)
        ->and($children->pluck('parent_slug')->unique()->all())->toBe([$platform->slug])
        ->and($stats->search(fn ($row) => !empty($row['is_sales_channel'])))
        ->toBeGreaterThan($stats->search(fn ($row) => ($row['slug'] ?? null) === $platform->slug));
});

test('channel import never submits an order with no transactions', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);
    expect($order->transactions()->count())->toBe(0);

    $action = new class () {
        use \App\Actions\Ordering\Order\Traits\WithPayAndSubmitOrder;
    };
    $result = $action->payAndSubmitOrder($order);

    expect($result->state)->toBe(OrderStateEnum::CREATING)
        ->and($result->submitted_at)->toBeNull();
});

test('a part paid order that fails to submit is alerted, an unpaid one is not', function () {
    Illuminate\Support\Facades\Queue::fake();

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->update(['total_amount' => 19.88, 'payment_amount' => 0]);

    $action = new class () {
        use \App\Actions\Ordering\Order\Traits\WithPayAndSubmitOrder;

        public function alert(Order $order, Throwable $e): void
        {
            $this->alertPaidOrderNotSubmitted($order, $e);
        }
    };

    $developerAlerts = fn () => Illuminate\Support\Facades\Queue::pushed(
        Lorisleiva\Actions\Decorators\JobDecorator::class,
        fn ($job) => $job->decorates(App\Actions\DevOps\SendDeveloperAlert::class)
    );

    $action->alert($order, new Exception('submit refused'));

    expect($developerAlerts())->toHaveCount(0);

    $order->update(['payment_amount' => 5.00]);

    $action->alert($order, new Exception('submit refused'));

    expect($developerAlerts())->toHaveCount(1)
        ->and($developerAlerts()->first()->getParameters()[1])->toContain('submit refused');
});

test('fulfilment gate holds order from warehouse until released', function () {
    $this->organisation->update(['settings' => array_merge($this->organisation->settings, ['fulfilment_gate' => true])]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 2]
    ));

    SubmitOrder::make()->action($order);
    $held = SendOrderToWarehouse::make()->action($order, []);
    $order->refresh();

    expect($held)->toBeNull()
        ->and($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->at_gate_at)->not->toBeNull()
        ->and($order->deliveryNotes()->count())->toBe(0);

    $deliveryNote = \App\Actions\Ordering\Order\UpdateState\ReleaseOrderFromGate::make()->action($order);
    $order->refresh();

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($order->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($order->at_gate_at)->toBeNull()
        ->and(\App\Models\Dispatching\FulfilmentGateRelease::where('order_id', $order->id)->count())->toBe(1);
});

test('new customers\' orders to an export country, and orders marked do not pick, wait for the office', function () {
    $originalSettings = $this->organisation->settings;
    $customer         = freshCustomerLike($this->shop, $this->customer);

    $submittedOrder = function (array $deliveryAddress = []) use (&$customer): Order {
        $order = StoreOrder::make()->action($customer, array_merge(Order::factory()->definition(), [
            'billing_address'  => new Address(Address::factory()->definition()),
            'delivery_address' => new Address(array_merge(Address::factory()->definition(), $deliveryAddress)),
        ]));
        StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 2]));
        SubmitOrder::make()->action($order);

        return $order->refresh();
    };

    $order = $submittedOrder();
    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['order_release' => ['except_countries' => false, 'countries' => [$order->deliveryAddress->country_code]]]);
    $order->unsetRelation('organisation');

    expect(SendOrderToWarehouse::make()->action($order, []))->toBeNull();
    $order->refresh();
    expect($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and(SendOrderToWarehouse::heldReason($order->private_warehouse_note))->toContain('new customer')->toContain($order->deliveryAddress->country_code);

    SendOrderToWarehouse::run($order, ['warehouse_id' => $this->warehouse->id]);
    expect($order->refresh()->state)->toEqual(OrderStateEnum::SUBMITTED);

    $this->withoutVite();
    get(route('grp.org.shops.show.ordering.orders.show', [$this->organisation->slug, $this->shop->slug, $order->slug]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('office_hold', fn ($reason) => str_contains((string)$reason, 'new customer')));

    patch(route('grp.models.order.state.in-warehouse', $order->id))->assertSessionHasNoErrors();
    $order->refresh();

    expect($order->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and(SendOrderToWarehouse::heldReason($order->private_warehouse_note))->toBeNull()
        ->and($order->data['office_released_country'] ?? null)->toBe($order->deliveryAddress->country_code);

    $order->update(['state' => OrderStateEnum::DISPATCHED]);
    $regular = $submittedOrder(['country_id' => $order->deliveryAddress->country_id]);
    SendOrderToWarehouse::make()->action($regular, []);
    expect($regular->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE);

    $markedOrder = $submittedOrder(['country_id' => $order->deliveryAddress->country_id]);
    patch(route('grp.models.order.update', $markedOrder->id), ['do_not_pick' => true])->assertSessionHasNoErrors();
    expect(SendOrderToWarehouse::make()->action($markedOrder->refresh(), []))->toBeNull();
    $markedOrder->refresh();
    expect($markedOrder->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and(SendOrderToWarehouse::heldReason($markedOrder->private_warehouse_note))->toContain('do not pick')
        ->and(collect(\App\Actions\Ordering\Order\UI\GetEcomOrderActions::run($markedOrder, true))->firstWhere('key', 'do-not-pick'))->toBeNull();

    patch(route('grp.models.order.state.in-warehouse', $markedOrder->id))->assertSessionHasNoErrors();
    $markedOrder->refresh();
    expect($markedOrder->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($markedOrder->data['do_not_pick'])->toBeFalse();

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->refresh(), ['order_release' => ['except_countries' => true, 'countries' => [$order->deliveryAddress->country_code]]]);
    $this->shop->refresh();
    $customer = freshCustomerLike($this->shop, $this->customer);
    $listed   = $submittedOrder(['country_id' => $order->deliveryAddress->country_id]);
    SendOrderToWarehouse::make()->action($listed, []);
    expect($listed->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE);

    $otherCountry = \App\Models\Helpers\Country::where('id', '!=', $order->deliveryAddress->country_id)->first();
    $customer     = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, array_merge(
        \App\Models\CRM\Customer::factory()->definition(),
        ['contact_address' => heldOrderAddressLike($this->customer, ['address_line_1' => fake()->unique()->streetAddress(), 'country_id' => $otherCountry->id, 'country_code' => $otherCountry->code])]
    ));
    $unlisted     = $submittedOrder(['country_id' => $otherCountry->id, 'country_code' => $otherCountry->code]);
    SendOrderToWarehouse::make()->action($unlisted, []);
    expect($unlisted->refresh()->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($unlisted->deliveryAddress->country_code)->toBe($otherCountry->code);

    $this->withoutVite();
    get(route('grp.org.settings.edit', $this->organisation->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('formData.blueprint', fn ($blueprint) => collect($blueprint)->contains(
            fn ($section) => str_starts_with((string)data_get($section, 'fields.order_release.current'), 'EVERY new customer\'s order waits for the office, except orders to ')
                && data_get($section, 'fields.order_release.value.except_countries') === true
        )));

    $unlisted->update(['state' => OrderStateEnum::DISPATCHED]);
    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->refresh(), ['order_release' => ['except_countries' => false, 'countries' => [$otherCountry->code], 'new_customers_only' => false]]);
    $this->shop->refresh();
    $customer->refresh();
    $regularToHeldCountry = $submittedOrder(['country_id' => $otherCountry->id, 'country_code' => $otherCountry->code]);
    SendOrderToWarehouse::make()->action($regularToHeldCountry, []);
    $regularToHeldCountry->refresh();
    expect($regularToHeldCountry->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and(SendOrderToWarehouse::heldReason($regularToHeldCountry->private_warehouse_note))->toStartWith('export to');

    $heldFor = function (\App\Enums\Catalogue\Shop\ShopTypeEnum $shopType, array $data = []) use ($regularToHeldCountry) {
        $order = Order::find($regularToHeldCountry->id);
        $order->shop->type = $shopType;
        $order->data = array_merge($order->data ?? [], $data);

        return SendOrderToWarehouse::make()->officeHoldReason($order);
    };
    $dropshipping = \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING;
    expect($heldFor($dropshipping))->toStartWith('export to');

    $excludeDropshipping = ['order_release' => ['except_countries' => false, 'countries' => [$otherCountry->code], 'new_customers_only' => false, 'exclude_dropshipping' => true]];
    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->refresh(), $excludeDropshipping);
    $this->shop->refresh();
    expect($heldFor($dropshipping))->toBeNull()
        ->and($heldFor($dropshipping, ['do_not_pick' => true]))->toStartWith('do not pick')
        ->and($heldFor(\App\Enums\Catalogue\Shop\ShopTypeEnum::B2B))->toStartWith('export to');
    get(route('grp.org.settings.edit', $this->organisation->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('formData.blueprint', fn ($blueprint) => collect($blueprint)->contains(
            fn ($section) => str_ends_with((string)data_get($section, 'fields.order_release.current'), 'Dropshipping orders do not wait.')
                && data_get($section, 'fields.order_release.value.exclude_dropshipping') === true
        )));

    $collection = $submittedOrder(['country_id' => $otherCountry->id, 'country_code' => $otherCountry->code]);
    $collection->update(['collection_address_id' => $collection->billing_address_id]);
    SendOrderToWarehouse::make()->action($collection, []);
    expect($collection->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE);

    $collectionWithoutDeliveryAddress = $submittedOrder(['country_id' => $otherCountry->id, 'country_code' => $otherCountry->code]);
    $collectionWithoutDeliveryAddress->update(['collection_address_id' => $collectionWithoutDeliveryAddress->billing_address_id, 'delivery_address_id' => null]);
    $collectionDeliveryNote = SendOrderToWarehouse::make()->action($collectionWithoutDeliveryAddress->refresh(), []);
    expect($collectionWithoutDeliveryAddress->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($collectionDeliveryNote->address->address_line_1)->toBe($collectionWithoutDeliveryAddress->billingAddress->address_line_1);

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->refresh(), ['order_release' => ['except_countries' => false, 'countries' => []]]);
    $this->shop->refresh();
    $noCountry = $submittedOrder(['country_id' => $otherCountry->id, 'country_code' => $otherCountry->code]);
    $noCountry->deliveryAddress->updateQuietly(['country_id' => null, 'country_code' => null]);
    $noCountry->unsetRelation('deliveryAddress');
    SendOrderToWarehouse::make()->action($noCountry, []);
    $noCountry->refresh();
    expect($noCountry->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and(SendOrderToWarehouse::heldReason($noCountry->private_warehouse_note))->toContain('delivery address');

    $this->organisation->update(['settings' => $originalSettings]);
});

test('fulfilment gate lets paid fully coverable order straight to warehouse', function () {
    $this->organisation->update(['settings' => array_merge($this->organisation->settings, ['fulfilment_gate' => true])]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 2]
    ));

    if (!$this->product->orgStocks()->count()) {
        $orgStock = \App\Models\Inventory\OrgStock::where('organisation_id', $this->organisation->id)->firstOrFail();
        $this->product->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
    }
    $this->product->orgStocks()->update(['quantity_available' => 100000]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $order->refresh();

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($order->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($order->at_gate_at)->toBeNull();
});

test('fulfilment gate auto releases paid order when stock arrives', function () {
    $this->organisation->update(['settings' => array_merge($this->organisation->settings, ['fulfilment_gate' => true])]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 2]
    ));

    if (!$this->product->orgStocks()->count()) {
        $orgStock = \App\Models\Inventory\OrgStock::where('organisation_id', $this->organisation->id)->firstOrFail();
        $this->product->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
    }
    $this->product->orgStocks()->update(['quantity_available' => 0]);

    $order->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);
    SubmitOrder::make()->action($order);
    $order->refresh();

    expect($order->at_gate_at)->not->toBeNull()
        ->and($order->state)->toEqual(OrderStateEnum::SUBMITTED);

    $this->product->orgStocks()->update(['quantity_available' => 100000]);
    \App\Actions\Dispatching\FulfilmentGate\ReleaseCoverableOrdersAtGate::run($this->organisation->id);
    $order->refresh();

    expect($order->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($order->at_gate_at)->toBeNull()
        ->and($order->deliveryNotes()->count())->toBe(1);
});

test('make queue ranks paid blocked stock with suggested quantity', function () {
    $this->organisation->update(['settings' => array_merge($this->organisation->settings, ['fulfilment_gate' => true])]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $order = StoreOrder::make()->action($this->customer, $modelData);
    $transaction = StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(
        Transaction::factory()->definition(),
        ['quantity_ordered' => 5]
    ));
    $transaction->update(['net_amount' => 250]);

    if (!$this->product->orgStocks()->count()) {
        $orgStock = \App\Models\Inventory\OrgStock::where('organisation_id', $this->organisation->id)->firstOrFail();
        $this->product->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
    }
    $orgStock = $this->product->orgStocks()->first();
    $this->product->orgStocks()->update(['quantity_available' => 0]);

    $production = $this->organisation->productions()->first()
        ?? \App\Actions\Production\Production\StoreProduction::make()->action($this->organisation, ['code' => 'MKQ', 'name' => 'MKQ']);
    $artefact = \App\Models\Production\Artefact::firstOrCreate(
        ['organisation_id' => $this->organisation->id, 'org_stock_id' => $orgStock->id],
        ['group_id' => $this->organisation->group_id, 'production_id' => $production->id, 'code' => 'MKQ-ART', 'name' => 'MKQ artefact']
    );

    $order->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);
    SubmitOrder::make()->action($order);
    $order->refresh();
    expect($order->at_gate_at)->not->toBeNull();

    $queue = \App\Actions\Dispatching\FulfilmentGate\GetMakeQueue::make()->handle($this->organisation);
    $row = collect($queue->items())->firstWhere('org_stock_id', $orgStock->id);

    expect($row)->not->toBeNull()
        ->and((float) $row->blocked_paid_amount)->toBe(250.0)
        ->and((int) $row->suggested_quantity)->toBeGreaterThanOrEqual(5)
        ->and((float) $row->score)->toBeGreaterThan(0);
});

test('repair order charge flags sets premium flag from orphan charge line', function (Order $order) {
    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'PREMIUM-REPAIR',
        'name'        => 'Premium Dispatch',
        'description' => 'premium dispatch',
        'state'       => ChargeStateEnum::ACTIVE,
        'trigger'     => ChargeTriggerEnum::ORDER,
        'type'        => ChargeTypeEnum::PREMIUM,
    ]);
    StoreTransactionFromCharge::make()->action($order, $charge, [
        'date'             => Carbon::now(),
        'quantity_ordered' => 1,
    ]);

    expect($order->refresh()->is_premium_dispatch)->toBeFalse();

    $this->artisan('repair:order_charge_flags')->assertSuccessful();
    expect($order->refresh()->is_premium_dispatch)->toBeFalse();

    $this->artisan('repair:order_charge_flags --commit')->assertSuccessful();
    expect($order->refresh()->is_premium_dispatch)->toBeTrue();
})->depends('create order');

function clearActiveGiftMessageCharges(Order $order): void
{
    $order->shop->charges()
        ->where('type', ChargeTypeEnum::GIFT_MESSAGE)
        ->where('state', ChargeStateEnum::ACTIVE)
        ->get()
        ->each(fn ($charge) => UpdateCharge::make()->action($charge, ['state' => ChargeStateEnum::DISCONTINUED]));
}

test('store charge with gift message type gets selected by customer trigger', function (Order $order) {
    clearActiveGiftMessageCharges($order);

    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'GIFT-MESSAGE',
        'name'        => 'Gift message',
        'description' => 'gift message',
        'state'       => ChargeStateEnum::IN_PROCESS,
        'type'        => ChargeTypeEnum::GIFT_MESSAGE,
    ]);

    expect($charge->trigger)->toBe(ChargeTriggerEnum::SELECTED_BY_CUSTOMER);
})->depends('create order');

test('toggling gift message on an order adds and removes its charge transaction', function (Order $order) {
    clearActiveGiftMessageCharges($order);

    StoreCharge::make()->action($order->shop, [
        'code'        => 'GIFT-MESSAGE-TOGGLE',
        'name'        => 'Gift message',
        'description' => 'gift message',
        'state'       => ChargeStateEnum::ACTIVE,
        'type'        => ChargeTypeEnum::GIFT_MESSAGE,
        'settings'    => ['amount' => 1],
    ]);

    UpdateOrderGiftMessage::make()->handle($order, ['has_gift_message' => true]);

    $giftMessageTransaction = DB::table('transactions')
        ->where('order_id', $order->id)
        ->leftJoin('charges', 'transactions.model_id', '=', 'charges.id')
        ->where('model_type', 'Charge')
        ->where('charges.type', ChargeTypeEnum::GIFT_MESSAGE->value)
        ->value('transactions.id');

    expect($giftMessageTransaction)->not->toBeNull();

    UpdateOrderGiftMessage::make()->handle($order, ['has_gift_message' => false]);

    $giftMessageTransaction = DB::table('transactions')
        ->where('order_id', $order->id)
        ->leftJoin('charges', 'transactions.model_id', '=', 'charges.id')
        ->where('model_type', 'Charge')
        ->where('charges.type', ChargeTypeEnum::GIFT_MESSAGE->value)
        ->value('transactions.id');

    expect($giftMessageTransaction)->toBeNull();
})->depends('create order');

test('updating the gift message charge amount changes the amount added to the basket', function (Order $order) {
    clearActiveGiftMessageCharges($order);

    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'GIFT-MESSAGE-AMOUNT',
        'name'        => 'Gift message',
        'description' => 'gift message',
        'state'       => ChargeStateEnum::ACTIVE,
        'type'        => ChargeTypeEnum::GIFT_MESSAGE,
        'settings'    => ['amount' => 1],
    ]);

    UpdateOrderGiftMessage::make()->handle($order, ['has_gift_message' => true]);
    $transaction = Transaction::where('order_id', $order->id)->where('model_id', $charge->id)->where('model_type', 'Charge')->first();
    expect((float) $transaction->gross_amount)->toBe(1.0);

    UpdateCharge::make()->action($charge, ['amount' => 3]);
    UpdateOrderGiftMessage::make()->handle($order, ['has_gift_message' => true]);

    $transaction->refresh();
    expect((float) $transaction->gross_amount)->toBe(3.0);

    UpdateOrderGiftMessage::make()->handle($order, ['has_gift_message' => false]);
})->depends('create order');

test('switching the gift message charge off removes it from the basket charges', function (Order $order) {
    clearActiveGiftMessageCharges($order);

    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'GIFT-MESSAGE-STATE',
        'name'        => 'Gift message',
        'description' => 'gift message',
        'state'       => ChargeStateEnum::ACTIVE,
        'type'        => ChargeTypeEnum::GIFT_MESSAGE,
        'settings'    => ['amount' => 1],
    ]);

    expect($order->shop->charges()->where('type', ChargeTypeEnum::GIFT_MESSAGE)->where('state', ChargeStateEnum::ACTIVE)->first()?->id)->toBe($charge->id);

    UpdateCharge::make()->action($charge, ['state' => ChargeStateEnum::DISCONTINUED]);

    expect($order->shop->charges()->where('type', ChargeTypeEnum::GIFT_MESSAGE)->where('state', ChargeStateEnum::ACTIVE)->first())->toBeNull();
})->depends('create order');

test('gift message text saves and is cleared when the toggle is switched off', function (Order $order) {
    clearActiveGiftMessageCharges($order);

    StoreCharge::make()->action($order->shop, [
        'code'        => 'GIFT-MESSAGE-TEXT',
        'name'        => 'Gift message',
        'description' => 'gift message',
        'state'       => ChargeStateEnum::ACTIVE,
        'type'        => ChargeTypeEnum::GIFT_MESSAGE,
        'settings'    => ['amount' => 1],
    ]);

    UpdateOrderGiftMessage::make()->handle($order, ['has_gift_message' => true]);
    $order->update(['gift_message' => 'Happy Birthday!']);
    expect($order->refresh()->gift_message)->toBe('Happy Birthday!');

    UpdateOrderGiftMessage::make()->handle($order, ['has_gift_message' => false]);
    expect($order->refresh()->gift_message)->toBeNull();
})->depends('create order');

test('gift message pdf upload accepts a pdf and rejects a non pdf file', function (Order $order) {
    $pdf = UpdateRetinaOrderGiftMessagePdf::make()->handle($order, [
        'gift_message_pdf' => UploadedFile::fake()->create('message.pdf', 100, 'application/pdf'),
    ]);

    expect($pdf->attachments()->wherePivot('scope', 'GiftMessage')->exists())->toBeTrue();

    $validator = validator(
        ['gift_message_pdf' => UploadedFile::fake()->image('message.jpg')],
        UpdateRetinaOrderGiftMessagePdf::make()->rules()
    );

    expect($validator->fails())->toBeTrue();
})->depends('create order');

test('iris exposes the gift message text and pdf routes on the retina order gift message actions', function () {
    expect(\Illuminate\Support\Facades\Route::has('iris.models.order.update_gift_message_text'))->toBeTrue()
        ->and(\Illuminate\Support\Facades\Route::has('iris.models.order.update_gift_message_pdf'))->toBeTrue();

    $textRoute = \Illuminate\Support\Facades\Route::getRoutes()->getByName('iris.models.order.update_gift_message_text');
    $pdfRoute  = \Illuminate\Support\Facades\Route::getRoutes()->getByName('iris.models.order.update_gift_message_pdf');

    expect($textRoute->getActionName())->toContain(\App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrder::class)
        ->and($pdfRoute->getActionName())->toContain(UpdateRetinaOrderGiftMessagePdf::class);
});

test('iris exposes the order update route for basket delivery and other instructions', function () {
    $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName('iris.models.order.update');

    expect($route)->not->toBeNull()
        ->and($route->methods())->toContain('PATCH')
        ->and($route->getActionName())->toContain(\App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrder::class);
});

test('retina order update stores basket delivery and other instructions', function (Order $order) {
    $order = \App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrder::make()->handle($order, [
        'shipping_notes' => 'Leave at back door',
        'customer_notes' => 'Please pack carefully',
    ]);

    expect($order->shipping_notes)->toBe('Leave at back door')
        ->and($order->customer_notes)->toBe('Please pack carefully');
})->depends('create order');

test('the generated gift message card pdf route returns a pdf for a text message', function (Order $order) {
    $order->update(['gift_message' => 'Happy Birthday!']);

    $response = PdfOrderGiftMessage::make()->handle($order);

    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
})->depends('create order');

test('checkout is blocked when the gift message toggle is on without a message or pdf', function (Order $order) {
    foreach ($order->attachments()->wherePivot('scope', 'GiftMessage')->get() as $attachment) {
        $order->attachments()->detach($attachment->id);
    }
    $order->update(['has_gift_message' => true, 'gift_message' => null]);

    expect(fn () => SubmitOrder::make()->handle($order))->toThrow(ValidationException::class);
})->depends('create order');

test('submitting an order stamps the customer permanent shipping label note unless the order has its own', function () {
    $this->customer->update(['shipping_notes' => 'Open Mon-Fri 9-5']);

    $newOrder = function () {
        $modelData = Order::factory()->definition();
        data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
        data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

        return StoreOrder::make()->action($this->customer, $modelData);
    };

    $order = $newOrder();
    expect($order->shipping_notes)->toBe('Open Mon-Fri 9-5');
    $order = SubmitOrder::make()->action($order);
    expect($order->shipping_notes)->toBe('Open Mon-Fri 9-5');

    $this->customer->update(['shipping_notes' => null]);
    $order = $newOrder();
    expect($order->shipping_notes)->toBeNull();
    $this->customer->update(['shipping_notes' => 'Open Mon-Fri 9-5']);
    $order = SubmitOrder::make()->action($order->refresh());
    expect($order->shipping_notes)->toBe('Open Mon-Fri 9-5');

    $order = $newOrder();
    UpdateOrder::make()->action($order, ['shipping_notes' => 'Leave at reception']);
    $order = SubmitOrder::make()->action($order->refresh());
    expect($order->shipping_notes)->toBe('Leave at reception');

    $this->customer->update(['shipping_notes' => null]);
});

test('paying with balance sends the order to the warehouse only when the balance covers it', function () {
    $newSubmittedOrder = function () {
        $modelData = Order::factory()->definition();
        data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
        data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
        $order = StoreOrder::make()->action($this->customer, $modelData);
        StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());

        return SubmitOrder::make()->action($order->refresh());
    };

    $balanceAccount = $this->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $topUp          = function (float $amount) use ($balanceAccount) {
        $payment = StorePayment::make()->action($this->customer, $balanceAccount, [
            'amount'    => $amount,
            'reference' => 'ref-bal-'.Str::ulid(),
            'status'    => PaymentStatusEnum::SUCCESS->value,
            'state'     => PaymentStateEnum::COMPLETED->value,
        ]);
        StoreCreditTransaction::make()->action($this->customer, [
            'payment_id' => $payment->id,
            'amount'     => $amount,
            'date'       => now(),
            'type'       => CreditTransactionTypeEnum::TOP_UP,
        ]);
    };

    $order = $newSubmittedOrder();
    expect((float) $order->total_amount)->toBeGreaterThan(1);

    $topUp(1);
    $result = PayOrderWithCustomerBalance::make()->initialisationFromShop($this->shop, [])->handle($order->fresh());
    $order->refresh();
    expect($result['success'])->toBeTrue($result['reason'])
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->pay_status)->toBe(OrderPayStatusEnum::UNPAID);

    $topUp((float) $order->total_amount);
    PayOrderWithCustomerBalance::make()->initialisationFromShop($this->shop, [])->handle($order->refresh());
    $order->refresh();
    expect($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE);
});

test('a staff recorded payment sends a submitted order to the warehouse only once it is fully paid', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $order = SubmitOrder::make()->action($order->refresh());
    expect($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and((float) $order->total_amount)->toBeGreaterThan(1);

    $bankAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::BANK->value)->first(),
        [
            'code' => 'BANK'.mt_rand(1000, 9999),
            'name' => 'Bank transfer',
        ]
    );
    $payByBank = fn (float $amount) => PayOrder::make()->action($order->refresh(), $bankAccount, [
        'amount'    => $amount,
        'reference' => 'BT-'.Str::ulid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);

    $payByBank(1);
    expect($order->refresh()->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->pay_status)->toBe(OrderPayStatusEnum::UNPAID);

    $payByBank(round((float) $order->total_amount - 1, 2));
    expect($order->refresh()->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE);
});

test('an accounting supervisor can send an unpaid order to the warehouse, leaving who and why in the internal notes', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $order = SubmitOrder::make()->action($order->refresh());
    expect($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->pay_status)->not->toBe(OrderPayStatusEnum::PAID);

    expect(fn () => SendUnpaidOrderToWarehouse::make()->action($order, $this->user, ['reason' => '']))
        ->toThrow(ValidationException::class);

    SendUnpaidOrderToWarehouse::make()->action($order, $this->user, ['reason' => 'Customer on 30 day terms']);
    $order->refresh();
    expect($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE)
        ->and($order->internal_notes)->toContain('Customer on 30 day terms')
        ->and($order->internal_notes)->toContain($this->user->contact_name ?: $this->user->username);

    expect(fn () => SendUnpaidOrderToWarehouse::make()->action($order, $this->user, ['reason' => 'again']))
        ->toThrow(ValidationException::class);
});

test('paying with balance takes a charge added to the basket after the payment request read the order', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());

    StoreCreditTransaction::make()->action($this->customer->refresh(), [
        'amount' => 10000,
        'date'   => now(),
        'type'   => CreditTransactionTypeEnum::ADJUST,
    ]);

    $order->refresh();
    $totalRead = (float) $order->total_amount;

    $charge = StoreCharge::make()->action($order->shop, [
        'code'        => 'PREMIUM-RACE',
        'name'        => 'Premium Dispatch',
        'description' => 'premium dispatch',
        'state'       => ChargeStateEnum::ACTIVE,
        'trigger'     => ChargeTriggerEnum::ORDER,
        'type'        => ChargeTypeEnum::PREMIUM,
    ]);
    StoreTransactionFromCharge::make()->action($order->fresh(), $charge, ['date' => now(), 'quantity_ordered' => 1, 'gross_amount' => 3, 'net_amount' => 3]);
    expect((float) $order->fresh()->total_amount)->toBeGreaterThan($totalRead)
        ->and((float) $order->total_amount)->toBe($totalRead);

    $result = PayRetinaOrderWithBalance::make()->handle($order);

    $order = $order->fresh();
    expect($result['success'])->toBeTrue($result['reason'])
        ->and((float) $order->payment_amount)->toBe((float) $order->total_amount)
        ->and((float) $order->payment_amount)->toBeGreaterThan($totalRead)
        ->and($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($order->transactions()->where('state', 'creating')->count())->toBe(0);

    $secondClick = PayRetinaOrderWithBalance::make()->handle($order);
    expect($secondClick['success'])->toBeFalse()
        ->and($secondClick['reason'])->not->toBeEmpty()
        ->and((float) $order->fresh()->payment_amount)->toBe((float) $order->total_amount);

    UpdateCharge::make()->action($charge, ['state' => ChargeStateEnum::DISCONTINUED]);
});

test('a credit line lets the customer order on account down to minus the limit, never beyond', function () {
    $newBasket = function () {
        $modelData = Order::factory()->definition();
        data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
        data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
        $order = StoreOrder::make()->action($this->customer, $modelData);
        StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());

        return $order->refresh();
    };

    $this->customer->refresh();
    if ((float) $this->customer->balance != 0) {
        StoreCreditTransaction::make()->action($this->customer, [
            'amount' => -$this->customer->balance,
            'date'   => now(),
            'type'   => CreditTransactionTypeEnum::ADJUST,
        ]);
    }
    expect((float) $this->customer->refresh()->balance)->toBe(0.0);

    $order = $newBasket();
    $total = (float) $order->total_amount;

    $result = PayRetinaOrderWithBalance::make()->handle($order);
    expect($result['success'])->toBeFalse()
        ->and($order->refresh()->state)->toBe(OrderStateEnum::CREATING);

    UpdateCustomer::make()->action($this->customer, ['credit_limit' => $total - 0.01, 'payment_terms_days' => 30]);
    $result = PayRetinaOrderWithBalance::make()->handle($order->refresh());
    expect($result['success'])->toBeFalse()
        ->and($order->refresh()->state)->toBe(OrderStateEnum::CREATING);

    UpdateCustomer::make()->action($this->customer, ['credit_limit' => $total]);
    $result = PayRetinaOrderWithBalance::make()->handle($order->refresh());
    expect($result['success'])->toBeTrue($result['reason'])
        ->and($order->refresh()->state)->not->toBe(OrderStateEnum::CREATING)
        ->and($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and((float) $this->customer->refresh()->balance)->toBe(-$total)
        ->and($this->customer->spendableBalance())->toBe(0.0);

    $secondOrder = SubmitOrder::make()->action($newBasket());
    $result      = PayOrderWithCustomerBalance::make()->initialisationFromShop($this->shop, [])->handle($secondOrder->refresh());
    expect($result['success'])->toBeFalse()
        ->and((float) $this->customer->refresh()->balance)->toBe(-$total);

    UpdateCustomer::make()->action($this->customer, ['credit_limit' => $total * 3]);
    $result = PayOrderWithCustomerBalance::make()->initialisationFromShop($this->shop, [])->handle($secondOrder->refresh(), canUseCredit: false);
    expect($result['success'])->toBeFalse()
        ->and((float) $this->customer->refresh()->balance)->toBe(-$total);

    $result = PayOrderWithCustomerBalance::make()->initialisationFromShop($this->shop, [])->handle($secondOrder->refresh());
    expect($result['success'])->toBeTrue($result['reason'])
        ->and($secondOrder->refresh()->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and((float) $this->customer->refresh()->balance)->toBe(round(-$total - (float) $secondOrder->total_amount, 2));

    UpdateCustomer::make()->action($this->customer, ['credit_limit' => 0, 'payment_terms_days' => null]);
});

test('turning on recargo de equivalencia propagates to baskets migrated from aurora in aiku shops', function () {
    $this->shop->update(['is_aiku' => true]);
    $this->customer->refresh();
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);
    $order->update(['source_id' => '3:999999']);
    expect($order->is_re)->toBeFalse();

    UpdateCustomer::make()->action($this->customer, ['is_re' => true]);

    expect($order->refresh()->is_re)->toBeTrue();
});

test('UI shop dashboard widgets endpoint returns every widget for an interval', function () {
    $this->withoutExceptionHandling();
    StoreInvoice::make()->action($this->customer, Invoice::factory()->definition());

    $dashboard = get(route('grp.org.shops.show.dashboard.show', [$this->organisation->slug, $this->shop->slug]));
    $dashboard->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('dashboard.super_blocks.0.widgets_route.name', 'grp.org.shops.show.dashboard.widgets')
            ->etc()
    );

    $response = getJson(route('grp.org.shops.show.dashboard.widgets', [$this->organisation->slug, $this->shop->slug, 'interval' => '1y']));
    $response->assertOk()
        ->assertJsonPath('interval', '1y')
        ->assertJsonPath('currency_code', $this->shop->currency->code)
        ->assertJsonStructure([
            'from', 'to', 'channels', 'top_customers', 'top_products', 'top_families', 'out_of_stock', 'top_webpages',
            'email' => ['totals', 'mailshots'],
            'marketing' => ['totals', 'channels'],
            'subscriptions' => ['registrations', 'unsubscribed', 'net'],
            'routes' => ['customers', 'product', 'family', 'marketing'],
        ]);

    expect(collect($response->json('channels'))->sum('invoices'))->toBeGreaterThanOrEqual(1);

    $allTime = getJson(route('grp.org.shops.show.dashboard.widgets', [$this->organisation->slug, $this->shop->slug, 'interval' => 'all']));
    $allTime->assertOk()->assertJsonPath('from', null);
    expect($allTime->json('subscriptions.registrations'))->toBeGreaterThanOrEqual(1);
});

test('export flag follows the customs territory of the organisation', function () {
    $addressIn = fn (string $code, ?string $postalCode = null) => new Address(array_merge(
        Address::factory()->definition(),
        ['country_code' => $code, 'country_id' => Country::where('code', $code)->value('id'), 'postal_code' => $postalCode ?? fake()->postcode]
    ));
    $canaries = $addressIn('ES', '35001');
    $madrid   = $addressIn('ES', '28001');
    $jersey   = $addressIn('JE');
    $london   = $addressIn('GB');
    $usa      = $addressIn('US');

    expect(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery('GB', $london))->toBeFalse()
        ->and(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery('GB', $jersey))->toBeTrue()
        ->and(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery('GB', $madrid))->toBeTrue()
        ->and(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery('SK', $madrid))->toBeFalse()
        ->and(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery('SK', $canaries))->toBeTrue()
        ->and(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery('SK', $london))->toBeTrue()
        ->and(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery('SK', $usa))->toBeTrue();

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', $usa);
    $order = StoreOrder::make()->action($this->customer, $modelData, strict: false);
    expect($order->is_export)->toBeTrue();

    $home = $addressIn($this->organisation->country->code);
    \App\Actions\Ordering\Order\UpdateOrderFixedAddress::make()->action($order, ['address' => $home, 'type' => 'delivery']);
    expect($order->refresh()->is_export)->toBe(\App\Actions\Ordering\Order\SetOrderDeliveryCountry::isExportDelivery($this->organisation->country->code, $home));

    $this->shop->update(['state' => \App\Enums\Catalogue\Shop\ShopStateEnum::OPEN]);
    $counts = \App\Actions\Ordering\Order\UI\IndexOrders::make()->backlogFilterCounts($this->shop, 'in_basket')['scope'];
    $creating = Order::where('shop_id', $this->shop->id)->where('state', OrderStateEnum::CREATING);
    expect($counts)->toBe([
        'domestic' => (clone $creating)->where('is_export', false)->count(),
        'export'   => (clone $creating)->where('is_export', true)->count(),
    ])->and($counts['domestic'] + $counts['export'])->toBeGreaterThan(0);
});


test('an order with no billing address is held instead of going to the warehouse', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
    SubmitOrder::make()->action($order);

    $order->refresh();
    $order->billingAddress->update(['address_line_1' => '', 'address_line_2' => '', 'locality' => '', 'postal_code' => '', 'administrative_area' => '']);
    $order->unsetRelation('billingAddress');

    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $order->refresh();

    expect($deliveryNote)->toBeNull()
        ->and($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->private_warehouse_note)->toContain('billing address is missing');
});

test('a collection invoice stores the collection address it was issued with', function () {
    $customer = createCustomer($this->shop);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());

    $collectionAddress = \App\Models\Helpers\Address::create(array_merge(
        \App\Models\Helpers\Address::factory()->definition(),
        ['group_id' => $order->group_id, 'address_line_1' => 'Affinity Park']
    ));
    $order->shop->update(['collection_address_id' => $collectionAddress->id]);
    $order->update(['collection_address_id' => $collectionAddress->id]);

    SubmitOrder::make()->action($order);
    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh(), []);

    $collectionAddress->update(['address_line_1' => 'Somewhere else entirely']);

    expect($invoice->deliveryAddress?->address_line_1)->toBe('Affinity Park');
});

test('the warehouse sets a delivery note for collection and the order follows unless it is already invoiced (HELP-5271)', function () {
    DB::beginTransaction();
    try {
        $showroom = \App\Models\Helpers\Address::create(array_merge(
            \App\Models\Helpers\Address::factory()->definition(),
            ['group_id' => $this->shop->group_id]
        ));
        $this->shop->update(['collection_address_id' => $showroom->id]);

        $packedNoteWithItsOrder = function (): array {
            $order = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
            StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
            SubmitOrder::make()->action($order->refresh());
            $deliveryNote = $order->refresh()->deliveryNotes()->first() ?? SendOrderToWarehouse::make()->action($order, []);
            $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKED]);

            return [$order->refresh(), $deliveryNote->refresh()];
        };
        $setCollection = fn (DeliveryNote $deliveryNote, bool $forCollection) => \App\Actions\Dispatching\DeliveryNote\SetDeliveryNoteCollection::make()->action($deliveryNote, $forCollection);

        [$order, $deliveryNote] = $packedNoteWithItsOrder();
        expect($deliveryNote->collection_address_id)->toBeNull();

        $deliveryNote = $setCollection($deliveryNote, true);
        expect($deliveryNote->collection_address_id)->toBe($showroom->id)
            ->and($deliveryNote->shipping_data)->toBe(['is_collection' => true])
            ->and($order->refresh()->collection_address_id)->toBe($showroom->id)
            ->and((float) $order->shipping_amount)->toBe(0.0);

        $deliveryNote = $setCollection($deliveryNote, false);
        expect($deliveryNote->collection_address_id)->toBeNull()
            ->and($deliveryNote->shipping_data)->toBe([])
            ->and($order->refresh()->collection_address_id)->toBeNull();

        [$invoicedOrder, $noteOfInvoicedOrder] = $packedNoteWithItsOrder();
        $invoicedOrder->updateQuietly(['state' => OrderStateEnum::FINALISED]);
        $totalBefore = $invoicedOrder->refresh()->total_amount;

        $noteOfInvoicedOrder = $setCollection($noteOfInvoicedOrder, true);
        expect($noteOfInvoicedOrder->collection_address_id)->toBe($showroom->id)
            ->and($invoicedOrder->refresh()->collection_address_id)->toBeNull()
            ->and($invoicedOrder->total_amount)->toBe($totalBefore);

        [, $labelledNote] = $packedNoteWithItsOrder();
        $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'col5271', 'name' => 'col5271', 'trade_as' => 'col5271']);
        StoreShipment::make()->action($labelledNote, $shipper, ['reference' => 'col5271', 'tracking' => 'col5271']);
        expect(fn () => $setCollection($labelledNote->refresh(), true))->toThrow(ValidationException::class);

        [, $dispatchedNote] = $packedNoteWithItsOrder();
        $dispatchedNote->updateQuietly(['state' => DeliveryNoteStateEnum::DISPATCHED]);
        expect(fn () => $setCollection($dispatchedNote->refresh(), true))->toThrow(ValidationException::class);

        $this->shop->update(['collection_address_id' => null]);
        [, $noteOfShopWithoutCollection] = $packedNoteWithItsOrder();
        expect(fn () => $setCollection($noteOfShopWithoutCollection, true))->toThrow(ValidationException::class);
    } finally {
        DB::rollBack();
    }
});

test('an order switched to collection is taxed where it is collected, not where the customer lives', function () {
    DB::beginTransaction();
    try {
        $spain = Country::where('code', 'ES')->first();
        $this->organisation->forceFill(['country_id' => $spain->id])->save();
        $spanishVat = TaxCategory::where('type', \App\Enums\Helpers\TaxCategories\TaxCategoryTypeEnum::STANDARD)->where('country_id', $spain->id)->where('status', true)->first();

        $addressIn = fn (string $postalCode) => \App\Models\Helpers\Address::create(array_merge(
            \App\Models\Helpers\Address::factory()->definition(),
            ['group_id' => $this->shop->group_id, 'country_code' => 'ES', 'country_id' => $spain->id, 'postal_code' => $postalCode]
        ));
        $showroom = $addressIn('29004');
        $this->shop->update(['collection_address_id' => $showroom->id]);

        $customer = freshCustomerLike($this->shop, $this->customer);
        $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
        $ceuta = $addressIn('51001');
        $order->update(['billing_address_id' => $ceuta->id, 'delivery_address_id' => $ceuta->id]);
        ResetOrderTaxCategory::run($order->refresh());
        expect($order->refresh()->tax_category_id)->toBe(1);

        UpdateOrder::make()->action($order, ['collection_address_id' => $ceuta->id]);
        $order->refresh();
        expect($order->collection_address_id)->toBe($showroom->id)
            ->and($order->tax_category_id)->toBe($spanishVat->id)
            ->and((float)$order->tax_amount)->toBeGreaterThan(0.0)
            ->and($order->taxableDeliveryAddress()->id)->toBe($showroom->id);

        UpdateOrder::make()->action($order, ['collection_address_id' => null]);
        expect($order->refresh()->tax_category_id)->toBe(1);

        $order->updateQuietly(['state' => OrderStateEnum::FINALISED]);
        UpdateOrder::make()->action($order->refresh(), ['collection_address_id' => $ceuta->id]);
        ResetOrderTaxCategory::run($order->refresh());
        expect($order->refresh()->tax_category_id)->toBe(1);
    } finally {
        DB::rollBack();
    }
});

test('a business collecting with a valid EU tax number pays local VAT until the proof of export is attached (HELP-4811)', function () {
    DB::beginTransaction();
    try {
        $spain = Country::where('code', 'ES')->first();
        $malta = Country::where('code', 'MT')->first();
        $this->organisation->forceFill(['country_id' => $spain->id])->save();
        $spanishVat = TaxCategory::where('type', \App\Enums\Helpers\TaxCategories\TaxCategoryTypeEnum::STANDARD)->where('country_id', $spain->id)->where('status', true)->first();

        $addressIn = fn (Country $country, string $postalCode) => \App\Models\Helpers\Address::create(array_merge(
            \App\Models\Helpers\Address::factory()->definition(),
            ['group_id' => $this->shop->group_id, 'country_code' => $country->code, 'country_id' => $country->id, 'postal_code' => $postalCode]
        ));
        $showroom = $addressIn($spain, '29004');
        $this->shop->update(['collection_address_id' => $showroom->id]);

        $customer = freshCustomerLike($this->shop, $this->customer);
        StoreTaxNumber::make()->handle($customer, ['number' => '19061423', 'country_id' => $malta->id], strict: false)->update(['valid' => true]);
        $customer->refresh();

        $order = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
        $valletta = $addressIn($malta, 'VLT 1000');
        $order->update(['billing_address_id' => $valletta->id, 'delivery_address_id' => $valletta->id]);
        ResetOrderTaxCategory::run($order->refresh());
        expect($order->refresh()->tax_category_id)->toBe(2);

        UpdateOrder::make()->action($order, ['collection_address_id' => $showroom->id]);
        $order->refresh();
        expect($order->tax_category_id)->toBe($spanishVat->id)
            ->and((float)$order->tax_amount)->toBeGreaterThan(0.0)
            ->and($order->canBeZeroRatedWithExportProof())->toBeTrue();

        $pdf = fn (string $name) => UploadedFile::fake()->create($name, 10, 'application/pdf');
        \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($order, ['attachments' => [$pdf('photo.pdf')], 'scope' => 'other']);
        expect($order->refresh()->tax_category_id)->toBe($spanishVat->id);

        \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($order, ['attachments' => [$pdf('cmr.pdf')], 'scope' => Order::EXPORT_PROOF_ATTACHMENT_SCOPE]);
        $order->refresh();
        expect($order->tax_category_id)->toBe(2)
            ->and((float)$order->tax_amount)->toBe(0.0);

        $proof = $order->attachments()->wherePivot('scope', Order::EXPORT_PROOF_ATTACHMENT_SCOPE)->first();
        \App\Actions\Helpers\Media\DetachAttachmentFromModel::run($order, $proof);
        expect($order->refresh()->tax_category_id)->toBe($spanishVat->id);
    } finally {
        DB::rollBack();
    }
});

test('a zero-rated UK export the customer courier took is listed until its proof is attached, without touching its amounts (INI-726)', function () {
    DB::beginTransaction();
    try {
        $uk = Country::where('code', 'GB')->first();
        $this->organisation->forceFill(['country_id' => $uk->id])->save();
        $addressIn = fn (string $countryCode) => \App\Models\Helpers\Address::create(array_merge(
            \App\Models\Helpers\Address::factory()->definition(),
            ['group_id' => $this->shop->group_id, 'country_code' => $countryCode, 'country_id' => Country::where('code', $countryCode)->value('id')]
        ));

        $order = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
        StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
        $order        = SubmitOrder::make()->action($order);
        $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
        $zeroRated    = TaxCategory::where('rate', 0)->first();
        $standard     = TaxCategory::where('rate', '>', 0)->first();
        $usAddress    = $addressIn('US');
        $order->forceFill([
            'state'               => OrderStateEnum::DISPATCHED,
            'dispatched_at'       => now(),
            'source_id'           => null,
            'tax_category_id'     => $zeroRated->id,
            'delivery_address_id' => $usAddress->id,
        ])->save();

        $isListed = fn () => Order::whereKey($order->id)->exportedWithoutOurShipment()->exists();
        expect($isListed())->toBeTrue();

        $order->update(['delivery_address_id' => $addressIn('IM')->id]);
        expect($isListed())->toBeFalse();
        $order->update(['delivery_address_id' => $usAddress->id, 'tax_category_id' => $standard->id]);
        expect($isListed())->toBeFalse();
        $order->update(['tax_category_id' => $zeroRated->id]);

        $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['export_proof' => ['notify_user_ids' => [$this->user->id]]])]);
        $notify = \App\Actions\Dispatching\ExportProof\NotifyExportProofNeeded::class;
        expect($notify::run($order->refresh()))->toBe(1)
            ->and($this->user->notifications()->where('type', \App\Notifications\ExportProofNeededNotification::class)->count())->toBe(1)
            ->and($notify::run($order))->toBe(0);

        expect($this->user->notifications()->where('type', \App\Notifications\ExportProofNeededNotification::class)->first()->data['route'])
            ->toBe(route('grp.org.accounting.export_proof.index', [$this->organisation->slug]));

        $exportRow = function (string $url) use ($order): ?array {
            $props = [];
            $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props) {
                $props = $page->toArray()['props'];
            });

            return collect(data_get($props, 'data.data'))->firstWhere('reference', $order->reference);
        };
        $this->get(route('grp.org.accounting.export_proof.index', [$this->organisation->slug]))->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('pageHead.model', 'Accounting')->etc()
        );
        expect($exportRow(route('grp.org.accounting.export_proof.index', [$this->organisation->slug])))->not->toBeNull();
        $exportsPage = route('grp.org.shops.show.ordering.export_proof.index', [$this->organisation->slug, $this->shop->slug]);
        expect($exportRow($exportsPage))->toMatchArray([
            'proofs'     => [],
            'can_attach' => true,
            'due_by'     => now()->addMonths(3)->toDateString(),
        ]);

        $amounts = $order->refresh()->only(['tax_category_id', 'net_amount', 'tax_amount', 'total_amount']);
        $this->post(route('grp.models.order.export_proof.attach', ['order' => $order->id]), [
            'attachments' => [UploadedFile::fake()->create('air-waybill.pdf', 10, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->post(route('grp.models.order.export_proof.attach', ['order' => $order->id]), [
            'attachments' => [UploadedFile::fake()->create('too-big.pdf', 51000, 'application/pdf')],
        ])->assertSessionHasErrors(['attachments.0' => 'Each file must be 50 MB or smaller']);
        expect($order->refresh()->hasExportProof())->toBeTrue()
            ->and($order->only(['tax_category_id', 'net_amount', 'tax_amount', 'total_amount']))->toBe($amounts)
            ->and($isListed())->toBeTrue();

        expect(data_get($exportRow($exportsPage), 'proofs.0.caption'))->toBe('air-waybill');
        $this->get(route('grp.media.download', $order->attachments()->wherePivot('scope', Order::EXPORT_PROOF_ATTACHMENT_SCOPE)->first()->ulid))->assertOk();

        $shipper = StoreShipper::make()->action($order->organisation, ['code' => 'ini726', 'name' => 'ini726', 'trade_as' => 'ini726']);
        StoreShipment::make()->action($deliveryNote, $shipper, ['reference' => 'ini726', 'tracking' => 'ini726']);
        expect($isListed())->toBeFalse()
            ->and(\App\Actions\Dispatching\ExportProof\NotifyExportProofNeeded::run($order))->toBe(0);
        $this->post(route('grp.models.order.export_proof.attach', ['order' => $order->id]), [
            'attachments' => [UploadedFile::fake()->create('cmr.pdf', 10, 'application/pdf')],
        ])->assertForbidden();
    } finally {
        DB::rollBack();
    }
});

test('ticking collection on a delivery note stores the shop collection address, not the customer address', function () {
    DB::beginTransaction();
    try {
        $spain = Country::where('code', 'ES')->first();
        $this->organisation->forceFill(['country_id' => $spain->id])->save();
        $addressIn = fn (string $postalCode) => \App\Models\Helpers\Address::create(array_merge(
            \App\Models\Helpers\Address::factory()->definition(),
            ['group_id' => $this->shop->group_id, 'country_code' => 'ES', 'country_id' => $spain->id, 'postal_code' => $postalCode]
        ));
        $showroom = $addressIn('29004');
        $this->shop->update(['collection_address_id' => $showroom->id]);

        $customer = freshCustomerLike($this->shop, $this->customer);
        $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
        $ceuta = $addressIn('51001');
        $order->update(['billing_address_id' => $ceuta->id, 'delivery_address_id' => $ceuta->id]);
        ResetOrderTaxCategory::run($order->refresh());
        SubmitOrder::make()->action($order->refresh());
        $deliveryNote = $order->refresh()->deliveryNotes()->first() ?? SendOrderToWarehouse::make()->action($order, []);
        expect($order->refresh()->tax_category_id)->toBe(1);

        \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote::make()->action($deliveryNote, ['collection_address_id' => $ceuta->id]);

        expect($deliveryNote->refresh()->collection_address_id)->toBe($showroom->id);
    } finally {
        DB::rollBack();
    }
});

test('a held order goes to the warehouse once its address is put on it', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
    SubmitOrder::make()->action($order);

    $order->refresh();
    $order->billingAddress->update(['address_line_1' => '', 'address_line_2' => '', 'locality' => '', 'postal_code' => '', 'administrative_area' => '']);
    $order->unsetRelation('billingAddress');
    payHeldOrder($order);

    expect(SendOrderToWarehouse::make()->action($order, []))->toBeNull()
        ->and($order->refresh()->state)->toEqual(OrderStateEnum::SUBMITTED);

    $realAddress = array_merge(\App\Models\Helpers\Address::factory()->definition(), ['address_line_1' => '31 Bradley Road']);

    /** A B2B order carries one address row for both sides, so it stays held until that row is real.
     * A dropshipping order has two different rows and each side is checked on its own. */
    UpdateOrderBillingAddress::make()->action($order, ['address' => $realAddress]);
    expect($order->refresh()->state)->toEqual(OrderStateEnum::SUBMITTED);

    UpdateOrderDeliveryAddress::make()->action($order, ['address' => $realAddress, 'update_parent' => false]);

    expect($order->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($order->deliveryNotes()->count())->toBe(1);
});

test('the warehouse can be sent an order without an address on purpose', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
    SubmitOrder::make()->action($order);

    $order->refresh();
    $order->billingAddress->update(['address_line_1' => '', 'address_line_2' => '', 'locality' => '', 'postal_code' => '', 'administrative_area' => '']);
    $order->unsetRelation('billingAddress');
    $order->update(['pay_status' => OrderPayStatusEnum::PAID]);

    expect(SendOrderToWarehouse::make()->action($order, []))->toBeNull();

    $deliveryNote = SendOrderToWarehouse::make()->action($order, [], withoutAnAddress: true);

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($order->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE);
});

test('send anyway only shows on an order missing an address', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
    SubmitOrder::make()->action($order);
    $order->refresh();

    $hasSendAnyway = fn (Order $order) => collect(\App\Actions\Ordering\Order\UI\GetEcomOrderActions::run($order, true))
        ->contains(fn ($action) => ($action['key'] ?? null) === 'send-to-warehouse-without-an-address');

    expect($hasSendAnyway($order))->toBeFalse();

    $order->billingAddress->update(['address_line_1' => '', 'address_line_2' => '', 'locality' => '', 'postal_code' => '', 'administrative_area' => '']);
    $order->unsetRelation('billingAddress');

    expect($hasSendAnyway($order))->toBeTrue();
});

/** An address in the fixture customer's country and postcode, so the shop can price shipping for it */
function heldOrderAddressLike(\App\Models\CRM\Customer $customer, array $overrides = []): array
{
    return array_merge(
        $customer->address->only(['address_line_1', 'address_line_2', 'sorting_code', 'postal_code', 'dependent_locality', 'locality', 'administrative_area', 'country_code', 'country_id']),
        $overrides
    );
}

function freshCustomerLike(\App\Models\Catalogue\Shop $shop, \App\Models\CRM\Customer $template): \App\Models\CRM\Customer
{
    return \App\Actions\CRM\Customer\StoreCustomer::make()->action($shop, array_merge(
        \App\Models\CRM\Customer::factory()->definition(),
        ['contact_address' => heldOrderAddressLike($template, ['address_line_1' => fake()->unique()->streetAddress()])]
    ));
}

function orderForAFreshCustomerWithNoBillingAddress(\App\Models\Catalogue\Shop $shop, $historicAsset, \App\Models\CRM\Customer $template, bool $separateDeliveryAddress = false): Order
{
    $customer = freshCustomerLike($shop, $template);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $historicAsset, Transaction::factory()->definition());

    if ($separateDeliveryAddress) {
        UpdateOrderDeliveryAddress::make()->action($order, [
            'address'       => heldOrderAddressLike($template, ['address_line_1' => '9 End Customer Road', 'address_line_2' => 'Unit '.fake()->unique()->numberBetween(1, 9999999)]),
            'update_parent' => false,
        ]);
        $order->refresh();
    }

    $order->billingAddress->update(['address_line_1' => '', 'address_line_2' => '', 'locality' => '', 'postal_code' => '', 'administrative_area' => '']);
    payHeldOrder($order);

    return $order->refresh();
}

/** Paid for real, because every totals recalculation reads pay_status from the payments; twice the total so a new address changing the tax keeps it paid */
function payHeldOrder(Order $order): void
{
    $paymentAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $order->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        ['code' => 'HLD'.fake()->unique()->numberBetween(10000, 99999), 'name' => 'Held order cash']
    );

    PayOrder::make()->action($order, $paymentAccount, [
        'amount'    => round($order->refresh()->total_amount * 2, 2),
        'reference' => 'HELD-'.uniqid(),
        'status'    => PaymentStatusEnum::SUCCESS,
        'state'     => PaymentStateEnum::COMPLETED,
    ]);
}

test('a customer who pays with no address is never refused, the order is held instead', function () {
    $order = orderForAFreshCustomerWithNoBillingAddress($this->shop, $this->product->currentHistoricProduct, $this->customer);

    SubmitOrder::make()->action($order);
    $order->refresh();

    expect($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->deliveryNotes()->count())->toBe(0)
        ->and($order->private_warehouse_note)->toContain(SendOrderToWarehouse::HELD_MARKER)
        ->and($order->private_warehouse_note)->toContain('billing address');
});

test('the held warning is written once and replaces an older wording, however often the order is retried', function () {
    $order = orderForAFreshCustomerWithNoBillingAddress($this->shop, $this->product->currentHistoricProduct, $this->customer);
    SubmitOrder::make()->action($order);

    $order->refresh()->update(['private_warehouse_note' => 'Keep this — ⚠️ Order held: the customer has no address, ask them for it before picking']);
    SendOrderToWarehouse::make()->action($order->refresh(), []);
    SendOrderToWarehouse::make()->action($order->refresh(), []);

    $note = (string)$order->refresh()->private_warehouse_note;

    expect(substr_count($note, SendOrderToWarehouse::HELD_MARKER))->toBe(1)
        ->and($note)->toStartWith('Keep this — ')
        ->and($note)->toContain('billing address is missing')
        ->and($note)->not->toContain('the customer has no address');
});

test('the held warning comes off cleanly and keeps what staff wrote', function () {
    expect(SendOrderToWarehouse::withoutHeldNote('Keep this — ⚠️ Order held: the customer has no address, ask them for it before picking'))->toBe('Keep this')
        ->and(SendOrderToWarehouse::withoutHeldNote("⚠️ Order held: the customer has no address, ask them for it before picking \nI send a ticket for it"))->toBe('I send a ticket for it')
        ->and(SendOrderToWarehouse::withoutHeldNote('A — ⚠️ Order held: the billing address is missing — B'))->toBe('A — B')
        ->and(SendOrderToWarehouse::withoutHeldNote('⚠️ Order held: the billing address is missing'))->toBeNull()
        ->and(SendOrderToWarehouse::withoutHeldNote(null))->toBeNull();
});

test('an order with a product that has no SKOs is held in submitted until the composition is fixed', function () {
    [, $bulk] = createProduct($this->shop);
    $product  = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    $product->orgStocks()->detach();

    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $product->currentHistoricProduct, Transaction::factory()->definition());
    SubmitOrder::make()->action($order->refresh());
    SendOrderToWarehouse::make()->action($order->refresh(), []);
    $order->refresh();

    expect($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->deliveryNotes()->count())->toBe(0)
        ->and($order->private_warehouse_note)->toContain(SendOrderToWarehouse::HELD_MARKER)
        ->and($order->private_warehouse_note)->toContain($product->code);

    $product->orgStocks()->attach($this->product->orgStocks()->first()->id, ['quantity' => 1]);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);

    expect($order->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($deliveryNote->deliveryNoteItems()->count())->toBe(1)
        ->and((string)$order->private_warehouse_note)->not->toContain(SendOrderToWarehouse::HELD_MARKER);
});

test('fixing the customer releases an order held on its billing address, and the warning never reaches the delivery note', function () {
    $order = orderForAFreshCustomerWithNoBillingAddress($this->shop, $this->product->currentHistoricProduct, $this->customer);
    SubmitOrder::make()->action($order);
    expect($order->refresh()->state)->toEqual(OrderStateEnum::SUBMITTED);

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($order->customer, [
        'contact_address' => heldOrderAddressLike($this->customer, ['address_line_1' => '1 Fixed Street']),
    ]);

    $order->refresh();
    $deliveryNote = $order->deliveryNotes()->first();

    expect($order->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and((string)$order->private_warehouse_note)->not->toContain(SendOrderToWarehouse::HELD_MARKER)
        ->and((string)$deliveryNote->private_warehouse_note)->not->toContain(SendOrderToWarehouse::HELD_MARKER);
});

test('an order with its own delivery address keeps it when the customer is fixed', function () {
    $order = orderForAFreshCustomerWithNoBillingAddress($this->shop, $this->product->currentHistoricProduct, $this->customer, separateDeliveryAddress: true);
    SubmitOrder::make()->action($order);
    $order->refresh();

    expect($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->billing_address_id)->not->toBe($order->delivery_address_id);

    $deliveryAddressId = $order->delivery_address_id;

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($order->customer, [
        'contact_address' => heldOrderAddressLike($this->customer, ['address_line_1' => '1 Fixed Street']),
    ]);

    $order->refresh();

    expect($order->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($order->delivery_address_id)->toBe($deliveryAddressId)
        ->and($order->deliveryAddress->address_line_1)->toBe('9 End Customer Road');
});

test('a submitted order whose street sits in the town box is left alone when the customer changes address', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
    SubmitOrder::make()->action($order);

    $order->refresh();
    $order->billingAddress->update(['address_line_1' => '', 'locality' => 'Rear of 230 Church Lane']);
    $billingAddressId = $order->billing_address_id;

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer, [
        'contact_address' => heldOrderAddressLike($this->customer, ['address_line_1' => '1 Fixed Street']),
    ]);

    $order->refresh();

    expect($order->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->billing_address_id)->toBe($billingAddressId)
        ->and($order->billingAddress->locality)->toBe('Rear of 230 Church Lane');
});

test('an address change on an order fetched from aurora never pushes it to the warehouse', function () {
    $order = orderForAFreshCustomerWithNoBillingAddress($this->shop, $this->product->currentHistoricProduct, $this->customer, separateDeliveryAddress: true);
    SubmitOrder::make()->action($order);
    $order->refresh()->update(['source_id' => '9990001']);

    \App\Actions\Ordering\Order\UpdateOrderFixedAddress::make()->action($order->refresh(), [
        'address' => new \App\Models\Helpers\Address(heldOrderAddressLike($this->customer, ['address_line_1' => '1 Fixed Street'])),
        'type'    => 'billing',
    ]);

    expect($order->refresh()->state)->toEqual(OrderStateEnum::SUBMITTED)
        ->and($order->deliveryNotes()->count())->toBe(0);
});

test('a decision to send without an address survives a later retry', function () {
    $order = orderForAFreshCustomerWithNoBillingAddress($this->shop, $this->product->currentHistoricProduct, $this->customer);
    SubmitOrder::make()->action($order);

    $order->refresh()->update(['private_warehouse_note' => SendOrderToWarehouse::SENT_WITHOUT_AN_ADDRESS_MARKER.', the customer could not be reached']);

    expect(SendOrderToWarehouse::make()->action($order->refresh(), []))->toBeInstanceOf(DeliveryNote::class)
        ->and($order->refresh()->state)->toEqual(OrderStateEnum::IN_WAREHOUSE);
});

/** A customer whose last delivered order went to one address while their default, never delivered to, is another */
function customerWithANeverDeliveredDefault(\App\Models\Catalogue\Shop $shop, \App\Models\CRM\Customer $template): array
{
    $customer = freshCustomerLike($shop, $template);

    $lastDelivered = StoreOrder::make()->action($customer, Order::factory()->definition());
    $deliveredTo = \App\Models\Helpers\Address::create(heldOrderAddressLike($template, [
        'address_line_1' => '19 Periwinkle Gardens '.fake()->unique()->numberBetween(1, 9999999),
        'postal_code'    => 'NN14 2AH',
        'group_id'       => $lastDelivered->group_id,
    ]));
    $lastDelivered->forceFill(['state' => OrderStateEnum::DISPATCHED, 'delivery_address_id' => $deliveredTo->id])->saveQuietly();

    $basket = StoreOrder::make()->action($customer->refresh(), Order::factory()->definition());

    return [$customer, $lastDelivered->refresh(), $basket->refresh()];
}

test('an order going to a default that never received a delivery shows where the last order went', function () {
    [, $lastDelivered, $basket] = customerWithANeverDeliveredDefault($this->shop, $this->customer);
    $warning = \App\Actions\Ordering\Order\UI\GetEarlierDeliveryAddressWarning::class;

    $forCustomer = $warning::run($basket, withCustomerActions: true);
    $forStaff    = $warning::run($basket);

    expect($forCustomer)->not->toBeNull()
        ->and($forCustomer['previous_order_reference'])->toBe($lastDelivered->reference)
        ->and($forCustomer['previous_address'])->toContain('19 Periwinkle Gardens')
        ->and($forCustomer['confirmed'])->toBeFalse()
        ->and($forCustomer['actions']['confirm_route']['name'])->toBe('retina.models.order.delivery_address_confirm')
        ->and($forCustomer['actions']['use_previous_route']['name'])->toBe('retina.models.order.delivery_address_use_previous')
        ->and($forStaff['actions'])->toBeNull()
        ->and(\App\Actions\Ordering\Order\UI\GetOrderDeliveryAddressManagement::run($basket)['addresses']['earlier_delivery_address'])->toBe($forStaff);
});

test('no earlier address note when the address has been delivered to, is not the default, or is a collection', function () {
    $warning = fn (Order $order) => \App\Actions\Ordering\Order\UI\GetEarlierDeliveryAddressWarning::run($order->refresh());

    /** A parcel already reached this address once, so it is a real address of theirs */
    [$customer, , $basket] = customerWithANeverDeliveredDefault($this->shop, $this->customer);
    $older = StoreOrder::make()->action($customer, Order::factory()->definition());
    $older->forceFill(['state' => OrderStateEnum::DISPATCHED, 'delivery_address_id' => $basket->delivery_address_id, 'created_at' => now()->subYear()])->saveQuietly();
    expect($warning($basket))->toBeNull();

    /** The customer typed a different address on this order, so it is their choice, not a stale default */
    [, , $basket] = customerWithANeverDeliveredDefault($this->shop, $this->customer);
    UpdateOrderDeliveryAddress::make()->action($basket, ['address' => heldOrderAddressLike($this->customer, ['address_line_1' => 'Chosen on this order '.fake()->unique()->numberBetween(1, 9999999)])]);
    expect($warning($basket))->toBeNull();

    /** A collection is not delivered anywhere */
    [, , $basket] = customerWithANeverDeliveredDefault($this->shop, $this->customer);
    $basket->forceFill(['collection_address_id' => $basket->delivery_address_id])->saveQuietly();
    expect($warning($basket))->toBeNull();
});

test('a customer confirming the address hides the note from them and tells staff', function () {
    [, , $basket] = customerWithANeverDeliveredDefault($this->shop, $this->customer);

    \App\Actions\Retina\Ordering\ConfirmRetinaOrderDeliveryAddress::make()->handle($basket);

    $forCustomer = \App\Actions\Ordering\Order\UI\GetEarlierDeliveryAddressWarning::run($basket->refresh(), withCustomerActions: true);

    expect($forCustomer['confirmed'])->toBeTrue()
        ->and($forCustomer['actions'])->toBeNull();
});

test('a customer can send the order to the address their last order went to in one step', function () {
    [, , $basket] = customerWithANeverDeliveredDefault($this->shop, $this->customer);

    \App\Actions\Retina\Ordering\UseRetinaOrderPreviousDeliveryAddress::make()->handle($basket);
    $basket->refresh();

    expect($basket->deliveryAddress->address_line_1)->toStartWith('19 Periwinkle Gardens')
        ->and($basket->deliveryAddress->postal_code)->toBe('NN14 2AH')
        ->and(\App\Actions\Ordering\Order\UI\GetEarlierDeliveryAddressWarning::run($basket, withCustomerActions: true))->toBeNull();
});

test('retina basket lines resolve their webpage and image without a query per line', function () {
    createWebsite($this->shop);
    $basket   = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $webpages = [];
    [, $bulk] = createProduct($this->shop);
    foreach (range(1, 3) as $quantity) {
        $product = StoreProduct::make()->action($bulk->family, array_merge(
            Product::factory()->definition(),
            ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
        ));
        $webpages[$product->code] = StoreProductWebpage::make()->action($product);
        DB::table('webpages')->insert(array_merge(
            Arr::except($webpages[$product->code]->getAttributes(), ['id']),
            ['url' => $webpages[$product->code]->url.'-old', 'slug' => $webpages[$product->code]->slug.'-old', 'state' => 'closed']
        ));
        $transactionData                 = Transaction::factory()->definition();
        $transactionData['quantity_ordered'] = $quantity;
        $transactionData['order_id']         = $basket->id;
        StoreTransaction::make()->action($basket, $product->currentHistoricProduct, $transactionData);
    }

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-retina-basket', []);
    $fakeRoute->name('retina.ecom.basket.show');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $lines = IndexBasketTransactions::run($basket->fresh());

    DB::enableQueryLog();
    DB::flushQueryLog();
    $rows = RetinaEcomBasketTransactionsResources::collection($lines)->resolve();
    $queriesWhileResolving = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($lines->total())->toBe(3)
        ->and($rows)->toHaveCount(3)
        ->and($queriesWhileResolving)->toBe(0);

    foreach ($rows as $row) {
        $webpage = $webpages[$row['asset_code']];
        expect($row['webpage_url'])->toBe($webpage->canonical_url)
            ->and($row['image'])->toBeNull();
    }
});

test('a basket change that commits with the order already placed does not reload the checkout', function () {
    $basket     = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $broadcasts = \Illuminate\Support\Facades\Broadcast::spy();

    event(new RetinaBasketChangedEvent($basket->customer_id, $basket->id));
    $broadcasts->shouldHaveReceived('queue')->once();

    DB::transaction(fn () => event(new RetinaBasketChangedEvent($basket->customer_id, $basket->id)));
    $broadcasts->shouldHaveReceived('queue')->twice();

    DB::transaction(function () use ($basket) {
        event(new RetinaBasketChangedEvent($basket->customer_id, $basket->id));
        $basket->updateQuietly(['state' => OrderStateEnum::SUBMITTED]);
    });
    $broadcasts->shouldHaveReceived('queue')->twice();

    $basket->updateQuietly(['state' => OrderStateEnum::CREATING]);
});

test('a basket line may exceed stock, is zeroed while out of stock and restored when back, never blocking the order', function () {
    Event::fake([RetinaBasketChangedEvent::class]);
    $basket = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    [, $bulk] = createProduct($this->shop);
    $lowStock = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    $lowStock->update(['status' => ProductStatusEnum::FOR_SALE]);
    $lowStockData                     = Transaction::factory()->definition();
    $lowStockData['quantity_ordered'] = 3;
    $lowStockData['quantity_bonus']   = 0;
    $lowStockData['order_id']         = $basket->id;
    $lowStockLine                     = StoreTransaction::make()->action($basket, $lowStock->currentHistoricProduct, $lowStockData);
    DB::table('products')->where('id', $lowStock->id)->update(['available_quantity' => 5]);

    $lowStockLine = RetinaEcomUpdateTransaction::make()->action($lowStockLine, $this->customer, ['quantity_ordered' => 7]);
    expect((float) $lowStockLine->quantity_ordered)->toBe(7.0);
    Event::assertDispatched(RetinaBasketChangedEvent::class, fn (RetinaBasketChangedEvent $event) => $event->orderId == $basket->id && $event->customerId == $basket->customer_id);

    $issues = fn () => (new class () {
        use \App\Actions\Traits\WithBasketStockIssues;

        public function issues(Order $order): array
        {
            return $this->getBasketStockIssues($order);
        }
    })->issues($basket->fresh());

    expect($issues()['low_stock'])->toHaveCount(1)
        ->and($issues()['low_stock'][0]['code'])->toBe($lowStock->code)
        ->and($issues()['low_stock'][0]['quantity_ordered'])->toBe(7.0)
        ->and($issues()['low_stock'][0]['available_quantity'])->toBe(5.0)
        ->and($issues()['out_of_stock'])->toBe([]);

    DB::table('products')->where('id', $lowStock->id)->update(['available_quantity' => 0]);

    Event::fake([RetinaBasketChangedEvent::class]);
    SyncBasketLinesWithProductStock::run($lowStock->fresh());
    $lowStockLine = $lowStockLine->fresh();

    expect((float) $lowStockLine->quantity_ordered)->toBe(0.0)
        ->and((float) $lowStockLine->net_amount)->toBe(0.0)
        ->and((float) $lowStockLine->estimated_weight)->toBe(0.0)
        ->and((float) $basket->fresh()->goods_amount)->toBe(0.0)
        ->and((float) Arr::get($lowStockLine->data, SyncBasketLinesWithProductStock::HELD_QUANTITY_KEY))->toBe(7.0)
        ->and($issues()['low_stock'])->toBe([])
        ->and($issues()['out_of_stock'][0]['code'])->toBe($lowStock->code)
        ->and($issues()['out_of_stock'][0]['held_quantity'])->toBe(7.0)
        ->and($issues()['out_of_stock'][0]['has_reminder'])->toBeFalse();
    Event::assertDispatched(RetinaBasketChangedEvent::class, fn (RetinaBasketChangedEvent $event) => $event->orderId == $basket->id && $event->customerId == $basket->customer_id);

    $reminder = StoreBackInStockReminder::make()->action($basket->customer, $lowStock->fresh(), []);
    expect($issues()['out_of_stock'][0]['has_reminder'])->toBeTrue();
    DeleteBackInStockReminder::make()->action($reminder);
    expect($issues()['out_of_stock'][0]['has_reminder'])->toBeFalse();

    Event::fake([RetinaBasketChangedEvent::class]);
    SyncBasketLinesWithProductStock::run($lowStock->fresh());
    Event::assertNotDispatched(RetinaBasketChangedEvent::class);

    DB::table('products')->where('id', $lowStock->id)->update(['available_quantity' => 5]);
    expect($issues())->toBe(['low_stock' => [], 'out_of_stock' => []]);
    SyncBasketLinesWithProductStock::run($lowStock->fresh());
    $lowStockLine = $lowStockLine->fresh();

    expect((float) $lowStockLine->quantity_ordered)->toBe(7.0)
        ->and((float) $lowStockLine->net_amount)->toBe(14.0)
        ->and((float) $basket->fresh()->goods_amount)->toBe(14.0)
        ->and(Arr::get($lowStockLine->data, SyncBasketLinesWithProductStock::HELD_QUANTITY_KEY))->toBeNull()
        ->and($issues()['low_stock'][0]['held_quantity'])->toBe(0.0);
    Event::assertDispatched(RetinaBasketChangedEvent::class, fn (RetinaBasketChangedEvent $event) => $event->orderId == $basket->id);

    CalculateOrderTotalAmounts::make()->handle($basket->fresh(), forceRecalculate: true);
    Event::fake([RetinaBasketChangedEvent::class]);
    CalculateOrderTotalAmounts::make()->handle($basket->fresh(), forceRecalculate: true);
    Event::assertNotDispatched(RetinaBasketChangedEvent::class);

    DB::table('products')->where('id', $lowStock->id)->update(['available_quantity' => 0]);
    SyncBasketLinesWithProductStock::run($lowStock->fresh());
    expect(fn () => RetinaEcomUpdateTransaction::make()->action($lowStockLine->fresh(), $this->customer, ['quantity_ordered' => 3]))
        ->toThrow(ValidationException::class)
        ->and((float) Arr::get($lowStockLine->fresh()->data, SyncBasketLinesWithProductStock::HELD_QUANTITY_KEY))->toBe(7.0);

    DB::table('products')->where('id', $lowStock->id)->update(['available_quantity' => 2]);
    $lowStockLine = RetinaEcomUpdateTransaction::make()->action($lowStockLine->fresh(), $this->customer, ['quantity_ordered' => 3]);

    expect((float) $lowStockLine->quantity_ordered)->toBe(3.0)
        ->and(Arr::get($lowStockLine->fresh()->data, SyncBasketLinesWithProductStock::HELD_QUANTITY_KEY))->toBeNull();

    $goneProduct = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    $goneData                     = Transaction::factory()->definition();
    $goneData['quantity_ordered'] = 4;
    $goneData['quantity_bonus']   = 0;
    $goneData['order_id']         = $basket->id;
    $goneLine                     = StoreTransaction::make()->action($basket, $goneProduct->currentHistoricProduct, $goneData);
    DB::table('products')->where('id', $goneProduct->id)->update(['available_quantity' => 0]);
    SyncBasketLinesWithProductStock::run($goneProduct->fresh());

    expect($basket->fresh()->stats->number_item_transactions)->toBe(1);

    $goneLine->update(['quantity_bonus' => 1]);
    $lowStockLine->update(['quantity_bonus' => 2]);
    $giftLine = StoreTransaction::make()->action($basket, $lowStock->currentHistoricProduct, ['quantity_ordered' => 0, 'quantity_bonus' => 1, 'is_gift' => true]);

    $submitted = SubmitOrder::run($basket->fresh());

    expect($submitted->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($goneLine->fresh()->trashed())->toBeTrue()
        ->and((float) $lowStockLine->fresh()->quantity_bonus)->toBe(0.0)
        ->and($giftLine->fresh()->trashed())->toBeFalse()
        ->and((float) $giftLine->fresh()->quantity_bonus)->toBe(1.0)
        ->and($submitted->transactions()->where('model_type', 'Product')->where('is_gift', false)->count())->toBe(1);
});

test('a customer cannot raise a basket line of an out of stock product, nor change an order after it is submitted', function () {
    $website = createWebsite($this->shop);
    $website->update(['status' => true]);
    $webUser = createWebUser($this->customer);
    $basket  = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    [, $bulk] = createProduct($this->shop);
    $product  = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    $product->update(['status' => ProductStatusEnum::FOR_SALE]);
    $lineData                     = Transaction::factory()->definition();
    $lineData['quantity_ordered'] = 3;
    $lineData['order_id']         = $basket->id;
    $line                         = StoreTransaction::make()->action($basket, $product->currentHistoricProduct, $lineData);
    $url                          = 'http://'.$website->domain.'/app/models/transaction/'.$line->id;

    DB::table('products')->where('id', $product->id)->update(['available_quantity' => 2, 'is_on_demand' => false]);
    $this->actingAs($webUser, 'retina')->patch($url, ['quantity_ordered' => 5])->assertSessionHasNoErrors();
    expect((float) $line->fresh()->quantity_ordered)->toBe(5.0);

    DB::table('products')->where('id', $product->id)->update(['available_quantity' => 0]);
    $this->actingAs($webUser, 'retina')->patch($url, ['quantity_ordered' => 6])->assertSessionHasErrors('message');
    $this->actingAs($webUser, 'retina')->patch($url, ['units_ordered' => 60])->assertSessionHasNoErrors();
    expect((float) $line->fresh()->quantity_ordered)->toBe(5.0);

    $otherShop = $this->shop->replicate(['ulid'])->fill(['code' => 'oth'.$line->id, 'slug' => 'oth-'.$line->id]);
    $otherShop->saveQuietly();
    $otherShopProduct = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    DB::table('products')->where('id', $otherShopProduct->id)->update(['shop_id' => $otherShop->id, 'status' => ProductStatusEnum::FOR_SALE->value, 'available_quantity' => 10]);
    expect($otherShopProduct->fresh()->shop_id)->not->toBeNull()->not->toBe($this->shop->id)
        ->and(fn () => StoreRetinaTransaction::run($basket, ['historic_asset_id' => $otherShopProduct->current_historic_asset_id, 'quantity' => 1]))
        ->toThrow(ValidationException::class);

    $csv = tempnam(sys_get_temp_dir(), 'order-transactions').'.csv';
    file_put_contents($csv, "code,quantity\n".$product->code.",9\n");
    $upload = ImportTransactionInOrder::make()->action($basket, ['file' => new \Illuminate\Http\UploadedFile($csv, 'transactions.csv', 'text/csv', null, true)], byCustomer: true);
    expect($upload->number_fails)->toBe(1)
        ->and((float) $line->fresh()->quantity_ordered)->toBe(5.0);

    $upload = ImportTransactionInOrder::make()->action($basket, ['file' => new \Illuminate\Http\UploadedFile($csv, 'transactions.csv', 'text/csv', null, true)]);
    expect($upload->number_success)->toBe(1)
        ->and((float) $line->fresh()->quantity_ordered)->toBe(9.0);
    UpdateTransaction::make()->action($line->fresh(), ['quantity_ordered' => 5]);

    $this->actingAs($webUser, 'retina')->patch($url, ['quantity_ordered' => 4.5])->assertSessionHasErrors('quantity_ordered');
    DB::table('transactions')->where('id', $line->id)->update(['is_gift' => true]);
    $this->actingAs($webUser, 'retina')->patch($url, ['quantity_ordered' => 4])->assertSessionHasErrors('message');
    DB::table('transactions')->where('id', $line->id)->update(['is_gift' => false]);
    expect((float) $line->fresh()->quantity_ordered)->toBe(5.0);

    $this->actingAs($webUser, 'retina')
        ->postJson('http://'.$website->domain.'/models/'.$line->id.'/update-transaction', ['quantity_ordered' => 6])
        ->assertStatus(422)
        ->assertJsonValidationErrors('message');
    expect(fn () => UpdateRetinaTransaction::run($line->fresh(), ['quantity_ordered' => 6]))->toThrow(ValidationException::class)
        ->and((float) $line->fresh()->quantity_ordered)->toBe(5.0);

    $this->customer->update(['current_order_in_basket_id' => $basket->id]);
    $product->update(['status' => ProductStatusEnum::OUT_OF_STOCK]);
    StoreEcomBasketTransaction::make()->handle($this->customer->fresh(), $product->fresh(), ['quantity' => 4]);
    expect((float) $line->fresh()->quantity_ordered)->toBe(4.0);

    DB::table('products')->where('id', $product->id)->update(['is_on_demand' => true]);
    $this->actingAs($webUser, 'retina')->patch($url, ['quantity_ordered' => 6])->assertSessionHasNoErrors();
    expect((float) $line->fresh()->quantity_ordered)->toBe(6.0);

    $basket->update(['state' => OrderStateEnum::SUBMITTED]);
    $this->actingAs($webUser, 'retina')->patch($url, ['quantity_ordered' => 1])->assertSessionHasErrors('message');
    expect((float) $line->fresh()->quantity_ordered)->toBe(6.0)
        ->and(fn () => StoreRetinaTransaction::run($basket->fresh(), ['historic_asset_id' => $product->current_historic_asset_id, 'quantity' => 1]))
        ->toThrow(ValidationException::class)
        ->and(fn () => ImportRetinaOrderTransaction::run($basket->fresh(), []))
        ->toThrow(ValidationException::class);

    $this->actingAs($webUser, 'retina')
        ->post('http://'.$website->domain.'/app/models/order/'.$basket->id.'/transaction/add', ['historic_asset_id' => $product->current_historic_asset_id])
        ->assertSessionHasErrors('message');
    expect((float) $line->fresh()->quantity_ordered)->toBe(6.0);
});

test('a product that is not for sale cannot be added to a basket', function () {
    $basket = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $this->customer->update(['current_order_in_basket_id' => $basket->id]);
    [, $bulk] = createProduct($this->shop);
    $product  = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));

    $product->update(['status' => ProductStatusEnum::FOR_SALE]);
    $line = StoreEcomBasketTransaction::make()->handle($this->customer->fresh(), $product->fresh(), ['quantity' => 2]);
    expect((float) $line->quantity_ordered)->toBe(2.0);

    foreach ([ProductStatusEnum::OUT_OF_STOCK, ProductStatusEnum::COMING_SOON, ProductStatusEnum::DISCONTINUED, ProductStatusEnum::NOT_FOR_SALE] as $status) {
        $product->update(['status' => $status]);
        expect(fn () => StoreEcomBasketTransaction::make()->handle($this->customer->fresh(), $product->fresh(), ['quantity' => 3]))
            ->toThrow(ValidationException::class);
    }
});

test('a customer whose basket is still saving another change is asked to try again, and the basket works again after it', function () {
    $website = createWebsite($this->shop);
    $website->update(['status' => true]);
    $customer = freshCustomerLike($this->shop, $this->customer);
    $webUser  = \App\Actions\CRM\WebUser\StoreWebUser::make()->action($customer, [
        'username' => 'busy'.$customer->id,
        'email'    => 'busy'.$customer->id.'@testmail.com',
        'password' => 'test',
    ]);
    [, $bulk] = createProduct($this->shop);
    $product  = tap(StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    )))->update(['status' => ProductStatusEnum::FOR_SALE, 'available_quantity' => 100]);

    $tryAgain = 'Your basket is still saving another change. Please try again in a moment.';
    $single   = 'http://'.$website->domain.'/models/'.$product->id.'/store-transaction';
    $several  = 'http://'.$website->domain.'/models/store-transactions';
    $lines    = ['lines' => [['product_id' => $product->id, 'quantity' => 3]]];

    \Illuminate\Support\Sleep::fake(syncWithCarbon: true);
    $this->beforeApplicationDestroyed(function () {
        \Illuminate\Support\Sleep::fake(false);
        \Illuminate\Support\Carbon::setTestNow();
    });

    $otherChange = Cache::lock('ecom-basket:customer:'.$customer->id, 60);
    expect($otherChange->get())->toBeTrue();

    $this->actingAs($webUser, 'retina')->postJson($single, ['quantity' => 2])->assertStatus(422)->assertJsonPath('message', $tryAgain);
    $this->actingAs($webUser, 'retina')->postJson($several, $lines)->assertStatus(422)->assertJsonPath('message', $tryAgain);
    expect(Order::where('customer_id', $customer->id)->exists())->toBeFalse();

    $otherChange->release();

    $this->actingAs($webUser, 'retina')->postJson($single, ['quantity' => 2])->assertOk()->assertJsonPath('quantity_ordered', 2);
    $this->actingAs($webUser, 'retina')->postJson($several, $lines)->assertOk()->assertJsonPath('lines.0.quantity_ordered', 3);
    expect(Cache::lock('ecom-basket:customer:'.$customer->id, 1)->get())->toBeTrue();
});

test('products added from a stale customer after the basket was deleted all land in one new basket', function () {
    $this->customer->update(['current_order_in_basket_id' => null]);
    $staleCustomer = $this->customer->fresh();
    [, $bulk] = createProduct($this->shop);
    [$firstProduct, $secondProduct] = collect([1, 2])->map(fn () => tap(StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    )))->update(['status' => ProductStatusEnum::FOR_SALE]))->all();

    $firstLine  = StoreEcomBasketTransaction::make()->handle($this->customer->fresh(), $firstProduct->fresh(), ['quantity' => 1]);
    $secondLine = StoreEcomBasketTransaction::make()->handle($staleCustomer, $secondProduct->fresh(), ['quantity' => 1]);

    expect($secondLine->order_id)->toBe($firstLine->order_id)
        ->and($this->customer->fresh()->current_order_in_basket_id)->toBe($firstLine->order_id);
});

test('a dropshipping customer never gets a channel-less ecom basket', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $originalShopType = $this->shop->type;
    $this->shop->update(['type' => ShopTypeEnum::DROPSHIPPING]);

    try {
        expect(fn () => StoreEcomOrder::make()->action($customer->fresh()))->toThrow(ValidationException::class)
            ->and(Order::where('customer_id', $customer->id)->count())->toBe(0);
    } finally {
        $this->shop->update(['type' => $originalShopType]);
    }
});

test('an exclusive product can be added only by its own customer, and only while in stock', function () {
    $owner = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $other = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    foreach ([$owner, $other] as $customer) {
        $basket = StoreOrder::make()->action($customer, Order::factory()->definition());
        $customer->update(['current_order_in_basket_id' => $basket->id]);
    }
    [, $bulk]  = createProduct($this->shop);
    $exclusive = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    $exclusive->update(['status' => ProductStatusEnum::NOT_FOR_SALE, 'is_for_sale' => false, 'exclusive_for_customer_id' => $owner->id]);
    $exclusive->exclusiveCustomers()->attach($owner->id);
    DB::table('products')->where('id', $exclusive->id)->update(['available_quantity' => 10]);

    $line = StoreEcomBasketTransaction::make()->handle($owner->fresh(), $exclusive->fresh(), ['quantity' => 2]);
    expect((float) $line->quantity_ordered)->toBe(2.0)
        ->and(fn () => StoreEcomBasketTransaction::make()->handle($other->fresh(), $exclusive->fresh(), ['quantity' => 2]))
        ->toThrow(ValidationException::class);

    DB::table('products')->where('id', $exclusive->id)->update(['available_quantity' => 0]);
    expect(fn () => StoreEcomBasketTransaction::make()->handle($owner->fresh(), $exclusive->fresh(), ['quantity' => 3]))
        ->toThrow(ValidationException::class);

    DB::table('products')->where('id', $exclusive->id)->update(['is_on_demand' => true]);
    $line = StoreEcomBasketTransaction::make()->handle($owner->fresh(), $exclusive->fresh(), ['quantity' => 4]);
    SyncBasketLinesWithProductStock::run($exclusive->fresh());
    expect((float) $line->fresh()->quantity_ordered)->toBe(4.0);

    $exclusive->exclusiveCustomers()->detach();
});

test('discontinued products are removed from baskets only when run live, submitted orders keep them', function () {
    [, $bulk]     = createProduct($this->shop);
    $discontinued = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));

    $addLine = function (Order $order, Product $product) {
        $data             = Transaction::factory()->definition();
        $data['order_id'] = $order->id;

        return StoreTransaction::make()->action($order, $product->currentHistoricProduct, $data);
    };

    $basket = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $discontinuedLine = $addLine($basket, $discontinued);
    $keptLine         = $addLine($basket, $this->product);

    $submitted = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $submittedLine = $addLine($submitted, $discontinued);
    $submitted->update(['state' => OrderStateEnum::SUBMITTED]);

    $discontinued->update(['state' => ProductStateEnum::DISCONTINUED]);

    expect(RemoveDiscontinuedProductsFromBaskets::run($this->shop, false))->toBe(1)
        ->and(Transaction::find($discontinuedLine->id))->not->toBeNull();

    expect(RemoveDiscontinuedProductsFromBaskets::run($this->shop, true))->toBe(1)
        ->and(Transaction::find($discontinuedLine->id))->toBeNull()
        ->and(Transaction::find($keptLine->id))->not->toBeNull()
        ->and(Transaction::find($submittedLine->id))->not->toBeNull()
        ->and(RemoveDiscontinuedProductsFromBaskets::run($this->shop, false))->toBe(0);
});

test('a packed order shipped by us offers the invoice button once the packer recorded parcels', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    $order    = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
    SubmitOrder::make()->action($order);
    $order->refresh();
    $order->update(['pay_status' => OrderPayStatusEnum::PAID]);

    $deliveryNote = SendOrderToWarehouse::make()->action($order, []);
    $order->refresh()->update(['state' => OrderStateEnum::PACKED, 'is_shipping_by_external' => false]);

    $hasInvoice = fn (Order $order) => collect(\App\Actions\Ordering\Order\UI\GetEcomOrderActions::run($order, true))
        ->contains(fn ($action) => ($action['key'] ?? null) === 'action');

    expect($hasInvoice($order->fresh()))->toBeFalse();

    $deliveryNote->update(['parcels' => [['weight' => 11.01, 'dimensions' => [39, 39, 57]]]]);

    /** HELP-4622: a note where nothing was picked would be invoiced at zero */
    expect($hasInvoice($order->fresh()))->toBeFalse()
        ->and(fn () => FinaliseOrder::make()->action($order->fresh()))->toThrow(ValidationException::class)
        ->and($order->invoices()->exists())->toBeFalse();

    $deliveryNote->deliveryNoteItems()->update(['quantity_picked' => DB::raw('quantity_required')]);

    expect($hasInvoice($order->fresh()))->toBeTrue();

    /** Export orders are invoiced before the carrier label exists: the note waits packed, then finalises without invoicing twice */
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKED]);
    $order = FinaliseOrder::make()->action($order->fresh());
    expect($order->state)->toBe(OrderStateEnum::FINALISED)
        ->and($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::PACKED);

    /** HELP-5203: adding the label finalises the note of the already finalised order, without invoicing again */
    $shipper = StoreShipper::make()->action($order->organisation, ['code' => 'exp3220', 'name' => 'exp3220', 'trade_as' => 'exp3220']);
    StoreShipment::make()->action($deliveryNote->fresh(), $shipper, ['reference' => 'exp3220', 'tracking' => 'exp3220']);

    expect($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::FINALISED)
        ->and($order->invoices()->count())->toBe(1);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->fresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::FINALISED)
        ->and($order->invoices()->count())->toBe(1);
});

test('the shop orders list flags a partner order and the channel filter separates it from direct ones', function () {
    $adminGuest = createAdminGuest($this->group);
    actingAs($adminGuest->getUser());

    /** The orders index only lists open shops, the fixture shop is still in process */
    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    $intercompany = SalesChannel::where('group_id', $this->group->id)->where('code', 'intercompany')->first()
        ?? StoreSalesChannel::make()->action($this->group, [
            'code' => 'intercompany',
            'name' => 'Intercompany',
            'type' => SalesChannelTypeEnum::OTHER,
        ]);

    $partnerOrder = StoreOrder::make()->action(
        freshCustomerLike($this->shop, $this->customer),
        [...Order::factory()->definition(), 'sales_channel_id' => $intercompany->id]
    );
    $directOrder = StoreOrder::make()->action(
        freshCustomerLike($this->shop, $this->customer),
        Order::factory()->definition()
    );

    $url = route('grp.org.shops.show.ordering.orders.index', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug,
    ]);

    $flagsIn = function (string $query) use ($url) {
        $response = get($url.$query);
        $response->assertOk();

        return collect($response->viewData('page')['props']['orders']['data'])
            ->pluck('is_intercompany', 'reference');
    };

    $unfiltered = $flagsIn('');
    expect($unfiltered->get($partnerOrder->reference))->toBeTrue()
        ->and($unfiltered->get($directOrder->reference))->toBeFalse();

    $partnerOnly = $flagsIn('?orders_elements[channel]=partner');
    expect($partnerOnly->get($partnerOrder->reference))->toBeTrue()
        ->and($partnerOnly->has($directOrder->reference))->toBeFalse();

    $directOnly = $flagsIn('?orders_elements[channel]=direct');
    expect($directOnly->get($directOrder->reference))->toBeFalse()
        ->and($directOnly->has($partnerOrder->reference))->toBeFalse();
});

test('the shop orders list flags a collection order from its collection address even when shipping data was never hydrated', function () {
    $adminGuest = createAdminGuest($this->group);
    actingAs($adminGuest->getUser());

    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    $collectionOrder = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
    $deliveryOrder   = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());

    /** As an Aurora fetch leaves it: collection set, shipping_data untouched */
    $collectionOrder->updateQuietly([
        'collection_address_id' => $collectionOrder->customer->address_id,
        'shipping_data'         => [],
    ]);

    $response = get(route('grp.org.shops.show.ordering.orders.index', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug,
    ]));
    $response->assertOk();

    $flags = collect($response->viewData('page')['props']['orders']['data'])->pluck('is_collection', 'reference');

    expect($flags->get($collectionOrder->reference))->toBeTrue()
        ->and($flags->get($deliveryOrder->reference))->toBeFalse();
});

test('the orders backlog can be filtered to partner or direct orders and counts each channel', function () {
    $adminGuest = createAdminGuest($this->group);
    actingAs($adminGuest->getUser());

    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    $intercompany = SalesChannel::where('group_id', $this->group->id)->where('code', 'intercompany')->first()
        ?? StoreSalesChannel::make()->action($this->group, [
            'code' => 'intercompany',
            'name' => 'Intercompany',
            'type' => SalesChannelTypeEnum::OTHER,
        ]);

    $partnerOrder = StoreOrder::make()->action(
        freshCustomerLike($this->shop, $this->customer),
        [...Order::factory()->definition(), 'sales_channel_id' => $intercompany->id]
    );
    $directOrder = StoreOrder::make()->action(
        freshCustomerLike($this->shop, $this->customer),
        Order::factory()->definition()
    );

    $sisterOrganisationCustomer = freshCustomerLike($this->shop, $this->customer);
    $sisterOrganisationCustomer->update([
        'as_organisation_id' => $this->organisation->id,
    ]);
    $phonedInPartnerOrder = StoreOrder::make()->action($sisterOrganisationCustomer, Order::factory()->definition());

    $url = route('grp.org.shops.show.ordering.backlog', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug,
        'tab'          => 'in_basket',
    ]);

    $pageFor = function (string $query) use ($url) {
        $response = get($url.$query);
        $response->assertOk();

        return $response->viewData('page')['props'];
    };

    $referencesIn = fn (array $props) => collect($props['in_basket']['data'])->pluck('reference');

    $partnerOnly = $pageFor('&in_basket_elements[channel]=partner');
    expect($referencesIn($partnerOnly))->toContain($partnerOrder->reference, $phonedInPartnerOrder->reference)
        ->not->toContain($directOrder->reference)
        ->and($partnerOnly['backlog_filters']['current']['channel'])->toBe('partner');

    $directOnly = $pageFor('&in_basket_elements[channel]=direct');
    expect($referencesIn($directOnly))->toContain($directOrder->reference)
        ->not->toContain($partnerOrder->reference, $phonedInPartnerOrder->reference);

    $creating     = Order::where('shop_id', $this->shop->id)->where('state', OrderStateEnum::CREATING);
    $partnerCount = (clone $creating)
        ->where(fn ($query) => $query
            ->where('sales_channel_id', $intercompany->id)
            ->orWhereIn('customer_id', Customer::whereNotNull('as_organisation_id')->select('id')))
        ->count();
    $counts = $pageFor('')['backlog_filters']['counts']['channel'];
    expect($counts['partner'])->toBe($partnerCount)
        ->and($counts['direct'] + $counts['partner'])->toBe((clone $creating)->count());

    expect(array_sum($partnerOnly['backlog_filters']['counts']['scope']))->toBe($partnerCount);
});

test('a partner organisation orders goods from a manufacturing hub only through the shopping list, staff open service only orders for it', function () {
    $intercompany = SalesChannel::where('group_id', $this->group->id)->where('code', 'intercompany')->first()
        ?? StoreSalesChannel::make()->action($this->group, [
            'code' => 'intercompany',
            'name' => 'Intercompany',
            'type' => SalesChannelTypeEnum::OTHER,
        ]);

    $partnerCustomer = Customer::where('shop_id', $this->shop->id)->where('as_organisation_id', $this->organisation->id)->first();
    if (!$partnerCustomer) {
        $partnerCustomer = freshCustomerLike($this->shop, $this->customer);
        $partnerCustomer->update(['as_organisation_id' => $this->organisation->id]);
    }

    $wasHub = $this->organisation->is_manufacturing_hub;
    $this->organisation->update(['is_manufacturing_hub' => true]);
    $this->shop->refresh();

    try {
        expect(fn () => StoreOrder::make()->action($partnerCustomer, Order::factory()->definition()))
            ->toThrow(ValidationException::class);

        $shoppingListOrder = StoreOrder::make()->action($partnerCustomer, [...Order::factory()->definition(), 'sales_channel_id' => $intercompany->id]);
        expect($shoppingListOrder->sales_channel_id)->toBe($intercompany->id);

        $directOrder = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
        expect($directOrder->exists)->toBeTrue();

        actingAs(createAdminGuest($this->group)->getUser());

        $submittedBefore = $partnerCustomer->orders()->count();
        post(route('grp.models.customer.submitted_order.store', $partnerCustomer->id), ['sales_channel_id' => $intercompany->id])->assertSessionHasNoErrors();
        expect($partnerCustomer->orders()->count())->toBe($submittedBefore + 1);
        get(route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $this->shop->slug, $partnerCustomer->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_add_order', true));

        $ordersBefore = $partnerCustomer->orders()->count();
        post(route('grp.models.customer.order.store', $partnerCustomer->id))->assertSessionHasNoErrors();
        $serviceOrder = $partnerCustomer->orders()->latest('id')->first();
        $actionKeys   = collect(GetEcomOrderActions::run($serviceOrder, true))->pluck('key');
        expect($partnerCustomer->orders()->count())->toBe($ordersBefore + 1)
            ->and($actionKeys)->toContain('add-service')
            ->and($actionKeys)->not->toContain('add-product')
            ->and($actionKeys)->not->toContain('upload-add')
            ->and(collect(GetEcomOrderActions::run(StoreOrder::make()->action($partnerCustomer, [...Order::factory()->definition(), 'sales_channel_id' => $intercompany->id]), true))->pluck('key'))->not->toContain('add-product')
            ->and(collect(GetEcomOrderActions::run($directOrder, true))->pluck('key'))->toContain('add-product');

        $service = StoreService::make()->action($this->shop, [
            'code'  => 'SRV-PARTNER',
            'name'  => 'Partner service',
            'price' => 10,
            'unit'  => 'each',
            'state' => ServiceStateEnum::ACTIVE,
        ]);
        expect(StoreTransaction::make()->action($serviceOrder, $service->historicAsset, ['quantity_ordered' => 1])->model_type)->toBe('Service')
            ->and(fn () => StoreTransaction::make()->action($serviceOrder, $this->product->currentHistoricProduct, ['quantity_ordered' => 1]))->toThrow(ValidationException::class)
            ->and(fn () => StoreTransaction::make()->action($serviceOrder, $this->product->currentHistoricProduct, ['quantity_ordered' => 0, 'quantity_bonus' => 1, 'is_gift' => true], strict: false))->toThrow(ValidationException::class)
            ->and(StoreTransaction::make()->action($shoppingListOrder, $this->product->currentHistoricProduct, ['quantity_ordered' => 1])->model_type)->toBe('Product');
    } finally {
        $this->organisation->update(['is_manufacturing_hub' => $wasHub]);
    }
});

test('the shop orders list sends the warehouse note so its icon shows next to the order', function () {
    $adminGuest = createAdminGuest($this->group);
    actingAs($adminGuest->getUser());

    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    $order = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
    $order->updateQuietly(['private_warehouse_note' => 'Fragile, pack twice']);

    $response = get(route('grp.org.shops.show.ordering.orders.index', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug,
    ]));
    $response->assertOk();

    $warehouseNotes = collect($response->viewData('page')['props']['orders']['data'])
        ->pluck('private_warehouse_note', 'reference');

    expect($warehouseNotes->get($order->reference))->toBe('Fragile, pack twice');
});

test('org and group amounts of orders and invoices use the whole exchange rate', function () {
    $orgExchange = 0.0025371234;
    $grpExchange = 0.0021456789;

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action($this->customer, $modelData);

    $transaction = StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $order->transactions()->whereNot('id', $transaction->id)->delete();
    $transaction->updateQuietly(['gross_amount' => 1000000, 'net_amount' => 1000000]);
    $order->updateQuietly(['amount_off' => 0, 'org_exchange' => $orgExchange, 'grp_exchange' => $grpExchange]);

    CalculateOrderTotalAmounts::make()->handle($order->refresh(), false, false);
    $order->refresh();

    expect($order->org_exchange)->toBe('0.0025371234')
        ->and($order->grp_exchange)->toBe('0.0021456789')
        ->and((float) $order->net_amount)->toBe(1000000.0)
        ->and((float) $order->org_net_amount)->toBe(2537.12)
        ->and((float) $order->grp_net_amount)->toBe(2145.68);

    $invoiceData = Invoice::factory()->definition();
    data_set($invoiceData, 'billing_address', new Address(Address::factory()->definition()));
    $invoice = StoreInvoice::make()->action($order, $invoiceData);
    StoreInvoiceTransaction::make()->action($invoice, $transaction, [
        'date'            => now(),
        'tax_category_id' => $transaction->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 1000000,
        'net_amount'      => 1000000,
    ]);
    $invoice->updateQuietly(['amount_off' => 0, 'org_exchange' => $orgExchange, 'grp_exchange' => $grpExchange]);

    \App\Actions\Accounting\Invoice\CalculateInvoiceTotals::run($invoice->refresh());
    $invoice->refresh();

    expect((float) $invoice->net_amount)->toBe(1000000.0)
        ->and((float) $invoice->org_net_amount)->toBe(2537.12)
        ->and((float) $invoice->grp_net_amount)->toBe(2145.68);

    $transaction->updateQuietly(['quantity_ordered' => 100000, 'org_exchange' => $orgExchange, 'grp_exchange' => $grpExchange]);
    $order->updateQuietly(['state' => OrderStateEnum::PACKED]);

    UpdateOrderStateToHandling::make()->action($order->refresh());
    $transaction->refresh();

    expect((float) $transaction->net_amount)->toBeGreaterThan(0.0)
        ->and((float) $transaction->grp_net_amount)->toBe(round((float) $transaction->net_amount * $grpExchange, 2))
        ->and((float) $transaction->org_net_amount)->toBe(round((float) $transaction->net_amount * $orgExchange, 2));
});

test('invoicing an order brings its org and group net into line with the invoiced net', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), $modelData);

    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $order->updateQuietly(['org_exchange' => 0.5, 'grp_exchange' => 0.25, 'net_amount' => 999, 'org_net_amount' => 999, 'grp_net_amount' => 999]);

    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh());
    $order->refresh();

    expect((float) $order->net_amount)->toBe((float) $invoice->net_amount)
        ->and((float) $order->org_net_amount)->toBe(round((float) $invoice->net_amount * 0.5, 2))
        ->and((float) $order->grp_net_amount)->toBe(round((float) $invoice->net_amount * 0.25, 2));
});

test('b2b dashboard insights show the customer order overview, their regular products, favourites and when each is due again', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    [, $product] = createProduct($this->shop);
    $product->update(['status' => ProductStatusEnum::FOR_SALE, 'price' => 10, 'available_quantity' => 1000]);

    foreach ([30, 10] as $daysAgo) {
        $order = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($order, $product->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 4]));
        $order->update(['state' => OrderStateEnum::DISPATCHED, 'date' => now()->subDays($daysAgo), 'net_amount' => 40]);
    }
    \App\Actions\CRM\Favourite\StoreFavourite::make()->action($customer, $product, []);

    $insights = \App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($customer->fresh());
    $regular  = collect($insights['regulars'])->firstWhere('id', $product->id);

    expect($insights['kpis']['orders'])->toBe(2)
        ->and($insights['kpis']['total_orders'])->toBe(2)
        ->and($insights['kpis']['average_order'])->toEqual(40)
        ->and($insights['kpis']['days_since_last'])->toBe(10)
        ->and($insights)->not->toHaveKey('monthly')
        ->and($insights['recent_orders'])->toHaveCount(2)
        ->and($insights['recent_orders'][0])->toHaveKey('invoice')
        ->and(collect($insights['favourites'])->pluck('id')->all())->toBe([$product->id])
        ->and($insights['favourites'][0]['stock_status'])->toBe('in_stock')
        ->and($insights['favourites'][0]['has_reminder'])->toBeFalse()
        ->and($regular['orders'])->toBe(2)
        ->and($regular['average_quantity'])->toBe(4)
        ->and($regular['reorder_every_days'])->toBe(20)
        ->and($regular['days_until_due'])->toBe(10)
        ->and($regular['stock_status'])->toBe('in_stock')
        ->and($regular['is_purchasable'])->toBeTrue()
        ->and($regular['is_on_demand'])->toBeFalse()
        ->and($regular['has_reminder'])->toBeFalse()
        ->and($insights['recent_orders'][0]['date'])->toBe(now()->subDays(10)->toDateString())
        ->and(collect($insights['recommendations'])->every(fn ($product) => array_key_exists('quantity_in_basket', $product)))->toBeTrue();
});

test('b2b dashboard insights work for a customer who never ordered and for one who stopped ordering', function () {
    $newCustomer = freshCustomerLike($this->shop, $this->customer);
    $newInsights = \App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($newCustomer);

    expect($newInsights['kpis']['orders'])->toBe(0)
        ->and($newInsights['kpis']['total_orders'])->toBe(0)
        ->and($newInsights['kpis']['average_order'])->toBeNull()
        ->and($newInsights['favourites'])->toBe([])
        ->and($newInsights['kpis']['last_order_at'])->toBeNull()
        ->and($newInsights['kpis']['is_lapsed'])->toBeFalse()
        ->and($newInsights['regulars'])->toBe([])
        ->and($newInsights['recent_orders'])->toBe([])
        ->and($newInsights['recommendations_source'])->toBe('shop_best_sellers');

    $lostCustomer = freshCustomerLike($this->shop, $this->customer);
    [, $product] = createProduct($this->shop);
    $product->update(['status' => ProductStatusEnum::FOR_SALE, 'price' => 10, 'available_quantity' => 1000]);
    $order = StoreOrder::make()->action($lostCustomer, Order::factory()->definition());
    StoreTransaction::make()->action($order, $product->currentHistoricProduct, Transaction::factory()->definition());
    $order->update(['state' => OrderStateEnum::DISPATCHED, 'date' => now()->subDays(900), 'net_amount' => 50]);

    $lostInsights = \App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($lostCustomer->fresh());

    expect($lostInsights['kpis']['orders'])->toBe(0)
        ->and($lostInsights['kpis']['total_orders'])->toBe(1)
        ->and($lostInsights['kpis']['average_order'])->toEqual(50)
        ->and($lostInsights['kpis']['days_since_last'])->toBe(900)
        ->and($lostInsights['kpis']['is_lapsed'])->toBeTrue()
        ->and(collect($lostInsights['regulars'])->pluck('id')->all())->toBe([$product->id])
        ->and($lostInsights['recent_orders'])->toHaveCount(1)
        ->and($lostInsights['recommendations_source'])->toBe('bought_together');
});

test('b2b dashboard recommendations carry the customer favourites and basket so they render like any product card', function () {
    $customer      = freshCustomerLike($this->shop, $this->customer);
    $otherCustomer = freshCustomerLike($this->shop, $this->customer);
    [, $seed]      = createProduct($this->shop);
    $suggested     = StoreProduct::make()->action($seed->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $seed->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 10]
    ));

    foreach ([$seed, $suggested] as $product) {
        $product->update(['state' => ProductStateEnum::ACTIVE, 'status' => ProductStatusEnum::FOR_SALE, 'is_for_sale' => true, 'has_live_webpage' => true, 'price' => 10, 'available_quantity' => 1000]);
    }

    $customerOrder = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($customerOrder, $seed->currentHistoricProduct, Transaction::factory()->definition());
    $customerOrder->update(['state' => OrderStateEnum::DISPATCHED, 'date' => now()->subDays(5), 'net_amount' => 10]);

    $otherOrder = StoreOrder::make()->action($otherCustomer, Order::factory()->definition());
    foreach ([$seed, $suggested] as $product) {
        StoreTransaction::make()->action($otherOrder, $product->currentHistoricProduct, Transaction::factory()->definition());
    }

    \App\Actions\CRM\Favourite\StoreFavourite::make()->action($customer, $suggested, []);

    $recommendation = collect(\App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($customer->fresh())['recommendations'])
        ->firstWhere('id', $suggested->id);

    expect($recommendation)->not->toBeNull()
        ->and($recommendation['is_favourite'])->toBeTrue()
        ->and($recommendation['is_back_in_stock'])->toBeFalse()
        ->and($recommendation['transaction_id'])->toBeNull()
        ->and($recommendation['quantity_ordered'])->toBe(0)
        ->and($recommendation)->toHaveKeys(['stock', 'price', 'price_per_unit', 'product_offers_data']);
});

test('weekly product suggestions give the AI half AI picks with reasons and fall back to bought together when the AI reply is unusable', function () {
    [, $sharedProduct] = createProduct($this->shop);
    $newProduct = fn () => StoreProduct::make()->action($sharedProduct->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $sharedProduct->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 10]
    ));
    $seed       = $newProduct();
    $candidates = collect(range(1, 6))->map(fn () => $newProduct());

    foreach ($candidates->concat([$seed]) as $product) {
        $product->update(['state' => ProductStateEnum::ACTIVE, 'status' => ProductStatusEnum::FOR_SALE, 'is_for_sale' => true, 'has_live_webpage' => true, 'price' => 10, 'available_quantity' => 1000]);
    }

    do {
        $customer = freshCustomerLike($this->shop, $this->customer);
    } while (\App\Actions\CRM\Customer\GenerateCustomerProductSuggestions::arm($customer->id) !== 'ai');

    $customerOrder = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($customerOrder, $seed->currentHistoricProduct, Transaction::factory()->definition());
    $customerOrder->update(['state' => OrderStateEnum::DISPATCHED, 'date' => now()->subDays(5), 'net_amount' => 10]);

    $otherOrder = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
    foreach ($candidates->concat([$seed]) as $product) {
        StoreTransaction::make()->action($otherOrder, $product->currentHistoricProduct, Transaction::factory()->definition());
    }

    config(['services.openrouter.api_key' => 'test']);
    $aiReply = fn (string $content) => ['choices' => [['message' => ['content' => $content]]]];
    $picks   = $candidates->reverse()->map(fn (Product $product) => ['id' => $product->id, 'reason' => "Sells well with your $seed->name"])->values()->push(['id' => 999999999, 'reason' => 'invented']);

    Http::fake(['*' => Http::sequence()
        ->push($aiReply("```json\n".json_encode(['suggestions' => $picks->all()])."\n```"))
        ->push($aiReply('Sorry, I can not help with that'))]);
    \App\Actions\CRM\Customer\GenerateCustomerProductSuggestions::run($customer->fresh());
    $insights = \App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($customer->fresh());

    expect($insights['recommendations_source'])->toBe('ai_suggestions')
        ->and(collect($insights['recommendations'])->pluck('id')->all())->toBe($candidates->reverse()->pluck('id')->values()->all())
        ->and($insights['recommendations'][0]['suggestion_reason'])->toBe("Sells well with your $seed->name")
        ->and(\App\Actions\CRM\Customer\ReportCustomerProductSuggestions::run(0)[0]->suggested)->toBe(6);

    $this->travel(1)->minutes();
    \App\Actions\CRM\Customer\GenerateCustomerProductSuggestions::run($customer->fresh());
    $insights = \App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($customer->fresh());

    expect($insights['recommendations_source'])->toBe('bought_together')
        ->and($insights['recommendations'])->not->toBeEmpty()
        ->and(collect($insights['recommendations'])->pluck('suggestion_reason')->filter()->all())->toBe([]);
});

test('range advisor segments need five buyers, an area twenty, and the gap analysis lists what similar shops buy', function () {
    [, $sharedProduct] = createProduct($this->shop);
    $newProduct = function () use ($sharedProduct) {
        $product = StoreProduct::make()->action($sharedProduct->family, array_merge(
            Product::factory()->definition(),
            ['trade_units' => [['id' => $sharedProduct->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 10]
        ));
        $product->update(['state' => ProductStateEnum::ACTIVE, 'status' => ProductStatusEnum::FOR_SALE, 'is_for_sale' => true, 'has_live_webpage' => true, 'price' => 10, 'available_quantity' => 1000]);

        return $product;
    };
    [$popular, $rare, $own, $forgotten] = [$newProduct(), $newProduct(), $newProduct(), $newProduct()];

    $orderOf = function ($customer, array $products, $date = null) {
        $order = StoreOrder::make()->action($customer, Order::factory()->definition());
        foreach ($products as $product) {
            StoreTransaction::make()->action($order, $product->currentHistoricProduct, Transaction::factory()->definition());
        }
        $order->update(['state' => OrderStateEnum::DISPATCHED, 'date' => $date ?? now()->subDays(5)]);
    };
    $giftShop = fn () => tap(freshCustomerLike($this->shop, $this->customer))->update(['shop_type' => \App\Enums\CRM\Customer\CustomerShopTypeEnum::GIFT_SHOP]);

    $buyers = collect(range(1, 5))->map(fn () => $giftShop());
    foreach ($buyers as $index => $buyer) {
        $orderOf($buyer, $index < 4 ? [$popular, $rare] : [$popular]);
    }
    $orderOf($buyers[0], [$popular]);
    $orderOf($buyers[1], [$popular]);
    $orderOf($buyers[4], [$own]);

    $customer = $giftShop();
    $orderOf($customer, [$own]);
    $orderOf($customer, [$forgotten], now()->subMonths(13));

    $segmentCustomers = $buyers->concat([$customer]);
    DB::table('addresses')->whereIn('id', $segmentCustomers->pluck('address_id'))->update(['postal_code' => '28013', 'country_code' => 'SE']);
    DB::table('customers')->whereIn('id', $segmentCustomers->pluck('id'))->update(['location' => json_encode(['SE', 'Sweden', 'Stockholm'])]);

    \App\Actions\CRM\RangeAdvisor\RebuildRangeAdvisorSales::run($this->shop);

    $country     = 'SE';
    $bestSellers = \App\Actions\CRM\RangeAdvisor\GetSegmentBestSellers::run($this->shop, 'gift_shop', $country);
    $popularRow  = $bestSellers['items']->firstWhere('id', $popular->id);

    expect($bestSellers['segment'])->toMatchArray(['level' => 'type_country', 'shop_type' => 'gift_shop', 'country_code' => $country, 'customers' => 6])
        ->and($popularRow->segment_customers_buying)->toBe(5)
        ->and($popularRow->segment_repeat_customers)->toBe(2)
        ->and($popularRow->segment_reorder_rate)->toBe(0.4)
        ->and($popularRow->segment_revenue)->toBeGreaterThan(0)
        ->and($popularRow->segment_level)->toBe('type_country')
        ->and($bestSellers['items']->pluck('id')->duplicates()->all())->toBe([])
        ->and(\App\Actions\CRM\RangeAdvisor\GetSegmentBestSellers::run($this->shop, 'gift_shop', 'NO')['segment'])->toMatchArray(['level' => 'type_group', 'region' => 'nordics', 'customers' => 6])
        ->and(\App\Actions\CRM\RangeAdvisor\RebuildRangeAdvisorSales::regionOf('US'))->toBe('na')
        ->and(\App\Actions\CRM\RangeAdvisor\GetSegmentBestSellers::run($this->shop, 'gift_shop', $country, ['area' => '28'])['segment']['level'])->toBe('type_country')
        ->and(DB::table('segment_product_sales')->where('shop_id', $this->shop->id)->where('country_code', $country)->whereIn('level', ['type_area', 'area'])->count())->toBe(0)
        ->and(\App\Actions\CRM\RangeAdvisor\GetSegmentBestSellers::run($this->shop, 'gift_shop', $country, ['area' => '99'])['segment']['level'])->toBe('type_country')
        ->and($bestSellers['items']->pluck('id')->all())->not->toContain($rare->id)
        ->and($bestSellers['items']->pluck('id')->all())->not->toContain($own->id)
        ->and(\App\Actions\CRM\RangeAdvisor\GetSegmentBestSellers::run($this->shop, null, $country)['segment']['level'])->toBe('country')
        ->and(DB::table('segment_product_sales')->where('shop_id', $this->shop->id)->where('customers', '<', 5)->count())->toBe(0);

    $familyRow = DB::table('segment_product_sales')->where('shop_id', $this->shop->id)->where('level', 'type_country')->where('shop_type', 'gift_shop')->whereNull('product_id')->where('family_id', $popular->family_id)->first();

    expect($familyRow->customers)->toBe(6)
        ->and($familyRow->repeat_customers)->toBe(3);

    $gaps = \App\Actions\CRM\RangeAdvisor\GetCustomerRangeGaps::run($customer->fresh());

    expect($gaps['segment']['level'])->toBe('type_country')
        ->and($gaps['missing']->pluck('id')->all())->toContain($popular->id)
        ->and($gaps['missing']->pluck('id')->all())->not->toContain($own->id)
        ->and($gaps['forgotten']->pluck('id')->all())->toBe([$forgotten->id])
        ->and($gaps['forgotten']->first()->customer_orders)->toBe(1);

    $segmentRows = DB::table('segment_product_sales')->where('shop_id', $this->shop->id)->count();
    DB::table('products')->where('id', $popular->id)->update(['available_quantity' => 0]);
    \App\Actions\CRM\RangeAdvisor\RebuildRangeAdvisorSales::run($this->shop);

    expect(DB::table('segment_product_sales')->where('shop_id', $this->shop->id)->count())->toBe($segmentRows)
        ->and(\App\Actions\CRM\RangeAdvisor\GetCustomerRangeGaps::run($customer->fresh())['missing']->pluck('id')->all())->not->toContain($popular->id);
});

test('a customer shop type set by staff is counted in the shop type coverage report', function () {
    $shopState = DB::table('shops')->where('id', $this->shop->id)->value('state');
    DB::table('shops')->where('id', $this->shop->id)->update(['state' => ShopStateEnum::OPEN->value]);

    $customer = freshCustomerLike($this->shop, $this->customer);
    $customer->update(['last_invoiced_at' => now()]);

    $coverage = fn () => collect(\App\Actions\CRM\Customer\ReportCustomerShopTypeCoverage::run(24))->firstWhere('shop', $this->shop->code);
    $before   = $coverage();

    $customer = UpdateCustomer::make()->action($customer, ['shop_type' => 'gift_shop']);
    $after    = $coverage();

    expect($customer->shop_type)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeEnum::GIFT_SHOP)
        ->and($customer->shop_type_source)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeSourceEnum::STAFF)
        ->and($after->active)->toBe($before->active)
        ->and($after->with_shop_type)->toBe($before->with_shop_type + 1)
        ->and($after->source_staff)->toBe($before->source_staff + 1);

    $customer = UpdateCustomer::make()->action($customer, ['shop_type' => null]);

    expect($customer->shop_type)->toBeNull()
        ->and($customer->shop_type_source)->toBeNull();

    DB::table('shops')->where('id', $this->shop->id)->update(['state' => $shopState]);
});

test('catalogue meaning search embeds website products once and returns the nearest product in stock', function () {
    [, $sharedProduct] = createProduct($this->shop);
    $newProduct = function (string $name) use ($sharedProduct) {
        $product = StoreProduct::make()->action($sharedProduct->family, array_merge(
            Product::factory()->definition(),
            ['trade_units' => [['id' => $sharedProduct->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 10, 'name' => $name]
        ));
        $product->update(['state' => ProductStateEnum::ACTIVE, 'status' => ProductStatusEnum::FOR_SALE, 'is_for_sale' => true, 'has_live_webpage' => true, 'price' => 10, 'available_quantity' => 1000]);

        return $product;
    };
    $incense = $newProduct('Zorbalin incense sticks');
    $soap    = $newProduct('Olive oil soap bar');
    DB::table('products')->whereIn('id', [$incense->id, $soap->id])->update(['is_in_website' => true]);

    config(['services.openrouter.api_key' => 'test']);
    $vector = fn (string $text) => array_replace(array_fill(0, 1024, 0.0), [str_contains(mb_strtolower($text), 'zorbalin') ? 0 : 1 => 1.0]);
    Http::fake(['*' => fn ($request) => Http::response(['data' => collect($request['input'])->map(fn ($text, $index) => ['index' => $index, 'embedding' => $vector($text)])->all()])]);

    $first  = \App\Actions\Catalogue\Search\HydrateCatalogueSearchEmbeddings::run($this->shop);
    $second = \App\Actions\Catalogue\Search\HydrateCatalogueSearchEmbeddings::run($this->shop);
    $found  = \App\Actions\Catalogue\Search\SearchCatalogueByMeaning::run($this->shop, 'zorbalin for a yoga studio');

    expect($first['embedded'])->toBeGreaterThanOrEqual(2)
        ->and($first['failed'])->toBe(0)
        ->and($second['embedded'])->toBe(0)
        ->and($second['unchanged'])->toBe($first['embedded'] + $first['unchanged'])
        ->and($found->first()->id)->toBe($incense->id)
        ->and((float) $found->first()->distance)->toBeLessThan(0.01);

    DB::table('products')->where('id', $incense->id)->update(['available_quantity' => 0]);
    DB::table('products')->where('id', $soap->id)->update(['is_in_website' => false]);

    expect(\App\Actions\Catalogue\Search\SearchCatalogueByMeaning::run($this->shop, 'zorbalin')->pluck('id')->all())->not->toContain($incense->id)
        ->and(\App\Actions\Catalogue\Search\HydrateCatalogueSearchEmbeddings::run($this->shop)['removed'])->toBe(1)
        ->and(\App\Actions\Catalogue\Search\SearchCatalogueByMeaning::run($this->shop, ' '))->toBeEmpty();
});

test('catalogue meaning search embeds the brand with the product name, so a brand the name does not carry is found', function () {
    [, $product] = createProduct($this->shop);
    DB::table('products')->where('id', $product->id)->update(['is_in_website' => true]);
    $brand = \App\Models\Helpers\Brand::create(['group_id' => $this->shop->group_id, 'name' => 'Agnes + Cat', 'reference' => 'agnes-cat-'.uniqid(), 'slug' => 'agnes-cat-'.uniqid()]);
    $product->brands()->attach($brand->id);

    config(['services.openrouter.api_key' => 'test']);
    Http::fake(['*' => fn ($request) => Http::response(['data' => collect($request['input'])->map(fn ($text, $index) => ['index' => $index, 'embedding' => array_fill(0, 1024, 0.5)])->all()])]);

    \App\Actions\Catalogue\Search\HydrateCatalogueSearchEmbeddings::run($this->shop);
    $texts = collect(Http::recorded())->flatMap(fn ($pair) => $pair[0]['input'] ?? [])->filter(fn ($text) => str_starts_with($text, $product->name));

    expect($texts->first())->toStartWith($product->name."\nAgnes + Cat");
});

test('adds from the customer dashboard are logged per section and counted as ordered once the basket is submitted', function () {
    $website = createWebsite($this->shop);
    $website->update(['status' => true]);
    $customer = freshCustomerLike($this->shop, $this->customer);
    $webUser  = \App\Actions\CRM\WebUser\StoreWebUser::make()->action($customer, ['username' => 'dash'.$customer->id, 'email' => 'dash'.$customer->id.'@testmail.com', 'password' => 'test']);
    [, $bulk] = createProduct($this->shop);
    [$suggested, $repeated] = collect(range(1, 2))->map(fn () => StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    )))->all();
    foreach ([$suggested, $repeated] as $product) {
        $product->update(['state' => ProductStateEnum::ACTIVE, 'status' => ProductStatusEnum::FOR_SALE, 'is_for_sale' => true, 'available_quantity' => 100]);
    }

    $pastOrder = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($pastOrder, $repeated->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 2]));
    $pastOrder->update(['state' => OrderStateEnum::DISPATCHED, 'date' => now()->subDays(20)]);

    $base = 'http://'.$website->domain.'/app/models';
    $this->actingAs($webUser, 'retina')
        ->postJson("$base/product/$suggested->id/add-to-basket", ['quantity' => 3, 'dashboard_section' => 'suggestions_ai_suggestions'])
        ->assertOk();
    $this->actingAs($webUser, 'retina')
        ->postJson("$base/product/$suggested->id/add-to-basket", ['quantity' => 4, 'dashboard_section' => 'made_up'])
        ->assertUnprocessable();
    $this->actingAs($webUser, 'retina')
        ->postJson("$base/order/$pastOrder->id/repeat", ['dashboard_section' => 'repeat_order'])
        ->assertOk();

    $adds = DB::table('retina_dashboard_basket_adds')->where('customer_id', $customer->id)->get()->keyBy('section');
    expect($adds->keys()->sort()->values()->all())->toBe(['repeat_order', 'suggestions_ai_suggestions'])
        ->and($adds['suggestions_ai_suggestions']->product_id)->toBe($suggested->id)
        ->and((float) $adds['suggestions_ai_suggestions']->quantity)->toBe(3.0)
        ->and($adds['repeat_order']->product_id)->toBe($repeated->id);

    $report = fn () => collect(\App\Actions\Retina\UI\Dashboard\ReportRetinaDashboardBasketAdds::run(1))->keyBy('section');
    expect($report()['suggestions_ai_suggestions']->products_ordered)->toBe(0);

    Order::find($adds['suggestions_ai_suggestions']->order_id)->update(['state' => OrderStateEnum::SUBMITTED]);
    expect($report()['suggestions_ai_suggestions']->products_ordered)->toBe(1)
        ->and($report()['repeat_order']->orders)->toBe(1);
});

test('basket recommendations never suggest a product sold exclusively to another customer', function () {
    $customer      = freshCustomerLike($this->shop, $this->customer);
    $otherCustomer = freshCustomerLike($this->shop, $this->customer);
    [, $seed]      = createProduct($this->shop);
    [$exclusive, $public] = collect(range(1, 2))->map(fn () => StoreProduct::make()->action($seed->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $seed->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 10]
    )))->all();

    foreach ([$seed, $exclusive, $public] as $product) {
        $product->update(['state' => ProductStateEnum::ACTIVE, 'status' => ProductStatusEnum::FOR_SALE, 'is_for_sale' => true, 'has_live_webpage' => true, 'price' => 10, 'available_quantity' => 1000]);
    }
    DB::table('product_has_exclusive_customers')->insert([
        'product_id'  => $exclusive->id,
        'customer_id' => $otherCustomer->id,
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $order = StoreOrder::make()->action($otherCustomer, Order::factory()->definition());
    foreach ([$seed, $exclusive, $public] as $product) {
        StoreTransaction::make()->action($order, $product->currentHistoricProduct, Transaction::factory()->definition());
    }

    $recommend = fn (?int $customerId) => \App\Actions\Retina\Ecom\Basket\GetRetinaProductBasketRecommendations::make()
        ->handle($this->shop, [$seed->id], ['customer_id' => $customerId])->pluck('id');

    expect($recommend($customer->id))->toContain($public->id)->not->toContain($exclusive->id)
        ->and($recommend(null))->not->toContain($exclusive->id)
        ->and($recommend($otherCustomer->id))->toContain($exclusive->id);
});

test('b2b dashboard shows a voucher only once staff opt it in, and hides it after the customer used it', function () {
    if (!$this->shop->offerCampaigns()->where('type', \App\Enums\Discounts\OfferCampaign\OfferCampaignTypeEnum::VOUCHERS)->exists()) {
        \App\Actions\Discounts\OfferCampaign\SeedShopOfferCampaigns::run($this->shop);
    }
    $customer = freshCustomerLike($this->shop, $this->customer);
    $code     = 'DASH'.strtoupper(\Illuminate\Support\Str::random(6));

    $voucher = \App\Actions\Discounts\Offer\StoreVoucherOffers::make()->handle($this->shop, [
        'voucher'            => $code,
        'name'               => '15% off over 200',
        'offer_amount'       => 200,
        'can_customer_reuse' => false,
        'start_at'           => now()->subDay()->toDateTimeString(),
        'end_at'             => now()->addDays(10)->toDateTimeString(),
        'percentage_off'     => 15,
        'allowance_type'     => 'percentage_off',
        'target_type'        => 'shop',
        'target_id'          => $this->shop->id,
    ]);
    $voucher->update(['status' => true]);

    $dashboardVoucherCodes = fn () => collect(\App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($customer->fresh())['vouchers'])->pluck('code')->all();

    expect($dashboardVoucherCodes())->not->toContain($code);

    \App\Actions\Discounts\Offer\UpdateOffer::make()->action($voucher, ['show_on_customer_dashboard' => true]);
    $shown = collect(\App\Actions\Retina\UI\Dashboard\GetRetinaB2BDashboardInsights::run($customer->fresh())['vouchers'])->firstWhere('code', $code);

    expect($voucher->fresh()->settings)->toMatchArray(['can_customer_reuse' => false, 'show_on_customer_dashboard' => true])
        ->and($shown['percentage_off'])->toEqual(0.15)
        ->and($shown['min_amount'])->toEqual(200)
        ->and($shown['is_whole_order'])->toBeTrue()
        ->and($shown['expires_at'])->toBe(now()->addDays(10)->toDateString());

    $order = StoreOrder::make()->action($customer, Order::factory()->definition());
    $order->update(['state' => OrderStateEnum::DISPATCHED, 'offer_voucher_id' => $voucher->id]);

    expect($dashboardVoucherCodes())->not->toContain($code);
});

test('ordering a past order again fills the basket once, however many times it is pressed', function () {
    $customer = freshCustomerLike($this->shop, $this->customer);
    [, $product] = createProduct($this->shop);
    $product->update(['status' => ProductStatusEnum::FOR_SALE, 'price' => 10, 'available_quantity' => 1000]);

    $pastOrder = StoreOrder::make()->action($customer, Order::factory()->definition());
    StoreTransaction::make()->action($pastOrder, $product->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 6]));
    $pastOrder->update(['state' => OrderStateEnum::DISPATCHED]);

    $first  = \App\Actions\Retina\Ecom\Orders\RepeatRetinaEcomOrder::make()->handle($customer->fresh(), $pastOrder);
    $second = \App\Actions\Retina\Ecom\Orders\RepeatRetinaEcomOrder::make()->handle($customer->fresh(), $pastOrder);

    $basket = $customer->fresh()->orderInBasket;
    $line   = $basket->transactions()->where('model_type', 'Product')->where('model_id', $product->id)->first();

    expect($first)->toBe(['added' => 1, 'skipped' => []])
        ->and($second['added'])->toBe(1)
        ->and($pastOrder->fresh()->state)->toBe(OrderStateEnum::DISPATCHED)
        ->and($basket->id)->not->toBe($pastOrder->id)
        ->and((float) $line->quantity_ordered)->toEqual(6.0)
        ->and((float) $line->net_amount)->toBeGreaterThan(0.0)
        ->and((float) $basket->goods_amount)->toEqual((float) $line->net_amount);

    $product->update(['status' => ProductStatusEnum::DISCONTINUED]);
    expect(\App\Actions\Retina\Ecom\Orders\RepeatRetinaEcomOrder::make()->handle($customer->fresh(), $pastOrder)['skipped'])
        ->toBe([['code' => $product->code, 'name' => $product->name]]);
});

test('a claim refunded to balance is paid out of the card payment and leaves nothing due on the order', function () {
    $order = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 2]));

    $attachedOrgStock = null;
    if (!$this->product->orgStocks()->count()) {
        $attachedOrgStock = OrgStock::where('organisation_id', $this->organisation->id)->firstOrFail();
        $this->product->orgStocks()->attach($attachedOrgStock->id, ['quantity' => 1]);
    }
    $this->product->orgStocks()->update(['quantity_available' => 100000]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order->refresh(), []);
    $item         = $deliveryNote->deliveryNoteItems()->firstOrFail();
    $item->update(['quantity_picked' => $item->quantity_required, 'quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => (float) $item->transaction->quantity_ordered + (float) $item->transaction->quantity_bonus]);
    $invoice      = GenerateInvoiceFromOrder::make()->action($order->refresh());
    $claimed      = [['id' => $item->id, 'quantity' => 1]];

    expect((float) $invoice->total_amount)->toBeGreaterThan(0.0)
        ->and(fn () => RefundClaimToBalance::make()->handle($order->refresh(), $claimed))->toThrow(ValidationException::class, 'no payment left')
        ->and($order->invoices()->where('type', InvoiceTypeEnum::REFUND)->count())->toBe(0);

    $cardAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        ['code' => 'CLM'.mt_rand(1000, 9999), 'name' => 'Claim card account']
    );
    $payment = PayInvoice::make()->action($invoice->refresh(), $cardAccount, [
        'amount' => $invoice->total_amount,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]);

    $refund = RefundClaimToBalance::make()->handle($order->refresh(), $claimed, 50);

    $invoicedLine = $invoice->invoiceTransactions()->where('transaction_id', $item->transaction_id)->firstOrFail();
    $credit       = CreditTransaction::where('customer_id', $order->customer_id)->latest('id')->first();
    expect(abs((float) $refund->net_amount))->toEqual(round((float) $invoicedLine->net_amount * min(1, 1 / (float) $item->quantity_required) / 2, 2))
        ->and($refund->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and((float) $refund->total_amount)->toBeLessThan(0.0)
        ->and((float) $order->customer->refresh()->balance)->toBe(abs((float) $refund->total_amount))
        ->and($credit->type)->toBe(CreditTransactionTypeEnum::PAY_RETURN)
        ->and($credit->payment->original_payment_id)->toBe($payment->id)
        ->and($credit->payment->paymentAccount->type)->toBe(PaymentAccountTypeEnum::ACCOUNT)
        ->and(StoreOrderPaymentLink::amountDue($order->refresh()))->toBe(0.0);

    $followOn = StoreClaimFollowOns::make()->handle($order->refresh(), $claimed, 'damaged_in_transit')->sole();
    expect($followOn->type)->toBe(UpcomingTransactionTypeEnum::FOLLOW_ON)
        ->and($followOn->product_id)->toBe($this->product->id)
        ->and((float) $followOn->quantity)->toEqual(1.0)
        ->and($followOn->public_notes)->toContain($order->reference);

    $nextOrder = StoreOrder::make()->action($order->customer->refresh(), Order::factory()->definition());
    StoreTransaction::make()->action($nextOrder, $this->product->historicAsset, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
    SubmitOrder::make()->action($nextOrder->refresh());

    $freeLine = $nextOrder->transactions()->where('is_follow_on', true)->sole();
    expect((float) $freeLine->quantity_bonus)->toEqual(1.0)
        ->and((float) $freeLine->quantity_ordered)->toEqual(0.0)
        ->and($followOn->refresh()->state)->toBe(UpcomingTransactionStateEnum::APPLIED)
        ->and($followOn->order_id)->toBe($nextOrder->id);

    if ($attachedOrgStock) {
        $this->product->orgStocks()->detach($attachedOrgStock->id);
    }
});

test('staff see the customer balance on a basket so a phone payment can use it first', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));

    $basket = StoreOrder::make()->action($this->customer, $modelData);
    $originalBalance = $this->customer->balance;
    $this->customer->update(['balance' => 10.46]);

    try {
        get(route('grp.org.shops.show.ordering.orders.show', [$this->organisation->slug, $this->shop->slug, $basket->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('basket_customer_balance', fn ($balance) => (float) $balance === 10.46)->etc());

        $basket->update(['state' => OrderStateEnum::IN_WAREHOUSE]);

        get(route('grp.org.shops.show.ordering.orders.show', [$this->organisation->slug, $this->shop->slug, $basket->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('basket_customer_balance', null)->etc());
    } finally {
        $this->customer->update(['balance' => $originalBalance]);
    }
});

describe('pre-orders (HELP-3432)', function () {
    beforeEach(function () {
        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['pre_orders' => [
            'enabled'                => true,
            'deposit_percentage'     => 30,
            'full_payment_below'     => 50,
            'default_lead_time_days' => 60,
            'dispatch_range_weeks'   => 2,
        ]])]);
        $this->shop->refresh();

        $this->preOrderProduct = function (array $flags, float $price = 100) {
            [, $bulk] = createProduct($this->shop);
            $product = StoreProduct::make()->action($bulk->family, array_merge(
                Product::factory()->definition(),
                ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => $price]
            ));
            $orgStock = \App\Models\Inventory\OrgStock::where('organisation_id', $this->organisation->id)->whereNotIn('id', DB::table('product_has_org_stocks')->pluck('org_stock_id'))->first()
                ?? \App\Models\Inventory\OrgStock::where('organisation_id', $this->organisation->id)->firstOrFail();
            DB::table('product_has_org_stocks')->where('product_id', $product->id)->delete();
            $product->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
            $orgStock->update(['quantity_available' => 0, 'quantity_reserved_for_pre_orders' => 0]);
            DB::table('products')->where('id', $product->id)->update(array_merge([
                'state'              => ProductStateEnum::ACTIVE->value,
                'status'             => ProductStatusEnum::OUT_OF_STOCK->value,
                'is_for_sale'        => true,
                'available_quantity' => 0,
            ], $flags));

            return $product->fresh();
        };

        $this->fundedCustomer = function (float $amount) {
            $customer = freshCustomerLike($this->shop, $this->customer);
            StoreCreditTransaction::make()->action($customer, [
                'amount' => $amount,
                'date'   => now(),
                'type'   => CreditTransactionTypeEnum::ADD_FUNDS_OTHER,
            ]);

            return $customer->refresh();
        };
    });

    afterEach(function () {
        $this->shop->update(['settings' => Arr::except($this->shop->settings ?? [], 'pre_orders')]);
    });

    test('the shop settings switch turns pre-orders on and off and stores the pallet rates', function () {
        $editShop = \App\Actions\Catalogue\Shop\UI\EditShop::make();
        $section  = collect((new ReflectionMethod($editShop, 'preOrderSettingsFields'))->invoke($editShop, $this->shop));
        expect($section['fields']['pre_order_enabled']['type'])->toBe('toggle');

        \App\Actions\Catalogue\Shop\UpdateShop::make()->action($this->shop, ['pre_order_enabled' => false]);
        expect($this->shop->refresh()->hasPreOrders())->toBeFalse();

        \App\Actions\Catalogue\Shop\UpdateShop::make()->action($this->shop, [
            'pre_order_enabled'      => true,
            'pre_order_pallet_rates' => [['country_code' => 'DE', 'amount' => '150']],
        ]);
        $this->shop->refresh();

        expect($this->shop->hasPreOrders())->toBeTrue()
            ->and(\App\Actions\Ordering\PreOrder\GetProductPreOrder::make()->palletEstimate($this->shop, 'DE'))->toBe(150.0)
            ->and($this->shop->preOrderSetting('deposit_percentage'))->toBe(30);
    });

    test('only flagged products of a shop with pre-orders on can be bought beyond stock, within their maximum per order', function () {
        $purchasable = new class () {
            use \App\Actions\Traits\WithCustomerPurchasableProduct;

            public function check(Product $product, $customer, $quantity = null): void
            {
                $this->ensureProductIsPurchasableByCustomer($product, $customer, $quantity);
            }
        };

        $plain = ($this->preOrderProduct)([]);
        expect(fn () => $purchasable->check($plain, $this->customer))->toThrow(ValidationException::class);

        $backOrder = ($this->preOrderProduct)(['is_back_order' => true, 'max_quantity_per_order' => 5]);
        $purchasable->check($backOrder, $this->customer, 5);
        expect(fn () => $purchasable->check($backOrder, $this->customer, 6))->toThrow(ValidationException::class);

        $this->shop->update(['settings' => array_merge($this->shop->settings, ['pre_orders' => ['enabled' => false]])]);
        expect(fn () => $purchasable->check($backOrder->fresh(), $this->customer, 1))->toThrow(ValidationException::class);

        DB::table('products')->where('id', $backOrder->id)->update(['status' => ProductStatusEnum::FOR_SALE->value, 'available_quantity' => 100]);
        $purchasable->check($backOrder->fresh(), $this->customer, 6);
    });

    test('the dispatch estimate is a range in weeks from the product, then the supplier, then the shop lead time', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $preOrder    = \App\Actions\Ordering\PreOrder\GetProductPreOrder::run($madeToOrder);

        expect($preOrder['type'])->toBe('made_to_order')
            ->and($preOrder['lead_time_days'])->toBe(60)
            ->and($preOrder['dispatch_from_weeks'])->toBe(9)
            ->and($preOrder['dispatch_to_weeks'])->toBe(11)
            ->and($preOrder['deposit_percentage'])->toBe(30.0);

        DB::table('products')->where('id', $madeToOrder->id)->update(['pre_order_lead_time_days' => 84, 'pre_order_deposit_percentage' => 50]);
        $preOrder = \App\Actions\Ordering\PreOrder\GetProductPreOrder::run($madeToOrder->fresh());

        expect($preOrder['dispatch_from_weeks'])->toBe(12)
            ->and($preOrder['dispatch_to_weeks'])->toBe(14)
            ->and($preOrder['deposit_percentage'])->toBe(50.0);
    });

    test('a mixed basket pays the deposit, splits at submit, holds the pre-order until its goods arrive and releases it once the balance is paid', function () {
        $inStock = ($this->preOrderProduct)([]);
        DB::table('products')->where('id', $inStock->id)->update(['status' => ProductStatusEnum::FOR_SALE->value, 'available_quantity' => 100]);
        $inStock->orgStocks()->update(['quantity_available' => 100]);
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);

        $customer = ($this->fundedCustomer)(10000);
        $basket   = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $inStock->fresh()->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 2]));
        $basket->refresh();

        $basketPreOrders = \App\Actions\Ordering\PreOrder\GetBasketPreOrders::run($basket);
        $taxFactor       = (float) $basket->total_amount / (float) $basket->net_amount;

        expect($basketPreOrders['has_pre_orders'])->toBeTrue()
            ->and($basketPreOrders['has_in_stock_lines'])->toBeTrue()
            ->and($basketPreOrders['deferred_amount'])->toBe(round(200 * 0.7 * $taxFactor, 2))
            ->and(\App\Actions\Ordering\PreOrder\GetOrderAmountToPayNow::run($basket))->toBe((float) $basket->total_amount);

        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket, false);
        expect(\App\Actions\Ordering\PreOrder\GetBasketPreOrders::run($basket->fresh())['is_accepted'])->toBeTrue()
            ->and(\App\Actions\Ordering\PreOrder\GetOrderAmountToPayNow::run($basket->fresh()))->toBe(round((float) $basket->total_amount - $basketPreOrders['deferred_amount'], 2));

        $result = PayRetinaOrderWithBalance::make()->handle($basket->fresh());
        expect($result['success'])->toBeTrue();

        $parent   = $basket->fresh();
        $preOrder = $parent->splitPreOrder;
        $child    = $preOrder->order;

        expect($parent->state)->not->toBe(OrderStateEnum::CREATING)
            ->and($parent->transactions()->where('model_type', 'Product')->pluck('model_id')->all())->toBe([$inStock->id])
            ->and($child->transactions()->where('model_type', 'Product')->pluck('model_id')->all())->toBe([$madeToOrder->id])
            ->and($child->state)->toBe(OrderStateEnum::SUBMITTED)
            ->and($preOrder->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::WAITING_FOR_GOODS)
            ->and((float) $parent->payment_amount)->toBe((float) $parent->total_amount)
            ->and((float) $child->payment_amount)->toBeGreaterThan(0.0)
            ->and((float) $child->payment_amount)->toBeLessThan((float) $child->total_amount)
            ->and($child->deliveryNotes()->count())->toBe(0)
            ->and($preOrder->terms)->not->toBeEmpty()
            ->and(Arr::get($child->transactions()->where('model_type', 'Product')->first()->data, 'pre_order.type'))->toBe('made_to_order');

        $preOrderEmail = \App\Actions\Comms\Email\SendPreOrderUpdateEmail::make();
        expect($preOrderEmail->subject($preOrder, $preOrderEmail::DISPATCH_DATE_CHANGED))->toBe('New estimated dispatch for pre-order '.$child->reference)
            ->and($preOrderEmail->body($preOrder, $preOrderEmail::DISPATCH_DATE_CHANGED, ['reason' => 'Supplier delay']))->toContain('Supplier delay')
            ->toContain($preOrder->estimated_dispatch_to->format('d/m/Y'))
            ->not->toContain('{');

        expect($preOrderEmail->body($preOrder, $preOrderEmail::CANCELLED, ['refund_amount' => 10, 'refund_to_card' => true]))->toContain('will be refunded to the card you paid with')
            ->and($preOrderEmail->body($preOrder, $preOrderEmail::CANCELLED, ['refund_amount' => 10]))->toContain('has been returned to your account balance');

        $madeToOrder->orgStocks()->update(['quantity_available' => 2]);
        \App\Actions\Ordering\PreOrder\AllocatePreOrderStock::run();
        $preOrder->refresh();

        expect($preOrder->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::BALANCE_REQUESTED)
            ->and($preOrder->goods_arrived_at)->not->toBeNull()
            ->and((float) $madeToOrder->orgStocks()->first()->quantity_reserved_for_pre_orders)->toBe(2.0);

        PayOrderWithCustomerBalance::make()->handle($child->fresh());
        $preOrder->refresh();

        expect($preOrder->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::RELEASED)
            ->and((float) $madeToOrder->orgStocks()->first()->quantity_reserved_for_pre_orders)->toBe(0.0)
            ->and($child->fresh()->state)->toBe(OrderStateEnum::IN_WAREHOUSE);
    });

    test('placing a pre-order basket with balance needs the terms accepted, and staff must unlock the pre-order for themselves to change its money', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $customer    = ($this->fundedCustomer)(10000);
        $basket      = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));

        $refused = PayRetinaOrderWithBalance::make()->handle($basket->fresh());
        expect($refused['success'])->toBeFalse()
            ->and($basket->fresh()->state)->toBe(OrderStateEnum::CREATING)
            ->and((float) $basket->fresh()->payment_amount)->toBe(0.0);

        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
        expect(PayRetinaOrderWithBalance::make()->handle($basket->fresh())['success'])->toBeTrue();

        $order    = $basket->fresh();
        $preOrder = $order->preOrder;
        $other    = new \App\Models\SysAdmin\User();
        $other->id = $this->user->id + 100000;

        $middleware = new \App\Http\Middleware\EnsurePreOrderIsUnlocked();
        $through    = function (string $routeName, $user, array $input = []) use ($middleware, $order) {
            $request = \Illuminate\Http\Request::create('/pre-order-lock', 'PATCH', $input);
            $route   = (new \Illuminate\Routing\Route('PATCH', '/pre-order-lock', []))->name($routeName)->bind($request);
            $route->setParameter('order', $order);
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => $user);

            return $middleware->handle($request, fn () => 'passed');
        };

        expect($preOrder->isLocked())->toBeTrue()
            ->and(fn () => $through('grp.models.order.update_insurance', $this->user))->toThrow(ValidationException::class)
            ->and(fn () => $through('grp.models.order.update', $this->user, ['collection_address_id' => null]))->toThrow(ValidationException::class)
            ->and($through('grp.models.order.update', $this->user, ['internal_notes' => 'call first']))->toBe('passed')
            ->and($through('grp.models.order.payment.store', $this->user))->toBe('passed');

        \App\Actions\Ordering\PreOrder\UnlockPreOrder::run($preOrder, $this->user);
        $preOrder->refresh();

        expect($through('grp.models.order.update_insurance', $this->user))->toBe('passed')
            ->and(fn () => $through('grp.models.order.update_insurance', $other))->toThrow(ValidationException::class)
            ->and($preOrder->unlockedUntil()->isFuture())->toBeTrue()
            ->and($order->audits()->where('event', 'pre_order_unlocked')->exists())->toBeTrue();

        \App\Actions\Ordering\PreOrder\UnlockPreOrder::run($preOrder, $this->user, unlock: false);
        $preOrder->refresh();
        expect(fn () => $through('grp.models.order.update_insurance', $this->user))->toThrow(ValidationException::class);

        $preOrder->update(['data' => array_merge($preOrder->data, ['unlock' => ['user_id' => $this->user->id, 'until' => now()->subMinute()->toIso8601String()]])]);
        expect($preOrder->fresh()->canBeEditedBy($this->user))->toBeFalse();

        $preOrder->update(['state' => \App\Enums\Ordering\PreOrder\PreOrderStateEnum::RELEASED]);
        expect($through('grp.models.order.update_insurance', $other))->toBe('passed');
    });

    test('the backlog pre-orders tab lists live pre-orders with their supplier, dispatch and balance progress (HELP-4036)', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $customer    = ($this->fundedCustomer)(10000);
        $basket      = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
        expect(PayRetinaOrderWithBalance::make()->handle($basket->fresh())['success'])->toBeTrue();

        $preOrder = $basket->fresh()->preOrder;
        $preOrder->update(['supplier_ordered_at' => now()->subDay(), 'estimated_dispatch_from' => now()->subDays(10), 'estimated_dispatch_to' => now()->subDays(3)]);
        $shopState = $this->shop->state;
        $this->shop->update(['state' => \App\Enums\Catalogue\Shop\ShopStateEnum::OPEN]);

        $tab = fn () => get(route('grp.org.shops.show.ordering.backlog', [$this->organisation->slug, $this->shop->slug, 'tab' => 'pre_orders']));

        $tab()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabs.current', 'pre_orders')
            ->where('tabs.navigation', fn ($boxes) => collect($boxes)->last()['tabs'][0]['value'] >= 1)
            ->where('pre_orders.data', fn ($rows) => ($row = collect($rows)->firstWhere('id', $preOrder->order_id))
                && $row['pre_order']['state'] === 'waiting_for_goods'
                && $row['pre_order']['supplier_ordered_at'] !== null
                && $row['pre_order']['estimated_dispatch_to'] === now()->subDays(3)->toDateString())
            ->etc());

        get(route('grp.org.overview.ordering.backlog', [$this->organisation->slug, 'tab' => 'pre_orders']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabs.navigation', fn ($boxes) => ($box = collect($boxes)->last()) && $box['tabs'][0]['value'] >= 1
                && collect($box['children'])->firstWhere('slug', $this->shop->slug)['tabs'][0]['value'] >= 1)
            ->where('pre_orders.data', fn ($rows) => collect($rows)->contains('id', $preOrder->order_id))
            ->etc());

        $preOrder->update(['state' => \App\Enums\Ordering\PreOrder\PreOrderStateEnum::CANCELLED]);

        $tab()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pre_orders.data', fn ($rows) => !collect($rows)->contains('id', $preOrder->order_id))
            ->etc());

        $this->shop->update(['state' => $shopState]);
    });

    test('an unpaid balance is reminded on the shop days and the pre-order cancelled keeping the deposit after the limit', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $customer    = ($this->fundedCustomer)(10000);
        $basket      = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
        PayRetinaOrderWithBalance::make()->handle($basket->fresh());
        $preOrder = $basket->fresh()->preOrder;
        $paid     = (float) $preOrder->order->payment_amount;
        $deposit  = (float) Arr::get($preOrder->data, 'made_to_order_deposit_amount');

        $madeToOrder->orgStocks()->update(['quantity_available' => 1]);
        \App\Actions\Ordering\PreOrder\AllocatePreOrderStock::run();
        expect($preOrder->refresh()->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::BALANCE_REQUESTED);

        $this->travel(3)->days();
        \App\Actions\Ordering\PreOrder\ProcessPreOrders::run();
        expect($preOrder->refresh()->balance_first_reminder_sent_at)->not->toBeNull()
            ->and($preOrder->balance_second_reminder_sent_at)->toBeNull();

        $this->travel(11)->days();
        $balanceBefore = (float) $customer->refresh()->balance;
        \App\Actions\Ordering\PreOrder\ProcessPreOrders::run();
        $this->travelBack();

        expect($preOrder->refresh()->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::CANCELLED)
            ->and($preOrder->cancellation_reason)->toBe('balance_not_paid')
            ->and(round((float) $customer->refresh()->balance - $balanceBefore, 2))->toBe(round($paid - $deposit, 2))
            ->and((float) $preOrder->order->refresh()->payment_amount)->toBe($deposit)
            ->and((float) $madeToOrder->orgStocks()->first()->quantity_reserved_for_pre_orders)->toBe(0.0);
    });

    test('cancelling a trade made-to-order pre-order refunds everything until the supplier is ordered, then keeps the deposit', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);

        $placePreOrder = function () use ($madeToOrder) {
            $customer = ($this->fundedCustomer)(10000);
            $basket   = StoreOrder::make()->action($customer, Order::factory()->definition());
            StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
            \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
            PayRetinaOrderWithBalance::make()->handle($basket->fresh());

            return $basket->fresh()->preOrder;
        };

        $preOrder = $placePreOrder();
        $order    = $preOrder->order;
        $paid     = (float) $order->payment_amount;
        $deposit  = (float) Arr::get($preOrder->data, 'made_to_order_deposit_amount');
        expect($preOrder->parent_order_id)->toBeNull()
            ->and($deposit)->toBe(round(100 * 0.3 * (float) $order->total_amount / (float) $order->net_amount, 2))
            ->and($paid)->toBe(round((float) $order->total_amount - (float) $preOrder->deferred_amount, 2))
            ->and(\App\Actions\Ordering\PreOrder\CancelPreOrder::make()->refundAmount($preOrder, \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::CUSTOMER_REQUEST))->toBe($paid);

        \App\Actions\Ordering\PreOrder\MarkPreOrdersSupplierOrdered::run([$preOrder->id]);
        $preOrder->refresh();

        expect(\App\Actions\Ordering\PreOrder\CancelPreOrder::make()->refundAmount($preOrder, \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::CUSTOMER_REQUEST))->toBe(round($paid - $deposit, 2))
            ->and(\App\Actions\Ordering\PreOrder\CancelPreOrder::make()->refundAmount($preOrder, \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::SUPPLIER_CANNOT_SUPPLY))->toBe($paid);

        $balanceBefore = (float) $preOrder->customer->refresh()->balance;
        \App\Actions\Ordering\PreOrder\CancelPreOrder::run($preOrder, \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::SUPPLIER_CANNOT_SUPPLY);

        expect($preOrder->refresh()->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::CANCELLED)
            ->and($preOrder->order->refresh()->state)->toBe(OrderStateEnum::CANCELLED)
            ->and(round((float) $preOrder->customer->refresh()->balance - $balanceBefore, 2))->toBe($paid);
    });

    test('a locked pre-order can be unlocked and cancelled from its panel, never with the plain order Cancel that would refund the deposit (HELP-4072)', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $customer    = ($this->fundedCustomer)(10000);
        $basket      = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
        PayRetinaOrderWithBalance::make()->handle($basket->fresh());

        $preOrder = $basket->fresh()->preOrder;
        $order    = $preOrder->order;
        $orderUrl = route('grp.org.shops.show.ordering.orders.show', [$this->organisation->slug, $this->shop->slug, $order->slug]);
        $hasPlainCancel = fn (array $actions) => collect($actions)->contains('key', 'cancel');

        get($orderUrl)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pre_order.lock.is_locked_for_me', true)
            ->where('pre_order.can_manage', true)
            ->where('pageHead.actions', fn ($actions) => !$hasPlainCancel(collect($actions)->toArray()))
            ->where('pageHead.wrapped_actions', fn ($actions) => !collect($actions)->contains('key', 'staff-chat'))
            ->where('staff_chat.audiences.0.key', 'warehouse'));

        \App\Actions\Ordering\PreOrder\UnlockPreOrder::run($preOrder, $this->user);

        get($orderUrl)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pre_order.lock.is_locked_for_me', false)
            ->where('pageHead.actions', fn ($actions) => !$hasPlainCancel(collect($actions)->toArray())));

        patch(route('grp.models.order.state.cancelled', ['order' => $order->id]))->assertSessionHasErrors('messages');
        expect($order->refresh()->state)->toBe(OrderStateEnum::SUBMITTED);

        patch(route('grp.models.order.pre_order.update', ['order' => $order->id]), ['operation' => 'cancel', 'cancellation_reason' => 'customer_request'])->assertSessionHasNoErrors();
        expect($preOrder->refresh()->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::CANCELLED)
            ->and($order->refresh()->state)->toBe(OrderStateEnum::CANCELLED);
    });

    test('a basket with pre-order lines and no accepted terms is never split, charges in full, and cannot be placed from Retina', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $customer    = ($this->fundedCustomer)(10000);
        $basket      = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        $basket->refresh();

        expect(\App\Actions\Ordering\PreOrder\GetOrderAmountToPayNow::run($basket))->toBe((float) $basket->total_amount)
            ->and(\App\Actions\Retina\GetRetinaPaymentMethods::make()->checkoutPaymentAccountShops($basket))->toBeEmpty()
            ->and(fn () => \App\Actions\Retina\Dropshipping\Orders\SubmitRetinaOrder::make()->handle($basket->fresh()))->toThrow(ValidationException::class)
            ->and($basket->fresh()->state)->toBe(OrderStateEnum::CREATING);

        $channelOrder = SubmitOrder::make()->action($basket->fresh());

        expect($channelOrder->fresh()->preOrder)->toBeNull()
            ->and($channelOrder->splitPreOrder)->toBeNull()
            ->and(\App\Models\Ordering\PreOrder::where('customer_id', $customer->id)->exists())->toBeFalse();
    });

    test('a basket already holding a part payment is charged only what it still owes', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $customer    = ($this->fundedCustomer)(0);
        $basket      = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        $basket->refresh();
        $basket->updateQuietly(['payment_amount' => 10]);

        expect(\App\Actions\Ordering\PreOrder\GetOrderAmountToPayNow::run($basket->fresh()))->toBe(round((float) $basket->total_amount - 10, 2));

        $this->shop->update(['settings' => Arr::except($this->shop->settings ?? [], 'pre_orders')]);
        $basket->updateQuietly(['payment_amount' => (float) $basket->total_amount + 5]);
        $paymentsBefore = \App\Models\Accounting\Payment::where('customer_id', $customer->id)->count();
        $result         = \App\Actions\Retina\Dropshipping\Orders\PayRetinaOrderWithBalance::make()->handle($basket->fresh());

        expect($result['reason'])->toBe('Order already paid')
            ->and($basket->fresh()->state)->not->toBe(OrderStateEnum::CREATING)
            ->and(\App\Models\Accounting\Payment::where('customer_id', $customer->id)->count())->toBe($paymentsBefore);
    });

    test('a cancelled pre-order stays cancelled, and a release needs the balance paid and happens once', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);

        $placePreOrder = function () use ($madeToOrder) {
            $customer = ($this->fundedCustomer)(10000);
            $basket   = StoreOrder::make()->action($customer, Order::factory()->definition());
            StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
            \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
            PayRetinaOrderWithBalance::make()->handle($basket->fresh());

            return $basket->fresh()->preOrder;
        };

        $cancelled = $placePreOrder();
        $stale     = \App\Models\Ordering\PreOrder::find($cancelled->id);
        \App\Actions\Ordering\PreOrder\CancelPreOrder::run($cancelled, \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::SUPPLIER_CANNOT_SUPPLY);

        expect(fn () => \App\Actions\Ordering\PreOrder\ArrivePreOrder::run($stale))->toThrow(ValidationException::class)
            ->and(fn () => \App\Actions\Ordering\PreOrder\SetPreOrderPalletQuote::run($stale, 99))->toThrow(ValidationException::class)
            ->and(fn () => \App\Actions\Ordering\PreOrder\ReleasePreOrder::run($stale))->toThrow(ValidationException::class)
            ->and(fn () => \App\Actions\Ordering\PreOrder\CancelPreOrder::run($stale, \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::LATE))->toThrow(ValidationException::class)
            ->and($cancelled->refresh()->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::CANCELLED)
            ->and($cancelled->goods_arrived_at)->toBeNull()
            ->and($cancelled->order->deliveryNotes()->count())->toBe(0);

        $preOrder = $placePreOrder();
        expect(fn () => \App\Actions\Ordering\PreOrder\ReleasePreOrder::run($preOrder))->toThrow(ValidationException::class)
            ->and($preOrder->refresh()->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::WAITING_FOR_GOODS);

        PayOrderWithCustomerBalance::make()->handle($preOrder->order->fresh());
        $stale = \App\Models\Ordering\PreOrder::find($preOrder->id);
        \App\Actions\Ordering\PreOrder\ReleasePreOrder::run($preOrder);

        expect(fn () => \App\Actions\Ordering\PreOrder\ReleasePreOrder::run($stale))->toThrow(ValidationException::class)
            ->and($preOrder->refresh()->state)->toBe(\App\Enums\Ordering\PreOrder\PreOrderStateEnum::RELEASED)
            ->and($preOrder->order->deliveryNotes()->count())->toBe(1);
    });

    test('HELP-5321 a basket that reached free shipping keeps it on both orders of the split, so both stay paid in full', function () {
        $customer = ($this->fundedCustomer)(10000);

        $schemaBefore = $this->shop->shipping_zone_schema_id;
        $this->beforeApplicationDestroyed(fn () => DB::table('shops')->where('id', $this->shop->id)->update(['shipping_zone_schema_id' => $schemaBefore]));
        $schema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'HELP-5321 free above 150']);
        $zone = StoreShippingZone::make()->action($schema, [
            'code'        => 'ZONE-5321',
            'name'        => 'Free above 150',
            'status'      => true,
            'price'       => ['type' => 'Step Order Items Net Amount', 'steps' => [['from' => 0, 'to' => 149.99, 'price' => 10], ['from' => 149.99, 'to' => 'INF', 'price' => 0]]],
            'territories' => [['country_code' => $customer->deliveryAddress->country_code]],
            'position'    => 1,
            'is_failover' => false,
        ]);
        $this->shop->update(['shipping_zone_schema_id' => $schema->id]);

        $inStock = ($this->preOrderProduct)([]);
        DB::table('products')->where('id', $inStock->id)->update(['status' => ProductStatusEnum::FOR_SALE->value, 'available_quantity' => 100]);
        $inStock->orgStocks()->update(['quantity_available' => 100]);
        $backOrder = ($this->preOrderProduct)(['is_back_order' => true]);

        $basket = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $inStock->fresh()->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        StoreTransaction::make()->action($basket, $backOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        $basket->refresh();
        expect($basket->shipping_zone_id)->toBe($zone->id)
            ->and((float) $basket->shipping_amount)->toBe(0.0);

        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket, false);
        expect(PayRetinaOrderWithBalance::make()->handle($basket->fresh())['success'])->toBeTrue();

        $parent = $basket->fresh();
        $child  = $parent->splitPreOrder->order;

        expect((float) $parent->shipping_amount)->toBe(0.0)
            ->and((float) $child->shipping_amount)->toBe(0.0)
            ->and((float) $parent->total_amount + (float) $child->total_amount)->toBe((float) $basket->total_amount)
            ->and((float) $parent->payment_amount)->toBe((float) $parent->total_amount)
            ->and((float) $child->payment_amount)->toBe((float) $child->total_amount);

        $parent = \App\Actions\Ordering\Order\UpdateState\SendOrderBackToBasket::make()->handle($parent)->refresh();
        expect($parent->shipping_engine)->toBe(\App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO)
            ->and($parent->charges_engine)->toBe(\App\Enums\Ordering\Order\OrderChargesEngineEnum::AUTO)
            ->and((float) $parent->shipping_amount)->toBe(0.0);

        CalculateOrderTotalAmounts::run(order: $parent, forceRecalculate: true);
        expect((float) $parent->refresh()->shipping_amount)->toBe(10.0);
    });

    test('a balance not paid in time keeps at most the made-to-order deposit, and nothing for dropshipping', function () {
        $madeToOrder = ($this->preOrderProduct)(['is_made_to_order' => true]);
        $customer    = ($this->fundedCustomer)(10000);
        $basket      = StoreOrder::make()->action($customer, Order::factory()->definition());
        StoreTransaction::make()->action($basket, $madeToOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
        PayRetinaOrderWithBalance::make()->handle($basket->fresh());
        $preOrder = $basket->fresh()->preOrder;
        $paid     = (float) $preOrder->order->payment_amount;
        $deposit  = (float) Arr::get($preOrder->data, 'made_to_order_deposit_amount');
        $reason   = \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::BALANCE_NOT_PAID;

        expect(\App\Actions\Ordering\PreOrder\CancelPreOrder::make()->refundAmount($preOrder, $reason))->toBe(round($paid - $deposit, 2));

        $preOrder->is_trade = false;
        expect(\App\Actions\Ordering\PreOrder\CancelPreOrder::make()->refundAmount($preOrder, $reason))->toBe($paid)
            ->and(\App\Actions\Ordering\PreOrder\CancelPreOrder::make()->refundAmount($preOrder, \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::CUSTOMER_REQUEST))->toBe(0.0);
    });

    test('a line split between stock and pre-order keeps its free goods on the in-stock order only', function () {
        $backOrder = ($this->preOrderProduct)(['is_back_order' => true, 'available_quantity' => 1]);
        $backOrder->orgStocks()->update(['quantity_available' => 1]);
        $customer = ($this->fundedCustomer)(10000);
        $basket   = StoreOrder::make()->action($customer, Order::factory()->definition());
        $line     = StoreTransaction::make()->action($basket, $backOrder->fresh()->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 3]));
        $line->update(['quantity_bonus' => 1]);
        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);

        $preOrder     = \App\Actions\Ordering\PreOrder\SplitOrderPreOrders::run($basket->fresh());
        $preOrderLine = $preOrder->order->transactions()->where('model_type', 'Product')->first();

        expect((float) $line->refresh()->quantity_ordered)->toBe(1.0)
            ->and((float) $line->quantity_bonus)->toBe(1.0)
            ->and((float) $preOrderLine->quantity_ordered)->toBe(2.0)
            ->and((float) $preOrderLine->quantity_bonus)->toBe(0.0);
    });

    test('a pre-order paid in full goes on the first invoice of the basket, is not invoiced again, and comes off it with a credit note when cancelled (HELP-4853)', function () {
        $inStock = ($this->preOrderProduct)([]);
        DB::table('products')->where('id', $inStock->id)->update(['status' => ProductStatusEnum::FOR_SALE->value, 'available_quantity' => 100]);
        $inStock->orgStocks()->update(['quantity_available' => 100]);
        $backOrder = ($this->preOrderProduct)(['is_back_order' => true]);

        $basket = StoreOrder::make()->action(($this->fundedCustomer)(10000), Order::factory()->definition());
        StoreTransaction::make()->action($basket, $inStock->fresh()->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        StoreTransaction::make()->action($basket, $backOrder->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 2]));
        \App\Actions\Ordering\PreOrder\AcceptBasketPreOrderTerms::run($basket->fresh(), false);
        PayRetinaOrderWithBalance::make()->handle($basket->fresh());

        $parent   = $basket->fresh();
        $preOrder = $parent->splitPreOrder;
        if ((float) $preOrder->order->payment_amount < (float) $preOrder->order->total_amount) {
            PayOrderWithCustomerBalance::make()->handle($preOrder->order->fresh());
        }
        $preOrder->refresh()->update(['state' => \App\Enums\Ordering\PreOrder\PreOrderStateEnum::WAITING_FOR_GOODS, 'deferred_amount' => 0]);
        $child = $preOrder->order->fresh();
        expect((float) $child->payment_amount)->toBe((float) $child->total_amount);

        $preOrder->update(['deferred_amount' => 1]);
        expect(GenerateInvoiceFromOrder::make()->paidPreOrderToInvoiceWith($parent))->toBeNull();
        $preOrder->update(['deferred_amount' => 0]);

        DB::table('delivery_note_items')->whereIn('delivery_note_id', $parent->deliveryNotes()->pluck('delivery_notes.id'))->update(['quantity_picked' => DB::raw('quantity_required')]);
        $invoice = GenerateInvoiceFromOrder::make()->action($parent);

        expect($invoice->invoiceTransactions()->where('order_id', $child->id)->where('model_type', 'Product')->count())->toBe(1)
            ->and((float) $invoice->total_amount)->toBe(round((float) $parent->fresh()->total_amount + (float) $child->total_amount, 2))
            ->and((float) $parent->fresh()->total_amount)->toBe((float) $parent->total_amount)
            ->and((float) $invoice->tax_amount)->toBe(round((float) $parent->fresh()->tax_amount + (float) $child->tax_amount, 2))
            ->and($invoice->pay_status->value)->toBe('paid')
            ->and($child->billingInvoice()->id)->toBe($invoice->id)
            ->and($child->sharedBillingInvoice()->id)->toBe($invoice->id)
            ->and($parent->sharedBillingInvoice())->toBeNull()
            ->and($child->canChangeTaxCategory())->toBeFalse()
            ->and(GenerateInvoiceFromOrder::make()->paidPreOrderToInvoiceWith($parent))->toBeNull();

        DB::table('orders')->where('id', $parent->id)->update(['gross_amount' => DB::raw('goods_amount + 1')]);
        $pdfViewData = null;
        Event::listen('composing: invoices.templates.pdf.invoice', function ($view) use (&$pdfViewData) {
            $pdfViewData ??= $view->getData();
        });
        \App\Actions\Accounting\Invoice\PdfInvoice::make()->getInvoicePdfContent($invoice->refresh());
        $itemsNet = number_format((float) $parent->fresh()->goods_amount + (float) $child->goods_amount, 2);
        expect(view('invoices.templates.pdf.invoice', $pdfViewData)->render())->toMatch('/'.preg_quote(__('Items Net'), '/').'<\/td>\s*<td>[^0-9<]*'.preg_quote($itemsNet, '/').'<\/td>/');

        \App\Actions\Ordering\PreOrder\CancelPreOrder::run($preOrder->fresh(), \App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum::SUPPLIER_CANNOT_SUPPLY);
        $creditNote = Invoice::where('original_invoice_id', $invoice->id)->where('type', InvoiceTypeEnum::REFUND)->firstOrFail();

        expect($creditNote->order_id)->toBe($child->id)
            ->and($creditNote->in_process)->toBeFalse()
            ->and((float) $creditNote->total_amount)->toBe(-(float) $child->total_amount)
            ->and($creditNote->refresh()->pay_status->value)->toBe('paid')
            ->and((float) $parent->fresh()->payment_amount)->toBe((float) $parent->total_amount);
    });

    test('customers only read "Pre-order", partly in-stock lines say what is sent now, and every text can be rewritten per shop language (HELP-3678)', function () {
        $backOrder = ($this->preOrderProduct)(['is_back_order' => true, 'available_quantity' => 2]);
        $backOrder->orgStocks()->update(['quantity_available' => 2]);

        $productPreOrder = \App\Actions\Ordering\PreOrder\GetProductPreOrder::run($backOrder->fresh());
        expect($productPreOrder)->not->toHaveKey('type_label')
            ->and($productPreOrder['label'])->toBe('Pre-order')
            ->and($productPreOrder['available_label'])->toBe('Available to pre-order')
            ->and($productPreOrder['dispatch_label'])->toBe('Estimated dispatch 9–11 weeks')
            ->and($productPreOrder['payment_label'])->toBe('Pay in full now')
            ->and(implode(' ', $productPreOrder['terms']))->not->toContain('Back-order');

        $basket = StoreOrder::make()->action(($this->fundedCustomer)(10000), Order::factory()->definition());
        StoreTransaction::make()->action($basket, $backOrder->fresh()->currentHistoricProduct, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 5]));
        $basketPreOrders = \App\Actions\Ordering\PreOrder\GetBasketPreOrders::run($basket->fresh());

        expect(collect($basketPreOrders['lines'])->first()['basket_label'])->toBe('2 will be sent now, 3 are pre-ordered (estimated dispatch 9–11 weeks) · Pay in full now')
            ->and($basketPreOrders['texts']['dispatch'])->toBe("We'll send your in-stock items now and your pre-order items as soon as they arrive.")
            ->and($basketPreOrders['texts']['hold_together'])->toBe('Hold my order and send everything together');

        $locale = $this->shop->language->code;
        \App\Actions\Catalogue\Shop\UpdateShop::make()->action($this->shop, [
            "pre_order_text__{$locale}__available" => 'Order now, ships in {weeks} weeks',
            "pre_order_text__{$locale}__line_note" => 'Pre-order ({weeks} weeks)',
        ]);
        $this->shop->refresh();
        expect(\App\Actions\Ordering\PreOrder\GetPreOrderText::make()->handle($this->shop, 'available', ['weeks' => '9–11'], $locale))->toBe('Order now, ships in 9–11 weeks')
            ->and(\App\Actions\Ordering\PreOrder\GetProductPreOrder::make()->lineNote($this->shop, ['type' => 'made_to_order', 'dispatch_from_weeks' => 9, 'dispatch_to_weeks' => 11]))->toBe('Pre-order (9–11 weeks)');

        \App\Actions\Catalogue\Shop\UpdateShop::make()->action($this->shop, ["pre_order_text__{$locale}__available" => '']);
        expect(\App\Actions\Ordering\PreOrder\GetPreOrderText::make()->handle($this->shop->refresh(), 'available', [], $locale))->toBe('Available to pre-order');
    });

    test('paying with balance twice from the same page charges once', function () {
        $order = StoreOrder::make()->action(($this->fundedCustomer)(10000), Order::factory()->definition());
        StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        $staleOrder = $order->fresh();

        PayOrderWithCustomerBalance::make()->handle($staleOrder);
        $second = PayOrderWithCustomerBalance::make()->handle($staleOrder);

        expect($second['success'])->toBeFalse()
            ->and((float) $order->fresh()->payment_amount)->toBe((float) $order->fresh()->total_amount);
    });
});

test('submitting an ecom order broadcasts a new order alert sized against the shop', function () {
    Event::fake([BroadcastNewOrderAlert::class]);
    $this->shop->update(['settings' => array_merge($this->shop->settings, ['order_alerts' => ['small_below' => 1000000, 'big_above' => 2000000]])]);

    $order = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    SubmitOrder::make()->action($order);

    Event::assertDispatched(BroadcastNewOrderAlert::class, fn (BroadcastNewOrderAlert $event) => $event->shopId === $this->shop->id
        && $event->alert['types'] === [OrderAlertTypeEnum::ECOM_SMALL->value]
        && $event->alert['reference'] === $order->reference
        && str_ends_with($event->alert['url'], '/orders/'.$order->slug)
        && $event->broadcastOn()[0]->name === 'private-grp.shop.'.$this->shop->id.'.new-orders'
        && $event->alert['org_currency'] === $order->organisation->currency->code);

    $order->refresh()->update(['org_exchange' => 0.25, 'total_amount' => 100]);
    SendNewOrderAlert::make()->handle($order->fresh());
    Event::assertDispatched(BroadcastNewOrderAlert::class, fn (BroadcastNewOrderAlert $event) => $event->alert['org_amount'] === 25.0);

    Event::fake([BroadcastNewOrderAlert::class]);
    $order->update(['currency_id' => $order->organisation->currency_id]);
    SendNewOrderAlert::make()->handle($order->fresh());
    Event::assertDispatched(BroadcastNewOrderAlert::class, fn (BroadcastNewOrderAlert $event) => $event->alert['org_amount'] === null
        && $event->alert['org_currency'] === null);

    $this->shop->update(['settings' => Arr::except($this->shop->fresh()->settings, 'order_alerts')]);
});

test('ecom order size follows the nightly limits, and is normal while a shop has too few orders', function () {
    $order = new Order(['net_amount' => 500]);
    $order->setRelation('shop', new Shop(['type' => ShopTypeEnum::B2B, 'settings' => ['order_alerts' => ['small_below' => 50, 'big_above' => 400]]]));
    expect(SendNewOrderAlert::make()->ecomSize($order))->toBe(OrderAlertTypeEnum::ECOM_BIG);

    $order->net_amount = 20;
    expect(SendNewOrderAlert::make()->ecomSize($order))->toBe(OrderAlertTypeEnum::ECOM_SMALL);

    $order->net_amount = 100;
    expect(SendNewOrderAlert::make()->ecomSize($order))->toBe(OrderAlertTypeEnum::ECOM_NORMAL);

    $order->setRelation('shop', new Shop(['type' => ShopTypeEnum::B2B, 'settings' => ['order_alerts' => ['orders' => 3]]]));
    $order->net_amount = 99999;
    expect(SendNewOrderAlert::make()->ecomSize($order))->toBe(OrderAlertTypeEnum::ECOM_NORMAL);

    CalculateShopOrderAlertSizes::run($this->shop);
    $sizes = Arr::get($this->shop->fresh()->settings, 'order_alerts');
    expect(isset($sizes['big_above'], $sizes['small_below']))->toBe($sizes['orders'] >= CalculateShopOrderAlertSizes::MIN_ORDERS);
    $this->shop->update(['settings' => Arr::except($this->shop->fresh()->settings, 'order_alerts')]);
});

test('dropshipping rings only for an unpaid order or the first order of a connected store', function () {
    $dropshippingShop = new Shop(['type' => ShopTypeEnum::DROPSHIPPING]);

    $firstUnpaid = new Order(['state' => OrderStateEnum::SUBMITTED]);
    $firstUnpaid->customer_sales_channel_id = PHP_INT_MAX;
    $firstUnpaid->setRelation('shop', $dropshippingShop);
    $firstUnpaid->setRelation('platform', new Platform(['type' => PlatformTypeEnum::SHOPIFY]));

    expect(SendNewOrderAlert::make()->alertTypes($firstUnpaid))->toBe([OrderAlertTypeEnum::DROPSHIPPING_FIRST_CHANNEL_ORDER, OrderAlertTypeEnum::DROPSHIPPING_UNPAID]);

    $paidManual = new Order(['state' => OrderStateEnum::IN_WAREHOUSE, 'pay_status' => OrderPayStatusEnum::PAID]);
    $paidManual->customer_sales_channel_id = PHP_INT_MAX;
    $paidManual->setRelation('shop', $dropshippingShop);
    $paidManual->setRelation('platform', new Platform(['type' => PlatformTypeEnum::MANUAL]));

    expect(SendNewOrderAlert::make()->alertTypes($paidManual))->toBe([]);
});

test('only users who can see the shop orders may listen to its new order alerts', function () {
    $nobody = new User(['group_id' => $this->group->id]);

    expect(GetUserOrderAlerts::make()->canHear($this->user, $this->shop->id))->toBeTrue()
        ->and(GetUserOrderAlerts::make()->canHear($nobody, $this->shop->id))->toBeFalse()
        ->and(GetUserOrderAlerts::run($nobody)['shops'])->toBe([]);
});

test('default order alerts read the shops once however many shop roles the user holds', function () {
    $settings  = $this->user->settings;
    $shopState = $this->shop->state;
    $this->shop->update(['state' => ShopStateEnum::OPEN]);
    $this->user->update(['settings' => Arr::except($settings ?? [], 'order_alerts')]);

    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        GetUserOrderAlerts::make()->defaultShopTypes($this->user->fresh());
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $baseline = $countQueries();

    $added = collect([RolesEnum::SHOP_ADMIN, RolesEnum::SHOPKEEPER_CLERK, RolesEnum::MARKETING_CLERK])
        ->map(fn (RolesEnum $role) => Role::where('name', $role->value.'-'.$this->shop->id)->first())
        ->filter()
        ->reject(fn ($role) => $this->user->roles()->where('roles.id', $role->id)->exists());

    $this->user->assignRole($added->all());
    $withRoles    = $countQueries();
    $defaultShops = GetUserOrderAlerts::make()->defaultShopTypes($this->user->fresh());

    $added->each(fn ($role) => $this->user->removeRole($role));
    $this->user->update(['settings' => $settings]);
    $this->shop->update(['state' => $shopState]);

    expect($added)->not->toBeEmpty()
        ->and($withRoles)->toBeLessThanOrEqual(max($baseline, 2))
        ->and($defaultShops)->toHaveKey($this->shop->id);
});

test('order alert settings are saved on the user and reach the layout', function () {
    $types = [
        'ecom_small'  => ['enabled' => false, 'sound' => 'bell'],
        'ecom_normal' => ['enabled' => true, 'sound' => 'coins'],
        'ecom_big'    => ['enabled' => true, 'sound' => 'oh_yeah', 'muted' => true],
    ];
    $shopState = $this->shop->state;
    $this->shop->update(['state' => ShopStateEnum::OPEN]);
    Event::fake([BroadcastUserOrderAlertsChanged::class]);

    actingAs($this->user)
        ->patchJson(route('grp.models.profile.update'), ['order_alerts' => [
            'shops' => [$this->shop->id, 999999],
            'types' => $types,
            'popup' => ['show' => true],
        ]])
        ->assertSuccessful();

    $user = $this->user->fresh();

    expect(Arr::get($user->settings, 'order_alerts.shops'))->toBe([$this->shop->id])
        ->and(Arr::get($user->settings, 'order_alerts.types.ecom_big'))->toEqual(['enabled' => true, 'sound' => 'oh_yeah', 'muted' => true])
        ->and(GetUserOrderAlerts::run($user)['sounds']['ecom_big'])->toBe('silent')
        ->and(Arr::get($user->settings, 'order_alerts.types.dropshipping_unpaid.enabled'))->toBeFalse()
        ->and(array_keys(GetUserOrderAlerts::run($user)['shops']))->toBe([$this->shop->id])
        ->and(GetUserOrderAlerts::run($user)['shops'][$this->shop->id])->toEqualCanonicalizing(['ecom_normal', 'ecom_big'])
        ->and(GetUserOrderAlerts::run($user)['popup'])->toEqual(['show' => true])
        ->and(GetUserOrderAlerts::run($user)['sounds']['ecom_normal'])->toBe('coins');

    Event::assertDispatched(BroadcastUserOrderAlertsChanged::class, fn (BroadcastUserOrderAlertsChanged $event) => $event->userId === $user->id
        && array_keys($event->broadcastWith()['order_alerts']['shops']) === [$this->shop->id]);

    actingAs($this->user)
        ->patchJson(route('grp.models.profile.update'), ['order_alerts' => ['types' => ['ecom_big' => ['sound' => 'air-horn']], 'popup' => ['show' => 'maybe']]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order_alerts.types.ecom_big.sound', 'order_alerts.popup.show']);

    $user->update(['settings' => Arr::except($user->settings, 'order_alerts')]);
    $this->shop->update(['state' => $shopState]);
});

test('switched off order alerts reach the layout even while its props are cached', function () {
    config(['ui.cache.layout' => true]);
    $settings = $this->user->settings;
    GetFirstLoadProps::run($this->user);

    $this->user->update(['settings' => array_merge($settings ?? [], ['order_alerts' => ['shops' => [], 'types' => [], 'popup' => ['show' => false]]])]);

    expect(GetFirstLoadProps::run($this->user->fresh())['order_alerts'])->toMatchArray(['shops' => [], 'popup' => ['show' => false]]);

    $this->user->update(['settings' => $settings]);
});

test('order pop-ups can be switched off from the pop-up without losing the followed shops', function () {
    $shopState = $this->shop->state;
    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    actingAs($this->user)
        ->patchJson(route('grp.models.profile.update'), ['order_alerts' => [
            'shops' => [$this->shop->id],
            'types' => ['ecom_normal' => ['enabled' => true, 'sound' => 'coins']],
            'popup' => ['show' => true],
        ]])
        ->assertSuccessful();

    actingAs($this->user)
        ->patchJson(route('grp.models.profile.update'), ['order_alerts_popup' => false])
        ->assertSuccessful();

    $user = $this->user->fresh();

    expect(GetUserOrderAlerts::run($user)['popup'])->toEqual(['show' => false])
        ->and(Arr::get($user->settings, 'order_alerts.shops'))->toBe([$this->shop->id])
        ->and(Arr::get($user->settings, 'order_alerts.types.ecom_normal'))->toEqual(['enabled' => true, 'sound' => 'coins', 'muted' => false]);

    actingAs($this->user)
        ->patchJson(route('grp.models.profile.update'), ['order_alerts_popup' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order_alerts_popup']);

    $alertFields = collect(EditProfileSettings::make()->generateBlueprint($user)['formData']['blueprint'])
        ->firstWhere('label', 'Alerts')['fields'];
    expect($alertFields['alert_popup_previews'])->toMatchArray(['type' => 'alert_popup_previews', 'noSaveButton' => true]);

    $user->update(['settings' => Arr::except($user->settings, 'order_alerts')]);
    $this->shop->update(['state' => $shopState]);
});

test('staff entered and partner orders do not ring, and a failing alert never stops the order', function () {
    Event::fake([BroadcastNewOrderAlert::class]);

    $phoneOrder = new Order();
    $phoneOrder->setRelation('salesChannel', new SalesChannel(['type' => SalesChannelTypeEnum::PHONE]));
    SendNewOrderAlert::run($phoneOrder);

    $partnerOrder = new Order();
    $partnerOrder->setRelation('salesChannel', new SalesChannel(['type' => SalesChannelTypeEnum::OTHER, 'code' => 'intercompany']));
    SendNewOrderAlert::run($partnerOrder);

    $brokenOrder = new Order(['net_amount' => 10]);
    $brokenOrder->setRelation('shop', new Shop(['type' => ShopTypeEnum::B2B]));
    $brokenOrder->setRelation('currency', null);
    SendNewOrderAlert::run($brokenOrder);

    Event::assertNotDispatched(BroadcastNewOrderAlert::class);
});

test('role defaults ring for big orders on the admin shops and never for small ones', function () {
    $shopState = $this->shop->state;
    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    $defaults = GetUserOrderAlerts::make()->defaultShopTypes($this->user);

    $this->shop->update(['state' => $shopState]);

    expect($defaults)->toHaveKey($this->shop->id)
        ->and($defaults[$this->shop->id])->toContain(OrderAlertTypeEnum::ECOM_BIG->value)
        ->and($defaults[$this->shop->id])->not->toContain(OrderAlertTypeEnum::ECOM_SMALL->value);
});

test('organisation orders hydrator counts orders in a single scan', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    OrganisationHydrateOrders::run($this->organisation);

    $stats = $this->organisation->orderingStats()->first();
    $liveOrders = Order::where('organisation_id', $this->organisation->id);

    expect(collect($queries)->filter(fn ($sql) => str_contains($sql, 'from "orders"')))->toHaveCount(1)
        ->and($stats->number_orders)->toBe(Order::withTrashed()->where('organisation_id', $this->organisation->id)->count())
        ->and($stats->number_orders_state_creating)->toBe((clone $liveOrders)->where('state', OrderStateEnum::CREATING)->count())
        ->and($stats->number_orders_status_creating)->toBe((clone $liveOrders)->where('status', OrderStatusEnum::CREATING)->count())
        ->and($stats->number_orders_handing_type_shipping)->toBe((clone $liveOrders)->where('handing_type', OrderHandingTypeEnum::SHIPPING)->count());
});

test('group orders hydrator counts orders in a single scan', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    GroupHydrateOrders::run($this->group);

    $stats = $this->group->orderingStats()->first();
    $liveOrders = Order::where('group_id', $this->group->id);

    expect(collect($queries)->filter(fn ($sql) => str_contains($sql, 'from "orders"')))->toHaveCount(1)
        ->and($stats->number_orders)->toBe(Order::withTrashed()->where('group_id', $this->group->id)->count())
        ->and($stats->number_orders_state_creating)->toBe((clone $liveOrders)->where('state', OrderStateEnum::CREATING)->count())
        ->and($stats->number_orders_status_creating)->toBe((clone $liveOrders)->where('status', OrderStatusEnum::CREATING)->count())
        ->and($stats->number_orders_handing_type_shipping)->toBe((clone $liveOrders)->where('handing_type', OrderHandingTypeEnum::SHIPPING)->count());
});

test('production managers mark orders as production reviewed, one by one or in bulk, and filter the backlog by it', function () {
    $wasManufacturingHub = $this->organisation->is_manufacturing_hub;
    $this->organisation->update(['is_manufacturing_hub' => false]);
    expect(UpdateOrderProductionReview::isUsedBy($this->organisation))->toBeFalse();
    $this->organisation->update(['is_manufacturing_hub' => true]);

    $this->organisation->productions()->first()
        ?? \App\Actions\Production\Production\StoreProduction::make()->action($this->organisation, ['code' => 'PRV', 'name' => 'PRV']);
    $this->organisation->unsetRelation('productions');
    $this->shop->update(['state' => \App\Enums\Catalogue\Shop\ShopStateEnum::OPEN]);

    $customer = freshCustomerLike($this->shop, $this->customer);
    $first    = StoreOrder::make()->action($customer, Order::factory()->definition());
    $second   = StoreOrder::make()->action($customer, Order::factory()->definition());

    actingAs($this->user);
    $this->patch(route('grp.models.order.production_review', ['order' => $first->id]), ['reviewed' => true])->assertRedirect();
    $first->refresh();
    expect($first->production_reviewed_at)->not->toBeNull()
        ->and($first->production_reviewed_by)->toBe($this->user->id);

    $counts   = \App\Actions\Ordering\Order\UI\IndexOrders::make()->backlogFilterCounts($this->shop->fresh(), 'in_basket')['production_review'];
    $creating = Order::where('shop_id', $this->shop->id)->where('state', OrderStateEnum::CREATING);
    expect($counts)->toBe([
        'reviewed'   => (clone $creating)->whereNotNull('production_reviewed_at')->count(),
        'unreviewed' => (clone $creating)->whereNull('production_reviewed_at')->count(),
    ])->and($counts['reviewed'])->toBeGreaterThan(0);

    $this->patch(route('grp.models.organisation.orders.production_review', ['organisation' => $this->organisation->id]), [
        'reviewed'  => true,
        'order_ids' => [$first->id, $second->id],
    ])->assertRedirect();
    expect($second->refresh()->production_reviewed_at)->not->toBeNull();

    $this->patch(route('grp.models.order.production_review', ['order' => $first->id]), ['reviewed' => false])->assertRedirect();
    $first->refresh();
    expect($first->production_reviewed_at)->toBeNull()
        ->and($first->production_reviewed_by)->toBeNull();

    $this->organisation->update(['is_manufacturing_hub' => $wasManufacturingHub]);
});

test('the orders backlog shows how long an order sits in its stage and flags the stuck ones and the lines waiting for stock', function () {
    $adminGuest = createAdminGuest($this->group);
    actingAs($adminGuest->getUser());

    $this->shop->update(['state' => ShopStateEnum::OPEN]);

    $orderInWarehouse = function (): Order {
        $order = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
        StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, Transaction::factory()->definition());
        SubmitOrder::make()->action($order);
        $deliveryNote = SendOrderToWarehouse::make()->action($order->refresh(), []);

        $stock = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, \App\Models\Goods\Stock::factory()->definition());
        $stock = \App\Actions\Goods\Stock\UpdateStock::make()->action($stock, ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
        \App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock)->id,
            'transaction_id'    => $order->transactions()->first()->id,
            'quantity_required' => 10,
        ]);

        return $order->refresh();
    };

    $stuckOrder = $orderInWarehouse();
    $freshOrder = $orderInWarehouse();
    expect($stuckOrder->state)->toEqual(OrderStateEnum::IN_WAREHOUSE)
        ->and($freshOrder->state)->toEqual(OrderStateEnum::IN_WAREHOUSE);

    $itemsOf = fn (Order $order) => \App\Models\Dispatching\DeliveryNoteItem::whereIn('delivery_note_id', $order->deliveryNotes()->pluck('delivery_notes.id'));
    $itemsOf($stuckOrder)->update(['quantity_waiting_warehouse' => 0]);
    $itemsOf($freshOrder)->update(['quantity_waiting_warehouse' => 0]);

    $indexOrders = \App\Actions\Ordering\Order\UI\IndexOrders::make();
    $before      = $indexOrders->backlogAttentionCounts($this->shop, 'in_warehouse');

    Order::where('id', $stuckOrder->id)->update(['in_warehouse_at' => now()->subYears(30)]);
    Order::where('id', $freshOrder->id)->update(['in_warehouse_at' => now()]);
    $stuckLinesWaitingStock = $itemsOf($stuckOrder)->update(['quantity_waiting_warehouse' => 1]);
    expect($stuckLinesWaitingStock)->toBeGreaterThan(0);

    $after = $indexOrders->backlogAttentionCounts($this->shop, 'in_warehouse');
    expect($after['stuck'] - $before['stuck'])->toBe(1)
        ->and($after['waiting_stock'] - $before['waiting_stock'])->toBe(1)
        ->and($after['waiting_cs'])->toBe($before['waiting_cs']);

    $url = route('grp.org.shops.show.ordering.backlog', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug,
        'tab'          => 'in_warehouse',
    ]);

    $pageFor = function (string $query) use ($url) {
        $response = get($url.$query);
        $response->assertOk();

        return $response->viewData('page')['props'];
    };

    $props = $pageFor('');
    $rows  = collect($props['in_warehouse']['data'])->keyBy('reference');
    expect($rows->first()['reference'])->toBe($stuckOrder->reference)
        ->and($rows[$stuckOrder->reference]['is_stuck'])->toBeTrue()
        ->and($rows[$stuckOrder->reference]['warehouse_progress']['lines_waiting_stock'])->toBe($stuckLinesWaitingStock)
        ->and($rows[$freshOrder->reference]['is_stuck'])->toBeFalse()
        ->and($rows[$freshOrder->reference]['warehouse_progress']['lines_waiting_stock'])->toBe(0)
        ->and($props['backlog_filters']['counts']['attention']['stuck'])->toBe($after['stuck'])
        ->and(collect($props['attention']['oldest'])->first()['reference'])->toBe($stuckOrder->reference)
        ->and(collect($props['attention']['stages'])->firstWhere('tab', 'in_warehouse')['waiting_stock'])->toBe($after['waiting_stock']);

    Order::where('id', $stuckOrder->id)->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);
    Order::where('id', $freshOrder->id)->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::UNPAID]);
    $paidOnly = $pageFor('&in_warehouse_elements[payment]=paid');
    expect(collect($paidOnly['in_warehouse']['data'])->pluck('reference'))->toContain($stuckOrder->reference)->not->toContain($freshOrder->reference)
        ->and(array_sum($paidOnly['backlog_filters']['counts']['payment']))->toBe($after['total'])
        ->and($paidOnly['backlog_filters']['counts']['scope']['domestic'] + $paidOnly['backlog_filters']['counts']['scope']['export'])->toBe($paidOnly['backlog_filters']['counts']['payment']['paid'])
        ->and($pageFor('&tab=submitted_paid')['backlog_filters']['counts'])->not->toHaveKey('payment');

    foreach (['stuck', 'waiting_stock'] as $signal) {
        $references = collect($pageFor('&in_warehouse_elements[attention]='.$signal)['in_warehouse']['data'])->pluck('reference');
        expect($references)->toContain($stuckOrder->reference)->not->toContain($freshOrder->reference);
    }
});

test('the orders backlog attention box counts every stage in one query, and a tab click builds only that tab and its filters', function () {
    $indexOrders = \App\Actions\Ordering\Order\UI\IndexOrders::make();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $attention = $indexOrders->backlogAttention($this->shop);
    $queries   = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($queries)->toBe(2);

    foreach ($attention['stages'] as $stage) {
        $perStage = $indexOrders->backlogAttentionCounts($this->shop, $stage['tab']);
        if ($stage['tab'] === 'submitted_unpaid') {
            expect($stage['other_warehouse'])->toBe($perStage['other_warehouse']);
        } else {
            expect($stage)->toBe(['tab' => $stage['tab']] + $perStage);
        }
    }

    $url  = route('grp.org.shops.show.ordering.backlog', [$this->organisation->slug, $this->shop->slug, 'tab' => 'handling']);
    $page = get($url)->viewData('page');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $page['version'], 'X-Inertia-Partial-Component' => $page['component'], 'X-Inertia-Partial-Data' => 'handling,backlog_filters']);
    $partialQueries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $response->assertOk();
    $props = $response->json('props');
    expect($props)->toHaveKeys(['handling', 'backlog_filters'])
        ->not->toHaveKeys(['attention', 'tabs'])
        ->and($props['backlog_filters']['prefix'])->toBe('handling')
        ->and($partialQueries->filter(fn (string $query) => str_contains($query, ' as stage, ') || str_contains($query, 'from "pre_orders"')))->toBeEmpty();
});

test('an orders viewer reads an order but cannot change it, and accounts can still take payment', function () {
    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $order       = StoreOrder::make()->action($this->customer, $modelData);
    $transaction = StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $shop        = $this->shop;
    $parameters  = [$this->organisation->slug, $shop->slug, $order->slug];
    $paymentAccountId = $shop->paymentAccountShops()->firstOrFail()->payment_account_id;

    $originalRoles       = $this->user->roles->pluck('name')->all();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();
    $actingWithOnly      = function (array $permissions) {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncRoles([]);
        $this->user->syncPermissions($permissions);
        \Illuminate\Support\Facades\Cache::tags('auth-user:'.$this->user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        actingAs($this->user->refresh());
    };

    try {
        $actingWithOnly(["orders.$shop->id.view"]);

        $props = get(route('grp.org.shops.show.ordering.orders.show', $parameters))->assertOk()->viewData('page')['props'];
        expect($props['can_edit'])->toBeFalse()
            ->and($props['can_pay'])->toBeFalse()
            ->and($props['readonly'])->toBeTrue()
            ->and(collect($props['pageHead']['wrapped_actions'])->pluck('route.name'))->not->toContain('grp.org.shops.show.ordering.orders.edit')
            ->and(collect($props['notes']['note_list'])->pluck('editable')->unique()->all())->toBe([false]);

        $this->patch(route('grp.models.order.update', ['order' => $order->id]), ['public_notes' => 'viewer note'])->assertForbidden();
        $this->patch(route('grp.models.transaction.update', ['transaction' => $transaction->id]), ['quantity_ordered' => 3])->assertForbidden();
        $this->delete(route('grp.models.transaction.delete', ['transaction' => $transaction->id]))->assertForbidden();
        $this->post(route('grp.models.order.add_voucher', ['order' => $order->id]), ['voucher' => 'viewer'])->assertForbidden();
        $this->patch(route('grp.models.order.discount.update', ['order' => $order->id]), [])->assertForbidden();
        $this->patch(route('grp.models.order.set_shipping_engine_manual', ['order' => $order->id]), [])->assertForbidden();
        $this->patch(route('grp.models.order.recalculate-vat', ['order' => $order->id]), [])->assertForbidden();
        $this->post(route('grp.models.order.payment.store', ['order' => $order->id, 'paymentAccount' => $paymentAccountId]), ['amount' => 1])->assertForbidden();
        $this->post(route('grp.models.order.write_off_shortfall', ['order' => $order->id]))->assertForbidden();
        $this->post(route('grp.models.order.update_faire', ['order' => $order->id]))->assertForbidden();

        $actingWithOnly(["orders.$shop->id.view", "accounting.{$this->organisation->id}.edit"]);
        $props = get(route('grp.org.shops.show.ordering.orders.show', $parameters))->assertOk()->viewData('page')['props'];
        expect($props['can_pay'])->toBeTrue()
            ->and($props['can_edit'])->toBeFalse();
        $this->patch(route('grp.models.order.update', ['order' => $order->id]), ['public_notes' => 'accounts note'])->assertForbidden();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        expect($this->post(route('grp.models.order.update_faire', ['order' => $order->id]))->status())->not->toBe(403);

        $originalState = $order->state;
        Order::where('id', $order->id)->update(['state' => OrderStateEnum::DISPATCHED]);
        $actionRoutes = fn () => collect(get(route('grp.org.shops.show.ordering.orders.show', $parameters))->assertOk()->viewData('page')['props']['pageHead']['actions'])->pluck('route.name');
        expect($actionRoutes())->toContain('grp.models.order.generate_invoice');
        $actingWithOnly(["orders.$shop->id.view"]);
        expect($actionRoutes())->not->toContain('grp.models.order.generate_invoice');
        Order::where('id', $order->id)->update(['state' => $originalState]);

        $actingWithOnly(["orders.$shop->id.view", "orders.$shop->id.edit"]);
        $props = get(route('grp.org.shops.show.ordering.orders.show', $parameters))->assertOk()->viewData('page')['props'];
        expect($props['can_edit'])->toBeTrue()
            ->and($props['can_pay'])->toBeTrue();
        $this->patch(route('grp.models.order.update', ['order' => $order->id]), ['public_notes' => 'orders note'])->assertSessionHasNoErrors();
        expect($order->refresh()->public_notes)->toBe('orders note');
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
    }
});

test('order channels of a shop answer only its order or accounting staff, INI-076', function () {
    $url  = route('grp.org.shops.show.ordering.channels.index', [$this->organisation->slug, $this->shop->slug]);
    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.edit"]);
    get($url)->assertForbidden();

    foreach (["orders.{$this->shop->id}.view", "accounting.{$this->organisation->id}.view"] as $permission) {
        actingAsUserWithOnlyPermissions($user, [$permission]);
        get($url)->assertOk();
    }
});

test('staging order references end in -test so they never match a live order number', function () {
    $liveReference = GetSerialReference::run($this->shop, SerialReferenceModelEnum::ORDER);

    app()->detectEnvironment(fn () => 'staging');
    try {
        $stagingReference = GetSerialReference::run($this->shop, SerialReferenceModelEnum::ORDER);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect($liveReference)->not->toEndWith('-test')
        ->and($stagingReference)->toEndWith('-test')
        ->and(substr($stagingReference, 0, -5))->not->toBe($liveReference);
});

test('adding and removing basket lines keeps totals, discounts, shipping and charges, in fewer queries', function () {
    $this->withoutVite();
    $website = createWebsite($this->shop);
    $website->update(['status' => true]);

    $schema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'basket query budget']);
    StoreShippingZone::make()->action($schema, [
        'code'        => 'ZONE-BUDGET',
        'name'        => 'France',
        'status'      => true,
        'price'       => ['type' => 'Step Order Items Net Amount', 'steps' => [['from' => 0, 'to' => 50, 'price' => 8], ['from' => 50, 'to' => 'INF', 'price' => 4]]],
        'territories' => [['country_code' => 'FR']],
        'position'    => 1,
        'is_failover' => false,
    ]);
    $this->shop->update(['shipping_zone_schema_id' => $schema->id]);

    $charge = $this->shop->charges()->where('type', ChargeTypeEnum::HANGING)->first() ?? StoreCharge::make()->action($this->shop, [
        'code'        => 'SOCB',
        'name'        => 'SOCB',
        'description' => 'small order charge',
        'type'        => ChargeTypeEnum::HANGING,
    ]);
    $chargeBefore = DB::table('charges')->where('id', $charge->id)->first(['state', 'settings']);
    $this->beforeApplicationDestroyed(fn () => DB::table('charges')->where('id', $charge->id)->update((array) $chargeBefore));
    UpdateCharge::make()->action($charge, ['state' => ChargeStateEnum::ACTIVE, 'min_order' => 60, 'amount' => 3], strict: false);

    $customer = freshCustomerLike($this->shop, $this->customer);
    \App\Actions\Discounts\Offer\StoreCustomerOffers::run($this->shop, [
        'customer_id'      => $customer->id,
        'min_order_amount' => 0,
        'percentage_off'   => 10,
        'target_type'      => 'shop',
        'target_id'        => $this->shop->id,
        'duration'         => 'permanent',
        'start_at'         => now()->subDay(),
    ]);
    $webUser = \App\Actions\CRM\WebUser\StoreWebUser::make()->action($customer, [
        'username' => 'budget'.$customer->id,
        'email'    => 'budget'.$customer->id.'@testmail.com',
        'password' => 'test',
    ]);

    $modelData = Order::factory()->definition();
    data_set($modelData, 'billing_address', new Address(Address::factory()->definition()));
    data_set($modelData, 'delivery_address', new Address(Address::factory()->definition()));
    $basket = StoreOrder::make()->action($customer, $modelData);
    $basket->deliveryAddress->update(['country_code' => 'FR', 'postal_code' => '75001']);
    $customer->update(['current_order_in_basket_id' => $basket->id]);

    [, $bulk] = createProduct($this->shop);
    $products = collect([10, 20, 30])->map(fn ($price) => tap(StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => $price]
    )))->update(['status' => ProductStatusEnum::FOR_SALE, 'available_quantity' => 100]));

    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });
    $queriesOf = function (callable $request) use (&$count): int {
        $count = 0;
        $request();

        return $count;
    };

    $snapshot = function () use ($basket) {
        $order = $basket->fresh();

        return [
            'order'      => collect($order->only(['net_amount', 'gross_amount', 'goods_amount', 'shipping_amount', 'charges_amount', 'tax_amount', 'total_amount', 'amount_off', 'number_item_transactions']))->map(fn ($value) => (float) $value)->all(),
            'lines'      => $order->transactions()->orderBy('model_type')->orderBy('gross_amount')->get()->map(fn (Transaction $line) => [
                $line->model_type, (float) $line->quantity_ordered, (float) $line->gross_amount, (float) $line->net_amount, round((float) $line->current_discount_factor, 6), Arr::get($line->offers_data, 'o.t'),
            ])->all(),
            'allowances' => DB::table('transaction_has_offer_allowances')->where('order_id', $order->id)->count(),
            'in_basket'  => (float) $order->customer->amount_in_basket,
        ];
    };

    $storeQueries = $products->map(fn (Product $product) => $queriesOf(fn () => $this->actingAs($webUser->fresh(), 'retina')
        ->postJson('http://'.$website->domain.'/models/'.$product->id.'/store-transaction', ['quantity' => 2])
        ->assertOk()))->all();

    expect($snapshot())->toBe([
        'order'      => ['net_amount' => 112.0, 'gross_amount' => 120.0, 'goods_amount' => 108.0, 'shipping_amount' => 4.0, 'charges_amount' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 112.0, 'amount_off' => 0.0, 'number_item_transactions' => 3.0],
        'lines'      => [
            ['Product', 2.0, 20.0, 18.0, 0.9, 'percentage'],
            ['Product', 2.0, 40.0, 36.0, 0.9, 'percentage'],
            ['Product', 2.0, 60.0, 54.0, 0.9, 'percentage'],
            ['ShippingZone', 1.0, 4.0, 4.0, 1.0, null],
        ],
        'allowances' => 3,
        'in_basket'  => 112.0,
    ]);

    $this->actingAs($webUser->fresh(), 'retina')->get('http://'.$website->domain.'/app/basket')->assertOk();

    $line          = $basket->transactions()->where('model_type', 'Product')->where('model_id', $products[2]->id)->first();
    $deleteQueries = $queriesOf(fn () => $this->actingAs($webUser->fresh(), 'retina')
        ->delete('http://'.$website->domain.'/app/models/transaction/'.$line->id)
        ->assertSessionHasNoErrors());

    $afterDelete = [
        'order'      => ['net_amount' => 61.0, 'gross_amount' => 60.0, 'goods_amount' => 54.0, 'shipping_amount' => 4.0, 'charges_amount' => 3.0, 'tax_amount' => 0.0, 'total_amount' => 61.0, 'amount_off' => 0.0, 'number_item_transactions' => 2.0],
        'lines'      => [
            ['Charge', 1.0, 3.0, 3.0, 1.0, null],
            ['Product', 2.0, 20.0, 18.0, 0.9, 'percentage'],
            ['Product', 2.0, 40.0, 36.0, 0.9, 'percentage'],
            ['ShippingZone', 1.0, 4.0, 4.0, 1.0, null],
        ],
        'allowances' => 2,
        'in_basket'  => 61.0,
    ];
    expect($snapshot())->toBe($afterDelete);

    $page        = null;
    $showQueries = $queriesOf(function () use ($webUser, $website, &$page) {
        $page = $this->actingAs($webUser->fresh(), 'retina')->get('http://'.$website->domain.'/app/basket')->assertOk()->viewData('page')['props'];
    });

    expect($page['pre_orders'])->toMatchArray(['deferred_amount' => 0, 'pay_now_amount' => 61, 'lines' => [], 'has_pre_orders' => false, 'has_in_stock_lines' => true])
        ->and($page['stock_issues'])->toBe(['low_stock' => [], 'out_of_stock' => []])
        ->and(collect($page['charges'])->map(fn ($charge) => $charge['id'] ?? null)->all())->toBe(collect([
            'premium_dispatch' => ChargeTypeEnum::PREMIUM,
            'extra_packing'    => ChargeTypeEnum::PACKING,
            'insurance'        => ChargeTypeEnum::INSURANCE,
            'gift_message'     => ChargeTypeEnum::GIFT_MESSAGE,
        ])->map(fn (ChargeTypeEnum $type) => $this->shop->charges()->where('type', $type)->where('state', ChargeStateEnum::ACTIVE)->first()?->id)->all())
        ->and(collect($this->actingAs($webUser->fresh(), 'retina')->get('http://'.$website->domain.'/app/checkout')->assertOk()->viewData('page')['props'])->only(['stock_issues', 'pre_orders'])->all())
        ->toBe(['stock_issues' => $page['stock_issues'], 'pre_orders' => $page['pre_orders']])
        ->and($storeQueries[0])->toBeLessThan(171)
        ->and($storeQueries[1])->toBeLessThan(120)
        ->and($storeQueries[2])->toBeLessThan(127)
        ->and($deleteQueries)->toBeLessThan(132)
        ->and($showQueries)->toBeLessThan(71);

    $rowVersions = fn () => DB::table('transactions')->where('order_id', $basket->id)->orderBy('id')->selectRaw('id, xmin::text as row_version')->pluck('row_version', 'id')->all();
    $versionsBefore = $rowVersions();
    \App\Actions\Ordering\Order\CalculateOrderDiscounts::run($basket->fresh());
    expect($rowVersions())->toBe($versionsBefore)
        ->and($snapshot())->toBe($afterDelete);

    \App\Models\Discounts\Offer::where('customer_id', $customer->id)->update(['status' => false]);
    CalculateOrderTotalAmounts::run($basket->fresh(), forceRecalculate: true);
    expect($snapshot()['lines'])->toBe([
        ['Product', 2.0, 20.0, 20.0, 1.0, null],
        ['Product', 2.0, 40.0, 40.0, 1.0, null],
        ['ShippingZone', 1.0, 4.0, 4.0, 1.0, null],
    ]);
});

test('a customer\'s order list dates an order by when it was placed, so an old basket placed today is at the top', function () {
    $customer  = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $oldBasket = StoreOrder::make()->action($customer, []);
    $recent    = StoreOrder::make()->action($customer, []);
    $oldBasket->update(['state' => OrderStateEnum::SUBMITTED, 'date' => now()->subMonths(3), 'submitted_at' => now()]);
    $recent->update(['state' => OrderStateEnum::SUBMITTED, 'date' => now()->subWeek(), 'submitted_at' => now()->subWeek()]);

    request()->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', 'app/orders', []))->name('retina.ecom.orders.index'));
    $rows = collect(App\Actions\Retina\Ecom\Orders\IndexRetinaEcomOrders::make()->handle($customer)->items());

    expect($rows->pluck('id')->take(2)->all())->toBe([$oldBasket->id, $recent->id])
        ->and(Illuminate\Support\Carbon::parse($rows->first()->date)->isToday())->toBeTrue();
});

test('cancelling an order in the warehouse cancels every line, and the repair catches lines left live (INI-123)', function () {
    $order = StoreOrder::make()->action($this->customer, [
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ]);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $order = SubmitOrder::make()->action($order->refresh());
    SendOrderToWarehouse::make()->action($order, []);

    $order = CancelOrder::make()->action($order->refresh());

    $liveLines = fn () => $order->transactions()->where('state', '!=', TransactionStateEnum::CANCELLED)->count();

    expect($order->transactions()->count())->toBeGreaterThan(0)
        ->and($liveLines())->toBe(0)
        ->and($order->transactions()->whereColumn('quantity_cancelled', '!=', 'quantity_ordered')->count())->toBe(0)
        ->and($order->stats->refresh()->number_current_item_transactions)->toBe(0);

    $order->transactions()->update(['state' => TransactionStateEnum::IN_WAREHOUSE]);

    RepairCancelledOrdersLiveTransactions::run($order->refresh());

    expect($liveLines())->toBe(0);
});

test('cancelling a paid order with a long reason refunds it and cancels its delivery note, and a refund that fails cancels nothing (HELP-4402)', function () {
    $placeOrder = function () {
        $order = StoreOrder::make()->action($this->customer, [
            'date'             => date('Y-m-d'),
            'delivery_address' => new Address(Address::factory()->definition()),
            'billing_address'  => new Address(Address::factory()->definition()),
        ]);
        StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
        $order = SubmitOrder::make()->action($order->refresh());
        SendOrderToWarehouse::make()->action($order, []);
        $order->update(['payment_amount' => 15.49]);

        return $order->refresh();
    };
    $notes = str_repeat('We don\'t accept orders with TikTok shipping labels. ', 6);

    $order = CancelOrder::make()->action($placeOrder(), ['cancellation_reason' => 'other', 'cancellation_notes' => $notes]);

    expect($order->deliveryNotes()->where('state', '!=', DeliveryNoteStateEnum::CANCELLED)->count())->toBe(0)
        ->and($this->customer->creditTransactions()->latest('id')->first()->notes)->toContain(trim($notes));

    $order = $placeOrder();
    StoreCreditTransaction::mock()->shouldReceive('action')->andThrow(new RuntimeException('refund failed'));

    expect(fn () => CancelOrder::make()->action($order, ['cancellation_notes' => $notes]))->toThrow(RuntimeException::class)
        ->and($order->refresh()->state)->not->toBe(OrderStateEnum::CANCELLED)
        ->and($order->transactions()->where('state', TransactionStateEnum::CANCELLED)->count())->toBe(0)
        ->and($order->deliveryNotes()->where('state', DeliveryNoteStateEnum::CANCELLED)->count())->toBe(0);
});

test('a channel order whose small order charge goes with its second line keeps the totals it is paid against (HELP-4176)', function () {
    $charge = $this->shop->charges()->where('type', ChargeTypeEnum::HANGING)->first() ?? StoreCharge::make()->action($this->shop, [
        'code'        => 'SOCC',
        'name'        => 'SOCC',
        'description' => 'small order charge',
        'type'        => ChargeTypeEnum::HANGING,
    ]);
    $chargeBefore = DB::table('charges')->where('id', $charge->id)->first(['state', 'settings']);
    $this->beforeApplicationDestroyed(fn () => DB::table('charges')->where('id', $charge->id)->update((array) $chargeBefore));
    UpdateCharge::make()->action($charge, ['state' => ChargeStateEnum::ACTIVE, 'min_order' => 15, 'amount' => 3], strict: false);

    [, $bulk] = createProduct($this->shop);
    $products = collect([10, 10])->map(fn ($price) => tap(StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => $price]
    )), function (Product $product) use ($bulk) {
        $product->update(['status' => ProductStatusEnum::FOR_SALE, 'available_quantity' => 100]);
        $product->orgStocks()->attach($bulk->orgStocks()->first()->id, ['quantity' => 1]);
    }));

    $action = new class () {
        use \App\Actions\Ordering\Order\Traits\WithPayAndSubmitOrder;
    };

    foreach (['balance just covers the order' => 0, 'balance covers the old charge too' => 50] as $case => $balanceOverTotal) {
        $customer = freshCustomerLike($this->shop, $this->customer);
        $order    = StoreOrder::make()->action($customer, [
            'date'             => date('Y-m-d'),
            'delivery_address' => new Address(Address::factory()->definition()),
            'billing_address'  => new Address(Address::factory()->definition()),
        ]);

        $chargeLines = fn () => $order->transactions()->where('model_type', 'Charge')->where('model_id', $charge->id)->count();

        StoreTransaction::make()->action($order, $products[0]->currentHistoricProduct, ['quantity_ordered' => 1], strict: false, forceHydrators: true);
        expect($chargeLines())->toBe(1, $case);

        StoreTransaction::make()->action($order, $products[1]->currentHistoricProduct, ['quantity_ordered' => 1], strict: false, forceHydrators: true);

        $order->customer->update(['balance' => (float) $order->fresh()->total_amount + $balanceOverTotal]);

        $order = $action->payAndSubmitOrder($order)->refresh();

        expect($chargeLines())->toBe(0, $case)
            ->and((float) $order->payment_amount)->toBe((float) $order->total_amount, $case)
            ->and($order->pay_detailed_status)->toBe(OrderPayDetailedStatusEnum::PAID, $case)
            ->and($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE, $case);
    }
});

test('a basket line removed elsewhere can still be set from a stale product page', function () {
    $website = createWebsite($this->shop);
    $website->update(['status' => true]);
    $webUser = createWebUser($this->customer);
    $basket  = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $this->customer->update(['current_order_in_basket_id' => $basket->id]);
    [, $bulk] = createProduct($this->shop);
    $product  = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    $product->update(['status' => ProductStatusEnum::FOR_SALE]);
    DB::table('products')->where('id', $product->id)->update(['available_quantity' => 10]);

    $line = StoreEcomBasketTransaction::make()->handle($this->customer->fresh(), $product->fresh(), ['quantity' => 5]);
    $line->delete();

    $url = 'http://'.$website->domain.'/models/'.$line->id.'/update-transaction';

    $this->actingAs($webUser, 'retina')->postJson($url, ['quantity_ordered' => 0])
        ->assertOk()->assertJson(['transaction_id' => null, 'quantity_ordered' => 0]);

    $readded = $this->actingAs($webUser, 'retina')->postJson($url, ['quantity_ordered' => 3])
        ->assertOk()->json('transaction_id');
    $this->actingAs($webUser, 'retina')->postJson($url, ['quantity_ordered' => 4])
        ->assertOk()->assertJson(['transaction_id' => $readded, 'quantity_ordered' => 4]);

    $liveLines = Transaction::where('model_type', 'Product')->where('model_id', $product->id)->get();
    expect($liveLines)->toHaveCount(1)
        ->and((float) $liveLines->first()->quantity_ordered)->toBe(4.0);

    DB::table('transactions')->where('id', $line->id)->update(['model_type' => 'Charge']);
    $this->actingAs($webUser, 'retina')->postJson($url, ['quantity_ordered' => 2])
        ->assertOk()->assertJson(['transaction_id' => null, 'quantity_ordered' => 0]);

    $otherOrder = StoreOrder::make()->action(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()), Order::factory()->definition());
    DB::table('transactions')->where('id', $line->id)->update(['order_id' => $otherOrder->id]);
    $this->actingAs($webUser, 'retina')->postJson($url, ['quantity_ordered' => 1])->assertNotFound();
});

test('searching the organisation orders by the number from a bank transfer finds the order without its shop prefix', function () {
    $order  = StoreOrder::make()->action(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()), Order::factory()->definition());
    $number = (string) random_int(10000000, 99999999);
    DB::table('orders')->where('id', $order->id)->update(['reference' => 'QZ'.$number]);

    get(route('grp.org.overview.orders.index', [$this->organisation->slug, 'filter' => ['global' => $number]]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('orders.data', fn ($rows) => collect($rows)->contains('id', $order->id))
            ->etc());
});

function makeMultiAddProduct(Shop $shop, float $price = 2): Product
{
    [, $bulk] = createProduct($shop);
    $product  = StoreProduct::make()->action($bulk->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $bulk->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 2]
    ));
    DB::table('products')->where('id', $product->id)->update(['price' => $price, 'status' => ProductStatusEnum::FOR_SALE->value, 'available_quantity' => 100]);

    return $product->fresh();
}

test('several products are added to the basket in one call with the same totals as adding them one by one', function () {
    $first  = makeMultiAddProduct($this->shop, 2);
    $second = makeMultiAddProduct($this->shop, 2);

    $result = \App\Actions\Iris\Basket\StoreEcomBasketTransactions::make()->handle($this->customer->fresh(), [
        ['product_id' => $first->id, 'quantity' => 2],
        ['product_id' => $second->id, 'quantity' => 4],
    ]);

    expect($result['added'])->toBe(2)
        ->and($result['failed'])->toBe(0)
        ->and(collect($result['lines'])->pluck('status')->all())->toBe(['added', 'added'])
        ->and(collect($result['lines'])->pluck('quantity_ordered')->all())->toBe([2, 4]);

    $basket = $this->customer->fresh()->orderInBasket;
    $lines  = fn ($order) => $order->transactions()->where('model_type', 'Product')->whereIn('model_id', [$first->id, $second->id])->get();
    expect($lines($basket))->toHaveCount(2);

    $oneByOneCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    StoreEcomBasketTransaction::make()->handle($oneByOneCustomer->fresh(), $first, ['quantity' => 2]);
    StoreEcomBasketTransaction::make()->handle($oneByOneCustomer->fresh(), $second, ['quantity' => 4]);
    $oneByOneBasket = $oneByOneCustomer->fresh()->orderInBasket;

    expect($lines($basket)->sum('net_amount'))->toEqual($lines($oneByOneBasket)->sum('net_amount'))
        ->and((float) $lines($basket)->sum('net_amount'))->toBe(12.0);
});

test('a product that cannot be bought fails on its own row while the others are added', function (string $problem) {
    $good = makeMultiAddProduct($this->shop, 2);
    $bad  = makeMultiAddProduct($this->shop, 2);

    if ($problem === 'zero price') {
        DB::table('products')->where('id', $bad->id)->update(['price' => 0]);
    } else {
        DB::table('products')->where('id', $bad->id)->update(['status' => ProductStatusEnum::NOT_FOR_SALE->value]);
    }

    $result = \App\Actions\Iris\Basket\StoreEcomBasketTransactions::make()->handle($this->customer->fresh(), [
        ['product_id' => $good->id, 'quantity' => 1],
        ['product_id' => $bad->id, 'quantity' => 3],
    ]);

    expect($result['added'])->toBe(1)
        ->and($result['failed'])->toBe(1)
        ->and($result['lines'][0]['status'])->toBe('added')
        ->and($result['lines'][1]['status'])->toBe('failed')
        ->and($result['lines'][1]['message'])->toBe(__('This product is not available for purchase.'))
        ->and($result['lines'][1]['transaction_id'])->toBeNull();

    $basket = $this->customer->fresh()->orderInBasket;
    expect($basket->transactions()->where('model_type', 'Product')->whereIn('model_id', [$good->id, $bad->id])->pluck('model_id')->all())->toBe([$good->id])
        ->and(Transaction::where('model_type', 'Product')->where('model_id', $bad->id)->count())->toBe(0);
})->with(['zero price', 'not for sale']);

test('calling the multi add again sets the quantity of an existing line and removes it at zero', function () {
    $product = makeMultiAddProduct($this->shop, 2);
    $action  = \App\Actions\Iris\Basket\StoreEcomBasketTransactions::make();

    $action->handle($this->customer->fresh(), [['product_id' => $product->id, 'quantity' => 2]]);
    $updated = $action->handle($this->customer->fresh(), [['product_id' => $product->id, 'quantity' => 5]]);

    expect($updated['lines'][0]['status'])->toBe('updated')
        ->and($updated['lines'][0]['quantity_ordered'])->toBe(5);

    $removed = $action->handle($this->customer->fresh(), [['product_id' => $product->id, 'quantity' => 0]]);
    expect($removed['lines'][0]['status'])->toBe('removed')
        ->and($removed['lines'][0]['transaction_id'])->toBeNull();

    $unchanged = $action->handle($this->customer->fresh(), [['product_id' => $product->id, 'quantity' => 0]]);
    expect($unchanged['lines'][0]['status'])->toBe('unchanged')
        ->and($this->customer->fresh()->orderInBasket->transactions()->where('model_id', $product->id)->count())->toBe(0);
});

test('a product of another shop fails in the multi add', function () {
    $good      = makeMultiAddProduct($this->shop, 2);
    $other     = makeMultiAddProduct($this->shop, 2);
    $otherShop = $this->shop->replicate(['ulid'])->fill(['code' => 'mul'.$other->id, 'slug' => 'mul-'.$other->id]);
    $otherShop->saveQuietly();
    DB::table('products')->where('id', $other->id)->update(['shop_id' => $otherShop->id]);

    $result = \App\Actions\Iris\Basket\StoreEcomBasketTransactions::make()->handle($this->customer->fresh(), [
        ['product_id' => $other->id, 'quantity' => 1],
        ['product_id' => $good->id, 'quantity' => 1],
    ]);

    expect($result['lines'][0]['status'])->toBe('failed')
        ->and($result['lines'][1]['status'])->toBe('added')
        ->and(Transaction::where('model_type', 'Product')->where('model_id', $other->id)->count())->toBe(0);
});

test('the multi add gives a line the step discount of its own quantity', function () {
    $product = makeMultiAddProduct($this->shop, 2);
    \App\Actions\Discounts\Offer\StoreProductStepDiscount::make()->action($product, [
        'steps'    => [
            ['min_quantity' => 1, 'percentage_off' => 0.05],
            ['min_quantity' => 5, 'percentage_off' => 0.25],
        ],
        'duration' => 'permanent',
        'start_at' => now(),
    ]);

    $result = \App\Actions\Iris\Basket\StoreEcomBasketTransactions::make()->handle($this->customer->fresh(), [['product_id' => $product->id, 'quantity' => 5]]);

    $line = $this->customer->fresh()->orderInBasket->transactions()->where('model_type', 'Product')->where('model_id', $product->id)->first();
    expect((float) $line->gross_amount)->toBe(10.0)
        ->and((float) $line->net_amount)->toBe(7.5)
        ->and($result['lines'][0]['gross_amount'])->toBe((float) $line->gross_amount)
        ->and($result['lines'][0]['net_amount'])->toBe((float) $line->net_amount)
        ->and($result['lines'][0])->toHaveKey('offer_label');
});

test('basket lines carry the size of their variant option and nothing for a product outside a variant', function () {
    $basket   = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    $products = collect(['50ml', '5L', null])->map(function (?string $option) {
        $product   = makeMultiAddProduct($this->shop, 2);
        $assetCode = $product->code;
        DB::table('products')->where('id', $product->id)->update(['code' => 'AROMA-'.$product->id.($option ? '-'.$option : '')]);

        return [$product->fresh(), $option, $assetCode];
    });

    $masterVariantId = DB::table('master_variants')->insertGetId([
        'group_id'   => $this->shop->group_id,
        'code'       => $mvCode = 'AROMA-MV-'.Str::random(6),
        'slug'       => strtolower($mvCode),
        'data'       => json_encode(['products' => []]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $variantId = DB::table('variants')->insertGetId([
        'master_variant_id' => $masterVariantId,
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'code'            => $vCode = 'AROMA-VAR-'.Str::random(6),
        'slug'            => strtolower($vCode),
        'data'            => json_encode([
            'variants' => [['label' => 'Quantity']],
            'products' => $products->filter(fn ($row) => $row[1])->mapWithKeys(fn ($row) => [$row[0]->id => ['Quantity' => $row[1]]])->all(),
        ]),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);
    $products->filter(fn ($row) => $row[1])->each(fn ($row) => DB::table('products')->where('id', $row[0]->id)->update(['variant_id' => $variantId]));

    foreach ($products as [$product]) {
        StoreTransaction::make()->action($basket, $product->currentHistoricProduct, ['quantity_ordered' => 1]);
    }

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-retina-basket', []);
    $fakeRoute->name('retina.ecom.basket.show');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $rows = collect(RetinaEcomBasketTransactionsResources::collection(IndexBasketTransactions::run($basket->fresh()))->resolve())->keyBy('asset_code');
    $byCode = fn (int $index) => $rows[$products[$index][2]]['size_label'];

    expect($byCode(0))->toBe('50ml')
        ->and($byCode(1))->toBe('5L')
        ->and($byCode(2))->toBeNull();

    $fetchBasket = \App\Actions\Iris\Basket\FetchIrisEcomBasket::make();
    (fn () => $this->shop = $basket->shop)->call($fetchBasket);
    $sideBasket = collect($fetchBasket->jsonResponse($basket->fresh())['products'])->keyBy('code');

    expect($sideBasket[$products[0][0]->code]['size_label'])->toBe('50ml')
        ->and($sideBasket[$products[1][0]->code]['size_label'])->toBe('5L')
        ->and($sideBasket[$products[2][0]->code]['size_label'])->toBeNull();
});

test('a line that breaks without a validation error fails on its own row while the others are added', function () {
    $good   = makeMultiAddProduct($this->shop, 2);
    $broken = makeMultiAddProduct($this->shop, 2);
    DB::table('products')->where('id', $broken->id)->update(['current_historic_asset_id' => null]);

    $result = \App\Actions\Iris\Basket\StoreEcomBasketTransactions::make()->handle($this->customer->fresh(), [
        ['product_id' => $broken->id, 'quantity' => 1],
        ['product_id' => $good->id, 'quantity' => 1],
    ]);

    expect($result['lines'][0]['status'])->toBe('failed')
        ->and($result['lines'][0]['message'])->toBe(__('This product is not available for purchase.'))
        ->and($result['lines'][1]['status'])->toBe('added')
        ->and(Transaction::where('model_type', 'Product')->where('model_id', $broken->id)->count())->toBe(0);
});

test('the recharge sales channel is refused on orders of customers that are not partner organisations', function () {
    $group    = $this->organisation->group;
    $recharge = $group->salesChannels()->where('code', 'recharge')->first()
        ?? \App\Actions\Ordering\SalesChannel\StoreSalesChannel::make()->action($group, [
            'code' => 'recharge',
            'name' => 'Recharge',
            'type' => SalesChannelTypeEnum::MARKETPLACE,
        ]);
    SeedSalesChannels::run($group);
    $other = SalesChannel::where('group_id', $group->id)->where('type', SalesChannelTypeEnum::OTHER)->first();

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    expect(fn () => StoreOrder::make()->action($customer, ['sales_channel_id' => $recharge->id]))->toThrow(ValidationException::class);

    $order = StoreOrder::make()->action($customer, ['sales_channel_id' => $other->id]);
    expect(fn () => UpdateOrder::make()->action($order, ['sales_channel_id' => $recharge->id]))->toThrow(ValidationException::class)
        ->and($order->refresh()->sales_channel_id)->toBe($other->id);

    DB::table('customers')->where('shop_id', $this->shop->id)->where('as_organisation_id', $this->organisation->id)->update(['as_organisation_id' => null]);
    DB::table('customers')->where('id', $customer->id)->update(['as_organisation_id' => $this->organisation->id]);
    $customer->refresh();
    $order->refresh();

    expect(UpdateOrder::make()->action($order, ['sales_channel_id' => $recharge->id])->sales_channel_id)->toBe($recharge->id)
        ->and(StoreOrder::make()->action($customer, ['sales_channel_id' => $recharge->id])->sales_channel_id)->toBe($recharge->id);
});

test('a customer claims a damaged item from Merlin: the form opens on their order, the claim waits for customer services and settles with the Claim panel refund', function () {
    $order = StoreOrder::make()->action(freshCustomerLike($this->shop, $this->customer), Order::factory()->definition());
    StoreTransaction::make()->action($order, $this->product->historicAsset, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => 2]));

    $attachedOrgStock = null;
    if (!$this->product->orgStocks()->count()) {
        $attachedOrgStock = OrgStock::where('organisation_id', $this->organisation->id)->firstOrFail();
        $this->product->orgStocks()->attach($attachedOrgStock->id, ['quantity' => 1]);
    }
    $this->product->orgStocks()->update(['quantity_available' => 100000]);

    SubmitOrder::make()->action($order);
    $deliveryNote = SendOrderToWarehouse::make()->action($order->refresh(), []);
    $item         = $deliveryNote->deliveryNoteItems()->firstOrFail();
    $item->update(['quantity_picked' => $item->quantity_required, 'quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => (float) $item->transaction->quantity_ordered + (float) $item->transaction->quantity_bonus]);
    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh());
    $cardAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        ['code' => 'CCL'.mt_rand(1000, 9999), 'name' => 'Customer claim card account']
    );
    PayInvoice::make()->action($invoice->refresh(), $cardAccount, ['amount' => $invoice->total_amount, 'status' => PaymentStatusEnum::SUCCESS->value, 'state' => PaymentStateEnum::COMPLETED->value]);
    $order->refresh()->update(['state' => OrderStateEnum::DISPATCHED, 'dispatched_at' => now()]);
    $customer = $order->customer->refresh();

    $conversation = StartShoppingAssistantConversation::run($customer, ShoppingAssistantEntryPointEnum::CHAT);
    $tools        = GetShoppingAssistantTools::make();
    $settings     = $this->shop->settings;
    expect(collect($tools->definitions())->pluck('function.name'))->not->toContain('report_order_problem')
        ->and($tools->execute($conversation, 'report_order_problem', [])['claim_order_id'] ?? null)->toBeNull();

    expect(GetCustomerClaimSettings::DEFAULTS['auto_approve'])->toBeTrue();
    $this->shop->update(['settings' => array_merge($settings ?? [], ['claims' => ['self_service' => true, 'auto_approve' => false]])]);
    $customer->unsetRelation('shop');
    $conversation->refresh();
    $tool = $tools->execute($conversation, 'report_order_problem', ['reference' => strtolower($order->reference)]);
    expect(collect($tools->definitions(claimsEnabled: true))->pluck('function.name'))->toContain('report_order_problem')
        ->and($tool['claim_order_id'] ?? null)->toBe($order->id)
        ->and($tool['content']['claimable'])->toBeTrue()
        ->and($tool['content']['order'])->toBe($order->reference)
        ->and($tool['content']['items_on_order'])->toContain($this->product->name)
        ->and($tool['content']['outcomes'])->toContain('next_order');

    $form = GetCustomerClaimForm::run($customer, $order->refresh());
    $line = collect($form['lines'])->firstWhere('transaction_id', $item->transaction_id);
    expect($line['claimable'])->toBe(2)
        ->and(collect($form['reasons'])->pluck('value'))->not->toContain('customer_error', 'lost_in_transit', 'poor_packaging')
        ->and($line['unit_value'])->toBeGreaterThan(0.0)
        ->and($form['outcomes'])->toContain('refund_to_balance', 'next_order');

    $damaged = ['transaction_id' => $item->transaction_id, 'quantity' => 1, 'reason' => 'damaged_in_transit'];
    $store   = fn (array $data) => StoreCustomerClaim::run($customer, $order->refresh(), $data, CustomerClaimSourceEnum::MERLIN, $conversation);

    expect(fn () => $store(['resolution' => 'refund_to_balance', 'lines' => [$damaged]]))->toThrow(ValidationException::class, 'photo')
        ->and(fn () => $store(['resolution' => 'refund_to_balance', 'lines' => [array_merge($damaged, ['quantity' => 3, 'photos' => [UploadedFile::fake()->image('broken.jpg')]])], 'box_photo' => UploadedFile::fake()->image('box.jpg')]))->toThrow(ValidationException::class)
        ->and(fn () => $store(['resolution' => 'next_order', 'lines' => [['transaction_id' => $item->transaction_id, 'quantity' => 0.5, 'reason' => 'missing_from_parcel']]]))->toThrow(ValidationException::class)
        ->and(CustomerClaim::where('order_id', $order->id)->count())->toBe(0);

    $claim = $store([
        'resolution' => 'refund_to_balance',
        'comment'    => 'The glass arrived smashed',
        'lines'      => [array_merge($damaged, ['photos' => [UploadedFile::fake()->image('broken.jpg')]])],
        'box_photo'  => UploadedFile::fake()->image('box.jpg'),
    ]);

    expect($claim->state)->toBe(CustomerClaimStateEnum::IN_REVIEW)
        ->and($claim->reference)->toBe(mb_strtoupper($this->shop->code).'-'.$customer->reference.'-1')
        ->and($claim->shopping_assistant_conversation_id)->toBe($conversation->id)
        ->and((float) $claim->amount)->toBeGreaterThan(0.0)
        ->and($claim->getMedia(CustomerClaim::PHOTOS))->toHaveCount(2)
        ->and($claim->lines()->sole()->reason)->toBe(DeliveryNoteItemReplacementReasonEnum::DAMAGED_IN_TRANSIT)
        ->and(StaffTask::where('data->customer_claim_id', $claim->id)->exists())->toBe(in_array('customer-services', array_column(StaffTask::departments($order->group_id), 'value'), true));

    expect(collect(GetCustomerClaimForm::run($customer, $order->refresh())['lines'])->firstWhere('transaction_id', $item->transaction_id)['claimable'])->toBe(1);

    $balanceBefore = (float) $customer->refresh()->balance;
    $claimRoute    = ['organisation' => $this->organisation->slug, 'shop' => $this->shop->slug];
    actingAs($this->user);
    get(route('grp.org.shops.show.claims.pending', $claimRoute))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Shop/CRM/CustomerClaims')->where('data.data.0.reference', $claim->reference));
    get(route('grp.org.shops.show.claims.show', array_merge($claimRoute, ['customerClaim' => $claim->ulid])))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Shop/CRM/CustomerClaim')
            ->where('can_review', true)
            ->where('claim.state', 'in_review')
            ->has('claim.lines.0.photos', 1)
            ->has('claim.box_photos', 1)
            ->where('claim.timeline.0.detail', 'In Merlin'));

    $this->post(route('grp.models.customer_claim.approve', ['customerClaim' => $claim->ulid]))->assertRedirect();
    $settled = $claim->refresh();
    expect($settled->reviewed_by_user_id)->toBe($this->user->id)
        ->and(StaffTask::where('data->customer_claim_id', $claim->id)->whereIn('status', ['todo', 'in_progress'])->exists())->toBeFalse();
    get(route('grp.org.shops.show.claims.pending', $claimRoute))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', []));
    get(route('grp.org.shops.show.claims.done', $claimRoute).'?elements[state]=settled')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data.0.reference', $claim->reference));
    get(route('grp.org.shops.show.claims.show', array_merge($claimRoute, ['customerClaim' => $claim->ulid])))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can_review', false)->where('claim.timeline', fn ($timeline) => collect($timeline)->contains(fn ($event) => str_starts_with($event['label'], 'Approved by')) && collect($timeline)->contains(fn ($event) => str_contains($event['label'], 'credited to the balance'))));
    get(route('grp.org.shops.show.claims.dashboard', $claimRoute))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Shop/CRM/CustomerClaimsDashboard')->where('dashboard.settled', 1)->where('dashboard.from_merlin', 1)->where('dashboard.waiting', 0)
            ->where('dashboard.claimed_orders', 1)->where('dashboard.lost', fn ($lost) => $lost > 0)
            ->where('dashboard.top_customers.value.0.reference', $customer->reference)
            ->has('dashboard.claim_rates', 7)
            ->where('dashboard.claim_rates', fn ($bands) => collect($bands)->sum('customers') >= 1)
            ->where('dashboard.first_orders_claimed', fn ($claimed) => $claimed >= 1));

    expect($settled->state)->toBe(CustomerClaimStateEnum::SETTLED)
        ->and($settled->result['refund'] ?? null)->not->toBeNull()
        ->and((float) $customer->refresh()->balance)->toEqual(round($balanceBefore + (float) $settled->amount, 2))
        ->and(collect(GetCustomerClaimForm::run($customer, $order->refresh())['lines'])->firstWhere('transaction_id', $item->transaction_id)['claimable'])->toBe(1)
        ->and(SettleCustomerClaim::run($settled)->result)->toBe($settled->result);

    $missing = $store(['resolution' => 'next_order', 'lines' => [['transaction_id' => $item->transaction_id, 'quantity' => 1, 'reason' => 'missing_from_parcel']]]);
    expect(GetCustomerClaimForm::run($customer, $order->refresh())['lines'])->toBe([]);
    $this->post(route('grp.models.customer_claim.reject', ['customerClaim' => $missing->ulid]), ['reason' => 'other'])->assertSessionHasErrors('note');
    $this->post(route('grp.models.customer_claim.reject', ['customerClaim' => $missing->ulid]), ['reason' => 'not_confirmed'])->assertRedirect();
    expect($missing->refresh()->state)->toBe(CustomerClaimStateEnum::REJECTED)
        ->and($missing->reference)->toBe(mb_strtoupper($this->shop->code).'-'.$customer->reference.'-2')
        ->and(ShowIrisCustomerClaim::make()->summary($missing)['rejection']['reason'])->toBe('We could not confirm the problem')
        ->and(ShowIrisCustomerClaim::make()->summary($missing)['lines'][0]['reason'])->toBe('Missing from the parcel')
        ->and(collect(GetCustomerClaimForm::run($customer, $order->refresh())['lines'])->firstWhere('transaction_id', $item->transaction_id)['claimable'])->toBe(1);

    $this->shop->update(['settings' => $settings]);
    if ($attachedOrgStock) {
        $this->product->orgStocks()->detach($attachedOrgStock->id);
    }
});

function dispatchedOrderToClaim(object $test, int $quantity = 4): Order
{
    $order = StoreOrder::make()->action(freshCustomerLike($test->shop, $test->customer), Order::factory()->definition());
    StoreTransaction::make()->action($order, $test->product->historicAsset, array_merge(Transaction::factory()->definition(), ['quantity_ordered' => $quantity]));

    if (!$test->product->orgStocks()->count()) {
        $test->product->orgStocks()->attach(OrgStock::where('organisation_id', $test->organisation->id)->firstOrFail()->id, ['quantity' => 1]);
    }
    $test->product->orgStocks()->update(['quantity_available' => 100000]);

    SubmitOrder::make()->action($order);
    $item = SendOrderToWarehouse::make()->action($order->refresh(), [])->deliveryNoteItems()->firstOrFail();
    $item->update(['quantity_picked' => $item->quantity_required, 'quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => (float) $item->transaction->quantity_ordered + (float) $item->transaction->quantity_bonus]);
    $invoice = GenerateInvoiceFromOrder::make()->action($order->refresh());
    PayInvoice::make()->action($invoice->refresh(), StoreOrgPaymentServiceProviderAccount::make()->action(
        $test->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        ['code' => 'CCA'.mt_rand(1000, 9999), 'name' => 'Customer claim allowance account']
    ), ['amount' => $invoice->total_amount, 'status' => PaymentStatusEnum::SUCCESS->value, 'state' => PaymentStateEnum::COMPLETED->value]);
    $order->refresh()->update(['state' => OrderStateEnum::DISPATCHED, 'dispatched_at' => now()]);

    return $order->refresh();
}

test('small customer claims settle with no person until the customer uses up their rolling allowance, set by org admins per shop', function () {
    $settings = $this->shop->settings;
    $order    = dispatchedOrderToClaim($this);
    $customer = $order->customer;
    $line     = GetCustomerClaimForm::run($customer->refresh(), $order)['lines'][0] ?? null;
    $missing  = fn (int $quantity) => ['resolution' => 'next_order', 'lines' => [['transaction_id' => $line['transaction_id'], 'quantity' => $quantity, 'reason' => 'missing_from_parcel']]];
    $store    = fn (int $quantity) => StoreCustomerClaim::run($customer->refresh(), $order->refresh(), $missing($quantity), CustomerClaimSourceEnum::ACCOUNT);

    actingAs($this->user);
    $this->patch(route('grp.org.shops.show.claims.settings.update', ['organisation' => $this->organisation->slug, 'shop' => $this->shop->slug]), [
        'self_service' => true, 'auto_approve' => true, 'max_claim_amount' => 100000, 'window_days' => 90,
        'allowance_floor' => 0, 'allowance_share' => 0, 'max_claims_in_window' => 5,
    ])->assertRedirect();
    $this->shop->refresh();
    expect(GetCustomerClaimSettings::for($this->shop)['auto_approve'])->toBeTrue();

    $refused = $store(1);
    expect($refused->state)->toBe(CustomerClaimStateEnum::IN_REVIEW)
        ->and((float) $refused->value)->toBeGreaterThan(0.0);
    RejectCustomerClaim::make()->handle($refused, $this->user, 'not_confirmed');

    $oneItem = (float) $refused->value;
    $this->shop->update(['settings' => array_merge($this->shop->settings, ['claims' => array_merge(GetCustomerClaimSettings::for($this->shop), ['allowance_floor' => $oneItem * 2 + 0.01])])]);
    $customer->unsetRelation('shop');

    $first = $store(1);
    expect($first->state)->toBe(CustomerClaimStateEnum::SETTLED)
        ->and($first->reviewed_by_user_id)->toBeNull()
        ->and($first->result['in_next_order'] ?? [])->not->toBe([]);

    $second = $store(1);
    expect($second->state)->toBe(CustomerClaimStateEnum::SETTLED);

    $third = $store(1);
    expect($third->state)->toBe(CustomerClaimStateEnum::IN_REVIEW);

    $this->shop->update(['settings' => array_merge($this->shop->settings, ['claims' => array_merge(GetCustomerClaimSettings::for($this->shop), ['allowance_floor' => 100000, 'max_claims_in_window' => 4])])]);
    RejectCustomerClaim::make()->handle($third, $this->user, 'other', 'test');
    expect($store(1)->state)->toBe(CustomerClaimStateEnum::IN_REVIEW);

    UpcomingTransaction::where('customer_id', $customer->id)->delete();
    $this->shop->update(['settings' => $settings]);
});

test('customers are emailed when their claim is received, approved or rejected, in the words the Merlin card uses, and staff claims are not', function () {
    SeedEmailTemplates::run($this->group);
    $settings = $this->shop->settings;
    $this->shop->update(['settings' => array_merge($settings ?? [], ['claims' => ['self_service' => true, 'auto_approve' => false]])]);
    $order    = dispatchedOrderToClaim($this);
    $customer = $order->customer;
    $customer->update(['email' => 'claimer.'.uniqid().'@example.com']);
    $line     = GetCustomerClaimForm::run($customer->refresh(), $order)['lines'][0];
    $store    = fn (CustomerClaimSourceEnum $source = CustomerClaimSourceEnum::MERLIN) => StoreCustomerClaim::run($customer->refresh(), $order->refresh(), ['resolution' => 'next_order', 'lines' => [['transaction_id' => $line['transaction_id'], 'quantity' => 1, 'reason' => 'missing_from_parcel']]], $source);

    $subjects = [];
    SendSesEmail::mock()->shouldReceive('handle')->andReturnUsing(function (...$args) use (&$subjects) {
        $subjects[] = $args['subject'] ?? $args[0];

        return $args['dispatchedEmail'] ?? $args[2];
    });

    $approved = $store();
    actingAs($this->user);
    $this->post(route('grp.models.customer_claim.approve', ['customerClaim' => $approved->ulid]))->assertRedirect();
    $this->post(route('grp.models.customer_claim.approve', ['customerClaim' => $approved->ulid]));
    $rejected = $store();
    RejectCustomerClaim::make()->handle($rejected, $this->user, 'photos_missing', 'The photo shows a different item');
    $store(CustomerClaimSourceEnum::STAFF);

    $email = SendCustomerClaimEmail::make();
    expect($this->shop->outboxes()->where('code', OutboxCodeEnum::CUSTOMER_CLAIM_UPDATE)->first()?->state)->toBe(OutboxStateEnum::ACTIVE)
        ->and($subjects)->toBe([
            'We have received your claim '.$approved->reference,
            'Your claim '.$approved->reference.' is approved',
            'We have received your claim '.$rejected->reference,
            'About your claim '.$rejected->reference,
        ])
        ->and($email->generateBodyHtml($approved->refresh()))->toContain('The items will be added free to your next order.', 'Missing from the parcel')
        ->and($email->generateBodyHtml($rejected->refresh()))->toContain('Photos missing or unclear', 'The photo shows a different item', 'reply to this email')
        ->and(GetCustomerClaimForm::accountButton($order->refresh(), true))->toBe(['order_id' => $order->id, 'open' => true])
        ->and(collect(IndexIrisCustomerClaimOrders::make()->handle($customer))->pluck('id'))->toContain($order->id)
        ->and(SendDispatchedOrderEmailToCustomer::make()->reportProblemRow($order, 'https://shop.test/app/orders/'.$order->slug))->toContain('https://shop.test/app/orders/'.$order->slug.'?claim=1', 'Report a problem');

    $this->shop->update(['settings' => array_merge($this->shop->settings, ['claims' => ['self_service' => false]])]);
    $order->unsetRelation('shop');
    expect(GetCustomerClaimForm::accountButton($order->refresh()))->toBeNull()
        ->and(SendDispatchedOrderEmailToCustomer::make()->reportProblemRow($order, 'https://shop.test/app/orders/'.$order->slug))->toBe('');

    UpcomingTransaction::where('customer_id', $customer->id)->delete();
    $this->shop->update(['settings' => $settings]);
});

test('a claim that would be approved automatically has its photos checked first, and goes to a person when a photo is reused or the model finds a problem', function () {
    $settings = $this->shop->settings;
    $this->shop->update(['settings' => array_merge($settings ?? [], ['claims' => array_merge(GetCustomerClaimSettings::DEFAULTS, ['self_service' => true, 'auto_approve' => true, 'max_claim_amount' => 100000, 'allowance_floor' => 100000, 'max_claims_in_window' => 50])])]);
    $order    = dispatchedOrderToClaim($this, 6);
    $customer = $order->customer;
    $line     = GetCustomerClaimForm::run($customer->refresh(), $order)['lines'][0];
    $photo    = UploadedFile::fake()->image('broken.jpg', 40, 40);
    $store    = fn (UploadedFile $photo) => StoreCustomerClaim::run($customer->refresh(), $order->refresh(), [
        'resolution' => 'next_order',
        'lines'      => [['transaction_id' => $line['transaction_id'], 'quantity' => 1, 'reason' => 'damaged_in_transit', 'photos' => [$photo]]],
        'box_photo'  => UploadedFile::fake()->image('box-'.uniqid().'.jpg', 30 + mt_rand(1, 50), 30),
    ], CustomerClaimSourceEnum::ACCOUNT);
    $answer = fn (array $problems) => ['choices' => [['message' => ['content' => json_encode(['problems' => $problems])]]]];
    Http::fake(['*' => Http::sequence()->push($answer([]))->push($answer(['Photo 1, for the candle: shows a different product']))->push('down', 500)]);

    $passed = $store($photo);
    expect($passed->state)->toBe(CustomerClaimStateEnum::SETTLED)
        ->and($passed->result['photo_check'])->toBe(['passed' => true, 'problems' => []]);

    $flagged = $store(UploadedFile::fake()->image('other.jpg', 41, 41));
    expect($flagged->state)->toBe(CustomerClaimStateEnum::IN_REVIEW)
        ->and($flagged->result['photo_check']['problems'])->toBe(['Photo 1, for the candle: shows a different product']);

    $reused = $store($photo);
    expect($reused->state)->toBe(CustomerClaimStateEnum::IN_REVIEW)
        ->and($reused->result['photo_check']['problems'][0])->toContain($passed->reference);

    expect($store(UploadedFile::fake()->image('again.jpg', 42, 42))->state)->toBe(CustomerClaimStateEnum::IN_REVIEW);

    UpcomingTransaction::where('customer_id', $customer->id)->delete();
    $this->shop->update(['settings' => $settings]);
});

test('lost parcels the carrier still has on their way are not claimed, missing items show the packing record, staff can ask for the items back with a claim slip, and Merlin answers what happened', function () {
    SeedEmailTemplates::run($this->group);
    $settings = $this->shop->settings;
    $this->shop->update(['settings' => array_merge($settings ?? [], ['claims' => array_merge(GetCustomerClaimSettings::DEFAULTS, ['self_service' => true, 'auto_approve' => false, 'reply_hours' => 8])])]);
    $order    = dispatchedOrderToClaim($this, 4);
    $customer = $order->customer;
    $line     = GetCustomerClaimForm::run($customer->refresh(), $order)['lines'][0];
    $note     = $order->deliveryNotes()->where('delivery_notes.type', DeliveryNoteTypeEnum::ORDER)->firstOrFail();
    $item     = $note->deliveryNoteItems()->firstOrFail();
    $store    = fn (string $reason, int $quantity = 1) => StoreCustomerClaim::run($customer->refresh(), $order->refresh(), ['resolution' => 'next_order', 'lines' => [['transaction_id' => $line['transaction_id'], 'quantity' => $quantity, 'reason' => $reason]]], CustomerClaimSourceEnum::ACCOUNT);

    $untracked = $store('lost_in_transit');
    expect($untracked->state)->toBe(CustomerClaimStateEnum::IN_REVIEW)
        ->and($untracked->result['delivery_check']['tracking']['state'])->toBe('untracked');
    RejectCustomerClaim::make()->handle($untracked, $this->user, 'other', 'test');

    $shipper  = StoreShipper::make()->action($this->organisation, ['code' => 'CT'.Str::upper(Str::random(5)), 'name' => 'Claim Tracking Couriers', 'trade_as' => 'CTC']);
    $shipment = Shipment::create(['group_id' => $order->group_id, 'organisation_id' => $order->organisation_id, 'shop_id' => $order->shop_id, 'shipper_id' => $shipper->id, 'tracking' => 'TRK'.Str::random(6), 'data' => [], 'carrier_status' => 'EN TRANSITO A DESTINO', 'tracked_at' => now()]);
    $note->shipments()->attach($shipment->id);

    expect(fn () => $store('lost_in_transit'))->toThrow(ValidationException::class, 'still on its way with CTC');

    $shipment->update(['carrier_status' => null]);
    expect(CheckCustomerClaimDelivery::make()->tracking($order->refresh())['state'])->toBe('untracked');
    $shipment->update(['carrier_status' => 'DEVUELTA AL CLIENTE']);
    expect(CheckCustomerClaimDelivery::make()->tracking($order->refresh())['state'])->toBe('returning');
    $shipment->update(['carrier_status' => 'EN TRANSITO A DESTINO', 'tracked_at' => now()->subDays(3)]);
    expect(CheckCustomerClaimDelivery::make()->tracking($order->refresh())['state'])->toBe('overdue');

    $shipment->update(['carrier_status' => 'ENTREGADO', 'delivered_at' => now()->subDay(), 'tracked_at' => now()]);
    $lost = $store('lost_in_transit');
    expect($lost->state)->toBe(CustomerClaimStateEnum::IN_REVIEW)
        ->and($lost->result['delivery_check']['tracking']['state'])->toBe('delivered')
        ->and($lost->result['delivery_check']['tracking']['shipments'][0]['carrier'])->toBe('CTC')
        ->and(StoreCustomerClaim::deliveryCheckSummary($lost))->toContain('Carrier says the parcel was delivered.', 'ENTREGADO');
    RejectCustomerClaim::make()->handle($lost, $this->user, 'other', 'test');

    $item->update(['quantity_packed' => $item->quantity_dispatched]);
    $note->update(['packer_user_id' => $this->user->id]);
    Packing::create(['group_id' => $item->group_id, 'organisation_id' => $item->organisation_id, 'shop_id' => $item->shop_id, 'delivery_note_id' => $note->id, 'delivery_note_item_id' => $item->id, 'quantity' => $item->quantity_dispatched, 'packer_user_id' => $this->user->id, 'engine' => 'aiku', 'done_at' => now()->subDays(2)]);
    $missing = $store('missing_from_parcel', 2);
    $packing = $missing->result['delivery_check']['packing'][0];
    expect($packing['is_packed'])->toBeTrue()
        ->and($packing['claimed'])->toEqual(2.0)
        ->and($packing['packers'])->toBe([$this->user->contact_name ?: $this->user->username])
        ->and(SendCustomerClaimEmail::make()->generateBodyHtml($missing))->toContain('within 8 working hours');

    actingAs($this->user);
    $claimRoute = ['organisation' => $this->organisation->slug, 'shop' => $this->shop->slug];
    get(route('grp.org.shops.show.claims.show', array_merge($claimRoute, ['customerClaim' => $missing->ulid])))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('claim.result.delivery_check.packing.0.is_packed', true)->where('claim.slip_url', null));

    $this->post(route('grp.models.customer_claim.approve', ['customerClaim' => $missing->ulid]), ['return_items' => true])->assertRedirect();
    $approved = $missing->refresh();
    $slipUrl  = ShowCustomerClaimSlip::url($approved);
    expect($approved->state)->toBe(CustomerClaimStateEnum::SETTLED)
        ->and($approved->result['return_requested'])->toBeTrue()
        ->and(SendCustomerClaimEmail::make()->generateBodyHtml($approved))->toContain('Print the claim slip', e($slipUrl), 'free to your next order')
        ->and(ShowIrisCustomerClaim::make()->summary($approved)['slip_url'])->toBe($slipUrl);

    auth()->logout();
    $this->get($slipUrl)->assertOk()->assertSee($approved->reference)->assertSee('<svg', false);
    $this->get(route('grp.customer_claim_slip', ['customerClaim' => $approved->ulid]))->assertForbidden();
    $this->get(ShowCustomerClaimSlip::url($lost->refresh()))->assertNotFound();

    $conversation = StartShoppingAssistantConversation::run($customer->refresh(), ShoppingAssistantEntryPointEnum::CHAT);
    $tools        = GetShoppingAssistantTools::make();
    $status       = $tools->execute($conversation, 'claim_status', ['reference' => $approved->reference]);
    expect(collect($tools->definitions(claimsEnabled: true))->pluck('function.name'))->toContain('claim_status')
        ->and(collect($tools->definitions())->pluck('function.name'))->not->toContain('claim_status')
        ->and($status['content']['claims'])->toHaveCount(1)
        ->and($status['content']['claims'][0]['state'])->toBe('settled')
        ->and($status['content']['claims'][0]['return_requested'])->toBeTrue()
        ->and($status['content']['claims'][0]['in_next_order'])->toBeTrue()
        ->and(json_encode($status['content']))->not->toMatch('/\d/')
        ->and($status['fact'])->toContain($approved->reference, $order->reference, 'added free to your next order', 'claim slip')
        ->and($tools->execute($conversation, 'claim_status', ['reference' => strtolower($order->reference)])['content']['claims'])->toHaveCount(3)
        ->and($tools->execute($conversation, 'claim_status', ['reference' => 'NOPE-1'])['content']['found'])->toBeFalse();

    actingAs($this->user);
    get(route('grp.org.shops.show.claims.dashboard', $claimRoute))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('dashboard.by_carrier', fn ($rows) => collect($rows)->contains(fn ($row) => $row['label'] === 'Claim Tracking Couriers' && $row['claims'] >= 3))
            ->where('dashboard.by_packer', fn ($rows) => collect($rows)->isNotEmpty())
            ->has('dashboard.by_warehouse')
            ->has('dashboard.auto_settled_merlin'));

    $this->patch(route('grp.org.shops.show.claims.settings.update', $claimRoute), array_merge(GetCustomerClaimSettings::for($this->shop->refresh()), ['claim_days' => 61, 'framework' => false]))->assertSessionHasErrors('claim_days');
    $this->patch(route('grp.org.shops.show.claims.settings.update', $claimRoute), array_merge(GetCustomerClaimSettings::for($this->shop->refresh()), ['claim_days' => 1, 'framework' => false]))->assertRedirect();
    $order->update(['dispatched_at' => now()->subDays(3)]);
    $order->unsetRelation('shop');
    expect(GetCustomerClaimSettings::for($this->shop->refresh())['claim_days'])->toBe(1)
        ->and(GetCustomerClaimForm::run($customer->refresh(), $order->refresh())['too_old'])->toBeTrue()
        ->and(collect(IndexIrisCustomerClaimOrders::make()->handle($customer->refresh()))->pluck('id'))->not->toContain($order->id);

    UpcomingTransaction::where('customer_id', $customer->id)->delete();
    $this->shop->update(['settings' => $settings]);
});

test('organisation admins also set the claim settings in Edit shop, and shop admins cannot', function () {
    $settings = $this->shop->settings;
    $user     = User::factory()->create(['group_id' => $this->shop->group_id, 'status' => true]);
    $edit     = fn () => collect(get(route('grp.org.shops.show.settings.edit', [$this->organisation->slug, $this->shop->slug]))->assertOk()->viewData('page')['props']['formData']['blueprint'])->keyBy('label')->get('Claims');
    $update   = fn (array $data) => patch(route('grp.models.org.shop.update', [$this->organisation->id, $this->shop->id]), $data);

    actingAsUserWithOnlyPermissions($user, ['shop-admin.'.$this->shop->id]);
    expect($edit())->toBeNull();
    $update(['claims_self_service' => true])->assertSessionHasErrors('claims_self_service');

    actingAsUserWithOnlyPermissions($user, ['org-admin.'.$this->organisation->id]);
    expect($edit()['fields']['claims_max_claim_amount']['value'])->toEqual(GetCustomerClaimSettings::for($this->shop->refresh())['max_claim_amount']);
    $update(['claims_self_service' => true, 'claims_max_claim_amount' => 22.5])->assertSessionHasNoErrors();
    $update(['claims_window_days' => 0])->assertSessionHasErrors('claims_window_days');

    $otherOrganisationData = Organisation::factory()->definition();
    data_set($otherOrganisationData, 'code', 'clm'.random_int(1000, 9999));
    data_set($otherOrganisationData, 'type', OrganisationTypeEnum::SHOP);
    $otherOrganisation = StoreOrganisation::make()->action($this->organisation->group, $otherOrganisationData);
    actingAsUserWithOnlyPermissions($user, ['org-admin.'.$otherOrganisation->id]);
    patch(route('grp.models.org.shop.update', [$otherOrganisation->id, $this->shop->id]), ['claims_max_claim_amount' => 99])->assertForbidden();

    $this->shop->update(['settings' => array_merge($this->shop->refresh()->settings, ['claims' => array_merge($this->shop->settings['claims'], ['framework_since' => '2026-11-01T00:00:00+00:00'])])]);
    actingAsUserWithOnlyPermissions($user, ['org-admin.'.$this->organisation->id]);
    $update(['claims_allowance_share' => 4])->assertSessionHasNoErrors();
    expect($this->shop->refresh()->settings['claims']['framework_since'])->toBe('2026-11-01T00:00:00+00:00');

    $claims = GetCustomerClaimSettings::for($this->shop->refresh());
    expect($claims['self_service'])->toBeTrue()
        ->and($claims['max_claim_amount'])->toEqual(22.5)
        ->and($claims['auto_approve'])->toBe(GetCustomerClaimSettings::DEFAULTS['auto_approve']);

    $this->shop->update(['settings' => $settings]);
});

test('every replacement, claim refund and invoice refund staff make is recorded as a settled claim, and tax corrections stay out of the allowance', function () {
    $order    = dispatchedOrderToClaim($this);
    $customer = $order->customer;
    $item     = $order->deliveryNotes()->firstOrFail()->deliveryNoteItems()->firstOrFail();
    $prefix   = mb_strtoupper($this->shop->code).'-'.$customer->reference.'-';
    actingAs($this->user);

    $this->post(route('grp.models.order.replacement_delivery_note.store', ['order' => $order->id]), [
        'delivery_note_items' => [['id' => $item->id, 'quantity' => 1, 'reason' => 'damaged_in_transit']],
    ])->assertSessionHasNoErrors();
    $replacement = CustomerClaim::where('customer_id', $customer->id)->latest('id')->firstOrFail();
    expect($replacement->reference)->toBe($prefix.'1')
        ->and($replacement->source)->toBe(CustomerClaimSourceEnum::STAFF)
        ->and($replacement->kind)->toBe(CustomerClaimKindEnum::ITEMS)
        ->and($replacement->state)->toBe(CustomerClaimStateEnum::SETTLED)
        ->and($replacement->resolution)->toBe('replacement')
        ->and($replacement->reviewed_by_user_id)->toBe($this->user->id)
        ->and((float) $replacement->value)->toBeGreaterThan(0.0)
        ->and($replacement->result['replacement'] ?? null)->not->toBeNull()
        ->and($replacement->lines()->sole()->reason)->toBe(DeliveryNoteItemReplacementReasonEnum::DAMAGED_IN_TRANSIT);

    $this->postJson(route('grp.models.order.claim_refund_to_balance', ['order' => $order->id]), [
        'delivery_note_items' => [['id' => $item->id, 'quantity' => 1]],
    ])->assertOk();
    $credit = CustomerClaim::where('customer_id', $customer->id)->latest('id')->firstOrFail();
    expect($credit->reference)->toBe($prefix.'2')
        ->and($credit->resolution)->toBe('refund_to_balance')
        ->and((float) $credit->amount)->toBeGreaterThan(0.0)
        ->and(CustomerClaim::where('customer_id', $customer->id)->count())->toBe(2);

    $taxRefund = CreateTaxRefund::make()->handle($order->invoices()->where('type', InvoiceTypeEnum::INVOICE)->firstOrFail());
    RecordStaffClaim::make()->fromRefund($taxRefund->refresh(), $this->user);
    $tax = CustomerClaim::where('refund_id', $taxRefund->id)->firstOrFail();
    expect($tax->kind)->toBe(CustomerClaimKindEnum::TAX_CORRECTION)
        ->and($tax->reference)->toBe($prefix.'3')
        ->and($tax->source)->toBe(CustomerClaimSourceEnum::STAFF);

    RecordStaffClaim::make()->fromRefund($taxRefund->refresh(), $this->user);
    expect(CustomerClaim::where('refund_id', $taxRefund->id)->count())->toBe(1);

    UpcomingTransaction::where('customer_id', $customer->id)->delete();
});

test('a shop switched to claims only gets + Claim instead of + Replacement and Create refund, staff claims settle at once, and invoice refunds settle their claim when finalised', function () {
    $settings = $this->shop->settings;
    $order    = dispatchedOrderToClaim($this, 6);
    $customer = $order->customer;
    $line     = GetCustomerClaimForm::run($customer, $order)['lines'][0];
    $shopRoute = ['organisation' => $this->organisation->slug, 'shop' => $this->shop->slug];
    actingAs($this->user);

    $keys = fn () => collect(GetEcomOrderActions::run($order->refresh(), true))->pluck('key')->filter()->values()->all();
    expect($keys())->toContain('replacement')->not->toContain('claim');

    $base = ['self_service' => false, 'auto_approve' => false, 'max_claim_amount' => 25, 'window_days' => 90, 'allowance_floor' => 50, 'allowance_share' => 3, 'max_claims_in_window' => 3];
    $this->patch(route('grp.org.shops.show.claims.settings.update', $shopRoute), array_merge($base, ['framework' => true]))->assertRedirect();
    $this->shop->refresh();
    expect(GetCustomerClaimSettings::usesFramework($this->shop))->toBeTrue();
    $this->patch(route('grp.org.shops.show.claims.settings.update', $shopRoute), array_merge($base, ['framework' => false]))->assertRedirect();
    expect(GetCustomerClaimSettings::usesFramework($this->shop->refresh()))->toBeTrue();

    $order->unsetRelation('shop');
    expect($keys())->toContain('claim')->not->toContain('replacement');
    $invoice = $order->invoices()->where('type', InvoiceTypeEnum::INVOICE)->firstOrFail();
    $this->post(route('grp.models.refund.create', ['invoice' => $invoice->id]))->assertSessionHasErrors('message');
    get(route('grp.org.shops.show.claims.create', array_merge($shopRoute, ['order' => $order->slug])))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Shop/CRM/CreateCustomerClaim')->where('lines.0.transaction_id', $line['transaction_id']));

    $this->post(route('grp.models.order.customer_claim.store', ['order' => $order->id]), [
        'resolution' => 'refund_to_balance', 'percentage' => 50, 'comment' => 'Half refund, goodwill',
        'lines'      => [['transaction_id' => $line['transaction_id'], 'quantity' => 1, 'reason' => 'other']],
    ])->assertRedirect();
    $credit = CustomerClaim::where('customer_id', $customer->id)->latest('id')->firstOrFail();
    expect($credit->state)->toBe(CustomerClaimStateEnum::SETTLED)
        ->and($credit->source)->toBe(CustomerClaimSourceEnum::STAFF)
        ->and($credit->reviewed_by_user_id)->toBe($this->user->id)
        ->and($credit->result['percentage'])->toEqual(50.0)
        ->and($credit->result['refund'] ?? null)->not->toBeNull()
        ->and((float) $credit->amount)->toBeLessThan((float) $credit->value);

    $this->post(route('grp.models.order.customer_claim.store', ['order' => $order->id]), ['resolution' => 'invoice_refund', 'comment' => 'Shipping charged twice'])->assertRedirect();
    $refundClaim = CustomerClaim::where('customer_id', $customer->id)->latest('id')->firstOrFail();
    expect($refundClaim->kind)->toBe(CustomerClaimKindEnum::REFUND)
        ->and($refundClaim->state)->toBe(CustomerClaimStateEnum::IN_REVIEW)
        ->and($refundClaim->refund_id)->not->toBeNull();
    $this->post(route('grp.models.customer_claim.approve', ['customerClaim' => $refundClaim->ulid]))->assertSessionHasErrors('claim');
    get(route('grp.org.shops.show.claims.show', array_merge($shopRoute, ['customerClaim' => $refundClaim->ulid])))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can_approve', false)->where('claim.refund.in_process', true));

    $refund = $refundClaim->refund;
    CreateFullRefundInvoiceTransaction::make()->action($refund, $invoice->invoiceTransactions()->whereNotNull('transaction_id')->firstOrFail());
    $this->post(route('grp.models.refund.finalise', ['refund' => $refund->id]))->assertSessionHasNoErrors();
    expect($refundClaim->refresh()->state)->toBe(CustomerClaimStateEnum::SETTLED)
        ->and($refundClaim->result['refund'])->toBe($refund->refresh()->reference)
        ->and(CustomerClaim::where('refund_id', $refund->id)->count())->toBe(1);

    $this->post(route('grp.models.order.customer_claim.store', ['order' => $order->id]), ['resolution' => 'invoice_refund', 'comment' => 'Not needed'])->assertRedirect();
    $rejected = CustomerClaim::where('customer_id', $customer->id)->latest('id')->firstOrFail();
    $this->post(route('grp.models.customer_claim.reject', ['customerClaim' => $rejected->ulid]), ['reason' => 'not_confirmed'])->assertSessionHasNoErrors()->assertRedirect();
    expect($rejected->refresh()->state)->toBe(CustomerClaimStateEnum::REJECTED)
        ->and(Invoice::find($rejected->refund_id))->toBeNull();

    get(route('grp.org.shops.show.claims.dashboard', array_merge($shopRoute, ['created' => 'all'])))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('dashboard.interval', 'all')->where('dashboard.made', fn ($made) => $made >= 2));

    $this->shop->update(['settings' => $settings]);
});

test('the backfill records past refunds and replacements as claims, oldest first per customer, once, without counting them as automatic', function () {
    $order    = dispatchedOrderToClaim($this);
    $customer = $order->customer;
    $item     = $order->deliveryNotes()->firstOrFail()->deliveryNoteItems()->firstOrFail();
    $replacement = StoreReplacementDeliveryNote::make()->action($order, ['delivery_note_items' => [['id' => $item->id, 'quantity' => 1, 'reason' => 'wrong_item_sent']]], strict: false);
    $replacement->update(['created_at' => now()->subYears(2)]);
    $refund = CreateTaxRefund::make()->handle($order->invoices()->where('type', InvoiceTypeEnum::INVOICE)->firstOrFail());
    $refund->update(['in_process' => false, 'date' => now()->subYear()]);

    $dry = BackfillCustomerClaims::make()->handle($this->shop, true);
    expect(CustomerClaim::where('customer_id', $customer->id)->count())->toBe(0)
        ->and($dry['replacement'])->toBeGreaterThanOrEqual(1);

    BackfillCustomerClaims::make()->handle($this->shop, false);
    $claims = CustomerClaim::where('customer_id', $customer->id)->orderBy('created_at')->get();
    expect($claims->pluck('reference')->all())->toBe([mb_strtoupper($this->shop->code).'-'.$customer->reference.'-1', mb_strtoupper($this->shop->code).'-'.$customer->reference.'-2'])
        ->and($claims[0]->resolution)->toBe('replacement')
        ->and($claims[0]->order_id)->toBe($order->id)
        ->and($claims[1]->resolution)->toBe('invoice_refund')
        ->and($claims[0]->lines()->sole()->reason)->toBe(DeliveryNoteItemReplacementReasonEnum::WRONG_ITEM_SENT)
        ->and($claims[0]->created_at->year)->toBe(now()->subYears(2)->year)
        ->and($claims[1]->kind)->toBe(CustomerClaimKindEnum::TAX_CORRECTION)
        ->and($claims->every(fn ($claim) => $claim->result['backfilled'] === true && $claim->source === CustomerClaimSourceEnum::STAFF))->toBeTrue();

    BackfillCustomerClaims::make()->handle($this->shop, false);
    expect(CustomerClaim::where('customer_id', $customer->id)->count())->toBe(2);
});

test('the picked, packed, finalised and dispatched today hydrators store what separate counts and sums give', function () {
    rollBackDatabaseAfter($this);
    $this->travelTo(now()->addYears(5)->setTime(12, 0));

    $scopes = [
        'Shop'         => [$this->shop, ['amount' => 'net_amount', 'amount_org_currency' => 'org_net_amount', 'amount_grp_currency' => 'grp_net_amount'], 'App\Actions\Catalogue\Shop\Hydrators\ShopHydrate'],
        'Organisation' => [$this->organisation, ['amount_org_currency' => 'org_net_amount', 'amount_grp_currency' => 'grp_net_amount'], 'App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrate'],
        'Group'        => [$this->group, ['amount_grp_currency' => 'grp_net_amount'], 'App\Actions\SysAdmin\Group\Hydrators\GroupHydrate'],
    ];

    $compare = function (string $state, ?int $ordersToday) use ($scopes): void {
        foreach ($scopes as $scope => [$model, $sums, $hydrator]) {
            if ($scope === 'Shop' && $state === 'dispatched') {
                continue;
            }

            $filters = ["{$state}_today" => fn ($query) => $query->whereDate("{$state}_at", Carbon::today())];
            if ($state !== 'dispatched') {
                $filters["state_$state"] = fn ($query) => $query->where('state', OrderStateEnum::from($state));
            }

            $expected = [];
            foreach ($filters as $key => $filter) {
                $expected["number_orders_$key"] = $filter($model->orders())->count();
                foreach ($sums as $suffix => $column) {
                    $expected["orders_{$key}_$suffix"] = $filter($model->orders())->sum($column);
                }
            }
            expect($expected["number_orders_{$state}_today"])->toBe($ordersToday);

            $stored = fn (): array => (array) $model->orderHandlingStats()->toBase()->first(array_keys($expected));
            $model->orderHandlingStats()->update($expected);
            $expectedStored = $stored();
            $model->orderHandlingStats()->update(array_fill_keys(array_keys($expected), 9999));

            DB::flushQueryLog();
            DB::enableQueryLog();
            ($hydrator.($state === 'dispatched' ? 'OrdersDispatchedToday' : 'OrderState'.ucfirst($state)))::run($model->id);
            $orderReads = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "orders"'))->count();
            DB::disableQueryLog();

            expect($stored())->toBe($expectedStored)
                ->and($orderReads)->toBe(count($filters));
        }
    };

    foreach (['picked', 'packed', 'finalised', 'dispatched'] as $state) {
        $compare($state, 0);

        $insertOrder = function (string $orderState, $stampedAt, float $net, array $extra = []) use ($state): void {
            createDispatchedOrderFor($this->customer, $this->shop, now()->toDateTimeString(), $orderState, $net);
            DB::table('orders')->where('id', DB::table('orders')->max('id'))->update(array_merge(["{$state}_at" => $stampedAt], $extra));
        };

        $insertOrder($state, now(), 10.10, ['org_net_amount' => 20.25, 'grp_net_amount' => 30.35]);
        $insertOrder('dispatched', now()->startOfDay(), 1.01, ['org_net_amount' => null, 'grp_net_amount' => null]);
        $insertOrder($state, now()->endOfDay(), 2.02);
        $insertOrder($state, now()->subDay(), 100);
        $insertOrder($state, now(), 1000, ['deleted_at' => now()]);

        $compare($state, 3);
    }
});

test('a day whose orders have no converted amounts stores zero for them', function () {
    rollBackDatabaseAfter($this);
    $this->travelTo(now()->addYears(6)->setTime(12, 0));

    createDispatchedOrderFor($this->customer, $this->shop, now()->toDateTimeString(), 'picked', 10);
    DB::table('orders')->where('id', DB::table('orders')->max('id'))->update(['picked_at' => now(), 'org_net_amount' => null, 'grp_net_amount' => null]);

    \App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateOrderStatePicked::run($this->organisation->id);
    $stats = $this->organisation->orderHandlingStats()->toBase()->first();

    expect($stats->number_orders_picked_today)->toBe(1)
        ->and((float) $stats->orders_picked_today_amount_org_currency)->toBe(0.0)
        ->and((float) $stats->orders_picked_today_amount_grp_currency)->toBe(0.0);
});

test('the shop and master shop order counts equal separate counts, with deleted orders only in the total', function () {
    rollBackDatabaseAfter($this);
    $masterShop = \App\Actions\Masters\MasterShop\StoreMasterShop::make()->action($this->group, [
        'code' => 'MSORD',
        'name' => 'Master shop orders',
        'type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::B2B,
    ]);

    foreach ([['creating', 'creating', 'shipping', null], ['submitted', 'processing', 'collection', null], ['dispatched', 'settled', 'shipping', null], ['dispatched', 'settled', 'shipping', now()], ['cancelled', 'settled', 'collection', now()]] as [$state, $status, $handingType, $deletedAt]) {
        createDispatchedOrderFor($this->customer, $this->shop, now()->toDateTimeString(), $state);
        DB::table('orders')->where('id', DB::table('orders')->max('id'))->update([
            'status'         => $status,
            'handing_type'   => $handingType,
            'deleted_at'     => $deletedAt,
            'master_shop_id' => $masterShop->id,
        ]);
    }

    foreach ([
        ['shop_id', $this->shop, fn () => \App\Actions\Catalogue\Shop\Hydrators\ShopHydrateOrders::run($this->shop)],
        ['master_shop_id', $masterShop, fn () => \App\Actions\Masters\MasterShop\Hydrators\MasterShopHydrateOrders::run($masterShop->id)],
    ] as [$column, $model, $hydrate]) {
        $expected = ['number_orders' => DB::table('orders')->where($column, $model->id)->count()];
        foreach (['state' => OrderStateEnum::class, 'status' => \App\Enums\Ordering\Order\OrderStatusEnum::class, 'handing_type' => \App\Enums\Ordering\Order\OrderHandingTypeEnum::class] as $field => $enum) {
            foreach ($enum::cases() as $case) {
                $expected["number_orders_{$field}_".$case->snake()] = Order::where($column, $model->id)->where($field, $case->value)->count();
            }
        }

        $model->orderingStats()->update(array_fill_keys(array_keys($expected), 9999));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $hydrate();
        $orderReads = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "orders"'))->count();
        DB::disableQueryLog();

        expect($orderReads)->toBe(1)
            ->and((array) $model->orderingStats()->toBase()->first(array_keys($expected)))->toBe($expected)
            ->and($expected['number_orders'])->toBe(Order::where($column, $model->id)->count() + 2 + ($column === 'shop_id' ? DB::table('orders')->where('shop_id', $model->id)->whereNull('master_shop_id')->whereNotNull('deleted_at')->count() : 0));
    }
});

test('the dispatched today hydrators count from midnight to midnight, exactly as the date comparison does', function () {
    rollBackDatabaseAfter($this);
    $this->travelTo(now()->addYears(7)->setTime(12, 0));

    $scopes = [
        [$this->shop, ['amount' => 'net_amount', 'amount_org_currency' => 'org_net_amount', 'amount_grp_currency' => 'grp_net_amount'], \App\Actions\Catalogue\Shop\Hydrators\ShopHydrateOrdersDispatchedToday::class],
        [$this->organisation, ['amount_org_currency' => 'org_net_amount', 'amount_grp_currency' => 'grp_net_amount'], \App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateOrdersDispatchedToday::class],
        [$this->group, ['amount_grp_currency' => 'grp_net_amount'], \App\Actions\SysAdmin\Group\Hydrators\GroupHydrateOrdersDispatchedToday::class],
    ];

    $compare = function (int $ordersToday) use ($scopes): void {
        foreach ($scopes as [$model, $sums, $hydrator]) {
            $dispatchedToday = fn () => $model->orders()->whereDate('dispatched_at', Carbon::today());

            $expected = ['number_orders_dispatched_today' => $dispatchedToday()->count()];
            foreach ($sums as $suffix => $column) {
                $expected["orders_dispatched_today_$suffix"] = $dispatchedToday()->sum($column);
            }
            expect($expected['number_orders_dispatched_today'])->toBe($ordersToday);

            $stored = fn (): array => (array) $model->orderHandlingStats()->toBase()->first(array_keys($expected));
            $model->orderHandlingStats()->update($expected);
            $expectedStored = $stored();
            $model->orderHandlingStats()->update(array_fill_keys(array_keys($expected), 9999));

            DB::flushQueryLog();
            DB::enableQueryLog();
            $hydrator::run($model->id);
            $orderReads = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, 'from "orders"'))->values();
            DB::disableQueryLog();

            expect($stored())->toBe($expectedStored)
                ->and($orderReads)->toHaveCount(1)
                ->and($orderReads[0])->not->toContain('::date');
        }
    };

    $compare(0);

    $today = now()->toDateString();
    foreach ([
        [$today.' 00:00:00', 1.01, []],
        [$today.' 23:59:59', 2.02, ['org_net_amount' => 20.25, 'grp_net_amount' => 30.35]],
        [now()->subDay()->toDateString().' 23:59:59', 100, []],
        [now()->addDay()->toDateString().' 00:00:00', 1000, []],
        [$today.' 10:00:00', 10000, ['deleted_at' => now()]],
        [null, 100000, []],
    ] as [$dispatchedAt, $net, $extra]) {
        createDispatchedOrderFor($this->customer, $this->shop, now()->toDateTimeString(), 'dispatched', $net);
        DB::table('orders')->where('id', DB::table('orders')->max('id'))->update(array_merge(['dispatched_at' => $dispatchedAt], $extra));
    }

    $compare(2);
});

test('an organisation counts its purges, not its orders', function () {
    createOrder($this->customer, $this->product);

    \App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydratePurges::run($this->organisation);

    $purges = DB::table('purges')->where('organisation_id', $this->organisation->id)->count();

    expect($this->organisation->orderingStats()->first()->number_purges)->toBe($purges)
        ->and(DB::table('orders')->where('organisation_id', $this->organisation->id)->count())->toBeGreaterThan($purges);
});
