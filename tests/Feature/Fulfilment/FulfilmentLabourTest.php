<?php

/*
 * Author: Raul Perusquia
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Billables\Service\StoreService;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentWorkSession\ChargeFulfilmentWorkSession;
use App\Actions\Fulfilment\FulfilmentWorkSession\DeleteFulfilmentWorkSession;
use App\Actions\Fulfilment\FulfilmentWorkSession\StopFulfilmentWorkSessionsLeftRunning;
use App\Actions\Fulfilment\FulfilmentWorkSession\StoreFulfilmentWorkSessions;
use App\Actions\Fulfilment\FulfilmentWorkSession\UI\GetFulfilmentLabourDashboard;
use App\Actions\Fulfilment\FulfilmentWorkSession\UnchargeFulfilmentWorkSession;
use App\Actions\Fulfilment\FulfilmentWorkSession\UpdateFulfilmentWorkSession;
use App\Actions\Fulfilment\RecurringBill\StoreRecurringBill;
use App\Actions\Fulfilment\RecurringBillTransaction\DeleteRecurringBillTransaction;
use App\Actions\Fulfilment\RecurringBillTransaction\UpdateRecurringBillTransaction;
use App\Http\Resources\Fulfilment\RecurringBillTransactionsResource;
use App\Actions\Fulfilment\RentalAgreement\StoreRentalAgreement;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Enums\Billables\Rental\RentalUnitEnum;
use App\Enums\Billables\Service\ServiceStateEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementBillingCycleEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementStateEnum;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Models\Fulfilment\FulfilmentWorkSession;
use App\Models\Fulfilment\RecurringBillTransaction;
use App\Models\Helpers\Address;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\Guest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->adminGuest   = createAdminGuest($this->organisation->group);
    $this->warehouse    = createWarehouse();
    $this->fulfilment   = createFulfilment($this->organisation);

    $this->newWorker = fn (): Employee => StoreEmployee::make()->action($this->organisation, [
        ...Employee::factory()->definition(),
        'contact_name' => 'Labour Worker '.Str::upper(Str::random(8)),
        'state'        => EmployeeStateEnum::WORKING,
        'positions'    => [],
    ]);

    $this->clock = function (Employee $employee, Carbon $from, ?Carbon $to): void {
        DB::table('time_trackers')->insert([
            'subject_type' => 'Employee',
            'subject_id'   => $employee->id,
            'status'       => $to ? 'closed' : 'open',
            'starts_at'    => $from,
            'ends_at'      => $to,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    };

    $this->secondsOf = fn (FulfilmentWorkSession $session): int => (int) FulfilmentWorkSession::whereKey($session->id)
        ->selectRaw(FulfilmentWorkSession::SECONDS_SQL.' as seconds')
        ->value('seconds');

    actingAs($this->adminGuest->getUser());
});

afterEach(function () {
    Carbon::setTestNow();
});

test('a supervisor starts the clock for several people and moving one to another job stops the first', function () {
    $first  = ($this->newWorker)();
    $second = ($this->newWorker)();

    post(route('grp.models.fulfilment.work_sessions.store', ['fulfilment' => $this->fulfilment->id]), [
        'employee_ids' => [$first->id, $second->id],
        'activity'     => 'goods_in',
        'note'         => 'container',
    ])->assertSessionHasNoErrors();

    $sessions = FulfilmentWorkSession::whereIn('employee_id', [$first->id, $second->id])->get();
    expect($sessions)->toHaveCount(2)
        ->and($sessions->whereNull('ended_at'))->toHaveCount(2)
        ->and($sessions->first()->recorded_by_user_id)->toBe($this->adminGuest->getUser()->id)
        ->and($sessions->first()->fulfilment_id)->toBe($this->fulfilment->id);

    Carbon::setTestNow(now()->addMinutes(40));
    StoreFulfilmentWorkSessions::make()->action($this->fulfilment, ['employee_ids' => [$first->id], 'activity' => 'loading_unloading']);

    $firstSessions = FulfilmentWorkSession::where('employee_id', $first->id)->orderBy('started_at')->get();
    expect($firstSessions)->toHaveCount(2)
        ->and($firstSessions[0]->ended_at->equalTo($firstSessions[1]->started_at))->toBeTrue()
        ->and($firstSessions[1]->ended_at)->toBeNull()
        ->and($firstSessions[1]->activity->value)->toBe('loading_unloading')
        ->and(FulfilmentWorkSession::where('employee_id', $second->id)->running()->count())->toBe(1);

    patch(route('grp.models.fulfilment_work_session.update', ['fulfilmentWorkSession' => $firstSessions[1]->id]), [
        'activity'               => 'put_away',
        'fulfilment_customer_id' => null,
        'started_at'             => $firstSessions[1]->started_at->toIso8601String(),
        'ended_at'               => null,
        'note'                   => null,
    ])->assertSessionHasNoErrors();
    expect($firstSessions[1]->refresh()->ended_at)->toBeNull()
        ->and($firstSessions[1]->activity->value)->toBe('put_away')
        ->and($firstSessions[1]->started_at->equalTo($firstSessions[0]->refresh()->ended_at))->toBeTrue();

    patch(route('grp.models.fulfilment_work_session.update', ['fulfilmentWorkSession' => $firstSessions[1]->id]), ['stop' => true])->assertSessionHasNoErrors();
    expect($firstSessions[1]->refresh()->ended_at)->not->toBeNull();
});

test('a period already worked is recorded for a customer and refused when it overlaps', function () {
    $worker   = ($this->newWorker)();
    $customer = StoreFulfilmentCustomer::make()->action($this->fulfilment, [
        'state'           => CustomerStateEnum::ACTIVE,
        'status'          => CustomerStatusEnum::APPROVED,
        'contact_name'    => 'labour test',
        'company_name'    => 'Labour Test '.Str::upper(Str::random(6)),
        'interest'        => ['items_storage'],
        'contact_address' => Address::factory()->definition(),
    ]);

    $session = StoreFulfilmentWorkSessions::make()->action($this->fulfilment, [
        'employee_ids'           => [$worker->id],
        'activity'               => 'put_away',
        'fulfilment_customer_id' => $customer->id,
        'started_at'             => now()->subHours(5)->toIso8601String(),
        'ended_at'               => now()->subHours(3)->toIso8601String(),
    ])->first();

    expect($session->ended_at)->not->toBeNull()
        ->and($session->fulfilment_customer_id)->toBe($customer->id)
        ->and(($this->secondsOf)($session))->toBe(7200);

    expect(fn () => StoreFulfilmentWorkSessions::make()->action($this->fulfilment, [
        'employee_ids' => [$worker->id],
        'activity'     => 'other',
        'started_at'   => now()->subHours(4)->toIso8601String(),
        'ended_at'     => now()->subHours(2)->toIso8601String(),
    ]))->toThrow(ValidationException::class)
        ->and(fn () => StoreFulfilmentWorkSessions::make()->action($this->fulfilment, [
            'employee_ids' => [$worker->id],
            'activity'     => 'other',
            'started_at'   => now()->subHours(2)->toIso8601String(),
            'ended_at'     => now()->addHour()->toIso8601String(),
        ]))->toThrow(ValidationException::class)
        ->and(FulfilmentWorkSession::where('employee_id', $worker->id)->count())->toBe(1);

    expect(fn () => UpdateFulfilmentWorkSession::make()->action($session, ['started_at' => now()->subHours(6)->toIso8601String(), 'ended_at' => null]))
        ->toThrow(ValidationException::class);

    $session->update(['left_running_at' => now()]);
    $session = UpdateFulfilmentWorkSession::make()->action($session, [
        'started_at' => $session->started_at->toIso8601String(),
        'ended_at'   => $session->ended_at->toIso8601String(),
    ]);
    expect($session->left_running_at)->toBeNull();

    $session = UpdateFulfilmentWorkSession::make()->action($session, [
        'activity'   => 'goods_in',
        'started_at' => now()->subHours(6)->toIso8601String(),
        'ended_at'   => now()->subHours(3)->toIso8601String(),
    ]);
    expect($session->activity->value)->toBe('goods_in')
        ->and(($this->secondsOf)($session))->toBe(10800);

    DeleteFulfilmentWorkSession::make()->action($session);
    expect(FulfilmentWorkSession::whereKey($session->id)->exists())->toBeFalse();
});

test('hours count only the time on the clock, and the dashboard splits them by person, activity and customer', function () {
    FulfilmentWorkSession::running()->update(['ended_at' => now()]);

    $clocking = ($this->newWorker)();
    $noClock  = ($this->newWorker)();
    $start    = now()->subHours(5)->startOfMinute();

    ($this->clock)($clocking, $start->copy()->subHour(), $start->copy()->addMinutes(90));
    ($this->clock)($clocking, $start->copy()->addHours(2), $start->copy()->addHours(6));

    $sessions = StoreFulfilmentWorkSessions::make()->action($this->fulfilment, [
        'employee_ids' => [$clocking->id, $noClock->id],
        'activity'     => 'picking_packing',
        'started_at'   => $start->toIso8601String(),
        'ended_at'     => $start->copy()->addHours(4)->toIso8601String(),
    ])->keyBy('employee_id');

    expect(($this->secondsOf)($sessions[$clocking->id]))->toBe((int) (3.5 * 3600))
        ->and(($this->secondsOf)($sessions[$noClock->id]))->toBe(4 * 3600);

    $dashboard = GetFulfilmentLabourDashboard::run($this->fulfilment, 'week');
    $people    = collect($dashboard['people'])->keyBy('id');

    expect($people[$clocking->id]['seconds'])->toBe((int) (3.5 * 3600))
        ->and($people[$clocking->id]['clocked_seconds'])->toBe((int) (6.5 * 3600))
        ->and($people[$clocking->id]['share'])->toBe(53.8)
        ->and($people[$noClock->id]['share'])->toBeNull()
        ->and($dashboard['kpis']['people']['value'])->toBeGreaterThanOrEqual(2)
        ->and(collect($dashboard['activities'])->firstWhere('activity', 'picking_packing')['seconds'])->toBeGreaterThanOrEqual((int) (7.5 * 3600))
        ->and(collect($dashboard['customers'])->firstWhere('id', null)['seconds'])->toBeGreaterThanOrEqual((int) (7.5 * 3600))
        ->and(array_sum($dashboard['daily']['hours']))->toBeGreaterThanOrEqual(7.5);

    $ranged = GetFulfilmentLabourDashboard::run($this->fulfilment, 'today', $dashboard['from'], $dashboard['to']);
    expect($ranged['period'])->toBe('custom')
        ->and($ranged['from'])->toBe($dashboard['from'])
        ->and($ranged['to'])->toBe($dashboard['to'])
        ->and($ranged['kpis']['seconds'])->toBe($dashboard['kpis']['seconds'])
        ->and(collect($ranged['people'])->keyBy('id')[$clocking->id]['share'])->toBe(53.8)
        ->and(GetFulfilmentLabourDashboard::run($this->fulfilment, 'week', $dashboard['to'], $dashboard['from'])['period'])->toBe('week')
        ->and(GetFulfilmentLabourDashboard::run($this->fulfilment, 'week', 'not-a-date', $dashboard['to'])['period'])->toBe('week')
        ->and(GetFulfilmentLabourDashboard::run($this->fulfilment, 'week', $dashboard['from'], now()->addDays(3)->toDateString())['period'])->toBe('week');

    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    get(route('grp.org.fulfilments.show.operations.labour', [$this->organisation->slug, $this->fulfilment->slug])."?from={$dashboard['from']}&to={$dashboard['to']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('dashboard.period', 'custom')->where('dashboard.from', $dashboard['from']));
});

test('a clock-in never closed and clockings that overlap do not add hours, and an overlap is told in the time zone of the form', function () {
    $forgetful = ($this->newWorker)();
    $doubled   = ($this->newWorker)();
    $onSite    = ($this->newWorker)();
    $now       = now()->startOfMinute();
    $record    = fn (Employee $employee, Carbon $from, ?Carbon $to): FulfilmentWorkSession => StoreFulfilmentWorkSessions::make()->action($this->fulfilment, [
        'employee_ids' => [$employee->id],
        'activity'     => 'goods_in',
        'started_at'   => $from->toIso8601String(),
        'ended_at'     => $to?->toIso8601String(),
    ])->first();

    ($this->clock)($forgetful, $now->copy()->subDays(3), null);
    ($this->clock)($forgetful, $now->copy()->subDays(2), null);
    ($this->clock)($forgetful, $now->copy()->subHours(29), null);
    $afterStaleClockIns  = $record($forgetful, $now->copy()->subHours(5), $now->copy()->subHours(3));
    $aroundStaleClockIn  = $record($forgetful, $now->copy()->subHours(30), $now->copy()->subHours(28));

    ($this->clock)($doubled, $now->copy()->subHours(6), $now->copy()->subHours(3));
    ($this->clock)($doubled, $now->copy()->subHours(4), $now->copy()->subHours(2));
    $overlapped = $record($doubled, $now->copy()->subHours(5), $now->copy()->subHour());

    ($this->clock)($onSite, $now->copy()->subDays(2), null);
    ($this->clock)($onSite, $now->copy()->subHours(2), null);
    $running = $record($onSite, $now->copy()->subHour(), null);

    $morningOnly = ($this->newWorker)();
    ($this->clock)($morningOnly, $now->copy()->subHours(40), $now->copy()->subHours(36));
    ($this->clock)($morningOnly, $now->copy()->subHours(35), null);
    $forgotToClockOut = $record($morningOnly, $now->copy()->subHours(40), $now->copy()->subHours(32));

    expect(($this->secondsOf)($afterStaleClockIns))->toBe(7200)
        ->and(($this->secondsOf)($aroundStaleClockIn))->toBe(7200)
        ->and(($this->secondsOf)($overlapped))->toBe(3 * 3600)
        ->and(($this->secondsOf)($running))->toBeBetween(3600, 4500)
        ->and(($this->secondsOf)($forgotToClockOut))->toBe(4 * 3600);

    $people = collect(GetFulfilmentLabourDashboard::run($this->fulfilment, 'week')['people'])->keyBy('id');

    expect($people[$forgetful->id]['seconds'])->toBe(14400)
        ->and($people[$forgetful->id]['clocked_seconds'])->toBe(0)
        ->and($people[$forgetful->id]['share'])->toBeNull()
        ->and($people[$doubled->id]['clocked_seconds'])->toBe(4 * 3600)
        ->and($people[$doubled->id]['share'])->toBe(75.0)
        ->and($people[$onSite->id]['clocked_seconds'])->toBeBetween(7200, 8100);

    $formZone = '+05:45';
    $inForm   = fn (Carbon $moment): string => $moment->copy()->setTimezone($formZone)->toIso8601String();
    $told     = $overlapped->started_at->copy()->setTimezone($formZone)->format('D j M H:i');

    expect(fn () => $record($doubled, Carbon::parse($inForm($now->copy()->subHours(4))), Carbon::parse($inForm($now->copy()->subHours(2)))))
        ->toThrow(ValidationException::class, $told)
        ->and(fn () => UpdateFulfilmentWorkSession::make()->action($record($doubled, $now->copy()->subHours(9), $now->copy()->subHours(8)), [
            'started_at' => $inForm($now->copy()->subHours(9)),
            'ended_at'   => $inForm($now->copy()->subHours(4)),
        ]))->toThrow(ValidationException::class, $told);
});

test('a job left running ends at the clock-out, or is flagged when there is no clock-out to go by', function () {
    $wentHome   = ($this->newWorker)();
    $atLunch    = ($this->newWorker)();
    $stillIn    = ($this->newWorker)();
    $neverClock = ($this->newWorker)();

    $clockOut = now()->subHours(3)->startOfMinute();
    ($this->clock)($wentHome, now()->subHours(9), $clockOut);
    ($this->clock)($atLunch, now()->subHours(5), now()->subMinutes(20));
    ($this->clock)($stillIn, now()->subHours(5), null);

    $start = fn (Employee $employee, int $hoursAgo) => FulfilmentWorkSession::create([
        'group_id'        => $this->fulfilment->group_id,
        'organisation_id' => $this->fulfilment->organisation_id,
        'fulfilment_id'   => $this->fulfilment->id,
        'employee_id'     => $employee->id,
        'activity'        => 'other',
        'started_at'      => now()->subHours($hoursAgo),
    ]);

    $sessions = [
        'went_home'   => $start($wentHome, 6),
        'at_lunch'    => $start($atLunch, 4),
        'still_in'    => $start($stillIn, 4),
        'never_clock' => $start($neverClock, 17),
    ];

    StopFulfilmentWorkSessionsLeftRunning::run();

    expect($sessions['went_home']->refresh()->ended_at->equalTo($clockOut))->toBeTrue()
        ->and($sessions['went_home']->left_running_at)->toBeNull()
        ->and($sessions['at_lunch']->refresh()->ended_at)->toBeNull()
        ->and($sessions['still_in']->refresh()->ended_at)->toBeNull()
        ->and($sessions['never_clock']->refresh()->ended_at)->not->toBeNull()
        ->and($sessions['never_clock']->left_running_at)->not->toBeNull();

    $leftRunning = collect(GetFulfilmentLabourDashboard::run($this->fulfilment, 'today')['left_running'])->pluck('id');
    expect($leftRunning)->toContain($sessions['never_clock']->id)
        ->not->toContain($sessions['went_home']->id);
});

test('UI labour page shows the dashboard and the work recorded, and only supervisors record', function () {
    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    Carbon::setTestNow(now()->startOfSecond());
    $worker = ($this->newWorker)();
    StoreFulfilmentWorkSessions::make()->action($this->fulfilment, ['employee_ids' => [$worker->id], 'activity' => 'goods_in']);

    $labour  = route('grp.org.fulfilments.show.operations.labour', [$this->organisation->slug, $this->fulfilment->slug]);
    $session = FulfilmentWorkSession::where('employee_id', $worker->id)->first();

    get($labour)->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Fulfilment/Labour')
        ->where('can_record', true)
        ->where('can_charge', true)
        ->where('routes.charge.name', 'grp.models.fulfilment_work_session.charge')
        ->where('routes.uncharge.name', 'grp.models.fulfilment_work_session.uncharge')
        ->has('currency')
        ->has('activities', 5)
        ->has('staff')
        ->has('dashboard.kpis.seconds')
        ->where('dashboard.working_now', fn ($workingNow) => collect($workingNow)->contains('employee_id', $worker->id)));

    get($labour.'?tab=sessions')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Fulfilment/Labour')
        ->has('sessions.data.0.seconds')
        ->where('sessions.data', fn ($rows) => collect($rows)->contains('employee_id', $worker->id)));

    get($labour.'?tab=sessions&sessions_sort=-seconds&sessions_elements[activity]=goods_in&sessions_filter[global]='.urlencode(Str::after($worker->contact_name, 'Labour Worker ')))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sessions.data', 1)
            ->where('sessions.data.0.employee_id', $worker->id));
    get($labour.'?tab=sessions&sessions_elements[activity]=put_away')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sessions.data', fn ($rows) => !collect($rows)->contains('employee_id', $worker->id)));

    setPermissionsTeamId($this->organisation->group_id);
    $viewer = StoreGuest::make()->action($this->organisation->group, [...Guest::factory()->definition(), 'positions' => []])->getUser();
    $viewer->givePermissionTo("fulfilment-shop.{$this->fulfilment->id}.view");
    actingAs($viewer->refresh());

    get($labour)->assertInertia(fn (AssertableInertia $page) => $page->where('can_record', false)->where('staff', [])->where('can_charge', false)->where('services', []));
    post(route('grp.models.fulfilment.work_sessions.store', ['fulfilment' => $this->fulfilment->id]), ['employee_ids' => [$worker->id], 'activity' => 'other'])->assertForbidden();
    patch(route('grp.models.fulfilment_work_session.update', ['fulfilmentWorkSession' => $session->id]), ['stop' => true])->assertForbidden();
    delete(route('grp.models.fulfilment_work_session.delete', ['fulfilmentWorkSession' => $session->id]))->assertForbidden();
    expect($session->refresh()->ended_at)->toBeNull();

    $warehouseSupervisor = StoreGuest::make()->action($this->organisation->group, [...Guest::factory()->definition(), 'positions' => []])->getUser();
    $warehouseSupervisor->givePermissionTo("supervisor-incoming.{$this->fulfilment->warehouses->first()->id}");
    actingAs($warehouseSupervisor->refresh());

    get($labour)->assertInertia(fn (AssertableInertia $page) => $page->where('can_record', true)->where('can_charge', false)->where('services', []));
    Carbon::setTestNow(now()->addMinute());
    post(route('grp.models.fulfilment.work_sessions.store', ['fulfilment' => $this->fulfilment->id]), ['employee_ids' => [$worker->id], 'activity' => 'other'])->assertSessionHasNoErrors();
    expect(FulfilmentWorkSession::where('employee_id', $worker->id)->running()->value('activity')->value)->toBe('other');

    $charger = StoreGuest::make()->action($this->organisation->group, [...Guest::factory()->definition(), 'positions' => []])->getUser();
    $charger->givePermissionTo("fulfilment-shop.{$this->fulfilment->id}.edit");
    actingAs($charger->refresh());
    get($labour)->assertInertia(fn (AssertableInertia $page) => $page->where('can_record', false)->where('can_charge', true)->has('services'));

    $outsider = StoreGuest::make()->action($this->organisation->group, [...Guest::factory()->definition(), 'positions' => []])->getUser();
    actingAs($outsider->refresh());
    get($labour)->assertForbidden();
});

test('a finished job is charged to the open bill of its customer for the quantity confirmed, and stays locked while charged', function () {
    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    $worker   = ($this->newWorker)();
    $customer = StoreFulfilmentCustomer::make()->action($this->fulfilment, [
        'state'           => CustomerStateEnum::ACTIVE,
        'status'          => CustomerStatusEnum::APPROVED,
        'contact_name'    => 'labour charge test',
        'company_name'    => 'Labour Charge '.Str::upper(Str::random(6)),
        'interest'        => ['items_storage'],
        'contact_address' => Address::factory()->definition(),
    ]);
    $service = StoreService::make()->action($this->fulfilment->shop, [
        'code'  => 'LAB'.Str::upper(Str::random(5)),
        'name'  => 'Half hour of warehouse work',
        'price' => 13.75,
        'unit'  => RentalUnitEnum::DAY->value,
        'state' => ServiceStateEnum::ACTIVE,
    ]);
    $charge = ['asset_id' => $service->asset_id, 'quantity' => 3];

    $session = StoreFulfilmentWorkSessions::make()->action($this->fulfilment, [
        'employee_ids'           => [$worker->id],
        'activity'               => 'loading_unloading',
        'fulfilment_customer_id' => $customer->id,
        'started_at'             => now()->subHours(3)->toIso8601String(),
        'ended_at'               => now()->subHours(2)->subMinutes(35)->toIso8601String(),
    ])->first();

    expect(fn () => ChargeFulfilmentWorkSession::make()->action($session, $charge))->toThrow(ValidationException::class, 'no open bill');

    $rentalAgreement = StoreRentalAgreement::make()->action($customer, [
        'billing_cycle' => RentalAgreementBillingCycleEnum::MONTHLY,
        'state'         => RentalAgreementStateEnum::ACTIVE,
    ]);
    if (!$customer->refresh()->currentRecurringBill) {
        StoreRecurringBill::make()->action($rentalAgreement, ['start_date' => now()]);
    }
    $recurringBill = $customer->refresh()->currentRecurringBill;
    expect($recurringBill)->not->toBeNull();

    $running = StoreFulfilmentWorkSessions::make()->action($this->fulfilment, ['employee_ids' => [$worker->id], 'activity' => 'other', 'fulfilment_customer_id' => $customer->id])->first();
    expect(fn () => ChargeFulfilmentWorkSession::make()->action($running, $charge))->toThrow(ValidationException::class, 'Stop the job');

    $chargeRoute = route('grp.models.fulfilment_work_session.charge', ['fulfilmentWorkSession' => $session->id]);
    post($chargeRoute, ['asset_id' => $service->asset_id, 'quantity' => 0])->assertSessionHasErrors('quantity');
    $notOnSale = StoreService::make()->action($this->fulfilment->shop, [
        'code'  => 'LAB'.Str::upper(Str::random(5)),
        'name'  => 'Service still being set up',
        'price' => 5,
        'unit'  => RentalUnitEnum::DAY->value,
        'state' => ServiceStateEnum::IN_PROCESS,
    ]);
    post($chargeRoute, ['asset_id' => $notOnSale->asset_id, 'quantity' => 1])->assertSessionHasErrors('asset_id');
    post($chargeRoute, $charge)->assertSessionHasNoErrors();

    $session->refresh();
    $line = RecurringBillTransaction::find($session->recurring_bill_transaction_id);
    expect($line)->not->toBeNull()
        ->and($line->recurring_bill_id)->toBe($recurringBill->id)
        ->and($line->item_type)->toBe('Service')
        ->and((float) $line->quantity)->toBe(3.0)
        ->and((float) $line->net_amount)->toBe(41.25)
        ->and((float) $session->charged_quantity)->toBe(3.0)
        ->and($session->charged_by_user_id)->toBe($this->adminGuest->getUser()->id)
        ->and((float) $recurringBill->refresh()->net_amount)->toBe(41.25);

    post($chargeRoute, $charge)->assertSessionHasErrors('quantity');
    expect(RecurringBillTransaction::where('recurring_bill_id', $recurringBill->id)->count())->toBe(1)
        ->and(fn () => UpdateFulfilmentWorkSession::make()->action($session, ['activity' => 'other']))->toThrow(ValidationException::class, 'take the charge off')
        ->and(fn () => DeleteFulfilmentWorkSession::make()->action($session))->toThrow(ValidationException::class, 'take the charge off');

    $customerRow = collect(GetFulfilmentLabourDashboard::run($this->fulfilment, 'week')['customers'])->firstWhere('id', $customer->id);
    expect($customerRow['charged_seconds'])->toBe(25 * 60)
        ->and($customerRow['seconds'])->toBeGreaterThanOrEqual(25 * 60);

    get(route('grp.org.fulfilments.show.operations.labour', [$this->organisation->slug, $this->fulfilment->slug]).'?tab=sessions&sessions_elements[activity]=loading_unloading&sessions_filter[global]='.urlencode(Str::after($worker->contact_name, 'Labour Worker ')))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('services', fn ($services) => collect($services)->contains(fn ($option) => $option['id'] === $service->asset_id && $option['price'] === 13.75 && $option['name'] === 'Half hour of warehouse work'))
            ->where('sessions.data.0.charged', true)
            ->where('sessions.data.0.charged_quantity', 3)
            ->where('sessions.data.0.charged_service', 'Half hour of warehouse work'));

    setPermissionsTeamId($this->organisation->group_id);
    $warehouseSupervisor = StoreGuest::make()->action($this->organisation->group, [...Guest::factory()->definition(), 'positions' => []])->getUser();
    $warehouseSupervisor->givePermissionTo("supervisor-incoming.{$this->fulfilment->warehouses->first()->id}");
    actingAs($warehouseSupervisor->refresh());
    delete($chargeRoute)->assertForbidden();
    post(route('grp.models.fulfilment_work_session.charge', ['fulfilmentWorkSession' => $running->id]), $charge)->assertForbidden();
    actingAs($this->adminGuest->getUser());

    delete($chargeRoute)->assertSessionHasNoErrors();
    expect($session->refresh()->recurring_bill_transaction_id)->toBeNull()
        ->and($session->charged_quantity)->toBeNull()
        ->and(RecurringBillTransaction::find($line->id))->toBeNull()
        ->and(UpdateFulfilmentWorkSession::make()->action($session, ['activity' => 'other'])->activity->value)->toBe('other');

    $session = ChargeFulfilmentWorkSession::make()->action($session, ['asset_id' => $service->asset_id, 'quantity' => 1.5]);
    expect((float) RecurringBillTransaction::find($session->recurring_bill_transaction_id)->net_amount)->toBe(20.63);
    DeleteRecurringBillTransaction::make()->action($session->recurringBillTransaction);
    expect($session->refresh()->recurring_bill_transaction_id)->toBeNull()
        ->and($session->charged_quantity)->toBeNull()
        ->and($session->charged_asset_id)->toBeNull()
        ->and($session->charged_at)->toBeNull();

    $session = ChargeFulfilmentWorkSession::make()->action($session, $charge);
    $line    = UpdateRecurringBillTransaction::make()->action($session->recurringBillTransaction, ['quantity' => 5]);
    $description = RecurringBillTransactionsResource::make($line->setAttribute('asset_unit', 'service'))->toArray(request())['description'];
    expect((float) $session->refresh()->charged_quantity)->toBe(5.0)
        ->and($description['model'])->toBe('Labour')
        ->and($description['title'])->toBe('Other manual work');

    $leftRunning = StoreFulfilmentWorkSessions::make()->action($this->fulfilment, [
        'employee_ids'           => [$worker->id],
        'activity'               => 'goods_in',
        'fulfilment_customer_id' => $customer->id,
        'started_at'             => now()->subHours(6)->toIso8601String(),
        'ended_at'               => now()->subHours(5)->toIso8601String(),
    ])->first();
    $leftRunning->update(['left_running_at' => now()]);
    expect(fn () => ChargeFulfilmentWorkSession::make()->action($leftRunning, $charge))->toThrow(ValidationException::class, 'really ended');

    $recurringBill->update(['status' => RecurringBillStatusEnum::FORMER]);
    expect(fn () => UnchargeFulfilmentWorkSession::make()->action($session))->toThrow(ValidationException::class, 'already invoiced')
        ->and($session->refresh()->recurring_bill_transaction_id)->not->toBeNull();
});
