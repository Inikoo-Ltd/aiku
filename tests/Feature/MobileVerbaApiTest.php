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
    loadDBWithShop();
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

    $notMine = StoreStaffConversation::run($this->other, ['user_ids' => [$this->user->id]]);
    SendStaffMessage::run($conversation, $this->other, ['body' => 'Thanks']);
    expect(collect(getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)->json('data'))->firstWhere('ulid', $conversation->ulid)['unread_count'])->toBeGreaterThan(0);

    postJson(route('grp.api.mobile.verba.staff.conversations.read', $conversation->ulid), [], $this->headers)->assertSuccessful();

    $list = collect(getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)->assertOk()->json('data'));
    expect($list->firstWhere('ulid', $conversation->ulid)['unread_count'])->toBe(0)
        ->and($list->pluck('ulid'))->not->toContain($notMine->ulid);
});

test('the desktop catches up a saved chat with only the messages after the newest one it has, oldest first, without marking it read', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $first        = SendStaffMessage::run($conversation, $this->other, ['body' => 'First']);
    SendStaffMessage::run($conversation, $this->other, ['body' => 'Second']);
    SendStaffMessage::run($conversation, $this->other, ['body' => 'Third']);
    Sanctum::actingAs($this->me, ['mobile']);

    $newer = getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', [$conversation->ulid, 'after_id' => $first->id]), $this->headers)->assertOk()->json('data');

    expect(array_column($newer, 'body'))->toBe(['Second', 'Third'])
        ->and(getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)->json('data.0.unread_count'))->toBe(3);

    getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', [$conversation->ulid, 'after_id' => 'x']), $this->headers)->assertUnprocessable();
    expect(getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', [$conversation->ulid, 'after_id' => end($newer)['id']]), $this->headers)->json('data'))->toBe([]);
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

test('the staff app learns whether the person may create V·Desks, which only Verba admins do', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)->assertOk()->assertJsonPath('data.is_verba_admin', false);

    $this->me->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value, $this->group));
    Sanctum::actingAs($this->me->fresh(), ['mobile']);
    getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)->assertOk()->assertJsonPath('data.is_verba_admin', true);
});

test('the staff app shows and saves only the Verba choices, which follow the account', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $password     = $this->me->fresh()->password;

    getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.user_id', $this->me->id)
        ->assertJsonPath('data.timezone', $this->me->fresh()->timezone_name)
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

test('a V·Desk muted from the desk itself is kept per person, told to their other devices and stops counting its mentions', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\StaffChatCategoriesChanged::class]);
    Sanctum::actingAs($this->me, ['mobile']);

    patchJson(route('grp.api.mobile.verba.settings.update'), ['desk_muted' => [175, '175', 173]], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.muted_desks', [175, 173]);

    $me = $this->me->fresh();
    expect(Arr::get($me->settings, 'desk_muted'))->toBe([175, 173])
        ->and(\App\Actions\Chat\Staff\StaffUnreadNumber::mutedDeskIds($me))->toContain(175, 173);
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\StaffChatCategoriesChanged::class, fn ($event) => $event->broadcastWith()['muted'] === [175, 173]);

    patchJson(route('grp.api.mobile.verba.settings.update'), ['desk_muted' => []], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.muted_desks', []);
    patchJson(route('grp.api.mobile.verba.settings.update'), ['desk_muted' => ['slack-175']], $this->headers)->assertUnprocessable();
});

