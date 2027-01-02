<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Shop\External\Wix\AuthenticateWixExternalShop;
use App\Actions\Catalogue\Shop\External\Wix\UpdateWixProductInventoryQuantity;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Dropshipping\Wix\Order\GetWixOrdersFromApi;
use App\Actions\Dropshipping\Wix\Order\StoreWixOrder;
use App\Actions\Dropshipping\Wix\Order\ValidateIncomingWixOrder;
use App\Actions\Dropshipping\Wix\Product\SearchWixProducts;
use App\Actions\Dropshipping\Wix\Product\UpdateInventoryInWixPortfolio;
use App\Actions\Dropshipping\Wix\Product\UpdateInventoryWix;
use App\Actions\Dropshipping\Wix\User\AuthenticateWixAccount;
use App\Actions\Dropshipping\Wix\User\StoreWixUser;
use App\Actions\Dropshipping\Wix\Webhooks\HandleWixAppInstanceInstalled;
use App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioToCurrentChannel;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dropshipping\WixCatalogVersionEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\WixUser;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();

    $shop = Shop::first();
    if (!$shop) {
        $storeData = Shop::factory()->definition();
        data_set($storeData, 'type', ShopTypeEnum::DROPSHIPPING);

        $shop = StoreShop::make()->action($this->organisation, $storeData);
    }
    $this->shop = UpdateShop::make()->action($shop, ['state' => ShopStateEnum::OPEN]);

    $this->customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    list(, $this->product) = createProduct($this->shop);

    Http::fake();
});

function wixChannel(Customer $customer): WixUser
{
    return StoreWixUser::make()->action($customer, [
        'wix_instance_id' => (string) Str::uuid(),
        'name'            => 'Wix site '.Str::random(4),
    ]);
}

function wixApprovedOrder(string $catalogItemId, string $appId = '215238eb-22a5-4c36-9e7b-e7c08025e04e'): array
{
    return [
        'id'        => (string) Str::uuid(),
        'status'    => 'APPROVED',
        'buyerInfo' => ['email' => 'buyer@example.com'],
        'lineItems' => [
            ['catalogReference' => ['catalogItemId' => $catalogItemId, 'appId' => $appId]],
        ],
    ];
}

test('a Wix order without our products, such as a booking, is not logged nor imported', function () {
    $wixUser = wixChannel($this->customer);
    StoreWixOrder::shouldRun()->never();

    ValidateIncomingWixOrder::run($wixUser, wixApprovedOrder((string) Str::uuid(), '13d21c63-b5ec-5912-8397-c3a5ddb27a97'));

    expect($wixUser->debugWebhooks()->count())->toBe(0);
});

test('a Wix order with our products is logged and imported', function () {
    $wixUser   = wixChannel($this->customer);
    $portfolio = StorePortfolio::make()->action($wixUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['platform_product_id' => (string) Str::uuid()]);
    StoreWixOrder::shouldRun()->once();

    ValidateIncomingWixOrder::run($wixUser, wixApprovedOrder($portfolio->platform_product_id));

    expect($wixUser->debugWebhooks()->count())->toBe(1);
});

function wixPostInstallationUrl(string $installUrl): string
{
    parse_str((string) parse_url($installUrl, PHP_URL_QUERY), $installQuery);

    return $installQuery['postInstallationUrl'];
}

function wixSignedInstance(string $instanceId): string
{
    $payload = rtrim(strtr(base64_encode(json_encode(['instanceId' => $instanceId])), '+/', '-_'), '=');

    return rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, config('services.wix.app_secret'), true)), '+/', '-_'), '=').'.'.$payload;
}

