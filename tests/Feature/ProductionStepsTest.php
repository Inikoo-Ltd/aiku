<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 25 Nov 2024 11:48:10 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Production\Artefact\StoreArtefact;
use App\Actions\Production\Artefact\SetArtefactsRecipe;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Models\HumanResources\Employee;
use App\Actions\Production\JobOrder\ConfirmJobOrder;
use App\Actions\Production\JobOrder\StoreJobOrder;
use App\Actions\Production\JobOrder\ReceiveJobOrderIntoStock;
use Illuminate\Support\Arr;
use App\Actions\Production\ManufactureTask\StoreManufactureTask;
use App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep;
use App\Actions\Production\Artefact\UI\GetArtefactManufactureTasks;
use App\Models\Production\ArtefactManufactureTask;
use App\Actions\Production\JobOrderItem\StoreJobOrderItem;
use App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\StartManufactureNonProductiveSession;
use App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession;
use App\Actions\Production\Production\UpdateManufacturePreparationReasons;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Actions\Production\Production\StoreProduction;
use App\Actions\Production\RawMaterial\StoreRawMaterial;
use App\Actions\Production\RawMaterial\UpdateRawMaterial;
use App\Enums\Production\ManufactureTask\ManufactureTaskOperativeRewardAllowanceTypeEnum;
use App\Enums\Production\ManufactureTask\ManufactureTaskOperativeRewardTermsEnum;
use App\Enums\Production\RawMaterial\RawMaterialStateEnum;
use App\Enums\Production\RawMaterial\RawMaterialTypeEnum;
use App\Enums\Production\RawMaterial\RawMaterialUnitEnum;
use App\Models\Production\Artefact;
use App\Models\Production\JobOrder;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\ManufactureTask;
use App\Models\Production\Production;
use App\Models\Production\RawMaterial;
use Config;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

require_once __DIR__.'/../Support/ProductionHelpers.php';

beforeAll(function () {
    loadDBWithShop();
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

test('carrying over a job does not ask for, or pay, the earlier steps twice', function () {
    $pack = StoreManufactureTask::make()->action($this->production, [
        'code'                            => 'PACK-CO',
        'name'                            => 'Pack',
        'task_materials_cost'             => 0,
        'task_energy_cost'                => 0,
        'task_other_cost'                 => 0,
        'task_work_cost'                  => 0.1,
        'task_lower_target'               => 10,
        'task_upper_target'               => 10,
        'operative_reward_terms'          => ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT->value,
        'operative_reward_allowance_type' => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY->value,
        'operative_reward_amount'         => 0,
    ]);
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $pack->id                  => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    $user = $this->guest->getUser();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 100]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$make, $packTask] = $item->tasks()->orderBy('position')->get();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $make), ['quantity_made' => 100]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $packTask), ['quantity_made' => 60, 'outcome' => 'carry_over']);

    $carried      = \App\Models\Production\JobOrder::where('production_id', $this->production->id)->orderByDesc('id')->first();
    $carriedTasks = $carried->jobOrderItems()->first()->tasks()->orderBy('position')->get();

    expect($item->refresh()->quantity)->toBe(60)
        ->and($carried->jobOrderItems()->first()->quantity)->toBe(40)
        ->and((float) $carriedTasks[0]->quantity_required)->toBe(0.0)
        ->and($carriedTasks[0]->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $carriedTasks[1]->quantity_required)->toBe(40.0);

    /* Nobody can book more than what is left on a task. */
    expect(fn () => CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $carriedTasks[1]), ['quantity_made' => 41]))
        ->toThrow(ValidationException::class);
});

test('an entry on a job already being received can still go up, never down (HELP-5071)', function () {
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $user = $this->guest->getUser();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 14]);
    ConfirmJobOrder::make()->action($jobOrder);
    $step = $item->tasks()->first();

    $packed = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $step), ['quantity_made' => 13]);
    $item->update(['quantity_received' => 1]);

    $correct = fn (array $data) => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($packed->refresh(), $data, 'Martina');
    expect(fn () => $correct(['quantity_made' => 12]))->toThrow(ValidationException::class, 'can only go up')
        ->and(fn () => $correct(['quantity_made' => 15, 'reason' => 'x']))->toThrow(ValidationException::class, 'Only 1 left');

    $correct(['quantity_made' => 14, 'reason' => 'The last pack was entered on its own and voided']);

    expect((float) $step->refresh()->quantity_made)->toBe(14.0)
        ->and($step->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('a carried job closed short on packing can be raised again to pack what Making already made (HELP-5071)', function () {
    $pack = StoreManufactureTask::make()->action($this->production, [
        'code'                            => 'PACK-R'.rand(1000, 9999),
        'name'                            => 'Pack',
        'task_materials_cost'             => 0,
        'task_energy_cost'                => 0,
        'task_other_cost'                 => 0,
        'task_work_cost'                  => 0.1,
        'task_lower_target'               => 10,
        'task_upper_target'               => 10,
        'operative_reward_terms'          => ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT->value,
        'operative_reward_allowance_type' => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY->value,
        'operative_reward_amount'         => 0,
    ]);
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $pack->id                  => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    $user = $this->guest->getUser();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 100]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$make, $packTask] = $item->tasks()->orderBy('position')->get();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $make), ['quantity_made' => 100]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $packTask), ['quantity_made' => 40, 'outcome' => 'carry_over']);

    $carried     = JobOrder::where('production_id', $this->production->id)->orderByDesc('id')->first();
    $carriedItem = $carried->jobOrderItems()->first();
    [$carriedMake, $carriedPack] = $carriedItem->tasks()->orderBy('position')->get();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $carriedPack), ['quantity_made' => 20, 'outcome' => 'complete']);
    expect($carriedItem->refresh()->quantity)->toBe(20);

    \App\Actions\Production\JobOrderItem\UpdateJobOrderItem::make()->action($carriedItem->refresh(), ['quantity' => 60]);

    expect($carriedItem->refresh()->quantity)->toBe(60)
        ->and((float) $carriedMake->refresh()->quantity_required)->toBe(0.0)
        ->and($carriedMake->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $carriedPack->refresh()->quantity_required)->toBe(60.0)
        ->and((float) $carriedPack->quantity_made)->toBe(20.0);
});

test('a carried job gets the kg already mixed for the whole job as a done mix step, despite float drift (HELP-4235)', function () {
    $user = auth()->user();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix     = rand(10000, 99999);
    $mixTask    = StoreManufactureTask::make()->action($this->production, ['code' => 'MXC'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $makingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'MKC'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $artefact   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'ZSS'.$suffix, 'name' => 'Steamer '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $mixTask->id    => ['position' => 1, 'units_per_artefact' => 0.039],
        $makingTask->id => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 2400]);
    ConfirmJobOrder::make()->action($jobOrder);
    $mix    = $item->tasks()->where('manufacture_task_id', $mixTask->id)->first();
    $making = $item->tasks()->where('manufacture_task_id', $makingTask->id)->first();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mix), ['quantity_made' => 93.6]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 2100, 'outcome' => 'carry_over']);

    $carriedMix = \App\Models\Production\JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail()
        ->jobOrderItems()->first()->tasks()->where('manufacture_task_id', $mixTask->id)->first();

    expect((float) $carriedMix->quantity_made)->toBe((float) $carriedMix->quantity_required)
        ->and(round((float) $mix->refresh()->quantity_made + (float) $carriedMix->quantity_made, 3))->toBe(93.6)
        ->and($carriedMix->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('a job carried after its pieces are made does not ask for the mix again, even when less mix went into them than the recipe says (HELP-4847)', function () {
    $user = auth()->user();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix     = rand(10000, 99999);
    $mixTask    = StoreManufactureTask::make()->action($this->production, ['code' => 'MXM'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $makingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'MKM'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $shrinkTask = StoreManufactureTask::make()->action($this->production, ['code' => 'SHM'.$suffix, 'name' => 'Shrinking '.$suffix, 'is_piece_rate' => true]);
    $artefact   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'ZSM'.$suffix, 'name' => 'Steamer '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $mixTask->id    => ['position' => 1, 'units_per_artefact' => 0.073],
        $makingTask->id => ['position' => 2, 'units_per_artefact' => 1],
        $shrinkTask->id => ['position' => 3, 'units_per_artefact' => 1],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 100]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$mix, $making, $shrink] = $item->tasks()->orderBy('position')->get();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mix), ['quantity_made' => 5]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 100]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $shrink), ['quantity_made' => 60, 'outcome' => 'carry_over']);

    [$carriedMix, $carriedMaking, $carriedShrink] = JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail()
        ->jobOrderItems()->first()->tasks()->orderBy('position')->get();

    expect((float) $carriedMix->quantity_required)->toBe(0.0)
        ->and($carriedMix->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $carriedMaking->quantity_required)->toBe(0.0)
        ->and((float) $carriedShrink->quantity_required)->toBe(40.0);
});

test('a job carried twice does not ask for a gram of mix left by rounding each part (HELP-4986)', function () {
    $user = auth()->user();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix     = rand(10000, 99999);
    $mixTask    = StoreManufactureTask::make()->action($this->production, ['code' => 'MXT'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $makingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'MKT'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $artefact   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'ZST'.$suffix, 'name' => 'Steamer '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $mixTask->id    => ['position' => 1, 'units_per_artefact' => 0.1385],
        $makingTask->id => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 800]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$mix, $making] = $item->tasks()->orderBy('position')->get();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mix), ['quantity_made' => 110.8]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 174, 'outcome' => 'carry_over']);

    $firstCarry = JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail()->jobOrderItems()->first();
    [, $firstCarryMaking] = $firstCarry->tasks()->orderBy('position')->get();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $firstCarryMaking), ['quantity_made' => 325, 'outcome' => 'carry_over']);

    $lastCarry = JobOrder::where('data->carried_from', $jobOrder->id)->where('id', '!=', $firstCarry->job_order_id)->firstOrFail()->jobOrderItems()->first();
    [$lastCarryMix] = $lastCarry->tasks()->orderBy('position')->get();

    expect($lastCarry->quantity)->toBe(301)
        ->and((float) $lastCarryMix->quantity_required)->toBe(0.0)
        ->and($lastCarryMix->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('breaks belong to the artisan, last until they are finished and only their overlap is deducted from a session', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $jobOrderItem->tasks()->first();
    $user = $this->guest->getUser();

    \App\Models\Production\ManufactureTaskSession::where('user_id', $user->id)->where('state', \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    \App\Models\Production\ManufactureBreak::where('user_id', $user->id)->open()->update(['ended_at' => now()]);
    \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(
        ['production_id' => $this->production->id, 'code' => '0'],
        ['name' => 'Band 0', 'hourly_rate' => 12.71, 'group_id' => $this->production->group_id, 'organisation_id' => $this->production->organisation_id, 'effective_from' => now()->subYear()]
    );

    expect(fn () => \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 7]))
        ->toThrow(ValidationException::class);

    $breakBetweenJobs = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 20]);
    expect($breakBetweenJobs->ended_at)->toBeNull();
    expect(fn () => \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 5]))
        ->toThrow(ValidationException::class)
        ->and(fn () => StartManufactureTaskSession::make()->action($user, $task))->toThrow(ValidationException::class, 'Finish your break first')
        ->and(fn () => StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'cleaning']))->toThrow(ValidationException::class, 'Finish your break first');

    $this->travel(4)->minutes();
    $breakBetweenJobs = \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($breakBetweenJobs);
    expect($breakBetweenJobs->minutes)->toBe(4);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $this->travel(10)->minutes();
    $breakInJob = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 5]);
    get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('open_break.id', $breakInJob->id)
            ->where('open_break.planned_minutes', 5)
            ->where('open_break.overrun_tolerance_minutes', \App\Models\Production\ManufactureBreak::DEFAULT_OVERRUN_TOLERANCE_MINUTES)
            ->etc());
    $this->travel(3)->minutes();
    \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($breakInJob);
    expect($session->refresh()->break_minutes)->toBe(3);

    \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 5]);
    $this->travel(47)->minutes();
    $session = CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 10]);

    expect(\App\Models\Production\ManufactureBreak::where('user_id', $user->id)->open()->count())->toBe(0)
        ->and(\App\Models\Production\ManufactureBreak::where('user_id', $user->id)->latest('id')->first()->minutes)->toBe(47)
        ->and(\App\Models\Production\ManufactureBreak::where('user_id', $user->id)->latest('id')->first()->overrunMinutes())->toBe(42)
        ->and($session->break_minutes)->toBe(50)
        ->and((float) $session->hours)->toBe(round(10 / 60, 4));
    $this->travelBack();
});

test('a break clocks a clocked in artisan out and back in, and leaves one who is not clocked in alone', function () {
    $this->travelTo(now($this->organisation->timezone?->name ?? 'UTC')->setTime(9, 0));
    $employee = StoreEmployee::make()->action($this->organisation, array_merge(Employee::factory()->definition(), [
        'worker_number'   => 'BRK-'.uniqid(),
        'alias'           => 'brk'.uniqid(),
        'username'        => 'brk'.uniqid(),
        'password'        => 'secret-password',
        'state'           => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING,
        'type'            => \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE,
        'employment_type' => \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME,
    ]));
    $user      = $employee->getUser();
    $workplace = \App\Actions\HumanResources\Workplace\StoreWorkplace::make()->action($this->organisation, [
        'name' => 'Floor '.uniqid(),
        'type' => \App\Enums\HumanResources\Workplace\WorkplaceTypeEnum::HQ,
    ]);
    $openTrackers = fn () => $employee->timeTrackers()->where('status', \App\Enums\HumanResources\TimeTracker\TimeTrackerStatusEnum::OPEN)->count();

    $notClockedIn = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 20]);
    $notClockedIn = \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($notClockedIn);
    expect($notClockedIn->clock_out_clocking_id)->toBeNull()
        ->and($notClockedIn->clock_in_clocking_id)->toBeNull()
        ->and($employee->clockings()->count())->toBe(0);

    \App\Actions\HumanResources\Clocking\StoreClocking::make()->action($user, $workplace, $employee, []);
    $this->travel(1)->hours();

    $break = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 20]);
    expect($break->clock_out_clocking_id)->not->toBeNull()
        ->and($openTrackers())->toBe(0);

    $this->travel(20)->minutes();
    $break = \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($break);
    $clockIn = \App\Models\HumanResources\Clocking::find($break->clock_in_clocking_id);
    expect($clockIn->workplace_id)->toBe($workplace->id)
        ->and($clockIn->clocked_at->equalTo($break->ended_at))->toBeTrue()
        ->and($openTrackers())->toBe(1)
        ->and($clockIn->timesheet->refresh()->breaks_duration)->toBe(20 * 60);

    $this->travel(1)->hours();
    $leftDuringBreak = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 30]);
    $this->travel(5)->minutes();
    \App\Actions\HumanResources\Clocking\StoreClocking::make()->action($user, $workplace, $employee, []);
    $this->travel(1)->minutes();
    \App\Actions\HumanResources\Clocking\StoreClocking::make()->action($user, $workplace, $employee, []);
    $this->travel(1)->hours();
    $leftDuringBreak = \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($leftDuringBreak);
    expect($leftDuringBreak->clock_out_clocking_id)->not->toBeNull()
        ->and($leftDuringBreak->clock_in_clocking_id)->toBeNull()
        ->and($openTrackers())->toBe(0);
    $this->travelBack();
});

test('an hourly artisan clocking out at the kiosk pauses their job until they clock back in, and gets no timed breaks', function () {
    $this->travelTo(now($this->organisation->timezone?->name ?? 'UTC')->setTime(9, 0));
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 10],
    ]);
    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $jobOrderItem->tasks()->first();

    $employee = StoreEmployee::make()->action($this->organisation, array_merge(Employee::factory()->definition(), [
        'worker_number'   => 'HRL-'.uniqid(),
        'alias'           => 'hrl'.uniqid(),
        'username'        => 'hrl'.uniqid(),
        'password'        => 'secret-password',
        'state'           => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING,
        'type'            => \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE,
        'employment_type' => \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME,
    ]));
    $employee->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);
    $task->update(['employee_id' => $employee->id]);
    $user      = $employee->getUser();
    $workplace = \App\Actions\HumanResources\Workplace\StoreWorkplace::make()->action($this->organisation, [
        'name' => 'Floor '.uniqid(),
        'type' => \App\Enums\HumanResources\Workplace\WorkplaceTypeEnum::HQ,
    ]);
    $kiosk = \App\Actions\HumanResources\ClockingMachine\StoreClockingMachine::make()->action($workplace, [
        'name' => 'Kiosk '.uniqid(),
        'type' => \App\Enums\HumanResources\ClockingMachine\ClockingMachineTypeEnum::QR_CODE->value,
    ]);
    $scan   = fn () => \App\Actions\HumanResources\Clocking\StoreClocking::make()->action($user, $kiosk, $employee, []);
    $breaks = fn () => \App\Models\Production\ManufactureBreak::where('user_id', $user->id);

    $scan();
    expect($breaks()->count())->toBe(0);

    expect(fn () => \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 20]))
        ->toThrow(ValidationException::class);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $this->travel(30)->minutes();
    $clockOut = $scan();
    $pause    = $breaks()->open()->first();
    expect($pause->planned_minutes)->toBeNull()
        ->and($pause->clock_out_clocking_id)->toBe($clockOut->id);

    $this->travel(15)->minutes();
    $clockIn = $scan();
    expect($pause->refresh()->ended_at)->not->toBeNull()
        ->and($pause->minutes)->toBe(15)
        ->and($pause->clock_in_clocking_id)->toBe($clockIn->id)
        ->and($session->refresh()->break_minutes)->toBe(15);

    $this->travel(10)->minutes();
    $session = CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 4]);
    expect($session->break_minutes)->toBe(15)
        ->and(round($session->paidHours(), 4))->toBe(round(40 / 60, 4));

    $this->travel(5)->minutes();
    $scan();
    expect($breaks()->count())->toBe(1);

    $employee->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::PIECE_RATE]);
    $this->travel(5)->minutes();
    $scan();
    StartManufactureTaskSession::make()->action($user, $task);
    $this->travel(5)->minutes();
    $scan();
    expect($breaks()->count())->toBe(1);

    $tabletBreak = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 5]);
    $this->travel(12)->minutes();
    $clockIn = $scan();
    expect($tabletBreak->refresh()->ended_at)->not->toBeNull()
        ->and($tabletBreak->minutes)->toBe(12)
        ->and($tabletBreak->clock_in_clocking_id)->toBe($clockIn->id);
    \App\Actions\Production\Artefact\SetArtefactStepTarget::run($this->artefact, $this->manufactureTask->id, null);
    $this->travelBack();
});

