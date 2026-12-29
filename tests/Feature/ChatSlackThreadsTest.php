<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Json\GetSlackChannelFilesAndLinks;
use App\Actions\Chat\Staff\Slack\FormatSlackMessages;
use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelBookmark;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackMessageReaction;
use App\Models\Chat\SlackMessageVersion;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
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

    $this->s       = Str::upper(Str::random(6));
    $group         = $this->organisation->group;
    $newUser       = fn () => User::factory()->create(['group_id' => $group->id, 'language_id' => $this->user->language_id]);
    $this->viewer  = $newUser();
    $this->stranger = $newUser();
    SlackUser::create(['slack_id' => "UVIEW{$this->s}", 'user_id' => $this->viewer->id, 'email' => $this->viewer->email, 'real_name' => 'Viewer Person']);
    SlackUser::create(['slack_id' => "UANN{$this->s}", 'real_name' => 'Ann Author']);
    SlackUser::create(['slack_id' => "UBOB{$this->s}", 'real_name' => 'Bob Builder']);

    $this->channel = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CTHR{$this->s}", 'name' => "threads-{$this->s}", 'is_member' => true]);
    $this->hidden  = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CTHRIGN{$this->s}", 'name' => "ignored-{$this->s}", 'is_ignored' => true]);

    $start       = now()->subDays(2)->startOfMinute();
    $this->ts    = fn (int $i) => sprintf('%d.%06d', $start->timestamp + $i * 60, $i);
    $this->store = fn (int $i, string $text, array $attributes = [], ?SlackChannel $channel = null) => SlackMessage::create(array_merge([
        'slack_channel_id' => ($channel ?? $this->channel)->id,
        'ts'               => ($this->ts)($i),
        'slack_user_id'    => "UANN{$this->s}",
        'text'             => $text,
        'sent_at'          => $start->copy()->addMinutes($i),
        'data'             => [],
    ], $attributes));
    $this->text = fn (array $row) => trim(FormatSlackMessages::plainText($row['nodes']));
});

function slackStreamPage(User $viewer, array $parameters): array
{
    $page = null;
    actingAs($viewer)->get(route('grp.chat.staff.slack.show', $parameters))->assertOk()
        ->assertInertia(function (AssertableInertia $inertia) use (&$page) {
            $inertia->loadDeferredProps(function (AssertableInertia $reload) use (&$page) {
                $page = $reload->toArray()['props']['slack_messages'];
            });
        });

    return $page;
}

