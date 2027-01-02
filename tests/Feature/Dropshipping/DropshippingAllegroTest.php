<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dropshipping\Allegro\Order\ValidateIncomingAllegroOrder;
use App\Actions\Dropshipping\Allegro\Product\StoreProductToAllegro;
use App\Actions\Dropshipping\Allegro\Product\UpdateInventoryAllegro;
use App\Actions\Dropshipping\Allegro\Product\UpdateInventoryInAllegroPortfolio;
use App\Actions\Dropshipping\Allegro\User\StoreAllegroUser;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\Translations\DetectLanguageWithJev;
use App\Actions\Helpers\Translations\Translate;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\Portfolio;
use App\Models\Helpers\Language;
use App\Models\Ordering\Order;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Decorators\JobDecorator;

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
    $this->otherProduct    = StoreProduct::make()->action(
        $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first(),
        array_merge(Product::factory()->definition(), [
            'trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]],
            'price'       => 50,
        ])
    );

    Http::fake();
});

function allegroChannel(Customer $customer): AllegroUser
{
    return StoreAllegroUser::make()->handle($customer, [
        'allegro_id'              => (string) Str::uuid(),
        'name'                    => 'Allegro '.Str::random(4),
        'access_token'            => 'access-token',
        'access_token_expire_in'  => (string) now()->addHour()->timestamp,
        'refresh_token'           => 'refresh-token',
        'refresh_token_expire_in' => (string) now()->addMonth()->timestamp,
        'data'                    => [],
        'settings'                => [],
    ]);
}

function listedAllegroPortfolio(AllegroUser $allegroUser, $product, string $offerId): Portfolio
{
    $portfolio = StorePortfolio::make()->action($allegroUser->customerSalesChannel, $product, []);
    $portfolio->update(['platform_product_id' => $offerId, 'platform_status' => true]);

    return $portfolio->refresh();
}

function allegroLineItem(string $offerId, ?string $externalId, int $quantity = 1): array
{
    return [
        'id'       => (string) Str::uuid(),
        'offer'    => ['id' => $offerId, 'name' => 'Offer '.$offerId, 'external' => $externalId === null ? null : ['id' => $externalId]],
        'quantity' => $quantity,
        'boughtAt' => now()->subHour()->toIso8601ZuluString(),
    ];
}

function allegroOrder(array $lineItems, array $overrides = []): array
{
    return array_replace_recursive([
        'id'          => (string) Str::uuid(),
        'status'      => 'READY_FOR_PROCESSING',
        'buyer'       => ['login' => 'buyer-'.Str::random(6), 'email' => 'buyer@example.com'],
        'delivery'    => ['address' => ['firstName' => 'Anna', 'lastName' => 'Nowak', 'street' => 'Ul. Prosta 1', 'zipCode' => '00-001', 'city' => 'Warszawa', 'countryCode' => 'PL']],
        'fulfillment' => ['status' => 'NEW', 'shipmentSummary' => ['lineItemsSent' => 'NONE']],
        'lineItems'   => $lineItems,
    ], $overrides);
}

test('an Allegro line on a copied offer is imported by the portfolio id in its external id, and a line still unmatched is named in the internal notes (PRE-197)', function () {
    $allegroUser = allegroChannel($this->customer);
    $listed      = listedAllegroPortfolio($allegroUser, $this->product, '19178950897');
    $copied      = listedAllegroPortfolio($allegroUser, $this->otherProduct, '19178950168');

    $matched   = allegroLineItem('19178950897', (string) $listed->id);
    $copyLine  = allegroLineItem('19215841316', (string) $copied->id, 2);
    $notOurs   = allegroLineItem('18879337026', 'TeaBx-01');
    $allegro   = allegroOrder([$matched, $copyLine, $notOurs]);

    ValidateIncomingAllegroOrder::run($allegroUser, $allegro);

    $order        = Order::where('platform_order_id', $allegro['id'])->firstOrFail();
    $transactions = $order->transactions()->where('model_type', 'Product')->get()->keyBy('platform_transaction_id');

    expect($transactions)->toHaveCount(2)
        ->and($transactions[$matched['id']]->model_id)->toBe($this->product->id)
        ->and($transactions[$copyLine['id']]->model_id)->toBe($this->otherProduct->id)
        ->and((int) $transactions[$copyLine['id']]->quantity_ordered)->toBe(2)
        ->and(Arr::pluck($order->data['allegro_unmatched_line_items'], 'offer_id'))->toBe(['18879337026'])
        ->and($order->internal_notes)->toContain('1 x Offer 18879337026 (offer 18879337026)')
        ->and($copied->refresh()->platform_product_id)->toBe('19178950168');
});

