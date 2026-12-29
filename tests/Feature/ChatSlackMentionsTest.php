<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Activity\GetVerbaActivity;
use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Events\BroadcastPersonalNotification;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use App\Notifications\SlackMentionNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    Event::fake([BroadcastPersonalNotification::class]);
    $this->group = createGroup();
    $this->s     = Str::upper(Str::random(6));

    $this->person = function (string $key, ?array $channels = ['browser']) {
        $user = User::factory()->create([
            'group_id'    => $this->group->id,
            'language_id' => User::where('group_id', $this->group->id)->value('language_id') ?? 1,
            'nickname'    => ucfirst(strtolower($key)).$this->s,
            'settings'    => $channels === null ? [] : ['notifications' => ['slack_mention' => $channels]],
        ]);
        SlackUser::create(['slack_id' => "U$key{$this->s}", 'user_id' => $user->id, 'email' => $user->email, 'real_name' => ucfirst(strtolower($key)).' Slack']);
        ($this->general ?? null)?->members()->create(['slack_user_id' => "U$key{$this->s}"]);

        return $user;
    };
    $this->ann  = ($this->person)('ANN');
    $this->bob  = ($this->person)('BOB');
    $this->cat  = ($this->person)('CAT');
    $this->ann->refresh();

    $channel        = fn (string $key, array $attributes = []) => SlackChannel::create(array_merge(['group_id' => $this->group->id, 'slack_id' => "C$key{$this->s}", 'name' => strtolower($key)."-{$this->s}", 'is_member' => true], $attributes));
    $this->general  = $channel('GENERAL');
    collect(['ANN', 'BOB', 'CAT'])->each(fn (string $key) => $this->general->members()->create(['slack_user_id' => "U$key{$this->s}"]));
    $this->ignored  = $channel('IGNORED', ['is_ignored' => true]);
    $this->private  = $channel('PRIVATE', ['is_public' => false]);

    $this->ts    = fn (int $n) => sprintf('%d.%06d', now()->timestamp, $n);
    $this->event = fn (SlackChannel $channel, string $ts, string $text, array $extra = []) => StoreSlackMessage::make()->handle(array_merge([
        'type'         => 'message',
        'channel'      => $channel->slack_id,
        'channel_type' => 'channel',
        'user'         => "UANN{$this->s}",
        'text'         => $text,
        'ts'           => $ts,
    ], $extra));
    $this->edit = fn (SlackChannel $channel, string $ts, string $text, int $seconds) => StoreSlackMessage::make()->handle([
        'type'         => 'message',
        'subtype'      => 'message_changed',
        'channel'      => $channel->slack_id,
        'channel_type' => 'channel',
        'message'      => ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => $text, 'ts' => $ts, 'edited' => ['user' => "UANN{$this->s}", 'ts' => sprintf('%d.000000', now()->timestamp + $seconds)]],
    ]);
    $this->mentions = fn (User $user) => $user->notifications()->where('type', SlackMentionNotification::class)->get();
});

test('a live Slack mention rings the bell of the linked aiku user with the author, a plain excerpt and a link to the message, INI-445', function () {
    $message = ($this->event)($this->general, ($this->ts)(1), "Hi <@UBOB{$this->s}>, the *blue* pallets are in <#{$this->general->slack_id}>");

    $notifications = ($this->mentions)($this->bob);
    expect($notifications)->toHaveCount(1)
        ->and($notifications[0]->data['title'])->toBe("Ann{$this->s} mentioned you in #general-{$this->s}")
        ->and($notifications[0]->data['body'])->toBe("Hi @Bob{$this->s}, the blue pallets are in #general-{$this->s}")
        ->and($notifications[0]->data['slack_message_id'])->toBe($message->id)
        ->and($notifications[0]->data['route'])->toBe(route('grp.chat.staff.slack.show', ['slackChannel' => $this->general->id, 'around' => $message->ts]))
        ->and(($this->mentions)($this->cat))->toHaveCount(0);
    Event::assertDispatched(BroadcastPersonalNotification::class, fn ($event) => $event->userId === $this->bob->id);
});

test('a mention in a thread reply links to the reply inside its thread, INI-445', function () {
    $parent = ($this->event)($this->general, ($this->ts)(1), 'Question');
    $reply  = ($this->event)($this->general, ($this->ts)(2), "<@UBOB{$this->s}|bob> can you check?", ['thread_ts' => $parent->ts]);

    expect(($this->mentions)($this->bob)->first()->data['route'])
        ->toBe(route('grp.chat.staff.slack.show', ['slackChannel' => $this->general->id, 'around' => $parent->ts, 'thread' => $parent->ts, 'reply' => $reply->ts]));
});