test('the Wix install webhook stores a new instance while holding its lock and reuses it on a reinstall (PRE-43)', function () {
    $instanceId  = (string) Str::uuid();
    $lockWasHeld = null;
    Event::listen('eloquent.creating: '.WixUser::class, function (WixUser $wixUser) use (&$lockWasHeld, $instanceId) {
        if ($wixUser->wix_instance_id === $instanceId) {
            $lockWasHeld = !Cache::lock('wix-instance:'.$instanceId)->get();
        }
    });

    $orphan = HandleWixAppInstanceInstalled::make()->handle($instanceId);

    expect($lockWasHeld)->toBeTrue()
        ->and($orphan->customer_id)->toBeNull();

    expect(HandleWixAppInstanceInstalled::make()->handle($instanceId)->id)->toBe($orphan->id)
        ->and(WixUser::where('wix_instance_id', $instanceId)->count())->toBe(1);
});

test('a second account cannot link a Wix site another account already linked (PRE-43)', function () {
    config(['services.wix.app_secret' => 'pre-43-secret']);
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*'              => Http::response([]),
    ]);

    $wixUser  = wixChannel($this->customer);
    $intruder = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $result = AuthenticateWixAccount::make()->handle(['instance' => wixSignedInstance($wixUser->wix_instance_id)], $intruder);

    expect($result)->toBe(__('This Wix site is already connected to another account. Close the Wix channel in that account, then install the app again.'))
        ->and(WixUser::where('wix_instance_id', $wixUser->wix_instance_id)->pluck('customer_id')->all())->toBe([$this->customer->id]);
});

test('the Wix link callback shows a refusal as a page instead of redirecting back (PRE-135)', function () {
    config(['services.wix.app_secret' => 'pre-43-secret']);
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*'              => Http::response([]),
    ]);

    $wixUser  = wixChannel($this->customer);
    $intruder = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $callback = wixPostInstallationUrl(AuthenticateWixAccount::make()->redirectToWix($intruder));

    $this->get($callback.'&'.http_build_query([
        'instanceId'     => $wixUser->wix_instance_id,
        'signedInstance' => wixSignedInstance($wixUser->wix_instance_id),
    ]))->assertOk()->assertSee(__('This Wix site is already connected to another account. Close the Wix channel in that account, then install the app again.'));

    $this->get($callback)->assertOk()->assertSee(__('The Wix installation was not completed'));
});

test('the Wix install link sends one fixed post-installation URL and names the customer only in a signed state (PRE-204)', function () {
    $callback = wixPostInstallationUrl(AuthenticateWixAccount::make()->redirectToWix($this->customer));
    parse_str((string) parse_url($callback, PHP_URL_QUERY), $callbackQuery);

    expect(strtok($callback, '?'))->toBe(route('wix.link'))
        ->and(array_keys($callbackQuery))->toBe(['state']);

    $this->get($callback)->assertOk()->assertSee(__('The Wix installation was not completed'));

    [$body] = explode('.', $callbackQuery['state'], 2);
    $this->get(route('wix.link', ['state' => $body.'.forged']))->assertForbidden();
    $this->get(route('wix.link'))->assertForbidden();

    $this->travel(3)->hours();
    $this->get($callback)->assertForbidden();
});

test('the Wix external shop install link sends one fixed post-installation URL and its state names the shop (PRE-204)', function () {
    expect($this->shop->engine)->not->toBe(ShopEngineEnum::WIX);

    $callback = wixPostInstallationUrl(AuthenticateWixExternalShop::make()->getInstallUrlForShop($this->shop));
    parse_str((string) parse_url($callback, PHP_URL_QUERY), $callbackQuery);

    expect(strtok($callback, '?'))->toBe(route('wix.link_external_shop'))
        ->and(array_keys($callbackQuery))->toBe(['state']);

    expect(fn () => $this->withoutExceptionHandling()->get($callback))
        ->toThrow(AccessDeniedHttpException::class, 'Shop is not a Wix external shop');

    $customerCallback = wixPostInstallationUrl(AuthenticateWixAccount::make()->redirectToWix($this->customer));
    parse_str((string) parse_url($customerCallback, PHP_URL_QUERY), $customerQuery);

    expect(fn () => $this->withoutExceptionHandling()->get(route('wix.link_external_shop', $customerQuery)))
        ->toThrow(AccessDeniedHttpException::class, 'Invalid Wix install callback');
});