test('chat categories are saved per person for Verbs, V·Desks and V·Ops, cleaned up, told to their other devices and read back by the apps and the web', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\StaffChatCategoriesChanged::class]);
    Sanctum::actingAs($this->me, ['mobile']);
    $ulid  = strtoupper(\Illuminate\Support\Str::ulid());
    $other = strtoupper(\Illuminate\Support\Str::ulid());
    $many  = collect(range(1, 31))->map(fn (int $n) => ['id' => "ops{$n}", 'section' => 'ops', 'name' => "Ops {$n}"])->all();

    patchJson(route('grp.api.mobile.verba.settings.update'), [
        'chat_categories' => [
            ['id' => 'pic', 'section' => 'verbs', 'name' => '  PIC Ancient Wisdom  ', 'items' => ['dm-'.$ulid, 'dm-'.$ulid, 'dm-'.$other]],
            ['id' => 'internal', 'section' => 'verbs', 'name' => 'Internal AW', 'items' => ['dm-'.$other]],
            ['id' => 'clients', 'section' => 'desks', 'name' => 'AW Advantage clients', 'items' => ['slack-175', 'slack-173']],
            ['id' => 'pic', 'section' => 'desks', 'name' => 'Same id again', 'items' => []],
            ...$many,
        ],
    ], $this->headers)->assertOk();

    $categories = collect(getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)->assertOk()->json('data.categories'));
    expect($categories->take(3)->all())->toBe([
        ['id' => 'pic', 'section' => 'verbs', 'name' => 'PIC Ancient Wisdom', 'items' => ['dm-'.$ulid, 'dm-'.$other]],
        ['id' => 'internal', 'section' => 'verbs', 'name' => 'Internal AW', 'items' => []],
        ['id' => 'clients', 'section' => 'desks', 'name' => 'AW Advantage clients', 'items' => ['slack-175', 'slack-173']],
    ])->and($categories->where('section', 'ops')->count())->toBe(\App\Actions\UI\Profile\UpdateProfile::CHAT_CATEGORIES_PER_SECTION)
        ->and($categories->where('id', 'ops31')->isEmpty())->toBeTrue();
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\StaffChatCategoriesChanged::class, fn ($event) => $event->user->is($this->me) && $event->broadcastAs() === 'my-chat-lists'
        && collect($event->broadcastWith()['categories'])->pluck('id')->take(3)->all() === ['pic', 'internal', 'clients']);

    patchJson(route('grp.api.mobile.verba.settings.update'), ['chat_categories' => [['id' => 'x', 'section' => 'calls', 'name' => 'Nope']]], $this->headers)->assertUnprocessable();
    patchJson(route('grp.api.mobile.verba.settings.update'), ['chat_categories' => [['id' => 'x', 'section' => 'verbs', 'name' => 'Fine', 'items' => ['nope']]]], $this->headers)->assertUnprocessable();
    patchJson(route('grp.api.mobile.verba.settings.update'), ['chat_categories' => []], $this->headers)->assertOk();
    expect(getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)->json('data.categories'))->toBe([]);
});

