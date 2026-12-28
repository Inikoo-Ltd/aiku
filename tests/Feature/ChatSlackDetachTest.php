<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Slack\CopyDetachedSlackChannel;
use App\Actions\Chat\Staff\Slack\DetachSlackChannel;
use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Events\SlackChannelMessageChanged;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelMember;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\SlackFile;
use App\Models\Chat\SlackMessageReaction;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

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
    $this->group = $this->organisation->group;
    app()->instance('group', $this->group);
    setPermissionsTeamId($this->group->id);
    Event::fake([SlackChannelMessageChanged::class]);
    Http::preventStrayRequests();
    Queue::fake();

    $this->s     = Str::upper(Str::random(6));
    $newUser     = fn () => User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $this->admin = $newUser();
    $this->admin->assignRole(RolesEnum::getRoleName(RolesEnum::VERBA_ADMIN->value, $this->group));
    $this->admin->assignRole('help-desk-clerk');
    $this->reader   = $newUser();
    $this->adminId  = "UADM{$this->s}";
    $this->readerId = "URDR{$this->s}";
    $this->leaverId = "ULVR{$this->s}";
    SlackUser::create(['slack_id' => $this->adminId, 'user_id' => $this->admin->id, 'email' => $this->admin->email, 'real_name' => 'Ada Admin']);
    SlackUser::create(['slack_id' => $this->readerId, 'user_id' => $this->reader->id, 'email' => $this->reader->email, 'real_name' => 'Rea Reader']);
    SlackUser::create(['slack_id' => $this->leaverId, 'real_name' => 'Lev Leaver']);
    SlackConnection::create(['user_id' => $this->admin->id, 'slack_user_id' => $this->adminId, 'team_id' => 'TTEST', 'token' => 'xoxp-test', 'scopes' => implode(',', \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);

    $this->channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CDET{$this->s}", 'name' => "warehouse-{$this->s}", 'is_member' => true, 'data' => ['purpose' => ['value' => 'Warehouse questions']]]);
    foreach ([$this->adminId, $this->readerId, $this->leaverId] as $slackUserId) {
        SlackChannelMember::create(['slack_channel_id' => $this->channel->id, 'slack_user_id' => $slackUserId]);
    }

    $start      = now()->subDays(3)->startOfMinute();
    $this->ts   = fn (int $i) => sprintf('%d.%06d', $start->timestamp + $i * 60, $i);
    $this->post = fn (int $i, array $extra = []) => StoreSlackMessage::make()->store($this->channel, array_merge(['type' => 'message', 'user' => $this->leaverId, 'text' => "Message $i", 'ts' => ($this->ts)($i)], $extra));

    Http::fake([
        'slack.com/api/chat.postMessage'      => fn (Request $request) => Http::response(['ok' => true, 'channel' => $this->channel->slack_id, 'ts' => ($this->ts)(500), 'message' => ['text' => $request['text'], 'user' => $this->adminId, 'ts' => ($this->ts)(500)]]),
        'slack.com/api/conversations.archive' => fn () => array_shift($this->archiveAnswers) ?? Http::response(['ok' => true]),
    ]);
    $this->archiveAnswers = [];
});

