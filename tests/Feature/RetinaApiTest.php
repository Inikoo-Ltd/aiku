<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 01 Jul 2026 00:00:00 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Billables\Charge\StoreCharge;
use App\Actions\Api\Retina\Dropshipping\Product\StoreDataFeed;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\ProductCategory\StoreProductCategory;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\ApproveCustomer;
use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\Ordering\Order\StoreOrder;
use App\Enums\Catalogue\Charge\ChargeStateEnum;
use App\Enums\Catalogue\Charge\ChargeTriggerEnum;
use App\Enums\Catalogue\Charge\ChargeTypeEnum;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\Platform;
use App\Models\Dropshipping\Portfolio;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Ordering\Transaction\SyncBasketLinesWithProductStock;
use App\Models\Ordering\Order;
use Illuminate\Support\Facades\DB;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeAll(function () {
    loadDB();
});

beforeEach(
    /**
     * @throws \Throwable
     */
    function () {
        $this->organisation = createOrganisation();
        $this->group        = $this->organisation->group;

        $platform = Platform::where('type', PlatformTypeEnum::MANUAL)->first();

        $dropshippingShop = Shop::where('type', ShopTypeEnum::DROPSHIPPING)->first();
        if (!$dropshippingShop) {
            $storeData = Shop::factory()->definition();
            data_set($storeData, 'type', ShopTypeEnum::DROPSHIPPING);
            $dropshippingShop = StoreShop::make()->action($this->organisation, $storeData);
        }
        $this->dropshippingShop = UpdateShop::make()->action($dropshippingShop, ['state' => ShopStateEnum::OPEN]);

        $this->dropshippingCustomer = createCustomer($this->dropshippingShop);
        list($this->tradeUnit, $this->product) = createProduct($this->dropshippingShop);
        $this->product = UpdateProduct::make()->action($this->product, ['status' => ProductStatusEnum::FOR_SALE]);

        $this->dropshippingChannel = StoreCustomerSalesChannel::make()->action(
            $this->dropshippingCustomer,
            $platform,
            []
        );

        $this->warehouse = createWarehouse();
        $this->fulfilment = createFulfilment($this->organisation);
        $this->fulfilmentShop = UpdateShop::make()->action($this->fulfilment->shop, ['state' => ShopStateEnum::OPEN]);
        list($this->fulfilmentTradeUnit, $this->fulfilmentProduct) = createProduct($this->fulfilmentShop);

        $this->fulfilmentCustomer = createCustomer($this->fulfilmentShop);
        ApproveCustomer::make()->action($this->fulfilmentCustomer, []);
        $this->fulfilmentCustomer->refresh();

        $this->fulfilmentChannel = StoreCustomerSalesChannel::make()->action(
            $this->fulfilmentCustomer,
            $platform,
            []
        );
    }
);

// ---- Profile ----

test('retina api get profile', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $response = getJson(route('retina.api.profile'));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id', 'slug', 'reference', 'name', 'email'],
    ]);
});

test('retina api get profile unauthenticated', function () {
    $response = getJson(route('retina.api.profile'));
    $response->assertUnauthorized();
    expect($response->json('message'))->toContain('Authorization: Bearer');
});

test('retina api dropshipping images rejects non integer id with validation error', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read']);

    getJson(route('retina.api.dropshipping.images.index', ['id' => 'not-a-number', 'type' => 'product']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['id']);
});

// ---- Dropshipping: clients ----

test('retina api dropshipping store client', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $response = postJson(route('retina.api.dropshipping.clients.create'), CustomerClient::factory()->definition());
    $response->assertCreated();
    $response->assertJsonStructure([
        'data' => ['id', 'ulid', 'reference', 'name'],
    ]);
});

test('retina api store client takes the country as a two or three letter iso code', function (string $code) {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $response = postJson(route('retina.api.dropshipping.clients.create'), [
        'contact_name' => 'Jane Test',
        'address'      => [
            'address_line_1' => '1 Test Street',
            'locality'       => 'Sheffield',
            'postal_code'    => 'S9 1XT',
            'country_code'   => $code,
            'city'           => 'not one of our fields',
        ],
    ]);

    $response->assertCreated();
    expect($response->json('data.address.country_code'))->toBe('GB')
        ->and($response->json('data.address.country_id'))->toBe(DB::table('countries')->where('code', 'GB')->value('id'));
})->with(['GB', 'gb', 'GBR']);

test('retina api store client explains an unknown or missing country', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    postJson(route('retina.api.dropshipping.clients.create'), [
        'address' => ['address_line_1' => '1 Test Street', 'country_code' => 'XX'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['address.country_code' => 'Unknown country code "XX"']);

    postJson(route('retina.api.dropshipping.clients.create'), [
        'address' => ['address_line_1' => '1 Test Street'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['address.country_code' => 'The country is required']);

    postJson(route('retina.api.dropshipping.clients.create'), ['contact_name' => 'No Address'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['address' => 'delivery address is required']);
});

test('retina api store client still takes country_id', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    postJson(route('retina.api.dropshipping.clients.create'), [
        'address' => ['address_line_1' => '1 Test Street', 'country_id' => DB::table('countries')->where('code', 'ES')->value('id')],
    ])->assertCreated()
        ->assertJsonPath('data.address.country_code', 'ES');
});

test('retina api read only token can read but not write', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read']);

    getJson(route('retina.api.dropshipping.clients.index'))->assertOk();

    postJson(route('retina.api.dropshipping.clients.create'), CustomerClient::factory()->definition())
        ->assertForbidden()
        ->assertJsonFragment(['message' => 'This API token is read only.']);
});

test('retina api legacy token without split abilities is full access after backfill', function () {
    $token = $this->dropshippingChannel->createToken('legacy', ['retina']);
    DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->update(['abilities' => '["retina"]']);

    (require database_path('migrations/2026_08_23_200000_backfill_retina_api_token_abilities.php'))->up();

    expect(json_decode(DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->value('abilities')))
        ->toBe(['retina', 'retina:read', 'retina:write']);
});

test('retina api store token honours read_only flag', function () {
    $plain = \App\Actions\Retina\Dropshipping\ApiToken\StoreCustomerToken::make()->handle($this->dropshippingChannel, true);
    $id = explode('|', $plain)[0];

    expect(json_decode(DB::table('personal_access_tokens')->where('id', $id)->value('abilities')))->toBe(['retina', 'retina:read'])
        ->and(DB::table('personal_access_tokens')->where('id', $id)->value('name'))->toContain('(read only)');
});

test('retina api dropshipping clients flow', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action(
        $this->dropshippingChannel,
        CustomerClient::factory()->definition()
    );

    $response = getJson(route('retina.api.dropshipping.clients.index'));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [['id', 'ulid', 'reference', 'name', 'email']],
    ]);

    $response = getJson(route('retina.api.dropshipping.clients.show', $client));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id', 'ulid', 'reference', 'name'],
    ]);

    $response = patchJson(route('retina.api.dropshipping.clients.update', $client), [
        'contact_name' => 'Updated Contact',
    ]);
    $response->assertOk();
    expect($response->json('data.contact_name'))->toBe('Updated Contact');

    $response = deleteJson(route('retina.api.dropshipping.clients.delete', $client));
    $response->assertOk();
    expect($client->refresh()->status)->toBeFalse();
});

// ---- Dropshipping: orders ----

test('retina api dropshipping orders flow', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action(
        $this->dropshippingChannel,
        CustomerClient::factory()->definition()
    );

    $response = postJson(route('retina.api.dropshipping.order.store', $client));
    $response->assertOk();
    $response->assertJsonPath('data.customer_client.id', $client->id);
    $response->assertJsonPath('data.customer_client.email', $client->email);
    $orderId = $response->json('data.id');
    $order   = Order::find($orderId);

    $response = getJson(route('retina.api.dropshipping.order.index'));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [['id', 'reference', 'state']],
    ]);

    $response = getJson(route('retina.api.dropshipping.order.show', $order));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id', 'reference', 'state', 'customer'],
    ]);

    $response = patchJson(route('retina.api.dropshipping.order.update', $order), [
        'public_notes' => 'Please ship fast',
    ]);
    $response->assertOk();

    $premiumCharge = StoreCharge::make()->action($this->dropshippingShop, [
        'code'        => 'PREMIUM-API',
        'name'        => 'Premium dispatch',
        'type'        => ChargeTypeEnum::PREMIUM,
        'trigger'     => ChargeTriggerEnum::SELECTED_BY_CUSTOMER,
        'description' => 'Same day dispatch',
        'state'       => ChargeStateEnum::ACTIVE,
        'settings'    => ['amount' => 5],
    ]);

    $response = patchJson(route('retina.api.dropshipping.order.update', $order), [
        'is_premium_dispatch' => true,
        'shipping_notes'      => 'Leave with neighbour',
    ]);
    $response->assertOk();
    $response->assertJsonPath('data.is_premium_dispatch', true);
    $response->assertJsonPath('data.shipping_notes', 'Leave with neighbour');
    $response->assertJsonPath('data.public_notes', 'Please ship fast');
    expect($order->transactions()->where('model_type', 'Charge')->where('model_id', $premiumCharge->id)->exists())->toBeTrue();
    $response->assertJsonPath('data.has_insurance', false);

    StoreTransaction::run($order, $premiumCharge->historicAsset, ['quantity_ordered' => 1, 'gross_amount' => 5, 'net_amount' => 5], false);
    patchJson(route('retina.api.dropshipping.order.update', $order), [
        'is_premium_dispatch' => true,
    ])->assertOk();
    expect($order->transactions()->where('model_type', 'Charge')->where('model_id', $premiumCharge->id)->count())->toBe(1);

    StoreTransaction::run($order, $premiumCharge->historicAsset, ['quantity_ordered' => 1, 'gross_amount' => 5, 'net_amount' => 5], false);

    $response = patchJson(route('retina.api.dropshipping.order.update', $order), [
        'is_premium_dispatch' => false,
    ]);
    $response->assertOk();
    $response->assertJsonPath('data.is_premium_dispatch', false);
    expect($order->transactions()->where('model_type', 'Charge')->where('model_id', $premiumCharge->id)->exists())->toBeFalse();

    $this->dropshippingShop->charges()->where('type', ChargeTypeEnum::INSURANCE)->update(['state' => ChargeStateEnum::DISCONTINUED]);
    patchJson(route('retina.api.dropshipping.order.update', $order), [
        'has_insurance' => true,
    ])->assertStatus(422);
    expect($order->refresh()->has_insurance)->not->toBeTrue();

    $this->dropshippingShop->charges()->where('type', ChargeTypeEnum::GIFT_MESSAGE)->update(['state' => ChargeStateEnum::DISCONTINUED]);
    patchJson(route('retina.api.dropshipping.order.update', $order), [
        'gift_message' => 'Happy birthday',
    ])->assertStatus(422);
    expect($order->refresh()->gift_message)->toBeNull();

    $response = deleteJson(route('retina.api.dropshipping.order.delete', $order));
    $response->assertOk();
});

