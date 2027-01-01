<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Dropshipping\Bundle\CalculateBundleItemPriceDetails;
use App\Actions\Dropshipping\Bundle\DeleteBundle;
use App\Actions\Dropshipping\Bundle\StoreBundle;
use App\Actions\Dropshipping\Bundle\StoreOrUpdateBundle;
use App\Actions\Dropshipping\Bundle\UpdateBundle;
use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\Dropshipping\Portfolio\DeletePortfolio;
use App\Actions\Dropshipping\Wix\Product\UpdateWixProduct;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\Dropshipping\Bundle;
use App\Models\Dropshipping\BundleItem;
use App\Models\Dropshipping\Portfolio;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->group        = $this->organisation->group;
    $this->user          = createAdminGuest($this->group)->getUser();

    $shop = Shop::first();
    if (!$shop) {
        $storeData = Shop::factory()->definition();
        data_set($storeData, 'type', ShopTypeEnum::DROPSHIPPING);

        $shop = StoreShop::make()->action(
            $this->organisation,
            $storeData
        );
    }
    $this->shop = UpdateShop::make()->action($shop, ['state' => ShopStateEnum::OPEN]);

    $this->customer = createCustomer($this->shop);

    [, $this->product] = createProduct($this->shop);
    $this->tradeUnit = $this->product->tradeUnits()->firstOrFail();

    $secondProductData = array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [
                [
                    'id'       => $this->tradeUnit->id,
                    'quantity' => 1,
                ],
            ],
            'price' => 50,
            'rrp'   => 80,
        ]
    );

    $family = $this->shop->productCategories()->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)->first();

    $this->secondProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, $secondProductData);
    $this->secondProduct = \App\Actions\Catalogue\Product\UpdateProduct::make()->action($this->secondProduct, ['state' => ProductStateEnum::ACTIVE]);

    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first();

    $this->customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $platform,
        ['reference' => 'bundle_test_channel']
    );

    actingAs($this->user);
});

test('store bundle with explicit price/rrp/code', function () {
    $bundle = StoreBundle::make()->action(
        $this->customerSalesChannel,
        [
            'name'        => 'Combo Pack',
            'code'        => 'COMBO-1',
            'price'       => 120,
            'rrp'         => 150,
            'description' => 'Two products bundled',
            'products'    => [
                ['product_id' => $this->product->id, 'quantity' => 1],
                ['product_id' => $this->secondProduct->id, 'quantity' => 2],
            ],
        ]
    );

    expect($bundle)->toBeInstanceOf(Bundle::class)
        ->and($bundle->items()->count())->toBe(2)
        ->and($bundle->bundleable)->toBeInstanceOf(Product::class)
        ->and($bundle->bundleable->is_bundle)->toBeTrue()
        ->and((float) $bundle->bundleable->price)->toEqual(round(($this->product->price + 2 * $this->secondProduct->price) * (1 - Bundle::discountPercentage($this->shop) / 100), 2))
        ->and($bundle->bundleable->rrp)->toEqual(150);

    return $bundle;
});

test('store bundle without price/rrp/code/name calculates defaults', function () {
    $bundle = StoreBundle::make()->action(
        $this->customerSalesChannel,
        [
            'products' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
                ['product_id' => $this->secondProduct->id, 'quantity' => 1],
            ],
        ]
    );

    expect($bundle)->toBeInstanceOf(Bundle::class)
        ->and($bundle->bundleable->code)->toStartWith('B-')
        ->and((float) $bundle->bundleable->price)->toBeGreaterThan(0)
        ->and((float) $bundle->bundleable->rrp)->toBeGreaterThan(0);
});

test('update bundle name/description/rrp', function (Bundle $bundle) {
    $bundle = UpdateBundle::make()->action($bundle, [
        'name'        => 'Updated Combo',
        'description' => 'Updated description',
        'rrp'         => 200,
    ]);

    expect($bundle->bundleable->name)->toBe('Updated Combo')
        ->and($bundle->bundleable->description)->toBe('Updated description')
        ->and((float) $bundle->bundleable->rrp)->toEqual(200);

    return $bundle;
})->depends('store bundle with explicit price/rrp/code');

test('update bundle products recalculates items and price', function (Bundle $bundle) {
    $bundle = UpdateBundle::make()->action($bundle, [
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 3],
        ],
    ]);

    expect($bundle->items()->count())->toBe(1)
        ->and($bundle->items()->first()->quantity)->toBe(3)
        ->and((float) $bundle->bundleable->refresh()->price)->toEqual(round($this->product->price * 3 * (1 - Bundle::discountPercentage($this->product->shop) / 100), 2))
        ->and((float) $bundle->bundleable->rrp)->toEqual(round($this->product->rrp * 3, 2));

    return $bundle;
})->depends('store bundle with explicit price/rrp/code');

test('update bundle payload items updates quantities and price', function (Bundle $bundle) {
    $bundleItem = $bundle->items()->first();

    $bundle = UpdateBundle::make()->action($bundle, [
        'payloadItems' => [
            ['bundle_item_id' => $bundleItem->id, 'quantity' => 5],
        ],
    ]);

    $bundleItem->refresh();
    expect($bundleItem->quantity)->toBe(5);
})->depends('update bundle products recalculates items and price');

test('store or update bundle dispatches to store when no id given', function () {
    $bundle = StoreOrUpdateBundle::make()->action(
        $this->customerSalesChannel,
        [
            'name'     => 'Fresh Bundle',
            'products' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
        ]
    );

    expect($bundle)->toBeInstanceOf(Bundle::class)
        ->and($bundle->bundleable->name)->toBe('Fresh Bundle');

    return $bundle;
});

test('store or update bundle dispatches to update when id given', function (Bundle $bundle) {
    $updated = StoreOrUpdateBundle::make()->action(
        $bundle->customerSalesChannel,
        [
            'id'   => $bundle->id,
            'name' => 'Renamed Bundle',
        ]
    );

    expect($updated->id)->toBe($bundle->id)
        ->and($updated->bundleable->name)->toBe('Renamed Bundle');
})->depends('store or update bundle dispatches to store when no id given');

test('calculate bundle item price details', function () {
    $result = CalculateBundleItemPriceDetails::make()->handle(
        $this->customerSalesChannel,
        [
            'products' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
                ['product_id' => $this->secondProduct->id, 'quantity' => 2],
            ],
        ]
    );

    expect($result)->toBeArray()
        ->and($result['products'])->toHaveCount(2)
        ->and($result['total_price'])->toBeFloat()
        ->and($result['total_rrp'])->toBeFloat()
        ->and($result)->toHaveKeys(['products', 'total_price', 'total_bundle_price', 'total_rrp', 'profit', 'profit_percentage'])
        ->and($result['total_bundle_price'])->toEqual(round($result['total_price'] * (1 - Bundle::discountPercentage($this->customerSalesChannel->shop) / 100), 2));
});

test('update bundle on manual platform sets platform flags', function () {
    $manualPlatform = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first();

    $manualChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $manualPlatform,
        []
    );

    $bundle = StoreBundle::make()->action(
        $manualChannel,
        [
            'name'     => 'Manual Bundle',
            'products' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
        ]
    );

    UpdateBundle::make()->action($bundle, ['name' => 'Manual Bundle Updated']);

    $bundle->refresh();
    expect($bundle->platform_status)->toBeTrue()
        ->and($bundle->has_valid_platform_product_id)->toBeTrue()
        ->and($bundle->exist_in_platform)->toBeTrue();
});

