<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 11 Jul 2024 12:16:20 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Retina\Dropshipping\CreateRetinaDropshippingCustomerSalesChannel;
use App\Actions\Catalogue\Product\SyncProductOrgStocksFromTradeUnits;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Dropshipping\Bundle\StoreBundle;
use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\CustomerClient\UpdateCustomerClient;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannelPostActions;
use App\Actions\Dropshipping\CustomerSalesChannel\ReopenCustomerSalesChannelPostActions;
use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\SyncCustomerSalesChannelPortfolios;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetShopifyProducts;
use App\Actions\Dropshipping\Shopify\FulfilmentService\AdoptShopifyFulfilmentService;
use App\Actions\Dropshipping\Shopify\FulfilmentService\GetFulfilmentServiceName;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackFulfillmentOrderNotification;
use App\Actions\Dropshipping\Shopify\Product\BulkUpdateShopifyPortfolio;
use App\Actions\Dropshipping\Shopify\Product\StoreShopifyLocationToProductVariant;
use App\Actions\Dropshipping\Shopify\Product\CreateNewBulkPortfoliosToShopify;
use App\Actions\Dropshipping\Shopify\Product\StoreNewProductToCurrentShopify;
use App\Actions\Maintenance\Dropshipping\RepairShopifyChannelReconnects;
use App\Actions\Dropshipping\ShopifyUser\StoreShopifyUser;
use App\Actions\Dropshipping\ShopifyUser\ClaimShopifyUser;
use App\Actions\Dropshipping\Shopify\Webhook\SetupShopifyAccount;
use App\Actions\Dropshipping\Shopify\CheckShopifyChannel;
use App\Actions\Dropshipping\Shopify\FulfilmentService\StoreFulfilmentService;
use App\Actions\Pupil\Chat\GetPupilChatShop;
use App\Actions\Pupil\Chat\StorePupilChatSession;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Models\CRM\WebUser;
use Lorisleiva\Actions\ActionRequest;
use Osiset\ShopifyApp\Actions\AuthenticateShop;
use Osiset\ShopifyApp\Actions\VerifyThemeSupport;
use Osiset\ShopifyApp\Messaging\Events\AppInstalledEvent;
use Osiset\ShopifyApp\Objects\Values\ShopId;
use Symfony\Component\HttpKernel\Exception\HttpException;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dropshipping\PlatformOutboundGuard;
use App\Actions\Dropshipping\Portfolio\MatchBulkPortfoliosToPlatform;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\RetrieveShopifyAssignedOrders;
use App\Actions\Dropshipping\Shopify\Product\CheckShopifyPortfolio;
use App\Actions\Dropshipping\Shopify\Product\DeactivateShopifyProduct;
use App\Actions\Dropshipping\Shopify\Product\StoreShopifyProductVariant;
use App\Actions\Dropshipping\Shopify\Product\UpdateShopifyProduct;
use App\Actions\Dropshipping\Shopify\Product\UpdateShopifyProductDimensions;
use App\Actions\Dropshipping\Shopify\Product\UpdateShopifyProductVariant;
use App\Actions\Dropshipping\Shopify\Product\SetShopifyPortfolioPriceManagement;
use App\Actions\Retina\Shopify\SetRetinaShopifyPortfoliosPriceManagement;
use App\Actions\Dropshipping\Shopify\WithShopifyPortfolioMatching;
use App\Actions\Retina\Dropshipping\Portfolio\UnlinkRetinaPortfolio;
use App\Actions\Retina\Dropshipping\Portfolio\RetranslateRetinaPortfolios;
use App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioToCurrentChannel;
use App\Actions\Retina\Platform\EditRetinaCustomerSalesChannel;
use App\Models\Helpers\Language;
use App\Actions\CRM\WebUser\StoreWebUser;
use App\Actions\Dropshipping\Shopify\Product\AdoptShopifyProductVariant;
use App\Actions\Dropshipping\Shopify\Product\MatchPortfolioToCurrentShopifyProduct;
use App\Actions\Dropshipping\Shopify\Product\RepairShopifyPortfolioConnections;
use App\Actions\Dropshipping\Shopify\Product\GetShopifyCatalogueSnapshot;
use App\Actions\Dropshipping\Shopify\Product\LinkShopifyPortfolio;
use App\Actions\Dropshipping\Shopify\Product\UpdateShopifyInventory;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Dropshipping\PlatformPortfolioLogs;
use App\Helpers\PlatformResponseFormatter;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\ShopifyUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Actions\Web\Website\LaunchWebsite;
use App\Actions\Web\Website\UI\DetectWebsiteFromDomain;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Models\Helpers\Address;
use App\Models\Ordering\Transaction;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Models\Ordering\Order;
use App\Actions\CRM\Customer\UpdateCustomerAddress;
use App\Models\Dropshipping\Platform;
use Tests\Support\ShopifyFake;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Facades\Config;
use Inertia\Testing\AssertableInertia;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use App\Actions\Dropshipping\Shopify\Product\SaveShopifyProductData;
use App\Actions\Maintenance\Dropshipping\RepairPortfoliosBorrowedSku;
use App\Actions\Dropshipping\Shopify\Product\StoreShopifyProduct;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDB();
});

afterEach(function () {
    expect(ShopifyFake::$stray)->toBe([]);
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

    $this->shop = UpdateShop::make()->action($this->shop, ['state' => ShopStateEnum::OPEN, 'channel_languages' => false]);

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


test('create shopify channel', function () {
    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first();


    expect($this->customer->customerSalesChannels()->count())->toBe(0);
    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $platform,
        [
            'reference' => 'test_shopify_reference'
        ]
    );


    $customer = $customerSalesChannel->customer;
    expect($customer->customerSalesChannels()->first())->toBeInstanceOf(CustomerSalesChannel::class);


    return $customerSalesChannel;
});

test('channel platform user survives eager loading', function (CustomerSalesChannel $customerSalesChannel) {
    $customerSalesChannel->user()->associate($customerSalesChannel->customer)->save();

    $eager = CustomerSalesChannel::with('user')->find($customerSalesChannel->id);

    expect($eager->user?->id)->toBe($customerSalesChannel->customer->id);
})->depends('create shopify channel');

test('create customer client', function (CustomerSalesChannel $customerSalesChannel) {
    $customerClient = StoreCustomerClient::make()->action($customerSalesChannel, CustomerClient::factory()->definition());
    expect($customerClient)->toBeInstanceOf(CustomerClient::class);

    return $customerClient;
})->depends('create shopify channel');

test('update customer client', function ($customerClient) {
    $customerClient = UpdateCustomerClient::make()->action($customerClient, ['reference' => '001']);
    expect($customerClient->reference)->toBe('001');
    return $customerClient;
})->depends('create customer client');

test('add product to customer portfolio', function (CustomerClient $customerClient) {
    $dropshippingCustomerPortfolio = StorePortfolio::make()->action(
        $customerClient->salesChannel,
        $this->product,
        [
        ]
    );
    expect($dropshippingCustomerPortfolio)->toBeInstanceOf(Portfolio::class);

    return $dropshippingCustomerPortfolio;
})->depends('update customer client');

test('bulk portfolio upload dispatches one job per portfolio', function (Portfolio $portfolio) {
    Queue::fake();
    $portfolio->update(['status' => true, 'platform_status' => false]);

    CreateNewBulkPortfoliosToShopify::make()->handle(
        $portfolio->customerSalesChannel,
        ['portfolios' => [$portfolio->id]]
    );

    StoreNewProductToCurrentShopify::assertPushedOn('shopify');
    expect(CreateNewBulkPortfoliosToShopify::uploadQueue(CreateNewBulkPortfoliosToShopify::BULK_QUEUE_THRESHOLD))->toBe('shopify')
        ->and(CreateNewBulkPortfoliosToShopify::uploadQueue(CreateNewBulkPortfoliosToShopify::BULK_QUEUE_THRESHOLD + 1))->toBe('shopify-bulk');
})->depends('add product to customer portfolio');

test('a shopify store is only reported missing when shopify says it does not exist, not when it throttles the check', function () {
    \Illuminate\Support\Facades\Http::fake([
        'real-store.myshopify.com/meta.json'      => \Illuminate\Support\Facades\Http::response(['myshopify_domain' => 'real-store.myshopify.com']),
        'throttled-store.myshopify.com/meta.json' => \Illuminate\Support\Facades\Http::response('', 429),
        'missing-store.myshopify.com/meta.json'   => \Illuminate\Support\Facades\Http::response('', 404),
        'offline-store.myshopify.com/meta.json'   => fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'),
    ]);

    expect(StoreShopifyUser::shopifyShopIsMissing('real-store'))->toBeFalse()
        ->and(StoreShopifyUser::shopifyShopIsMissing('throttled-store'))->toBeFalse()
        ->and(StoreShopifyUser::shopifyShopIsMissing('offline-store'))->toBeFalse()
        ->and(StoreShopifyUser::shopifyShopIsMissing('missing-store'))->toBeTrue();
});

test('a shopify store typed by its name is connected under its permanent handle, on the row the install is written to', function () {
    \Illuminate\Support\Facades\Http::fake([
        'mabrajoyas.myshopify.com/meta.json'  => \Illuminate\Support\Facades\Http::response(['myshopify_domain' => 'hekqes-nt.myshopify.com', 'name' => 'Mabrajoyas']),
        'unreachable.myshopify.com/meta.json' => \Illuminate\Support\Facades\Http::response('', 404),
    ]);

    expect(StoreShopifyUser::make()->permanentHandle('mabrajoyas'))->toBe('hekqes-nt')
        ->and(StoreShopifyUser::make()->permanentHandle('unreachable'))->toBe('unreachable');

    $customer = createCustomer($this->shop);
    $waiting  = \App\Models\Dropshipping\ShopifyUser::create([
        'group_id'        => $customer->group_id,
        'organisation_id' => $customer->organisation_id,
        'platform_id'     => \App\Models\Dropshipping\Platform::where('type', \App\Enums\Ordering\Platform\PlatformTypeEnum::SHOPIFY->value)->first()->id,
        'name'            => 'hekqes-nt.myshopify.com',
        'username'        => 'abcd',
        'password'        => 'shpat_installed_token',
    ]);

    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => StoreShopifyUser::make()->permanentHandle('mabrajoyas')]);

    expect($shopifyUser->id)->toBe($waiting->id)
        ->and($shopifyUser->customer_id)->toBe($customer->id)
        ->and($shopifyUser->password)->toBe('shpat_installed_token')
        ->and($shopifyUser->customerSalesChannel->reference)->toBe('hekqes-nt');

    $retry = StoreShopifyUser::make()->handle($customer, ['name' => 'hekqes-nt']);

    expect($retry->id)->toBe($waiting->id)
        ->and($customer->customerSalesChannels()->where('reference', 'hekqes-nt')->count())->toBe(1);
});

function shopifyInstallCompletes(bool $completes, int $shopifyUserId): void
{
    $shopId = ShopId::fromNative($shopifyUserId);
    app()->instance(AuthenticateShop::class, Mockery::mock(AuthenticateShop::class, function ($mock) use ($completes, $shopId) {
        $mock->shouldReceive('__invoke')->andReturn($completes
            ? [['completed' => true, 'url' => null, 'shop_id' => $shopId], true]
            : [['completed' => false, 'url' => 'https://store.myshopify.com/admin/oauth/authorize', 'shop_id' => $shopId], false]);
    }));
}

function signedShopifyCallback(string $shopDomain, ?int $timestamp = null, string $code = 'x'): string
{
    $query = ['code' => $code, 'shop' => $shopDomain, 'timestamp' => (string) ($timestamp ?? now()->timestamp)];
    ksort($query);
    $query['hmac'] = hash_hmac('sha256', urldecode(http_build_query($query)), config('shopify-app.api_secret'));

    return route('pupil.authenticate', $query);
}

function waitingShopifyUser(Customer $customer, string $name, string $password, ?int $customerId = null): ShopifyUser
{
    return ShopifyUser::create([
        'group_id'        => $customer->group_id,
        'organisation_id' => $customer->organisation_id,
        'platform_id'     => Platform::where('type', PlatformTypeEnum::SHOPIFY->value)->first()->id,
        'customer_id'     => $customerId,
        'name'            => $name,
        'username'        => Str::random(8),
        'password'        => $password,
    ]);
}

test('a shopify install that loses the race to create its store row is tried once more on the row of the one that won, and is never taken for a success by itself', function () {
    LaunchWebsite::make()->action(createWebsite($this->shop));
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    waitingShopifyUser($customer, 'raced-store.myshopify.com', 'shpat_merchant_token');
    Config::set('shopify-app.api_secret', 'test-secret');

    $race = new Illuminate\Database\UniqueConstraintViolationException('pgsql', 'insert into shopify_users', [], new Exception('shopify_users_email_unique'));
    $secondTry = fn (array $answer) => app()->instance(AuthenticateShop::class, Mockery::mock(AuthenticateShop::class, function ($mock) use ($race, $answer) {
        $mock->shouldReceive('__invoke')->once()->ordered()->andThrow($race);
        $mock->shouldReceive('__invoke')->once()->ordered()->andReturn($answer);
    }));

    $secondTry([['completed' => false, 'url' => null, 'shop_id' => null], false]);
    $this->get(signedShopifyCallback('raced-store.myshopify.com'))->assertServerError();

    $secondTry([['completed' => true, 'url' => null, 'shop_id' => ShopId::fromNative(1)], true]);
    $this->get(signedShopifyCallback('raced-store.myshopify.com'))
        ->assertRedirect()
        ->assertRedirectContains('raced-store.myshopify.com');
});

test('opening the app on a store installed before a scope was added sends it back through oauth for the missing scope (INI-190)', function () {
    expect(Route::getRoutes()->getByName('pupil.home')->gatherMiddleware())->toContain('verify.shopify', 'verify.scopes');
});

test('a merchant opens the app while shopify refuses to tell our permissions, and the next visit asks again', function (Closure $refusal) {
    $shopifyUser = shopifyProductChannel($this, 'refused-scopes-'.Str::lower(Str::random(6)));
    Config::set('shopify-app.api_scopes', 'read_products,write_products');
    $this->actingAs($shopifyUser, 'pupil');
    $visit = fn () => app(\Osiset\ShopifyApp\Http\Middleware\VerifyScopes::class)->handle(Request::create('/'), fn () => response('app'));
    $scopes = fn (string ...$handles) => ShopifyFake::graphql(['currentAppInstallation' => ['accessScopes' => array_map(fn (string $handle) => ['handle' => $handle], $handles)]]);

    ShopifyFake::fake(['currentAppInstallation' => $refusal]);
    expect($visit()->getContent())->toBe('app');

    ShopifyFake::fake(['currentAppInstallation' => $scopes('read_products')]);
    expect($visit()->isRedirect())->toBeTrue()
        ->and(ShopifyFake::calls('currentAppInstallation'))->toHaveCount(1);

    ShopifyFake::fake(['currentAppInstallation' => $scopes('read_products', 'write_products')]);
    expect($visit()->getContent())->toBe('app')
        ->and($visit()->getContent())->toBe('app')
        ->and(ShopifyFake::calls('currentAppInstallation'))->toHaveCount(1);
})->with([
    'http 401'      => [fn () => Http::response(['errors' => 'Invalid token'], 401)],
    'graphql error' => [fn () => ShopifyFake::graphql([], [['message' => 'Throttled']])],
]);

test('a store that approves the app again loses the retina notice at once and is picked up by the next frequent delivery profile run (INI-190)', function () {
    LaunchWebsite::make()->action(createWebsite($this->shop));
    $customer    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $domain      = 'reapproved-'.Str::lower(Str::random(6)).'.myshopify.com';
    $shopifyUser = waitingShopifyUser($customer, $domain, 'shpat_merchant_token');
    $shopifyUser->update(['data' => ['delivery_profile' => ['checked_at' => now()->toIso8601String(), 'missing_shipping_scope' => true]]]);
    Config::set('shopify-app.api_secret', 'test-secret');
    app()->instance(AuthenticateShop::class, Mockery::mock(AuthenticateShop::class, function ($mock) {
        $mock->shouldReceive('__invoke')->once()->andReturn([[], true]);
    }));

    $this->get(signedShopifyCallback($domain))->assertRedirect();

    expect($shopifyUser->refresh()->data['delivery_profile'])->toBe(['missing_shipping_scope' => false]);
});

test('typing the name of a store installed by someone else neither links it nor touches its token, it only sends the customer to shopify', function () {
    Http::fake(['*' => Http::response(['myshopify_domain' => 'installed-store.myshopify.com'])]);
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    actingAs(StoreWebUser::make()->action($customer, ['username' => 'claimer-'.Str::random(6), 'email' => Str::random(6).'@testmail.com', 'password' => 'test']), 'retina');
    $installed = waitingShopifyUser($customer, 'installed-store.myshopify.com', 'shpat_merchant_token');
    $channels  = $customer->customerSalesChannels()->count();

    $url = $this->postJson(route('retina.dropshipping.platform.shopify_user.store'), ['name' => 'installed-store'])->assertOk()->getContent();

    $installed->refresh();
    expect($url)->toStartWith(route('pupil.authenticate'))->toContain('shop=installed-store.myshopify.com')->toContain('claim=')
        ->and($installed->customer_id)->toBeNull()
        ->and($installed->password)->toBe('shpat_merchant_token')
        ->and($customer->customerSalesChannels()->count())->toBe($channels);
});

