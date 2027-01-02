<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 19:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Actions\Chat\Staff\Slack\StoreSlackMessageReaction;
use App\Events\SlackChannelMessageChanged;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Support/ChatHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    $web = Website::has('shop')->first();
    if (!$web) {
        list($this->organisation, $this->user) = createShop();
    } else {
        $this->organisation = $web->organisation;
        $this->user         = createAdminGuest($this->organisation->group)->getUser();
    }

    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);

    $this->s        = Str::upper(Str::random(6));
    $this->group    = $this->organisation->group;
    $newUser        = fn () => User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $this->viewer   = $newUser();
    $this->stranger = $newUser();
    SlackUser::create(['slack_id' => "UVIEW{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer Person']);
    SlackUser::create(['slack_id' => "UANN{$this->s}", 'real_name' => 'Ann Author']);

    $this->channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLIVE{$this->s}", 'name' => "live-{$this->s}", 'is_member' => true]);
    $this->hidden  = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLIVEIGN{$this->s}", 'name' => "ignored-{$this->s}", 'is_ignored' => true]);

    $start      = now()->subHour()->startOfMinute();
    $this->ts   = fn (int $i) => sprintf('%d.%06d', $start->timestamp + $i * 60, $i);
    $this->post = fn (int $i, array $extra = [], ?SlackChannel $channel = null) => StoreSlackMessage::make()->handle(array_merge([
        'type'         => 'message',
        'channel'      => ($channel ?? $this->channel)->slack_id,
        'channel_type' => 'channel',
        'user'         => "UANN{$this->s}",
        'text'         => "Message $i",
        'ts'           => ($this->ts)($i),
    ], $extra));
    $this->unread = function (User $user): array {
        $counts = [];
        actingAs($user)->get(route('grp.chat.staff.slack.index'))->assertOk()
            ->assertInertia(function (AssertableInertia $inertia) use (&$counts) {
                $counts = collect($inertia->toArray()['props']['slack_channels'])->keyBy('id')->all();
            });

        return $counts;
    };
});

test('Slack live: a webhook message, edit, deletion and reaction broadcast to the group Slack channel, which only people who may see Slack channels join; nothing for an ignored or gone channel or a history sync, INI-440', function () {
    Event::fake([SlackChannelMessageChanged::class]);
    $ts = $this->ts;

    ($this->post)(1);
    ($this->post)(1);
    ($this->post)(2, ['thread_ts' => $ts(1)]);
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'message' => ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => 'Message 1 edited', 'ts' => $ts(1), 'thread_ts' => $ts(1), 'edited' => ['ts' => $ts(3)]]]);
    StoreSlackMessageReaction::make()->handle(['type' => 'reaction_added', 'user' => "UVIEW{$this->s}", 'reaction' => 'tada', 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $ts(1)], 'event_ts' => $ts(4)]);
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'deleted_ts' => $ts(2)]);
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'deleted_ts' => $ts(2)]);

    $events = Event::dispatched(SlackChannelMessageChanged::class)->map(fn (array $args) => $args[0]);
    expect($events->map(fn (SlackChannelMessageChanged $event) => $event->kind.':'.$event->message->ts)->all())
        ->toBe(['new:'.$ts(1), 'changed:'.$ts(1), 'new:'.$ts(2), 'changed:'.$ts(1), 'reaction:'.$ts(1), 'deleted:'.$ts(2)])
        ->and($events->every(fn (SlackChannelMessageChanged $event) => $event->broadcastWhen()))->toBeTrue()
        ->and($events->first()->broadcastOn()[0]->name)->toBe('private-grp.slack.'.$this->group->id);

    $reply = $events->firstWhere('kind', 'new')->broadcastAs();
    expect($reply)->toBe('slack-message');

    $reaction = $events->firstWhere('kind', 'reaction')->broadcastWith();
    expect($reaction['channel_id'])->toBe($this->channel->id)
        ->and($reaction['message']['ts'])->toBe($ts(1))
        ->and($reaction['message']['reactions'][0]['name'])->toBe('tada')
        ->and($reaction['reactors'])->toBe(['tada' => [$this->viewer->id]])
        ->and($reaction['message']['my_reactions'])->toBe([])
        ->and($reaction['parent'])->toBeNull()
        ->and(json_encode($reaction))->not->toContain('"data"');

    $deleted = $events->last()->broadcastWith();
    expect($deleted['message']['is_deleted'])->toBeTrue()
        ->and($deleted['message']['nodes'])->toBe([])
        ->and($deleted['parent']['ts'])->toBe($ts(1))
        ->and($deleted['parent']['reply_count'])->toBe(0);

    $authorise = Broadcast::driver()->getChannels()['grp.slack.{groupId}'];
    $otherGroup = Group::where('id', '!=', $this->group->id)->value('id') ?? $this->group->id + 1000;
    expect($authorise($this->viewer, $this->group->id))->toBeTrue()
        ->and($authorise($this->stranger, $this->group->id))->toBeFalse()
        ->and($authorise($this->viewer, $otherGroup))->toBeFalse();
    $this->viewer->update(['status' => false]);
    expect($authorise($this->viewer->fresh(), $this->group->id))->toBeFalse();

    Event::fake([SlackChannelMessageChanged::class]);
    ($this->post)(5, [], $this->hidden);
    ($this->post)(6, ['channel_type' => 'group']);
    StoreSlackMessage::make()->store($this->channel, ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => 'From the history', 'ts' => $ts(7)]);
    StoreSlackMessage::make()->store($this->channel, ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => 'From the history, edited', 'ts' => $ts(7), 'edited' => ['ts' => $ts(8)], 'reactions' => [['name' => 'eyes', 'users' => ["UANN{$this->s}"], 'count' => 1]]]);
    Event::assertNotDispatched(SlackChannelMessageChanged::class);
    expect(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(7))->exists())->toBeTrue();

    $this->channel->update(['is_public' => false]);
    ($this->post)(10);
    StoreSlackMessageReaction::make()->handle(['type' => 'reaction_added', 'user' => "UANN{$this->s}", 'reaction' => 'eyes', 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $ts(1)], 'event_ts' => $ts(10)]);
    Event::assertNotDispatched(SlackChannelMessageChanged::class);
    expect(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(10))->exists())->toBeFalse();

    $this->channel->update(['is_public' => true, 'deleted_in_slack_at' => now()]);
    StoreSlackMessageReaction::make()->handle(['type' => 'reaction_added', 'user' => "UANN{$this->s}", 'reaction' => 'eyes', 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $ts(1)], 'event_ts' => $ts(9)]);
    Event::assertNotDispatched(SlackChannelMessageChanged::class);
    expect(\App\Models\Chat\SlackMessageReaction::where('slack_message_id', SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(1))->value('id'))->where('name', 'eyes')->exists())->toBeFalse();
});

test('Slack unread: a first sight starts read, counts skip own, system, thread, deleted and repeated messages but keep bots, the divider position, mark read only forward, mark all, refused when the channel is not visible, INI-443', function () {
    Event::fake([SlackChannelMessageChanged::class]);
    $ts = $this->ts;
    ($this->post)(1);
    $empty = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLIVEEMPTY{$this->s}", 'name' => "empty-{$this->s}", 'is_member' => true]);

    $first = ($this->unread)($this->viewer);
    StoreSlackMessage::make()->store($empty, ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => 'Old history', 'ts' => $ts(2)]);
    expect(($this->unread)($this->viewer)[$empty->id]['unread_count'])->toBe(0)
        ->and($first[$this->channel->id]['unread_count'])->toBe(0)
        ->and($first[$this->channel->id]['last_read_ts'])->toBe($ts(1))
        ->and($first)->not->toHaveKey($this->hidden->id);

    ($this->post)(2);
    ($this->post)(2);
    ($this->post)(3, ['user' => null, 'subtype' => 'bot_message', 'bot_id' => 'B1']);
    ($this->post)(4, ['user' => "UVIEW{$this->s}"]);
    ($this->post)(5, ['subtype' => 'channel_join']);
    ($this->post)(6, ['thread_ts' => $ts(2)]);
    ($this->post)(7, ['thread_ts' => $ts(2), 'subtype' => 'thread_broadcast']);
    ($this->post)(8);
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'deleted_ts' => $ts(8)]);
    ($this->post)(9, [], $this->hidden);
    DB::table('slack_channel_reads')->insert(['user_id' => $this->viewer->id, 'slack_channel_id' => $this->hidden->id, 'last_read_ts' => '0', 'created_at' => now(), 'updated_at' => now()]);

    $counts = ($this->unread)($this->viewer);
    expect($counts[$this->channel->id]['unread_count'])->toBe(3)
        ->and($counts)->not->toHaveKey($this->hidden->id);

    actingAs($this->viewer)->get(route('grp.chat.staff.slack.show', ['slackChannel' => $this->channel->id]))->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('slack_channel.last_read_ts', $ts(1))->where('slack_live_channel', 'grp.slack.'.$this->group->id));

    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastSlackChannelRead::class]);
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]), ['ts' => $ts(3)])->assertOk();
    expect(($this->unread)($this->viewer)[$this->channel->id]['unread_count'])->toBe(1);
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BroadcastSlackChannelRead::class, fn ($event) => $event->userId === $this->viewer->id && $event->channelIds === [$this->channel->id] && $event->ts === $ts(3));
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]), ['ts' => $ts(1)])->assertOk();
    expect(($this->unread)($this->viewer)[$this->channel->id])->toMatchArray(['unread_count' => 1, 'last_read_ts' => $ts(3)]);
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]), ['ts' => 'javascript:1'])->assertUnprocessable();
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]))->assertOk();
    expect(($this->unread)($this->viewer)[$this->channel->id])->toMatchArray(['unread_count' => 0, 'last_read_ts' => $ts(8)]);

    ($this->post)(10);
    expect(($this->unread)($this->viewer)[$this->channel->id]['unread_count'])->toBe(1);
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read-all'))->assertOk();
    expect(($this->unread)($this->viewer)[$this->channel->id]['unread_count'])->toBe(0)
        ->and(DB::table('slack_channel_reads')->where('user_id', $this->viewer->id)->where('slack_channel_id', $this->hidden->id)->value('last_read_ts'))->toBe('0');

    actingAs($this->stranger)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]))->assertForbidden();
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->hidden->id]))->assertForbidden();
    actingAs($this->stranger)->postJson(route('grp.chat.staff.slack.read-all'))->assertOk();
    expect(DB::table('slack_channel_reads')->where('user_id', $this->stranger->id)->exists())->toBeFalse();
});

test('Slack mark unread: moves the read position back to just before the chosen message, or the newest one from someone else, skipping own, system and thread lines, HELP-5241', function () {
    Event::fake([SlackChannelMessageChanged::class]);
    $ts = $this->ts;
    ($this->post)(1);
    ($this->post)(2);
    ($this->post)(3, ['thread_ts' => $ts(2)]);
    ($this->post)(4, ['subtype' => 'channel_join']);
    ($this->post)(5, ['user' => "UVIEW{$this->s}"]);
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]))->assertOk();
    expect(($this->unread)($this->viewer)[$this->channel->id]['unread_count'])->toBe(0);

    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.unread', ['slackChannel' => $this->channel->id]))
        ->assertOk()->assertJson(['unread_count' => 1, 'last_read_ts' => \App\Actions\Chat\Staff\Slack\MarkSlackChannelUnread::justBefore($ts(2))]);
    expect(($this->unread)($this->viewer)[$this->channel->id]['unread_count'])->toBe(1);

    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.unread', ['slackChannel' => $this->channel->id]), ['ts' => $ts(1)])
        ->assertOk()->assertJson(['unread_count' => 2]);
    expect(($this->unread)($this->viewer)[$this->channel->id])->toMatchArray(['unread_count' => 2, 'last_read_ts' => \App\Actions\Chat\Staff\Slack\MarkSlackChannelUnread::justBefore($ts(1))]);

    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.unread', ['slackChannel' => $this->channel->id]), ['ts' => '1000000000.000001'])->assertNotFound();
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.unread', ['slackChannel' => $this->channel->id]), ['ts' => 'javascript:1'])->assertUnprocessable();
    actingAs($this->stranger)->postJson(route('grp.chat.staff.slack.unread', ['slackChannel' => $this->channel->id]))->assertForbidden();
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.unread', ['slackChannel' => $this->hidden->id]))->assertForbidden();

    expect(\App\Actions\Chat\Staff\Slack\MarkSlackChannelUnread::justBefore('1700000000.000000'))->toBe('1699999999.999999')
        ->and(\App\Actions\Chat\Staff\Slack\MarkSlackChannelUnread::justBefore('1700000000.000120'))->toBe('1700000000.000119');
});

test('Slack live hardening: an edit of a message aiku never held is a change and notifies nobody, a failing search refresh, broadcast or notification keeps the message, a channel deleted in Slack stores nothing, the read position is clamped, partial reloads skip the read queries, INI-440 INI-443', function () {
    Event::fake([SlackChannelMessageChanged::class]);
    $ts       = $this->ts;
    $notified = [];
    \App\Actions\Chat\Staff\Slack\NotifySlackMentions::mock()->shouldReceive('handle')->andReturnUsing(function (SlackMessage $message) use (&$notified) {
        $notified[] = $message->ts;
    });

    ($this->post)(1);
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'message' => ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => "Hi <@UVIEW{$this->s}>", 'ts' => $ts(2), 'edited' => ['ts' => $ts(3)]]]);
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'message' => ['type' => 'message', 'user' => "UANN{$this->s}", 'text' => "Message 1 <@UVIEW{$this->s}>", 'ts' => $ts(1), 'edited' => ['ts' => $ts(4)]]]);

    expect(Event::dispatched(SlackChannelMessageChanged::class)->map(fn (array $args) => $args[0]->kind.':'.$args[0]->message->ts)->all())
        ->toBe(['new:'.$ts(1), 'changed:'.$ts(2), 'changed:'.$ts(1)])
        ->and($notified)->toBe([$ts(1), $ts(1)])
        ->and(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(2))->exists())->toBeTrue();

    \App\Actions\Chat\Staff\Slack\RefreshSlackMessageSearch::mock()->shouldReceive('handle')->andReturnUsing(fn () => DB::statement('SELECT * FROM no_such_table_for_slack_search'));
    expect(($this->post)(5)?->ts)->toBe($ts(5))
        ->and(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(5))->exists())->toBeTrue();

    \App\Actions\Chat\Staff\Slack\NotifySlackMentions::mock()->shouldReceive('handle')->andThrow(new RuntimeException('notify failed'));
    Event::listen(SlackChannelMessageChanged::class, fn () => throw new RuntimeException('soketi down'));
    expect(($this->post)(6)?->ts)->toBe($ts(6))
        ->and(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(6))->exists())->toBeTrue();

    $gone = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLIVEGONE{$this->s}", 'name' => "gone-{$this->s}", 'deleted_in_slack_at' => now()]);
    expect(($this->post)(7, [], $gone))->toBeNull()
        ->and(SlackMessage::where('slack_channel_id', $gone->id)->exists())->toBeFalse();

    ($this->unread)($this->viewer);
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]), ['ts' => '9.0'])->assertUnprocessable();
    actingAs($this->viewer)->postJson(route('grp.chat.staff.slack.read', ['slackChannel' => $this->channel->id]), ['ts' => '9999999999.000000'])->assertOk();
    expect(($this->unread)($this->viewer)[$this->channel->id]['last_read_ts'])->toBe($ts(6));
    ($this->post)(8);
    expect(($this->unread)($this->viewer)[$this->channel->id]['unread_count'])->toBe(1);

    $newcomer = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    SlackUser::create(['slack_id' => "UNEW{$this->s}", 'user_id' => $newcomer->id, 'email' => $newcomer->email, 'real_name' => 'New Person']);
    actingAs($newcomer)->withHeaders([
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => \Inertia\Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'Chat/StaffMessaging',
        'X-Inertia-Partial-Data'      => 'slack_messages',
    ])->get(route('grp.chat.staff.slack.show', ['slackChannel' => $this->channel->id]))->assertOk();
    expect(DB::table('slack_channel_reads')->where('user_id', $newcomer->id)->exists())->toBeFalse();

    $this->flushHeaders();
    actingAs($this->stranger)->get(route('grp.chat.staff.slack.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('slack_live_channel', null)->where('slack_channels', []));
});

