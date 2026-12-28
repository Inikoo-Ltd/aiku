<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 21:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Actions\Chat\Staff\Slack\StoreSlackMessageReaction;
use App\Events\SlackChannelMessageChanged;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackMessageReaction;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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
    $this->group = $this->organisation->group;
    app()->instance('group', $this->group);
    setPermissionsTeamId($this->group->id);
    Event::fake([SlackChannelMessageChanged::class]);
    Http::preventStrayRequests();

    $this->s  = Str::upper(Str::random(6));
    $this->me = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $this->me->assignRole('help-desk-clerk');
    $this->mySlackId = "UME{$this->s}";
    SlackUser::create(['slack_id' => $this->mySlackId, 'user_id' => $this->me->id, 'email' => $this->me->email, 'real_name' => 'Me Myself']);
    SlackUser::create(['slack_id' => "UOTHER{$this->s}", 'real_name' => 'Other Person']);
    $this->connect = fn (User $user, string $slackId) => SlackConnection::create(['user_id' => $user->id, 'slack_user_id' => $slackId, 'team_id' => 'TTEST', 'token' => 'xoxp-test', 'scopes' => implode(',', \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
    ($this->connect)($this->me, $this->mySlackId);

    $this->channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CROW{$this->s}", 'name' => "row-{$this->s}", 'is_member' => true]);
    $this->ignored = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CROWIGN{$this->s}", 'name' => "ignored-{$this->s}", 'is_ignored' => true]);

    $start      = now()->subHour()->startOfMinute();
    $this->ts   = fn (int $i) => sprintf('%d.%06d', $start->timestamp + $i * 60, $i);
    $this->post = fn (int $i, array $extra = [], ?SlackChannel $channel = null) => StoreSlackMessage::make()->store($channel ?? $this->channel, array_merge([
        'type' => 'message',
        'user' => $this->mySlackId,
        'text' => "Message $i",
        'ts'   => ($this->ts)($i),
    ], $extra));
    $this->url = fn (string $name, ?SlackChannel $channel = null) => route($name, ['slackChannel' => ($channel ?? $this->channel)->id]);
});

test('a reaction added and removed from aiku is stored once, also after the echo event, and already_reacted counts as success, INI-459', function () {
    $message = ($this->post)(1, ['user' => "UOTHER{$this->s}"]);
    Http::fake([
        'slack.com/api/reactions.add'    => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'error' => 'already_reacted']),
        'slack.com/api/reactions.remove' => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'error' => 'no_reaction']),
    ]);
    $toggle = fn (array $body) => actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle'), ['ts' => $message->ts] + $body);
    $mine   = fn () => SlackMessageReaction::where('slack_message_id', $message->id)->where('slack_user_id', $this->mySlackId)->pluck('name')->all();

    $toggle(['emoji' => '👍', 'add' => true])->assertOk()->assertJsonPath('message.my_reactions', ['+1']);
    StoreSlackMessageReaction::make()->handle(['type' => 'reaction_added', 'user' => $this->mySlackId, 'reaction' => '+1', 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $message->ts], 'event_ts' => ($this->ts)(2)]);
    expect($mine())->toBe(['+1']);

    $toggle(['name' => '+1', 'add' => true])->assertOk();
    expect($mine())->toBe(['+1']);

    $toggle(['name' => '+1', 'add' => false])->assertOk()->assertJsonPath('message.my_reactions', []);
    StoreSlackMessageReaction::make()->handle(['type' => 'reaction_removed', 'user' => $this->mySlackId, 'reaction' => '+1', 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $message->ts], 'event_ts' => ($this->ts)(3)]);
    expect($mine())->toBe([]);

    $toggle(['name' => '+1', 'add' => false])->assertOk();
    expect($mine())->toBe([]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/reactions.add'
        && $request['name'] === '+1' && $request['channel'] === $this->channel->slack_id && $request['timestamp'] === $message->ts
        && $request->hasHeader('Authorization', 'Bearer xoxp-test'));
    Http::assertSentCount(4);
});

test('editing your own message stores the new text, keeps the earlier one as a version and the echo changes nothing, INI-458', function () {
    $message = ($this->post)(1, ['text' => 'Helo & bye <@UOTHER'.$this->s.'>']);
    Http::fake(['slack.com/api/chat.update' => fn (Request $request) => Http::response(['ok' => true, 'channel' => $this->channel->slack_id, 'ts' => $message->ts, 'text' => $request['text'], 'message' => ['text' => $request['text'], 'user' => $this->mySlackId]])]);

    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update'), ['ts' => $message->ts, 'text' => 'Hello & bye <@UOTHER'.$this->s.'>'])
        ->assertOk()
        ->assertJsonPath('message.is_edited', true);

    Http::assertSent(fn (Request $request) => $request['text'] === 'Hello &amp; bye <@UOTHER'.$this->s.'>');
    $message->refresh();
    expect($message->text)->toBe('Hello &amp; bye <@UOTHER'.$this->s.'>')
        ->and($message->edited_at)->not->toBeNull()
        ->and($message->versions()->pluck('text')->all())->toBe(['Helo & bye <@UOTHER'.$this->s.'>']);

    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'message' => ['type' => 'message', 'user' => $this->mySlackId, 'text' => 'Hello &amp; bye <@UOTHER'.$this->s.'>', 'ts' => $message->ts, 'edited' => ['user' => $this->mySlackId, 'ts' => sprintf('%.6f', microtime(true))], 'attachments' => [['title' => 'Preview', 'from_url' => 'https://example.com']]]]);
    expect($message->versions()->count())->toBe(1)
        ->and($message->refresh()->data['attachments'][0]['title'] ?? null)->toBe('Preview')
        ->and($message->text)->toBe('Hello &amp; bye <@UOTHER'.$this->s.'>');
});

