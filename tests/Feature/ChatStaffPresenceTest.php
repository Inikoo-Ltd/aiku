<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\MarkStaffConversationRead;
use App\Actions\Chat\Staff\MarkStaffConversationsDelivered;
use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Chat\Staff\StoreStaffConversation;
use App\Actions\Chat\Staff\TranslateStaffMessage;
use App\Events\StaffConversationDelivered;
use App\Events\StaffConversationRead;
use App\Events\StaffConversationTyping;
use App\Events\StaffMessageSent;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Support/ChatHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    list($this->organisation, $this->user) = createShop();
    $this->user->update(['status' => true]);

    $makeColleague = fn () => User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $this->other    = $makeColleague();
    $this->outsider = $makeColleague();

    Event::fake([StaffMessageSent::class, StaffConversationTyping::class, StaffConversationDelivered::class, StaffConversationRead::class]);
    fakeActionJobs(TranslateStaffMessage::class);

    $this->dm = StoreStaffConversation::run($this->user, ['user_ids' => [$this->other->id]]);
});

function participantRow($conversation, User $user): object
{
    return DB::table('staff_conversation_participants')->where('staff_conversation_id', $conversation->id)->where('user_id', $user->id)->first();
}

test('typing is broadcast to the other participants only, with no text, and stores nothing', function () {
    $before = participantRow($this->dm, $this->user);

    actingAs($this->user)->postJson(route('grp.chat.staff.conversations.typing', $this->dm->ulid), ['body' => 'secret draft'])->assertOk();

    Event::assertDispatched(StaffConversationTyping::class, function (StaffConversationTyping $event) {
        $channels = collect($event->broadcastOn())->map(fn ($channel) => $channel->name)->all();

        return $channels === ['private-grp.personal.'.$this->other->id]
            && $event->broadcastAs() === 'staff-typing'
            && $event->broadcastWith() === ['conversation_ulid' => $this->dm->ulid, 'user_id' => $this->user->id, 'user_name' => $this->user->chatName()];
    });
    expect((array) participantRow($this->dm, $this->user))->toBe((array) $before);
});

test('typing is refused to someone outside the conversation and to someone who left it', function () {
    actingAs($this->outsider)->postJson(route('grp.chat.staff.conversations.typing', $this->dm->ulid))->assertForbidden();

    $this->dm->removeParticipants([$this->other->id]);
    actingAs($this->other)->postJson(route('grp.chat.staff.conversations.typing', $this->dm->ulid))->assertForbidden();

    Event::assertNotDispatched(StaffConversationTyping::class);
});

test('typing has its own rate limit', function () {
    $statuses = collect(range(1, 31))->map(fn () => actingAs($this->user)->postJson(route('grp.chat.staff.conversations.typing', $this->dm->ulid))->status());

    expect($statuses->take(30)->unique()->all())->toBe([200])
        ->and($statuses->last())->toBe(429);
});

test('the receiving browser acknowledges a burst in one request; the sender is told, and a repeat changes nothing', function () {
    SendStaffMessage::run($this->dm, $this->user, ['body' => 'hello']);

    actingAs($this->other)->postJson(route('grp.chat.staff.conversations.delivered'), ['conversation_ulids' => [$this->dm->ulid, $this->dm->ulid]])
        ->assertOk()->assertJsonPath('delivered', [$this->dm->ulid]);

    expect(participantRow($this->dm, $this->other)->last_delivered_at)->not->toBeNull();
    Event::assertDispatchedTimes(StaffConversationDelivered::class, 1);
    Event::assertDispatched(StaffConversationDelivered::class, fn (StaffConversationDelivered $event) => collect($event->broadcastOn())->map(fn ($channel) => $channel->name)->all() === ['private-grp.personal.'.$this->user->id]
        && $event->broadcastAs() === 'staff-conversation-delivered'
        && $event->broadcastWith()['user_id'] === $this->other->id);

    actingAs($this->other)->postJson(route('grp.chat.staff.conversations.delivered'), ['conversation_ulids' => [$this->dm->ulid]])
        ->assertOk()->assertJsonPath('delivered', []);
    Event::assertDispatchedTimes(StaffConversationDelivered::class, 1);
});

