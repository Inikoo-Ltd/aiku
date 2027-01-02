<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Json\SearchSlackMessages;
use App\Actions\Chat\Staff\Slack\FormatSlackMessages;
use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Actions\Chat\Staff\Slack\CopySlackMessageFile;
use App\Actions\Chat\Staff\Slack\Write\SendSlackMessage;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile;
use App\Events\BroadcastPersonalNotification;
use App\Events\SlackChannelMessageChanged;
use App\Mcp\Servers\AikuServer;
use App\Mcp\Tools\VerbaChannelSettingsTool;
use App\Mcp\Tools\VerbaPreferencesTool;
use App\Mcp\Tools\VerbaSendTool;
use App\Mcp\Tools\VerbaTool;
use App\Actions\Chat\Staff\UI\ShowStaffSlackChannels;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\SlackFile;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use App\Notifications\SlackMentionNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    Event::fake([SlackChannelMessageChanged::class, BroadcastPersonalNotification::class]);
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
    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);

    $this->s       = Str::upper(Str::random(6));
    $newUser       = fn (array $attributes = []) => User::factory()->create(array_merge(['group_id' => $this->group->id, 'language_id' => $this->user->language_id], $attributes));
    $this->writer  = $newUser();
    $this->writer->assignRole('help-desk-clerk');
    $this->reader  = $newUser();
    $this->bob     = $newUser(['settings' => ['notifications' => ['slack_mention' => ['browser']]]]);
    SlackUser::create(['slack_id' => "UWRITE{$this->s}", 'user_id' => $this->writer->id, 'email' => $this->writer->email, 'real_name' => 'Writer Person']);
    SlackUser::create(['slack_id' => "UREAD{$this->s}", 'user_id' => $this->reader->id, 'email' => $this->reader->email, 'real_name' => 'Reader Person']);
    SlackUser::create(['slack_id' => "UBOB{$this->s}", 'user_id' => $this->bob->id, 'email' => $this->bob->email, 'real_name' => 'Bob Person']);
    $this->token = 'xoxp-test-'.$this->s;
    SlackConnection::create(['user_id' => $this->writer->id, 'slack_user_id' => "UWRITE{$this->s}", 'team_id' => 'T1', 'token' => $this->token, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);

    $channel        = fn (string $key, array $attributes = []) => SlackChannel::create(array_merge(['group_id' => $this->group->id, 'slack_id' => "C$key{$this->s}", 'name' => strtolower($key)."-{$this->s}", 'is_member' => true], $attributes));
    $this->general  = $channel('GENERAL');
    $this->archived = $channel('ARCHIVED', ['is_archived' => true]);
    $this->ignored  = $channel('IGNORED', ['is_ignored' => true]);
    $this->private  = $channel('PRIVATE', ['is_public' => false]);
    $this->gone     = $channel('GONE', ['deleted_in_slack_at' => now()]);

    $this->nextTs      = 0;
    $this->slackAnswer = null;
    Http::preventStrayRequests();
    Http::fake(['slack.com/api/chat.postMessage' => function (Request $request) {
        if ($this->slackAnswer instanceof Closure) {
            return ($this->slackAnswer)($request);
        }
        if ($this->slackAnswer) {
            return Http::response($this->slackAnswer);
        }
        $ts      = sprintf('%d.%06d', now()->timestamp, ++$this->nextTs);
        $message = array_filter(['type' => 'message', 'user' => "UWRITE{$this->s}", 'text' => $request['text'], 'ts' => $ts, 'thread_ts' => $request['thread_ts'] ?? null]);

        return Http::response(['ok' => true, 'channel' => $request['channel'], 'ts' => $ts, 'message' => $message]);
    }]);
    $this->slack = function (array|Closure|null $answer = null) {
        $this->slackAnswer = $answer;
    };
    $this->send = fn (SlackChannel $channel, string $text, ?string $threadTs = null, ?string $key = null, ?User $as = null) => actingAs($as ?? $this->writer)
        ->postJson(route('grp.chat.staff.slack.messages.store', ['slackChannel' => $channel->id]), array_filter(['text' => $text, 'thread_ts' => $threadTs, 'idempotency_key' => $key ?? Str::uuid()->toString()]));
    $this->posts    = fn () => Http::recorded(fn (Request $request) => str_contains($request->url(), 'chat.postMessage'));
    $this->messages = fn (SlackChannel $channel) => SlackMessage::withTrashed()->where('slack_channel_id', $channel->id)->orderBy('ts')->get();
    $this->kinds    = fn () => Event::dispatched(SlackChannelMessageChanged::class)->map(fn (array $args) => $args[0]->kind.':'.$args[0]->message->ts)->values()->all();
});

test('a message is posted with the person own token, stored at once as that person from Slack\'s real answer and announced once; the echo event changes nothing and rings no one again, INI-454', function () {
    ($this->slack)(function (Request $request) {
        $ts = sprintf('%d.%06d', now()->timestamp, 700001);

        return Http::response([
            'ok'      => true,
            'channel' => $request['channel'],
            'ts'      => $ts,
            'message' => [
                'user'        => "UWRITE{$this->s}",
                'type'        => 'message',
                'ts'          => $ts,
                'bot_id'      => 'B0AIKU',
                'app_id'      => 'A0AIKU',
                'text'        => "Hi <@UBOB{$this->s}>, the *blue* pallets are in &amp; ready",
                'team'        => 'T1',
                'bot_profile' => ['id' => 'B0AIKU', 'app_id' => 'A0AIKU', 'name' => 'aiku', 'deleted' => false, 'team_id' => 'T1'],
                'blocks'      => [['type' => 'rich_text', 'block_id' => 'x', 'elements' => []]],
            ],
        ]);
    });

    $this->general->members()->create(['slack_user_id' => "UBOB{$this->s}"]);
    $response = ($this->send)($this->general, 'Hi Bob, the *blue* pallets are in & ready')->assertOk();

    $posts = ($this->posts)();
    expect($posts)->toHaveCount(1);
    [$request] = $posts[0];
    expect($request->header('Authorization')[0])->toBe('Bearer '.$this->token)
        ->and($request['channel'])->toBe($this->general->slack_id)
        ->and($request['text'])->toBe('Hi Bob, the *blue* pallets are in &amp; ready')
        ->and($request->data())->not->toHaveKeys(['link_names', 'parse', 'thread_ts']);

    $stored = ($this->messages)($this->general);
    expect($stored)->toHaveCount(1)
        ->and($stored[0]->user_id)->toBe($this->writer->id)
        ->and($stored[0]->slack_user_id)->toBe("UWRITE{$this->s}")
        ->and($stored[0]->subtype)->toBeNull()
        ->and($response->json('ts'))->toBe($stored[0]->ts)
        ->and($response->json('message.ts'))->toBe($stored[0]->ts)
        ->and(($this->kinds)())->toBe(['new:'.$stored[0]->ts])
        ->and($this->bob->notifications()->where('type', SlackMentionNotification::class)->count())->toBe(1);

    StoreSlackMessage::make()->handle([
        'type'         => 'message',
        'channel'      => $this->general->slack_id,
        'channel_type' => 'channel',
        'user'         => "UWRITE{$this->s}",
        'text'         => $stored[0]->text,
        'ts'           => $stored[0]->ts,
        'bot_id'       => 'B0AIKU',
        'app_id'       => 'A0AIKU',
    ]);

    expect(($this->messages)($this->general))->toHaveCount(1)
        ->and(DB::table('slack_message_versions')->where('slack_message_id', $stored[0]->id)->count())->toBe(0)
        ->and(($this->kinds)())->toBe(['new:'.$stored[0]->ts, 'changed:'.$stored[0]->ts])
        ->and($this->bob->notifications()->where('type', SlackMentionNotification::class)->count())->toBe(1);
});

test('when the echo event is stored first, the send neither adds a row nor announces it as new a second time, INI-454', function () {
    $ts = sprintf('%d.%06d', now()->timestamp, 900001);
    ($this->slack)(['ok' => true, 'channel' => $this->general->slack_id, 'ts' => $ts, 'message' => ['type' => 'message', 'user' => "UWRITE{$this->s}", 'text' => 'Echo first', 'ts' => $ts]]);
    StoreSlackMessage::make()->handle(['type' => 'message', 'channel' => $this->general->slack_id, 'channel_type' => 'channel', 'user' => "UWRITE{$this->s}", 'text' => 'Echo first', 'ts' => $ts]);

    ($this->send)($this->general, 'Echo first')->assertOk()->assertJsonPath('message.ts', $ts);

    expect(($this->messages)($this->general))->toHaveCount(1)
        ->and(($this->kinds)())->toBe(['new:'.$ts]);
});

test('a thread reply goes to the root of the thread, also when answering a reply, and is stored under it, INI-456', function () {
    ($this->slack)();
    $rootTs = ($this->send)($this->general, 'Root')->json('ts');
    $replyTs = ($this->send)($this->general, 'First reply', $rootTs)->assertOk()->json('ts');
    $response = ($this->send)($this->general, 'Answer to the reply', $replyTs)->assertOk();

    $posts = ($this->posts)();
    expect($posts[1][0]['thread_ts'])->toBe($rootTs)
        ->and($posts[2][0]['thread_ts'])->toBe($rootTs)
        ->and(SlackMessage::where('slack_channel_id', $this->general->id)->where('ts', $replyTs)->value('thread_ts'))->toBe($rootTs)
        ->and($response->json('parent.ts'))->toBe($rootTs)
        ->and($response->json('parent.reply_count'))->toBe(2);
});

test('a thread reply sent also to the channel asks Slack to broadcast it and shows in the channel stream; without the tick or outside a thread nothing is broadcast, INI-537', function () {
    ($this->slack)();
    $rootTs = ($this->send)($this->general, 'Root')->json('ts');

    $broadcast = actingAs($this->writer)->postJson(route('grp.chat.staff.slack.messages.store', ['slackChannel' => $this->general->id]), ['text' => 'For everyone', 'thread_ts' => $rootTs, 'also_to_channel' => true, 'idempotency_key' => Str::uuid()->toString()])->assertOk();
    ($this->send)($this->general, 'Only in the thread', $rootTs)->assertOk();
    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.messages.store', ['slackChannel' => $this->general->id]), ['text' => 'Not a reply', 'also_to_channel' => true, 'idempotency_key' => Str::uuid()->toString()])->assertOk();

    $posts = ($this->posts)();
    expect($posts[1][0]['reply_broadcast'])->toBe('true')
        ->and($posts[2][0]->data())->not->toHaveKey('reply_broadcast')
        ->and($posts[3][0]->data())->not->toHaveKeys(['reply_broadcast', 'thread_ts'])
        ->and(SlackMessage::where('slack_channel_id', $this->general->id)->where('ts', $broadcast->json('ts'))->value('subtype'))->toBe('thread_broadcast')
        ->and($broadcast->json('message.is_broadcast'))->toBeTrue()
        ->and(SlackMessage::where('slack_channel_id', $this->general->id)->where('text', 'Only in the thread')->value('subtype'))->toBeNull();
});

test('a double submit or a retry with the same key posts once and answers with the same message, INI-454', function () {
    ($this->slack)();

    $first  = ($this->send)($this->general, 'Only once', key: 'key-1')->assertOk();
    $second = ($this->send)($this->general, 'Only once', key: 'key-1')->assertOk();

    expect(($this->posts)())->toHaveCount(1)
        ->and($second->json('ts'))->toBe($first->json('ts'))
        ->and(($this->messages)($this->general))->toHaveCount(1);
});

test('everything typed between < and > is sent as plain text, so no channel, user group, mention or disguised link reaches Slack; a bare web address stays a link, INI-454', function () {
    ($this->slack)();

    ($this->send)($this->general, "Look <!channel> <!channel > <!here|here> <!EVERYONE> <!group> <!subteam^S1|@team> <@UBOB{$this->s}> <#C1|general> <https://evil.test|aiku.io> <https://aiku.io/a?b=1&c=2> a<b>c")->assertOk();

    expect(($this->posts)()[0][0]['text'])->toBe("Look &lt;!channel&gt; &lt;!channel &gt; &lt;!here|here&gt; &lt;!EVERYONE&gt; &lt;!group&gt; &lt;!subteam^S1|@team&gt; &lt;@UBOB{$this->s}&gt; &lt;#C1|general&gt; &lt;https://evil.test|aiku.io&gt; <https://aiku.io/a?b=1&c=2> a&lt;b&gt;c")
        ->and($this->bob->notifications()->where('type', SlackMentionNotification::class)->count())->toBe(0);
});

test('when Slack does not answer, the key stays claimed so a retry posts nothing new; any other failure frees it and answers with a sentence, INI-454', function () {
    ($this->slack)(fn () => throw new ConnectionException('timed out'));
    ($this->send)($this->general, 'Hello', key: 'lost-1')->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'did not answer'));

    ($this->slack)();
    ($this->send)($this->general, 'Hello', key: 'lost-1')->assertUnprocessable()->assertJsonPath('message', 'This message is already being sent.');
    expect(($this->posts)())->toHaveCount(0)
        ->and(SlackMessage::where('slack_channel_id', $this->general->id)->count())->toBe(0);

    ($this->slack)(fn () => throw new RuntimeException('could not decrypt'));
    ($this->send)($this->general, 'Hello', key: 'broken-1')->assertUnprocessable()->assertJsonPath('message', 'The message was not sent. Try again.');

    ($this->slack)();
    ($this->send)($this->general, 'Hello', key: 'broken-1')->assertOk();
    expect(SlackMessage::where('slack_channel_id', $this->general->id)->count())->toBe(1);
});

test('when the webhook stores the same message between our check and our insert, the send reads that row and does not announce it as new, INI-454', function () {
    ($this->slack)();
    $store = StoreSlackMessage::partialMock();
    $store->shouldReceive('store')->once()->andReturnUsing(function (SlackChannel $channel, array $message) {
        SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => $message['ts'], 'slack_user_id' => "UWRITE{$this->s}", 'text' => $message['text'], 'sent_at' => now(), 'data' => $message]);
        throw new UniqueConstraintViolationException('pgsql', 'insert into slack_messages', [], new Exception('duplicate key value'));
    });
    $store->shouldReceive('store')->passthru();

    $response = ($this->send)($this->general, 'Raced')->assertOk();

    expect(($this->messages)($this->general))->toHaveCount(1)
        ->and($response->json('message.ts'))->toBe(($this->messages)($this->general)[0]->ts)
        ->and(($this->kinds)())->toBe([]);
});

test('refused before Slack is called: a channel that is hidden, archived, not public, ignored or gone, a person who may not write or is not connected, an empty or too long text and an unknown thread, INI-454 INI-456', function () {
    ($this->slack)();
    $foreign = SlackMessage::create(['slack_channel_id' => $this->archived->id, 'ts' => '1700000000.000001', 'text' => 'Elsewhere', 'sent_at' => now()]);

    foreach ([$this->archived, $this->ignored, $this->private, $this->gone] as $channel) {
        ($this->send)($channel, 'Hello')->assertForbidden();
    }
    ($this->send)($this->general, 'Hello', as: $this->reader)->assertUnprocessable()->assertJsonPath('message', 'Connect your Slack account to write here');
    ($this->send)($this->general, '   ')->assertUnprocessable();
    ($this->send)($this->general, str_repeat('a', SendSlackMessage::MAX_LENGTH + 1))->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'too long'));
    ($this->send)($this->general, str_repeat('&', 8001))->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'too long'));
    ($this->send)($this->general, 'Hello', $foreign->ts)->assertUnprocessable()->assertJsonPath('message', 'This thread is no longer in Slack.');
    ($this->send)($this->general, 'Hello', '1700000000.999999')->assertUnprocessable();

    SlackConnection::where('user_id', $this->writer->id)->update(['needs_reconnect' => true]);
    ($this->send)($this->general, 'Hello')->assertUnprocessable()->assertJsonPath('message', 'Reconnect your Slack account to write here');

    expect(($this->posts)())->toHaveCount(0)
        ->and(SlackMessage::where('slack_channel_id', $this->general->id)->count())->toBe(0);
});

test('a message as long as Slack takes is sent, well past the old 4,000 characters, INI-736', function () {
    ($this->slack)();

    ($this->send)($this->general, str_repeat('a', 12000))->assertOk();
    ($this->send)($this->general, str_repeat('a', SendSlackMessage::MAX_LENGTH), key: 'longest')->assertOk();

    expect(($this->posts)())->toHaveCount(2)
        ->and(SendSlackMessage::MAX_LENGTH)->toBe(40000);
});

test('a Slack error stores nothing, answers with a short sentence and lets the same key retry, INI-454', function () {
    ($this->slack)(['ok' => false, 'error' => 'not_in_channel']);
    ($this->send)($this->general, 'Hello', key: 'retry-1')->assertUnprocessable()->assertJsonPath('message', 'You are not a member of this channel in Slack. Join it in Slack, then send again.');

    ($this->slack)(['ok' => false, 'error' => 'token_revoked']);
    ($this->send)($this->general, 'Hello', key: 'retry-1')->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'needs renewing'));

    expect(($this->posts)())->toHaveCount(2)
        ->and(SlackMessage::where('slack_channel_id', $this->general->id)->count())->toBe(0)
        ->and(SlackConnection::where('user_id', $this->writer->id)->value('needs_reconnect'))->toBeTrue()
        ->and(Event::dispatched(SlackChannelMessageChanged::class))->toHaveCount(0);
});

test('the channel screen tells the composer who may write, and why not yet, INI-454', function () {
    $state = function (User $user): array {
        $write = null;
        actingAs($user)->get(route('grp.chat.staff.slack.show', ['slackChannel' => $this->general->id]))->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$write) {
                $write = $page->toArray()['props']['slack_channel']['write'];
            });

        return $write;
    };

    expect($state($this->writer))->toMatchArray(['allowed' => true, 'reason' => null])
        ->and($state($this->reader))->toMatchArray(['allowed' => true, 'reason' => 'Connect your Slack account to write here']);

    SlackConnection::where('user_id', $this->writer->id)->delete();
    expect($state($this->writer)['reason'])->toBe('Connect your Slack account to write here');
});

test('a mention chosen in the box becomes Slack\'s own code for a live person, a channel the writer may see, here and channel; typed codes, leavers, bots, hidden channels and unknown ids stay plain text, INI-461', function () {
    ($this->slack)();
    SlackUser::create(['slack_id' => "ULEFT{$this->s}", 'real_name' => 'Left Person', 'is_deleted' => true]);
    SlackUser::create(['slack_id' => "UBOT{$this->s}", 'real_name' => 'A Bot', 'is_bot' => true]);
    $this->general->members()->create(['slack_user_id' => "UWRITE{$this->s}"]);
    $this->general->members()->create(['slack_user_id' => "UBOB{$this->s}"]);
    $chosen = fn (string $token) => "\u{E000}{$token}\u{E000}";

    ($this->send)($this->general, $chosen("@UBOB{$this->s}")." look at ".$chosen("#CGENERAL{$this->s}")." and ".$chosen("#CPRIVATE{$this->s}").', '.$chosen("@ULEFT{$this->s}").' '.$chosen("@UBOT{$this->s}").' '.$chosen('@UNKNOWN1').' '.$chosen('!here').' <@UREAD'.$this->s.'> '.$chosen("@UBOB{$this->s}"))->assertOk();

    expect(($this->posts)()[0][0]['text'])->toBe("<@UBOB{$this->s}> look at <#CGENERAL{$this->s}> and #CPRIVATE{$this->s}, @ULEFT{$this->s} @UBOT{$this->s} @UNKNOWN1 <!here> &lt;@UREAD{$this->s}&gt; <@UBOB{$this->s}>")
        ->and(($this->messages)($this->general)->first()->text)->toContain("<@UBOB{$this->s}>")
        ->and($this->bob->notifications()->where('type', SlackMentionNotification::class)->count())->toBe(1);
});

test('here or channel in a channel of more than six members is sent only once the writer confirmed it, INI-461', function () {
    ($this->slack)();
    foreach (range(1, SendSlackMessage::EVERYONE_CONFIRM_ABOVE + 1) as $member) {
        $this->general->members()->create(['slack_user_id' => "UMEMBER{$member}{$this->s}"]);
    }

    ($this->send)($this->general, "Hello \u{E000}!channel\u{E000}")->assertStatus(422)->assertJsonValidationErrors('notify_everyone');
    ($this->send)($this->general, "Hi \u{E000}!here\u{E000}")->assertStatus(422);
    expect(($this->posts)())->toHaveCount(0)
        ->and(SendSlackMessage::needsEveryoneConfirmation(0))->toBeTrue()
        ->and(SendSlackMessage::needsEveryoneConfirmation(SendSlackMessage::EVERYONE_CONFIRM_ABOVE))->toBeFalse()
        ->and(SendSlackMessage::needsEveryoneConfirmation(SendSlackMessage::EVERYONE_CONFIRM_ABOVE + 1))->toBeTrue();

    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.messages.store', ['slackChannel' => $this->general->id]), ['text' => "Hello \u{E000}!channel\u{E000}", 'notify_everyone' => true, 'idempotency_key' => Str::uuid()->toString()])->assertOk();
    expect(($this->posts)()[0][0]['text'])->toBe('Hello <!channel>');
});

test('a message sent from aiku is marked so, and Slack\'s echo event keeps the mark; a message written in Slack is not marked, INI-454 INI-473', function () {
    ($this->slack)();
    $ts = ($this->send)($this->general, 'From aiku')->assertOk()->json('ts');

    StoreSlackMessage::make()->store($this->general, ['type' => 'message', 'user' => "UWRITE{$this->s}", 'text' => 'From aiku', 'ts' => $ts, 'bot_id' => 'B1']);
    StoreSlackMessage::make()->store($this->general, ['type' => 'message', 'user' => "UBOB{$this->s}", 'text' => 'From Slack', 'ts' => '1700000000.000100']);

    expect(($this->messages)($this->general)->pluck('sent_from_aiku', 'text')->all())->toBe(['From Slack' => false, 'From aiku' => true]);
});

test('a reply arriving from Slack marks its parent as a thread, so Verba shows it under the message, INI-638', function () {
    StoreSlackMessage::make()->store($this->general, ['type' => 'message', 'user' => "UBOB{$this->s}", 'text' => 'Help please', 'ts' => '1700000500.000100']);
    StoreSlackMessage::make()->store($this->general, ['type' => 'message', 'bot_id' => 'B0AIKU', 'text' => 'Here is how', 'ts' => '1700000600.000100', 'thread_ts' => '1700000500.000100']);

    expect(SlackMessage::where('slack_channel_id', $this->general->id)->where('ts', '1700000500.000100')->value('thread_ts'))->toBe('1700000500.000100');
});

