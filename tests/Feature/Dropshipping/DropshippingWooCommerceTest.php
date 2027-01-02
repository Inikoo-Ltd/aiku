<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Sep 2026 11:30:00 British Summer Time, Sheffield, UK
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\UI\GetProductsForPortfolioSelect;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\ReopenCustomerSalesChannelPostActions;
use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\UI\ShowCustomerSalesChannel;
use App\Actions\Dropshipping\Order\RetryOrderImport;
use App\Actions\Dropshipping\Portfolio\DeletePortfolio;
use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\WooCommerce\AuthorizeRetinaWooCommerceUser;
use App\Actions\Dropshipping\WooCommerce\CallbackRetinaWooCommerceUser;
use App\Actions\Dropshipping\WooCommerce\CheckTemporaryWooUserApiKeys;
use App\Actions\Dropshipping\WooCommerce\CheckWooChannel;
use App\Actions\Dropshipping\WooCommerce\Clients\GetRetinaCustomerClientFromWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Orders\FetchWooUserOrders;
use App\Actions\Dropshipping\WooCommerce\Orders\FulfillOrderToWooCommerce;
use App\Actions\Dropshipping\WooCommerce\PingActiveWooChannel;
use App\Actions\Dropshipping\WooCommerce\Product\CheckWooPortfolio;
use App\Actions\Dropshipping\WooCommerce\Product\GetProductForWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Product\GetWooListedSkus;
use App\Actions\Dropshipping\WooCommerce\Product\WarmWooListedProducts;
use App\Actions\Dropshipping\WooCommerce\Product\MatchBulkNewProductToCurrentWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Product\MatchPortfolioToCurrentWooProduct;
use App\Actions\Dropshipping\WooCommerce\Product\StoreBulkDispatchProductToCurrentWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Product\StoreBulkNewProductToCurrentWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Product\StoreNewProductToCurrentWooCommerce;
use App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioToCurrentChannel;
use App\Actions\Dropshipping\WooCommerce\Product\RetryTimedOutWooUploads;
use App\Actions\Dropshipping\WooCommerce\Product\DispatchWooUploadQueue;
use App\Jobs\BoundedUniqueUntilProcessingJobDecorator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Lorisleiva\Actions\Decorators\JobDecorator;
use App\Http\Resources\CRM\RetinaCustomerSalesChannelResource;
use App\Jobs\BoundedUniqueJobDecorator;
use App\Actions\Dropshipping\WooCommerce\Product\StoreWooCommerceProduct;
use App\Actions\Retina\Woo\StoreRetinaNewProductToCurrentWoo;
use App\Events\UploadProductToSalesChannelProgressEvent;
use App\Helpers\PlatformResponseFormatter;
use App\Actions\Dropshipping\WooCommerce\Product\UpdateInventoryInWooPortfolio;
use App\Actions\Dropshipping\WooCommerce\Product\UpdateWooCustomerSalesChannelPortfolio;
use App\Actions\Dropshipping\WooCommerce\Product\UpdateWooProduct;
use App\Actions\Dropshipping\WooCommerce\ReviveInActiveWooChannel;
use Illuminate\Http\Client\ConnectionException;
use App\Actions\Dropshipping\WooCommerce\PruneWooWebhooks;
use App\Actions\Dropshipping\WooCommerce\ReAuthorizeRetinaWooCommerceUser;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\ReconnectRetinaCustomerSalesChannel;
use App\Actions\Retina\Dropshipping\Portfolio\RetranslateRetinaPortfolios;
use App\Actions\Dropshipping\WooCommerce\StoreTemporaryWooUser;
use App\Actions\Dropshipping\WooCommerce\TestConnectionWooCommerceUser;
use App\Actions\Maintenance\Dropshipping\RepairWooChannelReconnects;
use App\Actions\Maintenance\Dropshipping\RepairWooParkedButLiveChannels;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Dropshipping\OrderImportRetryStatusEnum;
use App\Enums\Dropshipping\WooCommerceConnectionFailureEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Http\Resources\Dropshipping\PlatformPortfolioLogsResource;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Dispatching\Shipment;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\PlatformPortfolioLogs;
use App\Models\Dropshipping\Portfolio;
use App\Models\Helpers\Address;
use App\Models\Helpers\Language;
use App\Models\Ordering\Order;
use Carbon\Carbon;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

require_once __DIR__.'/../../Support/WooCommerceHelpers.php';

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

    $this->customer = createCustomer($this->shop);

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

test('authorising a store stores the keys, checks the connection and registers the webhooks', function () {
    $customer = wooCustomer($this->shop);

    wooFake([
        'POST webhooks' => Http::sequence()
            ->push(['id' => 142, 'name' => 'Order created', 'status' => 'active', 'topic' => 'order.created'], 201)
            ->push(['id' => 143, 'name' => 'Product deleted', 'status' => 'active', 'topic' => 'product.deleted'], 201),
        'GET settings/products/woocommerce_weight_unit' => Http::response(['id' => 'woocommerce_weight_unit', 'value' => 'lbs', 'group_id' => 'products']),
        'GET settings/products/woocommerce_dimension_unit' => Http::response(['id' => 'woocommerce_dimension_unit', 'value' => 'in', 'group_id' => 'products']),
    ]);

    StoreTemporaryWooUser::run($customer, ['name' => 'My Woo Shop', 'url' => WOO_STORE_URL.'/']);
    CallbackRetinaWooCommerceUser::make()->handle($customer, ['consumer_key' => 'ck_live', 'consumer_secret' => 'cs_live']);
    CheckTemporaryWooUserApiKeys::make()->handle($customer);

    $wooCommerceUser = $customer->wooCommerceUser()->first();
    $channel         = $wooCommerceUser->customerSalesChannel;

    expect($wooCommerceUser->consumer_key)->toBe('ck_live')
        ->and($wooCommerceUser->consumer_secret)->toBe('cs_live')
        ->and($wooCommerceUser->store_url)->toBe(WOO_STORE_URL)
        ->and($channel->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED)
        ->and($channel->platform_status)->toBeTrue()
        ->and(Arr::get($wooCommerceUser->settings, 'webhooks'))->toBe(['order_created' => 142, 'product_deleted' => 143])
        ->and(Arr::get($wooCommerceUser->settings, 'weight_option'))->toBe('lbs')
        ->and(Arr::get($wooCommerceUser->settings, 'dimension_option'))->toBe('in')
        ->and(StoreWooCommerceProduct::dimensionUnit($wooCommerceUser))->toBe('inch');

    $webhooks = wooSent('POST', 'webhooks');
    expect($webhooks)->toHaveCount(2)
        ->and($webhooks[0]->data()['topic'])->toBe('order.created')
        ->and($webhooks[0]->data()['delivery_url'])->toContain('/woocommerce/'.$wooCommerceUser->id.'/orders/catch')
        ->and($webhooks[1]->data()['topic'])->toBe('product.deleted')
        ->and(wooSent('GET', 'settings')->first()->hasHeader('Authorization'))->toBeTrue();
});

test('authorisation is refused when the store rejects the keys', function () {
    $customer = wooCustomer($this->shop);

    wooFake(wooDown(wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401)));

    StoreTemporaryWooUser::run($customer, ['name' => 'Bad Keys', 'url' => WOO_STORE_URL]);
    CallbackRetinaWooCommerceUser::make()->handle($customer, ['consumer_key' => 'ck_bad', 'consumer_secret' => 'cs_bad']);

    expect(fn () => CheckTemporaryWooUserApiKeys::make()->handle($customer))->toThrow(ValidationException::class)
        ->and($customer->wooCommerceUser()->count())->toBe(0);
});

test('entering the account name again after the store posted its keys keeps the keys, a new url drops them', function () {
    $customer = wooCustomer($this->shop);

    wooFake([
        'POST webhooks' => Http::response(['id' => 142, 'status' => 'active'], 201),
        'GET settings/products/woocommerce_weight_unit' => Http::response(['id' => 'woocommerce_weight_unit', 'value' => 'kg', 'group_id' => 'products']),
    ]);

    StoreTemporaryWooUser::run($customer, ['name' => 'My Woo Shop']);
    StoreTemporaryWooUser::run($customer, ['url' => 'https://other.example.test']);
    CallbackRetinaWooCommerceUser::make()->handle($customer, ['consumer_key' => 'ck_other', 'consumer_secret' => 'cs_other']);
    StoreTemporaryWooUser::run($customer, ['url' => WOO_STORE_URL]);

    expect(fn () => CheckTemporaryWooUserApiKeys::make()->handle($customer))->toThrow(ValidationException::class);

    CallbackRetinaWooCommerceUser::make()->handle($customer, ['consumer_key' => 'ck_live', 'consumer_secret' => 'cs_live']);
    StoreTemporaryWooUser::run($customer, ['name' => 'My Woo Shop']);
    StoreTemporaryWooUser::run($customer, ['url' => WOO_STORE_URL]);
    CheckTemporaryWooUserApiKeys::make()->handle($customer);

    $wooCommerceUser = $customer->wooCommerceUser()->sole();

    expect($wooCommerceUser->consumer_key)->toBe('ck_live')
        ->and($wooCommerceUser->store_url)->toBe(WOO_STORE_URL)
        ->and(fn () => CheckTemporaryWooUserApiKeys::make()->handle($customer))->toThrow(ValidationException::class)
        ->and($customer->wooCommerceUser()->count())->toBe(1);
});

test('a wordpress dashboard address is authorised as the store home address', function (string $pasted) {
    expect(AuthorizeRetinaWooCommerceUser::storeHomeUrl($pasted))->toBe('https://www.shop.example.test');
})->with([
    'https://www.shop.example.test/wp-admin',
    'https://www.shop.example.test/wp-admin/',
    ' https://www.shop.example.test/wp-admin/admin.php?page=wc-settings ',
    'https://www.shop.example.test/',
]);

test('a store whose host refuses our server is told to ask its host, not to check its url', function () {
    Http::swap(new Factory(app(Dispatcher::class)));
    Http::fake(['*' => Http::failedConnection("cURL error 7: Failed to connect to shop.example.test port 443 after 98 ms: Couldn't connect to server (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for ".WOO_STORE_URL.'/wp-json/wc/v3')]);

    $messages   = [];
    $storeCheck = Arr::last(AuthorizeRetinaWooCommerceUser::make()->rules()['url']);
    $storeCheck('url', WOO_STORE_URL, function (string $message) use (&$messages) {
        $messages[] = $message;
    });

    expect($messages)->toHaveCount(1)
        ->and($messages[0])->toContain('blocking our servers')
        ->and($messages[0])->toContain('65.109.156.60, 65.109.156.59, 2a01:4f9:3080:1324::2, 2a01:4f9:3080:1325::2, 65.109.156.41, 157.180.99.45');
});

test('a forbidden reply or an html page is not a working connection', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake(wooDown(wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 403)));
    expect($wooCommerceUser->checkConnection())->toBeFalse();

    wooFake(wooDown(Http::response('<!DOCTYPE html><html><head><title>Maintenance</title></head><body>Back soon</body></html>', 200, ['Content-Type' => 'text/html'])));
    expect($wooCommerceUser->checkConnection())->toBeFalse();

    wooFake(wooDown(Http::response(['code' => 'rest_no_route', 'message' => 'No route was found matching the URL and request method.', 'data' => ['status' => 404]], 404)));
    expect($wooCommerceUser->checkConnection())->toBeFalse();

    wooFake();
    expect($wooCommerceUser->checkConnection())->toBeTrue();
});

test('a key that cannot read settings but can read orders still counts as connected', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake([
        'GET settings' => wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 403),
        'GET orders'   => Http::response([wooOrder(1, [])]),
    ]);
    expect($wooCommerceUser->checkConnection())->toBeTrue()
        ->and(wooQuery(wooSent('GET', 'orders')->first())['per_page'])->toBe('1');

    wooFake([
        'GET settings' => Http::response(['data' => wooSettingsGroups()]),
        'GET orders'   => Http::response([]),
    ]);
    expect($wooCommerceUser->checkConnection())->toBeTrue();

    wooFake();
    expect($wooCommerceUser->checkConnection())->toBeTrue()
        ->and(wooSent('GET', 'orders'))->toHaveCount(0);
});

test('checking a channel marks it not ready while the store is down and authenticated once it answers again', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);

    wooFake(wooDown(Http::response('Internal Server Error', 500)));
    $channel = CheckWooChannel::run($wooCommerceUser);

    expect($channel->platform_status)->toBeFalse()
        ->and($channel->state)->toBe(CustomerSalesChannelStateEnum::NOT_READY)
        ->and($channel->connection_failure)->toBe(WooCommerceConnectionFailureEnum::STORE_ERROR)
        ->and($channel->is_blocked)->toBeFalse();

    $channel->update(['ban_stock_update_util' => now()->addMinute(), 'settings' => ['pricing' => ['type' => 'percent']]]);

    wooFake();
    $channel = CheckWooChannel::run($wooCommerceUser->refresh());

    expect($channel->platform_status)->toBeTrue()
        ->and($channel->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED)
        ->and($channel->ban_stock_update_util)->toBeNull()
        ->and($channel->connection_failure)->toBeNull()
        ->and($channel->is_blocked)->toBeFalse()
        ->and(Arr::get($channel->fresh()->settings, 'woocommerce.not_ready_reason'))->toBeNull()
        ->and(Arr::get($channel->fresh()->settings, 'pricing.type'))->toBe('percent')
        ->and(wooSent('POST', 'webhooks'))->toHaveCount(0);
});

test('checking a channel keeps the name the customer gave it', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);
    $wooCommerceUser->customerSalesChannel->update(['name' => 'Renamed by customer']);

    wooFake();

    expect(CheckWooChannel::run($wooCommerceUser->refresh())->name)->toBe('Renamed by customer');
});

test('checking a channel follows the weight unit the store uses now, and keeps the stored one when the store does not say', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'lbs']]);

    wooFake(['GET settings/products/woocommerce_weight_unit' => Http::response(['value' => 'kg'])]);
    CheckWooChannel::run($wooCommerceUser->refresh());

    expect(Arr::get($wooCommerceUser->refresh()->settings, 'weight_option'))->toBe('kg')
        ->and(Arr::get($wooCommerceUser->settings, 'webhooks'))->toBe(['order_created' => 1, 'product_deleted' => 2]);

    wooFake(['GET settings/products/woocommerce_weight_unit' => wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 403)]);
    CheckWooChannel::run($wooCommerceUser->refresh());

    expect(Arr::get($wooCommerceUser->refresh()->settings, 'weight_option'))->toBe('kg');
});

test('repairing the weights of a channel reads the store unit first and resends the weights in it', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['weight_option' => 'lbs']]);
    $channel = $wooCommerceUser->customerSalesChannel;

    $this->product->update(['gross_weight' => 380]);
    wooPortfolio($channel, $this->product, '795', 'aw-weight-1');

    wooFake([
        'GET products/795'  => Http::response(wooProduct(795, ['sku' => 'aw-weight-1', 'weight' => '0.84'])),
        'POST products/batch' => Http::response(['update' => [['id' => 795]]]),
    ]);

    $this->artisan('repair:woo_miss_weight', ['customerSalesChannel' => $channel->slug])->assertSuccessful();

    expect(Arr::get($wooCommerceUser->refresh()->settings, 'weight_option'))->toBe('kg')
        ->and(wooSent('POST', 'products/batch')->first()->data())->toBe(['update' => [['weight' => 0.38, 'id' => '795']]]);
});

