<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 25 Nov 2024 11:48:10 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Production\Artefact\StoreArtefact;
use App\Actions\Production\ArtefactDepartment\StoreArtefactDepartment;
use App\Actions\Production\Artefact\SetArtefactsRecipe;
use App\Actions\Production\Artefact\UI\GetArtefactManufactureTasks;
use Illuminate\Support\Carbon;
use App\Actions\Production\Artisan\AttachArtisan;
use App\Actions\Production\Artisan\DetachArtisan;
use App\Actions\Production\Artisan\ToggleArtisanInRoster;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Models\HumanResources\Employee;
use App\Actions\Production\JobOrder\ConfirmJobOrder;
use App\Actions\Production\JobOrder\StoreJobOrder;
use App\Actions\Production\ManufactureTask\StoreManufactureTask;
use App\Actions\Production\Artefact\AttachManufactureTaskToArtefact;
use App\Actions\Production\JobOrderItem\StoreJobOrderItem;
use App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Actions\Production\Production\StoreProduction;
use App\Actions\Production\RawMaterial\StoreRawMaterial;
use App\Enums\Production\ManufactureTask\ManufactureTaskOperativeRewardAllowanceTypeEnum;
use App\Enums\Production\ManufactureTask\ManufactureTaskOperativeRewardTermsEnum;
use App\Enums\Production\RawMaterial\RawMaterialStateEnum;
use App\Enums\Production\RawMaterial\RawMaterialTypeEnum;
use App\Enums\Production\RawMaterial\RawMaterialUnitEnum;
use App\Models\Production\Artefact;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\ManufactureTask;
use App\Models\Production\Production;
use App\Models\Production\RawMaterial;
use Config;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

require_once __DIR__.'/../Support/ProductionHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->group        = group();
    setPermissionsTeamId($this->group->id);
    $this->guest        = createAdminGuest($this->group);
    ManufactureTaskSession::where('user_id', $this->guest->getUser()->id)
        ->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);

    $production = Production::orderBy('id')->first();
    if (!$production) {
        data_set($storeData, 'code', 'CODE');
        data_set($storeData, 'name', 'NAME');

        $production = StoreProduction::make()->action(
            $this->organisation,
            $storeData
        );
    }
    $this->production = $production;

    $artefact = Artefact::orderBy('id')->first();
    if (!$artefact) {
        data_set($storeData, 'code', 'CODE');
        data_set($storeData, 'name', 'NAME');
        data_set($storeData, 'state', \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value);

        $artefact = StoreArtefact::make()->action(
            $this->production,
            $storeData
        );
    }
    $this->artefact = $artefact;

    $rawMaterial = RawMaterial::orderBy('id')->first();
    if (!$rawMaterial) {
        data_set($storeData, 'type', RawMaterialTypeEnum::CONSUMABLE->value);
        data_set($storeData, 'state', RawMaterialStateEnum::ORPHAN->value);
        data_set($storeData, 'code', 'CODE');
        data_set($storeData, 'description', 'desc');
        data_set($storeData, 'unit', RawMaterialUnitEnum::KILOGRAM->value);
        data_set($storeData, 'unit_cost', 10);

        $rawMaterial = StoreRawMaterial::make()->action(
            $this->production,
            $storeData
        );
    }
    $this->rawMaterial = $rawMaterial;

    $manufactureTask = ManufactureTask::where('code', '!=', 'PROD')->orderBy('id')->first();
    if (!$manufactureTask) {
        data_set($storeData, 'code', 'CODE');
        data_set($storeData, 'name', 'name');
        data_set($storeData, 'task_materials_cost', 10);
        data_set($storeData, 'task_energy_cost', 10);
        data_set($storeData, 'task_other_cost', 10);
        data_set($storeData, 'task_work_cost', 10);
        data_set($storeData, 'task_lower_target', 10);
        data_set($storeData, 'task_upper_target', 10);
        data_set($storeData, 'operative_reward_terms', ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT->value);
        data_set($storeData, 'operative_reward_allowance_type', ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY->value);
        data_set($storeData, 'operative_reward_amount', 10);

        $manufactureTask = StoreManufactureTask::make()->action(
            $this->production,
            $storeData
        );
    }
    $this->manufactureTask = $manufactureTask;
    $this->artisan('group:seed_aiku_scoped_sections')->assertExitCode(0);

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->guest->getUser());

});

test('UI show artisans dashboard', function () {
    $response = get(route('grp.org.productions.show.artisans.dashboard', [
        $this->organisation->slug,
        $this->production->slug,
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Production/ArtisansDashboard')
            ->has('artisans')
            ->missing('payroll_export_route')
            ->has('breadcrumbs', 3);
    });
});

test('UI show manufacture payroll', function () {
    ensurePayBandZero($this->production);
    $response = get(route('grp.org.productions.show.artisans.payroll', [
        $this->organisation->slug,
        $this->production->slug,
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Production/ManufacturePayroll')
            ->has('payroll_export_route')
            ->where('breadcrumbs', fn ($breadcrumbs) => collect($breadcrumbs)->last()['simple']['route']['name'] === 'grp.org.productions.show.artisans.payroll');
    });
});

test('UI index job orders', function () {
    $response = get(route('grp.org.productions.show.operations.job-orders.index', [
        $this->organisation->slug,
        $this->production->slug,
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Production/JobOrders')
            ->has('data')
            ->has('pageHead')
            ->has('breadcrumbs');
    });
});

test('UI show job order', function () {
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $response = get(route('grp.org.productions.show.operations.job-orders.show', [
        $this->organisation->slug,
        $this->production->slug,
        $jobOrder->slug,
    ]));
    $response->assertInertia(function (AssertableInertia $page) use ($jobOrder) {
        $page
            ->component('Org/Production/JobOrder')
            ->where('job_order.reference', $jobOrder->reference)
            ->has('items')
            ->has('artefact_options');
    });
});

test('job order prints a job list pdf', function () {
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    get(route('grp.org.productions.show.operations.job-orders.pdf', [
        $this->organisation->slug,
        $this->production->slug,
        $jobOrder->slug,
    ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('payroll csv export aggregates closed sessions with snapshotted rates', function () {
    ensurePayBandZero($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first()),
        ['quantity_made' => 5]
    );

    $response = get(route('grp.org.productions.show.artisans.payroll.export', [
        $this->organisation->slug,
        $this->production->slug,
        'from'     => now()->toDateString(),
        'to'       => now()->toDateString(),
        'detailed' => 1,
    ]));

    $response->assertOk();
    $response->assertDownload();

    ob_start();
    $response->sendContent();
    $csv = ob_get_clean();

    expect($csv)->toContain('"Worker","Task code"')
        ->and($csv)->toContain($this->manufactureTask->code);
});

test('a voided session removes its quantities from the task and payroll', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user     = $this->guest->getUser();
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 20]);
    ConfirmJobOrder::make()->action($jobOrder);

    $task = $item->tasks()->first();
    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($user, $task),
        ['quantity_made' => 15]
    );
    $session = CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($user, $task),
        ['quantity_made' => 5]
    );

    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    VoidManufactureTaskSession::make()->action($session);

    $task->refresh();
    expect($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED)
        ->and($task->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS)
        ->and((float)$task->quantity_made)->toBe(15.0);

    expect(fn () => VoidManufactureTaskSession::make()->action($session))
        ->toThrow(ValidationException::class);
});

test('UI index artisans aggregates worker sessions', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, [
        'artefact_id' => $this->artefact->id,
        'quantity'    => 5,
    ]);
    ConfirmJobOrder::make()->action($jobOrder);
    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $jobOrderItem->tasks()->first());
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 5]);

    $response = get(route('grp.org.productions.show.artisans.index', [
        $this->organisation->slug,
        $this->production->slug,
        'from' => now()->toDateString(),
        'to'   => now()->toDateString(),
    ]));
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Production/Artisans')
        ->has('period')
        ->has('manufacture_tasks')
        ->has('artisans.0', fn (AssertableInertia $page) => $page
            ->has('worker')
            ->has('number_sessions')
            ->has('earned')
            ->has('jobs')
            ->etc()));

    $job = collect(collect($response->viewData('page')['props']['artisans'])->firstWhere('user_id', $this->guest->getUser()->id)['jobs'])
        ->firstWhere('job_order_item_id', $jobOrderItem->id);
    expect($job['job_order_reference'])->toBe($jobOrder->reference)
        ->and($job['steps'][0]['task_name'])->toBe($this->manufactureTask->name)
        ->and($job['steps'][0]['quantity_made'])->toEqual(5)
        ->and($job['steps'][0]['sessions'])->toHaveCount(1);
});

test('performance breakdown groups a job with steps from two different operators', function () {
    $secondTask = stepTestManufactureTask($this->production);

    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);

    $firstUser  = $this->guest->getUser();
    $secondUser = stepTestSecondOperator($this->group);

    [$firstTask, $lastTask] = $jobOrderItem->tasks()->orderBy('position')->get();

    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($firstUser, $firstTask),
        ['quantity_made' => 5]
    );
    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($secondUser, $lastTask),
        ['quantity_made' => 5]
    );

    $props = get(route('grp.org.productions.show.artisans.index', [
        $this->organisation->slug,
        $this->production->slug,
        'from' => now()->toDateString(),
        'to'   => now()->toDateString(),
    ]))->viewData('page')['props'];

    $firstUsersJob = collect(collect($props['artisans'])->firstWhere('user_id', $firstUser->id)['jobs'])->firstWhere('job_order_item_id', $jobOrderItem->id);
    expect($firstUsersJob['job_order_reference'])->toBe($jobOrder->reference)
        ->and(collect($firstUsersJob['steps'])->pluck('task_name')->all())->toBe([$this->manufactureTask->name]);

    $filteredProps = get(route('grp.org.productions.show.artisans.index', [
        $this->organisation->slug,
        $this->production->slug,
        'from'                => now()->toDateString(),
        'to'                  => now()->toDateString(),
        'manufacture_task_id' => $secondTask->id,
    ]))->viewData('page')['props'];

    $filteredArtisans = collect($filteredProps['artisans']);
    expect($filteredArtisans->pluck('user_id')->all())->toContain($secondUser->id)
        ->and($filteredArtisans->flatMap(fn ($artisan) => $artisan['jobs'])->flatMap(fn ($job) => $job['steps'])->pluck('manufacture_task_id')->unique()->values()->all())
        ->toBe([$secondTask->id]);
});

test('performance breakdown keeps two artefacts of one job order apart and takes breaks out of the hours', function () {
    $otherArtefact = Artefact::where('production_id', $this->production->id)->where('code', 'PERF-2')->first()
        ?? StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'PERF-2', 'name' => 'Second artefact']);
    $sameNamedTask = stepTestManufactureTask($this->production, 'SAMENAME', $this->manufactureTask->name);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $sameNamedTask->id         => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    $otherArtefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $jobOrder  = StoreJobOrder::make()->action($this->production, []);
    $firstItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);
    $otherItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $otherArtefact->id, 'quantity' => 6]);
    ConfirmJobOrder::make()->action($jobOrder);

    $user = $this->guest->getUser();
    foreach ($firstItem->tasks()->orderBy('position')->get() as $step) {
        CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $step), ['quantity_made' => 4]);
    }
    $session = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $otherItem->tasks()->first()), ['quantity_made' => 6]);
    $session->update(['started_at' => $session->ended_at->copy()->subHours(2), 'break_minutes' => 30]);

    $props = get(route('grp.org.productions.show.artisans.index', [
        $this->organisation->slug,
        $this->production->slug,
        'from' => now()->toDateString(),
        'to'   => now()->toDateString(),
    ]))->viewData('page')['props'];

    $jobs      = collect(collect($props['artisans'])->firstWhere('user_id', $user->id)['jobs']);
    $firstJob  = $jobs->firstWhere('job_order_item_id', $firstItem->id);
    $otherJob  = $jobs->firstWhere('job_order_item_id', $otherItem->id);

    expect($firstJob['artefact_code'])->toBe($this->artefact->code)
        ->and(collect($firstJob['steps'])->pluck('manufacture_task_id')->sort()->values()->all())->toBe(collect([$this->manufactureTask->id, $sameNamedTask->id])->sort()->values()->all())
        ->and(collect($firstJob['steps'])->pluck('quantity_made')->all())->toEqual([4, 4])
        ->and($otherJob['artefact_code'])->toBe($otherArtefact->code)
        ->and($otherJob['job_order_reference'])->toBe($jobOrder->reference)
        ->and($otherJob['steps'][0]['quantity_made'])->toEqual(6)
        ->and($otherJob['steps'][0]['hours'])->toEqual(1.5)
        ->and($otherJob['hours'])->toEqual(1.5);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

