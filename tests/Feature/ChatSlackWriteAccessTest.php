<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage;
use App\Models\Chat\StaffMessageSchedule;
use App\Actions\Chat\Staff\Slack\AnnounceSlackPrivateMessage;
use App\Actions\Chat\Staff\Slack\CopySlackMessageFile;
use App\Actions\Chat\Staff\Slack\StoreSlackMessageReaction;
use App\Actions\Chat\Staff\Slack\StoreSlackPrivateMessage;
use App\Actions\Chat\Staff\Slack\Write\SendSlackMessage;
use App\Events\SlackChannelMessageChanged;
use App\Events\SlackDirectMessageChanged;
use App\Models\Chat\SlackFile;
use App\Models\Chat\SlackMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use App\Events\BroadcastPersonalNotification;
use App\Actions\Chat\Staff\Slack\LinkSlackUsers;
use App\Actions\Chat\Staff\Slack\StoreSlackUser;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteClient;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteException;
use App\Actions\Chat\Staff\Slack\Write\StartSlackConnection;
use App\Actions\Chat\Staff\Slack\Write\StartSlackPrivateConnection;
use App\Actions\SysAdmin\User\UI\GetLoggedUser;
use App\Actions\SysAdmin\User\UpdateUser;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackConnection;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Decorators\JobDecorator;

use function Pest\Laravel\actingAs;

beforeAll(function () {
    loadDBWithShop();
});

afterEach(function () {
    SlackWriteAccess::$opsDeadlineOverride = '2999-01-01';
    SlackWriteAccess::$opsRehearsalOverride = '2999-01-01';
});

beforeEach(function () {
    SlackWriteAccess::$opsDeadlineOverride = '2999-01-01';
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
    Config::set('services.slack.client_id', 'client-id-test');
    Config::set('services.slack.client_secret', 'client-secret-test');
    Config::set('services.slack.team_id', 'TOURTEAM');
    Http::preventStrayRequests();

    $this->token = 'xoxp-test-'.Str::random(24);

    $this->makeUser = function (?string $role = 'help-desk-clerk', bool $linked = true): User {
        $user = User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id]);
        if ($role) {
            $user->assignRole($role);
        }
        if ($linked) {
            SlackUser::create(['slack_id' => 'UW'.Str::upper(Str::random(9)), 'name' => 'person.'.$user->id, 'display_name' => 'Person '.$user->id, 'email' => $user->email, 'user_id' => $user->id]);
        }

        return $user;
    };

    $this->slackIdOf = fn (User $user): string => SlackUser::where('user_id', $user->id)->value('slack_id');

    $this->connect = function (User $user, array $overrides = []): SlackConnection {
        return SlackConnection::create(array_merge([
            'user_id'       => $user->id,
            'slack_user_id' => ($this->slackIdOf)($user),
            'team_id'       => 'TOURTEAM',
            'token'         => $this->token,
            'scopes'        => implode(',', SlackWriteAccess::USER_SCOPES),
            'connected_at'  => now(),
        ], $overrides));
    };

    $this->fakeSlack = function (User $user, array $authedUser = [], string $teamId = 'TOURTEAM'): void {
        Http::fake([
            'slack.com/api/oauth.v2.access' => Http::response([
                'ok'          => true,
                'team'        => ['id' => $teamId],
                'authed_user' => array_merge(['id' => ($this->slackIdOf)($user), 'scope' => implode(',', SlackWriteAccess::USER_SCOPES), 'access_token' => $this->token, 'token_type' => 'user'], $authedUser),
            ]),
            'slack.com/api/auth.revoke' => Http::response(['ok' => true, 'revoked' => true]),
        ]);
    };

    $this->startAndGetState = function (User $user): string {
        $response = actingAs($user)->get(route('grp.chat.staff.slack.connect.start'));
        $response->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        expect($response->headers->get('Location'))->toStartWith('https://slack.com/oauth/v2/authorize?')
            ->and($query['user_scope'])->toBe(implode(',', SlackWriteAccess::USER_SCOPES))
            ->and($query)->not->toHaveKey('scope')
            ->and($query['client_id'])->toBe('client-id-test')
            ->and($query['redirect_uri'])->toBe(StartSlackConnection::redirectUri())
            ->and(parse_url($query['redirect_uri'], PHP_URL_HOST))->toBe(parse_url(route('grp.profile.edit'), PHP_URL_HOST))
            ->and(parse_url($query['redirect_uri'], PHP_URL_PATH))->toBe('/vx/slack-connect/callback')
            ->and($query['state'])->toBe(session(StartSlackConnection::STATE_KEY)['value']);

        return $query['state'];
    };
});

test('connecting stores the Slack token encrypted and never shows it, and a replayed state stores nothing more', function () {
    $user = ($this->makeUser)();
    ($this->fakeSlack)($user);
    $state = ($this->startAndGetState)($user);

    $callback = actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-1', 'state' => $state]));
    $callback->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::NOTICE_KEY)->assertSessionMissing(StartSlackConnection::STATE_KEY);
    expect($callback->getContent())->not->toContain($this->token);

    $connection = SlackConnection::where('user_id', $user->id)->first();
    $stored     = DB::table('slack_connections')->where('user_id', $user->id)->value('token');
    expect($connection->token)->toBe($this->token)
        ->and($stored)->not->toContain($this->token)
        ->and($connection->slack_user_id)->toBe(($this->slackIdOf)($user))
        ->and($connection->team_id)->toBe('TOURTEAM')
        ->and($connection->scopes)->toBe(implode(',', SlackWriteAccess::USER_SCOPES))
        ->and($connection->isLive())->toBeTrue()
        ->and($connection->toArray())->not->toHaveKey('token')
        ->and($connection->toJson())->not->toContain($this->token)
        ->and(SlackWriteAccess::reasonUnavailable($user))->toBeNull()
        ->and(SlackWriteClient::for($user))->toBeInstanceOf(SlackWriteClient::class);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/oauth.v2.access'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('client-id-test:client-secret-test'))
        && $request['code'] === 'code-1'
        && $request['redirect_uri'] === StartSlackConnection::redirectUri());

    $page = actingAs($user)->get(route('grp.profile.edit'));
    $page->assertOk()->assertInertia(fn (AssertableInertia $inertia) => $inertia
        ->where('formData.blueprint', function ($blueprint) {
            $field = collect($blueprint)->pluck('fields')->map(fn ($fields) => $fields['slack_connection'] ?? null)->filter()->first();

            return $field['connection']['state'] === 'connected' && str_starts_with($field['connection']['slack_name'], 'Person ');
        }));
    expect($page->getContent())->not->toContain($this->token)->not->toContain($stored);

    $replay = actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-2', 'state' => $state]));
    $replay->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY);
    Http::assertSentCount(1);
});

test('a callback that cannot be trusted stores nothing and explains itself on the settings screen', function (string $case) {
    $user  = ($this->makeUser)();
    $other = ($this->makeUser)();
    match ($case) {
        'wrong team'   => ($this->fakeSlack)($user, [], 'TOTHERTEAM'),
        'wrong person' => ($this->fakeSlack)($user, ['id' => ($this->slackIdOf)($other)]),
        'rotating'     => ($this->fakeSlack)($user, ['refresh_token' => 'xoxe-1-refresh', 'expires_in' => 43200]),
        'fewer scopes' => ($this->fakeSlack)($user, ['scope' => 'chat:write']),
        'refused'      => Http::fake(['slack.com/api/oauth.v2.access' => Http::response(['ok' => false, 'error' => 'invalid_code'])]),
        default        => ($this->fakeSlack)($user),
    };
    $state = ($this->startAndGetState)($user);

    $query = match ($case) {
        'bad state' => ['code' => 'code-1', 'state' => 'not-'.$state],
        'no state'  => ['code' => 'code-1'],
        'denied'    => ['error' => 'access_denied', 'state' => $state],
        default     => ['code' => 'code-1', 'state' => $state],
    };
    $response = actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', $query));

    $response->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY)->assertSessionMissing(StartSlackConnection::STATE_KEY);
    expect(SlackConnection::where('user_id', $user->id)->exists())->toBeFalse()
        ->and(SlackConnection::where('user_id', $other->id)->exists())->toBeFalse()
        ->and(session(StartSlackConnection::ERROR_KEY))->not->toContain($this->token)
        ->and($user->refresh()->settings['slack_connect_failure']['reason'] ?? null)->toBe($case === 'denied' ? null : session(StartSlackConnection::ERROR_KEY));

    if ($case === 'wrong person') {
        $signedIn = SlackUser::where('user_id', $other->id)->first();
        $linked   = SlackUser::where('user_id', $user->id)->first();
        expect(session(StartSlackConnection::ERROR_KEY))->toContain(($signedIn->real_name ?: $signedIn->name))->toContain(($linked->real_name ?: $linked->name));
    }
    if (in_array($case, ['bad state', 'no state', 'denied'])) {
        Http::assertNothingSent();
    }
    if (in_array($case, ['wrong team', 'wrong person', 'rotating', 'fewer scopes'])) {
        Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/auth.revoke' && $request->hasHeader('Authorization', 'Bearer '.$this->token));
    }

    actingAs($user)->get(route('grp.profile.edit'))->assertOk()->assertInertia(fn (AssertableInertia $inertia) => $inertia
        ->where('formData.blueprint', fn ($blueprint) => collect($blueprint)->pluck('fields')->contains(fn ($fields) => ($fields['slack_connection']['connection']['state'] ?? null) === 'none')));
})->with(['bad state', 'no state', 'wrong team', 'wrong person', 'denied', 'rotating', 'fewer scopes', 'refused']);

test('a state made for one person is refused for another, and an expired one too', function () {
    $user  = ($this->makeUser)();
    $other = ($this->makeUser)();
    ($this->fakeSlack)($other);
    $state = ($this->startAndGetState)($user);

    actingAs($other)->withSession([StartSlackConnection::STATE_KEY => session(StartSlackConnection::STATE_KEY)])
        ->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-1', 'state' => $state]))
        ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY);

    actingAs($other)->withSession([StartSlackConnection::STATE_KEY => ['value' => 'expired-state', 'user_id' => $other->id, 'expires_at' => now()->subMinute()->timestamp]])
        ->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-1', 'state' => 'expired-state']))
        ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY);

    expect(SlackConnection::whereIn('user_id', [$user->id, $other->id])->exists())->toBeFalse();
    Http::assertNothingSent();
});

test('any active staff member linked to a Slack person can connect, one who is not linked cannot', function () {
    $staff = ($this->makeUser)(null);
    expect(SlackWriteAccess::allows($staff))->toBeTrue();
    actingAs($staff)->get(route('grp.profile.edit'))->assertOk()->assertInertia(fn (AssertableInertia $inertia) => $inertia
        ->where('formData.blueprint', fn ($blueprint) => collect($blueprint)->pluck('fields')->contains(fn ($fields) => isset($fields['slack_connection']))));

    $unlinkedStaff = ($this->makeUser)(null, false);
    actingAs($unlinkedStaff)->get(route('grp.chat.staff.slack.connect.start'))->assertForbidden();
    actingAs($unlinkedStaff)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'c', 'state' => 's']))->assertForbidden();
    actingAs($unlinkedStaff)->get(route('grp.profile.edit'))->assertOk()->assertInertia(fn (AssertableInertia $inertia) => $inertia
        ->where('formData.blueprint', fn ($blueprint) => !collect($blueprint)->pluck('fields')->contains(fn ($fields) => isset($fields['slack_connection']))));
    expect(SlackWriteAccess::allows($unlinkedStaff))->toBeFalse()
        ->and(SlackWriteAccess::reasonUnavailable($unlinkedStaff))->toBeString();

    $unlinked = ($this->makeUser)('help-desk-clerk', false);
    actingAs($unlinked)->get(route('grp.chat.staff.slack.connect.start'))
        ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY);

    Config::set('services.slack.client_secret', null);
    actingAs(($this->makeUser)())->get(route('grp.chat.staff.slack.connect.start'))
        ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY);
    Http::assertNothingSent();
});