test('Slack mentions are off until the person picks a channel on their profile, INI-445', function () {
    $quiet = ($this->person)('DAN', null);
    $none  = ($this->person)('EVE', []);
    ($this->event)($this->general, ($this->ts)(1), "<@UDAN{$this->s}> <@UEVE{$this->s}> <@UBOB{$this->s}>");

    expect(($this->mentions)($quiet))->toHaveCount(0)
        ->and(($this->mentions)($none))->toHaveCount(0)
        ->and(($this->mentions)($this->bob))->toHaveCount(1);
});

test('a public V·Desk the person has not joined tells them only what is for them alone: a mention and a reply in their thread, never @channel or other messages (verba-platforms.md L28)', function () {
    $row     = fn () => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($this->bob->fresh()))->firstWhere('id', $this->general->id);
    $number  = function () {
        StaffUnreadNumber::forgetSlack($this->bob->id);

        return StaffUnreadNumber::of($this->bob->fresh());
    };
    $minute  = now()->addMinute()->timestamp;
    $later   = fn (int $n) => sprintf('%d.%06d', $minute, $n);
    $told    = fn () => Event::dispatched(\App\Events\SlackDeskCountsChanged::class)->map(fn (array $event) => $event[0]->userIds)->flatten()->filter(fn (int $id) => $id === $this->bob->id)->count();
    $notices = fn () => Event::dispatched(\App\Events\BroadcastSlackNotice::class)->map(fn (array $event) => $event[0])->filter(fn ($notice) => $notice->userId === $this->bob->id)->values();
    Event::fake([BroadcastPersonalNotification::class, \App\Events\BroadcastSlackNotice::class, \App\Events\SlackDeskCountsChanged::class]);
    \Illuminate\Support\Facades\Queue::fake();
    $row();
    $before = $number();
    $this->general->members()->where('slack_user_id', "UBOB{$this->s}")->delete();

    ($this->event)($this->general, $later(1), 'Nothing for Bob');
    ($this->event)($this->general, $later(2), 'Everyone <!channel> and <!here>');
    expect($row())->toMatchArray(['is_joined' => false, 'unread_count' => 2, 'unread_mentions' => 0])
        ->and($told())->toBe(0)
        ->and($notices())->toHaveCount(0);

    ($this->event)($this->general, $later(3), "<@UBOB{$this->s}> are you there");
    expect($row()['unread_mentions'])->toBe(1)
        ->and($number())->toBe($before + 1)
        ->and(($this->mentions)($this->bob))->toHaveCount(1)
        ->and($told())->toBe(1);

    $root = ($this->event)($this->general, $later(4), 'Bob asks', ['user' => "UBOB{$this->s}"]);
    $answer = ($this->event)($this->general, $later(5), 'Ann answers', ['thread_ts' => $root->ts]);
    expect($row()['unread_mentions'])->toBe(2)
        ->and($told())->toBe(2)
        ->and(($this->mentions)($this->bob))->toHaveCount(1);
    \App\Actions\Chat\Staff\Slack\PushSlackPublicMentions::assertPushedWith([$answer->id, [], [$this->bob->id]]);

    $other = ($this->event)($this->general, $later(6), 'Ann asks');
    ($this->event)($this->general, $later(7), 'Cat answers Ann', ['user' => "UCAT{$this->s}", 'thread_ts' => $other->ts]);
    ($this->event)($this->general, $later(8), 'Bob answers himself', ['user' => "UBOB{$this->s}", 'thread_ts' => $root->ts]);
    expect($row()['unread_mentions'])->toBe(2)->and($told())->toBe(2);

    $markRead = fn (string $ts) => \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::make()->handle($this->bob, $this->general, $ts);
    $markRead($root->ts);
    expect($row()['unread_mentions'])->toBe(1);
    $markRead($other->ts);
    expect($row()['unread_mentions'])->toBe(0)->and($number())->toBe($before);

    $remove  = fn (string $ts) => StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => $this->general->slack_id, 'channel_type' => 'channel', 'deleted_ts' => $ts]);
    $current = fn () => StaffUnreadNumber::of($this->bob->fresh());
    ($this->event)($this->general, $later(9), "<@UBOB{$this->s}> once more");
    ($this->event)($this->general, $later(10), 'Ann answers again', ['thread_ts' => $root->ts]);
    ($this->event)($this->general, $later(11), "<@UBOB{$this->s}> and this");
    expect($row()['unread_mentions'])->toBe(3)->and($current())->toBe($before + 3)->and($told())->toBe(5);
    $remove($later(9));
    expect($current())->toBe($before + 2)->and($told())->toBe(6);
    $remove($later(10));
    expect($current())->toBe($before + 1)->and($told())->toBe(7);
    ($this->edit)($this->general, $later(11), 'Not for Bob after all', 5);
    expect($row()['unread_mentions'])->toBe(0)->and($current())->toBe($before)->and($told())->toBe(8);

    $toAll = fn (int $n) => ($this->event)($this->general, $later($n), 'Ann answers all <!channel>', ['thread_ts' => $root->ts, 'subtype' => 'thread_broadcast']);
    $toAll(12);
    expect($row()['unread_mentions'])->toBe(1);
    $toldBefore = $told();
    $remove($later(12));
    expect($row()['unread_mentions'])->toBe(0)->and($current())->toBe($before)->and($told())->toBe($toldBefore + 1);
    $this->general->members()->create(['slack_user_id' => "UBOB{$this->s}"]);
    $toAll(13);
    expect($current())->toBe($before + 1);
    ($this->edit)($this->general, $later(13), 'Ann answers', 6);
    expect($row()['unread_mentions'])->toBe(0)->and($told())->toBe($toldBefore + 3);
    $this->general->members()->where('slack_user_id', "UBOB{$this->s}")->delete();
    $remove($later(13));
    $toAll(14);
    expect($row()['unread_mentions'])->toBe(1);
    $chat = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "linked-{$this->s}", 'slack_channel_id' => $this->general->id]);
    $chat->addParticipants([$this->bob->id]);
    expect($row()['is_joined'])->toBeTrue()->and($row()['unread_mentions'])->toBe(1);
});

