<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-09h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

use Illuminate\Support\Facades\Route;

Route::name('staff.')->middleware('throttle:240,1')->group(function () {
    Route::post('/groups/slack', \App\Actions\Chat\Staff\Slack\Write\StoreSlackPrivateChannel::class)->middleware('throttle:10,1,slack-verbration')->name('groups.slack.store');
    Route::patch('/groups/slack/{slackChannel}/listing', \App\Actions\Chat\Staff\Slack\Write\UpdateSlackPrivateChannelListing::class)->name('groups.slack.listing.update');
    Route::post('/groups/slack/{slackChannel}/join-request', \App\Actions\Chat\Staff\Slack\Write\RequestToJoinSlackPrivateChannel::class)->middleware('throttle:10,1,slack-join-request')->name('groups.slack.join_request.store');
    Route::get('/home', \App\Actions\Chat\Staff\Home\GetStaffHome::class)->name('home');
    Route::prefix('notes')->name('notes.')->middleware('throttle:120,1,verba-notes')->group(function () {
        Route::get('/key', [\App\Actions\Chat\Staff\Notes\ManageStaffNoteKey::class, 'show'])->name('key.show');
        Route::post('/key/open', [\App\Actions\Chat\Staff\Notes\ManageStaffNoteKey::class, 'open'])->name('key.open');
        Route::post('/key', [\App\Actions\Chat\Staff\Notes\ManageStaffNoteKey::class, 'store'])->name('key.store');
        Route::patch('/key/passphrase', [\App\Actions\Chat\Staff\Notes\ManageStaffNoteKey::class, 'updatePassphrase'])->name('key.passphrase');
        Route::post('/key/reset', [\App\Actions\Chat\Staff\Notes\ManageStaffNoteKey::class, 'reset'])->name('key.reset');
        Route::delete('/key', [\App\Actions\Chat\Staff\Notes\ManageStaffNoteKey::class, 'destroy'])->name('key.delete');
        Route::get('/categories', [\App\Actions\Chat\Staff\Notes\SaveStaffNoteCategories::class, 'show'])->name('categories.show');
        Route::put('/categories', [\App\Actions\Chat\Staff\Notes\SaveStaffNoteCategories::class, 'save'])->name('categories.save');
        Route::get('/plain', [\App\Actions\Chat\Staff\Notes\StoreStaffPlainNote::class, 'index'])->name('plain.index');
        Route::get('/plain/{noteId}', [\App\Actions\Chat\Staff\Notes\StoreStaffPlainNote::class, 'show'])->whereUlid('noteId')->name('plain.show');
        Route::put('/plain/{noteId}', [\App\Actions\Chat\Staff\Notes\StoreStaffPlainNote::class, 'save'])->whereUlid('noteId')->name('plain.save');
        Route::delete('/plain/{noteId}', [\App\Actions\Chat\Staff\Notes\StoreStaffPlainNote::class, 'destroy'])->whereUlid('noteId')->name('plain.delete');
        Route::get('/', [\App\Actions\Chat\Staff\Notes\StoreStaffNote::class, 'index'])->name('index');
        Route::get('/{noteId}', [\App\Actions\Chat\Staff\Notes\StoreStaffNote::class, 'show'])->whereUlid('noteId')->name('show');
        Route::put('/{noteId}', [\App\Actions\Chat\Staff\Notes\StoreStaffNote::class, 'save'])->whereUlid('noteId')->name('save');
        Route::delete('/{noteId}', [\App\Actions\Chat\Staff\Notes\StoreStaffNote::class, 'destroy'])->whereUlid('noteId')->name('delete');
    });
    Route::get('/desktop/update', \App\Actions\Chat\Staff\Desktop\GetVerbaDesktopUpdate::class)->middleware('throttle:30,1,verba-desktop-update')->name('desktop.update');
    Route::get('/desktop/update/{platform}/file', \App\Actions\Chat\Staff\Desktop\DownloadVerbaDesktopUpdate::class)->middleware('throttle:20,1,verba-desktop-update-file')->name('desktop.update_file');
    Route::get('/desktop/downloads', \App\Actions\Chat\Staff\Desktop\GetVerbaDesktopDownloads::class)->name('desktop.downloads');
    Route::get('/desktop/download/{platform}', \App\Actions\Chat\Staff\Desktop\DownloadVerbaDesktop::class)->middleware('throttle:20,1,verba-desktop-download')->name('desktop.download');
    Route::get('/conversations', \App\Actions\Chat\Staff\Json\GetStaffConversations::class)->name('conversations.index');
    Route::get('/cache-key', \App\Actions\Chat\Staff\Json\GetStaffChatCacheKey::class)->name('cache_key');
    Route::post('/here', \App\Actions\Chat\Staff\Presence\MarkStaffHere::class)->name('here');
    Route::post('/conversations', \App\Actions\Chat\Staff\StoreStaffConversation::class)->name('conversations.store');
    Route::get('/conversations/{staffConversation}/messages', \App\Actions\Chat\Staff\Json\GetStaffMessages::class)->name('conversations.messages.index');
    Route::get('/conversations/{staffConversation}/slack-messages', \App\Actions\Chat\Staff\Json\GetStaffConversationSlackMessages::class)->name('conversations.slack-messages.index');
    Route::post('/conversations/{staffConversation}/slack-direct', \App\Actions\Chat\Staff\OpenStaffConversationSlackDirect::class)->middleware('throttle:20,1,staff-slack-direct')->name('conversations.slack-direct.store');
    Route::post('/conversations/{staffConversation}/slack-channel', \App\Actions\Chat\Staff\Slack\Write\AttachStaffConversationToSlack::class)->middleware('throttle:5,1,staff-slack-attach')->name('conversations.slack-channel.store');
    Route::get('/search', \App\Actions\Chat\Staff\Json\SearchStaffMessages::class)->middleware('throttle:120,1,verba-search')->name('search');
    Route::get('/conversations/{staffConversation}/search', \App\Actions\Chat\Staff\Json\SearchStaffConversationMessages::class)->middleware('throttle:120,1,verba-conversation-search')->name('conversations.search');
    Route::get('/conversations/{staffConversation}/files-links', \App\Actions\Chat\Staff\Json\GetStaffConversationFilesAndLinks::class)->name('conversations.files-links');
    Route::get('/conversations/{staffConversation}/stats', \App\Actions\Chat\Staff\Json\GetChatStats::class)->middleware('throttle:30,1,verba-stats')->name('conversations.stats');
    Route::post('/conversations/{staffConversation}/messages', \App\Actions\Chat\Staff\SendStaffMessage::class)->name('conversations.messages.store');
    Route::post('/conversations/{staffConversation}/video-chunks', \App\Actions\Chat\Staff\UploadStaffVideoChunk::class)->middleware('throttle:600,1,verba-video-chunks')->name('conversations.video-chunks.store');
    Route::get('/tabs', [\App\Actions\Chat\Staff\StaffChatTabs::class, 'show'])->name('tabs.show');
    Route::post('/tabs', \App\Actions\Chat\Staff\StaffChatTabs::class)->name('tabs.update');
    Route::get('/slack-direct-unread', \App\Actions\Chat\Staff\Json\GetSlackDirectUnread::class)->name('slack.direct-unread');
    Route::get('/slack-desk-unread', \App\Actions\Chat\Staff\Json\GetSlackDeskUnread::class)->name('slack.desk-unread');
    Route::get('/open-channels', \App\Actions\Chat\Staff\Json\GetStaffOpenChannels::class)->name('open_channels.index');
    Route::post('/conversations/{staffConversation}/join', \App\Actions\Chat\Staff\JoinStaffOpenChannel::class)->name('conversations.join');
    Route::post('/conversations/{staffConversation}/archive', \App\Actions\Chat\Staff\ArchiveStaffConversation::class)->name('conversations.archive');
    Route::get('/leavers', \App\Actions\Chat\Staff\Json\GetVerbaLeaversWithChats::class)->name('leavers.index');
    Route::post('/leavers/{user:id}/archive-chats', \App\Actions\Chat\Staff\ArchiveVerbaLeaverChats::class)->middleware('throttle:20,1,verba-leaver-chats')->name('leavers.archive');
    Route::post('/conversations/{staffConversation}/read', \App\Actions\Chat\Staff\MarkStaffConversationRead::class)->name('conversations.read');
    Route::post('/conversations/{staffConversation}/unread', \App\Actions\Chat\Staff\MarkStaffConversationUnread::class)->middleware('throttle:60,1,verba-unread')->name('conversations.unread');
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
    Route::post('/alerts/{staffAlert}/acknowledge', \App\Actions\Chat\Staff\Alert\AcknowledgeStaffAlert::class)->name('alerts.acknowledge');
    Route::post('/alerts/{staffAlert}/resolve', \App\Actions\Chat\Staff\Alert\ResolveStaffAlert::class)->name('alerts.resolve');
    Route::post('/approvals/{verbaApproval}', \App\Actions\Chat\Staff\Assistant\DecideVerbaApproval::class)->middleware('throttle:30,1,verba-approval')->name('approvals.decide');
    Route::post('/questions/{verbaQuestion}/share', \App\Actions\Chat\Staff\Assistant\ShareVerbaAnswer::class)->middleware('throttle:30,1,verba-answer-share')->name('questions.share');
    Route::get('/custom-emojis', \App\Actions\Chat\Staff\Emoji\GetStaffCustomEmojis::class)->name('custom_emojis.index');
    Route::post('/custom-emojis', \App\Actions\Chat\Staff\Emoji\StoreStaffCustomEmoji::class)->middleware('throttle:20,1,verba-custom-emoji')->name('custom_emojis.store');
    Route::delete('/custom-emojis/{slackEmoji:name}', \App\Actions\Chat\Staff\Emoji\RemoveStaffCustomEmoji::class)->middleware('throttle:20,1,verba-custom-emoji')->name('custom_emojis.destroy');
    Route::post('/messages/{staffMessage}/reactions', \App\Actions\Chat\Staff\ToggleStaffMessageReaction::class)->name('messages.reactions.toggle');
    Route::post('/conversations/{staffConversation}/members', \App\Actions\Chat\Staff\AddStaffConversationMembers::class)->middleware('throttle:20,1,staff-desk-invite')->name('conversations.members.store');
    Route::patch('/conversations/{staffConversation}/access', \App\Actions\Chat\Staff\UpdateStaffConversationAccess::class)->middleware('throttle:20,1,staff-desk-access')->name('conversations.access.update');
    Route::post('/conversations/{staffConversation}/leave', \App\Actions\Chat\Staff\LeaveStaffOpenChannel::class)->name('conversations.leave');
    Route::delete('/conversations/{staffConversation}/members/{user:id}', \App\Actions\Chat\Staff\RemoveStaffConversationMember::class)->withoutScopedBindings()->middleware('throttle:30,1,staff-desk-remove')->name('conversations.members.destroy');
    Route::patch('/conversations/{staffConversation}/settings', \App\Actions\Chat\Staff\UpdateStaffConversationSettings::class)->middleware('throttle:20,1,staff-desk-settings')->name('conversations.settings.update');
    Route::post('/conversations/{staffConversation}/image', \App\Actions\Chat\Staff\UpdateStaffConversationImage::class)->middleware('throttle:20,1,staff-desk-image')->name('conversations.image.update');
    Route::delete('/conversations/{staffConversation}/image', \App\Actions\Chat\Staff\UpdateStaffConversationImage::class)->middleware('throttle:20,1,staff-desk-image')->name('conversations.image.destroy');
    Route::patch('/messages/{staffMessage}', \App\Actions\Chat\Staff\EditStaffMessage::class)->middleware('throttle:60,1,staff-message-edit')->name('messages.update');
    Route::delete('/messages/{staffMessage}', \App\Actions\Chat\Staff\DeleteStaffMessage::class)->middleware('throttle:60,1,staff-message-delete')->name('messages.delete');
    Route::post('/messages/{staffMessage}/pin', \App\Actions\Chat\Staff\ToggleStaffMessagePin::class)->middleware('throttle:60,1,staff-message-pin')->name('messages.pin.toggle');
    Route::get('/conversations/{staffConversation}/pins', \App\Actions\Chat\Staff\Json\GetStaffConversationPins::class)->name('conversations.pins.index');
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
    Route::post('/calls/{staffCall}/host', \App\Actions\Chat\Staff\Meeting\MakeStaffMeetingHost::class)->name('calls.host');
    Route::post('/calls/{staffCall}/mute-all', \App\Actions\Chat\Staff\Meeting\MuteAllStaffMeetingParticipants::class)->middleware('throttle:30,1,staff-call-host')->name('calls.mute-all');
    Route::post('/calls/{staffCall}/mute', \App\Actions\Chat\Staff\Meeting\MuteStaffMeetingParticipant::class)->middleware('throttle:60,1,staff-call-host')->name('calls.mute');
    Route::post('/calls/{staffCall}/remove', \App\Actions\Chat\Staff\Meeting\RemoveStaffMeetingParticipant::class)->middleware('throttle:60,1,staff-call-host')->name('calls.remove');
    Route::post('/calls/{staffCall}/screen-share', \App\Actions\Chat\Staff\Meeting\SetStaffMeetingScreenShare::class)->middleware('throttle:60,1,staff-call-host')->name('calls.screen-share');
    Route::post('/calls/{staffCall}/guests/{guest}', \App\Actions\Chat\Staff\Meeting\DecideStaffMeetingGuest::class)->name('calls.guests.decide');
    Route::get('/activity/items', \App\Actions\Chat\Staff\Activity\GetVerbaActivity::class)->name('activity.items');
    Route::get('/activity/unread', [\App\Actions\Chat\Staff\Activity\GetVerbaActivity::class, 'inUnread'])->name('activity.unread');
    Route::post('/activity/seen', \App\Actions\Chat\Staff\Activity\MarkVerbaActivitySeen::class)->name('activity.seen');
    Route::post('/activity/read', \App\Actions\Chat\Staff\Activity\MarkVerbaActivityRead::class)->middleware('throttle:240,1,verba-activity-read')->name('activity.read');
    Route::get('/calls/items', \App\Actions\Chat\Staff\UI\IndexStaffCalls::class)->name('calls.items');
    Route::post('/calls/seen', \App\Actions\Chat\Staff\UI\MarkStaffCallsSeen::class)->name('calls.seen');
    Route::get('/calls/live', \App\Actions\Chat\Staff\Call\GetLiveStaffCalls::class)->name('calls.live');
    Route::post('/calls/{staffCall}/join', \App\Actions\Chat\Staff\Call\JoinStaffCall::class)->name('calls.join');
    Route::post('/calls/{staffCall}/decline', \App\Actions\Chat\Staff\Call\DeclineStaffCall::class)->name('calls.decline');
    Route::post('/calls/{staffCall}/invite', \App\Actions\Chat\Staff\Call\InviteToStaffCall::class)->middleware('throttle:30,1,staff-call-invite')->name('calls.invite');
    Route::post('/calls/{staffCall}/leave', \App\Actions\Chat\Staff\Call\LeaveStaffCall::class)->name('calls.leave');
    Route::post('/calls/{staffCall}/ping', \App\Actions\Chat\Staff\Call\PingStaffCall::class)->name('calls.ping');
    Route::post('/calls/{staffCall}/recording', \App\Actions\Chat\Staff\Call\Recording\StartStaffCallRecording::class)->middleware('throttle:10,1,staff-call-recording')->name('calls.recording.start');
    Route::delete('/calls/{staffCall}/recording', \App\Actions\Chat\Staff\Call\Recording\StopStaffCallRecording::class)->name('calls.recording.stop');
    Route::get('/call-recordings/{staffCallRecording}', \App\Actions\Chat\Staff\Call\Recording\ShowStaffCallRecording::class)->name('calls.recordings.show');
    Route::get('/call-recordings/{staffCallRecording}/audio', \App\Actions\Chat\Staff\Call\Recording\ShowStaffCallRecordingAudio::class)->middleware('throttle:120,1,staff-call-audio')->name('calls.recordings.audio');
    Route::post('/call-recordings/{staffCallRecording}/translate', \App\Actions\Chat\Staff\Call\Recording\TranslateStaffCallRecording::class)->middleware('throttle:30,1,staff-call-translate')->name('calls.recordings.translate');
    Route::get('/calls/{staffCall}/summary', \App\Actions\Chat\Staff\Call\Recording\ShowStaffCallSummary::class)->name('calls.summary');
    Route::get('/slack/{slackChannel}/thread', \App\Actions\Chat\Staff\Json\GetSlackThread::class)->name('slack.thread');
    Route::get('/slack/{slackChannel}/live-message', \App\Actions\Chat\Staff\Json\GetSlackLiveMessage::class)->name('slack.live-message');
    Route::get('/slack/{slackChannel}/versions', \App\Actions\Chat\Staff\Json\GetSlackMessageVersions::class)->name('slack.versions');
    Route::get('/slack/{slackChannel}/members', \App\Actions\Chat\Staff\Json\GetSlackChannelMembers::class)->name('slack.members');
    Route::get('/slack/{slackChannel}/pins', \App\Actions\Chat\Staff\Json\GetSlackChannelPins::class)->name('slack.pins');
    Route::get('/slack/{slackChannel}/files-links', \App\Actions\Chat\Staff\Json\GetSlackChannelFilesAndLinks::class)->name('slack.files-links');
    Route::get('/slack/{slackChannel}/stats', [\App\Actions\Chat\Staff\Json\GetChatStats::class, 'inSlackChannel'])->middleware('throttle:30,1,verba-stats')->name('slack.stats');
    Route::post('/slack/{slackChannel}/read', \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::class)->name('slack.read');
    Route::post('/slack/{slackChannel}/unread', \App\Actions\Chat\Staff\Slack\MarkSlackChannelUnread::class)->middleware('throttle:60,1,verba-unread')->name('slack.unread');
    Route::post('/slack/{slackChannel}/archive', \App\Actions\Chat\Staff\Slack\ArchiveSlackDirect::class)->name('slack.archive');
    Route::post('/slack/{slackChannel}/leave', \App\Actions\Chat\Staff\Slack\LeaveSlackGroupChat::class)->name('slack.leave');
    Route::post('/slack-read-all', [\App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::class, 'inAllChannels'])->name('slack.read-all');
    Route::post('/slack/{slackChannel}/messages', \App\Actions\Chat\Staff\Slack\Write\SendSlackMessage::class)->middleware('throttle:20,1,slack-send')->name('slack.messages.store');
    Route::post('/slack/{slackChannel}/files', \App\Actions\Chat\Staff\Slack\Write\UploadSlackFile::class)->middleware('throttle:60,1,slack-upload')->name('slack.files.upload');
    Route::post('/slack/{slackChannel}/large-files', \App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::class)->middleware('throttle:20,1,slack-upload-large')->name('slack.large-files.start');
    Route::post('/slack/{slackChannel}/large-files/{upload}/complete', [\App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::class, 'inComplete'])->where('upload', '[0-9a-z]{26}')->middleware('throttle:20,1,slack-upload-large')->name('slack.large-files.complete');
    Route::get('/slack/{slackChannel}/large-files/{upload}', [\App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::class, 'inStatus'])->where('upload', '[0-9a-z]{26}')->name('slack.large-files.show');
    Route::post('/slack/{slackChannel}/files/send', \App\Actions\Chat\Staff\Slack\Write\SendSlackFiles::class)->middleware('throttle:20,1,slack-send')->name('slack.files.send');
    Route::post('/slack/{slackChannel}/reactions', \App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessageReaction::class)->middleware('throttle:40,1,slack-react')->name('slack.reactions.toggle');
    Route::post('/slack/{slackChannel}/bring-ask', \App\Actions\Chat\Staff\Slack\Write\AskToBringSlackDirectMessages::class)->middleware('throttle:10,1,slack-bring-ask')->name('slack.bring_ask.store');
    Route::post('/slack/{slackChannel}/forward', \App\Actions\Chat\Staff\Slack\Write\ForwardSlackMessage::class)->middleware('throttle:30,1,staff-forward')->name('slack.forward');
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
    Route::post('/record-cards', \App\Actions\Chat\Staff\Records\GetStaffMessageRecordCards::class)->middleware('throttle:120,1,verba-record-cards')->name('record-cards');
    Route::prefix('/message-records/{source}')->whereIn('source', ['verba', 'slack'])->name('message-records.')->group(function () {
        Route::post('/links', \App\Actions\Chat\Staff\Records\GetStaffMessageLinks::class)->name('links');
        Route::get('/{id}/draft', \App\Actions\Chat\Staff\Records\GetStaffMessageDraft::class)->whereNumber('id')->name('draft');
        Route::post('/{id}/ticket', \App\Actions\Chat\Staff\Records\RaiseTicketFromStaffMessage::class)->whereNumber('id')->middleware('throttle:20,1,verba-message-ticket')->name('ticket.store');
        Route::post('/{id}/ticket-comment', \App\Actions\Chat\Staff\Records\AddStaffMessageToTicket::class)->whereNumber('id')->middleware('throttle:20,1,verba-message-ticket')->name('ticket-comment.store');
    });
    Route::get('/slack-channels', \App\Actions\Chat\Staff\Json\GetSlackPublicChannelDirectory::class)->name('slack.directory');
    Route::post('/slack-channels', \App\Actions\Chat\Staff\Slack\Write\StoreSlackPublicChannel::class)->middleware('throttle:10,1,slack-channel-create')->name('slack.channels.store');
    Route::patch('/slack/{slackChannel}/channel', \App\Actions\Chat\Staff\Slack\Write\UpdateSlackPublicChannel::class)->middleware('throttle:20,1,slack-channel-update')->name('slack.channels.update');
    Route::get('/slack/{slackChannel}/detach', [\App\Actions\Chat\Staff\Slack\DetachSlackChannel::class, 'inPreview'])->name('slack.detach.show');
    Route::post('/slack/{slackChannel}/detach', \App\Actions\Chat\Staff\Slack\DetachSlackChannel::class)->middleware('throttle:5,1,slack-channel-detach')->name('slack.detach.store');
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