test('a Wix instance has one live wix_user, and a closed one does not block a reinstall (PRE-43)', function () {
    $wixUser = wixChannel($this->customer);

    expect(fn () => WixUser::create(['wix_instance_id' => $wixUser->wix_instance_id, 'name' => 'duplicate']))
        ->toThrow(UniqueConstraintViolationException::class);

    $wixUser->delete();

    expect(WixUser::create(['wix_instance_id' => $wixUser->wix_instance_id, 'name' => 'reinstall'])->exists)->toBeTrue();
});

test('the Wix order sweep only asks for orders placed since the channel was connected (PRE-43)', function () {
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*'              => Http::response(['orders' => []]),
    ]);
    $wixUser = wixChannel($this->customer);

    GetWixOrdersFromApi::run($wixUser);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/ecom/v1/orders/search')
        && $request['search']['filter']['createdDate']['$gte'] === $wixUser->customerSalesChannel->created_at->toIso8601ZuluString());
});

test('a skipped Wix order is logged once however often the sweep sees it (PRE-43)', function () {
    $wixUser = wixChannel($this->customer);
    $order   = wixApprovedOrder((string) Str::uuid());
    Log::spy();

    ValidateIncomingWixOrder::run($wixUser, $order);
    ValidateIncomingWixOrder::run($wixUser, $order);

    Log::shouldHaveReceived('info')->with('Wix order skipped: none of its products is in the channel', Mockery::any())->once();
});

test('a Wix order whose basket was deleted is not imported and charged again by the sweep (PRE-43)', function () {
    $wixUser   = wixChannel($this->customer);
    $portfolio = StorePortfolio::make()->action($wixUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['platform_product_id' => (string) Str::uuid()]);
    $wixOrder = wixApprovedOrder($portfolio->platform_product_id);
    $deleted  = createOrder($this->customer, $this->product);
    $deleted->update(['platform_order_id' => $wixOrder['id']]);
    $deleted->delete();
    StoreWixOrder::shouldRun()->never();

    ValidateIncomingWixOrder::run($wixUser, $wixOrder);
});

test('a site Wix migrated from catalogue V1 to V3 is asked again and searched with V3 (HELP-5111)', function () {
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'              => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/stores/v3/provision/version' => Http::response(['catalogVersion' => 'V3_CATALOG']),
        '*/stores/v3/products/search' => Http::response(['products' => [['id' => 'wix-product', 'name' => 'Bath bomb']]]),
        '*'                           => Http::response(['message' => 'catalog V1 API is not available for this site'], 428),
    ]);
    $wixUser = wixChannel($this->customer);

    $wixUser->update(['data' => ['catalog_version' => 'V1_CATALOG', 'catalog_version_checked_at' => now()->toIso8601String()]]);
    SearchWixProducts::run($wixUser->fresh());
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/provision/version'));

    $wixUser->update(['data' => ['catalog_version' => 'V1_CATALOG', 'catalog_version_checked_at' => now()->subDays(2)->toIso8601String()]]);
    $products = SearchWixProducts::run($wixUser->fresh());

    expect(collect($products)->pluck('id')->all())->toBe(['wix-product'])
        ->and($wixUser->fresh()->data['catalog_version'])->toBe('V3_CATALOG');
});

test('a failed catalogue version check keeps a remembered V1 (HELP-5111)', function () {
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*'              => Http::response(['message' => 'upstream timeout'], 504),
    ]);
    $wixUser = wixChannel($this->customer);
    $wixUser->update(['data' => ['catalog_version' => 'V1_CATALOG', 'catalog_version_checked_at' => now()->subDays(2)->toIso8601String()]]);

    expect($wixUser->fresh()->getCatalogVersion())->toBe(WixCatalogVersionEnum::V1)
        ->and($wixUser->fresh()->data['catalog_version'])->toBe('V1_CATALOG')
        ->and(now()->diffInMinutes($wixUser->fresh()->data['catalog_version_checked_at']))->toBeLessThan(1);
});