test('the desktop app reads and saves the alert sounds, preview time, more room and send on drop the web offers', function () {
    $this->me->update(['settings' => array_merge($this->me->settings ?? [], ['alert_sounds' => ['whatsapp' => 'gong', 'email' => 'tap']])]);
    Sanctum::actingAs($this->me, ['mobile']);

    $settings = getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.chat_alert_sound', 'chime')
        ->assertJsonPath('data.colleague_alert_sound', 'silent')
        ->assertJsonPath('data.alert_preview_seconds', 6)
        ->assertJsonPath('data.verba_more_room', true)
        ->assertJsonPath('data.verba_send_on_drop', false)
        ->assertJsonPath('data.alert_sounds.0', ['key' => 'chime', 'label' => 'Chime'])
        ->json('data.alert_sounds');
    expect(array_column($settings, 'key'))->toBe(\App\Actions\UI\Profile\UpdateProfile::ALERT_SOUNDS);

    patchJson(route('grp.api.mobile.verba.settings.update'), [
        'chat_alert_sound'      => 'marimba',
        'colleague_alert_sound' => 'knock',
        'alert_preview_seconds' => 12,
        'verba_more_room'       => false,
        'verba_send_on_drop'    => true,
    ], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.chat_alert_sound', 'marimba')
        ->assertJsonPath('data.colleague_alert_sound', 'knock')
        ->assertJsonPath('data.alert_preview_seconds', 12)
        ->assertJsonPath('data.verba_more_room', false)
        ->assertJsonPath('data.verba_send_on_drop', true);

    $stored = $this->me->fresh()->settings;
    expect(Arr::get($stored, 'alert_sounds'))->toEqual(['chat' => 'marimba', 'colleague' => 'knock', 'whatsapp' => 'gong', 'email' => 'tap'])
        ->and(Arr::get($stored, 'alert_preview_seconds'))->toBe(12)
        ->and(Arr::get($stored, 'verba_more_room'))->toBeFalse()
        ->and(Arr::get($stored, 'verba_send_on_drop'))->toBeTrue();

    patchJson(route('grp.api.mobile.verba.settings.update'), ['chat_alert_sound' => 'foghorn'], $this->headers)->assertUnprocessable();
    patchJson(route('grp.api.mobile.verba.settings.update'), ['alert_preview_seconds' => 1], $this->headers)->assertUnprocessable();
    patchJson(route('grp.api.mobile.verba.settings.update'), ['alert_preview_seconds' => 31], $this->headers)->assertUnprocessable();
    expect(Arr::get($this->me->fresh()->settings, 'alert_sounds.chat'))->toBe('marimba');
});

test('the desktop app sets and clears status, do not disturb and quiet hours as the web status dialog does', function () {
    Event::fake([StaffMessageSent::class, \App\Events\StaffPresenceChanged::class]);
    Sanctum::actingAs($this->me, ['mobile']);

    patchJson(route('grp.api.mobile.verba.presence.update'), [
        'staff_status'  => ['emoji' => '🚚', 'text' => 'On the dock', 'until' => now()->addHour()->toIso8601String(), 'clear_after' => '60'],
        'focus_minutes' => 60,
        'quiet_hours'   => ['from' => '22:00', 'to' => '07:00'],
    ], $this->headers)
        ->assertOk()
        ->assertJsonStructure(['data' => ['focus_until', 'quiet_hours', 'staff_status' => ['emoji', 'text', 'until', 'clear_after'], 'row' => ['id']]])
        ->assertJsonPath('data.staff_status.clear_after', '60')
        ->assertJsonPath('data.staff_status.emoji', '🚚')
        ->assertJsonPath('data.staff_status.text', 'On the dock')
        ->assertJsonPath('data.quiet_hours.from', '22:00')
        ->assertJsonPath('data.quiet_hours.to', '07:00')
        ->assertJsonPath('data.row.id', $this->me->id);

    expect($this->me->fresh()->isFocusing())->toBeTrue();
    Event::assertDispatched(\App\Events\StaffPresenceChanged::class, fn ($event) => $event->user->id === $this->me->id);

    patchJson(route('grp.api.mobile.verba.presence.update'), ['focus_minutes' => -1], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.focus_until', \App\Actions\Chat\Staff\Presence\StaffPresence::UNTIL_TURNED_OFF)
        ->assertJsonPath('data.staff_status.text', 'On the dock');

    patchJson(route('grp.api.mobile.verba.presence.update'), ['staff_status' => null, 'focus_minutes' => 0, 'quiet_hours' => null], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.focus_until', null)
        ->assertJsonPath('data.quiet_hours', null)
        ->assertJsonPath('data.staff_status', null);

    expect($this->me->fresh()->isFocusing())->toBeFalse();

    patchJson(route('grp.api.mobile.verba.presence.update'), ['focus_minutes' => 15], $this->headers)->assertUnprocessable();
    patchJson(route('grp.api.mobile.verba.presence.update'), ['quiet_hours' => ['from' => '22:00', 'to' => '22:00']], $this->headers)->assertUnprocessable();
    patchJson(route('grp.api.mobile.verba.presence.update'), ['staff_status' => ['text' => str_repeat('a', 101)]], $this->headers)->assertUnprocessable();
    patchJson(route('grp.api.mobile.verba.presence.update'), ['staff_status' => ['text' => 'Away', 'clear_after' => 'forever']], $this->headers)->assertUnprocessable();
});

test('the desktop app joins a meeting link as staff and gets the same call, token and url as the web', function () {
    config(['services.livekit' => ['url' => 'ws://localhost:7880', 'api_key' => 'devkey', 'api_secret' => 'test-secret-that-is-long-enough-for-hs256']]);
    Event::fake([StaffMessageSent::class, \App\Events\StaffCallUpdated::class]);
    \Illuminate\Support\Facades\Http::fake(['localhost:7880/*' => \Illuminate\Support\Facades\Http::response([], 200)]);
    \Illuminate\Support\Facades\Http::preventStrayRequests();

    postJson(route('grp.api.mobile.verba.meetings.join', str_repeat('a', 24)), [], $this->headers)->assertUnauthorized();

    Sanctum::actingAs($this->other, ['mobile']);
    $code = postJson(route('grp.api.mobile.verba.staff.meetings.store'), ['title' => 'Dock catch-up'], $this->headers)->assertOk()->json('code');

    Sanctum::actingAs($this->me, ['mobile']);
    $joined = postJson(route('grp.api.mobile.verba.meetings.join', $code), [], $this->headers)
        ->assertOk()
        ->assertJsonStructure(['call' => ['ulid'], 'token', 'url'])
        ->assertJsonPath('url', 'ws://localhost:7880');

    $call = \App\Models\Chat\StaffCall::where('ulid', $joined->json('call.ulid'))->sole();
    $claims = \Firebase\JWT\JWT::decode($joined->json('token'), new \Firebase\JWT\Key('test-secret-that-is-long-enough-for-hs256', 'HS256'));
    expect($call->staff_meeting_id)->toBe(\App\Models\Chat\StaffMeeting::where('code', $code)->value('id'))
        ->and($claims->sub)->toBe((string) $this->me->id);

    Sanctum::actingAs($this->other, ['mobile']);
    expect(postJson(route('grp.api.mobile.verba.meetings.join', $code), [], $this->headers)->assertOk()->json('call.ulid'))->toBe($call->ulid);

    postJson(route('grp.api.mobile.verba.meetings.join', str_repeat('b', 24)), [], $this->headers)->assertNotFound();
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
        ->and($matches('private-grp.awa.stock_movement'))->toBeTrue()
        ->and($matches('private-grp.employee.7.clocking'))->toBeTrue()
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
            && $fcm['apns']['payload']['aps']['alert'] === ['title' => $fcm['data']['title'], 'body' => $fcm['data']['body']]
            && $fcm['apns']['payload']['aps']['badge'] === (int) $fcm['data']['unread']
            && !str_contains(json_encode($fcm), 'Secret words');
    });
    Notification::assertNotSentTo($this->other, VerbaPushNotification::class);
});

test('a Verba call goes to the app as data only, so the app rings and takes the ring off itself', function () {
    $fcm = (new VerbaPushNotification('Priya is calling you', 'Tap to answer', 'staff-call-x', ['type' => 'verba_call', 'kind' => 'call', 'call_id' => 9], isCall: true, ttlSeconds: 30))
        ->toFcm(new User());

    expect($fcm)->not->toHaveKey('notification')
        ->and($fcm['data'])->toMatchArray(['type' => 'verba_call', 'kind' => 'call', 'call_id' => '9', 'title' => 'Priya is calling you', 'channel' => VerbaPushNotification::CALL_CHANNEL])
        ->and($fcm['android'])->toBe(['priority' => 'high', 'ttl' => '30s'])
        ->and($fcm['apns']['payload']['aps'])->toHaveKeys(['alert', 'sound'])->not->toHaveKey('badge')
        ->and((new VerbaPushNotification('Priya', 'Call answered', 'staff-call-x', ['type' => 'verba_call', 'kind' => 'call_over'], isCall: true))->toFcm(new User()))->not->toHaveKey('apns');
});

test('search finds the person\'s words across every chat they are in, V·Ops chats included, and nothing past leaving or outside their chats', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    $third  = createMobileAppUser($this->group, ['language_id' => $this->user->language_id]);
    $direct = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $group  = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id, $third->id]]);
    $ops    = tap(StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id, $third->id]]))->update(['context_type' => 'Order', 'context_id' => 0, 'name' => 'SO-1234']);
    $theirs = StoreStaffConversation::run($this->other, ['user_ids' => [$third->id]]);

    $inDirect = $direct->messages()->create(['user_id' => $this->other->id, 'body' => 'The pallet is ready']);
    $mine     = $group->messages()->create(['user_id' => $this->me->id, 'body' => 'I moved the pallet']);
    $inOps    = $ops->messages()->create(['user_id' => $third->id, 'body' => 'Pallet for this order']);
    $theirs->messages()->create(['user_id' => $third->id, 'body' => 'Secret pallet talk']);

    $search = fn (array $query) => getJson(route('grp.api.mobile.verba.staff.search', $query), $this->headers)->assertOk()->json('items');

    $found = $search(['q' => 'pallet']);
    expect(array_column($found, 'message_id'))->toEqualCanonicalizing([$inDirect->id, $mine->id, $inOps->id])
        ->and(collect($found)->firstWhere('message_id', $inOps->id)['is_ops'])->toBeTrue()
        ->and(collect($found)->firstWhere('message_id', $inDirect->id)['is_direct'])->toBeTrue()
        ->and(collect($found)->firstWhere('message_id', $inOps->id)['conversation_ulid'])->toBe($ops->ulid);

    expect(array_column($search(['q' => 'pallet', 'from_me' => 1]), 'message_id'))->toBe([$mine->id])
        ->and(array_column($search(['q' => 'pallet', 'conversation' => $ops->ulid]), 'message_id'))->toBe([$inOps->id]);

    $group->participants()->updateExistingPivot($this->me->id, ['left_at' => $mine->created_at->subSecond()->format(\App\Models\Chat\StaffConversation::PRECISE_DATE_FORMAT)]);
    expect(array_column($search(['q' => 'pallet']), 'message_id'))->not->toContain($mine->id);

    getJson(route('grp.api.mobile.verba.staff.search', ['q' => 'p']), $this->headers)->assertUnprocessable();
});