function slackDirectSetup(object $test): void
{
    \Illuminate\Support\Facades\Config::set('services.slack.signing_secret', 'shh');
    \Illuminate\Support\Facades\Config::set('services.slack.team_id', 'TDM');
    $test->bee = User::factory()->create(['group_id' => $test->group->id, 'language_id' => $test->user->language_id]);
    SlackUser::create(['slack_id' => "UBEE{$test->s}", 'user_id' => $test->bee->id, 'email' => $test->bee->email, 'real_name' => 'Bee Person']);
    $test->connectPrivately = function (User $user, string $slackId): \App\Models\Chat\SlackConnection {
        $connection = \App\Models\Chat\SlackConnection::updateOrCreate(['user_id' => $user->id], [
            'slack_user_id' => $slackId,
            'team_id'       => 'TDM',
            'token'         => 'xoxp-test-'.$slackId,
            'scopes'        => implode(',', [...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::USER_SCOPES, ...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_SCOPES]),
            'connected_at'  => now(),
            'revoked_at'    => null,
        ]);
        $connection->grantPrivateConsent(\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_CONSENT_VERSION, \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_TERMS_VERSION);

        return $connection;
    };
    $test->webhook = function (array $event, string $authorizedBy, bool $isBot = false) use ($test) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event, 'authorizations' => [['team_id' => 'TDM', 'user_id' => $authorizedBy, 'is_bot' => $isBot]]]);
        $timestamp = (string) time();
        $server    = ['HTTP_X_SLACK_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'), 'CONTENT_TYPE' => 'application/json'];

        return $test->call('POST', route('webhooks.slack_events'), [], [], [], $server, $body);
    };
    $test->dm = fn (string $author, int $i, array $extra = []) => array_merge([
        'type' => 'message', 'channel' => "DDM{$test->s}", 'channel_type' => 'im', 'user' => $author, 'text' => "secret words $i of $author", 'ts' => ($test->ts)($i),
    ], $extra);
}

test('Slack DMs: an event delivered through A\'s token keeps A\'s words and stores B\'s message as a gap with no text, data or files; bot-delivered, repeated and bot-authored events add nothing; B gets one invite; members read it, nobody else on any path, INI-431', function () {
    slackDirectSetup($this);
    $a = "UVIEW{$this->s}";
    $b = "UBEE{$this->s}";
    ($this->connectPrivately)($this->viewer, $a);

    ($this->webhook)(($this->dm)($b, 1, ['files' => [['id' => "FDM{$this->s}", 'name' => 'payslip.pdf']]]), $a)->assertOk();
    ($this->webhook)(($this->dm)($b, 1), $a)->assertOk();
    ($this->webhook)(($this->dm)($a, 2, ['subtype' => 'thread_broadcast', 'thread_ts' => ($this->ts)(1), 'root' => ['text' => "root words of $b"], 'attachments' => [['is_share' => true, 'text' => "shared words of $b"], ['title' => 'link preview']]]), $a)->assertOk();
    ($this->webhook)(($this->dm)($b, 3), $a, isBot: true)->assertOk();
    ($this->webhook)(($this->dm)($b, 4), "UNOBODY{$this->s}")->assertOk();
    ($this->webhook)(($this->dm)('USLACKBOT', 5, ['bot_id' => 'B1']), $a)->assertOk();
    ($this->webhook)(($this->dm)($b, 6), $a)->assertOk();
    ($this->webhook)(['type' => 'message', 'subtype' => 'message_changed', 'channel' => "DDM{$this->s}", 'channel_type' => 'im', 'message' => ($this->dm)($b, 6, ['text' => 'edited secret', 'edited' => ['ts' => ($this->ts)(7)]])], $a)->assertOk();

    $dm   = SlackChannel::where('slack_id', "DDM{$this->s}")->sole();
    $rows = SlackMessage::where('slack_channel_id', $dm->id)->orderBy('ts')->get();
    expect($dm->only(['direct_type', 'is_private', 'is_public', 'is_member']))->toBe(['direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false])
        ->and($rows->pluck('ts')->all())->toBe([($this->ts)(1), ($this->ts)(2), ($this->ts)(6)])
        ->and($rows[0]->only(['slack_user_id', 'user_id', 'text', 'data', 'subtype']))->toBe(['slack_user_id' => $b, 'user_id' => $this->bee->id, 'text' => null, 'data' => null, 'subtype' => null])
        ->and($rows[2]->text)->toBeNull()
        ->and($rows[2]->data)->toBeNull()
        ->and($rows[2]->versions()->count())->toBe(0)
        ->and($rows[1]->text)->toBe("secret words 2 of $a")
        ->and($rows[1]->data)->not->toHaveKey('root')
        ->and($rows[1]->data['attachments'])->toBe([['title' => 'link preview']])
        ->and(SlackChannel::kept()->whereKey($dm->id)->exists())->toBeFalse()
        ->and(SlackChannel::keptPrivate()->whereKey($dm->id)->exists())->toBeFalse()
        ->and(\Illuminate\Notifications\DatabaseNotification::where('notifiable_id', $this->bee->id)->where('type', \App\Notifications\SlackDirectInviteNotification::class)->count())->toBe(1)
        ->and(\Illuminate\Notifications\DatabaseNotification::where('notifiable_id', $this->viewer->id)->where('type', \App\Notifications\SlackDirectInviteNotification::class)->count())->toBe(0)
        ->and(\App\Actions\Chat\Staff\Slack\StoreSlackMessage::make()->handle(($this->dm)($b, 8)))->toBeNull();

    actingAs($this->viewer)->get(route('grp.chat.staff.direct.slack.show', $dm))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.is_direct', true)->where('slack_channel.write.direct', true)->where('slack_channel.write.stand_in', false)->where('slack_channel.name', 'Bee Person'));
    $stream = slackDirectStream($dm, $this->viewer);
    expect(collect($stream)->pluck('is_gap', 'ts')->all())->toBe([($this->ts)(6) => true, ($this->ts)(2) => false, ($this->ts)(1) => true])
        ->and(collect($stream)->firstWhere('ts', ($this->ts)(1))['files'])->toBe([]);
    actingAs($this->viewer)->get(route('grp.chat.staff.slack.show', $dm))->assertRedirect(route('grp.chat.staff.direct.slack.show', $dm));
    actingAs($this->bee)->get(route('grp.chat.staff.direct.slack.show', $dm))->assertOk();

    $props = function (User $user): array {
        $props = [];
        actingAs($user)->get(route('grp.chat.staff.slack.index'))->assertOk()
            ->assertInertia(function (AssertableInertia $inertia) use (&$props) {
                $props = $inertia->toArray()['props'];
            });

        return $props;
    };
    expect(collect($props($this->viewer)['slack_direct_channels'])->pluck('id')->all())->toContain($dm->id)
        ->and(collect($props($this->viewer)['slack_channels'])->pluck('id')->all())->not->toContain($dm->id);

    $stranger = $this->stranger;
    SlackUser::create(['slack_id' => "USTR{$this->s}", 'user_id' => $stranger->id, 'email' => $stranger->email, 'real_name' => 'Stranger']);
    $strangerProps = $props($stranger);
    expect(collect([...$strangerProps['slack_direct_channels'], ...$strangerProps['slack_private_channels'], ...$strangerProps['slack_channels']])->pluck('id')->all())->not->toContain($dm->id);
    actingAs($stranger)->get(route('grp.chat.staff.direct.slack.show', $dm))->assertForbidden();
    actingAs($stranger)->get(route('grp.chat.staff.slack.show', $dm))->assertForbidden();
    actingAs($stranger)->get(route('grp.chat.staff.groups.slack.show', $dm))->assertForbidden();
    actingAs($stranger)->getJson(route('grp.chat.staff.slack.thread', [$dm, 'ts' => ($this->ts)(2)]))->assertForbidden();
    actingAs($stranger)->getJson(route('grp.chat.staff.slack.versions', [$dm, 'ts' => ($this->ts)(2)]))->assertNotFound();
    actingAs($stranger)->getJson(route('grp.chat.staff.slack.pins', $dm))->assertForbidden();
    actingAs($stranger)->getJson(route('grp.chat.staff.slack.files-links', $dm))->assertForbidden();
    actingAs($stranger)->getJson(route('grp.chat.staff.slack.stats', $dm))->assertForbidden();
    actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.stats', ['slackChannel' => $dm, 'range' => 'all']))->assertOk();
    actingAs($stranger)->postJson(route('grp.chat.staff.slack.read', $dm), ['ts' => ($this->ts)(2)])->assertForbidden();
    foreach ([$stranger, $this->viewer] as $searcher) {
        expect(actingAs($searcher)->getJson(route('grp.chat.staff.slack.search', ['q' => 'secret words']))->assertOk()->json('data'))->toBe([]);
    }
});

test('Slack DMs: B connecting fills B\'s gaps with B\'s own token and keeps the others\' text out; live events by B then keep B\'s words; nothing is duplicated, INI-431', function () {
    slackDirectSetup($this);
    $a = "UVIEW{$this->s}";
    $b = "UBEE{$this->s}";
    ($this->connectPrivately)($this->viewer, $a);
    ($this->webhook)(($this->dm)($b, 1), $a)->assertOk();
    ($this->webhook)(($this->dm)($b, 2, ['thread_ts' => ($this->ts)(1)]), $a)->assertOk();
    $dm = SlackChannel::where('slack_id', "DDM{$this->s}")->sole();

    \Illuminate\Support\Facades\Http::fake([
        'slack.com/api/conversations.members' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'members' => [$a, $b]]),
        'slack.com/api/conversations.history' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => [($this->dm)($b, 1), ($this->dm)($a, 9, ['text' => 'A text seen through B'])]]),
        'slack.com/api/conversations.replies' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => [($this->dm)($b, 1), ($this->dm)($b, 2, ['thread_ts' => ($this->ts)(1)])]]),
    ]);
    ($this->connectPrivately)($this->bee, $b);
    $totals = \App\Actions\Chat\Staff\Slack\FillSlackDirectGaps::run($this->bee);
    \App\Actions\Chat\Staff\Slack\FillSlackDirectGaps::run($this->bee);

    $rows = SlackMessage::where('slack_channel_id', $dm->id)->orderBy('ts')->get();
    expect($totals)->toBe(['channels' => 1, 'filled' => 2, 'complete' => true])
        ->and($rows->pluck('text', 'ts')->all())->toBe([($this->ts)(1) => "secret words 1 of $b", ($this->ts)(2) => "secret words 2 of $b"])
        ->and($rows->every(fn (SlackMessage $row) => $row->versions()->doesntExist()))->toBeTrue()
        ->and($rows[1]->thread_ts)->toBe(($this->ts)(1));
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), 'conversations.history') && $request->header('Authorization')[0] === "Bearer xoxp-test-$b");

    ($this->webhook)(($this->dm)($b, 3), $a)->assertOk();
    ($this->webhook)(($this->dm)($b, 3), $b)->assertOk();
    expect(SlackMessage::where('slack_channel_id', $dm->id)->where('ts', ($this->ts)(3))->sole()->text)->toBe("secret words 3 of $b");
});

test('Slack DMs: B switching off truly deletes B\'s DM words and earlier versions, deleted ones included, and they become gaps; A\'s words stay; deactivating a leaver deletes nothing, INI-431', function () {
    slackDirectSetup($this);
    $a = "UVIEW{$this->s}";
    $b = "UBEE{$this->s}";
    ($this->connectPrivately)($this->viewer, $a);
    ($this->connectPrivately)($this->bee, $b);
    ($this->webhook)(($this->dm)($b, 1), $a)->assertOk();
    ($this->webhook)(['type' => 'message', 'subtype' => 'message_changed', 'channel' => "DDM{$this->s}", 'channel_type' => 'im', 'message' => ($this->dm)($b, 1, ['text' => 'second wording', 'edited' => ['ts' => ($this->ts)(2)]])], $a)->assertOk();
    ($this->webhook)(($this->dm)($b, 3), $a)->assertOk();
    ($this->webhook)(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => "DDM{$this->s}", 'channel_type' => 'im', 'deleted_ts' => ($this->ts)(3)], $a)->assertOk();
    ($this->webhook)(($this->dm)($a, 4), $a)->assertOk();
    $dm      = SlackChannel::where('slack_id', "DDM{$this->s}")->sole();
    $edited  = SlackMessage::where('slack_channel_id', $dm->id)->where('ts', ($this->ts)(1))->sole();
    expect($edited->text)->toBe('second wording')
        ->and($edited->versions()->count())->toBe(1)
        ->and(SlackMessage::onlyTrashed()->where('slack_channel_id', $dm->id)->where('ts', ($this->ts)(3))->value('text'))->toBe("secret words 3 of $b");

    \Illuminate\Support\Facades\Http::fake(['slack.com/api/auth.revoke' => \Illuminate\Support\Facades\Http::response(['ok' => true])]);
    actingAs($this->bee)->withHeaders(['X-Inertia' => 'true'])->delete(route('grp.chat.staff.slack.connect.private.delete'));

    $rows = SlackMessage::withTrashed()->where('slack_channel_id', $dm->id)->orderBy('ts')->get()->keyBy('ts');
    expect($rows[($this->ts)(1)]->only(['text', 'data', 'slack_user_id']))->toBe(['text' => null, 'data' => null, 'slack_user_id' => $b])
        ->and($rows[($this->ts)(1)]->versions()->count())->toBe(0)
        ->and($rows[($this->ts)(3)]->text)->toBeNull()
        ->and($rows[($this->ts)(3)]->trashed())->toBeTrue()
        ->and($rows[($this->ts)(4)]->text)->toBe("secret words 4 of $a")
        ->and(collect(slackDirectStream($dm, $this->viewer))->firstWhere('ts', ($this->ts)(1))['is_gap'])->toBeTrue();

    ($this->webhook)(($this->dm)($b, 5), $a)->assertOk();
    expect(SlackMessage::where('slack_channel_id', $dm->id)->where('ts', ($this->ts)(5))->value('text'))->toBeNull();

    \App\Actions\Chat\Staff\Slack\Write\DisconnectSlackAccount::run($this->viewer, false);
    expect(SlackMessage::where('slack_channel_id', $dm->id)->where('ts', ($this->ts)(4))->value('text'))->toBe("secret words 4 of $a");

    actingAs($this->viewer)->delete(route('grp.chat.staff.slack.connect.delete'))->assertRedirect();
    expect(SlackMessage::where('slack_channel_id', $dm->id)->where('ts', ($this->ts)(4))->value('text'))->toBeNull();
});

function slackDirectHistoryFake(object $test, array $historyByChannel, ?Closure $onHistory = null): void
{
    \Illuminate\Support\Facades\Queue::fake();
    \Illuminate\Support\Sleep::fake();
    \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $request) use ($test, $historyByChannel, $onHistory) {
        $method  = \Illuminate\Support\Str::afterLast(parse_url($request->url(), PHP_URL_PATH), '/');
        $data    = $request->data();
        $channel = $data['channel'] ?? null;
        $test->slackCalls[] = [$method, $channel, $request->header('Authorization')[0] ?? null];
        if ($method === 'users.conversations') {
            return \Illuminate\Support\Facades\Http::response(['ok' => true, 'channels' => array_map(fn (string $id) => ['id' => $id, str_starts_with($id, 'G') ? 'is_mpim' : 'is_im' => true], array_keys($historyByChannel))]);
        }
        if ($method === 'conversations.members') {
            return \Illuminate\Support\Facades\Http::response(['ok' => true, 'members' => ["UVIEW{$test->s}", "UBEE{$test->s}"]]);
        }
        if ($method === 'conversations.history' && $onHistory && ($answer = $onHistory($channel, $data))) {
            return $answer;
        }
        if ($method === 'conversations.history') {
            return \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => $historyByChannel[$channel] ?? []]);
        }
        if ($method === 'conversations.replies') {
            return \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => collect($historyByChannel[$channel] ?? [])->where('thread_ts', $data['ts'])->values()->all()]);
        }

        return \Illuminate\Support\Facades\Http::response(['ok' => true]);
    });
}