test('an Allegro order whose every line sits on a copied offer is imported only while untouched and recent (PRE-197)', function () {
    $allegroUser = allegroChannel($this->customer);
    $portfolio   = listedAllegroPortfolio($allegroUser, $this->product, '19178950168');

    $recent = allegroOrder([allegroLineItem('19215841316', (string) $portfolio->id)]);
    $sent   = allegroOrder([allegroLineItem('19215841316', (string) $portfolio->id)], ['fulfillment' => ['status' => 'SENT', 'shipmentSummary' => ['lineItemsSent' => 'ALL']]]);
    $old    = allegroOrder([array_merge(allegroLineItem('19215841316', (string) $portfolio->id), ['boughtAt' => now()->subDays(ValidateIncomingAllegroOrder::EXTERNAL_ID_MATCH_MAX_AGE_DAYS + 1)->toIso8601ZuluString()])]);

    foreach ([$recent, $sent, $old] as $allegro) {
        ValidateIncomingAllegroOrder::run($allegroUser, $allegro);
    }

    expect(Order::where('platform_order_id', $recent['id'])->firstOrFail()->transactions()->where('model_type', 'Product')->value('model_id'))->toBe($this->product->id)
        ->and(Order::where('platform_order_id', $sent['id'])->exists())->toBeFalse()
        ->and(Order::where('platform_order_id', $old['id'])->exists())->toBeFalse();
});

test('an Allegro external id naming a portfolio of another channel is not ours (PRE-197)', function () {
    $allegroUser    = allegroChannel($this->customer);
    $otherChannel   = allegroChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()));
    $otherPortfolio = listedAllegroPortfolio($otherChannel, $this->product, '19178950168');

    $allegro = allegroOrder([allegroLineItem('19215841316', (string) $otherPortfolio->id)]);

    ValidateIncomingAllegroOrder::run($allegroUser, $allegro);

    expect(Order::where('platform_order_id', $allegro['id'])->exists())->toBeFalse()
        ->and($allegroUser->debugWebhooks()->count())->toBe(0);
});

