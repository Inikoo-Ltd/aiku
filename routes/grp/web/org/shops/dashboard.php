<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 05 Mar 2025 18:36:36 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */


use App\Actions\Catalogue\Shop\UI\GetShopDashboardTabData;
use App\Actions\Catalogue\Shop\UI\GetShopDashboardWidgets;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\Catalogue\Shop\UI\ShowShopBrandsDashboard;
use App\Actions\Catalogue\Shop\UI\ShowShopSalesAnalysis;
use App\Actions\Catalogue\Shop\UI\IndexHistoryInShop;
use App\Actions\CRM\WonBackCustomer\UI\IndexWonBackCustomers;
use Illuminate\Support\Facades\Route;

Route::get('', ShowShop::class)->name('show');
Route::get('/tab-data', GetShopDashboardTabData::class)->name('tab-data');
Route::get('/widgets', GetShopDashboardWidgets::class)->name('widgets');
Route::get('/brands', ShowShopBrandsDashboard::class)->name('brands');
Route::get('/sales-analysis', ShowShopSalesAnalysis::class)->name('sales_analysis');
Route::get('/customers-won-back', IndexWonBackCustomers::class)->name('customers_won_back');

Route::name("comms.")->prefix('comms')
    ->group(__DIR__ . "/comms.php");

Route::prefix("payments")
    ->name("payments.")
    ->group(__DIR__ . "/payments.php");

Route::prefix("statements")
    ->name("invoices.")
    ->group(__DIR__ . "/invoices.php");

Route::prefix("changelog")
    ->name("changelogs.")
    ->group(function () {
        Route::get('', IndexHistoryInShop::class)->name('index');
    });
