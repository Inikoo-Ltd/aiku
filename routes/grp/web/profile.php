<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Fri, 09 Sept 2022 18:32:20 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia Flores
 */

use App\Actions\Dispatching\PrintStation\DownloadTinta;
use App\Actions\UI\Notification\IndexNotification;
use App\Actions\UI\Notification\IndexNotificationTypes;
use App\Actions\UI\Profile\DeleteProfileApiToken;
use App\Actions\UI\Profile\CheckProfilePushSubscription;
use App\Actions\UI\Profile\DeleteProfilePushSubscription;
use App\Actions\UI\Profile\StoreProfilePushSubscription;
use App\Actions\UI\Profile\EditProfile;
use App\Actions\UI\Profile\GetProfileAppearance;
use App\Actions\UI\Profile\GetProfilePrinterOptions;
use App\Actions\UI\Profile\ShowProfile;
use App\Actions\UI\Profile\ShowProfileIndexHistory;
use App\Actions\UI\Profile\ShowProfileIndexKpi;
use App\Actions\UI\Profile\ShowProfileIndexTimesheets;
use App\Actions\UI\Profile\ShowProfileIndexTodo;
use App\Actions\UI\Profile\ShowProfileIndexApiTokens;
use App\Actions\UI\Profile\ShowProfileIndexCalendar;
use App\Actions\UI\Profile\ShowProfilePageHeadTabs;
use App\Actions\UI\Profile\StoreProfileApiToken;
use App\Actions\UI\Profile\ShowProfileShowcase;
use App\Actions\UI\Profile\UpdateUserBookmarks;
use App\Actions\SysAdmin\User\BorrowUserPermissions;
use App\Http\Middleware\EnsurePrintStationsAreAvailable;
use Illuminate\Support\Facades\Route;

Route::get('/', ShowProfile::class)->name('show');
Route::delete('/borrowed-permissions', [BorrowUserPermissions::class, 'stop'])->name('borrowed_permissions.delete');
Route::get('/borrowable-users', [BorrowUserPermissions::class, 'lenders'])->name('borrowable_users.index');
Route::get('/edit', EditProfile::class)->name('edit');
Route::get('/printers', GetProfilePrinterOptions::class)->name('printers');
Route::get('/tinta/{platform}', DownloadTinta::class)->name('tinta.download')->middleware(EnsurePrintStationsAreAvailable::class);
Route::get('/appearance', GetProfileAppearance::class)->name('appearance');

Route::patch('/bookmarks', UpdateUserBookmarks::class)->name('bookmarks.update');


Route::get('/notifications', IndexNotification::class)->name('notifications.index');
Route::get('/notifications/types', IndexNotificationTypes::class)->name('notifications.types');

Route::get('/page-head-tabs', ShowProfilePageHeadTabs::class)->name('page-head-tabs.show');
Route::get('/showcase', ShowProfileShowcase::class)->name('showcase.show');
Route::get('/timesheets', ShowProfileIndexTimesheets::class)->name('timesheets.index');
Route::get('/histories', ShowProfileIndexHistory::class)->name('history.index');
Route::get('/kpis', ShowProfileIndexKpi::class)->name('kpis.index');
Route::get('/todo', ShowProfileIndexTodo::class)->name('todo.index');
Route::get('/calendar', ShowProfileIndexCalendar::class)->name('calendar.index');
Route::get('/api-tokens', ShowProfileIndexApiTokens::class)->name('api-tokens.index');
Route::post('/api-tokens', StoreProfileApiToken::class)->name('api-tokens.store');
Route::delete('/api-tokens/{tokenId}', DeleteProfileApiToken::class)->name('api-tokens.delete');
Route::post('/push-subscriptions', StoreProfilePushSubscription::class)->name('push-subscriptions.store');
Route::post('/push-subscriptions/check', CheckProfilePushSubscription::class)->name('push-subscriptions.check');
Route::delete('/push-subscriptions', DeleteProfilePushSubscription::class)->name('push-subscriptions.delete');