test('checking a channel records why its store cannot be reached and only counts a refusal or a firewall as blocked', function ($reply, WooCommerceConnectionFailureEnum $failure, bool $isBlocked) {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake(['GET settings' => $reply, 'GET orders' => $reply]);
    $channel = CheckWooChannel::run($wooCommerceUser)->fresh();

    expect($channel->platform_status)->toBeFalse()
        ->and($channel->connection_failure)->toBe($failure)
        ->and($channel->is_blocked)->toBe($isBlocked)
        ->and(Arr::get($channel->settings, 'woocommerce.not_ready_reason'))->toBe($failure->customerMessage());
})->with([
    'connection refused'        => [fn () => Http::failedConnection("cURL error 7: Failed to connect to shop.example.test port 443 after 98 ms: Couldn't connect to server"), WooCommerceConnectionFailureEnum::REFUSED, true],
    'cloudflare challenge'      => [fn () => Http::response('<!DOCTYPE html><html><head><title>Just a moment...</title></head><body><div id="cf-chl-widget"></div></body></html>', 403, ['Content-Type' => 'text/html']), WooCommerceConnectionFailureEnum::FIREWALL, true],
    'under attack interstitial' => [fn () => Http::response('<html><head><title>Checking your browser before accessing the store</title></head><body>DDoS protection by Cloudflare</body></html>', 503, ['Content-Type' => 'text/html']), WooCommerceConnectionFailureEnum::FIREWALL, true],
    'store 404 page wording'    => [fn () => Http::response('<html><head><title>Page not found</title></head><body>Access denied to members area? Log in.</body></html>', 404, ['Content-Type' => 'text/html']), WooCommerceConnectionFailureEnum::NOT_WOOCOMMERCE, false],
    'rate limited'              => [fn () => Http::response('Too Many Requests', 429), WooCommerceConnectionFailureEnum::FIREWALL, true],
    'rest api disabled'         => [fn () => Http::response(['code' => 'rest_cannot_access', 'message' => 'Only authenticated users can access the REST API.', 'data' => ['status' => 401]], 401), WooCommerceConnectionFailureEnum::FIREWALL, true],
    'timeout'                   => [fn () => Http::failedConnection('cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received'), WooCommerceConnectionFailureEnum::TIMEOUT, false],
    'domain gone'               => [fn () => Http::failedConnection('cURL error 6: Could not resolve host: shop.example.test'), WooCommerceConnectionFailureEnum::DNS, false],
    'expired certificate'       => [fn () => Http::failedConnection('cURL error 60: SSL certificate problem: certificate has expired'), WooCommerceConnectionFailureEnum::TLS, false],
    'key cannot read'           => [fn () => wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401), WooCommerceConnectionFailureEnum::CREDENTIALS, false],
    'key invalid'               => [fn () => wooError('woocommerce_rest_authentication_error', 'Consumer key is invalid.', 401), WooCommerceConnectionFailureEnum::CREDENTIALS, false],
    'woocommerce removed'       => [fn () => Http::response(['code' => 'rest_no_route', 'message' => 'No route was found matching the URL and request method.', 'data' => ['status' => 404]], 404), WooCommerceConnectionFailureEnum::NOT_WOOCOMMERCE, false],
    'moved to another platform' => [fn () => Http::response('Bad Request', 400, ['Content-Type' => 'text/html']), WooCommerceConnectionFailureEnum::NOT_WOOCOMMERCE, false],
    'site page instead of api'  => [fn () => Http::response('<!DOCTYPE html><html><head><title>My shop</title></head><body>Welcome</body></html>', 200, ['Content-Type' => 'text/html']), WooCommerceConnectionFailureEnum::NOT_WOOCOMMERCE, false],
    'redirected to www'         => [fn () => fn (Request $request) => str_contains($request->url(), '://www.')
        ? wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401)
        : Http::response('', 301, ['Location' => str_replace('://', '://www.', $request->url())]), WooCommerceConnectionFailureEnum::REDIRECTED, false],
    'gateway timeout page'      => [fn () => Http::response("<html>\r\n<head><title>504 Gateway Time-out</title></head>\r\n<body><center><h1>504 Gateway Time-out</h1></center><hr><center>nginx</center></body>\r\n</html>", 504, ['Content-Type' => 'text/html']), WooCommerceConnectionFailureEnum::STORE_ERROR, false],
]);

test('a parked channel records why its store still fails on the first run of the day without being revived', function () {
    $parked = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $parked->update(['ping_error_count' => PingActiveWooChannel::PARKED_AFTER_FAILURES, 'platform_status' => false, 'state' => CustomerSalesChannelStateEnum::NOT_READY]);

    wooFakeForPing(wooDown(Http::response('<html><head><title>Just a moment...</title></head></html>', 403, ['Content-Type' => 'text/html'])));

    Carbon::setTestNow(Carbon::parse('2026-09-07 00:10:00'));
    Artisan::call('woo:ping_active_channel');
    Carbon::setTestNow();

    $parked->refresh();
    expect($parked->connection_failure)->toBe(WooCommerceConnectionFailureEnum::FIREWALL)
        ->and($parked->is_blocked)->toBeTrue()
        ->and(Arr::get($parked->settings, 'woocommerce.not_ready_reason'))->toBe(WooCommerceConnectionFailureEnum::FIREWALL->customerMessage())
        ->and($parked->ping_error_count)->toBe(PingActiveWooChannel::PARKED_AFTER_FAILURES)
        ->and($parked->platform_status)->toBeFalse()
        ->and($parked->state)->toBe(CustomerSalesChannelStateEnum::NOT_READY);
});

test('the test connection button explains why the store failed', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake(wooDown(wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401)));

    expect(fn () => TestConnectionWooCommerceUser::make()->handle($wooCommerceUser->customerSalesChannel))
        ->toThrow(ValidationException::class, WooCommerceConnectionFailureEnum::CREDENTIALS->customerMessage());
});

test('connecting the same store again reuses the channel and, after a close, brings it back with its portfolio', function () {
    $customer = wooCustomer($this->shop);

    $first   = wooConnect($customer, ['name' => 'reused-store', 'store_url' => 'https://Shop.Example.test/', 'consumer_key' => 'ck_1']);
    $channel = $first->customerSalesChannel;
    expect($first->store_url)->toBe(WOO_STORE_URL);

    $portfolio = wooPortfolio($channel, $this->product, '794');

    $second = wooConnect($customer, ['name' => 'reused-store', 'store_url' => WOO_STORE_URL, 'consumer_key' => 'ck_2']);

    expect($second->id)->toBe($first->id)
        ->and($second->consumer_key)->toBe('ck_2')
        ->and($second->customer_sales_channel_id)->toBe($channel->id)
        ->and($customer->customerSalesChannels()->count())->toBe(1)
        ->and($customer->wooCommerceUser()->count())->toBe(1);

    CloseCustomerSalesChannel::make()->handle($channel);

    expect($channel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($first->fresh()->trashed())->toBeTrue()
        ->and($portfolio->fresh()->status)->toBeFalse();

    $third = wooConnect($customer, ['name' => 'reused-store', 'store_url' => WOO_STORE_URL, 'consumer_key' => 'ck_3']);
    $channel->refresh();

    expect($third->id)->toBe($first->id)
        ->and($third->trashed())->toBeFalse()
        ->and($customer->customerSalesChannels()->count())->toBe(1)
        ->and($channel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($channel->closed_at)->toBeNull()
        ->and($channel->name)->toBe('reused-store')
        ->and($channel->user?->id)->toBe($first->id)
        ->and($portfolio->fresh()->status)->toBeTrue();

    $other = wooConnect($customer, ['name' => 'other-store', 'store_url' => 'https://other.example.test']);
    expect($other->id)->not->toBe($first->id)
        ->and($customer->customerSalesChannels()->count())->toBe(2);
});

test('reviving a closed channel restores its user and checks the store', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);
    $channel = $wooCommerceUser->customerSalesChannel;

    CloseCustomerSalesChannel::make()->handle($channel);
    expect($wooCommerceUser->fresh()->trashed())->toBeTrue();

    wooFakeForPing();
    ReviveInActiveWooChannel::make()->handle($channel->refresh());

    expect($wooCommerceUser->fresh()->trashed())->toBeFalse()
        ->and($channel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($channel->fresh()->platform_status)->toBeTrue()
        ->and(Arr::get($wooCommerceUser->fresh()->settings, 'webhooks'))->toHaveKeys(['order_created', 'product_deleted'])
        ->and(wooSent('POST', 'webhooks'))->toHaveCount(2);
});

test('a webhook the store saved without answering is taken over by the next check instead of created again, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $webhooks        = [];
    $store           = wooFakeWebhookStore($webhooks);

    wooFake(array_merge($store, [
        'POST webhooks' => function ($request) use ($store) {
            $store['POST webhooks']($request);

            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
        },
    ]));
    CheckWooChannel::run($wooCommerceUser);

    expect($webhooks)->toHaveCount(2)
        ->and(Arr::get($wooCommerceUser->fresh()->settings, 'webhooks'))->toBeEmpty();

    wooFake($store);
    CheckWooChannel::run($wooCommerceUser->refresh());

    expect($webhooks)->toHaveCount(2)
        ->and(wooSent('POST', 'webhooks'))->toHaveCount(0)
        ->and(Arr::get($wooCommerceUser->fresh()->settings, 'webhooks'))->toBe(['order_created' => 1, 'product_deleted' => 2]);
});

test('no webhook is created while the store does not list the ones it has, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    foreach ([Http::response('<html><head><title>Oops</title></head></html>'), Http::response('Internal Server Error', 500)] as $reply) {
        wooFake(['GET webhooks' => $reply]);
        CheckWooChannel::run($wooCommerceUser->refresh());

        expect(wooSent('POST', 'webhooks'))->toHaveCount(0)
            ->and(Arr::get($wooCommerceUser->fresh()->settings, 'webhooks'))->toBeNull()
            ->and($wooCommerceUser->customerSalesChannel->fresh()->platform_status)->toBeTrue();
    }
});

test('a webhook the store disabled is replaced when a channel without stored webhooks is checked, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $webhooks        = [
        wooWebhook($wooCommerceUser, 1, 'order_created', ['status' => 'disabled']),
        wooWebhook($wooCommerceUser, 2, 'product_deleted'),
    ];

    wooFake(wooFakeWebhookStore($webhooks));
    CheckWooChannel::run($wooCommerceUser);

    expect(wooSent('POST', 'webhooks'))->toHaveCount(1)
        ->and(Arr::get($wooCommerceUser->fresh()->settings, 'webhooks'))->toBe(['order_created' => 3, 'product_deleted' => 2]);
});

test('a store with copies of our webhooks is left with the one of each we hold, and nobody else\'s is touched, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 41, 'product_deleted' => 9999], 'weight_option' => 'kg']]);

    $webhooks = [];
    foreach (range(1, 240, 2) as $id) {
        $webhooks[] = wooWebhook($wooCommerceUser, $id, 'order_created');
        $webhooks[] = wooWebhook($wooCommerceUser, $id + 1, 'product_deleted');
    }
    $othersOwn = [
        wooWebhook($wooCommerceUser, 301, 'order_created', ['delivery_url' => 'https://erp.example.test/orders']),
        wooWebhook($wooCommerceUser, 302, 'order_created', ['delivery_url' => route('webhooks.woo.orders.catch', ['wooCommerceUser' => $wooCommerceUser->id.'9'])]),
        wooWebhook($wooCommerceUser, 303, 'order_created', ['topic' => 'order.updated']),
    ];
    $webhooks = [...$webhooks, ...$othersOwn];

    $slug = $wooCommerceUser->customerSalesChannel->slug;
    $wooCommerceUser->customerSalesChannel->update(['can_connect_to_platform' => true]);

    wooFake(wooFakeWebhookStore($webhooks));
    CheckWooChannel::run($wooCommerceUser);
    $this->artisan('woo:prune-webhooks', ['customerSalesChannel' => $slug])->assertSuccessful();
    $this->artisan('woo:prune-webhooks', ['--delete' => true])->assertFailed();

    expect($webhooks)->toHaveCount(243)
        ->and(wooSent('POST', 'webhooks/batch'))->toHaveCount(0);

    $this->artisan('woo:prune-webhooks', ['customerSalesChannel' => $slug, '--delete' => true])->assertSuccessful();

    expect(array_column($webhooks, 'id'))->toEqualCanonicalizing([41, 240, 301, 302, 303])
        ->and(wooSent('POST', 'webhooks'))->toHaveCount(0)
        ->and(wooSent('POST', 'webhooks/batch')->every(fn ($request) => count($request->data()['delete']) <= 100))->toBeTrue();
});

test('a store that caches its webhook list is read afresh after a prune, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);
    $webhooks = [];
    foreach (range(1, 8, 2) as $id) {
        $webhooks[] = wooWebhook($wooCommerceUser, $id, 'order_created');
        $webhooks[] = wooWebhook($wooCommerceUser, $id + 1, 'product_deleted');
    }

    $store     = wooFakeWebhookStore($webhooks);
    $pageCache = [];
    wooFake(array_merge($store, [
        'GET webhooks' => function ($request) use ($store, &$pageCache) {
            return $pageCache[$request->url()] ??= $store['GET webhooks']($request);
        },
    ]));

    $pruned = PruneWooWebhooks::run($wooCommerceUser);

    expect($pruned['deleted'])->toBe(6)
        ->and(PruneWooWebhooks::run($wooCommerceUser->refresh(), countOnly: true))->toMatchArray(['order_created' => 1, 'product_deleted' => 1, 'surplus' => 0]);
});

test('closing a channel takes our webhooks out of the store, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $webhooks        = [];

    wooFake(wooFakeWebhookStore($webhooks));
    CheckWooChannel::run($wooCommerceUser);
    $webhooks[] = ['id' => 50, 'status' => 'active', 'topic' => 'order.created', 'delivery_url' => 'https://erp.example.test/orders'];

    CloseCustomerSalesChannel::make()->handle($wooCommerceUser->refresh()->customerSalesChannel);

    expect(array_column($webhooks, 'id'))->toBe([50])
        ->and(Arr::get($wooCommerceUser->fresh()->settings, 'webhooks'))->toBeNull();
});

test('a channel reconnected while its webhooks are being removed keeps the newest ones, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $webhooks        = [];
    foreach (range(1, 240, 2) as $id) {
        $webhooks[] = wooWebhook($wooCommerceUser, $id, 'order_created');
        $webhooks[] = wooWebhook($wooCommerceUser, $id + 1, 'product_deleted');
    }
    $wooCommerceUser->delete();

    $store = wooFakeWebhookStore($webhooks);
    wooFake(array_merge($store, [
        'POST webhooks/batch' => function ($request) use ($store, $wooCommerceUser) {
            $wooCommerceUser->fresh()->restore();

            return $store['POST webhooks/batch']($request);
        },
    ]));

    expect(PruneWooWebhooks::run($wooCommerceUser))->toMatchArray(['surplus' => 240, 'deleted' => 100])
        ->and(array_column($webhooks, 'id'))->toBe(range(101, 240));
});

test('re-authorisation writes the new keys on the existing user', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);

    wooFakeForPing();
    CallbackRetinaWooCommerceUser::make()->handleReAuthorization($wooCommerceUser, ['consumer_key' => 'ck_new', 'consumer_secret' => 'cs_new']);

    expect($wooCommerceUser->fresh()->consumer_key)->toBe('ck_new')
        ->and($wooCommerceUser->fresh()->consumer_secret)->toBe('cs_new')
        ->and($wooCommerceUser->customerSalesChannel->fresh()->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED);
});

test('re-authorising a store that lost our webhooks registers one of each again, PRE-208', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 501, 'product_deleted' => 502], 'weight_option' => 'kg']]);
    $webhooks = [wooWebhook($wooCommerceUser, 7, 'order_created')];

    wooFake(wooFakeWebhookStore($webhooks));
    CallbackRetinaWooCommerceUser::make()->handleReAuthorization($wooCommerceUser, ['consumer_key' => 'ck_new', 'consumer_secret' => 'cs_new']);

    expect($webhooks)->toHaveCount(2)
        ->and(Arr::get($wooCommerceUser->fresh()->settings, 'webhooks'))->toBe(['order_created' => 7, 'product_deleted' => 8])
        ->and(Arr::get($wooCommerceUser->fresh()->settings, 'weight_option'))->toBe('kg');
});

