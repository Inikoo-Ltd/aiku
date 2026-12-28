<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 25 Nov 2024 11:48:10 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Production\Artefact\StoreArtefact;
use App\Actions\Production\Artisan\AttachArtisan;
use App\Actions\SysAdmin\Organisation\Seeders\SeedJobPositions;
use App\Actions\HumanResources\JobPosition\SyncEmployeeJobPositions;
use App\Models\HumanResources\JobPosition;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Models\HumanResources\Employee;
use App\Actions\Production\JobOrder\ConfirmJobOrder;
use App\Actions\Production\JobOrder\StoreJobOrder;
use App\Actions\Production\Production\SetProductionRawMaterialBatches;
use App\Actions\Production\ManufactureTask\StoreManufactureTask;
use App\Actions\Production\Artefact\AttachManufactureTaskToArtefact;
use App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep;
use App\Actions\Production\Artefact\DetachManufactureTaskFromArtefact;
use App\Actions\Production\Artefact\DetachRawMaterialFromRecipeStep;
use App\Models\Production\ArtefactManufactureTask;
use App\Actions\Production\JobOrderItem\StoreJobOrderItem;
use App\Actions\Production\JobOrderItem\SplitJobOrderItem;
use App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession;
use App\Enums\Production\Artisan\ArtisanPayTypeEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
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
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\JobOrderItem;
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

test('an artefact without a recipe still queues work through the default production task', function () {
    $this->artefact->manufactureTasks()->detach();

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);

    $task = $jobOrderItem->tasks()->first();
    expect($jobOrderItem->tasks()->count())->toBe(1)
        ->and($task->manufactureTask->code)->toBe('PROD')
        ->and((float)$task->quantity_required)->toBe(4.0)
        ->and($this->artefact->refresh()->manufactureTasks()->count())->toBe(1);

    $this->artefact->manufactureTasks()->detach();
});

test('attaching a task to an artefact backfills the work queue of open job orders', function () {
    $this->artefact->manufactureTasks()->detach();

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);

    AttachManufactureTaskToArtefact::make()->action($this->artefact, [
        'manufacture_task_id' => $this->manufactureTask->id,
        'units_per_artefact'  => 2,
    ]);

    $task = $jobOrderItem->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    expect($jobOrderItem->tasks()->count())->toBe(2)
        ->and((float)$task->quantity_required)->toBe(8.0);

    $this->artefact->manufactureTasks()->detach();
});

test('work queue is generated from the artefact recipe and sessions pay the worker', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 2],
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);

    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, [
        'artefact_id' => $this->artefact->id,
        'quantity'    => 10,
    ]);

    $task = $jobOrderItem->tasks()->first();
    expect($jobOrderItem->tasks()->count())->toBe(1)
        ->and($task->manufacture_task_id)->toBe($this->manufactureTask->id)
        ->and((float)$task->quantity_required)->toBe(20.0)
        ->and($task->state)->toBe(JobOrderItemTaskStateEnum::TODO)
        ->and($jobOrder->reference)->toStartWith('JO'.$this->organisation->slug.'-');

    $user = $this->guest->getUser();

    expect(fn () => StartManufactureTaskSession::make()->action($user, $task))
        ->toThrow(ValidationException::class);

    ConfirmJobOrder::make()->action($jobOrder);
    expect($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    expect($session->state)->toBe(ManufactureTaskSessionStateEnum::OPEN)
        ->and($session->started_at)->not->toBeNull()
        ->and($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS);

    expect(fn () => StartManufactureTaskSession::make()->action($user, $task))
        ->toThrow(ValidationException::class);

    $session = CloseManufactureTaskSession::make()->action($session, [
        'quantity_made'     => 15,
        'quantity_rejected' => 1,
    ]);
    expect($session->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and($session->ended_at)->not->toBeNull()
        ->and((float)$session->task_work_cost)->toBe((float)$this->manufactureTask->task_work_cost)
        ->and($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS)
        ->and((float)$task->quantity_made)->toBe(15.0);

    $secondSession = StartManufactureTaskSession::make()->action($user, $task);
    CloseManufactureTaskSession::make()->action($secondSession, ['quantity_made' => 5]);

    $task->refresh();
    expect($task->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float)$task->quantity_made)->toBe(20.0)
        ->and((float)$task->quantity_rejected)->toBe(1.0);
});

test('a step cannot be started before earlier steps in the job order are finished', function () {
    $secondTask = stepTestManufactureTask($this->production);

    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, ['date' => now()->subYear()]);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);

    [$firstTask, $secondJobTask] = $jobOrderItem->tasks()->orderBy('position')->get();
    $user = $this->guest->getUser();

    expect(fn () => StartManufactureTaskSession::make()->action($user, $secondJobTask))
        ->toThrow(ValidationException::class, 'Finish '.$this->manufactureTask->name.' first');

    $queue = collect(get(route('grp.org.productions.show.operations.dashboard', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['command_control']['queue']);
    expect($queue->firstWhere('id', $firstTask->id)['blocked_by_step'])->toBeNull()
        ->and($queue->firstWhere('id', $secondJobTask->id)['blocked_by_step'])->toBe($this->manufactureTask->name);

    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($user, $firstTask),
        ['quantity_made' => 5]
    );

    $session = StartManufactureTaskSession::make()->action($user, $secondJobTask);
    expect($session->state)->toBe(ManufactureTaskSessionStateEnum::OPEN);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 5]);
});

test('a second operator cannot start a step another operator already has open', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $jobOrderItem->tasks()->first();

    $firstUser  = $this->guest->getUser();
    $secondUser = stepTestSecondOperator($this->group);

    $session = StartManufactureTaskSession::make()->action($firstUser, $task);

    expect(fn () => StartManufactureTaskSession::make()->action($secondUser, $task))
        ->toThrow(ValidationException::class, 'Someone else is already working on this step');

    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 5]);
});

test('steps sharing a position still run one after the other, in the order they were queued', function () {
    $secondTask = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);

    [$earlier, $later] = $jobOrderItem->tasks()->orderBy('id')->get();
    $user = $this->guest->getUser();
    expect($earlier->manufacture_task_id)->toBe($this->manufactureTask->id);

    $floorTasks = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['tasks']);
    expect($floorTasks->firstWhere('id', $later->id)['blocked_by_step'])->toBe($earlier->manufactureTask->name)
        ->and($floorTasks->firstWhere('id', $earlier->id)['can_start'])->toBeTrue();

    expect(fn () => StartManufactureTaskSession::make()->action($user, $later))
        ->toThrow(ValidationException::class, 'Finish '.$earlier->manufactureTask->name.' first');

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $earlier), ['quantity_made' => 5]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $later), ['quantity_made' => 5]);

    expect($later->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('someone the job is not addressed to, or a job not on the floor, is refused before anything about its steps', function () {
    $secondTask = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    $blockedTask  = $jobOrderItem->tasks()->where('position', 2)->first();

    expect(fn () => StartManufactureTaskSession::make()->action($this->guest->getUser(), $blockedTask))
        ->toThrow(ValidationException::class, 'This job order has not been released to the floor');

    ConfirmJobOrder::make()->action($jobOrder);
    $outsider = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);

    expect(fn () => StartManufactureTaskSession::make()->action($outsider, $blockedTask))
        ->toThrow(ValidationException::class, 'This job is not addressed to you');
});

test('a step already under way keeps going when an earlier step is reopened by a void', function () {
    $secondTask = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$firstTask, $secondJobTask] = $jobOrderItem->tasks()->orderBy('position')->get();
    $user = $this->guest->getUser();

    $firstSession = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $firstTask), ['quantity_made' => 5]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $secondJobTask), ['quantity_made' => 2]);

    VoidManufactureTaskSession::make()->action($firstSession);
    expect($firstTask->refresh()->state)->not->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($secondJobTask->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS);

    $onTheFloor = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['tasks'])->firstWhere('id', $secondJobTask->id);
    expect($onTheFloor['blocked_by_step'])->toBeNull()
        ->and($onTheFloor['can_start'])->toBeTrue();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $secondJobTask), ['quantity_made' => 3]);
    expect($secondJobTask->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('recipe edits reorder and remove steps nobody has started on open job orders', function () {
    $secondTask = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    $firstStep = $jobOrderItem->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    $boxStep   = $jobOrderItem->tasks()->where('manufacture_task_id', $secondTask->id)->first();

    AttachManufactureTaskToArtefact::make()->action($this->artefact, ['manufacture_task_id' => $this->manufactureTask->id, 'position' => 3]);
    expect($firstStep->refresh()->position)->toBe(3);

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $boxStep), ['quantity_made' => 5]);

    DetachManufactureTaskFromArtefact::make()->action($this->artefact, $this->manufactureTask);
    expect(JobOrderItemTask::find($firstStep->id))->toBeNull()
        ->and(JobOrderItemTask::find($boxStep->id))->not->toBeNull();

    $singleStepArtefact = Artefact::where('production_id', $this->production->id)->where('code', 'ONE-STEP')->first()
        ?? StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'ONE-STEP', 'name' => 'Single step artefact']);
    $singleStepArtefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $singleStepJobOrder = StoreJobOrder::make()->action($this->production, []);
    $onlyStep           = StoreJobOrderItem::make()->action($singleStepJobOrder, ['artefact_id' => $singleStepArtefact->id, 'quantity' => 2])->tasks()->first();

    DetachManufactureTaskFromArtefact::make()->action($singleStepArtefact, $this->manufactureTask);
    expect(JobOrderItemTask::find($onlyStep->id))->not->toBeNull();

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('a step taken out of the recipe no longer holds up the steps after it', function () {
    $secondTask = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$removedStep, $laterStep] = $jobOrderItem->tasks()->orderBy('position')->get();
    $user = $this->guest->getUser();

    VoidManufactureTaskSession::make()->action(
        CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $removedStep), ['quantity_made' => 5])
    );
    DetachManufactureTaskFromArtefact::make()->action($this->artefact, $this->manufactureTask);
    expect(JobOrderItemTask::find($removedStep->id))->not->toBeNull();

    $onTheFloor = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['tasks'])->firstWhere('id', $laterStep->id);
    expect($onTheFloor['blocked_by_step'])->toBeNull();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $laterStep), ['quantity_made' => 5]);
    expect($laterStep->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('closing short can finish the job or carry the shortfall to a new job order', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user = $this->guest->getUser();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 25]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 10, 'outcome' => 'complete']);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float)$task->quantity_required)->toBe(10.0)
        ->and($item->refresh()->quantity)->toBe(10)
        ->and(\App\Models\Production\JobOrder::where('production_id', $this->production->id)->count())->toBe($before = \App\Models\Production\JobOrder::where('production_id', $this->production->id)->count());

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 25]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 10, 'outcome' => 'carry_over']);
    $carried = \App\Models\Production\JobOrder::where('production_id', $this->production->id)->orderByDesc('id')->first();
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($item->refresh()->quantity)->toBe(10)
        ->and($carried->id)->not->toBe($jobOrder->id)
        ->and($carried->state)->toBe(JobOrderStateEnum::CONFIRMED)
        ->and($carried->jobOrderItems()->first()->quantity)->toBe(15)
        ->and($carried->reference)->toBe($jobOrder->reference.'a')
        ->and((float)$carried->jobOrderItems()->first()->tasks()->first()->quantity_required)->toBe(15.0);

    $carriedTask    = $carried->jobOrderItems()->first()->tasks()->first();
    $carriedSession = StartManufactureTaskSession::make()->action($user, $carriedTask);
    CloseManufactureTaskSession::make()->action($carriedSession, ['quantity_made' => 5, 'outcome' => 'carry_over']);
    $carriedAgain = \App\Models\Production\JobOrder::where('production_id', $this->production->id)->orderByDesc('id')->first();

    expect($carriedAgain->reference)->toBe($jobOrder->reference.'b');

    $carriedItem = $carried->jobOrderItems()->first();
    expect(\App\Models\Production\JobOrderItem::carryOver(collect([$item->refresh()])))->toBe([
        'ordered_quantity' => 25,
        'carried_to'       => [['reference' => $carried->reference, 'slug' => $carried->slug, 'quantity' => 15]],
        'carried_from'     => null,
    ])
        ->and(\App\Models\Production\JobOrderItem::carryOver(collect([$carriedItem])))->toBe([
            'ordered_quantity' => 15,
            'carried_to'       => [['reference' => $carriedAgain->reference, 'slug' => $carriedAgain->slug, 'quantity' => 10]],
            'carried_from'     => ['reference' => $jobOrder->reference, 'slug' => $jobOrder->slug, 'ordered_quantity' => 25],
        ])
        ->and(\App\Models\Production\JobOrderItem::carryOverLabel(\App\Models\Production\JobOrderItem::carryOver(collect([$carriedAgain->jobOrderItems()->first()]))))
        ->toBe('carried from '.$carried->reference.' (ordered 25)');

    $addedByHand = StoreJobOrderItem::make()->action($carried, ['artefact_id' => $this->artefact->id, 'quantity' => 15]);
    expect(\App\Models\Production\JobOrderItem::carryOver(collect([$addedByHand])))->toBeNull()
        ->and(\App\Models\Production\JobOrderItem::carryOver(collect([$carriedItem]))['carried_from']['reference'])->toBe($jobOrder->reference);
    $addedByHand->delete();

    actingAs($user);
    get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.carry_over.ordered_quantity', 25)->where('items.0.carry_over.carried_to.0.reference', $carried->reference)->etc());
    $this->get(route('grp.org.productions.show.operations.job-orders.pdf', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))->assertOk();
    $this->patch(route('grp.models.job-order-item.update', [$item->id]), ['quantity' => 25])->assertSessionHasErrors('quantity');
    $this->patch(route('grp.models.job-order-item.update', [$item->id]), ['quantity' => 10])->assertSessionHasErrors('quantity');
    $this->patch(route('grp.models.job-order-item.update', [$carried->jobOrderItems()->first()->id]), ['quantity' => 15])->assertSessionHasErrors('quantity');
    expect($item->refresh()->quantity)->toBe(10)
        ->and($item->data['carried_to'])->toBe($carried->id)
        ->and((float) $task->refresh()->quantity_required)->toBe(10.0);

    $this->patch(route('grp.models.job-order-item.update', [$carriedAgain->jobOrderItems()->first()->id]), ['quantity' => 12])->assertSessionHasNoErrors();
});

test('pausing keeps the job and its count, and the floor links a carried job to the one it came from', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user  = auth()->user();
    $floor = fn () => get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]));

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 25]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task      = $item->tasks()->first();
    $jobOrders = \App\Models\Production\JobOrder::where('production_id', $this->production->id)->count();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $task), ['quantity_made' => 10]);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS)
        ->and((float) $task->quantity_made)->toBe(10.0)
        ->and((float) $task->quantity_required)->toBe(25.0)
        ->and($item->refresh()->quantity)->toBe(25)
        ->and(\App\Models\Production\JobOrder::where('production_id', $this->production->id)->count())->toBe($jobOrders);

    StartManufactureTaskSession::make()->action($user, $task);
    $floor()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('open_session.task.quantity_made', 10)
        ->where('open_session.task.continued_from', null)
        ->where('open_session.carry', ['reference' => $jobOrder->reference.'a', 'units_per_artefact' => 1, 'quantity' => 25])
        ->etc());
    get(route('grp.org.productions.show.operations.dashboard', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('command_control.open_session.carry.reference', $jobOrder->reference.'a')->where('command_control.open_session.task.continued_from', null)->has('command_control.open_session.task.artefact_image')->etc());

    $session = \App\Models\Production\ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)->first();
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 5, 'outcome' => 'carry_over']);
    $carried     = \App\Models\Production\JobOrder::find($item->refresh()->data['carried_to']);
    $carriedTask = $carried->jobOrderItems()->first()->tasks()->first();
    expect($carried->reference)->toBe($jobOrder->reference.'a')
        ->and((float) $carriedTask->quantity_required)->toBe(10.0);

    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->organisation->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $task->jobOrderItem->artefact->updateQuietly(['trade_unit_id' => $tradeUnit->id]);
    $path      = tempnam(sys_get_temp_dir(), 'fimg').'.png';
    file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    $pictures = collect(['front', 'back'])->map(function (string $name) use ($tradeUnit, $path) {
        $media = \App\Actions\Helpers\Media\StoreMediaFromFile::run($tradeUnit, ['path' => $path, 'originalName' => "$name.png", 'extension' => 'png', 'checksum' => md5($name)], 'image');
        $tradeUnit->images()->attach($media->id, ['group_id' => $tradeUnit->group_id, 'scope' => 'image', 'data' => '{}']);

        return $media;
    });
    $tradeUnit->updateQuietly(['image_id' => $pictures->last()->id]);

    $task->update(['state' => JobOrderItemTaskStateEnum::TODO]);
    $cards = collect($floor()->viewData('page')['props']['tasks'])->keyBy('id');
    expect($cards[$task->id]['artefact_images'])->toHaveCount(2)
        ->and($cards[$task->id]['artefact_images'][0]['source'])->toEqual(\App\Actions\Helpers\Images\GetPictureSources::run($pictures->last()->getImage()->resize(1200, 1200)))
        ->and($cards[$carriedTask->id]['continued_from'])->toBe($jobOrder->reference)
        ->and($cards[$carriedTask->id]['continued_in'])->toBeNull()
        ->and($cards[$task->id]['continued_in'])->toBe($carried->reference)
        ->and($cards[$task->id]['continued_from'])->toBeNull()
        ->and($cards[$task->id]['artefact_family_id'])->toBe($task->jobOrderItem->artefact->artefact_family_id)
        ->and($cards[$task->id])->toHaveKey('artefact_image');
    $task->update(['state' => JobOrderItemTaskStateEnum::DONE]);
});

test('making more than the job asked for needs a manager badge or pin and grows the job to what was made', function () {
    $boxing = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $boxing->id                => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    SeedJobPositions::make()->handle($this->organisation);
    $user = $this->guest->getUser();
    \Illuminate\Support\Facades\RateLimiter::clear('overproduction-manager-code:'.$user->id);

    $employeeWithPin = function (string $positionCode, string $pin) {
        $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(10000, 99999);
        $modelData['alias']           = 'Alias '.rand(10000, 99999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
        $modelData['username']        = 'overprod'.rand(10000, 99999);
        $modelData['password']        = 'secret-password';
        $employee                     = StoreEmployee::make()->action($this->organisation, $modelData);
        SyncEmployeeJobPositions::make()->handle($employee, [
            JobPosition::where('organisation_id', $this->organisation->id)->where('code', $positionCode)->first()->id => ['Production' => [$this->production->id]],
        ]);
        $employee->update(['pin' => $this->organisation->id.':'.$pin]);

        return $employee;
    };
    $operativePin = 'OP'.rand(100000, 999999);
    $managerPin   = 'MG'.rand(100000, 999999);
    $employeeWithPin('prod-c', $operativePin);
    $manager = $employeeWithPin('prod-m', $managerPin);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 20]);
    ConfirmJobOrder::make()->action($jobOrder);
    $mixing = $item->tasks()->orderBy('position')->first();

    $session = StartManufactureTaskSession::make()->action($user, $mixing);
    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 25]))
        ->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 25, 'manager_code' => $operativePin]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $session->update(['employee_id' => $manager->id]);
    expect(fn () => CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 25, 'manager_code' => $managerPin]))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Someone else must authorise your overproduction');
    $session->update(['employee_id' => null]);

    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 25, 'manager_code' => $managerPin, 'manager_method' => 'qr']);

    $tasks = $item->tasks()->orderBy('position')->get();
    expect($item->refresh()->quantity)->toBe(25)
        ->and((float) $tasks[0]->quantity_required)->toBe(25.0)
        ->and($tasks[0]->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and((float) $tasks[1]->quantity_required)->toBe(25.0)
        ->and($jobOrder->refresh()->data['overproductions'][0])->toMatchArray([
            'quantity' => 5,
            'manager'  => $manager->contact_name,
            'method'   => 'qr',
        ]);
});