test('a Wix price edit sends the price only, and an edited title only the name, never the merchant\'s description (PRE-171)', function () {
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'                 => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/stores/v3/provision/version'  => Http::response(['catalogVersion' => 'V3_CATALOG']),
        '*/stores/v3/products/*'         => Http::response(['product' => ['id' => 'wix-product', 'revision' => '7', 'variantsInfo' => ['variants' => [['id' => 'wix-variant']]]]]),
    ]);
    $wixUser   = wixChannel($this->customer);
    $portfolio = StorePortfolio::make()->action($wixUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['platform_product_id' => 'wix-product']);

    $patches = fn () => collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn ($request) => $request->method() === 'PATCH')->values();

    UpdateAndUploadRetinaPortfolioToCurrentChannel::make()->handle($portfolio->fresh(), ['pricing_type' => 'fixed', 'pricing_value' => 2]);

    $product = $patches()->last()['product'];
    expect($product)->not->toHaveKeys(['name', 'plainDescription'])
        ->and($product['variantsInfo']['variants'][0]['price']['actualPrice']['amount'] ?? $product['variantsInfo']['variants'][0]['price'])->not->toBeNull();

    UpdateAndUploadRetinaPortfolioToCurrentChannel::make()->handle($portfolio->fresh(), ['customer_product_name' => 'New title', 'customer_description' => $portfolio->fresh()->customer_description]);

    $product = $patches()->last()['product'];
    expect($product['name'])->toBe('New title')
        ->and($product)->not->toHaveKey('plainDescription');
});

test('the Wix stock sweep loads the products of a channel in one go, and sends and queues what loading them one by one did', function () {
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'                    => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/apps/v1/instance'                => Http::response(['instance' => ['instanceId' => 'instance']]),
        '*/stores/v3/provision/version'     => Http::response(['catalogVersion' => 'V3_CATALOG']),
        '*/stores/v3/inventory-items/search' => Http::response(['inventoryItems' => [['id' => 'wix-inventory', 'revision' => '3']]]),
        '*'                                 => Http::response([]),
    ]);

    $family   = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $products = collect([$this->product])->concat(collect(range(1, 6))->map(fn () => StoreProduct::make()->action($family, array_merge(Product::factory()->definition(), [
        'trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]],
        'price'       => 50,
    ]))));

    $sweep = function (array $cases) use ($products) {
        $channel = wixChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()))->customerSalesChannel;

        foreach ($cases as $index => $case) {
            $portfolio = StorePortfolio::make()->action($channel, $products[$index], []);
            Portfolio::whereKey($portfolio->id)->update([
                'platform_product_id'   => "wix-$index",
                'platform_status'       => true,
                'stock_last_updated_at' => $case === 'never sent' ? null : now()->subHour(),
            ]);
            Product::withTrashed()->whereKey($products[$index]->id)->update([
                'available_quantity'            => 10 + $index,
                'is_for_sale'                   => true,
                'available_quantity_updated_at' => $case === 'unchanged' ? now()->subDay() : now()->subMinute(),
                'deleted_at'                    => $case === 'deleted product' ? now() : null,
            ]);
        }

        $due = Portfolio::where('customer_sales_channel_id', $channel->id)
            ->whereNotNull('platform_product_id')
            ->where('item_type', 'Product')
            ->where('platform_status', true)
            ->get()
            ->filter(fn (Portfolio $portfolio) => !$portfolio->stock_last_updated_at
                || !$portfolio->item->available_quantity_updated_at
                || $portfolio->item->available_quantity_updated_at->gt($portfolio->stock_last_updated_at))
            ->values();
        $expectedJobs  = $due->slice(1)->map(fn (Portfolio $portfolio) => serialize(UpdateInventoryWix::makeJob($portfolio)))->values()->all();
        $expectedFirst = [$due->first()->platform_product_id, 99];

        $firstProductId = $due->first()->item_id;
        $changed        = false;
        DB::listen(function (QueryExecuted $query) use (&$changed, $firstProductId) {
            if (!$changed && str_contains($query->sql, 'from "products"')) {
                $changed = true;
                Product::withTrashed()->whereKey($firstProductId)->update(['available_quantity' => 99]);
            }
        });

        Queue::fake();
        $requestsBefore = count(Http::recorded());
        DB::flushQueryLog();
        DB::enableQueryLog();
        UpdateInventoryInWixPortfolio::run($channel);
        $productQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "products"'))->count();
        DB::disableQueryLog();

        $jobs = Queue::pushed(JobDecorator::class, fn (JobDecorator $job) => $job->decorates(UpdateInventoryWix::class))->map(function (JobDecorator $job) {
            $queued = clone $job;
            $queued->delay(null);

            return serialize($queued);
        })->values()->all();
        $requests = collect(Http::recorded())->slice($requestsBefore)->map(fn (array $pair) => $pair[0]);
        $sent     = [
            $requests->filter(fn ($request) => str_contains($request->url(), '/inventory-items/search'))->map(fn ($request) => $request['search']['filter']['productId']['$eq'])->sole(),
            $requests->filter(fn ($request) => $request->method() === 'PATCH')->map(fn ($request) => $request['inventoryItem']['quantity'])->sole(),
        ];

        expect($jobs)->toBe($expectedJobs)
            ->and($sent)->toBe($expectedFirst);

        return ['jobs' => count($jobs), 'product queries' => $productQueries];
    };

    $small = $sweep(['changed', 'changed']);
    $large = $sweep(['changed', 'unchanged', 'never sent', 'deleted product', 'never sent', 'changed', 'changed']);

    expect($small['jobs'])->toBe(1)
        ->and($large['jobs'])->toBe(5)
        ->and($small['product queries'])->toBe(2)
        ->and($large['product queries'])->toBe(2);
});