test('a store another customer owns is refused even when typed with capitals, instead of getting a second row for it', function () {
    Http::fake(['*/meta.json' => Http::response('', 404), '*' => Http::response('ok')]);
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    $owner    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    waitingShopifyUser($owner, 'perfume.myshopify.com', 'shpat_owner', $owner->id);
    actingAs(StoreWebUser::make()->action($customer, ['username' => 'typer-'.Str::random(6), 'email' => Str::random(6).'@testmail.com', 'password' => 'test']), 'retina');

    $this->postJson(route('retina.dropshipping.platform.shopify_user.store'), ['name' => 'Perfume'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'This Shopify store is already connected to another account. If that account is yours, log in to it, or close its Shopify channel there and connect the store again here. If it is not yours, please contact us.');
});

test('a store is linked only when the customer who asked for it completes shopify oauth and comes back logged in as themselves', function () {
    $website  = LaunchWebsite::make()->action(createWebsite($this->shop));
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $other    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $row      = waitingShopifyUser($customer, 'proven-store.myshopify.com', 'shpat_merchant_token');
    $otherChannels = $other->customerSalesChannels()->count();
    Config::set('shopify-app.api_secret', 'test-secret');

    shopifyInstallCompletes(true, $row->id);
    $this->get(signedShopifyCallback('proven-store.myshopify.com'))->assertRedirectContains('/');
    expect($row->fresh()->customer_id)->toBeNull();

    $claimUrl = ClaimShopifyUser::make()->authenticateUrl($customer, 'proven-store.myshopify.com');
    parse_str(parse_url($claimUrl, PHP_URL_QUERY), $claimQuery);

    shopifyInstallCompletes(false, $row->id);
    $this->get($claimUrl)->assertOk();

    shopifyInstallCompletes(true, $row->id);
    $proofUrl = $this->get(signedShopifyCallback('proven-store.myshopify.com', code: 'second-install'))->assertRedirect()->headers->get('Location');

    expect($proofUrl)->toStartWith('https://'.$website->domain.'/app/dropshipping/platform/shopify-user/claim?proof=')
        ->and($row->fresh()->customer_id)->toBeNull();

    Queue::fake();
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($website);
    CheckShopifyChannel::mock()->shouldReceive('handle')->andReturnUsing(fn ($channel) => $channel);
    AdoptShopifyFulfilmentService::mock()->shouldReceive('handle')->andReturn([false, 'No earlier aiku fulfilment service on the store to adopt']);
    StoreFulfilmentService::mock()->shouldReceive('handle');

    actingAs(StoreWebUser::make()->action($other, ['username' => 'other-'.Str::random(6), 'email' => Str::random(6).'@testmail.com', 'password' => 'test']), 'retina');
    $this->get($proofUrl)->assertForbidden();

    actingAs(StoreWebUser::make()->action($customer, ['username' => 'owner-'.Str::random(6), 'email' => Str::random(6).'@testmail.com', 'password' => 'test']), 'retina');
    $this->get(Str::before($proofUrl, '?').'?'.http_build_query(['proof' => $claimQuery['claim']]))->assertForbidden();

    Sleep::fake(syncWithCarbon: true);
    $claimInProgress = Cache::lock('shopify-claim:proven-store.myshopify.com', 50);
    $claimInProgress->get();
    $this->get($proofUrl)->assertServerError();
    expect($row->fresh()->customer_id)->toBeNull();
    $claimInProgress->forceRelease();

    $this->get($proofUrl)->assertRedirectContains('/app/dropshipping/channels/');
    $this->get($proofUrl)->assertRedirectContains('/app/dropshipping/channels/');

    $claimInProgress->get();
    $this->get($proofUrl)->assertRedirectContains('/app/dropshipping/channels/');

    $row->refresh();
    expect($row->customer_id)->toBe($customer->id)
        ->and($customer->customerSalesChannels()->count())->toBe(1)
        ->and($row->password)->toBe('shpat_merchant_token')
        ->and($row->customerSalesChannel->customer_id)->toBe($customer->id)
        ->and($row->customerSalesChannel->reference)->toBe('proven-store')
        ->and($other->customerSalesChannels()->count())->toBe($otherChannels);
});

test('a store someone typed but never authorised is retired with its channel when shopify really installs it, even when they started the flow', function () {
    Config::set('shopify-app.api_secret', 'test-secret');
    $squatter = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $row      = StoreShopifyUser::make()->handle($squatter, ['name' => 'squatted-store']);
    $channel  = $row->customerSalesChannel;
    $proven   = waitingShopifyUser($squatter, 'proven-owner.myshopify.com', 'shpat_owner_token', $squatter->id);

    shopifyInstallCompletes(true, $row->id);
    $this->get(route('pupil.authenticate', ['shop' => 'squatted-store.myshopify.com', 'code' => 'forged']));
    $this->get(route('pupil.authenticate', ['shop' => 'squatted-store.myshopify.com', 'id_token' => 'forged']));
    $this->get(signedShopifyCallback('squatted-store.myshopify.com', now()->subHour()->timestamp));
    $this->post(signedShopifyCallback('attacker-own.myshopify.com'), ['shop' => 'squatted-store.myshopify.com', 'code' => 'x']);

    expect($row->fresh()->name)->toBe('squatted-store.myshopify.com')
        ->and($row->fresh()->customer_id)->toBe($squatter->id);

    $this->get(signedShopifyCallback('squatted-store.myshopify.com'));
    $this->get(signedShopifyCallback('proven-owner.myshopify.com'));

    $retired = ShopifyUser::withTrashed()->find($row->id);
    expect($retired->trashed())->toBeTrue()
        ->and($retired->name)->not->toBe('squatted-store.myshopify.com')
        ->and(ShopifyUser::where('name', 'squatted-store.myshopify.com')->exists())->toBeFalse()
        ->and($channel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($channel->fresh()->user)->toBeNull()
        ->and($proven->fresh()->customer_id)->toBe($squatter->id);

    $owner  = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $ownRow = waitingShopifyUser($owner, 'own-store.myshopify.com', 'Rand0mPw', $owner->id);
    shopifyInstallCompletes(false, $ownRow->id);
    $this->get(ClaimShopifyUser::make()->authenticateUrl($owner, 'own-store.myshopify.com'));
    shopifyInstallCompletes(true, $ownRow->id);

    expect($this->get(signedShopifyCallback('own-store.myshopify.com'))->headers->get('Location'))->toContain('/shopify-user/claim?proof=')
        ->and(ShopifyUser::withTrashed()->find($ownRow->id)->trashed())->toBeTrue();
});

test('a shopify store logged in to pupil cannot set up an account on the row of another store', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $own      = waitingShopifyUser($customer, 'own-pupil.myshopify.com', 'shpat_own');
    $other    = waitingShopifyUser($customer, 'other-pupil.myshopify.com', 'shpat_other');

    actingAs($own, 'pupil');

    expect(fn () => SetupShopifyAccount::make()->asController($other, ActionRequest::createFrom(request())))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($other->fresh()->customer_id)->toBeNull();
});

test('reconnecting a shopify store reopens its closed channel with the portfolio instead of creating another', function () {
    $customer = createCustomer($this->shop);

    $firstLogin = StoreShopifyUser::make()->handle($customer, ['name' => 'reconnect-shop']);
    $channel    = $firstLogin->customerSalesChannel;
    $portfolio  = StorePortfolio::make()->action($channel, $this->product, []);

    CloseCustomerSalesChannel::make()->handle($channel);

    expect($channel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($firstLogin->fresh()->trashed())->toBeTrue()
        ->and($portfolio->fresh()->status)->toBeFalse();

    $secondLogin = StoreShopifyUser::make()->handle($customer, ['name' => 'reconnect-shop']);
    $channel->refresh();

    expect($customer->customerSalesChannels()->where('reference', 'reconnect-shop')->count())->toBe(1)
        ->and($secondLogin->customer_sales_channel_id)->toBe($channel->id)
        ->and($channel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($channel->closed_at)->toBeNull()
        ->and($channel->user?->id)->toBe($secondLogin->id)
        ->and($channel->portfolios()->count())->toBe(1)
        ->and($portfolio->fresh()->status)->toBeTrue();
});

test('reconnecting a shopify store whose closed channel has many products answers at once and switches the products back on in a queued job, MER-25', function () {
    $customer = createCustomer($this->shop);

    $firstLogin = StoreShopifyUser::make()->handle($customer, ['name' => 'mer25-reconnect-shop']);
    $channel    = $firstLogin->customerSalesChannel;
    $portfolio  = StorePortfolio::make()->action($channel, $this->product, []);

    CloseCustomerSalesChannel::make()->handle($channel);
    expect($portfolio->fresh()->status)->toBeFalse();

    Queue::fake();

    StoreShopifyUser::make()->handle($customer, ['name' => 'mer25-reconnect-shop']);

    expect($channel->fresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($portfolio->fresh()->status)->toBeFalse();
    ReopenCustomerSalesChannelPostActions::assertPushed(fn ($job, array $arguments) => $arguments[0]->id === $channel->id);

    ReopenCustomerSalesChannelPostActions::run($channel->fresh());

    expect($portfolio->fresh()->status)->toBeTrue();
});

test('a channel closed again before its reopen job runs keeps its products off, MER-25', function () {
    $customer = createCustomer($this->shop);

    $login     = StoreShopifyUser::make()->handle($customer, ['name' => 'mer25-closed-again-shop']);
    $channel   = $login->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);

    CloseCustomerSalesChannel::make()->handle($channel);

    ReopenCustomerSalesChannelPostActions::run($channel->fresh());

    expect($portfolio->fresh()->status)->toBeFalse();
});

test('a close job still running after the channel was reopened leaves its products on, PRE-222', function () {
    $customer = createCustomer($this->shop);

    $login     = StoreShopifyUser::make()->handle($customer, ['name' => 'pre222-reopened-shop']);
    $channel   = $login->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);

    $channel->update(['status' => CustomerSalesChannelStatusEnum::CLOSED]);
    $closingChannel = $channel->fresh();
    $channel->update(['status' => CustomerSalesChannelStatusEnum::OPEN]);

    CloseCustomerSalesChannelPostActions::run($closingChannel);

    expect($portfolio->fresh()->status)->toBeTrue();

    $channel->update(['status' => CustomerSalesChannelStatusEnum::CLOSED]);
    CloseCustomerSalesChannelPostActions::run($channel->fresh());

    expect($portfolio->fresh()->status)->toBeFalse();
});

test('repair merges a closed shopify channel into the open one that replaced it', function () {
    $customer = createCustomer($this->shop);
    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first();

    $old       = StoreCustomerSalesChannel::make()->action($customer, $platform, ['reference' => 'merge-shop']);
    $portfolio = StorePortfolio::make()->action($old, $this->product, []);
    $client    = StoreCustomerClient::make()->action($old, CustomerClient::factory()->definition());
    CloseCustomerSalesChannel::make()->handle($old);

    $keep = StoreCustomerSalesChannel::make()->action($customer, $platform, ['reference' => 'merge-shop']);

    $plan = RepairShopifyChannelReconnects::run($keep, true);
    expect($plan)->toBe(['portfolios' => 1, 'clients' => 1, 'orders' => 0, 'predecessors' => 1])
        ->and($portfolio->fresh()->customer_sales_channel_id)->toBe($old->id);

    RepairShopifyChannelReconnects::run($keep);

    expect($portfolio->fresh()->customer_sales_channel_id)->toBe($keep->id)
        ->and($portfolio->fresh()->status)->toBeTrue()
        ->and($client->fresh()->customer_sales_channel_id)->toBe($keep->id)
        ->and($keep->fresh()->number_portfolios)->toBe(1)
        ->and($old->fresh()->number_portfolios)->toBe(0);
});

test('adopting a location keeps the oldest aiku fulfilment service and drops the one the channel currently uses', function () {
    $services = [
        ['id' => 'gid://shopify/FulfillmentService/manual', 'serviceName' => 'Manual', 'location' => ['id' => 'L0', 'createdAt' => '2024-08-15T15:28:45Z']],
        ['id' => 'gid://shopify/FulfillmentService/new', 'serviceName' => 'aiku-dse (sho-x-1)', 'location' => ['id' => 'L2', 'createdAt' => '2026-08-30T21:49:51Z']],
        ['id' => 'gid://shopify/FulfillmentService/old', 'serviceName' => 'aiku-dse (sho-x)', 'location' => ['id' => 'L1', 'createdAt' => '2025-09-23T12:36:26Z']],
    ];

    $picked = AdoptShopifyFulfilmentService::pickServices($services, 'gid://shopify/FulfillmentService/new');
    expect($picked['adopt']['id'])->toBe('gid://shopify/FulfillmentService/old')
        ->and($picked['drop']['id'])->toBe('gid://shopify/FulfillmentService/new');

    $picked = AdoptShopifyFulfilmentService::pickServices($services, null);
    expect($picked['adopt']['id'])->toBe('gid://shopify/FulfillmentService/old')
        ->and($picked['drop'])->toBeNull();

    $picked = AdoptShopifyFulfilmentService::pickServices([$services[0], $services[1]], 'gid://shopify/FulfillmentService/new');
    expect($picked['adopt'])->toBeNull();
});

test('the stock push sends product ids as a list even when the portfolios are keyed by id', function () {
    $portfolios = collect([
        new Portfolio(['id' => 12, 'platform_product_id' => 'gid://shopify/Product/1']),
        new Portfolio(['id' => 34, 'platform_product_id' => 'gid://shopify/Product/2', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/2']),
        new Portfolio(['id' => 56, 'platform_product_id' => 'gid://shopify/Product/1']),
        new Portfolio(['id' => 78, 'platform_product_id' => null]),
    ])->keyBy('id');

    $ids = BulkUpdateShopifyPortfolio::shopifyIdsToFetch($portfolios);

    expect(array_is_list($ids))->toBeTrue()
        ->and($ids)->toBe(['gid://shopify/Product/1', 'gid://shopify/Product/2']);
});

test('asking for a stock update goes through while the scheduled push is still waiting, and asking twice queues it once', function () {
    Queue::fake();
    $channel = shopifyProductChannel($this, 'stock-push-lock')->customerSalesChannel;
    \Illuminate\Support\Facades\Cache::flush();

    BulkUpdateShopifyPortfolio::dispatch($channel->id, null, true)->delay(now()->addHours(5));
    \App\Actions\Dropshipping\Shopify\Product\UpdateInventoryInShopifyCustomerSalesChannel::run($channel);
    \App\Actions\Dropshipping\Shopify\Product\UpdateInventoryInShopifyCustomerSalesChannel::run($channel);
    BulkUpdateShopifyPortfolio::dispatch($channel->id, null, true);

    BulkUpdateShopifyPortfolio::assertPushed(2);
    BulkUpdateShopifyPortfolio::assertPushed(fn ($action, $parameters) => ($parameters[2] ?? false) === false);
});

test('the stock push resolves the variant by sku and never falls back to a sibling variant', function () {
    $variant   = fn (string $id, string $sku) => ['variantId' => "gid://shopify/ProductVariant/$id", 'inventoryItemId' => "gid://shopify/InventoryItem/$id", 'sku' => $sku];
    $bracelets = [$variant('1', 'BFGx-01'), $variant('3', 'BFGx-03')];
    $product   = fn (string $code) => new \App\Models\Catalogue\Product(['code' => $code]);

    $rewrittenOntoSibling = new Portfolio(['sku' => 'bfgx-03', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/1']);
    expect(BulkUpdateShopifyPortfolio::resolveVariant($rewrittenOntoSibling, $product('BFGx-03'), $bracelets)['variantId'])->toBe('gid://shopify/ProductVariant/3');

    $borrowsSiblingSku = new Portfolio(['sku' => 'nmgc-01', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/1']);
    $gemstoneChips     = [$variant('1', 'NMGC-01'), $variant('4', 'NMGC-04')];
    expect(BulkUpdateShopifyPortfolio::resolveVariant($borrowsSiblingSku, $product('NMGC-04'), $gemstoneChips)['variantId'])->toBe('gid://shopify/ProductVariant/4')
        ->and(BulkUpdateShopifyPortfolio::resolveVariant($borrowsSiblingSku, $product('NMGC-04'), [$variant('1', 'NMGC-01')])['variantId'])->toBe('gid://shopify/ProductVariant/1');

    $deletedVariant = new Portfolio(['sku' => 'spbic-12', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/10']);
    expect(BulkUpdateShopifyPortfolio::resolveVariant($deletedVariant, $product('SPBiC-12'), [$variant('10', 'spbic-10')], ['spbic-10', 'spbic-12']))->toBeNull();

    $merchantRelabelled = new Portfolio(['sku' => 'aatom-27', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/58846736712028']);
    expect(BulkUpdateShopifyPortfolio::resolveVariant($merchantRelabelled, $product('B-67494-1'), [$variant('58846736712028', 'EE-CALM-EVENING-01')], ['aatom-27', 'b-67494-1'])['variantId'])->toBe('gid://shopify/ProductVariant/58846736712028')
        ->and(BulkUpdateShopifyPortfolio::resolveVariant($merchantRelabelled, $product('B-67494-1'), [$variant('58846736712028', 'EE-CALM-EVENING-01'), $variant('2', 'x')], ['aatom-27', 'b-67494-1']))->toBeNull()
        ->and(BulkUpdateShopifyPortfolio::resolveVariant($merchantRelabelled, $product('B-67494-1'), [$variant('99', 'EE-CALM-EVENING-01')], ['aatom-27', 'b-67494-1']))->toBeNull();

    $merchantWithoutSkus = new Portfolio(['sku' => 'gel-08', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/dead']);
    expect(BulkUpdateShopifyPortfolio::resolveVariant($merchantWithoutSkus, $product('GEL-08'), [$variant('8', '')])['variantId'])->toBe('gid://shopify/ProductVariant/8')
        ->and(BulkUpdateShopifyPortfolio::resolveVariant($merchantWithoutSkus, $product('GEL-08'), [$variant('8', ''), $variant('9', '')]))->toBeNull()
        ->and(BulkUpdateShopifyPortfolio::resolveVariant($merchantWithoutSkus, $product('GEL-08'), []))->toBeNull();

    $storedUnlabelledAmongMany = new Portfolio(['sku' => 'gel-08', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/9']);
    expect(BulkUpdateShopifyPortfolio::resolveVariant($storedUnlabelledAmongMany, $product('GEL-08'), [$variant('8', ''), $variant('9', '')])['variantId'])->toBe('gid://shopify/ProductVariant/9');
});

function shopifyProductChannel($test, string $name): ShopifyUser
{
    $customer    = StoreCustomer::make()->action($test->shop, [...Customer::factory()->definition(), 'email' => Str::lower(Str::random(12)).'@shopify-test.com']);
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => $name]);
    $shopifyUser->update([
        'shopify_location_id'           => 'gid://shopify/Location/1001',
        'shopify_fulfilment_service_id' => 'gid://shopify/FulfillmentService/501',
    ]);

    return $shopifyUser->refresh();
}

/**
 * @param  list<array{0: string, 1: string, 2: int}>  $otherLocations  location id, name, available
 */
function shopifyVariantStockLocations(string $inventoryPolicy = 'DENY', array $otherLocations = []): array
{
    $levels = [['node' => ['location' => ['id' => 'gid://shopify/Location/1001', 'name' => 'aiku'], 'quantities' => [['quantity' => 3]]]]];
    foreach ($otherLocations as [$locationId, $locationName, $available]) {
        $levels[] = ['node' => ['location' => ['id' => $locationId, 'name' => $locationName], 'quantities' => [['quantity' => $available]]]];
    }

    return ShopifyFake::graphql(['productVariant' => [
        'inventoryPolicy' => $inventoryPolicy,
        'inventoryItem'   => ['inventoryLevels' => ['edges' => $levels]],
    ]]);
}

function shopifyProductWithSiblingVariant(string $productGid, string $variantGid, string $sku): array
{
    $product = shopifyProductNode($productGid, $variantGid, $sku, '19.00');
    $sibling = shopifyProductNode($productGid, 'gid://shopify/ProductVariant/8401', 'first-sibling', '5.00')['variants']['edges'][0];

    $product['variants']['edges'] = [$sibling, $product['variants']['edges'][0]];

    return $product;
}

function shopifyProductNode(string $productGid, string $variantGid, string $sku, string $price = '0.00', ?string $levelId = 'gid://shopify/InventoryLevel/1'): array
{
    return [
        'id'              => $productGid,
        'title'           => 'Listed Product',
        'handle'          => 'listed-product',
        'descriptionHtml' => '<p>d</p>',
        'productType'     => 'Type',
        'vendor'          => 'Vendor',
        'tags'            => [],
        'options'         => [],
        'variants'        => ['edges' => [['node' => [
            'id'                => $variantGid,
            'title'             => 'Default Title',
            'price'             => $price,
            'compareAtPrice'    => null,
            'sku'               => $sku,
            'barcode'           => null,
            'inventoryQuantity' => 7,
            'inventoryItem'     => ['id' => 'gid://shopify/InventoryItem/'.Str::afterLast($variantGid, '/'), 'inventoryLevel' => $levelId ? ['id' => $levelId] : null],
        ]]]],
        'images'          => ['edges' => [['node' => ['id' => 'gid://shopify/ProductImage/1', 'src' => 'https://cdn.shopify.com/x.jpg', 'altText' => null, 'width' => 1, 'height' => 1]]]],
        'collections'     => ['edges' => []],
        'metafields'      => ['edges' => []],
        'onlineStoreUrl'  => null,
        'createdAt'       => '2026-09-01T00:00:00Z',
        'updatedAt'       => '2026-09-01T00:00:00Z',
    ];
}

test('uploading a product creates it, creates one variant with the right stock and price and records the variant shopify kept', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-upload');
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 5, 'stock_threshold' => 0]);
    $this->product->update(['available_quantity' => 40, 'units' => 3, 'marketing_weight' => 430, 'gross_weight' => 1371]);

    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['customer_price' => 19.5, 'sku' => 'UP-1']);
    $portfolio->refresh();

    $created = shopifyProductNode('gid://shopify/Product/7100', 'gid://shopify/ProductVariant/8100', '');

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'               => ShopifyFake::graphql(['productCreate' => ['product' => $created, 'userErrors' => []]]),
        'ProductVariantsList'         => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8100', 'title' => 'Default Title', 'price' => '0.00', 'updatedAt' => 'x', 'inventoryQuantity' => 0, 'product' => ['id' => 'gid://shopify/Product/7100', 'title' => 'Listed Product']]]]]]]),
        'ProductVariantsCreate'       => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8101', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'                  => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7100', 'gid://shopify/ProductVariant/8101', $portfolio->sku)]),
        'GET shop.json'               => ['shop' => ['id' => 1]],
        'getProductExistence'         => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7100', 'title' => 'Listed Product', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8101', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/1']]]]]]]]),
    ]);

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($this->product, ['attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('sds.pdf', "%PDF-1.4\n% ".uniqid()."\n%%EOF")], 'scope' => 'sds']);
    $sds = $this->product->attachments()->wherePivot('scope', 'sds')->first();

    $portfolio = StoreNewProductToCurrentShopify::make()->handle($portfolio, []);
    $portfolio->refresh();

    $productVariables = ShopifyFake::calls('productCreate')[0]['variables'];
    $variantCalls     = ShopifyFake::calls('ProductVariantsCreate');
    expect($productVariables['product']['title'])->toBe($this->product->name)
        ->and($productVariables['product']['descriptionHtml'])->toContain('/attachment/'.$sds->ulid.'/download')
        ->and($productVariables['product']['vendor'])->toBe($this->product->shop->name)
        ->and($productVariables['product'])->not->toHaveKey('metafields')
        ->and(collect(ShopifyFake::calls('updateSpecifications')[0]['variables']['metafields'])->keyBy('key')->only(['net_weight', 'shipping_weight'])->pluck('value')->all())->toBe(['{"value":430,"unit":"grams"}', '{"value":1371,"unit":"grams"}'])
        ->and(ShopifyFake::calls('metafieldDefinitionCreate'))->toHaveCount(6)
        ->and($variantCalls)->toHaveCount(1)
        ->and($variantCalls[0]['variables']['productId'])->toBe('gid://shopify/Product/7100')
        ->and($variantCalls[0]['variables']['variants'][0]['inventoryItem']['sku'])->toBe($portfolio->sku)
        ->and((float) $variantCalls[0]['variables']['variants'][0]['price'])->toBe(19.5)
        ->and($variantCalls[0]['variables']['variants'][0]['inventoryItem']['measurement']['weight'])->toBe(['unit' => 'GRAMS', 'value' => 1371])
        ->and($variantCalls[0]['variables']['variants'][0]['inventoryQuantities'])->toBe(['availableQuantity' => 5, 'locationId' => 'gid://shopify/Location/1001'])
        ->and($portfolio->platform_product_id)->toBe('gid://shopify/Product/7100')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8101')
        ->and($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->exist_in_platform)->toBeTrue()
        ->and($portfolio->has_valid_platform_product_id)->toBeTrue()
        ->and($portfolio->data['shopify_product']['id'])->toBe('gid://shopify/Product/7100')
        ->and($portfolio->errors_response)->toBeNull();
});

test('updating all dimensions sends the shipping weight to the variant and the specifications as metafields in a namespace shopify accepts, and reports what shopify refuses (CUS-1770, PRE-39)', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-specs');
    $channel     = $shopifyUser->customerSalesChannel;
    $this->product->update(['marketing_weight' => 625, 'gross_weight' => 550, 'marketing_dimensions' => ['h' => 0.12, 'l' => 0.3, 'w' => 0.22, 'type' => 'rectangular', 'units' => 'cm'], 'marketing_ingredients' => 'Juniperus communis', 'cpnp_number' => null]);

    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/7200', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8200', 'platform_status' => true]);

    ShopifyFake::fake([
        'updateSpecifications' => Http::sequence()
            ->push(ShopifyFake::graphql(['productVariantsBulkUpdate' => ['userErrors' => []], 'metafieldsSet' => ['userErrors' => []]]))
            ->push(ShopifyFake::graphql(['productVariantsBulkUpdate' => ['userErrors' => []], 'metafieldsSet' => ['userErrors' => [['field' => ['metafields', '0'], 'message' => 'Value is invalid']]]])),
    ]);

    [$updated] = UpdateShopifyProductDimensions::run($channel, $portfolio->refresh());
    [$refused, $error] = UpdateShopifyProductDimensions::run($channel, $portfolio);

    $variables  = ShopifyFake::calls('updateSpecifications')[0]['variables'];
    $metafields = collect($variables['metafields'])->keyBy('key');

    expect($updated)->toBeTrue()
        ->and($variables['variants'][0])->toBe(['id' => 'gid://shopify/ProductVariant/8200', 'inventoryItem' => ['measurement' => ['weight' => ['unit' => 'GRAMS', 'value' => 550]]]])
        ->and($metafields->keys()->all())->toEqualCanonicalizing(['net_weight', 'shipping_weight', 'dimensions', 'ingredients'])
        ->and($metafields['dimensions'])->toBe(['namespace' => 'specifications', 'key' => 'dimensions', 'type' => 'single_line_text_field', 'value' => '30x22x12 (cm)', 'ownerId' => 'gid://shopify/Product/7200'])
        ->and($metafields['net_weight']['value'])->toBe('{"value":625,"unit":"grams"}')
        ->and(ShopifyFake::calls('metafieldDefinitionCreate'))->toHaveCount(6)
        ->and(collect(ShopifyFake::calls('metafieldDefinitionCreate'))->pluck('variables.definition.namespace')->unique()->all())->toBe(['specifications'])
        ->and(Cache::has('shopify-specification-definitions:'.$shopifyUser->id))->toBeTrue()
        ->and($refused)->toBeFalse()
        ->and($error)->toContain('Value is invalid');
});

test('a rejected product upload keeps the portfolio unpublished with a readable error and never creates a variant', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-rejected');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'UP-2']);

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate' => ShopifyFake::graphql(['productCreate' => ['product' => null, 'userErrors' => [['field' => ['title'], 'message' => 'Title cannot be blank']]]]),
    ]);

    StoreNewProductToCurrentShopify::make()->handle($portfolio, []);
    $portfolio->refresh();

    expect(ShopifyFake::calls('ProductVariantsCreate'))->toBe([])
        ->and($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->errors_response['message'])->toBe('Title cannot be blank');

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate' => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]),
    ]);
    StoreNewProductToCurrentShopify::make()->handle($portfolio, []);
    expect(ShopifyFake::calls('productCreate'))->toHaveCount(3)
        ->and($portfolio->refresh()->errors_response['message'])->toBe('Throttled')
        ->and(PlatformResponseFormatter::make()->format($portfolio->errors_response['message'])['hint'])->toContain('limited how fast')
        ->and(PlatformResponseFormatter::make()->format('Exceeded 2 calls per second for api client. Reduce request rates to resume uninterrupted service.')['hint'])->toContain('limited how fast');
});

test('a product in a bulk upload is counted once when the live message server cannot be reached (INI-820)', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-counted-once');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'COUNT-1']);
    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate' => ShopifyFake::graphql(['productCreate' => ['product' => null, 'userErrors' => [['field' => ['title'], 'message' => 'Title cannot be blank']]]]),
    ]);
    \Illuminate\Support\Facades\Exceptions::fake();
    config([
        'broadcasting.default'                 => 'unreachable',
        'broadcasting.connections.unreachable' => ['driver' => 'pusher', 'key' => 'key', 'secret' => 'secret', 'app_id' => '1', 'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http']],
    ]);
    $bulkProgress = ['cache_key' => 'upload_progress_test_'.Str::random(8), 'total' => 1];
    $upload       = StoreNewProductToCurrentShopify::make();

    try {
        $upload->asJob(null, $portfolio, $bulkProgress);
    } catch (Throwable $e) {
        $upload->jobFailed($e, $portfolio, $bulkProgress);
    }

    expect((int) \Illuminate\Support\Facades\Cache::get($bulkProgress['cache_key'].'_fail'))->toBe(1)
        ->and((int) \Illuminate\Support\Facades\Cache::get($bulkProgress['cache_key'].'_success'))->toBe(0);
    \Illuminate\Support\Facades\Exceptions::assertReported(\Illuminate\Broadcasting\BroadcastException::class);
});

function shopifyLoggedStatuses(Portfolio $portfolio): array
{
    return PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->orderBy('id')->pluck('status')->all();
}

test('an upload records a portfolio log that ends ok when shopify accepts the product and fail when it rejects it', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-logged');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'LOG-1']);

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate' => ShopifyFake::graphql(['productCreate' => ['product' => null, 'userErrors' => [['field' => ['title'], 'message' => 'Title cannot be blank']]]]),
    ]);

    StoreNewProductToCurrentShopify::make()->handle($portfolio, []);

    $log = PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->latest('id')->firstOrFail();

    expect($log->type)->toBe(PlatformPortfolioLogsTypeEnum::UPLOAD)
        ->and($log->platform_id)->toBe($portfolio->platform_id)
        ->and(shopifyLoggedStatuses($portfolio))->toBe([PlatformPortfolioLogsStatusEnum::FAIL]);

    $created = shopifyProductNode('gid://shopify/Product/7300', 'gid://shopify/ProductVariant/8300', $portfolio->sku);

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'                 => ShopifyFake::graphql(['productCreate' => ['product' => $created, 'userErrors' => []]]),
        'ProductVariantsList'           => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8300', 'title' => 'Default Title', 'price' => '0.00', 'updatedAt' => 'x', 'inventoryQuantity' => 0, 'product' => ['id' => 'gid://shopify/Product/7300', 'title' => 'Listed Product']]]]]]]),
        'ProductVariantsCreate'         => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8301', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7300', 'gid://shopify/ProductVariant/8301', $portfolio->sku)]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7300', 'title' => 'Listed Product', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8301', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/1']]]]]]]]),
    ]);

    StoreNewProductToCurrentShopify::make()->handle($portfolio, []);

    expect(PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->count())->toBe(2)
        ->and(shopifyLoggedStatuses($portfolio))->toBe([PlatformPortfolioLogsStatusEnum::FAIL, PlatformPortfolioLogsStatusEnum::OK]);
});

test('checking an unmatched portfolio stores the shopify matches in the shape the retina table expects', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-match');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'match-me']);

    ShopifyFake::fake([
        'GET shop.json'        => ['shop' => ['id' => 1]],
        'getProductsByVariant' => fn (array $variables) => ShopifyFake::graphql(['products' => ['edges' => [['node' => [
            'id'              => 'gid://shopify/Product/7200',
            'title'           => 'Already Listed',
            'handle'          => 'already-listed',
            'descriptionHtml' => '',
            'productType'     => '',
            'vendor'          => 'Vendor',
            'variants'        => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8200', 'title' => 'Default', 'price' => '9.00', 'sku' => 'match-me', 'barcode' => null, 'inventoryQuantity' => 1]]]],
            'images'          => ['edges' => [['node' => ['id' => 'gid://shopify/ProductImage/2', 'src' => 'https://cdn.shopify.com/listed.jpg']]]],
        ]]]]]),
    ]);

    $portfolio = CheckShopifyPortfolio::run($portfolio->refresh())->refresh();

    expect(ShopifyFake::calls('getProductsByVariant')[0]['variables']['query'])->toBe('match-me')
        ->and($portfolio->number_platform_possible_matches)->toBe(1)
        ->and($portfolio->platform_possible_matches['matches_labels'])->toBe(['Already Listed'])
        ->and($portfolio->platform_possible_matches['raw_data'][0]['id'])->toBe('gid://shopify/Product/7200')
        ->and($portfolio->platform_possible_matches['raw_data'][0]['name'])->toBe('Already Listed')
        ->and($portfolio->platform_possible_matches['raw_data'][0]['images'][0]['src'])->toBe('https://cdn.shopify.com/listed.jpg')
        ->and($portfolio->platform_status)->toBeFalse();
});

test('checking an unmatched portfolio leaves out listings the search returns without a variant carrying its sku or barcode', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-match-phantom');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'aatom-11', 'barcode' => '5055000000111']);

    $listing = fn (string $id, string $sku, ?string $barcode) => ['node' => [
        'id'              => 'gid://shopify/Product/'.$id,
        'title'           => 'Listing '.$id,
        'handle'          => 'listing-'.$id,
        'descriptionHtml' => '',
        'productType'     => '',
        'vendor'          => 'Vendor',
        'variants'        => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/'.$id, 'title' => 'Default', 'price' => '9.00', 'sku' => $sku, 'barcode' => $barcode, 'inventoryQuantity' => 1]]]],
        'images'          => ['edges' => []],
    ]];

    $searchQuery = null;

    ShopifyFake::fake([
        'GET shop.json'        => ['shop' => ['id' => 1]],
        'getProductsByVariant' => function (array $variables, $request) use (&$searchQuery, $listing) {
            $searchQuery = $request->data()['query'];

            return ShopifyFake::graphql(['products' => ['edges' => [
                $listing('7211', 'aatom-09a', null),
                $listing('7212', 'merchant-own', '5055000000111'),
                $listing('7213', 'AATOM-11', null),
            ]]]);
        },
    ]);

    $portfolio = CheckShopifyPortfolio::run($portfolio->refresh())->refresh();

    expect($searchQuery)->toContain('variants(first: 50)')
        ->and($portfolio->number_platform_possible_matches)->toBe(2)
        ->and(Arr::pluck($portfolio->platform_possible_matches['raw_data'], 'id'))->toBe(['gid://shopify/Product/7212', 'gid://shopify/Product/7213']);
});

test('draft shopify products can be matched, archived ones cannot', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-drafts');

    $variant = fn (string $sku, string $productId, string $status) => ['node' => ['sku' => $sku, 'product' => ['id' => $productId, 'status' => $status]]];
    $pickerQuery = null;

    ShopifyFake::fake([
        'GET shop.json'       => ['shop' => ['id' => 1]],
        'listProductVariants' => ShopifyFake::graphql(['productVariants' => [
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
            'edges'    => [
                $variant('On-Sale', 'gid://shopify/Product/1', 'ACTIVE'),
                $variant('HHENBT-07', 'gid://shopify/Product/2', 'DRAFT'),
                $variant('Retired', 'gid://shopify/Product/3', 'ARCHIVED'),
            ],
        ]]),
        'listProducts'        => function (array $variables, $request) use (&$pickerQuery) {
            $pickerQuery = $request->data()['query'];

            return ShopifyFake::graphql(['products' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => []]]);
        },
    ]);

    expect(\App\Actions\Dropshipping\Shopify\Product\GetShopifyListedSkus::run($shopifyUser, ['On-Sale', 'HHENBT-07', 'Retired']))
        ->toBe(['on-sale' => 'gid://shopify/Product/1', 'hhenbt-07' => 'gid://shopify/Product/2']);

    \App\Actions\Dropshipping\Shopify\Product\CacheShopifyListedProducts::run($shopifyUser->id);

    expect($pickerQuery)->toContain('status:active OR status:draft')
        ->and($pickerQuery)->not->toContain('archived');
});

test('matching a portfolio to an existing shopify product keeps the price, compare-at price, tax setting and unit price the merchant already set (MER-39)', function (bool $taxable, ?string $compareAtPrice, array $unitPrice, array $keptUnitPrice) {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-existing-'.($taxable ? 'taxed' : 'untaxed'));
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'match-me', 'customer_price' => 12]);
    $portfolio->refresh();

    ShopifyFake::fake([
        'getVariantStockLocations'     => shopifyVariantStockLocations(),
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8200', 'sku' => 'match-me']]]]]]),
        'ProductVariantsList'           => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8200', 'title' => 'Default', 'price' => '9.00', 'compareAtPrice' => $compareAtPrice, 'taxable' => $taxable, 'showUnitPrice' => $unitPrice['quantityUnit'] !== null, 'unitPriceMeasurement' => $unitPrice, 'product' => ['id' => 'gid://shopify/Product/7200', 'title' => 'Already Listed']]]]]]]),
        'ProductVariantsCreate'         => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8201', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7200', 'gid://shopify/ProductVariant/8201', 'match-me', '9.00')]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7200', 'title' => 'Already Listed', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8201', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/2']]]]]]]]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::run($portfolio, ['shopify_product_id' => 'gid://shopify/Product/7200']);
    $portfolio->refresh();

    $variant = ShopifyFake::calls('ProductVariantsCreate')[0]['variables']['variants'][0];
    expect($variant['price'])->toBe('9.00')
        ->and($variant['compareAtPrice'])->toBe($compareAtPrice)
        ->and($variant['taxable'])->toBe($taxable)
        ->and(\Illuminate\Support\Arr::only($variant, ['unitPriceMeasurement', 'showUnitPrice']))->toEqual($keptUnitPrice)
        ->and($portfolio->platform_product_id)->toBe('gid://shopify/Product/7200')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8201')
        ->and($portfolio->platform_status)->toBeTrue();
})->with([
    'small business with a unit price' => [
        false,
        null,
        ['quantityUnit' => 'G', 'quantityValue' => 110.0, 'referenceUnit' => 'KG', 'referenceValue' => 1],
        ['unitPriceMeasurement' => ['quantityUnit' => 'G', 'quantityValue' => 110.0, 'referenceUnit' => 'KG', 'referenceValue' => 1], 'showUnitPrice' => true],
    ],
    'taxed, on sale, no unit price'    => [
        true,
        '15.00',
        ['quantityUnit' => null, 'quantityValue' => 0.0, 'referenceUnit' => null, 'referenceValue' => 0],
        [],
    ],
]);

test('a match is refused and the merchant\'s variant is left alone when its price and settings can not be read (MER-39)', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-existing-unread');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'match-me', 'customer_price' => 12]);

    ShopifyFake::fake([
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8210', 'sku' => 'match-me']]]]]]),
        'ProductVariantsList'           => ShopifyFake::graphql(['product' => ['variants' => ['edges' => []]]]),
        'getProductsByVariant'          => ShopifyFake::graphql(['products' => ['edges' => []]]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => null]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => null]),
    ]);

    [$matched, $message] = MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7210']);

    expect($matched)->toBeFalse()
        ->and($message)->toContain('nothing was changed')
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toBeEmpty()
        ->and($portfolio->refresh()->platform_product_id)->toBeNull();
});

test('matching to a product sold as several variants links the variant that carries our sku and never creates another or touches its price', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopt-variant');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a', 'customer_price' => 12]);

    ShopifyFake::fake([
        'getVariantStockLocations'     => shopifyVariantStockLocations(),
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8401', 'sku' => 'crbask-05b']],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'sku' => 'CRBASK-05A']],
        ]]]]),
        'ProductVariantAdopt'           => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8402']], 'userErrors' => []]]),
        'GetVariantInventoryItem'       => ShopifyFake::graphql(['productVariant' => ['inventoryItem' => ['id' => 'gid://shopify/InventoryItem/8402']]]),
        'InventoryActivate'             => ShopifyFake::graphql(['inventoryActivate' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/3'], 'userErrors' => []]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductWithSiblingVariant('gid://shopify/Product/7400', 'gid://shopify/ProductVariant/8402', 'CRBASK-05A')]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7400', 'title' => 'Juego de 3 cestas', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8401', 'inventoryItem' => ['inventoryLevel' => null]]],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/3']]]],
        ]]]]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7400']);
    $portfolio->refresh();

    $adoptedVariant = ShopifyFake::calls('ProductVariantAdopt')[0]['variables']['variants'][0];
    expect(ShopifyFake::calls('ProductVariantsCreate'))->toBeEmpty()
        ->and($adoptedVariant)->toBe(['id' => 'gid://shopify/ProductVariant/8402', 'inventoryItem' => ['tracked' => true]])
        ->and(ShopifyFake::calls('InventoryActivate')[0]['variables']['inventoryItemId'])->toBe('gid://shopify/InventoryItem/8402')
        ->and($portfolio->platform_product_id)->toBe('gid://shopify/Product/7400')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8402')
        ->and($portfolio->sku)->toBe('crbask-05a')
        ->and($portfolio->platform_sku)->toBeNull()
        ->and($portfolio->isShopifyVariantAdopted())->toBeTrue()
        ->and($portfolio->errors_response)->toBeNull()
        ->and($portfolio->platform_status)->toBeTrue();

    $pushedVariants = [
        ['variantId' => 'gid://shopify/ProductVariant/8401', 'inventoryItemId' => 'gid://shopify/InventoryItem/8401', 'sku' => 'first-sibling'],
        ['variantId' => 'gid://shopify/ProductVariant/8402', 'inventoryItemId' => 'gid://shopify/InventoryItem/8402', 'sku' => 'CRBASK-05A'],
    ];
    expect(BulkUpdateShopifyPortfolio::resolveVariant($portfolio, $this->product, $pushedVariants)['variantId'])->toBe('gid://shopify/ProductVariant/8402');
});

test('matching to a single-variant listing on any channel replaces it with our own variant, never links the merchant variant', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-single-variant-replaced');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'our-sku', 'customer_price' => 12]);

    ShopifyFake::fake([
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8601', 'sku' => 'our-sku']],
        ]]]]),
        'ProductVariantsList'           => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8601', 'title' => 'Default', 'price' => '9.00', 'updatedAt' => 'x', 'inventoryQuantity' => 1, 'product' => ['id' => 'gid://shopify/Product/7600', 'title' => 'Merchant Listing']]]]]]]),
        'ProductVariantsCreate'         => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8602', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7600', 'gid://shopify/ProductVariant/8602', 'our-sku', '9.00')]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7600', 'title' => 'Merchant Listing', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8602', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/6']]]]]]]]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7600']);
    $portfolio->refresh();

    expect(ShopifyFake::calls('ProductVariantAdopt'))->toBeEmpty()
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('ProductVariantsCreate')[0]['variables']['variants'][0])->not->toHaveKey('optionValues')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8602')
        ->and($portfolio->isShopifyVariantAdopted())->toBeFalse();
});

test('matching to a listing whose only variant has the merchant\'s own options replaces it and keeps those options, and says what to do when shopify still refuses (PRE-232)', function (bool $accepted) {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-single-variant-options-'.($accepted ? 'ok' : 'refused'));
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'our-sku', 'customer_price' => 12]);

    ShopifyFake::fake([
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8621', 'sku' => '']]]]]]),
        'ProductVariantsList'           => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => [
            'id'              => 'gid://shopify/ProductVariant/8621',
            'title'           => 'Red / Large',
            'price'           => '9.00',
            'selectedOptions' => [['name' => 'Barva', 'value' => 'Red'], ['name' => 'Size', 'value' => 'Large']],
            'product'         => ['id' => 'gid://shopify/Product/7620', 'title' => 'Merchant Listing', 'hasOnlyDefaultVariant' => false],
        ]]]]]]),
        'ProductVariantsCreate'         => ShopifyFake::graphql(['productVariantsBulkCreate' => $accepted
            ? ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8622', 'title' => 'Red / Large']], 'userErrors' => []]
            : ['productVariants' => [], 'userErrors' => [['field' => ['variants', '0'], 'message' => 'You need to add option values for Barva']]]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7620', 'gid://shopify/ProductVariant/8622', 'our-sku', '9.00')]),
        'getProductsByVariant'          => ShopifyFake::graphql(['products' => ['edges' => []]]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7620', 'title' => 'Merchant Listing', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8622', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/6']]]]]]]]),
    ]);

    [$matched, $message] = MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7620']);
    $portfolio->refresh();

    expect($matched)->toBe($accepted)
        ->and(ShopifyFake::calls('ProductVariantsCreate')[0]['variables']['variants'][0]['optionValues'])->toBe([
            ['optionName' => 'Barva', 'name' => 'Red'],
            ['optionName' => 'Size', 'name' => 'Large'],
        ]);

    if ($accepted) {
        expect($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8622')
            ->and($portfolio->errors_response)->toBeNull();
    } else {
        expect($message)->toContain('remove the options of the product')->toContain($portfolio->item_code)
            ->and($portfolio->errors_response['message'])->toBe($message)
            ->and($portfolio->platform_product_id)->toBeNull();
    }
})->with(['accepted' => true, 'refused' => false]);

