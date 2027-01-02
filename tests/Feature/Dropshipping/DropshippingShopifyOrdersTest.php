<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Sep 2026 14:30:00 Central European Summer Time, Trnava, Slovakia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Comms\Email\SendChannelOrderOnHoldEmail;
use App\Actions\Ordering\Order\UI\IndexOrders;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipment\ApiCalls\TrackGlsEsShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannel;
use App\Actions\Dropshipping\Order\RetryOrderImport;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Dropshipping\Shopify\CheckShopifyChannel;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackFulfillmentOrderNotification;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\RetrieveShopifyCancelledOrders;
use App\Actions\Dropshipping\Shopify\Fulfilment\Webhooks\CreateFulfilmentOrderFromShopify;
use App\Actions\Dropshipping\Shopify\Fulfilment\CancelFulfillOrderToShopify;
use App\Actions\Dropshipping\Shopify\Fulfilment\CloseFulfillOrderToShopify;
use App\Actions\Dropshipping\Shopify\Fulfilment\FulfillOrderToShopify;
use App\Actions\Dropshipping\Shopify\Fulfilment\MarkShopifyFulfilmentDelivered;
use App\Actions\Dropshipping\Shopify\Fulfilment\UI\SyncOrderCancellationToShopify;
use App\Actions\Dropshipping\Shopify\FulfilmentService\AdoptShopifyFulfilmentService;
use App\Actions\Dropshipping\Shopify\FulfilmentService\DeleteAllFulfilmentServices;
use App\Actions\Dropshipping\Shopify\FulfilmentService\GetFulfilmentServiceName;
use App\Actions\Dropshipping\Shopify\FulfilmentService\StoreFulfilmentService;
use App\Actions\Dropshipping\Shopify\Order\FetchShopifyOrdersFromApi;
use App\Actions\Dropshipping\Shopify\Order\GetShopifyFulfilmentOrderFromApi;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\FetchRetinaCustomerSalesChannelOrders;
use App\Actions\Dropshipping\Shopify\Product\CheckShopifyPortfolios;
use App\Actions\Dropshipping\Shopify\ResetShopifyChannel;
use App\Actions\Dropshipping\ShopifyUser\ClaimShopifyUser;
use App\Actions\Dropshipping\ShopifyUser\StoreShopifyUser;
use App\Actions\Dropshipping\ShopifyUser\WebhookUninstalledShopifyUser;
use App\Actions\Maintenance\Dropshipping\RemoveStaleShopifyFulfilmentLocations;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Dropshipping\OrderImportRetryStatusEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Listeners\ShopifyAppInstalledListener;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Helpers\Address;
use App\Models\Helpers\Country;
use App\Models\Ordering\Order;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\Config;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Lorisleiva\Actions\Decorators\JobDecorator;
use App\Actions\Dropshipping\Shopify\Order\SweepShopifyCancellationRequests;
use App\Actions\Dropshipping\Shopify\Order\SweepShopifyMissedOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Osiset\ShopifyApp\Messaging\Events\AppInstalledEvent;
use Osiset\ShopifyApp\Objects\Values\ShopId;
use Tests\Support\ShopifyFake;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->group        = $this->organisation->group;
    $this->user         = createAdminGuest($this->group)->getUser();
    $this->warehouse    = createWarehouse();

    $shop = Shop::first();
    if (!$shop) {
        $storeData = Shop::factory()->definition();
        data_set($storeData, 'type', ShopTypeEnum::DROPSHIPPING);
        $shop = StoreShop::make()->action($this->organisation, $storeData);
    }
    $this->shop = UpdateShop::make()->action($shop, ['state' => ShopStateEnum::OPEN]);

    [, $this->product] = createProduct($this->shop);

    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    actingAs($this->user);
});

afterEach(function () {
    expect(ShopifyFake::$stray)->toBe([]);
});

/**
 * A fresh customer with a connected Shopify store whose fulfilment service and location are already known.
 */
function shopifyOrderChannel($test, string $name): ShopifyUser
{
    $customer    = StoreCustomer::make()->action($test->shop, Customer::factory()->definition());
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => $name]);
    $shopifyUser->update([
        'shopify_location_id'           => 'gid://shopify/Location/1001',
        'shopify_fulfilment_service_id' => 'gid://shopify/FulfillmentService/501',
    ]);

    return $shopifyUser->refresh();
}

function shopifyPortfolioFor($test, ShopifyUser $shopifyUser, string $productGid = 'gid://shopify/Product/7001', string $variantGid = 'gid://shopify/ProductVariant/8001'): Portfolio
{
    $portfolio = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $test->product, []);
    $portfolio->update([
        'platform_product_id'         => $productGid,
        'platform_product_variant_id' => $variantGid,
        'platform_status'             => true,
    ]);

    return $portfolio->refresh();
}

/**
 * @param  array<int, array<string, mixed>>  $lineItems
 */
function shopifyFulfilmentOrder(array $lineItems, array $overrides = []): array
{
    $edges = [];
    foreach ($lineItems as $index => $lineItem) {
        $edges[] = ['node' => array_merge([
            'id'                => 'gid://shopify/FulfillmentOrderLineItem/'.(9001 + $index),
            'productTitle'      => 'Listed product',
            'sku'               => null,
            'remainingQuantity' => 2,
            'lineItem'          => [
                'variant' => ['id' => 'gid://shopify/ProductVariant/8001'],
                'product' => ['id' => 'gid://shopify/Product/7001'],
            ],
        ], $lineItem)];
    }

    return array_replace_recursive([
        'id'               => 'gid://shopify/FulfillmentOrder/6001',
        'requestStatus'    => 'SUBMITTED',
        'assignedLocation' => ['location' => ['id' => 'gid://shopify/Location/1001']],
        'destination'      => [
            'firstName'   => 'Ada',
            'lastName'    => 'Lovelace',
            'address1'    => '12 Analytical Lane',
            'address2'    => null,
            'city'        => 'London',
            'province'    => null,
            'zip'         => 'N1 9GU',
            'countryCode' => Country::latest()->first()->code,
            'phone'       => '+44 20 7946 0958',
        ],
        'order'       => [
            'id'          => 'gid://shopify/Order/5001',
            'createdAt'   => '2026-09-01T10:00:00Z',
            'processedAt' => '2026-09-01T10:05:00Z',
            'customer'    => [
                'id'        => 'gid://shopify/Customer/4001',
                'firstName' => 'Ada',
                'lastName'  => 'Lovelace',
                'email'     => 'ada@example.com',
                'phone'     => '+44 20 7946 0958',
            ],
        ],
        'lineItems'   => ['edges' => $edges],
        'merchantRequests' => ['edges' => []],
    ], $overrides);
}

function shopifyAssignedOrdersReply(array $fulfilmentOrders): array
{
    return ShopifyFake::graphql(['shop' => ['assignedFulfillmentOrders' => ['edges' => array_map(fn ($node) => ['node' => $node], $fulfilmentOrders)]]]);
}

test('a fulfilment request webhook creates the aiku order with client, address and milestones then accepts it in shopify', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-intake');
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([['sku' => $portfolio->sku]])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $accept = ShopifyFake::calls('acceptFulfillmentRequest');
    expect($accept)->toHaveCount(1)
        ->and($accept[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6001');

    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6001')->first();
    expect($order)->not->toBeNull()
        ->and($order->customer_sales_channel_id)->toBe($shopifyUser->customer_sales_channel_id)
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->transactions()->count())->toBe(1)
        ->and((float) $order->transactions()->first()->quantity_ordered)->toBe(2.0)
        ->and($order->transactions()->first()->platform_transaction_id)->toBe('gid://shopify/FulfillmentOrderLineItem/9001')
        ->and($order->data['platform_milestones'])->toEqual(['draft_created_at' => '2026-09-01T10:00:00Z', 'placed_at' => '2026-09-01T10:05:00Z'])
        ->and($order->data['shopify_data']['order']['id'])->toBe('gid://shopify/Order/5001')
        ->and($order->deliveryAddress->postal_code)->toBe('N1 9GU')
        ->and($order->deliveryAddress->address_line_1)->toBe('12 Analytical Lane');

    $client = $order->customerClient;
    expect($client->contact_name)->toBe('Ada Lovelace')
        ->and($client->email)->toBe('ada@example.com')
        ->and($client->phone)->toBe('+442079460958')
        ->and($client->platform_customer_id)->toBe('gid://shopify/Customer/4001')
        ->and($client->reference)->toBe('AdaLovelace'.$shopifyUser->customer_sales_channel_id)
        ->and($shopifyUser->debugWebhooks()->count())->toBe(1);
});

test('the merchant fulfilment request message becomes the shipping notes and the shopify order note the customer notes', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-notes');
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);

    $locker = 'Pickup point delivery: InPost Paczkomat OLS10BAPP, Rataja 17A, 10-203 Olsztyn, Poland.';

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([['sku' => $portfolio->sku]], [
            'id'               => 'gid://shopify/FulfillmentOrder/6016',
            'order'            => ['id' => 'gid://shopify/Order/5016', 'note' => ' OLS10BAPP '],
            'merchantRequests' => ['edges' => [
                ['node' => ['message' => $locker]],
                ['node' => ['message' => $locker]],
                ['node' => ['message' => '']],
                ['node' => ['message' => 'please dispatch as soon as possible']],
                ['node' => ['message' => 'Triggered by rule Fulfill Rule 25']],
                ['node' => ['message' => "We're unable to ship this order due to customer's default shipping template is not 'Shipped by Seller' and the default handover method is DROP_OFF. TikTok Order ID: 576973287548819532"]],
            ]],
        ])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6016')->first();
    expect($order->shipping_notes)->toBe($locker."\nplease dispatch as soon as possible")
        ->and($order->customer_notes)->toBe('OLS10BAPP');
});

test('a tiktok order shipped by tiktok arriving through shopify with a hidden address tells the warehouse not to send it', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-tiktok-masked');
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([
            shopifyFulfilmentOrder([['sku' => $portfolio->sku]], [
                'id'               => 'gid://shopify/FulfillmentOrder/6017',
                'order'            => ['id' => 'gid://shopify/Order/5017'],
                'destination'      => ['firstName' => 'C***re', 'lastName' => 'D***els', 'address1' => '12****', 'zip' => 'DE** ****'],
                'merchantRequests' => ['edges' => [['node' => ['message' => 'please dispatch as soon as possible']]]],
            ]),
            shopifyFulfilmentOrder([['sku' => $portfolio->sku, 'id' => 'gid://shopify/FulfillmentOrderLineItem/9101']], [
                'id'    => 'gid://shopify/FulfillmentOrder/6018',
                'order' => ['id' => 'gid://shopify/Order/5018'],
            ]),
        ]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $masked = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6017')->first();
    $plain  = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6018')->first();

    expect($masked->shipping_notes)->toBe(
        'TikTok hid the delivery address because this order is shipped by TikTok. Do not send it until the full delivery address is on the order.'
        ."\nplease dispatch as soon as possible"
    )
        ->and($plain->shipping_notes)->toBeNull();
});

test('the same fulfilment request arriving twice creates one order and one client', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-twice');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6005'])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $channel = $shopifyUser->customerSalesChannel;
    expect(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6005')->count())->toBe(1)
        ->and($channel->clients()->count())->toBe(1)
        ->and(ShopifyFake::calls('acceptFulfillmentRequest'))->toHaveCount(2);
});

test('a fulfilment request on a channel that is not open is ignored', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-closed');
    shopifyPortfolioFor($this, $shopifyUser);
    $shopifyUser->customerSalesChannel->update(['status' => CustomerSalesChannelStatusEnum::INACTIVE]);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6009'])]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser->fresh(), ['kind' => 'FULFILLMENT_REQUEST']);

    expect(ShopifyFake::calls('assignedFulfillmentOrders'))->toHaveCount(0)
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6009')->exists())->toBeFalse();
});

test('a line item outside the portfolio splits the request, rejects the rest and resubmits the fulfilment order holding the matched lines, whichever split field Shopify returns it in', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-split');
    shopifyPortfolioFor($this, $shopifyUser);

    $fulfilmentOrder = shopifyFulfilmentOrder([
        [],
        ['sku' => 'not-ours', 'lineItem' => ['variant' => ['id' => 'gid://shopify/ProductVariant/1'], 'product' => ['id' => 'gid://shopify/Product/1']]],
    ]);

    ShopifyFake::fake([
        'assignedFulfillmentOrders'              => shopifyAssignedOrdersReply([$fulfilmentOrder]),
        'rejectFulfillmentRequest'               => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
        'fulfillmentOrderSplit'                  => ShopifyFake::graphql(['fulfillmentOrderSplit' => ['fulfillmentOrderSplits' => [[
            'fulfillmentOrder'          => ['id' => 'gid://shopify/FulfillmentOrder/6002', 'lineItems' => ['edges' => [['node' => ['id' => 'gid://shopify/FulfillmentOrderLineItem/9001']]]]],
            'remainingFulfillmentOrder' => ['id' => 'gid://shopify/FulfillmentOrder/6001', 'lineItems' => ['edges' => [['node' => ['id' => 'gid://shopify/FulfillmentOrderLineItem/9002']]]]],
        ]], 'userErrors' => []]]),
        'fulfillmentOrderSubmitFulfillmentRequest' => ShopifyFake::graphql(['fulfillmentOrderSubmitFulfillmentRequest' => ['originalFulfillmentOrder' => ['id' => 'gid://shopify/FulfillmentOrder/6002', 'status' => 'OPEN', 'requestStatus' => 'SUBMITTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $split = ShopifyFake::calls('fulfillmentOrderSplit');
    expect(ShopifyFake::calls('rejectFulfillmentRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6001')
        ->and($split)->toHaveCount(1)
        ->and($split[0]['variables']['fulfillmentOrderSplits'][0]['fulfillmentOrderLineItems'])->toBe([['id' => 'gid://shopify/FulfillmentOrderLineItem/9001', 'quantity' => 2]])
        ->and(ShopifyFake::calls('fulfillmentOrderSubmitFulfillmentRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6002')
        ->and(ShopifyFake::calls('acceptFulfillmentRequest'))->toBe([])
        ->and(Order::where('customer_sales_channel_id', $shopifyUser->customer_sales_channel_id)->count())->toBe(0);
});

test('a request with nothing from the portfolio is rejected, lands in aiku as a cancelled order with the reason, and a failed split does not blow up', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-reject');
    shopifyPortfolioFor($this, $shopifyUser);

    $foreign = ['sku' => 'not-ours', 'lineItem' => ['variant' => ['id' => 'gid://shopify/ProductVariant/1'], 'product' => ['id' => 'gid://shopify/Product/1']]];

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([$foreign], ['id' => 'gid://shopify/FulfillmentOrder/6008'])]),
        'rejectFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $declined = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6008')->first();
    expect(ShopifyFake::calls('rejectFulfillmentRequest'))->toHaveCount(1)
        ->and(ShopifyFake::calls('fulfillmentOrderSplit'))->toBe([])
        ->and($declined)->not->toBeNull()
        ->and($declined->state)->toBe(OrderStateEnum::CANCELLED)
        ->and($declined->transactions()->count())->toBe(0)
        ->and($declined->public_notes)->toContain("Fulfilment request declined: The items can't be fulfilled")
        ->and(Arr::get($declined->data, 'declined_reason'))->toContain('portfolio');

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    expect(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6008')->count())->toBe(1)
        ->and(Order::where('customer_sales_channel_id', $shopifyUser->customer_sales_channel_id)->count())->toBe(1);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[], $foreign])]),
        'rejectFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
        'fulfillmentOrderSplit'     => Http::response(['errors' => [['message' => 'Internal error']]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    expect(ShopifyFake::calls('fulfillmentOrderSubmitFulfillmentRequest'))->toBe([])
        ->and(ShopifyFake::calls('acceptFulfillmentRequest'))->toBe([])
        ->and(Order::where('customer_sales_channel_id', $shopifyUser->customer_sales_channel_id)->count())->toBe(1);
});

test('a request without a delivery address is declined into a cancelled order and the retry after fixing it replaces the placeholder', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-no-address');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6007', 'destination' => null])]),
        'rejectFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $declined = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6007')->first();
    expect(ShopifyFake::calls('rejectFulfillmentRequest')[0]['variables']['message'])->toBe("Order don't have shipping information")
        ->and(ShopifyFake::calls('acceptFulfillmentRequest'))->toBe([])
        ->and($declined)->not->toBeNull()
        ->and($declined->state)->toBe(OrderStateEnum::CANCELLED)
        ->and((float) $declined->payment_amount)->toBe(0.0)
        ->and($declined->public_notes)->toContain("Order don't have shipping information")
        ->and($declined->deliveryAddress->country_id)->toBe($shopifyUser->customer->address->country_id);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6007'])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6007')->first();
    expect(ShopifyFake::calls('acceptFulfillmentRequest'))->toHaveCount(1)
        ->and($order->id)->not->toBe($declined->id)
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->transactions()->count())->toBe(1)
        ->and($order->deliveryAddress->address_line_1)->toBe('12 Analytical Lane')
        ->and($declined->refresh()->platform_order_id)->toBeNull()
        ->and($declined->state)->toBe(OrderStateEnum::CANCELLED);
});

