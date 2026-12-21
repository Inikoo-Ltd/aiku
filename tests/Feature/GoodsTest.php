<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 03 Dec 2024 20:13:28 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\SalesAnalysis\GetSalesAnalysis;
use App\Actions\Catalogue\SalesAnalysis\SalesAnalysisScope;
use App\Actions\Goods\Ingredient\Json\ParseIngredientsList;
use App\Actions\Goods\Ingredient\StoreIngredient;
use App\Actions\Goods\Ingredient\UpdateIngredient;
use App\Actions\Goods\Stock\HydrateStocks;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\UI\ShowGoodsAnalysis;
use App\Actions\Goods\UI\ShowGoodsDashboard;
use App\Actions\Goods\UI\WarmGoodsDashboard;
use App\Actions\Inventory\OrgStock\DiscontinueOrgStocks;
use Illuminate\Support\Facades\Queue;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Actions\Goods\Stock\SyncStockTradeUnits;
use App\Actions\Goods\StockFamily\DeleteStockFamily;
use App\Actions\Goods\StockFamily\HydrateStockFamily;
use App\Actions\Goods\StockFamily\StoreStockFamily;
use App\Actions\Goods\StockFamily\UpdateStockFamily;
use App\Actions\Goods\TradeUnit\HydrateTradeUnits;
use App\Actions\Goods\TradeUnitFamily\Hydrators\TradeUnitFamilyHydrateTradeUnits;
use App\Enums\Goods\TradeUnit\TradeUnitStatusEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Goods\StockFamily\StockFamilyStateEnum;
use App\Models\Goods\Ingredient;
use App\Models\Goods\Stock;
use App\Models\Goods\StockFamily;
use App\Actions\Goods\TradeUnit\StoreTradeUnit;
use App\Actions\Goods\TradeUnit\UpdateTradeUnit;
use App\Models\Goods\TradeUnit;
use Inertia\Testing\AssertableInertia;
use Illuminate\Validation\ValidationException;
use App\Models\Goods\TradeUnitFamily as TradeUnitFamilyModel;
use App\Actions\Goods\TradeUnitFamily\StoreTradeUnitFamily;
use App\Actions\Goods\TradeUnitFamily\UpdateTradeUnitFamily;
use App\Actions\Goods\TradeUnitFamily\UI\IndexTradeUnitFamilies;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeAll(function () {
    loadDB();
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


test('create stock family', function () {
    $stockFamily = StoreStockFamily::make()->action(
        $this->group,
        StockFamily::factory()->definition()
    );

    expect($stockFamily)->toBeInstanceOf($stockFamily::class)
        ->and($this->group->goodsStats->number_stock_families)->toBe(1)
        ->and($this->group->goodsStats->number_current_stock_families)->toBe(0);

    return $stockFamily;
});

test('update stock family', function (StockFamily $stockFamily) {
    $stockFamily = UpdateStockFamily::make()->action(
        $stockFamily,
        [
            'code' => 'A0001',
            'name' => 'Updated Stock Family Name'
        ]
    );

    expect($stockFamily->code)->toBe('A0001')
        ->and($stockFamily->name)->toBe('Updated Stock Family Name');

    return $stockFamily;
})->depends('create stock family');


test('create stock as draft', function () {
    $stockData = Stock::factory()->definition();
    $stock     = StoreStock::make()->action($this->group, $stockData);

    $tradeUnit = $this->group->tradeUnits->first();

    expect($stock)->toBeInstanceOf(Stock::class)
        ->and($this->group->goodsStats->number_trade_units)->toBe(1)
        ->and($this->group->goodsStats->number_stocks)->toBe(1)
        ->and($this->group->goodsStats->number_stocks_state_in_process)->toBe(1)
        ->and($this->group->goodsStats->number_current_stocks)->toBe(0)
        ->and($tradeUnit)->toBeInstanceOf(TradeUnit::class)
        ->and($tradeUnit->code)->toBe($stockData['code'])
        ->and($tradeUnit->name)->toBe($stockData['name']);

    return $stock->fresh();
});

test('create stock in stock family', function (StockFamily $stockFamily) {
    $stockData = Stock::factory()->definition();
    data_set($stockData, 'state', StockStateEnum::ACTIVE);
    $stock = StoreStock::make()->action($stockFamily, $stockData);

    expect($stock)->toBeInstanceOf(Stock::class)
        ->and($stockFamily->state)->toBe(StockFamilyStateEnum::IN_PROCESS)
        ->and($this->group->goodsStats->number_stocks)->toBe(2)
        ->and($this->group->goodsStats->number_stocks_state_in_process)->toBe(2)
        ->and($this->group->goodsStats->number_current_stocks)->toBe(0)
        ->and($this->group->goodsStats->number_stock_families)->toBe(1)
        ->and($this->group->goodsStats->number_current_stock_families)->toBe(0);


    return $stock->fresh();
})->depends('create stock family');


test('delete stock family', function ($stockFamily) {
    $deletedStockFamily = DeleteStockFamily::make()->action($stockFamily);

    expect(StockFamily::find($deletedStockFamily->id))->toBeNull();

    return $deletedStockFamily;
})->depends('create stock family');

test('store ingredient', function () {
    $ingredientData = Ingredient::factory()->definition();
    $ingredient     = StoreIngredient::make()->action($this->group, $ingredientData);

    expect($ingredient)->toBeInstanceOf(Ingredient::class)
        ->and($ingredient->name)->toBe($ingredientData['name']);

    return $ingredient;
});

test('update ingredient', function (Ingredient $ingredient) {
    $ingredient = UpdateIngredient::make()->action($ingredient, [
        'name' => 'update'
    ]);

    expect($ingredient)->toBeInstanceOf(Ingredient::class)
        ->and($ingredient->name)->toBe('update');

    return $ingredient;
})->depends('store ingredient');

test('parse pasted ingredients list', function () {
    StoreIngredient::make()->action($this->group, ['name' => 'Aqua']);

    $parsed = ParseIngredientsList::make()->handle($this->group, "aqua, Linalool*\nGlycerin, , Glycerin", false);

    expect($parsed)->toHaveCount(3)
        ->and($parsed[0])->toBe(['name' => 'Aqua', 'slug' => 'aqua', 'is_new' => false])
        ->and($parsed[1]['name'])->toBe('Linalool')
        ->and($parsed[1]['is_new'])->toBeTrue()
        ->and($parsed[1]['slug'])->toBeNull()
        ->and(Ingredient::where('name', 'Linalool')->exists())->toBeFalse();

    $committed = ParseIngredientsList::make()->handle($this->group, 'Linalool*', true);

    expect($committed[0]['slug'])->not->toBeNull()
        ->and(Ingredient::where('name', 'Linalool')->exists())->toBeTrue();
});

test('index ingredients', function () {
    $count = Ingredient::count();
    Ingredient::factory()->count(3)->create(['group_id' => $this->group->id]);

    get(route('grp.goods.ingredients.index'))
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Goods/Ingredients')
                ->has('data.data', $count + 3)
        );
});

test('show ingredient', function (Ingredient $ingredient) {
    get(route('grp.goods.ingredients.show', ['ingredient' => $ingredient->slug]))
        ->assertOk()
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Goods/Ingredient')
                ->has('pageHead.title')
        );
})->depends('update ingredient');

test("UI Show Goods Dashboard sends its data with the page once the cache is warm", function () {
    ShowGoodsDashboard::make()->forGroup($this->group)->dataset();

    get(route("grp.goods.dashboard", ["condition" => "oos", "sort" => "code"]))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component("Goods/ProductCommandControl")
            ->has("kpis")
            ->has("rows")
            ->has("organisations")
            ->has("pagination")
    );
});

test("UI Show Goods Dashboard", function () {
    Cache::forget(ShowGoodsDashboard::cacheKey($this->group->id));

    $response = get(route("grp.goods.dashboard", ["condition" => "oos", "sort" => "code"]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Goods/ProductCommandControl")
            ->has("breadcrumbs", 2)
            ->has("title")
            ->where("pageHead.title", "Product Command & Control")
            ->where("filters.condition", "oos")
            ->where("filters.sort", "code")
            ->missing("kpis")
            ->missing("rows")
            ->missing("organisations")
            ->loadDeferredProps(
                "dashboard",
                fn (AssertableInertia $reload) => $reload
                    ->has("kpis")
                    ->has("rows")
                    ->has("organisations")
                    ->has("pagination")
            );
    });
});

test("UI Edit stock family", function () {
    $stockFamily = StoreStockFamily::make()->action(
        $this->group,
        StockFamily::factory()->definition()
    );
    $response    = get(
        route("grp.goods.stock-families.edit", [$stockFamily])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($stockFamily) {
        $page
            ->component("EditModel")
            ->has("breadcrumbs", 3)
            ->has("title")
            ->has("navigation")
            ->has("formData", fn ($page) => $page->where("args", [
                'updateRoute' => [
                    'name'       => 'grp.models.stock-family.update',
                    'parameters' => $stockFamily->id
                ],
            ])->etc())
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $stockFamily->code)->where("afterTitle.label", $stockFamily->name)->etc()
            )
            ->has("formData");
    });
});

test("UI Show Stock Family", function () {
    $stockFamily = StockFamily::first();

    $response = get(
        route("grp.goods.stock-families.show", [$stockFamily->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($stockFamily) {
        $page
            ->component("Goods/StockFamily")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has('navigation')
            ->has('tabs')
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $stockFamily->code)->where("afterTitle.label", $stockFamily->name)->etc()
            );
    });
});

test("UI Show Stock Family sales analysis tab", function () {
    $stockFamily = StockFamily::first();

    $response = get(route('grp.goods.stock-families.show', [
        'stockFamily' => $stockFamily->slug,
        'tab'         => \App\Enums\UI\SupplyChain\StockFamilyTabsEnum::SALES_ANALYSIS->value,
        'from'        => '2026-01-01',
        'to'          => '2026-03-31',
        'compareFrom' => '2025-01-01',
        'compareTo'   => '2025-03-31',
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/StockFamily')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->has('sales_analysis.filters.organisations')
            );
    });

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forStockFamily($stockFamily));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown']);
});