test('the Allegro stock sweep loads the products of a channel in one go, and sends and queues what loading them one by one did', function () {
    config(['services.allegro.base_url' => 'https://allegro.test']);
    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake(['*/me' => Http::response(['id' => '4711']), '*' => Http::response([])]);
    $family   = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $products = collect([$this->product, $this->otherProduct])->concat(collect(range(1, 6))->map(fn () => StoreProduct::make()->action($family, array_merge(Product::factory()->definition(), [
        'trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]],
        'price'       => 50,
    ]))));

    $sweep = function (array $cases) use ($products) {
        $allegroUser = allegroChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()));
        $channel     = $allegroUser->customerSalesChannel;

        foreach ($cases as $index => $case) {
            $portfolio = listedAllegroPortfolio($allegroUser, $products[$index], "offer-$index");
            Portfolio::whereKey($portfolio->id)->update([
                'exist_in_platform'     => true,
                'data'                  => $case === 'ended for empty stock' ? json_encode(['allegro_publication' => ['status' => 'ENDED', 'ended_by' => 'EMPTY_STOCK']]) : '{}',
                'stock_last_updated_at' => $case === 'never sent' ? null : now()->subHour(),
            ]);
            Product::withTrashed()->whereKey($products[$index]->id)->update([
                'available_quantity'            => 10 + $index,
                'is_for_sale'                   => true,
                'available_quantity_updated_at' => in_array($case, ['unchanged', 'ended for empty stock']) ? now()->subDay() : now()->subMinute(),
                'deleted_at'                    => $case === 'deleted product' ? now() : null,
            ]);
        }

        $due = Portfolio::where('customer_sales_channel_id', $channel->id)
            ->whereNotNull('platform_product_id')
            ->where('item_type', 'Product')
            ->where('exist_in_platform', true)
            ->get()
            ->filter(fn (Portfolio $portfolio) => !$portfolio->stock_last_updated_at
                || ($portfolio->item->available_quantity > 0 && Arr::get($portfolio->data, 'allegro_publication.ended_by') === 'EMPTY_STOCK')
                || !$portfolio->item->available_quantity_updated_at
                || $portfolio->item->available_quantity_updated_at->gt($portfolio->stock_last_updated_at))
            ->values();
        $expectedJobs  = $due->slice(1)->map(fn (Portfolio $portfolio) => serialize(UpdateInventoryAllegro::makeJob($portfolio)))->values()->all();
        $expectedFirst = ['/sale/product-offers/'.$due->first()->platform_product_id, 99];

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
        UpdateInventoryInAllegroPortfolio::run($channel);
        $productQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "products"'))->count();
        DB::disableQueryLog();

        $jobs = Queue::pushed(JobDecorator::class, fn (JobDecorator $job) => $job->decorates(UpdateInventoryAllegro::class))->map(function (JobDecorator $job) {
            $queued = clone $job;
            $queued->delay(null);

            return serialize($queued);
        })->values()->all();
        $push = collect(Http::recorded())->slice($requestsBefore)->map(fn (array $pair) => $pair[0])->filter(fn ($request) => $request->method() === 'PATCH')->sole();

        expect($jobs)->toBe($expectedJobs)
            ->and([parse_url($push->url(), PHP_URL_PATH), $push['stock']['available']])->toBe($expectedFirst);

        return ['jobs' => count($jobs), 'product queries' => $productQueries];
    };

    $small = $sweep(['changed', 'changed']);
    $large = $sweep(['changed', 'unchanged', 'never sent', 'deleted product', 'never sent', 'ended for empty stock', 'changed', 'changed']);

    expect($small['jobs'])->toBe(1)
        ->and($large['jobs'])->toBe(6)
        ->and($small['product queries'])->toBe(2)
        ->and($large['product queries'])->toBe(2);
});

test('a refused Allegro stock push waits a day, and an offer Allegro answers as missing leaves the sweep (INI-793)', function () {
    config(['services.allegro.base_url' => 'https://allegro.test']);
    $offer = [['errors' => [['userMessage' => 'Allegro is busy']]], 503];

    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$offer) {
        return $request->method() === 'PATCH'
            ? Http::response(['errors' => [['userMessage' => 'Offer 19178950168 does not exist.']]], 404)
            : Http::response(...$offer);
    });

    $allegroUser = allegroChannel($this->customer);
    $portfolio   = listedAllegroPortfolio($allegroUser, $this->product, '19178950168');
    Portfolio::whereKey($portfolio->id)->update(['exist_in_platform' => true]);
    Product::whereKey($this->product->id)->update(['available_quantity' => 10, 'is_for_sale' => true, 'available_quantity_updated_at' => now()->subDays(2)]);

    $isDue = fn () => UpdateInventoryInAllegroPortfolio::make()->checkIfApplicable($portfolio->fresh());

    UpdateInventoryAllegro::run($portfolio->fresh());

    expect($portfolio->fresh()->exist_in_platform)->toBeTrue()
        ->and($portfolio->fresh()->stock_last_fail_updated_at)->not->toBeNull()
        ->and($isDue())->toBeFalse();

    Portfolio::whereKey($portfolio->id)->update(['stock_last_fail_updated_at' => now()->subHours(25)]);
    expect($isDue())->toBeTrue();

    Portfolio::whereKey($portfolio->id)->update(['stock_last_fail_updated_at' => now()->subHour()]);
    Product::whereKey($this->product->id)->update(['available_quantity_updated_at' => now()->subMinute()]);
    expect($isDue())->toBeTrue();

    $offer = [[], 404];
    UpdateInventoryAllegro::run($portfolio->fresh());

    expect($portfolio->fresh()->exist_in_platform)->toBeFalse()
        ->and($portfolio->fresh()->platform_status)->toBeFalse()
        ->and(Arr::get($portfolio->fresh()->errors_response, 'message'))->toContain('Allegro no longer has offer 19178950168');
});

