<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Collection\AttachModelToCollection;
use App\Actions\Catalogue\Collection\ReorderFamiliesInCollection;
use App\Actions\Catalogue\Collection\StoreCollection;
use App\Actions\Catalogue\Collection\UI\GetCollectionFamiliesOrder;
use App\Actions\Catalogue\ProductCategory\StoreProductCategory;
use App\Actions\Catalogue\ProductCategory\StoreProductCategoryWebpage;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Masters\MasterCollection\ReorderMasterFamiliesInMasterCollection;
use App\Actions\Masters\MasterCollection\StoreMasterCollection;
use App\Actions\Masters\MasterCollection\UI\GetMasterCollectionFamiliesOrder;
use App\Actions\Masters\MasterProductCategory\StoreMasterDepartment;
use App\Actions\Masters\MasterProductCategory\StoreMasterFamily;
use App\Actions\Masters\MasterShop\StoreMasterShop;
use App\Actions\Web\WebBlock\Traits\WithFamiliesQuery;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\Webpage;
use Illuminate\Support\Facades\DB;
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
        'code' => 'CF'.substr(uniqid(), -6),
        'name' => 'Collection Families Order Master Shop',
    ]);

    $shopSettings = $this->shop->settings ?? [];
    data_set($shopSettings, 'catalog.collection_product_order_follow_master', true);
    $this->shop->updateQuietly([
        'master_shop_id' => $this->masterShop->id,
        'settings'       => $shopSettings,
    ]);

    $this->masterDepartment = StoreMasterDepartment::make()->action($this->masterShop, [
        'code' => 'CFD-'.uniqid(),
        'name' => 'collection families department',
        'type' => MasterProductCategoryTypeEnum::DEPARTMENT,
    ]);

    $this->masterCollection = StoreMasterCollection::make()->action($this->masterShop, [
        'code' => 'CFC'.substr(uniqid(), -6),
        'name' => 'new arrivals',
    ], createChildren: false);

    $this->collection = StoreCollection::make()->action($this->shop, [
        'code'        => 'CFS'.substr(uniqid(), -6),
        'name'        => 'new arrivals',
        'description' => 'new arrivals',
    ]);
    $this->collection->updateQuietly(['master_collection_id' => $this->masterCollection->id]);

    $this->storeFamilyInCollection = function (string $createdAt): ProductCategory {
        $masterFamily = StoreMasterFamily::make()->action($this->masterDepartment, [
            'code' => 'CFF-'.uniqid(),
            'name' => 'collection family',
            'type' => MasterProductCategoryTypeEnum::FAMILY,
        ]);
        DB::table('master_collection_has_models')->insert([
            'master_collection_id' => $this->masterCollection->id,
            'model_type'           => 'MasterProductCategory',
            'model_id'             => $masterFamily->id,
            'type'                 => 'direct',
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);

        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        data_set($familyData, 'master_product_category_id', $masterFamily->id);
        $family = StoreProductCategory::make()->action($this->shop, $familyData);

        DB::table('product_categories')->where('id', $family->id)->update([
            'state'      => ProductCategoryStateEnum::ACTIVE->value,
            'created_at' => $createdAt,
        ]);
        $family->refresh();
        DB::table('master_product_categories')->where('id', $masterFamily->id)->update(['status' => true]);

        AttachModelToCollection::make()->action($this->collection, $family);

        return $family;
    };

    $this->families = collect([
        ($this->storeFamilyInCollection)('2026-01-01 10:00:00'),
        ($this->storeFamilyInCollection)('2026-02-01 10:00:00'),
        ($this->storeFamilyInCollection)('2026-03-01 10:00:00'),
    ]);

    $this->positionsInCollection = fn (Collection $collection) => DB::table('collection_has_models')
        ->where('collection_id', $collection->id)
        ->where('model_type', 'ProductCategory')
        ->whereIn('model_id', $this->families->pluck('id'))
        ->pluck('position', 'model_id')
        ->map(fn ($position) => $position === null ? null : (int) $position)
        ->all();
});

test('the master collection families order cascades to the shop collections following it', function () {
    [$oldest, $middle, $newest] = $this->families->all();

    ReorderMasterFamiliesInMasterCollection::make()->action($this->masterCollection, [
        'master_families' => [$middle->master_product_category_id, $oldest->master_product_category_id],
    ]);

    expect(($this->positionsInCollection)($this->collection))->toEqual([
        $oldest->id => 2,
        $middle->id => 1,
        $newest->id => null,
    ]);

    $masterOrder = GetMasterCollectionFamiliesOrder::make()->getMasterFamilies($this->masterCollection)->pluck('id')->all();
    expect($masterOrder)->toBe([$middle->master_product_category_id, $oldest->master_product_category_id, $newest->master_product_category_id]);

    $shopOrder = GetCollectionFamiliesOrder::run($this->collection->fresh(), true);
    expect($shopOrder['follows_master'])->toBeTrue()
        ->and($shopOrder['editable'])->toBeFalse()
        ->and(collect($shopOrder['data']->resolve())->pluck('id')->all())->toBe([$middle->id, $oldest->id, $newest->id]);

    ReorderFamiliesInCollection::make()->action($this->collection->fresh(), ['families' => [$newest->id]]);
})->throws(HttpException::class);

test('a family joining a following collection takes its master position', function () {
    ReorderMasterFamiliesInMasterCollection::make()->action($this->masterCollection, [
        'master_families' => $this->families->reverse()->pluck('master_product_category_id')->values()->all(),
    ]);

    $newest = $this->families->last();
    DB::table('collection_has_models')
        ->where('collection_id', $this->collection->id)
        ->where('model_type', 'ProductCategory')
        ->where('model_id', $newest->id)
        ->delete();

    AttachModelToCollection::make()->action($this->collection->fresh(), $newest);

    expect(($this->positionsInCollection)($this->collection)[$newest->id])->toBe(1);
});

