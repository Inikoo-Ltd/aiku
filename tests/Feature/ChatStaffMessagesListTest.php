<?php

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Json\SearchSlackMessages;
use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Actions\Chat\Staff\StoreStaffConversation;
use App\Events\SlackChannelMessageChanged;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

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

    $this->s      = Str::upper(Str::random(6));
    $this->group  = $this->organisation->group;
    $newUser      = fn () => User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $this->viewer = $newUser();
    $this->plain  = $newUser();
    SlackUser::create(['slack_id' => "UVIEW{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer Person']);
    SlackUser::create(['slack_id' => "UANN{$this->s}", 'real_name' => 'Ann Author']);
    $this->channel      = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLIST{$this->s}", 'name' => "list-{$this->s}", 'is_member' => true]);
    $this->ignored      = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLISTIGN{$this->s}", 'name' => "ignored-{$this->s}", 'is_ignored' => true]);
    $this->conversation = StoreStaffConversation::run($this->viewer, ['user_ids' => [$this->plain->id]]);
});

function queriesWhile(callable $request): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    return collect($log)->pluck('query')->all();
}

function slackListFor(User $user, string $url, ?array &$queries = null): array
{
    $version = actingAs($user)->get($url)->viewData('page')['version'];
    $props   = [];
    $queries = queriesWhile(function () use ($user, $url, $version, &$props) {
        $props = actingAs($user)->get($url, [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => $version,
            'X-Inertia-Partial-Component' => 'Chat/StaffMessaging',
            'X-Inertia-Partial-Data'      => 'slack_channels,slack_live_channel',
        ])->assertOk()->json('props');
    });

    return [$props['slack_channels'] ?? 'missing', $props['slack_live_channel'] ?? null];
}