test('deleting your own message soft deletes it and the echo changes nothing, INI-458', function () {
    $message = ($this->post)(1);
    Http::fake(['slack.com/api/chat.delete' => Http::response(['ok' => true, 'channel' => $this->channel->slack_id, 'ts' => $message->ts])]);

    actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete'), ['ts' => $message->ts])
        ->assertOk()
        ->assertJsonPath('message.is_deleted', true);
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'deleted_ts' => $message->ts]);

    expect(SlackMessage::find($message->id))->toBeNull()
        ->and(SlackMessage::withTrashed()->find($message->id)->trashed())->toBeTrue();
});

test('editing or deleting someone else\'s message, a bot message or a message of a channel you cannot see is refused before Slack is called, INI-458', function () {
    Http::fake();
    $others  = ($this->post)(1, ['user' => "UOTHER{$this->s}"]);
    $bot     = ($this->post)(2, ['bot_id' => 'BBOT', 'subtype' => 'bot_message']);
    $system  = ($this->post)(3, ['subtype' => 'channel_join']);
    $ignored = ($this->post)(4, [], $this->ignored);
    $edit    = fn (SlackMessage $message, ?SlackChannel $channel = null, ?User $as = null) => actingAs($as ?? $this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update', $channel), ['ts' => $message->ts, 'text' => 'Changed']);
    $delete  = fn (SlackMessage $message, ?SlackChannel $channel = null) => actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete', $channel), ['ts' => $message->ts]);

    foreach ([$others, $bot, $system] as $message) {
        $edit($message)->assertUnprocessable()->assertJsonValidationErrors('slack');
        $delete($message)->assertUnprocessable()->assertJsonValidationErrors('slack');
    }
    $edit($ignored, $this->ignored)->assertForbidden();
    $delete($ignored, $this->ignored)->assertForbidden();

    $clerkless = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $own       = ($this->post)(5);
    $edit($own, null, $clerkless)->assertForbidden();
    actingAs($clerkless)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle'), ['ts' => $own->ts, 'name' => 'tada', 'add' => true])->assertForbidden();

    $unconnected = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $unconnected->assignRole('help-desk-clerk');
    actingAs($unconnected)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle'), ['ts' => $own->ts, 'name' => 'tada', 'add' => true])
        ->assertUnprocessable()
        ->assertJsonPath('errors.slack.0', __('Connect your Slack account to write here'));

    Http::assertNothingSent();
    expect($others->refresh()->text)->toBe('Message 1')
        ->and($bot->refresh()->trashed())->toBeFalse()
        ->and($ignored->refresh()->text)->toBe('Message 4');
});

test('each Slack error is shown as a sentence and leaves the stored message unchanged, INI-458 INI-459', function (string $error, string $sentence) {
    $message = ($this->post)(1);
    Http::fake(['slack.com/api/*' => Http::response(['ok' => false, 'error' => $error])]);
    $renew = fn () => SlackConnection::where('user_id', $this->me->id)->update(['needs_reconnect' => false]);

    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update'), ['ts' => $message->ts, 'text' => 'Changed'])
        ->assertUnprocessable()->assertJsonPath('errors.slack.0', __($sentence));
    $renew();
    if ($error !== 'message_not_found') {
        actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete'), ['ts' => $message->ts])
            ->assertUnprocessable()->assertJsonPath('errors.slack.0', __($sentence));
    }
    $renew();
    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle'), ['ts' => $message->ts, 'name' => 'tada', 'add' => true])
        ->assertUnprocessable();

    $message->refresh();
    expect($message->text)->toBe('Message 1')
        ->and($message->edited_at)->toBeNull()
        ->and($message->trashed())->toBeFalse()
        ->and($message->versions()->count())->toBe(0)
        ->and(SlackMessageReaction::where('slack_message_id', $message->id)->count())->toBe(0);
})->with([
    ['cant_update_message', 'Slack does not let you edit this message'],
    ['edit_window_closed', 'The time allowed to change this message in Slack has passed'],
    ['message_not_found', 'This message is no longer in Slack'],
    ['cant_delete_message', 'Slack does not let you delete this message'],
    ['token_revoked', 'Your Slack connection needs renewing. Connect again and try once more'],
    ['ratelimited', 'Slack is busy. Try again in a minute'],
]);

test('an edit keeps only the markup the message already had: anything new is escaped, entities and existing links stay as they are', function (string $original, string $edited, string $sent) {
    expect(\App\Actions\Chat\Staff\Slack\Write\EditSlackMessage::toSlackText($edited, $original))->toBe($sent);
})->with([
    'a literal broadcast stays literal'      => ['say &lt;!channel&gt; and &lt;@UX1&gt;', 'says <!channel> and <@UX1>', 'says &lt;!channel&gt; and &lt;@UX1&gt;'],
    'a new broadcast is escaped'             => ['x', '<!channel> x', '&lt;!channel&gt; x'],
    'a new user group mention is escaped'    => ['x', '<!subteam^S1> x', '&lt;!subteam^S1&gt; x'],
    'a new mention is escaped'               => ['x', '<@UNEW> x', '&lt;@UNEW&gt; x'],
    'a new labelled link is escaped'         => ['x', '<https://x.test|label> x', '&lt;https://x.test|label&gt; x'],
    'existing mention, link and & stay'      => ['hi <@UX1> see <https://a.test|a> &amp; co', 'hello <@UX1> see <https://a.test|a> & co', 'hello <@UX1> see <https://a.test|a> &amp; co'],
    'a lone & and < are escaped'             => ['x', 'a & b < c', 'a &amp; b &lt; c'],
    'a channel link without its label stays' => ['see <#CSECRET|secret-name>', 'see <#CSECRET> now', 'see <#CSECRET> now'],
]);

test('an edit that adds a broadcast mention sends it escaped and notifies no one, INI-458', function () {
    $message = ($this->post)(1, ['text' => 'about &lt;!here&gt; tomorrow']);
    Http::fake(['slack.com/api/chat.update' => fn (Request $request) => Http::response(['ok' => true, 'ts' => $message->ts, 'text' => $request['text'], 'message' => ['text' => $request['text'], 'user' => $this->mySlackId]])]);

    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update'), ['ts' => $message->ts, 'text' => '<!channel> about <!here> today'])->assertOk();

    Http::assertSent(fn (Request $request) => $request['text'] === '&lt;!channel&gt; about &lt;!here&gt; today');
    expect($message->refresh()->text)->toBe('&lt;!channel&gt; about &lt;!here&gt; today');
});

test('a message sent from aiku, which Slack returns with the app bot_id beside the person, is still the person\'s: shown as theirs, editable and deletable, INI-458', function () {
    $message = ($this->post)(1, ['bot_id' => 'BAIKU', 'app_id' => 'AAIKU', 'bot_profile' => ['id' => 'BAIKU', 'name' => 'aiku', 'app_id' => 'AAIKU'], 'team' => 'TTEST', 'blocks' => [['type' => 'rich_text', 'elements' => []]]]);
    $row     = \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::make()->rows($this->channel, SlackMessage::whereKey($message->id)->with(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::relations())->get(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::COLUMNS), $this->me)[0];
    expect($row['author']['is_bot'])->toBeFalse()->and($row['author']['user_id'])->toBe($this->me->id);

    Http::fake([
        'slack.com/api/chat.update' => fn (Request $request) => Http::response(['ok' => true, 'ts' => $message->ts, 'text' => $request['text'], 'message' => ['text' => $request['text'], 'user' => $this->mySlackId, 'bot_id' => 'BAIKU', 'app_id' => 'AAIKU']]),
        'slack.com/api/chat.delete' => Http::response(['ok' => true, 'ts' => $message->ts]),
    ]);
    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update'), ['ts' => $message->ts, 'text' => 'Changed'])->assertOk()->assertJsonPath('message.author.is_bot', false);
    actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete'), ['ts' => $message->ts])->assertOk();

    expect(SlackMessage::withTrashed()->find($message->id)->trashed())->toBeTrue();
});

test('the raw text reaches only its author: never another person\'s row nor the broadcast, and without channel names, INI-458', function () {
    $other    = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    $message  = ($this->post)(1, ['text' => 'see <#CSECRET|secret-name> please']);
    $rowsFor  = fn (User $viewer) => \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::make()->rows($this->channel, SlackMessage::whereKey($message->id)->with(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::relations())->get(\App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::COLUMNS), $viewer)[0];

    expect($rowsFor($this->me)['text'])->toBe('see <#CSECRET> please')
        ->and($rowsFor($other))->not->toHaveKey('text');

    actingAs($this->me);
    $payload = (new SlackChannelMessageChanged($this->channel, $message, 'changed'))->broadcastWith();
    expect($payload['message'])->not->toHaveKey('text');

    actingAs($this->me)->getJson(($this->url)('grp.chat.staff.slack.messages.own-text').'?ts='.$message->ts)->assertOk()->assertJsonPath('text', 'see <#CSECRET> please');
    $theirs = ($this->post)(2, ['user' => "UOTHER{$this->s}"]);
    actingAs($this->me)->getJson(($this->url)('grp.chat.staff.slack.messages.own-text').'?ts='.$theirs->ts)->assertUnprocessable();
});

test('a message already gone in Slack is removed in aiku too, INI-458', function () {
    $message = ($this->post)(1);
    Http::fake(['slack.com/api/chat.delete' => Http::response(['ok' => false, 'error' => 'message_not_found'])]);

    actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete'), ['ts' => $message->ts])->assertOk()->assertJsonPath('message.is_deleted', true);
    expect(SlackMessage::withTrashed()->find($message->id)->trashed())->toBeTrue();
});

test('an edit with a link keeps Slack\'s wording, so the echo with the wrapped link makes no second version, INI-458', function () {
    $message = ($this->post)(1, ['text' => 'see the site']);
    Http::fake(['slack.com/api/chat.update' => fn (Request $request) => Http::response(['ok' => true, 'ts' => $message->ts, 'text' => $request['text'], 'message' => ['text' => 'see <https://x.test>', 'user' => $this->mySlackId]])]);

    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update'), ['ts' => $message->ts, 'text' => 'see https://x.test'])->assertOk();
    StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'message' => ['type' => 'message', 'user' => $this->mySlackId, 'text' => 'see <https://x.test>', 'ts' => $message->ts, 'edited' => ['user' => $this->mySlackId, 'ts' => sprintf('%.6f', microtime(true))]]]);

    expect($message->refresh()->text)->toBe('see <https://x.test>')
        ->and($message->versions()->pluck('text')->all())->toBe(['see the site']);
});