test('Slack DM history: the person Slack lists a DM as being with becomes a member, though conversations.members leaves them out, so the DM is named after them and not after its reader', function () {
    slackDirectSetup($this);
    $dm = "DWHO{$this->s}";
    SlackUser::create(['slack_id' => "UWHO{$this->s}", 'display_name' => 'Who Person']);
    \Illuminate\Support\Facades\Queue::fake();
    \Illuminate\Support\Sleep::fake();
    \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $request) use ($dm) {
        $method = \Illuminate\Support\Str::afterLast(parse_url($request->url(), PHP_URL_PATH), '/');

        return match ($method) {
            'users.conversations'   => \Illuminate\Support\Facades\Http::response(['ok' => true, 'channels' => [['id' => $dm, 'is_im' => true, 'user' => "UWHO{$this->s}"]]]),
            'conversations.members' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'members' => ["UVIEW{$this->s}"]]),
            default                 => \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => []]),
        };
    });
    ($this->connectPrivately)($this->viewer, "UVIEW{$this->s}");

    \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);

    $channel = SlackChannel::where('slack_id', $dm)->sole();
    expect($channel->members()->pluck('slack_user_id')->sort()->values()->all())->toBe(["UVIEW{$this->s}", "UWHO{$this->s}"])
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::directName($channel, $this->viewer))->toBe('Who Person');
});

test('Slack DM history: Try again now queues the person\'s walk once, only while it has not finished, from the settings button', function () {
    slackDirectSetup($this);
    \Illuminate\Support\Facades\Queue::fake();
    $connection = ($this->connectPrivately)($this->viewer, "UVIEW{$this->s}");
    \Illuminate\Support\Facades\Cache::forget("slack-direct-history-waiting:{$this->viewer->id}");
    $walks = fn () => \Illuminate\Support\Facades\Queue::pushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory && $job->getParameters()[0] === $this->viewer->id)->count();
    $before = $walks();

    actingAs($this->viewer)->post(route('grp.chat.staff.slack.connect.private.retry'))->assertRedirect();
    actingAs($this->viewer)->post(route('grp.chat.staff.slack.connect.private.retry'))->assertRedirect();

    expect($walks() - $before)->toBe(1);

    \Illuminate\Support\Facades\Cache::forget("slack-direct-history-waiting:{$this->viewer->id}");
    $connection->forceFill(['direct_history_finished_at' => now()])->save();
    expect(\App\Actions\Chat\Staff\Slack\Write\RetrySlackDirectHistory::run($this->viewer, \App\Actions\Chat\Staff\Slack\SlackWorkspace::main()))->toBeFalse()
        ->and($walks() - $before)->toBe(1);
});

test('Slack DM history: a DM that turns out to be with Slackbot during the walk is passed over, and the walk goes on and finishes', function () {
    slackDirectSetup($this);
    $a     = "UVIEW{$this->s}";
    $bot   = "DBOT{$this->s}";
    $human = "DHUMAN{$this->s}";
    \Illuminate\Support\Facades\Queue::fake();
    \Illuminate\Support\Sleep::fake();
    \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $request) use ($a, $bot, $human) {
        $method  = \Illuminate\Support\Str::afterLast(parse_url($request->url(), PHP_URL_PATH), '/');
        $channel = $request->data()['channel'] ?? null;

        return match (true) {
            $method === 'users.conversations'                               => \Illuminate\Support\Facades\Http::response(['ok' => true, 'channels' => [['id' => $bot, 'is_im' => true], ['id' => $human, 'is_im' => true]]]),
            $method === 'conversations.members' && $channel === $bot         => \Illuminate\Support\Facades\Http::response(['ok' => true, 'members' => [$a, 'USLACKBOT']]),
            $method === 'conversations.members'                             => \Illuminate\Support\Facades\Http::response(['ok' => true, 'members' => [$a]]),
            $method === 'conversations.history' && $channel === $human       => \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => [($this->dm)($a, 1, ['channel' => $human])]]),
            default                                                         => \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => []]),
        };
    });
    ($this->connectPrivately)($this->viewer, $a);

    $totals = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);

    expect($totals['finished'])->toBeTrue()
        ->and(SlackMessage::where('slack_channel_id', SlackChannel::where('slack_id', $human)->value('id'))->where('ts', ($this->ts)(1))->value('text'))->toBe("secret words 1 of $a")
        ->and(SlackChannel::keptDirect()->where('slack_id', $bot)->exists())->toBeFalse();
});

test('Slack DM gaps: a rate-limited Slack call waits as long as Slack asks and tries again instead of leaving the gaps for another day', function () {
    slackDirectSetup($this);
    ($this->connectPrivately)($this->viewer, "UVIEW{$this->s}");
    \Illuminate\Support\Sleep::fake();
    \Illuminate\Support\Facades\Http::fake([
        'slack.com/api/conversations.members' => \Illuminate\Support\Facades\Http::sequence()
            ->push(['ok' => false, 'error' => 'ratelimited'], 429, ['Retry-After' => '7'])
            ->push(['ok' => true, 'members' => ["UVIEW{$this->s}"]]),
    ]);
    $client = \App\Actions\Chat\Staff\Slack\Write\SlackWriteClient::for($this->viewer, \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());

    $answer = \App\Actions\Chat\Staff\Slack\FillSlackDirectGaps::patiently($client, 'conversations.members', ['channel' => "DANY{$this->s}"]);

    expect($answer['members'])->toBe(["UVIEW{$this->s}"]);
    \Illuminate\Support\Sleep::assertSleptTimes(1);
    \Illuminate\Support\Sleep::assertSequence([\Illuminate\Support\Sleep::for(7)->seconds()]);
});

test('Slack DM history: a DM Slack refuses is skipped with its error logged, the other DMs are still brought, a gone DM lets the walk finish and any other refusal is tried again next run', function () {
    slackDirectSetup($this);
    $a    = "UVIEW{$this->s}";
    $kept = "DKEPT{$this->s}";
    $gone = "DGONE{$this->s}";
    $busy = "DBUSY{$this->s}";
    \Illuminate\Support\Facades\Log::spy();
    $refuse = [$gone => 'channel_not_found'];
    slackDirectHistoryFake($this, [$gone => [], $kept => [($this->dm)($a, 1, ['channel' => $kept])], $busy => []], function (?string $channel) use (&$refuse) {
        return isset($refuse[$channel]) ? \Illuminate\Support\Facades\Http::response(['ok' => false, 'error' => $refuse[$channel]]) : null;
    });
    ($this->connectPrivately)($this->viewer, $a);

    $totals = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);

    expect($totals['finished'])->toBeTrue()
        ->and(SlackMessage::where('slack_channel_id', SlackChannel::where('slack_id', $kept)->value('id'))->where('ts', ($this->ts)(1))->value('text'))->toBe("secret words 1 of $a");
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Slack DM history skipped' && $context['channel'] === $gone && $context['error'] === 'channel_not_found');

    $refuse = [$busy => 'internal_error'];
    \App\Models\Chat\SlackConnection::where('user_id', $this->viewer->id)->update(['direct_history_finished_at' => null, 'direct_history_started_at' => now()->addSecond()]);
    \Illuminate\Support\Carbon::setTestNow(now()->addSeconds(2));

    $again = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);

    expect($again['finished'])->toBeFalse()
        ->and($again['failed'])->toBe(['1 conversations to retry']);
    \Illuminate\Support\Carbon::setTestNow();
});

test('Slack DM history: A\'s walk keeps A\'s words and stores B\'s as gaps with no text, skips bots, reads threads, shows A the progress; B\'s walk fills B\'s gaps; members only, INI-433', function () {
    slackDirectSetup($this);
    $a  = "UVIEW{$this->s}";
    $b  = "UBEE{$this->s}";
    $dm = "DDM{$this->s}";
    $gm = "GMP{$this->s}";
    $history = [
        $dm => [($this->dm)($a, 1, ['reply_count' => 1]), ($this->dm)($b, 2), ($this->dm)('USLACKBOT', 3, ['bot_id' => 'B1'])],
        $gm => [($this->dm)($b, 4, ['channel' => $gm])],
    ];
    $history[$dm][] = ($this->dm)($b, 5, ['thread_ts' => ($this->ts)(1)]);
    slackDirectHistoryFake($this, $history);
    $connection = ($this->connectPrivately)($this->viewer, $a);

    $totals = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);

    $channel = SlackChannel::where('slack_id', $dm)->sole();
    $rows    = SlackMessage::where('slack_channel_id', $channel->id)->orderBy('ts')->get()->keyBy('ts');
    expect($totals['finished'])->toBeTrue()
        ->and($rows->keys()->all())->toBe([($this->ts)(1), ($this->ts)(2), ($this->ts)(5)])
        ->and($rows[($this->ts)(1)]->text)->toBe("secret words 1 of $a")
        ->and($rows[($this->ts)(2)]->only(['text', 'data', 'slack_user_id']))->toBe(['text' => null, 'data' => null, 'slack_user_id' => $b])
        ->and($rows[($this->ts)(5)]->text)->toBeNull()
        ->and(SlackChannel::where('slack_id', $gm)->sole()->direct_type)->toBe('mpim')
        ->and(\App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::progress($connection->refresh()))->toBe(['done' => 2, 'total' => 2, 'finished' => true])
        ->and(SlackChannel::directVisibleTo($this->viewer)->whereKey($channel->id)->exists())->toBeTrue()
        ->and(SlackChannel::directVisibleTo($this->stranger)->whereKey($channel->id)->exists())->toBeFalse();
    $slackSection = collect(actingAs($this->viewer)->withoutVite()->get(route('grp.profile.edit'))->assertOk()->inertiaProps()['formData']['blueprint'])->firstWhere('key', 'slack');
    expect($slackSection['fields']['slack_connection']['connection']['private']['history'])->toBe(['done' => 2, 'total' => 2, 'finished' => true]);

    ($this->connectPrivately)($this->bee, $b);
    \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->bee);

    $rows = SlackMessage::where('slack_channel_id', $channel->id)->orderBy('ts')->get()->keyBy('ts');
    expect($rows->pluck('text', 'ts')->all())->toBe([($this->ts)(1) => "secret words 1 of $a", ($this->ts)(2) => "secret words 2 of $b", ($this->ts)(5) => "secret words 5 of $b"])
        ->and(SlackMessage::where('slack_channel_id', SlackChannel::where('slack_id', $gm)->value('id'))->sole()->text)->toBe("secret words 4 of $b");
});

test('a direct chat reads the Slack DM of the same two people beside it: own words only, gaps without text, archived DMs kept, pages without holes; being in the aiku chat opens nobody else\'s Slack DM, INI-635', function () {
    slackDirectSetup($this);
    ($this->connectPrivately)($this->viewer, "UVIEW{$this->s}");
    $direct = function (User $one, User $two): \App\Models\Chat\StaffConversation {
        $conversation = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'dm', 'dm_key' => \App\Models\Chat\StaffConversation::dmKey([$one->id, $two->id])]);
        $conversation->addParticipants([$one->id, $two->id]);

        return $conversation;
    };
    $chat = $direct($this->viewer, $this->bee);
    $read = fn (User $user, \App\Models\Chat\StaffConversation $conversation, array $query = []) => actingAs($user)->getJson(route('grp.chat.staff.conversations.slack-messages.index', ['staffConversation' => $conversation->ulid, ...$query]));

    $read($this->viewer, $chat)->assertOk()->assertExactJson(['sends_to' => 'aiku', 'channel' => null, 'messages' => [], 'has_more' => false]);

    $channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DONE{$this->s}", 'direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false]);
    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->addMembers($channel, ["UVIEW{$this->s}", "UBEE{$this->s}"]);
    $perPage = \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::PER_PAGE;
    foreach (range(1, $perPage + 2) as $i) {
        $isGap = $i === $perPage + 2;
        $channel->messages()->create([
            'ts'            => ($this->ts)($i),
            'sent_at'       => \Illuminate\Support\Carbon::createFromTimestamp((int) ($this->ts)($i)),
            'slack_user_id' => $isGap ? "UBEE{$this->s}" : "UVIEW{$this->s}",
            'user_id'       => $isGap ? $this->bee->id : $this->viewer->id,
            'text'          => $isGap ? null : "kept words $i",
            'data'          => $isGap ? null : ['type' => 'message', 'text' => "kept words $i"],
        ]);
    }

    $newest = $read($this->viewer, $chat)->assertOk()->assertJsonPath('channel.id', $channel->id)->assertJsonPath('has_more', true)->assertJsonCount($perPage, 'messages');
    expect($newest->headers->get('Cache-Control'))->toContain('no-store')
        ->and($newest->json('messages.0.ts'))->toBe(($this->ts)(3))
        ->and($newest->json('messages.'.($perPage - 1).'.is_gap'))->toBeTrue()
        ->and($newest->json('messages.'.($perPage - 1).'.nodes'))->toBe([]);
    $older = $read($this->viewer, $chat, ['before_ts' => $newest->json('messages.0.ts')])->assertOk()->assertJsonPath('has_more', false);
    expect(array_column($older->json('messages'), 'ts'))->toBe([($this->ts)(1), ($this->ts)(2)]);

    $read($this->bee, $chat)->assertOk()->assertJsonPath('channel.id', $channel->id);

    $channel->update(['is_archived' => true]);
    $read($this->viewer, $chat)->assertOk()->assertJsonPath('channel.id', $channel->id)->assertJsonPath('channel.is_archived', true);

    $read($this->stranger, $chat)->assertForbidden();
    $read($this->stranger, $direct($this->stranger, $this->bee))->assertOk()->assertJsonPath('channel', null)->assertJsonPath('messages', []);
    $read($this->viewer, $chat, ['before_ts' => 'x'])->assertUnprocessable();

    $group = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group']);
    $group->addParticipants([$this->viewer->id, $this->bee->id]);
    $read($this->viewer, $group)->assertForbidden();

    $channel->members()->where('slack_user_id', "UVIEW{$this->s}")->delete();
    $read($this->viewer, $chat)->assertOk()->assertJsonPath('channel', null)->assertJsonPath('messages', []);
});

test('the chat tabs and the right bar get unread counts of the viewer\'s own open Slack DMs by person, never words, and nothing for anyone else, INI-635', function () {
    slackDirectSetup($this);
    $channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DUNREAD{$this->s}", 'direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false]);
    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->addMembers($channel, ["UVIEW{$this->s}", "UBEE{$this->s}"]);
    foreach ([1, 2, 3] as $i) {
        $channel->messages()->create([
            'ts'            => ($this->ts)($i),
            'sent_at'       => \Illuminate\Support\Carbon::createFromTimestamp((int) ($this->ts)($i)),
            'slack_user_id' => "UBEE{$this->s}",
            'user_id'       => $this->bee->id,
            'text'          => "kept words $i",
            'data'          => ['type' => 'message', 'text' => "kept words $i"],
        ]);
    }
    \Illuminate\Support\Facades\DB::table('slack_channel_reads')->insert(['user_id' => $this->viewer->id, 'slack_channel_id' => $channel->id, 'last_read_ts' => ($this->ts)(1), 'created_at' => now(), 'updated_at' => now()]);
    $unread = fn (User $user) => actingAs($user)->getJson(route('grp.chat.staff.slack.direct-unread'))->assertOk();

    $mine = $unread($this->viewer)->assertExactJson(['people' => [(string) $this->bee->id => ['channel_id' => $channel->id, 'count' => 2]], 'others' => []]);
    expect($mine->headers->get('Cache-Control'))->toContain('no-store')
        ->and($mine->getContent())->not->toContain('kept words');
    $unread($this->bee)->assertExactJson(['people' => [(string) $this->viewer->id => ['channel_id' => $channel->id, 'count' => 0]], 'others' => []]);
    expect($unread($this->stranger)->getContent())->toBe('{"people":{},"others":[]}');

    $channel->update(['is_archived' => true]);
    expect($unread($this->viewer)->getContent())->toBe('{"people":{},"others":[]}');
});