test('update bundle products updates existing item quantity', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'qty_update_channel']
    );

    $bundle = StoreBundle::make()->action(
        $channel,
        [
            'name'     => 'Qty Update Bundle',
            'products' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
                ['product_id' => $this->secondProduct->id, 'quantity' => 1],
            ],
        ]
    );

    $bundleItemBefore = BundleItem::where('bundle_id', $bundle->id)
        ->where('item_id', $this->product->id)
        ->first();

    expect($bundleItemBefore->quantity)->toBe(1);

    UpdateBundle::make()->action($bundle, [
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 5],
        ],
    ]);

    $bundleItemBefore->refresh();
    expect($bundleItemBefore->quantity)->toBe(5);
});

test('bundle action rules return expected keys', function () {
    expect(StoreBundle::make()->rules())
        ->toHaveKeys(['products', 'products.*.product_id', 'products.*.quantity'])
        ->and(UpdateBundle::make()->rules())
        ->toHaveKeys(['payloadItems', 'products'])
        ->and(StoreOrUpdateBundle::make()->rules())
        ->toBeArray();

    $calcRules = CalculateBundleItemPriceDetails::make()->rules();
    expect($calcRules)->toHaveKeys(['products.*.product_id', 'products.*.quantity']);
});

test('delete bundle discontinues product and clears flags', function (Bundle $bundle) {
    expect($bundle->bundleable->portfolios()->where('status', true)->exists())->toBeTrue();

    DeleteBundle::make()->handle($bundle);

    $bundle->refresh();
    expect($bundle->status)->toBeFalse()
        ->and($bundle->platform_status)->toBeFalse()
        ->and($bundle->exist_in_platform)->toBeFalse()
        ->and($bundle->bundleable->state)->toBe(ProductStateEnum::DISCONTINUED)
        ->and($bundle->bundleable->portfolios()->where('status', true)->exists())->toBeFalse();
})->depends('store or update bundle dispatches to store when no id given');

test('deleting a bundle portfolio discontinues the bundle instead of leaving it without a portfolio', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first(),
        ['reference' => 'delete_bundle_portfolio_channel']
    );

    $bundle = StoreBundle::make()->action($channel, [
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);

    $portfolio = $bundle->bundleable->portfolios()->where('bundle_id', $bundle->id)->firstOrFail();

    DeletePortfolio::make()->action($portfolio);

    $bundle->refresh();
    expect(Portfolio::find($portfolio->id))->toBeNull()
        ->and($bundle->status)->toBeFalse()
        ->and($bundle->bundleable->state)->toBe(ProductStateEnum::DISCONTINUED);
});

test('two components made of the same trade unit both count towards the bundle instead of one replacing the other', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'shared_trade_unit_channel']
    );

    $sharedTradeUnitId = $this->tradeUnit->id;

    $bundle = StoreBundle::make()->action($channel, [
        'name'     => 'Shared Trade Unit Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $this->secondProduct->id, 'quantity' => 2],
        ],
    ]);

    $bundleTradeUnits = $bundle->bundleable->tradeUnits;

    expect($bundleTradeUnits)->toHaveCount(1)
        ->and($bundleTradeUnits->first()->id)->toBe($sharedTradeUnitId)
        ->and((float) $bundleTradeUnits->first()->pivot->quantity)->toEqual(3.0);
});

test('a component added after the bundle was created reaches the bundle product and its portfolio sku', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'late_component_channel']
    );

    $stock = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, \App\Models\Goods\Stock::factory()->definition());
    $otherTradeUnit = $stock->tradeUnits()->firstOrFail();

    $family = $this->shop->productCategories()
        ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
        ->first();

    $thirdProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [['id' => $otherTradeUnit->id, 'quantity' => 1]],
            'price'       => 10,
            'rrp'         => 20,
        ]
    ));
    $thirdProduct = \App\Actions\Catalogue\Product\UpdateProduct::make()->action($thirdProduct, ['state' => ProductStateEnum::ACTIVE]);

    $bundle = StoreBundle::make()->action($channel, [
        'name'     => 'Grows Later Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);

    $portfolio = \App\Models\Dropshipping\Portfolio::where('bundle_id', $bundle->id)->firstOrFail();
    $skuOnCreation = $portfolio->sku;

    UpdateBundle::make()->action($bundle, [
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $thirdProduct->id, 'quantity' => 1],
        ],
    ]);

    $bundleTradeUnitIds = $bundle->bundleable->refresh()->tradeUnits->pluck('id');

    expect($bundle->items()->count())->toBe(2)
        ->and($bundleTradeUnitIds)->toContain($otherTradeUnit->id)
        ->and($bundleTradeUnitIds)->toHaveCount(2)
        ->and($portfolio->refresh()->sku)->not->toBe($skuOnCreation)
        ->and($portfolio->sku)->toBe($stock->slug);
});

test('a bundle holding several of a component made of several trade units multiplies the two quantities', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'multi_trade_unit_channel']
    );

    $tradeUnitId = $this->tradeUnit->id;

    $family = $this->shop->productCategories()
        ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
        ->first();

    $threePack = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [['id' => $tradeUnitId, 'quantity' => 3]],
            'price'       => 10,
            'rrp'         => 20,
        ]
    ));

    $bundle = StoreBundle::make()->action($channel, [
        'name'     => 'Three Pack Bundle',
        'products' => [
            ['product_id' => $threePack->id, 'quantity' => 2],
        ],
    ]);

    expect((float) $bundle->bundleable->tradeUnits->first()->pivot->quantity)->toEqual(6.0);
});

test('a bundle of several of one stock gets its own sku instead of the sku of the single', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::TIKTOK)->first(),
        ['reference' => 'multi_pack_sku_channel']
    );

    $stock     = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, \App\Models\Goods\Stock::factory()->definition());
    $tradeUnit = $stock->tradeUnits()->firstOrFail();

    $family = $this->shop->productCategories()
        ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
        ->first();

    $single = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]],
            'price'       => 10,
            'rrp'         => 20,
        ]
    ));
    $single = \App\Actions\Catalogue\Product\UpdateProduct::make()->action($single, ['state' => ProductStateEnum::ACTIVE]);

    $twoPack = StoreBundle::make()->action($channel, [
        'name'     => 'Two Pack Bundle',
        'products' => [['product_id' => $single->id, 'quantity' => 2]],
    ]);

    $mixed = StoreBundle::make()->action($channel, [
        'name'     => 'One Each Bundle',
        'products' => [['product_id' => $single->id, 'quantity' => 1]],
    ]);

    $twoPackSku = \App\Models\Dropshipping\Portfolio::where('bundle_id', $twoPack->id)->firstOrFail()->sku;

    expect($twoPackSku)->toBe($stock->slug.'-x2')
        ->and(\App\Models\Dropshipping\Portfolio::where('bundle_id', $mixed->id)->firstOrFail()->sku)->toBe($stock->slug)
        ->and(\App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->findProductBySKU($twoPackSku, $this->shop)?->id)->toBe($twoPack->bundleable->id);
});

test('a bundle of several products that are a fraction of their SKO adds the product count to its sku (PRE-152)', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::TIKTOK)->first(),
        ['reference' => 'fractional_pack_sku_channel']
    );

    $stock     = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, \App\Models\Goods\Stock::factory()->definition());
    $tradeUnit = $stock->tradeUnits()->firstOrFail();
    $single    = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->product->family, array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]],
            'price'       => 10,
            'rrp'         => 20,
        ]
    ));
    $single = \App\Actions\Catalogue\Product\UpdateProduct::make()->action($single, ['state' => ProductStateEnum::ACTIVE]);

    $bundles = collect([1, 10, 150])->mapWithKeys(fn (int $count) => [$count => StoreBundle::make()->action($channel, [
        'name'     => 'Cords '.$count,
        'products' => [['product_id' => $single->id, 'quantity' => $count]],
    ])]);

    $sku = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make();

    foreach ([1 => $stock->slug, 10 => $stock->slug.'-x10', 150 => $stock->slug.'-x150'] as $count => $expectedSku) {
        $bundleProduct = $bundles[$count]->bundleable;
        $bundleProduct->orgStocks()->updateExistingPivot($bundleProduct->orgStocks()->firstOrFail()->id, ['quantity' => $count / 100]);

        expect($sku->getSKU($bundleProduct->refresh()))->toBe($expectedSku);
    }

    expect($sku->findProductBySKU($stock->slug.'-x10', $this->shop)?->id)->toBe($bundles[10]->bundleable->id)
        ->and($sku->findProductBySKU($stock->slug.'-x1.5', $this->shop))->toBeNull();
});