describe('production reward pay bands', function () {
    beforeEach(function () {
        $this->artefact->manufactureTasks()->sync([
            $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        ]);

        $jobOrder     = StoreJobOrder::make()->action($this->production, []);
        $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, [
            'artefact_id' => $this->artefact->id,
            'quantity'    => 1000,
        ]);
        ConfirmJobOrder::make()->action($jobOrder);
        $this->payBandJobOrderItemTask = $jobOrderItem->tasks()->first();

        foreach ([
            ['code' => '0', 'name' => 'Band 0', 'hourly_rate' => 12.71, 'target_multiplier' => null],
            ['code' => '1', 'name' => 'Band 1', 'hourly_rate' => 13.00, 'target_multiplier' => 1.0228],
            ['code' => '2', 'name' => 'Band 2', 'hourly_rate' => 14.00, 'target_multiplier' => 1.1015],
            ['code' => '3', 'name' => 'Band 3', 'hourly_rate' => 15.00, 'target_multiplier' => 1.1802],
            ['code' => 'D', 'name' => 'Development', 'hourly_rate' => 13.30, 'target_multiplier' => null],
            ['code' => 'DG', 'name' => 'Development Group', 'hourly_rate' => 15.00, 'target_multiplier' => null],
        ] as $bandData) {
            \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(
                [
                    'production_id' => $this->production->id,
                    'code'          => $bandData['code'],
                ],
                array_merge($bandData, [
                    'group_id'        => $this->production->group_id,
                    'organisation_id' => $this->production->organisation_id,
                    'production_id'   => $this->production->id,
                    'effective_from'  => now()->subYear(),
                ])
            );
        }
    });

    function makePayBandSession(
        \App\Models\Production\JobOrderItemTask $jobOrderItemTask,
        float $quantityMade,
        float $hours,
        int $breakMinutes = 0,
        string $activityType = \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION->value
    ): \App\Models\Production\ManufactureTaskSession {
        $startedAt = now();
        $endedAt   = $startedAt->clone()->addSeconds((int) round(($hours + $breakMinutes / 60) * 3600));

        return \App\Models\Production\ManufactureTaskSession::create([
            'group_id'               => $jobOrderItemTask->group_id,
            'organisation_id'        => $jobOrderItemTask->organisation_id,
            'production_id'          => $jobOrderItemTask->production_id,
            'job_order_item_task_id' => $jobOrderItemTask->id,
            'manufacture_task_id'    => $jobOrderItemTask->manufacture_task_id,
            'user_id'                => auth()->user()->id,
            'state'                  => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::CLOSED,
            'started_at'             => $startedAt,
            'ended_at'               => $endedAt,
            'quantity_made'          => $quantityMade,
            'break_minutes'          => $breakMinutes,
            'activity_type'          => $activityType,
        ]);
    }

    test('worked example lands in band 3 with the expected pay and bonus', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152]);
        $session = makePayBandSession($this->payBandJobOrderItemTask, 900, 4.9333);

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        expect($session->band_code)->toBe('3')
            ->and((float) $session->pay)->toBe(74.00)
            ->and((float) $session->bonus)->toBe(11.30)
            ->and((float) $session->units_per_hour)->toBe(182.0);
    });

    test('artisans page lists the target of every band so the band reached can be compared', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152]);
        $session = makePayBandSession($this->payBandJobOrderItemTask, 900, 4.9333);
        $session->update(['standard_rate' => 152]);
        \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        $response = get(route('grp.org.productions.show.artisans.index', [
            $this->organisation->slug,
            $this->production->slug,
            'from' => now()->toDateString(),
            'to'   => now()->addDay()->toDateString(),
        ]))->assertOk();

        $serialized = collect(collect($response->viewData('page')['props']['artisans'])->pluck('jobs')->flatten(1)->pluck('steps')->flatten(1)->pluck('sessions')->flatten(1))
            ->firstWhere('id', $session->id);

        expect($serialized['band_code'])->toBe('3')
            ->and($serialized['paid_units_per_hour'])->toBe(182)
            ->and(collect($serialized['band_targets'])->pluck('units_per_hour', 'band')->all())->toBe(['0' => 152, '1' => 156, '2' => 168, '3' => 180]);
    });

    test('a production without pay bands measures output against the target but pays nothing and has no payroll', function () {
        $production = Production::where('code', 'NOBANDS')->first()
            ?? StoreProduction::make()->action($this->organisation, ['code' => 'NOBANDS', 'name' => 'No bands']);

        $task = ManufactureTask::where('production_id', $production->id)->where('code', 'NBPROD')->first()
            ?? \App\Actions\Production\ManufactureTask\StoreManufactureTask::make()->action($production, [
                'code'                            => 'NBPROD',
                'name'                            => 'Production',
                'task_materials_cost'             => 0,
                'task_energy_cost'                => 0,
                'task_other_cost'                 => 0,
                'task_work_cost'                  => 0,
                'task_lower_target'               => 1,
                'task_upper_target'               => 1,
                'operative_reward_terms'          => ManufactureTaskOperativeRewardTermsEnum::NEVER,
                'operative_reward_allowance_type' => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY,
                'operative_reward_amount'         => 0,
            ]);

        $artefact = Artefact::where('production_id', $production->id)->where('code', 'NBART')->first()
            ?? StoreArtefact::make()->action($production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'NBART', 'name' => 'No bands artefact']);
        $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 100]]);

        $jobOrder     = StoreJobOrder::make()->action($production, []);
        $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 500]);
        ConfirmJobOrder::make()->action($jobOrder);

        $session = makePayBandSession($jobOrderItem->tasks()->first(), 250, 2);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session)->refresh();

        expect($production->paysBySpeed())->toBeFalse()
            ->and((float) $session->hours)->toBe(2.0)
            ->and((float) $session->units_per_hour)->toBe(125.0)
            ->and($session->pay)->toBeNull()
            ->and($session->band_code)->toBeNull()
            ->and(\App\Actions\Production\Production\UI\ShowArtisansDashboard::canSeeArtisanEarnings($this->guest->getUser(), $production))->toBeFalse()
            ->and(\App\Actions\Production\Production\UI\ShowArtisansDashboard::canSeeArtisanEarnings($this->guest->getUser(), $this->production))->toBeTrue();

        actingAs($this->guest->getUser());
        get(route('grp.org.productions.show.artisans.payroll', [$production->organisation->slug, $production->slug]))->assertForbidden();
    });

    test('a closed session with band pay appears in the payroll export with the correct figures', function () {
        $exportTask = ManufactureTask::where('production_id', $this->production->id)->where('code', 'EXPRT1')->first();

        if (!$exportTask) {
            $exportTask = \App\Actions\Production\ManufactureTask\StoreManufactureTask::make()->action(
                $this->production,
                [
                    'code'                             => 'EXPRT1',
                    'name'                             => 'Export task',
                    'task_materials_cost'               => 1,
                    'task_energy_cost'                  => 1,
                    'task_other_cost'                   => 1,
                    'task_work_cost'                    => 1,
                    'task_lower_target'                 => 1,
                    'task_upper_target'                 => 1,
                    'operative_reward_terms'            => ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT,
                    'operative_reward_allowance_type'   => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY,
                    'operative_reward_amount'           => 1,
                ]
            );
        }
        $exportTask->update(['standard_rate' => 152]);

        $exportArtefact = Artefact::where('production_id', $this->production->id)->where('code', 'EXPRTA1')->first();

        if (!$exportArtefact) {
            $exportArtefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'EXPRTA1', 'name' => 'Export artefact']);
        }
        $exportArtefact->manufactureTasks()->sync([
            $exportTask->id => ['position' => 1, 'units_per_artefact' => 1],
        ]);
        $exportJobOrder     = StoreJobOrder::make()->action($this->production, []);
        $exportJobOrderItem = StoreJobOrderItem::make()->action($exportJobOrder, [
            'artefact_id' => $exportArtefact->id,
            'quantity'    => 1000,
        ]);
        ConfirmJobOrder::make()->action($exportJobOrder);
        $exportJobOrderItemTask = $exportJobOrderItem->tasks()->first();

        $session = makePayBandSession($exportJobOrderItemTask, 900, 4.9333);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        $export = new \App\Exports\Production\ManufacturePayrollExport(
            $this->production,
            $session->ended_at->clone()->subDay(),
            $session->ended_at->clone()->addDay()
        );

        $rows = collect($export->array());
        $row  = $rows->first(fn ($row) => $row[1] === 'EXPRT1');

        expect($row)->not->toBeNull()
            ->and($row[11])->toBe('production')
            ->and((float) $row[16])->toBe((float) $session->hourly_rate)
            ->and((float) $row[17])->toBe((float) $session->pay)
            ->and((float) $row[18])->toBe((float) $session->bonus);
    });

    test('below every target lands in band 0', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 216]);
        $session = makePayBandSession($this->payBandJobOrderItemTask, 380, 2);

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        expect($session->band_code)->toBe('0')
            ->and((float) $session->pay)->toBe(25.42)
            ->and((float) $session->bonus)->toBe(0.0);
    });

    test('units per hour exactly on a band target lands on that band', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 10000]);

        $sessionAtBand1 = makePayBandSession($this->payBandJobOrderItemTask, 10228, 1);
        $sessionAtBand1 = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($sessionAtBand1);
        expect($sessionAtBand1->band_code)->toBe('1');

        $sessionAtBand3 = makePayBandSession($this->payBandJobOrderItemTask, 11802, 1);
        $sessionAtBand3 = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($sessionAtBand3);
        expect($sessionAtBand3->band_code)->toBe('3');
    });

    test('performance shows the band each session was paid at and the hours per band', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 10000]);
        $atBand1 = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run(makePayBandSession($this->payBandJobOrderItemTask, 15342, 1.5));
        $atBand3 = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run(makePayBandSession($this->payBandJobOrderItemTask, 23604, 2));

        $artisans = collect(get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->toDateString(), 'to' => now()->addDay()->toDateString()]))
            ->assertOk()->viewData('page')['props']['artisans']);
        $step = $artisans->pluck('jobs')->flatten(1)->pluck('steps')->flatten(1)
            ->first(fn (array $step) => collect($step['sessions'])->pluck('id')->contains($atBand1->id));
        $sessions = collect($step['sessions'])->keyBy('id');

        expect($sessions[$atBand1->id]['band_code'])->toBe('1')
            ->and($sessions[$atBand3->id]['band_code'])->toBe('3')
            ->and($step['bands'])->toBe([
                ['band' => '1', 'hours' => 1.5, 'earned' => (float) $atBand1->pay],
                ['band' => '3', 'hours' => 2.0, 'earned' => (float) $atBand3->pay],
            ])
            ->and(collect($artisans->firstWhere('user_id', auth()->id())['bands'])->pluck('band'))->toContain('1', '3');
    });

    test('a non production activity always pays band 0 with no units per hour', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152]);
        $session = makePayBandSession(
            $this->payBandJobOrderItemTask,
            900,
            4.9333,
            0,
            \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::CLEANING->value
        );

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        expect($session->band_code)->toBe('0')
            ->and($session->units_per_hour)->toBeNull();
    });

    test('maintenance pays band 2 even for an hourly artisan and stays out of targets', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152]);
        $session = makePayBandSession(
            $this->payBandJobOrderItemTask,
            0,
            2,
            0,
            \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::MAINTENANCE->value
        );
        $session->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        expect($session->band_code)->toBe('2')
            ->and((float) $session->hours)->toBe(2.0)
            ->and((float) $session->hourly_rate)->toBe(14.0)
            ->and((float) $session->pay)->toBe(28.0)
            ->and((float) $session->bonus)->toBe(2.58)
            ->and($session->units_per_hour)->toBeNull();
    });

    test('manufacture floor shows live band feedback when the task has a standard rate', function () {
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152]);
        $this->production->update(['settings' => \Illuminate\Support\Arr::except($this->production->settings ?? [], 'show_pay_bands_to_artisans')]);

        \App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession::make()->action(
            auth()->user(),
            $this->payBandJobOrderItemTask
        );

        get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('open_session.band_feedback', null));

        $payroll = route('grp.org.productions.show.artisans.payroll', [$this->organisation->slug, $this->production->slug]);
        get($payroll)->assertInertia(fn (AssertableInertia $page) => $page->where('show_pay_bands_to_artisans', false));
        post(route('grp.org.productions.show.artisans.payroll.pay_bands_visible', [$this->organisation->slug, $this->production->slug]), ['show_pay_bands_to_artisans' => true])
            ->assertRedirect();
        get($payroll)->assertInertia(fn (AssertableInertia $page) => $page->where('show_pay_bands_to_artisans', true));

        $response = get(route('grp.org.productions.show.floor', [
            $this->organisation->slug,
            $this->production->slug,
        ]));

        $response->assertInertia(function (AssertableInertia $page) {
            $page->component('Org/Production/ManufactureFloor')
                ->has('open_session.band_feedback.bands', 3)
                ->where('open_session.band_feedback.band0_hourly_rate', 12.71)
                ->where('open_session.band_feedback.bands.0.target_units_per_hour', round(152 * 1.0228, 1))
                ->where('open_session.band_feedback.bands.1.target_units_per_hour', round(152 * 1.1015, 1))
                ->where('open_session.band_feedback.bands.2.target_units_per_hour', round(152 * 1.1802, 1));
        });

        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => null]);
        \App\Models\Production\ManufactureTaskSession::where('user_id', auth()->user()->id)
            ->where('state', \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN)
            ->update(['job_order_item_task_id' => $this->payBandJobOrderItemTask->id]);

        $response = get(route('grp.org.productions.show.floor', [
            $this->organisation->slug,
            $this->production->slug,
        ]));

        $response->assertInertia(function (AssertableInertia $page) {
            $page->component('Org/Production/ManufactureFloor')
                ->where('open_session.band_feedback', null);
        });

        \App\Models\Production\ManufactureTaskSession::where('user_id', auth()->user()->id)
            ->where('state', \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN)
            ->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::CLOSED]);
    });

    test('development activity pays the development band', function () {
        $session = makePayBandSession(
            $this->payBandJobOrderItemTask,
            0,
            2,
            0,
            \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT->value
        );

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        expect($session->band_code)->toBe('D')
            ->and((float) $session->hourly_rate)->toBe(13.30);
    });

    test('a production without any configured bands keeps the pay fields empty', function () {
        $unbandedProduction = \App\Actions\Production\Production\StoreProduction::make()->action(
            $this->organisation,
            ['code' => 'NOBAND1', 'name' => 'No band production']
        );
        $unbandedTask = \App\Actions\Production\ManufactureTask\StoreManufactureTask::make()->action(
            $unbandedProduction,
            [
                'code'                             => 'NBT1',
                'name'                             => 'No band task',
                'task_materials_cost'               => 1,
                'task_energy_cost'                  => 1,
                'task_other_cost'                   => 1,
                'task_work_cost'                    => 1,
                'task_lower_target'                 => 1,
                'task_upper_target'                 => 1,
                'operative_reward_terms'            => ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT,
                'operative_reward_allowance_type'   => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY,
                'operative_reward_amount'           => 1,
            ]
        );
        $unbandedTask->update(['standard_rate' => 152]);
        $unbandedArtefact = StoreArtefact::make()->action($unbandedProduction, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'NBA1', 'name' => 'No band artefact']);
        $unbandedArtefact->manufactureTasks()->sync([
            $unbandedTask->id => ['position' => 1, 'units_per_artefact' => 1],
        ]);
        $jobOrder     = StoreJobOrder::make()->action($unbandedProduction, []);
        $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, [
            'artefact_id' => $unbandedArtefact->id,
            'quantity'    => 1000,
        ]);
        ConfirmJobOrder::make()->action($jobOrder);
        $jobOrderItemTask = $jobOrderItem->tasks()->first();

        $session = makePayBandSession($jobOrderItemTask, 900, 4.9333);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);

        expect($session->band_code)->toBeNull()
            ->and($session->pay)->toBeNull()
            ->and($session->bonus)->toBeNull();
    });

    test('closing a non production session without a reason is rejected', function () {
        $session = makePayBandSession($this->payBandJobOrderItemTask, 0, 2);
        $session->update([
            'state'         => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN,
            'activity_type' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
            'started_at'    => now()->subHours(2),
        ]);

        expect(
            fn () => \App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession::make()->action($session, [
                'quantity_made' => 0,
                'activity_type' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::MACHINE_DOWN->value,
            ])
        )->toThrow(\Illuminate\Validation\ValidationException::class);

        $closed = \App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession::make()->action($session, [
            'quantity_made'         => 0,
            'activity_type'         => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::MACHINE_DOWN->value,
            'non_productive_reason' => 'End of shift line clean',
        ]);

        expect($closed->band_code)->toBe('0')
            ->and((float) $closed->hourly_rate)->toBe(12.71);
    });

    test('band rates stay cost neutral against the standard rate within two percent', function () {
        $bands = \App\Models\Production\ManufacturePayBand::where('production_id', $this->production->id)
            ->whereIn('code', ['1', '2', '3'])
            ->get();

        $standardRate = 152;
        $ratios       = $bands->map(fn ($band) => (float) $band->hourly_rate / ($standardRate * (float) $band->target_multiplier));

        $reference = $ratios->first();
        foreach ($ratios as $ratio) {
            expect(abs($ratio - $reference) / $reference)->toBeLessThan(0.02);
        }
    });

    test('a recipe step target overrides the task target, sets the pay band and is snapshotted when the session closes', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $this->manufactureTask->update(['standard_rate' => 10000]);

        SetArtefactsRecipe::make()->action($this->production, [
            'artefacts' => [$this->artefact->id],
            'steps'     => [[
                'manufacture_task_id' => $this->manufactureTask->id,
                'position'            => 1,
                'units_per_artefact'  => 1,
                'standard_rate'       => 152,
            ]],
        ]);

        $session = makePayBandSession($this->payBandJobOrderItemTask, 900, 4.9333);
        expect($session->recipeStandardRate())->toBe(152.0);

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);
        expect($session->band_code)->toBe('3');

        $openSession = makePayBandSession($this->payBandJobOrderItemTask, 0, 1);
        $openSession->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN, 'started_at' => now()->subHour(), 'ended_at' => null]);

        $closed = CloseManufactureTaskSession::make()->action($openSession, ['quantity_made' => 200])->refresh();

        expect((float) $closed->standard_rate)->toBe(152.0)
            ->and($closed->is_under_target)->toBeFalse();
    });

    test('a step given its first target repays this week\'s sessions made without one and leaves earlier weeks alone', function () {
        $this->manufactureTask->update(['standard_rate' => null]);
        \App\Models\Production\ArtefactStepTarget::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->delete();
        \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->update(['standard_rate' => null]);
        $lastWeekStart = now(\App\Actions\Production\Artefact\SetArtefactStepTarget::timezone($this->artefact))->startOfWeek(Carbon::MONDAY)->subDays(3)->utc();
        $recipe = fn (?float $standardRate) => SetArtefactsRecipe::make()->action($this->production, [
            'artefacts' => [$this->artefact->id],
            'steps'     => [[
                'manufacture_task_id' => $this->manufactureTask->id,
                'position'            => 1,
                'units_per_artefact'  => 1,
                'standard_rate'       => $standardRate,
            ]],
        ]);
        $recipe(null);

        $thisWeek = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run(makePayBandSession($this->payBandJobOrderItemTask, 900, 4.9333));
        $lastWeek = makePayBandSession($this->payBandJobOrderItemTask, 900, 4.9333);
        $lastWeek->update(['started_at' => $lastWeekStart, 'ended_at' => $lastWeekStart->copy()->addSeconds(17760)]);
        $lastWeek = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($lastWeek);

        expect($thisWeek->band_code)->toBe('0')
            ->and($lastWeek->band_code)->toBe('0');

        $recipe(152);

        $thisWeek->refresh();
        $lastWeek->refresh();

        expect((float) $thisWeek->standard_rate)->toBe(152.0)
            ->and($thisWeek->band_code)->toBe('3')
            ->and((float) $thisWeek->pay)->toBe(74.0)
            ->and((float) $thisWeek->bonus)->toBe(11.3)
            ->and($thisWeek->is_under_target)->toBeFalse()
            ->and($lastWeek->standard_rate)->toBeNull()
            ->and($lastWeek->band_code)->toBe('0')
            ->and((float) $lastWeek->bonus)->toBe(0.0);
    });

    test('a target dated back into the open pay week repays its sessions after a confirmation, is kept in the history and never reaches a locked week', function () {
        $timezone  = \App\Actions\Production\Artefact\SetArtefactStepTarget::timezone($this->artefact);
        $monday    = now($timezone)->startOfWeek(Carbon::MONDAY);
        $this->travelTo($monday->copy()->addDays(2)->setTime(12, 0));
        $wednesday = now($timezone)->toDateString();

        $this->manufactureTask->update(['standard_rate' => null]);
        \App\Models\Production\ArtefactStepTarget::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->delete();
        $this->artefact->manufactureTasks()->updateExistingPivot($this->manufactureTask->id, ['standard_rate' => null]);

        $workedOn = function (Carbon $startedAt) {
            $session = makePayBandSession($this->payBandJobOrderItemTask, 900, 4.9333);
            $session->update(['started_at' => $startedAt, 'ended_at' => $startedAt->copy()->addSeconds(17760)]);

            return \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);
        };
        $locked = $workedOn($monday->copy()->subDays(3)->setTime(10, 0));
        $open   = $workedOn($monday->copy()->setTime(10, 0));
        \App\Actions\Production\Artefact\SetArtefactStepTarget::run($this->artefact, $this->manufactureTask->id, 300, $wednesday);

        $attach = fn (string $from, array $extra = []) => $this->post(route('grp.models.artefact.manufacture-task.attach', ['artefact' => $this->artefact->id]), [
            'manufacture_task_id' => $this->manufactureTask->id,
            'position'            => 1,
            'units_per_artefact'  => 1,
            'standard_rate'       => 152,
            'effective_from'      => $from,
        ] + $extra);

        expect((float) $open->refresh()->pay)->toBe(62.70)
            ->and($open->band_code)->toBe('0')
            ->and(\App\Actions\Production\Artefact\SetArtefactStepTarget::firstOpenDay($this->artefact))->toBe($monday->toDateString());

        $attach($monday->copy()->subDays(3)->toDateString(), ['confirm_recalculation' => true, 'confirm_open_jobs' => true])->assertSessionHasErrors('effective_from');
        expect(session('errors')->first('effective_from'))->toContain('closed');

        $attach($monday->toDateString())->assertSessionHasErrors('confirm_recalculation');
        expect($open->refresh()->band_code)->toBe('0');

        $attach($monday->toDateString(), ['confirm_recalculation' => true, 'confirm_open_jobs' => true])->assertSessionHasNoErrors();

        $open->refresh();
        $locked->refresh();
        $target = \App\Models\Production\ArtefactStepTarget::where('artefact_id', $this->artefact->id)->latest('id')->first();
        expect((float) $open->standard_rate)->toBe(152.0)
            ->and($open->band_code)->toBe('3')
            ->and((float) $open->pay)->toBe(74.0)
            ->and((float) $open->bonus)->toBe(11.3)
            ->and($locked->standard_rate)->toBeNull()
            ->and($locked->band_code)->toBe('0')
            ->and((float) $locked->pay)->toBe(62.70)
            ->and((float) $target->standard_rate)->toBe(152.0)
            ->and($target->effective_from->equalTo($monday))->toBeTrue()
            ->and($target->user_id)->toBe(auth()->id())
            ->and($target->data['sessions'])->toBeGreaterThanOrEqual(1)
            ->and((float) $this->artefact->manufactureTasks()->find($this->manufactureTask->id)->pivot->standard_rate)->toBe(152.0);

        AttachManufactureTaskToArtefact::make()->action($this->artefact, ['manufacture_task_id' => $this->manufactureTask->id, 'position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 1000]);
        expect((float) $open->refresh()->pay)->toBe(74.0)
            ->and(collect(GetArtefactManufactureTasks::run($this->artefact->refresh())['recipe'])->firstWhere('id', $this->manufactureTask->id)['target_history'][0]['standard_rate'])->toBe(1000.0);

        \App\Actions\Production\Artefact\DetachManufactureTaskFromArtefact::make()->action($this->artefact, $this->manufactureTask);
        AttachManufactureTaskToArtefact::make()->action($this->artefact->refresh(), ['manufacture_task_id' => $this->manufactureTask->id, 'position' => 1, 'units_per_artefact' => 1]);
        expect(\App\Models\Production\ArtefactStepTarget::rateAt($this->artefact->id, $this->manufactureTask->id, now()))->toBe(['found' => true, 'standard_rate' => null])
            ->and($open->refresh()->recipeStandardRate())->toBe(152.0);

        \App\Models\Production\ArtefactStepTarget::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->delete();
        $this->artefact->manufactureTasks()->updateExistingPivot($this->manufactureTask->id, ['standard_rate' => 152]);
        \App\Actions\Production\Artefact\SetArtefactStepTarget::run($this->artefact, $this->manufactureTask->id, 200, $wednesday);
        expect($open->refresh()->recipeStandardRate())->toBe(152.0);

        \App\Models\Production\ArtefactStepTarget::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->delete();
        $this->artefact->manufactureTasks()->updateExistingPivot($this->manufactureTask->id, ['standard_rate' => null]);
        $this->travelBack();
    });

    test('a short session well above a low step target is not flagged', function () {
        AttachManufactureTaskToArtefact::make()->action($this->artefact, [
            'manufacture_task_id' => $this->manufactureTask->id,
            'position'            => 1,
            'units_per_artefact'  => 1,
            'standard_rate'       => 20,
        ]);

        $openSession = makePayBandSession($this->payBandJobOrderItemTask, 0, 1);
        $openSession->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN, 'started_at' => now()->subMinute(), 'ended_at' => null, 'break_minutes' => 0]);

        $closed = CloseManufactureTaskSession::make()->action($openSession, ['quantity_made' => 1])->refresh();

        expect((float) $closed->standard_rate)->toBe(20.0)
            ->and($closed->paidHours())->toBeLessThan(0.1)
            ->and($closed->is_under_target)->toBeFalse();
    });

    test('a session closed below its step target is flagged and a manager logs the reason', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        AttachManufactureTaskToArtefact::make()->action($this->artefact, [
            'manufacture_task_id' => $this->manufactureTask->id,
            'position'            => 1,
            'units_per_artefact'  => 1,
            'standard_rate'       => 152,
        ]);

        $openSession = makePayBandSession($this->payBandJobOrderItemTask, 0, 1);
        $openSession->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN, 'started_at' => now()->subHour(), 'ended_at' => null]);

        $closed = CloseManufactureTaskSession::make()->action($openSession, ['quantity_made' => 40])->refresh();

        expect($closed->is_under_target)->toBeTrue()
            ->and($closed->band_code)->toBe('0');

        $reviewed = \App\Actions\Production\ManufactureTaskSession\ReviewUnderTargetManufactureTaskSession::make()->action($closed, auth()->user(), [
            'under_target_reason' => 'machine_breakdown',
            'under_target_note'   => 'Shrink tunnel down 30 minutes',
        ]);

        expect($reviewed->under_target_reason)->toBe(\App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionUnderTargetReasonEnum::MACHINE_BREAKDOWN)
            ->and($reviewed->under_target_note)->toBe('Shrink tunnel down 30 minutes')
            ->and($reviewed->under_target_reviewed_by)->toBe(auth()->user()->id)
            ->and($reviewed->under_target_reviewed_at)->not->toBeNull();

        $onTarget = makePayBandSession($this->payBandJobOrderItemTask, 200, 1);

        expect(fn () => \App\Actions\Production\ManufactureTaskSession\ReviewUnderTargetManufactureTaskSession::make()->action($onTarget, auth()->user(), [
            'under_target_reason' => 'other',
        ]))->toThrow(\Illuminate\Validation\ValidationException::class);
    });

    test('an hourly artisan gets no tier, bonus or under-target flag, and their sessions this week follow the pay type', function () {
        \App\Models\HumanResources\Employee::enableAuditing();
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        AttachManufactureTaskToArtefact::make()->action($this->artefact, [
            'manufacture_task_id' => $this->manufactureTask->id,
            'position'            => 1,
            'units_per_artefact'  => 1,
            'standard_rate'       => 152,
        ]);
        $this->manufactureTask->update(['operative_reward_terms' => 'above_lower_limit']);

        $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
        $artisan                      = StoreEmployee::make()->action($this->organisation, $modelData);

        $closeOpen = function (float $quantityMade) use ($artisan) {
            $session = makePayBandSession($this->payBandJobOrderItemTask, 0, 1);
            $session->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN, 'employee_id' => $artisan->id, 'started_at' => now()->subHour(), 'ended_at' => null]);

            return CloseManufactureTaskSession::make()->action($session, ['quantity_made' => $quantityMade])->refresh();
        };

        $pieceRate = $closeOpen(40);
        expect($artisan->artisan_pay_type)->toBe(\App\Enums\Production\Artisan\ArtisanPayTypeEnum::PIECE_RATE)
            ->and($pieceRate->is_under_target)->toBeTrue()
            ->and($pieceRate->operative_reward_terms)->toBe('above_lower_limit');

        \App\Actions\Production\Artisan\SetArtisanPayType::make()->action($this->production, $artisan, ['artisan_pay_type' => 'hourly']);

        $pieceRate->refresh();
        expect($artisan->refresh()->artisan_pay_type)->toBe(\App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY)
            ->and($pieceRate->artisan_pay_type)->toBe(\App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY)
            ->and($pieceRate->is_under_target)->toBeFalse()
            ->and($pieceRate->operative_reward_terms)->toBe('never')
            ->and((float) $pieceRate->task_work_cost)->toBe(0.0);

        $fast = $closeOpen(900);
        expect($fast->artisan_pay_type)->toBe(\App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY)
            ->and($fast->band_code)->toBe('0')
            ->and((float) $fast->bonus)->toBe(0.0)
            ->and($fast->is_under_target)->toBeFalse()
            ->and((float) $fast->standard_rate)->toBe(152.0)
            ->and((float) $fast->units_per_hour)->toBeGreaterThan(152.0)
            ->and($fast->operative_reward_terms)->toBe('never');

        $development = makePayBandSession($this->payBandJobOrderItemTask, 0, 2, 0, \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT->value);
        $development->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
        $development = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($development);
        expect($development->band_code)->toBe('D')
            ->and((float) $development->hourly_rate)->toBe(13.30);

        $artisans = collect(get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'artisan_pay_type' => 'hourly']))
            ->viewData('page')['props']['artisans']);
        $sessions = $artisans->pluck('jobs')->flatten(1)->pluck('steps')->flatten(1)->pluck('sessions')->flatten(1);
        expect($sessions->pluck('id'))->toContain($fast->id)
            ->and($sessions->every(fn (array $session) => $session['is_hourly']))->toBeTrue();

        $labels  = \App\Enums\Production\Artisan\ArtisanPayTypeEnum::labels();
        $history = $artisans->firstWhere('pay_type_route.parameters.employee', $artisan->id)['pay_type_history'];
        expect($history)->toHaveCount(1)
            ->and($history[0]['from'])->toBe($labels['piece_rate'])
            ->and($history[0]['to'])->toBe($labels['hourly'])
            ->and($history[0]['effective_from'])->toBe(now()->startOfWeek()->toDateString());
    });

    test('a guru gets the guru rate for every paid hour while a guru, at the rate of the day, in the payroll export', function () {
        \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(
            ['production_id' => $this->production->id, 'code' => 'GURU'],
            [
                'group_id'          => $this->production->group_id,
                'organisation_id'   => $this->production->organisation_id,
                'name'              => 'Guru bonus',
                'hourly_rate'       => 1.00,
                'target_multiplier' => null,
                'effective_from'    => now()->subYear(),
            ]
        );

        $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
        $guru                         = StoreEmployee::make()->action($this->organisation, $modelData);

        $this->patch(route('grp.org.productions.show.artisans.guru.update', [$this->organisation->slug, $this->production->slug, $guru->id]), [
            'guru_since' => now()->subDay()->toDateString(),
            'guru_until' => null,
        ])->assertRedirect();
        expect($guru->refresh()->guru_since->toDateString())->toBe(now()->subDay()->toDateString())
            ->and($guru->guru_until)->toBeNull();

        $worked = makePayBandSession($this->payBandJobOrderItemTask, 0, 2.5, 30, \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT->value);
        $worked->update(['employee_id' => $guru->id]);
        $worked = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($worked);

        $leftOpen = makePayBandSession($this->payBandJobOrderItemTask, 0, 3, 0, \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT->value);
        $leftOpen->update(['employee_id' => $guru->id, 'left_open_after_shift_at' => $leftOpen->started_at->clone()->addHour()]);
        \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($leftOpen);

        $guruTotals = function () use ($worked) {
            $rows = collect((new \App\Exports\Production\ManufacturePayrollExport($this->production, $worked->ended_at->clone()->subDay(), $worked->ended_at->clone()->addDay()))->array())
                ->filter(fn ($row) => $row[1] === $this->manufactureTask->code && $row[15] === 'DG');

            expect($rows->every(fn ($row) => $row[23] === round((float) $row[17] + $row[22], 2)))->toBeTrue();

            return [round($rows->sum(fn ($row) => $row[21]), 4), round($rows->sum(fn ($row) => $row[22]), 2)];
        };

        expect((float) $worked->hours)->toBe(2.5)
            ->and($guruTotals())->toBe([2.5, 2.5]);

        $leftOpen->update(['shift_end_resolved_at' => now()]);
        expect($guruTotals())->toBe([5.5, 5.5]);

        \App\Models\Production\ManufacturePayBand::query()->create([
            'group_id'        => $this->production->group_id,
            'organisation_id' => $this->production->organisation_id,
            'production_id'   => $this->production->id,
            'code'            => 'GURU',
            'name'            => 'Guru bonus',
            'hourly_rate'     => 2.00,
            'effective_from'  => $leftOpen->ended_at->clone()->addMinute(),
        ]);
        expect($guruTotals())->toBe([5.5, 5.5]);

        $backdated = ['guru_since' => now()->subDays(10)->toDateString(), 'guru_until' => now()->subDays(2)->toDateString()];
        expect(fn () => \App\Actions\Production\Artisan\SetArtisanGuru::make()->action($this->production, $guru, $backdated))->toThrow(ValidationException::class, 'locked for payroll');
        $accountant = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $accountant->givePermissionTo(["accounting.{$this->production->organisation_id}.view", "accounting.{$this->production->organisation_id}.edit"]);
        \App\Actions\Production\Artisan\SetArtisanGuru::make()->action($this->production, $guru, $backdated + ['lock_reason' => 'Guru dates set late'], $accountant);
        expect($guruTotals())->toBe([0.0, 0.0]);
    });

    test('hours on a product in development go to the development band, guru dev for a guru, with no target check or manager pin', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $this->manufactureTask->update(['standard_rate' => null, 'is_piece_rate' => true]);
        \App\Actions\Production\Artefact\SetArtefactStepTarget::run($this->artefact, $this->manufactureTask->id, null);

        $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
        $artisan                      = StoreEmployee::make()->action($this->organisation, $modelData);
        \App\Actions\Production\Artisan\SetArtisanPayType::make()->action($this->production, $artisan->refresh(), ['artisan_pay_type' => 'hourly']);

        $closeOpen = function () use ($artisan) {
            $session = makePayBandSession($this->payBandJobOrderItemTask, 0, 1);
            $session->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN, 'employee_id' => $artisan->id, 'started_at' => now()->subHour(), 'ended_at' => null]);

            try {
                return CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 30])->refresh();
            } catch (\Illuminate\Validation\ValidationException $e) {
                $session->delete();
                throw $e;
            }
        };
        $setInDevelopment = fn (bool $isInDevelopment) => $this->patch(
            route('grp.models.production.artefacts.update', [$this->production->id, $this->artefact->id]),
            ['is_in_development' => $isInDevelopment]
        )->assertSessionHasNoErrors();

        expect($closeOpen)->toThrow(\Illuminate\Validation\ValidationException::class, 'a step with no target, by someone paid by the hour: a manager must confirm it');

        $setInDevelopment(true);
        expect($this->artefact->refresh()->is_in_development)->toBeTrue();

        $development = $closeOpen();
        expect($development->activity_type)->toBe(\App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT)
            ->and($development->band_code)->toBe('D')
            ->and((float) $development->hourly_rate)->toBe(13.30)
            ->and($development->is_under_target)->toBeFalse()
            ->and($development->artefactCode())->toBe($this->artefact->code);

        \App\Actions\Production\Artisan\SetArtisanGuru::make()->action($this->production, $artisan, ['guru_since' => now()->subDay()->toDateString(), 'guru_until' => null]);
        $guruDevelopment = $closeOpen();
        expect($guruDevelopment->band_code)->toBe('DG')
            ->and((float) $guruDevelopment->hourly_rate)->toBe(15.00);

        $setInDevelopment(false);
        expect($closeOpen)->toThrow(\Illuminate\Validation\ValidationException::class, 'a step with no target, by someone paid by the hour: a manager must confirm it');

        expect(\App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($guruDevelopment)->band_code)->toBe('DG');
    });

    test('job lines that share a step are made as one combined batch and the quantity and time are shared back to each line', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $suffix    = rand(10000, 99999);
        $artefacts = collect(['CMB-A', 'CMB-B'])->map(function (string $code) use ($suffix) {
            $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code.$suffix, 'name' => 'Combined '.$code]);
            $artefact->manufactureTasks()->sync([]);
            AttachManufactureTaskToArtefact::make()->action($artefact, [
                'manufacture_task_id' => $this->manufactureTask->id,
                'position'            => 1,
                'units_per_artefact'  => 1,
                'standard_rate'       => 21,
            ]);

            return $artefact->refresh();
        });

        $tasks = $artefacts->map(function (Artefact $artefact) {
            $jobOrder = StoreJobOrder::make()->action($this->production, []);
            $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 100]);
            ConfirmJobOrder::make()->action($jobOrder);

            return $item->tasks()->first();
        });
        [$taskA, $taskB] = $tasks->all();

        $combineUrl = route('grp.models.production.combined_task.store', ['production' => $this->production->id]);
        \Pest\Laravel\post($combineUrl, ['job_order_item_task_ids' => [$taskA->id]])->assertSessionHasErrors('job_order_item_task_ids');
        \Pest\Laravel\post($combineUrl, ['job_order_item_task_ids' => [$taskA->id, $taskB->id]])->assertSessionHasNoErrors();
        \Pest\Laravel\post($combineUrl, ['job_order_item_task_ids' => [$taskA->id, $taskB->id]])->assertSessionHasErrors('job_order_item_task_ids');

        expect($taskA->refresh()->combined_task_id)->toBe($taskA->id)
            ->and($taskB->refresh()->combined_task_id)->toBe($taskA->id);

        $floorTasks = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
            ->viewData('page')['props']['tasks'])->whereIn('id', [$taskA->id, $taskB->id]);
        expect($floorTasks)->toHaveCount(1)
            ->and($floorTasks->first()['quantity_required'])->toBe(200.0)
            ->and(collect($floorTasks->first()['combined'])->pluck('id')->all())->toBe([$taskA->id, $taskB->id])
            ->and($floorTasks->first()['separate_route'])->not->toBeNull();

        $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $taskB);
        expect($session->job_order_item_task_id)->toBe($taskA->id)
            ->and($session->is_combined)->toBeTrue()
            ->and($taskB->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS);

        expect(fn () => \App\Actions\Production\JobOrderItemTask\SeparateJobOrderItemTasks::make()->action($taskA))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        $session->update(['started_at' => now()->subHours(8)]);
        $closed = CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 200])->refresh();

        expect((float) $closed->quantity_made)->toBe(200.0)
            ->and((float) $closed->standard_rate)->toBe(21.0)
            ->and($closed->is_under_target)->toBeFalse()
            ->and($closed->band_code)->toBe('3')
            ->and((float) $closed->pay)->toBe(120.0)
            ->and($closed->shares->pluck('quantity_made', 'job_order_item_task_id')->map(fn ($quantity) => (float) $quantity)->all())->toBe([$taskA->id => 100.0, $taskB->id => 100.0])
            ->and((float) $taskA->refresh()->quantity_made)->toBe(100.0)
            ->and((float) $taskB->refresh()->quantity_made)->toBe(100.0)
            ->and($taskA->state)->toBe(JobOrderItemTaskStateEnum::DONE)
            ->and($taskB->state)->toBe(JobOrderItemTaskStateEnum::DONE);

        $item = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $taskB->jobOrder->slug]))
            ->viewData('page')['props']['items'])->first();
        expect($item['tasks'][0]['combined_with'])->toBe($artefacts[0]->code.' ('.$taskA->jobOrder->reference.')');

        \App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession::make()->action($closed);
        expect((float) $taskA->refresh()->quantity_made)->toBe(0.0)
            ->and((float) $taskB->refresh()->quantity_made)->toBe(0.0);

        $taskA->update(['quantity_required' => 7.333]);
        $taskB->update(['quantity_required' => 31.667]);
        $wholeBatch = StartManufactureTaskSession::make()->action($this->guest->getUser(), $taskA);
        $wholeBatch->update(['started_at' => now()->subHours(2)]);
        $wholeBatch = CloseManufactureTaskSession::make()->action($wholeBatch, ['quantity_made' => 39])->refresh();
        expect($wholeBatch->shares->pluck('quantity_made', 'job_order_item_task_id')->map(fn ($quantity) => (float) $quantity)->all())->toBe([$taskA->id => 7.333, $taskB->id => 31.667])
            ->and($taskA->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
            ->and($taskB->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);
        \App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession::make()->action($wholeBatch);

        $taskA->update(['quantity_required' => 0.9]);
        $taskB->update(['quantity_required' => 10.1]);
        $firstPart = StartManufactureTaskSession::make()->action($this->guest->getUser(), $taskA);
        $firstPart->update(['started_at' => now()->subHours(2)]);
        $firstPart = CloseManufactureTaskSession::make()->action($firstPart, ['quantity_made' => 10])->refresh();
        expect($firstPart->shares->pluck('quantity_made', 'job_order_item_task_id')->map(fn ($quantity) => (float) $quantity)->all())->toBe([$taskA->id => 0.9, $taskB->id => 9.1]);
        $lastPart = StartManufactureTaskSession::make()->action($this->guest->getUser(), $taskA);
        $lastPart->update(['started_at' => now()->subHour()]);
        $lastPart = CloseManufactureTaskSession::make()->action($lastPart, ['quantity_made' => 1])->refresh();
        expect($taskA->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
            ->and($taskB->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);
        \App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession::make()->action($lastPart);
        \App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession::make()->action($firstPart);

        \App\Actions\Production\JobOrderItemTask\SeparateJobOrderItemTasks::make()->action($taskA);
        expect($taskA->refresh()->combined_task_id)->toBeNull()
            ->and($taskB->refresh()->combined_task_id)->toBeNull();

        expect(CloseManufactureTaskSession::apportion(201, collect([$taskA->id => 0.5, $taskB->id => 0.5])))->toBe([$taskA->id => 101.0, $taskB->id => 100.0])
            ->and(CloseManufactureTaskSession::apportion(10.5, collect([$taskA->id => 0.5, $taskB->id => 0.5])))->toBe([$taskA->id => 5.25, $taskB->id => 5.25]);

        $packing  = StoreManufactureTask::make()->action($this->production, ['code' => 'CMBP'.$suffix, 'name' => 'Packing', 'is_piece_rate' => true]);
        $packSteps = $artefacts->map(function (Artefact $artefact) use ($packing) {
            AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $packing->id, 'position' => 2, 'units_per_artefact' => 1]);
            $jobOrder = StoreJobOrder::make()->action($this->production, []);
            $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 10]);
            ConfirmJobOrder::make()->action($jobOrder);

            return $item->tasks()->where('manufacture_task_id', $packing->id)->first();
        });
        \Pest\Laravel\post($combineUrl, ['job_order_item_task_ids' => $packSteps->pluck('id')->all()])
            ->assertSessionHasErrors(['job_order_item_task_ids' => $packSteps->first()->jobOrder->reference.' is still waiting for '.$this->manufactureTask->name.', combine it once that is done.']);
        expect($packSteps->first()->refresh()->combined_task_id)->toBeNull();
    });

    test('changing a recipe step position keeps its target', function () {
        \App\Models\Production\ArtefactStepTarget::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->delete();
        \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->update(['standard_rate' => null]);
        AttachManufactureTaskToArtefact::make()->action($this->artefact, [
            'manufacture_task_id' => $this->manufactureTask->id,
            'position'            => 1,
            'standard_rate'       => 152,
        ]);
        $step = $this->artefact->recipeSteps()->where('manufacture_task_id', $this->manufactureTask->id)->whereNull('label')->firstOrFail();
        AttachManufactureTaskToArtefact::make()->action($this->artefact, [
            'manufacture_task_id' => $this->manufactureTask->id,
            'position'            => 2,
        ]);

        expect((float) $step->refresh()->standard_rate)->toBe(152.0)
            ->and($step->position)->toBe(2);
    });

    function timeEditSession(\App\Models\Production\JobOrderItemTask $task, \App\Models\SysAdmin\User $user, \Illuminate\Support\Carbon $startedAt, \Illuminate\Support\Carbon $endedAt, float $quantityMade, array $extra = []): ManufactureTaskSession
    {
        return ManufactureTaskSession::create(array_merge([
            'group_id'               => $task->group_id,
            'organisation_id'        => $task->organisation_id,
            'production_id'          => $task->production_id,
            'job_order_item_task_id' => $task->id,
            'manufacture_task_id'    => $task->manufacture_task_id,
            'user_id'                => $user->id,
            'state'                  => ManufactureTaskSessionStateEnum::CLOSED,
            'started_at'             => $startedAt,
            'ended_at'               => $endedAt,
            'quantity_made'          => $quantityMade,
            'standard_rate'          => 152,
            'activity_type'          => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
        ], $extra));
    }

    function employeeOnDayShift(\App\Models\SysAdmin\Organisation $organisation, string $startTime = '08:00:00', string $endTime = '16:00:00'): Employee
    {
        $employee = dayPlanOperator($organisation);
        $schedule = \App\Models\HumanResources\WorkSchedule::create([
            'schedulable_type' => 'Employee',
            'schedulable_id'   => $employee->id,
            'name'             => 'Day shift',
            'type'             => 'default',
            'is_active'        => true,
        ]);
        foreach (range(1, 7) as $day) {
            $schedule->days()->create(['day_of_week' => $day, 'is_working_day' => true, 'start_time' => $startTime, 'end_time' => $endTime]);
        }

        return $employee;
    }

    test('a supervisor edits a session left open and its hours, rate and pay are worked out again', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(18, 0));
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152, 'is_piece_rate' => true]);
        $operator   = stepTestSecondOperator($this->group);
        $supervisor = stepTestSecondOperator($this->group);
        $session    = timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subHours(6), now()->subHours(6)->addSeconds((int) round(4.9333 * 3600)), 900);
        $session    = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);
        $started    = $session->started_at->copy();
        $ended      = $session->ended_at->copy();
        expect($session->band_code)->toBe('3');

        $edit = \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make();
        $session = $edit->action($session, [
            'started_at' => $started->toIso8601String(),
            'ended_at'   => $started->copy()->addHours(5)->addMinutes(30)->toIso8601String(),
            'reason'     => 'forgot_to_stop',
        ], $supervisor)->refresh();

        expect($session->band_code)->toBe('1')
            ->and((float) $session->hours)->toBe(5.5)
            ->and((float) $session->pay)->toBe(71.5)
            ->and($session->is_under_target)->toBeFalse()
            ->and($session->original_ended_at->equalTo($ended->copy()->startOfSecond()))->toBeTrue()
            ->and($session->time_edited_by)->toBe($supervisor->id)
            ->and($session->time_edit_reason->value)->toBe('forgot_to_stop');

        $session = \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($session, [
            'started_at' => $started->toIso8601String(),
            'ended_at'   => $started->copy()->addHours(10)->toIso8601String() > now()->toIso8601String() ? now()->toIso8601String() : $started->copy()->addHours(6)->toIso8601String(),
            'reason'     => 'other',
            'note'       => 'Stayed to clean the line',
        ], $supervisor)->refresh();

        expect($session->band_code)->toBe('0')
            ->and($session->is_under_target)->toBeTrue()
            ->and($session->original_ended_at->equalTo($ended->copy()->startOfSecond()))->toBeTrue()
            ->and($session->time_edit_note)->toBe('Stayed to clean the line');
    });

    test('the production manager pays a session at another band with a reason, kept through later recalculations and undone on request', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(18, 0));
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152, 'is_piece_rate' => true]);
        $organisationId = $this->production->organisation_id;
        $operator       = stepTestSecondOperator($this->group);
        $manager        = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $manager->givePermissionTo(["org-supervisor.$organisationId", "accounting.$organisationId.view", "accounting.$organisationId.edit"]);
        $floorSupervisor = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $floorSupervisor->givePermissionTo(["productions_operations.{$this->production->id}.orchestrate"]);
        $override = fn (ManufactureTaskSession $session, array $data, $editor) => \App\Actions\Production\ManufactureTaskSession\OverrideManufactureTaskSessionBand::make()->action($session->refresh(), $data, $editor)->refresh();

        $session = timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subHours(6), now()->subHours(6)->addSeconds(17760), 900);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);
        expect($session->band_code)->toBe('3')
            ->and((float) $session->pay)->toBe(74.0);

        expect(fn () => $override($session, ['band_code' => '0', 'reason' => 'artisan_error_rework'], $floorSupervisor))->toThrow(ValidationException::class, 'Only the production manager')
            ->and(fn () => $override($session, ['band_code' => '0', 'reason' => 'artisan_error_rework'], $operator))->toThrow(ValidationException::class)
            ->and(fn () => $override($session, ['band_code' => '0', 'reason' => 'other'], $manager))->toThrow(ValidationException::class)
            ->and(fn () => $override($session, ['band_code' => '9', 'reason' => 'quality_reject'], $manager))->toThrow(ValidationException::class, 'cannot be chosen')
            ->and(fn () => $override($session, ['band_code' => 'DG', 'reason' => 'quality_reject'], $manager))->toThrow(ValidationException::class, 'cannot be chosen');

        $session = $override($session, ['band_code' => '0', 'reason' => 'wrong_materials_not_reported', 'note' => 'Used the HHGR-04 packaging for HHGR-06'], $manager);
        expect($session->band_code)->toBe('0')
            ->and($session->calculated_band_code)->toBe('3')
            ->and((float) $session->pay)->toBe(62.70)
            ->and((float) $session->bonus)->toBe(0.0)
            ->and($session->band_override_reason->value)->toBe('wrong_materials_not_reported')
            ->and($session->band_overridden_by)->toBe($manager->id)
            ->and($session->band_overridden_at)->not->toBeNull();

        $props = get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->subDay()->toDateString(), 'to' => now()->toDateString(), 'band_overridden' => 1]))
            ->assertOk()->original->getData()['page']['props'];
        $shown = collect($props['artisans'])->pluck('jobs')->flatten(1)->pluck('steps')->flatten(1)->pluck('sessions')->flatten(1)->keyBy('id');
        expect($shown->keys()->all())->toBe([$session->id])
            ->and($shown[$session->id]['band_override']['calculated_band'])->toBe('3')
            ->and($shown[$session->id]['band_override']['band'])->toBe('0')
            ->and($shown[$session->id]['band_override']['reason'])->toBe('Wrong materials used, not reported')
            ->and($props['override_bands'])->toContain('0', '3');

        $session = \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($session, [
            'started_at' => $session->started_at->toIso8601String(),
            'ended_at'   => $session->started_at->copy()->addHours(5)->addMinutes(30)->toIso8601String(),
            'reason'     => 'forgot_to_stop',
        ], $manager)->refresh();
        expect($session->band_code)->toBe('0')
            ->and($session->calculated_band_code)->toBe('1');

        $session->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session)->refresh();
        expect($session->band_code)->toBe('0')
            ->and($session->band_override_code)->toBe('0');
        $session->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::PIECE_RATE, 'band_override_code' => '3']);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session)->refresh();
        expect($session->band_code)->toBe('3');
        $session->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session)->refresh();
        expect($session->band_code)->toBe('0');
        $session = $override($session, ['band_code' => null], $manager);
        expect($session->band_override_code)->toBeNull();
        $session->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::PIECE_RATE]);

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session)->refresh();
        expect($session->band_code)->toBe('1')
            ->and($session->band_override_code)->toBeNull()
            ->and((float) $session->pay)->toBe(71.5);

        $hourly = timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subHours(3), now()->subHours(2), 100, ['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
        $hourly = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($hourly);
        expect(fn () => $override($hourly, ['band_code' => '3', 'reason' => 'other', 'note' => 'x'], $manager))->toThrow(ValidationException::class, 'paid by speed');

        $lastWeek = timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subWeek()->subHours(6), now()->subWeek()->subHours(6)->addSeconds(17760), 900);
        \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($lastWeek);
        expect(fn () => $override($lastWeek, ['band_code' => '0', 'reason' => 'quality_reject'], $manager))->toThrow(ValidationException::class, 'Give the reason');
        $lastWeek = $override($lastWeek, ['band_code' => '0', 'reason' => 'quality_reject', 'lock_reason' => 'Oils to be redone'], $manager);
        $adjustment = \App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureTaskSession')->where('model_id', $lastWeek->id)->latest('id')->first();
        expect($lastWeek->band_code)->toBe('0')
            ->and($adjustment->change)->toBe('band')
            ->and($adjustment->before['band_code'])->toBe('3')
            ->and($adjustment->after['band_code'])->toBe('0');
    });

    test('the production manager pays a session as development, DG for a Guru, kept through recalculations and put back on request', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(18, 0));
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152, 'is_piece_rate' => true]);
        $organisationId = $this->production->organisation_id;
        $operator       = stepTestSecondOperator($this->group);
        $manager        = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $manager->givePermissionTo(["org-supervisor.$organisationId"]);
        $override = fn (ManufactureTaskSession $session, array $data) => \App\Actions\Production\ManufactureTaskSession\OverrideManufactureTaskSessionBand::make()->action($session->refresh(), $data, $manager)->refresh();

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run(timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subHours(6), now()->subHours(6)->addSeconds(17760), 900));
        expect($session->band_code)->toBe('3')
            ->and((float) $session->pay)->toBe(74.0);

        $session->update(['calculated_band_code' => null]);
        $session = $override($session, ['band_code' => 'D', 'reason' => 'in_development']);
        expect($session->band_code)->toBe('D')
            ->and($session->activity_type)->toBe(\App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT)
            ->and($session->standard_rate)->toBeNull()
            ->and($session->calculated_band_code)->toBe('3')
            ->and((float) $session->pay)->toBe(65.61)
            ->and((float) $session->bonus)->toBe(2.91)
            ->and($session->band_override_reason->value)->toBe('in_development');

        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session)->refresh();
        expect($session->band_code)->toBe('D')
            ->and($session->calculated_band_code)->toBe('3');

        $props = get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->subDay()->toDateString(), 'to' => now()->toDateString(), 'band_overridden' => 1]))
            ->assertOk()->original->getData()['page']['props'];
        $shown = collect($props['artisans'])->pluck('jobs')->flatten(1)->pluck('steps')->flatten(1)->pluck('sessions')->flatten(1)->keyBy('id');
        expect($props['override_bands'])->toContain('0', '3', 'D')
            ->and($shown[$session->id]['band_override']['band'])->toBe('D')
            ->and($shown[$session->id]['band_route'])->not->toBeNull();

        $session = $override($session, ['band_code' => '0', 'reason' => 'quality_reject']);
        expect($session->band_code)->toBe('0')
            ->and($session->activity_type)->toBe(\App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION)
            ->and((float) $session->standard_rate)->toBe(152.0);

        $session = $override($override($session, ['band_code' => 'D', 'reason' => 'in_development']), ['band_code' => null]);
        expect($session->band_code)->toBe('3')
            ->and($session->band_override_code)->toBeNull()
            ->and($session->activity_type)->toBe(\App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION)
            ->and((float) $session->pay)->toBe(74.0);

        $guru = dayPlanOperator($this->organisation);
        $guru->update(['guru_since' => now()->subDay()->toDateString()]);
        $guruSession = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run(timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subHours(12), now()->subHours(12)->addSeconds(17760), 900, ['employee_id' => $guru->id]));
        $guruSession = $override($guruSession, ['band_code' => 'D', 'reason' => 'in_development']);
        expect($guruSession->band_code)->toBe('DG')
            ->and((float) $guruSession->pay)->toBe(74.0);
    });

    test('a product switched to development after it was worked offers its open-week sessions to be paid as development', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(18, 0));
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152, 'is_piece_rate' => true]);
        $organisationId = $this->production->organisation_id;
        $operator       = stepTestSecondOperator($this->group);
        $manager        = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $manager->givePermissionTo(["org-supervisor.$organisationId"]);
        $pay = fn (\Illuminate\Support\Carbon $start, $user, array $extra = []) => \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run(timeEditSession($this->payBandJobOrderItemTask, $user, $start, $start->copy()->addSeconds(17760), 900, $extra));

        $worked   = $pay(now()->subHours(6), $operator);
        $own      = $pay(now()->subHours(12), $manager);
        $lastWeek = $pay(now()->subWeeks(2), $operator);
        $changed  = $pay(now()->subHours(20), $operator, ['band_override_code' => '0', 'band_override_reason' => 'quality_reject']);
        $artefact = $this->payBandJobOrderItemTask->jobOrderItem->artefact;

        $newProduct = StoreArtefact::make()->action($this->production, ['code' => 'NEW'.rand(1000, 99999), 'name' => 'Never made', 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
        $newProduct->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
        $newJob = StoreJobOrder::make()->action($this->production, []);
        StoreJobOrderItem::make()->action($newJob, ['artefact_id' => $newProduct->id, 'quantity' => 10]);
        ConfirmJobOrder::make()->action($newJob);
        $neverMade = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $newJob->refresh()->slug]))
            ->assertOk()->original->getData()['page']['props']['items'])->firstWhere('artefact_id', $newProduct->id)['first_time_made'];
        $newTask   = $newJob->jobOrderItems()->first()->tasks()->first();
        $hasOne    = fn (int $artefactId) => (bool) \Illuminate\Support\Facades\DB::selectOne('select '.\App\Actions\Production\Artefact\GetFirstTimeRecipeSteps::artefactHasOneSql('artefacts.id').' as yes from artefacts where id = ?', [$artefactId])->yes;
        expect($neverMade['whole_product'])->toBeTrue()
            ->and($neverMade['steps'])->toBe([$this->manufactureTask->name])
            ->and($neverMade['development_route']['parameters'])->toBe([$this->production->id, $newProduct->id])
            ->and($neverMade['step_route'])->toBeNull()
            ->and(\App\Actions\Production\ManufactureDayPlan\GetDayPlanWork::run($this->production, now()->toDateString(), [$newTask->id])->first()['is_first_time'])->toBeTrue()
            ->and($hasOne($newProduct->id))->toBeTrue()
            ->and($hasOne($artefact->id))->toBeFalse();

        $newProduct->recipeSteps()->update(['standard_rate' => 100]);
        expect($hasOne($newProduct->id))->toBeFalse()
            ->and(\App\Actions\Production\Artefact\GetFirstTimeRecipeSteps::run([$newProduct->id]))->toBeEmpty();
        $newProduct->recipeSteps()->update(['standard_rate' => null]);

        timeEditSession($newTask, $operator, now()->subHours(2), now()->subHour(), 5);
        $afterFirstRun = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $newJob->slug]))
            ->assertOk()->original->getData()['page']['props']['items'])->firstWhere('artefact_id', $newProduct->id)['first_time_made'];
        expect($afterFirstRun)->toBeNull()
            ->and($hasOne($newProduct->id))->toBeFalse();

        expect(\App\Actions\Production\Artefact\RerateArtefactSessionsAsDevelopment::candidates($artefact, $manager))->toBeEmpty();
        $firstTime = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $this->payBandJobOrderItemTask->jobOrder->slug]))
            ->assertOk()->original->getData()['page']['props']['items'])->firstWhere('artefact_id', $artefact->id)['first_time_made'];
        expect($firstTime)->toBeNull();

        $artefact->update(['is_in_development' => true]);
        $offered = \App\Actions\Production\Artefact\RerateArtefactSessionsAsDevelopment::candidates($artefact->refresh(), $manager)->pluck('id');
        expect($offered)->toContain($worked->id)
            ->not->toContain($own->id, $lastWeek->id, $changed->id)
            ->and(\App\Actions\Production\Artefact\RerateArtefactSessionsAsDevelopment::make()->handle($artefact, $manager))->toBe($offered->count())
            ->and($worked->refresh()->band_code)->toBe('D')
            ->and($worked->band_override_reason->value)->toBe('in_development')
            ->and($worked->band_overridden_by)->toBe($manager->id)
            ->and($own->refresh()->band_code)->toBe('3')
            ->and($lastWeek->refresh()->band_code)->toBe('3')
            ->and($changed->refresh()->band_override_code)->toBe('0')
            ->and(\App\Actions\Production\Artefact\RerateArtefactSessionsAsDevelopment::candidates($artefact, $manager))->toBeEmpty();
        $artefact->update(['is_in_development' => false]);

        $later = $pay(now()->subHours(4), $operator);
        post(route('grp.models.production.artefacts.set_step_development', [$this->production->id]), [
            'artefacts'           => [$artefact->id],
            'manufacture_task_id' => $this->manufactureTask->id,
            'is_in_development'   => true,
            'rerate_sessions'     => true,
        ])->assertRedirect();
        expect($later->refresh()->band_code)->toBe('D')
            ->and($later->band_overridden_by)->toBe($this->guest->getUser()->id);
        \App\Actions\Production\Artefact\SetArtefactsStepDevelopment::make()->action($this->production, ['artefacts' => [$artefact->id], 'manufacture_task_id' => $this->manufactureTask->id, 'is_in_development' => false]);
    });

    test('times are refused when wrong, overlapping, own, in a closed pay week or with no note for other', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(18, 0));
        $operator   = stepTestSecondOperator($this->group);
        $supervisor = stepTestSecondOperator($this->group);
        $session    = timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subHours(8), now()->subHours(6), 100);
        timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subHours(5), now()->subHours(4), 50);
        $lastWeek   = timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subWeek()->subHours(3), now()->subWeek()->subHours(2), 50);
        $edit       = fn (ManufactureTaskSession $session, array $data, $editor = null) => \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($session, array_merge(['reason' => 'forgot_to_stop'], $data), $editor ?? $supervisor);
        $floorSupervisor = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $floorSupervisor->givePermissionTo(["productions_operations.{$this->production->id}.orchestrate"]);
        $accountant = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $accountant->givePermissionTo(["accounting.{$this->production->organisation_id}.view", "accounting.{$this->production->organisation_id}.edit"]);

        expect(fn () => $edit($session, ['started_at' => now()->subHours(6), 'ended_at' => now()->subHours(7)]))->toThrow(ValidationException::class, 'The end must be after the start')
            ->and(fn () => $edit($session, ['started_at' => now()->subHours(8), 'ended_at' => now()->subHours(4)->subMinutes(30)]))->toThrow(ValidationException::class, 'This overlaps')
            ->and(fn () => $edit($session, ['started_at' => now()->subHours(8), 'ended_at' => now()->subHours(7)], $operator))->toThrow(ValidationException::class, 'your own session')
            ->and(fn () => $edit($session, ['started_at' => now()->subHours(8), 'ended_at' => now()->subHours(7), 'reason' => 'other']))->toThrow(ValidationException::class)
            ->and(fn () => $edit($lastWeek, ['started_at' => now()->subWeek()->subHours(3), 'ended_at' => now()->subWeek()->subHours(2)->subMinutes(30)], $floorSupervisor))->toThrow(ValidationException::class, 'locked for payroll');

        $lastWeek = $edit($lastWeek, ['started_at' => now()->subWeek()->subHours(3), 'ended_at' => now()->subWeek()->subHours(2)->subMinutes(30), 'lock_reason' => 'Forgot to stop, paid next week'], $accountant);
        expect($lastWeek->refresh()->time_edited_at)->not->toBeNull();

        $tooFast = ['started_at' => now()->subHours(8), 'ended_at' => now()->subHours(8)->addMinutes(2)];
        expect(fn () => $edit($session, $tooFast))->toThrow(ValidationException::class, 'save again if these times are right');
        expect((float) $edit($session, $tooFast + ['impossible_rate_confirmed' => true])->refresh()->paidHours())->toBe(2 / 60);
    });

    test('a pay week locks at the end of the Monday after it, then only the accountant or the production manager change it with a reason, recorded and paid in the next pay run', function () {
        $lockedBefore = fn (string $localMoment) => \App\Models\Production\ManufacturePayrollAdjustment::lockedBefore($this->production, \Illuminate\Support\Carbon::parse($localMoment, \App\Models\Production\ManufacturePayrollAdjustment::timezone($this->production)));
        $timezone     = \App\Models\Production\ManufacturePayrollAdjustment::timezone($this->production);
        $local        = fn (string $moment) => \Illuminate\Support\Carbon::parse($moment, $timezone);
        $localDate    = fn (\Illuminate\Support\Carbon $moment) => $moment->copy()->utc()->format('Y-m-d H:i');

        expect($localDate($lockedBefore('2026-11-02 10:00')))->toBe('2026-10-26 00:00')
            ->and($localDate($lockedBefore('2026-11-02 23:59')))->toBe('2026-10-26 00:00')
            ->and($localDate($lockedBefore('2026-11-03 00:00')))->toBe('2026-11-02 00:00')
            ->and($localDate($lockedBefore('2026-11-01 23:00')))->toBe('2026-10-26 00:00')
            ->and($localDate($lockedBefore('2026-10-20 09:00')))->toBe('2026-10-19 00:00')
            ->and($localDate($lockedBefore('2026-10-20 00:30')))->toBe('2026-10-19 00:00');

        \Illuminate\Support\Facades\Notification::fake();
        $this->payBandJobOrderItemTask->manufactureTask->update(['standard_rate' => 152, 'is_piece_rate' => true]);
        $userWith = function (array $permissions) {
            $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
            $user->givePermissionTo($permissions);

            return $user;
        };
        $organisationId = $this->production->organisation_id;
        $supervisor     = $userWith(["productions_operations.{$this->production->id}.orchestrate"]);
        $accountant     = $userWith(["accounting.$organisationId.view", "accounting.$organisationId.edit"]);
        $viewer         = $userWith(["accounting.$organisationId.view"]);
        $manager        = $userWith(["org-supervisor.$organisationId", "accounting.$organisationId.view", "accounting.$organisationId.edit"]);
        $operator       = stepTestSecondOperator($this->group);
        $employee       = dayPlanOperator(\App\Models\SysAdmin\Organisation::find($organisationId));
        $employee->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::PIECE_RATE]);

        \App\Models\HumanResources\Timesheet::create([
            'group_id'                  => $this->production->group_id,
            'organisation_id'           => $organisationId,
            'date'                      => '2026-11-04',
            'subject_type'              => 'Employee',
            'subject_id'                => $employee->id,
            'subject_name'              => $employee->contact_name,
            'working_duration'          => 3 * 3600,
            'breaks_duration'           => 0,
            'total_duration'            => 3 * 3600,
            'number_time_trackers'      => 1,
            'number_open_time_trackers' => 0,
        ]);
        $extra   = ['employee_id' => $employee->id, 'artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::PIECE_RATE, 'break_minutes' => 0];
        $session = timeEditSession($this->payBandJobOrderItemTask, $operator, $local('2026-11-04 09:00')->utc(), $local('2026-11-04 11:00')->utc(), 400, $extra);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);
        $other   = timeEditSession($this->payBandJobOrderItemTask, $operator, $local('2026-11-05 09:00')->utc(), $local('2026-11-05 10:00')->utc(), 100, $extra);
        expect($session->band_code)->toBe('3');

        $times  = fn (string $from, string $to, array $data = []) => array_merge([
            'started_at' => $local($from)->toIso8601String(),
            'ended_at'   => $local($to)->toIso8601String(),
            'reason'     => 'forgot_to_stop',
            'outside_shift_confirmed'   => true,
            'impossible_rate_confirmed' => true,
        ], $data);
        $edit       = fn (array $data, $editor) => \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($session->refresh(), $data, $editor);
        $weekPay    = fn (string $from, string $to) => collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production, \Illuminate\Support\Carbon::parse($from), \Illuminate\Support\Carbon::parse($to), $operator->id))->first();
        $adjustment = fn () => \App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureTaskSession')->where('model_id', $session->id)->latest('id')->first();

        $this->travelTo($local('2026-11-09 10:00'));
        $edit($times('2026-11-04 09:30', '2026-11-04 11:30'), $supervisor);
        expect($session->refresh()->started_at->equalTo($local('2026-11-04 09:30')))->toBeTrue()
            ->and($adjustment())->toBeNull();

        $this->travelTo($local('2026-11-10 00:00'));
        expect(fn () => $edit($times('2026-11-04 09:00', '2026-11-04 11:00'), $supervisor))->toThrow(ValidationException::class, 'locked for payroll')
            ->and(fn () => $edit($times('2026-11-04 09:00', '2026-11-04 11:00'), $accountant))->toThrow(ValidationException::class, 'Give the reason')
            ->and(fn () => $edit($times('2026-11-04 09:00', '2026-11-04 11:00', ['lock_reason' => 'x']), $viewer))->toThrow(ValidationException::class, 'locked for payroll');
        $thisWeek = timeEditSession($this->payBandJobOrderItemTask, $operator, $local('2026-11-09 09:00')->utc(), $local('2026-11-09 10:00')->utc(), 100, $extra);
        expect(fn () => \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($thisWeek, $times('2026-11-09 09:00', '2026-11-09 10:30'), $accountant))->toThrow(ValidationException::class, 'Only a supervisor');
        $thisWeek->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);

        expect($weekPay('2026-11-02', '2026-11-08')['total'])->toBe(42.71);
        \App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession::make()->action($session->refresh(), $manager, ['lock_reason' => 'Entered twice']);

        $voided = $adjustment();
        expect($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED)
            ->and($voided->change)->toBe('void')
            ->and($voided->reason)->toBe('Entered twice')
            ->and($voided->changed_by_user_id)->toBe($manager->id)
            ->and($voided->pay_week->toDateString())->toBe('2026-11-02')
            ->and($voided->before['state'])->toBe('closed')
            ->and($voided->after['state'])->toBe('voided')
            ->and((float) $voided->amount_delta)->toBe(-4.58)
            ->and((float) $voided->hours_delta)->toBe(0.0)
            ->and($voided->needs_approval)->toBeTrue()
            ->and($weekPay('2026-11-02', '2026-11-08')['total'])->toBe(38.13)
            ->and($weekPay('2026-11-02', '2026-11-08')['unapproved_changes'])->toBe(1);
        \Illuminate\Support\Facades\Notification::assertSentTo($accountant, \App\Notifications\ManufacturePayrollChangedNotification::class);
        \Illuminate\Support\Facades\Notification::assertNotSentTo($manager, \App\Notifications\ManufacturePayrollChangedNotification::class);

        $nextRun = $weekPay('2026-11-09', '2026-11-15');
        expect($nextRun['adjustment_amount'])->toBe(-4.58)
            ->and($nextRun['total'])->toBe(-4.58)
            ->and($nextRun['working_hours'])->toBe(0.0);

        actingAs($manager);
        $this->patch(route('grp.models.manufacture-payroll-adjustment.approve', $voided->id))->assertForbidden();
        $headOfAccounts = $userWith(["org-supervisor.$organisationId", "accounting.$organisationId.view", "accounting.$organisationId.edit"]);
        expect(\App\Models\Production\ManufacturePayrollAdjustment::isAccountant($headOfAccounts, $this->production))->toBeFalse();
        $accountingManager = \App\Models\HumanResources\JobPosition::where('organisation_id', $organisationId)->where('code', 'acc-m')->firstOrFail();
        $headOfAccounts->pseudoJobPositions()->attach($accountingManager->id, ['group_id' => $this->group->id, 'organisation_id' => $organisationId, 'scopes' => []]);
        expect(\App\Models\Production\ManufacturePayrollAdjustment::isAccountant($headOfAccounts, $this->production))->toBeTrue()
            ->and(\App\Models\Production\ManufacturePayrollAdjustment::isAccountant($manager, $this->production))->toBeFalse();
        actingAs($accountant);
        $this->patch(route('grp.models.manufacture-payroll-adjustment.approve', $voided->id))->assertSessionHasNoErrors();
        expect($voided->refresh()->approved_by_user_id)->toBe($accountant->id)
            ->and($voided->approved_at)->not->toBeNull()
            ->and($weekPay('2026-11-02', '2026-11-08')['unapproved_changes'])->toBe(0);

        $performance = get(route('grp.org.productions.show.artisans.index', [$this->production->organisation->slug, $this->production->slug, 'from' => '2026-11-02', 'to' => '2026-11-08']))
            ->assertOk()->viewData('page')['props'];
        expect($performance['payroll_lock']['period_locked'])->toBeTrue()
            ->and($performance['payroll_lock']['can_change'])->toBeTrue()
            ->and(collect($performance['payroll_changes'])->firstWhere('id', $voided->id)['changed_by'])->not->toBeNull();

        \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($other, $times('2026-11-05 09:00', '2026-11-05 10:30', ['lock_reason' => 'Stayed to finish']), $accountant);
        $ownChange = \App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureTaskSession')->where('model_id', $other->id)->first();
        expect($ownChange->needs_approval)->toBeFalse()
            ->and(fn () => \App\Actions\Production\ManufacturePayrollAdjustment\ApproveManufacturePayrollAdjustment::make()->action($ownChange, $accountant))->toThrow(ValidationException::class, 'person who made it');

        $day = \App\Models\Production\ManufactureArtisanDay::where('production_id', $this->production->id)->where('employee_id', $employee->id)->whereDate('date', '2026-11-04')->first()
            ?? new \App\Models\Production\ManufactureArtisanDay(['group_id' => $this->production->group_id, 'organisation_id' => $organisationId, 'production_id' => $this->production->id, 'employee_id' => $employee->id, 'date' => '2026-11-04']);
        $day->fill(['user_id' => $operator->id, 'expected_minutes' => 480, 'recorded_minutes' => 180, 'tolerance_minutes' => 30, 'status' => \App\Enums\Production\ManufactureArtisanDay\ManufactureArtisanDayStatusEnum::UNDER, 'is_warning_open' => true])->save();
        $answer = ['resolution' => 'reason_given', 'resolution_reason' => 'sick'];
        expect(fn () => \App\Actions\Production\ManufactureArtisanDay\ResolveManufactureArtisanDay::make()->action($day, $supervisor, $answer))->toThrow(ValidationException::class, 'locked for payroll');
        \App\Actions\Production\ManufactureArtisanDay\ResolveManufactureArtisanDay::make()->action($day, $accountant, $answer + ['lock_reason' => 'Sick note came on Tuesday']);
        $dayChange = \App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureArtisanDay')->where('model_id', $day->id)->first();
        expect($day->refresh()->resolution_reason->value)->toBe('sick')
            ->and($dayChange->change)->toBe('daily_hours')
            ->and($dayChange->after['resolution_reason'])->toBe('sick')
            ->and((float) $dayChange->amount_delta)->toBe(0.0);
        \App\Actions\Production\ManufactureArtisanDay\ResolveManufactureArtisanDay::make()->action($day->refresh(), $manager, $answer + ['lock_reason' => 'Saved again']);
        $sameAnswer = \App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureArtisanDay')->where('model_id', $day->id)->latest('id')->first();
        expect($sameAnswer->reason)->toBe('Saved again')
            ->and($sameAnswer->before)->toBe([])
            ->and($sameAnswer->needs_approval)->toBeFalse();

        $hr        = $userWith(["human-resources.$organisationId.edit"]);
        $paidDay   = \App\Models\HumanResources\Timesheet::where('subject_type', 'Employee')->where('subject_id', $employee->id)->whereDate('date', '2026-11-04')->first();
        $openDay   = \App\Models\HumanResources\Timesheet::create(['group_id' => $this->production->group_id, 'organisation_id' => $organisationId, 'date' => '2026-11-10', 'subject_type' => 'Employee', 'subject_id' => $employee->id, 'subject_name' => $employee->contact_name, 'working_duration' => 0, 'breaks_duration' => 0, 'total_duration' => 0, 'number_time_trackers' => 0, 'number_open_time_trackers' => 0]);
        $clockIn   = fn (\App\Models\HumanResources\Timesheet $timesheet, string $at, $editor, array $extra = []) => \App\Actions\HumanResources\Clocking\StoreManualClocking::make()->action($timesheet, ['clocked_at' => $local($at)->toIso8601String()] + $extra, $editor);
        expect(fn () => $clockIn($paidDay, '2026-11-04 08:00', $hr, ['lock_reason' => 'Forgot to clock in']))->toThrow(ValidationException::class, 'locked for payroll');
        $clockIn($openDay, '2026-11-10 08:00', $hr);
        expect(\App\Models\Production\ManufacturePayrollAdjustment::where('change', 'clocking')->where('user_id', $operator->id)->exists())->toBeFalse();

        $paidBefore = $weekPay('2026-11-02', '2026-11-08')['total'];
        $clockIn($paidDay, '2026-11-04 08:00', $accountant, ['lock_reason' => 'Forgot to clock in']);
        $clockingChange = \App\Models\Production\ManufacturePayrollAdjustment::where('change', 'clocking')->where('user_id', $operator->id)->first();
        expect($clockingChange->reason)->toBe('Forgot to clock in')
            ->and($clockingChange->needs_approval)->toBeFalse()
            ->and($clockingChange->pay_week->toDateString())->toBe('2026-11-02')
            ->and((float) $clockingChange->amount_delta)->toBe(round($weekPay('2026-11-02', '2026-11-08')['total'] - $paidBefore, 2));

        $hrSupervisor = $userWith(["human-resources.$organisationId", "org-supervisor.$organisationId.human-resources"]);
        $storeDay     = fn (string $date, $user, array $extra = []) => $this->actingAs($user)->post(route('grp.org.hr.timesheets.store', \App\Models\SysAdmin\Organisation::find($organisationId)->slug), ['employee_id' => $employee->id, 'date' => $date, 'clock_in' => '08:00', 'clock_out' => '11:00'] + $extra);
        $storeDay('2026-11-06', $hr)->assertSessionHasErrors('payroll_lock');
        $storeDay('2026-11-06', $accountant)->assertSessionHasErrors('lock_reason');
        $storeDay('2026-11-12', $accountant)->assertSessionHasErrors('payroll_lock');
        $paidBefore = $weekPay('2026-11-02', '2026-11-08')['total'];
        $storeDay('2026-11-06', $accountant, ['lock_reason' => 'Paper timesheet found'])->assertSessionHasNoErrors();
        $dayAdded = \App\Models\Production\ManufacturePayrollAdjustment::where('change', 'clocking')->where('reason', 'Paper timesheet found')->first();
        expect((float) $dayAdded->amount_delta)->toBe(round($weekPay('2026-11-02', '2026-11-08')['total'] - $paidBefore, 2))
            ->and((float) $dayAdded->hours_delta)->toBe(3.0);
        $storeDay('2026-11-11', $hrSupervisor)->assertSessionHasNoErrors();

        $voidAudit = \App\Models\Helpers\Audit::where('auditable_type', 'ManufactureTaskSession')->where('auditable_id', $session->id)->where('event', 'updated')->get()
            ->first(fn ($audit) => ($audit->new_values['state'] ?? null) === 'voided');
        expect($voidAudit?->old_values['state'])->toBe('closed')
            ->and(fn () => $voided->update(['amount_delta' => 0]))->toThrow(\LogicException::class)
            ->and(fn () => $voided->delete())->toThrow(\LogicException::class)
            ->and((float) $voided->refresh()->amount_delta)->toBe(-4.58);

        $changesPage = route('grp.org.productions.show.artisans.changes_after_lock', [$this->production->organisation->slug, $this->production->slug]);
        actingAs($supervisor);
        get($changesPage)->assertForbidden();
        actingAs($accountant);
        $rows = collect(get($changesPage)->assertOk()->viewData('page')['props']['data']['data']);
        expect($rows->firstWhere('id', $voided->id)['amount_delta'])->toBe(-4.58)
            ->and($rows->firstWhere('id', $voided->id)['approved_by'])->not->toBeNull()
            ->and($rows->pluck('id'))->toContain($dayChange->id);

        actingAs($this->guest->getUser());
    });

    test('a night shift is still the shift of the day it started after midnight', function () {
        $employee = employeeOnDayShift($this->organisation, '22:00:00', '06:00:00');
        $timezone = $employee->getEffectiveWorkSchedule()->timezone?->name ?? $this->organisation->timezone?->name ?? config('app.timezone');
        $tuesday  = \Illuminate\Support\Carbon::parse('2026-10-20 02:00:00', $timezone);

        [$start, $end] = $employee->shiftWindowOn($tuesday);
        expect($start->format('Y-m-d H:i'))->toBe('2026-10-19 22:00')
            ->and($end->format('Y-m-d H:i'))->toBe('2026-10-20 06:00');

        [$start] = $employee->shiftWindowOn($tuesday->copy()->setTime(12, 0));
        expect($start->format('Y-m-d H:i'))->toBe('2026-10-20 22:00');
    });

    test('times outside the operator shift ask to be saved again', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(23, 0));
        $employee = employeeOnDayShift($this->organisation);
        $shiftStart = $employee->shiftWindowOn(now()->subHours(12))[0]->setTimezone(config('app.timezone'));
        $session  = timeEditSession($this->payBandJobOrderItemTask, stepTestSecondOperator($this->group), $shiftStart->copy()->addHour(), $shiftStart->copy()->addHours(3), 100, ['employee_id' => $employee->id]);
        $data     = ['started_at' => $shiftStart->copy()->subHour(), 'ended_at' => $shiftStart->copy()->addHours(3), 'reason' => 'forgot_to_start'];
        $editor   = stepTestSecondOperator($this->group);

        expect(fn () => \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($session, $data, $editor))
            ->toThrow(ValidationException::class, "shift of 08:00 to 16:00");

        $session = \App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes::make()->action($session, $data + ['outside_shift_confirmed' => true], $editor);
        expect($session->refresh()->started_at->equalTo($shiftStart->copy()->subHour()))->toBeTrue();
    });

    test('preparation left running is closed at the end of the shift and production left open is flagged', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $employee = employeeOnDayShift($this->organisation);
        [$shiftStart, $shiftEnd] = array_map(fn ($moment) => $moment->setTimezone(config('app.timezone')), $employee->shiftWindowOn(now()));
        $base = [
            'group_id'        => $this->production->group_id,
            'organisation_id' => $this->production->organisation_id,
            'production_id'   => $this->production->id,
            'employee_id'     => $employee->id,
            'state'           => ManufactureTaskSessionStateEnum::OPEN,
            'started_at'      => $shiftStart->copy()->addHour(),
        ];
        $cleaning = ManufactureTaskSession::create($base + [
            'user_id'       => stepTestSecondOperator($this->group)->id,
            'activity_type' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::CLEANING,
        ]);
        $making = ManufactureTaskSession::create($base + [
            'user_id'                => stepTestSecondOperator($this->group)->id,
            'job_order_item_task_id' => $this->payBandJobOrderItemTask->id,
            'manufacture_task_id'    => $this->payBandJobOrderItemTask->manufacture_task_id,
            'activity_type'          => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
        ]);

        $this->travelTo($shiftEnd->copy()->addMinutes(10));
        \App\Actions\Production\ManufactureTaskSession\StopManufactureTaskSessionsAfterShift::run();
        expect($cleaning->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN);

        $this->travelTo($shiftEnd->copy()->addMinutes(31));
        $this->artisan('production:stop_sessions_after_shift')->assertExitCode(0);

        $cleaning->refresh();
        $making->refresh();
        expect($cleaning->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
            ->and($cleaning->ended_at->equalTo($shiftEnd))->toBeTrue()
            ->and((float) $cleaning->hours)->toBe(7.0)
            ->and($cleaning->time_edit_reason->value)->toBe('closed_at_shift_end')
            ->and($making->state)->toBe(ManufactureTaskSessionStateEnum::OPEN)
            ->and($making->left_open_after_shift_at->equalTo($shiftEnd))->toBeTrue();
    });

    test('a job left running past the shift shows on performance for its period only and a supervisor marks it as seen without changing pay', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $employee = employeeOnDayShift($this->organisation);
        [$shiftStart, $shiftEnd] = array_map(fn ($moment) => $moment->setTimezone(config('app.timezone')), $employee->shiftWindowOn(now()));
        $making = ManufactureTaskSession::create([
            'group_id'                 => $this->production->group_id,
            'organisation_id'          => $this->production->organisation_id,
            'production_id'            => $this->production->id,
            'employee_id'              => $employee->id,
            'user_id'                  => stepTestSecondOperator($this->group)->id,
            'job_order_item_task_id'   => $this->payBandJobOrderItemTask->id,
            'manufacture_task_id'      => $this->payBandJobOrderItemTask->manufacture_task_id,
            'activity_type'            => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
            'state'                    => ManufactureTaskSessionStateEnum::OPEN,
            'started_at'               => $shiftStart->copy()->addHour(),
            'left_open_after_shift_at' => $shiftEnd,
        ]);
        $this->travelTo($shiftEnd->copy()->addHour());
        $leftOpen = fn (string $from, string $to) => collect(get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => $from, 'to' => $to]))
            ->assertOk()->original->getData()['page']['props']['left_open'])->firstWhere('id', $making->id);

        $day = $shiftEnd->toDateString();
        expect($leftOpen($day, $day)['acknowledge_route']['name'])->toBe('grp.models.manufacture-task-session.acknowledge_shift_end')
            ->and($leftOpen($shiftEnd->copy()->addDay()->toDateString(), $shiftEnd->copy()->addDay()->toDateString()))->toBeNull();

        \Pest\Laravel\patch(route('grp.models.manufacture-task-session.acknowledge_shift_end', $making->id))->assertRedirect();

        $making->refresh();
        expect($making->shift_end_acknowledged_by)->toBe($this->guest->getUser()->id)
            ->and($making->shift_end_acknowledged_at)->not->toBeNull()
            ->and($making->shift_end_resolved_at)->toBeNull()
            ->and($leftOpen($day, $day))->toBeNull();
    });

    test('a job paused over the end of the shift closes at the pause or carries on, as the operator answers', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $employee = employeeOnDayShift($this->organisation);
        [$shiftStart, $shiftEnd] = array_map(fn ($moment) => $moment->setTimezone(config('app.timezone')), $employee->shiftWindowOn(now()));
        $operator = stepTestSecondOperator($this->group);
        ManufactureTaskSession::where('user_id', $operator->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);
        \App\Models\Production\ManufactureBreak::where('user_id', $operator->id)->whereNull('ended_at')->update(['ended_at' => now(), 'minutes' => 0]);

        $openJob = fn () => ManufactureTaskSession::create([
            'group_id'               => $this->production->group_id,
            'organisation_id'        => $this->production->organisation_id,
            'production_id'          => $this->production->id,
            'employee_id'            => $employee->id,
            'user_id'                => $operator->id,
            'state'                  => ManufactureTaskSessionStateEnum::OPEN,
            'started_at'             => $shiftEnd->copy()->subHour(),
            'job_order_item_task_id' => $this->payBandJobOrderItemTask->id,
            'manufacture_task_id'    => $this->payBandJobOrderItemTask->manufacture_task_id,
            'activity_type'          => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
        ]);
        $pauseOverShiftEnd = fn () => \App\Models\Production\ManufactureBreak::create([
            'group_id'        => $this->production->group_id,
            'organisation_id' => $this->production->organisation_id,
            'production_id'   => $this->production->id,
            'user_id'         => $operator->id,
            'employee_id'     => $employee->id,
            'planned_minutes' => null,
            'started_at'      => $shiftEnd->copy()->addMinute(),
        ]);
        $nextMorning = fn ($break) => $break->update(['ended_at' => $shiftEnd->copy()->addHours(16), 'minutes' => 16 * 60 - 1]);

        $finished = $openJob();
        $break    = $pauseOverShiftEnd();
        $this->travelTo($shiftEnd->copy()->addMinutes(31));
        \App\Actions\Production\ManufactureTaskSession\StopManufactureTaskSessionsAfterShift::run();
        expect($finished->refresh()->shiftEndPausedAt()->equalTo($break->started_at))->toBeTrue()
            ->and($finished->workedSecondsUntil($break->started_at))->toBe(61 * 60);

        $this->travelTo($shiftEnd->copy()->addHours(16)->addMinutes(10));
        $nextMorning($break);
        $finished = \App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession::make()->action($finished, ['quantity_made' => 0, 'finished_before_shift_end' => true])->refresh();
        expect($finished->ended_at->equalTo($break->started_at))->toBeTrue()
            ->and((int) $finished->break_minutes)->toBe(0)
            ->and($finished->shift_end_answer)->toBe('finished')
            ->and($finished->shift_end_resolved_at)->not->toBeNull();

        $this->travelTo($shiftEnd->copy()->subHours(2));
        $continued = $openJob();
        $break     = $pauseOverShiftEnd();
        $this->travelTo($shiftEnd->copy()->addMinutes(31));
        \App\Actions\Production\ManufactureTaskSession\StopManufactureTaskSessionsAfterShift::run();
        $this->travelTo($shiftEnd->copy()->addHours(16)->addMinutes(10));
        $nextMorning($break);
        $continued = \App\Actions\Production\ManufactureTaskSession\ContinueManufactureTaskSessionAfterShift::make()->action($continued->refresh())->refresh();
        expect($continued->state)->toBe(ManufactureTaskSessionStateEnum::OPEN)
            ->and($continued->shift_end_answer)->toBe('continued')
            ->and($continued->shift_end_resolved_at)->not->toBeNull();
        $continued = \App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession::make()->action($continued, ['quantity_made' => 0, 'finished_before_shift_end' => true])->refresh();
        expect($continued->ended_at->equalTo(now()))->toBeTrue()
            ->and($continued->shift_end_answer)->toBe('continued');
        \App\Models\Production\ManufactureBreak::where('user_id', $operator->id)->where('started_at', '>=', $shiftEnd->copy()->subHour())->delete();

        $this->travelTo($shiftEnd->copy()->subHours(2));
        $neverClockedOut = $openJob();
        $this->travelTo($shiftEnd->copy()->addMinutes(31));
        \App\Actions\Production\ManufactureTaskSession\StopManufactureTaskSessionsAfterShift::run();
        $this->travelTo($shiftEnd->copy()->addHours(20));
        $nextDayLunch = $pauseOverShiftEnd();
        $nextDayLunch->update(['started_at' => $shiftEnd->copy()->addHours(19), 'ended_at' => $shiftEnd->copy()->addHours(19)->addMinutes(30), 'minutes' => 30]);
        $briefBreak = $pauseOverShiftEnd();
        $briefBreak->update(['started_at' => $shiftEnd->copy()->subMinutes(10), 'ended_at' => $shiftEnd->copy()->addMinutes(5), 'minutes' => 15]);
        expect($neverClockedOut->refresh()->shiftEndPause())->toBeNull()
            ->and($neverClockedOut->shiftEndPausedAt()->equalTo($shiftEnd))->toBeTrue();
        $neverClockedOut = \App\Actions\Production\ManufactureTaskSession\ContinueManufactureTaskSessionAfterShift::make()->action($neverClockedOut->refresh())->refresh();
        expect($neverClockedOut->shift_end_answer)->toBe('continued')
            ->and($neverClockedOut->shift_end_resolved_at)->toBeNull();
        $neverClockedOut->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);
    });

    test('a tablet break left open after the shift is flagged, shows on performance and a supervisor sets its end', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
        $employee = employeeOnDayShift($this->organisation);
        [, $shiftEnd] = array_map(fn ($moment) => $moment->setTimezone(config('app.timezone')), $employee->shiftWindowOn(now()));
        $operator   = stepTestSecondOperator($this->group);
        $supervisor = stepTestSecondOperator($this->group);
        \App\Models\Production\ManufactureBreak::where('production_id', $this->production->id)->whereNull('ended_at')->update(['ended_at' => now(), 'minutes' => 0]);
        $breaks = fn () => \App\Models\Production\ManufactureBreak::where('user_id', $operator->id);

        $this->travelTo($shiftEnd->copy()->subMinutes(40));
        $overran = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($operator, $this->production, ['planned_minutes' => 5]);
        $overran->update(['employee_id' => $employee->id]);
        $this->travel(11)->minutes();
        expect($overran->isOverrun(\App\Models\Production\ManufactureBreak::overrunToleranceMinutes($this->production)))->toBeTrue();
        \App\Actions\Production\ManufactureBreak\SetManufactureBreakOverrunTolerance::make()->action($this->production, ['tolerance_minutes' => 10]);
        expect(\App\Models\Production\ManufactureBreak::overrunToleranceMinutes($this->production->refresh()))->toBe(10)
            ->and($overran->isOverrun(10))->toBeFalse();
        \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($overran);

        $this->travel(4)->minutes();
        $leftOpen = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($operator, $this->production, ['planned_minutes' => 20]);
        $leftOpen->update(['employee_id' => $employee->id]);

        $this->travelTo($shiftEnd->copy()->addMinutes(10));
        \App\Actions\Production\ManufactureTaskSession\StopManufactureTaskSessionsAfterShift::run();
        expect($leftOpen->refresh()->left_open_after_shift_at)->toBeNull();

        $this->travelTo($shiftEnd->copy()->addMinutes(31));
        expect(\App\Actions\Production\ManufactureTaskSession\StopManufactureTaskSessionsAfterShift::run()['breaks_flagged'])->toBe(1)
            ->and($leftOpen->refresh()->left_open_after_shift_at->equalTo($shiftEnd))->toBeTrue()
            ->and($leftOpen->ended_at)->toBeNull();

        $props = get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => $shiftEnd->copy()->subDay()->toDateString(), 'to' => $shiftEnd->toDateString()]))
            ->assertOk()->original->getData()['page']['props'];
        $day   = collect($props['breaks'])->firstWhere('user_id', $operator->id);
        $issue = collect($props['break_issues'])->firstWhere('id', $leftOpen->id);
        expect($day['number_breaks'])->toBe(2)
            ->and($day['planned_minutes'])->toBe(25)
            ->and($day['actual_minutes'])->toBe(11 + 56)
            ->and($day['overrun_minutes'])->toBe(6 + 36)
            ->and($day['number_overrun'])->toBe(1)
            ->and($day['is_open'])->toBeTrue()
            ->and($day['times'])->toHaveCount(2)
            ->and(\Illuminate\Support\Carbon::parse($day['times'][0]['started_at'])->equalTo($overran->started_at))->toBeTrue()
            ->and($day['times'][1]['ended_at'])->toBeNull()
            ->and($day['times'][0]['is_overrun'])->toBeFalse()
            ->and($day['times'][0]['overrun_minutes'])->toBe(6)
            ->and($day['times'][1]['is_overrun'])->toBeTrue()
            ->and($issue['correct_route']['name'])->toBe('grp.models.manufacture-break.correct_end')
            ->and($props['break_overrun_tolerance_minutes'])->toBe(10);

        $overranOnly = get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => $shiftEnd->copy()->subDay()->toDateString(), 'to' => $shiftEnd->toDateString(), 'break_overrun' => 1]))
            ->assertOk()->original->getData()['page']['props']['breaks'];
        expect(collect($overranOnly)->firstWhere('user_id', $operator->id)['number_breaks'])->toBe(1);

        $correct = fn (array $data, $editor = null) => \App\Actions\Production\ManufactureBreak\CorrectManufactureBreakEnd::make()->action($leftOpen, $data, $editor ?? $supervisor);
        expect(fn () => $correct(['ended_at' => $leftOpen->started_at->copy()]))->toThrow(ValidationException::class, 'after the start')
            ->and(fn () => $correct(['ended_at' => now()->addHour()]))->toThrow(ValidationException::class, 'future')
            ->and(fn () => $correct(['ended_at' => $leftOpen->started_at->copy()->addMinutes(25)], $operator))->toThrow(ValidationException::class, 'your own break');

        $spanning = timeEditSession($this->payBandJobOrderItemTask, $operator, $shiftEnd->copy()->subMinutes(55), $shiftEnd->copy(), 0, ['employee_id' => $employee->id]);
        $running  = timeEditSession($this->payBandJobOrderItemTask, $operator, $shiftEnd->copy()->addMinute(), $shiftEnd->copy()->addMinute(), 0, ['employee_id' => $employee->id, 'state' => ManufactureTaskSessionStateEnum::OPEN, 'ended_at' => null, 'break_minutes' => 99]);

        $leftOpen = $correct(['ended_at' => $leftOpen->started_at->copy()->addMinutes(25)]);
        expect($spanning->refresh()->break_minutes)->toBe(11 + 25)
            ->and(round($spanning->paidHours(), 4))->toBe(round(19 / 60, 4))
            ->and($running->refresh()->break_minutes)->toBe(0);
        $running->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);
        expect($leftOpen->minutes)->toBe(25)
            ->and($leftOpen->corrected_by_user_id)->toBe($supervisor->id)
            ->and($leftOpen->original_ended_at)->toBeNull()
            ->and($breaks()->open()->count())->toBe(0);

        $issues = get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug]))
            ->assertOk()->original->getData()['page']['props']['break_issues'];
        expect(collect($issues)->firstWhere('id', $leftOpen->id))->toBeNull();

        \App\Actions\Production\ManufactureBreak\SetManufactureBreakOverrunTolerance::make()->action($this->production, ['tolerance_minutes' => \App\Models\Production\ManufactureBreak::DEFAULT_OVERRUN_TOLERANCE_MINUTES]);
    });

    test('performance and payroll flag sessions with edited times and list only them on request', function () {
        $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(18, 0));
        $operator = stepTestSecondOperator($this->group);
        $edited   = timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subMinutes(50), now()->subMinutes(40), 10);
        timeEditSession($this->payBandJobOrderItemTask, $operator, now()->subMinutes(30), now()->subMinutes(20), 10);

        $this->patch(route('grp.models.manufacture-task-session.times', $edited->id), [
            'started_at' => now()->subMinutes(55)->toIso8601String(),
            'ended_at'   => now()->subMinutes(40)->toIso8601String(),
            'reason'     => 'forgot_to_start',
        ])->assertSessionHasNoErrors();
        expect($edited->refresh()->time_edited_by)->toBe($this->guest->getUser()->id)
            ->and($edited->started_at->equalTo(now()->subMinutes(55)))->toBeTrue();

        $response = get(route('grp.org.productions.show.artisans.index', [
            $this->organisation->slug,
            $this->production->slug,
            'from'        => now()->toDateString(),
            'to'          => now()->toDateString(),
            'time_edited' => 1,
        ]))->assertOk();

        $jobs     = collect($response->viewData('page')['props']['artisans'])->firstWhere('user_id', $operator->id)['jobs'];
        $sessions = collect($jobs)->flatMap(fn ($job) => collect($job['steps'])->flatMap(fn ($step) => $step['sessions']));
        expect($sessions->pluck('id')->all())->toBe([$edited->id])
            ->and($sessions->first()['time_edit']['reason'])->toBe('Forgot to start')
            ->and($sessions->first()['times_route'])->not->toBeNull();

        $rows = collect((new \App\Exports\Production\ManufacturePayrollExport($this->production, now()->startOfDay(), now()->endOfDay(), true))->array());
        expect($rows->sum(fn ($row) => $row[3]))->toBe($rows->sum(fn ($row) => $row[20]))
            ->and($rows->sum(fn ($row) => $row[20]))->toBeGreaterThanOrEqual(1);
    });

    test('payroll summary pays working hours at band 0, each band above it, rounds lines to add up and leaves out jobs left running', function () {
        $day      = now()->addYears(5)->addDays(rand(0, 300))->setTime(9, 0);
        $employee = dayPlanOperator($this->organisation);
        clockedTimesheet($employee, $day->toDateString(), 240);
        $sessions = [];
        foreach ([['3', 1.3333], ['0', 1.3333], ['1', 1.3334], ['0', 10]] as $index => [$band, $hours]) {
            $sessions[] = \App\Models\Production\ManufactureTaskSession::create([
                'group_id'               => $this->payBandJobOrderItemTask->group_id,
                'organisation_id'        => $this->payBandJobOrderItemTask->organisation_id,
                'production_id'          => $this->production->id,
                'job_order_item_task_id' => $this->payBandJobOrderItemTask->id,
                'manufacture_task_id'    => $this->payBandJobOrderItemTask->manufacture_task_id,
                'user_id'                => auth()->user()->id,
                'employee_id'            => $employee->id,
                'state'                  => ManufactureTaskSessionStateEnum::CLOSED,
                'started_at'             => $day->clone()->addMinutes($index),
                'ended_at'               => $day->clone()->addMinutes($index)->addSeconds((int) round($hours * 3600)),
                'quantity_made'          => 10.33,
                'hours'                  => $hours,
                'band_code'              => $band,
                'left_open_after_shift_at' => $hours == 10 ? $day->clone()->addHours(8) : null,
            ]);
        }

        $artisan = \App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production, $day, $day, auth()->user()->id)[0];

        expect($artisan['working_hours'])->toBe(4.0)
            ->and(round($artisan['band_0_hours'] + $artisan['band_1_hours'] + $artisan['band_3_hours'], 2))->toBe(4.0)
            ->and($artisan['band_1_hours'])->toBe(1.34)
            ->and($artisan['working_amount'])->toBe(50.84)
            ->and($artisan['band_0_amount'])->toBe(0.0)
            ->and($artisan['band_1_amount'])->toBe(0.39)
            ->and($artisan['band_3_amount'])->toBe(3.05)
            ->and($artisan['band_d_hours'])->toBe(0.0)
            ->and($artisan['total'])->toBe(54.28)
            ->and($artisan['excluded_sessions'])->toBe(1)
            ->and(collect($artisan['lines'])->where('excluded', true)->first()['hours'])->toBe(10.0);

        $response = get(route('grp.org.productions.show.artisans.payroll.export', [
            $this->organisation->slug,
            $this->production->slug,
            'from' => $day->toDateString(),
            'to'   => $day->toDateString(),
        ]))->assertOk();
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        expect($csv)->toStartWith('"Worker","Pay type","Agency","Paid hours hours","Paid hours £","Tablet hours","Not on tablet (Band 0) hours","Band 0 hours"')
            ->and($csv)->toContain('"Piece rate","No","4.00","50.84","4.00","0.00","1.33","0.00","1.34","0.39","0.00","0.00","1.33","3.05"')
            ->and($csv)->toContain('"54.28"');

        get(route('grp.org.productions.show.artisans.payroll', [$this->organisation->slug, $this->production->slug, 'from' => $day->toDateString(), 'to' => $day->toDateString()]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Org/Production/ManufacturePayroll')
                ->where('data.data.0.total', 54.28)
                ->where('data.data.0.excluded_sessions', 1));

        get(route('grp.org.productions.show.artisans.payroll.show', [$this->organisation->slug, $this->production->slug, auth()->user()->id, 'from' => $day->toDateString(), 'to' => $day->toDateString()]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Org/Production/ManufacturePayrollArtisan')
                ->where('days.data.0.working_hours', 4)
                ->has('data.data', 4));
    });

    test('daily hours keeps a summer time shift at its local hours', function () {
        $tuesday = \Illuminate\Support\Carbon::parse('2026-10-20 18:00:00', 'Europe/London');
        $this->travelTo($tuesday);
        $employee = employeeOnDayShift($this->organisation);
        $employee->getEffectiveWorkSchedule()->update(['timezone_id' => \App\Models\Helpers\Timezone::where('name', 'Europe/London')->value('id')]);
        $operator = stepTestSecondOperator($this->group);
        timeEditSession($this->payBandJobOrderItemTask, $operator, $tuesday->copy()->setTime(8, 0)->utc(), $tuesday->copy()->setTime(12, 0)->utc(), 10, ['employee_id' => $employee->id]);

        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => '2026-10-20', 'to' => '2026-10-20']))->assertOk();

        $day = \App\Models\Production\ManufactureArtisanDay::where('employee_id', $employee->id)->sole();
        expect($day->shift_start->toIso8601String())->toBe('2026-10-20T07:00:00+00:00')
            ->and($day->shift_end->toIso8601String())->toBe('2026-10-20T15:00:00+00:00');
    });

    test('each artisan day is checked against the shift: overtime is approved or not, a short day gets a reason, a job left running is not overtime', function () {
        $friday = now()->startOfWeek()->addDays(4)->setTime(20, 0);
        $this->travelTo($friday->copy()->addDay());
        $employee = employeeOnDayShift($this->organisation);
        $employee->getEffectiveWorkSchedule()->days->each(fn ($day) => $day->breaks()->create(['start_time' => '12:30:00', 'end_time' => '13:30:00', 'is_paid' => false]));
        $timezone = $employee->organisation->timezone?->name ?? config('app.timezone');
        $operator = stepTestSecondOperator($this->group);
        $at       = fn (int $weekday, string $time) => \Illuminate\Support\Carbon::parse($friday->copy()->startOfWeek()->addDays($weekday)->toDateString().' '.$time, $timezone)->utc();
        $session  = fn (int $weekday, string $from, string $to, array $extra = []) => timeEditSession($this->payBandJobOrderItemTask, $operator, $at($weekday, $from), $at($weekday, $to), 10, ['employee_id' => $employee->id] + $extra);

        $mondayLong = $session(0, '08:00', '17:00');
        $session(1, '08:00', '14:00');
        $session(2, '08:00', '12:00');
        $session(2, '12:00', '15:30', ['job_order_item_task_id' => null, 'manufacture_task_id' => null, 'activity_type' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::CLEANING]);
        $session(3, '08:00', '18:00', ['left_open_after_shift_at' => $at(3, '16:00')]);
        $session(4, '08:00', '12:00');
        $session(4, '12:30', '16:00');
        $clocked = collect([0 => 540, 1 => 360, 2 => 450, 3 => 450, 4 => 450])
            ->map(fn (int $minutes, int $weekday) => clockedTimesheet($employee, $friday->copy()->startOfWeek()->addDays($weekday)->toDateString(), $minutes, $weekday < 3 ? 30 : 0));
        foreach ([0, 1, 2] as $weekday) {
            \App\Models\Production\ManufactureBreak::create([
                'group_id'        => $this->production->group_id,
                'organisation_id' => $this->production->organisation_id,
                'production_id'   => $this->production->id,
                'user_id'         => $operator->id,
                'employee_id'     => $employee->id,
                'planned_minutes' => 30,
                'minutes'         => 30,
                'started_at'      => $at($weekday, '12:00'),
                'ended_at'        => $at($weekday, '12:30'),
            ]);
        }

        $period = ['from' => $friday->copy()->startOfWeek()->toDateString(), 'to' => $friday->toDateString()];
        $days   = function () use ($employee, $period) {
            get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug] + $period))->assertOk();

            return \App\Models\Production\ManufactureArtisanDay::where('employee_id', $employee->id)->orderBy('date')->get()->keyBy(fn ($day) => $day->date->dayOfWeekIso);
        };

        $week = $days();
        expect($week)->toHaveCount(5)
            ->and($week[1]->expected_minutes)->toBe(450)
            ->and($week[1]->recorded_minutes)->toBe(540)
            ->and($week[1]->clocked_minutes)->toBe(540)
            ->and($week[1]->status->value)->toBe('over')
            ->and($week[2]->recorded_minutes)->toBe(360)
            ->and($week[2]->status->value)->toBe('under')
            ->and($week[3]->recorded_minutes)->toBe(450)
            ->and($week[3]->status->value)->toBe('ok')
            ->and($week[3]->is_warning_open)->toBeFalse()
            ->and($week[4]->recorded_minutes)->toBe(0)
            ->and($week[4]->unchecked_running_jobs)->toBe(1)
            ->and($week[4]->status->value)->toBe('running_job')
            ->and($week[5]->recorded_minutes)->toBe(450)
            ->and($week[5]->status->value)->toBe('no_break')
            ->and($week->where('is_warning_open', true)->keys()->all())->toBe([1, 2, 4, 5]);

        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'open_only' => 1] + $period))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Org/Production/ArtisanDays')
                ->where('tolerance_minutes', 30)
                ->where('data.data', fn ($rows) => collect($rows)->where('user_id', $operator->id)->pluck('status')->sort()->values()->all() === ['no_break', 'over', 'running_job', 'under']));

        $resolve = \App\Actions\Production\ManufactureArtisanDay\ResolveManufactureArtisanDay::make();
        expect(fn () => $resolve->action($week[1], $operator, ['resolution' => 'not_approved']))->toThrow(ValidationException::class)
            ->and(fn () => $resolve->action($week[1], $operator, ['resolution' => 'reason_given', 'resolution_reason' => 'sick']))->toThrow(ValidationException::class)
            ->and(fn () => $resolve->action($week[1], $operator, ['resolution' => 'checked']))->toThrow(ValidationException::class);

        $resolve->action($week[1], $operator, ['resolution' => 'not_approved', 'resolution_note' => 'Not asked to stay']);
        $resolve->action($week[2], $operator, ['resolution' => 'reason_given', 'resolution_reason' => 'sick']);
        $resolve->action($week[5], $operator, ['resolution' => 'checked', 'resolution_note' => 'Skipped lunch to leave on time']);
        $week = $days();
        expect($week[1]->is_warning_open)->toBeFalse()
            ->and($week[1]->resolved_by_user_id)->toBe($operator->id)
            ->and($week[2]->is_warning_open)->toBeFalse()
            ->and($week[2]->resolution_reason->value)->toBe('sick')
            ->and($week[5]->is_warning_open)->toBeFalse()
            ->and($week[5]->recorded_minutes)->toBe(450);

        get(route('grp.org.productions.show.artisans.payroll', [$this->organisation->slug, $this->production->slug, 'to' => $friday->copy()->addDay()->toDateString()] + $period))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('data.data', fn ($rows) => collect($rows)->firstWhere('user_id', $operator->id)['not_authorised_overtime']['minutes'] === 90
                    && collect($rows)->firstWhere('user_id', $operator->id)['working_hours'] == 37.5));

        $mondayLong->update(['ended_at' => $at(0, '16:45')]);
        $clocked[0]->update(['working_duration' => 525 * 60]);
        expect($days()[1]->recorded_minutes)->toBe(525)
            ->and($days()[1]->clocked_minutes)->toBe(525)
            ->and($days()[1]->is_warning_open)->toBeTrue();

        \App\Actions\Production\ManufactureArtisanDay\SetManufactureHoursTolerance::make()->action($this->production, $operator, ['tolerance_minutes' => 90, 'effective_from' => $period['from']]);
        $week = $days();
        expect($week[1]->tolerance_minutes)->toBe(90)
            ->and($week[1]->status->value)->toBe('ok')
            ->and($week[2]->status->value)->toBe('ok')
            ->and($week->where('is_warning_open', true)->keys()->all())->toBe([4]);
    });

    test('payroll pays the clocked hours: time not on the tablet is band 0, tablet time over the clocked time is not paid and flagged, hourly workers get clocked hours at band 0', function () {
        $monday = now()->addYears(6)->addWeeks(rand(0, 40))->startOfWeek();
        $this->travelTo($monday->copy()->addDays(3)->setTime(20, 0));
        $pieceRate = employeeOnDayShift($this->organisation);
        $hourly    = employeeOnDayShift($this->organisation);
        $hourly->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
        $pieceRate->update(['guru_since' => $monday->toDateString(), 'guru_until' => $monday->toDateString()]);
        \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(
            ['production_id' => $this->production->id, 'code' => 'GURU'],
            ['group_id' => $this->production->group_id, 'organisation_id' => $this->production->organisation_id, 'name' => 'Guru bonus', 'hourly_rate' => 1.00, 'effective_from' => now()->subYear()]
        );
        $pieceRateUser = stepTestSecondOperator($this->group);
        $hourlyUser    = stepTestSecondOperator($this->group);
        $timezone      = $this->organisation->timezone?->name ?? config('app.timezone');
        $at            = fn (int $weekday, string $time) => \Illuminate\Support\Carbon::parse($monday->copy()->addDays($weekday)->toDateString().' '.$time, $timezone)->utc();
        $date          = fn (int $weekday) => $monday->copy()->addDays($weekday)->toDateString();

        // Monday, the brief's example: clocked 7 h 30, tablet 6 h 45 -> 0 h 45 added to band 0
        timeEditSession($this->payBandJobOrderItemTask, $pieceRateUser, $at(0, '08:00'), $at(0, '14:45'), 10, ['employee_id' => $pieceRate->id, 'hours' => 6.75, 'band_code' => '1']);
        clockedTimesheet($pieceRate, $date(0), 450, 30);
        // Tuesday: clocked 4 h 15, tablet 4 h 30 -> the 15 minutes over come off the job that ended last
        timeEditSession($this->payBandJobOrderItemTask, $pieceRateUser, $at(1, '08:00'), $at(1, '11:00'), 10, ['employee_id' => $pieceRate->id, 'hours' => 3, 'band_code' => '3']);
        $lastJob = timeEditSession($this->payBandJobOrderItemTask, $pieceRateUser, $at(1, '11:00'), $at(1, '12:30'), 10, ['employee_id' => $pieceRate->id, 'hours' => 1.5, 'band_code' => '1']);
        clockedTimesheet($pieceRate, $date(1), 255, 30);
        // Monday, hourly: clocked 8 h; on the tablet 1 h of production (band 2 by speed, not paid as such) and 1 h of machine maintenance (band 2 for every pay type)
        timeEditSession($this->payBandJobOrderItemTask, $hourlyUser, $at(0, '08:00'), $at(0, '09:00'), 0, ['employee_id' => $hourly->id, 'hours' => 1, 'band_code' => '2', 'artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
        timeEditSession($this->payBandJobOrderItemTask, $hourlyUser, $at(0, '09:00'), $at(0, '10:00'), 0, ['employee_id' => $hourly->id, 'hours' => 1, 'band_code' => '2', 'artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY, 'activity_type' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::MAINTENANCE]);
        clockedTimesheet($hourly, $date(0), 480, 30);

        $this->patch(route('grp.org.productions.show.artisans.agency.update', [$this->organisation->slug, $this->production->slug, $hourly->id]), ['is_agency_worker' => true])->assertRedirect();
        expect($hourly->refresh()->is_agency_worker)->toBeTrue();

        $payroll = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production, $monday, $monday->copy()->addDays(1)))->keyBy('user_id');
        $piece   = $payroll[$pieceRateUser->id];
        $days    = collect($piece['days'])->keyBy('date');

        // 7.50 + 4.25 = 11.75 h clocked; band 1 = 6.75 + (1.50 - 0.25) = 8.00 h; band 3 = 3.00 h; band 0 = the 0.75 h not on the tablet
        expect($piece['working_hours'])->toBe(11.75)
            ->and($piece['tablet_hours'])->toBe(11.25)
            ->and($piece['not_on_tablet_hours'])->toBe(0.75)
            ->and($piece['tablet_over_clocked_hours'])->toBe(0.25)
            ->and($piece['band_0_hours'])->toBe(0.75)
            ->and($piece['band_1_hours'])->toBe(8.0)
            ->and($piece['band_3_hours'])->toBe(3.0)
            ->and($piece['guru_hours'])->toBe(7.5)
            // 11.75 h x 12.71 = 149.3425; band 1: 8 h x 0.29 = 2.32; band 3: 3 h x 2.29 = 6.87
            ->and($piece['working_amount'])->toBe(149.34)
            ->and($piece['band_1_amount'])->toBe(2.32)
            ->and($piece['band_3_amount'])->toBe(6.87)
            ->and($days[$date(0)]['working_hours'])->toBe(7.5)
            ->and($days[$date(0)]['band_0_hours'])->toBe(0.75)
            ->and($days[$date(0)]['band_1_hours'])->toBe(6.75)
            ->and($days[$date(1)]['working_hours'])->toBe(4.25)
            ->and($days[$date(1)]['tablet_over_clocked_hours'])->toBe(0.25)
            ->and(collect($piece['lines'])->firstWhere('not_paid_hours', 0.25)['date'])->toBe($date(1));

        // 8 h x 12.71 = 101.68, plus the maintenance hour at band 2: 1 h x 1.29 = 1.29; the production hour is band 0
        expect($payroll[$hourlyUser->id]['working_hours'])->toBe(8.0)
            ->and($payroll[$hourlyUser->id]['band_0_hours'])->toBe(7.0)
            ->and($payroll[$hourlyUser->id]['band_2_hours'])->toBe(1.0)
            ->and($payroll[$hourlyUser->id]['band_2_amount'])->toBe(1.29)
            ->and($payroll[$hourlyUser->id]['tablet_hours'])->toBe(2.0)
            ->and($payroll[$hourlyUser->id]['total'])->toBe(102.97)
            ->and($payroll[$hourlyUser->id]['is_agency_worker'])->toBeTrue();

        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => $date(0), 'to' => $date(1)]))->assertOk();
        $tuesday = \App\Models\Production\ManufactureArtisanDay::where('employee_id', $pieceRate->id)->where('date', $date(1))->sole();
        expect($tuesday->clocked_minutes)->toBe(255)
            ->and($tuesday->tablet_over_clocked_minutes)->toBe(15)
            ->and($tuesday->is_warning_open)->toBeTrue();

        $lastJob->update(['ended_at' => $at(1, '12:15'), 'hours' => 1.25]);
        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => $date(0), 'to' => $date(1)]))->assertOk();
        expect($tuesday->refresh()->tablet_over_clocked_minutes)->toBe(0);

        $response = get(route('grp.org.productions.show.artisans.payroll.export', [$this->organisation->slug, $this->production->slug, 'from' => $date(0), 'to' => $date(1)]))->assertOk();
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        expect($csv)->toContain('"Hourly","Yes","8.00","101.68","2.00","6.00","7.00","0.00","0.00","0.00","1.00","1.29"');
    });

    test('an artisan who clocked a day with nothing on the tablet that week is paid it at band 0 and the day is checked', function () {
        $monday = now()->addYears(7)->addWeeks(rand(0, 40))->startOfWeek();
        $this->travelTo($monday->copy()->addDays(4)->setTime(20, 0));
        $employee = employeeOnDayShift($this->organisation);
        $operator = stepTestSecondOperator($this->group);
        $employee->update(['user_id' => $operator->id]);
        $timezone = $this->organisation->timezone?->name ?? config('app.timezone');
        $lastWeek = \Illuminate\Support\Carbon::parse($monday->copy()->subWeek()->addDays(2)->toDateString().' 08:00', $timezone)->utc();
        timeEditSession($this->payBandJobOrderItemTask, $operator, $lastWeek, $lastWeek->copy()->addHours(2), 10, ['employee_id' => $employee->id, 'hours' => 2, 'band_code' => '3']);
        $wednesday = $monday->copy()->addDays(2)->toDateString();
        clockedTimesheet($employee, $wednesday, 180, 0);

        $payroll = \App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production, $monday, $monday->copy()->endOfWeek(), $operator->id);

        // 3 h clocked, none on the tablet: 3 h x 12.71 = 38.13, all band 0
        expect($payroll)->toHaveCount(1)
            ->and($payroll[0]['working_hours'])->toBe(3.0)
            ->and($payroll[0]['not_on_tablet_hours'])->toBe(3.0)
            ->and($payroll[0]['band_0_hours'])->toBe(3.0)
            ->and($payroll[0]['total'])->toBe(38.13);

        \App\Actions\Production\Artisan\ToggleArtisanInRoster::make()->action($this->production, $employee, true);
        expect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->endOfWeek(), $operator->id))->toBeEmpty();
        \App\Actions\Production\Artisan\ToggleArtisanInRoster::make()->action($this->production, $employee, false);
        $this->production->refresh();

        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => $wednesday, 'to' => $wednesday]))->assertOk();
        $day = \App\Models\Production\ManufactureArtisanDay::where('employee_id', $employee->id)->where('date', $wednesday)->sole();
        expect($day->clocked_minutes)->toBe(180)
            ->and($day->recorded_minutes)->toBe(0)
            ->and($day->status->value)->toBe('under');
    });

    test('a job opened on a tablet by staff of another organisation or by someone hidden from the roster never brings their clocked hours into factory payroll', function () {
        $monday = now()->addYears(8)->addWeeks(rand(0, 40))->startOfWeek();
        $this->travelTo($monday->copy()->addDays(4)->setTime(20, 0));
        $timezone  = $this->organisation->timezone?->name ?? config('app.timezone');
        $wednesday = $monday->copy()->addDays(2)->toDateString();
        $start     = \Illuminate\Support\Carbon::parse($wednesday.' 08:00', $timezone)->utc();

        $otherOrganisation = \App\Models\SysAdmin\Organisation::where('code', 'other')->first()
            ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action(
                $this->group,
                array_merge(\App\Models\SysAdmin\Organisation::factory()->definition(), ['code' => 'other', 'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP])
            );

        $workers = [];
        foreach (['artisan', 'visitor', 'hidden'] as $who) {
            $employee = employeeOnDayShift($this->organisation);
            $operator = stepTestSecondOperator($this->group);
            $employee->update(['user_id' => $operator->id]);
            timeEditSession($this->payBandJobOrderItemTask, $operator, $start, $start->copy()->addHour(), 10, ['employee_id' => $employee->id, 'hours' => 1, 'band_code' => '0']);
            clockedTimesheet($employee, $wednesday, 480, 30);
            $workers[$who] = [$employee, $operator];
        }
        $workers['visitor'][0]->update(['organisation_id' => $otherOrganisation->id]);
        \App\Actions\Production\Artisan\ToggleArtisanInRoster::make()->action($this->production, $workers['hidden'][0], true);
        $this->production->refresh();

        $payroll = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production, $monday, $monday->copy()->endOfWeek()))->keyBy('user_id');

        // the artisan: 8 h clocked, 1 h of it on the tablet, all band 0: 8 h x 12.71 = 101.68
        expect($payroll->has($workers['visitor'][1]->id))->toBeFalse()
            ->and($payroll->has($workers['hidden'][1]->id))->toBeFalse()
            ->and($payroll[$workers['artisan'][1]->id]['working_hours'])->toBe(8.0)
            ->and($payroll[$workers['artisan'][1]->id]['total'])->toBe(101.68);

        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => $wednesday, 'to' => $wednesday]))->assertOk();
        $dayEmployeeIds = \App\Models\Production\ManufactureArtisanDay::where('production_id', $this->production->id)->where('date', $wednesday)->pluck('employee_id');
        expect($dayEmployeeIds)->toContain($workers['artisan'][0]->id)
            ->not->toContain($workers['visitor'][0]->id)
            ->not->toContain($workers['hidden'][0]->id);

        \App\Actions\Production\Artisan\ToggleArtisanInRoster::make()->action($this->production, $workers['hidden'][0], false);
    });

    test('where the factory pays inside the shift only, time clocked before or after the shift is paid only as approved overtime and a late clock in is rounded', function () {
        $monday = now()->addYears(9)->addWeeks(rand(0, 40))->startOfWeek(\Illuminate\Support\Carbon::MONDAY);
        $timezone = $this->organisation->timezone?->name ?? config('app.timezone');
        $at       = fn (int $weekday, string $time) => \Illuminate\Support\Carbon::parse($monday->copy()->addDays($weekday)->toDateString().' '.$time, $timezone)->utc();
        $date     = fn (int $weekday) => $monday->copy()->addDays($weekday)->toDateString();
        $this->travelTo($at(6, '20:00'));

        // shift 08:00-16:00 with a 30 minute unpaid break: 7 h 30 expected, Monday to Friday
        $employee = employeeOnDayShift($this->organisation);
        $scheduleDays = \App\Models\HumanResources\WorkScheduleDay::whereIn('work_schedule_id', \App\Models\HumanResources\WorkSchedule::where('schedulable_type', 'Employee')->where('schedulable_id', $employee->id)->pluck('id'));
        (clone $scheduleDays)->whereIn('day_of_week', [6, 7])->update(['is_working_day' => false]);
        $operator = stepTestSecondOperator($this->group);
        $employee->update(['user_id' => $operator->id]);
        $manager  = $this->guest->getUser();

        $setRule = \App\Actions\Production\ManufactureArtisanDay\SetManufacturePaidTimeRule::make();
        expect(fn () => $setRule->action($this->production, $manager, ['inside_shift_only' => true, 'rounding_minutes' => 5, 'effective_from' => $monday->copy()->subDay()->toDateString()]))->toThrow(ValidationException::class);
        $setRule->action($this->production, $manager, ['inside_shift_only' => true, 'rounding_minutes' => 5, 'effective_from' => $date(1)]);

        // Monday, before the rule: in 07:22, out 16:12, half an hour off at 12:00 -> 4 h 38 + 3 h 42 = 8 h 20, all paid
        clockedPairs($employee, $date(0), [[$at(0, '07:22'), $at(0, '12:00')], [$at(0, '12:30'), $at(0, '16:12')]]);
        // Tuesday, same clockings under the rule: 08:00-12:00 + 12:30-16:00 = 7 h 30 paid, 50 minutes outside the shift not paid.
        // On the tablet 07:30-09:00 at band 3: the half hour before the shift is not paid, 1 h stays at band 3
        clockedPairs($employee, $date(1), [[$at(1, '07:22'), $at(1, '12:00')], [$at(1, '12:30'), $at(1, '16:12')]]);
        timeEditSession($this->payBandJobOrderItemTask, $operator, $at(1, '07:30'), $at(1, '09:00'), 10, ['employee_id' => $employee->id, 'hours' => 1.5, 'band_code' => '3']);
        // Wednesday, late: in 08:37:08 is paid from 08:35 -> 3 h 25 + 3 h 30 = 6 h 55
        clockedPairs($employee, $date(2), [[$at(2, '08:37:08'), $at(2, '12:00')], [$at(2, '12:30'), $at(2, '16:00')]]);
        // Thursday: in 08:02 is paid from 08:00, out 17:00 -> 7 h 30 inside the shift, 1 h after it
        clockedPairs($employee, $date(3), [[$at(3, '08:02'), $at(3, '12:00')], [$at(3, '12:30'), $at(3, '17:00')]]);
        // Friday, in an hour early and out an hour early: 07:00-12:00 + 12:30-15:00 = 7 h 30 clocked, 08:00-15:00 less the half hour = 6 h 30 paid
        clockedPairs($employee, $date(4), [[$at(4, '07:00'), $at(4, '12:00')], [$at(4, '12:30'), $at(4, '15:00')]]);
        // Saturday, a day off: 08:00-12:00 is paid only once approved
        clockedPairs($employee, $date(5), [[$at(5, '08:00'), $at(5, '12:00')]]);

        $payroll = fn () => \App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDays(3), $operator->id)[0];
        $days    = fn () => collect($payroll()['days'])->keyBy('date');

        // 8.33 + 7.50 + 6.92 + 7.50 = 30.25 h paid of 8.33 + 8.33 + 6.88 + 8.47 = 32.01 h clocked; 30.25 x 12.71 = 384.4775
        $row = $payroll();
        expect($days()[$date(0)]['working_hours'])->toBe(8.33)
            ->and($days()[$date(1)]['working_hours'])->toBe(7.5)
            ->and($days()[$date(1)]['outside_shift_hours'])->toBe(0.83)
            ->and($days()[$date(1)]['band_3_hours'])->toBe(1.0)
            ->and($days()[$date(1)]['band_0_hours'])->toBe(6.5)
            ->and($days()[$date(2)]['working_hours'])->toBe(6.92)
            ->and($days()[$date(2)]['outside_shift_hours'])->toBe(0.0)
            ->and($days()[$date(3)]['working_hours'])->toBe(7.5)
            ->and($days()[$date(3)]['outside_shift_hours'])->toBe(0.97)
            ->and($row['working_hours'])->toBe(30.25)
            ->and($row['clocked_hours'])->toBe(32.01)
            ->and($row['working_amount'])->toBe(384.48)
            // band 3: 1 h x (15.00 - 12.71)
            ->and($row['band_3_amount'])->toBe(2.29)
            ->and($row['total'])->toBe(386.77)
            ->and(collect($row['lines'])->firstWhere('band', '3')['not_paid_hours'])->toBe(0.5);

        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => $date(0), 'to' => $date(3)]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('paid_time.inside_shift_only', true)
                ->where('paid_time.rounding_minutes', 5)
                ->where('data.data', fn ($rows) => collect($rows)->where('employee_id', $employee->id)->pluck('not_paid_minutes', 'date')->all() == [$date(0) => 0, $date(1) => 50, $date(2) => 0, $date(3) => 58]));
        $paidSeconds = fn () => \App\Models\Production\ManufactureArtisanDay::where('employee_id', $employee->id)->whereBetween('date', [$date(0), $date(3)])->orderBy('date')->pluck('paid_seconds', 'date')->mapWithKeys(fn ($seconds, $day) => [substr($day, 0, 10) => $seconds])->all();
        expect($paidSeconds())->toBe([$date(0) => null, $date(1) => 27000, $date(2) => 24900, $date(3) => 27000]);

        // Tuesday's early start is refused and stays unpaid; Thursday's hour after the shift is approved and paid: 7 h 30 + 1 h
        $setOvertime = \App\Actions\Production\ManufactureOvertime\SetManufactureOvertime::make();
        $setOvertime->action($this->production, $employee, $date(1), $manager, ['decision' => 'not_approved', 'reason' => 'Not asked to come in early']);
        $approved = $setOvertime->action($this->production, $employee, $date(3), $manager, ['decision' => 'approved', 'compensation' => 'paid']);
        expect($approved->approved_minutes)->toBe(60)
            ->and($days()[$date(1)]['working_hours'])->toBe(7.5)
            ->and($days()[$date(3)]['working_hours'])->toBe(8.5)
            ->and($days()[$date(3)]['outside_shift_hours'])->toBe(0.0)
            // 8.33 + 7.50 + 6.92 + 8.50 = 31.25 h x 12.71 = 397.1875
            ->and($payroll()['working_hours'])->toBe(31.25)
            ->and($payroll()['working_amount'])->toBe(397.19);

        // Saturday pays nothing until its overtime is approved, then 4 h at 1.5 x 12.71 = 19.07 (19.065 to the penny): 76.28
        $saturday = fn () => collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDays(6), $operator->id)[0]['days'])->keyBy('date')[$date(5)];
        expect($saturday()['working_hours'])->toBe(0.0)
            ->and($saturday()['weekend_overtime_hours'])->toBe(0.0)
            ->and($saturday()['outside_shift_hours'])->toBe(4.0)
            ->and($saturday()['total'])->toBe(0.0);
        $setOvertime->action($this->production, $employee, $date(5), $manager, ['decision' => 'approved', 'compensation' => 'paid']);
        expect($saturday()['weekend_overtime_hours'])->toBe(4.0)
            ->and($saturday()['weekend_overtime_amount'])->toBe(76.28)
            ->and($saturday()['outside_shift_hours'])->toBe(0.0)
            ->and($saturday()['total'])->toBe(76.28);

        // Friday's early hour approved as time off in lieu: still 6 h 30 paid, and the hour is owed, not paid, though no more than the shift was clocked
        $friday = fn () => collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDays(6), $operator->id)[0]['days'])->keyBy('date')[$date(4)];
        expect($friday()['working_hours'])->toBe(6.5)
            ->and($friday()['outside_shift_hours'])->toBe(1.0)
            ->and($friday()['toil_hours'])->toBe(0.0);
        expect($setOvertime->action($this->production, $employee, $date(4), $manager, ['decision' => 'approved', 'compensation' => 'toil'])->approved_minutes)->toBe(60);
        expect($friday()['working_hours'])->toBe(6.5)
            ->and($friday()['toil_hours'])->toBe(1.0)
            ->and($friday()['toil_owed_hours'])->toBe(1.0)
            // 6.5 h x 12.71 = 82.615
            ->and($friday()['total'])->toBe(82.62)
            ->and(\App\Models\Production\ManufactureOvertime::toilBalances($this->production, $date(6), [$employee->id]))->toBe([$employee->id => 60]);

        // the week is locked on the Tuesday after it: new working hours of 07:00-15:00 do not re-price it
        $this->travelTo($at(8, '09:00'));
        (clone $scheduleDays)->update(['start_time' => '07:00:00', 'end_time' => '15:00:00']);
        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => $date(0), 'to' => $date(3)]))->assertOk();
        expect($paidSeconds())->toBe([$date(0) => null, $date(1) => 27000, $date(2) => 24900, $date(3) => 30600])
            ->and($payroll()['working_hours'])->toBe(31.25);

        // the accountant corrects Wednesday's late clock in to 08:00 in the locked week: paid 7 h 30 on the shift kept on the
        // day (08:00-16:00), not 6 h 55, so the change is recorded as + 0.58 h, 0.58 x 12.71 = 7.37
        $wednesday = \App\Models\HumanResources\Timesheet::where('subject_type', 'Employee')->where('subject_id', $employee->id)->where('date', $date(2))->sole();
        $adjustmentsBefore = \App\Models\Production\ManufacturePayrollAdjustment::where('production_id', $this->production->id)->where('user_id', $operator->id)->count();
        \App\Actions\Production\ManufacturePayrollAdjustment\ChangeArtisanClocking::run($employee, \Illuminate\Support\Carbon::parse($date(2)), $wednesday, ['working_duration'], $manager, 'Clocking machine was down', function () use ($wednesday, $at) {
            \App\Models\HumanResources\TimeTracker::where('timesheet_id', $wednesday->id)->orderBy('starts_at')->first()->update(['starts_at' => $at(2, '08:00'), 'duration' => 240 * 60]);
            $wednesday->update(['working_duration' => 450 * 60]);
        });
        $adjustment = \App\Models\Production\ManufacturePayrollAdjustment::where('production_id', $this->production->id)->where('user_id', $operator->id)->latest('id')->first();
        expect(\App\Models\Production\ManufacturePayrollAdjustment::where('production_id', $this->production->id)->where('user_id', $operator->id)->count())->toBe($adjustmentsBefore + 1)
            ->and((float) $adjustment->hours_delta)->toBe(0.58)
            ->and((float) $adjustment->amount_delta)->toBeGreaterThanOrEqual(7.36)->toBeLessThanOrEqual(7.38)
            ->and($days()[$date(2)]['working_hours'])->toBe(7.5);

        // switched off from the new week on: every clocked hour is paid again, 07:22-16:12 less the half hour = 8 h 20
        $setRule->action($this->production, $manager, ['inside_shift_only' => false, 'rounding_minutes' => 5, 'effective_from' => $date(7)]);
        clockedPairs($employee, $date(7), [[$at(7, '07:22'), $at(7, '12:00')], [$at(7, '12:30'), $at(7, '16:12')]]);
        expect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday->copy()->addWeek(), $monday->copy()->addDays(8), $operator->id)[0]['working_hours'])->toBe(8.33);
    });

    test('HELP-5180 planned overtime in several slots, each at the normal rate or at 1.5 x band 0, only the time clocked in a 1.5 x slot outside the shift at 1.5 x', function () {
        $monday   = now()->addYears(11)->addWeeks(rand(0, 40))->startOfWeek(\Illuminate\Support\Carbon::MONDAY);
        $timezone = $this->organisation->timezone?->name ?? config('app.timezone');
        $at       = fn (int $weekday, string $time) => \Illuminate\Support\Carbon::parse($monday->copy()->addDays($weekday)->toDateString().' '.$time, $timezone)->utc();
        $date     = fn (int $weekday) => $monday->copy()->addDays($weekday)->toDateString();
        $this->travelTo($at(6, '20:00'));

        // shift 08:00-16:00 with a 30 minute unpaid break: 7 h 30 expected
        $employee = employeeOnDayShift($this->organisation);
        $operator = stepTestSecondOperator($this->group);
        $employee->update(['user_id' => $operator->id]);
        $manager  = $this->guest->getUser();

        $setRule = \App\Actions\Production\ManufactureArtisanDay\SetManufacturePaidTimeRule::make();
        $setRule->action($this->production, $manager, ['inside_shift_only' => false, 'rounding_minutes' => 5, 'effective_from' => $date(0)]);
        $setRule->action($this->production, $manager, ['inside_shift_only' => true, 'rounding_minutes' => 5, 'effective_from' => $date(1)]);

        // Monday (paid as clocked) and Tuesday (paid inside the shift only), both in 07:30-12:00 and 12:30-19:00: 11 h clocked,
        // 30 minutes before the shift and 3 h after it. Planned 07:30-08:00 at the normal rate and 15:00-19:00 at 1.5 x
        $setOvertime = \App\Actions\Production\ManufactureOvertime\SetManufactureOvertime::make();
        $slots       = [['start' => '15:00', 'end' => '19:00', 'rate' => 'time_and_half'], ['start' => '07:30', 'end' => '08:00', 'rate' => 'normal']];
        foreach ([0, 1] as $weekday) {
            clockedPairs($employee, $date($weekday), [[$at($weekday, '07:30'), $at($weekday, '12:00')], [$at($weekday, '12:30'), $at($weekday, '19:00')]]);
            timeEditSession($this->payBandJobOrderItemTask, $operator, $at($weekday, '09:00'), $at($weekday, '10:00'), 10, ['employee_id' => $employee->id, 'hours' => 1, 'band_code' => '0']);
            $overtime = $setOvertime->action($this->production, $employee, $date($weekday), $manager, ['decision' => 'approved', 'compensation' => 'paid', 'slots' => $slots]);
            // 270 minutes planned: 30 + 240, not the 11 h 30 from 07:30 to 19:00
            expect($overtime->approved_minutes)->toBe(270)
                ->and($overtime->planned_start->equalTo($at($weekday, '07:30')))->toBeTrue()
                ->and($overtime->planned_end->equalTo($at($weekday, '19:00')))->toBeTrue()
                ->and(array_column($overtime->slots, 'rate'))->toBe(['normal', 'time_and_half']);
        }

        // each day 11 h paid: 16:00-19:00 = 3 h at round(1.5 x 12.71, 2) = 19.07 -> 57.21 (15:00-16:00 is in the shift, so normal);
        // 8 h at band 0: 07:30-08:00, 08:00-12:00, 12:30-16:00 -> 8 x 12.71 = 101.68; 158.89 a day
        $days = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDays(1), $operator->id)[0]['days'])->keyBy('date');
        foreach ([0, 1] as $weekday) {
            expect($days[$date($weekday)]['working_hours'])->toBe(8.0)
                ->and($days[$date($weekday)]['working_amount'])->toBe(101.68)
                ->and($days[$date($weekday)]['weekend_overtime_hours'])->toBe(3.0)
                ->and($days[$date($weekday)]['weekend_overtime_amount'])->toBe(57.21)
                ->and($days[$date($weekday)]['total'])->toBe(158.89);
        }

        // Monday was paid as clocked, Tuesday inside the shift only: both pricing paths
        expect(\App\Models\Production\ManufactureArtisanDay::where('employee_id', $employee->id)->where('date', $date(0))->value('paid_seconds'))->toBeNull()
            ->and(\App\Models\Production\ManufactureArtisanDay::where('employee_id', $employee->id)->where('date', $date(1))->value('paid_seconds'))->toBe(39600);

        // a weekday with only a 16:00-19:00 slot at 1.5 x: the unplanned half hour before the shift is approved but paid as normal,
        // 3 h at 1.5 x and 8 h at band 0 as before, 158.89
        $setOvertime->action($this->production, $employee, $date(1), $manager, ['decision' => 'approved', 'compensation' => 'paid', 'slots' => [['start' => '16:00', 'end' => '19:00', 'rate' => 'time_and_half']]]);
        $tuesday = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDays(1), $operator->id)[0]['days'])->keyBy('date')[$date(1)];
        expect($tuesday['weekend_overtime_hours'])->toBe(3.0)
            ->and($tuesday['working_hours'])->toBe(8.0)
            ->and($tuesday['total'])->toBe(158.89);

        // decisions saved before slots (planned times, slots null) price as they always did: a weekday all at the normal rate,
        // Wednesday 11 h x 12.71 = 139.81; a Saturday at 1.5 x, in 07:00-12:00 on an 08:00-16:00 shift: the hour before the
        // shift at 19.07 and 4 h at band 0 = 50.84, 69.91
        clockedPairs($employee, $date(2), [[$at(2, '07:30'), $at(2, '12:00')], [$at(2, '12:30'), $at(2, '19:00')]]);
        clockedPairs($employee, $date(5), [[$at(5, '07:00'), $at(5, '12:00')]]);
        foreach ([2 => ['07:30', '19:00'], 5 => ['07:00', '12:00']] as $weekday => [$from, $to]) {
            timeEditSession($this->payBandJobOrderItemTask, $operator, $at($weekday, '09:00'), $at($weekday, '10:00'), 10, ['employee_id' => $employee->id, 'hours' => 1, 'band_code' => '0']);
            $setOvertime->action($this->production, $employee, $date($weekday), $manager, ['decision' => 'approved', 'compensation' => 'paid', 'planned_start' => $from, 'planned_end' => $to])
                ->forceFill(['slots' => null])->saveQuietly();
        }
        $legacy = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDays(6), $operator->id)[0]['days'])->keyBy('date');
        expect($legacy[$date(2)]['weekend_overtime_hours'])->toBe(0.0)
            ->and($legacy[$date(2)]['total'])->toBe(139.81)
            ->and($legacy[$date(5)]['weekend_overtime_hours'])->toBe(1.0)
            ->and($legacy[$date(5)]['working_hours'])->toBe(4.0)
            ->and($legacy[$date(5)]['total'])->toBe(69.91);

        // the same times all at the normal rate: 11 h x 12.71 = 139.81, nothing at 1.5 x
        $setOvertime->action($this->production, $employee, $date(1), $manager, ['decision' => 'approved', 'compensation' => 'paid', 'slots' => array_map(fn (array $slot) => ['rate' => 'normal'] + $slot, $slots)]);
        $tuesday = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDays(1), $operator->id)[0]['days'])->keyBy('date')[$date(1)];
        expect($tuesday['working_hours'])->toBe(11.0)
            ->and($tuesday['weekend_overtime_hours'])->toBe(0.0)
            ->and($tuesday['total'])->toBe(139.81);

        get(route('grp.org.productions.show.artisans.daily_hours', [$this->organisation->slug, $this->production->slug, 'from' => $date(0), 'to' => $date(0)]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->firstWhere('employee_id', $employee->id)['overtime']['slots'] == [
                ['start' => '07:30', 'end' => '08:00', 'rate' => 'normal'],
                ['start' => '15:00', 'end' => '19:00', 'rate' => 'time_and_half'],
            ]));

        expect(fn () => $setOvertime->action($this->production, $employee, $date(0), $manager, ['decision' => 'approved', 'compensation' => 'paid', 'slots' => [['start' => '07:00', 'end' => '09:00', 'rate' => 'normal'], ['start' => '08:30', 'end' => '10:00', 'rate' => 'normal']]]))
            ->toThrow(ValidationException::class);
        // several times never run past midnight (00:00-02:00 would land on the morning of the day), and none is empty
        expect(fn () => $setOvertime->action($this->production, $employee, $date(0), $manager, ['decision' => 'approved', 'compensation' => 'paid', 'slots' => [['start' => '22:00', 'end' => '00:00', 'rate' => 'normal'], ['start' => '00:00', 'end' => '02:00', 'rate' => 'time_and_half']]]))
            ->toThrow(ValidationException::class)
            ->and(fn () => $setOvertime->action($this->production, $employee, $date(0), $manager, ['decision' => 'approved', 'compensation' => 'paid', 'slots' => [['start' => '17:00', 'end' => '17:00', 'rate' => 'time_and_half']]]))
            ->toThrow(ValidationException::class);

        // answering several days at once with no times keeps each day's own times and rates
        post(route('grp.org.productions.show.artisans.daily_hours.overtime', [$this->organisation->slug, $this->production->slug]), [
            'days'         => [['employee_id' => $employee->id, 'date' => $date(0)], ['employee_id' => $employee->id, 'date' => $date(1)]],
            'decision'     => 'approved',
            'compensation' => 'paid',
        ])->assertSessionHasNoErrors();
        $kept = \App\Models\Production\ManufactureOvertime::where('employee_id', $employee->id)->whereIn('date', [$date(0), $date(1)])->orderBy('date')->get();
        expect(array_column($kept[0]->slots, 'rate'))->toBe(['normal', 'time_and_half'])
            ->and(array_column($kept[1]->slots, 'rate'))->toBe(['normal', 'normal']);
    });

    /**
     * Two artefacts of one family on a step with targets of 100 and 108 per hour, and a job on the first one.
     * With this file's multipliers a target of 100 calculates band 1 at 102.28, band 2 at 110.15 and band 3 at 118.02.
     *
     * @return array{0: Artefact, 1: Artefact, 2: ManufactureTask, 3: \App\Models\Production\JobOrderItemTask}
     */
    function makeTierStep(\App\Models\Production\Production $production): array
    {
        $task = ManufactureTask::where('production_id', $production->id)->where('code', 'TIERT1')->first()
            ?? \App\Actions\Production\ManufactureTask\StoreManufactureTask::make()->action($production, [
                'code'                            => 'TIERT1',
                'name'                            => 'Tier task',
                'task_materials_cost'             => 1,
                'task_energy_cost'                => 1,
                'task_other_cost'                 => 1,
                'task_work_cost'                  => 1,
                'task_lower_target'               => 1,
                'task_upper_target'               => 1,
                'operative_reward_terms'          => ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT,
                'operative_reward_allowance_type' => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY,
                'operative_reward_amount'         => 1,
            ]);
        $task->update(['standard_rate' => null, 'is_piece_rate' => true]);

        $department = \App\Models\Production\ArtefactDepartment::where('production_id', $production->id)->where('code', 'TIERDEP')->first()
            ?? StoreArtefactDepartment::make()->action($production, ['code' => 'TIERDEP', 'name' => 'Tier department']);
        $family = \App\Models\Production\ArtefactFamily::where('production_id', $production->id)->where('code', 'TIERFAM')->first()
            ?? \App\Actions\Production\ArtefactFamily\StoreArtefactFamily::make()->action($department, ['code' => 'TIERFAM', 'name' => 'Tier family']);

        $artefacts = [];
        foreach (['TIERA1' => 100, 'TIERA2' => 108] as $code => $target) {
            $artefact = Artefact::where('production_id', $production->id)->where('code', $code)->first()
                ?? StoreArtefact::make()->action($production, [
                    'state'                  => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
                    'code'                   => $code,
                    'name'                   => $code,
                    'artefact_department_id' => $department->id,
                    'artefact_family_id'     => $family->id,
                ]);
            $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => $target]]);
            $artefacts[] = $artefact;
        }

        \App\Models\Production\ManufactureStepTier::where('manufacture_task_id', $task->id)->delete();
        \App\Models\Production\ArtefactStepTarget::where('manufacture_task_id', $task->id)->delete();

        $jobOrder     = StoreJobOrder::make()->action($production, []);
        $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefacts[0]->id, 'quantity' => 1000]);
        ConfirmJobOrder::make()->action($jobOrder);

        return [$artefacts[0], $artefacts[1], $task, $jobOrderItem->tasks()->where('manufacture_task_id', $task->id)->first()];
    }

    test('edited tiers pick the band: the artefact\'s over the family\'s over the calculated ones, and reset goes back', function () {
        [$artefact, , $task, $jobOrderItemTask] = makeTierStep($this->production);
        $session = makePayBandSession($jobOrderItemTask, 112, 1);
        $setTiers = fn (string $applyTo, ?array $thresholds) => \App\Actions\Production\Artefact\SetManufactureStepTiers::make()
            ->action($artefact, $task, ['apply_to' => $applyTo, 'thresholds' => $thresholds]);
        $band = fn () => \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session->refresh())->band_code;

        expect($band())->toBe('2')
            ->and($session->tier_thresholds)->toBeNull();

        $setTiers('family', ['1' => 109, '2' => 114, '3' => 124]);
        expect($session->refresh()->band_code)->toBe('1')
            ->and((float) $session->hourly_rate)->toBe(13.0)
            ->and($session->tier_thresholds['source'])->toBe('family');

        $setTiers('artefact', ['1' => 105, '2' => 110, '3' => 125]);
        expect($session->refresh()->band_code)->toBe('2')
            ->and((float) $session->pay)->toBe(14.0)
            ->and($session->tier_thresholds)->toEqual(['source' => 'artefact', 'thresholds' => [1 => 105, 2 => 110, 3 => 125]]);

        $setTiers('artefact', null);
        expect($band())->toBe('1');

        $setTiers('family', null);
        expect($band())->toBe('2')
            ->and($session->refresh()->tier_thresholds)->toBeNull();

        $history = \App\Models\Production\ManufactureStepTier::where('manufacture_task_id', $task->id)->orderBy('id')->get();
        expect($history)->toHaveCount(4)
            ->and($history[2]->previous_thresholds)->toEqual([1 => 105, 2 => 110, 3 => 125])
            ->and($history[2]->thresholds)->toBeNull()
            ->and($history[0]->user_id)->toBe(auth()->id());
    });

    test('edited tiers stop counting once the target is raised past them, so work below the target stays band 0', function () {
        [$artefact, , $task, $jobOrderItemTask] = makeTierStep($this->production);
        $session = makePayBandSession($jobOrderItemTask, 112, 1);
        \App\Actions\Production\Artefact\SetManufactureStepTiers::make()->action($artefact, $task, ['apply_to' => 'artefact', 'thresholds' => ['1' => 105, '2' => 110, '3' => 125]]);
        expect($session->refresh()->band_code)->toBe('2');

        \App\Actions\Production\Artefact\SetArtefactStepTarget::run($artefact, $task->id, 120);

        expect(\App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session->refresh())->band_code)->toBe('0')
            ->and($session->tier_thresholds)->toBeNull();

        $step = collect(\App\Actions\Production\Artefact\UI\GetArtefactManufactureTasks::run($artefact->refresh())['recipe'])->firstWhere('id', $task->id);
        expect($step['tiers']['source'])->toBeNull()
            ->and($step['tiers']['artefact'])->toEqual([1 => 105, 2 => 110, 3 => 125])
            ->and(collect($step['targets'])->firstWhere('code', '1')['is_edited'])->toBeFalse();
    });

    test('edited tiers apply from today: a session from an earlier day keeps the calculated ones, even worked out again', function () {
        [$artefact, , $task, $jobOrderItemTask] = makeTierStep($this->production);
        $session = makePayBandSession($jobOrderItemTask, 112, 1);
        $session->update(['started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addHour()]);
        $session = \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session);
        expect($session->band_code)->toBe('2');

        \App\Actions\Production\Artefact\SetManufactureStepTiers::make()->action($artefact, $task, ['apply_to' => 'artefact', 'thresholds' => ['1' => 105, '2' => 115, '3' => 125]]);

        expect($session->refresh()->band_code)->toBe('2')
            ->and(\App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session)->band_code)->toBe('2')
            ->and($session->tier_thresholds)->toBeNull();
    });

    test('edited tiers must go up from the target, and a family\'s from the highest target of its artefacts', function () {
        [$artefact, , $task] = makeTierStep($this->production);
        $tiersRoute = route('grp.models.artefact.manufacture-task.tiers', [$artefact->id, $task->id]);

        post($tiersRoute, ['apply_to' => 'artefact', 'thresholds' => ['1' => 105, '2' => 104, '3' => 125]])->assertSessionHasErrors('thresholds');
        post($tiersRoute, ['apply_to' => 'artefact', 'thresholds' => ['1' => 100, '2' => 110, '3' => 120]])->assertSessionHasErrors('thresholds');
        post($tiersRoute, ['apply_to' => 'artefact', 'thresholds' => ['1' => 105, '2' => 110]])->assertSessionHasErrors('thresholds');
        post($tiersRoute, ['apply_to' => 'family', 'thresholds' => ['1' => 105, '2' => 115, '3' => 125]])->assertSessionHasErrors('thresholds');
        expect(\App\Models\Production\ManufactureStepTier::where('manufacture_task_id', $task->id)->exists())->toBeFalse();

        post($tiersRoute, ['apply_to' => 'artefact', 'thresholds' => ['1' => 105, '2' => 115, '3' => 125]])->assertSessionHasNoErrors();
        post($tiersRoute, ['apply_to' => 'family', 'thresholds' => ['1' => 109, '2' => 115, '3' => 125]])->assertSessionHasNoErrors();
        expect(\App\Models\Production\ManufactureStepTier::where('manufacture_task_id', $task->id)->count())->toBe(2);

        $step = collect(\App\Actions\Production\Artefact\UI\GetArtefactManufactureTasks::run($artefact)['recipe'])->firstWhere('id', $task->id);
        expect($step['tiers']['source'])->toBe('artefact')
            ->and(collect($step['targets'])->firstWhere('code', '3'))->toMatchArray(['units_per_hour' => 125.0, 'calculated_units_per_hour' => 118.0, 'is_edited' => true]);
    });

    test('the floor tablet band ladder shows the edited tiers of the step being worked', function () {
        [$artefact, , $task, $jobOrderItemTask] = makeTierStep($this->production);
        \App\Actions\Production\Artefact\SetManufactureStepTiers::make()->action($artefact, $task, ['apply_to' => 'family', 'thresholds' => ['1' => 109, '2' => 115, '3' => 125]]);
        $this->production->update(['settings' => array_merge($this->production->settings ?? [], ['show_pay_bands_to_artisans' => true])]);

        \App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession::make()->action(auth()->user(), $jobOrderItemTask);

        get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('open_session.band_feedback.bands.0.target_units_per_hour', 109)
                ->where('open_session.band_feedback.bands.1.target_units_per_hour', 115)
                ->where('open_session.band_feedback.bands.2.target_units_per_hour', 125));

        ManufactureTaskSession::where('user_id', auth()->id())->where('state', ManufactureTaskSessionStateEnum::OPEN)->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);
    });

    test('a task used twice in a recipe has edited tiers per step label, so Bomb tiers never pay the Tray step (HELP-4837)', function () {
        [$artefact, , $task] = makeTierStep($this->production);
        \App\Actions\Production\Artefact\SetArtefactsRecipe::make()->action($this->production, ['artefacts' => [$artefact->id], 'steps' => [
            ['manufacture_task_id' => $task->id, 'label' => 'Bomb', 'position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 100, 'waits_for' => []],
            ['manufacture_task_id' => $task->id, 'label' => 'Tray', 'position' => 2, 'units_per_artefact' => 1, 'standard_rate' => 20, 'waits_for' => []],
        ]]);
        $jobOrder     = StoreJobOrder::make()->action($this->production, []);
        $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 1000]);
        ConfirmJobOrder::make()->action($jobOrder);
        $bombSession = makePayBandSession($jobOrderItem->tasks()->where('label', 'Bomb')->first(), 112, 1);
        $traySession = makePayBandSession($jobOrderItem->tasks()->where('label', 'Tray')->first(), 23, 1);

        post(route('grp.models.artefact.manufacture-task.tiers', [$artefact->id, $task->id]), ['apply_to' => 'family', 'label' => 'bomb', 'thresholds' => ['1' => 105, '2' => 110, '3' => 125]])
            ->assertSessionHasNoErrors();

        expect($bombSession->refresh()->band_code)->toBe('2')
            ->and($bombSession->tier_thresholds['source'])->toBe('family')
            ->and(\App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($traySession->refresh())->tier_thresholds)->toBeNull()
            ->and(\App\Models\Production\ManufactureStepTier::where('manufacture_task_id', $task->id)->latest('id')->first()->label)->toBe('bomb');

        $recipe = collect(\App\Actions\Production\Artefact\UI\GetArtefactManufactureTasks::run($artefact->refresh())['recipe'])->keyBy('label');
        expect($recipe['Bomb']['tiers']['source'])->toBe('family')
            ->and($recipe['Tray']['tiers']['family'])->toBeNull();
    });

    test('development on no job order is started on the tablet by artisans it is switched on for, with a reason, and paid at the Development rate (HELP-4648)', function () {
        $this->travelTo(now()->addYears(7)->startOfWeek()->addDays(2)->setTime(9, 0));
        \App\Models\HumanResources\Employee::enableAuditing();
        $employee = dayPlanOperator($this->organisation);
        $operator = stepTestSecondOperator($this->group);
        \Illuminate\Support\Facades\DB::table('user_has_models')->insert(['group_id' => $this->organisation->group_id, 'organisation_id' => $this->organisation->id, 'user_id' => $operator->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'status' => true]);
        $start   = fn (array $data = ['reason' => 'CAHM order']) => \App\Actions\Production\ManufactureTaskSession\StartManufactureNonProductiveSession::make()->action($operator, $this->production, ['activity_type' => 'development'] + $data);
        $switch  = fn (array $data) => \App\Actions\Production\Artisan\SetArtisanDevelopmentOnTablet::make()->action($this->production, $employee->refresh(), $data);
        $manager = auth()->user();
        $offered = function () use ($operator, $manager) {
            actingAs($operator);
            $activities = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->inertiaProps('non_productive.activities'));
            actingAs($manager);

            return $activities;
        };

        // hidden and refused until the production manager switches it on
        expect($offered()->pluck('value'))->not->toContain('development')
            ->and($start)->toThrow(\Illuminate\Validation\ValidationException::class, 'Development is not switched on for you');

        $today = \App\Models\HumanResources\Employee::developmentDay($this->organisation);
        expect(fn () => $switch(['development_on_tablet' => true, 'development_on_tablet_until' => \Illuminate\Support\Carbon::parse($today)->subDay()->toDateString()]))->toThrow(\Illuminate\Validation\ValidationException::class, 'The last day cannot be in the past');
        $switch(['development_on_tablet' => true, 'development_on_tablet_until' => $today]);
        expect($offered()->firstWhere('value', 'development')['needs_reason'])->toBeTrue()
            ->and(fn () => $start([]))->toThrow(\Illuminate\Validation\ValidationException::class, 'Say what the development work is for');

        $session = $start(['reason' => 'CAHM order', 'job_order_id' => null]);
        expect($session->job_order_id)->toBeNull()
            ->and($session->job_order_item_task_id)->toBeNull()
            ->and($session->employee_id)->toBe($employee->id)
            ->and($session->activityLabel())->toBe('Development · CAHM order');

        $this->travel(2)->hours();
        $session = \App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession::make()->action($session, [])->refresh();

        // 2 h x 13.30 = 26.60; over band 0: 2 h x (13.30 - 12.71) = 1.18
        expect($session->activity_type->value)->toBe('development')
            ->and($session->non_productive_reason)->toBe('CAHM order')
            ->and($session->band_code)->toBe('D')
            ->and((float) $session->hours)->toBe(2.0)
            ->and((float) $session->pay)->toBe(26.6)
            ->and((float) $session->bonus)->toBe(1.18);

        // the day after its last day the button hides again by itself
        $this->travel(1)->days();
        expect($employee->refresh()->canStartDevelopment())->toBeFalse()
            ->and($offered()->pluck('value'))->not->toContain('development')
            ->and($start)->toThrow(\Illuminate\Validation\ValidationException::class, 'Development is not switched on for you');

        $expired = collect(get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->toDateString(), 'to' => now()->toDateString()]))->inertiaProps('development_time.artisans'))->firstWhere('id', $employee->id);
        expect($expired['on_tablet'])->toBeFalse()->and($expired['until'])->toBeNull();

        // only the production manager switches it, over the route the dialog uses; no last day: on until switched off
        $switchRoute = route('grp.models.production.artisan.development_on_tablet.update', [$this->production->id, $employee->id]);
        $accountant  = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $accountant->givePermissionTo(["accounting.{$this->production->organisation_id}.view", "accounting.{$this->production->organisation_id}.edit"]);
        actingAs($accountant);
        $this->patch($switchRoute, ['development_on_tablet' => true])->assertForbidden();
        actingAs($manager);
        expect($employee->refresh()->canStartDevelopment())->toBeFalse();
        $this->patch($switchRoute, ['development_on_tablet' => true, 'development_on_tablet_until' => null])->assertRedirect();
        expect($employee->refresh()->canStartDevelopment())->toBeTrue()->and($employee->development_on_tablet_until)->toBeNull();

        $developmentBand = \App\Models\Production\ManufacturePayBand::where('production_id', $this->production->id)->where('code', 'D');
        $developmentBand->update(['effective_to' => now()->subDay()]);
        expect($start)->toThrow(\Illuminate\Validation\ValidationException::class, 'This production has no Development rate')
            ->and($offered()->pluck('value'))->not->toContain('development');
        $developmentBand->update(['effective_to' => null]);

        $this->travel(1)->minutes();
        $switch(['development_on_tablet' => false]);
        expect($employee->refresh()->canStartDevelopment())->toBeFalse();

        $date = now()->toDateString();
        $page = get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => $date, 'to' => $date]));
        $row  = collect($page->inertiaProps('development_time.artisans'))->firstWhere('id', $employee->id);
        $log  = collect($page->inertiaProps('development_time.history'))->where('artisan', $employee->contact_name)->values();
        expect($row['on_tablet'])->toBeFalse()
            ->and($row['switch_route']['name'])->toBe('grp.models.production.artisan.development_on_tablet.update')
            ->and($log->pluck('on')->all())->toBe([false, true, true])
            ->and($log[2]['until'])->toBe($today)
            ->and($log[0]['by'])->toBe($manager->contact_name ?: $manager->username);
        \App\Models\HumanResources\Employee::disableAuditing();
    });

    test('development time added outside the shift is warned about where pay is limited to the shift (HELP-4648)', function () {
        $monday   = now()->addYears(8)->addWeeks(rand(1, 40))->startOfWeek();
        $timezone = $this->organisation->timezone?->name ?? config('app.timezone');
        $at       = fn (string $time) => \Illuminate\Support\Carbon::parse($monday->toDateString().' '.$time, $timezone)->utc();
        $this->travelTo($monday->copy()->addDays(3)->setTime(20, 0));
        $employee   = employeeOnDayShift($this->organisation);
        $worker     = stepTestSecondOperator($this->group);
        $supervisor = stepTestSecondOperator($this->group);
        \Illuminate\Support\Facades\DB::table('user_has_models')->insert(['group_id' => $this->organisation->group_id, 'organisation_id' => $this->organisation->id, 'user_id' => $worker->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'status' => true]);
        \App\Actions\Production\ManufactureArtisanDay\SetManufacturePaidTimeRule::make()->action($this->production, $this->guest->getUser(), ['inside_shift_only' => true, 'rounding_minutes' => 5, 'effective_from' => $monday->toDateString()]);
        // shift 08:00-16:00, clocked 06:30-16:00: the hour and a half before the shift is not paid
        clockedPairs($employee, $monday->toDateString(), [[$at('06:30'), $at('16:00')]]);
        $add = fn (string $from, string $to, array $extra = []) => \App\Actions\Production\ManufactureTaskSession\AddManufactureDevelopmentTime::make()->action($this->production, [
            'employee_id' => $employee->id,
            'started_at'  => $at($from)->toIso8601String(),
            'ended_at'    => $at($to)->toIso8601String(),
            'note'        => 'CAHM order',
        ] + $extra, $supervisor);

        expect(fn () => $add('06:30', '07:30'))->toThrow(\Illuminate\Validation\ValidationException::class, 'shift of 08:00 to 16:00');
        expect($add('09:00', '11:00')->band_code)->toBe('D')
            ->and($add('06:30', '07:30', ['not_paid_confirmed' => true])->band_code)->toBe('D');

        // 8 h paid inside the shift x 12.71 = 101.68; only the 2 h of development inside the shift are paid: 2 x 0.59 = 1.18
        $row = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production->refresh(), $monday, $monday->copy()->addDay()))->firstWhere('user_id', $worker->id);
        expect($row['working_hours'])->toBe(8.0)
            ->and($row['band_d_hours'])->toBe(2.0)
            ->and($row['total'])->toBe(102.86);
    });

    test('a supervisor adds development time kept on paper, and clocked time paid as not on tablet becomes Development (HELP-4648)', function () {
        $monday = now()->addYears(7)->addWeeks(rand(1, 40))->startOfWeek();
        $this->travelTo($monday->copy()->addDays(3)->setTime(20, 0));
        $employee   = employeeOnDayShift($this->organisation);
        $worker     = stepTestSecondOperator($this->group);
        $supervisor = stepTestSecondOperator($this->group);
        \Illuminate\Support\Facades\DB::table('user_has_models')->insert(['group_id' => $this->organisation->group_id, 'organisation_id' => $this->organisation->id, 'user_id' => $worker->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'status' => true]);
        $date = $monday->toDateString();
        clockedTimesheet($employee, $date, 480, 30);
        $add  = fn (string $from, string $to, array $extra = [], $editor = null) => \App\Actions\Production\ManufactureTaskSession\AddManufactureDevelopmentTime::make()->action($this->production, [
            'employee_id' => $employee->id,
            'started_at'  => "$date $from",
            'ended_at'    => "$date $to",
            'note'        => 'CAHM order, from the paper record',
        ] + $extra, $editor ?? $supervisor);

        $session = $add('09:00', '12:00')->refresh();

        // 3 h x 13.30 = 39.90
        expect($session->activity_type->value)->toBe('development')
            ->and($session->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
            ->and($session->user_id)->toBe($worker->id)
            ->and($session->employee_id)->toBe($employee->id)
            ->and($session->job_order_item_task_id)->toBeNull()
            ->and($session->band_code)->toBe('D')
            ->and((float) $session->hours)->toBe(3.0)
            ->and((float) $session->pay)->toBe(39.9)
            ->and($session->time_edited_by)->toBe($supervisor->id)
            ->and($session->time_edit_note)->toBe('CAHM order, from the paper record');

        // 8 h clocked x 12.71 = 101.68; the 3 h of development add 3 x 0.59 = 1.77; the other 5 h stay not on tablet at band 0
        $row = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production, $monday, $monday->copy()->addDay()))->firstWhere('user_id', $worker->id);
        expect($row['working_hours'])->toBe(8.0)
            ->and($row['band_0_hours'])->toBe(5.0)
            ->and($row['not_on_tablet_hours'])->toBe(5.0)
            ->and($row['band_d_hours'])->toBe(3.0)
            ->and($row['band_d_amount'])->toBe(1.77)
            ->and($row['total'])->toBe(103.45)
            ->and(collect($row['lines'])->firstWhere('band', 'D')['step'])->toBe('Development · CAHM order, from the paper record');

        expect(fn () => $add('11:00', '13:00'))->toThrow(\Illuminate\Validation\ValidationException::class, 'This overlaps their Development')
            ->and(fn () => $add('13:00', '12:30'))->toThrow(\Illuminate\Validation\ValidationException::class, 'The end must be after the start')
            ->and(fn () => $add('13:00', '14:00', [], $worker))->toThrow(\Illuminate\Validation\ValidationException::class, 'You cannot add time for yourself')
            ->and(fn () => $add('12:00', '18:00'))->toThrow(\Illuminate\Validation\ValidationException::class, 'goes over it, and the time over it is not paid');

        // 3 h + 6 h on the tablet against 8 h clocked: saved once confirmed, and the hour over the clocked time is not paid
        $add('12:00', '18:00', ['not_paid_confirmed' => true]);
        $row = collect(\App\Actions\Production\ManufactureTaskSession\GetManufacturePayroll::run($this->production, $monday, $monday->copy()->addDay()))->firstWhere('user_id', $worker->id);
        expect($row['working_hours'])->toBe(8.0)
            ->and($row['band_d_hours'])->toBe(8.0)
            ->and($row['tablet_over_clocked_hours'])->toBe(1.0)
            ->and($row['total'])->toBe(106.4);

        // a day of last week is locked for payroll: only with a reason, and recorded for the next pay run
        $accountant = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $accountant->givePermissionTo(["accounting.{$this->production->organisation_id}.view", "accounting.{$this->production->organisation_id}.edit"]);
        $lastWeek = ['employee_id' => $employee->id, 'started_at' => $monday->copy()->subWeek()->setTime(9, 0), 'ended_at' => $monday->copy()->subWeek()->setTime(11, 0), 'note' => 'CAHM order', 'not_paid_confirmed' => true];
        $addLate  = fn (array $extra, $editor) => \App\Actions\Production\ManufactureTaskSession\AddManufactureDevelopmentTime::make()->action($this->production, $lastWeek + $extra, $editor);
        expect(fn () => $addLate([], $accountant))->toThrow(\Illuminate\Validation\ValidationException::class, 'Give the reason');
        $late       = $addLate(['lock_reason' => 'Paper record handed in late'], $accountant);
        $adjustment = \App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureTaskSession')->where('model_id', $late->id)->sole();
        expect($adjustment->change)->toBe('development_time')
            ->and($adjustment->user_id)->toBe($worker->id)
            ->and($adjustment->reason)->toBe('Paper record handed in late')
            ->and($adjustment->after['band_code'])->toBe('D');

        get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => $date, 'to' => $date]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('development_time.route.name', 'grp.models.production.development_time.store')
                ->where('development_time.artisans', fn ($artisans) => collect($artisans)->contains('id', $employee->id)));
    });

    test('a supervisor adds a session the artisan did not record on the tablet, within what is left on the step (INI-738)', function () {
        $monday = now()->addYears(7)->addWeeks(rand(1, 40))->startOfWeek();
        $this->travelTo($monday->copy()->addDays(3)->setTime(20, 0));
        $employee   = employeeOnDayShift($this->organisation);
        $worker     = stepTestSecondOperator($this->group);
        $supervisor = stepTestSecondOperator($this->group);
        \Illuminate\Support\Facades\DB::table('user_has_models')->insert(['group_id' => $this->organisation->group_id, 'organisation_id' => $this->organisation->id, 'user_id' => $worker->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'status' => true]);
        $date    = $monday->toDateString();
        $tuesday = $monday->copy()->addDay()->toDateString();
        clockedTimesheet($employee, $date, 480, 30);
        clockedTimesheet($employee, $tuesday, 480, 30);

        $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 20]);
        ConfirmJobOrder::make()->action($jobOrder);
        $task = $item->tasks()->first();

        $add = fn (string $from, string $to, float $made, array $extra = [], $editor = null, ?string $day = null) => \App\Actions\Production\ManufactureTaskSession\AddMissedManufactureTaskSession::make()->action($this->production, [
            'employee_id'            => $employee->id,
            'job_order_item_task_id' => $task->id,
            'started_at'             => ($day ?? $date)." $from",
            'ended_at'               => ($day ?? $date)." $to",
            'quantity_made'          => $made,
        ] + $extra, $editor ?? $supervisor);

        $session = $add('09:00', '11:00', 15, ['note' => 'Forgot the tablet'])->refresh();
        // 15 in 2 h is under the target, so band 0: 2 h x 12.71 = 25.42
        expect($session->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
            ->and($session->user_id)->toBe($worker->id)
            ->and($session->job_order_item_task_id)->toBe($task->id)
            ->and((float) $session->quantity_made)->toBe(15.0)
            ->and((float) $session->hours)->toBe(2.0)
            ->and($session->band_code)->toBe('0')
            ->and((float) $session->pay)->toBe(25.42)
            ->and($session->time_edit_reason->value)->toBe('forgot_to_start')
            ->and($session->time_edited_by)->toBe($supervisor->id)
            ->and($session->time_edit_note)->toBe('Forgot the tablet')
            ->and((float) $task->refresh()->quantity_made)->toBe(15.0)
            ->and($task->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS);

        // the same work recorded on the tablet the next day pays the same
        $this->travelTo(\Illuminate\Support\Carbon::parse("$tuesday 09:00"));
        $onTablet = StartManufactureTaskSession::make()->action($worker, $task);
        $this->travelTo(\Illuminate\Support\Carbon::parse("$tuesday 11:00"));
        expect(fn () => $add('06:00', '07:00', 1))->toThrow(ValidationException::class, 'Someone is working on this step on the tablet now');
        $onTablet = CloseManufactureTaskSession::make()->action($onTablet, ['quantity_made' => 4])->refresh();
        $this->travelTo($monday->copy()->addDays(3)->setTime(20, 0));
        expect($onTablet->band_code)->toBe('0')
            ->and((float) $onTablet->pay)->toBe(25.42);

        expect(fn () => $add('12:00', '13:00', 2))->toThrow(ValidationException::class, 'Only 1 left on')
            ->and(fn () => $add('10:00', '12:00', 1))->toThrow(ValidationException::class, 'This overlaps their')
            ->and(fn () => $add('13:00', '12:00', 1))->toThrow(ValidationException::class, 'The end must be after the start')
            ->and(fn () => $add('12:00', '13:00', 1, [], $worker))->toThrow(ValidationException::class, 'You cannot add a session for yourself')
            // 2 h on the tablet already against 8 h clocked: 7 h more goes over it
            ->and(fn () => $add('12:00', '19:00', 1))->toThrow(ValidationException::class, 'goes over it, and the time over it is not paid');

        $add('12:00', '13:00', 1);
        expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
            ->and(fn () => $add('14:00', '15:00', 1))->toThrow(ValidationException::class, 'is already finished, raise the job quantity first');

        // a week locked for payroll: only the accountant, with a reason, and recorded as an adjustment
        $accountant = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $accountant->givePermissionTo(["accounting.{$this->production->organisation_id}.view", "accounting.{$this->production->organisation_id}.edit"]);
        $item->update(['quantity' => 30]);
        $task->setRequiredQuantity(30);
        \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($task->refresh());
        $lastWeek = $monday->copy()->subWeek()->toDateString();
        expect(fn () => $add('09:00', '10:00', 3, ['not_paid_confirmed' => true], $supervisor, $lastWeek))->toThrow(ValidationException::class, 'locked for payroll')
            ->and(fn () => $add('09:00', '10:00', 3, ['not_paid_confirmed' => true], $accountant, $lastWeek))->toThrow(ValidationException::class, 'Give the reason');
        $late       = $add('09:00', '10:00', 3, ['not_paid_confirmed' => true, 'lock_reason' => 'Paper record handed in late'], $accountant, $lastWeek);
        $adjustment = \App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureTaskSession')->where('model_id', $late->id)->sole();
        expect($adjustment->change)->toBe('missed_session')
            ->and($adjustment->user_id)->toBe($worker->id)
            ->and($adjustment->reason)->toBe('Paper record handed in late')
            ->and($adjustment->after['band_code'])->toBe('0');

        get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => $date, 'to' => $date]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('missed_session.route.name', 'grp.models.production.missed_session.store')
                ->where('missed_session.artisans', fn ($artisans) => collect($artisans)->contains('id', $employee->id)));
    });

    test('a supervisor\'s assistant previews and adds a missed session only when enrolled and allowed (INI-738)', function () {
        $monday = now()->addYears(7)->addWeeks(rand(1, 40))->startOfWeek();
        $this->travelTo($monday->copy()->addDays(3)->setTime(20, 0));
        $employee   = employeeOnDayShift($this->organisation);
        $worker     = stepTestSecondOperator($this->group);
        $supervisor = stepTestSecondOperator($this->group);
        \Illuminate\Support\Facades\DB::table('user_has_models')->insert(['group_id' => $this->organisation->group_id, 'organisation_id' => $this->organisation->id, 'user_id' => $worker->id, 'model_type' => 'Employee', 'model_id' => $employee->id, 'status' => true]);
        $date = $monday->toDateString();
        clockedTimesheet($employee, $date, 480, 30);

        $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 20]);
        ConfirmJobOrder::make()->action($jobOrder);
        $task = $item->tasks()->first();

        $tool    = fn (array $arguments) => \App\Mcp\Servers\AikuServer::actingAs($supervisor->fresh())->tool(\App\Mcp\Tools\ProductionMissedSessionTool::class, ['production' => $this->production->slug, ...$arguments]);
        $session = ['artisan' => $employee->contact_name, 'step_id' => $task->id, 'started_at' => "$date 09:00", 'ended_at' => "$date 11:00", 'quantity_made' => 15];

        $supervisor->update(['can_use_mcp' => true, 'can_use_mcp_production' => false]);
        $tool([])->assertHasErrors(['not enabled for this user']);
        $supervisor->update(['can_use_mcp_production' => true]);
        $outsider = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->production->group, array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();
        $outsider->update(['can_use_mcp' => true, 'can_use_mcp_production' => true]);
        \App\Mcp\Servers\AikuServer::actingAs($outsider)->tool(\App\Mcp\Tools\ProductionMissedSessionTool::class, ['production' => $this->production->slug])->assertHasErrors(['production']);

        $tool([])->assertOk()->assertSee(['"id":'.$task->id, '"quantity_left":20']);

        $tool($session)->assertOk()->assertSee(['"saved":false', '"hours":2', '"band":"0"', '"pay":25.42']);
        expect(ManufactureTaskSession::where('job_order_item_task_id', $task->id)->exists())->toBeFalse()
            ->and((float) $task->refresh()->quantity_made)->toBe(0.0);

        $tool(['started_at' => "$date 12:00", 'ended_at' => "$date 21:00"] + $session)->assertHasErrors(['accept: ["not_paid"]']);
        $tool($session + ['confirm' => true])->assertHasErrors(['request text']);
        $tool($session + ['confirm' => true, 'request_text' => 'add 15 for him 9 to 11'])->assertOk()->assertSee(['"session_id":', '"left_on_step":5']);
        expect((float) $task->refresh()->quantity_made)->toBe(15.0)
            ->and(ManufactureTaskSession::where('job_order_item_task_id', $task->id)->sole()->time_edited_by)->toBe($supervisor->id);
    });

});