test('re-authorisation answers WooCommerce without waiting for the store', function () {
    Queue::fake();
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $token = ReAuthorizeRetinaWooCommerceUser::make()->storeWooAuthorizationToken(['woo_commerce_user_id' => $wooCommerceUser->id]);

    $timedOut = fn () => throw new ConnectionException('cURL error 28: Connection timed out');
    wooFake(['GET settings' => $timedOut, 'GET orders' => $timedOut]);

    postJson(route('webhooks.woo.callback'), [
        'user_id'         => $token,
        'consumer_key'    => 'ck_slow',
        'consumer_secret' => 'cs_slow',
        'key_permissions' => 'read_write',
    ])->assertSuccessful();

    expect($wooCommerceUser->fresh()->consumer_key)->toBe('ck_slow');
    CheckWooChannel::assertPushed(fn (CheckWooChannel $job, array $arguments) => $arguments[0]->id === $wooCommerceUser->id);
});

test('a store that moved is reconnected at its new address on the same channel, which changes only once the new store sends its keys', function () {
    Queue::fake();
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channelId       = $wooCommerceUser->customer_sales_channel_id;
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1], 'weight_option' => 'kg']]);

    $link = ReAuthorizeRetinaWooCommerceUser::run($wooCommerceUser, 3600, 'https://Moved.Example.test/');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    expect($link)->toStartWith('https://moved.example.test/wc-auth/v1/authorize?')
        ->and($wooCommerceUser->fresh()->store_url)->toBe(WOO_STORE_URL);

    postJson(route('webhooks.woo.callback'), [
        'user_id'         => $query['user_id'],
        'consumer_key'    => 'ck_moved',
        'consumer_secret' => 'cs_moved',
        'key_permissions' => 'read_write',
    ])->assertSuccessful();

    $wooCommerceUser->refresh();
    expect($wooCommerceUser->store_url)->toBe('https://moved.example.test')
        ->and($wooCommerceUser->consumer_key)->toBe('ck_moved')
        ->and($wooCommerceUser->customer_sales_channel_id)->toBe($channelId)
        ->and(Arr::get($wooCommerceUser->settings, 'webhooks'))->toBeNull()
        ->and(Arr::get($wooCommerceUser->settings, 'weight_option'))->toBe('kg');
});

test('reconnecting without a new address keeps the stored one, and an address another channel uses is refused', function () {
    $customer        = wooCustomer($this->shop);
    $wooCommerceUser = wooConnect($customer);
    wooConnect($customer, ['name' => 'other-store', 'store_url' => 'https://other.example.test']);

    expect(ReAuthorizeRetinaWooCommerceUser::run($wooCommerceUser))->toStartWith(WOO_STORE_URL.'/wc-auth/v1/authorize?');

    expect(fn () => ReAuthorizeRetinaWooCommerceUser::run($wooCommerceUser, 3600, 'https://OTHER.example.test/'))
        ->toThrow(ValidationException::class);
});

test('a new store address on reconnect must be https and answer as a WooCommerce store', function () {
    Http::fake([
        'https://moved.example.test/*'  => Http::response(['namespace' => 'wc/v3']),
        'https://not-woo.example.test/*' => Http::response('<html></html>', 404),
    ]);
    $rules = ReconnectRetinaCustomerSalesChannel::make()->rules();

    expect(Validator::make(['url' => 'https://moved.example.test'], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['url' => 'http://moved.example.test'], $rules)->errors()->has('url'))->toBeTrue()
        ->and(Validator::make(['url' => 'https://not-woo.example.test'], $rules)->errors()->has('url'))->toBeTrue()
        ->and(Validator::make([], $rules)->passes())->toBeTrue();
});

test('the order webhook only queues a fetch, its payload is never trusted', function () {
    Queue::fake();
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    postJson(route('webhooks.woo.orders.catch', ['wooCommerceUser' => $wooCommerceUser->id]), [
        'id'         => 999,
        'order_key'  => 'wc_order_forged',
        'line_items' => [wooLineItem(1, 794)],
    ])->assertSuccessful();

    FetchWooUserOrders::assertPushed(fn (FetchWooUserOrders $job, array $arguments) => $arguments[0]->id === $wooCommerceUser->id);
    expect(Order::where('platform_order_id', 'wc_order_forged')->exists())->toBeFalse();
});

test('fetching orders imports a paid processing order with its client, address and lines', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $portfolio       = wooPortfolio($channel, $this->product, '93');

    wooFake([
        'GET orders' => Http::response([wooOrder(727, [wooLineItem(315, 93, 2)])]),
    ]);

    FetchWooUserOrders::run($wooCommerceUser);

    $query = wooQuery(wooSent('GET', 'orders')->first());
    expect($query['status'])->toBe('processing,completed')
        ->and($query['per_page'])->toBe('100')
        ->and($query)->toHaveKey('after');

    $order = $channel->orders()->first();
    expect($order)->toBeInstanceOf(Order::class)
        ->and($order->platform_order_id)->toBe('wc_order_key727')
        ->and($order->customer_reference)->toBe('727')
        ->and(Arr::get($order->data, 'woo_order.id'))->toBe(727)
        ->and($order->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and($order->transactions()->count())->toBe(1)
        ->and((int) $order->transactions()->first()->quantity_ordered)->toBe(2)
        ->and($order->transactions()->first()->platform_transaction_id)->toBe('315')
        ->and($order->transactions()->first()->historic_asset_id)->toBe($portfolio->item->currentHistoricProduct->id)
        ->and($order->deliveryAddress->address_line_1)->toBe('2 Shipping Street')
        ->and($order->deliveryAddress->postal_code)->toBe('S2 2BB')
        ->and($order->deliveryAddress->country_code)->toBe('GB')
        ->and($order->customer_notes)->toBeNull();

    $client = $order->customerClient;
    expect($client->reference)->toBe('John Doe Acme Ltd'.$channel->id)
        ->and($client->email)->toBe('john.doe@example.com')
        ->and($client->contact_name)->toBe('John Doe')
        ->and($client->company_name)->toBe('Acme Ltd')
        ->and($client->address->address_line_1)->toBe('1 Billing Road')
        ->and($wooCommerceUser->debugWebhooks()->count())->toBe(1);
});

test('fetching the same order again does not import it twice and a returning client is updated not duplicated', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '93');

    wooFake(['GET orders' => Http::response([wooOrder(727, [wooLineItem(315, 93)])])]);
    FetchWooUserOrders::run($wooCommerceUser);
    FetchWooUserOrders::run($wooCommerceUser);

    expect($channel->orders()->count())->toBe(1);

    wooFake(['GET orders' => Http::response([wooOrder(728, [wooLineItem(316, 93)], ['billing' => ['email' => 'new.mail@example.com'], 'shipping' => ['phone' => '+44 (0)114 000 111']])])]);
    FetchWooUserOrders::run($wooCommerceUser);

    expect($channel->orders()->count())->toBe(2)
        ->and($channel->clients()->count())->toBe(1)
        ->and($channel->clients()->first()->email)->toBe('new.mail@example.com')
        ->and($channel->clients()->first()->phone)->toBe('+440114000111');
});

test('the end customer checkout note is stored as the order customer notes', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '93');

    wooFake([
        'GET orders' => Http::response([wooOrder(728, [wooLineItem(316, 93)], ['customer_note' => "  Packeta Z-BOX 12345\n"])]),
    ]);

    FetchWooUserOrders::run($wooCommerceUser);

    expect($channel->orders()->first()->customer_notes)->toBe('Packeta Z-BOX 12345');
});

test('unpaid, cancelled and address-less orders are skipped', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '93');

    wooFake([
        'GET orders' => Http::response([
            wooOrder(730, [wooLineItem(1, 93)], ['date_paid' => null, 'date_paid_gmt' => null]),
            wooOrder(731, [wooLineItem(2, 93)], ['status' => 'cancelled']),
            wooOrder(732, [wooLineItem(3, 93)], ['status' => 'refunded']),
            wooOrder(733, [wooLineItem(4, 93)], ['shipping' => ['country' => '']]),
        ]),
    ]);

    FetchWooUserOrders::run($wooCommerceUser);

    expect($channel->orders()->count())->toBe(0)
        ->and($wooCommerceUser->debugWebhooks()->count())->toBe(0);
});

test('a completed order paid after the cutoff is imported, one paid before it is left to the merchant', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '93');

    wooFake([
        'GET orders' => Http::response([
            wooOrder(740, [wooLineItem(1, 93)], ['status' => 'completed', 'date_paid_gmt' => '2026-10-30T23:11:40']),
            wooOrder(741, [wooLineItem(2, 93)], ['status' => 'completed', 'date_paid_gmt' => '2026-10-28T11:51:25']),
        ]),
    ]);

    FetchWooUserOrders::run($wooCommerceUser);

    expect($channel->orders()->pluck('customer_reference')->all())->toBe(['740']);
});

test('an order with no portfolio line is ignored and lines outside the portfolio are dropped from a mixed order', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '93');

    wooFake([
        'GET orders' => Http::response([
            wooOrder(740, [wooLineItem(1, 999)]),
            wooOrder(741, [wooLineItem(2, 93, 3), wooLineItem(3, 999, 5)]),
        ]),
    ]);

    FetchWooUserOrders::run($wooCommerceUser);

    $orders = $channel->orders()->get();
    expect($orders)->toHaveCount(1)
        ->and($orders[0]->platform_order_id)->toBe('wc_order_key741')
        ->and($orders[0]->transactions()->count())->toBe(1)
        ->and((int) $orders[0]->transactions()->first()->quantity_ordered)->toBe(3)
        ->and($wooCommerceUser->debugWebhooks()->pluck('data')->pluck('id')->all())->toBe([741]);
});

test('a variation line resolves through the variation id first and through its parent product otherwise', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $parent          = wooPortfolio($channel, $this->product, '22', 'parent-sku');
    $variation       = wooPortfolio($channel, wooSecondProduct($this->shop, $this->product), '23', 'variation-sku');

    wooFake([
        'GET orders' => Http::response([
            wooOrder(750, [wooLineItem(1, 22, 1, 23)]),
            wooOrder(751, [wooLineItem(2, 22, 1, 24)]),
        ]),
    ]);

    FetchWooUserOrders::run($wooCommerceUser);

    $byVariation = $channel->orders()->where('platform_order_id', 'wc_order_key750')->first();
    $byParent    = $channel->orders()->where('platform_order_id', 'wc_order_key751')->first();

    expect($byVariation->transactions()->first()->historic_asset_id)->toBe($variation->item->currentHistoricProduct->id)
        ->and($byParent->transactions()->first()->historic_asset_id)->toBe($parent->item->currentHistoricProduct->id);
});

test('a line bought from a translated copy of a linked product (own woo id, same sku) is imported by its sku, only in orders paid after it went live', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $portfolio       = wooPortfolio($channel, $this->product, '78810', 'bo-16');

    wooFake([
        'GET orders' => Http::response([
            wooOrder(760, [array_merge(wooLineItem(1, 78813, 2), ['sku' => 'BO-16'])], ['date_paid_gmt' => '2026-12-03T09:00:00']),
            wooOrder(761, [array_merge(wooLineItem(2, 78814), ['sku' => 'not-ours'])], ['date_paid_gmt' => '2026-12-03T09:00:00']),
            wooOrder(762, [array_merge(wooLineItem(3, 78814), ['sku' => 'bo-16'])]),
        ]),
    ]);

    FetchWooUserOrders::run($wooCommerceUser);

    $orders = $channel->orders()->get();
    expect($orders)->toHaveCount(1)
        ->and($orders[0]->platform_order_id)->toBe('wc_order_key760')
        ->and($orders[0]->transactions()->first()->historic_asset_id)->toBe($portfolio->item->currentHistoricProduct->id)
        ->and((int) $orders[0]->transactions()->first()->quantity_ordered)->toBe(2);
});

test('an error reply from the orders endpoint imports nothing and does not blow up', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '93');

    wooFake(['GET orders' => wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401)]);
    FetchWooUserOrders::run($wooCommerceUser);

    wooFake(['GET orders' => Http::response('<!DOCTYPE html><html><head><title>503</title></head><body></body></html>', 503)]);
    FetchWooUserOrders::run($wooCommerceUser);

    expect($wooCommerceUser->customerSalesChannel->orders()->count())->toBe(0);
});

test('a retry by the numeric order id recognises an order already imported under its order key', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '93');

    wooFake(['GET orders' => Http::response([wooOrder(760, [wooLineItem(1, 93)])])]);
    FetchWooUserOrders::run($wooCommerceUser);

    $result = RetryOrderImport::run($channel, '760', true);

    expect($result['status'])->toBe(OrderImportRetryStatusEnum::ALREADY_IMPORTED)
        ->and($channel->orders()->count())->toBe(1)
        ->and(wooSent('GET', 'orders/760'))->toHaveCount(0);
});

test('dispatching a woo order completes it on the store with the tracking and a customer note, private when the channel asks', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '93');

    wooFake(['GET orders' => Http::response([wooOrder(770, [wooLineItem(1, 93)])])]);
    FetchWooUserOrders::run($wooCommerceUser);

    $order        = $channel->orders()->first();
    $deliveryNote = StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN-WOO-770',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+441140000000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => createWarehouse()->id,
    ]);

    $shipment = Shipment::create([
        'organisation_id'    => $order->organisation_id,
        'group_id'           => $order->group_id,
        'shop_id'            => $order->shop_id,
        'tracking'           => 'TRK123',
        'trade_as'           => 'Royal Mail',
        'combined_label_url' => 'https://labels.example.test/TRK123.pdf',
        'tracking_urls'      => ['https://track.example.test/TRK123'],
    ]);
    $deliveryNote->shipments()->attach($shipment, ['model_type' => $deliveryNote->getMorphClass()]);

    wooFake([
        'PUT orders/770'        => Http::response(array_merge(wooOrder(770, []), ['status' => 'completed'])),
        'POST orders/770/notes' => Http::response(['id' => 281, 'note' => 'x', 'customer_note' => true], 201),
    ]);

    FulfillOrderToWooCommerce::run($order->refresh());

    $update = wooSent('PUT', 'orders/770')->first()->data();
    expect($update['status'])->toBe('completed')
        ->and($update['meta_data'][0]['key'])->toBe('_wc_shipment_tracking_items')
        ->and($update['meta_data'][0]['value'][0]['tracking_number'])->toBe('TRK123')
        ->and($update['meta_data'][0]['value'][0]['tracking_provider'])->toBe('Royal Mail')
        ->and($update['meta_data'][0]['value'][0]['custom_tracking_link'])->toBe('https://track.example.test/TRK123');

    $note = wooSent('POST', 'orders/770/notes')->first()->data();
    expect($note['customer_note'])->toBeTrue()
        ->and($note['note'])->toContain('TRK123')
        ->and($note['note'])->toContain('https://track.example.test/TRK123')
        ->and($note['note'])->not->toContain('labels.example.test');

    $channel->update(['settings' => ['woocommerce' => ['stock_management_off' => true]]]);
    UpdateCustomerSalesChannel::make()->action($channel, ['private_tracking_notes' => true]);
    expect(Arr::get($channel->refresh()->settings, 'woocommerce'))->toBe(['stock_management_off' => true, 'private_tracking_notes' => true]);

    wooFake([
        'PUT orders/770'        => Http::response(array_merge(wooOrder(770, []), ['status' => 'completed'])),
        'POST orders/770/notes' => Http::response(['id' => 282, 'note' => 'x', 'customer_note' => false], 201),
    ]);
    FulfillOrderToWooCommerce::run($order->refresh());
    expect(wooSent('POST', 'orders/770/notes')->first()->data()['customer_note'])->toBeFalse()
        ->and(wooSent('PUT', 'orders/770')->first()->data()['status'])->toBe('completed');

    $order->update(['is_bypass_platform_update' => true]);
    wooFake();
    FulfillOrderToWooCommerce::run($order->refresh());
    expect(wooSent('PUT', 'orders/770'))->toHaveCount(0);
});