test('Slack DM history: a revoked token ends the walk, asks to reconnect and hands over to the next person; after reconnecting it resumes without re-reading what was done, INI-433', function () {
    slackDirectSetup($this);
    $a        = "UVIEW{$this->s}";
    $first    = "DONE{$this->s}";
    $second   = "DTWO{$this->s}";
    $revoked  = true;
    slackDirectHistoryFake($this, [$first => [($this->dm)($a, 1, ['channel' => $first])], $second => [($this->dm)($a, 2, ['channel' => $second])]], function (?string $channel) use ($second, &$revoked) {
        return $channel === $second && $revoked ? \Illuminate\Support\Facades\Http::response(['ok' => false, 'error' => 'token_revoked']) : null;
    });
    $connection = ($this->connectPrivately)($this->viewer, $a);
    ($this->connectPrivately)($this->bee, "UBEE{$this->s}");

    $totals = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);
    expect($totals['finished'])->toBeFalse()
        ->and($totals['failed'])->not->toBe([])
        ->and($connection->refresh()->needs_reconnect)->toBeTrue()
        ->and(\App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::progress($connection))->toBe(['done' => 1, 'total' => 2, 'finished' => false]);
    \Illuminate\Support\Facades\Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory && $job->getParameters() === [$this->bee->id, null]);

    $revoked = false;
    $connection->forceFill(['needs_reconnect' => false])->save();
    $this->slackCalls = [];
    $totals = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);

    $historyReads = collect($this->slackCalls)->where(0, 'conversations.history')->pluck(1)->all();
    expect($totals['finished'])->toBeTrue()
        ->and($historyReads)->toBe([$second])
        ->and(SlackMessage::where('slack_channel_id', SlackChannel::where('slack_id', $second)->value('id'))->sole()->text)->toBe("secret words 2 of $a");
});

test('Slack DM history: switching off mid-walk stops it at the next page and keeps nothing from that page; a slice that runs out of time queues itself again, INI-433', function () {
    slackDirectSetup($this);
    $a     = "UVIEW{$this->s}";
    $dm    = "DDM{$this->s}";
    $other = "DOTH{$this->s}";
    slackDirectHistoryFake($this, [$dm => [], $other => []], function (?string $channel) use ($a, $dm) {
        if ($channel !== $dm) {
            return null;
        }
        \App\Models\Chat\SlackConnection::where('slack_user_id', $a)->first()->endPrivateConsent('withdrawn');

        return \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => [($this->dm)($a, 1)], 'response_metadata' => ['next_cursor' => 'next']]);
    });
    ($this->connectPrivately)($this->viewer, $a);

    $totals = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer);

    expect($totals['finished'])->toBeFalse()
        ->and(SlackMessage::where('slack_channel_id', SlackChannel::where('slack_id', $dm)->value('id'))->count())->toBe(0)
        ->and(collect($this->slackCalls)->where(0, 'conversations.history')->count())->toBe(1);
    \Illuminate\Support\Facades\Queue::assertNothingPushed();

    slackDirectHistoryFake($this, [$dm => [], $other => []]);
    ($this->connectPrivately)($this->viewer, $a);
    $totals = \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer, 0);
    expect($totals['timed_out'])->toBeTrue();
    \Illuminate\Support\Facades\Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory && $job->getParameters() === [$this->viewer->id, null]);
});

function slackDirectStream(SlackChannel $channel, User $viewer): array
{
    $messages = \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::streamQuery($channel)->with(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::relations())->orderByDesc('ts')->get(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::COLUMNS);

    return \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::make()->rows($channel, $messages, $viewer);
}

function slackPrivateFilesSetup(object $test): void
{
    slackDirectSetup($test);
    app()->instance('group', $test->group);
    setPermissionsTeamId($test->group->id);
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Config::set('filesystems.disks.staff-chat-r2.bucket', null);
    \Illuminate\Support\Facades\Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-bot');
    $s = $test->s;
    ($test->connectPrivately)($test->viewer, "UVIEW$s");
    \Illuminate\Support\Facades\Http::fake([
        "files.slack.com/files-pri/T1-FPCH$s/*" => fn () => \Illuminate\Support\Facades\Http::response('channel bytes', 200, ['Content-Type' => 'application/pdf']),
        "files.slack.com/files-pri/T1-FPDM$s/*" => \Illuminate\Support\Facades\Http::response('dm bytes', 200, ['Content-Type' => 'image/png']),
        "files.slack.com/files-pri/T1-FPBEE$s/*" => \Illuminate\Support\Facades\Http::response('bee bytes', 200, ['Content-Type' => 'image/png']),
        'slack.com/api/files.info*' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'file' => ['id' => "FPDM$s", 'name' => 'payslip march.png', 'mimetype' => 'image/png', 'size' => 8, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FPDM$s/download/payslip-march.png"]]),
    ]);
    $test->privateChannel = SlackChannel::create(['group_id' => $test->group->id, 'slack_id' => "GPF$s", 'name' => "secret-files-$s", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    $test->privateChannel->members()->create(['slack_user_id' => "UVIEW$s"]);
    $test->channelFile = ['id' => "FPCH$s", 'name' => 'contract.pdf', 'mimetype' => 'application/pdf', 'size' => 13, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FPCH$s/download/contract.pdf"];
    $test->channelMessage = \App\Actions\Chat\Staff\Slack\StoreSlackPrivateMessage::run(['type' => 'message', 'channel' => "GPF$s", 'channel_type' => 'group', 'user' => "UVIEW$s", 'text' => 'the contract', 'ts' => ($test->ts)(1), 'files' => [$test->channelFile]]);
    ($test->webhook)(($test->dm)("UVIEW$s", 2, ['files' => [['id' => "FPDM$s", 'file_access' => 'check_file_info']]]), "UVIEW$s")->assertOk();
    $test->dmChannel = SlackChannel::where('slack_id', "DDM$s")->sole();
    $test->dmMessage = SlackMessage::where('slack_channel_id', $test->dmChannel->id)->where('ts', ($test->ts)(2))->sole();
    $test->fileUrl   = fn (SlackMessage $message, string $slackFileId, array $query = []) => route('grp.chat.staff.slack.files.show', ['slackMessage' => $message->id, 'slackFile' => $slackFileId, ...$query]);
}

test('Slack private files: a private channel file (bot in it) and a DM file (author\'s own token) are kept on a private disk under an opaque name, never in the media library, and stream to members only with no-store; a non-member, a group admin and an engineer get 404; a public message sharing the id never serves the private copy, nor a private message the public one, INI-441', function () {
    slackPrivateFilesSetup($this);
    $s = $this->s;

    $channelCopy = \App\Models\Chat\SlackFile::where('slack_id', "FPCH$s")->sole();
    $dmCopy      = \App\Models\Chat\SlackFile::where('slack_id', "FPDM$s")->sole();
    foreach ([[$channelCopy, 'channel bytes'], [$dmCopy, 'dm bytes']] as [$copy, $bytes]) {
        expect($copy->only(['state', 'is_private', 'media_id', 'disk']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED, 'is_private' => true, 'media_id' => null, 'disk' => 'local'])
            ->and($copy->path)->toMatch('/^slack-private-files\/[0-9a-z]{26}$/')
            ->and($copy->getMedia('slack_files'))->toHaveCount(0)
            ->and($copy->temporaryUrl())->toBeNull()
            ->and(\Illuminate\Support\Facades\Storage::disk('local')->get($copy->path))->toBe($bytes);
    }
    expect($dmCopy->name)->toBe('payslip march.png');
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), "T1-FPCH$s") && $request->hasHeader('Authorization', 'Bearer xoxb-bot'));
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), 'files.info') && $request->hasHeader('Authorization', "Bearer xoxp-test-UVIEW$s"));
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), "T1-FPDM$s") && $request->hasHeader('Authorization', "Bearer xoxp-test-UVIEW$s"));
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => (str_contains($request->url(), 'files.info') || str_contains($request->url(), "T1-FPDM$s")) && $request->hasHeader('Authorization', 'Bearer xoxb-bot'));

    foreach ([[$this->channelMessage, "FPCH$s", 'channel bytes', 'contract.pdf'], [$this->dmMessage, "FPDM$s", 'dm bytes', 'payslip march.png']] as [$message, $slackFileId, $bytes, $name]) {
        $response = actingAs($this->viewer)->get(($this->fileUrl)($message, $slackFileId))->assertOk();
        expect($response->streamedContent())->toBe($bytes)
            ->and($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('Content-Type'))->toBe('application/octet-stream')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain($name);
        actingAs($this->viewer)->get(($this->fileUrl)($message, $slackFileId, ['variant' => 'thumbnail']))->assertNotFound();
    }
    expect(slackDirectStream($this->privateChannel, $this->viewer)[0]['files'][0])->toMatchArray(['state' => 'ready', 'is_image' => false, 'opens_in_tab' => false, 'thumbnail_url' => null, 'url' => ($this->fileUrl)($this->channelMessage, "FPCH$s")])
        ->and(collect(slackDirectStream($this->dmChannel, $this->viewer))->firstWhere('ts', ($this->ts)(2))['files'][0])->toMatchArray(['state' => 'ready', 'is_image' => true, 'thumbnail_url' => ($this->fileUrl)($this->dmMessage, "FPDM$s")]);

    $person = function (string $key, ?string $role = null) use ($s): User {
        $user = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
        if ($role) {
            $user->assignRole($role);
        }
        SlackUser::create(['slack_id' => "U$key$s", 'user_id' => $user->id, 'email' => $user->email, 'real_name' => $key]);

        return $user->refresh();
    };
    $engineer = $person('ENGR', 'help-desk-clerk');
    expect(\App\Models\Helpers\Ticket::canBeManagedBy($engineer))->toBeTrue();
    foreach ([$person('OUTS'), $person('ADMN', 'group-admin'), $engineer, $this->bee] as $refused) {
        actingAs($refused)->get(($this->fileUrl)($this->channelMessage, "FPCH$s"))->assertNotFound();
        actingAs($refused)->get(($this->fileUrl)($this->dmMessage, "FPDM$s"))->assertNotFound();
    }

    $publicTwin = SlackMessage::create(['slack_channel_id' => $this->channel->id, 'ts' => ($this->ts)(3), 'slack_user_id' => "UANN$s", 'text' => 'same file in public', 'sent_at' => now(), 'data' => ['files' => [$this->channelFile]]]);
    actingAs($this->viewer)->get(($this->fileUrl)($publicTwin, "FPCH$s"))->assertNotFound();
    expect(\App\Actions\Chat\Staff\Slack\GetSlackMessageFiles::make()->handle(collect([$publicTwin]))[$publicTwin->id][0])->toMatchArray(['state' => 'pending', 'url' => null]);

    \App\Models\Chat\SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "FPUB$s", 'state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED, 'disk' => \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::LARGE_DISK, 'path' => "slack-files/FPUB$s/x.png"]);
    $reuses = SlackMessage::create(['slack_channel_id' => $this->privateChannel->id, 'ts' => ($this->ts)(4), 'slack_user_id' => "UVIEW$s", 'text' => 'public file here', 'sent_at' => now(), 'data' => ['files' => [['id' => "FPUB$s", 'name' => 'x.png', 'mode' => 'hosted']]]]);
    actingAs($this->viewer)->get(($this->fileUrl)($reuses, "FPUB$s"))->assertNotFound();
    expect(\App\Actions\Chat\Staff\Slack\GetSlackMessageFiles::make()->handle(collect([$reuses]), true)[$reuses->id][0])->toMatchArray(['state' => 'pending', 'note' => 'File not available yet', 'url' => null]);
});

test('Slack private files: a DM file of an author without the opt-in is never copied and the bot token is never used for it; deleteStoredCopy removes the bytes, twice safely, and slack:copy-message-files --private copies existing private files once, INI-441', function () {
    slackPrivateFilesSetup($this);
    $s = $this->s;

    $beeFile = ['id' => "FPBEE$s", 'name' => 'bee.png', 'mimetype' => 'image/png', 'size' => 9, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FPBEE$s/download/bee.png"];
    ($this->webhook)(($this->dm)("UBEE$s", 5, ['files' => [$beeFile]]), "UVIEW$s")->assertOk();
    $beeWithData = SlackMessage::create(['slack_channel_id' => $this->dmChannel->id, 'ts' => ($this->ts)(6), 'slack_user_id' => "UBEE$s", 'text' => 'bee words', 'sent_at' => now(), 'data' => ['files' => [$beeFile]]]);
    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($beeWithData, "FPBEE$s"))->toBeNull()
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->handle($this->dmChannel, pause: 0, private: true))->toBe(['queued' => 0, 'recorded' => 0])
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FPBEE$s")->exists())->toBeFalse();
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => str_contains($request->url(), "T1-FPBEE$s"));
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => (str_contains($request->url(), 'files.info') || str_contains($request->url(), "T1-FPDM$s")) && $request->hasHeader('Authorization', 'Bearer xoxb-bot'));

    $copy = \App\Models\Chat\SlackFile::where('slack_id', "FPCH$s")->sole();
    $path = $copy->path;
    $copy->deleteStoredCopy();
    $copy->deleteStoredCopy();
    expect(\Illuminate\Support\Facades\Storage::disk('local')->exists($path))->toBeFalse()
        ->and($copy->fresh()->only(['state', 'disk', 'path', 'media_id']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::PENDING, 'disk' => null, 'path' => null, 'media_id' => null]);
    actingAs($this->viewer)->get(($this->fileUrl)($this->channelMessage, "FPCH$s"))->assertNotFound();

    \Illuminate\Support\Facades\Queue::fake();
    \App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->handle($this->privateChannel, limit: 1, pause: 0, private: true);
    \Illuminate\Support\Facades\Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Chat\Staff\Slack\CopySlackMessageFile && $job->getParameters() === [$this->channelMessage->id, "FPCH$s"]);
    app()->forgetInstance('queue');
    \Illuminate\Support\Facades\Queue::clearResolvedInstances();

    $this->privateChannel->update(['is_member' => false]);
    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->dryRun($this->privateChannel, private: true))->toBe(['to_copy' => ['files' => 1, 'bytes' => 13]])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->dryRun($this->privateChannel))->toBe([])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->handle($this->privateChannel, pause: 0))->toBe(['queued' => 0, 'recorded' => 0])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->handle($this->privateChannel, pause: 0, private: true))->toBe(['queued' => 1, 'recorded' => 0])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->handle($this->privateChannel, pause: 0, private: true))->toBe(['queued' => 0, 'recorded' => 0]);
    $again = $copy->fresh();
    expect($again->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED)
        ->and($again->path)->not->toBe($path)
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->get($again->path))->toBe('channel bytes');
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), "T1-FPCH$s") && $request->hasHeader('Authorization', "Bearer xoxp-test-UVIEW$s"));
});