describe('reward sheet import', function () {
    beforeEach(function () {
        $this->rewardTask = \App\Models\Production\ManufactureTask::where('production_id', $this->production->id)
            ->where('code', 'RWT1')
            ->first();

        if (!$this->rewardTask) {
            $this->rewardTask = \App\Actions\Production\ManufactureTask\StoreManufactureTask::make()->action(
                $this->production,
                [
                    'code'                             => 'RWT1',
                    'name'                             => 'Reward task',
                    'task_materials_cost'               => 1,
                    'task_energy_cost'                  => 1,
                    'task_other_cost'                   => 1,
                    'task_work_cost'                    => 1,
                    'task_lower_target'                 => 1,
                    'task_upper_target'                 => 1,
                    'operative_reward_terms'            => ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT,
                    'operative_reward_allowance_type'   => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY,
                    'operative_reward_amount'           => 1,
                ]
            );
        }

        $this->rewardTask->update(['standard_rate' => null, 'target_override_reason' => null]);

        $this->payBandCountBeforeImport = \App\Models\Production\ManufacturePayBand::where('production_id', $this->production->id)->count();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Product Families');

        $sheet->fromArray(['Family', 'Description', 'Piece Rate (Old)', '0', '1', '2', '3'], null, 'A2');
        $sheet->fromArray(['RWT1', 'Matches the reward task', 0.1, 130, 133, 143, 153], null, 'A3');
        $sheet->fromArray(['ORPHAN1', 'No matching task', 0.2, 65, 66, 71, 76], null, 'A4');
        $sheet->fromArray(['ZEROED', 'Zero piece rate is skipped', 0, 0, 0, 0, 0], null, 'A5');
        $sheet->fromArray(['RWT1', 'Hand typed target 0 override', 0.05, 100, 267, 287, 307], null, 'A6');

        $this->rewardSheetPath = tempnam(sys_get_temp_dir(), 'reward-sheet').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($this->rewardSheetPath);
    });

    afterEach(function () {
        if (isset($this->rewardSheetPath) && file_exists($this->rewardSheetPath)) {
            unlink($this->rewardSheetPath);
        }
    });

    test('dry run changes nothing', function () {
        $this->artisan('manufacture:import-reward-sheet', [
            'production' => $this->production->slug,
            'file'       => $this->rewardSheetPath,
            '--dry-run'  => true,
        ])->assertSuccessful();

        expect($this->rewardTask->refresh()->standard_rate)->toBeNull()
            ->and(\App\Models\Production\ManufacturePayBand::where('production_id', $this->production->id)->count())->toBe($this->payBandCountBeforeImport);
    });

    test('real run sets standard rate, seeds bands, flags override and reports the orphan', function () {
        $this->artisan('manufacture:import-reward-sheet', [
            'production' => $this->production->slug,
            'file'       => $this->rewardSheetPath,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('ORPHAN1');

        expect((float) $this->rewardTask->refresh()->standard_rate)->toBe(round(13.00 / 0.05, 4))
            ->and($this->rewardTask->target_override_reason)->not->toBeNull()
            ->and(\App\Models\Production\ManufacturePayBand::where('production_id', $this->production->id)->where('effective_from', now()->startOfYear())->count())->toBe(7);
    });

    test('without a file only the pay bands are seeded, with the sheet target multipliers', function () {
        \App\Models\Production\ManufacturePayBand::where('production_id', $this->production->id)->where('effective_from', now()->startOfYear())->delete();

        $this->artisan('manufacture:import-reward-sheet', [
            'production' => $this->production->slug,
        ])->assertSuccessful();

        $multipliers = \App\Models\Production\ManufacturePayBand::where('production_id', $this->production->id)
            ->where('effective_from', now()->startOfYear())
            ->pluck('target_multiplier', 'code')
            ->map(fn ($multiplier) => $multiplier === null ? null : (float) $multiplier)
            ->all();

        expect($this->rewardTask->refresh()->standard_rate)->toBeNull()
            ->and($multipliers)->toEqual(['0' => 1.0, '1' => 1.025, '2' => 1.105, '3' => 1.185, 'D' => null, 'DG' => null, 'GURU' => null]);
    });

    test('create-missing with dry-run creates nothing', function () {
        \App\Models\Production\ManufactureTask::where('production_id', $this->production->id)->where('code', 'ORPHAN1')->forceDelete();

        $this->artisan('manufacture:import-reward-sheet', [
            'production'        => $this->production->slug,
            'file'              => $this->rewardSheetPath,
            '--create-missing'  => true,
            '--dry-run'         => true,
        ])->assertSuccessful();

        expect(\App\Models\Production\ManufactureTask::where('production_id', $this->production->id)->where('code', 'ORPHAN1')->exists())->toBeFalse();
    });

    test('create-missing creates the orphan task', function () {
        \App\Models\Production\ManufactureTask::where('production_id', $this->production->id)->where('code', 'ORPHAN1')->forceDelete();

        $this->artisan('manufacture:import-reward-sheet', [
            'production'        => $this->production->slug,
            'file'              => $this->rewardSheetPath,
            '--create-missing'  => true,
        ])->assertSuccessful();

        $orphanTask = \App\Models\Production\ManufactureTask::where('production_id', $this->production->id)
            ->where('code', 'ORPHAN1')
            ->first();

        expect($orphanTask)->not->toBeNull()
            ->and((float) $orphanTask->standard_rate)->toBe(round(13.00 / 0.2, 4))
            ->and($orphanTask->slug)->not->toBeNull();
    });

    test('create-missing is idempotent on re-run', function () {
        \App\Models\Production\ManufactureTask::where('production_id', $this->production->id)->where('code', 'ORPHAN1')->forceDelete();

        $this->artisan('manufacture:import-reward-sheet', [
            'production'        => $this->production->slug,
            'file'              => $this->rewardSheetPath,
            '--create-missing'  => true,
        ])->assertSuccessful();

        expect(\App\Models\Production\ManufactureTask::where('production_id', $this->production->id)->where('code', 'ORPHAN1')->count())->toBe(1);

        $this->artisan('manufacture:import-reward-sheet', [
            'production'        => $this->production->slug,
            'file'              => $this->rewardSheetPath,
            '--create-missing'  => true,
        ])->assertSuccessful();

        expect(\App\Models\Production\ManufactureTask::where('production_id', $this->production->id)->where('code', 'ORPHAN1')->count())->toBe(1);
    });
});

test('artisans can be attached and detached from a work area and an artefact, first one is primary', function () {
    $family   = \App\Actions\Production\WorkArea\StoreWorkArea::make()->action($this->production, ['name' => 'Artisan area']);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'ARTS-1', 'name' => 'Artisan artefact']);

    $employees = collect(range(1, 2))->map(function () {
        $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;

        return StoreEmployee::make()->action($this->organisation, $modelData);
    });

    AttachArtisan::make()->action($family, ['employee_id' => $employees[0]->id]);
    AttachArtisan::make()->action($family, ['employee_id' => $employees[1]->id]);
    AttachArtisan::make()->action($family, ['employee_id' => $employees[1]->id]);
    expect($family->artisans()->pluck('employees.id')->all())->toBe([$employees[0]->id, $employees[1]->id]);

    DetachArtisan::make()->action($family, $employees[0]);
    expect($family->artisans()->pluck('employees.id')->all())->toBe([$employees[1]->id]);

    AttachArtisan::make()->action($artefact, ['employee_id' => $employees[0]->id]);
    expect($artefact->artisans()->pluck('employees.id')->all())->toBe([$employees[0]->id]);
});