test('one list: the conversations page opens with the same queries as before for people with and without Slack; the Slack list comes after it as one deferred group, INI-447; INI-496 help grants add 3 layout queries, the INI-601 join check reads the linked Slack person and HELP-5074 sends the open chat with the page (its people and their last seen; its Slack DM link comes with the list); order alerts read fresh on each page load add 2 layout queries; the INI-699 Allow Vimeo videos switch reads the group, 1 layout query; HELP-5335 checks whether the Verba desktop app is open, 1 layout query', function () {
    foreach ([$this->viewer, $this->plain] as $person) {
        foreach ([route('grp.chat.staff.index') => 18, route('grp.chat.staff.show', $this->conversation->ulid) => 23] as $url => $ceiling) {
            actingAs($person)->get($url)->assertOk();
            $page    = null;
            $queries = queriesWhile(function () use ($person, $url, &$page) {
                $page = actingAs($person)->get($url)->assertOk();
            });
            expect(count($queries))->toBeLessThanOrEqual($ceiling)
                ->and(collect($queries)->filter(fn (string $query) => str_contains(strtolower($query), 'slack') && !str_starts_with($query, 'select * from "slack_users" where "user_id" = ?')))->toBeEmpty();
            $page->assertInertia(fn (AssertableInertia $inertia) => $inertia->component('Chat/StaffMessaging')
                ->missing('slack_channels')->missing('slack_live_channel')->where('slack_channel', null));
            expect($page->viewData('page')['deferredProps']['slack'] ?? [])->toEqualCanonicalizing(['slack_private_opt_in', 'slack_channels', 'slack_private_channels', 'slack_listed_channels', 'slack_direct_channels', 'slack_live_channel', 'slack_live_team_channels', 'desk_muted', 'aiku_user_id']);
        }
    }

    [$channels, $live] = slackListFor($this->viewer, route('grp.chat.staff.show', $this->conversation->ulid));
    expect(collect($channels)->pluck('id'))->toContain($this->channel->id)->not->toContain($this->ignored->id)
        ->and(collect($channels)->firstWhere('id', $this->channel->id))->toHaveKeys(['unread_count', 'last_read_ts'])
        ->and($live)->toBe('grp.slack.'.$this->group->id);

    expect(slackListFor($this->plain, route('grp.chat.staff.index')))->toBe([[], null]);

    $ulids = collect(actingAs($this->viewer)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data'))->pluck('ulid');
    expect($ulids)->toContain($this->conversation->ulid);
});

test('one list: opening the page again writes nothing; only a channel seen for the first time gets a read position, INI-447', function () {
    slackListFor($this->viewer, route('grp.chat.staff.index'), $first);
    expect(collect($first)->filter(fn (string $query) => str_starts_with(strtolower(ltrim($query)), 'insert')))->toHaveCount(1);

    slackListFor($this->viewer, route('grp.chat.staff.index'), $second);
    expect(collect($second)->filter(fn (string $query) => preg_match('/^\s*(insert|update|delete)/i', $query)))->toBeEmpty();
});

test('one list: inactive, agent-only, Slack guest, other-email, bot and deleted Slack people get no channels and no live channel; private and deleted channels are never listed, INI-447', function () {
    $newUser = fn (array $attributes = []) => User::factory()->create(array_merge(['group_id' => $this->group->id, 'language_id' => $this->user->language_id], $attributes));
    $link    = fn (User $user, string $key, array $attributes = []) => SlackUser::create(array_merge(['slack_id' => "U{$key}{$this->s}", 'user_id' => $user->id, 'email' => $user->email], $attributes));

    $inactive = $newUser(['status' => false]);
    $link($inactive, 'INACT');
    $agent    = $newUser();
    $link($agent, 'AGENT');
    $agentOrg = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($this->group, \App\Models\SupplyChain\Agent::factory()->definition())->organisation_id;
    $agent->authorisedAgentsOrganisations()->attach($agentOrg, ['org_id' => $agentOrg]);
    $guest    = $newUser();
    $link($guest, 'GUEST', ['data' => ['is_restricted' => true]]);
    $borrowed = $newUser();
    $link($borrowed, 'BORROW', ['email' => 'someone.else.'.$this->s.'@example.com']);
    $bot      = $newUser();
    $link($bot, 'BOT', ['is_bot' => true]);
    $leaver   = $newUser();
    $link($leaver, 'LEFT', ['is_deleted' => true]);

    foreach ([$agent, $guest, $borrowed, $bot, $leaver] as $person) {
        $conversation = StoreStaffConversation::run($person, ['user_ids' => [$this->plain->id]]);
        foreach ([route('grp.chat.staff.index'), route('grp.chat.staff.show', $conversation->ulid)] as $url) {
            expect(slackListFor($person, $url))->toBe([[], null]);
        }
    }

    $inactiveConversation = StoreStaffConversation::run($inactive, ['user_ids' => [$this->plain->id]]);
    foreach ([route('grp.chat.staff.index'), route('grp.chat.staff.show', $inactiveConversation->ulid)] as $url) {
        actingAs($inactive)->get($url)->assertRedirect();
    }
    $props = null;
    expect(queriesWhile(function () use ($inactive, &$props) {
        $props = \App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->listProps($this->group, $inactive, deferred: true);
    }))->toBe([])
        ->and($props)->toBe(['slack_channels' => [], 'slack_private_channels' => [], 'slack_listed_channels' => [], 'slack_direct_channels' => [], 'slack_live_channel' => null, 'slack_live_team_channels' => [], 'desk_starred' => [], 'desk_muted' => [], 'chat_categories' => [], 'slack_private_opt_in' => null, 'is_verba_admin' => false]);

    $private = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLISTPRIV{$this->s}", 'name' => "private-{$this->s}", 'is_public' => false]);
    $deleted = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CLISTDEL{$this->s}", 'name' => "deleted-{$this->s}", 'deleted_in_slack_at' => now()]);
    [$channels] = slackListFor($this->viewer, route('grp.chat.staff.index'));
    expect(collect($channels)->pluck('id'))->toContain($this->channel->id)->not->toContain($private->id)->not->toContain($deleted->id)->not->toContain($this->ignored->id);
});

test('one list: Slack channels come newest message first, then by name', function () {
    $at    = now()->subHour()->startOfMinute();
    $named = fn (string $name) => SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => 'C'.Str::upper($name).$this->s, 'name' => "$name-{$this->s}", 'is_member' => true]);
    foreach ([[$named('older'), 1], [$named('tie-b'), 30], [$named('tie-a'), 30], [$this->channel, 45]] as [$channel, $minute]) {
        SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => sprintf('%d.000100', $at->timestamp + $minute * 60), 'slack_user_id' => "UANN{$this->s}", 'text' => 'hello', 'sent_at' => $at->copy()->addMinutes($minute)]);
    }

    [$channels] = slackListFor($this->viewer, route('grp.chat.staff.index'));

    expect(collect($channels)->pluck('name')->filter(fn (?string $name) => str_ends_with((string) $name, $this->s))->values()->all())
        ->toBe(["list-{$this->s}", "tie-a-{$this->s}", "tie-b-{$this->s}", "older-{$this->s}"]);
});