test('the write client exists only for a linked person with a live connection on a machine allowed to write', function () {
    $engineer = ($this->makeUser)();
    expect(SlackWriteClient::for($engineer))->toBeNull()
        ->and(SlackWriteAccess::reasonUnavailable($engineer))->toContain('Connect');

    $connection = ($this->connect)($engineer);
    expect(SlackWriteClient::for($engineer))->toBeInstanceOf(SlackWriteClient::class)
        ->and(SlackWriteAccess::reasonUnavailable($engineer))->toBeNull();

    $staff = ($this->makeUser)(null);
    ($this->connect)($staff);
    expect(SlackWriteClient::for($staff))->toBeInstanceOf(SlackWriteClient::class);

    $environment = app()->environment();
    app()->instance('env', 'local');
    try {
        expect(SlackWriteClient::for($engineer))->toBeNull()
            ->and(SlackWriteAccess::reasonUnavailable($engineer))->toContain('switched off');
    } finally {
        app()->instance('env', $environment);
    }

    $connection->update(['needs_reconnect' => true]);
    expect(SlackWriteClient::for($engineer))->toBeNull()
        ->and(SlackWriteAccess::reasonUnavailable($engineer))->toContain('Reconnect');

    $connection->update(['needs_reconnect' => false, 'revoked_at' => now()]);
    expect(SlackWriteClient::for($engineer))->toBeNull();

    $connection->update(['revoked_at' => null, 'scopes' => 'chat:write']);
    expect(SlackWriteClient::for($engineer))->toBeNull()
        ->and(SlackWriteAccess::reasonUnavailable($engineer))->toContain('Reconnect')
        ->and($connection->refresh()->needs_reconnect)->toBeFalse();
    actingAs($engineer)->get(route('grp.profile.edit'))->assertOk()->assertInertia(fn (AssertableInertia $inertia) => $inertia
        ->where('formData.blueprint', fn ($blueprint) => collect($blueprint)->pluck('fields')->contains(fn ($fields) => ($fields['slack_connection']['connection']['state'] ?? null) === 'reconnect')));

    $connection->update(['scopes' => implode(',', SlackWriteAccess::USER_SCOPES)]);
    DB::table('slack_connections')->where('id', $connection->id)->update(['token' => 'encrypted-with-another-key']);
    expect(SlackWriteClient::for($engineer))->toBeNull()
        ->and($connection->refresh()->needs_reconnect)->toBeTrue()
        ->and(SlackWriteAccess::reasonUnavailable($engineer))->toContain('Reconnect');
    DB::table('slack_connections')->where('id', $connection->id)->update(['token' => encrypt($this->token, false), 'needs_reconnect' => false]);
    expect(SlackWriteClient::for($engineer))->toBeInstanceOf(SlackWriteClient::class);

    $connection->update(['revoked_at' => null]);
    $engineer->update(['status' => false]);
    expect(SlackWriteClient::for($engineer->refresh()))->toBeNull();
});

test('the write client posts as the person, gives up at once on a rate limit and flags a refused token for reconnection', function () {
    $engineer   = ($this->makeUser)();
    $connection = ($this->connect)($engineer);

    Http::fake(['slack.com/api/pins.add' => Http::response(['ok' => false, 'error' => 'ratelimited'], 429, ['Retry-After' => '120'])]);
    expect(fn () => SlackWriteClient::for($engineer)->call('pins.add', ['channel' => 'C1']))
        ->toThrow(fn (SlackWriteException $exception) => expect($exception->slackError)->toBe('ratelimited'))
        ->and($connection->refresh()->needs_reconnect)->toBeFalse();
    Http::assertSentCount(1);

    Http::fake(['slack.com/api/chat.postMessage' => Http::response(['ok' => true, 'ts' => '1790000000.000100'])]);
    $answer = SlackWriteClient::for($engineer)->call('chat.postMessage', ['channel' => 'C1', 'text' => 'hello', 'blocks' => [['type' => 'section']], 'unfurl_links' => false, 'thread_ts' => null]);
    expect($answer['ts'])->toBe('1790000000.000100');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/chat.postMessage'
        && $request->hasHeader('Authorization', 'Bearer '.$this->token)
        && $request['text'] === 'hello'
        && $request['blocks'] === '[{"type":"section"}]'
        && $request['unfurl_links'] === 'false'
        && !isset($request['thread_ts'])
        && !str_contains($request->body(), $this->token));

    Http::fake(['slack.com/api/chat.update' => Http::response(['ok' => false, 'error' => 'cant_update_message'])]);
    expect(fn () => SlackWriteClient::for($engineer)->call('chat.update', ['channel' => 'C1', 'ts' => '1.1', 'text' => 'x']))
        ->toThrow(fn (SlackWriteException $exception) => expect($exception->slackError)->toBe('cant_update_message'))
        ->and($connection->refresh()->needs_reconnect)->toBeFalse();

    Http::fake(['slack.com/api/reactions.add' => Http::response(['ok' => false, 'error' => 'invalid_auth'])]);
    $client = SlackWriteClient::for($engineer);
    try {
        $client->call('reactions.add', ['channel' => 'C1', 'timestamp' => '1.1', 'name' => 'thumbsup']);
        $this->fail('The refused token did not throw');
    } catch (SlackWriteException $exception) {
        expect($exception->slackError)->toBe('invalid_auth')
            ->and($exception->getMessage())->not->toContain($this->token);
    }
    expect($connection->refresh()->needs_reconnect)->toBeTrue()
        ->and(SlackWriteClient::for($engineer))->toBeNull();
});

test('disconnecting withdraws the permission at Slack and clears the token, even when Slack cannot be reached', function () {
    $engineer   = ($this->makeUser)();
    $connection = ($this->connect)($engineer);
    Http::fake(['slack.com/api/auth.revoke' => Http::response(['ok' => true, 'revoked' => true])]);

    actingAs($engineer)->delete(route('grp.chat.staff.slack.connect.delete'))
        ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::NOTICE_KEY);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/auth.revoke'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer '.$this->token)
        && !str_contains($request->body(), $this->token));
    expect(DB::table('slack_connections')->where('id', $connection->id)->value('token'))->toBeNull()
        ->and($connection->refresh()->revoked_at)->not->toBeNull()
        ->and(SlackWriteClient::for($engineer))->toBeNull();

    $second           = ($this->makeUser)();
    $secondConnection = ($this->connect)($second);
    Http::fake(['slack.com/api/auth.revoke' => fn () => throw new Illuminate\Http\Client\ConnectionException('down')]);
    actingAs($second)->delete(route('grp.chat.staff.slack.connect.delete'))
        ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))
        ->assertSessionHas(StartSlackConnection::NOTICE_KEY, fn (string $notice) => str_contains($notice, 'could not be reached'));
    expect(DB::table('slack_connections')->where('id', $secondConnection->id)->value('token'))->toBeNull();

    $third           = ($this->makeUser)();
    $thirdConnection = ($this->connect)($third);
    DB::table('slack_connections')->where('id', $thirdConnection->id)->update(['token' => 'not-encrypted-with-this-key']);
    actingAs($third)->delete(route('grp.chat.staff.slack.connect.delete'))->assertRedirect(route('grp.profile.edit', ['section' => 'slack']));
    expect(DB::table('slack_connections')->where('id', $thirdConnection->id)->value('token'))->toBeNull();
});

test('deactivating a user withdraws their Slack permission', function () {
    $engineer   = ($this->makeUser)();
    $connection = ($this->connect)($engineer);
    Http::fake(['slack.com/api/auth.revoke' => Http::response(['ok' => true, 'revoked' => true])]);

    UpdateUser::make()->action($engineer, ['status' => false]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/auth.revoke');
    expect(DB::table('slack_connections')->where('id', $connection->id)->value('token'))->toBeNull();
});

test('a machine that is not production never connects, and disconnects only locally', function () {
    $engineer   = ($this->makeUser)();
    $connected  = ($this->makeUser)();
    $connection = ($this->connect)($connected);
    ($this->fakeSlack)($engineer);
    $environment = app()->environment();

    foreach (['local', 'staging'] as $machine) {
        app()->instance('env', $machine);
        try {
            actingAs($engineer)->get(route('grp.chat.staff.slack.connect.start'))
                ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))
                ->assertSessionHas(StartSlackConnection::ERROR_KEY)->assertSessionMissing(StartSlackConnection::STATE_KEY);

            actingAs($engineer)->withSession([StartSlackConnection::STATE_KEY => ['value' => 'state-1', 'user_id' => $engineer->id, 'expires_at' => now()->addMinutes(5)->timestamp]])
                ->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-1', 'state' => 'state-1']))
                ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY);
            expect(SlackConnection::where('user_id', $engineer->id)->exists())->toBeFalse();
        } finally {
            app()->instance('env', $environment);
        }
    }

    app()->instance('env', 'local');
    try {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        actingAs($connected)->delete(route('grp.chat.staff.slack.connect.delete'))
            ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))
            ->assertSessionHas(StartSlackConnection::NOTICE_KEY, fn (string $notice) => str_contains($notice, 'this machine'));
    } finally {
        app()->instance('env', $environment);
    }
    expect(DB::table('slack_connections')->where('id', $connection->id)->value('token'))->toBeNull();
    Http::assertNothingSent();
});

test('the connect routes have their own small limit', function () {
    $engineer = ($this->makeUser)('help-desk-clerk', false);
    foreach (range(1, 10) as $ignored) {
        actingAs($engineer)->get(route('grp.chat.staff.slack.connect.start'))->assertRedirect();
    }
    actingAs($engineer)->get(route('grp.chat.staff.slack.connect.start'))->assertStatus(429);
    actingAs($engineer)->delete(route('grp.chat.staff.slack.connect.delete'))->assertStatus(429);
});

test('a Slack person linked by hand counts although the emails differ, and the nightly people sync keeps the link', function () {
    $user  = ($this->makeUser)(linked: false);
    $by    = ($this->makeUser)(linked: false);
    $slack = SlackUser::create(['slack_id' => 'UH'.Str::upper(Str::random(9)), 'name' => 'hand.'.$user->id, 'email' => 'other.'.$user->id.'@example.com']);

    expect(SlackChannel::linkedSlackPerson($user))->toBeNull();

    LinkSlackUsers::make()->link($slack, $user, $by);

    expect(SlackChannel::linkedSlackPerson($user)?->is($slack))->toBeTrue()
        ->and($slack->fresh()->link_confirmed_by_user_id)->toBe($by->id)
        ->and($user->fresh()->slack_user_id)->toBe($slack->slack_id);

    StoreSlackUser::run(['id' => $slack->slack_id, 'name' => $slack->name, 'profile' => ['email' => $slack->email]]);

    expect($slack->fresh()->user_id)->toBe($user->id)
        ->and(SlackChannel::linkedSlackPerson($user)?->is($slack))->toBeTrue();
});

test('a Slack account still in use never matches an aiku user who left, by Slack id or email, while a deleted one keeps its leaver, HELP-5367', function () {
    $leaver = ($this->makeUser)(linked: false);
    $slack  = SlackUser::create(['slack_id' => 'UL'.Str::upper(Str::random(9)), 'name' => 'shared.'.$leaver->id, 'email' => $leaver->email, 'user_id' => $leaver->id]);
    $leaver->update(['status' => false, 'slack_user_id' => $slack->slack_id]);
    $member = ['id' => $slack->slack_id, 'name' => $slack->name, 'profile' => ['email' => $slack->email]];

    StoreSlackUser::run($member + ['deleted' => true]);
    expect($slack->fresh()->user_id)->toBe($leaver->id);

    StoreSlackUser::run($member);
    expect($slack->fresh()->user_id)->toBeNull();

    $leaver->update(['slack_user_id' => null]);
    StoreSlackUser::run($member);
    expect($slack->fresh()->user_id)->toBeNull();
});

test('slack:link-users writes nothing without --confirm, refuses ambiguous pairs and can undo a link', function () {
    $user    = ($this->makeUser)(linked: false);
    $taken   = ($this->makeUser)();
    $by      = ($this->makeUser)(linked: false);
    $handle  = 'hand.'.$user->id;
    $slack   = SlackUser::create(['slack_id' => 'UH'.Str::upper(Str::random(9)), 'name' => $handle, 'email' => 'other.'.$user->id.'@example.com']);
    $twin    = 'twin.'.$user->id;
    SlackUser::create(['slack_id' => 'UT'.Str::upper(Str::random(9)), 'name' => $twin]);
    SlackUser::create(['slack_id' => 'UT'.Str::upper(Str::random(9)), 'name' => $twin]);
    $guest   = SlackUser::create(['slack_id' => 'UG'.Str::upper(Str::random(9)), 'name' => 'guest.'.$user->id, 'data' => ['is_restricted' => true]]);
    $other   = SlackUser::create(['slack_id' => 'UO'.Str::upper(Str::random(9)), 'name' => 'other.'.$user->id]);

    $this->artisan('slack:link-users', ['pairs' => ["$handle={$user->username}"]])->assertSuccessful();
    expect($slack->fresh()->link_confirmed_at)->toBeNull();

    $plan = collect(LinkSlackUsers::make()->plan([
        "$twin={$user->username}",
        "{$guest->name}={$user->username}",
        "{$other->name}={$taken->username}",
        "$handle=nobody-".$user->id,
        "$handle={$user->username}",
    ], false))->pluck('action');

    expect($plan[0])->toStartWith('refused: several')
        ->and($plan[1])->toStartWith('refused: Slack person is a bot')
        ->and($plan[2])->toBe('link, replaces email match person.'.$taken->id)
        ->and($plan[3])->toStartWith('refused: no active aiku user')
        ->and($plan[4])->toBe('link');

    $this->artisan('slack:link-users', ['pairs' => ["$handle={$user->username}"], '--confirm' => true])->assertFailed();
    expect($slack->fresh()->link_confirmed_at)->toBeNull();

    $this->artisan('slack:link-users', ['pairs' => ["$handle={$user->username}"], '--confirm' => true, '--by' => $by->username])->assertSuccessful();
    expect($slack->fresh()->user_id)->toBe($user->id);

    $emailMatch = SlackChannel::linkedSlackPerson($taken);
    $taken->update(['slack_user_id' => $emailMatch->slack_id]);
    $this->artisan('slack:link-users', ['pairs' => ["{$other->name}={$taken->username}"], '--confirm' => true, '--by' => $by->username])->assertSuccessful();
    StoreSlackUser::run(['id' => $emailMatch->slack_id, 'name' => $emailMatch->name, 'profile' => ['email' => $emailMatch->email]]);
    expect(SlackChannel::linkedSlackPerson($taken)?->is($other))->toBeTrue()
        ->and($taken->fresh()->slack_user_id)->toBe($other->slack_id)
        ->and(LinkSlackUsers::make()->plan(["$handle={$taken->username}"], false)[0]['action'])->toBe('refused: '.$taken->username.' is already linked by hand to Slack person '.$other->name);

    $this->artisan('slack:link-users', ['pairs' => [$handle], '--undo' => true, '--confirm' => true])->assertSuccessful();
    expect($slack->fresh()->user_id)->toBeNull()
        ->and($slack->fresh()->link_confirmed_at)->toBeNull()
        ->and($user->fresh()->slack_user_id)->toBeNull()
        ->and(SlackChannel::linkedSlackPerson($user))->toBeNull();
});