test('uploading a portfolio creates a simple product shaped for the store and saves what came back', function () {
    $customer        = wooCustomer($this->shop);
    $wooCommerceUser = wooConnect($customer);
    $wooCommerceUser->update(['settings' => ['weight_option' => 'kg']]);
    $channel = $wooCommerceUser->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 10, 'stock_threshold' => 2]);

    $this->product->update(['available_quantity' => 64, 'gross_weight' => 1500, 'marketing_ingredients' => null, 'marketing_dimensions' => ['type' => 'rectangular', 'units' => 'mm', 'l' => 0.12, 'w' => 0.08, 'h' => 0.05]]);
    expect($this->product->refresh()->isSellableThroughSalesChannels())->toBeTrue();

    $portfolio = wooPortfolio($channel, $this->product, null, 'aw-upload-1');
    $portfolio->update(['customer_product_name' => 'Customer facing name', 'customer_price' => 12.5]);

    wooFake([
        'POST products'    => Http::response(wooProduct(794, ['sku' => 'aw-upload-1']), 201),
        'GET products/794' => Http::response(wooProduct(794, ['sku' => 'aw-upload-1'])),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);
    $portfolio->refresh();

    $body = wooSent('POST', 'products')->first()->data();
    expect($body['type'])->toBe('simple')
        ->and($body['name'])->toBe('Customer facing name')
        ->and($body['sku'])->toBe('aw-upload-1')
        ->and($body['regular_price'])->toBe('12.5')
        ->and($body['manage_stock'])->toBeTrue()
        ->and($body['stock_quantity'])->toBe(10)
        ->and($body['stock_status'])->toBe('instock')
        ->and($body['weight'])->toBe('1.5')
        ->and($body['dimensions'])->toBe(['width' => '8', 'height' => '5', 'length' => '12'])
        ->and(collect($body['attributes'])->pluck('name'))->not->toContain('Ingredients');

    expect($portfolio->platform_product_id)->toBe('794')
        ->and($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->exist_in_platform)->toBeTrue()
        ->and($portfolio->errors_response)->toBeNull()
        ->and(Arr::get($portfolio->data, 'woo_product.id'))->toBe(794)
        ->and(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->latest('id')->first()->status)->toBe(PlatformPortfolioLogsStatusEnum::OK);
});

test('an upload the store refuses leaves the error on the portfolio and an empty match list in the table shape', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-refused');

    wooFake([
        'POST products' => wooError('woocommerce_rest_cannot_create', 'Sorry, you are not allowed to create resources.', 401),
        'GET products'  => Http::response([]),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);
    $portfolio->refresh();

    expect($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->errors_response['message'])->toBe('Sorry, you are not allowed to create resources.')
        ->and($portfolio->platform_possible_matches)->toEqual(['number_matches' => 0, 'matches_labels' => [], 'raw_data' => []])
        ->and(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->latest('id')->first()->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL);
});

test('an upload the store gateway times out on is saved as a timeout and picked up by the timed out retry', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $channel->update(['can_connect_to_platform' => true]);
    $portfolio = wooPortfolio($channel, $this->product, null, 'aw-gateway-timeout');

    wooFake([
        'POST products' => Http::response("<html>\r\n<head><title>504 Gateway Time-out</title></head>\r\n<body>\r\n<center><h1>504 Gateway Time-out</h1></center>\r\n<hr><center>nginx</center>\r\n</body>\r\n</html>\r\n", 504, ['Content-Type' => 'text/html']),
        'GET products'  => Http::response([]),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);
    $portfolio->refresh();

    expect($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->errors_response['message'])->toContain('timed out')
        ->and(RetryTimedOutWooUploads::run($channel)->pluck('id')->all())->toContain($portfolio->id)
        ->and(PlatformResponseFormatter::make()->message(['<!DOCTYPE html><html><head><title>Maintenance</title></head><body>Back soon</body></html>']))->toContain('web page');
});

test('an upload to a store that refuses our server records why on the portfolio and in the logs, and is not retried as a timeout', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $channel->update(['can_connect_to_platform' => true]);
    $portfolio = wooPortfolio($channel, $this->product, null, 'aw-refused-connection');

    Http::swap(new Factory(app(Dispatcher::class)));
    Http::fake(['*' => Http::failedConnection("cURL error 7: Failed to connect to shop.example.test port 443 after 98 ms: Couldn't connect to server")]);
    Http::preventStrayRequests();

    $logsBefore = PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->count();

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);
    $portfolio->refresh();
    $log = PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->latest('id')->first();

    expect($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->errors_response['message'])->toContain('blocking our servers')
        ->and(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->count())->toBe($logsBefore + 1)
        ->and($log->type)->toBe(PlatformPortfolioLogsTypeEnum::UPLOAD)
        ->and($log->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL)
        ->and(RetryTimedOutWooUploads::run($channel)->pluck('id')->all())->not->toContain($portfolio->id);
});

test('an upload that collides with a listed sku adopts the listed product', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'dup-sku');

    wooFake([
        'POST products'    => Http::response(['code' => 'product_invalid_sku', 'message' => 'Invalid or duplicated SKU.', 'data' => ['status' => 400, 'resource_id' => 555, 'unique_sku' => 'dup-sku-1']], 400),
        'GET products'     => fn (Request $request) => Http::response(wooQuery($request)['sku'] === 'dup-sku' ? [wooProduct(555, ['sku' => 'dup-sku'])] : []),
        'GET products/555' => Http::response(wooProduct(555, ['sku' => 'dup-sku'])),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);
    $portfolio->refresh();

    expect($portfolio->platform_product_id)->toBe('555')
        ->and($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->errors_response)->toBeNull();
});

test('a sku collision whose lookup returns another product keeps the store error instead of adopting it', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'ghost-sku');

    wooFake([
        'POST products' => Http::response(['code' => 'product_invalid_sku', 'message' => 'Invalid or duplicated SKU.', 'data' => ['status' => 400]], 400),
        'GET products'  => Http::response([wooProduct(36849, ['sku' => 'teak-board', 'description' => 'Crafted from Java teak'])]),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);
    $portfolio->refresh();

    expect($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->errors_response['message'])->toBe('Invalid or duplicated SKU.');
});

test('a listing the store no longer has is reported missing and the sku match is offered in the table shape', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794', 'gone-sku');

    wooFake([
        'GET products/794' => wooError('woocommerce_rest_product_invalid_id', 'Invalid ID.', 404),
        'GET products'     => fn (Request $request) => Http::response(wooQuery($request)['sku'] === 'gone-sku' ? [wooProduct(800, ['sku' => 'gone-sku', 'name' => 'Relisted'])] : []),
    ]);

    $portfolio = CheckWooPortfolio::run($portfolio)->refresh();

    expect($portfolio->exist_in_platform)->toBeFalse()
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->number_platform_possible_matches)->toBe(1)
        ->and($portfolio->platform_possible_matches['number_matches'])->toBe(1)
        ->and($portfolio->platform_possible_matches['matches_labels'])->toBe(['Relisted'])
        ->and($portfolio->platform_possible_matches['raw_data'][0]['id'])->toBe(800)
        ->and($portfolio->platform_possible_matches['raw_data'][0]['name'])->toBe('Relisted')
        ->and($portfolio->platform_possible_matches['raw_data'][0]['images'][0]['src'])->toBe(WOO_STORE_URL.'/wp-content/uploads/800.jpg')
        ->and(Arr::get($portfolio->data, 'woo_product'))->toBeNull();
});

test('the stock push sends a binned listing to the check, which marks it missing', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794', 'binned-sku');

    wooFake([
        'POST products/batch' => Http::response(['update' => [wooProduct(794, ['status' => 'trash'])]]),
        'GET products/794'    => Http::response(wooProduct(794, ['status' => 'trash'])),
        'GET products'        => Http::response([]),
    ]);

    UpdateWooCustomerSalesChannelPortfolio::run($wooCommerceUser->customerSalesChannel, true);

    expect($portfolio->refresh()->platform_status)->toBeFalse()
        ->and($portfolio->stock_last_updated_at)->toBeNull()
        ->and(PlatformPortfolioLogsResource::make(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->where('type', PlatformPortfolioLogsTypeEnum::UPDATE_STOCK)->sole())->toArray(request())['response_code'])->toBe('product_in_bin');
});

test('a listing the store has in the bin is reported missing', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794', 'binned-sku');

    wooFake([
        'GET products/794' => Http::response(wooProduct(794, ['status' => 'trash'])),
        'GET products'     => Http::response([]),
    ]);

    $portfolio = CheckWooPortfolio::run($portfolio)->refresh();

    expect($portfolio->exist_in_platform)->toBeFalse()
        ->and($portfolio->platform_status)->toBeFalse();
});

test('an error while searching the catalogue offers no matches instead of the error body', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'err-sku');

    wooFake(['GET products' => Http::response('Service Unavailable', 503)]);

    $portfolio = CheckWooPortfolio::run($portfolio)->refresh();

    expect($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->platform_possible_matches)->toEqual(['number_matches' => 0, 'matches_labels' => [], 'raw_data' => []]);
});

test('bulk matching links portfolios to listed products by sku and pushes their stock', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 5]);
    $this->product->update(['available_quantity' => 64]);

    $matched = wooPortfolio($channel, $this->product, null, 'Listed-Sku');
    $ignored = wooPortfolio($channel, wooSecondProduct($this->shop, $this->product), null, 'unlisted-sku');

    wooFake([
        'GET products'     => fn (Request $request) => Http::response(Arr::has(wooQuery($request), 'page')
            ? [wooProduct(801, ['sku' => 'listed-sku']), wooProduct(802, ['sku' => 'other'])]
            : []),
        'GET products/801' => Http::response(wooProduct(801, ['sku' => 'listed-sku'])),
        'PUT products/801' => Http::response(wooProduct(801, ['stock_quantity' => 5])),
    ]);

    $result = MatchBulkNewProductToCurrentWooCommerce::make()->handle($channel, []);

    expect($result)->toBe(['matched' => 1, 'ignored' => 1])
        ->and($matched->refresh()->platform_product_id)->toBe('801')
        ->and($matched->platform_status)->toBeTrue()
        ->and($ignored->refresh()->platform_product_id)->toBeNull();

    $push = wooSent('PUT', 'products/801')->first()->data();
    expect($push['manage_stock'])->toBeTrue()
        ->and($push['stock_quantity'])->toBe(5)
        ->and($push['stock_status'])->toBe('instock');
});

test('listed skus stop at an error page and page through a full catalogue', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake(['GET products' => wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401)]);
    expect(GetWooListedSkus::run($wooCommerceUser))->toBe([]);

    wooFake([
        'GET products' => fn (Request $request) => Http::response(match ((int) wooQuery($request)['page']) {
            1 => array_map(fn ($i) => wooProduct($i, ['sku' => 'p'.$i]), range(1, 100)),
            2 => [wooProduct(101, ['sku' => 'P101']), wooProduct(102, ['sku' => ''])],
        }),
    ]);

    $listed = GetWooListedSkus::run($wooCommerceUser);
    expect($listed)->toHaveCount(101)
        ->and($listed['p101'])->toBe('101')
        ->and(wooSent('GET', 'products'))->toHaveCount(2);
});

test('the product picker returns published products as id, name, code and images and filters by query', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake([
        'GET products' => fn (Request $request) => Http::response(wooQuery($request)['status'] === 'publish'
            ? [wooProduct(1, ['name' => 'Lavender Candle', 'sku' => 'LAV-1']), wooProduct(2, ['name' => 'Rose Soap', 'sku' => 'ROS-2'])]
            : []),
    ]);

    $picked = GetProductForWooCommerce::run($wooCommerceUser, 'rose');

    expect($picked)->toHaveCount(1)
        ->and($picked[0]['id'])->toBe(2)
        ->and($picked[0]['name'])->toBe('Rose Soap')
        ->and($picked[0]['code'])->toBe('ROS-2')
        ->and($picked[0]['images'][0]['src'])->toBe(WOO_STORE_URL.'/wp-content/uploads/2.jpg')
        ->and(GetProductForWooCommerce::run($wooCommerceUser, 'LAV'))->toHaveCount(1);
});

test('the product picker lists a catalogue past 2,000 products and does not keep an error page as the catalogue', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake(['GET products' => wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401)]);
    expect(GetProductForWooCommerce::run($wooCommerceUser, 'SKU-2020'))->toBe([])
        ->and(Cache::get(WarmWooListedProducts::cacheKey($wooCommerceUser)))->toBeNull();

    wooFake([
        'GET products' => fn (Request $request) => Http::response(blank(wooQuery($request)['search'] ?? null) && blank(wooQuery($request)['sku'] ?? null) && blank(wooQuery($request)['search_sku'] ?? null)
            ? ((int) wooQuery($request)['page'] <= 21 ? array_map(fn ($i) => wooProduct($i), range(((int) wooQuery($request)['page'] - 1) * 100 + 1, ((int) wooQuery($request)['page'] - 1) * 100 + ((int) wooQuery($request)['page'] < 21 ? 100 : 30))) : [])
            : []),
    ]);

    $picked = GetProductForWooCommerce::run($wooCommerceUser, 'SKU-2020');

    expect(Arr::pluck($picked, 'id'))->toBe([2020])
        ->and(Cache::get(WarmWooListedProducts::cacheKey($wooCommerceUser))['products'])->toHaveCount(2030)
        ->and(GetProductForWooCommerce::run($wooCommerceUser, '', 2000))->toHaveCount(30);
});

test('the product picker answers from the store while the catalogue is still being read, and serves a stale catalogue while it is read again', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake([
        'GET products' => fn (Request $request) => Http::response(match (true) {
            (wooQuery($request)['sku'] ?? null) === 'EO-42'        => [wooProduct(42, ['name' => 'Eucalyptus Oil', 'sku' => 'EO-42'])],
            (wooQuery($request)['search_sku'] ?? null) === 'EO-42' => [wooProduct(42, ['name' => 'Eucalyptus Oil', 'sku' => 'EO-42']), wooProduct(43, ['sku' => 'EO-420']), wooProduct(44, ['sku' => 'IGNORED-BY-OLD-WOO'])],
            filled(wooQuery($request)['search'] ?? null)           => [wooProduct(7, ['name' => 'Unrelated', 'sku' => 'UN-7'])],
            default                                                => [wooProduct(1, ['sku' => 'FIRST-1'])],
        }),
    ]);

    Queue::fake();

    expect(Arr::pluck(GetProductForWooCommerce::run($wooCommerceUser, 'EO-42'), 'id'))->toBe([42, 43])
        ->and(Arr::pluck(GetProductForWooCommerce::run($wooCommerceUser), 'id'))->toBe([1])
        ->and(GetProductForWooCommerce::run($wooCommerceUser, '', 50))->toBe([])
        ->and(Cache::get(WarmWooListedProducts::cacheKey($wooCommerceUser)))->toBeNull();
    WarmWooListedProducts::assertPushed(fn ($job, array $arguments) => $arguments[0]->id === $wooCommerceUser->id);

    $pickerRoute = route('grp.json.dropshipping.customer_sales_channel.woo_products', ['customerSalesChannel' => $wooCommerceUser->customerSalesChannel->id, 'query' => 'EO-42']);
    $this->getJson($pickerRoute)->assertOk()->assertHeader('X-Catalogue-Loading', '1')->assertJsonCount(2);

    Cache::put(WarmWooListedProducts::cacheKey($wooCommerceUser), [
        'read_at'  => now()->subSeconds(WarmWooListedProducts::FRESH_FOR_SECONDS + 1)->getTimestamp(),
        'products' => [['id' => 5, 'name' => 'Cached Candle', 'code' => 'CC-5']],
    ], 600);
    $sentBefore = count(wooSent('GET', 'products'));

    $this->getJson($pickerRoute)->assertOk()->assertHeader('X-Catalogue-Loading', '0');
    expect(Arr::pluck(GetProductForWooCommerce::run($wooCommerceUser, 'candle'), 'id'))->toBe([5])
        ->and(wooSent('GET', 'products'))->toHaveCount($sentBefore);
});

