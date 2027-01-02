<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Sep 2026 10:41:12 Central European Summer Time, Trnava, Slovakia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Retina\Dropshipping\CustomerSalesChannel\FetchRetinaCustomerSalesChannelOrders;
use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Comms\Email\RemindChannelOrdersOnHold;
use App\Actions\Comms\Email\SendChannelOrderOnHoldEmail;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\ReopenCustomerSalesChannelPostActions;
use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Dropshipping\Tiktok\Order\FulfillOrderToTiktok;
use App\Actions\Dropshipping\Tiktok\Order\GetTiktokOrdersApi;
use App\Actions\Dropshipping\Tiktok\Order\ProcessTiktokOrderShipment;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\SysAdmin\Organisation\StoreOrganisation;
use App\Actions\Dropshipping\Tiktok\Product\CheckTiktokPortfolio;
use App\Actions\CRM\WebUser\StoreWebUser;
use App\Actions\Dropshipping\Tiktok\Product\CreateNewAllPortfoliosToTiktok;
use App\Actions\Dropshipping\Tiktok\Product\MatchPortfolioToCurrentTiktokProduct;
use App\Actions\Dropshipping\Tiktok\Product\StoreNewProductToCurrentTiktok;
use App\Actions\Dropshipping\Tiktok\Product\StoreProductToTiktok;
use App\Actions\Dropshipping\Tiktok\Product\UploadProductImageToTiktok;
use App\Events\UploadProductToSalesChannelProgressEvent;
use App\Actions\Dropshipping\Tiktok\Product\UpdateInventoryTiktokProducts;
use App\Actions\Dropshipping\Tiktok\Product\UpdateTiktokInventory;
use App\Actions\Dropshipping\Allegro\User\AuthenticateAllegroAccount;
use App\Actions\Dropshipping\Tiktok\User\AuthCheckCreateTiktokChannel;
use App\Actions\Dropshipping\Tiktok\User\AuthenticateTiktokAccount;
use App\Actions\Dropshipping\Tiktok\User\ProcessUnregisterCustomerTiktokUser;
use App\Actions\Dropshipping\Tiktok\User\CheckTiktokChannel;
use App\Actions\Dropshipping\Tiktok\User\ReconnectTiktokUser;
use App\Actions\Dropshipping\Tiktok\User\StoreTiktokUser;
use App\Actions\Dropshipping\Tiktok\User\UI\ShowTiktokUser;
use App\Actions\Dropshipping\Tiktok\User\UpdateTiktokUser;
use App\Actions\Dropshipping\Tiktok\Webhooks\HandleOrderIncomingTiktok;
use App\Actions\Dropshipping\Tiktok\Fulfilment\SyncTiktokFulfilmentOrderStatus;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItemMovement;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Http\Resources\CRM\RetinaCustomerSalesChannelResource;
use App\Jobs\BoundedUniqueJobDecorator;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dispatching\Shipment;
use App\Models\Dispatching\Shipper;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\PlatformPortfolioLogs;
use App\Models\Dropshipping\Portfolio;
use App\Models\CRM\WebUser;
use App\Models\Dropshipping\TiktokUser;
use App\Models\Helpers\Address;
use App\Models\Helpers\Media;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\Client\Request;
use Illuminate\Http\RedirectResponse;
use App\Helpers\PlatformResponseFormatter;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use App\Actions\Web\Website\LaunchWebsite;
use App\Actions\Web\Website\UI\DetectWebsiteFromDomain;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->group = $this->organisation->group;
    $this->user = createAdminGuest($this->group)->getUser();

    $shop = Shop::first();
    if (!$shop) {
        $storeData = Shop::factory()->definition();
        data_set($storeData, 'type', ShopTypeEnum::DROPSHIPPING);

        $shop = StoreShop::make()->action(
            $this->organisation,
            $storeData
        );
    }
    $this->shop = $shop;

    $this->shop = UpdateShop::make()->action($this->shop, ['state' => ShopStateEnum::OPEN]);

    $this->customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    list(
        $this->tradeUnit,
        $this->product
    ) = createProduct($this->shop);

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );

    actingAs($this->user);
});

/**
 * @return array{code: int, message: string, request_id: string, data: array}
 */
function tiktokOk(array $data = []): array
{
    return ['code' => 0, 'message' => 'Success', 'request_id' => Str::random(12), 'data' => $data];
}

/**
 * @return array{code: int, message: string, request_id: string}
 */
function tiktokError(int $code, string $message): array
{
    return ['code' => $code, 'message' => $message, 'request_id' => Str::random(12)];
}

/**
 * Every call leaves through the trait, so a route is the path fragment TikTok would see. An
 * unmatched URL is a stray request and fails the test.
 *
 * @param  array<string, array|callable>  $routes  path fragment => response array or callable(Request): array|null
 */
function fakeTiktok(array $routes): void
{
    app()->instance('tiktok-fake-routes', $routes);

    if (app()->bound('tiktok-fake-registered')) {
        return;
    }

    app()->instance('tiktok-fake-registered', true);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        foreach (app('tiktok-fake-routes') as $fragment => $response) {
            if (str_contains($request->url(), $fragment)) {
                $body = is_callable($response) ? $response($request) : $response;

                return $body === null ? null : Http::response($body);
            }
        }

        return null;
    });
}

function tiktokLastLog(Portfolio $portfolio): PlatformPortfolioLogs
{
    return PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->latest('id')->firstOrFail();
}

function tiktokShopFixtures(TiktokUser $tiktokUser): array
{
    return [
        '/authorization/' => tiktokOk(['shops' => [[
            'id' => $tiktokUser->tiktok_shop_id ?: '7000714532876273420',
            'name' => 'Maomao beauty shop',
            'region' => 'GB',
            'seller_type' => 'LOCAL',
            'cipher' => $tiktokUser->tiktok_shop_chiper ?: 'GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3',
            'code' => 'CNGBCBA4LLU8'
        ]]]),
        '/logistics/' => tiktokOk(['warehouses' => [
            ['id' => 'WH-OTHER', 'name' => 'Other', 'effect_status' => 'ENABLED', 'type' => 'SALES_WAREHOUSE', 'is_default' => false],
            ['id' => 'WH-DEFAULT', 'name' => 'Main', 'effect_status' => 'ENABLED', 'type' => 'SALES_WAREHOUSE', 'is_default' => true],
        ]]),
        '/event/' => tiktokOk([]),
    ];
}

function tiktokSignedState(Customer $customer): string
{
    parse_str((string) parse_url(AuthenticateTiktokAccount::make()->redirectToTikTok($customer), PHP_URL_QUERY), $query);

    return $query['state'];
}

function tiktokOnboardingCode(RedirectResponse $response): string
{
    parse_str((string) parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);

    return $query['tiktok_code'];
}

function tiktokChannel(Customer $customer, array $overrides = []): TiktokUser
{
    $shopId = 'SHOP'.Str::upper(Str::random(6));

    $tiktokUser = StoreTiktokUser::make()->action($customer, array_merge([
        'tiktok_id' => 'open-'.Str::random(8),
        'name' => 'Maomao beauty shop',
        'username' => 'maomao-'.Str::random(4),
        'access_token' => 'access-token',
        'access_token_expire_in' => (string) now()->addDay()->timestamp,
        'refresh_token' => 'refresh-token',
        'refresh_token_expire_in' => (string) now()->addMonth()->timestamp,
        'tiktok_warehouse_id' => 'WH1',
        'tiktok_shop_id' => $shopId,
        'tiktok_shop_chiper' => 'CIPHER-'.$shopId,
    ], $overrides));

    $tiktokUser->update([
        'data' => ['authorized_shop' => [['id' => $tiktokUser->tiktok_shop_id, 'cipher' => $tiktokUser->tiktok_shop_chiper, 'name' => $tiktokUser->name]]]
    ]);

    UpdateCustomerSalesChannel::run($tiktokUser->customerSalesChannel, [
        'state' => CustomerSalesChannelStateEnum::READY,
        'platform_status' => true,
        'can_connect_to_platform' => true,
        'exist_in_platform' => true,
    ]);

    return $tiktokUser->refresh();
}

function tiktokListedPortfolio(TiktokUser $tiktokUser, $product, string $platformProductId, string $skuId = 'SKU1'): Portfolio
{
    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);

    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $product, [], checkInPlatform: false);
    $portfolio->update([
        'platform_product_id' => $platformProductId,
        'platform_product_variant_id' => $platformProductId,
        'platform_status' => true,
        'exist_in_platform' => true,
        'has_valid_platform_product_id' => true,
        'data' => ['tiktok_product' => ['id' => $platformProductId, 'skus' => [['id' => $skuId]]]]
    ]);

    return $portfolio->refresh();
}

/**
 * One line item per unit sold, as TikTok sends them.
 *
 * @param  array<int, array{product_id: string, units?: int}>  $lines
 */
function tiktokOrder(string $orderId, array $lines, array $overrides = []): array
{
    $lineItems = [];
    foreach ($lines as $index => $line) {
        for ($unit = 0; $unit < Arr::get($line, 'units', 1); $unit++) {
            $lineItems[] = [
                'id' => $orderId.'-'.$index.'-'.$unit,
                'sku_id' => 'SKU-'.$line['product_id'],
                'product_id' => $line['product_id'],
                'product_name' => 'Listed product '.$line['product_id'],
                'seller_sku' => 'seller-'.$line['product_id'],
                'sale_price' => '9.99',
                'currency' => 'GBP',
                'display_status' => 'TO_SHIP',
                'package_status' => 'TO_FULFILL',
            ];
        }
    }

    return array_merge([
        'id' => $orderId,
        'status' => 'AWAITING_SHIPMENT',
        'user_id' => '7021436810468230477',
        'buyer_email' => 'v2b2V5@chat.seller.tiktok.com',
        'shipping_type' => 'SELLER',
        'delivery_option_id' => '7091146663229654785',
        'payment' => ['currency' => 'GBP', 'total_amount' => '19.98'],
        'recipient_address' => [
            'full_address' => '5800 Bristol Pkwy, Suite 100, Ribbleton PR1 5AA',
            'phone_number' => '(+44)7***1234',
            'name' => 'David Kong',
            'first_name' => 'David',
            'last_name' => 'Kong',
            'region_code' => 'GB',
            'postal_code' => 'PR1 5AA',
            'post_town' => 'Ribbleton',
            'address_line1' => '5800 Bristol Pkwy',
            'address_line2' => 'Suite 100',
            'district_info' => [['address_level_name' => 'Country', 'address_name' => 'United Kingdom', 'address_level' => 'L0']],
        ],
        'packages' => [['id' => 'PKG-'.$orderId]],
        'line_items' => $lineItems,
    ], $overrides);
}

function tiktokWebhookPayload(TiktokUser $tiktokUser, string $orderId, string $status = 'AWAITING_SHIPMENT'): array
{
    return [
        'type' => 1,
        'tts_notification_id' => Str::random(10),
        'shop_id' => $tiktokUser->tiktok_shop_id,
        'timestamp' => now()->timestamp,
        'data' => ['order_id' => $orderId, 'order_status' => $status, 'is_on_hold_order' => false, 'update_time' => now()->timestamp],
    ];
}

/**
 * @param  array<string, array>  $tiktokProducts  product id => get product data
 */
function fakeTiktokOrderIntake(array $orders, array $tiktokProducts = []): void
{
    $routes = [];
    foreach ($tiktokProducts as $productId => $product) {
        $routes['/product/202309/products/'.$productId] = tiktokOk(array_merge(['id' => $productId, 'status' => 'ACTIVATE'], $product));
    }
    $routes['/product/202309/products/'] = tiktokError(12052901, 'product not found');
    $routes['/order/202309/orders/search'] = tiktokOk(['orders' => array_values($orders), 'total_count' => count($orders), 'next_page_token' => '']);
    $routes['/order/202309/orders'] = function (Request $request) use ($orders) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $wanted = explode(',', (string) Arr::get($query, 'ids'));

        return tiktokOk(['orders' => array_values(array_filter($orders, fn ($order) => in_array($order['id'], $wanted)))]);
    };

    fakeTiktok($routes);
}

test('webhook for an awaiting shipment order creates the client, the address and one transaction per product', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-LISTED');
    $orderId    = '5764614130387857'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [tiktokOrder($orderId, [['product_id' => 'TT-LISTED', 'units' => 2]])],
        ['TT-LISTED' => ['external_product_id' => (string) $portfolio->id]]
    );

    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId));

    $order = Order::where('customer_id', $this->customer->id)->where('platform_order_id', $orderId)->first();

    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), '/product/202309/products/TT-LISTED'))->count())->toBe(2)
        ->and($order)->toBeInstanceOf(Order::class)
        ->and($order->customer_sales_channel_id)->toBe($tiktokUser->customer_sales_channel_id)
        ->and($order->platform_id)->toBe($tiktokUser->platform_id)
        ->and($order->is_shipping_by_external)->toBeFalse()
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and(Arr::get($order->data, 'tiktok_order.id'))->toBe($orderId)
        ->and($order->transactions()->count())->toBe(1)
        ->and((float) $order->transactions()->first()->quantity_ordered)->toBe(2.0)
        ->and($order->transactions()->first()->model_id)->toBe($this->product->id)
        ->and($order->transactions()->first()->platform_transaction_id)->toBe($orderId.'-0-0')
        ->and($order->customerClient->contact_name)->toBe('David Kong')
        ->and($order->customerClient->email)->toBe('v2b2V5@chat.seller.tiktok.com')
        ->and($order->customerClient->address->country_code)->toBe('GB')
        ->and($order->customerClient->address->locality)->toBe('Ribbleton')
        ->and($order->deliveryAddress->postal_code)->toBe('PR1 5AA')
        ->and($tiktokUser->debugWebhooks()->count())->toBe(1);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/order/202309/orders')
        && str_contains($request->url(), 'ids='.$orderId)
        && str_contains($request->url(), 'shop_cipher='.$tiktokUser->tiktok_shop_chiper)
        && str_contains($request->url(), 'sign=')
        && $request->hasHeader('x-tts-access-token', 'access-token'));

    return [$tiktokUser, $order];
});

test('an order shipped by tiktok is submitted with its shipping note but never charged, held or reminded', function () {
    Queue::fake();
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-BY-TIKTOK');
    $orderId    = '5764614130387859'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [tiktokOrder($orderId, [['product_id' => 'TT-BY-TIKTOK']], ['shipping_type' => 'TIKTOK'])],
        ['TT-BY-TIKTOK' => ['external_product_id' => (string) $portfolio->id]]
    );

    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId));

    $order = Order::where('customer_id', $this->customer->id)->where('platform_order_id', $orderId)->first();

    expect($order->is_shipping_by_external)->toBeTrue()
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and((float) $order->payment_amount)->toBe(0.0)
        ->and($order->shipping_notes)->toContain("We're unable to ship this order");

    SendChannelOrderOnHoldEmail::assertNotPushed();

    $unpaidChannelOrders = (new ReflectionMethod(RemindChannelOrdersOnHold::class, 'unpaidChannelOrders'))->invoke(RemindChannelOrdersOnHold::make(), $order->shop);
    expect($unpaidChannelOrders->where('orders.id', $order->id)->exists())->toBeFalse();
});

test('the same webhook delivered twice does not create a second order', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-TWICE');
    $orderId    = '5764614130387858'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [tiktokOrder($orderId, [['product_id' => 'TT-TWICE']])],
        ['TT-TWICE' => ['external_product_id' => (string) $portfolio->id]]
    );

    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId));
    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId));
    GetTiktokOrdersApi::make()->handle($tiktokUser);

    expect(Order::where('customer_id', $this->customer->id)->where('platform_order_id', $orderId)->count())->toBe(1)
        ->and($tiktokUser->debugWebhooks()->count())->toBe(1);
});