test('retina api order show lists the tracking of every shipment', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read']);

    $client = StoreCustomerClient::make()->action(
        $this->dropshippingChannel,
        CustomerClient::factory()->definition()
    );
    $order = StoreOrder::make()->action($client, []);

    $order->update([
        'shipping_data' => [
            ['delivery_note_reference' => 'DN-A', 'shipping_id' => 1, 'shipper_label' => 'Royal Mail', 'tracking_number' => 'TRACK-A', 'trackings' => ['TRACK-A'], 'tracking_urls' => ['https://track.test/A']],
            ['delivery_note_reference' => 'DN-B', 'shipping_id' => 2, 'shipper_label' => 'DPD', 'tracking_number' => 'TRACK-B', 'trackings' => ['TRACK-B'], 'tracking_urls' => ['https://track.test/B']],
        ],
    ]);

    getJson(route('retina.api.dropshipping.order.show', $order))
        ->assertOk()
        ->assertJsonPath('data.shipping_data.trackings', ['TRACK-A'])
        ->assertJsonCount(2, 'data.shipments')
        ->assertJsonPath('data.shipments.1.shipper_label', 'DPD')
        ->assertJsonPath('data.shipments.1.tracking_urls', ['https://track.test/B']);

    $order->update(['shipping_data' => ['is_collection' => true]]);

    getJson(route('retina.api.dropshipping.order.show', $order))
        ->assertOk()
        ->assertJsonCount(0, 'data.shipments');
});

test('retina api dropshipping order submit', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action(
        $this->dropshippingChannel,
        CustomerClient::factory()->definition()
    );

    $order = StoreOrder::make()->action($client, [
        'platform_id'               => $this->dropshippingChannel->platform_id,
        'customer_sales_channel_id' => $this->dropshippingChannel->id,
    ]);

    $portfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action(
        $this->dropshippingChannel,
        $this->product,
        []
    );

    postJson(route('retina.api.dropshipping.order.transaction.store', [$order, $portfolio]), [
        'quantity_ordered' => 2,
    ])->assertCreated();

    DB::table('customers')->where('id', $this->dropshippingCustomer->id)->update(['balance' => 1000]);

    $response = patchJson(route('retina.api.dropshipping.order.submit', $order));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id', 'state'],
    ]);

    /** The endpoint charged the order and returned "submitted successfully" without ever calling
     * SubmitOrder once (commit b32903604a, 2 to 4 Sep 2026, HELP-3064). A 200 is not enough,
     * assert the order actually left the basket. */
    $order->refresh();
    expect($order->submitted_at)->not->toBeNull()
        ->and($order->state)->not->toBe(OrderStateEnum::CREATING)
        ->and($order->pay_status)->not->toBeNull()
        ->and($response->json('data.pay_status'))->toBe($order->pay_status->value);
});

test('retina api dispatch test order is staging only, own orders only, and refuses unpaid orders', function () {
    createAdminGuest($this->group);
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action($this->dropshippingChannel, CustomerClient::factory()->definition());
    $order  = StoreOrder::make()->action($client, [
        'platform_id'               => $this->dropshippingChannel->platform_id,
        'customer_sales_channel_id' => $this->dropshippingChannel->id,
    ]);
    $order->update(['pay_status' => OrderPayStatusEnum::UNPAID]);

    patchJson(route('retina.api.dropshipping.order.dispatch_test', $order))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The order is not paid');

    $order->update(['pay_status' => OrderPayStatusEnum::PAID]);
    app()->detectEnvironment(fn () => 'production');
    try {
        patchJson(route('retina.api.dropshipping.order.dispatch_test', $order))->assertNotFound();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    DB::table('orders')->where('id', $order->id)->update(['customer_id' => $this->fulfilmentCustomer->id]);
    patchJson(route('retina.api.dropshipping.order.dispatch_test', $order))->assertNotFound();
    expect($order->refresh()->state)->toBe(OrderStateEnum::CREATING);
});

// ---- Dropshipping: products & portfolios ----

test('retina api dropshipping index products', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $response = getJson(route('retina.api.dropshipping.products.index'));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [['id', 'slug', 'code', 'name', 'price']],
    ]);
});

test('retina api products search by name keeps the catalogue filters', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $this->product->updateQuietly(['name' => 'Zephyrine Searchable Soap']);

    $searchIds = fn (string $search) => collect(getJson(route('retina.api.dropshipping.products.index', ['search' => $search]))->assertOk()->json('data'))->pluck('id');

    expect($searchIds($this->product->code))->toContain($this->product->id)
        ->and($searchIds('Zephyrine'))->toContain($this->product->id);

    $portfolioId = postJson(route('retina.api.dropshipping.products.my_product.store', $this->product))
        ->assertCreated()
        ->json('data.id');

    expect($searchIds($this->product->code))->not->toContain($this->product->id)
        ->and($searchIds('Zephyrine'))->not->toContain($this->product->id);

    deleteJson(route('retina.api.dropshipping.products.my_product.delete', $portfolioId))->assertOk();
});

test('retina api products search by family, sub department or department keeps the catalogue filters', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $department    = $this->product->department;
    $subDepartment = StoreProductCategory::make()->action($department, array_merge(ProductCategory::factory()->definition(), [
        'type' => ProductCategoryTypeEnum::SUB_DEPARTMENT->value,
    ]));
    $originalSubDepartmentId = $this->product->sub_department_id;
    $this->product->updateQuietly(['sub_department_id' => $subDepartment->id]);

    $categories = [
        'department'     => $department,
        'sub_department' => $subDepartment,
        'family'         => $this->product->family,
    ];
    foreach ($categories as $type => $category) {
        $category->updateQuietly(['code' => "zq-$type", 'name' => "Ready Quillon$type Flowers"]);
    }

    $searchIds = fn (string $type, string $search) => collect(getJson(route('retina.api.dropshipping.products.index', ['type' => $type, 'search' => $search]))->assertOk()->json('data'))->pluck('id');

    foreach (array_keys($categories) as $type) {
        foreach (array_keys($categories) as $searchedCategory) {
            expect($searchIds($type, "Quillon$searchedCategory flowers")->contains($this->product->id))->toBe($type === $searchedCategory)
                ->and($searchIds($type, "zq-$searchedCategory")->contains($this->product->id))->toBe($type === $searchedCategory);
        }
    }

    $this->product->updateQuietly(['is_for_sale' => false]);
    foreach (array_keys($categories) as $type) {
        expect($searchIds($type, "Quillon$type flowers"))->toBeEmpty()
            ->and($searchIds($type, "zq-$type"))->toBeEmpty();
    }

    $this->product->updateQuietly(['is_for_sale' => true, 'sub_department_id' => $originalSubDepartmentId]);
});

test('retina api a product removed from the channel is found and added again', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $portfolioId = postJson(route('retina.api.dropshipping.products.my_product.store', $this->product))
        ->assertCreated()
        ->json('data.id');
    Portfolio::find($portfolioId)->update(['status' => false]);

    expect(collect(getJson(route('retina.api.dropshipping.products.index', ['search' => $this->product->code]))->assertOk()->json('data'))->pluck('id'))
        ->toContain($this->product->id);

    expect(postJson(route('retina.api.dropshipping.products.my_product.store', $this->product))->assertSuccessful()->json('data.id'))->toBe($portfolioId)
        ->and(Portfolio::find($portfolioId)->status)->toBeTrue();

    deleteJson(route('retina.api.dropshipping.products.my_product.delete', $portfolioId))->assertOk();
});

test('retina api dropshipping portfolio flow', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $response = postJson(route('retina.api.dropshipping.products.my_product.store', $this->product));
    $response->assertCreated();
    $portfolioId = $response->json('data.id');
    expect($response->json('data.item_id'))->toBe($this->product->id);

    $response = getJson(route('retina.api.dropshipping.products.my_product.index'));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [['id', 'name']],
    ]);
    expect(collect($response->json('data'))->firstWhere('id', $portfolioId)['item_id'])->toBe($this->product->id);

    $response = getJson(route('retina.api.dropshipping.products.my_product.show', $portfolioId));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id', 'name'],
    ]);
    expect($response->json('data.item_id'))->toBe($this->product->id);

    $response = patchJson(route('retina.api.dropshipping.products.my_product.update', $portfolioId), [
        'customer_product_name' => 'My Custom Product',
    ]);
    $response->assertOk();
    expect($response->json('data.customer_product_name'))->toBe('My Custom Product');

    $response = deleteJson(route('retina.api.dropshipping.products.my_product.delete', $portfolioId));
    $response->assertOk();
});