test('Slack threads: reply count and repliers counted from our rows, the thread in order and paged, a broadcast reply in the stream, a deleted parent kept readable, access refused, INI-434', function () {
    $ts    = $this->ts;
    $store = $this->store;

    $store(1, 'Question for everyone', ['thread_ts' => $ts(1), 'data' => ['reply_count' => 99]]);
    $store(2, 'First answer', ['thread_ts' => $ts(1), 'slack_user_id' => "UBOB{$this->s}"]);
    $store(3, 'Second answer', ['thread_ts' => $ts(1), 'slack_user_id' => "UVIEW{$this->s}"]);
    $store(4, 'Shared with the channel', ['thread_ts' => $ts(1), 'subtype' => 'thread_broadcast']);
    $store(5, 'Deleted reply', ['thread_ts' => $ts(1)])->delete();
    $store(10, 'Gone question', ['thread_ts' => $ts(10)])->delete();
    $store(11, 'Answer to a gone question', ['thread_ts' => $ts(10)]);
    $store(12, 'Deleted without replies')->delete();

    $page   = slackStreamPage($this->viewer, ['slackChannel' => $this->channel->id]);
    $byText = collect($page['data'])->keyBy(fn (array $row) => ($this->text)($row));

    expect(array_keys($byText->all()))->toBe(['', 'Shared with the channel', 'Question for everyone'])
        ->and($byText['Question for everyone']['reply_count'])->toBe(3)
        ->and($byText['Question for everyone']['latest_reply_at'])->not->toBeNull()
        ->and(collect($byText['Question for everyone']['reply_users'])->pluck('name')->all())->toBe(['Ann Author', $this->viewer->chatName(), 'Bob Builder'])
        ->and($byText['Shared with the channel']['is_broadcast'])->toBeTrue()
        ->and($byText['Shared with the channel']['thread_ts'])->toBe($ts(1))
        ->and($byText['']['is_deleted'])->toBeTrue()
        ->and($byText['']['author']['name'])->toBeNull()
        ->and($byText['']['reply_count'])->toBe(1)
        ->and(json_encode($page))->not->toContain('Gone question')->not->toContain('Deleted without replies');

    $thread = actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.thread', ['slackChannel' => $this->channel->id, 'ts' => $ts(1)]))->assertOk()->json();
    expect(($this->text)($thread['parent']))->toBe('Question for everyone')
        ->and(array_map($this->text, $thread['replies']))->toBe(['First answer', 'Second answer', 'Shared with the channel'])
        ->and($thread['replies'][2]['is_broadcast'])->toBeTrue()
        ->and($thread['next_cursor'])->toBeNull();

    $gone = actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.thread', ['slackChannel' => $this->channel->id, 'ts' => $ts(10)]))->assertOk()->json();
    expect($gone['parent']['is_deleted'])->toBeTrue()
        ->and($gone['parent']['nodes'])->toBe([])
        ->and(json_encode($gone))->not->toContain('Gone question')
        ->and(array_map($this->text, $gone['replies']))->toBe(['Answer to a gone question']);

    $onlyDeleted = SlackMessage::withTrashed()->where('slack_channel_id', $this->channel->id)->where('ts', $ts(10))->with(GetSlackChannelMessages::relations())->get(GetSlackChannelMessages::COLUMNS);
    expect(GetSlackChannelMessages::make()->rows($this->channel, $onlyDeleted, $this->viewer)[0])->toMatchArray(['is_deleted' => true, 'reply_count' => 1]);

    for ($i = 20; $i < 23; $i++) {
        $store($i, "Long $i", ['thread_ts' => $ts(10)]);
    }
    $first = \App\Actions\Chat\Staff\Json\GetSlackThread::make()->handle($this->channel, $ts(10), 2);
    expect(array_map($this->text, $first['replies']))->toBe(['Answer to a gone question', 'Long 20'])
        ->and($first['next_cursor'])->not->toBeNull();
    $second = actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.thread', ['slackChannel' => $this->channel->id, 'ts' => $ts(10), 'cursor' => $first['next_cursor']]))->assertOk()->json();
    expect($second['parent'])->toBeNull()
        ->and(array_map($this->text, $second['replies']))->toBe(['Long 21', 'Long 22']);

    actingAs($this->viewer)->get(route('grp.chat.staff.slack.show', ['slackChannel' => $this->channel->id, 'around' => $ts(1), 'thread' => $ts(1), 'reply' => $ts(3)]))->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('slack_thread_ts', $ts(1))->where('slack_around_ts', $ts(1))->where('slack_reply_ts', $ts(3)));
    actingAs($this->viewer)->get(route('grp.chat.staff.slack.show', ['slackChannel' => $this->channel->id, 'thread' => '<script>', 'reply' => 'javascript:x']))->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('slack_thread_ts', null)->where('slack_reply_ts', null));

    actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.thread', ['slackChannel' => $this->channel->id, 'ts' => $ts(2)]))->assertNotFound();
    actingAs($this->stranger)->getJson(route('grp.chat.staff.slack.thread', ['slackChannel' => $this->channel->id, 'ts' => $ts(1)]))->assertForbidden();
    ($this->store)(1, 'Hidden thread', ['thread_ts' => $ts(1)], $this->hidden);
    actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.thread', ['slackChannel' => $this->hidden->id, 'ts' => $ts(1)]))->assertForbidden();
});