test('an app that names no chat acknowledges all of its own, once, and never its own messages (verba-platforms.md M12)', function () {
    SendStaffMessage::run($this->dm, $this->user, ['body' => 'hello']);

    actingAs($this->user)->postJson(route('grp.chat.staff.conversations.delivered'), [])->assertOk()->assertJsonPath('delivered', []);
    actingAs($this->other)->postJson(route('grp.chat.staff.conversations.delivered'), [])->assertOk()->assertJsonPath('delivered', [$this->dm->ulid]);
    actingAs($this->other)->postJson(route('grp.chat.staff.conversations.delivered'), [])->assertOk()->assertJsonPath('delivered', []);
    Event::assertDispatchedTimes(StaffConversationDelivered::class, 1);
    actingAs($this->other)->postJson(route('grp.chat.staff.conversations.delivered'), ['conversation_ulids' => []])->assertUnprocessable();
});

test('nobody can acknowledge a conversation they are not in, or their own messages, and the batch is capped', function () {
    SendStaffMessage::run($this->dm, $this->user, ['body' => 'hello']);

    expect(MarkStaffConversationsDelivered::run($this->outsider, [$this->dm->ulid]))->toBe([])
        ->and(MarkStaffConversationsDelivered::run($this->user, [$this->dm->ulid]))->toBe([]);

    actingAs($this->other)->postJson(route('grp.chat.staff.conversations.delivered'), ['conversation_ulids' => array_fill(0, MarkStaffConversationsDelivered::MAX_CONVERSATIONS + 1, 'x')])
        ->assertUnprocessable();
    Event::assertNotDispatched(StaffConversationDelivered::class);
});

test('reading marks the conversation received too, and the read broadcast still goes out', function () {
    SendStaffMessage::run($this->dm, $this->user, ['body' => 'hello']);

    MarkStaffConversationRead::run($this->dm, $this->other);

    $row = participantRow($this->dm, $this->other);
    expect($row->last_delivered_at)->toBe($row->last_read_at)
        ->and(MarkStaffConversationsDelivered::run($this->other, [$this->dm->ulid]))->toBe([]);
    Event::assertDispatched(StaffConversationRead::class);
});

test('the conversation list gives each participant their received time and says who wrote the last message', function () {
    SendStaffMessage::run($this->dm, $this->user, ['body' => 'hello']);
    MarkStaffConversationsDelivered::run($this->other, [$this->dm->ulid]);

    $conversation = collect(actingAs($this->user)->getJson(route('grp.chat.staff.conversations.index'))->json('data'))->firstWhere('ulid', $this->dm->ulid);
    $other        = collect($conversation['participants'])->firstWhere('id', $this->other->id);

    expect($conversation['last_message_user_id'])->toBe($this->user->id)
        ->and($other['last_delivered_at'])->not->toBeNull()
        ->and($other['last_read_at'])->toBeNull();
});

test('acknowledging received messages has its own rate limit', function () {
    $statuses = collect(range(1, 61))->map(fn () => actingAs($this->other)->postJson(route('grp.chat.staff.conversations.delivered'), ['conversation_ulids' => [$this->dm->ulid]])->status());

    expect($statuses->last())->toBe(429);
});