test('retina api dropshipping feeds expose product ingredients', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $this->product->updateQuietly(['marketing_ingredients' => 'Aqua, Glycerin, Parfum']);

    $response = getJson(route('retina.api.dropshipping.products.index'));
    $response->assertOk();
    $product = collect($response->json('data'))->firstWhere('id', $this->product->id);
    expect($product['ingredients'])->toBe('Aqua, Glycerin, Parfum');

    $portfolioId = postJson(route('retina.api.dropshipping.products.my_product.store', $this->product))
        ->assertCreated()
        ->json('data.id');

    $response = getJson(route('retina.api.dropshipping.products.my_product.index'));
    $response->assertOk();
    expect(collect($response->json('data'))->firstWhere('id', $portfolioId)['ingredients'])->toBe('Aqua, Glycerin, Parfum');

    $response = getJson(route('retina.api.dropshipping.products.my_product.show', $portfolioId));
    $response->assertOk();
    expect($response->json('data.ingredients'))->toBe('Aqua, Glycerin, Parfum');
});

test('retina api my products lists each product with its department, sub department and family', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $portfolioId = postJson(route('retina.api.dropshipping.products.my_product.store', $this->product))
        ->assertCreated()
        ->json('data.id');

    $row = collect(getJson(route('retina.api.dropshipping.products.my_product.index'))->assertOk()->json('data'))->firstWhere('id', $portfolioId);
    $product = $this->product->fresh(['department', 'subDepartment', 'family']);

    expect($row['department_name'])->toBe($product->department?->name)
        ->and($row['department_slug'])->toBe($product->department?->slug)
        ->and($row['sub_department_name'])->toBe($product->subDepartment?->name)
        ->and($row['family_name'])->toBe($product->family?->name)
        ->and($row['family_slug'])->toBe($product->family?->slug)
        ->and($product->family)->not->toBeNull()
        ->and($row)->toHaveKeys(['description', 'description_extra', 'customer_product_name', 'customer_description'])
        ->and($row['description'])->toBe($product->description)
        ->and($row['description_extra'])->toBe($product->description_extra);

    $shown = getJson(route('retina.api.dropshipping.products.my_product.show', $portfolioId))->assertOk()->json('data');
    foreach (['description', 'description_extra', 'department_slug', 'department_name', 'sub_department_slug', 'sub_department_name', 'family_slug', 'family_name'] as $field) {
        expect($shown[$field])->toBe($row[$field]);
    }

    deleteJson(route('retina.api.dropshipping.products.my_product.delete', $portfolioId))->assertOk();
});

test('retina api my products shows the customer own exclusive product as for sale to them', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $portfolioId = postJson(route('retina.api.dropshipping.products.my_product.store', $this->product))
        ->assertCreated()
        ->json('data.id');

    $original = $this->product->only(['exclusive_for_customer_id', 'is_for_sale', 'status', 'state', 'available_quantity']);
    $this->product->updateQuietly([
        'exclusive_for_customer_id' => $this->dropshippingCustomer->id,
        'is_for_sale'               => false,
        'status'                    => ProductStatusEnum::NOT_FOR_SALE,
        'state'                     => ProductStateEnum::ACTIVE,
        'available_quantity'        => 5,
    ]);

    $row = collect(getJson(route('retina.api.dropshipping.products.my_product.index'))->assertOk()->json('data'))->firstWhere('id', $portfolioId);
    expect($row['is_for_sale'])->toBeTrue()
        ->and($row['is_exclusive'])->toBeTrue()
        ->and($row['product_status'])->toBe(ProductStatusEnum::FOR_SALE->value);

    expect(collect(getJson(route('retina.api.dropshipping.products.my_product.index', ['is_for_sale' => 'true']))->json('data'))->pluck('id'))->toContain($portfolioId)
        ->and(collect(getJson(route('retina.api.dropshipping.products.my_product.index', ['is_for_sale' => 'false']))->json('data'))->pluck('id'))->not->toContain($portfolioId);

    $this->product->updateQuietly(['exclusive_for_customer_id' => null]);

    $row = collect(getJson(route('retina.api.dropshipping.products.my_product.index'))->json('data'))->firstWhere('id', $portfolioId);
    expect($row['is_for_sale'])->toBeFalse()
        ->and($row['is_exclusive'])->toBeFalse()
        ->and($row['product_status'])->toBe(ProductStatusEnum::NOT_FOR_SALE->value);

    $this->product->updateQuietly($original);
});

// ---- Dropshipping: order transactions ----

test('retina api dropshipping order transactions flow', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action(
        $this->dropshippingChannel,
        CustomerClient::factory()->definition()
    );

    $order = StoreOrder::make()->action($client, [
        'platform_id'               => $this->dropshippingChannel->platform_id,
        'customer_sales_channel_id' => $this->dropshippingChannel->id,
    ]);

    $portfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action(
        $this->dropshippingChannel,
        $this->product,
        []
    );

    $response = postJson(route('retina.api.dropshipping.order.transaction.store', [$order, $portfolio]), [
        'quantity_ordered' => 2,
    ]);
    $response->assertCreated();
    $transactionId = $response->json('data.id');

    $response = getJson(route('retina.api.dropshipping.order.transaction.index', $order));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [['id', 'quantity_ordered']],
    ]);

    DB::table('products')->where('id', $this->product->id)->update(['available_quantity' => 10]);
    $response = patchJson(route('retina.api.dropshipping.transaction.update', $transactionId), [
        'quantity_ordered' => 3,
    ]);
    $response->assertOk();
    expect($response->json('data.quantity_ordered'))->toBe(3);

    DB::table('products')->where('id', $this->product->id)->update(['available_quantity' => 0]);
    patchJson(route('retina.api.dropshipping.transaction.update', $transactionId), [
        'quantity_ordered' => 4,
    ])->assertUnprocessable();

    $response = deleteJson(route('retina.api.dropshipping.transaction.delete', $transactionId));
    $response->assertOk();
});

test('retina api dropshipping data feed csv', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    $response = getJson(route('retina.api.dropshipping.data_feed.csv'));
    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});

test('retina api data feed csv escapes quotes in descriptions', function () {
    Storage::fake('data-feeds');
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    UpdateProduct::make()->action($this->product, [
        'description' => 'Bochník <span style=\\"font-family: Comfortaa, sans-serif;\\">mýdla</span> se "závěsem"',
    ]);
    \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action(
        $this->dropshippingChannel,
        $this->product,
        []
    );

    $response = getJson(route('retina.api.dropshipping.data_feed.csv'));
    $response->assertOk();

    $lines = array_filter(explode("\n", trim($response->getContent())));
    $columnCounts = array_map(fn (string $line) => count(str_getcsv($line, ',', '"', '')), $lines);
    expect(array_unique($columnCounts))->toHaveCount(1);
});

test('retina api data feeds are served from the stored build and rebuilt in the background', function (string $routeName, string $extension) {
    Storage::fake('data-feeds');
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);
    StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);
    $path = Storage::disk('data-feeds')->path("customer_sales_channel/{$this->dropshippingChannel->id}.$extension");
    $read = fn () => $extension === 'csv' ? getJson(route($routeName))->getContent() : getJson(route($routeName))->streamedContent();

    $original = $read();
    expect($original)->toBe(file_get_contents($path));

    $this->product->updateQuietly(['name' => 'Renamed for the data feed test']);
    expect($read())->toBe($original);

    Queue::fake();
    touch($path, time() - 120);
    expect($read())->toBe($original);
    StoreDataFeed::assertPushed(1);

    StoreDataFeed::run($this->dropshippingChannel, $extension);
    expect($read())->toContain('Renamed for the data feed test');

    $this->product->updateQuietly(['name' => 'Renamed again for the data feed test']);
    touch($path, time() - 1000);
    expect($read())->toContain('Renamed again for the data feed test');
})->with([
    'csv'  => ['retina.api.dropshipping.data_feed.csv', 'csv'],
    'json' => ['retina.api.dropshipping.data_feed.json', 'json'],
]);

test('shop data feed is built through a temporary file outside the shared storage', function () {
    Storage::fake('data-feeds');
    $shop = $this->product->shop;

    \App\Actions\Retina\Dropshipping\Product\SaveDataFeeds::run($shop);

    expect(config('excel.temporary_files.local_path'))->not->toStartWith(storage_path())
        ->and(Storage::disk('data-feeds')->get(\App\Actions\Retina\Dropshipping\Product\SaveDataFeeds::path($shop)))->toContain($this->product->code);
});

// ---- Fulfilment: clients ----

test('retina api fulfilment clients flow', function () {
    Sanctum::actingAs($this->fulfilmentChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action(
        $this->fulfilmentChannel,
        CustomerClient::factory()->definition()
    );

    $response = getJson(route('retina.api.fulfilment.clients.index'));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [['id', 'ulid', 'reference', 'name']],
    ]);

    $response = getJson(route('retina.api.fulfilment.clients.show', $client));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id', 'ulid', 'reference', 'name'],
    ]);

    $response = patchJson(route('retina.api.fulfilment.clients.update', $client), [
        'contact_name' => 'Updated Fulfilment Contact',
    ]);
    $response->assertOk();
    expect($response->json('data.contact_name'))->toBe('Updated Fulfilment Contact');

    $response = deleteJson(route('retina.api.fulfilment.clients.delete', $client));
    $response->assertOk();
    expect($client->refresh()->status)->toBeFalse();
});

