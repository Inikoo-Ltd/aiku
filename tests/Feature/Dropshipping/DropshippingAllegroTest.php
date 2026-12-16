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
use App\Actions\Dropshipping\Allegro\User\StoreAllegroUser;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\Portfolio;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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