test('Slack private files: a real picture in a private channel shows inline to members, never cached, and its thumbnail is the picture itself; a file only named as a picture is still downloaded, INI-638', function () {
    slackPrivateFilesSetup($this);
    $s   = $this->s;
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    \Illuminate\Support\Facades\Storage::disk('local')->put("slack-private-files/pic$s", $png);
    \App\Models\Chat\SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "FPIC$s", 'is_private' => true, 'name' => 'how-to.png', 'mime_type' => 'image/png', 'size' => strlen($png), 'state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED, 'disk' => 'local', 'path' => "slack-private-files/pic$s"]);
    $message = SlackMessage::create(['slack_channel_id' => $this->privateChannel->id, 'ts' => ($this->ts)(7), 'slack_user_id' => "UVIEW$s", 'text' => 'see the drawing', 'sent_at' => now(), 'data' => ['files' => [['id' => "FPIC$s", 'name' => 'how-to.png', 'mimetype' => 'image/png', 'mode' => 'hosted']]]]);

    $response = actingAs($this->viewer)->get(($this->fileUrl)($message, "FPIC$s"))->assertOk();
    expect($response->streamedContent())->toBe($png)
        ->and($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    actingAs($this->viewer)->get(($this->fileUrl)($message, "FPIC$s", ['variant' => 'thumbnail']))->assertOk();
    expect(collect(slackDirectStream($this->privateChannel, $this->viewer))->firstWhere('ts', ($this->ts)(7))['files'][0])
        ->toMatchArray(['is_image' => true, 'thumbnail_url' => ($this->fileUrl)($message, "FPIC$s")]);

    $fake = actingAs($this->viewer)->get(($this->fileUrl)($this->dmMessage, "FPDM$s"))->assertOk();
    expect($fake->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($fake->headers->get('Content-Disposition'))->toContain('attachment');
});

test('Slack second workspace: its signed events create and fill its own channels, a forged team or the other app\'s events on a channel it does not own change nothing, a clashing name reads -awa in aiku only, and a private channel there is read through the person\'s account in that workspace, INI-540', function () {
    \Illuminate\Support\Facades\Config::set('services.slack.signing_secret', 'shh');
    \Illuminate\Support\Facades\Config::set('services.slack.team_id', 'TMAIN');
    \Illuminate\Support\Facades\Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa']]);
    Event::fake([SlackChannelMessageChanged::class]);
    $webhook = function (array $payload, string $secret) {
        $body      = json_encode($payload);
        $timestamp = (string) time();

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], ['HTTP_X_SLACK_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", $secret), 'CONTENT_TYPE' => 'application/json'], $body);
    };
    $message = fn (string $channel, int $i) => ['type' => 'message', 'channel' => $channel, 'channel_type' => 'channel', 'user' => "UANN{$this->s}", 'text' => "AW message $i", 'ts' => ($this->ts)($i)];
    $stored  = fn (string $channel, int $i) => SlackMessage::whereHas('channel', fn ($query) => $query->where('slack_id', $channel))->where('ts', ($this->ts)($i))->exists();

    $webhook(['type' => 'url_verification', 'challenge' => 'awa-challenge'], 'awa-secret')->assertOk()->assertJsonPath('challenge', 'awa-challenge');
    $webhook(['type' => 'event_callback', 'team_id' => 'TAWA', 'event' => $message("CAWA{$this->s}", 1)], 'awa-secret')->assertOk();
    $awaChannel = SlackChannel::where('slack_id', "CAWA{$this->s}")->sole();
    expect($awaChannel->slack_team_id)->toBe('TAWA')
        ->and($stored("CAWA{$this->s}", 1))->toBeTrue();

    $webhook(['type' => 'event_callback', 'team_id' => 'TAWA', 'event' => $message("CAWA{$this->s}", 3)], 'wrong')->assertUnauthorized();
    $webhook(['type' => 'event_callback', 'team_id' => 'TMAIN', 'event' => $message("CAWA{$this->s}", 4)], 'shh')->assertOk();
    $webhook(['type' => 'event_callback', 'team_id' => 'TAWA', 'event' => $message($this->channel->slack_id, 5)], 'awa-secret')->assertOk();
    $webhook(['type' => 'event_callback', 'team_id' => 'TMAIN', 'event' => $message($this->channel->slack_id, 6)], 'shh')->assertOk();
    expect($stored("CAWA{$this->s}", 3))->toBeFalse()
        ->and($stored("CAWA{$this->s}", 4))->toBeFalse()
        ->and($stored($this->channel->slack_id, 5))->toBeFalse()
        ->and($stored($this->channel->slack_id, 6))->toBeTrue();

    SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GMAINPAY{$this->s}", 'name' => "payroll-{$this->s}", 'is_public' => false, 'is_private' => true]);
    $awaPayroll = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CAWAPAY{$this->s}", 'name' => "payroll-{$this->s}", 'slack_team_id' => 'TAWA']);
    $awaGeneral = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CAWAGEN{$this->s}", 'name' => "live-{$this->s}", 'slack_team_id' => 'TAWA']);
    expect($awaGeneral->fresh()->name)->toBe("live-{$this->s}-awa")
        ->and($awaGeneral->fresh()->getRawOriginal('name'))->toBe("live-{$this->s}")
        ->and($awaPayroll->fresh()->name)->toBe("payroll-{$this->s}")
        ->and($awaChannel->fresh()->name)->toBeNull()
        ->and($this->channel->fresh()->name)->toBe("live-{$this->s}");

    $awaPrivate = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GAWA{$this->s}", 'name' => "secret-{$this->s}", 'slack_team_id' => 'TAWA', 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    $awaPrivate->members()->create(['slack_user_id' => "UVIEWAWA{$this->s}"]);
    expect($awaPrivate->isPrivateVisibleTo($this->viewer))->toBeFalse();
    SlackUser::create(['slack_id' => "UVIEWAWA{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer at AW', 'data' => ['team_id' => 'TAWA']]);
    expect($awaPrivate->isPrivateVisibleTo($this->viewer))->toBeTrue()
        ->and($awaPrivate->isPrivateVisibleTo($this->stranger))->toBeFalse()
        ->and(SlackChannel::linkedSlackPerson($this->viewer)->slack_id)->toBe("UVIEW{$this->s}");

    $shared = SlackUser::create(['slack_id' => "USHAREDAWA{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Shared mailbox at AW', 'data' => ['team_id' => 'TAWA']]);
    $sharedOnly = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GAWASHARED{$this->s}", 'name' => "shared-{$this->s}", 'slack_team_id' => 'TAWA', 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    $sharedOnly->members()->create(['slack_user_id' => $shared->slack_id]);
    expect($sharedOnly->isPrivateVisibleTo($this->viewer))->toBeFalse();
});

function slackAwaDirectSetup(object $test): void
{
    slackDirectSetup($test);
    \Illuminate\Support\Facades\Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage', 'client_id' => 'awa-client', 'client_secret' => 'awa-client-secret']]);
    foreach (['VIEW' => $test->viewer, 'BEE' => $test->bee] as $key => $user) {
        SlackUser::create(['slack_id' => "U{$key}AWA{$test->s}", 'user_id' => $user->id, 'email' => $user->email, 'real_name' => "$key at AW", 'data' => ['team_id' => 'TAWA']]);
    }
    $test->connectIn = function (User $user, string $slackId, string $teamId): \App\Models\Chat\SlackConnection {
        $connection = \App\Models\Chat\SlackConnection::create([
            'user_id' => $user->id, 'slack_user_id' => $slackId, 'team_id' => $teamId, 'token' => 'xoxp-test-'.$slackId, 'connected_at' => now(),
            'scopes'  => implode(',', [...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::USER_SCOPES, ...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_SCOPES]),
        ]);
        $connection->grantPrivateConsent('v-test', 't-test');

        return $connection;
    };
    $test->signed = function (array $event, string $authorizedBy, string $teamId, string $secret) use ($test) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event, 'authorizations' => [['team_id' => $teamId, 'user_id' => $authorizedBy, 'is_bot' => false]]]);
        $timestamp = (string) time();

        return $test->call('POST', route('webhooks.slack_events'), [], [], [], ['HTTP_X_SLACK_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", $secret), 'CONTENT_TYPE' => 'application/json'], $body);
    };
}

test('Slack DMs of another workspace: a yes there keeps the words, a yes counts only for the account that gave it (a main account\'s yes keeps its own words in a DM hosted there), only its own app and token deliver them, only members read them, and switching off there deletes only those words, INI-629', function () {
    slackAwaDirectSetup($this);
    $a    = "UVIEWAWA{$this->s}";
    $b    = "UBEEAWA{$this->s}";
    $dm   = "DAWA{$this->s}";
    $awa  = fn (array $event, string $by = '', string $team = 'TAWA') => ($this->signed)($event, $by ?: $a, $team, 'awa-secret')->assertOk();
    $text = fn (string $channel, int $i) => SlackMessage::whereHas('channel', fn ($query) => $query->where('slack_id', $channel))->where('ts', ($this->ts)($i))->first();
    $main = ($this->connectIn)($this->viewer, "UVIEW{$this->s}", 'TDM');
    ($this->connectIn)($this->bee, "UBEE{$this->s}", 'TDM');

    $awa(($this->dm)($a, 1, ['channel' => $dm]));
    expect(SlackChannel::where('slack_id', $dm)->exists())->toBeFalse();

    $awaConnection = ($this->connectIn)($this->viewer, $a, 'TAWA');
    $awa(($this->dm)($a, 1, ['channel' => "DFORGED{$this->s}"]), "UVIEW{$this->s}", 'TDM');
    $awa(($this->dm)($a, 1, ['channel' => "DFORGED{$this->s}"]), $a, 'TDM');
    ($this->signed)(($this->dm)($a, 1, ['channel' => "DFORGED{$this->s}"]), $a, 'TAWA', 'shh')->assertOk();
    expect(SlackChannel::where('slack_id', "DFORGED{$this->s}")->exists())->toBeFalse();

    $awa(($this->dm)($a, 1, ['channel' => $dm]));
    $awa(($this->dm)($b, 2, ['channel' => $dm]));
    $awa(($this->dm)("UBEE{$this->s}", 3, ['channel' => $dm]));
    ($this->webhook)(($this->dm)("UVIEW{$this->s}", 4), "UVIEW{$this->s}")->assertOk();
    $channel = SlackChannel::where('slack_id', $dm)->sole();
    expect($channel->only(['slack_team_id', 'direct_type', 'is_private', 'is_public', 'is_member']))->toBe(['slack_team_id' => 'TAWA', 'direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false])
        ->and($text($dm, 1)->text)->toBe("secret words 1 of $a")
        ->and($text($dm, 2)->only(['text', 'data']))->toBe(['text' => null, 'data' => null])
        ->and($text($dm, 3)->text)->toBe("secret words 3 of UBEE{$this->s}")
        ->and(SlackChannel::where('slack_id', "DDM{$this->s}")->sole()->slack_team_id)->toBeNull();

    $awaOnly = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    SlackUser::create(['slack_id' => "UONLYAWA{$this->s}", 'user_id' => $awaOnly->id, 'email' => $awaOnly->email, 'real_name' => 'Only at AW', 'data' => ['team_id' => 'TAWA']]);
    $invites = fn () => $awaOnly->notifications()->count();
    ($this->webhook)(($this->dm)("UONLYAWA{$this->s}", 7), "UVIEW{$this->s}")->assertOk();
    expect($text("DDM{$this->s}", 7)->text)->toBeNull()->and($invites())->toBe(0);
    $awa(($this->dm)("UONLYAWA{$this->s}", 8, ['channel' => "DONLY{$this->s}"]));
    expect($invites())->toBe(1);

    \Illuminate\Support\Facades\Config::set('services.slack.team_id', null);
    expect($main->fresh()->workspace())->toBeNull()
        ->and(\App\Models\Chat\SlackConnection::inKnownWorkspace()->whereKey($main->id)->exists())->toBeFalse();
    \Illuminate\Support\Facades\Config::set('services.slack.team_id', 'TDM');

    \Illuminate\Support\Facades\Queue::fake();
    ($this->webhook)(($this->dm)("UVIEW{$this->s}", 5, ['channel' => $dm]), "UVIEW{$this->s}")->assertOk();
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
    expect($text($dm, 5))->toBeNull();

    $reaction = fn (string $name) => ['type' => 'reaction_added', 'user' => $b, 'reaction' => $name, 'item' => ['type' => 'message', 'channel' => $dm, 'ts' => ($this->ts)(1)], 'event_ts' => ($this->ts)(6)];
    $awa($reaction('eyes'));
    $awa($reaction('wave'), $b);
    expect(\App\Models\Chat\SlackMessageReaction::where('slack_message_id', $text($dm, 1)->id)->pluck('name')->all())->toBe(['eyes']);

    foreach ([$this->stranger, $this->user] as $outsider) {
        expect($channel->isReadableBy($outsider))->toBeFalse();
        actingAs($outsider)->get(route('grp.chat.staff.direct.slack.show', $channel))->assertForbidden();
    }
    expect($channel->isDirectVisibleTo($this->viewer))->toBeTrue()
        ->and(SlackChannel::kept()->whereKey($channel->id)->exists())->toBeFalse()
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::directName($channel, $this->viewer))->not->toContain('VIEW at AW')
        ->and(collect((new \App\Events\SlackDirectMessageChanged($channel, $text($dm, 1), 'new'))->broadcastOn())->map->name->sort()->values()->all())
        ->toBe(collect(['private-grp.slack-direct.'.$this->viewer->id, 'private-grp.slack-direct.'.$this->bee->id])->sort()->values()->all());
    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::privateReadingToken($text($dm, 1)))->toBe("xoxp-test-$a")
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::privateReadingToken($text($dm, 2)))->toBeNull();

    \Illuminate\Support\Facades\Http::fake(['slack.com/api/auth.revoke' => \Illuminate\Support\Facades\Http::response(['ok' => true])]);
    actingAs($this->viewer)->delete(route('grp.chat.staff.slack.connect.private.delete'), ['team_id' => 'TGONE'])->assertRedirect();
    expect($awaConnection->fresh()->hasPrivateConsent())->toBeTrue()->and($main->fresh()->hasPrivateConsent())->toBeTrue();
    actingAs($this->viewer)->delete(route('grp.chat.staff.slack.connect.delete', ['team_id' => 'TAWA']))->assertRedirect();
    expect($text($dm, 1)->only(['text', 'data']))->toBe(['text' => null, 'data' => null])
        ->and($text("DDM{$this->s}", 4)->text)->toBe("secret words 4 of UVIEW{$this->s}")
        ->and($awaConnection->fresh()->hasPrivateConsent())->toBeFalse()
        ->and($main->fresh()->hasPrivateConsent())->toBeTrue();
});

test('Slack DMs hosted by main with an AW Advantage account in them: that account\'s yes in AW Advantage keeps its words live, fills its old gaps with its own token there (Slack refusing one never holds up the walk), reads its files with that token, and switching off there blanks them again; without that yes they stay gaps', function () {
    slackAwaDirectSetup($this);
    $a     = "UVIEW{$this->s}";
    $b     = "UBEEAWA{$this->s}";
    $row   = fn (int $i) => SlackMessage::whereHas('channel', fn ($query) => $query->where('slack_id', "DDM{$this->s}"))->where('ts', ($this->ts)($i))->sole();
    ($this->connectIn)($this->viewer, $a, 'TDM');

    ($this->webhook)(($this->dm)($b, 1), $a)->assertOk();
    expect($row(1)->only(['text', 'data']))->toBe(['text' => null, 'data' => null]);

    $refused = true;
    \Illuminate\Support\Facades\Http::fake(function ($request) use (&$refused, $a, $b) {
        return match (true) {
            str_contains($request->url(), 'auth.revoke')          => \Illuminate\Support\Facades\Http::response(['ok' => true]),
            $refused                                              => \Illuminate\Support\Facades\Http::response(['ok' => false, 'error' => 'channel_not_found']),
            str_contains($request->url(), 'conversations.members') => \Illuminate\Support\Facades\Http::response(['ok' => true, 'members' => [$a, $b]]),
            default                                               => \Illuminate\Support\Facades\Http::response(['ok' => true, 'messages' => [($this->dm)($b, 1), ($this->dm)($a, 9, ['text' => 'A text seen through B'])]]),
        };
    });
    ($this->connectIn)($this->bee, $b, 'TAWA');
    expect(\App\Actions\Chat\Staff\Slack\FillSlackDirectGaps::run($this->bee, \App\Actions\Chat\Staff\Slack\SlackWorkspace::forTeam('TAWA')))->toBe(['channels' => 0, 'filled' => 0, 'complete' => true])
        ->and($row(1)->text)->toBeNull();
    $refused = false;
    $totals  = \App\Actions\Chat\Staff\Slack\FillSlackDirectGaps::run($this->bee, \App\Actions\Chat\Staff\Slack\SlackWorkspace::forTeam('TAWA'));
    expect($totals)->toBe(['channels' => 1, 'filled' => 1, 'complete' => true])
        ->and($row(1)->text)->toBe("secret words 1 of $b")
        ->and(SlackMessage::whereHas('channel', fn ($query) => $query->where('slack_id', "DDM{$this->s}"))->where('ts', ($this->ts)(9))->exists())->toBeFalse();
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), 'conversations.history') && $request->header('Authorization')[0] === "Bearer xoxp-test-$b");

    ($this->webhook)(($this->dm)($b, 2), $a)->assertOk();
    expect($row(2)->text)->toBe("secret words 2 of $b")
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::privateReadingToken($row(2)))->toBe("xoxp-test-$b");

    actingAs($this->bee)->delete(route('grp.chat.staff.slack.connect.delete', ['team_id' => 'TAWA']))->assertRedirect();
    expect($row(1)->only(['text', 'data']))->toBe(['text' => null, 'data' => null])
        ->and($row(2)->only(['text', 'data']))->toBe(['text' => null, 'data' => null]);
    ($this->webhook)(($this->dm)($b, 3), $a)->assertOk();
    expect($row(3)->only(['text', 'data']))->toBe(['text' => null, 'data' => null]);
});