test('preparation and cleaning are timed at the base rate, never overlap production and stay out of performance figures', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    \App\Models\Production\ManufactureBreak::where('user_id', $user->id)->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', now()->subMinute()))->delete();
    $bandAttributes = ['group_id' => $this->production->group_id, 'organisation_id' => $this->production->organisation_id, 'effective_from' => now()->subYear()];
    $band0 = \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '0'], ['name' => 'Band 0', 'hourly_rate' => 12.71] + $bandAttributes);
    \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '1'], ['name' => 'Band 1', 'hourly_rate' => 13, 'target_multiplier' => 0.0001] + $bandAttributes);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $jobOrderItem->tasks()->first();

    expect(fn () => StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'production']))
        ->toThrow(ValidationException::class);

    $this->travelTo(now('UTC')->setTime(9, 0));
    $preparation = StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'preparation', 'job_order_id' => $jobOrder->id]);

    expect(fn () => StartManufactureTaskSession::make()->action($user, $task))->toThrow(ValidationException::class)
        ->and(fn () => StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'cleaning']))->toThrow(ValidationException::class);

    get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('open_session.activity.type', 'preparation')
            ->where('open_session.task.job_order_reference', $jobOrder->reference)
            ->has('non_productive.activities', 2)
            ->where('non_productive.job_orders', fn ($jobOrders) => collect($jobOrders)->contains('id', $jobOrder->id))
            ->has('open_session.preparation_reasons', count(\App\Models\Production\ManufacturePreparationReason::DEFAULT_REASONS) + 1)
            ->where('open_session.preparation_reasons.'.count(\App\Models\Production\ManufacturePreparationReason::DEFAULT_REASONS).'.is_other', true)
            ->etc());

    $this->travel(20)->minutes();
    $break = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 20]);
    $this->travel(10)->minutes();
    \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($break);
    $this->travel(10)->minutes();
    $otherReason = \App\Models\Production\ManufacturePreparationReason::forProduction($this->production)->firstWhere('is_other', true);
    expect(fn () => CloseManufactureTaskSession::make()->action($preparation, []))->toThrow(ValidationException::class)
        ->and(fn () => CloseManufactureTaskSession::make()->action($preparation, ['preparation_reason_id' => $otherReason->id]))->toThrow(ValidationException::class);
    $malay = \App\Models\Helpers\Language::where('code', 'ms')->first() ?? \App\Models\Helpers\Language::where('code', '!=', 'en')->first();
    \App\Actions\Helpers\Translations\DetectLanguage::mock()->shouldReceive('handle')->andReturn($malay);
    \App\Actions\Helpers\Translations\Translate::mock()->shouldReceive('handle')->andReturn('Sorting the labels');
    $preparation = CloseManufactureTaskSession::make()->action($preparation, ['preparation_reason_id' => $otherReason->id, 'preparation_reason_note' => ' Menyusun label ']);
    expect($preparation->refresh()->preparation_reason_note)->toBe('Menyusun label')
        ->and($preparation->preparation_reason_note_en)->toBe('Sorting the labels')
        ->and($preparation->preparation_reason_note_language_id)->toBe($malay->id);

    expect($preparation->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and($preparation->break_minutes)->toBe(10)
        ->and((float) $preparation->hours)->toBe(0.5)
        ->and($preparation->band_code)->toBe('0')
        ->and((float) $preparation->pay)->toBe(round(0.5 * (float) $band0->hourly_rate, 2))
        ->and((float) $preparation->bonus)->toBe(0.0)
        ->and($preparation->units_per_hour)->toBeNull()
        ->and($preparation->is_under_target)->toBeFalse();

    $production = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $task), ['quantity_made' => 10]);
    $cleaning   = StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'cleaning']);
    $this->travel(15)->minutes();
    $cleaning = CloseManufactureTaskSession::make()->action($cleaning, []);

    $artisan = collect(get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->toDateString(), 'to' => now()->toDateString()]))
        ->viewData('page')['props']['artisans'])->firstWhere('user_id', $user->id);
    $sessionIdsInJobs = collect($artisan['jobs'])->flatMap(fn ($job) => collect($job['steps'])->flatMap(fn ($step) => collect($step['sessions'])->pluck('id')));
    $preparationRow   = collect($artisan['non_productive']['job_orders'])->firstWhere('label', $jobOrder->reference);
    $generalRow       = collect($artisan['non_productive']['job_orders'])->firstWhere('label', null);

    expect($sessionIdsInJobs)->toContain($production->id)
        ->not->toContain($preparation->id)
        ->not->toContain($cleaning->id)
        ->and(collect($artisan['non_productive']['sessions'])->pluck('id')->all())->toContain($preparation->id, $cleaning->id)
        ->and($preparationRow['hours']['preparation'])->toEqual(0.5)
        ->and($generalRow['hours']['cleaning'])->toBeGreaterThanOrEqual(0.25)
        ->and($artisan['non_productive']['days'])->not->toBeEmpty()
        ->and(collect($artisan['non_productive']['sessions'])->firstWhere('id', $preparation->id))->toMatchArray(['reason' => 'Other', 'reason_note' => 'Sorting the labels', 'reason_note_original' => 'Menyusun label']);

    $performance = fn (array $filters) => get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->toDateString(), 'to' => now()->toDateString()] + $filters))
        ->viewData('page')['props'];
    $sessionIds  = fn (array $props) => collect($props['artisans'])->flatMap(fn ($row) => collect($row['non_productive']['sessions'])->pluck('id')
        ->merge(collect($row['jobs'])->flatMap(fn ($job) => collect($job['steps'])->flatMap(fn ($step) => collect($step['sessions'])->pluck('id')))));

    $preparationOnly = $performance(['activity' => 'preparation']);
    $otherTotals     = collect($preparationOnly['activity_totals']['reasons'])->firstWhere('key', (string) $otherReason->id);
    expect($sessionIds($preparationOnly))->toContain($preparation->id)->not->toContain($cleaning->id, $production->id)
        ->and($otherTotals['label'])->toBe('Other')
        ->and(collect($otherTotals['notes'])->firstWhere('label', 'Sorting the labels'))->not->toBeNull()
        ->and(collect($preparationOnly['activity_totals']['artisans'])->pluck('worker'))->toContain($user->contact_name ?: $user->username)
        ->and($sessionIds($performance(['activity' => 'preparation', 'preparation_reason' => 'none'])))->not->toContain($preparation->id)
        ->and($sessionIds($performance(['activity' => 'preparation', 'preparation_reason' => (string) $otherReason->id])))->toContain($preparation->id)
        ->and($sessionIds($performance(['activity' => 'cleaning'])))->toContain($cleaning->id)->not->toContain($preparation->id)
        ->and($sessionIds($performance(['activity' => 'production'])))->toContain($production->id)->not->toContain($preparation->id, $cleaning->id)
        ->and($performance(['activity' => 'cleaning'])['activity_totals']['reasons'])->toBeEmpty();

    $untold = $preparation->replicate()->fill(['preparation_reason_id' => null, 'preparation_reason_note' => null, 'preparation_reason_note_en' => null, 'preparation_reason_note_language_id' => null]);
    $untold->saveQuietly();
    $noReasonRow = collect($performance(['activity' => 'preparation'])['activity_totals']['reasons'])->firstWhere('key', 'none');
    expect($noReasonRow['label'])->toBe('No reason recorded')
        ->and($noReasonRow['number_sessions'])->toBeGreaterThanOrEqual(1);
    $untold->delete();

    get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('job_order.non_productive.0.activity', 'Preparation')
            ->where('job_order.non_productive.0.hours', 0.5)
            ->etc());

    get(route('grp.org.productions.show.operations.dashboard', [$this->organisation->slug, $this->production->slug]))->assertOk();

    $export = get(route('grp.org.productions.show.artisans.payroll.export', [$this->organisation->slug, $this->production->slug, 'from' => now()->toDateString(), 'to' => now()->toDateString(), 'detailed' => 1]));
    ob_start();
    $export->sendContent();
    expect(ob_get_clean())->toContain('Preparation')->toContain('Cleaning');

    VoidManufactureTaskSession::make()->action($cleaning);
    expect($cleaning->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED);
    $this->travelBack();
});

test('the production manager edits the preparation reasons, and a reason taken off the list stays on its sessions', function () {
    $reasons = \App\Models\Production\ManufacturePreparationReason::forProduction($this->production);
    $kept    = $reasons->reject(fn ($reason) => $reason->is_other)->values();

    UpdateManufacturePreparationReasons::make()->action($this->production, ['reasons' => [
        ['id' => $kept[1]->id, 'name' => 'Cutting rope and twine'],
        ['id' => null, 'name' => 'Looking for tools'],
        ['id' => $kept[0]->id, 'name' => $kept[0]->name],
    ]]);

    $after = \App\Models\Production\ManufacturePreparationReason::forProduction($this->production);
    expect($after->pluck('name')->all())->toBe(['Cutting rope and twine', 'Looking for tools', $kept[0]->name, 'Other'])
        ->and(\App\Models\Production\ManufacturePreparationReason::onlyTrashed()->whereKey($kept[2]->id)->exists())->toBeTrue()
        ->and(fn () => UpdateManufacturePreparationReasons::make()->action($this->production, ['reasons' => [['name' => 'Same'], ['name' => 'same']]]))->toThrow(ValidationException::class)
        ->and(fn () => UpdateManufacturePreparationReasons::make()->action($this->production, ['reasons' => [['id' => $after->last()->id, 'name' => 'Renamed other']]]))->toThrow(ValidationException::class);

    UpdateManufacturePreparationReasons::make()->action($this->production, ['reasons' => $kept->map(fn ($reason) => ['name' => $reason->name])->all()]);
    expect(\App\Models\Production\ManufacturePreparationReason::forProduction($this->production)->pluck('name')->all())->toBe([...$kept->pluck('name')->all(), 'Other']);
});

test('a job carried at a part pack still walks whole units, and the bays can be served in any order', function () {
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user = $this->guest->getUser();
    \App\Models\Production\ManufactureTaskSession::where('user_id', $user->id)
        ->where('state', \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN)->delete();

    $stock    = createStocks($this->group)[0];
    $orgStock = createOrgStocks($this->organisation, [$stock])[0];
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStock->id)->forceDelete();
    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStock->id)
        ->where('id', '!=', $this->artefact->id)
        ->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStock->id]);
    $orgStock->update(['packed_in' => 3]);

    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-THRD', 'name' => 'Thirds warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-THRD', 'name' => 'Thirds area']);

    $buyers = collect(['SKBUY', 'ESBUY'])->map(function (string $code) use ($area) {
        $buyer = \App\Models\SysAdmin\Organisation::where('code', $code)->first()
            ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
                'code' => $code,
                'name' => $code,
                'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
            ] + \App\Models\SysAdmin\Organisation::factory()->definition());
        $bay        = \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => 'THRD-'.$code, 'name' => $code] + \App\Models\Inventory\Location::factory()->definition());
        $orgPartner = \App\Models\Procurement\OrgPartner::firstOrCreate(
            ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $buyer->id],
            ['status' => true],
        );
        $orgPartner->update(['goods_out_location_id' => $bay->id, 'cosmetic_goods_out_location_id' => null, 'gb_goods_out_location_id' => null]);

        return ['organisation' => $buyer, 'bay' => $bay];
    });

    $lineFor = fn (array $buyer, int $quantity) => \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'                => $this->group->id,
        'organisation_id'         => $buyer['organisation']->id,
        'partner_organisation_id' => $this->organisation->id,
        'stock_id'                => $stock->id,
        'org_stock_id'            => createOrgStocks($buyer['organisation'], [$stock])[0]->id,
        'quantity'                => $quantity,
    ]);

    /* 4 + 2 SKOs of three = 18 units; day one stops at 10, a third of a pack into the SK line. */
    $skLine = $lineFor($buyers[0], 4);
    $esLine = $lineFor($buyers[1], 2);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 18]);
    ConfirmJobOrder::make()->action($jobOrder);
    $skLine->update(['job_order_id' => $jobOrder->id]);
    $esLine->update(['job_order_id' => $jobOrder->id]);

    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($user, $item->tasks()->first()),
        ['quantity_made' => 10, 'outcome' => 'carry_over']
    );

    $outstanding = fn (\App\Models\Production\JobOrder $order) => collect(\App\Actions\Production\JobOrder\GetJobOrderDestinationAllocation::make()->outstanding($order->refresh()))
        ->map(fn (array $row) => [$row['location_id'], $row['quantity']])->all();

    /* Day two is still being made: day one walks three whole packs, the loose unit waits at the desk. */
    expect($outstanding($jobOrder))->toBe([[$buyers[0]['bay']->id, 9.0]]);

    $carried = \App\Models\Production\JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail();
    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($user, $carried->jobOrderItems()->first()->tasks()->first()),
        ['quantity_made' => 8, 'outcome' => 'complete']
    );

    /* The SK line was cut at 3.333 SKOs: it still owes ten units, not 9.999 and a crumb for stock. */
    expect($outstanding($jobOrder))->toBe([[$buyers[0]['bay']->id, 10.0]])
        ->and($outstanding($carried))->toBe([[$buyers[1]['bay']->id, 6.0], [$buyers[0]['bay']->id, 2.0]]);

    $jobOrderIds = [$jobOrder->id, $carried->id];

    /* The small walk first: it must not be taken off the other bay's share. */
    \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, $jobOrderIds, 'THRD-SKBUY');

    expect($outstanding($jobOrder))->toBe([])
        ->and($outstanding($carried))->toBe([[$buyers[1]['bay']->id, 6.0]])
        ->and($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::RECEIVED)
        ->and($carried->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED);

    /* HELP-5287: made goods in a bay are their line's, so the line is pre-picked and never waits for a walk. */
    $linesOf = fn (array $buyer) => \App\Models\Procurement\PartnerShoppingListItem::where('organisation_id', $buyer['organisation']->id)
        ->where('stock_id', $stock->id)->where('state', \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN)->get();
    $sellerOrgStock = $orgStock;
    $stagingTask    = fn () => collect(\App\Actions\Dispatching\PartnerStaging\GetPartnerStagingTasks::run($warehouse))->firstWhere('org_stock_id', $sellerOrgStock->id);

    expect($linesOf($buyers[0])->every(fn ($line) => $line->pre_picked_at !== null))->toBeTrue()
        ->and($linesOf($buyers[1])->every(fn ($line) => $line->pre_picked_at === null))->toBeTrue()
        ->and($stagingTask())->toBeNull();

    \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, $jobOrderIds, 'THRD-ESBUY');

    expect($linesOf($buyers[1])->every(fn ($line) => $line->pre_picked_at !== null))->toBeTrue()
        ->and($stagingTask())->toBeNull();

    $inBay = fn (array $buyer) => (float) \App\Models\Inventory\LocationOrgStock::where('location_id', $buyer['bay']->id)->where('org_stock_id', $orgStock->id)->value('quantity');

    expect($carried->refresh()->state)->toBe(JobOrderStateEnum::RECEIVED)
        ->and((float) $carried->jobOrderItems()->first()->quantity_received)->toBe(8.0)
        ->and($inBay($buyers[0]))->toBe(4.0)
        ->and($inBay($buyers[1]))->toBe(2.0);
});

test('goods made for a partner order that has already shipped go to stock, not to the bay', function () {
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)->delete();

    $stock    = createStocks($this->group)[0];
    $orgStock = createOrgStocks($this->organisation, [$stock])[0];
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStock->id)->forceDelete();
    Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStock->id)->where('id', '!=', $this->artefact->id)->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStock->id]);
    $orgStock->update(['packed_in' => 1]);

    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-SHIP', 'name' => 'Shipped warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-SHIP', 'name' => 'Shipped area']);
    $bay       = \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => 'SHIP-BAY', 'name' => 'Shipped bay'] + \App\Models\Inventory\Location::factory()->definition());
    $buyer     = \App\Models\SysAdmin\Organisation::where('code', 'SKBUY')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            'code' => 'SKBUY',
            'name' => 'SKBUY',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    \App\Models\Procurement\OrgPartner::firstOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $buyer->id],
        ['status' => true],
    )->update(['goods_out_location_id' => $bay->id, 'cosmetic_goods_out_location_id' => null, 'gb_goods_out_location_id' => null]);

    [, , $shop]  = createShop();
    [, $product] = createProduct($shop);
    $transaction = createOrder(createCustomer($shop), $product)->transactions()->firstOrFail();

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'                => $this->group->id,
        'organisation_id'         => $buyer->id,
        'partner_organisation_id' => $this->organisation->id,
        'stock_id'                => $stock->id,
        'org_stock_id'            => createOrgStocks($buyer, [$stock])[0]->id,
        'quantity'                => 5,
        'transaction_id'          => $transaction->id,
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    $line->update(['job_order_id' => $jobOrder->id]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $item->tasks()->first()), ['quantity_made' => 5, 'outcome' => 'complete']);

    $destinations = fn () => collect(\App\Actions\Production\JobOrder\GetJobOrderDestinationAllocation::make()->outstanding($jobOrder->refresh()))->pluck('location_id')->all();

    $state = $transaction->state;
    $transaction->update(['state' => \App\Enums\Ordering\Transaction\TransactionStateEnum::HANDLING]);
    expect($destinations())->toBe([$bay->id]);

    $transaction->update(['state' => \App\Enums\Ordering\Transaction\TransactionStateEnum::DISPATCHED]);
    expect($destinations())->toBe([null]);

    $transaction->update(['state' => $state]);
});

test('a recipe change does not ask again for a step whose replaced step is already finished', function () {
    $pouring   = stepTestManufactureTask($this->production, 'POUR', 'Pouring');
    $labelling = stepTestManufactureTask($this->production, 'LABEL', 'Labelling');
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $madeItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    $newItem  = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 3]);
    ConfirmJobOrder::make()->action($jobOrder);
    $making = $madeItem->tasks()->first();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $making), ['quantity_made' => 5]);

    $newRecipe = [
        'artefacts' => [$this->artefact->id],
        'steps'     => [
            ['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 1],
            ['manufacture_task_id' => $labelling->id, 'position' => 2, 'units_per_artefact' => 1],
        ],
    ];
    SetArtefactsRecipe::make()->action($this->production, $newRecipe);

    $steps = $madeItem->tasks()->get();
    expect($steps->pluck('manufacture_task_id')->all())->toBe([$this->manufactureTask->id, $labelling->id])
        ->and($steps->last()->blockingStep($steps))->toBeNull()
        ->and($newItem->tasks()->pluck('manufacture_task_id')->all())->toBe([$pouring->id, $labelling->id]);

    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$this->artefact->id],
        'steps'     => [
            ['manufacture_task_id' => $labelling->id, 'position' => 1, 'units_per_artefact' => 1],
            ['manufacture_task_id' => $this->manufactureTask->id, 'position' => 2, 'units_per_artefact' => 1],
        ],
    ]);
    expect($madeItem->tasks()->where('manufacture_task_id', $labelling->id)->exists())->toBeTrue();

    $singleStepItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $singleStepItem->tasks()->where('manufacture_task_id', '!=', $this->manufactureTask->id)->delete();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $singleStepItem->tasks()->first()), ['quantity_made' => 2]);
    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$this->artefact->id],
        'steps'     => [['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 1]],
    ]);
    expect($singleStepItem->tasks()->where('manufacture_task_id', $pouring->id)->exists())->toBeTrue();

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('a step added to the recipe is not added to an open job whose later step already has work', function () {
    $packing   = stepTestManufactureTask($this->production, 'PACKL', 'Packing later');
    $shrinking = stepTestManufactureTask($this->production, 'SHRINKN', 'Shrinking new');
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $packing->id               => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder   = StoreJobOrder::make()->action($this->production, []);
    $packedItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);
    $madeItem   = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 3]);
    ConfirmJobOrder::make()->action($jobOrder);
    foreach ([$this->manufactureTask->id, $packing->id] as $taskId) {
        CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $packedItem->tasks()->where('manufacture_task_id', $taskId)->first()), ['quantity_made' => 4]);
    }
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $madeItem->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first()), ['quantity_made' => 3]);

    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$this->artefact->id],
        'steps'     => [
            ['manufacture_task_id' => $this->manufactureTask->id, 'position' => 1, 'units_per_artefact' => 1],
            ['manufacture_task_id' => $shrinking->id, 'position' => 2, 'units_per_artefact' => 1],
            ['manufacture_task_id' => $packing->id, 'position' => 3, 'units_per_artefact' => 1],
        ],
    ]);

    expect($packedItem->tasks()->where('manufacture_task_id', $shrinking->id)->exists())->toBeFalse()
        ->and($madeItem->tasks()->orderBy('position')->pluck('manufacture_task_id')->all())->toBe([$this->manufactureTask->id, $shrinking->id, $packing->id]);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('a step dropped from the recipe while a session was open on it leaves the job when that session closes with nothing made', function () {
    $mixing  = stepTestManufactureTask($this->production, 'MIXL', 'Mixing leftover');
    $filling = stepTestManufactureTask($this->production, 'FILLL', 'Filling leftover');
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $jobOrder    = StoreJobOrder::make()->action($this->production, []);
    $idleItem    = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);
    ConfirmJobOrder::make()->action($jobOrder);
    $idleSession   = StartManufactureTaskSession::make()->action($this->guest->getUser(), $idleItem->tasks()->first());
    $idleTaskId    = $idleSession->job_order_item_task_id;

    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$this->artefact->id],
        'steps'     => [
            ['manufacture_task_id' => $mixing->id, 'position' => 1, 'units_per_artefact' => 1],
            ['manufacture_task_id' => $filling->id, 'position' => 2, 'units_per_artefact' => 1],
        ],
    ]);
    expect($idleItem->tasks()->whereKey($idleTaskId)->exists())->toBeTrue();

    CloseManufactureTaskSession::make()->action($idleSession, ['quantity_made' => 0]);

    expect($idleItem->tasks()->pluck('manufacture_task_id')->all())->toBe([$mixing->id, $filling->id])
        ->and(ManufactureTaskSession::whereKey($idleSession->id)->exists())->toBeFalse();

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $workedJobOrder = StoreJobOrder::make()->action($this->production, []);
    $workedItem     = StoreJobOrderItem::make()->action($workedJobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);
    ConfirmJobOrder::make()->action($workedJobOrder);
    $workedTask    = $workedItem->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    $workedSession = StartManufactureTaskSession::make()->action($this->guest->getUser(), $workedTask);
    $this->artefact->manufactureTasks()->sync([$mixing->id => ['position' => 1, 'units_per_artefact' => 1]]);
    CloseManufactureTaskSession::make()->action($workedSession, ['quantity_made' => 2]);

    expect($workedTask->fresh())->not->toBeNull()
        ->and(ManufactureTaskSession::whereKey($workedSession->id)->exists())->toBeTrue();

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('a change of a step units per artefact reaches open job steps, worked or done too, and keeps what was recorded (HELP-5020)', function () {
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $jobOrder      = StoreJobOrder::make()->action($this->production, []);
    $untouchedItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 6]);
    $workedItem    = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 6]);
    $startedItem   = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 6]);
    ConfirmJobOrder::make()->action($jobOrder);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $workedItem->tasks()->first()), ['quantity_made' => 2]);
    $startedItem->tasks()->first()->update(['state' => \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::IN_PROGRESS]);

    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$this->artefact->id],
        'steps'     => [['manufacture_task_id' => $this->manufactureTask->id, 'position' => 1, 'units_per_artefact' => 0.5]],
    ]);

    expect((float) $untouchedItem->tasks()->first()->quantity_required)->toBe(3.0)
        ->and((float) $startedItem->tasks()->first()->quantity_required)->toBe(3.0)
        ->and((float) $workedItem->tasks()->first()->quantity_required)->toBe(3.0)
        ->and((float) $workedItem->tasks()->first()->quantity_made)->toBe(2.0);

    $setUnits = fn (float $units) => SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$this->artefact->id],
        'steps'     => [['manufacture_task_id' => $this->manufactureTask->id, 'position' => 1, 'units_per_artefact' => $units]],
    ]);
    $setUnits(1 / 3);
    expect($workedItem->tasks()->first()->state)->toBe(\App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::DONE);
    $setUnits(4);
    expect((float) $workedItem->tasks()->first()->quantity_required)->toBe(24.0)
        ->and((float) $workedItem->tasks()->first()->quantity_made)->toBe(2.0)
        ->and($workedItem->tasks()->first()->state)->toBe(\App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::IN_PROGRESS);

    $workedItem->update(['data' => array_merge($workedItem->data ?? [], ['carried_to' => $jobOrder->id])]);
    $setUnits(0.5);
    expect((float) $workedItem->tasks()->first()->quantity_required)->toBe(24.0)
        ->and((float) $untouchedItem->tasks()->first()->quantity_required)->toBe(3.0);

    $recipeStepId = $this->artefact->recipeStepOf($this->manufactureTask->id)->id;
    expect(\App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::make()->jobsKeepingTheirCount($this->artefact, [$recipeStepId => 1])->all())
        ->toContain($jobOrder->reference.' '.$this->artefact->code)
        ->and(\App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::make()->jobsKeepingTheirCount($this->artefact, [$recipeStepId => 0.5])->all())
        ->toBe([]);

    \App\Actions\Production\Artefact\AttachManufactureTaskToArtefact::make()->action($this->artefact, [
        'manufacture_task_id' => $this->manufactureTask->id,
        'units_per_artefact'  => 0.25,
    ]);

    expect((float) $untouchedItem->tasks()->first()->quantity_required)->toBe(1.5)
        ->and((float) $workedItem->tasks()->first()->quantity_required)->toBe(24.0);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('a recipe change that reaches open job orders names them, and those with work recorded, before it is saved', function () {
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $jobOrder   = StoreJobOrder::make()->action($this->production, []);
    $workedItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 6]);
    ConfirmJobOrder::make()->action($jobOrder);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $workedItem->tasks()->first()), ['quantity_made' => 2]);

    $generate = \App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::make();
    $label    = $jobOrder->reference.' '.$this->artefact->code;

    $stepKey  = ArtefactManufactureTask::key($this->manufactureTask->id, null);

    expect($generate->openJobsAffectedBy($this->artefact, [$stepKey => 1]))->toBeNull();

    $affected = $generate->openJobsAffectedBy($this->artefact, [$stepKey => 12]);
    expect($affected['open']->all())->toContain($label)
        ->and($affected['worked']->all())->toContain($label)
        ->and($affected['keeping']->all())->not->toContain($label)
        ->and(\App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::openJobsConfirmationMessage([$affected, null]))
        ->toContain($label)->toContain('ask for the new amount')
        ->and(\App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::openJobsConfirmationMessage([null]))->toBeNull();
});