test('a customer bundle stays out of the public shop data feed', function () {
    $bundle = StoreBundle::make()->action(
        $this->customerSalesChannel,
        [
            'products' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
        ]
    );
    $bundle->bundleable->update(['state' => ProductStateEnum::ACTIVE]);

    $feedProductIds = (new \App\Exports\Marketing\ProductsInShopExport($this->shop))->query()->pluck('id');

    expect($feedProductIds)->not->toContain($bundle->bundleable_id);
});

test('editing a bundle keeps exactly the pictures chosen, so a replaced component no longer shows its old picture', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Picture Swap Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);

    $storeImage = function (string $name) {
        $path = tempnam(sys_get_temp_dir(), 'bundle').'.png';
        $image = imagecreatetruecolor(2, 2);
        imagepng($image, $path);

        return \App\Actions\Helpers\Media\StoreMediaFromFile::run($this->product, [
            'path'         => $path,
            'originalName' => $name,
            'extension'    => 'png',
            'checksum'     => md5($name.md5_file($path)),
        ], 'products', 'image');
    };

    $oldCandle = $storeImage('old-candle.png');
    $newCandle = $storeImage('new-candle.png');

    UpdateBundle::make()->action($bundle, ['images' => [['id' => $oldCandle->id, 'is_main' => true]]]);
    UpdateBundle::make()->action($bundle, ['images' => [['id' => $oldCandle->id, 'is_main' => true]]]);

    $bundleProduct = $bundle->bundleable->refresh();
    expect($bundleProduct->images()->pluck('media.id')->all())->toBe([$oldCandle->id])
        ->and($bundleProduct->image_id)->toBe($oldCandle->id);

    UpdateBundle::make()->action($bundle, ['images' => [['id' => $newCandle->id, 'is_main' => true]]]);

    $bundleProduct->refresh();
    expect($bundleProduct->images()->pluck('media.id')->all())->toBe([$newCandle->id])
        ->and($bundleProduct->image_id)->toBe($newCandle->id);
});

test('a bundle keeps the pictures its customer chose when it is saved or its trade unit photos are copied again', function () {
    $storeImage = function (string $name) {
        $path = tempnam(sys_get_temp_dir(), 'bundle').'.png';
        imagepng(imagecreatetruecolor(2, 2), $path);

        return \App\Actions\Helpers\Media\StoreMediaFromFile::run($this->product, [
            'path'         => $path,
            'originalName' => $name,
            'extension'    => 'png',
            'checksum'     => md5($name.md5_file($path)),
        ], 'products', 'image');
    };

    $stockPhoto    = $storeImage('stock-photo.png');
    $customerImage = $storeImage('customer-image.png');

    $this->tradeUnit->images()->sync([$stockPhoto->id => ['scope' => 'photo', 'group_id' => $this->group->id, 'data' => '{}']]);
    $this->tradeUnit->updateQuietly(['image_id' => $stockPhoto->id, 'front_image_id' => $stockPhoto->id]);

    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Own Pictures Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);
    $bundleProduct = $bundle->bundleable;

    \App\Actions\Catalogue\Product\CloneProductImagesFromTradeUnits::run($bundleProduct->refresh());
    expect($bundleProduct->refresh()->is_single_trade_unit)->toBeTrue()
        ->and($bundleProduct->images()->pluck('media.id')->all())->toBe([$stockPhoto->id])
        ->and($bundleProduct->image_id)->toBe($stockPhoto->id);

    $bundleProduct->updateQuietly(['left_image_id' => $stockPhoto->id]);
    UpdateBundle::make()->action($bundle, ['images' => [['id' => $stockPhoto->id, 'is_main' => true]]]);
    expect($bundleProduct->refresh()->left_image_id)->toBe($stockPhoto->id)
        ->and($bundleProduct->front_image_id)->toBe($stockPhoto->id);

    $payloadItems = [['bundle_item_id' => $bundle->items()->first()->id, 'quantity' => 1]];

    UpdateBundle::make()->action($bundle, [
        'rrp'          => 16.99,
        'payloadItems' => $payloadItems,
        'images'       => [['id' => $customerImage->id, 'is_main' => true]],
    ]);
    expect($bundleProduct->refresh()->images()->pluck('media.id')->all())->toBe([$customerImage->id])
        ->and($bundleProduct->image_id)->toBe($customerImage->id);

    UpdateBundle::make()->action($bundle->refresh(), ['rrp' => 17.99, 'payloadItems' => $payloadItems]);
    \App\Actions\Catalogue\Product\CloneProductImagesFromTradeUnits::run($bundleProduct->refresh());
    expect($bundleProduct->refresh()->images()->pluck('media.id')->all())->toBe([$customerImage->id])
        ->and($bundleProduct->image_id)->toBe($customerImage->id);

    expect($bundleProduct->front_image_id)->toBeNull()
        ->and($bundleProduct->left_image_id)->toBeNull();

    $tickedAiImage   = $storeImage('ticked-ai.png');
    $untickedAiImage = $storeImage('unticked-ai.png');
    $bundleProduct->images()->attach([$tickedAiImage->id, $untickedAiImage->id], ['scope' => 'images', 'group_id' => $this->group->id, 'data' => '{}']);
    UpdateBundle::make()->action($bundle->refresh(), [
        'images' => [['id' => $customerImage->id, 'is_main' => true], ['id' => $tickedAiImage->id]],
    ]);
    expect($bundleProduct->orderedImages()->pluck('id')->all())->toBe([$customerImage->id, $tickedAiImage->id]);

    UpdateBundle::make()->action($bundle->refresh(), ['images' => [['id' => $customerImage->id, 'is_main' => true]]]);
    $bundleProduct->refresh();

    $bundleProduct->images()->attach($stockPhoto->id, ['scope' => 'photo', 'group_id' => $this->group->id, 'data' => '{}']);
    $copy = \App\Actions\Dropshipping\Bundle\DuplicateBundle::make()->action($bundle->refresh());
    expect($copy->bundleable->images()->pluck('media.id')->sort()->values()->all())->toBe([$stockPhoto->id, $customerImage->id])
        ->and($copy->bundleable->image_id)->toBe($customerImage->id);

    $this->tradeUnit->images()->detach();
    $this->tradeUnit->updateQuietly(['image_id' => null, 'front_image_id' => null]);
});

test('a component swapped for another one moves the bundle portfolio sku to the new component set', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'swapped_component_channel']
    );

    $family = $this->shop->productCategories()
        ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
        ->first();

    $makeComponent = function () use ($family): array {
        $stock = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, \App\Models\Goods\Stock::factory()->definition());
        $product = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, array_merge(
            Product::factory()->definition(),
            [
                'trade_units' => [['id' => $stock->tradeUnits()->firstOrFail()->id, 'quantity' => 1]],
                'price'       => 10,
                'rrp'         => 20,
            ]
        ));

        return [$stock, \App\Actions\Catalogue\Product\UpdateProduct::make()->action($product, ['state' => ProductStateEnum::ACTIVE])];
    };

    [$oldStock, $oldComponent] = $makeComponent();
    [$newStock, $newComponent] = $makeComponent();

    $bundle = StoreBundle::make()->action($channel, [
        'name'     => 'Swapped Component Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $oldComponent->id, 'quantity' => 1],
        ],
    ]);

    $portfolio = \App\Models\Dropshipping\Portfolio::where('bundle_id', $bundle->id)->firstOrFail();

    expect($portfolio->sku)->toContain($oldStock->slug);

    UpdateBundle::make()->action($bundle, [
        'rrp'      => 41.45,
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $newComponent->id, 'quantity' => 1],
        ],
    ]);

    expect($bundle->items()->pluck('item_id')->all())->toEqualCanonicalizing([$this->product->id, $newComponent->id])
        ->and($portfolio->refresh()->sku)->toContain($newStock->slug)
        ->and($portfolio->sku)->not->toContain($oldStock->slug);
});