test('the composer gets the people and channels it may mention, here and channel first, then members of this channel, without leavers, bots or hidden channels, INI-461', function () {
    SlackUser::create(['slack_id' => "ULEFT{$this->s}", 'real_name' => 'Left Person', 'is_deleted' => true]);
    $this->general->members()->create(['slack_user_id' => "UREAD{$this->s}"]);

    $write = null;
    actingAs($this->writer)->get(route('grp.chat.staff.slack.show', ['slackChannel' => $this->general->id]))->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$write) {
            $write = $page->toArray()['props']['slack_channel']['write'];
        });
    $people = collect($write['people'])->pluck('id');

    expect($people->take(3)->all())->toBe(['!here', '!channel', "UREAD{$this->s}"])
        ->and(collect($write['people'])->firstWhere('id', "UREAD{$this->s}")['user_id'])->toBe(SlackUser::where('slack_id', "UREAD{$this->s}")->value('user_id'))
        ->and($people)->toContain("UBOB{$this->s}")->not->toContain("ULEFT{$this->s}")
        ->and(collect($write['channels'])->pluck('id'))->toContain("CGENERAL{$this->s}")->not->toContain("CPRIVATE{$this->s}")
        ->and($write['member_count'])->toBe(1);
});

test('what the box sends comes back from the renderer with the same names it showed as chips, INI-461', function () {
    ($this->slack)();
    $chosen = fn (string $token) => "\u{E000}{$token}\u{E000}";

    $this->general->members()->create(['slack_user_id' => "UWRITE{$this->s}"]);
    ($this->send)($this->general, $chosen("@UBOB{$this->s}").' please check '.$chosen("#CGENERAL{$this->s}").' '.$chosen('!here'))->assertOk();

    $stored = ($this->messages)($this->general)->first();
    expect(trim(FormatSlackMessages::plainText(FormatSlackMessages::make()->handle([$stored])[$stored->id])))->toBe("@Bob Person please check #{$this->general->name} @here");

    \App\Models\Chat\SlackUser::where('slack_id', "UBOB{$this->s}")->update(['user_id' => $this->writer->id]);
    $mentions = [];
    $collect  = function (array $nodes) use (&$collect, &$mentions): void {
        foreach ($nodes as $node) {
            if (is_array($node) && ($node['type'] ?? null) === 'user') {
                $mentions[] = $node;
            } elseif (is_array($node)) {
                $collect($node);
            }
        }
    };
    $collect(FormatSlackMessages::make()->handle([$stored])[$stored->id]);
    expect($mentions)->toHaveCount(1)
        ->and($mentions[0]['name'])->toBe('Bob Person')
        ->and($mentions[0]['user_id'])->toBe($this->writer->id);
});

test('a person who has not connected Slack posts through the Desk bot under their own name and photo, stays the author through the echo, can edit it, cannot react, and is offered to connect, INI-548', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test-'.$this->s);
    SlackUser::where('slack_id', "UREAD{$this->s}")->update(['avatar_url' => 'https://avatars.example/reader.png']);
    ($this->slack)(function (Request $request) {
        $ts = sprintf('%d.%06d', now()->timestamp, 800001);

        return Http::response(['ok' => true, 'channel' => $request['channel'], 'ts' => $ts, 'message' => [
            'type' => 'message', 'subtype' => 'bot_message', 'bot_id' => 'B0AIKU', 'username' => $request['username'], 'text' => $request['text'], 'ts' => $ts,
        ]]);
    });

    $response = ($this->send)($this->general, 'Hello from Desk', as: $this->reader)->assertOk()->assertJsonPath('stand_in', true);

    [$request] = ($this->posts)()[0];
    expect($request->header('Authorization')[0])->toBe('Bearer xoxb-test-'.$this->s)
        ->and($request['username'])->toBe('Reader Person')
        ->and($request['icon_url'])->toBe('https://avatars.example/reader.png');

    $ts      = $response->json('ts');
    $stored  = fn () => SlackMessage::where('slack_channel_id', $this->general->id)->where('ts', $ts)->sole();
    $isOwned = fn (SlackMessage $message) => $message->slack_user_id === "UREAD{$this->s}" && $message->user_id === $this->reader->id && $message->subtype === null && $message->sent_from_aiku;
    expect($isOwned($stored()))->toBeTrue();

    StoreSlackMessage::make()->store($this->general, ['type' => 'message', 'subtype' => 'bot_message', 'bot_id' => 'B0AIKU', 'text' => 'Hello from Desk', 'ts' => $ts]);
    expect($isOwned($stored()))->toBeTrue();

    Http::fake(['slack.com/api/chat.update' => Http::response(['ok' => true, 'ts' => $ts, 'text' => 'Hello again from Desk'])]);
    actingAs($this->reader)->patchJson(route('grp.chat.staff.slack.messages.update', ['slackChannel' => $this->general->id]), ['ts' => $ts, 'text' => 'Hello again from Desk'])->assertOk();
    expect($stored()->text)->toBe('Hello again from Desk')
        ->and($isOwned($stored()))->toBeTrue();

    actingAs($this->reader)->postJson(route('grp.chat.staff.slack.reactions.toggle', ['slackChannel' => $this->general->id]), ['ts' => $ts, 'name' => 'eyes', 'add' => true])
        ->assertUnprocessable()->assertJsonPath('message', 'Connect your Slack account to write here');

    actingAs($this->reader)->get(route('grp.chat.staff.slack.show', ['slackChannel' => $this->general->id]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.write.stand_in', true)->where('slack_channel.write.allowed', true));
});

test('what the formatting bar writes reaches Slack as its own markup: bold, italic, strike, code, code block, quote, lists and bare links; typed < > & are escaped everywhere else, INI-463', function () {
    ($this->slack)();

    ($this->send)($this->general, "*bold* _it_ ~gone~ `code` a > b & c\n```\nx <b> & y\n```\n> quote\n> more\n• one\n• two\n1. first\nhttps://aiku.io/a?b=1&c=2 and <https://aiku.io/x>\n&gt; typed entity")->assertOk();

    expect(($this->posts)()[0][0]['text'])->toBe("*bold* _it_ ~gone~ `code` a &gt; b &amp; c\n```\nx &lt;b&gt; &amp; y\n```\n> quote\n> more\n• one\n• two\n1. first\nhttps://aiku.io/a?b=1&amp;c=2 and <https://aiku.io/x>\n&amp;gt; typed entity");
});

test('the markup the box sends is rendered by the renderer as formatting: bold, italic, strike, code, code block, quote, bullet and numbered lists and a link, INI-463', function () {
    ($this->slack)(function (Request $request) {
        $ts = sprintf('%d.%06d', now()->timestamp, 900001);

        return Http::response(['ok' => true, 'channel' => $request['channel'], 'ts' => $ts, 'message' => ['type' => 'message', 'user' => "UWRITE{$this->s}", 'text' => preg_replace(['/^>/m', '/(?<!<)(https?:\/\/\S+)/'], ['&gt;', '<$1>'], $request['text']), 'ts' => $ts]]);
    });

    ($this->send)($this->general, "*bold* _it_ ~gone~ `code`\n```\nblock\n```\n> quote\n• one\n• two\n\n1. first\n2. second\n\nhttps://aiku.io/x")->assertOk();

    $stored = ($this->messages)($this->general)->first();
    $types  = [];
    array_walk_recursive(FormatSlackMessages::make()->handle([$stored])[$stored->id], function ($value, $key) use (&$types) {
        if ($key === 'type') {
            $types[] = $value;
        }
    });

    expect($types)->toContain('bold', 'italic', 'strike', 'code', 'pre', 'quote', 'list', 'link');
});

test('editing a message: its mentions come back as chips and are sent as real mentions for live people only, typed codes and typed entities stay plain, INI-461', function () {
    ($this->slack)();
    $chosen = fn (string $token) => "\u{E000}{$token}\u{E000}";
    $ts     = ($this->send)($this->general, $chosen("@UBOB{$this->s}").' hello')->assertOk()->json('ts');
    Http::fake(['slack.com/api/chat.update' => fn (Request $request) => Http::response(['ok' => true, 'channel' => $request['channel'], 'ts' => $request['ts'], 'text' => $request['text'], 'message' => ['text' => $request['text'], 'user' => "UWRITE{$this->s}"]])]);

    actingAs($this->writer)->patchJson(route('grp.chat.staff.slack.messages.update', ['slackChannel' => $this->general->id]), [
        'ts'   => $ts,
        'format' => 'readable',
        'text' => $chosen("@UBOB{$this->s}").' and '.$chosen("@UREAD{$this->s}").' '.$chosen('@UNKNOWN1')." typed <@UWRITE{$this->s}> <!channel> & more > less",
    ])->assertOk();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'chat.update')
        && $request['text'] === "<@UBOB{$this->s}> and <@UREAD{$this->s}> @UNKNOWN1 typed &lt;@UWRITE{$this->s}&gt; &lt;!channel&gt; &amp; more &gt; less");
});

test('an edit may keep a here or channel the message already had without asking again, but cannot add one in a large channel without confirmation, INI-461', function () {
    ($this->slack)();
    foreach (range(1, SendSlackMessage::EVERYONE_CONFIRM_ABOVE + 1) as $member) {
        $this->general->members()->create(['slack_user_id' => "UMEMBER{$member}{$this->s}"]);
    }
    $ts = ($this->send)($this->general, 'Hello')->assertOk()->json('ts');
    Http::fake(['slack.com/api/chat.update' => fn (Request $request) => Http::response(['ok' => true, 'ts' => $request['ts'], 'text' => $request['text'], 'message' => ['text' => $request['text'], 'user' => "UWRITE{$this->s}"]])]);
    $edit = fn (string $text) => actingAs($this->writer)->patchJson(route('grp.chat.staff.slack.messages.update', ['slackChannel' => $this->general->id]), ['ts' => $ts, 'text' => $text]);

    $edit("Hello \u{E000}!here\u{E000}")->assertStatus(422)->assertJsonValidationErrors('notify_everyone');
    $edit("Hello \u{E000}!here\u{E000}")->assertStatus(422);
    actingAs($this->writer)->patchJson(route('grp.chat.staff.slack.messages.update', ['slackChannel' => $this->general->id]), ['ts' => $ts, 'text' => "Hello \u{E000}!here\u{E000}", 'notify_everyone' => true])->assertOk();
    $edit("Hello again \u{E000}!here\u{E000}")->assertOk();
    $edit("Hello again \u{E000}!here\u{E000} \u{E000}!channel\u{E000}")->assertStatus(422)->assertJsonValidationErrors('notify_everyone');
});

test('an edit from a box that still sends Slack\'s own entities keeps them, while the readable box escapes every &, INI-461', function () {
    ($this->slack)();
    $ts = ($this->send)($this->general, 'Hello')->assertOk()->json('ts');
    Http::fake(['slack.com/api/chat.update' => fn (Request $request) => Http::response(['ok' => true, 'ts' => $request['ts'], 'text' => $request['text'], 'message' => ['text' => $request['text'], 'user' => "UWRITE{$this->s}"]])]);
    $edit = fn (array $extra) => actingAs($this->writer)->patchJson(route('grp.chat.staff.slack.messages.update', ['slackChannel' => $this->general->id]), ['ts' => $ts, 'text' => 'a &amp; b &lt;x&gt;', ...$extra])->assertOk();

    $edit([]);
    $edit(['format' => 'readable']);

    $sent = Http::recorded(fn (Request $request) => str_contains($request->url(), 'chat.update'))->map(fn (array $pair) => $pair[0]['text'])->all();
    expect($sent)->toBe(['a &amp; b &lt;x&gt;', 'a &amp;amp; b &amp;lt;x&amp;gt;']);
});