test('a step counted in packs typed as a rounded fraction asks for whole packs', function () {
    expect(ArtefactManufactureTask::stepQuantity(60, '0.166700'))->toBe(10.0)
        ->and(ArtefactManufactureTask::stepQuantity(240, 0.3333))->toBe(80.0)
        ->and(ArtefactManufactureTask::artefactsIn(10, 0.1667))->toBe(60.0)
        ->and(ArtefactManufactureTask::artefactsIn(9, 0.1667))->toBe(54.0)
        ->and(ArtefactManufactureTask::exactUnits(0.4))->toBe(0.4)
        ->and(ArtefactManufactureTask::stepQuantity(5, 6))->toBe(30.0);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 0.1667]]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 60]);
    ConfirmJobOrder::make()->action($jobOrder);
    $step = $item->tasks()->first();

    expect((float) $step->quantity_required)->toBe(10.0);

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $step), ['quantity_made' => 10]);

    expect($step->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('a line packed in part trays is received in full, not one piece short', function () {
    foreach (range(1, 400) as $pieces) {
        expect(ArtefactManufactureTask::artefactsIn(ArtefactManufactureTask::stepQuantity($pieces, 0.0278), 0.0278))->toBe((float) $pieces);
    }
    expect(ArtefactManufactureTask::artefactsIn(18.19, 0.0278))->toBe(654.0)
        ->and(ArtefactManufactureTask::artefactsIn(2.9, 1))->toBe(2.0);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 0.0278]]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 655]);
    ConfirmJobOrder::make()->action($jobOrder);
    $step = $item->tasks()->first();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $step), ['quantity_made' => 18.194]);

    expect($step->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($step->artefactsIn())->toBe(655.0)
        ->and($item->refresh()->receivableQuantity())->toBe(655.0);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('jobs planned for a day name no operator, and a step given to an operator is theirs alone on the floor', function () {
    $packingTask = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $packingTask->id           => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $maker  = dayPlanOperator($this->organisation);
    $packer = dayPlanOperator($this->organisation);
    $today  = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);

    $nextPosition       = JobOrder::nextPlanPosition($this->production->id, $today);
    [$planned, $second] = \App\Actions\Production\JobOrder\StoreJobOrdersGroupedByArtisan::run($this->production, [
        ['artefact' => $this->artefact, 'quantity' => 2],
        ['artefact' => $this->artefact, 'quantity' => 3],
    ], null, $today);

    expect($planned->employee_id)->toBeNull()
        ->and($planned->planned_for->toDateString())->toBe($today)
        ->and([$planned->plan_position, $second->plan_position])->toBe([$nextPosition, $nextPosition + 1]);

    [$making, $packing] = $planned->jobOrderItems()->first()->tasks;

    patch(route('grp.models.job-order-item-task.assign', ['jobOrderItemTask' => $making->id]), ['employee_id' => $maker->id])->assertRedirect();
    patch(route('grp.models.job-order-item-task.assign', ['jobOrderItemTask' => $packing->id]), ['employee_id' => $packer->id])->assertRedirect();

    $operator = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $operator->employees()->attach($maker->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);
    $operator->givePermissionTo("productions_operations.{$this->production->id}.view");

    actingAs($operator);
    $operatorFloor = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props'];
    actingAs($this->guest->getUser());

    expect(collect($operatorFloor['tasks'])->pluck('id')->all())->toBe([$making->id])
        ->and($operatorFloor['tasks'][0]['is_mine'])->toBeTrue();

    expect(fn () => StartManufactureTaskSession::make()->action($operator, $packing->refresh()))
        ->toThrow(ValidationException::class, 'This job is not addressed to you');

    $session = StartManufactureTaskSession::make()->action($operator, $making->refresh());
    expect($planned->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => (float) $making->quantity_required]);

    $floor = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks']);
    expect($floor->firstWhere('id', $packing->id)['artisan'])->toBe($packer->contact_name);

    $plan = get(route('grp.org.productions.show.operations.day_plan', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props'];
    $rows = collect($plan['data']['data']);
    $row  = $rows->firstWhere('job_order_id', $planned->id);

    expect(array_column($row['steps'], 'operator'))->toBe([$maker->contact_name, $packer->contact_name])
        ->and($row['steps'][0]['state'])->toBe(JobOrderItemTaskStateEnum::DONE->value)
        ->and($row['is_carried_over'])->toBeFalse()
        ->and(array_column($rows->firstWhere('job_order_id', $second->id)['steps'], 'operator'))->toBe([null, null])
        ->and($plan['summary']['steps_unassigned'])->toBeGreaterThanOrEqual(2)
        ->and($plan['summary']['steps_done'])->toBeGreaterThanOrEqual(1);

    patch(route('grp.models.job-order-item-task.assign', ['jobOrderItemTask' => $packing->id]), ['employee_id' => null])->assertRedirect();
    expect($packing->refresh()->employee_id)->toBeNull();

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('a planned job not finished on its day stays on the plan until it is confirmed onto a day, and a carried job keeps its plan and operators', function () {
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $maker     = dayPlanOperator($this->organisation);
    $today     = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);
    $yesterday = \Illuminate\Support\Carbon::parse($today)->subDay()->toDateString();

    $jobOrder = StoreJobOrder::make()->action($this->production, ['planned_for' => $yesterday]);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    $task     = $item->tasks()->first();
    \App\Actions\Production\JobOrderItemTask\AssignJobOrderItemTask::make()->action($task, $maker->id);
    ConfirmJobOrder::make()->action($jobOrder);

    $planRow = fn (string $date, int $jobOrderId) => collect(
        get(route('grp.org.productions.show.operations.day_plan', [$this->organisation->slug, $this->production->slug, 'date' => $date]))->viewData('page')['props']['data']['data']
    )->firstWhere('job_order_id', $jobOrderId);

    expect($planRow($today, $jobOrder->id)['is_carried_over'])->toBeTrue()
        ->and($planRow($yesterday, $jobOrder->id))->not->toBeNull();

    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $task->refresh());
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 4, 'outcome' => 'carry_over']);

    $carried = JobOrder::find($item->refresh()->data['carried_to']);
    expect($carried->planned_for->toDateString())->toBe($yesterday)
        ->and($carried->plan_position)->toBe($jobOrder->plan_position)
        ->and($carried->jobOrderItems()->first()->tasks()->first()->employee_id)->toBe($maker->id)
        ->and($planRow($today, $jobOrder->id))->toBeNull()
        ->and($planRow($today, $carried->id)['is_carried_over'])->toBeTrue();

    patch(route('grp.models.job-order.update', ['jobOrder' => $carried->id]), ['planned_for' => $today])->assertRedirect();
    expect($carried->refresh()->planned_for->toDateString())->toBe($today)
        ->and($carried->plan_position)->toBeGreaterThanOrEqual(1)
        ->and($planRow($today, $carried->id)['is_carried_over'])->toBeFalse();

    patch(route('grp.models.job-order.update', ['jobOrder' => $carried->id]), ['planned_for' => null])->assertRedirect();
    expect($carried->refresh()->planned_for)->toBeNull()
        ->and($carried->plan_position)->toBeNull()
        ->and($planRow($today, $carried->id))->toBeNull();
});

test('an hourly mixing step is for its named artisans only, is recorded in kg, pays the base rate with no target and opens forming once some mix is made', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    $bandAttributes = ['group_id' => $this->production->group_id, 'organisation_id' => $this->production->organisation_id, 'effective_from' => now()->subYear()];
    $band0 = \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '0'], ['name' => 'Band 0', 'hourly_rate' => 12.71] + $bandAttributes);
    \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '1'], ['name' => 'Band 1', 'hourly_rate' => 13, 'target_multiplier' => 0.0001] + $bandAttributes);

    $suffix  = rand(10000, 99999);
    $mixTask = StoreManufactureTask::make()->action($this->production, [
        'code'              => 'MIX'.$suffix,
        'name'              => 'Mixing '.$suffix,
        'is_piece_rate'     => false,
        'is_recorded_in_kg' => true,
    ]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BOMB'.$suffix, 'name' => 'Bath bomb '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $mixTask->id               => ['position' => 1, 'units_per_artefact' => 0.1, 'standard_rate' => 5],
        $this->manufactureTask->id => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $floorUser = function () {
        $employee  = dayPlanOperator($this->organisation);
        $floorUser = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $floorUser->employees()->attach($employee->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);
        $floorUser->givePermissionTo("productions_operations.{$this->production->id}.view");

        return [$employee, $floorUser];
    };
    [$mixer, $mixerUser]       = $floorUser();
    [$pieceWorker, $pieceUser] = $floorUser();

    \Pest\Laravel\post(route('grp.models.manufacture_task.artisans.attach', [$mixTask->id]), ['employee_id' => $mixer->id])->assertRedirect();
    expect($mixTask->artisans()->pluck('employees.id')->all())->toBe([$mixer->id]);

    $steps = collect([300, 200, 100])->map(function (int $quantity) use ($artefact, $pieceWorker) {
        $jobOrder = StoreJobOrder::make()->action($this->production, ['employee_id' => $pieceWorker->id]);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => $quantity]);
        ConfirmJobOrder::make()->action($jobOrder);

        return $item->tasks()->orderBy('position')->get();
    });
    [[$mixA, $formingA], [$mixB], [$mixC, $formingC]] = $steps->map->all()->all();

    expect((float) $mixA->quantity_required)->toBe(30.0)
        ->and($mixA->packSize())->toBeNull()
        ->and($mixA->assigneeId())->toBeNull();

    $floorOf = function (\App\Models\SysAdmin\User $floorUser) use ($user) {
        actingAs($floorUser);
        $tasks = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks']);
        actingAs($user);

        return $tasks;
    };

    $mixIds = [$mixA->id, $mixB->id, $mixC->id];
    expect($floorOf($pieceUser)->whereIn('id', $mixIds))->toBeEmpty()
        ->and($floorOf($pieceUser)->pluck('id'))->toContain($formingA->id);

    $mixerFloor = $floorOf($mixerUser);
    expect($mixerFloor->whereIn('id', $mixIds)->pluck('id')->all())->toBe([$mixA->id])
        ->and(array_column($mixerFloor->firstWhere('id', $mixA->id)['combined'], 'id'))->toBe($mixIds)
        ->and($mixerFloor->pluck('id'))->not->toContain($formingA->id)
        ->and($mixerFloor->firstWhere('id', $mixA->id))->toMatchArray(['unit' => 'kg', 'kg_per_unit' => 0.1, 'pack_size' => null, 'can_start' => true, 'only_for' => [$mixer->contact_name]]);

    expect(fn () => StartManufactureTaskSession::make()->action($pieceUser, $mixA->refresh()))->toThrow(ValidationException::class, 'Only')
        ->and(fn () => StartManufactureTaskSession::make()->action($user, $formingA->refresh()))->toThrow(ValidationException::class, 'Finish');
    patch(route('grp.models.job-order-item-task.assign', ['jobOrderItemTask' => $mixA->id]), ['employee_id' => $pieceWorker->id])->assertSessionHasErrors('employee_id');

    \Pest\Laravel\post(route('grp.models.production.combined_task.store', ['production' => $this->production->id]), ['job_order_item_task_ids' => [$mixA->id, $mixB->id]])->assertSessionHasNoErrors();

    $session = StartManufactureTaskSession::make()->action($mixerUser, $mixA->refresh());
    $session->update(['started_at' => now()->subHours(2)]);
    $closed = CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 50.5])->refresh();

    expect($closed->standard_rate)->toBeNull()
        ->and($closed->is_under_target)->toBeFalse()
        ->and($closed->band_code)->toBe('0')
        ->and((float) $closed->bonus)->toBe(0.0)
        ->and((float) $closed->task_work_cost)->toBe(0.0)
        ->and((float) $closed->pay)->toBe(round(2 * (float) $band0->hourly_rate, 2))
        ->and((float) $mixA->refresh()->quantity_made)->toBe(30.0)
        ->and((float) $mixB->refresh()->quantity_made)->toBe(20.0)
        ->and((float) $mixC->refresh()->quantity_made)->toBe(0.5)
        ->and($mixA->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((int) $mixA->jobOrderItem->quantity)->toBe(300);

    $partial = StartManufactureTaskSession::make()->action($mixerUser, $mixC->refresh());
    CloseManufactureTaskSession::make()->action($partial, ['quantity_made' => 4]);
    expect($mixC->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS);

    $forming = StartManufactureTaskSession::make()->action($user, $formingC->refresh());
    expect($forming->job_order_item_task_id)->toBe($formingC->id);
    CloseManufactureTaskSession::make()->action($forming, ['quantity_made' => 1]);

    $planned     = StoreJobOrder::make()->action($this->production, ['employee_id' => $pieceWorker->id]);
    $plannedItem = StoreJobOrderItem::make()->action($planned, ['artefact_id' => $artefact->id, 'quantity' => 10]);
    $plannedMix  = $plannedItem->tasks()->orderBy('position')->first();
    expect($planned->refresh()->state)->toBe(JobOrderStateEnum::IN_PROCESS)
        ->and($floorOf($mixerUser)->first(fn (array $task) => $task['id'] == $plannedMix->id || in_array($plannedMix->id, array_column($task['combined'] ?? [], 'id')))['is_mine'] ?? null)->toBeTrue()
        ->and($floorOf($pieceUser)->pluck('id'))->not->toContain($plannedMix->id);
    $plannedSession = StartManufactureTaskSession::make()->action($mixerUser, $plannedMix);
    expect($planned->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED);
    CloseManufactureTaskSession::make()->action($plannedSession, ['quantity_made' => 1]);

    \Pest\Laravel\delete(route('grp.models.manufacture_task.artisans.detach', [$mixTask->id, $mixer->id]))->assertRedirect();
    expect($mixTask->artisans()->count())->toBe(0)
        ->and($mixA->refresh()->assigneeId())->toBe($pieceWorker->id);
});

test('an hourly step with a target shows no pay bands on the recipe and keeps its mix batch on the showcase (HELP-5207)', function () {
    $bandAttributes = ['group_id' => $this->production->group_id, 'organisation_id' => $this->production->organisation_id, 'effective_from' => now()->subYear()];
    \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '0'], ['name' => 'Band 0', 'hourly_rate' => 12.71] + $bandAttributes);
    \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '1'], ['name' => 'Band 1', 'hourly_rate' => 13, 'target_multiplier' => 1.025] + $bandAttributes);

    $suffix   = rand(10000, 99999);
    $mixTask  = StoreManufactureTask::make()->action($this->production, ['code' => 'MXH'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'MMH'.$suffix, 'name' => 'Mint '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $mixTask->id               => ['position' => 1, 'units_per_artefact' => 0.060256, 'standard_rate' => 112.8, 'mix_batch_kg' => 28.2],
        $this->manufactureTask->id => ['position' => 2, 'units_per_artefact' => 1, 'standard_rate' => 50],
    ]);

    $recipe = collect(GetArtefactManufactureTasks::run($artefact->refresh())['recipe'])->keyBy('id');
    $mix    = collect(\App\Actions\Production\Artefact\UI\GetArtefactShowcase::make()->handle($artefact)['manufacture_tasks'])->firstWhere('id', $mixTask->id);

    expect($recipe[$mixTask->id]['targets'])->toBe([])
        ->and($recipe[$mixTask->id]['is_piece_rate'])->toBeFalse()
        ->and((float) $recipe[$mixTask->id]['units_per_artefact'])->toBe(0.060256)
        ->and($recipe[$this->manufactureTask->id]['targets'])->not->toBeEmpty()
        ->and((float) $mix['mix_batch_kg'])->toBe(28.2)
        ->and(collect(\App\Actions\Production\Artefact\GetArtefactDevelopmentProposal::run($artefact)['steps'])->pluck('mix_batch_kg')->all())->toBe([28.2, null]);
});

test('a mix with a batch size is asked and recorded in whole batches, rounded on the combined total, without growing the job', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix  = rand(10000, 99999);
    $mixTask = StoreManufactureTask::make()->action($this->production, [
        'code'              => 'MXB'.$suffix,
        'name'              => 'Mixing '.$suffix,
        'is_piece_rate'     => false,
        'is_recorded_in_kg' => true,
    ]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BB'.$suffix, 'name' => 'Bath bomb '.$suffix]);
    $artefact->manufactureTasks()->sync([$mixTask->id => ['position' => 1, 'units_per_artefact' => 0.1]]);

    \Pest\Laravel\post(route('grp.models.artefact.manufacture-task.attach', ['artefact' => $artefact->id]), ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => 0.1, 'mix_batch_kg' => 30])
        ->assertSessionHasErrors('mix_batch_kg');
    \Pest\Laravel\post(route('grp.models.artefact.manufacture-task.attach', ['artefact' => $artefact->id]), ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => 0.1, 'mix_batch_kg' => 50])
        ->assertSessionHasNoErrors();
    expect($artefact->manufactureTasks()->first()->pivot->mix_batch_kg)->toBe(50.0);

    [$mixA, $mixB] = collect([541, 400])->map(function (int $quantity) use ($artefact) {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => $quantity]);
        ConfirmJobOrder::make()->action($jobOrder);

        return $item->tasks()->first();
    })->all();
    expect((float) $mixA->quantity_required)->toBe(54.1)
        ->and($mixA->mixBatchKg())->toBe(50.0);

    \Pest\Laravel\post(route('grp.models.production.combined_task.store', ['production' => $this->production->id]), ['job_order_item_task_ids' => [$mixA->id, $mixB->id]])->assertSessionHasNoErrors();
    $floorTask = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks'])
        ->first(fn (array $task) => in_array($mixA->id, array_column($task['combined'] ?? [], 'id')));
    expect($floorTask)->toMatchArray(['mix_batch_kg' => 50, 'quantity_required' => 94.1])
        ->and($floorTask['steps'][0])->toMatchArray(['unit' => 'kg', 'mix_batch_kg' => 50]);

    $jobOrderLine = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $mixA->jobOrder->slug]))
        ->viewData('page')['props']['items'])->first();
    expect($jobOrderLine['tasks'][0])->toMatchArray(['quantity_required' => 54.1, 'unit' => 'kg', 'mix_batch_kg' => 50, 'shared_mix' => ['lines' => 2, 'mixes' => 2, 'kg' => 100.0]])
        ->and($jobOrderLine['whole_mixes'])->toBe(['mix_kg' => 50.0, 'pieces_per_mix' => 500, 'suggested_quantity' => null, 'shared' => true]);

    $boardUrl = route('grp.org.productions.show.to_produce.index', [$this->organisation->slug, $this->production->slug]);
    $board    = get($boardUrl)->viewData('page');
    $options  = get($boardUrl, ['X-Inertia' => 'true', 'X-Inertia-Version' => $board['version'], 'X-Inertia-Partial-Component' => $board['component'], 'X-Inertia-Partial-Data' => 'manualJobOrder'])
        ->assertOk()->json('props.manualJobOrder.artefacts');
    expect($options)->toBeArray()
        ->and(collect($options)->flatMap(fn (array $option) => $option['steps'])->every(fn (array $step) => array_key_exists('mix', $step)))->toBeTrue();

    $session = StartManufactureTaskSession::make()->action($user, $mixA->refresh());
    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 94.1]))->toThrow(ValidationException::class, 'whole batches of 50 kg');
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 100]);

    expect((float) $mixA->refresh()->quantity_made + (float) $mixB->refresh()->quantity_made)->toBe(94.1)
        ->and(\App\Actions\Production\JobOrderItemTask\ShareMixPool::make()->leftovers($this->production->id, $session->refresh()->mix_pool_key)->sum('leftover_kg'))->toBe(5.9)
        ->and($mixA->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($mixB->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((int) $mixA->jobOrderItem->quantity)->toBe(541)
        ->and((int) $mixB->jobOrderItem->quantity)->toBe(400);

    $soloOrder = StoreJobOrder::make()->action($this->production, []);
    $soloItem  = StoreJobOrderItem::make()->action($soloOrder, ['artefact_id' => $artefact->id, 'quantity' => 900]);
    ConfirmJobOrder::make()->action($soloOrder);
    $solo        = StartManufactureTaskSession::make()->action($user, $soloItem->tasks()->first());
    $soloSession = CloseManufactureTaskSession::make()->action($solo, ['quantity_made' => 100]);
    expect(fn () => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($soloSession, ['quantity_made' => 75], 'Supervisor'))->toThrow(ValidationException::class, 'whole batches of 50 kg');
    expect((float) \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($soloSession, ['quantity_made' => 50], 'Supervisor')->quantity_made)->toBe(50.0);
});