test('an Allegro channel that cannot be reached is skipped, marked after three days of failures while other channels answer, and its check no longer passes on an error (INI-793)', function () {
    config(['services.allegro.base_url' => 'https://allegro.test']);
    Queue::fake();
    $everyoneFails = false;
    $busy          = false;

    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake([
        '*/me' => function ($request) use (&$everyoneFails, &$busy) {
            if ($busy) {
                return Http::response(['errors' => [['userMessage' => 'Allegro is busy']]], 503);
            }

            return $everyoneFails || $request->header('Authorization')[0] === 'Bearer dead-token'
                ? Http::response(['error_description' => 'Invalid access token'], 401)
                : Http::response(['id' => '4711']);
        },
        '*'    => Http::response([]),
    ]);

    $allegroUser = allegroChannel($this->customer);
    $allegroUser->update(['access_token' => 'dead-token']);
    $channel = $allegroUser->customerSalesChannel;
    $channel->update(['platform_status' => true, 'stock_update' => true]);
    allegroChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()))->customerSalesChannel->update(['platform_status' => true, 'stock_update' => true]);
    $portfolio = listedAllegroPortfolio($allegroUser, $this->product, '19178950168');
    Portfolio::whereKey($portfolio->id)->update(['exist_in_platform' => true]);

    $failingForFourDays = function () use ($channel) {
        $settings = $channel->refresh()->settings;
        data_set($settings, 'stock_update.connection_failing', ['since' => now()->subDays(4)->toIso8601String(), 'last' => now()->subHours(2)->toIso8601String(), 'reason' => 'earlier']);
        $channel->update(['settings' => $settings]);
        \App\Models\Dropshipping\CustomerSalesChannel::query()->update(['ban_stock_update_util' => null]);
    };

    UpdateInventoryInAllegroPortfolio::run();
    $channel->refresh();

    expect($channel->platform_status)->toBeTrue()
        ->and(Arr::get($channel->settings, 'stock_update.connection_failing.reason'))->toBe('Invalid access token')
        ->and(\App\Models\Dropshipping\PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)->count())->toBe(0);

    $everyoneFails = true;
    $failingForFourDays();
    UpdateInventoryInAllegroPortfolio::run();
    expect($channel->refresh()->platform_status)->toBeTrue();

    $everyoneFails = false;
    $failingForFourDays();
    UpdateInventoryInAllegroPortfolio::run();
    $channel->refresh();

    expect($channel->platform_status)->toBeFalse()
        ->and($channel->state)->toBe(\App\Enums\Dropshipping\CustomerSalesChannelStateEnum::NOT_READY)
        ->and(Arr::get($channel->settings, 'allegro.not_ready_reason'))->toBe('Invalid access token');

    $channel->update(['platform_status' => true, 'state' => \App\Enums\Dropshipping\CustomerSalesChannelStateEnum::AUTHENTICATED]);
    \App\Actions\Dropshipping\Allegro\User\CheckAllegroChannel::run($allegroUser);

    expect($channel->refresh()->platform_status)->toBeFalse();

    $channel->update(['platform_status' => true, 'state' => \App\Enums\Dropshipping\CustomerSalesChannelStateEnum::AUTHENTICATED]);
    $busy = true;
    \App\Actions\Dropshipping\Allegro\User\CheckAllegroChannel::run($allegroUser);

    expect($channel->refresh()->platform_status)->toBeTrue();
});