test('a refused Wix stock push says why, waits a day, and only a product Wix answers as gone leaves the sweep (INI-793)', function () {
    $answers = ['search' => [['message' => 'Permission denied'], 403], 'product' => [[], 500], 'instance' => [['instance' => ['instanceId' => 'instance']], 200]];

    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'                     => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/apps/v1/instance'                 => function () use (&$answers) {
            return Http::response(...$answers['instance']);
        },
        '*/stores/v3/provision/version'      => Http::response(['catalogVersion' => 'V3_CATALOG']),
        '*/stores/v3/inventory-items/search' => function () use (&$answers) {
            return Http::response(...$answers['search']);
        },
        '*/stores/v3/products/*'             => function () use (&$answers) {
            return Http::response(...$answers['product']);
        },
        '*'                                  => Http::response([]),
    ]);

    $channel   = wixChannel($this->customer)->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    Portfolio::whereKey($portfolio->id)->update(['platform_product_id' => 'wix-gone', 'platform_status' => true, 'exist_in_platform' => true]);
    Product::whereKey($this->product->id)->update(['available_quantity' => 10, 'is_for_sale' => true, 'available_quantity_updated_at' => now()->subDays(2)]);
    $portfolio->refresh();

    $lastResponse = fn () => \App\Models\Dropshipping\PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->latest('id')->firstOrFail()->response;
    $isDue        = fn () => UpdateInventoryInWixPortfolio::make()->checkIfApplicable($portfolio->fresh());

    UpdateInventoryWix::run($portfolio);

    expect($lastResponse())->toBe('E1: Wix inventory search failed: Permission denied')
        ->and($portfolio->fresh()->platform_status)->toBeTrue()
        ->and($isDue())->toBeFalse();

    Portfolio::whereKey($portfolio->id)->update(['stock_last_fail_updated_at' => now()->subHours(25)]);
    expect($isDue())->toBeTrue();

    Portfolio::whereKey($portfolio->id)->update(['stock_last_fail_updated_at' => now()->subHour(), 'stock_last_updated_at' => now()->subHours(3)]);
    expect($isDue())->toBeFalse();

    Product::whereKey($this->product->id)->update(['available_quantity_updated_at' => now()->subMinute()]);
    expect($isDue())->toBeTrue();

    Product::whereKey($this->product->id)->update(['available_quantity_updated_at' => now()->subHours(2), 'available_quantity' => 0]);
    Portfolio::whereKey($portfolio->id)->update(['last_stock_value' => 4]);
    expect($isDue())->toBeTrue();
    Product::whereKey($this->product->id)->update(['available_quantity' => 3]);
    expect($isDue())->toBeTrue();
    Product::whereKey($this->product->id)->update(['available_quantity' => 10]);
    expect($isDue())->toBeFalse();
    Product::whereKey($this->product->id)->update(['is_for_sale' => false]);
    expect($isDue())->toBeTrue();
    Product::whereKey($this->product->id)->update(['is_for_sale' => true]);

    $answers['search'] = [['inventoryItems' => []], 200];
    UpdateInventoryWix::run($portfolio->fresh());

    expect($lastResponse())->toBe('E1: Wix inventory item not found for product wix-gone')
        ->and($portfolio->fresh()->platform_status)->toBeTrue();

    $answers['product'] = [['message' => 'Product not found'], 404];
    UpdateInventoryWix::run($portfolio->fresh());

    expect($portfolio->fresh()->platform_status)->toBeFalse()
        ->and($portfolio->fresh()->exist_in_platform)->toBeFalse()
        ->and($portfolio->fresh()->errors_response)->toBe(['message' => UpdateInventoryWix::GONE_MESSAGE]);
});