test('retina api fulfilment store client', function () {
    Sanctum::actingAs($this->fulfilmentChannel, ['retina', 'retina:read', 'retina:write']);

    $response = postJson(route('retina.api.fulfilment.clients.create'), CustomerClient::factory()->definition());
    $response->assertCreated();
    $response->assertJsonStructure([
        'data' => ['id', 'ulid', 'reference', 'name'],
    ]);
});

// ---- Fulfilment: orders ----

test('retina api fulfilment orders flow', function () {
    Sanctum::actingAs($this->fulfilmentChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action(
        $this->fulfilmentChannel,
        CustomerClient::factory()->definition()
    );

    $response = postJson(route('retina.api.fulfilment.order.store', $client));
    $response->assertCreated();
    $palletReturnId = $response->json('data.id');
    $palletReturn    = \App\Models\Fulfilment\PalletReturn::find($palletReturnId);

    expect($palletReturn->is_collection)->toBeFalse()
        ->and($palletReturn->deliveryAddress->postal_code)->toBe($client->address->postal_code);

    $response = getJson(route('retina.api.fulfilment.order.index'));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [['id', 'reference', 'state']],
    ]);

    $response = getJson(route('retina.api.fulfilment.order.show', $palletReturn));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id', 'reference', 'state'],
    ]);

    $response = patchJson(route('retina.api.fulfilment.order.update', $palletReturn), [
        'customer_notes' => 'Handle with care',
    ]);
    $response->assertOk();

    $response = patchJson(route('retina.api.fulfilment.order.submit', $palletReturn));
    $response->assertUnprocessable();
    $response->assertJsonPath('message', 'Please attach at least one transaction to the order.');

    $response = postJson(route('retina.api.fulfilment.order.cancel', $palletReturn));
    $response->assertUnprocessable();
    $response->assertJsonPath('message', 'This Order is already in the "in_process" state and cannot be updated.');
});

test('retina api fulfilment order line is capped by the stock free on the pallet', function () {
    Sanctum::actingAs($this->fulfilmentChannel, ['retina', 'retina:read', 'retina:write']);

    $storedItem = \App\Actions\Fulfilment\StoredItem\StoreStoredItem::make()->action(
        $this->fulfilmentCustomer->fulfilmentCustomer,
        ['reference' => 'api-no-stock-item']
    );
    $storedItem->update(['state' => \App\Enums\Fulfilment\StoredItem\StoredItemStateEnum::ACTIVE]);

    postJson(route('retina.api.fulfilment.portfolios.store'))->assertSuccessful();
    $portfolio = $this->fulfilmentChannel->portfolios()->where('item_id', $storedItem->id)->firstOrFail();

    $client = StoreCustomerClient::make()->action(
        $this->fulfilmentChannel,
        CustomerClient::factory()->definition()
    );
    $palletReturnId = postJson(route('retina.api.fulfilment.order.store', $client))->assertCreated()->json('data.id');

    $response = postJson(route('retina.api.fulfilment.order.transaction.store', [$palletReturnId, $portfolio->id]), [
        'quantity_ordered' => 1,
    ]);

    $response->assertUnprocessable();
    expect($response->json('errors.quantity_ordered.0'))->toBe('Only 0 available, the rest is already reserved by other open orders.');

    $response = postJson(route('retina.api.fulfilment.order.transaction.store', [$palletReturnId, $portfolio->id]), [
        'quantity_ordered' => 0,
    ]);

    $response->assertUnprocessable();
    expect($response->json('errors.message.0'))->toBe('api-no-stock-item is out of stock.');
});

test('retina api fulfilment order line is capped by the free stock of the sko across its pallets', function () {
    Sanctum::actingAs($this->fulfilmentChannel, ['retina', 'retina:read', 'retina:write']);

    $fulfilmentCustomer = $this->fulfilmentCustomer->fulfilmentCustomer;
    $storedItem         = \App\Actions\Fulfilment\StoredItem\StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'api-two-pallets-item']);
    $storedItem->update(['state' => \App\Enums\Fulfilment\StoredItem\StoredItemStateEnum::ACTIVE]);

    $storePallet = function (int $quantity) use ($fulfilmentCustomer, $storedItem): \App\Models\Fulfilment\PalletStoredItem {
        $pallet = \App\Actions\Fulfilment\Pallet\StorePallet::make()->action(
            $fulfilmentCustomer,
            array_merge(['warehouse_id' => $this->warehouse->id], \App\Models\Fulfilment\Pallet::factory()->definition())
        );
        $pallet->update(['state' => \App\Enums\Fulfilment\Pallet\PalletStateEnum::STORING, 'status' => \App\Enums\Fulfilment\Pallet\PalletStatusEnum::STORING]);
        \App\Actions\Fulfilment\StoredItem\SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => [$storedItem->id => ['quantity' => $quantity]]]);

        return \App\Models\Fulfilment\PalletStoredItem::where('pallet_id', $pallet->id)->where('stored_item_id', $storedItem->id)->firstOrFail();
    };

    $reservedPallet = $storePallet(6);
    $freePallet     = $storePallet(33);

    $otherReturn = \App\Actions\Fulfilment\PalletReturn\StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    \App\Actions\Fulfilment\StoredItem\AttachStoredItemToReturn::make()->action($otherReturn, $reservedPallet, ['quantity_ordered' => 6]);

    postJson(route('retina.api.fulfilment.portfolios.store'))->assertSuccessful();
    $portfolio = $this->fulfilmentChannel->portfolios()->where('item_id', $storedItem->id)->firstOrFail();

    $client         = StoreCustomerClient::make()->action($this->fulfilmentChannel, CustomerClient::factory()->definition());
    $palletReturnId = postJson(route('retina.api.fulfilment.order.store', $client))->assertCreated()->json('data.id');
    $orderLine      = fn (int $quantity) => postJson(route('retina.api.fulfilment.order.transaction.store', [$palletReturnId, $portfolio->id]), ['quantity_ordered' => $quantity]);
    $orderedByPallet = fn (): array => \App\Models\Fulfilment\PalletReturnItem::where('pallet_return_id', $palletReturnId)
        ->orderBy('pallet_stored_item_id')
        ->pluck('quantity_ordered', 'pallet_stored_item_id')
        ->map(fn ($quantity) => (int) $quantity)
        ->all();

    $orderLine(5)->assertSuccessful();
    expect($orderedByPallet())->toBe([$freePallet->id => 5]);

    $response = $orderLine(34);
    $response->assertUnprocessable();
    expect($response->json('errors.quantity_ordered.0'))->toBe('Only 33 available, the rest is already reserved by other open orders.');

    $otherReturn->items()->delete();

    $orderLine(39)->assertSuccessful();
    expect($orderedByPallet())->toBe([$reservedPallet->id => 6, $freePallet->id => 33]);

    $response = $orderLine(40);
    $response->assertUnprocessable();
    expect($response->json('errors.quantity_ordered.0'))->toBe('Only 39 available, the rest is already reserved by other open orders.');

    $orderLine(5)->assertSuccessful();
    expect($orderedByPallet())->toBe([$reservedPallet->id => 5]);

    $otherReturn->delete();
});

test('retina api fulfilment order takes the customer documents and courier', function () {
    Sanctum::actingAs($this->fulfilmentChannel, ['retina', 'retina:read', 'retina:write']);

    $client = StoreCustomerClient::make()->action(
        $this->fulfilmentChannel,
        CustomerClient::factory()->definition()
    );
    $palletReturnId = postJson(route('retina.api.fulfilment.order.store', $client))->assertCreated()->json('data.id');

    $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% ".uniqid()."\n%%EOF");

    $response = postJson(route('retina.api.fulfilment.order.attachment.store', $palletReturnId), [
        'scope' => 'Shipping label',
        'file'  => UploadedFile::fake()->create('label.png', 10, 'image/png'),
    ]);
    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['file']);

    postJson(route('retina.api.fulfilment.order.attachment.store', $palletReturnId), [
        'scope' => 'Shipping label',
        'file'  => $pdf('first-label.pdf'),
    ])->assertSuccessful();

    $response = postJson(route('retina.api.fulfilment.order.attachment.store', $palletReturnId), [
        'scope' => 'Shipping label',
        'file'  => $pdf('label.pdf'),
    ]);
    $response->assertSuccessful();
    $response->assertJsonPath('data.scope', 'Shipping label');
    $response->assertJsonPath('data.file_name', 'label.pdf');

    $invoiceId = postJson(route('retina.api.fulfilment.order.attachment.store', $palletReturnId), [
        'scope' => 'Invoice',
        'file'  => $pdf('invoice.pdf'),
    ])->assertSuccessful()->json('data.id');

    postJson(route('retina.api.fulfilment.order.attachment.store', $palletReturnId), [
        'scope' => 'Receipt',
        'file'  => $pdf('receipt.pdf'),
    ])->assertUnprocessable()->assertJsonValidationErrors(['scope']);

    $response = getJson(route('retina.api.fulfilment.order.attachment.index', $palletReturnId));
    $response->assertOk();
    expect(collect($response->json('data'))->pluck('file_name', 'scope')->all())->toBe([
        'Shipping label' => 'label.pdf',
        'Invoice'        => 'invoice.pdf',
    ]);

    deleteJson(route('retina.api.fulfilment.order.attachment.delete', [$palletReturnId, $invoiceId]))->assertOk();
    deleteJson(route('retina.api.fulfilment.order.attachment.delete', [$palletReturnId, $invoiceId]))->assertNotFound();
    expect(getJson(route('retina.api.fulfilment.order.attachment.index', $palletReturnId))->json('data'))->toHaveCount(1);

    patchJson(route('retina.api.fulfilment.order.update', $palletReturnId), [
        'customer_courier' => 'ups',
    ])->assertUnprocessable()->assertJsonValidationErrors(['customer_courier']);

    patchJson(route('retina.api.fulfilment.order.update', $palletReturnId), [
        'customer_courier' => 'dpd',
    ])->assertOk();

    getJson(route('retina.api.fulfilment.order.show', $palletReturnId))
        ->assertOk()
        ->assertJsonPath('data.customer_courier', 'dpd');

    foreach (['gls', 'slovak_post'] as $courier) {
        patchJson(route('retina.api.fulfilment.order.update', $palletReturnId), [
            'customer_courier' => $courier,
        ])->assertOk()->assertJsonPath('data.customer_courier', $courier);
    }
});