describe('files sent from aiku, INI-465', function () {
    beforeEach(function () {
        Storage::fake(config('media-library.disk_name'));
        $this->fileCalls   = [];
        $this->bytesStatus   = 200;
        $this->completeThrows = false;
        Http::fake([
            'slack.com/api/files.getUploadURLExternal' => function (Request $request) {
                $this->fileCalls[] = 'getUploadURLExternal';
                $id = 'F'.Str::upper(Str::random(8));

                return Http::response(['ok' => true, 'file_id' => $id, 'upload_url' => "https://files.slack.com/upload/v1/$id"]);
            },
            'files.slack.com/upload/*' => function () {
                $this->fileCalls[] = 'bytes';

                return Http::response('OK - 4', $this->bytesStatus);
            },
            'slack.com/api/files.completeUploadExternal' => function () {
                $this->fileCalls[] = 'completeUploadExternal';
                if ($this->completeThrows) {
                    throw new ConnectionException('timeout');
                }

                return Http::response(['ok' => true, 'files' => []]);
            },
        ]);
        $this->upload = fn (UploadedFile $file, ?User $as = null, ?SlackChannel $channel = null) => actingAs($as ?? $this->writer)
            ->post(route('grp.chat.staff.slack.files.upload', ['slackChannel' => ($channel ?? $this->general)->id]), ['file' => $file], ['Accept' => 'application/json']);
        $this->completeFiles = fn (array $ids, array $extra = []) => actingAs($this->writer)
            ->postJson(route('grp.chat.staff.slack.files.send', ['slackChannel' => $this->general->id]), ['file_ids' => $ids, 'idempotency_key' => Str::uuid()->toString(), ...$extra]);
    });

    test('a file goes through Slack\'s three calls in order with the person token, our copy is kept at once and the file_share event downloads nothing', function () {
        $response = ($this->upload)(UploadedFile::fake()->image('pallet.png', 20, 20))->assertOk();
        $fileId   = $response->json('file_id');
        $key      = Str::uuid()->toString();
        ($this->completeFiles)([$fileId], ['text' => 'See <!channel> & this', 'idempotency_key' => $key])->assertOk()->assertJsonPath('file_ids.0', $fileId);
        ($this->completeFiles)([$fileId], ['text' => 'See <!channel> & this', 'idempotency_key' => $key])->assertOk()->assertJsonPath('file_ids.0', $fileId);

        expect($this->fileCalls)->toBe(['getUploadURLExternal', 'bytes', 'completeUploadExternal']);
        $calls = Http::recorded(fn (Request $request) => str_contains($request->url(), 'slack.com/api/files.'))->values();
        expect($calls[0][0]->header('Authorization')[0])->toBe('Bearer '.$this->token)
            ->and($calls[0][0]['filename'])->toBe('pallet.png')
            ->and($calls[1][0]->header('Authorization')[0])->toBe('Bearer '.$this->token)
            ->and($calls[1][0]['channel_id'])->toBe($this->general->slack_id)
            ->and($calls[1][0]['initial_comment'])->toBe('See &lt;!channel&gt; &amp; this')
            ->and(json_decode($calls[1][0]['files'], true))->toBe([['id' => $fileId, 'title' => 'pallet.png']])
            ->and($calls[1][0]->data())->not->toHaveKey('thread_ts');

        $copy = SlackFile::where('slack_id', $fileId)->first();
        expect($copy->state->value)->toBe('copied')->and($copy->media_id)->not->toBeNull();

        $message = StoreSlackMessage::make()->handle([
            'type' => 'message', 'subtype' => 'file_share', 'channel' => $this->general->slack_id, 'channel_type' => 'channel',
            'user' => "UWRITE{$this->s}", 'ts' => sprintf('%d.%06d', now()->timestamp, 900001), 'text' => 'See',
            'files' => [['id' => $fileId, 'name' => 'pallet.png', 'mimetype' => 'image/png', 'size' => 100, 'url_private_download' => "https://files.slack.com/files-pri/T1-$fileId/pallet.png"]],
        ]);
        expect($message->sent_from_aiku)->toBeTrue();

        $before = count(Http::recorded());
        CopySlackMessageFile::make()->handle($message, $message->data['files'][0]);
        expect(count(Http::recorded()))->toBe($before)->and(SlackFile::where('slack_id', $fileId)->count())->toBe(1);
    });

    test('a file in a thread carries the thread root, and a reply to a reply goes to the root', function () {
        $root = SlackMessage::create(['slack_channel_id' => $this->general->id, 'ts' => '1700000000.000100', 'text' => 'root', 'sent_at' => now(), 'data' => []]);
        $reply = SlackMessage::create(['slack_channel_id' => $this->general->id, 'ts' => '1700000000.000200', 'thread_ts' => $root->ts, 'text' => 'reply', 'sent_at' => now(), 'data' => []]);
        $fileId = ($this->upload)(UploadedFile::fake()->createWithContent('notes.pdf', "%PDF-1.4\n%test\n"))->assertOk()->json('file_id');

        ($this->completeFiles)([$fileId], ['thread_ts' => $reply->ts])->assertOk();

        $calls = Http::recorded(fn (Request $request) => str_contains($request->url(), 'files.completeUploadExternal'))->values();
        expect($calls[0][0]['thread_ts'])->toBe($root->ts);
    });

    test('a file over the cap is refused before anything is sent to Slack', function () {
        ($this->upload)(UploadedFile::fake()->createWithContent('big.pdf', "%PDF-1.4\n".str_repeat('a', 25 * 1024 * 1024)))->assertUnprocessable();

        expect($this->fileCalls)->toBe([]);
    });

    test('the real content decides the type, not the file name', function () {
        $page = UploadedFile::fake()->createWithContent('photo.png', '<html><body><script>alert(1)</script></body></html>');
        ($this->upload)($page)->assertUnprocessable();

        expect($this->fileCalls)->toBe([]);
    });

    test('one failed file does not lose the others: each file is its own request and only files uploaded earlier can be completed', function () {
        $good = ($this->upload)(UploadedFile::fake()->image('a.png', 10, 10))->assertOk()->json('file_id');
        $this->bytesStatus = 500;
        ($this->upload)(UploadedFile::fake()->image('b.png', 10, 10))->assertUnprocessable();

        ($this->completeFiles)([$good])->assertOk();
        ($this->completeFiles)(['FNEVERUPLOADED'])->assertUnprocessable();
        ($this->completeFiles)([$good, 'FNEVERUPLOADED'])->assertUnprocessable();
    });

    test('a person who has not connected is asked to connect, and a read-only or archived channel refuses', function () {
        $fileId = ($this->upload)(UploadedFile::fake()->image('a.png', 10, 10))->assertOk()->json('file_id');
        SlackConnection::where('user_id', $this->writer->id)->delete();

        ($this->upload)(UploadedFile::fake()->image('b.png', 10, 10))->assertUnprocessable();
        ($this->completeFiles)([$fileId])->assertUnprocessable();

        SlackConnection::create(['user_id' => $this->writer->id, 'slack_user_id' => "UWRITE{$this->s}", 'team_id' => 'T1', 'token' => $this->token, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
        ($this->upload)(UploadedFile::fake()->image('c.png', 10, 10), null, $this->archived)->assertForbidden();
        ($this->upload)(UploadedFile::fake()->image('d.png', 10, 10), null, $this->private)->assertForbidden();
    });

    test('an unreachable Slack on complete keeps the claim and markers so a retry does not double-send, and a definite refusal frees them', function () {
        $fileId = ($this->upload)(UploadedFile::fake()->image('a.png', 10, 10))->assertOk()->json('file_id');
        $key    = Str::uuid()->toString();
        $this->completeThrows = true;

        ($this->completeFiles)([$fileId], ['idempotency_key' => $key])->assertUnprocessable();
        expect(Cache::has(\App\Actions\Chat\Staff\Slack\Write\SendSlackFiles::sentMarkerKey($fileId)))->toBeTrue();
        ($this->completeFiles)([$fileId], ['idempotency_key' => $key])->assertUnprocessable();
        expect(array_count_values($this->fileCalls)['completeUploadExternal'])->toBe(1);
    });

    test('a file uploaded in another channel cannot be completed here', function () {
        $fileId = ($this->upload)(UploadedFile::fake()->image('a.png', 10, 10))->assertOk()->json('file_id');
        $other  = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "COTHER{$this->s}", 'name' => "other-{$this->s}", 'is_member' => true]);

        actingAs($this->writer)->postJson(route('grp.chat.staff.slack.files.send', ['slackChannel' => $other->id]), ['file_ids' => [$fileId], 'idempotency_key' => Str::uuid()->toString()])->assertUnprocessable();
    });

    test('a file sent to a Slack DM from Verba goes with the person token and keeps Verba\'s own private copy at once, so the message shows the image as soon as Slack\'s file_share event stores it, with no wait for Slack to hand the file back, INI-593', function () {
        Config::set('services.slack.team_id', 'T1');
        Storage::fake('local');
        \Illuminate\Support\Facades\Queue::fake();
        $dm = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
        optInPrivately($this);

        $fileId = ($this->upload)(UploadedFile::fake()->image('payslip.png', 20, 20), null, $dm)->assertOk()->json('file_id');
        $copy   = SlackFile::where('slack_id', $fileId)->sole();
        expect($copy->only(['is_private', 'media_id', 'slack_message_id']))->toBe(['is_private' => true, 'media_id' => null, 'slack_message_id' => null])
            ->and($copy->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED)
            ->and(\Illuminate\Support\Facades\Storage::disk($copy->disk)->exists($copy->path))->toBeTrue();

        actingAs($this->writer)->postJson(route('grp.chat.staff.slack.files.send', ['slackChannel' => $dm->id]), ['file_ids' => [$fileId], 'idempotency_key' => Str::uuid()->toString()])->assertOk();
        $complete = Http::recorded(fn (Request $request) => str_contains($request->url(), 'files.completeUploadExternal'))->last()[0];
        expect($complete->header('Authorization')[0])->toBe('Bearer '.$this->token)
            ->and($complete['channel_id'])->toBe($dm->slack_id);

        $ts    = sprintf('%d.000321', now()->timestamp);
        $share = ['type' => 'message', 'subtype' => 'file_share', 'channel' => $dm->slack_id, 'channel_type' => 'im', 'user' => "UWRITE{$this->s}", 'bot_id' => 'B0AIKU', 'text' => '', 'ts' => $ts, 'files' => [['id' => $fileId, 'name' => 'payslip.png', 'mimetype' => 'image/png']]];
        \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->handle($share, ['team_id' => 'T1', 'user_id' => "UWRITE{$this->s}", 'is_bot' => false], \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());
        \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->handle($share, ['team_id' => 'T1', 'user_id' => "UWRITE{$this->s}", 'is_bot' => false], \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());
        $rows = ($this->messages)($dm);
        expect($rows)->toHaveCount(1)
            ->and($rows[0]->sent_from_aiku)->toBeTrue()
            ->and(SlackFile::where('slack_id', $fileId)->where('is_private', false)->exists())->toBeFalse();
        CopySlackMessageFile::assertPushed(2);
        expect(CopySlackMessageFile::privateReadingToken($rows[0]))->toBe($this->token)
            ->and(\App\Actions\Chat\Staff\Slack\GetSlackMessageFiles::make()->handle(collect([$rows[0]]), true)[$rows[0]->id][0])->toMatchArray(['id' => $fileId, 'state' => 'ready', 'is_image' => true]);
        $unsent = ($this->upload)(UploadedFile::fake()->image('removed.png', 20, 20), null, $dm)->assertOk()->json('file_id');
        SlackConnection::where('user_id', $this->writer->id)->delete();
        expect(CopySlackMessageFile::privateReadingToken($rows[0]))->toBeNull();
        CopySlackMessageFile::make()->handle($rows[0], $fileId);
        expect($copy->refresh()->slack_message_id)->toBe($rows[0]->id);

        $this->travel(2)->days();
        $unsentCopy = SlackFile::where('slack_id', $unsent)->sole();
        expect(\App\Actions\Chat\Staff\Slack\EraseSlackDirectWords::forgetUnsentFiles())->toBe(1)
            ->and(SlackFile::where('slack_id', $unsent)->exists())->toBeFalse()
            ->and(\Illuminate\Support\Facades\Storage::disk($unsentCopy->disk)->exists($unsentCopy->path))->toBeFalse()
            ->and(\Illuminate\Support\Facades\Storage::disk($copy->disk)->exists($copy->refresh()->path))->toBeTrue();
        $this->travelBack();

        ($this->upload)(UploadedFile::fake()->image('not-mine.png', 20, 20), $this->bob, $dm)->assertForbidden();
    });

    describe('files over 25 MB, straight to R2 then relayed to Slack by a job, INI-491', function () {
        beforeEach(function () {
            $this->r2Calls = [];
            $this->r2Size  = 120 * 1024 * 1024;
            Config::set('filesystems.disks.staff-chat-r2', [
                'driver' => 's3', 'key' => 'key', 'secret' => 'secret', 'region' => 'auto', 'endpoint' => 'https://account.r2.cloudflarestorage.com',
                'bucket' => 'aiku-staff-chat', 'use_path_style_endpoint' => true, 'throw' => true,
                'handler' => function (\Aws\CommandInterface $command) {
                    $this->r2Calls[] = $command->getName();

                    return \GuzzleHttp\Promise\Create::promiseFor(new \Aws\Result(match ($command->getName()) {
                        'CreateMultipartUpload' => ['UploadId' => 'UP1'],
                        'HeadObject'            => ['ContentLength' => $this->r2Size],
                        default                 => [],
                    }));
                },
            ]);
            Storage::forgetDisk('staff-chat-r2');
            $this->startLarge = fn (array $file, ?User $as = null, ?SlackChannel $channel = null) => actingAs($as ?? $this->writer)
                ->postJson(route('grp.chat.staff.slack.large-files.start', ['slackChannel' => ($channel ?? $this->general)->id]), $file);
        });

        test('aiku signs one short-lived R2 link per 50 MB part on a key it chooses, and refuses what it could never send before touching R2', function () {
            $started = ($this->startLarge)(['name' => '../training.mp4', 'size' => $this->r2Size, 'mime_type' => 'video/mp4'])->assertOk();

            expect($started->json('urls'))->toHaveCount(3)
                ->and($started->json('urls.2'))->toContain('account.r2.cloudflarestorage.com/aiku-staff-chat/slack-uploads/'.$started->json('upload'))
                ->toContain('partNumber=3')->toContain('uploadId=UP1')->toContain('X-Amz-Expires=7200')
                ->and(Cache::get(UploadSlackLargeFile::stateKey($started->json('upload')))['name'])->toBe('training.mp4')
                ->and($this->r2Calls)->toBe(['CreateMultipartUpload']);

            ($this->startLarge)(['name' => 'huge.mp4', 'size' => 1024 ** 3 + 1, 'mime_type' => 'video/mp4'])->assertUnprocessable();
            ($this->startLarge)(['name' => 'page.html', 'size' => $this->r2Size, 'mime_type' => 'text/html'])->assertUnprocessable();
            ($this->startLarge)(['name' => 'archive.7z', 'size' => $this->r2Size, 'mime_type' => 'application/octet-stream'])->assertOk();
            ($this->startLarge)(['name' => 'a.mp4', 'size' => $this->r2Size, 'mime_type' => 'video/mp4'], null, $this->private)->assertForbidden();
            ($this->startLarge)(['name' => 'a.mp4', 'size' => $this->r2Size, 'mime_type' => 'video/mp4'], $this->bob)->assertUnprocessable();
            Config::set('filesystems.disks.staff-chat-r2.bucket', null);
            ($this->startLarge)(['name' => 'a.mp4', 'size' => $this->r2Size, 'mime_type' => 'video/mp4'])->assertUnprocessable();
            expect($this->r2Calls)->toBe(['CreateMultipartUpload', 'CreateMultipartUpload']);
        });

        test('completing checks the real size in R2: a short file is deleted and refused, a whole one is queued for Slack; only its uploader in that channel sees its state', function () {
            \Illuminate\Support\Facades\Queue::fake();
            $upload   = ($this->startLarge)(['name' => 'training.mp4', 'size' => $this->r2Size, 'mime_type' => 'video/mp4'])->json('upload');
            $parts    = [['part' => 1, 'etag' => '"a"'], ['part' => 2, 'etag' => '"b"'], ['part' => 3, 'etag' => '"c"']];
            $complete = fn (array $parts, ?User $as = null) => actingAs($as ?? $this->writer)
                ->postJson(route('grp.chat.staff.slack.large-files.complete', ['slackChannel' => $this->general->id, 'upload' => $upload]), ['parts' => $parts]);

            $complete(array_slice($parts, 0, 2))->assertUnprocessable();
            $complete($parts, $this->reader)->assertNotFound();

            $this->r2Size = 1024;
            $complete($parts)->assertUnprocessable();
            expect($this->r2Calls)->toContain('AbortMultipartUpload')->toContain('DeleteObject');
            UploadSlackLargeFile::assertNotPushed();

            $upload       = ($this->startLarge)(['name' => 'training.mp4', 'size' => 120 * 1024 * 1024, 'mime_type' => 'video/mp4'])->json('upload');
            $this->r2Size = 120 * 1024 * 1024;
            actingAs($this->writer)->postJson(route('grp.chat.staff.slack.large-files.complete', ['slackChannel' => $this->general->id, 'upload' => $upload]), ['parts' => $parts])
                ->assertOk()->assertJsonPath('state', 'relaying');
            UploadSlackLargeFile::assertPushed(1);
            actingAs($this->writer)->getJson(route('grp.chat.staff.slack.large-files.show', ['slackChannel' => $this->private->id, 'upload' => $upload]))->assertNotFound();
            actingAs($this->writer)->getJson(route('grp.chat.staff.slack.large-files.show', ['slackChannel' => $this->general->id, 'upload' => $upload]))->assertJsonPath('state', 'relaying');
        });

        test('the job checks the real type from R2, relays the bytes to Slack as the person, keeps the R2 object as our copy and leaves the file ready for SendSlackFiles; a disguised page is deleted unsent', function () {
            Storage::fake('staff-chat-r2');
            $relay = function (string $name, string $bytes, ?SlackChannel $channel = null) {
                $upload = strtolower((string) Str::ulid());
                Storage::disk('staff-chat-r2')->put("slack-uploads/$upload", $bytes);
                Cache::put(UploadSlackLargeFile::stateKey($upload), [
                    'user_id' => $this->writer->id, 'channel_id' => ($channel ?? $this->general)->id, 'upload_id' => 'UP1', 'path' => "slack-uploads/$upload",
                    'name' => $name, 'size' => strlen($bytes), 'parts' => 1, 'state' => 'relaying', 'file_id' => null, 'error' => null,
                ]);
                setPermissionsTeamId(null);
                app()->forgetInstance('group');
                UploadSlackLargeFile::make()->asJob($upload);

                return [$upload, Cache::get(UploadSlackLargeFile::stateKey($upload))];
            };

            [$page, $refused] = $relay('photo.png', '<html><body><script>alert(1)</script></body></html>');
            expect($refused['state'])->toBe('failed')->and($refused['error'])->not->toBeNull()
                ->and(Storage::disk('staff-chat-r2')->exists("slack-uploads/$page"))->toBeFalse()
                ->and($this->fileCalls)->toBe([]);

            [$upload, $done] = $relay('notes.pdf', "%PDF-1.4\n".str_repeat('a', 2048));
            expect($done['state'])->toBe('done')->and($this->fileCalls)->toBe(['getUploadURLExternal', 'bytes']);
            $bytes = Http::recorded(fn (Request $request) => str_contains($request->url(), 'files.slack.com/upload'))->last()[0];
            expect($bytes->header('Content-Length')[0])->toBe('2057')->and($bytes->header('Content-Type')[0])->toBe('application/pdf');
            $copy = SlackFile::where('slack_id', $done['file_id'])->where('is_private', false)->first();
            expect($copy->state->value)->toBe('copied')->and($copy->media_id)->not->toBeNull()->and($copy->disk)->toBeNull()
                ->and(Storage::disk('staff-chat-r2')->exists("slack-uploads/$upload"))->toBeFalse();

            setPermissionsTeamId($this->group->id);
            app()->instance('group', $this->group);
            ($this->completeFiles)([$done['file_id']])->assertOk();
            expect($this->fileCalls)->toBe(['getUploadURLExternal', 'bytes', 'completeUploadExternal']);

            Config::set('media-library.max_file_size', 1024);
            [$video, $kept] = $relay('notes-long.pdf', "%PDF-1.4\n".str_repeat('b', 4096));
            $copy = SlackFile::where('slack_id', $kept['file_id'])->where('is_private', false)->first();
            expect($kept['state'])->toBe('done')->and($copy->media_id)->toBeNull()->and($copy->disk)->toBe('staff-chat-r2')->and($copy->path)->toBe("slack-files/{$kept['file_id']}/notes-long.pdf")
                ->and(Storage::disk('staff-chat-r2')->exists($copy->path))->toBeTrue()
                ->and(Storage::disk('staff-chat-r2')->exists("slack-uploads/$video"))->toBeFalse();

            Config::set('services.slack.team_id', 'T1');
            $dm = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
            optInPrivately($this);
            [$secret, $private] = $relay('secret.pdf', "%PDF-1.4\n".str_repeat('c', 4096), $dm);
            $copy = SlackFile::where('slack_id', $private['file_id'])->sole();
            expect($private['state'])->toBe('done')->and($copy->is_private)->toBeTrue()->and($copy->state->value)->toBe('copied')->and($copy->media_id)->toBeNull()
                ->and($copy->disk)->toBe('staff-chat-r2')->and($copy->path)->toMatch('/^slack-private-files\/[0-9a-z]{26}$/')
                ->and(Storage::disk('staff-chat-r2')->exists($copy->path))->toBeTrue()
                ->and(Storage::disk('staff-chat-r2')->exists("slack-uploads/$secret"))->toBeFalse();
        });

        test('a job killed mid-relay leaves no file stuck on Sending to Slack and deletes the object', function () {
            Storage::fake('staff-chat-r2');
            $upload = strtolower((string) Str::ulid());
            Storage::disk('staff-chat-r2')->put("slack-uploads/$upload", 'bytes');
            Cache::put(UploadSlackLargeFile::stateKey($upload), ['user_id' => $this->writer->id, 'channel_id' => $this->general->id, 'upload_id' => 'UP1', 'path' => "slack-uploads/$upload", 'name' => 'a.mp4', 'size' => 5, 'parts' => 1, 'state' => 'relaying', 'file_id' => null, 'error' => null]);

            UploadSlackLargeFile::make()->jobFailed(new RuntimeException('timeout'), $upload);

            expect(Cache::get(UploadSlackLargeFile::stateKey($upload))['state'])->toBe('failed')
                ->and(Storage::disk('staff-chat-r2')->exists("slack-uploads/$upload"))->toBeFalse();
        });
    });
});

test('Slack second workspace: a message in an aw-advantage channel goes through that workspace\'s bot under the person\'s own account there, never their main token; reactions there are refused, INI-540', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-main');
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa']]);
    $awaChannel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CAWA{$this->s}", 'name' => "awa-{$this->s}", 'is_member' => true, 'slack_team_id' => 'TAWA']);

    ($this->send)($awaChannel, 'Hello aw team')->assertOk();
    $post = ($this->posts)()->last()[0];
    expect($post->header('Authorization')[0])->toBe('Bearer xoxb-awa')
        ->and($post['username'])->toBe('Writer Person')
        ->and(($this->messages)($awaChannel)->last()->slack_user_id)->toBe("UWRITE{$this->s}");

    SlackUser::create(['slack_id' => "UWAWA{$this->s}", 'user_id' => $this->writer->id, 'email' => $this->writer->email, 'real_name' => 'Writer at AW', 'data' => ['team_id' => 'TAWA']]);
    ($this->send)($awaChannel, 'Hello again')->assertOk();
    expect(($this->posts)()->last()[0]['username'])->toBe('Writer at AW')
        ->and(($this->messages)($awaChannel)->last()->slack_user_id)->toBe("UWAWA{$this->s}");

    ($this->send)($this->general, 'Main as before')->assertOk();
    expect(($this->posts)()->last()[0]->header('Authorization')[0])->toBe('Bearer '.$this->token);

    $lastTs = ($this->messages)($awaChannel)->last()->ts;
    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.reactions.toggle', ['slackChannel' => $awaChannel->id]), ['ts' => $lastTs, 'name' => 'eyes', 'add' => true])
        ->assertUnprocessable()->assertJsonPath('message', 'Connect your Slack account to write here');

    SlackConnection::create(['user_id' => $this->writer->id, 'slack_user_id' => "UWAWA{$this->s}", 'team_id' => 'TAWA', 'token' => 'xoxp-awa-'.$this->s, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
    Http::fake(['slack.com/api/reactions.add' => Http::response(['ok' => true])]);
    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.reactions.toggle', ['slackChannel' => $awaChannel->id]), ['ts' => $lastTs, 'name' => 'eyes', 'add' => true])->assertOk();
    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), 'reactions.add'))->last()[0]->header('Authorization')[0])->toBe('Bearer xoxp-awa-'.$this->s);

    ($this->send)($this->general, 'Main still uses the main token')->assertOk();
    expect(($this->posts)()->last()[0]->header('Authorization')[0])->toBe('Bearer '.$this->token);
});

function slackDirectForSend(object $test, string $type, array $slackIds): SlackChannel
{
    $channel = SlackChannel::create(['group_id' => $test->group->id, 'slack_id' => strtoupper($type).'D'.Str::upper(Str::random(8)), 'direct_type' => $type, 'is_private' => true, 'is_public' => false, 'is_member' => false]);
    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->addMembers($channel, $slackIds);

    return $channel;
}

function optInPrivately(object $test): SlackConnection
{
    $connection = SlackConnection::where('user_id', $test->writer->id)->sole();
    $connection->forceFill(['scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES])])->save();
    $connection->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);

    return $connection;
}

test('mark all as read covers private V·Desks too, and only=directs the Slack direct chats alone (verba-platforms.md L9)', function () {
    Event::fake([\App\Events\BroadcastSlackChannelRead::class]);
    optInPrivately($this);
    $private = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GALL{$this->s}", 'name' => "all-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => false]);
    $private->members()->create(['slack_user_id' => "UWRITE{$this->s}"]);
    $dm = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    expect($private->isPrivateVisibleTo($this->writer))->toBeTrue()->and($dm->isDirectVisibleTo($this->writer))->toBeTrue();
    $hasRead = fn (SlackChannel $channel) => \Illuminate\Support\Facades\DB::table('slack_channel_reads')->where('user_id', $this->writer->id)->where('slack_channel_id', $channel->id)->exists();

    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.read-all'))->assertOk();
    expect($hasRead($private))->toBeTrue()->and($hasRead($this->general))->toBeTrue()->and($hasRead($dm))->toBeFalse();

    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.read-all'), ['only' => 'directs'])->assertOk();
    expect($hasRead($dm))->toBeTrue();
    Event::assertDispatched(\App\Events\BroadcastSlackChannelRead::class, fn ($event) => in_array($dm->id, $event->channelIds ?? [], true) && !in_array($private->id, $event->channelIds, true));
});

test('a message in a Slack direct chat is pushed like a Verba one, who wrote and never what, once, to members who want it and have not read it (verba-platforms.md L1)', function () {
    Notification::fake();
    Event::fake([\App\Events\SlackDirectMessageChanged::class]);
    Config::set('services.slack.team_id', 'T1');
    optInPrivately($this);
    $dm = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    foreach ([$this->reader, $this->writer] as $user) {
        $user->fcmTokens()->create(['fcm_token' => 'slack-direct-'.Str::random(12), 'personal_access_token_id' => $user->createToken('phone')->accessToken->id]);
    }
    $write = fn (string $ts, ?string $text = 'Secret pallet words') => SlackMessage::create(['slack_channel_id' => $dm->id, 'ts' => $ts, 'slack_user_id' => "UWRITE{$this->s}", 'user_id' => $this->writer->id, 'sent_at' => now(), 'text' => $text, 'data' => $text === null ? null : ['ts' => $ts, 'text' => $text]]);
    $chat  = App\Actions\Chat\Staff\StoreStaffConversation::run($this->writer, ['user_ids' => [$this->reader->id]]);
    $push  = fn (SlackMessage $message) => App\Actions\Chat\Staff\PushSlackDirectMessage::make()->handle($message->id, $chat->id);
    $count = fn () => Notification::sent($this->reader, App\Notifications\VerbaPushNotification::class)->count();

    $first = $write('1900000000.000100');
    $push($first);
    $push($first);
    expect($count())->toBe(1);
    Notification::assertNotSentTo($this->writer, App\Notifications\VerbaPushNotification::class);
    $fcm = Notification::sent($this->reader, App\Notifications\VerbaPushNotification::class)->first()->toFcm($this->reader);
    expect($fcm['data'])->toMatchArray(['type' => 'verba', 'kind' => 'direct', 'title' => 'New message from '.$this->writer->chatName(), 'conversation' => $chat->ulid, 'slack_channel' => (string) $dm->id])
        ->and(json_encode($fcm))->not->toContain('Secret pallet words');

    $push($write('1900000000.000200', null));
    expect($count())->toBe(1);

    App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::run($this->reader, $dm);
    $read = $write('1800000000.000300');
    $push($read);
    expect($count())->toBe(1);

    $chat->participants()->updateExistingPivot($this->reader->id, ['muted_at' => now()]);
    $push($write('1900000000.000400'));
    $chat->participants()->updateExistingPivot($this->reader->id, ['muted_at' => null]);
    $settings = $this->reader->settings;
    $this->reader->updateQuietly(['settings' => [...($settings ?? []), 'chat_push' => ['direct' => false]]]);
    $push($write('1900000000.000500'));
    $this->reader->updateQuietly(['settings' => $settings]);
    expect($count())->toBe(1);

    $push($write('1900000000.000600'));
    expect($count())->toBe(2);
});

test('a Slack direct chat is archived for one person until a newer message, together with the Verba chat of the same person, and its mute stops the push and the number (verba-platforms.md L21)', function () {
    Notification::fake();
    Event::fake([\App\Events\SlackDirectMessageChanged::class, \App\Events\BroadcastSlackNotice::class, \App\Events\BroadcastSlackChannelRead::class]);
    Config::set('services.slack.team_id', 'T1');
    optInPrivately($this);
    $dm      = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    $write   = fn (string $ts, $sentAt) => SlackMessage::create(['slack_channel_id' => $dm->id, 'ts' => $ts, 'slack_user_id' => "UWRITE{$this->s}", 'user_id' => $this->writer->id, 'sent_at' => $sentAt, 'text' => 'Hello', 'data' => ['x' => 1]]);
    $row     = fn (User $user) => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($user->fresh(), direct: true))->firstWhere('id', $dm->id);
    $archive = fn (User $user) => actingAs($user)->postJson(route('grp.chat.staff.slack.archive', $dm));
    $muted   = fn () => App\Actions\Chat\Staff\StaffUnreadNumber::mutedChannelIds($this->reader->fresh());
    $told    = fn () => Event::dispatched(\App\Events\BroadcastSlackNotice::class)->count();
    $write('1900000000.000100', now()->subMinute());
    $this->reader->updateQuietly(['settings' => [...($this->reader->settings ?? []), 'desk_muted' => []]]);

    $archive($this->reader)->assertOk();
    expect($row($this->reader))->toMatchArray(['is_hidden' => true, 'is_closed' => true, 'unread_count' => 0])
        ->and($row($this->writer)['is_hidden'])->toBeFalse()
        ->and($this->reader->fresh()->settings)->toHaveKey('desk_muted');
    $archive($this->stranger ?? User::whereKeyNot([$this->reader->id, $this->writer->id])->firstOrFail())->assertForbidden();

    $write('1900000000.000200', now()->addMinute());
    expect($row($this->reader))->toMatchArray(['is_hidden' => false, 'is_closed' => false, 'unread_count' => 1]);

    $this->reader->updateQuietly(['settings' => [...$this->reader->fresh()->settings, 'desk_muted' => [$dm->id]]]);
    App\Actions\Chat\Staff\PushSlackDirectMessage::make()->handle($write('1900000000.000300', now()->addMinute())->id);
    expect($told())->toBe(0)->and($row($this->reader)['is_muted'])->toBeTrue()
        ->and($muted())->toBe([$dm->id])
        ->and(App\Actions\Chat\Staff\StaffUnreadNumber::of($this->reader->fresh()))->toBe(0);

    $chat = App\Actions\Chat\Staff\StoreStaffConversation::run($this->reader, ['user_ids' => [$this->writer->id]]);
    $mute = fn (bool $isMuted) => actingAs($this->reader->fresh())->postJson(route('grp.chat.staff.conversations.mute', $chat->ulid), ['is_muted' => $isMuted])->assertOk();
    expect($muted())->toBe([$dm->id])
        ->and($chat->participants()->find($this->reader->id)->pivot->muted_at)->not->toBeNull()
        ->and($chat->participants()->find($this->writer->id)->pivot->muted_at)->toBeNull();
    $mute(false);
    expect($muted())->toBe([])->and($row($this->reader)['is_muted'])->toBeFalse();
    App\Actions\Chat\Staff\PushSlackDirectMessage::make()->handle($write('1900000000.000400', now()->addMinute())->id);
    expect($told())->toBe(1);
    $mute(true);
    $this->travel(5)->minutes();
    actingAs($this->reader->fresh())->postJson(route('grp.chat.staff.conversations.archive', $chat->ulid))->assertOk();
    expect($row($this->reader)['is_hidden'])->toBeTrue();
    Event::assertDispatched(\App\Events\BroadcastSlackChannelRead::class, fn ($event) => $event->channelIds === [$dm->id] && $event->broadcastWith()['is_archived'] === true);

    $this->travel(1)->minutes();
    App\Actions\Chat\Staff\PushSlackDirectMessage::make()->handle($write('1900000000.000500', now()->addMinute())->id);
    expect($told())->toBe(1)->and($row($this->reader))->toMatchArray(['is_hidden' => false, 'is_muted' => true]);
    actingAs($this->reader->fresh())->patchJson(route('grp.models.profile.update'), ['desk_muted' => []]);
    expect($muted())->toBe([])->and($row($this->reader)['is_muted'])->toBeFalse()
        ->and($chat->participants()->find($this->reader->id)->pivot->muted_at)->toBeNull();

    $notes = slackDirectForSend($this, 'im', ["UREAD{$this->s}"]);
    actingAs($this->reader->fresh())->postJson(route('grp.chat.staff.slack.archive', $notes))->assertForbidden();
});

