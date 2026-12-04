<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-10h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Api\Group\AuthorizeMobileBroadcastChannel;
use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Chat\Staff\StoreStaffConversation;
use App\Actions\Chat\Staff\TranslateStaffMessage;
use App\Events\StaffMessageSent;
use App\Models\Chat\SlackChannel;
use Illuminate\Support\Str;
use App\Models\SysAdmin\User;
use App\Notifications\VerbaPushNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

require_once __DIR__.'/../Support/MobileApiHelpers.php';
require_once __DIR__.'/../Support/ChatHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    [$this->organisation, $this->user, $this->shop] = createShop();
    $this->group   = $this->organisation->group;
    $this->me      = createMobileAppUser($this->group, ['language_id' => $this->user->language_id]);
    $this->other   = createMobileAppUser($this->group, ['language_id' => $this->user->language_id]);
    $this->headers = ['X-Aiku-App-Key' => 'mobile-test-key'];

    config(['app.mobile_app_keys' => ['mobile-test-key'], 'services.fcm.credentials' => null]);
    Event::fake([StaffMessageSent::class]);
    fakeActionJobs(TranslateStaffMessage::class, PushStaffMessage::class);
});

test('the staff app reads and writes Verba through the mobile API with the same answers as the web', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    SendStaffMessage::run($conversation, $this->other, ['body' => 'Are the diffusers in yet?']);
    Sanctum::actingAs($this->me, ['mobile']);

    getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.0.ulid', $conversation->ulid)
        ->assertJsonPath('data.0.unread_count', 1);

    getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', $conversation->ulid), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.0.body', 'Are the diffusers in yet?');

    postJson(route('grp.api.mobile.verba.staff.conversations.messages.store', $conversation->ulid), ['body' => 'Done, they are on bay 4'], $this->headers)
        ->assertSuccessful()
        ->assertJsonPath('data.body', 'Done, they are on bay 4');

    $reply = $conversation->messages()->where('body', 'Done, they are on bay 4')->sole();
    expect($reply->user_id)->toBe($this->me->id);

    postJson(route('grp.api.mobile.verba.staff.messages.reactions.toggle', $reply->id), ['emoji' => '👍'], $this->headers)->assertSuccessful();
    expect($reply->reactions()->count())->toBe(1);

    getJson(route('grp.api.mobile.verba.staff.people.show', $this->other->id), $this->headers)->assertOk();
});

test('Verba on the mobile API needs the app key and a mobile token, and keeps other people\'s chats closed', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->user->id]]);

    Sanctum::actingAs($this->me, ['mobile']);
    getJson(route('grp.api.mobile.verba.staff.conversations.index'))->assertNotFound();
    getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', $conversation->ulid), $this->headers)->assertForbidden();
    postJson(route('grp.api.mobile.verba.staff.conversations.messages.store', $conversation->ulid), ['body' => 'Not mine'], $this->headers)->assertForbidden();

    Sanctum::actingAs($this->me, ['other']);
    getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)->assertForbidden();
});

test('the /vx web routes and the mobile Verba routes are the same list', function () {
    $routes = collect(app('router')->getRoutes()->getRoutesByName());
    $web    = $routes->keys()->filter(fn (string $name) => str_starts_with($name, 'grp.chat.staff.'))->map(fn (string $name) => substr($name, strlen('grp.chat.staff.')));
    $mobile = $routes->keys()->filter(fn (string $name) => str_starts_with($name, 'grp.api.mobile.verba.staff.'))->map(fn (string $name) => substr($name, strlen('grp.api.mobile.verba.staff.')));

    expect($mobile->diff($web)->all())->toBe([])
        ->and($mobile->count())->toBeGreaterThan(100)
        ->and($mobile->contains('conversations.messages.store'))->toBeTrue()
        ->and($mobile->contains('index'))->toBeFalse()
        ->and($mobile->contains('slack.connect.start'))->toBeFalse();

    expect(parse_url(route('grp.api.mobile.verba.staff.messages.voice.show', 7), PHP_URL_PATH))->toBe('/app/api/mobile/verba/messages/7/voice')
        ->and(parse_url(route('grp.chat.staff.messages.voice.show', 7), PHP_URL_PATH))->toBe('/vx/messages/7/voice');
});