test("UI Show Stock Family sales and history tabs render their tables", function () {
    $stockFamily = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GSTABS']));

    $timeSeriesId = DB::table('stock_family_time_series')->where('stock_family_id', $stockFamily->id)->where('frequency', 'monthly')->value('id')
        ?? DB::table('stock_family_time_series')->insertGetId([
            'stock_family_id' => $stockFamily->id,
            'frequency'       => 'monthly',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    DB::table('stock_family_time_series_records')->insert([
        'stock_family_time_series_id' => $timeSeriesId,
        'frequency'                   => 'M',
        'sales_grp_currency_external' => 321,
        'invoices'                    => 4,
        'from'                        => now()->startOfMonth(),
        'to'                          => now()->endOfMonth(),
        'created_at'                  => now(),
        'updated_at'                  => now(),
    ]);

    get(route('grp.goods.stock-families.show', ['stockFamily' => $stockFamily->slug, 'tab' => \App\Enums\UI\SupplyChain\StockFamilyTabsEnum::SALES->value]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/StockFamily')
            ->where('sales.data.0.sales_grp_currency_external', 321)
            ->where('sales.data.0.invoices', 4)
            ->where('sales.data.0.organisations_route.name', 'grp.json.stock_family.time_series_organisations')
            ->has('sales.data.0.period'));

    get(route('grp.goods.stock-families.show', ['stockFamily' => $stockFamily->slug, 'tab' => \App\Enums\UI\SupplyChain\StockFamilyTabsEnum::HISTORY->value]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/StockFamily')
            ->has('history.data'));
});

test("UI Show Stock Family issues tab lists the claims on every SKO of the family", function () {
    $stockFamily = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GSISSUE']));
    $stockA      = StoreStock::make()->action($stockFamily, array_merge(Stock::factory()->definition(), ['code' => 'GSISSUE-1']));
    $stockB      = StoreStock::make()->action($stockFamily, array_merge(Stock::factory()->definition(), ['code' => 'GSISSUE-2']));
    $other       = StoreStock::make()->action(
        StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GSOTHER'])),
        array_merge(Stock::factory()->definition(), ['code' => 'GSOTHER-1'])
    );

    $customer       = createCustomer($this->shop);
    $common         = ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'shop_id' => $this->shop->id];
    $deliveryNoteId = DB::table('delivery_notes')->insertGetId($common + [
        'slug' => 'dn-gsissue', 'reference' => 'DN-GSISSUE', 'type' => 'order', 'state' => 'dispatched', 'warehouse_id' => createWarehouse()->id,
        'customer_id' => $customer->id, 'date' => now(), 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $claimOn = function (Stock $stock, string $reference) use ($common, $customer, $deliveryNoteId) {
        $transactionId = DB::table('transactions')->insertGetId($common + [
            'customer_id' => $customer->id, 'tax_category_id' => DB::table('tax_categories')->value('id'), 'date' => now(), 'data' => '{}',
        ]);
        DB::table('delivery_note_items')->insert($common + [
            'delivery_note_id' => $deliveryNoteId, 'transaction_id' => $transactionId, 'stock_id' => $stock->id, 'stock_family_id' => $stock->stock_family_id, 'data' => '{}',
        ]);
        $claimId = DB::table('customer_claims')->insertGetId($common + [
            'ulid' => (string) Str::ulid(), 'customer_id' => $customer->id, 'reference' => $reference, 'source' => 'account', 'state' => 'in_review', 'resolution' => 'next_order', 'created_at' => now(),
        ]);
        DB::table('customer_claim_lines')->insert([
            'customer_claim_id' => $claimId, 'transaction_id' => $transactionId, 'code' => $stock->code, 'quantity' => 1, 'reason' => 'missing_from_parcel', 'delivery_note_items' => '[]',
        ]);
    };
    $claimOn($stockA, 'CLA-1');
    $claimOn($stockA, 'CLA-2');
    $claimOn($stockB, 'CLB-1');
    $claimOn($other, 'CLO-1');

    get(route('grp.goods.stock-families.show', ['stockFamily' => $stockFamily->slug, 'tab' => \App\Enums\UI\SupplyChain\StockFamilyTabsEnum::FEEDBACKS->value]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/StockFamily')
            ->has('feedbacks.data', 3)
            ->where('feedbacks.data', fn ($rows) => collect($rows)->pluck('sko_codes', 'reference')->sortKeys()->all() === ['CLA-1' => 'GSISSUE-1', 'CLA-2' => 'GSISSUE-1', 'CLB-1' => 'GSISSUE-2'])
            ->has('feedbacks_by_sko.data', 2)
            ->where('feedbacks_by_sko.meta.total', 2)
            ->where('feedbacks_by_sko.data.0.code', 'GSISSUE-1')
            ->where('feedbacks_by_sko.data.0.claims', 2)
            ->where('feedbacks_by_sko.data.1.code', 'GSISSUE-2')
            ->where('feedbacks_by_sko.data.1.claims', 1));
});

test("stock family sales split by organisation", function () {
    $stockFamily = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GSORGS']));
    $stock       = StoreStock::make()->action($stockFamily, array_merge(Stock::factory()->definition(), ['code' => 'GSORGS-1']));

    $customer             = createCustomer($this->shop);
    $invoiceTransactionId = DB::table('invoice_transactions')->insertGetId([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'customer_id'     => $customer->id,
        'date'            => '2013-06-11 10:00:00',
        'tax_category_id' => DB::table('tax_categories')->value('id'),
        'net_amount'      => 12.5,
        'data'            => '{}',
    ]);
    DB::table('invoice_transaction_has_stocks')->insert([
        'invoice_transaction_id' => $invoiceTransactionId,
        'stock_id'               => $stock->id,
        'stock_family_id'        => $stockFamily->id,
        'grp_net_amount'         => 12.5,
        'org_net_amount'         => 12.5,
        'created_at'             => now(),
        'updated_at'             => now(),
    ]);

    $date         = \Carbon\Carbon::parse('2013-06-11');
    $timeSeriesId = DB::table('stock_family_time_series')->insertGetId([
        'stock_family_id' => $stockFamily->id,
        'frequency'       => 'monthly',
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);
    $recordId = DB::table('stock_family_time_series_records')->insertGetId([
        'stock_family_time_series_id' => $timeSeriesId,
        'frequency'                   => 'M',
        'sales_grp_currency_external' => 12.5,
        'from'                        => $date->copy()->startOfMonth(),
        'to'                          => $date->copy()->endOfMonth(),
        'created_at'                  => now(),
        'updated_at'                  => now(),
    ]);

    get(route('grp.json.stock_family.time_series_organisations', ['stockFamily' => $stockFamily->id, 'record' => $recordId]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.organisation_id', $this->organisation->id)
        ->assertJsonPath('data.0.sales_grp_currency_external', 12.5)
        ->assertJsonPath('data.0.customers_invoiced', 1);

    get(route('grp.json.stock_family.time_series_organisations', ['stockFamily' => $stockFamily->id, 'record' => 0]))
        ->assertNotFound();
});

test("UI Show Stocks sales and history tabs render their tables", function () {
    [$stock] = createStocks($this->group);

    $timeSeriesId = DB::table('stock_time_series')->where('stock_id', $stock->id)->where('frequency', 'monthly')->value('id')
        ?? DB::table('stock_time_series')->insertGetId([
            'stock_id'   => $stock->id,
            'frequency'  => 'monthly',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    DB::table('stock_time_series_records')->insert([
        'stock_time_series_id'        => $timeSeriesId,
        'frequency'                   => 'M',
        'sales_grp_currency_external' => 123,
        'customers_invoiced'          => 2,
        'from'                        => now()->startOfMonth(),
        'to'                          => now()->endOfMonth(),
        'created_at'                  => now(),
        'updated_at'                  => now(),
    ]);

    get(route('grp.goods.stocks.show', ['stock' => $stock->slug, 'tab' => \App\Enums\UI\SupplyChain\StockTabsEnum::SALES->value]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/Stock')
            ->where('sales.data.0.sales_grp_currency_external', 123)
            ->where('sales.data.0.customers_invoiced', 2)
            ->where('sales.data.0.currency_code', $stock->group->currency->code));

    get(route('grp.goods.stocks.show', ['stock' => $stock->slug, 'tab' => \App\Enums\UI\SupplyChain\StockTabsEnum::HISTORY->value]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/Stock')
            ->has('history.data'));
});

test("UI Index Stocks", function () {
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.goods.stocks.index")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Goods/Stocks")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has("pageHead");
    });
});

test("UI Show Stocks", function () {
    $stock    = Stock::first();
    $response = get(
        route("grp.goods.stocks.show", [$stock->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($stock) {
        $page
            ->component("Goods/Stock")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $stock->code)->etc()
            )
            ->has("tabs")
            ->has("showcase.trade_units", $stock->tradeUnits()->count())
            ->where("showcase.currency_code", $stock->group->currency->code)
            ->has("showcase.sales_data.yearly_sales")
            ->has("showcase.sales_data.quarterly_sales")
            ->has("showcase.org_stocks.items", $stock->orgStocks()->count())
            ->has("showcase.org_stocks.summary", 3);
    });
});

test("UI Show Stocks sales analysis tab", function () {
    $stock = Stock::first();

    $response = get(route('grp.goods.stocks.show', [
        'stock'       => $stock->slug,
        'tab'         => \App\Enums\UI\SupplyChain\StockTabsEnum::SALES_ANALYSIS->value,
        'from'        => '2026-01-01',
        'to'          => '2026-03-31',
        'compareFrom' => '2025-01-01',
        'compareTo'   => '2025-03-31',
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/Stock')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->has('sales_analysis.filters.organisations')
            );
    });

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forStock($stock));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown']);
});

test("UI show stock navigation follows the bucket and sort", function () {
    $this->withoutExceptionHandling();

    $makeStock = function (string $code, StockStateEnum $state) {
        $stock = StoreStock::make()->action(
            $this->group,
            array_merge(Stock::factory()->definition(), ['code' => $code])
        );
        $stock->update(['state' => $state]);

        return $stock->refresh();
    };

    $first        = $makeStock('NAVSKOA', StockStateEnum::ACTIVE);
    $discontinued = $makeStock('NAVSKOB', StockStateEnum::DISCONTINUED);
    $middle       = $makeStock('NAVSKOC', StockStateEnum::ACTIVE);
    $last         = $makeStock('NAVSKOD', StockStateEnum::ACTIVE);

    get(route("grp.goods.stocks.active_stocks.show", [$middle->slug]))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $first->name)
            ->where('navigation.next.label', $last->name)
            ->etc()
    );

    get(route("grp.goods.stocks.active_stocks.show", [$middle->slug]).'?bucket_sort=-code')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $last->name)
            ->where('navigation.next.label', $first->name)
            ->etc()
    );

    expect($discontinued->state)->toBe(StockStateEnum::DISCONTINUED);
});

test("UI Index Trade Units", function () {
    $response = get(
        route("grp.trade_units.units.index")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Goods/TradeUnits")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has("pageHead");

    });
});

test("UI Index Orphan Trade Units", function () {
    $response = get(
        route("grp.trade_units.units.orphan")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Goods/TradeUnits")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has("pageHead");

    });
});

test("UI Show TradeUnit", function () {
    $this->withoutExceptionHandling();
    $tradeUnit = TradeUnit::first();
    if (!$tradeUnit) {
        $tradeUnit = TradeUnit::factory()->create([
            'group_id' => $this->group->id,
            'code'     => 'TU-'.uniqid(),
            'name'     => 'Sample TU',
        ]);
    }
    if (!$tradeUnit->stats) {
        $tradeUnit->stats()->create();
    }
    $response = get(
        route("grp.trade_units.units.show", [$tradeUnit->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($tradeUnit) {
        $page
            ->component("Goods/TradeUnit")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $tradeUnit->code)->etc()
            )
            ->has("tabs");
    });
});

test("UI Show TradeUnit sales analysis tab", function () {
    $tradeUnit = TradeUnit::first();
    if (!$tradeUnit) {
        $tradeUnit = TradeUnit::factory()->create([
            'group_id' => $this->group->id,
            'code'     => 'TU-'.uniqid(),
            'name'     => 'Sample TU',
        ]);
    }
    if (!$tradeUnit->stats) {
        $tradeUnit->stats()->create();
    }

    $response = get(route('grp.trade_units.units.show', [
        'tradeUnit'   => $tradeUnit->slug,
        'tab'         => \App\Enums\UI\SupplyChain\TradeUnitTabsEnum::SALES_ANALYSIS->value,
        'from'        => '2026-01-01',
        'to'          => '2026-03-31',
        'compareFrom' => '2025-01-01',
        'compareTo'   => '2025-03-31',
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/TradeUnit')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->has('sales_analysis.filters.organisations')
            );
    });

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forTradeUnit($tradeUnit));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown']);
});

test("UI show trade unit navigation stays in the bucket and the group", function () {
    $this->withoutExceptionHandling();

    $makeTradeUnit = function (string $code, TradeUnitStatusEnum $status, $group) {
        $tradeUnit = TradeUnit::factory()->create([
            'group_id' => $group->id,
            'code'     => $code,
            'name'     => $code.' name',
            'status'   => $status,
        ]);

        return $tradeUnit;
    };

    $first        = $makeTradeUnit('NAVTUA', TradeUnitStatusEnum::ACTIVE, $this->group);
    $discontinued = $makeTradeUnit('NAVTUB', TradeUnitStatusEnum::DISCONTINUED, $this->group);
    $middle       = $makeTradeUnit('NAVTUC', TradeUnitStatusEnum::ACTIVE, $this->group);
    $last         = $makeTradeUnit('NAVTUD', TradeUnitStatusEnum::ACTIVE, $this->group);

    $otherGroup = \App\Actions\SysAdmin\Group\StoreGroup::make()->action(\App\Models\SysAdmin\Group::factory()->definition());
    $makeTradeUnit('NAVTUB2', TradeUnitStatusEnum::ACTIVE, $otherGroup);

    get(route("grp.trade_units.units.show", [$middle->slug]).'?bucket=active')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $first->name)
            ->where('navigation.next.label', $last->name)
            ->etc()
    );

    expect($discontinued->status)->toBe(TradeUnitStatusEnum::DISCONTINUED);
});