test('one list: a person without Slack on the Slack page or asking for the list directly gets none, INI-447', function () {
    actingAs($this->plain)->get(route('grp.chat.staff.slack.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channels', [])->where('slack_live_channel', null));
    expect(slackListFor($this->plain, route('grp.chat.staff.show', $this->conversation->ulid)))->toBe([[], null]);
    actingAs($this->plain)->get(route('grp.chat.staff.slack.show', $this->channel->id))->assertForbidden();
});

test('one list: deep links select the right view, a conversation, a Slack channel, a search hit and a mention in a thread, INI-447', function () {
    Event::fake([SlackChannelMessageChanged::class]);
    $start  = now()->subHour()->startOfMinute()->timestamp;
    $post   = fn (int $i, array $extra = []) => StoreSlackMessage::make()->handle(array_merge([
        'type'         => 'message',
        'channel'      => $this->channel->slack_id,
        'channel_type' => 'channel',
        'user'         => "UANN{$this->s}",
        'text'         => "Message $i",
        'ts'           => sprintf('%d.%06d', $start + $i * 60, $i),
    ], $extra));
    $parent = $post(1);
    $reply  = $post(2, ['thread_ts' => $parent->ts]);

    actingAs($this->viewer)->get(route('grp.chat.staff.show', $this->conversation->ulid))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('selected_ulid', $this->conversation->ulid)->where('slack_channel', null));

    actingAs($this->viewer)->get(route('grp.chat.staff.slack.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('selected_ulid', null)->where('slack_channel', null)
            ->where('slack_channels', fn ($channels) => collect($channels)->contains('id', $this->channel->id)));

    actingAs($this->viewer)->get(SearchSlackMessages::messageUrl($parent))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('selected_ulid', null)
            ->where('slack_channel.id', $this->channel->id)
            ->where('slack_channel.last_read_ts', fn ($ts) => is_string($ts))
            ->where('slack_around_ts', $parent->ts)
            ->where('slack_thread_ts', null));

    actingAs($this->viewer)->get(SearchSlackMessages::messageUrl($reply))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.id', $this->channel->id)
            ->where('slack_around_ts', $parent->ts)
            ->where('slack_thread_ts', $parent->ts)
            ->where('slack_reply_ts', $reply->ts));
});

test('anyone in a conversation pins and unpins a message for everyone in it, sees the pins and their count, INI-479', function () {
    Event::fake([\App\Events\StaffMessageSent::class]);
    $first  = $this->conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => "Bay map {$this->s}"]);
    $second = $this->conversation->messages()->create(['user_id' => $this->plain->id, 'body' => 'Night shift rota']);
    $pin    = fn (User $user, \App\Models\Chat\StaffMessage $message, bool $pinned) => actingAs($user)->postJson(route('grp.chat.staff.messages.pin.toggle', $message->id), ['pinned' => $pinned]);

    $pin($this->plain, $first, true)->assertOk()->assertJson(['message_id' => $first->id, 'is_pinned' => true, 'pinned_count' => 1]);
    $pin($this->viewer, $second, true)->assertOk()->assertJsonPath('pinned_count', 2);
    $pin($this->viewer, $second, true)->assertOk()->assertJsonPath('pinned_count', 2);
    expect($first->refresh()->pinned_by_user_id)->toBe($this->plain->id);
    Event::assertDispatched(\App\Events\StaffMessageSent::class, fn ($event) => $event->message->id === $first->id);

    $pins = actingAs($this->viewer)->getJson(route('grp.chat.staff.conversations.pins.index', $this->conversation->ulid))->assertOk()->json('data');
    expect(collect($pins)->pluck('id')->all())->toBe([$second->id, $first->id])
        ->and($pins[0]['is_pinned'])->toBeTrue();
    $listed = collect(actingAs($this->viewer)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $this->conversation->ulid);
    expect($listed['pinned_count'])->toBe(2);

    $pin($this->viewer, $first, false)->assertOk()->assertJson(['is_pinned' => false, 'pinned_count' => 1]);
    expect($first->refresh()->pinned_at)->toBeNull();

    $stranger = User::factory()->create(['group_id' => $this->group->id]);
    $pin($stranger, $second, false)->assertForbidden();
    actingAs($stranger)->getJson(route('grp.chat.staff.conversations.pins.index', $this->conversation->ulid))->assertForbidden();
    $second->delete();
    $pin($this->viewer, $second, true)->assertNotFound();
});