test('a bundle left holding one piece of a pack is given the whole pack, without touching its price or its sku', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'repair_fewer_trade_units_channel']
    );

    $family = $this->shop->productCategories()
        ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
        ->first();

    $twelvePack = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [['id' => $this->tradeUnit->id, 'quantity' => 12]],
            'price'       => 10,
            'rrp'         => 20,
        ]
    ));

    $bundle = StoreBundle::make()->action($channel, [
        'name'     => 'Bundle Created Before The Pack Was Multiplied',
        'products' => [
            ['product_id' => $twelvePack->id, 'quantity' => 1],
        ],
    ]);

    $bundleProduct = $bundle->bundleable;
    $portfolio     = \App\Models\Dropshipping\Portfolio::where('item_type', 'Product')->where('item_id', $bundleProduct->id)->firstOrFail();
    $priceBefore   = $bundleProduct->price;
    $skuBefore     = $portfolio->sku;

    $holdOnTheBundle = fn (float $quantity) => $bundleProduct->tradeUnits()->updateExistingPivot($this->tradeUnit->id, ['quantity' => $quantity]);
    $heldByTheBundle = fn () => (float) $bundleProduct->tradeUnits()->firstOrFail()->pivot->quantity;
    $repair          = \App\Actions\Maintenance\Dropshipping\RepairBundlesHoldingFewerTradeUnits::make();

    $holdOnTheBundle(1);

    $dryRun = $repair->handle($bundle, true);
    expect($dryRun['outcome'])->toBe('repaired')
        ->and($dryRun['changes'][0]['from'])->toEqual(1.0)
        ->and($dryRun['changes'][0]['to'])->toEqual(12.0)
        ->and($heldByTheBundle())->toEqual(1.0);

    expect($repair->handle($bundle)['outcome'])->toBe('repaired')
        ->and($heldByTheBundle())->toEqual(12.0)
        ->and($bundleProduct->refresh()->price)->toEqual($priceBefore)
        ->and($portfolio->refresh()->sku)->toBe($skuBefore)
        ->and($repair->handle($bundle)['outcome'])->toBe('correct')
        ->and($repair->bundlesQuery($this->shop, $bundleProduct->code)->pluck('id')->all())->toBe([$bundle->id]);

    $holdOnTheBundle(24);

    expect($repair->handle($bundle)['outcome'])->toBe('needs_review')
        ->and($heldByTheBundle())->toEqual(24.0);
});

test('a bundle holding a whole pack where its component is one piece of it can be given back the fraction its items say', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'rederive_fraction_channel']
    );

    $family = $this->shop->productCategories()
        ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
        ->first();

    $this->tradeUnit->update(['is_divisible' => false]);

    $onePieceOfTen = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [['id' => $this->tradeUnit->id, 'quantity' => 0.1]],
            'price'       => 10,
            'rrp'         => 20,
        ]
    ));

    $bundle = StoreBundle::make()->action($channel, [
        'name'     => 'Bundle Of One Piece',
        'products' => [
            ['product_id' => $onePieceOfTen->id, 'quantity' => 1],
        ],
    ]);

    $bundleProduct   = $bundle->bundleable;
    $heldByTheBundle = fn () => (float) $bundleProduct->tradeUnits()->firstOrFail()->pivot->quantity;
    $repair          = \App\Actions\Maintenance\Dropshipping\RepairBundlesHoldingFewerTradeUnits::make();

    $bundleProduct->tradeUnits()->updateExistingPivot($this->tradeUnit->id, ['quantity' => 1]);

    expect($repair->handle($bundle)['outcome'])->toBe('needs_review')
        ->and($heldByTheBundle())->toEqual(1.0);

    $rederived = $repair->handle($bundle, false, true);

    expect($rederived['outcome'])->toBe('repaired')
        ->and($rederived['changes'][0]['to'])->toEqual(0.1)
        ->and($heldByTheBundle())->toEqual(0.1);
});

test('changing what a component is made of reaches the bundles that hold it', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::SHOPIFY)->first(),
        ['reference' => 'component_change_channel']
    );

    $family = $this->shop->productCategories()
        ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
        ->first();

    $stock     = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, \App\Models\Goods\Stock::factory()->definition());
    $tradeUnit = $stock->tradeUnits()->firstOrFail();

    $component = \App\Actions\Catalogue\Product\StoreProduct::make()->action($family, array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 3]],
            'price'       => 10,
            'rrp'         => 20,
        ]
    ));

    $bundle = StoreBundle::make()->action($channel, [
        'name'     => 'Bundle Of A Component That Changes',
        'products' => [
            ['product_id' => $component->id, 'quantity' => 2],
        ],
    ]);

    $bundleProduct   = $bundle->bundleable;
    $portfolio       = \App\Models\Dropshipping\Portfolio::where('bundle_id', $bundle->id)->firstOrFail();
    $priceBefore     = $bundleProduct->price;
    $heldByTheBundle = fn () => (float) $bundleProduct->tradeUnits()->firstOrFail()->pivot->quantity;

    expect($heldByTheBundle())->toEqual(6.0);

    $portfolio->update(['sku' => 'outdated-sku']);

    \App\Actions\Catalogue\Product\UpdateProduct::make()->action($component, [
        'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 5]],
    ]);

    expect($heldByTheBundle())->toEqual(10.0)
        ->and($bundleProduct->refresh()->price)->toEqual($priceBefore)
        ->and($portfolio->refresh()->sku)->toBe($stock->slug.'-x2');

    $portfolio->update(['platform_product_id' => 'listing-of-the-customer', 'sku' => 'sku-the-store-has']);

    \App\Actions\Catalogue\Product\UpdateProduct::make()->action($component, [
        'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 4]],
    ]);

    expect($heldByTheBundle())->toEqual(8.0)
        ->and($portfolio->refresh()->sku)->toBe('sku-the-store-has');
});

test('a bundle line being refunded lists its components with what one piece of each was charged', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Bundle To Refund',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $this->secondProduct->id, 'quantity' => 2],
        ],
    ]);

    $bundleProduct = $bundle->bundleable;
    $componentsValue = $this->product->price + 2 * $this->secondProduct->price;

    $invoiceTransaction = (new \App\Models\Accounting\InvoiceTransaction())->forceFill([
        'model_type' => 'Product',
        'model_id'   => $bundleProduct->id,
        'quantity'   => 2,
        'net_amount' => 180,
    ])->setRelation('model', $bundleProduct);

    $bundleItems = collect((new \App\Http\Resources\Accounting\RefundInProcessTransactionsResource($invoiceTransaction))->bundleItems())->keyBy('code');

    expect($bundleItems)->toHaveCount(2)
        ->and($bundleItems[$this->product->code]['quantity'])->toEqual(2)
        ->and($bundleItems[$this->secondProduct->code]['quantity'])->toEqual(4)
        ->and($bundleItems[$this->secondProduct->code]['net_amount'])->toEqual(round(90 * $this->secondProduct->price / $componentsValue, 2))
        ->and($bundleItems[$this->product->code]['net_amount'] + 2 * $bundleItems[$this->secondProduct->code]['net_amount'])->toEqualWithDelta(90, 0.02);

    $plainLine = (new \App\Models\Accounting\InvoiceTransaction())->forceFill([
        'model_type' => 'Product',
        'quantity'   => 1,
        'net_amount' => 50,
    ])->setRelation('model', $this->secondProduct);

    expect((new \App\Http\Resources\Accounting\RefundInProcessTransactionsResource($plainLine))->bundleItems())->toBe([]);
});