test("UI Edit Trade Unit", function () {
    $tradeUnit = TradeUnit::first();
    if (!$tradeUnit) {
        $tradeUnit = TradeUnit::factory()->create([
            'group_id' => $this->group->id,
            'code'     => 'TU-'.uniqid(),
            'name'     => 'Sample TU',
        ]);
    }
    $response = get(
        route("grp.trade_units.units.edit", [$tradeUnit->slug])
    );

    $response->assertInertia(function (AssertableInertia $page) use ($tradeUnit) {
        $page
            ->component("EditModel")
            ->has("breadcrumbs", 3)
            ->has("title")
            ->has("navigation")
            ->has(
                "formData",
                fn ($page) => $page->where("args", [
                    'updateRoute' => [
                        'name'       => 'grp.models.trade-unit.update',
                        'parameters' => $tradeUnit->id,
                    ],
                ])->etc()
            )
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $tradeUnit->name)->etc()
            )
            ->where("formData.blueprint", function ($blueprint) {
                $languagesField = collect($blueprint)->pluck('fields.languages')->filter()->first();

                expect($languagesField['labelProp'])->toBe('label')
                    ->and($languagesField['options'])->not->toBeEmpty();

                foreach ($languagesField['options'] as $language) {
                    expect($language['label'])->toBe('('.strtoupper($language['code']).') '.$language['name']);
                }

                $nameTranslationsField = collect($blueprint)->pluck('fields.name_i8n')->filter()->first();
                expect($nameTranslationsField['type'])->toBe('input_translation_use_option');

                return true;
            });
    });

    $tradeUnit = UpdateTradeUnit::make()->action($tradeUnit, ['name_i8n' => ['es' => 'Camiseta', 'sk' => 'Tričko']]);
    expect($tradeUnit->refresh()->getTranslations('name_i8n'))->toMatchArray(['es' => 'Camiseta', 'sk' => 'Tričko']);
});

test("UI Show Trade Units Dashboard", function () {
    $response = get(
        route("grp.trade_units.dashboard")
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Goods/GoodsDashboard")
            ->has("breadcrumbs", 2)
            ->has("title")
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'Trade Units Dashboard')->etc()
            );
    });
});

test("UI Create Stock in Group", function () {
    $response = get(
        route("grp.goods.stocks.create")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("CreateModel")
            ->where("title", "New stock")
            ->has("breadcrumbs", 4)
            ->has('icon')
            ->has('formData', fn (AssertableInertia $page) => $page->where("route", [
                'name'       => 'grp.models.stock.store',
                'parameters' => []
            ])->etc())
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'New SKO')->etc()
            );
    });
});

test('UI create stock form posts units and trade unit description', function () {
    $response = get(route('grp.goods.stocks.create'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->where('formData.blueprint.0.fields.units.value', 1)
            ->where('formData.blueprint.0.fields', fn ($fields) => collect($fields)->keys()->all() === ['code', 'name', 'units', 'trade_unit.description']);
    });

    $code = 'UIST-'.Str::upper(Str::random(6));

    $this->postJson(route('grp.models.stock.store'), [
        'code'                   => $code,
        'name'                   => 'UI stock',
        'units'                  => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors(['trade_unit.description']);

    $this->postJson(route('grp.models.stock.store'), [
        'code'                   => $code,
        'name'                   => 'UI stock',
        'units'                  => 6,
        'trade_unit.description' => 'UI stock trade unit',
    ])->assertRedirect();

    $stock = Stock::where('code', $code)->firstOrFail();
    expect($stock->tradeUnits)->toHaveCount(1)
        ->and($stock->tradeUnits->first()->description)->toBe('UI stock trade unit')
        ->and((float) $stock->tradeUnits->first()->pivot->quantity)->toBe(6.0);
});

test('UI index goods ingredients', function () {
    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.goods.ingredients.index'
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/Ingredients')
            ->where('title', 'Ingredients')
            ->has('breadcrumbs', 3)
            ->has('data')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Ingredients')
                    ->etc()
            );
    });
});

test('UI show goods ingredients', function (Ingredient $ingredient) {
    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.goods.ingredients.show',
            [
                $ingredient->slug
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($ingredient) {
        $page
            ->component('Goods/Ingredient')
            ->where('title', 'Ingredient')
            ->has('breadcrumbs', 3)
            ->has('tabs')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $ingredient->name)
                    ->etc()
            );
    });
})->depends('store ingredient');

test("UI Edit Stock in Group", function () {
    $stock    = Stock::first();
    $response = get(
        route("grp.goods.stocks.edit", [$stock->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($stock) {
        $page
            ->component("EditModel")
            ->where("title", "sku")
            ->has("breadcrumbs", 3)
            ->has('navigation')
            ->has('formData', fn (AssertableInertia $page) => $page->where("args", [
                'updateRoute' => [
                    'name'       => 'grp.models.stock.update',
                    'parameters' => $stock->id
                ],
            ])->etc())
            ->has('formData.blueprint.1.fields.composition.route')
            ->where('formData.blueprint.0.fields.is_cosmetic.value', false)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $stock->name)->etc()
            );
    });
});

test('a group stock can be marked as cosmetic', function () {
    $stock = Stock::first();

    \Pest\Laravel\patchJson(route('grp.models.stock.update', [$stock->id]), ['is_cosmetic' => true])->assertOk();
    expect($stock->refresh()->is_cosmetic)->toBeTrue();

    \Pest\Laravel\patchJson(route('grp.models.stock.update', [$stock->id]), ['is_cosmetic' => false])->assertOk();
    expect($stock->refresh()->is_cosmetic)->toBeFalse();
});

test('stocks with a CPNP numbered trade unit are marked as cosmetic', function () {
    Stock::query()->update(['is_cosmetic' => false]);
    [$cosmetic, $other] = createStocks($this->group);
    $cosmetic->tradeUnits()->first()->update(['cpnp_number' => 'CPNP-1234']);
    $other->tradeUnits()->update(['cpnp_number' => null]);

    $this->artisan('stocks:mark_cosmetic_from_cpnp')->assertSuccessful();
    expect($cosmetic->refresh()->is_cosmetic)->toBeFalse();

    $this->artisan('stocks:mark_cosmetic_from_cpnp --apply')->assertSuccessful();
    expect($cosmetic->refresh()->is_cosmetic)->toBeTrue()
        ->and($other->refresh()->is_cosmetic)->toBeFalse();

    $other->update(['is_cosmetic' => true]);
    $this->artisan('stocks:mark_cosmetic_from_cpnp --apply')->assertSuccessful();
    expect($other->refresh()->is_cosmetic)->toBeTrue();
});

test('setting or clearing a trade unit CPNP number follows on its stocks cosmetic flag', function () {
    [$stock] = createStocks($this->group);
    $tradeUnit = $stock->tradeUnits()->first();
    $stock->update(['is_cosmetic' => false]);

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['cpnp_number' => 'CPNP-9876']);
    expect($stock->refresh()->is_cosmetic)->toBeTrue();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit->refresh(), ['cpnp_number' => null]);
    expect($stock->refresh()->is_cosmetic)->toBeFalse();
});

test('a stock is GB-origin while one of its trade units is made in GB', function () {
    [$stock] = createStocks($this->group);
    $tradeUnit = $stock->tradeUnits()->first();
    $gb        = \App\Models\Helpers\Country::where('code', 'GB')->firstOrFail();
    $other     = \App\Models\Helpers\Country::where('code', '!=', 'GB')->firstOrFail();
    $stock->update(['is_gb_origin' => false]);

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['origin_country_id' => $gb->id]);
    expect($stock->refresh()->is_gb_origin)->toBeTrue();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit->refresh(), ['origin_country_id' => $other->id]);
    expect($stock->refresh()->is_gb_origin)->toBeFalse();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit->refresh(), ['origin_country_id' => $gb->id]);
    expect($stock->refresh()->is_gb_origin)->toBeTrue();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit->refresh(), ['origin_country_id' => null]);
    expect($stock->refresh()->is_gb_origin)->toBeFalse();
});

test("UI Create Stock in Stock Family Group", function () {
    $stockFamily = StockFamily::first();
    $response    = get(
        route("grp.goods.stock-families.show.stocks.create", [$stockFamily->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($stockFamily) {
        $page
            ->component("CreateModel")
            ->where("title", "New stock")
            ->has("breadcrumbs", 5)
            ->has('icon')
            ->has('formData', fn (AssertableInertia $page) => $page->where("route", [
                'name'       => 'grp.models.stock-family.stock.store',
                'parameters' => [
                    'stockFamily' => $stockFamily->id
                ]
            ])->etc())
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'New SKO')->etc()
            );
    });
});


test('Hydrate stocks', function () {
    HydrateStocks::run(Stock::first());
    $this->artisan('hydrate:stocks')->assertSuccessful();
});

test('Hydrate stock families', function () {
    HydrateStockFamily::run(StockFamily::first());
    $this->artisan('hydrate:stock_families')->assertSuccessful();
});

test('Hydrate trade units', function () {
    HydrateTradeUnits::run(TradeUnit::first());
    $this->artisan('hydrate:trade_units')->assertSuccessful();
});


test('goods hydrator', function () {
    $this->artisan('hydrate -s goods')->assertExitCode(0);
});


test('store trade unit family action creates model and stats', function () {
    $group = createGroup();

    $family = StoreTradeUnitFamily::make()->action($group, [
        'code' => 'TUF-'.uniqid(),
        'name' => 'Test Trade Unit Family',
    ]);

    expect($family)->toBeInstanceOf(TradeUnitFamilyModel::class)
        ->and($family->stats()->exists())->toBeTrue();
});

test('store trade unit family validation rejects reserved codes', function () {
    $group = createGroup();

    StoreTradeUnitFamily::make()->action($group, [
        'code' => 'ok-'.uniqid(),
        'name' => 'OK',
    ]);

    StoreTradeUnitFamily::make()->action($group, [
        'code' => 'upload-'.uniqid(),
        'name' => 'OK2',
    ]);

    StoreTradeUnitFamily::make()->action($group, [
        'code' => 'export-'.uniqid(),
        'name' => 'OK3',
    ]);

    StoreTradeUnitFamily::make()->action($group, [
        'code' => 'CREATE-'.uniqid(),
        'name' => 'OK4',
    ]);

    StoreTradeUnitFamily::make()->action($group, [
        'code' => 'create',
        'name' => 'Should fail',
    ]);
})->throws(ValidationException::class);

test('store trade unit family enforces unique code per group', function () {
    $groupA = createGroup();
    $groupB = createGroup();

    $code = 'TUF-'.uniqid();

    StoreTradeUnitFamily::make()->action($groupA, [
        'code' => $code,
        'name' => 'Fam A1',
    ]);

    StoreTradeUnitFamily::make()->action($groupB, [
        'code' => $code,
        'name' => 'Fam B1',
    ]);

    StoreTradeUnitFamily::make()->action($groupA, [
        'code' => $code,
        'name' => 'Fam A2 should fail',
    ]);
})->throws(ValidationException::class);