test('private conversations need a second yes: the opt-in asks Slack for the private scopes on top, records the consent with both text versions, and the public flow never asks for them, INI-429', function () {
    $user = ($this->makeUser)();
    ($this->connect)($user);
    $versions = ['consent_version' => SlackWriteAccess::PRIVATE_CONSENT_VERSION, 'terms_version' => SlackWriteAccess::PRIVATE_TERMS_VERSION];

    actingAs($user)->post(route('grp.chat.staff.slack.connect.private.start'), $versions)->assertSessionHasErrors('understood');
    actingAs($user)->post(route('grp.chat.staff.slack.connect.private.start'), ['understood' => true, 'consent_version' => 'v0', 'terms_version' => 'old'])->assertSessionHasErrors(['consent_version', 'terms_version']);

    $response = actingAs($user)->withHeaders(['X-Inertia' => 'true'])->post(route('grp.chat.staff.slack.connect.private.start'), ['understood' => true] + $versions);
    $response->assertStatus(409);
    test()->flushHeaders();
    parse_str((string) parse_url($response->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $query);
    expect(explode(',', $query['user_scope']))->toBe([...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES])
        ->and(session(StartSlackConnection::STATE_KEY)['private'])->toBe($versions);

    $granted = [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES];
    Http::fake(['slack.com/api/oauth.v2.access' => function () use (&$granted, $user) {
        return Http::response(['ok' => true, 'team' => ['id' => 'TOURTEAM'], 'authed_user' => ['id' => ($this->slackIdOf)($user), 'scope' => implode(',', $granted), 'access_token' => $this->token, 'token_type' => 'user']]);
    }]);
    \Illuminate\Support\Facades\Queue::fake();
    actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-p', 'state' => $query['state']]))
        ->assertRedirect(route('grp.profile.edit', ['section' => 'slack']));
    \App\Actions\Chat\Staff\Slack\BringSlackDirectHistory::assertPushed(1, fn ($action, array $arguments) => $arguments === [$user->id, null]);

    $connection = SlackConnection::where('user_id', $user->id)->firstOrFail();
    expect($connection->hasPrivateConsent())->toBeTrue()
        ->and($connection->private_consent_version)->toBe(SlackWriteAccess::PRIVATE_CONSENT_VERSION)
        ->and($connection->private_terms_version)->toBe(SlackWriteAccess::PRIVATE_TERMS_VERSION)
        ->and(DB::table('slack_private_consents')->where('user_id', $user->id)->pluck('event')->all())->toBe(['granted']);
    actingAs($user)->get(route('grp.profile.edit'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('formData.blueprint', fn ($blueprint) => collect($blueprint)->pluck('fields')->contains(fn ($fields) => ($fields['slack_connection']['connection']['private']['on'] ?? null) === true)));

    $state = ($this->startAndGetState)($user);
    expect(session(StartSlackConnection::STATE_KEY)['private'])->toBeNull();
    $granted = SlackWriteAccess::USER_SCOPES;
    actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-q', 'state' => $state]))->assertSessionHas(StartSlackConnection::NOTICE_KEY);
    expect($connection->refresh()->private_consented_at)->toBeNull()
        ->and(DB::table('slack_private_consents')->where('user_id', $user->id)->orderBy('id')->pluck('event')->all())->toBe(['granted', 'lapsed']);
});

test('Verba asks every staff member with Slack to connect all of it in one go before it opens; someone with no Slack person linked is in automatically, INI-635', function () {
    \Illuminate\Support\Facades\Cache::forget('slack_workspace_name:main');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Http::fake(['slack.com/api/team.info' => Http::response(['ok' => true, 'team' => ['name' => 'Our Workspace']])]);
    $user     = ($this->makeUser)();
    $unlinked = ($this->makeUser)(linked: false);
    expect(SlackWriteAccess::joinPending($unlinked))->toBeNull();

    $user->forceFill(['settings' => ['verba_no_slack' => true]])->save();
    expect(SlackWriteAccess::joinPending($user))->toBe([
            'linked'          => true,
            'returning'       => false,
            'company'         => 'Our Workspace',
            'workspace'       => null,
            'consent_version' => SlackWriteAccess::PRIVATE_CONSENT_VERSION,
            'terms_version'   => SlackWriteAccess::PRIVATE_TERMS_VERSION,
            'start_route'     => ['name' => 'grp.chat.staff.slack.connect.private.start', 'parameters' => []],
        ]);

    $response = actingAs($user)->withHeaders(['X-Inertia' => 'true'])->post(route('grp.chat.staff.slack.connect.private.start'), [
        'understood' => true, 'back_to_verba' => true, 'consent_version' => SlackWriteAccess::PRIVATE_CONSENT_VERSION, 'terms_version' => SlackWriteAccess::PRIVATE_TERMS_VERSION,
    ]);
    test()->flushHeaders();
    parse_str((string) parse_url($response->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $query);
    Http::fake(['slack.com/api/oauth.v2.access' => Http::response(['ok' => true, 'team' => ['id' => 'TOURTEAM'], 'authed_user' => [
        'id' => ($this->slackIdOf)($user), 'scope' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES]), 'access_token' => $this->token, 'token_type' => 'user',
    ]])]);
    \Illuminate\Support\Facades\Queue::fake();
    actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-v', 'state' => $query['state']]))
        ->assertRedirect(route('grp.chat.staff.index'));

    expect(SlackWriteAccess::joinPending($user))->toBeNull();

    actingAs($user)->post(route('grp.chat.staff.slack.connect.event'), ['event' => 'shown'])->assertNoContent();
    actingAs($user)->post(route('grp.chat.staff.slack.connect.event'), ['event' => 'shown'])->assertNoContent();
    actingAs($user)->postJson(route('grp.chat.staff.slack.connect.event'), ['event' => 'anything'])->assertUnprocessable();
    expect(DB::table('verba_join_usage')->where('user_id', $user->id)->pluck('count', 'event')->all())->toEqual(['shown' => 2, 'agreed' => 1, 'connected' => 1]);

    actingAs($user)->post(route('grp.chat.staff.slack.connect.event'), ['event' => 'policy_opened'])->assertNoContent();
    $fromSettings = ($this->makeUser)();
    SlackConnection::create(['user_id' => $fromSettings->id, 'team_id' => 'TAWA', 'slack_user_id' => ($this->slackIdOf)($fromSettings), 'token' => $this->token, 'scopes' => implode(',', SlackWriteAccess::USER_SCOPES), 'connected_at' => now()]);
    DB::table('verba_join_usage')->insert(['date' => now()->toDateString(), 'user_id' => $fromSettings->id, 'event' => 'not_in_slack', 'count' => 1]);
    $revoked = ($this->makeUser)();
    SlackConnection::create(['user_id' => $revoked->id, 'team_id' => 'TOURTEAM', 'slack_user_id' => ($this->slackIdOf)($revoked), 'token' => $this->token, 'scopes' => '', 'connected_at' => now(), 'revoked_at' => now()]);
    DB::table('verba_join_usage')->insert(['date' => now()->toDateString(), 'user_id' => $revoked->id, 'event' => 'connected', 'count' => 1]);
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-signing', 'name' => 'AW Advantage']]);

    $namesAt = function (?string $status) {
        $names = [];
        actingAs($this->user)->get(route('grp.chat.staff.reports', array_filter(['joining_status' => $status, 'joining_perPage' => 100])))->assertInertia(function (AssertableInertia $page) use (&$names, $status) {
            $page->where('joining_status', $status)
                ->where('joining_summary.main_workspace', 'Our Workspace')
                ->where('joining_summary.other_workspaces', 'AW Advantage')
                ->where('joining_summary.people', function ($people) use ($page, $status) {
                    return !isset($people[$status]) || $people[$status] === count($page->toArray()['props']['joining']['data']);
                });
            $names = array_column($page->toArray()['props']['joining']['data'], 'id');
        });

        return $names;
    };

    expect($namesAt('main_private'))->toContain($user->id)->not->toContain($fromSettings->id)
        ->and($namesAt('other_workspace'))->toContain($fromSettings->id)->not->toContain($user->id)
        ->and($namesAt('connected'))->toContain($user->id, $fromSettings->id)->not->toContain($revoked->id, $unlinked->id)
        ->and($namesAt('not_in_slack'))->not->toContain($fromSettings->id)
        ->and($namesAt('not_yet'))->toContain($revoked->id)
        ->and($namesAt('not_connected'))->toContain($revoked->id)->not->toContain($user->id, $unlinked->id)
        ->and($namesAt(null))->toContain($user->id, $fromSettings->id, $revoked->id)->not->toContain($unlinked->id);

    $waiting = ($this->makeUser)();
    \App\Actions\Tasks\StoreStaffTask::run($waiting, ['subject' => 'Count the shelf', 'department' => 'warehouse']);
    foreach (['ops_panel_shown', 'ops_panel_shown', 'ops_not_now', 'ops_cant_connect'] as $event) {
        actingAs($waiting)->post(route('grp.chat.staff.slack.connect.event'), ['event' => $event])->assertNoContent();
    }
    actingAs($this->user)->get(route('grp.chat.staff.reports', ['ops_waiting_perPage' => 100]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('ops_deadline.series.ops_panel_shown', fn ($days) => collect($days)->last() >= 1)
        ->where('ops_deadline.series.ops_not_now', fn ($days) => collect($days)->last() >= 1)
        ->where('ops_deadline.series.connected', fn ($days) => collect($days)->last() >= 1)
        ->where('ops_waiting.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $waiting->id && $row['panel_shown'] === 2 && $row['not_now'] === 1 && $row['cant_connect'] === 1)
            && !collect($rows)->contains(fn ($row) => $row['id'] === $user->id)));
});

test('someone whose only Slack account is in another workspace is recognised on the Verba join page and connects that workspace with its own private yes; someone in both still connects the main one, HELP-5011 INI-629', function () {
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-signing', 'client_id' => 'awa-client', 'client_secret' => 'awa-client-secret', 'name' => 'AW Advantage', 'name_suffix' => 'awa']]);
    $addAwaAccount = fn (User $user) => SlackUser::create(['slack_id' => 'UAWA'.Str::upper(Str::random(8)), 'name' => 'awa.'.$user->id, 'email' => $user->email, 'user_id' => $user->id, 'data' => ['team_id' => 'TAWA']]);
    $awaOnly       = ($this->makeUser)(null, false);
    $awaAccount    = $addAwaAccount($awaOnly);
    $awaOnly->forceFill(['settings' => ['verba_no_slack' => true]])->save();

    $join = SlackWriteAccess::joinPending($awaOnly);
    expect($join)->toMatchArray([
        'linked'      => true,
        'company'     => 'AW Advantage',
        'workspace'   => 'AW Advantage',
        'start_route' => ['name' => 'grp.chat.staff.slack.connect.private.start', 'parameters' => ['team_id' => 'TAWA']],
    ]);

    \Illuminate\Support\Facades\Queue::fake();
    $agree    = ['understood' => true, 'back_to_verba' => true, 'consent_version' => SlackWriteAccess::PRIVATE_CONSENT_VERSION, 'terms_version' => SlackWriteAccess::PRIVATE_TERMS_VERSION];
    $location = actingAs($awaOnly)->withHeaders(['X-Inertia' => 'true'])->post(route($join['start_route']['name']), [...$join['start_route']['parameters'], ...$agree])->headers->get('X-Inertia-Location');
    test()->flushHeaders();
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($query['team'])->toBe('TAWA')
        ->and($query['client_id'])->toBe('awa-client')
        ->and($query['user_scope'])->toBe(implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES]));
    ($this->fakeSlack)($awaOnly, ['scope' => $query['user_scope']], 'TAWA');
    actingAs($awaOnly)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'c', 'state' => $query['state']]))
        ->assertRedirect(route('grp.chat.staff.index'));

    $connection = SlackConnection::where('user_id', $awaOnly->id)->sole();
    expect($connection->team_id)->toBe('TAWA')
        ->and($connection->slack_user_id)->toBe($awaAccount->slack_id)
        ->and($connection->hasPrivateConsent())->toBeTrue()
        ->and(DB::table('slack_private_consents')->where('user_id', $awaOnly->id)->pluck('slack_user_id')->all())->toBe([$awaAccount->slack_id])
        ->and(SlackWriteAccess::joinPending($awaOnly->refresh()))->toBeNull()
        ->and(DB::table('verba_join_usage')->where('user_id', $awaOnly->id)->pluck('count', 'event')->all())->toEqual(['agreed' => 1, 'connected' => 1]);

    $connection->update(['needs_reconnect' => true]);
    expect(SlackWriteAccess::joinPending($awaOnly)['workspace'])->toBe('AW Advantage');
    actingAs($awaOnly)->post(route('grp.chat.staff.slack.connect.private.start'), ['team_id' => 'TGONE', ...$agree])->assertSessionHas(StartSlackConnection::ERROR_KEY);

    $both = ($this->makeUser)();
    $addAwaAccount($both);
    expect(SlackWriteAccess::joinPending($both))->toMatchArray(['linked' => true, 'workspace' => null, 'start_route' => ['name' => 'grp.chat.staff.slack.connect.private.start', 'parameters' => []]]);
});