test('an employee can be hidden from and restored to the artisan roster', function () {
    $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
    $modelData['worker_number']   = 'W'.rand(1000, 9999);
    $modelData['alias']           = 'Alias '.rand(1000, 9999);
    $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
    $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
    $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
    $employee = StoreEmployee::make()->action($this->organisation, $modelData);

    $production = ToggleArtisanInRoster::make()->action($this->production, $employee, true);
    expect($production->data['hidden_artisan_ids'])->toBe([$employee->id]);

    $production = ToggleArtisanInRoster::make()->action($production, $employee, true);
    expect($production->data['hidden_artisan_ids'])->toBe([$employee->id]);

    $production = ToggleArtisanInRoster::make()->action($production, $employee, false);
    expect($production->data['hidden_artisan_ids'])->toBe([]);

    // somebody with an hour on the tablet in a week already locked is an artisan: hiding them would change a paid week
    $session = fn (float $hours) => ManufactureTaskSession::create([
        'group_id'            => $this->production->group_id,
        'organisation_id'     => $this->production->organisation_id,
        'production_id'       => $this->production->id,
        'manufacture_task_id' => $this->manufactureTask->id,
        'user_id'             => $this->guest->getUser()->id,
        'employee_id'         => $employee->id,
        'state'               => ManufactureTaskSessionStateEnum::CLOSED,
        'started_at'          => now()->subWeeks(3),
        'ended_at'            => now()->subWeeks(3)->addMinutes((int) ($hours * 60)),
        'quantity_made'       => 1,
        'hours'               => $hours,
        'activity_type'       => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
    ]);
    $session(0.25);
    expect(ToggleArtisanInRoster::changesLockedWeeks($this->production, $employee))->toBeFalse();
    $session(0.75);
    expect(ToggleArtisanInRoster::changesLockedWeeks($this->production, $employee))->toBeTrue();
});