test('a reply in a thread of a Slack chat is told and never counted: to the other person one to one, in a group to those in that thread or mentioned, also when they have read the chat (verba-platforms.md L1)', function () {
    Notification::fake();
    Event::fake([\App\Events\SlackDirectMessageChanged::class, \App\Events\BroadcastSlackNotice::class]);
    Config::set('services.slack.team_id', 'T1');
    optInPrivately($this);
    $told  = fn () => Event::dispatched(\App\Events\BroadcastSlackNotice::class)->map(fn (array $args) => [$args[0]->userId, $args[0]->ts, $args[0]->threadTs])->values()->all();
    $write = fn (SlackChannel $channel, string $ts, string $author, ?string $thread = null, string $text = 'Secret pallet words') => SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => $ts, 'thread_ts' => $thread, 'slack_user_id' => $author, 'user_id' => SlackUser::where('slack_id', $author)->value('user_id'), 'sent_at' => now(), 'text' => $text, 'data' => ['x' => 1]]);
    $push  = fn (SlackMessage $message) => App\Actions\Chat\Staff\PushSlackDirectMessage::make()->handle($message->id);

    $dm    = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    $write($dm, '1900000000.000100', "UWRITE{$this->s}");
    App\Actions\Chat\Staff\Slack\MarkSlackChannelRead::run($this->reader, $dm);
    $push($write($dm, '1900000000.000200', "UWRITE{$this->s}", '1900000000.000100'));
    expect($told())->toBe([[$this->reader->id, '1900000000.000200', '1900000000.000100']]);

    $group = slackDirectForSend($this, 'mpim', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    $write($group, '1900000000.000300', "UWRITE{$this->s}");
    $push($write($group, '1900000000.000400', "UWRITE{$this->s}", '1900000000.000300'));
    expect($told())->toHaveCount(1);
    $push($write($group, '1900000000.000500', "UWRITE{$this->s}", '1900000000.000300', "look <@UREAD{$this->s}>"));
    expect($told())->toHaveCount(2);
    $write($group, '1900000000.000600', "UREAD{$this->s}", '1900000000.000300');
    $push($write($group, '1900000000.000700', "UWRITE{$this->s}", '1900000000.000300'));
    expect($told())->toHaveCount(3)->and(json_encode($told()))->not->toContain('Secret');

    $reply = $write($dm, '1900000000.000800', "UWRITE{$this->s}", '1900000000.000100');
    expect((new \App\Events\SlackDirectMessageChanged($dm, $reply, 'new'))->broadcastWith())->toMatchArray(['in_thread' => true, 'kind' => 'new', 'message' => null]);
});

test('a Slack group chat is left in Verba on every device, stays gone when others write, and is back once the person writes in it from Slack; a chat with one person cannot be left (verba-platforms.md L20)', function () {
    Notification::fake();
    Event::fake([\App\Events\SlackDirectMessageChanged::class, \App\Events\BroadcastSlackNotice::class, \App\Events\BroadcastSlackChannelRead::class]);
    Config::set('services.slack.team_id', 'T1');
    $connection = optInPrivately($this);
    $group    = slackDirectForSend($this, 'mpim', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    $dm       = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    $row      = fn (User $user, SlackChannel $channel) => collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($user->fresh(), direct: true))->firstWhere('id', $channel->id);
    $leave    = fn (User $user, SlackChannel $channel) => actingAs($user->fresh())->postJson(route('grp.chat.staff.slack.leave', $channel));
    $fromSlack = fn (string $author, int $inSeconds) => \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->handle([
        'type' => 'message', 'channel' => $group->slack_id, 'channel_type' => 'mpim', 'user' => $author, 'text' => 'Hello', 'ts' => sprintf('%d.000100', now()->timestamp + $inSeconds),
    ], ['is_bot' => false, 'user_id' => $connection->slack_user_id, 'team_id' => 'T1'], \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());

    expect($row($this->reader, $group)['can_leave_group'])->toBeTrue()->and($row($this->reader, $dm)['can_leave_group'])->toBeFalse();
    $leave($this->reader, $dm)->assertForbidden();
    $leave(User::whereKeyNot([$this->reader->id, $this->writer->id])->firstOrFail(), $group)->assertForbidden();

    $nameBefore = $row($this->writer, $group)['name'];
    $leave($this->reader, $group)->assertOk();
    expect($row($this->reader, $group))->toBeNull()
        ->and($group->isDirectVisibleTo($this->reader->fresh()))->toBeFalse()
        ->and($row($this->writer, $group))->not->toBeNull()
        ->and($row($this->writer, $group)['name'])->toBe($nameBefore)->toContain('Reader Person')
        ->and(collect(\App\Actions\Chat\Staff\Json\GetSlackChannelMembers::run($group))->pluck('user_id')->all())->toContain($this->reader->id);
    Event::assertDispatched(\App\Events\BroadcastSlackChannelRead::class, fn ($event) => $event->channelIds === [$group->id] && $event->broadcastWith()['is_archived'] === true);
    $leave($this->reader, $group)->assertForbidden();

    $fromSlack("UWRITE{$this->s}", 5);
    $fromSlack("UREAD{$this->s}", -60);
    expect($row($this->reader, $group))->toBeNull();
    $fromSlack("UREAD{$this->s}", 10);
    expect($row($this->reader, $group)['unread_count'])->toBe(0);
    $fromSlack("UWRITE{$this->s}", 15);
    expect($row($this->reader, $group)['unread_count'])->toBe(1);
});

test('an opted-in member replies, edits and deletes in a Slack DM from Verba with their own token, stored once and never broadcast; the echo adds nothing; pins work too (HELP-5214); non-members and other writes are refused, INI-593', function () {
    Event::fake([SlackChannelMessageChanged::class, BroadcastPersonalNotification::class, \App\Events\SlackDirectMessageChanged::class]);
    Config::set('services.slack.team_id', 'T1');
    $dm = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    optInPrivately($this);

    actingAs($this->writer)->get(route('grp.chat.staff.direct.slack.show', $dm))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.write.allowed', true)->where('slack_channel.write.reason', null)->where('slack_channel.write.direct', true)->where('slack_channel.write.stand_in', false));

    ($this->send)($dm, 'Lunch at one?')->assertOk();
    $rows = ($this->messages)($dm);
    $post = ($this->posts)()->last()[0];
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->only(['slack_user_id', 'user_id', 'text', 'sent_from_aiku']))->toBe(['slack_user_id' => "UWRITE{$this->s}", 'user_id' => $this->writer->id, 'text' => 'Lunch at one?', 'sent_from_aiku' => true])
        ->and($post->header('Authorization')[0])->toBe('Bearer '.$this->token)
        ->and($post['channel'])->toBe($dm->slack_id)
        ->and($post['username'] ?? null)->toBeNull()
        ->and(($this->kinds)())->toBe([]);
    $announced = fn () => Event::dispatched(\App\Events\SlackDirectMessageChanged::class)->map(fn (array $args) => $args[0]->kind)->values()->all();
    $event     = Event::dispatched(\App\Events\SlackDirectMessageChanged::class)->first()[0];
    expect($announced())->toBe(['new'])
        ->and($event->broadcastWith()['message'])->toBeNull()
        ->and($event->broadcastWith()['user_id'])->toBe($this->writer->id)
        ->and(collect($event->broadcastOn())->map(fn ($channel) => $channel->name)->sort()->values()->all())->toBe(collect(['private-grp.slack-direct.'.$this->writer->id, 'private-grp.slack-direct.'.$this->reader->id])->sort()->values()->all());

    $ts       = $rows[0]->ts;
    $fromApp  = ['type' => 'message', 'channel' => $dm->slack_id, 'channel_type' => 'im', 'user' => "UWRITE{$this->s}", 'bot_id' => 'B0AIKU', 'app_id' => 'A0AIKU', 'text' => 'Lunch at one?', 'ts' => $ts];
    $byWriter = ['team_id' => 'T1', 'user_id' => "UWRITE{$this->s}", 'is_bot' => false];
    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->handle($fromApp, $byWriter, \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());
    expect(($this->messages)($dm))->toHaveCount(1)
        ->and(($this->messages)($dm)[0]->sent_from_aiku)->toBeTrue()
        ->and($announced())->toBe(['new', 'changed']);

    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->handle(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $dm->slack_id, 'channel_type' => 'im', 'message' => [...$fromApp, 'text' => 'Lunch at half one?', 'edited' => ['ts' => sprintf('%d.000005', now()->timestamp)]]], $byWriter, \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());
    expect(($this->messages)($dm)[0]->text)->toBe('Lunch at half one?');
    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->handle([...$fromApp, 'ts' => sprintf('%d.000077', now()->timestamp), 'subtype' => 'bot_message', 'text' => 'an app speaking'], $byWriter, \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());
    \App\Actions\Chat\Staff\Slack\StoreSlackDirectMessage::make()->handle([...$fromApp, 'ts' => sprintf('%d.000078', now()->timestamp), 'user' => "UNOBODY{$this->s}", 'text' => 'an unknown app user'], $byWriter, \App\Actions\Chat\Staff\Slack\SlackWorkspace::main());
    expect(($this->messages)($dm))->toHaveCount(1);

    Http::fake([
        'slack.com/api/chat.update' => Http::response(['ok' => true, 'channel' => $dm->slack_id, 'ts' => $ts, 'text' => 'Lunch at two?', 'message' => ['text' => 'Lunch at two?', 'edited' => ['user' => "UWRITE{$this->s}", 'ts' => sprintf('%d.000009', now()->timestamp)]]]),
        'slack.com/api/chat.delete' => Http::response(['ok' => true, 'channel' => $dm->slack_id, 'ts' => $ts]),
    ]);
    actingAs($this->writer)->patchJson(route('grp.chat.staff.slack.messages.update', ['slackChannel' => $dm->id]), ['ts' => $ts, 'text' => 'Lunch at two?', 'format' => 'readable'])->assertOk();
    $edited = SlackMessage::where('slack_channel_id', $dm->id)->where('ts', $ts)->sole();
    expect($edited->text)->toBe('Lunch at two?')
        ->and($edited->versions()->count())->toBe(2);

    Http::fake(['slack.com/api/reactions.add' => Http::response(['ok' => true])]);
    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.reactions.toggle', ['slackChannel' => $dm->id]), ['ts' => $ts, 'name' => 'eyes', 'add' => true])->assertOk()
        ->assertJsonPath('message.my_reactions', ['eyes']);
    $reacted = Http::recorded(fn (Request $request) => str_contains($request->url(), 'reactions.add'))->last()[0];
    expect($reacted->header('Authorization')[0])->toBe('Bearer '.$this->token)
        ->and($reacted['channel'])->toBe($dm->slack_id)
        ->and($edited->reactions()->pluck('name', 'slack_user_id')->all())->toBe(["UWRITE{$this->s}" => 'eyes'])
        ->and(Arr::last($announced()))->toBe('changed');

    Config::set('services.slack.signing_secret', 'shh');
    $webhook = function (array $event, string $deliveredBy) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event, 'authorizations' => [['team_id' => 'T1', 'user_id' => $deliveredBy, 'is_bot' => false]]]);
        $timestamp = (string) time();

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], ['HTTP_X_SLACK_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'), 'CONTENT_TYPE' => 'application/json'], $body);
    };
    $readerReacts = ['type' => 'reaction_added', 'user' => "UREAD{$this->s}", 'reaction' => 'tada', 'item' => ['type' => 'message', 'channel' => $dm->slack_id, 'ts' => $ts], 'event_ts' => sprintf('%d.000010', now()->timestamp)];
    $webhook($readerReacts, "UBOB{$this->s}")->assertOk();
    expect($edited->reactions()->where('name', 'tada')->exists())->toBeFalse();
    $webhook($readerReacts, "UWRITE{$this->s}")->assertOk();
    expect($edited->reactions()->where('name', 'tada')->exists())->toBeTrue();

    Http::fake(['slack.com/api/pins.add' => Http::response(['ok' => true])]);
    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.pin.toggle', ['slackChannel' => $dm->id]), ['ts' => $ts, 'pinned' => true])->assertOk()->assertJsonPath('message.is_pinned', true)->assertJsonPath('pinned_count', 1);
    $pinned = Http::recorded(fn (Request $request) => str_contains($request->url(), 'pins.add'))->last()[0];
    expect($pinned->header('Authorization')[0])->toBe('Bearer '.$this->token)
        ->and($pinned['channel'])->toBe($dm->slack_id)
        ->and(Arr::last($announced()))->toBe('changed');
    actingAs($this->bob)->postJson(route('grp.chat.staff.slack.pin.toggle', ['slackChannel' => $dm->id]), ['ts' => $ts, 'pinned' => false])->assertForbidden();
    $unpinned = ['type' => 'pin_removed', 'user' => "UREAD{$this->s}", 'channel_id' => $dm->slack_id, 'item' => ['type' => 'message', 'channel' => $dm->slack_id, 'message' => ['ts' => $ts, 'text' => 'words']]];
    $webhook($unpinned, "UBOB{$this->s}")->assertOk();
    expect(SlackMessage::where('slack_channel_id', $dm->id)->where('ts', $ts)->value('pinned_at'))->not->toBeNull();
    $webhook($unpinned, "UWRITE{$this->s}")->assertOk();
    expect(SlackMessage::where('slack_channel_id', $dm->id)->where('ts', $ts)->value('pinned_at'))->toBeNull();

    actingAs($this->writer)->deleteJson(route('grp.chat.staff.slack.messages.delete', ['slackChannel' => $dm->id]), ['ts' => $ts])->assertOk();
    expect(SlackMessage::withTrashed()->where('slack_channel_id', $dm->id)->where('ts', $ts)->sole()->trashed())->toBeTrue()
        ->and(array_slice($announced(), -2))->toBe(['changed', 'deleted']);

    \App\Actions\Chat\Staff\Slack\PurgeSlackDirectWords::run("UWRITE{$this->s}");
    $purged = SlackMessage::withTrashed()->where('slack_channel_id', $dm->id)->where('ts', $ts)->sole();
    expect($purged->text)->toBeNull()
        ->and($purged->data)->toBeNull()
        ->and($purged->versions()->count())->toBe(0);

    $sentBefore = ($this->posts)()->count();
    ($this->send)($dm, 'Not my chat', as: $this->bob)->assertForbidden();
    actingAs($this->bob)->get(route('grp.chat.staff.direct.slack.show', $dm))->assertForbidden();
    expect(($this->posts)()->count())->toBe($sentBefore)
        ->and(($this->messages)($dm))->toHaveCount(1);
});

test('without the private opt-in, or with a Slack connection that needs renewing, a Slack DM says why under the box and nothing reaches Slack, INI-593', function () {
    Config::set('services.slack.team_id', 'T1');
    $dm = slackDirectForSend($this, 'mpim', ["UWRITE{$this->s}", "UREAD{$this->s}", "UBOB{$this->s}"]);

    actingAs($this->writer)->get(route('grp.chat.staff.direct.slack.show', $dm))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.write.allowed', true)->where('slack_channel.write.reason', 'Turn on private conversations in your Slack settings to reply here')->where('slack_channel.write.direct', true));
    ($this->send)($dm, 'Hello all')->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Turn on private conversations in your Slack settings to reply here');

    optInPrivately($this)->forceFill(['needs_reconnect' => true])->save();
    actingAs($this->writer)->get(route('grp.chat.staff.direct.slack.show', $dm))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.write.reason', 'Reconnect your Slack account to reply here'));
    ($this->send)($dm, 'Hello all')->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Reconnect your Slack account to reply here');
    SlackConnection::where('user_id', $this->writer->id)->sole()->forceFill(['needs_reconnect' => false, 'revoked_at' => now()])->save();
    ($this->send)($dm, 'Hello all')->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Reconnect your Slack account to reply here');

    expect(($this->posts)())->toHaveCount(0)
        ->and(($this->messages)($dm))->toHaveCount(0);

    SlackConnection::where('user_id', $this->writer->id)->sole()->forceFill(['revoked_at' => null])->save();
    $closing = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    ($this->slack)(['ok' => false, 'error' => 'is_archived']);
    ($this->send)($closing, 'Are you there?')->assertUnprocessable()->assertJsonPath('errors.slack.0', 'This conversation is closed in Slack, the other person is no longer there.');
    expect($closing->refresh()->is_archived)->toBeTrue();
    actingAs($this->writer)->get(route('grp.chat.staff.direct.slack.show', $closing))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.write.reason', 'This conversation is closed in Slack, the other person is no longer there.')->where('slack_channel.write.connect_url', null));
});

test('a DM whose other person has left Slack refuses new messages before Slack is asked (Slack would accept them), and says so under the box; a group DM with a leaver stays open, HELP-5230', function () {
    Config::set('services.slack.team_id', 'T1');
    SlackUser::create(['slack_id' => "UGONE{$this->s}", 'real_name' => 'Gone Person', 'is_deleted' => true]);
    $gone  = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UGONE{$this->s}"]);
    $group = slackDirectForSend($this, 'mpim', ["UWRITE{$this->s}", "UREAD{$this->s}", "UGONE{$this->s}"]);
    optInPrivately($this);

    ($this->send)($gone, 'Are you there?')->assertUnprocessable()->assertJsonPath('errors.slack.0', 'This conversation is closed in Slack, the other person is no longer there.');
    expect(($this->posts)())->toHaveCount(0)
        ->and(($this->messages)($gone))->toHaveCount(0);

    actingAs($this->writer)->get(route('grp.chat.staff.direct.slack.show', $gone))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.write.reason', 'This conversation is closed in Slack, the other person is no longer there.'));
    actingAs($this->writer)->get(route('grp.chat.staff.direct.slack.show', $group))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.write.reason', null));

    $listed = collect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->channels($this->writer, direct: true))->keyBy('id');
    expect($listed[$gone->id]['is_closed'])->toBeTrue()
        ->and($listed[$group->id]['is_closed'])->toBeFalse();
});