test('lines with nothing left to fulfil are skipped and a guest checkout without a shopify customer still becomes an order', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-guest');
    shopifyPortfolioFor($this, $shopifyUser);

    $accept = ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([['remainingQuantity' => 0]], ['id' => 'gid://shopify/FulfillmentOrder/6006'])]),
        'acceptFulfillmentRequest'  => $accept,
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    expect(ShopifyFake::calls('acceptFulfillmentRequest'))->toHaveCount(1)
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6006')->exists())->toBeFalse();

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([['remainingQuantity' => 3]], ['id' => 'gid://shopify/FulfillmentOrder/6003', 'order' => ['customer' => null]])]),
        'acceptFulfillmentRequest'  => $accept,
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6003')->first();
    expect($order)->not->toBeNull()
        ->and((float) $order->transactions()->first()->quantity_ordered)->toBe(3.0)
        ->and($order->customerClient->contact_name)->toBe('Ada Lovelace')
        ->and($order->customerClient->email)->toBeNull()
        ->and($order->customerClient->platform_customer_id)->toBeNull();
});

test('a marketplace import line with only a sku and no shopify product still becomes an order, and one outside the portfolio leaves no client behind', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-sku-only');
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);
    $portfolio->update(['status' => true]);

    $skuOnlyLine = fn (string $sku) => [['sku' => $sku, 'remainingQuantity' => 1, 'lineItem' => ['variant' => null, 'product' => null]]];
    $accept      = ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder($skuOnlyLine(Str::lower($portfolio->item_code)), ['id' => 'gid://shopify/FulfillmentOrder/6090'])]),
        'acceptFulfillmentRequest'  => $accept,
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6090')->first();
    expect(ShopifyFake::calls('acceptFulfillmentRequest'))->toHaveCount(1)
        ->and($order)->not->toBeNull()
        ->and($order->transactions()->count())->toBe(1)
        ->and($order->transactions()->first()->asset_id)->toBe($portfolio->item->asset_id)
        ->and((float) $order->transactions()->first()->quantity_ordered)->toBe(1.0);

    $channel = $shopifyUser->customerSalesChannel;
    $order->customerClient->delete();

    CreateFulfilmentOrderFromShopify::run($shopifyUser, shopifyFulfilmentOrder($skuOnlyLine('not-ours'), ['id' => 'gid://shopify/FulfillmentOrder/6091']));

    expect(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6091')->exists())->toBeFalse()
        ->and($channel->clients()->count())->toBe(0);
});

test('a retry by the shopify order id recognises the order already imported under its fulfilment order id', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-retry-known');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6092', 'order' => ['id' => 'gid://shopify/Order/5092']])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $channel = $shopifyUser->customerSalesChannel;
    $order   = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6092')->firstOrFail();

    foreach (['5092', 'gid://shopify/Order/5092'] as $shopifyOrderId) {
        $result = RetryOrderImport::run($channel, $shopifyOrderId, true);

        expect($result['status'])->toBe(OrderImportRetryStatusEnum::ALREADY_IMPORTED)
            ->and($result['order']->id)->toBe($order->id);
    }

    $foreign = ['sku' => 'not-ours', 'lineItem' => ['variant' => ['id' => 'gid://shopify/ProductVariant/1'], 'product' => ['id' => 'gid://shopify/Product/1']]];
    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([$foreign], ['id' => 'gid://shopify/FulfillmentOrder/6093', 'order' => ['id' => 'gid://shopify/Order/5092']])]),
        'rejectFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $placeholder = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6093')->firstOrFail();
    $result      = RetryOrderImport::run($channel, '5092', true);

    expect($placeholder->isDeclinedPlatformRequest())->toBeTrue()
        ->and($placeholder->id)->toBeGreaterThan($order->id)
        ->and($result['status'])->toBe(OrderImportRetryStatusEnum::ALREADY_IMPORTED)
        ->and($result['order']->id)->toBe($order->id);
});

test('a retry that imports nothing next to a declined placeholder is reported as failed, not as imported', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-retry-placeholder');
    shopifyPortfolioFor($this, $shopifyUser);

    $foreign        = ['sku' => 'not-ours', 'lineItem' => ['variant' => ['id' => 'gid://shopify/ProductVariant/1'], 'product' => ['id' => 'gid://shopify/Product/1']]];
    $declinedFulfilmentOrder = shopifyFulfilmentOrder([$foreign], ['id' => 'gid://shopify/FulfillmentOrder/6094', 'order' => ['id' => 'gid://shopify/Order/5094']]);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([$declinedFulfilmentOrder]),
        'rejectFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $shopifyOrder = array_merge($declinedFulfilmentOrder['order'], [
        'name'              => '#1094',
        'fulfillmentOrders' => ['edges' => [['node' => array_merge(Arr::except($declinedFulfilmentOrder, 'order'), ['status' => 'OPEN', 'requestStatus' => 'REJECTED'])]]],
    ]);
    ShopifyFake::fake(['getFulfilmentOrder' => ShopifyFake::graphql(['order' => $shopifyOrder])]);

    $result = RetryOrderImport::run($shopifyUser->customerSalesChannel, '5094', true);

    expect($result['status'])->toBe(OrderImportRetryStatusEnum::FAILED)
        ->and($result['message'])->toContain('nothing AW can import')
        ->and($shopifyUser->customerSalesChannel->orders()->count())->toBe(1);
});

test('a cancellation request is accepted for an order still in the office and rejected once the warehouse has it', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-cancel');
    shopifyPortfolioFor($this, $shopifyUser);

    $accept = ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]);
    ShopifyFake::fake([
        'assignedFulfillmentOrders' => fn (array $variables) => shopifyAssignedOrdersReply([
            shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6010']),
            shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6011', 'order' => ['id' => 'gid://shopify/Order/5011']]),
        ]),
        'acceptFulfillmentRequest'  => $accept,
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    $cancellable = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6010')->firstOrFail();
    $picking     = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6011')->firstOrFail();
    $picking->update(['state' => OrderStateEnum::HANDLING]);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => fn (array $variables) => shopifyAssignedOrdersReply([
            shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6010']),
            shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6011']),
            shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6099']),
        ]),
        'acceptCancellationRequest' => ShopifyFake::graphql(['fulfillmentOrderAcceptCancellationRequest' => ['fulfillmentOrder' => ['id' => 'gid://shopify/FulfillmentOrder/6010', 'status' => 'CANCELLED', 'requestStatus' => 'CANCELLATION_ACCEPTED'], 'userErrors' => []]]),
        'rejectCancellationRequest' => ShopifyFake::graphql(['fulfillmentOrderRejectCancellationRequest' => ['fulfillmentOrder' => ['status' => 'IN_PROGRESS', 'requestStatus' => 'CANCELLATION_REJECTED'], 'userErrors' => []]]),
    ]);

    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'CANCELLATION_REQUEST']);

    expect(ShopifyFake::calls('assignedFulfillmentOrders')[0]['variables']['assignmentStatus'])->toBe('CANCELLATION_REQUESTED')
        ->and(ShopifyFake::calls('acceptCancellationRequest'))->toHaveCount(1)
        ->and(ShopifyFake::calls('acceptCancellationRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6010')
        ->and(ShopifyFake::calls('rejectCancellationRequest'))->toHaveCount(1)
        ->and(ShopifyFake::calls('rejectCancellationRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6011')
        ->and($cancellable->refresh()->state)->toBe(OrderStateEnum::CANCELLED)
        ->and($picking->refresh()->state)->toBe(OrderStateEnum::HANDLING);
});

/**
 * Imports one Shopify fulfilment request into an aiku order through the webhook path.
 */
function shopifyImportedOrder($test, ShopifyUser $shopifyUser, string $fulfilmentOrderGid, string $orderGid): Order
{
    ShopifyFake::fake([
        'assignedFulfillmentOrders' => fn (array $variables) => shopifyAssignedOrdersReply([
            shopifyFulfilmentOrder([[]], ['id' => $fulfilmentOrderGid, 'order' => ['id' => $orderGid]]),
        ]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    return Order::where('platform_order_id', $fulfilmentOrderGid)->firstOrFail();
}

test('shopify sending the lines of an unpaid order again under a new fulfilment order replaces that order, one already paid takes the new id only for the same lines and quantities, and an order with lines left out is kept', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-refulfil');
    shopifyPortfolioFor($this, $shopifyUser);

    $unpaid = shopifyImportedOrder($this, $shopifyUser, 'gid://shopify/FulfillmentOrder/6300', 'gid://shopify/Order/5300');
    expect($unpaid->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($unpaid->pay_status)->not->toBe(OrderPayStatusEnum::PAID);

    $replacement = shopifyImportedOrder($this, $shopifyUser, 'gid://shopify/FulfillmentOrder/6301', 'gid://shopify/Order/5300');

    expect($unpaid->refresh()->state)->toBe(OrderStateEnum::CANCELLED)
        ->and(Arr::get($unpaid->data, 'cancellation.reason'))->toBe('duplicate_order')
        ->and($replacement->id)->not->toBe($unpaid->id)
        ->and($replacement->state)->not->toBe(OrderStateEnum::CANCELLED);

    $replacement->update(['state' => OrderStateEnum::IN_WAREHOUSE, 'pay_status' => OrderPayStatusEnum::PAID]);
    $ordersBefore = $shopifyUser->customerSalesChannel->orders()->count();

    shopifyImportedOrder($this, $shopifyUser, 'gid://shopify/FulfillmentOrder/6302', 'gid://shopify/Order/5300');

    expect($shopifyUser->customerSalesChannel->orders()->count())->toBe($ordersBefore)
        ->and($replacement->refresh()->platform_order_id)->toBe('gid://shopify/FulfillmentOrder/6302')
        ->and($replacement->state)->toBe(OrderStateEnum::IN_WAREHOUSE);

    $otherOrder = shopifyImportedOrder($this, $shopifyUser, 'gid://shopify/FulfillmentOrder/6303', 'gid://shopify/Order/5303');
    expect($otherOrder->id)->not->toBe($replacement->id)
        ->and($replacement->refresh()->platform_order_id)->toBe('gid://shopify/FulfillmentOrder/6302');

    CreateFulfilmentOrderFromShopify::run($shopifyUser, shopifyFulfilmentOrder([['remainingQuantity' => 3]], ['id' => 'gid://shopify/FulfillmentOrder/6305', 'order' => ['id' => 'gid://shopify/Order/5300']]));
    expect(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6305')->exists())->toBeTrue()
        ->and($replacement->refresh()->platform_order_id)->toBe('gid://shopify/FulfillmentOrder/6302');

    CreateFulfilmentOrderFromShopify::run($shopifyUser, shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6310', 'order' => ['id' => 'gid://shopify/Order/5310']]));
    $twoLines = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6310')->firstOrFail();
    $twoLines->transactions()->firstOrFail()->replicate()->fill(['platform_transaction_id' => 'gid://shopify/FulfillmentOrderLineItem/9002'])->save();
    CreateFulfilmentOrderFromShopify::run($shopifyUser, shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6311', 'order' => ['id' => 'gid://shopify/Order/5310']]));
    expect($twoLines->refresh()->state)->not->toBe(OrderStateEnum::CANCELLED)
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6311')->exists())->toBeTrue();

    $replacement->update(['state' => OrderStateEnum::DISPATCHED]);
    $afterDispatch = shopifyImportedOrder($this, $shopifyUser, 'gid://shopify/FulfillmentOrder/6304', 'gid://shopify/Order/5300');
    expect($afterDispatch->id)->not->toBe($replacement->id);
});

test('a cancellation request notified before shopify lists it is answered by the retry a minute later, once', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-cancel-race');
    shopifyPortfolioFor($this, $shopifyUser);
    $order = shopifyImportedOrder($this, $shopifyUser, 'gid://shopify/FulfillmentOrder/7401', 'gid://shopify/Order/7501');

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => fn (array $variables) => shopifyAssignedOrdersReply([]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'CANCELLATION_REQUEST']);

    $retries = collect(Queue::pushed(JobDecorator::class))
        ->filter(fn (JobDecorator $job) => $job->getAction() instanceof RetrieveShopifyCancelledOrders)
        ->values();

    expect($order->refresh()->state)->not->toBe(OrderStateEnum::CANCELLED)
        ->and($retries)->toHaveCount(1)
        ->and($retries[0]->getParameters()[0]->id)->toBe($shopifyUser->id)
        ->and($retries[0]->delay)->not->toBeNull();

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => fn (array $variables) => shopifyAssignedOrdersReply([
            shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/7401', 'order' => ['id' => 'gid://shopify/Order/7501']]),
        ]),
        'acceptCancellationRequest' => ShopifyFake::graphql(['fulfillmentOrderAcceptCancellationRequest' => ['fulfillmentOrder' => ['id' => 'gid://shopify/FulfillmentOrder/7401', 'status' => 'CANCELLED', 'requestStatus' => 'CANCELLATION_ACCEPTED'], 'userErrors' => []]]),
    ]);
    $retries[0]->handle();

    expect($order->refresh()->state)->toBe(OrderStateEnum::CANCELLED)
        ->and(ShopifyFake::calls('acceptCancellationRequest'))->toHaveCount(1)
        ->and(ShopifyFake::calls('acceptCancellationRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/7401');

    $cancelledAt = $order->cancelled_at;
    $retries[0]->handle();

    expect(ShopifyFake::calls('acceptCancellationRequest'))->toHaveCount(2)
        ->and(ShopifyFake::calls('rejectCancellationRequest'))->toBe([])
        ->and($order->refresh()->cancelled_at?->toIso8601String())->toBe($cancelledAt?->toIso8601String());
});

test('the cancellation sweep reads every connected shopify store with an order aw can still cancel, open or not', function () {
    Queue::fake();
    $closed       = shopifyOrderChannel($this, 'cancel-sweep-closed');
    $picked       = shopifyOrderChannel($this, 'cancel-sweep-picked');
    $disconnected = shopifyOrderChannel($this, 'cancel-sweep-disconnected');
    foreach ([$closed, $picked, $disconnected] as $shopifyUser) {
        $shopifyUser->customerSalesChannel->update(['platform_status' => true, 'status' => CustomerSalesChannelStatusEnum::OPEN]);
        shopifyPortfolioFor($this, $shopifyUser);
    }

    shopifyImportedOrder($this, $closed, 'gid://shopify/FulfillmentOrder/7402', 'gid://shopify/Order/7502');
    shopifyImportedOrder($this, $picked, 'gid://shopify/FulfillmentOrder/7403', 'gid://shopify/Order/7503')->update(['state' => OrderStateEnum::HANDLING]);
    shopifyImportedOrder($this, $disconnected, 'gid://shopify/FulfillmentOrder/7404', 'gid://shopify/Order/7504');
    $closed->customerSalesChannel->update(['status' => CustomerSalesChannelStatusEnum::CLOSED]);
    $disconnected->customerSalesChannel->update(['platform_status' => false]);

    $pushedBefore = count(Queue::pushed(JobDecorator::class));
    SweepShopifyCancellationRequests::run();

    $sweptUserIds = collect(Queue::pushed(JobDecorator::class))
        ->slice($pushedBefore)
        ->filter(fn (JobDecorator $job) => $job->getAction() instanceof RetrieveShopifyCancelledOrders)
        ->map(fn (JobDecorator $job) => $job->getParameters()[0]->id);

    expect($sweptUserIds)->toContain($closed->id)
        ->not->toContain($picked->id)
        ->not->toContain($disconnected->id);
});

test('the fulfilment order notification route refuses a store that has no customer and otherwise processes the kind', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-route');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([]),
    ]);

    signedShopifyWebhook($this, $shopifyUser, 'fulfillment_order_notification', ['kind' => 'FULFILLMENT_REQUEST'])->assertSuccessful();
    expect(ShopifyFake::calls('assignedFulfillmentOrders'))->toHaveCount(1);

    signedShopifyWebhook($this, $shopifyUser, 'fulfillment_order_notification', [])->assertStatus(422);

    $orphan = ShopifyUser::create(['name' => 'orphan-route.myshopify.com', 'password' => 'x', 'group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'language_id' => $shopifyUser->language_id]);
    signedShopifyWebhook($this, $orphan, 'fulfillment_order_notification', ['kind' => 'FULFILLMENT_REQUEST'])->assertStatus(422);
});

test('the order poller imports the open fulfilment order of each unfulfilled shopify order through the webhook path', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll');
    shopifyPortfolioFor($this, $shopifyUser);

    $orderNode = function (string $orderGid, array $fulfilmentOrders) {
        return [
            'id'                => $orderGid,
            'name'              => '#1001',
            'createdAt'         => '2026-09-02T08:00:00Z',
            'processedAt'       => '2026-09-02T08:01:00Z',
            'customer'          => ['id' => 'gid://shopify/Customer/4001', 'email' => 'ada@example.com', 'firstName' => 'Ada', 'lastName' => 'Lovelace', 'phone' => null],
            'fulfillmentOrders' => ['edges' => array_map(fn ($node) => ['node' => $node], $fulfilmentOrders)],
        ];
    };
    $fulfilmentOrder = fn (string $gid, string $status) => array_merge(shopifyFulfilmentOrder([[]]), ['id' => $gid, 'status' => $status, 'requestStatus' => $status === 'IN_PROGRESS' ? 'ACCEPTED' : 'SUBMITTED']);

    ShopifyFake::fake([
        'getUnfulfilledOrders' => ShopifyFake::graphql(['orders' => ['edges' => [
            ['node' => $orderNode('gid://shopify/Order/5020', [$fulfilmentOrder('gid://shopify/FulfillmentOrder/6020', 'CLOSED'), $fulfilmentOrder('gid://shopify/FulfillmentOrder/6021', 'OPEN')])],
            ['node' => $orderNode('gid://shopify/Order/5022', [])],
        ]]]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'IN_PROGRESS', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);

    FetchShopifyOrdersFromApi::run($shopifyUser, 7);

    $query = ShopifyFake::calls('getUnfulfilledOrders')[0]['variables']['query'];
    expect($query)->toStartWith('fulfillment_status:unfulfilled AND created_at:>'.now()->subDays(7)->toDateString())
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6021')->exists())->toBeTrue()
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6020')->exists())->toBeFalse()
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6021')->first()->data['platform_milestones']['placed_at'])->toBe('2026-09-02T08:01:00Z');

    ShopifyFake::fake([
        'getUnfulfilledOrders' => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]),
    ]);
    expect(fn () => FetchShopifyOrdersFromApi::run($shopifyUser))->toThrow(Exception::class);

    foreach ([401, 402, 404] as $status) {
        ShopifyFake::fake(['getUnfulfilledOrders' => Http::response(['errors' => 'Unavailable Shop'], $status)]);
        expect(FetchShopifyOrdersFromApi::run($shopifyUser, 7, true))->toBe(0)
            ->and(fn () => FetchShopifyOrdersFromApi::run($shopifyUser))->toThrow(Exception::class, "HTTP $status");
    }

    ShopifyFake::fake(['getUnfulfilledOrders' => Http::response(['errors' => [['message' => 'Access denied for orders field. Shop is under review.', 'extensions' => ['code' => 'SHOP_PENDING_TERMINATION']]]])]);
    expect(FetchShopifyOrdersFromApi::run($shopifyUser, 7, true))->toBe(0)
        ->and(fn () => FetchShopifyOrdersFromApi::run($shopifyUser))->toThrow(Exception::class, 'SHOP_PENDING_TERMINATION');

    foreach ([
        'THROTTLED' => fn () => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]),
        'HTTP 503'  => fn () => Http::response(['errors' => [['message' => 'There was a problem loading this website. Please try again.', 'extensions' => ['code' => 'SERVICE_UNAVAILABLE']]]], 503),
        'timed out' => fn (array $variables, $request) => throw new ConnectException('cURL error 28: Operation timed out after 60000 milliseconds', $request->toPsrRequest()),
    ] as $error => $busyReply) {
        ShopifyFake::fake(['getUnfulfilledOrders' => $busyReply]);
        expect(FetchShopifyOrdersFromApi::run($shopifyUser, 7, true))->toBe(0)
            ->and(fn () => FetchShopifyOrdersFromApi::run($shopifyUser))->toThrow(Exception::class, $error);
    }

    ShopifyFake::fake([
        'getFulfilmentOrder' => ShopifyFake::graphql(['order' => $orderNode('gid://shopify/Order/5030', [$fulfilmentOrder('gid://shopify/FulfillmentOrder/6030', 'IN_PROGRESS')])]),
    ]);
    $payload = GetShopifyFulfilmentOrderFromApi::run($shopifyUser, '5030');
    expect(ShopifyFake::calls('getFulfilmentOrder')[0]['variables']['id'])->toBe('gid://shopify/Order/5030')
        ->and($payload['id'])->toBe('gid://shopify/FulfillmentOrder/6030')
        ->and($payload['order']['id'])->toBe('gid://shopify/Order/5030');
});