// ---- Fulfilment: portfolios ----

test('retina api fulfilment portfolio flow', function () {
    Sanctum::actingAs($this->fulfilmentChannel, ['retina', 'retina:read', 'retina:write']);

    $storedItem = \App\Actions\Fulfilment\StoredItem\StoreStoredItem::make()->action(
        $this->fulfilmentCustomer->fulfilmentCustomer,
        ['reference' => 'api-portfolio-item']
    );
    $storedItem->update(['state' => \App\Enums\Fulfilment\StoredItem\StoredItemStateEnum::ACTIVE]);

    $response = postJson(route('retina.api.fulfilment.portfolios.store'));
    $response->assertSuccessful();

    $portfolio = $this->fulfilmentChannel->portfolios()->where('item_id', $storedItem->id)->first();
    expect($portfolio)->not->toBeNull();
    $portfolioId = $portfolio->id;

    $response = getJson(route('retina.api.fulfilment.portfolios.index'));
    $response->assertOk();

    $response = getJson(route('retina.api.fulfilment.portfolios.show', $portfolioId));
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['id'],
    ]);

    $response = patchJson(route('retina.api.fulfilment.portfolios.update', $portfolioId), [
        'customer_product_name' => 'My Fulfilment Product',
    ]);
    $response->assertOk();
    expect($response->json('data.customer_product_name'))->toBe('My Fulfilment Product');

    $response = deleteJson(route('retina.api.fulfilment.portfolios.delete', $portfolioId));
    $response->assertOk();
});
test('retina api real bearer token authenticates', function () {
    $plain = \App\Actions\Retina\Dropshipping\ApiToken\StoreCustomerToken::make()->handle($this->dropshippingChannel);

    getJson(route('retina.api.profile'), ['Authorization' => 'Bearer '.$plain])->assertOk();
});

test('retina api requests are logged with credentials redacted', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    postJson(route('retina.api.dropshipping.clients.create'), [
        'first_name' => 'Api',
        'last_name'  => 'Logged',
        'email'      => 'api-logged@example.com',
        'phone'      => '+44 7700 900123',
        'address'    => ['address_line_1' => '12 Greenwix Parc', 'postal_code' => 'PL30 3AF'],
        'password'   => 'super-secret',
    ]);

    $logged = \App\Models\CRM\RetinaApiRequest::where('customer_id', $this->dropshippingCustomer->id)
        ->orderByDesc('id')->first();

    expect($logged)->not->toBeNull()
        ->and($logged->method)->toBe('POST')
        ->and($logged->customer_sales_channel_id)->toBe($this->dropshippingChannel->id)
        ->and($logged->duration_ms)->not->toBeNull()
        ->and($logged->payload['password'])->toBe('***')
        ->and($logged->payload['first_name'])->toBe('A***')
        ->and($logged->payload['email'])->toBe('a***@e***')
        ->and($logged->payload['phone'])->toBe('+***')
        ->and($logged->payload['address']['address_line_1'])->toBe('1***')
        ->and($logged->payload['address']['postal_code'])->toBe('P***');
});

test('retina api logs query string arguments', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    getJson(route('retina.api.dropshipping.images.index', ['id' => 999999999, 'type' => 'product', 'token' => 'leaked']));

    $logged = \App\Models\CRM\RetinaApiRequest::where('customer_id', $this->dropshippingCustomer->id)
        ->orderByDesc('id')->first();

    expect($logged->route_parameters['id'])->toBe('999999999')
        ->and($logged->route_parameters['type'])->toBe('product')
        ->and($logged->route_parameters['token'])->toBe('***')
        ->and($logged->message)->toBe('Product not found');
});

test('retina api refuses to create an order for another customers client', function () {
    $otherClient = StoreCustomerClient::make()->action(
        $this->fulfilmentChannel,
        CustomerClient::factory()->definition()
    );

    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    postJson(route('retina.api.dropshipping.order.store', $otherClient->id))->assertNotFound();

    expect(\App\Models\Ordering\Order::where('customer_client_id', $otherClient->id)->exists())->toBeFalse();
});

test('retina api refuses a media file that belongs to nothing of the customers', function () {
    $foreignMedia = \App\Models\Helpers\Media::create([
        'group_id'   => $this->group->id,
        'ulid'       => \Illuminate\Support\Str::ulid(),
        'name'       => 'foreign',
        'file_name'  => 'foreign.png',
        'disk'       => 'public',
        'collection_name' => 'default',
        'size'       => 1,
        'manipulations'   => [],
        'custom_properties' => [],
        'generated_conversions' => [],
        'responsive_images'     => [],
    ]);

    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    getJson(route('retina.api.dropshipping.images.show', $foreignMedia->id))->assertNotFound();
});

test('retina api images accept a portfolio id sent as a product', function () {
    DB::statement("select setval('portfolios_id_seq', greatest((select max(id) from products) + 1000, (select coalesce(max(id), 0) from portfolios) + 1))");
    $portfolio = StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);
    expect(\App\Models\Catalogue\Product::find($portfolio->id))->toBeNull();

    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read']);

    getJson(route('retina.api.dropshipping.images.index', ['id' => $portfolio->id, 'type' => 'product']))
        ->assertOk();
});

test('retina api images link to the picture itself, not to its attachment row', function () {
    $media = \App\Models\Helpers\Media::create([
        'group_id'              => $this->group->id,
        'ulid'                  => \Illuminate\Support\Str::ulid(),
        'name'                  => 'product picture',
        'is_animated'           => false,
        'file_name'             => 'picture.jpg',
        'disk'                  => 'media',
        'collection_name'       => 'default',
        'size'                  => 1,
        'manipulations'         => [],
        'custom_properties'     => [],
        'generated_conversions' => [],
        'responsive_images'     => [],
    ]);

    DB::table('model_has_media')->insert([
        'id'              => DB::table('model_has_media')->max('id') + $media->id + 1000,
        'group_id'        => $this->group->id,
        'organisation_id' => $this->product->organisation_id,
        'media_id'        => $media->id,
        'model_type'      => 'Product',
        'model_id'        => $this->product->id,
        'scope'           => 'photo',
        'data'            => '{}',
    ]);

    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read']);

    $image = collect(getJson(route('retina.api.dropshipping.images.index', ['id' => $this->product->id, 'type' => 'product']))
        ->assertOk()
        ->json('data'))->firstWhere('id', $media->id);

    expect($image)->not->toBeNull()
        ->and($image['source'])->toEqual(\App\Actions\Helpers\Images\GetPictureSources::run($media->getImage()));
});

test('retina api images are scoped to the calling customer', function () {
    $otherPortfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action(
        $this->fulfilmentChannel,
        $this->fulfilmentProduct,
        []
    );

    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    getJson(route('retina.api.dropshipping.images.index', ['id' => $otherPortfolio->id, 'type' => 'portfolio']))
        ->assertStatus(422)
        ->assertJsonFragment(['message' => 'Portfolio not found']);
});

test('retina api failures keep the response message', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    postJson(route('retina.api.dropshipping.clients.create'), [])->assertStatus(422);

    $logged = \App\Models\CRM\RetinaApiRequest::where('customer_id', $this->dropshippingCustomer->id)
        ->orderByDesc('id')->first();

    expect($logged->status)->toBe(422)
        ->and($logged->message)->not->toBeNull();
});

test('retina api requests are pruned after the retention window and capped per customer', function () {
    \App\Models\CRM\RetinaApiRequest::insert([
        [
            'customer_id' => $this->dropshippingCustomer->id,
            'method'      => 'GET',
            'path'        => 'app/re-api/user-profile',
            'status'      => 200,
            'created_at'  => now()->subDays(\App\Actions\CRM\Customer\PruneRetinaApiRequests::RETENTION_DAYS + 1),
        ],
        [
            'customer_id' => $this->dropshippingCustomer->id,
            'method'      => 'GET',
            'path'        => 'app/re-api/user-profile',
            'status'      => 200,
            'created_at'  => now(),
        ],
    ]);

    \App\Actions\CRM\Customer\PruneRetinaApiRequests::run();

    expect(\App\Models\CRM\RetinaApiRequest::where('created_at', '<', now()->subDays(\App\Actions\CRM\Customer\PruneRetinaApiRequests::RETENTION_DAYS))->count())->toBe(0)
        ->and(\App\Models\CRM\RetinaApiRequest::where('customer_id', $this->dropshippingCustomer->id)->count())->toBeGreaterThan(0)
        ->and(\App\Models\CRM\RetinaApiRequest::where('customer_id', $this->dropshippingCustomer->id)->count())->toBeLessThanOrEqual(\App\Actions\CRM\Customer\PruneRetinaApiRequests::CAP_PER_CUSTOMER);
});

test('retina api requests index only shows the customer own calls', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);
    getJson(route('retina.api.profile'))->assertOk();

    \App\Models\CRM\RetinaApiRequest::create([
        'customer_id' => $this->fulfilmentCustomer->id,
        'method'      => 'GET',
        'path'        => 'app/re-api/user-profile',
        'status'      => 200,
    ]);

    $requests = \App\Actions\Retina\Dropshipping\ApiToken\UI\IndexRetinaApiRequests::run($this->dropshippingCustomer);

    expect($requests->total())->toBeGreaterThan(0)
        ->and($requests->pluck('customer_id')->unique()->all())->toBe([$this->dropshippingCustomer->id]);
});