test('People lists current staff by default and ex-staff on their filter, each with the viewer\'s own last DM linked, so a leaver\'s old DM is still found, HELP-5230', function () {
    Config::set('services.slack.team_id', 'T1');
    optInPrivately($this);
    SlackUser::create(['slack_id' => "UGONE{$this->s}", 'real_name' => "Gone {$this->s}", 'is_deleted' => true]);
    $gone = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UGONE{$this->s}"]);
    SlackMessage::create(['slack_channel_id' => $gone->id, 'ts' => '1765000000.000001', 'slack_user_id' => "UGONE{$this->s}", 'sent_at' => '2026-12-01 10:00:00']);
    $leaver = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'status' => false, 'contact_name' => "Leaver {$this->s}"]);
    $this->reader->forceFill(['contact_name' => "Current {$this->s}", 'nickname' => null])->save();
    $people = fn (array $query) => collect(actingAs($this->writer)->get(route('grp.chat.staff.people.index', $query))->assertOk()->viewData('page')['props']['people']['data'])->keyBy('name');

    $current = $people(['people_filter' => ['global' => $this->s]]);
    expect($current->keys()->all())->toBe(["Current {$this->s}"])
        ->and($current["Current {$this->s}"]['last_dm'])->toBeNull();

    $exStaff = $people(['people_filter' => ['global' => $this->s], 'people_elements' => ['state' => 'ex_staff']]);
    expect($exStaff->keys()->sort()->values()->all())->toBe(["Gone {$this->s}", "Leaver {$this->s}"])
        ->and($exStaff["Gone {$this->s}"]['last_dm']['url'])->toBe(route('grp.chat.staff.direct.slack.show', $gone->id))
        ->and($exStaff["Leaver {$this->s}"]['last_dm'])->toBeNull()
        ->and($exStaff["Leaver {$this->s}"]['user_id'])->toBe($leaver->id);

    $sameName = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'status' => false, 'contact_name' => "Same Name {$this->s}"]);
    SlackUser::create(['slack_id' => "USAME{$this->s}", 'real_name' => "Same Name {$this->s}", 'is_deleted' => true]);
    $sameDm = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "USAME{$this->s}"]);
    SlackMessage::create(['slack_channel_id' => $sameDm->id, 'ts' => '1765000000.000002', 'slack_user_id' => "USAME{$this->s}", 'sent_at' => '2026-11-20 10:00:00']);
    User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'status' => false, 'contact_name' => "Mail Person {$this->s}", 'email' => "mail-{$this->s}@example.com"]);
    SlackUser::create(['slack_id' => "UMAIL{$this->s}", 'real_name' => "Mailer {$this->s}", 'email' => "MAIL-{$this->s}@example.com", 'is_deleted' => true]);
    User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'status' => false, 'contact_name' => "First {$this->s} Surname"]);
    SlackUser::create(['slack_id' => "UFIRST{$this->s}", 'real_name' => "First {$this->s}", 'is_deleted' => true]);

    $merged = $people(['people_filter' => ['global' => $this->s], 'people_elements' => ['state' => 'ex_staff']]);
    expect($merged->keys()->sort()->values()->all())->toBe(["First {$this->s}", "First {$this->s} Surname", "Gone {$this->s}", "Leaver {$this->s}", "Mail Person {$this->s}", "Same Name {$this->s}"])
        ->and($merged["Same Name {$this->s}"]['user_id'])->toBe($sameName->id)
        ->and($merged["Same Name {$this->s}"]['last_dm']['url'])->toBe(route('grp.chat.staff.direct.slack.show', $sameDm->id));

    actingAs($this->bob)->get(route('grp.chat.staff.people.index', ['people_filter' => ['global' => $this->s], 'people_elements' => ['state' => 'ex_staff']]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('people.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['last_dm'] === null)));
});

test('starting a chat in Verba opens the Slack DM or group DM with those people, or opens one in Slack, whenever the starter is opted in, even over an older Verba DM, which then points to it; a call, a named chat, someone without a Slack person, a starter not opted in or Slack failing get a Verba chat, INI-593', function () {
    Config::set('services.slack.team_id', 'T1');
    $dm      = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UREAD{$this->s}"]);
    $start   = fn (array $with, bool $preferSlack = true, array $extra = []) => actingAs($this->writer)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => array_map(fn (User $user) => $user->id, $with), 'prefer_slack' => $preferSlack, ...$extra]);
    $verbaDm = fn (User $with) => \App\Models\Chat\StaffConversation::where('dm_key', \App\Models\Chat\StaffConversation::dmKey([$this->writer->id, $with->id]))->first();
    $opened   = null;
    $openFails = false;
    Http::fake(['slack.com/api/conversations.open' => function (Request $request) use (&$opened, &$openFails) {
        $opened = $request['users'];
        if ($openFails) {
            return Http::response(['ok' => false, 'error' => 'ratelimited']);
        }

        return Http::response(str_contains($request['users'], ',') ? ['ok' => true, 'channel' => ['id' => "GMP{$this->s}"]] : ['ok' => true, 'channel' => ['id' => "DBOB{$this->s}"]]);
    }]);
    optInPrivately($this);

    $start([$this->reader], preferSlack: false)->assertSuccessful()->assertJsonMissingPath('slack_direct');
    $older = $verbaDm($this->reader);
    expect($older)->not->toBeNull();

    $start([$this->reader])->assertOk()->assertJsonPath('slack_direct.id', $dm->id)->assertJsonPath('slack_direct.url', route('grp.chat.staff.direct.slack.show', $dm->id));
    expect($opened)->toBeNull();
    $pointer = function (User $viewer) use ($older): ?string {
        $request = \Illuminate\Http\Request::create('/');
        $request->setUserResolver(fn () => $viewer);

        return (new \App\Http\Resources\Chat\StaffConversationResource($older->fresh('participants')))->toArray($request)['slack_direct_url'];
    };
    expect($pointer($this->writer))->toBe(route('grp.chat.staff.direct.slack.show', $dm->id))
        ->and($pointer($this->reader))->toBe(route('grp.chat.staff.direct.slack.show', $dm->id))
        ->and($pointer($this->bob))->toBeNull();
    $start([$this->reader], preferSlack: false)->assertSuccessful()->assertJsonMissingPath('slack_direct');
    $start([$this->reader], extra: ['name' => 'Planning'])->assertUnprocessable()->assertJsonValidationErrors('user_ids');
    $readerInVerba = SlackConnection::create(['user_id' => $this->reader->id, 'slack_user_id' => "UREAD{$this->s}", 'team_id' => 'T1', 'token' => 'xoxp-reader-'.$this->s, 'scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES]), 'connected_at' => now(), 'private_consented_at' => now()]);
    $start([$this->reader], extra: ['name' => 'Planning'])->assertSuccessful()->assertJsonMissingPath('slack_direct');
    $readerInVerba->delete();

    $response = $start([$this->bob])->assertOk();
    $bobDm    = SlackChannel::where('slack_id', "DBOB{$this->s}")->sole();
    expect($opened)->toBe("UBOB{$this->s}")
        ->and($response->json('slack_direct.id'))->toBe($bobDm->id)
        ->and($bobDm->direct_type)->toBe('im')
        ->and($bobDm->members()->pluck('slack_user_id')->sort()->values()->all())->toBe(collect(["UBOB{$this->s}", "UWRITE{$this->s}"])->sort()->values()->all());

    $group = $start([$this->reader, $this->bob])->assertOk();
    $mpim  = SlackChannel::where('slack_id', "GMP{$this->s}")->sole();
    expect(collect(explode(',', $opened))->sort()->values()->all())->toBe(collect(["UREAD{$this->s}", "UBOB{$this->s}"])->sort()->values()->all())
        ->and($group->json('slack_direct.id'))->toBe($mpim->id)
        ->and($mpim->direct_type)->toBe('mpim')
        ->and($mpim->members()->count())->toBe(3);

    $start([$this->user])->assertSuccessful()->assertJsonMissingPath('slack_direct');
    $openFails = true;
    $start([$this->reader, $this->bob])->assertSuccessful()->assertJsonMissingPath('slack_direct');

    SlackConnection::where('user_id', $this->writer->id)->sole()->endPrivateConsent('withdrawn');
    $start([$this->reader])->assertSuccessful()->assertJsonMissingPath('slack_direct');
});

test('a DM of another workspace is answered only with the person\'s own token and yes there, and starting a chat or a Verbation uses a workspace everyone is in, else a Verba chat, INI-629', function () {
    Config::set('services.slack.team_id', 'T1');
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    $addAwa = fn (User $user, string $key) => SlackUser::create(['slack_id' => "U{$key}AWA{$this->s}", 'user_id' => $user->id, 'email' => $user->email, 'real_name' => "$key at AW", 'data' => ['team_id' => 'TAWA']])->slack_id;
    $mine    = $addAwa($this->writer, 'WRITE');
    $awaOnly = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $theirs  = $addAwa($awaOnly, 'ONLY');
    $dm      = slackDirectForSend($this, 'im', [$mine, $theirs]);
    $dm->update(['slack_team_id' => 'TAWA']);
    $opened = [];
    Http::fake([
        'slack.com/api/conversations.open'   => function (Request $request) use (&$opened) {
            $opened[] = [$request['users'], $request->header('Authorization')[0]];

            return Http::response(['ok' => true, 'channel' => ['id' => 'D'.count($opened).$this->s]]);
        },
        'slack.com/api/conversations.create' => Http::response(['ok' => true, 'channel' => ['id' => "GVERB{$this->s}", 'name' => 'aw-plan']]),
        'slack.com/api/conversations.invite' => Http::response(['ok' => true]),
    ]);
    $start = fn (array $with) => actingAs($this->writer)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => array_map(fn (User $user) => $user->id, $with), 'prefer_slack' => true])->assertSuccessful();

    optInPrivately($this);
    ($this->send)($dm, 'Main yes only')->assertUnprocessable();
    $start([$awaOnly])->assertJsonMissingPath('slack_direct');
    expect(($this->posts)())->toHaveCount(0)->and($opened)->toBe([]);

    $awa = SlackConnection::create(['user_id' => $this->writer->id, 'slack_user_id' => $mine, 'team_id' => 'TAWA', 'token' => 'xoxp-awa-'.$this->s, 'scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES]), 'connected_at' => now()]);
    $awa->grantPrivateConsent('v-test', 't-test');
    ($this->slack)(function (Request $request) use ($mine) {
        $ts     = sprintf('%d.%06d', now()->timestamp, ++$this->nextTs);
        $author = $request->header('Authorization')[0] === 'Bearer xoxp-awa-'.$this->s ? $mine : "UWRITE{$this->s}";

        return Http::response(['ok' => true, 'channel' => $request['channel'], 'ts' => $ts, 'message' => ['type' => 'message', 'user' => $author, 'text' => $request['text'], 'ts' => $ts]]);
    });
    ($this->send)($dm, 'Hello from Verba')->assertOk();
    expect(($this->posts)()->last()[0]->header('Authorization')[0])->toBe('Bearer xoxp-awa-'.$this->s)
        ->and(($this->messages)($dm)->last()->only(['slack_user_id', 'text']))->toBe(['slack_user_id' => $mine, 'text' => 'Hello from Verba']);
    ($this->send)($dm, 'Not a member', as: $this->reader)->assertForbidden();

    $start([$awaOnly])->assertJsonPath('slack_direct.id', $dm->id);
    $start([$this->reader]);
    $start([$this->reader, $awaOnly])->assertJsonMissingPath('slack_direct');
    expect($opened)->toBe([["UREAD{$this->s}", 'Bearer '.$this->token]]);

    $verbation = \App\Actions\Chat\Staff\Slack\Write\StoreSlackPrivateChannel::make()->handle($this->writer, 'AW plan', [$awaOnly->id]);
    expect($verbation->slack_team_id)->toBe('TAWA')
        ->and($verbation->members()->pluck('slack_user_id')->sort()->values()->all())->toBe(collect([$mine, $theirs])->sort()->values()->all())
        ->and(Http::recorded(fn (Request $request) => str_contains($request->url(), 'conversations.create'))->last()[0]->header('Authorization')[0])->toBe('Bearer xoxp-awa-'.$this->s);

    $chat = StaffConversation::where('dm_key', StaffConversation::dmKey([$this->writer->id, $awaOnly->id]))->sole();
    $route = fn () => \App\Actions\Chat\Staff\GetStaffDirectRoute::run($chat, $this->writer, \App\Actions\Chat\Staff\Json\GetStaffConversationSlackMessages::slackDirectOf($chat, $this->writer));
    expect(\App\Actions\Chat\Staff\Json\GetStaffConversationSlackMessages::slackDirectOf($chat, $this->writer)?->id)->toBe($dm->id)
        ->and($route())->toBe('aiku');
    SlackConnection::create(['user_id' => $awaOnly->id, 'slack_user_id' => $theirs, 'team_id' => 'TAWA', 'token' => 'xoxp-awa-only-'.$this->s, 'scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES]), 'connected_at' => now()])
        ->grantPrivateConsent('v-test', 't-test');
    expect($route())->toBe('slack');

    Config::set('services.slack.other_workspaces', []);
    ($this->send)($dm, 'Workspace gone')->assertForbidden();
    expect(($this->posts)())->toHaveCount(1);
});

test('a DM between two workspaces, or stored without its workspace, is written and reacted to with the account the person has in it, not with a main yes they never gave; the header gives no reason then', function () {
    Config::set('services.slack.team_id', 'T1');
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    $mine = SlackUser::create(['slack_id' => "UMIXAWA{$this->s}", 'user_id' => $this->writer->id, 'email' => $this->writer->email, 'real_name' => 'Writer at AW', 'data' => ['team_id' => 'TAWA']])->slack_id;
    $dm   = slackDirectForSend($this, 'im', [$mine, "UREAD{$this->s}"]);
    expect($dm->slack_team_id)->toBeNull();
    SlackConnection::create(['user_id' => $this->writer->id, 'slack_user_id' => $mine, 'team_id' => 'TAWA', 'token' => 'xoxp-mix-'.$this->s, 'scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES]), 'connected_at' => now()])
        ->grantPrivateConsent('v-test', 't-test');
    ($this->slack)(function (Request $request) use ($mine) {
        $ts = sprintf('%d.%06d', now()->timestamp, ++$this->nextTs);

        return Http::response(['ok' => true, 'channel' => $request['channel'], 'ts' => $ts, 'message' => ['type' => 'message', 'user' => $mine, 'text' => $request['text'], 'ts' => $ts]]);
    });
    Http::fake(['slack.com/api/reactions.add' => Http::response(['ok' => true])]);

    expect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->directWriteState($this->writer, $dm)['reason'])->toBeNull();
    ($this->send)($dm, 'Across workspaces')->assertOk();
    $ts = ($this->messages)($dm)->last()->ts;
    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.reactions.toggle', ['slackChannel' => $dm->id]), ['ts' => $ts, 'name' => 'eyes', 'add' => true])->assertOk();

    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), 'slack.com/api/'))->map(fn (array $pair) => $pair[0]->header('Authorization')[0])->unique()->values()->all())->toBe(['Bearer xoxp-mix-'.$this->s]);
});

test('a public channel shared between two workspaces is written and reacted to with the account the person has in it when they have none in its own workspace, so no stand-in and no reason, HELP-5208', function () {
    Config::set('services.slack.team_id', 'T1');
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    SlackConnection::where('user_id', $this->writer->id)->delete();
    SlackUser::where('user_id', $this->writer->id)->update(['user_id' => null]);
    $mine = SlackUser::create(['slack_id' => "USHAREDAWA{$this->s}", 'user_id' => $this->writer->id, 'email' => $this->writer->email, 'real_name' => 'Writer at AW', 'data' => ['team_id' => 'TAWA']])->slack_id;
    $this->general->members()->create(['slack_user_id' => $mine]);
    SlackConnection::create(['user_id' => $this->writer->id, 'slack_user_id' => $mine, 'team_id' => 'TAWA', 'token' => 'xoxp-shared-'.$this->s, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
    ($this->slack)(function (Request $request) use ($mine) {
        $ts = sprintf('%d.%06d', now()->timestamp, ++$this->nextTs);

        return Http::response(['ok' => true, 'channel' => $request['channel'], 'ts' => $ts, 'message' => ['type' => 'message', 'user' => $mine, 'text' => $request['text'], 'ts' => $ts]]);
    });
    Http::fake(['slack.com/api/reactions.add' => Http::response(['ok' => true])]);

    $state = \App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::make()->writeState($this->writer, $this->general);
    expect($state['reason'])->toBeNull()->and($state['stand_in'])->toBeFalse();
    ($this->send)($this->general, 'Across the shared channel')->assertOk();
    $ts = ($this->messages)($this->general)->last()->ts;
    actingAs($this->writer)->postJson(route('grp.chat.staff.slack.reactions.toggle', ['slackChannel' => $this->general->id]), ['ts' => $ts, 'name' => 'eyes', 'add' => true])->assertOk();

    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), 'slack.com/api/'))->map(fn (array $pair) => $pair[0]->header('Authorization')[0])->unique()->values()->all())->toBe(['Bearer xoxp-shared-'.$this->s]);
});