test('closing a step at ten times its target rate needs a manager badge or pin', function () {
    ensurePayBandZero($this->production);
    $forming = stepTestManufactureTask($this->production, 'FORM', 'Forming');
    $forming->update(['is_piece_rate' => true, 'standard_rate' => 92]);
    $this->artefact->manufactureTasks()->sync([$forming->id => ['position' => 1, 'units_per_artefact' => 1]]);
    SeedJobPositions::make()->handle($this->organisation);
    $user = $this->guest->getUser();
    \Illuminate\Support\Facades\RateLimiter::clear('overproduction-manager-code:'.$user->id);

    $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
    $modelData['worker_number']   = 'W'.rand(10000, 99999);
    $modelData['alias']           = 'Alias '.rand(10000, 99999);
    $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
    $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
    $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
    $modelData['username']        = 'ratemgr'.rand(10000, 99999);
    $modelData['password']        = 'secret-password';
    $manager                      = StoreEmployee::make()->action($this->organisation, $modelData);
    SyncEmployeeJobPositions::make()->handle($manager, [
        JobPosition::where('organisation_id', $this->organisation->id)->where('code', 'prod-m')->first()->id => ['Production' => [$this->production->id]],
    ]);
    $managerPin = 'MG'.rand(100000, 999999);
    $manager->update(['pin' => $this->organisation->id.':'.$managerPin]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 640]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session->update(['started_at' => now()->subSeconds(6)]);
    expect(fn () => CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 640]))
        ->toThrow(ValidationException::class, 'against a target of 92, a manager must confirm it')
        ->and($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN)
        ->and((float) $task->refresh()->quantity_made)->toBe(0.0);

    $session->update(['started_at' => now()->subHour()]);
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 300]);
    expect((float) $task->refresh()->quantity_made)->toBe(300.0);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session->update(['started_at' => now()->subSeconds(6)]);
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 340, 'manager_code' => $managerPin]);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    $mixing = stepTestManufactureTask($this->production, 'KGFAST', 'Mixing by weight');
    $mixing->update(['is_piece_rate' => true, 'is_recorded_in_kg' => true, 'standard_rate' => 50]);
    $this->artefact->manufactureTasks()->sync([$mixing->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);

    $session = StartManufactureTaskSession::make()->action($user, $item->tasks()->first());
    $session->update(['started_at' => now()->subSeconds(6)]);
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 12, 'manager_code' => $managerPin]);
    expect($item->refresh()->quantity)->toBe(10)
        ->and($jobOrder->refresh()->data['overproductions'] ?? [])->toBe([]);

    $modelData['worker_number'] = 'W'.rand(10000, 99999);
    $modelData['alias']         = 'Alias '.rand(10000, 99999);
    $modelData['username']      = 'hourly'.rand(10000, 99999);
    $hourly                     = StoreEmployee::make()->action($this->organisation, $modelData);
    $hourly->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);

    $untargeted = stepTestManufactureTask($this->production, 'NOTGT', 'Making without target');
    $untargeted->update(['is_piece_rate' => true, 'is_recorded_in_kg' => false, 'standard_rate' => null]);
    $this->artefact->manufactureTasks()->sync([$untargeted->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 360]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session->update(['employee_id' => $hourly->id, 'started_at' => now()->subMinutes(40)]);
    expect(fn () => CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 180]))
        ->toThrow(ValidationException::class, 'a step with no target, by someone paid by the hour: a manager must confirm it')
        ->and($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN);
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 180, 'manager_code' => $managerPin]);
    expect((float) $task->refresh()->quantity_made)->toBe(180.0);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session->update(['employee_id' => null, 'started_at' => now()->subMinutes(40)]);
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 180]);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('without pay bands the artisan confirms an impossible rate on the tablet, and a simple board drop is never checked', function () {
    $production = StoreProduction::make()->action($this->organisation, ['code' => 'NOBND'.rand(100, 999), 'name' => 'No pay bands']);
    $forming    = stepTestManufactureTask($production, 'NBF'.rand(1000, 9999), 'Forming');
    $forming->update(['is_piece_rate' => true, 'standard_rate' => 60]);
    $artefact = StoreArtefact::make()->action($production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'NB-'.rand(1000, 9999), 'name' => 'No bands tea']);
    $artefact->manufactureTasks()->sync([$forming->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $user = $this->guest->getUser();

    $jobOrder = StoreJobOrder::make()->action($production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 620]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    expect($production->paysBySpeed())->toBeFalse();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session->update(['started_at' => now()->subSeconds(6)]);
    try {
        CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 300]);
        $this->fail('an impossible rate closed without being confirmed');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('rate_check')->not->toHaveKey('rate')
            ->and($e->errors()['rate_check'][0])->toContain('against a target of 60, check it and confirm');
    }
    expect($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN);

    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 300, 'rate_confirmed' => true]);
    expect((float) $task->refresh()->quantity_made)->toBe(300.0);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    CloseManufactureTaskSession::make()->fromBoard()->action($session->refresh(), ['quantity_made' => 320]);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    ensurePayBandZero($production);
    $jobOrder = StoreJobOrder::make()->action($production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 300]);
    ConfirmJobOrder::make()->action($jobOrder);
    $session = StartManufactureTaskSession::make()->action($user, $item->tasks()->first());
    $session->update(['started_at' => now()->subSeconds(6)]);
    expect(fn () => CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 300, 'rate_confirmed' => true]))
        ->toThrow(ValidationException::class, 'against a target of 60, a manager must confirm it');
});

test('a quantity only step records who made it and when with no hours and no rate prompt, an hourly step without target never asks a manager', function () {
    $user = $this->guest->getUser();

    $modelData                  = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
    $modelData['worker_number'] = 'W'.rand(10000, 99999);
    $modelData['alias']         = 'Alias '.rand(10000, 99999);
    $hourly                     = StoreEmployee::make()->action($this->organisation, $modelData);
    $hourly->update(['artisan_pay_type' => \App\Enums\Production\Artisan\ArtisanPayTypeEnum::HOURLY]);

    $filling = stepTestManufactureTask($this->production, 'FILLQ', 'Filling to order');
    $filling->update(['is_piece_rate' => true, 'is_quantity_only' => true, 'standard_rate' => 5]);
    $this->artefact->manufactureTasks()->sync([$filling->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session->update(['employee_id' => $hourly->id, 'started_at' => now()->subMinutes(40)]);
    get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('open_session.task.is_quantity_only', true)->where('open_session.task.step', 'Filling to order')->etc());

    expect(fn () => CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 3]))
        ->toThrow(ValidationException::class, 'a manager must authorise the extra 1');
    $session = CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 2])->refresh();
    expect($session->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and($session->user_id)->toBe($user->id)
        ->and($session->started_at->equalTo($session->ended_at))->toBeTrue()
        ->and((float) $session->hours)->toBe(0.0)
        ->and($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    $mixing = stepTestManufactureTask($this->production, 'MIXH', 'Mixing hourly');
    $mixing->update(['is_piece_rate' => false, 'standard_rate' => null]);
    $this->artefact->manufactureTasks()->sync([$mixing->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 180]);
    ConfirmJobOrder::make()->action($jobOrder);

    $session = StartManufactureTaskSession::make()->action($user, $item->tasks()->first());
    $session->update(['employee_id' => $hourly->id, 'started_at' => now()->subMinutes(40)]);
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 180]);
    expect($item->tasks()->first()->state)->toBe(JobOrderItemTaskStateEnum::DONE);
});

test('a step counted in packs says so on the floor and takes whole packs only', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 0.125],
    ]);
    $user = auth()->user();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 16]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    expect((float) $task->quantity_required)->toBe(2.0)
        ->and($task->packSize())->toBe(8);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('open_session.task.pack_size', 8)->etc());

    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 1.5]))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'whole packs of 8');

    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 1]);
    $item->update(['quantity' => 18]);
    $task->update(['quantity_required' => 2.25]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $task->refresh()), ['quantity_made' => 1.25]);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($item->refresh()->quantity)->toBe(18);

    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    expect($task->refresh()->packSize())->toBeNull();
});

test('the floor names what a step counts: the artefact or family unit, and a pack step its own', function () {
    $suffix     = rand(1000, 9999);
    $department = \App\Actions\Production\ArtefactDepartment\StoreArtefactDepartment::make()->action($this->production, ['code' => 'UND'.$suffix, 'name' => 'Unit names']);
    $family     = \App\Actions\Production\ArtefactFamily\StoreArtefactFamily::make()->action($department, ['code' => 'UNF'.$suffix, 'name' => 'Bath salts']);
    \App\Actions\Production\ArtefactFamily\UpdateArtefactFamily::make()->action($family, ['unit_name' => ' bags ']);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNA'.$suffix, 'name' => 'Box of 3 bath salt', 'artefact_family_id' => $family->id]);
    $packing  = stepTestManufactureTask($this->production, 'UNP'.$suffix, 'Packing');
    $artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $packing->id               => ['position' => 2, 'units_per_artefact' => 0.3333],
    ]);
    $boxingStepId = $artefact->recipeSteps()->where('manufacture_task_id', $packing->id)->value('id');
    AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $packing->id, 'step_id' => $boxingStepId, 'position' => 2, 'units_per_artefact' => 0.3333, 'unit_name' => ' boxes ']);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 120]);
    ConfirmJobOrder::make()->action($jobOrder);
    $making = $item->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    $boxing = $item->tasks()->where('manufacture_task_id', $packing->id)->first();

    expect($family->refresh()->data['unit_name'])->toBe('bags')
        ->and($making->unitName())->toBeNull()
        ->and($making->pieceName())->toBe('bags')
        ->and($boxing->unitName())->toBe('boxes')
        ->and($boxing->packSize())->toBe(3)
        ->and((float) $boxing->quantity_required)->toBe(40.0)
        ->and(Artefact::whereKey($artefact->id)->selectRaw(Artefact::UNIT_NAME_SQL.' as unit_name')->value('unit_name'))->toBe('bags');

    $session = StartManufactureTaskSession::make()->action(auth()->user(), $making);
    get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('open_session.task.piece_name', 'bags')->where('open_session.task.unit_name', null)->etc());
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 120]);

    \App\Actions\Production\Artefact\UpdateArtefact::make()->action($artefact->refresh(), ['unit_name' => 'bars']);
    expect($boxing->refresh()->pieceName())->toBe('bars')
        ->and(Artefact::whereKey($artefact->id)->selectRaw(Artefact::UNIT_NAME_SQL.' as unit_name')->value('unit_name'))->toBe('bars');

    \App\Actions\Production\Artefact\UpdateArtefact::make()->action($artefact->refresh(), ['unit_name' => '']);
    AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $packing->id, 'step_id' => $boxing->artefact_manufacture_task_id, 'position' => 2, 'units_per_artefact' => 0.3333, 'unit_name' => '']);
    expect($boxing->refresh()->pieceName())->toBe('bags')
        ->and($boxing->unitName())->toBeNull();

    \App\Actions\Production\ArtefactFamily\UpdateArtefactFamily::make()->action($family->refresh(), ['pack_name' => 'trays']);
    expect($boxing->refresh()->unitName())->toBe('trays')
        ->and($making->refresh()->unitName())->toBeNull();
    AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $packing->id, 'step_id' => $boxing->artefact_manufacture_task_id, 'position' => 2, 'units_per_artefact' => 0.3333, 'unit_name' => 'boxes']);
    expect($boxing->refresh()->unitName())->toBe('boxes');
    AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $packing->id, 'step_id' => $boxing->artefact_manufacture_task_id, 'position' => 2, 'units_per_artefact' => 0.5]);
    expect(ArtefactManufactureTask::find($boxing->artefact_manufacture_task_id)->unit_name)->toBe('boxes');
    AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $packing->id, 'step_id' => $boxing->artefact_manufacture_task_id, 'position' => 2, 'units_per_artefact' => 1]);
    expect(ArtefactManufactureTask::find($boxing->artefact_manufacture_task_id)->unit_name)->toBeNull();

    $artefact->recipeSteps()->where('manufacture_task_id', $this->manufactureTask->id)->update(['units_per_artefact' => 12]);
    expect($making->refresh()->pieceName())->toBeNull();
});

test('a supervisor corrects an entry typed too high and the grown job shrinks back', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 0.125],
    ]);
    $user = auth()->user();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 56]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $session->update(['quantity_made' => 254, 'state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    $task->update(['quantity_required' => 254]);
    $item->update(['quantity' => 2032]);
    $jobOrder->update(['data' => array_merge($jobOrder->data ?? [], ['overproductions' => [['session_id' => $session->id, 'quantity' => 247]]])]);
    \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($task);

    $correct = fn (float $quantity) => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($session->refresh(), ['quantity_made' => $quantity], 'Supervisor');

    expect(fn () => $correct(300))->toThrow(\Illuminate\Validation\ValidationException::class, 'Say why')
        ->and(fn () => $correct(6.5))->toThrow(\Illuminate\Validation\ValidationException::class, 'whole packs of 8');

    $correct(31);
    expect($item->refresh()->quantity)->toBe(248)
        ->and((float) $task->refresh()->quantity_required)->toBe(31.0)
        ->and((float) $task->quantity_made)->toBe(31.0)
        ->and($task->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($jobOrder->refresh()->data['overproductions'][0]['quantity'])->toEqual(24)
        ->and($jobOrder->data['corrections'][0])->toMatchArray(['from' => 254.0, 'to' => 31.0, 'by' => 'Supervisor', 'pack_size' => 8]);

    $correct(6);
    expect($item->refresh()->quantity)->toBe(56)
        ->and((float) $task->refresh()->quantity_required)->toBe(7.0)
        ->and($task->state)->toBe(JobOrderItemTaskStateEnum::IN_PROGRESS)
        ->and($jobOrder->refresh()->data['overproductions'])->toBe([]);

    $raise = fn (float $quantity, ?string $reason) => \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($session->refresh(), ['quantity_made' => $quantity, 'reason' => $reason], 'Supervisor');
    expect(fn () => $raise(7, null))->toThrow(\Illuminate\Validation\ValidationException::class, 'Say why')
        ->and(fn () => $raise(8, 'Entered on the wrong session'))->toThrow(\Illuminate\Validation\ValidationException::class, 'Only 1 left');

    $raise(7, 'Entered on the wrong session');
    expect((float) $session->refresh()->quantity_made)->toBe(7.0)
        ->and((float) $task->refresh()->quantity_made)->toBe(7.0)
        ->and($task->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($item->refresh()->quantity)->toBe(56)
        ->and(collect($jobOrder->refresh()->data['corrections'])->last())->toMatchArray(['from' => 6.0, 'to' => 7.0, 'reason' => 'Entered on the wrong session']);

    get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('artisans')->etc());

    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
});

test('a correction locks the job order before its entry, as a receive into stock does, and keeps what others wrote on the job', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task    = $item->tasks()->first();
    $session = StartManufactureTaskSession::make()->action(auth()->user(), $task);
    $session->update(['quantity_made' => 5, 'state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);
    \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($task);
    $staleSession = $session->refresh();
    JobOrder::find($jobOrder->id)->update(['data' => array_merge($jobOrder->refresh()->data ?? [], ['planner_note' => 'kept'])]);

    \Illuminate\Support\Facades\DB::flushQueryLog();
    \Illuminate\Support\Facades\DB::enableQueryLog();
    \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($staleSession, ['quantity_made' => 4], 'Supervisor');
    $locks = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'for update'))->values();
    \Illuminate\Support\Facades\DB::disableQueryLog();

    expect($locks[0])->toContain('"job_orders"')
        ->and($locks[1])->toContain('"manufacture_task_sessions"')
        ->and($jobOrder->refresh()->data['planner_note'])->toBe('kept')
        ->and($jobOrder->data['corrections'][0])->toMatchArray(['from' => 5.0, 'to' => 4.0])
        ->and((float) $session->refresh()->quantity_made)->toBe(4.0);
});

test('closing an entry locks its job order before the entry and the step, as a correction and a receive into stock do', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task    = $item->tasks()->first();
    $session = StartManufactureTaskSession::make()->action(auth()->user(), $task);

    \Illuminate\Support\Facades\DB::flushQueryLog();
    \Illuminate\Support\Facades\DB::enableQueryLog();
    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 4]);
    $locks = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'for update'))->values();
    \Illuminate\Support\Facades\DB::disableQueryLog();

    expect($locks[0])->toContain('"job_orders"')
        ->and($locks[1])->toContain('"manufacture_task_sessions"')
        ->and($locks->search(fn (string $sql) => str_contains($sql, '"job_order_item_tasks"')))->toBeGreaterThan(1)
        ->and($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and((float) $session->quantity_made)->toBe(4.0)
        ->and((float) $task->refresh()->quantity_made)->toBe(4.0);
});

test('a void in a pay week locked for payroll locks the job order, then the entry, then the worker, as a correction does', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task    = $item->tasks()->first();
    $session = StartManufactureTaskSession::make()->action(auth()->user(), $task);
    $session->update(['quantity_made' => 2, 'state' => ManufactureTaskSessionStateEnum::CLOSED, 'started_at' => now()->subWeeks(3)->subHour(), 'ended_at' => now()->subWeeks(3)]);
    $organisationId = $this->production->organisation_id;
    $manager        = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $manager->givePermissionTo(["org-supervisor.$organisationId", "accounting.$organisationId.view", "accounting.$organisationId.edit"]);
    \Illuminate\Support\Facades\Notification::fake();

    \Illuminate\Support\Facades\DB::flushQueryLog();
    \Illuminate\Support\Facades\DB::enableQueryLog();
    $voided = VoidManufactureTaskSession::make()->action($session, $manager, ['lock_reason' => 'Entered twice']);
    $locks  = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'for update'))->values();
    \Illuminate\Support\Facades\DB::disableQueryLog();

    $first = fn (string $table) => $locks->search(fn (string $sql) => str_contains($sql, '"'.$table.'"'));
    expect($first('job_orders'))->toBe(0)
        ->and($first('manufacture_task_sessions'))->toBe(1)
        ->and($first('users'))->toBeGreaterThan(1)
        ->and($voided->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED)
        ->and($session->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED)
        ->and(\App\Models\Production\ManufacturePayrollAdjustment::where('model_type', 'ManufactureTaskSession')->where('model_id', $session->id)->sole()->change)->toBe('void')
        ->and(fn () => VoidManufactureTaskSession::make()->action(ManufactureTaskSession::find($session->id)->setAttribute('state', ManufactureTaskSessionStateEnum::CLOSED), $manager, ['lock_reason' => 'Again']))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Only a finished task session can be voided');
});