test('an order whose products are not in the portfolio is not imported and unknown lines are dropped from a mixed order', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-KNOWN');
    $unknownId  = '5764614130387859'.random_int(10, 99);
    $mixedId    = '5764614130387860'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [
            tiktokOrder($unknownId, [['product_id' => 'TT-UNKNOWN']]),
            tiktokOrder($mixedId, [['product_id' => 'TT-UNKNOWN'], ['product_id' => 'TT-KNOWN', 'units' => 3]]),
        ],
        [
            'TT-KNOWN' => ['external_product_id' => (string) $portfolio->id],
            'TT-UNKNOWN' => ['external_product_id' => 'seller-own-ref'],
        ]
    );

    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $unknownId));
    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $mixedId));

    $mixed = Order::where('customer_id', $this->customer->id)->where('platform_order_id', $mixedId)->first();

    expect(Order::where('customer_id', $this->customer->id)->where('platform_order_id', $unknownId)->exists())->toBeFalse()
        ->and($mixed)->toBeInstanceOf(Order::class)
        ->and($mixed->transactions()->count())->toBe(1)
        ->and((float) $mixed->transactions()->first()->quantity_ordered)->toBe(3.0)
        ->and($tiktokUser->debugWebhooks()->pluck('data')->pluck('id')->all())->toBe([$mixedId]);
});

test('a numeric external product id pointing at another channel portfolio never imports that channel product', function () {
    $tiktokUser = tiktokChannel($this->customer);

    $otherCustomer  = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $otherUser      = tiktokChannel($otherCustomer);
    $otherPortfolio = tiktokListedPortfolio($otherUser, $this->product, 'TT-OTHER');
    $orderId        = '5764614130387861'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [tiktokOrder($orderId, [['product_id' => 'TT-SELLER-LISTED']])],
        ['TT-SELLER-LISTED' => ['external_product_id' => (string) $otherPortfolio->id]]
    );

    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId));

    expect(Order::where('platform_order_id', $orderId)->exists())->toBeFalse();
});

test('a cancelled webhook cancels the imported order and leaves a note', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-CANCEL');
    $orderId    = '5764614130387862'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [tiktokOrder($orderId, [['product_id' => 'TT-CANCEL']])],
        ['TT-CANCEL' => ['external_product_id' => (string) $portfolio->id]]
    );
    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId));

    $order = Order::where('customer_id', $this->customer->id)->where('platform_order_id', $orderId)->firstOrFail();
    expect($order->state)->toBe(OrderStateEnum::SUBMITTED);

    fakeTiktokOrderIntake([tiktokOrder($orderId, [['product_id' => 'TT-CANCEL']], ['status' => 'CANCELLED', 'cancel_reason' => 'Buyer changed mind'])]);
    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId, 'CANCELLED'));

    $order->refresh();
    expect($order->state)->toBe(OrderStateEnum::CANCELLED)
        ->and($order->internal_notes)->toBe('Order cancelled by Tiktok');

    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId, 'CANCELLED'));
    expect($order->refresh()->state)->toBe(OrderStateEnum::CANCELLED);
});

test('polling the order list only asks for awaiting shipment orders and imports them', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-POLL');
    $orderId    = '5764614130387863'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [tiktokOrder($orderId, [['product_id' => 'TT-POLL']])],
        ['TT-POLL' => ['external_product_id' => (string) $portfolio->id]]
    );

    GetTiktokOrdersApi::make()->handle($tiktokUser);

    expect(Order::where('customer_id', $this->customer->id)->where('platform_order_id', $orderId)->exists())->toBeTrue();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/order/202309/orders/search')
        && str_contains($request->url(), 'page_size=100')
        && $request->data() === ['order_status' => 'AWAITING_SHIPMENT']);
});

test('fetch orders names the awaiting tiktok orders with no linked listing, PRE-224', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-FETCH');
    $channel    = $tiktokUser->customerSalesChannel;
    $unlinkedId = '5764614130387864'.random_int(10, 99);
    $linkedId   = '5764614130387865'.random_int(10, 99);

    fakeTiktokOrderIntake(
        [tiktokOrder($unlinkedId, [['product_id' => 'TT-NOT-LINKED']]), tiktokOrder($linkedId, [['product_id' => 'TT-FETCH']])],
        ['TT-FETCH' => ['external_product_id' => (string) $portfolio->id], 'TT-NOT-LINKED' => ['external_product_id' => 'seller-own-ref']]
    );

    $notification = FetchRetinaCustomerSalesChannelOrders::make()->handle($channel);

    expect($notification['status'])->toBe('warning')
        ->and($notification['description'])->toBe('1 new order was imported. TikTok order '.$unlinkedId.' was not imported: the listing that sold is not linked to a product in My Products.')
        ->and($channel->orders()->pluck('platform_order_id')->all())->toBe([$linkedId]);
});

test('dispatch sends the tracking number with the shipping provider matched on the shipper', function (array $fixtures) {
    [$tiktokUser, $order] = $fixtures;

    fakeTiktok([
        '/shipping_providers' => tiktokOk(['shipping_providers' => [
            ['id' => '7117858858072016686', 'name' => 'Royal Mail'],
            ['id' => '7117858858072016687', 'name' => 'DPD UK'],
        ]]),
        '/shipping_info/update' => tiktokOk([]),
    ]);

    $shipment = new Shipment(['tracking' => 'TRK-0001', 'trade_as' => 'DPD']);

    $response = FulfillOrderToTiktok::make()->fulfillBySeller($tiktokUser, $order->platform_order_id, $order, $shipment);

    expect(Arr::get($response, 'message'))->toBe('Success');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/delivery_options/7091146663229654785/shipping_providers'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/fulfillment/202309/orders/'.$order->platform_order_id.'/shipping_info/update')
        && $request->data() === ['tracking_number' => 'TRK-0001', 'shipping_provider_id' => '7117858858072016687']);
})->depends('webhook for an awaiting shipment order creates the client, the address and one transaction per product');

test('an APC dispatch sends the waybill, not the per-parcel item numbers', function (array $fixtures) {
    [$tiktokUser, $order] = $fixtures;

    fakeTiktok([
        '/shipping_providers' => tiktokOk(['shipping_providers' => [['id' => '7117858858072016690', 'name' => 'APC Overnight']]]),
        '/shipping_info/update' => tiktokOk([]),
    ]);

    $shipment = new Shipment([
        'tracking'     => '2026110604810790208716001 2026110604810790208716002',
        'trade_as'     => 'APC overnight',
        'api_response' => ['Orders' => ['Order' => ['WayBill' => '2026110604810790208716']]],
    ]);

    FulfillOrderToTiktok::make()->fulfillBySeller($tiktokUser, $order->platform_order_id, $order, $shipment);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/shipping_info/update')
        && $request->data() === ['tracking_number' => '2026110604810790208716', 'shipping_provider_id' => '7117858858072016690']);
})->depends('webhook for an awaiting shipment order creates the client, the address and one transaction per product');

test('a packeta home delivery handed to BRT in Italy sends the BRT carrier and number when tiktok lists no Packeta', function (array $fixtures) {
    [$tiktokUser, $order] = $fixtures;

    fakeTiktok([
        '/shipping_providers' => tiktokOk(['shipping_providers' => [['id' => '7117858858072016701', 'name' => 'Poste Italiane'], ['id' => '7117858858072016702', 'name' => 'BRT']]]),
        '/shipping_info/update' => tiktokOk([]),
    ]);

    $shipment = new Shipment([
        'tracking'     => '2093618575',
        'trade_as'     => 'Packeta',
        'api_response' => ['id' => 2093618575, 'courierNumber' => '064123456789012', 'courierCarrierId' => 9103],
    ]);

    FulfillOrderToTiktok::make()->fulfillBySeller($tiktokUser, $order->platform_order_id, $order, $shipment);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/shipping_info/update')
        && $request->data() === ['tracking_number' => '064123456789012', 'shipping_provider_id' => '7117858858072016702']);
})->depends('webhook for an awaiting shipment order creates the client, the address and one transaction per product');

test('dispatch with an unknown shipper sends the tracking without a provider and a tiktok rejection comes back as an error', function (array $fixtures) {
    [$tiktokUser, $order] = $fixtures;

    fakeTiktok([
        '/shipping_providers' => tiktokOk(['shipping_providers' => [['id' => '7117858858072016686', 'name' => 'Royal Mail']]]),
        '/shipping_info/update' => tiktokError(21001001, 'shipping provider id is invalid'),
    ]);

    $response = FulfillOrderToTiktok::make()->fulfillBySeller($tiktokUser, $order->platform_order_id, $order, new Shipment(['tracking' => 'TRK-0002']));

    expect(Arr::get($response, 'error'))->toBeTrue()
        ->and(Arr::get($response, 'data'))->toBe('shipping provider id is invalid')
        ->and(FulfillOrderToTiktok::pickShippingProvider([['id' => '1', 'name' => 'Royal Mail']], null))->toBeNull()
        ->and(FulfillOrderToTiktok::pickShippingProvider([['id' => '1', 'name' => 'Royal Mail']], 'royal'))->toBe(['id' => '1', 'name' => 'Royal Mail']);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/shipping_info/update')
        && $request->data() === ['tracking_number' => 'TRK-0002', 'shipping_provider_id' => null]);
})->depends('webhook for an awaiting shipment order creates the client, the address and one transaction per product');

test('dispatch without a delivery option or a shipment sends what it can and never throws', function (array $fixtures) {
    [$tiktokUser, $order] = $fixtures;

    fakeTiktok(['/shipping_info/update' => tiktokOk([])]);
    $orderWithoutOption = clone $order;
    $orderWithoutOption->data = ['tiktok_order' => ['id' => $order->platform_order_id]];

    $shipment = new Shipment(['tracking' => 'TRK-0003']);
    $shipment->setRelation('shipper', new Shipper(['name' => 'Royal Mail', 'trade_as' => 'RM']));

    $response = FulfillOrderToTiktok::make()->fulfillBySeller($tiktokUser, $order->platform_order_id, $orderWithoutOption, $shipment);
    expect(Arr::get($response, 'message'))->toBe('Success');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/shipping_info/update')
        && $request->data() === ['tracking_number' => 'TRK-0003', 'shipping_provider_id' => null]);

    expect($order->deliveryNotes()->count())->toBe(0)
        ->and(FulfillOrderToTiktok::run($order))->toBeNull();
    Http::assertSentCount(1);

    $order->update(['is_shipping_by_external' => true]);
    expect(FulfillOrderToTiktok::run($order->refresh()))->toBeNull();
    Http::assertSentCount(1);
    $order->update(['is_shipping_by_external' => false]);
})->depends('webhook for an awaiting shipment order creates the client, the address and one transaction per product');

test('uploading a portfolio creates the tiktok product from the category rules and saves the listing', function () {
    $tiktokUser = tiktokChannel($this->customer);

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update([
        'sku' => 'CROCHET-1',
        'customer_price' => 12.5,
        'customer_product_name' => 'Crochet winter set',
        'customer_description' => 'Warm and cosy',
    ]);
    expect($portfolio->platform_status)->toBeFalse();

    $productId = '17295929697122070'.random_int(10, 99);

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '852312', 'categories' => [['id' => '852312', 'name' => 'Knitwear', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/categories/852312/rules' => tiktokOk(['product_certifications' => [['id' => 'CERT-OPT', 'name' => 'Optional cert', 'is_required' => false]], 'responsible_person' => ['is_required' => false]]),
        '/categories/852312/attributes' => tiktokOk(['attributes' => [
            ['id' => '100392', 'name' => 'Pattern', 'is_required' => true, 'is_customizable' => true, 'values' => [['id' => '7001', 'name' => 'Plain'], ['id' => '7002', 'name' => 'No']]],
            ['id' => '100393', 'name' => 'Occasion', 'is_required' => false, 'values' => [['id' => '7003', 'name' => 'Party']]],
        ]]),
        '/product/202309/products/'.$productId => tiktokOk([
            'id' => $productId,
            'status' => 'ACTIVATE',
            'external_product_id' => (string) $portfolio->id,
            'audit' => ['status' => 'AUDITING'],
            'skus' => [['id' => '1729592969712207012', 'seller_sku' => 'CROCHET-1', 'inventory' => [['warehouse_id' => 'WH1', 'quantity' => 10]]]],
        ]),
        '/product/202309/products' => tiktokOk([
            'product_id' => $productId,
            'skus' => [['id' => '1729592969712207012', 'seller_sku' => 'CROCHET-1']],
            'warnings' => [['message' => 'The [brand_id] field is incorrect and has been automatically cleared by the system.']],
        ]),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio);

    expect($portfolio->platform_product_id)->toBe($productId)
        ->and($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->exist_in_platform)->toBeTrue()
        ->and($portfolio->errors_response)->toBeNull()
        ->and($portfolio->upload_warning)->toContain('[brand_id]')
        ->and(Arr::get($portfolio->data, 'tiktok_product.skus.0.id'))->toBe('1729592969712207012')
        ->and($portfolio->number_platform_possible_matches)->toBe(0)
        ->and(tiktokLastLog($portfolio)->status)->toBe(PlatformPortfolioLogsStatusEnum::OK);

    Http::assertSent(function (Request $request) use ($portfolio) {
        if (!str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/product/202309/products') || $request->method() !== 'POST') {
            return false;
        }

        $body = $request->data();

        return $body['title'] === 'Crochet winter set'
            && $body['description'] === 'Warm and cosy'
            && $body['category_id'] === '852312'
            && $body['external_product_id'] === (string) $portfolio->id
            && $body['product_attributes'] === [['id' => '100392', 'values' => [['id' => '7002', 'name' => 'No']]]]
            && $body['product_certifications'] === []
            && $body['skus'][0]['seller_sku'] === 'CROCHET-1'
            && $body['skus'][0]['price'] === ['amount' => '12.5', 'currency' => $this->shop->currency->code]
            && $body['skus'][0]['inventory'][0]['warehouse_id'] === 'WH1'
            && $body['package_dimensions']['unit'] === 'CENTIMETER';
    });
});

test('a recommended category the seller is not qualified for falls back to a category they can list in', function () {
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'RESTRICTED-1', 'customer_price' => 5]);

    $productId = '17295929697122072'.random_int(10, 99);

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '900001', 'categories' => [['id' => '900001', 'name' => 'Soap', 'is_leaf' => true, 'permission_statuses' => ['INVITE_ONLY']]]]),
        '/categories/900001/rules' => tiktokOk(['product_certifications' => []]),
        '/categories/852312/rules' => tiktokOk(['product_certifications' => []]),
        '/categories/852312/attributes' => tiktokOk(['attributes' => []]),
        '/product/202309/categories' => tiktokOk(['categories' => [['id' => '852312', 'name' => 'Knitwear', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/product/202309/products/'.$productId => tiktokOk(['id' => $productId, 'status' => 'ACTIVATE', 'external_product_id' => (string) $portfolio->id, 'skus' => [['id' => 'SKU-R', 'seller_sku' => 'RESTRICTED-1']]]),
        '/product/202309/products' => tiktokOk(['product_id' => $productId, 'skus' => [['id' => 'SKU-R', 'seller_sku' => 'RESTRICTED-1']]]),
    ]);

    StoreProductToTiktok::run($portfolio);

    Http::assertSent(fn (Request $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/product/202309/products')
        && $request->method() === 'POST'
        && $request->data()['category_id'] === '852312');
});

test('when the recommendation carries no permissions the seller category list decides the category is restricted', function () {
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'RESTRICTED-2', 'customer_price' => 5]);

    $productId = '17295929697122073'.random_int(10, 99);

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '900001']),
        '/categories/900001/rules' => tiktokOk(['product_certifications' => []]),
        '/categories/852312/rules' => tiktokOk(['product_certifications' => []]),
        '/categories/852312/attributes' => tiktokOk(['attributes' => []]),
        '/product/202309/categories' => tiktokOk(['categories' => [
            ['id' => '900001', 'name' => 'Soap', 'is_leaf' => true, 'permission_statuses' => ['INVITE_ONLY']],
            ['id' => '852312', 'name' => 'Knitwear', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']],
        ]]),
        '/product/202309/products/'.$productId => tiktokOk(['id' => $productId, 'status' => 'ACTIVATE', 'external_product_id' => (string) $portfolio->id, 'skus' => [['id' => 'SKU-R2', 'seller_sku' => 'RESTRICTED-2']]]),
        '/product/202309/products' => tiktokOk(['product_id' => $productId, 'skus' => [['id' => 'SKU-R2', 'seller_sku' => 'RESTRICTED-2']]]),
    ]);

    StoreProductToTiktok::run($portfolio);

    Http::assertSent(fn (Request $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/product/202309/products')
        && $request->method() === 'POST'
        && $request->data()['category_id'] === '852312');
});