test('a linked variant whose stock could not be activated is not shown as connected because a sibling variant is', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopt-unstocked');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a', 'platform_status' => true]);

    ShopifyFake::fake([
        'getVariantStockLocations'     => shopifyVariantStockLocations(),
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8401', 'sku' => 'first-sibling']],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'sku' => 'crbask-05a']],
        ]]]]),
        'ProductVariantAdopt'           => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8402']], 'userErrors' => []]]),
        'GetVariantInventoryItem'       => ShopifyFake::graphql(['productVariant' => ['inventoryItem' => ['id' => 'gid://shopify/InventoryItem/8402']]]),
        'InventoryActivate'             => ShopifyFake::graphql(['inventoryActivate' => ['inventoryLevel' => null, 'userErrors' => [['field' => ['locationId'], 'message' => 'Location can not stock this item']]]]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7400', 'title' => 'Juego de 3 cestas', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8401', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/1']]]],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'inventoryItem' => ['inventoryLevel' => null]]],
        ]]]]),
        'getProductsByVariant'          => ShopifyFake::graphql(['products' => ['edges' => []]]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7400']);
    $portfolio->refresh();

    expect($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8402')
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->errors_response['message'])->toContain('Location can not stock this item');
});

test('a linked variant the merchant already stocked at our location is connected, not shown as failed', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopt-already-stocked');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'our-sku', 'customer_price' => 12]);

    ShopifyFake::fake([
        'getVariantStockLocations'     => shopifyVariantStockLocations(),
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8700', 'sku' => 'sibling-sku']],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8701', 'sku' => 'our-sku']],
        ]]]]),
        'ProductVariantAdopt'           => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8701']], 'userErrors' => []]]),
        'GetVariantInventoryItem'       => ShopifyFake::graphql(['productVariant' => ['inventoryItem' => ['id' => 'gid://shopify/InventoryItem/8701']]]),
        'InventoryActivate'             => ShopifyFake::graphql(['inventoryActivate' => ['inventoryLevel' => null, 'userErrors' => [['field' => ['available'], 'message' => 'Not allowed to set available quantity when the item is already active at the location.']]]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7700', 'gid://shopify/ProductVariant/8701', 'our-sku', '9.00')]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7700', 'title' => 'Merchant Listing', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8701', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/7']]]],
        ]]]]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7700']);
    $portfolio->refresh();

    expect($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8701')
        ->and($portfolio->platform_status)->toBeTrue()
        ->and($portfolio->errors_response)->toBeEmpty();

    BulkUpdateShopifyPortfolio::assertPushed(fn ($action, array $arguments) => $arguments[0] === $shopifyUser->customerSalesChannel->id);
});

test('matching to a product sold as several variants, none of them carrying our sku, is refused with the sku to set and leaves the portfolio as it was (CUS-1809)', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopt-no-sku-variant');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a', 'customer_price' => 12, 'platform_product_id' => 'gid://shopify/Product/7399', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8399']);

    ShopifyFake::fake([
        'getProductVariantsToAdopt' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8401', 'sku' => 'colour-red']],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'sku' => 'colour-blue']],
        ]]]]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7399', 'title' => 'Basket', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8399', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/3']]]]]]]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7399', 'gid://shopify/ProductVariant/8399', 'crbask-05a', '9.00')]),
    ]);

    $result = MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7400']);
    $portfolio->refresh();

    expect(fn () => MatchPortfolioToCurrentShopifyProduct::throwIfRefused($result))->toThrow(ValidationException::class, 'None of the 2 variants of this Shopify product has the SKU '.$portfolio->item_code)
        ->and(ShopifyFake::calls('ProductVariantAdopt'))->toBeEmpty()
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toBeEmpty()
        ->and($portfolio->platform_product_id)->toBe('gid://shopify/Product/7399')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8399')
        ->and($portfolio->isShopifyVariantAdopted())->toBeFalse();
});

test('a merchant variant whose sku has stray spaces around ours is still linked', function () {
    $portfolio = (new Portfolio())->forceFill(['sku' => 'crbask-05a']);

    expect(AdoptShopifyProductVariant::variantsCarryingPortfolioSku($portfolio, [['id' => 'v1', 'sku' => ' CRBASK-05a ']]))->toHaveCount(1);
});

test('a failed match to a single-variant listing keeps the portfolio on the listing it was linked to', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-single-variant-create-fails');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'our-sku', 'customer_price' => 12, 'platform_product_id' => 'gid://shopify/Product/7609', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8609']);

    ShopifyFake::fake([
        'getProductVariantsToAdopt' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8611', 'sku' => 'their-sku']],
        ]]]]),
        'ProductVariantsList'       => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8610', 'title' => 'Default Title', 'price' => '9.00']]]]]]),
        'ProductVariantsCreate'     => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [], 'userErrors' => [['field' => ['variants'], 'message' => 'Shopify said no']]]]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7609', 'title' => 'Our Listing', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8609', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/9']]]]]]]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7609', 'gid://shopify/ProductVariant/8609', 'our-sku', '9.00')]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7610']);
    $portfolio->refresh();

    expect(ShopifyFake::calls('ProductVariantsCreate'))->toHaveCount(1)
        ->and($portfolio->platform_product_id)->toBe('gid://shopify/Product/7609')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8609');
});

test('matching refuses a merchant variant stocked at any other location, even with 0, so its orders can not be routed away from us', function (string $inventoryPolicy, int $available) {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopt-other-location-'.Str::random(6));
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'our-sku']);

    ShopifyFake::fake([
        'getProductVariantsToAdopt' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8700', 'sku' => 'MERCHANT-7']],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8701', 'sku' => 'our-sku']],
        ]]]]),
        'getVariantStockLocations'  => shopifyVariantStockLocations($inventoryPolicy, [['gid://shopify/Location/77', 'Back room', $available]]),
        'GET shop.json'             => ['shop' => ['id' => 1]],
        'getProductsByVariant'      => ShopifyFake::graphql(['products' => ['edges' => []]]),
    ]);

    $result = MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7700']);
    $portfolio->refresh();

    expect(fn () => MatchPortfolioToCurrentShopifyProduct::throwIfRefused($result))->toThrow(ValidationException::class, 'is also stocked at your location')
        ->and(ShopifyFake::calls('ProductVariantAdopt'))->toBeEmpty()
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toBeEmpty()
        ->and($portfolio->platform_product_variant_id)->toBeNull()
        ->and($portfolio->isShopifyVariantAdopted())->toBeFalse()
        ->and($portfolio->errors_response['message'])->toContain('Back room')
        ->and($portfolio->errors_response['message'])->toContain('is also stocked at your location');
})->with([
    'stock at the merchant location'                          => ['DENY', 4],
    'nothing at the merchant location'                        => ['DENY', 0],
    'sells when out of stock and stocked at another location' => ['CONTINUE', 0],
]);

test('matching with the price managed by us sends our price to the merchant variant only, and switching back stops the sends', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopt-price-managed');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'our-sku', 'customer_price' => 12]);

    ShopifyFake::fake([
        'getProductVariantsToAdopt'     => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8800', 'sku' => 'sibling-sku']],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8801', 'sku' => 'our-sku']],
        ]]]]),
        'getVariantStockLocations'      => shopifyVariantStockLocations(),
        'ProductVariantAdopt'           => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8801']], 'userErrors' => []]]),
        'GetVariantInventoryItem'       => ShopifyFake::graphql(['productVariant' => ['inventoryItem' => ['id' => 'gid://shopify/InventoryItem/8801']]]),
        'InventoryActivate'             => ShopifyFake::graphql(['inventoryActivate' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/8'], 'userErrors' => []]]),
        'ProductVariantsBulkUpdate'     => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8801', 'price' => '12.00', 'compareAtPrice' => '20.00']], 'userErrors' => []]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7800', 'gid://shopify/ProductVariant/8801', 'our-sku', '12.00')]),
        'inventoryDeactivate'           => ShopifyFake::graphql(['inventoryDeactivate' => ['userErrors' => []]]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7800', 'title' => 'Merchant Listing', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8801', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/8']]]],
        ]]]]),
    ]);

    $portfolio->update(['data' => ['price_refusal' => 'old refusal']]);
    MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7800', 'manage_price' => true]);
    $portfolio->refresh();

    expect($portfolio->isShopifyVariantAdopted())->toBeTrue()
        ->and($portfolio->isShopifyPriceManagedByUs())->toBeTrue()
        ->and($portfolio->data)->not->toHaveKey('price_refusal')
        ->and(ShopifyFake::calls('ProductVariantsList'))->toBeEmpty()
        ->and(ShopifyFake::calls('ProductVariantsBulkUpdate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('ProductVariantsBulkUpdate')[0]['variables']['variants'][0])->toBe(['id' => 'gid://shopify/ProductVariant/8801', 'price' => '12']);

    $portfolio->update(['data' => array_merge($portfolio->data ?? [], ['price_refusal' => 'old refusal'])]);
    [$switchedOff] = SetShopifyPortfolioPriceManagement::run($portfolio, false);
    expect($portfolio->refresh()->data)->not->toHaveKey('price_refusal');
    [$priced]      = UpdateShopifyProductVariant::run($portfolio->refresh());

    expect($switchedOff)->toBeTrue()
        ->and($priced)->toBeTrue()
        ->and($portfolio->isShopifyPriceManagedByUs())->toBeFalse()
        ->and(ShopifyFake::calls('ProductVariantsBulkUpdate'))->toHaveCount(1);

    [$switchedOn] = SetShopifyPortfolioPriceManagement::run($portfolio, true);

    expect($switchedOn)->toBeTrue()
        ->and(ShopifyFake::calls('ProductVariantsBulkUpdate'))->toHaveCount(2);

    UnlinkRetinaPortfolio::run($portfolio->refresh());

    expect($portfolio->refresh()->isShopifyPriceManagedByUs())->toBeFalse()
        ->and(data_get($portfolio->settings, 'shopify_price_managed_by_us'))->toBeFalse();
});

test('the price switch of a channel only changes its own products linked to a variant the merchant already had', function () {
    Queue::fake();
    $shopifyUser   = shopifyProductChannel($this, 'product-price-switch-scope');
    $channel       = $shopifyUser->customerSalesChannel;
    $adopted       = StorePortfolio::make()->action($channel, $this->product, []);
    $adopted->update(['settings' => ['shopify_variant_adopted' => true]]);
    $secondProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));
    $uploadedByUs  = StorePortfolio::make()->action($channel, $secondProduct, []);
    $otherChannel  = shopifyProductChannel($this, 'product-price-switch-other')->customerSalesChannel;
    $otherAdopted  = StorePortfolio::make()->action($otherChannel, $this->product, []);
    $otherAdopted->update(['settings' => ['shopify_variant_adopted' => true]]);

    ShopifyFake::fake([]);

    $result = SetRetinaShopifyPortfoliosPriceManagement::make()->handle($channel, [
        'portfolios'    => [$adopted->id, $uploadedByUs->id, $otherAdopted->id],
        'managed_by_us' => false,
    ]);

    expect($result)->toBe(['changed' => 1, 'queued' => 0, 'failed' => []])
        ->and(data_get($adopted->refresh()->settings, 'shopify_price_managed_by_us'))->toBeFalse()
        ->and(data_get($uploadedByUs->refresh()->settings, 'shopify_price_managed_by_us'))->toBeNull()
        ->and(data_get($otherAdopted->refresh()->settings, 'shopify_price_managed_by_us'))->toBeNull()
        ->and(ShopifyFake::$requests)->toBeEmpty();
});

test('nothing of ours is ever written to the listing of a variant the merchant already had', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopted-untouched');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'crbask-05a',
        'customer_price'              => 99,
        'platform_product_id'         => 'gid://shopify/Product/7400',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8402',
        'settings'                    => ['shopify_variant_adopted' => true],
    ]);
    $portfolio->refresh();

    ShopifyFake::fake([]);

    UpdateShopifyProductVariant::run($portfolio);
    UpdateShopifyProduct::run($portfolio);
    UpdateShopifyProductDimensions::run($channel, $portfolio);
    [$variantCreated] = StoreShopifyProductVariant::run($portfolio);

    expect(ShopifyFake::$requests)->toBeEmpty()
        ->and($variantCreated)->toBeFalse();
});

test('a portfolio added while its product had no SKO tells the customer why it can not be sent, and gets its sku once the product has one (PRE-97)', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-without-sko');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $orgStock    = $this->product->orgStocks()->first();
    $this->product->orgStocks()->detach();
    $portfolio->update(['sku' => null]);

    ShopifyFake::fake([]);

    expect(StoreShopifyProductVariant::run($portfolio->refresh()))->toBe([false, StoreShopifyProductVariant::NO_SKU_MESSAGE])
        ->and($portfolio->refresh()->errors_response['message'])->toBe(StoreShopifyProductVariant::NO_SKU_MESSAGE)
        ->and($portfolio->sku)->toBeNull();

    $orgStock->tradeUnits()->syncWithoutDetaching([$this->product->tradeUnits()->first()->id => ['quantity' => 1]]);
    SyncProductOrgStocksFromTradeUnits::run($this->product->refresh());
    $expectedSku = StorePortfolio::make()->getSKU($this->product->refresh());

    expect($expectedSku)->not->toBeNull()
        ->and($portfolio->refresh()->sku)->toBe($expectedSku);

    $portfolio->update(['sku' => null]);

    expect(StoreShopifyProductVariant::run($portfolio->refresh()))->toBe([false, 'No Shopify product ID found in portfolio'])
        ->and($portfolio->refresh()->sku)->toBe($expectedSku)
        ->and(ShopifyFake::$requests)->toBeEmpty();
});

test('editing only the price of a shopify portfolio does not overwrite the title and description in shopify', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-price-only-edit');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                 => 'crbask-05a',
        'customer_price'      => 10,
        'platform_product_id' => 'gid://shopify/Product/7400',
    ]);
    $portfolio->refresh();

    ShopifyFake::fake([
        'ProductVariantsList' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'title' => 'Default', 'price' => '9.00', 'updatedAt' => 'x', 'inventoryQuantity' => 1, 'product' => ['id' => 'gid://shopify/Product/7400', 'title' => 'Juego de 3 cestas']]]]]]]),
        'ProductVariantsBulkUpdate' => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8402', 'price' => '12.00', 'compareAtPrice' => '12.00']], 'userErrors' => []]]),
        'getProduct'                => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7400', 'gid://shopify/ProductVariant/8402', 'crbask-05a', '12.00')]),
    ]);

    \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioToCurrentChannel::run($portfolio, [
        'customer_price' => '12',
    ]);

    expect(ShopifyFake::calls('ProductVariantsBulkUpdate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('ProductVariantsBulkUpdate')[0]['variables']['variants'][0])->not->toHaveKey('compareAtPrice')
        ->and(ShopifyFake::calls('productUpdate'))->toBeEmpty();
});

test('a price shopify refuses is only reported to the customer saving it, never thrown at callers such as a bundle update', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-price-refused');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a', 'customer_price' => 10, 'platform_product_id' => 'gid://shopify/Product/7400']);

    ShopifyFake::fake([
        'ProductVariantsList'       => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'title' => 'Default', 'price' => '9.00', 'updatedAt' => 'x', 'inventoryQuantity' => 1, 'product' => ['id' => 'gid://shopify/Product/7400', 'title' => 'Juego de 3 cestas']]]]]]]),
        'ProductVariantsBulkUpdate' => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [], 'userErrors' => [['field' => ['price'], 'message' => 'Price is too high']]]]),
    ]);

    \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioToCurrentChannel::run($portfolio->refresh(), ['customer_price' => '15']);

    expect((float) $portfolio->refresh()->customer_price)->toBe(15.0)
        ->and($portfolio->errors_response['message'] ?? json_encode($portfolio->errors_response))->toContain('Price is too high');

    expect(fn () => \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel::run($shopifyUser->customer, [
        'items'         => [$portfolio->id],
        'pricing_type'  => 'fixed',
        'pricing_value' => 5,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class, $portfolio->item_code.': Saved, but Shopify did not accept the price');
});

test('bulk Save & Publish queues a large selection on shopify-bulk instead of running past the request limit', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-bulk-price-queued');
    $first       = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $first->update(['sku' => 'crbask-05a', 'customer_price' => 10, 'platform_product_id' => 'gid://shopify/Product/7400']);

    $ids = [$first->id];
    foreach (range(1, \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel::SYNC_LIMIT) as $offset) {
        $copy          = $first->replicate(['ulid', 'source_id']);
        $copy->item_id = 900000000 + $offset;
        $copy->save();
        $ids[] = $copy->id;
    }

    ShopifyFake::fake([]);

    app()->setLocale('es');
    $result = \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel::run($shopifyUser->customer, [
        'items'         => $ids,
        'pricing_type'  => 'fixed',
        'pricing_value' => 5,
    ]);
    app()->setLocale('en');

    expect($result)->toBe(['updated' => 0, 'queued' => count($ids)])
        ->and((float) $first->refresh()->customer_price)->toBe(10.0)
        ->and(ShopifyFake::$requests)->toBeEmpty();
    Queue::assertPushedOn('shopify-bulk', \Lorisleiva\Actions\Decorators\JobDecorator::class);
    Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, count($ids));
    Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getParameters()[3] === 'es');
});

function myProductsRowOf(Portfolio $portfolio): array
{
    request()->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', 'portfolios', []))->name('retina.dropshipping.customer_sales_channels.portfolios.index'));

    $rows = \App\Http\Resources\Dropshipping\DropshippingPortfoliosResource::collection(
        \App\Actions\Retina\Dropshipping\Portfolio\IndexRetinaPortfolios::make()->handle($portfolio->customerSalesChannel)
    )->resolve();

    return collect($rows)->firstWhere('id', $portfolio->id);
}

function shopifyPriceAnswer(bool $accepted): array
{
    return [
        'ProductVariantsList'       => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'title' => 'Default', 'price' => '9.00', 'updatedAt' => 'x', 'inventoryQuantity' => 1, 'product' => ['id' => 'gid://shopify/Product/7400', 'title' => 'Juego de 3 cestas']]]]]]]),
        'ProductVariantsBulkUpdate' => ShopifyFake::graphql(['productVariantsBulkUpdate' => $accepted
            ? ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8402', 'price' => '12.00', 'compareAtPrice' => '12.00']], 'userErrors' => []]
            : ['productVariants' => [], 'userErrors' => [['field' => ['price'], 'message' => 'Price is too high']]]]),
        'getProduct'                => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7400', 'gid://shopify/ProductVariant/8402', 'crbask-05a', '12.00')]),
    ];
}

test('a queued bulk price shopify refuses shows on the connected product in My Products instead of failing the job', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-bulk-price-background-refused');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a', 'customer_price' => 10, 'platform_product_id' => 'gid://shopify/Product/7400', 'platform_status' => true, 'status' => true]);

    ShopifyFake::fake(shopifyPriceAnswer(accepted: false));

    \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioPriceInBackground::run($portfolio->refresh(), [
        'pricing_type'  => 'fixed',
        'pricing_value' => 5,
    ]);

    $portfolio->refresh();
    expect(ShopifyFake::calls('ProductVariantsBulkUpdate'))->toHaveCount(1)
        ->and((float) $portfolio->customer_price)->toBe(round($this->product->refresh()->dropshippingBasePrice() + 5, 2))
        ->and($portfolio->platform_status)->toBeTrue()
        ->and(myProductsRowOf($portfolio)['message'])->toBe('Saved, but Shopify did not accept the price: Price is too high');

    \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioPriceInBackground::run($portfolio, ['pricing_type' => 'fixed', 'pricing_value' => 6], false, 'es');

    expect(myProductsRowOf($portfolio->refresh())['message'])->toBe('Guardado, pero Shopify no ha aceptado el precio: Price is too high')
        ->and(app()->getLocale())->toBe('en');
});

test('a queued bulk price for a product removed meanwhile is dropped instead of failing the job', function () {
    $realQueue = Queue::getFacadeRoot();
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-bulk-price-background-removed');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->stats()->delete();
    \App\Models\Dropshipping\Portfolio::whereKey($portfolio->id)->delete();
    Queue::swap($realQueue);

    \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioPriceInBackground::dispatch($portfolio, ['pricing_type' => 'fixed', 'pricing_value' => 5]);

    expect(\App\Models\Dropshipping\Portfolio::find($portfolio->id))->toBeNull();
});

test('a price refusal is cleared from the product once a later price is accepted', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-bulk-price-refusal-cleared');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a', 'customer_price' => 10, 'platform_product_id' => 'gid://shopify/Product/7400', 'platform_status' => true, 'status' => true]);

    ShopifyFake::fake(shopifyPriceAnswer(accepted: false));
    \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioPriceInBackground::run($portfolio->refresh(), ['pricing_type' => 'percent', 'pricing_value' => 20]);
    expect($portfolio->refresh()->data['price_refusal'] ?? null)->toContain('Price is too high');

    ShopifyFake::fake(shopifyPriceAnswer(accepted: true));
    $result = \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel::run($shopifyUser->customer, [
        'items'         => [$portfolio->id],
        'pricing_type'  => 'percent',
        'pricing_value' => 10,
    ]);

    $portfolio->refresh();
    expect($result)->toBe(['updated' => 1, 'queued' => 0])
        ->and($portfolio->data)->not->toHaveKey('price_refusal')
        ->and(myProductsRowOf($portfolio)['message'])->toBe('OK');
});

test('a "Do not follow" bulk save sends no price to shopify and drops an old refusal, and so does unlinking', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-bulk-price-not-follow');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a', 'customer_price' => 10, 'platform_product_id' => 'gid://shopify/Product/7400', 'platform_status' => true, 'status' => true, 'data' => ['price_refusal' => 'old refusal']]);

    ShopifyFake::fake([]);
    \App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioPriceInBackground::run($portfolio->refresh(), ['pricing_type' => 'not_follow']);

    $portfolio->refresh();
    expect(ShopifyFake::$requests)->toBeEmpty()
        ->and((float) $portfolio->customer_price)->toBe(10.0)
        ->and($portfolio->settings['pricing']['type'])->toBe('not_follow')
        ->and(myProductsRowOf($portfolio)['message'])->toBe('OK');

    $portfolio->update(['data' => ['price_refusal' => 'old refusal']]);
    \App\Actions\Retina\Dropshipping\Portfolio\UnlinkRetinaPortfolio::run($portfolio->refresh());

    expect($portfolio->refresh()->data)->not->toHaveKey('price_refusal');
});

test('an order line never falls back by product id onto a portfolio linked to a sibling variant, and unlinking it switches its variant off', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopted-orders');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'crbask-05a',
        'platform_product_id'         => 'gid://shopify/Product/7400',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8402',
        'settings'                    => ['shopify_variant_adopted' => true],
    ]);

    $orderLines = new class () {
        use WithShopifyPortfolioMatching;
    };

    expect($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7400', 'gid://shopify/ProductVariant/8401', 'first-sibling'))->toBeNull()
        ->and($portfolio->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8402')
        ->and($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7400', 'gid://shopify/ProductVariant/8402', 'crbask-05a')?->id)->toBe($portfolio->id);

    $portfolio->update(['settings' => []]);
    expect($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7400', 'gid://shopify/ProductVariant/8499', 'unknown')?->id)->toBe($portfolio->id);

    $portfolio->refresh()->update(['platform_product_variant_id' => 'gid://shopify/ProductVariant/8402', 'platform_sku' => 'MERCHANT-8402', 'settings' => ['shopify_variant_adopted' => true]]);

    ShopifyFake::fake([
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [
            ['node' => ['id' => 'gid://shopify/ProductVariant/8401', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/1']]]],
            ['node' => ['id' => 'gid://shopify/ProductVariant/8402', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/2']]]],
        ]]]]),
        'inventoryDeactivate'           => ShopifyFake::graphql(['inventoryDeactivate' => ['userErrors' => []]]),
    ]);

    UnlinkRetinaPortfolio::run($portfolio->refresh());
    $portfolio->refresh();

    expect(ShopifyFake::calls('inventoryDeactivate')[0]['variables']['inventoryLevelId'])->toBe('gid://shopify/InventoryLevel/2')
        ->and($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->platform_sku)->toBeNull()
        ->and($portfolio->isShopifyVariantAdopted())->toBeFalse();
});

test('removing a portfolio linked to one variant switches off that variant and leaves its siblings stocked', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-deactivate-variant');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/7400', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8402', 'settings' => []]);
    $portfolio->markShopifyVariantAdopted(true);

    $levels = fn (array $variantLevels) => ShopifyFake::graphql(['product' => ['variants' => ['edges' => array_map(
        fn (string $variantId, string $levelId) => ['node' => ['id' => 'gid://shopify/ProductVariant/'.$variantId, 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/'.$levelId]]]],
        array_keys($variantLevels),
        $variantLevels
    )]]]);

    ShopifyFake::fake([
        'getProductInventoryAtLocation' => $levels(['8401' => '1', '8402' => '2']),
        'inventoryDeactivate'           => ShopifyFake::graphql(['inventoryDeactivate' => ['userErrors' => []]]),
    ]);

    expect(DeactivateShopifyProduct::run($portfolio->refresh()))->toBeTrue()
        ->and(ShopifyFake::calls('inventoryDeactivate')[0]['variables']['inventoryLevelId'])->toBe('gid://shopify/InventoryLevel/2');

    $portfolio->markShopifyVariantAdopted(false);
    DeactivateShopifyProduct::run($portfolio->refresh());

    expect(ShopifyFake::calls('inventoryDeactivate')[1]['variables']['inventoryLevelId'])->toBe('gid://shopify/InventoryLevel/1');
});

test('matching refuses to link, and creates nothing, when two variants of the product carry our sku', function (array $variantSkus) {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopt-refused-'.Str::random(6));
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'twin-sku']);

    ShopifyFake::fake([
        'getVariantStockLocations'     => shopifyVariantStockLocations(),
        'getProductVariantsToAdopt' => Http::sequence()
            ->push(ShopifyFake::graphql(['product' => ['variants' => ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 'v1'], 'edges' => [
                ['node' => ['id' => 'gid://shopify/ProductVariant/8501', 'sku' => $variantSkus[0]]],
            ]]]]))
            ->push(ShopifyFake::graphql(['product' => ['variants' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [
                ['node' => ['id' => 'gid://shopify/ProductVariant/8502', 'sku' => $variantSkus[1]]],
            ]]]])),
        'GET shop.json'             => ['shop' => ['id' => 1]],
        'getProductsByVariant'      => ShopifyFake::graphql(['products' => ['edges' => []]]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::run($portfolio->refresh(), ['shopify_product_id' => 'gid://shopify/Product/7500']);
    $portfolio->refresh();

    expect(ShopifyFake::calls('ProductVariantsCreate'))->toBeEmpty()
        ->and(ShopifyFake::calls('ProductVariantAdopt'))->toBeEmpty()
        ->and($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->platform_product_variant_id)->toBeNull()
        ->and(ShopifyFake::calls('getProductVariantsToAdopt')[1]['variables']['cursor'])->toBe('v1')
        ->and($portfolio->errors_response['message'])->toContain('twin-sku');
})->with([
    'two variants share it, the second on a later page' => [['twin-sku', 'TWIN-SKU']],
]);

test('the product picker says which existing variant a portfolio will link to, never on a single-variant product, which gets our own variant', function () {
    $shopifyUser = shopifyProductChannel($this, 'product-picker-hint');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'crbask-05a']);

    $listedProduct = fn (string $id, array $skus) => ['node' => ['id' => 'gid://shopify/Product/'.$id, 'title' => 'Listed '.$id, 'handle' => 'listed-'.$id, 'vendor' => 'Vendor', 'variants' => ['edges' => array_map(fn (string $sku) => ['node' => ['sku' => $sku]], $skus)], 'images' => ['edges' => []]]];

    ShopifyFake::fake([
        'listProducts' => ShopifyFake::graphql(['products' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [
            $listedProduct('7601', ['CRBASK-05A', 'crbask-05b']),
            $listedProduct('7602', ['crbask-05a']),
            $listedProduct('7603', ['other-1', 'other-2']),
            $listedProduct('7604', ['crbask-05a', ...array_map(fn (int $position) => 'filler-'.$position, range(1, 9))]),
        ]]]),
    ]);

    $products = GetShopifyProducts::make()->handle($channel, ['portfolio' => $portfolio->id])['products'];

    expect(Arr::pluck($products, 'variant_to_link'))->toBe(['CRBASK-05A', null, null, null])
        ->and(GetShopifyProducts::make()->handle($channel, [])['products'][0])->not->toHaveKey('variant_to_link');
});

test('the product picker reads the store again when asked, so a listing just created in Shopify can be matched', function () {
    $shopifyUser = shopifyProductChannel($this, 'product-picker-refresh');
    $channel     = $shopifyUser->customerSalesChannel;

    $listing = fn (string $id) => ShopifyFake::graphql(['products' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [
        ['node' => ['id' => 'gid://shopify/Product/'.$id, 'title' => 'Listed '.$id, 'handle' => 'listed-'.$id, 'vendor' => 'Vendor', 'variants' => ['edges' => [['node' => ['sku' => 'sku-'.$id]]]], 'images' => ['edges' => []]]],
    ]]]);

    ShopifyFake::fake([
        'listProducts' => Http::sequence()->push($listing('7651'))->push($listing('7652')),
    ]);

    expect(Arr::pluck(GetShopifyProducts::make()->handle($channel, [])['products'], 'id'))->toBe(['gid://shopify/Product/7651'])
        ->and(Arr::pluck(GetShopifyProducts::make()->handle($channel, [])['products'], 'id'))->toBe(['gid://shopify/Product/7651'])
        ->and(Arr::pluck(GetShopifyProducts::make()->handle($channel, ['refresh' => true])['products'], 'id'))->toBe(['gid://shopify/Product/7652'])
        ->and(ShopifyFake::calls('listProducts'))->toHaveCount(2);
});

test('bulk matching links portfolios by sku to the active listings and skips ambiguous skus', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-bulk-match');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'BULK-1']);
    $quotedPortfolio = StorePortfolio::make()->action($channel, \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50])), []);
    $quotedPortfolio->update(['sku' => 'Box "A" 1']);

    $variantEdge = fn (string $sku, string $productId, string $status) => ['node' => ['sku' => $sku, 'product' => ['id' => $productId, 'status' => $status]]];

    ShopifyFake::fake([
        'listProductVariants' => Http::sequence()
            ->push(ShopifyFake::graphql(['productVariants' => ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 'c1'], 'edges' => [$variantEdge('bulk-1', 'gid://shopify/Product/7300', 'ACTIVE'), $variantEdge('draft-1', 'gid://shopify/Product/7301', 'DRAFT')]]]))
            ->push(ShopifyFake::graphql(['productVariants' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [$variantEdge('BOX "A" 1', 'gid://shopify/Product/7302', 'ACTIVE'), $variantEdge('box "a" 1', 'gid://shopify/Product/7303', 'ACTIVE')]]])),
    ]);

    \Illuminate\Support\Facades\Event::fake([\App\Events\RetinaBulkMatchFinishedEvent::class]);

    $result = MatchBulkPortfoliosToPlatform::run($channel, ['manage_price' => true]);

    expect(ShopifyFake::calls('listProductVariants'))->toHaveCount(2)
        ->and(ShopifyFake::calls('listProductVariants')[1]['variables']['cursor'])->toBe('c1')
        ->and(ShopifyFake::calls('listProductVariants')[0]['variables']['query'])->toContain('sku:"BULK-1"')
        ->and(ShopifyFake::calls('listProductVariants')[0]['variables']['query'])->toContain('sku:"Box \\"A\\" 1"')
        ->and($result)->toBe(['matched' => 1, 'ignored' => 1]);
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\RetinaBulkMatchFinishedEvent::class, fn ($event) => $event->customerId === $channel->customer_id
        && $event->customerSalesChannelId === $channel->id
        && $event->broadcastWith() === ['customer_sales_channel_id' => $channel->id, 'matched' => 1, 'ignored' => 1]
        && $event->broadcastOn()[0]->name === 'private-retina.'.$channel->customer_id.'.customer');
    MatchPortfolioToCurrentShopifyProduct::assertPushed(fn ($action, $parameters) => $parameters[0]->id === $portfolio->id && $parameters[1] === ['shopify_product_id' => 'gid://shopify/Product/7300', 'manage_price' => true]);
});