test('HELP-4232 a mix batch size is set on the kg steps of many artefacts at once, and the floor counts a pack step in packs', function () {
    $suffix   = rand(10000, 99999);
    $mixTask  = StoreManufactureTask::make()->action($this->production, ['code' => 'MXS'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $packTask = StoreManufactureTask::make()->action($this->production, ['code' => 'PKS'.$suffix, 'name' => 'Packing '.$suffix, 'is_piece_rate' => true]);
    $artefacts = collect(['A', 'B'])->map(function (string $letter) use ($suffix, $mixTask, $packTask) {
        $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'MB'.$letter.$suffix, 'name' => 'Bath bomb '.$letter.$suffix]);
        $artefact->manufactureTasks()->sync([
            $mixTask->id  => ['position' => 1, 'units_per_artefact' => 0.141],
            $packTask->id => ['position' => 2, 'units_per_artefact' => 0.1667],
        ]);

        return $artefact;
    });
    $mixBatchOf = fn ($artefact, $task) => ArtefactManufactureTask::where('artefact_id', $artefact->id)->where('manufacture_task_id', $task->id)->value('mix_batch_kg');

    \Pest\Laravel\post(route('grp.models.production.artefacts.set_mix_batch', [$this->production->id]), ['artefacts' => $artefacts->pluck('id')->all(), 'mix_batch_kg' => 30])
        ->assertSessionHasErrors('mix_batch_kg');
    \Pest\Laravel\post(route('grp.models.production.artefacts.set_mix_batch', [$this->production->id]), ['artefacts' => $artefacts->pluck('id')->all(), 'mix_batch_kg' => 50])
        ->assertSessionHasNoErrors();
    expect($mixBatchOf($artefacts[0], $mixTask))->toBe(50.0)
        ->and($mixBatchOf($artefacts[1], $mixTask))->toBe(50.0)
        ->and($mixBatchOf($artefacts[0], $packTask))->toBeNull();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefacts[0]->id, 'quantity' => 80]);
    ConfirmJobOrder::make()->action($jobOrder);
    $pack = $item->tasks()->where('manufacture_task_id', $packTask->id)->first();
    expect((float) $pack->quantity_required)->toBe(13.333);

    $floorTask = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks'])
        ->first(fn (array $task) => in_array($pack->id, array_column($task['steps'], 'id')));
    expect(collect($floorTask['steps'])->firstWhere('id', $pack->id)['pack_size'])->toBe(6)
        ->and(collect($floorTask['steps'])->firstWhere('id', $item->tasks()->where('manufacture_task_id', $mixTask->id)->value('id'))['mix_batch_kg'])->toBe(50.0);

    \Pest\Laravel\post(route('grp.models.production.artefacts.set_mix_batch', [$this->production->id]), ['artefacts' => [$artefacts[1]->id], 'mix_batch_kg' => null])
        ->assertSessionHasNoErrors();
    expect($mixBatchOf($artefacts[1], $mixTask))->toBeNull()
        ->and($mixBatchOf($artefacts[0], $mixTask))->toBe(50.0);

    $pourTask = StoreManufactureTask::make()->action($this->production, ['code' => 'PRS'.$suffix, 'name' => 'Pouring '.$suffix, 'is_piece_rate' => true]);
    $artefacts[1]->manufactureTasks()->sync([
        $pourTask->id => ['position' => 1, 'units_per_artefact' => 8, 'unit_name' => 'melts'],
        $packTask->id => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    $boxes = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefacts[1]->id, 'quantity' => 40]);
    $printed = \App\Actions\Production\JobOrder\PdfJobOrder::make();
    expect($printed->lineSteps(collect([$item->refresh()])))->toBe([
        ['name' => 'Mixing '.$suffix, 'quantity' => '11.28 kg'],
        ['name' => 'Packing '.$suffix, 'quantity' => '13 + 2 loose packs of 6 (80 pieces)'],
    ])
        ->and($printed->lineSteps(collect([$boxes->refresh()])))->toBe([
            ['name' => 'Pouring '.$suffix, 'quantity' => '320 melts (8 per unit)'],
            ['name' => 'Packing '.$suffix, 'quantity' => '40 pieces'],
        ]);
    get(route('grp.org.productions.show.operations.job-orders.pdf', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))->assertOk();
});

test('HELP-4279 a mix is made in 56.4 kg batches, and the production manager keeps the list of batch sizes', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix   = rand(10000, 99999);
    $mixTask  = StoreManufactureTask::make()->action($this->production, ['code' => 'MXD'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BD'.$suffix, 'name' => 'Bath bomb '.$suffix]);
    $artefact->manufactureTasks()->sync([$mixTask->id => ['position' => 1, 'units_per_artefact' => 0.1]]);

    expect($this->production->refresh()->mixBatchSizesKg())->toContain(56.4);
    \Pest\Laravel\post(route('grp.models.production.artefacts.set_mix_batch', [$this->production->id]), ['artefacts' => [$artefact->id], 'mix_batch_kg' => 56.4])
        ->assertSessionHasNoErrors();
    expect($artefact->manufactureTasks()->first()->pivot->mix_batch_kg)->toBe(56.4);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 1500]);
    ConfirmJobOrder::make()->action($jobOrder);
    $mix = $item->tasks()->first();
    expect($mix->mixBatchKg())->toBe(56.4);

    $session = StartManufactureTaskSession::make()->action($user, $mix);
    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 150]))->toThrow(ValidationException::class, 'whole batches of 56.4 kg, enter 56.4, 112.8, 169.2');
    expect((float) CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 169.2])->quantity_made)->toBe(169.2);

    \Pest\Laravel\patch(route('grp.models.production.mix_batch_sizes.update', [$this->production->id]), ['sizes' => [50, 0]])
        ->assertSessionHasErrors('sizes.1');
    \Pest\Laravel\patch(route('grp.models.production.mix_batch_sizes.update', [$this->production->id]), ['sizes' => [56.4, 30, 50]])
        ->assertSessionHasNoErrors();
    expect($this->production->refresh()->mixBatchSizesKg())->toBe([30.0, 50.0, 56.4]);

    \Pest\Laravel\post(route('grp.models.artefact.manufacture-task.attach', ['artefact' => $artefact->id]), ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => 0.1, 'mix_batch_kg' => 25, 'confirm_open_jobs' => true])
        ->assertSessionHasErrors('mix_batch_kg');
    \Pest\Laravel\post(route('grp.models.artefact.manufacture-task.attach', ['artefact' => $artefact->id]), ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => 0.1, 'mix_batch_kg' => 30, 'confirm_open_jobs' => true])
        ->assertSessionHasNoErrors();
    expect($artefact->manufactureTasks()->first()->pivot->mix_batch_kg)->toBe(30.0);

    \Pest\Laravel\patch(route('grp.models.production.mix_batch_sizes.update', [$this->production->id]), ['sizes' => [25, 50, 56.4]])
        ->assertSessionHasNoErrors();
});

test('a mix entered on Making by mistake is moved to the mix step and Making goes back to do', function () {
    $user = auth()->user();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix     = rand(10000, 99999);
    $makingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'MK'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $mixTask    = StoreManufactureTask::make()->action($this->production, ['code' => 'MX'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $artefact   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'SALT'.$suffix, 'name' => 'Salt '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $makingTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $mixTask->id    => ['position' => 2, 'units_per_artefact' => 0.56],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 180]);
    ConfirmJobOrder::make()->action($jobOrder);
    $making = $item->tasks()->where('manufacture_task_id', $makingTask->id)->first();
    $mix    = $item->tasks()->where('manufacture_task_id', $mixTask->id)->first();

    $floorTask = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks'])
        ->firstWhere('id', $making->id);
    expect($floorTask['is_piece_rate'])->toBeTrue();

    $session = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 180]);
    expect($making->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    $artisansSession = collect(get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['artisans'])
        ->flatMap(fn (array $artisan) => collect($artisan['jobs'] ?? [])->flatMap(fn (array $job) => collect($job['steps'] ?? [])->flatMap(fn (array $step) => $step['sessions'])))
        ->firstWhere('id', $session->id);
    $targets = get(route($artisansSession['move_targets_route']['name'], $artisansSession['move_targets_route']['parameters']))->assertOk()->json();
    expect($targets[0]['label'])->toBe($jobOrder->reference.' · SALT'.$suffix)
        ->and($targets[0]['items'])->toHaveCount(1)
        ->and($targets[0]['items'][0])->toMatchArray(['id' => $mix->id, 'unit' => 'kg', 'quantity_left' => 100.8]);

    \App\Actions\Production\Artefact\AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $makingTask->id, 'position' => 1, 'units_per_artefact' => 0.3333]);
    expect((float) $making->refresh()->quantity_required)->toBe(60.0);
    $making->update(['quantity_required' => 180]);

    $correct = fn (array $data) => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($session->refresh(), $data, 'Supervisor');
    expect(fn () => $correct(['quantity_made' => 100.8, 'job_order_item_task_id' => $mix->id]))->toThrow(ValidationException::class, 'Say why the entry moves');

    $moved = $correct(['quantity_made' => 100.8, 'job_order_item_task_id' => $mix->id, 'reason' => 'Mix entered on Making']);

    expect($moved->job_order_item_task_id)->toBe($mix->id)
        ->and($moved->manufacture_task_id)->toBe($mixTask->id)
        ->and((float) $moved->quantity_made)->toBe(100.8)
        ->and($moved->standard_rate)->toBeNull()
        ->and((float) $making->refresh()->quantity_made)->toBe(0.0)
        ->and((float) $making->quantity_required)->toBe(60.0)
        ->and($making->state)->toBe(JobOrderItemTaskStateEnum::TODO)
        ->and((float) $mix->refresh()->quantity_made)->toBe(100.8)
        ->and($mix->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($jobOrder->refresh()->data['corrections'][0])->toMatchArray(['from_step' => 'Making '.$suffix, 'step' => 'Mixing '.$suffix, 'from' => 180.0, 'to' => 100.8, 'reason' => 'Mix entered on Making', 'by' => 'Supervisor'])
        ->and($jobOrder->data['corrections'][0])->not->toHaveKeys(['from_job', 'line_to']);

    $making->update(['quantity_required' => 40]);
    expect((float) $making->comeDownToLine()->quantity_required)->toBe(40.0);
});

test('a supervisor moves an entry recorded on the wrong line to the line really made, growing it back when it was closed short (HELP-4526)', function () {
    $user = auth()->user();
    \App\Models\Production\ManufactureBreak::where('user_id', $user->id)->delete();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    ensurePayBandZero($this->production);

    $suffix     = rand(10000, 99999);
    $makingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'MV'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $newArtefact = function (string $code, int $target) use ($makingTask) {
        $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code, 'name' => $code]);
        $artefact->manufactureTasks()->sync([$makingTask->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => $target]]);

        return $artefact;
    };
    $fsbs01  = $newArtefact('FSBS01-'.$suffix, 100);
    $fsbs05  = $newArtefact('FSBS05-'.$suffix, 30);
    $mixTask = StoreManufactureTask::make()->action($this->production, ['code' => 'MVX'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $fsbs05->manufactureTasks()->sync([
        $mixTask->id    => ['position' => 1, 'units_per_artefact' => 0.5],
        $makingTask->id => ['position' => 2, 'units_per_artefact' => 1, 'standard_rate' => 30],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $line01   = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $fsbs01->id, 'quantity' => 180]);
    $line05   = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $fsbs05->id, 'quantity' => 180]);
    ConfirmJobOrder::make()->action($jobOrder);
    $step01 = $line01->tasks()->first();
    $mix05  = $line05->tasks()->where('manufacture_task_id', $mixTask->id)->first();
    $step05 = $line05->tasks()->where('manufacture_task_id', $makingTask->id)->first();

    $closeAfterAnHour = function ($step, float $made, array $extra = [], int $hours = 1) use ($user) {
        $session = StartManufactureTaskSession::make()->action($user, $step->refresh());
        $session->update(['started_at' => now()->subHours($hours)]);

        return CloseManufactureTaskSession::make()->action($session, ['quantity_made' => $made] + $extra)->refresh();
    };

    $closeAfterAnHour($mix05, 90);
    $closeAfterAnHour($step05, 120, [], 4);
    $wrong = $closeAfterAnHour($step01, 42);
    $closeAfterAnHour($step05, 21, ['outcome' => 'complete']);

    expect((int) $line05->refresh()->quantity)->toBe(141)
        ->and((float) $step05->refresh()->quantity_made)->toBe(141.0)
        ->and($step05->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $mix05->refresh()->quantity_required)->toBe(70.5)
        ->and((float) $wrong->standard_rate)->toBe(100.0)
        ->and($wrong->is_under_target)->toBeTrue();

    $otherJob  = StoreJobOrder::make()->action($this->production, []);
    $otherStep = StoreJobOrderItem::make()->action($otherJob, ['artefact_id' => $fsbs05->id, 'quantity' => 5])->tasks()->where('manufacture_task_id', $makingTask->id)->first();
    ConfirmJobOrder::make()->action($otherJob);

    $targets = collect(\App\Actions\Production\ManufactureTaskSession\Json\GetManufactureTaskSessionMoveTargets::make()->handle($wrong));
    expect($targets->first()['label'])->toBe($jobOrder->reference.' · FSBS05-'.$suffix)
        ->and(collect($targets->first()['items'])->firstWhere('id', $step05->id))->toMatchArray(['quantity_left' => 0.0, 'line_quantity' => 141, 'can_grow' => true])
        ->and($targets->flatMap(fn (array $group) => collect($group['items'])->pluck('id')))->toContain($otherStep->id)
        ->not->toContain($step01->id);

    $correct = fn (array $data) => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($wrong->refresh(), $data, 'Martina');
    expect(fn () => $correct(['quantity_made' => 39, 'job_order_item_task_id' => $step05->id]))->toThrow(ValidationException::class, 'Say why the entry moves');

    $otherProduction = StoreProduction::make()->action($this->organisation, ['code' => 'MV'.$suffix, 'name' => 'Other '.$suffix]);
    $foreignTask     = StoreManufactureTask::make()->action($otherProduction, ['code' => 'FX'.$suffix, 'name' => 'Foreign '.$suffix, 'is_piece_rate' => true]);
    $foreignArtefact = StoreArtefact::make()->action($otherProduction, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FX'.$suffix, 'name' => 'FX'.$suffix]);
    $foreignArtefact->manufactureTasks()->sync([$foreignTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $foreignJob  = StoreJobOrder::make()->action($otherProduction, []);
    $foreignStep = StoreJobOrderItem::make()->action($foreignJob, ['artefact_id' => $foreignArtefact->id, 'quantity' => 50])->tasks()->first();
    expect(fn () => $correct(['quantity_made' => 39, 'job_order_item_task_id' => $foreignStep->id, 'reason' => 'x']))->toThrow(ValidationException::class, 'open job line of this production');

    $draftJob = StoreJobOrder::make()->action($this->production, []);
    $draftStep = StoreJobOrderItem::make()->action($draftJob, ['artefact_id' => $fsbs01->id, 'quantity' => 50])->tasks()->first();
    expect(fn () => $correct(['quantity_made' => 39, 'job_order_item_task_id' => $draftStep->id, 'reason' => 'x']))->toThrow(ValidationException::class, 'not on the floor');

    $receivedJob  = StoreJobOrder::make()->action($this->production, []);
    $receivedLine = StoreJobOrderItem::make()->action($receivedJob, ['artefact_id' => $fsbs05->id, 'quantity' => 50]);
    ConfirmJobOrder::make()->action($receivedJob);
    $receivedLine->update(['quantity_received' => 10]);
    expect(fn () => $correct(['quantity_made' => 39, 'job_order_item_task_id' => $receivedLine->tasks()->first()->id, 'reason' => 'x']))->toThrow(ValidationException::class, 'already being received');

    $fastBand = \App\Models\Production\ManufacturePayBand::create(['group_id' => $this->production->group_id, 'organisation_id' => $this->production->organisation_id, 'production_id' => $this->production->id, 'code' => 'T6', 'name' => 'HELP-4526 band', 'hourly_rate' => 99.99, 'target_multiplier' => 1.3, 'effective_from' => $wrong->ended_at, 'effective_to' => $wrong->ended_at->copy()->addSecond()]);
    $moved    = $correct(['quantity_made' => 39, 'job_order_item_task_id' => $step05->id, 'reason' => 'FSBS-05 work entered on FSBS-01']);


    expect($moved->job_order_item_task_id)->toBe($step05->id)
        ->and((float) $moved->quantity_made)->toBe(39.0)
        ->and((float) $moved->standard_rate)->toBe(30.0)
        ->and($moved->is_under_target)->toBeFalse()
        ->and((float) $moved->hours)->toEqualWithDelta(1.0, 0.001)
        ->and($wrong->band_code)->not->toBe('T6')
        ->and($moved->band_code)->toBe('T6')
        ->and((float) $moved->pay)->toEqualWithDelta(99.99, 0.1)
        ->and((int) $line05->refresh()->quantity)->toBe(180)
        ->and((float) $step05->refresh()->quantity_made)->toBe(180.0)
        ->and((float) $step05->quantity_required)->toBe(180.0)
        ->and($step05->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $mix05->refresh()->quantity_required)->toBe(70.5)
        ->and($mix05->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((int) $line01->refresh()->quantity)->toBe(180)
        ->and((float) $step01->refresh()->quantity_made)->toBe(0.0)
        ->and($step01->state)->toBe(JobOrderItemTaskStateEnum::TODO)
        ->and(collect($jobOrder->refresh()->data['corrections'])->last())->toMatchArray([
            'session_id'         => $moved->id,
            'from_artefact_code' => 'FSBS01-'.$suffix,
            'artefact_code'      => 'FSBS05-'.$suffix,
            'from'               => 42.0,
            'to'                 => 39.0,
            'line_from'          => 141,
            'line_to'            => 180,
            'reason'             => 'FSBS-05 work entered on FSBS-01',
            'by'                 => 'Martina',
        ]);

    $acrossJobs = $correct(['quantity_made' => 5, 'job_order_item_task_id' => $otherStep->id, 'reason' => 'Was the other job']);
    expect($acrossJobs->job_order_item_task_id)->toBe($otherStep->id)
        ->and((float) $otherStep->refresh()->quantity_made)->toBe(5.0)
        ->and((float) $step05->refresh()->quantity_made)->toBe(141.0)
        ->and((float) $step05->quantity_required)->toBe(141.0)
        ->and($step05->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((int) $line05->refresh()->quantity)->toBe(141)
        ->and($jobOrder->refresh()->data['line_growths'] ?? [])->toBe([])
        ->and(collect($jobOrder->data['corrections'])->last())->toMatchArray(['from_job' => $jobOrder->reference, 'to_job' => $otherJob->reference, 'reason' => 'Was the other job'])
        ->and(collect($otherJob->refresh()->data['corrections'])->last())->toMatchArray(['from_job' => $jobOrder->reference, 'to_job' => $otherJob->reference, 'to' => 5.0]);
});

test('an entry with a manager authorised extra moves to the job really made, and the extra comes off the job it was entered on (HELP-4589)', function () {
    $user = auth()->user();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    ensurePayBandZero($this->production);

    $suffix     = rand(10000, 99999);
    $makingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'OM'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $newLine    = function (string $code, int $quantity) use ($makingTask) {
        $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code, 'name' => $code]);
        $artefact->manufactureTasks()->sync([$makingTask->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 30]]);
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $line     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => $quantity]);
        ConfirmJobOrder::make()->action($jobOrder);

        return [$jobOrder, $line, $line->tasks()->first()];
    };
    [$rightJob, $rightLine, $rightStep] = $newLine('ACD06-'.$suffix, 15);
    [$wrongJob, $wrongLine, $wrongStep] = $newLine('ACDR01-'.$suffix, 20);

    $done = StartManufactureTaskSession::make()->action($user, $rightStep);
    $done->update(['started_at' => now()->subHour()]);
    CloseManufactureTaskSession::make()->action($done, ['quantity_made' => 15]);

    $wrong = StartManufactureTaskSession::make()->action($user, $wrongStep);
    $wrong->update(['quantity_made' => 27, 'state' => ManufactureTaskSessionStateEnum::CLOSED, 'started_at' => now()->subHour(), 'ended_at' => now()]);
    $wrongStep->update(['quantity_required' => 27]);
    $wrongLine->update(['quantity' => 27]);
    $wrongJob->update(['data' => array_merge($wrongJob->data ?? [], ['overproductions' => [['session_id' => $wrong->id, 'quantity' => 7, 'manager' => 'Cornelius']]])]);
    \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($wrongStep->refresh());

    $move = fn (ManufactureTaskSession $session, $step, float $quantity) => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($session->refresh(), ['quantity_made' => $quantity, 'job_order_item_task_id' => $step->id, 'reason' => 'ACD-06 made, entered on ACDR-01'], 'Martina');

    $wrongJob->update(['data' => array_merge($wrongJob->data, ['overproductions' => [['session_id' => $wrong->id, 'quantity' => 7, 'taken_off_lines' => [$rightLine->id => 2]]]])]);
    expect(fn () => $move($wrong, $rightStep, 27))->toThrow(ValidationException::class, 'was taken off '.$rightJob->reference);
    $wrongJob->update(['data' => array_merge($wrongJob->data, ['overproductions' => [['session_id' => $wrong->id, 'quantity' => 7, 'manager' => 'Cornelius']]])]);

    $moved = $move($wrong, $rightStep, 27);

    expect($moved->job_order_item_task_id)->toBe($rightStep->id)
        ->and((float) $moved->hours)->toEqualWithDelta(1.0, 0.001)
        ->and((int) $rightLine->refresh()->quantity)->toBe(42)
        ->and((float) $rightStep->refresh()->quantity_made)->toBe(42.0)
        ->and($rightStep->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((int) $wrongLine->refresh()->quantity)->toBe(20)
        ->and((float) $wrongStep->refresh()->quantity_made)->toBe(0.0)
        ->and((float) $wrongStep->quantity_required)->toBe(20.0)
        ->and($wrongStep->state)->toBe(JobOrderItemTaskStateEnum::TODO)
        ->and($wrongJob->refresh()->data['overproductions'])->toBe([])
        ->and(collect($wrongJob->data['corrections'])->last())->toMatchArray(['authorised_extra_removed' => 7.0, 'from_job' => $wrongJob->reference, 'to_job' => $rightJob->reference, 'line_from' => 15, 'line_to' => 42])
        ->and(collect($rightJob->refresh()->data['line_growths'])->last())->toMatchArray(['session_id' => $wrong->id, 'from' => 15, 'to' => 42]);

    $packingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'OP'.$suffix, 'name' => 'Packing '.$suffix, 'is_piece_rate' => true]);
    $twoSteps    = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'TWO-'.$suffix, 'name' => 'TWO-'.$suffix]);
    $twoSteps->manufactureTasks()->sync([
        $makingTask->id  => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 30],
        $packingTask->id => ['position' => 2, 'units_per_artefact' => 1, 'standard_rate' => 30],
    ]);
    $sameJob  = StoreJobOrder::make()->action($this->production, []);
    $sameLine = StoreJobOrderItem::make()->action($sameJob, ['artefact_id' => $twoSteps->id, 'quantity' => 20]);
    ConfirmJobOrder::make()->action($sameJob);
    $making  = $sameLine->tasks()->where('manufacture_task_id', $makingTask->id)->first();
    $packing = $sameLine->tasks()->where('manufacture_task_id', $packingTask->id)->first();

    $onMaking = StartManufactureTaskSession::make()->action($user, $making);
    $onMaking->update(['quantity_made' => 27, 'state' => ManufactureTaskSessionStateEnum::CLOSED, 'started_at' => now()->subHour(), 'ended_at' => now()]);
    $making->update(['quantity_required' => 27]);
    $packing->update(['quantity_required' => 27]);
    $sameLine->update(['quantity' => 27]);
    $sameJob->update(['data' => array_merge($sameJob->data ?? [], ['overproductions' => [['session_id' => $onMaking->id, 'quantity' => 7]]])]);
    \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($making->refresh());

    $move($onMaking, $packing, 27);
    expect((int) $sameLine->refresh()->quantity)->toBe(27)
        ->and((float) $packing->refresh()->quantity_made)->toBe(27.0)
        ->and($sameJob->refresh()->data['overproductions'][0]['quantity'])->toEqual(7);
});