test('a reply in the thread of someone is told to them as a reply, once, and not while they mute the V·Desk or turned mentions off (verba-platforms.md L28)', function () {
    Event::fake([\App\Events\BroadcastSlackNotice::class]);
    \Illuminate\Support\Facades\Queue::fake();
    $root   = ($this->event)($this->general, ($this->ts)(1), 'Bob asks', ['user' => "UBOB{$this->s}"]);
    $answer = ($this->event)($this->general, ($this->ts)(2), 'Ann answers', ['thread_ts' => $root->ts]);
    $push   = fn (SlackMessage $message) => \App\Actions\Chat\Staff\Slack\PushSlackPublicMentions::make()->handle($message->id, [], [$this->bob->id]);

    $push($answer);
    $push($answer);
    Event::assertDispatchedTimes(\App\Events\BroadcastSlackNotice::class, 1);
    Event::assertDispatched(\App\Events\BroadcastSlackNotice::class, fn ($notice) => $notice->isReply && $notice->threadTs === $root->ts && str_contains($notice->words['title'], 'replied in a thread you are in') && !str_contains(json_encode($notice->words), 'answers'));

    $this->bob->update(['settings' => [...$this->bob->settings ?? [], 'desk_muted' => [$this->general->id]]]);
    $push(($this->event)($this->general, ($this->ts)(3), 'Again', ['thread_ts' => $root->ts]));
    $this->bob->update(['settings' => [...$this->bob->fresh()->settings, 'desk_muted' => [], 'chat_push' => ['mention' => false]]]);
    $push(($this->event)($this->general, ($this->ts)(4), 'And again', ['thread_ts' => $root->ts]));
    Event::assertDispatchedTimes(\App\Events\BroadcastSlackNotice::class, 1);
});

test('mentioning yourself, a channel-wide or group mention, or a join notice notifies no one, INI-445', function () {
    ($this->event)($this->general, ($this->ts)(1), "Note to self <@UANN{$this->s}> and <!here> <!channel> <!subteam^S123|@team>");
    ($this->event)($this->general, ($this->ts)(2), "<@UBOB{$this->s}> has joined the channel", ['user' => "UBOB{$this->s}", 'subtype' => 'channel_join']);
    ($this->event)($this->general, ($this->ts)(3), "<@UCAT{$this->s}> was added", ['subtype' => 'channel_join']);

    expect(($this->mentions)($this->ann))->toHaveCount(0)
        ->and(($this->mentions)($this->bob))->toHaveCount(0)
        ->and(($this->mentions)($this->cat))->toHaveCount(0);
});