test('an entry moved to another job order while it is being locked is read and locked again, so no job order is locked after the entry', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $line = function () {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
        ConfirmJobOrder::make()->action($jobOrder);

        return $item->tasks()->first();
    };
    $from    = $line();
    $to      = $line();
    $session = StartManufactureTaskSession::make()->action(auth()->user(), $from);
    $session->update(['quantity_made' => 2, 'state' => ManufactureTaskSessionStateEnum::CLOSED, 'ended_at' => now()]);

    config(['database.connections.racing_move' => config('database.connections.'.config('database.default'))]);
    $moved = false;
    \Illuminate\Support\Facades\DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (&$moved, $session, $to) {
        if ($moved || $query->connectionName === 'racing_move' || !str_contains($query->sql, '"job_orders"') || !str_contains($query->sql, 'for update')) {
            return;
        }
        $moved = true;
        \Illuminate\Support\Facades\DB::connection('racing_move')->table('manufacture_task_sessions')->where('id', $session->id)->update(['job_order_item_task_id' => $to->id]);
    });

    try {
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        VoidManufactureTaskSession::make()->action($session);
        $locks = collect(\Illuminate\Support\Facades\DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'for update'))->values();
        \Illuminate\Support\Facades\DB::disableQueryLog();
    } finally {
        \Illuminate\Support\Facades\DB::purge('racing_move');
    }

    $sessionLocks = $locks->keys()->filter(fn (int $index) => str_contains($locks[$index]['query'], '"manufacture_task_sessions"'))->values();
    expect($moved)->toBeTrue()
        ->and($sessionLocks)->toHaveCount(2)
        ->and($locks[$sessionLocks[1] - 1]['query'])->toContain('"job_orders"')
        ->and($locks[$sessionLocks[1] - 1]['bindings'])->toContain($to->job_order_id)
        ->and($locks->slice($sessionLocks[1] + 1)->filter(fn (array $query) => str_contains($query['query'], '"job_orders"')))->toBeEmpty()
        ->and($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::VOIDED)
        ->and($session->job_order_item_task_id)->toBe($to->id);
});

test('the floor counts what was finished today on the organisation\'s day, not the UTC one', function () {
    $organisation       = $this->production->organisation;
    $previousTimezoneId = $organisation->timezone_id;
    $organisation->update(['timezone_id' => \App\Models\Helpers\Timezone::where('name', 'Asia/Kuala_Lumpur')->value('id')]);

    try {
        $this->artefact->manufactureTasks()->sync([
            $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        ]);
        $utcDay = now()->addYears(9)->addDays(rand(1, 300))->toDateString();
        $at     = fn (string $time) => \Illuminate\Support\Carbon::parse($utcDay.' '.$time, 'UTC');
        $this->travelTo($at('20:00'));
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 50]);
        ConfirmJobOrder::make()->action($jobOrder);
        $task  = $item->tasks()->first();
        $entry = function (string $endedAt, int $quantity) use ($task, $at) {
            $session = StartManufactureTaskSession::make()->action(auth()->user(), $task->refresh());
            $session->update(['quantity_made' => $quantity, 'state' => ManufactureTaskSessionStateEnum::CLOSED, 'started_at' => $at($endedAt)->subHour(), 'ended_at' => $at($endedAt)]);

            return $session;
        };
        $yesterdayHere = $entry('15:00', 3);
        $todayHere     = $entry('17:00', 5);

        get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('today.sessions', fn ($sessions) => (int) $sessions === 1)
                ->where('today.quantity_made', fn ($quantity) => (float) $quantity === 5.0)
                ->where('finished_today', fn ($finished) => collect($finished)->pluck('id')->all() === [$todayHere->id])
                ->etc());
        expect($yesterdayHere->refresh()->ended_at->toDateString())->toBe($utcDay);
    } finally {
        $organisation->update(['timezone_id' => $previousTimezoneId]);
    }
});

test('a job order is released to the floor under a lock: the state is checked again and data others wrote is kept', function () {
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 3]);
    $staleOnce  = JobOrder::find($jobOrder->id);
    $staleTwice = JobOrder::find($jobOrder->id);
    JobOrder::find($jobOrder->id)->update(['data' => array_merge($jobOrder->refresh()->data ?? [], ['planner_note' => 'kept'])]);

    $confirmed = ConfirmJobOrder::make()->action($staleOnce);
    expect($confirmed->state)->toBe(JobOrderStateEnum::CONFIRMED)
        ->and($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED)
        ->and($jobOrder->data['planner_note'])->toBe('kept');

    $confirmedAt = $jobOrder->confirmed_at;
    expect($staleTwice->state)->toBe(JobOrderStateEnum::IN_PROCESS)
        ->and(fn () => ConfirmJobOrder::make()->action($staleTwice))->toThrow(\Illuminate\Validation\ValidationException::class, 'Only a draft job order')
        ->and($jobOrder->refresh()->confirmed_at->equalTo($confirmedAt))->toBeTrue();
});

test('the day plan opens on today in the organisation\'s timezone and carries over from its yesterday', function () {
    $organisation       = $this->production->organisation;
    $previousTimezoneId = $organisation->timezone_id;
    $organisation->update(['timezone_id' => \App\Models\Helpers\Timezone::where('name', 'Asia/Kuala_Lumpur')->value('id')]);

    try {
        $utcDay = now()->addYears(9)->addDays(rand(1, 300))->toDateString();
        $this->travelTo(\Illuminate\Support\Carbon::parse($utcDay.' 20:00:00', 'UTC'));
        $localDay = \Illuminate\Support\Carbon::parse($utcDay)->addDay()->toDateString();
        $production = $this->production->refresh()->load('organisation.timezone');

        $jobOrder = StoreJobOrder::make()->action($production, []);
        StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
        ConfirmJobOrder::make()->action($jobOrder);
        $jobOrder->update(['planned_for' => $utcDay]);

        $isOnThePlan = fn (string $date) => JobOrderItem::join('job_orders', 'job_orders.id', 'job_order_items.job_order_id')
            ->where('job_orders.id', $jobOrder->id)
            ->where(fn ($query) => \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::onThePlan($query, $date, $production))
            ->exists();

        expect(\App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::parseDate(null, $production))->toBe($localDay)
            ->and(\App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::parseDate('not a date', $production))->toBe($localDay)
            ->and($isOnThePlan($localDay))->toBeTrue();

        get(route('grp.org.productions.show.operations.day_plan', [$organisation->slug, $production->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('date', $localDay)->where('today', $localDay)->etc());
    } finally {
        $organisation->update(['timezone_id' => $previousTimezoneId]);
    }
});

test('historic job orders do not generate a work queue', function () {
    $jobOrder = StoreJobOrder::make()->action($this->production, [
        'state'       => JobOrderStateEnum::RECEIVED,
        'received_at' => now(),
    ]);

    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, [
        'artefact_id' => $this->artefact->id,
        'quantity'    => 5,
    ]);

    expect($jobOrderItem->tasks()->count())->toBe(0);
});

test('recipe can be edited by attaching and detaching manufacture tasks', function () {
    $this->artefact->manufactureTasks()->detach();

    AttachManufactureTaskToArtefact::make()->action($this->artefact, [
        'manufacture_task_id' => $this->manufactureTask->id,
        'position'            => 2,
        'units_per_artefact'  => 3,
    ]);

    $recipeTask = $this->artefact->refresh()->manufactureTasks()->first();
    expect((int)$recipeTask->pivot->position)->toBe(2)
        ->and((float)$recipeTask->pivot->units_per_artefact)->toBe(3.0);

    AttachManufactureTaskToArtefact::make()->action($this->artefact, [
        'manufacture_task_id' => $this->manufactureTask->id,
        'position'            => 1,
        'units_per_artefact'  => 5,
    ]);

    $recipeTask = $this->artefact->refresh()->manufactureTasks()->first();
    expect($this->artefact->manufactureTasks()->count())->toBe(1)
        ->and((int)$recipeTask->pivot->position)->toBe(1)
        ->and((float)$recipeTask->pivot->units_per_artefact)->toBe(5.0);

    DetachManufactureTaskFromArtefact::make()->action($this->artefact, $this->manufactureTask);
    expect($this->artefact->manufactureTasks()->count())->toBe(0);
});

test('recipe steps consume raw materials', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $step = ArtefactManufactureTask::where('artefact_id', $this->artefact->id)
        ->where('manufacture_task_id', $this->manufactureTask->id)
        ->first();

    AttachRawMaterialToRecipeStep::make()->action($step, [
        'raw_material_id'   => $this->rawMaterial->id,
        'quantity_per_unit' => 0.25,
    ]);

    expect($step->rawMaterials()->count())->toBe(1)
        ->and((float)$step->rawMaterials()->first()->quantity_per_unit)->toBe(0.25);

    AttachRawMaterialToRecipeStep::make()->action($step, [
        'raw_material_id'   => $this->rawMaterial->id,
        'quantity_per_unit' => 0.0000738,
    ]);

    expect($step->rawMaterials()->count())->toBe(1)
        ->and((float)$step->rawMaterials()->first()->quantity_per_unit)->toBe(0.0000738);

    DetachRawMaterialFromRecipeStep::make()->action($step, $this->rawMaterial);

    expect($step->rawMaterials()->count())->toBe(0);
});

test('UI show manufacture floor', function () {
    $response = get(route('grp.org.productions.show.floor', [
        $this->organisation->slug,
        $this->production->slug,
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Production/ManufactureFloor')
            ->has('breadcrumbs', 3)
            ->where('breadcrumbs.2.simple.label', 'Manufacture floor')
            ->has('tasks')
            ->where('server_time', fn (string $serverTime) => abs(now()->diffInSeconds($serverTime)) < 60)
            ->has('today', fn (AssertableInertia $page) => $page
                ->has('sessions')
                ->has('quantity_made')
                ->has('earned'))
            ->where('open_session', null);
    });
});

test('every app database connection talks to the database in UTC so start times do not shift with the server timezone', function () {
    foreach (['aiku', 'aiku_no_sticky', 'aiku_read_only', 'archive'] as $connection) {
        expect(config("database.connections.$connection.timezone"))->toBe('UTC');
    }
});

test('floor marks a later step as blocked until the earlier step is done, then flags who is working it', function () {
    $secondTask = stepTestManufactureTask($this->production);

    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondTask->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    $olderJobOrder = StoreJobOrder::make()->action($this->production, ['date' => now()->subWeek()]);
    StoreJobOrderItem::make()->action($olderJobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($olderJobOrder);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);

    [$firstTask, $secondJobTask] = $jobOrderItem->tasks()->orderBy('position')->get();
    $firstUser  = $this->guest->getUser();
    $secondUser = stepTestSecondOperator($this->group);

    $props = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props'];
    $blockedTask = collect($props['tasks'])->firstWhere('id', $secondJobTask->id);
    expect($blockedTask['blocked_by_step'])->toBe($this->manufactureTask->name)
        ->and($blockedTask['can_start'])->toBeFalse()
        ->and(collect($blockedTask['steps'])->pluck('task_name')->all())->toBe([$this->manufactureTask->name, $secondTask->name])
        ->and(collect($blockedTask['steps'])->pluck('blocked_by_step')->all())->toBe([null, $this->manufactureTask->name]);

    $notReady = collect($props['tasks'])->map(fn (array $task) => !$task['can_start'] || count($task['waiting_for']) > 0)->values();
    expect($notReady->all())->toBe($notReady->sort()->values()->all());

    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($firstUser, $firstTask),
        ['quantity_made' => 5]
    );
    $secondSession = StartManufactureTaskSession::make()->action($secondUser, $secondJobTask);

    $seenByFirstUser = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['tasks'])->firstWhere('id', $secondJobTask->id);
    expect($seenByFirstUser['working_on_by'])->toBe([$secondUser->contact_name ?: $secondUser->username])
        ->and($seenByFirstUser['blocked_by_step'])->toBeNull()
        ->and($seenByFirstUser['can_start'])->toBeFalse()
        ->and($seenByFirstUser['steps'][0]['worked_by'])->toBe([$firstUser->contact_name ?: $firstUser->username])
        ->and($seenByFirstUser['steps'][0]['quantity_made'])->toEqual(5)
        ->and($seenByFirstUser['steps'][1]['working_on_by'])->toBe([$secondUser->contact_name ?: $secondUser->username]);

    actingAs($secondUser);
    $props = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props'];
    expect($props['open_session']['task']['id'])->toBe($secondJobTask->id);

    CloseManufactureTaskSession::make()->action($secondSession, ['quantity_made' => 5]);
    actingAs($this->guest->getUser());
});

test('floor skips tasks left behind by a deleted job order item or job order', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $orphanedItem = StoreJobOrder::make()->action($this->production, []);
    $deletedItem  = StoreJobOrderItem::make()->action($orphanedItem, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
    ConfirmJobOrder::make()->action($orphanedItem);
    $deletedItem->delete();

    $orphanedOrder = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($orphanedOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
    ConfirmJobOrder::make()->action($orphanedOrder);
    $orphanedOrder->delete();

    $references = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()
        ->viewData('page')['props']['tasks'])->pluck('job_order_reference');

    expect($references)->not->toContain($orphanedItem->reference)
        ->and($references)->not->toContain($orphanedOrder->reference);

    $queue = collect(get(route('grp.org.productions.show.operations.dashboard', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()
        ->viewData('page')['props']['command_control']['queue'])->pluck('job_order_reference');

    expect($queue)->not->toContain($orphanedItem->reference)
        ->and($queue)->not->toContain($orphanedOrder->reference);

    $orphanedTask = JobOrderItemTask::where('job_order_id', $orphanedOrder->id)->first();
    expect(fn () => StartManufactureTaskSession::make()->action($this->guest->getUser(), $orphanedTask))
        ->toThrow(ValidationException::class, __('This job is no longer on the floor'));
});

test('a finished task cannot be started, a stale session on it closes with nothing made, and a session closes once', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user = $this->guest->getUser();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $item->tasks()->first();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 4]);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 0]))
        ->toThrow(ValidationException::class, __('This task session is already closed'));

    expect(fn () => StartManufactureTaskSession::make()->action($user, $task))
        ->toThrow(ValidationException::class, __('This task is already finished'));

    $stale = ManufactureTaskSession::create([
        ...$session->only(['group_id', 'organisation_id', 'production_id', 'job_order_item_task_id', 'manufacture_task_id', 'user_id', 'employee_id']),
        'state'      => ManufactureTaskSessionStateEnum::OPEN,
        'started_at' => now(),
    ]);

    expect(fn () => CloseManufactureTaskSession::make()->action($stale, ['quantity_made' => 1]))
        ->toThrow(ValidationException::class);
    expect(CloseManufactureTaskSession::make()->action($stale, ['quantity_made' => 0])->state)
        ->toBe(ManufactureTaskSessionStateEnum::CLOSED);
});

test('closing with nothing made keeps the job when continued later and refuses to call it finished', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user = $this->guest->getUser();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 6]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task          = $item->tasks()->first();
    $jobOrderCount = JobOrder::where('production_id', $this->production->id)->count();

    $session = StartManufactureTaskSession::make()->action($user, $task);
    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 0, 'outcome' => 'complete']))
        ->toThrow(ValidationException::class);
    expect($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN);

    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 0, 'outcome' => 'carry_over']);
    expect($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::CLOSED)
        ->and($item->refresh()->quantity)->toBe(6)
        ->and((float)$task->refresh()->quantity_required)->toBe(6.0)
        ->and(JobOrder::where('production_id', $this->production->id)->count())->toBe($jobOrderCount);
});

