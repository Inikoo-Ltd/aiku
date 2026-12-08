<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 06 Jun 2026 09:22:41 Indochina Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */


use App\Actions\Chat\Staff\UI\ShowSlackSyncHealth;
use App\Actions\DevOps\DisasterRecoveryRehearsal\StoreDisasterRecoveryRehearsal;
use App\Actions\DevOps\StaffApps\UpdateVerbaDesktopMinimumVersion;
use App\Actions\DevOps\UI\ShowDevopsDashboard;
use App\Actions\DevOps\UI\ShowServer;
use App\Actions\DevOps\UI\UpdateNightOwlIssue;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', ShowDevopsDashboard::class)->name('dashboard');
Route::get('/servers', ShowDevopsDashboard::class)->defaults('section', 'servers')->name('servers.index');
Route::get('/delivery', ShowDevopsDashboard::class)->defaults('section', 'delivery')->name('delivery');
Route::get('/telemetry', ShowDevopsDashboard::class)->defaults('section', 'telemetry')->name('telemetry');
Route::get('/usage', ShowDevopsDashboard::class)->defaults('section', 'usage')->name('usage');
Route::get('/apps', ShowDevopsDashboard::class)->defaults('section', 'apps')->name('apps');
Route::patch('/apps/verba-desktop/minimum-version', UpdateVerbaDesktopMinimumVersion::class)->name('apps.verba_desktop.minimum_version');
Route::get('/slack-sync', ShowSlackSyncHealth::class)->name('slack_sync');
Route::get('/servers/{server}', ShowServer::class)->name('servers.show');
Route::patch('/telemetry/issues/{issueId}', UpdateNightOwlIssue::class)->whereNumber('issueId')->name('telemetry.issues.update');
Route::post('/disaster-recovery-rehearsals', StoreDisasterRecoveryRehearsal::class)->name('disaster_recovery_rehearsals.store');