describe('status and presence (INI-476)', function () {
    beforeEach(function () {
        \App\Actions\Chat\Staff\Presence\StaffPresence::forget($this->user->group_id);
        \Illuminate\Support\Facades\Cache::forget('staff-coworkers:'.$this->user->group_id);
    });

    afterEach(function () {
        $this->travelBack();
    });

    function presenceRow(User $viewer, User $person): array
    {
        \App\Actions\Chat\Staff\Presence\StaffPresence::forget($viewer->group_id);

        return collect(actingAs($viewer)->getJson(route('grp.chat.staff.coworkers.index', ['presence' => 1]))->assertOk()->json('data'))->firstWhere('id', $person->id);
    }

    test('presence comes from an active session, on the web or in the app, and a background request does not count', function () {
        config(['app.log_user_requests' => true]);
        $key = 'staff-last-active:'.$this->other->id;
        \Illuminate\Support\Facades\Cache::forget($key);

        actingAs($this->other)->withHeaders(['X-Background-Request' => '1'])->getJson(route('grp.chat.staff.calls.live'));
        actingAs($this->other)->flushHeaders()->getJson(route('grp.chat.staff.people.show', $this->user->id))->assertOk();
        expect(\Illuminate\Support\Facades\Cache::get($key))->toBeNull();

        actingAs($this->other)->flushHeaders()->getJson(route('grp.chat.staff.conversations.messages.index', $this->dm->ulid));
        expect(\Illuminate\Support\Facades\Cache::get($key))->not->toBeNull();
        \Illuminate\Support\Facades\Cache::forget($key);

        config(['app.mobile_app_keys' => ['mobile-test-key']]);
        $mobile = fn (string $name, array $parameters = []) => test()->withHeaders(['X-Aiku-App-Key' => 'mobile-test-key'])->getJson(route('grp.api.mobile.'.$name, $parameters))->assertOk();
        \Laravel\Sanctum\Sanctum::actingAs($this->other, ['mobile']);
        $mobile('chat.messages.index', ['staffConversation' => $this->dm->ulid, 'after_id' => 1]);
        expect(\Illuminate\Support\Facades\Cache::get($key))->toBeNull();
        $mobile('chat.messages.index', ['staffConversation' => $this->dm->ulid]);

        expect(presenceRow($this->user, $this->other)['last_active_at'])->toBeGreaterThan(now()->subMinute()->timestamp);
    });

    test('a page load nobody started is not presence, and the first input after a load is', function () {
        config(['app.log_user_requests' => true]);
        $key = 'staff-last-active:'.$this->other->id;
        \Illuminate\Support\Facades\Cache::forget($key);

        actingAs($this->other)->flushHeaders()->withHeaders(['Sec-Fetch-Mode' => 'navigate'])->get(route('grp.chat.staff.index'));
        expect(\Illuminate\Support\Facades\Cache::get($key))->toBeNull();

        actingAs($this->other)->flushHeaders()->postJson(route('grp.chat.staff.here'))->assertNoContent();
        expect(presenceRow($this->user, $this->other)['last_active_at'])->toBeGreaterThan(now()->subMinute()->timestamp);
    });

    test('signing out ends being online at once, unless the person was active in another sign-in (INI-770)', function () {
        config(['app.log_user_requests' => true, 'app.mobile_app_keys' => ['mobile-test-key']]);
        $key       = 'staff-last-active:'.$this->other->id;
        $messages  = route('grp.chat.staff.conversations.messages.index', $this->dm->ulid);
        $inBrowser = fn (string $session) => actingAs($this->other)->flushHeaders()->withCredentials()->withCookie(config('session.cookie'), $session);
        [$laptop, $tablet, $laptopAgain] = [str_repeat('a', 40), str_repeat('b', 40), str_repeat('c', 40)];
        \Illuminate\Support\Facades\Cache::forget($key);

        $inBrowser($laptop)->getJson($messages);
        expect(presenceRow($this->user, $this->other)['last_active_at'])->not->toBeNull();
        $inBrowser($laptop)->post(route('grp.logout'));
        expect(presenceRow($this->user, $this->other)['last_active_at'])->toBeNull();

        $this->travel(-5)->minutes();
        $inBrowser($tablet)->getJson($messages);
        $activeOnTabletAt = \Illuminate\Support\Facades\Cache::get($key);
        $this->travelBack();
        $inBrowser($laptop)->getJson($messages);
        expect(\Illuminate\Support\Facades\Cache::get($key))->toBe($activeOnTabletAt);
        $inBrowser($laptopAgain)->getJson($messages);
        expect(\Illuminate\Support\Facades\Cache::get($key))->toBeGreaterThan($activeOnTabletAt);
        $inBrowser($laptopAgain)->post(route('grp.logout'));
        expect(presenceRow($this->user, $this->other)['last_active_at'])->toBe($activeOnTabletAt);
        $inBrowser($tablet)->post(route('grp.logout'));
        expect(presenceRow($this->user, $this->other)['last_active_at'])->toBeNull();

        \Laravel\Sanctum\Sanctum::actingAs($this->other, ['mobile']);
        $inApp = fn () => test()->flushHeaders()->withHeaders(['X-Aiku-App-Key' => 'mobile-test-key']);
        $inApp()->getJson(route('grp.api.mobile.chat.messages.index', ['staffConversation' => $this->dm->ulid]))->assertOk();
        expect(\Illuminate\Support\Facades\Cache::get($key))->not->toBeNull();
        $inApp()->postJson(route('grp.api.mobile.logout'))->assertNoContent();
        expect(\Illuminate\Support\Facades\Cache::get($key))->toBeNull();

        $presence = \App\Actions\Chat\Staff\Presence\StaffPresence::class;
        $presence::markActive($this->other->id, 'app-1');
        $presence::markActive($this->other->id, 'app-2');
        $presence::markSignedOut($this->other->id, 'app-1');
        expect(\Illuminate\Support\Facades\Cache::get($key))->not->toBeNull();
        $presence::markSignedOut($this->other->id, 'app-2');
        $presence::markActive($this->other->id, 'app-2');
        expect(\Illuminate\Support\Facades\Cache::get($key))->toBeNull();
    });

    test('a bot account is never shown as online (INI-770)', function () {
        \Illuminate\Support\Facades\Cache::put('staff-last-active:'.$this->other->id, now()->timestamp, 60);
        \Illuminate\Support\Facades\Cache::put(\App\Actions\Chat\Staff\Presence\StaffPresence::slackActiveKey($this->other->id), true, 60);
        $card = fn () => actingAs($this->user)->getJson(route('grp.chat.staff.people.show', $this->other->id))->assertOk()->json('data.last_active_at');
        expect(presenceRow($this->user, $this->other)['last_active_at'])->not->toBeNull()
            ->and($card())->not->toBeNull();

        $this->other->forceFill(['is_bot' => true])->save();
        expect(presenceRow($this->user, $this->other))->toMatchArray(['last_active_at' => null, 'slack_active' => false])
            ->and($card())->toBeNull();
    });

    test('a status is saved, shown to colleagues and gone when its time comes', function () {
        actingAs($this->other)->patchJson(route('grp.models.profile.update'), ['staff_status' => ['emoji' => '🍽️', 'text' => 'At lunch', 'until' => now()->addHour()->toIso8601String()]])->assertSessionHasNoErrors();
        expect(presenceRow($this->user, $this->other)['status'])->toMatchArray(['emoji' => '🍽️', 'text' => 'At lunch']);

        $this->travel(61)->minutes();
        expect(presenceRow($this->user, $this->other)['status'])->toBeNull();
        $this->travelBack();

        actingAs($this->other->refresh())->patchJson(route('grp.models.profile.update'), ['staff_status' => null]);
        expect($this->other->refresh()->settings['staff_status'])->toBeNull()
            ->and(presenceRow($this->user, $this->other)['status'])->toBeNull();
    });

    test('do not disturb: focus, until turned off and quiet hours in the person\'s own time zone', function () {
        $set = fn (array $settings) => $this->other->update(['settings' => [...$this->other->settings, ...$settings], 'timezone_id' => \App\Models\Helpers\Timezone::where('name', 'Asia/Kuala_Lumpur')->value('id')]);

        actingAs($this->other)->patchJson(route('grp.models.profile.update'), ['focus_minutes' => -1]);
        expect($this->other->refresh()->isFocusing())->toBeTrue();
        $set(['focus_until' => null, 'quiet_hours' => ['from' => '22:00', 'to' => '07:00']]);

        foreach (['2026-11-30 13:59' => false, '2026-11-30 14:00' => true, '2026-11-30 22:59' => true, '2026-11-30 23:00' => false] as $utc => $isQuiet) {
            $this->travelTo(\Illuminate\Support\Carbon::parse($utc, 'UTC'));
            expect(User::find($this->other->id)->isFocusing())->toBe($isQuiet, $utc);
        }

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-30 15:00', 'UTC'));
        expect(\Illuminate\Support\Carbon::parse(presenceRow($this->user, $this->other)['quiet_until'])->utc()->format('Y-m-d H:i'))->toBe('2026-11-30 23:00');
    });

    test('do not disturb blocks the ring and the push', function () {
        $call = \App\Models\Chat\StaffCall::create(['group_id' => $this->dm->group_id, 'staff_conversation_id' => $this->dm->id, 'started_by_user_id' => $this->user->id]);
        expect($call->toBroadcast()['silenced_user_ids'])->toBe([]);

        $this->other->update(['settings' => [...$this->other->settings, 'focus_until' => now()->addHour()->toIso8601String()]]);
        expect($call->toBroadcast()['silenced_user_ids'])->toBe([$this->other->id])
            ->and((clone $call)->forceFill(['answered_at' => now()])->toBroadcast()['silenced_user_ids'])->toBe([$this->other->id])
            ->and((clone $call)->forceFill(['ended_at' => now()])->toBroadcast()['silenced_user_ids'])->toBe([])
            ->and(\App\Enums\SysAdmin\User\UserNotificationEnum::TICKET_MENTION->deliverTo($this->other))->not->toContain('browser', 'slack');

        $pushed       = false;
        $notification = new class () extends \Illuminate\Notifications\Notification {
            public ?\Closure $onBuild = null;

            public function toFcm(): array
            {
                ($this->onBuild)();

                return [];
            }
        };
        $notification->onBuild = function () use (&$pushed) {
            $pushed = true;
            throw new \LogicException('built');
        };
        config(['services.fcm.credentials' => json_encode(['client_email' => 'a@b.c', 'private_key' => 'x', 'project_id' => 'p'])]);
        $this->other->fcmTokens()->create(['fcm_token' => 'presence-'.uniqid(), 'personal_access_token_id' => $this->other->createToken('presence')->accessToken->id]);

        (new \App\Notifications\Channels\FcmChannel())->send($this->other, $notification);
        expect($pushed)->toBeFalse();

        $this->other->update(['settings' => [...$this->other->settings, 'focus_until' => null]]);
        expect(fn () => (new \App\Notifications\Channels\FcmChannel())->send($this->other, $notification))->toThrow(\LogicException::class)
            ->and($pushed)->toBeTrue();
    });

    test('outside working hours follows the schedule in its own time zone, and no schedule says nothing', function () {
        expect(\App\Actions\Chat\Staff\Presence\StaffPresence::isOutsideWorkingHours($this->other))->toBeNull();

        $employee = Mockery::mock(\App\Models\HumanResources\Employee::class)->makePartial();
        $schedule = new \App\Models\HumanResources\WorkSchedule();
        $schedule->setRelation('timezone', (new \App\Models\Helpers\Timezone())->forceFill(['name' => 'Asia/Jakarta']));
        $schedule->setRelation('days', collect([1, 2])->map(fn (int $day) => new \App\Models\HumanResources\WorkScheduleDay(['day_of_week' => $day, 'is_working_day' => true, 'start_time' => '09:00', 'end_time' => '17:00'])));
        $employee->shouldReceive('getEffectiveWorkSchedule')->andReturn($schedule);

        $person = Mockery::mock(User::class)->makePartial();
        $person->shouldReceive('employees->whereIn->get')->andReturn(collect([$employee]));

        foreach (['2026-11-30 01:59' => true, '2026-11-30 02:01' => false, '2026-11-30 09:59' => false, '2026-11-30 19:10' => true, '2026-12-05 04:00' => true] as $utc => $isOutside) {
            $this->travelTo(\Illuminate\Support\Carbon::parse($utc, 'UTC'));
            expect(\App\Actions\Chat\Staff\Presence\StaffPresence::isOutsideWorkingHours($person))->toBe($isOutside, $utc);
        }
    });

    test('approved leave shows only its last day, never the kind or reason', function () {
        $employee = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($this->organisation, \App\Models\HumanResources\Employee::factory()->definition());
        $employee->update(['state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING]);
        DB::table('user_has_models')->insert(['user_id' => $this->other->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'group_id' => $this->user->group_id, 'organisation_id' => $this->organisation->id, 'status' => true]);
        $leave = \App\Models\HumanResources\Leave::create(['group_id' => $this->user->group_id, 'organisation_id' => $this->organisation->id, 'employee_id' => $employee->id, 'employee_name' => 'X', 'type' => 'annual', 'start_date' => now()->subDay(), 'end_date' => now()->addDays(2), 'duration_days' => 4, 'reason' => 'private', 'status' => 'approved']);

        $timezone = DB::table('timezones')->where('id', $this->organisation->timezone_id)->value('name') ?? 'UTC';
        $row      = presenceRow($this->user, $this->other);
        expect($row['leave_until'])->toBe(\Illuminate\Support\Carbon::parse($leave->end_date->toDateString().' 23:59:59', $timezone)->utc()->toIso8601ZuluString())
            ->and(json_encode($row))->not->toContain('private')->not->toContain('annual')
            ->and(array_keys(actingAs($this->user)->getJson(route('grp.chat.staff.people.show', $this->other->id))->json('data')))->toEqualCanonicalizing(['id', 'name', 'is_me', 'avatar', 'organisations', 'timezone', 'workplace', 'is_outside_hours', 'last_active_at', 'slack_active', 'status', 'quiet_until', 'leave_until']);

        $leave->update(['status' => 'pending']);
        expect(presenceRow($this->user, $this->other)['leave_until'])->toBeNull();
    });

    test('a half day counts only for its half, in the organisation\'s own time: a morning off ends at midday', function () {
        $employee = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($this->organisation, \App\Models\HumanResources\Employee::factory()->definition());
        $employee->update(['state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING]);
        DB::table('user_has_models')->insert(['user_id' => $this->other->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'group_id' => $this->user->group_id, 'organisation_id' => $this->organisation->id, 'status' => true]);
        $timezone = DB::table('timezones')->where('id', $this->organisation->timezone_id)->value('name') ?? 'UTC';
        $day      = '2026-12-03';
        $leave    = \App\Models\HumanResources\Leave::create(['group_id' => $this->user->group_id, 'organisation_id' => $this->organisation->id, 'employee_id' => $employee->id, 'employee_name' => 'X', 'type' => 'halfday-morning', 'is_half_day' => false, 'session' => 'Full', 'start_date' => $day, 'end_date' => $day, 'duration_days' => 1, 'status' => 'approved']);
        $at = fn (string $time) => \Illuminate\Support\Carbon::parse($day.' '.$time, $timezone);

        $this->travelTo($at('09:30'));
        expect(presenceRow($this->user, $this->other)['leave_until'])->toBe($at('12:00')->utc()->toIso8601ZuluString());
        $this->travelTo($at('14:00'));
        expect(presenceRow($this->user, $this->other)['leave_until'])->toBeNull();

        $leave->update(['type' => 'annual', 'is_half_day' => true, 'session' => 'Afternoon']);
        $this->travelTo($at('09:30'));
        expect(presenceRow($this->user, $this->other)['leave_until'])->toBeNull();
        $this->travelTo($at('14:00'));
        expect(presenceRow($this->user, $this->other)['leave_until'])->toBe($at('23:59:59')->utc()->toIso8601ZuluString());
    });

    test('someone only in Slack shows their Slack status and presence, no history is kept, and signing out of aiku counts for more than Slack', function () {
        \App\Models\Chat\SlackUser::create(['slack_id' => $slackId = 'UPRES'.strtoupper(\Illuminate\Support\Str::random(6)), 'email' => strtolower($this->other->email), 'user_id' => $this->other->id, 'data' => ['profile' => ['status_text' => 'Trade show', 'status_emoji' => ':airplane:', 'status_expiration' => 0]]]);
        config(['services.slack.notifications.bot_user_oauth_token' => 'xoxb-test']);
        \Illuminate\Support\Facades\Cache::forget('staff-slack-presence-cursor');
        \Illuminate\Support\Facades\Http::fake(fn ($request) => \Illuminate\Support\Facades\Http::response(['ok' => true, 'presence' => str_contains($request->url(), $slackId) ? 'active' : 'away']));
        $before = fn () => [DB::table('audits')->count(), DB::table('slack_sync_runs')->count(), (array) DB::table('users')->find($this->other->id)];
        $state  = $before();

        foreach ([['focus_minutes' => 60], ['focus_minutes' => 0], ['staff_status' => ['emoji' => '📅', 'text' => 'In a meeting']], ['staff_status' => null], ['quiet_hours' => ['from' => '22:00', 'to' => '07:00']], ['quiet_hours' => null]] as $change) {
            actingAs($this->other->refresh())->patchJson(route('grp.models.profile.update'), $change)->assertSessionHasNoErrors();
        }
        expect(DB::table('audits')->count())->toBe($state[0]);
        $state = $before();

        expect(\App\Actions\Chat\Staff\Presence\RefreshSlackPresence::run())->toBeGreaterThan(0);

        $row = presenceRow($this->user, $this->other);
        expect($row['slack_active'])->toBeTrue()
            ->and($row['status'])->toMatchArray(['emoji' => '✈️', 'text' => 'Trade show', 'until' => null])
            ->and($before())->toEqual($state);

        $presence  = \App\Actions\Chat\Staff\Presence\StaffPresence::class;
        $askSlack  = function () {
            \Illuminate\Support\Facades\Cache::forget('staff-slack-presence-cursor');
            \App\Actions\Chat\Staff\Presence\RefreshSlackPresence::run();
        };
        $presence::markActive($this->other->id, 'web-desk');
        $presence::markSignedOut($this->other->id, 'web-desk');
        $askSlack();
        expect(presenceRow($this->user, $this->other))->toMatchArray(['last_active_at' => null, 'slack_active' => false]);

        $presence::markActive($this->other->id, 'web-desk-again');
        $this->travel(16)->minutes();
        $askSlack();
        expect(presenceRow($this->user, $this->other)['slack_active'])->toBeTrue();
    });

    test('a change reaches the person\'s own tabs and devices only, and the minute refresh carries it too', function () {
        Event::fake([\App\Events\StaffPresenceChanged::class]);
        actingAs($this->other)->patchJson(route('grp.models.profile.update'), ['quiet_hours' => ['from' => '22:00', 'to' => '07:00']]);

        Event::assertDispatched(\App\Events\StaffPresenceChanged::class, fn ($event) => $event->broadcastOn()[0]->name === 'private-grp.personal.'.$this->other->id
            && $event->broadcastWith()['quiet_hours'] === ['from' => '22:00', 'to' => '07:00']);
        $me = actingAs($this->other->refresh())->getJson(route('grp.chat.staff.coworkers.index', ['presence' => 1]))->json('me');
        expect($me['quiet_hours'])->toEqual(['from' => '22:00', 'to' => '07:00'])->and($me['row']['id'])->toBe($this->other->id);
    });

    test('saving one of status and quiet hours leaves the other alone', function () {
        actingAs($this->other)->patchJson(route('grp.models.profile.update'), ['quiet_hours' => ['from' => '22:00', 'to' => '07:00']]);
        actingAs($this->other->refresh())->patchJson(route('grp.models.profile.update'), ['staff_status' => ['emoji' => '📅', 'text' => 'In a meeting']]);

        expect($this->other->refresh()->settings)->toMatchArray(['quiet_hours' => ['from' => '22:00', 'to' => '07:00']])
            ->and($this->other->settings['staff_status']['text'])->toBe('In a meeting');
    });

    test('bad settings of one person break nobody, and the raw settings door neither saves nor audits presence', function () {
        $audits = DB::table('audits')->count();
        foreach ([['quiet_hours' => ['from' => 'x', 'to' => 'y']], ['focus_until' => 'garbage'], ['staff_status' => ['text' => 'x']], ['staff_status.text' => 'x'], ['focus_until->x' => 'y']] as $settings) {
            actingAs($this->other->refresh())->patchJson(route('grp.models.profile.update'), ['settings' => $settings]);
        }
        expect(\Illuminate\Support\Arr::only($this->other->refresh()->settings, ['quiet_hours', 'focus_until', 'staff_status']))->toBe([])
            ->and(DB::table('audits')->count())->toBe($audits);

        $this->other->update(['settings' => [...$this->other->settings, 'quiet_hours' => ['from' => 'x', 'to' => '25:00'], 'focus_until' => 'garbage', 'staff_status' => ['text' => 'Hi', 'until' => 'nonsense']]]);
        expect(presenceRow($this->user, $this->other))->toMatchArray(['quiet_until' => null, 'status' => null])
            ->and($this->other->isFocusing())->toBeFalse();
    });

    test('a status end without a time zone is fixed to one moment, and words are refused', function () {
        actingAs($this->other)->patchJson(route('grp.models.profile.update'), ['staff_status' => ['text' => 'Away', 'until' => 'tomorrow']])->assertUnprocessable();
        actingAs($this->other)->patchJson(route('grp.models.profile.update'), ['staff_status' => ['text' => 'Away', 'until' => now()->addDay()->format('Y-m-d H:i')]]);
        expect($this->other->refresh()->settings['staff_status']['until'])->toEndWith('+00:00');
    });
});

test('a batch acknowledges only the conversations with something new, in the same few queries however many it names', function () {
    $third   = User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id, 'status' => true]);
    $quiet   = StoreStaffConversation::run($this->user, ['user_ids' => [$this->other->id, $third->id]]);
    $read    = StoreStaffConversation::run($third, ['user_ids' => [$this->other->id]]);
    $left    = StoreStaffConversation::run($this->user, ['user_ids' => [$this->other->id, $third->id], 'name' => 'Left behind']);
    SendStaffMessage::run($this->dm, $this->user, ['body' => 'new']);
    SendStaffMessage::run($read, $third, ['body' => 'already read']);
    MarkStaffConversationRead::run($read, $this->other);
    SendStaffMessage::run($quiet, $this->other, ['body' => 'my own']);
    SendStaffMessage::run($left, $this->user, ['body' => 'after I left']);
    $left->removeParticipants([$this->other->id]);

    DB::enableQueryLog();
    $moved   = MarkStaffConversationsDelivered::run($this->other, [$this->dm->ulid, $quiet->ulid, $read->ulid, $left->ulid, 'nonexistent']);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($moved)->toBe([$this->dm->ulid])
        ->and($queries)->toBeLessThanOrEqual(2)
        ->and(participantRow($this->dm, $this->other)->last_delivered_at)->not->toBeNull()
        ->and(participantRow($quiet, $this->other)->last_delivered_at)->toBeNull();
    Event::assertDispatchedTimes(StaffConversationDelivered::class, 1);
});
