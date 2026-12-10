<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 23 Mar 2024 04:20:03 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Goods\Ingredient\UI\IndexIngredients;
use App\Actions\Goods\Ingredient\UI\EditIngredient;
use App\Actions\Goods\Ingredient\UI\ShowIngredient;
use App\Actions\Goods\Stock\UI\CreateStock;
use App\Actions\Goods\Stock\UI\EditStock;
use App\Actions\Goods\Stock\UI\EditStockComposition;
use App\Actions\Goods\Stock\UI\IndexStocks;
use App\Actions\Goods\Stock\UI\ShowStock;
use App\Actions\Goods\Stock\UI\ShowStockLabels;
use App\Actions\Goods\StockFamily\ExportStockFamilies;
use App\Actions\Goods\StockFamily\UI\CreateStockFamily;
use App\Actions\Goods\StockFamily\UI\EditStockFamily;
use App\Actions\Goods\StockFamily\UI\IndexStockFamilies;
use App\Actions\Goods\StockFamily\UI\ShowStockFamily;
use App\Actions\Goods\UI\ExportGoodsDashboard;
use App\Actions\Goods\UI\ShowGoodsAnalysis;
use App\Actions\Goods\UI\ShowGoodsDashboard;
use App\Actions\Goods\UI\ShowGoodsProductDetail;
use App\Actions\Goods\UI\ShowGoodsStockFamilyQuickLook;
use App\Actions\Goods\UI\ShowGoodsStockPriceRequests;
use App\Actions\Goods\UI\ShowGoodsStockQuantityRequests;
use App\Actions\Goods\UI\ShowGoodsStockQuickLook;
use App\Actions\Helpers\TariffCode\UI\IndexTariffCodes;
use App\Actions\Inventory\OrgStock\DiscontinueGroupOrgStocks;
use App\Actions\Inventory\OrgStock\GetGroupOrgStockDiscontinuePreview;
use App\Actions\Inventory\OrgStock\RejectStockDiscontinueSuggestions;
use Illuminate\Support\Facades\Route;

// Include the common trade units routes
require_once __DIR__ . '/common/trade_units.php';
require_once __DIR__ . '/common/trade_unit_families.php';

Route::get('/', ShowGoodsDashboard::class)->name('dashboard');
Route::get('/analysis', ShowGoodsAnalysis::class)->name('analysis');
Route::get('/export', ExportGoodsDashboard::class)->name('export');
Route::get('/org-stocks/discontinue-preview', GetGroupOrgStockDiscontinuePreview::class)->name('org_stocks.discontinue_preview');
Route::post('/org-stocks/discontinue', DiscontinueGroupOrgStocks::class)->name('org_stocks.discontinue');
Route::get('/products/{stock}', ShowGoodsProductDetail::class)->name('products.show');
Route::post('/products/{stock}/discontinue-suggestions/reject', RejectStockDiscontinueSuggestions::class)->name('products.discontinue_suggestions.reject');
Route::get('/products/{stock}/price-requests', ShowGoodsStockPriceRequests::class)->name('products.price_requests');
Route::get('/products/{stock}/quantity-requests', ShowGoodsStockQuantityRequests::class)->name('products.quantity_requests');
Route::get('/quick-look/stocks/{stock}', ShowGoodsStockQuickLook::class)->name('quick_look.stock');
Route::get('/quick-look/stocks/{stock}/sales-analysis', [ShowGoodsStockQuickLook::class, 'salesAnalysis'])->name('quick_look.stock.sales_analysis');
Route::get('/quick-look/stocks/{stock}/history', [ShowGoodsStockQuickLook::class, 'history'])->name('quick_look.stock.history');
Route::get('/quick-look/families/{stockFamily}', ShowGoodsStockFamilyQuickLook::class)->name('quick_look.family');
Route::get('/quick-look/families/{stockFamily}/sales-analysis', [ShowGoodsStockFamilyQuickLook::class, 'salesAnalysis'])->name('quick_look.family.sales_analysis');
Route::get('/quick-look/families/{stockFamily}/history', [ShowGoodsStockFamilyQuickLook::class, 'history'])->name('quick_look.family.history');
Route::get('tariff-codes', IndexTariffCodes::class)->name('tariff_codes.index');