function shopifyPolledFulfilmentOrder(string $gid, string $status, string $requestStatus, string $locationGid = 'gid://shopify/Location/1001', array $lineItems = [[]], ?string $locationName = null): array
{
    return array_merge(Arr::except(shopifyFulfilmentOrder($lineItems), 'order'), [
        'id'               => $gid,
        'status'           => $status,
        'requestStatus'    => $requestStatus,
        'assignedLocation' => ['location' => array_filter(['id' => $locationGid, 'name' => $locationName], fn ($value) => $value !== null)],
    ]);
}

function shopifyPolledOrder(string $orderGid, array $fulfilmentOrders): array
{
    return [
        'id'                => $orderGid,
        'name'              => '#1040',
        'createdAt'         => '2026-09-02T08:00:00Z',
        'processedAt'       => '2026-09-02T08:01:00Z',
        'customer'          => ['id' => 'gid://shopify/Customer/4001', 'email' => 'ada@example.com', 'firstName' => 'Ada', 'lastName' => 'Lovelace', 'phone' => null],
        'fulfillmentOrders' => ['edges' => array_map(fn ($node) => ['node' => $node], $fulfilmentOrders)],
    ];
}

function shopifyUnfulfilledOrdersReply(array $orders): array
{
    return ShopifyFake::graphql(['orders' => ['edges' => array_map(fn ($order) => ['node' => $order], $orders)]]);
}

function shopifyAcceptReply(): array
{
    return ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'IN_PROGRESS', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]);
}

function shopifyForeignLineItem(): array
{
    return ['sku' => 'not-ours', 'lineItem' => ['variant' => ['id' => 'gid://shopify/ProductVariant/1'], 'product' => ['id' => 'gid://shopify/Product/1']]];
}

test('the order poller imports every fulfilment order requested from our location and nothing else', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll-location');
    shopifyPortfolioFor($this, $shopifyUser);

    $tooManyLines = shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6053', 'OPEN', 'SUBMITTED');
    data_set($tooManyLines, 'lineItems.pageInfo.hasNextPage', true);

    $poll = [
        'getUnfulfilledOrders'     => shopifyUnfulfilledOrdersReply([
            shopifyPolledOrder('gid://shopify/Order/5040', [
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6040', 'OPEN', 'UNSUBMITTED', 'gid://shopify/Location/9999'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6041', 'IN_PROGRESS', 'ACCEPTED'),
            ]),
            shopifyPolledOrder('gid://shopify/Order/5043', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6043', 'OPEN', 'REJECTED')]),
            shopifyPolledOrder('gid://shopify/Order/5044', [
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6044', 'CLOSED', 'ACCEPTED'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6045', 'CLOSED', 'CLOSED'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6046', 'OPEN', 'UNSUBMITTED', 'gid://shopify/Location/9999'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6047', 'OPEN', 'SUBMITTED'),
            ]),
            shopifyPolledOrder('gid://shopify/Order/5050', [
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6050', 'OPEN', 'SUBMITTED', 'gid://shopify/Location/9999'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6054', 'IN_PROGRESS', 'ACCEPTED', 'gid://shopify/Location/9999'),
            ]),
            shopifyPolledOrder('gid://shopify/Order/5051', [
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6051', 'IN_PROGRESS', 'ACCEPTED'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6052', 'OPEN', 'SUBMITTED', lineItems: [['id' => 'gid://shopify/FulfillmentOrderLineItem/9052']]),
            ]),
            shopifyPolledOrder('gid://shopify/Order/5053', [$tooManyLines]),
        ]),
        'acceptFulfillmentRequest' => shopifyAcceptReply(),
    ];
    $importedIds = fn () => $shopifyUser->customerSalesChannel->orders()->pluck('platform_order_id')->sort()->values()->all();
    $acceptedIds = fn () => array_column(array_column(ShopifyFake::calls('acceptFulfillmentRequest'), 'variables'), 'id');

    Log::spy();
    ShopifyFake::fake($poll);
    FetchShopifyOrdersFromApi::run($shopifyUser);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'FulfillmentOrder/6053'))->once();
    expect($importedIds())->toBe(['gid://shopify/FulfillmentOrder/6041', 'gid://shopify/FulfillmentOrder/6047', 'gid://shopify/FulfillmentOrder/6051', 'gid://shopify/FulfillmentOrder/6052'])
        ->and($acceptedIds())->toBe(['gid://shopify/FulfillmentOrder/6047', 'gid://shopify/FulfillmentOrder/6052']);

    ShopifyFake::fake($poll);
    FetchShopifyOrdersFromApi::run($shopifyUser);

    expect($importedIds())->toHaveCount(4)
        ->and($acceptedIds())->toBe(['gid://shopify/FulfillmentOrder/6047', 'gid://shopify/FulfillmentOrder/6052']);
});

test('a fulfilment order stuck on a non-current aiku location is flagged, a third-party location is not', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll-stale-alert');
    shopifyPortfolioFor($this, $shopifyUser);

    Log::spy();
    ShopifyFake::fake([
        'getUnfulfilledOrders' => shopifyUnfulfilledOrdersReply([
            shopifyPolledOrder('gid://shopify/Order/5070', [
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6070', 'OPEN', 'UNSUBMITTED', 'gid://shopify/Location/9990', locationName: 'aiku-awd (sho-old-1)'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6071', 'OPEN', 'UNSUBMITTED', 'gid://shopify/Location/9991', locationName: 'Merchant own warehouse'),
                shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6072', 'CLOSED', 'UNSUBMITTED', 'gid://shopify/Location/9992', locationName: 'aiku-awd (sho-old-closed)'),
            ]),
        ]),
    ]);

    FetchShopifyOrdersFromApi::run($shopifyUser);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'FulfillmentOrder/6070') && str_contains($message, 'Location/9990') && str_contains($message, 'UNSUBMITTED'))->once();
    Log::shouldNotHaveReceived('warning', fn (string $message) => str_contains($message, 'FulfillmentOrder/6071'));
    Log::shouldNotHaveReceived('warning', fn (string $message) => str_contains($message, 'FulfillmentOrder/6072'));
});

test('a request aw already holds an order for is only accepted, never split or declined, and left alone once staff cancelled it', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll-existing');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'getUnfulfilledOrders'     => shopifyUnfulfilledOrdersReply([shopifyPolledOrder('gid://shopify/Order/5060', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6060', 'OPEN', 'SUBMITTED')])]),
        'acceptFulfillmentRequest' => shopifyAcceptReply(),
    ]);
    FetchShopifyOrdersFromApi::run($shopifyUser);
    $order = $shopifyUser->customerSalesChannel->orders()->where('platform_order_id', 'gid://shopify/FulfillmentOrder/6060')->firstOrFail();

    $withLineNoLongerInPortfolio = [
        'getUnfulfilledOrders'     => shopifyUnfulfilledOrdersReply([shopifyPolledOrder('gid://shopify/Order/5060', [
            shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6060', 'OPEN', 'SUBMITTED', lineItems: [shopifyForeignLineItem()]),
        ])]),
        'acceptFulfillmentRequest' => shopifyAcceptReply(),
    ];
    ShopifyFake::fake($withLineNoLongerInPortfolio);
    FetchShopifyOrdersFromApi::run($shopifyUser);

    expect(ShopifyFake::calls('acceptFulfillmentRequest'))->toHaveCount(1)
        ->and($shopifyUser->customerSalesChannel->orders()->count())->toBe(1);

    $order->update(['state' => OrderStateEnum::CANCELLED]);
    ShopifyFake::fake($withLineNoLongerInPortfolio);
    FetchShopifyOrdersFromApi::run($shopifyUser);

    expect(ShopifyFake::calls('acceptFulfillmentRequest'))->toBe([]);
});

test('a request the poller declines in shopify is not announced to the customer as an imported order', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll-declined');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'getUnfulfilledOrders'     => shopifyUnfulfilledOrdersReply([shopifyPolledOrder('gid://shopify/Order/5049', [
            shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6049', 'OPEN', 'SUBMITTED', lineItems: [shopifyForeignLineItem()]),
        ])]),
        'rejectFulfillmentRequest' => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
    ]);

    $notification = FetchRetinaCustomerSalesChannelOrders::make()->handle($shopifyUser->customerSalesChannel);

    expect(ShopifyFake::calls('rejectFulfillmentRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6049')
        ->and($shopifyUser->customerSalesChannel->orders()->where('platform_order_id', 'gid://shopify/FulfillmentOrder/6049')->firstOrFail()->isDeclinedPlatformRequest())->toBeTrue()
        ->and($notification['title'])->toBe('No new orders');
});