test('Slack pins, bookmarks and reactions: the pinned list, jump to a message returns the page around it, unsafe bookmark links are not linked, reactions in first-added order with the viewer\'s own marked, INI-438', function () {
    $ts    = $this->ts;
    $store = $this->store;
    for ($i = 1; $i <= 40; $i++) {
        $store($i, "Message $i");
    }
    SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(5))->update(['pinned_at' => now()->subHour(), 'pinned_by_slack_user_id' => "UBOB{$this->s}"]);
    SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(30))->update(['pinned_at' => now(), 'pinned_by_slack_user_id' => "UBOB{$this->s}"]);
    $store(41, 'Pinned reply', ['thread_ts' => $ts(40), 'pinned_at' => now()->subDay()]);
    $store(42, 'Pinned but deleted', ['pinned_at' => now()])->delete();

    $pins = actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.pins', $this->channel->id))->assertOk()->json();
    expect(array_map($this->text, $pins))->toBe(['Message 30', 'Message 5', 'Pinned reply'])
        ->and($pins[2]['thread_ts'])->toBe($ts(40));

    $around = GetSlackChannelMessages::make()->handle($this->channel, 20, $ts(5));
    $texts  = array_map($this->text, $around->items());
    expect($texts)->toContain('Message 5')
        ->and($texts[0])->toBe('Message 14')
        ->and(end($texts))->toBe('Message 1')
        ->and($around->previousCursor())->not->toBeNull();

    $page = slackStreamPage($this->viewer, ['slackChannel' => $this->channel->id, 'around' => $ts(5)]);
    expect(array_map($this->text, $page['data']))->toContain('Message 5')->not->toContain('Message 40');

    SlackChannelBookmark::create(['slack_channel_id' => $this->channel->id, 'slack_id' => "Bk1{$this->s}", 'title' => 'Handbook', 'link' => 'https://example.com/handbook', 'emoji' => ':tada:', 'position' => '1']);
    SlackChannelBookmark::create(['slack_channel_id' => $this->channel->id, 'slack_id' => "Bk2{$this->s}", 'title' => 'Bad', 'link' => 'javascript:alert(1)', 'position' => '2']);
    SlackChannelBookmark::create(['slack_channel_id' => $this->channel->id, 'slack_id' => "Bk3{$this->s}", 'title' => 'Removed', 'link' => 'https://example.com/old', 'position' => '0', 'removed_in_slack_at' => now()]);

    actingAs($this->viewer)->get(route('grp.chat.staff.slack.show', $this->channel->id))->assertOk()
        ->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('slack_channel.pinned_count', 3)
            ->where('slack_channel.bookmarks', [
                ['id' => SlackChannelBookmark::where('slack_id', "Bk1{$this->s}")->value('id'), 'title' => 'Handbook', 'url' => 'https://example.com/handbook', 'emoji_name' => 'tada', 'emoji' => ['unicode' => '🎉']],
                ['id' => SlackChannelBookmark::where('slack_id', "Bk2{$this->s}")->value('id'), 'title' => 'Bad', 'url' => null, 'emoji_name' => null, 'emoji' => null],
            ]));

    $reacted = SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $ts(40))->sole();
    SlackMessageReaction::create(['slack_message_id' => $reacted->id, 'slack_user_id' => "UBOB{$this->s}", 'name' => 'tada']);
    SlackMessageReaction::create(['slack_message_id' => $reacted->id, 'slack_user_id' => "UANN{$this->s}", 'name' => '+1']);
    SlackMessageReaction::create(['slack_message_id' => $reacted->id, 'slack_user_id' => "UVIEW{$this->s}", 'name' => '+1']);
    $newest = slackStreamPage($this->viewer, ['slackChannel' => $this->channel->id])['data'][0];
    expect(collect($newest['reactions'])->map(fn ($r) => [$r['name'], $r['count'], $r['people']])->all())->toBe([
        ['tada', 1, ['Bob Builder']],
        ['+1', 2, ['Ann Author', $this->viewer->chatName()]],
    ])->and($newest['my_reactions'])->toBe(['+1']);

    actingAs($this->stranger)->getJson(route('grp.chat.staff.slack.pins', $this->channel->id))->assertForbidden();
    actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.pins', $this->hidden->id))->assertForbidden();
});

test('Slack message versions: earlier wordings newest first for a visible channel, 404 for a channel the person cannot see, empty for an unedited message, INI-449', function () {
    $ts      = $this->ts;
    $edited  = ($this->store)(1, 'third wording', ['edited_at' => now()]);
    ($this->store)(2, 'never edited');
    SlackMessageVersion::create(['slack_message_id' => $edited->id, 'text' => 'first wording', 'data' => [], 'replaced_at' => now()->subHours(2)]);
    SlackMessageVersion::create(['slack_message_id' => $edited->id, 'text' => 'second wording', 'data' => [], 'replaced_at' => now()->subHour()]);

    $url = fn (SlackChannel $channel, string $at) => route('grp.chat.staff.slack.versions', ['slackChannel' => $channel->id, 'ts' => $at]);

    $versions = actingAs($this->viewer)->getJson($url($this->channel, $ts(1)))->assertOk()->json('versions');
    expect(array_map($this->text, $versions))->toBe(['second wording', 'first wording']);

    actingAs($this->viewer)->getJson($url($this->channel, $ts(2)))->assertOk()->assertJson(['versions' => []]);
    actingAs($this->viewer)->getJson($url($this->channel, $ts(9)))->assertNotFound();
    actingAs($this->stranger)->getJson($url($this->channel, $ts(1)))->assertNotFound();

    $hiddenMessage = ($this->store)(3, 'hidden', ['edited_at' => now()], $this->hidden);
    SlackMessageVersion::create(['slack_message_id' => $hiddenMessage->id, 'text' => 'old hidden', 'data' => [], 'replaced_at' => now()]);
    actingAs($this->viewer)->getJson($url($this->hidden, $ts(3)))->assertNotFound();

    $row = collect(slackStreamPage($this->viewer, ['slackChannel' => $this->channel->id])['data'])->firstWhere('ts', $ts(1));
    expect($row['versions_url'])->toBe($url($this->channel, $ts(1)));
});