test('floor shows job orders addressed to the worker first and the dashboard lists artisans with nothing queued', function () {
    $employees = collect(range(1, 2))->map(function () {
        $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;

        return StoreEmployee::make()->action($this->organisation, $modelData);
    });
    [$worker, $idle] = $employees;

    $this->guest->getUser()->employees()->attach($worker->id, [
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
    ]);
    AttachArtisan::make()->action($this->artefact, ['employee_id' => $idle->id]);

    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $addressed = StoreJobOrder::make()->action($this->production, ['employee_id' => $worker->id]);
    StoreJobOrderItem::make()->action($addressed, ['artefact_id' => $this->artefact->id, 'quantity' => 3]);
    ConfirmJobOrder::make()->action($addressed);

    $pool = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($pool, ['artefact_id' => $this->artefact->id, 'quantity' => 2]);
    ConfirmJobOrder::make()->action($pool);

    $props = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props'];
    $tasks = collect($props['tasks']);

    expect($props['artisan'])->toBe($worker->contact_name)
        ->and($tasks->where('is_mine', true)->pluck('job_order_reference')->all())->toBe([$addressed->reference])
        ->and($tasks->where('is_mine', false)->pluck('job_order_reference'))->toContain($pool->reference);

    $draft = StoreJobOrder::make()->action($this->production, ['employee_id' => $idle->id]);
    StoreJobOrderItem::make()->action($draft, ['artefact_id' => $this->artefact->id, 'quantity' => 1]);

    $artisans = collect(get(route('grp.org.productions.show.artisans.dashboard', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['artisans']);

    $filtered = get(route('grp.org.productions.show.operations.job-orders.index', [
        $this->organisation->slug,
        $this->production->slug,
        'filter[employee_id]' => $idle->id,
        'filter[state]'       => 'in_process',
    ]))->viewData('page')['props']['data']['data'];
    expect(collect($filtered)->pluck('reference')->all())->toBe([$draft->reference]);

    expect($artisans->firstWhere('id', $worker->id)['queued'])->toBe(1)
        ->and($artisans->firstWhere('id', $worker->id)['assigned'])->toBe(0)
        ->and($artisans->firstWhere('id', $idle->id)['queued'])->toBe(0)
        ->and($artisans->firstWhere('id', $idle->id)['assigned'])->toBe(1);
});

test('a job order line is split between artisans who each work, and are paid for, their own part', function () {
    [$artisanA, $artisanB, $artisanC] = collect(range(1, 3))->map(function () {
        $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;

        return StoreEmployee::make()->action($this->organisation, $modelData);
    })->all();

    $this->guest->getUser()->employees()->sync([$artisanA->id => [
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
    ]]);
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $packedIn = $this->artefact->orgStock?->packed_in;
    $this->artefact->orgStock?->update(['packed_in' => 100]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $line     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 1000, 'data' => ['demand_skos' => 1000, 'batch_code' => 'B-1']]);
    $splitUrl = route('grp.models.job-order-item.split', ['jobOrderItem' => $line->id]);

    patch($splitUrl, ['assignments' => [
        ['id' => $line->id, 'employee_id' => $artisanA->id, 'quantity' => 400],
        ['employee_id' => $artisanB->id, 'quantity' => 300],
    ]])->assertSessionHasErrors('assignments');

    patch($splitUrl, ['assignments' => [
        ['id' => $line->id, 'employee_id' => $artisanA->id, 'quantity' => 400],
        ['employee_id' => $artisanB->id, 'quantity' => 300],
        ['employee_id' => $artisanC->id, 'quantity' => 300],
    ]])->assertSessionHasNoErrors();
    $this->artefact->orgStock?->update(['packed_in' => $packedIn]);

    $subJobs = JobOrderItem::where('id', $line->id)->orWhere('split_from_id', $line->id)->orderBy('id')->get();
    expect($subJobs->pluck('employee_id')->all())->toBe([$artisanA->id, $artisanB->id, $artisanC->id])
        ->and($subJobs->pluck('quantity')->map(fn ($quantity) => (int) $quantity)->all())->toBe([400, 300, 300])
        ->and($subJobs->map(fn (JobOrderItem $subJob) => (float) $subJob->tasks()->first()->quantity_required)->all())->toBe([400.0, 300.0, 300.0])
        ->and($subJobs->map(fn (JobOrderItem $subJob) => data_get($subJob->data, 'batch_code'))->unique()->all())->toBe(['B-1'])
        ->and(data_get($subJobs->first()->data, 'demand_skos'))->toBeNull();

    ConfirmJobOrder::make()->action($jobOrder);

    $floorTasks = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['tasks'])->where('job_order_reference', $jobOrder->reference);
    expect($floorTasks->where('is_mine', true)->pluck('quantity_required')->all())->toBe([400.0])
        ->and($floorTasks->pluck('artisan')->sort()->values()->all())->toBe(collect([$artisanA, $artisanB, $artisanC])->pluck('contact_name')->sort()->values()->all());

    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $subJobs[0]->tasks()->first());
    $session = CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 400]);
    expect($session->employee_id)->toBe($artisanA->id);

    $item = collect(get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))
        ->viewData('page')['props']['items'])->firstWhere('id', $line->id);
    expect($item['quantity'])->toBe(1000)
        ->and($item['produced_quantity'])->toBe(400.0)
        ->and($item['update_route'])->toBeNull()
        ->and($item['tasks'][0]['quantity_made'])->toBe(400.0)
        ->and($item['tasks'][0]['quantity_required'])->toBe(1000.0)
        ->and(collect($item['sub_jobs'])->pluck('reference')->all())->toBe([$jobOrder->reference.'-A', $jobOrder->reference.'-B', $jobOrder->reference.'-C'])
        ->and(collect($item['sub_jobs'])->pluck('state')->all())->toBe(['complete', 'assigned', 'assigned'])
        ->and(collect($item['sub_jobs'])->pluck('can_remove')->all())->toBe([false, true, true]);

    $artisans = collect(get(route('grp.org.productions.show.artisans.dashboard', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['artisans']);
    expect($artisans->firstWhere('id', $artisanB->id)['queued'])->toBe(1);

    patch($splitUrl, ['assignments' => [
        ['id' => $subJobs[0]->id, 'employee_id' => $artisanA->id, 'quantity' => 300],
        ['id' => $subJobs[1]->id, 'employee_id' => $artisanB->id, 'quantity' => 700],
    ]])->assertSessionHasErrors('assignments');

    patch($splitUrl, ['assignments' => [
        ['id' => $subJobs[1]->id, 'employee_id' => $artisanB->id, 'quantity' => 1000],
    ]])->assertSessionHasErrors('assignments');

    patch($splitUrl, ['assignments' => [
        ['id' => $subJobs[0]->id, 'employee_id' => $artisanA->id, 'quantity' => 400],
        ['id' => $subJobs[1]->id, 'employee_id' => $artisanB->id, 'quantity' => 600],
    ]])->assertSessionHasNoErrors();

    expect(JobOrderItem::find($subJobs[2]->id))->toBeNull()
        ->and((float) $subJobs[1]->refresh()->tasks()->first()->quantity_required)->toBe(600.0)
        ->and((int) $jobOrder->jobOrderItems()->sum('quantity'))->toBe(1000);

    $taskB    = $subJobs[1]->tasks()->first();
    $sessionB = StartManufactureTaskSession::make()->action($this->guest->getUser(), $taskB);
    CloseManufactureTaskSession::make()->action($sessionB, ['quantity_made' => 100]);
    $carried = \App\Actions\Production\JobOrderItemTask\SettleShortJobOrderItemTask::run($taskB->refresh(), true);
    expect($carried->employee_id)->toBe($artisanB->id)
        ->and((int) $carried->jobOrderItems()->first()->quantity)->toBe(500)
        ->and((int) $subJobs[1]->refresh()->quantity)->toBe(100);

    patch($splitUrl, ['assignments' => [
        ['id' => $subJobs[1]->id, 'employee_id' => $artisanB->id, 'quantity' => 200],
        ['id' => $subJobs[0]->id, 'employee_id' => $artisanA->id, 'quantity' => 300],
    ]])->assertSessionHasErrors(['assignments' => 'The rest of this job was carried to '.$carried->reference.', change the quantity there.']);

    patch($splitUrl, ['assignments' => [
        ['id' => $subJobs[0]->id, 'employee_id' => $artisanA->id, 'quantity' => 400],
        ['id' => $subJobs[1]->id, 'employee_id' => $artisanB->id, 'quantity' => 100],
    ]])->assertSessionHasNoErrors();
    expect($subJobs[1]->refresh()->data['carried_to'])->toBe($carried->id)
        ->and($subJobs[0]->refresh()->data)->not->toHaveKey('carried_to');

    $this->guest->getUser()->employees()->detach($artisanA->id);
});

test('my performance shows the artisan only their own finished work, with targets and no money', function () {
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $jobOrderItem->tasks()->first();

    $mine   = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $task), ['quantity_made' => 4]);
    $theirs = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action(stepTestSecondOperator($this->group), $task), ['quantity_made' => 3]);

    $url   = route('grp.org.productions.show.floor.my_performance', [$this->organisation->slug, $this->production->slug]);
    $props = get($url)->assertOk()->viewData('page')['props'];
    $rows  = collect($props['data']['data']);

    expect($props['period']['key'])->toBe('this_week')
        ->and($rows->pluck('id'))->toContain($mine->id)->not->toContain($theirs->id)
        ->and($props['totals']['quantity_made'])->toBeGreaterThanOrEqual(4.0)
        ->and(array_keys($props['totals']))->toContain('preparation_hours', 'cleaning_hours', 'on_target')
        ->and(collect(array_keys($rows->firstWhere('id', $mine->id)))->intersect(['pay', 'earned', 'amount', 'band', 'correct_route', 'void_route', 'times_route']))->toBeEmpty()
        ->and(json_encode($props))->not->toContain('earned')->not->toContain('"pay"');

    $mine->update(['artisan_pay_type' => ArtisanPayTypeEnum::HOURLY, 'standard_rate' => 999999, 'is_under_target' => false, 'started_at' => $mine->ended_at->copy()->subHour()]);
    expect(collect(get($url)->viewData('page')['props']['data']['data'])->firstWhere('id', $mine->id)['is_under_target'])->toBeTrue();

    expect(collect(get($url.'?period=last_week')->viewData('page')['props']['data']['data'])->pluck('id'))->not->toContain($mine->id);
    get($url.'?period=custom')->assertSessionHasErrors(['from', 'to']);

    get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('pageHead.actions.0.route.name', 'grp.org.productions.show.floor.my_performance'));
});

test('a job that cannot be made goes back to the backlog or is cancelled, keeping only what was finished', function () {
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)->delete();

    $stock    = createStocks($this->group)[0];
    $orgStock = createOrgStocks($this->organisation, [$stock])[0];
    \App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $stock->id)->forceDelete();
    Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStock->id)->where('id', '!=', $this->artefact->id)->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStock->id]);
    $orgStock->update(['packed_in' => 1]);

    $jobWithLines = function () use ($stock, $orgStock) {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
        ConfirmJobOrder::make()->action($jobOrder);
        $lines = collect([6, 4])->map(fn (int $quantity) => \App\Models\Procurement\PartnerShoppingListItem::create([
            'group_id'        => $this->group->id,
            'organisation_id' => $this->organisation->id,
            'stock_id'        => $stock->id,
            'org_stock_id'    => $orgStock->id,
            'quantity'        => $quantity,
            'job_order_id'    => $jobOrder->id,
            'preparing_at'    => now(),
            'batch_code'      => 'RUN-1',
        ]));

        return [$jobOrder, $item, $lines];
    };
    $cancelUrl = fn (JobOrder $jobOrder) => route('grp.models.job-order.cancel', ['jobOrder' => $jobOrder->id]);

    [$untouched, , $untouchedLines] = $jobWithLines();
    patch($cancelUrl($untouched), ['mode' => 'backlog', 'kind' => 'other'])->assertSessionHasErrors('reason');
    patch($cancelUrl($untouched), ['mode' => 'backlog', 'kind' => 'missing_label', 'reason' => 'Labels coming from China'])->assertSessionHasNoErrors();

    $untouched->refresh();
    $floorReferences = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks'])->pluck('job_order_reference');
    expect($untouched->state)->toBe(JobOrderStateEnum::NOT_RECEIVED)
        ->and($untouched->data['cancellation'])->toMatchArray(['mode' => 'backlog', 'kind' => 'missing_label', 'reason' => 'Labels coming from China', 'user_id' => $user->id, 'units_kept' => 0, 'units_returned' => 10])
        ->and($untouchedLines->map(fn ($line) => $line->refresh()->only(['job_order_id', 'preparing_at', 'batch_code']))->all())->toBe([['job_order_id' => null, 'preparing_at' => null, 'batch_code' => null], ['job_order_id' => null, 'preparing_at' => null, 'batch_code' => null]])
        ->and($floorReferences)->not->toContain($untouched->reference);

    $props = get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $untouched->slug]))->viewData('page')['props'];
    expect($props['cancel_route'])->toBeNull()
        ->and($props['job_order']['cancellation']['kind_label'])->toBe('Missing label');

    [$started, $startedItem, $startedLines] = $jobWithLines();
    $session = StartManufactureTaskSession::make()->action($user, $startedItem->tasks()->first());
    expect(fn () => \App\Actions\Production\JobOrder\CancelJobOrder::make()->action($started, ['mode' => 'cancel', 'kind' => 'missing_packaging'], $user))
        ->toThrow(ValidationException::class);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 7]);

    \App\Actions\Production\JobOrder\CancelJobOrder::make()->action($started->refresh(), ['mode' => 'cancel', 'kind' => 'missing_packaging'], $user);

    $returned = \App\Models\Procurement\PartnerShoppingListItem::where('parent_id', $startedLines[1]->id)->firstOrFail();
    expect($started->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED)
        ->and($started->data['cancellation'])->toMatchArray(['mode' => 'cancel', 'units_kept' => 7, 'units_returned' => 3])
        ->and((int) $startedItem->refresh()->quantity)->toBe(7)
        ->and($startedItem->tasks()->first()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($startedLines[0]->refresh()->job_order_id)->toBe($started->id)
        ->and((float) $startedLines[1]->refresh()->quantity)->toBe(1.0)
        ->and($startedLines[1]->job_order_id)->toBe($started->id)
        ->and((float) $returned->quantity)->toBe(3.0)
        ->and($returned->job_order_id)->toBeNull();

    expect(fn () => \App\Actions\Production\JobOrder\CancelJobOrder::make()->action($untouched->refresh(), ['mode' => 'cancel', 'kind' => 'other', 'reason' => 'again'], $user))
        ->toThrow(ValidationException::class);
    expect(fn () => \App\Actions\Production\JobOrder\CancelJobOrder::make()->action($started->refresh(), ['mode' => 'cancel', 'kind' => 'other', 'reason' => 'again'], $user))
        ->toThrow(ValidationException::class);
});

test('a step of a carried job cannot go past what the step before it made there, even with a manager pin', function () {
    $labelling = stepTestManufactureTask($this->production);
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $labelling->id             => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    SeedJobPositions::make()->handle($this->organisation);
    $user = $this->guest->getUser();
    \Illuminate\Support\Facades\RateLimiter::clear('overproduction-manager-code:'.$user->id);

    $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
    $modelData['worker_number']   = 'W'.rand(10000, 99999);
    $modelData['alias']           = 'Alias '.rand(10000, 99999);
    $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
    $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
    $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
    $modelData['username']        = 'carrymgr'.rand(10000, 99999);
    $modelData['password']        = 'secret-password';
    $manager                      = StoreEmployee::make()->action($this->organisation, $modelData);
    SyncEmployeeJobPositions::make()->handle($manager, [
        JobPosition::where('organisation_id', $this->organisation->id)->where('code', 'prod-m')->first()->id => ['Production' => [$this->production->id]],
    ]);
    $managerPin = 'MG'.rand(100000, 999999);
    $manager->update(['pin' => $this->organisation->id.':'.$managerPin]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$making, $labellingTask] = $item->tasks()->orderBy('position')->get()->all();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 6, 'outcome' => 'carry_over']);
    $carried = \App\Models\Production\JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail();

    $session = StartManufactureTaskSession::make()->action($user, $labellingTask->refresh());
    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 9, 'manager_code' => $managerPin]))
        ->toThrow(ValidationException::class, $this->manufactureTask->name.' made 6 on '.$jobOrder->reference.', this step cannot go past that. Enter the rest on '.$carried->reference.', where it was made')
        ->and($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN)
        ->and($item->refresh()->quantity)->toBe(6);

    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 6]);
    expect((float) $labellingTask->refresh()->quantity_made)->toBe(6.0)
        ->and($jobOrder->refresh()->data['overproductions'] ?? [])->toBe([]);
});

test('HELP-5268 a combined step cannot record more than the step before it made on each order', function () {
    $packing = stepTestManufactureTask($this->production, 'CPK', 'Packing');
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $packing->id               => ['position' => 2, 'units_per_artefact' => 0.25],
    ]);
    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)->delete();

    $lines = collect(range(1, 2))->map(function () use ($user) {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 8]);
        ConfirmJobOrder::make()->action($jobOrder);
        [$making, $packingTask] = $item->tasks()->orderBy('position')->get()->all();
        CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 8]);

        return [$making->refresh(), $packingTask->refresh()];
    });
    $lines[1][0]->update(['quantity_made' => 4]);

    \App\Actions\Production\JobOrderItemTask\CombineJobOrderItemTasks::make()->action($this->production, $lines->map(fn ($steps) => $steps[1]->id)->all());
    $session = StartManufactureTaskSession::make()->action($user, $lines[0][1]->refresh());

    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 4]))
        ->toThrow(ValidationException::class, 'Only 3 more can be entered here, that is all '.$this->manufactureTask->name.' has made for this order. Record '.$this->manufactureTask->name.' first')
        ->and($session->refresh()->state)->toBe(ManufactureTaskSessionStateEnum::OPEN);

    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 3]);
    expect((float) $lines[0][1]->refresh()->quantity_made)->toBe(2.0)
        ->and((float) $lines[1][1]->refresh()->quantity_made)->toBe(1.0);
});