test('a Verba admin detaches a public channel: history, threads, reactions and files come over, Slack is told and archived, counts match, INI-479', function () {
    $question = ($this->post)(1, ['text' => "Where are the pallets <@{$this->readerId}>? See <https://aiku.io/bays|the bay map>"]);
    ($this->post)(2, ['user' => $this->readerId, 'text' => 'Bay 4', 'thread_ts' => $question->ts]);
    ($this->post)(3, ['subtype' => 'channel_join', 'user' => $this->readerId, 'text' => 'joined']);
    ($this->post)(4, ['subtype' => 'bot_message', 'user' => null, 'bot_id' => "B{$this->s}", 'text' => 'Nightly stock sync done']);
    $gone   = ($this->post)(5, ['user' => $this->adminId, 'text' => 'Wrong channel']);
    $gone->delete();
    $withFiles = ($this->post)(6, ['user' => $this->adminId, 'text' => 'Photos']);
    $withFiles->update(['pinned_at' => now()->subDay(), 'pinned_by_slack_user_id' => $this->readerId]);
    SlackMessageReaction::create(['slack_message_id' => $question->id, 'slack_user_id' => $this->readerId, 'name' => '+1']);
    SlackMessageReaction::create(['slack_message_id' => $question->id, 'slack_user_id' => $this->leaverId, 'name' => "aiku-{$this->s}"]);

    $path = tempnam(sys_get_temp_dir(), 'detach-');
    file_put_contents($path, '%PDF-1.4 delivery note');
    $copied = SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "F1{$this->s}", 'slack_message_id' => $withFiles->id, 'name' => 'delivery.pdf', 'mime_type' => 'application/pdf', 'size' => 22, 'state' => 'copied']);
    $copied->update(['media_id' => StoreMediaFromFile::run($copied, ['path' => $path, 'originalName' => 'delivery.pdf', 'extension' => 'pdf', 'checksum' => md5_file($path)], 'slack_files', 'file')->id]);
    unlink($path);
    SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "F2{$this->s}", 'slack_message_id' => $withFiles->id, 'name' => 'huge.mov', 'mime_type' => 'video/quicktime', 'size' => 9, 'state' => 'not_available']);
    DB::table('slack_channel_reads')->insert(['user_id' => $this->reader->id, 'slack_channel_id' => $this->channel->id, 'last_read_ts' => ($this->ts)(2), 'created_at' => now(), 'updated_at' => now()]);
    $listedOnly = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    \App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::make()->upToNow($listedOnly, [$this->channel->id], onlyMissing: true);

    actingAs($this->admin)->getJson(route('grp.chat.staff.slack.detach.show', $this->channel->id))->assertOk()
        ->assertJsonPath('counts', ['files_missing' => 0, 'messages' => 5, 'files' => 2, 'members' => 2, 'slack_members' => 3]);
    $ulid = actingAs($this->admin)->postJson(route('grp.chat.staff.slack.detach.store', $this->channel->id))->assertOk()->json('ulid');
    $conversation = StaffConversation::where('ulid', $ulid)->sole();
    expect($conversation->is_open)->toBeFalse()
        ->and($conversation->participants()->count())->toBe(0);
    CopyDetachedSlackChannel::assertPushed();

    expect(CopyDetachedSlackChannel::make()->handle($conversation->refresh()))->toBeTrue();

    $channel = $this->channel->refresh();
    $copies  = StaffMessage::withTrashed()->where('staff_conversation_id', $conversation->id)->orderBy('created_at')->get()->keyBy('slack_ts');
    expect($channel->detached_at)->not->toBeNull()
        ->and($channel->is_archived)->toBeTrue()
        ->and($channel->detach['state'])->toBe('done')
        ->and($channel->detach['counts'])->toEqual(['messages' => ['slack' => 5, 'aiku' => 5], 'reactions' => ['slack' => 2, 'aiku' => 2], 'files' => ['slack' => 1, 'aiku' => 1]])
        ->and($copies->keys()->all())->not->toContain(($this->ts)(3), ($this->ts)(500))
        ->and($copies[$question->ts]->body)->toBe('Where are the pallets @Rea Reader? See the bay map (https://aiku.io/bays)')
        ->and($copies[$question->ts]->user_id)->toBeNull()
        ->and($copies[$question->ts]->slack_user_id)->toBe($this->leaverId)
        ->and($copies[$question->ts]->created_at->equalTo($question->sent_at))->toBeTrue()
        ->and($copies[($this->ts)(2)]->user_id)->toBe($this->reader->id)
        ->and($copies[($this->ts)(2)]->parent_id)->toBe($copies[$question->ts]->id)
        ->and($copies[($this->ts)(4)]->slack_user_id)->toBe("B{$this->s}")
        ->and($copies[$gone->ts]->trashed())->toBeTrue()
        ->and($copies[$withFiles->ts]->body)->toBe("Photos\n(huge.mov was not brought over from Slack)")
        ->and($copies[$withFiles->ts]->pinned_at)->not->toBeNull()
        ->and($copies[$withFiles->ts]->pinned_by_user_id)->toBe($this->reader->id)
        ->and($copies[$question->ts]->pinned_at)->toBeNull()
        ->and($copies[$withFiles->ts]->attachments)->toEqual([['slack_file_id' => $copied->id, 'name' => 'delivery.pdf', 'size' => 22, 'mime' => 'application/pdf', 'is_image' => false]])
        ->and($copies[$question->ts]->reactions()->get(['user_id', 'slack_user_id', 'emoji'])->sortBy('emoji')->values()->toArray())->toBe([
            ['user_id' => null, 'slack_user_id' => $this->leaverId, 'emoji' => ":aiku-{$this->s}:"],
            ['user_id' => $this->reader->id, 'slack_user_id' => null, 'emoji' => '👍'],
        ]);

    expect($conversation->refresh()->is_open)->toBeTrue()
        ->and($conversation->name)->toBe("warehouse-{$this->s}")
        ->and($conversation->purpose)->toBe('Warehouse questions')
        ->and($conversation->participants()->pluck('users.id')->sort()->values()->all())->toBe(collect([$this->admin->id, $this->reader->id])->sort()->values()->all());

    $rows = collect(actingAs($this->reader)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data'));
    expect($rows->firstWhere('ulid', $ulid)['unread_count'])->toBe(2);

    actingAs($this->reader)->get(route('grp.chat.staff.messages.attachments.show', ['staffMessage' => $copies[$withFiles->ts]->id, 'index' => 0]))->assertOk();
    actingAs(User::factory()->create(['group_id' => $this->group->id]))->get(route('grp.chat.staff.messages.attachments.show', ['staffMessage' => $copies[$withFiles->ts]->id, 'index' => 0]))->assertNotFound();

    actingAs($this->reader)->get(route('grp.chat.staff.slack.show', $this->channel->id))->assertRedirect(route('grp.chat.staff.show', $ulid));
    expect(SlackChannel::kept()->whereKey($this->channel->id)->exists())->toBeFalse();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/chat.postMessage' && str_contains($request['text'], route('grp.chat.staff.show', $ulid)));
    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/conversations.archive' && $request['channel'] === $this->channel->slack_id);
});

