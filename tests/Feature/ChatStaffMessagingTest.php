<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Nov 2025 13:05:00 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use Illuminate\Support\Arr;
use App\Actions\Chat\Staff\Json\GetStaffConversationFilesAndLinks;
use App\Actions\Chat\ChatSession\AssignChatToAgent;
use App\Actions\Chat\ChatSession\CloseChatSession;
use App\Actions\Chat\ChatSession\SendChatMessage;
use App\Actions\Chat\ChatSession\StoreChatSession;
use App\Actions\Chat\Staff\Slack\SyncSlackPublicChannels;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use App\Models\Catalogue\Product;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use App\Helpers\NightStylesheets;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Support/ChatHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $web = Website::has('shop')->first();
    if (!$web) {
        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createShop();
        $web = createWebsite($this->shop);
    } else {
        $this->organisation = $web->organisation;
        $this->user         = createAdminGuest($this->organisation->group)->getUser();
        $this->shop         = $web->shop;
    }
    $web->refresh();
    $this->web       = $web;
    $this->warehouse = createWarehouse();

    $this->customer = createCustomer($this->shop);

    $this->action               = new StoreChatSession();
    $this->sendMessageAction    = new SendChatMessage();
    $this->assignmentChatAction = new AssignChatToAgent();
    $this->closeChatAction      = new CloseChatSession();

    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
});

describe('staff messaging', function () {
    beforeEach(function () {
        $this->otherUser = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
        if ($this->otherUser->group_id !== $this->user->group_id) {
            $this->otherUser->update(['group_id' => $this->user->group_id]);
        }
    });

    test('dm is created once and reused', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        $first  = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $second = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->otherUser, ['user_ids' => [$this->user->id]]);

        expect($first->id)->toBe($second->id)
            ->and($first->type)->toBe('dm')
            ->and($first->participants()->count())->toBe(2);
    });

    test('a chat message is pushed to every device of the others, for the kinds they want, with none of its words', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\PushStaffMessage::class);
        Config::set('services.webpush.public_key', 'public');
        Config::set('services.webpush.private_key', 'private');
        $this->otherUser->pushSubscriptions()->delete();
        $settings = Arr::except($this->otherUser->settings ?? [], ['focus_until', 'quiet_hours', 'alert_events', 'chat_push']);
        $choose   = fn (array $changes) => $this->otherUser->fresh()->updateQuietly(['settings' => [...$settings, ...$changes]]);
        $choose([]);

        foreach (['desktop', 'phone'] as $device) {
            $this->otherUser->pushSubscriptions()->create(['endpoint' => 'https://push.example.com/'.Str::uuid().'/'.$device, 'public_key' => 'p', 'auth_token' => 'a']);
        }
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $message      = \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'Ping my phone']);

        \Illuminate\Support\Facades\Bus::assertDispatched(
            \Lorisleiva\Actions\Decorators\JobDecorator::class,
            fn ($job) => $job->decorates(\App\Actions\Chat\Staff\PushStaffMessage::class)
                && $job->getParameters() === [$message->id]
                && $job->delay === \App\Actions\Chat\Staff\PushStaffMessage::WAIT_SECONDS
        );

        $pushed  = [];
        $webPush = Mockery::mock(\Minishlink\WebPush\WebPush::class);
        $webPush->shouldReceive('queueNotification')->andReturnUsing(function ($subscription, $payload) use (&$pushed) {
            $pushed[$subscription->getEndpoint()] = json_decode($payload, true);
        });
        $webPush->shouldReceive('flush')->andReturnUsing(fn () => (function () {
            yield from [];
        })());
        app()->bind(\Minishlink\WebPush\WebPush::class, fn () => $webPush);

        $push = function (?int $messageId = null) use (&$pushed, $message) {
            $pushed = [];
            \App\Actions\Chat\Staff\PushStaffMessage::make()->handle($messageId ?? $message->id);

            return $pushed;
        };
        $titles = fn (int $messageId) => array_values(array_unique(array_column($push($messageId), 'title')));
        $name   = $this->user->chatName();

        expect(array_keys($push()))->toEqualCanonicalizing($this->otherUser->pushSubscriptions()->pluck('endpoint')->all());
        $payload = array_values($pushed)[0];
        expect(Arr::except($payload, 'unread'))->toBe([
            'title'         => 'New message from '.$name,
            'body'          => 'Open Verba to read it',
            'url'           => route('grp.chat.staff.show', ['staffConversation' => $conversation->ulid, 'message' => $message->id]),
            'tag'           => 'staff-'.$conversation->ulid,
            'skip_in_front' => true,
        ])
            ->and(json_encode($payload))->not->toContain('Ping my phone')
            ->and($payload['unread'])->toBeGreaterThanOrEqual(1);

        $second = $conversation->messages()->create(['user_id' => $this->user->id, 'body' => 'And again']);
        expect(array_values($push())[0]['unread'])->toBe($payload['unread'] + 1);

        $this->otherUser->updateQuietly(['settings' => [...($this->otherUser->settings ?? []), 'chat_nicknames' => [$this->user->id => 'Boss']]]);
        expect(array_values($push())[0]['title'])->toBe('New message from Boss');
        $this->otherUser->updateQuietly(['settings' => Arr::except($this->otherUser->settings, 'chat_nicknames')]);

        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['muted_at' => now()]);
        expect($push())->toBe([]);
        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['muted_at' => null]);

        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['left_at' => now()]);
        expect($push())->toBe([]);
        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['left_at' => null]);

        $choose(['focus_until' => now()->addHour()->toIso8601String()]);
        expect($push())->toBe([]);

        $ownClock = fn (int $hoursFromNow) => now()->setTimezone($this->otherUser->fresh()->timezone_name)->addHours($hoursFromNow)->format('H:i');
        $choose(['quiet_hours' => ['from' => $ownClock(-1), 'to' => $ownClock(1)]]);
        expect($push())->toBe([]);
        $choose(['quiet_hours' => ['from' => $ownClock(1), 'to' => $ownClock(2)]]);
        expect($push())->toHaveCount(2);

        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['last_read_at' => now()->addSecond()]);
        $choose([]);
        expect($push())->toBe([]);
        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['last_read_at' => null]);
        expect($push())->toHaveCount(2);

        $group = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id, createAdminGuest($this->user->group)->getUser()->id], 'name' => 'Secret plans']);
        $plain = $group->messages()->create(['user_id' => $this->user->id, 'body' => 'for everybody']);
        $named = $group->messages()->create(['user_id' => $this->user->id, 'body' => 'for you', 'mentions' => [$this->otherUser->id]]);
        expect($titles($plain->id))->toBe(['New group message from '.$name])
            ->and(json_encode($pushed))->not->toContain('Secret plans')
            ->and($titles($named->id))->toBe([$name.' mentioned you']);

        $choose(['chat_push' => ['direct' => false, 'group' => true, 'mention' => true]]);
        expect($push())->toBe([])
            ->and($titles($plain->id))->toBe(['New group message from '.$name]);

        $choose(['chat_push' => ['direct' => true, 'group' => false, 'mention' => true]]);
        expect($push())->toHaveCount(2)
            ->and($push($plain->id))->toBe([])
            ->and($titles($named->id))->toBe([$name.' mentioned you']);

        $choose(['chat_push' => ['direct' => true, 'group' => false, 'mention' => false]]);
        expect($push($named->id))->toBe([]);

        $choose(['chat_push' => ['direct' => true, 'group' => true, 'mention' => false]]);
        expect($titles($named->id))->toBe(['New group message from '.$name]);

        $choose(['alert_events' => ['colleague' => ['desktop' => false]]]);
        expect($push())->toBe([]);
        $choose(['alert_events' => ['colleague' => ['desktop' => false]], 'chat_push' => ['direct' => true]]);
        expect($push())->toHaveCount(2)
            ->and($push($plain->id))->toBe([]);

        $choose([]);
        $group->update(['context_type' => 'StaffTask', 'context_id' => 0]);
        expect($push($plain->id))->toBe([])
            ->and($titles($named->id))->toBe([$name.' mentioned you']);

        $message->forceDelete();
        $second->forceDelete();
        $group->messages()->forceDelete();
        $group->delete();
        $this->otherUser->pushSubscriptions()->delete();
    });

    test('push choices for direct messages, groups and mentions are saved from the profile and nothing else is', function () {
        $this->user->updateQuietly(['settings' => Arr::except($this->user->settings ?? [], ['alert_events', 'chat_push'])]);
        $choices = fn () => \App\Actions\SysAdmin\User\UI\GetLoggedUser::run($this->user->fresh())['settings']['chat_push'];
        expect($choices())->toBe(['direct' => true, 'group' => true, 'mention' => true]);

        $save = fn (array $choices) => actingAs($this->user->fresh())->patchJson(route('grp.models.profile.update'), ['chat_push' => $choices]);

        $save(['direct' => true, 'group' => false, 'mention' => true])->assertSuccessful();
        expect($choices())->toBe(['direct' => true, 'group' => false, 'mention' => true])
            ->and(Arr::get($this->user->fresh()->settings, 'chat_push'))->toEqual(['direct' => true, 'group' => false, 'mention' => true]);

        $save(['group' => 'loud'])->assertJsonValidationErrorFor('chat_push.group');
        $save(['everything' => true])->assertJsonValidationErrorFor('chat_push');
        expect($choices()['group'])->toBeFalse();

        $this->user->fresh()->updateQuietly(['settings' => Arr::except($this->user->fresh()->settings, 'chat_push')]);
    });

    test('a browser is registered only for the person who turned it on, until they turn it off or log out', function () {
        actingAs($this->user);
        $endpoint     = 'https://push.example.com/'.Str::uuid();
        $subscription = ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'p', 'auth' => 'a']];
        $isRegistered = fn () => $this->postJson(route('grp.profile.push-subscriptions.check'), ['endpoint' => $endpoint])->assertOk()->json('registered');

        expect($isRegistered())->toBeFalse();
        $this->postJson(route('grp.profile.push-subscriptions.store'), $subscription)->assertOk();
        expect($isRegistered())->toBeTrue();

        actingAs($this->otherUser);
        expect($isRegistered())->toBeFalse();

        actingAs($this->user);
        $this->deleteJson(route('grp.profile.push-subscriptions.delete'), ['endpoint' => $endpoint])->assertOk();
        expect($isRegistered())->toBeFalse();

        $this->postJson(route('grp.profile.push-subscriptions.store'), $subscription)->assertOk();
        $other = $this->user->pushSubscriptions()->create(['endpoint' => $endpoint.'/phone', 'public_key' => 'p', 'auth_token' => 'a']);
        $this->post(route('grp.logout'), ['push_endpoint' => $endpoint])->assertRedirect();
        expect($this->user->pushSubscriptions()->where('endpoint', $endpoint)->exists())->toBeFalse()
            ->and($other->fresh())->not->toBeNull();
        $other->delete();
    });

    test('message is sent, counted unread for the other participant, then read', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $pasted = 'Paste this into the <head> section, a < b > c: <meta name="verification" content="k1b-zy"> <script>alert(1)</script>';
        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => "  {$pasted}\n"]);

        Event::assertDispatched(\App\Events\StaffMessageSent::class);
        expect($conversation->messages()->first()->body)->toBe($pasted);

        $mine   = \App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->user)->firstWhere('id', $conversation->id);
        $theirs = \App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->otherUser)->firstWhere('id', $conversation->id);
        expect((int) $mine->unread_count)->toBe(0)->and((int) $theirs->unread_count)->toBe(1);

        \App\Actions\Chat\Staff\MarkStaffConversationRead::run($conversation, $this->otherUser);
        $theirs = \App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->otherUser)->firstWhere('id', $conversation->id);
        expect((int) $theirs->unread_count)->toBe(0);
    });

    test('a message sent in the same second the conversation was read still counts unread', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $other        = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$other->id]]);

        \Illuminate\Support\Carbon::setTestNow('2026-09-14 10:00:00.100000');
        \App\Actions\Chat\Staff\MarkStaffConversationRead::run($conversation, $other);
        \Illuminate\Support\Carbon::setTestNow('2026-09-14 10:00:00.200000');
        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'same second']);
        \Illuminate\Support\Carbon::setTestNow();

        $theirs = \App\Actions\Chat\Staff\Json\GetStaffConversations::run($other)->firstWhere('id', $conversation->id);
        expect((int) $theirs->unread_count)->toBe(1);
    });

    test('the conversations list loads avatars and contexts once, not per conversation', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'list me']);

        actingAs($this->user);
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $rows    = $this->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data');
        $queries = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query');
        \Illuminate\Support\Facades\DB::disableQueryLog();

        expect(collect($rows)->pluck('ulid'))->toContain($conversation->ulid)
            ->and($queries->filter(fn (string $sql) => str_contains($sql, 'from "media"'))->count())->toBeLessThanOrEqual(1)
            ->and($queries->filter(fn (string $sql) => preg_match('/from "(delivery_notes|orders|picking_sessions)"/', $sql))->count())->toBeLessThanOrEqual(3);
    });

    test('the conversations list sends each avatar once beside the list, with only the links the screens draw', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'avatars apart']);

        $response = actingAs($this->user)->getJson(route('grp.chat.staff.conversations.index'))->assertOk();
        $listed   = collect($response->json('data'))->firstWhere('ulid', $conversation->ulid);
        $sources  = ['original' => 'a', 'original_2x' => 'b', 'avif' => 'c', 'avif_2x' => 'd', 'webp' => 'e', 'webp_2x' => 'f', 'png' => 'g', 'png_2x' => 'h'];

        expect($listed['participants'])->each->not->toHaveKey('avatar')
            ->and($response->getContent())->toContain('"avatars":{')
            ->and(User::chatAvatarOf($sources))->toBe(['original' => 'a', 'original_2x' => 'b', 'avif' => 'c', 'avif_2x' => 'd'])
            ->and(User::chatAvatarOf(null))->toBeNull();
    });

    test('reaction toggles on and off', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $message      = \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'react']);

        \App\Actions\Chat\Staff\ToggleStaffMessageReaction::run($message, $this->otherUser, '👍');
        expect($message->reactions()->count())->toBe(1);
        \App\Actions\Chat\Staff\ToggleStaffMessageReaction::run($message, $this->otherUser, '👍');
        expect($message->reactions()->count())->toBe(0);
    });

    test('a nickname for a colleague is kept for its owner only, and can be cleared', function () {
        $this->user->update(['settings' => [...($this->user->settings ?? []), 'chat_nicknames' => null]]);
        $nicknamesOf = fn (User $user) => (array) \App\Actions\SysAdmin\User\UI\GetLoggedUser::run($user->fresh())['settings']['chat_nicknames'];

        actingAs($this->user)->postJson(route('grp.chat.staff.people.nickname', $this->otherUser->id), ['nickname' => '  SD  '])->assertOk()->assertJsonPath('nicknames.'.$this->otherUser->id, 'SD');
        expect($nicknamesOf($this->user))->toBe([$this->otherUser->id => 'SD'])
            ->and($nicknamesOf($this->otherUser))->not->toHaveKey($this->user->id)
            ->and(json_encode(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($this->otherUser->fresh())))->not->toContain('"SD"');

        actingAs($this->user)->postJson(route('grp.chat.staff.people.nickname', $this->otherUser->id), ['nickname' => str_repeat('x', 41)])->assertJsonValidationErrors('nickname');
        actingAs($this->user)->postJson(route('grp.chat.staff.people.nickname', $this->user->id), ['nickname' => 'Me'])->assertForbidden();

        actingAs($this->user)->postJson(route('grp.chat.staff.people.nickname', $this->otherUser->id), ['nickname' => null])->assertOk();
        expect($nicknamesOf($this->user))->toBe([]);
    });

    test('a reply says who it answers with a short excerpt, and only a message of the same chat can be answered', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $elsewhere    = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id])->id]]);
        $original     = \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->otherUser, ['body' => 'Can you check the Trnava pallet?']);
        $other        = \App\Actions\Chat\Staff\SendStaffMessage::run($elsewhere, $this->user, ['body' => 'Somewhere else']);

        $reply = actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), ['body' => 'On it', 'parent_id' => $original->id])->assertSuccessful();
        expect($reply->json('data.reply_to'))->toBe(['id' => $original->id, 'user_id' => $this->otherUser->id, 'user_name' => $this->otherUser->chatName(), 'text' => 'Can you check the Trnava pallet?']);

        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), ['body' => 'Nope', 'parent_id' => $other->id])->assertJsonValidationErrors('parent_id');
    });

    test('a forwarded message is a copy marked Forwarded, with its own files, that never says where it came from', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        $third   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
        $writer    = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
        $forwarder = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
        $source  = \App\Actions\Chat\Staff\StoreStaffConversation::run($forwarder, ['user_ids' => [$writer->id]]);
        $target  = \App\Actions\Chat\Staff\StoreStaffConversation::run($forwarder, ['user_ids' => [$third->id]]);
        $outside = \App\Actions\Chat\Staff\StoreStaffConversation::run($writer, ['user_ids' => [$third->id]]);

        $sent = actingAs($writer)->post(route('grp.chat.staff.conversations.messages.store', $source), [
            'body'        => 'Supplier quote for the Trnava pallets',
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('Supplier quote.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n")],
        ])->assertSuccessful();
        $original = \App\Models\Chat\StaffMessage::find($sent->json('data.id'));

        $forwarded = actingAs($forwarder)->postJson(route('grp.chat.staff.messages.forward', $original->id), ['conversation' => $target->ulid])->assertSuccessful();
        $copy      = \App\Models\Chat\StaffMessage::find($forwarded->json('data.id'));

        expect($forwarded->json('data.is_forwarded'))->toBeTrue()
            ->and($copy->staff_conversation_id)->toBe($target->id)
            ->and($copy->user_id)->toBe($forwarder->id)
            ->and($copy->body)->toBe('Supplier quote for the Trnava pallets')
            ->and($copy->parent_id)->toBeNull()
            ->and($copy->attachments)->toHaveCount(1)
            ->and($copy->attachments[0]['name'])->toBe('Supplier quote.pdf')
            ->and($copy->attachments[0]['media_id'])->not->toBe($original->attachments[0]['media_id'])
            ->and($original->fresh()->is_forwarded)->toBeFalse()
            ->and(json_encode($forwarded->json('data')))->not->toContain($source->ulid)
            ->and($forwarded->json('data.reply_to'))->toBeNull();

        actingAs($third)->get(route('grp.chat.staff.messages.attachments.show', ['staffMessage' => $copy->id, 'index' => 0]))->assertOk();
        actingAs($third)->get(route('grp.chat.staff.messages.attachments.show', ['staffMessage' => $original->id, 'index' => 0]))->assertNotFound();

        actingAs($third)->postJson(route('grp.chat.staff.messages.forward', $original->id), ['conversation' => $target->ulid])->assertForbidden();
        actingAs($forwarder)->postJson(route('grp.chat.staff.messages.forward', $original->id), ['conversation' => $outside->ulid])->assertForbidden();
        actingAs($forwarder)->postJson(route('grp.chat.staff.messages.forward', $original->id), ['conversation' => 'not-a-chat'])->assertForbidden();
    });

    test('image only message stores media', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);

        $response = actingAs($this->user)
            ->post(route('grp.chat.staff.conversations.messages.store', $conversation), [
                'image' => \Illuminate\Http\UploadedFile::fake()->image('screenshot.png', 40, 40),
            ]);
        $response->assertSuccessful();
        expect($response->json('data.image'))->not->toBeNull()
            ->and($response->json('data.body'))->toBe('');
    });

    test('an office file is sent as a message, opened only by members, listed under Files & links, and other kinds are refused', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        $outsider     = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);

        $sent = actingAs($this->user)->post(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('Supplier quote.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n"),
        ])->assertSuccessful();
        $messageId = $sent->json('data.id');

        expect($sent->json('data.image'))->toBeNull()
            ->and($sent->json('data.file'))->toMatchArray(['name' => 'Supplier quote.pdf', 'type' => 'PDF', 'state' => 'ready', 'opens_in_tab' => true, 'url' => route('grp.chat.staff.messages.file.show', $messageId)])
            ->and(\App\Models\Chat\StaffMessage::find($messageId)->hasImage())->toBeFalse();

        actingAs($outsider)->get(route('grp.chat.staff.messages.file.show', $messageId))->assertNotFound();
        actingAs($this->otherUser)->get(route('grp.chat.staff.messages.file.show', $messageId))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(actingAs($this->otherUser)->get(route('grp.chat.staff.messages.file.show', [$messageId, 'download' => 1]))->headers->get('Content-Disposition'))->toStartWith('attachment');

        $shared = actingAs($this->otherUser)->getJson(route('grp.chat.staff.conversations.files-links', [$conversation, 'kind' => 'files']))->assertOk()->json('items');
        expect(collect($shared)->pluck('kind')->all())->toBe(['file'])
            ->and($shared[0]['file']['name'])->toBe('Supplier quote.pdf')
            ->and(collect(actingAs($this->otherUser)->getJson(route('grp.chat.staff.conversations.files-links', [$conversation, 'kind' => 'media']))->json('items'))->pluck('message_id')->all())->not->toContain($messageId);

        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('tool.exe', 10, 'application/x-msdownload'),
        ])->assertJsonValidationErrors('file');

        $together = actingAs($this->user)->post(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'body'        => 'Quote and photo',
            'attachments' => [
                \Illuminate\Http\UploadedFile::fake()->createWithContent('Second quote.pdf', "%PDF-1.4\n%%EOF\n"),
                \Illuminate\Http\UploadedFile::fake()->image('Sample.png', 40, 40),
            ],
        ])->assertSuccessful();
        $togetherId = $together->json('data.id');
        expect(collect($together->json('data.attachments'))->map(fn ($attachment) => [$attachment['name'], $attachment['is_image']])->all())->toBe([['Second quote.pdf', false], ['Sample.png', true]])
            ->and($together->json('data.attachments.1.thumbnail_url'))->toBe(route('grp.chat.staff.messages.attachments.show', [$togetherId, 1]));
        actingAs($outsider)->get(route('grp.chat.staff.messages.attachments.show', [$togetherId, 0]))->assertNotFound();
        actingAs($this->otherUser)->get(route('grp.chat.staff.messages.attachments.show', [$togetherId, 1]))->assertOk()->assertHeader('Content-Type', 'image/png');
        actingAs($this->otherUser)->get(route('grp.chat.staff.messages.attachments.show', [$togetherId, 5]))->assertNotFound();

        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'attachments' => array_map(fn (int $number) => \Illuminate\Http\UploadedFile::fake()->image('photo-'.$number.'.png', 10, 10), range(1, 6)),
        ])->assertJsonValidationErrors('attachments');
        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('huge.xlsx', 26000, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ])->assertJsonValidationErrors('file');
    });

    test('a video over the media library limit but within the Verba video limit is kept, and served in byte ranges so the staff app can show its first frame and play it while it downloads', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $videoBytes   = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat('v', 200);
        $path         = tempnam(sys_get_temp_dir(), 'verba');
        file_put_contents($path, $videoBytes);
        config(['media-library.max_file_size' => 64]);

        $sent = actingAs($this->user)->post(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'attachments' => [new \Illuminate\Http\UploadedFile($path, 'bay 4.mp4', null, null, true)],
        ])->assertSuccessful();
        expect(config('media-library.max_file_size'))->toBe(64)
            ->and($sent->json('data.attachments.0.is_video'))->toBeTrue();
        $url = route('grp.chat.staff.messages.attachments.show', [$sent->json('data.id'), 0]);

        $whole = actingAs($this->otherUser)->get($url)->assertOk()->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Type', 'video/mp4');
        expect($whole->headers->get('Content-Disposition'))->toStartWith('inline');
        expect(actingAs($this->otherUser)->get($url.'?download=1')->headers->get('Content-Disposition'))->toStartWith('attachment');

        $part = actingAs($this->otherUser)->get($url, ['Range' => 'bytes=4-11'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 4-11/'.strlen($videoBytes));
        expect($part->streamedContent())->toBe('ftypmp42');
    });

    test('a video too big for one request is sent in pieces, joined, kept as an attachment and handed to nginx to play, HELP-5198', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $videoBytes   = "\x00\x00\x00\x14ftypqt  \x00\x00\x02\x00qt  ".str_repeat('v', 200);
        $first        = substr($videoBytes, 0, 100);
        $rest         = substr($videoBytes, 100);
        $uploadId     = (string) \Illuminate\Support\Str::uuid();
        $chunkRoute   = route('grp.chat.staff.conversations.video-chunks.store', $conversation);
        \Illuminate\Support\Facades\File::deleteDirectory(dirname(\App\Actions\Chat\Staff\UploadStaffVideoChunk::partPath($this->user, $uploadId)));
        $chunk        = fn (string $bytes) => \Illuminate\Http\UploadedFile::fake()->createWithContent('part', $bytes);

        actingAs($this->user)->withHeader('Accept', 'application/json')->post($chunkRoute, ['upload_id' => $uploadId, 'offset' => 0, 'chunk' => $chunk($first)])->assertOk()->assertJson(['size' => 100]);
        actingAs($this->user)->withHeader('Accept', 'application/json')->post($chunkRoute, ['upload_id' => $uploadId, 'offset' => 50, 'chunk' => $chunk($rest)])->assertUnprocessable();
        actingAs($this->user)->withHeader('Accept', 'application/json')->post($chunkRoute, ['upload_id' => $uploadId, 'offset' => 100, 'chunk' => $chunk($rest)])->assertOk()->assertJson(['size' => strlen($videoBytes)]);

        $send = fn ($user, string $id, string $name = 'bay 4.mov') => actingAs($user)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), ['uploaded_videos' => [['upload_id' => $id, 'name' => $name]]]);
        $send($this->otherUser, $uploadId)->assertUnprocessable();
        $send($this->user, $uploadId, 'bay 4.pdf')->assertUnprocessable();

        $notVideo = (string) \Illuminate\Support\Str::uuid();
        actingAs($this->user)->withHeader('Accept', 'application/json')->post($chunkRoute, ['upload_id' => $notVideo, 'offset' => 0, 'chunk' => $chunk('just text, not a video')])->assertOk();
        $send($this->user, $notVideo)->assertUnprocessable();

        $sent = $send($this->user, $uploadId)->assertSuccessful();
        expect($sent->json('data.attachments.0.is_video'))->toBeTrue()
            ->and($sent->json('data.attachments.0.size'))->toBe(strlen($videoBytes))
            ->and(is_file(\App\Actions\Chat\Staff\UploadStaffVideoChunk::partPath($this->user, $uploadId)))->toBeFalse();

        config(['filesystems.disks.'.config('media-library.disk_name').'.accel_location' => '/_media_accel']);
        $url    = route('grp.chat.staff.messages.attachments.show', [$sent->json('data.id'), 0]);
        $served = actingAs($this->otherUser)->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $media  = \App\Models\Helpers\Media::find(\App\Models\Chat\StaffMessage::find($sent->json('data.id'))->attachments[0]['media_id']);
        expect($served->headers->get('X-Accel-Redirect'))->toBe('/_media_accel/'.implode('/', array_map('rawurlencode', explode('/', $media->getPathRelativeToRoot()))))
            ->and($served->getContent())->toBe('');
        actingAs(User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]))->get($url)->assertNotFound();

        foreach (range(1, \App\Models\Chat\StaffMessage::MAX_ATTACHMENTS - 1) as $ignored) {
            actingAs($this->user)->withHeader('Accept', 'application/json')->post($chunkRoute, ['upload_id' => (string) \Illuminate\Support\Str::uuid(), 'offset' => 0, 'chunk' => $chunk($first)])->assertOk();
        }
        actingAs($this->user)->withHeader('Accept', 'application/json')->post($chunkRoute, ['upload_id' => (string) \Illuminate\Support\Str::uuid(), 'offset' => 0, 'chunk' => $chunk($first)])->assertUnprocessable();
        foreach (glob(dirname(\App\Actions\Chat\Staff\UploadStaffVideoChunk::partPath($this->user, $uploadId)).'/*.part') as $index => $part) {
            touch($part, now()->subMinutes($index === 0 ? 0 : \App\Actions\Chat\Staff\UploadStaffVideoChunk::IDLE_MINUTES + 1)->getTimestamp());
        }
        actingAs($this->user)->withHeader('Accept', 'application/json')->post($chunkRoute, ['upload_id' => (string) \Illuminate\Support\Str::uuid(), 'offset' => 0, 'chunk' => $chunk($first)])->assertOk();
        expect(glob(dirname(\App\Actions\Chat\Staff\UploadStaffVideoChunk::partPath($this->user, $uploadId)).'/*.part'))->toHaveCount(2);
        \Illuminate\Support\Facades\File::deleteDirectory(dirname(\App\Actions\Chat\Staff\UploadStaffVideoChunk::partPath($this->user, $uploadId)));
    });

    test('a voice message is stored, transcribed into its body without the silence, heard only by members and ticked once when someone else plays it, INI-605', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\Voice\TranscribeStaffVoiceMessage::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        $spoken = ['segments' => [
            ['text' => ' Pick the blue boxes first.', 'no_speech_prob' => 0.05, 'avg_logprob' => -0.2],
            ['text' => ' Thank you.', 'no_speech_prob' => 0.92, 'avg_logprob' => -1.6],
        ]];
        Http::fake(['api.openai.com/v1/audio/transcriptions' => Http::sequence()->push($spoken)->push($spoken)->push(['segments' => [['text' => ' You', 'no_speech_prob' => 0.3, 'avg_logprob' => -0.7]]])]);
        $stranger     = User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);

        $sent = actingAs($this->user)->post(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'voice'          => \Illuminate\Http\UploadedFile::fake()->create('voice-message.webm', 12, 'audio/webm'),
            'voice_duration' => 4.3,
        ])->assertSuccessful();
        expect($sent->json('data.body'))->toBe('')
            ->and($sent->json('data.image'))->toBeNull()
            ->and($sent->json('data.voice.status'))->toBe('transcribing')
            ->and($sent->json('data.voice.duration'))->toEqual(4.3);
        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), [
            'voice'          => \Illuminate\Http\UploadedFile::fake()->create('voice-message.webm', 12, 'audio/webm'),
            'voice_duration' => 2,
            'image'          => \Illuminate\Http\UploadedFile::fake()->image('shelf.png', 40, 40),
        ])->assertUnprocessable()->assertJsonValidationErrors('voice');
        $message = \App\Models\Chat\StaffMessage::findOrFail($sent->json('data.id'));
        \Illuminate\Support\Facades\Bus::assertDispatched(fn (\Lorisleiva\Actions\Decorators\JobDecorator $job) => $job->decorates(\App\Actions\Chat\Staff\Voice\TranscribeStaffVoiceMessage::class));

        \App\Actions\Chat\Staff\Voice\TranscribeStaffVoiceMessage::run($message->id);
        $message->refresh();
        expect($message->body)->toBe('Pick the blue boxes first.')
            ->and($message->voice['status'])->toBe(\App\Models\Chat\StaffMessage::VOICE_TRANSCRIBED);
        Event::assertDispatched(\App\Events\StaffMessageSent::class, fn (\App\Events\StaffMessageSent $event) => $event->event === 'staff-message-updated' && $event->message->is($message));

        actingAs($this->otherUser)->get(route('grp.chat.staff.messages.voice.show', $message))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        actingAs($stranger)->get(route('grp.chat.staff.messages.voice.show', $message))->assertNotFound();
        actingAs($stranger)->post(route('grp.chat.staff.messages.voice.listened', $message))->assertNotFound();

        actingAs($this->user)->post(route('grp.chat.staff.messages.voice.listened', $message))->assertNoContent();
        expect($message->refresh()->voiceListenerIds())->toBe([]);
        actingAs($this->otherUser)->post(route('grp.chat.staff.messages.voice.listened', $message))->assertNoContent();
        actingAs($this->otherUser)->post(route('grp.chat.staff.messages.voice.listened', $message))->assertNoContent();
        expect($message->refresh()->voiceListenerIds())->toBe([$this->otherUser->id]);
        expect(\App\Actions\Chat\Staff\Voice\MarkStaffVoiceMessageListened::run($message, $this->otherUser))->toBeFalse();

        $text = actingAs($this->otherUser)->post(route('grp.chat.staff.voice.transcribe'), [
            'voice' => \Illuminate\Http\UploadedFile::fake()->create('voice-message.m4a', 12, 'audio/mp4'),
        ])->assertOk()->json('text');
        expect($text)->toBe('Pick the blue boxes first.');

        expect(\App\Actions\Chat\Staff\Voice\TranscribeAudio::run('noise', 'voice.webm'))->toBe('');
    });

    test('files and links lists pictures, GIFs and web links, filtered, searched, sorted and paged, never past the moment the person left', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['name' => 'Files '.\Illuminate\Support\Str::random(8), 'user_ids' => [$this->otherUser->id]]);
        $send = fn (array $data, ?User $as = null) => actingAs($as ?? $this->user)->post(route('grp.chat.staff.conversations.messages.store', $conversation), $data)->assertSuccessful();

        $send(['body' => 'Spec at https://example.com/spec. Also https://example.com/spec']);
        $send(['image' => \Illuminate\Http\UploadedFile::fake()->image('shelf-photo.png', 40, 40)]);
        $send(['body' => 'https://media.example.com/party.gif']);
        $send(['body' => 'nothing to see']);
        $send(['body' => 'Order https://example.com/order/7'], $this->otherUser);

        $url   = fn (array $query = []) => route('grp.chat.staff.conversations.files-links', ['staffConversation' => $conversation->ulid] + $query);
        $keys  = fn (array $items) => array_map(fn (array $item) => $item['kind'].':'.($item['link']['url'] ?? $item['media']['gif_url'] ?? $item['media']['name']), $items);
        $fetch = fn (array $query = [], ?User $as = null) => actingAs($as ?? $this->user)->getJson($url($query))->assertOk()->json();

        $all = $fetch();
        expect($keys($all['items']))->toBe(['link:https://example.com/order/7', 'media:https://media.example.com/party.gif', 'media:shelf-photo.png', 'link:https://example.com/spec'])
            ->and($all['next_cursor'])->toBeNull()
            ->and($all['items'][0]['shared_by'])->toBe($this->otherUser->chatName())
            ->and($all['items'][2]['media']['image'])->not->toBeNull();

        expect($keys($fetch(['kind' => 'media'])['items']))->toBe(['media:https://media.example.com/party.gif', 'media:shelf-photo.png'])
            ->and($keys($fetch(['kind' => 'links', 'sort' => 'oldest'])['items']))->toBe(['link:https://example.com/spec', 'link:https://example.com/order/7'])
            ->and($keys($fetch(['q' => 'SHELF'])['items']))->toBe(['media:shelf-photo.png']);

        $conversation->messages()->orderBy('id')->first()->update(['created_at' => now()->subHour()]);
        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['left_at' => now()->subMinutes(30)->format(\App\Models\Chat\StaffConversation::PRECISE_DATE_FORMAT)]);
        expect($keys($fetch(['kind' => 'links'], $this->otherUser)['items']))->toBe(['link:https://example.com/spec']);

        foreach (range(1, GetStaffConversationFilesAndLinks::PER_PAGE + 1) as $i) {
            $send(['body' => "Link https://example.com/page/{$i}"]);
        }
        $first = $fetch(['kind' => 'links']);
        $rest  = $fetch(['kind' => 'links', 'cursor' => $first['next_cursor']]);
        expect($first['next_cursor'])->not->toBeNull()
            ->and(count($first['items']) + count($rest['items']))->toBe(GetStaffConversationFilesAndLinks::PER_PAGE + 3)
            ->and($rest['next_cursor'])->toBeNull();

        actingAs($this->user)->getJson($url(['kind' => 'everything']))->assertUnprocessable();
        actingAs(User::factory()->create(['group_id' => $this->user->group_id]))->getJson($url())->assertForbidden();
    });

    test('files and links are found by the name of a sent file or of any attachment, not only by the words', function () {
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['name' => 'Names '.\Illuminate\Support\Str::random(8), 'user_ids' => [$this->otherUser->id]]);
        $conversation->messages()->create(['user_id' => $this->user->id, 'body' => '', 'file' => ['name' => 'verba_70mb.mp4', 'size' => 70_100_000, 'mime' => 'video/mp4']]);
        $conversation->messages()->create(['user_id' => $this->user->id, 'body' => '', 'attachments' => [['media_id' => 1, 'name' => 'notes.txt', 'size' => 10, 'mime' => 'text/plain', 'is_image' => false], ['media_id' => 2, 'name' => 'Verba-plan.pdf', 'size' => 20, 'mime' => 'application/pdf', 'is_image' => false]]]);
        $conversation->messages()->create(['user_id' => $this->user->id, 'body' => '', 'file' => ['name' => 'invoice.pdf', 'size' => 10, 'mime' => 'application/pdf']]);

        $names = fn (string $search) => array_column(array_column(actingAs($this->user)->getJson(route('grp.chat.staff.conversations.files-links', ['staffConversation' => $conversation->ulid, 'q' => $search]))->assertOk()->json('items'), 'file'), 'name');

        expect($names('verba'))->toBe(['Verba-plan.pdf', 'verba_70mb.mp4'])
            ->and($names('notes'))->toBe(['notes.txt'])
            ->and($names('missing'))->toBe([]);

        $conversation->messages()->create(['user_id' => $this->user->id, 'body' => '', 'attachments' => [['media_id' => 3, 'name' => 'shelf.png', 'size' => 10, 'mime' => 'image/png', 'is_image' => true]]]);
        $kinds = fn (string $kind) => collect(actingAs($this->user)->getJson(route('grp.chat.staff.conversations.files-links', ['staffConversation' => $conversation->ulid, 'kind' => $kind]))->assertOk()->json('items'))
            ->mapWithKeys(fn (array $item) => [$item['file']['name'] => $item['kind']])->all();

        $media = $kinds('media');
        expect(array_unique(array_values($media)))->toBe(['media'])
            ->and($media)->toHaveKey('verba_70mb.mp4')
            ->and($kinds('files'))->toHaveKey('invoice.pdf')
            ->and($kinds('files'))->not->toHaveKey('verba_70mb.mp4')
            ->and($kinds('all'))->toMatchArray(['verba_70mb.mp4' => 'media', 'invoice.pdf' => 'file']);
    });

    test('a chat is searched by its words, only by its people and never past the moment they left', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $third        = User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id, $third->id], 'name' => 'Search room']);
        $word         = 'zebra'.Str::lower(Str::random(8));
        $send         = fn (string $body) => $conversation->messages()->create(['user_id' => $this->user->id, 'body' => $body]);

        $old     = $send("The {$word} order is packed");
        $literal = $send("100% {$word}");
        $send("https://media.example.com/{$word}.gif");
        $send('nothing to see');

        $url   = fn (string $search) => route('grp.chat.staff.conversations.search', ['staffConversation' => $conversation->ulid, 'q' => $search]);
        $found = fn (string $search, ?User $as = null) => array_column(actingAs($as ?? $this->user)->getJson($url($search))->assertOk()->json('items'), 'message_id');

        expect($found(Str::upper($word)))->toBe([$literal->id, $old->id])
            ->and($found('100% '.$word))->toBe([$literal->id])
            ->and($found('%%'))->toBe([])
            ->and($found('missing'.$word))->toBe([]);

        $languageId = $this->user->language_id;
        $translated = $send('palabras');
        $translated->translations()->create(['language_id' => $languageId, 'body' => "other {$word} text"]);
        expect($found("other {$word}"))->toBe([$translated->id]);

        $old->update(['created_at' => now()->subHour()]);
        $conversation->participants()->updateExistingPivot($this->otherUser->id, ['left_at' => now()->subMinutes(30)->format(\App\Models\Chat\StaffConversation::PRECISE_DATE_FORMAT)]);
        expect($found($word, $this->otherUser))->toBe([$old->id]);

        $literal->delete();
        expect($found($word))->not->toContain($literal->id);

        actingAs($this->user)->getJson($url('z'))->assertUnprocessable();
        actingAs(User::factory()->create(['group_id' => $this->user->group_id]))->getJson($url($word))->assertForbidden();
    });

    test('non participant is rejected by the message endpoint', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        $stranger     = User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);

        actingAs($stranger)
            ->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), ['body' => 'intrude'])
            ->assertForbidden();
    });

    test('a message is accepted up to 5,000 characters counted as the chat box counts them, and refused above, INI-508', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $send         = fn (string $body) => actingAs($this->user)
            ->postJson(route('grp.chat.staff.conversations.messages.store', $conversation), ['body' => $body]);
        $before       = $conversation->messages()->count();

        $send(str_repeat('😀', 5000))->assertSuccessful();
        $send('  '.str_repeat('a', 5000)."\n")->assertSuccessful();
        $send(str_repeat('a', 5001))->assertUnprocessable()->assertJsonValidationErrors('body');

        expect($conversation->messages()->count())->toBe($before + 2);
    });

    test('a message tried again with its key is saved once; without a key, with another key, from someone else or in another chat it is another message', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        Storage::fake('local');
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $group        = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id, User::factory()->create(['group_id' => $this->user->group_id])->id]]);
        $send         = fn (array $fields, ?User $as = null, $to = null) => actingAs($as ?? $this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $to ?? $conversation), $fields);
        $before       = $conversation->messages()->count();

        $first = $send(['body' => 'Only once', 'idempotency_key' => 'pending-1'])->assertCreated()->json('data.id');
        expect($send(['body' => 'Only once', 'idempotency_key' => 'pending-1'])->assertOk()->json('data.id'))->toBe($first)
            ->and($conversation->messages()->count())->toBe($before + 1);
        Event::assertDispatchedTimes(\App\Events\StaffMessageSent::class, 1);

        $send(['body' => 'Only once', 'idempotency_key' => 'pending-2'])->assertCreated();
        $send(['body' => 'Only once', 'idempotency_key' => 'pending-1'], $this->otherUser)->assertCreated();
        $send(['body' => 'Only once'])->assertCreated();
        $send(['body' => 'Only once'])->assertCreated();
        expect($conversation->messages()->count())->toBe($before + 5);
        $send(['body' => 'Only once', 'idempotency_key' => 'pending-1'], to: $group)->assertCreated();

        $send(['body' => str_repeat('a', 5001), 'idempotency_key' => 'pending-3'])->assertUnprocessable();
        $send(['body' => 'Shorter now', 'idempotency_key' => 'pending-3'])->assertCreated();
        $send(['body' => 'x', 'idempotency_key' => 'not a key'])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');

        $withFile = fn () => actingAs($this->user)->post(route('grp.chat.staff.conversations.messages.store', $conversation), ['idempotency_key' => 'pending-4', 'attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('notes.txt', 'Hello')]], ['Accept' => 'application/json']);
        $file     = $withFile()->assertCreated()->json('data.id');
        expect($withFile()->assertOk()->json('data.id'))->toBe($file)
            ->and($conversation->messages()->count())->toBe($before + 7);
    });

    test('a message still being saved is not saved a second time by the try that comes meanwhile', function () {
        $target = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);
        $before = $target->messages()->count();
        $key    = implode(':', ['staff-write-once', 'message', $this->user->id, 'staff_conversations', $target->id, 'busy']);
        \Illuminate\Support\Sleep::fake(syncWithCarbon: true);
        $first = Cache::lock($key.':lock', 300);
        expect($first->get())->toBeTrue();

        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $target), ['body' => 'Busy', 'idempotency_key' => 'busy'])->assertStatus(409);
        expect($target->messages()->count())->toBe($before);
        $first->release();
    });

    test('the unread number counts every message in chats with people, only mentions elsewhere, and nothing muted; the list and the push agree', function () {
        Event::fake([\App\Events\StaffMessageSent::class, \App\Events\StaffConversationRead::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $reader = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
        $chat   = fn (array $people, array $changes = []) => tap(\App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => $people]))->update($changes);
        $write  = fn ($conversation, string $body, array $mentions = []) => $conversation->messages()->create(['user_id' => $this->user->id, 'body' => $body, 'mentions' => $mentions]);
        $direct = $chat([$reader->id]);
        $group  = $chat([$reader->id, $this->otherUser->id]);
        $desk   = $chat([$reader->id, $this->otherUser->id], ['name' => 'Packing tips']);
        $ops    = $chat([$reader->id, $this->otherUser->id], ['context_type' => 'Order', 'context_id' => 0, 'name' => 'SO-77']);
        $muted  = $chat([$reader->id, User::factory()->create(['group_id' => $this->user->group_id])->id]);
        foreach ([$direct, $group, $desk, $ops, $muted] as $conversation) {
            $conversation->update(['last_message_at' => now()]);
            $write($conversation, 'one');
            $write($conversation, 'two');
        }
        $write($desk, 'for you', [$reader->id]);
        $write($ops, 'for you', [$reader->id]);
        $muted->participants()->updateExistingPivot($reader->id, ['muted_at' => now()]);

        $rows = fn () => collect(actingAs($reader)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data'))->pluck('badge_count', 'ulid');
        expect($rows()->only([$direct->ulid, $group->ulid, $desk->ulid, $ops->ulid, $muted->ulid])->all())->toEqualCanonicalizing([$direct->ulid => 2, $group->ulid => 2, $desk->ulid => 1, $ops->ulid => 1, $muted->ulid => 0])
            ->and(\App\Actions\Chat\Staff\StaffUnreadNumber::of($reader))->toBe(6)
            ->and($rows()->sum())->toBe(6);

        $write($muted, 'for you', [$reader->id]);
        $write($muted, 'for you too', [$reader->id]);
        $mentionCounts = collect(actingAs($reader)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data'))->pluck('mention_count', 'ulid');
        expect($mentionCounts[$muted->ulid])->toBe(2)
            ->and($mentionCounts[$desk->ulid])->toBe(1);
    });

    test('reading tells the reader\'s other apps only when something became read, and a background load reads nothing', function () {
        Event::fake([\App\Events\StaffMessageSent::class, \App\Events\StaffConversationRead::class]);
        $reader       = User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$reader->id]]);
        $conversation->messages()->create(['user_id' => $this->user->id, 'body' => 'Hello']);
        $messages = fn (array $query = []) => actingAs($reader)->getJson(route('grp.chat.staff.conversations.messages.index', ['staffConversation' => $conversation, ...$query]))->assertOk()->assertJsonCount(1, 'data');
        $readAt   = fn () => $conversation->participants()->whereKey($reader->id)->first()->pivot->last_read_at;
        $channels = fn () => Event::dispatched(\App\Events\StaffConversationRead::class)->map(fn (array $call) => collect($call[0]->broadcastOn())->map->name->all())->all();

        $messages(['mark_read' => 0]);
        expect($readAt())->toBeNull();
        Event::assertNotDispatched(\App\Events\StaffConversationRead::class);

        $messages();
        $messages();
        $others = 'private-grp.personal.'.$this->user->id;
        expect($readAt())->not->toBeNull()
            ->and($channels()[0])->toEqualCanonicalizing([$others, 'private-grp.personal.'.$reader->id])
            ->and($channels()[1])->toBe([$others]);
    });

    test('empty conversation is listed only for its creator until a message is sent', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $newcomer     = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$newcomer->id]]);

        expect(\App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->user)->firstWhere('id', $conversation->id))->not->toBeNull()
            ->and(\App\Actions\Chat\Staff\Json\GetStaffConversations::run($newcomer)->firstWhere('id', $conversation->id))->toBeNull();

        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'now you see me']);

        expect(\App\Actions\Chat\Staff\Json\GetStaffConversations::run($newcomer)->firstWhere('id', $conversation->id))->not->toBeNull();
    });
});

describe('staff messaging mentions', function () {
    test('mention resolves to participant and flags unread for them', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $nickname = 'adamm'.Str::lower(Str::random(6));
        $other    = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'nickname' => $nickname]);

        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$other->id]]);
        $message      = \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => "hey @$nickname check this"]);

        expect($message->mentions)->toBe([$other->id]);

        $theirs = \App\Actions\Chat\Staff\Json\GetStaffConversations::run($other)->firstWhere('id', $conversation->id);
        $mine   = \App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->user)->firstWhere('id', $conversation->id);
        expect($theirs->has_mention)->toBeTruthy()
            ->and($mine->has_mention)->toBeFalsy();
    });
});

describe('staff messaging page', function () {
    beforeEach(function () {
        $this->otherUser = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
    });

    test('index renders the messaging page', function () {
        actingAs($this->user)->get(route('grp.chat.staff.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Chat/StaffMessaging'));
    });

    test('show renders the messaging page for a participant', function () {
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$this->otherUser->id]]);

        actingAs($this->user)->get(route('grp.chat.staff.show', $conversation))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Chat/StaffMessaging'));
    });

    test('a chat opened by its address carries itself, so the page shows it even before the browser\'s chat list has it, HELP-5074', function () {
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->otherUser, ['user_ids' => [$this->user->id]]);

        actingAs($this->user)->get(route('grp.chat.staff.show', $conversation))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Chat/StaffMessaging')
                ->where('selected_ulid', $conversation->ulid)
                ->where('selected_conversation.ulid', $conversation->ulid));
    });
});

describe('staff messaging context shortcuts', function () {
    test('ask CRM on an order opens one group conversation with the shop CRM role holders', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        $product = Product::where("shop_id", $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order   = createOrder($this->customer, $product);

        $crmUser = User::factory()->create(['group_id' => $this->user->group_id]);
        setPermissionsTeamId($this->user->group_id);
        $crmUser->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::CUSTOMER_SERVICE_CLERK->value, $this->shop));

        expect(\App\Actions\Chat\Staff\GetStaffAudience::run('crm', $order)->pluck('id'))->toContain($crmUser->id);

        $first  = \App\Actions\Chat\Staff\OpenStaffContextConversation::run($this->user, $order, 'crm');
        $second = \App\Actions\Chat\Staff\OpenStaffContextConversation::run($this->user, $order, 'crm');

        expect($first->id)->toBe($second->id)
            ->and($first->type)->toBe('group')
            ->and($first->context_type)->toBe('Order')
            ->and($first->context_id)->toBe($order->id)
            ->and($first->participants()->pluck('users.id'))->toContain($crmUser->id, $this->user->id);

        $resource = (new \App\Http\Resources\Chat\StaffConversationResource($first->load('participants')))->resolve();
        expect($resource['context_label'])->toBe($order->reference)
            ->and($resource['name'])->toBe($order->reference)
            ->and(\App\Actions\Chat\Staff\GetStaffAudience::existingChats($order))->toBe([['audience' => 'crm', 'ulid' => $first->ulid]])
            ->and($resource['context_url'])->toContain($order->slug);
    });

    test('V·Ops offers nobody a question to themselves: customer services only ask the warehouse, the warehouse only asks CRM, INI-635', function () {
        $product   = Product::where('shop_id', $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order     = createOrder($this->customer, $product);
        $both      = [['key' => 'warehouse', 'label' => 'Ask warehouse'], ['key' => 'crm', 'label' => 'Ask CRM']];
        $crmUser   = User::factory()->create(['group_id' => $this->user->group_id]);
        $packer    = User::factory()->create(['group_id' => $this->user->group_id]);
        $bystander = User::factory()->create(['group_id' => $this->user->group_id]);
        setPermissionsTeamId($this->user->group_id);
        $crmUser->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::CUSTOMER_SERVICE_CLERK->value, $this->shop));
        $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['staff_chat' => ['warehouse_user_ids' => [$packer->id]]])]);

        expect(array_column(\App\Actions\Chat\Staff\GetStaffAudience::offeredTo($crmUser, $both, $order), 'key'))->toBe(['warehouse'])
            ->and(array_column(\App\Actions\Chat\Staff\GetStaffAudience::offeredTo($packer, $both, $order), 'key'))->toBe(['crm'])
            ->and(array_column(\App\Actions\Chat\Staff\GetStaffAudience::offeredTo($bystander, $both, $order), 'key'))->toBe(['warehouse', 'crm']);
    });

    test('V·Ops offers someone on both sides either side, except a side that is only them, HELP-5238', function () {
        $product  = Product::where('shop_id', $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order    = createOrder($this->customer, $product);
        $both     = [['key' => 'warehouse', 'label' => 'Ask warehouse'], ['key' => 'crm', 'label' => 'Ask CRM']];
        $crmUser  = User::factory()->create(['group_id' => $this->user->group_id]);
        $packer   = User::factory()->create(['group_id' => $this->user->group_id]);
        $twoHats  = User::factory()->create(['group_id' => $this->user->group_id]);
        setPermissionsTeamId($this->user->group_id);
        $crmRole = \App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::CUSTOMER_SERVICE_CLERK->value, $this->shop);
        $crmUser->assignRole($crmRole);
        $twoHats->assignRole($crmRole);
        $settings = $this->organisation->settings ?? [];

        $this->organisation->update(['settings' => array_merge($settings, ['staff_chat' => ['warehouse_user_ids' => [$packer->id, $twoHats->id]]])]);
        expect(array_column(\App\Actions\Chat\Staff\GetStaffAudience::offeredTo($twoHats, $both, $order), 'key'))->toBe(['warehouse', 'crm']);

        $this->organisation->update(['settings' => array_merge($settings, ['staff_chat' => ['warehouse_user_ids' => [$twoHats->id]]])]);
        expect(array_column(\App\Actions\Chat\Staff\GetStaffAudience::offeredTo($twoHats, $both, $order), 'key'))->toBe(['crm'])
            ->and(array_column(\App\Actions\Chat\Staff\GetStaffAudience::offeredTo($crmUser, $both, $order), 'key'))->toBe(['warehouse']);
    });
});

describe('staff messaging audience mapping', function () {
    test('org crm list is ignored, shop crm list wins', function () {
        $product = Product::where('shop_id', $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order   = createOrder($this->customer, $product);
        $other   = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);

        \Illuminate\Support\Facades\Cache::put('staff-last-active:'.$other->id, now()->timestamp);
        $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['staff_chat' => ['crm_user_ids' => [$other->id]]])]);

        expect(\App\Actions\Chat\Staff\GetStaffAudience::run('crm', $order)->pluck('id')->all())->not->toBe([$other->id]);

        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['staff_chat' => ['crm_user_ids' => [$other->id]]])]);

        expect(\App\Actions\Chat\Staff\GetStaffAudience::run('crm', $order)->pluck('id')->all())->toBe([$other->id]);
    });

    test('org warehouse list is the fallback when shop has none', function () {
        $product = Product::where('shop_id', $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order   = createOrder($this->customer, $product);
        $other   = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);

        $shopSettings = $this->shop->settings ?? [];
        \Illuminate\Support\Arr::set($shopSettings, 'staff_chat.warehouse_user_ids', []);
        $this->shop->update(['settings' => $shopSettings]);
        \Illuminate\Support\Facades\Cache::put('staff-last-active:'.$other->id, now()->timestamp);
        $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['staff_chat' => ['warehouse_user_ids' => [$other->id]]])]);

        expect(\App\Actions\Chat\Staff\GetStaffAudience::run('warehouse', $order)->pluck('id')->all())->toBe([$other->id]);
    });
});

describe('staff messaging routing', function () {
    test('shop primary wins over org', function () {
        $product = Product::where('shop_id', $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order   = createOrder($this->customer, $product);
        $a       = User::factory()->create(['group_id' => $this->user->group_id]);

        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['staff_chat' => ['crm_user_ids' => [$a->id]]])]);
        \Illuminate\Support\Facades\Cache::put('staff-last-active:'.$a->id, now()->timestamp);

        expect(\App\Actions\Chat\Staff\GetStaffAudience::run('crm', $order)->pluck('id')->all())->toBe([$a->id]);
    });

    test('inactive primary falls back to active backup', function () {
        $product = Product::where('shop_id', $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order   = createOrder($this->customer, $product);
        $a       = User::factory()->create(['group_id' => $this->user->group_id]);
        $b       = User::factory()->create(['group_id' => $this->user->group_id]);

        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['staff_chat' => ['crm_user_ids' => [$a->id], 'crm_backup_user_ids' => [$b->id]]])]);
        \Illuminate\Support\Facades\Cache::forget('staff-last-active:'.$a->id);
        \Illuminate\Support\Facades\Cache::put('staff-last-active:'.$b->id, now()->timestamp);

        expect(\App\Actions\Chat\Staff\GetStaffAudience::run('crm', $order)->pluck('id')->all())->toBe([$b->id]);
    });

    test('nobody active returns primary and backup together', function () {
        $product = Product::where('shop_id', $this->shop->id)->first() ?? createProduct($this->shop)[1];
        $order   = createOrder($this->customer, $product);
        $a       = User::factory()->create(['group_id' => $this->user->group_id]);
        $b       = User::factory()->create(['group_id' => $this->user->group_id]);

        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['staff_chat' => ['crm_user_ids' => [$a->id], 'crm_backup_user_ids' => [$b->id]]])]);
        \Illuminate\Support\Facades\Cache::forget('staff-last-active:'.$a->id);
        \Illuminate\Support\Facades\Cache::forget('staff-last-active:'.$b->id);

        expect(\App\Actions\Chat\Staff\GetStaffAudience::run('crm', $order)->pluck('id')->sort()->values()->all())->toBe(collect([$a->id, $b->id])->sort()->values()->all());
    });
});

describe('staff messaging picking session', function () {
    test('ask CRM on a picking session opens one group conversation with the shop CRM role holders', function () {
        $pickingSession = \App\Models\Inventory\PickingSession::create([
            'group_id'        => $this->warehouse->group_id,
            'organisation_id' => $this->warehouse->organisation_id,
            'warehouse_id'    => $this->warehouse->id,
            'user_id'         => $this->user->id,
            'reference'       => 'staff-chat-'.uniqid(),
        ]);

        $first  = \App\Actions\Chat\Staff\OpenStaffContextConversation::run($this->user, $pickingSession, 'crm');
        $second = \App\Actions\Chat\Staff\OpenStaffContextConversation::run($this->user, $pickingSession, 'crm');

        expect($first->id)->toBe($second->id)
            ->and($first->context_type)->toBe('PickingSession');

        $resource = (new \App\Http\Resources\Chat\StaffConversationResource($first->load('participants')))->resolve();
        expect($resource['context_url'])->toContain($pickingSession->slug);
    });
});

describe('staff messaging team', function () {
    test('team membership toggles and coworkers endpoint flags it', function () {
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);

        expect(\App\Actions\Chat\Staff\ToggleStaffTeamMember::run($this->user, $other))->toBeTrue()
            ->and($this->user->teamMembers()->count())->toBe(1);

        $coworkers = actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index'))->assertOk()->json('data');
        $row = collect($coworkers)->firstWhere('id', $other->id);
        expect($row['in_team'])->toBeTrue()
            ->and($row['organisation_ids'])->toBeArray();

        expect(\App\Actions\Chat\Staff\ToggleStaffTeamMember::run($this->user, $other))->toBeFalse()
            ->and($this->user->teamMembers()->count())->toBe(0);
    });

    test('the coworkers list names the organisation each person is employed in, for grouping people online by organisation', function () {
        $employee = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($this->organisation, array_merge(\App\Models\HumanResources\Employee::factory()->definition(), [
            'alias'         => 'ON'.\Illuminate\Support\Str::random(8),
            'worker_number' => 'ON'.\Illuminate\Support\Str::random(8),
            'state'         => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING,
            'username'      => 'onlinenow'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10)),
            'password'      => 'online-now-password',
        ]));
        $employed = $employee->getUser();
        $loose    = User::factory()->create(['group_id' => $this->user->group_id, 'status' => true]);
        \Illuminate\Support\Facades\Cache::forget('staff-coworkers:'.$this->user->group_id);

        $rows = collect(actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index'))->assertOk()->json('data'));

        expect($rows->firstWhere('id', $employed->id)['employer'])->toBe(['id' => $this->organisation->id, 'name' => $this->organisation->name])
            ->and($rows->firstWhere('id', $loose->id)['employer'])->toBeNull()
            ->and($rows->firstWhere('id', $employed->id)['is_bot'])->toBeFalse()
            ->and($rows->firstWhere('id', $employed->id)['handle'])->toBe($employed->nickname ?: $employed->username);
    });

    test('the coworkers poll shares the group list between viewers but keeps team and closeness per viewer', function () {
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);

        \Illuminate\Support\Facades\Cache::forget('staff-coworkers:'.$this->user->group_id);
        \App\Actions\Chat\Staff\ToggleStaffTeamMember::run($this->user, $other);

        actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index'))->assertOk();

        \Illuminate\Support\Facades\DB::enableQueryLog();
        $mine = actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index'))->assertOk()->json('data');
        $queryLog          = collect(\Illuminate\Support\Facades\DB::getQueryLog());
        $queriesOnWarmPoll = $queryLog
            ->filter(fn (array $query) => preg_match('/"(users|user_has_models|employees|media|user_has_team_members)"/', $query['query']))
            ->count();
        expect($queryLog->count())->toBeLessThanOrEqual(6);
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $theirs = actingAs($other)->getJson(route('grp.chat.staff.coworkers.index'))->assertOk()->json('data');

        expect(collect($mine)->firstWhere('id', $other->id)['in_team'])->toBeTrue()
            ->and(collect($mine)->pluck('id'))->not->toContain($this->user->id)
            ->and(collect($theirs)->pluck('id'))->not->toContain($other->id)
            ->and(collect($theirs)->firstWhere('id', $this->user->id)['in_team'])->toBeFalse()
            ->and($queriesOnWarmPoll)->toBeLessThanOrEqual(2);

        $searched = actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index', ['q' => $other->chatName()]))->assertOk()->json('data');
        expect(collect($searched)->pluck('id'))->toContain($other->id);

        \App\Actions\Chat\Staff\ToggleStaffTeamMember::run($this->user, $other);
    });

    test('the presence poll returns only who is active or on the telephone, matching the full list', function () {
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);

        \Illuminate\Support\Facades\Cache::put('staff-last-active:'.$other->id, 1_700_000_000, 60);

        $full     = collect(actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index'))->assertOk()->json('data'))->keyBy('id');
        $presence = collect(actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index', ['presence' => 1]))->assertOk()->json('data'))->keyBy('id');

        expect($presence->keys()->sort()->values()->all())->toBe($full->keys()->sort()->values()->all())
            ->and(array_keys($presence[$other->id]))->toBe(['id', 'last_active_at', 'slack_active', 'status', 'quiet_until', 'leave_until', 'on_call', 'on_call_since'])
            ->and($presence[$other->id]['last_active_at'])->toBe(1_700_000_000)
            ->and($presence[$other->id])->toBe(\Illuminate\Support\Arr::only($full[$other->id], ['id', 'last_active_at', 'slack_active', 'status', 'quiet_until', 'leave_until', 'on_call', 'on_call_since']));
    });

    test('the rail gets the people apart from their presence, the two together give the full list, and an unchanged list comes back as 304', function () {
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);
        \Illuminate\Support\Facades\Cache::put('staff-last-active:'.$other->id, 1_700_000_000, 60);

        $full     = actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index'))->assertOk()->json('data');
        $response = actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index', ['people' => 1]))->assertOk();
        $presence = collect(actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index', ['presence' => 1]))->assertOk()->json('data'))->keyBy('id');
        $merged   = collect($response->json('data'))->map(fn (array $row) => array_merge($row, $presence[$row['id']]))->all();

        expect($response->json())->toHaveKey('data')->not->toHaveKey('me')
            ->and(collect($merged)->map(fn (array $row) => \Illuminate\Support\Arr::sortRecursive($row))->all())->toBe(collect($full)->map(fn (array $row) => \Illuminate\Support\Arr::sortRecursive($row))->all())
            ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-cache')
            ->and($response->getEtag())->not->toBeNull();

        actingAs($this->user)->getJson(route('grp.chat.staff.coworkers.index', ['people' => 1]), ['If-None-Match' => 'W/'.$response->getEtag()])->assertStatus(304)->assertContent('');
    });

    test('json-only grp routes exist and skip building the layout', function () {
        $routeNames = (new ReflectionClassConstant(\App\Http\Middleware\HandleInertiaGrpRequests::class, 'JSON_ONLY_ROUTES'))->getValue();

        foreach ($routeNames as $routeName) {
            expect(\Illuminate\Support\Facades\Route::has($routeName))->toBeTrue("$routeName is not a registered route");

            $request = \Illuminate\Http\Request::create('/');
            $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->getByName($routeName));

            expect(app(\App\Http\Middleware\HandleInertiaGrpRequests::class)->share($request))->toBe([]);
        }
    });

    test('a json call to any grp route skips the layout, an inertia visit still gets it', function () {
        $sendRoute = \Illuminate\Support\Facades\Route::getRoutes()->getByName('grp.org.chat.agents.messages.send');
        $share     = function (array $headers) use ($sendRoute): array {
            $request = \Illuminate\Http\Request::create('/', 'POST', server: $headers);
            $request->setRouteResolver(fn () => $sendRoute);
            $request->setLaravelSession(app('session.store'));

            return app(\App\Http\Middleware\HandleInertiaGrpRequests::class)->share($request);
        };

        expect($share(['HTTP_ACCEPT' => 'application/json, text/plain, */*']))->toBe([])
            ->and($share(['HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_INERTIA' => 'true']))->toHaveKeys(['auth', 'flash', 'ziggy']);
    });
});

describe('staff messaging archive', function () {
    test('closing a conversation hides it until a new message arrives', function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$other->id]]);
        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $other, ['body' => 'hi']);

        \App\Actions\Chat\Staff\ArchiveStaffConversation::run($conversation, $this->user);
        expect(\App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->user)->firstWhere('id', $conversation->id))->toBeNull();

        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $other, ['body' => 'are you there?']);
        expect(\App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->user)->firstWhere('id', $conversation->id))->not->toBeNull();
    });

    test('the key a browser encrypts its saved chats with is personal, stable and never cached', function () {
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);

        $response = actingAs($this->user)->getJson(route('grp.chat.staff.cache_key'))->assertOk();
        $key      = $response->json('key');

        expect(strlen(base64_decode($key)))->toBe(32)
            ->and($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and(actingAs($this->user)->getJson(route('grp.chat.staff.cache_key'))->json('key'))->toBe($key)
            ->and(actingAs($other)->getJson(route('grp.chat.staff.cache_key'))->json('key'))->not->toBe($key);
    });

    test('marking a conversation unread moves only my read position back to before the chosen message, HELP-5241', function () {
        Event::fake([\App\Events\StaffMessageSent::class, \App\Events\StaffConversationRead::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $other = User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$other->id]]);
        $first  = \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $other, ['body' => 'first']);
        $second = \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $other, ['body' => 'second']);
        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $other, ['body' => 'third']);
        \App\Actions\Chat\Staff\MarkStaffConversationRead::run($conversation, $this->user);
        $unreadCount = fn () => \App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->user)->firstWhere('id', $conversation->id)->unread_count;
        expect($unreadCount())->toBe(0);
        Event::fake([\App\Events\StaffConversationRead::class]);

        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.unread', $conversation), ['message_id' => $second->id])
            ->assertOk()->assertJson(['unread_count' => 2, 'has_mention' => false]);
        expect($unreadCount())->toBe(2);

        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.unread', $conversation))->assertOk()->assertJson(['unread_count' => 1]);
        expect($unreadCount())->toBe(1);

        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'my reply']);
        expect($unreadCount())->toBe(0);
        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.unread', $conversation))->assertOk()->assertJson(['unread_count' => 1]);

        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.unread', $conversation), ['message_id' => $first->id])->assertOk()->assertJson(['unread_count' => 3]);
        $otherConversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($other, ['user_ids' => [User::factory()->create(['group_id' => $this->user->group_id])->id]]);
        $elsewhere         = \App\Actions\Chat\Staff\SendStaffMessage::run($otherConversation, $other, ['body' => 'elsewhere']);
        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.unread', $conversation), ['message_id' => $elsewhere->id])->assertNotFound();
        actingAs($this->user)->postJson(route('grp.chat.staff.conversations.unread', $otherConversation))->assertForbidden();

        Event::assertNotDispatched(\App\Events\StaffConversationRead::class);
    });

    test('reading a conversation tells the other participants when, for their read ticks, and the reader\'s own other apps', function () {
        Event::fake([\App\Events\StaffMessageSent::class, \App\Events\StaffConversationRead::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$other->id]]);
        \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'can you check the pallet?']);

        actingAs($other)->postJson(route('grp.chat.staff.conversations.read', $conversation))->assertOk();

        Event::assertDispatched(\App\Events\StaffConversationRead::class, function (\App\Events\StaffConversationRead $event) use ($conversation, $other) {
            $channels = collect($event->broadcastOn())->map(fn ($channel) => $channel->name)->all();

            return $event->conversation->is($conversation)
                && $event->broadcastWith()['user_id'] === $other->id
                && in_array('private-grp.personal.'.$this->user->id, $channels, true)
                && in_array('private-grp.personal.'.$other->id, $channels, true)
                && count($channels) === 2;
        });

        $participants = collect((new \App\Http\Resources\Chat\StaffConversationResource($conversation->fresh()->load('participants')))->resolve()['participants']);

        expect($participants->firstWhere('id', $other->id)['last_read_at'])->not->toBeNull();
    });

    test('a task chat cannot be archived while the task is open and lives on the task page', function () {
        $task         = \App\Actions\Tasks\StoreStaffTask::run($this->user, ['subject' => 'Restock the blue mugs', 'department' => 'warehouse']);
        $conversation = $task->conversation;

        $conversationTask = (new \App\Http\Resources\Chat\StaffConversationResource($conversation))->resolve()['task'];
        expect($conversationTask['is_open'])->toBeTrue()
            ->and($conversationTask['status'])->toBe('todo')
            ->and($conversationTask['status_label'])->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::labels()['todo'])
            ->and($conversationTask['status_icon']['icon'])->not->toBeEmpty();

        actingAs($this->user)
            ->get(route('grp.chat.staff.show', $conversation))
            ->assertRedirect(route('grp.tasks.show', $task->reference));

        expect(route('grp.chat.staff.ops.index', [], false))->toBe('/vx/ops');
        actingAs($this->user)
            ->get(route('grp.chat.staff.ops.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('selected_ulid', $conversation->ulid));

        actingAs($this->user)
            ->postJson(route('grp.chat.staff.conversations.archive', $conversation))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('conversation');

        $task->update(['status' => \App\Enums\Tasks\StaffTaskStatusEnum::DONE, 'closed_at' => now()]);
        expect((new \App\Http\Resources\Chat\StaffConversationResource($conversation->fresh()))->resolve()['task']['status'])->toBe('done');

        actingAs($this->user)
            ->postJson(route('grp.chat.staff.conversations.archive', $conversation))
            ->assertOk();

        expect(\App\Actions\Chat\Staff\Json\GetStaffConversations::run($this->user)->firstWhere('id', $conversation->id))->toBeNull();
    });

    test('a participant watches and unwatches a task chat, an outsider cannot', function () {
        $task         = \App\Actions\Tasks\StoreStaffTask::run($this->user, ['subject' => 'Check the courier labels', 'description' => 'Labels on the blue shelf are smudged', 'department' => 'warehouse']);
        $conversation = $task->conversation;

        $conversationTask = (new \App\Http\Resources\Chat\StaffConversationResource($conversation->fresh()))->resolve()['task'];
        expect($conversationTask['description'])->toBe('Labels on the blue shelf are smudged')
            ->and($conversationTask)->toHaveKeys(['model_label', 'model_url']);

        $isWatching = fn () => (bool) $conversation->participants()->where('users.id', $this->user->id)->first()?->pivot->is_watching;

        expect($isWatching())->toBeFalse();

        actingAs($this->user)
            ->postJson(route('grp.chat.staff.conversations.watch', $conversation), ['is_watching' => true])
            ->assertOk()
            ->assertJson(['is_watching' => true]);

        expect($isWatching())->toBeTrue();

        $listed = actingAs($this->user)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data');
        expect(collect($listed)->firstWhere('ulid', $conversation->ulid)['is_watching'] ?? null)->toBeTrue();

        actingAs($this->user)
            ->postJson(route('grp.chat.staff.conversations.watch', $conversation), ['is_watching' => false])
            ->assertOk()
            ->assertJson(['is_watching' => false]);

        expect($isWatching())->toBeFalse();

        $outsider = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->organisation->group, array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();

        actingAs($outsider)
            ->postJson(route('grp.chat.staff.conversations.watch', $conversation), ['is_watching' => true])
            ->assertForbidden();

        $task->update(['status' => \App\Enums\Tasks\StaffTaskStatusEnum::DONE, 'closed_at' => now()]);
    });
});

describe('staff messaging gifs', function () {
    test('search returns mapped klipy results', function () {
        \Illuminate\Support\Facades\Http::fake([
            'api.klipy.com/*' => \Illuminate\Support\Facades\Http::response([
                'result' => true,
                'data'   => [
                    'data'     => [
                        [
                            'id'    => '1',
                            'file'  => [
                                'sm' => ['gif' => ['url' => 'https://static.klipy.com/a/sm.gif', 'width' => 100, 'height' => 80]],
                                'md' => ['gif' => ['url' => 'https://static.klipy.com/a/md.gif', 'width' => 200, 'height' => 160]],
                            ],
                        ],
                    ],
                    'has_next'     => true,
                    'current_page' => 1,
                ],
            ]),
        ]);
        config(['services.klipy.key' => 'k']);

        actingAs($this->user)
            ->getJson(route('grp.chat.staff.gifs.search', ['q' => 'cat', 'page' => 1]))
            ->assertOk()
            ->assertJsonPath('data.0.url', 'https://static.klipy.com/a/md.gif')
            ->assertJsonPath('next', 2);
    });
});

describe('staff messaging nickname', function () {
    test('user sets a nickname and it appears in profile update and messages', function () {
        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['nickname' => 'Raulito'])
            ->assertOk();

        expect($this->user->fresh()->nickname)->toBe('Raulito');

        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        $other        = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);
        $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$other->id]]);
        $message      = \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $this->user, ['body' => 'hi']);

        $resource = (new \App\Http\Resources\Chat\StaffMessageResource($message->load(['user', 'translations', 'reactions', 'conversation'])))->resolve();
        expect($resource['user_name'])->toBe('Raulito');
    });

    test('nickname must be unique', function () {
        $other = User::where('group_id', $this->user->group_id)->where('id', '!=', $this->user->id)->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id]);

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['nickname' => 'SharedNick'])
            ->assertOk();

        actingAs($other)
            ->patchJson(route('grp.models.profile.update'), ['nickname' => 'SharedNick'])
            ->assertStatus(422);
    });
});

describe('staff profile card', function () {
    test('shows a colleague with their organisation and marks yourself', function () {
        $colleague = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'nickname' => 'CardNick'.uniqid()]);

        $card = actingAs($this->user)
            ->getJson(route('grp.chat.staff.people.show', $colleague->id))
            ->assertOk()
            ->json('data');

        expect($card['name'])->toBe($colleague->nickname)
            ->and($card['is_me'])->toBeFalse()
            ->and($card['organisations'])->toBe([]);

        $colleague->update(['employed_in_organisation_id' => $this->organisation->id]);

        actingAs($this->user)
            ->getJson(route('grp.chat.staff.people.show', $colleague->id))
            ->assertOk()
            ->assertJsonPath('data.organisations.0.slug', $this->organisation->slug);

        actingAs($this->user)
            ->getJson(route('grp.chat.staff.people.show', $this->user->id))
            ->assertOk()
            ->assertJsonPath('data.is_me', true);
    });

    test('shows the office a colleague works from, and nothing for someone without one', function () {
        $colleague = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);

        actingAs($this->user)
            ->getJson(route('grp.chat.staff.people.show', $colleague->id))
            ->assertOk()
            ->assertJsonPath('data.workplace', null);

        $employee = \App\Models\HumanResources\Employee::factory()->create(['group_id' => $this->organisation->group_id, 'organisation_id' => $this->organisation->id]);
        \Illuminate\Support\Facades\DB::table('user_has_models')->insert([
            'group_id'        => $this->organisation->group_id,
            'organisation_id' => $this->organisation->id,
            'user_id'         => $colleague->id,
            'model_type'      => 'Employee',
            'model_id'        => $employee->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
        $workplace = \App\Actions\HumanResources\Workplace\StoreWorkplace::make()->action($this->organisation, [
            'name' => 'Beach Office '.uniqid(),
            'type' => \App\Enums\HumanResources\Workplace\WorkplaceTypeEnum::HQ,
        ]);
        $address = \App\Models\Helpers\Address::factory()->create(['group_id' => $this->organisation->group_id, 'locality' => 'Ketewel Sukawati', 'administrative_area' => 'Bali', 'country_id' => \App\Models\Helpers\Country::where('code', 'ID')->value('id'), 'country_code' => 'ID']);
        $workplace->update(['address_id' => $address->id]);
        $workplace->employees()->attach($employee->id);

        actingAs($this->user)
            ->getJson(route('grp.chat.staff.people.show', $colleague->id))
            ->assertOk()
            ->assertJsonPath('data.workplace', ['name' => $workplace->name, 'locality' => 'Ketewel Sukawati', 'area' => 'Bali', 'country_code' => 'ID']);
    });

    test('hides people who are inactive', function () {
        $inactive = User::factory()->create(['group_id' => $this->user->group_id, 'status' => false]);

        actingAs($this->user)
            ->getJson(route('grp.chat.staff.people.show', $inactive->id))
            ->assertNotFound();
    });
});

describe('staff messaging chat theme', function () {
    test('user can set chat theme', function () {
        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['chat_theme' => 'nord'])
            ->assertOk();

        expect(Arr::get($this->user->fresh()->settings, 'chat_theme'))->toBe('nord');
    });

    test('user can set the midnight chat theme', function () {
        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['chat_theme' => 'midnight'])
            ->assertOk();

        expect(Arr::get($this->user->fresh()->settings, 'chat_theme'))->toBe('midnight');
    });

    test('users without a chat theme get classic and can pick it', function () {
        $this->user->update(['settings' => Arr::except($this->user->settings ?? [], 'chat_theme')]);

        expect(Arr::get(App\Actions\UI\Grp\Layout\GetLayout::run($this->user->fresh()), 'chat_theme'))->toBe('classic');

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['chat_theme' => 'classic'])
            ->assertOk();

        expect(Arr::get($this->user->fresh()->settings, 'chat_theme'))->toBe('classic');
    });

    test('right bar has a theme of its own and an unknown one is rejected', function () {
        $this->user->update(['settings' => [...Arr::except($this->user->settings ?? [], 'right_bar_theme'), 'chat_theme' => 'nord']]);

        expect(Arr::get(App\Actions\UI\Grp\Layout\GetLayout::run($this->user->fresh()), 'right_bar_theme'))->toBeNull();

        actingAs($this->user->fresh())
            ->patchJson(route('grp.models.profile.update'), ['right_bar_theme' => 'mint'])
            ->assertOk();

        $layout = App\Actions\UI\Grp\Layout\GetLayout::run($this->user->fresh());
        expect($layout['right_bar_theme'])->toBe('mint')
            ->and($layout['chat_theme'])->toBe('nord');

        actingAs($this->user->fresh())
            ->patchJson(route('grp.models.profile.update'), ['right_bar_theme' => 'not-a-theme'])
            ->assertStatus(422);
    });

    test('changing chat theme busts the cached layout props', function () {
        config()->set('ui.cache.layout', true);

        $props = new App\Actions\UI\Grp\GetFirstLoadProps()->handle($this->user);
        expect(Arr::get($props, 'layout.chat_theme'))->not->toBe('gruvbox');

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['chat_theme' => 'gruvbox'])
            ->assertOk();

        $props = new App\Actions\UI\Grp\GetFirstLoadProps()->handle($this->user->fresh());
        expect(Arr::get($props, 'layout.chat_theme'))->toBe('gruvbox');
    });

    test('invalid chat theme is rejected', function () {
        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['chat_theme' => 'not-a-theme'])
            ->assertStatus(422);
    });

    test('user can set appearance to dark and light keeping other settings', function () {
        $this->user->update(['settings' => [...$this->user->settings ?? [], 'chat_theme' => 'nord']]);

        foreach (['dark', 'light'] as $appearance) {
            actingAs($this->user->fresh())
                ->patchJson(route('grp.models.profile.update'), ['appearance' => $appearance])
                ->assertOk();

            expect(Arr::get($this->user->fresh()->settings, 'appearance'))->toBe($appearance)
                ->and(Arr::get($this->user->fresh()->settings, 'chat_theme'))->toBe('nord');
        }
    });

    test('invalid appearance is rejected and not stored', function () {
        $this->user->update(['settings' => Arr::except($this->user->settings ?? [], 'appearance')]);

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['appearance' => 'sepia'])
            ->assertStatus(422);

        expect(Arr::has($this->user->fresh()->settings, 'appearance'))->toBeFalse();
    });

    test('back office page prints the appearance choice only for signed-in staff', function () {
        $this->withoutVite();
        $this->user->update(['settings' => Arr::except($this->user->settings ?? [], 'appearance')]);

        $this->get(route('grp.login.show'))->assertOk()->assertDontSee('data-appearance', false);

        actingAs($this->user->fresh())->get(route('grp.chat.staff.settings.index'))->assertOk()->assertSee('data-appearance="system"', false);

        $this->user->update(['settings' => [...$this->user->settings, 'appearance' => 'dark']]);

        actingAs($this->user->fresh())->get(route('grp.chat.staff.settings.index'))->assertOk()->assertSee('data-appearance="dark"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.settings.appearance', 'dark'));

        foreach (['Web/PreviewWorkshop', 'Chat/StaffMeeting', 'SupplyChain/SupplierShare', 'SysAdmin/ResetUserPassword'] as $pageWithItsOwnLook) {
            $printed = Inertia::render($pageWithItsOwnLook)->rootView('app-grp')->toResponse(request())->getContent();

            expect($printed)->toContain(str_replace('/', '\\/', $pageWithItsOwnLook))->not->toContain('data-appearance');
        }
    });

    test('only a page known to be dark is sent the dark stylesheets', function () {
        $correctedInThePage = 'document.write(';
        $settingsPage = fn (string $appearance, ?string $device = null) => actingAs(tap($this->user->fresh())->update(['settings' => [...$this->user->fresh()->settings, 'appearance' => $appearance]]))
            ->withHeaders($device ? ['Cookie' => 'other=1; '.NightStylesheets::DEVICE_COOKIE.'='.$device] : [])
            ->get(route('grp.chat.staff.settings.index'))->assertOk();

        $settingsPage('system')->assertSee($correctedInThePage, false)->assertSee(NightStylesheets::DEVICE_COOKIE, false);
        $settingsPage('system', 'light')->assertSee($correctedInThePage, false);
        $settingsPage('system', 'dark')->assertDontSee($correctedInThePage, false);
        $settingsPage('dark')->assertDontSee($correctedInThePage, false);
        $settingsPage('light', 'dark')->assertDontSee($correctedInThePage, false);

        expect(NightStylesheets::wanted('dark', null))->toBeTrue()
            ->and(NightStylesheets::wanted('system', 'a=b; '.NightStylesheets::DEVICE_COOKIE.'=dark'))->toBeTrue()
            ->and(NightStylesheets::wanted('system', NightStylesheets::DEVICE_COOKIE.'=light'))->toBeFalse()
            ->and(NightStylesheets::wanted('system', null))->toBeFalse()
            ->and(NightStylesheets::wanted('light', NightStylesheets::DEVICE_COOKIE.'=dark'))->toBeFalse()
            ->and(NightStylesheets::wanted(null, NightStylesheets::DEVICE_COOKIE.'=dark'))->toBeFalse()
            ->and(NightStylesheets::tags('<link rel="preload" as="style" href="/grp/assets/app-1.css" /><link rel="stylesheet" href="/grp/assets/app-1.css" /><link rel="modulepreload" href="/grp/assets/app-1.js" />'))
            ->toBe('<link rel="preload" as="style" href="/grp/assets/app-1.night.css" /><link rel="stylesheet" href="/grp/assets/app-1.night.css" /><link rel="modulepreload" href="/grp/assets/app-1.js" />')
            ->and(NightStylesheets::tags('<link rel="stylesheet" href="/grp/assets/app-1.night.css" />'))->toBe('<link rel="stylesheet" href="/grp/assets/app-1.night.css" />');
    });

    test('each person chooses their own alert sounds, which reach the layout', function () {
        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['alert_sounds' => ['chat' => 'submarine', 'whatsapp' => 'fart', 'email' => 'voice', 'colleague' => 'tap', 'waiting' => 'silent', 'ticket' => 'genie', 'ticket_new' => 'bells', 'ticket_answered' => 'knock', 'ticket_qa' => 'voice', 'pager' => 'bells']])
            ->assertOk();

        $expected = ['chat' => 'submarine', 'whatsapp' => 'fart', 'email' => 'voice', 'colleague' => 'tap', 'waiting' => 'silent', 'ticket' => 'genie', 'ticket_new' => 'bells', 'ticket_answered' => 'knock', 'ticket_qa' => 'voice'];

        expect(Arr::get($this->user->fresh()->settings, 'alert_sounds'))->toEqual($expected)
            ->and(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($this->user->fresh())['settings']['alert_sounds'])->toEqual($expected);

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['alert_sounds' => ['chat' => 'air-horn']])
            ->assertStatus(422);

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['alert_preview_seconds' => 10])
            ->assertOk();

        expect(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($this->user->fresh())['settings']['alert_preview_seconds'])->toBe(10);

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['alert_preview_seconds' => 99])
            ->assertStatus(422);
    });

    test('each alerting event is switched on or off by way, and an unknown event or way is not kept', function () {
        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['alert_events' => [
                'customer_message' => ['popup' => false, 'desktop' => true, 'sound' => '0'],
                'waiting'          => ['desktop' => false, 'popup' => false],
                'pager'            => ['sound' => false],
            ]])
            ->assertOk();

        $expected = [
            'customer_message' => ['popup' => false, 'desktop' => true, 'sound' => false],
            'waiting'          => ['desktop' => false],
        ];

        expect(Arr::get($this->user->fresh()->settings, 'alert_events'))->toEqual($expected)
            ->and(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($this->user->fresh())['settings']['alert_events'])->toEqual($expected);

        actingAs($this->user)
            ->patchJson(route('grp.models.profile.update'), ['alert_events' => ['colleague' => ['sound' => 'loud']]])
            ->assertStatus(422);
    });
});

describe('staff chat audience seeding', function () {
    test('seed fills an empty shop list from role holders and leaves a curated one alone', function () {
        $roleHolder = User::factory()->create(['group_id' => $this->user->group_id]);
        setPermissionsTeamId($this->user->group_id);
        $roleHolder->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::CUSTOMER_SERVICE_CLERK->value, $this->shop));

        $settings = $this->shop->settings ?? [];
        \Illuminate\Support\Arr::set($settings, 'staff_chat.crm_user_ids', []);
        $this->shop->update(['settings' => $settings]);

        \App\Actions\Chat\Staff\SeedStaffChatAudiences::run();

        expect(\Illuminate\Support\Arr::get($this->shop->fresh()->settings, 'staff_chat.crm_user_ids'))->toContain($roleHolder->id);

        $curated  = User::factory()->create(['group_id' => $this->user->group_id]);
        $settings = $this->shop->fresh()->settings ?? [];
        \Illuminate\Support\Arr::set($settings, 'staff_chat.crm_user_ids', [$curated->id]);
        $this->shop->update(['settings' => $settings]);

        \App\Actions\Chat\Staff\SeedStaffChatAudiences::run();

        expect(\Illuminate\Support\Arr::get($this->shop->fresh()->settings, 'staff_chat.crm_user_ids'))->toBe([$curated->id]);
    });
});

test('a staff chat on an order opens only for staff who can see that order, INI-076', function () {
    list(, $product) = createProduct($this->shop);
    $order           = createOrder($this->customer, $product);
    $payload         = ['context_type' => 'Order', 'context_id' => $order->id, 'audience' => 'crm'];

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.{$this->organisation->id}.view"]);
    $this->postJson(route('grp.chat.staff.context.open'), $payload)->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["orders.{$this->shop->id}.view"]);
    $this->postJson(route('grp.chat.staff.context.open'), $payload)->assertSuccessful();
});

test('a return opens a V·Ops chat with its warehouse, only for staff who can see the return, HELP-5238', function () {
    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($this->customer, ['reference' => 'RT-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(8)), 'date' => now()->toDateString(), 'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()), 'billing_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition())]);
    $note  = \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote::make()->action($order, [
        'reference'        => 'DN'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(8)),
        'email'            => 'buyer@example-shop.test',
        'phone'            => '+44000000000',
        'date'             => now()->toDateTimeString(),
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $return = \App\Actions\GoodsIn\ReturnDeliveryNote\StoreReturnDeliveryNote::make()->action($note, ['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::cases()[0]]);

    $warehouseClerk = User::factory()->create(['group_id' => $this->user->group_id, 'status' => true]);
    $settings       = $this->organisation->settings ?? [];
    \Illuminate\Support\Arr::set($settings, 'staff_chat.warehouse_user_ids', [$warehouseClerk->id]);
    $this->organisation->update(['settings' => $settings]);
    $this->shop->update(['settings' => \Illuminate\Support\Arr::except($this->shop->settings ?? [], 'staff_chat')]);

    $first  = \App\Actions\Chat\Staff\OpenStaffContextConversation::run($this->user, $return, 'warehouse');
    $second = \App\Actions\Chat\Staff\OpenStaffContextConversation::run($this->user, $return, 'warehouse');

    expect($first->id)->toBe($second->id)
        ->and($first->context_type)->toBe('ReturnDeliveryNote')
        ->and($first->participants()->pluck('users.id')->all())->toContain($warehouseClerk->id)
        ->and(\App\Actions\Chat\Staff\GetStaffAudience::existingChats($return))->toBe([['audience' => 'warehouse', 'ulid' => $first->ulid]]);

    $resource = (new \App\Http\Resources\Chat\StaffConversationResource($first->load('participants')))->resolve();
    expect($resource['context_url'])->toContain($return->slug)
        ->and($resource['name'])->toBe($return->reference);

    $payload = ['context_type' => 'ReturnDeliveryNote', 'context_id' => $return->id, 'audience' => 'crm'];
    $user    = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.{$this->organisation->id}.view"]);
    $this->postJson(route('grp.chat.staff.context.open'), $payload)->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["returns.{$this->warehouse->id}"]);
    $this->postJson(route('grp.chat.staff.context.open'), $payload)->assertSuccessful();
});

test('a staff member cannot start a conversation with only themselves', function () {
    actingAs($this->user);
    $before = \App\Models\Chat\StaffConversation::count();

    $this->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$this->user->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user_ids');

    expect(\App\Models\Chat\StaffConversation::count())->toBe($before);
});

test('rail clicks are counted per day, user, view and button', function () {
    $row = fn (string $view, string $button) => \Illuminate\Support\Facades\DB::table('rail_usage')
        ->whereRaw('date = CURRENT_DATE')->where(['user_id' => $this->user->id, 'view' => $view, 'button' => $button])->value('clicks');
    $before = (int) $row('micro', 'online');

    actingAs($this->user)
        ->postJson(route('grp.models.profile.rail-click'), ['button' => 'online', 'view' => 'micro'])
        ->assertNoContent();
    actingAs($this->user)
        ->postJson(route('grp.models.profile.rail-click'), ['view' => 'compact'])
        ->assertNoContent();

    expect((int) $row('micro', 'online'))->toBe($before + 1)
        ->and($row('compact', ''))->toBe(0);

    actingAs($this->user)
        ->postJson(route('grp.models.profile.rail-click'), ['button' => 'bad key!', 'view' => 'micro'])
        ->assertUnprocessable();
    actingAs($this->user)
        ->postJson(route('grp.models.profile.rail-click'), ['button' => 'online', 'view' => 'huge'])
        ->assertUnprocessable();
});

test('messages of public Slack channels are kept as they arrive, edits and deletions included, and private ones never', function () {
    Config::set('services.slack.signing_secret', 'shh');
    $slackUserIdBefore = $this->user->slack_user_id;
    $this->user->update(['slack_user_id' => 'UPUBLIC1']);

    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };

    $message = ['type' => 'message', 'channel' => 'CPUBLIC1', 'channel_type' => 'channel', 'user' => 'UPUBLIC1', 'text' => 'Pallet 12 is ready', 'ts' => '1789138198.657369'];
    $post($message)->assertOk();
    $post($message)->assertOk();

    $channel = SlackChannel::where('slack_id', 'CPUBLIC1')->firstOrFail();
    $stored  = $channel->messages()->get();
    expect($stored)->toHaveCount(1)
        ->and($stored[0]->text)->toBe('Pallet 12 is ready')
        ->and($stored[0]->user_id)->toBe($this->user->id)
        ->and($stored[0]->sent_at->timestamp)->toBe(1789138198)
        ->and($stored[0]->data['ts'])->toBe('1789138198.657369');

    $post(['type' => 'message', 'subtype' => 'message_changed', 'channel' => 'CPUBLIC1', 'channel_type' => 'channel', 'ts' => '1789138300.000100', 'message' => ['type' => 'message', 'user' => 'UPUBLIC1', 'text' => 'Pallet 13 is ready', 'ts' => '1789138198.657369', 'edited' => ['user' => 'UPUBLIC1', 'ts' => '1789138299.000000']]])->assertOk();
    $post(['type' => 'message', 'channel' => 'CPUBLIC1', 'channel_type' => 'channel', 'user' => 'UUNKNOWN', 'text' => 'On it', 'ts' => '1789138400.000200', 'thread_ts' => '1789138198.657369'])->assertOk();

    $edited = $channel->messages()->where('ts', '1789138198.657369')->firstOrFail();
    $reply  = $channel->messages()->where('ts', '1789138400.000200')->firstOrFail();
    expect($channel->messages()->count())->toBe(2)
        ->and($edited->text)->toBe('Pallet 13 is ready')
        ->and($edited->edited_at->timestamp)->toBe(1789138299)
        ->and($reply->thread_ts)->toBe('1789138198.657369')
        ->and($reply->user_id)->toBeNull()
        ->and($reply->slack_user_id)->toBe('UUNKNOWN');

    $post(['type' => 'message', 'subtype' => 'message_deleted', 'channel' => 'CPUBLIC1', 'channel_type' => 'channel', 'ts' => '1789138500.000300', 'deleted_ts' => '1789138400.000200'])->assertOk();
    expect($channel->messages()->count())->toBe(1)
        ->and(SlackMessage::withTrashed()->where('slack_channel_id', $channel->id)->count())->toBe(2);

    $post(['type' => 'message', 'channel' => 'GPRIVATE1', 'channel_type' => 'group', 'user' => 'UPUBLIC1', 'text' => 'private channel', 'ts' => '1789138600.000400'])->assertOk();
    $post(['type' => 'message', 'channel' => 'DDIRECT1', 'channel_type' => 'im', 'user' => 'UPUBLIC1', 'text' => 'direct message', 'ts' => '1789138700.000500'])->assertOk();
    $post(['type' => 'message', 'channel' => 'GGROUPDM1', 'channel_type' => 'mpim', 'user' => 'UPUBLIC1', 'text' => 'group direct message', 'ts' => '1789138800.000600'])->assertOk();
    $post(['type' => 'message', 'subtype' => 'message_changed', 'channel' => 'CUNKNOWN1', 'message' => ['user' => 'UPUBLIC1', 'text' => 'kind of channel not said', 'ts' => '1789138900.000700']])->assertOk();
    expect(SlackChannel::whereIn('slack_id', ['GPRIVATE1', 'DDIRECT1', 'GGROUPDM1', 'CUNKNOWN1'])->count())->toBe(0)
        ->and(SlackMessage::withTrashed()->whereIn('text', ['private channel', 'direct message', 'group direct message', 'kind of channel not said'])->count())->toBe(0);

    $post(['type' => 'message', 'subtype' => 'message_changed', 'channel' => 'CPUBLIC1', 'message' => ['user' => 'UPUBLIC1', 'text' => 'Pallet 14 is ready', 'ts' => '1789138198.657369', 'edited' => ['user' => 'UPUBLIC1', 'ts' => '1789138500.000000']]])->assertOk();
    $post(['type' => 'message', 'subtype' => 'message_changed', 'channel' => 'CPUBLIC1', 'message' => ['user' => 'UPUBLIC1', 'text' => 'an older wording that arrives late', 'ts' => '1789138198.657369']])->assertOk();
    expect($edited->refresh()->text)->toBe('Pallet 14 is ready');

    $this->user->update(['slack_user_id' => $slackUserIdBefore]);
});

test('the Slack sync lists public channels only, joins them only when asked and brings their history with thread replies', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Sleep::fake();
    $group      = $this->organisation->group;
    $joinAllowed = true;
    $newestPage = Http::sequence()
        ->push(['ok' => false, 'error' => 'ratelimited'], 429, ['Retry-After' => '7'])
        ->push(['ok' => true, 'messages' => [['user' => 'U9', 'text' => 'thread start', 'ts' => '1789120000.000100', 'reply_count' => 1]], 'response_metadata' => ['next_cursor' => 'page2']])
        ->whenEmpty(Http::response(['ok' => true, 'messages' => []]));

    Http::fake([
        'slack.com/api/conversations.list*'    => Http::response(['ok' => true, 'channels' => [
            ['id' => 'CSYNCIN1', 'name' => 'warehouse', 'is_member' => true, 'is_archived' => false],
            ['id' => 'CSYNCOUT1', 'name' => 'random', 'is_member' => false, 'is_archived' => false],
        ]]),
        'slack.com/api/conversations.join'     => function () use (&$joinAllowed) {
            return Http::response($joinAllowed ? ['ok' => true] : ['ok' => false, 'error' => 'missing_scope']);
        },
        'slack.com/api/conversations.history*' => function (HttpRequest $request) use ($newestPage) {
            return match (true) {
                $request['channel'] !== 'CSYNCIN1' => Http::response(['ok' => true, 'messages' => [['user' => 'U9', 'text' => 'hello from random', 'ts' => '1789130000.000100']]]),
                isset($request['cursor'])          => Http::response(['ok' => true, 'messages' => [['user' => 'U9', 'text' => 'first ever', 'ts' => '1789100000.000100']]]),
                default                            => $newestPage($request),
            };
        },
        'slack.com/api/conversations.replies*' => Http::response(['ok' => true, 'messages' => [
            ['user' => 'U9', 'text' => 'thread start', 'ts' => '1789120000.000100', 'thread_ts' => '1789120000.000100'],
            ['user' => 'U8', 'text' => 'thread reply', 'ts' => '1789120500.000100', 'thread_ts' => '1789120000.000100'],
        ]]),
    ]);

    $totals = SyncSlackPublicChannels::run($group, history: true);

    $inside  = SlackChannel::where('slack_id', 'CSYNCIN1')->firstOrFail();
    $outside = SlackChannel::where('slack_id', 'CSYNCOUT1')->firstOrFail();
    expect($totals)->toBe(['channels' => 2, 'joined' => 0, 'messages' => 3, 'added' => 3])
        ->and($inside->name)->toBe('warehouse')
        ->and($inside->messages()->orderBy('ts')->pluck('text')->all())->toBe(['first ever', 'thread start', 'thread reply'])
        ->and($inside->history_backfilled_to)->toBe('1789100000.000100')
        ->and($inside->history_synced_at)->not->toBeNull()
        ->and($outside->is_member)->toBeFalse()
        ->and($outside->messages()->count())->toBe(0);
    Sleep::assertSleptTimes(1);
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.join'));
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.list') && $request['types'] === 'public_channel');

    $totals = SyncSlackPublicChannels::run($group, join: true, history: true);

    expect($totals['joined'])->toBe(1)
        ->and($totals['added'])->toBe(1)
        ->and($outside->refresh()->is_member)->toBeTrue()
        ->and($outside->messages()->pluck('text')->all())->toBe(['hello from random'])
        ->and($inside->messages()->count())->toBe(3);

    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.join') && $request['channel'] === 'CSYNCOUT1');
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.history') && $request['channel'] === 'CSYNCIN1' && isset($request['oldest']));

    $joinAllowed = false;
    $outside->update(['is_member' => false]);
    expect(fn () => SyncSlackPublicChannels::run($group, join: true))->toThrow(RuntimeException::class, 'missing_scope');
});

test('the Slack people directory keeps everyone, matches aiku users by email without overwriting and gives past messages an author', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    $s       = Str::lower(Str::random(6));
    $newUser = fn (string $email, ?string $slackUserId = null) => User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'email' => $email, 'slack_user_id' => $slackUserId]);

    $matching = $newUser("match.$s@example.com");
    $holding  = $newUser("held.$s@example.com", "UOTHER$s");
    $sharedA  = $newUser("Shared.$s@example.com");
    $sharedB  = $newUser("shared.$s@example.com");
    $leaver   = $newUser("gone.$s@example.com");
    $botOwner = $newUser("bot.$s@example.com");

    $channel = SlackChannel::create(['group_id' => $this->organisation->group->id, 'slack_id' => "CPEOPLE$s", 'is_member' => true]);
    foreach (["UMATCH$s", "UHELD$s", "USHARED$s"] as $i => $author) {
        SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => "178900000$i.000100", 'slack_user_id' => $author, 'text' => 'hello', 'sent_at' => now()]);
    }

    Http::fake([
        'slack.com/api/users.list*' => function (HttpRequest $request) use ($s) {
            return isset($request['cursor'])
                ? Http::response(['ok' => true, 'members' => [
                    ['id' => "UGONE$s", 'name' => 'gone', 'deleted' => true, 'profile' => ['email' => "gone.$s@example.com", 'display_name' => 'Gone']],
                    ['id' => "UBOT$s", 'name' => 'robot', 'is_bot' => true, 'profile' => ['real_name' => 'Robot', 'email' => "bot.$s@example.com"]],
                ]])
                : Http::response(['ok' => true, 'members' => [
                    ['id' => "UMATCH$s", 'name' => 'match', 'real_name' => 'Match Person', 'profile' => ['email' => "Match.$s@Example.com", 'display_name' => 'Matchy', 'image_192' => 'https://avatars.example/m.png']],
                    ['id' => "UHELD$s", 'name' => 'held', 'profile' => ['email' => "held.$s@example.com"]],
                    ['id' => "USHARED$s", 'name' => 'shared', 'profile' => ['email' => "shared.$s@example.com"]],
                ], 'response_metadata' => ['next_cursor' => 'page2']]);
        },
    ]);

    \App\Actions\Chat\Staff\Slack\SyncSlackUsers::run();
    $totals = \App\Actions\Chat\Staff\Slack\SyncSlackUsers::run();

    $people = \App\Models\Chat\SlackUser::where('slack_id', 'like', "%$s")->get()->keyBy('slack_id');
    expect($totals['people'])->toBe(5)
        ->and($people)->toHaveCount(5)
        ->and($people["UMATCH$s"]->user_id)->toBe($matching->id)
        ->and($people["UMATCH$s"]->display_name)->toBe('Matchy')
        ->and($people["UMATCH$s"]->avatar_url)->toBe('https://avatars.example/m.png')
        ->and($people["UMATCH$s"]->email)->toBe("match.$s@example.com")
        ->and($matching->refresh()->slack_user_id)->toBe("UMATCH$s")
        ->and($people["UHELD$s"]->user_id)->toBe($holding->id)
        ->and($holding->refresh()->slack_user_id)->toBe("UOTHER$s")
        ->and($people["USHARED$s"]->user_id)->toBeNull()
        ->and($sharedA->refresh()->slack_user_id)->toBeNull()
        ->and($sharedB->refresh()->slack_user_id)->toBeNull()
        ->and($people["UGONE$s"]->is_deleted)->toBeTrue()
        ->and($people["UGONE$s"]->user_id)->toBe($leaver->id)
        ->and($leaver->refresh()->slack_user_id)->toBeNull()
        ->and($people["UBOT$s"]->is_bot)->toBeTrue()
        ->and($people["UBOT$s"]->user_id)->toBeNull()
        ->and($botOwner->refresh()->slack_user_id)->toBeNull()
        ->and($channel->messages()->orderBy('ts')->pluck('user_id')->all())->toBe([$matching->id, $holding->id, null])
        ->and($channel->messages()->where('slack_user_id', "USHARED$s")->first()->slackUser->name)->toBe('shared');

    \App\Actions\Chat\Staff\Slack\StoreSlackMessage::make()->store($channel, ['user' => "UHELD$s", 'text' => 'edited later', 'ts' => '1789000001.000100']);
    expect($channel->messages()->where('slack_user_id', "UHELD$s")->value('user_id'))->toBe($holding->id);
});

test('Slack people who join, change or leave are kept up to date from Slack events', function () {
    Config::set('services.slack.signing_secret', 'shh');
    $s      = Str::lower(Str::random(6));
    $joiner = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'email' => "joiner.$s@example.com"]);

    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };

    $joined = ['type' => 'team_join', 'user' => ['id' => "UJOIN$s", 'name' => 'joiner', 'real_name' => 'New Joiner', 'profile' => ['email' => "Joiner.$s@example.com", 'display_name' => 'Newbie']]];
    $post($joined)->assertOk();
    $post($joined)->assertOk();

    $person = \App\Models\Chat\SlackUser::where('slack_id', "UJOIN$s")->sole();
    expect($person->display_name)->toBe('Newbie')
        ->and($person->user_id)->toBe($joiner->id)
        ->and($joiner->refresh()->slack_user_id)->toBe("UJOIN$s");

    $post(['type' => 'user_change', 'user' => ['id' => "UJOIN$s", 'name' => 'joiner', 'real_name' => 'New Joiner', 'profile' => ['email' => "joiner.$s@example.com", 'display_name' => 'Renamed', 'image_192' => 'https://avatars.example/j.png']]])->assertOk();
    expect($person->refresh()->display_name)->toBe('Renamed')
        ->and($person->avatar_url)->toBe('https://avatars.example/j.png');

    $post(['type' => 'user_change', 'user' => ['id' => "UJOIN$s", 'name' => 'joiner', 'deleted' => true, 'profile' => ['display_name' => 'Renamed']]])->assertOk();
    expect(\App\Models\Chat\SlackUser::where('slack_id', "UJOIN$s")->count())->toBe(1)
        ->and($person->refresh()->is_deleted)->toBeTrue()
        ->and($person->email)->toBe("joiner.$s@example.com")
        ->and($person->user_id)->toBe($joiner->id);
});

test('files of new public Slack messages are copied into aiku once per Slack file, a login page is refused and big or external files are not downloaded, INI-417', function () {
    Config::set('services.slack.signing_secret', 'shh');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    \Illuminate\Support\Facades\Storage::fake('media');
    $s = Str::lower(Str::random(6));
    Http::fake([
        "files.slack.com/files-pri/T1-FPDF$s/*"   => Http::response('%PDF-1.4 delivery note', 200, ['Content-Type' => 'application/pdf']),
        "files.slack.com/files-pri/T1-FLOGIN$s/*" => Http::response('<!DOCTYPE html><html>Sign in to Slack</html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
        "files.slack.com/files-pri/T1-FSTUCK$s/*" => Http::response('stuck', 200, ['Content-Type' => 'text/plain']),
    ]);

    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };
    $pdf = ['id' => "FPDF$s", 'name' => 'delivery note.pdf', 'mimetype' => 'application/pdf', 'filetype' => 'pdf', 'size' => 22, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FPDF$s/download/delivery_note.pdf"];
    $big = ['id' => "FBIG$s", 'name' => 'video.mov', 'mimetype' => 'video/quicktime', 'size' => 200 * 1024 * 1024, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FBIG$s/download/video.mov"];
    $drive = ['id' => "FDRIVE$s", 'name' => 'Stock sheet', 'mode' => 'external', 'url_private' => 'https://docs.google.com/spreadsheets/d/abc'];

    $post(['type' => 'message', 'channel' => "CFILES$s", 'channel_type' => 'channel', 'text' => 'see attached', 'ts' => '1789200000.000100', 'files' => [$pdf, $big, $drive]])->assertOk();
    $post(['type' => 'message', 'channel' => "CFILES$s", 'channel_type' => 'channel', 'text' => 'same note again', 'ts' => '1789200100.000200', 'files' => [$pdf]])->assertOk();

    $copied = \App\Models\Chat\SlackFile::where('slack_id', "FPDF$s")->sole();
    expect($copied->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED)
        ->and($copied->copy->file_name)->toEndWith('.pdf')
        ->and(file_get_contents($copied->copy->getPath()))->toBe('%PDF-1.4 delivery note')
        ->and($copied->message->text)->toBe('see attached')
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FBIG$s")->sole()->only(['state', 'reason']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::SKIPPED, 'reason' => 'larger than 50 MB'])
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FDRIVE$s")->sole()->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::EXTERNAL);
    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Authorization', 'Bearer xoxb-test'));

    $message = SlackMessage::where('text', 'see attached')->sole();
    $login   = ['id' => "FLOGIN$s", 'name' => 'photo.jpg', 'mimetype' => 'image/jpeg', 'size' => 10, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FLOGIN$s/download/photo.jpg"];
    expect(fn () => \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($message, $login))->toThrow(RuntimeException::class, 'login page');
    $refused = \App\Models\Chat\SlackFile::where('slack_id', "FLOGIN$s")->sole();
    expect($refused->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::FAILED)
        ->and($refused->media_id)->toBeNull()
        ->and($refused->getMedia('slack_files'))->toHaveCount(0);

    $stuck     = ['id' => "FSTUCK$s", 'name' => 'notes.txt', 'mimetype' => 'text/plain', 'size' => 5, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FSTUCK$s/download/notes.txt"];
    $claimed   = \App\Models\Chat\SlackFile::create(['group_id' => $message->channel->group_id, 'slack_id' => "FSTUCK$s", 'state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPYING, 'data' => $stuck]);
    $sentSoFar = count(Http::recorded());
    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($message, $stuck)->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPYING)
        ->and(count(Http::recorded()))->toBe($sentSoFar);
    \App\Models\Chat\SlackFile::whereKey($claimed->id)->update(['updated_at' => now()->subMinutes(20)]);
    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($message, $stuck)->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED);
});

test('a Slack canvas is copied as the web page Slack gives and downloaded as html, and the sign-in page is still refused for a canvas, INI-823', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    \Illuminate\Support\Facades\Storage::fake('media');
    $s      = Str::lower(Str::random(6));
    $html   = ['Content-Type' => 'text/html; charset=utf-8'];
    $canvas = fn (string $id) => ['id' => $id, 'name' => 'Priority_List', 'mimetype' => 'application/vnd.slack-docs', 'filetype' => 'quip', 'size' => 20, 'mode' => 'quip', 'url_private_download' => "https://files.slack.com/files-pri/T1-$id/download/canvas"];
    Http::fake([
        "files.slack.com/files-pri/T1-FCANVAS$s/*" => Http::response('<h1>Priority List</h1>', 200, $html),
        "files.slack.com/files-pri/T1-FDENIED$s/*" => Http::response('', 302, ['Location' => "https://shop.slack.com/?redir=%2Ffiles-pri%2FT1-FDENIED$s"]),
        'shop.slack.com/*'                          => Http::response('<title>Slack</title>', 200, $html),
    ]);
    $channel = SlackChannel::create(['group_id' => $this->organisation->group_id, 'slack_id' => "CCANVAS$s", 'name' => "canvas-$s", 'is_member' => true]);
    $message = $channel->messages()->create(['ts' => '1500000000.000100', 'text' => 'two canvases', 'sent_at' => now(), 'data' => ['files' => [$canvas("FCANVAS$s"), $canvas("FDENIED$s")]]]);

    $copied = \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($message, "FCANVAS$s");
    $shown  = \App\Actions\Chat\Staff\UI\ShowSlackMessageFile::run($copied);
    expect($copied->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED)
        ->and(file_get_contents($copied->copy->getPath()))->toBe('<h1>Priority List</h1>')
        ->and($shown->headers->get('Content-Disposition'))->toBe('attachment; filename=Priority_List.html')
        ->and($shown->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and(fn () => \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($message, "FDENIED$s"))->toThrow(RuntimeException::class, 'login page')
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FDENIED$s")->sole()->only(['state', 'media_id']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::FAILED, 'media_id' => null]);
});

test('files of Slack messages already stored are copied by a resumable command that skips what is done and records files gone in Slack, INI-418', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    \Illuminate\Support\Facades\Storage::fake('media');
    Sleep::fake();
    $s    = Str::lower(Str::random(6));
    $more = ['id' => "FMORE$s", 'name' => 'more.png', 'mimetype' => 'image/png', 'size' => 4, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FMORE$s/download/more.png"];
    Http::fake([
        "files.slack.com/files-pri/T1-FOLD$s/*"  => Http::response('old photo', 200, ['Content-Type' => 'image/png']),
        "files.slack.com/files-pri/T1-FGONE$s/*" => Http::response('', 404),
        "files.slack.com/files-pri/T1-FMORE$s/*" => Http::response('more', 200, ['Content-Type' => 'image/png']),
        'slack.com/api/files.info*'              => Http::response(['ok' => true, 'file' => $more]),
    ]);

    $channel = SlackChannel::create(['group_id' => $this->organisation->group_id, 'slack_id' => "CHIST$s", 'name' => "history-$s", 'is_member' => true]);
    $private = SlackChannel::create(['group_id' => $this->organisation->group_id, 'slack_id' => "CPRIV$s", 'name' => "went-private-$s", 'is_member' => true, 'is_public' => false]);
    $old     = ['id' => "FOLD$s", 'name' => 'old.png', 'mimetype' => 'image/png', 'size' => 9, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FOLD$s/download/old.png"];
    $gone    = ['id' => "FGONE$s", 'name' => 'lost.pdf', 'mimetype' => 'application/pdf', 'size' => 1000, 'mode' => 'hosted', 'url_private_download' => "https://files.slack.com/files-pri/T1-FGONE$s/download/lost.pdf"];
    $hidden  = ['id' => "FHIDDEN$s", 'mode' => 'hidden_by_limit'];
    $stub    = ['id' => "FMORE$s", 'file_access' => 'check_file_info'];
    foreach ([['1500000000.000100', [$old]], ['1500000100.000200', [$old, $gone, $hidden, $stub]]] as [$ts, $files]) {
        $channel->messages()->create(['ts' => $ts, 'text' => 'from 2017', 'sent_at' => now()->subYears(9), 'data' => ['ts' => $ts, 'files' => $files]]);
    }
    $private->messages()->create(['ts' => '1500000200.000300', 'text' => 'private now', 'sent_at' => now()->subYears(9), 'data' => ['files' => [['id' => "FPRIV$s", 'size' => 5, 'url_private_download' => "https://files.slack.com/files-pri/T1-FPRIV$s/x.png"]]]]);

    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->dryRun($channel))->toBe([
        'ask Slack: check_file_info'    => ['files' => 1, 'bytes' => 0],
        'not_available: hidden_by_limit' => ['files' => 1, 'bytes' => 0],
        'to_copy'                       => ['files' => 2, 'bytes' => 1009],
    ])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->dryRun($private))->toBe([]);

    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::run($channel, limit: 1))->toBe(['queued' => 1, 'recorded' => 0])
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FOLD$s")->sole()->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED)
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FGONE$s")->exists())->toBeFalse();

    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::run($channel))->toBe(['queued' => 2, 'recorded' => 1])
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FGONE$s")->sole()->only(['state', 'reason']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::NOT_AVAILABLE, 'reason' => 'gone in Slack (http 404)'])
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FHIDDEN$s")->sole()->reason)->toBe('Slack shows it as hidden_by_limit')
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FMORE$s")->sole()->only(['state', 'size']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED, 'size' => 4]);

    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::run($channel))->toBe(['queued' => 0, 'recorded' => 0])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->dryRun($channel))->toBe([])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($private->messages()->sole(), ['id' => "FPRIV$s", 'size' => 5, 'url_private_download' => "https://files.slack.com/files-pri/T1-FPRIV$s/x.png"]))->toBeNull()
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FPRIV$s")->exists())->toBeFalse();

    \App\Models\Chat\SlackFile::where('slack_id', "FOLD$s")->update(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::FAILED]);
    expect(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::run($channel))->toBe(['queued' => 0, 'recorded' => 0])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::run($channel, retryFailed: true))->toBe(['queued' => 1, 'recorded' => 0])
        ->and(\App\Models\Chat\SlackFile::where('slack_id', "FOLD$s")->sole()->state)->toBe(\App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED);
    Http::assertSentCount(5);
    Sleep::assertSleptTimes(1);
});

test('reactions to kept Slack messages are stored and removed as Slack sends them, once each, and the ticket reaction still raises tickets, INI-419', function () {
    Config::set('services.slack.signing_secret', 'shh');
    Config::set('services.slack.ticket_reaction', 'ticket');
    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };

    $post(['type' => 'message', 'channel' => 'CREACT1', 'channel_type' => 'channel', 'user' => 'UREACT1', 'text' => 'Truck is here', 'ts' => '1789200000.000100'])->assertOk();
    $message  = SlackMessage::where('ts', '1789200000.000100')->whereHas('channel', fn ($channel) => $channel->where('slack_id', 'CREACT1'))->firstOrFail();
    $reaction = ['type' => 'reaction_added', 'user' => 'UREACT2', 'reaction' => 'white_check_mark', 'item' => ['type' => 'message', 'channel' => 'CREACT1', 'ts' => '1789200000.000100'], 'event_ts' => '1789200060.000200'];

    $post($reaction)->assertOk();
    $post($reaction)->assertOk();
    $post(['reaction' => 'eyes'] + $reaction)->assertOk();
    expect($message->reactions()->orderBy('name')->pluck('name')->all())->toBe(['eyes', 'white_check_mark'])
        ->and($message->reactions()->where('name', 'white_check_mark')->value('slack_user_id'))->toBe('UREACT2')
        ->and($message->reactions()->where('name', 'white_check_mark')->first()->reacted_at->timestamp)->toBe(1789200060);

    $post(['type' => 'reaction_removed'] + $reaction)->assertOk();
    $post(['type' => 'reaction_removed'] + $reaction)->assertOk();
    expect($message->reactions()->pluck('name')->all())->toBe(['eyes']);

    $before = \App\Models\Chat\SlackMessageReaction::count();
    $post(['item' => ['type' => 'message', 'channel' => 'CREACT1', 'ts' => '1789299999.000000']] + $reaction)->assertOk();
    $post(['item' => ['type' => 'message', 'channel' => 'CNOTKEPT1', 'ts' => '1789200000.000100']] + $reaction)->assertOk();
    expect(\App\Models\Chat\SlackMessageReaction::count())->toBe($before);

    Http::fake(['slack.com/*' => Http::response(['ok' => true, 'messages' => []])]);
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    $post(['reaction' => 'ticket'] + $reaction)->assertOk();
    expect($message->reactions()->where('name', 'ticket')->exists())->toBeTrue();
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.history') && $request['channel'] === 'CREACT1' && $request['latest'] === '1789200000.000100');

    $message->channel->update(['is_public' => false]);
    $post(['reaction' => 'tada'] + $reaction)->assertOk();
    expect($message->reactions()->where('name', 'tada')->exists())->toBeFalse();
    $message->channel->update(['is_public' => true]);

    $old = $message->channel->messages()->create([
        'ts'      => '1789100000.000300',
        'sent_at' => now()->subYear(),
        'data'    => ['ts' => '1789100000.000300', 'reactions' => [['name' => 'pray', 'users' => ['UREACT1', 'UREACT2'], 'count' => 2], ['name' => '+1', 'users' => ['UREACT3'], 'count' => 1]]],
    ]);
    $old->reactions()->create(['slack_user_id' => 'UREACT4', 'name' => 'fire', 'reacted_at' => now()]);

    $this->artisan('slack:fill-message-reactions')->assertSuccessful();
    $this->artisan('slack:fill-message-reactions')->assertSuccessful();
    expect($old->reactions()->orderBy('name')->orderBy('slack_user_id')->get(['name', 'slack_user_id'])->map(fn ($row) => "$row->name:$row->slack_user_id")->all())
        ->toBe(['+1:UREACT3', 'fire:UREACT4', 'pray:UREACT1', 'pray:UREACT2'])
        ->and($old->reactions()->where('name', 'pray')->value('reacted_at'))->toBeNull();

    \App\Actions\Chat\Staff\Slack\StoreSlackMessage::make()->store($message->channel, ['ts' => '1789200000.000100', 'text' => 'Truck is here', 'reactions' => [['name' => 'truck', 'users' => ['UREACT5']]]]);
    expect($message->reactions()->where('name', 'truck')->value('slack_user_id'))->toBe('UREACT5')
        ->and($message->reactions()->where('name', 'eyes')->exists())->toBeTrue();
});

test('Slack channel events keep the channel list current, and a channel turned private is never stored again, INI-420', function () {
    Config::set('services.slack.signing_secret', 'shh');
    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'authorizations' => [['user_id' => 'UAIKUBOT', 'is_bot' => true]], 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };
    Http::fake(['slack.com/api/conversations.join' => Http::response(['ok' => true])]);

    $post(['type' => 'channel_created', 'channel' => ['id' => 'CEVENT1', 'name' => 'new-orders', 'created' => 1789300000, 'creator' => 'U1']])->assertOk();
    $channel = SlackChannel::where('slack_id', 'CEVENT1')->firstOrFail();
    expect($channel->name)->toBe('new-orders')
        ->and($channel->is_public)->toBeTrue()
        ->and($channel->is_member)->toBeFalse()
        ->and($channel->is_archived)->toBeFalse();
    Http::assertNothingSent();

    $post(['type' => 'channel_rename', 'channel' => ['id' => 'CEVENT1', 'name' => 'orders-eu', 'created' => 1789300000]])->assertOk();
    expect($channel->refresh()->name)->toBe('orders-eu');

    $post(['type' => 'member_joined_channel', 'user' => 'USOMEONE', 'channel' => 'CEVENT1', 'channel_type' => 'C'])->assertOk();
    expect($channel->refresh()->is_member)->toBeFalse();
    $post(['type' => 'member_joined_channel', 'user' => 'UAIKUBOT', 'channel' => 'CEVENT1', 'channel_type' => 'C'])->assertOk();
    expect($channel->refresh()->is_member)->toBeTrue();
    $post(['type' => 'member_left_channel', 'user' => 'UAIKUBOT', 'channel' => 'CEVENT1', 'channel_type' => 'C'])->assertOk();
    expect($channel->refresh()->is_member)->toBeFalse();
    $post(['type' => 'member_joined_channel', 'user' => 'UAIKUBOT', 'channel' => 'CEVENT1', 'channel_type' => 'C'])->assertOk();
    $post(['type' => 'channel_left', 'channel' => 'CEVENT1', 'actor_id' => 'U1'])->assertOk();
    expect($channel->refresh()->is_member)->toBeFalse();
    $post(['type' => 'member_joined_channel', 'user' => 'UAIKUBOT', 'channel' => 'GEVENTPRIV1', 'channel_type' => 'G'])->assertOk();
    expect(SlackChannel::where('slack_id', 'GEVENTPRIV1')->exists())->toBeFalse();

    $post(['type' => 'channel_archive', 'channel' => 'CEVENT1', 'user' => 'U1'])->assertOk();
    expect($channel->refresh()->is_archived)->toBeTrue();
    $post(['type' => 'channel_unarchive', 'channel' => 'CEVENT1', 'user' => 'U1'])->assertOk();
    expect($channel->refresh()->is_archived)->toBeFalse();

    $post(['type' => 'message', 'channel' => 'CEVENT1', 'channel_type' => 'channel', 'user' => 'U1', 'text' => 'kept', 'ts' => '1789300100.000100'])->assertOk();
    $post(['type' => 'channel_deleted', 'channel' => 'CEVENT1'])->assertOk();
    expect($channel->refresh()->deleted_in_slack_at)->not->toBeNull()
        ->and($channel->messages()->pluck('text')->all())->toBe(['kept']);
    $post(['type' => 'channel_deleted', 'channel' => 'CEVENTNEVERSEEN'])->assertOk();
    expect(SlackChannel::where('slack_id', 'CEVENTNEVERSEEN')->exists())->toBeFalse();

    $post(['type' => 'channel_created', 'channel' => ['id' => 'CEVENT2', 'name' => 'going-private']])->assertOk();
    $post(['type' => 'message', 'channel' => 'CEVENT2', 'channel_type' => 'channel', 'user' => 'U1', 'text' => 'said in public', 'ts' => '1789300200.000100'])->assertOk();
    $post(['type' => 'message', 'subtype' => 'channel_convert_to_private', 'channel' => 'CEVENT2', 'channel_type' => 'channel', 'user' => 'U1', 'text' => 'made this channel private', 'ts' => '1789300300.000100'])->assertOk();
    $private = SlackChannel::where('slack_id', 'CEVENT2')->firstOrFail();
    expect($private->is_public)->toBeFalse();

    $post(['type' => 'message', 'channel' => 'CEVENT2', 'channel_type' => 'channel', 'user' => 'U1', 'text' => 'said in private 1', 'ts' => '1789300400.000100'])->assertOk();
    $post(['type' => 'message', 'channel' => 'CEVENT2', 'user' => 'U1', 'text' => 'said in private 2', 'ts' => '1789300500.000100'])->assertOk();
    $post(['type' => 'reaction_added', 'user' => 'U2', 'reaction' => 'eyes', 'item' => ['type' => 'message', 'channel' => 'CEVENT2', 'ts' => '1789300200.000100']])->assertOk();
    expect($private->messages()->pluck('text')->all())->toBe(['said in public'])
        ->and(\App\Models\Chat\SlackMessageReaction::whereIn('slack_message_id', $private->messages()->pluck('id'))->count())->toBe(0);

    $post(['type' => 'channel_created', 'channel' => ['id' => 'CEVENT3', 'name' => 'also-private']])->assertOk();
    $post(['type' => 'message', 'channel' => 'CEVENT3', 'channel_type' => 'group', 'user' => 'U1', 'text' => 'private now', 'ts' => '1789300600.000100'])->assertOk();
    expect(SlackChannel::where('slack_id', 'CEVENT3')->value('is_public'))->toBeFalse();
    $post(['type' => 'message', 'subtype' => 'channel_convert_to_private', 'channel' => 'CEVENTUNSEEN', 'channel_type' => 'channel', 'user' => 'U1', 'text' => 'made this channel private', 'ts' => '1789300700.000100'])->assertOk();
    expect(SlackChannel::where('slack_id', 'CEVENTUNSEEN')->exists())->toBeFalse();

    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    $new = SlackChannel::where('slack_id', 'CEVENT1')->firstOrFail();
    $new->update(['deleted_in_slack_at' => null]);
    \App\Actions\Chat\Staff\Slack\UpdateSlackChannelFromEvent::make()->joinNewPublicChannel($private);
    Http::assertNothingSent();
    \App\Actions\Chat\Staff\Slack\UpdateSlackChannelFromEvent::make()->joinNewPublicChannel($new);
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.join') && $request['channel'] === 'CEVENT1');
    expect($new->refresh()->is_member)->toBeTrue();
});

test('the Slack catch-up runs nightly without joining, one run at a time, records each run and keeps the error of a failed one, INI-421', function () {
    config(['app.master' => true]);
    $schedule   = new \Illuminate\Console\Scheduling\Schedule();
    $reflection = new ReflectionMethod(\App\Console\Kernel::class, 'schedule');
    $reflection->invoke(app(\App\Console\Kernel::class), $schedule);
    $events = collect($schedule->events())->filter(fn ($event) => str_contains((string) $event->command, 'slack:sync-public-channels'));

    expect($events)->toHaveCount(1);
    $event = $events->first();
    expect($event->command)->toContain('--history')->not->toContain('--join')
        ->and($event->expression)->toBe('40 2 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();

    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Http::fake([
        'slack.com/api/conversations.list*'    => Http::sequence()
            ->push(['ok' => true, 'channels' => [['id' => 'CNIGHTLY1', 'name' => 'nightly', 'is_member' => true, 'is_archived' => false]]])
            ->push(['ok' => false, 'error' => 'invalid_auth']),
        'slack.com/api/conversations.history*' => Http::response(['ok' => true, 'messages' => [['user' => 'U9', 'text' => 'missed while down', 'ts' => '1789400000.000100']]]),
    ]);

    $this->artisan('slack:sync-public-channels --history')->assertSuccessful();
    $run = \App\Models\Chat\SlackSyncRun::latest('id')->firstOrFail();
    expect($run->finished_at)->not->toBeNull()
        ->and($run->channels)->toBe(1)
        ->and($run->messages_read)->toBe(1)
        ->and($run->messages_added)->toBe(1)
        ->and($run->error)->toBeNull();

    expect(fn () => $this->artisan('slack:sync-public-channels --history')->run())->toThrow(RuntimeException::class, 'invalid_auth');
    $failed = \App\Models\Chat\SlackSyncRun::latest('id')->firstOrFail();
    expect($failed->id)->not->toBe($run->id)
        ->and($failed->finished_at)->not->toBeNull()
        ->and($failed->error)->toContain('invalid_auth');
});

test('the Slack catch-up leaves unfinished history alone, a channel Slack stops listing as public is closed, and only a new channel makes a row', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Config::set('services.slack.signing_secret', 'shh');
    Sleep::fake();
    $group    = \App\Models\SysAdmin\Group::firstOrFail();
    $done     = SlackChannel::create(['group_id' => $group->id, 'slack_id' => 'CWHOLE1', 'name' => 'whole', 'is_member' => true, 'history_synced_at' => now()->subHour()]);
    $pending  = SlackChannel::create(['group_id' => $group->id, 'slack_id' => 'CHALF1', 'name' => 'half', 'is_member' => true]);
    $gone     = SlackChannel::create(['group_id' => $group->id, 'slack_id' => 'CWENT1', 'name' => 'went', 'is_member' => true, 'history_synced_at' => now()->subHour()]);
    $listed   = fn (string $id, string $name) => ['id' => $id, 'name' => $name, 'is_member' => true, 'is_archived' => false];
    Http::fake([
        'slack.com/api/conversations.list*'    => Http::response(['ok' => true, 'channels' => [$listed('CWHOLE1', 'whole'), $listed('CHALF1', 'half')]]),
        'slack.com/api/conversations.history*' => Http::response(['ok' => true, 'messages' => [['user' => 'U9', 'text' => 'caught up', 'ts' => '1789500000.000100']]]),
    ]);

    $totals = SyncSlackPublicChannels::run($group, history: true, catchUpOnly: true);
    expect($totals['messages'])->toBe(1)
        ->and($done->messages()->count())->toBe(1)
        ->and($pending->messages()->count())->toBe(0)
        ->and($pending->refresh()->history_synced_at)->toBeNull()
        ->and($pending->is_public)->toBeTrue()
        ->and($gone->refresh()->is_public)->toBeFalse();
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.history') && $request['channel'] === 'CWHOLE1');
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'conversations.history') && $request['channel'] !== 'CWHOLE1');

    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event, 'authorizations' => [['user_id' => 'UBOT1']]]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };

    $post(['type' => 'channel_rename', 'channel' => ['id' => 'CNEVERSEEN1', 'name' => 'secret-plans']])->assertOk();
    $post(['type' => 'channel_archive', 'channel' => 'CNEVERSEEN2'])->assertOk();
    $post(['type' => 'channel_rename', 'channel' => ['id' => 'CWENT1', 'name' => 'renamed-in-private']])->assertOk();
    $post(['type' => 'channel_rename', 'channel' => ['id' => 'CWHOLE1', 'name' => 'whole-renamed']])->assertOk();
    expect(SlackChannel::whereIn('slack_id', ['CNEVERSEEN1', 'CNEVERSEEN2'])->exists())->toBeFalse()
        ->and($gone->refresh()->name)->toBe('went')
        ->and($done->refresh()->name)->toBe('whole-renamed');

    $post(['type' => 'member_joined_channel', 'user' => 'UBOT1', 'channel' => 'CHALF1', 'channel_type' => 'G'])->assertOk();
    expect($pending->refresh()->is_public)->toBeFalse();

    $message = $done->messages()->firstOrFail();
    $message->update(['data' => ['reactions' => [['name' => 'eyes', 'users' => ['UA', 'UB'], 'count' => 2], ['name' => 'tada', 'users' => ['UA'], 'count' => 1]]] + $message->data]);
    \App\Actions\Chat\Staff\Slack\StoreSlackMessageReaction::make()->fromStoredMessage($message);
    $removed = fn (string $name) => ['type' => 'reaction_removed', 'user' => 'UA', 'reaction' => $name, 'item' => ['type' => 'message', 'channel' => 'CWHOLE1', 'ts' => $message->ts]];
    $post($removed('eyes'))->assertOk();
    $post($removed('tada'))->assertOk();
    expect($message->refresh()->data['reactions'])->toEqual([['name' => 'eyes', 'users' => ['UB'], 'count' => 1]]);
    \App\Actions\Chat\Staff\Slack\StoreSlackMessageReaction::make()->fromStoredMessage($message);
    expect($message->reactions()->get()->map(fn ($reaction) => $reaction->name.':'.$reaction->slack_user_id)->all())->toBe(['eyes:UB']);
});

test('a Slack file too large for the media library is kept on the large files disk, up to 1 GB, and only when that disk is set up, INI-491', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Config::set('media-library.max_file_size', 10);
    \Illuminate\Support\Facades\Storage::fake('staff-chat-r2');
    $channel = SlackChannel::create(['group_id' => \App\Models\SysAdmin\Group::firstOrFail()->id, 'slack_id' => 'CLARGE1', 'name' => 'training', 'is_member' => true]);
    $message = SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => '1789600000.000100', 'text' => 'video', 'sent_at' => now(), 'data' => []]);
    $file    = fn (string $id, int $size) => ['id' => $id, 'name' => 'Can You Sell This.mp4', 'mimetype' => 'video/mp4', 'filetype' => 'mp4', 'size' => $size, 'url_private_download' => "https://files.slack.com/files-pri/T1-$id/video.mp4"];
    Http::fake(['files.slack.com/*' => Http::response(str_repeat('v', 20), 200, ['Content-Type' => 'video/mp4'])]);

    $copy = \App\Actions\Chat\Staff\Slack\CopySlackMessageFile::class;
    expect($copy::run($message, $file('FLARGE0', 20))->only(['state', 'reason', 'disk']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::SKIPPED, 'reason' => 'larger than 50 MB', 'disk' => null]);

    Config::set('filesystems.disks.staff-chat-r2.bucket', 'aiku-staff-chat');
    $kept = $copy::run($message, $file('FLARGE1', 20));
    expect($kept->only(['state', 'disk', 'path', 'size', 'media_id']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED, 'disk' => 'staff-chat-r2', 'path' => 'slack-files/FLARGE1/can-you-sell-this.mp4', 'size' => 20, 'media_id' => null]);
    \Illuminate\Support\Facades\Storage::disk('staff-chat-r2')->assertExists('slack-files/FLARGE1/can-you-sell-this.mp4');
    expect(\Illuminate\Support\Facades\Storage::disk('staff-chat-r2')->get('slack-files/FLARGE1/can-you-sell-this.mp4'))->toBe(str_repeat('v', 20))
        ->and($copy::run($message, $file('FLARGE2', $copy::MAX_LARGE_BYTES + 1))->only(['state', 'reason']))->toBe(['state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::SKIPPED, 'reason' => 'larger than 1 GB']);
});

test('nothing is kept of an ignored Slack channel: no messages, reactions, files or history, and it is never joined', function () {
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Config::set('services.slack.signing_secret', 'shh');
    Queue::fake();
    $group   = \App\Models\SysAdmin\Group::firstOrFail();
    $ignored = SlackChannel::create(['group_id' => $group->id, 'slack_id' => 'CIGNORE1', 'name' => 'ticket-mirror', 'is_member' => false, 'is_ignored' => true]);
    $earlier = SlackMessage::create(['slack_channel_id' => $ignored->id, 'ts' => '1789700000.000100', 'text' => 'kept before', 'sent_at' => now(), 'data' => ['files' => [['id' => 'FIGNORE1', 'size' => 5, 'url_private_download' => 'https://files.slack.com/files-pri/T1-FIGNORE1/x.png']], 'reactions' => [['name' => 'eyes', 'users' => ['UA'], 'count' => 1]]]]);
    $post    = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };

    expect(\App\Actions\Chat\Staff\Slack\StoreSlackMessage::run(['type' => 'message', 'channel' => 'CIGNORE1', 'channel_type' => 'channel', 'user' => 'U1', 'text' => 'HELP-1 is now Done', 'ts' => '1789700001.000100']))->toBeNull();
    $post(['type' => 'reaction_added', 'user' => 'UB', 'reaction' => 'tada', 'item' => ['type' => 'message', 'channel' => 'CIGNORE1', 'ts' => $earlier->ts]])->assertOk();
    expect($ignored->messages()->count())->toBe(1)
        ->and($earlier->reactions()->count())->toBe(0)
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFile::run($earlier, $earlier->data['files'][0]))->toBeNull()
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::make()->dryRun($ignored))->toBe([])
        ->and(\App\Actions\Chat\Staff\Slack\CopySlackMessageFiles::run($ignored))->toBe(['queued' => 0, 'recorded' => 0]);

    Http::fake(['slack.com/api/conversations.list*' => Http::response(['ok' => true, 'channels' => [['id' => 'CIGNORE1', 'name' => 'ticket-mirror', 'is_member' => false, 'is_archived' => false]]])]);
    expect(SyncSlackPublicChannels::run($group, join: true, history: true))->toMatchArray(['joined' => 0, 'messages' => 0])
        ->and($ignored->refresh()->is_ignored)->toBeTrue();
    Http::assertNotSent(fn (HttpRequest $request) => !str_contains($request->url(), 'conversations.list'));
});

test('who is in each kept Slack channel comes from a paged member list and from join and leave events, the bot included, INI-428', function () {
    Config::set('services.slack.signing_secret', 'shh');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    $s     = Str::upper(Str::random(6));
    $group = \App\Models\SysAdmin\Group::firstOrFail();
    $post  = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'authorizations' => [['user_id' => 'UAIKUBOT', 'is_bot' => true]], 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };
    $kept    = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CMEM$s", 'name' => 'general', 'is_member' => true]);
    $ignored = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CMEMIGN$s", 'is_member' => true, 'is_ignored' => true]);
    $private = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CMEMPRIV$s", 'is_member' => true, 'is_public' => false]);
    $ignored->members()->create(['slack_user_id' => "UOLD$s"]);
    $kept->members()->create(['slack_user_id' => "UGONE$s"]);
    $stayed = $kept->members()->create(['slack_user_id' => "UA$s", 'joined_at' => now()->subDay()]);

    Http::fake([
        'slack.com/api/conversations.members*' => function (HttpRequest $request) use ($s) {
            if ($request['channel'] !== "CMEM$s") {
                return Http::response(['ok' => true, 'members' => []]);
            }

            return isset($request['cursor'])
                ? Http::response(['ok' => true, 'members' => ["UB$s", 'UAIKUBOT']])
                : Http::response(['ok' => true, 'members' => ["UA$s"], 'response_metadata' => ['next_cursor' => 'page2']]);
        },
    ]);
    $totals = \App\Actions\Chat\Staff\Slack\SyncSlackChannelMembers::run();

    expect($kept->members()->pluck('slack_user_id')->sort()->values()->all())->toBe(collect(['UAIKUBOT', "UA$s", "UB$s"])->sort()->values()->all())
        ->and($stayed->refresh()->joined_at)->not->toBeNull()
        ->and($ignored->members()->count())->toBe(0)
        ->and($totals['failed'])->toBe([]);
    Http::assertNotSent(fn (HttpRequest $request) => in_array($request['channel'] ?? null, ["CMEMIGN$s", "CMEMPRIV$s"], true));

    $post(['type' => 'member_joined_channel', 'user' => "UC$s", 'channel' => "CMEM$s", 'channel_type' => 'C'])->assertOk();
    $post(['type' => 'member_joined_channel', 'user' => "UC$s", 'channel' => "CMEM$s", 'channel_type' => 'C'])->assertOk();
    expect($kept->members()->where('slack_user_id', "UC$s")->sole()->joined_at)->not->toBeNull()
        ->and($kept->refresh()->is_member)->toBeTrue();
    $post(['type' => 'member_left_channel', 'user' => "UA$s", 'channel' => "CMEM$s", 'channel_type' => 'C'])->assertOk();
    expect($kept->members()->where('slack_user_id', "UA$s")->exists())->toBeFalse();

    $post(['type' => 'member_joined_channel', 'user' => "UC$s", 'channel' => "CMEMIGN$s", 'channel_type' => 'C'])->assertOk();
    $post(['type' => 'member_joined_channel', 'user' => "UC$s", 'channel' => "CMEMPRIV$s", 'channel_type' => 'C'])->assertOk();
    $post(['type' => 'member_joined_channel', 'user' => "UC$s", 'channel' => "GMEM$s", 'channel_type' => 'G'])->assertOk();
    $post(['type' => 'member_joined_channel', 'user' => "UC$s", 'channel' => "CMEMNEW$s", 'channel_type' => 'C'])->assertOk();
    expect(\App\Models\Chat\SlackChannelMember::where('slack_user_id', "UC$s")->count())->toBe(1)
        ->and(SlackChannel::whereIn('slack_id', ["GMEM$s", "CMEMNEW$s"])->exists())->toBeFalse();

    $post(['type' => 'member_left_channel', 'user' => 'UAIKUBOT', 'channel' => "CMEM$s", 'channel_type' => 'C'])->assertOk();
    expect($kept->refresh()->is_member)->toBeFalse()
        ->and($kept->members()->where('slack_user_id', 'UAIKUBOT')->exists())->toBeFalse();
});

test('a kept public Slack channel is visible only to active aiku staff linked to an active Slack person, and an ignored, private or deleted one to nobody, INI-428', function () {
    $s       = Str::upper(Str::random(6));
    $group   = \App\Models\SysAdmin\Group::firstOrFail();
    $newUser = fn (array $attributes = []) => User::factory()->create(array_merge(['group_id' => $group->id, 'language_id' => $this->user->language_id], $attributes));
    $link    = fn (User $user, string $slackId, array $attributes = []) => \App\Models\Chat\SlackUser::create(array_merge(['slack_id' => $slackId, 'user_id' => $user->id], $attributes));

    $linked      = $newUser();
    $unlinked    = $newUser();
    $leaver      = $newUser();
    $agent       = $newUser();
    $agentOrg    = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($group, \App\Models\SupplyChain\Agent::factory()->definition())->organisation_id;
    $agent->authorisedAgentsOrganisations()->attach($agentOrg, ['org_id' => $agentOrg]);
    $inactive    = $newUser(['status' => false]);
    $guest       = $newUser();
    $borrowed    = $newUser();
    $link($linked, "UL$s", ['email' => strtoupper($linked->email)]);
    $link($guest, "UGUEST$s", ['email' => $guest->email, 'data' => ['is_restricted' => true]]);
    $link($borrowed, "UBORROW$s", ['email' => 'someone.else@example.com']);
    $link($leaver, "ULEFT$s", ['is_deleted' => true, 'email' => $leaver->email]);
    $link($agent, "UAGENT$s", ['email' => $agent->email]);
    $link($inactive, "UOFF$s", ['email' => $inactive->email]);

    $public   = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CVIS$s", 'is_member' => false, 'is_archived' => true]);
    $ignored  = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CVISIGN$s", 'is_ignored' => true]);
    $private  = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CVISPRIV$s", 'is_public' => false]);
    $deleted  = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CVISDEL$s", 'deleted_in_slack_at' => now()]);
    $channels = [$public, $ignored, $private, $deleted];
    $visible  = fn (User $user) => SlackChannel::visibleTo($user)->whereIn('id', collect($channels)->pluck('id'))->pluck('id')->all();

    expect($visible($linked))->toBe([$public->id])
        ->and($public->isVisibleTo($linked))->toBeTrue();
    foreach ([$ignored, $private, $deleted] as $hidden) {
        expect($hidden->isVisibleTo($linked))->toBeFalse();
    }
    foreach ([$unlinked, $leaver, $agent, $inactive, $guest, $borrowed] as $refused) {
        expect($visible($refused))->toBe([])
            ->and($public->isVisibleTo($refused))->toBeFalse();
    }
});

test('Slack markup in a message becomes display nodes: styles, code, quotes, lists, links, mentions, entities and emoji, INI-432', function () {
    $format = fn (?string $text, array $data = []) => \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle([new SlackMessage(['id' => 1, 'text' => $text, 'data' => $data])])[1];
    $plain  = fn (array $nodes) => \App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($nodes);

    expect($format("*Bold* and _italic_ and ~gone~ with `a*b*c` and snake_case_name\nsecond line"))->toEqual([
        ['type' => 'paragraph', 'children' => [
            ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'Bold']]],
            ['type' => 'text', 'text' => ' and '],
            ['type' => 'italic', 'children' => [['type' => 'text', 'text' => 'italic']]],
            ['type' => 'text', 'text' => ' and '],
            ['type' => 'strike', 'children' => [['type' => 'text', 'text' => 'gone']]],
            ['type' => 'text', 'text' => ' with '],
            ['type' => 'code', 'text' => 'a*b*c'],
            ['type' => 'text', 'text' => ' and snake_case_name'],
            ['type' => 'br'],
            ['type' => 'text', 'text' => 'second line'],
        ]],
    ]);

    expect($format("Look:\n```if (a &lt; b &amp;&amp; *c*) {}\n<https://x.test|kept as text>```\n&gt; quoted *line*\n&gt; second\n• one\n• two _x_\n3. three\n4. four"))->toEqual([
        ['type' => 'paragraph', 'children' => [['type' => 'text', 'text' => 'Look:']]],
        ['type' => 'pre', 'text' => "if (a < b && *c*) {}\nkept as text"],
        ['type' => 'quote', 'children' => [['type' => 'paragraph', 'children' => [
            ['type' => 'text', 'text' => 'quoted '],
            ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'line']]],
            ['type' => 'br'],
            ['type' => 'text', 'text' => 'second'],
        ]]]],
        ['type' => 'list', 'ordered' => false, 'start' => 1, 'items' => [
            [['type' => 'text', 'text' => 'one']],
            [['type' => 'text', 'text' => 'two '], ['type' => 'italic', 'children' => [['type' => 'text', 'text' => 'x']]]],
        ]],
        ['type' => 'list', 'ordered' => true, 'start' => 3, 'items' => [
            [['type' => 'text', 'text' => 'three']],
            [['type' => 'text', 'text' => 'four']],
        ]],
    ]);

    expect($format("&gt;&gt;&gt;all\nof this"))->toEqual([
        ['type' => 'quote', 'children' => [['type' => 'paragraph', 'children' => [['type' => 'text', 'text' => 'all'], ['type' => 'br'], ['type' => 'text', 'text' => 'of this']]]]],
    ]);

    expect($format('See *<https://shop.test/a_b_c?x=1&amp;y=2|the _order_>* or <https://shop.test/plain> or <mailto:team@example.test|mail us> or <mailto:a@example.test>')[0]['children'])->toEqual([
        ['type' => 'text', 'text' => 'See '],
        ['type' => 'bold', 'children' => [['type' => 'link', 'url' => 'https://shop.test/a_b_c?x=1&y=2', 'text' => 'the _order_']]],
        ['type' => 'text', 'text' => ' or '],
        ['type' => 'link', 'url' => 'https://shop.test/plain', 'text' => 'https://shop.test/plain'],
        ['type' => 'text', 'text' => ' or '],
        ['type' => 'link', 'url' => 'mailto:team@example.test', 'text' => 'mail us'],
        ['type' => 'text', 'text' => ' or '],
        ['type' => 'link', 'url' => 'mailto:a@example.test', 'text' => 'a@example.test'],
    ]);

    expect($format('<!here> <!channel> <!everyone> <!subteam^S0TEAM1> <!subteam^S0TEAM2|@buyers> <!date^1700000000^{date}|Nov 14> <tel:+441234|call us> Tom &amp; Jerry &amp;lt;b&amp;gt;')[0]['children'])->toEqual([
        ['type' => 'broadcast', 'range' => 'here'],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'broadcast', 'range' => 'channel'],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'broadcast', 'range' => 'everyone'],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'group', 'id' => 'S0TEAM1', 'label' => null],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'group', 'id' => 'S0TEAM2', 'label' => '@buyers'],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'text', 'text' => 'Nov 14'],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'text', 'text' => 'call us'],
        ['type' => 'text', 'text' => ' Tom & Jerry &lt;b&gt;'],
    ]);

    $withEmoji = $format('Done :white_check_mark: :+1::skin-tone-3: :our_logo: at 10:30:45', ['blocks' => [['type' => 'rich_text', 'elements' => [['type' => 'rich_text_section', 'elements' => [
        ['type' => 'emoji', 'name' => 'white_check_mark', 'unicode' => '2705'],
        ['type' => 'emoji', 'name' => '+1', 'unicode' => '1f44d-1f3fc', 'skin_tone' => 3],
    ]]]]]]);
    expect($withEmoji[0]['children'])->toEqual([
        ['type' => 'text', 'text' => 'Done '],
        ['type' => 'emoji', 'name' => 'white_check_mark', 'skin_tone' => null, 'unicode' => '✅'],
        ['type' => 'text', 'text' => ' '],
        ['type' => 'emoji', 'name' => '+1', 'skin_tone' => 'skin-tone-3', 'unicode' => '👍🏼'],
        ['type' => 'text', 'text' => ' :our_logo: at 10:30:45'],
    ])->and($plain($withEmoji))->toBe("Done ✅ 👍🏼 :our_logo: at 10:30:45\n");
});

test('Markdown in a Slack message becomes display nodes like Slack markup: headings, **bold**, __bold__, ~~strike~~, - and * bullets, --- lines and [label](url) links, while snake__case and unsafe links stay as typed, HELP-5305', function () {
    $format = fn (?string $text) => \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle([new SlackMessage(['id' => 1, 'text' => $text, 'data' => []])])[1];
    $text   = fn (string $text) => ['type' => 'text', 'text' => $text];

    expect($format("# Heading one\nThis is **bold** and __bold too__ and *slack* with snake__case__x and 2**3**4\n~~struck~~\n- first\n* second [our site](https://shop.test/a_b?x=1&amp;y=2)\n---\n[wrapped](<https://shop.test/w>) and [bad](javascript:alert(1))\n## Two ##\n#nohead"))->toEqual([
        ['type' => 'header', 'children' => [$text('Heading one')]],
        ['type' => 'paragraph', 'children' => [
            $text('This is '),
            ['type' => 'bold', 'children' => [$text('bold')]],
            $text(' and '),
            ['type' => 'bold', 'children' => [$text('bold too')]],
            $text(' and '),
            ['type' => 'bold', 'children' => [$text('slack')]],
            $text(' with snake__case__x and 2**3**4'),
            ['type' => 'br'],
            ['type' => 'strike', 'children' => [$text('struck')]],
        ]],
        ['type' => 'list', 'ordered' => false, 'start' => 1, 'items' => [
            [$text('first')],
            [$text('second '), ['type' => 'link', 'url' => 'https://shop.test/a_b?x=1&y=2', 'text' => 'our site']],
        ]],
        ['type' => 'divider'],
        ['type' => 'paragraph', 'children' => [
            ['type' => 'link', 'url' => 'https://shop.test/w', 'text' => 'wrapped'],
            $text(' and [bad](javascript:alert(1))'),
        ]],
        ['type' => 'header', 'children' => [$text('Two')]],
        ['type' => 'paragraph', 'children' => [$text('#nohead')]],
    ]);
});

test('Slack mentions and channel references are named from slack_users and slack_channels in one query each for a page of messages; someone linked to aiku by their chat nickname, else full name; a public channel moved to Verba keeps its name, a private one is marked but never named, INI-432', function () {
    $s     = strtoupper(Str::random(6));
    $group = $this->organisation->group;
    \App\Models\Chat\SlackUser::create(['slack_id' => "UFMTA$s", 'name' => 'ann.handle', 'real_name' => 'Ann Example', 'display_name' => 'Annie']);
    \App\Models\Chat\SlackUser::create(['slack_id' => "UFMTB$s", 'name' => 'bob.handle', 'real_name' => 'Bob Example']);
    SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CFMT$s", 'name' => 'warehouse-news', 'is_member' => true]);
    SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CPRIV$s", 'name' => 'private-pay-talk', 'is_member' => true, 'is_public' => false, 'is_private' => true]);
    SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CMOVED$s", 'name' => 'moved-to-verba', 'is_member' => true, 'detached_at' => now()]);

    $messages = [
        new SlackMessage(['id' => 1, 'text' => "<@UFMTA$s> please ask <@UFMTB$s> in <#CFMT$s>", 'data' => []]),
        new SlackMessage(['id' => 2, 'text' => "<@UNOBODY$s> wrote in <#CGONE$s|old-name> and <#CGONE2$s> and <#CPRIV$s> and <#CMOVED$s>", 'data' => []]),
        new SlackMessage(['id' => 3, 'text' => '', 'data' => ['blocks' => [['type' => 'rich_text', 'elements' => [['type' => 'rich_text_section', 'elements' => [
            ['type' => 'user', 'user_id' => "UFMTA$s"], ['type' => 'text', 'text' => ' see '], ['type' => 'channel', 'channel_id' => "CFMT$s"],
            ['type' => 'usergroup', 'usergroup_id' => 'S0TEAM1'], ['type' => 'broadcast', 'range' => 'here'],
        ]]]]]]]),
    ];

    \Illuminate\Support\Facades\DB::enableQueryLog();
    \Illuminate\Support\Facades\DB::flushQueryLog();
    $formatted = \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle($messages);
    $queries   = count(\Illuminate\Support\Facades\DB::getQueryLog());
    \Illuminate\Support\Facades\DB::disableQueryLog();

    $plain = fn (int $id) => \App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($formatted[$id]);
    expect($queries)->toBe(2)
        ->and($plain(1))->toBe("@Annie please ask @Bob Example in #warehouse-news\n")
        ->and($plain(2))->toBe("@unknown wrote in #unknown and #unknown and #private channel and #moved-to-verba\n")
        ->and(json_encode($formatted))->not->toContain('private-pay-talk')
        ->and($formatted[2][0]['children'][0])->toEqual(['type' => 'user', 'id' => "UNOBODY$s", 'name' => null, 'user_id' => null])
        ->and($plain(3))->toBe("@Annie see #warehouse-news@group@here\n");

    $this->user->update(['nickname' => 'Bossy']);
    \App\Models\Chat\SlackUser::create(['slack_id' => "UFMTL$s", 'user_id' => $this->user->id, 'name' => 'slack.handle', 'display_name' => 'Slack Display']);
    \App\Models\Chat\SlackUser::create(['slack_id' => "UFMTN$s", 'user_id' => $this->user->id, 'name' => 'other.handle', 'display_name' => 'Other Display']);
    $this->user->refresh();
    $linked = \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle([new SlackMessage(['id' => 9, 'text' => "<@UFMTL$s> and <@UFMTN$s>", 'data' => []])]);
    expect(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($linked[9]))->toBe("@Bossy and @Bossy\n");
    $this->user->update(['nickname' => null]);
    $byFullName = \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle([new SlackMessage(['id' => 9, 'text' => "<@UFMTL$s>", 'data' => []])]);
    expect(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($byFullName[9]))->toBe('@'.$this->user->fresh()->chatName()."\n")
        ->and($this->user->fresh()->chatName())->toBe($this->user->contact_name ?: $this->user->username);

    $qa        = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($group, array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => [['slug' => 'gp-qa', 'scopes' => []]]]))->getUser();
    $forQa     = \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->namingPrivateChannelsFor($qa)->handle($messages);
    $forOthers = \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->namingPrivateChannelsFor(null)->handle($messages);
    expect(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($forQa[2]))->toBe("@unknown wrote in #unknown and #unknown and #private-pay-talk and #moved-to-verba\n")
        ->and(json_encode($forOthers))->not->toContain('private-pay-talk');
});

test('nothing written in Slack becomes markup or an unsafe link: script tags, javascript and data links, colours and broken markup, INI-432', function () {
    $format = fn (?string $text, array $data = []) => \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle([new SlackMessage(['id' => 1, 'text' => $text, 'data' => $data])])[1];
    $urls   = function (array $nodes) {
        $found = [];
        array_walk_recursive($nodes, function ($value, $key) use (&$found) {
            if (in_array($key, ['url', 'title_url', 'color'], true) && $value !== null) {
                $found[] = $value;
            }
        });

        return $found;
    };

    $hostile = $format('&lt;script&gt;alert(1)&lt;/script&gt; <javascript:alert(1)|click me> <JaVaScRiPt:alert(2)> <data:text/html;base64,PHNjcmlwdD4=|data> < https://x.test|spaced> <https://x.test/"onmouseover="alert(1)|quoted> &lt;@UFAKE1&gt; <@UFAKE2|<b>name</b>> *bold _crossed* tail_ *unclosed `code` ~~ **');

    expect(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($hostile))->toBe(
        "<script>alert(1)</script> click me JaVaScRiPt:alert(2) data spaced quoted <@UFAKE1> <@UFAKE2|bname/b> bold _crossed tail_ *unclosed code ~~ **\n"
    )->and($urls($hostile))->toBe([])
        ->and(collect($hostile[0]['children'])->where('type', 'user')->count())->toBe(0);

    $attached = $format('', ['attachments' => [[
        'color'      => 'red;background:url(javascript:alert(1))',
        'title'      => '<img src=x onerror=alert(1)>',
        'title_link' => 'javascript:alert(1)',
        'image_url'  => 'data:image/svg+xml,<svg onload=alert(1)>',
        'text'       => '<vbscript:msgbox|vb> ok',
    ], [
        'color'      => '36a64f',
        'title'      => 'Safe',
        'title_link' => 'https://x.test/t',
    ]], 'blocks' => [['type' => 'image', 'image_url' => 'javascript:alert(1)', 'alt_text' => 'pic']]]);

    expect($urls($attached))->toBe(['#36a64f', 'https://x.test/t'])
        ->and($attached[0]['title'])->toBe('img src=x onerror=alert(1)')
        ->and(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($attached))->toBe("img src=x onerror=alert(1)\nvb ok\nSafe\n");

    $deep = $format(str_repeat('&gt;', 5000).' deep '.str_repeat('*_~', 2000).'x'.str_repeat('~_*', 2000)."\n".str_repeat("&gt;&gt;&gt;\n", 3000).'end');
    expect(json_encode($deep))->not->toBeFalse()
        ->and(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($deep))->toContain('deep')->toContain('end');

    $started = microtime(true);
    $huge    = $format(str_repeat('*a* _b_ ~c~ ', 4000));
    expect(microtime(true) - $started)->toBeLessThan(5.0)
        ->and(collect($huge[0]['children'])->where('type', 'bold')->count())->toBe(4000);
});

test('bot messages are read from their Block Kit blocks and attachments, unknown blocks fall back to the text and a file-only message stays empty, INI-432', function () {
    $format = fn (?string $text, array $data = []) => \App\Actions\Chat\Staff\Slack\FormatSlackMessages::make()->handle([new SlackMessage(['id' => 1, 'text' => $text, 'data' => $data])])[1];
    $plain  = fn (array $nodes) => \App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($nodes);

    $bot = $format('*New Master Product Created *Code:*\nAB-01 View button', ['blocks' => [
        ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '*New Master Product Created']],
        ['type' => 'section', 'fields' => [['type' => 'mrkdwn', 'text' => "*Code:*\nAB-01"], ['type' => 'mrkdwn', 'text' => "*Name:*\nTest Lamp &amp; Shade"]]],
        ['type' => 'divider'],
        ['type' => 'actions', 'elements' => [['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => 'View'], 'url' => 'https://app.test/p/ab-01']]],
        ['type' => 'context', 'elements' => [['type' => 'plain_text', 'text' => 'Created on 2026-11-20'], ['type' => 'image', 'image_url' => 'https://x.test/i.png', 'alt_text' => 'x'], ['type' => 'mrkdwn', 'text' => 'by *robot*']]],
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => 'Ticket closed by <https://t.test/1|Test Co>'], 'accessory' => ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => 'Open']]],
    ]]);

    expect(collect($bot)->pluck('type')->all())->toBe(['header', 'fields', 'divider', 'buttons', 'context', 'paragraph', 'buttons'])
        ->and($bot[0]['children'])->toEqual([['type' => 'text', 'text' => '*New Master Product Created']])
        ->and($plain($bot))->toBe("*New Master Product Created\nCode:\nAB-01\nName:\nTest Lamp & Shade\n---\n[View]\nCreated on 2026-11-20  by robot\nTicket closed by Test Co\n[Open]\n");

    $unknown = $format('The *real* text', ['blocks' => [['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => 'section']], ['type' => 'table', 'rows' => []]]]);
    expect($plain($unknown))->toBe("The real text\n")
        ->and($plain($format('', ['blocks' => [['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => 'Stock alert']], ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '_3_ lines low']]]])))->toBe("Stock alert\n3 lines low\n")
        ->and($plain($format(null, ['blocks' => [['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => 'only known part']], ['type' => 'video', 'title' => ['type' => 'plain_text', 'text' => 'clip']]]])))->toBe("only known part\n");

    $onlyBlocks = $format('', ['blocks' => [['type' => 'rich_text', 'elements' => [
        ['type' => 'rich_text_section', 'elements' => [['type' => 'text', 'text' => 'Plan', 'style' => ['bold' => true]], ['type' => 'text', 'text' => "\n"], ['type' => 'link', 'url' => 'https://x.test/a'], ['type' => 'date', 'timestamp' => 1, 'fallback' => 'Monday']]],
        ['type' => 'rich_text_list', 'style' => 'ordered', 'offset' => 1, 'elements' => [['type' => 'rich_text_section', 'elements' => [['type' => 'text', 'text' => 'b', 'style' => ['code' => true]]]]]],
        ['type' => 'rich_text_quote', 'elements' => [['type' => 'text', 'text' => 'said']]],
        ['type' => 'rich_text_preformatted', 'elements' => [['type' => 'text', 'text' => 'x = 1']]],
        ['type' => 'canvas_thing', 'elements' => []],
    ]]]]);
    expect(collect($onlyBlocks)->pluck('type')->all())->toBe(['paragraph', 'list', 'quote', 'pre'])
        ->and($onlyBlocks[0]['children'][0])->toEqual(['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'Plan']]])
        ->and($onlyBlocks[1]['start'])->toBe(2)
        ->and($plain($onlyBlocks))->toBe("Plan\nhttps://x.test/aMonday\n• b\nsaid\nx = 1\n");

    $attachments = $format('', ['attachments' => [
        ['color' => 'D0D0D0', 'author_name' => 'Ann Example', 'is_share' => true, 'message_blocks' => [['message' => ['blocks' => [['type' => 'rich_text', 'elements' => [['type' => 'rich_text_section', 'elements' => [['type' => 'text', 'text' => 'forwarded words']]]]]]]]]],
        ['color' => '#2684FF', 'pretext' => 'New ticket', 'title' => 'HELP-1 broken &amp; slow', 'title_link' => 'https://t.test/HELP-1', 'fields' => [['title' => 'Status', 'value' => '*Open*']], 'actions' => [['type' => 'button', 'text' => 'Close Ticket']], 'footer' => 'via <https://t.test|Tracker>'],
        ['fallback' => 'giphy: dancing'],
        ['id' => 1],
    ]]);
    expect($attachments)->toHaveCount(3)
        ->and($attachments[1]['color'])->toBe('#2684FF')
        ->and($attachments[1]['title'])->toBe('HELP-1 broken & slow')
        ->and($attachments[1]['footer'][1])->toEqual(['type' => 'link', 'url' => 'https://t.test', 'text' => 'Tracker'])
        ->and($plain($attachments))->toBe("Ann Example\nforwarded words\nHELP-1 broken & slow\nNew ticket\nStatus\nOpen\n[Close Ticket]\nvia Tracker\ngiphy: dancing\n");

    expect($format('', ['files' => [['id' => 'F1']]]))->toBe([])
        ->and($format(null))->toBe([]);
});

test('an edited Slack message keeps its earlier wordings in order, and link previews, repeated events and the nightly re-read keep none, INI-422', function () {
    Config::set('services.slack.signing_secret', 'shh');
    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };
    $channelId = 'CEDIT'.Str::upper(Str::random(6));
    $ts        = '1789600000.000100';
    $edit      = fn (string $text, ?string $editedTs = null, array $extra = []) => $post(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $channelId, 'channel_type' => 'channel', 'ts' => '1789600999.000900', 'message' => array_filter(['type' => 'message', 'user' => 'U1', 'text' => $text, 'ts' => $ts, 'edited' => $editedTs ? ['user' => 'U1', 'ts' => $editedTs] : null]) + $extra])->assertOk();

    $post(['type' => 'message', 'channel' => $channelId, 'channel_type' => 'channel', 'user' => 'U1', 'text' => 'Price list on https://aw.example', 'ts' => $ts])->assertOk();
    $message = SlackMessage::where('ts', $ts)->whereHas('channel', fn ($channel) => $channel->where('slack_id', $channelId))->sole();

    $edit('Price list on https://aw.example', null, ['attachments' => [['title' => 'AW', 'from_url' => 'https://aw.example']]]);
    $edit('Price list on https://aw.example', null, ['reply_count' => 2]);
    expect($message->versions()->count())->toBe(0);

    $edit('New price list on https://aw.example', '1789600100.000000');
    $edit('New price list on https://aw.example', '1789600100.000000');
    \App\Actions\Chat\Staff\Slack\StoreSlackMessage::make()->store($message->channel, ['type' => 'message', 'user' => 'U1', 'text' => 'New price list on https://aw.example', 'ts' => $ts, 'edited' => ['user' => 'U1', 'ts' => '1789600100.000000']]);
    expect($message->versions()->pluck('text')->all())->toBe(['Price list on https://aw.example']);

    $edit('Final price list', '1789600200.000000');
    $versions = $message->versions()->get();
    expect($versions->pluck('text')->all())->toBe(['Price list on https://aw.example', 'New price list on https://aw.example'])
        ->and($versions[0]->replaced_at->timestamp)->toBe(1789600100)
        ->and($versions[1]->replaced_at->timestamp)->toBe(1789600200)
        ->and($versions[1]->data['edited']['ts'])->toBe('1789600100.000000')
        ->and($message->refresh()->text)->toBe('Final price list');
});

test('custom Slack emoji are kept with a copy of each image, aliases without one, and added, removed and renamed ones follow Slack; names resolve to Unicode or the copy, INI-425', function () {
    Config::set('services.slack.signing_secret', 'shh');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    \Illuminate\Support\Facades\Storage::fake('media');
    $s    = Str::lower(Str::random(6));
    $png  = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };
    Http::fake([
        'slack.com/api/emoji.list*' => Http::sequence()
            ->push(['ok' => true, 'emoji' => [
                "aw-logo-$s" => "https://emoji.slack-edge.com/T1/aw-logo-$s/abc.png",
                "shipit-$s"  => "alias:aw-logo-$s",
                "yes-$s"     => 'alias:+1',
                "odd-$s"     => 'https://evil.example.com/odd.png',
            ]])
            ->push(['ok' => false, 'error' => 'missing_scope', 'needed' => 'emoji:read']),
        'emoji.slack-edge.com/*'    => Http::response($png, 200, ['Content-Type' => 'image/png']),
    ]);
    $gone = \App\Models\Chat\SlackEmoji::create(['name' => "gone-$s", 'url' => 'https://emoji.slack-edge.com/T1/gone/x.png']);

    $this->artisan('slack:sync-emojis')->assertSuccessful();
    $logo = \App\Models\Chat\SlackEmoji::where('name', "aw-logo-$s")->sole();
    $alias = \App\Models\Chat\SlackEmoji::where('name', "shipit-$s")->sole();
    expect($logo->copy)->not->toBeNull()
        ->and(file_get_contents($logo->copy->getPath()))->toBe($png)
        ->and($alias->only(['alias_for', 'url', 'media_id']))->toBe(['alias_for' => "aw-logo-$s", 'url' => null, 'media_id' => null])
        ->and(\App\Models\Chat\SlackEmoji::where('name', "odd-$s")->sole()->media_id)->toBeNull()
        ->and($gone->refresh()->removed_in_slack_at)->not->toBeNull();
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'evil.example.com'));
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'slack-edge.com') && $request->hasHeader('Authorization'));

    $resolve = fn (string $name) => \App\Actions\Chat\Staff\Slack\ResolveSlackEmoji::run($name);
    expect($resolve(":shipit-$s:"))->toBe(['url' => $logo->copy->fullResolutionUrls()['original_url'], 'name' => "aw-logo-$s"])
        ->and($resolve("yes-$s"))->toBe(['unicode' => '👍'])
        ->and($resolve(':wave::skin-tone-3:'))->toBe(['unicode' => "👋\u{1F3FC}"])
        ->and($resolve('+1::skin-tone-2'))->toBe(['unicode' => "👍\u{1F3FB}"])
        ->and($resolve('v::skin-tone-5'))->toBe(['unicode' => "✌\u{1F3FE}"])
        ->and($resolve('white_check_mark'))->toBe(['unicode' => '✅'])
        ->and($resolve('rocket'))->toBe(['unicode' => '🚀'])
        ->and($resolve('pig'))->toBe(['unicode' => "\u{1F437}"])
        ->and($resolve("no-such-emoji-$s"))->toBeNull();

    $post(['type' => 'emoji_changed', 'subtype' => 'add', 'name' => "parrot-$s", 'value' => "https://emoji.slack-edge.com/T1/parrot-$s/def.png", 'event_ts' => '1789700000.000100'])->assertOk();
    $parrot = \App\Models\Chat\SlackEmoji::where('name', "parrot-$s")->sole();
    expect($parrot->media_id)->not->toBeNull();

    $post(['type' => 'emoji_changed', 'subtype' => 'remove', 'names' => ["parrot-$s"], 'event_ts' => '1789700100.000100'])->assertOk();
    expect($parrot->refresh()->removed_in_slack_at)->not->toBeNull()
        ->and($parrot->copy)->not->toBeNull();

    $post(['type' => 'emoji_changed', 'subtype' => 'rename', 'old_name' => "aw-logo-$s", 'new_name' => "aw-$s", 'value' => "https://emoji.slack-edge.com/T1/aw-logo-$s/abc.png", 'event_ts' => '1789700200.000100'])->assertOk();
    expect($logo->refresh()->name)->toBe("aw-$s")
        ->and($logo->media_id)->not->toBeNull()
        ->and($alias->refresh()->alias_for)->toBe("aw-$s")
        ->and($resolve("shipit-$s")['name'])->toBe("aw-$s");

    expect(fn () => \App\Actions\Chat\Staff\Slack\SyncSlackEmojis::run())->toThrow(RuntimeException::class, 'missing_scope');

    config(['app.master' => true]);
    $schedule = new \Illuminate\Console\Scheduling\Schedule();
    new ReflectionMethod(\App\Console\Kernel::class, 'schedule')->invoke(app(\App\Console\Kernel::class), $schedule);
    $nightly = collect($schedule->events())->filter(fn ($event) => str_contains((string) $event->command, 'slack:sync-emojis') || str_contains((string) $event->command, 'slack:sync-pins-and-bookmarks'));
    expect($nightly)->toHaveCount(2)
        ->and($nightly->every(fn ($event) => $event->onOneServer && $event->withoutOverlapping))->toBeTrue();
});

test('Slack emoji names beyond the common list resolve, and any standard emoji or skin tone gets its Slack name', function () {
    $resolve = fn (string $name) => \App\Actions\Chat\Staff\Slack\ResolveSlackEmoji::run($name);
    $nameOf  = fn (string $emoji) => \App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessageReaction::nameOf($emoji);

    expect($resolve('crying_cat_face'))->toBe(['unicode' => "\u{1F63F}"])
        ->and($resolve(':flag-bb:'))->toBe(['unicode' => "\u{1F1E7}\u{1F1E7}"])
        ->and($resolve('raised_back_of_hand::skin-tone-4'))->toBe(['unicode' => "\u{1F91A}\u{1F3FD}"])
        ->and($resolve('white_check_mark'))->toBe(['unicode' => '✅'])
        ->and($resolve('+1::skin-tone-2'))->toBe(['unicode' => "👍\u{1F3FB}"])
        ->and($nameOf("\u{1F63F}"))->toBe('crying_cat_face')
        ->and($nameOf("\u{1F44D}\u{FE0F}"))->toBe(\App\Actions\Chat\Staff\Slack\Write\ToggleSlackMessageReaction::nameOf('👍'))
        ->and($nameOf("\u{1F91A}\u{1F3FD}"))->toBe('raised_back_of_hand::skin-tone-4')
        ->and($nameOf("\u{1F1E7}\u{1F1E7}"))->toBe('flag-bb')
        ->and($nameOf('not an emoji'))->toBeNull();
});

test('staff add a custom emoji in Verba that Slack does not know: it is listed for Verba only, its maker or a Verba admin removes it, old messages keep its image, the Slack sync leaves it alone and a Slack emoji of the same name takes it over, HELP-5340', function () {
    \Illuminate\Support\Facades\Storage::fake('media');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    $group = $this->organisation->group;
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);
    $s      = Str::lower(Str::random(6));
    $png    = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    $image  = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('Party Time.png', $png);
    $maker  = \App\Models\SysAdmin\User::factory()->create(['group_id' => $group->id, 'language_id' => $this->user->language_id]);
    $other  = \App\Models\SysAdmin\User::factory()->create(['group_id' => $group->id, 'language_id' => $this->user->language_id]);
    $admin  = \App\Models\SysAdmin\User::factory()->create(['group_id' => $group->id, 'language_id' => $this->user->language_id]);
    $admin->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value, $group));
    \App\Models\Chat\SlackEmoji::create(['name' => "slackone-$s", 'url' => "https://emoji.slack-edge.com/T1/slackone-$s/a.png"]);

    actingAs($maker)->post(route('grp.chat.staff.custom_emojis.store'), ['name' => " :Party-$s: ", 'image' => $image()], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('name', "party-$s");
    $made = \App\Models\Chat\SlackEmoji::where('name', "party-$s")->sole();
    expect($made->is_from_slack)->toBeFalse()
        ->and($made->created_by_user_id)->toBe($maker->id)
        ->and(file_get_contents($made->copy->getPath()))->toBe($png);

    $store = fn (array $data) => actingAs($other)->post(route('grp.chat.staff.custom_emojis.store'), $data, ['Accept' => 'application/json']);
    $store(['name' => "party-$s", 'image' => $image()])->assertJsonValidationErrors('name');
    $store(['name' => "slackone-$s", 'image' => $image()])->assertJsonValidationErrors('name');
    $store(['name' => 'thumbsup', 'image' => $image()])->assertJsonValidationErrors('name');
    $store(['name' => 'has space', 'image' => $image()])->assertJsonValidationErrors('name');
    $store(['name' => '30', 'image' => $image()])->assertJsonValidationErrors('name');
    $store(['name' => "doc-$s", 'image' => \Illuminate\Http\UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertJsonValidationErrors('image');

    $listing = actingAs($other)->getJson(route('grp.chat.staff.custom_emojis.index'))->assertOk();
    $listed  = collect($listing->json('data'))->keyBy('name');
    expect($listed["party-$s"])->toMatchArray(['slack' => false, 'by' => $maker->id, 'url' => $made->copy->fullResolutionUrls()['original_url']])
        ->and($listing->json('can_add'))->toBeTrue()
        ->and($listing->json('can_remove_any'))->toBeFalse();

    actingAs($other)->deleteJson(route('grp.chat.staff.custom_emojis.destroy', "party-$s"))->assertForbidden();
    actingAs($maker)->deleteJson(route('grp.chat.staff.custom_emojis.destroy', "slackone-$s"))->assertForbidden();
    actingAs($maker)->deleteJson(route('grp.chat.staff.custom_emojis.destroy', "party-$s"))->assertOk();
    $listing = actingAs($other)->getJson(route('grp.chat.staff.custom_emojis.index'))->assertOk();
    expect(collect($listing->json('data'))->pluck('name'))->not->toContain("party-$s")
        ->and($listing->json("removed.party-$s"))->toBe($made->copy->fullResolutionUrls()['original_url'])
        ->and($made->refresh()->removed_at)->not->toBeNull();

    actingAs($other)->post(route('grp.chat.staff.custom_emojis.store'), ['name' => "party-$s", 'image' => $image()], ['Accept' => 'application/json'])->assertOk();
    expect($made->refresh()->created_by_user_id)->toBe($other->id)->and($made->removed_at)->toBeNull();
    actingAs($admin)->deleteJson(route('grp.chat.staff.custom_emojis.destroy', "party-$s"))->assertOk();
    actingAs($other)->post(route('grp.chat.staff.custom_emojis.store'), ['name' => "party-$s", 'image' => $image()], ['Accept' => 'application/json'])->assertOk();

    Http::fake([
        'slack.com/api/emoji.list*' => Http::response(['ok' => true, 'emoji' => ["slackone-$s" => "https://emoji.slack-edge.com/T1/slackone-$s/a.png"]]),
        'emoji.slack-edge.com/*'    => Http::response($png, 200, ['Content-Type' => 'image/png']),
    ]);
    \App\Actions\Chat\Staff\Slack\SyncSlackEmojis::run();
    expect($made->refresh()->removed_in_slack_at)->toBeNull()
        ->and($made->removed_at)->toBeNull()
        ->and(\App\Actions\Chat\Staff\Slack\ResolveSlackEmoji::run("party-$s"))->toBeNull();

    $verbaImage = $made->refresh()->media_id;
    \App\Actions\Chat\Staff\Slack\StoreSlackEmoji::run("party-$s", "https://emoji.slack-edge.com/T1/party-$s/b.png");
    expect($made->refresh()->is_from_slack)->toBeTrue()
        ->and($made->media_id)->not->toBeNull()->not->toBe($verbaImage)
        ->and(\App\Actions\Chat\Staff\Slack\ResolveSlackEmoji::run("party-$s")['name'])->toBe("party-$s");
    actingAs($other)->deleteJson(route('grp.chat.staff.custom_emojis.destroy', "party-$s"))->assertForbidden();

    $inactive = \App\Models\SysAdmin\User::factory()->create(['group_id' => $group->id, 'language_id' => $this->user->language_id, 'status' => false]);
    expect(\App\Actions\Chat\Staff\Emoji\StoreStaffCustomEmoji::mayAdd($inactive))->toBeFalse()
        ->and(\App\Actions\Chat\Staff\Emoji\StoreStaffCustomEmoji::mayAdd($other))->toBeTrue();
});

test('pins and bookmarks of public Slack channels are kept from Slack lists and pin events, a pin of something not kept is skipped and a missing scope fails loudly, INI-424', function () {
    Config::set('services.slack.signing_secret', 'shh');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    $post = function (array $event) {
        $body      = json_encode(['type' => 'event_callback', 'event' => $event]);
        $timestamp = (string) time();
        $headers   = [
            'X-Slack-Request-Timestamp' => $timestamp,
            'X-Slack-Signature'         => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'),
            'Content-Type'              => 'application/json',
        ];

        return $this->call('POST', route('webhooks.slack_events'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    };
    $s       = Str::upper(Str::random(6));
    $group   = \App\Models\SysAdmin\Group::firstOrFail();
    $channel = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CPINS$s", 'name' => 'procedures', 'is_member' => true]);
    $private = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CPRIV$s", 'name' => 'secret', 'is_member' => true, 'is_public' => false]);
    $store   = fn (SlackChannel $in, string $ts, string $text, array $extra = []) => SlackMessage::create(['slack_channel_id' => $in->id, 'ts' => $ts, 'text' => $text, 'sent_at' => now(), 'data' => []] + $extra);
    $howTo   = $store($channel, '1789800000.000100', 'How to pack');
    $prices  = $store($channel, '1789800100.000100', 'Price list');
    $old     = $store($channel, '1789800200.000100', 'Old procedure', ['pinned_at' => now()->subYear(), 'pinned_by_slack_user_id' => 'U0']);
    $secret  = $store($private, '1789800300.000100', 'Secret');
    \App\Models\Chat\SlackFile::create(['group_id' => $group->id, 'slack_id' => "FPIN$s", 'slack_message_id' => $prices->id, 'state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::COPIED]);
    $gone = $channel->bookmarks()->create(['slack_id' => "BkGONE$s", 'title' => 'Old drive']);

    $pinsList = Http::sequence()
        ->push(['ok' => true, 'items' => [
            ['type' => 'message', 'channel' => "CPINS$s", 'created' => 1789900000, 'created_by' => 'U1', 'message' => ['ts' => $howTo->ts, 'text' => 'How to pack']],
            ['type' => 'file', 'created' => 1789900100, 'created_by' => 'U2', 'file' => ['id' => "FPIN$s"]],
            ['type' => 'message', 'channel' => "CPINS$s", 'created' => 1789900200, 'created_by' => 'U1', 'message' => ['ts' => '1700000000.000001', 'text' => 'never kept']],
            ['type' => 'file', 'created' => 1789900300, 'created_by' => 'U2', 'file' => ['id' => 'FUNKNOWN']],
        ]])
        ->push(['ok' => false, 'error' => 'missing_scope', 'needed' => 'pins:read']);
    Http::fake(function (HttpRequest $request) use ($s, $pinsList) {
        $isOurs = str_contains($request->url().$request->body(), "CPINS$s");
        if (str_contains($request->url(), 'pins.list')) {
            return $isOurs ? $pinsList->__invoke($request) : Http::response(['ok' => true, 'items' => []]);
        }
        if (str_contains($request->url(), 'bookmarks.list')) {
            return Http::response(['ok' => true, 'bookmarks' => $isOurs ? [
                ['id' => "BkA$s", 'channel_id' => "CPINS$s", 'title' => 'Stock sheet', 'link' => 'https://docs.example/sheet', 'emoji' => ':bar_chart:', 'type' => 'link', 'rank' => 'b'],
                ['id' => "BkB$s", 'channel_id' => "CPINS$s", 'title' => 'Rota', 'link' => 'https://docs.example/rota', 'emoji' => null, 'type' => 'link', 'rank' => 'a'],
            ] : []]);
        }

        return Http::response(['ok' => true]);
    });

    $this->artisan('slack:sync-pins-and-bookmarks')->assertSuccessful();
    expect($howTo->refresh()->pinned_at->timestamp)->toBe(1789900000)
        ->and($howTo->pinned_by_slack_user_id)->toBe('U1')
        ->and($prices->refresh()->pinned_by_slack_user_id)->toBe('U2')
        ->and($old->refresh()->pinned_at)->toBeNull()
        ->and(SlackMessage::where('ts', '1700000000.000001')->exists())->toBeFalse()
        ->and($channel->bookmarks()->whereNull('removed_in_slack_at')->orderBy('position')->pluck('title')->all())->toBe(['Rota', 'Stock sheet'])
        ->and($gone->refresh()->removed_in_slack_at)->not->toBeNull();
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'bookmarks.list') && $request->method() === 'POST' && $request['channel_id'] === "CPINS$s");
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url().$request->body(), "CPRIV$s"));

    $post(['type' => 'pin_added', 'user' => 'U3', 'channel_id' => "CPINS$s", 'item' => ['type' => 'message', 'channel' => "CPINS$s", 'message' => ['ts' => $old->ts]], 'event_ts' => '1789950000.000100'])->assertOk();
    $post(['type' => 'pin_removed', 'user' => 'U3', 'channel_id' => "CPINS$s", 'item' => ['type' => 'message', 'channel' => "CPINS$s", 'message' => ['ts' => $howTo->ts]], 'has_pins' => true, 'event_ts' => '1789950100.000100'])->assertOk();
    $post(['type' => 'pin_added', 'user' => 'U3', 'channel_id' => "CPINS$s", 'item' => ['type' => 'message', 'channel' => "CPINS$s", 'message' => ['ts' => '1700000000.000002', 'text' => 'not kept']], 'event_ts' => '1789950200.000100'])->assertOk();
    $post(['type' => 'pin_added', 'user' => 'U3', 'channel_id' => "CPRIV$s", 'item' => ['type' => 'message', 'channel' => "CPRIV$s", 'message' => ['ts' => $secret->ts]], 'event_ts' => '1789950300.000100'])->assertOk();
    expect($old->refresh()->pinned_by_slack_user_id)->toBe('U3')
        ->and($old->pinned_at)->not->toBeNull()
        ->and($howTo->refresh()->pinned_at)->toBeNull()
        ->and(SlackMessage::where('ts', '1700000000.000002')->exists())->toBeFalse()
        ->and($secret->refresh()->pinned_at)->toBeNull();

    expect(fn () => $this->artisan('slack:sync-pins-and-bookmarks')->run())->toThrow(RuntimeException::class, 'missing_scope');
});

test('Slack channels are read in the staff chat by linked staff only: the list, a channel stream newest page first, older pages by cursor, thread replies and deleted messages left out, INI-430', function () {
    $s        = Str::upper(Str::random(6));
    $group    = $this->organisation->group;
    $newUser  = fn () => User::factory()->create(['group_id' => $group->id, 'language_id' => $this->user->language_id]);
    $viewer   = $newUser();
    $stranger = $newUser();
    \App\Models\Chat\SlackUser::create(['slack_id' => "UVIEW$s", 'user_id' => $viewer->id, 'email' => $viewer->email, 'real_name' => 'Viewer Person']);
    \App\Models\Chat\SlackUser::create(['slack_id' => "UANN$s", 'real_name' => 'Ann Author', 'avatar_url' => 'https://avatars.slack-edge.com/ann.png']);

    $channel = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CSTREAM$s", 'name' => "stream-$s", 'is_member' => true, 'data' => ['topic' => ['value' => 'Where things happen']]]);
    $ignored = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CSTRIGN$s", 'name' => "ignored-$s", 'is_ignored' => true]);
    $private = SlackChannel::create(['group_id' => $group->id, 'slack_id' => "CSTRPRIV$s", 'name' => "private-$s", 'is_public' => false]);

    $start = now()->subDays(2)->startOfMinute();
    $ts    = fn (int $i) => sprintf('%d.%06d', $start->timestamp + $i * 60, $i);
    $store = fn (int $i, string $text, array $attributes = []) => SlackMessage::create(array_merge([
        'slack_channel_id' => $channel->id,
        'ts'               => $ts($i),
        'slack_user_id'    => "UANN$s",
        'text'             => $text,
        'sent_at'          => $start->copy()->addMinutes($i),
        'data'             => [],
    ], $attributes));
    for ($i = 1; $i <= 52; $i++) {
        $store($i, "Message $i :+1:", match ($i) {
            52      => ['thread_ts' => $ts(52), 'data' => ['reply_count' => 2, 'latest_reply' => $ts(61)]],
            50      => ['text' => '', 'data' => ['files' => [['name' => 'sheet.xlsx']]]],
            49      => ['slack_user_id' => "UVIEW$s"],
            default => [],
        });
    }
    $store(60, 'Hidden thread reply', ['thread_ts' => $ts(52)]);
    $store(61, 'Shared thread reply', ['thread_ts' => $ts(52), 'subtype' => 'thread_broadcast']);
    $store(62, 'Deleted message')->delete();
    $reacted = SlackMessage::where('slack_channel_id', $channel->id)->where('ts', $ts(51))->sole();
    \App\Models\Chat\SlackMessageReaction::create(['slack_message_id' => $reacted->id, 'slack_user_id' => "UANN$s", 'name' => 'tada']);
    \App\Models\Chat\SlackMessageReaction::create(['slack_message_id' => $reacted->id, 'slack_user_id' => "UVIEW$s", 'name' => 'tada']);

    $texts = fn (array $page) => array_map(fn (array $message) => trim(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($message['nodes'])), $page['data']);

    actingAs($viewer)->get(route('grp.chat.staff.slack.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Chat/StaffMessaging')
            ->where('slack_channels', function ($channels) use ($channel, $ignored, $private) {
                $ids = collect($channels)->pluck('id');

                return $ids->contains($channel->id) && !$ids->contains($ignored->id) && !$ids->contains($private->id)
                    && collect($channels)->firstWhere('id', $channel->id)['topic'] === 'Where things happen';
            })
            ->where('slack_messages', null));

    $firstPage = null;
    actingAs($viewer)->get(route('grp.chat.staff.slack.show', $channel->id))->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$firstPage, $s) {
            $page->component('Chat/StaffMessaging')
                ->where('slack_channel.name', "stream-$s")
                ->missing('slack_messages')
                ->loadDeferredProps(function (AssertableInertia $reload) use (&$firstPage) {
                    $firstPage = $reload->toArray()['props']['slack_messages'];
                });
        });

    $byText = collect($firstPage['data'])->keyBy(fn (array $message) => trim(\App\Actions\Chat\Staff\Slack\FormatSlackMessages::plainText($message['nodes'])));
    expect($firstPage['data'])->toHaveCount(50)
        ->and($texts($firstPage)[0])->toBe('Shared thread reply')
        ->and($texts($firstPage)[1])->toBe('Message 52 👍')
        ->and($texts($firstPage))->not->toContain('Hidden thread reply')->not->toContain('Deleted message')
        ->and($byText['Message 52 👍']['reply_count'])->toBe(2)
        ->and($byText['Message 52 👍']['latest_reply_at'])->not->toBeNull()
        ->and($byText['Message 52 👍']['author'])->toBe(['key' => "UANN$s", 'user_id' => null, 'name' => 'Ann Author', 'avatar' => null, 'is_bot' => false])
        ->and($byText['Message 49 👍']['author'])->toBe([
            'key'     => 'user-'.$viewer->id,
            'user_id' => $viewer->id,
            'name'    => \App\Models\Chat\SlackUser::shownName($viewer, 'Viewer Person'),
            'avatar'  => $viewer->image_id ? User::chatAvatarOf($viewer->imageSources(0, 48)) : null,
            'is_bot'  => false,
        ])
        ->and(json_encode($firstPage))->not->toContain('slack-edge')
        ->and($byText['Message 51 👍']['reactions'])->toBe([['name' => 'tada', 'unicode' => '🎉', 'url' => null, 'count' => 2, 'people' => ['Ann Author', $viewer->chatName()]]])
        ->and($byText['']['files'])->toHaveCount(1)
        ->and($byText['']['files'][0])->toMatchArray(['name' => 'sheet.xlsx', 'type' => 'XLSX', 'state' => 'pending', 'url' => null])
        ->and($firstPage['next_cursor'])->not->toBeNull();

    $countQueries = function (int $perPage) use ($channel) {
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        \App\Actions\Chat\Staff\Slack\GetSlackChannelMessages::make()->handle($channel, $perPage);
        $count = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        return $count;
    };
    expect($countQueries(50))->toBe($countQueries(5));

    $olderPage = null;
    actingAs($viewer)->get(route('grp.chat.staff.slack.show', [$channel->id, 'cursor' => $firstPage['next_cursor']]))->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$olderPage) {
            $page->loadDeferredProps(function (AssertableInertia $reload) use (&$olderPage) {
                $olderPage = $reload->toArray()['props']['slack_messages'];
            });
        });
    expect($texts($olderPage))->toBe(['Message 3 👍', 'Message 2 👍', 'Message 1 👍'])
        ->and($olderPage['next_cursor'])->toBeNull();

    actingAs($viewer)->get(route('grp.chat.staff.slack.show', $ignored->id))->assertForbidden();
    actingAs($viewer)->get(route('grp.chat.staff.slack.show', $private->id))->assertForbidden();

    actingAs($stranger)->get(route('grp.chat.staff.slack.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('slack_channels', []));
    actingAs($stranger)->get(route('grp.chat.staff.slack.show', $channel->id))->assertForbidden();
});

test('Verba lives at /vx, /chat/staff redirects there permanently keeping the path and query, and the menus are Channels, DM, Reports, INI-559', function () {
    expect(route('grp.chat.staff.index', [], false))->toBe('/vx')
        ->and(route('grp.chat.staff.slack.index', [], false))->toBe('/vx/slack');

    actingAs($this->user)->get(route('grp.chat.staff.index'))->assertOk();
    actingAs($this->user)->get(route('grp.chat.staff.feed'))->assertOk();
    expect(route('grp.chat.staff.feed', [], false))->toBe('/vx/feed');

    $ulid = (string) Str::ulid();
    $base = route('grp.chat.staff.index');
    actingAs($this->user)->get(str_replace('/vx', '/chat/staff', $base).'/c/'.$ulid.'?x=1')->assertStatus(301)->assertRedirect($base.'/c/'.$ulid.'?x=1');
    actingAs($this->user)->get(str_replace('/vx', '/chat/staff', $base))->assertStatus(301)->assertRedirect($base);

    $navigation = App\Actions\UI\Grp\Layout\GetGroupNavigation::make()->handle($this->user);
    $verba      = collect($navigation['verba']['topMenu']['subSections'])->map(fn (array $subSection) => $subSection['label'] ?? $subSection['tooltip'])->all();
    $chat       = collect($navigation['chat']['topMenu']['subSections'])->pluck('label')->all();

    expect($verba)->toBe(['V·Ops', 'Verbs (DMs)', 'V·Desks', __('People'), __('Analytics'), ...($this->user->authTo('verba-admin') || App\Models\Chat\StaffMessageAccessRequest::isOwnGroupAdmin($this->user) ? [__('Settings')] : [])])
        ->and($chat)->not->toContain(__('Verba'));

    setPermissionsTeamId($this->user->group_id);
    $manager  = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $engineer = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $manager->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::SUPPLY_CHAIN->value);
    $engineer->assignRole([\App\Enums\SysAdmin\Authorisation\RolesEnum::SUPPLY_CHAIN->value, \App\Enums\SysAdmin\Authorisation\RolesEnum::HELP_DESK_CLERK->value]);
    expect(App\Actions\UI\Grp\Layout\GetGroupNavigation::make()->handle($manager)['chat']['label'])->toBe('Chat')
        ->and(App\Actions\UI\Grp\Layout\GetGroupNavigation::make()->handle($engineer)['chat']['label'])->toBe('CRM Chat');
});

test('chat tabs are kept per person in order with their pins, only their own chats, any number, and nothing else in the settings changes, INI-635', function () {
    $make  = fn () => User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $me    = $make();
    $other = $make();
    $me->update(['settings' => ['chat_theme' => 'classic']]);
    $chats = collect(range(1, 7))->map(function () use ($me, $make) {
        $conversation = App\Models\Chat\StaffConversation::create(['group_id' => $me->group_id, 'type' => 'group']);
        $conversation->addParticipants([$me->id, $make()->id]);

        return $conversation->ulid;
    });
    $foreign = App\Models\Chat\StaffConversation::create(['group_id' => $me->group_id, 'type' => 'group']);
    $foreign->addParticipants([$other->id]);
    $tab   = fn (string $ulid, bool $pinned = false) => ['ulid' => $ulid, 'pinned' => $pinned];
    $save  = fn (array $tabs) => actingAs($me->refresh())->postJson(route('grp.chat.staff.tabs.update'), ['tabs' => $tabs]);
    $shown = fn (User $user) => actingAs($user->refresh())->getJson(route('grp.chat.staff.tabs.show'))->assertOk()->json('tabs');
    $two   = [$tab($chats[2], true), $tab($chats[0])];
    $all   = $chats->map(fn (string $ulid) => $tab($ulid))->all();

    expect($shown($me))->toBe([]);
    $save([$tab($chats[2], true), $tab($foreign->ulid, true), $tab($chats[0])])->assertOk()->assertExactJson(['tabs' => $two]);
    expect($shown($me))->toEqual($two)
        ->and($shown($other))->toBe([])
        ->and($me->refresh()->settings['chat_theme'])->toBe('classic');
    actingAs($me)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->assertJsonPath('tabs.0.pinned', true)->assertJsonPath('tabs.1.ulid', $chats[0]);

    $save($all)->assertOk();
    $save(array_map(fn () => $tab((string) Str::ulid()), range(0, App\Actions\Chat\Staff\StaffChatTabs::MAX)))->assertUnprocessable();
    $save([$tab($chats[0]), $tab($chats[0])])->assertUnprocessable();
    $save([$tab('not-a-chat')])->assertUnprocessable();
    $save([['ulid' => $chats[0]]])->assertUnprocessable();
    expect($shown($me))->toEqual($all);

    $save([])->assertOk();
    expect($shown($me))->toBe([]);
});

test('staff without group access get the Verba menu without Analytics and Settings, HELP-5012', function () {
    $clerk = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);

    expect($clerk->hasGroupAccess())->toBeFalse()
        ->and($clerk->worksOnlyForAgents())->toBeFalse();

    $navigation = App\Actions\UI\Grp\Layout\GetGroupNavigation::make()->handle($clerk);

    expect($navigation)->toHaveKey('verba')
        ->and(array_intersect(['chat', 'ai', 'devops'], array_keys($navigation)))->toBe([]);

    $verba = collect($navigation['verba']['topMenu']['subSections'])->map(fn (array $subSection) => $subSection['label'] ?? $subSection['tooltip'])->all();

    expect($verba)->toBe(['V·Ops', 'Verbs (DMs)', 'V·Desks', __('People')]);
});

test('a named group is a Verbration: it is never merged into the DM with the same person, lives on its own tab, and its plain link moves there', function () {
    $other = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $dm    = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$other->id]]);

    $response = actingAs($this->user)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$other->id], 'name' => 'Buying team'])->assertSuccessful();
    $group    = \App\Models\Chat\StaffConversation::where('ulid', $response->json('data.ulid'))->firstOrFail();

    expect($group->id)->not->toBe($dm->id)
        ->and($group->type)->toBe('group')
        ->and($group->isVerbration())->toBeTrue()
        ->and($dm->isVerbration())->toBeFalse()
        ->and($group->participants()->pluck('users.id')->sort()->values()->all())->toBe(collect([$this->user->id, $other->id])->sort()->values()->all());

    actingAs($this->user)->get(route('grp.chat.staff.groups.index'))->assertOk();
    actingAs($this->user)->get(route('grp.chat.staff.show', $group->ulid))->assertRedirect(route('grp.chat.staff.groups.show', $group->ulid));
    actingAs($this->user)->get(route('grp.chat.staff.groups.show', $group->ulid))->assertOk();
    actingAs($this->user)->get(route('grp.chat.staff.groups.show', $dm->ulid))->assertRedirect(route('grp.chat.staff.show', $dm->ulid));
});

test('an open V·Desk made before INI-703 can still be found and joined, its messages stay members-only until they join, and an invite-only one is never listed, INI-466', function () {
    Event::fake([\App\Events\StaffMessageSent::class]);
    $colleague = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $invited   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);

    $open = \App\Models\Chat\StaffConversation::create(['group_id' => $this->user->group_id, 'type' => 'group', 'name' => 'Warehouse news', 'purpose' => 'Updates for the floor', 'is_open' => true, 'created_by_user_id' => $this->user->id]);
    $open->participants()->attach($this->user->id);
    $closed = \App\Models\Chat\StaffConversation::where('ulid', actingAs($this->user)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$invited->id], 'name' => 'Buyers only'])->assertSuccessful()->json('data.ulid'))->firstOrFail();

    \App\Actions\Chat\Staff\SendStaffMessage::run($open, $this->user, ['body' => 'Dock 3 is closed this afternoon']);

    expect($open->isVerbration())->toBeTrue()
        ->and($closed->is_open)->toBeFalse();

    $listed = actingAs($colleague)->getJson(route('grp.chat.staff.open_channels.index'))->assertOk()->json('data');
    expect(collect($listed)->pluck('ulid')->all())->toContain($open->ulid)->not->toContain($closed->ulid)
        ->and(collect($listed)->firstWhere('ulid', $open->ulid))->toBe(['ulid' => $open->ulid, 'name' => 'Warehouse news', 'purpose' => 'Updates for the floor', 'member_count' => 1, 'is_team' => false]);

    actingAs($colleague)->getJson(route('grp.chat.staff.conversations.messages.index', $open->ulid))->assertForbidden();
    actingAs($colleague)->postJson(route('grp.chat.staff.conversations.join', $closed->ulid))->assertForbidden();

    actingAs($colleague)->postJson(route('grp.chat.staff.conversations.join', $open->ulid))->assertSuccessful();
    expect($open->isActiveParticipant($colleague))->toBeTrue()
        ->and(collect(actingAs($colleague)->getJson(route('grp.chat.staff.open_channels.index'))->json('data'))->pluck('ulid')->all())->not->toContain($open->ulid);
    actingAs($colleague)->getJson(route('grp.chat.staff.conversations.messages.index', $open->ulid))->assertOk()->assertSee('Dock 3 is closed this afternoon');

    actingAs($this->user)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [], 'name' => 'Solo'])->assertJsonValidationErrors('user_ids');
});

test('a new V·Desk is private and lives in aiku, anyone in it invites more people or opens it, and Slack people who have not opted in to Verba cannot be invited, INI-703', function () {
    Event::fake([\App\Events\StaffMessageSent::class, \App\Events\StaffConversationMembersChanged::class]);
    $member   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $noSlack  = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $onSlack  = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $outsider = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    \App\Models\Chat\SlackUser::create(['slack_id' => 'U703'.$onSlack->id, 'user_id' => $onSlack->id, 'email' => $onSlack->email, 'real_name' => 'On Slack']);

    $desk = \App\Models\Chat\StaffConversation::where('ulid', actingAs($this->user)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$member->id], 'name' => 'verba-awindo', 'is_open' => true])->assertSuccessful()->json('data.ulid'))->firstOrFail();
    expect($desk->is_open)->toBeFalse()
        ->and(collect(actingAs($outsider)->getJson(route('grp.chat.staff.open_channels.index'))->json('data'))->pluck('ulid')->all())->not->toContain($desk->ulid);
    actingAs($outsider)->postJson(route('grp.chat.staff.conversations.join', $desk->ulid))->assertForbidden();
    actingAs($outsider)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$outsider->id]])->assertForbidden();

    actingAs($member)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$onSlack->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('user_ids');
    $partial = actingAs($member)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$noSlack->id, $onSlack->id]])->assertSuccessful();
    expect($desk->isActiveParticipant($noSlack))->toBeTrue()
        ->and($desk->isActiveParticipant($onSlack))->toBeFalse()
        ->and($partial->json('not_invited'))->toContain($onSlack->chatName());
    actingAs($this->user)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$onSlack->id], 'name' => 'slack-only'])->assertJsonValidationErrors('user_ids');

    $response = actingAs($member)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$noSlack->id]])->assertSuccessful();
    expect($desk->isActiveParticipant($noSlack))->toBeTrue()
        ->and(collect($response->json('data.participants'))->pluck('id')->all())->toContain($noSlack->id)
        ->and($response->json('data.can_invite'))->toBeTrue();
    Event::assertDispatched(\App\Events\StaffConversationMembersChanged::class);

    \App\Models\Chat\SlackConnection::create(['user_id' => $onSlack->id, 'slack_user_id' => 'U703'.$onSlack->id, 'team_id' => 'T703', 'token' => 'xoxp-703', 'scopes' => '', 'connected_at' => now(), 'private_consented_at' => now()]);
    actingAs($noSlack)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$onSlack->id]])->assertSuccessful();
    expect($desk->isActiveParticipant($onSlack))->toBeTrue();

    actingAs($outsider)->patchJson(route('grp.chat.staff.conversations.access.update', $desk->ulid), ['is_open' => true])->assertForbidden();
    actingAs($noSlack)->patchJson(route('grp.chat.staff.conversations.access.update', $desk->ulid), ['is_open' => true])->assertSuccessful()->assertJsonPath('data.is_open', true);
    expect(collect(actingAs($outsider)->getJson(route('grp.chat.staff.open_channels.index'))->json('data'))->pluck('ulid')->all())->toContain($desk->ulid);

    actingAs($member)->patchJson(route('grp.chat.staff.conversations.access.update', $desk->ulid), ['is_open' => false])->assertSuccessful()->assertJsonPath('data.is_open', false);
    actingAs($outsider)->postJson(route('grp.chat.staff.conversations.join', $desk->ulid))->assertForbidden();
    expect($desk->isActiveParticipant($noSlack))->toBeTrue();

    $bot = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true, 'is_bot' => true]);
    actingAs($member)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$bot->id]])->assertSuccessful();
    expect($desk->isActiveParticipant($bot))->toBeFalse();

    actingAs($noSlack)->postJson(route('grp.chat.staff.conversations.leave', $desk->ulid))->assertSuccessful();
    expect($desk->isActiveParticipant($noSlack))->toBeFalse()
        ->and($desk->refresh()->is_open)->toBeFalse();
    actingAs($noSlack)->postJson(route('grp.chat.staff.conversations.join', $desk->ulid))->assertForbidden();

    $log = \App\Models\Chat\StaffConversationEvent::where('staff_conversation_id', $desk->id)->orderBy('id')->get()
        ->map(fn ($event) => [$event->kind, $event->actor_user_id, $event->subject_user_id])->all();
    expect($log)->toBe([
        ['created', $this->user->id, null],
        ['invited', $member->id, $noSlack->id],
        ['invited', $noSlack->id, $onSlack->id],
        ['opened', $noSlack->id, null],
        ['made_private', $member->id, null],
        ['left', $noSlack->id, null],
    ]);
    $lines = (new \App\Http\Resources\Chat\StaffConversationResource($desk->fresh('participants')))->toArray(request())['member_events'];
    expect(collect($lines)->pluck('kind')->all())->toBe(['created', 'invited', 'invited', 'opened', 'made_private', 'left'])
        ->and($lines[1]['name'])->toBe($member->chatName())
        ->and($lines[1]['subject_name'])->toBe($noSlack->chatName());
});

test('the creator of a private V·Desk is marked, removes people, decides whether members may invite and sets its photo; nobody else does, INI-761', function () {
    Event::fake([\App\Events\StaffMessageSent::class, \App\Events\StaffConversationMembersChanged::class]);
    $member   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $other    = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $newcomer = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $outsider = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);

    $created = actingAs($this->user)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$member->id, $other->id], 'name' => 'Desk '.Str::random(8)])->assertSuccessful();
    $desk    = \App\Models\Chat\StaffConversation::where('ulid', $created->json('data.ulid'))->firstOrFail();
    expect($created->json('data.creator_id'))->toBe($this->user->id)
        ->and($created->json('data.can_manage'))->toBeTrue()
        ->and($created->json('data.members_can_invite'))->toBeTrue()
        ->and($created->json('data.image'))->toBeNull();

    actingAs($member)->patchJson(route('grp.chat.staff.conversations.settings.update', $desk->ulid), ['members_can_invite' => false])->assertForbidden();
    actingAs($this->user)->patchJson(route('grp.chat.staff.conversations.settings.update', $desk->ulid), ['members_can_invite' => false])
        ->assertSuccessful()->assertJsonPath('data.members_can_invite', false)->assertJsonPath('data.can_invite', true);
    actingAs($member)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$newcomer->id]])->assertForbidden();
    actingAs($member)->patchJson(route('grp.chat.staff.conversations.access.update', $desk->ulid), ['is_open' => true])->assertForbidden();
    actingAs($this->user)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$newcomer->id]])->assertSuccessful();
    expect($desk->isActiveParticipant($newcomer))->toBeTrue();

    actingAs($this->user)->patchJson(route('grp.chat.staff.conversations.settings.update', $desk->ulid), ['members_can_invite' => true])->assertSuccessful();
    actingAs($member)->postJson(route('grp.chat.staff.conversations.members.store', $desk->ulid), ['user_ids' => [$outsider->id]])->assertSuccessful();

    actingAs($member)->deleteJson(route('grp.chat.staff.conversations.members.destroy', [$desk->ulid, $other->id]))->assertForbidden();
    actingAs($this->user)->deleteJson(route('grp.chat.staff.conversations.members.destroy', [$desk->ulid, $this->user->id]))->assertUnprocessable();
    $removed = actingAs($this->user)->deleteJson(route('grp.chat.staff.conversations.members.destroy', [$desk->ulid, $other->id]))->assertSuccessful();
    expect($desk->isActiveParticipant($other))->toBeFalse()
        ->and(collect($removed->json('data.participants'))->pluck('id')->all())->not->toContain($other->id);
    actingAs($this->user)->deleteJson(route('grp.chat.staff.conversations.members.destroy', [$desk->ulid, $other->id]))->assertUnprocessable();
    actingAs($other)->postJson(route('grp.chat.staff.conversations.messages.store', $desk->ulid), ['body' => 'still here?'])->assertForbidden();
    Event::assertDispatched(\App\Events\StaffConversationMembersChanged::class, fn ($event) => $event->user->is($other));

    actingAs($member)->post(route('grp.chat.staff.conversations.image.update', $desk->ulid), ['image' => \Illuminate\Http\UploadedFile::fake()->image('desk.png', 96, 96)], ['Accept' => 'application/json'])->assertForbidden();
    $photo = actingAs($this->user)->post(route('grp.chat.staff.conversations.image.update', $desk->ulid), ['image' => \Illuminate\Http\UploadedFile::fake()->image('desk.png', 96, 96)], ['Accept' => 'application/json'])->assertSuccessful();
    expect($photo->json('data.image'))->not->toBeNull()
        ->and($desk->refresh()->image_id)->not->toBeNull();
    actingAs($this->user)->deleteJson(route('grp.chat.staff.conversations.image.destroy', $desk->ulid))->assertSuccessful()->assertJsonPath('data.image', null);
    expect($desk->refresh()->image_id)->toBeNull();

    actingAs($this->user)->postJson(route('grp.chat.staff.conversations.messages.store', $desk->ulid), ['body' => 'welcome'])->assertSuccessful();
    $memberView = collect(actingAs($member)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $desk->ulid);
    expect($memberView['creator_id'])->toBe($this->user->id)
        ->and($memberView['can_manage'])->toBeFalse()
        ->and($memberView['can_invite'])->toBeTrue();

    $log = \App\Models\Chat\StaffConversationEvent::where('staff_conversation_id', $desk->id)->orderBy('id')->get()
        ->map(fn ($event) => [$event->kind, $event->actor_user_id, $event->subject_user_id])->all();
    expect($log)->toBe([
        ['created', $this->user->id, null],
        ['creator_invites', $this->user->id, null],
        ['invited', $this->user->id, $newcomer->id],
        ['members_invite', $this->user->id, null],
        ['invited', $member->id, $outsider->id],
        ['kicked', $this->user->id, $other->id],
        ['photo_changed', $this->user->id, null],
        ['photo_removed', $this->user->id, null],
    ]);
});

test('Verba Home: Jev picks the news, Haiku writes it within seconds as a quick story, the 30-minute editor gets only what Jev passed and rewrites or drops quick stories; DMs never go to the AI and a story is shown only to members, INI-570', function () {
    Event::fake([\App\Events\StaffMessageSent::class]);
    Config::set('services.openrouter.api_key', 'test-key');
    $member   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $outsider = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $group    = \App\Models\Chat\StaffConversation::where('ulid', actingAs($this->user)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$member->id], 'name' => 'Product team'])->json('data.ulid'))->firstOrFail();
    $dm       = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$outsider->id]]);
    \Illuminate\Support\Facades\Cache::forget('staff-stories-cursor:'.$this->user->group_id);

    $editorSaw = null;
    $sentToAi  = [];
    Http::fake(function (HttpRequest $request) use (&$editorSaw, &$sentToAi) {
        $sentToAi[] = json_encode($request->data());
        if (str_contains($request->url(), 'decisions')) {
            $state   = $request->data()['state'];
            $answers = isset($state['messages'])
                ? collect($state['messages'])->mapWithKeys(fn ($line) => [$line['id'] => ['noul' => str_contains($line['text'], 'geode') ? 0.95 : 0.05]])->all()
                : ['answer' => ['noul' => str_contains($state['text'], 'geode') ? 0.95 : 0.05]];

            return Http::response(['answers' => $answers]);
        }
        $prompt = $request->data()['messages'][0]['content'];
        if (str_contains($prompt, 'editor-in-chief')) {
            $editorSaw = $prompt;
            preg_match('/"id":"(s\d+)"/', $prompt, $match);

            return Http::response(['choices' => [['message' => ['content' => json_encode(['stories' => [
                ['id' => $match[1], 'category' => 'product', 'importance' => 4, 'headline' => 'Edited: geode lamps are here', 'blurb' => 'Samples arrived today.'],
            ]])]]]]);
        }

        return Http::response(['choices' => [['message' => ['content' => json_encode(['category' => 'product', 'importance' => 3, 'headline' => 'Quick: geode lamps', 'blurb' => 'Samples arrived.'])]]]]);
    });

    $news    = \App\Actions\Chat\Staff\SendStaffMessage::run($group, $this->user, ['body' => 'The new amethyst geode lamps arrived today, samples on my desk']);
    $chatter = \App\Actions\Chat\Staff\SendStaffMessage::run($group, $member, ['body' => 'ok thanks, I will have a look after lunch today']);
    \App\Actions\Chat\Staff\SendStaffMessage::run($dm, $this->user, ['body' => 'This private message must never reach the editor at all']);

    $quick = \App\Models\Chat\StaffMessageStory::where('staff_message_id', $news->id)->first();
    expect($quick?->source)->toBe('quick')
        ->and($quick?->headline)->toBe('Quick: geode lamps')
        ->and(\App\Models\Chat\StaffMessageStory::where('staff_message_id', $chatter->id)->exists())->toBeFalse();

    expect(\App\Actions\Chat\Staff\Home\EditStaffMessageStories::run($this->user->group))->toBe(1)
        ->and($editorSaw)->toContain('geode')
        ->and($editorSaw)->not->toContain('after lunch')
        ->and(collect($sentToAi)->contains(fn ($body) => str_contains($body, 'private message')))->toBeFalse()
        ->and($quick->fresh()->source)->toBe('editor')
        ->and($quick->fresh()->headline)->toBe('Edited: geode lamps are here');

    $headlines = fn (User $user) => collect(actingAs($user)->getJson(route('grp.chat.staff.home'))->assertOk()->json('stories'))->pluck('headline')->all();

    $storyUrl = collect(actingAs($member)->getJson(route('grp.chat.staff.home'))->json('stories'))->firstWhere('headline', 'Edited: geode lamps are here')['url'] ?? '';
    expect($storyUrl)->toContain('message='.$quick->fresh()->staff_message_id);

    expect($headlines($member))->toContain('Edited: geode lamps are here')
        ->and($headlines($outsider))->not->toContain('Edited: geode lamps are here')
        ->and(collect(actingAs($this->user)->getJson(route('grp.chat.staff.home'))->json('people'))->pluck('conversation_ulid'))->toContain($dm->ulid);

    $news->delete();
    expect($headlines($member))->not->toContain('Edited: geode lamps are here');

    Config::set('services.openrouter.api_key', null);
    expect(\App\Actions\Chat\Staff\Home\EditStaffMessageStories::run($this->user->group))->toBe(0);
});

test('the Verba welcome shows until the person closes it once, and closing it keeps their other settings, INI-587', function () {
    $this->user->update(['settings' => array_merge(Arr::except($this->user->settings ?? [], 'verba_welcome_seen'), ['chat_theme' => 'nord'])]);

    expect(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($this->user->fresh())['settings']['verba_welcome_seen'])->toBeFalse();

    actingAs($this->user)
        ->patchJson(route('grp.models.profile.update'), ['verba_welcome_seen' => true])
        ->assertOk();

    $user = $this->user->fresh();
    expect(Arr::get($user->settings, 'verba_welcome_seen'))->toBeTrue()
        ->and(Arr::get($user->settings, 'chat_theme'))->toBe('nord')
        ->and(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($user)['settings']['verba_welcome_seen'])->toBeTrue();

    actingAs($this->user)
        ->patchJson(route('grp.models.profile.update'), ['verba_welcome_seen' => 'maybe'])
        ->assertStatus(422);
});

describe('let a colleague help me', function () {
    beforeEach(function () {
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
        setPermissionsTeamId($this->user->group_id);
        Event::fake([\App\Events\StaffMessageSent::class, \App\Events\StaffCallUpdated::class]);
        Config::set('services.livekit', ['url' => 'ws://localhost:7880', 'api_key' => 'devkey', 'api_secret' => 'test-secret-that-is-long-enough-for-hs256']);
        Http::fake(['localhost:7880/*' => Http::response([], 200)]);
        $this->freezeSecond();
        $this->browser = fn (string $id) => $this->withCredentials()->withCookie(config('session.cookie'), $id);
        ($this->browser)(str_repeat('a', 40));

        $make = fn (string $prefix) => User::factory()->create([
            'group_id'    => $this->user->group_id,
            'language_id' => $this->user->language_id,
            'username'    => $prefix.'-'.Str::lower(Str::random(6)),
            'status'      => true,
        ]);

        $this->granter = $make('granter');
        $this->granter->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::SUPPLY_CHAIN->value);
        $this->helper   = $make('helper');
        $this->stranger = $make('stranger');
        $this->dm       = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->granter, ['user_ids' => [$this->helper->id]]);
    });

    $grant = function (int $minutes = 15, string $mode = 'trust'): \App\Models\Chat\StaffHelpGrant {
        actingAs(test()->granter)
            ->postJson(route('grp.chat.staff.conversations.help.store', test()->dm->ulid), ['minutes' => $minutes, 'mode' => $mode])
            ->assertOk();

        return \App\Models\Chat\StaffHelpGrant::where('granter_user_id', test()->granter->id)->whereNull('ended_at')->sole();
    };

    $start = function (\App\Models\Chat\StaffHelpGrant $helpGrant) {
        actingAs(test()->helper)->postJson(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertOk();
    };

    $hasGranterAccess = function (): bool {
        actingAs(test()->helper)->get(route('grp.chat.staff.calls.index'));

        return test()->helper->permissionsLender()?->id === test()->granter->id && test()->helper->authTo('supply-chain.view');
    };

    test('the granter lends their access to the colleague of the DM for the chosen time, and the DM says so', function () use ($grant, $start, $hasGranterAccess) {
        expect($this->helper->authTo('supply-chain.view'))->toBeFalse();

        $helpGrant = $grant(30);

        expect($helpGrant->helper_user_id)->toBe($this->helper->id)
            ->and($helpGrant->minutes)->toBe(30)
            ->and((int) round(now()->diffInMinutes($helpGrant->expires_at)))->toBe(30)
            ->and($this->dm->messages()->latest('id')->first()->user_id)->toBe($this->granter->id)
            ->and($hasGranterAccess())->toBeFalse();

        $start($helpGrant);

        expect($hasGranterAccess())->toBeTrue()
            ->and($helpGrant->fresh()->started_at)->not->toBeNull();
    });

    test('only the DM colleague can be granted, in a direct conversation, and grants are refused beyond an hour', function () use ($grant) {
        $group = tap(\App\Actions\Chat\Staff\StoreStaffConversation::run($this->granter, ['user_ids' => [$this->helper->id, $this->stranger->id]]))->update(['name' => 'Help group']);

        actingAs($this->granter)->postJson(route('grp.chat.staff.conversations.help.store', $group->ulid))->assertForbidden();
        actingAs($this->granter)->postJson(route('grp.chat.staff.conversations.help.store', $this->dm->ulid), ['minutes' => 120])->assertUnprocessable();
        actingAs($this->stranger)->postJson(route('grp.chat.staff.conversations.help.store', $this->dm->ulid))->assertForbidden();

        $this->helper->update(['status' => false]);
        actingAs($this->granter)->postJson(route('grp.chat.staff.conversations.help.store', $this->dm->ulid))->assertForbidden();
    });

    test('nobody but the named helper can start it, and not after it ended or ran out', function () use ($grant, $start, $hasGranterAccess) {
        $helpGrant = $grant();

        actingAs($this->stranger)->post(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertForbidden();
        actingAs($this->granter)->post(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertForbidden();

        $this->travel(16)->minutes();
        actingAs($this->helper)->post(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertForbidden();

        $second = $grant();
        $this->travelBack();
        expect($helpGrant->fresh()->end_reason)->toBe(\App\Models\Chat\StaffHelpGrant::EXPIRED);

        actingAs($this->granter)->deleteJson(route('grp.chat.staff.help.destroy', $second->ulid))->assertOk();
        actingAs($this->helper)->post(route('grp.chat.staff.help.start', $second->ulid))->assertForbidden();
        expect($hasGranterAccess())->toBeFalse();
    });

    test('it ends at the time limit, on End now, on Stop, on logout, on deactivation and when replaced', function () use ($grant, $start, $hasGranterAccess) {
        $ends = [
            \App\Models\Chat\StaffHelpGrant::EXPIRED             => fn () => $this->travel(16)->minutes(),
            \App\Models\Chat\StaffHelpGrant::ENDED_BY_GRANTER    => fn ($g) => actingAs($this->granter)->deleteJson(route('grp.chat.staff.help.destroy', $g->ulid))->assertOk(),
            \App\Models\Chat\StaffHelpGrant::STOPPED_BY_HELPER   => fn ($g) => actingAs($this->helper)->deleteJson(route('grp.chat.staff.help.destroy', $g->ulid))->assertOk(),
            \App\Models\Chat\StaffHelpGrant::HELPER_LOGGED_OUT   => fn () => event(new \Illuminate\Auth\Events\Logout('web', $this->helper)),
            \App\Models\Chat\StaffHelpGrant::ACCOUNT_DEACTIVATED => fn () => $this->granter->update(['status' => false]),
            \App\Models\Chat\StaffHelpGrant::REPLACED            => fn () => actingAs($this->granter)->postJson(route('grp.chat.staff.conversations.help.store', $this->dm->ulid))->assertOk(),
        ];

        foreach ($ends as $reason => $end) {
            $this->granter->update(['status' => true]);
            \App\Models\Chat\StaffHelpGrant::where('granter_user_id', $this->granter->id)->whereNull('ended_at')->get()->each->end('test_reset');

            $helpGrant = $grant();
            $start($helpGrant);
            expect($hasGranterAccess())->toBeTrue($reason);

            $end($helpGrant);

            expect($hasGranterAccess())->toBeFalse($reason)
                ->and($helpGrant->fresh()->end_reason)->toBe($reason)
                ->and($helpGrant->fresh()->ended_at)->not->toBeNull();
            $this->travelBack();
        }
    });

    test('while helping there is no chain: no new grant, no other start, no borrowing', function () use ($grant, $start) {
        $strangerDm = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->stranger, ['user_ids' => [$this->helper->id]]);
        actingAs($this->stranger)->postJson(route('grp.chat.staff.conversations.help.store', $strangerDm->ulid), ['mode' => 'trust'])->assertOk();
        $other = \App\Models\Chat\StaffHelpGrant::where('granter_user_id', $this->stranger->id)->whereNull('ended_at')->sole();

        $start($grant());

        $helperDm = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->helper, ['user_ids' => [$this->stranger->id]]);
        actingAs($this->helper)->postJson(route('grp.chat.staff.conversations.help.store', $helperDm->ulid))->assertForbidden();

        actingAs($this->helper)->post(route('grp.chat.staff.help.start', $other->ulid))->assertForbidden();

        $this->helper->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::GROUP_ADMIN->value);
        actingAs($this->helper)->post(route('grp.models.user.borrow_permissions', ['user' => $this->stranger->id]))->assertForbidden();
    });

    test('the granter\'s own sign-in and private chats stay out of reach', function () use ($grant, $start) {
        $start($grant());
        $private = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->granter, ['user_ids' => [$this->stranger->id]]);

        actingAs($this->helper)->getJson(route('grp.chat.staff.conversations.messages.index', $private->ulid))->assertForbidden();

        $this->granter->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::GROUP_ADMIN->value);
        foreach ([$this->granter, $this->helper] as $target) {
            actingAs($this->helper)->patchJson(route('grp.models.user.update', $target->id), ['contact_name' => 'taken over'])->assertForbidden();
            actingAs($this->helper)->postJson(route('grp.models.user.access-token.create', $target->id))->assertForbidden();
        }
        actingAs($this->helper)->postJson(route('grp.models.user.access-token.create', $this->stranger->id))->assertForbidden();
        expect($this->granter->fresh()->contact_name)->not->toBe('taken over');

        $page = actingAs($this->helper)->get(route('grp.dashboard.show'));
        $page->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('auth.user.id', $this->helper->id)
            ->where('auth.user.help.helping.granter.id', $this->granter->id)
            ->where('auth.user.borrowed_permissions_from', null));
    });

    $refused = 'Not while helping: this would last after the help ends';

    $makeAdmin = function (User $user): void {
        $user->assignRole(
            \App\Enums\SysAdmin\Authorisation\RolesEnum::GROUP_ADMIN->value,
            \App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::ORG_ADMIN->value, test()->organisation)
        );
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($user);
    };

    $employeeOf = function (?User $user): \App\Models\HumanResources\Employee {
        $employee = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action(
            test()->organisation,
            array_merge(\App\Models\HumanResources\Employee::factory()->definition(), ['state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING, 'positions' => []])
        );
        if ($user) {
            $employee->users()->attach($user->id, ['group_id' => $user->group_id, 'status' => true]);
        }

        return $employee->fresh();
    };

    test('while helping, neither person gets lasting access through an employee, guest or agent staff record, other people can still be changed', function () use ($grant, $start, $employeeOf, $makeAdmin, $refused) {
        $makeAdmin($this->granter);
        $position  = \App\Models\HumanResources\JobPosition::where('organisation_id', $this->organisation->id)->where('code', 'buy')->firstOrFail();
        $positions = ['job_positions' => [['slug' => $position->slug, 'scopes' => []]]];
        $records   = [$employeeOf($this->helper), $employeeOf($this->granter)];
        $other     = $employeeOf($this->stranger);
        $guest     = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->user->group, [...\App\Models\SysAdmin\Guest::factory()->definition(), 'positions' => []]);
        $guest->users()->attach($this->helper->id, ['group_id' => $this->helper->group_id, 'status' => true]);

        \Illuminate\Support\Facades\Route::middleware(['grp', 'auth'])->domain('app.'.config('app.domain'))
            ->post('/_test/ini-496-agent-user', fn () => \App\Actions\SupplyChain\Agent\SystemUser\UpdateAgentSystemUser::make()->handle(User::find($this->helper->id), request()->all())->id);

        $start($grant());

        foreach ($records as $employee) {
            $user        = $employee->getUser();
            $rolesBefore = $user->roles()->pluck('name')->sort()->values()->all();
            $before      = $user->fresh()->only(['username', 'password', 'status']);

            foreach ([$positions, ['permissions' => ['hr-m' => []]]] as $change) {
                $response = actingAs($this->helper)->patchJson(route('grp.models.employee.update', $employee->id), $change);
                $user->is($this->helper) ? $response->assertJsonValidationErrors('job_positions') : $response->assertForbidden()->assertJsonPath('message', $refused);
            }
            foreach ([['password' => 'taken-over-1'], ['username' => 'taken-over'], ['user_model_status' => false], ['state' => 'left']] as $change) {
                actingAs($this->helper)->patchJson(route('grp.models.employee.update', $employee->id), $change)->assertForbidden()->assertJsonPath('message', $refused);
            }

            expect($employee->user_id)->toBeNull();
            actingAs($this->helper)
                ->postJson(route('grp.models.employee.create_user', $employee->id), ['username' => 'second-login-'.$employee->id, 'password' => 'taken-over-1', 'password_confirmation' => 'taken-over-1'])
                ->assertForbidden()->assertJsonPath('message', $refused);

            expect($employee->users()->count())->toBe(1)
                ->and($employee->jobPositions()->count())->toBe(0)
                ->and($user->roles()->pluck('name')->sort()->values()->all())->toBe($rolesBefore)
                ->and($user->fresh()->only(['username', 'password', 'status']))->toBe($before);

            actingAs($this->helper)->patchJson(route('grp.models.employee.update', $employee->id), ['job_title' => 'Still editable'])->assertOk();
            expect($employee->fresh()->job_title)->toBe('Still editable');
        }

        actingAs($this->helper)->patchJson(route('grp.models.guest.update', $guest->id), ['password' => 'taken-over-1'])->assertForbidden()->assertJsonPath('message', $refused);
        actingAs($this->helper)->postJson(route('grp.profile.api-tokens.store'), ['name' => 'lasting'])->assertForbidden();

        foreach ([['password' => 'taken-over-1'], ['email' => 'taken@over.test'], ['can_use_mcp' => true]] as $change) {
            actingAs($this->helper)->postJson('http://app.'.config('app.domain').'/_test/ini-496-agent-user', $change)->assertForbidden()->assertJsonPath('message', $refused);
        }

        actingAs($this->helper)->patchJson(route('grp.models.employee.update', $other->id), $positions)->assertOk();
        expect($other->jobPositions()->pluck('job_positions.id')->all())->toBe([$position->id]);
    });

    test('while helping, neither person can be made the cover who gets an absent colleague\'s access', function () use ($grant, $start, $employeeOf, $makeAdmin, $refused) {
        $makeAdmin($this->granter);
        $absent = $employeeOf(null);
        $cover  = $employeeOf($this->helper);
        $other  = $employeeOf($this->stranger);
        $leave  = \App\Models\HumanResources\Leave::create([
            'group_id'              => $absent->group_id,
            'organisation_id'       => $absent->organisation_id,
            'employee_id'           => $absent->id,
            'employee_name'         => $absent->contact_name,
            'type'                  => 'annual',
            'start_date'            => today(),
            'end_date'              => today()->addWeek(),
            'duration_days'         => 5,
            'status'                => \App\Enums\HumanResources\Leave\LeaveStatusEnum::APPROVED,
        ]);

        $start($grant());

        foreach (['cover.update', 'admin.update'] as $name) {
            actingAs($this->helper)
                ->patchJson(route('grp.org.hr.leaves.'.$name, [$this->organisation->slug, $leave->id]), ['cover_employee_id' => $cover->id])
                ->assertJsonValidationErrors(['cover_employee_id' => $refused]);
        }
        expect($leave->fresh()->cover_employee_id)->toBeNull();

        actingAs($this->helper)
            ->patch(route('grp.org.hr.leaves.cover.update', [$this->organisation->slug, $leave->id]), ['cover_employee_id' => $other->id])
            ->assertSessionHasNoErrors();
        expect($leave->fresh()->cover_employee_id)->toBe($other->id);
    });

    test('help stays on when a request already running saves its older session after Start, and only in the browser that pressed Start', function () use ($grant, $start, $hasGranterAccess) {
        $helpGrant = $grant();
        $start($helpGrant);
        $this->flushSession();
        expect($hasGranterAccess())->toBeTrue();

        ($this->browser)(str_repeat('b', 40));
        expect($hasGranterAccess())->toBeFalse()
            ->and($helpGrant->fresh()->ended_at)->toBeNull();

        ($this->browser)(str_repeat('a', 40));
        expect($hasGranterAccess())->toBeTrue();
    });

    $callEachOther = function (): \App\Models\Chat\StaffCall {
        actingAs(test()->granter)->postJson(route('grp.chat.staff.conversations.calls.store', test()->dm->ulid))->assertOk();
        $call = \App\Models\Chat\StaffCall::where('staff_conversation_id', test()->dm->id)->whereNull('ended_at')->sole();
        actingAs(test()->helper)->postJson(route('grp.chat.staff.calls.join', $call->ulid))->assertOk();

        return $call->fresh();
    };

    $see = fn (\App\Models\Chat\StaffHelpGrant $helpGrant, bool $seeing = true, ?User $as = null) => actingAs($as ?? test()->granter)
        ->postJson(route('grp.chat.staff.help.pulse', $helpGrant->ulid), ['seeing' => $seeing])->assertOk()->json('state');

    $workAsHelper = fn () => actingAs(test()->helper)->getJson(route('grp.chat.staff.calls.index'));

    test('seen is the default, needs their call, and lends nothing before the first "I can see it"', function () use ($grant, $callEachOther, $see, $workAsHelper, $hasGranterAccess) {
        actingAs($this->granter)->postJson(route('grp.chat.staff.conversations.help.store', $this->dm->ulid))->assertOk()->assertJsonPath('mode', 'seen');
        $helpGrant = \App\Models\Chat\StaffHelpGrant::where('granter_user_id', $this->granter->id)->whereNull('ended_at')->sole();

        actingAs($this->helper)->postJson(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertJsonValidationErrors('call');
        \App\Actions\Chat\Staff\Call\StartStaffCall::run($this->dm, $this->granter);
        actingAs($this->helper)->postJson(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertJsonValidationErrors('call');
        expect($helpGrant->fresh()->started_at)->toBeNull()
            ->and($see($helpGrant))->toBe('offered')
            ->and($helpGrant->fresh()->sight_until)->toBeNull();

        $callEachOther();
        actingAs($this->helper)->postJson(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertOk()->assertJsonPath('state', 'hold');
        $workAsHelper()->assertStatus(423);
        expect($this->helper->permissionsLender())->toBeNull()
            ->and($see($helpGrant))->toBe('active')
            ->and($hasGranterAccess())->toBeTrue();
    });

    test('help holds the moment the picture is lost or goes quiet, resumes by itself, and ends after a minute', function () use ($grant, $start, $callEachOther, $see, $workAsHelper, $hasGranterAccess) {
        $callEachOther();
        $helpGrant = $grant(30, 'seen');
        $start($helpGrant);
        $see($helpGrant);
        $expiresAt = $helpGrant->fresh()->expires_at->toIso8601String();
        expect($hasGranterAccess())->toBeTrue()
            ->and($see($helpGrant, false))->toBe('hold');

        $workAsHelper()->assertStatus(423);
        actingAs($this->helper)->patchJson(route('grp.models.profile.update'), ['nickname' => 'x'])->assertStatus(423);
        actingAs($this->helper)->postJson(route('grp.models.user.borrow_permissions', ['user' => $this->stranger->id]))->assertStatus(423);
        actingAs($this->helper)->postJson(route('grp.chat.staff.conversations.help.store', $this->dm->ulid))->assertStatus(423);
        actingAs($this->helper)->postJson(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertStatus(423);
        actingAs($this->helper)->postJson(route('grp.chat.staff.help.pulse', $helpGrant->ulid))->assertOk()->assertJsonPath('state', 'hold');
        actingAs($this->helper)->get(route('grp.chat.staff.calls.index'));
        expect($this->helper->permissionsLender())->toBeNull()
            ->and($see($helpGrant))->toBe('active')
            ->and($hasGranterAccess())->toBeTrue();

        $this->travel(\App\Models\Chat\StaffHelpGrant::SIGHT_SECONDS - 1)->seconds();
        expect($hasGranterAccess())->toBeTrue();
        $this->travel(2)->seconds();
        $workAsHelper()->assertStatus(423);

        $this->travel(\App\Models\Chat\StaffHelpGrant::HOLD_SECONDS - 5)->seconds();
        expect($see($helpGrant))->toBe('active')
            ->and($helpGrant->fresh()->expires_at->toIso8601String())->toBe($expiresAt);

        $sightUntil = $helpGrant->fresh()->sight_until;
        $this->travel(\App\Models\Chat\StaffHelpGrant::SIGHT_SECONDS + \App\Models\Chat\StaffHelpGrant::HOLD_SECONDS + 10)->seconds();
        expect($see($helpGrant))->toBe('ended')
            ->and($hasGranterAccess())->toBeFalse()
            ->and($helpGrant->fresh()->end_reason)->toBe('sight_lost')
            ->and((int) $sightUntil->diffInSeconds($helpGrant->fresh()->ended_at))->toBe(\App\Models\Chat\StaffHelpGrant::HOLD_SECONDS)
            ->and($see($helpGrant))->toBe('ended');
        $this->travelBack();
    });

    test('only the granter says what they see or changes the mode', function () use ($grant, $start, $callEachOther, $see, $workAsHelper) {
        $callEachOther();
        $helpGrant = $grant(15, 'seen');
        $start($helpGrant);

        expect($see($helpGrant, true, $this->helper))->toBe('hold');
        actingAs($this->stranger)->postJson(route('grp.chat.staff.help.pulse', $helpGrant->ulid), ['seeing' => true])->assertForbidden();
        $workAsHelper()->assertStatus(423);

        actingAs($this->stranger)->patchJson(route('grp.chat.staff.help.mode.update', $helpGrant->ulid), ['mode' => 'trust'])->assertForbidden();
        $see($helpGrant);
        actingAs($this->helper)->patchJson(route('grp.chat.staff.help.mode.update', $helpGrant->ulid), ['mode' => 'trust'])->assertForbidden();
        expect($helpGrant->fresh()->mode)->toBe('seen');
    });

    test('watched help cannot move to another browser or come back when the call is left and joined again', function () use ($grant, $start, $callEachOther, $see, $hasGranterAccess) {
        $call      = $callEachOther();
        $helpGrant = $grant(15, 'seen');
        $start($helpGrant);
        $see($helpGrant);

        ($this->browser)(str_repeat('b', 40));
        expect($hasGranterAccess())->toBeFalse();
        actingAs($this->helper)->postJson(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertForbidden();
        ($this->browser)(str_repeat('a', 40));
        expect($hasGranterAccess())->toBeTrue();

        \App\Actions\Chat\Staff\Call\LeaveStaffCall::run($call, $this->granter);
        $callEachOther();
        expect($helpGrant->fresh()->end_reason)->toBe('call_ended')
            ->and($see($helpGrant))->toBe('ended')
            ->and($hasGranterAccess())->toBeFalse();
    });

    test('a call the two of them are no longer both in lends nothing, even if nothing told the help', function () use ($grant, $start, $callEachOther, $see, $hasGranterAccess) {
        $call      = $callEachOther();
        $helpGrant = $grant(15, 'seen');
        $start($helpGrant);
        $see($helpGrant);

        $call->users()->newPivotStatement()->where('staff_call_id', $call->id)->where('user_id', $this->granter->id)->update(['left_at' => now()]);
        expect($hasGranterAccess())->toBeFalse()
            ->and($helpGrant->fresh()->end_reason)->toBe('call_ended');
    });

    test('full trust carries on unseen and without the call until the time is up, and every choice is kept', function () use ($grant, $start, $callEachOther, $see, $workAsHelper, $hasGranterAccess) {
        $call      = $callEachOther();
        $helpGrant = $grant(15, 'seen');
        $start($helpGrant);
        $workAsHelper()->assertStatus(423);

        $mode = fn (string $mode) => actingAs($this->granter)->patchJson(route('grp.chat.staff.help.mode.update', $helpGrant->ulid), ['mode' => $mode]);
        $mode('trust')->assertOk()->assertJsonPath('state', 'active');
        $see($helpGrant, false);
        \App\Actions\Chat\Staff\Call\LeaveStaffCall::run($call, $this->granter);
        $this->travel(5)->minutes();
        expect($hasGranterAccess())->toBeTrue();

        $mode('seen')->assertJsonValidationErrors('mode');
        $callEachOther();
        $mode('seen')->assertOk()->assertJsonPath('state', 'hold');
        $workAsHelper()->assertStatus(423);
        $mode('trust')->assertOk();
        expect(array_column($helpGrant->fresh()->mode_log, 'mode'))->toBe(['seen', 'trust', 'seen', 'trust']);

        actingAs($this->granter)->get(route('grp.chat.staff.help.show', $helpGrant->ulid))
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('pageHead.afterTitle.label', fn (string $label) => substr_count($label, 'fully trusted') === 2 && substr_count($label, 'only while seen') === 2));

        $this->travel(11)->minutes();
        expect($hasGranterAccess())->toBeFalse()
            ->and($helpGrant->fresh()->end_reason)->toBe('expired');
        $mode('seen')->assertForbidden();
        $this->travelBack();
    });

    test('watched help works only in the browser that is in the call, also after full trust', function () use ($grant, $start, $callEachOther, $see, $hasGranterAccess) {
        $call      = $callEachOther();
        $helpGrant = $grant(30, 'seen');

        ($this->browser)(str_repeat('b', 40));
        actingAs($this->helper)->postJson(route('grp.chat.staff.help.start', $helpGrant->ulid))->assertJsonValidationErrors('call');
        expect($helpGrant->fresh()->started_at)->toBeNull();

        ($this->browser)(str_repeat('a', 40));
        $start($helpGrant);
        $see($helpGrant);
        expect($hasGranterAccess())->toBeTrue();

        $mode = fn (string $mode) => actingAs($this->granter)->patchJson(route('grp.chat.staff.help.mode.update', $helpGrant->ulid), ['mode' => $mode]);
        $mode('trust')->assertOk();
        ($this->browser)(str_repeat('b', 40));
        $start($helpGrant);
        expect($hasGranterAccess())->toBeTrue();
        $mode('seen')->assertJsonValidationErrors('mode');

        ($this->browser)(str_repeat('a', 40));
        $start($helpGrant);
        $mode('seen')->assertOk();
        $see($helpGrant);
        expect($hasGranterAccess())->toBeTrue();

        ($this->browser)(str_repeat('b', 40));
        actingAs($this->helper)->postJson(route('grp.chat.staff.calls.join', $call->ulid))->assertOk();
        ($this->browser)(str_repeat('a', 40));
        expect($hasGranterAccess())->toBeFalse()
            ->and($helpGrant->fresh()->end_reason)->toBe('call_ended');
    });

    test('while helping, neither person can be deleted or lose their leave cover, other people can', function () use ($grant, $start, $employeeOf, $makeAdmin, $refused) {
        $makeAdmin($this->granter);
        $guestOf = function (User $user): \App\Models\SysAdmin\Guest {
            $guest = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->user->group, [...\App\Models\SysAdmin\Guest::factory()->definition(), 'positions' => []]);
            $guest->users()->attach($user->id, ['group_id' => $user->group_id, 'status' => true]);

            return $guest;
        };
        $absent = $employeeOf(null);
        $cover  = $employeeOf($this->helper);
        $other  = $employeeOf($this->stranger);
        $leave  = fn (string $status, \App\Models\HumanResources\Employee $coveredBy) => \App\Models\HumanResources\Leave::create([
            'group_id'              => $absent->group_id,
            'organisation_id'       => $absent->organisation_id,
            'employee_id'           => $absent->id,
            'employee_name'         => $absent->contact_name,
            'type'                  => 'annual',
            'start_date'            => today(),
            'end_date'              => today()->addWeek(),
            'duration_days'         => 5,
            'status'                => $status,
            'cover_employee_id'     => $coveredBy->id,
            'cover_has_permissions' => true,
        ]);
        $covered      = $leave('approved', $cover);
        $coveredOther = $leave('approved', $other);
        $guests       = [$guestOf($this->helper), $guestOf($this->granter)];

        $start($grant());

        foreach ($guests as $guest) {
            actingAs($this->helper)->deleteJson(route('grp.models.guest.delete', $guest->id))->assertForbidden()->assertJsonPath('message', $refused);
            expect($guest->fresh()->trashed())->toBeFalse();
        }
        actingAs($this->helper)->deleteJson('http://app.'.config('app.domain').'/models/employee/'.$cover->id)->assertForbidden()->assertJsonPath('message', $refused);
        actingAs($this->helper)->patchJson(route('grp.org.hr.leaves.cover.update', [$this->organisation->slug, $covered->id]), ['cover_employee_id' => null])
            ->assertForbidden()->assertJsonPath('message', $refused);
        actingAs($this->helper)->deleteJson(route('grp.org.hr.leaves.delete', [$this->organisation->slug, $covered->id]))
            ->assertForbidden()->assertJsonPath('message', $refused);

        expect($this->helper->fresh())->not->toBeNull()
            ->and($this->granter->fresh()->username)->toBe($this->granter->username)
            ->and($cover->fresh()->trashed())->toBeFalse()
            ->and($covered->fresh()->cover_employee_id)->toBe($cover->id);

        actingAs($this->helper)->patch(route('grp.org.hr.leaves.cover.update', [$this->organisation->slug, $coveredOther->id]), ['cover_employee_id' => null])
            ->assertSessionHasNoErrors();
        expect($coveredOther->fresh()->cover_employee_id)->toBeNull();
    });

    test('nobody helps two people at once, not even from another browser', function () use ($grant, $start) {
        $strangerDm = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->stranger, ['user_ids' => [$this->helper->id]]);
        actingAs($this->stranger)->postJson(route('grp.chat.staff.conversations.help.store', $strangerDm->ulid), ['mode' => 'trust'])->assertOk();
        $other = \App\Models\Chat\StaffHelpGrant::where('granter_user_id', $this->stranger->id)->whereNull('ended_at')->sole();
        $start($grant());

        ($this->browser)(str_repeat('b', 40));
        actingAs($this->helper)->postJson(route('grp.chat.staff.help.start', $other->ulid))->assertForbidden();
        expect($other->fresh()->started_at)->toBeNull();
    });

    test('a change made while helping is audited under both names and listed for the two of them only', function () use ($grant, $start) {
        User::enableAuditing();
        \Illuminate\Support\Facades\Route::middleware(['grp', 'auth'])->domain('app.'.config('app.domain'))
            ->post('/_test/ini-496-audit', fn () => tap(User::find(request('id')))->update(['contact_name' => request('name')]) ? 'ok' : 'ok');

        $helpGrant = $grant();
        $start($helpGrant);

        actingAs($this->helper)->post('http://app.'.config('app.domain').'/_test/ini-496-audit', ['id' => $this->stranger->id, 'name' => 'Changed while helping'])->assertOk();

        $audit = \App\Models\Helpers\Audit::where('auditable_type', 'User')->where('auditable_id', $this->stranger->id)->latest('id')->first();
        expect($audit->user_id)->toBe($this->helper->id)
            ->and($audit->data['on_behalf_of_user_id'])->toBe($this->granter->id)
            ->and($audit->data['help_grant_id'])->toBe($helpGrant->id);

        actingAs($this->granter)->get(route('grp.chat.staff.help.show', $helpGrant->ulid))
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia->component('SysAdmin/Histories')->has('data.data', 1));
        actingAs($this->stranger)->get(route('grp.chat.staff.help.show', $helpGrant->ulid))->assertForbidden();
        actingAs($this->stranger)->delete(route('grp.chat.staff.help.destroy', $helpGrant->ulid))->assertForbidden();
    });
});

test('Verba Home lists the people of starred DMs, only DMs the person is in, INI-598', function () {
    Event::fake([\App\Events\StaffMessageSent::class]);
    $friend   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $stranger = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $mine     = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['user_ids' => [$friend->id]]);
    $notMine  = \App\Actions\Chat\Staff\StoreStaffConversation::run($friend, ['user_ids' => [$stranger->id]]);
    $this->user->update(['settings' => [...($this->user->settings ?? []), 'desk_starred' => ["dm-$mine->ulid", "dm-$notMine->ulid", 'slack-1']]]);

    $starred = actingAs($this->user)->getJson(route('grp.chat.staff.home'))->assertOk()->json('starred');

    expect(collect($starred)->pluck('conversation_ulid')->all())->toBe([$mine->ulid])
        ->and($starred[0]['name'])->toBe($friend->chatName());
});

test('a V·Team holds exactly the people with its job positions: in on creation and listed before any message, out when the position or the account goes, no one else reads it, INI-604', function () {
    $position = \App\Models\HumanResources\JobPosition::where('organisation_id', $this->organisation->id)->orderBy('id')->firstOrFail();
    $member   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $leaver   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $outsider = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    foreach ([$member, $leaver] as $holder) {
        $holder->pseudoJobPositions()->attach($position->id, ['group_id' => $holder->group_id, 'organisation_id' => $position->organisation_id, 'scopes' => '{}']);
    }

    actingAs($outsider)->post(route('grp.chat.staff.settings.teams.store'), ['name' => 'Sneaky team', 'job_position_codes' => [$position->code]])->assertForbidden();
    actingAs($this->user)->post(route('grp.chat.staff.settings.teams.store'), ['name' => 'No positions team'])->assertSessionHasErrors('job_position_codes');
    actingAs($this->user)->post(route('grp.chat.staff.settings.teams.store'), ['name' => 'CS team '.Str::random(4), 'job_position_codes' => [$position->code], 'crest' => ['colour' => '#ff5a7a', 'icon' => 'headset'], 'logo' => \Illuminate\Http\UploadedFile::fake()->image('crest.png', 96, 96)])->assertSessionHasNoErrors();

    $team = \App\Models\Chat\StaffConversation::teams()->latest('id')->firstOrFail();
    $before = \App\Models\Chat\StaffMessage::create(['staff_conversation_id' => $team->id, 'user_id' => $leaver->id, 'body' => 'before', 'created_at' => now()->subMinute()]);
    expect($team->isTeam())->toBeTrue()
        ->and($team->image_id)->not->toBeNull()
        ->and($team->crest)->toEqualCanonicalizing(['colour' => '#ff5a7a', 'icon' => 'headset'])
        ->and($team->activeParticipants()->pluck('users.id')->all())->toContain($member->id, $leaver->id)->not->toContain($outsider->id, $this->user->id);

    $listed = actingAs($member)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data');
    expect(collect($listed)->firstWhere('ulid', $team->ulid)['team']['crest']['icon'] ?? null)->toBe('headset');
    expect(actingAs($member)->getJson(route('grp.chat.staff.conversations.team-room', $team->ulid))->assertOk()->json())
        ->toMatchArray(['positions' => [$position->name], 'is_group_wide' => true, 'week' => ['messages' => 1, 'people' => 1]]);
    actingAs($outsider)->getJson(route('grp.chat.staff.conversations.team-room', $team->ulid))->assertForbidden();
    actingAs($member)->get(route('grp.chat.staff.groups.show', $team->ulid))->assertOk();
    actingAs($outsider)->get(route('grp.chat.staff.groups.show', $team->ulid))->assertForbidden();
    actingAs($outsider)->postJson(route('grp.chat.staff.conversations.messages.store', $team->ulid), ['body' => 'let me in'])->assertForbidden();

    $member->pseudoJobPositions()->detach($position->id);
    $leaver->update(['status' => false]);
    $outsider->pseudoJobPositions()->attach($position->id, ['group_id' => $outsider->group_id, 'organisation_id' => $position->organisation_id, 'scopes' => '{}']);
    $this->artisan('verba:sync-teams')->assertSuccessful();

    expect($team->activeParticipants()->pluck('users.id')->all())->toContain($outsider->id)->not->toContain($member->id, $leaver->id)
        ->and($team->hasParticipant($member))->toBeTrue()
        ->and($team->canBeWrittenToBy($member))->toBeFalse();

    $after = \App\Models\Chat\StaffMessage::create(['staff_conversation_id' => $team->id, 'user_id' => $outsider->id, 'body' => 'after', 'created_at' => now()->addMinute()]);
    actingAs($member)->postJson(route('grp.chat.staff.messages.reactions.toggle', $after), ['emoji' => '👍'])->assertForbidden();
    expect(\App\Actions\Chat\Staff\Scheduled\StoreStaffMessageReminder::mayRemind($member, $after))->toBeFalse()
        ->and(\App\Actions\Chat\Staff\Scheduled\StoreStaffMessageReminder::mayRemind($member, $before))->toBeTrue()
        ->and($before->isReadableBy($member))->toBeTrue();
});

test('someone who leaves a V·Team stays out through the sync, finds it among the V·Desks to join, and is back by joining, by hand or once the team takes them in anew (verba-platforms.md L20)', function () {
    $position = \App\Models\HumanResources\JobPosition::where('organisation_id', $this->organisation->id)->orderBy('id')->firstOrFail();
    $newUser  = fn () => User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    [$member, $other, $outsider] = [$newUser(), $newUser(), $newUser()];
    $hold = fn (User $user) => $user->pseudoJobPositions()->attach($position->id, ['group_id' => $user->group_id, 'organisation_id' => $position->organisation_id, 'scopes' => '{}']);
    $hold($member);
    $hold($other);
    $team = \App\Actions\Chat\Staff\Team\StoreStaffTeam::run($this->user, ['name' => 'Leave team '.Str::random(4), 'job_position_codes' => [$position->code]]);
    $sync     = fn () => $this->artisan('verba:sync-teams')->assertSuccessful();
    $leave    = fn () => actingAs($member)->postJson(route('grp.chat.staff.conversations.leave', $team->ulid));
    $join     = fn (User $user) => actingAs($user)->postJson(route('grp.chat.staff.conversations.join', $team->ulid));
    $joinable = fn (User $user) => collect(actingAs($user)->getJson(route('grp.chat.staff.open_channels.index'))->assertOk()->json('data'))->firstWhere('ulid', $team->ulid);
    $isIn     = fn () => $team->isActiveParticipant($member);

    expect($isIn())->toBeTrue()->and($joinable($member))->toBeNull();
    $leave()->assertOk();
    $sync();
    expect($isIn())->toBeFalse()
        ->and($team->isActiveParticipant($other))->toBeTrue()
        ->and($joinable($member)['is_team'])->toBeTrue()
        ->and($joinable($outsider))->toBeNull();
    $join($outsider)->assertForbidden();

    $join($member)->assertSuccessful();
    $sync();
    expect($isIn())->toBeTrue()->and($joinable($member))->toBeNull();

    $leave()->assertOk();
    $pick   = fn (array $modelData) => \App\Actions\Chat\Staff\Team\UpdateStaffTeam::run($team->fresh(), $modelData);
    $picked = fn () => collect(\App\Actions\Chat\Staff\UI\IndexVerbaChannelSettings::make()->teams($this->user->group)->items())->firstWhere('ulid', $team->ulid)['user_ids'];
    $pick(['user_ids' => [$member->id]]);
    expect($isIn())->toBeTrue()->and($picked())->toBe([$member->id]);

    $leave()->assertOk();
    expect($picked())->toBe([]);
    $pick(['is_project' => false]);
    $pick(['user_ids' => []]);
    $sync();
    expect($isIn())->toBeFalse()->and($joinable($member))->not->toBeNull();
    $pick(['user_ids' => [$member->id]]);
    expect($isIn())->toBeTrue();

    $row = fn () => collect(\App\Actions\Chat\Staff\UI\IndexVerbaChannelSettings::make()->teams($this->user->group)->items())->firstWhere('ulid', $team->ulid);
    $leave()->assertOk();
    expect($row()['left_user_ids'])->toBe([$member->id]);
    $pick(['add_user_ids' => [$outsider->id]]);
    expect($isIn())->toBeFalse()->and($row())->toMatchArray(['user_ids' => [$outsider->id], 'left_user_ids' => [$member->id]]);
    $join($member)->assertSuccessful();
    $pick(['remove_user_ids' => [$outsider->id]]);
    expect($isIn())->toBeTrue()->and($team->isActiveParticipant($outsider))->toBeFalse()->and($row()['user_ids'])->toBe([$member->id]);
    $leave()->assertOk();
    $pick(['add_user_ids' => [$member->id]]);
    expect($isIn())->toBeTrue();
    $leave()->assertOk();
    $pick(['remove_user_ids' => [$member->id]]);
    expect($isIn())->toBeFalse()->and($row())->toMatchArray(['user_ids' => [], 'left_user_ids' => []]);

    $byHand = \App\Actions\Chat\Staff\Team\StoreStaffTeam::run($this->user, ['name' => 'By hand '.Str::random(4), 'user_ids' => [$member->id]]);
    actingAs($member)->postJson(route('grp.chat.staff.conversations.leave', $byHand->ulid))->assertOk();
    \App\Actions\Chat\Staff\Team\UpdateStaffTeam::run($byHand->fresh(), ['is_archived' => true]);
    expect($byHand->fresh()->team_archived_at)->not->toBeNull();

    $join($member)->assertSuccessful();
    $leave()->assertOk();
    $member->pseudoJobPositions()->detach($position->id);
    $sync();
    expect($joinable($member))->toBeNull();
    $join($member)->assertForbidden();
    $hold($member);
    $sync();
    expect($isIn())->toBeTrue();
});

test('a regional V·Team takes the organisation positions of its organisations and group positions of people working there; the members of an organisation vote it independent and the group-wide team stays, INI-604', function () {
    $organisationData = \App\Models\SysAdmin\Organisation::factory()->definition();
    data_set($organisationData, 'code', 'vt'.random_int(1000, 9999));
    data_set($organisationData, 'type', $this->organisation->type);
    $otherOrganisation = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->organisation->group, $organisationData);

    $here       = \App\Models\HumanResources\JobPosition::where('organisation_id', $this->organisation->id)->orderBy('id')->firstOrFail();
    $there      = \App\Models\HumanResources\JobPosition::where('organisation_id', $otherOrganisation->id)->where('code', $here->code)->firstOrFail();
    $groupLevel = \App\Models\HumanResources\JobPosition::where('group_id', $this->organisation->group_id)->whereNull('organisation_id')->orderBy('id')->firstOrFail();

    $newUser = fn () => User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $hold    = fn (User $user, \App\Models\HumanResources\JobPosition $position) => $user->pseudoJobPositions()->attach($position->id, ['group_id' => $user->group_id, 'organisation_id' => $position->organisation_id, 'scopes' => '{}']);

    $local = $newUser();
    $hold($local, $here);
    $abroad = $newUser();
    $hold($abroad, $there);
    $boss = $newUser();
    $hold($boss, $groupLevel);
    \Illuminate\Support\Facades\DB::table('user_has_authorised_models')->insert(['user_id' => $boss->id, 'org_id' => $this->organisation->id, 'model_type' => 'Organisation', 'model_id' => $this->organisation->id, 'created_at' => now(), 'updated_at' => now()]);
    $farBoss = $newUser();
    $hold($farBoss, $groupLevel);
    $employed = $newUser();
    $employee = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($this->organisation, \App\Models\HumanResources\Employee::factory()->definition());
    \Illuminate\Support\Facades\DB::table('user_has_models')->insert(['group_id' => $employed->group_id, 'organisation_id' => $this->organisation->id, 'user_id' => $employed->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'status' => true, 'created_at' => now(), 'updated_at' => now()]);
    $employee->jobPositions()->attach($groupLevel->id, ['group_id' => $employee->group_id, 'organisation_id' => $this->organisation->id, 'scopes' => '{}']);

    $team = \App\Actions\Chat\Staff\Team\StoreStaffTeam::make()->handle($this->user, ['name' => 'Pick & Pack Crew', 'job_position_codes' => [$here->code, $groupLevel->code]]);
    expect($team->activeParticipants()->pluck('users.id')->all())->toContain($local->id, $abroad->id, $boss->id, $farBoss->id);

    $vote = fn (User $voter, \App\Models\Chat\StaffTeamReferendum $referendum, ?string $region) => actingAs($voter)->postJson(route('grp.chat.staff.team-votes.vote', $referendum->id), [
        'option_id' => $referendum->options()->where($region ? ['region' => $region] : ['is_keep' => true])->value('id'),
    ]);

    $room = actingAs($local)->getJson(route('grp.chat.staff.conversations.team-room', $team->ulid))->assertOk()->json();
    $here_ = collect($room['organisations'])->firstWhere('id', $this->organisation->id);
    expect($here_['member_ids'])->toContain($local->id, $boss->id, $employed->id)->not->toContain($abroad->id, $farBoss->id)
        ->and($here_['can_propose_independence'])->toBeTrue();

    actingAs($abroad)->post(route('grp.chat.staff.conversations.team-votes.store', $team->ulid), ['kind' => 'independence', 'organisation_id' => $this->organisation->id, 'region' => 'XX'])->assertSessionHasErrors('organisation_id');
    actingAs($local)->post(route('grp.chat.staff.conversations.team-votes.store', $team->ulid), ['kind' => 'independence', 'organisation_id' => $this->organisation->id, 'region' => 'UK'])->assertSessionHasNoErrors();
    actingAs($boss)->post(route('grp.chat.staff.conversations.team-votes.store', $team->ulid), ['kind' => 'independence', 'organisation_id' => $this->organisation->id, 'region' => 'GB'])->assertSessionHasErrors('kind');
    $referendum = \App\Models\Chat\StaffTeamReferendum::where('staff_conversation_id', $team->id)->where('kind', 'independence')->firstOrFail();

    actingAs($boss)->post(route('grp.chat.staff.team-votes.options.store', $referendum->id), ['region' => 'uk'])->assertSessionHasErrors('region');
    actingAs($boss)->post(route('grp.chat.staff.team-votes.options.store', $referendum->id), ['region' => 'GB'])->assertSessionHasNoErrors();
    actingAs($abroad)->post(route('grp.chat.staff.team-votes.options.store', $referendum->id), ['region' => 'EU'])->assertForbidden();
    $vote($local, $referendum, 'UK')->assertForbidden();

    $this->travel(25)->hours();
    actingAs($boss)->post(route('grp.chat.staff.team-votes.options.store', $referendum->id), ['region' => 'LATE'])->assertForbidden();
    $vote($local, $referendum, 'UK')->assertSuccessful();
    $vote($boss, $referendum, 'GB')->assertSuccessful();
    $vote($boss, $referendum, 'UK')->assertSuccessful();
    $vote($employed, $referendum, null)->assertSuccessful();
    $vote($abroad, $referendum, 'UK')->assertForbidden();

    $this->travel(25)->hours();
    $this->artisan('verba:close-team-votes')->assertSuccessful();
    expect($referendum->refresh()->outcome)->toBe('won');
    $regional = \App\Models\Chat\StaffConversation::where('team_parent_id', $team->id)->firstOrFail();

    actingAs($employed)->post(route('grp.chat.staff.conversations.team-votes.store', $team->ulid), ['kind' => 'independence', 'organisation_id' => $this->organisation->id, 'region' => 'UK2'])->assertSessionHasErrors('organisation_id');
    actingAs($local)->post(route('grp.chat.staff.conversations.team-votes.store', $regional->ulid), ['kind' => 'independence', 'organisation_id' => $this->organisation->id, 'region' => 'SK'])->assertSessionHasErrors('organisation_id');
    expect(\App\Models\Chat\StaffConversation::where('team_parent_id', $team->id)->count())->toBe(1);

    expect($regional->name)->toBe('Pick & Pack Crew UK')
        ->and($regional->team_region)->toBe('UK')
        ->and($regional->team_job_position_codes)->toBe($team->team_job_position_codes)
        ->and($regional->activeParticipants()->pluck('users.id')->all())->toContain($local->id, $boss->id, $employed->id)->not->toContain($abroad->id, $farBoss->id)
        ->and($team->activeParticipants()->count())->toBeGreaterThanOrEqual(4);
});

test('V·Team members mute instead of leaving, and archiving a V·Team takes everyone out, INI-604', function () {
    $position = \App\Models\HumanResources\JobPosition::where('organisation_id', $this->organisation->id)->orderBy('id')->firstOrFail();
    $member   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $member->pseudoJobPositions()->attach($position->id, ['group_id' => $member->group_id, 'organisation_id' => $position->organisation_id, 'scopes' => '{}']);
    $team = \App\Actions\Chat\Staff\Team\StoreStaffTeam::make()->handle($this->user, ['name' => 'DS gang', 'job_position_codes' => [$position->code]]);

    actingAs($member)->postJson(route('grp.chat.staff.conversations.mute', $team->ulid), ['is_muted' => true])->assertOk()->assertJson(['is_muted' => true]);
    $listed = collect(actingAs($member)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $team->ulid);
    expect($listed['is_muted'])->toBeTrue();

    actingAs($this->user)->post(route('grp.chat.staff.settings.teams.update', $team->ulid), ['is_archived' => true])->assertSessionHasNoErrors();
    expect($team->refresh()->team_archived_at)->not->toBeNull()
        ->and($team->activeParticipants()->count())->toBe(0);
    actingAs($member)->postJson(route('grp.chat.staff.conversations.mute', $team->ulid), ['is_muted' => false])->assertForbidden();
});

test('V·Team members vote on the name and the crest: most votes wins even with one vote, a tie changes nothing, admins cannot rename, INI-604', function () {
    $position = \App\Models\HumanResources\JobPosition::where('organisation_id', $this->organisation->id)->orderBy('id')->firstOrFail();
    $newMember = function () use ($position) {
        $user = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
        $user->pseudoJobPositions()->attach($position->id, ['group_id' => $user->group_id, 'organisation_id' => $position->organisation_id, 'scopes' => '{}']);

        return $user;
    };
    [$ana, $ben] = [$newMember(), $newMember()];
    $team        = \App\Actions\Chat\Staff\Team\StoreStaffTeam::make()->handle($this->user, ['name' => 'CS team', 'job_position_codes' => [$position->code]]);
    $vote        = fn (User $voter, \App\Models\Chat\StaffTeamReferendum $referendum, ?string $name) => actingAs($voter)->postJson(route('grp.chat.staff.team-votes.vote', $referendum->id), [
        'option_id' => $referendum->options()->where($name ? ['name' => $name] : ['is_keep' => true])->value('id'),
    ])->assertSuccessful();
    $latest = fn (string $kind) => \App\Models\Chat\StaffTeamReferendum::where('staff_conversation_id', $team->id)->where('kind', $kind)->latest('id')->firstOrFail();

    actingAs($this->user)->post(route('grp.chat.staff.settings.teams.update', $team->ulid), ['name' => 'Admin name', 'crest' => ['colour' => '#000000']])->assertSessionHasNoErrors();
    expect($team->refresh()->name)->toBe('CS team');

    actingAs($ana)->post(route('grp.chat.staff.conversations.team-votes.store', $team->ulid), ['kind' => 'name', 'name' => 'Happy Helpers'])->assertSessionHasNoErrors();
    actingAs($ben)->post(route('grp.chat.staff.team-votes.options.store', $latest('name')->id), ['name' => 'Support Squad'])->assertSessionHasNoErrors();
    expect($team->messages()->latest('id')->value('body'))->toContain('Happy Helpers');
    $this->travel(25)->hours();
    $vote($ana, $latest('name'), 'Happy Helpers');
    $vote($ben, $latest('name'), 'Support Squad');
    $this->travel(25)->hours();
    $this->artisan('verba:close-team-votes')->assertSuccessful();
    expect($latest('name')->outcome)->toBe('tie')->and($team->refresh()->name)->toBe('CS team');

    actingAs($ben)->post(route('grp.chat.staff.conversations.team-votes.store', $team->ulid), ['kind' => 'name', 'name' => 'Support Squad'])->assertSessionHasNoErrors();
    actingAs($ana)->post(route('grp.chat.staff.conversations.team-votes.store', $team->ulid), ['kind' => 'crest', 'crest' => ['colour' => '#ff5a7a', 'icon' => 'heart'], 'logo' => \Illuminate\Http\UploadedFile::fake()->image('crest.png', 96, 96)])->assertSessionHasNoErrors();
    $this->travel(25)->hours();
    $vote($ben, $latest('name'), 'Support Squad');
    actingAs($ana)->postJson(route('grp.chat.staff.team-votes.vote', $latest('crest')->id), ['option_id' => $latest('crest')->options()->where('is_keep', false)->value('id')])->assertSuccessful();
    $this->travel(25)->hours();
    $this->artisan('verba:close-team-votes')->assertSuccessful();

    $crestOption = $latest('crest')->options()->where('is_keep', false)->firstOrFail();
    expect($team->refresh()->name)->toBe('Support Squad')
        ->and($team->crest)->toEqualCanonicalizing(['colour' => '#ff5a7a', 'icon' => 'heart'])
        ->and($team->image_id)->toBe($crestOption->image_id)->not->toBeNull();
});

test('a private V·Desk side panel shows its members the week in messages and people, and refuses outsiders', function () {
    Event::fake([\App\Events\StaffMessageSent::class]);
    fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
    $member   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $outsider = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $desk     = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['name' => 'Desk '.\Illuminate\Support\Str::random(8), 'user_ids' => [$member->id]]);
    \App\Actions\Chat\Staff\SendStaffMessage::run($desk, $this->user, ['body' => 'one']);
    \App\Actions\Chat\Staff\SendStaffMessage::run($desk, $member, ['body' => 'two']);

    expect(actingAs($member)->getJson(route('grp.chat.staff.conversations.desk-room', $desk->ulid))->assertOk()->json('week'))->toBe(['messages' => 2, 'people' => 2]);
    expect(actingAs($member)->getJson(route('grp.chat.staff.conversations.desk-room', $desk->ulid))->json('creator_id'))->toBe($this->user->id);
    actingAs($outsider)->getJson(route('grp.chat.staff.conversations.desk-room', $desk->ulid))->assertForbidden();
});

test('chat stats show members counts, streaks and the most active people, never text, and refuse outsiders, INI-607', function () {
    Event::fake([\App\Events\StaffMessageSent::class]);
    fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class);
    $member   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $outsider = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $desk     = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->user, ['name' => 'Stats '.Str::random(8), 'user_ids' => [$member->id]]);
    $send     = fn (User $from, string $body, \Illuminate\Support\Carbon $at) => \App\Actions\Chat\Staff\SendStaffMessage::run($desk, $from, ['body' => $body])->forceFill(['created_at' => $at])->save();

    $send($this->user, 'secret plan alpha', now()->subDays(2));
    $send($member, 'ok', now()->subDays(2)->addMinutes(3));
    $send($this->user, 'one two three four', now()->subDay());
    $send($member, 'hello there', now());
    $send($member, 'yes', now());
    $send($member, 'old news', now()->subDays(40));
    $send($member, 'gone', now());
    $desk->messages()->latest('id')->first()->delete();

    $stats = actingAs($member)->getJson(route('grp.chat.staff.conversations.stats', ['staffConversation' => $desk->ulid, 'range' => '7d']))->assertOk();
    expect($stats->json())->toMatchArray(['messages' => 5, 'words' => 11, 'people' => 2, 'active_days' => 3, 'streak' => 3, 'best_streak' => 3])
        ->and($stats->json('longest_burst.messages'))->toBe(2)
        ->and($stats->json('top_people.0'))->toMatchArray(['name' => $member->chatName(), 'messages' => 3, 'words' => 4])
        ->and($stats->json('top_people.1'))->toMatchArray(['name' => $this->user->chatName(), 'messages' => 2, 'words' => 7])
        ->and($stats->getContent())->not->toContain('secret');

    expect(actingAs($member)->getJson(route('grp.chat.staff.conversations.stats', ['staffConversation' => $desk->ulid, 'range' => 'all']))->json('messages'))->toBe(6);
    actingAs($outsider)->getJson(route('grp.chat.staff.conversations.stats', $desk->ulid))->assertForbidden();
});

test('a V·Team fills from HR departments, everyone or people picked by hand; a project V·Team is archived after 8 weeks with no messages; only Verba admins make V·Desks, HELP-4934', function () {
    $newUser  = fn () => User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $employ   = function (User $user, ?string $department) {
        $employee = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($this->organisation, \App\Models\HumanResources\Employee::factory()->definition());
        $employee->update(['department' => $department]);
        \Illuminate\Support\Facades\DB::table('user_has_models')->insert(['group_id' => $user->group_id, 'organisation_id' => $this->organisation->id, 'user_id' => $user->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'status' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $employee;
    };
    $advisor    = $newUser();
    $advisorJob = $employ($advisor, 'Customer services');
    $picker     = $newUser();
    $employ($picker, 'Warehouse');
    $leaver     = $newUser();
    $employ($leaver, 'Customer services')->update(['state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::LEFT]);
    $boss       = $newUser();
    \Illuminate\Support\Facades\DB::table('user_has_authorised_models')->insert(['user_id' => $boss->id, 'org_id' => $this->organisation->id, 'model_type' => 'Organisation', 'model_id' => $this->organisation->id, 'created_at' => now(), 'updated_at' => now()]);
    $gone       = $newUser();

    $store = fn (array $data) => actingAs($this->user)->post(route('grp.chat.staff.settings.teams.store'), ['name' => 'T '.Str::random(6), ...$data]);
    $store(['departments' => ['Front desk']])->assertSessionHasErrors('departments.0');
    $store(['organisation_ids' => [$this->organisation->id]])->assertSessionHasErrors('job_position_codes');
    $store(['departments' => ['Customer services'], 'organisation_ids' => [$this->organisation->id]])->assertSessionHasNoErrors();
    $cs = \App\Models\Chat\StaffConversation::teams()->latest('id')->firstOrFail();
    $store(['everyone' => true, 'organisation_ids' => [$this->organisation->id]])->assertSessionHasNoErrors();
    $general = \App\Models\Chat\StaffConversation::teams()->latest('id')->firstOrFail();
    $store(['user_ids' => [$boss->id, $gone->id], 'is_project' => true])->assertSessionHasNoErrors();
    $project = \App\Models\Chat\StaffConversation::teams()->latest('id')->firstOrFail();

    expect($cs->isTeam())->toBeTrue()
        ->and($cs->team_job_position_codes)->toBe([])
        ->and($cs->activeParticipants()->pluck('users.id')->all())->toContain($advisor->id)->not->toContain($picker->id, $leaver->id, $boss->id)
        ->and($general->activeParticipants()->pluck('users.id')->all())->toContain($advisor->id, $picker->id)->not->toContain($leaver->id, $boss->id)
        ->and($project->activeParticipants()->pluck('users.id')->all())->toContain($boss->id, $gone->id)->not->toContain($advisor->id);
    expect(actingAs($advisor)->getJson(route('grp.chat.staff.conversations.team-room', $cs->ulid))->assertOk()->json('positions'))->toBe(['Customer services']);
    actingAs($this->user)->post(route('grp.chat.staff.settings.teams.update', $cs->ulid), ['job_position_codes' => '', 'departments' => ['Customer services'], 'user_ids' => '', 'everyone' => 0, 'is_project' => 0, 'organisation_ids' => [$this->organisation->id]])->assertSessionHasNoErrors();
    expect($cs->refresh()->team_departments)->toBe(['Customer services'])
        ->and($cs->activeParticipants()->pluck('users.id')->all())->toContain($advisor->id);
    $this->withoutVite();
    actingAs($this->user)->get(route('grp.chat.staff.settings.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('departments', fn ($options) => collect($options)->pluck('value')->contains('Customer services'))
        ->where('staff', fn ($staff) => collect($staff)->pluck('id')->contains($advisor->id))
        ->where('teamOrganisations', fn ($organisations) => collect($organisations)->pluck('id')->contains($this->organisation->id))
        ->etc());

    expect(fn () => \App\Actions\HumanResources\Employee\UpdateEmployee::make()->action($advisorJob, ['department' => 'Front desk']))->toThrow(\Illuminate\Validation\ValidationException::class);
    \App\Actions\HumanResources\Employee\UpdateEmployee::make()->action($advisorJob, ['department' => 'Warehouse']);
    $gone->update(['status' => false]);
    $this->artisan('verba:sync-teams')->assertSuccessful();
    expect($cs->activeParticipants()->pluck('users.id')->all())->not->toContain($advisor->id)
        ->and($project->activeParticipants()->pluck('users.id')->all())->toContain($boss->id)->not->toContain($gone->id);

    $busy = \App\Actions\Chat\Staff\Team\StoreStaffTeam::make()->handle($this->user, ['name' => 'Busy '.Str::random(4), 'user_ids' => [$boss->id], 'is_project' => true]);
    \App\Models\Chat\StaffConversation::whereIn('id', [$project->id, $busy->id])->update(['created_at' => now()->subWeeks(9), 'updated_at' => now()->subWeeks(9)]);
    \App\Models\Chat\StaffMessage::create(['staff_conversation_id' => $busy->id, 'user_id' => $boss->id, 'body' => 'still going', 'created_at' => now()->subWeeks(7)]);
    $this->artisan('verba:archive-idle-projects')->assertSuccessful();
    expect($project->refresh()->team_archived_at)->not->toBeNull()
        ->and($project->activeParticipants()->count())->toBe(0)
        ->and($busy->refresh()->team_archived_at)->toBeNull()
        ->and($cs->refresh()->team_archived_at)->toBeNull();
    actingAs($this->user)->post(route('grp.chat.staff.settings.teams.update', $project->ulid), ['is_archived' => false])->assertSessionHasNoErrors();
    $this->artisan('verba:archive-idle-projects')->assertSuccessful();
    expect($project->refresh()->team_archived_at)->toBeNull()
        ->and($project->activeParticipants()->pluck('users.id')->all())->toContain($boss->id);

    actingAs($picker)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [], 'name' => 'My own desk', 'is_open' => true])->assertUnprocessable()->assertJsonValidationErrors('user_ids');
    actingAs($picker)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$advisor->id, $boss->id], 'name' => 'Our desk'])->assertUnprocessable()->assertJsonValidationErrors('name');
    actingAs($picker)->postJson(route('grp.chat.staff.conversations.store'), ['user_ids' => [$advisor->id, $boss->id]])->assertSuccessful();
    actingAs($picker)->postJson(route('grp.chat.staff.groups.slack.store'), ['name' => 'Our desk', 'user_ids' => [$advisor->id]])->assertForbidden();
    expect(fn () => \App\Actions\Chat\Staff\Slack\Write\StoreSlackPrivateChannel::make()->handle($picker, 'Our desk', [$advisor->id]))->toThrow(\Illuminate\Validation\ValidationException::class);
});

describe('@Aiku in Verba, INI-460', function () {
    beforeEach(function () {
        Event::fake([\App\Events\StaffMessageSent::class]);
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\Assistant\AnswerVerbaQuestionWithApi::class);
        Http::preventStrayRequests();
        Config::set('services.openrouter.api_key', 'test');

        $person           = fn (array $extra = []) => User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true, ...$extra]);
        $this->connected  = $person(['can_use_mcp' => true, 'can_use_verba_ai' => true]);
        $this->apiPerson  = $person(['can_use_verba_ai' => true]);
        $this->nobody     = $person();
        \App\Models\SysAdmin\McpRequest::create(['group_id' => $this->user->group_id, 'user_id' => $this->connected->id, 'tool' => 'my-access-tool', 'arguments' => [], 'is_error' => false]);
        $this->desk = tap(\App\Actions\Chat\Staff\StoreStaffConversation::run($this->connected, ['user_ids' => [$this->apiPerson->id, $this->nobody->id]]))->update(['name' => 'Aiku '.Str::random(8)]);

        $this->ask = function (User $from, string $body = 'Is it late, @Aiku?', ?\App\Models\Chat\StaffConversation $in = null): ?\App\Models\Chat\VerbaQuestion {
            $id = actingAs($from)->postJson(route('grp.chat.staff.conversations.messages.store', ($in ?? $this->desk)->ulid), ['body' => $body])->assertSuccessful()->json('data.id');

            return \App\Models\Chat\VerbaQuestion::where('staff_message_id', $id)->first();
        };
        $this->bot      = \App\Actions\Tasks\GetAikuAssistant::run($this->user->group_id);
        $this->directOf = fn (User $user) => \App\Actions\Chat\Staff\StoreStaffConversation::run($this->bot, ['user_ids' => [$user->id]]);
        $this->inbox    = fn (User $as, array $arguments = []) => \App\Mcp\Servers\AikuServer::actingAs($as)->tool(\App\Mcp\Tools\VerbaQuestionsTool::class, $arguments);
        $this->runApi   = fn (\App\Models\Chat\VerbaQuestion $question) => \App\Actions\Chat\Staff\Assistant\AnswerVerbaQuestionWithApi::make()->handle($question->fresh());
        $this->says     = fn (string $text) => ['choices' => [['message' => ['role' => 'assistant', 'content' => $text]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 10, 'cost' => 0.02]];
        $this->calls    = fn (string $tool, array $arguments) => ['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => json_encode($arguments)]]]]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 10, 'cost' => 0.02]];
    });

    test('a connected person is answered by their own assistant, the API only by those who are not connected and switched on', function () {
        $own = ($this->ask)($this->connected);
        $api = ($this->ask)($this->apiPerson);

        expect($own->route)->toBe('own_assistant')
            ->and($own->status)->toBe('waiting')
            ->and($api->route)->toBe('api')
            ->and(($this->ask)($this->nobody))->toBeNull()
            ->and(($this->ask)($this->connected, 'see raul@aiku.io or @aiku-assistant or @aikudo'))->toBeNull()
            ->and(($this->ask)($this->connected, 'no mention here'))->toBeNull()
            ->and(($this->ask)($this->connected, 'no mention needed', ($this->directOf)($this->connected))->route)->toBe('aiku_routine')
            ->and(($this->ask)($this->apiPerson, 'a reply to Aiku', ($this->directOf)($this->apiPerson))->route)->toBe('api')
            ->and(($this->ask)($this->nobody, 'a reply to Aiku', ($this->directOf)($this->nobody))->route)->toBe('aiku_routine')
            ->and($own->message->mentions)->toBe([]);

        ($this->runApi)($own);
        Http::assertNothingSent();
        expect($own->fresh()->status)->toBe('waiting');

        \App\Models\SysAdmin\McpRequest::where('user_id', $this->connected->id)->update(['created_at' => now()->subDays(31)]);
        expect(($this->ask)($this->connected)->route)->toBe('api');
    });

    test('a reply in the chat with Aiku that nothing else answers waits for the Aiku chat routine, which alone reads it and answers there as Aiku or skips it', function () {
        $aiku  = User::where('group_id', $this->user->group_id)->where('username', 'aiku')->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'username' => 'aiku', 'is_bot' => true, 'status' => true]);
        $group = $this->user->group;
        \App\Models\Chat\VerbaQuestion::waitingForAikuRoutine($group->id)->update(['status' => 'skipped']);
        $direct = ($this->directOf)($this->nobody);
        \App\Actions\Chat\Staff\SendStaffBotMessage::run($this->nobody, 'You now get the e-invoice alerts', '');

        $hasWork = fn () => \App\Actions\Chat\ClaudeRoutine\HasClaudeRoutineWork::run($group, \App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::AIKU_CHAT);
        expect($hasWork())->toBeFalse();

        $question = ($this->ask)($this->nobody, 'why me?', $direct);
        $thanks   = ($this->ask)($this->nobody, 'thanks', $direct);
        expect($question->route)->toBe('aiku_routine')->and($hasWork())->toBeTrue();

        ($this->inbox)($this->nobody)->assertOk()->assertDontSee('why me?');
        ($this->inbox)($this->connected, ['question' => $question->ulid])->assertHasErrors(['No waiting question']);
        ($this->inbox)($aiku)->assertOk()->assertSee(['why me?', $question->ulid, $this->nobody->username]);
        ($this->inbox)($aiku, ['question' => $question->ulid])->assertOk()->assertSee('You now get the e-invoice alerts');

        ($this->inbox)($aiku, ['question' => $thanks->ulid, 'skip' => true])->assertOk()->assertSee('skipped');
        ($this->inbox)($aiku, ['question' => $question->ulid, 'answer' => 'Because you can fix them. I raised HELP-1 for Raul.'])->assertOk();

        $answer = $question->fresh()->answer;
        expect($thanks->fresh()->status)->toBe('skipped')
            ->and($question->fresh()->status)->toBe('answered')
            ->and($answer->staff_conversation_id)->toBe($direct->id)
            ->and($answer->user_id)->toBe($this->bot->id)
            ->and($hasWork())->toBeFalse();
        Http::assertNothingSent();
    });

    test('aiku saves the run of a routine without start_run when it starts it, and the run closes it with its tokens', function () {
        $aiku  = User::where('group_id', $this->user->group_id)->where('username', 'aiku')->first()
            ?? User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'username' => 'aiku', 'is_bot' => true, 'status' => true]);
        $group = $this->user->group;
        \App\Models\Chat\ClaudeRoutine::create(['group_id' => $group->id, 'job' => 'aiku_chat', 'account' => 'dev@ · Ultra', 'trigger_id' => 'trig_aiku_chat_runs', 'api_key' => 'sk-ant-test', 'api_key_set_at' => now(), 'is_on' => true]);
        ($this->ask)($this->nobody, 'why me?', ($this->directOf)($this->nobody));
        Http::fake(['api.anthropic.com/*' => Http::response(['claude_code_session_url' => 'https://claude.ai/code/session_test'])]);

        \App\Actions\Chat\ClaudeRoutine\StartClaudeRoutines::run();
        $text = (string) collect(Http::recorded(fn (HttpRequest $request) => str_contains($request->url(), 'trig_aiku_chat_runs')))->sole()[0]['text'];
        $run  = \App\Models\Chat\ChatAiRun::where('kind', 'aiku_chat')->sole();
        expect($run->account)->toBe('dev@ · Ultra')
            ->and($run->finished_at)->toBeNull()
            ->and($text)->toContain("run $run->id")->toContain('json.dumps')->toContain("finish_run=$run->id");

        $tokens = [['by' => 'main', 'model' => 'claude-sonnet-5-5', 'transcripts' => 1, 'input' => 1, 'cache_write_5m' => 2, 'cache_write_1h' => 3, 'cache_read' => 4, 'output' => 5]];
        ($this->inbox)($this->nobody, ['finish_run' => $run->id, 'results' => 1, 'tokens' => $tokens])->assertOk()->assertDontSee('finish_run');
        expect($run->fresh()->finished_at)->toBeNull();
        ($this->inbox)($aiku, ['finish_run' => $run->id, 'results' => 1, 'tokens' => $tokens])->assertOk()->assertSee('"tokens_saved":true');
        ($this->inbox)($aiku, ['finish_run' => $run->id, 'results' => 1])->assertHasErrors(['No open run']);
        expect($run->fresh()->finished_at)->not->toBeNull()
            ->and($run->fresh()->counts)->toBe(['answered' => ['verba' => 1]])
            ->and($run->fresh()->tokens)->toEqual($tokens);

        $emails = \App\Models\Chat\ChatAiRun::create(['group_id' => $group->id, 'kind' => 'fulfilment_order_emails', 'account' => 'dev@ · Ultra', 'started_at' => now(), 'last_activity_at' => now()]);
        \App\Mcp\Servers\AikuServer::actingAs($this->user)->tool(\App\Mcp\Tools\FulfilmentOrderEmailTool::class, ['finish_run' => $run->id, 'results' => 0])->assertHasErrors(['No open run']);
        \App\Mcp\Servers\AikuServer::actingAs($this->user)->tool(\App\Mcp\Tools\FulfilmentOrderEmailTool::class, ['finish_run' => $emails->id, 'results' => 0])->assertOk()->assertSee('"tokens_saved":false');
        expect($emails->fresh()->found_nothing)->toBeTrue();

        $stats = collect(\App\Actions\Chat\ClaudeRoutine\GetClaudeRunStats::run($group)['rows'])->keyBy('job');
        expect($stats['aiku_chat'])->toMatchArray(['runs' => 1, 'results' => 1, 'counted_runs' => 1])
            ->and($stats['fulfilment_order_emails'])->toMatchArray(['runs' => 1, 'no_result' => 1, 'counted_runs' => 0]);
    });

    test('only what a person sends themselves raises a question, never a task line, an MCP send or an answer', function () {
        $before = \App\Models\Chat\VerbaQuestion::count();
        \App\Actions\Chat\Staff\SendStaffMessage::run($this->desk, $this->connected, ['body' => 'task line for @Aiku']);
        $send = ['conversation' => $this->desk->ulid, 'text' => 'sent by my assistant, @Aiku'];
        actingAs($this->connected);
        $token = json_decode((string) app(\App\Mcp\Tools\VerbaSendTool::class)->handle(new Laravel\Mcp\Request($send))->content(), true)['confirm_token'];
        \App\Mcp\Servers\AikuServer::actingAs($this->connected)->tool(\App\Mcp\Tools\VerbaSendTool::class, [...$send, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'])->assertOk();
        expect($this->desk->messages()->where('body', 'sent by my assistant, @Aiku')->exists())->toBeTrue()
            ->and(\App\Models\Chat\VerbaQuestion::count())->toBe($before);

        $question = ($this->ask)($this->connected);
        ($this->inbox)($this->connected, ['question' => $question->ulid, 'answer' => 'Ask @Aiku or @'.$this->nobody->username.' about 3 <5'])->assertOk();

        expect(\App\Models\Chat\VerbaQuestion::count())->toBe($before + 1)
            ->and($question->fresh()->answer->mentions)->toBe([])
            ->and($question->fresh()->answer->body)->toContain('about 3 <5');
    });

    test('a question sent from the mobile app is raised too', function () {
        Config::set('app.mobile_app_keys', ['mobile-test-key']);
        \Laravel\Sanctum\Sanctum::actingAs($this->connected, ['mobile']);
        $this->postJson(route('grp.api.mobile.chat.messages.store', $this->desk->ulid), ['body' => 'From my phone, @Aiku'], ['X-Aiku-App-Key' => 'mobile-test-key'])->assertSuccessful();

        $message = $this->desk->messages()->where('body', 'From my phone, @Aiku')->sole();
        expect($message->question->route)->toBe('own_assistant');
    });

    test('the inbox holds only the own questions, the answer is private first, posted once and shared only by the asker', function () {
        $question = ($this->ask)($this->connected, 'private words @Aiku');

        ($this->inbox)($this->connected)->assertOk()->assertSee([$question->ulid, 'private words']);
        ($this->inbox)($this->apiPerson)->assertOk()->assertDontSee([$question->ulid, 'private words']);
        ($this->inbox)($this->user, ['question' => $question->ulid])->assertHasErrors(['No waiting question']);
        ($this->inbox)($this->apiPerson, ['question' => $question->ulid, 'answer' => 'mine now'])->assertHasErrors(['No waiting question']);
        ($this->inbox)($this->connected, ['question' => $question->ulid])->assertOk()->assertSee('is_question');
        ($this->inbox)($this->connected, ['question' => $question->ulid, 'answer' => 'It left today'])->assertOk();
        ($this->inbox)($this->connected, ['question' => $question->ulid, 'answer' => 'again'])->assertHasErrors(['No waiting question']);

        $question->refresh();
        expect($question->status)->toBe('answered')
            ->and($question->is_private_answer)->toBeTrue()
            ->and($question->opened_at)->not->toBeNull()
            ->and($question->answer->staff_conversation_id)->toBe(($this->directOf)($this->connected)->id)
            ->and($this->desk->messages()->where('body', 'It left today')->exists())->toBeFalse();

        $shown = fn (\App\Models\Chat\StaffMessage $message) => (new \App\Http\Resources\Chat\StaffMessageResource($message))->resolve()['assistant'];
        expect($shown($question->answer))->toBe(['of' => $this->connected->chatName(), 'agent' => null, 'share' => $question->ulid]);

        actingAs($this->apiPerson)->postJson(route('grp.chat.staff.questions.share', $question->ulid))->assertForbidden();
        actingAs($this->connected)->postJson(route('grp.chat.staff.questions.share', $question->ulid))->assertOk()->assertJson(['shared' => true]);
        actingAs($this->connected)->postJson(route('grp.chat.staff.questions.share', $question->ulid))->assertOk()->assertJson(['shared' => false]);

        $shared = $this->desk->messages()->where('body', 'It left today')->sole();
        expect($shared->parent_id)->toBe($question->staff_message_id)
            ->and($shown($shared))->toBe(['of' => $this->connected->chatName(), 'agent' => null, 'share' => null]);
    });

    test('the API answers once in the thread, asks for zero retention, and counts its cost', function () {
        Http::fake(['openrouter.ai/*' => Http::response(($this->says)('Hello'))]);
        $question = ($this->ask)($this->apiPerson);
        ($this->runApi)($question);
        ($this->runApi)($question);

        $question->refresh();
        expect($question->status)->toBe('answered')
            ->and($question->is_private_answer)->toBeFalse()
            ->and($question->answer->parent_id)->toBe($question->staff_message_id)
            ->and($question->answer->user_id)->toBe($this->bot->id)
            ->and($question->cost)->toBe(0.02)
            ->and($question->model_calls)->toBe(1);
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request) => $request['provider'] == ['only' => ['amazon-bedrock'], 'allow_fallbacks' => false, 'zdr' => true, 'data_collection' => 'deny']
            && str_contains($request['messages'][1]['content'], 'Is it late'));
    });

    test('look-ups run as the asker, and an answer others could not look up goes to the asker alone', function () {
        $warehouse = ['warehouse' => $this->warehouse->slug, 'query' => 'x'];
        setPermissionsTeamId($this->user->group_id);
        $this->apiPerson->givePermissionTo(\App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum::getPermissionName('stocks.view', $this->warehouse));
        \App\Actions\SysAdmin\CleanUserCaches::make()->clearPermissionsCache($this->apiPerson);

        $lookup   = fn (User $user) => \App\Actions\Chat\Staff\Assistant\RunVerbaLookup::run($user, 'stock-levels-tool', $warehouse);
        $resolver = app('auth')->userResolver();
        expect($lookup($this->apiPerson))->toContain('"results"')
            ->and($lookup($this->nobody))->not->toContain('"results"')
            ->and(app('auth')->userResolver())->toBe($resolver)
            ->and(array_keys(\App\Actions\Chat\Staff\Assistant\RunVerbaLookup::toolsFor($this->nobody)))->not->toContain('tickets-tool');

        Http::fake(['openrouter.ai/*' => Http::sequence()->push(($this->calls)('stock-levels-tool', $warehouse))->push(($this->says)('Plenty in stock'))]);
        $question = ($this->ask)($this->apiPerson);
        ($this->runApi)($question);

        $question->refresh();
        expect($question->is_private_answer)->toBeTrue()
            ->and($question->tools)->toBe(['stock-levels-tool' => 1])
            ->and($question->answer->staff_conversation_id)->toBe(($this->directOf)($this->apiPerson)->id)
            ->and($this->desk->messages()->where('body', 'Plenty in stock')->exists())->toBeFalse()
            ->and((new \App\Http\Resources\Chat\StaffMessageResource($question->answer))->resolve()['assistant'])->toBe(['of' => null, 'agent' => null, 'share' => null])
            ->and($question->answer->language_id)->toBe($this->apiPerson->language_id);
        actingAs($this->apiPerson)->postJson(route('grp.chat.staff.questions.share', $question->ulid))->assertOk()->assertJson(['shared' => false]);
        expect($this->desk->messages()->where('body', 'Plenty in stock')->exists())->toBeFalse();

        $lookups = array_fill(0, 9, ['id' => 'c', 'type' => 'function', 'function' => ['name' => 'stock-levels-tool', 'arguments' => json_encode($warehouse)]]);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['openrouter.ai/*' => Http::sequence()->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => $lookups]]], 'usage' => ['cost' => 0.01]])->push(($this->says)('Enough'))]);
        $many = ($this->ask)($this->apiPerson);
        ($this->runApi)($many);
        expect($many->fresh()->tools)->toBe(['stock-levels-tool' => 4]);
    });

    test('a spending limit refuses politely without calling the model, for the person and for everyone', function () {
        Http::fake();
        $first = ($this->ask)($this->apiPerson);
        $first->update(['status' => 'answered', 'cost' => 1]);
        $second = ($this->ask)($this->apiPerson);
        ($this->runApi)($second);
        expect($second->fresh()->status)->toBe('limited')
            ->and($second->fresh()->failure)->toBe('person')
            ->and($second->fresh()->answer->body)->toContain('tomorrow');

        $first->update(['user_id' => $this->nobody->id, 'cost' => 10]);
        $third = ($this->ask)($this->apiPerson);
        ($this->runApi)($third);
        expect($third->fresh()->failure)->toBe('everyone');
        Http::assertNothingSent();
        $first->update(['cost' => 0]);
    });

    test('a failure says so plainly, and without a zero retention provider nothing is sent', function () {
        Http::fake(['openrouter.ai/*' => Http::response('no', 500)]);
        $question = ($this->ask)($this->apiPerson);
        ($this->runApi)($question);
        expect($question->fresh()->status)->toBe('failed')
            ->and($question->fresh()->answer->body)->toContain('could not answer');

        Config::set('services.openrouter.api_key', null);
        $unsent = ($this->ask)($this->apiPerson);
        ($this->runApi)($unsent);
        expect($unsent->fresh()->status)->toBe('failed');
        Http::assertSentCount(1);

        $killed = ($this->ask)($this->apiPerson);
        $killed->update(['status' => 'working']);
        \App\Actions\Chat\Staff\Assistant\AnswerVerbaQuestionWithApi::make()->jobFailed(new RuntimeException('timeout'), $killed);
        expect($killed->fresh()->failure)->toBe('stopped');
    });

    test('the routine starts once, only for the one person of the trial, with the id alone, and a failed start leaves the question waiting', function () {
        $start = fn (\App\Models\Chat\VerbaQuestion $question) => \App\Actions\Chat\Staff\Assistant\StartVerbaRoutine::make()->handle($question->fresh());
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\Assistant\AnswerVerbaQuestionWithApi::class, \App\Actions\Chat\Staff\Assistant\StartVerbaRoutine::class);
        $question = ($this->ask)($this->connected, 'hidden words @Aiku');

        Http::fake(['api.anthropic.com/*' => Http::sequence()->push('no', 503)->push(['type' => 'routine_fire'])]);
        expect($start($question))->toBeFalse();
        Config::set('services.verba_assistant.routine', ['username' => $this->apiPerson->username, 'id' => 'trig_test', 'token' => 'routine-key']);
        expect($start($question))->toBeFalse();
        Http::assertNothingSent();

        Config::set('services.verba_assistant.routine.username', $this->connected->username);
        expect($start($question))->toBeFalse()
            ->and($question->fresh()->status)->toBe('waiting')
            ->and($question->fresh()->routine_started_at)->toBeNull()
            ->and($start($question))->toBeTrue()
            ->and($start($question))->toBeFalse()
            ->and($question->fresh()->status)->toBe('waiting');
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.anthropic.com/v1/claude_code/routines/trig_test/fire'
            && $request->hasHeader('Authorization', 'Bearer routine-key')
            && $request->data() === ['text' => 'Verba question '.$question->ulid]);
    });

    test('the address of the routine has only tools marked read-only and the one that answers', function () {
        expect(\App\Mcp\Servers\VerbaRoutineServer::isAllowed(\App\Mcp\Tools\VerbaQuestionsTool::class))->toBeTrue()
            ->and(\App\Mcp\Servers\VerbaRoutineServer::isAllowed(\App\Mcp\Tools\StockLevelsTool::class))->toBeTrue()
            ->and(\App\Mcp\Servers\VerbaRoutineServer::isAllowed(\App\Mcp\Tools\VerbaSendTool::class))->toBeFalse()
            ->and(\App\Mcp\Servers\VerbaRoutineServer::isAllowed(\App\Mcp\Tools\SupplierPurchaseOrderTool::class))->toBeFalse()
            ->and(\App\Mcp\Servers\VerbaRoutineServer::isAllowed(\App\Mcp\Tools\TicketWriteTool::class))->toBeFalse();

        $tools  = (new ReflectionClass(\App\Mcp\Servers\AikuServer::class))->getDefaultProperties()['tools'];
        $opaque = ['change_id', 'revert_id', 'upload_id', 'chat_id', 'match_id'];
        foreach ($tools as $tool) {
            $isMarked = (new ReflectionClass($tool))->getAttributes(\Laravel\Mcp\Server\Tools\Annotations\IsReadOnly::class) !== [];
            expect(\App\Mcp\Servers\VerbaRoutineServer::isAllowed($tool))->toBe($isMarked || $tool === \App\Mcp\Tools\VerbaQuestionsTool::class);

            $arguments = array_keys((array) (app($tool)->toArray()['inputSchema']['properties'] ?? []));
            if (!$isMarked && array_diff(array_intersect($arguments, $opaque), \App\Mcp\Servers\VerbaRoutineServer::REFUSED_ARGUMENTS[$tool] ?? [])) {
                expect(\App\Mcp\Servers\VerbaRoutineServer::LEFT_OUT)->toContain($tool);
            }
        }
        foreach (\App\Mcp\Servers\VerbaRoutineServer::LEFT_OUT as $tool) {
            expect(\App\Mcp\Servers\VerbaRoutineServer::toolNamed(app($tool)->name()))->toBeNull();
        }

        \App\Mcp\Servers\VerbaRoutineServer::actingAs($this->connected)->tool(\App\Mcp\Tools\VerbaSendTool::class, ['to' => $this->connected->username, 'text' => 'Here it is', 'upload_id' => 'any'])
            ->assertHasErrors(['A file cannot be sent from here']);

        $question = ($this->ask)($this->connected);
        \App\Mcp\Servers\VerbaRoutineServer::actingAs($this->connected)->tool(\App\Mcp\Tools\VerbaQuestionsTool::class, ['question' => $question->ulid, 'answer' => 'From the routine'])->assertOk();
        expect($question->fresh()->status)->toBe('answered');
    });

    test('a change asked for by the routine runs only after the own yes of its person, once, exactly as shown, and its details are then deleted', function () {
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\Assistant\ExpireVerbaApproval::class);
        Config::set('services.verba_assistant.routine', ['username' => $this->connected->username, 'id' => 'trig_test', 'token' => 'routine-key']);
        $routine  = fn (string $tool, array $arguments, ?User $as = null) => \App\Mcp\Servers\VerbaRoutineServer::actingAs($as ?? $this->connected)->tool($tool, $arguments);
        $approval = fn () => \App\Models\Chat\VerbaApproval::where('user_id', $this->connected->id)->latest('id')->first();
        $decide   = fn (User $as, \App\Models\Chat\VerbaApproval $on, bool $approve) => actingAs($as)->postJson(route('grp.chat.staff.approvals.decide', $on->ulid), ['approve' => $approve]);
        $sent     = fn () => $this->desk->messages()->where('body', 'Pallet *ready*')->count();
        $send     = ['conversation' => $this->desk->ulid, 'text' => 'Pallet *ready*'];

        actingAs($this->connected);
        $token = json_decode((string) app(\App\Mcp\Tools\VerbaSendTool::class)->handle(new Laravel\Mcp\Request($send))->content(), true)['confirm_token'];
        $routine(\App\Mcp\Tools\VerbaSendTool::class, $send)->assertOk()->assertSee('confirm_token');
        expect($approval())->toBeNull();

        $confirmed = [...$send, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'];
        $routine(\App\Mcp\Tools\VerbaSendTool::class, $confirmed, $this->apiPerson)->assertHasErrors(['not possible here']);
        $routine(\App\Mcp\Tools\VerbaSendTool::class, $confirmed)->assertOk()->assertSee('Nothing was changed');

        $first = $approval();
        $raw   = DB::table('verba_approvals')->where('id', $first->id)->value('arguments');
        $card  = function (\App\Models\Chat\VerbaApproval $of, User $viewer) {
            actingAs($viewer);
            request()->setUserResolver(fn () => $viewer);

            return (new \App\Http\Resources\Chat\StaffMessageResource($of->message->fresh()))->resolve(request())['approval'];
        };
        expect($sent())->toBe(0)
            ->and($raw)->not->toContain('Pallet')
            ->and($first->message->body)->not->toContain('Pallet')
            ->and($card($first, $this->connected)['details'])->toContain('Pallet *ready*', $this->desk->name)->not->toContain($token)
            ->and($card($first, $this->apiPerson))->toBeNull();

        auth()->forgetGuards();
        request()->setUserResolver(fn () => null);
        $broadcast = new \App\Events\StaffMessageSent($first->message->fresh(), 'staff-message-translated');
        expect(collect($broadcast->broadcastOn())->map(fn ($channel) => $channel->name)->all())->each->toBeIn(['private-grp.personal.'.$this->connected->id, 'private-grp.personal.'.$this->bot->id])
            ->and($broadcast->broadcastWith()['approval']['details'])->toContain('Pallet *ready*');

        $decide($this->apiPerson, $first, true)->assertForbidden();
        $decide($this->user, $first, true)->assertForbidden();
        expect($sent())->toBe(0);
        $decide($this->connected, $first, true)->assertOk()->assertJson(['status' => 'approved']);
        $decide($this->connected, $first, true)->assertOk();
        expect($sent())->toBe(1)
            ->and($first->fresh()->arguments)->toBeNull()
            ->and($card($first, $this->connected)['details'])->toBeNull()
            ->and(\App\Models\SysAdmin\McpRequest::where('user_id', $this->connected->id)->where('tool', 'verba-send-tool')->latest('id')->first()->arguments)->not->toHaveKey('text');

        $muted = fn () => $this->desk->participants()->where('users.id', $this->connected->id)->first()->pivot->muted_at;
        $task  = fn () => $routine(\App\Mcp\Tools\StaffTaskWriteTool::class, ['subject' => 'Count A-1', 'assignee' => $this->nobody->username])->assertOk();
        $tasks = \App\Models\Tasks\StaffTask::count();
        $task();
        $declined = $approval();
        $decide($this->connected, $declined, false)->assertJson(['status' => 'declined']);
        $task();
        $late = $approval();
        $this->travel(31)->minutes();
        $decide($this->connected, $late, true)->assertJson(['status' => 'pending']);
        \App\Actions\Chat\Staff\Assistant\ExpireVerbaApproval::make()->handle($late);
        expect(\App\Models\Tasks\StaffTask::count())->toBe($tasks)
            ->and($declined->fresh()->arguments)->toBeNull()
            ->and($late->fresh()->status)->toBe('expired')
            ->and($late->fresh()->arguments)->toBeNull()
            ->and($muted())->toBeNull();

        $task();
        $noLonger = $approval();
        $this->connected->update(['can_use_mcp' => false]);
        $decide($this->connected, $noLonger, true)->assertOk();
        expect(\App\Models\Tasks\StaffTask::count())->toBe($tasks);

        $this->connected->update(['can_use_mcp' => true]);
        $before = $approval()->id;
        $routine(\App\Mcp\Tools\StaffTaskWriteTool::class, ['subject' => str_repeat('long ', 1000)])->assertSee('too long');
        $routine(\App\Mcp\Tools\StaffTaskWriteTool::class, ['subject' => "hid\u{202E}den"])->assertSee('hidden characters');
        expect($approval()->id)->toBe($before);
    });

    test('verba-manage-tool changes Verba only after a preview of that change, and only where its user may', function () {
        $manage  = fn (array $arguments, ?User $as = null) => \App\Mcp\Servers\AikuServer::actingAs($as ?? $this->connected)->tool(\App\Mcp\Tools\VerbaManageTool::class, $arguments);
        $confirm = function (array $arguments) use ($manage) {
            actingAs($this->connected);
            $token = json_decode((string) app(\App\Mcp\Tools\VerbaManageTool::class)->handle(new Laravel\Mcp\Request($arguments))->content(), true)['confirm_token'];

            return $manage([...$arguments, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes']);
        };
        $outsider = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
        $in       = ['conversation' => $this->desk->ulid];
        $message  = \App\Actions\Chat\Staff\SendStaffMessage::run($this->desk, $this->apiPerson, ['body' => 'hidden words']);
        $mine     = fn () => $this->desk->participants()->where('users.id', $this->connected->id)->first()->pivot;

        $manage(['action' => 'members', ...$in])->assertOk()->assertSee($this->apiPerson->username);
        foreach ([['action' => 'members'], ['action' => 'mute'], ['action' => 'mark_read'], ['action' => 'react', 'message' => (string) $message->id, 'emoji' => '👍']] as $arguments) {
            $manage([...$arguments, ...$in], $outsider)->assertHasErrors(['No Verba conversation or V·Desk'])->assertDontSee('hidden words');
        }

        $mute = ['action' => 'mute', ...$in];
        $manage($mute)->assertOk()->assertSee('Nothing was changed');
        $manage([...$mute, 'confirm' => true, 'confirm_token' => 'made-up', 'request_text' => 'yes'])->assertHasErrors(['confirm_token is unknown']);
        expect($mine()->muted_at)->toBeNull();
        actingAs($this->connected);
        $token = json_decode((string) app(\App\Mcp\Tools\VerbaManageTool::class)->handle(new Laravel\Mcp\Request(['action' => 'mark_read', ...$in]))->content(), true)['confirm_token'];
        $manage([...$mute, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'])->assertHasErrors(['for another change']);
        expect($mine()->muted_at)->toBeNull();
        $token = json_decode((string) app(\App\Mcp\Tools\VerbaManageTool::class)->handle(new Laravel\Mcp\Request(['action' => 'follow', ...$in]))->content(), true)['confirm_token'];
        $manage(['action' => 'follow', ...$in, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'])->assertOk();
        $manage(['action' => 'follow', ...$in, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'])->assertHasErrors(['used']);
        $manage(['action' => 'schedule', ...$in, 'text' => 'Reply', 'reply_to' => $message->id, 'send_at' => now($this->connected->timezone_name)->addDay()->format('Y-m-d H:i')])->assertOk()->assertSee('hidden words');
        $confirm($mute)->assertOk();
        expect($mine()->muted_at)->not->toBeNull();

        $react = ['action' => 'react', ...$in, 'message' => (string) $message->id, 'emoji' => '👍'];
        $confirm($react)->assertOk();
        $confirm($react)->assertOk();
        expect($message->reactions()->count())->toBe(1);
        $elsewhere = \App\Actions\Chat\Staff\SendStaffMessage::run(($this->directOf)($outsider), $outsider, ['body' => 'other chat']);
        $manage([...$react, 'message' => (string) $elsewhere->id])->assertHasErrors(['not in this conversation'])->assertDontSee('other chat');

        $manage(['action' => 'create_private_v_desk', 'name' => 'Made by assistant', 'people' => [$this->nobody->username]])->assertHasErrors(['Only Verba admins']);
        $this->connected->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value, $this->connected->group));
        $confirm(['action' => 'create_private_v_desk', 'name' => 'Made by assistant', 'people' => [$this->nobody->username]])->assertOk();
        $made = \App\Models\Chat\StaffConversation::where('name', 'Made by assistant')->latest('id')->first();
        expect($made->participants()->pluck('users.id')->sort()->values()->all())->toBe(collect([$this->connected->id, $this->nobody->id])->sort()->values()->all());
        $manage(['action' => 'create_private_v_desk', 'name' => 'x', 'people' => ['no-such-person']])->assertHasErrors(['No active colleague']);

        $confirm(['action' => 'schedule', ...$in, 'text' => 'Later', 'send_at' => now($this->connected->timezone_name)->addDay()->format('Y-m-d H:i')])->assertOk();
        $schedule = \App\Models\Chat\StaffMessageSchedule::where('user_id', $this->connected->id)->latest('id')->first();
        $manage(['action' => 'scheduled'])->assertOk()->assertSee('Later');
        $manage(['action' => 'scheduled'], $this->apiPerson)->assertOk()->assertDontSee('Later');
        $manage(['action' => 'cancel_scheduled', 'schedule' => $schedule->id], $this->apiPerson)->assertHasErrors(['No scheduled message']);
        $confirm(['action' => 'cancel_scheduled', 'schedule' => $schedule->id])->assertOk();
        expect($schedule->fresh()->state)->toBe('cancelled');
        $manage(['action' => 'pin', ...$in, 'message' => (string) $message->id])->assertHasErrors(['only in public']);

        expect(array_keys(\App\Http\Middleware\LogMcpRequest::loggedArguments('verba-manage-tool', [...$react, 'text' => 'a', 'name' => 'b', 'link' => 'c', 'people' => [], 'request_text' => 'd'])))->toBe(['conversation']);
    });

    test('the analytics show own assistants next to the API, with what they cost and saved and never text', function () {
        $own = ($this->ask)($this->connected, 'secret words @Aiku');
        ($this->inbox)($this->connected, ['question' => $own->ulid]);
        \App\Models\SysAdmin\McpRequest::create(['group_id' => $this->user->group_id, 'user_id' => $this->connected->id, 'tool' => 'stock-levels-tool', 'arguments' => [], 'is_error' => false]);
        $this->travel(5)->seconds();
        ($this->inbox)($this->connected, ['question' => $own->ulid, 'answer' => 'secret answer']);
        $api = ($this->ask)($this->apiPerson);
        $api->update(['status' => 'answered', 'answered_at' => now(), 'cost' => 0.5, 'tools' => ['order-status-tool' => 2]]);

        $group = $this->user->group;
        \App\Models\Chat\VerbaQuestion::whereNotIn('id', [$own->id, $api->id])->update(['created_at' => now()->subYear()]);
        $report = \App\Actions\Chat\Staff\Assistant\GetVerbaAssistantReport::run($group, now()->subDay(), now()->addMinute(), 'day');
        $tools  = collect($report['tools'])->keyBy('name');

        expect($report['own_assistant'])->toMatchArray(['asked' => 1, 'answered' => 1, 'waiting' => 0, 'cost' => 0.0])
            ->and($report['api'])->toMatchArray(['asked' => 1, 'answered' => 1, 'cost' => 0.5])
            ->and($report['saved'])->toBe(0.5)
            ->and($report['saved_from_merlin'])->toBeFalse()
            ->and(array_sum($report['series']['own_assistant']))->toBe(1)
            ->and(collect($report['people'])->pluck('name')->all())->toContain($this->connected->contact_name ?: $this->connected->username)
            ->and($tools['stock-levels-tool']['own_assistant'])->toBe(1)
            ->and($tools['order-status-tool']['api'])->toBe(2)
            ->and(json_encode($report))->not->toContain('secret');

        $api->update(['cost' => 0]);
        $report = \App\Actions\Chat\Staff\Assistant\GetVerbaAssistantReport::run($group, now()->subDay(), now()->addMinute(), 'day');
        expect($report['saved'])->toBe(0.09)->and($report['saved_from_merlin'])->toBeTrue();
    });

    test('only group administrators switch paid answers on, and @Aiku is offered only to people it answers', function () {
        $offered = fn (User $user) => actingAs($user)->getJson(route('grp.chat.staff.conversations.index'))->assertOk()->json('data.0.can_ask_aiku');
        \App\Actions\Chat\Staff\SendStaffMessage::run($this->desk, $this->connected, ['body' => 'hello']);
        expect($offered($this->connected))->toBeTrue()
            ->and($offered($this->apiPerson))->toBeTrue()
            ->and($offered($this->nobody))->toBeFalse();

        actingAs($this->nobody)->patchJson(route('grp.models.user.update', $this->nobody->id), ['can_use_verba_ai' => true])->assertForbidden();
        expect($this->nobody->fresh()->can_use_verba_ai)->toBeFalse();

        $this->user->refresh();
        actingAs($this->user)->patchJson(route('grp.models.user.update', $this->nobody->id), ['can_use_verba_ai' => true])->assertSuccessful();
        expect($this->nobody->fresh()->can_use_verba_ai)->toBeTrue();
    });

    test('a mentioned Verba agent is answered by the agents routine: look-ups run as the asker, capped, and its account reaches nothing else', function () {
        fakeActionJobs(\App\Actions\Chat\Staff\TranslateStaffMessage::class, \App\Actions\Chat\Staff\Assistant\ExpireVerbaAgentQuestion::class);
        $group  = $this->user->group;
        $job    = \App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::VERBA_AGENTS;
        $handle = 'agent'.Str::lower(Str::random(8));
        $agent  = \App\Models\Chat\VerbaAgent::create(['group_id' => $group->id, 'handle' => $handle, 'name' => 'Stock helper', 'instructions' => 'Answer stock questions only.', 'is_on' => true]);
        \App\Models\Chat\ClaudeRoutine::where('group_id', $group->id)->where('job', $job)->delete();
        \App\Models\Chat\VerbaQuestion::waitingForAgents($group->id)->update(['status' => 'skipped']);

        expect(($this->ask)($this->nobody, 'How many do we have, @'.$handle.'?'))->toBeNull();

        \App\Models\Chat\ClaudeRoutine::create(['group_id' => $group->id, 'job' => $job, 'account' => 'agents '.$handle, 'trigger_id' => 'trig_'.$handle, 'api_key' => 'sk-ant-test', 'api_key_set_at' => now(), 'is_on' => true]);
        $hasWork = fn () => \App\Actions\Chat\ClaudeRoutine\HasClaudeRoutineWork::run($group, $job);
        expect($hasWork())->toBeFalse()
            ->and(($this->ask)($this->nobody, 'not for @'.$handle.'x'))->toBeNull();

        $question = ($this->ask)($this->nobody, 'How many do we have, @'.$handle.'?');
        expect($question->route)->toBe('agent')
            ->and($question->verba_agent_id)->toBe($agent->id)
            ->and($hasWork())->toBeTrue();

        $routine = User::where('username', \App\Models\Chat\VerbaAgent::ROUTINE_USERNAME)->first()
            ?? User::factory()->create(['group_id' => $group->id, 'language_id' => $this->user->language_id, 'username' => \App\Models\Chat\VerbaAgent::ROUTINE_USERNAME, 'is_bot' => true, 'status' => true, 'can_use_mcp' => true]);
        $tool = fn (User $as, array $arguments = []) => \App\Mcp\Servers\VerbaAgentServer::actingAs($as)->tool(\App\Mcp\Tools\VerbaAgentTool::class, $arguments);

        $refused = false;
        Http::fake(['api.anthropic.com/*' => function () use (&$refused) {
            return Http::response(['claude_code_session_url' => 'https://claude.ai/code/session_test'], $refused ? 429 : 200);
        }]);
        $fired = fn () => collect(Http::recorded(fn (HttpRequest $request) => str_contains($request->url(), 'trig_'.$handle)))->map(fn (array $pair) => (string) $pair[0]['text']);
        \App\Actions\Chat\ClaudeRoutine\StartClaudeRoutines::run();
        $code = $fired()->sole();
        $run  = \App\Models\Chat\ChatAiRun::findOrFail($question->fresh()->chat_ai_run_id);
        expect($run->kind)->toBe(\App\Enums\CRM\Livechat\ChatAiRunKindEnum::VERBA_AGENTS)
            ->and($run->account)->toBe('agents '.$handle)
            ->and($question->fresh()->routine_started_at)->not->toBeNull();
        $tool($routine, ['run' => $code])->assertOk()->assertSee(['before_you_answer', 'json.dumps']);
        expect(strlen($code))->toBe(\App\Actions\Chat\Staff\Assistant\ClaimVerbaAgentQuestion::CODE_LENGTH)
            ->and($question->fresh()->agent_run_hash)->toBe(hash('sha256', $code))
            ->and($question->fresh()->toArray())->not->toHaveKey('agent_run_hash')
            ->and($hasWork())->toBeFalse();

        $tool($this->connected, ['run' => $code])->assertHasErrors(['Only the Verba agents routine']);
        $tool($this->connected, ['run' => $code, 'lookup' => 'my-access-tool'])->assertHasErrors(['Only the Verba agents routine']);
        $tool($routine)->assertHasErrors(['run']);
        $tool($routine, ['run' => Str::random(48)])->assertHasErrors(['no waiting question']);
        $tool($routine, ['run' => $code])->assertOk()->assertSee(['Stock helper', 'Answer stock questions only.', 'How many do we have', 'my-access-tool', 'stock-levels-tool'])->assertDontSee('sql-query-tool');

        $other = ($this->ask)($this->connected, 'What about mine, @'.$handle.'?');
        $tool($routine, ['run' => $code])->assertOk()->assertDontSee('What about mine');

        actingAs($this->user);
        $tool($routine, ['run' => $code, 'lookup' => 'my-access-tool'])->assertOk()->assertSee($this->nobody->contact_name ?? $this->nobody->username);
        $tool($routine, ['run' => $code, 'lookup' => 'sql-query-tool', 'arguments' => ['sql' => 'select 1']])->assertHasErrors(['cannot use that look-up']);
        expect($question->fresh()->tools)->toBe(['my-access-tool' => 1])
            ->and($other->fresh()->tools)->toBe([]);

        $question->update(['tools' => ['my-access-tool' => \App\Mcp\Tools\VerbaAgentTool::MAX_LOOKUPS]]);
        $tool($routine, ['run' => $code, 'lookup' => 'my-access-tool'])->assertHasErrors(['No more look-ups']);

        $tokens = [['by' => 'main', 'model' => 'claude-opus-5-5', 'transcripts' => 1, 'input' => 1, 'cache_write_5m' => 2, 'cache_write_1h' => 3, 'cache_read' => 4, 'output' => 5]];
        $tool($routine, ['run' => $code, 'answer' => 'We have 5 in stock.', 'tokens' => $tokens])->assertOk();
        expect($run->fresh()->finished_at)->not->toBeNull()
            ->and($run->fresh()->counts)->toBe(['answered' => ['verba' => 1]])
            ->and($run->fresh()->tokens)->toEqual($tokens);
        $tool($routine, ['run' => $code, 'answer' => 'Again.'])->assertHasErrors(['no waiting question']);
        $tool($routine, ['run' => $code])->assertHasErrors(['no waiting question']);
        $tool($routine, ['run' => $code, 'lookup' => 'my-access-tool'])->assertHasErrors(['no waiting question']);
        $answer = $question->fresh()->answer;
        expect($question->fresh()->status)->toBe('answered')
            ->and($question->fresh()->is_private_answer)->toBeFalse()
            ->and($answer->staff_conversation_id)->toBe($this->desk->id)
            ->and($answer->parent_id)->toBe($question->staff_message_id)
            ->and($answer->body)->toBe('We have 5 in stock.')
            ->and((new \App\Http\Resources\Chat\StaffMessageResource($answer))->resolve()['assistant'])->toBe(['of' => null, 'agent' => 'Stock helper', 'share' => null])
            ->and((new \App\Http\Resources\Chat\StaffMessageResource($answer))->resolve())->toMatchArray(['user_name' => 'Stock helper', 'author_key' => 'agent:'.$agent->id])
            ->and($answer->authorName())->toBe('Stock helper')
            ->and(\App\Models\Chat\StaffMessage::where('user_id', $answer->user_id)->whereNull('verba_question_id')->first()?->authorName())->not->toBe('Stock helper')
            ->and($other->fresh()->status)->toBe('waiting')
            ->and($other->fresh()->opened_at)->toBeNull();

        actingAs($this->nobody)->postJson(route('grp.chat.staff.questions.share', $question->ulid))->assertSuccessful()->assertJson(['shared' => false]);

        $gone = ($this->ask)($this->nobody, 'Deleted before it was read, @'.$handle);
        $gone->message->delete();
        $left = ($this->ask)($this->apiPerson, 'Asked and then left, @'.$handle);
        $this->desk->participants()->updateExistingPivot($this->apiPerson->id, ['left_at' => now()]);
        $claim = fn () => \App\Actions\Chat\Staff\Assistant\ClaimVerbaAgentQuestion::run($group->id);
        $otherCode = $claim();
        expect($other->fresh()->agent_run_hash)->toBe(hash('sha256', $otherCode))
            ->and($claim())->toBeNull()
            ->and($gone->fresh()->status)->toBe('failed')
            ->and($left->fresh()->failure)->toBe('unreadable')
            ->and(\App\Http\Middleware\LogMcpRequest::loggedArguments('verba-agent-tool', ['run' => $otherCode, 'lookup' => 'my-access-tool', 'arguments' => ['a' => 1], 'answer' => 'x']))->toBe([]);

        \App\Models\Chat\ClaudeRoutine::where('group_id', $group->id)->where('job', $job)->update(['retry_after_at' => now()->addMinutes(5)]);
        expect(($this->ask)($this->nobody, 'While Claude refuses, @'.$handle))->toBeNull();
        \App\Models\Chat\ClaudeRoutine::where('group_id', $group->id)->where('job', $job)->update(['retry_after_at' => null]);
        $tool($routine, ['run' => $otherCode])->assertOk()->assertSee('What about mine')->assertDontSee('We have 5 in stock.');

        \App\Actions\Chat\Staff\Assistant\ClaimVerbaAgentQuestion::make()->release($otherCode);
        $tool($routine, ['run' => $otherCode])->assertHasErrors(['no waiting question']);
        expect($hasWork())->toBeTrue();

        \App\Models\Chat\ClaudeRoutine::where('group_id', $group->id)->where('job', $job)->update(['last_started_at' => null]);
        $refused = true;
        $runsBefore = \App\Models\Chat\ChatAiRun::where('kind', 'verba_agents')->count();
        \App\Actions\Chat\ClaudeRoutine\StartClaudeRoutines::run();
        expect($other->fresh()->agent_run_hash)->toBeNull()
            ->and($other->fresh()->chat_ai_run_id)->toBeNull()
            ->and(\App\Models\Chat\ChatAiRun::where('kind', 'verba_agents')->count())->toBe($runsBefore)
            ->and($hasWork())->toBeTrue();

        \App\Actions\Chat\Staff\Assistant\ExpireVerbaAgentQuestion::run($other);
        expect($other->fresh()->status)->toBe('failed')
            ->and($other->fresh()->failure)->toBe('timeout')
            ->and($hasWork())->toBeFalse();

        expect(($this->ask)($this->nobody, 'After Claude refused the start, @'.$handle))->toBeNull();
        \App\Models\Chat\ClaudeRoutine::where('group_id', $group->id)->where('job', $job)->update(['retry_after_at' => null]);
        $this->desk->update(['is_open' => true]);
        $open     = ($this->ask)($this->nobody, 'Asked where anyone may join, @'.$handle);
        $openCode = $claim();
        $tool($routine, ['run' => $openCode, 'answer' => 'Only for the asker.', 'tokens' => 'raw script output'])->assertOk();
        expect($open->fresh()->is_private_answer)->toBeTrue()
            ->and($open->fresh()->answer->staff_conversation_id)->toBe(($this->directOf)($this->nobody)->id)
            ->and($this->desk->messages()->where('body', 'Only for the asker.')->exists())->toBeFalse();
        actingAs($this->connected)->postJson(route('grp.chat.staff.questions.share', $open->ulid))->assertForbidden();
        actingAs($this->nobody)->postJson(route('grp.chat.staff.questions.share', $open->ulid))->assertSuccessful()->assertJson(['shared' => true]);
        expect($this->desk->messages()->where('body', 'Only for the asker.')->exists())->toBeTrue()
            ->and($this->desk->messages()->where('body', 'Only for the asker.')->first()->authorName())->toBe('Stock helper');

        expect(fn () => \App\Models\Chat\VerbaAgent::create(['group_id' => $group->id, 'handle' => 'Aiku2', 'name' => 'x']))->toThrow(InvalidArgumentException::class)
            ->and(fn () => \App\Models\Chat\VerbaAgent::create(['group_id' => $group->id, 'handle' => $this->nobody->username, 'name' => 'x']))->toThrow(InvalidArgumentException::class);

        $gate = fn (User $as, string $path) => rescue(
            fn () => (new \App\Http\Middleware\EnsureCanUseMcp())->handle(\Illuminate\Http\Request::create($path)->setUserResolver(fn () => $as), fn () => response('ok'))->getStatusCode(),
            fn (\Throwable $exception) => $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpException ? $exception->getStatusCode() : 500,
            false
        );
        expect($gate($routine, '/mcp/verba-agents'))->toBe(200)
            ->and($gate($routine, '/mcp/aiku'))->toBe(403)
            ->and($gate($routine, '/mcp/verba-routine'))->toBe(403)
            ->and($gate($this->connected, '/mcp/verba-agents'))->toBe(403)
            ->and($gate($this->connected, '/mcp/aiku'))->toBe(200);
    });

    test('the Verba agents page sets what each agent may look up and the V·Desks it answers in, for the routine manager only', function () {
        fakeActionJobs(\App\Actions\Chat\Staff\Assistant\ExpireVerbaAgentQuestion::class);
        $group   = $this->user->group;
        $job     = \App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::VERBA_AGENTS;
        $handle  = 'desk'.Str::lower(Str::random(8));
        $manager = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($group, array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();
        $manager->assignRole('help-desk-supervisor');
        $manager->pseudoJobPositions()->attach(\App\Models\HumanResources\JobPosition::where('group_id', $group->id)->where('code', 'gp-hd-m')->firstOrFail()->id, ['group_id' => $group->id, 'scopes' => []]);
        $manager->update(['mcp_sql_unrestricted' => true]);
        $other   = tap(\App\Actions\Chat\Staff\StoreStaffConversation::run($this->connected, ['user_ids' => [$this->apiPerson->id, $this->nobody->id]]))->update(['name' => 'Other '.Str::random(8)]);
        $save    = fn (User $as, array $data, ?\App\Models\Chat\VerbaAgent $agent = null) => actingAs($as)->from(route('grp.ai.verba_agents.index'))
            ->post($agent ? route('grp.ai.verba_agents.update', $agent) : route('grp.ai.verba_agents.store'), ['handle' => $handle, 'name' => 'Desk helper', 'instructions' => 'Stock only.', 'is_on' => true, 'lookups' => ['stock-levels-tool'], 'staff_conversation_ids' => [$this->desk->id], ...$data]);

        actingAs($this->nobody)->get(route('grp.ai.verba_agents.index'))->assertForbidden();
        $save($this->nobody, [])->assertForbidden();
        $save($manager, ['handle' => 'aikuhelp'])->assertSessionHasErrors('handle');
        $save($manager, ['lookups' => ['sql-query-tool']])->assertSessionHasErrors('lookups.0');
        $save($manager, ['staff_conversation_ids' => [($this->directOf)($this->nobody)->id]])->assertSessionHasErrors('staff_conversation_ids');

        $save($manager, ['handle' => Str::upper($handle)])->assertSessionHasNoErrors()->assertRedirect();
        $agent = \App\Models\Chat\VerbaAgent::where('group_id', $group->id)->where('handle', $handle)->sole();
        expect($agent->lookups)->toBe(['stock-levels-tool'])
            ->and($agent->staff_conversation_ids)->toBe([$this->desk->id])
            ->and(array_keys(\App\Actions\Chat\Staff\Assistant\RunVerbaLookup::toolsFor($this->nobody, $agent->lookups)))->toBe(['stock-levels-tool'])
            ->and(array_keys(\App\Actions\Chat\Staff\Assistant\RunVerbaLookup::toolsFor($this->nobody, [])))->toBe([]);
        $save($manager, ['handle' => $handle])->assertSessionHasErrors('handle');

        actingAs($manager)->get(route('grp.ai.verba_agents.index'))->assertSuccessful()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Ai/VerbaAgents')
                ->where('data.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['handle'] === $handle && $row['desks'] === [$this->desk->name] && $row['lookups'] === ['stock-levels-tool'])));

        \App\Models\Chat\ClaudeRoutine::where('group_id', $group->id)->where('job', $job)->delete();
        \App\Models\Chat\ClaudeRoutine::create(['group_id' => $group->id, 'job' => $job, 'account' => 'desks '.$handle, 'trigger_id' => 'trig_'.$handle, 'api_key' => 'sk-ant-test', 'api_key_set_at' => now(), 'is_on' => true]);
        expect(($this->ask)($this->nobody, 'How many, @'.$handle.'?', $other))->toBeNull()
            ->and(($this->ask)($this->nobody, 'How many, @'.$handle.'?')->verba_agent_id)->toBe($agent->id);

        $save($manager, ['name' => 'Desk helper 2', 'lookups' => [], 'staff_conversation_ids' => []], $agent)->assertSessionHasNoErrors();
        expect($agent->fresh()->name)->toBe('Desk helper 2')
            ->and($agent->fresh()->lookups)->toBe([])
            ->and($agent->fresh()->staff_conversation_ids)->toBeNull()
            ->and(($this->ask)($this->nobody, 'And now, @'.$handle.'?', $other)->verba_agent_id)->toBe($agent->id);

        \App\Models\Chat\ClaudeRoutine::where('group_id', $group->id)->where('job', $job)->delete();
    });
});

test('the login page takes the device off whoever was logged in on it last', function () {
    $endpoint = 'https://push.example.com/'.uniqid();
    $this->user->pushSubscriptions()->create(['endpoint' => $endpoint, 'public_key' => 'p', 'auth_token' => 'a']);
    $kept = $this->user->pushSubscriptions()->create(['endpoint' => $endpoint.'/other', 'public_key' => 'p', 'auth_token' => 'a']);

    $this->postJson(route('grp.login.release_push_device'))->assertUnprocessable();
    $this->postJson(route('grp.login.release_push_device'), ['endpoint' => $endpoint])->assertNoContent();

    expect($this->user->pushSubscriptions()->where('endpoint', $endpoint)->exists())->toBeFalse()
        ->and($kept->fresh())->not->toBeNull();
    $kept->delete();
});

test('Verba Desktop is the only Verba app: the browser is never offered Verba as a web app to install', function () {
    expect(file_get_contents(resource_path('views/app-grp.blade.php')))->not->toContain('verba.webmanifest');
});

test('an old Verba web app from Chrome is narrowed to /vx so it stops opening every Aiku link', function () {
    $manifest = json_decode(file_get_contents(public_path('verba.webmanifest')), true);

    expect($manifest['id'])->toBe('/vx')
        ->and($manifest['scope'])->toBe('/vx')
        ->and($manifest)->not->toHaveKey('launch_handler')
        ->and(file_get_contents(resource_path('js/Composables/useVerbaApp.ts')))->toContain('/verba.webmanifest');
});

test('People who left never lists the Aiku assistant and Archive chats refuses it, while a real leaver is listed and cleared, INI-753', function () {
    $admin = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
    $admin->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value, $this->user->group));
    $colleague = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
    $leaver    = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]);
    $assistant = \App\Actions\Tasks\GetAikuAssistant::run($this->user->group_id);

    $leaverChat    = \App\Actions\Chat\Staff\StoreStaffConversation::run($colleague, ['user_ids' => [$leaver->id]]);
    $assistantChat = \App\Actions\Chat\Staff\StoreStaffConversation::run($assistant, ['user_ids' => [$colleague->id]]);
    $leaver->update(['status' => false]);

    $listed = fn () => collect(actingAs($admin)->getJson(route('grp.chat.staff.leavers.index'))->assertSuccessful()->json('data'))->pluck('id');
    expect($listed())->toContain($leaver->id)->not->toContain($assistant->id)
        ->and($assistant->fresh()->status)->toBeFalse();

    actingAs($admin)->postJson(route('grp.chat.staff.leavers.archive', $assistant->id))->assertForbidden();
    expect($assistantChat->participants()->wherePivotNotNull('archived_at')->count())->toBe(0);

    actingAs($admin)->postJson(route('grp.chat.staff.leavers.archive', $leaver->id))->assertSuccessful()->assertJson(['direct_chats' => 1]);
    expect($leaverChat->participants()->wherePivotNull('archived_at')->count())->toBe(0)
        ->and($listed())->not->toContain($leaver->id);
});

test('Aiku knows the Verba desktop app is open only while it has been seen in the last twenty minutes, HELP-5335', function () {
    $open = fn () => \App\Actions\SysAdmin\User\UI\GetLoggedUser::run($this->user->fresh())['verba_desktop_open'];
    $device = fn (string $platform, \Illuminate\Support\Carbon $seenAt) => \App\Models\DevOps\StaffAppDevice::create([
        'user_id'       => $this->user->id,
        'group_id'      => $this->user->group_id,
        'app'           => 'verba',
        'platform'      => $platform,
        'device_key'    => (string) Str::uuid(),
        'first_seen_at' => $seenAt,
        'last_seen_at'  => $seenAt,
    ]);

    \App\Models\DevOps\StaffAppDevice::where('user_id', $this->user->id)->delete();
    expect($open())->toBeFalse();

    $device('android', now());
    $device('web_app', now());
    $device('windows', now()->subMinutes(30));
    expect($open())->toBeFalse();

    $device('windows', now()->subMinutes(5));
    expect($open())->toBeTrue();
});