test('a rejected upload keeps the portfolio unlisted with the tiktok message as the error', function () {
    $tiktokUser = tiktokChannel($this->customer);

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'REJECTED-1', 'customer_price' => 5]);

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '600009']),
        '/rules' => tiktokOk(['product_certifications' => []]),
        '/product/202309/categories' => tiktokOk(['categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/attributes' => tiktokOk(['attributes' => []]),
        '/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0]),
        '/product/202309/products' => tiktokError(12052901, 'The weight of the product cannot be 0'),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio);

    expect($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->exist_in_platform)->toBeFalse()
        ->and(Arr::get($portfolio->errors_response, 'message'))->toBe('The weight of the product cannot be 0')
        ->and(tiktokLastLog($portfolio)->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL);
});

test('a category that requires certifications with no safe fallback is never sent to tiktok and tells the customer what to do, PRE-140', function () {
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'CERT-1', 'customer_price' => 5]);

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '700001', 'categories' => [['id' => '700001', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/rules' => tiktokOk(['product_certifications' => [['id' => 'CERT-CE', 'is_required' => true]]]),
        '/product/202309/categories' => tiktokOk(['categories' => [['id' => '700001', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/attributes' => tiktokOk(['attributes' => []]),
        '/product/202309/products' => fn () => throw new RuntimeException('the create must not be called'),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio);

    expect($portfolio->platform_product_id)->toBeNull()
        ->and(Arr::get($portfolio->errors_response, 'message'))->toBe(StoreProductToTiktok::CERTIFICATIONS_REQUIRED_MESSAGE)
        ->and(tiktokLastLog($portfolio)->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL);
});

test('the packaging warning question is answered from the product label data in the shop language, and the fallback category is checked with the same answers, PRE-158', function () {
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'CERT-3', 'customer_price' => 5]);

    $packagingPhoto = ['id' => '7365861733472978694', 'is_required' => false, 'name' => 'Image of packaging', 'requirement_conditions' => [['attribute_id' => '102277', 'attribute_value_id' => '1000058', 'condition_type' => 'VALUE_ID_MATCH']]];
    $warningQuestion = ['id' => '102277', 'is_requried' => true, 'is_customizable' => false, 'name' => 'Y a-t-il un avertissement sur l\'emballage du produit?', 'values' => [['id' => '1000058', 'name' => 'Oui'], ['id' => '1000059', 'name' => 'Non']]];
    $productId = '17295929697122072'.random_int(10, 99);

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '600009', 'categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/rules' => tiktokOk(['product_certifications' => [$packagingPhoto]]),
        '/attributes' => tiktokOk(['attributes' => [$warningQuestion]]),
        '/product/202309/products/'.$productId => tiktokOk(['id' => $productId, 'status' => 'ACTIVATE', 'external_product_id' => (string) $portfolio->id, 'skus' => [['id' => 'SKU-FR', 'seller_sku' => 'CERT-3']]]),
        '/product/202309/products' => tiktokOk(['product_id' => $productId, 'skus' => [['id' => 'SKU-FR', 'seller_sku' => 'CERT-3']]]),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio);

    expect($portfolio->platform_product_id)->toBe($productId);
    Http::assertSent(fn (Request $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/product/202309/products')
        && $request->method() === 'POST'
        && $request->data()['product_attributes'] === [['id' => '102277', 'values' => [['id' => '1000059', 'name' => 'Non']]]]);

    $this->product->update(['gpsr_warnings' => 'Never leave a burning candle unattended']);
    $portfolio->update(['platform_product_id' => null, 'platform_product_variant_id' => null]);
    $warningProductId = '17295929697122073'.random_int(10, 99);
    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '600009', 'categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/rules' => tiktokOk(['product_certifications' => []]),
        '/attributes' => tiktokOk(['attributes' => [$warningQuestion]]),
        '/product/202309/products/'.$warningProductId => tiktokOk(['id' => $warningProductId, 'status' => 'ACTIVATE', 'external_product_id' => (string) $portfolio->id, 'skus' => [['id' => 'SKU-FR2', 'seller_sku' => 'CERT-3']]]),
        '/product/202309/products' => tiktokOk(['product_id' => $warningProductId, 'skus' => [['id' => 'SKU-FR2', 'seller_sku' => 'CERT-3']]]),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio->refresh());

    expect($portfolio->platform_product_id)->toBe($warningProductId);
    Http::assertSent(fn (Request $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/product/202309/products')
        && $request->method() === 'POST'
        && $request->data()['product_attributes'] === [['id' => '102277', 'values' => [['id' => '1000058', 'name' => 'Oui']]]]);

    $portfolio->update(['platform_product_id' => null, 'platform_product_variant_id' => null]);
    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '600009', 'categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/categories/600009/rules' => tiktokOk(['product_certifications' => [$packagingPhoto]]),
        '/categories/700002/rules' => tiktokOk(['product_certifications' => []]),
        '/attributes' => tiktokOk(['attributes' => [$warningQuestion]]),
        '/product/202309/categories' => tiktokOk(['categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']], ['id' => '700002', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/product/202309/products' => fn () => throw new RuntimeException('a product with a packaging warning must not be moved to another category to dodge its certification'),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio->refresh());

    expect($portfolio->platform_product_id)->toBeNull()
        ->and(Arr::get($portfolio->errors_response, 'message'))->toBe(StoreProductToTiktok::CERTIFICATIONS_REQUIRED_MESSAGE);
});

test('a fallback category tiktok did not answer for is never taken as safe, PRE-158', function () {
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'CERT-4', 'customer_price' => 5]);

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '700001', 'categories' => [['id' => '700001', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/categories/700001/rules' => tiktokOk(['product_certifications' => [['id' => 'CERT-CE', 'is_required' => true]]]),
        '/categories/700002/rules' => tiktokError(429, 'Too many requests'),
        '/attributes' => tiktokOk(['attributes' => []]),
        '/product/202309/categories' => tiktokOk(['categories' => [['id' => '700001', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']], ['id' => '700002', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/product/202309/products' => fn () => throw new RuntimeException('the create must not be called'),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio);

    expect($portfolio->platform_product_id)->toBeNull()
        ->and(Arr::get($portfolio->errors_response, 'message'))->toBe(StoreProductToTiktok::CERTIFICATIONS_REQUIRED_MESSAGE)
        ->and(cache()->get("tiktok_safe_category_v2_$tiktokUser->id"))->toBeNull();
});

test('tiktok refusing the create for missing certifications shows the customer what to do, PRE-158', function () {
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'CERT-2', 'customer_price' => 5]);

    $refusal = 'Invalid Parameter. Parameter `certifications` is invalid because certifications must include every certification required by the selected category. Use Get Category Rules to identify and provide the missing certifications, then retry.';

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '600009', 'categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/rules' => tiktokOk(['product_certifications' => []]),
        '/attributes' => tiktokOk(['attributes' => []]),
        '/product/202309/products' => tiktokError(12052700, $refusal),
    ]);

    $portfolio = StoreProductToTiktok::run($portfolio);

    expect($portfolio->platform_product_id)->toBeNull()
        ->and(PlatformResponseFormatter::make()->format(Arr::get($portfolio->errors_response, 'message'))['hint'])->toBe(StoreProductToTiktok::CERTIFICATIONS_REQUIRED_MESSAGE)
        ->and(tiktokLastLog($portfolio)->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL);
});

test('a category that needs a manufacturer or a responsible person the shop has not registered is never sent to tiktok, and a lookup tiktok refuses is not read as none, INI-799', function () {
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'COMPLY-1', 'customer_price' => 5]);

    $upload = function (array $manufacturers, array $responsiblePersons, array $create = []) use ($portfolio): Portfolio {
        fakeTiktok([
            '/categories/recommend' => tiktokOk(['leaf_category_id' => '600009', 'categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
            '/rules' => tiktokOk(['product_certifications' => [], 'manufacturer' => ['is_required' => true], 'responsible_person' => ['is_required' => true]]),
            '/attributes' => tiktokOk(['attributes' => []]),
            '/compliance/manufacturers/search' => $manufacturers,
            '/compliance/responsible_persons/search' => $responsiblePersons,
            '/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0]),
            ...$create,
        ]);

        return StoreProductToTiktok::run($portfolio);
    };
    $createWasSent = fn (Request $request) => $request->method() === 'POST' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/product/202309/products');

    $portfolio = $upload(tiktokOk(['manufacturers' => []]), tiktokOk(['responsible_persons' => [['id' => 'RP1']]]));
    expect(Arr::get($portfolio->errors_response, 'message'))->toBe(StoreProductToTiktok::MANUFACTURER_REQUIRED_MESSAGE)
        ->and(tiktokLastLog($portfolio)->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL);

    $portfolio = $upload(tiktokOk(['manufacturers' => [['id' => 'MF1']]]), tiktokOk(['responsible_persons' => []]));
    expect(Arr::get($portfolio->errors_response, 'message'))->toBe(StoreProductToTiktok::RESPONSIBLE_PERSON_REQUIRED_MESSAGE)
        ->and(tiktokLastLog($portfolio)->platform_errors)->toBeNull()
        ->and(PlatformResponseFormatter::make()->format(StoreProductToTiktok::MANUFACTURER_REQUIRED_MESSAGE)['hint'])->toContain('requires a manufacturer')
        ->and(PlatformResponseFormatter::make()->format(StoreProductToTiktok::RESPONSIBLE_PERSON_REQUIRED_MESSAGE)['hint'])->toContain('requires a responsible person')
        ->and(PlatformResponseFormatter::make()->format('Precondition Required. This operation requires category qualification for this restricted category. Apply through the Qualification Center in Seller Center and retry.')['hint'])->toContain('Qualification Center of TikTok Shop Seller Center')
        ->and(PlatformResponseFormatter::make()->format('Value Out Of Range. The parameter `product_image_dimensions for image 3` must be within the allowed range (at least 300 x 300 pixels). Please adjust and retry.')['hint'])->toContain('too small for TikTok');

    $portfolio = $upload(tiktokError(36009003, 'Internal error. Retry later.'), tiktokOk(['responsible_persons' => [['id' => 'RP1']]]));
    expect(Arr::get($portfolio->errors_response, 'message'))->toBe('Internal error. Retry later.')
        ->and(tiktokLastLog($portfolio)->response)->toBe('Internal error. Retry later.')
        ->and(Arr::get(tiktokLastLog($portfolio)->platform_errors, 'code'))->toBe(36009003);

    $portfolio = $upload(tiktokOk(['manufacturers' => [['id' => 'MF1']]]), tiktokError(36009003, ''));
    expect(Arr::get($portfolio->errors_response, 'message'))->toBe(StoreProductToTiktok::NO_ANSWER_MESSAGE);

    Http::assertNotSent($createWasSent);

    $portfolio = $upload(
        tiktokOk(['manufacturers' => [['id' => 'MF1']]]),
        tiktokOk(['responsible_persons' => [['id' => 'RP1']]]),
        ['/product/202309/products' => tiktokError(12052901, 'invalid params')]
    );
    expect(Arr::get($portfolio->errors_response, 'message'))->toBe('invalid params')
        ->and(tiktokLastLog($portfolio)->platform_errors)->toHaveKeys(['code', 'request_id'])
        ->and(Arr::get(tiktokLastLog($portfolio)->platform_errors, 'code'))->toBe(12052901);

    Http::assertSent(fn (Request $request) => $createWasSent($request)
        && $request->data()['manufacturer_ids'] === ['MF1']
        && $request->data()['responsible_person_ids'] === ['RP1']);
});

test('a bulk upload stops sending once tiktok says the shop is at its probation listing limit, in the words tiktok uses now, INI-799', function () {
    Event::fake([UploadProductToSalesChannelProgressEvent::class]);
    $tiktokUser = tiktokChannel($this->customer);
    cache()->forget("tiktok_safe_category_v2_$tiktokUser->id");

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'PROBATION-1', 'customer_price' => 5]);

    $refusal = 'Product(s) cannot be published. Reason: You are currently in a Shop probation period. Based on your probation tier, you are currently limited to 100 total product listings.';

    fakeTiktok([
        '/categories/recommend' => tiktokOk(['leaf_category_id' => '600009', 'categories' => [['id' => '600009', 'is_leaf' => true, 'permission_statuses' => ['AVAILABLE']]]]),
        '/rules' => tiktokOk(['product_certifications' => []]),
        '/attributes' => tiktokOk(['attributes' => []]),
        '/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0]),
        '/product/202309/products' => tiktokError(12052024, $refusal),
    ]);

    $bulkProgress = ['cache_key' => 'upload_progress_test_'.Str::random(8), 'total' => 2];
    Cache::put($bulkProgress['cache_key'].'_success', 0);
    Cache::put($bulkProgress['cache_key'].'_fail', 0);

    StoreNewProductToCurrentTiktok::make()->asJob($portfolio, $bulkProgress);
    $callsOfTheRefusedUpload = Http::recorded()->count();

    expect(Arr::get($portfolio->fresh()->errors_response, 'message'))->toBe($refusal)
        ->and($callsOfTheRefusedUpload)->toBeGreaterThan(0);

    $portfolio->update(['errors_response' => null]);
    StoreNewProductToCurrentTiktok::make()->asJob($portfolio, $bulkProgress);

    expect(Http::recorded()->count())->toBe($callsOfTheRefusedUpload)
        ->and(Arr::get($portfolio->fresh()->errors_response, 'message'))->toBe($refusal)
        ->and((int) Cache::get($bulkProgress['cache_key'].'_fail'))->toBe(2);
});

test('an image under 300 pixels is enlarged and an animated one goes to tiktok as a still, the rest as before, INI-799', function () {
    $tiktokUser = tiktokChannel($this->customer);
    config(['img-proxy.base_url' => 'http://imgproxy.test', 'img-proxy.key' => str_repeat('ab', 16), 'img-proxy.salt' => str_repeat('cd', 16)]);

    fakeTiktok([
        'imgproxy.test' => ['image' => 'bytes'],
        '/images/upload' => tiktokOk(['uri' => 'tos-image']),
    ]);

    $imageUrlFor = function (int $side, bool $isAnimated, string $extension) use ($tiktokUser): string {
        $media = Media::create([
            'group_id'              => $this->group->id,
            'ulid'                  => (string) Str::ulid(),
            'uuid'                  => (string) Str::uuid(),
            'name'                  => 'picture',
            'file_name'             => 'picture.'.$extension,
            'mime_type'             => 'image/'.$extension,
            'disk'                  => 'local',
            'collection_name'       => 'image',
            'size'                  => 4,
            'width'                 => $side,
            'height'                => $side,
            'is_animated'           => $isAnimated,
            'manipulations'         => [],
            'custom_properties'     => [],
            'generated_conversions' => [],
            'responsive_images'     => [],
        ]);

        expect(Arr::get(UploadProductImageToTiktok::run($tiktokUser, $media), 'data.uri'))->toBe('tos-image');

        return Http::recorded(fn (Request $request) => str_contains($request->url(), 'imgproxy.test'))->last()[0]->url();
    };

    expect($imageUrlFor(2000, false, 'jpeg'))->toContain('/rs::480:480::/')->not->toEndWith('.jpg')
        ->and($imageUrlFor(270, false, 'jpeg'))->toContain('/rs::480:480:1:/')->not->toEndWith('.jpg')
        ->and($imageUrlFor(450, true, 'gif'))->toContain('/rs::480:480::/')->toEndWith('.jpg');
});