test('fetch orders tells the customer which shopify orders wait for them to request fulfilment, and never takes them', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll-unsubmitted');
    shopifyPortfolioFor($this, $shopifyUser);

    $waiting = shopifyPolledOrder('gid://shopify/Order/5080', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6080', 'OPEN', 'UNSUBMITTED')]);
    $otherLocation = shopifyPolledOrder('gid://shopify/Order/5081', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6081', 'OPEN', 'UNSUBMITTED', 'gid://shopify/Location/9999')]);
    data_set($otherLocation, 'name', '#1041');
    $requested = shopifyPolledOrder('gid://shopify/Order/5082', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6082', 'OPEN', 'SUBMITTED')]);
    data_set($requested, 'name', '#1042');

    ShopifyFake::fake(['getUnfulfilledOrders' => shopifyUnfulfilledOrdersReply([$waiting, $otherLocation])]);
    $notification = FetchRetinaCustomerSalesChannelOrders::make()->handle($shopifyUser->customerSalesChannel);

    expect($shopifyUser->customerSalesChannel->orders()->count())->toBe(0)
        ->and($notification['status'])->toBe('warning')
        ->and($notification['title'])->toBe('No new orders')
        ->and($notification['description'])->toBe('Order #1040 is waiting in Shopify: request fulfilment for it there and it will reach AW.');

    Cache::flush();
    ShopifyFake::fake([
        'getUnfulfilledOrders'     => shopifyUnfulfilledOrdersReply([$waiting, $requested]),
        'acceptFulfillmentRequest' => shopifyAcceptReply(),
    ]);
    $notification = FetchRetinaCustomerSalesChannelOrders::make()->handle($shopifyUser->customerSalesChannel);

    expect($shopifyUser->customerSalesChannel->orders()->pluck('platform_order_id')->all())->toBe(['gid://shopify/FulfillmentOrder/6082'])
        ->and($notification['status'])->toBe('warning')
        ->and($notification['description'])->toBe('1 new order was imported. Order #1040 is waiting in Shopify: request fulfilment for it there and it will reach AW.');

    $manyWaiting = array_map(function (int $index) {
        $order = shopifyPolledOrder("gid://shopify/Order/51$index", [shopifyPolledFulfilmentOrder("gid://shopify/FulfillmentOrder/61$index", 'OPEN', 'UNSUBMITTED')]);
        data_set($order, 'name', "#20$index");

        return $order;
    }, range(1, 7));

    Cache::flush();
    ShopifyFake::fake(['getUnfulfilledOrders' => shopifyUnfulfilledOrdersReply($manyWaiting)]);
    $notification = FetchRetinaCustomerSalesChannelOrders::make()->handle($shopifyUser->customerSalesChannel);

    expect($notification['description'])->toBe('Orders #201, #202, #203, #204, #205 and 2 more are waiting in Shopify: request fulfilment for them there and they will reach AW.');
});

test('an accept shopify refuses leaves no order and the poll carries on with the next request', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll-refused');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'getUnfulfilledOrders'     => shopifyUnfulfilledOrdersReply([
            shopifyPolledOrder('gid://shopify/Order/5070', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6070', 'OPEN', 'SUBMITTED')]),
            shopifyPolledOrder('gid://shopify/Order/5071', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6071', 'OPEN', 'SUBMITTED')]),
            shopifyPolledOrder('gid://shopify/Order/5072', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6072', 'OPEN', 'SUBMITTED')]),
        ]),
        'acceptFulfillmentRequest' => fn (array $variables) => match ($variables['id']) {
            'gid://shopify/FulfillmentOrder/6070' => Http::response('', 500),
            'gid://shopify/FulfillmentOrder/6071' => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => null, 'userErrors' => [['field' => ['id'], 'message' => 'Fulfillment order is not in a state that can be accepted.']]]]),
            default                               => shopifyAcceptReply(),
        },
    ]);

    FetchShopifyOrdersFromApi::run($shopifyUser);

    expect($shopifyUser->customerSalesChannel->orders()->pluck('platform_order_id')->all())->toBe(['gid://shopify/FulfillmentOrder/6072']);
});

test('a fulfilment order another process is importing is skipped instead of created twice', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-poll-locked');
    shopifyPortfolioFor($this, $shopifyUser);

    $busyLock = Mockery::mock(Lock::class);
    $busyLock->shouldReceive('block')->once()->andThrow(new LockTimeoutException());
    Cache::partialMock()->shouldReceive('lock')
        ->with('shopify_fulfilment_order_'.$shopifyUser->id.'_gid://shopify/FulfillmentOrder/6080', 120)
        ->once()
        ->andReturn($busyLock);

    ShopifyFake::fake(['getUnfulfilledOrders' => shopifyUnfulfilledOrdersReply([
        shopifyPolledOrder('gid://shopify/Order/5080', [shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6080', 'IN_PROGRESS', 'ACCEPTED')]),
    ])]);
    Log::spy();
    FetchShopifyOrdersFromApi::run($shopifyUser);

    expect($shopifyUser->customerSalesChannel->orders()->count())->toBe(0);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'FulfillmentOrder/6080'))->once();
});

test('the retry imports the open request of an order and tells apart not found, nothing for aw, an unreadable store and a channel without location', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-retry-answers');
    shopifyPortfolioFor($this, $shopifyUser);
    $channel = $shopifyUser->customerSalesChannel;

    ShopifyFake::fake(['getFulfilmentOrder' => ShopifyFake::graphql(['order' => shopifyPolledOrder('gid://shopify/Order/5042', [
        shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6042', 'OPEN', 'UNSUBMITTED', 'gid://shopify/Location/9999'),
    ])])]);
    $result = RetryOrderImport::run($channel, '5042', true);
    expect($result['status'])->toBe(OrderImportRetryStatusEnum::FAILED)
        ->and($result['message'])->toContain('nothing AW can import');

    ShopifyFake::fake(['getFulfilmentOrder' => ShopifyFake::graphql(['order' => null])]);
    expect(RetryOrderImport::run($channel, '5099', true)['status'])->toBe(OrderImportRetryStatusEnum::NOT_FOUND_ON_PLATFORM);

    ShopifyFake::fake(['getFulfilmentOrder' => Http::response('', 500)]);
    $result = RetryOrderImport::run($channel, '5099', true);
    expect($result['status'])->toBe(OrderImportRetryStatusEnum::FAILED)
        ->and($result['message'])->toContain('Could not read the order from the channel');

    $orderWithBoth = shopifyPolledOrder('gid://shopify/Order/5048', [
        shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6047', 'IN_PROGRESS', 'ACCEPTED'),
        shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6048', 'OPEN', 'SUBMITTED'),
    ]);
    ShopifyFake::fake(['getFulfilmentOrder' => ShopifyFake::graphql(['order' => $orderWithBoth], [['message' => 'Access denied for customer field.']])]);
    expect(RetryOrderImport::run($channel, '5048')['status'])->toBe(OrderImportRetryStatusEnum::READY_TO_IMPORT);

    ShopifyFake::fake([
        'getFulfilmentOrder'       => ShopifyFake::graphql(['order' => $orderWithBoth]),
        'acceptFulfillmentRequest' => shopifyAcceptReply(),
    ]);
    $result = RetryOrderImport::run($channel, '5048', true);
    expect($result['status'])->toBe(OrderImportRetryStatusEnum::IMPORTED)
        ->and($result['order']->platform_order_id)->toBe('gid://shopify/FulfillmentOrder/6048')
        ->and(ShopifyFake::calls('acceptFulfillmentRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6048');

    ShopifyFake::fake(['getFulfilmentOrder' => ShopifyFake::graphql(['order' => shopifyPolledOrder('gid://shopify/Order/5055', [
        shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6055', 'OPEN', 'SUBMITTED', lineItems: [
            ['lineItem' => ['variant' => ['id' => 'gid://shopify/ProductVariant/8001'], 'product' => ['id' => 'gid://shopify/Product/7999']]],
            shopifyForeignLineItem(),
        ]),
    ])])]);
    foreach ([false, true] as $import) {
        $result = RetryOrderImport::run($channel, '5055', $import);
        expect($result['status'])->toBe(OrderImportRetryStatusEnum::FAILED)
            ->and($result['message'])->toContain('not-ours are not in this channel portfolio');
    }
    expect($channel->orders()->where('platform_order_id', 'gid://shopify/FulfillmentOrder/6055')->exists())->toBeFalse()
        ->and($channel->portfolios()->first()->platform_product_id)->toBe('gid://shopify/Product/7001');

    ShopifyFake::fake(['getFulfilmentOrder' => ShopifyFake::graphql(['order' => shopifyPolledOrder('gid://shopify/Order/5056', [
        shopifyPolledFulfilmentOrder('gid://shopify/FulfillmentOrder/6056', 'IN_PROGRESS', 'ACCEPTED', lineItems: [[], shopifyForeignLineItem()]),
    ])])]);
    $result = RetryOrderImport::run($channel, '5056', true);
    expect($result['status'])->toBe(OrderImportRetryStatusEnum::IMPORTED)
        ->and($result['order']->transactions()->count())->toBe(1);

    $shopifyUser->update(['shopify_location_id' => null]);
    $result = RetryOrderImport::run($channel->fresh(), '5050', true);
    expect($result['status'])->toBe(OrderImportRetryStatusEnum::FAILED)
        ->and($result['message'])->toContain('no AW location in Shopify')
        ->and(fn () => FetchShopifyOrdersFromApi::run($shopifyUser->refresh()))->toThrow(Exception::class, 'no AW location in Shopify');
});

test('dispatching sends the fulfilment to shopify with the tracking of the delivery note and a refusal never blocks the dispatch', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-fulfil');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6040'])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6040')->firstOrFail();

    $deliveryNote = StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Royal Mail', 'trade_as' => 'Royal Mail']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'RM123']);
    $deliveryNote->shipments()->first()->update(['tracking_urls' => ['https://track.example/RM123']]);

    ShopifyFake::fake([
        'fulfillmentCreate' => ShopifyFake::graphql(['fulfillmentCreate' => ['fulfillment' => ['id' => 'gid://shopify/Fulfillment/1'], 'userErrors' => []]]),
    ]);
    FulfillOrderToShopify::run($order, $deliveryNote->refresh());

    $variables = ShopifyFake::calls('fulfillmentCreate')[0]['variables'];
    expect($variables['fulfillment']['lineItemsByFulfillmentOrder'])->toBe([['fulfillmentOrderId' => 'gid://shopify/FulfillmentOrder/6040']])
        ->and($variables['fulfillment']['notifyCustomer'])->toBeTrue()
        ->and($variables['fulfillment']['trackingInfo'])->toBe(['numbers' => ['RM123'], 'company' => 'Royal Mail', 'urls' => ['https://track.example/RM123']])
        ->and($variables['message'])->toBe('Shipper: Royal Mail, RM123');

    $shipper->update(['name' => 'CTT', 'trade_as' => 'CTT', 'api_shipper' => 'ctt-es']);
    $deliveryNote->shipments()->first()->update(['tracking_urls' => []]);
    ShopifyFake::fake([
        'fulfillmentCreate' => ShopifyFake::graphql(['fulfillmentCreate' => ['fulfillment' => ['id' => 'gid://shopify/Fulfillment/2'], 'userErrors' => []]]),
    ]);
    FulfillOrderToShopify::run($order, $deliveryNote->refresh());
    expect(ShopifyFake::calls('fulfillmentCreate')[0]['variables']['fulfillment']['trackingInfo'])
        ->toBe(['numbers' => ['RM123'], 'company' => 'CTT Express', 'urls' => ['https://www.cttexpress.com/localizador-de-envios/?sc=RM123']]);

    ShopifyFake::fake([
        'fulfillmentCreate' => ShopifyFake::graphql(['fulfillmentCreate' => ['fulfillment' => null, 'userErrors' => [['field' => ['fulfillment'], 'message' => 'Fulfillment order is already fulfilled']]]]),
    ]);
    FulfillOrderToShopify::run($order, $deliveryNote);
    expect(ShopifyFake::calls('fulfillmentCreate'))->toHaveCount(1);
});

test('a gls spain parcel reported delivered marks the shopify fulfilment delivered, once', function () {
    Queue::fake();
    config(['app.sandbox.shipper_gls_es_token' => 'test-uid']);
    $shopifyUser = shopifyOrderChannel($this, 'orders-delivered');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6045'])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6045')->firstOrFail();

    $deliveryNote = StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'GL'.Str::random(4), 'name' => 'General Logistics Systems', 'trade_as' => 'GLS']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => '61292316529405']);
    $shipper->update(['api_shipper' => 'gls-es']);
    $shipment = $deliveryNote->shipments()->first();
    $shipment->update(['trackings' => ['Z7A26XIW'], 'data' => ['codbarras' => '61292316529405']]);

    $glsReply = fn (string $code, string $status, string $pod) => Http::response(
        '<?xml version="1.0" encoding="utf-8"?><expediciones><exp><codestado>'.$code.'</codestado><estado>'.$status.'</estado><pod>'.$pod.'</pod><codbar>61292316529405</codbar></exp></expediciones>'
    );
    $deliveredAt = now()->subHours(2)->startOfMinute();
    $notFound    = Http::response('<?xml version="1.0" encoding="utf-8"?><expediciones></expediciones>');
    ShopifyFake::fake(['POST GetExpCli' => Http::sequence()
        ->pushResponse($notFound)
        ->pushResponse($glsReply('6', 'EN REPARTO', ''))
        ->pushResponse($notFound)
        ->pushResponse($glsReply('7', 'ENTREGADO', $deliveredAt->copy()->setTimezone('Europe/Madrid')->format('d/m/Y H:i:s')))]);

    TrackGlsEsShipment::run($shipment->refresh());
    expect($shipment->refresh()->delivered_at)->toBeNull()
        ->and($shipment->carrier_status)->toBe('EN REPARTO')
        ->and($shipment->tracked_at)->not->toBeNull();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/b2b.asmx/GetExpCli') && $request['codigo'] === 'Z7A26XIW' && $request['uid'] === 'test-uid');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/b2b.asmx/GetExpCli') && $request['codigo'] === '61292316529405');
    MarkShopifyFulfilmentDelivered::assertNotPushed();

    TrackGlsEsShipment::run($shipment);
    expect($shipment->refresh()->delivered_at->utc()->toDateTimeString())->toBe($deliveredAt->copy()->utc()->toDateTimeString())
        ->and($shipment->carrier_status)->toBe('ENTREGADO');
    MarkShopifyFulfilmentDelivered::assertPushed(1);

    $shipment->update(['delivered_at' => null, 'carrier_status' => null]);
    ShopifyFake::fake(['POST GetExpCli' => Http::response('<?xml version="1.0" encoding="utf-8"?><expediciones><Error>Servicio no disponible en este momento</Error></expediciones>')]);
    expect(fn () => TrackGlsEsShipment::run($shipment->refresh()))->toThrow(RuntimeException::class, 'Servicio no disponible')
        ->and($shipment->refresh()->carrier_status)->toBeNull();

    ShopifyFake::fake(['POST GetExpCli' => $glsReply('7', 'ENTREGADO', now('Europe/Madrid')->subDays(3)->format('d/m/Y H:i:s'))]);
    TrackGlsEsShipment::run($shipment->refresh());
    expect($shipment->refresh()->delivered_at->lt(now()->subDays(2)))->toBeTrue();
    MarkShopifyFulfilmentDelivered::assertPushed(1);

    $shipment->update(['delivered_at' => null, 'trackings' => ['Z7A26XIW', 'Z7A26XIX'], 'data' => ['codbarras' => '61292316529405', 'one_expedition' => true]]);
    $olderDelivery = $glsReply('7', 'ENTREGADO', now('Europe/Madrid')->subDays(3)->format('d/m/Y H:i:s'));
    ShopifyFake::fake(['POST GetExpCli' => Http::sequence()->pushResponse($olderDelivery)->pushResponse($glsReply('6', 'EN REPARTO', ''))]);
    TrackGlsEsShipment::run($shipment->refresh());
    expect($shipment->refresh()->delivered_at)->not->toBeNull();
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/b2b.asmx/GetExpCli') && $request['codigo'] === 'Z7A26XIX');
    $shipment->update(['trackings' => ['Z7A26XIW'], 'data' => ['codbarras' => '61292316529405']]);

    $shipment->update(['delivered_at' => $deliveredAt]);

    ShopifyFake::fake([
        'fulfilmentOrderFulfillments' => ShopifyFake::graphql(['fulfillmentOrder' => ['fulfillments' => ['nodes' => [
            ['id' => 'gid://shopify/Fulfillment/71', 'status' => 'SUCCESS', 'displayStatus' => 'IN_TRANSIT'],
            ['id' => 'gid://shopify/Fulfillment/72', 'status' => 'SUCCESS', 'displayStatus' => 'DELIVERED'],
            ['id' => 'gid://shopify/Fulfillment/73', 'status' => 'CANCELLED', 'displayStatus' => 'CANCELED'],
        ]]]]),
        'fulfillmentEventCreate' => ShopifyFake::graphql(['fulfillmentEventCreate' => ['fulfillmentEvent' => ['id' => 'gid://shopify/FulfillmentEvent/1'], 'userErrors' => []]]),
    ]);
    expect(MarkShopifyFulfilmentDelivered::run($order, $shipment->delivered_at))->toBe(['gid://shopify/Fulfillment/71'])
        ->and(ShopifyFake::calls('fulfilmentOrderFulfillments')[0]['variables'])->toBe(['id' => 'gid://shopify/FulfillmentOrder/6045'])
        ->and(ShopifyFake::calls('fulfillmentEventCreate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('fulfillmentEventCreate')[0]['variables']['fulfillmentEvent'])->toBe([
            'fulfillmentId' => 'gid://shopify/Fulfillment/71',
            'status'        => 'DELIVERED',
            'happenedAt'    => $shipment->delivered_at->toIso8601String(),
        ]);

    ShopifyFake::fake(['fulfillmentEventCreate' => ShopifyFake::graphql(['fulfillmentEventCreate' => ['fulfillmentEvent' => null, 'userErrors' => [['field' => ['fulfillmentId'], 'message' => 'Fulfillment not found']]]]),
        'fulfilmentOrderFulfillments' => ShopifyFake::graphql(['fulfillmentOrder' => ['fulfillments' => ['nodes' => [['id' => 'gid://shopify/Fulfillment/71', 'status' => 'SUCCESS', 'displayStatus' => 'IN_TRANSIT']]]]]),
    ]);
    expect(fn () => MarkShopifyFulfilmentDelivered::run($order, $shipment->delivered_at))->toThrow(RuntimeException::class, 'Fulfillment not found');
});