test('a run that stops halfway carries on without copying anything twice, INI-479', function () {
    foreach (range(1, 12) as $i) {
        ($this->post)($i);
    }
    $conversation = DetachSlackChannel::run($this->admin, $this->channel);
    $copy         = CopyDetachedSlackChannel::make();

    expect($copy->handle($conversation, -1, 5))->toBeFalse()
        ->and($conversation->messages()->count())->toBe(5)
        ->and($this->channel->refresh()->detached_at)->toBeNull();
    expect($copy->handle($conversation->refresh(), 120, 5))->toBeTrue()
        ->and($this->channel->refresh()->detach['counts']['messages'])->toEqual(['slack' => 12, 'aiku' => 12]);
});

test('only Verba admins detach from the menu, and only public channels that are not already detached, INI-479', function () {
    $refused = fn (User $user, SlackChannel $channel) => actingAs($user)->postJson(route('grp.chat.staff.slack.detach.store', $channel->id))->assertUnprocessable();

    $refused($this->reader, $this->channel);
    actingAs($this->admin)->postJson(route('grp.chat.staff.slack.detach.store', SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GPRV{$this->s}", 'name' => 'secret', 'is_public' => false, 'is_private' => true])->id))->assertForbidden();
    actingAs($this->admin)->postJson(route('grp.chat.staff.slack.detach.store', SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DDM{$this->s}", 'is_public' => false, 'is_private' => true, 'direct_type' => 'im'])->id))->assertForbidden();
    $refused($this->admin, SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CIGN{$this->s}", 'name' => 'ignored', 'is_ignored' => true]));

    actingAs($this->admin)->postJson(route('grp.chat.staff.slack.detach.store', $this->channel->id))->assertOk();
    $refused($this->admin, $this->channel);
    expect(StaffConversation::where('slack_channel_id', $this->channel->id)->count())->toBe(1);
});

test('after Slack refuses the archive the channel stays in Slack, and starting again posts no second notice, INI-479', function () {
    ($this->post)(1);
    $this->archiveAnswers = [Http::response(['ok' => false, 'error' => 'restricted_action'])];
    $conversation = DetachSlackChannel::run($this->admin, $this->channel);

    expect(fn () => CopyDetachedSlackChannel::make()->asJob($conversation->id))->toThrow(\Illuminate\Validation\ValidationException::class);
    $channel = $this->channel->refresh();
    expect($channel->detach['state'])->toBe('failed')
        ->and($channel->detach['reason'])->toBe('Your Slack workspace does not let you do this')
        ->and($channel->detached_at)->toBeNull()
        ->and($channel->is_archived)->toBeFalse()
        ->and(SlackChannel::kept()->whereKey($channel->id)->exists())->toBeTrue()
        ->and($conversation->refresh()->is_open)->toBeFalse();

    actingAs($this->admin)->postJson(route('grp.chat.staff.slack.detach.store', $channel->id))->assertOk()->assertJsonPath('ulid', $conversation->ulid);
    CopyDetachedSlackChannel::make()->asJob($conversation->id);

    expect($this->channel->refresh()->detach['state'])->toBe('done')
        ->and($conversation->messages()->count())->toBe(1);
    Http::assertSentCount(3);
});

test('people write, reply and react in a detached V·Desk as in any other, also on a custom Slack reaction, INI-479', function () {
    fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\PushStaffMessage::class);
    Event::fake([\App\Events\StaffMessageSent::class, SlackChannelMessageChanged::class]);
    $question = ($this->post)(1);
    SlackMessageReaction::create(['slack_message_id' => $question->id, 'slack_user_id' => $this->leaverId, 'name' => "aiku-{$this->s}"]);
    $conversation = DetachSlackChannel::run($this->admin, $this->channel);
    CopyDetachedSlackChannel::make()->handle($conversation);
    $copy = $conversation->messages()->sole();

    actingAs($this->reader)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation->ulid), ['body' => 'Done', 'parent_id' => $copy->id])->assertSuccessful();
    actingAs($this->reader)->postJson(route('grp.chat.staff.messages.reactions.toggle', $copy->id), ['emoji' => ":aiku-{$this->s}:"])->assertSuccessful();

    $reply = $conversation->messages()->where('body', 'Done')->sole();
    expect($reply->parent_id)->toBe($copy->id)
        ->and($reply->language_id)->not->toBeNull()
        ->and($copy->reactions()->where('emoji', ":aiku-{$this->s}:")->orderBy('id')->get(['user_id', 'slack_user_id'])->toArray())->toBe([
            ['user_id' => null, 'slack_user_id' => $this->leaverId],
            ['user_id' => $this->reader->id, 'slack_user_id' => null],
        ]);
    \Illuminate\Support\Facades\Bus::assertDispatched(fn (\Lorisleiva\Actions\Decorators\JobDecorator $job) => $job->decorates(\App\Actions\Chat\Staff\TranslateStaffMessage::class));
});

test('a Verba admin connects an open aiku V·Desk to a new public Slack channel: aiku history stays, members on Slack are invited, the rest write in Verba, INI-479', function () {
    config(['services.slack.notifications.bot_user_oauth_token' => 'xoxb-test']);
    $slackId = "CATT{$this->s}";
    Http::fake([
        'slack.com/api/conversations.create'     => Http::response(['ok' => true, 'channel' => ['id' => $slackId, 'name' => "desk-{$this->s}", 'is_channel' => true, 'is_private' => false]]),
        'slack.com/api/conversations.join'       => Http::response(['ok' => true, 'channel' => ['id' => $slackId]]),
        'slack.com/api/conversations.setPurpose' => Http::response(['ok' => true, 'channel' => ['id' => $slackId, 'purpose' => ['value' => 'Packing questions']]]),
        'slack.com/api/conversations.invite'     => Http::response(['ok' => true]),
    ]);
    $offSlack = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $desk     = StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "Desk {$this->s}", 'purpose' => 'Packing questions', 'is_open' => true, 'created_by_user_id' => $this->admin->id]);
    $desk->addParticipants([$this->admin->id, $this->reader->id, $offSlack->id]);
    $earlier = $desk->messages()->create(['user_id' => $this->reader->id, 'body' => 'Written before Slack']);

    actingAs($this->reader)->postJson(route('grp.chat.staff.conversations.slack-channel.store', $desk->ulid))->assertUnprocessable();
    $listed = collect(actingAs($this->admin)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $desk->ulid);
    expect($listed['can_attach_slack'])->toBeTrue()->and($listed['slack_attached'])->toBeFalse();

    actingAs($this->admin)->postJson(route('grp.chat.staff.conversations.slack-channel.store', $desk->ulid))->assertOk();

    $channel = SlackChannel::where('slack_id', $slackId)->sole();
    expect($desk->refresh()->slack_channel_id)->toBe($channel->id)
        ->and($channel->is_public)->toBeTrue()
        ->and($channel->is_hidden_in_lists)->toBeTrue()
        ->and($desk->messages()->pluck('body')->all())->toBe([$earlier->body]);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.create') && $request['name'] === "desk-".Str::lower($this->s) && $request['is_private'] === 'false');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.invite') && $request['users'] === $this->readerId);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'chat.postMessage') && str_contains($request['text'], route('grp.chat.staff.show', $desk->ulid)));

    $listed = collect(actingAs($this->admin)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $desk->ulid);
    expect($listed['slack_attached'])->toBeTrue()->and($listed['can_attach_slack'])->toBeFalse();

    actingAs($this->admin)->getJson(route('grp.chat.staff.conversations.slack-messages.index', $desk->ulid))->assertOk()
        ->assertJsonPath('sends_to', 'slack')
        ->assertJsonPath('channel.id', $channel->id)
        ->assertJsonPath('messages.0.ts', ($this->ts)(500));
    actingAs($offSlack)->getJson(route('grp.chat.staff.conversations.slack-messages.index', $desk->ulid))->assertOk()
        ->assertJsonPath('sends_to', 'aiku')
        ->assertJsonPath('channel.id', $channel->id);
    actingAs($offSlack)->postJson(route('grp.chat.staff.slack.read', $channel->id), ['ts' => ($this->ts)(500)])->assertSuccessful();
    actingAs(User::factory()->create(['group_id' => $this->group->id]))->postJson(route('grp.chat.staff.slack.read', $channel->id), ['ts' => ($this->ts)(500)])->assertForbidden();

    $before = collect(actingAs($this->admin)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $desk->ulid);
    $sentAt = now()->addMinute()->startOfSecond();
    StoreSlackMessage::make()->store($channel, ['type' => 'message', 'user' => $this->readerId, 'text' => 'Answered in Slack', 'ts' => sprintf('%d.%06d', $sentAt->timestamp, 1)]);
    $after = collect(actingAs($this->admin)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $desk->ulid);
    expect($after['unread_count'])->toBe($before['unread_count'] + 1)
        ->and($desk->refresh()->last_message_at->greaterThanOrEqualTo($sentAt))->toBeTrue();

    actingAs($this->admin)->postJson(route('grp.chat.staff.conversations.slack-channel.store', $desk->ulid))->assertUnprocessable();
    expect(fn () => DetachSlackChannel::run($this->admin, $channel->refresh()))->toThrow(\Illuminate\Validation\ValidationException::class, 'This channel belongs to a V·Desk connected to Slack');
});