test('a shop that orders its own collection families is left alone by the master and gets its master order back when it follows again', function () {
    [$oldest, $middle, $newest] = $this->families->all();

    UpdateShop::make()->action($this->shop, ['collection_product_order_follow_master' => false]);
    $this->collection->refresh();

    ReorderFamiliesInCollection::make()->action($this->collection, ['families' => [$oldest->id]]);
    ReorderMasterFamiliesInMasterCollection::make()->action($this->masterCollection, [
        'master_families' => [$newest->master_product_category_id],
    ]);

    expect(($this->positionsInCollection)($this->collection))->toEqual([
        $oldest->id => 1,
        $middle->id => null,
        $newest->id => null,
    ]);

    $shopOrder = GetCollectionFamiliesOrder::run($this->collection->fresh(), true);
    expect($shopOrder['editable'])->toBeTrue()
        ->and($shopOrder['follows_master'])->toBeFalse();

    UpdateShop::make()->action($this->shop->fresh(), ['collection_product_order_follow_master' => true]);

    expect(($this->positionsInCollection)($this->collection))->toEqual([
        $oldest->id => null,
        $middle->id => null,
        $newest->id => 1,
    ]);
});

test('a collection families order only takes families of that collection', function () {
    UpdateShop::make()->action($this->shop, ['collection_product_order_follow_master' => false]);

    $outsiderData = ProductCategory::factory()->definition();
    data_set($outsiderData, 'type', ProductCategoryTypeEnum::FAMILY->value);
    $outsider = StoreProductCategory::make()->action($this->shop, $outsiderData);

    ReorderFamiliesInCollection::make()->action($this->collection->fresh(), ['families' => [$outsider->id]]);
})->throws(ValidationException::class);

test('a master collection families order only takes master families of that master collection', function () {
    $outsider = StoreMasterFamily::make()->action($this->masterDepartment, [
        'code' => 'CFO-'.uniqid(),
        'name' => 'outsider family',
        'type' => MasterProductCategoryTypeEnum::FAMILY,
    ]);

    ReorderMasterFamiliesInMasterCollection::make()->action($this->masterCollection, ['master_families' => [$outsider->id]]);
})->throws(ValidationException::class);

test('the collection webpage family blocks list the hand picked families first, then the rest newest first', function () {
    [$oldest, $middle, $newest] = $this->families->all();

    createWebsite($this->shop);
    foreach ($this->families as $family) {
        $webpage = StoreProductCategoryWebpage::make()->action($family);
        DB::table('webpages')->where('id', $webpage->id)->update(['state' => 'live']);
    }

    ReorderMasterFamiliesInMasterCollection::make()->action($this->masterCollection, [
        'master_families' => [$oldest->master_product_category_id],
    ]);

    $collectionWebpage = new Webpage([
        'shop_id'  => $this->shop->id,
        'model_id' => $this->collection->id,
        'sub_type' => WebpageSubTypeEnum::COLLECTION,
    ]);
    $collectionWebpage->setRelation('model', $this->collection->fresh());

    $familyQuery = new class () {
        use WithFamiliesQuery;
    };

    $listed = $familyQuery->getFamilyList($collectionWebpage, useCuratedOrder: true)->pluck('product_categories.code')->all();

    expect($listed)->toBe([$oldest->code, $newest->code, $middle->code]);
});

test('every text of the collection order tabs is translated in every language', function () {
    $keys = [
        ':count without position',
        'Collection Order In Website Follow Master',
        'Failed to save the families order',
        'Failed to save the products order',
        'Families order in website',
        'In the collection through its family',
        'Open shop settings',
        'Products order in website',
        'The order below is what the collection webpage shows under Recommended, its default sort. Products with no position follow, newest first.',
        'The order below is what the collection webpages of every shop following the master show under Recommended, their default sort. Products with no position follow, newest first.',
        'The order below is what the family blocks on the collection webpage show. Families with no position follow in their department order.',
        'The order below is what the family blocks on the collection webpages of every shop following the master show. Families with no position follow in their department order.',
        'This collection has no active families yet.',
        'This collection has no active products yet.',
        'This collection takes its families order from its master collection, so this list is read only. Turn off :setting in the shop settings to order it here.',
        'This collection takes its products order from its master collection, so this list is read only. Turn off :setting in the shop settings to order it here.',
        'This would force the order the products and families are listed in on the collection pages of this shop to follow the order set on the master collection',
    ];

    $usedKeys = implode("\n", array_map(fn (string $source) => file_get_contents(base_path($source)), [
        'resources/js/Components/Catalogue/CollectionProductsOrder.vue',
        'resources/js/Components/Catalogue/CollectionFamiliesOrder.vue',
        'app/Enums/UI/Catalogue/CollectionTabsEnum.php',
        'app/Enums/UI/SupplyChain/MasterCollectionTabsEnum.php',
        'app/Actions/Catalogue/Shop/UI/EditShop.php',
    ]));
    foreach ($keys as $key) {
        expect($usedKeys)->toContain($key);
    }

    $missing = [];
    foreach (glob(lang_path('*.json')) as $file) {
        $locale = basename($file, '.json');
        if (in_array($locale, ['en', 'php_en', 'texts_to_translate'])) {
            continue;
        }
        $translations = json_decode(file_get_contents($file), true);
        foreach ($keys as $key) {
            if (blank($translations[$key] ?? null)) {
                $missing[] = "$locale: $key";
            }
            if (str_contains($key, ':setting') && !str_contains($translations[$key] ?? '', ':setting')) {
                $missing[] = "$locale lost :setting: $key";
            }
        }
    }

    expect($missing)->toBe([]);
});