test('Profile > Slack never tells someone with an account in another workspace that their email is not linked, and shows the main workspace only to people who have an account or a connection there, INI-629', function () {
    Cache::put('slack_workspace_name:main', 'Main Slack', 60);
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-signing', 'client_id' => 'awa-client', 'client_secret' => 'awa-client-secret', 'name' => 'AW Advantage', 'name_suffix' => 'awa']]);
    $addAwaAccount = fn (User $user) => SlackUser::create(['slack_id' => 'UAWA'.Str::upper(Str::random(8)), 'name' => 'awa.'.$user->id, 'email' => $user->email, 'user_id' => $user->id, 'data' => ['team_id' => 'TAWA']]);
    $slackSection  = fn (User $user): array => collect(actingAs($user)->get(route('grp.profile.edit'))->assertOk()->inertiaProps('formData.blueprint'))
        ->firstWhere('key', 'slack')['fields']['slack_connection']['connection'];

    $awaOnly = ($this->makeUser)(null, false);
    $addAwaAccount($awaOnly);
    expect(StartSlackConnection::unavailableReason($awaOnly))->toContain('AW Advantage')->not->toContain('same email')
        ->and($slackSection($awaOnly))->toMatchArray(['only_elsewhere' => true, 'name' => null, 'slack_name' => null])
        ->and($slackSection($awaOnly)['other_workspaces'])->toHaveCount(1);

    $both = ($this->makeUser)();
    $addAwaAccount($both);
    expect(StartSlackConnection::unavailableReason($both))->toBeNull()
        ->and($slackSection($both))->toMatchArray(['only_elsewhere' => false, 'name' => 'Main Slack'])
        ->and($slackSection($both)['other_workspaces'])->toHaveCount(1);

    $unlinked = ($this->makeUser)(null, false);
    expect(StartSlackConnection::unavailableReason($unlinked))->toContain('same email');
});

test('Not now on the Verba join page lets the person in and asks again the next day', function () {
    $user = ($this->makeUser)();
    expect(SlackWriteAccess::joinPending($user))->not->toBeNull();

    actingAs($user)->patch(route('grp.models.profile.update'), ['verba_join_later' => true])->assertSessionHasNoErrors();
    expect(SlackWriteAccess::joinPending($user->refresh()))->toBeNull();

    $this->travel(1)->days();
    expect(SlackWriteAccess::joinPending($user)['returning'])->toBeFalse();

    $user->forceFill(['settings' => array_merge($user->settings ?? [], ['verba_welcome_seen' => true])])->save();
    expect(SlackWriteAccess::joinPending($user)['returning'])->toBeTrue();
});

test('declining the private opt-in in Slack changes nothing and says so', function () {
    $user       = ($this->makeUser)();
    $connection = ($this->connect)($user);
    actingAs($user)->withHeaders(['X-Inertia' => 'true'])->post(route('grp.chat.staff.slack.connect.private.start'), ['understood' => true, 'consent_version' => SlackWriteAccess::PRIVATE_CONSENT_VERSION, 'terms_version' => SlackWriteAccess::PRIVATE_TERMS_VERSION]);
    test()->flushHeaders();
    $state = session(StartSlackConnection::STATE_KEY)['value'];
    Http::fake();

    actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['error' => 'access_denied', 'state' => $state]))
        ->assertSessionHas(StartSlackConnection::ERROR_KEY, fn ($message) => str_contains($message, 'nothing changed'));

    expect($connection->refresh()->private_consented_at)->toBeNull()
        ->and($connection->token)->toBe($this->token)
        ->and($connection->isLive())->toBeTrue()
        ->and(DB::table('slack_private_consents')->where('user_id', $user->id)->exists())->toBeFalse();
    Http::assertNothingSent();
});

test('switching private conversations off revokes the token that holds them and reconnects public channels only; another person cannot touch it', function () {
    $user       = ($this->makeUser)();
    $other      = ($this->makeUser)();
    $connection = ($this->connect)($user, ['scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES])]);
    $connection->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);
    ($this->connect)($other);
    ($this->fakeSlack)($user);

    actingAs($other)->delete(route('grp.chat.staff.slack.connect.private.delete'))->assertRedirect();
    expect($connection->refresh()->hasPrivateConsent())->toBeTrue();
    Http::assertNothingSent();

    $response = actingAs($user)->withHeaders(['X-Inertia' => 'true'])->delete(route('grp.chat.staff.slack.connect.private.delete'));
    $response->assertStatus(409);
    test()->flushHeaders();
    parse_str((string) parse_url($response->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $query);
    expect($query['user_scope'])->toBe(implode(',', SlackWriteAccess::USER_SCOPES))
        ->and($connection->refresh()->private_consented_at)->toBeNull()
        ->and(DB::table('slack_connections')->where('id', $connection->id)->value('token'))->toBeNull()
        ->and(DB::table('slack_private_consents')->where('user_id', $user->id)->pluck('event')->all())->toBe(['granted', 'withdrawn']);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'auth.revoke'));

    $savedState = session(StartSlackConnection::STATE_KEY);
    actingAs($other)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-x', 'state' => $query['state']]))
        ->assertSessionHas(StartSlackConnection::ERROR_KEY);
    expect(SlackConnection::where('user_id', $other->id)->value('scopes'))->toBe(implode(',', SlackWriteAccess::USER_SCOPES));
    session()->put(StartSlackConnection::STATE_KEY, $savedState);

    actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-r', 'state' => $query['state']]))
        ->assertSessionHas(StartSlackConnection::NOTICE_KEY, fn ($message) => str_contains($message, 'public channels only'));
    expect($connection->refresh()->isLive())->toBeTrue()
        ->and($connection->missingScopes())->toBe([])
        ->and($connection->hasPrivateConsent())->toBeFalse();
});

test('the private opt-in stays closed in production until the launch, and is not offered there', function () {
    app()->detectEnvironment(fn () => 'production');
    try {
        expect(SlackWriteAccess::privateOptInOpen())->toBe(SlackWriteAccess::PRIVATE_OPT_IN_LAUNCHED)
            ->and(StartSlackPrivateConnection::make()->authorize(ActionRequest::createFrom(request())->setUserResolver(fn () => ($this->makeUser)())))->toBe(SlackWriteAccess::PRIVATE_OPT_IN_LAUNCHED);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect(SlackWriteAccess::privateOptInOpen())->toBeTrue();
});

test('a person asks for their DM words to be removed: a group administrator approves, a legal hold keeps them hidden, and only their DM words go, INI-568', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $ann   = ($this->makeUser)();
    $ben   = ($this->makeUser)();
    $admin = ($this->makeUser)('group-admin');
    $clerk = ($this->makeUser)();
    $annId = ($this->slackIdOf)($ann);
    $benId = ($this->slackIdOf)($ben);
    $connection = ($this->connect)($ann, ['scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES])]);
    $connection->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);

    $s       = Str::upper(Str::random(6));
    $dm      = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "DER{$s}", 'direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false]);
    $private = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GER{$s}", 'name' => "er-{$s}", 'is_private' => true, 'is_public' => false, 'is_member' => true]);
    $public  = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CER{$s}", 'name' => "erp-{$s}", 'is_member' => true]);
    $message = fn (SlackChannel $channel, string $author, string $ts) => \App\Models\Chat\SlackMessage::create(['slack_channel_id' => $channel->id, 'ts' => $ts, 'slack_user_id' => $author, 'text' => "words of $author", 'data' => ['text' => "words of $author"], 'sent_at' => now()->subDay()]);
    $annDm   = $message($dm, $annId, '1789800000.000100');
    $annDm2  = $message($dm, $annId, '1789800001.000100');
    $benDm   = $message($dm, $benId, '1789800002.000100');
    $annPriv = $message($private, $annId, '1789800003.000100');
    $annPub  = $message($public, $annId, '1789800004.000100');
    \App\Models\Chat\SlackMessageVersion::create(['slack_message_id' => $annDm->id, 'text' => 'older', 'data' => [], 'replaced_at' => now()]);
    \App\Models\Chat\SlackMessageReaction::create(['slack_message_id' => $annDm->id, 'slack_user_id' => $benId, 'name' => 'tada']);
    $file = \App\Models\Chat\SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "FER{$s}", 'slack_message_id' => $annDm2->id, 'name' => 'payslip.pdf', 'state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::NOT_AVAILABLE]);
    $shared = \App\Models\Chat\SlackFile::create(['group_id' => $this->group->id, 'slack_id' => "FSH{$s}", 'slack_message_id' => $annDm->id, 'is_private' => true, 'name' => 'plan.pdf', 'state' => \App\Enums\CRM\Livechat\SlackFileStateEnum::NOT_AVAILABLE]);
    $annPriv->update(['data' => ['text' => "words of $annId", 'files' => [['id' => "FSH{$s}"]]]]);
    $erase = \App\Actions\Chat\Staff\Slack\EraseSlackDirectWords::make();

    expect(fn () => $erase->request($annId, $clerk))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $erase->request($annId, $admin, holdReason: 'just_in_case'))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $erase->request($annId, $admin, holdReason: 'dispute', holdUntil: now()->addYears(7)))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(DB::table('slack_erasure_requests')->where('slack_user_id', $annId)->count())->toBe(0);

    $held = $erase->request($annId, $admin, 'HELP-1', 'dispute', now()->addMonth());
    expect(\App\Models\Chat\SlackMessage::whereIn('id', [$annDm->id, $annDm2->id])->count())->toBe(0)
        ->and(\App\Models\Chat\SlackMessage::withTrashed()->whereIn('id', [$annDm->id, $annDm2->id])->whereNotNull('text')->count())->toBe(2)
        ->and($benDm->refresh()->deleted_at)->toBeNull()
        ->and(\App\Actions\Chat\Staff\Slack\PurgeSlackDirectWords::run($annId))->toBe(0)
        ->and($annDm->refresh()->text)->toBe("words of $annId")
        ->and($erase->due())->toBe(0);

    $this->travel(32)->days();
    expect($erase->due())->toBe(1);
    $this->travelBack();

    $row = DB::table('slack_erasure_requests')->find($held);
    expect($row->status)->toBe('erased')
        ->and($row->messages_erased)->toBe(2)
        ->and($row->files_erased)->toBe(1)
        ->and(\App\Models\Chat\SlackMessage::withTrashed()->whereIn('id', [$annDm->id, $annDm2->id])->exists())->toBeFalse()
        ->and(\App\Models\Chat\SlackMessageVersion::where('slack_message_id', $annDm->id)->exists())->toBeFalse()
        ->and(\App\Models\Chat\SlackMessageReaction::where('slack_message_id', $annDm->id)->exists())->toBeFalse()
        ->and(\App\Models\Chat\SlackFile::whereKey($file->id)->exists())->toBeFalse()
        ->and($shared->refresh()->slack_message_id)->toBe($annPriv->id)
        ->and($benDm->refresh()->text)->toBe("words of $benId")
        ->and($annPriv->refresh()->text)->toBe("words of $annId")
        ->and($annPub->refresh()->text)->toBe("words of $annId")
        ->and($connection->refresh()->private_consented_at)->toBeNull()
        ->and($connection->token)->not->toBeNull()
        ->and($erase->erase($held))->toBe(['messages' => 0, 'files' => 0]);
    \Illuminate\Support\Facades\Notification::assertSentToTimes($ann, \App\Notifications\SlackJoinRequestNotification::class, 2);

    $message($dm, $benId, '1789800005.000100');
    $now = $erase->request($benId, $admin, 'HELP-2');
    expect(DB::table('slack_erasure_requests')->find($now)->messages_erased)->toBe(2)
        ->and(\App\Models\Chat\SlackMessage::withTrashed()->where('slack_channel_id', $dm->id)->exists())->toBeFalse();

    setPermissionsTeamId(null);
    $this->artisan('slack:erase-direct-words', ['person' => $annId, '--approved-by' => $clerk->username])->assertExitCode(1);
    setPermissionsTeamId(null);
    $this->artisan('slack:erase-direct-words', ['person' => $annId, '--approved-by' => $admin->username])->assertExitCode(0);
});

