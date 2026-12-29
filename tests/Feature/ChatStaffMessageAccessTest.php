<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Events\BroadcastPersonalNotification;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelMember;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\StaffMessageAccessRequest;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use App\Notifications\StaffMessageAccessNotification;
use Illuminate\Database\QueryException;
use App\Models\Chat\StaffMessageAccessView;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Config;
use Inertia\Testing\AssertableInertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    Event::fake([BroadcastPersonalNotification::class]);
    Notification::fake();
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
    $this->withoutVite();

    $s       = $this->s = Str::upper(Str::random(6));
    foreach (['asker', 'approver', 'subject', 'friend', 'outsider', 'clerk'] as $name) {
        $this->{$name} = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'contact_name' => "Person $name $s"]);
    }
    $this->asker->assignRole('group-admin');
    $this->approver->assignRole('group-admin');
    $this->clerk->assignRole('help-desk-clerk');

    foreach (['subject' => 'SUB', 'friend' => 'FRI'] as $name => $key) {
        SlackUser::create(['slack_id' => "U$key$s", 'user_id' => $this->{$name}->id, 'email' => $this->{$name}->email, 'real_name' => "$name $s"]);
    }
    SlackUser::create(['slack_id' => "UNOBODY$s", 'real_name' => 'Nobody In Aiku']);

    $conversation = function (array $users, string $type = 'dm') {
        $conversation = StaffConversation::create(['group_id' => $this->group->id, 'type' => $type]);
        $conversation->addParticipants(array_map(fn (User $user) => $user->id, $users));

        return $conversation;
    };
    $say = fn (StaffConversation $conversation, User $user, string $body, array $attributes = []) => StaffMessage::forceCreate(['staff_conversation_id' => $conversation->id, 'user_id' => $user->id, 'body' => $body, ...$attributes]);

    $this->dm           = $conversation([$this->subject, $this->friend]);
    $this->dmMessage    = $say($this->dm, $this->subject, 'subject to friend');
    $this->dmDeleted    = $say($this->dm, $this->friend, 'friend deleted this', ['deleted_at' => now()]);
    $this->dmOld        = $say($this->dm, $this->subject, 'before the period', ['created_at' => now()->subYear()]);
    $this->otherDm      = $conversation([$this->friend, $this->outsider]);
    $say($this->otherDm, $this->friend, 'not about the subject');

    $channel = function (string $key, array $attributes, array $members) use ($s) {
        $channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "C$key$s", 'name' => strtolower("$key-$s"), ...$attributes]);
        foreach ($members as $member) {
            SlackChannelMember::create(['slack_channel_id' => $channel->id, 'slack_user_id' => $member]);
        }

        return $channel;
    };
    $slack = fn (SlackChannel $channel, string $author, string $text, array $attributes = []) => SlackMessage::forceCreate(['slack_channel_id' => $channel->id, 'ts' => uniqid('', true), 'slack_user_id' => $author, 'text' => $text, 'sent_at' => now(), ...$attributes]);

    $this->slackDm      = $channel('DM', ['is_private' => true, 'is_public' => false, 'direct_type' => 'mpim'], ["USUB$s", "UFRI$s", "UNOBODY$s"]);
    $this->slackDmMine  = $slack($this->slackDm, "USUB$s", 'slack held words', ['deleted_at' => now()]);
    $this->slackDmTheir = $slack($this->slackDm, "UFRI$s", 'slack friend words');
    $this->public       = $channel('PUB', ['is_public' => true], ["USUB$s", "UFRI$s"]);
    $this->publicGone   = $slack($this->public, "USUB$s", 'public deleted', ['deleted_at' => now()]);
    $slack($this->public, "USUB$s", 'public live');
    $slack($this->public, "UFRI$s", 'public friend deleted', ['deleted_at' => now()]);
    $this->strangers = $channel('STR', ['is_private' => true, 'is_public' => false], ["UFRI$s"]);
    $slack($this->strangers, "UFRI$s", 'not about the subject either');

    $this->payload = [
        'subject_user_id' => $this->subject->id,
        'reason'          => 'formal_investigation',
        'reason_details'  => 'Case 42, complaint received in writing',
        'sources'         => ['verba', 'slack'],
        'period_from'     => now()->subWeek()->toDateString(),
        'period_to'       => now()->addDay()->toDateString(),
    ];
    $this->ask = function (array $overrides = []) {
        actingAs($this->asker)->postJson(route('grp.chat.staff.access.store'), [...$this->payload, ...$overrides])->assertCreated();

        return StaffMessageAccessRequest::where('subject_user_id', $this->subject->id)->latest('id')->firstOrFail();
    };
    $this->approve = fn (StaffMessageAccessRequest $request) => actingAs($this->approver)->postJson(route('grp.chat.staff.access.approve', $request));
    $this->open    = fn (StaffMessageAccessRequest $request, string $source, int $id) => actingAs($this->asker)->getJson(route('grp.chat.staff.access.conversations.show', [$request, $source, $id]));
});