test('api inflow monitor alerts when a customer floods', function () {
    $alerts = recordDeveloperAlerts();
    \Illuminate\Support\Facades\Http::fake();

    $monitor = \App\Actions\DevOps\MonitorRetinaApiInflow::class;
    expect($monitor::run())->toBe([]);

    $rows = [];
    for ($i = 0; $i <= $monitor::CUSTOMER_HOURLY_THRESHOLD; $i++) {
        $rows[] = [
            'customer_id' => $this->dropshippingCustomer->id,
            'method'      => 'GET',
            'path'        => 'app/re-api/dropshipping/products',
            'status'      => $i % 2 ? 200 : 500,
            'created_at'  => now(),
        ];
    }
    \Illuminate\Support\Facades\DB::table('retina_api_requests')->insert($rows);

    $issues = $monitor::run();

    expect($issues)->toHaveCount(1)
        ->and($issues[0])->toContain((string) $this->dropshippingCustomer->id);

    expect($alerts)->toHaveCount(1)
        ->and($alerts[0])->toContain('API Inflow Alert');
});

test('a paid order that fails to submit raises an alert', function () {
    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);
    $alerts = recordDeveloperAlerts();
    Http::fake();

    $client = StoreCustomerClient::make()->action(
        $this->dropshippingChannel,
        CustomerClient::factory()->definition()
    );
    $order = StoreOrder::make()->action($client, [
        'platform_id'               => $this->dropshippingChannel->platform_id,
        'customer_sales_channel_id' => $this->dropshippingChannel->id,
    ]);
    $portfolio = StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);
    postJson(route('retina.api.dropshipping.order.transaction.store', [$order, $portfolio]), [
        'quantity_ordered' => 2,
    ])->assertCreated();

    DB::table('customers')->where('id', $this->dropshippingCustomer->id)->update(['balance' => 1000]);

    SubmitOrder::mock()->shouldReceive('action')->andThrow(
        ValidationException::withMessages(['order' => 'Order has been submitted and cannot be submitted again'])
    );

    patchJson(route('retina.api.dropshipping.order.submit', $order));

    $order->refresh();
    expect($order->pay_status)->toBe(OrderPayStatusEnum::PAID)
        ->and($order->submitted_at)->toBeNull();

    expect(implode("\n", $alerts->getArrayCopy()))->toContain($order->reference);
});

test('retina api refuses route bound records belonging to another customer', function () {
    $otherOrder = StoreOrder::make()->action(
        $this->fulfilmentCustomer,
        ['reference' => 'other-customer-order']
    );

    $otherPortfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action(
        $this->fulfilmentChannel,
        $this->fulfilmentProduct,
        []
    );

    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);

    getJson(route('retina.api.dropshipping.order.show', $otherOrder->id))->assertNotFound();
    getJson(route('retina.api.dropshipping.products.my_product.show', $otherPortfolio->id))->assertNotFound();
    patchJson(route('retina.api.dropshipping.products.my_product.update', $otherPortfolio->id), [
        'customer_product_name' => 'hijacked',
    ])->assertNotFound();
    deleteJson(route('retina.api.dropshipping.products.my_product.delete', $otherPortfolio->id))->assertNotFound();

    expect($otherPortfolio->refresh()->customer_product_name)->not->toBe('hijacked');
});

test('bulk unlink and delete only removes products of the channel in the address', function () {
    $otherPortfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($this->fulfilmentChannel, $this->fulfilmentProduct, []);
    $ownPortfolio   = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);

    \App\Actions\Retina\Dropshipping\Portfolio\UnlinkAndDeleteBulkRetinaPortfolio::make()->handle(
        $this->dropshippingChannel,
        ['portfolios' => [$otherPortfolio->id, $ownPortfolio->id]]
    );

    expect(\App\Models\Dropshipping\Portfolio::find($otherPortfolio->id))->not->toBeNull()
        ->and(\App\Models\Dropshipping\Portfolio::find($ownPortfolio->id))->toBeNull();
});

test('bulk unlink and delete queues a large selection instead of running past the request limit', function () {
    \Illuminate\Support\Facades\Queue::fake();

    $first = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);
    $ids   = [$first->id];
    foreach (range(1, \App\Actions\Retina\Dropshipping\Portfolio\UnlinkAndDeleteBulkRetinaPortfolio::SYNC_LIMIT) as $offset) {
        $copy          = $first->replicate(['ulid', 'source_id']);
        $copy->item_id = 900000000 + $offset;
        $copy->save();
        $ids[] = $copy->id;
    }

    $result = \App\Actions\Retina\Dropshipping\Portfolio\UnlinkAndDeleteBulkRetinaPortfolio::make()->handle($this->dropshippingChannel, ['portfolios' => $ids]);

    expect($result)->toBe(['deleted' => 0, 'queued' => count($ids)]);
    \Illuminate\Support\Facades\Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, count($ids));
});

test('portfolio stats count totals, current and per platform in one query', function () {
    StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);

    $hydrator = new class () {
        use \App\Actions\Traits\Hydrators\WithHydratePortfolios;
    };

    DB::enableQueryLog();
    $stats = $hydrator->getPortfoliosStats($this->product->shop);
    $portfolioQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'from "portfolios"'));
    DB::disableQueryLog();

    expect($portfolioQueries)->toHaveCount(1)
        ->and($stats['number_portfolios'])->toBe($this->product->shop->portfolios()->count())
        ->and($stats['number_current_portfolios'])->toBe($this->product->shop->portfolios()->where('status', true)->count())
        ->and($stats['number_portfolios'])->toBeGreaterThan(0);
});

test('retina api json data feed gives the rrp per unit and per outer', function () {
    $this->product->updateQuietly(['units' => 6, 'rrp' => 18.72]);
    StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);

    $feed   = \App\Actions\Retina\Dropshipping\Portfolio\PortfoliosJsonExport::run($this->dropshippingChannel);
    $codes  = array_column($feed['schema'], 'field_code');
    $row    = array_combine($codes, $feed['data'][0]);

    expect((float) $row['product_unit_rrp'])->toBe(3.12)
        ->and((float) $row['product_rrp'])->toBe(18.72);
});

test('retina api json data feed gives the unit dimensions in their display unit, not the stored metres', function () {
    $this->product->updateQuietly(['marketing_dimensions' => ['type' => 'rectangular', 'units' => 'cm', 'l' => 0.1, 'w' => 0.05, 'h' => 0.02]]);
    StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);

    $feed = \App\Actions\Retina\Dropshipping\Portfolio\PortfoliosJsonExport::run($this->dropshippingChannel);
    $row  = collect($feed['data'])->first(fn ($row) => $row[1] === $this->product->code);

    expect(array_combine(array_column($feed['schema'], 'field_code'), $row)['product_unit_dimensions'])->toBe('10x5x2 (cm)');
});

test('retina api products, my products and the json data feed give the gallery picture of each product, and null without one', function (array $webImages) {
    Sanctum::actingAs($this->dropshippingChannel->fresh(), ['retina', 'retina:read', 'retina:write']);
    $this->product->updateQuietly(['web_images' => $webImages]);
    $wholeColumnImage = \Illuminate\Support\Arr::get(json_decode(DB::table('products')->where('id', $this->product->id)->value('web_images'), true), 'main.gallery');

    $rowsWithoutMissingAttributes = function (string $routeName, array $parameters): \Illuminate\Support\Collection {
        \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes();
        try {
            return collect(getJson(route($routeName, $parameters))->assertOk()->json('data'));
        } finally {
            \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes(false);
        }
    };

    $listed    = $rowsWithoutMissingAttributes('retina.api.dropshipping.products.index', ['search' => $this->product->code, 'include' => 'all'])->firstWhere('id', $this->product->id);
    $portfolio = StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);
    $mine      = $rowsWithoutMissingAttributes('retina.api.dropshipping.products.my_product.index', [])->firstWhere('id', $portfolio->id);
    $feed      = \App\Actions\Retina\Dropshipping\Portfolio\PortfoliosJsonExport::run($this->dropshippingChannel);
    $feedRow   = array_combine(array_column($feed['schema'], 'field_code'), collect($feed['data'])->first(fn (array $row) => $row[1] === $this->product->code));
    $this->product->updateQuietly(['web_images' => []]);

    expect($listed)->toHaveKey('image')
        ->and($mine)->toHaveKey('image')
        ->and($listed['image'])->toBe($wholeColumnImage)
        ->and($mine['image'])->toBe($wholeColumnImage)
        ->and($feedRow['images'])->toBe($wholeColumnImage)
        ->and($wholeColumnImage)->toBe($webImages['main']['gallery'] ?? null);
})->with([
    'gallery'       => [['main' => ['original' => ['original' => 'o.jpg'], 'thumbnail' => ['original' => 't.jpg'], 'gallery' => ['avif' => 'g.avif', 'original' => 'g.jpg']], 'all' => [['gallery' => ['original' => 'a.jpg']]]]],
    'empty gallery' => [['main' => ['gallery' => []]]],
    'no gallery'    => [['main' => ['thumbnail' => ['original' => 't.jpg']]]],
    'no main'       => [['all' => [['gallery' => ['original' => 'a.jpg']]]]],
    'no images'     => [[]],
]);