test('closing and cancelling a fulfilment order in shopify send the fulfilment order id and refuse to sync a live order', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-close');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6050'])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6050')->firstOrFail();

    ShopifyFake::fake([
        'fulfillmentOrderState'  => ShopifyFake::graphql(['fulfillmentOrder' => ['id' => 'gid://shopify/FulfillmentOrder/6050', 'status' => 'IN_PROGRESS', 'requestStatus' => 'ACCEPTED']]),
        'fulfillmentOrderClose'  => ShopifyFake::graphql(['fulfillmentOrderClose' => ['fulfillmentOrder' => ['id' => 'gid://shopify/FulfillmentOrder/6050', 'status' => 'INCOMPLETE', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
        'fulfillmentOrderCancel' => ShopifyFake::graphql(['fulfillmentOrderCancel' => ['fulfillmentOrder' => null, 'userErrors' => [['field' => ['id'], 'message' => 'Cannot cancel a closed fulfillment order']]]]),
    ]);

    expect(fn () => SyncOrderCancellationToShopify::run($order))->toThrow(ValidationException::class);

    $order->update(['state' => OrderStateEnum::CANCELLED]);
    SyncOrderCancellationToShopify::run($order->refresh());
    expect(ShopifyFake::calls('fulfillmentOrderClose')[0]['variables'])->toBe(['id' => 'gid://shopify/FulfillmentOrder/6050']);

    expect(fn () => CancelFulfillOrderToShopify::run($order))->toThrow(ValidationException::class, 'closed fulfillment order');

    expect($order->refresh()->data['shopify_fulfilment_order'])->toMatchArray(['status' => 'IN_PROGRESS', 'request_status' => 'ACCEPTED', 'action' => 'close']);

    $readReply = fn (string $status, string $requestStatus) => ShopifyFake::graphql(['fulfillmentOrder' => ['id' => 'gid://shopify/FulfillmentOrder/6050', 'status' => $status, 'requestStatus' => $requestStatus]]);
    $rejectReply = ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'CLOSED', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]);

    ShopifyFake::fake(['fulfillmentOrderState' => $readReply('OPEN', 'SUBMITTED'), 'rejectFulfillmentRequest' => $rejectReply]);
    CloseFulfillOrderToShopify::run($order);
    expect(ShopifyFake::calls('rejectFulfillmentRequest'))->toHaveCount(1)
        ->and(ShopifyFake::calls('rejectFulfillmentRequest')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentOrder/6050')
        ->and(ShopifyFake::calls('fulfillmentOrderClose'))->toHaveCount(0)
        ->and($order->refresh()->data['shopify_fulfilment_order'])->toMatchArray(['status' => 'OPEN', 'request_status' => 'SUBMITTED', 'action' => 'reject']);

    ShopifyFake::fake(['fulfillmentOrderState' => $readReply('IN_PROGRESS', 'CANCELLATION_REQUESTED'), 'acceptCancellationRequest' => ShopifyFake::graphql(['fulfillmentOrderAcceptCancellationRequest' => ['fulfillmentOrder' => null, 'userErrors' => []]])]);
    CloseFulfillOrderToShopify::run($order);
    expect(ShopifyFake::calls('acceptCancellationRequest'))->toHaveCount(1)
        ->and(ShopifyFake::calls('fulfillmentOrderClose'))->toHaveCount(0)
        ->and($order->refresh()->data['shopify_fulfilment_order']['action'])->toBe('accept_cancellation');

    ShopifyFake::fake(['fulfillmentOrderState' => $readReply('IN_PROGRESS', 'CANCELLATION_REQUESTED'), 'acceptCancellationRequest' => ShopifyFake::graphql(['fulfillmentOrderAcceptCancellationRequest' => ['fulfillmentOrder' => null, 'userErrors' => [['field' => ['id'], 'message' => 'No cancellation request']]]])]);
    expect(fn () => CloseFulfillOrderToShopify::run($order))->toThrow(ValidationException::class, 'cancellation request');

    foreach (['INCOMPLETE', 'CLOSED'] as $closedStatus) {
        ShopifyFake::fake(['fulfillmentOrderState' => $readReply($closedStatus, 'ACCEPTED')]);
        CloseFulfillOrderToShopify::run($order);
        expect(ShopifyFake::calls('fulfillmentOrderClose'))->toHaveCount(0)
            ->and(ShopifyFake::calls('rejectFulfillmentRequest'))->toHaveCount(0)
            ->and($order->refresh()->data['shopify_fulfilment_order'])->toMatchArray(['status' => $closedStatus, 'action' => 'none']);
    }

    ShopifyFake::fake(['fulfillmentOrderState' => ShopifyFake::graphql(['fulfillmentOrder' => null])]);
    expect(fn () => CloseFulfillOrderToShopify::run($order))->toThrow(ValidationException::class, 'could not find the fulfilment order');

    ShopifyFake::fake(['fulfillmentOrderState' => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]])]);
    expect(fn () => CloseFulfillOrderToShopify::run($order))->toThrow(ValidationException::class, 'Throttled');
});

test('a throttled shopify reply is retried after the wait shopify asks for', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-throttle');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => Http::sequence()
            ->push(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]], 'extensions' => ['cost' => ['requestedQueryCost' => 120, 'throttleStatus' => ['currentlyAvailable' => 20, 'restoreRate' => 100]]]])
            ->push(shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6060'])])),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);

    $started = microtime(true);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

    expect(ShopifyFake::calls('assignedFulfillmentOrders'))->toHaveCount(2)
        ->and(microtime(true) - $started)->toBeGreaterThan(0.9)
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6060')->exists())->toBeTrue();

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    expect(ShopifyFake::calls('assignedFulfillmentOrders'))->toHaveCount(3);
});

function shopifyShopReply(array $fulfilmentServices, string $name = 'Ada Store'): array
{
    return ShopifyFake::graphql(['shop' => [
        'id'                  => 'gid://shopify/Shop/100',
        'name'                => $name,
        'email'               => 'owner@example.com',
        'url'                 => 'https://ada.example',
        'myshopifyDomain'     => 'ada.myshopify.com',
        'description'         => null,
        'fulfillmentServices' => $fulfilmentServices,
        'billingAddress'      => ['company_name' => 'Ada Ltd', 'address_line_1' => '1 Road', 'address_line_2' => null, 'locality' => 'London', 'administrative_area' => null, 'postal_code' => 'N1', 'country_code' => 'GB'],
    ]]);
}

function shopifyFulfilmentServiceNode(string $id, string $name, string $locationId, string $createdAt = '2026-01-01T00:00:00Z', ?string $callbackUrl = null): array
{
    return [
        'id'                  => $id,
        'serviceName'         => $name,
        'inventoryManagement' => true,
        'callbackUrl'         => $callbackUrl ?? 'https://app.example/webhooks/shopify/1',
        'type'                => 'THIRD_PARTY',
        'location'            => ['id' => $locationId, 'name' => $name, 'createdAt' => $createdAt, 'isActive' => true, 'fulfillsOnlineOrders' => true, 'address' => []],
    ];
}

function shopifyStaleStockNode(int $id, bool $alsoAtLiveLocation, int $committed = 0): array
{
    return [
        'id'         => 'gid://shopify/InventoryLevel/'.$id,
        'quantities' => [['quantity' => $committed]],
        'item'       => ['inventoryLevel' => $alsoAtLiveLocation ? ['id' => 'gid://shopify/InventoryLevel/9'.$id] : null],
    ];
}

function aikuCallbackFor(ShopifyUser $shopifyUser): string
{
    return 'https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id;
}

test('creating the fulfilment service names it after the channel, learns its location and switches the channel live', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'service-create');
    $shopifyUser->update(['shopify_location_id' => null, 'shopify_fulfilment_service_id' => null]);
    $channel     = $shopifyUser->customerSalesChannel;
    $serviceName = 'aiku-'.$this->shop->slug.' ('.$channel->slug.')';

    ShopifyFake::fake([
        'fulfillmentServiceCreate' => ShopifyFake::graphql(['fulfillmentServiceCreate' => ['fulfillmentService' => ['id' => 'gid://shopify/FulfillmentService/700', 'serviceName' => $serviceName, 'callbackUrl' => 'x', 'inventoryManagement' => true, 'trackingSupport' => false, 'fulfillmentOrdersOptIn' => true], 'userErrors' => []]]),
        'shop'                     => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/1', 'Other App', 'gid://shopify/Location/1'),
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/700', $serviceName, 'gid://shopify/Location/1700'),
        ]),
        'locationEdit'             => ShopifyFake::graphql(['locationEdit' => ['location' => ['id' => 'gid://shopify/Location/1700', 'name' => $serviceName, 'address' => []], 'userErrors' => []]]),
    ]);

    [$ok, $service] = StoreFulfilmentService::run($channel);

    $create = ShopifyFake::calls('fulfillmentServiceCreate')[0]['variables'];
    expect($ok)->toBeTrue()
        ->and($service['id'])->toBe('gid://shopify/FulfillmentService/700')
        ->and($create['name'])->toBe($serviceName)
        ->and($create['callbackUrl'])->toBe('https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id)
        ->and($create['inventoryManagement'])->toBeTrue()
        ->and(ShopifyFake::calls('locationEdit')[0]['variables']['id'])->toBe('gid://shopify/Location/1700');

    $channel->refresh();
    $shopifyUser->refresh();
    expect($channel->platform_status)->toBeTrue()
        ->and($channel->exist_in_platform)->toBeTrue()
        ->and($channel->can_connect_to_platform)->toBeTrue()
        ->and($channel->name)->toBe('Ada Store')
        ->and($shopifyUser->shopify_fulfilment_service_id)->toBe('gid://shopify/FulfillmentService/700')
        ->and($shopifyUser->shopify_location_id)->toBe('gid://shopify/Location/1700')
        ->and($shopifyUser->shopify_shop_id)->toBe('gid://shopify/Shop/100')
        ->and($shopifyUser->data['shop']['company_name'])->toBe('Ada Ltd');

    ShopifyFake::fake([
        'fulfillmentServiceCreate' => ShopifyFake::graphql(['fulfillmentServiceCreate' => ['fulfillmentService' => null, 'userErrors' => [['field' => ['name'], 'message' => 'has already been taken']]]]),
    ]);
    [$ok, $message] = StoreFulfilmentService::run($channel);
    expect($ok)->toBeFalse()->and($message)->toContain('already been taken');
});

test('a store that cannot be read keeps the channel name and only marks it unreachable', function () {
    $shopifyUser = shopifyOrderChannel($this, 'service-unreachable');
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['name' => 'Kept Name', 'platform_status' => true, 'can_connect_to_platform' => true]);

    ShopifyFake::fake(['shop' => Http::response(['errors' => 'Invalid API key or access token'], 401)]);

    CheckShopifyChannel::run($channel);
    $channel->refresh();

    expect($channel->name)->toBe('Kept Name')
        ->and($channel->can_connect_to_platform)->toBeFalse()
        ->and($channel->platform_status)->toBeFalse();
});

test('deleting all fulfilment services only touches aiku services and adopting keeps the oldest one', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'service-adopt');
    $channel     = $shopifyUser->customerSalesChannel;
    $serviceName = 'aiku-'.$this->shop->slug.' ('.$channel->slug.')';
    $shopifyUser->update(['shopify_fulfilment_service_id' => 'gid://shopify/FulfillmentService/new']);

    $services = [
        shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/manual', 'Manual', 'gid://shopify/Location/1', '2024-01-01T00:00:00Z'),
        shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/new', $serviceName.'-1', 'gid://shopify/Location/3', '2026-08-30T00:00:00Z'),
        shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/old', $serviceName, 'gid://shopify/Location/2', '2025-09-23T00:00:00Z'),
    ];

    ShopifyFake::fake([
        'shop'                     => shopifyShopReply($services),
        'fulfillmentServiceDelete' => fn (array $variables) => ShopifyFake::graphql(['fulfillmentServiceDelete' => ['deletedId' => $variables['id'], 'userErrors' => []]]),
    ]);

    [$ok, $results] = DeleteAllFulfilmentServices::run($channel);
    expect($ok)->toBeTrue()
        ->and(collect($results)->pluck('id')->all())->toBe(['gid://shopify/FulfillmentService/new', 'gid://shopify/FulfillmentService/old'])
        ->and(collect(ShopifyFake::calls('fulfillmentServiceDelete'))->pluck('variables.id')->all())->not->toContain('gid://shopify/FulfillmentService/manual');

    ShopifyFake::fake([
        'shop'                     => shopifyShopReply($services),
        'fulfillmentServiceUpdate' => ShopifyFake::graphql(['fulfillmentServiceUpdate' => ['fulfillmentService' => ['id' => 'gid://shopify/FulfillmentService/old', 'serviceName' => $serviceName, 'callbackUrl' => 'x'], 'userErrors' => []]]),
        'fulfillmentServiceDelete' => fn (array $variables) => ShopifyFake::graphql(['fulfillmentServiceDelete' => ['deletedId' => $variables['id'], 'userErrors' => []]]),
    ]);

    [$ok, $plan] = AdoptShopifyFulfilmentService::run($channel, true);
    expect($ok)->toBeTrue()->and($plan)->toContain('adopt '.$serviceName)->and(ShopifyFake::calls('fulfillmentServiceUpdate'))->toBe([]);

    [$ok] = AdoptShopifyFulfilmentService::run($channel);
    $shopifyUser->refresh();
    expect($ok)->toBeTrue()
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentService/old')
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate')[0]['variables']['name'])->toBe($serviceName)
        ->and(ShopifyFake::calls('fulfillmentServiceDelete')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentService/new')
        ->and($shopifyUser->shopify_fulfilment_service_id)->toBe('gid://shopify/FulfillmentService/old')
        ->and($shopifyUser->shopify_location_id)->toBe('gid://shopify/Location/2');
    CheckShopifyPortfolios::assertPushed();
});