test('Slack DM history per workspace: someone opted in in both walks each with its own token, over its own DMs only, and both walks finish, INI-629', function () {
    slackAwaDirectSetup($this);
    \App\Models\Chat\SlackConnection::whereNull('direct_history_finished_at')->update(['direct_history_finished_at' => now()]);
    $a  = "UVIEWAWA{$this->s}";
    $dm = "DAWA{$this->s}";
    ($this->connectIn)($this->viewer, "UVIEW{$this->s}", 'TDM');
    $awaConnection = ($this->connectIn)($this->viewer, $a, 'TAWA');
    ($this->signed)(($this->dm)($a, 1, ['channel' => $dm]), $a, 'TAWA', 'awa-secret')->assertOk();
    $awa = \App\Actions\Chat\Staff\Slack\SlackWorkspace::forTeam('TAWA');

    slackDirectHistoryFake($this, ["DDM{$this->s}" => [($this->dm)("UVIEW{$this->s}", 2)]]);
    expect(\App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer)['finished'])->toBeTrue()
        ->and(collect($this->slackCalls)->pluck(1)->filter()->unique()->values()->all())->toBe(["DDM{$this->s}"])
        ->and(collect($this->slackCalls)->pluck(2)->unique()->values()->all())->toBe(["Bearer xoxp-test-UVIEW{$this->s}"])
        ->and($awaConnection->refresh()->direct_history_finished_at)->toBeNull();
    \Illuminate\Support\Facades\Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory && $job->getParameters() === [$this->viewer->id, 'TAWA']);

    $this->slackCalls = [];
    \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
    slackDirectHistoryFake($this, [$dm => [($this->dm)($a, 3, ['channel' => $dm]), ($this->dm)("UBEEAWA{$this->s}", 4, ['channel' => $dm])]]);
    expect(\App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::run($this->viewer, null, $awa)['finished'])->toBeTrue()
        ->and(collect($this->slackCalls)->pluck(1)->filter()->unique()->values()->all())->toBe([$dm])
        ->and(collect($this->slackCalls)->pluck(2)->unique()->values()->all())->toBe(["Bearer xoxp-test-$a"])
        ->and($awaConnection->refresh()->direct_history_finished_at)->not->toBeNull()
        ->and(SlackMessage::where('slack_channel_id', SlackChannel::where('slack_id', $dm)->value('id'))->orderBy('ts')->pluck('text')->all())->toBe(["secret words 1 of $a", "secret words 3 of $a", null]);
});

test('Verba channel list names the Slack workspace of each channel from the second workspace, so the sidebar can dot them, HELP-5001', function () {
    \Illuminate\Support\Facades\Config::set('services.slack.team_id', 'TMAIN');
    \Illuminate\Support\Facades\Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    $awa = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CAWADOT{$this->s}", 'name' => "dot-{$this->s}", 'slack_team_id' => 'TAWA', 'is_public' => true, 'is_member' => true]);
    SlackUser::create(['slack_id' => "UVIEWAWA{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer Person', 'data' => ['team_id' => 'TAWA']]);

    $workspaces = collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($this->viewer))->pluck('workspace', 'id');

    expect($workspaces->get($this->channel->id))->toBeNull()
        ->and($workspaces->get($awa->id))->toBe('AW Advantage');
});

test('Public channels of another Slack workspace show only to people with an account there, engineers excepted; main workspace channels show to everyone, INI-595', function () {
    \Illuminate\Support\Facades\Config::set('services.slack.team_id', 'TMAIN');
    \Illuminate\Support\Facades\Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    $bali = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CAWATRANS{$this->s}", 'name' => "trans-{$this->s}", 'slack_team_id' => 'TAWA', 'is_public' => true, 'is_member' => true]);
    $listed = fn () => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($this->viewer))->pluck('id');

    expect($bali->isVisibleTo($this->viewer))->toBeFalse()
        ->and($this->channel->isVisibleTo($this->viewer))->toBeTrue()
        ->and($listed())->not->toContain($bali->id)->toContain($this->channel->id);

    SlackUser::create(['slack_id' => "UVIEWAWA{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer Person', 'data' => ['team_id' => 'TAWA']]);
    expect($bali->isVisibleTo($this->viewer))->toBeTrue()
        ->and($listed())->toContain($bali->id, $this->channel->id);
});

test('V·Desks list flags out of the list the public channels a Verba admin hid or kept for other organisations, lists them all to group-level staff, and still sends them so links, jump and search reach them, INI-595', function () {
    $hidden = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CHID{$this->s}", 'name' => "hid-{$this->s}", 'is_member' => true, 'is_hidden_in_lists' => true]);
    $kept   = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CORG{$this->s}", 'name' => "org-{$this->s}", 'is_member' => true]);
    $kept->organisations()->sync([$this->organisation->id]);
    $all    = fn () => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($this->viewer));
    $listed = fn () => $all()->where('in_list', true)->pluck('id');

    expect($listed())->toContain($this->channel->id, $kept->id)->not->toContain($hidden->id)
        ->and($all()->pluck('id'))->toContain($hidden->id, $kept->id)
        ->and($hidden->isVisibleTo($this->viewer))->toBeTrue();

    $other = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, array_merge(\App\Models\SysAdmin\Organisation::factory()->definition(), ['code' => 'o'.substr($this->s, -4), 'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP]));
    $employee = \App\Models\HumanResources\Employee::factory()->create(['group_id' => $this->group->id, 'organisation_id' => $other->id]);
    $this->viewer->employees()->attach($employee->id, ['group_id' => $this->group->id, 'organisation_id' => $other->id]);
    expect($listed())->not->toContain($kept->id)
        ->and($kept->isVisibleTo($this->viewer))->toBeTrue();

    $kept->organisations()->sync([$this->organisation->id, $other->id]);
    expect($listed())->toContain($kept->id)->not->toContain($hidden->id);

});

test('Verba settings are for Verba admins only, take public channels only and record who changed each channel, INI-595', function () {
    $private = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GSET{$this->s}", 'name' => "secret-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    $admin   = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $admin->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value, $this->group));

    actingAs($this->viewer)->get(route('grp.chat.staff.settings.index'))->assertForbidden();
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.settings.channels.update', $this->channel), ['is_hidden_in_lists' => true])->assertForbidden();

    actingAs($admin)->get(route('grp.chat.staff.settings.index'))->assertSuccessful();
    actingAs($admin)->patchJson(route('grp.chat.staff.settings.channels.update', $this->channel), ['is_hidden_in_lists' => true, 'organisation_ids' => [$this->organisation->id]])
        ->assertSuccessful()->assertJson(['is_hidden_in_lists' => true, 'organisation_ids' => [$this->organisation->id]]);
    actingAs($admin)->patchJson(route('grp.chat.staff.settings.channels.update', $private), ['is_hidden_in_lists' => true])->assertForbidden();
    actingAs($admin)->patchJson(route('grp.chat.staff.settings.channels.update', $this->channel), ['organisation_ids' => [999999]])->assertUnprocessable();

    expect($this->channel->refresh()->is_hidden_in_lists)->toBeTrue()
        ->and($private->refresh()->is_hidden_in_lists)->toBeFalse();

    $audits = \App\Models\Helpers\Audit::where('auditable_type', 'SlackChannel')->where('auditable_id', $this->channel->id)->get();
    expect($audits->pluck('user_id')->unique()->all())->toBe([$admin->id])
        ->and($audits->pluck('new_values')->collapse()->all())->toMatchArray(['is_hidden_in_lists' => true, 'shows_to' => $this->organisation->name]);

    actingAs($admin)->get(route('grp.chat.staff.settings.index'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
        ->where('channels.data', fn ($rows) => collect($rows)->firstWhere('id', $this->channel->id)['last_change']['by'] === ($admin->contact_name ?? null)));
});

test('Live updates of another workspace channel go on its own broadcast channel, offered only to people with an account there, INI-595', function () {
    \Illuminate\Support\Facades\Config::set('services.slack.team_id', 'TMAIN');
    \Illuminate\Support\Facades\Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    $bali = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CAWALIVE{$this->s}", 'name' => "live-bali-{$this->s}", 'slack_team_id' => 'TAWA', 'is_public' => true, 'is_member' => true]);
    $teamLive = fn () => value(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->listProps($this->group, $this->viewer)['slack_live_team_channels']);

    expect(\App\Events\SlackChannelMessageChanged::channelName($bali))->toBe("grp.slack.{$this->group->id}.team.TAWA")
        ->and(\App\Events\SlackChannelMessageChanged::channelName($this->channel))->toBe("grp.slack.{$this->group->id}")
        ->and($teamLive())->toBe([]);

    SlackUser::create(['slack_id' => "UVIEWAWA{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer Person', 'data' => ['team_id' => 'TAWA']]);
    expect($teamLive())->toBe(["grp.slack.{$this->group->id}.team.TAWA"]);
});

test('right bar V·Desks, as Slack lists them: the desks the viewer is in or starred, with unread and mention counts and no words; desks they are not in, archived ones and private desks of others stay out, INI-635', function () {
    slackDirectSetup($this);
    ($this->connectPrivately)($this->viewer, "UVIEW{$this->s}");
    ($this->post)(1);
    \Illuminate\Support\Facades\DB::table('slack_channel_reads')->insert(['user_id' => $this->viewer->id, 'slack_channel_id' => $this->channel->id, 'last_read_ts' => ($this->ts)(0), 'created_at' => now(), 'updated_at' => now()]);
    ($this->post)(2, ['text' => "hi <@UVIEW{$this->s}>"]);
    $this->channel->members()->create(['slack_user_id' => "UVIEW{$this->s}"]);
    $notJoined = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CNOTJ{$this->s}", 'name' => "notjoined-{$this->s}", 'is_member' => true]);
    $archived = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CARCH{$this->s}", 'name' => "old-{$this->s}", 'is_member' => true, 'is_archived' => true]);
    $mine     = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GMINE{$this->s}", 'name' => "mine-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    $mine->members()->create(['slack_user_id' => "UVIEW{$this->s}"]);
    $theirs = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GTHEIRS{$this->s}", 'name' => "theirs-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    $theirs->members()->create(['slack_user_id' => "UBEE{$this->s}"]);
    $this->viewer->update(['settings' => [...($this->viewer->settings ?? []), 'desk_starred' => ['slack-'.$mine->id]]]);

    $response = actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.desk-unread'))->assertOk();
    $desks    = collect($response->json('desks'))->keyBy('id');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->getContent())->not->toContain('Message 1')->not->toContain('hi <@')
        ->and($desks->get($this->channel->id))->toBe(['id' => $this->channel->id, 'name' => "live-{$this->s}", 'is_private' => false, 'is_starred' => false, 'is_muted' => false, 'unread' => 2, 'mentions' => 1])
        ->and($desks->get($mine->id))->toBe(['id' => $mine->id, 'name' => "mine-{$this->s}", 'is_private' => true, 'is_starred' => true, 'is_muted' => false, 'unread' => 0, 'mentions' => 0])
        ->and($desks->has($notJoined->id))->toBeFalse()
        ->and($desks->has($archived->id))->toBeFalse()
        ->and($desks->has($theirs->id))->toBeFalse()
        ->and($desks->has($this->hidden->id))->toBeFalse()
        ->and($response->json('live_channel'))->toBe('grp.slack.'.$this->group->id);

    expect(actingAs($this->stranger)->getJson(route('grp.chat.staff.slack.desk-unread'))->assertOk()->json('desks'))->toBe([]);
});

test('a V·Desk muted from the right bar shows as muted with its mention dropped, and unmuting brings the mention back', function () {
    slackDirectSetup($this);
    ($this->connectPrivately)($this->viewer, "UVIEW{$this->s}");
    \Illuminate\Support\Facades\DB::table('slack_channel_reads')->insert(['user_id' => $this->viewer->id, 'slack_channel_id' => $this->channel->id, 'last_read_ts' => ($this->ts)(0), 'created_at' => now(), 'updated_at' => now()]);
    ($this->post)(1, ['text' => "hi <@UVIEW{$this->s}>"]);
    $this->channel->members()->create(['slack_user_id' => "UVIEW{$this->s}"]);
    $deskOf = fn () => collect(actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.desk-unread'))->assertOk()->json('desks'))->keyBy('id')->get($this->channel->id);

    expect($deskOf())->toMatchArray(['is_muted' => false, 'mentions' => 1]);

    actingAs($this->viewer)->patchJson(route('grp.models.profile.update'), ['desk_muted' => [$this->channel->id]]);
    $response = actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.desk-unread'))->assertOk();
    expect($response->json('muted_desks'))->toBe([$this->channel->id])
        ->and($deskOf())->toMatchArray(['is_muted' => true, 'mentions' => 0])
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->listProps($this->group, $this->viewer->fresh())['desk_muted'])->toBe([$this->channel->id]);

    actingAs($this->viewer)->patchJson(route('grp.models.profile.update'), ['desk_muted' => []]);
    expect($deskOf())->toMatchArray(['is_muted' => false, 'mentions' => 1]);
});

test('DM names for the whole list come in two queries and match naming each DM on its own', function () {
    SlackUser::create(['slack_id' => "UBOB{$this->s}", 'display_name' => 'Bob', 'real_name' => 'Bob Real']);
    SlackUser::create(['slack_id' => "UCAT{$this->s}", 'real_name' => 'Cat Real']);
    $dm = fn (string $suffix, array $members) => tap(SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "D{$suffix}{$this->s}", 'direct_type' => count($members) > 2 ? 'mpim' : 'im', 'is_private' => true, 'is_public' => false]), function (SlackChannel $channel) use ($members) {
        foreach ($members as $member) {
            \App\Models\Chat\SlackChannelMember::create(['slack_channel_id' => $channel->id, 'slack_user_id' => $member]);
        }
    });
    $channels = [
        $dm('PAIR', ["UVIEW{$this->s}", "UBOB{$this->s}"]),
        $dm('SELF', ["UVIEW{$this->s}"]),
        $dm('GROUP', ["UVIEW{$this->s}", "UCAT{$this->s}", "UBOB{$this->s}", "UGONE{$this->s}"]),
        $dm('EMPTY', []),
        $dm('BOT', ["UVIEW{$this->s}", 'USLACK']),
        $dm('LEFT', ["UVIEW{$this->s}", "UNEVERSEEN{$this->s}"]),
    ];
    $oneByOne = fn (SlackChannel $channel) => (function () use ($channel) {
        $mine   = SlackChannel::linkedSlackIds($this->viewer);
        $people = SlackUser::whereIn('slack_id', $channel->members()->select('slack_user_id'))->get(['slack_id', 'display_name', 'real_name', 'name']);
        $others = $people->whereNotIn('slack_id', $mine);

        return ($others->isEmpty() ? $people : $others)->map(fn (SlackUser $person) => $person->display_name ?: $person->real_name ?: $person->name ?: $person->slack_id)->sort()->implode(', ');
    })();
    $ids = array_map(fn (SlackChannel $channel) => $channel->id, $channels);

    \Illuminate\Support\Facades\DB::enableQueryLog();
    $names   = \App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::directNames($ids, $this->viewer);
    $queries = count(\Illuminate\Support\Facades\DB::getQueryLog());
    \Illuminate\Support\Facades\DB::disableQueryLog();

    expect(array_intersect_key($names, array_flip([$channels[0]->id, $channels[2]->id])))->toBe([$channels[0]->id => $oneByOne($channels[0]), $channels[2]->id => $oneByOne($channels[2])])
        ->and($names[$channels[0]->id])->toBe('Bob')
        ->and($names[$channels[1]->id])->toBe('Viewer Person (you)')
        ->and($names[$channels[4]->id])->toBe('Slackbot')
        ->and(SlackChannel::keptDirect()->whereKey($channels[4]->id)->exists())->toBeFalse()
        ->and(SlackChannel::keptDirect()->whereKey($channels[1]->id)->exists())->toBeTrue()
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::notesToSelfIds($ids, $this->viewer))->toBe([$channels[1]->id])
        ->and($names[$channels[5]->id])->toBe('Someone on Slack')
        ->and($names[$channels[2]->id])->toBe('Bob, Cat Real')
        ->and($names[$channels[3]->id])->toBe('')
        ->and($queries)->toBeLessThanOrEqual(6)
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::directName($channels[2], $this->viewer))->toBe('Bob, Cat Real');
});