test('shopify sku lookup asks 50 skus at a time and drops a chunk it could not read in full', function () {
    $shopifyUser = shopifyProductChannel($this, 'product-sku-chunks');
    $skus        = array_map(fn (int $position) => 'CHUNK-'.$position, range(1, 51));

    $variantEdge = fn (string $sku, string $productId) => ['node' => ['sku' => $sku, 'product' => ['id' => $productId, 'status' => 'ACTIVE']]];

    ShopifyFake::fake([
        'listProductVariants' => Http::sequence()
            ->push(ShopifyFake::graphql(['productVariants' => ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 'c1'], 'edges' => [$variantEdge('chunk-1', 'gid://shopify/Product/7701')]]]))
            ->push(ShopifyFake::graphql([], [['message' => 'Throttled']]))
            ->push(ShopifyFake::graphql(['productVariants' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [$variantEdge('CHUNK-51', 'gid://shopify/Product/7751')]]])),
    ]);

    $calls = fn () => ShopifyFake::calls('listProductVariants');

    expect(\App\Actions\Dropshipping\Shopify\Product\GetShopifyListedSkus::run($shopifyUser, $skus))->toBe(['chunk-51' => 'gid://shopify/Product/7751'])
        ->and($calls())->toHaveCount(3)
        ->and(substr_count($calls()[0]['variables']['query'], ' OR '))->toBe(49)
        ->and($calls()[1]['variables']['cursor'])->toBe('c1')
        ->and($calls()[2]['variables']['cursor'])->toBeNull()
        ->and($calls()[2]['variables']['query'])->toBe('sku:"CHUNK-51"');
});

test('the stock push heals a stale variant id by sku, applies threshold and cap, records failures per line and activates unstocked items', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-stock');
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 10, 'stock_threshold' => 3]);

    $this->product->update(['available_quantity' => 25]);
    $secondProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));
    $secondProduct->update(['available_quantity' => 2]);

    $fresh = StorePortfolio::make()->action($channel, $this->product, []);
    $fresh->update(['platform_product_id' => 'gid://shopify/Product/7400', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8400', 'platform_status' => true]);
    $stale = StorePortfolio::make()->action($channel, $secondProduct, []);
    $stale->update(['platform_product_id' => 'gid://shopify/Product/7401', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/dead', 'platform_status' => true]);

    $variantEdge = fn (string $id, string $sku) => ['node' => ['id' => "gid://shopify/ProductVariant/$id", 'sku' => $sku, 'inventoryItem' => ['id' => "gid://shopify/InventoryItem/$id"]]];
    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => match ($id) {
            'gid://shopify/Product/7400' => ['id' => $id, 'variants' => ['edges' => [$variantEdge('8400', '')]]],
            'gid://shopify/Product/7401' => ['id' => $id, 'variants' => ['edges' => [$variantEdge('8402', 'other-sku'), $variantEdge('8401', strtoupper($secondProduct->code))]]],
            default                      => null,
        }, $variables['ids'])]),
        'inventorySetQuantities' => ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => [['field' => ['input', 'quantities', '1', 'inventoryItemId'], 'message' => 'The specified inventory item is not stocked at the location.']]]]),
    ]);

    BulkUpdateShopifyPortfolio::run($channel->id);

    $ids        = ShopifyFake::calls('getProductsVariants')[0]['variables']['ids'];
    $quantities = ShopifyFake::calls('inventorySetQuantities')[0]['variables']['input']['quantities'];
    expect(array_is_list($ids))->toBeTrue()
        ->and($ids)->toBe(['gid://shopify/Product/7400', 'gid://shopify/Product/7401'])
        ->and($quantities)->toBe([
            ['inventoryItemId' => 'gid://shopify/InventoryItem/8400', 'locationId' => 'gid://shopify/Location/1001', 'quantity' => 10],
            ['inventoryItemId' => 'gid://shopify/InventoryItem/8401', 'locationId' => 'gid://shopify/Location/1001', 'quantity' => 0],
        ])
        ->and(ShopifyFake::calls('inventorySetQuantities')[0]['variables']['input']['ignoreCompareQuantity'])->toBeTrue()
        ->and($fresh->refresh()->last_stock_value)->toBe(10)
        ->and($fresh->stock_last_updated_at)->not->toBeNull()
        ->and($stale->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8401')
        ->and($stale->stock_last_fail_updated_at)->not->toBeNull()
        ->and($stale->stock_last_updated_at)->toBeNull();
    StoreShopifyLocationToProductVariant::assertPushed(fn ($action, $parameters) => $parameters[0]->id === $stale->id);

    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => ['id' => $id, 'variants' => ['edges' => [$variantEdge(Str::afterLast($id, '/') === '7400' ? '8400' : '8401', '')]]], $variables['ids'])]),
        'inventorySetQuantities' => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]),
    ]);
    BulkUpdateShopifyPortfolio::run($channel->id);
    expect($fresh->refresh()->stock_last_fail_updated_at)->not->toBeNull();
});

test('a stock push that outlives the access of the store renews it and goes on sending stock', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'long-stock-push-'.Str::lower(Str::random(6)));
    $channel     = $shopifyUser->customerSalesChannel;
    $shopifyUser->forceFill([
        'password'                                 => 'fake-first-token',
        'shopify_offline_refresh_token'            => \Illuminate\Support\Facades\Crypt::encryptString('fake-refresh-token'),
        'shopify_offline_access_token_expires_at'  => now()->addSeconds(75),
        'shopify_offline_refresh_token_expires_at' => now()->addDays(90),
    ])->save();
    $this->product->update(['available_quantity' => 25]);
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/7490', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8490', 'platform_status' => true]);

    ShopifyFake::fake([
        'getProductsVariants'    => function () {
            $this->travel(80)->seconds();

            return ShopifyFake::graphql(['nodes' => [shopifyProductNode('gid://shopify/Product/7490', 'gid://shopify/ProductVariant/8490', $this->product->code)]]);
        },
        'POST access_token'      => ['access_token' => 'fake-second-token', 'expires_in' => 3600, 'refresh_token' => 'fake-next-refresh-token', 'refresh_token_expires_in' => 7776000],
        'inventorySetQuantities' => fn (array $variables, \Illuminate\Http\Client\Request $request) => $request->hasHeader('X-Shopify-Access-Token', 'fake-second-token')
            ? ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => []]])
            : Http::response(['errors' => '[API] Invalid API key or access token'], 401),
    ]);

    BulkUpdateShopifyPortfolio::run($channel->id);

    expect(ShopifyFake::calls('POST access_token'))->toHaveCount(1)
        ->and(ShopifyFake::calls('inventorySetQuantities'))->toHaveCount(1)
        ->and($portfolio->refresh()->stock_last_updated_at)->not->toBeNull()
        ->and($portfolio->stock_last_fail_updated_at)->toBeNull();
});

test('the stock push stores each product log with its outcome in one insert, stamps only the products shopify took and fails every product of a chunk shopify refuses', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-stock-rows');
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 0, 'stock_threshold' => 0]);

    $newProduct = fn (int $available) => tap(\App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50])))
        ->update(['available_quantity' => $available, 'is_for_sale' => true]);

    $portfolios = collect([12, 7, 4, 9, 7])->map(function (int $available, int $index) use ($channel, $newProduct) {
        $portfolio = StorePortfolio::make()->action($channel, $newProduct($available), []);
        $portfolio->update(['platform_product_id' => 'gid://shopify/Product/76'.$index, 'platform_product_variant_id' => 'gid://shopify/ProductVariant/86'.$index, 'platform_status' => true]);
        \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $portfolio->id)->update(['updated_at' => '2026-01-01 00:00:00']);

        return $portfolio->refresh();
    });
    [$active, $draft, $refused, $gone, $activeToo] = $portfolios->all();

    $variantEdge = fn (int $index) => ['node' => ['id' => 'gid://shopify/ProductVariant/86'.$index, 'sku' => '', 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/86'.$index]]];
    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => match ($id) {
            'gid://shopify/Product/760' => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [$variantEdge(0)]]],
            'gid://shopify/Product/761' => ['id' => $id, 'status' => 'DRAFT', 'variants' => ['edges' => [$variantEdge(1)]]],
            'gid://shopify/Product/762' => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [$variantEdge(2)]]],
            'gid://shopify/Product/764' => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [$variantEdge(4)]]],
            default                     => null,
        }, $variables['ids'])]),
        'inventorySetQuantities' => ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => [['field' => ['input', 'quantities', '2', 'quantity'], 'message' => 'Quantity is not allowed']]]]),
    ]);

    $logsOf = fn (Portfolio $portfolio) => PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->orderBy('id')->get();
    $firstRun = $this->freezeSecond();
    $statements = [];
    \Illuminate\Support\Facades\DB::listen(function ($query) use (&$statements) {
        $statements[] = $query->sql;
    });
    BulkUpdateShopifyPortfolio::run($channel->id);
    $statementsLike = fn (string $start) => count(array_filter($statements, fn (string $sql) => str_starts_with($sql, $start)));
    expect($statementsLike('insert into "platform_portfolio_logs"'))->toBe(1)
        ->and($statementsLike('update "platform_portfolio_logs"'))->toBe(0)
        ->and($statementsLike('update "portfolios" set "stock_last_fail_updated_at"'))->toBe(1)
        ->and($statementsLike('update "portfolios" set "last_stock_value"'))->toBe(1)
        ->and($statementsLike('select * from "customer_sales_channels"'))->toBe(1)
        ->and($statementsLike('select * from "platforms"'))->toBe(1);

    $quantities = collect(ShopifyFake::calls('inventorySetQuantities')[0]['variables']['input']['quantities'])->pluck('quantity', 'inventoryItemId');
    expect($quantities->all())->toBe(['gid://shopify/InventoryItem/860' => 12, 'gid://shopify/InventoryItem/861' => 7, 'gid://shopify/InventoryItem/862' => 4, 'gid://shopify/InventoryItem/864' => 7]);

    foreach ([$active, $draft, $activeToo] as $portfolio) {
        $portfolio->refresh();
        expect($portfolio->last_stock_value)->toBe($quantities['gid://shopify/InventoryItem/'.Str::after($portfolio->platform_product_variant_id, 'ProductVariant/')])
            ->and($portfolio->stock_last_updated_at->equalTo($firstRun))->toBeTrue()
            ->and($portfolio->updated_at->equalTo($firstRun))->toBeTrue()
            ->and($portfolio->stock_last_fail_updated_at)->toBeNull();
    }
    foreach ([$refused, $gone] as $portfolio) {
        $portfolio->refresh();
        expect($portfolio->last_stock_value)->toBeNull()
            ->and($portfolio->stock_last_updated_at)->toBeNull()
            ->and($portfolio->stock_last_fail_updated_at->equalTo($firstRun))->toBeTrue();
    }
    expect($gone->only(['exist_in_platform', 'platform_status']))->toBe(['exist_in_platform' => false, 'platform_status' => false])
        ->and($refused->platform_status)->toBeTrue();

    $platformType = $channel->platform->type;
    $outcomes     = [
        $active->id    => [PlatformPortfolioLogsStatusEnum::OK, null],
        $activeToo->id => [PlatformPortfolioLogsStatusEnum::OK, null],
        $draft->id     => [PlatformPortfolioLogsStatusEnum::OK, 'Stock sent, but this product is draft in your Shopify store, so it is not for sale there'],
        $refused->id   => [PlatformPortfolioLogsStatusEnum::FAIL, 'Quantity is not allowed'],
        $gone->id      => [PlatformPortfolioLogsStatusEnum::FAIL, 'This product is no longer in your Shopify store'],
    ];
    foreach ($portfolios as $portfolio) {
        $logs = $logsOf($portfolio);
        expect($logs)->toHaveCount(1)
            ->and($logs[0]->only(['group_id', 'organisation_id', 'shop_id', 'customer_id', 'customer_sales_channel_id', 'platform_id', 'platform_type', 'status', 'type', 'response']))->toBe([
                'group_id'                  => $portfolio->group_id,
                'organisation_id'           => $portfolio->organisation_id,
                'shop_id'                   => $portfolio->shop_id,
                'customer_id'               => $portfolio->customer_id,
                'customer_sales_channel_id' => $channel->id,
                'platform_id'               => $portfolio->platform_id,
                'platform_type'             => $platformType->value,
                'status'                    => $outcomes[$portfolio->id][0],
                'type'                      => PlatformPortfolioLogsTypeEnum::UPDATE_STOCK,
                'response'                  => $outcomes[$portfolio->id][1],
            ])
            ->and($logs[0]->created_at->equalTo($firstRun))->toBeTrue()
            ->and($logs[0]->updated_at->equalTo($firstRun))->toBeTrue();
    }
    Queue::fake();
    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [$variantEdge((int) Str::after($id, 'Product/76'))]]], $variables['ids'])]),
        'inventorySetQuantities' => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]),
    ]);
    $this->travel(1)->minutes();
    $secondRun = now();
    BulkUpdateShopifyPortfolio::run($channel->id);

    foreach ($portfolios as $portfolio) {
        $before = $portfolio->only(['last_stock_value', 'stock_last_updated_at']);
        $portfolio->refresh();
        expect($portfolio->stock_last_fail_updated_at->equalTo($secondRun))->toBeTrue()
            ->and($portfolio->last_stock_value)->toBe($before['last_stock_value'])
            ->and($portfolio->stock_last_updated_at?->toDateTimeString())->toBe($before['stock_last_updated_at']?->toDateTimeString())
            ->and($logsOf($portfolio))->toHaveCount(2)
            ->and($logsOf($portfolio)[1]->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL)
            ->and($logsOf($portfolio)[1]->response)->toContain('Throttled');
    }
});

test('the six-hourly stock push only queues open channels that want stock updates and are live on shopify', function () {
    Queue::fake();
    $live = shopifyProductChannel($this, 'stock-live')->customerSalesChannel;
    $live->update(['stock_update' => true, 'platform_status' => true]);
    $paused = shopifyProductChannel($this, 'stock-paused')->customerSalesChannel;
    $paused->update(['stock_update' => false, 'platform_status' => true]);
    $broken = shopifyProductChannel($this, 'stock-broken')->customerSalesChannel;
    $broken->update(['stock_update' => true, 'platform_status' => false]);

    UpdateShopifyInventory::run();

    BulkUpdateShopifyPortfolio::assertPushed(fn ($action, $parameters) => $parameters[0] === $live->id);
    BulkUpdateShopifyPortfolio::assertNotPushed(fn ($action, $parameters) => in_array($parameters[0], [$paused->id, $broken->id]));
});

test('outbound shopify calls are blocked in tests unless every http request is faked', function () {
    expect(PlatformOutboundGuard::blocks('Shopify'))->toBeTrue();

    $shopifyUser = shopifyProductChannel($this, 'no-client');
    [$status, $message] = RetrieveShopifyAssignedOrders::run($shopifyUser);
    expect($status)->toBeFalse()->and($message)->toContain('Failed to initialize');

    Http::preventStrayRequests();
    expect(PlatformOutboundGuard::blocks('Shopify'))->toBeFalse();
});

test('a store that cannot give us a client is reported once a day, not on every call', function () {
    Http::preventStrayRequests();

    $unavailable = new class () extends ShopifyUser {
        public function api(): \Gnikyt\BasicShopifyAPI\BasicShopifyAPI
        {
            throw new \Osiset\ShopifyApp\Exceptions\OAuthTokenRefreshException('This store is unavailable');
        }
    };
    $unavailable->forceFill(shopifyProductChannel($this, 'frozen-store')->getAttributes());
    $unavailable->exists = true;

    \Illuminate\Support\Facades\Cache::forget('shopify-client-failure:'.$unavailable->id);

    expect($unavailable->getShopifyClient())->toBeNull()
        ->and(\Illuminate\Support\Facades\Cache::has('shopify-client-failure:'.$unavailable->id))->toBeTrue()
        ->and($unavailable->getShopifyClient(true))->toBeNull();
});

test('an upload throwing a non-Exception error records it on the portfolio instead of vanishing', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-throws');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'UP-2']);

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate' => fn () => throw new Error('Call to a member function on null'),
    ]);

    StoreNewProductToCurrentShopify::make()->asJob(null, $portfolio, ['cache_key' => 'upload_progress_test', 'total' => 1]);
    $portfolio->refresh();

    expect($portfolio->platform_product_id)->toBeNull()
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->errors_response)->not->toBeNull()
        ->and($portfolio->errors_response['message'])->toContain('Something went wrong on our side');

    expect(fn () => StoreNewProductToCurrentShopify::make()->asJob(null, $portfolio->refresh()))
        ->toThrow(Error::class);
});

test('a retina customer reads the shopify listings of their own channel and never those of another customer', function () {
    $ownChannel   = shopifyProductChannel($this, 'retina-own-listings')->customerSalesChannel;
    $otherChannel = shopifyProductChannel($this, 'retina-other-listings')->customerSalesChannel;

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    actingAs(createWebUser($ownChannel->customer), 'retina');

    ShopifyFake::fake([
        'listProducts' => ShopifyFake::graphql(['products' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [
            ['node' => ['id' => 'gid://shopify/Product/7701', 'title' => 'Own Listing', 'handle' => 'own-listing', 'vendor' => 'Vendor', 'variants' => ['edges' => [['node' => ['sku' => 'own-1']]]], 'images' => ['edges' => []]]],
        ]]]),
    ]);

    $this->getJson(route('retina.json.dropshipping.customer_sales_channel.shopify_products', $otherChannel->id))->assertForbidden();
    expect(ShopifyFake::calls('listProducts'))->toBeEmpty();

    $this->getJson(route('retina.json.dropshipping.customer_sales_channel.shopify_products', $ownChannel->id))
        ->assertOk()
        ->assertJsonPath('products.0.name', 'Own Listing');
});

test('a store missing the shipping scope is sent by the retina notice straight to shopify to approve it again (INI-190)', function () {
    $shopifyUser = shopifyProductChannel($this, 'retina-missing-scope');
    $channel     = $shopifyUser->customerSalesChannel;
    $shopifyUser->update(['data' => ['delivery_profile' => ['missing_shipping_scope' => true]]]);

    Config::set('inertia.pages.paths', [resource_path('js/Pages/Retina')]);
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    actingAs(StoreWebUser::make()->action($channel->customer, ['username' => 'missing-scope', 'email' => 'missing-scope@testmail.com', 'password' => 'test']), 'retina');

    $this->get(route('retina.dropshipping.customer_sales_channels.show', $channel->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('shopify_permission_notice.url', route('pupil.authenticate', ['shop' => $shopifyUser->name])));

    $shopifyUser->update(['data' => ['delivery_profile' => ['missing_shipping_scope' => false]]]);

    $this->get(route('retina.dropshipping.customer_sales_channels.show', $channel->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('shopify_permission_notice', null));
});

test('a store that still holds the fulfilment service of an earlier login is told to uninstall the app, until the service answers to the current login (INI-826)', function () {
    $shopifyUser = shopifyProductChannel($this, 'retina-stuck-service');
    $channel     = $shopifyUser->customerSalesChannel;
    $serviceId   = 'gid://shopify/FulfillmentService/826?id=true';
    $holds       = fn (?string $callbackUrl) => $shopifyUser->update(['shopify_fulfilment_service_id' => $serviceId, 'data' => ['shop' => ['fulfillmentServices' => [
        ['id' => 'gid://shopify/FulfillmentService/manual', 'serviceName' => 'Manual', 'callbackUrl' => null],
        ['id' => $serviceId, 'serviceName' => 'aiku-x', 'callbackUrl' => $callbackUrl],
    ]]]]);

    Config::set('inertia.pages.paths', [resource_path('js/Pages/Retina')]);
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    actingAs(StoreWebUser::make()->action($channel->customer, ['username' => 'stuck-service', 'email' => 'stuck-service@testmail.com', 'password' => 'test']), 'retina');
    $expectUrl = fn (?string $url) => $this->get(route('retina.dropshipping.customer_sales_channels.show', $channel->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('customer_sales_channel.shopify_uninstall_url', $url));

    $channel->update(['can_connect_to_platform' => true]);
    $uninstallUrl = 'https://admin.shopify.com/store/'.Str::before($shopifyUser->name, '.').'/settings/apps';
    $otherLogin   = shopifyProductChannel($this, 'retina-live-sibling');
    $holds('https://aiku.io/webhooks/shopify/'.$otherLogin->id);
    $expectUrl($uninstallUrl);

    $otherLogin->update(['name' => $shopifyUser->name]);
    $expectUrl(null);

    $holds('https://aiku.io/webhooks/shopify/99999999');
    $channel->update(['can_connect_to_platform' => false]);
    $expectUrl(null);

    $channel->update(['can_connect_to_platform' => true]);
    $expectUrl($uninstallUrl);

    $retarget = fn () => AdoptShopifyFulfilmentService::make()->retarget($channel->fresh(), $serviceId);
    ShopifyFake::fake(['fulfillmentServiceUpdate' => ShopifyFake::graphql(['fulfillmentServiceUpdate' => ['fulfillmentService' => null, 'userErrors' => [['field' => ['id'], 'message' => 'Fulfillment service could not be found.']]]])]);
    expect($retarget()[0])->toBeFalse()
        ->and($shopifyUser->fresh()->hasFulfilmentServiceOfAnotherLogin())->toBeTrue();

    ShopifyFake::fake(['fulfillmentServiceUpdate' => ShopifyFake::graphql(['fulfillmentServiceUpdate' => null])]);
    expect($retarget()[0])->toBeFalse()
        ->and($shopifyUser->fresh()->hasFulfilmentServiceOfAnotherLogin())->toBeTrue();

    ShopifyFake::fake(['fulfillmentServiceUpdate' => ShopifyFake::graphql(['fulfillmentServiceUpdate' => ['fulfillmentService' => ['id' => $serviceId], 'userErrors' => []]])]);
    expect($retarget()[0])->toBeTrue();
    $expectUrl(null);

    $holds(null);
    $expectUrl(null);
});

test('the shopify picker reads a cold catalogue on the queue and answers loading until it is cached', function () {
    $channel = shopifyProductChannel($this, 'retina-cold-listings')->customerSalesChannel;

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    actingAs(StoreWebUser::make()->action($channel->customer, ['username' => 'cold-listings', 'email' => 'cold-listings@testmail.com', 'password' => 'test']), 'retina');

    ShopifyFake::fake([
        'listProducts' => ShopifyFake::graphql(['products' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [
            ['node' => ['id' => 'gid://shopify/Product/7801', 'title' => 'Queued Listing', 'handle' => 'queued-listing', 'vendor' => 'Vendor', 'variants' => ['edges' => [['node' => ['sku' => 'queued-1']]]], 'images' => ['edges' => []]]],
        ]]]),
    ]);

    Queue::fake();

    $this->getJson(route('retina.json.dropshipping.customer_sales_channel.shopify_products', $channel->id))
        ->assertOk()
        ->assertJsonPath('loading', true)
        ->assertJsonPath('products', []);

    expect(ShopifyFake::calls('listProducts'))->toBeEmpty();
    \App\Actions\Dropshipping\Shopify\Product\CacheShopifyListedProducts::assertPushed(1);

    \App\Actions\Dropshipping\Shopify\Product\CacheShopifyListedProducts::run($channel->user->id);

    $this->getJson(route('retina.json.dropshipping.customer_sales_channel.shopify_products', $channel->id))
        ->assertOk()
        ->assertJsonPath('loading', false)
        ->assertJsonPath('products.0.name', 'Queued Listing');
});

test('retina refuses the portfolio, api dashboard and basket line of another customer and serves the customer own', function () {
    $ownChannel     = shopifyProductChannel($this, 'retina-own-guard')->customerSalesChannel;
    $otherChannel   = shopifyProductChannel($this, 'retina-other-guard')->customerSalesChannel;
    $ownPortfolio   = StorePortfolio::make()->action($ownChannel, $this->product, []);
    $otherPortfolio = StorePortfolio::make()->action($otherChannel, $this->product, []);
    $basketLine = fn (Customer $customer) => StoreTransaction::make()->action(
        StoreOrder::make()->action($customer, ['reference' => 'guard-'.$customer->id, 'date' => date('Y-m-d'), 'customer_id' => $customer->id, 'delivery_address' => new Address(Address::factory()->definition()), 'billing_address' => new Address(Address::factory()->definition())]),
        $this->product->historicAsset,
        Transaction::factory()->definition()
    );
    $ownLine   = $basketLine($ownChannel->customer);
    $otherLine = $basketLine($otherChannel->customer);

    $website = LaunchWebsite::make()->action(createWebsite($this->shop));
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($website);
    $username = 'guard-'.Str::lower(Str::random(8));
    actingAs(StoreWebUser::make()->action($ownChannel->customer, ['username' => $username, 'email' => $username.'@testmail.com', 'password' => 'test']), 'retina');
    MatchPortfolioToCurrentShopifyProduct::mock()->shouldReceive('handle')->twice()
        ->withArgs(fn (Portfolio $portfolio, array $modelData) => $modelData['shopify_product_id'] === 'gid://shopify/Product/1')
        ->andReturn([true, 'gid://shopify/ProductVariant/1']);
    $manualChannel = fn (Customer $customer) => StoreCustomerSalesChannel::make()->action($customer, Platform::where('type', PlatformTypeEnum::MANUAL)->first(), []);

    $this->postJson(route('retina.models.portfolio.match_to_existing_shopify_product', $otherPortfolio->id), ['shopify_product_id' => 'gid://shopify/Product/1'])->assertForbidden();
    $this->get(route('retina.dropshipping.customer_sales_channels.api.dashboard', $otherChannel->slug))->assertForbidden();
    $this->getJson(route('retina.json.basket_transaction_product_data', $otherLine->id))->assertForbidden();
    $this->get(route('retina.dropshipping.customer_sales_channels.client.index', $manualChannel($otherChannel->customer)->slug))->assertForbidden();

    $this->postJson(route('retina.models.portfolio.match_to_existing_shopify_product', $ownPortfolio->id), ['shopify_product_id' => 'gid://shopify/Product/1'])->assertSuccessful();
    $this->postJson(route('retina.models.portfolio.match_to_existing_shopify_product', [$ownPortfolio->id, 'platform_product_id' => 'gid://shopify/Product/1']))->assertSuccessful();
    $this->get(route('retina.dropshipping.customer_sales_channels.api.dashboard', $ownChannel->slug))->assertOk()
        ->assertInertia(fn ($page) => $page->where('showcase.staging_url', 'https://canary.'.$website->domain.'/app'));
    $this->get(route('retina.dropshipping.customer_sales_channels.client.index', $manualChannel($ownChannel->customer)->slug))->assertOk();
    $ownManualChannel = $manualChannel($ownChannel->customer);
    $this->get(route('retina.dropshipping.customer_sales_channels.show', $ownManualChannel->slug))->assertOk()
        ->assertInertia(fn ($page) => $page->where('pageHead.actions.0.key', 'api')
            ->where('pageHead.actions.0.route.name', 'retina.dropshipping.customer_sales_channels.api.dashboard')
            ->where('pageHead.actions.0.route.parameters.customerSalesChannel', $ownManualChannel->slug));
    $this->get(route('retina.dropshipping.customer_sales_channels.show', $ownChannel->slug))->assertOk()
        ->assertInertia(fn ($page) => $page->where('pageHead.actions.0', []));
    $ownClient        = StoreCustomerClient::make()->action($ownManualChannel, CustomerClient::factory()->definition());
    $staffUsername = 'staff-'.Str::lower(Str::random(8));
    $staffWebUser  = StoreWebUser::make()->action($ownChannel->customer, ['username' => $staffUsername, 'email' => $staffUsername.'@testmail.com', 'password' => 'test']);
    $staffWebUser->update(['is_root' => false]);
    actingAs($staffWebUser, 'retina');
    expect(auth('retina')->user()->is_root)->toBeFalse();
    $this->get(route('retina.dropshipping.customer_sales_channels.client.show', [$ownManualChannel->slug, $ownClient->ulid]))->assertOk();
    $this->getJson(route('retina.json.basket_transaction_product_data', $ownLine->id))->assertOk()->assertJsonPath('transaction_id', $ownLine->id);
});

test('retina order, basket, address, login and api token writes act on the customer own records and refuse those of another customer', function () {
    Queue::fake();
    $ownChannel   = shopifyProductChannel($this, 'retina-own-tier-one')->customerSalesChannel;
    $otherChannel = shopifyProductChannel($this, 'retina-other-tier-one')->customerSalesChannel;

    $basket = fn (CustomerSalesChannel $channel, string $suffix) => StoreOrder::make()->action($channel->customer, [
        'reference'                 => 'tier-one-'.$channel->id.$suffix,
        'date'                      => date('Y-m-d'),
        'customer_id'               => $channel->customer_id,
        'customer_sales_channel_id' => $channel->id,
        'platform_id'               => $channel->platform_id,
        'delivery_address'          => new Address(Address::factory()->definition()),
        'billing_address'           => new Address(Address::factory()->definition()),
    ]);
    $webUser = fn (Customer $customer) => StoreWebUser::make()->action($customer, ['username' => 'tier-one-'.$customer->id, 'email' => 'tier-one-'.$customer->id.'@testmail.com', 'password' => 'test']);

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));

    $ownOrder     = $basket($ownChannel, 'a');
    $otherOrder   = $basket($otherChannel, 'a');
    $ownWebUser   = $webUser($ownChannel->customer);
    $otherWebUser = $webUser($otherChannel->customer);
    $otherToken   = $otherChannel->createToken('other', ['retina'])->accessToken;

    actingAs($ownWebUser, 'retina');
    SubmitOrder::mock()->shouldReceive('handle')->once()->andReturnUsing(fn (Order $order) => $order);
    UpdateCustomerAddress::mock()->shouldReceive('handle')->once()->andReturnUsing(fn (Customer $customer) => $customer);

    $other = $otherChannel->customer;
    foreach ([
        $this->patchJson(route('retina.models.order.submit', $otherOrder->id)),
        $this->patchJson(route('retina.models.order.update', $otherOrder->id), ['customer_notes' => 'hijacked']),
        $this->patchJson(route('retina.models.order.update_gr_gift', $otherOrder->id), ['gift_id' => null]),
        $this->postJson(route('retina.models.order.basket.collection.store', $otherOrder->id)),
        $this->deleteJson(route('retina.models.order.basket.collection.delete', $otherOrder->id)),
        $this->patchJson(route('retina.dropshipping.customer_sales_channels.basket.vatCheck', [$ownChannel->slug, $otherOrder->slug])),
        $this->deleteJson(route('retina.models.order.delete_basket', $otherOrder->id)),
        $this->postJson(route('retina.models.customer_sales_channel.access_token.create', $otherChannel->id)),
        $this->deleteJson(route('retina.models.access_token.delete', $otherToken->id)),
        $this->patchJson(route('retina.models.web-users.update', $otherWebUser->id), ['contact_name' => 'Hijacked']),
        $this->deleteJson(route('retina.models.web-users.delete', $otherWebUser->id)),
        $this->patchJson(route('retina.models.customer.address.update', $other->id), []),
        $this->patchJson(route('retina.models.customer.delivery-address.update', $other->id), []),
        $this->postJson(route('retina.models.customer.delivery-address.store', $other->id), ['delivery_address' => Address::factory()->definition()]),
    ] as $position => $response) {
        expect($response->status())->toBeIn($position === 3 ? [403, 422] : [403], 'foreign write '.$position.' returned '.$response->status());
    }

    expect($otherOrder->fresh())->not->toBeNull()->customer_notes->not->toBe('hijacked')
        ->and($otherWebUser->fresh())->not->toBeNull()
        ->and($otherChannel->tokens()->count())->toBe(1);

    $this->patchJson(route('retina.models.order.update', $ownOrder->id), ['customer_notes' => 'leave at the door'])->assertSuccessful();
    expect($ownOrder->fresh()->customer_notes)->toBe('leave at the door');
    $this->patchJson(route('retina.models.order.update_gr_gift', $ownOrder->id), ['gift_id' => null])->assertSuccessful();
    $this->patchJson(route('retina.models.order.submit', $ownOrder->id))->assertSuccessful();
    $this->patchJson(route('retina.models.customer.address.update', $ownChannel->customer_id), ['address' => ['id' => $ownChannel->customer->address_id] + Address::factory()->definition()])->assertSuccessful();
    $this->patchJson(route('retina.models.customer.delivery-address.update', $ownChannel->customer_id), [])->assertSuccessful();
    $this->patchJson(route('retina.models.web-users.update', $ownWebUser->id), ['contact_name' => 'Own Name'])->assertSuccessful();

    $this->postJson(route('retina.models.customer_sales_channel.access_token.create', $ownChannel->id))->assertSuccessful();
    $ownToken = $ownChannel->tokens()->first();
    expect($ownToken)->not->toBeNull();
    $this->deleteJson(route('retina.models.access_token.delete', $ownToken->id))->assertSuccessful();
    expect($ownChannel->tokens()->count())->toBe(0);

    $this->delete(route('retina.models.order.delete_basket', $ownOrder->id))->assertRedirect();
    expect(Order::find($ownOrder->id))->toBeNull();
});