test('the same request covers their own words in Verba direct messages and group chats, translations, pictures and scheduled copies included; channels and record threads stay, and no Slack account is needed, INI-603', function () {
    \Illuminate\Support\Facades\Notification::fake();
    \Illuminate\Support\Facades\Storage::fake('media');
    Config::set('media-library.disk_name', 'media');
    $leaver = ($this->makeUser)(linked: false);
    $ben    = ($this->makeUser)();
    $admin  = ($this->makeUser)('group-admin');

    $chat = function (string $type, array $attributes = []) use ($leaver, $ben) {
        $conversation = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => $type, ...$attributes]);
        $conversation->participants()->attach([$leaver->id, $ben->id]);

        return $conversation;
    };
    $say = fn ($conversation, User $author, array $attributes = []) => $conversation->messages()->create(['user_id' => $author->id, 'body' => "words of $author->id", ...$attributes]);

    $dm      = $chat('dm');
    $group   = $chat('group');
    $named   = $chat('group', ['name' => 'buying team']);
    $task    = $chat('group', ['name' => 'TASK-1', 'context_type' => 'StaffTask', 'context_id' => 1]);
    $mine    = $say($dm, $leaver);
    $mine2   = $say($group, $leaver);
    $theirs  = $say($dm, $ben, ['parent_id' => $mine->id]);
    $inNamed = $say($named, $leaver);
    $inTask  = $say($task, $leaver);
    $mine->translations()->create(['language_id' => $leaver->language_id, 'body' => 'translated words']);
    $picture = $mine->addMediaFromString('picture bytes')->usingFileName("erase-$mine->id.txt")->withProperties(['group_id' => $this->group->id, 'type' => 'image', 'ulid' => (string) Str::ulid()])->toMediaCollection('staff_chat_images');
    $mine->update(['media_id' => $picture->id]);
    $schedule = fn ($conversation) => \App\Models\Chat\StaffMessageSchedule::create(['group_id' => $this->group->id, 'user_id' => $leaver->id, 'staff_conversation_id' => $conversation->id, 'text' => 'later words', 'send_at' => now()->addDay()]);
    $directSchedule = $schedule($dm);
    $taskSchedule   = $schedule($task);

    $this->artisan('slack:erase-direct-words', ['person' => $leaver->username, '--approved-by' => $admin->username, '--hold' => 'legal_duty', '--hold-until' => now()->addMonth()->toDateString()])->assertExitCode(0);
    $held = DB::table('slack_erasure_requests')->where('user_id', $leaver->id)->sole();
    expect($held->slack_user_id)->toBeNull()
        ->and(\App\Models\Chat\StaffMessage::whereIn('id', [$mine->id, $mine2->id])->exists())->toBeFalse()
        ->and(\App\Models\Chat\StaffMessage::withTrashed()->whereIn('id', [$mine->id, $mine2->id])->count())->toBe(2)
        ->and(\App\Models\Chat\StaffMessage::whereIn('id', [$theirs->id, $inNamed->id, $inTask->id])->count())->toBe(3)
        ->and($directSchedule->refresh()->state)->toBe('cancelled')
        ->and($taskSchedule->refresh()->state)->toBe('pending');

    $this->travel(32)->days();
    expect(\App\Actions\Chat\Staff\Slack\EraseSlackDirectWords::make()->due())->toBe(1);
    $this->travelBack();

    $row = DB::table('slack_erasure_requests')->find($held->id);
    expect($row->status)->toBe('erased')
        ->and($row->messages_erased)->toBe(2)
        ->and($row->files_erased)->toBe(1)
        ->and(\App\Models\Chat\StaffMessage::withTrashed()->whereIn('id', [$mine->id, $mine2->id])->exists())->toBeFalse()
        ->and(DB::table('staff_message_translations')->where('staff_message_id', $mine->id)->exists())->toBeFalse()
        ->and(DB::table('media')->where('id', $picture->id)->exists())->toBeFalse()
        ->and(\App\Models\Chat\StaffMessageSchedule::whereKey($directSchedule->id)->exists())->toBeFalse()
        ->and($theirs->refresh()->body)->toBe("words of $ben->id")
        ->and($theirs->parent_id)->toBeNull()
        ->and($inNamed->refresh()->body)->toBe("words of $leaver->id")
        ->and($inTask->refresh()->body)->toBe("words of $leaver->id");
    \Illuminate\Support\Facades\Storage::disk('media')->assertMissing($picture->getPathRelativeToRoot());

    $benSlackDm = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => 'DVB'.Str::upper(Str::random(6)), 'direct_type' => 'im', 'is_private' => true, 'is_public' => false, 'is_member' => false]);
    $benSlack   = \App\Models\Chat\SlackMessage::create(['slack_channel_id' => $benSlackDm->id, 'ts' => '1789800100.000100', 'slack_user_id' => ($this->slackIdOf)($ben), 'text' => 'slack words', 'data' => [], 'sent_at' => now()]);
    $both       = \App\Actions\Chat\Staff\Slack\EraseSlackDirectWords::make()->request($ben, $admin);
    expect(DB::table('slack_erasure_requests')->find($both)->messages_erased)->toBe(2)
        ->and(\App\Models\Chat\SlackMessage::withTrashed()->whereKey($benSlack->id)->exists())->toBeFalse()
        ->and(\App\Models\Chat\StaffMessage::withTrashed()->whereKey($theirs->id)->exists())->toBeFalse();

    $cat       = ($this->makeUser)();
    $catVerba  = $say($chat('dm'), $cat);
    $catSlack  = \App\Models\Chat\SlackMessage::create(['slack_channel_id' => $benSlackDm->id, 'ts' => '1789800101.000100', 'slack_user_id' => ($this->slackIdOf)($cat), 'text' => 'slack words', 'data' => [], 'sent_at' => now()]);
    $bySlackId = \App\Actions\Chat\Staff\Slack\EraseSlackDirectWords::make()->request(($this->slackIdOf)($cat), $admin, holdReason: 'dispute');
    expect(DB::table('slack_erasure_requests')->find($bySlackId)->user_id)->toBe($cat->id)
        ->and(\App\Models\Chat\StaffMessage::whereKey($catVerba->id)->exists())->toBeFalse()
        ->and(\App\Models\Chat\SlackMessage::whereKey($catSlack->id)->exists())->toBeFalse()
        ->and(\App\Actions\Chat\Staff\Slack\EraseSlackDirectWords::isHeld(($this->slackIdOf)($cat)))->toBeTrue();

    $this->artisan('slack:erase-direct-words', ['--erase' => $bySlackId])->assertExitCode(0);
    expect(\App\Models\Chat\StaffMessage::withTrashed()->whereKey($catVerba->id)->exists())->toBeFalse()
        ->and(\App\Models\Chat\SlackMessage::withTrashed()->whereKey($catSlack->id)->exists())->toBeFalse();
});

test('connecting a second Slack workspace is its own connection: it needs an account there, signs in to that team with that app, refuses another person or team, and connecting or disconnecting it never touches the main connection or its private consent, INI-540', function () {
    Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-signing', 'client_id' => 'awa-client', 'client_secret' => 'awa-client-secret', 'name' => 'AW Advantage', 'name_suffix' => 'awa']]);
    $user  = ($this->makeUser)();
    $start = fn () => actingAs($user)->get(route('grp.chat.staff.slack.connect.start', ['team_id' => 'TAWA']));

    $start()->assertRedirect(route('grp.profile.edit', ['section' => 'slack']))->assertSessionHas(StartSlackConnection::ERROR_KEY, 'You have no account in this Slack workspace, so it cannot be connected');

    $awaId = 'UAWA'.Str::upper(Str::random(8));
    SlackUser::create(['slack_id' => $awaId, 'name' => 'aw.person', 'email' => $user->email, 'user_id' => $user->id, 'data' => ['team_id' => 'TAWA']]);
    $main = ($this->connect)($user);
    $main->forceFill(['private_consented_at' => now(), 'private_consent_version' => 'v-test', 'private_terms_version' => 't-test'])->save();

    $answer = null;
    Http::fake([
        'slack.com/api/oauth.v2.access' => function () use (&$answer) {
            return Http::response($answer);
        },
        'slack.com/api/auth.revoke'     => Http::response(['ok' => true, 'revoked' => true]),
    ]);
    $callback = function (array $authedUser, string $team = 'TAWA') use (&$answer, $start, $user) {
        $answer = ['ok' => true, 'team' => ['id' => $team], 'authed_user' => array_merge(['scope' => implode(',', SlackWriteAccess::USER_SCOPES), 'access_token' => 'xoxp-awa-token', 'token_type' => 'user'], $authedUser)];
        $location = $start()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        expect($query['client_id'])->toBe('awa-client')->and($query['team'])->toBe('TAWA');

        return actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'c', 'state' => $query['state']]));
    };

    $callback(['id' => $main->slack_user_id])->assertSessionHas(StartSlackConnection::ERROR_KEY);
    $callback(['id' => $awaId], 'TOURTEAM')->assertSessionHas(StartSlackConnection::ERROR_KEY);
    expect(SlackConnection::where('user_id', $user->id)->count())->toBe(1);

    $callback(['id' => $awaId])->assertSessionHas(StartSlackConnection::NOTICE_KEY);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/oauth.v2.access' && $request->hasHeader('Authorization', 'Basic '.base64_encode('awa-client:awa-client-secret')));
    $awa = SlackConnection::where('user_id', $user->id)->where('team_id', 'TAWA')->sole();
    expect($awa->token)->toBe('xoxp-awa-token')
        ->and($awa->slack_user_id)->toBe($awaId)
        ->and($main->fresh()->token)->toBe($this->token)
        ->and($main->fresh()->private_consented_at)->not->toBeNull()
        ->and(SlackConnection::main()->where('user_id', $user->id)->sole()->is($main))->toBeTrue();

    actingAs($user)->delete(route('grp.chat.staff.slack.connect.delete', ['team_id' => 'TGONE']))->assertSessionHas(StartSlackConnection::ERROR_KEY);
    expect($main->fresh()->isLive())->toBeTrue()
        ->and($awa->fresh()->isLive())->toBeTrue();

    actingAs($user)->delete(route('grp.chat.staff.slack.connect.delete', ['team_id' => 'TAWA']))->assertRedirect();
    expect($awa->fresh()->isLive())->toBeFalse()
        ->and($main->fresh()->isLive())->toBeTrue()
        ->and($main->fresh()->private_consented_at)->not->toBeNull();
});