test('search narrows by who wrote it, who it mentions, links and dates, and works with filters alone', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    $chat = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $old  = tap($chat->messages()->create(['user_id' => $this->other->id, 'body' => 'Old crate note']))->update(['created_at' => now()->subDays(10)]);
    $link = $chat->messages()->create(['user_id' => $this->other->id, 'body' => 'Crate photos at https://example.com/crate', 'mentions' => [$this->me->id]]);
    $mine = $chat->messages()->create(['user_id' => $this->me->id, 'body' => 'Crate is packed']);

    $ids = fn (array $query) => array_column(getJson(route('grp.api.mobile.verba.staff.search', $query), $this->headers)->assertOk()->json('items'), 'message_id');

    expect($ids(['q' => 'crate', 'from' => $this->other->id]))->toEqualCanonicalizing([$old->id, $link->id])
        ->and($ids(['q' => 'crate', 'mentions' => $this->me->id]))->toBe([$link->id])
        ->and($ids(['q' => 'crate', 'has_link' => 1]))->toBe([$link->id])
        ->and($ids(['q' => 'crate', 'before' => now()->subDays(5)->toDateString()]))->toBe([$old->id])
        ->and($ids(['q' => 'crate', 'after' => now()->subDays(5)->toDateString()]))->toEqualCanonicalizing([$link->id, $mine->id])
        ->and($ids(['from' => $this->me->id]))->toBe([$mine->id]);

    getJson(route('grp.api.mobile.verba.staff.search'), $this->headers)->assertUnprocessable();
});