test('only named V·Desks can be connected to Slack, never direct chats, task chats or group chats without a name, INI-479', function () {
    $refused = fn (StaffConversation $conversation) => actingAs($this->admin)->postJson(route('grp.chat.staff.conversations.slack-channel.store', $conversation->ulid))->assertUnprocessable();
    $make    = function (array $attributes) {
        $conversation = StaffConversation::create(['group_id' => $this->group->id, ...$attributes]);
        $conversation->addParticipants([$this->admin->id, $this->reader->id]);

        return $conversation;
    };

    $refused($make(['type' => 'dm', 'dm_key' => "attach-{$this->s}"]));
    $refused($make(['type' => 'group']));
    $refused($make(['type' => 'group', 'name' => 'Task chat', 'context_type' => 'StaffTask', 'context_id' => 1]));
    Http::assertNothingSent();
});

test('an invite-only V·Desk gets a private Slack channel with its members on Slack, read only by them, INI-479', function () {
    $slackId = "GATT{$this->s}";
    SlackConnection::where('user_id', $this->admin->id)->update(['private_consented_at' => now(), 'scopes' => implode(',', [...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::USER_SCOPES, ...\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::PRIVATE_SCOPES])]);
    Http::fake([
        'slack.com/api/conversations.create' => Http::response(['ok' => true, 'channel' => ['id' => $slackId, 'name' => "closed-{$this->s}", 'is_channel' => true, 'is_private' => true]]),
        'slack.com/api/conversations.invite' => Http::response(['ok' => true]),
    ]);
    $offSlack = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $desk     = StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "Closed {$this->s}", 'is_open' => false, 'created_by_user_id' => $this->admin->id]);
    $desk->addParticipants([$this->admin->id, $this->reader->id, $offSlack->id]);

    actingAs($this->admin)->postJson(route('grp.chat.staff.conversations.slack-channel.store', $desk->ulid))->assertUnprocessable()
        ->assertJsonPath('errors.user_ids.0', fn (string $error) => str_contains($error, $offSlack->chatName()));
    Http::assertNothingSent();

    $desk->removeParticipants([$offSlack->id]);
    actingAs($this->admin)->postJson(route('grp.chat.staff.conversations.slack-channel.store', $desk->ulid))->assertOk();

    $channel = SlackChannel::where('slack_id', $slackId)->sole();
    expect($desk->refresh()->slack_channel_id)->toBe($channel->id)
        ->and($channel->is_private)->toBeTrue()
        ->and($channel->members()->pluck('slack_user_id')->sort()->values()->all())->toBe(collect([$this->adminId, $this->readerId])->sort()->values()->all());
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.create') && $request['is_private'] === 'true');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.invite') && $request['users'] === $this->readerId);

    actingAs($this->reader)->getJson(route('grp.chat.staff.conversations.slack-messages.index', $desk->ulid))->assertOk()
        ->assertJsonPath('channel.id', $channel->id)
        ->assertJsonPath('channel.live', 'grp.slack-direct.'.$this->reader->id);
});

