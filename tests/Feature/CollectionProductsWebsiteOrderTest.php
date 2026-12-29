<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Collection\AttachModelToCollection;
use App\Actions\Catalogue\Collection\ReorderProductsInCollection;
use App\Actions\Catalogue\Collection\StoreCollection;
use App\Actions\Catalogue\Collection\UI\GetCollectionProductsOrder;
use App\Actions\Catalogue\Product\Json\GetIrisProductsInCollection;
use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Product\StoreProductWebpage;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Masters\MasterCollection\ReorderMasterProductsInMasterCollection;
use App\Actions\Masters\MasterCollection\StoreMasterCollection;
use App\Actions\Masters\MasterCollection\UI\GetMasterCollectionProductsOrder;
use App\Actions\Masters\MasterShop\StoreMasterShop;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    $this->group      = createGroup();
    $this->adminGuest = createAdminGuest($this->group);
    list($this->organisation, $this->user, $this->shop) = createShop();
    actingAs($this->adminGuest->getUser());

    $this->masterShop = StoreMasterShop::make()->action($this->group, [
        'type' => ShopTypeEnum::B2B,
        'code' => 'CP'.substr(uniqid(), -6),
        'name' => 'Collection Order Master Shop',
    ]);

    $shopSettings = $this->shop->settings ?? [];
    data_set($shopSettings, 'catalog.collection_product_order_follow_master', true);
    $this->shop->updateQuietly([
        'master_shop_id' => $this->masterShop->id,
        'settings'       => $shopSettings,
    ]);

    $this->masterCollection = StoreMasterCollection::make()->action($this->masterShop, [
        'code' => 'CPC'.substr(uniqid(), -6),
        'name' => 'new arrivals',
    ], createChildren: false);

    $this->collection = StoreCollection::make()->action($this->shop, [
        'code'        => 'CPS'.substr(uniqid(), -6),
        'name'        => 'new arrivals',
        'description' => 'new arrivals',
    ]);
    $this->collection->updateQuietly(['master_collection_id' => $this->masterCollection->id]);

    list(, $firstProduct) = createProduct($this->shop);
    $this->family    = $firstProduct->family;
    $this->tradeUnit = $firstProduct->tradeUnits->first();

    $this->storeProductInCollection = function (string $createdAt): Product {
        $product = StoreProduct::make()->action($this->family, array_merge(
            Product::factory()->definition(),
            ['trade_units' => [['id' => $this->tradeUnit->id, 'quantity' => 1]], 'price' => 10]
        ));

        $code          = 'CPM-'.Str::upper(Str::random(8));
        $masterAssetId = DB::table('master_assets')->insertGetId([
            'group_id'       => $this->group->id,
            'master_shop_id' => $this->masterShop->id,
            'type'           => 'product',
            'slug'           => Str::lower($code),
            'code'           => $code,
            'units'          => 1,
            'data'           => '{}',
            'created_at'     => $createdAt,
            'updated_at'     => $createdAt,
        ]);
        DB::table('master_collection_has_models')->insert([
            'master_collection_id' => $this->masterCollection->id,
            'model_type'           => 'MasterAsset',
            'model_id'             => $masterAssetId,
            'type'                 => 'direct',
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);

        DB::table('products')->where('id', $product->id)->update([
            'master_product_id' => $masterAssetId,
            'state'             => ProductStateEnum::ACTIVE->value,
            'is_for_sale'       => true,
            'created_at'        => $createdAt,
        ]);
        $product->refresh();

        AttachModelToCollection::make()->action($this->collection, $product);

        return $product;
    };

    $this->products = collect([
        ($this->storeProductInCollection)('2026-01-01 10:00:00'),
        ($this->storeProductInCollection)('2026-02-01 10:00:00'),
        ($this->storeProductInCollection)('2026-03-01 10:00:00'),
    ]);

    $this->positionsInCollection = fn (Collection $collection) => DB::table('collection_has_models')
        ->where('collection_id', $collection->id)
        ->where('model_type', 'Product')
        ->whereIn('model_id', $this->products->pluck('id'))
        ->pluck('position', 'model_id')
        ->map(fn ($position) => $position === null ? null : (int) $position)
        ->all();
});