test('a bundle listed in the customer store keeps its products, but its title can still change', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Listed Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $this->secondProduct->id, 'quantity' => 2],
        ],
    ]);

    expect(UpdateBundle::make()->componentsAreLocked($bundle))->toBeFalse();

    $portfolio = Portfolio::where('bundle_id', $bundle->id)->firstOrFail();
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/1', 'sku' => 'sku-the-store-has']);
    $skuBefore = $portfolio->sku;

    $sameProducts = [
        ['product_id' => $this->secondProduct->id, 'quantity' => 2],
        ['product_id' => $this->product->id, 'quantity' => 1],
    ];

    UpdateBundle::make()->action($bundle, ['name' => 'Listed Bundle Renamed', 'products' => $sameProducts]);

    expect($bundle->bundleable->refresh()->name)->toBe('Listed Bundle Renamed')
        ->and(UpdateBundle::make()->componentsAreLocked($bundle))->toBeTrue();

    expect(fn () => UpdateBundle::make()->action($bundle, ['products' => [['product_id' => $this->product->id, 'quantity' => 1]]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $bundleItem = $bundle->items()->where('item_id', $this->secondProduct->id)->firstOrFail();
    expect(fn () => UpdateBundle::make()->action($bundle, ['payloadItems' => [['bundle_item_id' => $bundleItem->id, 'quantity' => 3]]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect($bundle->items()->count())->toBe(2)
        ->and((float) $bundleItem->refresh()->quantity)->toEqual(2.0)
        ->and($portfolio->refresh()->sku)->toBe($skuBefore);
});

test('a bundle that has been ordered keeps its products even when it is not listed anywhere, but one only in a basket does not', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Ordered Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($this->customer, [
        'reference'        => 'bundle-lock-'.$bundle->id,
        'date'             => date('Y-m-d'),
        'customer_id'      => $this->customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $bundle->bundleable->historicAsset, ['quantity_ordered' => 1]);

    $transaction->update(['state' => \App\Enums\Ordering\Transaction\TransactionStateEnum::CREATING]);
    expect(UpdateBundle::make()->componentsAreLocked($bundle))->toBeFalse();

    $transaction->update(['state' => \App\Enums\Ordering\Transaction\TransactionStateEnum::SUBMITTED]);
    expect(UpdateBundle::make()->componentsAreLocked($bundle))->toBeTrue();

    expect(fn () => UpdateBundle::make()->action($bundle, ['products' => [['product_id' => $this->secondProduct->id, 'quantity' => 1]]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('duplicating a bundle makes an unlisted copy with the same products and pictures that can be changed', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'        => 'Bundle To Duplicate',
        'description' => 'What is inside',
        'rrp'         => 99,
        'products'    => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $this->secondProduct->id, 'quantity' => 2],
        ],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'bundle').'.png';
    imagepng(imagecreatetruecolor(2, 2), $path);
    $media = \App\Actions\Helpers\Media\StoreMediaFromFile::run($this->product, [
        'path'         => $path,
        'originalName' => 'duplicate-bundle.png',
        'extension'    => 'png',
        'checksum'     => md5('duplicate-bundle'.md5_file($path)),
    ], 'products', 'image');
    UpdateBundle::make()->action($bundle, ['images' => [['id' => $media->id, 'is_main' => true]]]);
    Portfolio::where('bundle_id', $bundle->id)->update(['platform_product_id' => 'gid://shopify/Product/2']);

    $copy = \App\Actions\Dropshipping\Bundle\DuplicateBundle::make()->action($bundle);

    $quantities = fn (Bundle $bundle) => $bundle->items()->pluck('quantity', 'item_id')->map(fn ($quantity) => (float) $quantity)->sortKeys()->all();

    expect($copy->id)->not->toBe($bundle->id)
        ->and($copy->bundleable_id)->not->toBe($bundle->bundleable_id)
        ->and($copy->bundleable->name)->toBe('Bundle To Duplicate')
        ->and((float) $copy->bundleable->rrp)->toEqual(99.0)
        ->and($copy->bundleable->image_id)->toBe($media->id)
        ->and($quantities($copy))->toBe($quantities($bundle))
        ->and(Portfolio::where('bundle_id', $copy->id)->firstOrFail()->platform_product_id)->toBeNull()
        ->and(UpdateBundle::make()->componentsAreLocked($copy))->toBeFalse();

    UpdateBundle::make()->action($copy, ['products' => [['product_id' => $this->product->id, 'quantity' => 3]]]);

    expect($quantities($copy))->toBe([$this->product->id => 3.0])
        ->and($quantities($bundle))->toBe([$this->product->id => 1.0, $this->secondProduct->id => 2.0]);
});

test('the bundle page data says whether its products are locked', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Resource Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);

    expect(\App\Http\Resources\CRM\BundleResource::make($bundle)->resolve())
        ->toHaveKey('components_locked', false);

    Portfolio::where('bundle_id', $bundle->id)->firstOrFail()->update(['platform_product_id' => 'gid://shopify/Product/2']);

    expect(\App\Http\Resources\CRM\BundleResource::make($bundle)->resolve())
        ->toHaveKey('components_locked', true);
});

test('an rrp changed on a listed ebay bundle becomes its portfolio price and is sent to ebay with the price', function () {
    $ebayChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::EBAY)->first(),
        ['reference' => 'bundle_test_ebay_channel']
    );

    $bundle = StoreBundle::make()->action($ebayChannel, [
        'name'     => 'eBay Bundle',
        'rrp'      => 11.5,
        'products' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ]);

    $portfolio = Portfolio::where('bundle_id', $bundle->id)->firstOrFail();
    $portfolio->update(['platform_product_id' => '360483695011', 'platform_status' => true]);

    \App\Actions\Dropshipping\Ebay\Product\UpdateEbayOffer::mock()
        ->shouldReceive('handle')
        ->once()
        ->withArgs(fn (Portfolio $sentPortfolio, bool $withTitle, bool $withPrice) => $withPrice && (float) $sentPortfolio->customer_price === 16.99)
        ->andReturnNull();

    UpdateBundle::make()->action($bundle, ['rrp' => 16.99]);

    $portfolio->refresh();
    expect((float) $bundle->bundleable->refresh()->rrp)->toEqual(16.99)
        ->and((float) $portfolio->customer_price)->toEqual(16.99)
        ->and((float) $portfolio->selling_price)->toEqual(16.99);
});

test('renaming a listed shopify bundle keeps the price the merchant set in the store, and a new rrp is sent (MER-39)', function () {
    $products = [['product_id' => $this->product->id, 'quantity' => 1]];
    $bundle   = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Soap Gift Set',
        'rrp'      => 21.6,
        'products' => $products,
    ]);

    $portfolio = Portfolio::where('bundle_id', $bundle->id)->firstOrFail();
    $portfolio->update(['platform_product_id' => 'gid://shopify/Product/7390', 'platform_status' => true, 'customer_price' => 24.99]);

    \App\Actions\Dropshipping\Shopify\Product\UpdateShopifyProduct::mock()->shouldReceive('handle')->andReturn([true, '']);
    \App\Actions\Dropshipping\Shopify\Product\UpdateShopifyProductVariant::mock()
        ->shouldReceive('handle')
        ->once()
        ->withArgs(fn (Portfolio $sentPortfolio) => (float) $sentPortfolio->customer_price === 19.99)
        ->andReturn([true, '']);

    UpdateBundle::make()->action($bundle, ['name' => 'Fruit Gift Set', 'rrp' => 21.6, 'products' => $products]);

    expect((float) $portfolio->refresh()->customer_price)->toEqual(24.99)
        ->and($portfolio->customer_product_name)->toBe('Fruit Gift Set');

    UpdateBundle::make()->action($bundle->refresh(), ['name' => 'Fruit Gift Set', 'rrp' => 19.99, 'products' => $products]);

    expect((float) $portfolio->refresh()->customer_price)->toEqual(19.99);
});