test('the day plan lists the materials its open steps need, the check asks the warehouse in whole boxes, and the warehouse walks them to the factory location', function () {
    $packingTask = stepTestManufactureTask($this->production);
    $warehouse   = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-MAT', 'name' => 'Materials warehouse']);
    $area        = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-MAT', 'name' => 'Materials area']);
    $newLocation = fn (string $code) => \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => $code, 'name' => $code] + \App\Models\Inventory\Location::factory()->definition());
    $shelf       = $newLocation('MAT-SHELF');
    $factory     = $newLocation('MAT-FACTORY');
    $goodsIn     = $newLocation('MAT-GOODS-IN');

    $productOrgStock = labelTestOrgStock($this->organisation, $this->group);
    $artefact        = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'MATCHECK', 'name' => 'Checked artefact', 'org_stock_id' => $productOrgStock->id]);
    $artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $packingTask->id           => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $material = function (string $code, ManufactureTask $step, int $packedIn, float $shelfSkos) use ($artefact, $shelf) {
        $orgStock = labelTestOrgStock($this->organisation, $this->group);
        $orgStock->update(['packed_in' => $packedIn]);
        $rawMaterial = StoreRawMaterial::make()->action($this->production, [
            'type'        => RawMaterialTypeEnum::CONSUMABLE->value,
            'state'       => RawMaterialStateEnum::ORPHAN->value,
            'code'        => $code,
            'description' => $code,
            'unit'        => RawMaterialUnitEnum::UNIT->value,
            'unit_cost'   => 1,
        ]);
        UpdateRawMaterial::make()->action($rawMaterial, ['org_stock_id' => $orgStock->id]);
        AttachRawMaterialToRecipeStep::make()->action(
            ArtefactManufactureTask::where('artefact_id', $artefact->id)->where('manufacture_task_id', $step->id)->first(),
            ['raw_material_id' => $rawMaterial->id, 'quantity_per_unit' => 1]
        );
        $shelfStock = \App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock::make()->action($orgStock, $shelf, ['type' => \App\Enums\Inventory\LocationStock\LocationStockTypeEnum::PICKING]);
        \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::make()->action($orgStock, $shelf, [
            'quantity' => $shelfSkos,
            'type'     => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PURCHASE,
        ]);

        return [$rawMaterial, $orgStock, $shelfStock->refresh()];
    };
    [$bottle, $bottleStock, $bottleShelf] = $material('MAT-BOTTLE', $this->manufactureTask, 1, 1000);
    [$box, $boxStock, $boxShelf]          = $material('MAT-BOX', $packingTask, 50, 10);

    $today = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);
    $this->production->update(['factory_location_id' => null]);
    expect(fn () => \App\Actions\Production\MaterialRequest\SubmitMaterialsCheck::make()->action($this->production, $today, []))
        ->toThrow(ValidationException::class, 'no factory location');
    \App\Actions\Production\Production\SetProductionFactoryLocation::make()->handle($this->production, $factory);

    [$jobOrder] = \App\Actions\Production\JobOrder\StoreJobOrdersGroupedByArtisan::run($this->production, [['artefact' => $artefact, 'quantity' => 120]], null, $today);
    $lines      = fn () => \App\Actions\Production\MaterialRequest\GetDayMaterialsChecklist::run($this->production, $today)->keyBy('id');

    expect((float) $lines()->get($bottle->id)->needed_units)->toBe(120.0)
        ->and((float) $lines()->get($box->id)->needed_units)->toBe(120.0)
        ->and($lines()->get($box->id)->job_orders)->toContain($jobOrder->reference)
        ->and((float) $lines()->get($box->id)->box_units)->toBe(50.0);

    $user = $this->guest->getUser();
    ConfirmJobOrder::make()->action($jobOrder);
    [$making, $packing] = $jobOrder->jobOrderItems()->first()->tasks;
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 120]);

    expect($lines()->has($bottle->id))->toBeFalse()
        ->and((float) $lines()->get($box->id)->needed_units)->toBe(120.0);

    $checker  = dayPlanOperator($this->organisation);
    $operator = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $operator->employees()->attach($checker->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);
    $operator->givePermissionTo("productions_operations.{$this->production->id}.view");

    actingAs($operator);
    \Pest\Laravel\post(route('grp.models.production.materials_check.submit', ['production' => $this->production->id]), [
        'date'  => $today,
        'lines' => [['raw_material_id' => $box->id, 'missing_units' => 120]],
    ])->assertForbidden();
    actingAs($user);

    patch(route('grp.models.production.materials_check.checker', ['production' => $this->production->id]), ['date' => $today, 'employee_id' => $checker->id])->assertRedirect();

    actingAs($operator);
    $floor = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props'];
    expect($floor['materials_check_route']['name'])->toBe('grp.org.productions.show.operations.materials_check');
    \Pest\Laravel\post(route('grp.models.production.materials_check.submit', ['production' => $this->production->id]), [
        'date'  => $today,
        'lines' => [['raw_material_id' => $box->id, 'missing_units' => 120]],
    ])->assertRedirect();
    actingAs($user);

    $request = \App\Models\Production\ProductionMaterialRequest::where('production_id', $this->production->id)->whereDate('plan_date', $today)->latest('id')->first();
    $item    = $request->items()->first();
    expect($request->state)->toBe(\App\Enums\Production\ProductionMaterialRequest\ProductionMaterialRequestStateEnum::SUBMITTED)
        ->and($request->checker_employee_id)->toBe($checker->id)
        ->and($request->warehouse_id)->toBe($warehouse->id)
        ->and($item->boxes)->toBe(3)
        ->and((float) $item->skos_to_bring)->toBe(3.0)
        ->and($item->job_orders)->toBe([$jobOrder->reference]);

    get(route('grp.org.productions.show.operations.materials_check', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Production/DayMaterialsCheck')
            ->where('factory_location', 'MAT-FACTORY')
            ->where('production_id', $this->production->id)
            ->where('requests', fn ($requests) => collect($requests)->contains('id', $request->id)));
    expect((float) $lines()->get($box->id)->requested_units)->toBe(120.0);

    $pending = \App\Actions\Dispatching\ProductionMaterials\IndexProductionMaterialRequestItems::pendingItems($warehouse)->pluck('production_material_request_items.id');
    expect($pending->all())->toBe([$item->id]);
    $list = get(route('grp.org.warehouses.show.inventory.production_materials.index', [$this->organisation->slug, $warehouse->slug]))->viewData('page')['props'];
    expect(collect($list['data']['data'])->firstWhere('id', $item->id))
        ->toMatchArray(['location_code' => 'MAT-SHELF', 'to_location' => 'MAT-FACTORY', 'remaining_skos' => 3.0, 'warehouse_short' => false]);

    \App\Actions\Dispatching\ProductionMaterials\DeliverProductionMaterialRequestItem::make()->action($item, $boxShelf, 3, $user);

    $factoryStock = \App\Models\Inventory\LocationOrgStock::where('location_id', $factory->id)->where('org_stock_id', $boxStock->id)->first();
    expect((float) $factoryStock->quantity)->toBe(3.0)
        ->and((float) $boxShelf->refresh()->quantity)->toBe(7.0)
        ->and((float) $boxStock->refresh()->quantity_in_locations)->toBe(10.0)
        ->and($item->refresh()->state)->toBe(\App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestItemStateEnum::DELIVERED)
        ->and($request->refresh()->state)->toBe(\App\Enums\Production\ProductionMaterialRequest\ProductionMaterialRequestStateEnum::DELIVERED);

    // HELP-5243: 7 left on the shelves (the factory does not count) is above the warehouse's 2, so no warning;
    // the warehouse threshold or the SKO's own minimum stock at 7 warns, and nothing left is the LAST ONE.
    // Crossing the line gives the warehouse's buyer one reorder task for the SKO; a later drop goes into that task
    $deliverer = \App\Actions\Dispatching\ProductionMaterials\DeliverProductionMaterialRequestItem::make();
    $settings  = \App\Actions\Inventory\Warehouse\UpdateWarehouseProductionMaterialSettings::make();
    expect(\App\Actions\Dispatching\ProductionMaterials\DeliverProductionMaterialRequestItem::shelvesLeft($item))->toBe(7.0)
        ->and($deliverer->checkRunningLow($item, 3, $user))->toBeNull();
    $settings->action($warehouse, ['production_material_low_threshold' => 7, 'production_material_buyer_id' => $user->id]);
    $warning = $deliverer->checkRunningLow($item->refresh(), 3, $user);
    $reorder = \App\Models\Tasks\StaffTask::where('data->kind', \App\Actions\Dispatching\ProductionMaterials\AskBuyerToReorderProductionMaterial::TASK_KIND)->where('model_id', $boxStock->id)->sole();
    expect($warning)->toMatchArray(['code' => $boxStock->code, 'left' => 7.0, 'threshold' => 7.0, 'last' => false, 'task' => ['reference' => $reorder->reference, 'assignee' => $user->chatName()]])
        ->and($reorder->assignee_id)->toBe($user->id)
        ->and($reorder->model_type)->toBe('OrgStock');
    $settings->action($warehouse->refresh(), ['production_material_low_threshold' => 2]);
    $boxStock->update(['minimum_stock' => 8]);
    expect($deliverer->checkRunningLow($item->refresh(), 3, $user))->toMatchArray(['left' => 7.0, 'threshold' => 8.0, 'last' => false]);
    $boxStock->update(['minimum_stock' => null]);
    $boxShelf->update(['quantity' => 0]);
    expect($deliverer->checkRunningLow($item->refresh(), 3, $user))->toMatchArray(['left' => 0.0, 'last' => true, 'task' => ['reference' => $reorder->reference, 'assignee' => $user->chatName()]])
        ->and(\App\Models\Tasks\StaffTask::where('data->kind', \App\Actions\Dispatching\ProductionMaterials\AskBuyerToReorderProductionMaterial::TASK_KIND)->count())->toBe(1);
    $boxShelf->update(['quantity' => 7]);

    $pickingRank = \Illuminate\Support\Facades\DB::table('locations')->whereIn('id', [$shelf->id, $factory->id])
        ->selectRaw('id, '.\App\Actions\Dispatching\PartnerStaging\PartnerBayPickingOrder::sql('0').' as rank')
        ->pluck('rank', 'id');
    expect([$pickingRank[$shelf->id], $pickingRank[$factory->id]])->toBe([1, 2]);

    $short = \App\Actions\Production\MaterialRequest\SubmitMaterialsCheck::make()->action($this->production, $today, [$box->id => 10], $user);
    \App\Actions\Dispatching\ProductionMaterials\SetProductionMaterialRequestItemShort::make()->action($short->items()->first(), 'Ordered from supplier', $user);
    expect($short->items()->first()->state)->toBe(\App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestItemStateEnum::SHORT)
        ->and($short->refresh()->state)->toBe(\App\Enums\Production\ProductionMaterialRequest\ProductionMaterialRequestStateEnum::DELIVERED);

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $packing->refresh()), ['quantity_made' => 120]);
    \App\Actions\Production\JobOrder\ReceiveJobOrderIntoStock::make()->action($jobOrder->refresh(), ['location_id' => $goodsIn->id]);

    expect((float) $factoryStock->refresh()->quantity)->toBe(0.6)
        ->and((float) $boxShelf->refresh()->quantity)->toBe(7.0)
        ->and((float) $bottleShelf->refresh()->quantity)->toBe(880.0);

    $this->production->update(['factory_location_id' => null]);
});

