<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Support\Facades\Route;

Route::name('staff.')->middleware('throttle:240,1')->group(function () {
    Route::get('/', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('index');
    Route::get('/feed', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('feed');
    Route::get('/reports', \App\Actions\Chat\Staff\UI\ShowStaffChatReports::class)->name('reports');
    Route::get('/people', \App\Actions\Chat\Staff\UI\IndexVerbaPeople::class)->name('people.index');
    Route::get('/c/{staffConversation}', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inConversation'])->name('show');
    Route::get('/ops', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('ops.index');
    Route::get('/ops/c/{staffConversation}', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inConversation'])->name('ops.show');
    Route::get('/groups', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('groups.index');
    Route::get('/groups/c/{staffConversation}', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inConversation'])->name('groups.show');
    Route::get('/groups/slack/{slackChannel}', [\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class, 'inPrivateSlackChannel'])->name('groups.slack.show');
    Route::get('/d/slack/{slackChannel}', [\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class, 'inDirectSlackChannel'])->name('direct.slack.show');
    Route::get('/activity', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('activity');
    Route::get('/calls', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inCalls'])->name('calls.index');
    Route::get('/access', \App\Actions\Chat\Staff\Access\IndexStaffMessageAccessRequests::class)->name('access.index');
    Route::post('/access', \App\Actions\Chat\Staff\Access\StoreStaffMessageAccessRequest::class)->name('access.store');
    Route::get('/access/{staffMessageAccessRequest}', \App\Actions\Chat\Staff\Access\ShowStaffMessageAccessRequest::class)->name('access.show');
    Route::post('/access/{staffMessageAccessRequest}/approve', \App\Actions\Chat\Staff\Access\DecideStaffMessageAccessRequest::class)->name('access.approve');
    Route::post('/access/{staffMessageAccessRequest}/end', [\App\Actions\Chat\Staff\Access\DecideStaffMessageAccessRequest::class, 'inEnd'])->name('access.end');
    Route::get('/access/{staffMessageAccessRequest}/conversations', \App\Actions\Chat\Staff\Access\ViewStaffMessageAccess::class)->name('access.conversations.index');
    Route::get('/access/{staffMessageAccessRequest}/conversations/{source}/{conversationId}', [\App\Actions\Chat\Staff\Access\ViewStaffMessageAccess::class, 'inConversation'])->where(['source' => 'verba|slack', 'conversationId' => '[0-9]{1,18}'])->name('access.conversations.show');
    Route::get('/settings', \App\Actions\Chat\Staff\UI\IndexVerbaChannelSettings::class)->name('settings.index');
    Route::patch('/settings/channels/{slackChannel}', \App\Actions\Chat\Staff\UpdateVerbaChannelSettings::class)->name('settings.channels.update');
    Route::patch('/settings/agent-staff/{user:id}', \App\Actions\Chat\Staff\UpdateVerbaFullMember::class)->name('settings.agent_staff.update');
    Route::post('/settings/teams', \App\Actions\Chat\Staff\Team\StoreStaffTeam::class)->name('settings.teams.store');
    Route::post('/settings/teams/{staffConversation}', \App\Actions\Chat\Staff\Team\UpdateStaffTeam::class)->name('settings.teams.update');
    Route::post('/conversations/{staffConversation}/help', \App\Actions\Chat\Staff\Help\GrantStaffHelp::class)->middleware('throttle:10,1,staff-help-grant')->name('conversations.help.store');
    Route::post('/help/{staffHelpGrant}/start', \App\Actions\Chat\Staff\Help\StartStaffHelp::class)->name('help.start');
    Route::post('/help/{staffHelpGrant}/pulse', \App\Actions\Chat\Staff\Help\PulseStaffHelp::class)->middleware('throttle:300,1,staff-help-pulse')->name('help.pulse');
    Route::patch('/help/{staffHelpGrant}/mode', \App\Actions\Chat\Staff\Help\UpdateStaffHelpMode::class)->middleware('throttle:30,1,staff-help-mode')->name('help.mode.update');
    Route::delete('/help/{staffHelpGrant}', \App\Actions\Chat\Staff\Help\EndStaffHelp::class)->name('help.destroy');
    Route::get('/help/{staffHelpGrant}', \App\Actions\Chat\Staff\Help\UI\ShowStaffHelpGrant::class)->name('help.show');
    Route::get('/old-chrome-app', \App\Actions\Chat\Staff\Desktop\UI\ShowVerbaOldChromeApp::class)->name('old_chrome_app');
    Route::get('/desktop/sign-in/{requestId}', \App\Actions\Chat\Staff\Desktop\UI\ShowVerbaDesktopSignIn::class)->where('requestId', '[A-Za-z0-9]{40}')->name('desktop.sign_in.show');
    Route::post('/desktop/sign-in/{requestId}', \App\Actions\Chat\Staff\Desktop\ApproveVerbaDesktopSignIn::class)->where('requestId', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,verba-desktop-sign-in-approve')->name('desktop.sign_in.approve');
    Route::get('/calls/{staffCall}/window', \App\Actions\Chat\Staff\UI\ShowStaffCallWindow::class)->name('calls.window');
    Route::get('/slack', \App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class)->name('slack.index');
    Route::get('/slack/{slackChannel}', [\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class, 'inSlackChannel'])->name('slack.show');
    Route::middleware('throttle:10,1,slack-connect')->group(function () {
        Route::get('/slack-connect', \App\Actions\Chat\Staff\Slack\Write\StartSlackConnection::class)->name('slack.connect.start');
        Route::get('/slack-connect/callback', \App\Actions\Chat\Staff\Slack\Write\StoreSlackConnection::class)->name('slack.connect.callback');
        Route::delete('/slack-connect', \App\Actions\Chat\Staff\Slack\Write\DisconnectSlackAccount::class)->name('slack.connect.delete');
        Route::post('/slack-connect/private', \App\Actions\Chat\Staff\Slack\Write\StartSlackPrivateConnection::class)->name('slack.connect.private.start');
        Route::delete('/slack-connect/private', \App\Actions\Chat\Staff\Slack\Write\WithdrawSlackPrivateConsent::class)->name('slack.connect.private.delete');
        Route::post('/slack-connect/private/retry', \App\Actions\Chat\Staff\Slack\Write\RetrySlackDirectHistory::class)->name('slack.connect.private.retry');
        Route::post('/slack-connect/ask-link', \App\Actions\Chat\Staff\Slack\Write\RequestSlackLink::class)->name('slack.connect.ask-link');
        Route::post('/slack-connect/event', \App\Actions\Chat\Staff\Slack\Write\RecordVerbaJoinEvent::class)->withoutMiddleware('throttle:10,1,slack-connect')->middleware('throttle:60,1')->name('slack.connect.event');
    });
    Route::get('/notes/open', \App\Actions\Chat\Staff\Notes\ShowStaffNotesPage::class)->name('notes.open');
});

require __DIR__.'/verba_json.php';