test('Verba Desktop asks for an update, gets a short link and signature for a newer release, and nothing otherwise', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    \Illuminate\Support\Facades\Storage::fake(\App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    \Illuminate\Support\Facades\Storage::disk(\App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->buildTemporaryUrlsUsing(fn (string $path) => 'https://r2.example/'.$path.'?signed=1');
    \App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();

    $update = fn (string $current) => getJson(route('grp.api.mobile.verba.staff.desktop.update', ['target' => 'windows', 'arch' => 'x86_64', 'current' => $current]), $this->headers);
    $update('0.1.0')->assertNoContent();

    \Illuminate\Support\Facades\Storage::disk(\App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->put('verba-desktop/latest.json', json_encode([
        'version'   => '0.2.0',
        'notes'     => 'Smarter search',
        'pub_date'  => '2026-12-07T10:00:00Z',
        'platforms' => [
            'windows-x86_64' => ['installer' => 'verba-desktop/releases/0.2.0/Verba_0.2.0_x64-setup.exe', 'updater' => 'verba-desktop/releases/0.2.0/Verba_0.2.0_x64-setup.exe', 'signature' => 'c2lnbmF0dXJl', 'size' => 9_000_000],
            'darwin-aarch64' => ['installer' => '../../etc/passwd', 'updater' => '../../etc/passwd', 'signature' => 'bad'],
            'linux-x86_64'   => ['installer' => 'verba-desktop/releases/0.2.0/Verba_0.2.0_amd64.AppImage', 'updater' => 'verba-desktop/releases/0.2.0/Verba_0.2.0_amd64.AppImage', 'signature' => 'bGludXg=', 'size' => 80_000_000],
        ],
    ]));
    \App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();

    $update('0.1.0')->assertOk()
        ->assertJsonPath('version', '0.2.0')
        ->assertJsonPath('notes', 'Smarter search')
        ->assertJsonPath('signature', 'c2lnbmF0dXJl')
        ->assertJsonPath('url', route('grp.api.mobile.verba.staff.desktop.update_file', ['platform' => 'windows-x86_64']))
        ->assertJsonPath('is_required', false);
    $this->get(route('grp.api.mobile.verba.staff.desktop.update_file', ['platform' => 'windows-x86_64']), $this->headers)
        ->assertRedirect('https://r2.example/verba-desktop/releases/0.2.0/Verba_0.2.0_x64-setup.exe?signed=1');
    $this->get(route('grp.api.mobile.verba.staff.desktop.update_file', ['platform' => 'darwin-aarch64']), $this->headers)->assertNotFound();
    config(['app.verba_desktop.minimum_version' => '0.1.5']);
    $update('0.1.0')->assertOk()->assertJsonPath('is_required', true);
    $update('0.2.0')->assertNoContent();
    $update('0.1.8')->assertOk()->assertJsonPath('is_required', false);
    \Illuminate\Support\Facades\Event::fake([\App\Events\VerbaDesktopMinimumVersionChanged::class]);
    \App\Actions\DevOps\StaffApps\UpdateVerbaDesktopMinimumVersion::run($this->me->group, '0.1.9');
    $update('0.1.8')->assertOk()->assertJsonPath('is_required', true);
    $settings = $this->me->group->fresh()->settings;
    data_forget($settings, \App\Actions\DevOps\StaffApps\UpdateVerbaDesktopMinimumVersion::SETTING);
    $this->me->group->update(['settings' => $settings]);
    getJson(route('grp.api.mobile.verba.staff.desktop.update', ['target' => 'darwin', 'arch' => 'aarch64', 'current' => '0.1.0']), $this->headers)->assertNoContent();
    getJson(route('grp.api.mobile.verba.staff.desktop.update', ['target' => 'linux', 'arch' => 'x86_64', 'current' => '0.1.0']), $this->headers)->assertOk()
        ->assertJsonPath('signature', 'bGludXg=')
        ->assertJsonPath('url', route('grp.api.mobile.verba.staff.desktop.update_file', ['platform' => 'linux-x86_64']));
    getJson(route('grp.api.mobile.verba.staff.desktop.update', ['target' => 'freebsd', 'arch' => 'x86_64', 'current' => '0.1.0']), $this->headers)->assertUnprocessable();

    getJson(route('grp.api.mobile.verba.staff.desktop.downloads'), $this->headers)->assertOk()
        ->assertJsonPath('version', '0.2.0')
        ->assertJsonCount(2, 'downloads')
        ->assertJsonPath('downloads.0.platform', 'windows-x86_64')
        ->assertJsonPath('downloads.0.size', 9_000_000)
        ->assertJsonPath('downloads.1.platform', 'linux-x86_64')
        ->assertJsonPath('downloads.1.label', 'Linux');

    $this->get(route('grp.api.mobile.verba.staff.desktop.download', ['platform' => 'windows-x86_64']), $this->headers)->assertRedirect('https://r2.example/verba-desktop/releases/0.2.0/Verba_0.2.0_x64-setup.exe?signed=1');
    $this->get(route('grp.api.mobile.verba.staff.desktop.download', ['platform' => 'darwin-aarch64']), $this->headers)->assertNotFound();
});

test('Verba Desktop sends the error of a failed update install with its next check, and aiku logs it', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    \Illuminate\Support\Facades\Storage::fake(\App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    \App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
    $check = ['target' => 'darwin', 'arch' => 'aarch64', 'current' => '0.2.22'];

    \Illuminate\Support\Facades\Log::spy();
    getJson(route('grp.api.mobile.verba.staff.desktop.update', $check), $this->headers)->assertNoContent();
    \Illuminate\Support\Facades\Log::shouldNotHaveReceived('warning');

    $problem = '0.2.24 installer /Volumes/Verba/Verba.app: Read-only file system (os error 30)';
    getJson(route('grp.api.mobile.verba.staff.desktop.update', $check), [...$this->headers, \App\Actions\Chat\Staff\Desktop\GetVerbaDesktopUpdate::UPDATE_PROBLEM_HEADER => $problem])->assertNoContent();
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'Verba Desktop update could not be installed'
        && $context['user_id'] === $this->me->id
        && $context['target'] === 'darwin'
        && $context['arch'] === 'aarch64'
        && $context['current'] === '0.2.22'
        && $context['problem'] === $problem);
});

test('Verba Desktop on a Mac says where it runs from, and aiku logs a copy outside Applications', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    \Illuminate\Support\Facades\Storage::fake(\App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    \App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
    $header = \App\Actions\Chat\Staff\Desktop\GetVerbaDesktopUpdate::APP_LOCATION_HEADER;
    $check  = fn (string $target, string $location) => getJson(route('grp.api.mobile.verba.staff.desktop.update', ['target' => $target, 'arch' => 'aarch64', 'current' => '0.2.27']), [...$this->headers, $header => $location])->assertNoContent();

    \Illuminate\Support\Facades\Log::spy();
    $check('darwin', 'installed /Applications/Verba.app');
    $check('darwin', 'installed ~/Applications/Verba.app');
    $check('windows', 'installed ~\\AppData\\Local\\Verba');
    \Illuminate\Support\Facades\Log::shouldNotHaveReceived('warning');

    $check('darwin', 'installer /Volumes/Verba/Verba.app');
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'Verba Desktop runs outside Applications on a Mac'
        && $context['user_id'] === $this->me->id
        && $context['current'] === '0.2.27'
        && $context['location'] === 'installer /Volumes/Verba/Verba.app');
});