test('an Allegro offer that is always refused while its stock is below the last accepted quantity is sent once a day, and a live one is sent at once after a passing fault (INI-793)', function () {
    config(['services.allegro.base_url' => 'https://allegro.test']);

    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake(['*' => Http::response(['errors' => [['userMessage' => 'Offer cannot be changed']]], 422)]);

    $portfolio = listedAllegroPortfolio(allegroChannel($this->customer), $this->product, '19178950999');
    Portfolio::whereKey($portfolio->id)->update(['exist_in_platform' => true, 'last_stock_value' => 902, 'stock_last_updated_at' => now()->subDays(50)]);
    Product::whereKey($this->product->id)->update(['available_quantity' => 18, 'is_for_sale' => true, 'available_quantity_updated_at' => now()->subDay()]);

    $pushes = pushesPerDayOfRefusedListing(
        $portfolio,
        2,
        fn (Portfolio $portfolio) => UpdateInventoryInAllegroPortfolio::make()->checkIfApplicable($portfolio),
        fn (Portfolio $portfolio) => UpdateInventoryAllegro::run($portfolio)
    );

    expect($pushes[0])->toBeGreaterThan(3)->toBeLessThan(12)
        ->and(max(array_slice($pushes, 1)))->toBeLessThanOrEqual(2)
        ->and(array_sum(array_slice($pushes, 1)))->toBeLessThanOrEqual(5);
});

test('an expired Allegro connection is stored and shown as a request to reconnect, never with the access token (INI-793)', function () {
    config(['services.allegro.base_url' => 'https://allegro.test']);
    Queue::fake();
    $token = 'eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9.'.Str::random(700).'.***';

    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake([
        '*/me' => fn ($request) => $request->header('Authorization')[0] === 'Bearer dead-token'
            ? Http::response(['error' => 'invalid_token', 'error_description' => 'Access token expired: '.$token], 401)
            : Http::response(['id' => '4711']),
        '*'    => Http::response([]),
    ]);

    $allegroUser = allegroChannel($this->customer);
    $allegroUser->update(['access_token' => 'dead-token']);
    $channel = $allegroUser->customerSalesChannel;
    $channel->update(['platform_status' => true, 'stock_update' => true]);
    allegroChannel(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()))->customerSalesChannel->update(['platform_status' => true, 'stock_update' => true]);

    UpdateInventoryInAllegroPortfolio::run();
    $channel->refresh();

    expect(Arr::get($channel->settings, 'stock_update.connection_failing.reason'))->toBe(AllegroUser::RECONNECT_MESSAGE)
        ->and(json_encode($channel->settings))->not->toContain('eyJ');

    $settings = $channel->settings;
    data_set($settings, 'stock_update.connection_failing', ['since' => now()->subDays(4)->toIso8601String(), 'last' => now()->subHours(2)->toIso8601String(), 'reason' => 'Access token expired: '.$token]);
    $channel->update(['settings' => $settings, 'ban_stock_update_util' => null]);
    \App\Models\Dropshipping\CustomerSalesChannel::query()->update(['ban_stock_update_util' => null]);

    UpdateInventoryInAllegroPortfolio::run();
    $channel->refresh();

    expect($channel->platform_status)->toBeFalse()
        ->and(Arr::get($channel->settings, 'allegro.not_ready_reason'))->toBe(AllegroUser::RECONNECT_MESSAGE)
        ->and(json_encode($channel->settings))->not->toContain('eyJ');
});

function uploadToAllegro(AllegroUser $allegroUser, Product $product): array
{
    Queue::fake();

    $sentOffers  = [];
    $allegroUser = Mockery::mock($allegroUser)->makePartial();
    $allegroUser->data     = ['marketplace_id' => 'allegro-pl', 'responsible_producer_id' => 'producer', 'responsible_person_id' => 'person'];
    $allegroUser->settings = ['shipping' => ['id' => 'rates'], 'policy' => ['return_id' => 'returns']];
    $allegroUser->shouldReceive('getProductByEan')->andReturn([]);
    $allegroUser->shouldReceive('getRecommendedCategory')->andReturn(['matchingCategories' => [['id' => '1']]]);
    $allegroUser->shouldReceive('getCategoryParameters')->andReturn(['parameters' => []]);
    $allegroUser->shouldReceive('proposeProduct')->andReturn(['id' => 'catalogue-product', 'category' => ['id' => '1']]);
    $allegroUser->shouldReceive('publishOffers')->andReturn([]);
    $allegroUser->shouldReceive('createOffer')->andReturnUsing(function (array $offer) use (&$sentOffers) {
        $sentOffers[] = $offer;

        return ['id' => '19270000001'];
    });

    GetCurrencyExchange::shouldRun()->andReturn(5.0);

    $portfolio = StorePortfolio::make()->action($allegroUser->customerSalesChannel, $product, []);
    $portfolio->customerSalesChannel->setRelation('user', $allegroUser);

    StoreProductToAllegro::run($portfolio);

    return [$sentOffers, $portfolio->refresh()];
}