test('the author edits and deletes their own message, keeping the old text and hiding it for everyone, HELP-5179', function () {
    Event::fake([\App\Events\StaffMessageSent::class]);
    \Illuminate\Support\Facades\Queue::fake();
    $mine   = $this->conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => "Bay mpa {$this->s}"]);
    $theirs = $this->conversation->messages()->create(['user_id' => $this->plain->id, 'body' => 'Night shift rota']);
    $voice  = $this->conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => 'Spoken words', 'voice' => ['duration' => 2]]);

    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $mine->id), ['body' => "Bay map {$this->s}"])
        ->assertOk()->assertJsonPath('data.body', "Bay map {$this->s}")->assertJsonPath('data.is_edited', true);
    expect($mine->refresh()->previous_bodies[0]['body'])->toBe("Bay mpa {$this->s}");
    Event::assertDispatched(\App\Events\StaffMessageSent::class, fn ($event) => $event->message->id === $mine->id && $event->event === 'staff-message-updated');

    $code = '<meta name="verification" content="k1b-zy"> in the <head>';
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $theirs->id), ['body' => $code])->assertForbidden();
    $pasted = $this->conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => 'in the']);
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $pasted->id), ['body' => $code])->assertOk()->assertJsonPath('data.body', $code);
    expect($pasted->refresh()->body)->toBe($code);
    $pasted->forceDelete();

    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $mine->id), ['body' => ' '])->assertUnprocessable();
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $theirs->id), ['body' => 'Changed'])->assertForbidden();
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $voice->id), ['body' => 'Changed'])->assertForbidden();
    actingAs($this->viewer)->deleteJson(route('grp.chat.staff.messages.delete', $theirs->id))->assertForbidden();

    $mine->update(['pinned_at' => now(), 'pinned_by_user_id' => $this->plain->id]);
    actingAs($this->viewer)->deleteJson(route('grp.chat.staff.messages.delete', $mine->id))->assertNoContent();
    $deleted = \App\Models\Chat\StaffMessage::withTrashed()->find($mine->id);
    expect($deleted->trashed())->toBeTrue()->and($deleted->pinned_at)->toBeNull()->and($deleted->body)->toBe("Bay map {$this->s}");
    Event::assertDispatched(\App\Events\StaffMessageSent::class, fn ($event) => $event->event === 'staff-message-deleted' && $event->broadcastWith() === ['id' => $mine->id, 'conversation_ulid' => $this->conversation->ulid]);
    actingAs($this->viewer)->deleteJson(route('grp.chat.staff.messages.delete', $mine->id))->assertNotFound();

    $story = $this->conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => 'Big order today']);
    \App\Models\Chat\StaffMessageStory::storeFor($story, ['category' => 'other', 'importance' => 2, 'headline' => 'Big order', 'blurb' => 'Big order today'], \App\Models\Chat\StaffMessageStory::SOURCE_QUICK);
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $story->id), ['body' => 'Small order today'])->assertOk();
    expect(\App\Models\Chat\StaffMessageStory::where('staff_message_id', $story->id)->exists())->toBeFalse();

    $forwarded = $this->conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => 'Their words', 'is_forwarded' => true]);
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $forwarded->id), ['body' => 'My words'])->assertForbidden();
    actingAs($this->viewer)->deleteJson(route('grp.chat.staff.messages.delete', $forwarded->id))->assertNoContent();

    $this->conversation->update(['context_type' => 'StaffTask', 'context_id' => 1]);
    $statusLine = $this->conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => 'Status: done']);
    actingAs($this->viewer)->patchJson(route('grp.chat.staff.messages.update', $statusLine->id), ['body' => 'Status: todo'])->assertForbidden();
    actingAs($this->viewer)->deleteJson(route('grp.chat.staff.messages.delete', $statusLine->id))->assertForbidden();
});