test('a video of any common format can be sent, and a file only named like a video cannot', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    Sanctum::actingAs($this->me, ['mobile']);
    $upload = function (string $name, string $content): \Illuminate\Http\UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'verba');
        file_put_contents($path, $content);

        return new \Illuminate\Http\UploadedFile($path, $name, null, null, true);
    };
    $mp4 = $upload('pallet.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64));
    $mov = $upload('bay 4.mov', "\x00\x00\x00\x14ftypqt  \x00\x00\x00\x00qt  ".str_repeat("\x00", 64));

    $response = $this->post(route('grp.api.mobile.verba.staff.conversations.messages.store', $conversation->ulid), ['attachments' => [$mp4, $mov]], $this->headers + ['Accept' => 'application/json']);

    $response->assertSuccessful()
        ->assertJsonPath('data.attachments.0.is_video', true)
        ->assertJsonPath('data.attachments.0.is_image', false)
        ->assertJsonPath('data.attachments.1.is_video', true)
        ->assertJsonPath('data.attachments.1.name', 'bay 4.mov');

    $fake = $upload('not-a-video.mp4', 'MZ this is a program');
    $this->post(route('grp.api.mobile.verba.staff.conversations.messages.store', $conversation->ulid), ['attachments' => [$fake]], $this->headers + ['Accept' => 'application/json'])
        ->assertUnprocessable();

    $pdf = \Illuminate\Http\UploadedFile::fake()->createWithContent('quote.pdf', "%PDF-1.4\n%%EOF\n");
    $this->post(route('grp.api.mobile.verba.staff.conversations.messages.store', $conversation->ulid), ['attachments' => [$pdf]], $this->headers + ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('data.attachments.0.is_video', false);
});

test('the staff app turns a message into a ticket and is told its reference', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $message      = SendStaffMessage::run($conversation, $this->other, ['body' => 'The label printer on bench 2 is jammed']);
    Sanctum::actingAs($this->me, ['mobile']);

    $response = postJson(route('grp.api.mobile.verba.staff.message-records.ticket.store', ['source' => 'verba', 'id' => $message->id]), ['subject' => 'Label printer, bench 2', 'confirm_copy' => true], $this->headers);

    $response->assertCreated()->assertJsonStructure(['reference']);
    expect(\App\Models\Helpers\Ticket::where('reference', $response->json('reference'))->value('subject'))->toBe('Label printer, bench 2');
});

test('the desktop app polishes a Verba draft privately through the mobile API, INI-649', function () {
    config()->set('services.openrouter.api_key', 'or-key');
    $reply = fn (array $json) => ['choices' => [['message' => ['content' => json_encode($json)]]]];
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake([
        'openrouter.ai/api/v1/chat/completions' => \Illuminate\Support\Facades\Http::sequence()
            ->push($reply(['text' => 'Can you send 12 boxes of SoapD-05?']))
            ->push($reply(['same_meaning' => true, 'same_language' => true, 'same_voice' => true])),
    ]);
    Sanctum::actingAs($this->me, ['mobile']);

    postJson(route('grp.api.mobile.verba.polish'), ['text' => 'can you send 12 box of SoapD-05', 'channel' => 'verba'], $this->headers)
        ->assertOk()
        ->assertExactJson(['status' => 'polished', 'text' => 'Can you send 12 boxes of SoapD-05?']);

    postJson(route('grp.api.mobile.verba.polish'), ['text' => 'hi', 'channel' => 'fax'], $this->headers)->assertUnprocessable();
    expect(\Illuminate\Support\Facades\Http::recorded()->every(fn (array $pair) => $pair[0]['provider']['zdr'] === true))->toBeTrue();
});