test('editing a portfolio pushes its name, price and description to the listed product', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794');
    $portfolio->update(['customer_product_name' => 'Renamed', 'customer_price' => 9.99, 'customer_description' => 'New text']);

    wooFake(['PUT products/794' => Http::response(wooProduct(794, ['name' => 'Renamed']))]);

    UpdateWooProduct::run($portfolio->refresh());

    $body = wooSent('PUT', 'products/794')->first()->data();
    expect($body)->toBe(['regular_price' => '9.99', 'name' => 'Renamed', 'description' => 'New text<br><br>', 'short_description' => 'New text<br><br>'])
        ->and(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->sole()->type)->toBe(PlatformPortfolioLogsTypeEnum::UPDATE_PRODUCT);
});

test('a store selling in another currency gets the price converted, on upload and on edit', function () {
    $shopCurrency  = $this->shop->currency->code;
    $storeCurrency = $shopCurrency === 'PLN' ? 'CZK' : 'PLN';
    Cache::put('current-currency-exchange:'.$shopCurrency.'-'.$storeCurrency, 4.25, 600);

    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['weight_option' => 'kg']]);
    $portfolio = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-currency-1');
    $portfolio->update(['customer_price' => 10]);

    wooFake([
        'GET settings/general/woocommerce_currency' => Http::response(['id' => 'woocommerce_currency', 'value' => $storeCurrency]),
        'POST products'                             => Http::response(wooProduct(796, ['sku' => 'aw-currency-1']), 201),
        'GET products/796'                          => Http::response(wooProduct(796, ['sku' => 'aw-currency-1'])),
        'PUT products/796'                          => Http::response(wooProduct(796)),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);

    expect(wooSent('POST', 'products')->first()->data()['regular_price'])->toBe('42.50')
        ->and($wooCommerceUser->refresh()->settings['currency'])->toBe($storeCurrency);

    UpdateWooProduct::run($portfolio->refresh(), ['regular_price']);

    expect(wooSent('PUT', 'products/796')->first()->data())->toBe(['regular_price' => '42.50'])
        ->and(wooSent('GET', 'settings/general/woocommerce_currency'))->toHaveCount(1);
});

test('an upload to a store selling in a currency we do not know is refused, not sent at the wrong price', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['weight_option' => 'kg', 'currency' => 'XQQ']]);
    $portfolio = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-currency-2');

    wooFake();

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);

    expect(wooSent('POST', 'products'))->toHaveCount(0)
        ->and($portfolio->refresh()->platform_product_id)->toBeNull()
        ->and(json_encode($portfolio->errors_response))->toContain('XQQ');
});

test('saving a product on "Do not follow" keeps the price the merchant set in WooCommerce', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '797', 'aw-not-follow');
    $portfolio->update(['customer_product_name' => 'Old name', 'customer_price' => 17.06, 'customer_description' => 'Same text']);

    wooFake(['PUT products/797' => Http::response(wooProduct(797))]);

    UpdateAndUploadRetinaPortfolioToCurrentChannel::make()->handle($portfolio->refresh(), [
        'pricing_type'          => 'not_follow',
        'customer_product_name' => 'Old name',
        'customer_description'  => 'Same text',
    ]);

    expect(wooSent('PUT', 'products/797'))->toHaveCount(0)
        ->and($portfolio->refresh()->settings['pricing']['type'])->toBe('not_follow');

    UpdateAndUploadRetinaPortfolioToCurrentChannel::make()->handle($portfolio, [
        'pricing_type'          => 'not_follow',
        'customer_product_name' => 'New name',
        'customer_description'  => 'Same text',
    ]);
    UpdateWooProduct::run($portfolio->refresh());

    expect(wooSent('PUT', 'products/797')->first()->data())->toBe(['name' => 'New name'])
        ->and(wooSent('PUT', 'products/797')->last()->data())->not->toHaveKey('regular_price');
});

test('re-translate sends the translated name and description with its document links and short description, never the price', function () {
    Queue::fake();
    $language   = Language::where('code', $this->shop->language->code === 'de' ? 'fr' : 'de')->firstOrFail();
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);

    $product = wooSecondProduct($this->shop, $this->product);
    $product->setTranslation('name_i8n', $language->code, 'Übersetzter Name')
        ->setTranslation('description_i8n', $language->code, '<p>Übersetzte Beschreibung</p>')
        ->save();
    $sds = createAttachedMedia('Product', $product->id, 'sds');

    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $portfolio       = wooPortfolio($channel, $product, '795', 'aw-retranslate');
    $portfolio->update(['customer_price' => 7.5]);
    $channel->update(['language_id' => $language->id]);

    wooFake(['PUT products/795' => Http::response(wooProduct(795))]);

    $result = RetranslateRetinaPortfolios::make()->handle($channel->refresh(), [$portfolio->id]);
    $body   = wooSent('PUT', 'products/795')->first()->data();

    expect($result)->toBe(['in_store' => 1, 'only_my_products' => 0, 'refused' => []])
        ->and($body)->toHaveKeys(['name', 'description', 'short_description'])
        ->and($body)->not->toHaveKey('regular_price')
        ->and($body['name'])->toBe('Übersetzter Name')
        ->and($body['description'])->toStartWith('<p>Übersetzte Beschreibung</p><br><br>')
        ->and($body['description'])->toContain('<strong>SDS</strong>: <a href="https://')
        ->and($body['description'])->toContain('/attachment/'.$sds->ulid.'/download">SDS</a>')
        ->and($body['short_description'])->toBe($body['description']);

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
});

test('the add products list shows and finds names in the channel language, English where there is no translation', function () {
    $language   = Language::where('code', $this->shop->language->code === 'de' ? 'fr' : 'de')->firstOrFail();
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);

    $product = wooSecondProduct($this->shop, $this->product);
    $product->setTranslation('name_i8n', $language->code, 'Zauberlampe Übersetzt')->save();
    $this->product->update(['name_i8n' => null]);

    $channel = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    request()->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', 'filtered-products', []))->name('retina.dropshipping.customer_sales_channels.filtered_products.index'));
    $names   = fn () => GetProductsForPortfolioSelect::make()->handle($channel->refresh())->getCollection()->pluck('name', 'id');

    expect($names()->get($product->id))->toBe($product->name);

    $channel->update(['language_id' => $language->id]);
    expect($names()->get($product->id))->toBe('Zauberlampe Übersetzt')
        ->and($names()->get($this->product->id))->toBe($this->product->name);

    request()->merge(['filter' => ['global' => 'Zauberlampe', 'type' => 'all']]);
    expect($names()->keys()->all())->toBe([$product->id]);
    request()->merge(['filter' => []]);

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
});

test('the product deleted webhook drops the portfolio only once the store confirms the product is gone', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794');
    $route           = route('webhooks.woo.products.delete', ['wooCommerceUser' => $wooCommerceUser->id]);

    wooFake(['GET products/794' => Http::response(wooProduct(794))]);
    postJson($route, ['id' => 794])->assertSuccessful();
    expect($portfolio->fresh())->not->toBeNull();

    wooFake(['GET products/794' => wooError('woocommerce_rest_product_invalid_id', 'Invalid ID.', 404)]);
    postJson($route, ['id' => 794])->assertSuccessful();
    expect($portfolio->fresh())->toBeNull()
        ->and(wooSent('DELETE', 'products/794'))->toHaveCount(0);
});

test('removing a portfolio deletes the product on the store', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794');

    wooFake(['DELETE products/794' => Http::response(wooProduct(794, ['status' => 'trash']))]);

    DeletePortfolio::run($portfolio);

    expect($portfolio->fresh())->toBeNull()
        ->and(wooSent('DELETE', 'products/794')->first()->data()['force'])->toBeTrue();
});

test('the stock push batches the channel portfolios and records each product result', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $channel->update(['stock_threshold' => 2, 'max_quantity_advertise' => 20, 'ban_stock_update_util' => now()->subMinute()]);

    $this->product->update(['available_quantity' => 64]);
    $second = wooSecondProduct($this->shop, $this->product);
    $second->update(['available_quantity' => 1]);

    $live = wooPortfolio($channel, $this->product, '794', 'live-sku');
    $dead = wooPortfolio($channel, $second, '795', 'dead-sku');
    $off  = wooPortfolio($channel, wooSecondProduct($this->shop, $this->product), '796', 'off-sku');
    $off->update(['platform_status' => false]);

    wooFake([
        'POST products/batch' => Http::response([
            'create' => [],
            'update' => [
                wooProduct(794, ['stock_quantity' => 20]),
                ['id' => 795, 'error' => ['code' => 'woocommerce_rest_product_invalid_id', 'message' => 'Invalid ID.', 'data' => ['status' => 404]]],
            ],
            'delete' => [],
        ]),
        'GET products/795' => wooError('woocommerce_rest_product_invalid_id', 'Invalid ID.', 404),
        'GET products'     => Http::response([]),
    ]);

    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);

    $batch = wooSent('POST', 'products/batch')->first()->data();
    expect($batch['update'])->toBe([
        ['id' => '794', 'manage_stock' => true, 'stock_quantity' => 20],
        ['id' => '795', 'manage_stock' => true, 'stock_quantity' => 0],
    ]);

    expect((int) $live->refresh()->last_stock_value)->toBe(20)
        ->and($live->stock_last_updated_at)->not->toBeNull()
        ->and($dead->refresh()->stock_last_fail_updated_at)->not->toBeNull()
        ->and($dead->last_stock_value)->toBeNull()
        ->and($dead->platform_status)->toBeFalse()
        ->and($dead->exist_in_platform)->toBeFalse()
        ->and($live->platform_status)->toBeTrue()
        ->and($channel->refresh()->ban_stock_update_util)->toBeNull();

    $liveLog = PlatformPortfolioLogs::where('portfolio_id', $live->id)->sole();
    $deadLog = PlatformPortfolioLogs::where('portfolio_id', $dead->id)->sole();
    expect($liveLog->type)->toBe(PlatformPortfolioLogsTypeEnum::UPDATE_STOCK)
        ->and($liveLog->status)->toBe(PlatformPortfolioLogsStatusEnum::OK)
        ->and($liveLog->last_stock_value)->toBe(20)
        ->and($liveLog->platform_type)->toBe('woocommerce')
        ->and($liveLog->customer_sales_channel_id)->toBe($channel->id)
        ->and($deadLog->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL)
        ->and($deadLog->last_stock_value)->toBeNull()
        ->and(PlatformPortfolioLogsResource::make($deadLog)->toArray(request()))->toMatchArray(['response' => 'Invalid ID.', 'response_code' => 'woocommerce_rest_product_invalid_id'])
        ->and(PlatformPortfolioLogs::where('portfolio_id', $off->id)->exists())->toBeFalse();
});

test('a store with stock management switched off fails the push and is flagged on the channel until it applies our stock', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $this->product->update(['available_quantity' => 11]);
    $portfolio = wooPortfolio($channel, $this->product, '794', 'ignored-sku');

    wooFake(['POST products/batch' => Http::response(['update' => [wooProduct(794, ['manage_stock' => false, 'stock_quantity' => 35])]])]);
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);

    expect($portfolio->refresh()->stock_last_updated_at)->toBeNull()
        ->and($portfolio->stock_last_fail_updated_at)->not->toBeNull()
        ->and($portfolio->last_stock_value)->toBeNull()
        ->and(Arr::get($channel->refresh()->settings, 'woocommerce.stock_management_off'))->toBeTrue()
        ->and(RetinaCustomerSalesChannelResource::make($channel)->toArray(request())['stock_management_off'])->toBeTrue()
        ->and(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->sole()->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL)
        ->and(PlatformPortfolioLogsResource::make(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->sole())->toArray(request()))->toMatchArray([
            'response'      => 'Stock management is switched off for this product in your store',
            'response_code' => 'stock_management_off',
            'response_hint' => 'Your store keeps its own quantity for this product because stock management is switched off for it. Switch on Manage stock for the product in WooCommerce and the next sync will set its stock.',
        ]);

    $customer = $channel->customer;
    $channel->update(['platform_status' => true]);
    $staffRows = $this->withoutVite()
        ->get(route('grp.org.shops.show.crm.customers.show.customer_sales_channels.index', [$customer->organisation->slug, $customer->shop->slug, $customer->slug]))
        ->assertOk()
        ->inertiaProps('data.data');
    expect(collect($staffRows)->firstWhere('id', $channel->id)['stock_management_off'])->toBeTrue();

    wooFakeForPing();
    CheckWooChannel::run($wooCommerceUser->refresh());
    expect(Arr::get($channel->refresh()->settings, 'woocommerce.stock_management_off'))->toBeTrue();

    wooFake(['POST products/batch' => Http::response(['update' => [wooProduct(794, ['stock_quantity' => 11])]])]);
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);

    expect($portfolio->refresh()->stock_last_updated_at)->not->toBeNull()
        ->and((int) $portfolio->last_stock_value)->toBe(11)
        ->and(Arr::get($channel->refresh()->settings, 'woocommerce.stock_management_off'))->toBeFalse();

    $staffRows = $this->withoutVite()
        ->get(route('grp.org.shops.show.crm.customers.show.customer_sales_channels.index', [$customer->organisation->slug, $customer->shop->slug, $customer->slug]))
        ->inertiaProps('data.data');
    expect(collect($staffRows)->firstWhere('id', $channel->id)['stock_management_off'])->toBeFalse();
});

test('a rejected batch bans the channel briefly unless the store says the request itself was wrong', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $this->product->update(['available_quantity' => 3]);
    $portfolio = wooPortfolio($channel, $this->product, '794');

    wooFake(['POST products/batch' => Http::response('<!DOCTYPE html><html><head><title>502</title></head></html>', 502)]);
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);
    expect($channel->refresh()->ban_stock_update_util)->not->toBeNull();

    $channel->update(['ban_stock_update_util' => null]);
    wooFake(['POST products/batch' => wooError('rest_invalid_param', 'Invalid parameter(s): update', 400)]);
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);
    expect($channel->refresh()->ban_stock_update_util)->toBeNull();

    $logs = PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('status')->all())->toBe([PlatformPortfolioLogsStatusEnum::FAIL, PlatformPortfolioLogsStatusEnum::FAIL])
        ->and(PlatformPortfolioLogsResource::make($logs[0])->toArray(request())['response'])->toContain('web page instead of data')
        ->and(PlatformPortfolioLogsResource::make($logs[1])->toArray(request()))->toMatchArray(['response' => 'Invalid parameter(s): update', 'response_code' => 'rest_invalid_param'])
        ->and($portfolio->refresh()->stock_last_fail_updated_at)->toBeNull();

    wooFake(wooDown(wooError('woocommerce_rest_authentication_error', 'Consumer key is invalid.', 401)));
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);
    expect($channel->refresh()->ban_stock_update_util)->not->toBeNull()
        ->and(wooSent('POST', 'products/batch'))->toHaveCount(0);
});

test('a stock push is logged only for the portfolios it sent, and a reply the log cannot store does not fail it', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $this->product->update(['available_quantity' => 7]);
    $sent    = wooPortfolio($channel, $this->product, '794', 'shared-sku');
    $notSent = wooPortfolio($channel, wooSecondProduct($this->shop, $this->product), '794', 'shared-sku-2');
    $notSent->update(['platform_status' => false]);

    wooFake(['POST products/batch' => Http::response(['update' => [wooProduct(794, ['stock_quantity' => 7])]])]);
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);

    expect(PlatformPortfolioLogs::where('portfolio_id', $sent->id)->sole()->last_stock_value)->toBe(7)
        ->and(PlatformPortfolioLogs::where('portfolio_id', $notSent->id)->exists())->toBeFalse();

    wooFake(['POST products/batch' => Http::response("Acc\xe8s refus\xe9\0", 403)]);
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);
    expect(PlatformPortfolioLogs::where('portfolio_id', $sent->id)->latest('id')->first()->response)->toBe('Acc?s refus?');

    wooFake(['POST products/batch' => Http::response('', 502)]);
    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);
    expect(PlatformPortfolioLogs::where('portfolio_id', $sent->id)->latest('id')->first()->response)->toBe('Your store did not give a usable answer');
});

