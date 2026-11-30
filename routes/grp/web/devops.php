<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 06 Jun 2026 09:22:41 Indochina Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */


use App\Actions\Chat\ClaudeRoutine\SaveClaudeRoutine;
use App\Actions\Chat\Staff\UI\ShowSlackSyncHealth;
use App\Actions\DevOps\DisasterRecoveryRehearsal\StoreDisasterRecoveryRehearsal;
use App\Actions\DevOps\UI\ShowDevopsDashboard;
use App\Actions\DevOps\UI\ShowServer;
use App\Actions\DevOps\UI\UpdateNightOwlIssue;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', ShowDevopsDashboard::class)->name('dashboard');
Route::get('/slack-sync', ShowSlackSyncHealth::class)->name('slack_sync');
Route::get('/servers/{server}', ShowServer::class)->name('servers.show');
Route::patch('/telemetry/issues/{issueId}', UpdateNightOwlIssue::class)->whereNumber('issueId')->name('telemetry.issues.update');
Route::post('/claude-routines', SaveClaudeRoutine::class)->name('claude_routines.save');
Route::post('/disaster-recovery-rehearsals', StoreDisasterRecoveryRehearsal::class)->name('disaster_recovery_rehearsals.store');