test('the factory asks for any SKO to a drop point, the warehouse sees it under inventory, brings it even when Aiku has less, or says why it cannot', function () {
    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-REQ', 'name' => 'Requests warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-REQ', 'name' => 'Requests area']);
    $location  = fn (string $code) => \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => $code, 'name' => $code] + \App\Models\Inventory\Location::factory()->definition());
    $shelf     = $location('REQ-SHELF');
    $factory   = $location('REQ-FACTORY');
    \App\Actions\Production\Production\SetProductionFactoryLocation::make()->handle($this->production, $factory);

    $boxes      = labelTestOrgStock($this->organisation, $this->group);
    $salt       = labelTestOrgStock($this->organisation, $this->group);
    $boxesShelf = \App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock::make()->action($boxes, $shelf, ['type' => \App\Enums\Inventory\LocationStock\LocationStockTypeEnum::PICKING]);
    \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::make()->action($boxes, $shelf, [
        'quantity' => 4,
        'type'     => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PURCHASE,
    ]);

    $user = $this->guest->getUser();
    actingAs($user);
    \Pest\Laravel\post(route('grp.models.production.drop_points.store', ['production' => $this->production->id]), ['name' => 'Req corner'])->assertRedirect();
    \Pest\Laravel\post(route('grp.models.production.drop_points.store', ['production' => $this->production->id]), ['name' => 'Req bench'])->assertRedirect();
    $corner = \App\Models\Production\ProductionDropPoint::where('production_id', $this->production->id)->where('name', 'Req corner')->firstOrFail();
    $bench  = \App\Models\Production\ProductionDropPoint::where('production_id', $this->production->id)->where('name', 'Req bench')->firstOrFail();
    \Pest\Laravel\post(route('grp.models.production.drop_points.store', ['production' => $this->production->id]), ['name' => 'Req corner'])->assertSessionHasErrors('name');
    patch(route('grp.models.production.drop_points.update', ['production' => $this->production->id, 'productionDropPoint' => $bench->id]), ['name' => 'Req bench 2'])->assertRedirect();
    $order = $this->production->dropPoints()->pluck('id')->reject(fn ($id) => $id === $bench->id)->prepend($bench->id)->values()->all();
    patch(route('grp.models.production.drop_points.reorder', ['production' => $this->production->id]), ['drop_point_ids' => $order])->assertRedirect();
    expect($bench->refresh()->name)->toBe('Req bench 2')
        ->and($this->production->dropPoints()->pluck('id')->all())->toBe($order);

    $artisan  = dayPlanOperator($this->organisation);
    $operator = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $operator->employees()->attach($artisan->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);
    $operator->givePermissionTo("productions_operations.{$this->production->id}.view");

    actingAs($operator);
    \Pest\Laravel\post(route('grp.models.production.drop_points.store', ['production' => $this->production->id]), ['name' => 'Not allowed'])->assertForbidden();
    expect(collect(get(route('grp.json.production.material_org_stocks.index', ['production' => $this->production->id, 'search' => $boxes->code]))->json())->firstWhere('id', $boxes->id))
        ->toMatchArray(['warehouse_skos' => 4.0, 'factory_skos' => 0.0]);
    \Pest\Laravel\post(route('grp.models.production.material_requests.store', ['production' => $this->production->id]), [
        'lines' => [['org_stock_id' => $boxes->id, 'requested_quantity' => 2, 'requested_unit' => 'box']],
    ])->assertSessionHasErrors('lines.0.production_drop_point_id');
    \Pest\Laravel\post(route('grp.models.production.material_requests.store', ['production' => $this->production->id]), [
        'lines' => [
            ['org_stock_id' => $salt->id, 'requested_unit' => 'all', 'production_drop_point_id' => $corner->id, 'note' => 'dead sea salt'],
            ['org_stock_id' => $boxes->id, 'requested_quantity' => 6, 'requested_unit' => 'sko', 'production_drop_point_id' => $bench->id, 'is_urgent' => true],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $request = \App\Models\Production\ProductionMaterialRequest::where('production_id', $this->production->id)->latest('id')->firstOrFail();
    $boxLine = $request->items()->where('org_stock_id', $boxes->id)->firstOrFail();
    $saltLine = $request->items()->where('org_stock_id', $salt->id)->firstOrFail();
    expect($request->source)->toBe(\App\Enums\Production\ProductionMaterialRequest\ProductionMaterialRequestSourceEnum::MANUAL)
        ->and($request->submitted_by_user_id)->toBe($operator->id)
        ->and($request->warehouse_id)->toBe($warehouse->id)
        ->and((float) $boxLine->skos_to_bring)->toBe(6.0)
        ->and($saltLine->skos_to_bring)->toBeNull()
        ->and($saltLine->raw_material_id)->toBeNull();

    actingAs($user);
    $open = get(route('grp.org.warehouses.show.inventory.production_materials.index', [$this->organisation->slug, $warehouse->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Inventory/ProductionMaterials'))
        ->viewData('page')['props']['data']['data'];
    expect(collect($open)->pluck('id')->all())->toBe([$boxLine->id, $saltLine->id])
        ->and($open[0])->toMatchArray(['is_urgent' => true, 'drop_point' => 'Req bench 2', 'bring' => '6 SKOs', 'location_code' => 'REQ-SHELF', 'warehouse_short' => true])
        ->and($open[1])->toMatchArray(['bring' => 'All there is', 'note' => 'dead sea salt', 'location_code' => null])
        ->and(\App\Actions\Dispatching\ProductionMaterials\IndexProductionMaterialRequestItems::bringLabel(new \App\Models\Production\ProductionMaterialRequestItem(['requested_unit' => 'pallet', 'requested_quantity' => 1])))->toBe('1 Pallet');

    $dashboard = get(route('grp.org.warehouses.show.inventory.dashboard', [$this->organisation->slug, $warehouse->slug]))->viewData('page')['props'];
    expect(collect($dashboard['actionGauges'])->firstWhere('key', 'production_materials'))
        ->toMatchArray(['value' => 2, 'percentage' => 100.0])
        ->and(collect($dashboard['actionGauges'])->firstWhere('key', 'production_materials')['secondary']['value'])->toBe(1);
    expect(get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $warehouse->slug]))->viewData('page')['props'])
        ->not->toHaveKey('production_materials');

    \App\Actions\Dispatching\ProductionMaterials\DeliverProductionMaterialRequestItem::make()->action($boxLine, $boxesShelf->refresh(), 6, $user);
    $atFactory = \App\Models\Inventory\LocationOrgStock::where('location_id', $factory->id)->where('org_stock_id', $boxes->id)->first();
    expect($boxLine->refresh()->state)->toBe(\App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestItemStateEnum::DELIVERED)
        ->and((float) $boxLine->delivered_skos)->toBe(6.0)
        ->and((float) $boxLine->unbooked_skos)->toBe(2.0)
        ->and((float) $atFactory->quantity)->toBe(4.0)
        ->and((float) $boxesShelf->refresh()->quantity)->toBe(0.0);

    \App\Actions\Dispatching\ProductionMaterials\SetProductionMaterialRequestItemShort::make()->action($saltLine, 'Ordered from supplier', $user);
    expect($saltLine->refresh()->short_reason)->toBe('Ordered from supplier')
        ->and($saltLine->short_at)->not->toBeNull()
        ->and($request->refresh()->state)->toBe(\App\Enums\Production\ProductionMaterialRequest\ProductionMaterialRequestStateEnum::DELIVERED);

    $done = get(route('grp.org.warehouses.show.inventory.production_materials.done', [$this->organisation->slug, $warehouse->slug]))->viewData('page')['props']['data']['data'];
    expect(collect($done)->pluck('id')->sort()->values()->all())->toBe(collect([$boxLine->id, $saltLine->id])->sort()->values()->all())
        ->and(collect($done)->firstWhere('id', $saltLine->id))->toMatchArray(['state' => 'short', 'short_reason' => 'Ordered from supplier']);

    \Pest\Laravel\delete(route('grp.models.production.drop_points.delete', ['production' => $this->production->id, 'productionDropPoint' => $corner->id]))->assertRedirect();
    $page = get(route('grp.org.productions.show.operations.materials_check', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props'];
    $asked = collect($page['requests'])->firstWhere('id', $request->id);
    expect(collect($page['drop_points'])->pluck('id')->all())->not->toContain($corner->id)
        ->and(collect($asked['items'])->firstWhere('id', $saltLine->id))->toMatchArray(['drop_point' => 'Req corner', 'state' => 'short', 'short_reason' => 'Ordered from supplier'])
        ->and(collect($asked['items'])->firstWhere('id', $boxLine->id))->toMatchArray(['state' => 'delivered', 'delivered_skos' => 6.0]);

    $this->production->update(['factory_location_id' => null]);
});

test('the factory says when it needs a material by, the warehouse sees the soonest first, and a box shows the SKOs and units it comes to', function () {
    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-NBY', 'name' => 'Needed by warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-NBY', 'name' => 'Needed by area']);
    $factory   = \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => 'NBY-FACTORY', 'name' => 'NBY-FACTORY'] + \App\Models\Inventory\Location::factory()->definition());
    \App\Actions\Production\Production\SetProductionFactoryLocation::make()->handle($this->production, $factory);
    $dropPoint = \App\Models\Production\ProductionDropPoint::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'production_id'   => $this->production->id,
        'name'            => 'NBY bench',
    ]);

    $bottles = labelTestOrgStock($this->organisation, $this->group);
    $bottles->update(['packed_in' => 300]);
    $caps = labelTestOrgStock($this->organisation, $this->group);
    $caps->update(['packed_in' => 50]);

    $operator = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $operator->givePermissionTo("productions_operations.{$this->production->id}.view");
    actingAs($operator);

    expect(collect(get(route('grp.json.production.material_org_stocks.index', ['production' => $this->production->id, 'search' => $bottles->code]))->json())->firstWhere('id', $bottles->id))
        ->toMatchArray(['packed_in' => 300.0, 'box_units' => 300.0]);

    \Pest\Laravel\post(route('grp.models.production.material_requests.store', ['production' => $this->production->id]), [
        'lines' => [['org_stock_id' => $caps->id, 'requested_quantity' => 1, 'requested_unit' => 'box', 'production_drop_point_id' => $dropPoint->id, 'needed_by' => now()->subDay()->toDateString()]],
    ])->assertSessionHasErrors('lines.0.needed_by');

    $later = now()->addDays(3)->toDateString();
    $sooner = now()->addDay()->toDateString();
    \Pest\Laravel\post(route('grp.models.production.material_requests.store', ['production' => $this->production->id]), [
        'lines' => [
            ['org_stock_id' => $caps->id, 'requested_quantity' => 3, 'requested_unit' => 'sko', 'production_drop_point_id' => $dropPoint->id],
            ['org_stock_id' => $bottles->id, 'requested_quantity' => 2, 'requested_unit' => 'box', 'production_drop_point_id' => $dropPoint->id, 'needed_by' => $later],
            ['org_stock_id' => $caps->id, 'requested_quantity' => 1, 'requested_unit' => 'pallet', 'production_drop_point_id' => $dropPoint->id, 'needed_by' => $sooner],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $request = \App\Models\Production\ProductionMaterialRequest::where('production_id', $this->production->id)->latest('id')->firstOrFail();
    $bottleLine = $request->items()->where('org_stock_id', $bottles->id)->firstOrFail();
    expect((float) $bottleLine->box_units)->toBe(300.0)
        ->and($bottleLine->skos_to_bring)->toBeNull()
        ->and($bottleLine->needed_by)->toBe($later);

    actingAs($this->guest->getUser());
    $open = get(route('grp.org.warehouses.show.inventory.production_materials.index', [$this->organisation->slug, $warehouse->slug]))->viewData('page')['props']['data']['data'];
    expect(collect($open)->pluck('bring')->all())->toBe(['1 Pallet', '2 Boxes = 2 SKOs (600 units)', '3 SKOs (150 units)'])
        ->and(collect($open)->pluck('needed_by')->all())->toBe([$sooner, $later, null]);

    $this->production->update(['factory_location_id' => null]);
});

test('the factory asks in pieces, and who asked or the production manager can correct or cancel a line the warehouse has not brought', function () {
    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-PCS', 'name' => 'Pieces warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-PCS', 'name' => 'Pieces area']);
    $factory   = \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => 'PCS-FACTORY', 'name' => 'PCS-FACTORY'] + \App\Models\Inventory\Location::factory()->definition());
    \App\Actions\Production\Production\SetProductionFactoryLocation::make()->handle($this->production, $factory);
    $dropPoint = \App\Models\Production\ProductionDropPoint::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'production_id'   => $this->production->id,
        'name'            => 'PCS bench',
    ]);

    $vials = labelTestOrgStock($this->organisation, $this->group);
    $vials->update(['packed_in' => 1]);
    $caps = labelTestOrgStock($this->organisation, $this->group);
    $caps->update(['packed_in' => 50]);

    $asker = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $asker->givePermissionTo("productions_operations.{$this->production->id}.view");
    $colleague = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $colleague->givePermissionTo("productions_operations.{$this->production->id}.view");

    actingAs($asker);
    \Pest\Laravel\post(route('grp.models.production.material_requests.store', ['production' => $this->production->id]), [
        'lines' => [
            ['org_stock_id' => $vials->id, 'requested_quantity' => 150, 'requested_unit' => 'box', 'production_drop_point_id' => $dropPoint->id, 'needed_by' => now()->toDateString(), 'note' => 'add trays'],
            ['org_stock_id' => $caps->id, 'requested_quantity' => 150, 'requested_unit' => 'piece', 'production_drop_point_id' => $dropPoint->id],
            ['org_stock_id' => $caps->id, 'requested_quantity' => 2, 'requested_unit' => 'sko', 'production_drop_point_id' => $dropPoint->id],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $request  = \App\Models\Production\ProductionMaterialRequest::where('production_id', $this->production->id)->latest('id')->firstOrFail();
    $vialLine = $request->items()->where('org_stock_id', $vials->id)->firstOrFail();
    $capLines = $request->items()->where('org_stock_id', $caps->id)->orderBy('id')->get();
    expect((float) $capLines[0]->skos_to_bring)->toBe(3.0)
        ->and(\App\Actions\Dispatching\ProductionMaterials\IndexProductionMaterialRequestItems::bringLabel($capLines[0], 50))->toBe('150 Pieces = 3 SKOs · 3 Boxes');

    $url = fn ($item, string $suffix = '') => route('grp.models.production.material_request_items.'.($suffix ?: 'update'), ['production' => $this->production->id, 'productionMaterialRequestItem' => $item->id]);

    actingAs($colleague);
    patch($url($vialLine), ['requested_quantity' => 1, 'requested_unit' => 'sko'])->assertForbidden();
    \Pest\Laravel\post($url($vialLine, 'cancel'))->assertForbidden();

    actingAs($asker);
    $this->travel(1)->days();
    patch($url($vialLine), [
        'requested_quantity'       => 150,
        'requested_unit'           => 'piece',
        'production_drop_point_id' => $dropPoint->id,
        'needed_by'                => $vialLine->needed_by,
        'note'                     => 'add trays',
    ])->assertRedirect()->assertSessionHasNoErrors();
    patch($url($vialLine), ['needed_by' => now()->subDays(2)->toDateString()])->assertSessionHasErrors('needed_by');
    expect($vialLine->refresh()->requested_unit)->toBe(\App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestUnitEnum::PIECE)
        ->and((float) $vialLine->skos_to_bring)->toBe(150.0)
        ->and($vialLine->previous_bring)->toBe('150 Boxes = 150 SKOs')
        ->and($vialLine->edited_by_user_id)->toBe($asker->id)
        ->and($vialLine->audits()->count())->toBeGreaterThan(0);
    $editedAt = $vialLine->edited_at;
    patch($url($vialLine), ['requested_quantity' => 150, 'requested_unit' => 'piece', 'note' => 'add trays'])->assertSessionHasNoErrors();
    expect($vialLine->refresh()->edited_at->equalTo($editedAt))->toBeTrue();

    \App\Actions\Dispatching\ProductionMaterials\DeliverProductionMaterialRequestItem::make()->action($capLines[1], null, 1, $this->guest->getUser());
    \Pest\Laravel\post($url($capLines[1], 'cancel'))->assertSessionHasErrors('item');
    patch($url($capLines[1]), ['requested_quantity' => 50, 'requested_unit' => 'piece'])->assertSessionHasErrors('requested_quantity');
    \Pest\Laravel\post($url($capLines[0], 'cancel'))->assertRedirect()->assertSessionHasNoErrors();
    expect($capLines[0]->refresh()->state)->toBe(\App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestItemStateEnum::CANCELLED)
        ->and($capLines[0]->cancelled_by_user_id)->toBe($asker->id);
    patch($url($capLines[0]), ['requested_quantity' => 1, 'requested_unit' => 'sko'])->assertSessionHasErrors('item');

    actingAs($this->guest->getUser());
    $open = get(route('grp.org.warehouses.show.inventory.production_materials.index', [$this->organisation->slug, $warehouse->slug]))->viewData('page')['props']['data']['data'];
    expect(collect($open)->pluck('id')->all())->not->toContain($capLines[0]->id)
        ->and(collect($open)->firstWhere('id', $vialLine->id))->toMatchArray(['bring' => '150 Pieces', 'previous_bring' => '150 Boxes = 150 SKOs']);
    $done = get(route('grp.org.warehouses.show.inventory.production_materials.done', [$this->organisation->slug, $warehouse->slug]))->viewData('page')['props']['data']['data'];
    expect(collect($done)->firstWhere('id', $capLines[0]->id))->toMatchArray(['state' => 'cancelled']);

    \App\Actions\Production\MaterialRequest\CancelProductionMaterialRequestItem::make()->action($vialLine, $asker);
    \App\Actions\Dispatching\ProductionMaterials\SetProductionMaterialRequestItemShort::make()->action($capLines[1], 'none left', $this->guest->getUser());
    expect($request->refresh()->state)->toBe(\App\Enums\Production\ProductionMaterialRequest\ProductionMaterialRequestStateEnum::DELIVERED);

    $this->production->update(['factory_location_id' => null]);
});

test('a line whose done mix made more kg than required can be given whole to another artisan', function () {
    [$artisanA, $artisanB, , $line, $tasks, $splitUrl] = stepOwnerFixture($this);
    [$mix, $making, $packing] = $tasks->all();

    $this->guest->getUser()->employees()->sync([$artisanA->id => ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]]);
    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $mix);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 200]);
    $mix->refresh()->update(['state' => \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::DONE]);
    $packing->update(['employee_id' => $artisanA->id]);

    patch($splitUrl, ['assignments' => [['id' => $line->id, 'employee_id' => $artisanB->id, 'quantity' => 1344]]])->assertSessionHasNoErrors();

    expect($line->refresh()->employee_id)->toBe($artisanB->id)
        ->and($mix->refresh()->sessions()->count())->toBe(1)
        ->and($packing->refresh()->employee_id)->toBeNull()
        ->and($packing->assigneeId())->toBe($artisanB->id)
        ->and($mix->assigneeId())->toBe($artisanB->id);

    $this->guest->getUser()->employees()->detach($artisanA->id);
});

test('shrinking an artisan share below what they made on a non-mix step fails and names the step', function () {
    [$artisanA, $artisanB, , $line, $tasks, $splitUrl] = stepOwnerFixture($this);
    $making = $tasks[1];
    $making->update(['quantity_made' => 900, 'state' => \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::IN_PROGRESS]);

    patch($splitUrl, ['assignments' => [
        ['id' => $line->id, 'employee_id' => $artisanA->id, 'quantity' => 500],
        ['employee_id' => $artisanB->id, 'quantity' => 844],
    ]])->assertSessionHasErrors('assignments');

    expect(session('errors')->first('assignments'))->toContain($making->manufactureTask->name)->toContain('900')
        ->and($line->refresh()->quantity)->toBe(1344);
});

test('the packing step alone can be given to another artisan once making is done', function () {
    [$artisanA, $artisanB, , $line, $tasks] = stepOwnerFixture($this);
    [$mix, $making, $packing] = $tasks->all();
    $making->update(['quantity_made' => 1344, 'state' => \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::DONE]);

    expect($packing->assigneeId())->toBe($artisanA->id);

    patch(route('grp.models.job-order-item-task.assign', ['jobOrderItemTask' => $packing->id]), ['employee_id' => $artisanB->id])->assertSessionHasNoErrors();

    expect($packing->refresh()->assigneeId())->toBe($artisanB->id)
        ->and($making->refresh()->assigneeId())->toBe($artisanA->id);
});

test('the job order page gives the owner of every step', function () {
    [$artisanA, $artisanB, $jobOrder, $line, $tasks] = stepOwnerFixture($this);
    $tasks[2]->update(['employee_id' => $artisanB->id]);

    $item = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))
        ->viewData('page')['props']['items'])->firstWhere('id', $line->id);

    expect(collect($item['tasks'])->map(fn (array $task) => $task['owners'][0]['owner_id'])->all())->toBe([$artisanA->id, $artisanA->id, $artisanB->id])
        ->and(collect($item['tasks'])->every(fn (array $task) => $task['owners'][0]['can_assign']))->toBeTrue();
});

test('a kg step is not snapped to a pack fraction and every site counts artefacts out the same way', function () {
    [, , , $line, $tasks] = stepOwnerFixture($this);
    [$mix, $making] = $tasks->all();

    $mix->jobOrderItem->artefact->manufactureTasks()->updateExistingPivot($mix->manufacture_task_id, ['units_per_artefact' => 0.0333]);
    $making->jobOrderItem->artefact->manufactureTasks()->updateExistingPivot($making->manufacture_task_id, ['units_per_artefact' => 0.3333]);
    $mix = $mix->fresh();
    $making = $making->fresh();

    expect($mix->unitsPerArtefact())->toBe(0.0333)
        ->and($mix->requiredFor(600))->toBe(19.98)
        ->and($mix->artefactsIn(19.98))->toBe(600.0)
        ->and($making->unitsPerArtefact())->toBe(1 / 3)
        ->and($making->requiredFor(600))->toBe(200.0)
        ->and($making->artefactsIn(10))->toBe(30.0)
        ->and($making->artefactsIn(10))->toBe(\App\Models\Production\ArtefactManufactureTask::artefactsIn(10, 0.3333));
});

test('every write of a required quantity recalculates the step, and a voided or empty session is not work', function () {
    [$artisanA, , , $line, $tasks] = stepOwnerFixture($this);
    [$mix] = $tasks->all();

    $this->guest->getUser()->employees()->sync([$artisanA->id => ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]]);
    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $mix);
    $session = CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 200]);
    $state   = \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::class;

    expect($mix->refresh()->state)->toBe($state::DONE);

    $mix->setRequiredQuantity(300);
    expect($mix->refresh()->state)->toBe($state::IN_PROGRESS);

    VoidManufactureTaskSession::make()->action($session->refresh());
    expect($mix->refresh()->state)->toBe($state::TODO);

    $session->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::CLOSED, 'quantity_made' => 0]);
    $session->shares()->update(['quantity_made' => 0]);
    \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($mix->refresh());
    expect($mix->refresh()->state)->toBe($state::TODO);

    $this->guest->getUser()->employees()->detach($artisanA->id);
});

test('a recipe change deletes an unworked step from an open job, keeps a worked one, and the final step ignores the orphan', function () {
    [, , $jobOrder, $line, $tasks] = stepOwnerFixture($this);
    [$mix, $making, $packing] = $tasks->all();
    $artefact = $line->artefact;

    $artefact->manufactureTasks()->detach($packing->manufacture_task_id);
    \App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::run($line->refresh());
    expect(\App\Models\Production\JobOrderItemTask::find($packing->id))->toBeNull()
        ->and($line->refresh()->finalTask()->id)->toBe($making->id);

    $artefact->manufactureTasks()->attach($packing->manufacture_task_id, ['position' => 3, 'units_per_artefact' => 1]);
    \App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::run($line->refresh());
    $packing = $line->refresh()->tasks->firstWhere('manufacture_task_id', $packing->manufacture_task_id);
    $packing->update(['quantity_made' => 10, 'state' => \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::IN_PROGRESS]);
    $making->update(['quantity_made' => 700]);

    $artefact->manufactureTasks()->detach($packing->manufacture_task_id);
    \App\Actions\Production\JobOrderItemTask\GenerateJobOrderItemTasks::run($line->refresh());

    $line->refresh();
    expect($line->tasks->pluck('id')->contains($packing->id))->toBeTrue()
        ->and($line->finalTask()->id)->toBe($making->id)
        ->and(\App\Actions\Production\JobOrder\GetJobOrderDestinationAllocation::make()->producedArtefacts($line))->toBe(700.0);

    $item = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))
        ->viewData('page')['props']['items'])->firstWhere('id', $line->id);
    expect($item['produced_quantity'])->toBe(700.0);
});

test('artefacts and raw materials are uploaded only by organisation supervisors or production r&d editors', function () {
    $production = $this->production;
    $user       = \App\Models\SysAdmin\User::factory()->create(['group_id' => $production->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["productions_rd.$production->id.view"]);

    \Pest\Laravel\post(route('grp.models.production.artefacts.upload', $production->id), [
        'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('artefacts.csv', "code,name\nART1,Artefact\n"),
    ])->assertForbidden();

    \Pest\Laravel\post(route('grp.models.production.raw_materials.upload', $production->id), [
        'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('raw_materials.csv', "code,description\nRM1,Raw material\n"),
    ])->assertForbidden();

    expect(\Illuminate\Support\Facades\Route::has('grp.models.production.manufacture_tasks.upload'))->toBeFalse();
});

test('preparation shorter than the threshold is added to the job step started straight after it, and can be kept as preparation again', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => null],
    ]);
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    \App\Models\Production\ManufactureBreak::where('user_id', $user->id)->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', now()->subMinute()))->delete();
    \App\Actions\Production\ManufactureTaskSession\SetManufactureShortPreparationMinutes::make()->action($this->production, ['minutes' => 10]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 100]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $jobOrderItem->tasks()->first();

    $prepare = function (int $minutes, array $reason = []) use ($user) {
        $preparation = StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'preparation']);
        $this->travel($minutes)->minutes();

        return CloseManufactureTaskSession::make()->action($preparation, $reason)->refresh();
    };
    $work = function () use ($user, $task) {
        $session = StartManufactureTaskSession::make()->action($user, $task);
        $this->travel(30)->minutes();

        return CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 1])->refresh();
    };

    $this->travelTo(now('UTC')->addDays(3)->setTime(9, 0));
    $preparation = $prepare(6);
    expect($preparation->preparation_reason_id)->toBeNull();
    $this->travel(30)->seconds();
    $job         = $work();
    $preparation->refresh();

    expect($preparation->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED)
        ->and($preparation->moved_into_session_id)->toBe($job->id)
        ->and($preparation->moved_seconds)->toBe(390)
        ->and($job->started_at->equalTo($preparation->started_at))->toBeTrue()
        ->and(round($job->paidHours(), 4))->toEqual(round(36.5 / 60, 4));

    $artisan = collect(get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->toDateString(), 'to' => now()->toDateString()]))
        ->viewData('page')['props']['artisans'])->firstWhere('user_id', $user->id);
    $jobRow  = collect($artisan['jobs'])->flatMap(fn ($row) => collect($row['steps'])->flatMap(fn ($step) => $step['sessions']))->firstWhere('id', $job->id);
    expect(collect($artisan['non_productive']['sessions'])->firstWhere('id', $preparation->id))->toMatchArray(['moved_into' => $this->manufactureTask->name])
        ->and($jobRow['preparation_minutes'])->toBe(6)
        ->and($artisan['non_productive']['activities']['preparation'])->toEqual(0);

    \App\Actions\Production\ManufactureTaskSession\UndoManufacturePreparationMove::make()->action($preparation);
    $job->refresh();
    expect($preparation->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and($preparation->moved_into_session_id)->toBeNull()
        ->and($job->started_at->equalTo($preparation->started_at->copy()->addSeconds(390)))->toBeTrue()
        ->and(round($job->paidHours(), 4))->toEqual(0.5)
        ->and(fn () => \App\Actions\Production\ManufactureTaskSession\UndoManufacturePreparationMove::make()->action($preparation))->toThrow(ValidationException::class);

    $preparation = $prepare(6);
    $break       = \App\Actions\Production\ManufactureBreak\StartManufactureBreak::make()->action($user, $this->production, ['planned_minutes' => 20]);
    \App\Actions\Production\ManufactureBreak\EndManufactureBreak::make()->action($break);
    $work();
    expect($preparation->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED);

    $this->travel(5)->minutes();
    $cleaning = StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'cleaning']);
    $this->travel(2)->minutes();
    CloseManufactureTaskSession::make()->action($cleaning, []);
    $preparation = $prepare(6);
    $this->travel(3)->minutes();
    $work();
    expect($preparation->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED);

    $reasonId = \App\Models\Production\ManufacturePreparationReason::forProduction($this->production)->firstWhere('is_other', false)->id;
    $long     = StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'preparation']);
    $this->travel(12)->minutes();
    expect(fn () => CloseManufactureTaskSession::make()->action($long, []))->toThrow(ValidationException::class);
    $long = CloseManufactureTaskSession::make()->action($long, ['preparation_reason_id' => $reasonId]);
    $work();
    expect($long->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED);

    $this->manufactureTask->update(['is_quantity_only' => true]);
    $preparation = $prepare(6);
    $work();
    $this->manufactureTask->update(['is_quantity_only' => false]);
    expect($preparation->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED);

    $elsewhere   = Production::whereKeyNot($this->production->id)->first() ?? StoreProduction::make()->action($this->organisation, ['code' => 'PREP2', 'name' => 'Second floor']);
    $preparation = $prepare(6);
    $preparation->update(['production_id' => $elsewhere->id]);
    $work();
    expect($preparation->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED);

    $preparation = $prepare(6);
    $work();
    expect($preparation->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED);
    $this->travel(8)->days();
    expect(fn () => \App\Actions\Production\ManufactureTaskSession\UndoManufacturePreparationMove::make()->action($preparation))->toThrow(ValidationException::class);
    $accountant = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $accountant->givePermissionTo(["accounting.{$this->production->organisation_id}.view", "accounting.{$this->production->organisation_id}.edit"]);
    expect(fn () => \App\Actions\Production\ManufactureTaskSession\UndoManufacturePreparationMove::make()->action($preparation, $accountant))->toThrow(ValidationException::class, 'Give the reason');
    \App\Actions\Production\ManufactureTaskSession\UndoManufacturePreparationMove::make()->action($preparation, $accountant, ['lock_reason' => 'Short preparation, keep it apart']);
    expect($preparation->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and(\App\Models\Production\ManufacturePayrollAdjustment::where('change', 'keep_as_preparation')->latest('id')->first()->reason)->toBe('Short preparation, keep it apart');

    \App\Actions\Production\ManufactureTaskSession\SetManufactureShortPreparationMinutes::make()->action($this->production, ['minutes' => 0]);
    $this->production->refresh();
    $short = StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'preparation']);
    $this->travel(2)->minutes();
    expect(fn () => CloseManufactureTaskSession::make()->action($short->refresh(), []))->toThrow(ValidationException::class);
    CloseManufactureTaskSession::make()->action($short, ['preparation_reason_id' => $reasonId]);
    $work();
    expect($short->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED);

    \App\Actions\Production\ManufactureTaskSession\SetManufactureShortPreparationMinutes::make()->action($this->production, ['minutes' => 10]);
    $this->travelBack();
});