test('retina basket charge toggles refuse an order that has left the basket', function () {
    Queue::fake();
    $channel = shopifyProductChannel($this, 'retina-basket-only-toggles')->customerSalesChannel;
    $order   = StoreOrder::make()->action($channel->customer, [
        'reference'                 => 'basket-only-'.$channel->id,
        'date'                      => date('Y-m-d'),
        'customer_id'               => $channel->customer_id,
        'customer_sales_channel_id' => $channel->id,
        'platform_id'               => $channel->platform_id,
        'delivery_address'          => new Address(Address::factory()->definition()),
        'billing_address'           => new Address(Address::factory()->definition()),
    ]);

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    actingAs(StoreWebUser::make()->action($channel->customer, ['username' => 'basket-only-'.$channel->id, 'email' => 'basket-only-'.$channel->id.'@testmail.com', 'password' => 'test']), 'retina');

    $order->update(['state' => OrderStateEnum::IN_WAREHOUSE, 'is_premium_dispatch' => false, 'has_insurance' => false, 'has_extra_packing' => false]);
    $this->patchJson(route('retina.models.order.update_premium_dispatch', $order->id), ['is_premium_dispatch' => true])->assertStatus(422);
    $this->patchJson(route('retina.models.order.update_insurance', $order->id), ['has_insurance' => true])->assertStatus(422);
    $this->patchJson(route('retina.models.order.update_extra_packing', $order->id), ['has_extra_packing' => true])->assertStatus(422);
    $this->patchJson(route('retina.models.order.update_gift_message', $order->id), ['has_gift_message' => true])->assertStatus(422);
    expect($order->fresh())->is_premium_dispatch->toBeFalse()->has_insurance->toBeFalse()->has_extra_packing->toBeFalse();

    $order->update(['state' => OrderStateEnum::CREATING]);
    $this->patchJson(route('retina.models.order.update_premium_dispatch', $order->id), ['is_premium_dispatch' => true])->assertSessionHasNoErrors();
    expect($order->fresh()->is_premium_dispatch)->toBeTrue();
});

test('a basket toggle that started before the order was submitted changes nothing once it is', function (string $action, array $modelData) {
    Queue::fake();
    $channel = shopifyProductChannel($this, 'retina-toggle-race-'.Str::random(6))->customerSalesChannel;
    $order   = StoreOrder::make()->action($channel->customer, [
        'reference'                 => 'toggle-race-'.$channel->id,
        'date'                      => date('Y-m-d'),
        'customer_id'               => $channel->customer_id,
        'customer_sales_channel_id' => $channel->id,
        'platform_id'               => $channel->platform_id,
        'delivery_address'          => new Address(Address::factory()->definition()),
        'billing_address'           => new Address(Address::factory()->definition()),
    ])->refresh();

    Order::whereKey($order->id)->update(['state' => OrderStateEnum::IN_WAREHOUSE]);
    $before = $order->fresh()->getAttributes();
    expect($order->state)->toBe(OrderStateEnum::CREATING)
        ->and(fn () => $action::make()->handle($order, $modelData))->toThrow(ValidationException::class)
        ->and($order->fresh()->getAttributes())->toBe($before)
        ->and($order->transactions()->count())->toBe(0);
})->with([
    'same day dispatch' => [\App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderPremiumDispatch::class, ['is_premium_dispatch' => true]],
    'insurance'         => [\App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderInsurance::class, ['has_insurance' => true]],
    'extra packing'     => [\App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderExtraPacking::class, ['has_extra_packing' => true]],
    'gift message'      => [\App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderGiftMessage::class, ['has_gift_message' => true]],
    'packaging'         => [\App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderPackaging::class, ['personalised_message' => 'Hi']],
]);

dataset('retina platform write routes', [
    ['patch', 'retina.dropshipping.platform.shopify_user.order.sync-cancellation'],
    ['patch', 'retina.models.customer-client.update'],
    ['patch', 'retina.models.customer_sales_channel.dismiss_notice'],
    ['patch', 'retina.models.customer_sales_channel.ebay_update'],
    ['patch', 'retina.models.customer_sales_channel.shopify_reset'],
    ['patch', 'retina.models.customer_sales_channel.test_connection'],
    ['patch', 'retina.models.customer_sales_channel.unsuspend'],
    ['patch', 'retina.models.customer_sales_channel.update'],
    ['post', 'retina.dropshipping.platform.wc.check_status'],
    ['post', 'retina.dropshipping.platform.wc.test_connection'],
    ['post', 'retina.models.customer_sales_channel.clients.upload'],
    ['post', 'retina.models.customer_sales_channel.customer.product.store'],
    ['post', 'retina.models.customer_sales_channel.portfolio.clone_manual'],
    ['post', 'retina.models.customer_sales_channel.portfolio.store_from_product_category'],
    ['post', 'retina.models.customer_sales_channel.portfolio_shopify_sync'],
    ['post', 'retina.models.customer_sales_channel.portfolios.bulk_import'],
    ['post', 'retina.models.customer_sales_channel.shopify_sync_all_stored_items'],
    ['post', 'retina.models.customer_sales_channel.sync_all_stored_items'],
    ['post', 'retina.models.customer_sales_channel.woo_sync_all_stored_items'],
    ['post', 'retina.models.dropshipping.allegro.batch_all'],
    ['post', 'retina.models.dropshipping.allegro.batch_upload'],
    ['post', 'retina.models.dropshipping.bundles.products.calculate'],
    ['post', 'retina.models.dropshipping.bundles.products.images.generate'],
    ['post', 'retina.models.dropshipping.bundles.products.images.store'],
    ['post', 'retina.models.dropshipping.ebay.batch_all'],
    ['post', 'retina.models.dropshipping.ebay.batch_match'],
    ['post', 'retina.models.dropshipping.ebay.batch_upload'],
    ['post', 'retina.models.dropshipping.ebay.publish_drafts'],
    ['post', 'retina.models.dropshipping.shopify.batch_all_dimensions_update'],
    ['post', 'retina.models.dropshipping.shopify.batch_all'],
    ['post', 'retina.models.dropshipping.shopify.batch_match'],
    ['post', 'retina.models.dropshipping.shopify.batch_upload'],
    ['post', 'retina.models.dropshipping.shopify_user.product.store'],
    ['post', 'retina.models.dropshipping.wix.batch_all'],
    ['post', 'retina.models.dropshipping.wix.batch_upload'],
    ['post', 'retina.models.dropshipping.woo.batch_all'],
    ['post', 'retina.models.dropshipping.woo.batch_match'],
    ['post', 'retina.models.dropshipping.woo.batch_upload'],
    ['post', 'retina.models.portfolio.match_to_existing_ebay_product'],
    ['post', 'retina.models.portfolio.match_to_existing_wix_product'],
    ['post', 'retina.models.portfolio.match_to_existing_woo_product'],
    ['post', 'retina.models.portfolio.publish_ebay_product'],
    ['post', 'retina.models.portfolio.store_new_allegro_product'],
    ['post', 'retina.models.portfolio.store_new_ebay_product'],
    ['post', 'retina.models.portfolio.store_new_shopify_product'],
    ['post', 'retina.models.portfolio.store_new_wix_product'],
    ['post', 'retina.models.portfolio.store_new_woo_product'],
    ['post', 'retina.models.portfolio.update_new_product.draft'],
    ['post', 'retina.models.portfolio.update_new_product.publish'],
]);

test('retina platform write routes refuse the channel, portfolio and client of another customer and let the owner through', function (string $verb, string $routeName) {
    Queue::fake();

    $fixtures = function (string $name) use ($routeName): array {
        $channel = shopifyProductChannel($this, $name)->customerSalesChannel;

        return [
            'customerSalesChannel'       => $channel,
            'targetCustomerSalesChannel' => $channel,
            'shopifyUser'                => $channel->user,
            'portfolio'                  => StorePortfolio::make()->action($channel, $this->product, []),
            'customerClient'             => StoreCustomerClient::make()->action($channel, CustomerClient::factory()->definition()),
            'order'                      => StoreOrder::make()->action($channel->customer, [
                'reference'                 => 'platform-'.$channel->id,
                'date'                      => date('Y-m-d'),
                'customer_id'               => $channel->customer_id,
                'customer_sales_channel_id' => $channel->id,
                'platform_id'               => $channel->platform_id,
                'delivery_address'          => new Address(Address::factory()->definition()),
                'billing_address'           => new Address(Address::factory()->definition()),
            ]),
            'product'                    => str_contains($routeName, '.images.')
                ? StoreBundle::make()->action($channel, ['products' => [['product_id' => $this->product->id, 'quantity' => 1]]])->bundleable
                : $this->product,
            'productCategory'            => $this->product->family ?? $this->product->department,
        ];
    };
    $own   = $fixtures('retina-own-'.Str::lower(Str::random(6)));
    $other = $fixtures('retina-other-'.Str::lower(Str::random(6)));

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    $username = 'platform-'.Str::lower(Str::random(8));
    actingAs(StoreWebUser::make()->action($own['customerSalesChannel']->customer, ['username' => $username, 'email' => $username.'@testmail.com', 'password' => 'test']), 'retina');

    ShopifyFake::fake([]);
    $route = app('router')->getRoutes()->getByName($routeName);
    $url   = fn (array $models) => route($routeName, collect($route->parameterNames())->mapWithKeys(
        fn (string $parameter) => [$parameter => $models[$parameter]?->getAttribute($route->bindingFieldFor($parameter) ?? $models[$parameter]->getRouteKeyName())]
    )->all());

    expect($this->json($verb, $url($other))->status())->toBeIn([403, 422], $routeName.' with the ids of another customer');

    $mixed = [...$own, 'portfolio' => $other['portfolio'], 'customerClient' => $other['customerClient'], 'targetCustomerSalesChannel' => $other['customerSalesChannel']];
    if (array_intersect($route->parameterNames(), ['portfolio', 'customerClient', 'targetCustomerSalesChannel']) && in_array('customerSalesChannel', $route->parameterNames())) {
        expect($this->json($verb, $url($mixed))->status())->toBeIn([403, 422], $routeName.' with the customer own channel and a foreign second model');
    }

    if (str_contains($routeName, '.images.')) {
        expect($this->json($verb, $url([...$own, 'product' => $this->product]))->status())->toBe(403, $routeName.' with the customer own channel and a catalogue product');
    }

    expect($this->json($verb, $url($own))->status())->not->toBe(403, $routeName.' with the customer own ids');

    ShopifyFake::$stray = [];
})->with('retina platform write routes');

dataset('retina channel read routes', [
    ['get', 'retina.dropshipping.customer_sales_channels.basket.show'],
    ['get', 'retina.dropshipping.customer_sales_channels.client.edit'],
    ['get', 'retina.dropshipping.customer_sales_channels.client.fetch'],
    ['get', 'retina.dropshipping.customer_sales_channels.client.show'],
    ['get', 'retina.dropshipping.customer_sales_channels.client.upload_templates'],
    ['get', 'retina.dropshipping.customer_sales_channels.client.wc-fetch'],
    ['get', 'retina.dropshipping.customer_sales_channels.edit'],
    ['get', 'retina.dropshipping.customer_sales_channels.portfolios.bulk_import_history'],
    ['get', 'retina.dropshipping.customer_sales_channels.portfolios.show'],
    ['get', 'retina.dropshipping.customer_sales_channels.reconnect'],
    ['get', 'retina.dropshipping.customer_sales_channels.redirect'],
    ['get', 'retina.dropshipping.select_products_for_basket'],
    ['get', 'retina.ecom.orders.proforma_invoice.download'],
    ['get', 'retina.json.customer.tags.index'],
    ['post', 'retina.models.customer.tags.attach'],
]);

test('retina channel read routes refuse the channel, order, client and customer of another customer and let the owner through', function (string $verb, string $routeName) {
    Queue::fake();

    $fixtures = function (string $name): array {
        $channel = shopifyProductChannel($this, $name)->customerSalesChannel;

        return [
            'customerSalesChannel' => $channel,
            'customer'             => $channel->customer,
            'portfolio'            => StorePortfolio::make()->action($channel, $this->product, []),
            'customerClient'       => StoreCustomerClient::make()->action($channel, CustomerClient::factory()->definition()),
            'order'                => StoreOrder::make()->action($channel->customer, [
                'reference'                 => 'read-'.$channel->id,
                'date'                      => date('Y-m-d'),
                'customer_id'               => $channel->customer_id,
                'customer_sales_channel_id' => $channel->id,
                'platform_id'               => $channel->platform_id,
                'delivery_address'          => new Address(Address::factory()->definition()),
                'billing_address'           => new Address(Address::factory()->definition()),
            ]),
        ];
    };
    $own   = $fixtures('retina-own-'.Str::lower(Str::random(6)));
    $other = $fixtures('retina-other-'.Str::lower(Str::random(6)));

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    $username = 'reader-'.Str::lower(Str::random(8));
    $webUser  = StoreWebUser::make()->action($own['customerSalesChannel']->customer, ['username' => $username, 'email' => $username.'@testmail.com', 'password' => 'test']);
    $webUser->update(['is_root' => true]);
    actingAs($webUser, 'retina');

    ShopifyFake::fake([]);
    $route = app('router')->getRoutes()->getByName($routeName);
    $url   = fn (array $models) => route($routeName, collect($route->parameterNames())->mapWithKeys(
        fn (string $parameter) => [$parameter => $models[$parameter]->getAttribute($route->bindingFieldFor($parameter) ?? $models[$parameter]->getRouteKeyName())]
    )->all());

    expect($this->json($verb, $url($other))->getStatusCode())->toBe(403, $routeName.' with the ids of another customer');

    if (count($route->parameterNames()) > 1) {
        $mixed = [...$other, 'customerSalesChannel' => $own['customerSalesChannel']];
        expect($this->json($verb, $url($mixed))->getStatusCode())->toBe(403, $routeName.' with the customer own channel and a foreign second model');
    }

    expect($this->json($verb, $url($own))->getStatusCode())->not->toBe(403, $routeName.' with the customer own ids');

    ShopifyFake::$stray = [];
})->with('retina channel read routes');

test('repairing a channel re-points portfolios whose product is gone onto the one active listing with the same sku, never through a sku another portfolio also carries, without writing to shopify', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-repair-connections');
    $channel     = $shopifyUser->customerSalesChannel;

    $gone = StorePortfolio::make()->action($channel, $this->product, []);
    $gone->update(['sku' => 'REPAIR-1', 'platform_product_id' => 'gid://shopify/Product/6001', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/6001', 'platform_status' => true, 'errors_response' => ['message' => 'Throttled']]);

    $variantEdge = fn (string $variantId, string $sku, string $productId, string $status, bool $atLocation) => ['node' => [
        'id'            => $variantId,
        'sku'           => $sku,
        'product'       => ['id' => $productId, 'status' => $status],
        'inventoryItem' => ['inventoryLevel' => $atLocation ? ['id' => 'gid://shopify/InventoryLevel/1'] : null]
    ]];

    ShopifyFake::fake([
        'auditProductVariants' => ShopifyFake::graphql(['productVariants' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'edges' => [
            $variantEdge('gid://shopify/ProductVariant/9101', 'repair-1', 'gid://shopify/Product/9100', 'ACTIVE', false),
            $variantEdge('gid://shopify/ProductVariant/9201', 'other', 'gid://shopify/Product/9200', 'ACTIVE', true),
        ]]]),
    ]);

    $borrower = $gone->replicate();
    $borrower->fill(['item_id' => 990001, 'item_code' => 'BORROWER-1', 'sku' => 'other', 'platform_product_id' => 'gid://shopify/Product/6002', 'platform_product_variant_id' => null]);
    $borrower->save();
    $gone->update(['item_code' => 'REPAIR-1']);
    $owner = $gone->replicate();
    $owner->fill(['item_id' => 990002, 'item_code' => 'OTHER', 'sku' => 'other-x', 'platform_product_id' => 'gid://shopify/Product/6003', 'platform_product_variant_id' => null]);
    $owner->save();

    $dryRun = RepairShopifyPortfolioConnections::run($channel, null, true);

    expect($dryRun['repaired'])->toBe(1)
        ->and($gone->refresh()->platform_product_id)->toBe('gid://shopify/Product/6001');

    $result = RepairShopifyPortfolioConnections::run($channel);
    $gone->refresh();

    expect($result)->toMatchArray(['complete' => true, 'repaired' => 1, 'connected' => 0, 'not_at_location' => 1, 'skipped_sku_of_another_product' => 2, 'portfolio_ids' => [$gone->id]])
        ->and($borrower->refresh()->platform_product_id)->toBe('gid://shopify/Product/6002')
        ->and($owner->refresh()->platform_product_variant_id)->toBeNull()
        ->and($gone->platform_product_id)->toBe('gid://shopify/Product/9100')
        ->and($gone->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/9101')
        ->and($gone->platform_status)->toBeFalse()
        ->and($gone->errors_response)->toBeNull()
        ->and($gone->isShopifyVariantAdopted())->toBeTrue()
        ->and(array_unique(array_column(ShopifyFake::$requests, 'operation')))->toBe(['auditProductVariants']);
});

test('reading a listing back keeps our sku and records a different listing sku in platform_sku', function () {
    Queue::fake();
    $shopifyUser   = shopifyProductChannel($this, 'product-borrowed-sku');
    $secondProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));
    $portfolio     = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'own-sku', 'platform_product_id' => 'gid://shopify/Product/7300']);

    ShopifyFake::fake(['getProduct' => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7300', 'gid://shopify/ProductVariant/8300', Str::upper($secondProduct->code))])]);
    SaveShopifyProductData::run($portfolio->refresh());
    expect($portfolio->refresh()->sku)->toBe('own-sku')
        ->and($portfolio->platform_sku)->toBe(Str::upper($secondProduct->code))
        ->and(Arr::get($portfolio->data, 'shopify_product.id'))->toBe('gid://shopify/Product/7300');

    ShopifyFake::fake(['getProduct' => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7300', 'gid://shopify/ProductVariant/8300', 'merchant-own-text')])]);
    SaveShopifyProductData::run($portfolio->refresh());
    expect($portfolio->refresh()->sku)->toBe('own-sku')
        ->and($portfolio->platform_sku)->toBe('merchant-own-text');

    ShopifyFake::fake(['getProduct' => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7300', 'gid://shopify/ProductVariant/8300', 'OWN-SKU')])]);
    SaveShopifyProductData::run($portfolio->refresh());
    expect($portfolio->refresh()->sku)->toBe('own-sku')
        ->and($portfolio->platform_sku)->toBeNull();
});

test('an upload never creates a second product for a portfolio whose product is already in shopify, it only creates the variant', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-already-there');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'THERE-1', 'customer_price' => 12, 'platform_product_id' => 'gid://shopify/Product/7500']);

    ShopifyFake::fake([
        'getProductExistence'   => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7500', 'title' => 'Listed Product', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => []]]]),
        'ProductVariantsList'   => ShopifyFake::graphql(['product' => ['variants' => ['edges' => []]]]),
        'ProductVariantsCreate' => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8500', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'            => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7500', 'gid://shopify/ProductVariant/8500', 'THERE-1')]),
    ]);

    [$stored, $result] = StoreShopifyProduct::run($portfolio->refresh());
    $portfolio->refresh();

    expect($stored)->toBeTrue()
        ->and($result['id'])->toBe('gid://shopify/Product/7500')
        ->and(ShopifyFake::calls('productCreate'))->toBe([])
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('ProductVariantsCreate')[0]['variables']['productId'])->toBe('gid://shopify/Product/7500')
        ->and($portfolio->platform_product_id)->toBe('gid://shopify/Product/7500')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8500');

    ShopifyFake::fake([
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7500', 'title' => 'Listed Product', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8500', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/1']]]]]]]]),
    ]);
    [$stored] = StoreShopifyProduct::run($portfolio);

    expect($stored)->toBeTrue()
        ->and(ShopifyFake::calls('productCreate'))->toBe([])
        ->and(array_unique(array_column(ShopifyFake::$requests, 'operation')))->toBe(['getProductExistence', 'getProductInventoryAtLocation'])
        ->and($portfolio->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8500')
        ->and($portfolio->errors_response)->toBeNull();

    ShopifyFake::fake([
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7500', 'title' => 'Listed Product', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/9999', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/2']]]]]]]]),
        'ProductVariantsList'           => ShopifyFake::graphql(['product' => ['variants' => ['edges' => []]]]),
        'ProductVariantsCreate'         => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8501', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7500', 'gid://shopify/ProductVariant/8501', 'THERE-1')]),
    ]);
    [$stored] = StoreShopifyProduct::run($portfolio);

    expect($stored)->toBeTrue()
        ->and(ShopifyFake::calls('productCreate'))->toBe([])
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toHaveCount(1)
        ->and($portfolio->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8501');

    ShopifyFake::fake(['getProductExistence' => ShopifyFake::graphql([], [['message' => 'Internal error']])]);
    [$stored] = StoreShopifyProduct::run($portfolio);

    expect($stored)->toBeFalse()
        ->and(ShopifyFake::calls('productCreate'))->toBe([])
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/7500')
        ->and($portfolio->errors_response['message'])->toContain('nothing was created');
});

test('an upload creates the product again when the one the portfolio points to is gone from shopify', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-gone');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'GONE-1', 'customer_price' => 12, 'platform_product_id' => 'gid://shopify/Product/7600']);

    ShopifyFake::fake([
        'getProductExistence'   => ShopifyFake::graphql(['product' => null]),
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'         => ShopifyFake::graphql(['productCreate' => ['product' => shopifyProductNode('gid://shopify/Product/7601', 'gid://shopify/ProductVariant/8600', ''), 'userErrors' => []]]),
        'ProductVariantsList'   => ShopifyFake::graphql(['product' => ['variants' => ['edges' => []]]]),
        'ProductVariantsCreate' => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8601', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'            => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7601', 'gid://shopify/ProductVariant/8601', 'GONE-1')]),
    ]);

    [$stored] = StoreShopifyProduct::run($portfolio->refresh());

    expect($stored)->toBeTrue()
        ->and(ShopifyFake::calls('productCreate'))->toHaveCount(1)
        ->and(ShopifyFake::calls('ProductVariantsCreate')[0]['variables']['productId'])->toBe('gid://shopify/Product/7601')
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/7601');
});

test('an upload never creates a product or a variant for a portfolio linked to a variant the merchant already had', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-adopted-upload');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'ADOPT-1',
        'platform_product_id'         => 'gid://shopify/Product/7700',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8700',
        'settings'                    => ['shopify_variant_adopted' => true],
    ]);

    ShopifyFake::fake([]);

    [$stored] = StoreShopifyProduct::run($portfolio->refresh());

    expect($stored)->toBeFalse()
        ->and(ShopifyFake::$requests)->toBeEmpty()
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/7700');
});

test('an order line matched by sku goes to the portfolio whose product code it is, not to one that borrows that sku', function () {
    Queue::fake();
    $channel       = shopifyProductChannel($this, 'product-sku-owner-first')->customerSalesChannel;
    $secondProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));

    $borrower = StorePortfolio::make()->action($channel, $this->product, []);
    $borrower->update(['sku' => Str::lower($secondProduct->code)]);
    $owner = StorePortfolio::make()->action($channel, $secondProduct, []);
    $owner->update(['sku' => 'shared-stock-slug']);

    $orderLines = new class () {
        use WithShopifyPortfolioMatching;
    };

    expect($orderLines->matchShopifyLineItemToPortfolio($channel, null, null, Str::upper($secondProduct->code))?->id)->toBe($owner->id)
        ->and($orderLines->matchShopifyLineItemToPortfolio($channel, null, null, 'shared-stock-slug')?->id)->toBe($owner->id);

    $owner->update(['status' => false]);
    expect($orderLines->matchShopifyLineItemToPortfolio($channel, null, null, $secondProduct->code)?->id)->toBe($borrower->id);
});

test('two products built on the same stock get their own sku, and each is found back by it', function () {
    Queue::fake();
    $channel       = shopifyProductChannel($this, 'product-own-sku')->customerSalesChannel;
    $secondProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 5]], 'price' => 50]));

    $sharedOrgStock = createOrgStocks($this->shop->organisation, createStocks($this->shop->group))[0];
    $this->product->orgStocks()->sync([$sharedOrgStock->id => ['quantity' => 1]]);
    $secondProduct->orgStocks()->sync([$sharedOrgStock->id => ['quantity' => 5]]);

    $first  = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $second = StorePortfolio::make()->action($channel, $secondProduct->refresh(), []);

    expect($first->sku)->toBe(Str::lower($this->product->code))
        ->and($second->sku)->toBe(Str::lower($secondProduct->code))
        ->and(StorePortfolio::make()->findProductBySKU($second->sku, $this->shop)?->id)->toBe($secondProduct->id);

    $secondProduct->update(['is_bundle' => true]);
    expect(StorePortfolio::make()->getSKU($secondProduct->refresh()))->toBe($sharedOrgStock->stock->slug.'-x5');
});

test('a product of many stocks whose composite sku would overflow the column gets no sku instead of failing (HELP-4801)', function () {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'product-sku-overflow')->customerSalesChannel;
    $orgStocks = collect(createOrgStocks($this->shop->organisation, createStocks($this->shop->group)))->take(2);
    $orgStocks->each(fn ($orgStock, $index) => $orgStock->stock->update(['slug' => 'overflow-'.$index.'-'.str_repeat('x', 130)]));
    $this->product->orgStocks()->sync($orgStocks->mapWithKeys(fn ($orgStock) => [$orgStock->id => ['quantity' => 1]])->all());
    $this->product->update(['is_bundle' => false]);

    $portfolio = StorePortfolio::make()->action($channel, $this->product->refresh(), []);

    expect(StorePortfolio::make()->getSKU($this->product))->toBeNull()
        ->and($portfolio->sku)->toBeNull();
});

test('the borrowed sku repair gives an unlinked portfolio its own sku back and leaves alone one linked to a listing', function () {
    Queue::fake();
    $channel       = shopifyProductChannel($this, 'product-borrowed-sku-repair')->customerSalesChannel;
    $secondProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 5]], 'price' => 50]));

    $sharedOrgStock = createOrgStocks($this->shop->organisation, createStocks($this->shop->group))[0];
    $this->product->orgStocks()->sync([$sharedOrgStock->id => ['quantity' => 1]]);

    $borrower = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $borrower->update(['sku' => Str::lower($secondProduct->code)]);

    $repair = RepairPortfoliosBorrowedSku::make();

    expect($repair->borrowedSkuQuery($channel)->pluck('portfolios.id')->all())->toBe([$borrower->id])
        ->and($repair->borrowedSkuQuery($channel, PlatformTypeEnum::SHOPIFY)->count())->toBe(1)
        ->and($repair->borrowedSkuQuery($channel, PlatformTypeEnum::EBAY)->count())->toBe(0)
        ->and($repair->handle($borrower, true))->toBe(RepairPortfoliosBorrowedSku::REPAIRED)
        ->and($borrower->refresh()->sku)->toBe(Str::lower($secondProduct->code));

    $borrower->update(['platform_product_id' => 'gid://shopify/Product/7500']);
    expect($repair->handle($borrower->refresh()))->toBe(RepairPortfoliosBorrowedSku::LINKED)
        ->and($borrower->refresh()->sku)->toBe(Str::lower($secondProduct->code));

    $borrower->update(['platform_product_id' => null]);
    expect($repair->handle($borrower->refresh()))->toBe(RepairPortfoliosBorrowedSku::REPAIRED)
        ->and($borrower->refresh()->sku)->toBe(Str::lower($this->product->code))
        ->and($repair->borrowedSkuQuery($channel)->count())->toBe(0);
});

test('a shopify merchant opens a chat session bound to their web user', function () {
    $customer    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => 'chat-shop']);

    $webUser = WebUser::factory()->create([
        'customer_id'     => $customer->id,
        'group_id'        => $customer->group_id,
        'organisation_id' => $customer->organisation_id,
        'website_id'      => $customer->shop->website?->id,
        'status'          => true,
    ]);

    $chatSession = StorePupilChatSession::make()->handle($shopifyUser->refresh());

    expect($chatSession->shop_id)->toBe($this->shop->id)
        ->and($chatSession->web_user_id)->toBe($webUser->id)
        ->and($chatSession->guest_identifier)->toBeNull()
        ->and($chatSession->channel)->toBe(ChatChannelEnum::WEBSITE);
});

test('a shopify merchant without a linked customer still opens a chat session as a guest', function () {
    $shopifyUser = StoreShopifyUser::make()->handle(
        StoreCustomer::make()->action($this->shop, Customer::factory()->definition()),
        ['name' => 'chat-shop-unlinked']
    );
    $shopifyUser->update(['customer_id' => null]);

    $chatSession = StorePupilChatSession::make()->handle($shopifyUser->refresh());

    expect($chatSession->web_user_id)->toBeNull()
        ->and($chatSession->guest_identifier)->toBe('shopify_'.$shopifyUser->id)
        ->and($chatSession->shop_id)->not->toBeNull();
});

test('a shopify merchant on a shop with chat switched off gets no chat session', function () {
    $customer    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => 'chat-shop-disabled']);

    $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['chat' => ['enabled' => false]])]);

    try {
        StorePupilChatSession::make()->handle($shopifyUser->refresh());
        $this->fail('Expected the disabled shop to refuse a chat session');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(403);
    } finally {
        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['chat' => ['enabled' => true]])]);
    }
});

test('an unlinked shopify merchant chats with the shop speaking their language', function () {
    $shopifyUser = StoreShopifyUser::make()->handle(
        StoreCustomer::make()->action($this->shop, Customer::factory()->definition()),
        ['name' => 'chat-shop-language']
    );
    $shopifyUser->update(['customer_id' => null, 'language_id' => $this->shop->language_id]);

    $shop = GetPupilChatShop::run($shopifyUser->refresh());

    expect($shop)->not->toBeNull()
        ->and($shop->language_id)->toBe($this->shop->language_id);

    $chatSession = StorePupilChatSession::make()->handle($shopifyUser);

    expect($chatSession->shop_id)->toBe($shop->id)
        ->and($chatSession->web_user_id)->toBeNull()
        ->and($chatSession->guest_identifier)->toBe('shopify_'.$shopifyUser->id);
});

test('a linked merchant keeps their own shop regardless of language', function () {
    $customer    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => 'chat-shop-linked-language']);
    $shopifyUser->update(['language_id' => $this->shop->language_id + 1]);

    expect(GetPupilChatShop::run($shopifyUser->refresh())?->id)->toBe($this->shop->id);
});