test('UI Show Trade Unit Family page loads', function () {
    $group = createGroup();

    $family = StoreTradeUnitFamily::make()->action($group, [
        'code' => 'TUF-'.uniqid(),
        'name' => 'Shown Family',
    ]);

    $response = get(route('grp.trade_units.families.show', [$family->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($family) {
        $page
            ->component('Goods/TradeUnitFamily')
            ->where('title', __('Trade Unit Family').' '.$family->code)
            ->has('breadcrumbs')
            ->has('pageHead', function (AssertableInertia $head) use ($family) {
                $head->where('title', $family->code)
                    ->where('model', __('Trade Unit Family'))
                    ->has('actions', 1)
                    ->where('actions.0.style', 'edit')
                    ->etc();
            })
            ->has('tabs.current');
    });
});

test('UI Show Trade Unit Family page loads from goods and masters routes with previous and next', function (string $routeName) {
    $group = createGroup();

    $first = StoreTradeUnitFamily::make()->action($group, [
        'code' => 'TUF-A-'.uniqid(),
        'name' => 'First Family',
    ]);
    $second = StoreTradeUnitFamily::make()->action($group, [
        'code' => 'TUF-B-'.uniqid(),
        'name' => 'Second Family',
    ]);

    get(route($routeName, [$second->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/TradeUnitFamily')
            ->where('navigation.previous.route.name', $routeName));
})->with(['grp.goods.trade-unit-families.show', 'grp.masters.trade-unit-families.show']);

test('UI Show Trade Unit Family sales analysis tab', function () {
    $group = createGroup();

    $family = StoreTradeUnitFamily::make()->action($group, [
        'code' => 'TUF-'.uniqid(),
        'name' => 'Sales Analysis Family',
    ]);

    $response = get(route('grp.trade_units.families.show', [
        'tradeUnitFamily' => $family->slug,
        'tab'             => \App\Enums\UI\SupplyChain\TradeUnitFamilyTabsEnum::SALES_ANALYSIS->value,
        'from'            => '2026-01-01',
        'to'              => '2026-03-31',
        'compareFrom'     => '2025-01-01',
        'compareTo'       => '2025-03-31',
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/TradeUnitFamily')
            ->missing('sales_analysis')
            ->loadDeferredProps(
                'sales_analysis',
                fn (AssertableInertia $reload) => $reload
                ->where('sales_analysis.period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
                ->where('sales_analysis.frequency', 'daily')
                ->has('sales_analysis.breakdown')
                ->has('sales_analysis.stock_outs')
                ->has('sales_analysis.events')
                ->has('sales_analysis.filters.organisations')
                ->has('sales_analysis.monthly_sales', 3)
                ->where('sales_analysis.monthly_sales.0.month', '2026-01-01')
                ->where('sales_analysis.monthly_sales.0.is_partial', false)
                ->where('sales_analysis.monthly_sales.2.to', '2026-03-31')
                ->where('sales_analysis.monthly_sales.2.previous_month', '2025-03-01')
            );
    });

    $partial = GetSalesAnalysis::run(SalesAnalysisScope::forTradeUnitFamily($family), [
        'from'        => '2021-09-27',
        'to'          => '2021-11-15',
        'compareFrom' => '2016-09-27',
        'compareTo'   => '2016-11-15',
    ])['monthly_sales'];

    expect($partial)->toHaveCount(3)
        ->and($partial[0])->toMatchArray(['month' => '2021-09-01', 'from' => '2021-09-27', 'is_partial' => true, 'previous_month' => '2016-09-01'])
        ->and($partial[1]['is_partial'])->toBeFalse()
        ->and($partial[2])->toMatchArray(['to' => '2021-11-15', 'is_partial' => true]);

    $teaser = GetSalesAnalysis::make()->teaser(SalesAnalysisScope::forTradeUnitFamily($family));

    expect($teaser)->toHaveKeys(['period', 'compare_period', 'sales', 'compare_sales', 'totals', 'shops', 'breakdown']);
});

test('UI Edit Trade Unit Family page loads', function () {
    $group = createGroup();

    $family = StoreTradeUnitFamily::make()->action($group, [
        'code' => 'TUF-'.uniqid(),
        'name' => 'Editable Family',
    ]);

    $response = get(route('grp.trade_units.families.edit', [$family->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($family) {
        $page
            ->component('EditModel')
            ->has('breadcrumbs')
            ->has('pageHead', function (AssertableInertia $head) {
                $head->where('title', __('Edit trade unit family'))
                    ->has('actions', 1)
                    ->where('actions.0.style', 'cancel')
                    ->etc();
            })
            ->has('formData', function (AssertableInertia $form) use ($family) {
                $form->has('blueprint')
                    ->where('args.updateRoute.name', 'grp.models.trade_unit_family.update')
                    ->where('args.updateRoute.parameters.tradeUnitFamily', $family->id)
                    ->etc();
            });
    });
});

test('UI Create Trade Unit Family page loads', function () {
    $response = get(route('grp.trade_units.families.create'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->where('title', __('New Trade Unit Family'))
            ->has('breadcrumbs')
            ->has('pageHead', function (AssertableInertia $head) {
                $head->where('title', __('New trade family'))
                    ->has('actions', 1)
                    ->where('actions.0.style', 'cancel')
                    ->etc();
            })
            ->has('formData', function (AssertableInertia $form) {
                $form->where('route.name', 'grp.models.trade_unit_family.store')
                    ->has('blueprint')
                    ->etc();
            });
    });
});

test('UI index trade unit families page loads', function () {
    $response = get(route('grp.trade_units.families.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/TradeUnitsFamilies')
            ->where('title', __('Trade Unit Families'))
            ->has('breadcrumbs');

    });
});

test('index trade unit families tableStructure returns closure', function () {
    $closure = IndexTradeUnitFamilies::make()->tableStructure($this->group);
    expect($closure)->toBeInstanceOf(Closure::class);
});

test('update trade unit family updates name and description', function () {
    $group = createGroup();

    $family = StoreTradeUnitFamily::make()->action($group, [
        'code'        => 'TUF-'.uniqid(),
        'name'        => 'Original Name',
        'description' => 'Original Description',
    ]);

    $updated = UpdateTradeUnitFamily::make()->handle($family, [
        'name'        => 'Updated Name',
        'description' => 'Updated Description',
    ]);

    expect($updated->fresh()->name)->toBe('Updated Name')
        ->and($updated->fresh()->description)->toBe('Updated Description');
});

test('update trade unit family allows null description', function () {
    $group = createGroup();

    $family = StoreTradeUnitFamily::make()->action($group, [
        'code'        => 'TUF-'.uniqid(),
        'name'        => 'With Desc',
        'description' => 'Some text',
    ]);

    $updated = UpdateTradeUnitFamily::make()->handle($family, [
        'description' => null,
    ]);

    expect($updated->fresh()->description)->toBeNull();
});

test('hydrate trade unit family trade units stats', function () {

    $family = StoreTradeUnitFamily::make()->action($this->group, [
        'code' => 'TUF001',
        'name' => 'Test Family',
    ]);

    TradeUnit::factory()->create([
        'group_id'             => $this->group->id,
        'trade_unit_family_id' => $family->id,
        'status'               => TradeUnitStatusEnum::IN_PROCESS,
    ]);

    TradeUnit::factory()->create([
        'group_id'             => $this->group->id,
        'trade_unit_family_id' => $family->id,
        'status'               => TradeUnitStatusEnum::IN_PROCESS,
    ]);

    TradeUnit::factory()->create([
        'group_id'             => $this->group->id,
        'trade_unit_family_id' => $family->id,
        'status'               => TradeUnitStatusEnum::ACTIVE,
    ]);

    TradeUnit::factory()->create([
        'group_id'             => $this->group->id,
        'trade_unit_family_id' => $family->id,
        'status'               => TradeUnitStatusEnum::DISCONTINUED,
    ]);

    TradeUnit::factory()->create([
        'group_id'             => $this->group->id,
        'trade_unit_family_id' => $family->id,
        'status'               => TradeUnitStatusEnum::ANOMALITY,
    ]);

    TradeUnitFamilyHydrateTradeUnits::run($family);

    $family->refresh();
    $stats = $family->stats;

    expect($stats)->not->toBeNull()
        ->and($stats->number_trade_units)->toBe(5)
        ->and($stats->number_trade_units_status_in_process)->toBe(2)
        ->and($stats->number_trade_units_status_active)->toBe(1)
        ->and($stats->number_trade_units_status_discontinued)->toBe(1)
        ->and($stats->number_trade_units_status_discontinuing)->toBe(0)
        ->and($stats->number_trade_units_status_anomality)->toBe(1);
});

test('UI Index Stock Families', function () {
    $response = get(
        route('grp.goods.stock-families.index')
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/StockFamilies')
            ->has('breadcrumbs')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $p) => $p
                    ->has('title')
                    ->has('icon')
                    ->has('subNavigation')
                    ->has('actions')
                    ->where('title', 'Master SKO Families')
                    ->etc()
            );
    });
});

test('UI Create Stock Family', function () {
    $response = get(
        route('grp.goods.stock-families.create')
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('breadcrumbs')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $p) => $p
                    ->where('title', 'New SKO family')
                    ->has('actions')
                    ->etc()
            )
            ->has(
                'formData',
                fn ($p) => $p
                    ->has('blueprint')
                    ->has('route')
                    ->where('route', [
                        'name' => 'grp.models.stock-family.store',
                    ])
                    ->etc()
            );
    });
});

test('stock and stock family indexes use time series aggregation', function () {
    request()->setRouteResolver(fn () => new \Illuminate\Routing\Route('GET', 'test', []));
    createStocks($this->group);

    $indexStocks = \App\Actions\Goods\Stock\UI\IndexStocks::make();
    $group       = $this->group;
    (function () use ($group) {
        $this->group = $group;
    })->call($indexStocks);

    expect($indexStocks->handle($this->group, bucket: 'all')->total())->toBeGreaterThanOrEqual(1)
        ->and(\App\Actions\Goods\StockFamily\UI\IndexStockFamilies::make()->handle($this->group, bucket: 'all')->total())->toBeGreaterThanOrEqual(0);
});

test('changing stock trade units recomputes packed_in on the stock and its org stocks', function () {
    $stocks   = createStocks($this->group);
    $stock    = $stocks[0];
    createOrgStocks($this->organisation, [$stock]);
    $tradeUnit = $stock->tradeUnits()->first();

    SyncStockTradeUnits::run($stock, [
        $tradeUnit->id => ['quantity' => 6]
    ]);

    $stock->refresh();
    $orgStock = $this->organisation->orgStocks()->where('stock_id', $stock->id)->first();

    expect($stock->packed_in)->toBe(6)
        ->and($orgStock->packed_in)->toBe(6)
        ->and((float) $orgStock->tradeUnits()->first()->pivot->quantity)->toBe(6.0);
});

test('warehouse packing can be edited per org stock from the master editor', function () {
    [, $product] = createProduct($this->shop);
    $stocks = createStocks($this->group);
    $stock  = $stocks[0];
    [$orgStock] = createOrgStocks($this->organisation, [$stock]);
    $tradeUnit = $stock->tradeUnits()->first();

    \Illuminate\Support\Facades\DB::table('product_has_org_stocks')->updateOrInsert(
        ['product_id' => $product->id, 'org_stock_id' => $orgStock->id],
        ['quantity' => 1]
    );
    expect($orgStock->products()->count())->toBeGreaterThanOrEqual(1);

    $response = \Pest\Laravel\patchJson(route('grp.models.org_stock.trade_units.update', [$orgStock->id]), [
        'trade_units' => [
            ['id' => $tradeUnit->id, 'quantity' => 12],
        ],
    ]);
    $response->assertOk();

    $orgStock->refresh();
    expect($orgStock->packed_in)->toBe(12)
        ->and((float) $orgStock->tradeUnits()->first()->pivot->quantity)->toBe(12.0);
});

test('UI Edit Stock Composition', function () {
    $stock    = Stock::first();
    $response = get(
        route('grp.goods.stocks.composition', [$stock->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($stock) {
        $page
            ->component('Goods/ProductComposition')
            ->has('breadcrumbs')
            ->has('formData.blueprint.0.fields.trade_units.productsContext')
            ->where('formData.args.updateRoute.name', 'grp.models.stock.update')
            ->has(
                'pageHead',
                fn (AssertableInertia $head) => $head->where('title', $stock->code)->etc()
            );
    });
});

test('UI Show Trade Unit composition tab', function () {
    $this->withoutExceptionHandling();
    createStocks($this->group);
    $tradeUnit = $this->group->tradeUnits()->first();

    $response = get(route('grp.goods.trade-units.show', [$tradeUnit->slug]).'?tab=composition');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/TradeUnit')
            ->where('tabs.current', 'composition')
            ->has('composition.stocks')
            ->has('composition.org_stocks')
            ->has('composition.master_products')
            ->has('composition.products');
    });
});

test('organisation tariff code override keeps the shared HS heading and changes only the national digits', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits->first();
    $otherOrg    = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Organisation::factory()->definition(), ['code' => 'ovr', 'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP])
    );

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['tariff_code' => '1234 56 7890']);
    $product->refresh();
    expect($product->tariff_code)->toBe('1234 56 7890');

    $override = \App\Actions\Goods\TradeUnit\SetTradeUnitTariffCodeOverride::make()->action($tradeUnit, $this->organisation, $this->user, [
        'national_extension' => '0011',
        'reason'             => 'UK tariff classifies this as a set',
    ]);
    $product->refresh();

    expect($override->approved_by_user_id)->toBe($this->user->id)
        ->and($override->approved_at)->not->toBeNull()
        ->and($tradeUnit->fresh()->getTariffCodeForOrganisation($this->organisation->id))->toBe('1234560011')
        ->and($tradeUnit->fresh()->getTariffCodeForOrganisation($otherOrg->id))->toBe('1234 56 7890')
        ->and($product->tariff_code)->toBe('1234560011');

    \App\Actions\Goods\TradeUnit\DeleteTradeUnitTariffCodeOverride::make()->action($tradeUnit, $this->organisation);
    $product->refresh();
    expect($product->tariff_code)->toBe('1234 56 7890')
        ->and($tradeUnit->fresh()->tariffCodeOverrides()->count())->toBe(0);
});

