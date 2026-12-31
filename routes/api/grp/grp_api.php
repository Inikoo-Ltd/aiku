<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 24 Jun 2025 14:00:54 Malaysia Time, Sheffield, United Kingdom
 * Copyright (c) 2025, Raul A Perusquia Flores
 */


use App\Actions\CRM\Appointment\Widget\GetAppointmentWidgetConfig;
use App\Actions\Dispatching\PrintStation\CancelPrintStationJob;
use App\Actions\Dispatching\PrintStation\ClaimPrintStationJobs;
use App\Actions\Dispatching\PrintStation\DisconnectPrintStation;
use App\Actions\Dispatching\PrintStation\FinishPrintStationJob;
use App\Actions\Dispatching\PrintStation\PairPrintStation;
use App\Actions\Dispatching\PrintStation\PrintStationTestLabel;
use App\Actions\Dispatching\PrintStation\ShowPrintStation;
use App\Actions\Dispatching\PrintStation\SyncPrintStationPrinters;
use App\Http\Middleware\AuthenticatePrintStation;
use App\Http\Middleware\EnsurePrintStationsAreAvailable;
use App\Actions\CRM\Appointment\Widget\StoreAppointmentWidgetBooking;
use Illuminate\Support\Facades\Route;
use App\Actions\Api\Group\GetApiProfile;
use App\Actions\Chat\Reports\StoreChatAiAccountUsage;
use App\Actions\Api\Group\Shop\ShowApiShop;
use App\Actions\Api\Group\Group\ShowApiGroup;
use App\Actions\Api\Group\Order\ShowApiOrder;
use App\Actions\Api\Group\Shop\IndexApiShops;
use App\Actions\Api\Group\Order\IndexApiOrders;
use App\Actions\Api\Group\Invoice\ShowApiInvoice;
use App\Actions\Api\Group\Customer\ShowApiCustomer;
use App\Actions\Api\Group\Invoice\IndexApiInvoices;
use App\Actions\Api\Group\Customer\IndexApiCustomers;
use App\Actions\Api\Group\Organisation\ShowApiOrganisation;
use App\Actions\Api\Group\Organisation\IndexApiOrganisations;
use App\Actions\Api\Group\Seo\GetApiSeoOrganic;
use App\Actions\Api\Group\Seo\GetApiSeoSiteTable;
use App\Actions\Api\Group\Seo\GetApiSeoTable;
use App\Actions\Api\Group\Seo\IndexApiSeoShops;
use App\Actions\Api\Group\Seo\IndexApiSeoSites;

Route::get('/ping', function () {
    return 'pong';
})->name('ping');

Route::prefix('print-station')->as('print_station.')->middleware(EnsurePrintStationsAreAvailable::class)->group(function () {
    Route::post('pair', PairPrintStation::class)->name('pair')->middleware('throttle:6,1');
    Route::middleware(AuthenticatePrintStation::class)->group(function () {
        Route::get('', ShowPrintStation::class)->name('show');
        Route::delete('', DisconnectPrintStation::class)->name('disconnect');
        Route::put('printers', SyncPrintStationPrinters::class)->name('printers.sync');
        Route::post('printers/{printStationPrinter:id}/test-label', PrintStationTestLabel::class)->name('printers.test');
        Route::post('jobs/claim', ClaimPrintStationJobs::class)->name('jobs.claim');
        Route::post('jobs/{printStationJob:id}/result', FinishPrintStationJob::class)->name('jobs.finish');
        Route::post('jobs/{printStationJob:id}/cancel', CancelPrintStationJob::class)->name('jobs.cancel');
    });
});

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/profile', GetApiProfile::class)->name('profile');
    Route::post('/chat-ai/account-usage', StoreChatAiAccountUsage::class)->name('chat_ai.account_usage')->middleware('throttle:chat-ai-account-usage');
    Route::get('/group', ShowApiGroup::class)->name('group.show');
    Route::get('/organisations', IndexApiOrganisations::class)->name('organisations.index');
    Route::get('/organisations/{organisation:id}', ShowApiOrganisation::class)->name('organisations.show');
    Route::get('/organisations/{organisation:id}/shops', [IndexApiShops::class, 'inOrganisation'])->name('organisations.show.shops.index');

    Route::prefix('shops')->as('shops.')->group(function () {
        Route::get('', IndexApiShops::class)->name('index');
        Route::prefix('{shop:id}')->as('show.')->group(function () {
            Route::get('', ShowApiShop::class);
            Route::prefix('orders')->as('orders.')->group(function () {
                Route::get('', IndexApiOrders::class)->name('index');
                Route::get('{order:id}', ShowApiOrder::class)->name('show');
            });
            Route::prefix('customers')->as('customers.')->group(function () {
                Route::get('', IndexApiCustomers::class)->name('index');
                Route::get('{customer:id}', ShowApiCustomer::class)->name('show');

                Route::get('{customer:id}/invoices', [IndexApiInvoices::class, 'inCustomer'])->name('invoices');
                Route::get('{customer:id}/orders', [IndexApiOrders::class, 'inCustomer'])->name('orders');
            });
            Route::prefix('invoices')->as('invoices.')->group(function () {
                Route::get('', IndexApiInvoices::class)->name('index');
                Route::get('{invoice:id}', ShowApiInvoice::class)->name('show');
            });
        });
    });
});

Route::middleware(['auth:sanctum', 'ability:seo-read'])->prefix('seo')->as('seo.')->group(function () {
    Route::get('shops', IndexApiSeoShops::class)->name('shops.index');
    Route::get('organic', GetApiSeoOrganic::class)->name('organic');
    Route::get('shops/{shop:id}/{table}', GetApiSeoTable::class)->name('shops.table');
    Route::get('sites', IndexApiSeoSites::class)->name('sites.index');
    Route::get('sites/{seoSite:id}/{table}', GetApiSeoSiteTable::class)->name('sites.table');
});

Route::prefix("chats")
        ->name("chats.")
        ->group(__DIR__ . "/chat_api.php");

Route::prefix('mobile')->name('mobile.')->middleware([\App\Http\Middleware\MarkStaffActive::class, \App\Http\Middleware\AnswerRepeatedMobileWrite::class])->group(__DIR__.'/mobile.php');

Route::prefix('appointments')->name('appointments.')->group(function () {
    Route::get('widget-config', GetAppointmentWidgetConfig::class)->name('widget.config');
    Route::post('widget-booking', StoreAppointmentWidgetBooking::class)->name('widget.booking')->middleware('throttle:iris-appointment-booking');
});