test('batch delete only removes products of the channel in the address', function () {
    $otherPortfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($this->fulfilmentChannel, $this->fulfilmentProduct, []);
    $ownPortfolio   = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);

    \App\Actions\Retina\Dropshipping\Portfolio\BatchDeleteRetinaPortfolio::make()->handle(
        $this->dropshippingChannel,
        ['portfolios' => [$otherPortfolio->id, $ownPortfolio->id]]
    );

    expect(\App\Models\Dropshipping\Portfolio::find($otherPortfolio->id))->not->toBeNull()
        ->and(\App\Models\Dropshipping\Portfolio::find($ownPortfolio->id))->toBeNull();
});

test('the shopify app token page never prints the target as markup', function () {
    $html = view('shopify.token', [
        'shopDomain' => 'example.myshopify.com',
        'target'     => '/x</script><script>alert(1)</script>`${alert(2)}',
    ])->render();

    expect($html)->not->toContain('<script>alert(1)')
        ->and($html)->not->toContain('new URL(`');
});

test('a retina customer cannot open the order pages of another customer', function () {
    $website = createWebsite($this->dropshippingShop);
    if ($website->state != \App\Enums\Web\Website\WebsiteStateEnum::LIVE) {
        \App\Actions\Web\Website\LaunchWebsite::make()->action($website);
    }
    \App\Actions\Web\Website\UI\DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($website);
    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Retina')]);

    $otherOrder = StoreOrder::make()->action($this->fulfilmentCustomer, ['reference' => 'other-customer-order-web']);
    $ownOrder   = StoreOrder::make()->action($this->dropshippingCustomer, ['reference' => 'own-order-web']);
    $ownOrder->update(['customer_sales_channel_id' => $this->dropshippingChannel->id]);

    \Pest\Laravel\actingAs(createWebUser($this->dropshippingCustomer), 'retina');

    $this->get(route('retina.dropshipping.customer_sales_channels.orders.show', [$this->dropshippingChannel->slug, $otherOrder->slug]))->assertForbidden();
    $this->get(route('retina.dropshipping.customer_sales_channels.orders.review', [$this->dropshippingChannel->slug, $otherOrder->slug]))->assertForbidden();
    $this->get(route('retina.dropshipping.checkout.show', [$otherOrder->slug]))->assertForbidden();

    $this->get(route('retina.dropshipping.customer_sales_channels.orders.show', [$this->dropshippingChannel->slug, $ownOrder->slug]))->assertOk();

    foreach (['orders', 'basket'] as $list) {
        $props = $this->get(route("retina.dropshipping.customer_sales_channels.$list.index", [$this->dropshippingChannel->slug]))->assertOk()->viewData('page')['props'];
        expect($props['customer_sales_channel']['slug'])->toBe($this->dropshippingChannel->slug);
    }
});

test('the dropshipping basket page tells which products are out of stock and which alerts are on', function () {
    $website = createWebsite($this->dropshippingShop);
    if ($website->state != \App\Enums\Web\Website\WebsiteStateEnum::LIVE) {
        \App\Actions\Web\Website\LaunchWebsite::make()->action($website);
    }
    \App\Actions\Web\Website\UI\DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($website);
    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Retina')]);

    $client = StoreCustomerClient::make()->action($this->dropshippingChannel, CustomerClient::factory()->definition());
    $order  = StoreOrder::make()->action($client, [
        'platform_id'               => $this->dropshippingChannel->platform_id,
        'customer_sales_channel_id' => $this->dropshippingChannel->id,
    ]);
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, ['quantity_ordered' => 3]);
    DB::table('products')->where('id', $this->product->id)->update(['available_quantity' => 0]);
    SyncBasketLinesWithProductStock::run($this->product->fresh());

    \Pest\Laravel\actingAs(createWebUser($this->dropshippingCustomer), 'retina');

    $this->get(route('retina.dropshipping.customer_sales_channels.basket.show', [$this->dropshippingChannel->slug, $order->slug]))
        ->assertOk()
        ->assertInertia(
            fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Dropshipping/RetinaDropshippingBasket')
                ->where('stock_issues.low_stock', [])
                ->has('stock_issues.out_of_stock', 1)
                ->where('stock_issues.out_of_stock.0.code', $this->product->code)
                ->where('stock_issues.out_of_stock.0.held_quantity', 3)
                ->where('stock_issues.out_of_stock.0.has_reminder', false)
        );

    $this->post(route('retina.models.remind_back_in_stock.store', [$this->product->id]))->assertSessionHasNoErrors();

    $this->get(route('retina.dropshipping.customer_sales_channels.basket.show', [$this->dropshippingChannel->slug, $order->slug]))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('stock_issues.out_of_stock.0.has_reminder', true));
});

test('every tab of the dropshipping order review page brings its own page heading', function () {
    $website = createWebsite($this->dropshippingShop);
    if ($website->state != \App\Enums\Web\Website\WebsiteStateEnum::LIVE) {
        \App\Actions\Web\Website\LaunchWebsite::make()->action($website);
    }
    \App\Actions\Web\Website\UI\DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($website);
    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Retina')]);

    $order = StoreOrder::make()->action($this->dropshippingCustomer, ['reference' => 'order-to-review-web']);
    $order->update(['customer_sales_channel_id' => $this->dropshippingChannel->id]);

    \Pest\Laravel\actingAs(createWebUser($this->dropshippingCustomer), 'retina');

    $reviewUrl = fn (?string $tab) => route('retina.dropshipping.customer_sales_channels.orders.review', array_filter([
        'customerSalesChannel' => $this->dropshippingChannel->slug,
        'order'                => $order->slug,
        'tab'                  => $tab,
    ]));

    $this->get($reviewUrl(null))->assertRedirect(route('retina.dropshipping.customer_sales_channels.orders.show', [$this->dropshippingChannel->slug, $order->slug]));

    $this->dropshippingShop->update(['settings' => array_replace_recursive($this->dropshippingShop->settings, ['reviews' => ['enabled' => true]])]);
    $order->update(['state' => OrderStateEnum::DISPATCHED, 'dispatched_at' => now()->subWeek()]);

    $this->get($reviewUrl(null))
        ->assertOk()
        ->assertInertia(
            fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Dropshipping/RetinaDropshippingOrderReview')
                ->where('overall_review.pageHead.title', 'Overall review')
                ->reloadOnly('family_reviews', fn (\Inertia\Testing\AssertableInertia $reload) => $reload->where('family_reviews.pageHead.title', 'Family review'))
                ->reloadOnly('product_reviews', fn (\Inertia\Testing\AssertableInertia $reload) => $reload->where('product_reviews.pageHead.title', 'Products review'))
        );

    $this->get($reviewUrl('family_reviews'))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('family_reviews.pageHead.title', 'Family review'));

    $this->get($reviewUrl('product_reviews'))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('product_reviews.pageHead.title', 'Products review'));
});

test('retina api data feed csv equals, byte for byte, the one mapped from the whole images column', function () {
    $export    = \App\Actions\Retina\Dropshipping\Portfolio\DownloadPortfoliosCSV::make();
    $portfolio = StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);

    $image = fn (string $name): array => [
        'original'  => ['original' => 'https://images.test/'.rtrim(strtr(base64_encode("local:///$name.png"), '+/', '-_'), '='), 'avif' => "$name.avif"],
        'gallery'   => ['original' => "$name-gallery.jpg"],
        'thumbnail' => ['original' => "$name-thumbnail.jpg"],
    ];

    $csvFromTheWholeColumn = function () use ($export, $portfolio): string {
        $row = DB::table('portfolios')
            ->select([
                ...$export::DATA_FEED_PRODUCT_COLUMNS,
                'family.code as family_code',
                'family.name as family_name',
                'department.code as department_code',
                'department.name as department_name',
                'sub_department.code as subdepartment_code',
                'sub_department.name as subdepartment_name',
                'portfolios.reference',
                DB::raw(\App\Models\Catalogue\Product::sellableThroughSalesChannelsSql().' as is_for_sale'),
            ])
            ->leftJoin('products', 'portfolios.item_id', '=', 'products.id')
            ->leftJoin('product_categories as department', 'products.department_id', '=', 'department.id')
            ->leftJoin('product_categories as sub_department', 'products.sub_department_id', '=', 'sub_department.id')
            ->leftJoin('product_categories as family', 'products.family_id', '=', 'family.id')
            ->where('portfolios.id', $portfolio->id)
            ->first();

        $headings = $export->headings();
        array_splice($headings, 2, 0, ['Product user reference']);
        $values = $export->map($row);
        array_splice($values, 2, 0, [$row->reference ?? '']);

        $file = fopen('php://temp', 'w+');
        fputcsv($file, $headings, ',', '"', '');
        fputcsv($file, $values, ',', '"', '');
        rewind($file);

        return stream_get_contents($file);
    };

    $shapes = [
        'several images'     => [['main' => $image('a'), 'all' => [$image('a'), $image('b'), $image('c')]], 3],
        'one image'          => [['main' => $image('a'), 'all' => [$image('a')]], 1],
        'the last one twice' => [['all' => [$image('a'), $image('b'), $image('a')]], 3],
        'no original'        => [['all' => [$image('a'), ['gallery' => ['original' => 'g.jpg']], $image('b')]], 2],
        'keyed images'       => [['all' => ['first' => $image('a'), 'second' => $image('b')]], 2],
        'empty list'         => [['main' => [], 'all' => []], 0],
        'no list'            => [['main' => $image('a')], 0],
        'nothing'            => [[], 0],
    ];

    foreach ($shapes as $shape => [$webImages, $numberOfUrls]) {
        $this->product->updateQuietly(['web_images' => $webImages]);

        $csv = $export->handle($this->dropshippingChannel, 'csv_content', includeBundles: true);

        expect($csv)->toBe($csvFromTheWholeColumn(), $shape)
            ->and(substr_count($csv, 'http'))->toBe($numberOfUrls, $shape);
    }

    $this->product->updateQuietly(['web_images' => []]);
});

