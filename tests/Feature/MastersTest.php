<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 27 Apr 2025 21:23:04 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Masters\MasterAsset\HydrateMasterAssets;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateEffectiveCost;
use App\Actions\Masters\MasterAsset\StoreMasterAsset;
use App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum;
use App\Models\Masters\MasterAssetCompetitorProduct;
use App\Actions\Masters\MasterAsset\GenerateMasterAssetPriceTips;
use App\Enums\Masters\MasterAsset\MasterAssetPriceTipKindEnum;
use App\Enums\Masters\MasterAsset\MasterAssetPriceTipStatusEnum;
use App\Actions\Masters\MasterAsset\UpdateMasterAsset;
use App\Actions\Masters\MasterAsset\DeleteMasterAsset;
use App\Actions\Masters\MasterAsset\CheckMasterAssetTradeUnitOrgStockExistence;
use App\Actions\Catalogue\Collection\StoreCollection;
use App\Actions\Catalogue\Collection\UpdateCollection;
use App\Actions\Masters\MasterAsset\UpdateBulkMasterProduct;
use App\Actions\Masters\MasterAsset\UpdateMultipleMasterProductsFamily;
use App\Actions\Masters\MasterCollection\AttachMasterCollectionToModel;
use App\Actions\Masters\MasterCollection\AttachModelsToMasterCollection;
use App\Actions\Masters\MasterCollection\AttachModelToMasterCollection;
use App\Actions\Masters\MasterCollection\AttachMultipleParentsToAMasterCollection;
use App\Actions\Masters\MasterCollection\DeleteMasterCollection;
use App\Actions\Masters\MasterCollection\DetachMasterCollectionFromModel;
use App\Actions\Masters\MasterCollection\DetachMasterModelFromMasterCollection;
use App\Actions\Masters\MasterCollection\HydrateMasterCollection as HydrateMasterCollectionAction;
use App\Actions\Masters\MasterCollection\StoreMasterCollection;
use App\Actions\Masters\MasterCollection\UI\GetMasterCollectionShowcase;
use App\Actions\Masters\MasterCollection\UpdateMasterCollection;
use App\Actions\Masters\MasterProductCategory\AttachMasterFamiliesToMasterDepartment;
use App\Actions\Masters\MasterProductCategory\AttachMasterFamiliesToMasterSubDepartment;
use App\Actions\Masters\MasterProductCategory\DeleteMasterProductCategory;
use App\Actions\Masters\MasterProductCategory\DetachFamilyToMasterSubDepartment;
use App\Actions\Masters\MasterProductCategory\StoreMasterDepartment;
use App\Actions\Masters\MasterProductCategory\StoreMasterFamily;
use App\Actions\Catalogue\ProductCategory\StoreProductCategory;
use App\Actions\Catalogue\ProductCategory\StoreProductCategoryWebpage;
use App\Actions\Web\Webpage\LockWebpage;
use App\Actions\Web\Webpage\UI\GetMasterFamilyWebpageLocks;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Models\Catalogue\ProductCategory;
use App\Actions\Masters\MasterProductCategory\StoreMasterProductCategory;
use App\Actions\Masters\MasterProductCategory\StoreMasterSubDepartment;
use App\Actions\Masters\MasterProductCategory\UpdateMasterFamilyMasterDepartment;
use App\Actions\Masters\MasterProductCategory\UpdateMasterFamilyMasterSubDepartment;
use App\Actions\Masters\MasterProductCategory\UpdateMasterProductCategory;
use App\Actions\Masters\MasterProductCategory\UpdateMasterSubDepartmentMasterDepartment;
use App\Actions\Masters\MasterProductCategory\UpdateMasterSubDepartmentsMasterDepartment;
use App\Actions\Masters\MasterShop\GetMasterShopCurrenciesRate;
use App\Actions\Masters\MasterShop\GetMasterShopTimeSeriesStats;
use App\Actions\Masters\MasterShop\HydrateMasterShop;
use App\Actions\Masters\MasterShop\HydrateMasterShopSales;
use App\Actions\Masters\MasterShop\Hydrators\MasterShopHydrateMasterDepartments;
use App\Actions\Masters\MasterShop\StoreMasterShop;
use App\Actions\Masters\MasterAssetTimeSeries\ProcessMasterAssetTimeSeriesRecords;
use App\Actions\Masters\MasterShop\UpdateMasterShop;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Masters\MasterAsset\MasterAssetTypeEnum;
use App\Actions\Goods\TradeUnit\StoreTradeUnit;
use App\Actions\Masters\MasterAsset\UI\GetMasterProductShowcase;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Models\Goods\TradeUnit;
use App\Models\Masters\MasterAsset;
use Illuminate\Support\Facades\Http;
use App\Models\Masters\MasterAssetStats;
use App\Models\Masters\MasterCollection;
use App\Models\Masters\MasterCollectionOrderingStats;
use App\Models\Masters\MasterCollectionStats;
use App\Actions\Catalogue\SalesAnalysis\GetSalesAnalysis;
use App\Actions\Catalogue\SalesAnalysis\SalesAnalysisScope;
use App\Enums\UI\SupplyChain\MasterFamilyTabsEnum;
use App\Enums\UI\SupplyChain\MasterDepartmentTabsEnum;
use App\Enums\UI\SupplyChain\MasterSubDepartmentTabsEnum;
use App\Enums\UI\SupplyChain\MasterAssetTabsEnum;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterProductCategoryStats;
use App\Models\Masters\MasterShop;
use App\Models\Masters\MasterShopOrderingStats;
use App\Models\Masters\MasterShopStats;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Currency;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;

beforeAll(function () {
    loadDBWithShop();
});


beforeEach(function () {
    $this->group      = createGroup();
    $this->adminGuest = createAdminGuest($this->group);
    list(
        $this->organisation,
        $this->user,
        $this->shop
    ) = createShop();
    Config::set("inertia.pages.paths", [resource_path("js/Pages/Grp")]);
    actingAs($this->adminGuest->getUser());
});

function createFreshMasterShop(): MasterShop
{
    return StoreMasterShop::make()->action(group(), [
        'type' => ShopTypeEnum::B2B,
        'code' => 'MSH-'.uniqid(),
        'name' => 'Test Master Shop',
    ]);
}

function ensureMasterProductCategory(): \App\Models\Masters\MasterProductCategory
{
    $group = group();

    $masterShop = \App\Models\Masters\MasterShop::query()->first();
    if (!$masterShop) {
        $masterShop = StoreMasterShop::make()->action($group, [
            'type' => ShopTypeEnum::B2B,
            'code' => 'MSH-'.uniqid(),
            'name' => 'Test Master Shop',
        ]);
    }

    return StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'DEPT-'.uniqid(),
        'name' => 'Test Department',
    ]);
}


test('create master shop', function () {
    $masterShop = StoreMasterShop::make()->action(
        $this->group,
        [
            'code' => "SHOP1",
            'name' => "shop1",
            'type' => ShopTypeEnum::DROPSHIPPING
        ]
    );

    $masterShop->refresh();
    $group = $masterShop->group;

    expect($masterShop)->toBeInstanceOf(MasterShop::class)
        ->and($masterShop->stats)->toBeInstanceOf(MasterShopStats::class)
        ->and($masterShop->orderingStats)->toBeInstanceOf(MasterShopOrderingStats::class)
        ->and($masterShop->timeSeries()->count())->toBe(5)
        ->and($masterShop)->not->toBeNull()
        ->and($masterShop->code)->toBe('SHOP1')
        ->and($masterShop->name)->toBe('shop1')
        ->and($masterShop->group_id)->toBe($this->group->id)
        ->and($masterShop->type)->toBe(ShopTypeEnum::DROPSHIPPING)
        ->and($masterShop->status)->toBeTrue()
        ->and($group->goodsStats->number_master_shops)->toBe(1)
        ->and($group->goodsStats->number_current_master_shops)->toBe(1);

    return $masterShop;
});

test('JSON Get All Trade Units in Master Product Category', function () {
    $masterProductCategory = ensureMasterProductCategory();

    $response = getJson(route('grp.json.master_product_category.all_trade_units', [
        'masterProductCategory' => $masterProductCategory->id,
    ]));

    $response->assertSuccessful();
    $response->assertJsonStructure([
        'data',
        'links',
        'meta',
    ]);
});

test('all trade units picker lists new trade units still in process that have an SKO, not stockless or discontinued ones, HELP-4718', function () {
    $prefix       = 'H4718'.strtoupper(substr(uniqid(), -5));
    $orgStock     = createOrgStocks($this->organisation, createStocks($this->group))[0];
    $inProcess    = StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), ['code' => $prefix.'-01']));
    $discontinued = StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), ['code' => $prefix.'-02']));
    $stockless    = StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), ['code' => $prefix.'-03']));
    $inProcess->update(['status' => \App\Enums\Goods\TradeUnit\TradeUnitStatusEnum::IN_PROCESS]);
    $stockless->update(['status' => \App\Enums\Goods\TradeUnit\TradeUnitStatusEnum::IN_PROCESS]);
    $discontinued->update(['status' => \App\Enums\Goods\TradeUnit\TradeUnitStatusEnum::DISCONTINUED]);
    $inProcess->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
    $discontinued->orgStocks()->attach($orgStock->id, ['quantity' => 1]);

    $codes = collect(getJson(route('grp.json.master_product_category.all_trade_units', ['filter' => ['global' => $prefix]]))
        ->assertSuccessful()->json('data'))->pluck('code');

    expect($codes->all())->toBe([$prefix.'-01']);
});

test('JSON Get Recommended Trade Units in Master Product Category', function () {
    $masterProductCategory = ensureMasterProductCategory();

    $response = getJson(route('grp.json.master-product-category.recommended-trade-units', [
        'masterProductCategory' => $masterProductCategory->id,
    ]));

    $response->assertSuccessful();
    $response->assertJsonStructure([
        'data',
        'links',
        'meta',
    ]);
});

test('JSON Get Taken Trade Units in Master Product Category', function () {
    $masterProductCategory = ensureMasterProductCategory();

    $response = getJson(route('grp.json.master-product-category.taken-trade-units', [
        'masterProductCategory' => $masterProductCategory->id,
    ]));

    $response->assertSuccessful();
    $response->assertJsonStructure([
        'data',
        'links',
        'meta',
    ]);
});

test('JSON Get Pick Fractional', function () {
    $response = getJson(route('grp.json.product.get-pick-fractional', [
        'numerator'   => 6,
        'denominator' => 4,
    ]));

    $response->assertSuccessful();
    $response->assertJson(fn ($json) => $json->etc());
});

test("UI Index Master Shops", function () {
    $response = get(
        route("grp.masters.master_shops.index")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MasterShops")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has("data");
    });
});

test('UI Edit Master Shop', function (MasterShop $masterShop) {
    $response = get(
        route('grp.masters.master_shops.edit', [$masterShop->slug])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($masterShop) {
        $page
            ->component('EditModel')
            ->has('breadcrumbs')
            ->where('title', fn ($title) => is_string($title) && $title !== '')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head
                    ->where('title', fn ($title) => is_string($title) && $title !== '')
                    ->has('actions', 1)
                    ->where('actions.0.type', 'button')
                    ->where('actions.0.style', 'cancel')
                    ->where('actions.0.route.name', 'grp.masters.master_shops.show')
            )
            ->has(
                'formData',
                fn (AssertableInertia $form) => $form
                    ->has('blueprint', 3)
                    ->has('blueprint.0.fields.code')
                    ->where('blueprint.0.fields.code.type', 'input')
                    ->where('blueprint.0.fields.code.value', $masterShop->code)
                    ->has('blueprint.0.fields.name')
                    ->where('blueprint.0.fields.name.type', 'input')
                    ->where('blueprint.0.fields.name.value', $masterShop->name)
                    ->has('args.updateRoute')
                    ->where('args.updateRoute.name', 'grp.models.master_shops.update')
                    ->where('args.updateRoute.parameters.masterShop', $masterShop->id)
            );
    });
})->depends('create master shop');

test('UI Create Master Department', function (MasterShop $masterShop) {
    $response = get(
        route('grp.masters.master_shops.show.master_departments.create', [$masterShop->slug])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($masterShop) {
        $page
            ->component('CreateModel')
            ->has('breadcrumbs')
            ->where('title', fn ($title) => is_string($title) && $title !== '')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head
                    ->where('title', fn ($t) => is_string($t) && $t !== '')
                    ->has('actions', 1)
                    ->where('actions.0.type', 'button')
                    ->where('actions.0.style', 'cancel')
                    ->where('actions.0.route.name', 'grp.masters.master_shops.show.master_departments.index')
            )
            ->has(
                'formData',
                fn (AssertableInertia $form) => $form
                    ->has('blueprint')
                    ->has('route')
                    ->where('route.name', 'grp.models.master_shops.master_department.store')
                    ->where('route.parameters.masterShop', $masterShop->id)
            );
    });
})->depends('create master shop');

test('create master department', function (MasterShop $masterShop) {
    $masterProductCategory = StoreMasterProductCategory::make()->action(
        $masterShop,
        [
            'code' => 'PRODUCT_CATEGORY1',
            'name' => 'product category 1',
            'type' => MasterProductCategoryTypeEnum::DEPARTMENT
        ]
    );

    $masterProductCategory->refresh();
    $masterShop->refresh();

    expect($masterProductCategory)->toBeInstanceOf(MasterProductCategory::class)
        ->and($masterProductCategory->stats)->toBeInstanceOf(MasterProductCategoryStats::class)
        ->and($masterProductCategory->timeSeries()->count())->toBe(5)
        ->and($masterProductCategory)->not->toBeNull()
        ->and($masterProductCategory->code)->toBe('PRODUCT_CATEGORY1')
        ->and($masterProductCategory->name)->toBe('product category 1')
        ->and($masterProductCategory->master_shop_id)->toBe($masterShop->id)
        ->and($masterProductCategory->group_id)->toBe($this->group->id)
        ->and($masterProductCategory->type)->toBe(MasterProductCategoryTypeEnum::DEPARTMENT)
        ->and($masterShop->stats->number_master_product_categories_type_department)->toBe(4)
        ->and($masterShop->stats->number_current_master_product_categories_type_department)->toBe(4);

    return $masterProductCategory;
})->depends("create master shop");

test('update master department', function (MasterProductCategory $masterProductCategory) {
    $updatedMasterProductCategory = UpdateMasterProductCategory::make()->action(
        $masterProductCategory,
        [
            'code'   => 'PRODUCT_CATEGORY2',
            'name'   => 'product category 2',
            'status' => false
        ]
    );

    $updatedMasterProductCategory->refresh();
    $masterShop = $updatedMasterProductCategory->masterShop;
    expect($updatedMasterProductCategory)->toBeInstanceOf(MasterProductCategory::class)
        ->and($updatedMasterProductCategory)->not->toBeNull()
        ->and($updatedMasterProductCategory->code)->toBe('PRODUCT_CATEGORY2')
        ->and($updatedMasterProductCategory->name)->toBe('product category 2')
        ->and($masterShop->stats->number_master_product_categories_type_department)->toBe(4)
        ->and($masterShop->stats->number_current_master_product_categories_type_department)->toBe(3);

    return $updatedMasterProductCategory;
})->depends("create master department");

test('UI Create Master SubDepartment in Department', function (MasterProductCategory $masterDepartment) {
    $response = get(
        route('grp.masters.master_departments.show.master_sub_departments.create', [$masterDepartment->slug])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($masterDepartment) {
        $page
            ->component('CreateModel')
            ->has('breadcrumbs')
            ->where('title', fn ($title) => is_string($title) && $title !== '')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head
                    ->where('title', fn ($t) => is_string($t) && $t !== '')
                    ->has('actions', 1)
                    ->where('actions.0.type', 'button')
                    ->where('actions.0.style', 'cancel')
                    ->where('actions.0.route.name', 'grp.masters.master_departments.show.master_sub_departments.index')
            )
            ->has(
                'formData',
                fn (AssertableInertia $form) => $form
                    ->has('blueprint')
                    ->has('route')
                    ->where('route.name', 'grp.models.master_sub_department.store')
                    ->where('route.parameters.masterDepartment', $masterDepartment->id)
            );
    });
})->depends('create master department');

test('UI Edit Master Department', function (MasterProductCategory $masterDepartment) {
    $masterShop = $masterDepartment->masterShop;

    $response = get(
        route('grp.masters.master_shops.show.master_departments.edit', [$masterShop->slug, $masterDepartment->slug])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($masterDepartment) {
        $page
            ->component('EditModel')
            ->has('breadcrumbs')
            ->where('title', fn ($title) => is_string($title) && $title !== '')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head
                    ->where('title', fn ($t) => is_string($t) && $t !== '')
                    ->has('actions', 1)
                    ->where('actions.0.type', 'button')
                    ->where('actions.0.style', 'cancel')
                    ->where('actions.0.route.name', 'grp.masters.master_shops.show.master_departments.show')
            )
            ->has(
                'formData',
                fn (AssertableInertia $form) => $form
                    ->has('blueprint')
                    ->has('blueprint.0.fields.name')
                    ->where('blueprint.0.fields.name.type', 'input')
                    ->where('blueprint.0.fields.name.value', $masterDepartment->name)
                    ->etc()
            );
    });
})->depends('create master department');

test('create master sub department', function (MasterProductCategory $masterDepartment) {
    $masterSubDepartment = StoreMasterSubDepartment::make()->action(
        $masterDepartment,
        [
            'code' => 'SUB_DEPT1',
            'name' => 'sub department 1',
        ]
    );

    $masterSubDepartment->refresh();
    $masterDepartment->refresh();

    expect($masterSubDepartment)->toBeInstanceOf(MasterProductCategory::class)
        ->and($masterSubDepartment)->not->toBeNull()
        ->and($masterSubDepartment->code)->toBe('SUB_DEPT1')
        ->and($masterSubDepartment->name)->toBe('sub department 1')
        ->and($masterSubDepartment->type)->toBe(MasterProductCategoryTypeEnum::SUB_DEPARTMENT);

    return $masterSubDepartment;
})->depends('create master department');

test('a master sub department is created under a department picked on the create page', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, ['code' => 'DEPT-'.uniqid(), 'name' => 'Picked Department']);
    $otherShopDepartment = StoreMasterDepartment::make()->action(createFreshMasterShop(), ['code' => 'DEPT-'.uniqid(), 'name' => 'Other Shop Department']);

    get(route('grp.masters.master_shops.show.master_sub_departments.create', [$masterShop->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formData.blueprint.0.fields.master_department_id.required', true)
            ->where('formData.blueprint.0.fields.master_department_id.readonly', false)
            ->where('formData.blueprint.0.fields.master_department_id.value', null)
            ->where('formData.blueprint.0.fields.master_department_id.noAutoSelect', true)
            ->where('formData.blueprint.0.fields.master_department_id.blockSubmitWhenEmpty', true)
            ->where('formData.blueprint.0.fields.master_department_id.options', [['value' => $masterDepartment->id, 'label' => $masterDepartment->code.' - Picked Department']]));

    get(route('grp.masters.master_shops.show.master_departments.show.master_sub_departments.create', [$masterShop->slug, $masterDepartment->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formData.blueprint.0.fields.master_department_id.readonly', true)
            ->where('formData.blueprint.0.fields.master_department_id.value', $masterDepartment->id));

    $store = fn (array $data) => post(route('grp.models.master_shops.master_sub_department.store', [$masterShop->id]), array_merge(['code' => 'SUB-'.uniqid(), 'name' => 'Picked Sub'], $data));

    $store([])->assertSessionHasErrors('master_department_id');
    $store(['master_department_id' => $otherShopDepartment->id])->assertSessionHasErrors('master_department_id');
    $store(['master_department_id' => $masterDepartment->id])->assertSessionHasNoErrors()->assertRedirect();

    $masterSubDepartment = MasterProductCategory::where('master_shop_id', $masterShop->id)->where('type', MasterProductCategoryTypeEnum::SUB_DEPARTMENT)->sole();

    expect($masterSubDepartment->master_department_id)->toBe($masterDepartment->id)
        ->and($masterSubDepartment->master_parent_id)->toBe($masterDepartment->id);
});

test('UI Edit Master SubDepartment', function (MasterProductCategory $masterSubDepartment) {
    $masterDepartment = $masterSubDepartment->parent;

    $response = get(
        route('grp.masters.master_departments.show.master_sub_departments.edit', [
            'masterDepartment'    => $masterDepartment->slug,
            'masterSubDepartment' => $masterSubDepartment->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($masterSubDepartment) {
        $page
            ->component('EditModel')
            ->has('breadcrumbs')
            ->where('title', fn ($title) => is_string($title) && $title !== '')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head
                    ->where('title', fn ($t) => is_string($t) && $t !== '')
                    ->has('actions', 1)
                    ->where('actions.0.type', 'button')
                    ->where('actions.0.style', 'cancel')
                    ->where('actions.0.route.name', 'grp.masters.master_departments.show.master_sub_departments.show')
            )
            ->has(
                'formData',
                fn (AssertableInertia $form) => $form
                    ->has('blueprint')
                    ->has('blueprint.0.fields.name')
                    ->where('blueprint.0.fields.name.type', 'input')
                    ->where('blueprint.0.fields.name.value', $masterSubDepartment->name)
                    ->etc()
            );
    });
})->depends('create master sub department');

test('UI Show Master Department', function (MasterProductCategory $masterDepartment) {
    $response = get(
        route('grp.masters.master_departments.show', [$masterDepartment->slug])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterDepartment')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead', fn (AssertableInertia $head) => $head->has('subNavigation')->etc())
            ->has('tabs')
            ->has('delete_route')
            ->where('delete_route.name', 'grp.masters.master_departments.delete');
    });
})->depends('create master department');

test('UI Show Master Department sales analysis tab', function (MasterProductCategory $masterDepartment) {
    $response = get(
        route('grp.masters.master_departments.show', [
            'masterDepartment' => $masterDepartment->slug,
            'tab'              => MasterDepartmentTabsEnum::SALES_ANALYSIS->value,
            'from'             => '2026-01-01',
            'to'               => '2026-03-31',
            'compareFrom'      => '2025-01-01',
            'compareTo'        => '2025-03-31',
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterDepartment')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.compare_period', ['from' => '2025-01-01', 'to' => '2025-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->has('sales_analysis.filters.organisations')
            );
    });

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forMasterCategory($masterDepartment));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown']);
})->depends('create master department');

test('create master family', function (MasterProductCategory $masterDepartment) {
    $masterFamily = StoreMasterProductCategory::make()->action(
        $masterDepartment,
        [
            'code' => 'master_fam1',
            'name' => 'master family 1',
            'type' => MasterProductCategoryTypeEnum::FAMILY
        ]
    );


    expect($masterFamily)->toBeInstanceOf(MasterProductCategory::class)
        ->and($masterFamily->stats)->toBeInstanceOf(MasterProductCategoryStats::class);

    return $masterFamily;
})->depends("update master department");

test('UI Show Master Family in Department', function (MasterProductCategory $masterFamily) {
    // masterFamily created earlier is of type FAMILY and belongs to a department
    $response = get(
        route('grp.masters.master_departments.show.master_families.show', [
            'masterDepartment' => $masterFamily->masterDepartment->slug,
            'masterFamily'     => $masterFamily->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterFamily')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead', fn (AssertableInertia $head) => $head->has('subNavigation')->etc())
            ->has('tabs');
    });
})->depends('create master family');

test('UI Show Master Family history tab, all scope', function (MasterProductCategory $masterFamily) {
    $response = get(
        route('grp.masters.master_departments.show.master_families.show', [
            'masterDepartment' => $masterFamily->masterDepartment->slug,
            'masterFamily'     => $masterFamily->slug,
            'tab'              => MasterFamilyTabsEnum::HISTORY->value,
            'history_scope'    => 'all',
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterFamily')
            ->has('history');
    });
})->depends('create master family');


test('UI Show Master Family index ordering tab', function (MasterProductCategory $masterFamily) {
    get(route('grp.masters.master_departments.show.master_families.show', [
        'masterDepartment' => $masterFamily->masterDepartment->slug,
        'masterFamily'     => $masterFamily->slug,
        'tab'              => MasterFamilyTabsEnum::INDEX_ORDERING->value,
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Masters/MasterFamily')
        ->has('tabs.navigation.'.MasterFamilyTabsEnum::INDEX_ORDERING->value)
        ->has('index_ordering.products')
        ->has('index_ordering.open_shops_count')
        ->where('index_ordering.editable', true));
})->depends('create master family');

test('UI Show Master Family attachments tab lists trade unit documents read only', function (MasterProductCategory $masterFamily) {
    get(route('grp.masters.master_departments.show.master_families.show', [
        'masterDepartment' => $masterFamily->masterDepartment->slug,
        'masterFamily'     => $masterFamily->slug,
        'tab'              => MasterFamilyTabsEnum::ATTACHMENTS->value,
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Masters/MasterFamily')
        ->has('attachments.documents'));
})->depends('create master family');

test('UI Show Master Family sales analysis tab', function (MasterProductCategory $masterFamily) {
    $response = get(
        route('grp.masters.master_departments.show.master_families.show', [
            'masterDepartment' => $masterFamily->masterDepartment->slug,
            'masterFamily'     => $masterFamily->slug,
            'tab'              => MasterFamilyTabsEnum::SALES_ANALYSIS->value,
            'from'             => '2026-01-01',
            'to'               => '2026-03-31',
            'compareFrom'      => '2025-01-01',
            'compareTo'        => '2025-03-31',
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterFamily')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.compare_period', ['from' => '2025-01-01', 'to' => '2025-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.totals.current', fn (AssertableInertia $totals) => $totals->where('sales', 0)->where('stock_outs', 0)->etc())
                ->has('sales_analysis.shops')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->where('sales_analysis.filters.selected_organisations', [])
                ->has('sales_analysis.filters.organisations')
            );
    });

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forMasterCategory($masterFamily));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown'])
        ->and($teaser['totals']['current']['sales'])->toEqual(0);
})->depends('create master family');

test('sales analysis links each shop row, relative to the current host, to the scope record in that shop or to the shop dashboard', function () {
    $shop  = Shop::with('organisation')->firstOrFail();
    $build = fn (array $slugs) => new SalesAnalysisScope(
        currency: 'GBP',
        amountColumn: 'grp_net_amount',
        productIds: [],
        shopNodeStates: [$shop->id => 'active'],
        shopNodeSlugs: $slugs,
        shopNodeRoute: 'grp.org.shops.show.catalogue.families.show',
    );
    $shopUrl = fn (SalesAnalysisScope $scope) => collect(GetSalesAnalysis::make()->handle($scope, [])['shops'])->firstWhere('shop_id', $shop->id)['shop_url'];

    expect($shopUrl($build([$shop->id => 'test-family'])))->toBe(route('grp.org.shops.show.catalogue.families.show', [$shop->organisation->slug, $shop->slug, 'test-family', 'tab' => 'sales_analysis'], false))
        ->and($shopUrl($build([])))->toBe(route('grp.org.shops.show.dashboard.show', [$shop->organisation->slug, $shop->slug, 'section' => 'sales_analysis'], false));
});

test("UI Show master shop", function (MasterShop $masterShop) {
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.masters.master_shops.show", [$masterShop->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($masterShop) {
        $page
            ->component("Masters/MasterShop")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $masterShop->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has("tabs");
    });
})->depends('create master shop');

test("UI Show master shop showcase has price exchanges", function (MasterShop $masterShop) {
    $masterShop->update([
        'price_exchanges' => [
            'GBP' => ['is_major' => true],
            'EUR' => ['is_major' => true],
            'SEK' => ['is_major' => false, 'major' => 'EUR', 'exchange' => 11],
        ]
    ]);

    $response = get(
        route("grp.masters.master_shops.show", [$masterShop->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MasterShop")
            ->has("showcase.price_exchanges", 3)
            ->where("showcase.price_exchanges.0.is_major", true)
            ->where("showcase.price_exchanges.2.code", "SEK")
            ->where("showcase.price_exchanges.2.major", "EUR")
            ->where("showcase.price_exchanges.2.exchange", 11)
            ->etc();
    });
})->depends('create master shop');

test('update master shop', function (MasterShop $masterShop) {
    $updatedMasterShop = UpdateMasterShop::make()->action(
        $masterShop,
        [
            'name' => "shop2",
            'type' => ShopTypeEnum::FULFILMENT,
        ]
    );

    $updatedMasterShop->refresh();

    expect($updatedMasterShop)->toBeInstanceOf(MasterShop::class)
        ->and($updatedMasterShop)->not->toBeNull()
        ->and($updatedMasterShop->name)->toBe('shop2')
        ->and($updatedMasterShop->type)->toBe(ShopTypeEnum::FULFILMENT);

    UpdateMasterShop::make()->action(
        $masterShop,
        [
            'status' => false
        ]
    );
    $group = $masterShop->group;
    expect($group->goodsStats->number_master_shops)->toBe($group->masterShops()->count())
        ->and($group->goodsStats->number_current_master_shops)->toBe($group->masterShops()->where('status', true)->count());
})->depends('create master shop');

test('create master shop from command', function () {
    $this->artisan('master_shop:create', [
        'group' => $this->group->slug,
        'type'  => ShopTypeEnum::DROPSHIPPING,
        'code'  => 'ds',
        'name'  => 'Dropshipping class'
    ])->assertExitCode(0);


    $group = $this->group->refresh();

    expect($group->goodsStats->number_master_shops)->toBe($group->masterShops()->count())
        ->and($group->goodsStats->number_current_master_shops)->toBe($group->masterShops()->where('status', true)->count());
});

test('assign master shop to shop', function () {
    $masterShop = MasterShop::first();
    UpdateShop::make()->action(
        $this->shop,
        [
            'master_shop_id' => $masterShop->id
        ]
    );
    $masterShop->refresh();

    expect($masterShop->stats->number_shops)->toBe(1)
        ->and($masterShop->stats->number_current_shops)->toBe(0);
});

test("UI Index Master Departments", function (MasterShop $masterShop) {
    $response = get(
        route("grp.masters.master_shops.show.master_departments.index", [$masterShop->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MasterDepartments")
            ->has("title")
            ->has("breadcrumbs", 4)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->has('subNavigation')->etc()
            );
    });
})->depends('create master shop');

test("UI Master Dashboard", function () {
    $response = get(
        route("grp.masters.dashboard")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MastersDashboard")
            ->has("title")
            ->has("breadcrumbs", 2)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->has('title')->etc()
            );
    });
});

test("UI Index Master Families", function (MasterShop $masterShop) {
    $response = get(
        route("grp.masters.master_shops.show.master_families.index", [$masterShop->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MasterFamilies")
            ->has("title")
            ->has("breadcrumbs", 4)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->has('subNavigation')->etc()
            );
    });
})->depends('create master shop');

test("UI Index Master SubDepartments", function (MasterShop $masterShop) {
    $response = get(
        route("grp.masters.master_shops.show.master_sub_departments.index", [$masterShop->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MasterSubDepartments")
            ->has("title")
            ->has("breadcrumbs", 4)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->has('subNavigation')->etc()
            );
    });
})->depends('create master shop');

test('hydrate master departments', function (MasterShop $masterShop) {
    MasterShopHydrateMasterDepartments::run($masterShop);

    $masterShop->refresh();

    expect($masterShop->stats->number_master_product_categories_type_department)->toBe(4)
        ->and($masterShop->stats->number_current_master_product_categories_type_department)->toBe(3);
})->depends('create master shop');

test('store master department', function () {
    $masterShop       = MasterShop::first();
    $masterDepartment = StoreMasterDepartment::make()->action(
        $masterShop,
        [
            'code' => 'SMF_DEPT1',
            'name' => 'smf department 1',
        ]
    );

    $masterDepartment->refresh();

    expect($masterDepartment)->toBeInstanceOf(MasterProductCategory::class)
        ->and($masterDepartment)->not->toBeNull()
        ->and($masterDepartment->code)->toBe('SMF_DEPT1')
        ->and($masterDepartment->name)->toBe('smf department 1')
        ->and($masterDepartment->master_shop_id)->toBe($masterShop->id)
        ->and($masterDepartment->group_id)->toBe($this->group->id)
        ->and($masterDepartment->type)->toBe(MasterProductCategoryTypeEnum::DEPARTMENT);

    return $masterDepartment;
})->depends('hydrate master departments');

test('store master family', function (MasterProductCategory $masterDepartment) {
    $masterFamily = StoreMasterFamily::make()->action(
        $masterDepartment,
        [
            'code' => 'SMF_FAM1',
            'name' => 'smf family 1',
        ]
    );

    $masterFamily->refresh();

    expect($masterFamily)->toBeInstanceOf(MasterProductCategory::class)
        ->and($masterFamily)->not->toBeNull()
        ->and($masterFamily->code)->toBe('SMF_FAM1')
        ->and($masterFamily->name)->toBe('smf family 1')
        ->and($masterFamily->master_shop_id)->toBe($masterDepartment->master_shop_id)
        ->and($masterFamily->group_id)->toBe($this->group->id)
        ->and($masterFamily->type)->toBe(MasterProductCategoryTypeEnum::FAMILY)
        ->and($masterFamily->stats)->toBeInstanceOf(MasterProductCategoryStats::class);
})->depends('store master department');

test('detach family from master sub department', function (MasterProductCategory $masterDepartment) {
    $masterSubDepartment = StoreMasterSubDepartment::make()->action(
        $masterDepartment,
        [
            'code' => 'SMF_SUBDEPT1',
            'name' => 'smf sub department 1',
        ]
    );

    $masterFamily = StoreMasterFamily::make()->action(
        $masterDepartment,
        [
            'code' => 'SMF_FAM_DETACH',
            'name' => 'smf family to detach',
        ]
    );

    AttachMasterFamiliesToMasterSubDepartment::make()->action(
        $masterSubDepartment,
        ['master_families' => [$masterFamily->id]]
    );

    $masterFamily->refresh();
    expect($masterFamily->master_sub_department_id)->toBe($masterSubDepartment->id);

    DetachFamilyToMasterSubDepartment::make()->handle($masterFamily);

    $masterFamily->refresh();

    expect($masterFamily->master_sub_department_id)->toBeNull()
        ->and($masterFamily->master_department_id)->toBe($masterDepartment->id)
        ->and($masterFamily->master_parent_id)->toBe($masterDepartment->id);
})->depends('store master department');

test('UI Show Master Family mismatch with null master department', function (MasterProductCategory $masterDepartment) {
    $masterSubDepartment = StoreMasterSubDepartment::make()->action(
        $masterDepartment,
        [
            'code' => 'MM_SUBDEPT1',
            'name' => 'mismatch sub department',
        ]
    );

    $masterFamily = StoreMasterFamily::make()->action(
        $masterDepartment,
        [
            'code' => 'MM_FAM1',
            'name' => 'mismatch family',
        ]
    );

    AttachMasterFamiliesToMasterSubDepartment::make()->action(
        $masterSubDepartment,
        ['master_families' => [$masterFamily->id]]
    );

    $masterFamily->refresh();
    $masterFamily->updateQuietly(['master_department_id' => null]);
    $masterFamily->refresh();

    $response = get(
        route('grp.masters.master_shops.show.master_family.mismatch_detected.show', [
            'masterShop'   => $masterFamily->masterShop->slug,
            'masterFamily' => $masterFamily->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($masterDepartment) {
        $page
            ->component('Masters/MasterFamily')
            ->where('mini_breadcrumbs.1.to.parameters.masterDepartment', $masterDepartment->slug)
            ->where('pageHead.subNavigation.3.route.name', 'grp.masters.master_shops.show.master_family.mismatch_detected.master_products.sales')
            ->etc();
    });
})->depends('create master department');

test('UI Show Master Family in master sub department links sales sub navigation without department', function (MasterProductCategory $masterDepartment) {
    $masterSubDepartment = StoreMasterSubDepartment::make()->action(
        $masterDepartment,
        [
            'code' => 'SN_SUBDEPT1',
            'name' => 'sub navigation sub department',
        ]
    );

    $masterFamily = StoreMasterFamily::make()->action(
        $masterSubDepartment,
        [
            'code' => 'SN_FAM1',
            'name' => 'sub navigation family',
        ]
    );

    $response = get(
        route('grp.masters.master_shops.show.master_sub_departments.master_families.show', [
            'masterShop'          => $masterFamily->masterShop->slug,
            'masterSubDepartment' => $masterSubDepartment->slug,
            'masterFamily'        => $masterFamily->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterFamily')
            ->where('pageHead.subNavigation.3.route.name', 'grp.masters.master_shops.show.master_sub_departments.master_families.master_products.sales')
            ->etc();
    });
})->depends('create master department');


test('create master asset', function (MasterProductCategory $masterFamily) {
    $masterAsset = StoreMasterAsset::make()->action(
        $masterFamily,
        [
            'code'    => 'MASTER_ASSET1',
            'name'    => 'master asset 1',
            'is_main' => true,
            'type'    => MasterAssetTypeEnum::RENTAL,
            'price'   => 10,
            'stocks'  => [],
        ]
    );

    $masterAsset->refresh();


    expect($masterAsset)->toBeInstanceOf(MasterAsset::class)
        ->and($masterAsset->stats)->toBeInstanceOf(MasterAssetStats::class)
        ->and($masterAsset->timeSeries()->count())->toBe(5)
        ->and($masterAsset)->not->toBeNull()
        ->and($masterAsset->code)->toBe('MASTER_ASSET1')
        ->and($masterAsset->name)->toBe('master asset 1')
        ->and($masterAsset->group_id)->toBe($this->group->id)
        ->and($masterAsset->type)->toBe(MasterAssetTypeEnum::RENTAL);

    return $masterAsset;
})->depends("create master family");

test('update master asset', function (MasterAsset $masterAsset) {
    $masterAsset = UpdateMasterAsset::make()->action(
        $masterAsset,
        [
            'name'  => 'master asset 100',
            'price' => 100,
        ]
    );

    $masterAsset->refresh();

    expect($masterAsset)->toBeInstanceOf(MasterAsset::class)
        ->and($masterAsset->stats)->toBeInstanceOf(MasterAssetStats::class)
        ->and($masterAsset->timeSeries()->count())->toBe(5)
        ->and($masterAsset)->not->toBeNull()
        ->and($masterAsset->code)->toBe('MASTER_ASSET1')
        ->and($masterAsset->name)->toBe('master asset 100')
        ->and((int)$masterAsset->price)->toBe(100)
        ->and($masterAsset->type)->toBe(MasterAssetTypeEnum::RENTAL);

    return $masterAsset;
})->depends("create master asset");

test('Hydrate master_shops', function () {
    HydrateMasterShop::run(MasterShop::first());
    $this->artisan('hydrate:master_shops')->assertSuccessful();
});


test("UI Index Master SubDepartments in Department", function (MasterProductCategory $masterDepartment) {
    $response = get(
        route("grp.masters.master_departments.show.master_sub_departments.index", [$masterDepartment->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MasterSubDepartments")
            ->has("title")
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->has('subNavigation')->etc()
            );
    });
})->depends('create master department');

test("UI Show Master SubDepartment", function (MasterProductCategory $masterSubDepartment) {
    $this->withoutExceptionHandling();

    $response = get(
        route("grp.masters.master_departments.show.master_sub_departments.show", [
            'masterDepartment'    => $masterSubDepartment->parent->slug,
            'masterSubDepartment' => $masterSubDepartment->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Masters/MasterSubDepartment")
            ->has("title")
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->has('subNavigation')->etc()
            )
            ->has("tabs");
    });
})->depends('create master sub department');

test('UI Show Master SubDepartment sales analysis tab', function (MasterProductCategory $masterSubDepartment) {
    $response = get(
        route('grp.masters.master_departments.show.master_sub_departments.show', [
            'masterDepartment'    => $masterSubDepartment->parent->slug,
            'masterSubDepartment' => $masterSubDepartment->slug,
            'tab'                 => MasterSubDepartmentTabsEnum::SALES_ANALYSIS->value,
            'from'                => '2026-01-01',
            'to'                  => '2026-03-31',
            'compareFrom'         => '2025-01-01',
            'compareTo'           => '2025-03-31',
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterSubDepartment')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.compare_period', ['from' => '2025-01-01', 'to' => '2025-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->has('sales_analysis.filters.organisations')
            );
    });

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forMasterCategory($masterSubDepartment));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown']);
})->depends('create master sub department');

test('master hydrator', function () {
    $this->artisan('hydrate -s masters')->assertExitCode(0);
});

test('create master collection', function (MasterProductCategory $masterFamily) {
    // Create a master collection under the previously created master family
    $masterCollection = StoreMasterCollection::make()->action(
        $masterFamily,
        [
            'code' => 'MC1',
            'name' => 'master collection 1',
        ],
        createChildren: false
    );

    $masterCollection->refresh();

    expect($masterCollection)->toBeInstanceOf(MasterCollection::class)
        ->and($masterCollection->stats)->toBeInstanceOf(MasterCollectionStats::class)
        ->and($masterCollection->orderingStats)->toBeInstanceOf(MasterCollectionOrderingStats::class)
        ->and($masterCollection)->not->toBeNull()
        ->and($masterCollection->code)->toBe('MC1')
        ->and($masterCollection->name)->toBe('master collection 1')
        ->and($masterCollection->group_id)->toBe($this->group->id);

    return $masterCollection;
})->depends('create master family');

test('Hydrate master collections', function (MasterCollection $masterCollection) {
    // Run the action directly
    HydrateMasterCollectionAction::run($masterCollection);

    // And ensure the artisan command runs successfully
    $this->artisan('hydrate:master_collections')->assertSuccessful();
})->depends('create master collection');

test('linking shop collection to master collection hydrates collection stats', function (MasterCollection $masterCollection) {
    $collection = StoreCollection::make()->action(
        $this->shop,
        [
            'code' => 'LinkMC1',
            'name' => 'Linked to master collection',
        ]
    );

    UpdateCollection::make()->action($collection, [
        'master_collection_id' => $masterCollection->id,
    ]);

    $masterCollection->refresh();
    expect($masterCollection->stats->number_collections)->toBe(1)
        ->and($masterCollection->stats->number_current_collections)->toBe(0);

    UpdateCollection::make()->action($collection, [
        'master_collection_id' => null,
    ]);

    $masterCollection->refresh();
    expect($masterCollection->stats->number_collections)->toBe(0);

    return $masterCollection;
})->depends('create master collection');

// UI: Index master collections in a master shop
test('UI Index Master Collections in Master Shop', function (MasterShop $masterShop) {
    $response = get(
        route('grp.masters.master_shops.show.master_collections.index', [
            'masterShop' => $masterShop->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterCollections')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has('data');
    });
})->depends('create master shop');

// UI: Show master collection
test('UI Show Master Collection', function (MasterCollection $masterCollection) {
    $response = get(
        route('grp.masters.master_shops.show.master_collections.show', [
            'masterShop'       => $masterCollection->masterShop->slug,
            'masterCollection' => $masterCollection->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterCollection')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has('tabs')
            ->has('routes');
    });
})->depends('create master collection');

// UI: Edit master collection
test('UI Edit Master Collection', function (MasterCollection $masterCollection) {
    $response = get(
        route('grp.masters.master_shops.show.master_collections.edit', [
            'masterShop'       => $masterCollection->masterShop->slug,
            'masterCollection' => $masterCollection->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs')
            ->has('pageHead')
            ->has('formData');
    });
})->depends('create master collection');

test('JSON families not attached to master collection', function (MasterCollection $masterCollection) {
    $response = get(
        route('grp.json.master_shop.master_families_not_attached_to_master_collection', [
            'masterShop' => $masterCollection->masterShop->slug,
            'scope'      => $masterCollection->slug,
        ])
    );

    $response->assertSuccessful();
})->depends('create master collection');

test('JSON products not attached to master collection', function (MasterCollection $masterCollection) {
    $response = get(
        route('grp.json.master_shop.master_products_not_attached_to_master_collection', [
            'masterShop'       => $masterCollection->masterShop->slug,
            'masterCollection' => $masterCollection->slug,
        ])
    );

    $response->assertSuccessful();
})->depends('create master collection');

test('JSON departments for master collection scope', function (MasterCollection $masterCollection) {
    $response = get(
        route('grp.json.master_shop.master_departments', [
            'masterShop' => $masterCollection->masterShop->slug,
            'scope'      => $masterCollection->slug,
        ])
    );

    $response->assertSuccessful();
})->depends('create master collection');

test('GetMasterCollectionShowcase returns expected shape', function (MasterCollection $masterCollection) {
    $data = GetMasterCollectionShowcase::run($masterCollection);

    expect($data)
        ->toBeArray()
        ->and($data)
        ->toHaveKeys(['id', 'slug', 'code', 'name', 'routes']);
})->depends('create master collection');


test('update master collection', function (MasterCollection $masterCollection) {
    expect($masterCollection->code)->toBe('MC1')
        ->and($masterCollection->name)->toBe('master collection 1');

    UpdateMasterCollection::make()->action(
        $masterCollection,
        [
            'code'        => 'MC1-UPDATED',
            'name'        => 'Master Collection Updated',
            'description' => 'Updated description',
        ]
    );

    $masterCollection->refresh();

    expect($masterCollection->code)->toBe('MC1-UPDATED')
        ->and($masterCollection->name)->toBe('Master Collection Updated')
        ->and($masterCollection->description)->toBe('Updated description');
})->depends('create master collection');

test('soft delete master collection', function (MasterProductCategory $masterFamily) {
    $mc = StoreMasterCollection::make()->action(
        $masterFamily,
        [
            'code' => 'MC-DEL-SOFT',
            'name' => 'to be soft deleted',
        ],
        createChildren: false
    );

    $mc->refresh();

    DeleteMasterCollection::make()->action($mc);

    $mc->refresh();
    expect($mc->trashed())->toBeTrue();
})->depends('create master family');

test('attach family to master collection', function (MasterProductCategory $masterFamily, MasterCollection $masterCollection) {
    $department = $masterFamily->parent; // parent department
    $newFamily  = StoreMasterFamily::make()->action($department, [
        'code' => 'FAM-NEW-ATTACH',
        'name' => 'Family New Attach',
    ]);
    $newFamily->refresh();

    expect($masterCollection->masterFamilies->pluck('id'))
        ->not->toContain($newFamily->id);

    AttachModelToMasterCollection::make()->action($masterCollection, $newFamily);
    $masterCollection->refresh();

    expect($masterCollection->masterFamilies->pluck('id'))
        ->toContain($newFamily->id);

    $count = $masterCollection->masterFamilies()
        ->where('master_product_categories.id', $newFamily->id)
        ->count();

    AttachModelToMasterCollection::make()->action($masterCollection, $newFamily);
    $masterCollection->refresh();

    expect(
        $masterCollection->masterFamilies()
            ->where('master_product_categories.id', $newFamily->id)
            ->count()
    )->toBe($count);
})->depends('create master family', 'create master collection');

test('attach collection to master collection', function (MasterProductCategory $masterFamily, MasterCollection $masterCollection) {
    $extra = StoreMasterCollection::make()->action(
        $masterFamily,
        [
            'code' => 'MC-EXTRA-ATTACH',
            'name' => 'extra to attach',
        ],
        createChildren: false
    );

    $extra->refresh();


    expect($masterCollection->masterCollections->pluck('id'))
        ->not->toContain($extra->id);

    AttachModelToMasterCollection::make()->action($masterCollection, $extra);
    $masterCollection->refresh();

    expect($masterCollection->masterCollections->pluck('id'))
        ->toContain($extra->id);

    // Verify idempotency
    $count = $masterCollection->masterCollections()
        ->where('master_collections.id', $extra->id)
        ->count();

    AttachModelToMasterCollection::make()->action($masterCollection, $extra);
    $masterCollection->refresh();

    expect(
        $masterCollection->masterCollections()
            ->where('master_collections.id', $extra->id)
            ->count()
    )->toBe($count);
})->depends('create master family', 'create master collection');

test('force delete master collection', function (MasterProductCategory $masterFamily) {
    $mc = StoreMasterCollection::make()->action(
        $masterFamily,
        [
            'code' => 'MC-DEL-FORCE',
            'name' => 'to be force deleted',
        ],
        createChildren: false
    );

    $mc->refresh();

    $id = $mc->id;

    DeleteMasterCollection::make()->action($mc, true);

    $found = MasterCollection::withTrashed()->find($id);
    expect($found)->toBeNull();
})->depends('create master family');

test('attach models to master collection', function (MasterProductCategory $masterFamily, MasterCollection $masterCollection) {
    // Create an additional master collection to be attached as a child collection
    $anotherCollection = StoreMasterCollection::make()->action(
        $masterFamily,
        [
            'code' => 'MC-ATTACH-CHILD',
            'name' => 'child collection to attach',
        ],
        createChildren: false
    );

    $anotherCollection->refresh();

    AttachModelsToMasterCollection::make()->action(
        $masterCollection,
        [
            'families'    => [$masterFamily->id],
            'collections' => [$anotherCollection->id],
        ]
    );

    $masterCollection->refresh();

    expect($masterCollection->masterFamilies->pluck('id')->all())
        ->toContain($masterFamily->id)
        ->and($masterCollection->masterCollections->pluck('id')->all())
        ->toContain($anotherCollection->id);

    AttachModelsToMasterCollection::make()->action(
        $masterCollection,
        [
            'families'    => [$masterFamily->id, $masterFamily->id],
            'collections' => [$anotherCollection->id, $anotherCollection->id],
        ]
    );

    $masterCollection->refresh();

    expect($masterCollection->masterFamilies->where('id', $masterFamily->id)->count())
        ->toBe(1)
        ->and($masterCollection->masterCollections->where('id', $anotherCollection->id)->count())
        ->toBe(1);
})->depends('create master family', 'create master collection');

test('Hydrate master assets', function (MasterAsset $masterAsset) {
    HydrateMasterAssets::run($masterAsset);
    $masterAsset->refresh();
    expect($masterAsset)->toBeInstanceOf(MasterAsset::class);
})->depends('update master asset');

test('attach master collection to department', function (MasterProductCategory $masterDepartment, MasterCollection $masterCollection) {
    Bus::fake();
    expect(
        $masterDepartment->masterCollections()
            ->where('master_collections.id', $masterCollection->id)
            ->exists()
    )->toBeFalse();

    AttachMasterCollectionToModel::make()->action($masterDepartment, $masterCollection);

    $masterDepartment->refresh();
    $attached = $masterDepartment->masterCollections()
        ->where('master_collections.id', $masterCollection->id)
        ->wherePivot('type', 'master_department')
        ->exists();

    expect($attached)->toBeTrue();
})->depends('create master department', 'create master collection');


test('attach master collection to sub department', function (MasterProductCategory $masterSubDepartment, MasterCollection $masterCollection) {
    Bus::fake();
    expect($masterSubDepartment->type)->toBe(MasterProductCategoryTypeEnum::SUB_DEPARTMENT);

    AttachMasterCollectionToModel::make()->action($masterSubDepartment, $masterCollection);

    $masterSubDepartment->refresh();
    $attached = $masterSubDepartment->masterCollections()
        ->where('master_collections.id', $masterCollection->id)
        ->wherePivot('type', 'master_sub_department')
        ->exists();

    expect($attached)->toBeTrue();
})->depends('create master sub department', 'create master collection');

test('attach master collection to shop', function (MasterShop $masterShop, MasterCollection $masterCollection) {
    AttachMasterCollectionToModel::make()->action($masterShop, $masterCollection);

    $masterShop->refresh();
    $attached = $masterShop->masterCollections()
        ->where('master_collections.id', $masterCollection->id)
        ->wherePivot('type', 'master_shop')
        ->exists();

    expect($attached)->toBeTrue();
})->depends('create master shop', 'create master collection');

test('attach master collection is idempotent', function (MasterProductCategory $masterDepartment, MasterCollection $masterCollection) {
    Bus::fake();
    AttachMasterCollectionToModel::make()->action($masterDepartment, $masterCollection);
    AttachMasterCollectionToModel::make()->action($masterDepartment, $masterCollection);

    $count = $masterDepartment->masterCollections()
        ->where('master_collections.id', $masterCollection->id)
        ->count();

    expect($count)->toBe(1);
})->depends('create master department', 'create master collection');

test('attach master collection without children', function (MasterProductCategory $masterDepartment, MasterCollection $masterCollection) {
    Bus::fake();
    AttachMasterCollectionToModel::make()->handle($masterDepartment, $masterCollection, false);

    $exists = $masterDepartment->masterCollections()
        ->where('master_collections.id', $masterCollection->id)
        ->exists();

    expect($exists)->toBeTrue();
})->depends('create master department', 'create master collection');

test('UI Edit Master Product', function (MasterAsset $masterAsset) {
    $masterShop   = $masterAsset->masterShop;
    $masterFamily = $masterAsset->masterFamily;

    $response = get(
        route('grp.masters.master_shops.show.master_families.master_products.edit', [
            'masterShop'    => $masterShop->slug,
            'masterFamily'  => $masterFamily->slug,
            'masterProduct' => $masterAsset->slug,
        ])
    );

    $expectsWarning = $masterAsset->stats->number_assets > 0;

    $response->assertInertia(function (AssertableInertia $page) use ($masterAsset, $expectsWarning) {
        $page
            ->component('EditModel')
            ->where('warning', fn ($warning) => $expectsWarning === ($warning !== null))
            ->has('breadcrumbs')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head
                    ->where('model', __('Editing master product'))
                    ->where('title', $masterAsset->code)
                    ->has('actions', 1)
                    ->where('actions.0.type', 'button')
                    ->where('actions.0.style', 'exitEdit')
                    ->etc()
            )
            ->has(
                'formData',
                fn (AssertableInertia $form) => $form
                    ->has('blueprint')
                    ->has('blueprint.0.fields.name')
                    ->where('blueprint.0.fields.name.type', 'input')
                    ->where('blueprint.0.fields.name.value', $masterAsset->name)
                    ->has('args.updateRoute')
                    ->where('args.updateRoute.name', 'grp.models.master_asset.update')
                    ->where('args.updateRoute.parameters.masterAsset', $masterAsset->id)
                    ->has('blueprint.7.fields.composition.route')
                    ->etc()
            );
    });
})->depends('create master asset');

test('UI Edit Master Product Composition', function (MasterAsset $masterAsset) {
    $response = get(
        route('grp.masters.master_shops.show.master_products.composition', [
            'masterShop'    => $masterAsset->masterShop->slug,
            'masterProduct' => $masterAsset->slug,
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($masterAsset) {
        $page
            ->component('Goods/ProductComposition')
            ->has('breadcrumbs')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head
                    ->where('title', $masterAsset->code)
                    ->etc()
            )
            ->has(
                'formData',
                fn (AssertableInertia $form) => $form
                    ->has('blueprint.0.fields.trade_units.priceContext')
                    ->where('blueprint.0.fields.trade_units.type', 'list-selector-trade-unit')
                    ->where('blueprint.1.accent', 'pink')
                    ->has('blueprint.1.fields.name')
                    ->has('blueprint.1.fields.unit')
                    ->has('blueprint.2.fields.master_prices')
                    ->has('blueprint.2.fields.master_rrps')
                    ->etc()
            );
    });
})->depends('create master asset');

test('UI Show Master Product sales analysis tab', function (MasterAsset $masterAsset) {
    $response = get(
        route('grp.masters.master_shops.show.master_products.show', [
            'masterShop'    => $masterAsset->masterShop->slug,
            'masterProduct' => $masterAsset->slug,
            'tab'           => MasterAssetTabsEnum::SALES_ANALYSIS->value,
            'from'          => '2026-01-01',
            'to'            => '2026-03-31',
            'compareFrom'   => '2025-01-01',
            'compareTo'     => '2025-03-31',
        ])
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Masters/MasterProduct')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.compare_period', ['from' => '2025-01-01', 'to' => '2025-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->has('sales_analysis.filters.organisations')
            );
    });

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forMasterAsset($masterAsset));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown']);
})->depends('create master asset');


test('UI Show Master Product attachments tab lists trade unit documents read only', function (MasterAsset $masterAsset) {
    get(route('grp.masters.master_shops.show.master_products.show', [
        'masterShop'    => $masterAsset->masterShop->slug,
        'masterProduct' => $masterAsset->slug,
        'tab'           => MasterAssetTabsEnum::ATTACHMENTS->value,
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Masters/MasterProduct')
        ->has('attachments.documents'));
})->depends('create master asset');

test('master product page offers edit and add to other shop only to masters edit', function (MasterAsset $masterAsset) {
    $actionKeys = fn (): array => collect(
        get(route('grp.masters.master_shops.show.master_products.show', [
            'masterShop'    => $masterAsset->masterShop->slug,
            'masterProduct' => $masterAsset->slug,
        ]))->assertOk()->viewData('page')['props']['pageHead']['actions']
    )->filter()->pluck('key')->values()->all();

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ['masters.view', 'group-webmaster.media-edit']);
        expect($actionKeys())->not->toContain('edit', 'assign', 'repair-mismatch', 'copy-to-master-shop');

        actingAsUserWithOnlyPermissions($this->user, ['masters.edit', 'masters.view']);
        expect($actionKeys())->toContain('edit', 'assign', 'copy-to-master-shop');
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
})->depends('create master asset');

test('UI Index Master Products bulk edit tab lists products with their tax preset', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'BETAB-DEP-'.uniqid(),
        'name' => 'Bulk Edit Tab Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'BETAB-FAM-'.uniqid(),
        'name' => 'Bulk Edit Tab Family',
    ]);
    StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'BETAB-AST-'.uniqid(),
        'name'    => 'Bulk Edit Tab Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 12.5,
        'stocks'  => [],
    ]);

    $response = get(route('grp.masters.master_shops.show.master_families.master_products.index', [
        $masterFamily->masterShop->slug,
        $masterFamily->slug,
        'tab' => 'bulk_edit',
    ]));

    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Masters/MasterProducts')
            ->has('tabs.navigation.bulk_edit')
            ->has('taxPresetOptions')
            ->has(
                'bulk_edit.data.0',
                fn (AssertableInertia $row) => $row
                    ->has('code')
                    ->has('tax_preset')
                    ->etc()
            )
            ->etc()
    );
});

test('UI Index Master Products in family has pricing tab', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'PRTAB-DEP-'.uniqid(),
        'name' => 'Pricing Tab Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PRTAB-FAM-'.uniqid(),
        'name' => 'Pricing Tab Family',
    ]);
    $cheapAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PRTAB-AST-'.uniqid(),
        'name'    => 'Pricing Tab Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 12.5,
        'rrp'     => 30,
        'stocks'  => [],
    ]);
    $cheapAsset->updateQuietly(['effective_cost' => 4.1]);

    $response = get(route('grp.masters.master_shops.show.master_families.master_products.index', [
        $masterFamily->masterShop->slug,
        $masterFamily->slug,
        'tab' => 'pricing',
    ]));

    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Masters/MasterProducts')
            ->has('tabs.navigation.pricing')
            ->has('pricing.data')
            ->where('queryBuilderProps.pricing.columns', function ($columns) {
                $keys = collect($columns)->pluck('key');

                $column = collect($columns)->firstWhere('key', 'effective_cost');

                return $keys->search('effective_cost') === $keys->search('price') - 1
                    && $column['sortable'] === true
                    && $column['tooltip_icon'] === true
                    && str_contains($column['tooltip'], 'averaged by their sales of the product to outside customers');
            })
            ->has(
                'pricing.data.0',
                fn (AssertableInertia $row) => $row
                    ->has('code')
                    ->has('name')
                    ->has('effective_cost')
                    ->has('price')
                    ->has('rrp')
                    ->has('currency_code')
                    ->etc()
            )
            ->etc()
    );

    $dearAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PRTAB-AST2-'.uniqid(),
        'name'    => 'Pricing Tab Asset Dear',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 20,
        'rrp'     => 40,
        'stocks'  => [],
    ]);
    $dearAsset->updateQuietly(['effective_cost' => 6.53]);

    $codesSortedBy = fn (string $sort) => collect(get(route('grp.masters.master_shops.show.master_families.master_products.index', [
        $masterFamily->masterShop->slug,
        $masterFamily->slug,
        'tab'          => 'pricing',
        'pricing_sort' => $sort,
    ]))->assertOk()->inertiaProps()['pricing']['data'])->pluck('code')->all();

    expect($codesSortedBy('-effective_cost'))->toBe([$dearAsset->code, $cheapAsset->code])
        ->and($codesSortedBy('effective_cost'))->toBe([$cheapAsset->code, $dearAsset->code]);
});

test('master product RRP is edited per outer in dropshipping and per unit elsewhere', function (ShopTypeEnum $shopType, string $rrpLabel, bool $isDropship) {
    $masterShop = StoreMasterShop::make()->action(group(), [
        'type' => $shopType,
        'code' => 'RRPO-'.uniqid(),
        'name' => 'RRP Outer Master Shop',
    ]);
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'RRPO-DEP-'.uniqid(),
        'name' => 'RRP Outer Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'RRPO-FAM-'.uniqid(),
        'name' => 'RRP Outer Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'RRPO-AST-'.uniqid(),
        'name'    => 'RRP Outer Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 4.8,
        'rrp'     => 9.6,
        'units'   => 2,
        'stocks'  => [],
    ]);

    get(route('grp.masters.master_shops.show.master_products.composition', [
        'masterShop'    => $masterShop->slug,
        'masterProduct' => $masterAsset->slug,
    ]))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('formData.blueprint.2.fields.master_rrps.label', $rrpLabel)
            ->where('formData.blueprint.2.fields.master_rrps.perUnits', fn ($perUnits) => $isDropship ? $perUnits === null : $perUnits == $masterAsset->units)
            ->etc()
    );

    get(route('grp.masters.master_shops.show.master_families.master_products.index', [
        $masterShop->slug,
        $masterFamily->slug,
        'tab' => 'pricing',
    ]))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('pricing.data.0.is_dropship', $isDropship)
            ->etc()
    );
})->with([
    'dropshipping' => [ShopTypeEnum::DROPSHIPPING, 'RRP / Outer', true],
    'b2b'          => [ShopTypeEnum::B2B, 'RRP / Unit', false],
]);

test('UI Show Master Variant has pricing tab listing all variant products', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'VPRC-DEP-'.uniqid(),
        'name' => 'Variant Pricing Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'VPRC-FAM-'.uniqid(),
        'name' => 'Variant Pricing Family',
    ]);
    $leader = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'VPRC-LEAD-'.uniqid(),
        'name'    => 'Variant Leader',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'rrp'     => 20,
        'stocks'  => [],
    ]);
    $minion = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'VPRC-MIN-'.uniqid(),
        'name'    => 'Variant Minion',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 12,
        'rrp'     => 24,
        'stocks'  => [],
    ]);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id'         => $masterShop->group_id,
        'master_shop_id'   => $masterShop->id,
        'master_family_id' => $masterFamily->id,
        'code'             => $leader->code,
        'leader_id'        => $leader->id,
        'data'             => ['products' => []],
    ]);
    $masterVariant->stats()->create();
    $leader->updateQuietly(['master_variant_id' => $masterVariant->id, 'is_variant_leader' => true]);
    $minion->updateQuietly(['master_variant_id' => $masterVariant->id, 'is_main' => false, 'is_minion_variant' => true]);

    $response = get(route('grp.masters.master_shops.show.master_families.master_variants.show', [
        $masterShop->slug,
        $masterFamily->slug,
        $masterVariant->slug,
        'tab' => 'pricing',
    ]));

    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Masters/MasterVariant')
            ->has('tabs.navigation.pricing')
            ->has('pricingCurrencies')
            ->has('pricing.data', 2)
            ->has(
                'pricing.data.0',
                fn (AssertableInertia $row) => $row
                    ->has('code')
                    ->has('price')
                    ->has('rrp')
                    ->has('master_prices')
                    ->etc()
            )
            ->etc()
    );
});

test('master variant products tab is an ordering list that saves its order', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'VORD-DEP-'.uniqid(),
        'name' => 'Variant Order Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'VORD-FAM-'.uniqid(),
        'name' => 'Variant Order Family',
    ]);
    [$leader, $minion] = collect(['LEAD', 'MIN'])->map(fn (string $suffix) => StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'VORD-'.$suffix.'-'.uniqid(),
        'name'    => 'Variant '.$suffix,
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'rrp'     => 20,
        'stocks'  => [],
    ]))->all();

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id'         => $masterShop->group_id,
        'master_shop_id'   => $masterShop->id,
        'master_family_id' => $masterFamily->id,
        'code'             => $leader->code,
        'leader_id'        => $leader->id,
        'data'             => ['products' => []],
    ]);
    $masterVariant->stats()->create();
    $leader->updateQuietly(['master_variant_id' => $masterVariant->id, 'is_variant_leader' => true]);
    $minion->updateQuietly(['master_variant_id' => $masterVariant->id, 'is_main' => false, 'is_minion_variant' => true]);

    $productsTab = fn () => get(route('grp.masters.master_shops.show.master_families.master_variants.show', [
        $masterShop->slug,
        $masterFamily->slug,
        $masterVariant->slug,
        'tab' => 'products',
    ]))->assertOk()->viewData('page')['props'];

    $props = $productsTab();
    expect(collect($props['products'])->pluck('code')->all())->toBe([$leader->code, $minion->code])
        ->and($props['products'][0])->toHaveKeys(['url', 'status_icon', 'is_variant_leader'])
        ->and($props['reorderRoute']['name'])->toBe('grp.models.master_variant.reorder_products');

    \Pest\Laravel\patch(route('grp.models.master_variant.reorder_products', ['masterVariant' => $masterVariant->id]), ['products' => [
        ['id' => $minion->id, 'index' => 0],
        ['id' => $leader->id, 'index' => 1],
    ]])->assertSessionHasNoErrors()->assertRedirect();

    expect(collect($productsTab()['products'])->pluck('code')->all())->toBe([$minion->code, $leader->code]);
});

test('bulk update master assets prices applies per-unit rrp and skips independents', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'BLKPR-DEP-'.uniqid(),
        'name' => 'Bulk Prices Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'BLKPR-FAM-'.uniqid(),
        'name' => 'Bulk Prices Family',
    ]);

    $assetA = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'BLKPR-A-'.uniqid(),
        'name'    => 'Bulk A',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);
    $assetB = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'BLKPR-B-'.uniqid(),
        'name'    => 'Bulk B',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $assetA->updateQuietly([
        'units'       => 16,
        'master_rrps' => [
            'EUR' => ['value' => 10, 'independent' => false],
            'PLN' => ['value' => 300, 'independent' => true],
        ],
    ]);
    $assetB->updateQuietly(['units' => 2, 'master_rrps' => ['EUR' => ['value' => 5, 'independent' => false]]]);

    $foreignAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'BLKPR-X-'.uniqid(),
        'name'    => 'Bulk Foreign',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);
    $foreignGroup = \App\Actions\SysAdmin\Group\StoreGroup::make()->action(
        \App\Models\SysAdmin\Group::factory()->definition()
    );
    $foreignAsset->updateQuietly([
        'group_id'    => $foreignGroup->id,
        'master_rrps' => ['EUR' => ['value' => 5, 'independent' => false]],
    ]);

    Queue::fake();

    $result = \App\Actions\Masters\MasterAsset\UpdateBulkMasterAssetsPrices::make()->action([
        'ids'          => [$assetA->id, $assetB->id, $foreignAsset->id],
        'rrp_per_unit' => true,
        'master_rrps'  => [
            'EUR' => ['value' => 2, 'independent' => false],
            'PLN' => ['value' => 99, 'independent' => false],
            'HUF' => ['value' => null, 'independent' => false],
        ],
    ]);

    $assetA->refresh();
    $assetB->refresh();

    expect(data_get($assetA->master_rrps, 'EUR.value'))->toEqual(32)
        ->and(data_get($assetA->master_rrps, 'PLN.value'))->toBe(300)
        ->and(data_get($assetA->master_rrps, 'PLN.independent'))->toBeTrue()
        ->and(data_get($assetA->master_rrps, 'HUF'))->toBeNull()
        ->and(data_get($assetB->master_rrps, 'EUR.value'))->toEqual(4)
        ->and(data_get($assetB->master_rrps, 'PLN.value'))->toEqual(198)
        ->and(data_get($foreignAsset->refresh()->master_rrps, 'EUR.value'))->toBe(5)
        ->and($result['updated'])->toBe(2)
        ->and($result['skipped'])->toBe([$assetA->code => ['PLN']]);

    Queue::assertPushed(
        \Lorisleiva\Actions\Decorators\JobDecorator::class,
        2,
    );
});

test('hydrate effective cost costs an outer and weights it by the outside sales of the product, not those to sister companies', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'EFC-DEP-'.uniqid(),
        'name' => 'Effective Cost Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'EFC-FAM-'.uniqid(),
        'name' => 'Effective Cost Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'EFC-AST-'.uniqid(),
        'name'    => 'Effective Cost Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits()->first();
    $masterAsset->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 2]]);

    $orgStock = $this->organisation->orgStocks()->first();
    $tradeUnit->orgStocks()->syncWithoutDetaching([$orgStock->id => ['quantity' => 1]]);
    $orgStock->updateQuietly([
        'sku_value'                 => null,
        'lpp_per_sku'               => null,
        'current_supplier_sku_cost' => 6,
        'packed_in'                 => 2,
        'quantity_available'        => 50,
    ]);

    $asset         = $product->asset;
    $masterAssetId = $asset->master_asset_id;
    $asset->updateQuietly(['master_asset_id' => $masterAsset->id]);
    $series  = $asset->timeSeries()->firstOrCreate(['frequency' => \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::MONTHLY]);
    $records = fn (\Illuminate\Support\Carbon $month, float $external) => [
        'asset_time_series_id' => $series->id, 'frequency' => 'M', 'period' => $month->format('Y-m'), 'from' => $month->copy()->startOfMonth(), 'to' => $month->copy()->endOfMonth(),
        'sales_grp_currency_external' => $external, 'sales_grp_currency_internal' => 900,
    ];
    DB::table('asset_time_series_records')->where('asset_time_series_id', $series->id)->delete();
    DB::table('asset_time_series_records')->insert([
        $records(now()->startOfMonth(), 300),
        $records(now()->startOfMonth()->subMonths(11), 200),
        $records(now()->startOfMonth()->subMonths(12), 5000),
    ]);

    \App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateEffectiveCost::run($masterAsset->refresh());

    DB::table('asset_time_series_records')->where('asset_time_series_id', $series->id)->delete();
    $asset->updateQuietly(['master_asset_id' => $masterAssetId]);

    $exchange = \App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange::run(
        $this->organisation->currency,
        $this->organisation->group->currency
    );

    expect((float) $masterAsset->refresh()->effective_cost)
        ->toBe(round(6 / 2 * 2 * $exchange, 4))
        ->and(data_get($masterAsset->data, 'effective_cost_breakdown.trade_units.0.organisations.0'))
        ->toMatchArray(['source' => 'supplier', 'share' => 1, 'sales' => 500, 'excluded' => null, 'fifo' => null, 'lpp' => null, 'supplier' => round(6 / 2 * 2 * $exchange, 4)])
        ->and(data_get($masterAsset->data, 'effective_cost_breakdown.trade_units.0.weight'))->toBe('product')
        ->and(data_get($masterAsset->data, 'effective_cost_breakdown.flagged'))->toBeFalse();

    $showcaseCost = \App\Actions\Masters\MasterAsset\UI\GetMasterProductShowcase::run($masterAsset->refresh())['costBreakdown'];
    expect($showcaseCost['breakdown'])->toBe($masterAsset->data['effective_cost_breakdown'])
        ->and($showcaseCost['currency_code'])->toBe($this->organisation->group->currency->code);
});

test('effective cost counts the organisations selling the master shop, and the others only when no seller has a possible cost', function () {
    $line     = fn (int $organisationId, ?string $excluded = null) => ['organisation_id' => $organisationId, 'excluded' => $excluded];
    $excluded = fn (array $lines, array $sellingOrganisationIds) => array_column(MasterAssetHydrateEffectiveCost::keepSellers($lines, $sellingOrganisationIds), 'excluded');

    expect($excluded([$line(1), $line(2, 'no_cost'), $line(4)], [1, 2]))->toBe([null, 'no_cost', 'not_selling'])
        ->and($excluded([$line(1), $line(4)], [4]))->toBe(['not_selling', null])
        ->and($excluded([$line(1), $line(4, 'above_price')], [4]))->toBe([null, 'above_price'])
        ->and($excluded([$line(1, 'no_cost'), $line(4)], [1]))->toBe(['no_cost', null]);
});

test('effective cost weighs each organisation by its sales of the product, or of the whole master shop with too few of those', function () {
    $shares = fn (array $organisationIds, array $productSales, array $masterShopSales) => MasterAssetHydrateEffectiveCost::shares($organisationIds, $productSales, $masterShopSales);

    expect($shares([1, 2, 3], [1 => 600, 2 => 300, 3 => 100], [1 => 1000]))->toEqual(['product', [0.6, 0.3, 0.1]])
        ->and($shares([1, 2], [1 => 60, 2 => 39], [1 => 3000, 2 => 1000]))->toEqual(['master_shop', [0.75, 0.25]])
        ->and($shares([1, 2], [1 => 500, 2 => -50, 3 => 900], []))->toEqual(['product', [1, 0]])
        ->and($shares([1, 1, 2], [1 => 600, 2 => 400], []))->toEqual(['product', [0.3, 0.3, 0.4]])
        ->and($shares([1, 2], [], []))->toEqual(['equal', [0.5, 0.5]])
        ->and($shares([1, 1, 2], [], []))->toEqual(['equal', [0.25, 0.25, 0.5]])
        ->and($shares([1, 2], [], [3 => 5000]))->toEqual(['equal', [0.5, 0.5]]);
});

test('effective cost takes each organisation\'s FIFO stock value first, then last purchase price, then supplier cost', function () {
    $orgStock = fn (array $costs) => new \App\Models\Inventory\OrgStock($costs);

    expect(MasterAssetHydrateEffectiveCost::skuCostWithSource($orgStock(['sku_value' => 0.28, 'lpp_per_sku' => 1.69, 'current_supplier_sku_cost' => 2])))->toBe(['fifo', 0.28])
        ->and(MasterAssetHydrateEffectiveCost::skuCostWithSource($orgStock(['sku_value' => 0, 'lpp_per_sku' => 1.69, 'current_supplier_sku_cost' => 2])))->toBe(['lpp', 1.69])
        ->and(MasterAssetHydrateEffectiveCost::skuCostWithSource($orgStock(['current_supplier_sku_cost' => 2])))->toBe(['supplier', 2.0])
        ->and(MasterAssetHydrateEffectiveCost::skuCostWithSource($orgStock([])))->toBe([null, 0.0]);
});

test('effective cost leaves out only organisation values above the price, and flags organisations that disagree', function () {
    $excluded = fn (array $costs, float $price) => array_column(
        MasterAssetHydrateEffectiveCost::leaveOutOutliers(array_map(fn (float $cost) => ['cost' => $cost, 'excluded' => null], $costs), $price),
        'excluded'
    );

    // BLDB-01 on prod: three organisations cost a box of 255 as one unit
    expect($excluded([6.35, 1935.45, 1581.0, 2366.4], 43.70))->toBe([null, 'above_price', 'above_price', 'above_price'])
        // A little over the price is a real loss, not a mix-up: kept
        ->and($excluded([5.0, 3.0], 4.50))->toBe([null, null])
        // ACTC-13 on prod: two organisations about £2 an outer, two about £12: all kept, flagged
        ->and($excluded([11.34, 1.68, 2.46, 13.62], 36.60))->toBe([null, null, null, null])
        ->and(MasterAssetHydrateEffectiveCost::areFarApart([1.89, 0.28, 0.41, 2.27]))->toBeTrue()
        ->and(MasterAssetHydrateEffectiveCost::areFarApart([3.3, 2.7, 3.0]))->toBeFalse()
        ->and(MasterAssetHydrateEffectiveCost::areFarApart([3.3]))->toBeFalse()
        // Every organisation above the price is left to the above-price flag
        ->and($excluded([1741.65, 1750.01], 43.70))->toBe([null, null]);
});

test('ask to fix suggests whoever last changed the SKO packing, else the products department', function () {
    createProduct($this->shop);
    $orgStock = $this->organisation->orgStocks()->first();
    DB::table('audits')->where('auditable_type', 'OrgStock')->where('auditable_id', $orgStock->id)->delete();

    expect(\App\Actions\Masters\MasterAsset\Json\GetOrgStockPackingFixer::run($orgStock))
        ->toMatchArray(['assignee' => null, 'reason' => null, 'department' => 'products']);

    $audit = fn (\App\Models\SysAdmin\User $user, array $newValues) => DB::table('audits')->insert([
        'group_id' => $orgStock->group_id, 'organisation_id' => $orgStock->organisation_id, 'tags' => '[]',
        'auditable_type' => 'OrgStock', 'auditable_id' => $orgStock->id, 'user_type' => 'User', 'user_id' => $user->id,
        'event' => 'updated', 'old_values' => '{}', 'new_values' => json_encode($newValues), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $audit($this->user, ['packed_in' => 6]);
    $audit($this->user, ['name' => 'renamed']);

    $fixer = \App\Actions\Masters\MasterAsset\Json\GetOrgStockPackingFixer::run($orgStock);
    expect($fixer['assignee']['id'])->toBe($this->user->id)
        ->and($fixer['reason'])->toStartWith('Last changed its packing');
});

test('cost breakdown figures link to where they come from, else to the SKO', function () {
    createWarehouse();
    createProduct($this->shop);
    $orgStock = $this->organisation->orgStocks()->first();
    $url      = fn (string $target) => \App\Actions\Masters\MasterAsset\Json\RedirectFromOrgStockCost::run($orgStock, $target)->getTargetUrl();

    expect($url('sko'))->toEndWith('/inventory/stocks/all/'.$orgStock->slug)
        ->and($url('fifo'))->toEndWith('/inventory/stocks/all/'.$orgStock->slug.'/stock-history?tab=fifo');

    DB::table('stock_delivery_items')->where('org_stock_id', $orgStock->id)->delete();
    DB::table('org_stock_movements')->where('org_stock_id', $orgStock->id)->where('type', 'purchase')->update(['parent_type' => null, 'parent_id' => null]);
    expect($url('last_purchase'))->toBe($url('sko'));
});

test('effective cost hydrator is scheduled nightly and queued low-priority', function () {
    expect(\App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateEffectiveCost::make()->jobQueue)
        ->toBe('low-priority');

    config(['app.master' => true]);
    $schedule = new \Illuminate\Console\Scheduling\Schedule();
    $kernel   = app(\App\Console\Kernel::class);
    (function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        $this->schedule($schedule);
    })->call($kernel, $schedule);

    expect(
        collect($schedule->events())->contains(
            fn ($event) => str_contains($event->command ?? '', 'master_assets:hydrate_effective_cost')
                && $event->expression === '30 2 * * *'
        )
    )->toBeTrue();
});

test('UI Edit Master Product with a trade unit not linked to a stock', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'NOSTK-DEPT-'.uniqid(),
        'name' => 'No Stock Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'NOSTK-FAM-'.uniqid(),
        'name' => 'No Stock Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'NOSTK-AST-'.uniqid(),
        'name'    => 'No Stock Master Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());
    $masterAsset->tradeUnits()->attach($tradeUnit->id, ['quantity' => 3]);

    expect(
        DB::table('model_has_trade_units')
            ->where('model_type', 'Stock')
            ->where('trade_unit_id', $tradeUnit->id)
            ->exists()
    )->toBeFalse();

    $response = get(
        route('grp.masters.master_shops.show.master_products.composition', [
            'masterShop'    => $masterShop->slug,
            'masterProduct' => $masterAsset->slug,
        ])
    );

    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page->where(
            'formData.blueprint.0.fields.trade_units.value',
            fn ($tradeUnits) => collect($tradeUnits)->count() === 1
                && collect($tradeUnits)->every(fn ($tradeUnit) => $tradeUnit['packed_in'] == 1)
        )->etc()
    );

    $masterAsset->load('tradeUnits');
    $showcase = GetMasterProductShowcase::run($masterAsset);

    expect($showcase['trade_units'])->toHaveCount(1)
        ->and($showcase['trade_units'][0])->toHaveKey('pick_fractional');
});

test('showcase pick fraction follows org stock packing over group stock packing', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'PCK-DEPT-'.uniqid(),
        'name' => 'Packing Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PCK-FAM-'.uniqid(),
        'name' => 'Packing Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PCK-AST-'.uniqid(),
        'name'    => 'Packing Master Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits()->first();
    $masterAsset->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);

    DB::table('model_has_trade_units')
        ->where('model_type', 'Stock')
        ->where('trade_unit_id', $tradeUnit->id)
        ->update(['quantity' => 12]);

    $orgStock = $this->organisation->orgStocks()->first();
    $tradeUnit->orgStocks()->syncWithoutDetaching([$orgStock->id => ['quantity' => 1]]);

    $masterAsset->refresh()->load('tradeUnits');

    expect($masterAsset->getEffectiveStockPackedInByTradeUnit())->toBe([$tradeUnit->id => 1.0])
        ->and($product->load('tradeUnits')->getEffectiveStockPackedInByTradeUnit())->toBe([$tradeUnit->id => 1.0]);

    $showcase = GetMasterProductShowcase::run($masterAsset);
    expect($showcase['trade_units'][0]['pick_fractional'])->toEqual([1, [0, 1]]);
});


// ADDITIONAL MASTER ASSET ACTIONS

test('DeleteMasterAsset force deletes a master asset', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'DMA-DEPT-'.uniqid(),
        'name' => 'Delete Master Asset Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'DMA-FAM-'.uniqid(),
        'name' => 'Delete Master Asset Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'DMA-AST-'.uniqid(),
        'name'    => 'Delete Master Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $masterAssetId = $masterAsset->id;

    DeleteMasterAsset::make()->handle($masterAsset);

    expect(MasterAsset::find($masterAssetId))->toBeNull();
});

test('DeleteMasterAsset soft deletes when forceDelete is false', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'DMAS-DEPT-'.uniqid(),
        'name' => 'Soft Delete Master Asset Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'DMAS-FAM-'.uniqid(),
        'name' => 'Soft Delete Master Asset Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'DMAS-AST-'.uniqid(),
        'name'    => 'Soft Delete Master Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    DeleteMasterAsset::make()->handle($masterAsset, false);

    $this->assertSoftDeleted('master_assets', ['id' => $masterAsset->id]);
});

test('CheckMasterAssetTradeUnitOrgStockExistence returns true when no trade units are checked', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'CMA-DEPT-'.uniqid(),
        'name' => 'Check Master Asset Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'CMA-FAM-'.uniqid(),
        'name' => 'Check Master Asset Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'CMA-AST-'.uniqid(),
        'name'    => 'Check Master Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $isValid = CheckMasterAssetTradeUnitOrgStockExistence::make()->handle($masterAsset, ['trade_units' => []]);

    expect($isValid)->toBeTrue();
});

test('UpdateBulkMasterProduct updates rrp, price and unit label for multiple master products', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'UBP-DEPT-'.uniqid(),
        'name' => 'Update Bulk Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'UBP-FAM-'.uniqid(),
        'name' => 'Update Bulk Family',
    ]);
    $masterAssetOne = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'UBP-AST1-'.uniqid(),
        'name'    => 'Bulk Asset 1',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'unit'    => 'each',
        'stocks'  => [],
    ]);
    $masterAssetTwo = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'UBP-AST2-'.uniqid(),
        'name'    => 'Bulk Asset 2',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 20,
        'unit'    => 'each',
        'stocks'  => [],
    ]);

    UpdateBulkMasterProduct::make()->handle([
        'products' => [
            ['id' => $masterAssetOne->id, 'rrp' => 15, 'price' => 12, 'unit' => 'ball'],
            ['id' => $masterAssetTwo->id, 'rrp' => 25, 'price' => 22, 'unit' => 'ball'],
        ],
    ]);

    expect((int)$masterAssetOne->refresh()->price)->toBe(12)
        ->and((int)$masterAssetOne->rrp)->toBe(15)
        ->and((int)$masterAssetTwo->refresh()->price)->toBe(22)
        ->and((int)$masterAssetTwo->rrp)->toBe(25)
        ->and($masterAssetOne->unit)->toBe('ball')
        ->and($masterAssetTwo->unit)->toBe('ball');
});

test('bulk trade unit quantity sets units through the master update and reports no open orders', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'BTQ-DEPT-'.uniqid(),
        'name' => 'Bulk Quantity Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'BTQ-FAM-'.uniqid(),
        'name' => 'Bulk Quantity Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'BTQ-AST-'.uniqid(),
        'name'    => 'Bulk Quantity Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'unit'    => 'piece',
        'stocks'  => [],
    ]);
    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());

    UpdateMasterAsset::make()->action($masterAsset, ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 10]]]);

    expect((float) $masterAsset->refresh()->units)->toBe(10.0)
        ->and((float) $masterAsset->price)->toBe(10.0)
        ->and($masterAsset->unit)->toBe('piece');

    getJson(route('grp.json.master_assets.open_orders_affected_by_units_change', ['ids' => [$masterAsset->id]]))
        ->assertSuccessful()
        ->assertExactJson([(string) $masterAsset->id => 0]);
});

test('handing units back to the composition reads them off a single trade unit and reaches the products, HELP-4190', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'HBU-DEPT-'.uniqid(),
        'name' => 'Hand Back Units Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'HBU-FAM-'.uniqid(),
        'name' => 'Hand Back Units Family',
    ]);
    $storeMaster = fn (string $code) => StoreMasterAsset::make()->action($masterFamily, [
        'code'    => $code.uniqid(),
        'name'    => 'Hand Back Units '.$code,
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'unit'    => 'piece',
        'stocks'  => [],
    ]);
    $giftSet   = $storeMaster('HBU-ST-');
    $tenMl     = $storeMaster('HBU-10ml-');
    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());
    $bulkOil   = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());
    $bulkOil->updateQuietly(['is_divisible' => true]);
    UpdateMasterAsset::make()->action($giftSet, ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 3]]]);
    UpdateMasterAsset::make()->action($tenMl, ['trade_units' => [['id' => $bulkOil->id, 'quantity' => 0.01]]]);

    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['master_product_id' => $giftSet->id, 'units' => 1, 'has_independent_units' => true, 'not_follow_master_trade_units' => false]);
    $giftSet->refresh()->updateQuietly(['units' => 1, 'has_independent_units' => true]);
    $tenMl->refresh()->updateQuietly(['units' => 1, 'has_independent_units' => true]);

    UpdateMasterAsset::make()->action($tenMl, ['trade_units' => [['id' => $bulkOil->id, 'quantity' => 0.01]]]);
    expect((float) $tenMl->refresh()->units)->toBe(1.0)
        ->and($tenMl->has_independent_units)->toBeTrue();

    UpdateMasterAsset::make()->action($giftSet, ['units' => 1, 'has_independent_units' => false]);

    expect((float) $giftSet->refresh()->units)->toBe(3.0)
        ->and($giftSet->has_independent_units)->toBeFalse()
        ->and((float) $product->refresh()->units)->toBe(3.0)
        ->and($product->has_independent_units)->toBeFalse();
});

test('changing the composition flags the master price for review until prices are saved, HELP-3496', function () {
    Queue::fake();
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'PRV-DEPT-'.uniqid(),
        'name' => 'Price Review Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PRV-FAM-'.uniqid(),
        'name' => 'Price Review Family',
    ]);
    $masterAssets = collect([9, 10, 11, 157.19])->map(fn ($price) => StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PRV-AST-'.uniqid(),
        'name'    => 'Price Review Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => $price,
        'unit'    => 'piece',
        'stocks'  => [],
    ]));
    $masterAsset = $masterAssets->first();
    $tradeUnitA  = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());
    $tradeUnitB  = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());

    expect(\App\Actions\Masters\MasterAsset\GetMasterAssetPriceOutlier::familyUnitPriceMedian($masterFamily->id))->toBe(10.5);

    UpdateMasterAsset::make()->action($masterAsset, ['trade_units' => [['id' => $tradeUnitA->id, 'quantity' => 1]]]);
    expect($masterAsset->refresh()->price_review)->toBe('composition_changed');

    \App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices::make()->action($masterAsset, [
        'master_prices' => ['EUR' => ['value' => 10, 'independent' => false]],
    ]);
    expect($masterAsset->refresh()->price_review)->toBeNull();

    UpdateMasterAsset::make()->action($masterAsset, ['name' => 'Renamed', 'trade_units' => [['id' => $tradeUnitA->id, 'quantity' => 1]]]);
    expect($masterAsset->refresh()->price_review)->toBeNull();

    UpdateMasterAsset::make()->action($masterAsset, ['trade_units' => [['id' => $tradeUnitA->id, 'quantity' => 1], ['id' => $tradeUnitB->id, 'quantity' => 1]]]);
    expect($masterAsset->refresh()->price_review)->toBe('composition_changed');
});

test('UpdateMultipleMasterProductsFamily moves master assets to a new family', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'UMF-DEPT-'.uniqid(),
        'name' => 'Update Multiple Family Department',
    ]);
    $masterFamilyOld = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'UMF-FAM-OLD-'.uniqid(),
        'name' => 'Old Family',
    ]);
    $masterFamilyNew = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'UMF-FAM-NEW-'.uniqid(),
        'name' => 'New Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamilyOld, [
        'code'    => 'UMF-AST-'.uniqid(),
        'name'    => 'Asset To Move',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    UpdateMultipleMasterProductsFamily::make()->handle($masterFamilyNew, [
        'master_assets' => [$masterAsset->id],
    ]);

    expect($masterAsset->refresh()->master_family_id)->toBe($masterFamilyNew->id);
});

test('pre-order settings saved on a master family apply to every master product in it', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, ['code' => 'PREFAM-DEPT-'.uniqid(), 'name' => 'Pre-order Department']);
    $masterFamily     = StoreMasterFamily::make()->action($masterDepartment, ['code' => 'PREFAM-'.uniqid(), 'name' => 'Pre-order Family']);

    $masterAssets = collect([1, 2])->map(fn (int $index) => StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PREFAM-AST-'.$index.'-'.uniqid(),
        'name'    => 'Pre-order asset '.$index,
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]));
    UpdateMasterAsset::make()->action($masterAssets[0], ['pre_order_lead_time_days' => 7, 'is_back_order' => true]);

    $editRoute = route('grp.masters.master_shops.show.master_families.edit', [$masterShop->slug, $masterFamily->slug]);

    get($editRoute)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('extraSections', fn ($sections) => collect($sections)->contains(
            fn ($section) => data_get($section, 'fields.pre_order_lead_time_days') !== null
                && data_get($section, 'fields.pre_order_lead_time_days.value') === null
                && data_get($section, 'fields.is_back_order.value') === false
        )));

    UpdateMasterProductCategory::make()->action($masterFamily, ['is_back_order' => true, 'pre_order_lead_time_days' => 14]);

    $masterAssets->each(fn (MasterAsset $masterAsset) => expect($masterAsset->refresh())
        ->is_back_order->toBeTrue()
        ->pre_order_lead_time_days->toBe(14));

    get($editRoute)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('extraSections', fn ($sections) => collect($sections)->contains(
            fn ($section) => data_get($section, 'fields.pre_order_lead_time_days.value') === 14
                && data_get($section, 'fields.is_back_order.value') === true
        )));
});


// ADDITIONAL MASTER COLLECTION ACTIONS

test('DetachMasterCollectionFromModel detaches a master collection from a department', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'DMC-DEPT-'.uniqid(),
        'name' => 'Detach Master Collection Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'DMC-FAM-'.uniqid(),
        'name' => 'Detach Master Collection Family',
    ]);
    $masterCollection = StoreMasterCollection::make()->action($masterFamily, [
        'code' => 'DMC-COL-'.uniqid(),
        'name' => 'Detach Master Collection',
    ]);

    AttachMasterCollectionToModel::make()->action($masterDepartment, $masterCollection);

    expect($masterDepartment->masterCollections()->where('master_collections.id', $masterCollection->id)->exists())->toBeTrue();

    DetachMasterCollectionFromModel::make()->handle($masterDepartment, $masterCollection, false);

    expect($masterDepartment->masterCollections()->where('master_collections.id', $masterCollection->id)->exists())->toBeFalse();
});

test('master family locks only the webpages of the selected websites', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, ['code' => 'LOCKDEP-'.uniqid(), 'name' => 'Lock Dept']);
    $masterFamily     = StoreMasterFamily::make()->action($masterDepartment, ['code' => 'LOCKFAM-'.uniqid(), 'name' => 'Lock Family']);

    createProduct($this->shop);
    createWebsite($this->shop);
    $department = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();

    $makeFamily = fn () => StoreProductCategory::make()->action($department, array_merge(
        ProductCategory::factory()->definition(),
        ['type' => ProductCategoryTypeEnum::FAMILY->value]
    ));

    $selectedFamily   = $makeFamily();
    $translatedFamily = $makeFamily();
    $unrelatedFamily  = $makeFamily();

    $selectedWebpage   = StoreProductCategoryWebpage::make()->action($selectedFamily);
    $translatedWebpage = StoreProductCategoryWebpage::make()->action($translatedFamily);
    $unrelatedWebpage  = StoreProductCategoryWebpage::make()->action($unrelatedFamily);

    $selectedFamily->updateQuietly(['master_product_category_id' => $masterFamily->id]);
    $translatedFamily->updateQuietly(['master_product_category_id' => $masterFamily->id]);

    $user = $this->adminGuest->getUser();

    $webpageLocks = GetMasterFamilyWebpageLocks::run($masterFamily, $user);
    expect(collect($webpageLocks['webpages'])->pluck('id')->all())->toEqualCanonicalizing([$selectedWebpage->id, $translatedWebpage->id])
        ->and(collect($webpageLocks['webpages'])->every(fn (array $webpage) => !$webpage['is_locked']))->toBeTrue();

    $this->postJson(route('grp.models.master_product_category.lock_webpages', $masterFamily->id), [
        'webpage_ids' => [$selectedWebpage->id, $unrelatedWebpage->id],
        'reason'      => 'Final copy approved',
    ])->assertSuccessful();

    $selectedWebpage->refresh();
    expect($selectedWebpage->isLocked())->toBeTrue()
        ->and($selectedWebpage->locked_by_user_id)->toBe($user->id)
        ->and($selectedWebpage->lock_data['scope'])->toBe('master_family')
        ->and($selectedWebpage->lock_data['master_product_category_id'])->toBe($masterFamily->id)
        ->and($translatedWebpage->fresh()->isLocked())->toBeFalse()
        ->and($unrelatedWebpage->fresh()->isLocked())->toBeFalse();

    $selectedWebpage = LockWebpage::make()->action($selectedWebpage, $user, ['reason' => 'Reason updated on the webpage']);
    expect($selectedWebpage->lock_data['scope'])->toBe('master_family');

    $this->postJson(route('grp.models.master_product_category.lock_webpages', $masterFamily->id), ['reason' => 'Nothing picked'])
        ->assertStatus(422)->assertJsonValidationErrors('webpage_ids');

    $singleWebpage = LockWebpage::make()->action($translatedWebpage->fresh(), $user, ['reason' => 'This page only']);
    expect($singleWebpage->lock_data['scope'])->toBe('webpage');

    $this->postJson(route('grp.models.master_product_category.unlock_webpages', $masterFamily->id), ['webpage_ids' => [$selectedWebpage->id]])
        ->assertStatus(422)->assertJsonValidationErrors('reason');

    $this->postJson(route('grp.models.master_product_category.unlock_webpages', $masterFamily->id), [
        'webpage_ids' => [$selectedWebpage->id, $unrelatedWebpage->id],
        'reason'      => 'Copy needs updating',
    ])->assertSuccessful();

    expect($selectedWebpage->fresh()->isLocked())->toBeFalse()
        ->and($selectedWebpage->fresh()->lock_data['unlock_reason'])->toBe('Copy needs updating')
        ->and($translatedWebpage->fresh()->isLocked())->toBeTrue();
});

test('DetachMasterModelFromMasterCollection detaches a master family from a master collection', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'DMM-DEPT-'.uniqid(),
        'name' => 'Detach Model Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'DMM-FAM-'.uniqid(),
        'name' => 'Detach Model Family',
    ]);
    $masterCollection = StoreMasterCollection::make()->action($masterFamily, [
        'code' => 'DMM-COL-'.uniqid(),
        'name' => 'Detach Model Collection',
    ]);

    AttachModelToMasterCollection::make()->action($masterCollection, $masterFamily);

    expect($masterCollection->masterFamilies()->where('master_product_categories.id', $masterFamily->id)->exists())->toBeTrue();

    DetachMasterModelFromMasterCollection::make()->handle($masterCollection, $masterFamily, false);

    expect($masterCollection->masterFamilies()->where('master_product_categories.id', $masterFamily->id)->exists())->toBeFalse();
});

test('AttachMultipleParentsToAMasterCollection attaches departments and shops', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'AMP-DEPT-'.uniqid(),
        'name' => 'Attach Multiple Parents Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'AMP-FAM-'.uniqid(),
        'name' => 'Attach Multiple Parents Family',
    ]);
    $masterCollection = StoreMasterCollection::make()->action($masterFamily, [
        'code' => 'AMP-COL-'.uniqid(),
        'name' => 'Attach Multiple Parents Collection',
    ]);

    AttachMultipleParentsToAMasterCollection::make()->handle($masterCollection, [
        'departments' => [$masterDepartment->id],
    ]);

    expect($masterDepartment->masterCollections()->where('master_collections.id', $masterCollection->id)->exists())->toBeTrue();
});


// ADDITIONAL MASTER PRODUCT CATEGORY ACTIONS

test('DeleteMasterProductCategory force deletes a master sub department without children', function () {
    $masterShop      = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'DPC-DEPT-'.uniqid(),
        'name' => 'Delete Product Category Department',
    ]);
    $masterSubDepartment = StoreMasterSubDepartment::make()->action($masterDepartment, [
        'code' => 'DPC-SUB-'.uniqid(),
        'name' => 'Delete Product Category SubDepartment',
    ], false);

    $masterSubDepartmentId = $masterSubDepartment->id;

    DeleteMasterProductCategory::make()->handle($masterSubDepartment, true);

    expect(MasterProductCategory::find($masterSubDepartmentId))->toBeNull();
});

test('DeleteMasterProductCategory deletes empty shop categories and keeps the ones with products', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, ['code' => 'DMC-DEPT-'.uniqid(), 'name' => 'Delete Cascade Department']);
    $masterFamily     = StoreMasterFamily::make()->action($masterDepartment, ['code' => 'DMC-FAM-'.uniqid(), 'name' => 'Delete Cascade Family']);

    [, $product] = createProduct($this->shop);
    $department  = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();
    $emptyFamily = StoreProductCategory::make()->action($department, array_merge(
        ProductCategory::factory()->definition(),
        ['type' => ProductCategoryTypeEnum::FAMILY->value]
    ));
    $familyWithProducts = $product->family;

    $emptyFamily->updateQuietly(['master_product_category_id' => $masterFamily->id]);
    $familyWithProducts->updateQuietly(['master_product_category_id' => $masterFamily->id]);

    expect(fn () => DeleteMasterProductCategory::make()->action($masterFamily))->toThrow(\Illuminate\Validation\ValidationException::class);

    DeleteMasterProductCategory::make()->handle($masterFamily);

    expect(ProductCategory::find($emptyFamily->id))->toBeNull()
        ->and(ProductCategory::find($familyWithProducts->id))->not->toBeNull()
        ->and(MasterProductCategory::find($masterFamily->id))->toBeNull()
        ->and($familyWithProducts->fresh()->master_product_category_id)->toBeNull();
});

test('AttachMasterFamiliesToMasterDepartment moves families under a department', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'AFD-DEPT-'.uniqid(),
        'name' => 'Attach Families Department',
    ]);
    $otherDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'AFD-DEPT2-'.uniqid(),
        'name' => 'Attach Families Other Department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($otherDepartment, [
        'code' => 'AFD-FAM-'.uniqid(),
        'name' => 'Attach Families Family',
    ]);

    AttachMasterFamiliesToMasterDepartment::make()->handle($masterDepartment, [
        'master_families' => [$masterFamily->id],
    ]);

    expect($masterFamily->refresh()->master_department_id)->toBe($masterDepartment->id);
});

test('AttachMasterFamiliesToMasterSubDepartment moves families under a sub department', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'AFS-DEPT-'.uniqid(),
        'name' => 'Attach Families SubDepartment Department',
    ]);
    $masterSubDepartment = StoreMasterSubDepartment::make()->action($masterDepartment, [
        'code' => 'AFS-SUB-'.uniqid(),
        'name' => 'Attach Families SubDepartment',
    ], false);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'AFS-FAM-'.uniqid(),
        'name' => 'Attach Families SubDepartment Family',
    ]);

    AttachMasterFamiliesToMasterSubDepartment::make()->handle($masterSubDepartment, [
        'master_families' => [$masterFamily->id],
    ]);

    expect($masterFamily->refresh()->master_sub_department_id)->toBe($masterSubDepartment->id)
        ->and($masterFamily->master_department_id)->toBe($masterDepartment->id);
});

test('UpdateMasterFamilyMasterDepartment reassigns a family to another department', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartmentOld = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'UFD-DEPT-OLD-'.uniqid(),
        'name' => 'Update Family Department Old',
    ]);
    $masterDepartmentNew = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'UFD-DEPT-NEW-'.uniqid(),
        'name' => 'Update Family Department New',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartmentOld, [
        'code' => 'UFD-FAM-'.uniqid(),
        'name' => 'Update Family Department Family',
    ]);

    $updatedFamily = UpdateMasterFamilyMasterDepartment::make()->handle($masterFamily, [
        'master_department_id' => $masterDepartmentNew->id,
    ]);

    expect($updatedFamily->master_department_id)->toBe($masterDepartmentNew->id)
        ->and($updatedFamily->master_sub_department_id)->toBeNull();
});

test('UpdateMasterFamilyMasterSubDepartment reassigns a family to a sub department', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'UFS-DEPT-'.uniqid(),
        'name' => 'Update Family SubDepartment Department',
    ]);
    $masterSubDepartment = StoreMasterSubDepartment::make()->action($masterDepartment, [
        'code' => 'UFS-SUB-'.uniqid(),
        'name' => 'Update Family SubDepartment',
    ], false);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'UFS-FAM-'.uniqid(),
        'name' => 'Update Family SubDepartment Family',
    ]);

    $updatedFamily = UpdateMasterFamilyMasterSubDepartment::make()->handle($masterFamily, [
        'master_sub_department_id' => $masterSubDepartment->id,
    ]);

    expect($updatedFamily->master_sub_department_id)->toBe($masterSubDepartment->id)
        ->and($updatedFamily->master_department_id)->toBe($masterDepartment->id);
});

test('UpdateMasterSubDepartmentMasterDepartment reassigns a sub department to another department', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartmentOld = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'USD-DEPT-OLD-'.uniqid(),
        'name' => 'Update SubDepartment Department Old',
    ]);
    $masterDepartmentNew = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'USD-DEPT-NEW-'.uniqid(),
        'name' => 'Update SubDepartment Department New',
    ]);
    $masterSubDepartment = StoreMasterSubDepartment::make()->action($masterDepartmentOld, [
        'code' => 'USD-SUB-'.uniqid(),
        'name' => 'Update SubDepartment',
    ], false);

    $updatedSubDepartment = UpdateMasterSubDepartmentMasterDepartment::make()->handle($masterSubDepartment, [
        'master_department_id' => $masterDepartmentNew->id,
    ]);

    expect($updatedSubDepartment->master_department_id)->toBe($masterDepartmentNew->id);
});

test('UpdateMasterSubDepartmentsMasterDepartment reassigns multiple sub departments', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartmentOld = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'USDS-DEPT-OLD-'.uniqid(),
        'name' => 'Update SubDepartments Department Old',
    ]);
    $masterDepartmentNew = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'USDS-DEPT-NEW-'.uniqid(),
        'name' => 'Update SubDepartments Department New',
    ]);
    $masterSubDepartmentOne = StoreMasterSubDepartment::make()->action($masterDepartmentOld, [
        'code' => 'USDS-SUB1-'.uniqid(),
        'name' => 'Update SubDepartments One',
    ], false);
    $masterSubDepartmentTwo = StoreMasterSubDepartment::make()->action($masterDepartmentOld, [
        'code' => 'USDS-SUB2-'.uniqid(),
        'name' => 'Update SubDepartments Two',
    ], false);

    $result = UpdateMasterSubDepartmentsMasterDepartment::make()->handle($masterDepartmentNew, [
        'master_sub_department_ids' => [$masterSubDepartmentOne->id, $masterSubDepartmentTwo->id],
    ]);

    expect($result)->toBeTrue()
        ->and($masterSubDepartmentOne->refresh()->master_department_id)->toBe($masterDepartmentNew->id)
        ->and($masterSubDepartmentTwo->refresh()->master_department_id)->toBe($masterDepartmentNew->id);
});


// ADDITIONAL MASTER SHOP ACTIONS

test('GetMasterShopTimeSeriesStats returns stats data for the group master shops', function () {
    createFreshMasterShop();

    $stats = GetMasterShopTimeSeriesStats::make()->handle($this->group);

    expect($stats)->toBeArray()
        ->and(count($stats))->toBeGreaterThanOrEqual(1)
        ->and($stats[0])->toHaveKey('slug')
        ->and($stats[0])->toHaveKey('group_slug');
});

test('HydrateMasterShopSales hydrates orders stats for a master shop', function () {
    $masterShop = createFreshMasterShop();

    HydrateMasterShopSales::make()->handle($masterShop);

    expect($masterShop->refresh())->toBeInstanceOf(MasterShop::class);
});

test('master shop price exchanges default and seeder', function () {
    $masterShop = StoreMasterShop::make()->action($this->group, [
        'code' => 'AW',
        'name' => 'Ancient Wisdom Master',
        'type' => ShopTypeEnum::B2B,
    ]);

    expect($masterShop->price_exchanges)->toBe([]);

    (new \Database\Seeders\MasterShopPriceExchangesSeeder())->run();
    $masterShop->refresh();

    expect($masterShop->price_exchanges)->toHaveKeys(['GBP', 'EUR', 'PLN', 'CZK', 'HUF', 'RON', 'SEK', 'UAH'])
        ->and($masterShop->price_exchanges['EUR']['is_major'])->toBeTrue()
        ->and($masterShop->price_exchanges['SEK'])->toEqualCanonicalizing(['is_major' => false, 'major' => 'EUR', 'exchange' => 11, 'fraction_digits' => 0])
        ->and($masterShop->price_exchanges['PLN']['exchange'])->toBe(4.3);
});

test('update master shop price exchange recalculates minor prices', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'PXDEP-'.uniqid(),
        'name' => 'Price Exchange Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PXFAM-'.uniqid(),
        'name' => 'Price Exchange Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PXAST-'.uniqid(),
        'name'    => 'Price Exchange Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $masterAsset->updateQuietly([
        'master_prices' => [
            'EUR' => ['value' => 10, 'independent' => false],
            'SEK' => ['value' => 100, 'independent' => false],
        ]
    ]);

    $masterShop->update(['price_exchanges' => ['EUR' => ['is_major' => true]]]);

    $masterShop = \App\Actions\Masters\MasterShop\UpdateMasterShopPriceExchange::make()->action($masterShop, [
        'currency' => 'SEK',
        'is_major' => false,
        'major'    => 'EUR',
        'exchange' => 11,
    ]);

    $masterAsset->refresh();

    expect($masterShop->price_exchanges['SEK'])->toEqualCanonicalizing(['is_major' => false, 'major' => 'EUR', 'exchange' => 11, 'fraction_digits' => 2])
        ->and(data_get($masterAsset->master_prices, 'SEK.value'))->toBe('110');

    $masterAsset->updateQuietly([
        'master_prices' => [
            'EUR' => ['value' => 10, 'independent' => false],
            'SEK' => ['value' => 200, 'independent' => true],
        ]
    ]);

    \App\Actions\Masters\MasterShop\RecalculateMasterShopMinorCurrencyPrices::run($masterShop, 'SEK');
    $masterAsset->refresh();

    expect(data_get($masterAsset->master_prices, 'SEK.value'))->toBe(200);

    expect(fn () => \App\Actions\Masters\MasterShop\UpdateMasterShopPriceExchange::make()->action($masterShop, [
        'currency' => 'EUR',
        'is_major' => false,
        'major'    => 'SEK',
        'exchange' => 0.09,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('updating master prices cascades to children, updates baskets and breaks webpage cache', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'CASCDEP-'.uniqid(),
        'name' => 'Cascade Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'CASCFAM-'.uniqid(),
        'name' => 'Cascade Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'CASCAST-'.uniqid(),
        'name'    => 'Cascade Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    [, $product] = createProduct($this->shop);
    $currencyCode = $this->shop->currency->code;

    $website = createWebsite($this->shop);
    $webpage = \App\Actions\Web\Webpage\StoreWebpage::make()->action(
        $website->storefront,
        \App\Models\Web\Webpage::factory()->definition()
    );

    $this->shop->updateQuietly(['master_shop_id' => $masterShop->id]);
    $product->updateQuietly([
        'master_product_id' => $masterAsset->id,
        'units'             => 1,
    ]);
    $webpage->updateQuietly([
        'model_type' => 'Product',
        'model_id'   => $product->id,
    ]);

    $cacheKeyIn  = config('iris.cache.webpage.prefix').'_'.$webpage->website_id.'_in_'.$webpage->id;
    $cacheKeyOut = config('iris.cache.webpage.prefix').'_'.$webpage->website_id.'_out_'.$webpage->id;
    Cache::put($cacheKeyIn, 'cached-page', 600);
    Cache::put($cacheKeyOut, 'cached-page', 600);

    Queue::fake();
    config(['iris.cache.varnish' => true, 'iris.cache.varnish_hosts' => ['http://varnish.test']]);
    \Illuminate\Support\Facades\Http::fake();

    \App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices::make()->action($masterAsset, [
        'master_prices' => [$currencyCode => ['value' => 123.45, 'independent' => false]],
        'master_rrps'   => [$currencyCode => ['value' => 199.99, 'independent' => false]],
    ]);

    $product->refresh();
    expect((float) $product->price)->toBe(123.45)
        ->and((float) $product->rrp)->toBe(199.99)
        ->and(Cache::has($cacheKeyIn))->toBeFalse()
        ->and(Cache::has($cacheKeyOut))->toBeFalse();

    \Illuminate\Support\Facades\Http::assertSentCount(1);
    \Illuminate\Support\Facades\Http::assertSent(
        fn ($request) => $request->hasHeader('x-ban-webpage', (string) $webpage->id)
    );

    Queue::assertPushed(
        \App\Jobs\BoundedUniqueJobDecorator::class,
        fn ($job) => $job->displayName() === \App\Actions\Catalogue\Product\UpdateOrdersInBasketsAfterProductUpdated::class
    );
    Queue::assertNotPushed(
        \Lorisleiva\Actions\Decorators\JobDecorator::class,
        fn ($job) => $job->displayName() === \App\Actions\Catalogue\Product\BreakProductInWebpagesCache::class
    );
});

test('GetMasterShopCurrenciesRate reads major/minor and exchange rates from master shop price_exchanges', function () {
    $masterShop = createFreshMasterShop();

    $gbp = Currency::where('code', 'GBP')->firstOrFail();
    $eur = Currency::where('code', 'EUR')->firstOrFail();

    // Reflects a shop where GBP (not EUR) is the configured major currency.
    $masterShop->update(['price_exchanges' => [
        'GBP' => ['is_major' => true],
        'EUR' => ['is_major' => false, 'major' => 'GBP', 'exchange' => 1.18, 'increment' => 0.05],
    ]]);

    $this->shop->updateQuietly(['master_shop_id' => $masterShop->id, 'currency_id' => $gbp->id]);

    $eurShop = \App\Actions\Catalogue\Shop\StoreShop::run(
        $this->organisation,
        array_merge(Shop::factory()->definition(), ['code' => 'EURSHOP'])
    );
    $eurShop->updateQuietly(['master_shop_id' => $masterShop->id, 'currency_id' => $eur->id]);

    $rates = GetMasterShopCurrenciesRate::run($masterShop);

    expect($rates['GBP']['is_major'])->toBeTrue()
        ->and($rates['GBP']['ratio_eur'])->toBe(1.0)
        ->and($rates['GBP']['major'])->toBeNull()
        ->and($rates['GBP']['increment'])->toBeNull()
        ->and($rates['EUR']['is_major'])->toBeFalse()
        ->and($rates['EUR']['ratio_eur'])->toBe(1.18)
        ->and($rates['EUR']['major'])->toBe('GBP')
        ->and($rates['EUR']['increment'])->toBe(0.05);
});

test('updating master prices merges per currency, skips nulls and syncs legacy columns from the base major', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'GBP' => ['is_major' => true],
        'EUR' => ['is_major' => false, 'major' => 'GBP', 'exchange' => 1.18],
    ]]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'MRGDEP-'.uniqid(),
        'name' => 'Merge Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'MRGFAM-'.uniqid(),
        'name' => 'Merge Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'MRGAST-'.uniqid(),
        'name'    => 'Merge Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $masterAsset->updateQuietly([
        'master_prices' => [
            'GBP' => ['value' => 10, 'independent' => false],
            'EUR' => ['value' => 11.8, 'independent' => false],
            'PLN' => ['value' => 50, 'independent' => true],
        ],
    ]);

    expect(\App\Actions\Masters\MasterShop\GetMasterShopCurrenciesRate::baseCurrencyCode($masterShop->price_exchanges))->toBe('GBP');

    \App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices::make()->action($masterAsset, [
        'master_prices' => [
            'GBP' => ['value' => 20, 'independent' => false],
            'EUR' => ['value' => null, 'independent' => false],
        ],
    ]);

    $masterAsset->refresh();

    expect(data_get($masterAsset->master_prices, 'GBP.value'))->toBe(20)
        ->and(data_get($masterAsset->master_prices, 'EUR.value'))->toBe(11.8)
        ->and(data_get($masterAsset->master_prices, 'PLN.value'))->toBe(50)
        ->and(data_get($masterAsset->master_prices, 'PLN.independent'))->toBeTrue()
        ->and((float) $masterAsset->price)->toBe(20.0);
});

test('reprocessing a master asset time series with a mid period window keeps the whole period total and leaves out draft invoices', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'TS-DEP-'.uniqid(),
        'name' => 'Time Series Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'TS-FAM-'.uniqid(),
        'name' => 'Time Series Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'TS-AST-'.uniqid(),
        'name'    => 'Time Series Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $customer      = createCustomer($this->shop);
    $taxCategoryId = DB::table('tax_categories')->value('id');
    $monthStart    = now()->subMonth()->startOfMonth();

    foreach ([[2, 100, false], [20, 250, false], [10, 999, true]] as [$dayOffset, $amount, $inProcess]) {
        DB::table('invoice_transactions')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $customer->id,
            'tax_category_id' => $taxCategoryId,
            'master_asset_id' => $masterAsset->id,
            'date'            => $monthStart->copy()->addDays($dayOffset),
            'quantity'        => 1,
            'in_process'      => $inProcess,
            'net_amount'      => $amount,
            'grp_net_amount'  => $amount,
            'data'            => '{}',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    ProcessMasterAssetTimeSeriesRecords::run(
        $masterAsset->id,
        TimeSeriesFrequencyEnum::MONTHLY,
        $monthStart->toDateString(),
        $monthStart->copy()->addDays(2)->toDateString()
    );

    $record = DB::table('master_asset_time_series as ts')
        ->join('master_asset_time_series_records as r', 'r.master_asset_time_series_id', '=', 'ts.id')
        ->where('ts.master_asset_id', $masterAsset->id)
        ->where('ts.frequency', TimeSeriesFrequencyEnum::MONTHLY->value)
        ->where('r.period', $monthStart->format('Y-m'))
        ->first();

    expect((float) $record->sales_grp_currency_external)->toBe(350.0)
        ->and((int) $record->sold)->toBe(2);
});

test('master asset time series stores no row for periods without activity and drops a period that loses its invoices', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'TS-DEP-'.uniqid(),
        'name' => 'Time Series Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'TS-FAM-'.uniqid(),
        'name' => 'Time Series Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'TS-AST-'.uniqid(),
        'name'    => 'Sparse Time Series Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $customer      = createCustomer($this->shop);
    $taxCategoryId = DB::table('tax_categories')->value('id');
    $soldMonth     = now()->subMonth()->startOfMonth();
    $emptyMonth    = now()->startOfMonth()->subMonths(2);

    $transactionId = DB::table('invoice_transactions')->insertGetId([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'customer_id'     => $customer->id,
        'tax_category_id' => $taxCategoryId,
        'master_asset_id' => $masterAsset->id,
        'date'            => $soldMonth->copy()->addDays(3),
        'quantity'        => 1,
        'net_amount'      => 100,
        'grp_net_amount'  => 100,
        'data'            => '{}',
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $records = fn () => DB::table('master_asset_time_series as ts')
        ->join('master_asset_time_series_records as r', 'r.master_asset_time_series_id', '=', 'ts.id')
        ->where('ts.master_asset_id', $masterAsset->id)
        ->where('ts.frequency', TimeSeriesFrequencyEnum::MONTHLY->value)
        ->pluck('r.period')
        ->all();

    $process = fn () => ProcessMasterAssetTimeSeriesRecords::run(
        $masterAsset->id,
        TimeSeriesFrequencyEnum::MONTHLY,
        $emptyMonth->toDateString(),
        $soldMonth->copy()->endOfMonth()->toDateString()
    );

    $process();

    expect($records())->toBe([$soldMonth->format('Y-m')]);

    DB::table('invoice_transactions')->where('id', $transactionId)->update(['deleted_at' => now()]);

    $process();

    expect($records())->toBe([]);
});

test('master product creation seeds minor prices from the official exchange, not live FX', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'GBP' => ['is_major' => true],
        'EUR' => ['is_major' => false, 'major' => 'GBP', 'exchange' => 1.18],
    ]]);

    $gbp = Currency::where('code', 'GBP')->firstOrFail();
    $eur = Currency::where('code', 'EUR')->firstOrFail();

    $this->shop->updateQuietly([
        'master_shop_id' => $masterShop->id,
        'currency_id'    => $gbp->id,
        'state'          => ShopStateEnum::OPEN,
    ]);

    $eurShop = \App\Actions\Catalogue\Shop\StoreShop::run(
        $this->organisation,
        array_merge(Shop::factory()->definition(), ['code' => 'EFX'.substr(uniqid(), -4)])
    );
    $eurShop->updateQuietly([
        'master_shop_id' => $masterShop->id,
        'currency_id'    => $eur->id,
        'state'          => ShopStateEnum::OPEN,
    ]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'FXDEP-'.uniqid(),
        'name' => 'FX Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'FXFAM-'.uniqid(),
        'name' => 'FX Family',
    ]);

    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());

    $data = \App\Actions\Masters\MasterAsset\Json\GetTradeUnitDataForMasterProductCreation::make()->handle(
        $masterFamily,
        ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]]]
    );

    // The minor must follow the master shop's agreed rate, never a live market rate.
    expect(data_get($data, 'currencies.EUR.ratio_eur'))->toBe(1.18)
        ->and(data_get($data, 'currencies.EUR.is_major'))->toBeFalse()
        ->and(data_get($data, 'currencies.EUR.major'))->toBe('GBP')
        ->and(data_get($data, 'currencies.GBP.ratio_eur'))->toBe(1.0)
        ->and(data_get($data, 'currencies.GBP.is_major'))->toBeTrue()
        ->and($data)->toHaveKey('family_unit_price_median')
        ->and(data_get($data, 'family_unit_price_median'))->toBeNull()
        ->and(data_get($data, 'base_currency_code'))->toBe('GBP');
});

test('master product creation pre-fills pound and euro prices from the supplier upload recommendation', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'GBP' => ['is_major' => true],
        'EUR' => ['is_major' => false, 'major' => 'GBP', 'exchange' => 1.18],
    ]]);

    $this->shop->updateQuietly([
        'master_shop_id' => $masterShop->id,
        'currency_id'    => Currency::where('code', 'GBP')->firstOrFail()->id,
        'state'          => ShopStateEnum::OPEN,
    ]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, ['code' => 'RCDEP-'.uniqid(), 'name' => 'Rec Dept']);
    $masterFamily     = StoreMasterFamily::make()->action($masterDepartment, ['code' => 'RCFAM-'.uniqid(), 'name' => 'Rec Family']);

    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());
    $supplier  = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action(parent: group(), modelData: \App\Models\SupplyChain\Supplier::factory()->definition());
    \App\Actions\SupplyChain\SupplierProduct\StoreSupplierProduct::make()->action($supplier, [
        'code'           => 'REC-'.uniqid(),
        'name'           => 'Recommended bag',
        'cost'           => 1,
        'units_per_pack'   => 2,
        'units_per_carton' => 40,
        'trade_units'      => [$tradeUnit->id],
        'data'           => ['seed' => ['recommended_price' => 8.5, 'recommended_rrp' => 20, 'recommended_price_eur' => 10.2, 'recommended_rrp_eur' => 24, 'recommended_skos_per_outer' => 3]],
    ], strict: false);

    $data = \App\Actions\Masters\MasterAsset\Json\GetTradeUnitDataForMasterProductCreation::make()->handle(
        $masterFamily,
        ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 2]]]
    );

    expect(data_get($data, 'master_prices.GBP.value'))->toEqual(17.0)
        ->and(data_get($data, 'master_rrps.GBP.value'))->toEqual(40.0)
        ->and(data_get($data, 'supplier_recommendation.recommended_units_per_outer'))->toBe(6);
});

test('master product creation data refuses a trade unit quantity of zero instead of dividing by it', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'ZQDEP-'.uniqid(),
        'name' => 'Zero quantity dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'ZQFAM-'.uniqid(),
        'name' => 'Zero quantity family',
    ]);
    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());

    post(route('grp.models.master_product_category.product_creation_data', [$masterFamily->id]), [
        'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 0]],
    ])->assertSessionHasErrors('trade_units.0.quantity');
});

test('master product creation suggests price and RRP from the master shop ratios, editable per master shop', function (ShopTypeEnum $type, float $defaultCostPriceRatio, float $defaultRrpPriceRatio) {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['type' => $type]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'RRPDEP-'.uniqid(),
        'name' => 'RRP ratio dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'RRPFAM-'.uniqid(),
        'name' => 'RRP ratio family',
    ]);
    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());

    $creationData = fn () => \App\Actions\Masters\MasterAsset\Json\GetTradeUnitDataForMasterProductCreation::make()->handle(
        $masterFamily->refresh(),
        ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]]]
    );

    expect(data_get($creationData(), 'rrp_price_ratio'))->toBe($defaultRrpPriceRatio)
        ->and($masterShop->costPriceRatio())->toBe($defaultCostPriceRatio);

    $masterShop = UpdateMasterShop::make()->action($masterShop, ['cost_price_ratio' => 2.8, 'rrp_price_ratio' => 1.9]);

    expect($masterShop->costPriceRatio())->toBe(2.8)
        ->and(data_get($creationData(), 'rrp_price_ratio'))->toBe(1.9);
})->with([
    'wholesale'    => [ShopTypeEnum::B2B, 2.0, 2.4],
    'dropshipping' => [ShopTypeEnum::DROPSHIPPING, 3.5, 2.0],
]);

test('master product creation prices a new product at cost times the price ratio and its RRP at price times the RRP ratio', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => ['GBP' => ['is_major' => true]]]);
    $masterShop = UpdateMasterShop::make()->action($masterShop, ['cost_price_ratio' => 3, 'rrp_price_ratio' => 2]);

    $this->shop->updateQuietly([
        'master_shop_id' => $masterShop->id,
        'currency_id'    => Currency::where('code', 'GBP')->firstOrFail()->id,
        'state'          => ShopStateEnum::OPEN,
    ]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'CPRDEP-'.uniqid(),
        'name' => 'Cost price ratio dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'CPRFAM-'.uniqid(),
        'name' => 'Cost price ratio family',
    ]);

    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());
    $stock     = \App\Actions\Goods\Stock\StoreStock::make()->action(group(), \App\Models\Goods\Stock::factory()->definition());
    $stock     = \App\Actions\Goods\Stock\UpdateStock::make()->action($stock, ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
    $orgStock  = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['lpp_per_sku' => 10, 'packed_in' => 1]);
    $tradeUnit->orgStocks()->attach($orgStock->id, ['quantity' => 1]);

    $data = \App\Actions\Masters\MasterAsset\Json\GetTradeUnitDataForMasterProductCreation::make()->handle(
        $masterFamily,
        ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]]]
    );

    $cost = data_get($data, 'avg_org_cost');

    expect($cost)->toBeGreaterThan(0)
        ->and(data_get($data, 'master_prices.GBP.value'))->toEqual(round($cost * 3, 2))
        ->and(data_get($data, 'master_rrps.GBP.value'))->toEqual(round($cost * 3 * 2, 2));
});

test('minor currency recalculation includes variant master assets', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'EUR' => ['is_major' => true],
        'SEK' => ['is_major' => false, 'major' => 'EUR', 'exchange' => 11],
    ]]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'VARDEP-'.uniqid(),
        'name' => 'Variant Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'VARFAM-'.uniqid(),
        'name' => 'Variant Family',
    ]);

    $variant = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'VARAST-'.uniqid(),
        'name'    => 'Variant Asset',
        'is_main' => false,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $variant->updateQuietly([
        'status'        => true,
        'master_prices' => [
            'EUR' => ['value' => 10, 'independent' => false],
            'SEK' => ['value' => 999, 'independent' => false],
        ],
    ]);

    \App\Actions\Masters\MasterShop\RecalculateMasterShopMinorCurrencyPrices::run($masterShop, 'SEK');

    $variant->refresh();

    expect(data_get($variant->master_prices, 'SEK.value'))->toBe('110');
});

test('minor currency with zero fraction digits rounds converted prices up to whole numbers', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'EUR' => ['is_major' => true],
        'CZK' => ['is_major' => false, 'major' => 'EUR', 'exchange' => 25.5, 'fraction_digits' => 0],
    ]]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'CZKDEP-'.uniqid(),
        'name' => 'CZK Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'CZKFAM-'.uniqid(),
        'name' => 'CZK Family',
    ]);

    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'CZKAST-'.uniqid(),
        'name'    => 'CZK Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 9.76,
        'stocks'  => [],
    ]);

    $masterAsset->updateQuietly([
        'status'        => true,
        'master_prices' => [
            'EUR' => ['value' => 9.76, 'independent' => false],
            'CZK' => ['value' => 248.88, 'independent' => false],
        ],
        'master_rrps'   => [
            'EUR' => ['value' => 19.98, 'independent' => false],
        ],
    ]);

    \App\Actions\Masters\MasterShop\RecalculateMasterShopMinorCurrencyPrices::run($masterShop, 'CZK');

    $masterAsset->refresh();

    expect(data_get($masterAsset->master_prices, 'CZK.value'))->toBe('249')
        ->and(data_get($masterAsset->master_rrps, 'CZK.value'))->toBe('509.49');

    $this->artisan('master_shop:price_exchange', [
        'master_shop'       => $masterShop->slug,
        'currency'          => 'CZK',
        '--fraction-digits' => '2',
        '--force'           => true,
    ])->assertExitCode(0);

    $masterShop->refresh();
    expect($masterShop->price_exchanges['CZK'])
        ->toEqualCanonicalizing(['is_major' => false, 'major' => 'EUR', 'exchange' => 25.5, 'fraction_digits' => 2]);

    expect(formatPrice(9.76, 25.5))->toBe('248.88')
        ->and(formatPrice(9.76, 25.5, 0))->toBe('249')
        ->and(formatPrice(10, 25.5, 0))->toBe('255')
        ->and(formatPrice(1, 3, 0))->toBe('3')
        ->and(formatPrice(5.97, 4.3, 2, 0.05))->toBe('25.7')
        ->and(formatPrice(5, 4.3, 2, 0.05))->toBe('21.5')
        ->and(formatPrice(5.98, 4.3, 2, 0.05))->toBe('25.75');
});

test('minor currency with increment rounds converted prices and rrps up to the step', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'EUR' => ['is_major' => true],
        'PLN' => ['is_major' => false, 'major' => 'EUR', 'exchange' => 4.3, 'increment' => 0.05],
    ]]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'PLNDEP-'.uniqid(),
        'name' => 'PLN Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PLNFAM-'.uniqid(),
        'name' => 'PLN Family',
    ]);

    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PLNAST-'.uniqid(),
        'name'    => 'PLN Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 5.97,
        'stocks'  => [],
    ]);

    $masterAsset->updateQuietly([
        'status'        => true,
        'master_prices' => [
            'EUR' => ['value' => 5.97, 'independent' => false],
            'PLN' => ['value' => 25.67, 'independent' => false],
        ],
        'master_rrps'   => [
            'EUR' => ['value' => 19.98, 'independent' => false],
        ],
    ]);

    \App\Actions\Masters\MasterShop\RecalculateMasterShopMinorCurrencyPrices::run($masterShop, 'PLN');

    $masterAsset->refresh();

    expect(data_get($masterAsset->master_prices, 'PLN.value'))->toBe('25.7')
        ->and(data_get($masterAsset->master_rrps, 'PLN.value'))->toBe('85.95');

    \App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices::make()->action($masterAsset, [
        'master_prices' => [
            'EUR' => ['value' => 8.8, 'independent' => false],
            'PLN' => ['value' => 37.84, 'independent' => false],
        ],
    ]);

    $masterAsset->refresh();

    expect(data_get($masterAsset->master_prices, 'PLN.value'))->toBe('37.85')
        ->and(data_get($masterAsset->master_prices, 'EUR.value'))->toBe(8.8);

    \App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices::make()->action($masterAsset, [
        'master_prices' => [
            'PLN' => ['value' => 37.84, 'independent' => true],
        ],
    ]);

    $masterAsset->refresh();

    expect(data_get($masterAsset->master_prices, 'PLN.value'))->toBe(37.84);
});

test('master asset prices update when stored minor currency has no independent flag', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'EUR' => ['is_major' => true],
        'PLN' => ['is_major' => false, 'major' => 'EUR', 'exchange' => 4.3],
    ]]);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'NOINDDEP-'.uniqid(),
        'name' => 'No Independent Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'NOINDFAM-'.uniqid(),
        'name' => 'No Independent Family',
    ]);

    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'NOINDAST-'.uniqid(),
        'name'    => 'No Independent Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 5.97,
        'stocks'  => [],
    ]);

    $masterAsset->updateQuietly([
        'status'        => true,
        'master_prices' => [
            'EUR' => ['value' => 5.97, 'independent' => false],
            'PLN' => ['value' => 25.67],
        ],
        'master_rrps'   => [
            'EUR' => ['value' => 19.98, 'independent' => false],
            'PLN' => ['value' => 85.91],
        ],
    ]);

    \App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices::make()->action($masterAsset, [
        'master_prices' => ['EUR' => ['value' => 8.8, 'independent' => false]],
        'master_rrps'   => ['EUR' => ['value' => 29.9, 'independent' => false]],
    ]);

    $masterAsset->refresh();

    expect(data_get($masterAsset->master_prices, 'EUR.value'))->toBe(8.8)
        ->and(data_get($masterAsset->master_rrps, 'EUR.value'))->toBe(29.9);
});

test('master shop currencies rate can restrict to open shops only', function () {
    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => [
        'GBP' => ['is_major' => true],
        'EUR' => ['is_major' => false, 'major' => 'GBP', 'exchange' => 1.18],
    ]]);

    $gbp = Currency::where('code', 'GBP')->firstOrFail();
    $eur = Currency::where('code', 'EUR')->firstOrFail();

    $this->shop->updateQuietly([
        'master_shop_id' => $masterShop->id,
        'currency_id'    => $gbp->id,
        'state'          => ShopStateEnum::OPEN,
    ]);

    $closedEurShop = \App\Actions\Catalogue\Shop\StoreShop::run(
        $this->organisation,
        array_merge(Shop::factory()->definition(), ['code' => 'CLS'.substr(uniqid(), -4)])
    );
    $closedEurShop->updateQuietly([
        'master_shop_id' => $masterShop->id,
        'currency_id'    => $eur->id,
        'state'          => ShopStateEnum::CLOSED,
    ]);

    $allShops  = GetMasterShopCurrenciesRate::run($masterShop);
    $openShops = GetMasterShopCurrenciesRate::run($masterShop, onlyOpenShops: true);

    // Edit / bulk edit / family pages keep a closed shop's currency editable.
    expect($allShops->keys()->all())->toContain('GBP', 'EUR')
        ->and($allShops['EUR']['ratio_eur'])->toBe(1.18)
        // Master product creation only seeds currencies of shops that will actually sell.
        ->and($openShops->keys()->all())->toContain('GBP')
        ->and($openShops->keys()->all())->not->toContain('EUR');
});

test('master products in trade unit index uses time series aggregation', function () {
    request()->setRouteResolver(fn () => new \Illuminate\Routing\Route('GET', 'test', []));
    $tradeUnits = createTradeUnits($this->group);

    expect(\App\Actions\Masters\MasterAsset\UI\IndexMasterProductsInTradeUnit::make()->handle($tradeUnits[0])->total())->toBeGreaterThanOrEqual(0);
});

test('AddMissingFamiliesToMaster mirrors every shop family state onto the master', function (
    \App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum $state,
    bool $expectedStatus,
    bool $expectedMarkForDiscontinued
) {
    $masterShop = createFreshMasterShop();
    $this->shop->update(['master_shop_id' => $masterShop->id]);

    $department = \App\Actions\Catalogue\ProductCategory\StoreProductCategory::make()->action($this->shop, [
        'code' => 'DEP'.uniqid(),
        'name' => 'Test department',
        'type' => \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::DEPARTMENT,
    ]);

    $family = \App\Actions\Catalogue\ProductCategory\StoreProductCategory::make()->action($department, [
        'code' => 'FAM'.uniqid(),
        'name' => 'Test family',
        'type' => \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY,
    ]);
    $family->update(['state' => $state, 'master_product_category_id' => null]);

    \App\Actions\Maintenance\Masters\AddMissingFamiliesToMaster::make()->handle($this->shop, $masterShop);

    $family->refresh();
    $masterFamily = MasterProductCategory::find($family->master_product_category_id);

    expect($masterFamily)->not->toBeNull()
        ->and($masterFamily->master_shop_id)->toBe($masterShop->id)
        ->and($masterFamily->status)->toBe($expectedStatus)
        ->and($masterFamily->mark_for_discontinued)->toBe($expectedMarkForDiscontinued);
})->with([
    'active' => [\App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum::ACTIVE, true, false],
    'discontinuing' => [\App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum::DISCONTINUING, false, true],
    'discontinued' => [\App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum::DISCONTINUED, false, false],
    'inactive' => [\App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum::INACTIVE, false, false],
    'in process' => [\App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum::IN_PROCESS, false, false],
]);

test('MatchAssetsToMaster links an asset once and skips redundant writes', function () {
    $masterShop = createFreshMasterShop();
    $this->shop->update(['master_shop_id' => $masterShop->id]);

    createProduct($this->shop);
    $product = $this->shop->products()->orderBy('id')->first();

    $masterFamily = StoreMasterProductCategory::make()->action(
        parent: $masterShop,
        modelData: [
            'code' => 'MFAM'.uniqid(),
            'name' => 'Master family',
            'type' => MasterProductCategoryTypeEnum::FAMILY,
        ],
        createChildren: false
    );

    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'  => $product->code,
        'name'  => $product->name,
        'type'  => MasterAssetTypeEnum::PRODUCT,
        'price' => 100,
        'unit'  => 'piece',
    ]);

    \App\Actions\Masters\MasterAsset\MatchAssetsToMaster::run($product->asset);

    $product->refresh();
    $asset = $product->asset->refresh();

    expect($asset->master_asset_id)->toBe($masterAsset->id)
        ->and($product->master_product_id)->toBe($masterAsset->id);

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    \App\Actions\Masters\MasterAsset\MatchAssetsToMaster::run($asset);

    expect($queries)->toBeLessThan(5)
        ->and($asset->refresh()->master_asset_id)->toBe($masterAsset->id)
        ->and($product->refresh()->master_product_id)->toBe($masterAsset->id);
});

test('creating a master product links the unmastered shop product with the same code in its family shops', function () {
    $masterShop = createFreshMasterShop();
    $this->shop->update(['master_shop_id' => $masterShop->id]);

    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['master_product_id' => null]);
    $product->asset->updateQuietly(['master_asset_id' => null]);

    $masterFamily = StoreMasterProductCategory::make()->action(
        parent: $masterShop,
        modelData: [
            'code' => 'MFAM'.uniqid(),
            'name' => 'Master family',
            'type' => MasterProductCategoryTypeEnum::FAMILY,
        ],
        createChildren: false
    );
    $product->family->updateQuietly(['master_product_category_id' => $masterFamily->id]);

    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'  => strtolower($product->code),
        'name'  => $product->name,
        'type'  => MasterAssetTypeEnum::PRODUCT,
        'price' => 100,
        'unit'  => 'piece',
    ]);

    expect($product->refresh()->master_product_id)->toBe($masterAsset->id)
        ->and($product->asset->refresh()->master_asset_id)->toBe($masterAsset->id);
});

test('warehouse packing change recomputes product pick quantity', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits()->first();
    $product->tradeUnits()->updateExistingPivot($tradeUnit->id, ['quantity' => 2]);

    $stock = $tradeUnit->stocks()->first();
    if (!$stock) {
        $stock = $this->group->stocks()->first();
        $tradeUnit->stocks()->attach($stock->id, ['quantity' => 1]);
    }
    $orgStock = $stock->orgStocks()->where('organisation_id', $product->organisation_id)->first();
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 4]]);
    $orgStock->updateQuietly(['quantity_available' => 10, 'is_on_demand' => false]);

    \App\Actions\Catalogue\Product\SyncProductOrgStocksFromTradeUnits::run($product->refresh());

    $row = DB::table('product_has_org_stocks')
        ->where('product_id', $product->id)->where('org_stock_id', $orgStock->id)->first();
    expect((float) $row->quantity)->toBe(0.5)
        ->and((int) $row->dividend)->toBe(4)
        ->and((int) $row->divisor)->toBe(1)
        ->and((int) $product->refresh()->available_quantity)->toBe(20);
});

test('a product whose trade unit has no group stock keeps the organisation SKO holding that trade unit', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits()->first();
    $product->tradeUnits()->updateExistingPivot($tradeUnit->id, ['quantity' => 2]);

    $stock = $tradeUnit->stocks()->first() ?? $this->group->stocks()->first();
    $tradeUnit->stocks()->syncWithoutDetaching([$stock->id => ['quantity' => 1]]);
    $orgStock = $stock->orgStocks()->where('organisation_id', $product->organisation_id)->first();
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 2]]);
    $tradeUnit->stocks()->detach();

    \App\Actions\Catalogue\Product\SyncProductOrgStocksFromTradeUnits::run($product->refresh());

    $rows = DB::table('product_has_org_stocks')->where('product_id', $product->id)->get();
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->org_stock_id)->toBe($orgStock->id)
        ->and((float) $rows->first()->quantity)->toBe(1.0);
});

test('two master shops can each have a department and sub department with the same code', function () {
    $sharedDepartmentCode    = 'SHDEP'.uniqid();
    $sharedSubDepartmentCode = 'SHSUB'.uniqid();

    $departments    = [];
    $subDepartments = [];

    foreach ([1, 2] as $n) {
        $masterShop = createFreshMasterShop();

        $departments[] = $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
            'code' => $sharedDepartmentCode,
            'name' => "Shared department $n",
        ]);

        $subDepartments[] = StoreMasterSubDepartment::make()->action($masterDepartment, [
            'code' => $sharedSubDepartmentCode,
            'name' => "Shared sub department $n",
        ]);
    }

    expect($departments[0]->code)->toBe($departments[1]->code)
        ->and($departments[0]->id)->not->toBe($departments[1]->id)
        ->and($departments[0]->master_shop_id)->not->toBe($departments[1]->master_shop_id)
        ->and($subDepartments[0]->code)->toBe($subDepartments[1]->code)
        ->and($subDepartments[0]->id)->not->toBe($subDepartments[1]->id)
        ->and($subDepartments[0]->master_shop_id)->not->toBe($subDepartments[1]->master_shop_id);
});

test('store master product from trade units creates even when some master_prices have no value', function () {
    $masterShop   = createFreshMasterShop();
    $masterFamily = StoreMasterProductCategory::make()->action(
        parent: $masterShop,
        modelData: [
            'code' => 'MFAM'.uniqid(),
            'name' => 'Master family',
            'type' => MasterProductCategoryTypeEnum::FAMILY,
        ],
        createChildren: false
    );
    $tradeUnits = createTradeUnits($this->group);

    $response = post(route('grp.models.master_family.store-assets', [$masterFamily->id]), [
        'code'              => 'BSS-TEST-01',
        'name'              => 'Butter Bubble Soap Bundle',
        'unit'              => 'bundle',
        'masterShop'        => $masterShop->slug,
        'is_minion_variant' => 'false',
        'is_for_sale'       => 'true',
        'trade_units'       => [
            ['id' => $tradeUnits[0]->id, 'quantity' => 1],
        ],
        'master_prices'     => [
            'EUR' => ['value' => '10', 'independent' => 'false'],
            'GBP' => ['independent' => 'false'],
        ],
        'master_rrps'       => [
            'EUR' => ['independent' => 'false'],
        ],
    ]);

    expect($response->getStatusCode())->not->toBe(500);
    $response->assertStatus(201);

    $masterAsset = $masterFamily->masterAssets()->where('code', 'BSS-TEST-01')->first();
    expect($masterAsset)->not->toBeNull()
        ->and((float) data_get($masterAsset->master_prices, 'EUR.value'))->toBe(10.0)
        ->and(data_get($masterAsset->master_prices, 'GBP.value'))->toBeNull();
});

test('creating a master asset queues its effective cost hydration', function (MasterProductCategory $masterFamily) {
    Queue::fake();

    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'EFFECTIVE_COST_1',
        'name'    => 'effective cost 1',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    Queue::assertPushed(
        \App\Jobs\BoundedUniqueJobDecorator::class,
        fn ($job) => $job->displayName() === MasterAssetHydrateEffectiveCost::class
            && $job->getParameters()[0]->id === $masterAsset->id
    );
})->depends("create master family");

test('changing a master composition queues its effective cost hydration', function (MasterProductCategory $masterFamily) {
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'EFFECTIVE_COST_2',
        'name'    => 'effective cost 2',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);
    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());

    Queue::fake();

    UpdateMasterAsset::make()->action($masterAsset, [
        'trade_units' => [
            ['id' => $tradeUnit->id, 'quantity' => 1],
        ],
    ]);

    Queue::assertPushed(
        \App\Jobs\BoundedUniqueJobDecorator::class,
        fn ($job) => $job->displayName() === MasterAssetHydrateEffectiveCost::class
            && $job->getParameters()[0]->id === $masterAsset->id
    );
})->depends("create master family");

test('upload and delete sound sample on master asset', function () {
    $masterDepartment = ensureMasterProductCategory();
    $masterFamily     = StoreMasterProductCategory::make()->action($masterDepartment, [
        'code' => 'SND-FAM-'.rand(100, 999),
        'name' => 'sound family',
        'type' => MasterProductCategoryTypeEnum::FAMILY
    ]);

    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'SOUND_SAMPLE_1',
        'name'    => 'sound sample 1',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $media = \App\Actions\Masters\MasterAsset\UploadAudioToMasterProduct::make()->handle($masterAsset, [
        'audio' => \Illuminate\Http\UploadedFile::fake()->create('bowl.mp3', 100, 'audio/mpeg'),
    ]);

    $masterAsset->refresh();

    expect($masterAsset->audio_id)->toBe($media->id)
        ->and($masterAsset->audio->id)->toBe($media->id)
        ->and($masterAsset->images()->wherePivot('scope', 'audio')->count())->toBe(1)
        ->and($masterAsset->images()->wherePivot('sub_scope', 'audio')->first()->id)->toBe($media->id);

    $bucketImages = (new class () {
        use \App\Actions\Traits\HasBucketImages;
    })->getImagesData($masterAsset);
    $audioBox = collect($bucketImages)->firstWhere('column_in_db', 'audio_id');
    expect($audioBox['type'])->toBe('audio')
        ->and($audioBox['audio']['url'])->toContain($media->ulid);

    $audioResponse = \App\Actions\Helpers\Media\UI\ShowIrisAudio::make()->asController($media);
    expect($audioResponse->headers->get('Content-Type'))->toBe($media->mime_type);

    \App\Actions\Masters\MasterAsset\DeleteImageFromMasterProduct::make()->handle($masterAsset, $media);
    $masterAsset->refresh();

    expect($masterAsset->audio_id)->toBeNull()
        ->and($masterAsset->images()->count())->toBe(0);
});

test('master product category image upload accepts jpg and rejects webp', function () {
    $rules = \App\Actions\Masters\MasterProductCategory\UploadImagesToMasterProductCategory::make()->rules();

    $jpg = \Illuminate\Support\Facades\Validator::make(
        ['images' => [\Illuminate\Http\UploadedFile::fake()->image('candle.jpg')]],
        $rules
    );
    $webp = \Illuminate\Support\Facades\Validator::make(
        ['images' => [\Illuminate\Http\UploadedFile::fake()->image('candle.webp')]],
        $rules
    );

    expect($jpg->passes())->toBeTrue()
        ->and($webp->passes())->toBeFalse();
});

test('master collection from origin country keeps only assets made there', function (MasterCollection $masterCollection, MasterAsset $nepalMasterAsset) {
    $nepal = \App\Models\Helpers\Country::where('code', 'NP')->first();
    $india = \App\Models\Helpers\Country::where('code', 'IN')->first();
    $nepalMasterAsset->update(['origin_country_id' => $nepal->id, 'status' => true]);

    $indiaMasterAsset = StoreMasterAsset::make()->action($nepalMasterAsset->masterFamily, [
        'code'    => 'MASTER_ASSET_IN',
        'name'    => 'made in india',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);
    $indiaMasterAsset->update(['origin_country_id' => $india->id, 'status' => true]);

    AttachModelToMasterCollection::make()->action($masterCollection, $nepalMasterAsset->masterFamily);
    AttachModelToMasterCollection::make()->action($masterCollection, $indiaMasterAsset);
    expect($masterCollection->masterFamilies()->count())->toBeGreaterThanOrEqual(1)
        ->and($masterCollection->masterProducts()->count())->toBeGreaterThanOrEqual(1);

    \App\Actions\Masters\MasterCollection\StoreMasterCollectionFromOriginCountry::run($masterCollection->masterShop, $nepal, $masterCollection->code, $masterCollection->name);

    expect($masterCollection->masterFamilies()->count())->toBe(0)
        ->and($masterCollection->masterProducts()->pluck('master_assets.id')->all())->toBe([$nepalMasterAsset->id]);
})->depends('create master collection', 'create master asset');

test('recommended trade units follow the linked trade unit family, not the family code', function () {
    $masterFamily = ensureMasterProductCategory();

    $tradeUnitFamily = \App\Actions\Goods\TradeUnitFamily\StoreTradeUnitFamily::make()->action(group(), [
        'code' => 'TUF-'.uniqid(),
        'name' => 'Trade unit family',
    ]);

    $tradeUnit = StoreTradeUnit::make()->action(group(), array_merge(
        TradeUnit::factory()->definition(),
        ['code' => 'XX'.uniqid()]
    ));
    $tradeUnit->update(['trade_unit_family_id' => $tradeUnitFamily->id]);

    expect(
        \App\Actions\Masters\MasterAsset\Json\GetRecommendedTradeUnits::make()
            ->handle($masterFamily)->pluck('id')->all()
    )->not->toContain($tradeUnit->id);

    $prefixOnlyTradeUnit = StoreTradeUnit::make()->action(group(), array_merge(
        TradeUnit::factory()->definition(),
        ['code' => $masterFamily->code.'-'.uniqid()]
    ));

    $masterFamily->update(['trade_unit_family_id' => $tradeUnitFamily->id]);

    $recommended = \App\Actions\Masters\MasterAsset\Json\GetRecommendedTradeUnits::make()
        ->handle($masterFamily->refresh())->pluck('id')->all();

    expect($recommended)->toContain($tradeUnit->id)
        ->and($recommended)->toContain($prefixOnlyTradeUnit->id);
});

test('master family trade unit family is read-only on edit and cannot be changed by an update', function () {
    $masterFamily = ensureMasterProductCategory();

    $linked = \App\Actions\Goods\TradeUnitFamily\StoreTradeUnitFamily::make()->action(group(), ['code' => 'TUF-'.uniqid(), 'name' => 'Linked']);
    $other  = \App\Actions\Goods\TradeUnitFamily\StoreTradeUnitFamily::make()->action(group(), ['code' => 'TUF-'.uniqid(), 'name' => 'Other']);
    $masterFamily->update(['trade_unit_family_id' => $linked->id]);

    get(route('grp.masters.master_shops.show.master_families.edit', [$masterFamily->masterShop->slug, $masterFamily->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('masterFamily.trade_unit_family', $linked->code.' (Linked)')
            ->missing('tradeUnitFamilies'));

    UpdateMasterProductCategory::make()->action($masterFamily, ['trade_unit_family_id' => $other->id, 'name' => 'Renamed']);

    expect($masterFamily->refresh())
        ->trade_unit_family_id->toBe($linked->id)
        ->name->toBe('Renamed');
});

test('store master variant is blocked while a product waits for its cutover retirement decision', function () {
    $masterShop   = createFreshMasterShop();
    $masterFamily = StoreMasterFamily::make()->action(
        StoreMasterDepartment::make()->action($masterShop, ['code' => 'RTD-DEP-'.uniqid(), 'name' => 'Retirement Dept']),
        ['code' => 'RTD-FAM-'.uniqid(), 'name' => 'Retirement Family']
    );
    $leader = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'RTD-LEAD-'.uniqid(),
        'name'    => 'Retired Leader',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'rrp'     => 20,
        'stocks'  => [],
    ]);

    [, $product] = createProduct($this->shop);
    $originalData           = $product->data;
    $originalMasterProduct  = $product->master_product_id;
    $product->updateQuietly([
        'master_product_id' => $leader->id,
        'data'              => array_merge($product->data ?? [], ['retire_at_cutover' => true, 'replaced_by_product_id' => $product->id]),
    ]);

    try {
        $response = post(route('grp.models.master_variant.store', $masterFamily->id), [
            'data_variants' => [
                'variants' => [['label' => 'Size', 'options' => ['S']]],
                'groupBy'  => 'Size',
                'products' => [$leader->id => ['is_leader' => true, 'product' => ['id' => $leader->id]]],
            ],
        ]);

        $response->assertSessionHasErrors('leader_id');
        expect($leader->refresh()->master_variant_id)->toBeNull();
    } finally {
        $product->updateQuietly(['master_product_id' => $originalMasterProduct, 'data' => $originalData]);
    }
});

test('master products can be looked up by the codes pasted into the ordering tab', function () {
    $masterShop = createFreshMasterShop();

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'PASTE-DEP-'.uniqid(),
        'name' => 'Paste order department',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PASTE-FAM-'.uniqid(),
        'name' => 'Paste order family',
    ]);
    $otherFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PASTE-OTHER-'.uniqid(),
        'name' => 'Paste order other family',
    ]);

    $first = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PASTE-A1',
        'name'    => 'Paste asset one',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);
    $second = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PASTE-A2',
        'name'    => 'Paste asset two',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 11,
        'stocks'  => [],
    ]);
    $outsider = StoreMasterAsset::make()->action($otherFamily, [
        'code'    => 'PASTE-OUT',
        'name'    => 'Paste asset from another family',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 12,
        'stocks'  => [],
    ]);

    $codes = collect(get(route('grp.json.master_product_category.products_by_codes', [
        'masterProductCategory' => $masterFamily->id,
        'codes'                 => 'paste-a2, PASTE-A1 ,PASTE-OUT,PASTE-NOPE',
    ]))->assertOk()->json('data'))->pluck('code');

    expect($codes->all())->toContain($first->code, $second->code)
        ->and($codes->all())->not->toContain($outsider->code);

    get(route('grp.json.master_product_category.products_by_codes', [
        'masterProductCategory' => $masterDepartment->id,
        'codes'                 => 'PASTE-A1',
    ]))->assertForbidden();

    get(route('grp.json.master_product_category.products_by_codes', [
        'masterProductCategory' => $masterFamily->id,
    ]))->assertSessionHasErrors('codes');

    $shopCodes = collect(get(route('grp.json.master_shop.products_by_codes', [
        'masterShop' => $masterShop->id,
        'codes'      => 'PASTE-A1,PASTE-OUT',
    ]))->assertOk()->json('data'))->pluck('code');

    expect($shopCodes->all())->toContain($first->code, $outsider->code);
});

function createShopCollectionUnderMaster(Shop $shop): array
{
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, ['code' => 'NFM-DEPT-'.uniqid(), 'name' => 'Not Follow Master Department']);
    $masterFamilyA    = StoreMasterFamily::make()->action($masterDepartment, ['code' => 'NFM-FA-'.uniqid(), 'name' => 'Not Follow Master Family A']);
    $masterFamilyB    = StoreMasterFamily::make()->action($masterDepartment, ['code' => 'NFM-FB-'.uniqid(), 'name' => 'Not Follow Master Family B']);
    $masterAsset      = StoreMasterAsset::make()->action($masterFamilyA, [
        'code'    => 'NFM-MA-'.uniqid(),
        'name'    => 'Not Follow Master Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::RENTAL,
        'price'   => 10,
        'stocks'  => [],
    ]);

    [, $product] = createProduct($shop);
    $department  = $shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();
    $familyA     = StoreProductCategory::make()->action($department, array_merge(ProductCategory::factory()->definition(), ['type' => ProductCategoryTypeEnum::FAMILY->value]));
    $familyB     = StoreProductCategory::make()->action($department, array_merge(ProductCategory::factory()->definition(), ['type' => ProductCategoryTypeEnum::FAMILY->value]));
    $familyA->updateQuietly(['master_product_category_id' => $masterFamilyA->id]);
    $familyB->updateQuietly(['master_product_category_id' => $masterFamilyB->id]);
    $product->updateQuietly(['master_product_id' => $masterAsset->id]);

    $masterCollection = StoreMasterCollection::make()->action($masterDepartment, ['code' => 'NFM-MC-'.uniqid(), 'name' => 'Master name'], createChildren: false);
    $collection       = StoreCollection::make()->action($shop, [
        'code'                 => 'NFM-C-'.uniqid(),
        'name'                 => 'Shop name',
        'master_collection_id' => $masterCollection->id,
    ]);

    return [$masterCollection, $collection->refresh(), $masterFamilyA, $masterFamilyB, $masterAsset, $familyA, $familyB, $product];
}

test('collection items follow master unless not_follow_master_items, and mirror it again when switched off', function () {
    [$masterCollection, $collection, $masterFamilyA, $masterFamilyB, $masterAsset, $familyA, $familyB, $product] = createShopCollectionUnderMaster($this->shop);

    expect($collection->not_follow_master_items)->toBeFalse()
        ->and($collection->not_follow_master_content)->toBeFalse();

    AttachModelToMasterCollection::make()->action($masterCollection, $masterFamilyA);
    expect($collection->families()->pluck('product_categories.id')->all())->toBe([$familyA->id]);

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => true]);

    AttachModelToMasterCollection::make()->action($masterCollection, $masterFamilyB);
    AttachModelToMasterCollection::make()->action($masterCollection, $masterAsset);
    DetachMasterModelFromMasterCollection::make()->action($masterCollection, $masterFamilyA);

    expect($collection->families()->pluck('product_categories.id')->all())->toBe([$familyA->id])
        ->and($collection->products()->count())->toBe(0);

    // The shop edits it on its own: the product comes in through its family
    \App\Actions\Catalogue\Collection\AttachModelsToCollection::make()->action($collection, ['families' => [$product->family_id]]);
    expect($collection->families()->pluck('product_categories.id')->sort()->values()->all())->toBe(collect([$familyA->id, $product->family_id])->sort()->values()->all())
        ->and($collection->products()->wherePivot('type', 'indirect')->pluck('products.id')->all())->toContain($product->id);

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => false]);

    expect($collection->families()->pluck('product_categories.id')->all())->toBe([$familyB->id])
        ->and($collection->products()->wherePivot('type', 'direct')->pluck('products.id')->all())->toBe([$product->id])
        ->and($collection->products()->wherePivot('type', 'indirect')->count())->toBe(0);

    // Following again, so master changes reach it
    DetachMasterModelFromMasterCollection::make()->action($masterCollection, $masterFamilyB);
    expect($collection->families()->count())->toBe(0);
});

test('shop cannot attach or detach items of a collection that follows master items', function () {
    [, $collection, , , , $familyA] = createShopCollectionUnderMaster($this->shop);

    post(route('grp.models.collection.attach-models', ['collection' => $collection->id]), ['families' => [$familyA->id]])
        ->assertSessionHasErrors('collection');
    expect($collection->families()->count())->toBe(0);

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => true]);

    post(route('grp.models.collection.attach-models', ['collection' => $collection->id]), ['families' => [$familyA->id]])
        ->assertSessionHasNoErrors();
    expect($collection->families()->pluck('product_categories.id')->all())->toBe([$familyA->id]);

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => false]);

    \Pest\Laravel\delete(route('grp.models.collection.detach-models', ['collection' => $collection->id]), ['family' => $familyA->id])
        ->assertSessionHasErrors('collection');
});

test('collection content follows master unless not_follow_master_content, and is taken from master again when switched off', function () {
    [$masterCollection, $collection] = createShopCollectionUnderMaster($this->shop);
    $shop   = $collection->shop;
    $locale = $shop->language->code;
    UpdateShop::make()->action($shop, ['collection_follow_master' => true]);

    UpdateMasterCollection::make()->action($masterCollection, ['name' => 'Master name 2']);
    expect($collection->refresh()->name)->toBe('Master name 2');

    UpdateCollection::make()->action($collection, ['not_follow_master_content' => true]);

    UpdateMasterCollection::make()->action($masterCollection, ['name' => 'Master name 3']);
    \App\Actions\Masters\MasterCollection\UpdateMasterCollectionTranslationsFromUpdate::make()->action($masterCollection, [
        'translations' => ['name' => [$locale => 'Master name translated']]
    ]);
    expect($collection->refresh()->name)->toBe('Master name 2');

    // Local texts stay local
    UpdateCollection::make()->action($collection, ['description' => 'Local description']);
    expect($masterCollection->refresh()->getTranslations('description_i8n'))->not->toHaveKey($locale)
        ->and($collection->refresh()->description)->toBe('Local description');

    UpdateCollection::make()->action($collection, ['not_follow_master_content' => false]);

    $collection->refresh();
    expect($collection->name)->toBe('Master name translated')
        ->and($collection->name_i8n)->toBe([$locale => 'Master name translated']);
});

test('updating a collection the old way leaves its follow master flags and items alone', function () {
    [$masterCollection, $collection, $masterFamilyA, , , $familyA] = createShopCollectionUnderMaster($this->shop);
    AttachModelToMasterCollection::make()->action($masterCollection, $masterFamilyA);

    UpdateCollection::make()->action($collection, ['name' => 'Renamed in shop']);

    $collection->refresh();
    expect($collection->name)->toBe('Renamed in shop')
        ->and($collection->not_follow_master_items)->toBeFalse()
        ->and($collection->not_follow_master_content)->toBeFalse()
        ->and($collection->families()->pluck('product_categories.id')->all())->toBe([$familyA->id]);
});

test('UI collection under master shows the follow master toggles and opens item editing only when not following', function () {
    [, $collection] = createShopCollectionUnderMaster($this->shop);
    $parameters = [$this->organisation->slug, $this->shop->slug, $collection->slug];

    get(route('grp.org.shops.show.catalogue.collections.edit', $parameters))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('EditModel')
            ->where('formData.blueprint.1.fields.not_follow_master_items.value', false)
            ->where('formData.blueprint.1.fields.not_follow_master_content.value', false));

    get(route('grp.org.shops.show.catalogue.collections.show', $parameters))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Catalogue/Collection')->where('can_edit_items', false));

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => true, 'not_follow_master_content' => true]);

    get(route('grp.org.shops.show.catalogue.collections.edit', $parameters))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formData.blueprint.1.fields.not_follow_master_items.value', true)
            ->where('formData.blueprint.1.fields.not_follow_master_content.value', true));

    get(route('grp.org.shops.show.catalogue.collections.show', $parameters))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit_items', true)->where('not_follow_master_items', true));

    request()->merge(['filter' => ['global' => $collection->code]]);
    $listed = collect(\App\Http\Resources\Catalogue\CollectionsResource::collection(
        \App\Actions\Catalogue\Collection\UI\IndexCollections::run($this->shop)
    )->resolve())->firstWhere('id', $collection->id);
    $listedInMaster = collect(\App\Http\Resources\Catalogue\CollectionsResource::collection(
        \App\Actions\Catalogue\Collection\UI\IndexCollectionsInMasterCollection::run($collection->masterCollection)
    )->resolve())->firstWhere('id', $collection->id);
    expect($listed['not_follow_master_items'])->toBeTrue()
        ->and($listedInMaster['not_follow_master_items'])->toBeTrue();
});

test('shop editing items of a collection that does not follow master items leaves the master untouched', function () {
    [$masterCollection, $collection, $masterFamilyA, , $masterAsset, $familyA, $familyB, $product] = createShopCollectionUnderMaster($this->shop);
    AttachModelToMasterCollection::make()->action($masterCollection, $masterFamilyA);
    AttachModelToMasterCollection::make()->action($masterCollection, $masterAsset);

    $masterItems = fn () => DB::table('master_collection_has_models')
        ->where('master_collection_id', $masterCollection->id)
        ->orderBy('model_type')->orderBy('model_id')
        ->get(['model_type', 'model_id', 'type', 'created_at', 'updated_at'])
        ->toArray();
    $masterBefore = $masterItems();
    $masterRowBefore = (array) DB::table('master_collections')->where('id', $masterCollection->id)->first();

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => true]);

    post(route('grp.models.collection.attach-models', ['collection' => $collection->id]), [
        'families' => [$familyB->id],
        'products' => [$product->id],
    ])->assertSessionHasNoErrors();
    \Pest\Laravel\delete(route('grp.models.collection.detach-models', ['collection' => $collection->id]), ['family' => $familyA->id])
        ->assertSessionHasNoErrors();

    expect($collection->families()->pluck('product_categories.id')->all())->toBe([$familyB->id])
        ->and($masterItems())->toEqual($masterBefore)
        ->and((array) DB::table('master_collections')->where('id', $masterCollection->id)->first())->toEqual($masterRowBefore);
});

test('master collection counts its shop collections that do not follow master items or content', function () {
    [$masterCollection, $collection] = createShopCollectionUnderMaster($this->shop);
    $stats = fn () => $masterCollection->stats()->first(['total_collections_rebel_items', 'total_collections_rebel_content'])->toArray();

    expect($stats())->toBe(['total_collections_rebel_items' => 0, 'total_collections_rebel_content' => 0]);

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => true]);
    expect($stats())->toBe(['total_collections_rebel_items' => 1, 'total_collections_rebel_content' => 0]);

    UpdateCollection::make()->action($collection, ['not_follow_master_content' => true]);
    expect($stats())->toBe(['total_collections_rebel_items' => 1, 'total_collections_rebel_content' => 1]);

    UpdateCollection::make()->action($collection, ['not_follow_master_items' => false]);
    expect($stats())->toBe(['total_collections_rebel_items' => 0, 'total_collections_rebel_content' => 1]);

    // Moving to another master takes the count along
    [$otherMasterCollection] = createShopCollectionUnderMaster($this->shop);
    UpdateCollection::make()->action($collection, ['master_collection_id' => $otherMasterCollection->id]);
    expect($stats())->toBe(['total_collections_rebel_items' => 0, 'total_collections_rebel_content' => 0])
        ->and($otherMasterCollection->stats()->first()->total_collections_rebel_content)->toBe(1);

    \App\Actions\Catalogue\Collection\DeleteCollection::make()->handle($collection->refresh());
    expect($otherMasterCollection->stats()->first()->total_collections_rebel_content)->toBe(0);

    $this->artisan('hydrate:master_collections')->assertSuccessful();
});

test('masters staff view and edit the catalogue of shops under a master and view any organisation stock', function () {
    $masterShop = createFreshMasterShop();
    DB::table('shops')->where('id', $this->shop->id)->update(['master_shop_id' => $masterShop->id]);
    $shopWithoutMaster = Shop::where('group_id', $this->group->id)->whereNull('master_shop_id')->first();

    setPermissionsTeamId($this->group->id);
    $user = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    )->getUser();

    expect($user->authTo("products.{$this->shop->id}.view"))->toBeFalse()
        ->and($user->authTo("inventory.{$this->organisation->id}.view"))->toBeFalse();

    $user->assignRole('masters-viewer');
    $user->refresh();
    expect($user->authTo("products.{$this->shop->id}.view"))->toBeTrue()
        ->and($user->authTo("products.{$this->shop->id}.edit"))->toBeFalse()
        ->and($user->authTo(["crm.{$this->shop->id}.view", "products.{$this->shop->id}.view"]))->toBeTrue()
        ->and($user->authTo("inventory.{$this->organisation->id}.view"))->toBeTrue()
        ->and($user->authTo("inventory.{$this->organisation->id}.edit"))->toBeFalse()
        ->and($user->authTo("crm.{$this->shop->id}.view"))->toBeFalse();

    \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($user);
    expect($user->authorisedShops()->where('shops.id', $this->shop->id)->exists())->toBeTrue()
        ->and($user->authorisedOrganisations()->where('organisations.id', $this->organisation->id)->exists())->toBeTrue()
        ->and($user->authorisedWarehouses()->where('warehouses.organisation_id', $this->organisation->id)->count())
        ->toBe($this->organisation->warehouses()->count());

    $user->assignRole('masters-manager');
    $user->refresh();
    expect($user->authTo("products.{$this->shop->id}.edit"))->toBeTrue()
        ->and($user->authTo("products.{$this->shop->id}"))->toBeTrue();

    if ($shopWithoutMaster) {
        expect($user->authTo("products.{$shopWithoutMaster->id}.view"))->toBeFalse();
    }
});

describe('price tips, HELP-2331 and INI-075', function () {
    beforeEach(function () {
        Config::set('services.openrouter.api_key', 'test-key');

        $this->tipMasterShop = createFreshMasterShop();
        $masterDepartment    = StoreMasterDepartment::make()->action($this->tipMasterShop, [
            'code' => 'PTD-'.uniqid(),
            'name' => 'Price tips department',
        ]);
        $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
            'code' => 'PTF-'.uniqid(),
            'name' => 'Price tips family',
            'type' => MasterProductCategoryTypeEnum::FAMILY,
        ]);

        $this->tipMasterAsset = StoreMasterAsset::make()->action($masterFamily, [
            'code'    => 'PT-'.uniqid(),
            'name'    => 'Price tip product',
            'is_main' => true,
            'type'    => MasterAssetTypeEnum::PRODUCT,
            'price'   => 10,
            'stocks'  => [],
        ]);
        $this->tipMasterAsset->updateQuietly(['master_prices' => ['GBP' => ['value' => '10', 'independent' => false], 'EUR' => ['value' => '12', 'independent' => false]]]);

        $this->tipSignals = [
            'product'             => 'PT Price tip product',
            'currency'            => 'GBP',
            'price'               => 10.0,
            'units'               => 1.0,
            'cost'                => 2.0,
            'margin_pct'          => 80,
            'family_median_price' => 11.0,
            'sales'               => 80.0,
            'sales_last_year'     => 100.0,
            'new'                 => false,
            'days_on_sale'        => 700,
            'cover'               => 400.0,
            'monthly_sales'       => [],
            'organisations'       => [['organisation' => 'aw', 'days_of_cover' => 400, 'stock' => 50, 'sold_last_year' => 40, 'incoming' => 20, 'days_out_of_stock' => ['2026Q3' => 4]]],
            'offers'              => [],
            'price_changes'       => [['date' => '2025-03-10', 'change_pct' => -10.0, 'sales_change_pct' => 25.0]],
        ];
    });

    $overstocked = fn (array $signals): array => [...$signals, 'cover' => 600.0, 'sales' => 500.0, 'sales_last_year' => 1000.0];

    test('a product with over 18 months of stock and falling sales is flagged with the facts and no percentage', function () use ($overstocked) {
        \Illuminate\Support\Facades\Http::fake();
        $signals = $overstocked($this->tipSignals);

        $tip = GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, $signals);

        expect($tip->status)->toBe(MasterAssetPriceTipStatusEnum::OPEN)
            ->and($tip->kind)->toBe(MasterAssetPriceTipKindEnum::OVERSTOCKED)
            ->and($tip->change)->toBe(0)
            ->and($tip->reason)->toContain('600 days')
            ->and($tip->reason)->toContain('sales down 50%')
            ->and($tip->reason)->toContain('20 more on the way')
            ->and($tip->reason)->toContain('moved sales +25%')
            ->and($tip->state['cover'])->toEqual(600)
            ->and($this->tipMasterAsset->stats()->first()->price_tip_check)->toEqual(['outcome' => 'tip', 'text' => '']);

        expect(GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, $signals)->id)->toBe($tip->id);

        expect(GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, [...$signals, 'sales' => 900.0]))->toBeNull()
            ->and($tip->fresh()->status)->toBe(MasterAssetPriceTipStatusEnum::EXPIRED)
            ->and($this->tipMasterAsset->stats()->first()->price_tip_check)->toEqual(['outcome' => 'nothing', 'text' => 'No tip: stock and sales look normal']);

        \Illuminate\Support\Facades\Http::assertNothingSent();
    });

    test('a product is flagged for too much stock, for running out, or for falling behind its family, and for nothing else', function () use ($overstocked) {
        $signals    = $overstocked($this->tipSignals);
        $noIncoming = [['organisation' => 'aw', 'days_of_cover' => 20, 'stock' => 5, 'sold_last_year' => 40, 'incoming' => 0, 'days_out_of_stock' => []]];
        $runningOut = [...$signals, 'cover' => 20.0, 'sales' => 600.0, 'sales_last_year' => 400.0, 'organisations' => $noIncoming];
        $behind     = [...$signals, 'cover' => 200.0, 'family' => ['rank' => 9, 'products' => 12, 'products_selling' => 12, 'share_pct' => 3, 'family_change_pct' => 0]];

        expect(GenerateMasterAssetPriceTips::flag($signals))->toBe(MasterAssetPriceTipKindEnum::OVERSTOCKED)
            ->and(GenerateMasterAssetPriceTips::flag([...$signals, 'cover' => 300.0]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::flag([...$signals, 'sales' => 800.0]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::flag([...$signals, 'sales' => 50.0, 'sales_last_year' => 100.0]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::flag([...$signals, 'sales_last_year' => 0.0, 'new' => true]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::flag($runningOut))->toBe(MasterAssetPriceTipKindEnum::RUNNING_OUT)
            ->and(GenerateMasterAssetPriceTips::flag([...$runningOut, 'organisations' => $signals['organisations']]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::flag([...$runningOut, 'sales' => 420.0]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::flag($behind))->toBe(MasterAssetPriceTipKindEnum::BEHIND_FAMILY)
            ->and(GenerateMasterAssetPriceTips::flag([...$behind, 'family' => [...$behind['family'], 'family_change_pct' => -40]]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::reason($runningOut, MasterAssetPriceTipKindEnum::RUNNING_OUT))->toStartWith('Stock runs out in 20 days')
            ->and(GenerateMasterAssetPriceTips::reason($runningOut, MasterAssetPriceTipKindEnum::RUNNING_OUT))->toContain('sales up 50% on last year');
    });

    test('a price staff changed by hand, or a cost above the price, gets no tip and says why', function () use ($overstocked) {
        $signals = $overstocked($this->tipSignals);
        $tip     = GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, $signals);

        $changedAt = now()->subDays(5);
        expect(GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, [...$signals, 'price_changed_at' => $changedAt->toDateString()]))->toBeNull()
            ->and($tip->fresh()->status)->toBe(MasterAssetPriceTipStatusEnum::EXPIRED)
            ->and($this->tipMasterAsset->stats()->first()->price_tip_check)->toEqual(['outcome' => 'price_changed', 'text' => 'No tip: price changed by hand on '.$changedAt->format('j M').', no new tip for 30 days after that'])
            ->and(GenerateMasterAssetPriceTips::precheck([...$signals, 'price_changed_at' => now()->subDays(GenerateMasterAssetPriceTips::MANUAL_CHANGE_QUIET_DAYS + 1)->toDateString()]))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::precheck([...$signals, 'cost' => 170.82])['outcome'])->toBe('cost_above_price');

        $audit = fn (?int $userId, array $newValues, int $daysAgo, string $event = 'updated') => DB::table('audits')->insert([
            'group_id'       => $this->tipMasterAsset->group_id,
            'auditable_type' => $this->tipMasterAsset->getMorphClass(),
            'auditable_id'   => $this->tipMasterAsset->id,
            'event'          => $event,
            'user_id'        => $userId,
            'tags'           => '[]',
            'old_values'     => json_encode(['price' => '10']),
            'new_values'     => json_encode($newValues),
            'created_at'     => now()->subDays($daysAgo),
        ]);
        $userId = \App\Models\SysAdmin\User::value('id');
        $audit(null, ['price' => 9], 1);
        $audit($userId, ['name' => 'Renamed'], 1);
        $audit($userId, ['price' => 9], GenerateMasterAssetPriceTips::MANUAL_CHANGE_QUIET_DAYS + 5);
        $audit($userId, ['RRP GBP' => 1300], 1, 'updated_master_prices');
        expect(GenerateMasterAssetPriceTips::make()->lastManualPriceChanges([$this->tipMasterAsset->id]))->toBeEmpty();

        $audit($userId, ['price' => 9], 3);
        expect(GenerateMasterAssetPriceTips::make()->lastManualPriceChanges([$this->tipMasterAsset->id])->all())->toBe([$this->tipMasterAsset->id => now()->subDays(3)->toDateString()]);

        $audit($userId, ['Price EUR' => 790, 'Price GBP' => 649], 2, 'updated_master_prices');
        expect(GenerateMasterAssetPriceTips::make()->lastManualPriceChanges([$this->tipMasterAsset->id])->all())->toBe([$this->tipMasterAsset->id => now()->subDays(2)->toDateString()]);
    });

    test('lines on sale under 60 days and products that never sold are not looked at, and say why', function () use ($overstocked) {
        $signals = $overstocked($this->tipSignals);

        expect(GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, [...$signals, 'sales_last_year' => 0.0, 'new' => true, 'days_on_sale' => 30]))->toBeNull()
            ->and($this->tipMasterAsset->stats()->first()->price_tip_check)->toEqual(['outcome' => 'too_new', 'text' => 'No tip yet: new, on sale for 30 days'])
            ->and(GenerateMasterAssetPriceTips::precheck([...$signals, 'sales' => 0.0, 'sales_last_year' => 0.0])['outcome'])->toBe('no_sales')
            ->and(GenerateMasterAssetPriceTips::precheck([...$signals, 'cover' => null])['outcome'])->toBe('no_recent_sales')
            ->and(GenerateMasterAssetPriceTips::precheck([...$signals, 'cover' => null, 'organisations' => []])['outcome'])->toBe('no_stock');
    });

    test('stock cover is averaged over the organisations by what each sold in the last year', function () {
        $organisations = [
            ['organisation' => 'aw', 'days_of_cover' => 600, 'sold_last_year' => 90],
            ['organisation' => 'es', 'days_of_cover' => 0, 'sold_last_year' => 10],
            ['organisation' => 'sk', 'days_of_cover' => 730, 'sold_last_year' => 0],
        ];

        expect(GenerateMasterAssetPriceTips::salesWeightedCover($organisations))->toBe(540.0)
            ->and(GenerateMasterAssetPriceTips::salesWeightedCover(array_map(fn ($organisation) => [...$organisation, 'sold_last_year' => 0], $organisations)))->toBeNull()
            ->and(GenerateMasterAssetPriceTips::salesWeightedCover([]))->toBeNull();
    });

    test('staff turn a tip down with a reason, and the reason is kept for whoever reviews the family next', function () use ($overstocked) {
        $tip = GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, $overstocked($this->tipSignals));

        \Pest\Laravel\patch(route('grp.models.master_asset_price_tip.dismiss', ['masterAssetPriceTip' => $tip->id]), ['dismissed_reason' => ''])
            ->assertSessionHasErrors('dismissed_reason');

        \Pest\Laravel\patch(route('grp.models.master_asset_price_tip.dismiss', ['masterAssetPriceTip' => $tip->id]), ['dismissed_reason' => 'Christmas stock, sells in December'])
            ->assertSessionHasNoErrors();

        $tip->refresh();
        $feedback = GenerateMasterAssetPriceTips::make()->staffFeedback([], [$this->tipMasterAsset->master_family_id]);

        expect($tip->status)->toBe(MasterAssetPriceTipStatusEnum::DISMISSED)
            ->and($tip->dismissed_reason)->toBe('Christmas stock, sells in December')
            ->and($tip->dismissed_by_user_id)->toBe($this->adminGuest->getUser()->id)
            ->and($tip->audits()->where('new_values->status', 'dismissed')->exists())->toBeTrue()
            ->and($feedback)->toHaveCount(1)
            ->and($feedback->first()->dismissed_reason)->toBe('Christmas stock, sells in December')
            ->and(GenerateMasterAssetPriceTips::make()->staffFeedback([], [0]))->toBeEmpty();
    });

    test('the master shop lists every open price tip in one place', function () use ($overstocked) {
        GenerateMasterAssetPriceTips::make()->settle($this->tipMasterAsset, $overstocked($this->tipSignals));
        $masterShop = $this->tipMasterAsset->masterShop;

        get(route('grp.masters.master_shops.show.master_products.index', [$masterShop->slug, 'tab' => 'pricing']))
            ->assertOk()
            ->assertInertia(
                fn (AssertableInertia $page) => $page
                    ->where('tabs.navigation.pricing.title', 'Price tips')
                    ->where('tabs.navigation.pricing.number', 1)
                    ->has('pricing.data', 1)
                    ->where('pricing.data.0.code', $this->tipMasterAsset->code)
                    ->where('pricing.data.0.price_tip.label', 'Over 18 months of stock, sales falling')
                    ->missing('pricing.data.0.price_tip.change')
                    ->where('pricing.data.0.master_family_code', $this->tipMasterAsset->masterFamily->code)
                    ->etc()
            );

        \Pest\Laravel\post(route('grp.json.master_shop.pricing_sales', $masterShop->slug), ['interval' => 'quarter', 'ids' => [$this->tipMasterAsset->id]])
            ->assertOk();
    });

    test('too much stock is not flagged when the website is the problem, and the reason says how the website is doing', function () use ($overstocked) {
        $signals = $overstocked($this->tipSignals);
        $healthy = ['shops' => 20, 'online' => 20, 'online_without_images' => 0, 'family_visitors' => 900, 'family_visitors_change_pct' => 5];

        expect(GenerateMasterAssetPriceTips::verdict([...$signals, 'website' => $healthy])['kind'])->toBe(MasterAssetPriceTipKindEnum::OVERSTOCKED)
            ->and(GenerateMasterAssetPriceTips::verdict([...$signals, 'website' => [...$healthy, 'online' => 14]])['check']['outcome'])->toBe('website')
            ->and(GenerateMasterAssetPriceTips::verdict([...$signals, 'website' => [...$healthy, 'online_without_images' => 2]])['kind'])->toBeNull()
            ->and(GenerateMasterAssetPriceTips::verdict([...$signals, 'website' => [...$healthy, 'family_visitors_change_pct' => -40]])['kind'])->toBeNull()
            ->and(GenerateMasterAssetPriceTips::websiteReason($healthy))->toBe('website OK: online in 20 of 20 shops, family page visitors +5%')
            ->and(GenerateMasterAssetPriceTips::websiteReason([...$healthy, 'online' => 14, 'family_visitors_change_pct' => -40]))->toBe('website problem: offline in 6 of 20 shops, family page visitors -40%')
            ->and(GenerateMasterAssetPriceTips::reason([...$signals, 'offers' => ['Autumn 10% off', 'Older offer']], MasterAssetPriceTipKindEnum::OVERSTOCKED))->toContain('2 offers running, latest: Autumn 10% off')
            ->and(GenerateMasterAssetPriceTips::make()->websiteHealth([0]))->toBe([]);
    });

    test('the reason puts the product among its family', function () use ($overstocked) {
        $family = ['rank' => 26, 'products' => 31, 'products_selling' => 31, 'share_pct' => 1, 'family_change_pct' => -12];

        expect(GenerateMasterAssetPriceTips::familyReason($family, -10))->toBe('in the family: #26 of 31 by sales, 1% of family sales, family -12% vs this product -10%')
            ->and(GenerateMasterAssetPriceTips::reason([...$overstocked($this->tipSignals), 'family' => $family], MasterAssetPriceTipKindEnum::OVERSTOCKED))->toContain('in the family: #26 of 31')
            ->and(GenerateMasterAssetPriceTips::make()->familyContext([], collect()))->toBe([]);
    });
});

describe('competitor prices, HELP-3605', function () {
    beforeEach(function () {
        Config::set('services.openrouter.api_key', 'test-key');

        $this->competitorMasterShop = createFreshMasterShop();
        $masterDepartment           = StoreMasterDepartment::make()->action($this->competitorMasterShop, [
            'code' => 'CPD-'.uniqid(),
            'name' => 'Competitor department',
        ]);
        $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
            'code' => 'CPF-'.uniqid(),
            'name' => 'Competitor family',
            'type' => MasterProductCategoryTypeEnum::FAMILY,
        ]);
        $this->competitorMasterAsset = StoreMasterAsset::make()->action($masterFamily, [
            'code'    => 'CP-'.uniqid(),
            'name'    => 'Brass singing bowl 10cm',
            'is_main' => true,
            'type'    => MasterAssetTypeEnum::PRODUCT,
            'price'   => 10,
            'stocks'  => [],
        ]);
        $this->competitorMasterAsset->updateQuietly(['master_prices' => [group()->currency->code => ['value' => 10, 'independent' => false]]]);

        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode(['error' => 'faked browser', 'homepage' => null]))]);

        $this->competitor = \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name'        => 'Rival',
            'website'     => 'https://rival.example.com',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
            'search_url'  => 'https://rival.example.com/search?q={query}',
        ]);
    });

    $fakeBrowserAndAi = function (array $browser, array $aiProducts) {
        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode($browser))]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'openrouter.ai/*' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => json_encode(['products' => $aiProducts])]]]]),
        ]);
    };

    test('staff add a competitor whose trade login is kept encrypted and never shown back', function () {
        get(route('grp.masters.competitors.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('CreateModel')
                ->where('formData.blueprint.0.fields.master_shop_id.required', true)
                ->etc());

        post(route('grp.models.competitor.store'), [
            'master_shop_id' => $this->competitorMasterShop->id,
            'name'        => 'Trade rival',
            'website'     => 'https://trade.example.com',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
            'search_url'  => 'https://trade.example.com/search?q={query}',
            'login_url'   => 'https://trade.example.com/login',
            'username'    => 'buyer@example.com',
            'password'    => 'trade-secret',
        ])->assertRedirect(route('grp.masters.competitors.show', $this->competitorMasterShop->competitors()->where('name', 'Trade rival')->value('slug')));

        $competitor = $this->competitorMasterShop->competitors()->where('name', 'Trade rival')->firstOrFail();
        expect($competitor->password)->toBe('trade-secret')
            ->and(DB::table('competitors')->where('id', $competitor->id)->value('password'))->not->toContain('trade-secret');

        $competitor->update(['cookies' => [['name' => 'session', 'value' => 'x']]]);
        \Pest\Laravel\patch(route('grp.models.competitor.update', $competitor->id), ['username' => 'buyer@example.com', 'password' => ''])->assertSessionHasNoErrors()->assertRedirect();
        \Pest\Laravel\patch(route('grp.models.competitor.update', $competitor->id), ['search_url' => '?'])
            ->assertRedirect()
            ->assertSessionHasErrors(['search_url' => __('Search their website for any word, copy the link of the results page and put {query} where the word was, e.g. https://www.example.com/search?q={query}')]);
        $competitor->refresh();
        expect($competitor->password)->toBe('trade-secret')
            ->and($competitor->cookies)->toBeNull();

        get(route('grp.masters.competitors.edit', $competitor->slug))
            ->assertOk()
            ->assertDontSee('trade-secret');
        get(route('grp.masters.competitors.show', $competitor->slug))
            ->assertOk()
            ->assertDontSee('trade-secret')
            ->assertDontSee('buyer@example.com')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Masters/Competitor')
                ->where('competitor.has_login', true)
                ->where('competitor.read_method', 'search')
                ->missing('competitor.password')
                ->etc());

        post(route('grp.models.competitor.store'), [
            'master_shop_id' => $this->competitorMasterShop->id,
            'name'        => 'No query',
            'website'     => 'https://x.example.com',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
            'search_url'  => 'https://x.example.com/search',
        ])->assertSessionHasErrors('search_url');

        post(route('grp.models.competitor.store'), [
            'master_shop_id' => $this->competitorMasterShop->id,
            'name'        => 'Local file',
            'website'     => 'file://localhost/etc/passwd',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
        ])->assertSessionHasErrors('website');

        post(route('grp.models.competitor.store'), [
            'name'        => 'No shop',
            'website'     => 'https://y.example.com',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
        ])->assertSessionHasErrors('master_shop_id');
    });

    test('a tick on a match the AI only called similar makes it the same item and counts it', function () use ($fakeBrowserAndAi) {
        $fakeBrowserAndAi([
            'login_error' => null,
            'cookies'     => [],
            'pages'       => [[
                'url'     => 'https://rival.example.com/search?q=Brass',
                'status'  => 200,
                'blocked' => false,
                'text'    => 'Brass bowl 10cm pack of 2 £16.00',
                'links'   => [['href' => 'https://rival.example.com/p/brass-bowl?q=Brass+singing+bowl+10cm', 'text' => 'Brass bowl 10cm']],
            ]],
        ], [
            ['url' => 'https://rival.example.com/p/brass-bowl?q=Brass+singing+bowl+10cm', 'name' => 'Brass bowl 10cm', 'price' => 16, 'units' => 2, 'minimum_order' => null, 'same_item' => false],
        ]);

        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);
        $match = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->sole();
        $prices = fn () => \App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], group()->currency)->get($this->competitorMasterAsset->id);
        expect($match->is_same_item)->toBeFalse();

        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['status' => 'rejected'])->assertRedirect();
        expect($match->refresh()->is_same_item)->toBeFalse()
            ->and($prices())->toBeNull();
        $matchesTab = fn () => get(route('grp.masters.competitors.show', [$this->competitor->slug, 'tab' => 'matches']))->assertOk()->viewData('page')['props']['matches']['data'];
        $productTab = fn () => get(route('grp.masters.master_shops.show.master_products.show', [$this->competitorMasterShop->slug, $this->competitorMasterAsset->slug, 'tab' => 'competitors']))->assertOk()->viewData('page')['props']['competitors']['data'];
        expect($matchesTab())->toHaveCount(0)
            ->and($productTab())->toHaveCount(0);

        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['status' => 'confirmed'])->assertRedirect();
        expect($match->refresh()->is_same_item)->toBeTrue()
            ->and($prices())->toHaveCount(1);
        expect($matchesTab())->toHaveCount(1)
            ->and($productTab())->toHaveCount(1);

        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['status' => 'rejected'])->assertRedirect();
        expect($match->refresh()->is_same_item)->toBeFalse()
            ->and($prices())->toBeNull();
    });

    test('a search keeps only links that were on the page and staff confirm the match', function () use ($fakeBrowserAndAi) {
        $fakeBrowserAndAi([
            'login_error' => null,
            'cookies'     => [],
            'pages'       => [[
                'url'     => 'https://rival.example.com/search?q=Brass',
                'status'  => 200,
                'blocked' => false,
                'text'    => 'Brass bowl 10cm pack of 2 £16.00',
                'links'   => [['href' => 'https://rival.example.com/p/brass-bowl?q=Brass+singing+bowl+10cm', 'text' => 'Brass bowl 10cm']],
            ]],
        ], [
            ['url' => 'https://rival.example.com/p/brass-bowl?q=Brass+singing+bowl+10cm', 'name' => 'Brass bowl 10cm', 'price' => 16, 'units' => 2, 'minimum_order' => null, 'same_item' => true],
            ['url' => 'https://rival.example.com/p/made-up', 'name' => 'Made up', 'price' => 1, 'units' => 1, 'same_item' => true],
        ]);

        expect(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]))->toBe(1);

        $this->competitor->refresh();
        $match = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->sole();
        expect($this->competitor->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::OK)
            ->and($this->competitor->number_products)->toBe(1)
            ->and($match->competitorProduct->url)->toBe('https://rival.example.com/p/brass-bowl')
            ->and($match->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::SUGGESTED);

        $row = fn (string $code) => fn (array $rows) => collect($rows)->firstWhere('code', $code);
        get(route('grp.masters.competitors.prices.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Masters/CompetitorPrices')
                ->where('queryBuilderProps.default.columns', fn ($columns) => !collect($columns)->pluck('key')->contains('master_shop_name'))
                ->where('data.data', fn ($rows) => $row($this->competitorMasterAsset->code)($rows->toArray())['competitor_unit_price'] == 8
                    && $row($this->competitorMasterAsset->code)($rows->toArray())['difference'] === -20
                    && $row($this->competitorMasterAsset->code)($rows->toArray())['master_shop_slug'] === $this->competitorMasterShop->slug)
                ->where('pageHead.subNavigation2.0.label', 'To review')
                ->etc());
        get(route('grp.masters.competitors.prices.confirmed'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => $row($this->competitorMasterAsset->code)($rows->toArray()) === null)->etc());

        get(route('grp.masters.competitors.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Masters/Competitors')
                ->where('data.data', fn ($rows) => ($competitor = collect($rows->toArray())->firstWhere('id', $this->competitor->id))
                    && $competitor['master_shop_slug'] === $this->competitorMasterShop->slug
                    && $competitor['read_method'] === 'search'
                    && $competitor['sells_to_key'] === $this->competitor->sells_to->value
                    && !array_key_exists('password', $competitor) && !array_key_exists('feed_url', $competitor))
                ->etc());

        get(route('grp.masters.competitors.show', [$this->competitor->slug, 'tab' => 'matches']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Masters/Competitor')->has('matches.data', 1)->where('matches.data.0.status', 'suggested')->etc());
        get(route('grp.masters.competitors.show', [$this->competitor->slug, 'tab' => 'products']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('products.data', 1)->where('products.data.0.price', 16)->where('products.data.0.units', 2)->etc());

        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['status' => 'confirmed'])->assertRedirect();
        expect($match->refresh()->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED)
            ->and(\App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], group()->currency)->get($this->competitorMasterAsset->id))
            ->toBe([['competitor' => 'Rival', 'sells_to' => 'wholesale', 'same_item' => true, 'difference_pct' => -20]]);

        get(route('grp.masters.competitors.prices.confirmed'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => $row($this->competitorMasterAsset->code)($rows->toArray())['difference'] === -20)->etc());
        get(route('grp.masters.competitors.prices.rejected'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => $row($this->competitorMasterAsset->code)($rows->toArray()) === null)->etc());

        get(route('grp.masters.competitors.dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Masters/CompetitorsDashboard')
                ->where('dashboard.status.ok', fn ($ok) => $ok >= 1)
                ->where('dashboard.throughput.reviewed.this_week', fn ($n) => $n >= 1)
                ->where('dashboard.throughput.confirmed.this_week', fn ($n) => $n >= 1)
                ->where('dashboard.by_master_shop', fn ($shops) => ($shop = collect($shops->toArray())->firstWhere('slug', $this->competitorMasterShop->slug))
                    && $shop['dearer'] === 1 && $shop['cheaper'] === 0 && $shop['median_difference'] === -20 && $shop['products_with_price'] === 1)
                ->where('dashboard.trend', fn ($days) => count($days) === 30 && collect($days->toArray())->last()['confirmed'] >= 1)
                ->where('they_cheaper.data', fn ($rows) => $row($this->competitorMasterAsset->code)($rows->toArray())['difference'] === -20)
                ->where('we_cheaper.data', fn ($rows) => $row($this->competitorMasterAsset->code)($rows->toArray()) === null)
                ->where('competitors.data', fn ($rows) => ($competitor = collect($rows->toArray())->firstWhere('id', $this->competitor->id)) && $competitor['number_confirmed'] === 1 && $competitor['median_difference'] === -20)
                ->etc());

        \App\Actions\Masters\Competitor\StoreCompetitor::make()->action(createFreshMasterShop(), [
            'name'        => 'Rival elsewhere',
            'website'     => 'https://elsewhere.example.com',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
        ]);
        get(route('grp.masters.competitors.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('queryBuilderProps.default.columns', fn ($columns) => collect($columns)->pluck('key')->contains('master_shop_name'))
                ->where('masterShopOptions', fn ($options) => collect($options)->pluck('value')->contains($this->competitorMasterShop->slug) && collect($options)->every(fn ($option) => $option['count'] > 0))
                ->etc());
        get(route('grp.masters.competitors.index', ['elements' => ['master_shop' => $this->competitorMasterShop->slug]]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('masterShopFilter', $this->competitorMasterShop->slug)
                ->where('data.data', fn ($rows) => collect($rows->toArray())->every(fn ($row) => $row['master_shop_slug'] === $this->competitorMasterShop->slug))
                ->etc());
        $countCompetitors = fn (?array $masterShopIds = null) => \App\Models\Masters\Competitor::where('group_id', group()->id)
            ->when($masterShopIds !== null, fn ($query) => $query->whereIn('master_shop_id', $masterShopIds))->count();

        get(route('grp.dashboard.show'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard/GrpDashboard')
                ->missing('competitors')
                ->reloadOnly('competitors', fn (AssertableInertia $reload) => $reload
                    ->where('competitors.dearer', fn ($dearer) => $dearer >= 1)
                    ->where('competitors.number_competitors', $countCompetitors())));

        $shop             = \App\Models\Catalogue\Shop::where('group_id', group()->id)->firstOrFail();
        $shopMasterShopId = $shop->master_shop_id;
        $shop->update(['master_shop_id' => $this->competitorMasterShop->id]);
        $competitorsOf = fn (int $number) => fn (AssertableInertia $reload) => $reload
            ->where('competitors.number_competitors', $number)
            ->where('competitors.dearer', 1)
            ->where('competitors.cheaper', 0);

        try {
            expect($countCompetitors())->toBeGreaterThan($countCompetitors([$this->competitorMasterShop->id]));

            get(route('grp.org.shops.show.dashboard.show', [$shop->organisation->slug, $shop->slug]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly('competitors', $competitorsOf($countCompetitors([$this->competitorMasterShop->id]))));
            get(route('grp.org.dashboard.show', [$shop->organisation->slug]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly('competitors', $competitorsOf($countCompetitors($shop->organisation->shops()->whereNotNull('master_shop_id')->pluck('master_shop_id')->all()))));
        } finally {
            $shop->update(['master_shop_id' => $shopMasterShopId]);
        }
    });

    test('a site with a trade login is logged into afresh for every batch, without the cookies of the last one', function () use ($fakeBrowserAndAi) {
        $this->competitor->update(['login_url' => 'https://rival.example.com/login', 'username' => 'buyer@example.com', 'password' => 'trade-secret', 'cookies' => [['name' => 'session', 'value' => 'old']]]);
        $fakeBrowserAndAi(['login_error' => null, 'cookies' => [['name' => 'session', 'value' => 'new']], 'pages' => []], []);

        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);

        \Illuminate\Support\Facades\Process::assertRan(fn (\Illuminate\Process\PendingProcess $process) => (json_decode($process->input, true)['login']['username'] ?? null) === 'buyer@example.com' && json_decode($process->input, true)['cookies'] === []);
        expect($this->competitor->refresh()->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::OK);
    });

    test('batches that fail together raise one alert, and a later read that works closes it', function () use ($fakeBrowserAndAi) {
        \Illuminate\Support\Facades\Bus::fake(array_map(
            fn (string $action) => fn ($job) => $job instanceof \Lorisleiva\Actions\Decorators\JobDecorator && $job->decorates($action),
            [\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\PushStaffMessage::class]
        ));
        $this->competitor->update(['status' => \App\Enums\Masters\Competitor\CompetitorStatusEnum::OK]);
        $batches = [$this->competitor->fresh(), $this->competitor->fresh()];
        $alerts  = fn () => \App\Models\Chat\StaffAlert::where('key', \App\Actions\Masters\Competitor\ResearchCompetitorPrices::alertKey($this->competitor))->get();
        $read    = fn (\App\Models\Masters\Competitor $competitor) => \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($competitor, [$this->competitorMasterAsset->id]);

        $fakeBrowserAndAi(['error' => 'Runtime.callFunctionOn timed out'], []);
        array_map($read, $batches);
        expect($alerts())->toHaveCount(1)
            ->and($alerts()[0]->occurrences)->toBe(2);

        $fakeBrowserAndAi(['login_error' => null, 'cookies' => [], 'pages' => []], []);
        $read($this->competitor->fresh());
        expect($alerts()[0]->status)->toBe(\App\Models\Chat\StaffAlert::STATUS_OPEN);

        $this->travel(1)->days();
        $read($this->competitor->fresh());
        expect($alerts())->toHaveCount(1)
            ->and($alerts()[0]->status)->toBe(\App\Models\Chat\StaffAlert::STATUS_RESOLVED);
    });

    test('a search link that lands on a page without the searched words is replaced by the one the site publishes, or flagged', function () {
        $emptySearch = ['login_error' => null, 'cookies' => [], 'pages' => [['url' => 'https://rival.example.com/search?q=x', 'final_url' => 'https://rival.example.com/busqueda', 'status' => 200, 'blocked' => false, 'text' => 'Welcome to Rival, search our catalogue', 'links' => []]]];
        $realSearch  = ['login_error' => null, 'cookies' => [], 'pages' => [['url' => 'https://rival.example.com/busqueda?search=x', 'final_url' => 'https://rival.example.com/busqueda?search=x', 'status' => 200, 'blocked' => false, 'text' => $this->competitorMasterAsset->name.' £16.00', 'links' => []]]];
        $homepage    = '<html><head><script type="application/ld+json">{"@context":"https://schema.org","@type":"WebSite","url":"https://rival.example.com/","potentialAction":{"@type":"SearchAction","target":"https://www.rival.example.com/busqueda?search={search_term_string}","query-input":"required name=search_term_string"}}</script></head></html>';

        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::sequence()->push(\Illuminate\Support\Facades\Process::result(json_encode($emptySearch)))->push(\Illuminate\Support\Facades\Process::result(json_encode($realSearch)))]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'rival.example.com*' => \Illuminate\Support\Facades\Http::response($homepage),
            'openrouter.ai/*'    => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => json_encode(['products' => []])]]]]),
        ]);

        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);
        expect($this->competitor->refresh()->search_url)->toBe('https://www.rival.example.com/busqueda?search={query}')
            ->and($this->competitor->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::OK);

        $this->competitor->update(['search_url' => 'https://rival.example.com/search?q={query}']);
        $homepageInBrowser = ['login_error' => null, 'cookies' => [], 'pages' => [['url' => 'https://rival.example.com', 'final_url' => 'https://rival.example.com/', 'status' => 200, 'blocked' => false, 'text' => 'Welcome', 'links' => [], 'search_actions' => [['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => 'https://rival.example.com/find?term={term}'], 'query-input' => ['@type' => 'PropertyValueSpecification', 'valueName' => 'term']]]]]];
        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::sequence()->push(\Illuminate\Support\Facades\Process::result(json_encode($emptySearch)))->push(\Illuminate\Support\Facades\Process::result(json_encode($homepageInBrowser)))->push(\Illuminate\Support\Facades\Process::result(json_encode($realSearch)))]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'rival.example.com*' => \Illuminate\Support\Facades\Http::response('Forbidden', 403),
            'openrouter.ai/*'    => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => json_encode(['products' => []])]]]]),
        ]);

        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);
        expect($this->competitor->refresh()->search_url)->toBe('https://rival.example.com/find?term={query}')
            ->and($this->competitor->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::OK);

        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode($emptySearch))]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('<html></html>')]);

        expect(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]))->toBe(0)
            ->and($this->competitor->refresh()->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::SEARCH_BROKEN)
            ->and($this->competitor->last_error)->toContain('{query}');
        \Illuminate\Support\Facades\Http::assertNotSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), 'openrouter.ai'));

        expect(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::findSearchUrl('https://rival.example.com'))->toBeNull()
            ->and(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::searchIsBroken([['final_url' => 'https://rival.example.com/p/brass-bowl', 'text' => 'Brass singing bowl 10cm', 'blocked' => false]], ['Brass singing bowl 10cm']))->toBeFalse();

        get(route('grp.masters.competitors.dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('dashboard.status.failures', fn ($failures) => collect($failures->toArray())->firstWhere('id', $this->competitor->id)['reason'] === 'The search link does not search')->etc());
    });

    test('a search link missing its question mark lands on a not found page that is not taken for a search', function () {
        $notFound = ['final_url' => 'https://rival.example.com/searchq=singing%20bowl', 'status' => 404, 'blocked' => false, 'text' => 'Page not found /searchq=singing bowl'];
        $results  = ['final_url' => 'https://rival.example.com/search?q=singing%20bowl', 'status' => 200, 'blocked' => false, 'text' => 'Singing bowl results'];
        $search   = fn (array $pages) => \App\Actions\Masters\Competitor\ResearchCompetitorPrices::searchIsBroken($pages, ['Singing bowl', 'Singing bowl']);

        expect($search([$notFound, $notFound]))->toBeTrue()
            ->and($search([$notFound, $results]))->toBeFalse()
            ->and($search([array_merge($notFound, ['status' => 200]), array_merge($notFound, ['status' => 200])]))->toBeFalse();

        $this->competitor->update(['search_url' => 'https://rival.example.com/searchq={query}']);
        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode(['login_error' => null, 'cookies' => [], 'pages' => [array_merge($notFound, ['url' => 'https://rival.example.com/searchq=x', 'links' => []])]]))]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('<html></html>')]);

        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);

        expect($this->competitor->refresh()->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::SEARCH_BROKEN);
    });

    test('the dashboard explains the first steps when there are no competitors', function () {
        \App\Models\Masters\Competitor::where('group_id', group()->id)->delete();

        get(route('grp.masters.competitors.dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Masters/CompetitorsDashboard')
                ->where('dashboard.number_competitors', 0)
                ->where('can_edit', true)
                ->missing('dashboard.status')
                ->etc());
    });

    test('masters view without masters edit can look but not add or review', function () use ($fakeBrowserAndAi) {
        $fakeBrowserAndAi([
            'login_error' => null,
            'cookies'     => [],
            'pages'       => [['url' => 'https://rival.example.com/search?q=Brass', 'status' => 200, 'blocked' => false, 'text' => 'Brass bowl', 'links' => [['href' => 'https://rival.example.com/p/brass-bowl', 'text' => 'Brass bowl']]]],
        ], [['url' => 'https://rival.example.com/p/brass-bowl', 'name' => 'Brass bowl', 'price' => 16, 'units' => 2, 'minimum_order' => null, 'same_item' => true]]);
        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);
        $match = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->sole();

        $originalRoles       = $this->user->roles->pluck('name')->toArray();
        $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();
        try {
            actingAsUserWithOnlyPermissions($this->user, ['masters.view']);
            foreach (['grp.masters.competitors.dashboard', 'grp.masters.competitors.index', 'grp.masters.competitors.prices.index'] as $routeName) {
                get(route($routeName))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit', false)->missing('pageHead.actions.0')->etc());
            }
            get(route('grp.masters.competitors.show', $this->competitor->slug))->assertOk();
            get(route('grp.masters.competitors.create'))->assertForbidden();
            get(route('grp.masters.competitors.edit', $this->competitor->slug))->assertForbidden();
            post(route('grp.models.competitor.store'), ['master_shop_id' => $this->competitorMasterShop->id, 'name' => 'Nope', 'website' => 'https://nope.example.com', 'sells_to' => 'wholesale', 'currency_id' => group()->currency_id])->assertForbidden();
            \Pest\Laravel\patch(route('grp.models.competitor.update', $this->competitor->id), ['name' => 'Nope'])->assertForbidden();
            \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['status' => 'confirmed'])->assertForbidden();
            expect($match->refresh()->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::SUGGESTED);
        } finally {
            setPermissionsTeamId($this->user->group_id);
            $this->user->syncPermissions($originalPermissions);
            actingAsUserWithRoles($this->user, $originalRoles);
            \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
        }
    });

    test('a failed login marks the competitor and reads nothing', function () use ($fakeBrowserAndAi) {
        $fakeBrowserAndAi(['login_error' => 'wrong login', 'cookies' => [], 'pages' => []], []);

        expect(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]))->toBe(0)
            ->and($this->competitor->refresh()->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::LOGIN_FAILED)
            ->and($this->competitor->last_error)->toBe('Their website did not accept the email and password. Check them on Edit');

        foreach (['no login form' => 'The login page has no email box', 'no password field' => 'The login page did not ask for a password', 'blocked' => 'The website asked to prove we are not a robot', 'something new' => 'Could not log in to their website'] as $loginError => $plain) {
            $fakeBrowserAndAi(['login_error' => $loginError, 'cookies' => [], 'pages' => []], []);
            \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);
            expect($this->competitor->refresh()->last_error)->toStartWith($plain);
        }

        $fakeBrowserAndAi(['error' => 'Runtime.callFunctionOn timed out'], []);
        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);
        expect($this->competitor->refresh()->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::ERROR)
            ->and($this->competitor->last_error)->toBe('The browser could not read their website this time. It is tried again at the next read');
    });


    test('a competitor in another language is matched and searched with our names in that language', function () use ($fakeBrowserAndAi) {
        $spanish    = \App\Models\Helpers\Language::where('code', 'es')->firstOrFail();
        $ourName    = fn () => \App\Actions\Masters\Competitor\MatchCompetitorProducts::localNames($this->competitor->refresh(), [$this->competitorMasterAsset->id])[$this->competitorMasterAsset->id];
        $this->competitor->update(['language_id' => $spanish->id]);

        \Illuminate\Support\Facades\DB::table('master_assets')->where('id', $this->competitorMasterAsset->id)->update(['name_i8n' => json_encode(['es' => 'Cuenco tibetano de latón 10cm'])]);
        expect($ourName())->toBe('Cuenco tibetano de latón 10cm');

        [, $product] = createProduct($this->shop);
        \Illuminate\Support\Facades\DB::table('shops')->where('id', $this->shop->id)->update(['master_shop_id' => $this->competitorMasterShop->id, 'language_id' => $spanish->id]);
        \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)->update(['master_product_id' => $this->competitorMasterAsset->id, 'name' => 'Cuenco cantor de latón 10cm']);
        expect($ourName())->toBe('Cuenco cantor de latón 10cm');

        $this->competitor->products()->create(['code' => 'ES-1', 'name' => 'Cuenco cantor de latón 10cm', 'price' => 8, 'fetched_at' => now()]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'openrouter.ai/api/alpha/*' => function (\Illuminate\Http\Client\Request $request) {
                $choice = array_search('Cuenco cantor de latón 10cm: the same item', $request['questions']['answer']['criteria'], true);

                return \Illuminate\Support\Facades\Http::response(['answers' => ['answer' => ['choice' => $choice, 'probabilities' => [$choice => 0.9, 'none' => 0.1]]]]);
            },
        ]);
        expect(\App\Actions\Masters\Competitor\MatchCompetitorProducts::make()->queue($this->competitor, sync: true))->toBe(1);
        \Illuminate\Support\Facades\Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), 'decisions')
            && $request['state']['our_product']['name'] === 'Brass singing bowl 10cm'
            && $request['state']['our_product']['name_in_their_language'] === 'Cuenco cantor de latón 10cm');

        $fakeBrowserAndAi(['login_error' => null, 'cookies' => [], 'pages' => []], []);
        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]);
        \Illuminate\Support\Facades\Process::assertRan(fn (\Illuminate\Process\PendingProcess $process) => in_array('https://rival.example.com/search?q='.urlencode('Cuenco cantor de latón'), json_decode($process->input, true)['urls'] ?? [], true));

        $this->competitor->update(['language_id' => \App\Models\Helpers\Language::where('code', 'en')->value('id')]);
        expect($ourName())->toBe('Brass singing bowl 10cm')
            ->and(\App\Actions\Masters\Competitor\FetchCompetitorIntel::languageId('es_ES'))->toBe($spanish->id)
            ->and(\App\Actions\Masters\Competitor\FetchCompetitorIntel::languageId('es'))->toBe($spanish->id)
            ->and(\App\Actions\Masters\Competitor\FetchCompetitorIntel::languageId(''))->toBeNull();

        \Pest\Laravel\patch(route('grp.models.competitor.update', $this->competitor->id), ['language_id' => $spanish->id])->assertRedirect();
        get(route('grp.masters.competitors.show', $this->competitor->slug))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('competitor.language', $spanish->name)->etc());
    });

    test('a product feed is read and Jev picks the same item from the closest names', function () {
        $feed = implode("\r\n", [
            "Item No\tStock Level\tItem Name\tPrice\tBarcode\tMin Order Qty\tRRP\tDiscontinued\tURL Links\tMaterial\tHeight\tWidth\tDepth\tCommodity Code\tDescription",
            "SB-12\t10\tSet of 12 Brass Singing Bowls 10cm\t96.00\t111\t1\t15.99\tFalse\thttps://rival.example.com/i/sb-12.jpg\tBrass\t5\t10\t10\t8306290000\t<p>Hand hammered bowls</p>",
            "SB-RED\t4\tRed Brass Singing Bowl 10cm Stand\t5.00\t222\t1\t\tFalse\t\t\t\t\t\t\t",
            "OLD-1\t0\tBrass Singing Bowl 10cm Old\t3.00\t333\t1\t\tTrue\t\t\t\t\t\t\t",
            "MUG-1\t9\tWhite Mug\t2.00\t444\t6\t5.99\tFalse\t\t\t\t\t\t\t",
        ]);

        $this->competitor->update(['feed_url' => 'https://feeds.example.com/stock.txt']);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'feeds.example.com/*'        => \Illuminate\Support\Facades\Http::response($feed),
            'openrouter.ai/api/alpha/*'  => function (\Illuminate\Http\Client\Request $request) {
                $choice = array_search('Set of 12 Brass Singing Bowls 10cm: the same item', $request['questions']['answer']['criteria'], true);

                return \Illuminate\Support\Facades\Http::response(['answers' => ['answer' => ['choice' => $choice, 'probabilities' => [$choice => 0.9, 'none' => 0.1]]]]);
            },
        ]);

        expect(\App\Actions\Masters\Competitor\ImportCompetitorFeed::make()->handle($this->competitor))->toBe(3)
            ->and($this->competitor->refresh()->number_products)->toBe(3)
            ->and(\App\Actions\Masters\Competitor\MatchCompetitorProducts::make()->queue($this->competitor, sync: true))->toBe(1);

        $matches = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->with('competitorProduct')->get()->keyBy('competitorProduct.code');
        expect($matches['SB-12']->competitorProduct->data)->toEqual(['description' => 'Hand hammered bowls', 'material' => 'Brass', 'size_cm' => '5 x 10 x 10', 'tariff_code' => '8306290000']);
        \Illuminate\Support\Facades\Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), 'decisions') && ($request['state']['competitor'][0]['material'] ?? $request['state']['competitor'][1]['material'] ?? null) === 'Brass');
        expect($matches->keys()->sort()->values()->all())->toBe(['SB-12', 'SB-RED'])
            ->and($matches['SB-12']->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED)
            ->and($matches['SB-12']->is_same_item)->toBeTrue()
            ->and((float) $matches['SB-12']->competitorProduct->units)->toBe(12.0)
            ->and($matches['SB-RED']->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::REJECTED)
            ->and(\App\Actions\Masters\Competitor\MatchCompetitorProducts::make()->queue($this->competitor, sync: true))->toBe(0)
            ->and(\App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], group()->currency)->get($this->competitorMasterAsset->id)[0]['difference_pct'])->toBe(-20);

        get(route('grp.masters.competitors.prices.confirmed'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('data.data', fn ($rows) => ($match = collect($rows->toArray())->firstWhere('code', $this->competitorMasterAsset->code))
                    && $match['is_auto_confirmed'] === true && $match['confidence'] === 90)
                ->etc());
        get(route('grp.masters.competitors.show', $this->competitor->slug))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('competitor.read_method', 'feed')->etc());
        get(route('grp.masters.master_shops.show.master_products.show', ['masterShop' => $this->competitorMasterAsset->masterShop->slug, 'masterProduct' => $this->competitorMasterAsset->slug, 'tab' => 'competitors']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tabs.navigation.competitors.title', 'Competitors')
                ->where('competitors.data', fn ($rows) => collect($rows->toArray())->pluck('competitor_product_name')->all() === ['Set of 12 Brass Singing Bowls 10cm'])
                ->etc());
        get(route('grp.masters.master_shops.show.master_products.show', ['masterShop' => $this->competitorMasterAsset->masterShop->slug, 'masterProduct' => $this->competitorMasterAsset->slug]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('showcase.competitors.to_review', 0)
                ->where('showcase.competitors.prices.0.competitor', $this->competitor->name)
                ->where('showcase.competitors.prices.0.competitor_slug', $this->competitor->slug)
                ->where('showcase.competitors.prices.0.difference', -20)
                ->etc());
    });

    test('a competitor with only a website that is a Shopify shop has its catalogue read as the feed, one row per pack size', function () {
        \Illuminate\Support\Sleep::fake();
        $mandarin = ['id' => 1, 'title' => 'Mandarin Essential Oil', 'handle' => 'mandarin', 'body_html' => "<p>Cold pressed &amp;\n pure</p>", 'images' => [['src' => 'https://cdn.example.com/m.jpg']], 'variants' => [
            ['id' => 11, 'title' => '10ml', 'sku' => 'E-MAN', 'price' => '2.99', 'grams' => 30],
            ['id' => 12, 'title' => '100ml', 'sku' => 'E-MAN', 'price' => '12.50', 'grams' => 0],
            ['id' => 13, 'title' => 'Free sample', 'sku' => null, 'price' => '0.00', 'grams' => 0],
        ]];
        $bowl = ['id' => 2, 'title' => 'Brass Singing Bowl 10cm', 'handle' => 'bowl', 'body_html' => '', 'images' => [], 'variants' => [
            ['id' => 21, 'title' => 'Default Title', 'sku' => 'SB-1', 'price' => '9.00', 'grams' => 450],
        ]];
        $shopPages = function (array $pages) {
            \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
            \Illuminate\Support\Facades\Http::fake(['*.example.com/*' => function (\Illuminate\Http\Client\Request $request) use ($pages) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

                return \Illuminate\Support\Facades\Http::response($pages[$query['limit'] === '1' ? 1 : (int) $query['page']] ?? ['products' => []]);
            }]);
        };
        $shopPages([1 => ['products' => [$mandarin]], 2 => ['products' => [$bowl]]]);

        $shopCompetitor = \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name'        => 'Shop rival',
            'website'     => 'https://shop.example.com/collections/oils',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
        ]);
        foreach ([$this->competitor, $shopCompetitor] as $competitor) {
            $this->artisan('masters:competitor-feeds', ['--competitor' => $competitor->id, '--no-match' => true])->assertSuccessful();
        }

        $shopCompetitor->refresh();
        $rows = $shopCompetitor->products()->get()->keyBy('code');
        expect($this->competitor->refresh()->feed_url)->toBeNull()
            ->and($shopCompetitor->feed_url)->toBe('https://shop.example.com/products.json')
            ->and($shopCompetitor->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::OK)
            ->and($shopCompetitor->number_products)->toBe(3)
            ->and($rows->pluck('code')->sort()->values()->all())->toBe(['11', '12', '21'])
            ->and($rows['12']->name)->toBe('Mandarin Essential Oil 100ml')
            ->and((float) $rows['12']->price)->toBe(12.5)
            ->and($rows['12']->url)->toBe('https://shop.example.com/products/mandarin?variant=12')
            ->and($rows['12']->image_url)->toBe('https://cdn.example.com/m.jpg')
            ->and($rows['11']->data)->toEqual(['description' => 'Cold pressed & pure', 'weight_g' => 30])
            ->and($rows['21']->name)->toBe('Brass Singing Bowl 10cm');

        $shopPages([1 => ['products' => [$mandarin]], 2 => '<html>Checking your browser</html>']);
        expect(\App\Actions\Masters\Competitor\ImportCompetitorFeed::make()->handle($shopCompetitor))->toBe(0)
            ->and($shopCompetitor->refresh()->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::ERROR)
            ->and($shopCompetitor->products()->count())->toBe(3);

        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['shop.example.com/*' => \Illuminate\Support\Facades\Http::response('<html>Not found</html>', 404)]);
        expect(\App\Actions\Masters\Competitor\ImportCompetitorFeed::findShopifyFeed('https://shop.example.com'))->toBeNull();
    });

    test('a competitor whose website is a WooCommerce shop has its public catalogue read, one row per option', function () {
        \Illuminate\Support\Sleep::fake();
        $product = fn (int $id, string $type, string $name, string $price, string $variation = '') => [
            'id' => $id, 'type' => $type, 'name' => $name, 'variation' => $variation, 'permalink' => "https://woo.example.com/product/$id/",
            'short_description' => '<p>Hand rolled</p>', 'description' => '', 'images' => [['src' => "https://woo.example.com/i/$id.jpg"]],
            'prices' => ['price' => $price, 'currency_minor_unit' => 2],
        ];
        $shopPages = function (bool $variationsWork) use ($product) {
            \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
            \Illuminate\Support\Facades\Http::fake(['woo.example.com/*' => function (\Illuminate\Http\Client\Request $request) use ($product, $variationsWork) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

                return match (true) {
                    str_contains($request->url(), 'products.json')  => \Illuminate\Support\Facades\Http::response('Not found', 404),
                    ($query['type'] ?? null) === 'variation'         => $variationsWork
                        ? \Illuminate\Support\Facades\Http::response([$product(104, 'variation', 'Rose Oil', '300', 'Size: 10ml'), $product(105, 'variation', 'Rose Oil', '1200', 'Size: 50ml')], 200, ['X-WP-TotalPages' => 1])
                        : \Illuminate\Support\Facades\Http::response('error', 500),
                    ($query['page'] ?? '1') === '1'                  => \Illuminate\Support\Facades\Http::response([$product(101, 'simple', 'Nag Champa &#8211; 15g', '450'), $product(102, 'simple', 'Trade only', '')], 200, ['X-WP-TotalPages' => 2]),
                    $query['page'] === '2'                           => \Illuminate\Support\Facades\Http::response([$product(103, 'variable', 'Rose Oil', '300')], 200, ['X-WP-TotalPages' => 2]),
                    default                                          => \Illuminate\Support\Facades\Http::response(['code' => 'rest_post_invalid_page_number'], 400),
                };
            }]);
        };
        $shopPages(true);

        $wooCompetitor = \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name'        => 'Woo rival',
            'website'     => 'https://woo.example.com/shop/',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
        ]);
        $this->artisan('masters:competitor-feeds', ['--competitor' => $wooCompetitor->id, '--no-match' => true])->assertSuccessful();

        $wooCompetitor->refresh();
        $rows = $wooCompetitor->products()->get()->keyBy('code');
        expect($wooCompetitor->feed_url)->toBe('https://woo.example.com/wp-json/wc/store/v1/products')
            ->and($wooCompetitor->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::OK)
            ->and($rows->pluck('code')->sort()->values()->all())->toBe(['101', '104', '105'])
            ->and($rows['101']->name)->toBe('Nag Champa – 15g')
            ->and((float) $rows['101']->price)->toBe(4.5)
            ->and($rows['101']->url)->toBe('https://woo.example.com/product/101/')
            ->and($rows['101']->image_url)->toBe('https://woo.example.com/i/101.jpg')
            ->and($rows['101']->data)->toEqual(['description' => 'Hand rolled'])
            ->and($rows['104']->name)->toBe('Rose Oil Size: 10ml')
            ->and((float) $rows['105']->price)->toBe(12.0)
            ->and(\App\Http\Resources\Masters\CompetitorsResource::readMethod($wooCompetitor->feed_url, false))->toBe('woocommerce');

        $shopPages(false);
        expect(\App\Actions\Masters\Competitor\ImportCompetitorFeed::make()->handle($wooCompetitor))->toBe(1)
            ->and($wooCompetitor->refresh()->status)->toBe(\App\Enums\Masters\Competitor\CompetitorStatusEnum::OK)
            ->and($wooCompetitor->products()->pluck('code')->sort()->values()->all())->toBe(['101', '104', '105']);

        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['woo.example.com/*' => \Illuminate\Support\Facades\Http::response('<html>Not found</html>', 404)]);
        expect(\App\Actions\Masters\Competitor\ImportCompetitorFeed::findWooCommerceFeed('https://woo.example.com'))->toBeNull();
    });

    test('pack sizes are read from the name, or from the start of the description when the name gives none', function () {
        $units = fn (string $name, string $description = '') => \App\Actions\Masters\Competitor\MatchCompetitorProducts::packUnits($name, $description);

        expect($units('Set of 12 Rosemary Incense Sticks'))->toBe(12.0)
            ->and($units('12 Packs of Palo Santo Smudge'))->toBe(12.0)
            ->and($units('White Buddha Head Oil Burner'))->toBe(1.0)
            ->and($units('Jute Rug 20 x 30cm'))->toBe(1.0)
            ->and($units('Set of 4 Coasters 10cm x 10cm'))->toBe(4.0)
            ->and($units('Rose Oil 6 x 10ml'))->toBe(6.0)
            ->and($units('Vijayshree Golden Buddha Incense 15gm x 12pkts'))->toBe(12.0)
            ->and($units('Golden Nag Himalaya Incense Cones – Vijayshree 12 Pks'))->toBe(12.0)
            ->and($units('Golden Nag Champa Incense Cones 12pks'))->toBe(12.0)
            ->and($units('Satya Assorted Incense (12 boxes) 15 grams'))->toBe(12.0)
            ->and($units('Incense Holder Set of 6pc'))->toBe(6.0)
            ->and($units('Gemstone Pendant Set (5pc)'))->toBe(5.0)
            ->and($units('Incense Holder Set 6 Unit'))->toBe(6.0)
            ->and($units('Satya Incense 15gm - Gold'))->toBe(1.0)
            ->and($units('Handmade Tibetan Notebook 5″ x 7″'))->toBe(1.0)
            ->and($units('Boho Rug 100% Cotton (170cm x 120cm)'))->toBe(1.0)
            ->and($units('Shea Butter Pack of 500g'))->toBe(1.0)
            ->and($units('Satya Good Vibes Incense', 'Satya Good Vibes Incense – 12 x Packs 15g Satya Incense Sticks are a fantastic way to enjoy this famous fragrance. 15g x 3 Boxes of original incense sticks.'))->toBe(12.0)
            ->and($units('Golden Palo Santo Incense Vijayshree', 'Golden Palo Santo Incense Vijayshree 15gm x 12pkts These are the most popular incense of the world.'))->toBe(12.0)
            ->and($units('Citronella Dhoop Cones', '<p>Citronella Dhoop Cones – Box of 12 packs of dhoop cones, 12 cones with a stand in each pack. Sandalwood acts as a sedative.</p>'))->toBe(12.0)
            ->and($units('Green Tree Jasmine Incense 15 Sticks', 'Green Tree Jasmine Incense 15 Sticks. Pack of 15 hand-made incense sticks.'))->toBe(1.0)
            ->and($units('Oil Burner', 'Very nice oil burner. Minimum purchase is 2 pieces'))->toBe(1.0)
            ->and($units('Brass Bowl 10pkts', 'Brass bowl – 12 x Packs'))->toBe(10.0);
    });

    test('their set is compared as one only when ours is a set sold as one item', function () {
        $isSet = fn (string $name, float $units) => \App\Actions\Masters\Competitor\MatchCompetitorProducts::isSetItem($name, $units);

        expect($isSet('Set of 4 Square Coasters', 1.0))->toBeTrue()
            ->and($isSet('Box of 12 Amber cones', 12.0))->toBeFalse()
            ->and($isSet('Satya Incense 15gm - Gold', 1.0))->toBeFalse();
    });

    test('a box of packets in their name or description is compared per packet, and staff can correct the units of a match', function () {
        $this->competitorMasterAsset->update(['name' => 'Golden Buddha Incense 15gm', 'price' => 12, 'units' => 12, 'master_prices' => [group()->currency->code => ['value' => 12, 'independent' => false]]]);
        $this->competitor->products()->create(['code' => 'GB-12', 'name' => 'Golden Buddha Incense 15gm x 12pkts', 'price' => 6, 'fetched_at' => now()]);
        $this->competitor->products()->create(['code' => 'GB-D', 'name' => 'Golden Buddha Incense 15gm Gold', 'price' => 9, 'data' => ['description' => 'Golden Buddha Incense 15gm Gold – 12 x Packs 15g. Hand rolled in India.'], 'fetched_at' => now()]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['openrouter.ai/api/alpha/*' => function (\Illuminate\Http\Client\Request $request) {
            $choice = array_search('Golden Buddha Incense 15gm x 12pkts: the same item', $request['questions']['answer']['criteria'], true);

            return \Illuminate\Support\Facades\Http::response(['answers' => ['answer' => ['choice' => $choice, 'probabilities' => [$choice => 0.9, 'none' => 0.1]]]]);
        }]);

        expect(\App\Actions\Masters\Competitor\MatchCompetitorProducts::make()->queue($this->competitor, sync: true))->toBe(1);

        $matches = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->with('competitorProduct')->get()->keyBy('competitorProduct.code');
        expect((float) $matches['GB-12']->competitorProduct->units)->toBe(12.0)
            ->and((float) $matches['GB-D']->competitorProduct->units)->toBe(12.0)
            ->and($matches['GB-12']->competitor_units)->toBeNull();

        $match = $matches->first(fn ($match) => $match->status === \App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED);
        $row   = function () {
            $found = null;
            get(route('grp.masters.competitors.prices.confirmed'))->assertOk()->assertInertia(function (AssertableInertia $page) use (&$found) {
                $page->where('data.data', function ($rows) use (&$found) {
                    $found = collect($rows->toArray())->firstWhere('code', $this->competitorMasterAsset->code);

                    return true;
                })->etc();
            });

            return $found;
        };
        expect($match->competitorProduct->code)->toBe('GB-12')
            ->and(\App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], group()->currency)->get($this->competitorMasterAsset->id)[0]['difference_pct'])->toBe(-50)
            ->and($row()['competitor_units'])->toEqual(12)
            ->and($row()['difference'])->toBe(-50);

        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['competitor_units' => 0])->assertSessionHasErrors('competitor_units');
        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), [])->assertSessionHasErrors(['status', 'competitor_units']);
        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['competitor_units' => 0.5])->assertSessionHasNoErrors();
        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['competitor_units' => 6])->assertRedirect();

        expect((float) $match->refresh()->competitor_units)->toBe(6.0)
            ->and($match->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED)
            ->and($match->reviewed_by_user_id)->toBeNull()
            ->and((float) $match->competitorProduct->units)->toBe(12.0)
            ->and(\App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], group()->currency)->get($this->competitorMasterAsset->id)[0]['difference_pct'])->toBe(0)
            ->and($row()['competitor_units'])->toEqual(6)
            ->and($row()['difference'])->toBe(0);
    });

    test('when our product is a set sold as one item the match compares their set as one', function () {
        $this->competitorMasterAsset->update(['name' => 'Set of 4 Golden Buddha Coasters', 'price' => 20, 'units' => 1, 'master_prices' => [group()->currency->code => ['value' => 20, 'independent' => false]]]);
        $this->competitor->products()->create(['code' => 'GBC-4', 'name' => 'Set of 4 Golden Buddha Coasters 10cm', 'price' => 20, 'fetched_at' => now()]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['openrouter.ai/api/alpha/*' => \Illuminate\Support\Facades\Http::response(['answers' => ['answer' => ['choice' => 'a_same', 'probabilities' => ['a_same' => 0.9, 'none' => 0.1]]]])]);

        expect(\App\Actions\Masters\Competitor\MatchCompetitorProducts::make()->queue($this->competitor, sync: true))->toBe(1);

        $match = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->with('competitorProduct')->sole();
        expect((float) $match->competitorProduct->units)->toBe(4.0)
            ->and((float) $match->competitor_units)->toBe(1.0)
            ->and(\App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], group()->currency)->get($this->competitorMasterAsset->id)[0]['difference_pct'])->toBe(0);
    });

    test('packs counted differently on each side are compared pack against pack, in the list and in the price tips alike', function () {
        $currency = group()->currency;
        $product  = $this->competitor->products()->create(['code' => 'BOX-12', 'name' => 'Golden Buddha Incense 15 grams', 'price' => 7.8, 'fetched_at' => now()]);
        $match    = \App\Models\Masters\MasterAssetCompetitorProduct::create([
            'master_shop_id'        => $this->competitorMasterAsset->master_shop_id,
            'master_asset_id'       => $this->competitorMasterAsset->id,
            'competitor_product_id' => $product->id,
            'is_same_item'          => true,
            'status'                => \App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED,
        ]);
        $compare = function (float $ourUnits, ?float $theirUnits, float $theirPrice) use ($currency, $product, $match) {
            $this->competitorMasterAsset->update(['units' => $ourUnits, 'master_prices' => [$currency->code => ['value' => 7.35, 'independent' => false]]]);
            $product->update(['price' => $theirPrice]);
            $match->update(['competitor_units' => $theirUnits]);

            $row = null;
            get(route('grp.masters.competitors.prices.confirmed'))->assertOk()->assertInertia(function (AssertableInertia $page) use (&$row) {
                $page->where('data.data', function ($rows) use (&$row) {
                    $row = collect($rows->toArray())->firstWhere('code', $this->competitorMasterAsset->code);

                    return true;
                })->etc();
            });

            return [
                \App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], $currency)->get($this->competitorMasterAsset->id)[0]['difference_pct'],
                $row['difference'],
                $row['compared_as_units'],
            ];
        };

        expect($compare(1, 12, 7.8))->toEqual([6, 6, 1])
            ->and($compare(12, null, 7.8))->toEqual([6, 6, 12])
            ->and($compare(12, 12, 7.8))->toEqual([6, 6, null])
            ->and($compare(12, null, 0.7))->toEqual([14, 14, null])
            ->and($compare(1, 12, 0.7))->toEqual([-99, -99, null]);

        $match->update(['units_verified' => true]);
        expect($compare(1, 12, 7.8))->toEqual([-91, -91, null]);

        $listed = fn (string $bucket) => get(route("grp.masters.competitors.prices.$bucket"))->assertOk()->viewData('page')['props']['data']['data'];
        $match->update(['status' => \App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::REJECTED, 'is_same_item' => false, 'checked_at' => now(), 'check_note' => 'Another brand.']);
        expect(collect($listed('rejected_by_ai'))->firstWhere('id', $match->id)['check_note'])->toBe('Another brand.')
            ->and(collect($listed('rejected'))->firstWhere('id', $match->id))->toBeNull();

        \Pest\Laravel\patch(route('grp.models.master_asset_competitor_product.review', $match->id), ['status' => 'confirmed'])->assertRedirect();
        expect($match->refresh()->is_same_item)->toBeTrue()
            ->and(collect($listed('rejected_by_ai'))->firstWhere('id', $match->id))->toBeNull()
            ->and(collect($listed('confirmed'))->firstWhere('id', $match->id))->not->toBeNull();
    });

    test('a different volume or weight in the name is never the same item', function () {
        $differs = fn (string $ours, string $theirs) => \App\Actions\Masters\Competitor\MatchCompetitorProducts::sizeDiffers($ours, $theirs);
        expect($differs('10ml Rose Absolute Essential Oil White Label', 'Rose Absolute Essential Oil 5ml'))->toBeTrue()
            ->and($differs('10ml Basil Essential Oil', 'Basil Essential Oil 1L'))->toBeTrue()
            ->and($differs('Shea Butter 500g', 'Shea Butter 1kg'))->toBeTrue()
            ->and($differs('Lemon Oil 1L', 'Lemon Oil 1000 ml'))->toBeFalse()
            ->and($differs('Satya Incense 15gm - Rosemary', 'Rosemary Incense 15g x 12'))->toBeFalse()
            ->and($differs('10ml Rose Oil', 'Rose Oil Gift Set 6 x 10ml'))->toBeFalse()
            ->and($differs('10ml Citronella Essential Oil', 'Citronella Essential Oil 10g'))->toBeFalse()
            ->and($differs('Rose Absolute Essential Oil', 'Rose Absolute Essential Oil 5ml'))->toBeFalse()
            ->and($differs('10ml Rose Oil', 'Set of 2 L shaped Rose Oil Racks'))->toBeFalse();

        $this->competitorMasterAsset->update(['name' => '10ml Rose Absolute Essential Oil White Label']);
        foreach (['R-5' => 'Rose Absolute Essential Oil 5ml', 'R-100' => 'Rose Absolute Essential Oil 100ml', 'R-10' => 'Rose Absolute Essential Oil 10ml'] as $code => $name) {
            $this->competitor->products()->create(['code' => $code, 'name' => $name, 'price' => 5, 'fetched_at' => now()]);
        }
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['openrouter.ai/api/alpha/*' => \Illuminate\Support\Facades\Http::response(['answers' => ['answer' => ['choice' => 'a_same', 'probabilities' => ['a_same' => 0.9, 'none' => 0.1]]]])]);

        expect(\App\Actions\Masters\Competitor\MatchCompetitorProducts::make()->queue($this->competitor, sync: true))->toBe(1);

        $matches = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->with('competitorProduct')->get()->keyBy('competitorProduct.code');
        \Illuminate\Support\Facades\Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), 'decisions') && collect($request['state']['competitor'])->pluck('name')->all() === ['Rose Absolute Essential Oil 10ml']);
        expect($matches['R-10']->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED)
            ->and($matches['R-5']->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::REJECTED)
            ->and($matches['R-5']->is_same_item)->toBeFalse()
            ->and($matches['R-5']->confidence)->toBeNull()
            ->and($matches['R-100']->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::REJECTED)
            ->and(\App\Actions\Masters\Competitor\MatchCompetitorProducts::make()->queue($this->competitor, sync: true))->toBe(0);
    });

    test('offers are read as a was price and counted into the daily stats, from a Shopify and a WooCommerce catalogue', function () {
        \Illuminate\Support\Sleep::fake();
        $oil = ['id' => 1, 'title' => 'Mandarin Oil', 'handle' => 'mandarin', 'body_html' => '', 'images' => [], 'variants' => [
            ['id' => 11, 'title' => '10ml', 'price' => '2.00', 'compare_at_price' => '4.00', 'grams' => 0],
            ['id' => 12, 'title' => '100ml', 'price' => '12.50', 'compare_at_price' => '12.50', 'grams' => 0],
            ['id' => 13, 'title' => '1L', 'price' => '80.00', 'compare_at_price' => null, 'grams' => 0],
            ['id' => 14, 'title' => '5L', 'price' => '300.00', 'compare_at_price' => '400.00', 'grams' => 0],
        ]];
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['sale.example.com/*' => function (\Illuminate\Http\Client\Request $request) use ($oil) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return \Illuminate\Support\Facades\Http::response(($query['limit'] ?? null) === '1' || ($query['page'] ?? '1') === '1' ? ['products' => [$oil]] : ['products' => []]);
        }]);
        $shop = \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name' => 'Sale rival', 'website' => 'https://sale.example.com', 'sells_to' => 'consumer', 'currency_id' => group()->currency_id,
        ]);
        $this->artisan('masters:competitor-feeds', ['--competitor' => $shop->id, '--no-match' => true])->assertSuccessful();

        $rows = $shop->products()->get()->keyBy('code');
        $stat = $shop->dailyStats()->firstOrFail();
        expect($rows->map(fn ($row) => $row->was_price === null ? null : (float) $row->was_price)->all())->toBe(['11' => 4.0, '12' => null, '13' => null, '14' => 400.0])
            ->and($stat->date->toDateString())->toBe(now()->toDateString())
            ->and($stat->number_products)->toBe(4)
            ->and($stat->number_on_sale)->toBe(2)
            ->and((float) $stat->average_discount)->toBe(37.5)
            ->and(\App\Actions\Masters\Competitor\ImportCompetitorFeed::saleNumbers($shop)['number_on_sale'])->toBe(2);

        $this->artisan('masters:competitor-feeds', ['--competitor' => $shop->id, '--no-match' => true])->assertSuccessful();
        expect($shop->dailyStats()->count())->toBe(1);

        $product = fn (int $id, string $price, ?string $regular, bool $onSale) => [
            'id' => $id, 'type' => 'simple', 'name' => "Candle $id", 'permalink' => "https://woosale.example.com/product/$id/", 'images' => [], 'on_sale' => $onSale,
            'prices' => ['price' => $price, 'regular_price' => $regular ?? $price, 'sale_price' => $price, 'currency_minor_unit' => 2],
        ];
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['woosale.example.com/*' => function (\Illuminate\Http\Client\Request $request) use ($product) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return match (true) {
                str_contains($request->url(), 'products.json') => \Illuminate\Support\Facades\Http::response('Not found', 404),
                ($query['type'] ?? null) === 'variation'        => \Illuminate\Support\Facades\Http::response([], 200, ['X-WP-TotalPages' => 1]),
                default                                         => \Illuminate\Support\Facades\Http::response([$product(201, '500', '1000', true), $product(202, '500', '1000', false)], 200, ['X-WP-TotalPages' => 1]),
            };
        }]);
        $woo = \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name' => 'Woo sale rival', 'website' => 'https://woosale.example.com', 'sells_to' => 'consumer', 'currency_id' => group()->currency_id,
        ]);
        $this->artisan('masters:competitor-feeds', ['--competitor' => $woo->id, '--no-match' => true])->assertSuccessful();

        $rows = $woo->products()->get()->keyBy('code');
        expect((float) $rows['201']->was_price)->toBe(10.0)
            ->and($rows['202']->was_price)->toBeNull()
            ->and($woo->dailyStats()->firstOrFail()->number_on_sale)->toBe(1);

        $this->competitor->products()->create(['code' => 'CSV-1', 'name' => 'Csv row', 'price' => 5, 'fetched_at' => now()]);
        expect(\App\Actions\Masters\Competitor\ImportCompetitorFeed::parse("code,name,price\nA-1,Bowl,9.5")[0]['was_price'])->toBeNull();

        $page = get(route('grp.masters.competitors.show', ['competitor' => $shop->slug, 'tab' => 'products', 'products_sort' => '-discount']))->assertOk();
        $products = collect($page->viewData('page')['props']['products']['data']);
        expect($products->pluck('discount')->all())->toBe([50, 25, null, null])
            ->and($products->first()['was_price'])->toEqual(4);

        $onSale = get(route('grp.masters.competitors.show', ['competitor' => $shop->slug, 'tab' => 'products', 'products_elements' => ['on_sale' => 'yes']]))->assertOk();
        expect(collect($onSale->viewData('page')['props']['products']['data'])->pluck('code')->sort()->values()->all())->toBe(['11', '14']);
    });

    $fakeIntel = function (array $homepage, array $facts, array $pages = [], ?array $briefing = [['label' => 'Price vs us', 'text' => 'They are dearer than us.'], ['label' => 'Offers', 'text' => 'They lean on coupons.']]) {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($image);
        $screenshot = base64_encode(ob_get_clean());

        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode([
            'homepage'   => $homepage + ['url' => 'https://rival.example.com', 'final_url' => 'https://rival.example.com/', 'status' => 200, 'blocked' => false, 'title' => 'Rival', 'description' => 'Oils', 'platform' => 'shopify', 'logo' => 'https://rival.example.com/logo.png', 'json_ld' => [], 'phones' => [], 'emails' => [], 'socials' => [], 'banners' => [], 'coupons' => [], 'text' => 'Welcome to Rival'],
            'screenshot' => $screenshot,
            'pages'      => $pages ?: [['url' => 'https://rival.example.com/policies/shipping-policy', 'final_url' => 'https://rival.example.com/policies/shipping-policy', 'status' => 200, 'blocked' => false, 'title' => 'Shipping', 'text' => 'Free shipping over £50. Delivery 2-3 days.']],
            'error'      => null,
        ]))]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'openrouter.ai/*' => fn (\Illuminate\Http\Client\Request $request) => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => json_encode(
                $request['model'] === config('services.competitor_intel.briefing_model') ? ['points' => $briefing, 'positioning' => 'Premium oils'] : $facts
            )]]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'cost' => 0.001]]),
        ]);
    };

    test('the dossier reads the homepage and policy pages, keeps every refresh and lists what changed', function () use ($fakeIntel) {
        $facts = [
            'shipping'      => ['costs' => '£3.99 under £50', 'zones' => 'UK and EU', 'free_shipping_threshold' => 'Orders over £50', 'delivery_times' => '2-3 working days', 'source' => 'https://rival.example.com/policies/shipping-policy'],
            'minimum_order' => ['value' => 'not found', 'source' => 'not found'],
            'returns'       => ['window' => '30 days', 'source' => 'https://rival.example.com/policies/shipping-policy'],
            'payments'      => ['methods' => ['Visa', 'PayPal'], 'source' => 'https://rival.example.com/policies/shipping-policy'],
            'offers'        => [['text' => '10% off your first order', 'kind' => 'newsletter', 'source' => 'https://rival.example.com/']],
            'identity'      => ['legal_name' => 'Rival Ltd', 'address' => '1 Example Street, London', 'country' => 'United Kingdom', 'source' => 'https://rival.example.com/'],
        ];
        $facts['returns']['source'] = 'https://elsewhere.example.com/made-up';
        $homepage = [
            'json_ld' => [['@type' => 'Organization', 'name' => 'Rival', 'telephone' => '+44 20 7946 0000', 'address' => ['@type' => 'PostalAddress', 'streetAddress' => '1 Example Street', 'addressLocality' => 'London', 'postalCode' => 'N1 1AA', 'addressCountry' => 'GB']]],
            'emails'  => ['hello@rival.example.com'],
            'socials' => ['instagram' => 'https://www.instagram.com/rival', 'facebook' => 'javascript:alert(1)//facebook.com'],
            'banners' => ['Free shipping over £50'],
            'coupons' => ['WELCOME10'],
            'lang'    => 'en-GB',
        ];
        $fakeIntel($homepage, $facts);

        expect(\App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor))->not->toBeNull();
        $this->competitor->refresh();
        $intel = $this->competitor->intel;
        expect($this->competitor->intel_fetched_at)->not->toBeNull()
            ->and($this->competitor->intel_error)->toBeNull()
            ->and($this->competitor->image_id)->not->toBeNull()
            ->and($intel['homepage']['platform'])->toBe('shopify')
            ->and($this->competitor->language->code)->toBe('en')
            ->and($intel['identity']['name'])->toBe('Rival')
            ->and($intel['identity']['legal_name'])->toBe('Rival Ltd')
            ->and($intel['identity']['phones'])->toBe(['+44 20 7946 0000'])
            ->and($intel['identity']['emails'])->toBe(['hello@rival.example.com'])
            ->and($intel['identity']['address'])->toBe('1 Example Street, London, N1 1AA')
            ->and($intel['identity']['country'])->toBe('GB')
            ->and($intel['identity']['socials'])->toBe(['instagram' => 'https://www.instagram.com/rival'])
            ->and($intel['shipping']['free_shipping_threshold'])->toBe('Orders over £50')
            ->and($intel['shipping']['source'])->toBe('https://rival.example.com/policies/shipping-policy')
            ->and($intel['minimum_order'])->toBe(['value' => null, 'source' => null])
            ->and($intel['returns'])->toEqual(['window' => '30 days', 'source' => null])
            ->and($intel['payments']['methods'])->toBe(['Visa', 'PayPal'])
            ->and($intel['offers'][0]['kind'])->toBe('newsletter')
            ->and($intel['offers'][0]['source'])->toBe('https://rival.example.com/')
            ->and($intel['identity']['source'])->toBe('https://rival.example.com/')
            ->and($intel['briefing'])->toEqual([['label' => 'Price vs us', 'text' => 'They are dearer than us.'], ['label' => 'Offers', 'text' => 'They lean on coupons.']])
            ->and($intel['positioning'])->toBe('Premium oils')
            ->and($intel['pages'][0]['url'])->toBe('https://rival.example.com/policies/shipping-policy')
            ->and($intel['numbers']['number_products'])->toBe(0)
            ->and($this->competitor->intelSnapshots()->count())->toBe(1)
            ->and($this->competitor->intelSnapshots()->first()->changes)->toBe([]);

        \Illuminate\Support\Facades\Http::assertSentCount(2);
        \Illuminate\Support\Facades\Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => $request['model'] === config('services.competitor_intel.extraction_model') && str_contains($request['messages'][1]['content'], 'Free shipping over £50'));
        \Illuminate\Support\Facades\Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => $request['model'] === config('services.competitor_intel.briefing_model') && str_contains($request['messages'][1]['content'], 'Rival Ltd'));

        $facts['shipping']['free_shipping_threshold'] = 'Orders over £75';
        $facts['offers'][]                            = ['text' => 'Code SPRING20 for 20% off', 'kind' => 'coupon', 'source' => 'https://rival.example.com/'];
        $fakeIntel($homepage, $facts);
        \App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor);

        $second = $this->competitor->intelSnapshots()->latest('id')->first();
        expect($this->competitor->intelSnapshots()->count())->toBe(2)
            ->and(collect($second->changes)->pluck('key')->all())->toBe(['free_shipping_threshold', 'offer_added'])
            ->and($second->changes[0]['from'])->toBe('Orders over £50')
            ->and($second->changes[0]['to'])->toBe('Orders over £75')
            ->and($second->changes[1]['to'])->toBe('Code SPRING20 for 20% off');

        $facts['shipping']['free_shipping_threshold'] = 'Free over £75 (UK only)';
        $facts['payments']['methods']                 = ['Visa and Mastercard', 'PayPal'];
        $facts['offers'][1]['kind']                   = 'banner';
        $fakeIntel($homepage, $facts);
        \App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor);
        expect($this->competitor->intelSnapshots()->count())->toBe(3)
            ->and($this->competitor->intelSnapshots()->latest('id')->first()->changes)->toBe([]);

        $fakeIntel($homepage, $facts);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['openrouter.ai/*' => \Illuminate\Support\Facades\Http::response('upstream error', 500)]);
        expect(\App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor))->toBeNull()
            ->and($this->competitor->refresh()->intel_error)->toBe('The AI did not answer')
            ->and($this->competitor->intel['shipping']['free_shipping_threshold'])->toBe('Free over £75 (UK only)')
            ->and($this->competitor->intelSnapshots()->count())->toBe(3);

        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode(['homepage' => ['status' => 200, 'blocked' => true, 'text' => 'Please verify you are human'], 'screenshot' => null, 'pages' => [], 'error' => null]))]);
        expect(\App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor))->toBeNull()
            ->and($this->competitor->refresh()->intel_error)->toBe('The website asked to prove we are not a robot')
            ->and($this->competitor->intelSnapshots()->count())->toBe(3);

        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode(['error' => 'Failed to launch the browser process']), exitCode: 1)]);
        expect(\App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor))->toBeNull()
            ->and($this->competitor->refresh()->intel_error)->toBe('Failed to launch the browser process');

        $fakeIntel($homepage, ['shipping' => 'not found', 'minimum_order' => 'Not found.', 'identity' => 'not found', 'returns' => ['window' => 'Not found.'], 'payments' => 'not found', 'offers' => 'not found'], [], null);
        $intel = \App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor);
        expect($intel['shipping']['free_shipping_threshold'])->toBeNull()
            ->and($intel['returns']['window'])->toBeNull()
            ->and($intel['offers'])->toBe([])
            ->and($intel['briefing'])->toEqual([['label' => 'Price vs us', 'text' => 'They are dearer than us.'], ['label' => 'Offers', 'text' => 'They lean on coupons.']])
            ->and($this->competitor->intelSnapshots()->latest('id')->first()->changes)->toBe([]);
    });

    test('the dossier page shows the intel, the changes and the numbers, and never a secret', function () use ($fakeIntel) {
        $this->competitor->update(['login_url' => 'https://rival.example.com/login', 'username' => 'buyer@example.com', 'password' => 'trade-secret', 'feed_url' => 'https://rival.example.com/products.json?key=secret-feed', 'cookies' => [['name' => 'session', 'value' => 'cookie-secret']]]);
        $this->competitor->products()->create(['code' => 'ON-1', 'name' => 'Bowl on offer', 'price' => 6, 'was_price' => 12, 'fetched_at' => now()]);
        $this->competitor->products()->create(['code' => 'OFF-1', 'name' => 'Bowl full price', 'price' => 6, 'fetched_at' => now()]);
        $this->competitor->dailyStats()->create(['date' => now()->subDay()->toDateString(), 'number_products' => 2, 'number_on_sale' => 0]);
        $this->competitor->dailyStats()->create(['date' => now()->toDateString(), 'number_products' => 2, 'number_on_sale' => 1, 'average_discount' => 50]);

        $facts = ['shipping' => ['free_shipping_threshold' => '£50', 'source' => 'https://rival.example.com/policies/shipping-policy'], 'offers' => []];
        $fakeIntel([], $facts);
        \App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor);
        $facts['shipping']['free_shipping_threshold'] = '£60';
        $fakeIntel([], $facts);
        \App\Actions\Masters\Competitor\FetchCompetitorIntel::run($this->competitor);

        $response = get(route('grp.masters.competitors.show', ['competitor' => $this->competitor->slug]))->assertOk();
        $props    = $response->viewData('page')['props'];
        $json     = json_encode($props);
        expect($props['tabs']['current'])->toBe('dossier')
            ->and($props['competitor']['platform'])->toBe('shopify')
            ->and($props['competitor']['screenshot']['original'])->toBeString()
            ->and($props['dossier']['intel']['briefing'])->toEqual([['label' => 'Price vs us', 'text' => 'They are dearer than us.'], ['label' => 'Offers', 'text' => 'They lean on coupons.']])
            ->and($props['dossier']['intel'])->not->toHaveKey('pages')
            ->and($props['dossier']['numbers']['number_products'])->toBe(2)
            ->and($props['dossier']['numbers']['share_on_sale'])->toBe(50)
            ->and($props['dossier']['numbers']['average_discount'])->toEqual(50)
            ->and($props['dossier']['changes']['items'])->toBe([['label' => 'Free-shipping threshold', 'from' => '£50', 'to' => '£60']])
            ->and($props['dossier']['on_sale'])->toHaveCount(2)
            ->and($props['dossier']['on_sale'][1]['share_on_sale'])->toEqual(50)
            ->and($props['dossier']['discounted']['data'][0]['code'])->toBe('ON-1')
            ->and($props['dossier']['discounted']['data'][0]['discount'])->toBe(50)
            ->and($props['dossier']['discounted']['data'])->toHaveCount(1)
            ->and($props['refresh_route']['name'])->toBe('grp.models.competitor.refresh_intel')
            ->and($json)->not->toContain('trade-secret', 'secret-feed', 'cookie-secret', 'buyer@example.com', 'feed_url', 'password');

        $policies = get(route('grp.masters.competitors.show', ['competitor' => $this->competitor->slug, 'tab' => 'policies']))->assertOk()->viewData('page')['props'];
        expect($policies['policies'][0]['url'])->toBe('https://rival.example.com/policies/shipping-policy')
            ->and($policies['policies'][0]['text'])->toContain('Free shipping over £50');

        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode(['error' => 'faked browser', 'homepage' => null]))]);
        $fresh = \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name' => 'Unread rival', 'website' => 'https://unread.example.com', 'sells_to' => 'consumer', 'currency_id' => group()->currency_id,
        ]);
        $unread = get(route('grp.masters.competitors.show', ['competitor' => $fresh->slug]))->assertOk()->viewData('page')['props'];
        expect($unread['competitor']['intel_fetched_at'])->toBeNull()
            ->and($unread['dossier']['changes'])->toBeNull()
            ->and($unread['dossier']['intel'])->toBe([]);
    });

    test('refreshing the dossier queues the read and needs masters edit', function () {
        \Illuminate\Support\Facades\Bus::fake();
        $originalRoles       = $this->user->roles->pluck('name')->toArray();
        $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

        try {
            actingAsUserWithOnlyPermissions($this->user, ['masters.view']);
            post(route('grp.models.competitor.refresh_intel', ['competitor' => $this->competitor->id]))->assertForbidden();
            \Illuminate\Support\Facades\Bus::assertNotDispatched(\App\Jobs\BoundedUniqueJobDecorator::class);

            actingAsUserWithOnlyPermissions($this->user, ['masters.view', 'masters.edit']);
            post(route('grp.models.competitor.refresh_intel', ['competitor' => $this->competitor->id]))->assertRedirect();
            \Illuminate\Support\Facades\Bus::assertDispatched(\App\Jobs\BoundedUniqueJobDecorator::class, fn (\App\Jobs\BoundedUniqueJobDecorator $job) => $job->decorates(\App\Actions\Masters\Competitor\FetchCompetitorIntel::class));
        } finally {
            setPermissionsTeamId($this->user->group_id);
            $this->user->syncPermissions($originalPermissions);
            actingAsUserWithRoles($this->user, $originalRoles);
            \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
        }
    });

    test('a marketplace checked by hand is never crawled, and each price check keeps its link and its history, INI-217', function () {
        \Illuminate\Support\Facades\Bus::fake();
        $this->competitorMasterAsset->update(['rrp' => 20, 'master_rrps' => [group()->currency->code => ['value' => 24, 'independent' => false]]]);

        post(route('grp.models.competitor.store'), [
            'master_shop_id' => $this->competitorMasterShop->id,
            'name'           => 'Marketplace',
            'website'        => 'https://marketplace.example.com',
            'sells_to'       => 'consumer',
            'currency_id'    => group()->currency_id,
            'prices_by_hand' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $marketplace = $this->competitorMasterShop->competitors()->where('name', 'Marketplace')->firstOrFail();
        expect($marketplace->prices_by_hand)->toBeTrue();
        \Illuminate\Support\Facades\Bus::assertNotDispatched(\App\Jobs\BoundedUniqueJobDecorator::class);

        $url   = 'https://marketplace.example.com/item/1.html';
        $check = fn (array $data) => post(route('grp.models.competitor.price_check.store', $marketplace->id), $data + [
            'master_asset_code' => strtolower($this->competitorMasterAsset->code),
            'url'               => $url,
            'name'              => 'Brass bowl 10 cm, pack of 2',
            'units'             => 2,
            'delivery_days'     => 12,
            'screenshot'        => \Illuminate\Http\UploadedFile::fake()->image('listing.png', 1200, 800),
        ]);

        $check(['master_asset_code' => 'NOT-OURS', 'price' => 30])->assertSessionHasErrors('master_asset_code');
        $check(['price' => 30, 'screenshot' => null])->assertSessionHasErrors('screenshot');
        $check(['price' => 30])->assertSessionHasNoErrors()->assertRedirect();
        $check(['price' => 24])->assertSessionHasNoErrors()->assertRedirect();

        $match = \App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)
            ->whereHas('competitorProduct', fn ($query) => $query->where('competitor_id', $marketplace->id))
            ->sole();
        expect($match->status)->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED)
            ->and($match->is_same_item)->toBeTrue()
            ->and($match->competitorProduct->url)->toBe($url)
            ->and((float) $match->competitorProduct->price)->toBe(24.0)
            ->and($marketplace->products()->count())->toBe(1)
            ->and($marketplace->priceChecks()->orderBy('id')->pluck('difference_pct')->all())->toBe([-38, -50])
            ->and($marketplace->priceChecks()->whereNull('image_id')->exists())->toBeFalse()
            ->and($marketplace->priceChecks()->first()->image->collection_name)->toBe('competitor')
            ->and(collect(\App\Actions\Masters\Competitor\GetConfirmedCompetitorPrices::run([$this->competitorMasterAsset->id], group()->currency)->get($this->competitorMasterAsset->id))->firstWhere('competitor', 'Marketplace')['difference_pct'])->toBe(-50);

        $props = get(route('grp.masters.competitors.show', ['competitor' => $marketplace->slug]))->assertOk()->viewData('page')['props'];
        expect(array_keys($props['tabs']['navigation']))->toBe(['price_checks', 'matches'])
            ->and($props['tabs']['current'])->toBe('price_checks')
            ->and($props['competitor']['read_method'])->toBe('hand')
            ->and($props['price_checks']['data'][0]['difference_pct'])->toBe(-50)
            ->and($props['price_checks']['data'][0]['our_unit_price'])->toEqual(24)
            ->and($props['price_checks']['data'][0]['change'])->toEqual(-3)
            ->and($props['price_checks']['data'][0]['url'])->toBe($url)
            ->and($props['price_checks']['data'][0]['screenshot']['original'])->not->toBeEmpty()
            ->and($props['price_checks']['data'][1]['change'])->toBeNull();

        expect(array_keys(get(route('grp.masters.competitors.show', ['competitor' => $this->competitor->slug]))->viewData('page')['props']['tabs']['navigation']))->toContain('price_checks', 'products');

        $this->competitor->update(['feed_url' => 'https://feeds.example.com/rival.csv']);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake(['feeds.example.com/*' => \Illuminate\Support\Facades\Http::response("sku,name,price\nMUG-1,White Mug,2.00\n")]);
        post(route('grp.models.competitor.price_check.store', $this->competitor->id), [
            'master_asset_code' => $this->competitorMasterAsset->code,
            'url'               => 'https://rival.example.com/products/brass-bowl?variant=7',
            'name'              => 'Brass bowl 10cm',
            'price'             => 9,
            'screenshot'        => \Illuminate\Http\UploadedFile::fake()->image('listing.png', 800, 600),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->travel(1)->minutes();

        expect(\App\Actions\Masters\Competitor\ImportCompetitorFeed::make()->handle($this->competitor))->toBe(1)
            ->and($this->competitor->products()->pluck('name')->sort()->values()->all())->toBe(['Brass bowl 10cm', 'White Mug'])
            ->and($this->competitor->priceChecks()->count())->toBe(1)
            ->and(\App\Models\Masters\MasterAssetCompetitorProduct::where('master_asset_id', $this->competitorMasterAsset->id)->whereHas('competitorProduct', fn ($query) => $query->where('competitor_id', $this->competitor->id))->value('status'))
            ->toBe(\App\Enums\Masters\Competitor\MasterAssetCompetitorProductStatusEnum::CONFIRMED);
    });

    test('a Shopify product sold in sizes takes the price of the size closest to ours, and the search tracking comes off its link, HELP-4686', function () {
        $link = 'https://rival.example.com/products/brass-bowl?_pos=1&_sid=2ecabfc31&_ss=r';
        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(json_encode([
            'login_error' => null,
            'cookies'     => [],
            'pages'       => [[
                'url'     => 'https://rival.example.com/search?q=Brass',
                'status'  => 200,
                'blocked' => false,
                'text'    => 'Brass bowl Choose options',
                'links'   => [['href' => $link, 'text' => 'Brass bowl']],
            ]],
        ]))]);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'openrouter.ai/*'                         => \Illuminate\Support\Facades\Http::sequence()
                ->push(['choices' => [['message' => ['content' => json_encode(['products' => [['url' => $link, 'name' => 'Brass bowl', 'price' => null, 'units' => 1, 'minimum_order' => null, 'same_item' => true]]])]]]])
                ->push(['choices' => [['message' => ['content' => json_encode(['size' => 1, 'units' => 2])]]]]),
            'rival.example.com/products/brass-bowl.js' => \Illuminate\Support\Facades\Http::response(['variants' => [
                ['id' => 501, 'title' => '5cm', 'price' => 900],
                ['id' => 502, 'title' => '10cm', 'price' => 1600],
            ]]),
        ]);

        expect(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::make()->handle($this->competitor, [$this->competitorMasterAsset->id]))->toBe(1);

        $product = \App\Models\Masters\CompetitorProduct::where('competitor_id', $this->competitor->id)->sole();
        expect($product->url)->toBe('https://rival.example.com/products/brass-bowl?variant=502')
            ->and($product->name)->toBe('Brass bowl 10cm')
            ->and((float) $product->price)->toBe(16.0)
            ->and((float) $product->units)->toBe(2.0)
            ->and(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::withoutSearchWords($link, 'Brass'))->toBe('https://rival.example.com/products/brass-bowl');
    });

    test('a competitor whose prices come in a separate price list takes them from it, and leaves out the products it does not list, HELP-4686', function () {
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'feeds.example.com/trade.txt' => \Illuminate\Support\Facades\Http::response("Item No\tItem Name\tPrice\tBarcode\n230-TL1\tHimalayan Salt Tealight Holder\t2.49\t23416048\nAB_291\tBrass Singing Bowl\t40.00\t\n"),
            'feeds.example.com/eu.csv'    => \Illuminate\Support\Facades\Http::response("\xEF\xBB\xBFItem Code,Stock Level,EU Price\n230-TL1,328,3.11\n"),
        ]);
        $europe = \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name'        => 'Rival Europe',
            'website'     => 'https://feeds.example.com',
            'sells_to'    => 'wholesale',
            'currency_id' => group()->currency_id,
            'feed_url'    => 'https://feeds.example.com/trade.txt',
        ]);
        \App\Actions\Masters\Competitor\UpdateCompetitor::make()->action($europe, ['price_feed_url' => 'https://feeds.example.com/eu.csv']);
        \App\Actions\Masters\Competitor\UpdateCompetitor::make()->action($europe, ['price_feed_url' => '']);

        $this->artisan('masters:competitor-feeds', ['--competitor' => $europe->id, '--no-match' => true])->assertSuccessful();

        $product = $europe->products()->sole();
        expect($europe->refresh()->price_feed_url)->toBe('https://feeds.example.com/eu.csv')
            ->and($product->code)->toBe('230-TL1')
            ->and((float) $product->price)->toBe(3.11)
            ->and($product->barcode)->toBe('23416048');
    });

    test('a search result whose link is the homepage or the results page is not saved, so different products never share a row, HELP-4686', function () {
        $page = [
            'url'       => 'https://rival.example.com/?s=Lime',
            'final_url' => 'https://rival.example.com/search/Lime/',
            'links'     => [
                ['href' => 'https://rival.example.com/', 'text' => 'Home'],
                ['href' => 'https://rival.example.com/search/Lime', 'text' => 'Results'],
                ['href' => 'https://rival.example.com/lime-essential-oil/', 'text' => 'Lime Essential Oil'],
            ],
        ];
        $answer = json_encode(['products' => [
            ['url' => 'https://rival.example.com/', 'name' => 'Lime Essential Oil, Distilled', 'price' => 3.5, 'units' => 1, 'same_item' => true],
            ['url' => 'https://rival.example.com/search/Lime', 'name' => 'Lime Essential Oil', 'price' => 3.5, 'units' => 1, 'same_item' => true],
            ['url' => 'https://rival.example.com/lime-essential-oil/', 'name' => 'Lime Essential Oil', 'price' => 3.5, 'units' => 1, 'same_item' => true],
        ]]);

        expect(array_column(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::candidates($answer, $page), 'url'))->toBe(['https://rival.example.com/lime-essential-oil/']);
    });

    test('a competitor is searched with our name without its size, pack, label or codes, HELP-4686', function () {
        $query = fn (string $name) => \App\Actions\Masters\Competitor\ResearchCompetitorPrices::searchQuery($name);

        expect($query('10ml Basil Essential Oil White Label'))->toBe('Basil Essential Oil')
            ->and($query('Banana Fragrance Oil 10ml - White Label'))->toBe('Banana Fragrance Oil')
            ->and($query('12x Boxed Citronella Eden Essential Oil - 10ml'))->toBe('Boxed Citronella Eden Essential Oil')
            ->and($query('Lily of the Valley   FOI-126550'))->toBe('Lily of the Valley')
            ->and($query('Citronella Essential Oil (KG)'))->toBe('Citronella Essential Oil')
            ->and($query('1kg'))->toBe('1kg')
            ->and(\App\Actions\Masters\Competitor\ResearchCompetitorPrices::withoutSearchWords('https://rival.example.com/p/oil?q=Basil+Essential+Oil', '10ml Basil Essential Oil White Label'))->toBe('https://rival.example.com/p/oil');
    });

    test('a master shop left out of price tips has every product read once a week, a seventh each day, HELP-4686', function () {
        \Illuminate\Support\Facades\Queue::fake();
        $this->travelTo(now()->startOfWeek(\Carbon\CarbonInterface::SUNDAY)->addDays($this->competitorMasterAsset->id % 7));
        \App\Models\Masters\MasterShop::where('slug', 'aroma')->update(['slug' => 'aroma-'.uniqid()]);
        $this->competitorMasterShop->updateQuietly(['slug' => 'aroma']);

        $this->artisan('masters:competitor-prices', ['--competitor' => $this->competitor->id])->assertSuccessful();

        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::assertPushed(fn ($action, array $parameters) => $parameters[1] === [$this->competitorMasterAsset->id]);

        \Illuminate\Support\Facades\Queue::fake();
        $this->travel(1)->days();
        $this->artisan('masters:competitor-prices', ['--competitor' => $this->competitor->id])->assertSuccessful();
        \App\Actions\Masters\Competitor\ResearchCompetitorPrices::assertNotPushed();
    });

    test('our other sizes of a matched product get the competitor same size of that product, HELP-4691', function () {
        $leader = $this->competitorMasterAsset;
        $leader->updateQuietly(['name' => 'Amber Fragrance Oil - 1 Litre', 'code' => 'FOKG-'.uniqid()]);
        $sizes = collect(['50ml', '100ml', '0.5kg', '250ml', '2.5L'])->mapWithKeys(fn (string $size) => [$size => StoreMasterAsset::make()->action($leader->masterFamily, [
            'code'    => $leader->code.'-'.$size,
            'name'    => 'Amber Fragrance Oil',
            'is_main' => false,
            'type'    => MasterAssetTypeEnum::PRODUCT,
            'price'   => 5,
            'stocks'  => [],
        ])]);
        $masterVariant = \App\Models\Masters\MasterVariant::create([
            'group_id'         => $leader->group_id,
            'master_shop_id'   => $leader->master_shop_id,
            'master_family_id' => $leader->master_family_id,
            'code'             => $leader->code,
            'leader_id'        => $leader->id,
            'data'             => ['products' => []],
        ]);
        \App\Models\Masters\MasterAsset::whereIn('id', [$leader->id, ...$sizes->pluck('id')])->update(['master_variant_id' => $masterVariant->id]);

        $page  = 'https://rival.example.com/products/amber-fragrance-oil';
        $their = collect(['1kg' => 52.49, '50g' => 6.86, '100g' => 10.11, '500g' => 49.99, '10g Tester' => 1.92])->mapWithKeys(fn (float $price, string $size) => [$size => $this->competitor->products()->create([
            'code' => uniqid(), 'name' => "Amber Fragrance Oil $size", 'url' => "$page?variant=".uniqid(), 'price' => $price, 'units' => 1, 'fetched_at' => now(),
        ])]);
        $this->competitor->products()->create(['code' => uniqid(), 'name' => 'Fresh Amber Fragrance Oil 50g', 'url' => 'https://rival.example.com/products/fresh-amber?variant=1', 'price' => 1, 'units' => 1, 'fetched_at' => now()]);
        $this->competitor->products()->create(['code' => uniqid(), 'name' => 'Amber Fragrance Oil Size: 500g', 'url' => 'https://rival.example.com/?post_type=product&p=2&attribute_pa_size=500-g', 'price' => 1, 'units' => 1, 'fetched_at' => now()]);

        expect(\App\Actions\Masters\Competitor\MatchCompetitorProducts::pageWithoutSize('https://rival.example.com/?post_type=product&p=1&attribute_pa_size=50-g'))
            ->toBe('https://rival.example.com?p=1&post_type=product')
            ->and(\App\Actions\Masters\Competitor\MatchCompetitorProducts::pageWithoutSize("$page?variant=9"))->toBe($page);

        $similarLeader = StoreMasterAsset::make()->action($leader->masterFamily, ['code' => 'FOKS-'.uniqid(), 'name' => 'Jungle Fragrance Oil - 1 Litre', 'is_main' => true, 'type' => MasterAssetTypeEnum::PRODUCT, 'price' => 40, 'stocks' => []]);
        $similarSize   = StoreMasterAsset::make()->action($leader->masterFamily, ['code' => $similarLeader->code.'-50ml', 'name' => 'Jungle Fragrance Oil', 'is_main' => false, 'type' => MasterAssetTypeEnum::PRODUCT, 'price' => 4, 'stocks' => []]);
        $similarVariant = \App\Models\Masters\MasterVariant::create(['group_id' => $leader->group_id, 'master_shop_id' => $leader->master_shop_id, 'master_family_id' => $leader->master_family_id, 'code' => $similarLeader->code, 'leader_id' => $similarLeader->id, 'data' => ['products' => []]]);
        \App\Models\Masters\MasterAsset::whereIn('id', [$similarLeader->id, $similarSize->id])->update(['master_variant_id' => $similarVariant->id]);
        MasterAssetCompetitorProduct::create([
            'master_shop_id' => $leader->master_shop_id, 'master_asset_id' => $similarLeader->id, 'competitor_product_id' => $their['1kg']->id,
            'is_same_item'   => false, 'confidence' => 0.5, 'status' => MasterAssetCompetitorProductStatusEnum::SUGGESTED,
        ]);

        MasterAssetCompetitorProduct::create([
            'master_shop_id' => $leader->master_shop_id, 'master_asset_id' => $leader->id, 'competitor_product_id' => $their['1kg']->id,
            'is_same_item'   => true, 'confidence' => 0.95, 'status' => MasterAssetCompetitorProductStatusEnum::CONFIRMED,
        ]);
        MasterAssetCompetitorProduct::create([
            'master_shop_id' => $leader->master_shop_id, 'master_asset_id' => $sizes['100ml']->id, 'competitor_product_id' => $their['100g']->id,
            'is_same_item'   => false, 'status' => MasterAssetCompetitorProductStatusEnum::REJECTED,
        ]);

        expect(\App\Actions\Masters\Competitor\MatchCompetitorProducts::matchOtherSizes($this->competitor))->toBe(3)
            ->and(\App\Actions\Masters\Competitor\MatchCompetitorProducts::matchOtherSizes($this->competitor))->toBe(0);

        $matched = fn (\App\Models\Masters\MasterAsset $ours) => MasterAssetCompetitorProduct::where('master_asset_id', $ours->id)->get();
        expect($matched($sizes['50ml']))->toHaveCount(1)
            ->and($matched($sizes['50ml'])->first()->competitor_product_id)->toBe($their['50g']->id)
            ->and($matched($sizes['50ml'])->first()->status)->toBe(MasterAssetCompetitorProductStatusEnum::CONFIRMED)
            ->and($matched($sizes['0.5kg'])->first()->competitor_product_id)->toBe($their['500g']->id)
            ->and($matched($sizes['100ml'])->first()->status)->toBe(MasterAssetCompetitorProductStatusEnum::REJECTED)
            ->and($matched($sizes['50ml'])->first()->competitor_units)->toEqual(1)
            ->and($matched($sizes['250ml'])->first()->competitor_product_id)->toBe($their['500g']->id)
            ->and($matched($sizes['250ml'])->first()->competitor_units)->toEqual(2)
            ->and($matched($sizes['250ml'])->first()->units_verified)->toBeTrue()
            ->and($matched($sizes['2.5L']))->toBeEmpty()
            ->and($matched($similarSize))->toBeEmpty();
    });

    test('the pricing list carries what others sell the same item for, per unit in group currency', function () {
        $competitorProductId = DB::table('competitor_products')->insertGetId([
            'competitor_id' => $this->competitor->id, 'code' => 'RIV-'.uniqid(), 'url' => 'https://rival.example.com/bowl',
            'name' => 'Brass singing bowl 10cm', 'price' => 8, 'units' => 1, 'fetched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('master_asset_competitor_products')->insert([
            'master_shop_id' => $this->competitorMasterShop->id, 'master_asset_id' => $this->competitorMasterAsset->id,
            'competitor_product_id' => $competitorProductId, 'is_same_item' => true, 'status' => 'confirmed',
            'units_verified' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $sql    = (fn () => $this->competitorPricesSql())->call(new \App\Actions\Masters\MasterAsset\UI\IndexMasterProductsPricing());
        $prices = json_decode(DB::table('master_assets')->where('id', $this->competitorMasterAsset->id)->selectSub($sql, 'prices')->value('prices'), true);

        expect($prices)->toHaveCount(1)
            ->and($prices[0])->toMatchArray(['competitor' => 'Rival', 'retail' => false, 'price' => 8, 'difference' => -20, 'url' => 'https://rival.example.com/bowl']);
    });

    test('search competitors on one master product queues the automatic competitors once an hour, not the ones checked by hand', function () {
        \App\Actions\Masters\Competitor\StoreCompetitor::make()->action($this->competitorMasterShop, [
            'name'           => 'Marketplace',
            'website'        => 'https://market.example.com',
            'sells_to'       => 'consumer',
            'currency_id'    => group()->currency_id,
            'prices_by_hand' => true,
        ]);
        \Illuminate\Support\Facades\Cache::forget('competitor-search:'.$this->competitorMasterAsset->id);
        Queue::fake();

        $first  = \App\Actions\Masters\Competitor\SearchCompetitorsForMasterAsset::run($this->competitorMasterAsset);
        $second = \App\Actions\Masters\Competitor\SearchCompetitorsForMasterAsset::run($this->competitorMasterAsset);

        expect($first)->toBe(['competitors' => 1, 'already_searching' => false])
            ->and($second)->toBe(['competitors' => 1, 'already_searching' => true]);
        Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->displayName() === \App\Actions\Masters\Competitor\ResearchCompetitorPrices::class);
        Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, 1);

        $actions = \App\Actions\Masters\MasterAsset\UI\GetMasterProductShowcase::make()->getCompetitorActions($this->competitorMasterAsset);
        expect($actions['automatic_competitors'])->toBe(1)
            ->and(collect($actions['competitors'])->pluck('name')->all())->toBe(['Marketplace', 'Rival']);
    });
});

test('the seo title, meta description and url typed on a family edit page reach its webpage', function () {
    createProduct($this->shop);
    createWebsite($this->shop);
    $department = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();
    $family     = StoreProductCategory::make()->action($department, array_merge(
        ProductCategory::factory()->definition(),
        ['type' => ProductCategoryTypeEnum::FAMILY->value]
    ));
    $webpage = StoreProductCategoryWebpage::make()->action($family);
    $url     = 'seo-family-'.strtolower(substr(uniqid(), -6));

    Pest\Laravel\patch(route('grp.models.product_category.update', $family->id), [
        'webpage_title'       => 'Velas de cera de soja',
        'webpage_description' => 'Velas aromáticas al por mayor',
        'webpage_url'         => $url,
    ])->assertRedirect();

    $webpage->refresh();
    expect($webpage->title)->toBe('Velas de cera de soja')
        ->and($webpage->description)->toBe('Velas aromáticas al por mayor')
        ->and($webpage->url)->toBe($url);

    Pest\Laravel\patch(route('grp.models.product_category.update', $family->id), ['webpage_description' => ''])
        ->assertRedirect();

    expect($webpage->refresh()->description)->toBe('');
});

test('masters write routes need the masters edit permission, INI-073', function () {
    $unguarded = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'grp.models.') && is_string($route->getAction('uses')))
        ->map(fn ($route) => \Illuminate\Support\Str::before($route->getAction('uses'), '@'))
        ->filter(fn (string $action) => str_starts_with($action, 'App\\Actions\\Masters\\') && !method_exists($action, 'authorize'))
        ->unique()->values()->all();
    expect($unguarded)->toBe([]);

    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'INI73-'.uniqid(),
        'name' => 'Guarded department',
    ]);
    $masterCollection = StoreMasterCollection::make()->action($masterShop, [
        'code' => 'INI73C-'.uniqid(),
        'name' => 'Guarded collection',
    ]);
    $departmentData = fn () => ['code' => 'INI73D-'.uniqid(), 'name' => 'Department by route'];

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ['masters.view']);
        Pest\Laravel\post(route('grp.models.master_shops.master_department.store', $masterShop->id), $departmentData())->assertForbidden();
        Pest\Laravel\post(route('grp.models.master_sub_department.store', $masterDepartment->id), $departmentData())->assertForbidden();
        Pest\Laravel\patch(route('grp.models.master_product_category.reorder_index', $masterDepartment->id), [])->assertForbidden();
        Pest\Laravel\delete(route('grp.models.master_collection.delete', $masterCollection->id))->assertForbidden();
        expect(MasterCollection::find($masterCollection->id))->not->toBeNull();

        $uploads = fn () => [
            Pest\Laravel\post(route('grp.models.master_product_category.upload_images', $masterDepartment->id), [])->status(),
            Pest\Laravel\post(route('grp.models.master_collection.upload_images', $masterCollection->id), [])->status(),
        ];
        expect($uploads())->each->toBe(403);

        actingAsUserWithOnlyPermissions($this->user, ['masters.view', 'group-webmaster.media-edit']);
        expect($uploads())->each->not->toBe(403);
        Pest\Laravel\post(route('grp.models.master_shops.master_department.store', $masterShop->id), $departmentData())->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ['masters.edit']);
        expect($uploads())->each->not->toBe(403);
        $data = $departmentData();
        Pest\Laravel\post(route('grp.models.master_shops.master_department.store', $masterShop->id), $data)->assertSessionHasNoErrors();
        expect($masterShop->masterProductCategories()->where('code', $data['code'])->exists())->toBeTrue();
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

function createMasterFamilyInFreshMasterShop(string $prefix): MasterProductCategory
{
    return StoreMasterFamily::make()->action(
        StoreMasterDepartment::make()->action(createFreshMasterShop(), ['code' => $prefix.'-DEP-'.uniqid(), 'name' => $prefix.' department']),
        ['code' => $prefix.'-FAM-'.uniqid(), 'name' => $prefix.' family']
    );
}

/**
 * @return array{0: \App\Models\Masters\MasterVariant, 1: MasterAsset, 2: MasterAsset}
 */
function createMasterVariantOfTwo(MasterProductCategory $masterFamily, string $prefix): array
{
    $tradeUnit = StoreTradeUnit::make()->action(group(), array_merge(TradeUnit::factory()->definition(), ['code' => $prefix.uniqid()]));

    $make = fn (string $suffix, int $quantity) => StoreMasterAsset::make()->action($masterFamily, [
        'code'        => $prefix.'-'.$suffix.'-'.substr(uniqid(), -6),
        'name'        => $prefix.' '.$suffix,
        'type'        => MasterAssetTypeEnum::PRODUCT,
        'unit'        => 'piece',
        'price'       => 10,
        'rrp'         => 20,
        'trade_units' => [['id' => $tradeUnit->id, 'quantity' => $quantity]],
    ]);
    $leader = $make('BIG', 6);
    $minion = $make('SMALL', 1);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id'          => $masterFamily->group_id,
        'master_shop_id'    => $masterFamily->master_shop_id,
        'master_family_id'  => $masterFamily->id,
        'code'              => $leader->code,
        'leader_id'         => $leader->id,
        'number_minions'    => 1,
        'number_dimensions' => 1,
        'number_used_slots' => 2,
        'data'              => [
            'groupBy'  => 'Size',
            'variants' => [['label' => 'Size', 'options' => ['Big', 'Small']]],
            'products' => [
                $leader->id => ['Size' => 'Big', 'is_leader' => true, 'product' => ['id' => $leader->id, 'code' => $leader->code, 'slug' => $leader->slug]],
                $minion->id => ['Size' => 'Small', 'is_leader' => false, 'product' => ['id' => $minion->id, 'code' => $minion->code, 'slug' => $minion->slug]],
            ],
        ],
    ]);
    $leader->updateQuietly(['master_variant_id' => $masterVariant->id, 'is_main' => true, 'is_variant_leader' => true, 'is_minion_variant' => false]);
    $minion->updateQuietly(['master_variant_id' => $masterVariant->id, 'is_main' => false, 'is_variant_leader' => false, 'is_minion_variant' => true]);

    return [$masterVariant, $leader->refresh(), $minion->refresh()];
}

test('a master product is copied to a family of another master shop as a master only', function () {
    $sourceFamily = createMasterFamilyInFreshMasterShop('CPS');
    $targetFamily = createMasterFamilyInFreshMasterShop('CPT');

    $tradeUnit = StoreTradeUnit::make()->action(group(), array_merge(TradeUnit::factory()->definition(), ['code' => 'CPTU'.uniqid()]));
    $source    = StoreMasterAsset::make()->action($sourceFamily, [
        'code'        => 'CP-'.substr(uniqid(), -8),
        'name'        => 'Copied bottle',
        'type'        => MasterAssetTypeEnum::PRODUCT,
        'price'       => 10,
        'rrp'         => 20,
        'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 12]],
    ]);
    $source->updateQuietly([
        'description'      => 'A bottle worth copying',
        'name_i8n'         => ['es' => 'Botella copiada'],
        'master_prices'    => ['EUR' => ['value' => 11.5]],
        'tax_category'     => ['standard' => true],
        'is_golden_product' => true,
        'source_id'        => 'aurora:1:999',
    ]);
    $media = \App\Models\Helpers\Media::create([
        'group_id'              => $source->group_id,
        'ulid'                  => (string) Str::ulid(),
        'uuid'                  => (string) Str::uuid(),
        'name'                  => 'bottle',
        'file_name'             => 'bottle.jpeg',
        'mime_type'             => 'image/jpeg',
        'disk'                  => 'local',
        'collection_name'       => 'images',
        'size'                  => 4,
        'manipulations'         => [],
        'custom_properties'     => [],
        'generated_conversions' => [],
        'responsive_images'     => [],
    ]);
    $source->images()->sync([$media->id => ['group_id' => $source->group_id, 'scope' => 'photo', 'sub_scope' => 'main', 'caption' => 'The bottle', 'is_public' => true, 'position' => 1, 'data' => '{}', 'source_id' => 'aurora:1:img']]);
    $source->updateQuietly(['image_id' => $media->id, 'follow_trade_unit_media' => false]);
    $sourceAttributes = $source->refresh()->getAttributes();

    $this->shop->updateQuietly(['master_shop_id' => $targetFamily->master_shop_id]);
    createProduct($this->shop);
    $shopFamily = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $originalMasterFamilyId = $shopFamily->master_product_category_id;
    $shopFamily->updateQuietly(['master_product_category_id' => $targetFamily->id]);

    try {
        $response = post(route('grp.models.master_asset.copy_to_master_shop', $source->id), ['master_family_id' => $targetFamily->id]);

        $copy = MasterAsset::where('master_shop_id', $targetFamily->master_shop_id)->where('code', $source->code)->first();

        $response->assertRedirect(route('grp.masters.master_shops.show.master_products.show', [
            'masterShop'    => $targetFamily->masterShop->slug,
            'masterProduct' => $copy->slug,
        ]));

        expect($copy->id)->not->toBe($source->id)
            ->and($copy->slug)->not->toBe($source->slug)
            ->and($copy->master_family_id)->toBe($targetFamily->id)
            ->and($copy->master_department_id)->toBe($targetFamily->master_department_id)
            ->and($copy->name)->toBe('Copied bottle')
            ->and($copy->description)->toBe('A bottle worth copying')
            ->and($copy->getTranslation('name_i8n', 'es'))->toBe('Botella copiada')
            ->and($copy->master_prices)->toBe(['EUR' => ['value' => 11.5]])
            ->and($copy->tax_category)->toBe(['standard' => true])
            ->and($copy->is_golden_product)->toBeTrue()
            ->and((float) $copy->units)->toBe((float) $source->units)
            ->and($copy->source_id)->toBeNull()
            ->and($copy->master_variant_id)->toBeNull()
            ->and($copy->is_main)->toBeTrue()
            ->and($copy->stats)->not->toBeNull()
            ->and($copy->tradeUnits->pluck('pivot.quantity', 'id')->map(fn ($quantity) => (float) $quantity)->all())->toBe([$tradeUnit->id => 12.0])
            ->and($copy->image_id)->toBe($media->id)
            ->and($copy->images->pluck('pivot.caption', 'id')->all())->toBe([$media->id => 'The bottle'])
            ->and(DB::table('model_has_media')->where('model_type', 'MasterAsset')->where('model_id', $copy->id)->value('source_id'))->toBeNull()
            ->and($source->images()->count())->toBe(1)
            ->and(Product::where('master_product_id', $copy->id)->count())->toBe(0)
            ->and($source->refresh()->getAttributes())->toBe($sourceAttributes);
    } finally {
        $shopFamily->updateQuietly(['master_product_category_id' => $originalMasterFamilyId]);
    }
});

test('copying a master product of a variant copies the whole variant, pointing at the copies', function () {
    $sourceFamily = createMasterFamilyInFreshMasterShop('CVS');
    $targetFamily = createMasterFamilyInFreshMasterShop('CVT');
    [$sourceVariant, $leader, $minion] = createMasterVariantOfTwo($sourceFamily, 'CV');
    $sourceVariantData = $sourceVariant->refresh()->data;

    $minionCopy = \App\Actions\Masters\MasterAsset\CopyMasterAssetToMasterShop::make()->action($minion, ['master_family_id' => $targetFamily->id]);
    $leaderCopy = MasterAsset::where('master_shop_id', $targetFamily->master_shop_id)->where('code', $leader->code)->first();
    $variantCopy = $minionCopy->masterVariant;

    expect($minionCopy->code)->toBe($minion->code)
        ->and($leaderCopy)->not->toBeNull()
        ->and($variantCopy->id)->not->toBe($sourceVariant->id)
        ->and($variantCopy->slug)->not->toBe($sourceVariant->slug)
        ->and($variantCopy->master_shop_id)->toBe($targetFamily->master_shop_id)
        ->and($variantCopy->master_family_id)->toBe($targetFamily->id)
        ->and($variantCopy->leader_id)->toBe($leaderCopy->id)
        ->and(array_keys($variantCopy->data['products']))->toEqualCanonicalizing([$leaderCopy->id, $minionCopy->id])
        ->and($variantCopy->data['products'][$leaderCopy->id]['product']['id'])->toBe($leaderCopy->id)
        ->and($variantCopy->data['products'][$leaderCopy->id]['product']['slug'])->toBe($leaderCopy->slug)
        ->and($variantCopy->data['products'][$leaderCopy->id]['is_leader'])->toBeTrue()
        ->and($variantCopy->data['products'][$minionCopy->id]['Size'])->toBe('Small')
        ->and($variantCopy->data['variants'])->toBe($sourceVariantData['variants'])
        ->and($variantCopy->stats)->not->toBeNull()
        ->and($variantCopy->orderingStats)->not->toBeNull()
        ->and($variantCopy->variants()->count())->toBe(0)
        ->and($leaderCopy->is_variant_leader)->toBeTrue()
        ->and($leaderCopy->is_main)->toBeTrue()
        ->and($leaderCopy->master_variant_id)->toBe($variantCopy->id)
        ->and($minionCopy->is_minion_variant)->toBeTrue()
        ->and($minionCopy->is_main)->toBeFalse()
        ->and($sourceVariant->refresh()->data)->toBe($sourceVariantData)
        ->and($sourceVariant->leader_id)->toBe($leader->id)
        ->and($minion->refresh()->master_variant_id)->toBe($sourceVariant->id);
});

test('nothing is copied when the target master shop already has one of the codes, or is the same master shop', function () {
    $sourceFamily = createMasterFamilyInFreshMasterShop('CRS');
    $targetFamily = createMasterFamilyInFreshMasterShop('CRT');
    [, $leader, $minion] = createMasterVariantOfTwo($sourceFamily, 'CR');

    StoreMasterAsset::make()->action($targetFamily, [
        'code' => strtolower($minion->code),
        'name' => 'Already there',
        'type' => MasterAssetTypeEnum::PRODUCT,
    ]);
    $countAssets   = MasterAsset::where('master_shop_id', $targetFamily->master_shop_id)->count();
    $countVariants = \App\Models\Masters\MasterVariant::where('master_shop_id', $targetFamily->master_shop_id)->count();

    post(route('grp.models.master_asset.copy_to_master_shop', $leader->id), ['master_family_id' => $targetFamily->id])
        ->assertSessionHasErrors('master_family_id');
    post(route('grp.models.master_asset.copy_to_master_shop', $leader->id), ['master_family_id' => $sourceFamily->id])
        ->assertSessionHasErrors('master_family_id');
    post(route('grp.models.master_asset.copy_to_master_shop', $leader->id), ['master_family_id' => $targetFamily->master_department_id])
        ->assertSessionHasErrors('master_family_id');

    expect(MasterAsset::where('master_shop_id', $targetFamily->master_shop_id)->count())->toBe($countAssets)
        ->and(\App\Models\Masters\MasterVariant::where('master_shop_id', $targetFamily->master_shop_id)->count())->toBe($countVariants)
        ->and(MasterAsset::where('master_shop_id', $sourceFamily->master_shop_id)->count())->toBe(2);
});

test('the copy dialog lists the other master shops with the codes they already have, and its family picker answers', function () {
    $sourceFamily = createMasterFamilyInFreshMasterShop('CDS');
    $targetFamily = createMasterFamilyInFreshMasterShop('CDT');
    [, $leader, $minion] = createMasterVariantOfTwo($sourceFamily, 'CD');
    StoreMasterAsset::make()->action($targetFamily, ['code' => $minion->code, 'name' => 'Already there', 'type' => MasterAssetTypeEnum::PRODUCT]);

    $dialog       = \App\Actions\Masters\MasterAsset\CopyMasterAssetToMasterShop::make()->getDialogData($leader);
    $masterShops  = collect($dialog['master_shops'])->keyBy('id');

    expect($dialog['products'])->toEqualCanonicalizing([$leader->code, $minion->code])
        ->and($masterShops->has($sourceFamily->master_shop_id))->toBeFalse()
        ->and($masterShops[$targetFamily->master_shop_id]['existing_codes'])->toBe([$minion->code])
        ->and($masterShops[$targetFamily->master_shop_id]['blockers'])->toHaveCount(1);

    $this->getJson(route('grp.json.master-family.all-master-family', ['masterShop' => $targetFamily->masterShop->slug]))
        ->assertOk()
        ->assertJsonFragment(['id' => $targetFamily->id]);
});

test('a copied variant member added to a shop before its leader waits for the leader instead of failing', function () {
    $sourceFamily = createMasterFamilyInFreshMasterShop('CAS');
    $targetFamily = createMasterFamilyInFreshMasterShop('CAT');
    [, , $minion] = createMasterVariantOfTwo($sourceFamily, 'CA');
    $minionCopy = \App\Actions\Masters\MasterAsset\CopyMasterAssetToMasterShop::make()->action($minion, ['master_family_id' => $targetFamily->id]);

    createProduct($this->shop);
    $shopFamily = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $originalMasterFamilyId = $shopFamily->master_product_category_id;
    $shopFamily->updateQuietly(['master_product_category_id' => $targetFamily->id]);

    try {
        \App\Actions\Catalogue\Product\StoreProductFromMasterProduct::make()->action($minionCopy, [
            'shop_products' => [$this->shop->id => ['price' => 10, 'rrp' => 20, 'create_webpage' => false, 'create_in_shop' => 'Yes']],
            'is_for_sale'   => true,
        ], ignoreCreateWebpage: true);

        $product = Product::where('shop_id', $this->shop->id)->where('master_product_id', $minionCopy->id)->first();

        expect($product)->not->toBeNull()
            ->and($product->variant_id)->toBeNull()
            ->and($minionCopy->masterVariant->variants()->count())->toBe(0);
    } finally {
        $shopFamily->updateQuietly(['master_product_category_id' => $originalMasterFamilyId]);
    }
});

test('nothing is copied when a shop of the target master shop already sells the code, or the variant code is taken there', function () {
    $sourceFamily = createMasterFamilyInFreshMasterShop('CBS');
    $targetFamily = createMasterFamilyInFreshMasterShop('CBT');
    [$sourceVariant, $leader, $minion] = createMasterVariantOfTwo($sourceFamily, 'CB');
    $copyAction = \App\Actions\Masters\MasterAsset\CopyMasterAssetToMasterShop::make();

    [, $product]          = createProduct($this->shop);
    $originalMasterShopId = $this->shop->master_shop_id;
    $originalCode         = $product->code;
    $originalAttributes   = Arr::except($product->refresh()->getAttributes(), 'updated_at');
    $this->shop->updateQuietly(['master_shop_id' => $targetFamily->master_shop_id]);
    $product->updateQuietly(['code' => strtolower($minion->code)]);

    try {
        expect($copyAction->getBlockers($leader, $targetFamily->masterShop))->toHaveCount(1)
            ->and($copyAction->getBlockers($leader, $targetFamily->masterShop)[0])->toContain($this->shop->code.' '.strtolower($minion->code));

        post(route('grp.models.master_asset.copy_to_master_shop', $leader->id), ['master_family_id' => $targetFamily->id])
            ->assertSessionHasErrors('master_family_id');

        expect(MasterAsset::where('master_shop_id', $targetFamily->master_shop_id)->count())->toBe(0);
    } finally {
        $product->updateQuietly(['code' => $originalCode]);
        $this->shop->updateQuietly(['master_shop_id' => $originalMasterShopId]);
    }
    expect(Arr::except($product->refresh()->getAttributes(), 'updated_at'))->toBe($originalAttributes)
        ->and($copyAction->getBlockers($leader, $targetFamily->masterShop))->toBe([]);

    $takenVariant = $sourceVariant->replicate(['slug']);
    $takenVariant->fill(['master_shop_id' => $targetFamily->master_shop_id, 'master_family_id' => $targetFamily->id, 'code' => strtolower($sourceVariant->code)])->save();

    expect($copyAction->getBlockers($leader, $targetFamily->masterShop))->toHaveCount(1);
    post(route('grp.models.master_asset.copy_to_master_shop', $leader->id), ['master_family_id' => $targetFamily->id])
        ->assertSessionHasErrors('master_family_id');
    expect(MasterAsset::where('master_shop_id', $targetFamily->master_shop_id)->count())->toBe(0);
});

test('a copied variant goes into a shop leader first: a member is refused before its leader and joins the shop variant after it', function () {
    $sourceFamily = createMasterFamilyInFreshMasterShop('CLS');
    $targetFamily = createMasterFamilyInFreshMasterShop('CLT');
    [, $leader, $minion] = createMasterVariantOfTwo($sourceFamily, 'CL');
    $minionCopy = \App\Actions\Masters\MasterAsset\CopyMasterAssetToMasterShop::make()->action($minion, ['master_family_id' => $targetFamily->id]);
    $leaderCopy = MasterAsset::where('master_shop_id', $targetFamily->master_shop_id)->where('code', $leader->code)->first();
    $leaderCopy->updateQuietly(['is_for_sale' => null]);
    $minionCopy->updateQuietly(['is_for_sale' => true]);

    createProduct($this->shop);
    createWebsite($this->shop);
    $shopFamily             = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $originalMasterFamilyId = $shopFamily->master_product_category_id;
    $originalMasterShopId   = $this->shop->master_shop_id;
    $shopFamily->updateQuietly(['master_product_category_id' => $targetFamily->id]);
    $this->shop->updateQuietly(['master_shop_id' => $targetFamily->master_shop_id]);

    $addToShop = fn (MasterAsset $masterAsset) => $this->postJson(
        route('grp.models.master_family.clone_to_other_store', ['masterFamily' => $targetFamily->id, 'masterProduct' => $masterAsset->slug]),
        ['shop_products' => [$this->shop->id => ['price' => 10, 'rrp' => 20, 'create_in_shop' => 'Yes']]]
    );

    try {
        $addToShop($minionCopy)->assertJsonValidationErrors('shop_products');
        expect(Product::where('master_product_id', $minionCopy->id)->count())->toBe(0);

        $addToShop($leaderCopy)->assertSuccessful();
        $leaderProduct = Product::where('shop_id', $this->shop->id)->where('master_product_id', $leaderCopy->id)->first();
        $variant       = $minionCopy->masterVariant->variants()->where('shop_id', $this->shop->id)->first();

        expect($variant)->not->toBeNull()
            ->and($variant->leader_id)->toBe($leaderProduct->id)
            ->and(array_keys($variant->data['products']))->toBe([$leaderProduct->id]);

        $addToShop($minionCopy)->assertSuccessful();
        $minionProduct = Product::where('shop_id', $this->shop->id)->where('master_product_id', $minionCopy->id)->first();
        $variant->refresh();

        expect(array_keys($variant->data['products']))->toEqualCanonicalizing([$leaderProduct->id, $minionProduct->id])
            ->and($variant->number_used_slots)->toBe(2)
            ->and($variant->leader_id)->toBe($leaderProduct->id)
            ->and($minionProduct->variant_id)->toBe($variant->id)
            ->and($minionProduct->is_minion_variant)->toBeTrue()
            ->and($minionProduct->is_main)->toBeFalse()
            ->and($leaderProduct->refresh()->is_variant_leader)->toBeTrue()
            ->and($leaderProduct->is_for_sale)->toBeTrue()
            ->and($leaderProduct->is_main)->toBeTrue()
            ->and($leaderProduct->webpage)->not->toBeNull()
            ->and(\App\Models\Web\Redirect::where('shop_id', $this->shop->id)->where('from_path', strtolower($minionProduct->code))->exists())->toBeTrue();
    } finally {
        $shopFamily->updateQuietly(['master_product_category_id' => $originalMasterFamilyId]);
        $this->shop->updateQuietly(['master_shop_id' => $originalMasterShopId]);
    }
});

test('a master collection stores its image', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'MCI-DEPT-'.uniqid(),
        'name' => 'Image Department',
    ]);
    $masterCollection = StoreMasterCollection::make()->action($masterDepartment, [
        'code' => 'MCI-COL-'.uniqid(),
        'name' => 'Image Collection',
    ]);

    $path = tempnam(sys_get_temp_dir(), 'mci').'.png';
    file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

    $masterCollection = \App\Actions\Helpers\Media\SaveModelImage::run(
        $masterCollection,
        ['path' => $path, 'originalName' => 'mci.png', 'extension' => 'png'],
        'catalogue'
    );

    expect($masterCollection->image_id)->not->toBeNull();
});

test('a replaced image is kept while another category still shows it and deleted with the last one', function () {
    $masterShop = createFreshMasterShop();
    $first      = StoreMasterDepartment::make()->action($masterShop, ['code' => 'SHI-A-'.uniqid(), 'name' => 'Shared Image A']);
    $second     = StoreMasterDepartment::make()->action($masterShop, ['code' => 'SHI-B-'.uniqid(), 'name' => 'Shared Image B']);

    $setImage = function (MasterProductCategory $category, int $size): MasterProductCategory {
        $image = \Illuminate\Http\UploadedFile::fake()->image("shared-$size.jpg", $size, $size);

        return \App\Actions\Helpers\Media\SaveModelImage::run(
            $category->fresh(),
            ['path' => $image->getPathname(), 'originalName' => "shared-$size.jpg", 'extension' => 'jpg'],
            'catalogue'
        );
    };

    $sharedImage = $setImage($first, 41)->image;
    $second->update(['image_id' => $sharedImage->id]);
    $second->images()->attach($sharedImage->id, ['group_id' => $this->group->id, 'scope' => 'catalogue', 'data' => '{}']);

    expect($setImage($first, 42)->image_id)->not->toBe($sharedImage->id)
        ->and($second->fresh()->image_id)->toBe($sharedImage->id)
        ->and($sharedImage->fresh())->not->toBeNull();

    $setImage($second, 43);

    expect($sharedImage->fresh())->toBeNull();
});

test('trade unit pickers json refuse crm staff and serve shop product editors and masters viewers', function () {
    $masterProductCategory = ensureMasterProductCategory();
    $allTradeUnitsRoute    = route('grp.json.master_product_category.all_trade_units');
    $recommendedRoute      = route('grp.json.master-product-category.recommended-trade-units', $masterProductCategory->id);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["crm.{$this->shop->id}.view"]);
    getJson($allTradeUnitsRoute)->assertForbidden();
    getJson($recommendedRoute)->assertForbidden();

    foreach (["products.{$this->shop->id}.edit", 'masters.view'] as $permission) {
        actingAsUserWithOnlyPermissions($user, [$permission]);
        getJson($allTradeUnitsRoute)->assertOk();
        getJson($recommendedRoute)->assertOk();
    }
});

test('masters json lookups answer only masters staff, INI-076', function () {
    $masterFamily = createMasterFamilyInFreshMasterShop('JSNPERM');
    $masterShop   = $masterFamily->masterShop;
    $department   = ensureMasterProductCategory();
    [, $masterAsset] = createMasterVariantOfTwo($masterFamily, 'JSNPERM');
    $masterCollection = StoreMasterCollection::make()->action($masterFamily, ['code' => 'JSNPERM'.substr(uniqid(), -5), 'name' => 'json permissions'], createChildren: false);

    $getRoutes = [
        route('grp.json.master_product_category.products_by_codes', [$masterFamily->id, 'codes' => $masterAsset->code]),
        route('grp.json.master_shop.products_by_codes', [$masterShop->id, 'codes' => $masterAsset->code]),
        route('grp.json.master_shop.product_categories_by_codes', [$masterShop->id, 'codes' => $masterFamily->code]),
        route('grp.json.master_product_category.shops_content.index', $masterFamily->id),
        route('grp.json.master-product-category.taken-trade-units', $masterFamily->id),
        route('grp.json.master_shop.master_departments_and_sub_departments', $masterShop),
        route('grp.json.master-family.all-master-family', $masterShop),
        route('grp.json.master_product_category.families.index', $department),
        route('grp.json.master_shop.master_departments', [$masterShop, $masterCollection]),
        route('grp.json.master_shop.master_sub_departments', [$masterShop, $masterCollection]),
        route('grp.json.master_shop.master_families_not_attached_to_master_collection', [$masterShop, $masterCollection]),
        route('grp.json.master_shop.master_collections_not_attached_to_master_collection', [$masterShop, $masterCollection]),
        route('grp.json.master_shop.master_products_not_attached_to_master_collection', [$masterShop, $masterCollection]),
    ];
    $postRoutes = [
        [route('grp.json.master_products.get_price_rebels', $masterAsset->id), ['type' => 'price']],
        [route('grp.json.master_product.check_org_stock_existence', $masterAsset), ['trade_units' => []]],
    ];

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.edit"]);
    foreach ($getRoutes as $url) {
        getJson($url)->assertForbidden();
    }
    foreach ($postRoutes as [$url, $data]) {
        $this->postJson($url, $data)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ['masters.view']);
    foreach ($getRoutes as $url) {
        getJson($url)->assertOk();
    }
    foreach ($postRoutes as [$url, $data]) {
        $this->postJson($url, $data)->assertOk();
    }
});

test('master collection, product in shop, gold reward and composition pages answer only masters staff, composition is read only without masters edit, INI-076', function () {
    $masterFamily     = createMasterFamilyInFreshMasterShop('PGPERM');
    $masterShop       = $masterFamily->masterShop;
    [, $masterAsset]  = createMasterVariantOfTwo($masterFamily, 'PGPERM');
    $masterCollection = StoreMasterCollection::make()->action($masterFamily, ['code' => 'PGPERM'.substr(uniqid(), -5), 'name' => 'page permissions'], createChildren: false);

    $pages = [
        route('grp.masters.master_shops.show.master_collections.collections', [$masterShop, $masterCollection]),
        route('grp.masters.master_shops.show.master_collections.families', [$masterShop, $masterCollection]),
        route('grp.masters.master_shops.show.master_collections.products', [$masterShop, $masterCollection]),
        route('grp.masters.master_shops.show.master_products.products', [$masterShop, $masterAsset]),
        route('grp.masters.master_shops.show.master_gr.index', $masterShop),
    ];
    $compositionUrl = route('grp.masters.master_shops.show.master_products.composition', [$masterShop, $masterAsset]);
    $readonlyFlags  = fn ($response) => collect($response->viewData('page')['props']['formData']['blueprint'])
        ->flatMap(fn (array $section) => collect($section['fields'] ?? [])->pluck('readonly'))
        ->unique()->values()->all();

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.edit"]);
    foreach ([...$pages, $compositionUrl] as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ['masters.view']);
    foreach ($pages as $url) {
        get($url)->assertOk();
    }
    expect($readonlyFlags(get($compositionUrl)->assertOk()))->toBe([true]);

    actingAsUserWithOnlyPermissions($user, ['masters.view', 'masters.edit']);
    expect($readonlyFlags(get($compositionUrl)->assertOk()))->toBe([null]);
});

test('creating a shop from a master needs org admin of the organisation and the Add Shop list holds only those organisations, INI-076', function () {
    $masterShop = createFreshMasterShop();
    $createUrl  = route('grp.masters.master_shops.show.shop.create', [$masterShop, $this->organisation]);
    $showUrl    = route('grp.masters.master_shops.show', $masterShop);
    $listedOrgs = fn () => array_keys(get($showUrl)->assertOk()->viewData('page')['props']['organisations_list']);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    $storeUrl   = route('grp.masters.master_shops.show.shop.store', [$masterShop, $this->organisation->id]);

    actingAsUserWithOnlyPermissions($user, ['masters.view', 'masters.edit']);
    get($createUrl)->assertForbidden();
    $this->postJson($storeUrl, [])->assertForbidden();
    expect($listedOrgs())->toBe([]);

    actingAsUserWithOnlyPermissions($user, ['masters.view', "org-admin.{$this->organisation->id}"]);
    get($createUrl)->assertOk();
    $this->postJson($storeUrl, [])->assertUnprocessable();
    expect($listedOrgs())->toBe([$this->organisation->slug]);
});

test('turning a master product for sale clears not_for_sale_since, turning it off stamps it', function () {
    [, $leader] = createMasterVariantOfTwo(createMasterFamilyInFreshMasterShop('NFS'), 'NF');

    UpdateMasterAsset::make()->action($leader, ['is_for_sale' => false]);
    expect($leader->refresh()->not_for_sale_since)->not->toBeNull();

    UpdateMasterAsset::make()->action($leader, ['is_for_sale' => true]);
    expect($leader->refresh()->not_for_sale_since)->toBeNull();
});

test('competitor matching sends our size in its display unit, not the stored metres', function () {
    $masterAsset = new MasterAsset(['name' => 'Incense box']);
    $masterAsset->marketing_dimensions = ['type' => 'rectangular', 'units' => 'mm', 'l' => 0.12, 'w' => 0.08, 'h' => 0.05];

    expect(\App\Actions\Masters\Competitor\MatchCompetitorProducts::state($masterAsset, collect())['our_product']['size'])->toBe('120x80x50 (mm)');
});

test('AI index order sorts the family products by Jev score', function () {
    $masterFamilyId = MasterAsset::query()
        ->whereNotNull('master_family_id')
        ->groupBy('master_family_id')
        ->havingRaw('count(*) >= 2')
        ->value('master_family_id');
    expect($masterFamilyId)->not->toBeNull();

    $codes = MasterAsset::where('master_family_id', $masterFamilyId)->pluck('code')->all();
    $last  = $codes[0];

    config(['services.openrouter.api_key' => 'test-key']);
    Http::fake([
        'openrouter.ai/api/alpha/decisions' => Http::response(['answers' => collect($codes)->mapWithKeys(fn ($code) => [$code => ['score' => $code === $last ? 0 : 4]])->all()]),
    ]);

    $suggestion = getJson(route('grp.json.master_product_category.suggest_index_order', ['masterProductCategory' => $masterFamilyId]))
        ->assertOk()
        ->json();

    expect($suggestion['codes'])->toHaveCount(count($codes))
        ->and(end($suggestion['codes']))->toBe($last);
});

test('publishing the index order keeps products whose code has a dot', function () {
    $masterFamilyId = MasterAsset::query()
        ->whereNotNull('master_family_id')
        ->groupBy('master_family_id')
        ->havingRaw('count(*) >= 2')
        ->value('master_family_id');

    $masterAssets = MasterAsset::where('master_family_id', $masterFamilyId)->orderBy('id')->get();
    $dotted       = $masterAssets->first();
    $dotted->updateQuietly(['code' => $dotted->code.'.5']);

    Pest\Laravel\patch(route('grp.models.master_product_category.reorder_index', $masterFamilyId), [
        'products' => $masterAssets->reverse()->values()->map(fn (MasterAsset $masterAsset, int $index) => [
            'id'                        => $masterAsset->id,
            'code'                      => $masterAsset->code,
            'index_under_master_family' => $index,
        ])->all(),
    ])->assertOk();

    expect($dotted->fresh()->index_under_master_family)->toBe($masterAssets->count() - 1);
});

test('master shop lists masters and products whose units disagree with their own trade unit, PRE-165', function () {
    $masterFamily = createMasterFamilyInFreshMasterShop('UNT');
    $masterShop   = $masterFamily->masterShop;
    $tradeUnit    = StoreTradeUnit::make()->action(group(), array_merge(TradeUnit::factory()->definition(), ['code' => 'UNT'.uniqid()]));
    $storeMaster  = fn (string $code) => StoreMasterAsset::make()->action($masterFamily, [
        'code'        => $code.uniqid(),
        'name'        => 'Units '.$code,
        'type'        => MasterAssetTypeEnum::PRODUCT,
        'unit'        => 'piece',
        'price'       => 10,
        'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 20]],
    ]);
    $driftedMaster    = $storeMaster('UNT-M-');
    $consistentMaster = $storeMaster('UNT-OK-');
    $driftedMaster->updateQuietly(['units' => 10, 'has_independent_units' => false]);

    [, $driftedProduct] = createProduct($this->shop);
    $driftedProduct->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 20]]);
    $driftedProduct->updateQuietly(['master_product_id' => $consistentMaster->id, 'units' => 10, 'has_independent_units' => false]);

    $fineMaster = $storeMaster('UNT-FINE-');
    expect(\App\Actions\Masters\MasterAsset\UI\IndexMasterProductsWithUnitsNotMatchingTradeUnit::make()->count($masterShop))->toBe(2);

    $masters = collect(get(route('grp.masters.master_shops.show.master_products_units_not_matching_trade_unit', $masterShop))->assertOk()
        ->viewData('page')['props']['data']['data'])->keyBy('code');
    expect($masters->keys()->sort()->values()->all())->toBe(collect([$driftedMaster->code, $consistentMaster->code])->sort()->values()->all())
        ->and($masters[$driftedMaster->code]['units'])->toBe('10')
        ->and($masters[$driftedMaster->code]['trade_unit_quantity'])->toBe('20')
        ->and($masters[$driftedMaster->code]['trade_units_label'])->toBe($tradeUnit->code)
        ->and($masters[$driftedMaster->code]['trade_unit_name'])->toBe($tradeUnit->name)
        ->and($masters[$driftedMaster->code]['wrong_shop_products'])->toBe(0)
        ->and($masters[$consistentMaster->code]['wrong_shop_products'])->toBe(1)
        ->and($masters->has($fineMaster->code))->toBeFalse();

    $boxes = collect(get(route('grp.masters.master_shops.show', $masterShop))->assertOk()->viewData('page')['props']['showcase']['statsBox']['additionalStatBox'])
        ->pluck('value', 'route.name');
    expect($boxes['grp.masters.master_shops.show.master_products_units_not_matching_trade_unit'])->toBe(2);

    $shopProducts = get(route('grp.org.shops.show.catalogue.products.units_not_matching_trade_unit.index', [$this->organisation, $this->shop]).'?index_filter[global]='.$driftedProduct->code)->assertOk()
        ->viewData('page')['props']['data']['data'];
    $shopProduct = collect($shopProducts)->firstWhere('code', $driftedProduct->code);
    expect($shopProduct['units'])->toBe('10')
        ->and($shopProduct['trade_unit_quantity'])->toBe('20')
        ->and($shopProduct['trade_unit_name'])->toBe($tradeUnit->name);

    $shopBoxes = collect(\App\Actions\Catalogue\Shop\UI\GetCatalogueShowcase::run($this->shop)['stats']['additionalStatBox'] ?? [])->pluck('value', 'route.name');
    expect($shopBoxes['grp.org.shops.show.catalogue.products.units_not_matching_trade_unit.index'])->toBeGreaterThanOrEqual(1);
});

test('master product creation converts the value in warehouse from the currency of each shop\'s own organisation', function () {
    rollBackDatabaseAfter($this);

    $pound = Currency::where('code', 'GBP')->firstOrFail();
    $euro  = Currency::where('code', 'EUR')->firstOrFail();
    $zloty = Currency::where('code', 'PLN')->firstOrFail();

    $rates = ['GBP-EUR' => 2, 'EUR-GBP' => 0.5, 'GBP-PLN' => 10, 'EUR-PLN' => 5];
    foreach (['GBP', 'EUR'] as $code) {
        $rates[$code.'-'.$this->group->currency->code] ??= 1;
        $rates[$this->group->currency->code.'-'.$code] ??= 1;
    }
    foreach ($rates as $pair => $rate) {
        Cache::put('current-currency-exchange:'.$pair, $rate, 600);
    }

    $masterShop = createFreshMasterShop();
    $masterShop->update(['price_exchanges' => ['GBP' => ['is_major' => true]]]);

    $poundOrganisation = $this->organisation;
    $poundOrganisation->updateQuietly(['currency_id' => $pound->id]);
    $euroOrganisation = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        ...\App\Models\SysAdmin\Organisation::factory()->definition(),
        'code'        => 'viw'.random_int(1000, 9999),
        'type'        => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        'currency_id' => $euro->id,
    ]);

    $openShop = function (\App\Models\SysAdmin\Organisation $organisation, Currency $currency) use ($masterShop) {
        $shop = \App\Actions\Catalogue\Shop\StoreShop::run($organisation, [...Shop::factory()->definition(), 'code' => 'V'.substr(uniqid(), -5)]);
        $shop->updateQuietly(['master_shop_id' => $masterShop->id, 'currency_id' => $currency->id, 'state' => ShopStateEnum::OPEN]);

        return $shop;
    };
    $poundShop = $openShop($poundOrganisation, $pound);
    $euroShop  = $openShop($euroOrganisation, $euro);
    $zlotyShop = $openShop($euroOrganisation, $zloty);

    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, ['code' => 'VIWDEP-'.uniqid(), 'name' => 'Value in warehouse dept']);
    $masterFamily     = StoreMasterFamily::make()->action($masterDepartment, ['code' => 'VIWFAM-'.uniqid(), 'name' => 'Value in warehouse family']);

    $tradeUnit = StoreTradeUnit::make()->action(group(), TradeUnit::factory()->definition());
    $stock     = \App\Actions\Goods\Stock\StoreStock::make()->action(group(), \App\Models\Goods\Stock::factory()->definition());
    $stock     = \App\Actions\Goods\Stock\UpdateStock::make()->action($stock, ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
    foreach ([[$poundOrganisation, 10], [$euroOrganisation, 30]] as [$organisation, $skuValue]) {
        $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($organisation, $stock);
        $orgStock->updateQuietly(['sku_value' => $skuValue, 'packed_in' => 1]);
        $tradeUnit->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
    }

    $data = \App\Actions\Masters\MasterAsset\Json\GetTradeUnitDataForMasterProductCreation::make()->handle(
        $masterFamily,
        ['trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]]]
    );

    $valuesInWarehouse = collect($data['shops'])->pluck('org_value_in_warehouse_per_shop', 'id')->map(fn ($value) => (float) $value);

    expect($valuesInWarehouse->sortKeys()->all())->toBe([
        $poundShop->id => 10.0,
        $euroShop->id  => 30.0,
        $zlotyShop->id => 150.0,
    ]);
});

test('dropshippers and listings in the category and master time series count the portfolios of their own products', function () {
    $masterShop       = createFreshMasterShop();
    $masterDepartment = StoreMasterDepartment::make()->action($masterShop, [
        'code' => 'PF-DEP-'.uniqid(),
        'name' => 'Portfolio Time Series Dept',
    ]);
    $masterFamily = StoreMasterFamily::make()->action($masterDepartment, [
        'code' => 'PF-FAM-'.uniqid(),
        'name' => 'Portfolio Time Series Family',
    ]);
    $masterAsset = StoreMasterAsset::make()->action($masterFamily, [
        'code'    => 'PF-AST-'.uniqid(),
        'name'    => 'Portfolio Time Series Asset',
        'is_main' => true,
        'type'    => MasterAssetTypeEnum::PRODUCT,
        'price'   => 10,
        'stocks'  => [],
    ]);

    $now   = now();
    $today = $now->toDateString();

    DB::statement("select nextval('assets_id_seq')");

    [, $seedProduct] = createProduct($this->shop);
    $product         = \App\Actions\Catalogue\Product\StoreProduct::make()->action($seedProduct->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $seedProduct->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 5]
    ));
    DB::table('assets')->where('id', $product->asset_id)->update(['master_asset_id' => $masterAsset->id]);

    DB::table('portfolios')->insert([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'customer_id'     => createCustomer($this->shop)->id,
        'item_type'       => 'Product',
        'item_id'         => $product->id,
        'last_added_at'   => $now,
        'data'            => '{}',
        'settings'        => '{}',
        'created_at'      => $now,
        'updated_at'      => $now,
    ]);

    \App\Actions\Catalogue\ProductCategoryTimeSeries\ProcessProductCategoryTimeSeriesRecords::run($product->family_id, TimeSeriesFrequencyEnum::DAILY, $today, $today);
    ProcessMasterAssetTimeSeriesRecords::run($masterAsset->id, TimeSeriesFrequencyEnum::DAILY, $today, $today);
    \App\Actions\Masters\MasterProductCategoryTimeSeries\ProcessMasterProductCategoryTimeSeriesRecords::run($masterFamily->id, TimeSeriesFrequencyEnum::DAILY, $today, $today);

    $recordOfToday = fn (string $series, string $ownerColumn, int $ownerId) => DB::table($series.' as ts')
        ->join($series.'_records as r', 'r.'.$series.'_id', '=', 'ts.id')
        ->where('ts.'.$ownerColumn, $ownerId)
        ->where('ts.frequency', TimeSeriesFrequencyEnum::DAILY->value)
        ->where('r.period', $today)
        ->first(['r.dropshippers', 'r.listings']);

    $listedToday = fn (array $productIds) => (array) DB::table('portfolios')
        ->where('item_type', 'Product')
        ->whereIn('item_id', $productIds)
        ->whereDate('last_added_at', $today)
        ->whereNull('last_removed_at')
        ->selectRaw('count(distinct customer_id) as dropshippers, count(id) as listings')
        ->first();

    $productsOfFamily = DB::table('products')->where('family_id', $product->family_id)->where('is_main', true)->pluck('id')->all();

    expect($product->id)->not->toBe($product->asset_id)
        ->and((array) $recordOfToday('product_category_time_series', 'product_category_id', $product->family_id))->toEqual($listedToday($productsOfFamily))
        ->and((array) $recordOfToday('master_asset_time_series', 'master_asset_id', $masterAsset->id))->toEqual(['dropshippers' => 1, 'listings' => 1])
        ->and((array) $recordOfToday('master_product_category_time_series', 'master_product_category_id', $masterFamily->id))->toEqual(['dropshippers' => 1, 'listings' => 1])
        ->and($listedToday($productsOfFamily)['listings'])->toBeGreaterThanOrEqual(1);
});