test('a picked emoji goes to Slack by its canonical name, so the echo leaves one reaction, INI-459', function (string $emoji, string $canonical) {
    $message = ($this->post)(1, ['user' => "UOTHER{$this->s}"]);
    Http::fake(['slack.com/api/reactions.add' => Http::response(['ok' => true])]);

    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle'), ['ts' => $message->ts, 'emoji' => $emoji, 'add' => true])->assertOk();
    StoreSlackMessageReaction::make()->handle(['type' => 'reaction_added', 'user' => $this->mySlackId, 'reaction' => $canonical, 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $message->ts], 'event_ts' => ($this->ts)(2)]);

    Http::assertSent(fn (Request $request) => $request['name'] === $canonical);
    expect(SlackMessageReaction::where('slack_message_id', $message->id)->pluck('name')->all())->toBe([$canonical]);
})->with([
    ['💩', 'hankey'],
    ['✋', 'hand'],
    ['👍', '+1'],
]);

test('edit, delete and react are refused on archived, private, deleted-in-Slack channels and for a ts of another channel, also through run(), before Slack is called, INI-458 INI-459', function () {
    Http::fake();
    $make = fn (array $attributes) => SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => 'C'.Str::upper(Str::random(10)), 'name' => 'x-'.Str::random(6), 'is_member' => true] + $attributes);
    $channels = [
        'archived'         => $make(['is_archived' => true]),
        'private'          => $make(['is_public' => false]),
        'deleted in Slack' => $make(['deleted_in_slack_at' => now()]),
    ];

    foreach ($channels as $channel) {
        $message = SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => ($this->ts)(1), 'slack_user_id' => $this->mySlackId, 'text' => 'Mine', 'sent_at' => now(), 'data' => ['user' => $this->mySlackId, 'text' => 'Mine', 'ts' => ($this->ts)(1)]]);
        actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update', $channel), ['ts' => $message->ts, 'text' => 'Changed'])->assertForbidden();
        actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete', $channel), ['ts' => $message->ts])->assertForbidden();
        actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle', $channel), ['ts' => $message->ts, 'name' => 'tada', 'add' => true])->assertForbidden();
        expect(fn () => \App\Actions\Chat\Staff\Slack\Write\EditSlackMessage::run($this->me, $channel, $message->ts, 'Changed'))->toThrow(\Illuminate\Validation\ValidationException::class)
            ->and(fn () => \App\Actions\Chat\Staff\Slack\Write\DeleteSlackMessage::run($this->me, $channel, $message->ts))->toThrow(\Illuminate\Validation\ValidationException::class)
            ->and(fn () => \App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessageReaction::run($this->me, $channel, $message->ts, 'tada', true))->toThrow(\Illuminate\Validation\ValidationException::class);
    }

    $elsewhere = ($this->post)(7, [], $make([]));
    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update'), ['ts' => $elsewhere->ts, 'text' => 'Changed'])->assertNotFound();
    actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete'), ['ts' => $elsewhere->ts])->assertNotFound();
    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle'), ['ts' => $elsewhere->ts, 'name' => 'tada', 'add' => true])->assertNotFound();

    Http::assertNothingSent();
});