test('a person who may not see the channel, or an ignored or private channel, gets no Slack mention notification, INI-445', function () {
    $botLinked = ($this->person)('FAY');
    SlackUser::where('slack_id', "UFAY{$this->s}")->update(['is_bot' => true]);
    $inactive = ($this->person)('GUS');
    $inactive->update(['status' => false]);

    ($this->event)($this->general, ($this->ts)(1), "<@UFAY{$this->s}> <@UGUS{$this->s}>");
    ($this->event)($this->ignored, ($this->ts)(2), "<@UBOB{$this->s}>");
    ($this->event)($this->private, ($this->ts)(3), "<@UBOB{$this->s}>");
    ($this->event)($this->private, ($this->ts)(4), "<@UBOB{$this->s}>", ['channel_type' => 'group']);

    expect(($this->mentions)($botLinked))->toHaveCount(0)
        ->and(($this->mentions)($inactive))->toHaveCount(0)
        ->and(($this->mentions)($this->bob))->toHaveCount(0);
});

test('the history sync and nightly catch-up never notify, and a later edit of such a message notifies only a newly added person, INI-445', function () {
    $ts = ($this->ts)(1);
    StoreSlackMessage::make()->store($this->general, ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => "<@UBOB{$this->s}> old one", 'ts' => $ts]);
    expect(($this->mentions)($this->bob))->toHaveCount(0);

    ($this->edit)($this->general, $ts, "<@UBOB{$this->s}> old one, fixed typo", 10);
    expect(($this->mentions)($this->bob))->toHaveCount(0);

    ($this->edit)($this->general, $ts, "<@UBOB{$this->s}> <@UCAT{$this->s}> old one, fixed typo", 20);
    expect(($this->mentions)($this->bob))->toHaveCount(0)
        ->and(($this->mentions)($this->cat))->toHaveCount(1);
});

test('one notification per person and message: a repeated event, an edit keeping the mention, or removing and adding it back notify once, INI-445', function () {
    $ts = ($this->ts)(1);
    ($this->event)($this->general, $ts, "<@UBOB{$this->s}> please look");
    ($this->event)($this->general, $ts, "<@UBOB{$this->s}> please look");
    ($this->edit)($this->general, $ts, "<@UBOB{$this->s}> please look now", 10);
    ($this->edit)($this->general, $ts, 'please look now', 20);
    ($this->edit)($this->general, $ts, "<@UBOB{$this->s}> please look now!", 30);
    expect(($this->mentions)($this->bob))->toHaveCount(1);

    ($this->edit)($this->general, $ts, "<@UBOB{$this->s}> <@UCAT{$this->s}> please look now!", 40);
    expect(($this->mentions)($this->bob))->toHaveCount(1)
        ->and(($this->mentions)($this->cat))->toHaveCount(1);
});

test('a mention reaches only the aiku user linked to that Slack person, never someone who typed its id on their profile or a link with another email, INI-445', function () {
    $impostor = ($this->person)('HAL');
    $impostor->update(['slack_user_id' => "UBOB{$this->s}"]);
    $otherEmail = ($this->person)('IVY');
    SlackUser::where('slack_id', "UIVY{$this->s}")->update(['email' => 'someone-else-'.$this->s.'@example.com']);

    ($this->event)($this->general, ($this->ts)(1), "<@UBOB{$this->s}> <@UIVY{$this->s}>");

    expect(($this->mentions)($this->bob))->toHaveCount(1)
        ->and(($this->mentions)($impostor))->toHaveCount(0)
        ->and(($this->mentions)($otherEmail))->toHaveCount(0);
});

test('one recipient that fails does not stop the others from being told, INI-445', function () {
    Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, function ($event) {
        if ($event->notifiable->id === $this->bob->id) {
            throw new RuntimeException('duplicate key');
        }
    });

    ($this->event)($this->general, ($this->ts)(1), "<@UBOB{$this->s}> <@UCAT{$this->s}> and <@UANN{$this->s}>");

    expect(($this->mentions)($this->bob))->toHaveCount(0)
        ->and(($this->mentions)($this->cat))->toHaveCount(1);
});

test('someone who chose Slack for mentions gets browser push instead, and nothing is sent to Slack, INI-462', function () {
    \Illuminate\Support\Facades\Http::fake();
    $dan = ($this->person)('DAN', ['slack']);

    ($this->event)($this->general, ($this->ts)(1), "<@UDAN{$this->s}> see the rota");

    expect(($this->mentions)($dan))->toHaveCount(1)
        ->and(\App\Enums\SysAdmin\User\UserNotificationEnum::SLACK_MENTION->deliverTo($dan->fresh()))->toBe(['browser']);
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => str_contains($request->url(), 'chat.postMessage'));
});