test('a carried job takes the mix its order already made, and extra made on one part comes off the rest of the order', function () {
    $mixing = stepTestManufactureTask($this->production, 'MIXORD', 'Mixing for the order');
    $mixing->update(['is_recorded_in_kg' => true]);
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $mixing->id                => ['position' => 1, 'units_per_artefact' => 0.5],
        $this->manufactureTask->id => ['position' => 2, 'units_per_artefact' => 1],
    ]);
    SeedJobPositions::make()->handle($this->organisation);
    $user = $this->guest->getUser();
    \Illuminate\Support\Facades\RateLimiter::clear('overproduction-manager-code:'.$user->id);

    $employee = function (string $positionCode) {
        $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(10000, 99999);
        $modelData['alias']           = 'Alias '.rand(10000, 99999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
        $modelData['username']        = 'mixorder'.rand(10000, 99999);
        $modelData['password']        = 'secret-password';
        $employee                     = StoreEmployee::make()->action($this->organisation, $modelData);
        SyncEmployeeJobPositions::make()->handle($employee, [
            JobPosition::where('organisation_id', $this->organisation->id)->where('code', $positionCode)->first()->id => ['Production' => [$this->production->id]],
        ]);

        return $employee;
    };
    $manager    = $employee('prod-m');
    $managerPin = 'MG'.rand(100000, 999999);
    $manager->update(['pin' => $this->organisation->id.':'.$managerPin]);
    $artisan = $employee('prod-c');

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 20]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$mix, $making] = $item->tasks()->orderBy('position')->get()->all();

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mix), ['quantity_made' => 16]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making->refresh()), ['quantity_made' => 5, 'outcome' => 'carry_over']);
    [$carriedMix, $carriedMaking] = JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail()->jobOrderItems()->first()->tasks()->orderBy('position')->get()->all();
    expect((float) $carriedMix->quantity_required)->toBe(0.0);

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $carriedMaking), ['quantity_made' => 4, 'outcome' => 'carry_over']);
    $lastItem = JobOrder::where('data->carried_from', $jobOrder->id)->orderByDesc('id')->firstOrFail()->jobOrderItems()->first();
    $lastMix  = $lastItem->tasks()->orderBy('position')->first();
    expect($lastItem->quantity)->toBe(11)
        ->and((float) $lastMix->quantity_required)->toBe(0.0)
        ->and($lastMix->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    \App\Actions\Production\JobOrderItem\SplitJobOrderItem::make()->action($lastItem, [
        ['id' => $lastItem->id, 'employee_id' => $manager->id, 'quantity' => 5],
        ['employee_id' => $artisan->id, 'quantity' => 6],
    ]);
    $sibling = JobOrderItem::where('split_from_id', $lastItem->id)->firstOrFail();
    expect((float) $lastItem->tasks()->orderBy('position')->first()->quantity_required)->toBe(0.0)
        ->and((float) $sibling->tasks()->orderBy('position')->first()->quantity_required)->toBe(0.0);

    $lastMaking = $lastItem->tasks()->orderBy('position')->get()->last();
    $overmade   = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $lastMaking), ['quantity_made' => 8, 'manager_code' => $managerPin]);
    expect($lastItem->refresh()->quantity)->toBe(8)
        ->and($sibling->refresh()->quantity)->toBe(3)
        ->and((float) $sibling->tasks()->orderBy('position')->get()->last()->quantity_required)->toBe(3.0)
        ->and(JobOrderItem::whereIn('id', $item->orderItems()->pluck('id'))->sum('quantity'))->toEqual(20);

    \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($overmade->refresh(), ['quantity_made' => 5], 'Supervisor');
    expect($lastItem->refresh()->quantity)->toBe(5)
        ->and($sibling->refresh()->quantity)->toBe(6)
        ->and((float) $sibling->tasks()->orderBy('position')->get()->last()->quantity_required)->toBe(6.0)
        ->and(JobOrderItem::whereIn('id', $item->orderItems()->pluck('id'))->sum('quantity'))->toEqual(20);

    $this->artefact->manufactureTasks()->updateExistingPivot($mixing->id, ['label' => 'Second mix']);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    [$mix, $making] = $item->tasks()->orderBy('position')->get()->all();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $mix), ['quantity_made' => 3]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making->refresh()), ['quantity_made' => 4, 'outcome' => 'carry_over']);
    [$carriedMix, $carriedMaking] = JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail()->jobOrderItems()->first()->tasks()->orderBy('position')->get()->all();
    expect((float) $carriedMix->quantity_required)->toBe(2.0);

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $carriedMix), ['quantity_made' => 1]);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $carriedMaking->refresh()), ['quantity_made' => 4, 'outcome' => 'carry_over']);
    $lastMix = JobOrder::where('data->carried_from', $jobOrder->id)->orderByDesc('id')->firstOrFail()->jobOrderItems()->first()->tasks()->orderBy('position')->first();
    expect((float) $lastMix->quantity_required)->toBe(1.0);

    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('HELP-4544 one recipe holds parallel strands: the same task under a label per colour, each waiting only for its own steps, with its own target and raw materials', function () {
    $suffix  = rand(10000, 99999);
    $mixing  = StoreManufactureTask::make()->action($this->production, ['code' => 'SMX'.$suffix, 'name' => 'Mixing', 'is_piece_rate' => true]);
    $making  = StoreManufactureTask::make()->action($this->production, ['code' => 'SMK'.$suffix, 'name' => 'Making', 'is_piece_rate' => true]);
    $packing = StoreManufactureTask::make()->action($this->production, ['code' => 'SPK'.$suffix, 'name' => 'Packing', 'is_piece_rate' => true]);
    $blueDye = StoreRawMaterial::make()->action($this->production, [
        'type'        => RawMaterialTypeEnum::CONSUMABLE->value,
        'state'       => RawMaterialStateEnum::ORPHAN->value,
        'code'        => 'BLU'.$suffix,
        'description' => 'Blue dye',
        'unit'        => RawMaterialUnitEnum::KILOGRAM->value,
        'unit_cost'   => 4,
    ]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'CBF'.$suffix, 'name' => 'Chakra box '.$suffix]);

    $recipe = fn (array $steps) => \App\Actions\Production\Artefact\SetArtefactsRecipe::make()->action($this->production, ['artefacts' => [$artefact->id], 'steps' => $steps]);
    $recipe([
        ['manufacture_task_id' => $mixing->id, 'label' => 'Red', 'position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 40, 'waits_for' => [], 'raw_materials' => [['raw_material_id' => $this->rawMaterial->id, 'quantity_per_unit' => 0.1]]],
        ['manufacture_task_id' => $making->id, 'label' => 'Red', 'position' => 2, 'units_per_artefact' => 1, 'standard_rate' => 100, 'waits_for' => [0]],
        ['manufacture_task_id' => $mixing->id, 'label' => 'Blue', 'position' => 3, 'units_per_artefact' => 1, 'standard_rate' => 40, 'waits_for' => [], 'raw_materials' => [['raw_material_id' => $blueDye->id, 'quantity_per_unit' => 0.2]]],
        ['manufacture_task_id' => $making->id, 'label' => 'Blue', 'position' => 4, 'units_per_artefact' => 1, 'standard_rate' => 50, 'waits_for' => [2]],
        ['manufacture_task_id' => $packing->id, 'position' => 5, 'units_per_artefact' => 1, 'waits_for' => [1, 3]],
    ]);

    $recipeSteps = $artefact->recipeSteps()->with('rawMaterials')->get();
    expect($recipeSteps->map(fn (ArtefactManufactureTask $step) => $step->name())->all())->toBe(['Mixing – Red', 'Making – Red', 'Mixing – Blue', 'Making – Blue', 'Packing'])
        ->and($recipeSteps[1]->waits_for)->toBe([$recipeSteps[0]->id])
        ->and($recipeSteps[4]->waits_for)->toBe([$recipeSteps[1]->id, $recipeSteps[3]->id])
        ->and($recipeSteps[0]->rawMaterials->pluck('raw_material_id')->all())->toBe([$this->rawMaterial->id])
        ->and($recipeSteps[2]->rawMaterials->pluck('raw_material_id')->all())->toBe([$blueDye->id]);

    expect(fn () => $recipe([
        ['manufacture_task_id' => $mixing->id, 'position' => 1, 'units_per_artefact' => 1],
        ['manufacture_task_id' => $mixing->id, 'position' => 2, 'units_per_artefact' => 1],
    ]))->toThrow(ValidationException::class, 'different label')
        ->and(fn () => $recipe([
            ['manufacture_task_id' => $mixing->id, 'position' => 1, 'units_per_artefact' => 1, 'waits_for' => [1]],
            ['manufacture_task_id' => $making->id, 'position' => 2, 'units_per_artefact' => 1],
        ]))->toThrow(ValidationException::class, 'steps before it');

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $jobSteps = fn () => $item->tasks()->orderBy('position')->get();
    $blocker  = function (int $index) use ($jobSteps) {
        $steps = $jobSteps();

        return $steps[$index]->blockingStep($steps)?->stepName();
    };

    expect($jobSteps()->map(fn (JobOrderItemTask $step) => $step->stepName())->all())->toBe(['Mixing – Red', 'Making – Red', 'Mixing – Blue', 'Making – Blue', 'Packing'])
        ->and($blocker(0))->toBeNull()
        ->and($blocker(1))->toBe('Mixing – Red')
        ->and($blocker(2))->toBeNull()
        ->and($blocker(3))->toBe('Mixing – Blue')
        ->and($blocker(4))->toBe('Making – Red');

    $jobSteps()[0]->update(['state' => JobOrderItemTaskStateEnum::DONE, 'quantity_made' => 10]);
    expect($blocker(1))->toBeNull()
        ->and($blocker(3))->toBe('Mixing – Blue')
        ->and($blocker(4))->toBe('Making – Red');

    $user = $this->guest->getUser();
    ManufactureTaskSession::where('user_id', $user->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)
        ->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);
    $makingRed = StartManufactureTaskSession::make()->action($user, $jobSteps()[1]);
    expect($makingRed->recipeStandardRate())->toBe(100.0)
        ->and($makingRed->stepName())->toBe('Making – Red');
    $makingRed->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);

    $jobSteps()[2]->update(['state' => JobOrderItemTaskStateEnum::DONE, 'quantity_made' => 10]);
    $makingBlue = StartManufactureTaskSession::make()->action($user, $jobSteps()[3]);
    expect($makingBlue->recipeStandardRate())->toBe(50.0);
    $makingBlue->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);

    $recipe([
        ['manufacture_task_id' => $mixing->id, 'label' => 'Red', 'position' => 1, 'units_per_artefact' => 1, 'waits_for' => []],
        ['manufacture_task_id' => $making->id, 'label' => 'Red', 'position' => 2, 'units_per_artefact' => 1, 'standard_rate' => 100, 'waits_for' => [0]],
        ['manufacture_task_id' => $packing->id, 'position' => 5, 'units_per_artefact' => 1, 'waits_for' => [1]],
    ]);
    $packingStep = $artefact->recipeSteps()->where('manufacture_task_id', $packing->id)->first();
    expect($artefact->recipeSteps()->count())->toBe(3)
        ->and($packingStep->waits_for)->toBe([$artefact->recipeStepOf($making->id, 'Red')->id])
        ->and($jobSteps()->whereNotNull('artefact_manufacture_task_id')->map(fn (JobOrderItemTask $step) => $step->stepName())->values()->all())->toBe(['Mixing – Red', 'Making – Red', 'Packing'])
        ->and($jobSteps()->whereNull('artefact_manufacture_task_id')->map(fn (JobOrderItemTask $step) => $step->stepName())->values()->all())->toBe(['Mixing – Blue', 'Making – Blue'])
        ->and($jobSteps()->firstWhere('manufacture_task_id', $packing->id)->artefact_manufacture_task_id)->toBe($packingStep->id);

    $makingRedAgain = StartManufactureTaskSession::make()->action($user, $jobSteps()[1]);
    expect($makingRedAgain->recipeStandardRate())->toBe(100.0);
    $makingRedAgain->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);
});

test('HELP-4544 the recipe screen adds the same task again under a label, sets what a step waits for and removes one step of the task', function () {
    $suffix   = rand(10000, 99999);
    $mixing   = StoreManufactureTask::make()->action($this->production, ['code' => 'HMX'.$suffix, 'name' => 'Mixing']);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'HCB'.$suffix, 'name' => 'Box '.$suffix]);
    actingAs($this->guest->getUser());
    $attach = fn (array $data) => \Pest\Laravel\post(route('grp.models.artefact.manufacture-task.attach', [$artefact->id]), $data + ['manufacture_task_id' => $mixing->id, 'confirm_open_jobs' => true]);

    $attach(['position' => 1, 'units_per_artefact' => 1, 'label' => 'Red'])->assertSessionHasNoErrors();
    $attach(['position' => 2, 'units_per_artefact' => 1, 'label' => 'Green'])->assertSessionHasNoErrors();
    $attach(['position' => 3, 'units_per_artefact' => 1, 'label' => 'red', 'is_new_step' => true])->assertSessionHasErrors('label');
    $red   = $artefact->recipeStepOf($mixing->id, 'Red');
    $green = $artefact->recipeStepOf($mixing->id, 'Green');

    $attach(['step_id' => $green->id, 'position' => 2, 'units_per_artefact' => 1, 'waits_for' => []])->assertSessionHasNoErrors();
    $attach(['step_id' => $red->id, 'position' => 1, 'units_per_artefact' => 1, 'waits_for' => [$green->id]])->assertSessionHasErrors('waits_for');
    expect($green->refresh()->waits_for)->toBe([])
        ->and(collect(\App\Actions\Production\Artefact\UI\GetArtefactManufactureTasks::run($artefact->refresh())['recipe'])->pluck('step_name')->all())->toContain('Mixing – Red', 'Mixing – Green');

    \Pest\Laravel\delete(route('grp.models.artefact.recipe-step.detach', [$artefact->id, $red->id]))->assertSessionHasNoErrors();
    expect($artefact->recipeSteps()->where('manufacture_task_id', $mixing->id)->pluck('id')->all())->toBe([$green->id]);
});

test('INI-220 the floor runs the same number of queries however many tasks are open', function () {
    $suffix  = rand(10000, 99999);
    $mixing  = StoreManufactureTask::make()->action($this->production, ['code' => 'QMX'.$suffix, 'name' => 'Mixing', 'is_piece_rate' => true, 'is_recorded_in_kg' => true]);
    $making  = StoreManufactureTask::make()->action($this->production, ['code' => 'QMK'.$suffix, 'name' => 'Making', 'is_piece_rate' => true]);
    $packing = StoreManufactureTask::make()->action($this->production, ['code' => 'QPK'.$suffix, 'name' => 'Packing', 'is_piece_rate' => true]);
    $user    = $this->guest->getUser();
    $other   = stepTestSecondOperator($this->group);

    $addLines = function (int $count) use ($suffix, $mixing, $making, $packing, $user, $other) {
        $lines = collect();
        foreach (range(1, $count) as $index) {
            $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'QF'.$suffix.'x'.rand(1000, 9999), 'name' => 'Floor box '.$index]);
            \App\Actions\Production\Artefact\SetArtefactsRecipe::make()->action($this->production, ['artefacts' => [$artefact->id], 'steps' => [
                ['manufacture_task_id' => $mixing->id, 'label' => 'Q'.$suffix, 'position' => 1, 'units_per_artefact' => 0.1, 'waits_for' => [], 'raw_materials' => [['raw_material_id' => $this->rawMaterial->id, 'quantity_per_unit' => 0.05]]],
                ['manufacture_task_id' => $making->id, 'label' => 'Q'.$suffix, 'position' => 2, 'units_per_artefact' => 1, 'waits_for' => [0]],
                ['manufacture_task_id' => $packing->id, 'position' => 3, 'units_per_artefact' => 1, 'waits_for' => []],
            ]]);
            $jobOrder = StoreJobOrder::make()->action($this->production, []);
            $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 20]);
            ConfirmJobOrder::make()->action($jobOrder);
            $steps = $item->tasks()->orderBy('position')->get();
            if ($index <= 2) {
                CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $steps[0]), ['quantity_made' => 0.5]);
                CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $steps[1]), ['quantity_made' => 3]);
            }
            $lines->push($steps);
        }
        \App\Actions\Production\JobOrderItemTask\CombineJobOrderItemTasks::make()->action($this->production, $lines->take(2)->map(fn ($steps) => $steps[2]->id)->all());

        return $lines;
    };

    $floorQueries = function () {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->assertOk();
        $log = \DB::getQueryLog();
        \DB::disableQueryLog();

        return collect($log)->pluck('query')->map(fn (string $sql) => preg_replace('/\\(\\?(, \\?)*\\)/', '(…)', preg_replace('/\\b\\d+\\b/', '?', $sql)));
    };

    StartManufactureTaskSession::make()->action($other, $addLines(2)->first()[1]);
    $floorQueries();
    $before = $floorQueries();
    $addLines(4);
    $after = $floorQueries();
    ManufactureTaskSession::where('user_id', $other->id)->where('state', ManufactureTaskSessionStateEnum::OPEN)->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);

    $repeated = $after->countBy()->filter(fn (int $times, string $sql) => $times > ($before->countBy()[$sql] ?? 0))->map(fn (int $times, string $sql) => $times.' vs '.($before->countBy()[$sql] ?? 0));
    expect($after->count())->toBe($before->count(), $repeated->map(fn ($n, $sql) => $n.'  '.substr($sql, 0, 300))->implode("\n"));
});

test('a job finished short is closed in whole packs and the floor is warned of the loose pieces it leaves, while a carried job keeps its part pack for the next part', function () {
    $packing = stepTestManufactureTask($this->production, 'LPK', 'Packing');
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $packing->id               => ['position' => 2, 'units_per_artefact' => 0.0625],
    ]);
    $orgStockId = $this->artefact->org_stock_id;
    if (!$this->artefact->orgStock) {
        $orgStock = createOrgStocks($this->organisation, [createStocks($this->group)[0]])[0];
        Artefact::where('org_stock_id', $orgStock->id)->update(['org_stock_id' => null]);
        $this->artefact->update(['org_stock_id' => $orgStock->id]);
    }
    $packedIn = $this->artefact->refresh()->orgStock->packed_in;
    $this->artefact->orgStock->update(['packed_in' => 16]);
    $user = $this->guest->getUser();

    $newLine = function () {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 352]);
        ConfirmJobOrder::make()->action($jobOrder);

        return $item;
    };

    $item   = $newLine();
    $making = $item->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    $session = StartManufactureTaskSession::make()->action($user, $making);
    expect(fn () => CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 309, 'outcome' => 'complete']))
        ->toThrow(ValidationException::class, '309 made = 19 packs of 16 + 5 loose. Make 11 more for 20 packs, or finish at 304 and leave 5 loose?');

    CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => 309, 'outcome' => 'complete', 'loose_confirmed' => true]);
    $item->refresh();
    expect($item->quantity)->toBe(304)
        ->and((float) $item->tasks()->where('manufacture_task_id', $packing->id)->value('quantity_required'))->toBe(19.0)
        ->and($making->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($item->loosePieces())->toBe(5);

    actingAs($user);
    get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $item->jobOrder->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.loose_pieces', 5)->etc());
    $card = collect(get(route('grp.org.productions.show.to_produce.index', [$this->organisation->slug, $this->production->slug]))->assertOk()->viewData('page')['props']['groups'])
        ->flatMap(fn ($lane) => $lane['items'])
        ->first(fn ($boardItem) => data_get($boardItem, 'job_order_id') === $item->job_order_id);
    expect(data_get($card, 'loose_pieces'))->toBe(5);

    \App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity::make()->action($session->refresh(), ['quantity_made' => 304], 'Supervisor');
    expect($item->refresh()->loosePieces())->toBe(0);

    $item   = $newLine();
    $making = $item->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 309, 'outcome' => 'carry_over']);
    $item->refresh();
    $carriedItem = JobOrder::find($item->data['carried_to'])->jobOrderItems()->first();
    expect($item->quantity)->toBe(309)
        ->and($item->loosePieces())->toBe(0)
        ->and($carriedItem->quantity)->toBe(43);

    $item = $newLine();
    StoreJobOrderItem::make()->action($item->jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 32]);
    $making = $item->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 309, 'outcome' => 'complete']);
    expect($item->refresh()->quantity)->toBe(309)
        ->and($item->sharesPacks())->toBeTrue()
        ->and($item->loosePieces())->toBe(0);

    $item   = $newLine();
    $making = $item->tasks()->where('manufacture_task_id', $this->manufactureTask->id)->first();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $making), ['quantity_made' => 10, 'outcome' => 'complete']);
    expect($item->refresh()->quantity)->toBe(10);

    $this->artefact->orgStock->update(['packed_in' => $packedIn]);
    $this->artefact->update(['org_stock_id' => $orgStockId]);
    $this->artefact->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);
});