test('saving a bundle whose ebay listing is a draft updates the draft without publishing it', function () {
    $ebayChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::EBAY)->first(),
        ['reference' => 'bundle_test_ebay_draft_channel']
    );

    $bundle = StoreBundle::make()->action($ebayChannel, [
        'name'     => 'eBay Draft Bundle',
        'rrp'      => 11.5,
        'products' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ]);

    $portfolio = Portfolio::where('bundle_id', $bundle->id)->firstOrFail();
    $portfolio->update(['platform_product_id' => '360483695012', 'platform_status' => false, 'data' => ['is_platform_draft' => true]]);

    \App\Actions\Dropshipping\Ebay\Product\UpdateEbayOffer::mock()
        ->shouldReceive('handle')
        ->once()
        ->withArgs(fn (Portfolio $sentPortfolio, bool $withTitle, bool $withPrice) => $withTitle && $withPrice && (float) $sentPortfolio->customer_price === 16.99)
        ->andReturnNull();
    \App\Actions\Retina\Ebay\PublishRetinaEbayPortfolio::mock()->shouldNotReceive('handle');

    UpdateBundle::make()->action($bundle, ['name' => 'eBay Draft Bundle Renamed', 'rrp' => 16.99]);

    $portfolio->refresh();
    expect($portfolio->data['is_platform_draft'])->toBeTrue()
        ->and($portfolio->customer_product_name)->toBe('eBay Draft Bundle Renamed')
        ->and((float) $portfolio->customer_price)->toEqual(16.99);
});

test('a bundle is copied to another channel of the customer as an unlisted bundle there', function () {
    $otherChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::EBAY)->first(),
        ['reference' => 'bundle_test_copy_target_channel']
    );

    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Bundle To Copy',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $this->secondProduct->id, 'quantity' => 2],
        ],
    ]);
    Portfolio::where('bundle_id', $bundle->id)->update(['platform_product_id' => 'gid://shopify/Product/3']);

    $copy = \App\Actions\Dropshipping\Bundle\DuplicateBundle::make()->action($bundle, $otherChannel);

    $copyPortfolio = Portfolio::where('bundle_id', $copy->id)->firstOrFail();

    expect($copy->customer_sales_channel_id)->toBe($otherChannel->id)
        ->and($copyPortfolio->customer_sales_channel_id)->toBe($otherChannel->id)
        ->and($copyPortfolio->platform_product_id)->toBeNull()
        ->and($copy->bundleable->name)->toBe('Bundle To Copy')
        ->and($copy->items()->pluck('quantity', 'item_id')->map(fn ($quantity) => (float) $quantity)->sortKeys()->all())
        ->toBe([$this->product->id => 1.0, $this->secondProduct->id => 2.0])
        ->and($bundle->refresh()->customer_sales_channel_id)->toBe($this->customerSalesChannel->id);
});

test('my products badge counts the channel products still listed after a bundle is deleted', function () {
    $channel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first(),
        ['reference' => 'badge_after_deleted_bundle_channel']
    );

    $bundle = StoreBundle::make()->action($channel, [
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);
    DeleteBundle::make()->handle($bundle);
    \App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios::run($channel);

    $channel->refresh();
    $badge = \App\Actions\Retina\UI\Layout\GetRetinaDropshippingCustomerSalesChannelNavigation::run($channel)['portfolios']['right_label']['number'];

    expect($channel->portfolios()->where('status', false)->exists())->toBeTrue()
        ->and($badge)->toBe($channel->portfolios()->where('status', true)->count());
});

test('every picture uploaded to a bundle at once comes back to the screen', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'name'     => 'Several Pictures Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);

    $upload = \App\Actions\Retina\Dropshipping\Bundle\UploadRetinaBundleProductImages::make();
    $medias = $upload->handle($bundle->bundleable, ['images' => [
        \Illuminate\Http\UploadedFile::fake()->image('one.png', 2, 2),
        \Illuminate\Http\UploadedFile::fake()->image('two.png', 3, 3),
        \Illuminate\Http\UploadedFile::fake()->image('three.png', 4, 4),
    ]]);
    $response = $upload->jsonResponse($medias)->response()->getData(true);
    $attached = $bundle->bundleable->images()->wherePivot('scope', 'image')->pluck('media.id')->sort()->values()->all();

    expect($attached)->toHaveCount(3)
        ->and(collect($response['images'])->pluck('id')->sort()->values()->all())->toBe($attached)
        ->and($response['data']['id'])->toBe($medias[0]->id)
        ->and($response['images'][2]['source'])->toHaveKey('original');
});

test('a bundle never takes the barcode of the product it holds, and one it already has is not cleared (PRE-153)', function (int $quantity) {
    $barcode = '5060000153153';
    $this->tradeUnit->updateQuietly(['barcode' => $barcode]);
    $hydrator = \App\Actions\Catalogue\Product\Hydrators\ProductHydrateBarcodeFromTradeUnit::make();

    $single = Product::findOrFail($this->secondProduct->id);
    $hydrator->handle($single);

    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'products' => [
            ['product_id' => $single->id, 'quantity' => $quantity],
        ],
    ]);
    $bundleProduct = Product::findOrFail($bundle->bundleable_id);
    $hydrator->handle($bundleProduct);
    $portfolio = Portfolio::where('bundle_id', $bundle->id)->firstOrFail();

    expect($single->refresh()->barcode)->toBe($barcode)
        ->and($bundleProduct->refresh()->is_bundle)->toBeTrue()
        ->and($bundleProduct->is_single_trade_unit)->toBeTrue()
        ->and($bundleProduct->barcode)->toBeNull()
        ->and($portfolio->barcode)->toBeNull();

    $bundleProduct->updateQuietly(['barcode' => '5060000153160']);
    $portfolio->updateQuietly(['barcode' => '5060000153160']);
    $hydrator->handle($bundleProduct->refresh());

    expect($bundleProduct->refresh()->barcode)->toBe('5060000153160')
        ->and($portfolio->refresh()->barcode)->toBe('5060000153160');
})->with([1, 10]);

test('a bundle of several of one product does not take the dimensions of one, and ones it already has are not cleared', function (int $quantity, bool $takesDimensions) {
    $dimensions = ['type' => 'rectangular', 'units' => 'cm', 'l' => 0.2, 'w' => 0.1, 'h' => 0.05];
    $this->tradeUnit->updateQuietly(['marketing_dimensions' => $dimensions]);
    $hydrator = \App\Actions\Catalogue\Product\Hydrators\ProductHydrateMarketingDimensionFromTradeUnits::make();

    $single = Product::findOrFail($this->secondProduct->id);
    $hydrator->handle($single);

    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'products' => [
            ['product_id' => $single->id, 'quantity' => $quantity],
        ],
    ]);
    $bundleProduct = Product::findOrFail($bundle->bundleable_id);
    $hydrator->handle($bundleProduct);

    expect($single->refresh()->marketing_dimensions)->toEqual($dimensions)
        ->and($bundleProduct->refresh()->is_bundle)->toBeTrue()
        ->and($bundleProduct->is_single_trade_unit)->toBeTrue()
        ->and($bundleProduct->marketing_dimensions)->toEqual($takesDimensions ? $dimensions : []);

    if (!$takesDimensions) {
        $ownDimensions = ['type' => 'rectangular', 'units' => 'cm', 'l' => 0.5, 'w' => 0.4, 'h' => 0.3];
        $bundleProduct->updateQuietly(['marketing_dimensions' => $ownDimensions]);
        $hydrator->handle($bundleProduct->refresh());

        expect($bundleProduct->refresh()->marketing_dimensions)->toEqual($ownDimensions);
    }

    $several = Product::findOrFail($this->secondProduct->id);
    $several->tradeUnits()->updateExistingPivot($this->tradeUnit->id, ['quantity' => 10]);
    $several->updateQuietly(['marketing_dimensions' => []]);
    $hydrator->handle($several->refresh());

    expect($several->refresh()->marketing_dimensions)->toEqual($dimensions);
})->with([
    'one'     => [1, true],
    'several' => [10, false],
]);