test('messages of Slack people who are not aiku users read everywhere with their Slack name, count as unread and stay apart, INI-479', function () {
    $s = Str::upper(Str::random(6));
    \App\Models\Chat\SlackUser::create(['slack_id' => "UANN{$s}", 'real_name' => 'Ann Slack', 'avatar_url' => 'https://avatars.slack-edge.com/ann.png']);
    \App\Models\Chat\SlackUser::create(['slack_id' => "UBOB{$s}", 'display_name' => 'Bob Slack']);
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id, $this->user->id]]);
    SendStaffMessage::run($conversation, $this->other, ['body' => 'Morning team']);
    $ann = $conversation->messages()->create(['slack_user_id' => "UANN{$s}", 'slack_ts' => '1700000001.000100', 'body' => "Pallets {$s} are in"]);
    $conversation->messages()->create(['slack_user_id' => "UBOB{$s}", 'slack_ts' => '1700000002.000100', 'body' => 'Thanks Ann', 'parent_id' => $ann->id]);
    $ann->reactions()->create(['slack_user_id' => "UBOB{$s}", 'emoji' => ':aiku-logo:']);
    Sanctum::actingAs($this->me, ['mobile']);

    $listed = collect(getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)->assertOk()->json('data'))->firstWhere('ulid', $conversation->ulid);
    expect($listed['unread_count'])->toBe(3);

    $rows = collect(getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', $conversation->ulid), $this->headers)->assertOk()->json('data'))->keyBy('body');
    expect($rows["Pallets {$s} are in"])->toMatchArray(['user_id' => null, 'user_name' => 'Ann Slack', 'author_key' => "slack:UANN{$s}", 'user_avatar' => 'https://avatars.slack-edge.com/ann.png'])
        ->and($rows["Pallets {$s} are in"]['reactions'])->toBe([':aiku-logo:' => [null]])
        ->and($rows['Thanks Ann'])->toMatchArray(['user_name' => 'Bob Slack', 'author_key' => "slack:UBOB{$s}"])
        ->and($rows['Thanks Ann']['reply_to']['user_name'])->toBe('Ann Slack')
        ->and($rows['Morning team']['author_key'])->toBe('user:'.$this->other->id);

    expect(getJson(route('grp.api.mobile.verba.staff.conversations.search', ['staffConversation' => $conversation->ulid, 'q' => "Pallets {$s}"]), $this->headers)->assertOk()->json('items.0.author'))->toBe('Ann Slack');

    $mobile = collect(getJson(route('grp.api.mobile.chat.messages.index', $conversation->ulid), $this->headers)->assertOk()->json('data'))->keyBy('body');
    expect($mobile['Thanks Ann'])->toMatchArray(['user' => null, 'author_name' => 'Bob Slack', 'is_mine' => false])
        ->and($mobile['Morning team']['user']['id'])->toBe($this->other->id);
});