test('INI-255 the floor reads the lines of every mix pool at once and shows what each pool shows on its own', function () {
    $suffix  = rand(10000, 99999);
    $mixing  = StoreManufactureTask::make()->action($this->production, ['code' => 'PMX'.$suffix, 'name' => 'Mixing', 'is_piece_rate' => true, 'is_recorded_in_kg' => true]);
    $making  = StoreManufactureTask::make()->action($this->production, ['code' => 'PMK'.$suffix, 'name' => 'Making', 'is_piece_rate' => true]);
    $packing = StoreManufactureTask::make()->action($this->production, ['code' => 'PPK'.$suffix, 'name' => 'Packing', 'is_piece_rate' => true]);
    $user    = $this->guest->getUser();
    $pool    = \App\Actions\Production\JobOrderItemTask\ShareMixPool::make();

    $artefact = function (string $code, ?string $strand, float $powderPerKg) use ($suffix, $mixing, $making, $packing) {
        $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code.$suffix, 'name' => $code]);
        \App\Actions\Production\Artefact\SetArtefactsRecipe::make()->action($this->production, ['artefacts' => [$artefact->id], 'steps' => [
            ['manufacture_task_id' => $mixing->id, 'label' => $strand, 'position' => 1, 'units_per_artefact' => 0.1, 'mix_batch_kg' => 2, 'waits_for' => [], 'raw_materials' => [['raw_material_id' => $this->rawMaterial->id, 'quantity_per_unit' => 0.1 * $powderPerKg]]],
            ['manufacture_task_id' => $making->id, 'label' => $strand, 'position' => 2, 'units_per_artefact' => 1, 'waits_for' => [0]],
            ['manufacture_task_id' => $packing->id, 'position' => 3, 'units_per_artefact' => 1, 'waits_for' => [1]],
        ]]);

        return $artefact;
    };
    $line = function (Artefact $artefact, int $quantity, ?int $planPosition = null) {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => $quantity]);
        ConfirmJobOrder::make()->action($jobOrder);
        if ($planPosition) {
            $jobOrder->update(['planned_for' => now()->toDateString(), 'plan_position' => $planPosition]);
        }

        return $item->refresh();
    };
    $stepOf = fn (JobOrderItem $item, ManufactureTask $task) => $item->tasks()->where('manufacture_task_id', $task->id)->first();
    $make   = fn (JobOrderItem $item, ManufactureTask $task, float $quantity) => CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $stepOf($item, $task)), ['quantity_made' => $quantity]);

    $floor = function () use ($suffix) {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $props = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->assertOk()->viewData('page')['props'];
        $log   = \DB::getQueryLog();
        \DB::disableQueryLog();

        return [
            collect($props['tasks'])->filter(fn (array $card) => str_contains($card['artefact_code'], (string) $suffix))->values(),
            collect($log)->pluck('query')->reject(fn (string $sql) => str_contains($sql, '"mix_pool_key" = '))->count(),
        ];
    };

    $expectEveryPoolAsOnItsOwn = function (\Illuminate\Support\Collection $cards) use ($pool) {
        $pools = [];
        foreach ($cards as $card) {
            $poolKey = \App\Actions\Production\JobOrderItemTask\ShareMixPool::poolKey(JobOrderItemTask::find($card['id']));
            if (!$poolKey) {
                expect($card['mix_pool'])->toBeNull();

                continue;
            }
            $lines = $pool->tasksNeeding($this->production->id, $poolKey)->load(['jobOrder', 'jobOrderItem.artefact']);
            expect($card['mix_pool']['lines'])->toBe($lines->map(fn (JobOrderItemTask $line) => [
                'artefact_code'       => $line->jobOrderItem->artefact->code,
                'job_order_reference' => $line->jobOrder->reference,
                'quantity'            => round((float) $line->quantity_required - (float) $line->quantity_made, 3),
                'units'               => floor(round(((float) $line->quantity_required - (float) $line->quantity_made) / $line->unitsPerArtefact(), 3)),
            ])->values()->all())
                ->and($card['mix_pool']['needed'])->toBe(round($lines->sum(fn (JobOrderItemTask $line) => (float) $line->quantity_required - (float) $line->quantity_made), 3));
            $pools[$poolKey] = true;
        }

        return count($pools);
    };

    $redOne  = $line($artefact('PRA', 'Red '.$suffix, 0.5), 20, 2);
    $redTwo  = $line($artefact('PRB', 'Red '.$suffix, 0.5), 30, 1);
    $make($redOne, $mixing, 6);
    $make($redTwo, $making, 12);
    $redThree = $line($redOne->artefact, 10);

    $floor();
    [$cards, $queriesWithOneStrand] = $floor();
    $redMix    = $cards->firstWhere('id', $stepOf($redThree, $mixing)->id);
    $redMaking = $cards->first(fn (array $card) => $card['is_shared_mix'] && $card['manufacture_task_id'] == $making->id);
    expect($expectEveryPoolAsOnItsOwn($cards))->toBe(2)
        ->and($redMix['mix_pool'])->toMatchArray(['unit' => 'kg', 'needed' => 1.0, 'in_stock' => null, 'mixes' => 1, 'batch_kg' => 2.0, 'left_after_kg' => 1.0, 'keeps_extra_pieces' => true])
        ->and(array_column($redMaking['mix_pool']['lines'], 'job_order_reference'))->toBe([$redTwo->jobOrder->reference, $redOne->jobOrder->reference, $redThree->jobOrder->reference])
        ->and(array_column($redMaking['mix_pool']['lines'], 'quantity'))->toBe([18.0, 20.0, 10.0])
        ->and($redMaking['mix_pool'])->toMatchArray(['unit' => null, 'needed' => 48.0, 'in_stock' => 0.0, 'mixes' => null, 'batch_kg' => null, 'left_after_kg' => null, 'keeps_extra_pieces' => false]);

    $blueOne = $line($artefact('PBA', 'Blue '.$suffix, 0.5), 10);
    $blueTwo = $line($artefact('PBB', 'Blue '.$suffix, 0.5), 40, 3);
    $make($blueOne, $mixing, 2);
    $otherBlue = $line($artefact('PBC', 'Blue '.$suffix, 0.8), 20);
    $plain     = $artefact('PPL', null, 0.5);
    $plainOne  = $line($plain, 20);
    $plainTwo  = $line($plain, 10, 4);
    $make($otherBlue, $mixing, 2);
    $make($otherBlue, $making, 5);

    [$cards, $queriesWithFourStrands] = $floor();
    $blueMix  = $cards->first(fn (array $card) => $card['manufacture_task_id'] == $mixing->id && str_contains($card['artefact_code'], 'PBB'.$suffix));
    $plainMix = $cards->first(fn (array $card) => $card['manufacture_task_id'] == $mixing->id && str_contains($card['artefact_code'], 'PPL'.$suffix));
    expect($expectEveryPoolAsOnItsOwn($cards))->toBe(6)
        ->and(array_column($blueMix['mix_pool']['lines'], 'job_order_reference'))->toBe([$blueTwo->jobOrder->reference])
        ->and($blueMix['mix_pool'])->toMatchArray(['needed' => 3.0, 'mixes' => 2, 'left_after_kg' => 1.0])
        ->and(array_column($plainMix['mix_pool']['lines'], 'job_order_reference'))->toBe([$plainTwo->jobOrder->reference, $plainOne->jobOrder->reference])
        ->and($plainMix['mix_pool'])->toMatchArray(['needed' => 3.0, 'mixes' => 2, 'left_after_kg' => 1.0, 'keeps_extra_pieces' => false])
        ->and($queriesWithFourStrands)->toBe($queriesWithOneStrand);
});

test('a production that asks for them records the raw material batch codes and expiry dates typed when a step is closed', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $step = ArtefactManufactureTask::where('artefact_id', $this->artefact->id)
        ->where('manufacture_task_id', $this->manufactureTask->id)
        ->first();
    AttachRawMaterialToRecipeStep::make()->action($step, [
        'raw_material_id'   => $this->rawMaterial->id,
        'quantity_per_unit' => 0.05,
    ]);
    $notOnRecipe = StoreRawMaterial::make()->action($this->production, [
        'type'        => RawMaterialTypeEnum::CONSUMABLE->value,
        'state'       => RawMaterialStateEnum::ORPHAN->value,
        'code'        => 'RMB'.uniqid(),
        'description' => 'Not on the recipe',
        'unit'        => RawMaterialUnitEnum::KILOGRAM->value,
        'unit_cost'   => 1,
    ]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $task     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10])->tasks()->first();
    ConfirmJobOrder::make()->action($jobOrder);
    $user  = $this->guest->getUser();
    $typed = [['raw_material_id' => $this->rawMaterial->id, 'batch_code' => ' L2611-07 ', 'expiry_date' => '2027-05-31']];

    SetProductionRawMaterialBatches::make()->action($this->production, ['enabled' => false]);
    $ignored = CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $task), [
        'quantity_made'        => 2,
        'raw_material_batches' => $typed,
    ]);
    expect($this->production->refresh()->settings)->toHaveKey('records_raw_material_batches', false)
        ->and($ignored->refresh()->raw_material_batches)->toBeNull();

    SetProductionRawMaterialBatches::make()->action($this->production, ['enabled' => true]);
    expect($this->production->refresh()->recordsRawMaterialBatches())->toBeTrue();

    $refused = StartManufactureTaskSession::make()->action($user, $task);
    expect(fn () => CloseManufactureTaskSession::make()->action($refused, [
        'quantity_made'        => 2,
        'raw_material_batches' => [['raw_material_id' => $notOnRecipe->id, 'batch_code' => 'X1']],
    ]))->toThrow(ValidationException::class);

    $recorded = CloseManufactureTaskSession::make()->action($refused->refresh(), [
        'quantity_made'        => 3,
        'raw_material_batches' => [...$typed, ['raw_material_id' => $this->rawMaterial->id, 'batch_code' => '', 'expiry_date' => null]],
    ]);
    expect($recorded->refresh()->raw_material_batches)->toEqualCanonicalizing([[
        'raw_material_id' => $this->rawMaterial->id,
        'code'            => $this->rawMaterial->code,
        'name'            => $this->rawMaterial->description,
        'batch_code'      => 'L2611-07',
        'expiry_date'     => '2027-05-31',
    ]]);

    $next      = StartManufactureTaskSession::make()->action($user, $task);
    $floor     = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props'];
    $prefilled = collect($floor['open_session']['raw_material_batches'])->keyBy('raw_material_id');
    expect($floor['open_session']['id'])->toBe($next->id)
        ->and($prefilled->get($this->rawMaterial->id))->toMatchArray(['code' => $this->rawMaterial->code, 'batch_code' => null, 'expiry_date' => null])
        ->and($prefilled->has($notOnRecipe->id))->toBeFalse();
    CloseManufactureTaskSession::make()->action($next, ['quantity_made' => 1]);

    $jobOrderBatches = get(route('grp.org.productions.show.operations.job-orders.show', [$this->organisation->slug, $this->production->slug, $jobOrder->slug]))
        ->viewData('page')['props']['job_order']['raw_material_batches'];
    expect($jobOrderBatches)->toHaveCount(1)
        ->and($jobOrderBatches[0])->toMatchArray(['artefact_code' => $this->artefact->code, 'code' => $this->rawMaterial->code, 'batch_code' => 'L2611-07', 'expiry_date' => '2027-05-31']);

    SetProductionRawMaterialBatches::make()->action($this->production, ['enabled' => false]);
    expect($this->production->refresh()->recordsRawMaterialBatches())->toBeFalse()
        ->and(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['open_session'])->toBeNull();
});

test('HELP-4897 a job order on hold leaves the floor and cannot be started, a step already open can still be closed', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $user         = $this->guest->getUser();
    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    $task = $jobOrderItem->tasks()->first();

    $hold      = fn (bool $onHold) => \App\Actions\Production\JobOrder\HoldJobOrder::make()->action($jobOrder, ['on_hold' => $onHold, 'kind' => 'missing_label', 'reason' => 'No labels'], $user);
    $floorHas  = fn () => collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))
        ->viewData('page')['props']['tasks'])->contains('id', $task->id);

    $session = StartManufactureTaskSession::make()->action($user, $task);
    $hold(true);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 2]);

    expect($floorHas())->toBeFalse()
        ->and(fn () => StartManufactureTaskSession::make()->action($user, $task))
        ->toThrow(ValidationException::class, 'Job order '.$jobOrder->reference.' is on hold');

    $hold(false);

    expect($floorHas())->toBeTrue();
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($user, $task), ['quantity_made' => 3]);
    expect($task->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE);

    $otherJobOrder = StoreJobOrder::make()->action($this->production, []);
    $otherTask     = StoreJobOrderItem::make()->action($otherJobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4])->tasks()->first();
    $heldJobOrder  = StoreJobOrder::make()->action($this->production, []);
    $heldTask      = StoreJobOrderItem::make()->action($heldJobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4])->tasks()->first();
    ConfirmJobOrder::make()->action($otherJobOrder);
    ConfirmJobOrder::make()->action($heldJobOrder);
    \App\Actions\Production\JobOrderItemTask\CombineJobOrderItemTasks::make()->action($this->production, [$otherTask->id, $heldTask->id]);
    \App\Actions\Production\JobOrder\HoldJobOrder::make()->action($heldJobOrder, ['on_hold' => true, 'kind' => 'missing_label', 'reason' => 'No labels'], $user);

    $floorIds = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks'])->pluck('id');
    expect($floorIds)->not->toContain($otherTask->id)->not->toContain($heldTask->id)
        ->and(fn () => StartManufactureTaskSession::make()->action($user, $otherTask))
        ->toThrow(ValidationException::class, 'Job order '.$heldJobOrder->reference.' is on hold');
});