test('only a group administrator asks, and only a second one, who is not the person concerned, approves', function () {
    actingAs($this->clerk)->postJson(route('grp.chat.staff.access.store'), $this->payload)->assertForbidden();
    actingAs($this->asker)->postJson(route('grp.chat.staff.access.store'), [...$this->payload, 'reason' => 'curiosity'])->assertJsonValidationErrors('reason');
    actingAs($this->asker)->postJson(route('grp.chat.staff.access.store'), [...$this->payload, 'tell_forbidden' => true])->assertJsonValidationErrors('tell_forbidden_basis');
    actingAs($this->asker)->postJson(route('grp.chat.staff.access.store'), [...$this->payload, 'subject_user_id' => $this->asker->id])->assertJsonValidationErrors('subject_user_id');

    $this->subject->assignRole('group-admin');
    $request = ($this->ask)();
    Notification::assertSentToTimes($this->approver, StaffMessageAccessNotification::class, 1);
    Notification::assertNotSentTo([$this->asker, $this->subject, $this->clerk], StaffMessageAccessNotification::class);
    ($this->open)($request, 'verba', $this->dm->id)->assertForbidden();
    actingAs($this->asker)->postJson(route('grp.chat.staff.access.approve', $request))->assertForbidden();
    actingAs($this->clerk)->postJson(route('grp.chat.staff.access.approve', $request))->assertForbidden();

    $this->approver->borrowPermissionsFrom(null);
    $this->clerk->borrowPermissionsFrom($this->approver);
    expect(StaffMessageAccessRequest::isOwnGroupAdmin($this->clerk))->toBeFalse();
    $this->approver->borrowPermissionsFrom($this->asker);
    expect(StaffMessageAccessRequest::isOwnGroupAdmin($this->approver))->toBeFalse();
    $this->approver->borrowPermissionsFrom(null);

    actingAs($this->subject)->postJson(route('grp.chat.staff.access.approve', $request))->assertNotFound();
    actingAs($this->subject)->get(route('grp.chat.staff.access.show', $request))->assertNotFound();
    actingAs($this->subject)->get(route('grp.chat.staff.access.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Chat/StaffMessageAccess')->where('requests.data', fn ($rows) => !collect($rows)->contains('id', $request->ulid)));
    actingAs($this->clerk)->get(route('grp.chat.staff.access.index'))->assertForbidden();
    actingAs($this->clerk)->get(route('grp.chat.staff.access.show', $request))->assertForbidden();
    actingAs($this->approver)->get(route('grp.chat.staff.access.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('requests.data.0.id', $request->ulid)->where('requests.data.0.status', 'pending')->has('people'));
    actingAs($this->approver)->get(route('grp.chat.staff.access.show', $request))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Chat/StaffMessageAccessRequest')->where('access_request.can_approve', true)->where('access_request.can_read', false)->has('looks.data', 0));
    expect(fn () => DB::transaction(fn () => $request->fresh()->update(['status' => 'approved', 'approved_by_user_id' => $this->asker->id])))->toThrow(QueryException::class);

    Notification::assertNotSentTo($this->subject, StaffMessageAccessNotification::class);
    ($this->approve)($request)->assertOk()->assertJsonPath('status', 'approved');
    ($this->approve)($request)->assertJsonValidationErrors('status');

    Notification::assertSentToTimes($this->subject, StaffMessageAccessNotification::class, 1);
    Notification::assertSentToTimes($this->asker, StaffMessageAccessNotification::class, 1);
    expect($request->refresh()->subject_told_at)->not->toBeNull()
        ->and((int) round($request->approved_at->diffInHours($request->expires_at)))->toBe(StaffMessageAccessRequest::ACCESS_HOURS)
        ->and(DB::table('staff_message_access_views')->where('staff_message_access_request_id', $request->id)->count())->toBe(0);
});

test('accounts that tools sign in with never count, even as group administrators', function () {
    $tool = User::where('group_id', $this->group->id)->whereRaw('lower(username) = ?', ['wayan'])->first()
        ?? User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'username' => 'wayan']);
    $tool->assignRole('group-admin');

    actingAs($tool)->postJson(route('grp.chat.staff.access.store'), $this->payload)->assertForbidden();
    $request = ($this->ask)();
    actingAs($tool)->postJson(route('grp.chat.staff.access.approve', $request))->assertForbidden();
    actingAs($tool)->postJson(route('grp.chat.staff.access.end', $request))->assertForbidden();
    actingAs($tool)->get(route('grp.chat.staff.access.index'))->assertForbidden();

    Notification::assertNotSentTo($tool, StaffMessageAccessNotification::class);
    Notification::assertSentToTimes($this->approver, StaffMessageAccessNotification::class, 1);
    expect($request->refresh()->status)->toBe('pending');
});