test('the master collection product order cascades to the shop collections following it', function () {
    [$oldest, $middle, $newest] = $this->products->all();

    ReorderMasterProductsInMasterCollection::make()->action($this->masterCollection, [
        'master_products' => [$middle->master_product_id, $oldest->master_product_id],
    ]);

    expect(($this->positionsInCollection)($this->collection))->toEqual([
        $oldest->id => 2,
        $middle->id => 1,
        $newest->id => null,
    ]);

    $masterOrder = GetMasterCollectionProductsOrder::make()->getMasterProducts($this->masterCollection)->pluck('id')->all();
    expect($masterOrder)->toBe([$middle->master_product_id, $oldest->master_product_id, $newest->master_product_id]);

    $shopOrder = GetCollectionProductsOrder::run($this->collection->fresh(), true);
    expect($shopOrder['follows_master'])->toBeTrue()
        ->and($shopOrder['editable'])->toBeFalse()
        ->and(collect($shopOrder['data']->resolve())->pluck('id')->all())->toBe([$middle->id, $oldest->id, $newest->id]);

    ReorderProductsInCollection::make()->action($this->collection->fresh(), ['products' => [$newest->id]]);
})->throws(HttpException::class);

test('a product joining a following collection takes its master position', function () {
    ReorderMasterProductsInMasterCollection::make()->action($this->masterCollection, [
        'master_products' => $this->products->reverse()->pluck('master_product_id')->values()->all(),
    ]);

    $newest = $this->products->last();
    DB::table('collection_has_models')
        ->where('collection_id', $this->collection->id)
        ->where('model_type', 'Product')
        ->where('model_id', $newest->id)
        ->delete();

    AttachModelToCollection::make()->action($this->collection->fresh(), $newest);

    expect(($this->positionsInCollection)($this->collection)[$newest->id])->toBe(1);
});

test('a shop that orders its own collection products is left alone by the master and gets its master order back when it follows again', function () {
    [$oldest, $middle, $newest] = $this->products->all();

    UpdateShop::make()->action($this->shop, ['collection_product_order_follow_master' => false]);
    $this->collection->refresh();

    ReorderProductsInCollection::make()->action($this->collection, ['products' => [$oldest->id]]);
    ReorderMasterProductsInMasterCollection::make()->action($this->masterCollection, [
        'master_products' => [$newest->master_product_id],
    ]);

    expect(($this->positionsInCollection)($this->collection))->toEqual([
        $oldest->id => 1,
        $middle->id => null,
        $newest->id => null,
    ]);

    $shopOrder = GetCollectionProductsOrder::run($this->collection->fresh(), true);
    expect($shopOrder['editable'])->toBeTrue()
        ->and($shopOrder['follows_master'])->toBeFalse();

    UpdateShop::make()->action($this->shop->fresh(), ['collection_product_order_follow_master' => true]);

    expect(($this->positionsInCollection)($this->collection))->toEqual([
        $oldest->id => null,
        $middle->id => null,
        $newest->id => 1,
    ]);
});

test('a collection order only takes products of that collection', function () {
    UpdateShop::make()->action($this->shop, ['collection_product_order_follow_master' => false]);

    $outsider = StoreProduct::make()->action($this->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $this->tradeUnit->id, 'quantity' => 1]], 'price' => 10]
    ));

    ReorderProductsInCollection::make()->action($this->collection->fresh(), ['products' => [$outsider->id]]);
})->throws(ValidationException::class);

test('a master collection order only takes master products of that master collection', function () {
    $outsiderId = DB::table('master_assets')->insertGetId([
        'group_id'   => $this->group->id,
        'type'       => 'product',
        'slug'       => 'cpo-'.Str::lower(Str::random(8)),
        'code'       => 'CPO-'.Str::upper(Str::random(8)),
        'units'      => 1,
        'data'       => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ReorderMasterProductsInMasterCollection::make()->action($this->masterCollection, ['master_products' => [$outsiderId]]);
})->throws(ValidationException::class);

test('the collection webpage lists the hand picked products first, then the rest newest first', function () {
    [$oldest, $middle, $newest] = $this->products->all();

    createWebsite($this->shop);
    foreach ($this->products as $product) {
        $webpage = StoreProductWebpage::make()->action($product);
        DB::table('webpages')->where('id', $webpage->id)->update(['state' => 'live']);
        DB::table('products')->where('id', $product->id)->update(['webpage_id' => $webpage->id]);
    }

    ReorderMasterProductsInMasterCollection::make()->action($this->masterCollection, [
        'master_products' => [$oldest->master_product_id],
    ]);

    $listed = collect(GetIrisProductsInCollection::make()->handle($this->collection->fresh())->items())->pluck('id')->all();
    expect($listed)->toBe([$oldest->id, $newest->id, $middle->id]);

    request()->query->set('sort', 'created_at');
    $oldestFirst = collect(GetIrisProductsInCollection::make()->handle($this->collection->fresh())->items())->pluck('id')->all();
    request()->query->remove('sort');

    expect($oldestFirst)->toBe([$oldest->id, $middle->id, $newest->id]);
});