test('the echo event arriving before Slack\'s HTTP answer leaves one version and one deletion, and each action broadcasts its kind, INI-458 INI-459', function () {
    $edited  = ($this->post)(1);
    $deleted = ($this->post)(2);
    $reacted = ($this->post)(3, ['user' => "UOTHER{$this->s}"]);
    Http::fake([
        'slack.com/api/chat.update' => function (Request $request) use ($edited) {
            $editTs = sprintf('%.6f', microtime(true));
            StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'message' => ['type' => 'message', 'user' => $this->mySlackId, 'text' => $request['text'], 'ts' => $edited->ts, 'edited' => ['user' => $this->mySlackId, 'ts' => $editTs]]]);

            return Http::response(['ok' => true, 'ts' => $edited->ts, 'text' => $request['text'], 'message' => ['text' => $request['text'], 'user' => $this->mySlackId, 'edited' => ['user' => $this->mySlackId, 'ts' => $editTs]]]);
        },
        'slack.com/api/chat.delete' => function () use ($deleted) {
            StoreSlackMessage::make()->handle(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => $this->channel->slack_id, 'channel_type' => 'channel', 'deleted_ts' => $deleted->ts]);

            return Http::response(['ok' => true, 'ts' => $deleted->ts]);
        },
        'slack.com/api/reactions.add' => Http::response(['ok' => true]),
    ]);
    $kinds = fn (SlackMessage $message) => Event::dispatched(SlackChannelMessageChanged::class)
        ->map(fn (array $args) => $args[0])
        ->filter(fn (SlackChannelMessageChanged $event) => $event->message->id === $message->id)
        ->map(fn (SlackChannelMessageChanged $event) => $event->kind)->values()->all();

    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.messages.update'), ['ts' => $edited->ts, 'text' => 'Changed'])->assertOk()->assertJsonPath('message.is_edited', true);
    actingAs($this->me)->deleteJson(($this->url)('grp.chat.staff.slack.messages.delete'), ['ts' => $deleted->ts])->assertOk()->assertJsonPath('message.is_deleted', true);
    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.reactions.toggle'), ['ts' => $reacted->ts, 'name' => 'tada', 'add' => true])->assertOk();

    expect($edited->refresh()->text)->toBe('Changed')
        ->and($edited->versions()->count())->toBe(1)
        ->and(SlackMessage::withTrashed()->find($deleted->id)->trashed())->toBeTrue()
        ->and($kinds($edited))->toContain('changed')->not->toContain('new')
        ->and($kinds($deleted))->toBe(['deleted'])
        ->and($kinds($reacted))->toBe(['reaction']);
});