test('an approved request opens what is in scope to who asked, records every look and tells the members once', function () {
    $request = ($this->ask)();
    ($this->approve)($request)->assertOk();

    actingAs($this->approver)->getJson(route('grp.chat.staff.access.conversations.index', $request))->assertForbidden();
    $listed = collect(actingAs($this->asker)->getJson(route('grp.chat.staff.access.conversations.index', $request))->assertOk()->json('data'));
    expect($listed->map(fn (array $row) => $row['source'].$row['id'])->sort()->values()->all())
        ->toBe(collect(['verba'.$this->dm->id, 'slack'.$this->slackDm->id, 'slack'.$this->public->id])->sort()->values()->all());
    Notification::assertNotSentTo($this->friend, StaffMessageAccessNotification::class);

    $reads    = $this->dm->participants()->pluck('staff_conversation_participants.last_read_at')->all();
    $response = ($this->open)($request, 'verba', $this->dm->id)->assertOk();
    expect($response->json('data.*.text'))->toBe(['subject to friend', 'friend deleted this'])
        ->and($response->json('data.1.deleted_at'))->not->toBeNull()
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($this->dm->participants()->pluck('staff_conversation_participants.last_read_at')->all())->toBe($reads);

    expect(($this->open)($request, 'slack', $this->slackDm->id)->assertOk()->json('data.*.text'))->toBe(['slack held words', 'slack friend words'])
        ->and(($this->open)($request, 'slack', $this->public->id)->assertOk()->json('data.*.text'))->toBe(['public deleted']);
    ($this->open)($request, 'verba', $this->otherDm->id)->assertNotFound();
    ($this->open)($request, 'slack', $this->strangers->id)->assertNotFound();

    Notification::assertSentToTimes($this->friend, StaffMessageAccessNotification::class, 1);
    Notification::assertSentToTimes($this->subject, StaffMessageAccessNotification::class, 1);
    Notification::assertNotSentTo($this->outsider, StaffMessageAccessNotification::class);
    Notification::assertSentTo($this->friend, StaffMessageAccessNotification::class, fn (StaffMessageAccessNotification $notice) => !str_contains($notice->body, 'subject to friend') && !str_contains($notice->body, 'Case 42') && !str_contains($notice->body, $this->subject->contact_name));

    actingAs($this->asker)->get(route('grp.chat.staff.access.show', $request))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('access_request.can_read', true)->has('looks.data', 4)
            ->where('looks.data.3.source', null)
            ->where('looks.data.2.by', $this->asker->contact_name)
            ->where('looks.data.2.told', [$this->friend->contact_name])
            ->where('looks.data.2.messages', 2)
            ->where('looks.data.1.untold', 1));

    actingAs($this->approver)->get(route('grp.chat.staff.access.show', $request))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('looks.data.2.conversation', null)->where('looks.data.2.told', [])->where('looks.data.2.told_count', 1));

    $views = StaffMessageAccessView::where('staff_message_access_request_id', $request->id)->orderBy('id')->get();
    expect($views)->toHaveCount(4)
        ->and($views[1]->user_id)->toBe($this->asker->id)
        ->and($views[1]['message_ids'])->toBe([$this->dmMessage->id, $this->dmDeleted->id])
        ->and($views[1]['told_user_ids'])->toBe([$this->friend->id])
        ->and($views[2]['untold_slack_user_ids'])->toBe(["UNOBODY{$this->s}"])
        ->and($views[3]['message_ids'])->toBe([$this->publicGone->id])
        ->and(fn () => DB::transaction(fn () => DB::table('staff_message_access_views')->where('staff_message_access_request_id', $request->id)->delete()))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('staff_message_access_views')->where('staff_message_access_request_id', $request->id)->update(['message_ids' => '[]'])))->toThrow(QueryException::class);
});