describe('writing in private Slack channels, INI-636', function () {
    beforeEach(function () {
        Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-stand-in');
        Event::fake([SlackChannelMessageChanged::class, SlackDirectMessageChanged::class, BroadcastPersonalNotification::class]);
        Notification::fake();
        Queue::fake();
        $this->optIn = function (User $user): SlackConnection {
            $connection = ($this->connect)($user, ['scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES])]);
            $connection->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);

            return $connection;
        };
        $this->member     = ($this->makeUser)(null);
        $this->colleague  = ($this->makeUser)(null);
        $this->outsider   = ($this->makeUser)('help-desk-clerk');
        $this->connection = ($this->optIn)($this->member);
        $this->channel    = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => 'GW'.Str::upper(Str::random(8)), 'name' => 'leads-'.Str::lower(Str::random(6)), 'is_public' => false, 'is_private' => true, 'is_member' => true]);
        $this->channel->members()->createMany([['slack_user_id' => ($this->slackIdOf)($this->member)], ['slack_user_id' => ($this->slackIdOf)($this->colleague)]]);
        $this->ts  = sprintf('%d.000100', now()->timestamp);
        $this->url = fn (string $name) => route("grp.chat.staff.slack.$name", ['slackChannel' => $this->channel->id]);
        $this->post = fn (User $user, array $body = []) => actingAs($user)->postJson(($this->url)('messages.store'), ['text' => 'Plan', 'idempotency_key' => Str::random(20), ...$body]);
        $this->fakePost = fn () => Http::fake(['slack.com/api/chat.postMessage' => fn (Request $request) => Http::response(['ok' => true, 'ts' => $this->ts, 'message' => ['user' => ($this->slackIdOf)($this->member), 'bot_id' => 'B0AIKU', 'text' => $request['text'], 'ts' => $this->ts]])]);
        $this->kinds = fn () => collect(Queue::pushedJobs())->flatten(1)->map(fn (array $pushed) => $pushed['job'])->filter(fn ($job) => $job instanceof JobDecorator && $job->decorates(AnnounceSlackPrivateMessage::class))->map(fn (JobDecorator $job) => $job->getParameters()[1])->values()->all();
    });

    test('an opted-in member sends, replies, edits, reacts and deletes with their own token; only members are told, by ids only', function () {
        ($this->fakePost)();
        actingAs($this->member)->get(route('grp.chat.staff.groups.slack.show', $this->channel))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slack_channel.live_channel', null)
            ->where('slack_channel.write.allowed', true)
            ->where('slack_channel.write.reason', null)
            ->where('slack_channel.write.stand_in', false)
            ->where('slack_channel.write.direct', true)
            ->where('slack_channel.write.people', fn ($people) => collect($people)->pluck('id')->sort()->values()->all() === collect(['!here', '!channel', ($this->slackIdOf)($this->member), ($this->slackIdOf)($this->colleague)])->sort()->values()->all()));

        $key = Str::random(20);
        ($this->post)($this->member, ['text' => "Plan \u{E000}@".($this->slackIdOf)($this->outsider)."\u{E000}", 'idempotency_key' => $key])->assertOk();
        ($this->post)($this->member, ['idempotency_key' => $key])->assertOk();
        $message = SlackMessage::where('slack_channel_id', $this->channel->id)->sole();
        Http::assertSentCount(1);
        expect($message->only(['user_id', 'sent_from_aiku']))->toBe(['user_id' => $this->member->id, 'sent_from_aiku' => true])
            ->and(($this->kinds)())->toBe(['new']);

        AnnounceSlackPrivateMessage::make()->handle($message->id, 'new');
        $event = Event::dispatched(SlackDirectMessageChanged::class)->first()[0];
        expect($event->broadcastWhen())->toBeTrue()
            ->and($event->broadcastWith()['message'])->toBeNull()
            ->and(json_encode($event->broadcastWith()))->not->toContain('Plan')
            ->and(collect($event->broadcastOn())->map->name->sort()->values()->all())->toBe(collect([$this->member, $this->colleague])->map(fn (User $user) => 'private-grp.slack-direct.'.$user->id)->sort()->values()->all());

        $echo = ['type' => 'message', 'channel' => $this->channel->slack_id, 'channel_type' => 'group', 'user' => ($this->slackIdOf)($this->member), 'bot_id' => 'B0AIKU', 'text' => $message->text, 'ts' => $message->ts];
        StoreSlackPrivateMessage::run($echo);
        expect(SlackMessage::where('slack_channel_id', $this->channel->id)->count())->toBe(1)
            ->and(($this->kinds)())->toBe(['new', 'changed']);

        $rootTs   = $message->ts;
        $this->ts = sprintf('%d.000200', now()->timestamp);
        ($this->post)($this->member, ['text' => 'Reply', 'thread_ts' => $rootTs])->assertOk();
        expect(last(($this->kinds)()))->toBe('changed');
        StoreSlackPrivateMessage::run(['type' => 'message', 'subtype' => 'message_changed', 'channel' => $this->channel->slack_id, 'channel_type' => 'group',
            'message' => ['user' => ($this->slackIdOf)($this->colleague), 'text' => 'Old one', 'ts' => sprintf('%d.000001', now()->subDay()->timestamp)]]);
        expect(last(($this->kinds)()))->toBe('changed');
        $live = fn (User $user) => actingAs($user)->getJson(route('grp.chat.staff.slack.live-message', ['slackChannel' => $this->channel->id, 'ts' => $rootTs]));
        $live($this->colleague)->assertOk()->assertJsonPath('channel_id', $this->channel->id)->assertJsonPath('message.ts', $rootTs)->assertJsonMissingPath('message.text')
            ->assertHeader('Cache-Control', 'no-store, private');
        $live($this->outsider)->assertForbidden();
        expect(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $this->ts)->value('thread_ts'))->toBe($rootTs);
        StoreSlackPrivateMessage::run([...$echo, 'user' => ($this->slackIdOf)($this->colleague), 'text' => 'Yes', 'ts' => sprintf('%d.000300', now()->timestamp), 'thread_ts' => $rootTs]);
        expect(last(($this->kinds)()))->toBe('changed');

        Http::fake([
            'slack.com/api/chat.update' => Http::response(['ok' => true, 'ts' => $rootTs, 'text' => 'New plan', 'message' => ['text' => 'New plan', 'edited' => ['user' => ($this->slackIdOf)($this->member), 'ts' => sprintf('%d.000900', now()->timestamp)]]]),
            'slack.com/api/reactions.add' => Http::response(['ok' => true]),
            'slack.com/api/chat.delete' => Http::response(['ok' => true]),
        ]);
        actingAs($this->member)->getJson(($this->url)('messages.own-text').'?ts='.$rootTs)->assertOk();
        actingAs($this->member)->patchJson(($this->url)('messages.update'), ['ts' => $rootTs, 'text' => 'New plan', 'format' => 'readable'])->assertOk()->assertJsonPath('message.is_edited', true);
        expect($message->refresh()->text)->toBe('New plan')->and($message->versions()->count())->toBe(1);

        actingAs($this->member)->postJson(($this->url)('reactions.toggle'), ['ts' => $rootTs, 'name' => 'eyes', 'add' => true])->assertOk()->assertJsonPath('message.my_reactions', ['eyes']);
        $this->channel->update(['is_member' => false]);
        $this->connection->update(['revoked_at' => now()]);
        $reaction = ['type' => 'reaction_added', 'user' => ($this->slackIdOf)($this->colleague), 'reaction' => 'tada', 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $rootTs]];
        StoreSlackMessageReaction::run($reaction);
        expect($message->reactions()->pluck('name')->all())->toBe(['eyes']);
        $this->channel->update(['is_member' => true]);
        $this->connection->update(['revoked_at' => null]);
        StoreSlackMessageReaction::run($reaction);
        expect($message->reactions()->pluck('name')->sort()->values()->all())->toBe(['eyes', 'tada']);

        actingAs($this->member)->deleteJson(($this->url)('messages.delete'), ['ts' => $rootTs])->assertOk();
        expect($message->refresh()->trashed())->toBeTrue()->and(last(($this->kinds)()))->toBe('deleted');

        expect(Http::recorded()->map(fn (array $pair) => $pair[0]->header('Authorization')[0])->unique()->values()->all())->toBe(['Bearer '.$this->token]);
        Event::assertNotDispatched(SlackChannelMessageChanged::class);
        Event::assertNotDispatched(BroadcastPersonalNotification::class);
        Notification::assertNothingSent();
    });

    test('non-members whatever their role, people without the opt-in, archived channels and workspaces not set up here are refused, never through the bot', function () {
        ($this->optIn)($this->outsider);
        $admin = ($this->makeUser)('group-admin');
        ($this->optIn)($admin);
        foreach ([$this->outsider, $admin] as $refused) {
            ($this->post)($refused)->assertForbidden();
            actingAs($refused)->postJson(($this->url)('reactions.toggle'), ['ts' => $this->ts, 'name' => 'eyes', 'add' => true])->assertForbidden();
            actingAs($refused)->postJson(($this->url)('files.upload'))->assertForbidden();
            expect(fn () => SendSlackMessage::make()->handle($refused, $this->channel, 'x', null, Str::random(20)))->toThrow(ValidationException::class);
        }

        $optIn = 'Turn on private conversations in your Slack settings to reply here';
        ($this->post)($this->colleague)->assertUnprocessable()->assertJsonPath('errors.slack.0', $optIn);
        ($this->connect)($this->colleague);
        ($this->post)($this->colleague)->assertUnprocessable()->assertJsonPath('errors.slack.0', $optIn);
        $this->connection->update(['needs_reconnect' => true]);
        ($this->post)($this->member)->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Reconnect your Slack account to reply here');
        $this->connection->update(['needs_reconnect' => false]);

        $this->channel->update(['is_archived' => true]);
        ($this->post)($this->member)->assertForbidden();
        $this->channel->update(['is_archived' => false, 'slack_team_id' => 'TOTHER']);
        ($this->post)($this->member)->assertForbidden();
        $this->channel->update(['slack_team_id' => null]);
        $this->channel->members()->where('slack_user_id', ($this->slackIdOf)($this->member))->delete();
        ($this->post)($this->member)->assertForbidden();

        Http::assertNothingSent();
        expect(SlackMessage::where('slack_channel_id', $this->channel->id)->exists())->toBeFalse();
    });

    test('in another workspace a member writes with their own connection there and its own yes; in a shared channel the account that is in it; a main yes, a non-member or the bot never does (HELP-5212)', function () {
        Config::set('services.slack.other_workspaces', [['team_id' => 'TAWA', 'bot_token' => 'xoxb-awa', 'signing_secret' => 'awa-signing', 'name' => 'AW Advantage', 'name_suffix' => 'awa']]);
        $awaIdOf  = fn (User $user): string => SlackUser::create(['slack_id' => 'UAWA'.Str::upper(Str::random(8)), 'name' => 'awa.'.$user->id, 'email' => $user->email, 'user_id' => $user->id, 'data' => ['team_id' => 'TAWA']])->slack_id;
        $awaToken = 'xoxp-awa-'.Str::random(24);
        $memberAwa    = $awaIdOf($this->member);
        $colleagueAwa = $awaIdOf($this->colleague);
        $outsiderAwa  = $awaIdOf($this->outsider);
        $this->channel->update(['slack_team_id' => 'TAWA']);
        $this->channel->members()->delete();
        $this->channel->members()->createMany([['slack_user_id' => $memberAwa], ['slack_user_id' => $colleagueAwa]]);
        $optInAwa = function (User $user, string $slackId) use ($awaToken): SlackConnection {
            $connection = ($this->connect)($user, ['team_id' => 'TAWA', 'slack_user_id' => $slackId, 'token' => $awaToken, 'scopes' => implode(',', [...SlackWriteAccess::USER_SCOPES, ...SlackWriteAccess::PRIVATE_SCOPES])]);
            $connection->grantPrivateConsent(SlackWriteAccess::PRIVATE_CONSENT_VERSION, SlackWriteAccess::PRIVATE_TERMS_VERSION);

            return $connection;
        };

        // The member's yes is only in the main workspace: the box gives the reason, nothing reaches Slack.
        actingAs($this->member)->get(route('grp.chat.staff.groups.slack.show', $this->channel))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slack_channel.write.allowed', true)
            ->where('slack_channel.write.reason', 'Turn on private conversations in your Slack settings to reply here'));
        ($this->post)($this->member)->assertUnprocessable()->assertJsonPath('errors.slack.0', 'Turn on private conversations in your Slack settings to reply here');
        Http::assertNothingSent();

        $optInAwa($this->member, $memberAwa);
        $postTs = $this->ts;
        Http::fake(['slack.com/api/chat.postMessage' => function (Request $request) use (&$postTs, $memberAwa) {
            return Http::response(['ok' => true, 'ts' => $postTs, 'message' => ['user' => $memberAwa, 'bot_id' => 'B0AIKU', 'text' => $request['text'], 'ts' => $postTs]]);
        }]);
        actingAs($this->member)->get(route('grp.chat.staff.groups.slack.show', $this->channel))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slack_channel.write.allowed', true)
            ->where('slack_channel.write.reason', null)
            ->where('slack_channel.write.stand_in', false)
            ->where('slack_channel.write.channels', fn ($channels) => collect($channels)->every(fn (array $channel) => SlackChannel::where('slack_id', $channel['id'])->value('slack_team_id') === 'TAWA')));
        ($this->post)($this->member)->assertOk();
        Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/chat.postMessage' && $request->hasHeader('Authorization', 'Bearer '.$awaToken));
        Http::assertNotSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.$this->token) || $request->hasHeader('Authorization', 'Bearer xoxb-awa') || $request->hasHeader('Authorization', 'Bearer xoxb-stand-in'));
        expect(SlackMessage::where('slack_channel_id', $this->channel->id)->sole()->user_id)->toBe($this->member->id);

        // Opted in there but not a member: refused, never through the bot.
        $optInAwa($this->outsider, $outsiderAwa);
        ($this->post)($this->outsider)->assertForbidden();
        Http::assertSentCount(1);

        // A channel shared with the main workspace and kept there: the member is in it only through their AW Advantage account,
        // so it is written with that account even though their main connection is live and opted in.
        $this->channel->update(['slack_team_id' => null, 'is_member' => false]);
        expect(\App\Actions\Chat\Staff\Slack\SyncSlackPrivateChannels::isBroughtLive($this->channel))->toBeTrue();
        $postTs = sprintf('%d.000200', now()->timestamp);
        actingAs($this->member)->get(route('grp.chat.staff.groups.slack.show', $this->channel))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slack_channel.write.allowed', true)
            ->where('slack_channel.write.reason', null));
        ($this->post)($this->member)->assertOk();
        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => !$request->hasHeader('Authorization', 'Bearer '.$awaToken));
        expect(SlackMessage::where('slack_channel_id', $this->channel->id)->count())->toBe(2);
    });

    test('a file keeps only its private copy, made at upload, never a public one, and pins and bookmarks work', function () {
        \Illuminate\Support\Facades\Storage::fake('local');
        $fileId = 'FP'.Str::upper(Str::random(8));
        Http::fake([
            'slack.com/api/files.getUploadURLExternal'   => Http::response(['ok' => true, 'upload_url' => 'https://files.slack.com/upload/v1/x', 'file_id' => $fileId]),
            'files.slack.com/*'                          => Http::response('OK'),
            'slack.com/api/files.completeUploadExternal' => Http::response(['ok' => true, 'files' => []]),
        ]);
        actingAs($this->member)->postJson(($this->url)('files.upload'), ['file' => UploadedFile::fake()->createWithContent('plan.txt', 'the plan')])->assertOk()->assertJsonPath('file_id', $fileId);
        actingAs($this->member)->postJson(($this->url)('files.send'), ['file_ids' => [$fileId], 'idempotency_key' => Str::random(20)])->assertOk();
        expect(SlackFile::where('slack_id', $fileId)->where('is_private', false)->exists())->toBeFalse()
            ->and(SlackFile::where('slack_id', $fileId)->where('is_private', true)->sole()->state->value)->toBe('copied');

        StoreSlackPrivateMessage::run(['type' => 'message', 'channel' => $this->channel->slack_id, 'channel_type' => 'group', 'user' => ($this->slackIdOf)($this->member), 'text' => '', 'ts' => $this->ts, 'files' => [['id' => $fileId, 'name' => 'plan.txt']]]);
        CopySlackMessageFile::assertPushed();
        expect(($this->kinds)())->toBe(['new']);

        expect(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $this->ts)->value('sent_from_aiku'))->toBeTrue();

        Http::fake(['slack.com/api/pins.add' => Http::response(['ok' => true])]);
        actingAs($this->member)->postJson(($this->url)('pin.toggle'), ['ts' => $this->ts, 'pinned' => true])->assertOk()->assertJsonPath('pinned_count', 1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/pins.add' && $request['channel'] === $this->channel->slack_id);
        expect(SlackMessage::where('slack_channel_id', $this->channel->id)->where('ts', $this->ts)->value('pinned_at'))->not->toBeNull();
        Http::fake(['slack.com/api/bookmarks.add' => Http::response(['ok' => true, 'bookmark' => ['id' => 'Bk1', 'title' => 'Plan', 'link' => 'https://example.com/plan', 'rank' => 'a']])]);
        actingAs($this->member)->postJson(($this->url)('bookmarks.store'), ['title' => 'Plan', 'link' => 'https://example.com/plan'])->assertOk()->assertJsonPath('bookmarks.0.title', 'Plan');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/bookmarks.add' && $request['channel_id'] === $this->channel->slack_id);

        Event::assertNotDispatched(SlackChannelMessageChanged::class);
    });

    test('a member schedules a message in a private channel and it is sent as them at its minute; someone outside the channel cannot schedule there', function () {
        $postTs = sprintf('%d.000300', now()->timestamp);
        Http::fake(['slack.com/api/chat.postMessage' => fn (Request $request) => Http::response(['ok' => true, 'ts' => $postTs, 'message' => ['user' => ($this->slackIdOf)($this->member), 'text' => $request['text'], 'ts' => $postTs]])]);

        expect(fn () => ScheduleStaffMessage::ensureSendable($this->outsider, $this->channel, null, 'Later', false))->toThrow(ValidationException::class);
        $id = actingAs($this->member)->postJson(route('grp.chat.staff.slack.scheduled.store', ['slackChannel' => $this->channel->id]), ['text' => 'Later in private', 'send_at' => now()->addMinutes(5)->setTimezone($this->member->timezone_name)->format('Y-m-d H:i')])
            ->assertCreated()->assertJsonPath('data.target.name', '#'.$this->channel->name)->json('data.id');

        $this->travel(6)->minutes();
        \App\Actions\Chat\Staff\Scheduled\SendDueStaffMessages::run();

        expect(StaffMessageSchedule::find($id)->state)->toBe(StaffMessageSchedule::SENT);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://slack.com/api/chat.postMessage' && $request['text'] === 'Later in private' && $request->hasHeader('Authorization', 'Bearer '.$this->token));
    });

    test('no words of a private channel are queued, and an archive Slack reports closes the box', function () {
        Config::set('services.slack.signing_secret', 'shh');
        Queue::fake();
        $webhook = function (array $event) {
            $body      = json_encode(['type' => 'event_callback', 'event' => $event, 'authorizations' => [['team_id' => 'TOURTEAM', 'user_id' => 'UAIKUBOT', 'is_bot' => true]]]);
            $timestamp = (string) time();

            return $this->call('POST', route('webhooks.slack_events'), [], [], [], ['HTTP_X_SLACK_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:$timestamp:$body", 'shh'), 'CONTENT_TYPE' => 'application/json'], $body);
        };
        $webhook(['type' => 'message', 'channel' => $this->channel->slack_id, 'channel_type' => 'group', 'user' => ($this->slackIdOf)($this->colleague), 'text' => 'hush-hush', 'ts' => $this->ts])->assertOk();
        $webhook(['type' => 'reaction_added', 'user' => ($this->slackIdOf)($this->colleague), 'reaction' => 'tada', 'item' => ['type' => 'message', 'channel' => $this->channel->slack_id, 'ts' => $this->ts]])->assertOk();
        $message = SlackMessage::where('slack_channel_id', $this->channel->id)->sole();
        expect($message->text)->toBe('hush-hush')
            ->and($message->reactions()->pluck('name')->all())->toBe(['tada']);
        $queued = collect(Queue::pushedJobs())->flatten(1)->map(fn (array $pushed) => serialize(clone $pushed['job']))->implode('|');
        expect($queued)->toContain('AnnounceSlackPrivateMessage')->not->toContain('hush-hush');
        StoreSlackMessageReaction::assertNotPushed();

        Http::fake(['slack.com/api/chat.postMessage' => Http::response(['ok' => false, 'error' => 'is_archived'])]);
        ($this->post)($this->member)->assertUnprocessable();
        expect($this->channel->refresh()->is_archived)->toBeTrue();
    });
});