test('a direct chat sends to Slack only when both people opted in, whatever the browser asks; it opens a missing Slack DM once, a connection to renew keeps it on Slack with the reason, a closed DM goes back to aiku, and an unreachable Slack leaves nothing in aiku, INI-635', function () {
    Event::fake([SlackChannelMessageChanged::class, BroadcastPersonalNotification::class, \App\Events\SlackDirectMessageChanged::class]);
    Config::set('services.slack.team_id', 'T1');
    $opened = 0;
    $fails  = false;
    Http::fake(['slack.com/api/conversations.open' => function () use (&$opened, &$fails) {
        $opened++;

        return Http::response($fails ? ['ok' => false, 'error' => 'ratelimited'] : ['ok' => true, 'channel' => ['id' => "DNEW{$this->s}"]]);
    }]);
    $chat = StaffConversation::create(['group_id' => $this->group->id, 'type' => 'dm', 'dm_key' => StaffConversation::dmKey([$this->writer->id, $this->reader->id])]);
    $chat->addParticipants([$this->writer->id, $this->reader->id]);
    $read = fn (array $query = []) => actingAs($this->writer)->getJson(route('grp.chat.staff.conversations.slack-messages.index', ['staffConversation' => $chat->ulid, ...$query]));
    $open = fn (?User $as = null) => actingAs($as ?? $this->writer)->postJson(route('grp.chat.staff.conversations.slack-direct.store', $chat->ulid));

    $read()->assertOk()->assertJsonPath('sends_to', 'aiku');
    $mine = optInPrivately($this);
    $read(['sends_to' => 'slack'])->assertOk()->assertJsonPath('sends_to', 'aiku');
    $open()->assertForbidden();

    $theirs = SlackConnection::create(['user_id' => $this->reader->id, 'slack_user_id' => "UREAD{$this->s}", 'team_id' => 'T1', 'token' => 'xoxp-reader-'.$this->s, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
    $read()->assertOk()->assertJsonPath('sends_to', 'aiku');
    $theirs->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);
    $read(['sends_to' => 'aiku'])->assertOk()->assertJsonPath('sends_to', 'slack')->assertJsonPath('channel', null);

    $fails = true;
    $open()->assertUnprocessable()->assertJsonValidationErrors('slack');
    $fails = false;
    $open($this->bob)->assertForbidden();
    expect($opened)->toBe(1);
    $open()->assertOk()->assertJsonPath('sends_to', 'slack');
    $open()->assertOk();
    $dm = SlackChannel::where('slack_id', "DNEW{$this->s}")->sole();
    expect($opened)->toBe(2);
    $read()->assertOk()->assertJsonPath('channel.id', $dm->id)->assertJsonPath('channel.write.reason', null);

    $key = Str::uuid()->toString();
    ($this->send)($dm, 'Sent once', key: $key)->assertOk();
    ($this->send)($dm, 'Sent once', key: $key)->assertOk();
    expect(($this->posts)())->toHaveCount(1)
        ->and(($this->messages)($dm))->toHaveCount(1)
        ->and($chat->messages()->count())->toBe(0);

    ($this->slack)(fn () => throw new ConnectionException('timeout'));
    $uncertain = Str::uuid()->toString();
    ($this->send)($dm, 'Maybe sent', key: $uncertain)->assertUnprocessable();
    $attempts = ($this->posts)()->count();
    ($this->slack)();
    ($this->send)($dm, 'Maybe sent', key: $uncertain)->assertUnprocessable();
    expect(($this->posts)()->count())->toBe($attempts)
        ->and($chat->messages()->count())->toBe(0)
        ->and(($this->messages)($dm))->toHaveCount(1);

    $mine->forceFill(['needs_reconnect' => true])->save();
    $read()->assertOk()->assertJsonPath('sends_to', 'slack')->assertJsonPath('channel.write.reason', __('Reconnect your Slack account to reply here'));
    $mine->forceFill(['needs_reconnect' => false])->save();

    $dm->update(['is_archived' => true]);
    $read()->assertOk()->assertJsonPath('sends_to', 'aiku')->assertJsonPath('channel.id', $dm->id);
    $dm->update(['is_archived' => false]);

    $theirs->endPrivateConsent('withdrawn');
    $read()->assertOk()->assertJsonPath('sends_to', 'aiku');
});

test('a message forwarded into a direct chat goes where a new message there goes: to Slack with its files when both people opted in, and nowhere when Slack refuses, else to aiku', function () {
    Event::fake([SlackChannelMessageChanged::class, BroadcastPersonalNotification::class, \App\Events\SlackDirectMessageChanged::class, \App\Events\StaffMessageSent::class]);
    \Illuminate\Support\Facades\Queue::fake();
    Config::set('services.slack.team_id', 'T1');
    Storage::fake(config('media-library.disk_name'));
    Storage::fake('local');
    $uploads = [];
    Http::fake([
        'slack.com/api/conversations.open'           => Http::response(['ok' => true, 'channel' => ['id' => "DFWD{$this->s}"]]),
        'slack.com/api/files.getUploadURLExternal'   => Http::response(['ok' => true, 'file_id' => 'FFWD'.$this->s, 'upload_url' => 'https://files.slack.com/upload/v1/x']),
        'files.slack.com/upload/*'                   => Http::response('OK'),
        'slack.com/api/files.completeUploadExternal' => function (Request $request) use (&$uploads) {
            $uploads[] = [$request['channel_id'], $request['initial_comment'], (is_string($request['files']) ? json_decode($request['files'], true) : $request['files'])[0]['title']];

            return Http::response(['ok' => true, 'files' => []]);
        },
    ]);
    $chatOf = function (array $users): StaffConversation {
        $chat = StaffConversation::create(['group_id' => $this->group->id, 'type' => 'dm', 'dm_key' => StaffConversation::dmKey(array_map(fn (User $user) => $user->id, $users))]);
        $chat->addParticipants(array_map(fn (User $user) => $user->id, $users));

        return $chat;
    };
    $source  = $chatOf([$this->writer, $this->bob]);
    $target  = $chatOf([$this->writer, $this->reader]);
    $words   = $source->messages()->create(['user_id' => $this->bob->id, 'body' => "*Hi* <@{$this->writer->id}> see [the sheet](https://x.test/a)", 'format' => 1]);
    $forward = fn (\App\Models\Chat\StaffMessage $message) => actingAs($this->writer)->postJson(route('grp.chat.staff.messages.forward', $message->id), ['conversation' => $target->ulid]);

    $forward($words)->assertSuccessful()->assertJsonPath('sends_to', 'aiku')->assertJsonPath('data.is_forwarded', true);
    expect($target->messages()->count())->toBe(1)->and(($this->posts)())->toHaveCount(0);

    $mine   = optInPrivately($this);
    $theirs = SlackConnection::create(['user_id' => $this->reader->id, 'slack_user_id' => "UREAD{$this->s}", 'team_id' => 'T1', 'token' => 'xoxp-reader-'.$this->s, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
    $theirs->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);

    $forward($words)->assertSuccessful()->assertJsonPath('sends_to', 'slack')->assertJsonPath('data.id', $words->id);
    expect($target->messages()->count())->toBe(1)
        ->and(($this->posts)()->last()[0]['channel'])->toBe("DFWD{$this->s}")
        ->and(($this->posts)()->last()[0]['text'])->toBe('_'.__('Forwarded')."_\n*Hi* @".\App\Actions\Chat\Staff\Text\WriteVerbaText::handleOf($this->writer).' see the sheet (https://x.test/a)');

    $sent = actingAs($this->writer)->post(route('grp.chat.staff.conversations.messages.store', $source), [
        'body'        => 'The quote',
        'attachments' => [UploadedFile::fake()->createWithContent('Quote.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n")],
    ], ['Accept' => 'application/json'])->assertSuccessful();
    $forward(\App\Models\Chat\StaffMessage::find($sent->json('data.id')))->assertSuccessful()->assertJsonPath('sends_to', 'slack');
    expect($uploads)->toBe([["DFWD{$this->s}", '_'.__('Forwarded')."_\nThe quote", 'Quote.pdf']])
        ->and($target->messages()->count())->toBe(1);

    $mine->forceFill(['needs_reconnect' => true])->save();
    $forward($words)->assertUnprocessable()->assertJsonValidationErrors('slack');
    expect($target->messages()->count())->toBe(1);
});

test('a V·Desk message is forwarded like a Verba one: a copy marked Forwarded with its own files, people named but never told, into aiku or to Slack where the chat sends, and refused when it cannot be read or a file is missing (verba-platforms.md M11)', function () {
    Event::fake([SlackChannelMessageChanged::class, BroadcastPersonalNotification::class, \App\Events\SlackDirectMessageChanged::class, \App\Events\StaffMessageSent::class]);
    \Illuminate\Support\Facades\Queue::fake();
    Config::set('services.slack.team_id', 'T1');
    Storage::fake(config('media-library.disk_name'));
    Storage::fake('local');
    Storage::fake(CopySlackMessageFile::LARGE_DISK);
    Storage::disk(CopySlackMessageFile::LARGE_DISK)->put("slack/FQ{$this->s}", "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    $uploads = [];
    Http::fake([
        'slack.com/api/conversations.open'           => Http::response(['ok' => true, 'channel' => ['id' => "DFWS{$this->s}"]]),
        'slack.com/api/files.getUploadURLExternal'   => Http::response(['ok' => true, 'file_id' => 'FFWS'.$this->s, 'upload_url' => 'https://files.slack.com/upload/v1/x']),
        'files.slack.com/upload/*'                   => Http::response('OK'),
        'slack.com/api/files.completeUploadExternal' => function (Request $request) use (&$uploads) {
            $uploads[] = [$request['channel_id'], $request['initial_comment'], (is_string($request['files']) ? json_decode($request['files'], true) : $request['files'])[0]['title']];

            return Http::response(['ok' => true, 'files' => []]);
        },
    ]);
    $target = StaffConversation::create(['group_id' => $this->group->id, 'type' => 'dm', 'dm_key' => StaffConversation::dmKey([$this->writer->id, $this->reader->id])]);
    $target->addParticipants([$this->writer->id, $this->reader->id]);
    $slackMessage = fn (SlackChannel $channel, string $ts, array $attributes = []) => SlackMessage::create(array_merge(['slack_channel_id' => $channel->id, 'ts' => $ts, 'slack_user_id' => "UBOB{$this->s}", 'user_id' => $this->bob->id, 'text' => '', 'sent_at' => now(), 'data' => []], $attributes));
    $words   = $slackMessage($this->general, '1700000001.000100', ['text' => "*Hi* <@UREAD{$this->s}> see <https://x.test/a|the sheet> &amp; <#CGENERAL{$this->s}|general> <!here>"]);
    $file    = $slackMessage($this->general, '1700000002.000100', ['text' => 'The quote', 'data' => ['files' => [['id' => "FQ{$this->s}", 'name' => 'Quote.pdf', 'mimetype' => 'application/pdf', 'size' => 70]]]]);
    SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "FQ{$this->s}", 'slack_message_id' => $file->id, 'name' => 'Quote.pdf', 'mime_type' => 'application/pdf', 'size' => 70, 'state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED, 'disk' => CopySlackMessageFile::LARGE_DISK, 'path' => "slack/FQ{$this->s}", 'is_private' => false]);
    $missing = $slackMessage($this->general, '1700000003.000100', ['text' => 'Lost', 'data' => ['files' => [['id' => "FLOST{$this->s}", 'name' => 'Lost.pdf', 'size' => 70]]]]);
    $deleted = $slackMessage($this->general, '1700000004.000100', ['text' => 'Gone', 'deleted_at' => now()]);
    $hidden  = $slackMessage($this->private, '1700000005.000100', ['text' => 'Secret']);
    $forward = fn (SlackMessage $message, ?User $as = null) => actingAs($as ?? $this->writer)->postJson(route('grp.chat.staff.slack.forward', ['slackChannel' => $message->slack_channel_id]), ['ts' => $message->ts, 'conversation' => $target->ulid]);

    $keyed = fn (string $key) => actingAs($this->writer)->postJson(route('grp.chat.staff.slack.forward', ['slackChannel' => $words->slack_channel_id]), ['ts' => $words->ts, 'conversation' => $target->ulid, 'idempotency_key' => $key]);
    $keyed('fwd-once')->assertSuccessful()->assertJsonPath('sends_to', 'aiku')->assertJsonPath('message.is_forwarded', true);
    $keyed('fwd-once')->assertSuccessful();
    expect($target->messages()->count())->toBe(1);
    $copy = $target->messages()->latest('id')->first();
    expect($copy->body)->toBe("*Hi* <@{$this->reader->id}> see [the sheet](https://x.test/a) & #general @here")
        ->and($copy->mentions ?? [])->toBe([])
        ->and($copy->is_forwarded)->toBeTrue()
        ->and(($this->posts)())->toHaveCount(0);

    $forward($file)->assertSuccessful()->assertJsonPath('sends_to', 'aiku');
    $withFile = $target->messages()->latest('id')->first();
    expect($withFile->body)->toBe('The quote')->and(collect($withFile->attachments)->pluck('name')->all())->toBe(['Quote.pdf']);

    $count = $target->messages()->count();
    $forward($missing)->assertUnprocessable()->assertJsonValidationErrors('files');
    $tooMany = $slackMessage($this->general, '1700000006.000100', ['text' => 'Six', 'data' => ['files' => array_map(fn (int $n) => ['id' => "FSIX{$n}{$this->s}", 'name' => "Sheet{$n}.pdf", 'size' => 70], range(1, 6))]]);
    $script  = $slackMessage($this->general, '1700000007.000100', ['text' => 'Script', 'data' => ['files' => [['id' => "FEXE{$this->s}", 'name' => 'tool.exe', 'size' => 70]]]]);
    $forward($tooMany)->assertUnprocessable()->assertJsonValidationErrors('files');
    $forward($script)->assertUnprocessable()->assertJsonValidationErrors('files');
    $forward($deleted)->assertForbidden();
    $forward($hidden)->assertForbidden();
    $forward($words, $this->bob)->assertForbidden();
    expect($target->messages()->count())->toBe($count);

    optInPrivately($this);
    $theirs = SlackConnection::create(['user_id' => $this->reader->id, 'slack_user_id' => "UREAD{$this->s}", 'team_id' => 'T1', 'token' => 'xoxp-reader-'.$this->s, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
    $theirs->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);

    $forward($words)->assertSuccessful()->assertJsonPath('sends_to', 'slack')->assertJsonPath('message', null);
    actingAs($this->writer)->postJson(route('grp.chat.staff.conversations.messages.store', $target), ['body' => 'Hello'])->assertUnprocessable()->assertJsonValidationErrors('slack');
    expect($target->messages()->count())->toBe($count);
    $open = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "COPT{$this->s}", 'name' => "opt-{$this->s}", 'is_public' => true, 'is_member' => true]);
    $writeOwn = ['allowed' => true, 'reason' => null, 'stand_in' => false];
    expect(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::deskOptions($open, $this->writer, $writeOwn, true))->toMatchArray(['can_add_people' => true, 'can_leave' => true, 'can_archive' => true, 'can_join' => false])
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::deskOptions($open, $this->writer, $writeOwn, false))->toMatchArray(['can_join' => true, 'can_leave' => false, 'can_add_people' => false])
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::deskOptions($this->private, $this->writer, $writeOwn, true))->each->toBeFalse()
        ->and(\App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::deskOptions($open, $this->reader, ['allowed' => true, 'reason' => 'not connected', 'stand_in' => false], true))->each->toBeFalse();
    expect(($this->posts)()->last()[0]['channel'])->toBe("DFWS{$this->s}")
        ->and(($this->posts)()->last()[0]['text'])->toBe('_'.__('Forwarded')."_\n*Hi* @Reader Person see the sheet (https://x.test/a) &amp; #general @here")
        ->and($target->messages()->count())->toBe($count);

    $forward($file)->assertSuccessful()->assertJsonPath('sends_to', 'slack');
    expect($uploads)->toBe([["DFWS{$this->s}", '_'.__('Forwarded')."_\nThe quote", 'Quote.pdf']]);
});

describe('Verba through MCP, INI-596', function () {
    beforeEach(function () {
        $this->verbaDm = StaffConversation::create(['group_id' => $this->group->id, 'type' => 'dm', 'dm_key' => "verba-{$this->s}", 'last_message_at' => now()]);
        $this->verbaDm->addParticipants([$this->writer->id, $this->reader->id]);
        $this->others = StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "Others {$this->s}", 'last_message_at' => now()]);
        $this->others->addParticipants([$this->reader->id, $this->bob->id]);
        $this->others->messages()->create(['user_id' => $this->bob->id, 'body' => "secret-{$this->s}"]);
        $this->keptPrivate = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GPRIV{$this->s}", 'name' => "hush-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
        $this->keptPrivate->members()->create(['slack_user_id' => "UWRITE{$this->s}"]);
        $this->bobDm = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DBOBREAD{$this->s}", 'direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false]);
        $this->bobDm->members()->createMany([['slack_user_id' => "UBOB{$this->s}"], ['slack_user_id' => "UREAD{$this->s}"]]);
        $this->tool = fn (string $tool, array $arguments = [], ?User $as = null) => AikuServer::actingAs($as ?? $this->writer)->tool($tool, $arguments);
        $this->bot = function (string $username): User {
            $bot = User::where('group_id', $this->group->id)->where('username', $username)->first()
                ?? User::create(['group_id' => $this->group->id, 'username' => $username, 'contact_name' => ucfirst($username), 'status' => true, 'language_id' => $this->writer->language_id]);
            User::whereKey($bot->id)->update(['is_bot' => true, 'status' => true]);

            return $bot->refresh();
        };
        $this->confirmToken = function (array $arguments): string {
            actingAs($this->writer);

            return json_decode((string) app(VerbaSendTool::class)->handle(new Laravel\Mcp\Request($arguments))->content(), true)['confirm_token'];
        };
    });

    test('lists and reads only what the user may read in Verba, the same answer for others\' and unknown ids', function () {
        ($this->tool)(VerbaTool::class)->assertOk()
            ->assertSee([$this->verbaDm->ulid, '"slack-'.$this->general->id.'"', '"slack-'.$this->keptPrivate->id.'"'])
            ->assertDontSee([$this->others->ulid, $this->others->name, '"slack-'.$this->private->id.'"', '"slack-'.$this->ignored->id.'"', '"slack-'.$this->bobDm->id.'"']);

        foreach ([$this->others->ulid, 'slack-'.$this->private->id, 'slack-'.$this->bobDm->id, 'slack-'.$this->gone->id, 'slack-999999999', 'nonsense'] as $id) {
            ($this->tool)(VerbaTool::class, ['conversation' => $id])->assertHasErrors(['No Verba conversation or V·Desk'])->assertDontSee("secret-{$this->s}");
        }
        ($this->tool)(VerbaTool::class, ['conversation' => 'slack-'.$this->keptPrivate->id])->assertOk()->assertSee('private_v_desk');
        ($this->tool)(VerbaTool::class, ['conversation' => 'slack-'.$this->keptPrivate->id], $this->reader)->assertHasErrors(['No Verba conversation or V·Desk']);
        ($this->tool)(VerbaTool::class, ['conversation' => $this->others->ulid], $this->bob)->assertOk()->assertSee("secret-{$this->s}");
    });

    test('sends a direct message to a colleague by username from the aiku bot with the name of who asked, started only on confirm, reused after, with a token for that person only', function () {
        $aiku   = ($this->bot)('aiku');
        $direct = fn () => StaffConversation::where('dm_key', StaffConversation::dmKey([$aiku->id, $this->bob->id]));
        $name   = $this->writer->contact_name ?: $this->writer->username;
        $send   = ['to' => '@'.mb_strtoupper($this->bob->username), 'text' => 'Please <b>test</b> INI-623'];
        $yes    = fn (array $arguments, string $token) => ($this->tool)(VerbaSendTool::class, [...$arguments, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'tell bob to test']);

        ($this->tool)(VerbaSendTool::class, $send)->assertOk()->assertSee(['Nothing was sent', '"from":"aiku"', ' via aiku\nPlease <b>test</b> INI-623', $this->bob->username]);
        expect($direct()->exists())->toBeFalse();

        $yes($send, 'made-up')->assertHasErrors(['confirm_token is unknown']);
        $yes([...$send, 'to' => $this->reader->username], ($this->confirmToken)($send))->assertHasErrors(['for another message']);
        $yes([...$send, 'text' => 'Something else'], ($this->confirmToken)($send))->assertHasErrors(['for another message']);
        expect($direct()->exists())->toBeFalse();

        $token = ($this->confirmToken)($send);
        $yes($send, $token)->assertOk()->assertSee($this->bob->chatName());
        $yes($send, $token)->assertHasErrors(['used']);
        $conversation = $direct()->sole();
        expect($conversation->type)->toBe('dm')
            ->and($conversation->participants->pluck('id')->sort()->values()->all())->toBe(collect([$aiku->id, $this->bob->id])->sort()->values()->all())
            ->and($conversation->messages()->sole()->only(['user_id', 'body']))->toBe(['user_id' => $aiku->id, 'body' => $name." via aiku\nPlease <b>test</b> INI-623"])
            ->and($conversation->hasParticipant($this->writer))->toBeFalse()
            ->and(StaffConversation::where('dm_key', StaffConversation::dmKey([$this->writer->id, $this->bob->id]))->exists())->toBeFalse();

        $second = [...$send, 'text' => 'Second'];
        $yes($second, ($this->confirmToken)($second))->assertOk();
        expect($direct()->sole()->messages()->count())->toBe(2)
            ->and(($this->posts)())->toHaveCount(0);
    });

    test('with can_use_mcp_verba_as_me the direct message comes from the person, in their own chat with the colleague, started if new (INI-666)', function () {
        ($this->bot)('aiku');
        User::whereKey($this->writer->id)->update(['can_use_mcp_verba_as_me' => true]);
        $this->writer->refresh();
        $own  = fn () => StaffConversation::where('dm_key', StaffConversation::dmKey([$this->writer->id, $this->bob->id]));
        $send = ['to' => $this->bob->username, 'text' => 'How is INI-460 going?'];

        ($this->tool)(VerbaSendTool::class, $send)->assertOk()->assertSee(['Nothing was sent', '"from":"'.$this->writer->username.'"'])->assertDontSee('via aiku');
        expect($own()->exists())->toBeFalse();

        ($this->tool)(VerbaSendTool::class, [...$send, 'confirm' => true, 'confirm_token' => ($this->confirmToken)($send), 'request_text' => 'ask bob'])->assertOk();
        $conversation = $own()->sole();
        expect($conversation->type)->toBe('dm')
            ->and($conversation->messages()->sole()->only(['user_id', 'body']))->toBe(['user_id' => $this->writer->id, 'body' => 'How is INI-460 going?']);

        $again = [...$send, 'text' => 'Thanks'];
        ($this->tool)(VerbaSendTool::class, [...$again, 'confirm' => true, 'confirm_token' => ($this->confirmToken)($again), 'request_text' => 'thank bob'])->assertOk();
        expect($own()->sole()->messages()->count())->toBe(2);
    });

    test('an assistant signed in as wayan sends as wayan, any other bot sends from aiku', function () {
        $aiku  = ($this->bot)('aiku');
        $wayan = ($this->bot)('wayan');
        $other = ($this->bot)("otherbot{$this->s}");
        $send  = ['to' => $this->bob->username, 'text' => 'Deployed'];
        $by    = function (User $as) use ($send): void {
            actingAs($as);
            $token = json_decode((string) app(VerbaSendTool::class)->handle(new Laravel\Mcp\Request($send))->content(), true)['confirm_token'];
            ($this->tool)(VerbaSendTool::class, [...$send, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'tell bob'], $as)->assertOk();
        };
        $last = fn (User $bot) => StaffConversation::where('dm_key', StaffConversation::dmKey([$bot->id, $this->bob->id]))->sole()->messages()->latest('id')->first();

        $by($wayan);
        expect($last($wayan)->only(['user_id', 'body']))->toBe(['user_id' => $wayan->id, 'body' => 'Deployed']);

        $by($other);
        expect($last($aiku)->user_id)->toBe($aiku->id)
            ->and($last($aiku)->body)->toEndWith(" via aiku\nDeployed");

        User::whereKey($aiku->id)->update(['status' => false]);
        ($this->tool)(VerbaSendTool::class, $send)->assertHasErrors(['missing or switched off']);
        User::whereKey($aiku->id)->update(['status' => true, 'is_bot' => false]);
        ($this->tool)(VerbaSendTool::class, $send)->assertHasErrors(['missing or switched off']);
        User::whereKey($aiku->id)->update(['is_bot' => true]);
    });

    test('a direct message by username is refused for people who cannot get one and for mixed targets', function () {
        $refused = fn (array $arguments, string $error) => ($this->tool)(VerbaSendTool::class, ['text' => 'hi', ...$arguments])->assertHasErrors([$error]);

        $refused(['to' => "nobody-{$this->s}"], 'No active colleague');
        $refused(['to' => $this->writer->username], 'No active colleague');
        User::whereKey($this->bob->id)->update(['status' => false]);
        $refused(['to' => $this->bob->username], 'No active colleague');
        User::whereKey($this->bob->id)->update(['status' => true, 'is_bot' => true]);
        $refused(['to' => $this->bob->username], 'No active colleague');
        User::whereKey($this->bob->id)->update(['is_bot' => false]);

        $refused([], 'either conversation or to');
        $refused(['to' => $this->bob->username, 'conversation' => $this->verbaDm->ulid], 'either conversation or to');
        $refused(['to' => $this->bob->username, 'reply_to' => 1], 'go with conversation');
        $refused(['to' => $this->bob->username, 'text' => "\u{E000}"], 'Write a message first');
    });

    test('someone who left reads up to the moment they left and cannot write', function () {
        $this->others->addParticipants([$this->writer->id]);
        $this->travelTo(now()->addMinute());
        $this->others->removeParticipants([$this->writer->id]);
        $this->travelTo(now()->addMinute());
        $this->others->messages()->create(['user_id' => $this->bob->id, 'body' => "after-{$this->s}"]);

        ($this->tool)(VerbaTool::class, ['conversation' => $this->others->ulid])->assertOk()->assertSee("secret-{$this->s}")->assertDontSee("after-{$this->s}");
        ($this->tool)(VerbaSendTool::class, ['conversation' => $this->others->ulid, 'text' => 'hello'])->assertHasErrors(['no longer in that conversation']);
        expect($this->others->messages()->where('body', 'hello')->exists())->toBeFalse();
    });

    test('sends to Verba and Slack only after confirm, through the existing actions, once, with no real mentions and nothing in the request log', function () {
        $verba = ['conversation' => $this->verbaDm->ulid, 'text' => 'Pallet <b>ready</b>'];
        ($this->tool)(VerbaSendTool::class, $verba)->assertOk()->assertSee(['Nothing was sent', '"text":"Pallet <b>ready</b>"']);
        expect($this->verbaDm->messages()->count())->toBe(0);

        ($this->tool)(VerbaSendTool::class, [...$verba, 'confirm' => true, 'confirm_token' => 'made-up', 'request_text' => 'yes'])->assertHasErrors(['confirm_token is unknown']);
        $token = ($this->confirmToken)($verba);
        ($this->tool)(VerbaSendTool::class, [...$verba, 'text' => 'Pallet gone', 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'])->assertHasErrors(['for another message']);
        $token = ($this->confirmToken)($verba);
        ($this->tool)(VerbaSendTool::class, [...$verba, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'tell reader the pallet is ready'])->assertOk();
        ($this->tool)(VerbaSendTool::class, [...$verba, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'tell reader the pallet is ready'])->assertHasErrors(['used']);
        expect($this->verbaDm->messages()->sole()->only(['user_id', 'body']))->toBe(['user_id' => $this->writer->id, 'body' => 'Pallet <b>ready</b>']);
        ($this->tool)(VerbaTool::class, ['conversation' => $this->verbaDm->ulid], $this->reader)->assertOk()->assertSee('Pallet <b>ready</b>');

        $slack = ['conversation' => 'slack-'.$this->general->id, 'text' => "Hi \u{E000}!channel\u{E000} and \u{E000}@UBOB{$this->s}\u{E000}"];
        ($this->tool)(VerbaSendTool::class, $slack)->assertOk()->assertSee('Slack, as the user');
        expect(($this->posts)())->toHaveCount(0);

        $token = ($this->confirmToken)($slack);
        ($this->tool)(VerbaSendTool::class, [...$slack, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'post it'])->assertOk();
        ($this->tool)(VerbaSendTool::class, [...$slack, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'post it'])->assertHasErrors(['used']);
        $posts = ($this->posts)();
        expect($posts)->toHaveCount(1)
            ->and($posts[0][0]['text'])->not->toContain('<!channel>')->not->toContain('<@UBOB')
            ->and($posts[0][0]->header('Authorization')[0])->toBe('Bearer '.$this->token);
        ($this->tool)(VerbaTool::class, ['conversation' => 'slack-'.$this->general->id])->assertOk()->assertSee('!channel');

        ($this->tool)(VerbaSendTool::class, ['conversation' => 'slack-'.$this->keptPrivate->id, 'text' => 'x'])->assertHasErrors(['read only'])->assertDontSee($this->keptPrivate->name);
        ($this->tool)(VerbaSendTool::class, ['conversation' => 'slack-'.$this->bobDm->id, 'text' => 'x'])->assertHasErrors(['No Verba conversation or V·Desk']);
        expect(($this->posts)())->toHaveCount(1);

        $request = Illuminate\Http\Request::create('/mcp/aiku', 'POST', content: json_encode(['method' => 'tools/call', 'params' => ['name' => 'verba_send', 'arguments' => ['conversation' => $this->verbaDm->ulid, 'message' => "words-{$this->s}", 'request_text' => "asked-{$this->s}"]]]));
        $request->setUserResolver(fn () => $this->writer);
        (new App\Http\Middleware\LogMcpRequest())->terminate($request, response('{}'));
        expect(App\Models\SysAdmin\McpRequest::where('user_id', $this->writer->id)->latest('id')->first()->arguments)->toBe(['conversation' => $this->verbaDm->ulid]);
    });

    test('only the aiku and wayan accounts write as Aiku, after confirm, into the one chat with Aiku that its notices also use, never a chat of its own', function () {
        $aiku      = User::where('group_id', $this->group->id)->where('username', 'aiku')->first()
            ?? User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'username' => 'aiku', 'is_bot' => true]);
        $assistant = App\Actions\Tasks\GetAikuAssistant::run($this->group->id);
        $notice    = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->reader, 'An earlier notice', '');
        $send      = ['aiku_to' => $this->reader->username, 'text' => 'Hello <b>from</b> Aiku'];

        $wayan     = User::where('group_id', $this->group->id)->where('username', 'wayan')->first()
            ?? User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'username' => 'wayan', 'is_bot' => true]);

        ($this->tool)(VerbaSendTool::class, $send)->assertHasErrors(['Only the aiku and wayan accounts']);
        ($this->tool)(VerbaSendTool::class, $send, $wayan)->assertOk()->assertSee(['Nothing was sent', 'Verba, as Aiku']);
        ($this->tool)(VerbaSendTool::class, [...$send, 'aiku_to' => $assistant->username], $aiku)->assertHasErrors(['No active colleague']);
        ($this->tool)(VerbaSendTool::class, [...$send, 'aiku_to' => 'nobody-'.$this->s], $aiku)->assertHasErrors(['No active colleague']);
        ($this->tool)(VerbaSendTool::class, $send, $aiku)->assertOk()->assertSee(['Nothing was sent', 'Verba, as Aiku', '"text":"Hello from Aiku"']);
        expect($notice->conversation->messages()->count())->toBe(1);

        actingAs($aiku);
        $token = json_decode((string) app(VerbaSendTool::class)->handle(new Laravel\Mcp\Request($send))->content(), true)['confirm_token'];
        ($this->tool)(VerbaSendTool::class, [...$send, 'aiku_to' => $this->bob->username, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'], $aiku)->assertHasErrors(['for another message']);
        $token = json_decode((string) app(VerbaSendTool::class)->handle(new Laravel\Mcp\Request($send))->content(), true)['confirm_token'];
        ($this->tool)(VerbaSendTool::class, [...$send, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'tell reader hello as aiku'], $aiku)->assertOk();
        ($this->tool)(VerbaSendTool::class, [...$send, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'tell reader hello as aiku'], $aiku)->assertHasErrors(['used']);

        $sent = $notice->conversation->messages()->latest('id')->first();
        expect($notice->conversation->messages()->count())->toBe(2)
            ->and($sent->only(['user_id', 'body']))->toBe(['user_id' => $assistant->id, 'body' => 'Hello from Aiku'])
            ->and($notice->conversation->isBotDirect())->toBeTrue()
            ->and(StaffConversation::whereHas('participants', fn ($query) => $query->whereKey($aiku->id))->whereHas('participants', fn ($query) => $query->whereKey($this->reader->id))->exists())->toBeFalse();

        expect($sent->is_important)->toBeTrue()->and($notice->fresh()->is_important)->toBeFalse()
            ->and(App\Actions\Chat\Staff\GetUnreadAikuMessage::run($this->reader))->toMatchArray(['id' => $sent->id, 'body' => 'Hello from Aiku'])
            ->and(App\Actions\Chat\Staff\GetUnreadAikuMessage::run($this->writer))->toBeNull();

        Config::set('services.slack.team_id', 'T1');
        optInPrivately($this);
        $toOptedIn = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->writer, 'For an opted-in person', '', '', true);
        expect(App\Actions\Chat\Staff\GetStaffDirectRoute::hasOptedIn($this->writer))->toBeTrue()
            ->and(App\Actions\Chat\Staff\GetUnreadAikuMessage::unread($this->writer)->whereKey($toOptedIn->id)->exists())->toBeTrue()
            ->and(App\Actions\Chat\Staff\GetUnreadAikuMessage::run($this->writer))->toBeNull();

        Illuminate\Support\Facades\Notification::fake();
        $this->travelTo(now()->addHours(3));
        expect(App\Actions\Chat\Staff\EmailUnreadAikuMessage::run($sent->id, $this->reader->id))->toBeTrue();
        Illuminate\Support\Facades\Notification::assertSentTo($this->reader, App\Notifications\AikuMessageNotification::class);

        actingAs($this->reader)->postJson(route('grp.chat.staff.conversations.read', $sent->conversation->ulid))->assertOk();
        expect(App\Actions\Chat\Staff\GetUnreadAikuMessage::run($this->reader))->toBeNull()
            ->and(App\Actions\Chat\Staff\EmailUnreadAikuMessage::run($sent->id, $this->reader->id))->toBeFalse();
    });

    test('verba-manage-tool deletes only what its user sent, in Verba and in Slack, and for the aiku account only what it wrote as Aiku', function () {
        $manage = fn (array $arguments, ?User $as = null) => ($this->tool)(App\Mcp\Tools\VerbaManageTool::class, ['action' => 'delete_message', ...$arguments], $as);
        $delete = function (array $arguments, ?User $as = null) use ($manage) {
            actingAs($as ?? $this->writer);
            $token = json_decode((string) app(App\Mcp\Tools\VerbaManageTool::class)->handle(new Laravel\Mcp\Request(['action' => 'delete_message', ...$arguments]))->content(), true)['confirm_token'];

            return $manage([...$arguments, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'delete it'], $as);
        };

        $in     = ['conversation' => $this->verbaDm->ulid];
        $mine   = App\Actions\Chat\Staff\SendStaffMessage::run($this->verbaDm, $this->writer, ['body' => 'Sent by mistake']);
        $theirs = App\Actions\Chat\Staff\SendStaffMessage::run($this->verbaDm, $this->reader, ['body' => 'Their own words']);
        $manage([...$in, 'message' => (string) $mine->id])->assertOk()->assertSee(['Nothing was changed', 'Sent by mistake']);
        expect($mine->fresh()->trashed())->toBeFalse();
        $manage([...$in, 'message' => (string) $theirs->id])->assertHasErrors(['cannot be deleted']);
        $manage([...$in, 'message' => (string) $mine->id], $this->bob)->assertHasErrors(['No Verba conversation or V·Desk'])->assertDontSee('Sent by mistake');
        $delete([...$in, 'message' => (string) $mine->id])->assertOk();
        expect($mine->fresh()->trashed())->toBeTrue()->and($theirs->fresh()->trashed())->toBeFalse();
        $manage([...$in, 'message' => (string) $mine->id])->assertHasErrors(['not in this conversation']);

        ($this->slack)();
        Http::fake(['slack.com/api/chat.delete' => Http::response(['ok' => true])]);
        $ts = ($this->send)($this->general, 'Wrong channel')->assertOk()->json('ts');
        $delete(['conversation' => 'slack-'.$this->general->id, 'message' => $ts])->assertOk();
        $foreign = SlackMessage::create(['slack_channel_id' => $this->general->id, 'ts' => '1700000000.000200', 'slack_user_id' => "UBOB{$this->s}", 'text' => 'Bob wrote this', 'sent_at' => now()]);
        $delete(['conversation' => 'slack-'.$this->general->id, 'message' => $foreign->ts])->assertHasErrors(['Nothing was changed']);
        expect($foreign->fresh()->trashed())->toBeFalse();
        $deleted = Http::recorded(fn (Request $request) => str_contains($request->url(), 'chat.delete'));
        expect($deleted)->toHaveCount(1)
            ->and($deleted->first()[0]['ts'])->toBe($ts)
            ->and(SlackMessage::where('slack_channel_id', $this->general->id)->where('ts', $ts)->exists())->toBeFalse();

        $aiku   = ($this->bot)('aiku');
        $other  = ($this->bot)("otherbot{$this->s}");
        $notice = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->reader, 'An automatic notice', '');
        $sent   = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->reader, 'Written as Aiku', '', '', true);
        $chat   = ['conversation' => $sent->conversation->ulid];
        $manage([...$chat, 'message' => (string) $notice->id], $aiku)->assertHasErrors(['No Verba conversation or V·Desk'])->assertDontSee('An automatic notice');
        $manage(['conversation' => $this->others->ulid, 'message' => (string) $sent->id], $aiku)->assertHasErrors(['No Verba conversation or V·Desk']);
        foreach ([$other, $this->writer] as $person) {
            $manage([...$chat, 'message' => (string) $sent->id], $person)->assertHasErrors(['No Verba conversation or V·Desk'])->assertDontSee('Written as Aiku');
        }
        $manage([...$chat, 'message' => (string) $sent->id], $this->reader)->assertHasErrors(['cannot be deleted']);
        $delete([...$chat, 'message' => (string) $sent->id], $aiku)->assertOk();
        expect($sent->fresh()->trashed())->toBeTrue()
            ->and($notice->fresh()->trashed())->toBeFalse()
            ->and(App\Actions\Chat\Staff\GetUnreadAikuMessage::run($this->reader))->toBeNull()
            ->and(App\Actions\Chat\Staff\EmailUnreadAikuMessage::run($sent->id, $this->reader->id))->toBeFalse();
    });

    test('the Aiku dock counts only the person\'s own unread Aiku messages and clears once they read their chat with Aiku', function () {
        expect(App\Actions\Chat\Staff\GetUnreadAikuMessage::dock($this->reader))->toBeNull();
        $sent = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->reader, 'Please check the stock count', '', '', true);
        App\Actions\Chat\Staff\SendStaffBotMessage::run($this->reader, 'An ordinary notice', '');
        $dockOf = fn (User $user) => actingAs($user)->get(route('grp.chat.staff.index'))->assertOk()->inertiaProps('aiku_dock');

        expect($dockOf($this->reader))->toBe(['count' => 1, 'ulid' => $sent->conversation->ulid])
            ->and($dockOf($this->writer))->toBeNull()
            ->and($sent->load('user')->is_important)->toBeTrue()
            ->and((new App\Http\Resources\Chat\StaffMessageResource($sent->load(App\Http\Resources\Chat\StaffMessageResource::RELATIONS)))->resolve()['is_important'])->toBeTrue();

        actingAs($this->reader)->postJson(route('grp.chat.staff.conversations.read', $sent->conversation->ulid))->assertOk();
        expect($dockOf($this->reader))->toBe(['count' => 0, 'ulid' => $sent->conversation->ulid]);
    });

    test('every grp page reads the Aiku modal and dock in one query each; the opt-in check waits for an unread Aiku message', function () {
        $queries = function (User $user): int {
            Illuminate\Support\Facades\DB::flushQueryLog();
            Illuminate\Support\Facades\DB::enableQueryLog();
            App\Actions\Chat\Staff\GetUnreadAikuMessage::run($user);
            App\Actions\Chat\Staff\GetUnreadAikuMessage::dock($user);
            $count = count(Illuminate\Support\Facades\DB::getQueryLog());
            Illuminate\Support\Facades\DB::disableQueryLog();

            return $count;
        };

        expect($queries($this->reader))->toBe(2);
        $sent = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->reader, 'Please check the stock count', '', '', true);
        expect($queries($this->reader))->toBeGreaterThan(2);

        actingAs($this->reader)->postJson(route('grp.chat.staff.conversations.read', $sent->conversation->ulid))->assertOk();
        expect($queries($this->reader))->toBe(2)
            ->and(App\Actions\Chat\Staff\GetUnreadAikuMessage::dock($this->reader))->toBe(['count' => 0, 'ulid' => $sent->conversation->ulid]);
    });

    test('searches public V·Desks only, reads a period, gives reactions, files and unread, all bounded, INI-457', function () {
        $word  = 'zebra'.strtolower($this->s);
        $start = now()->subDays(3)->startOfMinute();
        $store = fn (SlackChannel $channel, int $minute, string $text, array $data = [], array $extra = []) => SlackMessage::create(array_merge(['slack_channel_id' => $channel->id, 'ts' => sprintf('%d.000100', $start->timestamp + $minute * 60), 'slack_user_id' => "UBOB{$this->s}", 'text' => $text, 'sent_at' => $start->copy()->addMinutes($minute), 'data' => $data], $extra));

        foreach ([$this->keptPrivate, $this->private, $this->ignored, $this->bobDm] as $channel) {
            $store($channel, 1, "hidden $word");
        }
        $this->verbaDm->messages()->create(['user_id' => $this->reader->id, 'body' => "hidden $word"]);
        foreach (range(1, 25) as $minute) {
            $last = $store($this->general, $minute, "open $word $minute", [], []);
        }
        $last->reactions()->create(['name' => 'thumbsup', 'slack_user_id' => "UREAD{$this->s}"]);
        $last->update(['data' => ['files' => [['id' => 'FA1', 'name' => 'voice-message-1.webm', 'mode' => 'external', 'external_url' => 'https://files.test/voice'], ['id' => 'FA2', 'name' => 'plan.pdf', 'mode' => 'external', 'external_url' => 'https://files.test/plan']]]]);
        App\Actions\Chat\Staff\Slack\RefreshSlackMessageSearch::make()->handle(SlackMessage::with('slackUser')->where('text', 'like', "%$word%")->get());

        actingAs($this->writer);
        $call  = fn (array $arguments) => json_decode((string) app(VerbaTool::class)->handle(new Laravel\Mcp\Request($arguments))->content(), true);
        $first = $call(['search' => $word, 'limit' => 50]);
        expect($first['found'])->toHaveCount(20)
            ->and(array_unique(array_column($first['found'], 'conversation')))->toBe(['slack-'.$this->general->id])
            ->and($first['found'][0]['thread_ts'])->toBe($last->ts);
        expect($call(['search' => $word, 'cursor' => $first['next_cursor']])['found'])->toHaveCount(5);
        expect($call(['search' => $word, 'from' => $start->copy()->addMinutes(24)->setTimezone('+08:00')->toIso8601String()])['found'])->toHaveCount(2);

        foreach ([$this->verbaDm->ulid, 'slack-'.$this->keptPrivate->id] as $id) {
            ($this->tool)(VerbaTool::class, ['search' => $word, 'conversation' => $id])->assertHasErrors(['Only public V·Desks'])->assertDontSee('hidden');
        }
        ($this->tool)(VerbaTool::class, ['search' => $word, 'conversation' => 'slack-'.$this->bobDm->id])->assertHasErrors(['No Verba conversation or V·Desk']);
        ($this->tool)(VerbaTool::class, ['search' => 'a'])->assertHasErrors(['at least one word']);
        ($this->tool)(VerbaTool::class, ['conversation' => 'slack-'.$this->general->id, 'limit' => 51])->assertHasErrors();

        $period = $call(['conversation' => 'slack-'.$this->general->id, 'from' => $start->copy()->addMinutes(3)->toIso8601String(), 'to' => $start->copy()->addMinutes(6)->toIso8601String()]);
        expect(array_column($period['messages'], 'text'))->toBe(array_map(fn (int $minute) => "open $word $minute", range(3, 6)));

        $newest = $call(['conversation' => 'slack-'.$this->general->id, 'limit' => 1])['messages'][0];
        expect(array_values($newest['reactions']))->toBe([[$this->reader->chatName()]])
            ->and($newest['files'][0])->toMatchArray(['name' => 'voice-message-1.webm', 'voice' => true])->not->toHaveKey('url')
            ->and($newest['files'][1]['url'])->toBe('https://files.test/plan');

        $root = $store($this->general, 30, 'root', [], ['thread_ts' => sprintf('%d.000100', $start->timestamp + 30 * 60)]);
        $one  = $store($this->general, 31, 'reply one', [], ['thread_ts' => $root->ts]);
        $two  = $store($this->general, 32, 'reply two', [], ['thread_ts' => $root->ts]);
        $thread = $call(['conversation' => 'slack-'.$this->general->id, 'thread_ts' => $root->ts, 'limit' => 1]);
        expect(array_column($thread['messages'], 'ts'))->toBe([$root->ts, $one->ts]);
        expect(array_column($call(['conversation' => 'slack-'.$this->general->id, 'thread_ts' => $root->ts, 'limit' => 1, 'cursor' => $thread['next_cursor']])['messages'], 'ts'))->toBe([$two->ts]);

        $store($this->general, 33, "also sent $word", [], ['thread_ts' => $root->ts, 'subtype' => 'thread_broadcast']);
        App\Actions\Chat\Staff\Slack\RefreshSlackMessageSearch::make()->handle(SlackMessage::where('text', "also sent $word")->get());
        $hit = $call(['search' => "also $word"])['found'][0];
        expect($hit['thread_ts'])->toBe($root->ts);
        SlackMessage::where('text', "also sent $word")->delete();

        $message = $this->verbaDm->messages()->latest('id')->first();
        $message->reactions()->create(['user_id' => $this->reader->id, 'emoji' => '👍']);
        expect($call(['conversation' => $this->verbaDm->ulid])['messages'][0]['reactions'])->toBe(['👍' => [$this->reader->chatName()]]);
        expect($call(['conversation' => $this->verbaDm->ulid, 'to' => now()->subDay()->toIso8601String()])['messages'])->toBe([]);

        DB::table('slack_channel_reads')->insert(['slack_channel_id' => $this->general->id, 'user_id' => $this->writer->id, 'last_read_ts' => $last->ts]);
        expect(collect($call([])['public_v_desks'])->firstWhere('id', 'slack-'.$this->general->id)['unread'])->toBe(1)
            ->and(DB::table('slack_channel_reads')->where('user_id', $this->writer->id)->pluck('last_read_ts')->all())->toBe([$last->ts]);

        $request = Illuminate\Http\Request::create('/mcp/aiku', 'POST', content: json_encode(['method' => 'tools/call', 'params' => ['name' => 'verba-tool', 'arguments' => ['search' => $word, 'from' => '2026-11-28']]]));
        $request->setUserResolver(fn () => $this->writer);
        (new App\Http\Middleware\LogMcpRequest())->terminate($request, response('{}'));
        expect(App\Models\SysAdmin\McpRequest::where('user_id', $this->writer->id)->latest('id')->first()->arguments)->toBe(['from' => '2026-11-28']);
    });

    test('preferences are the user\'s own and star only what they can read', function () {
        ($this->tool)(VerbaPreferencesTool::class, ['pattern' => 'dots', 'colour' => 'sage', 'star' => ['slack-'.$this->general->id, $this->verbaDm->ulid], 'welcome_seen' => true])->assertOk()->assertSee('"after"');
        expect(Arr::get($this->writer->refresh()->settings, 'desk_starred'))->toBeNull();

        ($this->tool)(VerbaPreferencesTool::class, ['star' => [$this->others->ulid], 'confirm' => true, 'request_text' => 'star it'])->assertHasErrors(['this user can read']);
        ($this->tool)(VerbaPreferencesTool::class, ['star' => ['slack-'.$this->bobDm->id], 'confirm' => true, 'request_text' => 'star it'])->assertHasErrors(['this user can read']);
        ($this->tool)(VerbaPreferencesTool::class, ['pattern' => 'dots', 'colour' => 'sage', 'star' => ['slack-'.$this->general->id, $this->verbaDm->ulid], 'welcome_seen' => true, 'confirm' => true, 'request_text' => 'dots and sage'])->assertOk();

        $settings = $this->writer->refresh()->settings;
        expect(Arr::only($settings['chat_wallpaper'], ['pattern', 'colour']))->toEqual(['pattern' => 'dots', 'colour' => 'sage'])
            ->and($settings['desk_starred'])->toBe(['slack-'.$this->general->id, 'dm-'.$this->verbaDm->ulid])
            ->and($settings['verba_welcome_seen'])->toBeTrue()
            ->and(Arr::get($this->reader->refresh()->settings, 'desk_starred'))->toBeNull();

        ($this->tool)(VerbaPreferencesTool::class, ['wallpaper_conversation' => $this->others->ulid, 'pattern' => 'waves', 'confirm' => true, 'request_text' => 'x'])->assertHasErrors(['No Verba conversation or V·Desk']);
    });

    test('Verba settings are for Verba admins, public channels only, and the change is recorded as the admin', function () {
        ($this->tool)(VerbaChannelSettingsTool::class, [], $this->reader)->assertHasErrors(['Verba admins only']);

        $admin = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
        $admin->assignRole(App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value, $this->group));

        ($this->tool)(VerbaChannelSettingsTool::class, ['search' => $this->s], $admin)->assertOk()->assertSee($this->general->name)->assertDontSee([$this->keptPrivate->name, $this->private->name]);
        ($this->tool)(VerbaChannelSettingsTool::class, ['channel' => $this->keptPrivate->name, 'hidden' => true], $admin)->assertHasErrors(['No public V·Desk']);
        ($this->tool)(VerbaChannelSettingsTool::class, ['channel' => 'slack-'.$this->bobDm->id, 'hidden' => true], $admin)->assertHasErrors(['No public V·Desk']);

        $change = ['channel' => '#'.$this->general->name, 'hidden' => true, 'shows_to' => [$this->organisation->code]];
        ($this->tool)(VerbaChannelSettingsTool::class, $change, $admin)->assertOk()->assertSee('"before"');
        expect($this->general->refresh()->is_hidden_in_lists)->toBeFalse();

        ($this->tool)(VerbaChannelSettingsTool::class, [...$change, 'confirm' => true, 'request_text' => 'only for us, hidden'], $admin)->assertOk();
        expect($this->general->refresh()->is_hidden_in_lists)->toBeTrue()
            ->and($this->general->organisations()->pluck('organisations.id')->all())->toBe([$this->organisation->id])
            ->and(App\Models\Helpers\Audit::where('auditable_type', 'SlackChannel')->where('auditable_id', $this->general->id)->pluck('user_id')->unique()->all())->toBe([$admin->id]);
    });

    test('assistant accounts read and post as Aiku in a private V·Desk the Aiku Slack app is in, INI-638', function () {
        Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-main');
        Cache::forget('slack-bot-user-id:main');
        $posted = [];
        Http::fake(['slack.com/api/auth.test' => Http::response(['ok' => true, 'user_id' => "UAIKUBOT{$this->s}"])]);
        $this->slackAnswer = function (Request $request) use (&$posted) {
            $posted[] = $request->data() + ['token' => $request->header('Authorization')[0] ?? null];

            return Http::response(['ok' => true, 'ts' => '1700000000.000100']);
        };
        $wayan       = ($this->bot)('wayan');
        $withBot     = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GMGMT{$this->s}", 'name' => "mgmt-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
        $withBot->members()->create(['slack_user_id' => "UAIKUBOT{$this->s}"]);
        $archived    = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GARCH{$this->s}", 'name' => "old-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true, 'is_archived' => true]);
        $archived->members()->create(['slack_user_id' => "UAIKUBOT{$this->s}"]);
        $otherTeam   = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GOTHER{$this->s}", 'name' => "away-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_member' => true, 'slack_team_id' => 'TOTHER']);
        $otherTeam->members()->create(['slack_user_id' => "UAIKUBOT{$this->s}"]);
        $this->bobDm->members()->create(['slack_user_id' => "UAIKUBOT{$this->s}"]);

        ($this->tool)(VerbaTool::class, [], $wayan)->assertOk()->assertSee('"slack-'.$withBot->id.'"')
            ->assertDontSee(['"slack-'.$this->keptPrivate->id.'"', '"slack-'.$archived->id.'"', '"slack-'.$otherTeam->id.'"', '"slack-'.$this->bobDm->id.'"']);
        ($this->tool)(VerbaTool::class, ['conversation' => 'slack-'.$withBot->id], $wayan)->assertOk()->assertSee('private_v_desk');
        foreach ([$this->keptPrivate, $archived, $otherTeam, $this->bobDm] as $closed) {
            ($this->tool)(VerbaTool::class, ['conversation' => 'slack-'.$closed->id], $wayan)->assertHasErrors(['No Verba conversation or V·Desk']);
            ($this->tool)(VerbaSendTool::class, ['conversation' => 'slack-'.$closed->id, 'text' => 'Hi'], $wayan)->assertHasErrors(['No Verba conversation or V·Desk']);
        }
        ($this->tool)(VerbaTool::class, ['conversation' => 'slack-'.$withBot->id])->assertHasErrors(['No Verba conversation or V·Desk']);

        $send = ['conversation' => 'slack-'.$withBot->id, 'text' => 'Hi Quentin', 'thread_ts' => '1700000000.000001'];
        ($this->tool)(VerbaSendTool::class, $send, $wayan)->assertOk()->assertSee(['Nothing was sent', 'Slack, as Aiku']);
        expect($posted)->toBe([]);

        actingAs($wayan);
        $token = json_decode((string) app(VerbaSendTool::class)->handle(new Laravel\Mcp\Request($send))->content(), true)['confirm_token'];
        ($this->tool)(VerbaSendTool::class, [...$send, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'], $wayan)->assertOk()->assertSee(['"as":"Aiku"', '1700000000.000100']);
        expect($posted)->toHaveCount(1)
            ->and($posted[0])->toMatchArray(['channel' => "GMGMT{$this->s}", 'text' => 'Hi Quentin', 'thread_ts' => '1700000000.000001', 'token' => 'Bearer xoxb-main']);

        $completed = [];
        Http::fake([
            'slack.com/api/files.getUploadURLExternal'  => Http::response(['ok' => true, 'upload_url' => 'https://files.slack.com/upload/v1/x', 'file_id' => 'FDRAW']),
            'files.slack.com/upload/v1/x'               => Http::response('OK'),
            'slack.com/api/files.completeUploadExternal' => function (Request $request) use (&$completed) {
                $completed[] = $request->data();

                return Http::response(['ok' => true, 'files' => [['id' => 'FDRAW']]]);
            },
        ]);
        $uploadId = (string) Str::ulid();
        $disk     = Storage::disk(config('media-library.disk_name'));
        $disk->put(App\Actions\Helpers\Ticket\StoreTicketUpload::path($wayan->id, $uploadId).'/how-to.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $picture = [...$send, 'upload_id' => $uploadId, 'text' => 'See the drawing'];
        ($this->tool)(VerbaSendTool::class, $picture, $wayan)->assertOk()->assertSee(['how-to.png', 'Slack, as Aiku']);
        ($this->tool)(VerbaSendTool::class, [...$picture, 'conversation' => 'slack-'.$this->keptPrivate->id])->assertHasErrors(['upload_id works only']);
        ($this->tool)(VerbaSendTool::class, [...$picture, 'upload_id' => 'missing'], $wayan)->assertHasErrors(['No file uploaded']);

        actingAs($wayan);
        $token = json_decode((string) app(VerbaSendTool::class)->handle(new Laravel\Mcp\Request($picture))->content(), true)['confirm_token'];
        ($this->tool)(VerbaSendTool::class, [...$send, 'text' => 'See the drawing', 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'], $wayan)->assertHasErrors(['for another message']);
        $token = json_decode((string) app(VerbaSendTool::class)->handle(new Laravel\Mcp\Request($picture))->content(), true)['confirm_token'];
        ($this->tool)(VerbaSendTool::class, [...$picture, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'], $wayan)->assertOk()->assertSee('"as":"Aiku"');
        expect($completed)->toHaveCount(1)
            ->and($completed[0])->toMatchArray(['channel_id' => "GMGMT{$this->s}", 'initial_comment' => 'See the drawing', 'thread_ts' => '1700000000.000001'])
            ->and($posted)->toHaveCount(1)
            ->and($disk->allFiles(App\Actions\Helpers\Ticket\StoreTicketUpload::path($wayan->id, $uploadId)))->toBe([]);
    });
});

describe('scheduled messages and reminders, INI-471', function () {
    beforeEach(function () {
        $this->local    = fn (Illuminate\Support\Carbon $at) => $at->copy()->setTimezone($this->writer->timezone_name)->format('Y-m-d H:i');
        $this->schedule = fn (SlackChannel|StaffConversation $target, string $text, Illuminate\Support\Carbon $at, array $extra = [], ?User $as = null) => actingAs($as ?? $this->writer)->postJson(
            $target instanceof SlackChannel
                ? route('grp.chat.staff.slack.scheduled.store', ['slackChannel' => $target->id])
                : route('grp.chat.staff.conversations.scheduled.store', ['staffConversation' => $target->ulid]),
            ['text' => $text, 'send_at' => ($this->local)($at), ...$extra]
        );
        $this->bells = fn (User $user, string $type) => Illuminate\Notifications\DatabaseNotification::where('notifiable_id', $user->id)->get()->filter(fn ($bell) => $bell->data['type'] === $type)->values();
    });

    test('a message is kept with the person time, sent once at its minute as the person, and a later one waits', function () {
        ($this->slack)();
        $due   = ($this->schedule)($this->general, 'Morning team', now()->addMinutes(5))->assertCreated()->assertJsonPath('data.state', 'pending')->json('data.id');
        $later = ($this->schedule)($this->general, 'Afternoon team', now()->addHours(3))->assertCreated()->json('data.id');

        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();
        expect(($this->posts)())->toHaveCount(0);

        $this->travel(6)->minutes();
        $this->artisan('verba:send-due')->assertSuccessful();
        $this->artisan('verba:send-due')->assertSuccessful();

        $posts = ($this->posts)();
        expect($posts)->toHaveCount(1)
            ->and($posts[0][0]['text'])->toBe('Morning team')
            ->and($posts[0][0]->header('Authorization')[0])->toBe('Bearer '.$this->token);
        $sent = App\Models\Chat\StaffMessageSchedule::find($due);
        expect($sent->state)->toBe('sent')
            ->and($sent->slackMessage->text)->toBe('Morning team')
            ->and($sent->slackMessage->user_id)->toBe($this->writer->id)
            ->and(App\Models\Chat\StaffMessageSchedule::find($later)->state)->toBe('pending');
    });

    test('scheduling the same words again after they were sent makes a new one, a repeat of the same time does not, and a message Slack has is never posted twice (verba-platforms.md M9)', function () {
        ($this->slack)();
        $key   = ['idempotency_key' => 'same-words'];
        $first = ($this->schedule)($this->general, 'Morning team', now()->addMinutes(5), $key)->assertSuccessful()->json('data.id');
        expect(($this->schedule)($this->general, 'Morning team', now()->addMinutes(5), $key)->assertSuccessful()->json('data.id'))->toBe($first);
        $at = now()->addMinutes(5);
        $this->travel(6)->minutes();
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();
        expect(App\Models\Chat\StaffMessageSchedule::find($first)->state)->toBe('sent');

        $again = ($this->schedule)($this->general, 'Morning team', now()->addHours(3), $key)->assertSuccessful();
        expect($again->json('data.id'))->not->toBe($first)->and($again->json('data.state'))->toBe('pending');

        $posted = ($this->posts)()->count();
        $send   = fn () => actingAs($this->writer)->postJson(route('grp.chat.staff.slack.messages.store', ['slackChannel' => $this->general->id]), ['text' => 'Once only', 'idempotency_key' => 'lost-answer'])->assertOk();
        $send();
        $this->travel(30)->minutes();
        $send();
        expect(($this->posts)())->toHaveCount($posted + 1);
    });

    test('a later message may be as long as one sent now: Slack limit in Slack, Verba limit in Verba, also when its text is changed', function () {
        ($this->slack)();
        $id = ($this->schedule)($this->general, str_repeat('a', 12000), now()->addHour())->assertCreated()->json('data.id');
        ($this->schedule)($this->general, str_repeat('a', SendSlackMessage::MAX_LENGTH + 1), now()->addHour())->assertUnprocessable()->assertJsonValidationErrors('text');
        actingAs($this->writer)->patchJson(route('grp.chat.staff.scheduled.update', ['staffMessageSchedule' => $id]), ['text' => str_repeat('b', 13000), 'send_at' => ($this->local)(now()->addHours(2))])->assertOk();
        expect(App\Models\Chat\StaffMessageSchedule::find($id)->text)->toBe(str_repeat('b', 13000));

        $chat = App\Actions\Chat\Staff\StoreStaffConversation::run($this->writer, ['user_ids' => [$this->reader->id]]);
        ($this->schedule)($chat, str_repeat('a', App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage::MAX_STAFF_LENGTH + 1), now()->addHour())->assertUnprocessable()->assertJsonValidationErrors('text');
    });

    test('a later message tried again with its key is kept once, moved to the time picked now, and scheduled anew when the first was cancelled', function () {
        ($this->slack)();
        $chat    = App\Actions\Chat\Staff\StoreStaffConversation::run($this->writer, ['user_ids' => [$this->reader->id]]);
        $waiting = fn (string $text) => App\Models\Chat\StaffMessageSchedule::where('user_id', $this->writer->id)->where('text', $text)->where('state', 'pending')->count();

        foreach ([$this->general, $chat] as $target) {
            $text  = 'Once only '.class_basename($target).$this->s;
            $first = ($this->schedule)($target, $text, now()->addHour(), ['idempotency_key' => 'later-1'])->assertCreated()->json('data');
            $again = ($this->schedule)($target, $text, now()->addHours(3), ['idempotency_key' => 'later-1'])->assertOk()->json('data');
            expect($again['id'])->toBe($first['id'])
                ->and($again['send_at_local'])->toBe(($this->local)(now()->addHours(3)))
                ->and($waiting($text))->toBe(1);

            actingAs($this->writer)->deleteJson(route('grp.chat.staff.scheduled.cancel', ['staffMessageSchedule' => $first['id']]))->assertSuccessful();
            expect(($this->schedule)($target, $text, now()->addHour(), ['idempotency_key' => 'later-1'])->assertCreated()->json('data.id'))->not->toBe($first['id'])
                ->and($waiting($text))->toBe(1);
        }
    });

    test('a Slack DM can be scheduled to by an opted-in member, is listed under the other person\'s name, is sent as them at its minute, and switching private conversations off drops what is still waiting', function () {
        ($this->slack)();
        optInPrivately($this);
        $dm = slackDirectForSend($this, 'im', ["UWRITE{$this->s}", "UELSEWHERE{$this->s}"]);
        expect(fn () => App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage::ensureSendable($this->reader, $dm, null, 'x', false))->toThrow(Illuminate\Validation\ValidationException::class);

        $id = ($this->schedule)($dm, 'Later in our DM', now()->addMinutes(5))->assertCreated()->json('data.id');
        $kept = ($this->schedule)($dm, 'Much later', now()->addDays(2))->assertCreated()->json('data.id');
        expect(actingAs($this->writer)->getJson(route('grp.chat.staff.scheduled.index'))->assertOk()->json('data.0.target.name'))->toBe(App\Actions\Chat\Staff\UI\ShowStaffSlackChannels::directName($dm, $this->writer));

        $this->travel(6)->minutes();
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();
        expect(App\Models\Chat\StaffMessageSchedule::find($id)->state)->toBe('sent')
            ->and(($this->posts)()->last()[0]['text'])->toBe('Later in our DM')
            ->and(($this->posts)()->last()[0]['channel'])->toBe($dm->slack_id);

        App\Actions\Chat\Staff\Slack\PurgeSlackDirectWords::run("UWRITE{$this->s}");
        expect(App\Models\Chat\StaffMessageSchedule::find($kept))->toBeNull()
            ->and(App\Models\Chat\StaffMessageSchedule::find($id))->not->toBeNull();
    });

    test('overlapping runs and a Send now at the same minute send once; a claimed or cancelled message is never sent', function () {
        ($this->slack)();
        $make = fn (string $text, string $state = 'pending') => App\Models\Chat\StaffMessageSchedule::create([
            'group_id' => $this->group->id, 'user_id' => $this->writer->id, 'slack_channel_id' => $this->general->id, 'text' => $text, 'send_at' => now()->subMinute(), 'state' => $state, 'claimed_at' => $state === 'sending' ? now() : null,
        ]);
        $due       = $make('Once only');
        $claimed   = $make('Claimed elsewhere', 'sending');
        $cancelled = $make('Changed my mind', 'cancelled');

        expect(App\Actions\Chat\Staff\Scheduled\SendStaffMessageSchedule::run($due))->toBeTrue()
            ->and(App\Actions\Chat\Staff\Scheduled\SendStaffMessageSchedule::run($due->fresh()))->toBeFalse()
            ->and(App\Actions\Chat\Staff\Scheduled\SendStaffMessageSchedule::run($claimed))->toBeFalse();
        actingAs($this->writer)->postJson(route('grp.chat.staff.scheduled.send', ['staffMessageSchedule' => $due->id]))->assertUnprocessable();
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();

        expect(($this->posts)())->toHaveCount(1)
            ->and($claimed->fresh()->state)->toBe('sending')
            ->and($cancelled->fresh()->state)->toBe('cancelled');

        $this->travel(App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::STUCK_MINUTES + 1)->minutes();
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();
        expect($claimed->fresh()->state)->toBe('failed')
            ->and(($this->posts)())->toHaveCount(1);
    });

    test('a channel archived before the minute fails the message, keeps why and rings the bell without the words', function () {
        ($this->slack)();
        $id = ($this->schedule)($this->general, 'Secret plan', now()->addMinutes(2))->assertCreated()->json('data.id');
        $this->general->update(['is_archived' => true]);

        $this->travel(3)->minutes();
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();

        $schedule = App\Models\Chat\StaffMessageSchedule::find($id);
        $bells    = ($this->bells)($this->writer, 'verba_scheduled_failed');
        expect(($this->posts)())->toHaveCount(0)
            ->and($schedule->state)->toBe('failed')
            ->and($schedule->failure_reason)->toBe('Messages cannot be sent to this channel.')
            ->and($bells)->toHaveCount(1)
            ->and(json_encode($bells->first()->data))->not->toContain('Secret plan');

        actingAs($this->writer)->getJson(route('grp.chat.staff.scheduled.index'))->assertOk()->assertJsonPath('data.0.state', 'failed');
        actingAs($this->writer)->deleteJson(route('grp.chat.staff.scheduled.cancel', ['staffMessageSchedule' => $id]))->assertOk()->assertJsonPath('data.state', 'cancelled');
        actingAs($this->writer)->getJson(route('grp.chat.staff.scheduled.index'))->assertOk()->assertJsonCount(0, 'data');
    });

    test('scheduling checks the channel, the time and @here at once; edit, cancel and send now are for the author only', function () {
        ($this->slack)();
        ($this->schedule)($this->archived, 'Hi', now()->addHour())->assertUnprocessable();
        ($this->schedule)($this->general, 'Hi', now()->subMinutes(5))->assertUnprocessable()->assertJsonValidationErrors('send_at');
        ($this->schedule)($this->general, "Look \u{E000}!here\u{E000}", now()->addHour())->assertUnprocessable()->assertJsonValidationErrors('notify_everyone');
        ($this->schedule)($this->general, 'Hi', now()->addHour(), as: User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]))->assertUnprocessable();

        $mention = ($this->schedule)($this->general, "Hi \u{E000}@UBOB{$this->s}\u{E000}", now()->addHour())->assertCreated()->assertJsonPath('data.has_mentions', true)->json('data.id');
        actingAs($this->writer)->patchJson(route('grp.chat.staff.scheduled.update', ['staffMessageSchedule' => $mention]), ['text' => 'Hi Bob', 'send_at' => ($this->local)(now()->addHours(3))])
            ->assertOk()->assertJsonPath('data.text', fn (string $text) => str_starts_with($text, 'Hi @') && !str_contains($text, "\u{E000}"));
        expect(App\Models\Chat\StaffMessageSchedule::find($mention)->text)->toBe("Hi \u{E000}@UBOB{$this->s}\u{E000}");
        actingAs($this->writer)->deleteJson(route('grp.chat.staff.scheduled.cancel', ['staffMessageSchedule' => $mention]))->assertOk();

        $id = ($this->schedule)($this->general, 'Draft', now()->addHour())->assertCreated()->json('data.id');
        actingAs($this->reader)->patchJson(route('grp.chat.staff.scheduled.update', ['staffMessageSchedule' => $id]), ['text' => 'Hijacked', 'send_at' => ($this->local)(now()->addHours(2))])->assertNotFound();
        actingAs($this->reader)->deleteJson(route('grp.chat.staff.scheduled.cancel', ['staffMessageSchedule' => $id]))->assertNotFound();
        actingAs($this->reader)->postJson(route('grp.chat.staff.scheduled.send', ['staffMessageSchedule' => $id]))->assertNotFound();

        actingAs($this->writer)->patchJson(route('grp.chat.staff.scheduled.update', ['staffMessageSchedule' => $id]), ['text' => 'Final', 'send_at' => ($this->local)(now()->addHours(2))])
            ->assertOk()->assertJsonPath('data.text', 'Final')->assertJsonPath('data.send_at_local', ($this->local)(now()->addHours(2)));
        actingAs($this->writer)->postJson(route('grp.chat.staff.scheduled.send', ['staffMessageSchedule' => $id]))->assertOk()->assertJsonPath('data.state', 'sent');
        actingAs($this->writer)->deleteJson(route('grp.chat.staff.scheduled.cancel', ['staffMessageSchedule' => $id]))->assertUnprocessable();

        expect(($this->posts)())->toHaveCount(1)
            ->and(($this->posts)()[0][0]['text'])->toBe('Final');
    });

    test('a Verba conversation message is sent through the same send as the box, and not once the person has left', function () {
        $conversation = App\Actions\Chat\Staff\StoreStaffConversation::run($this->writer, ['user_ids' => [$this->reader->id]]);
        $id           = ($this->schedule)($conversation, 'See you at nine', now()->addMinutes(2))->assertCreated()->json('data.id');
        $left         = ($this->schedule)($conversation, 'Still here?', now()->addMinutes(2))->assertCreated()->json('data.id');

        $this->travel(3)->minutes();
        App\Actions\Chat\Staff\Scheduled\SendStaffMessageSchedule::run(App\Models\Chat\StaffMessageSchedule::find($id));
        $conversation->removeParticipants([$this->writer->id]);
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();

        expect(App\Models\Chat\StaffMessageSchedule::find($id)->staffMessage->body)->toBe('See you at nine')
            ->and(App\Models\Chat\StaffMessageSchedule::find($left)->state)->toBe('failed')
            ->and($conversation->messages()->where('body', 'Still here?')->exists())->toBeFalse();
    });

    test('a reminder rings the bell once at its time with a link, and not for a message deleted since', function () {
        $message = SlackMessage::create(['slack_channel_id' => $this->general->id, 'ts' => '1790000000.000001', 'text' => 'Ship the pallets', 'sent_at' => now()]);
        $gone    = SlackMessage::create(['slack_channel_id' => $this->general->id, 'ts' => '1790000000.000002', 'text' => 'Old news', 'sent_at' => now()]);
        $remind  = fn (SlackMessage $message, ?User $as = null) => actingAs($as ?? $this->writer)->postJson(route('grp.chat.staff.slack.reminders.store', ['slackChannel' => $this->general->id]), ['ts' => $message->ts, 'remind_at' => ($this->local)(now()->addHour())]);

        $remind($message)->assertOk()->assertJsonPath('remind_at', ($this->local)(now()->addHour()));
        $remind($gone)->assertOk();
        actingAs($this->writer)->postJson(route('grp.chat.staff.slack.reminders.store', ['slackChannel' => $this->private->id]), ['ts' => '1790000000.000001', 'remind_at' => ($this->local)(now()->addHour())])->assertNotFound();
        $gone->delete();

        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();
        expect(($this->bells)($this->writer, 'verba_message_reminder'))->toHaveCount(0);

        $this->travel(61)->minutes();
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();
        App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();

        $bells = ($this->bells)($this->writer, 'verba_message_reminder');
        expect($bells)->toHaveCount(1)
            ->and($bells->first()->data['route'])->toBe(SearchSlackMessages::messageUrl($message))
            ->and(json_encode($bells->first()->data))->not->toContain('Ship the pallets');
    });
});

test('a Slack DM or group DM header lists the aiku people in it other than the reader, active ones only, so a call from it rings them; channels have none', function () {
    $outsider = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    SlackUser::create(['slack_id' => "UGONE{$this->s}", 'user_id' => $outsider->id, 'email' => $outsider->email, 'real_name' => 'Gone Person']);
    $outsider->update(['status' => false]);
    $group = slackDirectForSend($this, 'mpim', ["UWRITE{$this->s}", "UREAD{$this->s}", "UBOB{$this->s}", "UGONE{$this->s}", "UNOAIKU{$this->s}"]);
    $headerOf = fn (SlackChannel $channel, User $viewer) => ShowStaffSlackChannels::make()->channelProps($channel, $viewer);

    expect($headerOf($group, $this->writer)['member_user_ids'])->toBe(collect([$this->reader->id, $this->bob->id])->sort()->values()->all())
        ->and($headerOf($group, $this->bob)['member_user_ids'])->toBe(collect([$this->writer->id, $this->reader->id])->sort()->values()->all())
        ->and($headerOf($this->general, $this->writer)['member_user_ids'])->toBeNull();

    actingAs($this->writer)->get(route('grp.chat.staff.direct.slack.show', $group))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channel.member_user_ids', collect([$this->reader->id, $this->bob->id])->sort()->values()->all()));
});

test('a grp page reads the chat with Aiku once for the modal and the dock, and not at all when neither is asked for', function () {
    $sent  = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->reader, 'Please check the stock count', '', '', true);
    $props = function (?User $user, ?string $only = null): array {
        $request = Illuminate\Http\Request::create('/dashboard');
        $request->headers->set('X-Inertia', 'true');
        if ($only) {
            $request->headers->set('X-Inertia-Partial-Component', 'Dashboard');
            $request->headers->set('X-Inertia-Partial-Data', $only);
        }
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession(app('session')->driver('array'));
        $request->setRouteResolver(fn () => app('router')->getRoutes()->getByName('grp.dashboard.show'));

        $shared = Illuminate\Support\Arr::only(app(App\Http\Middleware\HandleInertiaGrpRequests::class)->share($request), ['aiku_message', 'aiku_dock', 'flash']);

        Illuminate\Support\Facades\DB::flushQueryLog();
        Illuminate\Support\Facades\DB::enableQueryLog();
        $page  = (new Inertia\Response('Dashboard', [], $shared, 'app-grp', ''))->toResponse($request)->getData(true)['props'];
        $reads = collect(Illuminate\Support\Facades\DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'staff_conversation_participants" as "mine"'))->count();
        Illuminate\Support\Facades\DB::disableQueryLog();

        return [Illuminate\Support\Arr::only($page, ['aiku_message', 'aiku_dock']), $reads];
    };
    $expected = fn (User $user) => [
        'aiku_message' => App\Actions\Chat\Staff\GetUnreadAikuMessage::run($user),
        'aiku_dock'    => App\Actions\Chat\Staff\GetUnreadAikuMessage::dock($user),
    ];

    expect($expected($this->reader)['aiku_message']['id'])->toBe($sent->id)
        ->and($expected($this->bob))->toBe(['aiku_message' => null, 'aiku_dock' => null])
        ->and($props($this->reader))->toEqual([$expected($this->reader), 1])
        ->and($props($this->bob))->toBe([$expected($this->bob), 1])
        ->and($props($this->reader))->toEqual([$expected($this->reader), 1])
        ->and($props(null))->toBe([['aiku_message' => null, 'aiku_dock' => null], 0])
        ->and($props($this->reader, 'aiku_dock'))->toBe([['aiku_dock' => $expected($this->reader)['aiku_dock']], 1])
        ->and($props($this->reader, 'aiku_message'))->toEqual([['aiku_message' => $expected($this->reader)['aiku_message']], 1])
        ->and($props($this->reader, 'flash'))->toBe([[], 0]);
});

test('a member who can read but not write a private Slack channel opens it, with none of the options', function () {
    $private = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GRO{$this->s}", 'name' => "read-only-{$this->s}", 'is_public' => false, 'is_private' => true, 'is_archived' => true]);
    $private->members()->create(['slack_user_id' => "UREAD{$this->s}"]);

    expect(ShowStaffSlackChannels::make()->privateWriteState($this->reader, $private))->toBeNull()
        ->and(ShowStaffSlackChannels::deskOptions($private, $this->reader, null, null))->toHaveCount(7)->each->toBeFalse();

    actingAs($this->reader)->get(route('grp.chat.staff.groups.slack.show', $private))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slack_channel.id', $private->id)
            ->where('slack_channel.write', null)
            ->where('slack_channel.options.can_join', false));
});