test('the desktop app raises a task from a Verba message the way the web dialog does, INI-649', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $message      = SendStaffMessage::run($conversation, $this->other, ['body' => 'Restock the diffusers on bay 4']);
    Sanctum::actingAs($this->me, ['mobile']);

    getJson(route('grp.api.mobile.verba.tasks.options'), $this->headers)
        ->assertOk()
        ->assertJsonStructure(['departments', 'my_departments', 'priorities' => [['value', 'label']], 'statuses' => [['value', 'label']]]);

    $response = postJson(route('grp.api.mobile.verba.tasks.store'), [
        'subject'           => 'Restock diffusers',
        'description'       => 'Restock the diffusers on bay 4',
        'assignee_id'       => $this->other->id,
        'subtasks'          => [['title' => 'Count bay 4', 'status' => 'todo']],
        'priority'          => 'normal',
        'source_message_id' => $message->id,
        'confirm_copy'      => 1,
    ], $this->headers);

    $response->assertCreated()
        ->assertJsonPath('data.subject', 'Restock diffusers')
        ->assertJsonPath('data.assignee.id', $this->other->id)
        ->assertJsonPath('data.requester.id', $this->me->id)
        ->assertJsonPath('data.subtasks.0.title', 'Count bay 4');

    $task = \App\Models\Tasks\StaffTask::where('reference', $response->json('data.reference'))->sole();
    expect($task->requester_id)->toBe($this->me->id)
        ->and($task->description)->toBe('Restock the diffusers on bay 4');
});

test('the desktop app finds a ticket to add a Verba message to, INI-649', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $message      = SendStaffMessage::run($conversation, $this->other, ['body' => 'The scale on bench 3 reads wrong']);
    Sanctum::actingAs($this->me, ['mobile']);
    $reference = postJson(route('grp.api.mobile.verba.staff.message-records.ticket.store', ['source' => 'verba', 'id' => $message->id]), ['subject' => 'Scale bench 3', 'confirm_copy' => true], $this->headers)
        ->assertCreated()->json('reference');

    getJson(route('grp.api.mobile.verba.tickets.search', ['search' => $reference]), $this->headers)
        ->assertOk()
        ->assertJsonPath('0.reference', $reference)
        ->assertJsonPath('0.subject', 'Scale bench 3')
        ->assertJsonStructure([['id', 'reference', 'subject', 'status_label', 'status_icon', 'type_icon']]);

    getJson(route('grp.api.mobile.verba.tickets.search'), $this->headers)->assertOk()->assertExactJson([]);
});

test('the Verba polish, task and ticket search endpoints need a mobile token, INI-649', function () {
    postJson(route('grp.api.mobile.verba.polish'), ['text' => 'hi', 'channel' => 'verba'], $this->headers)->assertUnauthorized();
    getJson(route('grp.api.mobile.verba.tasks.options'), $this->headers)->assertUnauthorized();
    postJson(route('grp.api.mobile.verba.tasks.store'), ['subject' => 'x', 'assignee_id' => $this->other->id], $this->headers)->assertUnauthorized();
    getJson(route('grp.api.mobile.verba.tickets.search', ['search' => 'x']), $this->headers)->assertUnauthorized();

    Sanctum::actingAs($this->me, ['other']);
    getJson(route('grp.api.mobile.verba.tasks.options'), $this->headers)->assertForbidden();
});

test('the staff app shows and saves only the Verba choices, which follow the account', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $password     = $this->me->fresh()->password;

    getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.user_id', $this->me->id)
        ->assertJsonPath('data.wallpaper.stored.style', 'rows')
        ->assertJsonPath('data.starred', []);

    patchJson(route('grp.api.mobile.verba.settings.update'), [
        'desk_starred'        => ['dm-'.$conversation->ulid],
        'chat_wallpaper'      => ['style' => 'bubbles', 'own_side' => 'right', 'bubble_colour' => '#dcfce7'],
        'chat_push'           => ['group' => false],
        'verba_polish_button' => 'polish',
        'password'            => 'not-from-here',
    ], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.starred', ['dm-'.$conversation->ulid])
        ->assertJsonPath('data.wallpaper.stored.style', 'bubbles')
        ->assertJsonPath('data.wallpaper.stored.own_side', 'right')
        ->assertJsonPath('data.wallpaper.stored.bubble_colour', '#dcfce7')
        ->assertJsonPath('data.chat_push.group', false)
        ->assertJsonPath('data.polish_button', 'polish');

    $me = $this->me->fresh();
    expect(Arr::get($me->settings, 'desk_starred'))->toBe(['dm-'.$conversation->ulid])
        ->and($me->password)->toBe($password)
        ->and(Hash::check('not-from-here', $me->password))->toBeFalse();

    patchJson(route('grp.api.mobile.verba.settings.update'), ['desk_starred' => ['nope']], $this->headers)->assertUnprocessable();
});