test('the staff app gets message translations keyed by language and the reader language, so it shows the reader their own', function () {
    $english = \App\Models\Helpers\Language::where('code', 'en')->firstOrFail();
    $german  = \App\Models\Helpers\Language::where('code', 'de')->firstOrFail();
    $this->me->update(['language_id' => $german->id]);
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $message      = SendStaffMessage::run($conversation, $this->other, ['body' => 'Hola equipo']);
    $message->translations()->create(['language_id' => $english->id, 'body' => 'Hello team']);
    $message->translations()->create(['language_id' => $german->id, 'body' => 'Hallo Team']);
    Sanctum::actingAs($this->me->fresh(), ['mobile']);

    getJson(route('grp.api.mobile.verba.settings.show'), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.language_id', $german->id);

    getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', $conversation->ulid), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.0.translations.'.$german->id, 'Hallo Team')
        ->assertJsonPath('data.0.translations.'.$english->id, 'Hello team');
});

test('Verba messages come with nodes and plain text beside the body, for translations and reply quotes too, a page at a time (.ai/rules/verba-text.md)', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $asked        = SendStaffMessage::run($conversation, $this->other, ['body' => "*Bay 4* is ready, @{$this->me->username}"]);
    \Illuminate\Support\Facades\DB::table('staff_message_translations')->insert(['staff_message_id' => $asked->id, 'language_id' => $this->me->language_id, 'body' => '*Rak 4* siap', 'created_at' => now(), 'updated_at' => now()]);
    SendStaffMessage::run($conversation, $this->me, ['body' => 'on my way', 'parent_id' => $asked->id]);
    Sanctum::actingAs($this->me, ['mobile']);
    $page = fn () => getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', $conversation->ulid), $this->headers)->assertOk()->json('data');

    $messages = $page();
    $bold     = ['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'Bay 4']]];
    expect($messages[0]['body'])->toBe("*Bay 4* is ready, @{$this->me->username}")
        ->and($messages[0]['nodes'][0]['children'][0])->toBe($bold)
        ->and($messages[0]['nodes'][0]['children'][2])->toBe(['type' => 'user', 'id' => null, 'user_id' => $this->me->id, 'name' => $this->me->chatName()])
        ->and($messages[0]['plain'])->toBe('Bay 4 is ready, @'.$this->me->chatName())
        ->and($messages[0]['translation_nodes'][$this->me->language_id][0]['children'][0])->toBe(['type' => 'bold', 'children' => [['type' => 'text', 'text' => 'Rak 4']]])
        ->and($messages[1]['reply_to']['text'])->toBe('Bay 4 is ready, @'.$this->me->chatName());

    getJson(route('grp.api.mobile.chat.messages.index', $conversation->ulid), $this->headers)
        ->assertOk()
        ->assertJsonPath('data.0.nodes.0.children.0', $bold)
        ->assertJsonPath('data.0.plain', 'Bay 4 is ready, @'.$this->me->chatName());

    $queriesFor = function () use ($page) {
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $page();
        $count = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        return $count;
    };
    $before = $queriesFor();
    foreach (range(1, 4) as $index) {
        SendStaffMessage::run($conversation, $this->other, ['body' => "_line {$index}_ for @{$this->me->username} :speech_balloon:"]);
    }
    expect($queriesFor())->toBe($before + 1);
});