test('a message pinned and unpinned from aiku is kept at once, already_pinned counts as success and too_many_pins is told, INI-468', function () {
    $message = ($this->post)(1, ['user' => "UOTHER{$this->s}"]);
    Http::fake([
        'slack.com/api/pins.add'    => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'error' => 'already_pinned'])->push(['ok' => false, 'error' => 'too_many_pins']),
        'slack.com/api/pins.remove' => Http::response(['ok' => false, 'error' => 'no_pin']),
    ]);
    $pin = fn (bool $pinned) => actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.pin.toggle'), ['ts' => $message->ts, 'pinned' => $pinned]);

    $pin(true)->assertOk()->assertJsonPath('message.is_pinned', true)->assertJsonPath('pinned_count', 1);
    expect($message->refresh()->pinned_by_slack_user_id)->toBe($this->mySlackId);
    $pin(true)->assertOk()->assertJsonPath('message.is_pinned', true);
    $pin(false)->assertOk()->assertJsonPath('message.is_pinned', false)->assertJsonPath('pinned_count', 0);
    $pin(true)->assertUnprocessable()->assertJsonValidationErrors('slack');
    expect($message->refresh()->pinned_at)->toBeNull()
        ->and(Event::dispatched(SlackChannelMessageChanged::class)->filter(fn (array $args) => $args[0]->kind === 'pin'))->toHaveCount(3);
});

test('bookmarks added, edited and removed from aiku are kept, a link that is not http or https is refused before Slack, INI-468', function () {
    Http::fake([
        'slack.com/api/bookmarks.add'    => Http::response(['ok' => true, 'bookmark' => ['id' => "Bk{$this->s}", 'channel_id' => $this->channel->slack_id, 'title' => 'Rota', 'link' => 'https://example.com/rota', 'emoji' => ':books:', 'rank' => 'U']]),
        'slack.com/api/bookmarks.edit'   => Http::response(['ok' => true, 'bookmark' => ['id' => "Bk{$this->s}", 'channel_id' => $this->channel->slack_id, 'title' => 'Rota 2', 'link' => 'https://example.com/rota2', 'rank' => 'U']]),
        'slack.com/api/bookmarks.remove' => Http::response(['ok' => true]),
    ]);

    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.bookmarks.store'), ['title' => 'Bad', 'link' => 'javascript:alert(1)'])->assertUnprocessable()->assertJsonValidationErrors('link');
    Http::assertNothingSent();

    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.bookmarks.store'), ['title' => 'Rota', 'link' => 'https://example.com/rota', 'emoji' => 'books'])
        ->assertOk()->assertJsonPath('bookmarks.0.title', 'Rota')->assertJsonPath('bookmarks.0.emoji_name', 'books');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'bookmarks.add') && $request['type'] === 'link' && $request['emoji'] === ':books:' && $request['channel_id'] === $this->channel->slack_id);

    $bookmark = $this->channel->bookmarks()->firstOrFail();
    $route    = fn (string $name) => route($name, ['slackChannel' => $this->channel->id, 'bookmark' => $bookmark->id]);
    actingAs($this->me)->patchJson($route('grp.chat.staff.slack.bookmarks.update'), ['title' => 'Rota 2', 'link' => 'https://example.com/rota2'])->assertOk()->assertJsonPath('bookmarks.0.title', 'Rota 2');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'bookmarks.edit') && $request['bookmark_id'] === "Bk{$this->s}");
    expect($this->channel->bookmarks()->count())->toBe(1);

    actingAs($this->me)->deleteJson($route('grp.chat.staff.slack.bookmarks.delete'))->assertOk()->assertJsonCount(0, 'bookmarks');
    expect($bookmark->refresh()->removed_in_slack_at)->not->toBeNull();
});