test('organisation tariff code override needs a shared 6-digit heading and 2-4 national digits', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits->first();
    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['tariff_code' => null]);

    expect(fn () => \App\Actions\Goods\TradeUnit\SetTradeUnitTariffCodeOverride::make()->action($tradeUnit, $this->organisation, $this->user, [
        'national_extension' => '0011',
        'reason'             => 'x',
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['tariff_code' => '1234567890']);
    expect(fn () => \App\Actions\Goods\TradeUnit\SetTradeUnitTariffCodeOverride::make()->action($tradeUnit, $this->organisation, $this->user, [
        'national_extension' => 'ab',
        'reason'             => 'x',
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('UI Show Trade Unit lists the tariff code per organisation', function () {
    $this->withoutExceptionHandling();
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits->first();

    $response = get(route('grp.goods.trade-units.show', [$tradeUnit->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/TradeUnit')
            ->has('showcase.properties.tariff_code_by_organisation.0', fn (AssertableInertia $row) => $row
                ->where('organisation_code', $this->organisation->code)
                ->has('update_route')
                ->etc());
    });
});

test('repair fills and overwrites trade unit tariff codes from the latest Aurora history audit', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits->first();
    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['tariff_code' => null]);
    $tradeUnit->update(['source_id' => $this->organisation->id.':1', 'status' => \App\Enums\Goods\TradeUnit\TradeUnitStatusEnum::ACTIVE]);

    $auditRow = fn (string $code, string $at) => [
        'tags'           => '["goods"]',
        'auditable_type' => 'TradeUnit',
        'auditable_id'   => $tradeUnit->id,
        'event'          => 'updated',
        'old_values'     => '{}',
        'new_values'     => json_encode(['tariff_code' => $code]),
        'created_at'     => $at,
        'updated_at'     => $at,
    ];
    \Illuminate\Support\Facades\DB::table('audits')->insert([$auditRow('1111110000', '2026-01-01'), $auditRow('2520100000', '2026-08-01')]);

    $repair = \App\Actions\Goods\TradeUnit\RepairTradeUnitTariffCodesFromAurora::make();

    $dryRun = $repair->handle();
    expect($dryRun)->toHaveCount(1)
        ->and($dryRun[0]['aurora'])->toBe('2520100000')
        ->and($dryRun[0]['action'])->toBe('fill')
        ->and($tradeUnit->fresh()->tariff_code)->toBeNull();

    $repair->handle(fix: true);
    expect($tradeUnit->fresh()->tariff_code)->toBe('2520100000');

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['tariff_code' => '2842908080']);
    expect($repair->handle())->toBeEmpty()
        ->and($repair->handle(overwrite: true)[0]['action'])->toBe('overwrite');

    $repair->handle(fix: true, overwrite: true);
    expect($tradeUnit->fresh()->tariff_code)->toBe('2520100000')
        ->and($product->fresh()->tariff_code)->toBe('2520100000');
});

test('fetching SKO tariff codes from Aurora fills the SKO and an empty trade unit code of the organisation that created it (HELP-4343)', function () {
    $tradeUnit = createTradeUnits($this->group)[0];
    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['tariff_code' => null]);
    $tradeUnit->update(['source_id' => $this->organisation->id.':72767']);
    $orgStock = createOrgStocks($this->organisation, createStocks($this->group))[0];
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);
    $orgStock->update(['source_id' => $this->organisation->id.':72767', 'tariff_code' => null]);

    $fetch = Mockery::mock(\App\Actions\Transfers\Aurora\FetchAuroraOrgStockTariffCodes::class)->makePartial();
    $fetch->shouldReceive('getAuroraPartTariffCodes')->andReturn(['72767' => '4823 9085 90']);

    expect(collect($fetch->handle($this->organisation))->pluck('target')->all())->toBe(['sko', 'trade unit'])
        ->and($orgStock->refresh()->tariff_code)->toBeNull();

    $fetch->handle($this->organisation, fix: true);
    expect($orgStock->refresh()->tariff_code)->toBe('4823908590')
        ->and($tradeUnit->refresh()->tariff_code)->toBe('4823908590')
        ->and($fetch->handle($this->organisation))->toBeEmpty();

    $orgStock->update(['tariff_code' => null]);
    $fetch = Mockery::mock(\App\Actions\Transfers\Aurora\FetchAuroraOrgStockTariffCodes::class)->makePartial();
    $fetch->shouldReceive('getAuroraPartTariffCodes')->andReturn(['72767' => "3307410000\u{00A0}"]);
    $fetch->handle($this->organisation, fix: true);
    expect($orgStock->refresh()->tariff_code)->toBe('3307410000');

    $orgStock->update(['tariff_code' => null]);
    $fetch = Mockery::mock(\App\Actions\Transfers\Aurora\FetchAuroraOrgStockTariffCodes::class)->makePartial();
    $fetch->shouldReceive('getAuroraPartTariffCodes')->andReturn(['72767' => '711620800000']);
    $fetch->handle($this->organisation, fix: true);
    expect($orgStock->refresh()->tariff_code)->toBe('711620800000');

    $orgStock->update(['tariff_code' => null]);
    $fetch = Mockery::mock(\App\Actions\Transfers\Aurora\FetchAuroraOrgStockTariffCodes::class)->makePartial();
    $fetch->shouldReceive('getAuroraPartTariffCodes')->andReturn(['72767' => '5055796597925']);
    $fetch->handle($this->organisation, fix: true);
    expect($orgStock->refresh()->tariff_code)->toBeNull();
});

test('tariff codes index lists rows and the export name is editable', function () {
    $tariffCode = \App\Models\Helpers\TariffCode::firstOrCreate(['hs_code' => '330741'], ['section' => 'VI', 'description' => 'Agarbatti and other odoriferous preparations which operate by burning', 'level' => 6]);

    get(route('grp.goods.tariff_codes.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Goods/TariffCodes')->has('data.data'));

    \Pest\Laravel\patch(route('grp.models.tariff_code.update', $tariffCode->id), ['name' => 'Incense'])->assertStatus(302);

    \App\Models\Helpers\TariffCode::firstOrCreate(['hs_code' => '3307410010'], ['section' => 'VI', 'description' => 'Agarbatti', 'level' => 10, 'parent_id' => $tariffCode->id, 'name' => 'Incense Sticks']);

    $fetch = \App\Actions\Transfers\Aurora\FetchAuroraTariffCodeNames::make();

    \Pest\Laravel\patch(route('grp.models.tariff_code.update', $tariffCode->id), ['name_sk' => 'Kadidlo', 'name_es' => 'Incienso'])->assertStatus(302);
    \Pest\Laravel\patch(route('grp.models.tariff_code.update', $tariffCode->id), ['name_es' => null])->assertStatus(302);

    expect($tariffCode->fresh()->name_i8n)->toBe(['sk' => 'Kadidlo'])
        ->and(\App\Models\Helpers\TariffCode::descriptionsFor('330741'))->toBe(['en' => 'Incense', 'sk' => 'Kadidlo', 'es' => 'Incense'])
        ->and(\App\Models\Helpers\TariffCode::updateOrCreate(['hs_code' => '531100'], ['section' => 'XI', 'level' => 6, 'description' => 'Woven fabrics of other vegetable textile fibres', 'description_i8n' => ['sk' => 'Tkaniny z ostatných rastlinných textilných vlákien']])->exists)->toBeTrue()
        ->and(\App\Models\Helpers\TariffCode::descriptionsFor('5311009090'))->toBe(['en' => 'Woven fabrics of other vegetable textile fibres', 'sk' => 'Tkaniny z ostatných rastlinných textilných vlákien', 'es' => 'Woven fabrics of other vegetable textile fibres'])
        ->and(\App\Models\Helpers\TariffCode::nameLocaleFor('en-gb'))->toBe('en')
        ->and(\App\Models\Helpers\TariffCode::nameLocaleFor('sk'))->toBe('sk');

    expect($tariffCode->fresh()->name)->toBe('Incense')
        ->and(\App\Models\Helpers\TariffCode::exportNameFor('3307 41 0099'))->toBe('Incense Sticks')
        ->and(\App\Models\Helpers\TariffCode::exportNameFor('3307490000'))->toBeNull()
        ->and(\App\Models\Helpers\TariffCode::exportNameFor('330741'))->toBe('Incense')
        ->and(\App\Models\Helpers\TariffCode::exportNameFor('9999999999'))->toBeNull()
        ->and($fetch->normaliseCode('902300000'))->toBe('0902300000')
        ->and($fetch->normaliseCode('9021000'))->toBe('09021000')
        ->and($fetch->normaliseCode('3406000000'))->toBe('3406000000');
});

describe('Product Command & Control extras', function () {
    beforeEach(function () {
        Cache::forget(ShowGoodsDashboard::cacheKey($this->group->id));
    });

    test('dashboard page carries period, rates, editable_organisations and can_change_group', function () {
        $response = get(route('grp.goods.dashboard'));

        $response->assertOk()->assertInertia(function (AssertableInertia $page) {
            $page
                ->component('Goods/ProductCommandControl')
                ->where('period', '90d')
                ->has('periods')
                ->loadDeferredProps(
                    'dashboard',
                    fn (AssertableInertia $reload) => $reload
                        ->has('rates')
                        ->has('editable_organisations')
                        ->has('can_change_group')
                );
        });
    });

    test('export streams a CSV with the expected header row', function () {
        $response = get(route('grp.goods.export'));

        $content   = $response->streamedContent();
        $firstLine = strtok($content, "\n");

        expect($response->headers->get('content-type'))->toContain('text/csv')
            ->and($firstLine)->toContain('Code')
            ->and($firstLine)->toContain('Group status');
    });

    test('product detail route returns the per organisation and status history structure', function () {
        [$stock] = createStocks($this->group);
        createOrgStocks($this->organisation, [$stock]);

        $response = get(route('grp.goods.products.show', ['stock' => $stock->slug]));

        $response->assertOk()->assertJsonStructure([
            'id', 'code', 'name', 'group_state', 'all_retired',
            'organisations' => [
                '*' => [
                    'organisation', 'name', 'on_hand', 'available', 'allocated', 'inbound',
                    'next_expected_at', 'inbound_lines', 'days_of_cover', 'state', 'differs_from_group', 'shops', 'monthly_sales',
                ],
            ],
            'status_history',
        ]);
    });

    test('ns, off, raw-material and retired conditions are classified correctly', function () {
        $family = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GDCCFAM']));

        $stockNs  = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE, 'code' => 'GDCC-NS']));
        $stockOff = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE, 'code' => 'GDCC-OFF']));
        $stockRaw = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE, 'code' => 'GDCC-RAW']));
        $stockRet = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE, 'code' => 'GDCC-RET']));

        DB::table('stocks')->whereIn('id', [$stockNs->id, $stockOff->id, $stockRaw->id, $stockRet->id])->update(['stock_family_id' => $family->id]);

        [$orgStockNs, $orgStockOff, $orgStockRaw, $orgStockRet] = createOrgStocks($this->organisation, [$stockNs, $stockOff, $stockRaw, $stockRet]);

        $orgStockNs->update(['quantity_available' => 0, 'quantity_in_locations' => 0, 'is_on_demand' => false]);
        $orgStockOff->update(['quantity_available' => 10, 'quantity_in_locations' => 10, 'is_on_demand' => false]);
        $orgStockRaw->update(['quantity_available' => 10, 'quantity_in_locations' => 10, 'is_on_demand' => false]);
        $orgStockRet->update(['state' => OrgStockStateEnum::DISCONTINUED]);

        $productionId = DB::table('productions')->insertGetId([
            'group_id'        => $this->group->id,
            'organisation_id' => $this->organisation->id,
            'slug'            => 'gdcc-test-production',
            'code'            => 'GDCCPROD',
            'name'            => 'GDCC test production',
            'settings'        => '{}',
            'data'            => '{}',
            'sources'         => '{}',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        DB::table('raw_materials')->insert([
            'group_id'        => $this->group->id,
            'organisation_id' => $this->organisation->id,
            'slug'            => 'gdcc-test-raw-material',
            'type'            => 'ingredient',
            'production_id'   => $productionId,
            'org_stock_id'    => $orgStockRaw->id,
            'code'            => 'GDCCRAW',
            'description'     => 'GDCC test raw material',
            'unit_cost'       => 1,
            'data'            => '{}',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        Cache::forget(ShowGoodsDashboard::cacheKey($this->group->id));

        $familyResult = ShowGoodsDashboard::make()->forGroup($this->group)->handle(['family' => 'GDCCFAM']);
        $familyRows   = collect($familyResult['rows'])->keyBy('code');

        expect($familyRows->get('GDCC-NS')['organisations'][$this->organisation->code]['condition'])->toBe('ns')
            ->and($familyRows->get('GDCC-OFF')['organisations'][$this->organisation->code]['condition'])->toBe('off')
            ->and($familyRows->get('GDCC-RAW')['organisations'][$this->organisation->code]['condition'])->not->toBe('off')
            ->and($familyRows->has('GDCC-RET'))->toBeFalse();

        $retiredResult = ShowGoodsDashboard::make()->forGroup($this->group)->handle(['family' => 'GDCCFAM', 'state' => OrgStockStateEnum::DISCONTINUED->value]);
        $retiredRows   = collect($retiredResult['rows'])->keyBy('code');

        expect($retiredRows->get('GDCC-RET')['organisations'][$this->organisation->code]['condition'])->toBe('ret')
            ->and($retiredRows->get('GDCC-RET')['all_retired'])->toBeTrue();

        $searchResult = ShowGoodsDashboard::make()->forGroup($this->group)->handle(['family' => 'GDCCFAM', 'search' => 'GDCC-RET']);

        expect(collect($searchResult['rows'])->pluck('code'))->toContain('GDCC-RET');
    });

    test('a visit never rebuilds an old copy itself, and a status change recomputes only that stock', function () {
        $stock      = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE, 'code' => 'GDCC-WARM']));
        [$orgStock] = createOrgStocks($this->organisation, [$stock]);
        $orgStock->update(['quantity_available' => 0, 'quantity_in_locations' => 0, 'is_on_demand' => false]);

        $dashboard = fn (array $filters = []) => ShowGoodsDashboard::make()->forGroup($this->group)->handle(array_merge(['search' => 'GDCC-WARM'], $filters));
        $warmRow   = fn (array $result) => collect($result['rows'])->firstWhere('code', 'GDCC-WARM');

        $builtAt = $dashboard()['built_at'];

        Queue::fake();
        $this->travel(ShowGoodsDashboard::CACHE_MINUTES + 1)->minutes();

        expect($dashboard()['built_at'])->toBe($builtAt);
        WarmGoodsDashboard::assertPushed(1);

        DiscontinueOrgStocks::make()->action($this->organisation, [
            'org_stock_ids' => [$orgStock->id],
            'state'         => OrgStockStateEnum::DISCONTINUED->value,
            'scope'         => 'organisation',
            'reason'        => 'Supplier stopped making it',
        ]);

        $afterChange = $dashboard(['period' => 'year']);
        expect($afterChange['built_at'])->toBe($builtAt)
            ->and($warmRow($afterChange)['all_retired'])->toBeTrue()
            ->and($warmRow($afterChange)['organisations'][$this->organisation->code]['condition'])->toBe('ret')
            ->and(collect($dashboard(['search' => null])['rows'])->pluck('code'))->not->toContain('GDCC-WARM');

        WarmGoodsDashboard::run($this->group->id);
        $rebuilt = $dashboard(['period' => 'year']);

        expect($rebuilt['built_at'])->not->toBe($builtAt)
            ->and($warmRow($rebuilt))->toBe($warmRow($afterChange))
            ->and($rebuilt['families'])->toBe($afterChange['families'])
            ->and($rebuilt['supplier_countries'])->toBe($afterChange['supplier_countries']);

        Cache::forget(ShowGoodsDashboard::cacheKey($this->group->id, 'year:retired'));

        expect($warmRow($dashboard(['period' => 'year'])))->toBe($warmRow($afterChange));

        $this->travelBack();
    });
});