test('Verba activity lists the mentions of a person and the answers in their threads, only where they may see them', function () {
    $mention = ($this->event)($this->general, ($this->ts)(1), "Hi <@UBOB{$this->s}>, look");
    ($this->event)($this->general, ($this->ts)(2), "Not for Bob <@UCAT{$this->s}>");
    ($this->event)($this->ignored, ($this->ts)(3), "Hidden <@UBOB{$this->s}>");
    ($this->event)($this->private, ($this->ts)(4), "Private <@UBOB{$this->s}>");
    ($this->event)($this->general, ($this->ts)(5), "Own words <@UBOB{$this->s}>", ['user' => "UBOB{$this->s}"]);

    $root   = ($this->event)($this->general, ($this->ts)(6), 'Question of Bob', ['user' => "UBOB{$this->s}"]);
    ($this->event)($this->general, ($this->ts)(7), 'First answer', ['thread_ts' => $root->ts]);
    ($this->event)($this->general, ($this->ts)(8), 'Second answer', ['thread_ts' => $root->ts]);
    $other  = ($this->event)($this->general, ($this->ts)(9), 'Question of Ann');
    ($this->event)($this->general, ($this->ts)(10), 'Not a thread of Bob', ['thread_ts' => $other->ts]);

    $keys = fn (User $user, string $kind = 'all') => array_column(\Pest\Laravel\actingAs($user)->getJson(route('grp.chat.staff.activity.items', ['kind' => $kind]))->assertOk()->json('items'), 'key');

    expect($keys($this->bob, 'mentions'))->toBe(["mention-slack-{$mention->id}"])
        ->and($keys($this->bob, 'threads'))->toBe(["thread-slack-{$this->general->id}-{$root->ts}"])
        ->and($keys($this->bob))->toHaveCount(2)
        ->and($keys($this->cat, 'threads'))->toBe([]);

    $stranger = User::factory()->create(['group_id' => $this->group->id]);
    expect($keys($stranger))->toBe([]);
});

test('reading the chat itself clears its Activity items and the unread count, as opening them in Activity does', function () {
    $chat  = tap(\App\Actions\Chat\Staff\StoreStaffConversation::run($this->ann, ['user_ids' => [$this->bob->id, $this->cat->id]]))->update(['name' => "Room {$this->s}"]);
    $mine  = tap($chat->messages()->create(['user_id' => $this->bob->id, 'body' => 'Bob asks']))->update(['created_at' => now()->subHours(2)]);
    \Pest\Laravel\actingAs($this->bob)->postJson(route('grp.chat.staff.activity.seen'))->assertNoContent();

    $chat->messages()->create(['user_id' => $this->ann->id, 'body' => 'Hey Bob', 'mentions' => [$this->bob->id], 'created_at' => now()->addSecond()]);
    $chat->messages()->create(['user_id' => $this->ann->id, 'body' => 'Answer', 'parent_id' => $mine->id, 'created_at' => now()->addSeconds(2)]);
    $slackMention = ($this->event)($this->general, ($this->ts)(1), "Hi <@UBOB{$this->s}>, look");
    $slackMention->update(['sent_at' => now()->addSeconds(3)]);

    $items  = fn () => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.items'))->assertOk()->json('items');
    $unread = fn () => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.unread'))->assertOk()->json('unread');
    expect($unread())->toBe(3)
        ->and(array_column($items(), 'is_unread'))->toBe([true, true, true]);

    $this->travel(5)->seconds();
    \Pest\Laravel\actingAs($this->bob)->postJson(route('grp.chat.staff.conversations.read', $chat))->assertSuccessful();
    expect($unread())->toBe(1);

    \Pest\Laravel\actingAs($this->bob)->postJson(route('grp.chat.staff.slack.read', $this->general))->assertSuccessful();
    expect($unread())->toBe(0)
        ->and(array_column($items(), 'is_unread'))->toBe([false, false, false]);
});