test('a Wix product without an inventory item gets one with our stock, unless it has several variants (PRE-240)', function () {
    $variants = [];

    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'                     => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/stores/v3/provision/version'      => Http::response(['catalogVersion' => 'V3_CATALOG']),
        '*/stores/v3/inventory-items/search' => Http::response(['inventoryItems' => []]),
        '*/stores/v3/inventory-items'        => Http::response(['inventoryItem' => ['id' => 'wix-inventory']]),
        '*/stores/v3/products/*'             => function () use (&$variants) {
            return Http::response(['product' => ['id' => 'wix-hidden', 'visible' => false, 'variantsInfo' => ['variants' => $variants]]]);
        },
    ]);
    Http::preventStrayRequests();

    $channel   = wixChannel($this->customer)->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    Portfolio::whereKey($portfolio->id)->update(['platform_product_id' => 'wix-hidden', 'platform_status' => true, 'exist_in_platform' => true]);
    Product::whereKey($this->product->id)->update(['available_quantity' => 10, 'is_for_sale' => true]);

    $created = fn () => Http::recorded(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/stores/v3/inventory-items'));

    $variants = [['id' => 'wix-small'], ['id' => 'wix-large']];
    UpdateInventoryWix::run($portfolio->fresh());

    expect($created())->toHaveCount(0)
        ->and($portfolio->fresh()->last_stock_value)->toBeNull()
        ->and($portfolio->fresh()->platform_status)->toBeTrue();

    $variants = [['id' => 'wix-variant']];
    UpdateInventoryWix::run($portfolio->fresh());

    expect($created())->toHaveCount(1)
        ->and($created()->first()[0]->data())->toBe(['inventoryItem' => ['productId' => 'wix-hidden', 'variantId' => 'wix-variant', 'quantity' => 10]])
        ->and((int) $portfolio->fresh()->last_stock_value)->toBe(10)
        ->and($portfolio->fresh()->stock_last_updated_at)->not->toBeNull();
});

test('a Wix stock push never sends more than Wix accepts (PRE-240)', function () {
    $channel   = wixChannel($this->customer)->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $sent      = function (int $available) use ($portfolio): int {
        Product::whereKey($this->product->id)->update(['available_quantity' => $available, 'is_for_sale' => true]);

        return UpdateInventoryWix::make()->wixStockLevel($portfolio->fresh());
    };

    expect($sent(110231))->toBe(99999)
        ->and($sent(99999))->toBe(99999)
        ->and($sent(10))->toBe(10);

    $channel->update(['max_quantity_advertise' => 50]);
    expect($sent(110231))->toBe(50);
});