describe('moving a private channel to Verba, INI-722', function () {
    beforeEach(function () {
        $this->member = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
        $this->typed  = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
        $this->memberId = "UMBR{$this->s}";
        $this->typedId  = "UTYP{$this->s}";
        SlackUser::create(['slack_id' => $this->memberId, 'user_id' => $this->member->id, 'email' => $this->member->email, 'real_name' => 'Mem Member']);
        SlackUser::create(['slack_id' => $this->typedId, 'real_name' => 'Typ Typed']);
        $this->typed->forceFill(['slack_user_id' => $this->typedId])->save();


        $this->private = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GPRV{$this->s}", 'name' => "client-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true, 'data' => ['is_ext_shared' => true, 'purpose' => ['value' => 'Client work']]]);
        foreach ([$this->readerId, $this->memberId, $this->typedId, $this->leaverId] as $slackUserId) {
            SlackChannelMember::create(['slack_channel_id' => $this->private->id, 'slack_user_id' => $slackUserId]);
        }
        $this->postPrivate = fn (int $i, array $extra = []) => StoreSlackMessage::make()->store($this->private, array_merge(['type' => 'message', 'user' => $this->leaverId, 'text' => "Secret $i", 'ts' => ($this->ts)($i)], $extra));
    });

    test('an engineer moves it from the command as is: history, private files and pins copied, exactly its readers in an invite-only V·Desk, nothing in Slack', function () {
        $question = ($this->postPrivate)(1);
        ($this->postPrivate)(2, ['user' => $this->memberId, 'text' => 'Answer', 'thread_ts' => $question->ts]);
        $withFile = ($this->postPrivate)(3, ['user' => $this->readerId, 'text' => 'Quote']);
        $withFile->update(['pinned_at' => now()->subDay(), 'pinned_by_slack_user_id' => $this->memberId]);
        SlackMessageReaction::create(['slack_message_id' => $question->id, 'slack_user_id' => $this->memberId, 'name' => '+1']);
        $path = "slack-private-files/test-{$this->s}";
        \Illuminate\Support\Facades\Storage::fake(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::PRIVATE_DISK)->put($path, '%PDF-1.4 quote');
        $privateCopy = SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "FQ{$this->s}", 'slack_message_id' => $withFile->id, 'is_private' => true, 'name' => 'quote.pdf', 'mime_type' => 'application/pdf', 'size' => 14, 'state' => 'copied', 'disk' => \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::PRIVATE_DISK, 'path' => $path]);
        SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "FQ{$this->s}", 'slack_message_id' => $withFile->id, 'is_private' => false, 'name' => 'quote.pdf', 'state' => 'copied']);
        expect(DetachSlackChannel::preview($this->private))->toEqual(['files_missing' => 0, 'messages' => 3, 'files' => 1, 'members' => 2, 'slack_members' => 4]);
        $this->reader->update(['employed_in_organisation_id' => $this->organisation->id]);

        $this->artisan('slack:detach-channel', ['slackChannel' => $this->private->id, '--by' => $this->admin->username])->assertExitCode(0);
        $conversation = StaffConversation::where('slack_channel_id', $this->private->id)->sole();
        expect($conversation->participants()->count())->toBe(0)
            ->and($conversation->is_open)->toBeFalse();
        expect(CopyDetachedSlackChannel::make()->handle($conversation->refresh(), -1, 2))->toBeFalse();
        $this->travel(5)->seconds();
        SlackMessageReaction::where('slack_message_id', $question->id)->delete();
        SlackMessageReaction::create(['slack_message_id' => $question->id, 'slack_user_id' => $this->readerId, 'name' => 'eyes']);
        $question->update(['text' => 'Secret 1, edited']);
        StoreSlackMessage::make()->store($this->private, ['type' => 'message', 'user' => $this->leaverId, 'text' => 'Secret 1, edited', 'ts' => $question->ts, 'edited' => ['ts' => ($this->ts)(9)]]);
        expect(CopyDetachedSlackChannel::make()->handle($conversation->refresh()))->toBeTrue();

        $channel = $this->private->refresh();
        $ulid    = $conversation->ulid;
        $copies  = StaffMessage::withTrashed()->where('staff_conversation_id', $conversation->id)->get()->keyBy('slack_ts');
        expect($channel->detached_at)->not->toBeNull()
            ->and($channel->is_archived)->toBeFalse()
            ->and($channel->detach['state'])->toBe('done')
            ->and($channel->detach['counts'])->toEqual(['messages' => ['slack' => 3, 'aiku' => 3], 'reactions' => ['slack' => 1, 'aiku' => 1], 'files' => ['slack' => 1, 'aiku' => 1]])
            ->and($copies[$question->ts]->body)->toBe('Secret 1, edited')
            ->and($copies[$question->ts]->reactions()->get(['user_id', 'emoji'])->toArray())->toBe([['user_id' => $this->reader->id, 'emoji' => '👀']])
            ->and($channel->detach['people'])->toEqualCanonicalizing([$this->reader->id, $this->member->id])
            ->and($copies[($this->ts)(2)]->parent_id)->toBe($copies[$question->ts]->id)
            ->and($copies[$withFile->ts]->pinned_by_user_id)->toBe($this->member->id)
            ->and($copies[$withFile->ts]->attachments[0]['slack_file_id'])->toBe($privateCopy->id)
            ->and($conversation->refresh()->is_open)->toBeFalse()
            ->and($conversation->participants()->pluck('users.id')->sort()->values()->all())->toBe(collect([$this->reader->id, $this->member->id])->sort()->values()->all())
            ->and(StaffConversation::openChannelsJoinableBy($this->admin)->whereKey($conversation->id)->exists())->toBeFalse()
            ->and(SlackChannel::keptPrivate()->whereKey($channel->id)->exists())->toBeFalse()
            ->and($channel->isPrivateVisibleTo($this->member))->toBeFalse();

        actingAs($this->user)->get(route('grp.org.hr.staff_chat.show', [$this->organisation->slug, $ulid]))->assertNotFound();
        expect(collect(\App\Actions\HumanResources\Employee\UI\IndexEmployeeUserActivity::make()->chats($this->member, 'chats')->items())->pluck('conversation_ulid'))->not->toContain($ulid);
        expect(collect(actingAs($this->user)->get(route('grp.org.hr.staff_chat.index', [$this->organisation->slug]))->assertOk()->inertiaProps('conversations.data'))->pluck('ulid'))->not->toContain($ulid)
            ->and(collect(actingAs($this->user)->get(route('grp.sysadmin.staff_chat.index'))->assertOk()->inertiaProps('conversations.data'))->pluck('ulid'))->not->toContain($ulid);

        $rows = collect(actingAs($this->admin)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data'));
        expect($rows->firstWhere('ulid', $ulid))->toBeNull();
        actingAs($this->admin)->get(route('grp.chat.staff.show', $ulid))->assertForbidden();

        $file = fn (User $user) => actingAs($user)->get(route('grp.chat.staff.messages.attachments.show', ['staffMessage' => $copies[$withFile->ts]->id, 'index' => 0]));
        expect($file($this->member)->assertOk()->streamedContent())->toBe('%PDF-1.4 quote');
        $file($this->typed)->assertNotFound();
        $file($this->admin)->assertNotFound();

        actingAs($this->member)->get(route('grp.chat.staff.groups.slack.show', $channel->id))->assertRedirect(route('grp.chat.staff.show', $ulid));
        actingAs($this->member)->get(route('grp.chat.staff.slack.show', $channel->id))->assertRedirect(route('grp.chat.staff.show', $ulid));
        actingAs($this->typed)->get(route('grp.chat.staff.groups.slack.show', $channel->id))->assertForbidden();
        actingAs($this->admin)->get(route('grp.chat.staff.slack.show', $channel->id))->assertForbidden();

        Http::assertNothingSent();
    });

    test('files never copied before the move are still copied afterwards and join their message in the V·Desk', function () {
        config(['services.slack.notifications.bot_user_oauth_token' => 'xoxb-test']);
        \Illuminate\Support\Facades\Storage::fake(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::PRIVATE_DISK);
        $file    = ['id' => "FLATE{$this->s}", 'name' => 'brief.pdf', 'mimetype' => 'application/pdf', 'size' => 14, 'url_private_download' => 'https://files.slack.com/files-pri/T1-F1/download/brief.pdf'];
        $message = ($this->postPrivate)(1, ['user' => $this->memberId, 'text' => 'Brief', 'files' => [$file, ['id' => "FGONE{$this->s}", 'name' => 'gone.pdf', 'mode' => 'tombstone']]]);
        $this->reader->update(['employed_in_organisation_id' => $this->organisation->id]);
        $this->artisan('slack:detach-channel', ['slackChannel' => $this->private->id, '--by' => $this->admin->username, '--allow-missing-files' => true])->assertExitCode(0);
        $conversation = StaffConversation::where('slack_channel_id', $this->private->id)->sole();
        expect(CopyDetachedSlackChannel::make()->handle($conversation->refresh()))->toBeTrue();
        $copy = StaffMessage::where('staff_conversation_id', $conversation->id)->where('slack_ts', $message->ts)->sole();
        expect($copy->attachments)->toBeNull();

        expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->handle($this->private->refresh(), pause: 0, private: true))->toBe(['queued' => 1, 'recorded' => 1]);
        Http::fake(['files.slack.com/*' => Http::response('%PDF-1.4 brief', 200, ['Content-Type' => 'application/pdf'])]);
        \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($message->refresh(), $file['id']);

        expect($copy->refresh()->attachments[0]['name'])->toBe('brief.pdf')
            ->and($copy->body)->toBe('Brief');
        $download = fn (User $user) => actingAs($user)->get(route('grp.chat.staff.messages.attachments.show', ['staffMessage' => $copy->id, 'index' => 0]));
        expect($download($this->member)->assertOk()->streamedContent())->toBe('%PDF-1.4 brief');
        $download($this->typed)->assertNotFound();
    });

    test('never from a request, not even by a Verba admin or a member; the command takes Verba admins only, never a DM', function () {
        actingAs($this->admin)->getJson(route('grp.chat.staff.slack.detach.show', $this->private->id))->assertForbidden();
        actingAs($this->admin)->postJson(route('grp.chat.staff.slack.detach.store', $this->private->id))->assertForbidden();
        actingAs($this->reader)->postJson(route('grp.chat.staff.slack.detach.store', $this->private->id))->assertForbidden();

        expect(fn () => DetachSlackChannel::run($this->reader, $this->private))->toThrow(\Illuminate\Validation\ValidationException::class, 'Only Verba admins detach a Slack channel');
        $dm = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DPRV{$this->s}", 'is_public' => false, 'is_private' => true, 'direct_type' => 'im']);
        expect(fn () => DetachSlackChannel::run($this->admin, $dm))->toThrow(\Illuminate\Validation\ValidationException::class, 'Only private Slack channels kept in aiku can be moved this way');
        $unread = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GNOB{$this->s}", 'name' => "nobody-{$this->s}", 'is_public' => false, 'is_private' => true]);
        SlackChannelMember::create(['slack_channel_id' => $unread->id, 'slack_user_id' => $this->leaverId]);
        expect(fn () => DetachSlackChannel::run($this->admin, $unread))->toThrow(\Illuminate\Validation\ValidationException::class, 'Nobody reads this channel in aiku');

        ($this->postPrivate)(1, ['files' => [['id' => "FMISS{$this->s}", 'name' => 'lost.pdf']]]);
        $this->artisan('slack:detach-channel', ['slackChannel' => $this->private->id, '--by' => $this->admin->username])->assertExitCode(1);
        expect(StaffConversation::where('slack_channel_id', $this->private->id)->exists())->toBeFalse();
        $this->artisan('slack:detach-channel', ['slackChannel' => $this->private->id, '--by' => $this->admin->username, '--allow-missing-files' => true])->assertExitCode(0);
        expect(StaffConversation::where('slack_channel_id', $this->private->id)->exists())->toBeTrue();
        Http::assertNothingSent();
    });
});