test('people join and leave an open V·Desk, everyone in it gets the new members at once and sees joined and left lines, INI-479', function () {
    Event::fake([\App\Events\StaffConversationMembersChanged::class]);
    $desk = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "Open {$this->s}", 'is_open' => true, 'created_by_user_id' => $this->viewer->id]);
    $desk->addParticipants([$this->viewer->id]);
    $desk->forceFill(['created_at' => now()->subHour()])->saveQuietly();
    DB::table('staff_conversation_participants')->where('staff_conversation_id', $desk->id)->update(['created_at' => now()->subHour()]);
    $desk->messages()->create(['user_id' => $this->viewer->id, 'body' => 'Welcome']);

    actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.join', $desk->ulid))->assertSuccessful();
    Event::assertDispatched(\App\Events\StaffConversationMembersChanged::class, fn ($event) => $event->conversation->is($desk) && $event->user->is($this->plain));
    $events = fn () => collect(actingAs($this->viewer)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $desk->ulid)['member_events'];
    expect(collect($events())->map(fn (array $event) => [$event['user_id'], $event['kind']])->all())->toBe([[$this->plain->id, 'joined']]);

    actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.leave', $desk->ulid))->assertOk();
    expect($desk->isActiveParticipant($this->plain))->toBeFalse()
        ->and(collect($events())->pluck('kind')->all())->toBe(['joined', 'left']);
    actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.leave', $desk->ulid))->assertForbidden();

    $payload = (new \App\Events\StaffConversationMembersChanged($desk, $this->plain))->broadcastWith();
    expect(collect($payload['participants'])->pluck('id')->all())->toBe([$this->viewer->id])
        ->and(collect((new \App\Events\StaffConversationMembersChanged($desk, $this->plain))->broadcastOn())->map->name->sort()->values()->all())
        ->toBe(collect(['private-grp.personal.'.$this->viewer->id, 'private-grp.personal.'.$this->plain->id])->sort()->values()->all());

    $inviteOnly = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "Closed {$this->s}", 'is_open' => false]);
    $inviteOnly->addParticipants([$this->viewer->id, $this->plain->id]);
    actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.leave', $inviteOnly->ulid))->assertSuccessful();
    expect($inviteOnly->isActiveParticipant($this->plain))->toBeFalse();
    actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.leave', $this->conversation->ulid))->assertForbidden();
});

test('a group without a name and a V·Ops chat can be left for good, the Alerts feed and a task that is yours cannot, and every app is told so (verba-platforms.md L20)', function () {
    $listed  = fn (User $user) => collect(actingAs($user)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->keyBy('ulid');
    $leave   = fn (\App\Models\Chat\StaffConversation $chat) => actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.leave', $chat->ulid));
    $chatOf  = function (array $attributes) {
        $chat = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'last_message_at' => now(), 'created_by_user_id' => $this->viewer->id, ...$attributes]);
        $chat->addParticipants([$this->viewer->id, $this->plain->id]);

        return $chat;
    };
    $group = $chatOf([]);
    $ops   = $chatOf(['name' => "OPS{$this->s}", 'context_type' => 'Order', 'context_id' => 999999]);
    $team  = $chatOf(['name' => "Team {$this->s}", 'team_job_position_codes' => []]);

    expect($listed($this->plain)[$group->ulid]['can_leave'])->toBeTrue()
        ->and($listed($this->plain)[$ops->ulid]['can_leave'])->toBeTrue()
        ->and($listed($this->plain)[$team->ulid]['can_leave'])->toBeTrue();

    foreach ([$group, $ops] as $chat) {
        $leave($chat)->assertOk();
        expect($chat->isActiveParticipant($this->plain))->toBeFalse();
        actingAs($this->viewer)->postJson(route('grp.chat.staff.conversations.messages.store', $chat->ulid), ['body' => 'After'])->assertSuccessful();
        expect($listed($this->plain)->has($chat->ulid))->toBeFalse()
            ->and($listed($this->viewer)->has($chat->ulid))->toBeTrue();
        actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.read', $chat->ulid))->assertOk();
        actingAs($this->plain)->postJson(route('grp.chat.staff.conversations.unread', $chat->ulid))->assertOk();
        expect($listed($this->plain)->has($chat->ulid))->toBeFalse();
    }
    actingAs($this->viewer)->postJson(route('grp.chat.staff.conversations.archive', $team->ulid))->assertUnprocessable();
    $ops->addParticipants([$this->plain->id]);
    expect($listed($this->plain)->has($ops->ulid))->toBeTrue();

    $task = new \App\Models\Tasks\StaffTask(['requester_id' => $this->viewer->id, 'assignee_id' => $this->plain->id]);
    $task->setRelation('collaborators', collect());
    $mine = new \App\Models\Chat\StaffConversation(['type' => 'group', 'context_type' => 'StaffTask']);
    $mine->setRelation('context', $task);
    expect($mine->mayBeLeftBy($this->plain))->toBeFalse()->and($mine->mayBeLeftBy($this->viewer))->toBeFalse();

    $feed = new \App\Models\Chat\StaffConversation(['type' => 'group', 'name' => 'Alerts', 'team_job_position_codes' => []]);
    expect($feed->mayBeLeftBy($this->plain))->toBeTrue();
    $feed->is_alerts_feed = true;
    expect($feed->mayBeLeftBy($this->plain))->toBeFalse();
});