test('the inventory scheduler skips banned, closed and manual-stock channels', function () {
    Queue::fake();
    $open   = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $banned = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $manual = wooConnect(wooCustomer($this->shop))->customerSalesChannel;

    $open->update(['platform_status' => true, 'stock_update' => true]);
    $banned->update(['platform_status' => true, 'stock_update' => true, 'ban_stock_update_util' => now()->addMinute()]);
    $manual->update(['platform_status' => true, 'stock_update' => false]);

    UpdateInventoryInWooPortfolio::run();

    UpdateWooCustomerSalesChannelPortfolio::assertPushed(fn ($job, array $arguments) => $arguments[0]->id === $open->id);
    UpdateWooCustomerSalesChannelPortfolio::assertNotPushed(fn ($job, array $arguments) => in_array($arguments[0]->id, [$banned->id, $manual->id]));
});

test('timed out uploads are reported and, with dispatch, queued again only on open channels that connect', function () {
    Queue::fake();
    $live   = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $closed = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $live->update(['can_connect_to_platform' => true]);
    $closed->update(['can_connect_to_platform' => true, 'status' => 'closed']);

    $timedOut = wooPortfolio($live, $this->product, null, 'slow-1');
    $timedOut->update(['errors_response' => ['message' => 'WooCommerce API Connection Error: cURL error 28: Operation timed out']]);
    $refused = wooPortfolio($live, wooSecondProduct($this->shop, $this->product), null, 'refused-1');
    $refused->update(['errors_response' => ['message' => 'Sorry, you are not allowed to create resources.']]);
    $onClosed = wooPortfolio($closed, $this->product, null, 'slow-2');
    $onClosed->update(['errors_response' => ['message' => 'There has been a critical error on this website.']]);

    expect(RetryTimedOutWooUploads::run($live)->pluck('id')->all())->toBe([$timedOut->id])
        ->and(RetryTimedOutWooUploads::run($closed))->toBeEmpty();

    $this->artisan('woo:retry-timed-out-uploads', ['customerSalesChannel' => $live->id])->assertSuccessful();
    StoreNewProductToCurrentWooCommerce::assertNotPushed();

    $this->artisan('woo:retry-timed-out-uploads', ['customerSalesChannel' => $live->id, '--dispatch' => true])->assertSuccessful();
    StoreNewProductToCurrentWooCommerce::assertPushed(1);
    StoreNewProductToCurrentWooCommerce::assertPushed(fn ($job, array $arguments) => $arguments[1]->id === $timedOut->id);
});

test('the nightly retry only takes uploads tried in the last days and gives up after a few attempts', function () {
    Queue::fake();
    $timedOut   = ['message' => 'The store timed out before answering (gateway timeout), it may be busy or too slow. Try again in a few minutes.'];
    $portfolios = [];

    foreach (['recent' => [1, 1], 'old' => [1, 10], 'tried_often' => [3, 1]] as $name => [$attempts, $daysAgo]) {
        $channel = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
        $channel->update(['can_connect_to_platform' => true]);
        $portfolio = wooPortfolio($channel, $this->product, null, 'nightly-'.$name);
        $portfolio->update(['errors_response' => $timedOut]);

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            StorePlatformPortfolioLog::run($portfolio, ['type' => PlatformPortfolioLogsTypeEnum::UPLOAD, 'status' => PlatformPortfolioLogsStatusEnum::FAIL])
                ->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }
        StorePlatformPortfolioLog::run($portfolio, ['type' => PlatformPortfolioLogsTypeEnum::UPDATE_STOCK]);

        $portfolios[$name] = $portfolio;
    }

    expect(RetryTimedOutWooUploads::run(withinDays: 3, maxAttempts: 3)->pluck('id'))
        ->toContain($portfolios['recent']->id)
        ->not->toContain($portfolios['old']->id)
        ->not->toContain($portfolios['tried_often']->id)
        ->and(RetryTimedOutWooUploads::run()->pluck('id'))->toContain($portfolios['old']->id, $portfolios['tried_often']->id);

    $this->artisan('woo:retry-timed-out-uploads', ['--dispatch' => true, '--days' => 3, '--max-attempts' => 3])->assertSuccessful();

    StoreNewProductToCurrentWooCommerce::assertPushed(fn ($job, array $arguments) => $arguments[1]->id === $portfolios['recent']->id);
    StoreNewProductToCurrentWooCommerce::assertNotPushed(fn ($job, array $arguments) => in_array($arguments[1]->id, [$portfolios['old']->id, $portfolios['tried_often']->id], true));
});

test('an upload the nightly retry gave up on is linked when the store created it anyway, without another create', function () {
    $timedOut = ['message' => 'WooCommerce API Connection Error: cURL error 28: Operation timed out after 120002 milliseconds'];
    $channel  = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $channel->update(['can_connect_to_platform' => true]);

    $created = wooPortfolio($channel, $this->product, null, 'given-up-created');
    $missing = wooPortfolio($channel, wooSecondProduct($this->shop, $this->product), null, 'given-up-missing');

    foreach ([$created, $missing] as $portfolio) {
        $portfolio->update(['errors_response' => $timedOut]);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            StorePlatformPortfolioLog::run($portfolio, ['type' => PlatformPortfolioLogsTypeEnum::UPLOAD, 'status' => PlatformPortfolioLogsStatusEnum::FAIL]);
        }
    }

    wooFake([
        'GET products'      => fn (Request $request) => Http::response(wooQuery($request)['sku'] === 'given-up-created' ? [wooProduct(9301, ['sku' => 'given-up-created'])] : []),
        'GET products/9301' => Http::response(wooProduct(9301, ['sku' => 'given-up-created'])),
        'PUT products/9301' => Http::response(wooProduct(9301, ['sku' => 'given-up-created'])),
    ]);

    expect(RetryTimedOutWooUploads::run($channel, 3, 3))->toBeEmpty()
        ->and(RetryTimedOutWooUploads::make()->givenUp($channel, 3, 3)->pluck('id')->all())->toEqualCanonicalizing([$created->id, $missing->id]);

    $this->artisan('woo:retry-timed-out-uploads', ['customerSalesChannel' => $channel->id, '--dispatch' => true, '--days' => 3, '--max-attempts' => 3])->assertSuccessful();

    expect($created->refresh()->platform_product_id)->toBe('9301')
        ->and($created->platform_status)->toBeTrue()
        ->and($created->errors_response)->toBeNull()
        ->and($missing->refresh()->platform_product_id)->toBeNull()
        ->and($missing->errors_response['message'])->toContain('timed out')
        ->and(wooSent('POST', 'products'))->toBeEmpty()
        ->and(wooSent('PUT', 'products/9301'))->toHaveCount(1);
});

test('quantity to send follows the channel threshold and cap', function () {
    $channel = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $product = $this->product;

    $product->update(['available_quantity' => 5]);
    $channel->update(['stock_threshold' => 5, 'max_quantity_advertise' => 0]);
    expect(UpdateWooCustomerSalesChannelPortfolio::quantityToSend($product->refresh(), $channel->refresh()))->toBe(0);

    $product->update(['available_quantity' => 50]);
    $channel->update(['stock_threshold' => 5, 'max_quantity_advertise' => 10]);
    expect(UpdateWooCustomerSalesChannelPortfolio::quantityToSend($product->refresh(), $channel->refresh()))->toBe(10);

    $channel->update(['stock_threshold' => 0, 'max_quantity_advertise' => 0]);
    expect(UpdateWooCustomerSalesChannelPortfolio::quantityToSend($product->refresh(), $channel->refresh()))->toBe(50);
});

test('fetching store customers copes with a missing shipping phone and with an error reply', function () {
    $customer        = wooCustomer($this->shop);
    $wooCommerceUser = wooConnect($customer);
    $channel         = $wooCommerceUser->customerSalesChannel;

    $wooCustomer = [
        'id'         => 25,
        'email'      => 'jane@example.com',
        'first_name' => 'Jane',
        'last_name'  => 'Roe',
        'billing'    => ['first_name' => 'Jane', 'last_name' => 'Roe', 'company' => '', 'address_1' => '9 High St', 'address_2' => '', 'city' => 'Leeds', 'state' => '', 'postcode' => 'LS1 1AA', 'country' => 'GB', 'email' => 'jane@example.com', 'phone' => '0113 000 000'],
        'shipping'   => ['first_name' => 'Jane', 'last_name' => 'Roe', 'company' => '', 'address_1' => '9 High St', 'address_2' => '', 'city' => 'Leeds', 'state' => '', 'postcode' => 'LS1 1AA', 'country' => 'GB'],
    ];

    wooFake(['GET customers' => Http::response([$wooCustomer])]);
    GetRetinaCustomerClientFromWooCommerce::make()->handle($wooCommerceUser);

    expect($channel->clients()->count())->toBe(1)
        ->and($channel->clients()->first()->email)->toBe('jane@example.com')
        ->and($channel->clients()->first()->address->locality)->toBe('Leeds');

    wooFake(['GET customers' => wooError('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401)]);
    GetRetinaCustomerClientFromWooCommerce::make()->handle($wooCommerceUser);

    expect($channel->clients()->count())->toBe(1);
});

test('the reconnect repair merges closed channels of the same store into the live one and closes empty open duplicates', function () {
    $customer = wooCustomer($this->shop);

    $oldUser = wooConnect($customer, ['name' => 'trail-store', 'store_url' => 'https://Trail.Example.test/']);
    $old     = $oldUser->customerSalesChannel;
    $shared  = wooPortfolio($old, $this->product, '11', 'shared-sku');
    $only    = wooPortfolio($old, wooSecondProduct($this->shop, $this->product), '12', 'only-old-sku');
    $client  = StoreCustomerClient::make()->action($old, CustomerClient::factory()->definition());
    CloseCustomerSalesChannel::make()->handle($old);

    $keepUser = wooConnect($customer, ['name' => 'trail-store', 'store_url' => 'https://tmp-keep.example.test']);
    $keepUser->update(['store_url' => 'https://trail.example.test']);
    $keep = $keepUser->customerSalesChannel;
    wooPortfolio($keep, $this->product, '21', 'shared-sku-again');

    $emptyUser = wooConnect($customer, ['name' => 'trail-store', 'store_url' => 'https://tmp-empty.example.test']);
    $emptyUser->update(['store_url' => 'https://trail.example.test/']);
    $empty = $emptyUser->customerSalesChannel;

    $stranger = wooConnect(wooCustomer($this->shop), ['store_url' => 'https://trail.example.test']);

    expect(RepairWooChannelReconnects::channelsToKeep()->pluck('id')->all())->toBe([$keep->id]);

    wooFake(wooDown(wooError('woocommerce_rest_authentication_error', 'Consumer key is invalid.', 401)));
    expect(RepairWooChannelReconnects::run($keep, true)['closed_duplicates'])->toBe(0)
        ->and(RepairWooChannelReconnects::run($keep, true)['skipped'])->toBe(1);

    wooFake();
    $plan = RepairWooChannelReconnects::run($keep, true);
    expect($plan)->toBe(['portfolios' => 1, 'clients' => 1, 'orders' => 0, 'predecessors' => 1, 'closed_duplicates' => 1, 'skipped' => 0])
        ->and($only->fresh()->customer_sales_channel_id)->toBe($old->id)
        ->and($empty->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN);

    RepairWooChannelReconnects::run($keep);

    expect($only->fresh()->customer_sales_channel_id)->toBe($keep->id)
        ->and($only->fresh()->status)->toBeTrue()
        ->and($shared->fresh()->customer_sales_channel_id)->toBe($old->id)
        ->and($client->fresh()->customer_sales_channel_id)->toBe($keep->id)
        ->and($keep->fresh()->number_portfolios)->toBe(2)
        ->and($old->fresh()->number_portfolios)->toBe(0)
        ->and($empty->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($emptyUser->fresh()->trashed())->toBeTrue()
        ->and($stranger->customerSalesChannel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and(RepairWooChannelReconnects::run($keep, true)['predecessors'])->toBe(2);
});

test('a store error while checking a listed portfolio leaves it untouched instead of marking it missing', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794', 'flaky-sku');
    $portfolio->update(['exist_in_platform' => true]);

    wooFake(['GET products/794' => Http::response('<!DOCTYPE html><html><head><title>502</title></head></html>', 502)]);
    $portfolio = CheckWooPortfolio::run($portfolio)->refresh();

    expect($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->exist_in_platform)->toBeTrue()
        ->and(wooSent('GET', 'products'))->toHaveCount(0);
});

test('the product deleted webhook keeps the portfolio and answers ok when the store cannot be asked', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, '794');
    $route           = route('webhooks.woo.products.delete', ['wooCommerceUser' => $wooCommerceUser->id]);

    wooFake(['GET products/794' => Http::response('Bad Gateway', 502)]);
    postJson($route, ['id' => 794])->assertSuccessful();
    expect($portfolio->fresh())->not->toBeNull();

    wooFake(['GET products/794' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28')]);
    postJson($route, ['id' => 794])->assertSuccessful();
    expect($portfolio->fresh())->not->toBeNull();
});

test('store customers without a phone become separate clients and a legacy phone-less client is matched by name', function () {
    $customer        = wooCustomer($this->shop);
    $wooCommerceUser = wooConnect($customer);
    $channel         = $wooCommerceUser->customerSalesChannel;

    $legacy = StoreCustomerClient::make()->action($channel, array_merge(CustomerClient::factory()->definition(), ['contact_name' => 'Old Row', 'phone' => null]));

    $wooCustomer = fn (int $id, string $first, ?string $phone) => [
        'id'         => $id,
        'email'      => strtolower($first).'@example.com',
        'first_name' => $first,
        'last_name'  => 'Row',
        'billing'    => ['first_name' => $first, 'last_name' => 'Row', 'company' => '', 'address_1' => '9 High St', 'address_2' => '', 'city' => 'Leeds', 'state' => '', 'postcode' => 'LS1 1AA', 'country' => 'GB', 'email' => strtolower($first).'@example.com', 'phone' => (string) $phone],
        'shipping'   => ['first_name' => $first, 'last_name' => 'Row', 'company' => '', 'address_1' => '9 High St', 'address_2' => '', 'city' => 'Leeds', 'state' => '', 'postcode' => 'LS1 1AA', 'country' => 'GB', 'phone' => ''],
    ];

    wooFake(['GET customers' => Http::response([$wooCustomer(1, 'Ann', null), $wooCustomer(2, 'Bob', null), $wooCustomer(3, 'Old', '0113 111 222')])]);
    GetRetinaCustomerClientFromWooCommerce::make()->handle($wooCommerceUser);

    expect($channel->clients()->count())->toBe(3)
        ->and($channel->clients()->where('contact_name', 'Ann Row')->first()->email)->toBe('ann@example.com')
        ->and($channel->clients()->where('contact_name', 'Bob Row')->first()->email)->toBe('bob@example.com')
        ->and($legacy->fresh()->phone)->toBe('0113 111 222');
});

test('reconnecting a closed store forgets its webhook ids so the check registers fresh ones', function () {
    $customer        = wooCustomer($this->shop);
    $wooCommerceUser = wooConnect($customer, ['name' => 'hooks-store', 'store_url' => 'https://hooks.example.test']);
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);

    CloseCustomerSalesChannel::make()->handle($wooCommerceUser->customerSalesChannel);
    $again = wooConnect($customer, ['name' => 'hooks-store', 'store_url' => 'https://hooks.example.test']);

    expect($again->id)->toBe($wooCommerceUser->id)
        ->and(Arr::get($again->settings, 'webhooks'))->toBeNull()
        ->and(Arr::get($again->settings, 'weight_option'))->toBe('kg');

    wooFake([
        'POST webhooks' => Http::sequence()->push(['id' => 7, 'topic' => 'order.created'], 201)->push(['id' => 8, 'topic' => 'product.deleted'], 201),
    ]);
    CheckWooChannel::run($again);

    expect(Arr::get($again->fresh()->settings, 'webhooks'))->toBe(['order_created' => 7, 'product_deleted' => 8]);
});

test('reconnecting a closed store answers at once and switches its products back on in a queued job, MER-25', function () {
    $customer        = wooCustomer($this->shop);
    $wooCommerceUser = wooConnect($customer, ['name' => 'mer25-woo-store', 'store_url' => 'https://mer25-woo.example.test']);
    $channel         = $wooCommerceUser->customerSalesChannel;
    $portfolio       = wooPortfolio($channel, $this->product);

    CloseCustomerSalesChannel::make()->handle($channel);
    expect($portfolio->fresh()->status)->toBeFalse();

    Queue::fake();
    wooConnect($customer, ['name' => 'mer25-woo-store', 'store_url' => 'https://mer25-woo.example.test']);

    expect($channel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($portfolio->fresh()->status)->toBeFalse();
    ReopenCustomerSalesChannelPostActions::assertPushed(fn ($job, array $arguments) => $arguments[0]->id === $channel->id);

    ReopenCustomerSalesChannelPostActions::run($channel->fresh());

    expect($portfolio->fresh()->status)->toBeTrue()
        ->and($channel->fresh()->number_portfolios)->toBe(1);
});

test('a parked channel whose store answers again is reported on the first run of the day but not revived', function () {
    recordDeveloperAlerts();
    $parked = wooConnect(wooCustomer($this->shop))->customerSalesChannel;
    $parked->update(['ping_error_count' => PingActiveWooChannel::PARKED_AFTER_FAILURES, 'platform_status' => false, 'state' => CustomerSalesChannelStateEnum::NOT_READY]);

    wooFakeForPing();

    Carbon::setTestNow(Carbon::parse('2026-09-06 15:00:00'));
    Artisan::call('woo:ping_active_channel');
    expect(Artisan::output())->not->toContain($parked->slug);

    Carbon::setTestNow(Carbon::parse('2026-09-07 00:10:00'));
    Artisan::call('woo:ping_active_channel');
    Carbon::setTestNow();

    expect(Artisan::output())->toContain('answers again')->toContain($parked->slug)
        ->and($parked->fresh()->ping_error_count)->toBe(PingActiveWooChannel::PARKED_AFTER_FAILURES)
        ->and($parked->fresh()->platform_status)->toBeFalse()
        ->and($parked->fresh()->state)->toBe(CustomerSalesChannelStateEnum::NOT_READY);

    $parked->user->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);
    Artisan::call('woo:check', ['customerSalesChannel' => $parked->slug]);

    expect($parked->fresh()->platform_status)->toBeTrue()
        ->and($parked->fresh()->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED)
        ->and($parked->fresh()->ping_error_count)->toBe(0);
});

test('a parked channel stays parked when the customer has already connected the same store again', function () {
    $customer = wooCustomer($this->shop);
    $parked   = wooConnect($customer, ['name' => 'old-life', 'store_url' => 'https://again.example.test'])->customerSalesChannel;
    $parked->update(['ping_error_count' => PingActiveWooChannel::PARKED_AFTER_FAILURES, 'platform_status' => false, 'state' => CustomerSalesChannelStateEnum::NOT_READY]);
    $parked->user->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);

    $replacement = wooConnect($customer, ['name' => 'new-life', 'store_url' => 'https://tmp.example.test'])->customerSalesChannel;
    $replacement->user->update(['store_url' => 'https://Again.example.test/', 'settings' => ['webhooks' => ['order_created' => 3, 'product_deleted' => 4], 'weight_option' => 'kg']]);

    wooFakeForPing();
    Carbon::setTestNow(Carbon::parse('2026-09-07 00:10:00'));
    Artisan::call('woo:ping_active_channel');
    Carbon::setTestNow();

    expect(Artisan::output())->not->toContain($parked->slug)
        ->and($parked->fresh()->ping_error_count)->toBe(PingActiveWooChannel::PARKED_AFTER_FAILURES)
        ->and($parked->fresh()->platform_status)->toBeFalse()
        ->and($replacement->fresh()->platform_status)->toBeTrue();
});

test('the alert about parked channels that answer again closes on the first run of a day with none left, not on the runs that do not ask them', function () {
    \App\Models\Dropshipping\CustomerSalesChannel::where('ping_error_count', '>=', PingActiveWooChannel::PARKED_AFTER_FAILURES)->update(['ping_error_count' => 0]);
    $alert = \App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->shop->group_id, 'Parked stores answer again', 'old-life', PingActiveWooChannel::ALERT_KEY);
    wooFakeForPing();

    Carbon::setTestNow(now()->addDay()->setTime(15, 0));
    Artisan::call('woo:ping_active_channel');
    expect($alert->refresh()->status)->toBe(\App\Models\Chat\StaffAlert::STATUS_OPEN);

    Carbon::setTestNow(now()->addDay()->setTime(0, 10));
    Artisan::call('woo:ping_active_channel');
    Carbon::setTestNow();
    expect($alert->refresh()->status)->toBe(\App\Models\Chat\StaffAlert::STATUS_RESOLVED);
});

test('staff get a week-long reconnect link for a dark woo channel and the callback on it reconnects the same user', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->update(['settings' => ['webhooks' => ['order_created' => 1, 'product_deleted' => 2], 'weight_option' => 'kg']]);
    $channel = $wooCommerceUser->customerSalesChannel;

    $channel->update(['platform_status' => true, 'state' => CustomerSalesChannelStateEnum::AUTHENTICATED]);
    expect(ShowCustomerSalesChannel::make()->getReconnectLink($channel->refresh()))->toBeNull();

    $channel->update(['platform_status' => false, 'state' => CustomerSalesChannelStateEnum::NOT_READY]);
    $link = ShowCustomerSalesChannel::make()->getReconnectLink($channel->refresh());

    expect($link)->toStartWith(WOO_STORE_URL.'/wc-auth/v1/authorize?');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    expect($query['scope'])->toBe('read_write')
        ->and($query['callback_url'])->toBe(route('webhooks.woo.callback'));

    Carbon::setTestNow(now()->addDays(6));
    $payload = CallbackRetinaWooCommerceUser::make()->getWooAuthorizationTokenPayload($query['user_id']);
    expect(Arr::get($payload, 'woo_commerce_user_id'))->toBe($wooCommerceUser->id);

    wooFakeForPing();
    CallbackRetinaWooCommerceUser::make()->handleReAuthorization($wooCommerceUser, ['consumer_key' => 'ck_again', 'consumer_secret' => 'cs_again']);
    Carbon::setTestNow();

    expect($wooCommerceUser->fresh()->consumer_key)->toBe('ck_again')
        ->and($channel->fresh()->platform_status)->toBeTrue()
        ->and($channel->fresh()->state)->toBe(CustomerSalesChannelStateEnum::AUTHENTICATED)
        ->and(ShowCustomerSalesChannel::make()->getReconnectLink($channel->fresh()))->toBeNull();
});