describe('Product analysis view', function () {
    beforeEach(function () {
        Cache::forget(ShowGoodsDashboard::cacheKey($this->group->id));
        foreach (['month', 'quarter', 'year'] as $granularity) {
            Cache::forget(ShowGoodsAnalysis::cacheKey($this->group->id, $granularity));
        }
    });

    test('page renders with the expected props for each granularity', function (string $granularity) {
        $response = get(route('grp.goods.analysis', ['granularity' => $granularity]));

        $response->assertOk()->assertInertia(function (AssertableInertia $page) use ($granularity) {
            $page
                ->component('Goods/ProductAnalysis')
                ->has('breadcrumbs')
                ->where('granularity', $granularity)
                ->missing('summary')
                ->missing('series')
                ->loadDeferredProps(
                    'analysis',
                    fn (AssertableInertia $reload) => $reload
                        ->has('summary')
                        ->has('series')
                        ->has('families_table')
                        ->has('organisations_table')
                        ->has('products_table')
                        ->has('stock_trend')
                        ->has('exceptions')
                        ->has('urgent_actions')
                        ->has('promotion_candidates')
                        ->has('status_history')
                        ->has('inbound')
                );
        });
    })->with(['month', 'quarter', 'year']);

    test('filters are echoed back', function () {
        $family = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GAFAM']));

        $response = get(route('grp.goods.analysis', [
            'organisation' => $this->organisation->code,
            'family'       => $family->code,
            'search'       => 'gizmo',
            'granularity'  => 'quarter',
        ]));

        $response->assertOk()->assertInertia(function (AssertableInertia $page) use ($family) {
            $page
                ->where('filters.organisation', $this->organisation->code)
                ->where('filters.family', $family->code)
                ->where('filters.search', 'gizmo')
                ->where('filters.granularity', 'quarter');
        });
    });

    test('comparisons compute current vs previous vs last year correctly on fixture time series records', function () {
        [$stock] = createStocks($this->group);
        [$orgStock] = createOrgStocks($this->organisation, [$stock]);

        $timeSeriesId = DB::table('org_stock_time_series')->insertGetId([
            'org_stock_id' => $orgStock->id,
            'frequency'    => 'monthly',
            'from'         => now()->subYears(2)->startOfYear(),
            'to'           => now(),
            'data'         => '{}',
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $currentFrom  = now()->startOfMonth();
        $previousFrom = now()->copy()->subMonthNoOverflow()->startOfMonth();
        $lastYearFrom = now()->copy()->subYearNoOverflow()->startOfMonth();

        foreach ([[$currentFrom, 100], [$previousFrom, 40], [$lastYearFrom, 25]] as [$from, $sales]) {
            DB::table('org_stock_time_series_records')->insert([
                'org_stock_time_series_id'    => $timeSeriesId,
                'frequency'                   => 'M',
                'sales_grp_currency_external' => $sales,
                'from'                        => $from,
                'to'                          => $from->copy()->endOfMonth(),
                'created_at'                  => now(),
                'updated_at'                  => now(),
            ]);
        }

        $result = ShowGoodsAnalysis::make()->forGroup($this->group)->handle(['granularity' => 'month', 'search' => $stock->code]);

        expect($result['summary']['current'])->toBe(100.0)
            ->and($result['summary']['previous'])->toBe(40.0)
            ->and($result['summary']['last_year'])->toBe(25.0)
            ->and($result['summary']['change_vs_previous'])->toBe(150.0)
            ->and($result['summary']['change_vs_last_year'])->toBe(300.0)
            ->and($result['product'])->not->toBeNull()
            ->and($result['product']['code'])->toBe($stock->code);
    });

    test('promotion candidates and urgent actions come from the command view dataset', function () {
        $family = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GAPROMO']));

        $stockSell = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE, 'code' => 'GA-SELL']));
        $stockOff  = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE, 'code' => 'GA-OFF']));

        DB::table('stocks')->whereIn('id', [$stockSell->id, $stockOff->id])->update(['stock_family_id' => $family->id]);

        [$orgStockSell, $orgStockOff] = createOrgStocks($this->organisation, [$stockSell, $stockOff]);

        $orgStockSell->update(['state' => OrgStockStateEnum::DISCONTINUING, 'quantity_available' => 5, 'quantity_in_locations' => 5]);
        $orgStockOff->update(['quantity_available' => 10, 'quantity_in_locations' => 10, 'is_on_demand' => false]);

        Cache::forget(ShowGoodsDashboard::cacheKey($this->group->id));
        Cache::forget(ShowGoodsAnalysis::cacheKey($this->group->id, 'month'));

        $result = ShowGoodsAnalysis::make()->forGroup($this->group)->handle(['family' => $family->code]);

        expect(collect($result['promotion_candidates'])->pluck('code'))->toContain('GA-SELL')
            ->and(collect($result['urgent_actions']['offline_with_stock'])->pluck('code'))->toContain('GA-OFF')
            ->and(collect($result['exceptions']['offline'])->pluck('code'))->toContain('GA-OFF')
            ->and(collect($result['promotion_candidates'])->firstWhere('code', 'GA-SELL')['slug'])->toBe($stockSell->slug)
            ->and(collect($result['exceptions']['offline'])->firstWhere('code', 'GA-OFF')['slug'])->toBe($stockOff->slug);
    });

    test('analysis serves its last copy once it is past fresh instead of rebuilding inside the request', function () {
        Cache::forget(ShowGoodsAnalysis::cacheKey($this->group->id, 'month'));

        $first = ShowGoodsAnalysis::make()->forGroup($this->group)->handle(['granularity' => 'month']);

        $this->travel(30)->minutes();

        $second = ShowGoodsAnalysis::make()->forGroup($this->group)->handle(['granularity' => 'month']);

        expect($second['built_at'])->toBe($first['built_at']);
    });

    test('status change history rows carry the stock slug for the quick look', function () {
        [$stock] = createStocks($this->group);
        [$orgStock] = createOrgStocks($this->organisation, [$stock]);

        DB::table('audits')->insert([
            'tags'           => '[]',
            'auditable_type' => 'OrgStock',
            'auditable_id'   => $orgStock->id,
            'event'          => 'state_change',
            'old_values'     => json_encode(['state' => 'active']),
            'new_values'     => json_encode(['to_state' => 'discontinuing', 'reason' => 'GAHIST']),
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $result = ShowGoodsAnalysis::make()->forGroup($this->group)->handle(['search' => $stock->code]);

        $change = collect($result['status_history'])->firstWhere('reason', 'GAHIST');

        expect($change)->not->toBeNull()
            ->and($change['slug'])->toBe($stock->slug)
            ->and($change['code'])->toBe($stock->code);
    });

    test('quick look history includes status changes recorded on the organisation stocks', function () {
        [$stock] = createStocks($this->group);
        [$orgStock] = createOrgStocks($this->organisation, [$stock]);

        DB::table('audits')->insert([
            'tags'           => '[]',
            'auditable_type' => 'OrgStock',
            'auditable_id'   => $orgStock->id,
            'event'          => 'state_change',
            'old_values'     => json_encode(['state' => 'active']),
            'new_values'     => json_encode(['to_state' => 'suspended', 'reason' => 'GAQLHIST']),
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $entries = collect(get(route('grp.goods.quick_look.stock.history', ['stock' => $stock->slug]))->assertOk()->json('data'));
        $change  = $entries->firstWhere('event', 'state_change');

        expect($change)->not->toBeNull()
            ->and($change['new_values']['reason'])->toBe('GAQLHIST')
            ->and($change['record'])->toBe($this->organisation->code);
    });

    test('product quick look returns the stock showcase, sales teaser and page url', function () {
        [$stock] = createStocks($this->group);

        $response = get(route('grp.goods.quick_look.stock', ['stock' => $stock->slug]));

        $response->assertOk()
            ->assertJsonPath('code', $stock->code)
            ->assertJsonPath('url', route('grp.goods.stocks.show', $stock->slug))
            ->assertJsonStructure(['code', 'name', 'url', 'showcase' => ['trade_units', 'org_stocks'], 'sales_analysis_teaser']);
    });

    test('family quick look returns the family sales teaser and page url', function () {
        $family = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GAQUICK']));

        $response = get(route('grp.goods.quick_look.family', ['stockFamily' => $family->slug]));

        $response->assertOk()
            ->assertJsonPath('code', 'GAQUICK')
            ->assertJsonPath('url', route('grp.goods.stock-families.show', $family->slug))
            ->assertJsonStructure(['code', 'name', 'url', 'sales_analysis_teaser']);
    });

    test('quick look sales analysis and history endpoints answer for a product and a family', function () {
        [$stock] = createStocks($this->group);
        $family  = StoreStockFamily::make()->action($this->group, array_merge(StockFamily::factory()->definition(), ['code' => 'GAQLTAB']));

        get(route('grp.goods.quick_look.stock.sales_analysis', ['stock' => $stock->slug, 'from' => '2026-01-01', 'to' => '2026-03-31']))
            ->assertOk()
            ->assertJsonPath('period', ['from' => '2026-01-01', 'to' => '2026-03-31'])
            ->assertJsonStructure(['period', 'compare_period', 'filters', 'totals', 'sales']);

        get(route('grp.goods.quick_look.family.sales_analysis', ['stockFamily' => $family->slug]))
            ->assertOk()
            ->assertJsonStructure(['period', 'compare_period', 'filters', 'totals', 'sales']);

        get(route('grp.goods.quick_look.stock.history', ['stock' => $stock->slug]))
            ->assertOk()
            ->assertJsonStructure(['data']);

        get(route('grp.goods.quick_look.family.history', ['stockFamily' => $family->slug]))
            ->assertOk()
            ->assertJsonStructure(['data']);
    });
});

test('weights are whole grams: a decimal is refused instead of failing the save', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits->first();

    expect(fn () => \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['gross_weight' => 57.2]))
        ->toThrow(ValidationException::class)
        ->and(fn () => \App\Actions\Catalogue\Product\UpdateProduct::make()->action($product, ['marketing_weight' => 57.2]))
        ->toThrow(ValidationException::class);

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['gross_weight' => 57]);
    expect($tradeUnit->fresh()->gross_weight)->toBe(57);
});