test('saving a bundle again keeps its units, its unit and the weight of everything in it', function (int $quantity, int $otherQuantity) {
    $this->tradeUnit->updateQuietly(['marketing_weight' => 120]);
    $products    = [['product_id' => $this->secondProduct->id, 'quantity' => $quantity]];
    $weightOfAll = 120 * $quantity;

    if ($otherQuantity > 0) {
        $otherTradeUnit = \App\Actions\Goods\Stock\StoreStock::make()
            ->action($this->group, \App\Models\Goods\Stock::factory()->definition())
            ->tradeUnits()->firstOrFail();
        $otherTradeUnit->updateQuietly(['marketing_weight' => 70]);

        $otherProduct = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->secondProduct->family, array_merge(
            Product::factory()->definition(),
            ['trade_units' => [['id' => $otherTradeUnit->id, 'quantity' => 1]], 'price' => 10, 'rrp' => 20]
        ));

        $products[]  = ['product_id' => $otherProduct->id, 'quantity' => $otherQuantity];
        $weightOfAll += 70 * $otherQuantity;
    }

    $bundle        = StoreBundle::make()->action($this->customerSalesChannel, ['products' => $products]);
    $bundleProduct = Product::findOrFail($bundle->bundleable_id);

    expect((float) $bundleProduct->units)->toEqual(1.0)
        ->and($bundleProduct->unit)->toBe('BUNDLE')
        ->and($bundleProduct->marketing_weight)->toBe($weightOfAll);

    UpdateBundle::make()->action($bundle, ['name' => 'Saved Again', 'products' => $products]);

    $bundleProduct = Product::findOrFail($bundle->bundleable_id);

    expect((float) $bundleProduct->units)->toEqual(1.0)
        ->and($bundleProduct->unit)->toBe('BUNDLE')
        ->and($bundleProduct->marketing_weight)->toBe($weightOfAll);
})->with([
    'several of one product'            => [5, 0],
    'the same number of two products'   => [2, 2],
    'different numbers of two products' => [2, 3],
]);

test('a new title on an ordered bundle of several does not change how many are picked for that order', function () {
    $tradeUnit = \App\Actions\Goods\Stock\StoreStock::make()
        ->action($this->group, \App\Models\Goods\Stock::factory()->definition())
        ->tradeUnits()->firstOrFail();

    $component = \App\Actions\Catalogue\Product\StoreProduct::make()->action($this->secondProduct->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]], 'price' => 10, 'rrp' => 20]
    ));

    $products = [['product_id' => $component->id, 'quantity' => 5]];
    $bundle   = StoreBundle::make()->action($this->customerSalesChannel, ['products' => $products]);

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($this->customer, [
        'reference'        => 'bundle-pick-'.$bundle->id,
        'date'             => date('Y-m-d'),
        'customer_id'      => $this->customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $bundle->bundleable->historicAsset, ['quantity_ordered' => 1]);
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED]);
    $transaction->update(['state' => \App\Enums\Ordering\Transaction\TransactionStateEnum::SUBMITTED]);

    $quantityToPick = function () use ($transaction, $bundle) {
        $deliveryNoteItem = new \App\Models\Dispatching\DeliveryNoteItem();
        $deliveryNoteItem->setRelation('transaction', \App\Models\Ordering\Transaction::findOrFail($transaction->id));

        return \App\Actions\Dispatching\DeliveryNoteItem\SyncDeliveryNoteItemsRequiredPickQuantity::make()
            ->getQuantityRequired(Product::findOrFail($bundle->bundleable_id)->orgStocks()->firstOrFail(), $deliveryNoteItem);
    };

    $toPickWhenOrdered = $quantityToPick();

    expect($toPickWhenOrdered)->toBeGreaterThan(0)
        ->and(UpdateBundle::make()->componentsAreLocked($bundle))->toBeTrue();

    UpdateBundle::make()->action($bundle, ['name' => 'New Title', 'products' => $products]);

    expect($quantityToPick())->toEqual($toPickWhenOrdered);
});

test('renaming a listed Wix bundle sends the new name, and leaves the merchant\'s Wix description alone (PRE-171)', function () {
    $wixChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::WIX)->first(),
        []
    );
    $bundle = StoreBundle::make()->action($wixChannel, [
        'name'     => 'Wix Bundle',
        'products' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ]);
    Portfolio::where('bundle_id', $bundle->id)->firstOrFail()->update(['platform_product_id' => 'wix-product']);

    UpdateWixProduct::shouldRun()->once()->withArgs(fn ($portfolio, $withName, $withDescription) => $withName && !$withDescription);

    UpdateBundle::make()->action($bundle, ['name' => 'Wix Bundle Renamed']);

    expect(Portfolio::where('bundle_id', $bundle->id)->first()->customer_product_name)->toBe('Wix Bundle Renamed');
});

test('a bundle is priced from its products, whatever price the request carries (PRE-205)', function () {
    $bundle = StoreBundle::make()->action($this->customerSalesChannel, [
        'price'    => round($this->secondProduct->price * 0.9, 2),
        'products' => [
            ['product_id' => $this->secondProduct->id, 'quantity' => 8],
        ],
    ]);

    expect((float) $bundle->bundleable->price)->toEqual(round(8 * $this->secondProduct->price * (1 - Bundle::discountPercentage($this->shop) / 100), 2))
        ->and((float) $bundle->bundleable->rrp)->toEqual(round(8 * $this->secondProduct->rrp, 2));

    $wizardBundle = \App\Actions\Retina\Dropshipping\Bundle\StoreOrUpdateRetinaBundle::make()->handle($this->customerSalesChannel, [
        'rrp'      => $this->secondProduct->rrp,
        'products' => [
            ['product_id' => $this->secondProduct->id, 'quantity' => 8],
        ],
    ]);

    expect((float) $wizardBundle->bundleable->rrp)->toEqual(round(8 * $this->secondProduct->rrp, 2));
});