test('the staff app lists the V·Desks and opens a Slack channel only when the web would', function () {
    $suffix  = strtoupper(Str::random(6));
    $hidden  = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GHIDE$suffix", 'name' => "hush-$suffix", 'is_public' => false, 'is_private' => true, 'is_member' => true]);
    Sanctum::actingAs($this->me, ['mobile']);

    getJson(route('grp.api.mobile.verba.slack_desks.index'), $this->headers)
        ->assertOk()
        ->assertJsonStructure(['data' => ['slack_channels', 'slack_private_channels', 'slack_direct_channels', 'slack_live_channel', 'desk_starred']]);

    getJson(route('grp.api.mobile.verba.slack.messages.index', $hidden->id), $this->headers)->assertForbidden();
});

test('the staff app may listen to the Slack V·Desk and Slack direct channels', function () {
    $matches = fn (string $channel) => preg_match(AuthorizeMobileBroadcastChannel::CHANNELS, $channel) === 1;

    expect($matches('private-grp.slack-direct.12'))->toBeTrue()
        ->and($matches('private-grp.slack.3'))->toBeTrue()
        ->and($matches('private-grp.slack.3.team.T0123ABC'))->toBeTrue()
        ->and($matches('private-grp.personal.12'))->toBeTrue()
        ->and($matches('private-grp.slack-direct.me'))->toBeFalse()
        ->and($matches('presence-grp.slack.3'))->toBeFalse();
});

test('a Verba message reaches the staff app on Android saying who wrote, never what', function () {
    Notification::fake();
    $this->me->fcmTokens()->create(['fcm_token' => 'verba-'.uniqid(), 'personal_access_token_id' => $this->me->createToken('phone')->accessToken->id]);
    $this->me->pushSubscriptions()->delete();
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $message      = SendStaffMessage::run($conversation, $this->other, ['body' => 'Secret words for my phone']);

    PushStaffMessage::make()->handle($message->id);

    Notification::assertSentTo($this->me, VerbaPushNotification::class, function (VerbaPushNotification $notification) use ($conversation, $message) {
        $fcm = $notification->toFcm($this->me);

        return $fcm['data']['type'] === 'verba'
            && $fcm['data']['conversation'] === $conversation->ulid
            && $fcm['data']['message_id'] === (string) $message->id
            && $fcm['data']['channel'] === VerbaPushNotification::MESSAGE_CHANNEL
            && !array_key_exists('notification', $fcm)
            && !str_contains(json_encode($fcm), 'Secret words');
    });
    Notification::assertNotSentTo($this->other, VerbaPushNotification::class);
});

test('a Verba call goes to the app as data only, so the app rings and takes the ring off itself', function () {
    $fcm = (new VerbaPushNotification('Priya is calling you', 'Tap to answer', 'staff-call-x', ['type' => 'verba_call', 'kind' => 'call', 'call_id' => 9], isCall: true, ttlSeconds: 30))
        ->toFcm(new User());

    expect($fcm)->not->toHaveKey('notification')
        ->and($fcm['data'])->toMatchArray(['type' => 'verba_call', 'kind' => 'call', 'call_id' => '9', 'title' => 'Priya is calling you', 'channel' => VerbaPushNotification::CALL_CHANNEL])
        ->and($fcm['android'])->toBe(['priority' => 'high', 'ttl' => '30s']);
});