test('a portfolio without a listing is matched by seller sku in the shape the retina table expects and can be adopted', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $productId  = '17295929697122071'.random_int(10, 99);

    fakeTiktok([
        '/product/202309/products/search' => tiktokOk(['products' => [
            ['id' => $productId, 'title' => 'Short Boat Invisible Socks', 'status' => 'ACTIVATE', 'skus' => [['id' => 'SKU-A', 'seller_sku' => 'SOCKS-1']]],
            ['id' => 'GONE', 'title' => 'Deleted listing', 'status' => 'DELETED', 'skus' => [['id' => 'SKU-B', 'seller_sku' => 'SOCKS-1']]],
        ], 'total_count' => 2]),
        '/product/202309/products/'.$productId => tiktokOk(['id' => $productId, 'title' => 'Short Boat Invisible Socks', 'status' => 'ACTIVATE', 'external_product_id' => 'seller-ref', 'skus' => [['id' => 'SKU-A', 'seller_sku' => 'SOCKS-1']]]),
    ]);

    $portfolio = StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'SOCKS-1']);
    $portfolio = CheckTiktokPortfolio::run($portfolio)->refresh();

    expect($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->has_valid_platform_product_id)->toBeFalse()
        ->and($portfolio->number_platform_possible_matches)->toBe(1)
        ->and(Arr::get($portfolio->platform_possible_matches, 'matches_labels'))->toBe(['Short Boat Invisible Socks'])
        ->and(Arr::get($portfolio->platform_possible_matches, 'raw_data'))->toBe([['id' => $productId, 'name' => 'Short Boat Invisible Socks', 'images' => []]]);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/products/search') && $request->data() === ['seller_skus' => ['SOCKS-1']]);

    MatchPortfolioToCurrentTiktokProduct::run($portfolio, ['platform_product_id' => Arr::get($portfolio->platform_possible_matches, 'raw_data.0.id')]);
    $portfolio->refresh();

    expect($portfolio->platform_product_id)->toBe($productId)
        ->and($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->exist_in_platform)->toBeTrue()
        ->and($portfolio->number_platform_possible_matches)->toBe(0)
        ->and(Arr::get($portfolio->data, 'tiktok_product.skus.0.id'))->toBe('SKU-A');
});

test('a listing tiktok no longer knows is marked broken and searched again by sku, a failed review keeps the listing with the reasons', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-STALE');
    $portfolio->update(['sku' => 'STALE-1']);

    fakeTiktok([
        '/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0]),
        '/product/202309/products/TT-STALE' => tiktokError(12052901, 'product not found'),
    ]);
    $portfolio = CheckTiktokPortfolio::run($portfolio)->refresh();

    expect($portfolio->has_valid_platform_product_id)->toBeTrue()
        ->and($portfolio->exist_in_platform)->toBeFalse()
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->number_platform_possible_matches)->toBe(0);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/products/search') && $request->data() === ['seller_skus' => ['STALE-1']]);

    fakeTiktok([
        '/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0]),
        '/product/202309/products/TT-STALE' => tiktokOk(['id' => 'TT-STALE', 'status' => 'DELETED', 'skus' => [['id' => 'SKU1']]]),
    ]);
    Http::assertSentCount(2);
    $portfolio = CheckTiktokPortfolio::run($portfolio)->refresh();
    expect($portfolio->exist_in_platform)->toBeTrue()
        ->and($portfolio->platform_status)->toBeFalse();

    fakeTiktok([
        '/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0]),
        '/product/202309/products/TT-STALE' => tiktokOk([
            'id' => 'TT-STALE',
            'status' => 'FAILED',
            'audit' => ['status' => 'FAILED'],
            'audit_failed_reasons' => [['position' => 'product', 'reasons' => ['violate listing rules'], 'suggestions' => ['Please check and resubmit.']]],
            'skus' => [['id' => 'SKU1']],
        ]),
    ]);
    $portfolio = CheckTiktokPortfolio::run($portfolio)->refresh();
    expect($portfolio->exist_in_platform)->toBeTrue()
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->upload_warning)->toBe('violate listing rules Please check and resubmit.');
});

test('a never uploaded tiktok portfolio counts as broken on the channel', function () {
    $tiktokUser = tiktokChannel($this->customer);

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    StorePortfolio::make()->action($tiktokUser->customerSalesChannel, $this->product, []);

    $channel = $tiktokUser->customerSalesChannel->refresh();
    expect($channel->number_portfolios)->toBe(1)
        ->and($channel->number_portfolio_broken)->toBe(1);
});

test('the stock push sends the capped quantity for the listed sku at the channel warehouse and records failures', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $channel    = $tiktokUser->customerSalesChannel;
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-STOCK', 'SKU-STOCK');
    $this->product->update(['available_quantity' => 250, 'available_quantity_updated_at' => now()->subDay()]);
    $channel->update(['max_quantity_advertise' => 80, 'stock_threshold' => 5, 'stock_update' => true]);

    fakeTiktok(['/inventory/update' => tiktokOk(['errors' => []])]);
    UpdateTiktokInventory::run($portfolio, $channel);
    $portfolio->refresh();

    expect($portfolio->last_stock_value)->toBe(80)
        ->and($portfolio->stock_last_updated_at)->not->toBeNull()
        ->and($channel->refresh()->ban_stock_update_util)->toBeNull();
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/product/202309/products/TT-STOCK/inventory/update')
        && $request->data() === ['skus' => [['id' => 'SKU-STOCK', 'inventory' => [['warehouse_id' => 'WH1', 'quantity' => 80]]]]]);

    $this->product->update(['available_quantity' => 60]);
    fakeTiktok(['/inventory/update' => tiktokOk(['errors' => [['code' => 12052990, 'message' => 'Check failed', 'detail' => ['sku_id' => 'SKU-STOCK', 'extra_errors' => [['warehouse_id' => 'WH1', 'code' => 12052097, 'message' => 'The warehouse does not exist']]]]]])]);
    UpdateTiktokInventory::run($portfolio, $channel);
    $portfolio->refresh();

    expect($portfolio->last_stock_value)->toBe(80)
        ->and($portfolio->stock_last_fail_updated_at)->not->toBeNull()
        ->and($channel->refresh()->ban_stock_update_util?->gt(now()))->toBeTrue()
        ->and(tiktokLastLog($portfolio)->response)->toContain('Check failed');

    $portfolio->update(['stock_last_fail_updated_at' => null]);
    fakeTiktok(['/inventory/update' => tiktokError(105002, 'Access token is invalid')]);
    UpdateTiktokInventory::run($portfolio, $channel);
    $portfolio->refresh();

    expect($portfolio->last_stock_value)->toBe(80)
        ->and($portfolio->stock_last_fail_updated_at)->not->toBeNull()
        ->and(tiktokLastLog($portfolio)->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL)
        ->and(tiktokLastLog($portfolio)->response)->toContain('Access token is invalid');
});

test('the hourly stock sync only queues listed portfolios of open channels tiktok still authorises', function () {
    Queue::fake();
    $tiktokUser = tiktokChannel($this->customer);
    $channel    = $tiktokUser->customerSalesChannel;
    $channel->update(['stock_update' => true]);
    $this->product->update(['available_quantity' => 250, 'available_quantity_updated_at' => now()->subDay()]);

    $listed = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-SYNC');

    fakeTiktok(tiktokShopFixtures($tiktokUser));
    UpdateInventoryTiktokProducts::run($channel);
    UpdateTiktokInventory::assertPushed(fn (UpdateTiktokInventory $job, array $arguments) => $arguments[0]->id === $listed->id);
    UpdateTiktokInventory::assertPushed(1);

    $listed->update(['platform_status' => false]);
    UpdateInventoryTiktokProducts::run($channel);
    UpdateTiktokInventory::assertPushed(1);
    $listed->update(['platform_status' => true]);

    fakeTiktok(['/authorization/' => tiktokError(105002, 'Access token is invalid')]);
    UpdateInventoryTiktokProducts::run($channel);
    UpdateTiktokInventory::assertPushed(1);
    expect($channel->refresh()->ban_stock_update_util?->gt(now()))->toBeTrue();

    $channel->update(['ban_stock_update_util' => null, 'status' => CustomerSalesChannelStatusEnum::CLOSED]);
    fakeTiktok(tiktokShopFixtures($tiktokUser));
    UpdateInventoryTiktokProducts::run($channel);
    UpdateTiktokInventory::assertPushed(1);
});

test('the oauth callback stores the seller with its shop and default warehouse and a repeat authorisation reuses the channel', function () {
    $tokenResponse = fn () => ['code' => 0, 'message' => 'success', 'request_id' => 'r', 'data' => [
        'access_token' => 'fresh-access',
        'access_token_expire_in' => now()->addDay()->timestamp,
        'refresh_token' => 'fresh-refresh',
        'refresh_token_expire_in' => now()->addMonth()->timestamp,
        'open_id' => 'OPEN-'.$this->customer->id,
        'seller_name' => 'Maomao beauty shop',
        'seller_base_region' => 'GB',
        'user_type' => 0,
    ]];

    fakeTiktok(array_merge(['/api/v2/token/get' => $tokenResponse()], tiktokShopFixtures(new TiktokUser())));

    $response = AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code', 'state' => tiktokSignedState($this->customer)]);

    $tiktokUser = TiktokUser::where('customer_id', $this->customer->id)->firstOrFail();
    $channel    = $tiktokUser->customerSalesChannel;

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())->toContain('tiktok/onboarding?tiktok_code=')
        ->and($tiktokUser->tiktok_id)->toBe('OPEN-'.$this->customer->id)
        ->and($tiktokUser->access_token)->toBe('fresh-access')
        ->and($tiktokUser->tiktok_warehouse_id)->toBe('WH-DEFAULT')
        ->and($tiktokUser->tiktok_shop_id)->toBeNull()
        ->and(Arr::get($tiktokUser->data, 'authorized_shop.0.cipher'))->toBe('GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3')
        ->and($channel->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED)
        ->and($channel->can_connect_to_platform)->toBeTrue()
        ->and($channel->platform_status)->toBeFalse()
        ->and($channel->name)->toBe('Maomao beauty shop');

    Config::set('inertia.pages.paths', [resource_path('js/Pages/AikuPublic')]);
    $this->withoutVite();
    $this->get($response->getTargetUrl())->assertInertia(fn (AssertableInertia $page) => $page->component('Tiktok/TiktokOnboarding')->where('success', true)->where('name', 'Maomao beauty shop')->etc());
    $this->get(route('aiku-public.tiktok.onboarding', ['tiktok_code' => base64_encode(json_encode(['tiktok_user_id' => $tiktokUser->id]))]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('success', false)->where('name', null)->etc());

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/event/202309/webhooks')
        && $request->method() === 'PUT'
        && Arr::get($request->data(), 'event_type') === 'ORDER_STATUS_CHANGE');

    fakeTiktok(['/product/202309/products/search' => tiktokOk(['products' => [], 'total_count' => 0])]);
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);

    fakeTiktok(array_merge(['/api/v2/token/get' => $tokenResponse()], tiktokShopFixtures($tiktokUser)));
    AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code-2', 'state' => tiktokSignedState($this->customer)]);

    expect(TiktokUser::withTrashed()->where('customer_id', $this->customer->id)->count())->toBe(1)
        ->and($this->customer->customerSalesChannels()->count())->toBe(1);

    CloseCustomerSalesChannel::make()->handle($channel);
    expect($channel->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($tiktokUser->fresh()->trashed())->toBeTrue()
        ->and($portfolio->refresh()->status)->toBeFalse();

    fakeTiktok(array_merge(['/api/v2/token/get' => $tokenResponse()], tiktokShopFixtures($tiktokUser)));
    AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code-3', 'state' => tiktokSignedState($this->customer)]);
    $channel->refresh();

    expect(TiktokUser::withTrashed()->where('customer_id', $this->customer->id)->count())->toBe(1)
        ->and($this->customer->customerSalesChannels()->count())->toBe(1)
        ->and($tiktokUser->fresh()->trashed())->toBeFalse()
        ->and($channel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($channel->closed_at)->toBeNull()
        ->and($channel->name)->toBe('Maomao beauty shop')
        ->and($channel->user?->id)->toBe($tiktokUser->id)
        ->and($portfolio->refresh()->status)->toBeTrue();
});

test('picking the shop makes the channel ready and the check reads the shop name from the authorised list', function () {
    $tiktokUser = tiktokChannel($this->customer, ['tiktok_shop_id' => null, 'tiktok_shop_chiper' => null]);
    UpdateCustomerSalesChannel::run($tiktokUser->customerSalesChannel, ['state' => CustomerSalesChannelStateEnum::AUTHENTICATED, 'platform_status' => false]);

    fakeTiktok(tiktokShopFixtures($tiktokUser));
    $channel = CheckTiktokChannel::run($tiktokUser);
    expect($channel->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED)
        ->and($channel->platform_status)->toBeFalse()
        ->and($channel->can_connect_to_platform)->toBeTrue();

    $tiktokUser = UpdateTiktokUser::make()->action($tiktokUser, ['tiktok_shop_id' => '7000714532876273420', 'tiktok_shop_chiper' => 'GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3']);
    $channel    = $tiktokUser->customerSalesChannel->refresh();

    expect($channel->state)->toBe(CustomerSalesChannelStateEnum::READY)
        ->and($channel->platform_status)->toBeTrue()
        ->and($channel->name)->toBe('Maomao beauty shop');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/logistics/202309/warehouses')
        && str_contains($request->url(), 'shop_cipher=GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3'));
});

test('a multi region account talks to the chosen shop and a warehouse that shop no longer lists is replaced by its default', function () {
    $tiktokUser = tiktokChannel($this->customer, ['tiktok_warehouse_id' => 'WH-STALE']);
    $chosenShop = ['id' => $tiktokUser->tiktok_shop_id, 'name' => 'Awaura.es', 'region' => 'ES', 'cipher' => $tiktokUser->tiktok_shop_chiper];
    $tiktokUser->update(['data' => ['authorized_shop' => [['id' => 'SHOP-DE', 'name' => 'Awaura.es_Germany', 'region' => 'DE', 'cipher' => 'CIPHER-DE'], $chosenShop]]]);

    fakeTiktok(array_merge(tiktokShopFixtures($tiktokUser), [
        '/authorization/' => tiktokOk(['shops' => [['id' => 'SHOP-DE', 'name' => 'Awaura.es_Germany', 'region' => 'DE', 'cipher' => 'CIPHER-DE'], $chosenShop]]),
    ]));
    CheckTiktokChannel::run($tiktokUser);

    expect($tiktokUser->refresh()->tiktok_warehouse_id)->toBe('WH-DEFAULT');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/logistics/202309/warehouses')
        && str_contains($request->url(), 'shop_cipher='.$tiktokUser->tiktok_shop_chiper));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'shop_cipher=CIPHER-DE'));

    CheckTiktokChannel::run($tiktokUser->refresh());
    expect($tiktokUser->refresh()->tiktok_warehouse_id)->toBe('WH-DEFAULT');
});

test('picking a shop tiktok holds no warehouse for keeps the channel incomplete and tells the customer why', function () {
    $tiktokUser = tiktokChannel($this->customer, ['tiktok_shop_id' => null, 'tiktok_shop_chiper' => null, 'tiktok_warehouse_id' => null]);
    UpdateCustomerSalesChannel::run($tiktokUser->customerSalesChannel, ['state' => CustomerSalesChannelStateEnum::AUTHENTICATED, 'platform_status' => false]);
    $tiktokUser->update(['data' => ['authorized_shop' => Arr::get(tiktokShopFixtures($tiktokUser), '/authorization/.data.shops')]]);

    $channelResource = fn () => RetinaCustomerSalesChannelResource::make($tiktokUser->customerSalesChannel->refresh())->resolve();
    expect($channelResource()['tiktok_shop_has_no_warehouse'])->toBeFalse();

    fakeTiktok(array_merge(tiktokShopFixtures($tiktokUser), ['/logistics/' => tiktokOk([])]));
    $tiktokUser = UpdateTiktokUser::make()->action($tiktokUser, ['tiktok_shop_id' => '7000714532876273420', 'tiktok_shop_chiper' => 'GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3']);

    expect($tiktokUser->refresh()->tiktok_warehouse_id)->toBeNull()
        ->and($tiktokUser->customerSalesChannel->refresh()->platform_status)->toBeFalse()
        ->and($channelResource()['tiktok_shop_has_no_warehouse'])->toBeTrue()
        ->and($channelResource()['platform_completion'])->toBeFalsy();
});