test('retina api order show answers the same with the customer of the token as with a freshly loaded one, reading it once', function () {
    $client = StoreCustomerClient::make()->action(
        $this->dropshippingChannel,
        CustomerClient::factory()->definition()
    );
    $order = StoreOrder::make()->action($client, []);

    Sanctum::actingAs($this->dropshippingChannel->fresh(), ['retina', 'retina:read']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = getJson(route('retina.api.dropshipping.order.show', $order))->assertOk();
    $queries  = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $freshOrder = Order::find($order->id)->load(['stats', 'customer', 'deliveryAddress', 'billingAddress', 'transactions', 'payments.paymentAccount', 'payments.currency']);

    expect($response->getContent())->toBe(\App\Actions\Api\Retina\Dropshipping\Resource\OrderApiResource::make($freshOrder)->response(request())->getContent())
        ->and($response->json('data.customer.id'))->toBe($this->dropshippingCustomer->id)
        ->and($queries->filter(fn (string $query) => str_contains($query, 'from "customers"')))->toHaveCount(1)
        ->and($queries->filter(fn (string $query) => str_contains($query, 'from "shops"')))->toHaveCount(1);
});

test('a retina order of a platform the customer has no channel for is submitted', function () {
    $platform = Platform::where('type', PlatformTypeEnum::SHOPIFY)->firstOrFail();
    $customer = createOwnCustomer($this->dropshippingShop, 'retina-order-without-channel');
    $order    = StoreOrder::make()->action($customer, ['reference' => 'order-without-channel']);
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, ['quantity_ordered' => 1]);
    $order->updateQuietly(['platform_id' => $platform->id]);

    expect($customer->customerSalesChannels()->where('platform_id', $platform->id)->exists())->toBeFalse();

    $submitted = \App\Actions\Retina\Dropshipping\Orders\SubmitRetinaOrder::make()->handle($order->fresh());

    expect($submitted->refresh()->state)->not->toBe(OrderStateEnum::CREATING)
        ->and($submitted->submitted_at)->not->toBeNull();
});

test('data feeds and my product give the safety data at the end: responsible person, manufacturer, warnings and only the public documents (INI-832)', function () {
    $groupSettings        = $this->group->refresh()->settings;
    $organisationSettings = $this->organisation->refresh()->settings;

    $this->group->refresh()->update(['settings' => [
        ...$this->group->settings ?? [],
        'gpsr' => ['eu_responsible_organisation_id' => $this->organisation->id],
    ]]);
    $this->organisation->refresh()->update(['settings' => [
        ...$this->organisation->settings ?? [],
        'gpsr' => ['operator' => ['name' => 'Responsible Ltd', 'address' => "1 Main Street\nSpringfield", 'email' => 'safety@example.com']],
    ]]);

    $website = $this->dropshippingShop->website ?? \App\Actions\Web\Website\StoreWebsite::make()->action($this->dropshippingShop, \App\Models\Web\Website::factory()->definition());

    $this->product->updateQuietly(['gpsr_manufacturer' => "Maker Ltd\n\n2 Factory Road", 'gpsr_warnings' => 'Keep away from fire, "always"', 'gpsr_manual' => '  ', 'gpsr_eu_responsible' => 'Stale copy']);
    $tradeUnit = $this->product->tradeUnits()->sole();
    $tradeUnit->updateQuietly(['gpsr_eu_responsible' => null]);

    $documents   = [];
    $attachments = [];
    foreach (['sds', 'sds', 'sds_private', 'test_reports', 'how_to_use'] as $position => $scope) {
        $media = \App\Models\Helpers\Media::create([
            'group_id'              => $this->group->id,
            'ulid'                  => (string) \Illuminate\Support\Str::ulid(),
            'uuid'                  => (string) \Illuminate\Support\Str::uuid(),
            'name'                  => "$scope $position",
            'file_name'             => "$position.pdf",
            'mime_type'             => 'application/pdf',
            'disk'                  => 'local',
            'collection_name'       => 'attachment',
            'size'                  => 4,
            'manipulations'         => [],
            'custom_properties'     => [],
            'generated_conversions' => [],
            'responsive_images'     => [],
        ]);
        $attachments[] = [$media->id, ['scope' => $scope, 'group_id' => $this->group->id, 'data' => '{}']];
        $documents[] = "https://$website->domain/attachment/$media->ulid/download";
    }
    foreach (array_reverse($attachments) as [$mediaId, $pivot]) {
        $this->product->attachments()->attach($mediaId, $pivot);
    }

    $portfolio = StorePortfolio::make()->action($this->dropshippingChannel, $this->product, []);

    $expected = [
        'eu_responsible_person'     => 'Responsible Ltd, 1 Main Street, Springfield, safety@example.com',
        'manufacturer'              => 'Maker Ltd, 2 Factory Road',
        'warnings'                  => 'Keep away from fire, "always"',
        'how_to_use'                => null,
        'sds'                       => [$documents[1], $documents[0]],
        'ifra'                      => [],
        'allergen_declarations'     => [],
        'cpsr'                      => [],
        'declaration_of_conformity' => [],
        'test_reports'              => [$documents[3]],
    ];
    $expectedCells = array_map(fn ($value) => implode(', ', (array) $value), array_values($expected));
    $headings      = ['EU responsible person', 'Manufacturer', 'Warnings', 'How to use', 'SDS', 'IFRA', 'Allergen Declarations', 'CPSR', 'Declaration of Conformity', 'Test Reports'];

    $export  = \App\Actions\Retina\Dropshipping\Portfolio\DownloadPortfoliosCSV::make();
    $readCsv = function (string $csv): array {
        $file = fopen('php://temp', 'w+');
        fwrite($file, $csv);
        rewind($file);

        return [fgetcsv($file, null, ',', '"', ''), fgetcsv($file, null, ',', '"', '')];
    };

    [$csvHeadings, $csvRow] = $readCsv($export->handle($this->dropshippingChannel, 'csv_content'));
    expect(array_slice($csvHeadings, 33, 2))->toBe(['Available Quantity', 'For sale'])
        ->and(array_slice($csvHeadings, 35))->toBe($headings)
        ->and(array_slice($csvRow, 35))->toBe($expectedCells);

    $extended = file_get_contents($export->handle($this->dropshippingChannel, 'portfolio_csv_extended_properties')->getFile()->getPathname());
    [$extendedHeadings, $extendedRow] = $readCsv($extended);
    expect(array_slice($extendedHeadings, 21))->toBe(['Data updated', ...$headings])
        ->and(array_slice($extendedRow, 22))->toBe($expectedCells)
        ->and(array_slice(array_column(\App\Actions\Retina\Dropshipping\Portfolio\IndexRetinaPortfolios::exportOptions()['columns'], 'key'), 22))->toBe(array_keys($expected));

    $feed = \App\Actions\Retina\Dropshipping\Portfolio\PortfoliosJsonExport::run($this->dropshippingChannel);
    expect(array_column($feed['schema'], 'field_code'))->toHaveCount(count($feed['data'][0]))
        ->and(array_slice(array_column($feed['schema'], 'field_code'), 28))->toBe(['product_rrp', ...array_map(fn (string $key) => "product_$key", array_keys($expected))])
        ->and(array_slice($feed['data'][0], 29))->toBe(array_values($expected));

    $single = new \App\Exports\Marketing\SingleProductExport($this->product);
    expect(array_slice($single->map(iterator_to_array($single->generator(), false)[0]), 34))->toBe($expectedCells);

    Sanctum::actingAs($this->dropshippingChannel, ['retina', 'retina:read', 'retina:write']);
    expect(array_slice((new \App\Http\Resources\Api\PortfolioResource($portfolio->fresh()))->resolve(), -10, null, true))->toBe($expected);

    $safetyData = fn () => \App\Actions\Catalogue\Product\GetProductsSafetyData::run([$this->product->id])[$this->product->id];

    $tradeUnit->updateQuietly(['gpsr_eu_responsible' => "Other Ltd,\n3 Side Street"]);
    $this->product->updateQuietly(['gpsr_manufacturer' => '54, 59, 61']);
    expect($safetyData()['eu_responsible_person'])->toBe('Other Ltd, 3 Side Street')
        ->and($safetyData()['manufacturer'])->toBeNull()
        ->and($this->product->fresh()->getEffectiveGpsrEuResponsible())->toBe("Other Ltd,\n3 Side Street");

    $secondTradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $this->product->tradeUnits()->attach($secondTradeUnit->id, ['quantity' => 1]);
    expect($safetyData()['eu_responsible_person'])->toBe($expected['eu_responsible_person'])
        ->and($this->product->fresh()->getEffectiveGpsrEuResponsible())->toContain('Responsible Ltd');
    $this->product->tradeUnits()->detach($secondTradeUnit->id);
    $tradeUnit->updateQuietly(['gpsr_eu_responsible' => null]);

    DB::enableQueryLog();
    \App\Actions\Catalogue\Product\GetProductsSafetyData::run([$this->product->id]);
    $queriesForOne = count(DB::getQueryLog());
    DB::flushQueryLog();
    \App\Actions\Catalogue\Product\GetProductsSafetyData::run(\App\Models\Catalogue\Product::pluck('id')->all());
    expect(\App\Models\Catalogue\Product::count())->toBeGreaterThan(1)
        ->and(count(DB::getQueryLog()))->toBeLessThanOrEqual($queriesForOne + 2);
    DB::disableQueryLog();

    $this->product->attachments()->detach();
    $this->product->updateQuietly(['gpsr_manufacturer' => null, 'gpsr_warnings' => null, 'gpsr_manual' => null, 'gpsr_eu_responsible' => null]);
    $this->group->update(['settings' => $groupSettings]);
    $this->organisation->update(['settings' => $organisationSettings]);
});