test('someone who has not joined Verba cannot write a 1:1 message in aiku; someone with no Slack is in automatically and can, INI-635', function () {
    \Illuminate\Support\Facades\Cache::forget('slack_workspace_name:main');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Http::fake(['slack.com/api/team.info' => Http::response(['ok' => true, 'team' => ['name' => 'Our Workspace']])]);
    $notJoined = ($this->makeUser)();
    $noSlack   = ($this->makeUser)(linked: false);
    $other     = ($this->makeUser)(linked: false);
    $blocked   = \App\Actions\Chat\Staff\StoreStaffConversation::make()->handle($notJoined, ['user_ids' => [$other->id]]);
    $open      = \App\Actions\Chat\Staff\StoreStaffConversation::make()->handle($noSlack, ['user_ids' => [$other->id]]);

    expect(SlackWriteAccess::joinPending($notJoined))->not->toBeNull()
        ->and($blocked->type)->toBe('dm');
    actingAs($notJoined)->postJson(route('grp.chat.staff.conversations.messages.store', $blocked->ulid), ['body' => 'hello'])->assertForbidden();
    expect($blocked->isDirectClosedTo($notJoined))->toBeTrue()
        ->and($open->isDirectClosedTo($noSlack))->toBeFalse()
        ->and(app(\App\Actions\Api\Group\Verba\GetMobileVerbaSettings::class)->handle($notJoined)['join']['dm'])->not->toBeNull()
        ->and(app(\App\Actions\Api\Group\Verba\GetMobileVerbaSettings::class)->handle($noSlack)['join']['dm'])->toBeNull()
        ->and(fn () => \App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage::ensureSendable($notJoined, null, $blocked, 'later', false))->toThrow(\Illuminate\Validation\ValidationException::class);

    $notJoined->update(['settings' => [...($notJoined->settings ?? []), 'verba_join_later_until' => now()->addDay()->toDateString()]]);
    expect(SlackWriteAccess::joinPending($notJoined->refresh()))->toBeNull()
        ->and($blocked->isDirectClosedTo($notJoined))->toBeTrue()
        ->and(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($notJoined->refresh())['verba_dm_join'])->not->toBeNull()
        ->and(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($noSlack)['verba_dm_join'])->toBeNull();
    actingAs($noSlack)->postJson(route('grp.chat.staff.conversations.messages.store', $open->ulid), ['body' => 'hello'])->assertSuccessful();

    $stranger = ($this->makeUser)(linked: false);
    $notJoined->update(['settings' => \Illuminate\Support\Arr::except($notJoined->settings ?? [], 'verba_join_later_until'), 'can_use_mcp' => true, 'can_use_mcp_verba_as_me' => true]);
    actingAs($notJoined->refresh());
    $asMe = (string) app(\App\Mcp\Tools\VerbaSendTool::class)->handle(new \Laravel\Mcp\Request(['to' => $stranger->username, 'text' => 'hello']))->content();
    expect($asMe)->toContain('has not joined Verba')
        ->and(\App\Models\Chat\StaffConversation::where('dm_key', \App\Models\Chat\StaffConversation::dmKey([$notJoined->id, $stranger->id]))->exists())->toBeFalse();
});

test('after the V·Ops deadline someone who has not opted in cannot read or write task and work chats, change or raise tasks, or start an Ask chat; opted in, no Slack, automatic messages, forwarded customer chats and reopening stay open, INI-635', function () {
    \Illuminate\Support\Facades\Cache::forget('slack_workspace_name:main');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Http::fake(['slack.com/api/team.info' => Http::response(['ok' => true, 'team' => ['name' => 'Our Workspace']])]);
    $notJoined = ($this->makeUser)();
    $noSlack   = ($this->makeUser)(linked: false);
    $optedIn   = ($this->makeUser)();
    $task      = \App\Actions\Tasks\StoreStaffTask::run($notJoined, ['subject' => 'Count the shelf', 'department' => 'warehouse']);
    $chat      = $task->conversation;
    $chat->addParticipants([$noSlack->id, $optedIn->id]);
    $send = fn (User $user) => actingAs($user)->postJson(route('grp.chat.staff.conversations.messages.store', $chat->ulid), ['body' => 'hello']);

    $send($notJoined)->assertSuccessful();
    $notJoined->update(['settings' => [...($notJoined->settings ?? []), 'verba_join_later_until' => now()->addDay()->toDateString()]]);
    expect(SlackWriteAccess::joinsLater($notJoined))->toBeTrue();

    SlackWriteAccess::$opsDeadlineOverride = '2020-01-01 00:00:00';
    expect(SlackWriteAccess::joinsLater($notJoined))->toBeFalse();
    $send($notJoined)->assertForbidden();
    expect(fn () => ScheduleStaffMessage::ensureSendable($notJoined, null, $chat, 'later', false))->toThrow(ValidationException::class)
        ->and(GetLoggedUser::run($notJoined)['verba_ops_join'])->toMatchArray(['closed' => true, 'ask_today' => false])
        ->and(GetLoggedUser::run($noSlack)['verba_ops_join'])->toBeNull();
    $send($noSlack)->assertSuccessful();

    actingAs($notJoined)->getJson(route('grp.chat.staff.conversations.messages.index', $chat->ulid))->assertForbidden();
    actingAs($noSlack)->getJson(route('grp.chat.staff.conversations.messages.index', $chat->ulid))->assertSuccessful();
    actingAs($notJoined)->patchJson(route('grp.tasks.update', $task->reference), ['status' => 'in_progress'])->assertForbidden();
    actingAs($notJoined)->postJson(route('grp.tasks.help.store', $task->reference), ['note' => 'help'])->assertForbidden();
    actingAs($notJoined)->postJson(route('grp.tasks.store'), ['subject' => 'Another', 'department' => 'warehouse'])->assertForbidden();
    actingAs($notJoined)->get(route('grp.tasks.show', $task->reference))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('ops_closed', true)->where('can_edit', false)->where('can_ask_for_help', false)->where('due_access.can_set', false));
    actingAs($notJoined);
    expect((string) app(\App\Mcp\Tools\StaffTaskWriteTool::class)->handle(new \Laravel\Mcp\Request(['reference' => $task->reference, 'status' => 'done']))->content())->toContain('V·Ops is closed to you');

    $before = $chat->messages()->count();
    \App\Actions\Chat\Staff\SendStaffMessage::run($chat, $notJoined, ['body' => 'automatic update']);
    expect($chat->messages()->count())->toBe($before + 1);

    ($this->connect)($optedIn, ['private_consented_at' => now(), 'needs_reconnect' => true]);
    $send($optedIn)->assertSuccessful();

    $forwarded = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => 'Forwarded', 'context_type' => 'ChatSession', 'context_id' => 1, 'created_by_user_id' => $notJoined->id]);
    expect($forwarded->isWriteClosedTo($notJoined))->toBeFalse();

    $shop     = $this->organisation->shops()->first();
    $customer = createCustomer($shop);
    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);
    SlackWriteAccess::$opsDeadlineOverride = '2999-01-01';
    $existing = \App\Actions\Chat\Staff\OpenStaffContextConversation::run($noSlack, $order, 'crm');
    SlackWriteAccess::$opsDeadlineOverride = '2020-01-01 00:00:00';
    expect(\App\Actions\Chat\Staff\OpenStaffContextConversation::run($notJoined, $order, 'crm')->id)->toBe($existing->id)
        ->and(fn () => \App\Actions\Chat\Staff\OpenStaffContextConversation::run($notJoined, $order, 'warehouse'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and(\App\Actions\Chat\Staff\OpenStaffContextConversation::run($noSlack, $order, 'warehouse')->context_type)->toBe('Order');
});

