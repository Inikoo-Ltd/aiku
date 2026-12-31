<?php

/*
 * Author Louis Perez
 * Created on 18-09-2026
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Dispatching\Printer\ListPrintNodePrinters;
use App\Actions\SysAdmin\User\UI\GetLoggedUser;
use App\Actions\UI\Grp\GetFirstLoadProps;
use App\Actions\UI\Profile\GetDefaultHiddenRailBadges;
use App\Enums\UI\SysAdmin\ProfileTabsEnum;
use App\Models\SysAdmin\User;
use App\Notifications\WorkNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->group      = createGroup();
    $this->adminGuest = createAdminGuest($this->group);
    actingAs($this->adminGuest->getUser());
});

test('profile showcase exposes the contact name', function () {
    $user = $this->adminGuest->getUser();

    getJson(route('grp.profile.showcase.show'))
        ->assertOk()
        ->assertJsonPath('data.username', $user->username)
        ->assertJsonPath('data.contact_name', $user->contact_name)
        ->assertJsonMissingPath('data.email');
});

test('a nickname saved from the profile card is returned by the showcase', function () {
    patchJson(route('grp.models.profile.update'), ['nickname' => 'Card Nick'])->assertSuccessful();

    getJson(route('grp.profile.showcase.show'))
        ->assertOk()
        ->assertJsonPath('data.nickname', 'Card Nick');

    patchJson(route('grp.models.profile.update'), ['nickname' => 'x'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('nickname');
});

test('profile history is paginated 10 per page whatever is asked for', function () {
    $user = $this->adminGuest->getUser();
    DB::table('audits')->insert(collect(range(1, 12))->map(fn (int $index) => [
        'auditable_type' => 'User',
        'auditable_id'   => $user->id,
        'event'          => 'updated',
        'tags'           => '[]',
        'old_values'     => json_encode(['nickname' => "Before $index"]),
        'new_values'     => json_encode(['nickname' => "After $index"]),
        'created_at'     => now(),
        'updated_at'     => now(),
    ])->all());

    $firstPage = getJson(route('grp.profile.history.index', ['history_perPage' => 50]))
        ->assertOk()
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.current_page', 1);
    expect($firstPage->json('data'))->toHaveCount(10)
        ->and($firstPage->json('meta.total'))->toBeGreaterThanOrEqual(12);

    $secondPage = getJson(route('grp.profile.history.index', ['historyPage' => 2]))
        ->assertOk()
        ->assertJsonPath('meta.current_page', 2);
    expect($secondPage->json('data'))->not->toBeEmpty()
        ->and(collect($secondPage->json('data'))->pluck('id')->intersect(collect($firstPage->json('data'))->pluck('id')))->toBeEmpty();
});

test('personal settings page has breadcrumbs back to the profile', function () {
    $breadcrumbs = collect(get(route('grp.profile.edit'))->assertOk()->inertiaProps()['breadcrumbs']);

    expect($breadcrumbs->pluck('simple.route.name')->filter()->values()->all())
        ->toContain('grp.profile.show')
        ->and($breadcrumbs->last()['simple']['route']['name'])->toBe('grp.profile.edit')
        ->and($breadcrumbs->last()['simple']['label'])->toBe('Personal settings');
});

test('personal settings ask for the printers once the page is open instead of waiting for PrintNode', function () {
    Cache::put(ListPrintNodePrinters::cacheKey(), [['id' => 7, 'name' => 'Label printer', 'computer' => 'Bench', 'is_online' => true]], 60);

    $printerFields = collect(get(route('grp.profile.edit'))->assertOk()->inertiaProps('formData.blueprint'))
        ->flatMap(fn (array $section) => $section['fields'])
        ->only(['preferred_printer', 'preferred_leaflet_printer', 'preferred_document_printer']);

    expect($printerFields)->toHaveCount(3)
        ->each(fn ($field) => $field->options->toBe([])->fetchRoute->toBe(['name' => 'grp.profile.printers']));

    getJson(route('grp.profile.printers'))->assertOk()->assertExactJson([[
        'value' => 7, 'label' => 'Label printer, Bench', 'name' => 'Label printer', 'computer' => 'Bench', 'group' => 'Bench', 'through' => 'printnode', 'is_online' => true, 'is_virtual' => false,
    ]]);

    Cache::forget(ListPrintNodePrinters::cacheKey());

    getJson(route('grp.profile.printers'))->assertStatus(503);
});

test('profile tabs no longer list clocking or notifications', function () {
    expect(ProfileTabsEnum::navigation())
        ->not->toHaveKey('clocking')
        ->not->toHaveKey('dashboard')
        ->not->toHaveKey('notifications')
        ->toHaveKey('timesheets');

    getJson(route('grp.profile.page-head-tabs.show'))
        ->assertOk()
        ->assertJsonMissingPath('tabs.navigation.notifications');
});

function insertProfileNotification(User $user, string $type, string $title, string $body, ?string $readAt = null, ?string $createdAt = null): string
{
    $id = (string) Str::uuid();
    DB::table('notifications')->insert([
        'id'              => $id,
        'type'            => $type,
        'notifiable_type' => 'User',
        'notifiable_id'   => $user->id,
        'data'            => json_encode(['title' => $title, 'body' => $body]),
        'read_at'         => $readAt,
        'created_at'      => $createdAt ?? now(),
        'updated_at'      => $createdAt ?? now(),
    ]);

    return $id;
}

test('the all notifications list searches, filters by type and state, newest first, on the server', function () {
    $user   = $this->adminGuest->getUser();
    $marker = 'NotifSearch'.Str::random(8);

    $oldTicket   = insertProfileNotification($user, 'App\Notifications\TicketNotification', "Old ticket $marker", 'first', null, now()->subDays(3)->toDateTimeString());
    $newTicket   = insertProfileNotification($user, 'App\Notifications\TicketNotification', 'New ticket', "about $marker", null, now()->subDay()->toDateTimeString());
    $readArrival = insertProfileNotification($user, 'App\Notifications\ShopStockArrivalsNotification', "Back in stock $marker", 'stock', now()->toDateTimeString(), now()->subDays(2)->toDateTimeString());
    insertProfileNotification($user, WorkNotification::class, "Work $marker", 'mobile only');

    $search = getJson(route('grp.profile.notifications.index', ['filter' => ['search' => strtolower($marker)]]))->assertOk();
    expect(collect($search->json('data'))->pluck('id')->all())->toBe([$newTicket, $readArrival, $oldTicket])
        ->and($search->json('meta.total'))->toBe(3);

    $tickets = getJson(route('grp.profile.notifications.index', ['filter' => ['search' => $marker, 'type' => 'App\Notifications\TicketNotification']]))->assertOk();
    expect(collect($tickets->json('data'))->pluck('id')->all())->toBe([$newTicket, $oldTicket]);

    $unread = getJson(route('grp.profile.notifications.index', ['filter' => ['search' => $marker, 'state' => 'unread']]))->assertOk();
    expect(collect($unread->json('data'))->pluck('id')->all())->toBe([$newTicket, $oldTicket]);

    $read = getJson(route('grp.profile.notifications.index', ['filter' => ['search' => $marker, 'state' => 'read']]))->assertOk();
    expect(collect($read->json('data'))->pluck('id')->all())->toBe([$readArrival]);

    getJson(route('grp.profile.notifications.index', ['filter' => ['search' => $marker], 'notifications_perPage' => 50, 'notificationsPage' => 2]))
        ->assertOk()
        ->assertJsonPath('meta.per_page', 50)
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonCount(0, 'data');
});

test('notification types are listed per user with readable names and counts', function () {
    $user = $this->adminGuest->getUser();

    $countOf = fn (string $type) => collect(getJson(route('grp.profile.notifications.types'))->assertOk()->json())->firstWhere('value', $type)['count'] ?? 0;
    $ticketsBefore = $countOf('App\Notifications\TicketNotification');

    insertProfileNotification($user, 'App\Notifications\TicketNotification', 'Ticket', 'one');
    insertProfileNotification($user, 'App\Notifications\TicketNotification', 'Ticket', 'two');
    insertProfileNotification($user, 'App\Notifications\SupplierCatalogueRefreshedNotification', 'Catalogue', 'refreshed');
    insertProfileNotification($user, WorkNotification::class, 'Work', 'mobile only');

    $types = collect(getJson(route('grp.profile.notifications.types'))->assertOk()->json());

    expect($types->firstWhere('value', 'App\Notifications\TicketNotification'))
        ->toMatchArray(['label' => 'Tickets', 'group' => 'work', 'group_label' => 'Work', 'count' => $ticketsBefore + 2])
        ->and($types->firstWhere('value', 'App\Notifications\SupplierCatalogueRefreshedNotification'))
        ->toMatchArray(['label' => 'Supplier catalogue refreshed', 'group' => 'other'])
        ->and($types->pluck('value'))->not->toContain(WorkNotification::class)
        ->and($types->pluck('group')->unique()->values()->first())->toBe('work');
});

test('the notifications rail badge can be hidden like the others', function () {
    patchJson(route('grp.models.profile.update'), ['rail_hidden_badges' => ['notifications', 'tickets_queue']])->assertSuccessful();

    expect($this->adminGuest->getUser()->fresh()->settings['rail_hidden_badges'])->toBe(['notifications', 'tickets_queue']);

    patchJson(route('grp.models.profile.update'), ['rail_hidden_badges' => []])->assertSuccessful();
});

test('a person who never chose starts without the rail queues they never click', function () {
    $user = $this->adminGuest->getUser();
    $user->update(['settings' => collect($user->settings)->except(['rail_hidden_badges', 'rail_badges_chosen'])->all()]);
    DB::table('rail_usage')->where('user_id', $user->id)->delete();
    Cache::flush();

    expect(GetDefaultHiddenRailBadges::run($user))->toBe([]);

    foreach (range(1, GetDefaultHiddenRailBadges::MIN_DAYS_SEEN) as $daysAgo) {
        DB::table('rail_usage')->insert(['date' => now()->subDays($daysAgo)->toDateString(), 'user_id' => $user->id, 'view' => 'normal', 'button' => '', 'clicks' => 0]);
    }
    DB::table('rail_usage')->insert(['date' => now()->subDay()->toDateString(), 'user_id' => $user->id, 'view' => 'normal', 'button' => 'orders_waiting_in_crm', 'clicks' => 3]);
    DB::table('rail_usage')->insert(['date' => now()->subDays(40)->toDateString(), 'user_id' => $user->id, 'view' => 'normal', 'button' => 'tickets_to_fix', 'clicks' => 5]);
    Cache::flush();

    $hidden = GetLoggedUser::make()->handle($user->fresh())['settings']['rail_hidden_badges'];

    expect($hidden)->toContain('tickets_queue', 'master_updated', 'dispatching_waiting')
        ->not->toContain('crm_waiting', 'tasks', 'tickets_mine', 'notifications');

    actingAs($user->fresh());
    patchJson(route('grp.models.profile.update'), ['rail_hidden_badges' => []])->assertSuccessful();

    expect(GetLoggedUser::make()->handle($user->fresh())['settings']['rail_hidden_badges'])->toBe([]);

    DB::table('rail_usage')->where('user_id', $user->id)->delete();
});

test('the people filter on the rail is remembered per person', function () {
    $user = $this->adminGuest->getUser();
    actingAs($user->fresh());

    patchJson(route('grp.models.profile.update'), ['rail_people_filter' => 'team'])->assertSuccessful();
    expect(GetLoggedUser::make()->handle($user->fresh())['settings']['rail_people_filter'])->toBe('team');

    patchJson(route('grp.models.profile.update'), ['rail_people_filter' => 'everyone'])->assertUnprocessable();

    patchJson(route('grp.models.profile.update'), ['rail_people_filter' => 'all'])->assertSuccessful();
});

test('the rail gets the latest 50 notifications', function () {
    $user = $this->adminGuest->getUser();
    collect(range(1, 52))->each(fn (int $index) => insertProfileNotification($user, 'App\Notifications\TicketNotification', "Rail $index", 'body', null, now()->addMinutes($index)->toDateTimeString()));

    $notifications = GetFirstLoadProps::make()->badges($user)['notifications'];

    expect($notifications)->toHaveCount(50)
        ->and($notifications->first()->resolve()['title'])->toBe('Rail 52');
});

test('profile showcase shows the holiday left this year only to staff with a leave balance', function () {
    getJson(route('grp.profile.showcase.show'))
        ->assertOk()
        ->assertJsonPath('data.holiday', null);

    $user         = $this->adminGuest->getUser();
    $organisation = createOrganisation();
    $employee     = \App\Models\HumanResources\Employee::factory()->create([
        'organisation_id' => $organisation->id,
        'group_id'        => $this->group->id,
    ]);
    $user->employees()->attach($employee->id, ['group_id' => $this->group->id, 'organisation_id' => $organisation->id]);

    $contract = \App\Actions\HumanResources\EmployeeContract\StoreEmployeeContract::make()->action($employee, [
        'start_date'        => now()->startOfYear()->toDateString(),
        'annual_leave_days' => 20,
    ]);
    \App\Actions\HumanResources\Leave\GenerateEmployeeLeaveBalance::make()->handle($contract, now()->startOfYear())
        ->update(['annual_used' => 19.5]);

    getJson(route('grp.profile.showcase.show'))
        ->assertOk()
        ->assertJsonPath('data.holiday.annual_allowance', 20)
        ->assertJsonPath('data.holiday.annual_used', 19.5)
        ->assertJsonPath('data.holiday.annual_remaining', 0.5);
});