test('access ends on time, when closed and when who asked stops being a group administrator', function () {
    $request = ($this->ask)(['sources' => ['verba']]);
    ($this->approve)($request)->assertOk();
    ($this->open)($request, 'slack', $this->slackDm->id)->assertNotFound();
    ($this->open)($request, 'verba', $this->dm->id)->assertOk();

    $this->travel(StaffMessageAccessRequest::ACCESS_HOURS + 1)->hours();
    ($this->open)($request, 'verba', $this->dm->id)->assertForbidden();
    $this->travelBack();

    $this->asker->removeRole('group-admin');
    ($this->open)($request, 'verba', $this->dm->id)->assertForbidden();
    $this->asker->assignRole('group-admin');

    actingAs($this->approver)->postJson(route('grp.chat.staff.access.end', $request))->assertOk()->assertJsonPath('status', 'closed');
    ($this->open)($request, 'verba', $this->dm->id)->assertForbidden();

    $refused = ($this->ask)();
    actingAs($this->approver)->postJson(route('grp.chat.staff.access.end', $refused))->assertOk()->assertJsonPath('status', 'refused');
    ($this->approve)($refused)->assertJsonValidationErrors('status');
});

test('nobody is told when the law forbids it, and the record is still kept', function () {
    $request = ($this->ask)(['tell_forbidden' => true, 'tell_forbidden_basis' => 'Court order 7 forbids disclosure']);
    ($this->approve)($request)->assertOk();
    ($this->open)($request, 'verba', $this->dm->id)->assertOk();
    ($this->open)($request, 'slack', $this->slackDm->id)->assertOk();

    Notification::assertNotSentTo([$this->subject, $this->friend], StaffMessageAccessNotification::class);
    expect($request->refresh()->subject_told_at)->toBeNull()
        ->and(DB::table('staff_message_access_views')->where('staff_message_access_request_id', $request->id)->count())->toBe(2);
});

test('the notice really reaches the bell and the mail of the person, who has left', function () {
    config(['mail.default' => 'array']);
    Notification::swap(new ChannelManager(app()));
    $this->subject->forceFill(['status' => false])->saveQuietly();

    ($this->approve)(($this->ask)())->assertOk();

    expect($this->subject->notifications()->pluck('data')->pluck('type')->all())->toBe(['staff_message_access'])
        ->and(collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($sent) => $sent->getOriginalMessage()->getSubject()))->toContain('Your messages can be opened');
});