test('Verba text v1 becomes the same nodes as Slack text: markers, code, quotes, nested lists, links and no HTML, per .ai/rules/verba-text.md', function () {
    $parse = fn (string $text) => \App\Actions\Chat\Staff\Text\ParseVerbaText::make()->nodes($text);

    expect($parse('*bold* _italic_ ~strike~ `*not bold*` snake_case_name 2*3*4'))->toBe([['type' => 'paragraph', 'children' => [
        ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'bold']]],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'italic', 'children' => [['type' => 'text', 'text' => 'italic']]],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'strike', 'children' => [['type' => 'text', 'text' => 'strike']]],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'code', 'text' => '*not bold*'],
        ['type' => 'text', 'text' => ' snake_case_name 2*3*4'],
    ]]]);

    expect($parse("before\n```\n*kept* <b>\n```\n> quoted *line*\n> second\nafter"))->toBe([
        ['type' => 'paragraph', 'children' => [['type' => 'text', 'text' => 'before']]],
        ['type' => 'pre', 'text' => '*kept* <b>'],
        ['type' => 'quote', 'children' => [['type' => 'paragraph', 'children' => [
            ['type' => 'text', 'text' => 'quoted '],
            ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'line']]],
            ['type' => 'br'],
            ['type' => 'text', 'text' => 'second'],
        ]]]],
        ['type' => 'paragraph', 'children' => [['type' => 'text', 'text' => 'after']]],
    ]);

    expect($parse("• one\n    3. deep\n    4. deeper\n- two\n* three"))->toBe([['type' => 'list', 'ordered' => false, 'start' => 1, 'items' => [
        [['type' => 'text', 'text' => 'one'], ['type' => 'list', 'ordered' => true, 'start' => 3, 'items' => [
            [['type' => 'text', 'text' => 'deep']],
            [['type' => 'text', 'text' => 'deeper']],
        ]]],
        [['type' => 'text', 'text' => 'two']],
        [['type' => 'text', 'text' => 'three']],
    ]]]);

    expect($parse('See https://en.wikipedia.org/wiki/Tea_(drink). Or [the shop](https://aw.example/shop_now), not [bad](javascript:alert(1)) & a<b <i>x</i>'))->toBe([['type' => 'paragraph', 'children' => [
        ['type' => 'text', 'text' => 'See '],
        ['type' => 'link', 'url' => 'https://en.wikipedia.org/wiki/Tea_(drink)', 'text' => 'https://en.wikipedia.org/wiki/Tea_(drink)'],
        ['type' => 'text', 'text' => '. Or '],
        ['type' => 'link', 'url' => 'https://aw.example/shop_now', 'text' => 'the shop'],
        ['type' => 'text', 'text' => ', not [bad](javascript:alert(1)) & a<b <i>x</i>'],
    ]]]);

    expect($parse('*see https://aw.example/a_b_c*'))->toBe([['type' => 'paragraph', 'children' => [
        ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'see '], ['type' => 'link', 'url' => 'https://aw.example/a_b_c', 'text' => 'https://aw.example/a_b_c']]],
    ]]]);
});