test('reconnecting a shop adopts an aiku fulfilment service abandoned by an earlier channel generation instead of leaving it and creating a new one', function () {
    Queue::fake();
    $oldShopifyUser = shopifyOrderChannel($this, 'reconnect-stale');
    $customer       = $oldShopifyUser->customer;
    $channel        = $oldShopifyUser->customerSalesChannel;
    $oldServiceName = 'aiku-'.$this->shop->slug.' (an-earlier-channel-generation)';
    $oldShopifyUser->delete();

    ShopifyFake::fake([
        'shop'                     => shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', $oldServiceName, 'gid://shopify/Location/1001', '2025-06-01T00:00:00Z')]),
        'fulfillmentServiceUpdate' => ShopifyFake::graphql(['fulfillmentServiceUpdate' => ['fulfillmentService' => ['id' => 'gid://shopify/FulfillmentService/501', 'serviceName' => $oldServiceName, 'callbackUrl' => 'x'], 'userErrors' => []]]),
    ]);

    $newShopifyUser = ClaimShopifyUser::make()->handle($customer, 'reconnect-stale.'.config('shopify-app.my_shopify_domain'));

    expect($newShopifyUser->id)->not->toBe($oldShopifyUser->id)
        ->and($newShopifyUser->customer_sales_channel_id)->toBe($channel->id)
        ->and(ShopifyFake::calls('fulfillmentServiceCreate'))->toBe([])
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentService/501')
        ->and($newShopifyUser->refresh()->shopify_fulfilment_service_id)->toBe('gid://shopify/FulfillmentService/501')
        ->and($newShopifyUser->shopify_location_id)->toBe('gid://shopify/Location/1001');

    CheckShopifyPortfolios::assertPushed();
    RemoveStaleShopifyFulfilmentLocations::assertPushed();
});

test('reconnecting a shop with no earlier aiku fulfilment service on the store still creates one', function () {
    Queue::fake();
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $created  = null;

    ShopifyFake::fake([
        'shop'                     => function () use (&$created) {
            return shopifyShopReply($created ? [$created] : []);
        },
        'fulfillmentServiceCreate' => function (array $variables) use (&$created) {
            $created = shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/900', $variables['name'], 'gid://shopify/Location/1900');

            return ShopifyFake::graphql(['fulfillmentServiceCreate' => ['fulfillmentService' => ['id' => $created['id'], 'serviceName' => $variables['name'], 'callbackUrl' => $variables['callbackUrl'], 'inventoryManagement' => true, 'trackingSupport' => false, 'fulfillmentOrdersOptIn' => true], 'userErrors' => []]]);
        },
        'locationEdit'             => ShopifyFake::graphql(['locationEdit' => ['location' => ['id' => 'gid://shopify/Location/1900', 'name' => 'x', 'address' => []], 'userErrors' => []]]),
    ]);

    $shopifyUser = ClaimShopifyUser::make()->handle($customer, 'reconnect-fresh.'.config('shopify-app.my_shopify_domain'));

    expect(ShopifyFake::calls('fulfillmentServiceCreate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate'))->toBe([])
        ->and($shopifyUser->refresh()->shopify_fulfilment_service_id)->toBe('gid://shopify/FulfillmentService/900')
        ->and($shopifyUser->shopify_location_id)->toBe('gid://shopify/Location/1900');
});

test('reconnecting onto a reused channel re-points its same-named service at the fresh login instead of leaving the dead callback', function () {
    Queue::fake();
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    ShopifyFake::fake([
        'shop'                     => function () use ($customer) {
            $channel = $customer->customerSalesChannels()->first();

            return shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/801', GetFulfilmentServiceName::run($channel), 'gid://shopify/Location/1801', callbackUrl: 'https://'.config('app.domain').'/webhooks/shopify/999999')]);
        },
        'fulfillmentServiceUpdate' => ShopifyFake::graphql(['fulfillmentServiceUpdate' => ['fulfillmentService' => ['id' => 'gid://shopify/FulfillmentService/801', 'serviceName' => 'x', 'callbackUrl' => 'x'], 'userErrors' => []]]),
    ]);

    $shopifyUser = ClaimShopifyUser::make()->handle($customer, 'reconnect-exact.'.config('shopify-app.my_shopify_domain'));

    expect(ShopifyFake::calls('fulfillmentServiceCreate'))->toBe([])
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentService/801')
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate')[0]['variables']['callbackUrl'])->toBe(aikuCallbackFor($shopifyUser))
        ->and($shopifyUser->refresh()->shopify_fulfilment_service_id)->toBe('gid://shopify/FulfillmentService/801')
        ->and($shopifyUser->shopify_location_id)->toBe('gid://shopify/Location/1801');
    RemoveStaleShopifyFulfilmentLocations::assertPushed();
});

test('reconnecting onto a reused channel whose service already answers to the live login touches nothing', function () {
    Queue::fake();
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    ShopifyFake::fake([
        'shop' => function () use ($customer) {
            $channel = $customer->customerSalesChannels()->first();

            return shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/801', GetFulfilmentServiceName::run($channel), 'gid://shopify/Location/1801', callbackUrl: 'https://'.config('app.domain').'/webhooks/shopify/'.$channel->platform_user_id)]);
        },
    ]);

    $shopifyUser = ClaimShopifyUser::make()->handle($customer, 'reconnect-settled.'.config('shopify-app.my_shopify_domain'));

    expect(ShopifyFake::calls('fulfillmentServiceCreate'))->toBe([])
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate'))->toBe([])
        ->and($shopifyUser->refresh()->shopify_fulfilment_service_id)->toBe('gid://shopify/FulfillmentService/801');
    RemoveStaleShopifyFulfilmentLocations::assertPushed();
});

test('the stale location sweep removes an abandoned aiku fulfilment service with no open orders, keeping the live one', function () {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-clean');
    $channel     = $shopifyUser->customerSalesChannel;

    ShopifyFake::fake([
        'shop'                     => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', 'aiku-'.$this->shop->slug.' (current)', 'gid://shopify/Location/1001', callbackUrl: aikuCallbackFor($shopifyUser)),
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/499', 'aiku-'.$this->shop->slug.' (abandoned)', 'gid://shopify/Location/999'),
        ]),
        'staleLocationOrders'      => ShopifyFake::graphql(['fulfillmentOrders' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]]]),
        'fulfillmentServiceDelete' => fn (array $variables) => ShopifyFake::graphql(['fulfillmentServiceDelete' => ['deletedId' => $variables['id'], 'userErrors' => []]]),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($channel, false);

    expect($ok)->toBeTrue()
        ->and($report)->toHaveCount(1)
        ->and($report[0]['id'])->toBe('gid://shopify/FulfillmentService/499')
        ->and($report[0]['action'])->toBe('deleted')
        ->and(ShopifyFake::calls('fulfillmentServiceDelete'))->toHaveCount(1)
        ->and(ShopifyFake::calls('fulfillmentServiceDelete')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentService/499')
        ->and(ShopifyFake::calls('fulfillmentServiceDelete')[0]['variables']['inventoryAction'])->toBe('DELETE')
        ->and(ShopifyFake::calls('staleLocationOrders')[0]['variables']['query'])->toBe('assigned_location_id:999');
});

test('the stale location sweep re-points a live service whose callback holds a retired login instead of deleting it', function () {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-repoint');
    $channel     = $shopifyUser->customerSalesChannel;

    ShopifyFake::fake([
        'shop'                     => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', 'aiku-'.$this->shop->slug.' (current)', 'gid://shopify/Location/1001', callbackUrl: 'https://'.config('app.domain').'/webhooks/shopify/999999'),
        ]),
        'fulfillmentServiceUpdate' => ShopifyFake::graphql(['fulfillmentServiceUpdate' => ['fulfillmentService' => ['id' => 'gid://shopify/FulfillmentService/501', 'serviceName' => 'x', 'callbackUrl' => 'x'], 'userErrors' => []]]),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($channel, false);

    expect($ok)->toBeTrue()
        ->and($report)->toHaveCount(1)
        ->and($report[0]['action'])->toBe('re-pointed')
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentService/501')
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate')[0]['variables']['callbackUrl'])->toBe(aikuCallbackFor($shopifyUser))
        ->and(ShopifyFake::calls('fulfillmentServiceDelete'))->toBe([]);
});

test('the stale location sweep skips an abandoned aiku fulfilment service that still has an order open there', function () {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-open-order');
    $channel     = $shopifyUser->customerSalesChannel;

    ShopifyFake::fake([
        'shop'                => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', 'aiku-'.$this->shop->slug.' (current)', 'gid://shopify/Location/1001', callbackUrl: aikuCallbackFor($shopifyUser)),
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/498', 'aiku-'.$this->shop->slug.' (stuck)', 'gid://shopify/Location/998'),
        ]),
        'staleLocationOrders' => ShopifyFake::graphql(['fulfillmentOrders' => [
            'nodes'    => [['status' => 'OPEN', 'assignedLocation' => ['location' => ['id' => 'gid://shopify/Location/998']]]],
            'pageInfo' => ['hasNextPage' => false],
        ]]),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($channel, false);

    expect($ok)->toBeTrue()
        ->and($report[0]['action'])->toBe('skipped')
        ->and($report[0]['reason'])->toContain('1 order')
        ->and(ShopifyFake::calls('fulfillmentServiceDelete'))->toBe([]);
});

test('the stale location sweep is a dry run by default, deletes nothing, and refuses a login with no service of its own', function () {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-dry-run');
    $channel     = $shopifyUser->customerSalesChannel;

    ShopifyFake::fake([
        'shop'                => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', 'aiku-'.$this->shop->slug.' (current)', 'gid://shopify/Location/1001', callbackUrl: 'https://'.config('app.domain').'/webhooks/shopify/999999'),
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/497', 'aiku-'.$this->shop->slug.' (abandoned)', 'gid://shopify/Location/997'),
        ]),
        'staleLocationOrders' => ShopifyFake::graphql(['fulfillmentOrders' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]]]),
        'staleLocationStock'  => ShopifyFake::graphql(['location' => ['inventoryLevels' => [
            'nodes'    => [shopifyStaleStockNode(1, false), shopifyStaleStockNode(2, true)],
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
        ]]]),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($channel);

    expect($report[0]['action'])->toBe('would re-point')
        ->and($report[0]['id'])->toBe('gid://shopify/FulfillmentService/501')
        ->and($report[1]['action'])->toBe('would delete')
        ->and($report[1]['id'])->toBe('gid://shopify/FulfillmentService/497')
        ->and($report[1]['reason'])->toContain('1 product(s) stocked only here')->toContain('1 product(s) also at the live location')
        ->and(ShopifyFake::calls('fulfillmentServiceDelete'))->toBe([])
        ->and(ShopifyFake::calls('fulfillmentServiceUpdate'))->toBe([]);

    $shopifyUser->update(['shopify_fulfilment_service_id' => null]);
    [$ok, $message] = RemoveStaleShopifyFulfilmentLocations::run($channel->refresh(), false);
    expect($ok)->toBeFalse()->and($message)->toContain('no fulfilment service of its own');
});

test('the stale location sweep leaves alone the service another live login still uses on the same store', function () {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-sibling');
    $sibling     = shopifyOrderChannel($this, 'sweep-sibling-second');
    $sibling->update(['shopify_fulfilment_service_id' => 'gid://shopify/FulfillmentService/496']);

    ShopifyFake::fake([
        'shop' => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', 'aiku-'.$this->shop->slug.' (current)', 'gid://shopify/Location/1001', callbackUrl: aikuCallbackFor($shopifyUser)),
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/496', 'aiku-'.$this->shop->slug.' (sibling)', 'gid://shopify/Location/996', callbackUrl: aikuCallbackFor($sibling)),
        ]),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($shopifyUser->customerSalesChannel, false);

    expect($ok)->toBeTrue()
        ->and($report[0]['action'])->toBe('skipped')
        ->and($report[0]['reason'])->toContain('Another live login')
        ->and(ShopifyFake::calls('fulfillmentServiceDelete'))->toBe([]);
});

test('the stale location sweep deletes nothing when the service of the live login is not on the store', function () {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-lost-current');

    ShopifyFake::fake([
        'shop' => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/495', 'aiku-'.$this->shop->slug.' (other)', 'gid://shopify/Location/995'),
        ]),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($shopifyUser->customerSalesChannel, false);

    expect($ok)->toBeFalse()
        ->and($message)->toContain('not on this store')
        ->and($report)->toBe([])
        ->and(ShopifyFake::calls('fulfillmentServiceDelete'))->toBe([]);
});

test('the stale location sweep skips a location with an order on hold, and a store with more open orders than it can read', function (array $orders, bool $hasNextPage, string $reason) {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-unsure-'.($hasNextPage ? 'pages' : 'hold'));

    ShopifyFake::fake([
        'shop'                => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', 'aiku-'.$this->shop->slug.' (current)', 'gid://shopify/Location/1001', callbackUrl: aikuCallbackFor($shopifyUser)),
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/494', 'aiku-'.$this->shop->slug.' (stuck)', 'gid://shopify/Location/994'),
        ]),
        'staleLocationOrders' => ShopifyFake::graphql(['fulfillmentOrders' => ['nodes' => $orders, 'pageInfo' => ['hasNextPage' => $hasNextPage]]]),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($shopifyUser->customerSalesChannel, false);

    expect($report[0]['action'])->toBe('skipped')
        ->and($report[0]['reason'])->toContain($reason)
        ->and(ShopifyFake::calls('fulfillmentServiceDelete'))->toBe([]);
})->with([
    'order on hold'    => [[['status' => 'ON_HOLD', 'assignedLocation' => ['location' => ['id' => 'gid://shopify/Location/994']]]], false, '1 order'],
    'more to read'     => [[], true, 'Could not check'],
]);

test('the stale location sweep takes products off a location Shopify refuses to delete, only those the live location also stocks', function (array $nodes, array $takenOff, string $action) {
    $shopifyUser = shopifyOrderChannel($this, 'sweep-earlier-install-'.count($nodes));

    ShopifyFake::fake([
        'shop'                     => shopifyShopReply([
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', 'aiku-'.$this->shop->slug.' (current)', 'gid://shopify/Location/1001', callbackUrl: aikuCallbackFor($shopifyUser)),
            shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/493', 'aiku-'.$this->shop->slug.' (earlier install)', 'gid://shopify/Location/993'),
        ]),
        'staleLocationOrders'      => ShopifyFake::graphql(['fulfillmentOrders' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]]]),
        'fulfillmentServiceDelete' => ShopifyFake::graphql(['fulfillmentServiceDelete' => ['deletedId' => null, 'userErrors' => [['field' => ['id'], 'message' => 'Fulfillment service could not be found.']]]]),
        'staleLocationStock'       => ShopifyFake::graphql(['location' => ['inventoryLevels' => ['nodes' => $nodes, 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]]]),
        'staleLocationTakeOff'     => fn (array $variables) => ShopifyFake::graphql(collect(array_values($variables))->mapWithKeys(fn ($id, $index) => ["product$index" => ['userErrors' => []]])->all()),
    ]);

    [$ok, $message, $report] = RemoveStaleShopifyFulfilmentLocations::run($shopifyUser->customerSalesChannel, false);

    expect($ok)->toBeTrue()
        ->and($report[0]['action'])->toBe($action)
        ->and($report[0]['reason'])->toContain(count($takenOff).' product(s) taken off')
        ->and(ShopifyFake::calls('staleLocationStock')[0]['variables'])->toMatchArray(['id' => 'gid://shopify/Location/993', 'liveLocationId' => 'gid://shopify/Location/1001'])
        ->and(array_values(ShopifyFake::calls('staleLocationTakeOff')[0]['variables']))->toBe($takenOff);
})->with([
    'some only there or promised to an order' => [fn () => [shopifyStaleStockNode(1, true), shopifyStaleStockNode(2, false), shopifyStaleStockNode(3, true, 1)], ['gid://shopify/InventoryLevel/1'], 'partly emptied'],
    'all at the live location too'            => [fn () => [shopifyStaleStockNode(1, true), shopifyStaleStockNode(2, true)], ['gid://shopify/InventoryLevel/1', 'gid://shopify/InventoryLevel/2'], 'emptied'],
]);