test('an Allegro upload sends the warnings we hold for the product in the language of the offer, never that it is safe for use (MER-40)', function () {
    $portuguese = Language::where('code', 'pt')->firstOrFail();
    $this->product->update(['gpsr_warnings' => 'Nunca deixe a vela acesa sem vigilância.']);

    DetectLanguageWithJev::shouldRun()->once()->andReturn($portuguese);
    Translate::shouldRun()->once()
        ->withArgs(fn (string $text, Language $from, Language $to, string $driver, bool $throwOnFailure) => $text === 'Nunca deixe a vela acesa sem vigilância.' && $from->code === 'pt' && $to->code === 'en' && $throwOnFailure)
        ->andReturn('Never leave a burning candle unattended.');

    [$sentOffers] = uploadToAllegro(allegroChannel($this->customer), $this->product->refresh());

    expect($sentOffers)->toHaveCount(1)
        ->and($sentOffers[0]['language'])->toBe('en-US')
        ->and($sentOffers[0]['productSet'][0]['safetyInformation'])->toBe(['type' => 'TEXT', 'description' => 'Never leave a burning candle unattended.']);
});

test('an Allegro upload whose product warnings cannot be translated is not sent and says why (MER-40)', function (?string $detected, Closure $translation) {
    $warnings = 'Nunca deixe a vela acesa sem vigilância.';
    $this->product->update(['gpsr_warnings' => $warnings]);

    DetectLanguageWithJev::shouldRun()->withArgs([$warnings])->andReturn($detected ? Language::where('code', $detected)->firstOrFail() : null);
    Translate::shouldRun()->times($detected ? 1 : 0)->andReturnUsing($translation);

    [$sentOffers, $portfolio] = uploadToAllegro(allegroChannel($this->customer), $this->product->refresh());

    expect($sentOffers)->toBeEmpty()
        ->and($portfolio->platform_product_id)->toBeNull()
        ->and(json_encode($portfolio->errors_response))->toContain('Translation failed');
})->with([
    'the translator fails'               => ['pt', fn () => throw new RuntimeException('Translation failed, please try again')],
    'the text comes back untranslated'   => ['pt', fn (string $text) => $text],
    'the language could not be detected' => [null, fn (string $text) => $text],
]);

test('product warnings already in the language of the offer reach Allegro as they are (MER-40)', function () {
    $this->product->update(['gpsr_warnings' => "Never leave a burning candle\r\n\nunattended."]);

    DetectLanguageWithJev::shouldRun()->once()->andReturn(Language::where('code', 'en')->firstOrFail());

    [$sentOffers] = uploadToAllegro(allegroChannel($this->customer), $this->product->refresh());

    expect($sentOffers[0]['productSet'][0]['safetyInformation']['description'])->toBe('Never leave a burning candle unattended.');
});

test('an Allegro upload of a product without warnings keeps the general safety text and translates nothing (MER-40)', function (?string $warnings) {
    $this->product->update(['gpsr_warnings' => $warnings]);

    DetectLanguageWithJev::shouldNotRun();
    Translate::shouldNotRun();

    [$sentOffers] = uploadToAllegro(allegroChannel($this->customer), $this->product->refresh());

    expect($sentOffers[0]['productSet'][0]['safetyInformation']['description'])->toBe('This product is safe for use.');
})->with([null, 'N/A']);