test('trade unit family documents reach products read only and leave them when removed from the family', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits()->first();

    $tradeUnitFamily = StoreTradeUnitFamily::make()->action($this->group, [
        'code' => 'TUF-DOC-'.uniqid(),
        'name' => 'Documents Family',
    ]);
    $tradeUnit->update(['trade_unit_family_id' => $tradeUnitFamily->id]);

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($tradeUnitFamily, [
        'attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('family-test-report.pdf', "%PDF-1.4\n% ".uniqid()."\n%%EOF")],
        'scope'       => 'test_reports',
    ]);
    $familyDocument = $tradeUnitFamily->attachments()->first();

    expect($product->attachments()->pluck('media.id')->all())->toBe([$familyDocument->id]);

    $productDocuments = \App\Actions\Catalogue\Product\UI\GetProductAttachment::run($product->fresh())['documents'];
    expect($productDocuments)->toHaveCount(1)
        ->and($productDocuments[0]['source']['type'])->toBe('trade_unit_family')
        ->and($productDocuments[0]['source']['route']['parameters']['tradeUnitFamily'])->toBe($tradeUnitFamily->slug)
        ->and(\App\Actions\Goods\TradeUnit\UI\GetTradeUnitDocuments::make()->forTradeUnitFamilyOf($tradeUnit->fresh()))->toHaveCount(1)
        ->and(\Illuminate\Support\Facades\Route::has('grp.models.product.attachment.attach'))->toBeFalse();

    \App\Actions\Helpers\Media\DetachAttachmentFromModel::make()->action($tradeUnitFamily, $familyDocument);

    expect($product->attachments()->count())->toBe(0);
});

test('products get their trade unit family documents when their trade unit joins the family', function () {
    [, $product] = createProduct($this->shop);
    $tradeUnit   = $product->tradeUnits()->first();

    $tradeUnitFamily = StoreTradeUnitFamily::make()->action($this->group, [
        'code' => 'TUF-JOIN-'.uniqid(),
        'name' => 'Joining Family',
    ]);
    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($tradeUnitFamily, [
        'attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('join-sds.pdf', "%PDF-1.4\n% ".uniqid()."\n%%EOF")],
        'scope'       => 'sds',
    ]);
    $familyDocument = $tradeUnitFamily->attachments()->first();

    expect($product->attachments()->where('media.id', $familyDocument->id)->exists())->toBeFalse();

    \App\Actions\Goods\TradeUnit\AttachTradeUnitsToTradeUnitFamily::make()->handle($tradeUnitFamily, ['trade_units' => [$tradeUnit->id]]);

    expect($product->attachments()->where('media.id', $familyDocument->id)->exists())->toBeTrue();

    \App\Actions\Catalogue\Product\SyncProductTradeUnits::run($product, [['id' => $tradeUnit->id, 'quantity' => 1]]);

    expect($product->attachments()->where('media.id', $familyDocument->id)->count())->toBe(1);
});