test('an old Slackbot DM without its member row is named Slackbot and leaves the list, as does an empty chat with oneself beside used notes; notes in use stay', function () {
    $alone = fn (string $suffix) => tap(SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "D{$suffix}{$this->s}", 'direct_type' => 'im', 'is_private' => true, 'is_public' => false]), fn (SlackChannel $channel) => \App\Models\Chat\SlackChannelMember::create(['slack_channel_id' => $channel->id, 'slack_user_id' => "UVIEW{$this->s}"]));
    $write = fn (SlackChannel $channel, string $author) => \App\Models\Chat\SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => '1563430143.000100', 'slack_user_id' => $author, 'sent_at' => now()->subYears(7)]);
    $slackbot = $alone('OLDBOT');
    $empty    = $alone('NOTHING');
    $notes    = $alone('NOTES');
    $rows     = fn () => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($this->viewer, direct: true))->keyBy('id');
    $write($slackbot, 'USLACK');

    expect($rows()[$slackbot->id])->toMatchArray(['name' => 'Slackbot', 'is_notes' => false, 'is_closed' => true])
        ->and($rows()[$empty->id])->toMatchArray(['is_notes' => true, 'is_closed' => false]);

    $write($notes, "UVIEW{$this->s}");

    expect($rows()[$notes->id])->toMatchArray(['is_notes' => true, 'is_closed' => false])
        ->and($rows()[$empty->id])->toMatchArray(['is_notes' => false, 'is_closed' => true])
        ->and($rows()[$slackbot->id]['is_closed'])->toBeTrue();
});

test('A Slack DM names the workspace of its gaps and says whose they are; a member asks a colleague to bring theirs once a day through Aiku, nobody else may ask, and a colleague who said yes drops out', function () {
    slackDirectSetup($this);
    \Illuminate\Support\Facades\Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    $viewerAwa = "UVIEWAWA{$this->s}";
    $beeAwa    = "UBEEAWA{$this->s}";
    SlackUser::create(['slack_id' => $viewerAwa, 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer Person', 'data' => ['team_id' => 'TAWA']]);
    SlackUser::create(['slack_id' => $beeAwa, 'user_id' => $this->bee->id, 'email' => $this->bee->email, 'real_name' => 'Bee Person', 'data' => ['team_id' => 'TAWA']]);

    $channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DAWA{$this->s}", 'slack_team_id' => 'TAWA', 'direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false]);
    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->addMembers($channel, [$viewerAwa, $beeAwa]);
    foreach ([1 => [$viewerAwa, $this->viewer], 2 => [$beeAwa, $this->bee]] as $i => [$slackId, $author]) {
        $channel->messages()->create([
            'ts'            => ($this->ts)($i),
            'sent_at'       => \Illuminate\Support\Carbon::createFromTimestamp((int) ($this->ts)($i)),
            'slack_user_id' => $slackId,
            'user_id'       => $author->id,
        ]);
    }

    $messages = slackDirectStreamMessages($channel);
    $rows     = \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::make()->rows($channel, $messages, $this->viewer);
    expect(collect($rows)->pluck('workspace')->unique()->all())->toBe(['AW Advantage'])
        ->and(collect($rows)->every(fn (array $row) => $row['is_gap']))->toBeTrue();

    $gaps = \App\Actions\Chat\Staff\Slack\GetSlackDirectGaps::make()->handle($channel, $this->viewer);
    expect($gaps['workspace'])->toBe('AW Advantage')
        ->and($gaps['mine'])->toBeTrue()
        ->and($gaps['bring_url'])->toBe(route('grp.profile.edit', ['section' => 'slack']))
        ->and($gaps['others'])->toBe([['user_id' => $this->bee->id, 'name' => $this->bee->chatName(), 'asked' => false]])
        ->and(\App\Actions\Chat\Staff\Slack\GetSlackDirectGaps::make()->handle($this->channel, $this->viewer))->toBeNull();

    $asks = fn () => \App\Models\Chat\StaffMessage::where('body', 'like', '%would like to read your messages from AW Advantage%')
        ->whereHas('conversation.participants', fn ($query) => $query->where('users.id', $this->bee->id))->count();
    $ask  = fn (User $user, int $userId) => actingAs($user)->postJson(route('grp.chat.staff.slack.bring_ask.store', ['slackChannel' => $channel->id]), ['user_id' => $userId]);
    $before = $asks();
    $this->viewer->update(['language_id' => \App\Models\Helpers\Language::where('code', 'sk')->value('id')]);
    $this->bee->update(['language_id' => \App\Models\Helpers\Language::where('code', 'en')->value('id')]);

    $ask($this->stranger, $this->bee->id)->assertForbidden();
    $ask($this->viewer, $this->stranger->id)->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $ask($this->viewer, $this->bee->id)->assertOk()->assertExactJson(['asked' => true]);
    $ask($this->viewer, $this->bee->id)->assertOk()->assertExactJson(['asked' => true]);
    expect($asks())->toBe($before + 1)
        ->and(\App\Models\Chat\StaffMessage::where('body', 'like', '%si chce vo Verbe%')->count())->toBe(0)
        ->and(\App\Actions\Chat\Staff\Slack\GetSlackDirectGaps::make()->handle($channel, $this->viewer)['others'][0]['asked'])->toBeTrue();

    $connection = \App\Models\Chat\SlackConnection::create([
        'user_id'       => $this->bee->id,
        'slack_user_id' => $beeAwa,
        'team_id'       => 'TAWA',
        'token'         => 'xoxp-test-'.$beeAwa,
        'scopes'        => implode(',', [...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::USER_SCOPES, ...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_SCOPES]),
        'connected_at'  => now(),
    ]);
    $connection->grantPrivateConsent(\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_CONSENT_VERSION, \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_TERMS_VERSION);

    $gaps = \App\Actions\Chat\Staff\Slack\GetSlackDirectGaps::make()->handle($channel, $this->viewer);
    expect($gaps['others'])->toBe([])
        ->and($gaps['mine'])->toBeTrue()
        ->and(\App\Actions\Chat\Staff\Slack\GetSlackDirectGaps::make()->handle($channel, $this->bee))->toMatchArray(['mine' => false, 'others' => [['user_id' => $this->viewer->id, 'name' => $this->viewer->chatName(), 'asked' => false]]]);
});

function slackDirectStreamMessages(SlackChannel $channel): \Illuminate\Support\Collection
{
    return \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::streamQuery($channel)
        ->with(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::relations())
        ->orderBy('ts')
        ->get(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::COLUMNS);
}

function slackPrivateMentionSetup(object $test): void
{
    slackDirectSetup($test);
    $s = $test->s;
    $test->privateChannel = SlackChannel::create(['group_id' => $test->group->id, 'slack_id' => "GPM$s", 'name' => "masters-$s", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    foreach (["UVIEW$s", "UANN$s"] as $slackId) {
        $test->privateChannel->members()->create(['slack_user_id' => $slackId]);
    }
    $test->gita = User::factory()->create(['group_id' => $test->group->id, 'language_id' => $test->user->language_id]);
    SlackUser::create(['slack_id' => "UGITA$s", 'user_id' => $test->gita->id, 'email' => $test->gita->email, 'real_name' => 'Gita Main', 'data' => ['team_id' => 'TDM']]);
    SlackUser::create(['slack_id' => "UGITAAWA$s", 'user_id' => $test->gita->id, 'email' => $test->gita->email, 'real_name' => 'Gita AWA', 'data' => ['team_id' => 'TAWA']]);
    $test->privateChannel->members()->create(['slack_user_id' => "UGITAAWA$s"]);
    SlackUser::whereIn('slack_id', ["UBEE$s", "UANN$s", "UVIEW$s"])->update(['data' => ['team_id' => 'TDM']]);
    $test->privatePost = fn (int $i, string $text, array $extra = []) => \App\Actions\Chat\Staff\Slack\StoreSlackPrivateMessage::run(array_merge(
        ['type' => 'message', 'channel' => "GPM$s", 'channel_type' => 'group', 'user' => "UANN$s", 'text' => $text, 'ts' => ($test->ts)($i)],
        $extra
    ));
}

test('Private channel mentions: the webhook queues the message id and Slack ids only; the job pushes members a wordless alert, a member through another workspace account included, never a non-member, the author, someone removed before it runs or anyone twice; no mail, no bell, INI-723', function () {
    slackPrivateMentionSetup($this);
    $s = $this->s;
    \Illuminate\Support\Facades\Queue::fake();
    \Illuminate\Support\Facades\Mail::fake();
    \Illuminate\Support\Facades\Notification::fake();

    $message = ($this->privatePost)(1, "the secret budget <@UVIEW$s> <@UBEE$s> <@UGITAAWA$s> <@UANN$s>");
    ($this->privatePost)(1, "the secret budget <@UVIEW$s> <@UBEE$s> <@UGITAAWA$s> <@UANN$s>");

    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::assertPushed(1);
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::assertPushedWith([$message->id, ["UVIEW$s", "UBEE$s", "UGITAAWA$s"]]);
    $payloads = collect(\Illuminate\Support\Facades\Queue::pushedJobs())->flatten()->map(fn ($job) => serialize($job))->join('');
    expect($payloads)->not->toContain('secret')->not->toContain('budget')->not->toContain("masters-$s");

    $pushed = [];
    \App\Actions\SysAdmin\User\SendUserPushNotification::shouldRun()->andReturnUsing(function (User $user, array $payload) use (&$pushed) {
        $pushed[] = [$user->id, $payload];

        return 1;
    });
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::make()->handle($message->id, ["UVIEW$s", "UBEE$s", "UGITAAWA$s", "UANN$s"]);
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::make()->handle($message->id, ["UVIEW$s", "UGITAAWA$s"]);

    expect(collect($pushed)->pluck(0)->sort()->values()->all())->toBe(collect([$this->viewer->id, $this->gita->id])->sort()->values()->all());
    foreach ($pushed as [, $payload]) {
        expect($payload['title'])->toBe('You were mentioned in a private channel')
            ->and($payload['body'])->toBe('Open Verba to read it')
            ->and($payload['url'])->toBe(\App\Actions\Chat\Staff\Json\SearchSlackMessages::messageUrl($message))
            ->and(json_encode($payload))->not->toContain('secret')->not->toContain("masters-$s");
    }
    \Illuminate\Support\Facades\Mail::assertNothingOutgoing();
    \Illuminate\Support\Facades\Notification::assertNothingSent();

    $later = ($this->privatePost)(2, "more <@UVIEW$s>");
    $this->privateChannel->members()->where('slack_user_id', "UVIEW$s")->delete();
    $pushed = [];
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::make()->handle($later->id, ["UVIEW$s"]);
    expect($pushed)->toBe([]);

    app()->instance('group', $this->group);
    setPermissionsTeamId($this->group->id);
    $admin = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $admin->assignRole('group-admin');
    SlackUser::create(['slack_id' => "UADM$s", 'user_id' => $admin->id, 'email' => $admin->email, 'real_name' => 'Admin', 'data' => ['team_id' => 'TDM']]);
    $own = ($this->privatePost)(5, "note to self <@UGITAAWA$s> <@UADM$s>", ['user' => "UGITAAWA$s"]);
    $pushed = [];
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::make()->handle($own->id, ["UGITAAWA$s", "UADM$s"]);
    expect($pushed)->toBe([]);
    $this->gita->update(['settings' => ['chat_push' => ['mention' => false]]]);
    $muted = ($this->privatePost)(6, "ping <@UGITAAWA$s>");
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::make()->handle($muted->id, ["UGITAAWA$s"]);
    expect($pushed)->toBe([]);

    $edited = ($this->privatePost)(3, 'nobody yet');
    \Illuminate\Support\Facades\Queue::fake();
    ($this->privatePost)(3, '', ['subtype' => 'message_changed', 'message' => ['type' => 'message', 'user' => "UANN$s", 'text' => "now <@UGITAAWA$s>", 'ts' => ($this->ts)(3)]]);
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::assertPushedWith([$edited->id, ["UGITAAWA$s"]]);
    \Illuminate\Support\Facades\Queue::fake();
    ($this->privatePost)(4, '', ['subtype' => 'message_changed', 'message' => ['type' => 'message', 'user' => "UANN$s", 'text' => "never held <@UGITAAWA$s>", 'ts' => ($this->ts)(4)]]);
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::assertNotPushed();
});

test('A mention in a Slack V·Desk reaches the phone, public and private: who, never the words, under the Verba mention choice and once (verba-platforms.md L10)', function () {
    slackPrivateMentionSetup($this);
    $s = $this->s;
    \Illuminate\Support\Facades\Notification::fake();
    \App\Actions\SysAdmin\User\SendUserPushNotification::shouldRun()->andReturn(1);
    $this->viewer->fcmTokens()->create(['fcm_token' => 'mention-'.uniqid(), 'personal_access_token_id' => $this->viewer->createToken('phone')->accessToken->id]);
    $told = fn () => \Illuminate\Support\Facades\Notification::sent($this->viewer, \App\Notifications\VerbaPushNotification::class)->map(fn ($push) => $push->toFcm($this->viewer)['data']);

    $private = ($this->privatePost)(1, "the secret budget <@UVIEW$s>");
    \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::make()->handle($private->id, ["UVIEW$s"]);
    expect($told()->last())->toMatchArray(['type' => 'verba', 'kind' => 'mention', 'slack_channel' => (string) $this->privateChannel->id])
        ->and(json_encode($told()->all()))->not->toContain('secret')->not->toContain("masters-$s");

    $this->channel->members()->firstOrCreate(['slack_user_id' => "UVIEW$s"]);
    $public = ($this->post)(2, ['text' => "the open plan <@UVIEW$s>"]);
    $push   = fn (SlackMessage $message) => \App\Actions\Chat\Staff\Slack\PushSlackPublicMentions::make()->handle($message->id, ["UVIEW$s"]);
    $push($public);
    $count = $told()->count();
    expect($told()->last())->toMatchArray(['kind' => 'mention', 'slack_channel' => (string) $this->channel->id])
        ->and(json_encode($told()->all()))->not->toContain('open plan');
    $push($public);
    expect($told()->count())->toBe($count);

    $this->viewer->update(['settings' => ['chat_push' => ['mention' => false]]]);
    $push(($this->post)(3, ['text' => "again <@UVIEW$s>"]));
    expect($told()->count())->toBe($count);
});

test('The first message of a new Slack chat is unread and told, older ones brought over later are not (verba-platforms.md L1)', function () {
    slackPrivateMentionSetup($this);
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastSlackNotice::class]);
    \App\Actions\SysAdmin\User\SendUserPushNotification::shouldRun()->andReturn(1);
    $readOf = fn () => DB::table('slack_channel_reads')->where('user_id', $this->viewer->id)->where('slack_channel_id', $this->privateChannel->id)->value('last_read_ts');
    $row    = fn () => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($this->viewer->refresh(), private: true))->firstWhere('id', $this->privateChannel->id);
    expect($readOf())->toBeNull();
    $fresh   = fn (int $i) => ['ts' => sprintf('%d.%06d', now()->timestamp, $i)];

    DB::table('slack_channel_reads')->where('user_id', $this->viewer->id)->delete();
    ($this->privatePost)(9, 'before the viewer ever opened Verba', $fresh(0));
    expect($readOf())->toBeNull();
    \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::make()->handle($this->viewer, $this->channel);

    $old = SlackMessage::create(['slack_channel_id' => $this->privateChannel->id, 'ts' => '1700000000.000100', 'text' => 'long ago', 'sent_at' => now()->subYear()]);
    \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::startBefore($old);
    expect($readOf())->toBeNull();

    $message = ($this->privatePost)(1, "welcome <@UVIEW{$this->s}>", $fresh(1));
    SlackMessage::create(['slack_channel_id' => $this->privateChannel->id, 'ts' => '1700000000.000200', 'text' => 'history brought over afterwards', 'sent_at' => now()->subYear()]);
    expect(strcmp($readOf(), $message->ts))->toBeLessThan(0)
        ->and($row())->toMatchArray(['unread_count' => 1, 'unread_mentions' => 1]);
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BroadcastSlackNotice::class, fn ($event) => $event->userId === $this->viewer->id && $event->ts === (string) $message->ts);

    \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::make()->handle($this->viewer, $this->privateChannel);
    ($this->privatePost)(2, 'second', $fresh(2));
    expect($row()['unread_count'])->toBe(1);
});