test('Not now for V·Ops lasts until the end of the day in the person\'s own timezone, and connecting from a chat returns to that chat, never to a path from the request, INI-635', function () {
    \Illuminate\Support\Facades\Cache::forget('slack_workspace_name:main');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Http::fake(['slack.com/api/team.info' => Http::response(['ok' => true, 'team' => ['name' => 'Our Workspace']])]);
    $user = ($this->makeUser)();
    $user->update(['timezone_id' => \App\Models\Helpers\Timezone::where('name', 'Pacific/Kiritimati')->value('id')]);
    $this->travelTo(now()->setTime(12, 0));
    actingAs($user)->patch(route('grp.models.profile.update'), ['verba_ops_not_now' => true])->assertSessionHasNoErrors();
    $until = $user->refresh()->settings['verba_ops_not_now_until'];
    expect($until)->toBe(now('Pacific/Kiritimati')->addDay()->toDateString())
        ->and(GetLoggedUser::run($user)['verba_ops_join']['ask_today'])->toBeFalse()
        ->and($user->settings)->not->toHaveKey('verba_join_later_until');
    $user->update(['settings' => [...$user->settings, 'verba_ops_not_now_until' => now('Pacific/Kiritimati')->toDateString()]]);
    expect(GetLoggedUser::run($user->refresh())['verba_ops_join'])->toMatchArray(['closed' => false, 'deadline' => \Illuminate\Support\Carbon::parse('2999-01-01')->toIso8601String(), 'ask_today' => true]);
    SlackWriteAccess::$opsDeadlineOverride = '2999-01-01 12:00:00 Europe/London';
    expect(GetLoggedUser::run($user)['verba_ops_join']['deadline'])->toBe('2999-01-01T12:00:00+00:00');
    SlackWriteAccess::$opsRehearsalOverride = now('Pacific/Kiritimati')->toDateString();
    expect(GetLoggedUser::run($user)['verba_ops_join']['rehearsal'])->toBeTrue();
    SlackWriteAccess::$opsRehearsalOverride = now('Pacific/Kiritimati')->addDay()->toDateString();
    expect(GetLoggedUser::run($user)['verba_ops_join']['rehearsal'])->toBeFalse();
    SlackWriteAccess::$opsDeadlineOverride = '2999-01-01';

    $task = \App\Actions\Tasks\StoreStaffTask::run($user, ['subject' => 'Count the shelf', 'department' => 'warehouse']);
    $plain = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => 'Plain', 'created_by_user_id' => $user->id]);
    $plain->participants()->attach($user->id);
    $stranger = \App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => 'Private', 'created_by_user_id' => ($this->makeUser)()->id]);

    foreach ([[$task->conversation->ulid, route('grp.chat.staff.ops.show', $task->conversation->ulid)], [$plain->ulid, route('grp.chat.staff.show', $plain->ulid)], [$stranger->ulid, null], ['https://evil.example/x', null]] as [$ulid, $expected]) {
        ($this->fakeSlack)($user);
        $response = actingAs($user)->get(route('grp.chat.staff.slack.connect.start', ['chat' => $ulid]));
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        expect(session(StartSlackConnection::STATE_KEY)['chat'])->toBe($expected === null ? null : $ulid);
        $callback = actingAs($user)->get(route('grp.chat.staff.slack.connect.callback', ['code' => 'code-c', 'state' => $query['state']]));
        $expected ? $callback->assertRedirect($expected) : $callback->assertRedirect(route('grp.profile.edit', ['section' => 'slack']));
        SlackConnection::where('user_id', $user->id)->delete();
    }
});

test('raising a task from a message does not post the Raised line into a direct chat the requester cannot write in, INI-635', function () {
    \Illuminate\Support\Facades\Cache::forget('slack_workspace_name:main');
    Config::set('services.slack.notifications.bot_user_oauth_token', 'xoxb-test');
    Http::fake(['slack.com/api/team.info' => Http::response(['ok' => true, 'team' => ['name' => 'Our Workspace']])]);
    $notJoined = ($this->makeUser)();
    $other     = ($this->makeUser)(linked: false);
    $dm        = \App\Actions\Chat\Staff\StoreStaffConversation::make()->handle($notJoined, ['user_ids' => [$other->id]]);
    $message   = \App\Actions\Chat\Staff\SendStaffMessage::run($dm, $other, ['body' => 'Please count the shelf']);

    $task = \App\Actions\Tasks\StoreStaffTask::run($notJoined, ['subject' => 'Count the shelf', 'department' => 'warehouse', 'source_message_id' => $message->id]);

    expect($task->reference)->toStartWith('TASK-')
        ->and($dm->messages()->count())->toBe(1);
});

function makeAgentOnlyVerbaUser(object $test, bool $linked = true): User
{
    $agentOrganisation = App\Models\SysAdmin\Organisation::where('group_id', $test->group->id)->where('type', App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::AGENT)->orderBy('id')->first()
        ?? App\Actions\SupplyChain\Agent\StoreAgent::make()->action($test->group, App\Models\SupplyChain\Agent::factory()->definition())->organisation;
    $user = ($test->makeUser)(null, $linked);
    DB::table('user_has_authorised_models')->insert(['org_id' => $agentOrganisation->id, 'user_id' => $user->id, 'model_type' => 'Organisation', 'model_id' => $agentOrganisation->id, 'created_at' => now(), 'updated_at' => now()]);
    $user->refresh();
    expect($user->worksOnlyForAgents())->toBeTrue();
    if ($linked) {
        expect(SlackChannel::linkedSlackPerson($user))->toBeNull();
        SlackUser::where('user_id', $user->id)->update(['link_confirmed_at' => now()]);
    }

    return $user;
}

test('INI-724 agent-only staff are Verba guests: added chats work, public channels only where their Slack account is a member, no open V·Desks or channel directory', function () {
    $s        = Str::upper(Str::random(6));
    $guest    = makeAgentOnlyVerbaUser($this);
    $noSlack  = makeAgentOnlyVerbaUser($this, linked: false);
    $clerk    = ($this->makeUser)();
    $inside   = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CGI{$s}", 'name' => "guest-in-{$s}", 'is_member' => true]);
    $outside  = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CGO{$s}", 'name' => "guest-out-{$s}", 'is_member' => true]);
    App\Models\Chat\SlackChannelMember::create(['slack_channel_id' => $inside->id, 'slack_user_id' => ($this->slackIdOf)($guest)]);
    ($this->connect)($guest, ['private_consented_at' => now()]);

    $verbaDesk    = fn (array $fields) => App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'created_by_user_id' => $clerk->id, ...$fields]);
    $teamTheyLeft = $verbaDesk(['name' => "guest-team-{$s}", 'team_job_position_codes' => []]);
    $teamTheyLeft->addParticipants([$guest->id]);
    App\Actions\Chat\Staff\LeaveStaffOpenChannel::run($teamTheyLeft, $guest);
    $verbaDesk(['name' => "guest-other-team-{$s}", 'team_job_position_codes' => []]);
    $verbaDesk(['name' => "guest-open-{$s}", 'is_open' => true]);

    expect($guest->isVerbaGuest())->toBeTrue()
        ->and(SlackChannel::userMayReadPublicChannels($guest))->toBeFalse()
        ->and(SlackChannel::visibleTo($guest)->pluck('id')->all())->toBe([$inside->id])
        ->and($outside->isVisibleTo($clerk))->toBeTrue()
        ->and(SlackChannel::visibleTo($noSlack)->exists())->toBeFalse()
        ->and(App\Models\Chat\StaffConversation::mayJoinOpenChannels($guest))->toBeFalse()
        ->and(App\Models\Chat\StaffConversation::openChannelsJoinableBy($guest)->pluck('id')->all())->toBe([$teamTheyLeft->id])
        ->and(SlackWriteAccess::allows($guest))->toBeTrue()
        ->and(array_keys(App\Actions\UI\Grp\Layout\GetGroupNavigation::make()->handle($guest)))->toContain('verba');

    $listed = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "GGL{$s}", 'name' => "listed-{$s}", 'is_private' => true, 'is_public' => false, 'is_listed' => true, 'is_member' => true]);
    App\Models\Chat\SlackChannelMember::create(['slack_channel_id' => $listed->id, 'slack_user_id' => ($this->slackIdOf)($clerk)]);
    require base_path('routes/channels.php');
    $liveAuth = Illuminate\Support\Facades\Broadcast::driver()->getChannels()['grp.slack.{groupId}'];

    expect(SlackChannel::listedTo($guest)->exists())->toBeFalse()
        ->and($liveAuth($guest, $this->group->id))->toBeFalse()
        ->and($liveAuth($clerk, $this->group->id))->toBeTrue()
        ->and(SlackWriteAccess::joinPending($guest, ignoreJoinLater: true))->toBeNull();

    actingAs($guest)->getJson(route('grp.chat.staff.slack.directory'))->assertForbidden();
    actingAs($guest)->getJson(route('grp.chat.staff.open_channels.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.ulid', $teamTheyLeft->ulid);

    $desk = App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "desk-{$s}"]);
    $desk->addParticipants([$clerk->id]);
    App\Actions\Chat\Staff\AddStaffConversationMembers::run($desk, $clerk, [$guest->id, $noSlack->id]);

    expect($desk->isActiveParticipant($guest->refresh()))->toBeTrue()
        ->and($desk->isActiveParticipant($noSlack->refresh()))->toBeTrue();
});

test('INI-724 a Verba admin makes an agent-only person a full member of Verba, and only Verba', function () {
    $s       = Str::upper(Str::random(6));
    $person  = makeAgentOnlyVerbaUser($this);
    $clerk   = ($this->makeUser)(null);
    $channel = SlackChannel::create(['group_id' => $this->group->id, 'slack_id' => "CFM{$s}", 'name' => "full-{$s}", 'is_member' => true]);
    $update  = fn (User $as, User $who, bool $on) => actingAs($as)->patchJson(route('grp.chat.staff.settings.agent_staff.update', $who->id), ['verba_full_member' => $on]);

    expect($this->user->authTo(App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum::VERBA_ADMIN->value))->toBeTrue()
        ->and($clerk->authTo(App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum::VERBA_ADMIN->value))->toBeFalse()
        ->and($channel->isVisibleTo($person))->toBeFalse();

    $update($clerk, $person, true)->assertForbidden();
    $update($this->user, $clerk, true)->assertForbidden();
    $update($person, $person, true)->assertForbidden();
    $admin = App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'language_id' => $this->user->language_id, 'status' => true]);
    $admin->assignRole(App\Enums\SysAdmin\Authorisation\RolesEnum::VERBA_ADMIN->value);
    $update($admin, $admin, true)->assertForbidden();
    expect($person->refresh()->verba_full_member)->toBeFalse();

    actingAs($this->user)->get(route('grp.chat.staff.settings.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('agentStaff', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $person->id && $row['verba_full_member'] === false)
            && !collect($rows)->contains(fn ($row) => $row['id'] === $clerk->id)));

    $update($this->user, $person, true)->assertOk()->assertJson(['verba_full_member' => true]);
    $person->refresh();

    expect($person->isVerbaGuest())->toBeFalse()
        ->and($person->worksOnlyForAgents())->toBeTrue()
        ->and($channel->isVisibleTo($person))->toBeTrue()
        ->and(App\Models\Chat\StaffConversation::mayJoinOpenChannels($person))->toBeTrue()
        ->and($person->audits()->latest('id')->first()?->new_values)->toHaveKey('verba_full_member');
    actingAs($person)->getJson(route('grp.chat.staff.slack.directory'))->assertOk();

    $openDesk    = App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "open-{$s}", 'is_open' => true]);
    $invitedDesk = App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "invited-{$s}", 'is_open' => true]);
    $invitedDesk->addParticipants([$clerk->id]);
    ($this->connect)($person, ['private_consented_at' => now()]);
    App\Actions\Chat\Staff\JoinStaffOpenChannel::run($openDesk, $person);
    App\Actions\Chat\Staff\AddStaffConversationMembers::run($invitedDesk, $clerk, [$person->id]);

    $update($this->user, $person, false)->assertOk();
    expect($channel->isVisibleTo($person->refresh()))->toBeFalse()
        ->and($openDesk->isActiveParticipant($person))->toBeFalse()
        ->and($invitedDesk->isActiveParticipant($person))->toBeTrue();
});

test('INI-753 a Verba admin archives the chats of someone who left, for everyone, and takes them off group chats', function () {
    Event::fake([App\Events\StaffConversationArchived::class, App\Events\StaffConversationMembersChanged::class, App\Events\StaffMessageSent::class]);
    $s         = Str::upper(Str::random(6));
    $leaver    = ($this->makeUser)(null, false);
    $colleague = ($this->makeUser)(null, false);
    $clerk     = ($this->makeUser)(null, false);
    $direct    = App\Actions\Chat\Staff\StoreStaffConversation::run($colleague, ['user_ids' => [$leaver->id]]);
    $desk      = App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "leaver-{$s}"]);
    $desk->addParticipants([$leaver->id, $colleague->id]);
    $team = App\Models\Chat\StaffConversation::create(['group_id' => $this->group->id, 'type' => 'group', 'name' => "team-{$s}", 'team_job_position_codes' => ['gp-hd']]);
    $team->addParticipants([$leaver->id, $colleague->id]);
    $archive = fn (User $as, User $who) => actingAs($as)->postJson(route('grp.chat.staff.leavers.archive', $who->id));
    $listed  = fn () => collect(actingAs($this->user)->getJson(route('grp.chat.staff.leavers.index'))->assertOk()->json('data'))->firstWhere('id', $leaver->id);

    $archive($this->user, $leaver)->assertForbidden();
    expect($listed())->toBeNull();

    $leaver->update(['status' => false]);
    $archive($clerk, $leaver)->assertForbidden();
    actingAs($clerk)->getJson(route('grp.chat.staff.leavers.index'))->assertForbidden();
    expect($listed())->toMatchArray(['direct_chats' => 1, 'group_chats' => 1]);

    $archive($this->user, $leaver)->assertOk()->assertExactJson(['direct_chats' => 1, 'group_chats' => 1]);

    expect(DB::table('staff_conversation_participants')->where('staff_conversation_id', $direct->id)->whereNull('archived_at')->count())->toBe(0)
        ->and(App\Models\Chat\StaffConversation::where('id', $direct->id)->exists())->toBeTrue()
        ->and($desk->isActiveParticipant($leaver))->toBeFalse()
        ->and($desk->isActiveParticipant($colleague))->toBeTrue()
        ->and($team->isActiveParticipant($leaver))->toBeTrue()
        ->and($desk->events()->where('kind', 'removed')->where('actor_user_id', $this->user->id)->where('subject_user_id', $leaver->id)->exists())->toBeTrue()
        ->and($listed())->toBeNull();
    Event::assertDispatched(App\Events\StaffConversationArchived::class, fn ($event) => $event->conversation->is($direct) && $event->user->is($colleague));
    Event::assertDispatched(App\Events\StaffConversationMembersChanged::class, fn ($event) => $event->conversation->is($desk));
});