test('tiktok answer to the warehouse list is kept and logged when it gives no default, and a refusal never wipes the listed warehouses, PRE-235', function () {
    $tiktokUser = tiktokChannel($this->customer, ['tiktok_warehouse_id' => null]);
    Log::spy();

    $emptyAnswer = tiktokOk([]);
    fakeTiktok(array_merge(tiktokShopFixtures($tiktokUser), ['/logistics/' => $emptyAnswer]));
    CheckTiktokChannel::run($tiktokUser);

    expect($tiktokUser->refresh()->tiktok_warehouse_id)->toBeNull()
        ->and(Arr::get($tiktokUser->data, 'warehouses_answer'))->toMatchArray([
            'code'       => 0,
            'message'    => 'Success',
            'request_id' => $emptyAnswer['request_id'],
            'warehouses' => 0,
        ]);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'TikTok listed no default warehouse for the shop'
        && $context['tiktok_user_id'] === $tiktokUser->id
        && $context['answer']['request_id'] === $emptyAnswer['request_id'])->once();

    fakeTiktok(tiktokShopFixtures($tiktokUser));
    CheckTiktokChannel::run($tiktokUser->refresh());
    $listedWarehouses = Arr::get($tiktokUser->refresh()->data, 'warehouse');

    expect($tiktokUser->tiktok_warehouse_id)->toBe('WH-DEFAULT')
        ->and($listedWarehouses)->toHaveCount(2)
        ->and(Arr::get($tiktokUser->data, 'warehouses_answer.warehouses'))->toBe(2);

    $refusal = tiktokError(36009004, 'The shop is not authorised for this API');
    fakeTiktok(array_merge(tiktokShopFixtures($tiktokUser), ['/logistics/' => $refusal]));
    CheckTiktokChannel::run($tiktokUser);

    expect($tiktokUser->refresh()->tiktok_warehouse_id)->toBe('WH-DEFAULT')
        ->and(Arr::get($tiktokUser->data, 'warehouse'))->toBe($listedWarehouses)
        ->and(Arr::get($tiktokUser->data, 'warehouses_answer'))->toMatchArray([
            'code'       => 36009004,
            'message'    => 'The shop is not authorised for this API',
            'request_id' => $refusal['request_id'],
            'warehouses' => null,
        ]);
});

test('an expired access token is refreshed before the call and a failed refresh keeps the current tokens', function () {
    $tiktokUser = tiktokChannel($this->customer, ['access_token_expire_in' => (string) now()->subMinute()->timestamp]);

    fakeTiktok(array_merge([
        '/api/v2/token/refresh' => ['code' => 0, 'message' => 'success', 'request_id' => 'r', 'data' => [
            'access_token' => 'renewed-access',
            'access_token_expire_in' => now()->addDay()->timestamp,
            'refresh_token' => 'renewed-refresh',
            'refresh_token_expire_in' => now()->addMonth()->timestamp,
            'open_id' => $tiktokUser->tiktok_id,
            'seller_name' => 'Maomao beauty shop',
        ]],
    ], tiktokShopFixtures($tiktokUser)));

    $shops = $tiktokUser->getAuthorizedShop();
    $tiktokUser->refresh();

    expect(Arr::get($shops, 'data.shops.0.id'))->toBe($tiktokUser->tiktok_shop_id)
        ->and($tiktokUser->access_token)->toBe('renewed-access')
        ->and($tiktokUser->refresh_token)->toBe('renewed-refresh')
        ->and((int) $tiktokUser->access_token_expire_in)->toBeGreaterThan(now()->timestamp);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/v2/token/refresh') && str_contains($request->url(), 'refresh_token=refresh-token'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/authorization/202309/shops') && $request->hasHeader('x-tts-access-token', 'renewed-access'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/authorization/202309/shops') && $request->hasHeader('x-tts-access-token', 'access-token'));

    $tiktokUser->update(['access_token_expire_in' => (string) now()->subMinute()->timestamp]);
    fakeTiktok(array_merge([
        '/api/v2/token/refresh' => ['code' => 36004004, 'message' => 'refresh token is invalid or expired', 'request_id' => 'r', 'data' => null],
        '/authorization/' => tiktokError(105002, 'Access token is invalid'),
    ]));

    $shops = $tiktokUser->getAuthorizedShop();
    $tiktokUser->refresh();

    expect(Arr::get($shops, 'error'))->toBeTrue()
        ->and($tiktokUser->access_token)->toBe('renewed-access')
        ->and($tiktokUser->refresh_token)->toBe('renewed-refresh');

    expect($tiktokUser->customerSalesChannel->refresh()->platform_status)->toBeTrue();

    $tiktokUser->update(['refresh_token_expire_in' => (string) now()->subMinute()->timestamp]);
    $shops = $tiktokUser->getAuthorizedShop();
    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), '/api/v2/token/refresh'))->count())->toBe(2)
        ->and(Arr::get($shops, 'error'))->toBeTrue()
        ->and(Arr::get($shops, 'data'))->toContain('authorisation of this channel has expired')
        ->and($tiktokUser->customerSalesChannel->refresh()->platform_status)->toBeFalse()
        ->and(fn () => GetTiktokOrdersApi::make()->handle($tiktokUser))->toThrow(\Exception::class, 'authorisation of this channel has expired');
});

test('closing the channel soft deletes the tiktok user and stops the webhook from finding the shop', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $channel    = $tiktokUser->customerSalesChannel;

    CloseCustomerSalesChannel::make()->handle($channel);

    expect($channel->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($tiktokUser->fresh()->trashed())->toBeTrue()
        ->and(TiktokUser::where('tiktok_shop_id', $tiktokUser->tiktok_shop_id)->exists())->toBeFalse();

    fakeTiktok([]);
    expect(fn () => HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, '1')))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    Http::assertNothingSent();
});

test('a retina customer reads the authorised shops of their own tiktok account without tokens and never those of another customer', function () {
    $ownTiktokUser   = tiktokChannel($this->customer);
    $otherTiktokUser = tiktokChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()));

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    actingAs(tiktokRetinaWebUser($this->customer), 'retina');

    $this->getJson(route('retina.json.dropshipping.customer_sales_channel.tiktok_user.show', $otherTiktokUser->id))->assertForbidden();

    $response = $this->getJson(route('retina.json.dropshipping.customer_sales_channel.tiktok_user.show', $ownTiktokUser->id))
        ->assertOk()
        ->assertJsonPath('data.authorized_shop.0.id', $ownTiktokUser->tiktok_shop_id);

    expect($response->getContent())->not->toContain('access-token')->not->toContain('refresh-token');
});

test('retina tiktok write routes act on the customer own channel and refuse the channel of another customer', function () {
    Queue::fake();
    $ownTiktokUser   = tiktokChannel($this->customer);
    $otherTiktokUser = tiktokChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()));
    $ownPortfolio    = tiktokListedPortfolio($ownTiktokUser, $this->product, 'OWN-PRODUCT');
    $otherPortfolio  = tiktokListedPortfolio($otherTiktokUser, $this->product, 'OTHER-PRODUCT');

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    actingAs(tiktokRetinaWebUser($this->customer), 'retina');

    $this->getJson(route('retina.models.dropshipping.tiktok.check', $otherTiktokUser->id))->assertForbidden();
    $this->getJson(route('retina.models.dropshipping.tiktok.product.sync', $otherTiktokUser->id))->assertForbidden();
    $this->postJson(route('retina.models.customer_sales_channel.tiktok_sync_all_stored_items', $otherTiktokUser->customer_sales_channel_id))->assertForbidden();

    StoreProductToTiktok::mock()->shouldReceive('handle')->once();
    MatchPortfolioToCurrentTiktokProduct::mock()->shouldReceive('handle')->once();
    CreateNewAllPortfoliosToTiktok::mock()->shouldReceive('handle')->once();
    CheckTiktokChannel::partialMock()->shouldReceive('handle')->twice()->andReturn($ownTiktokUser->customerSalesChannel);

    $writes = fn (TiktokUser $tiktokUser, Portfolio $portfolio) => [
        $this->postJson(route('retina.models.portfolio.store_new_tiktok_product', $portfolio->id)),
        $this->postJson(route('retina.models.portfolio.match_to_existing_tiktok_product', $portfolio->id), ['platform_product_id' => 'P1']),
        $this->postJson(route('retina.models.dropshipping.tiktok.batch_all', $tiktokUser->customer_sales_channel_id)),
        $this->postJson(route('retina.models.dropshipping.tiktok.batch_upload', $tiktokUser->customer_sales_channel_id), ['portfolios' => [$portfolio->id]]),
        $this->patchJson(route('retina.models.dropshipping.tiktok.update', $tiktokUser->id), ['name' => 'Renamed shop']),
        $this->deleteJson(route('retina.models.dropshipping.tiktok.delete', $tiktokUser->id)),
    ];

    foreach ($writes($otherTiktokUser, $otherPortfolio) as $response) {
        $response->assertForbidden();
    }
    expect($otherTiktokUser->fresh())->not->toBeNull()->name->toBe('Maomao beauty shop');

    $this->getJson(route('retina.models.dropshipping.tiktok.check', $ownTiktokUser->id))->assertSuccessful();
    foreach ($writes($ownTiktokUser, $ownPortfolio) as $response) {
        $response->assertSuccessful();
    }
    expect(TiktokUser::find($ownTiktokUser->id))->toBeNull();
});

function tiktokRetinaWebUser(Customer $customer): WebUser
{
    $username = 'tiktok-'.Str::lower(Str::random(8));

    return StoreWebUser::make()->action($customer, ['username' => $username, 'email' => $username.'@testmail.com', 'password' => 'test']);
}

test('package dimensions convert the metre marketing dimensions to centimetres and fall back only for a missing side', function () {
    $this->product->update(['marketing_dimensions' => ['l' => 0.3, 'w' => 0.23, 'h' => 0, 'units' => 'cm']]);

    expect(StoreProductToTiktok::packageDimensions($this->product->refresh()))->toBe([
        'width'  => '23.00',
        'length' => '30.00',
        'height' => '10.00',
        'unit'   => 'CENTIMETER',
    ]);
});

test('the tiktok shipper is looked up in the order organisation, never taken from another organisation', function () {
    $otherOrganisation = Organisation::where('code', 'other')->first()
        ?? StoreOrganisation::make()->action(
            $this->group,
            array_merge(Organisation::factory()->definition(), ['code' => 'other', 'type' => OrganisationTypeEnum::SHOP])
        );

    $providerName = 'Tk'.Str::random(6).' Express';
    $code         = Str::slug(substr($providerName, 0, 8));

    $otherOrganisationShipper = StoreShipper::make()->action($otherOrganisation, [
        'code'     => $code,
        'name'     => $providerName,
        'trade_as' => 'Other org',
    ]);

    $shipper = ProcessTiktokOrderShipment::make()->getShipper($this->organisation, $providerName);

    expect($shipper->id)->not->toBe($otherOrganisationShipper->id)
        ->and($shipper->organisation_id)->toBe($this->organisation->id)
        ->and($shipper->code)->toBe($code)
        ->and($shipper->name)->toBe($providerName.' (TikTok)')
        ->and($otherOrganisationShipper->refresh()->organisation_id)->toBe($otherOrganisation->id)
        ->and(ProcessTiktokOrderShipment::make()->getShipper($this->organisation, $providerName)->id)->toBe($shipper->id);
});

function tiktokOrderWithTwoDeliveryNotes(TiktokUser $tiktokUser, $product): array
{
    $portfolio = tiktokListedPortfolio($tiktokUser, $product, 'TT-TWO-NOTES');
    $orderId   = '5764614130388'.random_int(10000, 99999);

    fakeTiktokOrderIntake(
        [tiktokOrder($orderId, [['product_id' => 'TT-TWO-NOTES']])],
        ['TT-TWO-NOTES' => ['external_product_id' => (string) $portfolio->id]]
    );
    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $orderId));

    $order = Order::where('platform_order_id', $orderId)->firstOrFail();

    $deliveryNotes = [];
    foreach (['first', 'second'] as $position) {
        $deliveryNotes[] = StoreDeliveryNote::make()->action($order, [
            'reference'        => 'DN-TT-'.$position.'-'.Str::random(6),
            'state'            => DeliveryNoteStateEnum::UNASSIGNED,
            'date'             => date('Y-m-d'),
            'delivery_address' => new Address(Address::factory()->definition()),
            'warehouse_id'     => $order->organisation->warehouses()->value('id') ?? createWarehouse()->id,
        ]);
    }

    return [$order->refresh(), ...$deliveryNotes];
}

test('the tiktok shipment is stored on the delivery note it was asked for, never on the order first note, HELP-4759', function () {
    $tiktokUser = tiktokChannel($this->customer);
    [$order, $firstDeliveryNote, $secondDeliveryNote] = tiktokOrderWithTwoDeliveryNotes($tiktokUser, $this->product);

    fakeTiktok([
        '/order/202309/orders' => tiktokOk(['orders' => [['id' => $order->platform_order_id, 'status' => 'AWAITING_SHIPMENT', 'packages' => []]]]),
        '/shipping_documents'  => tiktokOk(['doc_url' => 'https://tiktok.test/label.pdf']),
        '/ship'                => tiktokOk([]),
        '/packages/PKG-TT-1'   => tiktokOk(['shipping_provider_id' => 'SP-1', 'shipping_provider_name' => 'Royal Mail', 'tracking_number' => 'TT-TRK-1']),
        '/fulfillment/202512/packages' => tiktokOk(['package_id' => 'PKG-TT-1']),
    ]);

    ProcessTiktokOrderShipment::run($order, $secondDeliveryNote);

    expect($secondDeliveryNote->shipments()->count())->toBe(1)
        ->and($secondDeliveryNote->shipments()->first()->tracking)->toBe('TT-TRK-1')
        ->and($secondDeliveryNote->shipments()->first()->combined_label_url)->toBe('https://tiktok.test/label.pdf')
        ->and($firstDeliveryNote->shipments()->count())->toBe(0);

    $requestsBefore = Http::recorded()->count();
    ProcessTiktokOrderShipment::run($order, $secondDeliveryNote);

    expect(Http::recorded()->count())->toBe($requestsBefore)
        ->and($secondDeliveryNote->shipments()->count())->toBe(1);
});

test('a tiktok error getting the shipment reaches the user and stores nothing, HELP-4759', function () {
    $tiktokUser = tiktokChannel($this->customer);
    [$order, , $secondDeliveryNote] = tiktokOrderWithTwoDeliveryNotes($tiktokUser, $this->product);

    fakeTiktok([
        '/order/202309/orders' => tiktokError(36009003, 'Order status is not allowed for this operation'),
    ]);

    expect(fn () => ProcessTiktokOrderShipment::run($order, $secondDeliveryNote))
        ->toThrow(ValidationException::class, 'Order status is not allowed for this operation')
        ->and($secondDeliveryNote->shipments()->count())->toBe(0);
});

/**
 * @return array{0: TiktokUser, 1: PalletReturn, 2: \App\Models\Fulfilment\PalletStoredItem}
 */
function tiktokFulfilmentOrder(object $ctx, int $ordered, int $onPallet, bool $syncOn = true): array
{
    require_once __DIR__.'/../../Support/MobileFulfilmentOutboundHelpers.php';

    $warehouse          = createWarehouse();
    $fulfilment         = \Tests\Feature\mfoFulfilment($ctx->organisation, $warehouse);
    $fulfilmentCustomer = \Tests\Feature\mfoCustomer($fulfilment);
    $stock              = \Tests\Feature\mfoStock(\Tests\Feature\mfoPallet($fulfilmentCustomer, $warehouse, \Tests\Feature\mfoLocation($warehouse)), \Tests\Feature\mfoStoredItem($fulfilmentCustomer), $onPallet);
    $palletReturn       = \Tests\Feature\mfoItemsReturn($fulfilmentCustomer, $warehouse, [[$stock, $ordered]]);

    $tiktokUser = tiktokChannel($fulfilmentCustomer->customer);
    $tiktokUser->customerSalesChannel->update(['settings' => [SyncTiktokFulfilmentOrderStatus::SETTING => $syncOn]]);

    $palletReturn->update([
        'customer_sales_channel_id' => $tiktokUser->customer_sales_channel_id,
        'platform_id'               => $tiktokUser->platform_id,
        'platform_order_id'         => '5769'.random_int(100000000, 999999999),
        'is_shipping_by_external'   => true,
    ]);

    return [$tiktokUser->refresh(), $palletReturn->refresh(), $stock->refresh()];
}