test('sizes sharing documents show the source trade unit IFRA, SDS and allergen documents instead of their own', function () {
    [, $fixtureProduct] = createProduct($this->shop);
    $number             = (string) random_int(100000, 999999);
    $sizeOf             = function (string $code, string $name) use ($fixtureProduct) {
        $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), ['code' => $code, 'name' => $name]));
        $tradeUnit->update(['status' => \App\Enums\Goods\TradeUnit\TradeUnitStatusEnum::ACTIVE]);
        $product = \App\Actions\Catalogue\Product\StoreProduct::make()->action($fixtureProduct->family, array_merge(\App\Models\Catalogue\Product::factory()->definition(), [
            'trade_units' => [['id' => $tradeUnit->id, 'quantity' => 1]],
            'price'       => 100,
        ]));

        return [$tradeUnit->fresh(), $product];
    };
    [$sourceTradeUnit, $sourceProduct] = $sizeOf('EOKGT-'.$number, 'Lavendertest 40/42 (KG)');
    [$sizeTradeUnit, $sizeProduct]     = $sizeOf('EOT-'.$number, '10ml Lavendertest Essential Oil Unbranded Label');
    [$sameNameOtherLine]               = $sizeOf('ABCT-'.$number, 'Lavendertest Soap');
    [$sameLineOtherOil]                = $sizeOf('EOXT-'.$number, 'Teatreetest Essential Oil');

    $pdf = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% ".uniqid()."\n%%EOF");

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($sizeTradeUnit, ['attachments' => [$pdf('old-sds.pdf')], 'scope' => 'sds']);
    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($sizeTradeUnit, ['attachments' => [$pdf('how-to-use.pdf')], 'scope' => 'how_to_use']);
    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($sourceTradeUnit, ['attachments' => [$pdf('new-sds.pdf')], 'scope' => 'sds']);
    $oldSds    = $sizeTradeUnit->attachments()->wherePivot('scope', 'sds')->first();
    $howToUse  = $sizeTradeUnit->attachments()->wherePivot('scope', 'how_to_use')->first();
    $newSds    = $sourceTradeUnit->attachments()->wherePivot('scope', 'sds')->first();
    $sizeMedia = fn () => $sizeProduct->attachments()->pluck('media.id')->sort()->values()->all();

    $attachmentsTab = fn (TradeUnit $tradeUnit) => get(route('grp.trade_units.units.show', [$tradeUnit->slug, 'tab' => 'attachments']))->viewData('page')['props']['attachments'];

    $suggestions = collect($attachmentsTab($sourceTradeUnit)['documents_sharing']['suggestions']);
    expect($suggestions->pluck('id'))->toContain($sizeTradeUnit->id)
        ->and($suggestions->pluck('id'))->not->toContain($sameNameOtherLine->id)
        ->and($suggestions->pluck('id'))->not->toContain($sameLineOtherOil->id);

    $firstShareNumber           = (string) ($number + 2);
    [$firstShareSource]         = $sizeOf('EOTKG-'.$firstShareNumber, 'Rosetest Essential Oil (KG)');
    [$firstShareSize]           = $sizeOf('PrEOTUL-'.$firstShareNumber, 'Rosetest 50ml - Unlabelled');
    [$firstShareLookalike]      = $sizeOf('EOTSC-'.$firstShareNumber, 'Rosetest Essential Oil 10ml - Special Label');
    $firstShareSuggestions      = collect($attachmentsTab($firstShareSource)['documents_sharing']['suggestions'])->keyBy('id');
    expect($firstShareSuggestions[$firstShareSize->id]['checked'])->toBeTrue()
        ->and($firstShareSuggestions[$firstShareLookalike->id]['checked'])->toBeFalse();

    \Pest\Laravel\withHeaders(['X-Inertia' => 'true'])->post(route('grp.models.trade-unit.share_documents', $sourceTradeUnit->id), ['trade_units' => [$sizeTradeUnit->id]])->assertRedirect();
    $this->flushHeaders();

    $nextNumber                  = (string) ($number + 1);
    [$misnamedSourceTradeUnit]   = $sizeOf('EOKGT-'.$nextNumber, 'Not for re-sale');
    [$nextSizeTradeUnit]         = $sizeOf('EOT-'.$nextNumber, 'Garlictest Essential Oil');
    $misnamedSourceSuggestion    = collect($attachmentsTab($misnamedSourceTradeUnit)['documents_sharing']['suggestions'])->firstWhere('id', $nextSizeTradeUnit->id);
    expect($misnamedSourceSuggestion['checked'] ?? null)->toBeTrue();

    expect($sizeMedia())->toBe(collect([$newSds->id, $howToUse->id])->sort()->values()->all())
        ->and($sizeTradeUnit->fresh()->attachments()->where('media.id', $oldSds->id)->exists())->toBeTrue()
        ->and(\App\Actions\Iris\Media\DownloadIrisAttachment::isPublic($oldSds))->toBeFalse()
        ->and(\App\Actions\Iris\Media\DownloadIrisAttachment::isPublic($newSds))->toBeTrue();

    $sizeTab   = $attachmentsTab($sizeTradeUnit);
    $sizeBoxes = collect($sizeTab['attachment_category_box']['public'])->keyBy('scope');
    expect($sizeBoxes['sds']['attachment']['id'])->toBe($newSds->id)
        ->and($sizeTab['documents_sharing']['source']['code'])->toBe($sourceTradeUnit->code)
        ->and(collect($attachmentsTab($sourceTradeUnit)['documents_sharing']['sharers'])->pluck('id')->all())->toBe([$sizeTradeUnit->id])
        ->and($sizeBoxes['sds']['shared_from'])->toBe($sourceTradeUnit->code)
        ->and($sizeBoxes['how_to_use']['shared_from'])->toBeNull();

    $documentSources = collect(\App\Actions\Goods\TradeUnit\UI\GetTradeUnitDocuments::run(collect([$sizeTradeUnit->fresh()])))->pluck('source.label', 'media_id');
    expect($documentSources[$newSds->id])->toContain($sourceTradeUnit->code)
        ->and($documentSources->has($oldSds->id))->toBeFalse();

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($sourceTradeUnit, ['attachments' => [$pdf('ifra.pdf')], 'scope' => 'ifra']);
    $ifra = $sourceTradeUnit->attachments()->wherePivot('scope', 'ifra')->first();
    expect($sizeProduct->attachments()->where('media.id', $ifra->id)->exists())->toBeTrue();

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($sourceTradeUnit, ['attachments' => [$pdf('doc.pdf')], 'scope' => 'doc']);
    $declarationOfConformity = $sourceTradeUnit->attachments()->wherePivot('scope', 'doc')->first();
    expect($sizeProduct->attachments()->where('media.id', $declarationOfConformity->id)->exists())->toBeTrue()
        ->and(collect($attachmentsTab($sizeTradeUnit->fresh())['attachment_category_box']['public'])->keyBy('scope')['doc']['shared_from'])->toBe($sourceTradeUnit->code);

    expect(fn () => \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($sizeTradeUnit->fresh(), ['attachments' => [$pdf('stray-ifra.pdf')], 'scope' => 'ifra']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    [$otherTradeUnit] = $sizeOf('EOOT-'.$number, 'Lavendertest 50ml');
    expect(fn () => \App\Actions\Goods\TradeUnit\ShareTradeUnitDocuments::make()->action($sizeTradeUnit->fresh(), ['trade_units' => [$otherTradeUnit->id]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => \App\Actions\Goods\TradeUnit\ShareTradeUnitDocuments::make()->action($otherTradeUnit, ['trade_units' => [$sourceTradeUnit->id]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    \App\Actions\Helpers\Media\DetachAttachmentFromModel::make()->action($sourceTradeUnit, $ifra);
    expect($sizeProduct->attachments()->where('media.id', $ifra->id)->exists())->toBeFalse();

    [$secondSourceTradeUnit] = $sizeOf('EOST-'.$number, 'Lavendertest 0.5Kg');
    expect(fn () => \App\Actions\Goods\TradeUnit\ShareTradeUnitDocuments::make()->action($secondSourceTradeUnit, ['trade_units' => [$sizeTradeUnit->id]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    \Pest\Laravel\withHeaders(['X-Inertia' => 'true'])->delete(route('grp.models.trade-unit.stop_sharing_documents', $sizeTradeUnit->id))->assertRedirect();
    $this->flushHeaders();

    expect($sizeMedia())->toBe(collect([$oldSds->id, $howToUse->id])->sort()->values()->all())
        ->and(\App\Actions\Iris\Media\DownloadIrisAttachment::isPublic($oldSds))->toBeTrue();

    \App\Actions\Goods\TradeUnit\ShareTradeUnitDocuments::make()->action($sourceTradeUnit, ['trade_units' => [$sizeTradeUnit->id]]);
    expect($sizeMedia())->toContain($newSds->id);

    \App\Actions\Goods\TradeUnit\DeleteTradeUnit::run($sourceTradeUnit->fresh(), ['force' => true]);

    expect($sizeTradeUnit->fresh()->documents_trade_unit_id)->toBeNull()
        ->and($sizeMedia())->toBe(collect([$oldSds->id, $howToUse->id])->sort()->values()->all());
});

test('PRE-101 a replaced product document link in a store description leads to the document now holding its place', function () {
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), ['code' => 'PRE101-'.uniqid()]));
    $pdf       = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% ".uniqid()."\n%%EOF");

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($tradeUnit, ['attachments' => [$pdf('old-ifra.pdf')], 'scope' => 'ifra']);
    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($tradeUnit, ['attachments' => [$pdf('sds.pdf')], 'scope' => 'sds']);
    $oldIfra = $tradeUnit->attachments()->wherePivot('scope', 'ifra')->first();

    \App\Actions\Helpers\Media\DetachAttachmentFromModel::make()->action($tradeUnit, $oldIfra);
    expect($oldIfra->fresh()->getCustomProperty('detached_from'))->toBe([['model_type' => 'TradeUnit', 'model_id' => $tradeUnit->id, 'scope' => 'ifra']])
        ->and(fn () => \App\Actions\Iris\Media\DownloadIrisAttachment::make()->asController($oldIfra->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($tradeUnit->fresh(), ['attachments' => [$pdf('new-ifra.pdf')], 'scope' => 'ifra']);
    $newIfra = $tradeUnit->fresh()->attachments()->wherePivot('scope', 'ifra')->first();

    $response = \App\Actions\Iris\Media\DownloadIrisAttachment::make()->asController($oldIfra->fresh());
    expect($response)->toBeInstanceOf(\Illuminate\Http\RedirectResponse::class)
        ->and($response->getTargetUrl())->toEndWith('/attachment/'.$newIfra->ulid.'/download');

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($tradeUnit->fresh(), ['attachments' => [$pdf('second-ifra.pdf')], 'scope' => 'ifra']);
    expect(\App\Actions\Iris\Media\DownloadIrisAttachment::currentDocumentReplacing($oldIfra->fresh()))->toBeNull();
});

test('PRE-163 a document link of a trade unit that now takes its documents from another one leads to that one\'s document', function () {
    $sharer = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), ['code' => 'PRE163S-'.uniqid()]));
    $source = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), ['code' => 'PRE163T-'.uniqid()]));
    $pdf    = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% ".uniqid()."\n%%EOF");

    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($sharer, ['attachments' => [$pdf('old-ifra.pdf')], 'scope' => 'ifra']);
    \App\Actions\Helpers\Media\AttachAttachmentToModel::make()->action($source, ['attachments' => [$pdf('new-ifra.pdf')], 'scope' => 'ifra']);
    $oldIfra = $sharer->attachments()->wherePivot('scope', 'ifra')->first();
    $newIfra = $source->attachments()->wherePivot('scope', 'ifra')->first();

    \App\Actions\Goods\TradeUnit\ShareTradeUnitDocuments::make()->action($source, ['trade_units' => [$sharer->id]]);

    $response = \App\Actions\Iris\Media\DownloadIrisAttachment::make()->asController($oldIfra->fresh());
    expect(\App\Actions\Iris\Media\DownloadIrisAttachment::isPublic($oldIfra))->toBeFalse()
        ->and($response)->toBeInstanceOf(\Illuminate\Http\RedirectResponse::class)
        ->and($response->getTargetUrl())->toEndWith('/attachment/'.$newIfra->ulid.'/download');
});

test('HELP-3997 a trade unit name is translated into every open shop language and a new English name retranslates only the machine ones', function () {
    $spanish = \App\Models\Helpers\Language::where('code', 'es')->firstOrFail();
    $shopBefore = $this->shop->only(['state', 'language_id']);
    $this->shop->update(['state' => \App\Enums\Catalogue\Shop\ShopStateEnum::OPEN, 'language_id' => $spanish->id]);

    \Illuminate\Support\Facades\Event::fake([\App\Events\TradeUnitNameTranslationProgressEvent::class]);
    \App\Actions\Helpers\Translations\Translate::mock()->shouldReceive('handle')
        ->andReturnUsing(fn (string $text, $from, $to) => strtoupper($to->code).' '.$text);

    $tradeUnit = StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), [
        'code' => 'SWTS-H3997-'.Str::random(4),
        'name' => 'Small Stone Washed T-shirt',
    ]))->fresh();

    $languages = \App\Actions\Goods\TradeUnit\GetTradeUnitNameTranslationLanguages::run($this->group);

    expect($languages)->toContain('es')->not->toContain('en')
        ->and($tradeUnit->getTranslation('name_i8n', 'es'))->toBe('ES Small Stone Washed T-shirt')
        ->and(array_keys(array_filter($tradeUnit->getTranslations('name_i8n'))))->toEqualCanonicalizing($languages)
        ->and(data_get($tradeUnit->data, 'name_i8n_status.es'))->toEqual(['source' => 'Small Stone Washed T-shirt', 'auto' => true])
        ->and(\App\Actions\Goods\TradeUnit\TranslateTradeUnitName::make()->getStatuses($tradeUnit)['es'])->toBe(['state' => 'review', 'auto' => true])
        ->and(\App\Actions\Goods\TradeUnit\TranslateTradeUnitName::isRunning($tradeUnit))->toBeFalse();

    \Illuminate\Support\Facades\Event::assertDispatched(
        \App\Events\TradeUnitNameTranslationProgressEvent::class,
        fn ($event) => $event->tradeUnit->id === $tradeUnit->id && $event->progress['state'] === 'done' && $event->progress['done'] === count($languages)
    );

    $otherLanguage = collect($languages)->first(fn (string $code) => $code !== 'es');

    UpdateTradeUnit::make()->action($tradeUnit, ['name_i8n' => array_merge($tradeUnit->getTranslations('name_i8n'), ['es' => 'Camiseta escrita a mano'])]);
    UpdateTradeUnit::make()->action($tradeUnit->fresh(), ['name' => 'Large Stone Washed T-shirt']);
    $tradeUnit->refresh();

    $statuses = \App\Actions\Goods\TradeUnit\TranslateTradeUnitName::make()->getStatuses($tradeUnit);

    expect($tradeUnit->getTranslation('name_i8n', 'es'))->toBe('Camiseta escrita a mano')
        ->and($statuses['es'])->toBe(['state' => 'outdated', 'auto' => false]);

    if ($otherLanguage) {
        expect($tradeUnit->getTranslation('name_i8n', $otherLanguage))->toBe(strtoupper($otherLanguage).' Large Stone Washed T-shirt')
            ->and($statuses[$otherLanguage])->toBe(['state' => 'ok', 'auto' => true]);
    }

    $this->postJson(route('grp.models.trade-unit.translate_names', $tradeUnit->id))
        ->assertOk()->assertJson(['queued' => true]);
    expect($tradeUnit->fresh()->getTranslation('name_i8n', 'es'))->toBe('Camiseta escrita a mano');

    $this->postJson(route('grp.models.trade-unit.translate_names', $tradeUnit->id), ['include_outdated' => true])
        ->assertOk()->assertJson(['queued' => true]);
    expect($tradeUnit->fresh()->getTranslation('name_i8n', 'es'))->toBe('ES Large Stone Washed T-shirt');

    \Pest\Laravel\withHeaders(['X-Inertia' => 'true'])
        ->post(route('grp.models.trade-unit.approve_name_translations', $tradeUnit->id), ['languages' => ['es']])
        ->assertRedirect();
    $this->flushHeaders();

    $tradeUnit->refresh();
    expect(\App\Actions\Goods\TradeUnit\TranslateTradeUnitName::make()->getStatuses($tradeUnit)['es'])->toBe(['state' => 'ok', 'auto' => false]);

    UpdateTradeUnit::make()->action($tradeUnit, ['name' => 'Medium Stone Washed T-shirt']);
    expect($tradeUnit->fresh()->getTranslation('name_i8n', 'es'))->toBe('ES Large Stone Washed T-shirt');

    $this->shop->update($shopBefore);
});

test('HELP-3997 a name the translator hands back in English is reported and left missing, and the list translates a selection', function () {
    $slovak = \App\Models\Helpers\Language::where('code', 'sk')->firstOrFail();
    $shopBefore = $this->shop->only(['state', 'language_id']);
    $this->shop->update(['state' => \App\Enums\Catalogue\Shop\ShopStateEnum::OPEN, 'language_id' => $slovak->id]);

    $translatorWorks = false;
    \App\Actions\Helpers\Translations\Translate::mock()->shouldReceive('handle')
        ->andReturnUsing(function (string $text, $from, $to) use (&$translatorWorks) {
            return $translatorWorks ? strtoupper($to->code).' '.$text : $text;
        });

    $tradeUnit = StoreTradeUnit::make()->action($this->group, array_merge(TradeUnit::factory()->definition(), [
        'code' => 'SWTS-H3997F-'.Str::random(4),
        'name' => 'Everything is Magic T-shirt',
    ]));

    expect($tradeUnit->fresh()->getTranslation('name_i8n', 'sk', false))->toBe('')
        ->and(\App\Actions\Goods\TradeUnit\TranslateTradeUnitName::run($tradeUnit->fresh()))->toContain('sk');

    $translatorWorks = true;

    \Pest\Laravel\withHeaders(['X-Inertia' => 'true'])
        ->post(route('grp.models.trade_units.bulk_translate_names'), ['trade_units' => [$tradeUnit->id]])
        ->assertRedirect();
    $this->flushHeaders();

    expect($tradeUnit->fresh()->getTranslation('name_i8n', 'sk'))->toBe('SK Everything is Magic T-shirt');

    $this->shop->update($shopBefore);
});

test('brands, trade unit families and trade unit translations are changed with goods edit only, INI-076', function () {
    $unguarded = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'grp.models.') && is_string($route->getAction('uses')))
        ->map(fn ($route) => \Illuminate\Support\Str::before($route->getAction('uses'), '@'))
        ->filter(fn (string $action) => (str_starts_with($action, 'App\\Actions\\Helpers\\Brand\\') || str_starts_with($action, 'App\\Actions\\Goods\\')) && !method_exists($action, 'authorize'))
        ->unique()->values()->all();
    expect($unguarded)->toBe([]);

    $family = StoreTradeUnitFamily::make()->action($this->group, ['code' => 'INI076-F', 'name' => 'Before']);
    $user   = $this->adminGuest->getUser();

    $originalRoles       = $user->roles->pluck('name')->toArray();
    $originalPermissions = $user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($user, ['goods.view', 'masters.edit']);
        $this->post(route('grp.models.brand.store'), ['name' => 'INI076 brand', 'reference' => 'INI076'])->assertForbidden();
        $this->post(route('grp.models.trade_unit_family.store'), ['code' => 'INI076-G', 'name' => 'Refused'])->assertForbidden();
        $this->patch(route('grp.models.trade_unit_family.update', $family->id), ['name' => 'Changed without goods edit'])->assertForbidden();
        $this->get(route('grp.goods.trade-unit-families.edit', $family->slug))->assertForbidden();
        $this->get(route('grp.trade_units.brands.create'))->assertForbidden();
        expect($family->refresh()->name)->toBe('Before')
            ->and(\App\Models\Helpers\Brand::where('reference', 'INI076')->exists())->toBeFalse();

        actingAsUserWithOnlyPermissions($user, ['goods.edit']);
        $this->patch(route('grp.models.trade_unit_family.update', $family->id), ['name' => 'Changed with goods edit'])->assertRedirect();
        expect($family->refresh()->name)->toBe('Changed with goods edit');
    } finally {
        setPermissionsTeamId($user->group_id);
        $user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($user, $originalRoles);
    }
});