test('Verba text v1 mentions are ids shown by chat name; conversations are named only to people who may open them; emoji resolve or stay as typed', function () {
    $this->viewer->update(['nickname' => "Vee{$this->s}"]);
    $hidden = StoreStaffConversation::run($this->plain, ['user_ids' => [$this->user->id]]);
    $unknown = 'no_such_emoji_'.strtolower($this->s);
    $parse  = fn (string $text, ?User $viewer = null) => \App\Actions\Chat\Staff\Text\ParseVerbaText::make()->nodes($text, viewer: $viewer);

    $nodes = $parse("Hi <@{$this->viewer->id}> and <@999999999>, <@here>! <#{$this->conversation->ulid}> <#{$hidden->ulid}> :speech_balloon: :{$unknown}:", $this->viewer)[0]['children'];

    expect($nodes[1])->toBe(['type' => 'user', 'id' => null, 'user_id' => $this->viewer->id, 'name' => "Vee{$this->s}"])
        ->and($nodes[3])->toBe(['type' => 'user', 'id' => null, 'user_id' => 999999999, 'name' => null])
        ->and($nodes[5])->toBe(['type' => 'broadcast', 'range' => 'here'])
        ->and($nodes[7])->toMatchArray(['type' => 'channel', 'id' => $this->conversation->ulid])
        ->and($nodes[7])->not->toHaveKey('is_private')
        ->and($nodes[9])->toBe(['type' => 'channel', 'id' => $hidden->ulid, 'name' => null, 'is_private' => true])
        ->and($nodes[11])->toMatchArray(['type' => 'emoji', 'name' => 'speech_balloon', 'unicode' => '💬'])
        ->and($nodes[13])->toBe(['type' => 'text', 'text' => ":{$unknown}:"])
        ->and(\App\Actions\Chat\Staff\Text\ParseVerbaText::plainText($parse("*Hi* <@{$this->viewer->id}>\n• one\n• two")))->toBe("Hi @Vee{$this->s}\n• one\n• two");
});

test('Bodies saved before Verba text v1 read their @handles against their own mentions only, a page at a time', function () {
    $this->viewer->update(['nickname' => "vee{$this->s}"]);
    $this->plain->update(['nickname' => null]);
    $message = fn (int $id, string $body, array $mentions) => (new \App\Models\Chat\StaffMessage())->forceFill(['id' => $id, 'body' => $body, 'mentions' => $mentions]);

    $queries = queriesWhile(function () use ($message, &$nodes) {
        $nodes = \App\Actions\Chat\Staff\Text\ParseVerbaText::make()->handle([
            $message(1, "Ask @vee{$this->s}. and @{$this->plain->username}", [$this->viewer->id]),
            $message(2, "Ask @vee{$this->s} too", [$this->plain->id]),
            $message(3, '**Markdown** @nobody', []),
        ]);
    });

    expect($nodes[1][0]['children'])->toBe([
        ['type' => 'text', 'text' => 'Ask '],
        ['type' => 'user', 'id' => null, 'user_id' => $this->viewer->id, 'name' => "vee{$this->s}"],
        ['type' => 'text', 'text' => '.'],
        ['type' => 'text', 'text' => ' and '],
        ['type' => 'text', 'text' => '@'.$this->plain->username],
    ])
        ->and($nodes[2][0]['children'][1])->toBe(['type' => 'text', 'text' => "@vee{$this->s}"])
        ->and($nodes[3][0]['children'])->toBe([['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'Markdown']]], ['type' => 'text', 'text' => ' @nobody']])
        ->and(count($queries))->toBe(1);
});

test('Verba text is read like Slack text for Markdown too: headings, divider lines, **bold**, __bold__, ~~strike~~ and + bullets (HELP-5305)', function () {
    expect(\App\Actions\Chat\Staff\Text\ParseVerbaText::make()->nodes("## Plan ##\n**Ship** __today__, ~~not~~ *now*\n---\n+ one\n- two"))->toBe([
        ['type' => 'header', 'children' => [['type' => 'text', 'text' => 'Plan']]],
        ['type' => 'paragraph', 'children' => [
            ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'Ship']]],
            ['type' => 'text', 'text' => ' '],
            ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'today']]],
            ['type' => 'text', 'text' => ', '],
            ['type' => 'strike', 'children' => [['type' => 'text', 'text' => 'not']]],
            ['type' => 'text', 'text' => ' '],
            ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'now']]],
        ]],
        ['type' => 'divider'],
        ['type' => 'list', 'ordered' => false, 'start' => 1, 'items' => [[['type' => 'text', 'text' => 'one']], [['type' => 'text', 'text' => 'two']]]],
    ]);
});