test('the chat list preview, search results and Activity show a Verba message as plain text, never its markers (.ai/rules/verba-text.md)', function () {
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    SendStaffMessage::run($conversation, $this->other, ['body' => "*Bay 4* is _ready_ for @{$this->me->username}"]);
    Sanctum::actingAs($this->me, ['mobile']);
    $plain = 'Bay 4 is ready for @'.$this->me->chatName();

    $listed = collect(getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)->assertOk()->json('data'))->firstWhere('ulid', $conversation->ulid);
    expect($listed['last_message'])->toBe($plain)
        ->and(getJson(route('grp.api.mobile.verba.staff.search', ['q' => 'Bay 4']), $this->headers)->assertOk()->json('items.0.text'))->toBe($plain)
        ->and(collect(getJson(route('grp.api.mobile.verba.staff.activity.items'), $this->headers)->assertOk()->json('items'))->pluck('text')->all())->toContain($plain);
});

test('Verba saves v1: @handles become ids, code and @aiku stay as typed, installed apps get their @handles back and editors the source (.ai/rules/verba-text.md)', function () {
    $outsider     = createMobileAppUser($this->group, ['language_id' => $this->user->language_id]);
    $conversation = StoreStaffConversation::run($this->other, ['user_ids' => [$this->me->id]]);
    $mine         = \App\Actions\Chat\Staff\Text\WriteVerbaText::handleOf($this->me);
    $theirs       = \App\Actions\Chat\Staff\Text\WriteVerbaText::handleOf($outsider);
    $typed        = "Ask @{$mine}. and @{$theirs}, not `@{$mine}` or @aiku or ops@{$mine}.example";

    $sent = SendStaffMessage::run($conversation, $this->other, ['body' => $typed]);
    expect($sent->format)->toBe(1)
        ->and($sent->body)->toBe("Ask <@{$this->me->id}>. and <@{$outsider->id}>, not `@{$mine}` or @aiku or ops@{$mine}.example")
        ->and($sent->mentions)->toBe([$this->me->id]);

    Sanctum::actingAs($this->me, ['mobile']);
    $shown = getJson(route('grp.api.mobile.verba.staff.conversations.messages.index', $conversation->ulid), $this->headers)->assertOk()->json('data.0');
    expect($shown['body'])->toBe($typed)
        ->and($shown['source'])->toBe($sent->body)
        ->and($shown['format'])->toBe(1)
        ->and($shown['nodes'][0]['children'][1])->toBe(['type' => 'user', 'id' => null, 'user_id' => $this->me->id, 'name' => $this->me->chatName()]);

    Sanctum::actingAs($this->other, ['mobile']);
    patchJson(route('grp.api.mobile.verba.staff.messages.update', $sent->id), ['body' => $typed.' please'], $this->headers)->assertSuccessful();
    expect($sent->refresh()->body)->toBe("Ask <@{$this->me->id}>. and <@{$outsider->id}>, not `@{$mine}` or @aiku or ops@{$mine}.example please")
        ->and($sent->mentions)->toBe([$this->me->id])
        ->and($sent->previous_bodies[0]['body'])->toBe("Ask <@{$this->me->id}>. and <@{$outsider->id}>, not `@{$mine}` or @aiku or ops@{$mine}.example");

    $old = SendStaffMessage::run($conversation, $this->other, ['body' => '**written before v1**']);
    $old->update(['format' => null]);
    $forwarded = SendStaffMessage::run($conversation, $this->me, ['forward_of' => $old->refresh()]);
    expect($forwarded->body)->toBe('**written before v1**')
        ->and($forwarded->format)->toBeNull()
        ->and(\App\Actions\Chat\Staff\Text\WriteVerbaText::fromMarkdown("**Bold** and __this__\n## Steps ##\n`**code**` stays"))->toBe("*Bold* and *this*\n*Steps*\n`**code**` stays");
});

test('the list tells the chat with Aiku from a chat with a colleague, so an app keeps it open for someone who has not connected Slack, HELP-5367', function () {
    Sanctum::actingAs($this->me, ['mobile']);
    $colleague = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->me, ['user_ids' => [$this->other->id]]);
    $aiku      = \App\Actions\Chat\Staff\StoreStaffConversation::run($this->me, ['user_ids' => [\App\Actions\Tasks\GetAikuAssistant::run($this->me->group_id)->id]]);

    $isBotDirect = collect(getJson(route('grp.api.mobile.verba.staff.conversations.index'), $this->headers)->assertOk()->json('data'))->pluck('is_bot_direct', 'ulid');

    expect($isBotDirect[$colleague->ulid])->toBeFalse()
        ->and($isBotDirect[$aiku->ulid])->toBeTrue();
});