test('Slack files and links: files, media and web links of a visible channel, thread replies included, filtered, searched, sorted and paged', function () {
    $store = $this->store;
    $file  = fn (string $id, string $name, string $mime) => ['id' => $id, 'name' => $name, 'mimetype' => $mime];

    $store(1, 'Price list attached', ['data' => ['files' => [$file("FXL{$this->s}", 'aroma-prices.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]]]);
    $store(2, 'Read the spec <https://example.com/spec|Spec doc> and <mailto:ann@example.com|Ann>');
    $store(3, 'No links or files here');
    $store(4, 'Photo of the shelf', ['data' => ['files' => [$file("FPNG{$this->s}", 'shelf.png', 'image/png')]]]);
    $store(5, 'Parent');
    $store(6, 'See <https://example.com/thread>', ['thread_ts' => ($this->ts)(5)]);
    $store(7, '<https://example.com/gone>')->delete();
    $store(8, '<https://example.com/hidden>', [], $this->hidden);

    $url  = fn (array $query = []) => route('grp.chat.staff.slack.files-links', ['slackChannel' => $this->channel->id] + $query);
    $keys = fn (array $items) => array_map(fn (array $item) => $item['kind'].':'.($item['file']['name'] ?? $item['link']['url']), $items);

    $all = actingAs($this->viewer)->getJson($url())->assertOk()->json();
    expect($keys($all['items']))->toBe(['link:https://example.com/thread', 'media:shelf.png', 'link:https://example.com/spec', 'file:aroma-prices.xlsx'])
        ->and($all['next_cursor'])->toBeNull()
        ->and($all['items'][0]['thread_ts'])->toBe(($this->ts)(5))
        ->and($all['items'][2]['link']['text'])->toBe('Spec doc')
        ->and($all['items'][3]['shared_by'])->toBe('Ann Author');

    expect($keys(actingAs($this->viewer)->getJson($url(['kind' => 'files']))->json('items')))->toBe(['file:aroma-prices.xlsx'])
        ->and($keys(actingAs($this->viewer)->getJson($url(['kind' => 'media']))->json('items')))->toBe(['media:shelf.png'])
        ->and($keys(actingAs($this->viewer)->getJson($url(['kind' => 'links', 'sort' => 'oldest']))->json('items')))->toBe(['link:https://example.com/spec', 'link:https://example.com/thread'])
        ->and($keys(actingAs($this->viewer)->getJson($url(['q' => 'AROMA']))->json('items')))->toBe(['file:aroma-prices.xlsx']);

    foreach (range(10, 10 + GetSlackChannelFilesAndLinks::PER_PAGE) as $i) {
        $store($i, "Link {$i} <https://example.com/{$i}>");
    }
    $first = actingAs($this->viewer)->getJson($url(['kind' => 'links']))->json();
    $rest  = actingAs($this->viewer)->getJson($url(['kind' => 'links', 'cursor' => $first['next_cursor']]))->json();
    expect($first['next_cursor'])->not->toBeNull()
        ->and(count($first['items']) + count($rest['items']))->toBe(GetSlackChannelFilesAndLinks::PER_PAGE + 3)
        ->and($rest['next_cursor'])->toBeNull();

    actingAs($this->viewer)->getJson($url(['kind' => 'everything']))->assertUnprocessable();
    actingAs($this->stranger)->getJson($url())->assertForbidden();
    actingAs($this->viewer)->getJson(route('grp.chat.staff.slack.files-links', $this->hidden->id))->assertForbidden();
});

test('a Verba voice message in Slack is ticked once per listener who may read the channel, never by a stranger or for other messages, and only voice-message files get the player, INI-605', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\SlackChannelMessageChanged::class]);
    $file  = fn (string $id, string $name, string $mime) => ['id' => $id, 'name' => $name, 'mimetype' => $mime];
    $voice = ($this->store)(1, '🎤 Pick the blue boxes first', ['data' => ['files' => [$file("FVOX{$this->s}", 'voice-message-2026-11-29-104100.webm', 'audio/webm')]]]);
    $other = ($this->store)(2, 'Meeting audio', ['data' => ['files' => [$file("FMP3{$this->s}", 'meeting.mp3', 'audio/mpeg')]]]);
    $listen = fn (SlackMessage $message, User $as) => actingAs($as)->post(route('grp.chat.staff.slack.voice.listened', ['slackMessage' => $message->id]));

    $listen($voice, $this->viewer)->assertNoContent();
    $listen($voice, $this->viewer)->assertNoContent();
    $listen($voice, $this->stranger)->assertNotFound();
    $listen($other, $this->viewer)->assertNotFound();

    expect(\App\Models\Chat\SlackVoiceListen::where('slack_message_id', $voice->id)->pluck('user_id')->all())->toBe([$this->viewer->id]);
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\SlackChannelMessageChanged::class, 1);

    $messages = SlackMessage::whereIn('id', [$voice->id, $other->id])->with(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::relations())->orderBy('id')->get(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::COLUMNS);
    $rows     = \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::make()->rows($this->channel, $messages, $this->viewer);
    expect($rows[0]['voice_listened_by'])->toBe([$this->viewer->id])
        ->and($rows[0]['files'][0]['audio_type'])->toBe('audio/webm')
        ->and($rows[1]['voice_listened_by'])->toBe([])
        ->and($rows[1]['files'][0]['audio_type'])->toBeNull()
        ->and(array_map(SlackMessage::isVoiceFileName(...), ['voice-message.webm', 'voice-note-20261221-0900.m4a', 'voice-message-2026-12-21-090000.webm', 'voice-messages.webm', 'my-voice-message-1.webm', 'voice-note.pdf']))->toBe([true, true, true, false, false, false]);
});

test('a conversation links one Slack channel and its messages keep their Slack ts and an author who is not an aiku user, INI-479', function () {
    $conversation = \App\Models\Chat\StaffConversation::create(['group_id' => $this->channel->group_id, 'type' => 'group', 'name' => "linked-{$this->s}", 'slack_channel_id' => $this->channel->id]);
    expect($conversation->slackChannel->is($this->channel))->toBeTrue();

    $fromSlack = $conversation->messages()->create(['slack_ts' => ($this->ts)(1), 'slack_user_id' => "UANN{$this->s}", 'body' => 'from Slack']);
    expect($fromSlack->fresh()->user_id)->toBeNull()
        ->and($conversation->messages()->create(['user_id' => $this->viewer->id, 'slack_ts' => ($this->ts)(2), 'body' => 'from aiku, sent to Slack'])->user->is($this->viewer))->toBeTrue()
        ->and($conversation->messages()->create(['user_id' => $this->viewer->id, 'body' => 'aiku only'])->slack_ts)->toBeNull();

    $other = \App\Models\Chat\StaffConversation::create(['group_id' => $this->channel->group_id, 'type' => 'group', 'name' => "other-{$this->s}"]);
    $other->messages()->create(['slack_ts' => ($this->ts)(1), 'slack_user_id' => "UANN{$this->s}", 'body' => 'same ts, other conversation']);

    $refused = fn (callable $write) => expect(fn () => \Illuminate\Support\Facades\DB::transaction($write))->toThrow(\Illuminate\Database\QueryException::class);
    $refused(fn () => $conversation->messages()->create(['slack_ts' => ($this->ts)(1), 'slack_user_id' => "UBOB{$this->s}", 'body' => 'copied twice']));
    $refused(fn () => $conversation->messages()->create(['body' => 'nobody wrote this']));
    $refused(fn () => \App\Models\Chat\StaffConversation::create(['group_id' => $this->channel->group_id, 'type' => 'group', 'name' => "second-{$this->s}", 'slack_channel_id' => $this->channel->id]));
});