test('a sync of a channel whose portfolios were never uploaded reports it has nothing to send', function () {
    Queue::fake();
    $channel = shopifyProductChannel($this, 'product-sync-nothing-to-send')->customerSalesChannel;

    $portfolio = StorePortfolio::make()->action($channel, $this->product->refresh(), []);

    expect(SyncCustomerSalesChannelPortfolios::hasNothingToSend($channel))->toBeTrue();

    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/7600']);
    expect(SyncCustomerSalesChannelPortfolios::hasNothingToSend($channel))->toBeFalse();

    $portfolio->update(['status' => false]);
    expect(SyncCustomerSalesChannelPortfolios::hasNothingToSend($channel))->toBeTrue();
});

test('repair re-links a portfolio from an archived duplicate to the one active product with the same sku, and leaves two active ones alone', function () {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'archived-duplicate-repair')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/9002', 'platform_status' => true]);
    $sku = Str::lower($this->product->code);

    $snapshot = fn (string $secondStatus) => [
        'complete'           => true,
        'reason'             => null,
        'variants_read'      => 2,
        'products'           => [
            'gid://shopify/Product/9001' => ['status' => $secondStatus, 'variants' => [['id' => 'gid://shopify/ProductVariant/8001', 'sku' => $sku, 'at_location' => false]]],
            'gid://shopify/Product/9002' => ['status' => 'ARCHIVED', 'variants' => [['id' => 'gid://shopify/ProductVariant/8002', 'sku' => $sku, 'at_location' => true]]],
            'gid://shopify/Product/9003' => ['status' => 'ACTIVE', 'variants' => [['id' => 'gid://shopify/ProductVariant/8003', 'sku' => $sku, 'at_location' => false]]],
        ],
        'product_ids_by_sku' => [$sku => [
            'gid://shopify/Product/9001' => $secondStatus === 'ACTIVE',
            'gid://shopify/Product/9002' => false,
            'gid://shopify/Product/9003' => true,
        ]],
    ];

    GetShopifyCatalogueSnapshot::shouldRun()->andReturn($snapshot('ACTIVE'), $snapshot('DRAFT'));
    expect(RepairShopifyPortfolioConnections::run($channel)['repaired'])->toBe(0)
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9002');

    expect(RepairShopifyPortfolioConnections::run($channel)['repaired'])->toBe(1)
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9003')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8003')
        ->and($portfolio->platform_status)->toBeFalse()
        ->and($portfolio->isShopifyVariantAdopted())->toBeTrue();
});

test('the stock push still sends stock to an archived listing and logs that it is not for sale, without changing its connected flag, and shows a listing deleted from the store as not connected so it can be uploaded or matched again', function () {
    Queue::fake();
    $channel = shopifyProductChannel($this, 'product-stock-archived')->customerSalesChannel;
    $channel->update(['max_quantity_advertise' => 10, 'stock_threshold' => 0]);
    $newProduct = fn () => tap(\App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50])), fn ($product) => $product->update(['available_quantity' => 25]));

    $listing = fn (string $productId) => tap(StorePortfolio::make()->action($channel, $newProduct(), []), fn (Portfolio $portfolio) => $portfolio->update([
        'platform_product_id'         => "gid://shopify/Product/$productId",
        'platform_product_variant_id' => "gid://shopify/ProductVariant/$productId",
        'platform_status'             => true,
        'sku'                         => "sku-$productId",
    ]));
    $active   = $listing('7500');
    $archived = $listing('7501');
    $deleted  = $listing('7502');

    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => match ($id) {
            'gid://shopify/Product/7500' => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/7500', 'sku' => 'sku-7500', 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/7500']]]]]],
            'gid://shopify/Product/7501' => ['id' => $id, 'status' => 'ARCHIVED', 'variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/7501', 'sku' => 'sku-7501', 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/7501']]]]]],
            default                      => null,
        }, $variables['ids'])]),
        'inventorySetQuantities' => ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => []]]),
    ]);

    BulkUpdateShopifyPortfolio::run($channel->id);

    $responses = PlatformPortfolioLogs::whereIn('portfolio_id', [$active->id, $archived->id, $deleted->id])->get()->mapWithKeys(fn (PlatformPortfolioLogs $log) => [$log->portfolio_id => [$log->status, $log->response]]);

    expect(array_column(ShopifyFake::calls('inventorySetQuantities')[0]['variables']['input']['quantities'], 'inventoryItemId'))->toEqualCanonicalizing(['gid://shopify/InventoryItem/7500', 'gid://shopify/InventoryItem/7501'])
        ->and($active->refresh()->platform_status)->toBeTrue()
        ->and($archived->refresh()->platform_status)->toBeTrue()
        ->and($deleted->refresh()->only(['exist_in_platform', 'platform_status']))->toBe(['exist_in_platform' => false, 'platform_status' => false])
        ->and($archived->last_stock_value)->toBe(10)
        ->and($responses[$active->id])->toBe([PlatformPortfolioLogsStatusEnum::OK, null])
        ->and($responses[$archived->id])->toBe([PlatformPortfolioLogsStatusEnum::OK, 'Stock sent, but this product is archived in your Shopify store, so it is not for sale there'])
        ->and($responses[$deleted->id])->toBe([PlatformPortfolioLogsStatusEnum::FAIL, 'This product is no longer in your Shopify store']);
});

test('a size the merchant added as a variant of another size listing goes to the product whose code the line carries, not to the listing (HELP-3711)', function () {
    Queue::fake();
    $channel    = shopifyProductChannel($this, 'product-merchant-size-variant')->customerSalesChannel;
    $newProduct = fn () => \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));

    $small = StorePortfolio::make()->action($channel, $newProduct(), []);
    $small->update(['platform_product_id' => 'gid://shopify/Product/7800', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8800']);
    $large = StorePortfolio::make()->action($channel, $newProduct(), []);
    $large->update(['platform_product_id' => 'gid://shopify/Product/7801', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8801']);

    $orderLines = new class () {
        use WithShopifyPortfolioMatching;
    };

    expect($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7800', 'gid://shopify/ProductVariant/8899', Str::lower($large->item_code))?->id)->toBe($large->id)
        ->and($large->refresh()->platform_product_id)->toBe('gid://shopify/Product/7801')
        ->and($large->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8801')
        ->and($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7800', 'gid://shopify/ProductVariant/8899', 'merchant-own-sku', false)?->id)->toBe($small->id);

    $small->update(['platform_product_variant_id' => null]);
    expect($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7800', 'gid://shopify/ProductVariant/8899', Str::lower($large->item_code), false)?->id)->toBe($small->id);
});

test('two products linked to one shopify listing: orders go to the product whose code the line carries, never move another product onto it, and only one product sends it stock', function () {
    Queue::fake();
    $channel    = shopifyProductChannel($this, 'product-shared-listing')->customerSalesChannel;
    $newProduct = fn () => tap(\App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50])), fn ($product) => $product->update(['available_quantity' => 7]));

    $ownerProduct = $newProduct();
    $owner        = StorePortfolio::make()->action($channel, $ownerProduct, []);
    $sharer       = StorePortfolio::make()->action($channel, $newProduct(), []);
    foreach ([$owner, $sharer] as $portfolio) {
        $portfolio->update(['platform_product_id' => 'gid://shopify/Product/7600', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8600', 'platform_status' => true]);
    }
    $sharer->update(['sku' => Str::lower($ownerProduct->code)]);

    $orderLines = new class () {
        use WithShopifyPortfolioMatching;
    };

    expect($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7600', 'gid://shopify/ProductVariant/8600', $ownerProduct->code)?->id)->toBe($owner->id)
        ->and($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7600', 'gid://shopify/ProductVariant/8600', 'unknown-sku'))->toBeNull();

    $bySku = StorePortfolio::make()->action($channel, $newProduct(), []);
    $bySku->update(['platform_product_id' => 'gid://shopify/Product/7700', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8701']);
    expect($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/7600', 'gid://shopify/ProductVariant/8600', $bySku->item_code)?->id)->toBe($bySku->id)
        ->and($bySku->refresh()->platform_product_id)->toBe('gid://shopify/Product/7700')
        ->and($bySku->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8701');

    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8600', 'sku' => strtoupper($ownerProduct->code), 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/8600']]]]]], $variables['ids'])]),
        'inventorySetQuantities' => ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => []]]),
    ]);
    BulkUpdateShopifyPortfolio::run($channel->id);

    $responses = PlatformPortfolioLogs::whereIn('portfolio_id', [$owner->id, $sharer->id])->pluck('response', 'portfolio_id');
    expect(PlatformPortfolioLogs::whereIn('portfolio_id', [$owner->id, $sharer->id])->pluck('status')->unique()->all())->toBe([PlatformPortfolioLogsStatusEnum::OK])
        ->and($sharer->refresh()->stock_last_fail_updated_at)->toBeNull()
        ->and($sharer->stock_last_updated_at)->toBeNull();
    expect(ShopifyFake::calls('inventorySetQuantities')[0]['variables']['input']['quantities'])->toHaveCount(1)
        ->and($owner->refresh()->last_stock_value)->toBe(7)
        ->and($responses[$sharer->id])->toBe('This Shopify listing is also linked to '.$ownerProduct->code.', so its stock is not sent');

    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8600', 'sku' => '', 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/8600']]]]]], $variables['ids'])]),
        'inventorySetQuantities' => ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => []]]),
    ]);
    BulkUpdateShopifyPortfolio::run($channel->id);
    expect(ShopifyFake::calls('inventorySetQuantities')[0]['variables']['input']['quantities'])->toBe([['inventoryItemId' => 'gid://shopify/InventoryItem/8600', 'locationId' => 'gid://shopify/Location/1001', 'quantity' => 0]])
        ->and($owner->refresh()->last_stock_value)->toBe(0);

    $small = ['code' => 'ARTS-23S', 'sku' => 'arts-23s'];
    $large = ['code' => 'ARTS-23L', 'sku' => 'arts-23l'];
    expect(BulkUpdateShopifyPortfolio::sharedListingSender([7 => $large, 5 => $small], 'arts-23'))->toBe([5, false])
        ->and(BulkUpdateShopifyPortfolio::sharedListingSender([7 => ['code' => 'ARTS-23L', 'sku' => 'arts-23'], 5 => $small], 'ARTS-23'))->toBe([7, true])
        ->and(BulkUpdateShopifyPortfolio::sharedListingSender([5 => ['code' => 'ARTS-23S', 'sku' => 'arts-23'], 7 => ['code' => 'ARTS-23', 'sku' => 'x']], 'arts-23'))->toBe([7, true])
        ->and(BulkUpdateShopifyPortfolio::sharedListingSender([7 => $large, 5 => $small], ''))->toBe([5, false])
        ->and(BulkUpdateShopifyPortfolio::sharedListingSender([9 => ['code' => 'ARTS-07L', 'sku' => 'arts-07', 'quantity' => 82], 5 => ['code' => 'ARTS-07S', 'sku' => 'arts-07', 'quantity' => 825]], 'arts-07'))->toBe([5, false])
        ->and(BulkUpdateShopifyPortfolio::sharedListingSender([9 => ['code' => 'AROSS-09A', 'sku' => 'aross-09', 'quantity' => 40], 5 => ['code' => 'DSAROSS-09', 'sku' => 'aross-09', 'quantity' => 40]], 'aross-09'))->toBe([5, true]);
});

test('repair tries the product code when the sku a portfolio carries only matches an archived copy', function () {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'bundle-sku-repair')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $portfolio->update(['sku' => 'bundle-a-b-c', 'platform_product_id' => 'gid://shopify/Product/9102', 'platform_status' => true]);
    $code = Str::lower($this->product->code);

    GetShopifyCatalogueSnapshot::shouldRun()->andReturn([
        'complete'           => true,
        'reason'             => null,
        'variants_read'      => 2,
        'products'           => [
            'gid://shopify/Product/9101' => ['status' => 'ACTIVE', 'variants' => [['id' => 'gid://shopify/ProductVariant/8101', 'sku' => $code, 'at_location' => true]]],
            'gid://shopify/Product/9102' => ['status' => 'ARCHIVED', 'variants' => [['id' => 'gid://shopify/ProductVariant/8102', 'sku' => 'bundle-a-b-c', 'at_location' => true]]],
        ],
        'product_ids_by_sku' => [
            $code          => ['gid://shopify/Product/9101' => true],
            'bundle-a-b-c' => ['gid://shopify/Product/9102' => false],
        ],
    ]);

    expect(RepairShopifyPortfolioConnections::run($channel)['repaired'])->toBe(1)
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9101')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8101');
});

test('an upload is refused when the shopify store has a listing with the same sku that none of our products holds, and when the sku is blank or can not be checked', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'product-sku-taken');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'TAKEN-1', 'platform_product_id' => 'gid://shopify/Product/7800']);
    $sibling = StorePortfolio::make()->action($channel, \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 3]], 'price' => 50])), []);
    $sibling->update(['sku' => 'taken-1', 'platform_product_id' => 'gid://shopify/Product/7801']);

    $listings = fn (array $productIds) => ShopifyFake::graphql(['productVariants' => ['edges' => array_merge(
        [['node' => ['id' => 'gid://shopify/ProductVariant/7799', 'sku' => 'TAKEN-10', 'product' => ['id' => 'gid://shopify/Product/7799', 'handle' => 'other', 'status' => 'ACTIVE']]]],
        array_map(fn (string $id) => ['node' => ['id' => "gid://shopify/ProductVariant/$id", 'sku' => 'taken-1', 'product' => ['id' => "gid://shopify/Product/$id", 'handle' => "reed-diffuser-$id", 'status' => 'ARCHIVED']]], $productIds)
    )]]);
    $fake = fn (array $productIds) => ShopifyFake::fake([
        'getProductExistence'    => ShopifyFake::graphql(['product' => null]),
        'productVariantsWithSku' => $listings($productIds),
        'productCreate'          => ShopifyFake::graphql(['productCreate' => ['product' => null, 'userErrors' => [['field' => ['title'], 'message' => 'stop here']]]]),
    ]);

    $fake(['7801', '7802']);
    [$stored, $message] = StoreShopifyProduct::run($portfolio->refresh());
    expect($stored)->toBeFalse()
        ->and($message)->toBe('Your Shopify store already has a product with the sku TAKEN-1 (archived, reed-diffuser-7802). Match this product to it instead of uploading a new one')
        ->and($portfolio->refresh()->errors_response)->not->toBeEmpty()
        ->and(ShopifyFake::calls('productCreate'))->toBe([])
        ->and(ShopifyFake::calls('productVariantsWithSku')[0]['variables']['query'])->toBe('sku:"TAKEN-1"')
        ->and($portfolio->platform_product_id)->toBe('gid://shopify/Product/7800');

    $fake(['7801']);
    StoreShopifyProduct::run($portfolio->refresh());
    expect(ShopifyFake::calls('productCreate'))->toHaveCount(1);

    \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $sibling->id)->update(['status' => false]);
    $fake(['7801']);
    [$stored] = StoreShopifyProduct::run($portfolio->refresh());
    expect($stored)->toBeFalse()
        ->and(ShopifyFake::calls('productCreate'))->toBe([]);
    \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $sibling->id)->update(['status' => true]);

    $sibling->update(['sku' => 'taken-1-bundle']);
    $fake(['7801']);
    [$stored, $message] = StoreShopifyProduct::run($portfolio->refresh());
    expect($stored)->toBeFalse()
        ->and($message)->toContain('reed-diffuser-7801')
        ->and(ShopifyFake::calls('productCreate'))->toBe([]);

    $sibling->update(['platform_product_variant_id' => 'gid://shopify/ProductVariant/7801']);
    $fake(['7801']);
    StoreShopifyProduct::run($portfolio->refresh());
    expect(ShopifyFake::calls('productCreate'))->toHaveCount(1);

    ShopifyFake::fake([
        'getProductExistence'    => ShopifyFake::graphql(['product' => null]),
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['pageInfo' => ['hasNextPage' => true, 'endCursor' => 'next'], 'edges' => []]]),
    ]);
    [$stored, $message] = StoreShopifyProduct::run($portfolio->refresh());
    expect($stored)->toBeFalse()
        ->and($message)->toBe('Could not check whether this product is already in Shopify, nothing was created to avoid a duplicate')
        ->and(ShopifyFake::calls('productVariantsWithSku'))->toHaveCount(5)
        ->and(ShopifyFake::calls('productVariantsWithSku')[1]['variables']['cursor'])->toBe('next');

    ShopifyFake::fake([
        'getProductExistence'    => ShopifyFake::graphql(['product' => null]),
        'productVariantsWithSku' => ShopifyFake::graphql([], [['message' => 'Throttled']]),
    ]);
    [$stored, $message] = StoreShopifyProduct::run($portfolio->refresh());
    expect($stored)->toBeFalse()
        ->and($message)->toBe('Could not check whether this product is already in Shopify, nothing was created to avoid a duplicate');

    $portfolio->update(['sku' => ' ']);
    $orgStockPivots = $this->product->orgStocks()->get()->mapWithKeys(fn ($orgStock) => [$orgStock->id => collect($orgStock->pivot->getAttributes())->only(['quantity', 'trade_units_per_org_stock', 'divisor', 'dividend'])->all()])->all();
    $this->product->orgStocks()->detach();
    ShopifyFake::fake(['getProductExistence' => ShopifyFake::graphql(['product' => null])]);
    [$stored, $message] = StoreShopifyProduct::run($portfolio->refresh());
    $this->product->orgStocks()->sync($orgStockPivots);
    expect($stored)->toBeFalse()
        ->and($message)->toBe(StoreShopifyProduct::NO_SKU_MESSAGE)
        ->and($portfolio->refresh()->errors_response['message'])->toBe(StoreShopifyProduct::NO_SKU_MESSAGE)
        ->and(ShopifyFake::calls('productVariantsWithSku'))->toBe([]);
});

test('repair never re-links a portfolio through a sku that is the code of another product of the shop', function () {
    Queue::fake();
    $channel      = shopifyProductChannel($this, 'bundle-slug-repair')->customerSalesChannel;
    $otherProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));
    $portfolio    = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $portfolio->update(['sku' => Str::lower($otherProduct->code), 'platform_product_id' => 'gid://shopify/Product/9202', 'platform_status' => true]);
    $borrowed = Str::lower($otherProduct->code);

    GetShopifyCatalogueSnapshot::shouldRun()->andReturn([
        'complete'           => true,
        'reason'             => null,
        'variants_read'      => 2,
        'products'           => [
            'gid://shopify/Product/9201' => ['status' => 'ACTIVE', 'variants' => [['id' => 'gid://shopify/ProductVariant/8201', 'sku' => $borrowed, 'at_location' => true]]],
            'gid://shopify/Product/9202' => ['status' => 'ARCHIVED', 'variants' => [['id' => 'gid://shopify/ProductVariant/8202', 'sku' => $borrowed, 'at_location' => true]]],
        ],
        'product_ids_by_sku' => [$borrowed => ['gid://shopify/Product/9201' => true, 'gid://shopify/Product/9202' => false]],
    ]);

    $result = RepairShopifyPortfolioConnections::run($channel);

    expect($result['repaired'])->toBe(0)
        ->and($result['skipped_sku_of_another_product'])->toBe(1)
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9202')
        ->and($portfolio->isShopifyVariantAdopted())->toBeFalse();
});

test('repair only follows a sku that belongs to this portfolio alone, and tries its own product code first', function () {
    Queue::fake();
    $channel      = shopifyProductChannel($this, 'sibling-sku-repair')->customerSalesChannel;
    $portfolio    = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $portfolio->update(['sku' => 'custom-slug', 'platform_product_id' => 'gid://shopify/Product/9302', 'platform_status' => true]);
    $sibling = StorePortfolio::make()->action($channel, \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 6]], 'price' => 50])), []);
    $code = Str::lower($this->product->code);
    $sibling->update(['sku' => $code]);

    $snapshot = [
        'complete'           => true,
        'reason'             => null,
        'variants_read'      => 3,
        'products'           => [
            'gid://shopify/Product/9301' => ['status' => 'ACTIVE', 'variants' => [['id' => 'gid://shopify/ProductVariant/8301', 'sku' => $code, 'at_location' => true]]],
            'gid://shopify/Product/9302' => ['status' => 'ARCHIVED', 'variants' => [['id' => 'gid://shopify/ProductVariant/8302', 'sku' => $code, 'at_location' => true]]],
            'gid://shopify/Product/9303' => ['status' => 'ACTIVE', 'variants' => [['id' => 'gid://shopify/ProductVariant/8303', 'sku' => 'custom-slug', 'at_location' => true]]],
        ],
        'product_ids_by_sku' => [
            $code         => ['gid://shopify/Product/9301' => true, 'gid://shopify/Product/9302' => false],
            'custom-slug' => ['gid://shopify/Product/9303' => true],
        ],
    ];
    GetShopifyCatalogueSnapshot::shouldRun()->andReturn($snapshot, $snapshot);

    $result = RepairShopifyPortfolioConnections::run($channel);
    expect($result['repaired'])->toBe(0)
        ->and($result['skipped_sku_of_another_product'])->toBe(2)
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9302');

    $sibling->update(['sku' => Str::lower($sibling->item_code)]);
    expect(RepairShopifyPortfolioConnections::run($channel)['repaired'])->toBe(1)
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9301');
});

test('a product is never added to a shopify product whose only variant belongs to another of our products, since that would replace the variant', function () {
    Queue::fake();
    $channel    = shopifyProductChannel($this, 'standalone-variant-guard')->customerSalesChannel;
    $newProduct = fn () => \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));

    $holder = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $holder->update(['platform_product_id' => 'gid://shopify/Product/7900', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8900', 'platform_status' => true]);
    $matched  = StorePortfolio::make()->action($channel, $newProduct(), []);
    $uploaded = StorePortfolio::make()->action($channel, $newProduct(), []);
    $matched->update(['sku' => 'MATCH-1']);
    $uploaded->update(['sku' => 'UPLOAD-1', 'platform_product_id' => 'gid://shopify/Product/7900']);

    $variants = fn (array $ids) => ShopifyFake::graphql(['product' => ['variants' => ['edges' => array_map(fn (string $id) => ['node' => ['id' => "gid://shopify/ProductVariant/$id"]], $ids)]]]);
    ShopifyFake::fake([
        'productOnlyVariant'        => $variants(['8900']),
        'getProductVariantsToAdopt' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8900', 'sku' => 'held-sku']]]]]]),
    ]);

    MatchPortfolioToCurrentShopifyProduct::make()->handle($matched, ['shopify_product_id' => 'gid://shopify/Product/7900']);
    [$stored, $message] = StoreShopifyProductVariant::run($uploaded->refresh());

    expect($matched->refresh()->platform_product_id)->toBeNull()
        ->and($matched->errors_response['message'])->toBe('This Shopify product has only one variant and it belongs to '.$holder->item_code.'. Adding this product to it would replace that variant, so nothing was changed. Upload this product to give it a listing of its own')
        ->and($stored)->toBeFalse()
        ->and($message)->toBe('This Shopify product has only one variant and it belongs to '.$holder->item_code.'. Adding this product to it would replace that variant, so this product was unlinked from it. Upload it to give it a listing of its own')
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toBe([])
        ->and($uploaded->refresh()->platform_product_id)->toBeNull()
        ->and($uploaded->platform_status)->toBeFalse()
        ->and($holder->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8900');
    $uploaded->update(['platform_product_id' => 'gid://shopify/Product/7900', 'sku' => 'UPLOAD-1']);

    $single = fn (string $id, string $sku) => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => "gid://shopify/ProductVariant/$id", 'sku' => $sku]]]]]]);
    ShopifyFake::fake(['productOnlyVariant' => $single('8950', 'upload-1')]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBeNull();

    $uploaded->update(['sku' => Str::lower($holder->item_code)]);
    ShopifyFake::fake(['productOnlyVariant' => $single('8950', Str::upper($holder->item_code))]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBe($holder->item_code);

    ShopifyFake::fake(['productOnlyVariant' => $single('8900', $uploaded->item_code)]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBeNull();

    $uploaded->update(['sku' => 'UPLOAD-1', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8900']);
    ShopifyFake::fake(['productOnlyVariant' => $single('8900', '')]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBe($holder->item_code);
    [$stored] = StoreShopifyProductVariant::run($uploaded->refresh());
    expect($stored)->toBeFalse()
        ->and($uploaded->refresh()->platform_product_id)->toBe('gid://shopify/Product/7900')
        ->and($uploaded->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8900')
        ->and(ShopifyFake::calls('ProductVariantsCreate'))->toBe([]);
    $uploaded->update(['platform_product_variant_id' => null]);

    ShopifyFake::fake(['productOnlyVariant' => $variants(['8900', '8901'])]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBeNull()
        ->and(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($holder->refresh(), 'gid://shopify/Product/7900'))->toBeNull();

    ShopifyFake::fake(['productOnlyVariant' => ShopifyFake::graphql([], [['message' => 'Throttled']])]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBeFalse();

    $holder->update(['platform_product_variant_id' => null]);
    ShopifyFake::fake(['productOnlyVariant' => $variants(['8999'])]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBe($holder->item_code);

    \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $holder->id)->update(['status' => false]);
    ShopifyFake::fake([]);
    expect(StoreShopifyProductVariant::ownerOfStandaloneVariantThatWouldBeReplaced($uploaded->refresh(), 'gid://shopify/Product/7900'))->toBeNull()
        ->and(ShopifyFake::calls('productOnlyVariant'))->toBe([]);
});

test('repair leaves disabled portfolios alone, and only corrects the variant id of a portfolio already on its own listing, without marking it adopted', function () {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'repair-skips-own-listing')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/9401', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/8401', 'platform_status' => true]);
    $code = Str::lower($this->product->code);

    $snapshot = fn (string $productId) => [
        'complete'           => true,
        'reason'             => null,
        'variants_read'      => 1,
        'products'           => [$productId => ['status' => 'ACTIVE', 'variants' => [['id' => 'gid://shopify/ProductVariant/8401', 'sku' => $code, 'at_location' => false]]]],
        'product_ids_by_sku' => [$code => [$productId => true]],
    ];
    GetShopifyCatalogueSnapshot::shouldRun()->andReturn($snapshot('gid://shopify/Product/9401'), $snapshot('gid://shopify/Product/9401'), $snapshot('gid://shopify/Product/9402'));

    expect(RepairShopifyPortfolioConnections::run($channel)['repaired'])->toBe(0)
        ->and($portfolio->refresh()->isShopifyVariantAdopted())->toBeFalse();

    $portfolio->update(['platform_product_variant_id' => 'gid://shopify/ProductVariant/stale']);
    expect(RepairShopifyPortfolioConnections::run($channel)['repaired'])->toBe(1)
        ->and($portfolio->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/8401')
        ->and($portfolio->isShopifyVariantAdopted())->toBeFalse();

    \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $portfolio->id)->update(['status' => false]);
    expect(RepairShopifyPortfolioConnections::run($channel)['repaired'])->toBe(0)
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9401');
});

test('a shopify portfolio is only linked to a shopify variant that no other portfolio of its channel holds, closed ones included, without asking shopify', function () {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'link-invariants')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product->refresh(), []);
    $holder    = StorePortfolio::make()->action($channel, \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50])), []);
    $holder->update(['platform_product_id' => 'gid://shopify/Product/9500', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/9600']);
    ShopifyFake::fake([]);

    expect(LinkShopifyPortfolio::run($portfolio, 'gid://shopify/Product/9500', 'gid://shopify/ProductVariant/9600'))->toBe([false, 'This Shopify variant is already linked to '.$holder->item_code.' in this channel'])
        ->and($portfolio->refresh()->platform_product_id)->toBeNull();

    \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $holder->id)->update(['status' => false, 'platform_product_variant_id' => '9600']);
    expect(LinkShopifyPortfolio::run($portfolio->refresh(), 'gid://shopify/Product/9500', 'gid://shopify/ProductVariant/9600')[0])->toBeFalse()
        ->and(LinkShopifyPortfolio::run($portfolio, 'gid://shopify/Product/9500', 'gid://shopify/ProductVariant/9601', ['platform_status' => true]))->toBe([true, null])
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9500')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/9601')
        ->and($portfolio->platform_status)->toBeTrue();

    \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $holder->id)->update(['platform_product_variant_id' => 'gid://shopify/ProductVariant/9601']);
    expect(LinkShopifyPortfolio::run($portfolio->refresh(), 'gid://shopify/Product/9501', 'gid://shopify/ProductVariant/9601'))->toBe([true, null])
        ->and($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9501')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/9601');

    foreach ([['1729426595965733982', null], ['gid://shopify/ProductVariant/9602', null], [null, 'gid://shopify/Product/9502'], [null, '9602'], [null, null]] as [$productId, $variantId]) {
        expect(LinkShopifyPortfolio::run($portfolio, $productId, $variantId)[0])->toBeFalse();
    }
    expect($portfolio->refresh()->platform_product_id)->toBe('gid://shopify/Product/9501')
        ->and($portfolio->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/9601');

    $manualChannel = StoreCustomerSalesChannel::make()->action(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()), Platform::where('type', PlatformTypeEnum::MANUAL)->first(), []);
    expect(LinkShopifyPortfolio::refusal($manualChannel, 'gid://shopify/Product/9503', 'gid://shopify/ProductVariant/9603'))->toBe('This product is not in a Shopify channel, so it can not be linked to a Shopify listing')
        ->and(ShopifyFake::$requests)->toBe([]);
});

test('the stock push and order lines never move a portfolio onto a variant another portfolio holds, and the stock of that listing is still sent', function () {
    Queue::fake();
    $channel    = shopifyProductChannel($this, 'link-heals')->customerSalesChannel;
    $newProduct = fn () => tap(\App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50])), fn ($product) => $product->update(['available_quantity' => 7]));

    $holder = StorePortfolio::make()->action($channel, $newProduct(), []);
    $holder->update(['platform_product_id' => 'gid://shopify/Product/9700', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/9800', 'platform_status' => true]);
    $stale = StorePortfolio::make()->action($channel, $staleProduct = $newProduct(), []);
    $stale->update(['platform_product_id' => 'gid://shopify/Product/9700', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/9899', 'platform_status' => true]);
    $unlinked = StorePortfolio::make()->action($channel, $newProduct(), []);

    ShopifyFake::fake([
        'getProductsVariants'    => fn (array $variables) => ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/9800', 'sku' => strtoupper($staleProduct->code), 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/9800']]]]]], $variables['ids'])]),
        'inventorySetQuantities' => ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => []]]),
    ]);
    BulkUpdateShopifyPortfolio::run($channel->id);

    expect(ShopifyFake::calls('inventorySetQuantities'))->toHaveCount(1, json_encode([
        'requests' => array_map(fn ($request) => $request['operation'] ?? array_keys($request), ShopifyFake::$requests),
        'logs'     => \App\Models\Dropshipping\PlatformPortfolioLogs::whereIn('portfolio_id', [$holder->id, $stale->id, $unlinked->id])->get()->toArray(),
        'location' => $channel->refresh()->user?->shopify_location_id,
    ]));
    expect(ShopifyFake::calls('inventorySetQuantities')[0]['variables']['input']['quantities'])->toBe([['inventoryItemId' => 'gid://shopify/InventoryItem/9800', 'locationId' => 'gid://shopify/Location/1001', 'quantity' => 7]])
        ->and($stale->refresh()->last_stock_value)->toBe(7)
        ->and($stale->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/9899')
        ->and($holder->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/9800');

    $orderLines = new class () {
        use WithShopifyPortfolioMatching;
    };

    expect($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/9701', '9801', $unlinked->item_code)?->id)->toBe($unlinked->id)
        ->and($unlinked->refresh()->platform_product_id)->toBeNull()
        ->and($orderLines->matchShopifyLineItemToPortfolio($channel, 'gid://shopify/Product/9701', 'gid://shopify/ProductVariant/9801', $unlinked->item_code)?->id)->toBe($unlinked->id)
        ->and($unlinked->refresh()->platform_product_id)->toBe('gid://shopify/Product/9701')
        ->and($unlinked->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/9801');
});

test('a shopify store that refuses us is shown as disconnected, a passing shopify error leaves it alone', function () {
    $customer    = createCustomer($this->shop);
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => 'refusing-store-'.Str::lower(Str::random(6))]);
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['name' => 'Name the customer chose', 'can_connect_to_platform' => true, 'platform_status' => true]);

    $answerWith = function (?array $response) use ($channel, $shopifyUser) {
        $client = null;
        if ($response) {
            $client = Mockery::mock(\Gnikyt\BasicShopifyAPI\Contracts\RestRequester::class);
            $client->shouldReceive('request')->andReturn($response);
        }
        $user = Mockery::mock($shopifyUser)->makePartial();
        $user->shouldReceive('getShopifyClient')->andReturn($client);
        $channel->setRelation('user', $user);

        return CheckShopifyChannel::make()->handle($channel)->refresh();
    };

    $throttled = ['errors' => false, 'status' => 200, 'body' => new \Gnikyt\BasicShopifyAPI\ResponseAccess(['errors' => [['message' => 'Throttled']]])];
    $live      = ['errors' => false, 'status' => 200, 'body' => new \Gnikyt\BasicShopifyAPI\ResponseAccess(['data' => ['shop' => ['id' => 'gid://shopify/Shop/1', 'name' => 'Shopify name', 'fulfillmentServices' => []]]])];

    expect($answerWith(['errors' => true, 'status' => 429, 'body' => null])->can_connect_to_platform)->toBeTrue()
        ->and($answerWith(['errors' => true, 'status' => 503, 'body' => null])->platform_status)->toBeTrue()
        ->and($answerWith($throttled)->platform_status)->toBeTrue()
        ->and($answerWith(null)->platform_status)->toBeTrue()
        ->and($answerWith($live)->name)->toBe('Name the customer chose')
        ->and($answerWith(['errors' => true, 'status' => 401, 'body' => null])->can_connect_to_platform)->toBeFalse()
        ->and($channel->platform_status)->toBeFalse();
});