test('a task that is not piece rate snapshots a zero rate when its session closes', function () {
    $this->manufactureTask->update(['is_piece_rate' => false]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $item = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();
    $user = createAdminGuest($this->group)->getUser();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session = CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 4]);

    expect((float) $session->task_work_cost)->toBe(0.0)
        ->and((float) $session->operative_reward_amount)->toBe(0.0)
        ->and((float) $session->quantity_made)->toBe(4.0);

    $this->manufactureTask->update(['is_piece_rate' => true]);
});

test('the artisans section is hidden from foremen and mixers, and its money from floor supervisors', function () {
    $jobOrder   = StoreJobOrder::make()->action($this->production, []);
    $parameters = [$this->organisation->slug, $this->production->slug];

    $userWith = function (array $permissions) {
        $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $user->givePermissionTo($permissions);

        return $user;
    };

    $foreman = $userWith(["productions_operations.{$this->production->id}.edit", "productions_operations.{$this->production->id}.view"]);
    $mixer   = $userWith(["productions_operations.{$this->production->id}.prepare", "productions_operations.{$this->production->id}.view"]);

    foreach ([$foreman, $mixer] as $user) {
        actingAs($user);
        foreach (['dashboard', 'index', 'payroll', 'payroll.export'] as $page) {
            get(route("grp.org.productions.show.artisans.$page", $parameters))->assertForbidden();
        }
        get(route('grp.org.productions.show.artisans.payroll.show', [...$parameters, $user->id]))->assertForbidden();

        expect(\App\Actions\UI\Grp\Layout\GetProductionNavigation::run($this->production, $user))->not->toHaveKey('artisans');

        get(route('grp.org.productions.show.operations.job-orders.show', [...$parameters, $jobOrder->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_see_pay', false));
    }

    $supervisor = $userWith(["productions_operations.{$this->production->id}"]);
    $accountant = $userWith(["accounting.{$this->organisation->id}.view"]);

    $payrollMenuItem = fn ($user) => collect(\App\Actions\UI\Grp\Layout\GetProductionNavigation::run($this->production, $user)['artisans']['topMenu']['subSections'])
        ->contains('label', __('Payroll'));

    actingAs($supervisor);
    get(route('grp.org.productions.show.artisans.index', $parameters))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can_see_pay', false)->where('artisans', fn ($artisans) => collect($artisans)->every(fn ($artisan) => $artisan['earned'] === null)));
    foreach (['payroll', 'payroll.export'] as $page) {
        get(route("grp.org.productions.show.artisans.$page", $parameters))->assertForbidden();
    }
    get(route('grp.org.productions.show.operations.job-orders.show', [...$parameters, $jobOrder->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can_see_pay', false));
    expect($payrollMenuItem($supervisor))->toBeFalse();

    actingAs($accountant);
    get(route('grp.org.productions.show.artisans.payroll', $parameters))->assertOk();
    get(route('grp.org.productions.show.artisans.index', $parameters))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can_see_pay', true));
    expect($payrollMenuItem($accountant))->toBeTrue();

    actingAs($this->guest->getUser());
});

test('HELP-5028 the day plan estimates earnings with payroll\'s own bands, targets and edited thresholds', function () {
    $suffix     = rand(1000, 9999);
    $production = \App\Actions\Production\Production\StoreProduction::make()->action($this->organisation, ['code' => 'EARN'.$suffix, 'name' => 'Earnings '.$suffix]);
    $date       = now()->addDays(3)->toDateString();
    $estimate   = \App\Actions\Production\ManufactureDayPlan\GetDayPlanEarnings::make();

    $employee = function (array $data = []) {
        $employee = dayPlanOperator($this->organisation);
        $employee->update($data);

        return $employee;
    };
    $guru    = $employee(['guru_since' => now()->subDay()->toDateString(), 'is_agency_worker' => true]);
    $steady  = $employee();
    $busy    = $employee();
    $unknown = $employee();
    $hourly  = $employee(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
    $away    = $employee();
    $artisan = fn (Employee $employee, ?int $paidMinutes = 480) => ['id' => $employee->id, 'start' => 480, 'paid_minutes' => $paidMinutes];
    $artisans = collect([$artisan($guru), $artisan($steady), $artisan($busy), $artisan($unknown), $artisan($hourly), $artisan($away, null)]);

    expect($estimate->handle($production, $date, $artisans, collect()))->toBe([]);

    foreach (['0' => [12, 1], '1' => [13, 1.025], '2' => [14, 1.105], '3' => [15, 1.185], 'GURU' => [1, null]] as $code => [$rate, $multiplier]) {
        \App\Models\Production\ManufacturePayBand::create([
            'group_id'          => $production->group_id,
            'organisation_id'   => $production->organisation_id,
            'production_id'     => $production->id,
            'code'              => (string) $code,
            'name'              => 'Band '.$code,
            'hourly_rate'       => $rate,
            'target_multiplier' => $multiplier,
            'effective_from'    => now()->subYear(),
        ]);
    }

    $task = stepTestManufactureTask($production, 'EARNT'.$suffix, 'Earning step');
    $task->update(['is_piece_rate' => true]);
    $artefact = StoreArtefact::make()->action($production, ['code' => 'EARNA'.$suffix, 'name' => 'Earning product', 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
    $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 100]]);
    $step = StoreJobOrderItem::make()->action(StoreJobOrder::make()->action($production, []), ['artefact_id' => $artefact->id, 'quantity' => 1000])
        ->tasks()->with(['manufactureTask', 'recipeStep', 'jobOrderItem.artefact'])->first();

    $planned = function (Employee $employee, int $minutes, ?float $rate, ?float $low = null, ?float $high = null, string $source = 'artisan', array $unit = []) use ($step) {
        return [
            'row'  => new \App\Models\Production\ManufactureDayPlanStep(['employee_id' => $employee->id, 'planned_minutes' => $minutes, 'minutes' => $minutes, 'minutes_source' => $source]),
            'unit' => [
                'lead'           => $step,
                'is_untimed'     => false,
                'is_development' => false,
                'profiles'       => $rate === null ? [] : [$employee->id => ['rate' => $rate, 'low' => $low, 'high' => $high, 'sessions' => $low === null ? 3 : 5]],
                ...$unit,
            ],
        ];
    };
    $sessionsBefore = ManufactureTaskSession::count();
    $plan           = collect([
        $planned($guru, 120, 110.5, 102.4, 118.5),
        $planned($steady, 90, 110.45),
        $planned($busy, 500, 120.0, 120.0, 120.0),
        $planned($busy, 60, 120.0, 120.0, 120.0),
        $planned($unknown, 60, null, source: 'target'),
        $planned($unknown, 60, 120.0, source: 'manual'),
        $planned($unknown, 60, 120.0, unit: ['is_development' => true]),
        ['row' => $planned($unknown, 60, 120.0)['row'], 'unit' => null],
        $planned($hourly, 120, 120.0),
    ]);
    $earnings = $estimate->handle($production, $date, $artisans, $plan);

    expect($earnings)->not->toHaveKey($away->id)
        ->and($earnings[$guru->id])->toMatchArray(['bonus' => 4.0, 'bonus_low' => 0.0, 'bonus_high' => 6.0, 'guru' => 8.0, 'day' => 108.0, 'day_low' => 104.0, 'day_high' => 110.0, 'few_sessions' => 0, 'is_agency' => true])
        ->and($earnings[$steady->id])->toMatchArray(['bonus' => 1.5, 'bonus_low' => 1.5, 'bonus_high' => 1.5, 'day' => 97.5, 'few_sessions' => 1])
        ->and($earnings[$busy->id])->toMatchArray(['bonus' => 24.0, 'day' => 120.0, 'estimated' => 1, 'not_estimated' => 1, 'estimated_minutes' => 480, 'planned_minutes' => 480])
        ->and($earnings[$unknown->id])->toMatchArray(['bonus' => null, 'day' => 96.0, 'estimated' => 0, 'not_estimated' => 4, 'estimated_minutes' => 0, 'planned_minutes' => 240])
        ->and($earnings[$hourly->id])->toMatchArray(['is_hourly' => true, 'bonus' => null, 'day' => 96.0, 'not_estimated' => 0])
        ->and(ManufactureTaskSession::count())->toBe($sessionsBefore);

    $isShown  = fn (string $date) => \App\Actions\Production\ManufactureDayPlan\UI\ShowManufactureDayPlan::isBeforeFirstShift($production, $date, $artisans);
    $timezone = \App\Models\Production\ManufacturePayrollAdjustment::timezone($production);
    $today    = now($timezone)->toDateString();
    $this->travelTo(\Illuminate\Support\Carbon::parse($today.' 07:59', $timezone));
    expect($isShown($today))->toBeTrue();
    $this->travelTo(\Illuminate\Support\Carbon::parse($today.' 08:00', $timezone));
    expect($isShown($today))->toBeFalse()
        ->and($isShown($date))->toBeTrue()
        ->and($isShown(\Illuminate\Support\Carbon::parse($today)->subDay()->toDateString()))->toBeFalse();
    $this->travelBack();

    $session = ManufactureTaskSession::create([
        'group_id'               => $step->group_id,
        'organisation_id'        => $step->organisation_id,
        'production_id'          => $production->id,
        'job_order_item_task_id' => $step->id,
        'manufacture_task_id'    => $task->id,
        'user_id'                => $this->guest->getUser()->id,
        'employee_id'            => $guru->id,
        'state'                  => ManufactureTaskSessionStateEnum::CLOSED,
        'activity_type'          => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
        'artisan_pay_type'       => 'piece_rate',
        'started_at'             => now()->subHours(2),
        'ended_at'               => now(),
        'quantity_made'          => 221,
    ]);
    \App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay::run($session->refresh());
    expect($session->refresh()->band_code)->toBe('2')
        ->and((float) $session->bonus)->toBe(4.0);

    \App\Actions\Production\Artefact\SetManufactureStepTiers::make()->action($artefact, $task, ['apply_to' => 'artefact', 'thresholds' => ['1' => 120, '2' => 130, '3' => 140]]);
    expect($estimate->handle($production, $date, $artisans, $plan)[$guru->id])->toMatchArray(['bonus' => 0.0, 'bonus_high' => 0.0, 'day' => 104.0])
        ->and($estimate->handle($production, $date, $artisans, $plan)[$busy->id])->toMatchArray(['bonus' => 8.0, 'day' => 104.0]);

    $task->update(['is_piece_rate' => false]);
    $step->load('manufactureTask');
    expect($estimate->handle($production, $date, $artisans, $plan)[$busy->id])->toMatchArray(['bonus' => null, 'not_estimated' => 2, 'day' => 96.0]);
});