test('installing the app registers the uninstall webhook, reads the store and creates the fulfilment service', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'install-flow');
    $shopifyUser->update(['shopify_location_id' => null, 'shopify_fulfilment_service_id' => null]);
    $channel     = $shopifyUser->customerSalesChannel;
    $serviceName = 'aiku-'.$this->shop->slug.' ('.$channel->slug.')';

    ShopifyFake::fake([
        'webhookSubscriptionCreate' => fn (array $variables) => ShopifyFake::graphql(['webhookSubscriptionCreate' => ['webhookSubscription' => ['id' => 'gid://shopify/WebhookSubscription/1', 'topic' => $variables['topic'], 'endpoint' => ['__typename' => 'WebhookHttpEndpoint', 'callbackUrl' => $variables['webhookSubscription']['callbackUrl']], 'format' => 'JSON'], 'userErrors' => []]]),
        'shop'                      => Http::sequence()
            ->push(shopifyShopReply([]))
            ->push(shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/700', $serviceName, 'gid://shopify/Location/1700')]))
            ->push(shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/700', $serviceName, 'gid://shopify/Location/1700')])),
        'fulfillmentServiceCreate'  => ShopifyFake::graphql(['fulfillmentServiceCreate' => ['fulfillmentService' => ['id' => 'gid://shopify/FulfillmentService/700', 'serviceName' => $serviceName, 'callbackUrl' => 'x', 'inventoryManagement' => true, 'trackingSupport' => false, 'fulfillmentOrdersOptIn' => true], 'userErrors' => []]]),
        'locationEdit'              => ShopifyFake::graphql(['locationEdit' => ['location' => ['id' => 'gid://shopify/Location/1700', 'name' => $serviceName, 'address' => []], 'userErrors' => []]]),
    ]);

    (new ShopifyAppInstalledListener())->handle(new AppInstalledEvent(ShopId::fromNative($shopifyUser->id)));

    $webhook = ShopifyFake::calls('webhookSubscriptionCreate');
    expect($webhook)->toHaveCount(2)
        ->and(array_column(array_column($webhook, 'variables'), 'topic'))->toBe(['APP_UNINSTALLED', 'PRODUCTS_DELETE'])
        ->and($webhook[0]['variables']['webhookSubscription']['callbackUrl'])->toBe('https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id.'/app-uninstalled')
        ->and($channel->refresh()->platform_status)->toBeTrue()
        ->and($shopifyUser->refresh()->shopify_location_id)->toBe('gid://shopify/Location/1700');
});

test('uninstalling the app closes the channel, removes aiku webhooks and fulfilment service and retires the login', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'uninstall-flow');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'webhookSubscriptions'      => ShopifyFake::graphql(['webhookSubscriptions' => ['edges' => [['node' => ['id' => 'gid://shopify/WebhookSubscription/1', 'topic' => 'APP_UNINSTALLED', 'endpoint' => ['__typename' => 'WebhookHttpEndpoint', 'callbackUrl' => 'x']]]]]]),
        'webhookSubscriptionDelete' => fn (array $variables) => ShopifyFake::graphql(['webhookSubscriptionDelete' => ['deletedWebhookSubscriptionId' => $variables['id'], 'userErrors' => []]]),
        'fulfillmentServiceDelete'  => fn (array $variables) => ShopifyFake::graphql(['fulfillmentServiceDelete' => ['deletedId' => $variables['id'], 'userErrors' => []]]),
    ]);

    WebhookUninstalledShopifyUser::run($shopifyUser);

    expect(ShopifyFake::calls('webhookSubscriptionDelete')[0]['variables']['id'])->toBe('gid://shopify/WebhookSubscription/1')
        ->and(ShopifyFake::calls('fulfillmentServiceDelete')[0]['variables']['id'])->toBe('gid://shopify/FulfillmentService/501')
        ->and($channel->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($channel->closed_at)->not->toBeNull()
        ->and(ShopifyUser::withTrashed()->find($shopifyUser->id)->trashed())->toBeTrue()
        ->and(ShopifyUser::withTrashed()->find($shopifyUser->id)->data['original_data']['name'])->toBe('uninstall-flow.myshopify.com');

    WebhookUninstalledShopifyUser::run(ShopifyUser::withTrashed()->find($shopifyUser->id));
    expect(ShopifyFake::calls('webhookSubscriptions'))->toHaveCount(1);
});

test('resetting a channel rebuilds only aiku webhooks and fulfilment service on the store', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'reset-flow');
    $channel     = $shopifyUser->customerSalesChannel;
    $serviceName = 'aiku-'.$this->shop->slug.' ('.$channel->slug.')';

    ShopifyFake::fake([
        'webhookSubscriptions'      => ShopifyFake::graphql(['webhookSubscriptions' => ['edges' => [['node' => ['id' => 'gid://shopify/WebhookSubscription/1', 'topic' => 'APP_UNINSTALLED', 'endpoint' => ['__typename' => 'WebhookHttpEndpoint', 'callbackUrl' => 'x']]]]]]),
        'webhookSubscriptionDelete' => fn (array $variables) => ShopifyFake::graphql(['webhookSubscriptionDelete' => ['deletedWebhookSubscriptionId' => $variables['id'], 'userErrors' => []]]),
        'shop'                      => Http::sequence()
            ->push(shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/1', 'Other App', 'gid://shopify/Location/1'), shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/501', $serviceName, 'gid://shopify/Location/1001')]))
            ->push(shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/1', 'Other App', 'gid://shopify/Location/1'), shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/700', $serviceName, 'gid://shopify/Location/1700')]))
            ->push(shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/1', 'Other App', 'gid://shopify/Location/1'), shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/700', $serviceName, 'gid://shopify/Location/1700')]))
            ->push(shopifyShopReply([shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/1', 'Other App', 'gid://shopify/Location/1'), shopifyFulfilmentServiceNode('gid://shopify/FulfillmentService/700', $serviceName, 'gid://shopify/Location/1700')])),
        'fulfillmentServiceDelete'  => fn (array $variables) => ShopifyFake::graphql(['fulfillmentServiceDelete' => ['deletedId' => $variables['id'], 'userErrors' => []]]),
        'fulfillmentServiceCreate'  => ShopifyFake::graphql(['fulfillmentServiceCreate' => ['fulfillmentService' => ['id' => 'gid://shopify/FulfillmentService/700', 'serviceName' => $serviceName, 'callbackUrl' => 'x', 'inventoryManagement' => true, 'trackingSupport' => false, 'fulfillmentOrdersOptIn' => true], 'userErrors' => []]]),
        'locationEdit'              => ShopifyFake::graphql(['locationEdit' => ['location' => ['id' => 'gid://shopify/Location/1700', 'name' => $serviceName, 'address' => []], 'userErrors' => []]]),
        'webhookSubscriptionCreate' => fn (array $variables) => ShopifyFake::graphql(['webhookSubscriptionCreate' => ['webhookSubscription' => ['id' => 'gid://shopify/WebhookSubscription/2', 'topic' => $variables['topic'], 'endpoint' => ['__typename' => 'WebhookHttpEndpoint', 'callbackUrl' => 'x'], 'format' => 'JSON'], 'userErrors' => []]]),
    ]);

    ResetShopifyChannel::run($channel);

    expect(collect(ShopifyFake::calls('fulfillmentServiceDelete'))->pluck('variables.id')->all())->toBe(['gid://shopify/FulfillmentService/501'])
        ->and(ShopifyFake::calls('webhookSubscriptionDelete'))->toHaveCount(1)
        ->and(ShopifyFake::calls('fulfillmentServiceCreate'))->toHaveCount(1)
        ->and(collect(ShopifyFake::calls('webhookSubscriptionCreate'))->pluck('variables.topic')->all())->toBe(['APP_UNINSTALLED', 'PRODUCTS_DELETE'])
        ->and($shopifyUser->refresh()->shopify_fulfilment_service_id)->toBe('gid://shopify/FulfillmentService/700')
        ->and($channel->refresh()->platform_status)->toBeTrue();
});

test('closing the channel from aiku tears down the store side and a reconnect brings the portfolio back', function () {
    $shopifyUser = shopifyOrderChannel($this, 'close-reconnect');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'webhookSubscriptions'     => ShopifyFake::graphql(['webhookSubscriptions' => ['edges' => []]]),
        'fulfillmentServiceDelete' => fn (array $variables) => ShopifyFake::graphql(['fulfillmentServiceDelete' => ['deletedId' => $variables['id'], 'userErrors' => []]]),
    ]);

    CloseCustomerSalesChannel::make()->handle($channel);
    expect(ShopifyFake::calls('fulfillmentServiceDelete'))->toHaveCount(1)
        ->and($portfolio->refresh()->status)->toBeFalse();

    $again = StoreShopifyUser::make()->handle($shopifyUser->customer, ['name' => 'close-reconnect']);
    expect($again->customer_sales_channel_id)->toBe($channel->id)
        ->and($channel->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($portfolio->refresh()->status)->toBeTrue();
});

test('shopify webhooks refuse unsigned callers and other stores but let the unsigned stock lookup through', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'webhook-verify');

    $url = 'https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id.'/products-updated';

    $signed = function (string $shopDomain) use ($url) {
        $body = json_encode(['id' => 1]);

        return $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE'               => 'application/json',
            'HTTP_ACCEPT'                => 'application/json',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $body, (string) config('shopify-app.api_secret'), true)),
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $shopDomain,
        ], $body);
    };

    // 422 means the request reached the action; 401 means the middleware stopped it.
    $this->postJson($url, [])->assertStatus(401);
    $signed('someone-else.myshopify.com')->assertStatus(401);
    expect($signed($shopifyUser->name)->status())->not->toBe(401)
        ->and($this->getJson('https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id.'/fetch_stock.json')->status())->not->toBe(401);
});

test('the hourly sweep re-fetches only accepted fulfilment requests from every connected open shopify store, page by page', function () {
    Queue::fake();
    $connected = shopifyOrderChannel($this, 'sweep-connected');
    $connected->customerSalesChannel->update(['platform_status' => true, 'status' => CustomerSalesChannelStatusEnum::OPEN]);
    $closed = shopifyOrderChannel($this, 'sweep-closed');
    $closed->customerSalesChannel->update(['platform_status' => true, 'status' => CustomerSalesChannelStatusEnum::CLOSED]);
    $disconnected = shopifyOrderChannel($this, 'sweep-disconnected');
    $disconnected->customerSalesChannel->update(['platform_status' => false, 'status' => CustomerSalesChannelStatusEnum::OPEN]);

    SweepShopifyMissedOrders::run();

    $sweepJobs = collect(Queue::pushed(JobDecorator::class))
        ->filter(fn (JobDecorator $job) => $job->getAction() instanceof FetchShopifyOrdersFromApi);
    $sweptUserIds = $sweepJobs->map(fn (JobDecorator $job) => $job->getParameters()[0]->id);
    $connectedJob = $sweepJobs->first(fn (JobDecorator $job) => $job->getParameters()[0]->id === $connected->id);

    expect($sweptUserIds)->toContain($connected->id)
        ->not->toContain($closed->id)
        ->not->toContain($disconnected->id)
        ->and($connectedJob->getParameters()[1])->toBe(7)
        ->and($connectedJob->getParameters()[2])->toBeTrue();

    shopifyPortfolioFor($this, $connected);
    $orderNode = fn (string $orderGid, string $fulfilmentOrderGid, string $requestStatus) => [
        'id'                => $orderGid,
        'name'              => '#1001',
        'createdAt'         => '2026-09-18T14:25:00Z',
        'processedAt'       => '2026-09-18T14:25:00Z',
        'customer'          => ['id' => 'gid://shopify/Customer/4001', 'email' => 'ada@example.com', 'firstName' => 'Ada', 'lastName' => 'Lovelace', 'phone' => null],
        'fulfillmentOrders' => ['edges' => [['node' => array_merge(shopifyFulfilmentOrder([[]]), [
            'id'            => $fulfilmentOrderGid,
            'status'        => $requestStatus === 'ACCEPTED' ? 'IN_PROGRESS' : 'OPEN',
            'requestStatus' => $requestStatus,
        ])]]],
    ];

    ShopifyFake::fake([
        'getUnfulfilledOrders' => fn (array $variables) => ShopifyFake::graphql(['orders' => Arr::get($variables, 'after') === null
            ? ['edges' => [['node' => $orderNode('gid://shopify/Order/5101', 'gid://shopify/FulfillmentOrder/6101', 'SUBMITTED')]], 'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'page-2']]
            : ['edges' => [['node' => $orderNode('gid://shopify/Order/5102', 'gid://shopify/FulfillmentOrder/6102', 'ACCEPTED')]], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]],
        ]),
    ]);

    FetchShopifyOrdersFromApi::run($connected, 7, true);

    expect(ShopifyFake::calls('getUnfulfilledOrders'))->toHaveCount(2)
        ->and(ShopifyFake::calls('getUnfulfilledOrders')[1]['variables']['after'])->toBe('page-2')
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6102')->exists())->toBeTrue()
        ->and(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6101')->exists())->toBeFalse();

    Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6102')->first()->delete();
    FetchShopifyOrdersFromApi::run($connected, 7, true);

    expect(Order::withTrashed()->where('platform_order_id', 'gid://shopify/FulfillmentOrder/6102')->count())->toBe(1);
});

test('a shopify order reuses the end customer whose name differs only in capitals instead of failing on the reference', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'client-case');
    shopifyPortfolioFor($this, $shopifyUser);

    CreateFulfilmentOrderFromShopify::run($shopifyUser, shopifyFulfilmentOrder([[]], [
        'id'          => 'gid://shopify/FulfillmentOrder/6201',
        'destination' => ['firstName' => 'Cindy', 'lastName' => 'Nisol'],
    ]));
    CreateFulfilmentOrderFromShopify::run($shopifyUser, shopifyFulfilmentOrder([[]], [
        'id'          => 'gid://shopify/FulfillmentOrder/6202',
        'destination' => ['firstName' => 'cindy', 'lastName' => 'NISOL'],
    ]));

    $first  = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6201')->firstOrFail();
    $second = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6202')->firstOrFail();

    expect($second->customer_client_id)->toBe($first->customer_client_id);
});

function signedShopifyProductDelete($test, ShopifyUser $shopifyUser, array $payload, ?string $secret = null)
{
    return signedShopifyWebhook($test, $shopifyUser, 'products-deleted', $payload, $secret);
}

function signedShopifyWebhook($test, ShopifyUser $shopifyUser, string $path, array $payload, ?string $secret = null)
{
    $body = json_encode($payload);
    $hmac = base64_encode(hash_hmac('sha256', $body, $secret ?? (string) config('shopify-app.api_secret'), true));

    return $test->call('POST', 'https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id.'/'.$path, [], [], [], [
        'CONTENT_TYPE'                => 'application/json',
        'HTTP_X_SHOPIFY_HMAC_SHA256'  => $hmac,
        'HTTP_X_SHOPIFY_SHOP_DOMAIN'  => $shopifyUser->name,
    ], $body);
}

test('a product deleted in shopify is unlinked in that store only, from a queued job', function () {
    Queue::fake();
    $shopifyUser  = shopifyOrderChannel($this, 'product-delete-hook');
    $otherUser    = shopifyOrderChannel($this, 'product-delete-other');
    $deleted      = shopifyPortfolioFor($this, $shopifyUser, 'gid://shopify/Product/7001');
    $kept         = shopifyPortfolioFor($this, $otherUser, 'gid://shopify/Product/7001');

    signedShopifyProductDelete($this, $shopifyUser, ['id' => 7001])->assertOk();

    Queue::assertPushedOn('shopify-bulk', \Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackProductDelete
        && $job->getParameters()[0]->id === $shopifyUser->id
        && $job->getParameters()[1] === 'gid://shopify/Product/7001');

    expect(\App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackProductDelete::make()->handle($shopifyUser, 'gid://shopify/Product/7001'))->toBe(1)
        ->and($deleted->refresh()->platform_product_id)->toBeNull()
        ->and($deleted->exist_in_platform)->toBeFalse()
        ->and(Portfolio::find($deleted->id))->not->toBeNull()
        ->and($kept->refresh()->platform_product_id)->toBe('gid://shopify/Product/7001');
});