test('a connection without the pins scope is asked to reconnect and Slack is never called, INI-468', function () {
    SlackConnection::where('user_id', $this->me->id)->update(['scopes' => 'chat:write,reactions:write']);
    $message = ($this->post)(1, ['user' => "UOTHER{$this->s}"]);

    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.pin.toggle'), ['ts' => $message->ts, 'pinned' => true])->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Reconnect your Slack account to write here');
    actingAs($this->me)->postJson(($this->url)('grp.chat.staff.slack.bookmarks.store'), ['title' => 'Rota', 'link' => 'https://example.com'])->assertUnprocessable()->assertJsonValidationErrors('slack');
    Http::assertNothingSent();
    expect($message->refresh()->pinned_at)->toBeNull();
});

test('only Verba admins create public V·Desks, HELP-4934; one created from aiku is a public Slack channel, kept at once with its description, the bot joins it and the echo events change nothing, INI-467', function () {
    config(['services.slack.notifications.bot_user_oauth_token' => 'xoxb-test']);
    $slackId = "CNEW{$this->s}";
    $name    = 'buying-'.Str::lower($this->s);
    Http::fake([
        'slack.com/api/conversations.create'     => Http::response(['ok' => true, 'channel' => ['id' => $slackId, 'name' => $name, 'is_channel' => true, 'is_private' => false]]),
        'slack.com/api/conversations.join'       => Http::response(['ok' => true, 'channel' => ['id' => $slackId]]),
        'slack.com/api/conversations.setPurpose' => Http::response(['ok' => true, 'channel' => ['id' => $slackId, 'name' => $name, 'purpose' => ['value' => 'Orders to suppliers']]]),
    ]);

    $plain = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
    ($this->connect)($plain, "UPLAIN{$this->s}");
    actingAs($plain)->postJson(route('grp.chat.staff.slack.channels.store'), ['name' => $name])->assertForbidden();
    actingAs($this->me)->postJson(route('grp.chat.staff.slack.channels.store'), ['name' => $name, 'description' => 'Orders to suppliers', 'is_private' => true])->assertOk()->assertJsonPath('url', fn (string $url) => str_contains($url, '/slack/'));

    $channel = SlackChannel::where('slack_id', $slackId)->firstOrFail();
    expect($channel->is_public)->toBeTrue()
        ->and($channel->is_private)->toBeFalse()
        ->and($channel->is_member)->toBeTrue()
        ->and($channel->history_synced_at)->not->toBeNull()
        ->and($channel->data['purpose']['value'])->toBe('Orders to suppliers')
        ->and($channel->members()->pluck('slack_user_id')->all())->toBe([$this->mySlackId]);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.create') && $request['is_private'] === 'false' && $request['name'] === $name && $request->hasHeader('Authorization', 'Bearer xoxp-test'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.join') && $request->hasHeader('Authorization', 'Bearer xoxb-test'));

    \App\Actions\Chat\Staff\Slack\UpdateSlackChannelFromEvent::make()->handle(['type' => 'channel_created', 'channel' => ['id' => $slackId, 'name' => $name]], null);
    \App\Actions\Chat\Staff\Slack\UpdateSlackChannelMember::make()->handle(['type' => 'member_joined_channel', 'user' => $this->mySlackId, 'channel' => $slackId]);
    expect(SlackChannel::where('slack_id', $slackId)->count())->toBe(1)
        ->and($channel->members()->count())->toBe(1)
        ->and($channel->refresh()->data['purpose']['value'])->toBe('Orders to suppliers');
});

test('a channel name Slack would refuse is told before Slack, name_taken and a restricted workspace are told in plain words, INI-467', function () {
    Http::fake(['slack.com/api/conversations.create' => Http::sequence()->push(['ok' => false, 'error' => 'name_taken'])->push(['ok' => false, 'error' => 'restricted_action'])]);
    $store = fn (string $name) => actingAs($this->me)->postJson(route('grp.chat.staff.slack.channels.store'), ['name' => $name]);

    $store('Buying Team')->assertUnprocessable()->assertJsonPath('errors.name.0', 'Use only lower case letters, numbers, hyphens and underscores, no spaces');
    $store(str_repeat('a', 81))->assertUnprocessable()->assertJsonValidationErrors('name');
    Http::assertNothingSent();

    $store('general')->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Slack already has a channel with this name. Choose another');
    $store('buying')->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Your Slack workspace does not let you do this');
    expect(SlackChannel::whereIn('name', ['general', 'buying'])->where('group_id', $this->group->id)->where('created_at', '>', now()->subMinute())->exists())->toBeFalse();
});