test('HELP-5028 a job order on hold is on no day of the Day plan or Materials check until the hold is cleared', function () {
    $user     = $this->guest->getUser();
    $today    = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);
    $artefact = StoreArtefact::make()->action($this->production, ['code' => 'HOLD'.rand(10000, 99999), 'name' => 'Held without materials', 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
    $artefact->manufactureTasks()->sync([$this->artefact->manufactureTasks()->orderBy('id')->firstOrFail()->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 5]);
    ConfirmJobOrder::make()->action($jobOrder);
    $jobOrder->update(['planned_for' => $today]);

    $hold     = fn (bool $onHold) => \App\Actions\Production\JobOrder\HoldJobOrder::make()->action($jobOrder, ['on_hold' => $onHold, 'kind' => 'missing_label', 'reason' => 'No labels'], $user);
    $dayPlan  = fn () => get(route('grp.org.productions.show.operations.day_plan', [$this->organisation->slug, $this->production->slug, 'date' => $today]))->viewData('page')['props'];
    $onTheDay = fn () => collect($dayPlan()['data']['data'])->contains('job_order_id', $jobOrder->id);
    $checked  = fn () => collect(\App\Actions\Production\MaterialRequest\GetDayMaterialsChecklist::make()->jobsWithoutMaterials($this->production, $today))->contains(fn (string $line) => str_starts_with($line, $jobOrder->reference.' '));

    expect($onTheDay())->toBeTrue()
        ->and($checked())->toBeTrue();

    $hold(true);
    $heldCount = $dayPlan()['on_hold']['count'];
    expect($onTheDay())->toBeFalse()
        ->and($checked())->toBeFalse()
        ->and($heldCount)->toBeGreaterThanOrEqual(1)
        ->and($jobOrder->refresh()->planned_for->toDateString())->toBe($today);

    $hold(false);
    expect($onTheDay())->toBeTrue()
        ->and($dayPlan()['on_hold']['count'])->toBe($heldCount - 1);
});

test('HELP-5028 a day plan is proposed as a draft, approved by the production manager, and can decide what the tablets show', function () {
    $suffix = rand(1000, 9999);
    $today  = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);
    $date   = \Illuminate\Support\Carbon::parse($today)->addDays(3)->toDateString();
    \App\Models\HumanResources\Holiday::where('organisation_id', $this->organisation->id)->delete();
    \App\Models\Production\JobOrder::where('production_id', $this->production->id)->whereIn('state', JobOrderStateEnum::open())->update(['planned_for' => \Illuminate\Support\Carbon::parse($today)->addYear()->toDateString()]);

    [$artisan, $partTimer] = collect(['Aaa' => 8, 'Bbb' => 2])->map(function (int $hours, string $name) {
        $employee = dayPlanOperator($this->organisation);
        $employee->update(['contact_name' => $name]);
        $schedule = \App\Models\HumanResources\WorkSchedule::create([
            'schedulable_type' => 'Employee',
            'schedulable_id'   => $employee->id,
            'name'             => 'Working hours',
            'type'             => 'default',
            'is_active'        => true,
            'timezone_id'      => $this->organisation->timezone_id,
        ]);
        foreach (range(1, 7) as $day) {
            $schedule->days()->create(['day_of_week' => $day, 'is_working_day' => true, 'start_time' => '08:00', 'end_time' => sprintf('%02d:00', 8 + $hours), 'unpaid_break_minutes' => 0]);
        }

        return $employee;
    })->values()->all();

    [$making, $packing, $filling] = collect(['M' => 'Making', 'P' => 'Packing', 'F' => 'Filling'])
        ->map(fn (string $name, string $letter) => stepTestManufactureTask($this->production, 'DP'.$letter.$suffix, $name))
        ->values()->all();
    $making->artisans()->attach([$artisan->id => ['position' => 1], $partTimer->id => ['position' => 2]]);
    $packing->artisans()->attach([$partTimer->id => ['position' => 1]]);
    $filling->artisans()->attach([$artisan->id => ['position' => 1], $partTimer->id => ['position' => 2]]);
    $filling->update(['is_quantity_only' => true]);

    $artefactOf = function (string $letter, array $steps) use ($suffix) {
        $artefact = StoreArtefact::make()->action($this->production, ['code' => 'DP'.$letter.$suffix, 'name' => 'Day plan '.$letter, 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
        $artefact->manufactureTasks()->sync($steps);

        return $artefact->refresh();
    };
    $jobOf = fn (\App\Models\Production\Artefact $artefact, int $quantity) => StoreJobOrderItem::make()
        ->action(StoreJobOrder::make()->action($this->production, []), ['artefact_id' => $artefact->id, 'quantity' => $quantity])
        ->tasks()->orderBy('position')->get();

    [$made, $packed] = $jobOf($artefactOf('A', [
        $making->id  => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 60],
        $packing->id => ['position' => 2, 'units_per_artefact' => 1, 'standard_rate' => 60],
    ]), 60)->all();
    $untimed = $jobOf($artefactOf('B', [$filling->id => ['position' => 1, 'units_per_artefact' => 1]]), 5)->first();
    $noTime  = $jobOf($artefactOf('C', [$making->id => ['position' => 1, 'units_per_artefact' => 1]]), 5)->first();
    $held    = $jobOf($artefactOf('D', [$making->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 60]]), 5)->first();
    $held->jobOrder->update(['data' => ['hold' => ['reason' => 'labels']]]);
    $later   = $jobOf($artefactOf('E', [$making->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 60]]), 5)->first();
    $later->jobOrder->update(['planned_for' => \Illuminate\Support\Carbon::parse($date)->addDay()->toDateString()]);

    $propose = fn () => \App\Actions\Production\ManufactureDayPlan\ProposeManufactureDayPlan::make()->action($this->production->refresh(), $date, $this->guest->getUser());
    $rowOf   = fn (\App\Models\Production\ManufactureDayPlan $plan, \App\Models\Production\JobOrderItemTask $task) => $plan->steps()->where('job_order_item_task_id', $task->id)->first();
    $plan    = $propose();

    expect($plan->isApproved())->toBeFalse()
        ->and($rowOf($plan, $made)->only(['employee_id', 'minutes', 'planned_minutes']))->toBe(['employee_id' => $artisan->id, 'minutes' => 60, 'planned_minutes' => 60])
        ->and($rowOf($plan, $made)->minutes_source->value)->toBe('target')
        ->and($rowOf($plan, $packed)->employee_id)->toBe($partTimer->id)
        ->and($rowOf($plan, $packed)->planned_minutes)->toBe(60)
        ->and($rowOf($plan, $untimed)->only(['employee_id', 'minutes', 'unplaced_reason']))->toBe(['employee_id' => null, 'minutes' => null, 'unplaced_reason' => null])
        ->and($rowOf($plan, $untimed)->minutes_source->value)->toBe('untimed')
        ->and($rowOf($plan, $noTime)->unplaced_reason->value)->toBe('no_time')
        ->and($rowOf($plan, $held))->toBeNull()
        ->and($rowOf($plan, $later))->toBeNull()
        ->and($made->refresh()->employee_id)->toBeNull()
        ->and($made->jobOrder->refresh()->planned_for)->toBeNull();

    $update = fn (\App\Models\Production\JobOrderItemTask $task, array $modelData) => \App\Actions\Production\ManufactureDayPlan\UpdateManufactureDayPlanStep::make()->action($rowOf($plan, $task), $modelData);
    expect(fn () => $update($packed, ['employee_id' => $artisan->id]))->toThrow(ValidationException::class);
    $update($noTime, ['minutes' => 30]);
    $update($made, ['employee_id' => $partTimer->id]);
    $plan = $propose();
    expect($rowOf($plan, $noTime)->only(['minutes', 'unplaced_reason']))->toBe(['minutes' => 30, 'unplaced_reason' => null])
        ->and($rowOf($plan, $noTime)->minutes_source->value)->toBe('manual')
        ->and($rowOf($plan, $made)->employee_id)->toBe($partTimer->id)
        ->and($rowOf($plan, $made)->is_locked)->toBeTrue()
        ->and($plan->steps()->whereNull('lead_id')->where('employee_id', $partTimer->id)->sum('planned_minutes'))->toBeLessThanOrEqual(120);

    $setOff = fn (array $ids) => \App\Actions\Production\ManufactureDayPlan\UpdateManufactureDayPlan::make()->action($plan, ['off_employee_ids' => $ids]);
    expect($rowOf($setOff([$partTimer->id]), $made)->unplaced_reason->value)->toBe('no_artisan')
        ->and($rowOf($setOff([]), $made)->employee_id)->toBe($partTimer->id);

    $update($made, ['is_locked' => false]);
    $made->update(['state' => JobOrderItemTaskStateEnum::IN_PROGRESS, 'employee_id' => $partTimer->id]);
    expect($rowOf($propose(), $made)->employee_id)->toBe($partTimer->id);
    $made->update(['state' => JobOrderItemTaskStateEnum::TODO, 'employee_id' => null]);

    \App\Models\HumanResources\Leave::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'employee_id'     => $artisan->id,
        'employee_name'   => $artisan->contact_name,
        'type'            => 'annual',
        'start_date'      => $date,
        'end_date'        => $date,
        'duration_days'   => 1,
        'status'          => \App\Enums\HumanResources\Leave\LeaveStatusEnum::APPROVED,
    ]);
    $plan = \App\Actions\Production\ManufactureDayPlan\UpdateManufactureDayPlan::make()->action($plan, ['off_employee_ids' => [$partTimer->id]]);
    expect($rowOf($plan, $made)->unplaced_reason->value)->toBe('no_artisan')
        ->and($rowOf($plan, $packed)->unplaced_reason->value)->toBe('waits');
    \App\Models\HumanResources\Leave::where('employee_id', $artisan->id)->delete();
    $plan = \App\Actions\Production\ManufactureDayPlan\UpdateManufactureDayPlan::make()->action($plan, ['off_employee_ids' => []]);
    expect($rowOf($plan, $made)->employee_id)->toBe($artisan->id);

    $exclude = fn (Employee $employee) => \App\Actions\Production\ManufactureDayPlan\StoreArtisanExclusion::make()->action($this->production, [
        'employee_id'             => $employee->id,
        'artefact_id'             => $made->jobOrderItem->artefact_id,
        'manufacture_day_plan_id' => $plan->id,
    ]);
    $update($made, ['is_locked' => true]);
    $exclusion = $exclude($artisan);
    expect($rowOf($plan, $made)->employee_id)->toBe($partTimer->id)
        ->and($rowOf($plan, $made)->is_locked)->toBeFalse();
    $update($made, ['employee_id' => $artisan->id]);
    expect($rowOf($propose(), $made)->employee_id)->toBe($artisan->id);
    $update($made, ['is_locked' => false]);
    $made->update(['state' => JobOrderItemTaskStateEnum::IN_PROGRESS, 'employee_id' => $artisan->id]);
    expect($rowOf($propose(), $made)->employee_id)->toBe($artisan->id);
    $made->update(['state' => JobOrderItemTaskStateEnum::TODO]);
    expect($rowOf($propose(), $made)->employee_id)->toBe($partTimer->id);
    $made->update(['employee_id' => null]);
    $untimedExclusions = [$artisan, $partTimer];
    $untimedExclusions = array_map(fn (Employee $employee) => \App\Actions\Production\ManufactureDayPlan\StoreArtisanExclusion::make()->action($this->production, ['employee_id' => $employee->id, 'artefact_id' => $untimed->jobOrderItem->artefact_id]), $untimedExclusions);
    expect($rowOf($propose(), $untimed)->unplaced_reason->value)->toBe('no_artisan');
    foreach ([$exclusion, ...$untimedExclusions] as $excluded) {
        \App\Actions\Production\ManufactureDayPlan\DeleteArtisanExclusion::make()->action($excluded);
    }
    $made->jobOrderItem->artefact->artisans()->attach($artisan->id, ['position' => 1]);
    expect(fn () => $exclude($artisan))->toThrow(ValidationException::class);
    $made->jobOrderItem->artefact->artisans()->detach($artisan->id);
    expect($rowOf($propose(), $made)->employee_id)->toBe($artisan->id)
        ->and($rowOf($plan, $untimed)->unplaced_reason)->toBeNull();

    $page = fn () => get(route('grp.org.productions.show.operations.day_plan_proposal', [$this->organisation->slug, $this->production->slug, 'date' => $date]));
    $board = $page()->assertOk()->viewData('page')['props']['board'];
    expect(collect($board['steps'])->firstWhere('reference', $made->jobOrder->reference)['waits_for'])->toBe([])
        ->and(collect($board['artisans'])->firstWhere('id', $partTimer->id)['capacity'])->toBe(120);

    $supervisor = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $supervisor->givePermissionTo("productions_operations.{$this->production->id}.orchestrate");
    ensurePayBandZero($this->production);
    expect($page()->viewData('page')['props']['board'])->toHaveKey('earnings');
    actingAs($supervisor);
    expect($page()->assertOk()->viewData('page')['props']['board'])->not->toHaveKey('earnings');
    patch(route('grp.models.manufacture_day_plan.approve', $plan->id))->assertForbidden();
    \Pest\Laravel\post(route('grp.models.production.artisan_exclusion.store', $this->production->id), ['employee_id' => $artisan->id, 'artefact_id' => $made->jobOrderItem->artefact_id])->assertForbidden();
    actingAs($this->guest->getUser());

    $noTime->jobOrder->update(['data' => ['hold' => ['reason' => 'labels']]]);
    patch(route('grp.models.manufacture_day_plan.approve', $plan->id))->assertSessionHasNoErrors();
    expect($plan->refresh()->isApproved())->toBeTrue()
        ->and($made->refresh()->employee_id)->toBe($artisan->id)
        ->and($made->jobOrder->refresh()->planned_for->toDateString())->toBe($date)
        ->and($packed->refresh()->employee_id)->toBe($partTimer->id)
        ->and($untimed->refresh()->employee_id)->toBeNull()
        ->and($noTime->refresh()->employee_id)->toBeNull()
        ->and($rowOf($plan, $noTime)->data)->toHaveKey('not_applied');

    $approvedPiece = fn (\App\Models\Production\JobOrderItemTask $task) => collect($plan->refresh()->approved_steps)->first(fn (array $piece) => in_array($task->id, $piece['task_ids']));
    $approvedMade  = $approvedPiece($made);
    expect($approvedMade)->toMatchArray(['employee_id' => $artisan->id, 'minutes' => 60, 'quantity' => 60, 'source' => 'target', 'not_applied' => null, 'reference' => $made->jobOrder->reference])
        ->and($approvedPiece($noTime)['not_applied'])->not->toBeNull()
        ->and($approvedPiece($untimed)['employee_id'])->toBeNull();

    $update($made, ['employee_id' => null]);
    expect($made->refresh()->employee_id)->toBeNull();
    $update($made, ['employee_id' => $partTimer->id]);
    expect($made->refresh()->employee_id)->toBe($partTimer->id);

    $raised     = $jobOf($artefactOf('H', [$making->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 60]]), 10)->first();
    $raisedFill = $jobOf($artefactOf('I', [$filling->id => ['position' => 1, 'units_per_artefact' => 1]]), 2)->first();
    $propose();
    expect($rowOf($plan, $raised)->unplaced_reason->value)->toBe('added')
        ->and($rowOf($plan, $raisedFill)->unplaced_reason)->toBeNull()
        ->and($raisedFill->refresh()->employee_id)->toBeNull()
        ->and($rowOf($plan, $made)->employee_id)->toBe($partTimer->id);
    $update($raised, ['employee_id' => $artisan->id]);
    expect($raised->refresh()->employee_id)->toBe($artisan->id);
    expect($approvedPiece($made))->toBe($approvedMade)
        ->and($approvedPiece($raised))->toBeNull();

    $worker = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $worker->employees()->attach($partTimer->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);
    $worker->givePermissionTo("productions_operations.{$this->production->id}.view");
    $unplanned = $jobOf($artefactOf('G', [$making->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 60]]), 5)->first();
    $unplanned->update(['employee_id' => $partTimer->id]);
    $floorTasks = function () use ($worker) {
        actingAs($worker);
        $ids = collect(get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props']['tasks'])->pluck('id');
        actingAs($this->guest->getUser());

        return $ids;
    };

    expect($floorTasks())->toContain($unplanned->id, $made->id);

    patch(route('grp.models.production.day_plan_settings.update', $this->production->id), ['releases_by_day_plan' => true])->assertSessionHasNoErrors();
    $this->production->refresh();
    expect($floorTasks())->not->toContain($unplanned->id)->not->toContain($made->id)
        ->and(fn () => StartManufactureTaskSession::make()->action($worker, $unplanned->refresh()))->toThrow(ValidationException::class, 'not in an approved day plan');

    $plan->update(['date' => $today]);
    expect($floorTasks())->toContain($made->id)->not->toContain($unplanned->id);
    $session = StartManufactureTaskSession::make()->action($worker, $made->refresh());
    expect($session->employee_id)->toBe($partTimer->id)
        ->and(fn () => $update($made, ['employee_id' => $artisan->id]))->toThrow(ValidationException::class);
    $session->update(['state' => ManufactureTaskSessionStateEnum::VOIDED]);

    \App\Actions\Production\ManufactureDayPlan\SetDayPlanSettings::make()->action($this->production, ['releases_by_day_plan' => false]);
    expect($floorTasks())->toContain($unplanned->id);
});

test('HELP-5028 planned vs actual compares the approved plan with the day, without counting shared time twice', function () {
    $suffix   = rand(1000, 9999);
    $timezone = \App\Models\Production\ManufacturePayrollAdjustment::timezone($this->production);
    $day      = now($timezone)->subDays(2)->startOfDay();
    $at       = fn (string $time, int $daysBefore = 0) => \Illuminate\Support\Carbon::parse($day->copy()->subDays($daysBefore)->toDateString().' '.$time, $timezone)->utc();
    $task     = stepTestManufactureTask($this->production, 'PVA'.$suffix, 'Compared step');
    [$a, $b]  = [dayPlanOperator($this->organisation), dayPlanOperator($this->organisation)];
    $a->update(['contact_name' => 'Aaa compared']);
    $b->update(['contact_name' => 'Bbb compared']);

    $artefact = StoreArtefact::make()->action($this->production, ['code' => 'PVA'.$suffix, 'name' => 'Compared', 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
    $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => 1]]);
    $tasks = collect(range(1, 10))->mapWithKeys(fn (int $number) => [$number => StoreJobOrderItem::make()
        ->action(StoreJobOrder::make()->action($this->production, []), ['artefact_id' => $artefact->id, 'quantity' => 100])
        ->tasks()->first()]);

    $piece = fn (array $numbers, ?Employee $employee, ?int $minutes, float $quantity, string $source = 'target') => [
        'task_ids' => array_map(fn (int $number) => $tasks[$number]->id, $numbers), 'employee_id' => $employee?->id, 'employee' => $employee?->contact_name,
        'minutes'  => $minutes, 'source' => $source, 'quantity' => $quantity, 'not_applied' => null, 'step' => 'Compared step', 'artefact_code' => $artefact->code,
        'reference' => $tasks[$numbers[0]]->jobOrder->reference, 'unit' => null, 'pack_size' => null, 'unit_name' => null, 'piece_name' => null,
    ];
    $plan = \App\Models\Production\ManufactureDayPlan::create([
        'group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'production_id' => $this->production->id,
        'date'     => $day->toDateString(), 'state' => 'approved', 'approved_at' => $at('12:00', 1),
        'approved_steps' => [
            $piece([1], $a, 60, 60), $piece([2, 3], $b, 120, 100), $piece([4], $a, 100, 50), $piece([5], $a, 30, 30),
            $piece([6], $a, 20, 20), $piece([9], $a, 60, 10), $piece([10], null, null, 5, 'untimed'),
        ],
    ]);
    foreach ([1 => $a, 2 => $b, 4 => $b, 5 => $a, 9 => $a, 10 => null] as $number => $employee) {
        $plan->steps()->create(['job_order_item_task_id' => $tasks[$number]->id, 'employee_id' => $employee?->id]);
    }

    $session = fn (?int $number, Employee $employee, \Illuminate\Support\Carbon $startedAt, float $hours, float $quantity, array $extra = []) => ManufactureTaskSession::create([
        'group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'production_id' => $this->production->id,
        'job_order_item_task_id' => $number ? $tasks[$number]->id : null, 'manufacture_task_id' => $number ? $task->id : null,
        'user_id' => $this->guest->getUser()->id, 'employee_id' => $employee->id, 'state' => ManufactureTaskSessionStateEnum::CLOSED,
        'activity_type' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
        'started_at' => $startedAt, 'ended_at' => $startedAt->copy()->addMinutes((int) ($hours * 60)), 'hours' => $hours, 'quantity_made' => $quantity, ...$extra,
    ]);
    $share = fn (ManufactureTaskSession $session, int $number, float $share, float $quantity) => $session->shares()->create(['job_order_item_task_id' => $tasks[$number]->id, 'share' => $share, 'quantity_made' => $quantity]);

    $session(1, $a, $at('08:00'), 1.5, 60);
    $combined = $session(2, $b, $at('08:00'), 2, 100, ['is_combined' => true]);
    $share($combined, 2, 0.6, 60);
    $share($combined, 3, 0.4, 40);
    $session(4, $b, $at('10:00'), 1, 25);
    $session(5, $a, $at('14:00', 1), 0.5, 30);
    $session(7, $a, $at('09:30'), 0.5, 5);
    $mix = $session(8, $b, $at('11:00'), 1, 4, ['is_combined' => true]);
    $share($mix, 7, 0.75, 3);
    $session(null, $a, $at('10:00'), 0.25, 0, ['activity_type' => 'preparation']);
    $session(9, $a, $at('10:30'), 5, 10, ['left_open_after_shift_at' => $at('15:30')]);
    $session(10, $b, $at('12:00'), 0, 5);

    $results = \App\Actions\Production\ManufactureDayPlan\GetDayPlanResults::run($plan->refresh());
    $row     = fn (Employee $employee) => collect($results['artisans'])->firstWhere('id', $employee->id);
    $lineOf  = fn (Employee $employee, int $number) => collect($row($employee)['lines'])->first(fn (array $line) => $line['kind'] === 'piece' && $line['reference'] === $tasks[$number]->jobOrder->reference);

    expect($results['totals'])->toMatchArray([
        'pieces' => 7, 'done' => 5, 'part' => 1, 'not_started' => 1, 'by_others' => 0, 'changed' => 2, 'planned_minutes' => 390,
        'actual_minutes' => 375, 'on_plan_minutes' => 270, 'unplanned_minutes' => 90, 'other_minutes' => 15, 'unchecked' => 1, 'running' => 0,
    ])
        ->and($row($a)['actual_minutes'])->toBe(135)
        ->and(collect($row($a)['lines'])->sum('actual_minutes'))->toBe(135)
        ->and($row($b)['actual_minutes'])->toBe(240)
        ->and(collect($row($b)['lines'])->sum('actual_minutes'))->toBe(240)
        ->and($lineOf($a, 1))->toMatchArray(['status' => 'done', 'actual_minutes' => 90, 'expected_minutes' => 60, 'change' => null])
        ->and($lineOf($b, 2))->toMatchArray(['status' => 'done', 'actual_minutes' => 120, 'expected_minutes' => 120, 'made' => 100.0])
        ->and($lineOf($a, 4))->toMatchArray(['status' => 'part', 'actual_minutes' => 0, 'expected_minutes' => null, 'others' => ['Bbb compared'], 'change' => 'Moved to Bbb compared'])
        ->and($lineOf($a, 5)['status'])->toBe('early')
        ->and($lineOf($a, 6))->toMatchArray(['status' => 'not_started', 'change' => 'Its step was deleted'])
        ->and($lineOf($a, 9))->toMatchArray(['status' => 'done', 'actual_minutes' => 0, 'expected_minutes' => null, 'is_unchecked' => true])
        ->and(collect($results['artisans'])->firstWhere('id', null))->toMatchArray(['pieces' => 1, 'done' => 1])
        ->and(collect($row($b)['lines'])->where('kind', 'unplanned')->pluck('actual_minutes')->sort()->values()->all())->toBe([15, 45])
        ->and($results['sources'])->toBe([['source' => 'Target', 'pieces' => 3, 'expected_minutes' => 230, 'actual_minutes' => 270]]);

    $page = fn (string $date) => get(route('grp.org.productions.show.operations.day_plan_results', [$this->organisation->slug, $this->production->slug, 'date' => $date]))->assertOk()->viewData('page')['props'];
    expect($page($day->toDateString())['totals']['pieces'])->toBe(7)
        ->and($page($day->copy()->subDays(5)->toDateString())['totals'])->toBeNull();

    $worker = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $worker->givePermissionTo("productions_operations.{$this->production->id}.view");
    actingAs($worker);
    get(route('grp.org.productions.show.operations.day_plan_results', [$this->organisation->slug, $this->production->slug]))->assertForbidden();
});