test('a fulfilment order tiktok shows as sent is dispatched once without moving stock and frees what it held, HELP-4974', function () {
    [$tiktokUser, $palletReturn, $stock] = tiktokFulfilmentOrder($this, ordered: 2, onPallet: 10);

    expect($stock->getQuantityReservedInOtherReturns(null))->toEqual(2.0);

    fakeTiktokOrderIntake([tiktokOrder($palletReturn->platform_order_id, [['product_id' => 'TT-FUL']], ['status' => 'IN_TRANSIT', 'shipping_type' => 'TIKTOK'])]);
    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $palletReturn->platform_order_id, 'IN_TRANSIT'));

    $palletReturn->refresh();
    expect($palletReturn->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and((float) $stock->refresh()->quantity)->toBe(10.0)
        ->and($stock->getQuantityReservedInOtherReturns(null))->toEqual(0.0)
        ->and(StoredItemMovement::where('pallet_return_id', $palletReturn->id)->count())->toBe(0)
        ->and($palletReturn->internal_notes)->toContain('aiku stock is left as it is')
        ->and($palletReturn->transactions()->where('is_auto_assign', false)->count())->toBe(0)
        ->and(Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), '/shipping_info/'))->count())->toBe(0);

    HandleOrderIncomingTiktok::run(tiktokWebhookPayload($tiktokUser, $palletReturn->platform_order_id, 'DELIVERED'));

    expect($palletReturn->refresh()->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and(StoredItemMovement::where('pallet_return_id', $palletReturn->id)->count())->toBe(0);
});