test('a bundle of another channel cannot be changed through store or update', function () {
    $otherChannel = StoreCustomerSalesChannel::make()->action(
        $this->customer,
        $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first(),
        ['reference' => 'bundle_of_another_channel']
    );

    $bundle = StoreBundle::make()->action($otherChannel, [
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
        ],
    ]);

    expect(fn () => StoreOrUpdateBundle::make()->action($this->customerSalesChannel, ['id' => $bundle->id, 'name' => 'Not Mine']))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

test('cloning a channel gives the other channel its own copy of each bundle on its My Bundles tab, once (PRE-203)', function () {
    $manual = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first();
    $from   = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_clone_from']);
    $to     = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_clone_to']);

    $bundle = StoreBundle::make()->action($from, [
        'name'     => 'Cloned Bundle',
        'products' => [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $this->secondProduct->id, 'quantity' => 2],
        ],
    ]);
    $stoppedBundle = StoreBundle::make()->action($from, [
        'products' => [['product_id' => $this->product->id, 'quantity' => 3]],
    ]);
    DeleteBundle::make()->handle($stoppedBundle);
    \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($from, $this->secondProduct, []);

    \App\Actions\Dropshipping\Aiku\CloneFromChannelToChannel::run($from, $to);
    \App\Actions\Dropshipping\Aiku\CloneFromChannelToChannel::run($from, $to);

    $copy          = $to->bundles()->sole();
    $copyPortfolio = $to->portfolios()->where('is_bundle', true)->sole();

    expect($copy->id)->not->toBe($bundle->id)
        ->and($copy->bundleable_id)->not->toBe($bundle->bundleable_id)
        ->and($copy->bundleable->name)->toBe('Cloned Bundle')
        ->and($copy->items()->pluck('quantity', 'item_id')->map(fn ($quantity) => (float) $quantity)->sortKeys()->all())
        ->toBe([$this->product->id => 1.0, $this->secondProduct->id => 2.0])
        ->and($copyPortfolio->bundle_id)->toBe($copy->id)
        ->and($copyPortfolio->item_id)->toBe($copy->bundleable_id)
        ->and($to->portfolios()->whereIn('item_id', [$bundle->bundleable_id, $stoppedBundle->bundleable_id])->exists())->toBeFalse()
        ->and($to->portfolios()->where('item_id', $this->secondProduct->id)->where('is_bundle', false)->exists())->toBeTrue()
        ->and($bundle->refresh()->customer_sales_channel_id)->toBe($from->id)
        ->and(Portfolio::where('bundle_id', $bundle->id)->sole()->customer_sales_channel_id)->toBe($from->id);
});

test('a bundle already cloned as a plain product keeps its store link and sku when repaired into the channel\'s own bundle (PRE-203)', function () {
    $manual = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first();
    $from   = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_repair_from']);
    $to     = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_repair_to']);

    $bundle = StoreBundle::make()->action($from, [
        'name'     => 'Bundle Cloned Before The Fix',
        'products' => [['product_id' => $this->product->id, 'quantity' => 2]],
    ]);
    Product::whereKey($bundle->bundleable_id)->update(['is_bundle' => false]);
    $plainPortfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($to, Product::findOrFail($bundle->bundleable_id), []);
    Product::whereKey($bundle->bundleable_id)->update(['is_bundle' => true]);
    $plainPortfolio->update(['platform_product_id' => 'woo-7684', 'sku' => 'listed-sku-x2']);

    $repair = \App\Actions\Maintenance\Dropshipping\RepairBundlePortfoliosOnOtherChannels::make();

    expect($repair->handle($to->id, dryRun: true)['copied'])->toHaveCount(1)
        ->and($to->bundles()->exists())->toBeFalse();

    $result = $repair->handle($to->id);

    $copy = $to->bundles()->sole();
    $plainPortfolio->refresh();

    expect($result['copied'][0]['copy'])->toBe($copy->id)
        ->and($result['copied'][0]['listed'])->toBeTrue()
        ->and($to->portfolios()->count())->toBe(1)
        ->and($plainPortfolio->is_bundle)->toBeTrue()
        ->and($plainPortfolio->bundle_id)->toBe($copy->id)
        ->and($plainPortfolio->item_id)->toBe($copy->bundleable_id)
        ->and($plainPortfolio->platform_product_id)->toBe('woo-7684')
        ->and($plainPortfolio->sku)->toBe('listed-sku-x2')
        ->and(UpdateBundle::make()->componentsAreLocked($copy))->toBeTrue()
        ->and($repair->handle($to->id)['copied'])->toBeEmpty();

    DeleteBundle::make()->handle($bundle);

    expect($plainPortfolio->refresh()->status)->toBeTrue()
        ->and($plainPortfolio->platform_product_id)->toBe('woo-7684');
});

test('adding another channel\'s bundle to a channel, by api, csv or the catalogue, gives that channel its own copy with what was asked for (PRE-203)', function () {
    $manual = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first();
    $from   = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_add_from']);
    $to     = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_add_to']);

    $bundle = StoreBundle::make()->action($from, [
        'name'     => 'Bundle Added Elsewhere',
        'products' => [['product_id' => $this->product->id, 'quantity' => 2]],
    ]);

    $portfolio = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($to, $bundle->bundleable, ['platform_product_id' => 'store-product-9']);
    $again     = \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($to, $bundle->bundleable->refresh(), []);

    $copy = $to->bundles()->sole();

    expect($portfolio->is_bundle)->toBeTrue()
        ->and($portfolio->bundle_id)->toBe($copy->id)
        ->and($portfolio->item_id)->toBe($copy->bundleable_id)
        ->and($portfolio->customer_sales_channel_id)->toBe($to->id)
        ->and($portfolio->platform_product_id)->toBe('store-product-9')
        ->and($again->id)->toBe($portfolio->id)
        ->and($to->portfolios()->count())->toBe(1)
        ->and(Portfolio::where('bundle_id', $bundle->id)->sole()->customer_sales_channel_id)->toBe($from->id);
});

test('a stopped bundle cannot be added to another channel (PRE-203)', function () {
    $manual = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first();
    $from   = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_stopped_from']);
    $to     = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_stopped_to']);

    $bundle = StoreBundle::make()->action($from, [
        'products' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ]);
    DeleteBundle::make()->handle($bundle);

    expect(fn () => \App\Actions\Dropshipping\Portfolio\StorePortfolio::make()->action($to, $bundle->bundleable->refresh(), []))
        ->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($to->portfolios()->exists())->toBeFalse()
        ->and($to->bundles()->exists())->toBeFalse();
});

test('importing another channel\'s bundle code by csv gives the channel its own copy, and a stopped one says so (PRE-203)', function () {
    $manual = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->first();
    $from   = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_csv_from']);
    $to     = StoreCustomerSalesChannel::make()->action($this->customer, $manual, ['reference' => 'pre_203_csv_to']);

    $bundle        = StoreBundle::make()->action($from, ['products' => [['product_id' => $this->product->id, 'quantity' => 2]]]);
    $stoppedBundle = StoreBundle::make()->action($from, ['products' => [['product_id' => $this->product->id, 'quantity' => 3]]]);
    DeleteBundle::make()->handle($stoppedBundle);

    $upload = \App\Models\Helpers\Upload::create([
        'group_id'          => $to->group_id,
        'organisation_id'   => $to->organisation_id,
        'model'             => 'Portfolio',
        'parent_type'       => $to->getMorphClass(),
        'parent_id'         => $to->id,
        'original_filename' => 'test.csv',
        'filename'          => 'test.csv',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);
    $import = new \App\Imports\Dropshipping\CustomerSalesChannelPortfoliosImport($to, $upload);

    $record        = $upload->records()->create(['values' => [], 'status' => \App\Enums\Helpers\Import\UploadRecordStatusEnum::PROCESSING]);
    $stoppedRecord = $upload->records()->create(['values' => [], 'status' => \App\Enums\Helpers\Import\UploadRecordStatusEnum::PROCESSING]);
    $import->storeModel(collect(['sku' => $bundle->bundleable->code]), $record);
    $import->storeModel(collect(['sku' => $stoppedBundle->bundleable->refresh()->code]), $stoppedRecord);

    $copy = $to->bundles()->sole();

    expect($record->refresh()->status)->toBe(\App\Enums\Helpers\Import\UploadRecordStatusEnum::COMPLETE->value)
        ->and($to->portfolios()->sole()->bundle_id)->toBe($copy->id)
        ->and($to->portfolios()->sole()->is_bundle)->toBeTrue()
        ->and($stoppedRecord->refresh()->status)->toBe(\App\Enums\Helpers\Import\UploadRecordStatusEnum::FAILED->value)
        ->and(json_encode($stoppedRecord->errors))->toContain('has been stopped');
});