test('HELP-4420 a mix set not to block later steps lets Making start once the first mix has kg, and the later mixes can still be recorded', function () {
    $suffix    = rand(10000, 99999);
    $mixTask   = StoreManufactureTask::make()->action($this->production, ['code' => 'MXA'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $mix2Task  = StoreManufactureTask::make()->action($this->production, ['code' => 'MXB'.$suffix, 'name' => 'Second mix '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $makeTask  = StoreManufactureTask::make()->action($this->production, ['code' => 'MKA'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $artefact  = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'CB'.$suffix, 'name' => 'Cocktail bomb '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $mixTask->id  => ['position' => 1, 'units_per_artefact' => 0.18],
        $mix2Task->id => ['position' => 2, 'units_per_artefact' => 0.18],
        $makeTask->id => ['position' => 3, 'units_per_artefact' => 1],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 100]);
    ConfirmJobOrder::make()->action($jobOrder);
    $step     = fn ($task) => $item->tasks()->where('manufacture_task_id', $task->id)->first();
    $blocking = function ($task) use ($item, $step) {
        $siblings = $item->tasks()->get();

        return $step($task)->blockingStep($siblings)?->manufacture_task_id;
    };

    expect($blocking($makeTask))->toBe($mixTask->id)
        ->and($blocking($mix2Task))->toBe($mixTask->id);

    \Pest\Laravel\post(route('grp.models.artefact.manufacture-task.attach', [$artefact->id]), [
        'manufacture_task_id' => $mix2Task->id,
        'position'            => 2,
        'units_per_artefact'  => 0.18,
        'blocks_later_steps'  => false,
        'confirm_open_jobs'   => true,
    ])->assertSessionHasNoErrors();
    $artefact->refresh();
    expect(ArtefactManufactureTask::where('artefact_id', $artefact->id)->where('manufacture_task_id', $mix2Task->id)->value('blocks_later_steps'))->toBeFalse()
        ->and(collect(GetArtefactManufactureTasks::run($artefact)['recipe'])->firstWhere('id', $mix2Task->id)['blocks_later_steps'])->toBeFalse();

    $item->refresh();
    expect($blocking($makeTask))->toBe($mixTask->id);

    $step($mixTask)->update(['quantity_made' => 18]);
    $item->refresh();
    expect($blocking($makeTask))->toBeNull()
        ->and($blocking($mix2Task))->toBeNull();

    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $step($makeTask)), ['quantity_made' => 100]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $step($mix2Task)), ['quantity_made' => 18]);

    expect($step($makeTask)->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($step($mix2Task)->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $step($mix2Task)->quantity_made)->toBe(18.0);

    $other   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'CC'.$suffix, 'name' => 'Cocktail bomb B '.$suffix]);
    $flagsOf = fn ($artefact) => ArtefactManufactureTask::where('artefact_id', $artefact->id)->orderBy('position')->pluck('blocks_later_steps')->all();
    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$artefact->id, $other->id],
        'steps'     => [
            ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => 0.18],
            ['manufacture_task_id' => $mix2Task->id, 'position' => 2, 'units_per_artefact' => 0.18, 'blocks_later_steps' => false],
            ['manufacture_task_id' => $makeTask->id, 'position' => 3, 'units_per_artefact' => 1],
        ],
    ]);
    expect($flagsOf($other))->toBe([true, false, true]);

    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$other->id],
        'steps'     => [
            ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => 0.18],
            ['manufacture_task_id' => $mix2Task->id, 'position' => 2, 'units_per_artefact' => 0.2],
            ['manufacture_task_id' => $makeTask->id, 'position' => 3, 'units_per_artefact' => 1],
        ],
    ]);
    expect($flagsOf($other))->toBe([true, false, true]);
});

test('maintenance shows only for job orders of flagged products, needs one of them and is paid at band 2', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    \App\Models\Production\ManufactureBreak::where('user_id', $user->id)->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', now()->subMinute()))->delete();
    $bandAttributes = ['group_id' => $this->production->group_id, 'organisation_id' => $this->production->organisation_id, 'effective_from' => now()->subYear()];
    \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '0'], ['name' => 'Band 0', 'hourly_rate' => 12.71] + $bandAttributes);
    \App\Models\Production\ManufacturePayBand::query()->firstOrCreate(['production_id' => $this->production->id, 'code' => '2'], ['name' => 'Band 2', 'hourly_rate' => 14, 'target_multiplier' => 1.1015] + $bandAttributes);

    $suffix     = strtoupper(\Illuminate\Support\Str::random(5));
    $department = \App\Actions\Production\ArtefactDepartment\StoreArtefactDepartment::make()->action($this->production, ['code' => 'MNTD'.$suffix, 'name' => 'Maintenance department']);
    $family     = \App\Actions\Production\ArtefactFamily\StoreArtefactFamily::make()->action($department, ['code' => 'MNTF'.$suffix, 'name' => 'Soap family']);
    $soap       = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'MNTS'.$suffix, 'name' => 'Soap', 'artefact_department_id' => $department->id, 'artefact_family_id' => $family->id]);
    $steamer    = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'MNTA'.$suffix, 'name' => 'Steamer']);
    $plain      = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'MNTP'.$suffix, 'name' => 'Plain']);
    \App\Actions\Production\ArtefactFamily\UpdateArtefactFamily::make()->action($family, ['needs_machine_maintenance' => true]);
    \App\Actions\Production\Artefact\UpdateArtefact::make()->action($steamer, ['needs_machine_maintenance' => true]);

    expect(Artefact::needsMachineMaintenance()->whereIn('id', [$soap->id, $steamer->id, $plain->id])->pluck('id')->sort()->values()->all())->toBe([$soap->id, $steamer->id]);

    $jobOrderFor = function (Artefact $artefact) {
        $artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 10]);
        ConfirmJobOrder::make()->action($jobOrder);

        return $jobOrder;
    };
    $soapJobOrder  = $jobOrderFor($soap);
    $plainJobOrder = $jobOrderFor($plain);

    $artisan = dayPlanOperator($this->organisation);
    $user->employees()->syncWithoutDetaching([$artisan->id => ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]]);
    $artisan         = \App\Actions\SysAdmin\User\GetUserCurrentEmployee::run($user, $this->organisation->id);
    $plannedJobOrder = StoreJobOrder::make()->action($this->production, ['employee_id' => $artisan->id]);
    $steamer->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    StoreJobOrderItem::make()->action($plannedJobOrder, ['artefact_id' => $steamer->id, 'quantity' => 10]);
    expect($plannedJobOrder->refresh()->state)->toBe(JobOrderStateEnum::IN_PROCESS);

    get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('non_productive.activities', function ($activities) use ($soapJobOrder, $plainJobOrder, $plannedJobOrder) {
                $maintenance = collect($activities)->firstWhere('value', 'maintenance');

                return $maintenance
                    && collect($maintenance['job_orders'])->contains('id', $soapJobOrder->id)
                    && collect($maintenance['job_orders'])->contains('id', $plannedJobOrder->id)
                    && !collect($maintenance['job_orders'])->contains('id', $plainJobOrder->id)
                    && collect($activities)->firstWhere('value', 'cleaning')['job_orders'] === null;
            })
            ->etc());

    expect(fn () => StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'maintenance']))->toThrow(ValidationException::class)
        ->and(fn () => StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'maintenance', 'job_order_id' => $plainJobOrder->id]))->toThrow(ValidationException::class);

    $this->travelTo(now('UTC')->setTime(10, 0));
    $maintenance = StartManufactureNonProductiveSession::make()->action($user, $this->production, ['activity_type' => 'maintenance', 'job_order_id' => $soapJobOrder->id]);
    $this->travel(30)->minutes();
    $maintenance = CloseManufactureTaskSession::make()->action($maintenance, []);

    expect($maintenance->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and($maintenance->job_order_id)->toBe($soapJobOrder->id)
        ->and((float) $maintenance->hours)->toBe(0.5)
        ->and($maintenance->band_code)->toBe('2')
        ->and((float) $maintenance->hourly_rate)->toBe(14.0)
        ->and((float) $maintenance->pay)->toBe(7.0)
        ->and($maintenance->units_per_hour)->toBeNull()
        ->and($maintenance->is_under_target)->toBeFalse();

    $props = get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'from' => now()->toDateString(), 'to' => now()->toDateString(), 'activity' => 'maintenance']))
        ->viewData('page')['props'];
    $artisan = collect($props['artisans'])->firstWhere('user_id', $user->id);
    expect(collect($artisan['non_productive']['sessions'])->pluck('id')->all())->toBe([$maintenance->id])
        ->and($artisan['non_productive']['activities']['maintenance'])->toEqual(0.5);

    $this->travelBack();
});

test('HELP-4937 a job raised after its mix was recorded counts the kg already recorded on it and does not ask for another mix', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix  = rand(10000, 99999);
    $mixTask = StoreManufactureTask::make()->action($this->production, [
        'code'              => 'MXR'.$suffix,
        'name'              => 'Mixing '.$suffix,
        'is_piece_rate'     => false,
        'is_recorded_in_kg' => true,
    ]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BR'.$suffix, 'name' => 'Bath bomb '.$suffix]);
    $artefact->manufactureTasks()->sync([$mixTask->id => ['position' => 1, 'units_per_artefact' => 0.135]]);
    \Pest\Laravel\post(route('grp.models.artefact.manufacture-task.attach', ['artefact' => $artefact->id]), ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => 0.135, 'mix_batch_kg' => 50])
        ->assertSessionHasNoErrors();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 200]);
    ConfirmJobOrder::make()->action($jobOrder);
    $mix = $item->tasks()->first();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mix), ['quantity_made' => 100]);
    expect((float) $mix->refresh()->quantity_made)->toBe(27.0);

    \App\Actions\Production\JobOrderItem\UpdateJobOrderItem::make()->action($item->refresh(), ['quantity' => 740]);

    expect((float) $mix->refresh()->quantity_required)->toBe(99.9)
        ->and((float) $mix->quantity_made)->toBe(99.9)
        ->and($mix->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    foreach ([[0.05, 37.0, 99.9, JobOrderItemTaskStateEnum::DONE], [0.27, 199.8, 100.0, JobOrderItemTaskStateEnum::IN_PROGRESS], [0.135, 99.9, 100.0, JobOrderItemTaskStateEnum::DONE]] as [$units, $required, $made, $state]) {
        \App\Actions\Production\Artefact\AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => $units, 'mix_batch_kg' => 50]);

        expect((float) $mix->refresh()->quantity_required)->toBe($required)
            ->and((float) $mix->quantity_made)->toBe($made)
            ->and($mix->state)->toBe($state)
            ->and((float) $mix->sessions()->first()->quantity_made)->toBe(100.0);
    }
});

test('HELP-5020 a recipe changed and changed back leaves a mix shared by two jobs as it was', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix   = rand(10000, 99999);
    $mixTask  = StoreManufactureTask::make()->action($this->production, ['code' => 'MXB'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BB'.$suffix, 'name' => 'Bath bomb '.$suffix]);
    $artefact->manufactureTasks()->sync([$mixTask->id => ['position' => 1, 'units_per_artefact' => 0.5, 'mix_batch_kg' => 50]]);

    $mixes = collect([1, 2])->map(function () use ($artefact) {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 100]);
        ConfirmJobOrder::make()->action($jobOrder);

        return $item->tasks()->first();
    });
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mixes[0]), ['quantity_made' => 100]);

    foreach ([0.25, 0.5] as $units) {
        \App\Actions\Production\Artefact\AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $mixTask->id, 'position' => 1, 'units_per_artefact' => $units, 'mix_batch_kg' => 50]);

        foreach ($mixes as $mix) {
            expect((float) $mix->refresh()->quantity_required)->toBe(100 * $units)
                ->and((float) $mix->quantity_made)->toBe(50.0)
                ->and($mix->state)->toBe(JobOrderItemTaskStateEnum::DONE);
        }
    }
});

test('HELP-5020 extra a manager authorised follows the recipe, so correcting it afterwards leaves the line at what was ordered', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix   = rand(10000, 99999);
    $making   = StoreManufactureTask::make()->action($this->production, ['code' => 'MKX'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'EX'.$suffix, 'name' => 'Extra '.$suffix]);
    $artefact->manufactureTasks()->sync([$making->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 120]);
    ConfirmJobOrder::make()->action($jobOrder);
    $session = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $item->tasks()->first()), ['quantity_made' => 120]);
    $jobOrder->refresh()->update(['data' => array_merge($jobOrder->data ?? [], ['overproductions' => [['session_id' => $session->id, 'quantity' => 20]]])]);

    \App\Actions\Production\Artefact\AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $making->id, 'position' => 1, 'units_per_artefact' => 0.1]);
    expect($jobOrder->refresh()->data['overproductions'][0])->toMatchArray(['quantity' => 2, 'authorised_quantity' => 20]);

    \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($session->refresh(), ['quantity_made' => 100], 'Supervisor');
    expect((int) $item->refresh()->quantity)->toBe(100)
        ->and($jobOrder->refresh()->data['overproductions'])->toBe([]);
});

test('HELP-5028 a step suggests the fastest artisans of the same step in the family, and shows their speeds to whoever runs the floor', function () {
    $suffix     = rand(1000, 9999);
    $department = \App\Actions\Production\ArtefactDepartment\StoreArtefactDepartment::make()->action($this->production, ['code' => 'SUGD'.$suffix, 'name' => 'Suggestions']);
    $family     = \App\Actions\Production\ArtefactFamily\StoreArtefactFamily::make()->action($department, ['code' => 'SUGF'.$suffix, 'name' => 'Suggestions family']);
    $task       = stepTestManufactureTask($this->production, 'SUGT'.$suffix, 'Suggested step');

    [$artefact, $sibling, $inPacks] = collect(['A' => 1, 'B' => 1, 'C' => 4])->map(function (int $units, string $letter) use ($suffix, $family, $task) {
        $artefact = StoreArtefact::make()->action($this->production, [
            'code'  => 'SUG'.$letter.$suffix,
            'name'  => 'Suggested '.$letter,
            'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        ]);
        $artefact->update(['artefact_family_id' => $family->id]);
        $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => $units]]);

        return $artefact->refresh();
    })->values()->all();

    $today    = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);
    $stepOf   = function (Artefact $artefact, int $quantity, ?string $plannedFor = null) {
        $jobOrder = StoreJobOrder::make()->action($this->production, array_filter(['planned_for' => $plannedFor]));

        return StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => $quantity])->tasks()->first();
    };
    $siblingStep = $stepOf($sibling, 100);
    $packStep    = $stepOf($inPacks, 100);
    $step        = $stepOf($artefact, 40, $today);

    [$fast, $steady, $fewSessions] = collect(range(1, 3))->map(fn () => dayPlanOperator($this->organisation))->all();

    $record = fn (\App\Models\Production\JobOrderItemTask $on, Employee $employee, float $quantity, int $minutes = 60, array $extra = []) => ManufactureTaskSession::create([
        'group_id'               => $on->group_id,
        'organisation_id'        => $on->organisation_id,
        'production_id'          => $on->production_id,
        'job_order_item_task_id' => $on->id,
        'manufacture_task_id'    => $on->manufacture_task_id,
        'user_id'                => $this->guest->getUser()->id,
        'employee_id'            => $employee->id,
        'state'                  => ManufactureTaskSessionStateEnum::CLOSED,
        'activity_type'          => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
        'started_at'             => now()->subDays(2),
        'ended_at'               => now()->subDays(2)->addMinutes($minutes),
        'quantity_made'          => $quantity,
        ...$extra,
    ]);

    foreach ([10, 20, 60] as $quantity) {
        $record($siblingStep, $fast, $quantity);
        $record($siblingStep, $steady, 15, 90, ['break_minutes' => 30]);
    }
    $record($siblingStep, $fewSessions, 500);
    $record($siblingStep, $fewSessions, 500);

    $record($siblingStep, $fewSessions, 500, 10);
    $record($siblingStep, $fewSessions, 500, 60, ['is_combined' => true]);
    $record($siblingStep, $fewSessions, 500, 60, ['activity_type' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::DEVELOPMENT]);
    $record($siblingStep, $fewSessions, 500, 60, ['left_open_after_shift_at' => now()->subDay()]);
    $record($siblingStep, $fewSessions, 500, 60, ['state' => ManufactureTaskSessionStateEnum::VOIDED]);
    $record($packStep, $fewSessions, 500);

    $artefact->manufactureTasks()->updateExistingPivot($task->id, ['standard_rate' => 20]);
    $sibling->manufactureTasks()->updateExistingPivot($task->id, ['standard_rate' => 20]);
    ManufactureTaskSession::where('job_order_item_task_id', $siblingStep->id)->update(['standard_rate' => 20]);
    foreach (range(1, 3) as $ignored) {
        $record($siblingStep, $fewSessions, 200, 60, ['standard_rate' => 2]);
        $record($siblingStep, $fewSessions, 200);
    }

    $expected = [
        ['id' => $fast->id, 'name' => $fast->contact_name, 'rate' => 20.0, 'low' => null, 'high' => null, 'hours' => 2.0, 'sessions' => 3, 'clocked_in' => false],
        ['id' => $steady->id, 'name' => $steady->contact_name, 'rate' => 15.0, 'low' => null, 'high' => null, 'hours' => 2.7, 'sessions' => 3, 'clocked_in' => false],
    ];
    $suggest = fn () => \App\Actions\Production\Artisan\GetStepArtisanSuggestions::run(
        $this->production->refresh(),
        \App\Models\Production\JobOrderItemTask::whereKey($step->id)->get()
    )[$step->id] ?? [];

    expect($suggest())->toEqual($expected);

    $planRow = collect(get(route('grp.org.productions.show.operations.day_plan', [$this->organisation->slug, $this->production->slug, 'date' => $today]))->viewData('page')['props']['data']['data'])
        ->firstWhere('job_order_id', $step->job_order_id);
    expect($planRow['steps'][0]['suggestions'])->toEqual($expected);

    $jobOrderPage = fn () => get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $step->jobOrder->slug]))
        ->viewData('page')['props']['items'][0]['tasks'][0]['owners'][0];
    expect($jobOrderPage()['suggestions'])->toEqual($expected);

    $secondTask = stepTestManufactureTask($this->production, 'SUGS'.$suffix, 'Second suggested step');
    $twoSteps   = StoreArtefact::make()->action($this->production, [
        'code'  => 'SUGD'.$suffix,
        'name'  => 'Suggested D',
        'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
    ]);
    $twoSteps->update(['artefact_family_id' => $family->id]);
    $twoSteps->manufactureTasks()->sync([
        $task->id       => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 20],
        $secondTask->id => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    $twoStepsJob = $stepOf($twoSteps->refresh(), 60)->jobOrder;
    $secondStep  = $twoStepsJob->jobOrderItems()->first()->tasks()->where('manufacture_task_id', $secondTask->id)->first();
    foreach (range(1, 3) as $ignored) {
        $record($secondStep, $steady, 20);
        $record($secondStep, $fewSessions, 40);
    }

    $wholeJob = fn (array $parameters) => collect(get(route('grp.org.productions.show.to_produce.job_artisan_suggestions', [
        $this->organisation->slug, $this->production->slug, ...$parameters,
    ]))->assertOk()->json())->map(fn (array $row) => [$row['id'], (float) $row['hours'], $row['sessions'], $row['steps']])->all();
    $line = ['artefact_id' => $twoSteps->id, 'quantity' => 60];

    expect($wholeJob(['job_order_id' => $step->job_order_id]))->toBe([[$fast->id, 2.0, 3, 1], [$steady->id, 2.7, 3, 1]])
        ->and($wholeJob(['lines' => [$line]]))->toBe([[$steady->id, 7.0, 3, 2]])
        ->and($wholeJob(['lines' => [[...$line, 'steps' => [$secondStep->artefact_manufacture_task_id]]]]))
        ->toBe([[$fewSessions->id, 1.5, 3, 1], [$steady->id, 3.0, 3, 1]])
        ->and($wholeJob(['job_order_id' => $twoStepsJob->id]))->toBe([[$steady->id, 7.0, 3, 2]]);

    $orgStock = labelTestOrgStock($this->organisation, $this->group);
    Artefact::where('org_stock_id', $orgStock->id)->update(['org_stock_id' => null]);
    $twoSteps->update(['org_stock_id' => $orgStock->id]);
    $boardLine = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $orgStock->stock_id,
        'org_stock_id'    => $orgStock->id,
        'quantity'        => 60 / max(1, (int) $orgStock->packed_in),
    ]);
    expect($wholeJob(['ids' => [$boardLine->id]]))->toBe([[$steady->id, 7.0, 3, 2]]);
    $boardLine->update(['job_order_id' => $twoStepsJob->id]);
    expect($wholeJob(['ids' => [$boardLine->id]]))->toBe([]);

    $secondStep->update(['employee_id' => $fewSessions->id]);
    expect($wholeJob(['job_order_id' => $twoStepsJob->id]))->toBe([[$fast->id, 3.0, 3, 1], [$steady->id, 4.0, 3, 1]]);

    $step->jobOrder->update(['employee_id' => $steady->id]);
    $preparer = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $preparer->employees()->attach($steady->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);
    $preparer->givePermissionTo("productions_operations.{$this->production->id}.view", "productions_operations.{$this->production->id}.prepare");
    actingAs($preparer);
    expect($jobOrderPage())->toMatchArray(['can_assign' => true, 'suggestions' => []]);
    get(route('grp.org.productions.show.to_produce.job_artisan_suggestions', [$this->organisation->slug, $this->production->slug, 'job_order_id' => $step->job_order_id]))->assertForbidden();
    actingAs($this->guest->getUser());

    $exclusion = \App\Actions\Production\ManufactureDayPlan\StoreArtisanExclusion::make()->action($this->production, ['employee_id' => $fast->id, 'artefact_id' => $artefact->id]);
    expect(array_column($suggest(), 'id'))->toBe([$steady->id])
        ->and(array_column($wholeJob(['job_order_id' => $step->job_order_id]), 0))->toBe([$steady->id])
        ->and(array_column($wholeJob(['job_order_id' => $twoStepsJob->id]), 0))->toBe([$fast->id, $steady->id]);
    \App\Actions\Production\ManufactureDayPlan\DeleteArtisanExclusion::make()->action($exclusion);
    expect(array_column($suggest(), 'id'))->toBe([$fast->id, $steady->id]);

    $record($siblingStep, $fast, 30, 60, ['standard_rate' => 20]);
    expect($suggest()[0])->toMatchArray(['rate' => 25.0, 'low' => null, 'high' => null, 'sessions' => 4]);
    $record($siblingStep, $fast, 30, 60, ['standard_rate' => 20]);
    expect($suggest()[0])->toMatchArray(['rate' => 30.0, 'sessions' => 5])
        ->and($suggest()[0]['low'])->toBeLessThan(30)
        ->and($suggest()[0]['high'])->toBeGreaterThan(30);
    ManufactureTaskSession::where('job_order_item_task_id', $siblingStep->id)->where('employee_id', $fast->id)->where('quantity_made', '>=', 30)
        ->update(['started_at' => now()->subDays(90), 'ended_at' => now()->subDays(90)->addHour()]);
    expect($suggest()[0]['rate'])->toBeLessThan(20.0);

    $task->artisans()->attach($steady->id, ['position' => 1]);
    expect(array_column($suggest(), 'id'))->toBe([$steady->id]);

    $artefact->update(['is_in_development' => true]);
    expect($suggest())->toBe([]);
});