test('the daily check shows a store as disconnected when it refuses to renew our access, and leaves it alone while shopify has a passing error or refuses our own app', function (int $status, array $answer, bool $connected) {
    $shopifyUser = shopifyProductChannel($this, 'renewal-refused-'.Str::lower(Str::random(6)));
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['can_connect_to_platform' => true, 'platform_status' => true]);
    Config::set('shopify-app.expiring_offline_tokens', true);
    $shopifyUser->forceFill([
        'password'                                 => 'fake-access-token',
        'shopify_offline_refresh_token'            => \Illuminate\Support\Facades\Crypt::encryptString('fake-refresh-token'),
        'shopify_offline_access_token_expires_at'  => now()->subDay(),
        'shopify_offline_refresh_token_expires_at' => now()->addDays(60),
    ])->save();
    ShopifyFake::fake(['POST access_token' => fn () => Http::response($answer, $status)]);

    CheckShopifyChannel::run($channel->refresh());

    expect($channel->refresh()->platform_status)->toBe($connected)
        ->and($channel->can_connect_to_platform)->toBe($connected);
})->with([
    'frozen store'               => [402, ['errors' => 'Unavailable Shop'], false],
    'unavailable, other status'  => [403, ['errors' => 'Unavailable Shop'], false],
    'unavailable, server status' => [503, ['errors' => 'Unavailable Shop'], false],
    'revoked access'             => [400, ['error' => 'invalid_grant'], false],
    'uninstalled app'            => [401, ['error' => 'invalid_request'], false],
    'closed store'               => [404, ['errors' => 'Not Found'], false],
    'our app secret is refused'  => [401, ['error' => 'invalid_client'], true],
    'our server is blocked'      => [403, ['errors' => 'Forbidden'], true],
    'shopify is down'            => [503, ['errors' => 'Internal Server Error'], true],
    'too many calls'             => [429, ['errors' => 'Throttled'], true],
]);

test('the daily check shows a store Shopify has under review as disconnected, whichever read is refused', function () {
    $channel     = shopifyProductChannel($this, 'under-review-'.Str::lower(Str::random(6)))->customerSalesChannel;
    $underReview = fn () => Http::response(['data' => null, 'errors' => [['message' => 'Access denied for shop field. Shop is under review.', 'extensions' => ['code' => 'SHOP_PENDING_TERMINATION']]]]);
    $serviceName = \App\Actions\Dropshipping\Shopify\FulfilmentService\GetFulfilmentServiceName::run($channel);
    $shop        = ShopifyFake::graphql(['shop' => ['id' => 'gid://shopify/Shop/1', 'name' => 'Store', 'fulfillmentServices' => [['id' => 'gid://shopify/FulfillmentService/1', 'serviceName' => $serviceName]]]]);

    foreach ([['shop' => $underReview], ['shop' => $shop, 'fulfilmentServiceOwnership' => $underReview]] as $answers) {
        $channel->update(['can_connect_to_platform' => true, 'platform_status' => true]);
        ShopifyFake::fake($answers);

        expect(CheckShopifyChannel::make()->handle($channel->refresh())->refresh()->platform_status)->toBeFalse();
    }
});

test('the six-hourly stock push leaves a product deleted from the store alone for a week, and never stops for a product that takes stock', function () {
    Queue::fake();
    $channel    = shopifyProductChannel($this, 'known-gone-'.Str::lower(Str::random(6)))->customerSalesChannel;
    $newListing = function (string $id, bool $connected) use ($channel) {
        $product = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));
        $product->update(['available_quantity' => 7]);

        return tap(StorePortfolio::make()->action($channel, $product, []))->update(['platform_product_id' => "gid://shopify/Product/$id", 'platform_product_variant_id' => "gid://shopify/ProductVariant/$id", 'platform_status' => $connected, 'exist_in_platform' => $connected]);
    };
    $deleted      = $newListing('9901', true);
    $notConnected = $newListing('9902', false);

    $inStore = ['gid://shopify/Product/9902'];
    $fake    = function ($stockReply = null) use (&$inStore) {
        ShopifyFake::fake([
            'getProductsVariants'    => function (array $variables) use (&$inStore) {
                return ShopifyFake::graphql(['nodes' => array_map(fn (string $id) => in_array($id, $inStore) ? ['id' => $id, 'status' => 'ACTIVE', 'variants' => ['edges' => [['node' => ['id' => str_replace('Product/', 'ProductVariant/', $id), 'sku' => '', 'inventoryItem' => ['id' => str_replace('Product/', 'InventoryItem/', $id)]]]]]] : null, $variables['ids'])]);
            },
            'inventorySetQuantities' => $stockReply ?? ShopifyFake::graphql(['inventorySetQuantities' => ['userErrors' => []]]),
        ]);
    };
    $lookedAt = function (bool $isScheduled = true) use ($channel) {
        BulkUpdateShopifyPortfolio::run($channel->id, null, $isScheduled);

        return collect(Arr::last(ShopifyFake::calls('getProductsVariants'))['variables']['ids'])->map(fn (string $id) => Str::afterLast($id, '/'))->sort()->values()->all();
    };
    $logsOfDeleted = fn () => PlatformPortfolioLogs::where('portfolio_id', $deleted->id)->count();

    $fake(Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]));
    expect($lookedAt())->toBe(['9901', '9902'])
        ->and($notConnected->refresh()->stock_last_fail_updated_at)->not->toBeNull()
        ->and($notConnected->platform_status)->toBeFalse()
        ->and($deleted->refresh()->platform_status)->toBeFalse()
        ->and($deleted->data['gone_from_store']['product_id'])->toBe('gid://shopify/Product/9901');

    $fake();
    $this->travel(6)->hours();
    expect($lookedAt())->toBe(['9902'])
        ->and($notConnected->refresh()->last_stock_value)->toBe(7)
        ->and($logsOfDeleted())->toBe(1);

    expect($lookedAt(false))->toBe(['9901', '9902'])
        ->and($logsOfDeleted())->toBe(2);

    $this->travel(8)->days();
    expect($lookedAt())->toBe(['9901', '9902'])
        ->and($lookedAt())->toBe(['9902']);

    $inStore[] = 'gid://shopify/Product/9901';
    $this->travel(1)->hours();
    expect($lookedAt(false))->toBe(['9901', '9902'])
        ->and($deleted->refresh()->last_stock_value)->toBe(7)
        ->and($lookedAt())->toBe(['9901', '9902']);

    $inStore = ['gid://shopify/Product/9902'];
    $this->travel(1)->hours();
    $lookedAt();
    expect($lookedAt())->toBe(['9902']);
    $deleted->update(['platform_product_id' => 'gid://shopify/Product/9903']);
    expect($lookedAt())->toEqualCanonicalizing(['9902', '9903']);
});

test('a store whose products could not be read logs why, and not that its products do not match or are gone', function ($reply, string $reason) {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'unread-catalogue-'.Str::lower(Str::random(6)))->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/9950', 'platform_product_variant_id' => 'gid://shopify/ProductVariant/9950', 'platform_status' => true, 'exist_in_platform' => true]);
    ShopifyFake::fake(['getProductsVariants' => $reply()]);

    BulkUpdateShopifyPortfolio::run($channel->id, null, true);

    $log = PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->sole();
    expect($log->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL)
        ->and($log->response)->toContain($reason)
        ->and($portfolio->refresh()->platform_status)->toBeTrue()
        ->and($portfolio->data)->not->toHaveKey('gone_from_store');
})->with([
    'store frozen'                 => [fn () => fn () => Http::response(['errors' => 'Unavailable Shop'], 402), 'Unavailable Shop'],
    'throttled'                    => [fn () => fn () => Http::response(['errors' => [['message' => 'Throttled']]]), 'Throttled'],
    'no access, products left out' => [fn () => fn () => ShopifyFake::graphql(['nodes' => [null]], [['message' => 'Access denied for nodes field.']]), 'Access denied'],
]);

test('a store that revoked our refresh token is shown as disconnected, any other renewal failure is raised', function () {
    $customer    = createCustomer($this->shop);
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => 'revoking-store-'.Str::lower(Str::random(6))]);
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['can_connect_to_platform' => true, 'platform_status' => true]);

    $renewalFailsWith = function (?Throwable $previous) {
        $refresher = Mockery::mock(\Osiset\ShopifyApp\Services\OfflineAccessTokenRefresher::class);
        $refresher->shouldReceive('refreshIfNeeded')->andThrow(new \Osiset\ShopifyApp\Exceptions\ApiException('invalid_request', 0, $previous));
        app()->instance(\Osiset\ShopifyApp\Services\OfflineAccessTokenRefresher::class, $refresher);
    };
    $answer = fn (int $status) => new \GuzzleHttp\Exception\ClientException(
        'refused',
        new \GuzzleHttp\Psr7\Request('POST', 'https://store.myshopify.com/admin/oauth/access_token'),
        new \GuzzleHttp\Psr7\Response($status)
    );

    $renewalFailsWith(null);
    expect(fn () => \App\Actions\Dropshipping\Shopify\RefreshShopifyOfflineTokens::run($shopifyUser))->toThrow(\Osiset\ShopifyApp\Exceptions\ApiException::class)
        ->and($channel->refresh()->can_connect_to_platform)->toBeTrue();

    $renewalFailsWith($answer(429));
    expect(fn () => \App\Actions\Dropshipping\Shopify\RefreshShopifyOfflineTokens::run($shopifyUser))->toThrow(\Osiset\ShopifyApp\Exceptions\ApiException::class)
        ->and($channel->refresh()->platform_status)->toBeTrue();

    $renewalFailsWith($answer(404));
    expect(\App\Actions\Dropshipping\Shopify\RefreshShopifyOfflineTokens::run($shopifyUser))->toBeFalse();

    $renewalFailsWith($answer(401));
    expect(\App\Actions\Dropshipping\Shopify\RefreshShopifyOfflineTokens::run($shopifyUser))->toBeFalse()
        ->and($channel->refresh()->can_connect_to_platform)->toBeFalse()
        ->and($channel->platform_status)->toBeFalse();
});

test('a refresh token shopify refuses stays stored and the store is shown as disconnected, even while its access token still works', function () {
    $shopifyUser = shopifyProductChannel($this, 'revoked-token-'.Str::lower(Str::random(6)));
    $channel     = $shopifyUser->customerSalesChannel;
    $channel->update(['can_connect_to_platform' => true, 'platform_status' => true]);
    Config::set('shopify-app.expiring_offline_tokens', true);
    $shopifyUser->forceFill([
        'password'                                 => 'fake-access-token',
        'shopify_offline_refresh_token'            => \Illuminate\Support\Facades\Crypt::encryptString('fake-refresh-token'),
        'shopify_offline_access_token_expires_at'  => now()->addMinutes(50),
        'shopify_offline_refresh_token_expires_at' => now()->addDay(),
    ])->save();
    $storedRefreshToken = $shopifyUser->refresh()->shopify_offline_refresh_token;
    ShopifyFake::fake(['POST access_token' => fn () => Http::response(['error' => 'invalid_grant'], 401)]);

    expect(\App\Actions\Dropshipping\Shopify\RefreshShopifyOfflineTokens::run($shopifyUser))->toBeFalse()
        ->and(ShopifyFake::calls('POST access_token'))->toHaveCount(1)
        ->and($channel->refresh()->can_connect_to_platform)->toBeFalse()
        ->and($channel->platform_status)->toBeFalse()
        ->and($shopifyUser->refresh()->shopify_offline_refresh_token)->toBe($storedRefreshToken);
});

test('a store whose app lost its fulfilment service stops showing as connected, a passing shopify error leaves it alone', function () {
    $shopifyUser = shopifyProductChannel($this, 'detached-'.Str::lower(Str::random(6)));
    $shopifyUser->update(['password' => 'shpat_detached']);
    $channel = $shopifyUser->customerSalesChannel;
    $connect = fn () => $channel->update(['can_connect_to_platform' => true, 'exist_in_platform' => true, 'platform_status' => true]);
    $connect();

    $noOrders = ShopifyFake::graphql(['shop' => ['assignedFulfillmentOrders' => ['edges' => []]]]);
    $passing  = ShopifyFake::graphql([], [['message' => 'Internal error. Looks like something went wrong on our end.', 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]]);
    $detached = ShopifyFake::graphql([], [['message' => 'The api_client is not associated with any fulfillment service.', 'extensions' => ['code' => 'BAD_REQUEST'], 'path' => ['shop', 'assignedFulfillmentOrders']]]);

    Log::spy();
    ShopifyFake::fake(['assignedFulfillmentOrders' => $passing]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, $channel->slug) && str_contains($message, 'Internal error'))->once();
    expect($channel->refresh()->platform_status)->toBeTrue();

    ShopifyFake::fake(['assignedFulfillmentOrders' => $detached]);
    CallbackFulfillmentOrderNotification::run($shopifyUser, ['kind' => 'FULFILLMENT_REQUEST']);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, $channel->slug) && str_contains($message, 'not associated with any fulfillment service'))->once();
    expect($channel->refresh()->platform_status)->toBeFalse()
        ->and($channel->can_connect_to_platform)->toBeTrue();

    $this->artisan('shopify:retrieve_orders', ['customerSalesChannel' => $channel->slug])
        ->expectsOutputToContain('not associated with any fulfillment service')
        ->assertExitCode(1);

    $shopListingOurService = ShopifyFake::graphql(['shop' => ['id' => 'gid://shopify/Shop/77', 'name' => 'Detached', 'fulfillmentServices' => [
        ['id' => 'gid://shopify/FulfillmentService/501', 'serviceName' => GetFulfilmentServiceName::run($channel), 'location' => ['id' => 'gid://shopify/Location/1001']],
    ]]]);
    ShopifyFake::fake(['shop' => $shopListingOurService, 'fulfilmentServiceOwnership' => $detached]);
    expect(CheckShopifyChannel::make()->handle($channel)->refresh()->platform_status)->toBeFalse()
        ->and($channel->exist_in_platform)->toBeTrue();

    ShopifyFake::fake(['shop' => $shopListingOurService, 'fulfilmentServiceOwnership' => $passing]);
    expect(CheckShopifyChannel::make()->handle($channel)->refresh()->platform_status)->toBeFalse();

    ShopifyFake::fake(['shop' => $shopListingOurService, 'fulfilmentServiceOwnership' => $noOrders]);
    expect(CheckShopifyChannel::make()->handle($channel)->refresh()->platform_status)->toBeTrue();

    ShopifyFake::fake(['shop' => $shopListingOurService, 'fulfilmentServiceOwnership' => $passing]);
    expect(CheckShopifyChannel::make()->handle($channel)->refresh()->platform_status)->toBeTrue();

    ShopifyFake::fake(['shop' => $shopListingOurService, 'fulfilmentServiceOwnership' => $detached]);
    expect(CheckShopifyChannel::make()->handle($channel)->refresh()->platform_status)->toBeFalse()
        ->and($channel->can_connect_to_platform)->toBeTrue();

    ShopifyFake::fake(['assignedFulfillmentOrders' => $noOrders]);
    $this->artisan('shopify:retrieve_orders', ['customerSalesChannel' => $channel->slug])
        ->expectsOutputToContain('Retrieved assigned fulfillment orders')
        ->assertExitCode(0);
});

test('the detached report lists the connected stores that no longer hand us their orders and changes nothing', function () {
    $detachedUser = shopifyProductChannel($this, 'report-detached-'.Str::lower(Str::random(6)));
    $healthyUser  = shopifyProductChannel($this, 'report-healthy-'.Str::lower(Str::random(6)));
    foreach ([$detachedUser, $healthyUser] as $shopifyUser) {
        $shopifyUser->update(['password' => 'shpat_report']);
        $shopifyUser->customerSalesChannel->update(['can_connect_to_platform' => true, 'exist_in_platform' => true, 'platform_status' => true]);
    }

    $passing = false;
    ShopifyFake::fake(['fulfilmentServiceOwnership' => function (array $variables, $request) use ($detachedUser, &$passing) {
        if ($passing) {
            return ShopifyFake::graphql([], [['message' => 'Internal error. Looks like something went wrong on our end.']]);
        }

        return str_contains($request->url(), $detachedUser->name)
            ? ShopifyFake::graphql([], [['message' => 'The api_client is not associated with any fulfillment service.']])
            : ShopifyFake::graphql(['shop' => ['assignedFulfillmentOrders' => ['edges' => []]]]);
    }]);

    expect(CheckShopifyChannel::make()->ownsFulfilmentService($detachedUser))->toBeFalse()
        ->and(CheckShopifyChannel::make()->ownsFulfilmentService($healthyUser))->toBeTrue();

    $this->artisan('shopify:check', ['--detached' => true])
        ->expectsOutputToContain($detachedUser->customerSalesChannel->slug)
        ->doesntExpectOutputToContain($healthyUser->customerSalesChannel->slug)
        ->assertExitCode(0);

    $passing = true;
    expect(CheckShopifyChannel::make()->ownsFulfilmentService($detachedUser))->toBeNull()
        ->and($detachedUser->customerSalesChannel->refresh()->platform_status)->toBeTrue();
});

test('creating one product from retina returns at once and the queued job reports the failure on the row', function () {
    Queue::fake();
    \Illuminate\Support\Facades\Event::fake([\App\Events\UploadProductToSalesChannelProgressEvent::class]);

    $shopifyUser = shopifyProductChannel($this, 'retina-single-create');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'UP-RETINA-1']);

    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn(LaunchWebsite::make()->action(createWebsite($this->shop)));
    $username = 'retina-single-'.Str::lower(Str::random(8));
    actingAs(StoreWebUser::make()->action($shopifyUser->customerSalesChannel->customer, ['username' => $username, 'email' => $username.'@testmail.com', 'password' => 'test']), 'retina');

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'          => fn () => throw new Error('Call to a member function on null'),
    ]);

    $this->post(route('retina.models.portfolio.store_new_shopify_product', $portfolio))->assertSuccessful();

    expect(ShopifyFake::$requests)->toBeEmpty();

    $arguments = null;
    StoreNewProductToCurrentShopify::assertPushed(function ($job, array $pushed) use ($portfolio, &$arguments) {
        $arguments = $pushed;

        return $pushed[0]->id === $portfolio->id && $pushed[1]['total'] === 1;
    });

    StoreNewProductToCurrentShopify::make()->asJob(null, $portfolio, $arguments[1]);

    expect($portfolio->refresh()->platform_status)->toBeFalse()
        ->and($portfolio->errors_response['message'])->toContain('Something went wrong on our side');
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\UploadProductToSalesChannelProgressEvent::class, fn ($event) => $event->portfolio->id === $portfolio->id && $event->statistics === ['total' => 1, 'success' => 0, 'fail' => 1]);
});

test('an upload to a store whose client cannot be built tells the customer why on the row', function () {
    $shopifyUser = shopifyProductChannel($this, 'retina-no-client');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);

    StoreNewProductToCurrentShopify::make()->asJob(null, $portfolio, ['cache_key' => 'upload_progress_no_client', 'total' => 1]);

    expect($portfolio->refresh()->platform_status)->toBeFalse()
        ->and($portfolio->errors_response['message'])->toBe('Failed to initialize Shopify GraphQL client');
});

test('a queued upload the queue kills still reports its failure so the waiting page completes', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\UploadProductToSalesChannelProgressEvent::class]);

    $shopifyUser = shopifyProductChannel($this, 'retina-killed-job');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    \Illuminate\Support\Facades\Cache::put('upload_progress_killed_fail', 0, now()->addHour());

    StoreNewProductToCurrentShopify::make()->jobFailed(new \Illuminate\Queue\TimeoutExceededException('killed'), $portfolio, ['cache_key' => 'upload_progress_killed', 'total' => 1]);

    expect($portfolio->refresh()->errors_response)->not->toBeNull();
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\UploadProductToSalesChannelProgressEvent::class, fn ($event) => $event->portfolio->id === $portfolio->id && $event->statistics === ['total' => 1, 'success' => 0, 'fail' => 1]);
});

test('a price for a shopify store selling in another currency is converted, a store in the shop currency or of unknown currency gets it as it is', function () {
    $eur       = \App\Models\Helpers\Currency::where('code', 'EUR')->firstOrFail();
    $converter = new class () {
        use \App\Actions\Dropshipping\Shopify\Product\WithShopifyStoreCurrency;

        public function convert($shopifyUser, $currency, $price): array
        {
            return $this->priceInShopifyStoreCurrency($shopifyUser, $currency, $price);
        }
    };

    \App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange::shouldRun()->once()->andReturn(4.25);

    expect($converter->convert(new \App\Models\Dropshipping\ShopifyUser(['data' => []]), $eur, 45.5))->toBe([45.5, null])
        ->and($converter->convert(new \App\Models\Dropshipping\ShopifyUser(['data' => ['shop' => ['currencyCode' => 'EUR']]]), $eur, 45.5))->toBe([45.5, null])
        ->and($converter->convert(new \App\Models\Dropshipping\ShopifyUser(['data' => ['shop' => ['currencyCode' => 'PLN']]]), $eur, 22.73))->toBe(['96.60', null]);
});

test('a price for a shopify store whose exchange rate is missing is not sent', function () {
    $eur = \App\Models\Helpers\Currency::where('code', 'EUR')->firstOrFail();
    $converter = new class () {
        use \App\Actions\Dropshipping\Shopify\Product\WithShopifyStoreCurrency;

        public function convert($shopifyUser, $currency, $price): array
        {
            return $this->priceInShopifyStoreCurrency($shopifyUser, $currency, $price);
        }
    };

    \App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange::shouldRun()->andReturn(null);

    [$price, $error] = $converter->convert(new \App\Models\Dropshipping\ShopifyUser(['data' => ['shop' => ['currencyCode' => 'PLN']]]), $eur, 22.73);

    expect($price)->toBeNull()->and($error)->toContain('PLN');
});


function channelTextsLanguage($test): Language
{
    return Language::where('code', $test->shop->language->code === 'de' ? 'fr' : 'de')->firstOrFail();
}

function translateTestProduct($test, Language $language, bool $withDescription = true): void
{
    $test->product->update(['description' => '<p>Plain description</p>', 'description_extra' => 'Plain extra']);
    $test->product->setTranslation('name_i8n', $language->code, 'Übersetzter Name '.$test->product->code)
        ->setTranslation('description_extra_i8n', $language->code, 'Übersetztes Extra');
    $withDescription
        ? $test->product->setTranslation('description_i8n', $language->code, '<p>Übersetzte Beschreibung</p>')
        : $test->product->forgetTranslation('description_i8n', $language->code);
    $test->product->save();
    $test->product->refresh();
}

function retinaLanguageWebUser($test, Customer $customer): WebUser
{
    $website = LaunchWebsite::make()->action(createWebsite($test->shop));
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($website);

    $webUser = StoreWebUser::make()->action($customer, ['username' => 'lang-'.Str::random(8), 'email' => Str::random(8).'@testmail.com', 'password' => 'test']);
    actingAs($webUser, 'retina');

    return $webUser;
}

function shopifyUploadFakes(): void
{
    ShopifyFake::fake([
        'productVariantsWithSku'        => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'                 => ShopifyFake::graphql(['productCreate' => ['product' => shopifyProductNode('gid://shopify/Product/7100', 'gid://shopify/ProductVariant/8100', ''), 'userErrors' => []]]),
        'ProductVariantsList'           => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8100', 'title' => 'Default Title', 'price' => '0.00', 'updatedAt' => 'x', 'inventoryQuantity' => 0, 'product' => ['id' => 'gid://shopify/Product/7100', 'title' => 'Listed Product']]]]]]]),
        'ProductVariantsCreate'         => ShopifyFake::graphql(['productVariantsBulkCreate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8101', 'title' => 'Default Title']], 'userErrors' => []]]),
        'getProduct'                    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7100', 'gid://shopify/ProductVariant/8101', 'TR-1')]),
        'GET shop.json'                 => ['shop' => ['id' => 1]],
        'getProductExistence'           => ShopifyFake::graphql(['product' => ['id' => 'gid://shopify/Product/7100', 'title' => 'Listed Product', 'status' => 'ACTIVE']]),
        'getProductInventoryAtLocation' => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8101', 'inventoryItem' => ['inventoryLevel' => ['id' => 'gid://shopify/InventoryLevel/1']]]]]]]]),
    ]);
}

test('with channel languages off a channel gets the shop texts, shows no language choice and cannot re-translate', function () {
    Queue::fake();
    $language = channelTextsLanguage($this);
    translateTestProduct($this, $language);

    $channel = shopifyProductChannel($this, 'languages-off')->customerSalesChannel;
    expect($channel->language_id)->toBeNull();

    $channel->update(['language_id' => $language->id]);
    $portfolio = StorePortfolio::make()->action($channel->refresh(), $this->product, []);

    $fields = collect(EditRetinaCustomerSalesChannel::make()->getCustomerSalesChannelSettingsBlueprint($channel))->pluck('fields')->collapse();

    expect($channel->productTextsLocale())->toBeNull()
        ->and($portfolio->customer_product_name)->toBe($this->product->name)
        ->and($portfolio->customer_description)->toBe('<p>Plain description</p>')
        ->and($fields->has('language_id'))->toBeFalse()
        ->and($fields->get('pricing_type')['information'])->not->toContain('eBay')
        ->and(fn () => RetranslateRetinaPortfolios::make()->handle($channel, [$portfolio->id]))->toThrow(ValidationException::class);

    retinaLanguageWebUser($this, $channel->customer);
    $this->postJson(route('retina.models.dropshipping.bulk.retranslate', $channel->id), ['portfolios' => [$portfolio->id]])->assertForbidden();
    $this->patchJson(route('retina.models.customer_sales_channel.update', $channel->id), ['language_id' => $language->id])->assertUnprocessable();
});

test('shopify create sends exactly what it sent before while channel languages are off', function () {
    Queue::fake();
    $language = channelTextsLanguage($this);
    translateTestProduct($this, $language);
    $channel = shopifyProductChannel($this, 'languages-off-create')->customerSalesChannel;
    $channel->update(['language_id' => $language->id]);

    $portfolio = StorePortfolio::make()->action($channel->refresh(), $this->product, []);
    $portfolio->update(['sku' => 'TR-1', 'customer_product_name' => 'A title the customer typed', 'customer_description' => 'Their own description']);

    shopifyUploadFakes();
    StoreNewProductToCurrentShopify::make()->handle($portfolio->refresh(), []);

    $product = ShopifyFake::calls('productCreate')[0]['variables']['product'];
    expect($product['title'])->toBe($this->product->name)
        ->and($product['handle'])->toStartWith(Str::slug($this->product->name))
        ->and($product['descriptionHtml'])->toStartWith('<p>Plain description</p> Plain extra ');
});

test('a channel in another language gets the translated texts of a new product, per field, on shopify create and from the customer language', function () {
    Queue::fake();
    $language = channelTextsLanguage($this);
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);
    translateTestProduct($this, $language, withDescription: false);

    $customer = StoreCustomer::make()->action($this->shop, [...Customer::factory()->definition(), 'email' => Str::lower(Str::random(12)).'@shopify-test.com']);
    $webUser  = retinaLanguageWebUser($this, $customer);
    $webUser->update(['language_id' => $language->id]);
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => 'languages-on']);
    $shopifyUser->update(['shopify_location_id' => 'gid://shopify/Location/1001', 'shopify_fulfilment_service_id' => 'gid://shopify/FulfillmentService/501']);
    $channel = $shopifyUser->refresh()->customerSalesChannel;

    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'TR-1']);

    shopifyUploadFakes();
    StoreNewProductToCurrentShopify::make()->handle($portfolio->refresh(), []);
    $created = ShopifyFake::calls('productCreate')[0]['variables']['product'];

    $fields = collect(EditRetinaCustomerSalesChannel::make()->getCustomerSalesChannelSettingsBlueprint($channel))->pluck('fields')->collapse();

    expect($channel->language_id)->toBe($language->id)
        ->and($portfolio->customer_product_name)->toBe('Übersetzter Name '.$this->product->code)
        ->and($portfolio->customer_description)->toBe('<p>Plain description</p>')
        ->and($created['title'])->toBe('Übersetzter Name '.$this->product->code)
        ->and($created['descriptionHtml'])->toStartWith('<p>Plain description</p> Übersetztes Extra ')
        ->and($fields->get('language_id')['value'])->toBe($language->id)
        ->and(collect($fields->get('language_id')['options'])->pluck('value')->sort()->values()->all())->toBe(collect([$this->shop->language_id, $language->id])->sort()->values()->all());

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
});

test('a preview language is offered for channels of staff customers only, and the language choice shows only when there is more than one', function () {
    Queue::fake();
    $language = channelTextsLanguage($this);
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [], 'preview_languages' => [$language->id], 'channel_languages' => true]);
    translateTestProduct($this, $language);

    $channel  = shopifyProductChannel($this, 'preview-language')->customerSalesChannel;
    $customer = $channel->customer;
    $fields   = fn () => collect(EditRetinaCustomerSalesChannel::make()->getCustomerSalesChannelSettingsBlueprint($channel->refresh()))->pluck('fields')->collapse();

    $customer->updateQuietly(['is_staff' => false]);
    $channel->update(['language_id' => $language->id]);
    expect($channel->refresh()->offeredLanguageIds())->toBe([$this->shop->language_id])
        ->and($channel->productTextsLocale())->toBeNull()
        ->and($fields()->has('language_id'))->toBeFalse();

    retinaLanguageWebUser($this, $customer);
    $this->patchJson(route('retina.models.customer_sales_channel.update', $channel->id), ['language_id' => $language->id])->assertUnprocessable();

    $customer->updateQuietly(['is_staff' => true]);
    $channel->setRelation('customer', $customer->fresh());
    $this->patchJson(route('retina.models.customer_sales_channel.update', $channel->id), ['language_id' => $language->id])->assertSuccessful();

    $channel = $channel->refresh();
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    expect($channel->productTextsLocale())->toBe($language->code)
        ->and($portfolio->customer_product_name)->toBe('Übersetzter Name '.$this->product->code)
        ->and(collect($fields()->get('language_id')['options'])->pluck('value')->sort()->values()->all())->toBe(collect([$this->shop->language_id, $language->id])->sort()->values()->all());

    $customer->updateQuietly(['is_staff' => false]);
    UpdateShop::make()->action($this->shop, ['preview_languages' => [], 'channel_languages' => false]);
});