test('Verba admins and developers rename a V·Desk in aiku only, kept through Slack syncs, and set its topic through the Aiku bot when their only Slack account is elsewhere; anyone else is refused, HELP-5208', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-main-'.$this->s);
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-secret', 'name_suffix' => 'awa', 'name' => 'AW Advantage']]);
    $renamed = 'awartisan-'.Str::lower($this->s);
    Http::fake(['slack.com/api/conversations.setTopic' => Http::response(['ok' => true])]);
    $slackName = $this->channel->name;
    $awaOnly = function (string $tag) {
        $user = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
        SlackUser::create(['slack_id' => "UAWA{$tag}{$this->s}", 'user_id' => $user->id, 'email' => $user->email, 'real_name' => "AWA {$tag}", 'data' => ['team_id' => 'TAWA']]);
        SlackConnection::create(['user_id' => $user->id, 'slack_user_id' => "UAWA{$tag}{$this->s}", 'team_id' => 'TAWA', 'token' => 'xoxp-awa-'.$tag, 'scopes' => implode(',', \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);

        return $user;
    };
    $admin = $awaOnly('ADMIN');
    $admin->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value, $this->group));
    $staff     = $awaOnly('STAFF');
    $developer = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->group, array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => [['slug' => 'gp-qa', 'scopes' => []]]]))->getUser();
    SlackUser::create(['slack_id' => "UDEV{$this->s}", 'user_id' => $developer->id, 'email' => $developer->email, 'real_name' => 'Dev Person']);
    $update = fn (User $user, array $body) => actingAs($user->fresh())->patchJson(($this->url)('grp.chat.staff.slack.channels.update'), $body);

    $update($admin, ['operation' => 'rename', 'name' => $renamed])->assertOk();
    expect($this->channel->refresh()->name)->toBe($renamed)
        ->and($this->channel->verba_name)->toBe($renamed);
    Http::assertNothingSent();

    \App\Actions\Chat\Staff\Slack\UpdateSlackChannelFromEvent::make()->handle(['type' => 'channel_rename', 'channel' => ['id' => $this->channel->slack_id, 'name' => $slackName.'-in-slack']], null);
    $this->channel->refresh()->update(['name' => $slackName, 'data' => ['name' => $slackName]]);
    expect($this->channel->refresh()->name)->toBe($renamed);

    $update($developer, ['operation' => 'rename', 'name' => $renamed.'-qa'])->assertOk();
    expect($this->channel->refresh()->name)->toBe($renamed.'-qa');
    Http::assertNothingSent();

    $update($admin, ['operation' => 'topic', 'text' => 'Ancient Wisdom artisan orders'])->assertOk();
    expect(Http::recorded()->map(fn (array $pair) => $pair[0]->header('Authorization')[0])->unique()->values()->all())->toBe(['Bearer xoxb-main-'.$this->s]);

    $sent = Http::recorded()->count();
    $update($staff, ['operation' => 'rename', 'name' => 'not-'.$renamed])->assertUnprocessable()
        ->assertJsonPath('errors.slack.0', 'Only Verba admins and engineers can rename a V·Desk');
    $update($staff, ['operation' => 'topic', 'text' => 'Nope'])->assertUnprocessable()
        ->assertJsonPath('errors.slack.0', 'You have no account in this Slack workspace, so only messages can be sent here');
    $update($admin, ['operation' => 'archive'])->assertUnprocessable()
        ->assertJsonPath('errors.slack.0', 'You have no account in this Slack workspace, so only messages can be sent here');
    expect(Http::recorded()->count())->toBe($sent)
        ->and($this->channel->refresh()->name)->toBe($renamed.'-qa');
});

test('joining, leaving, adding people, topic, description and archiving from aiku each reach Slack and are kept at once, and renaming stays in aiku, INI-467', function () {
    $other   = "UOTHER{$this->s}";
    $renamed = 'renamed-'.Str::lower($this->s);
    Http::fake([
        'slack.com/api/conversations.join'       => Http::response(['ok' => true]),
        'slack.com/api/conversations.leave'      => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'error' => 'not_in_channel']),
        'slack.com/api/conversations.invite'     => Http::response(['ok' => true]),
        'slack.com/api/conversations.rename'     => Http::response(['ok' => true, 'channel' => ['id' => $this->channel->slack_id, 'name' => $renamed]]),
        'slack.com/api/conversations.setTopic'   => Http::response(['ok' => true]),
        'slack.com/api/conversations.setPurpose' => Http::response(['ok' => true, 'channel' => ['id' => $this->channel->slack_id, 'name' => $renamed, 'topic' => ['value' => 'Rota this week'], 'purpose' => ['value' => 'Warehouse rota']]]),
        'slack.com/api/conversations.archive'    => Http::response(['ok' => true]),
    ]);
    $update  = fn (array $body) => actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.channels.update'), $body);
    $members = fn () => $this->channel->members()->orderBy('slack_user_id')->pluck('slack_user_id')->all();

    $update(['operation' => 'join'])->assertOk()->assertJsonPath('member_count', 1);
    expect($members())->toBe([$this->mySlackId]);
    $update(['operation' => 'leave'])->assertOk();
    $update(['operation' => 'leave'])->assertOk();
    expect($members())->toBe([]);

    $update(['operation' => 'invite', 'slack_user_ids' => ['UNOBODY']])->assertUnprocessable()->assertJsonValidationErrors('slack');
    $update(['operation' => 'invite', 'slack_user_ids' => [$other]])->assertOk();
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.invite') && $request['users'] === $other);
    expect($members())->toBe([$other]);

    $update(['operation' => 'rename', 'name' => 'Not Valid'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $update(['operation' => 'rename', 'name' => $renamed])->assertOk();
    $update(['operation' => 'topic', 'text' => 'Rota this week'])->assertOk();
    $update(['operation' => 'purpose', 'text' => 'Warehouse rota'])->assertOk();
    $this->channel->refresh();
    expect($this->channel->getRawOriginal('name'))->toBe($renamed)
        ->and($this->channel->verba_name)->toBe($renamed)
        ->and($this->channel->data['topic']['value'])->toBe('Rota this week')
        ->and($this->channel->data['purpose']['value'])->toBe('Warehouse rota');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'conversations.rename'));

    $update(['operation' => 'archive'])->assertOk();
    expect($this->channel->refresh()->is_archived)->toBeTrue();
    $update(['operation' => 'topic', 'text' => 'After'])->assertForbidden();
    Http::assertSentCount(7);
});