test('HELP-5134 a carried job raised later takes the mix its order recorded and no line was given', function () {
    $user = auth()->user();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix     = rand(10000, 99999);
    $mixTask    = StoreManufactureTask::make()->action($this->production, ['code' => 'MXK'.$suffix, 'name' => 'Mixing '.$suffix, 'is_piece_rate' => false, 'is_recorded_in_kg' => true]);
    $makingTask = StoreManufactureTask::make()->action($this->production, ['code' => 'MKK'.$suffix, 'name' => 'Making '.$suffix, 'is_piece_rate' => true]);
    $artefact   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'ZSK'.$suffix, 'name' => 'Basket '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $mixTask->id    => ['position' => 1, 'units_per_artefact' => 0.2],
        $makingTask->id => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 300]);
    ConfirmJobOrder::make()->action($jobOrder);
    $mix    = $item->tasks()->where('manufacture_task_id', $mixTask->id)->first();
    $making = $item->tasks()->where('manufacture_task_id', $makingTask->id)->first();

    $mixSession = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mix), ['quantity_made' => 100]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 20, 'outcome' => 'carry_over']);

    $carriedItem = \App\Models\Production\JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail()->jobOrderItems()->first();
    $carriedMix  = $carriedItem->tasks()->where('manufacture_task_id', $mixTask->id)->first();

    expect((float) $carriedMix->quantity_required)->toBe(0.0)
        ->and((float) $carriedMix->quantity_made)->toBe(0.0)
        ->and((float) $mix->refresh()->quantity_made)->toBe(60.0);

    \App\Actions\Production\JobOrderItem\UpdateJobOrderItem::make()->action($carriedItem->refresh(), ['quantity' => 500]);

    expect((float) $carriedMix->refresh()->quantity_made)->toBe(40.0)
        ->and((float) $carriedMix->quantity_required)->toBe(44.0)
        ->and(round((float) $mix->refresh()->quantity_made + (float) $carriedMix->quantity_made, 3))->toBe(100.0)
        ->and((float) $mixSession->refresh()->quantity_made)->toBe(100.0);

    \App\Actions\Production\JobOrderItem\UpdateJobOrderItem::make()->action($carriedItem->refresh(), ['quantity' => 480]);

    expect((float) $carriedMix->refresh()->quantity_made)->toBe(40.0)
        ->and((float) $carriedMix->quantity_required)->toBe(40.0)
        ->and($carriedMix->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('HELP-5151 a step added to the recipe skips lines already in stock, and saving the recipe again takes such a step off them and closes the job', function () {
    $shrinking = stepTestManufactureTask($this->production, 'SHRINK51', 'Shrinking 5151');
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $make = fn ($item, int $quantity) => CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first()),
        ['quantity_made' => $quantity]
    );

    $jobOrder    = StoreJobOrder::make()->action($this->production, []);
    $inStock     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 3]);
    $zero        = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
    $notReceived = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 3]);
    $allInStock  = StoreJobOrder::make()->action($this->production, []);
    $onlyLine    = StoreJobOrderItem::make()->action($allInStock, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
    ConfirmJobOrder::make()->action($jobOrder);
    ConfirmJobOrder::make()->action($allInStock);
    $make($inStock, 3);
    $make($zero, 2);
    $make($notReceived, 3);
    $make($onlyLine, 2);
    $inStock->update(['quantity_received' => 3]);
    $zero->update(['quantity' => 0]);
    $onlyLine->update(['quantity_received' => 2]);

    $recipe = fn () => SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$this->artefact->id],
        'steps'     => [
            ['manufacture_task_id' => $this->manufactureTask->id, 'position' => 1, 'units_per_artefact' => 1],
            ['manufacture_task_id' => $shrinking->id, 'position' => 2, 'units_per_artefact' => 1],
        ],
    ]);
    $recipe();

    expect($inStock->tasks()->where('manufacture_task_id', $shrinking->id)->exists())->toBeFalse()
        ->and($zero->tasks()->where('manufacture_task_id', $shrinking->id)->exists())->toBeFalse()
        ->and($onlyLine->tasks()->where('manufacture_task_id', $shrinking->id)->exists())->toBeFalse()
        ->and($notReceived->tasks()->where('manufacture_task_id', $shrinking->id)->value('state'))->toBe(JobOrderItemTaskStateEnum::TODO);

    $recipeStep = ArtefactManufactureTask::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $shrinking->id)->first();
    foreach ([$inStock, $onlyLine] as $item) {
        $item->tasks()->create([
            'artefact_manufacture_task_id' => $recipeStep->id,
            'manufacture_task_id'          => $shrinking->id,
            'group_id'                     => $item->group_id,
            'organisation_id'              => $item->organisation_id,
            'production_id'                => $this->production->id,
            'job_order_id'                 => $item->job_order_id,
            'state'                        => JobOrderItemTaskStateEnum::TODO,
            'position'                     => 2,
            'quantity_required'            => $item->quantity,
        ]);
    }
    $allInStock->refresh();
    expect($allInStock->state)->toBe(JobOrderStateEnum::CONFIRMED);
    $allInStock->update(['data' => array_merge($allInStock->data ?? [], ['hold' => ['reason' => 'test']])]);

    $recipe();

    expect($inStock->tasks()->pluck('manufacture_task_id')->all())->toBe([$this->manufactureTask->id])
        ->and($onlyLine->tasks()->pluck('manufacture_task_id')->all())->toBe([$this->manufactureTask->id])
        ->and($notReceived->tasks()->where('manufacture_task_id', $shrinking->id)->exists())->toBeTrue()
        ->and($allInStock->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED);

    $allInStock->update(['data' => Arr::except($allInStock->data, 'hold')]);
    expect(ReceiveJobOrderIntoStock::closeIfAllReceived($allInStock))->toBeTrue()
        ->and($allInStock->refresh()->state)->toBe(JobOrderStateEnum::RECEIVED)
        ->and($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

/**
 * @return array{0: \App\Models\Production\JobOrderItemTask, 1: Employee, 2: Employee, 3: \App\Models\SysAdmin\User, 4: \App\Models\SysAdmin\User, 5: \App\Models\Production\JobOrder, 6: \App\Models\Production\JobOrderItem}
 */
function splitMakingFixture(object $test): array
{
    [$artisanA, $artisanB, $jobOrder, $line, $tasks] = stepOwnerFixture($test);
    [$mix, $making] = $tasks->all();
    $mix->update(['quantity_made' => $mix->quantity_required, 'state' => JobOrderItemTaskStateEnum::DONE]);

    $userA = $test->guest->getUser();
    $userB = stepTestSecondOperator($test->group);
    $userA->employees()->sync([$artisanA->id => ['group_id' => $test->group->id, 'organisation_id' => $test->organisation->id]]);
    $userB->employees()->sync([$artisanB->id => ['group_id' => $test->group->id, 'organisation_id' => $test->organisation->id]]);

    patch(route('grp.models.job-order-item-task.split', ['jobOrderItemTask' => $making->id]), ['allotments' => [
        ['employee_id' => $artisanA->id, 'quantity' => 700],
        ['employee_id' => $artisanB->id, 'quantity' => 644],
    ]])->assertSessionHasNoErrors();

    return [$making->refresh(), $artisanA, $artisanB, $userA, $userB, $jobOrder, $line];
}

test('one step is split between two artisans who work it at once, and it is done when both shares are', function () {
    [$making, $artisanA, $artisanB, $userA, $userB, $jobOrder, $line] = splitMakingFixture($this);

    $sessionA = StartManufactureTaskSession::make()->action($userA, $making);
    $sessionB = StartManufactureTaskSession::make()->action($userB, $making);

    expect(fn () => StartManufactureTaskSession::make()->action(stepTestSecondOperator($this->group), $making->refresh()))->toThrow(\Illuminate\Validation\ValidationException::class, 'This step is split between');
    patch(route('grp.models.job-order-item-task.split', ['jobOrderItemTask' => $making->id]), ['allotments' => []])->assertSessionHasErrors('allotments');
    expect($making->allotments()->count())->toBe(2);

    CloseManufactureTaskSession::make()->action($sessionA, ['quantity_made' => 700, 'rate_confirmed' => true]);

    expect($making->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS)
        ->and((float) $making->quantity_made)->toBe(700.0)
        ->and(fn () => StartManufactureTaskSession::make()->action($userA, $making))->toThrow(\Illuminate\Validation\ValidationException::class, 'Your share of this step is done');

    CloseManufactureTaskSession::make()->action($sessionB, ['quantity_made' => 644, 'rate_confirmed' => true]);

    expect($making->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($line->refresh()->quantity)->toBe(1344)
        ->and($jobOrder->jobOrderItems()->count())->toBe(1);

    $item = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))
        ->viewData('page')['props']['items'])->firstWhere('id', $line->id);
    expect(collect($item['tasks'][1]['owners'][0]['split'])->map(fn (array $share) => [$share['employee_id'], $share['quantity'], $share['made']])->all())
        ->toBe([[$artisanA->id, 700.0, 700.0], [$artisanB->id, 644.0, 644.0]]);

    $userA->employees()->detach($artisanA->id);
});

test('an artisan who finishes their part short hands the rest to the other, and making past a share takes it from the other', function () {
    [$making, $artisanA, $artisanB, $userA, $userB] = splitMakingFixture($this);

    $sessionA = StartManufactureTaskSession::make()->action($userA, $making);
    CloseManufactureTaskSession::make()->action($sessionA, ['quantity_made' => 500, 'outcome' => 'complete', 'rate_confirmed' => true]);

    expect($making->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS)
        ->and((float) $making->quantity_required)->toBe(1344.0)
        ->and($making->allotments()->pluck('quantity', 'employee_id')->map(fn ($quantity) => (float) $quantity)->all())
        ->toBe([$artisanA->id => 500.0, $artisanB->id => 844.0]);

    $sessionB = StartManufactureTaskSession::make()->action($userB, $making);
    CloseManufactureTaskSession::make()->action($sessionB, ['quantity_made' => 800, 'outcome' => 'complete', 'rate_confirmed' => true]);

    expect($making->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $making->quantity_made)->toBe(1300.0);

    $userA->employees()->detach($artisanA->id);
});

test('a job carried while a step is split between artisans stays split between the same artisans (HELP-5328)', function () {
    [$making, $artisanA, $artisanB, $userA, $userB, $jobOrder] = splitMakingFixture($this);

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($userA, $making), ['quantity_made' => 300, 'outcome' => 'carry_over', 'rate_confirmed' => true]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($userB, $making->refresh()), ['quantity_made' => 400, 'outcome' => 'carry_over', 'rate_confirmed' => true]);

    $carried       = JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail();
    $carriedMaking = $carried->jobOrderItems()->first()->tasks()->where('manufacture_task_id', $making->manufacture_task_id)->firstOrFail();

    expect($carried->employee_id)->toBe($artisanA->id)
        ->and((float) $carriedMaking->quantity_required)->toBe(644.0)
        ->and($carriedMaking->allotments()->pluck('quantity', 'employee_id')->map(fn ($quantity) => (float) $quantity)->all())
        ->toBe([$artisanA->id => 322.0, $artisanB->id => 322.0]);

    foreach ([$userA, $userB] as $user) {
        $card = collect(actingAs($user)->get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
            ->viewData('page')['props']['tasks'])->firstWhere('id', $carriedMaking->id);
        expect($card['is_mine'])->toBeTrue()
            ->and($card['quantity_required'])->toBe(322.0);
    }

    $userA->employees()->detach($artisanA->id);
});

test('making past your share takes it from what the other artisan still has to make, and the other sees only what is left of theirs', function () {
    [$making, $artisanA, $artisanB, $userA, $userB] = splitMakingFixture($this);

    $sessionA = StartManufactureTaskSession::make()->action($userA, $making);
    CloseManufactureTaskSession::make()->action($sessionA, ['quantity_made' => 750, 'rate_confirmed' => true]);

    expect($making->allotments()->pluck('quantity', 'employee_id')->map(fn ($quantity) => (float) $quantity)->all())
        ->toBe([$artisanA->id => 750.0, $artisanB->id => 594.0]);

    $card = collect(actingAs($userB)->get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['tasks'])->firstWhere('id', $making->id);
    expect($card['quantity_required'])->toBe(594.0)
        ->and($card['quantity_made'])->toBe(0.0)
        ->and($card['is_mine'])->toBeTrue()
        ->and($card['can_start'])->toBeTrue()
        ->and($card['split']['others_left'])->toBe(0.0)
        ->and($card['split']['step_left'])->toBe(594.0);

    $userA->employees()->detach($artisanA->id);
});

test('a step split must add up, keep what each artisan made, and never split a kg step; an empty list merges it back', function () {
    [$making, $artisanA, $artisanB, $userA] = splitMakingFixture($this);
    $url = route('grp.models.job-order-item-task.split', ['jobOrderItemTask' => $making->id]);

    patch($url, ['allotments' => [['employee_id' => $artisanA->id, 'quantity' => 700], ['employee_id' => $artisanB->id, 'quantity' => 600]]])->assertSessionHasErrors('allotments');

    $sessionA = StartManufactureTaskSession::make()->action($userA, $making);
    CloseManufactureTaskSession::make()->action($sessionA, ['quantity_made' => 300, 'rate_confirmed' => true]);
    patch($url, ['allotments' => [['employee_id' => $artisanA->id, 'quantity' => 200], ['employee_id' => $artisanB->id, 'quantity' => 1144]]])->assertSessionHasErrors('allotments');
    expect(session('errors')->first('allotments'))->toContain('300');

    $mix = $making->jobOrderItem->tasks()->orderBy('position')->first();
    $mix->update(['state' => JobOrderItemTaskStateEnum::TODO]);
    patch(route('grp.models.job-order-item-task.split', ['jobOrderItemTask' => $mix->id]), ['allotments' => [
        ['employee_id' => $artisanA->id, 'quantity' => (float) $mix->quantity_required - 1],
        ['employee_id' => $artisanB->id, 'quantity' => 1],
    ]])->assertSessionHasErrors('allotments');

    patch($url, ['allotments' => []])->assertSessionHasNoErrors();
    expect($making->allotments()->count())->toBe(0)
        ->and($making->refresh()->assigneeId())->toBe($artisanA->id);

    $userA->employees()->detach($artisanA->id);
});

test('on the floor a split step is for its sharers only: each starts beside the other, the line operator without a share no longer sees it', function () {
    [$artisanA, $artisanB, , $line, $tasks] = stepOwnerFixture($this);
    [$mix, $making] = $tasks->all();
    $mix->update(['quantity_made' => $mix->quantity_required, 'state' => JobOrderItemTaskStateEnum::DONE]);
    $artisanC = dayPlanOperator($this->organisation);

    $workers = collect([$artisanA, $artisanB, $artisanC])->mapWithKeys(function (Employee $employee) {
        $worker = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $worker->employees()->attach($employee->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);
        $worker->givePermissionTo("productions_operations.{$this->production->id}.view");

        return [$employee->id => $worker];
    });
    $floorCard = function (Employee $employee) use ($workers, $making) {
        actingAs($workers[$employee->id]);
        $card = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks'])->firstWhere('id', $making->id);
        actingAs($this->guest->getUser());

        return $card;
    };

    expect($floorCard($artisanA))->not->toBeNull();

    patch(route('grp.models.job-order-item-task.split', ['jobOrderItemTask' => $making->id]), ['allotments' => [
        ['employee_id' => $artisanB->id, 'quantity' => 1000],
        ['employee_id' => $artisanC->id, 'quantity' => 344],
    ]])->assertSessionHasNoErrors();

    expect($floorCard($artisanA))->toBeNull()
        ->and($floorCard($artisanB)['quantity_required'])->toBe(1000.0)
        ->and(fn () => StartManufactureTaskSession::make()->action($workers[$artisanA->id], $making->refresh()))->toThrow(ValidationException::class, 'not addressed to you');

    $sessionC = StartManufactureTaskSession::make()->action($workers[$artisanC->id], $making->refresh());
    expect($floorCard($artisanB)['can_start'])->toBeTrue();
    $sessionB = StartManufactureTaskSession::make()->action($workers[$artisanB->id], $making->refresh());
    CloseManufactureTaskSession::make()->action($sessionC, ['quantity_made' => 344, 'rate_confirmed' => true]);

    expect($floorCard($artisanC))->toBeNull()
        ->and($sessionB->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN);

    \App\Actions\Production\JobOrderItem\UpdateJobOrderItem::make()->action($line->refresh(), ['quantity' => 1300]);
    expect($making->allotments()->pluck('quantity', 'employee_id')->map(fn ($quantity) => (float) $quantity)->all())
        ->toBe([$artisanB->id => 956.0, $artisanC->id => 344.0]);
});

test('HELP-5182 later steps recorded at a grown size come down with the line when their entries are corrected or voided', function () {
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    $suffix   = rand(10000, 99999);
    $newTask  = fn (string $code) => StoreManufactureTask::make()->action($this->production, ['code' => $code.$suffix, 'name' => $code.' '.$suffix, 'is_piece_rate' => true]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'LB'.$suffix, 'name' => 'Lip balm '.$suffix]);
    $artefact->manufactureTasks()->sync([
        $newTask('POU')->id => ['position' => 1, 'units_per_artefact' => 1],
        $newTask('LAB')->id => ['position' => 2, 'units_per_artefact' => 1],
        $newTask('PAC')->id => ['position' => 3, 'units_per_artefact' => 0.1667],
    ]);

    $record  = fn (\App\Models\Production\JobOrderItemTask $step, float $quantity) => CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $step->refresh()), ['quantity_made' => $quantity]);
    $correct = fn (ManufactureTaskSession $session, float $quantity) => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($session->refresh(), ['quantity_made' => $quantity], 'Martina');
    $grownLine = function () use ($artefact, $record) {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 384]);
        ConfirmJobOrder::make()->action($jobOrder);
        $steps   = $item->tasks()->orderBy('position')->get()->all();
        $pouring = $record($steps[0], 384);
        $jobOrder->refresh()->update(['data' => array_merge($jobOrder->data ?? [], ['overproductions' => [['session_id' => $pouring->id, 'quantity' => 18]]])]);

        return [$item, $steps, $pouring];
    };

    [$item, [$pour, $label, $pack], $pouring] = $grownLine();
    $labelling = $record($label, 384);
    $packing   = $record($pack, 64);

    $correct($pouring, 378);
    expect((int) $item->refresh()->quantity)->toBe(378)
        ->and((float) $label->refresh()->quantity_required)->toBe(384.0)
        ->and((float) $pack->refresh()->quantity_required)->toBe(64.0);

    $correct($labelling, 378);
    $correct($packing, 63);
    expect((float) $label->refresh()->quantity_required)->toBe(378.0)
        ->and($label->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $pack->refresh()->quantity_required)->toBe(63.0)
        ->and($pack->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($pour->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((int) $item->refresh()->quantity)->toBe(378);

    [$item, [, $label], $pouring] = $grownLine();
    $record($label, 200);
    $second = $record($label, 184);
    $correct($pouring, 378);
    expect((float) $label->refresh()->quantity_required)->toBe(384.0);

    \App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession::make()->action($second->refresh());
    expect((float) $label->refresh()->quantity_required)->toBe(378.0)
        ->and((float) $label->quantity_made)->toBe(200.0)
        ->and($label->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS);
});