test('an external Wix shop never sends more stock than Wix accepts, on either catalogue (PRE-240)', function (string $catalogVersion, string $quantityPath) {
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'                     => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/stores/v3/inventory-items/search' => Http::response(['inventoryItems' => [['id' => 'wix-inventory', 'revision' => '3']]]),
        '*/stores/v2/inventoryItems/query'   => Http::response(['inventoryItems' => [['id' => 'wix-inventory']]]),
        '*/wix-inventory'                    => Http::response(['inventoryItem' => ['id' => 'wix-inventory']]),
    ]);
    Http::preventStrayRequests();

    $wixUser = wixChannel($this->customer);
    $wixUser->forceFill(['data' => ['external_shop_catalog_version' => $catalogVersion]])->saveQuietly();

    $sent = function (int $quantity) use ($wixUser, $quantityPath) {
        $result = UpdateWixProductInventoryQuantity::make()->setWixProductInventory($wixUser, 'wix-product', ['wix-variant' => $quantity]);

        expect($result)->not->toHaveKey('message');

        return data_get(Http::recorded(fn ($request) => $request->method() === 'PATCH')->last()[0]->data(), $quantityPath);
    };

    expect($sent(351297))->toBe(99999)
        ->and($sent(12))->toBe(12);
})->with([
    'V3' => ['V3_CATALOG', 'inventoryItem.quantity'],
    'V1' => ['V1_CATALOG', 'inventoryItem.variants.0.quantity'],
]);

test('a stock push an external Wix shop does not answer in time is sent again, and only a second refusal is reported', function (int $failures, int $reports) {
    \Illuminate\Support\Sleep::fake();
    $this->product->updateQuietly(['marketplace_id' => 'wix-variant', 'marketplace_second_id' => 'wix-product', 'state' => \App\Enums\Catalogue\Product\ProductStateEnum::ACTIVE, 'available_quantity' => 7]);
    wixChannel($this->customer)->forceFill(['external_shop_id' => $this->shop->id, 'data' => ['external_shop_catalog_version' => 'V3_CATALOG']])->saveQuietly();

    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'                     => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/stores/v3/inventory-items/search' => function () use (&$failures) {
            return $failures-- > 0 ? Http::response(['message' => 'deadline exceeded'], 504) : Http::response(['inventoryItems' => [['id' => 'wix-inventory', 'revision' => '3']]]);
        },
        '*/wix-inventory'                    => Http::response(['inventoryItem' => ['id' => 'wix-inventory']]),
    ]);
    \Sentry\Laravel\Facade::spy();
    app()->detectEnvironment(fn () => 'production');

    try {
        UpdateWixProductInventoryQuantity::make()->handle($this->product->refresh());
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    $reports ? \Sentry\Laravel\Facade::shouldHaveReceived('withScope')->once() : \Sentry\Laravel\Facade::shouldNotHaveReceived('withScope');
    expect(Http::recorded(fn ($request) => $request->method() === 'PATCH'))->toHaveCount(1 - $reports);
})->with(['once' => [1, 0], 'twice' => [2, 1]]);