test('HELP-5028 a combined batch goes from proposal to planned vs actual, and a job deleted from a draft does not stop its approval', function () {
    $suffix = rand(1000, 9999);
    $today  = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);
    \App\Models\Production\ManufactureDayPlan::where('production_id', $this->production->id)->delete();
    \App\Models\HumanResources\Holiday::where('organisation_id', $this->organisation->id)->delete();
    \App\Models\Production\JobOrder::where('production_id', $this->production->id)->whereIn('state', JobOrderStateEnum::open())->update(['planned_for' => \Illuminate\Support\Carbon::parse($today)->addYear()->toDateString()]);

    $employee = dayPlanOperator($this->organisation);
    $schedule = \App\Models\HumanResources\WorkSchedule::create(['schedulable_type' => 'Employee', 'schedulable_id' => $employee->id, 'name' => 'Working hours', 'type' => 'default', 'is_active' => true, 'timezone_id' => $this->organisation->timezone_id]);
    foreach (range(1, 7) as $weekday) {
        $schedule->days()->create(['day_of_week' => $weekday, 'is_working_day' => true, 'start_time' => '08:00', 'end_time' => '16:00', 'unpaid_break_minutes' => 0]);
    }
    $worker = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $worker->employees()->attach($employee->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);

    $task = stepTestManufactureTask($this->production, 'E2E'.$suffix, 'Whole way step');
    $task->artisans()->attach($employee->id, ['position' => 1]);
    $artefact = StoreArtefact::make()->action($this->production, ['code' => 'E2E'.$suffix, 'name' => 'Whole way', 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
    $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 20]]);
    [$first, $second, $deleted, $short] = collect([12, 8, 10, 10])->map(fn (int $quantity) => StoreJobOrderItem::make()
        ->action(StoreJobOrder::make()->action($this->production, []), ['artefact_id' => $artefact->id, 'quantity' => $quantity])
        ->tasks()->first())->all();
    \App\Actions\Production\JobOrderItemTask\CombineJobOrderItemTasks::make()->action($this->production, [$first->id, $second->id]);

    $plan = \App\Actions\Production\ManufactureDayPlan\ProposeManufactureDayPlan::make()->action($this->production->refresh(), \Illuminate\Support\Carbon::parse($today)->addDay()->toDateString());
    expect($plan->steps()->whereNull('unplaced_reason')->whereIn('job_order_item_task_id', [$first->id, $second->id, $deleted->id, $short->id])->count())->toBe(4);

    $deleted->jobOrder->delete();
    $plan    = \App\Actions\Production\ManufactureDayPlan\ApproveManufactureDayPlan::make()->action($plan)->refresh();
    $pieceOf = fn (\App\Models\Production\JobOrderItemTask $task) => collect($plan->approved_steps)->first(fn (array $piece) => in_array($task->id, $piece['task_ids']));
    expect($plan->isApproved())->toBeTrue()
        ->and($pieceOf($deleted))->toMatchArray(['not_applied' => 'Already finished', 'reference' => null])
        ->and($pieceOf($first))->toMatchArray(['minutes' => 60, 'quantity' => 20])
        ->and($pieceOf($first)['task_ids'])->toEqualCanonicalizing([$first->id, $second->id]);

    $plan->update(['date' => $today, 'approved_at' => now()->subHours(2)]);
    $work = function (\App\Models\Production\JobOrderItemTask $task, int $quantity) use ($worker) {
        $session = StartManufactureTaskSession::make()->action($worker, $task->refresh());
        $session->update(['started_at' => now()->subHour()]);

        return CloseManufactureTaskSession::make()->action($session->refresh(), ['quantity_made' => $quantity]);
    };
    expect($work($first, 20)->shares()->count())->toBe(2);
    $work($short, 4);
    $short->refresh()->update(['state' => JobOrderItemTaskStateEnum::DONE]);

    $results = \App\Actions\Production\ManufactureDayPlan\GetDayPlanResults::run($plan->refresh());
    $row     = collect($results['artisans'])->firstWhere('id', $employee->id);
    $lineOf  = fn (?string $reference) => collect($row['lines'])->firstWhere('reference', $reference);
    expect($row['actual_minutes'])->toBe(120)
        ->and(collect($row['lines'])->sum('actual_minutes'))->toBe(120)
        ->and($lineOf($pieceOf($first)['reference']))->toMatchArray(['status' => 'done', 'made' => 20.0, 'actual_minutes' => 60, 'expected_minutes' => 60])
        ->and($lineOf($short->jobOrder->reference))->toMatchArray(['status' => 'part', 'made' => 4.0, 'is_finished' => true])
        ->and($lineOf(null))->toMatchArray(['status' => 'not_applied', 'not_applied' => 'Already finished']);
});

test('HELP-5028 a started development step stays with who has it at its product step pace so far, and a step too long for one day can be shared', function () {
    $suffix = rand(1000, 9999);
    $today  = \App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::today($this->production);
    $date   = \Illuminate\Support\Carbon::parse($today)->addDays(3)->toDateString();
    \App\Models\HumanResources\Holiday::where('organisation_id', $this->organisation->id)->delete();
    \App\Models\Production\JobOrder::where('production_id', $this->production->id)->whereIn('state', JobOrderStateEnum::open())->update(['planned_for' => \Illuminate\Support\Carbon::parse($today)->addYear()->toDateString()]);

    $session = fn (Employee $employee, ?JobOrderItemTask $task, float $hours, float $quantity, string $activity = 'production') => ManufactureTaskSession::create([
        'group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'production_id' => $this->production->id,
        'job_order_item_task_id' => $task?->id, 'manufacture_task_id' => $task?->manufacture_task_id, 'user_id' => $this->guest->getUser()->id, 'employee_id' => $employee->id,
        'state' => ManufactureTaskSessionStateEnum::CLOSED, 'activity_type' => $activity,
        'started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addMinutes((int) ($hours * 60)), 'hours' => $hours, 'quantity_made' => $quantity,
    ]);
    [$aaa, $bbb, $ccc] = collect(['Aaa', 'Bbb', 'Ccc'])->map(function (string $name) use ($session) {
        $employee = dayPlanOperator($this->organisation);
        $employee->update(['contact_name' => $name]);
        $schedule = \App\Models\HumanResources\WorkSchedule::create([
            'schedulable_type' => 'Employee', 'schedulable_id' => $employee->id, 'name' => 'Working hours', 'type' => 'default', 'is_active' => true, 'timezone_id' => $this->organisation->timezone_id,
        ]);
        foreach (range(1, 7) as $day) {
            $schedule->days()->create(['day_of_week' => $day, 'is_working_day' => true, 'start_time' => '08:00', 'end_time' => '16:00', 'unpaid_break_minutes' => 0]);
        }
        $session($employee, null, 0.5, 0, 'preparation');

        return $employee;
    })->all();
    $making  = stepTestManufactureTask($this->production, 'SHM'.$suffix, 'Making');
    $packing = stepTestManufactureTask($this->production, 'SHP'.$suffix, 'Packing');
    foreach ([$making, $packing] as $task) {
        $task->artisans()->attach([$aaa->id => ['position' => 1], $bbb->id => ['position' => 2], $ccc->id => ['position' => 3]]);
    }

    $artefactOf = function (string $code, array $rates, bool $inDevelopment = false) use ($making, $packing) {
        $artefact = StoreArtefact::make()->action($this->production, ['code' => $code, 'name' => $code, 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
        $artefact->manufactureTasks()->sync(collect([$making, $packing])->take(count($rates))->values()->mapWithKeys(fn ($task, $index) => [$task->id => ['position' => $index + 1, 'units_per_artefact' => 1, 'standard_rate' => $rates[$index]]])->all());
        $artefact->update(['is_in_development' => $inDevelopment]);

        return $artefact;
    };
    $lineOf = fn (Artefact $artefact, int $quantity) => StoreJobOrderItem::make()->action(StoreJobOrder::make()->action($this->production, []), ['artefact_id' => $artefact->id, 'quantity' => $quantity]);

    $developing = $artefactOf('SHD'.$suffix, [null], true);
    $workedOn   = $lineOf($developing, 300)->tasks()->first();
    $workedOn->update(['state' => JobOrderItemTaskStateEnum::IN_PROGRESS, 'quantity_made' => 60]);
    $session($bbb, $workedOn, 2, 60, 'development');
    $justStarted = $lineOf($developing, 30)->tasks()->first();
    $justStarted->update(['state' => JobOrderItemTaskStateEnum::IN_PROGRESS, 'employee_id' => $aaa->id]);
    $notStarted = $lineOf($developing, 30)->tasks()->first();
    $bigLine    = $lineOf($artefactOf('SHB'.$suffix, [60]), 600);
    $big        = $bigLine->tasks()->first();

    $propose = fn () => \App\Actions\Production\ManufactureDayPlan\ProposeManufactureDayPlan::make()->action($this->production->refresh(), $date, $this->guest->getUser());
    $plan    = $propose();
    $rowOf   = fn (JobOrderItemTask $task) => $plan->steps()->where('job_order_item_task_id', $task->id)->first();
    $boardOf = fn () => collect(\App\Actions\Production\ManufactureDayPlan\UI\ShowManufactureDayPlan::make()->getBoard($this->production, $date, $plan)['steps']);

    expect($rowOf($workedOn)->only(['employee_id', 'minutes', 'planned_minutes', 'unplaced_reason']))->toBe(['employee_id' => $bbb->id, 'minutes' => 480, 'planned_minutes' => 450, 'unplaced_reason' => null])
        ->and($rowOf($workedOn)->minutes_source->value)->toBe('so_far')
        ->and($rowOf($justStarted)->only(['employee_id', 'minutes', 'planned_minutes']))->toBe(['employee_id' => $aaa->id, 'minutes' => 60, 'planned_minutes' => 60])
        ->and($rowOf($notStarted)->unplaced_reason->value)->toBe('development')
        ->and($rowOf($big)->only(['employee_id', 'minutes', 'planned_minutes']))->toBe(['employee_id' => $ccc->id, 'minutes' => 600, 'planned_minutes' => 450])
        ->and($boardOf()->firstWhere('id', $rowOf($big)->id)['share_with'])->toBe([['employee_id' => $aaa->id, 'name' => 'Aaa', 'quantity' => 150.0, 'line_quantity' => 150, 'minutes' => 150]])
        ->and($boardOf()->firstWhere('id', $rowOf($workedOn)->id)['share_with'])->toBe([])
        ->and(fn () => \App\Actions\Production\ManufactureDayPlan\ShareManufactureDayPlanStep::make()->action($rowOf($big), $bbb->id))->toThrow(ValidationException::class);

    $plan  = \App\Actions\Production\ManufactureDayPlan\ShareManufactureDayPlanStep::make()->action($rowOf($big), $aaa->id, $this->guest->getUser());
    $part  = JobOrderItem::where('split_from_id', $bigLine->id)->sole();
    $their = $part->tasks()->sole();
    expect($bigLine->refresh()->quantity)->toBe(450)
        ->and($part->only(['quantity', 'employee_id']))->toBe(['quantity' => 150, 'employee_id' => $aaa->id])
        ->and($rowOf($big)->only(['employee_id', 'minutes', 'planned_minutes', 'is_locked']))->toBe(['employee_id' => $ccc->id, 'minutes' => 450, 'planned_minutes' => 450, 'is_locked' => true])
        ->and($rowOf($their)->only(['employee_id', 'minutes', 'is_locked', 'unplaced_reason']))->toBe(['employee_id' => $aaa->id, 'minutes' => 150, 'is_locked' => true, 'unplaced_reason' => null])
        ->and(fn () => \App\Actions\Production\ManufactureDayPlan\ShareManufactureDayPlanStep::make()->action($rowOf($big), $bbb->id))->toThrow(ValidationException::class);

    JobOrderItemTask::whereIn('id', [$workedOn->id, $justStarted->id, $notStarted->id, $big->id, $their->id])->update(['state' => JobOrderItemTaskStateEnum::DONE]);
    $made = $lineOf($artefactOf('SHT'.$suffix, [60, 60]), 600);
    [$madeStep, $packStep] = $made->tasks()->orderBy('position')->get()->all();
    $session($ccc, $madeStep, 10, 600);
    \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($madeStep);
    $plan = $propose();
    expect($madeStep->refresh()->state)->toBe(JobOrderItemTaskStateEnum::DONE)
        ->and($rowOf($packStep)->only(['employee_id', 'minutes', 'planned_minutes']))->toBe(['employee_id' => $aaa->id, 'minutes' => 600, 'planned_minutes' => 450])
        ->and(collect($boardOf()->firstWhere('id', $rowOf($packStep)->id)['share_with'])->pluck('employee_id')->all())->toBe([$bbb->id, $ccc->id]);

    $plan     = \App\Actions\Production\ManufactureDayPlan\ShareManufactureDayPlanStep::make()->action($rowOf($packStep), $bbb->id, $this->guest->getUser());
    $madePart = JobOrderItem::where('split_from_id', $made->id)->sole();
    [$partMaking, $partPacking] = $madePart->tasks()->orderBy('position')->get()->all();
    expect($made->refresh()->quantity)->toBe(450)
        ->and($madeStep->refresh()->only(['quantity_required', 'quantity_made', 'state']))->toBe(['quantity_required' => '600.000', 'quantity_made' => '600.000', 'state' => JobOrderItemTaskStateEnum::DONE])
        ->and($partMaking->only(['quantity_required', 'state']))->toBe(['quantity_required' => '0.000', 'state' => JobOrderItemTaskStateEnum::DONE])
        ->and($partPacking->only(['quantity_required', 'state']))->toBe(['quantity_required' => '150.000', 'state' => JobOrderItemTaskStateEnum::TODO])
        ->and($madePart->employee_id)->toBe($bbb->id)
        ->and($rowOf($partPacking)->only(['employee_id', 'minutes', 'unplaced_reason']))->toBe(['employee_id' => $bbb->id, 'minutes' => 150, 'unplaced_reason' => null])
        ->and($rowOf($packStep)->only(['employee_id', 'minutes', 'planned_minutes']))->toBe(['employee_id' => $aaa->id, 'minutes' => 450, 'planned_minutes' => 450]);

    $packStep->update(['state' => JobOrderItemTaskStateEnum::IN_PROGRESS]);
    $session($aaa, $packStep, 1, 200);
    \App\Actions\Production\JobOrderItemTask\CalculateJobOrderItemTaskQuantities::run($packStep);
    expect(fn () => SplitJobOrderItem::make()->action($made->refresh(), [
        ['id' => $made->id, 'employee_id' => $aaa->id, 'quantity' => 300],
        ['id' => $madePart->id, 'employee_id' => $bbb->id, 'quantity' => 300],
    ]))->toThrow(ValidationException::class);
});

test('the floor reads the orders of all bottles to fill at once and shows the same as one by one', function () {
    [, , $shop] = createShop();
    createWarehouse();
    [, $product] = createProduct($shop);
    $customer    = createCustomer($shop);
    $orgStock    = $product->orgStocks()->first();

    $filling  = stepTestManufactureTask($this->production, 'FL'.uniqid(), 'Filling to order');
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FF'.uniqid(), 'name' => 'Fill 10ml']);
    $artefact->manufactureTasks()->sync([$filling->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $fillLine = function (int $daysWaiting) use ($customer, $product, $orgStock) {
        $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
            'reference'        => 'FLOOR-'.uniqid(),
            'date'             => date('Y-m-d'),
            'customer_id'      => $customer->id,
            'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
            'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        ]);
        $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 3]));
        $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED, 'submitted_at' => now()->subDays($daysWaiting)]);

        return \App\Models\Procurement\PartnerShoppingListItem::create([
            'group_id'        => $orgStock->group_id,
            'organisation_id' => $orgStock->organisation_id,
            'stock_id'        => $orgStock->stock_id,
            'org_stock_id'    => $orgStock->id,
            'quantity'        => 3,
            'transaction_id'  => $transaction->id,
        ]);
    };
    $jobFor = function (?array $fill) use ($artefact) {
        $jobOrder = StoreJobOrder::make()->action($this->production, []);
        $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 3]);
        if ($fill) {
            $item->update(['data' => array_merge($item->data ?? [], ['fill' => $fill])]);
        }
        ConfirmJobOrder::make()->action($jobOrder);

        return $item->refresh();
    };
    $fillOf = fn (mixed $lineId, string $order = 'KEPT-REF') => ['to_produce_id' => $lineId, 'oil' => 'OIL-1', 'oil_name' => 'Lavender', 'order' => $order];

    $isOrderQuery = fn (string $sql) => (bool) preg_match('/from "(partner_shopping_list_items|transactions|orders|shops|customers)" where "/', $sql);
    $floor        = function () use ($isOrderQuery) {
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $props = get(route('grp.org.productions.show.floor', [$this->organisation->slug, $this->production->slug]))->viewData('page')['props'];
        $reads = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query')->filter($isOrderQuery)->count();
        \Illuminate\Support\Facades\DB::disableQueryLog();

        return [$props, $reads];
    };
    $cardOf = fn (array $props, JobOrderItem $item) => collect($props['tasks'])->firstWhere('id', $item->tasks()->first()->id);

    $normal                  = $jobFor(null);
    $floor();
    [, $readsWithoutFills]   = $floor();
    $firstLine               = $fillLine(4);
    $first                   = $jobFor($fillOf($firstLine->id));
    [, $readsWithOneFill]    = $floor();
    $second                  = $jobFor($fillOf($fillLine(2)->id));
    $sameLine                = $jobFor($fillOf($firstLine->id));
    [, $readsWithThreeFills] = $floor();

    $deletedLine = $fillLine(3);
    $deletedLine->delete();
    $deletedTransaction = $fillLine(3);
    $deletedTransaction->transaction->delete();
    $deletedOrder = $fillLine(3);
    $deletedOrder->transaction->order->delete();
    $withoutOrder = [
        $jobFor($fillOf($deletedLine->id)),
        $jobFor($fillOf($deletedTransaction->id)),
        $jobFor($fillOf($deletedOrder->id)),
        $jobFor($fillOf((int) \App\Models\Procurement\PartnerShoppingListItem::withTrashed()->max('id') + 1000)),
        $jobFor($fillOf(null)),
    ];

    [$props, $reads] = $floor();
    $labelOf         = function (JobOrderItem $item) {
        $row = \Illuminate\Support\Facades\DB::table('partner_shopping_list_items')
            ->join('transactions', 'transactions.id', '=', 'partner_shopping_list_items.transaction_id')
            ->join('orders', 'orders.id', '=', 'transactions.order_id')
            ->join('shops', 'shops.id', '=', 'orders.shop_id')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->where('partner_shopping_list_items.id', $item->data['fill']['to_produce_id'])
            ->first(['orders.reference', 'shops.name as shop', 'customers.name as customer']);

        return "Fill 10ml – OIL-1 Lavender, $row->reference $row->shop · $row->customer";
    };

    expect($readsWithOneFill - $readsWithoutFills)->toBe(5)
        ->and($readsWithThreeFills)->toBe($readsWithOneFill)
        ->and($reads)->toBe($readsWithOneFill)
        ->and($cardOf($props, $normal)['artefact_name'])->toBe('Fill 10ml')
        ->and($cardOf($props, $normal)['order_waiting_days'])->toBeNull();
    foreach ([[$first, 4], [$second, 2], [$sameLine, 4]] as [$item, $days]) {
        expect($cardOf($props, $item)['artefact_name'])->toBe($labelOf($item))->toBe($item->displayName())
            ->and($cardOf($props, $item)['order_waiting_days'])->toBe($days);
    }
    foreach ($withoutOrder as $item) {
        expect($cardOf($props, $item)['artefact_name'])->toBe('Fill 10ml – OIL-1 Lavender, order KEPT-REF')->toBe($item->displayName())
            ->and($cardOf($props, $item)['order_waiting_days'])->toBeNull();
    }

    foreach ([$first, $second, $withoutOrder[0]] as $item) {
        CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first()), ['quantity_made' => 1]);
    }
    [$props] = $floor();
    foreach ([$first, $second, $withoutOrder[0]] as $item) {
        expect(collect($props['finished_today'])->firstWhere('job_order_reference', $item->jobOrder->reference)['artefact_name'])->toBe($item->displayName());
    }
});