test('the one-off repair clears the parked label only on channels whose store answers', function () {
    $live = wooConnect(wooCustomer($this->shop), ['store_url' => 'https://alive.example.test'])->customerSalesChannel;
    $dead = wooConnect(wooCustomer($this->shop), ['store_url' => 'https://dead.example.test'])->customerSalesChannel;
    $dark = wooConnect(wooCustomer($this->shop), ['store_url' => 'https://alive.example.test'])->customerSalesChannel;

    $live->update(['ping_error_count' => PingActiveWooChannel::PARKED_AFTER_FAILURES, 'platform_status' => true]);
    $dead->update(['ping_error_count' => PingActiveWooChannel::PARKED_AFTER_FAILURES, 'platform_status' => true]);
    $dark->update(['ping_error_count' => PingActiveWooChannel::PARKED_AFTER_FAILURES, 'platform_status' => false]);

    Http::swap(new Factory(app(Dispatcher::class)));
    Http::fake(fn (Request $request) => str_contains($request->url(), 'alive.example.test')
        ? Http::response(wooSettingsGroups())
        : wooError('woocommerce_rest_authentication_error', 'Consumer key is invalid.', 401));
    Http::preventStrayRequests();

    expect(RepairWooParkedButLiveChannels::run(true))->toBe(['cleared' => 1, 'still_down' => 1])
        ->and($live->fresh()->ping_error_count)->toBe(PingActiveWooChannel::PARKED_AFTER_FAILURES);

    RepairWooParkedButLiveChannels::run();

    expect($live->fresh()->ping_error_count)->toBe(0)
        ->and($dead->fresh()->ping_error_count)->toBe(PingActiveWooChannel::PARKED_AFTER_FAILURES)
        ->and($dead->fresh()->platform_status)->toBeTrue()
        ->and($dark->fresh()->ping_error_count)->toBe(PingActiveWooChannel::PARKED_AFTER_FAILURES);
});

test('a product upload is given a long timeout because the store fetches the images while creating it', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-slow-host');

    wooFake([
        'POST products'    => Http::response(wooProduct(801, ['sku' => 'aw-slow-host']), 201),
        'GET products/801' => Http::response(wooProduct(801, ['sku' => 'aw-slow-host'])),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);

    expect($wooCommerceUser->timeOut)->toBe(StoreWooCommerceProduct::CREATE_TIMEOUT_SECONDS)
        ->and($portfolio->refresh()->platform_status)->toBeTrue();
});

test('a bulk upload shares one progress counter across its chunks and a killed product job still counts', function () {
    Queue::fake();
    Event::fake([UploadProductToSalesChannelProgressEvent::class]);

    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $portfolio       = wooPortfolio($channel, $this->product, null, 'aw-bulk-1');

    StoreBulkNewProductToCurrentWooCommerce::run($channel, ['portfolios' => [$portfolio->id]]);

    $bulkProgress = null;
    StoreBulkDispatchProductToCurrentWooCommerce::assertPushed(function ($action, array $parameters) use (&$bulkProgress) {
        $bulkProgress = $parameters[2];

        return is_string(Arr::get($bulkProgress, 'cache_key')) && Arr::get($bulkProgress, 'total') === 1;
    });

    StoreNewProductToCurrentWooCommerce::make()->jobFailed(new RuntimeException('killed'), $wooCommerceUser, $portfolio, false, $bulkProgress);

    Event::assertDispatched(UploadProductToSalesChannelProgressEvent::class, fn ($event) => $event->statistics === ['total' => 1, 'success' => 0, 'fail' => 1]);
});

test('a bulk upload waits in the store list and only dispatches a create for each free slot', function () {
    Queue::fake();
    wooFake();

    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->customerSalesChannel->update(['can_connect_to_platform' => true]);
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooClearUploadQueue($wooCommerceUser);

    $portfolios = wooUploadPortfolios($this, $channel, 6, 'aw-bulk-queue');

    StoreBulkDispatchProductToCurrentWooCommerce::run($channel, $portfolios, ['cache_key' => 'queue', 'total' => 6]);

    $creates = wooQueuedCreates();

    expect($creates)->toHaveCount(StoreNewProductToCurrentWooCommerce::MAX_CONCURRENT_CREATES_PER_STORE)
        ->and($creates->every(fn (BoundedUniqueJobDecorator $job) => $job->delay === null && $job->uniqueFor === (StoreNewProductToCurrentWooCommerce::RETRY_FOR_HOURS + 1) * 3600))->toBeTrue()
        ->and(Redis::llen(DispatchWooUploadQueue::queueKey($wooCommerceUser)))->toBe(2);

    Queue::assertPushed(BoundedUniqueUntilProcessingJobDecorator::class, fn (BoundedUniqueUntilProcessingJobDecorator $job) => $job->getAction() instanceof DispatchWooUploadQueue);

    wooClearUploadQueue($wooCommerceUser);
});

test('a created product is trusted from the create reply so a slow store is not asked again', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-created-slow');

    wooFake([
        'POST products'    => Http::response(wooProduct(802, ['sku' => 'aw-created-slow']), 201),
        'GET products/802' => Http::response('<html>Service Unavailable</html>', 503),
    ]);

    StoreNewProductToCurrentWooCommerce::run($wooCommerceUser, $portfolio);
    $portfolio->refresh();

    expect(wooSent('GET', 'products/802'))->toBeEmpty()
        ->and($portfolio->platform_product_id)->toBe('802')
        ->and($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->errors_response)->toBeNull()
        ->and(Arr::get($portfolio->data, 'woo_product.id'))->toBe(802);
});

test('a product upload started for a slot another create took waits a beat holding its place instead of going back to the store list', function () {
    Queue::fake();
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->customerSalesChannel->update(['can_connect_to_platform' => true]);
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-store-busy');
    $queue           = DispatchWooUploadQueue::queueKey($wooCommerceUser);
    wooClearUploadQueue($wooCommerceUser);
    Redis::rpush($queue, 'already-waiting');

    wooFake();

    $job = Mockery::mock(JobDecorator::class);
    $job->shouldReceive('release')->once()->with(DispatchWooUploadQueue::CHECK_AGAIN_SECONDS);

    wooHoldCreateSlots($wooCommerceUser, StoreNewProductToCurrentWooCommerce::MAX_CONCURRENT_CREATES_PER_STORE, fn () => StoreNewProductToCurrentWooCommerce::make()->asJob($job, $wooCommerceUser, $portfolio, false));

    expect(wooSent('POST', 'products'))->toBeEmpty()
        ->and($portfolio->refresh()->platform_status)->toBeFalse()
        ->and(Redis::lrange($queue, 0, -1))->toBe(['already-waiting'])
        ->and(Redis::zscore(DispatchWooUploadQueue::reservedKey($wooCommerceUser), $portfolio->id))->not->toBeFalse()
        ->and(wooQueuedCreates())->toBeEmpty();

    wooClearUploadQueue($wooCommerceUser);
});

test('the product picker and the listed skus include the variations of a variable product under their parent', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFake([
        'GET products' => Http::response([
            wooProduct(1, ['name' => 'Lavender Candle', 'sku' => 'LAV-1']),
            wooProduct(900, ['name' => 'Himalayan Salt', 'sku' => 'SALT', 'type' => 'variable', 'variations' => [901, 902]]),
        ]),
        'GET products/900/variations' => fn (Request $request) => Http::response(wooQuery($request)['status'] === 'publish'
            ? [wooVariation(901, 'ACSalt-01', 'Rose'), wooVariation(902, 'SALT', 'Lime', ['image' => null])]
            : []),
    ]);

    $picked = GetProductForWooCommerce::run($wooCommerceUser, 'acsalt');

    expect($picked)->toHaveCount(1)
        ->and($picked[0]['id'])->toBe(901)
        ->and($picked[0]['name'])->toBe('Himalayan Salt - Rose')
        ->and($picked[0]['code'])->toBe('ACSalt-01')
        ->and($picked[0]['images'][0]['src'])->toBe(WOO_STORE_URL.'/wp-content/uploads/v901.jpg')
        ->and(Arr::pluck(GetProductForWooCommerce::run($wooCommerceUser, 'himalayan'), 'id'))->toBe([900, 901, 902])
        ->and(GetProductForWooCommerce::run($wooCommerceUser, 'lime')[0]['images'][0]['src'])->toBe(WOO_STORE_URL.'/wp-content/uploads/900.jpg')
        ->and(wooSent('GET', 'products/1/variations'))->toBeEmpty();

    expect(GetWooListedSkus::run($wooCommerceUser))->toBe(['lav-1' => '1', 'salt' => '900', 'acsalt-01' => '901']);
});

test('linking a portfolio to a variation pushes its stock under the parent', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 5]);
    $this->product->update(['available_quantity' => 64]);

    $portfolio = wooPortfolio($channel, $this->product, null, 'ACSalt-01');

    wooFake([
        'GET products/901'              => Http::response(wooProduct(901, ['type' => 'variation', 'parent_id' => 900, 'sku' => 'ACSalt-01'])),
        'PUT products/900/variations/901' => Http::response(wooVariation(901, 'ACSalt-01', 'Rose', ['stock_quantity' => 5])),
    ]);

    MatchPortfolioToCurrentWooProduct::run($portfolio, ['platform_product_id' => '901']);

    expect($portfolio->refresh()->platform_product_id)->toBe('901')
        ->and($portfolio->platform_status)->toBeTrue()
        ->and(wooSent('PUT', 'products/901'))->toBeEmpty()
        ->and(wooSent('PUT', 'products/900/variations/901')->first()->data()['stock_quantity'])->toBe(5);
});