test('a new channel gets the product language picked on the create channel page, not the customer interface language', function () {
    Queue::fake();
    $language = channelTextsLanguage($this);
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);

    $customer = StoreCustomer::make()->action($this->shop, [...Customer::factory()->definition(), 'email' => Str::lower(Str::random(12)).'@shopify-test.com']);
    retinaLanguageWebUser($this, $customer)->update(['language_id' => $this->shop->language_id]);

    $this->postJson(route('retina.models.customer_sales_channel.new_language'), ['language_id' => 999999])->assertUnprocessable();
    $this->postJson(route('retina.models.customer_sales_channel.new_language'), ['language_id' => $language->id])->assertSuccessful();

    expect(CreateRetinaDropshippingCustomerSalesChannel::make()->channelLanguage($customer)['value'])->toBe($language->id);

    $this->postJson(route('retina.models.customer_sales_channel.manual.store'), ['name' => 'Picked language'])->assertSuccessful();
    $this->postJson(route('retina.models.customer_sales_channel.new_language'), ['language_id' => $this->shop->language_id])->assertSuccessful();
    $this->postJson(route('retina.models.customer_sales_channel.manual.store'), ['name' => 'Back to shop language'])->assertSuccessful();

    $channels = $customer->customerSalesChannels()->pluck('language_id', 'name');
    expect($channels['Picked language'])->toBe($language->id)
        ->and($channels['Back to shop language'])->toBe($this->shop->language_id);

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
    expect(CreateRetinaDropshippingCustomerSalesChannel::make()->channelLanguage($customer->fresh()))->toBeNull();
});

test('a channel created in an oauth callback without the retina session still gets the picked product language', function () {
    Queue::fake();
    $language = channelTextsLanguage($this);
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);

    $customer = StoreCustomer::make()->action($this->shop, [...Customer::factory()->definition(), 'email' => Str::lower(Str::random(12)).'@shopify-test.com']);
    retinaLanguageWebUser($this, $customer)->update(['language_id' => $this->shop->language_id]);

    $this->postJson(route('retina.models.customer_sales_channel.new_language'), ['language_id' => $language->id])->assertSuccessful();

    app()->instance('request', Request::create(route('webhooks.tiktok.callback')));
    $tiktokPlatform = Platform::where('type', PlatformTypeEnum::TIKTOK)->firstOrFail();
    $customerSalesChannel = StoreCustomerSalesChannel::make()->action($customer->fresh(), $tiktokPlatform, ['name' => 'TikTok callback']);

    expect(request()->hasSession())->toBeFalse()
        ->and($customerSalesChannel->language_id)->toBe($language->id);

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
});

test('re-translate replaces the texts of a live shopify product only when its owner presses it, and keeps its handle', function () {
    Queue::fake();
    $language = channelTextsLanguage($this);
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);
    translateTestProduct($this, $language);

    $channel   = shopifyProductChannel($this, 'retranslate-live')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'TR-1',
        'customer_product_name'       => 'My own title',
        'platform_handle'             => 'my-own-handle',
        'platform_product_id'         => 'gid://shopify/Product/7500',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8500',
    ]);

    retinaLanguageWebUser($this, $channel->customer);
    $this->patchJson(route('retina.models.customer_sales_channel.update', $channel->id), ['language_id' => $language->id])->assertSuccessful();

    expect($channel->refresh()->language_id)->toBe($language->id)
        ->and($portfolio->refresh()->customer_product_name)->toBe('My own title');

    ShopifyFake::fake([
        'ProductVariantsList'       => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8500', 'title' => 'Default Title', 'price' => '0.00', 'updatedAt' => 'x', 'inventoryQuantity' => 0, 'product' => ['id' => 'gid://shopify/Product/7500', 'title' => 'My own title']]]]]]]),
        'ProductVariantsBulkUpdate' => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8500']], 'userErrors' => []]]),
        'productUpdate'             => ShopifyFake::graphql(['productUpdate' => ['product' => shopifyProductNode('gid://shopify/Product/7500', 'gid://shopify/ProductVariant/1', 'x'), 'userErrors' => []]]),
        'getProduct'                => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7500', 'gid://shopify/ProductVariant/8500', 'TR-1')]),
    ]);

    $this->postJson(route('retina.models.dropshipping.bulk.retranslate', $channel->id), ['portfolios' => [$portfolio->id]])
        ->assertOk()
        ->assertExactJson(['in_store' => 1, 'only_my_products' => 0, 'refused' => []]);

    $update = ShopifyFake::calls('productUpdate')[0]['variables']['input'];
    $portfolio->refresh();

    expect($portfolio->customer_product_name)->toBe('Übersetzter Name '.$this->product->code)
        ->and($portfolio->customer_description)->toBe('<p>Übersetzte Beschreibung</p>')
        ->and($portfolio->platform_handle)->toBe('my-own-handle')
        ->and($update['title'])->toBe('Übersetzter Name '.$this->product->code)
        ->and($update['descriptionHtml'])->toStartWith('<p>Übersetzte Beschreibung</p> Übersetztes Extra ')
        ->and(ShopifyFake::calls('ProductVariantsBulkUpdate'))->toBeEmpty()
        ->and(ShopifyFake::$stray)->toBeEmpty();

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
});

test('a shopify edit sends a changed title or description to the store, and a price edit with the same words never does', function () {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'edit-texts')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'ED-1',
        'customer_product_name'       => 'Their title ',
        'customer_description'        => '<p>Their   description &amp; more</p>',
        'platform_product_id'         => 'gid://shopify/Product/7600',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8600',
    ]);

    $fakes = [
        'ProductVariantsList'       => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8600', 'title' => 'Default Title', 'price' => '0.00', 'updatedAt' => 'x', 'inventoryQuantity' => 0, 'product' => ['id' => 'gid://shopify/Product/7600', 'title' => 'Their title']]]]]]]),
        'ProductVariantsBulkUpdate' => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8600']], 'userErrors' => []]]),
        'getProduct'                => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7600', 'gid://shopify/ProductVariant/8600', 'ED-1')]),
        'productUpdate'             => ShopifyFake::graphql(['productUpdate' => ['product' => shopifyProductNode('gid://shopify/Product/7600', 'gid://shopify/ProductVariant/1', 'x'), 'userErrors' => []]]),
    ];

    ShopifyFake::fake($fakes);
    UpdateAndUploadRetinaPortfolioToCurrentChannel::run($portfolio->refresh(), [
        'customer_product_name' => 'Their title',
        'customer_description'  => "<p>Their description &amp; more</p>\n",
        'customer_price'        => '21',
    ]);
    $priceOnly = ShopifyFake::calls('productUpdate');

    ShopifyFake::fake($fakes);
    UpdateAndUploadRetinaPortfolioToCurrentChannel::run($portfolio->refresh(), [
        'customer_product_name' => 'Their new title',
        'customer_description'  => '<p>Their description &amp; more</p>',
    ]);
    $titleEdit = ShopifyFake::calls('productUpdate');

    expect($priceOnly)->toBeEmpty()
        ->and($titleEdit)->toHaveCount(1)
        ->and($titleEdit[0]['variables']['input']['title'])->toBe('Their new title')
        ->and($titleEdit[0]['variables']['input'])->not->toHaveKey('descriptionHtml')
        ->and(ShopifyFake::$stray)->toBeEmpty();
});

test('a price edit of a product whose texts were never edited sends no text, as the dialog shows our texts for them', function () {
    Queue::fake();
    $this->product->update(['description' => '<p>Our description</p>']);
    $channel   = shopifyProductChannel($this, 'edit-null-texts')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'ED-2',
        'customer_product_name'       => null,
        'customer_description'        => null,
        'platform_product_id'         => 'gid://shopify/Product/7700',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8700',
    ]);

    ShopifyFake::fake([
        'ProductVariantsList'       => ShopifyFake::graphql(['product' => ['variants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/8700', 'title' => 'Default Title', 'price' => '0.00', 'updatedAt' => 'x', 'inventoryQuantity' => 0, 'product' => ['id' => 'gid://shopify/Product/7700', 'title' => 'x']]]]]]]),
        'ProductVariantsBulkUpdate' => ShopifyFake::graphql(['productVariantsBulkUpdate' => ['productVariants' => [['id' => 'gid://shopify/ProductVariant/8700']], 'userErrors' => []]]),
        'getProduct'                => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7700', 'gid://shopify/ProductVariant/8700', 'ED-2')]),
    ]);

    UpdateAndUploadRetinaPortfolioToCurrentChannel::run($portfolio->refresh(), [
        'customer_product_name' => $this->product->name,
        'customer_description'  => '<p>Our description</p>',
        'customer_price'        => '23',
    ]);

    expect(ShopifyFake::calls('productUpdate'))->toBeEmpty()
        ->and(ShopifyFake::$stray)->toBeEmpty();
});

test('editing the texts of a product not yet in the shopify store sends nothing and records no error', function () {
    Queue::fake();
    $channel   = shopifyProductChannel($this, 'edit-not-uploaded')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'ED-3']);

    ShopifyFake::fake([]);

    UpdateAndUploadRetinaPortfolioToCurrentChannel::make()->updateShopifyChannel($portfolio->refresh(), ['customer_product_name' => 'Old title', 'customer_description' => null]);

    expect(ShopifyFake::calls('productUpdate'))->toBeEmpty()
        ->and($portfolio->refresh()->errors_response)->toBeEmpty();
});

test('re-translate with no description translation leaves the description alone, in aiku and in the store', function () {
    Queue::fake();
    $language   = channelTextsLanguage($this);
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);
    translateTestProduct($this, $language, withDescription: false);

    $channel   = shopifyProductChannel($this, 'retranslate-name-only')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'TR-2',
        'customer_description'        => null,
        'platform_product_id'         => 'gid://shopify/Product/7800',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8800',
    ]);
    $channel->update(['language_id' => $language->id]);
    $otherChannel = shopifyProductChannel($this, 'retranslate-not-in-store')->customerSalesChannel;
    $otherChannel->update(['language_id' => $language->id]);
    $notInStore = StorePortfolio::make()->action($otherChannel, $this->product, []);
    $notInStore->update(['customer_product_name' => 'Not uploaded']);

    ShopifyFake::fake([
        'getProduct'    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7800', 'gid://shopify/ProductVariant/8800', 'TR-2')]),
        'productUpdate' => ShopifyFake::graphql(['productUpdate' => ['product' => shopifyProductNode('gid://shopify/Product/7800', 'gid://shopify/ProductVariant/1', 'x'), 'userErrors' => []]]),
    ]);

    $result      = RetranslateRetinaPortfolios::make()->handle($channel->refresh(), [$portfolio->id]);
    $otherResult = RetranslateRetinaPortfolios::make()->handle($otherChannel->refresh(), [$notInStore->id]);
    $input       = ShopifyFake::calls('productUpdate')[0]['variables']['input'];

    expect($result)->toBe(['in_store' => 1, 'only_my_products' => 0, 'refused' => []])
        ->and($otherResult)->toBe(['in_store' => 0, 'only_my_products' => 1, 'refused' => []])
        ->and(ShopifyFake::calls('productUpdate'))->toHaveCount(1)
        ->and($input['title'])->toBe('Übersetzter Name '.$this->product->code)
        ->and($input)->not->toHaveKey('descriptionHtml')
        ->and($portfolio->refresh()->customer_description)->toBeNull()
        ->and(ShopifyFake::calls('ProductVariantsBulkUpdate'))->toBeEmpty()
        ->and(ShopifyFake::$stray)->toBeEmpty();

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
});

test('re-translate puts the texts back and says so when shopify refuses them', function () {
    Queue::fake();
    $language   = channelTextsLanguage($this);
    $this->shop = UpdateShop::make()->action($this->shop, ['enabled_languages' => [$language->id], 'channel_languages' => true]);
    translateTestProduct($this, $language);

    $channel   = shopifyProductChannel($this, 'retranslate-refused')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update([
        'sku'                         => 'TR-3',
        'customer_product_name'       => 'Kept title',
        'platform_product_id'         => 'gid://shopify/Product/7900',
        'platform_product_variant_id' => 'gid://shopify/ProductVariant/8900',
    ]);
    $channel->update(['language_id' => $language->id]);

    ShopifyFake::fake([
        'getProduct'    => ShopifyFake::graphql(['product' => shopifyProductNode('gid://shopify/Product/7900', 'gid://shopify/ProductVariant/8900', 'TR-3')]),
        'productUpdate' => ShopifyFake::graphql(['productUpdate' => ['product' => null, 'userErrors' => [['field' => ['title'], 'message' => 'Title is too long']]]]),
    ]);

    $result = RetranslateRetinaPortfolios::make()->handle($channel->refresh(), [$portfolio->id]);

    expect($result['in_store'])->toBe(0)
        ->and($result['refused'])->toHaveCount(1)
        ->and($result['refused'][0])->toContain('Title is too long')
        ->and($portfolio->refresh()->customer_product_name)->toBe('Kept title');

    UpdateShop::make()->action($this->shop, ['channel_languages' => false]);
});

test('shopify fetch_stock leaves out a portfolio taken off the channel, so its 0 does not overwrite the live product with the same sku', function () {
    $channel = shopifyProductChannel($this, 'fetch-stock-removed')->customerSalesChannel;
    $live    = StorePortfolio::make()->action($channel, $this->product, []);
    $removed = StorePortfolio::make()->action($channel, \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50])), []);
    $this->product->update(['available_quantity' => 11]);
    $removed->item->update(['available_quantity' => 0]);
    $live->updateQuietly(['sku' => 'cus1851-sku', 'platform_sku' => null]);
    $removed->updateQuietly(['sku' => 'cus1851-sku', 'platform_sku' => null, 'status' => false]);
    Cache::forget('shopify:fetch_stock:channel:'.$channel->id);

    $payload = \App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackFetchStock::make()->handle($channel->user);

    expect($payload['cus1851-sku'] ?? null)->toBe(\App\Actions\Dropshipping\WooCommerce\Product\UpdateWooCustomerSalesChannelPortfolio::quantityToSend($this->product->refresh(), $channel->refresh()))
        ->and($payload['cus1851-sku'])->toBeGreaterThan(0);
});

test('shopify fetch_stock sends the stock of normal and exclusive products and 0 for the ones that can not be sold', function () {
    $channel = shopifyProductChannel($this, 'fetch-stock-columns')->customerSalesChannel;
    $states  = [
        'normal'                  => ['available_quantity' => 11, 'is_for_sale' => true, 'state' => 'active', 'exclusive_for_customer_id' => null],
        'exclusive'               => ['available_quantity' => 12, 'is_for_sale' => false, 'state' => 'active', 'exclusive_for_customer_id' => $channel->customer_id],
        'exclusive-discontinuing' => ['available_quantity' => 13, 'is_for_sale' => false, 'state' => 'discontinuing', 'exclusive_for_customer_id' => $channel->customer_id],
        'exclusive-discontinued'  => ['available_quantity' => 14, 'is_for_sale' => false, 'state' => 'discontinued', 'exclusive_for_customer_id' => $channel->customer_id],
        'not-for-sale'            => ['available_quantity' => 15, 'is_for_sale' => false, 'state' => 'active', 'exclusive_for_customer_id' => null],
        'discontinued'            => ['available_quantity' => 16, 'is_for_sale' => false, 'state' => 'discontinued', 'exclusive_for_customer_id' => null],
        'no-stock-known'          => ['available_quantity' => null, 'is_for_sale' => true, 'state' => 'active', 'exclusive_for_customer_id' => null],
    ];

    $fullRowPayload = [];
    foreach ($states as $sku => $attributes) {
        $product   = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 50]));
        $portfolio = StorePortfolio::make()->action($channel, $product, []);
        $portfolio->updateQuietly(['sku' => 'columns-'.$sku, 'platform_sku' => 'platform-columns-'.$sku]);
        \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)->update($attributes);
        $quantity = \App\Actions\Dropshipping\WooCommerce\Product\UpdateWooCustomerSalesChannelPortfolio::quantityToSend($product->fresh(), $channel->refresh());

        $fullRowPayload['columns-'.$sku]          = $quantity;
        $fullRowPayload['platform-columns-'.$sku] = $quantity;
    }
    Cache::forget('shopify:fetch_stock:channel:'.$channel->id);

    \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes();
    try {
        $payload = \App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackFetchStock::make()->handle($channel->user);
    } finally {
        \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes(false);
    }

    ksort($payload);
    ksort($fullRowPayload);

    expect($payload)->toBe($fullRowPayload)
        ->and($payload['columns-normal'])->toBe(11)
        ->and($payload['columns-exclusive'])->toBe(12)
        ->and($payload['columns-exclusive-discontinuing'])->toBe(13)
        ->and($payload['columns-exclusive-discontinued'])->toBe(0)
        ->and($payload['columns-not-for-sale'])->toBe(0)
        ->and($payload['columns-discontinued'])->toBe(0)
        ->and($payload['columns-no-stock-known'])->toBe(0);
});

test('my products shows the thumbnail and the gallery picture of each product, and none for a product without them', function (array $webImages) {
    $channel   = shopifyProductChannel($this, 'my-products-images')->customerSalesChannel;
    $portfolio = StorePortfolio::make()->action($channel, $this->product, []);
    $this->product->updateQuietly(['web_images' => $webImages]);
    $stored = json_decode(\Illuminate\Support\Facades\DB::table('products')->where('id', $this->product->id)->value('web_images'), true);

    \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes();
    try {
        $row = myProductsRowOf($portfolio->refresh());
    } finally {
        \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes(false);
        $this->product->updateQuietly(['web_images' => []]);
    }

    expect($row['image'])->toBe(Arr::get($stored, 'main.thumbnail'))
        ->and($row['full_size_image'])->toBe(Arr::get($stored, 'main.gallery'))
        ->and($row['image'])->toBe($webImages['main']['thumbnail'] ?? null)
        ->and($row['full_size_image'])->toBe($webImages['main']['gallery'] ?? null);
})->with([
    'both'         => [['main' => ['original' => ['original' => 'o.jpg'], 'thumbnail' => ['avif' => 't.avif', 'original' => 't.jpg'], 'gallery' => ['avif' => 'g.avif', 'original' => 'g.jpg']], 'all' => [['gallery' => ['original' => 'a.jpg']]]]],
    'no gallery'   => [['main' => ['thumbnail' => ['original' => 't.jpg']]]],
    'no thumbnail' => [['main' => ['gallery' => ['original' => 'g.jpg']]]],
    'no main'      => [['all' => [['gallery' => ['original' => 'a.jpg']]]]],
    'no images'    => [[]],
]);

test('shopify fetch_stock gives a sku shared by live portfolios the stock of the product whose code is the sku, else the lowest stock', function () {
    $stock = \App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackFetchStock::stockPerSku([
        'backf-01' => [
            10 => ['code' => 'BackF-01', 'sku' => 'backf-01', 'quantity' => 11],
            20 => ['code' => 'B-66217-1', 'sku' => 'backf-01', 'quantity' => 0],
        ],
        'shared-1' => [
            30 => ['code' => 'A-1', 'sku' => 'shared-1', 'quantity' => 5],
            40 => ['code' => 'B-1', 'sku' => 'shared-1', 'quantity' => 9],
        ],
        'shared-2' => [
            50 => ['code' => 'A-2', 'sku' => 'shared-2', 'quantity' => 7],
            60 => ['code' => 'B-2', 'sku' => 'shared-2', 'quantity' => 7],
        ],
        'alone'    => [
            70 => ['code' => 'Other', 'sku' => 'alone', 'quantity' => 3],
        ],
    ]);

    expect($stock)->toBe(['backf-01' => 11, 'shared-1' => 5, 'shared-2' => 7, 'alone' => 3]);
});

test('a queued upload Shopify throttles is put back for later and only its last attempt is reported', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\UploadProductToSalesChannelProgressEvent::class]);
    $shopifyUser = shopifyProductChannel($this, 'upload-throttled-later');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'LATER-1']);
    $progress = ['cache_key' => 'upload_progress_later', 'total' => 1];

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'          => Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]]),
    ]);

    $job = StoreNewProductToCurrentShopify::makeJob($portfolio, $progress)->withFakeQueueInteractions();
    $job->handle();
    $job->assertReleased();
    \Illuminate\Support\Facades\Event::assertNotDispatched(\App\Events\UploadProductToSalesChannelProgressEvent::class);

    ShopifyFake::fake(['productVariantsWithSku' => ShopifyFake::graphql([], [['message' => 'Throttled']])]);
    $job = StoreNewProductToCurrentShopify::makeJob($portfolio, $progress)->withFakeQueueInteractions();
    $job->handle();
    $job->assertReleased();

    $job = StoreNewProductToCurrentShopify::makeJob($portfolio, $progress)->withFakeQueueInteractions();
    $job->job->attempts = $job->tries;
    $job->handle();
    $job->assertNotReleased();
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\UploadProductToSalesChannelProgressEvent::class, fn ($event) => $event->statistics === ['total' => 1, 'success' => 0, 'fail' => 1]);

    ShopifyFake::fake(['productVariantsWithSku' => ShopifyFake::graphql([], [['message' => 'Access denied for productVariants field']])]);
    $job = StoreNewProductToCurrentShopify::makeJob($portfolio, $progress)->withFakeQueueInteractions();
    $job->handle();
    $job->assertNotReleased();
    expect($portfolio->refresh()->errors_response['message'])->toBe(StoreShopifyProduct::UNVERIFIED_MESSAGE);

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'          => ShopifyFake::graphql(['productCreate' => ['product' => null, 'userErrors' => [['field' => ['title'], 'message' => 'Title cannot be blank']]]]),
    ]);
    $job = StoreNewProductToCurrentShopify::makeJob($portfolio, $progress)->withFakeQueueInteractions();
    $job->handle();
    $job->assertNotReleased();

    expect($job->tries)->toBe(4)->and($job->maxExceptions)->toBe(1);
});


test('my products says once how many products an upload refused because the store already has them', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'already-in-store-notice');
    $channel     = $shopifyUser->customerSalesChannel;
    $portfolio   = StorePortfolio::make()->action($channel, $this->product, []);
    $portfolio->update(['sku' => 'HELD-1']);
    $page = \App\Actions\Retina\Dropshipping\Portfolio\IndexRetinaPortfolios::make();

    expect($page->alreadyInStoreNotice($channel))->toBeNull();

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => [['node' => ['id' => 'gid://shopify/ProductVariant/9911', 'sku' => 'HELD-1', 'product' => ['id' => 'gid://shopify/Product/9911', 'handle' => 'held', 'status' => 'DRAFT']]]]]]),
    ]);
    StoreShopifyProduct::run($portfolio->refresh());

    expect($page->alreadyInStoreNotice($channel))->toBe('Products already in your Shopify store: 1. Uploading does not create them again, match them to link them.');

    $portfolio->update(['errors_response' => ['message' => str_replace('(draft,', '(archived,', $portfolio->refresh()->errors_response['message'])]]);
    expect($page->alreadyInStoreNotice($channel))->toBeNull();
});

test('a queued upload of a channel closed meanwhile stops quietly instead of failing once per product', function () {
    $shopifyUser = shopifyProductChannel($this, 'closed-mid-bulk');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $shopifyUser->delete();
    \Sentry\Laravel\Facade::spy();

    StoreNewProductToCurrentShopify::make()->asJob(null, $portfolio->fresh(), ['cache_key' => 'upload_progress_closed_mid_bulk', 'total' => 1]);

    \Sentry\Laravel\Facade::shouldNotHaveReceived('captureException');
    $reason = 'The channel of this product is no longer connected to a Shopify store';
    $log    = PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->sole();
    expect($portfolio->refresh()->platform_status)->toBeFalse()
        ->and($portfolio->errors_response)->toBe(['message' => $reason])
        ->and($log->type)->toBe(PlatformPortfolioLogsTypeEnum::UPLOAD)
        ->and($log->status)->toBe(PlatformPortfolioLogsStatusEnum::FAIL)
        ->and($log->response)->toBe($reason);

    $portfolio->update(['errors_response' => null]);
    $shopifyUser->customerSalesChannel->delete();
    expect(StoreShopifyProduct::run($portfolio->fresh()))->toBe([false, $reason])
        ->and($portfolio->refresh()->errors_response)->toBe(['message' => $reason]);
});

test('a product taken off the channel while it is being uploaded ends the upload without an error report', function () {
    Queue::fake();
    $shopifyUser = shopifyProductChannel($this, 'deleted-mid-upload');
    $portfolio   = StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $this->product, []);
    $portfolio->update(['sku' => 'UP-GONE-1']);

    ShopifyFake::fake([
        'productVariantsWithSku' => ShopifyFake::graphql(['productVariants' => ['edges' => []]]),
        'productCreate'          => ShopifyFake::graphql(['productCreate' => ['product' => ['id' => 'gid://shopify/Product/990011', 'title' => 'x'], 'userErrors' => []]]),
    ]);
    StoreShopifyProductVariant::mock()->shouldReceive('handle')->once()->andReturnUsing(function (Portfolio $uploaded) {
        $uploaded->stats()->delete();
        \Illuminate\Support\Facades\DB::table('portfolios')->where('id', $uploaded->id)->delete();

        return [true, []];
    });
    \Sentry\Laravel\Facade::spy();
    Log::spy();

    [$stored, $reason] = StoreShopifyProduct::run($portfolio);

    \Sentry\Laravel\Facade::shouldNotHaveReceived('captureException');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => $context === [
        'customer_sales_channel_id' => $shopifyUser->customer_sales_channel_id,
        'shopify_product_id'        => 'gid://shopify/Product/990011',
    ])->once();
    expect($stored)->toBeFalse()
        ->and($reason)->toBe('This product was taken off the channel while it was being uploaded');
});

function shopifyTokenExchange(Closure $answer): void
{
    Config::set('shopify-app.api_key', 'test-key');
    Config::set('shopify-app.api_secret', 'test-secret');
    Event::fake([AppInstalledEvent::class]);
    app()->instance(VerifyThemeSupport::class, Mockery::mock(VerifyThemeSupport::class, fn ($mock) => $mock->shouldReceive('__invoke')->andReturn(0)));
    ShopifyFake::fake(['POST access_token' => $answer]);
}

test('a shopify callback repeated by the browser spends its code once and every repeat gets the proof of the install that completed', function () {
    LaunchWebsite::make()->action(createWebsite($this->shop));
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $row      = waitingShopifyUser($customer, 'repeated-callback.myshopify.com', '');
    $spent    = [];
    shopifyTokenExchange(function (array $variables, $request) use (&$spent) {
        $code = $request->data()['code'];
        if ($code === 'refused' || in_array($code, $spent)) {
            return Http::response(['error' => 'invalid_request', 'error_description' => 'The authorization code was not found or was already used'], 400);
        }
        $spent[] = $code;

        return ['access_token' => 'shpat_new_token', 'scope' => 'read_products'];
    });
    $this->get(ClaimShopifyUser::make()->authenticateUrl($customer, 'repeated-callback.myshopify.com'))->assertOk();

    $callback = signedShopifyCallback('repeated-callback.myshopify.com', code: 'good');
    $location = $this->get($callback)->assertRedirectContains('/shopify-user/claim?proof=')->headers->get('Location');

    expect($row->fresh()->password)->toBe('shpat_new_token')
        ->and($this->get($callback)->assertRedirect()->headers->get('Location'))->toBe($location)
        ->and(ShopifyFake::calls('POST access_token'))->toHaveCount(1);

    waitingShopifyUser($customer, 'somebody-elses.myshopify.com', 'shpat_other_token');
    parse_str(parse_url(ClaimShopifyUser::make()->authenticateUrl($customer, 'somebody-elses.myshopify.com'), PHP_URL_QUERY), $otherClaim);
    expect($this->post($callback, $otherClaim)->headers->get('Location'))->toBe($location);

    $this->get(signedShopifyCallback('repeated-callback.myshopify.com', code: 'refused'))->assertServerError();
    expect($this->get(str_replace('code=good', 'code=forged', $callback))->headers->get('Location'))->toBeNull()
        ->and(ShopifyFake::calls('POST access_token'))->toHaveCount(2);

    $this->travel(2)->minutes();
    $this->get($callback)->assertServerError();
    expect($row->fresh()->password)->toBe('shpat_new_token');
});

test('a repeat that arrives while the first callback is still being exchanged waits and does not spend the code', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $row      = waitingShopifyUser($customer, 'busy-callback.myshopify.com', '');
    $callback = '';
    $repeat   = null;
    Sleep::fake(syncWithCarbon: true);
    shopifyTokenExchange(function () use (&$callback, &$repeat) {
        $repeat ??= $this->get($callback);

        return ['access_token' => 'shpat_new_token', 'scope' => 'read_products'];
    });

    $callback = signedShopifyCallback('busy-callback.myshopify.com');
    $this->get($callback)->assertRedirectContains('busy-callback.myshopify.com');

    $repeat->assertServerError();
    expect($row->fresh()->password)->toBe('shpat_new_token')
        ->and(ShopifyFake::calls('POST access_token'))->toHaveCount(1);
});

test('a completed install gives a proof only for the very store that was installed', function () {
    LaunchWebsite::make()->action(createWebsite($this->shop));
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $own      = waitingShopifyUser($customer, 'installed-own.myshopify.com', 'shpat_own_token');
    waitingShopifyUser($customer, 'not-installed.myshopify.com', 'shpat_other_token');
    Config::set('shopify-app.api_key', 'test-key');
    Config::set('shopify-app.api_secret', 'test-secret');
    shopifyInstallCompletes(true, $own->id);

    $encode  = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    $body    = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])).'.'.$encode(json_encode([
        'iss'  => 'https://installed-own.myshopify.com/admin',
        'dest' => 'https://installed-own.myshopify.com',
        'aud'  => 'test-key',
        'sub'  => '1',
        'exp'  => now()->addMinute()->timestamp,
        'nbf'  => now()->subMinute()->timestamp,
        'iat'  => now()->subMinute()->timestamp,
        'jti'  => 'jti',
        'sid'  => 'sid',
    ]));
    $idToken = $body.'.'.$encode(hash_hmac('sha256', $body, 'test-secret', true));
    $claim   = function (string $shopDomain) use ($customer) {
        parse_str(parse_url(ClaimShopifyUser::make()->authenticateUrl($customer, $shopDomain), PHP_URL_QUERY), $query);

        return $query;
    };
    $install = route('pupil.authenticate', ['shop' => 'installed-own.myshopify.com', 'id_token' => $idToken]);

    expect((string) $this->post($install, $claim('not-installed.myshopify.com'))->headers->get('Location'))->not->toContain('proof=')
        ->and((string) $this->json('GET', $install, $claim('not-installed.myshopify.com'))->headers->get('Location'))->not->toContain('proof=');

    $this->get($install.'&'.http_build_query(['claim' => $claim('installed-own.myshopify.com')['claim']]))->assertRedirectContains('/shopify-user/claim?proof=');
});

test('a token exchange that shopify refuses is an error even when the store already holds a token, and a repeat of it is no success', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $row      = waitingShopifyUser($customer, 'refused-callback.myshopify.com', 'shpat_old_token');
    shopifyTokenExchange(fn () => Http::response(['error' => 'invalid_request', 'error_description' => 'The authorization code was not found or was already used'], 400));

    $callback = signedShopifyCallback('refused-callback.myshopify.com');
    $this->get($callback)->assertServerError();
    $this->get($callback)->assertServerError();

    expect($row->fresh()->password)->toBe('shpat_old_token')
        ->and(ShopifyFake::calls('POST access_token'))->toHaveCount(2);
});