test('a Wix channel whose connection check fails is skipped, and marked as not connected only after three days of failures while other channels answer (INI-793)', function () {
    Queue::fake();
    $failing = [];

    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'     => fn ($request) => Http::response(['access_token' => $request['instance_id'], 'expires_in' => 3600]),
        '*/apps/v1/instance' => function ($request) use (&$failing) {
            return in_array('*', $failing) || in_array($request->header('Authorization')[0], $failing)
                ? Http::response(['message' => 'App is not installed on this site'], 404)
                : Http::response(['instance' => ['instanceId' => 'instance']]);
        },
        '*'                  => Http::response([]),
    ]);

    $wixUser = wixChannel($this->customer);
    $channel = $wixUser->customerSalesChannel;
    $channel->update(['platform_status' => true, 'stock_update' => true]);
    wixChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()))->customerSalesChannel->update(['platform_status' => true, 'stock_update' => true]);

    $failingFor = function (int $days, int $lastHoursAgo = 2) use ($channel) {
        $settings = $channel->refresh()->settings;
        data_set($settings, 'stock_update.connection_failing', ['since' => now()->subDays($days)->toIso8601String(), 'last' => now()->subHours($lastHoursAgo)->toIso8601String(), 'reason' => 'earlier']);
        $channel->update(['settings' => $settings]);
        \App\Models\Dropshipping\CustomerSalesChannel::query()->update(['ban_stock_update_util' => null]);
    };

    $failing = [$wixUser->wix_instance_id];
    UpdateInventoryInWixPortfolio::run();
    $channel->refresh();

    expect($channel->platform_status)->toBeTrue()
        ->and(Arr::get($channel->settings, 'stock_update.connection_failing.reason'))->toBe('App is not installed on this site');

    $failing = [];
    $channel->update(['ban_stock_update_util' => null]);
    UpdateInventoryInWixPortfolio::run();

    expect(Arr::has($channel->refresh()->settings, 'stock_update.connection_failing'))->toBeFalse();

    $failing = [$wixUser->wix_instance_id];
    $failingFor(4, 48);
    UpdateInventoryInWixPortfolio::run();

    expect($channel->refresh()->platform_status)->toBeTrue()
        ->and(\Illuminate\Support\Carbon::parse(Arr::get($channel->settings, 'stock_update.connection_failing.since'))->gt(now()->subMinute()))->toBeTrue();

    $failingFor(4);
    UpdateInventoryInWixPortfolio::run($channel);
    expect($channel->refresh()->platform_status)->toBeTrue();

    $failing = ['*'];
    $failingFor(4);
    UpdateInventoryInWixPortfolio::run();
    expect($channel->refresh()->platform_status)->toBeTrue();

    $failing = [$wixUser->wix_instance_id];
    $failingFor(4);
    UpdateInventoryInWixPortfolio::run();
    $channel->refresh();

    expect($channel->platform_status)->toBeFalse()
        ->and($channel->state)->toBe(\App\Enums\Dropshipping\CustomerSalesChannelStateEnum::NOT_READY)
        ->and(Arr::get($channel->settings, 'wix.not_ready_reason'))->toBe('App is not installed on this site')
        ->and(Arr::has($channel->settings, 'stock_update.connection_failing'))->toBeFalse();
});

test('a Wix listing that is always refused while its stock is below the last accepted quantity is sent once a day, and a live one is sent at once after a passing fault (INI-793)', function () {
    Http::swap(new HttpFactory());
    Http::fake([
        '*/oauth2/token'                     => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/stores/v3/provision/version'      => Http::response(['catalogVersion' => 'V3_CATALOG']),
        '*/stores/v3/inventory-items/search' => Http::response(['message' => 'Permission denied'], 403),
        '*'                                  => Http::response([]),
    ]);

    $portfolio = StorePortfolio::make()->action(wixChannel($this->customer)->customerSalesChannel, $this->product, []);
    Portfolio::whereKey($portfolio->id)->update(['platform_product_id' => 'wix-refused', 'platform_status' => true, 'last_stock_value' => 902, 'stock_last_updated_at' => now()->subDays(50)]);
    Product::whereKey($this->product->id)->update(['available_quantity' => 18, 'is_for_sale' => true, 'available_quantity_updated_at' => now()->subDay()]);

    $pushes = pushesPerDayOfRefusedListing(
        $portfolio,
        2,
        fn (Portfolio $portfolio) => UpdateInventoryInWixPortfolio::make()->checkIfApplicable($portfolio),
        fn (Portfolio $portfolio) => UpdateInventoryWix::run($portfolio)
    );

    expect($pushes[0])->toBeGreaterThan(3)->toBeLessThan(12)
        ->and(max(array_slice($pushes, 1)))->toBeLessThanOrEqual(2)
        ->and(array_sum(array_slice($pushes, 1)))->toBeLessThanOrEqual(5);
});