test('the stock push writes variations under their parent and rechecks a variation the products batch refuses', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 20]);
    $this->product->update(['available_quantity' => 64]);

    $simple    = wooPortfolio($channel, $this->product, '794', 'simple-sku');
    $variation = wooPortfolio($channel, wooSecondProduct($this->shop, $this->product), '901', 'ACSalt-01');
    $variation->update(['data' => ['woo_product' => ['id' => 901, 'type' => 'variation', 'parent_id' => 900]]]);
    $unknown = wooPortfolio($channel, wooSecondProduct($this->shop, $this->product), '903', 'ACSalt-03');

    wooFake([
        'POST products/batch' => Http::response(['update' => [
            wooProduct(794, ['stock_quantity' => 20]),
            ['id' => 903, 'error' => ['code' => 'woocommerce_rest_invalid_product_id', 'message' => 'To manipulate product variations you should use the /products/&lt;product_id&gt;/variations/&lt;id&gt; endpoint.', 'data' => ['status' => 404]]],
        ]]),
        'POST products/900/variations/batch' => Http::response(['update' => [wooVariation(901, 'ACSalt-01', 'Rose', ['stock_quantity' => 0])]]),
        'GET products/903'                   => Http::response(wooProduct(903, ['type' => 'variation', 'parent_id' => 900, 'sku' => 'ACSalt-03'])),
    ]);

    $variation->item->update(['available_quantity' => 0]);

    UpdateWooCustomerSalesChannelPortfolio::run($channel, true);

    expect(Arr::pluck(wooSent('POST', 'products/batch')->first()->data()['update'], 'id'))->toBe(['794', '903'])
        ->and(wooSent('POST', 'products/900/variations/batch')->first()->data()['update'])->toBe([['id' => '901', 'manage_stock' => true, 'stock_quantity' => 0]])
        ->and((int) $simple->refresh()->last_stock_value)->toBe(20)
        ->and((int) $variation->refresh()->last_stock_value)->toBe(0)
        ->and($variation->stock_last_updated_at)->not->toBeNull()
        ->and($unknown->refresh()->stock_last_fail_updated_at)->not->toBeNull()
        ->and($unknown->platform_status)->toBeTrue()
        ->and(UpdateWooCustomerSalesChannelPortfolio::variationParentId($unknown))->toBe(900);
});

test('a product upload that waited in the store list for over a day is still created, with its retry window counted from its dispatch', function () {
    Queue::fake();
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->customerSalesChannel->update(['can_connect_to_platform' => true]);
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-slow-store');
    wooClearUploadQueue($wooCommerceUser);

    DispatchWooUploadQueue::push($wooCommerceUser, $portfolio, false, ['cache_key' => 'slow', 'total' => 1]);
    $this->travel(StoreNewProductToCurrentWooCommerce::RETRY_FOR_HOURS + 6)->hours();
    DispatchWooUploadQueue::run($wooCommerceUser);

    $creates = wooQueuedCreates();

    expect($creates)->toHaveCount(1)
        ->and($creates[0]->getParameters()[1]->id)->toBe($portfolio->id)
        ->and($creates[0]->retryUntil()->getTimestamp())->toBe(now()->addHours(StoreNewProductToCurrentWooCommerce::RETRY_FOR_HOURS)->getTimestamp())
        ->and(Arr::get($portfolio->refresh()->errors_response, 'message'))->not->toBe(StoreNewProductToCurrentWooCommerce::GAVE_UP_WAITING_MESSAGE);

    wooClearUploadQueue($wooCommerceUser);
});

test('a product upload queued with its old retry deadline still gets its job and creates the product', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->customerSalesChannel->update(['can_connect_to_platform' => true]);
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-old-payload');
    wooClearUploadQueue($wooCommerceUser);

    wooFake(['POST products' => Http::response(wooProduct(803, ['sku' => 'aw-old-payload']), 201)]);

    (new BoundedUniqueJobDecorator(StoreNewProductToCurrentWooCommerce::class, $wooCommerceUser, $portfolio, false, null, now()->addHour()->getTimestamp()))->handle();

    expect($portfolio->refresh()->platform_product_id)->toBe('803');

    wooClearUploadQueue($wooCommerceUser);
});

test('a create dispatched but not yet started keeps its slot, so a slow worker queue does not drain the store list into jobs waiting for a slot', function () {
    Queue::fake();
    wooFake();
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->customerSalesChannel->update(['can_connect_to_platform' => true]);
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooClearUploadQueue($wooCommerceUser);

    StoreBulkDispatchProductToCurrentWooCommerce::run($channel, wooUploadPortfolios($this, $channel, 6, 'aw-reserved'), ['cache_key' => 'reserved', 'total' => 6]);
    DispatchWooUploadQueue::run($wooCommerceUser);
    DispatchWooUploadQueue::run($wooCommerceUser);

    expect(wooQueuedCreates())->toHaveCount(StoreNewProductToCurrentWooCommerce::MAX_CONCURRENT_CREATES_PER_STORE)
        ->and(Redis::llen(DispatchWooUploadQueue::queueKey($wooCommerceUser)))->toBe(2);

    $job = Mockery::mock(JobDecorator::class);
    $job->shouldNotReceive('release');
    StoreNewProductToCurrentWooCommerce::make()->asJob($job, ...wooQueuedCreates()[0]->getParameters());

    expect(wooQueuedCreates())->toHaveCount(StoreNewProductToCurrentWooCommerce::MAX_CONCURRENT_CREATES_PER_STORE + 1)
        ->and(Redis::llen(DispatchWooUploadQueue::queueKey($wooCommerceUser)))->toBe(1)
        ->and(Redis::zcard(DispatchWooUploadQueue::reservedKey($wooCommerceUser)))->toBe(StoreNewProductToCurrentWooCommerce::MAX_CONCURRENT_CREATES_PER_STORE);

    $this->travel(DispatchWooUploadQueue::RESERVED_SLOT_SECONDS + 1)->seconds();
    DispatchWooUploadQueue::run($wooCommerceUser);

    expect(Redis::llen(DispatchWooUploadQueue::queueKey($wooCommerceUser)))->toBe(0);

    wooClearUploadQueue($wooCommerceUser);
});

test('a product upload the queue gives up on says it timed out', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-queue-gave-up');

    StoreNewProductToCurrentWooCommerce::make()->jobFailed(new \Illuminate\Queue\MaxAttemptsExceededException('too many'), $wooCommerceUser, $portfolio, false);

    expect(Arr::get($portfolio->refresh()->errors_response, 'message'))->toBe(StoreNewProductToCurrentWooCommerce::GAVE_UP_WAITING_MESSAGE);
});

test('a product upload that failed for good keeps its own error when the queue marks it failed', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-real-error');
    $portfolio->update(['errors_response' => ['message' => 'SKU no válido o duplicado.']]);

    StoreNewProductToCurrentWooCommerce::make()->jobFailed(new RuntimeException('SKU no válido o duplicado.'), $wooCommerceUser, $portfolio, false);

    expect(Arr::get($portfolio->refresh()->errors_response, 'message'))->toBe('SKU no válido o duplicado.');
});

test('creating one product from retina queues the upload and the job reports the store refusal on the row', function () {
    Queue::fake();
    Event::fake([UploadProductToSalesChannelProgressEvent::class]);

    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $portfolio       = wooPortfolio($wooCommerceUser->customerSalesChannel, $this->product, null, 'aw-retina-single');

    wooFake([
        'POST products' => Http::response(['code' => 'product_invalid_sku', 'message' => 'Invalid or duplicated SKU.', 'data' => ['status' => 400]], 400),
        'GET products'  => Http::response([]),
    ]);

    StoreRetinaNewProductToCurrentWoo::make()->handle($portfolio);

    expect(wooSent('POST', 'products'))->toBeEmpty();

    $arguments = null;
    StoreNewProductToCurrentWooCommerce::assertPushed(function ($job, array $pushed) use ($portfolio, &$arguments) {
        $arguments = $pushed;

        return $pushed[1]->id === $portfolio->id && $pushed[2] === true && $pushed[3]['total'] === 1;
    });

    StoreNewProductToCurrentWooCommerce::make()->handle($wooCommerceUser, $portfolio, false, $arguments[3]);

    expect($portfolio->refresh()->platform_status)->toBeFalse()
        ->and($portfolio->errors_response['message'])->toBe('Invalid or duplicated SKU.');
    Event::assertDispatched(UploadProductToSalesChannelProgressEvent::class, fn ($event) => $event->portfolio->id === $portfolio->id && $event->statistics === ['total' => 1, 'success' => 0, 'fail' => 1]);
});

test('an 8 product bulk upload keeps the store at 4 creates at once and finishes all 8 without a job waiting for a slot', function () {
    Queue::fake();
    Event::fake([UploadProductToSalesChannelProgressEvent::class]);

    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $wooCommerceUser->customerSalesChannel->update(['can_connect_to_platform' => true]);
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooClearUploadQueue($wooCommerceUser);

    $portfolios = wooUploadPortfolios($this, $channel, 8, 'aw-lane');
    Cache::put('lanes_success', 0);
    Cache::put('lanes_fail', 0);

    $job = Mockery::mock(JobDecorator::class);
    $job->shouldNotReceive('release');

    $started       = 0;
    $runNextCreate = function () use (&$started, $job) {
        $creates = wooQueuedCreates();
        if ($started < $creates->count()) {
            StoreNewProductToCurrentWooCommerce::make()->asJob($job, ...$creates[$started++]->getParameters());
        }
    };

    $inFlight     = 0;
    $mostInFlight = 0;
    $productId    = 900;
    wooFake([
        'POST products' => function (Request $request) use (&$inFlight, &$mostInFlight, &$productId, $runNextCreate) {
            $mostInFlight = max($mostInFlight, ++$inFlight);
            $runNextCreate();
            $inFlight--;

            return Http::response(wooProduct(++$productId, ['sku' => $request->data()['sku']]), 201);
        },
    ]);

    StoreBulkDispatchProductToCurrentWooCommerce::run($channel, $portfolios, ['cache_key' => 'lanes', 'total' => 8]);

    while ($started < wooQueuedCreates()->count()) {
        $runNextCreate();
    }

    expect($mostInFlight)->toBe(StoreNewProductToCurrentWooCommerce::MAX_CONCURRENT_CREATES_PER_STORE)
        ->and(wooSent('POST', 'products'))->toHaveCount(8)
        ->and(wooQueuedCreates())->toHaveCount(8)
        ->and($portfolios->every(fn (Portfolio $portfolio) => $portfolio->refresh()->platform_status))->toBeTrue()
        ->and(Redis::llen(DispatchWooUploadQueue::queueKey($wooCommerceUser)))->toBe(0)
        ->and((int) Cache::get('lanes_success'))->toBe(8);
});

test('a store whose size unit cannot be read keeps it unset, so the next check asks again', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));

    wooFakeForPing(['GET settings/products/woocommerce_dimension_unit' => Http::response(['code' => 'woocommerce_rest_cannot_view'], 403)]);
    CheckWooChannel::run($wooCommerceUser->refresh());
    expect(Arr::get($wooCommerceUser->refresh()->settings, 'dimension_option'))->toBeNull();

    wooFakeForPing(['GET settings/products/woocommerce_dimension_unit' => Http::response(['value' => 'mm'])]);
    CheckWooChannel::run($wooCommerceUser->refresh());
    expect(Arr::get($wooCommerceUser->refresh()->settings, 'dimension_option'))->toBe('mm');
});

require_once __DIR__.'/../../Support/ProcurementHelpers.php';

test('a woo order shipped from another company\'s warehouse is completed on the merchant\'s store with that company\'s carrier and tracking', function () {
    $wooCommerceUser = wooConnect(wooCustomer($this->shop));
    $channel         = $wooCommerceUser->customerSalesChannel;
    wooPortfolio($channel, $this->product, '484');

    wooFake(['GET orders' => Http::response([wooOrder(4840, [wooLineItem(1, 484)])])]);
    FetchWooUserOrders::run($wooCommerceUser);

    $order        = $channel->orders()->first();
    $deliveryNote = StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN-WOO-4840',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+441140000000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => createWarehouse()->id,
    ]);
    $dispatcher = deliveryNoteTakenOverByDispatcher($deliveryNote);
    $deliveryNote->refresh();
    $shipper = \App\Actions\Dispatching\Shipper\StoreShipper::make()->action($dispatcher, ['code' => 'ZK'.Str::random(4), 'name' => 'Zasielkovna (api)', 'trade_as' => 'Zasielkovna']);
    \App\Actions\Dispatching\Shipment\StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'ZK4840']);

    expect($deliveryNote->isCrossDispatch())->toBeTrue()
        ->and($order->refresh()->organisation_id)->toBe($this->organisation->id)
        ->and($order->currentDeliveryNote()->id)->toBe($deliveryNote->id);

    Queue::fake();
    app()->detectEnvironment(fn () => 'production');
    try {
        \App\Actions\Ordering\Order\UpdateState\DispatchOrder::make()->action($order, $deliveryNote);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    Queue::assertPushedOn('woo', JobDecorator::class, fn (JobDecorator $job) => $job->getAction() instanceof FulfillOrderToWooCommerce && $job->getParameters()[0]->is($order));
    Queue::assertPushed(JobDecorator::class, fn (JobDecorator $job) => $job->getAction() instanceof \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer && $job->getParameters()[0]->is($order));

    wooFake([
        'PUT orders/4840'        => Http::response(array_merge(wooOrder(4840, []), ['status' => 'completed'])),
        'POST orders/4840/notes' => Http::response(['id' => 484, 'note' => 'x', 'customer_note' => true], 201),
    ]);
    FulfillOrderToWooCommerce::run($order->refresh());

    $update = wooSent('PUT', 'orders/4840')->first()->data();
    expect($update['status'])->toBe('completed')
        ->and($update['meta_data'][0]['value'])->toHaveCount(1)
        ->and($update['meta_data'][0]['value'][0]['tracking_number'])->toBe('ZK4840')
        ->and($update['meta_data'][0]['value'][0]['tracking_provider'])->toBe('Zasielkovna')
        ->and(wooSent('POST', 'orders/4840/notes')->first()->data()['note'])->toContain('ZK4840')->toContain('Zasielkovna');
});

test('parked channels that answer again raise one alert with all their slugs, and a closed parked channel is not probed', function () {
    $alerts = [];
    App\Actions\DevOps\SendDeveloperAlert::partialMock()->shouldReceive('handle')->andReturnUsing(function (string $title, string $body = '', $command = null, ?string $key = null, ?int $staleMinutes = null) use (&$alerts) {
        $alerts[] = compact('title', 'body', 'key', 'staleMinutes');

        return true;
    });

    $parked = [];
    foreach (['first', 'second', 'closed'] as $name) {
        $parked[$name] = wooConnect(wooCustomer($this->shop), ['name' => "parked-$name", 'store_url' => "https://parked-$name.example.test"])->customerSalesChannel;
        $parked[$name]->update(['ping_error_count' => PingActiveWooChannel::PARKED_AFTER_FAILURES, 'platform_status' => false, 'state' => CustomerSalesChannelStateEnum::NOT_READY]);
    }
    $parked['closed']->update(['status' => CustomerSalesChannelStatusEnum::CLOSED]);

    $ping = function () {
        Carbon::setTestNow(Carbon::parse('2026-09-07 00:10:00'));
        Artisan::call('woo:ping_active_channel');
        Carbon::setTestNow();
    };

    wooFakeForPing(wooDown(Http::response('', 503)));
    $ping();
    expect($alerts)->toBe([]);

    Sentry\Laravel\Facade::spy();
    wooFakeForPing();
    $ping();

    Sentry\Laravel\Facade::shouldNotHaveReceived('captureMessage');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'parked-first.example.test'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'parked-closed.example.test'));

    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['title'])->toContain('Parked WooCommerce channels answer again')
        ->and($alerts[0]['key'])->toBe('woo:parked_answering')
        ->and($alerts[0]['staleMinutes'])->toBe(2880)
        ->and($alerts[0]['body'])->toContain($parked['first']->slug)
        ->toContain($parked['second']->slug)
        ->toContain('woo:check')
        ->not->toContain($parked['closed']->slug);
});