test('a product deleted webhook without a valid signature is refused', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'product-delete-forged');
    shopifyPortfolioFor($this, $shopifyUser, 'gid://shopify/Product/7001');

    signedShopifyProductDelete($this, $shopifyUser, ['id' => 7001], 'not-the-app-secret')->assertUnauthorized();

    Queue::assertNotPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackProductDelete);
});

test('a product deleted webhook for a store we no longer serve gets a 200 so shopify stops retrying', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'product-delete-gone');

    $storeDomain = $shopifyUser->name;
    $shopifyUser->delete();
    DB::table('shopify_users')->where('id', $shopifyUser->id)->update(['name' => (string) Str::ulid()]);
    $gone = ShopifyUser::withTrashed()->find($shopifyUser->id);
    $gone->name = $storeDomain;

    signedShopifyProductDelete($this, $gone, ['id' => 7001])->assertOk();
    $this->postJson('https://'.config('app.domain').'/webhooks/shopify/999999999/products-deleted', ['id' => 7001])->assertOk();

    Queue::assertNotPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackProductDelete);
});

test('repairing shopify webhooks removes products update and adds products delete, and only reports without apply', function () {
    $shopifyUser = shopifyOrderChannel($this, 'webhook-repair');

    ShopifyFake::fake([
        'webhookSubscriptions'      => ShopifyFake::graphql(['webhookSubscriptions' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/WebhookSubscription/11', 'topic' => 'APP_UNINSTALLED', 'endpoint' => ['__typename' => 'WebhookHttpEndpoint', 'callbackUrl' => 'https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id.'/app-uninstalled'], 'format' => 'JSON', 'createdAt' => '2026-01-01T00:00:00Z', 'updatedAt' => '2026-01-01T00:00:00Z']],
            ['node' => ['id' => 'gid://shopify/WebhookSubscription/12', 'topic' => 'PRODUCTS_UPDATE', 'endpoint' => ['__typename' => 'WebhookHttpEndpoint', 'callbackUrl' => 'https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id.'/products-updated'], 'format' => 'JSON', 'createdAt' => '2025-07-26T00:00:00Z', 'updatedAt' => '2025-07-26T00:00:00Z']],
        ]]]),
        'webhookSubscriptionDelete' => ShopifyFake::graphql(['webhookSubscriptionDelete' => ['deletedWebhookSubscriptionId' => 'gid://shopify/WebhookSubscription/12', 'userErrors' => []]]),
        'webhookSubscriptionCreate' => fn (array $variables) => ShopifyFake::graphql(['webhookSubscriptionCreate' => ['webhookSubscription' => ['id' => 'gid://shopify/WebhookSubscription/13', 'topic' => $variables['topic'], 'endpoint' => ['__typename' => 'WebhookHttpEndpoint', 'callbackUrl' => $variables['webhookSubscription']['callbackUrl']], 'format' => 'JSON'], 'userErrors' => []]]),
    ]);

    $dryRun = \App\Actions\Maintenance\Dropshipping\RepairWebhookShopifyUsers::make()->handle($shopifyUser);

    expect($dryRun)->toBe(['status' => 'ok', 'removed_update' => 1, 'added_delete' => true])
        ->and(ShopifyFake::calls('webhookSubscriptionDelete'))->toHaveCount(0)
        ->and(ShopifyFake::calls('webhookSubscriptionCreate'))->toHaveCount(0);

    \App\Actions\Maintenance\Dropshipping\RepairWebhookShopifyUsers::make()->handle($shopifyUser, apply: true);

    $created = ShopifyFake::calls('webhookSubscriptionCreate');
    expect(ShopifyFake::calls('webhookSubscriptionDelete'))->toHaveCount(1)
        ->and($created)->toHaveCount(1)
        ->and($created[0]['variables']['topic'])->toBe('PRODUCTS_DELETE')
        ->and($created[0]['variables']['webhookSubscription']['callbackUrl'])->toBe('https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id.'/products-deleted');
});

/**
 * Runs the test body with the destination country of shopifyFulfilmentOrder() banned for delivery
 * in the shared shop, and puts the shop back afterwards for the tests that follow in this worker.
 */
function withShopifyDestinationBanned($test, Closure $body): void
{
    $shop     = $test->shop->refresh();
    $original = ['banned_country_regions' => $shop->banned_country_regions, 'settings' => $shop->settings];

    $settings = $shop->settings;
    data_set($settings, 'banned_countries.is_follow_organisation_banned_list', false);
    $shop->update([
        'banned_country_regions' => [Country::latest()->first()->code => ['postcode' => null, 'billing' => false, 'delivery' => true, 'ip_block' => false]],
        'settings'               => $settings,
    ]);

    try {
        $body(Country::latest()->first());
    } finally {
        $shop->update($original);
    }
}

test('a fulfilment request to a country the shop does not deliver to is declined whole in shopify and kept as a cancelled order saying why', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-banned-country');
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);

    withShopifyDestinationBanned($this, function (Country $country) use ($shopifyUser, $portfolio) {
        ShopifyFake::fake([
            'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([['sku' => $portfolio->sku]], ['id' => 'gid://shopify/FulfillmentOrder/6110'])]),
            'rejectFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'REJECTED'], 'userErrors' => []]]),
        ]);

        CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

        $declined = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6110')->firstOrFail();
        expect(ShopifyFake::calls('rejectFulfillmentRequest')[0]['variables']['message'])->toBe('We do not deliver to '.$country->name.'.')
            ->and(ShopifyFake::calls('acceptFulfillmentRequest'))->toBe([])
            ->and(ShopifyFake::calls('fulfillmentOrderSplit'))->toBe([])
            ->and($declined->state)->toBe(OrderStateEnum::CANCELLED)
            ->and((float) $declined->payment_amount)->toBe(0.0)
            ->and($declined->public_notes)->toContain('We do not deliver to '.$country->name.'.')
            ->and(Arr::only($declined->data['banned_delivery'], ['country_code', 'postal_code', 'platform_rejected']))->toEqual(['country_code' => $country->code, 'postal_code' => 'N1 9GU', 'platform_rejected' => true])
            ->and(Arr::has($declined->data['shopify_data'], 'banned_delivery'))->toBeFalse();

        ShopifyFake::fake([
            'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([['sku' => $portfolio->sku]], ['id' => 'gid://shopify/FulfillmentOrder/6110'])]),
            'rejectFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderRejectFulfillmentRequest' => ['fulfillmentOrder' => null, 'userErrors' => [['field' => ['id'], 'message' => 'Fulfillment order is not in a rejectable state']]]]),
        ]);

        CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);

        expect(Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6110')->count())->toBe(1)
            ->and($declined->refresh()->data['banned_delivery']['platform_rejected'])->toBeFalse();
    });
});

test('an accepted channel order to a country the shop does not deliver to is held unpaid, says why, and the email does not ask for a card', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-banned-held');
    $portfolio   = shopifyPortfolioFor($this, $shopifyUser);

    withShopifyDestinationBanned($this, function (Country $country) use ($shopifyUser, $portfolio) {
        CreateFulfilmentOrderFromShopify::run($shopifyUser, shopifyFulfilmentOrder([['sku' => $portfolio->sku]], ['id' => 'gid://shopify/FulfillmentOrder/6093', 'requestStatus' => 'ACCEPTED']));

        $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6093')->firstOrFail();
        expect($order->state)->toBe(OrderStateEnum::SUBMITTED)
            ->and((float) $order->payment_amount)->toBe(0.0)
            ->and($order->public_notes)->toBe('On hold: We do not deliver to '.$country->name.'.')
            ->and($order->data['banned_delivery']['country_code'])->toBe($country->code)
            ->and($order->audits()->where('new_values->public_notes', 'On hold: We do not deliver to '.$country->name.'.')->exists())->toBeTrue();

        $body = SendChannelOrderOnHoldEmail::make()->generateBodyHtml($order);
        expect($body)->toContain('is on hold and will not be sent out. We do not deliver to '.$country->name.'.')
            ->and($body)->not->toContain('take payment')
            ->and($body)->not->toContain('saving a payment card');

        app()->setLocale('es');
        try {
            expect(SendChannelOrderOnHoldEmail::make()->generateBodyHtml($order))->toContain('No realizamos envíos a '.$country->name.'.');
        } finally {
            app()->setLocale('en');
        }

        $listed = fn (string $element) => Order::query()->where('orders.id', $order->id)
            ->tap(fn ($query) => (new ReflectionMethod(IndexOrders::class, 'bannedDeliveryEngine'))->invoke(IndexOrders::make(), $query, [$element]))
            ->exists();
        expect($listed('banned_country'))->toBeTrue()
            ->and($listed('deliverable'))->toBeFalse();
    });
});

test('each on-hold email names the order and says whether it is the notice, a reminder or the final reminder', function () {
    $order = (new Order())->forceFill(['reference' => 'AWD-1', 'data' => []]);
    $email = SendChannelOrderOnHoldEmail::make();

    expect($email->subject($order, SendChannelOrderOnHoldEmail::NOTICE))->toBe('Order AWD-1 is on hold, payment needed')
        ->and($email->subject($order, SendChannelOrderOnHoldEmail::REMINDER))->toBe('Reminder: order AWD-1 is still on hold, payment needed')
        ->and($email->subject($order, SendChannelOrderOnHoldEmail::FINAL_REMINDER))->toBe('Final reminder: order AWD-1 will be cancelled if not paid')
        ->and($email->emailType($order, SendChannelOrderOnHoldEmail::FINAL_REMINDER))->toBe('final_reminder');

    $order->data = ['banned_delivery' => ['country_code' => 'XX']];
    expect($email->emailType($order, SendChannelOrderOnHoldEmail::REMINDER))->toBe('no_delivery')
        ->and($email->subject($order, SendChannelOrderOnHoldEmail::REMINDER))->toBe('Order AWD-1 is on hold and will not be sent out');

    app()->setLocale('es');
    try {
        expect($email->subject($order->forceFill(['data' => []]), SendChannelOrderOnHoldEmail::REMINDER))->toBe('Recordatorio: el pedido AWD-1 sigue retenido, pago pendiente');
    } finally {
        app()->setLocale('en');
    }
});

require_once __DIR__.'/../../Support/ProcurementHelpers.php';

test('a shopify order shipped from another company\'s warehouse sends the fulfilment to the merchant\'s store with that company\'s carrier and tracking', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'orders-cross-dispatch');
    shopifyPortfolioFor($this, $shopifyUser);

    ShopifyFake::fake([
        'assignedFulfillmentOrders' => shopifyAssignedOrdersReply([shopifyFulfilmentOrder([[]], ['id' => 'gid://shopify/FulfillmentOrder/6484'])]),
        'acceptFulfillmentRequest'  => ShopifyFake::graphql(['fulfillmentOrderAcceptFulfillmentRequest' => ['fulfillmentOrder' => ['status' => 'OPEN', 'requestStatus' => 'ACCEPTED'], 'userErrors' => []]]),
    ]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    $order = Order::where('platform_order_id', 'gid://shopify/FulfillmentOrder/6484')->firstOrFail();

    $deliveryNote = StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $dispatcher = deliveryNoteTakenOverByDispatcher($deliveryNote);
    $deliveryNote->refresh();
    $shipper = StoreShipper::make()->action($dispatcher, ['code' => 'ZK'.Str::random(4), 'name' => 'Zasielkovna (api)', 'trade_as' => 'Zasielkovna']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'ZK900']);

    expect($deliveryNote->isCrossDispatch())->toBeTrue()
        ->and($deliveryNote->shipments()->sole()->organisation_id)->toBe($dispatcher->id)
        ->and($order->refresh()->organisation_id)->toBe($this->organisation->id)
        ->and($order->currentDeliveryNote()->id)->toBe($deliveryNote->id);

    app()->detectEnvironment(fn () => 'production');
    try {
        \App\Actions\Ordering\Order\UpdateState\DispatchOrder::make()->action($order, $deliveryNote);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    Queue::assertPushedOn('shopify', JobDecorator::class, fn (JobDecorator $job) => $job->getAction() instanceof FulfillOrderToShopify
        && $job->getParameters()[0]->is($order)
        && $job->getParameters()[1]->is($deliveryNote));
    Queue::assertPushed(JobDecorator::class, fn (JobDecorator $job) => $job->getAction() instanceof \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer && $job->getParameters()[0]->is($order));

    ShopifyFake::fake([
        'fulfillmentCreate' => ShopifyFake::graphql(['fulfillmentCreate' => ['fulfillment' => ['id' => 'gid://shopify/Fulfillment/2'], 'userErrors' => []]]),
    ]);
    FulfillOrderToShopify::run($order->refresh(), $deliveryNote->refresh());

    $variables = ShopifyFake::calls('fulfillmentCreate')[0]['variables'];
    expect($variables['fulfillment']['lineItemsByFulfillmentOrder'])->toBe([['fulfillmentOrderId' => 'gid://shopify/FulfillmentOrder/6484']])
        ->and($variables['fulfillment']['notifyCustomer'])->toBeTrue()
        ->and($variables['fulfillment']['trackingInfo'])->toBe(['numbers' => ['ZK900'], 'company' => 'Zasielkovna'])
        ->and($variables['message'])->toBe('Shipper: Zasielkovna, ZK900');
});

test('closing the channel of a store that no longer exists reports nothing, any other refusal is still reported', function (int $status, int $reports) {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'store-gone-'.$status);
    $shopifyUser->update(['data' => [...$shopifyUser->data ?? [], 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/9']]]);

    $refused = Http::response(['errors' => 'Not Found'], $status);
    ShopifyFake::fake([
        'webhookSubscriptions'     => $refused,
        'getAppDeliveryProfile'    => $refused,
        'fulfillmentServiceDelete' => $refused,
    ]);
    \Sentry\Laravel\Facade::spy();

    \App\Actions\Dropshipping\ShopifyUser\DeleteShopifyUser::run($shopifyUser);

    if ($reports) {
        \Sentry\Laravel\Facade::shouldHaveReceived('captureMessage')->times($reports);
    } else {
        \Sentry\Laravel\Facade::shouldNotHaveReceived('captureMessage');
    }
    expect(ShopifyUser::withTrashed()->find($shopifyUser->id)->trashed())->toBeTrue();
})->with([
    'store gone' => [404, 0],
    'forbidden'  => [403, 2],
]);

test('an order fetch queued before the channel was closed calls nothing and reports nothing', function () {
    Queue::fake();
    $shopifyUser = shopifyOrderChannel($this, 'closed-while-queued');
    $shopifyUser->delete();
    ShopifyFake::fake(['getUnfulfilledOrders' => Http::response(['errors' => 'Not Found'], 404)]);
    \Sentry\Laravel\Facade::spy();

    expect(FetchShopifyOrdersFromApi::run($shopifyUser, 7, true))->toBe(0)
        ->and(ShopifyFake::$requests)->toBe([]);
    \Sentry\Laravel\Facade::shouldNotHaveReceived('withScope');
    \Sentry\Laravel\Facade::shouldNotHaveReceived('captureMessage');
});

test('a shopify client that can not be built is reported once and says what failed', function () {
    Http::preventStrayRequests();
    $unavailable = new class () extends ShopifyUser {
        public function api(): \Gnikyt\BasicShopifyAPI\BasicShopifyAPI
        {
            throw new \Exception('Not Found');
        }
    };
    $unavailable->forceFill(shopifyOrderChannel($this, 'client-not-found')->getAttributes());
    \Illuminate\Support\Facades\Cache::forget('shopify-client-failure:'.$unavailable->id);

    \Sentry\Laravel\Facade::shouldReceive('withScope')->once()->andReturnUsing(fn (callable $callback) => $callback(new \Sentry\State\Scope()));
    \Sentry\Laravel\Facade::shouldReceive('captureMessage')->once()->with('Shopify client could not be built: Not Found');

    expect($unavailable->getShopifyClient())->toBeNull()
        ->and($unavailable->getShopifyClient(true))->toBeNull();
});