test('mentions in a muted V·Desk or a muted Verba chat leave the Activity number and show as read, and come back on unmute, HELP-5368', function () {
    $chat = tap(\App\Actions\Chat\Staff\StoreStaffConversation::run($this->ann, ['user_ids' => [$this->bob->id, $this->cat->id]]))->update(['name' => "Room {$this->s}"]);
    \Pest\Laravel\actingAs($this->bob)->postJson(route('grp.chat.staff.activity.seen'))->assertNoContent();

    $chat->messages()->create(['user_id' => $this->ann->id, 'body' => 'Hey Bob', 'mentions' => [$this->bob->id], 'created_at' => now()->addSecond()]);
    ($this->event)($this->general, ($this->ts)(1), "Hi <@UBOB{$this->s}>, look")->update(['sent_at' => now()->addSeconds(2)]);

    $items  = fn () => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.items'))->assertOk()->json('items');
    $unread = fn () => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.unread'))->assertOk()->json('unread');
    expect($unread())->toBe(2);

    \Pest\Laravel\actingAs($this->bob->fresh())->patchJson(route('grp.models.profile.update'), ['desk_muted' => [$this->general->id]])->assertSuccessful();
    expect($unread())->toBe(1)
        ->and(array_column($items(), 'is_unread'))->toBe([false, true]);

    $chat->participants()->updateExistingPivot($this->bob->id, ['muted_at' => now()]);
    expect($unread())->toBe(0)
        ->and(array_column($items(), 'is_unread'))->toBe([false, false]);

    \Pest\Laravel\actingAs($this->bob->fresh())->patchJson(route('grp.models.profile.update'), ['desk_muted' => []])->assertSuccessful();
    $chat->participants()->updateExistingPivot($this->bob->id, ['muted_at' => null]);
    expect($unread())->toBe(2)
        ->and(array_column($items(), 'is_unread'))->toBe([true, true]);
});

test('a reply or mention inside a direct message is only that direct message row, never a thread or mention the badge counts but All hides', function () {
    $direct = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->ann, ['user_ids' => [$this->bob->id]]);
    expect($direct->type)->toBe('dm');
    $mine = tap($direct->messages()->create(['user_id' => $this->bob->id, 'body' => 'Bob asks']))->update(['created_at' => now()->subHours(2)]);

    \Pest\Laravel\actingAs($this->bob)->postJson(route('grp.chat.staff.activity.seen'))->assertNoContent();
    $reply = tap($direct->messages()->create(['user_id' => $this->ann->id, 'body' => 'Answer, Bob', 'parent_id' => $mine->id, 'mentions' => [$this->bob->id]]))->update(['created_at' => now()->addSecond()]);

    $items  = fn (string $kind = 'all') => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.items', ['kind' => $kind]))->assertOk()->json('items');
    $unread = fn () => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.unread'))->assertOk()->json('unread');

    expect(array_column($items(), 'read_key'))->toBe(["dm-verba-{$reply->id}"])
        ->and(array_column($items('dms'), 'read_key'))->toBe(["dm-verba-{$reply->id}"])
        ->and($items('threads'))->toBe([])
        ->and($items('mentions'))->toBe([])
        ->and($unread())->toBe(0);
});

test('Verba activity covers Verba chats up to when the person left, and counts what is new since they last looked', function () {
    $chat  = tap(\App\Actions\Chat\Staff\StoreStaffConversation::run($this->ann, ['user_ids' => [$this->bob->id, $this->cat->id]]))->update(['name' => "Room {$this->s}"]);
    $write = fn (User $user, array $data, $at = null) => tap($chat->messages()->create(['user_id' => $user->id, ...$data]), fn ($message) => $at && $message->update(['created_at' => $at]));

    $mine    = $write($this->bob, ['body' => 'Bob asks'], now()->subHours(3));
    $mention = $write($this->ann, ['body' => 'Hey Bob', 'mentions' => [$this->bob->id]], now()->subHours(2));
    $reply   = $write($this->ann, ['body' => 'Answer', 'parent_id' => $mine->id], now()->subHour());

    $items  = fn () => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.items'))->assertOk()->json('items');
    $unread = fn () => \Pest\Laravel\actingAs($this->bob->fresh())->getJson(route('grp.chat.staff.activity.unread'))->assertOk()->json('unread');

    expect(array_column($items(), 'key'))->toBe(["thread-verba-{$reply->id}", "mention-verba-{$mention->id}"])
        ->and($unread())->toBe(0);

    \Pest\Laravel\actingAs($this->bob)->postJson(route('grp.chat.staff.activity.seen'))->assertNoContent();
    expect($this->bob->fresh()->settings['notifications']['slack_mention'])->toBe(['browser']);
    $write($this->ann, ['body' => 'Again Bob', 'mentions' => [$this->bob->id]], now()->addSecond());
    expect($unread())->toBe(1)
        ->and(array_column($items(), 'is_unread'))->toBe([true, false, false]);

    $chat->participants()->updateExistingPivot($this->bob->id, ['left_at' => now()->subMinutes(90)->format(\App\Models\Chat\StaffConversation::PRECISE_DATE_FORMAT)]);
    expect(array_column($items(), 'key'))->toBe(["mention-verba-{$mention->id}"]);
});