Route::prefix('stocks')->as('stocks.')->group(function () {
    Route::get('/', IndexStocks::class)->name('index');
    Route::get('/create', CreateStock::class)->name('create');


    Route::prefix('active')->as('active_stocks.')->group(function () {
        Route::get('/', [IndexStocks::class, 'active'])->name('index');
        Route::prefix('{stock}')->group(function () {
            Route::get('', ShowStock::class)->name('show');
            Route::get('edit', EditStock::class)->name('edit');
        });
    });


    Route::prefix('in-process')->as('in_process_stocks.')->group(function () {
        Route::get('/', [IndexStocks::class, 'inProcess'])->name('index');
        Route::prefix('{stock}')->group(function () {
            Route::get('', ShowStock::class)->name('show');
            Route::get('edit', EditStock::class)->name('edit');
        });
    });

    Route::prefix('discontinuing')->as('discontinuing_stocks.')->group(function () {
        Route::get('/', [IndexStocks::class, 'discontinuing'])->name('index');
        Route::prefix('{stock}')->group(function () {
            Route::get('', ShowStock::class)->name('show');
            Route::get('edit', EditStock::class)->name('edit');
        });
    });

    Route::prefix('discontinued')->as('discontinued_stocks.')->group(function () {
        Route::get('/', [IndexStocks::class, 'discontinued'])->name('index');
        Route::prefix('{stock}')->group(function () {
            Route::get('', ShowStock::class)->name('show');
            Route::get('edit', EditStock::class)->name('edit');
        });
    });


    Route::prefix('{stock}')->group(function () {
        Route::get('', ShowStock::class)->name('show');
        Route::get('edit', EditStock::class)->name('edit');
        Route::get('composition', EditStockComposition::class)->name('composition');
        Route::get('labels', ShowStockLabels::class)->name('show.labels');
    });
});

Route::prefix('families')->as('stock-families.')->group(function () {
    Route::get('', IndexStockFamilies::class)->name('index');
    Route::get('/active', [IndexStockFamilies::class, 'active'])->name('active.index');
    Route::get('/in-process', [IndexStockFamilies::class, 'inProcess'])->name('in-process.index');
    Route::get('/discontinuing', [IndexStockFamilies::class, 'discontinuing'])->name('discontinuing.index');
    Route::get('/discontinued', [IndexStockFamilies::class, 'discontinued'])->name('discontinued.index');
    Route::get('/export', ExportStockFamilies::class)->name('export');
    Route::get('/create', CreateStockFamily::class)->name('create');

    Route::prefix('{stockFamily}')->group(function () {
        Route::get('', ShowStockFamily::class)->name('show');
        Route::get('/edit', EditStockFamily::class)->name('edit');


        Route::prefix('stocks')->as('show.stocks.')->group(function () {
            Route::get('/', [IndexStocks::class, 'inStockFamily'])->name('index');
            Route::get('/create', [CreateStock::class, 'inStockFamily'])->name('create');

            Route::prefix('{stock}')->group(function () {
                Route::get('', [ShowStock::class, 'inStockFamily'])->name('show');
                Route::get('edit', [EditStock::class, 'inStockFamily'])->name('edit');
            });
        });
    });
});

// Use the common trade units routes
tradeUnitsRoutes();
tradeUnitFamiliesRoutes();


Route::prefix('ingredients')->as('ingredients.')->group(function () {
    Route::get('/', IndexIngredients::class)->name('index');
    Route::prefix('{ingredient:slug}')->group(function () {
        Route::get('', ShowIngredient::class)->name('show');
        Route::get('edit', EditIngredient::class)->name('edit');
    });
});