test('a sent order is charged per parcel, item and free gift at the customer agreed prices, only when it arrived from the charge date, and one cancelled after its label pays the pick fee, HELP-4974', function () {
    [$tiktokUser, $palletReturn] = tiktokFulfilmentOrder($this, ordered: 2, onPallet: 10);
    $fulfilmentCustomer          = $palletReturn->fulfilmentCustomer;
    $shop                        = $fulfilmentCustomer->fulfilment->shop;

    $services = collect(['consignment' => 1.00, 'pick' => 0.10, 'gift' => 0.05])->map(fn (float $price, string $charge) => \App\Actions\Billables\Service\StoreService::make()->action($shop, [
        'price' => $price,
        'unit'  => 'service',
        'code'  => 'TT-'.strtoupper($charge).'-'.$palletReturn->id,
        'name'  => 'TikTok '.$charge,
        'state' => \App\Enums\Billables\Service\ServiceStateEnum::ACTIVE,
    ]));

    $rentalAgreement = \App\Actions\Fulfilment\RentalAgreement\StoreRentalAgreement::make()->action($fulfilmentCustomer, [
        'state'         => \App\Enums\Fulfilment\RentalAgreement\RentalAgreementStateEnum::ACTIVE,
        'billing_cycle' => \App\Enums\Fulfilment\RentalAgreement\RentalAgreementBillingCycleEnum::MONTHLY,
        'username'      => 'tt'.$palletReturn->id,
        'email'         => 'tt'.$palletReturn->id.'@testmail.com',
        'clauses'       => ['services' => [['asset_id' => $services['consignment']->asset_id, 'percentage_off' => 40]]],
    ]);
    $formerBill = \App\Actions\Fulfilment\RecurringBill\StoreRecurringBill::make()->action($rentalAgreement, ['start_date' => now()->subMonth()->startOfMonth()]);
    $formerBill->update(['status' => \App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum::FORMER]);
    $palletReturn->update(['recurring_bill_id' => $formerBill->id]);
    $currentBill = \App\Actions\Fulfilment\RecurringBill\StoreRecurringBill::make()->action($rentalAgreement->refresh(), ['start_date' => now()->startOfMonth()]);

    $settings = [
        SyncTiktokFulfilmentOrderStatus::SETTING => true,
        SyncTiktokFulfilmentOrderStatus::CHARGES => ['from' => now()->subDay()->toDateString()] + $services->map->code->all(),
    ];
    $tiktokUser->customerSalesChannel->update(['settings' => $settings]);

    $automaticPick = \App\Actions\Billables\Service\StoreService::make()->action($shop, [
        'price' => 0.20,
        'unit'  => 'service',
        'code'                => 'AUTO-PICK-'.$palletReturn->id,
        'name'                => 'Pick per item',
        'state'               => \App\Enums\Billables\Service\ServiceStateEnum::ACTIVE,
        'is_auto_assign'      => true,
        'auto_assign_trigger' => 'PalletReturn',
        'auto_assign_subject' => 'StoredItem',
    ]);
    \App\Actions\Fulfilment\FulfilmentTransaction\StoreFulfilmentTransaction::make()->action($palletReturn->refresh(), [
        'is_auto_assign'    => true,
        'historic_asset_id' => $automaticPick->refresh()->asset->current_historic_asset_id,
        'quantity'          => 2,
    ]);

    $order                 = tiktokOrder($palletReturn->platform_order_id, [['product_id' => 'TT-FUL', 'units' => 3], ['product_id' => 'TT-GIFT']], ['status' => 'DELIVERED']);
    $order['line_items'][2]['display_status'] = 'CANCELLED';
    $order['line_items'][3]['is_gift']        = true;
    SyncTiktokFulfilmentOrderStatus::run($tiktokUser->refresh(), $order);

    $palletReturn->refresh();
    $charged = fn (string $charge) => $palletReturn->transactions()->where('asset_id', $services[$charge]->asset_id)->first();
    expect($palletReturn->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and((float) $charged('consignment')->quantity)->toBe(1.0)
        ->and((float) $charged('consignment')->net_amount)->toBe(0.6)
        ->and((float) $charged('pick')->quantity)->toBe(2.0)
        ->and((float) $charged('pick')->net_amount)->toBe(0.2)
        ->and((float) $charged('gift')->quantity)->toBe(1.0)
        ->and($palletReturn->transactions()->where('is_auto_assign', true)->count())->toBe(0)
        ->and($palletReturn->recurring_bill_id)->toBe($currentBill->id)
        ->and($formerBill->transactions()->where('pallet_return_id', $palletReturn->id)->count())->toBe(0)
        ->and($currentBill->transactions()->where('pallet_return_id', $palletReturn->id)->where('asset_id', $services['consignment']->asset_id)->value('net_amount'))->toEqual(0.6);
    $automaticPick->update(['is_auto_assign' => false]);

    [$earlierUser, $earlierReturn] = tiktokFulfilmentOrder($this, ordered: 1, onPallet: 5);
    $earlierReturn->update(['created_at' => now()->subDays(2)]);
    $earlierUser->customerSalesChannel->update(['settings' => $settings]);
    SyncTiktokFulfilmentOrderStatus::run($earlierUser->refresh(), tiktokOrder($earlierReturn->platform_order_id, [['product_id' => 'TT-FUL']], ['status' => 'DELIVERED']));

    expect($earlierReturn->refresh()->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and($earlierReturn->transactions()->where('is_auto_assign', false)->count())->toBe(0);

    [$misconfiguredUser, $misconfiguredReturn] = tiktokFulfilmentOrder($this, ordered: 1, onPallet: 5);
    $settings[SyncTiktokFulfilmentOrderStatus::CHARGES]['gift'] = 'NO-SUCH-SERVICE';
    $misconfiguredUser->customerSalesChannel->update(['settings' => $settings]);
    $giftOrder                            = tiktokOrder($misconfiguredReturn->platform_order_id, [['product_id' => 'TT-FUL'], ['product_id' => 'TT-GIFT']], ['status' => 'DELIVERED']);
    $giftOrder['line_items'][1]['is_gift'] = true;
    SyncTiktokFulfilmentOrderStatus::run($misconfiguredUser->refresh(), $giftOrder);

    expect($misconfiguredReturn->refresh()->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($misconfiguredReturn->transactions()->where('is_auto_assign', false)->count())->toBe(0);

    $settings[SyncTiktokFulfilmentOrderStatus::CHARGES]['gift'] = $services['gift']->code;
    foreach (['packed' => ['rts_time' => now()->timestamp], 'not packed' => []] as $case => $labelArranged) {
        [$cancelledUser, $cancelledReturn] = tiktokFulfilmentOrder($this, ordered: 2, onPallet: 5);
        $cancelledUser->customerSalesChannel->update(['settings' => $settings]);
        \App\Actions\Fulfilment\RecurringBill\StoreRecurringBill::make()->action(\App\Actions\Fulfilment\RentalAgreement\StoreRentalAgreement::make()->action($cancelledReturn->fulfilmentCustomer, [
            'state'         => \App\Enums\Fulfilment\RentalAgreement\RentalAgreementStateEnum::ACTIVE,
            'billing_cycle' => \App\Enums\Fulfilment\RentalAgreement\RentalAgreementBillingCycleEnum::MONTHLY,
            'username'      => 'tt'.$cancelledReturn->id,
            'email'         => 'tt'.$cancelledReturn->id.'@testmail.com',
        ]), ['start_date' => now()->startOfMonth()]);
        $cancelledOrder = tiktokOrder($cancelledReturn->platform_order_id, [['product_id' => 'TT-FUL', 'units' => 2], ['product_id' => 'TT-GIFT']], ['status' => 'CANCELLED'] + $labelArranged);
        $cancelledOrder['line_items'] = array_map(fn (array $line) => ['display_status' => 'CANCELLED'] + $line, $cancelledOrder['line_items']);
        $cancelledOrder['line_items'][2]['is_gift'] = true;
        SyncTiktokFulfilmentOrderStatus::run($cancelledUser->refresh(), $cancelledOrder);

        $charges = $cancelledReturn->refresh()->transactions()->where('is_auto_assign', false)->get();
        expect($cancelledReturn->state)->toBe(PalletReturnStateEnum::CANCEL)
            ->and($charges->pluck('quantity', 'asset_id')->map(fn ($quantity) => (float) $quantity)->all())
            ->toBe($case === 'packed' ? [$services['pick']->asset_id => 2.0] : [])
            ->and($cancelledReturn->fulfilmentCustomer->currentRecurringBill->transactions()->where('pallet_return_id', $cancelledReturn->id)->count())->toBe($case === 'packed' ? 1 : 0);
    }
});

test('shopify fulfilled orders are taken only when they carry one of the channel tags or were assigned to one of its locations, and every order without rules, HELP-5057', function () {
    $sync  = \App\Actions\Dropshipping\Shopify\Fulfilment\SyncShopifyFulfilmentOrders::make();
    $rules = function (array $rules) use ($sync) {
        $shopifyUser = new \App\Models\Dropshipping\ShopifyUser();
        $shopifyUser->setRelation('customerSalesChannel', (new \App\Models\Dropshipping\CustomerSalesChannel())->forceFill(['settings' => [$sync::RULES => $rules]]));

        return $sync->rules($shopifyUser);
    };
    $order = fn (array $tags, array $locationIds) => [
        'tags'              => $tags,
        'fulfillmentOrders' => ['edges' => array_map(fn ($id) => ['node' => ['assignedLocation' => ['location' => ['id' => "gid://shopify/Location/$id"]]]], $locationIds)],
    ];

    expect($sync->passesRules($rules([]), $order([], [])))->toBeTrue()
        ->and($sync->passesRules($rules(['tags' => [], 'location_ids' => []]), $order(['wholesale'], [7])))->toBeTrue()
        ->and($sync->passesRules($rules(['tags' => ['AW Pack']]), $order(['retail', 'aw pack'], [])))->toBeTrue()
        ->and($sync->passesRules($rules(['tags' => ['AW Pack']]), $order(['retail'], [])))->toBeFalse()
        ->and($sync->passesRules($rules(['location_ids' => ['gid://shopify/Location/7']]), $order([], [3, 7])))->toBeTrue()
        ->and($sync->passesRules($rules(['location_ids' => [7]]), $order([], [3])))->toBeFalse()
        ->and($sync->passesRules($rules(['tags' => ['aw pack'], 'location_ids' => [7]]), $order(['AW PACK'], [3])))->toBeFalse()
        ->and($sync->passesRules($rules(['tags' => ['aw pack'], 'location_ids' => [7]]), $order(['AW PACK'], [7])))->toBeTrue();
});

test('tiktok cancelling a fulfilment order cancels it, and with the channel switch off nothing moves, HELP-4974', function () {
    [$tiktokUser, $palletReturn, $stock] = tiktokFulfilmentOrder($this, ordered: 2, onPallet: 10, syncOn: false);

    SyncTiktokFulfilmentOrderStatus::run($tiktokUser, ['id' => $palletReturn->platform_order_id, 'status' => 'IN_TRANSIT']);
    SyncTiktokFulfilmentOrderStatus::run($tiktokUser, ['id' => $palletReturn->platform_order_id, 'status' => 'CANCELLED']);

    expect($palletReturn->refresh()->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and((float) $stock->refresh()->quantity)->toBe(10.0);

    $tiktokUser->customerSalesChannel->update(['settings' => [SyncTiktokFulfilmentOrderStatus::SETTING => true]]);
    SyncTiktokFulfilmentOrderStatus::run($tiktokUser->refresh(), ['id' => $palletReturn->platform_order_id, 'status' => 'AWAITING_COLLECTION']);
    expect($palletReturn->refresh()->state)->toBe(PalletReturnStateEnum::CONFIRMED);

    SyncTiktokFulfilmentOrderStatus::run($tiktokUser, ['id' => $palletReturn->platform_order_id, 'status' => 'CANCELLED']);
    expect($palletReturn->refresh()->state)->toBe(PalletReturnStateEnum::CANCEL)
        ->and((float) $stock->refresh()->quantity)->toBe(10.0);
});

test('the daily sweep asks tiktok for the open orders of switched on channels and dispatches the sent ones, HELP-4974', function () {
    [, $palletReturn, $stock] = tiktokFulfilmentOrder($this, ordered: 2, onPallet: 10);

    fakeTiktokOrderIntake([tiktokOrder($palletReturn->platform_order_id, [['product_id' => 'TT-FUL']], ['status' => 'COMPLETED'])]);
    $this->artisan('tiktok:sync-fulfilment-orders')->assertExitCode(0);

    expect($palletReturn->refresh()->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and((float) $stock->refresh()->quantity)->toBe(10.0);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/order/202309/orders')
        && str_contains(urldecode($request->url()), $palletReturn->platform_order_id));
});

test('a sent order already picked in aiku is dispatched without taking stock again, and one we ship ourselves is left alone, HELP-4974', function () {
    [$tiktokUser, $palletReturn, $stock] = tiktokFulfilmentOrder($this, ordered: 2, onPallet: 10);

    \App\Actions\Fulfilment\PalletReturn\PickingPalletReturn::make()->action($palletReturn);
    \App\Actions\Fulfilment\PalletReturnItem\PickPalletReturnItemInPalletReturnWithStoredItem::make()->action($palletReturn->items()->first(), ['quantity_picked' => 2]);
    \App\Actions\Fulfilment\PalletReturn\SetPalletReturnAsPicked::run($palletReturn->refresh());

    SyncTiktokFulfilmentOrderStatus::run($tiktokUser, ['id' => $palletReturn->platform_order_id, 'status' => 'DELIVERED']);

    expect($palletReturn->refresh()->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and((float) $stock->refresh()->quantity)->toBe(8.0)
        ->and(StoredItemMovement::where('pallet_return_id', $palletReturn->id)->count())->toBe(1);

    [$ownUser, $ownShipping] = tiktokFulfilmentOrder($this, ordered: 1, onPallet: 5);
    $ownShipping->update(['is_shipping_by_external' => false]);

    SyncTiktokFulfilmentOrderStatus::run($ownUser, ['id' => $ownShipping->platform_order_id, 'status' => 'IN_TRANSIT']);

    expect($ownShipping->refresh()->state)->toBe(PalletReturnStateEnum::CONFIRMED);
});

test('a fulfilment shopify order fulfilled outside aiku is brought in, charged and dispatched once without moving stock, and one already in aiku is closed too, HELP-5057', function () {
    require_once __DIR__.'/../../Support/MobileFulfilmentOutboundHelpers.php';

    $warehouse          = createWarehouse();
    $fulfilmentCustomer = \Tests\Feature\mfoCustomer(\Tests\Feature\mfoFulfilment($this->organisation, $warehouse));
    $storedItem         = \Tests\Feature\mfoStoredItem($fulfilmentCustomer);
    $stock              = \Tests\Feature\mfoStock(\Tests\Feature\mfoPallet($fulfilmentCustomer, $warehouse, \Tests\Feature\mfoLocation($warehouse)), $storedItem, 10);
    $shopifyUser        = \App\Actions\Dropshipping\ShopifyUser\StoreShopifyUser::make()->handle($fulfilmentCustomer->customer, ['name' => 'help-5057-'.Str::lower(Str::random(6))])->refresh();
    StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $storedItem, [])->update([
        'platform_product_id'         => 'gid://shopify/Product/5057',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/5057',
    ]);

    $alreadyInAiku = \Tests\Feature\mfoItemsReturn($fulfilmentCustomer, $warehouse, [[$stock, 1]]);
    $alreadyInAiku->update([
        'customer_sales_channel_id' => $shopifyUser->customer_sales_channel_id,
        'platform_id'               => $shopifyUser->platform_id,
        'platform_order_id'         => 'gid://shopify/FulfillmentOrder/9002',
        'data'                      => ['shopify_data' => ['order' => ['id' => 'gid://shopify/Order/8002']]],
    ]);

    $shop     = $fulfilmentCustomer->fulfilment->shop;
    $services = collect(['consignment' => 0.60, 'pick' => 0.10, 'gift' => 0.05])->map(fn (float $price, string $charge) => \App\Actions\Billables\Service\StoreService::make()->action($shop, [
        'price' => $price,
        'unit'  => 'service',
        'code'  => 'SH-'.strtoupper($charge).'-'.$fulfilmentCustomer->id,
        'name'  => 'Shopify '.$charge,
        'state' => \App\Enums\Billables\Service\ServiceStateEnum::ACTIVE,
    ]));
    \App\Actions\Fulfilment\RecurringBill\StoreRecurringBill::make()->action(\App\Actions\Fulfilment\RentalAgreement\StoreRentalAgreement::make()->action($fulfilmentCustomer, [
        'state'         => \App\Enums\Fulfilment\RentalAgreement\RentalAgreementStateEnum::ACTIVE,
        'billing_cycle' => \App\Enums\Fulfilment\RentalAgreement\RentalAgreementBillingCycleEnum::MONTHLY,
        'username'      => 'sh'.$fulfilmentCustomer->id,
        'email'         => 'sh'.$fulfilmentCustomer->id.'@testmail.com',
    ]), ['start_date' => now()->startOfMonth()]);

    $shopifyUser->customerSalesChannel->update(['settings' => [
        SyncTiktokFulfilmentOrderStatus::SETTING => true,
        SyncTiktokFulfilmentOrderStatus::CHARGES => ['from' => now()->subDay()->toDateString()] + $services->map->code->all(),
    ]]);

    $order = fn (string $id, int $quantity, string $status = 'FULFILLED', ?string $cancelledAt = null, string $variant = '5057') => ['node' => [
        'id'                       => "gid://shopify/Order/$id",
        'name'                     => "#$id",
        'createdAt'                => now()->toIso8601String(),
        'processedAt'              => now()->toIso8601String(),
        'cancelledAt'              => $cancelledAt,
        'displayFulfillmentStatus' => $status,
        'customer'                 => ['id' => 'gid://shopify/Customer/5057', 'email' => 'ada@example.test', 'firstName' => 'Ada', 'lastName' => 'Glove', 'phone' => null],
        'shippingAddress'          => ['firstName' => 'Ada', 'lastName' => 'Glove', 'address1' => '1 Road', 'city' => 'London', 'zip' => 'N1 1AA', 'countryCodeV2' => 'GB'],
        'lineItems'                => ['edges' => [
            ['node' => ['sku' => 'GLOVE', 'currentQuantity' => $quantity, 'requiresShipping' => true, 'discountedTotalSet' => ['shopMoney' => ['amount' => '30.0']], 'product' => ['id' => 'gid://shopify/Product/5057'], 'variant' => ['id' => "gid://shopify/ProductVariant/$variant"]]],
            ['node' => ['sku' => null, 'name' => 'Air freshener (FREE GIFT)', 'currentQuantity' => 1, 'requiresShipping' => true, 'discountedTotalSet' => ['shopMoney' => ['amount' => '0.0']], 'product' => ['id' => 'gid://shopify/Product/1'], 'variant' => ['id' => 'gid://shopify/ProductVariant/1']]],
            ['node' => ['sku' => 'PROTECT', 'name' => 'Shipping protection', 'currentQuantity' => 1, 'requiresShipping' => false, 'discountedTotalSet' => ['shopMoney' => ['amount' => '1.5']], 'product' => ['id' => 'gid://shopify/Product/2'], 'variant' => ['id' => 'gid://shopify/ProductVariant/2']]],
        ]],
    ]];

    \Tests\Support\ShopifyFake::fake([
        'getFulfilledFulfilmentOrders' => \Tests\Support\ShopifyFake::graphql(['orders' => [
            'edges'    => [$order('8001', 3), $order('8002', 1), $order('8003', 2, 'UNFULFILLED'), $order('8004', 2, 'FULFILLED', now()->toIso8601String()), $order('8005', 2, variant: '9999')],
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
        ]]),
    ]);

    $this->artisan('shopify:sync-fulfilment-orders')->assertExitCode(0);
    $this->artisan('shopify:sync-fulfilment-orders')->assertExitCode(0);

    $brought = PalletReturn::where('platform_order_id', 'gid://shopify/Order/8001')->get();
    $charged = fn (PalletReturn $palletReturn, string $charge) => (float) $palletReturn->transactions()->where('asset_id', $services[$charge]->asset_id)->sum('quantity');

    expect($brought)->toHaveCount(1)
        ->and($brought->first()->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and($charged($brought->first(), 'consignment'))->toBe(1.0)
        ->and($charged($brought->first(), 'pick'))->toBe(3.0)
        ->and($charged($brought->first(), 'gift'))->toBe(1.0)
        ->and($brought->first()->internal_notes)->not->toContain('not submitted')
        ->and($alreadyInAiku->refresh()->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and($charged($alreadyInAiku, 'pick'))->toBe(1.0)
        ->and(PalletReturn::whereIn('platform_order_id', ['gid://shopify/Order/8003', 'gid://shopify/Order/8004'])->exists())->toBeFalse()
        ->and($unlinked = PalletReturn::where('platform_order_id', 'gid://shopify/Order/8005')->first())->not->toBeNull()
        ->and($unlinked->state)->toBe(PalletReturnStateEnum::DISPATCHED)
        ->and($charged($unlinked, 'pick'))->toBe(2.0)
        ->and($charged($unlinked, 'gift'))->toBe(1.0)
        ->and($unlinked->internal_notes)->not->toContain('not submitted')
        ->and((float) $stock->refresh()->quantity)->toBe(10.0)
        ->and($stock->getQuantityReservedInOtherReturns(null))->toEqual(0.0)
        ->and(StoredItemMovement::whereIn('pallet_return_id', [$brought->first()->id, $alreadyInAiku->id])->count())->toBe(0)
        ->and(\Tests\Support\ShopifyFake::calls('fulfillmentCreate'))->toBe([])
        ->and(\Tests\Support\ShopifyFake::$stray)->toBe([]);
});

test('the tiktok and allegro oauth callbacks refuse a state we did not sign, an altered one and an expired one before asking the platform for anything, INI-657', function () {
    fakeTiktok([]);
    $otherCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $ownState      = tiktokSignedState($this->customer);
    $alteredBody   = rtrim(strtr(base64_encode(json_encode(['customer_id' => $otherCustomer->id, 'expires_at' => now()->addDay()->timestamp])), '+/', '-_'), '=');
    $alteredState  = $alteredBody.'.'.Str::after($ownState, '.');

    foreach ([base64_encode($otherCustomer->id), $alteredState] as $state) {
        $response = AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code', 'state' => $state]);

        expect($response)->toBeInstanceOf(RedirectResponse::class)
            ->and($response->getTargetUrl())->toContain('tiktok/onboarding?tiktok_code=');
    }

    $this->travel(25)->hours();
    $expired = AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code', 'state' => $ownState]);
    $this->travelBack();

    expect($expired)->toBeInstanceOf(RedirectResponse::class);

    expect(TiktokUser::withTrashed()->whereIn('customer_id', [$otherCustomer->id, $this->customer->id])->count())->toBe(0);

    $refused = 'This connection link is no longer valid. Go back to your account, reload the page and connect again.';
    parse_str((string) parse_url(AuthenticateAllegroAccount::make()->redirectToAllegro($this->customer), PHP_URL_QUERY), $allegroQuery);

    expect(AuthenticateAllegroAccount::make()->handle(['code' => 'auth-code', 'state' => base64_encode(json_encode(['customer_id' => $otherCustomer->id, 'code_verifier' => 'verifier']))]))->toBe($refused)
        ->and(AuthenticateAllegroAccount::make()->handle(['code' => 'auth-code']))->toBe($refused);
    Http::assertNothingSent();

    expect(AuthenticateAllegroAccount::make()->handle(['code' => 'auth-code', 'state' => $allegroQuery['state']]))->not->toBe($refused);
});

test('a seller who authorised before having an account is claimed only with the code we signed, and a seller that has a customer is never moved, INI-657', function () {
    $openId = 'ORPHAN-'.Str::random(8);
    fakeTiktok(array_merge(['/api/v2/token/get' => ['code' => 0, 'message' => 'success', 'request_id' => 'r', 'data' => [
        'access_token' => 'orphan-access',
        'access_token_expire_in' => now()->addDay()->timestamp,
        'refresh_token' => 'orphan-refresh',
        'refresh_token_expire_in' => now()->addMonth()->timestamp,
        'open_id' => $openId,
        'seller_name' => 'Maomao beauty shop',
    ]]], tiktokShopFixtures(new TiktokUser())));

    $response = AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code']);
    $orphan   = TiktokUser::where('tiktok_id', $openId)->firstOrFail();

    expect($orphan->customer_id)->toBeNull();

    ProcessUnregisterCustomerTiktokUser::run($this->customer, ['tiktok_code' => base64_encode(json_encode(['tiktok_user_id' => $orphan->id]))]);

    expect($orphan->fresh()->customer_id)->toBeNull();

    $owner = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $owned = tiktokChannel($owner);
    $this->artisan('tiktok:unregister_customer', ['customer' => $this->customer->slug, 'tiktokUser' => $owned->id]);

    expect($owned->fresh()->customer_id)->toBe($owner->id)
        ->and($owned->fresh()->customer_sales_channel_id)->toBe($owned->customer_sales_channel_id)
        ->and($this->customer->customerSalesChannels()->count())->toBe(0);

    ProcessUnregisterCustomerTiktokUser::run($this->customer, ['tiktok_code' => tiktokOnboardingCode($response)]);
    $orphan->refresh();

    expect($orphan->customer_id)->toBe($this->customer->id)
        ->and($orphan->customerSalesChannel->customer_id)->toBe($this->customer->id)
        ->and($this->customer->customerSalesChannels()->count())->toBe(1);
});

/**
 * @return array<string, array>
 */
function tiktokSellAcrossEuropeFixtures(string $openId): array
{
    return [
        '/api/v2/token/get' => ['code' => 0, 'message' => 'success', 'request_id' => 'r', 'data' => [
            'access_token' => 'fresh-access',
            'access_token_expire_in' => now()->addDay()->timestamp,
            'refresh_token' => 'fresh-refresh',
            'refresh_token_expire_in' => now()->addYear()->timestamp,
            'open_id' => $openId,
            'seller_name' => 'GeekShop',
        ]],
        '/authorization/' => tiktokOk(['shops' => [
            ['id' => 'SHOP-ES', 'name' => 'GeekShop_Spain', 'region' => 'ES', 'seller_type' => 'LOCAL', 'cipher' => 'CIPHER-ES'],
            ['id' => 'SHOP-DE', 'name' => 'GeekShop_Germany', 'region' => 'DE', 'seller_type' => 'LOCAL', 'cipher' => 'CIPHER-DE'],
        ]]),
        '/logistics/' => tiktokOk(['warehouses' => [['id' => 'WH-DEFAULT', 'name' => 'Main', 'effect_status' => 'ENABLED', 'type' => 'SALES_WAREHOUSE', 'is_default' => true]]]),
        '/event/' => tiktokOk([]),
    ];
}

function tiktokSignedReconnectState(Customer $customer, TiktokUser $tiktokUser): string
{
    parse_str((string) parse_url(AuthenticateTiktokAccount::make()->redirectToTikTok($customer, $tiktokUser->customerSalesChannel), PHP_URL_QUERY), $query);

    return $query['state'];
}

test('a second shop of the same tiktok account gets its own channel and the connected shop keeps its own, INI-740', function () {
    $openId = 'OPEN-SAE-'.Str::random(6);
    $spain  = tiktokChannel($this->customer, ['tiktok_id' => $openId, 'tiktok_shop_id' => 'SHOP-ES', 'tiktok_shop_chiper' => 'CIPHER-ES', 'tiktok_warehouse_id' => 'WH-DEFAULT']);

    fakeTiktok(tiktokSellAcrossEuropeFixtures($openId));
    AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code', 'state' => tiktokSignedState($this->customer)]);

    $germany = TiktokUser::where('customer_id', $this->customer->id)->whereNot('id', $spain->id)->sole();
    $spain->refresh();

    expect($spain->tiktok_shop_id)->toBe('SHOP-ES')
        ->and($spain->tiktok_shop_chiper)->toBe('CIPHER-ES')
        ->and($spain->access_token)->toBe('fresh-access')
        ->and($spain->customerSalesChannel->state)->toBe(CustomerSalesChannelStateEnum::READY)
        ->and($germany->tiktok_id)->toBe($openId)
        ->and($germany->tiktok_shop_id)->toBeNull()
        ->and($germany->customerSalesChannel->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED)
        ->and(AuthCheckCreateTiktokChannel::make()->handle($this->customer)->id)->toBe($germany->customer_sales_channel_id)
        ->and(Arr::pluck(ShowTiktokUser::make()->handle($germany)['data']['authorized_shop'], 'id'))->toBe(['SHOP-DE'])
        ->and(fn () => UpdateTiktokUser::make()->action($germany, ['tiktok_shop_id' => 'SHOP-ES']))->toThrow(ValidationException::class);

    $germany = UpdateTiktokUser::make()->action($germany, ['tiktok_shop_id' => 'SHOP-DE', 'tiktok_shop_chiper' => 'CIPHER-FORGED']);

    expect($germany->refresh()->tiktok_shop_chiper)->toBe('CIPHER-DE')
        ->and($germany->customerSalesChannel->refresh()->state)->toBe(CustomerSalesChannelStateEnum::READY)
        ->and($germany->customerSalesChannel->name)->toBe('GeekShop_Germany')
        ->and($spain->refresh()->tiktok_shop_id)->toBe('SHOP-ES')
        ->and($spain->customerSalesChannel->refresh()->name)->not->toBe('GeekShop_Germany');

    AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code-2', 'state' => tiktokSignedState($this->customer)]);

    expect(TiktokUser::where('customer_id', $this->customer->id)->count())->toBe(2)
        ->and(fn () => AuthCheckCreateTiktokChannel::make()->handle($this->customer))->toThrow(ValidationException::class, 'No new TikTok shop to connect');

    app()->setLocale('es');

    expect(fn () => AuthCheckCreateTiktokChannel::make()->handle($this->customer))->toThrow(ValidationException::class, 'No hay ninguna tienda de TikTok nueva que conectar')
        ->and(fn () => UpdateTiktokUser::make()->action($germany, ['tiktok_shop_id' => 'SHOP-ES']))->toThrow(ValidationException::class, 'Esta tienda de TikTok no está autorizada');
});

test('reconnecting one expired shop of a tiktok account reuses its channel and brings its expired sibling back, INI-740', function () {
    $openId  = 'OPEN-SAE-'.Str::random(6);
    $expired = ['tiktok_id' => $openId, 'tiktok_warehouse_id' => 'WH-DEFAULT', 'refresh_token_expire_in' => (string) now()->subDay()->timestamp];
    $spain   = tiktokChannel($this->customer, array_merge($expired, ['tiktok_shop_id' => 'SHOP-ES', 'tiktok_shop_chiper' => 'CIPHER-ES']));
    $germany = tiktokChannel($this->customer, array_merge($expired, ['tiktok_shop_id' => 'SHOP-DE', 'tiktok_shop_chiper' => 'CIPHER-DE']));
    foreach ([$spain, $germany] as $tiktokUser) {
        UpdateCustomerSalesChannel::run($tiktokUser->customerSalesChannel, ['platform_status' => false]);
    }

    fakeTiktok(tiktokSellAcrossEuropeFixtures($openId));
    AuthenticateTiktokAccount::make()->handle(['code' => 'auth-code', 'state' => tiktokSignedReconnectState($this->customer, $spain)]);

    expect(TiktokUser::where('customer_id', $this->customer->id)->count())->toBe(2)
        ->and($spain->refresh()->tiktok_shop_id)->toBe('SHOP-ES')
        ->and($spain->customerSalesChannel->refresh()->platform_status)->toBeTrue()
        ->and($germany->refresh()->tiktok_shop_id)->toBe('SHOP-DE')
        ->and($germany->refresh_token)->toBe('fresh-refresh')
        ->and($germany->customerSalesChannel->refresh()->platform_status)->toBeTrue()
        ->and($germany->customerSalesChannel->state)->toBe(CustomerSalesChannelStateEnum::READY);
});

test('reconnecting a closed tiktok channel answers at once and switches its products back on in a queued job, MER-25', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $channel    = $tiktokUser->customerSalesChannel;
    $portfolio  = StorePortfolio::make()->action($channel, $this->product, []);

    CloseCustomerSalesChannel::make()->handle($channel);
    expect($portfolio->fresh()->status)->toBeFalse();

    Queue::fake();
    ReconnectTiktokUser::run(TiktokUser::withTrashed()->find($tiktokUser->id));

    expect($channel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($portfolio->fresh()->status)->toBeFalse();
    ReopenCustomerSalesChannelPostActions::assertPushed(fn ($job, array $arguments) => $arguments[0]->id === $channel->id);

    ReopenCustomerSalesChannelPostActions::run($channel->fresh());

    expect($portfolio->fresh()->status)->toBeTrue();
});

test('a closed channel whose shop another live channel now has comes back without that shop, INI-740', function () {
    $openId = 'OPEN-SAE-'.Str::random(6);
    $closed = tiktokChannel($this->customer, ['tiktok_id' => $openId, 'tiktok_shop_id' => 'SHOP-ES', 'tiktok_shop_chiper' => 'CIPHER-ES']);
    $closed->delete();
    tiktokChannel($this->customer, ['tiktok_id' => $openId, 'tiktok_shop_id' => 'SHOP-ES', 'tiktok_shop_chiper' => 'CIPHER-ES']);

    $restored = ReconnectTiktokUser::run($closed);

    expect($restored->trashed())->toBeFalse()
        ->and($restored->tiktok_shop_id)->toBeNull()
        ->and($restored->tiktok_shop_chiper)->toBeNull();
});

test('the TikTok stock sweep loads the products of a channel in one go and queues what loading them one by one did', function () {
    $family   = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $products = collect([$this->product])->concat(collect(range(1, 6))->map(fn () => StoreProduct::make()->action($family, array_merge(Product::factory()->definition(), [
        'trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]],
        'price'       => 50,
    ]))));

    $sweep = function (array $cases, bool $force = false) use ($products) {
        $tiktokUser = tiktokChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()));
        $channel    = $tiktokUser->customerSalesChannel;

        foreach ($cases as $index => $case) {
            $portfolio = tiktokListedPortfolio($tiktokUser, $products[$index], "TT-SWEEP-$index");
            Portfolio::whereKey($portfolio->id)->update([
                'stock_last_updated_at'      => $case === 'never sent' ? null : now()->subHour(),
                'stock_last_fail_updated_at' => $case === 'failed since' ? now()->subMinutes(30) : null,
                'last_stock_value'           => $case === 'unchanged' ? 10 + $index : 1,
            ]);
            Product::withTrashed()->whereKey($products[$index]->id)->update([
                'available_quantity'            => 10 + $index,
                'available_quantity_elsewhere'  => 0,
                'is_for_sale'                   => true,
                'available_quantity_updated_at' => now()->subMinute(),
                'deleted_at'                    => $case === 'deleted product' ? now() : null,
            ]);
        }

        $loadedChannel = CustomerSalesChannel::find($channel->id);
        $loadedChannel->load('user');
        $expectedJobs = Portfolio::where('customer_sales_channel_id', $channel->id)
            ->whereNotNull('platform_product_id')
            ->where('item_type', 'Product')
            ->where('platform_status', true)
            ->get()
            ->filter(fn (Portfolio $portfolio) => $portfolio->item instanceof Product
                && ($force || $portfolio->platform_product_id !== 'TT-SWEEP-1'))
            ->map(fn (Portfolio $portfolio) => serialize(UpdateTiktokInventory::makeJob($portfolio, $loadedChannel)))
            ->values()
            ->all();

        Queue::fake();
        fakeTiktok(tiktokShopFixtures($tiktokUser));
        DB::flushQueryLog();
        DB::enableQueryLog();
        UpdateInventoryTiktokProducts::run($channel, $force);
        $productQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "products"'))->count();
        DB::disableQueryLog();

        $jobs = Queue::pushed(BoundedUniqueJobDecorator::class, fn (BoundedUniqueJobDecorator $job) => $job->decorates(UpdateTiktokInventory::class))->map(function (BoundedUniqueJobDecorator $job) {
            $queued = clone $job;
            $queued->delay(null);
            $queued->uniqueLockOwner = '';

            return serialize($queued);
        })->values()->all();

        expect($jobs)->toBe($expectedJobs);

        return ['jobs' => count($jobs), 'product queries' => $productQueries];
    };

    $cases = ['changed', 'unchanged', 'never sent', 'deleted product', 'failed since', 'never sent', 'changed'];

    expect($sweep(['changed', 'unchanged']))->toBe(['jobs' => 1, 'product queries' => 1])
        ->and($sweep($cases))->toBe(['jobs' => 6, 'product queries' => 1])
        ->and($sweep($cases, true))->toBe(['jobs' => 7, 'product queries' => 1]);
});

test('an inactive TikTok seller pauses the channel for six hours after one refusal, and only a listing TikTok says is deleted leaves the sweep (INI-793)', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $channel    = $tiktokUser->customerSalesChannel;
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-DEAD', 'SKU-DEAD');
    $this->product->update(['available_quantity' => 20, 'available_quantity_updated_at' => now()->subDay()]);
    $channel->update(['stock_update' => true]);

    $notEditable = tiktokError(12052024, 'Operation Not Allowed. Cannot perform this operation on this product: the product must be in one of these statuses: DRAFT, PENDING, FAILED, ACTIVATE, SELLER_DEACTIVATED.');

    fakeTiktok(['/inventory/update' => $notEditable, '/products/TT-DEAD' => tiktokError(36009003, 'Internal error')]);
    UpdateTiktokInventory::run($portfolio, $channel);
    expect($portfolio->refresh()->platform_status)->toBeTrue();

    fakeTiktok(['/inventory/update' => $notEditable, '/products/TT-DEAD' => tiktokOk(['id' => 'TT-DEAD', 'status' => 'FREEZE'])]);
    UpdateTiktokInventory::run($portfolio, $channel);
    expect($portfolio->refresh()->platform_status)->toBeTrue()
        ->and($channel->refresh()->ban_stock_update_util->lt(now()->addMinute()))->toBeTrue();

    fakeTiktok(['/inventory/update' => $notEditable, '/products/TT-DEAD' => tiktokOk(['id' => 'TT-DEAD', 'status' => 'DELETED'])]);
    UpdateTiktokInventory::run($portfolio, $channel);
    expect($portfolio->refresh()->platform_status)->toBeFalse()
        ->and($portfolio->exist_in_platform)->toBeTrue()
        ->and($portfolio->errors_response)->toBe(['message' => UpdateTiktokInventory::DELETED_MESSAGE]);

    $other = $portfolio;
    $other->update(['platform_status' => true, 'errors_response' => null]);
    $channel->update(['ban_stock_update_util' => null]);
    fakeTiktok(['/inventory/update' => tiktokError(12019027, 'Precondition Required. This operation requires an active seller account (the current seller account is inactive). Please activate the seller account and retry.')]);
    UpdateTiktokInventory::run($other, $channel->refresh());

    expect($channel->refresh()->ban_stock_update_util->gt(now()->addHours(5)))->toBeTrue()
        ->and($other->refresh()->platform_status)->toBeTrue()
        ->and(tiktokLastLog($other)->response)->toContain('seller account is inactive');

    $logs = PlatformPortfolioLogs::where('portfolio_id', $other->id)->count();
    UpdateTiktokInventory::run($other, $channel->refresh());

    expect(PlatformPortfolioLogs::where('portfolio_id', $other->id)->count())->toBe($logs);
});

test('a TikTok channel whose authorisation check fails is marked as not connected only after three days of failures while other channels answer, and keeps its state (INI-793)', function () {
    Queue::fake();
    $tiktokUser = tiktokChannel($this->customer);
    $tiktokUser->update(['access_token' => 'dead-token']);
    $channel = $tiktokUser->customerSalesChannel;
    $channel->update(['stock_update' => true, 'platform_status' => true, 'state' => CustomerSalesChannelStateEnum::READY]);
    tiktokListedPortfolio($tiktokUser, $this->product, 'TT-AUTH');

    $otherUser = tiktokChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()));
    $otherUser->customerSalesChannel->update(['stock_update' => true, 'platform_status' => true]);

    $everyoneFails = false;
    $probe         = function (Request $request) use (&$everyoneFails, $otherUser) {
        return $everyoneFails || $request->header('x-tts-access-token')[0] === 'dead-token'
            ? tiktokError(105002, "Expired credentials. The 'access_token' or 'x-tts-access-token' credential has expired. Refresh the access token or reauthorize the app, then retry.")
            : tiktokShopFixtures($otherUser)['/authorization/'];
    };
    $failingForFourDays = function () use ($channel) {
        $settings = $channel->refresh()->settings;
        data_set($settings, 'stock_update.connection_failing', ['since' => now()->subDays(4)->toIso8601String(), 'last' => now()->subHours(2)->toIso8601String(), 'reason' => 'earlier']);
        $channel->update(['settings' => $settings]);
        \App\Models\Dropshipping\CustomerSalesChannel::query()->update(['ban_stock_update_util' => null]);
    };

    fakeTiktok(['/authorization/' => $probe]);
    UpdateInventoryTiktokProducts::run();
    $channel->refresh();

    expect($channel->platform_status)->toBeTrue()
        ->and(Arr::get($channel->settings, 'stock_update.connection_failing.reason'))->toBe(UpdateInventoryTiktokProducts::RECONNECT_MESSAGE);

    $failingForFourDays();
    UpdateInventoryTiktokProducts::run($channel);
    expect($channel->refresh()->platform_status)->toBeTrue();

    $everyoneFails = true;
    $failingForFourDays();
    UpdateInventoryTiktokProducts::run();
    expect($channel->refresh()->platform_status)->toBeTrue();

    $everyoneFails = false;
    $failingForFourDays();
    UpdateInventoryTiktokProducts::run();
    $channel->refresh();

    expect($channel->platform_status)->toBeFalse()
        ->and($channel->state)->toBe(CustomerSalesChannelStateEnum::READY)
        ->and(Arr::get($channel->settings, 'tiktok.not_ready_reason'))->toBe(UpdateInventoryTiktokProducts::RECONNECT_MESSAGE);
    UpdateTiktokInventory::assertNotPushed(fn (UpdateTiktokInventory $job, array $arguments) => $arguments[0]->customer_sales_channel_id === $channel->id);
});

test('a TikTok listing that is always refused while its stock is below the last accepted quantity, or was never sent and has none, is sent once a day (INI-793)', function (?int $lastStockValue, int $available) {
    $tiktokUser = tiktokChannel($this->customer);
    $channel    = $tiktokUser->customerSalesChannel;
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-REFUSED', 'SKU-REFUSED');
    $portfolio->update(['last_stock_value' => $lastStockValue, 'stock_last_updated_at' => $lastStockValue === null ? null : now()->subDays(50)]);
    $this->product->update(['available_quantity' => $available, 'available_quantity_updated_at' => now()->subDay()]);

    fakeTiktok([
        '/inventory/update'    => tiktokError(12052217, 'those products are not listed in your account or shop'),
        '/products/TT-REFUSED' => tiktokError(36009003, 'Internal error'),
    ]);

    $pushes = pushesPerDayOfRefusedListing(
        $portfolio,
        1,
        fn (Portfolio $portfolio) => UpdateInventoryTiktokProducts::make()->checkIfApplicable($portfolio, $channel),
        fn (Portfolio $portfolio) => UpdateTiktokInventory::run($portfolio, $channel)
    );

    expect($pushes[0])->toBeGreaterThan(3)->toBeLessThan(15)
        ->and(max(array_slice($pushes, 1)))->toBeLessThanOrEqual(2)
        ->and(array_sum(array_slice($pushes, 1)))->toBeLessThanOrEqual(5);

    Product::whereKey($this->product->id)->update(['available_quantity_updated_at' => $portfolio->fresh()->stock_last_fail_updated_at->addMinute()]);
    expect(UpdateInventoryTiktokProducts::make()->checkIfApplicable($portfolio->fresh(), $channel))->toBeTrue();
})->with([
    'below the last accepted quantity' => [902, 18],
    'never sent and out of stock'      => [null, 0],
]);

test('a live TikTok listing whose stock falls after one passing fault is sent in the next sweep, however old its last success is (INI-793)', function () {
    $tiktokUser = tiktokChannel($this->customer);
    $channel    = $tiktokUser->customerSalesChannel;
    $portfolio  = tiktokListedPortfolio($tiktokUser, $this->product, 'TT-LIVE', 'SKU-LIVE');
    $portfolio->update(['last_stock_value' => 20, 'stock_last_updated_at' => now()->subDays(50)]);
    $this->product->update(['available_quantity' => 5, 'available_quantity_updated_at' => now()->subHour()]);

    PlatformPortfolioLogs::create([
        'group_id'                  => $portfolio->group_id,
        'organisation_id'           => $portfolio->organisation_id,
        'shop_id'                   => $portfolio->shop_id,
        'customer_id'               => $portfolio->customer_id,
        'customer_sales_channel_id' => $portfolio->customer_sales_channel_id,
        'portfolio_id'              => $portfolio->id,
        'platform_id'               => $portfolio->platform_id,
        'platform_type'             => 'tiktok',
        'type'                      => 'update-stock',
        'status'                    => 'fail',
    ])->forceFill(['created_at' => now()->subDays(51)])->save();

    fakeTiktok(['/inventory/update' => tiktokError(36009003, 'Internal error'), '/products/TT-LIVE' => tiktokError(36009003, 'Internal error')]);
    UpdateTiktokInventory::run($portfolio->fresh(), $channel);

    expect($portfolio->fresh()->stock_last_fail_updated_at)->not->toBeNull()
        ->and(UpdateInventoryTiktokProducts::make()->checkIfApplicable($portfolio->fresh(), $channel))->toBeTrue();

    fakeTiktok(['/inventory/update' => tiktokOk([])]);
    $this->travel(1)->hours();
    UpdateTiktokInventory::run($portfolio->fresh(), $channel->fresh());

    expect($portfolio->fresh()->last_stock_value)->toBe(5)
        ->and(UpdateInventoryTiktokProducts::make()->checkIfApplicable($portfolio->fresh(), $channel))->toBeFalse();
});

test('a TikTok read that fails for a moment is asked again, a write never is', function () {
    \Illuminate\Support\Sleep::fake();
    $tiktokUser = (new TiktokUser())->forceFill(['access_token' => 'access-token', 'tiktok_shop_chiper' => 'CIPHER']);
    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake(['*' => Http::sequence()
        ->pushFailedConnection('cURL error 18: transfer closed with outstanding read data remaining')
        ->push(['code' => 36009003, 'message' => 'Internal error'], 500)
        ->push(['code' => 0, 'message' => 'Success', 'data' => ['orders' => [['id' => '1']]]])
        ->pushFailedConnection('cURL error 18: transfer closed with outstanding read data remaining')]);

    expect(data_get($tiktokUser->getOrder('1'), 'data.orders.0.id'))->toBe('1');
    Http::assertSentCount(3);

    expect($tiktokUser->makeApiRequest('POST', '/x')['error'])->toBeTrue();
    Http::assertSentCount(4);
});