test('A mention of you counts in every public V·Desk, @channel only in those you are in or starred, neither in archived ones, and @channel forgets the kept number (verba-platforms.md L17, L28)', function () {
    slackPrivateMentionSetup($this);
    $viewer = $this->viewer;
    $open   = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => 'COPEN'.$this->s, 'name' => 'open-'.$this->s, 'is_member' => true]);
    DB::table('slack_channel_reads')->updateOrInsert(['user_id' => $viewer->id, 'slack_channel_id' => $open->id], ['last_read_ts' => '1000000000.000000', 'created_at' => now(), 'updated_at' => now()]);
    $number = fn () => \App\Actions\Chat\Staff\StaffUnreadNumber::of($viewer->refresh());
    $fresh  = function () use ($viewer, $number) {
        \App\Actions\Chat\Staff\StaffUnreadNumber::forgetSlack($viewer->id);

        return $number();
    };
    $row    = fn () => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($viewer->refresh()))->firstWhere('id', $open->id);
    $before = $fresh();
    SlackMessage::create(['slack_channel_id' => $open->id, 'ts' => ($this->ts)(1), 'text' => "see <@UVIEW{$this->s}>", 'sent_at' => now()]);
    expect($fresh())->toBe($before + 1)->and($row())->toMatchArray(['unread_count' => 1, 'unread_mentions' => 1, 'counts_mentions' => false]);

    $settings = $viewer->settings;
    $viewer->update(['settings' => [...(array) $settings, 'desk_starred' => ['slack-'.$open->id]]]);
    expect($fresh())->toBe($before + 1)->and($row())->toMatchArray(['unread_mentions' => 1, 'counts_mentions' => true]);

    $everyone = SlackMessage::create(['slack_channel_id' => $open->id, 'ts' => ($this->ts)(2), 'text' => 'all <!channel>', 'sent_at' => now()]);
    \App\Actions\Chat\Staff\StaffUnreadNumber::forgetSlackFor($everyone);
    expect($number())->toBe($before + 2);

    $viewer->update(['settings' => $settings]);
    expect($fresh())->toBe($before + 1)->and($row())->toMatchArray(['unread_mentions' => 1, 'counts_mentions' => false]);
    $viewer->update(['settings' => [...(array) $settings, 'desk_starred' => ['slack-'.$open->id]]]);

    $open->update(['is_archived' => true]);
    expect($fresh())->toBe($before)->and($row())->toMatchArray(['unread_mentions' => 0]);
});

test('A mention tells your open apps, but not when you already read it, and names no words (verba-platforms.md L10)', function () {
    slackPrivateMentionSetup($this);
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastSlackNotice::class]);
    \App\Actions\SysAdmin\User\SendUserPushNotification::shouldRun()->andReturn(1);
    $tell  = fn (SlackMessage $message) => \App\Actions\Chat\Staff\Slack\NotifySlackPrivateMentions::make()->handle($message->id, ["UVIEW{$this->s}"]);
    $first = ($this->privatePost)(1, "the secret budget <@UVIEW{$this->s}>");
    $tell($first);
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BroadcastSlackNotice::class, fn ($event) => $event->userId === $this->viewer->id
        && $event->broadcastWith()['channel_id'] === $this->privateChannel->id && $event->broadcastWith()['is_private'] && !str_contains(json_encode($event->broadcastWith()), 'secret'));

    DB::table('slack_channel_reads')->updateOrInsert(['user_id' => $this->viewer->id, 'slack_channel_id' => $this->privateChannel->id], ['last_read_ts' => ($this->ts)(2), 'created_at' => now(), 'updated_at' => now()]);
    $tell(($this->privatePost)(2, "more <@UVIEW{$this->s}>"));
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastSlackNotice::class, 1);

    $tell(($this->privatePost)(3, "in a thread <@UVIEW{$this->s}>", ['thread_ts' => ($this->ts)(1)]));
    DB::table('slack_channel_reads')->where('user_id', $this->viewer->id)->where('slack_channel_id', $this->privateChannel->id)->update(['last_read_ts' => ($this->ts)(5)]);
    $reply = ($this->privatePost)(4, "again in a thread <@UVIEW{$this->s}>", ['thread_ts' => ($this->ts)(1)]);
    $tell($reply);
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BroadcastSlackNotice::class, fn ($event) => $event->ts === (string) $reply->ts && $event->broadcastWith()['in_thread'] && $event->broadcastWith()['thread_ts'] === ($this->ts)(1));
});

test('The unread number: a muted V·Desk connected to Slack adds nothing anywhere, other Slack direct chats count, and a read shows at once (verba-platforms.md L15, L17)', function () {
    slackPrivateMentionSetup($this);
    $s      = $this->s;
    $viewer = $this->viewer;
    DB::table('slack_channel_reads')->updateOrInsert(['user_id' => $viewer->id, 'slack_channel_id' => $this->privateChannel->id], ['last_read_ts' => '1000000000.000000', 'created_at' => now(), 'updated_at' => now()]);
    ($this->privatePost)(1, "look <@UVIEW$s>");
    $number = fn () => \App\Actions\Chat\Staff\StaffUnreadNumber::of($viewer->refresh());
    $row    = fn () => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($viewer, private: true))->firstWhere('id', $this->privateChannel->id);
    \App\Actions\Chat\Staff\StaffUnreadNumber::forgetSlack($viewer->id);
    $before = $number();
    expect($before)->toBeGreaterThan(0)->and($row())->toMatchArray(['unread_mentions' => 1, 'is_muted' => false]);

    $desk = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "Masters $s", 'slack_channel_id' => $this->privateChannel->id]);
    $desk->participants()->attach($viewer->id);
    \App\Actions\Chat\Staff\Team\ToggleStaffConversationMute::run($desk, $viewer, true);
    expect($number())->toBe($before - 1)
        ->and($row())->toMatchArray(['unread_count' => 1, 'unread_mentions' => 0, 'is_muted' => true]);

    \App\Actions\Chat\Staff\Team\ToggleStaffConversationMute::run($desk, $viewer, false);
    expect($number())->toBe($before);
    \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::make()->handle($viewer, $this->privateChannel);
    expect($number())->toBe($before - 1);

    $answer = actingAs($viewer)->getJson(route('grp.chat.staff.slack.direct-unread'))->assertOk();
    expect($answer->json('others'))->toBeArray()
        ->and(collect($answer->json('others'))->pluck('channel_id')->intersect(collect($answer->json('people'))->pluck('channel_id')))->toBeEmpty();
});

test('Private channel mentions in Activity: a member sees the row, a mentioned non-member never does, and someone removed from the channel loses it at once; opening the link is refused to a non-member, INI-723', function () {
    slackPrivateMentionSetup($this);
    $s = $this->s;
    $message = ($this->privatePost)(1, "please check <@UVIEW$s> and <@UBEE$s>");
    $mentions = fn (User $user) => collect(actingAs($user)->getJson(route('grp.chat.staff.activity.items', ['kind' => 'mentions']))->assertOk()->json('items'))
        ->filter(fn (array $item) => $item['where'] === "#masters-$s");

    expect($mentions($this->viewer))->toHaveCount(1)
        ->and($mentions($this->viewer)->first()['url'])->toBe(\App\Actions\Chat\Staff\Json\SearchSlackMessages::messageUrl($message))
        ->and($mentions($this->bee))->toHaveCount(0);

    expect(actingAs($this->viewer)->get(\App\Actions\Chat\Staff\Json\SearchSlackMessages::messageUrl($message))->status())->toBeIn([200, 302]);
    actingAs($this->bee)->get(\App\Actions\Chat\Staff\Json\SearchSlackMessages::messageUrl($message))->assertForbidden();

    $this->privateChannel->members()->where('slack_user_id', "UVIEW$s")->delete();
    expect($mentions($this->viewer))->toHaveCount(0);
    actingAs($this->viewer)->get(\App\Actions\Chat\Staff\Json\SearchSlackMessages::messageUrl($message))->assertForbidden();
});

test('Mentions of people outside a private channel: the message marks them outside, the private box lists them after the members marked outside; public channels mark nobody, as they alert anyone who sees them, INI-723', function () {
    slackPrivateMentionSetup($this);
    $s = $this->s;
    $message = ($this->privatePost)(1, "hello <@UVIEW$s> and <@UBEE$s>");
    $users   = collect(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle(collect([$message]))[$message->id][0]['children'])->where('type', 'user')->keyBy('id');
    expect($users["UVIEW$s"])->not->toHaveKey('outside')
        ->and($users["UBEE$s"]['outside'])->toBeTrue();

    $unknownMembers = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CNOM$s", 'name' => "no-members-$s", 'is_member' => true]);
    $loose = SlackMessage::create(['slack_channel_id' => $unknownMembers->id, 'ts' => ($this->ts)(5), 'slack_user_id' => "UANN$s", 'text' => "hi <@UBEE$s>", 'sent_at' => now()]);
    expect(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle(collect([$loose]))[$loose->id][0]['children'][1])->not->toHaveKey('outside');

    ($this->connectPrivately)($this->viewer, "UVIEW$s");
    $people = collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->privateWriteState($this->viewer->refresh(), $this->privateChannel)['people'])->keyBy('id');
    expect($people["UANN$s"])->not->toHaveKey('outside')
        ->and($people["UBEE$s"]['outside'])->toBeTrue()
        ->and($people->keys()->search("UANN$s"))->toBeLessThan($people->keys()->search("UBEE$s"));

    $this->channel->members()->create(['slack_user_id' => "UVIEW$s"]);
    $public = collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->writeState($this->viewer, $this->channel)['people'])->keyBy('id');
    expect($public["UBEE$s"])->not->toHaveKey('outside');
    $publicMessage = ($this->post)(6, ['text' => "hi <@UBEE$s>"]);
    expect(collect(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle(collect([$publicMessage]))[$publicMessage->id][0]['children'])->firstWhere('type', 'user'))->not->toHaveKey('outside');

    $this->bee->update(['nickname' => "beebee$s"]);
    $coworkers = collect(actingAs($this->viewer)->getJson(route('grp.chat.staff.coworkers.index', ['people' => 1, 'q' => "beebee$s"]))->assertOk()->json('data'));
    expect($coworkers->firstWhere('id', $this->bee->id)['handle'])->toBe("beebee$s");

    $foreign = SlackUser::create(['slack_id' => "UFOREIGN$s", 'real_name' => 'Other Workspace', 'data' => ['team_id' => 'TOTHER']]);
    expect(collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->privateWriteState($this->viewer, $this->privateChannel)['people'])->pluck('id'))->not->toContain($foreign->slack_id);
});

test('a new Slack DM message between two people who read their Slack DMs in Verba makes or moves their Verba DM to the top for both, by the Slack message time; edits, thread replies and a DM with someone not in aiku leave the chats alone, INI-730', function () {
    slackDirectSetup($this);
    $a = "UVIEW{$this->s}";
    $b = "UBEE{$this->s}";
    ($this->connectPrivately)($this->viewer, $a);
    $direct = fn () => \App\Models\Chat\StaffConversation::where('dm_key', \App\Models\Chat\StaffConversation::dmKey([$this->viewer->id, $this->bee->id]))->first();
    $listed = fn (User $user) => \App\Actions\Chat\Staff\Json\GetStaffConversations::make()->handle($user)->pluck('id')->all();

    ($this->webhook)(($this->dm)($b, 1), $a)->assertOk();
    $conversation = $direct();
    expect($conversation)->not->toBeNull()
        ->and($conversation->type)->toBe('dm')
        ->and($conversation->last_message_at->timestamp)->toBe((int) ($this->ts)(1))
        ->and($conversation->messages()->count())->toBe(0)
        ->and($listed($this->viewer))->toContain($conversation->id)
        ->and($listed($this->bee))->toContain($conversation->id);

    ($this->webhook)(($this->dm)($a, 3), $a)->assertOk();
    ($this->webhook)(['type' => 'message', 'subtype' => 'message_changed', 'channel' => "DDM{$this->s}", 'channel_type' => 'im', 'message' => ($this->dm)($a, 3, ['text' => 'edited', 'edited' => ['ts' => ($this->ts)(5)]])], $a)->assertOk();
    ($this->webhook)(($this->dm)($b, 4, ['thread_ts' => ($this->ts)(1)]), $a)->assertOk();
    expect($direct()->last_message_at->timestamp)->toBe((int) ($this->ts)(3))
        ->and(\App\Models\Chat\StaffConversation::where('type', 'dm')->whereHas('participants', fn ($query) => $query->whereKey($this->viewer->id))->count())->toBe(1);

    ($this->webhook)(($this->dm)("UANN{$this->s}", 6, ['channel' => "DANN{$this->s}"]), $a)->assertOk();
    expect(\App\Models\Chat\StaffConversation::where('type', 'dm')->whereHas('participants', fn ($query) => $query->whereKey($this->viewer->id))->count())->toBe(1);
});

test('Slack private files: a failed copy is tried again without an error report, and only the last failed attempt reports, with the stored reason and never the file link', function () {
    slackPrivateFilesSetup($this);
    $s       = $this->s;
    $file    = ['id' => "FPBAD$s", 'name' => 'secret plan.pdf', 'mimetype' => 'application/pdf', 'size' => 9, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FPBAD$s/download/secret-plan.pdf"];
    $message = SlackMessage::create(['slack_channel_id' => $this->privateChannel->id, 'ts' => ($this->ts)(7), 'slack_user_id' => "UVIEW$s", 'text' => 'the plan', 'sent_at' => now(), 'data' => ['files' => [$file]]]);
    \Illuminate\Support\Facades\Http::fake(["files.slack.com/files-pri/T1-FPBAD$s/*" => \Illuminate\Support\Facades\Http::sequence()
        ->push('', 502)->push('', 503)->push('', 500)->pushFailedConnection("cURL error 28 for https://files.slack.com/files-pri/T1-FPBAD$s/download/secret-plan.pdf")]);

    $delays = [];
    $try    = function (int $attempt) use ($message, $s, &$delays): ?string {
        $queueJob = Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $queueJob->shouldReceive('attempts')->andReturn($attempt);
        $queueJob->shouldReceive('release')->andReturnUsing(function (int $seconds) use (&$delays) {
            $delays[] = $seconds;
        });
        $job = \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::makeJob($message->id, "FPBAD$s");
        $job->setJob($queueJob);
        try {
            $job->handle();
        } catch (Throwable $exception) {
            return $exception->getMessage();
        }

        return null;
    };
    $reason = fn () => \App\Models\Chat\SlackFile::where('slack_id', "FPBAD$s")->where('is_private', true)->sole()->only(['state', 'reason']);
    $failed = \App\Enums\CRM\Livechat\SlackFileStateEnum::FAILED;

    expect($try(1))->toBeNull()
        ->and($reason())->toBe(['state' => $failed, 'reason' => 'http 502'])
        ->and($try(2))->toBeNull()
        ->and($reason())->toBe(['state' => $failed, 'reason' => 'http 503'])
        ->and($delays)->toBe([900, 900])
        ->and($try(3))->toBe("Slack private file FPBAD$s not copied: http 500")
        ->and($delays)->toHaveCount(2)
        ->and($try(3))->toBe("Slack private file FPBAD$s not copied: ".\Illuminate\Http\Client\ConnectionException::class);
});

test('Slack public files: a failed copy is tried again without an error report, and only the last failed attempt reports', function () {
    slackPrivateFilesSetup($this);
    $message = $this->channelMessage;
    $message->channel->update(['is_public' => true]);

    $released = 0;
    $try      = function (int $attempt) use ($message, &$released): bool {
        $queueJob = Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $queueJob->shouldReceive('attempts')->andReturn($attempt);
        $queueJob->shouldReceive('release')->with(900)->andReturnUsing(function () use (&$released) {
            $released++;
        });
        $action = Mockery::mock(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::class)->makePartial();
        $action->shouldReceive('handle')->andThrow(new RuntimeException('http 502'));
        $job = \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::makeJob($message->id, 'FPUBLIC');
        $job->setJob($queueJob);
        try {
            $action->asJob($job, $message->id, 'FPUBLIC');
        } catch (RuntimeException) {
            return true;
        }

        return false;
    };

    expect([$try(1), $try(2), $try(3)])->toBe([false, false, true])
        ->and($released)->toBe(2);
});