test('Verba activity finds Slack mentions and thread answers with the split look-ups exactly as the single look-up did, for every kind of person', function () {
    $channel  = fn (string $key, array $attributes = []) => tap(SlackChannel::create(array_merge(['group_id' => $this->group->id, 'slack_id' => "C$key{$this->s}", 'name' => strtolower($key)."-{$this->s}", 'is_member' => true], $attributes)), fn (SlackChannel $in) => collect(['ANN', 'BOB', 'CAT'])->each(fn (string $who) => $in->members()->create(['slack_user_id' => "U$who{$this->s}"])));
    $muted    = $channel('MUTED');
    $archived = $channel('ARCHIVED', ['is_archived' => true]);
    $hidden   = $channel('HIDDEN');
    $moved    = $channel('MOVED');
    $stranger = User::factory()->create(['group_id' => $this->group->id]);
    $toBob    = "<@UBOB{$this->s}>";
    $sent     = 0;
    $say      = function (SlackChannel $in, string $text, string $by = 'ANN', ?SlackMessage $under = null) use (&$sent) {
        return ($this->event)($in, ($this->ts)(++$sent), $text, ['user' => "U$by{$this->s}"] + ($under ? ['thread_ts' => $under->ts] : []));
    };
    $fromAiku = fn (SlackChannel $in, User $writer) => tap($say($in, 'Written in aiku', 'CAT'))->update(['user_id' => $writer->id, 'slack_user_id' => null]);

    $fill = function (SlackChannel $in) use ($say, $fromAiku, $toBob, $stranger) {
        $roots = [
            'own'             => $say($in, 'Bob asks', 'BOB'),
            'joined'          => $say($in, 'Ann asks'),
            'named'           => $say($in, "Ann asks $toBob"),
            'named_later'     => $say($in, 'Ann asks nobody'),
            'apart'           => $say($in, 'Ann and Cat only'),
            'from_aiku'       => $fromAiku($in, $this->bob),
            'stranger'        => $fromAiku($in, $stranger),
            'answer_deleted'  => $say($in, 'Bob asks again', 'BOB'),
            'root_deleted'    => $say($in, 'Bob asks and takes it back', 'BOB'),
        ];
        $say($in, 'An answer', 'ANN', $roots['own']);
        $say($in, 'Another answer', 'CAT', $roots['own']);
        $say($in, 'Bob answers', 'BOB', $roots['joined']);
        $say($in, 'Ann again', 'ANN', $roots['joined']);
        $say($in, 'Cat answers', 'CAT', $roots['named']);
        $say($in, "Cat calls $toBob", 'CAT', $roots['named_later']);
        $say($in, 'Ann closes', 'ANN', $roots['named_later']);
        $say($in, 'Cat answers', 'CAT', $roots['apart']);
        $say($in, 'Ann answers', 'ANN', $roots['apart']);
        $say($in, 'An answer', 'ANN', $roots['from_aiku']);
        $say($in, 'An answer', 'ANN', $roots['stranger']);
        $say($in, 'An answer taken back', 'ANN', $roots['answer_deleted'])->delete();
        $say($in, 'An answer', 'ANN', $roots['root_deleted']);
        $roots['root_deleted']->delete();

        return $roots;
    };
    $general = $fill($this->general);
    SlackMessage::whereKey(collect($general)->only(['own', 'named', 'from_aiku'])->pluck('id'))->update(['thread_ts' => null]);
    foreach ([$hidden, $muted, $archived, $moved] as $in) {
        $fill($in);
    }
    $hidden->update(['is_ignored' => true]);
    $moved->update(['detached_at' => now()]);

    $single = function (User $user, bool $unreadOnly = false): array {
        $ids     = SlackChannel::linkedSlackIds($user);
        $pattern = $ids === [] ? null : '<@('.implode('|', $ids).')[|>]';
        $after   = $unreadOnly ? GetVerbaActivity::seenAt($user) : null;
        $left    = $unreadOnly ? StaffUnreadNumber::mutedDeskIds($user) : [];
        $others  = fn (array $channelIds) => DB::table('slack_messages')
            ->whereIn('slack_channel_id', array_diff($channelIds, $left))
            ->whereNull('deleted_at')
            ->where(fn ($query) => $query->whereNull('subtype')->orWhereIn('subtype', ['thread_broadcast', 'file_share', 'me_message']))
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '<>', $user->id))
            ->when($ids, fn ($query) => $query->where(fn ($query) => $query->whereNull('slack_user_id')->orWhereNotIn('slack_user_id', $ids)))
            ->where('sent_at', $after ? '>' : '>=', $after ?? now()->subDays(GetVerbaActivity::DAYS));
        $public  = SlackChannel::visibleTo($user)->pluck('id')->all();

        return [
            'mentions' => $pattern === null ? [] : $others([...$public, ...SlackChannel::privateVisibleTo($user)->pluck('id')->all()])
                ->where('text', '~', $pattern)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            'threads'  => $others($public)->whereNotNull('thread_ts')->whereColumn('thread_ts', '<>', 'ts')
                ->when($pattern, fn ($query) => $query->whereRaw("coalesce(text, '') !~ ?", [$pattern]))
                ->whereExists(fn ($mine) => $mine->from('slack_messages as mine')
                    ->whereColumn('mine.slack_channel_id', 'slack_messages.slack_channel_id')
                    ->where(fn ($thread) => $thread->whereColumn('mine.thread_ts', 'slack_messages.thread_ts')->orWhereColumn('mine.ts', 'slack_messages.thread_ts'))
                    ->whereNull('mine.deleted_at')
                    ->where(fn ($who) => $who->where('mine.user_id', $user->id)
                        ->when($ids, fn ($query) => $query->orWhereIn('mine.slack_user_id', $ids))
                        ->when($pattern, fn ($query) => $query->orWhere('mine.text', '~', $pattern))))
                ->groupBy('slack_channel_id', 'thread_ts')->selectRaw("slack_channel_id || '-' || thread_ts as thread, count(*) as replies")
                ->pluck('replies', 'thread')->map(fn ($replies) => (int) $replies)->sortKeys()->all(),
        ];
    };
    $split = function (User $user): array {
        $slack = fn (string $kind) => collect(GetVerbaActivity::make()->handle($user, $kind)['items'])->filter(fn (array $item) => str_contains($item['key'], '-slack-'));

        return [
            'mentions' => $slack('mentions')->map(fn (array $item) => (int) Str::after($item['key'], 'mention-slack-'))->sort()->values()->all(),
            'threads'  => $slack('threads')->mapWithKeys(fn (array $item) => [Str::after($item['key'], 'thread-slack-') => $item['replies']])->sortKeys()->all(),
        ];
    };
    $thread = fn (string $root) => "{$this->general->id}-{$general[$root]->ts}";

    $ofBob = $single($this->bob->fresh());
    expect($ofBob['threads'])->toHaveKeys([$thread('own'), $thread('joined'), $thread('named'), $thread('named_later'), $thread('from_aiku')])
        ->not->toHaveKeys([$thread('apart'), $thread('stranger'), $thread('answer_deleted'), $thread('root_deleted')])
        ->and($ofBob['threads'][$thread('own')])->toBe(2)
        ->and($ofBob['threads'][$thread('named_later')])->toBe(1)
        ->and($ofBob['mentions'])->toContain($general['named']->id)
        ->and(count($ofBob['mentions']))->toBe(count($ofBob['threads']) / 5 * 2)
        ->and($single($this->cat->fresh())['threads'])->toHaveKey($thread('apart'));

    $seenAnHourAgo = fn (User $user) => $user->update(['settings' => array_merge($user->settings ?? [], [GetVerbaActivity::SEEN_SETTING => now()->subHour()->toIso8601String()])]);
    $compare       = function () use ($single, $split, $stranger) {
        foreach ([$this->bob, $this->cat, $stranger] as $person) {
            $person = $person->fresh();
            $unread = $single($person, true);
            expect($split($person))->toBe($single($person))
                ->and(GetVerbaActivity::make()->unreadCount($person))->toBe(GetVerbaActivity::seenAt($person) ? count($unread['mentions']) + count($unread['threads']) : 0);
        }
    };

    $compare();
    expect(GetVerbaActivity::make()->unreadCount($this->bob->fresh()))->toBe(0);

    collect([$this->bob, $this->cat, $stranger])->each($seenAnHourAgo);
    $compare();
    $unreadOfBob = GetVerbaActivity::make()->unreadCount($this->bob->fresh());
    expect($unreadOfBob)->toBe(count($ofBob['mentions']) + count($ofBob['threads']));

    $this->bob->fresh()->update(['settings' => array_merge($this->bob->fresh()->settings, ['desk_muted' => [$muted->id]])]);
    $compare();
    expect(GetVerbaActivity::make()->unreadCount($this->bob->fresh()))->toBe($unreadOfBob - 7);

    $this->travel(5)->seconds();
    \Pest\Laravel\actingAs($this->bob->fresh())->postJson(route('grp.chat.staff.activity.seen'))->assertNoContent();
    $compare();
    expect(GetVerbaActivity::make()->unreadCount($this->bob->fresh()))->toBe(0);
});
