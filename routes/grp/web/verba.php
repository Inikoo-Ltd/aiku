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
    Route::get('/c/{staffConversation}', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inConversation'])->name('show');
    Route::get('/ops', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('ops.index');
    Route::get('/ops/c/{staffConversation}', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inConversation'])->name('ops.show');
    Route::get('/groups', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('groups.index');
    Route::get('/groups/c/{staffConversation}', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inConversation'])->name('groups.show');
    Route::get('/groups/slack/{slackChannel}', [\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class, 'inPrivateSlackChannel'])->name('groups.slack.show');
    Route::get('/d/slack/{slackChannel}', [\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class, 'inDirectSlackChannel'])->name('direct.slack.show');
    Route::post('/groups/slack', \App\Actions\Chat\Staff\Slack\Write\StoreSlackPrivateChannel::class)->middleware('throttle:10,1,slack-verbration')->name('groups.slack.store');
    Route::patch('/groups/slack/{slackChannel}/listing', \App\Actions\Chat\Staff\Slack\Write\UpdateSlackPrivateChannelListing::class)->name('groups.slack.listing.update');
    Route::post('/groups/slack/{slackChannel}/join-request', \App\Actions\Chat\Staff\Slack\Write\RequestToJoinSlackPrivateChannel::class)->middleware('throttle:10,1,slack-join-request')->name('groups.slack.join_request.store');
    Route::get('/home', \App\Actions\Chat\Staff\Home\GetStaffHome::class)->name('home');
    Route::get('/conversations', \App\Actions\Chat\Staff\Json\GetStaffConversations::class)->name('conversations.index');
    Route::get('/cache-key', \App\Actions\Chat\Staff\Json\GetStaffChatCacheKey::class)->name('cache_key');
    Route::post('/conversations', \App\Actions\Chat\Staff\StoreStaffConversation::class)->name('conversations.store');
    Route::get('/conversations/{staffConversation}/messages', \App\Actions\Chat\Staff\Json\GetStaffMessages::class)->name('conversations.messages.index');
    Route::get('/conversations/{staffConversation}/slack-messages', \App\Actions\Chat\Staff\Json\GetStaffConversationSlackMessages::class)->name('conversations.slack-messages.index');
    Route::post('/conversations/{staffConversation}/slack-direct', \App\Actions\Chat\Staff\OpenStaffConversationSlackDirect::class)->middleware('throttle:20,1,staff-slack-direct')->name('conversations.slack-direct.store');
    Route::get('/conversations/{staffConversation}/search', \App\Actions\Chat\Staff\Json\SearchStaffConversationMessages::class)->middleware('throttle:120,1,verba-conversation-search')->name('conversations.search');
    Route::get('/conversations/{staffConversation}/files-links', \App\Actions\Chat\Staff\Json\GetStaffConversationFilesAndLinks::class)->name('conversations.files-links');
    Route::get('/conversations/{staffConversation}/stats', \App\Actions\Chat\Staff\Json\GetChatStats::class)->middleware('throttle:30,1,verba-stats')->name('conversations.stats');
    Route::post('/conversations/{staffConversation}/messages', \App\Actions\Chat\Staff\SendStaffMessage::class)->name('conversations.messages.store');
    Route::get('/tabs', [\App\Actions\Chat\Staff\StaffChatTabs::class, 'show'])->name('tabs.show');
    Route::post('/tabs', \App\Actions\Chat\Staff\StaffChatTabs::class)->name('tabs.update');
    Route::get('/slack-direct-unread', \App\Actions\Chat\Staff\Json\GetSlackDirectUnread::class)->name('slack.direct-unread');
    Route::get('/slack-desk-unread', \App\Actions\Chat\Staff\Json\GetSlackDeskUnread::class)->name('slack.desk-unread');
    Route::get('/open-channels', \App\Actions\Chat\Staff\Json\GetStaffOpenChannels::class)->name('open_channels.index');
    Route::post('/conversations/{staffConversation}/join', \App\Actions\Chat\Staff\JoinStaffOpenChannel::class)->name('conversations.join');
    Route::post('/conversations/{staffConversation}/archive', \App\Actions\Chat\Staff\ArchiveStaffConversation::class)->name('conversations.archive');
    Route::post('/conversations/{staffConversation}/read', \App\Actions\Chat\Staff\MarkStaffConversationRead::class)->name('conversations.read');
    Route::post('/conversations/{staffConversation}/typing', \App\Actions\Chat\Staff\SendStaffTyping::class)->middleware('throttle:30,1,staff-typing')->name('conversations.typing');
    Route::post('/delivered', \App\Actions\Chat\Staff\MarkStaffConversationsDelivered::class)->middleware('throttle:60,1,staff-delivered')->name('conversations.delivered');
    Route::post('/wallpaper', \App\Actions\Chat\Staff\SetStaffChatWallpaper::class)->name('wallpaper.update');
    Route::post('/wallpaper/seen', \App\Actions\Chat\Staff\MarkStaffChatWallpapersSeen::class)->name('wallpaper.seen');
    Route::post('/conversations/{staffConversation}/watch', \App\Actions\Chat\Staff\ToggleStaffConversationWatch::class)->name('conversations.watch');
    Route::post('/conversations/{staffConversation}/mute', \App\Actions\Chat\Staff\Team\ToggleStaffConversationMute::class)->name('conversations.mute');
    Route::get('/conversations/{staffConversation}/team-room', \App\Actions\Chat\Staff\Team\Referendum\GetStaffTeamRoom::class)->name('conversations.team-room');
    Route::get('/conversations/{staffConversation}/desk-room', \App\Actions\Chat\Staff\Json\GetStaffDeskRoom::class)->name('conversations.desk-room');
    Route::post('/conversations/{staffConversation}/team-votes', \App\Actions\Chat\Staff\Team\Referendum\StoreStaffTeamReferendum::class)->name('conversations.team-votes.store');
    Route::post('/team-votes/{staffTeamReferendum}/options', \App\Actions\Chat\Staff\Team\Referendum\StoreStaffTeamReferendumOption::class)->name('team-votes.options.store');
    Route::post('/team-votes/{staffTeamReferendum}/vote', \App\Actions\Chat\Staff\Team\Referendum\CastStaffTeamReferendumVote::class)->name('team-votes.vote');
    Route::post('/approvals/{verbaApproval}', \App\Actions\Chat\Staff\Assistant\DecideVerbaApproval::class)->middleware('throttle:30,1,verba-approval')->name('approvals.decide');
    Route::post('/questions/{verbaQuestion}/share', \App\Actions\Chat\Staff\Assistant\ShareVerbaAnswer::class)->middleware('throttle:30,1,verba-answer-share')->name('questions.share');
    Route::post('/messages/{staffMessage}/reactions', \App\Actions\Chat\Staff\ToggleStaffMessageReaction::class)->name('messages.reactions.toggle');
    Route::post('/messages/{staffMessage}/forward', \App\Actions\Chat\Staff\ForwardStaffMessage::class)->middleware('throttle:30,1,staff-forward')->name('messages.forward');
    Route::post('/messages/{staffMessage}/voice/listened', \App\Actions\Chat\Staff\Voice\MarkStaffVoiceMessageListened::class)->name('messages.voice.listened');
    Route::post('/voice/transcribe', \App\Actions\Chat\Staff\Voice\TranscribeVoiceNote::class)->middleware('throttle:20,1,staff-voice-transcribe')->name('voice.transcribe');
    Route::post('/context', \App\Actions\Chat\Staff\OpenStaffContextConversation::class)->name('context.open');
    Route::post('/team/toggle', \App\Actions\Chat\Staff\ToggleStaffTeamMember::class)->name('team.toggle');
    Route::get('/coworkers', \App\Actions\Chat\Staff\Json\GetStaffCoworkers::class)->middleware('cache.headers:private;no_cache;etag')->name('coworkers.index');
    Route::get('/people/{user:id}', \App\Actions\Chat\Staff\Json\GetStaffProfileCard::class)->name('people.show');
    Route::post('/people/{user:id}/nickname', \App\Actions\Chat\Staff\SetStaffNickname::class)->middleware('throttle:60,1,staff-nickname')->name('people.nickname');
    Route::get('/gifs', \App\Actions\Chat\Staff\Json\SearchGifs::class)->name('gifs.search');
    Route::post('/conversations/{staffConversation}/calls', \App\Actions\Chat\Staff\Call\StartStaffCall::class)->middleware('throttle:6,1,staff-call-start')->name('conversations.calls.store');
    Route::post('/meetings', \App\Actions\Chat\Staff\Meeting\StoreStaffMeeting::class)->middleware('throttle:10,1,staff-meeting-create')->name('meetings.store');
    Route::delete('/meetings/{staffMeeting}', \App\Actions\Chat\Staff\Meeting\EndStaffMeeting::class)->name('meetings.destroy');
    Route::post('/calls/{staffCall}/link', \App\Actions\Chat\Staff\Meeting\ShareStaffCallLink::class)->name('calls.link');
    Route::post('/calls/{staffCall}/lock', \App\Actions\Chat\Staff\Meeting\LockStaffMeeting::class)->name('calls.lock');
    Route::post('/calls/{staffCall}/guests/{guest}', \App\Actions\Chat\Staff\Meeting\DecideStaffMeetingGuest::class)->name('calls.guests.decide');
    Route::get('/activity', \App\Actions\Chat\Staff\UI\ShowStaffMessaging::class)->name('activity');
    Route::get('/activity/items', \App\Actions\Chat\Staff\Activity\GetVerbaActivity::class)->name('activity.items');
    Route::get('/activity/unread', [\App\Actions\Chat\Staff\Activity\GetVerbaActivity::class, 'inUnread'])->name('activity.unread');
    Route::post('/activity/seen', \App\Actions\Chat\Staff\Activity\MarkVerbaActivitySeen::class)->name('activity.seen');
    Route::post('/activity/read', \App\Actions\Chat\Staff\Activity\MarkVerbaActivityRead::class)->middleware('throttle:240,1,verba-activity-read')->name('activity.read');
    Route::get('/calls', [\App\Actions\Chat\Staff\UI\ShowStaffMessaging::class, 'inCalls'])->name('calls.index');
    Route::get('/calls/items', \App\Actions\Chat\Staff\UI\IndexStaffCalls::class)->name('calls.items');
    Route::post('/calls/seen', \App\Actions\Chat\Staff\UI\MarkStaffCallsSeen::class)->name('calls.seen');
    Route::get('/access', \App\Actions\Chat\Staff\Access\IndexStaffMessageAccessRequests::class)->name('access.index');
    Route::post('/access', \App\Actions\Chat\Staff\Access\StoreStaffMessageAccessRequest::class)->name('access.store');
    Route::get('/access/{staffMessageAccessRequest}', \App\Actions\Chat\Staff\Access\ShowStaffMessageAccessRequest::class)->name('access.show');
    Route::post('/access/{staffMessageAccessRequest}/approve', \App\Actions\Chat\Staff\Access\DecideStaffMessageAccessRequest::class)->name('access.approve');
    Route::post('/access/{staffMessageAccessRequest}/end', [\App\Actions\Chat\Staff\Access\DecideStaffMessageAccessRequest::class, 'inEnd'])->name('access.end');
    Route::get('/access/{staffMessageAccessRequest}/conversations', \App\Actions\Chat\Staff\Access\ViewStaffMessageAccess::class)->name('access.conversations.index');
    Route::get('/access/{staffMessageAccessRequest}/conversations/{source}/{conversationId}', [\App\Actions\Chat\Staff\Access\ViewStaffMessageAccess::class, 'inConversation'])->where(['source' => 'verba|slack', 'conversationId' => '[0-9]{1,18}'])->name('access.conversations.show');
    Route::get('/settings', \App\Actions\Chat\Staff\UI\IndexVerbaChannelSettings::class)->name('settings.index');
    Route::patch('/settings/channels/{slackChannel}', \App\Actions\Chat\Staff\UpdateVerbaChannelSettings::class)->name('settings.channels.update');
    Route::post('/settings/teams', \App\Actions\Chat\Staff\Team\StoreStaffTeam::class)->name('settings.teams.store');
    Route::post('/settings/teams/{staffConversation}', \App\Actions\Chat\Staff\Team\UpdateStaffTeam::class)->name('settings.teams.update');
    Route::post('/conversations/{staffConversation}/help', \App\Actions\Chat\Staff\Help\GrantStaffHelp::class)->middleware('throttle:10,1,staff-help-grant')->name('conversations.help.store');
    Route::post('/help/{staffHelpGrant}/start', \App\Actions\Chat\Staff\Help\StartStaffHelp::class)->name('help.start');
    Route::post('/help/{staffHelpGrant}/pulse', \App\Actions\Chat\Staff\Help\PulseStaffHelp::class)->middleware('throttle:300,1,staff-help-pulse')->name('help.pulse');
    Route::patch('/help/{staffHelpGrant}/mode', \App\Actions\Chat\Staff\Help\UpdateStaffHelpMode::class)->middleware('throttle:30,1,staff-help-mode')->name('help.mode.update');
    Route::delete('/help/{staffHelpGrant}', \App\Actions\Chat\Staff\Help\EndStaffHelp::class)->name('help.destroy');
    Route::get('/help/{staffHelpGrant}', \App\Actions\Chat\Staff\Help\UI\ShowStaffHelpGrant::class)->name('help.show');
    Route::get('/calls/live', \App\Actions\Chat\Staff\Call\GetLiveStaffCalls::class)->name('calls.live');
    Route::get('/calls/{staffCall}/window', \App\Actions\Chat\Staff\UI\ShowStaffCallWindow::class)->name('calls.window');
    Route::post('/calls/{staffCall}/join', \App\Actions\Chat\Staff\Call\JoinStaffCall::class)->name('calls.join');
    Route::post('/calls/{staffCall}/decline', \App\Actions\Chat\Staff\Call\DeclineStaffCall::class)->name('calls.decline');
    Route::post('/calls/{staffCall}/invite', \App\Actions\Chat\Staff\Call\InviteToStaffCall::class)->middleware('throttle:30,1,staff-call-invite')->name('calls.invite');
    Route::post('/calls/{staffCall}/leave', \App\Actions\Chat\Staff\Call\LeaveStaffCall::class)->name('calls.leave');
    Route::post('/calls/{staffCall}/ping', \App\Actions\Chat\Staff\Call\PingStaffCall::class)->name('calls.ping');
    Route::post('/calls/{staffCall}/recording', \App\Actions\Chat\Staff\Call\Recording\StartStaffCallRecording::class)->middleware('throttle:10,1,staff-call-recording')->name('calls.recording.start');
    Route::delete('/calls/{staffCall}/recording', \App\Actions\Chat\Staff\Call\Recording\StopStaffCallRecording::class)->name('calls.recording.stop');
    Route::get('/call-recordings/{staffCallRecording}', \App\Actions\Chat\Staff\Call\Recording\ShowStaffCallRecording::class)->name('calls.recordings.show');
    Route::get('/call-recordings/{staffCallRecording}/audio', \App\Actions\Chat\Staff\Call\Recording\ShowStaffCallRecordingAudio::class)->middleware('throttle:120,1,staff-call-audio')->name('calls.recordings.audio');
    Route::get('/calls/{staffCall}/summary', \App\Actions\Chat\Staff\Call\Recording\ShowStaffCallSummary::class)->name('calls.summary');
    Route::get('/slack', \App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class)->name('slack.index');
    Route::get('/slack/{slackChannel}', [\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::class, 'inSlackChannel'])->name('slack.show');
    Route::get('/slack/{slackChannel}/thread', \App\Actions\Chat\Staff\Json\GetSlackThread::class)->name('slack.thread');
    Route::get('/slack/{slackChannel}/live-message', \App\Actions\Chat\Staff\Json\GetSlackLiveMessage::class)->name('slack.live-message');
    Route::get('/slack/{slackChannel}/versions', \App\Actions\Chat\Staff\Json\GetSlackMessageVersions::class)->name('slack.versions');
    Route::get('/slack/{slackChannel}/pins', \App\Actions\Chat\Staff\Json\GetSlackChannelPins::class)->name('slack.pins');
    Route::get('/slack/{slackChannel}/files-links', \App\Actions\Chat\Staff\Json\GetSlackChannelFilesAndLinks::class)->name('slack.files-links');
    Route::get('/slack/{slackChannel}/stats', [\App\Actions\Chat\Staff\Json\GetChatStats::class, 'inSlackChannel'])->middleware('throttle:30,1,verba-stats')->name('slack.stats');
    Route::post('/slack/{slackChannel}/read', \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::class)->name('slack.read');
    Route::post('/slack-read-all', [\App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::class, 'inAllChannels'])->name('slack.read-all');
    Route::middleware('throttle:10,1,slack-connect')->group(function () {
        Route::get('/slack-connect', \App\Actions\Chat\Staff\Slack\Write\StartSlackConnection::class)->name('slack.connect.start');
        Route::get('/slack-connect/callback', \App\Actions\Chat\Staff\Slack\Write\StoreSlackConnection::class)->name('slack.connect.callback');
        Route::delete('/slack-connect', \App\Actions\Chat\Staff\Slack\Write\DisconnectSlackAccount::class)->name('slack.connect.delete');
        Route::post('/slack-connect/private', \App\Actions\Chat\Staff\Slack\Write\StartSlackPrivateConnection::class)->name('slack.connect.private.start');
        Route::delete('/slack-connect/private', \App\Actions\Chat\Staff\Slack\Write\WithdrawSlackPrivateConsent::class)->name('slack.connect.private.delete');
        Route::post('/slack-connect/ask-link', \App\Actions\Chat\Staff\Slack\Write\RequestSlackLink::class)->name('slack.connect.ask-link');
        Route::post('/slack-connect/event', \App\Actions\Chat\Staff\Slack\Write\RecordVerbaJoinEvent::class)->withoutMiddleware('throttle:10,1,slack-connect')->middleware('throttle:60,1')->name('slack.connect.event');
    });
    Route::post('/slack/{slackChannel}/messages', \App\Actions\Chat\Staff\Slack\Write\SendSlackMessage::class)->middleware('throttle:20,1,slack-send')->name('slack.messages.store');
    Route::post('/slack/{slackChannel}/files', \App\Actions\Chat\Staff\Slack\Write\UploadSlackFile::class)->middleware('throttle:60,1,slack-upload')->name('slack.files.upload');
    Route::post('/slack/{slackChannel}/large-files', \App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::class)->middleware('throttle:20,1,slack-upload-large')->name('slack.large-files.start');
    Route::post('/slack/{slackChannel}/large-files/{upload}/complete', [\App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::class, 'inComplete'])->where('upload', '[0-9a-z]{26}')->middleware('throttle:20,1,slack-upload-large')->name('slack.large-files.complete');
    Route::get('/slack/{slackChannel}/large-files/{upload}', [\App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::class, 'inStatus'])->where('upload', '[0-9a-z]{26}')->name('slack.large-files.show');
    Route::post('/slack/{slackChannel}/files/send', \App\Actions\Chat\Staff\Slack\Write\SendSlackFiles::class)->middleware('throttle:20,1,slack-send')->name('slack.files.send');
    Route::post('/slack/{slackChannel}/reactions', \App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessageReaction::class)->middleware('throttle:40,1,slack-react')->name('slack.reactions.toggle');
    Route::post('/slack/{slackChannel}/pin', \App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessagePin::class)->middleware('throttle:30,1,slack-pin')->name('slack.pin.toggle');
    Route::post('/slack/{slackChannel}/bookmarks', \App\Actions\Chat\Staff\Slack\Write\AddSlackChannelBookmark::class)->middleware('throttle:20,1,slack-bookmark')->name('slack.bookmarks.store');
    Route::patch('/slack/{slackChannel}/bookmarks/{bookmark}', \App\Actions\Chat\Staff\Slack\Write\EditSlackChannelBookmark::class)->middleware('throttle:20,1,slack-bookmark')->scopeBindings()->name('slack.bookmarks.update');
    Route::delete('/slack/{slackChannel}/bookmarks/{bookmark}', \App\Actions\Chat\Staff\Slack\Write\RemoveSlackChannelBookmark::class)->middleware('throttle:20,1,slack-bookmark')->scopeBindings()->name('slack.bookmarks.delete');
    Route::get('/slack/{slackChannel}/messages/own-text', \App\Actions\Chat\Staff\Slack\Write\GetOwnSlackMessageText::class)->middleware('throttle:60,1,slack-edit-text')->name('slack.messages.own-text');
    Route::patch('/slack/{slackChannel}/messages', \App\Actions\Chat\Staff\Slack\Write\EditSlackMessage::class)->middleware('throttle:20,1,slack-edit')->name('slack.messages.update');
    Route::delete('/slack/{slackChannel}/messages', \App\Actions\Chat\Staff\Slack\Write\DeleteSlackMessage::class)->middleware('throttle:20,1,slack-edit')->name('slack.messages.delete');
    Route::middleware('throttle:30,1,verba-scheduled')->group(function () {
        Route::post('/slack/{slackChannel}/scheduled', [\App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage::class, 'inSlackChannel'])->name('slack.scheduled.store');
        Route::post('/conversations/{staffConversation}/scheduled', [\App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage::class, 'inConversation'])->name('conversations.scheduled.store');
        Route::patch('/scheduled/{staffMessageSchedule}', \App\Actions\Chat\Staff\Scheduled\UpdateStaffMessageSchedule::class)->name('scheduled.update');
        Route::delete('/scheduled/{staffMessageSchedule}', [\App\Actions\Chat\Staff\Scheduled\UpdateStaffMessageSchedule::class, 'inCancel'])->name('scheduled.cancel');
        Route::post('/scheduled/{staffMessageSchedule}/send', \App\Actions\Chat\Staff\Scheduled\SendStaffMessageSchedule::class)->name('scheduled.send');
        Route::post('/slack/{slackChannel}/reminders', [\App\Actions\Chat\Staff\Scheduled\StoreStaffMessageReminder::class, 'inSlackChannel'])->name('slack.reminders.store');
        Route::post('/messages/{staffMessage}/reminders', [\App\Actions\Chat\Staff\Scheduled\StoreStaffMessageReminder::class, 'inStaffMessage'])->name('messages.reminders.store');
    });
    Route::get('/scheduled', \App\Actions\Chat\Staff\Scheduled\GetStaffMessageSchedules::class)->name('scheduled.index');
    Route::prefix('/message-records/{source}')->whereIn('source', ['verba', 'slack'])->name('message-records.')->group(function () {
        Route::post('/links', \App\Actions\Chat\Staff\Records\GetStaffMessageLinks::class)->name('links');
        Route::get('/{id}/draft', \App\Actions\Chat\Staff\Records\GetStaffMessageDraft::class)->whereNumber('id')->name('draft');
        Route::post('/{id}/ticket', \App\Actions\Chat\Staff\Records\RaiseTicketFromStaffMessage::class)->whereNumber('id')->middleware('throttle:20,1,verba-message-ticket')->name('ticket.store');
        Route::post('/{id}/ticket-comment', \App\Actions\Chat\Staff\Records\AddStaffMessageToTicket::class)->whereNumber('id')->middleware('throttle:20,1,verba-message-ticket')->name('ticket-comment.store');
    });
    Route::get('/slack-channels', \App\Actions\Chat\Staff\Json\GetSlackPublicChannelDirectory::class)->name('slack.directory');
    Route::post('/slack-channels', \App\Actions\Chat\Staff\Slack\Write\StoreSlackPublicChannel::class)->middleware('throttle:10,1,slack-channel-create')->name('slack.channels.store');
    Route::patch('/slack/{slackChannel}/channel', \App\Actions\Chat\Staff\Slack\Write\UpdateSlackPublicChannel::class)->middleware('throttle:20,1,slack-channel-update')->name('slack.channels.update');
});

Route::name('staff.')->middleware('throttle:120,1,slack-search')->group(function () {
    Route::get('/slack-search', \App\Actions\Chat\Staff\Json\SearchSlackMessages::class)->name('slack.search');
    Route::get('/slack-search/people', [\App\Actions\Chat\Staff\Json\SearchSlackMessages::class, 'inPeople'])->name('slack.search.people');
});

Route::post('slack/messages/{slackMessage}/voice/listened', \App\Actions\Chat\Staff\Voice\MarkSlackVoiceMessageListened::class)
    ->whereNumber('slackMessage')
    ->middleware('throttle:240,1,slack-voice-listened')
    ->name('staff.slack.voice.listened');

Route::get('messages/{staffMessage}/voice', \App\Actions\Chat\Staff\Voice\ShowStaffVoiceMessageAudio::class)
    ->whereNumber('staffMessage')
    ->middleware('throttle:900,1,staff-voice-audio')
    ->name('staff.messages.voice.show');

Route::get('messages/{staffMessage}/file', \App\Actions\Chat\Staff\UI\ShowStaffMessageFile::class)
    ->whereNumber('staffMessage')
    ->middleware('throttle:900,1,staff-message-files')
    ->name('staff.messages.file.show');

Route::get('messages/{staffMessage}/attachments/{index}', [\App\Actions\Chat\Staff\UI\ShowStaffMessageFile::class, 'inAttachment'])
    ->whereNumber('staffMessage')
    ->whereNumber('index')
    ->middleware('throttle:900,1,staff-message-files')
    ->name('staff.messages.attachments.show');

Route::get('slack/messages/{slackMessage}/files/{slackFile}', \App\Actions\Chat\Staff\UI\ShowSlackMessageFile::class)
    ->whereNumber('slackMessage')
    ->where('slackFile', \App\Actions\Chat\Staff\Slack\GetSlackMessageFiles::ID_PATTERN)
    ->middleware('throttle:900,1,slack-files')
    ->name('staff.slack.files.show');