test('Slack refusing a channel change is told in plain words, and private channels, DMs and the stand-in bot never reach these actions, INI-467', function () {
    Http::fake(['slack.com/api/conversations.archive' => Http::sequence()->push(['ok' => false, 'error' => 'restricted_action'])->push(['ok' => false, 'error' => 'not_authorized'])]);
    $update = fn (array $body, ?SlackChannel $channel = null) => actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.channels.update', $channel), $body);

    $update(['operation' => 'archive'])->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Your Slack workspace does not let you do this');
    $update(['operation' => 'archive'])->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Only the person who created this channel or a Slack admin can do this');
    expect($this->channel->refresh()->is_archived)->toBeFalse();

    $private = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GPRIV{$this->s}", 'name' => "priv-{$this->s}", 'is_public' => false, 'is_private' => true]);
    $private->members()->create(['slack_user_id' => $this->mySlackId]);
    $direct = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DDIR{$this->s}", 'name' => "dm-{$this->s}", 'is_public' => false, 'is_private' => true, 'direct_type' => 'im']);
    $direct->members()->create(['slack_user_id' => $this->mySlackId]);
    $update(['operation' => 'join'], $private)->assertForbidden();
    $update(['operation' => 'archive'], $direct)->assertForbidden();
    $update(['operation' => 'join'], $this->ignored)->assertForbidden();

    $ids = collect(actingAs($this->me)->getJson(route('grp.chat.staff.slack.directory'))->assertOk()->json('data'))->pluck('id');
    expect($ids)->toContain($this->channel->id)->not->toContain($private->id)->not->toContain($direct->id)->not->toContain($this->ignored->id);

    SlackConnection::where('user_id', $this->me->id)->delete();
    $update(['operation' => 'join'])->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Connect your Slack account to write here');
    Http::assertSentCount(2);
});

test('a channel is still created when the bot cannot join or Slack refuses its description, adding people skips members and records only who Slack added, INI-467', function () {
    config(['services.slack.notifications.bot_user_oauth_token' => 'xoxb-test']);
    $slackId = "CWARN{$this->s}";
    $name    = 'almacén-'.Str::lower($this->s);
    $third   = "UTHIRD{$this->s}";
    SlackUser::create(['slack_id' => $third, 'real_name' => 'Third Person']);
    Http::fake([
        'slack.com/api/conversations.create'     => Http::response(['ok' => true, 'channel' => ['id' => $slackId, 'name' => $name]]),
        'slack.com/api/conversations.join'       => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'),
        'slack.com/api/conversations.setPurpose' => Http::response(['ok' => false, 'error' => 'ratelimited']),
        'slack.com/api/conversations.invite'     => Http::response(['ok' => true, 'errors' => [['user' => $third, 'ok' => false, 'error' => 'cant_invite']]]),
    ]);

    actingAs($this->me)->postJson(route('grp.chat.staff.slack.channels.store'), ['name' => $name, 'description' => 'Store'])
        ->assertOk()->assertJsonPath('warning', 'The V·Desk was created, but Slack did not save its description. Add it from the channel menu');
    $channel = SlackChannel::where('slack_id', $slackId)->firstOrFail();
    expect($channel->is_member)->toBeFalse();

    $channel->members()->create(['slack_user_id' => "UOTHER{$this->s}"]);
    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.channels.update', $channel), ['operation' => 'invite', 'slack_user_ids' => ["UOTHER{$this->s}", $third]])
        ->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Slack could not add: Third Person');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.invite') && $request['users'] === $third && $request['force'] === 'true');
    expect($channel->members()->pluck('slack_user_id')->sort()->values()->all())->toBe(collect([$this->mySlackId, "UOTHER{$this->s}"])->sort()->values()->all());

    actingAs($this->me)->patchJson(($this->url)('grp.chat.staff.slack.channels.update', $channel), ['operation' => 'invite', 'slack_user_ids' => ["UOTHER{$this->s}"]])->assertOk();
    Http::assertSentCount(3);
});
