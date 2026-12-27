<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 25 Nov 2024 11:48:10 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Production\Artefact\StoreArtefact;
use App\Actions\Production\Artefact\SetArtefactsBatchSize;
use App\Actions\Production\Artisan\AttachArtisan;
use App\Actions\Production\PartnerShippingList\GetMixesToPrepare;
use App\Actions\Production\PartnerShippingList\GetMixJobOrders;
use App\Actions\Production\Artefact\SetArtefactAsMix;
use App\Actions\Production\JobOrderItem\GetJobOrderItemMissingMixes;
use App\Actions\Production\PartnerShippingList\StoreJobOrdersForMixes;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Models\HumanResources\Employee;
use App\Actions\Production\JobOrder\ConfirmJobOrder;
use App\Actions\Production\JobOrder\StoreJobOrder;
use App\Actions\Production\ManufactureTask\StoreManufactureTask;
use App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep;
use App\Models\Production\ArtefactManufactureTask;
use App\Actions\Production\JobOrderItem\StoreJobOrderItem;
use App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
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
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\JobOrderItem;
use App\Models\Production\ManufactureTask;
use App\Models\Production\Production;
use App\Models\Production\RawMaterial;
use Config;
use Illuminate\Validation\ValidationException;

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

test('create job order from gate shortfall', function () {
    $organisation = $this->production->organisation;

    $orgStock = \App\Models\Inventory\OrgStock::where('organisation_id', $organisation->id)->first();
    if (!$orgStock) {
        $stocks   = createStocks($organisation->group);
        $orgStock = createOrgStocks($organisation, $stocks)[0];
    }
    $this->artefact->update(['org_stock_id' => $orgStock->id]);

    $result = \App\Actions\Dispatching\FulfilmentGate\StoreJobOrderFromShortfall::make()->action(
        $organisation,
        [
            ['org_stock_id' => $orgStock->id, 'quantity' => 7.3],
            ['org_stock_id' => -1, 'quantity' => 5],
        ]
    );

    expect($result['job_order'])->toBeInstanceOf(\App\Models\Production\JobOrder::class)
        ->and($result['job_order']->jobOrderItems()->count())->toBe(1)
        ->and($result['job_order']->jobOrderItems()->first()->artefact_id)->toBe($this->artefact->id)
        ->and((int) $result['job_order']->jobOrderItems()->first()->quantity)->toBe(8)
        ->and($result['skipped'])->toHaveCount(1);
});

test('artefact can be marked as mix and back', function () {
    $rawMaterial = SetArtefactAsMix::make()->action($this->artefact, true);
    expect($rawMaterial)->not->toBeNull()
        ->and($rawMaterial->artefact_id)->toBe($this->artefact->id)
        ->and($rawMaterial->type)->toBe(RawMaterialTypeEnum::INTERMEDIATE)
        ->and(SetArtefactAsMix::make()->action($this->artefact, true)->id)->toBe($rawMaterial->id);

    expect(SetArtefactAsMix::make()->action($this->artefact, false))->toBeNull()
        ->and($rawMaterial->fresh()->artefact_id)->toBeNull();
});

test('mixes to prepare are derived from open job orders and become job orders', function () {
    $mixArtefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'MIX-BASE', 'name' => 'Bath bomb base mix']);
    $mix         = UpdateRawMaterial::make()->action($this->rawMaterial, ['artefact_id' => $mixArtefact->id, 'quantity_on_location' => 2]);
    $mix->update(['org_stock_id' => null]);

    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $step = ArtefactManufactureTask::where('artefact_id', $this->artefact->id)->where('manufacture_task_id', $this->manufactureTask->id)->first();
    $step->rawMaterials()->delete();
    AttachRawMaterialToRecipeStep::make()->action($step, ['raw_material_id' => $mix->id, 'quantity_per_unit' => 0.5]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);

    $openQuantity = JobOrderItem::where('artefact_id', $this->artefact->id)
        ->whereHas('jobOrder', fn ($query) => $query->whereIn('state', [JobOrderStateEnum::IN_PROCESS, JobOrderStateEnum::SUBMITTED, JobOrderStateEnum::CONFIRMED]))
        ->sum('quantity');
    $expectedNeeded = round($openQuantity * 0.5, 3);

    $mixes = collect(GetMixesToPrepare::run($this->production))->keyBy('code');
    expect($mixes->get('MIX-BASE'))->not->toBeNull()
        ->and($mixes->get('MIX-BASE')['needed'])->toBe($expectedNeeded)
        ->and($mixes->get('MIX-BASE')['on_hand'])->toBe(2.0)
        ->and($mixes->get('MIX-BASE')['shortfall'])->toBe(round($expectedNeeded - 2, 3))
        ->and($mixes->get('MIX-BASE')['needed_for'])->toBe([$this->artefact->code]);

    $shortfall = $mixes->get('MIX-BASE')['shortfall'];
    $created   = StoreJobOrdersForMixes::make()->action($this->production, [['artefact_id' => $mixArtefact->id, 'quantity' => $shortfall]]);
    expect($created)->toHaveCount(1)
        ->and($created[0]->jobOrderItems()->first()->artefact_id)->toBe($mixArtefact->id)
        ->and($created[0]->jobOrderItems()->first()->quantity)->toBe((int) ceil($shortfall))
        ->and($created[0]->jobOrderItems()->first()->data['batch_code'])->toBe($created[0]->reference.'-'.$mixArtefact->code)
        ->and($created[0]->jobOrderItems()->first()->data['expiry_date'])->toBeNull();

    $mixes = collect(GetMixesToPrepare::run($this->production))->keyBy('code');
    expect($mixes->get('MIX-BASE')['in_progress'])->toBe((float) ceil($shortfall))
        ->and($mixes->get('MIX-BASE')['shortfall'])->toBe(0.0);

    $mixJobOrders = GetMixJobOrders::run($this->production);
    expect($mixJobOrders)->toHaveCount(1)
        ->and($mixJobOrders[0]['code'])->toBe('MIX-BASE')
        ->and($mixJobOrders[0]['job_order_id'])->toBe($created[0]->id)
        ->and($mixJobOrders[0]['job_order_state'])->toBe('in_process')
        ->and($mixJobOrders[0]['quantity'])->toBe((float) ceil($shortfall));

    $missing = GetJobOrderItemMissingMixes::run($jobOrder->jobOrderItems()->first());
    expect($missing)->toHaveCount(1)
        ->and($missing[0]['code'])->toBe('MIX-BASE')
        ->and($missing[0]['needed'])->toBe(5.0)
        ->and($missing[0]['on_hand'])->toBe(2.0);
    $lines = $jobOrder->jobOrderItems()->get()->push($created[0]->jobOrderItems()->first());
    expect(GetJobOrderItemMissingMixes::make()->forJobOrderItems($lines))->toBe($lines->mapWithKeys(fn (JobOrderItem $line) => [$line->id => GetJobOrderItemMissingMixes::run($line)])->all());

    $mix->update(['quantity_on_location' => 50]);
    expect(GetJobOrderItemMissingMixes::run($jobOrder->jobOrderItems()->first()))->toBe([]);
});

test('assigning a line to an artisan refreshes the manufacture floor tablets', function () {
    $modelData                    = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
    $modelData['worker_number']   = 'W'.rand(1000, 9999);
    $modelData['alias']           = 'Alias '.rand(1000, 9999);
    $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
    $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
    $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
    $artisan                      = StoreEmployee::make()->action($this->organisation, $modelData);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $line     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 100]);

    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastManufactureFloorChanged::class]);

    actingAs($this->guest->getUser());
    patch(route('grp.models.job-order-item.split', ['jobOrderItem' => $line->id]), ['assignments' => [
        ['id' => $line->id, 'employee_id' => $artisan->id, 'quantity' => 100],
    ]])->assertSessionHasNoErrors();

    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BroadcastManufactureFloorChanged::class, fn ($event) => $event->productionId == $this->production->id);
});

test('a transaction whose commit fails does not stop the next one telling the floor', function () {
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    $task = \App\Models\Production\JobOrderItemTask::where('job_order_id', $jobOrder->id)->firstOrFail();

    \Illuminate\Support\Facades\DB::statement('create temporary table if not exists failing_commit (id int, constraint failing_commit_unique unique (id) deferrable initially deferred)');
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastManufactureFloorChanged::class]);

    expect(fn () => \Illuminate\Support\Facades\DB::transaction(function () use ($task) {
        $task->forceFill(['updated_at' => now()->addSecond()])->save();
        \Illuminate\Support\Facades\DB::insert('insert into failing_commit (id) values (1), (1)');
    }))->toThrow(\PDOException::class);
    \Illuminate\Support\Facades\Event::assertNotDispatched(\App\Events\BroadcastManufactureFloorChanged::class);
    expect(\Illuminate\Support\Facades\DB::transactionLevel())->toBe(0);

    \Illuminate\Support\Facades\DB::transaction(fn () => $task->forceFill(['updated_at' => now()->addSeconds(2)])->save());
    expect(\Illuminate\Support\Facades\Event::dispatched(\App\Events\BroadcastManufactureFloorChanged::class)->count())->toBeGreaterThanOrEqual(1);

    \Illuminate\Support\Facades\DB::statement('drop table if exists failing_commit');
});

test('many task saves in one transaction tell the floor once, after the commit, and a rolled back one tells nobody', function () {
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 20]);
    $tasks = \App\Models\Production\JobOrderItemTask::where('job_order_id', $jobOrder->id)->get();
    expect($tasks->count())->toBeGreaterThan(1);

    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastManufactureFloorChanged::class]);
    $touchAll = fn () => $tasks->each(fn ($task) => $task->forceFill(['updated_at' => now()->addSecond()])->save());

    \Illuminate\Support\Facades\DB::transaction(function () use ($touchAll) {
        $touchAll();
        \Illuminate\Support\Facades\Event::assertNotDispatched(\App\Events\BroadcastManufactureFloorChanged::class);
    });
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastManufactureFloorChanged::class, 1);

    try {
        \Illuminate\Support\Facades\DB::transaction(function () use ($touchAll) {
            $touchAll();
            throw new \RuntimeException('rolled back');
        });
    } catch (\RuntimeException) {
    }
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastManufactureFloorChanged::class, 1);

    $touchAll();
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastManufactureFloorChanged::class, 1 + $tasks->count());
});

test('to produce board lists each artisan and their share of a split job order', function () {
    $stocks   = createStocks($this->group);
    $orgStock = createOrgStocks($this->organisation, [$stocks[0]])[0];
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStock->id)->update(['org_stock_id' => null]);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'SPLIT-01', 'name' => 'Shared between artisans']);
    $artefact->update(['org_stock_id' => $orgStock->id]);
    $packedIn = $orgStock->packed_in;
    $orgStock->update(['packed_in' => 100]);

    [$artisanA, $artisanB] = collect(range(1, 2))->map(function () {
        $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;

        return StoreEmployee::make()->action($this->organisation, $modelData);
    })->all();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $line     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 1000]);

    actingAs($this->guest->getUser());
    patch(route('grp.models.job-order-item.split', ['jobOrderItem' => $line->id]), ['assignments' => [
        ['id' => $line->id, 'employee_id' => $artisanA->id, 'quantity' => 650],
        ['employee_id' => $artisanB->id, 'quantity' => 350],
    ]])->assertSessionHasErrors('assignments');

    patch(route('grp.models.job-order-item.split', ['jobOrderItem' => $line->id]), ['assignments' => [
        ['id' => $line->id, 'employee_id' => $artisanA->id, 'quantity' => 600],
        ['employee_id' => $artisanB->id, 'quantity' => 400],
    ]])->assertSessionHasNoErrors();
    $orgStock->update(['packed_in' => $packedIn]);

    $boardLine = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $orgStock->stock_id,
        'org_stock_id'    => $orgStock->id,
        'quantity'        => 5,
        'job_order_id'    => $jobOrder->id,
    ]);

    $card = collect(get(route('grp.org.productions.show.to_produce.index', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()->viewData('page')['props']['groups'])
        ->flatMap(fn ($lane) => $lane['items'])
        ->first(fn ($item) => data_get($item, 'job_order_id') === $jobOrder->id);

    expect(collect(data_get($card, 'job_order_sub_jobs'))->map(fn ($subJob) => [$subJob['reference'], $subJob['artisan'], $subJob['quantity']])->all())->toBe([
        [$jobOrder->reference.'-A', $artisanA->contact_name, 600.0],
        [$jobOrder->reference.'-B', $artisanB->contact_name, 400.0],
    ]);

    $boardLine->forceDelete();
    $artefact->update(['org_stock_id' => null]);
});

test('to produce board shows the artisan and name of the step a job order is on', function () {
    $stock    = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
    $orgStock = createOrgStocks($this->organisation, [$stock])[0];
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'STEP-'.rand(1000, 9999), 'name' => 'Made in two steps']);
    $artefact->update(['org_stock_id' => $orgStock->id]);
    $secondStep = stepTestManufactureTask($this->production);
    $artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
        $secondStep->id            => ['position' => 2, 'units_per_artefact' => 1],
    ]);

    [$maker, $packer] = collect(range(1, 2))->map(function () {
        $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;

        return StoreEmployee::make()->action($this->organisation, $modelData);
    })->all();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $jobOrder->update(['employee_id' => $maker->id]);
    $line = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 5]);

    actingAs($this->guest->getUser());
    patch(route('grp.models.job-order-item.split', ['jobOrderItem' => $line->id]), ['assignments' => [
        ['id' => $line->id, 'employee_id' => $maker->id, 'quantity' => 3],
        ['employee_id' => $packer->id, 'quantity' => 2],
    ]])->assertSessionHasNoErrors();
    ConfirmJobOrder::make()->action($jobOrder);

    $boardLine = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $orgStock->stock_id,
        'org_stock_id'    => $orgStock->id,
        'quantity'        => 5,
        'job_order_id'    => $jobOrder->id,
    ]);

    $card = function () use ($jobOrder) {
        foreach (get(route('grp.org.productions.show.to_produce.index', [$this->organisation->slug, $this->production->slug]))->assertOk()->viewData('page')['props']['groups'] as $lane) {
            foreach ($lane['items'] as $item) {
                if (data_get($item, 'job_order_id') === $jobOrder->id) {
                    return [$lane['label'], data_get($item, 'current_steps')];
                }
            }
        }

        return null;
    };
    $firstStep = $this->manufactureTask->name;
    $everyone  = collect([$maker->contact_name, $packer->contact_name])->sort()->values()->all();

    expect($card())->toBe(['Assigned', [['name' => $firstStep, 'artisans' => $everyone]]]);

    $firstTask = $line->tasks()->orderBy('position')->first();
    $session   = StartManufactureTaskSession::make()->action($this->guest->getUser(), $firstTask);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => $firstTask->quantity_required]);
    expect($card())->toBe(['Producing', [
        ['name' => $firstStep, 'artisans' => [$packer->contact_name]],
        ['name' => $secondStep->name, 'artisans' => [$maker->contact_name]],
    ]]);

    $line->refresh()->update(['employee_id' => null]);
    $jobOrder->update(['employee_id' => null]);
    expect($card())->toBe(['Producing', [
        ['name' => $firstStep, 'artisans' => [$packer->contact_name]],
        ['name' => $secondStep->name, 'artisans' => [null]],
    ]]);

    $boardLine->forceDelete();
    $taskIds = \App\Models\Production\JobOrderItemTask::where('job_order_id', $jobOrder->id)->pluck('id');
    \App\Models\Production\ManufactureTaskSession::whereIn('job_order_item_task_id', $taskIds)->delete();
    \App\Models\Production\JobOrderItemTask::whereIn('id', $taskIds)->delete();
    $jobOrder->jobOrderItems()->forceDelete();
    $jobOrder->forceDelete();
    $artefact->update(['org_stock_id' => null]);
});

test('to produce queue only shows lines with an artefact in this factory', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0], $stocks[1]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->whereIn('org_stock_id', [$orgStocks[0]->id, $orgStocks[1]->id])
        ->update(['org_stock_id' => null]);

    $made = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'GATE-01', 'name' => 'Made here']);
    $made->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_in_locations' => 0]);
    $orgStocks[1]->update(['quantity_in_locations' => 0]);

    foreach ($orgStocks as $orgStock) {
        \App\Models\Procurement\PartnerShoppingListItem::create([
            'group_id'        => $this->group->id,
            'organisation_id' => $this->organisation->id,
            'stock_id'        => $orgStock->stock_id,
            'org_stock_id'    => $orgStock->id,
            'quantity'        => 5,
        ]);
    }

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];

    $board = get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props'];
    $lanes = collect($board['groups'])->mapWithKeys(fn ($lane) => [$lane['label'] => collect($lane['items'])->pluck('stock_code')->all()]);
    expect($lanes)->not->toHaveKey('Pre-pick')
        ->and($lanes['Backlog'])->toBe([$stocks[0]->code]);

    $otherProduction = StoreProduction::make()->action($this->organisation, ['code' => 'GATEF2', 'name' => 'Other factory']);
    $elsewhere = StoreArtefact::make()->action($otherProduction, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'GATE-02', 'name' => 'Made in the other factory']);
    $elsewhere->update(['org_stock_id' => $orgStocks[1]->id]);

    $lanes = collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])
        ->mapWithKeys(fn ($lane) => [$lane['label'] => collect($lane['items'])->pluck('stock_code')->all()]);
    expect($lanes['Backlog'])->toBe([$stocks[0]->code]);

    $covered = \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->first();
    $orgStocks[0]->update(['quantity_available' => 500, 'quantity_in_locations' => 500]);
    $covered->update(['preparing_at' => now()]);
    $lanes = collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])
        ->mapWithKeys(fn ($lane) => [$lane['label'] => collect($lane['items'])->pluck('stock_code')->all()]);
    expect($lanes['Preparing'])->toBe([$stocks[0]->code]);

    $covered->update(['preparing_at' => null]);

    \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()
        ->action($this->production, [$covered->id]);
    $lanes = collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])
        ->mapWithKeys(fn ($lane) => [$lane['label'] => collect($lane['items'])->pluck('stock_code')->all()]);
    expect($lanes['Assigned'])->toBe([$stocks[0]->code]);

    $jobOrder = \App\Models\Production\JobOrder::find($covered->refresh()->job_order_id);
    $jobOrderItem = $jobOrder->jobOrderItems()->where('artefact_id', $made->id)->first();
    $task = $jobOrderItem->tasks()->first();
    ConfirmJobOrder::make()->action($jobOrder);
    $laneOf = fn () => collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])
        ->mapWithKeys(fn ($lane) => [$lane['label'] => collect($lane['items'])->pluck('stock_code')->all()]);
    expect($laneOf()['Assigned'])->toBe([$stocks[0]->code])
        ->and($laneOf()['Producing'])->toBe([]);

    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $task);
    expect($laneOf()['Producing'])->toBe([$stocks[0]->code])
        ->and($laneOf()['Assigned'])->toBe([]);

    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => $task->quantity_required]);
    expect($laneOf()['Done'])->toBe([$stocks[0]->code])
        ->and($laneOf()['Producing'])->toBe([]);

    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-BRD', 'name' => 'Board warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-BRD', 'name' => 'Board area']);
    $location  = \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => 'L-BRD', 'name' => 'Board loc'] + \App\Models\Inventory\Location::factory()->definition());
    actingAs($this->guest->getUser()->fresh());
    $hubProps  = fn (array $query = []) => get(route('grp.org.warehouses.show.incoming.production_output.index', [$this->organisation->slug, $warehouse->slug, ...$query]))
        ->assertOk()->viewData('page')['props'];
    $hubRows   = fn () => collect($hubProps()['production_output']['data']);
    $hubOutput = fn () => $hubRows()->pluck('job_order_reference')->all();
    $waiting   = $hubRows()->flatMap(fn ($row) => collect($row['destinations'])->pluck('type')->unique())->countBy();
    $incoming  = get(route('grp.org.warehouses.show.incoming.backlog', [$this->organisation->slug, $warehouse->slug]))->assertOk()->viewData('page')['props']['dashboard'];
    expect($hubOutput())->toContain($jobOrder->reference)
        ->and($incoming['dimension']['items'][0])->toMatchArray(['key' => 'production', 'highlight' => true, 'icon' => 'fal fa-industry'])
        ->and(collect($incoming['dimension']['items'])->contains('key', 'pallet_deliveries'))->toBe($this->organisation->fulfilments()->exists())
        ->and($incoming['data']['production']['arriving']['series'])->toHaveCount(3)
        ->and($incoming['data']['production']['booked_in']['route_target']['parameters']['filter[state]'] ?? 'received')->toBe('received')
        ->and($incoming['data']['production']['received']['total']['value'])->toBe(($waiting['stock'] ?? 0) + ($waiting['partner'] ?? 0))
        ->and($incoming['row_totals']['production']['value'])->toBe($incoming['data']['production']['arriving']['value'] + ($waiting['stock'] ?? 0) + ($waiting['partner'] ?? 0) + $incoming['data']['production']['booked_in']['value'])
        ->and($incoming['data']['production']['arriving']['value'])->toBe(array_sum(array_column($incoming['data']['production']['arriving']['series'], 'value')))
        ->and(\App\Models\Production\JobOrder::where('organisation_id', $this->organisation->id)->where('state', 'confirmed')->whereNotIn('id', $hubRows()->pluck('job_order_id'))->count())->toBe($incoming['data']['production']['arriving']['series'][2]['value'])
        ->and($incoming['data']['production']['received']['value'])->toBe($waiting['stock'] ?? 0)
        ->and($incoming['data']['production']['received']['route_target']['parameters']['destination'])->toBe('stock')
        ->and($incoming['data']['production']['received']['suffix']['value'])->toBe($waiting['partner'] ?? 0)
        ->and(collect($hubProps(['destination' => 'stock'])['production_output']['data'])->flatMap(fn ($row) => $row['destinations'])->pluck('type')->unique()->all())->toBe($waiting['stock'] ?? 0 ? ['stock'] : [])
        ->and($hubProps()['put_away_route']['name'])->toBe('grp.org.warehouses.show.incoming.production_output.put_away')
        ->and(get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $warehouse->slug]))->assertOk()->viewData('page')['props'])->not->toHaveKey('production_output');

    $stockItem        = $hubRows()->firstWhere('job_order_reference', $jobOrder->reference);
    $stockDestination = collect($stockItem['destinations'])->firstWhere('type', 'stock');
    expect($stockItem['job_order_id'])->toBe($jobOrder->id)
        ->and(array_column($stockDestination['locations'], 'code'))->toBe(array_filter([$stockDestination['location_code']]));
    expect(fn () => \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, [$jobOrder->id], [$stockItem['id'] => 'L-BRD']))
        ->toThrow(ValidationException::class, 'is not kept in L-BRD yet');

    \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, [$jobOrder->id], [$stockItem['id'] => 'L-BRD'], true, [$stockItem['id'] => 1]);
    $stillWaiting = collect($hubRows()->firstWhere('id', $stockItem['id'])['destinations'])->firstWhere('type', 'stock');
    expect($stillWaiting['quantity'])->toEqual(round($stockDestination['quantity'] - 1, 3))
        ->and($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED);

    \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, [$jobOrder->id], [$stockItem['id'] => 'l-brd'], true);
    expect(\App\Models\Inventory\LocationOrgStock::where('location_id', $location->id)->exists())->toBeTrue()
        ->and($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::RECEIVED)
        ->and($hubOutput())->not->toContain($jobOrder->reference)
        ->and($laneOf()->flatten()->all())->not->toContain($stocks[0]->code);

    $byArtisan = get(route('grp.org.productions.show.to_produce.by_artisan', $routeParameters))
        ->assertOk()->viewData('page')['props'];
    expect(collect($byArtisan['groups'])->pluck('items')->flatten(1)->pluck('stock_code')->all())->not->toContain($stocks[0]->code);

    $all = get(route('grp.org.productions.show.to_produce.list', $routeParameters))
        ->assertOk()->viewData('page')['props'];
    expect(collect($all['data']['data'])->pluck('stock_code')->intersect([$stocks[0]->code, $stocks[1]->code])->values()->all())
        ->toBe([$stocks[1]->code]);
});

test('a partner line the factory has stock for belongs on pre-pick, not the to produce board', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    $made = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'COVER-01', 'name' => 'Covered by stock']);
    $made->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_in_locations' => 40, 'quantity_available' => 40]);

    $buyer = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            'code' => 'CVR',
            'name' => 'Covered buyer',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    $counts = fn () => \App\Actions\Production\PartnerShippingList\UI\GetProductionQueueCounts::run($this->organisation, $this->production);
    $before = $counts();
    $line   = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'                => $this->group->id,
        'organisation_id'         => $buyer->id,
        'partner_organisation_id' => $this->organisation->id,
        'stock_id'                => $stocks[0]->id,
        'org_stock_id'            => $orgStocks[0]->id,
        'quantity'                => 6,
    ]);

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $backlog = fn () => collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])
        ->firstWhere('label', 'Backlog')['items'];

    expect(collect($backlog())->pluck('id')->all())->not->toContain($line->id)
        ->and($counts()['to_produce'])->toBe($before['to_produce'])
        ->and($counts()['pre_pick'])->toBe($before['pre_pick'] + 1);

    $orgStocks[0]->update(['quantity_in_locations' => 2, 'quantity_available' => 2]);
    expect(collect($backlog())->pluck('id')->all())->not->toContain($line->id);

    $orgStocks[0]->update(['quantity_in_locations' => 0, 'quantity_available' => 0]);
    expect(collect($backlog())->pluck('id')->all())->toContain($line->id)
        ->and($counts()['to_produce'])->toBe($before['to_produce'] + 1);

    $orgStocks[0]->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::DISCONTINUED]);
    expect(collect($backlog())->pluck('id')->all())->not->toContain($line->id)
        ->and($counts()['to_produce'])->toBe($before['to_produce']);

    $orgStocks[0]->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::ACTIVE]);
});

test('pre-pick releases only whole lines the shelf more than covers, and sends the shortfall of the next one to to produce once', function () {
    $stocks    = [\App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]))];
    $orgStocks = createOrgStocks($this->organisation, $stocks);
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'AUTO-01', 'name' => 'Auto released'])->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_in_locations' => 40, 'quantity_available' => 40]);

    $buyer = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            'code' => 'AUT',
            'name' => 'Auto buyer',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    $line = fn (float $quantity, string $createdAt) => \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'                => $this->group->id,
        'organisation_id'         => $buyer->id,
        'partner_organisation_id' => $this->organisation->id,
        'stock_id'                => $stocks[0]->id,
        'org_stock_id'            => $orgStocks[0]->id,
        'quantity'                => $quantity,
        'created_at'              => $createdAt,
    ]);
    $otherStock = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
    $otherOrgStock = createOrgStocks($this->organisation, [$otherStock])[0];
    \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'                => $this->group->id,
        'organisation_id'         => $buyer->id,
        'partner_organisation_id' => $this->organisation->id,
        'stock_id'                => $otherStock->id,
        'org_stock_id'            => $otherOrgStock->id,
        'quantity'                => 1000,
        'pre_picked_at'           => now(),
    ]);
    $covered  = $line(6, '2026-10-01 08:00:00');
    $boundary = $line(50, '2026-10-01 09:00:00');
    $behind   = $line(10, '2026-10-01 10:00:00');

    $wasHub = $this->organisation->is_manufacturing_hub;
    $this->organisation->update(['is_manufacturing_hub' => true]);
    $this->artisan('production:release_pre_pick --dry-run')
        ->expectsOutputToContain('1 lines would be released (6 SKOs), 1 shortfalls would go to To produce, switched on or not (17 SKOs)')
        ->assertSuccessful();
    expect($covered->refresh()->pre_picked_at)->toBeNull()
        ->and(\App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $stocks[0]->id)->count())->toBe(3);

    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 1, 'queued' => 0])
        ->and($this->production->refresh()->sendsPrePickShortfallsToProduce())->toBeFalse()
        ->and(\App\Models\Procurement\PartnerShoppingListItem::where('shortfall_of_id', $boundary->id)->exists())->toBeFalse();

    \App\Actions\Production\Production\SetProductionPrePickShortfalls::make()->action($this->production, ['enabled' => true]);
    $result = \App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation);

    $restock = \App\Models\Procurement\PartnerShoppingListItem::where('organisation_id', $this->organisation->id)
        ->whereNull('partner_organisation_id')
        ->where('stock_id', $stocks[0]->id)
        ->get();
    expect($result)->toBe(['released' => 0, 'queued' => 1])
        ->and($covered->refresh()->pre_picked_at)->not->toBeNull()
        ->and((float) $covered->quantity)->toEqual(6.0)
        ->and($boundary->refresh()->pre_picked_at)->toBeNull()
        ->and((float) $boundary->quantity)->toEqual(50.0)
        ->and($restock)->toHaveCount(1)
        ->and((float) $restock->first()->quantity)->toEqual(17.0)
        ->and($restock->first()->shortfall_of_id)->toBe($boundary->id)
        ->and($restock->first()->created_at->equalTo($boundary->created_at))->toBeTrue();

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $backlogCards = collect(collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])
        ->firstWhere('label', 'Backlog')['items'])->keyBy('id');
    expect($backlogCards->keys()->all())->toContain($restock->first()->id)
        ->toContain($behind->id)
        ->not->toContain($boundary->id)
        ->and($backlogCards[$restock->first()->id]['buyer_code'])->toBe('AUT')
        ->and((float) $backlogCards[$behind->id]['stock_promised'])->toEqual(6.0);

    $prePick = collect(get(route('grp.org.productions.show.pre_pick.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['data']['data'])->keyBy('id');
    expect(get(route('grp.org.productions.show.pre_pick.index', $routeParameters))->viewData('page')['props']['shortfallsToProduce']['enabled'])->toBeTrue();
    expect($prePick[$boundary->id]['automation_status'])->toBe('shortfall_to_produce')
        ->and((float) $prePick[$boundary->id]['shortfall'])->toEqual(16.0)
        ->and($prePick[$behind->id]['automation_status'])->toBe('to_produce');

    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 0, 'queued' => 0]);

    $restock->first()->update(['state' => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::DISMISSED, 'dismissed_by_user_id' => $this->guest->getUser()->id]);
    $prePick = collect(get(route('grp.org.productions.show.pre_pick.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['data']['data'])->keyBy('id');
    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 0, 'queued' => 0])
        ->and($prePick[$boundary->id]['automation_status'])->toBe('awaiting_full_stock')
        ->and(\App\Actions\Production\PartnerShippingList\UI\IndexPrePickList::automationStatus(40, 40, 40, 0))->toBe('held_buffer');

    $restock->first()->update(['state' => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN]);
    $boundary->update(['quantity' => 34, 'pre_picked_at' => now()]);
    $remainder = $line(16, '2026-10-01 09:00:00');
    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 0, 'queued' => 0])
        ->and($restock->first()->refresh()->trashed())->toBeTrue()
        ->and((float) $remainder->quantity)->toEqual(16.0);

    $orgStocks[0]->update(['quantity_in_locations' => 50, 'quantity_available' => 50]);
    \App\Models\Production\Artefact::where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 0, 'queued' => 0]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('code', 'AUTO-01')->update(['org_stock_id' => $orgStocks[0]->id]);
    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 0, 'queued' => 1])
        ->and((float) \App\Models\Procurement\PartnerShoppingListItem::where('shortfall_of_id', $remainder->id)->sole()->quantity)->toEqual(7.0);

    $remainderRestock = \App\Models\Procurement\PartnerShoppingListItem::where('shortfall_of_id', $remainder->id)->sole();
    $orgStocks[0]->update(['quantity_in_locations' => 56, 'quantity_available' => 56]);
    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 0, 'queued' => 0])
        ->and($remainderRestock->refresh()->trashed())->toBeFalse();

    $orgStocks[0]->update(['quantity_in_locations' => 50, 'quantity_available' => 50]);
    $remainderRestock->update(['state' => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::DISMISSED]);
    expect(\App\Actions\Production\PartnerShippingList\ReleaseFullyStockedPrePickLines::run($this->organisation))->toBe(['released' => 0, 'queued' => 1])
        ->and(\App\Models\Procurement\PartnerShoppingListItem::where('shortfall_of_id', $remainder->id)->where('state', \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN)->sole()->quantity)->toEqual('7.000');

    \App\Actions\Production\Production\SetProductionPrePickShortfalls::make()->action($this->production, ['enabled' => false]);

    $this->organisation->update(['is_manufacturing_hub' => $wasHub]);
    \App\Models\Procurement\PartnerShoppingListItem::whereIn('stock_id', [$stocks[0]->id, $otherStock->id])->delete();
    \App\Models\Production\Artefact::where('org_stock_id', $orgStocks[0]->id)->delete();
});

test('the to produce board shows every open line, not only the newest page of the table', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'ALL-01', 'name' => 'Every line'])->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_in_locations' => 0, 'quantity_available' => 0]);

    $lines = collect(range(1, 3))->map(fn ($day) => \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stocks[0]->id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 5,
        'created_at'      => now()->subDays($day),
    ]));

    config(['ui.table.max_records_per_page' => 2, 'ui.table.min_records_per_page' => 1]);
    actingAs($this->guest->getUser());
    $backlogIds = collect(collect(get(route('grp.org.productions.show.to_produce.index', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()->viewData('page')['props']['groups'])
        ->firstWhere('label', 'Backlog')['items'])->pluck('id');

    expect($backlogIds->intersect($lines->pluck('id'))->count())->toBe(3);
});

test('a labelled run is prepared only with its batch code, and keeping the expiry date writes it onto the published label of a partner line made for another organisation', function () {
    $stocks       = createStocks($this->group);
    $makerOrgStock = createOrgStocks($this->organisation, [$stocks[0]])[0];
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $makerOrgStock->id)->update(['org_stock_id' => null]);
    $made = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'EXPIRY-01', 'name' => 'Dated for a partner']);
    $made->update(['org_stock_id' => $makerOrgStock->id]);

    $buyer = \App\Models\SysAdmin\Organisation::where('code', 'EXPBUY')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            'code' => 'EXPBUY',
            'name' => 'Expiry buyer',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    $orgPartner = \App\Models\Procurement\OrgPartner::where('organisation_id', $buyer->id)->where('partner_id', $this->organisation->id)->first()
        ?? \App\Actions\Procurement\OrgPartner\StoreOrgPartner::make()->action($buyer, $this->organisation);

    $line = submittedPartnerShoppingListItem($orgPartner, $makerOrgStock, ['quantity' => 4]);
    expect($line->org_stock_id)->not->toBe($makerOrgStock->id)
        ->and($line->stock_id)->toBe($stocks[0]->id);

    $label = \App\Models\Production\ArtefactLabel::create([
        'group_id'        => $made->group_id,
        'organisation_id' => $made->organisation_id,
        'artefact_id'     => $made->id,
        'org_stock_id'    => $makerOrgStock->id,
        'name'            => 'Dated',
        'state'           => \App\Enums\Production\Artefact\ArtefactLabelStateEnum::PUBLISHED,
        'layout'          => ['fields' => [['source' => 'name', 'text' => 'Kept'], ['source' => 'expiry_date', 'text' => ''], ['source' => 'batch_code', 'text' => 'EXAMPLE-1']]],
    ]);

    actingAs($this->guest->getUser());
    \Pest\Laravel\post(route('grp.org.productions.show.to_produce.items.preparing', [$this->organisation->slug, $this->production->slug]), [
        'preparing' => true,
        'lines'     => [['id' => $line->id, 'expiry_date' => '2027-03-09']],
    ])->assertSessionHasErrors('lines.0.batch_code');
    expect($line->refresh()->preparing_at)->toBeNull();

    \Pest\Laravel\post(route('grp.org.productions.show.to_produce.items.preparing', [$this->organisation->slug, $this->production->slug]), [
        'preparing' => true,
        'lines'     => [['id' => $line->id, 'batch_code' => 'B-0309', 'expiry_date' => '2027-03-09', 'expiry_applies_to_label' => true]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($line->refresh()->preparing_at)->not->toBeNull()
        ->and($line->batch_code)->toBe('B-0309')
        ->and($label->refresh()->layout['fields'][1]['text'])->toBe('09/03/2027')
        ->and($label->layout['fields'][0]['text'])->toBe('Kept');

    \Pest\Laravel\post(route('grp.org.productions.show.to_produce.items.preparing', [$this->organisation->slug, $this->production->slug]), [
        'preparing' => true,
        'lines'     => [['id' => $line->id, 'batch_code' => 'B-0310', 'expiry_date' => '2027-03-10', 'period_after_opening' => 'pao_12m']],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($line->refresh()->period_after_opening)->toBe('pao_12m')
        ->and($line->expiry_date)->toBeNull();
});

test('an own customer line leaves the to produce board once its order is dispatched', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    $made = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'DISP-01', 'name' => 'Dispatched line']);
    $made->update(['org_stock_id' => $orgStocks[0]->id]);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stocks[0]->id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 2,
    ]);

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $backlog = fn () => collect(collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])
        ->firstWhere('label', 'Backlog')['items'])->pluck('id')->all();

    expect($backlog())->toContain($line->id);

    $line->update(['state' => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::ORDERED]);
    expect($backlog())->not->toContain($line->id);
});

test('to restock bands rank artefacts by cover and queue them onto the to produce board', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0], $stocks[1]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->whereIn('org_stock_id', [$orgStocks[0]->id, $orgStocks[1]->id])
        ->update(['org_stock_id' => null]);

    /* createStocks hands back the suite's shared stocks, so clear any board line an earlier test left. */
    \App\Models\Procurement\PartnerShoppingListItem::whereIn('stock_id', collect($orgStocks)->pluck('stock_id'))->forceDelete();

    $empty   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-01', 'name' => 'Sold out here']);
    $covered = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-02', 'name' => 'Plenty here']);
    $empty->update(['org_stock_id' => $orgStocks[0]->id]);
    $covered->update(['org_stock_id' => $orgStocks[1]->id]);

    $orgStocks[0]->update(['quantity_available' => 0]);
    $orgStocks[1]->update(['quantity_available' => 500]);
    $orgStocks[1]->stats()->update(['days_of_cover' => 400, 'predicted_daily_usage' => 1, 'recommended_order_quantity' => 12]);
    /* days_of_cover 0 keeps it at the head of the lane whatever else the suite has left behind. */
    $orgStocks[0]->stats()->update(['recommended_order_quantity' => 9, 'days_of_cover' => 0]);

    $bucketOf = function (int $artefactId) {
        $buckets = \App\Actions\Production\Restock\GetProductionStockCoverBuckets::make();

        return collect(\App\Actions\Production\Restock\GetProductionStockCoverBuckets::BUCKETS)
            ->keys()
            ->first(fn (string $bucket) => in_array($artefactId, $buckets->artefactIdsInBucket($this->production, $bucket), true));
    };

    expect($bucketOf($empty->id))->toBe('out')
        ->and($bucketOf($covered->id))->toBe('ok');

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];

    $props = get(route('grp.org.productions.show.to_restock.index', $routeParameters))
        ->assertOk()->viewData('page')['props'];
    $toDo = collect($props['data']['data'])->pluck('stock_code');

    expect($toDo)->toContain($orgStocks[0]->code)
        ->and($toDo)->not->toContain($orgStocks[1]->code)
        ->and($props['leadTime']['days'])->toBeGreaterThan(0)
        ->and((int) collect($props['data']['data'])->firstWhere('stock_code', $orgStocks[0]->code)['job_units'])->toBe(9);

    \App\Actions\Production\Restock\QueueArtefactsToProduce::make()
        ->action($this->organisation, $this->production, [['artefact_id' => $empty->id, 'quantity' => 9]]);

    $queued = \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->first();
    expect((float) $queued->quantity)->toBe(9.0)
        ->and($queued->partner_organisation_id)->toBeNull()
        ->and($queued->organisation_id)->toBe($this->organisation->id);

    $after = get(route('grp.org.productions.show.to_restock.index', $routeParameters))
        ->assertOk()->viewData('page')['props'];

    expect(collect($after['data']['data'])->pluck('stock_code'))->not->toContain($orgStocks[0]->code)
        ->and($after)->not->toHaveKey('candidates')
        ->and(collect($after['cover'])->pluck('bucket')->all())->toContain('out', 'w1', 'w2', 'ok');
});

test('to restock leaves out stocks whose only products are exclusive to a private customer', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->update(['org_stock_id' => null]);
    \App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $orgStocks[0]->stock_id)->forceDelete();

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-PRIV', 'name' => 'Private product']);
    $artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_available' => 0]);
    $orgStocks[0]->stats()->update(['recommended_order_quantity' => 9, 'days_of_cover' => 0]);

    list(, , $shop) = createShop();
    [, $product] = createProduct($shop);
    $customer    = createCustomer($shop);
    \DB::table('product_has_org_stocks')->where('org_stock_id', $orgStocks[0]->id)->delete();
    \DB::table('product_has_org_stocks')->insert(['product_id' => $product->id, 'org_stock_id' => $orgStocks[0]->id, 'quantity' => 1]);
    $product->update(['state' => \App\Enums\Catalogue\Product\ProductStateEnum::ACTIVE, 'exclusive_for_customer_id' => $customer->id]);

    actingAs($this->guest->getUser());
    $url   = route('grp.org.productions.show.to_restock.index', [$this->organisation->slug, $this->production->slug, 'perPage' => 1000]);
    $codes = fn () => collect(get($url)->assertOk()->viewData('page')['props']['data']['data'])->pluck('stock_code');

    expect($codes())->not->toContain($orgStocks[0]->code);

    \App\Models\Procurement\OrgPartner::updateOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $this->organisation->id],
        ['status' => true, 'customer_id' => $customer->id],
    );

    expect($codes())->toContain($orgStocks[0]->code);

    \App\Models\Procurement\OrgPartner::where('organisation_id', $this->organisation->id)->where('partner_id', $this->organisation->id)->update(['customer_id' => null]);
});

test('to restock hides stocks one private customer took almost all of, once hydrated', function () {
    $orgStocks = collect([0, 1])->map(fn () => \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action(
        $this->organisation,
        \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]))
    ))->all();

    foreach ([0, 1] as $index) {
        $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-TOP'.$index, 'name' => 'Top customer '.$index]);
        $artefact->update(['org_stock_id' => $orgStocks[$index]->id]);
        $orgStocks[$index]->update(['quantity_available' => 0]);
        $orgStocks[$index]->stats()->update(['recommended_order_quantity' => 9, 'days_of_cover' => 0]);
        \DB::table('delivery_note_items')->whereIn('org_stock_id', [$orgStocks[$index]->id])->delete();
    }

    list(, , $shop) = createShop();
    $big   = createCustomer($shop);
    $small = \App\Actions\CRM\Customer\StoreCustomer::make()->action($shop, \App\Models\CRM\Customer::factory()->definition());
    $warehouseId = createWarehouse()->id;

    $dispatch = function (int $orgStockId, int $customerId, int $quantity) use ($shop, $warehouseId) {
        $noteId = \DB::table('delivery_notes')->insertGetId([
            'group_id' => $shop->group_id, 'organisation_id' => $shop->organisation_id, 'slug' => 'dn-'.\Illuminate\Support\Str::random(10),
            'warehouse_id' => $warehouseId, 'shop_id' => $shop->id, 'customer_id' => $customerId,
            'reference' => 'DN'.\Illuminate\Support\Str::random(8), 'date' => now(), 'data' => '{}',
        ]);
        \DB::table('delivery_note_items')->insert([
            'group_id' => $shop->group_id, 'organisation_id' => $this->organisation->id, 'shop_id' => $shop->id, 'delivery_note_id' => $noteId,
            'org_stock_id' => $orgStockId, 'quantity_dispatched' => $quantity, 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
    };

    $dispatch($orgStocks[0]->id, $big->id, 95);
    $dispatch($orgStocks[0]->id, $small->id, 5);
    $dispatch($orgStocks[1]->id, $big->id, 60);
    $dispatch($orgStocks[1]->id, $small->id, 40);

    actingAs($this->guest->getUser());
    $url   = route('grp.org.productions.show.to_restock.index', [$this->organisation->slug, $this->production->slug, 'perPage' => 1000]);
    $codes = fn () => collect(get($url)->assertOk()->viewData('page')['props']['data']['data'])->pluck('stock_code');

    \App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateTopCustomerShare::run($this->organisation);

    expect($codes())->not->toContain($orgStocks[0]->code)
        ->and($codes())->toContain($orgStocks[1]->code);
});

test('to restock keeps a stock partly covered by production, asking only for what is missing, and hides a fully covered one', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->update(['org_stock_id' => null]);
    \App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $orgStocks[0]->stock_id)->forceDelete();

    \DB::table('product_has_org_stocks')->where('org_stock_id', $orgStocks[0]->id)->delete();
    $orgStocks[0]->stats()->update(['top_customer_id' => null, 'top_customer_dispatch_share' => null]);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-PART', 'name' => 'Partly covered', 'recommended_batch_size' => 10]);
    $artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_available' => 0, 'packed_in' => 1]);
    $orgStocks[0]->stats()->update(['recommended_order_quantity' => 95, 'days_of_cover' => 0]);

    actingAs($this->guest->getUser());
    $url = route('grp.org.productions.show.to_restock.index', [$this->organisation->slug, $this->production->slug, 'perPage' => 500]);
    $row = fn () => collect(get($url)->assertOk()->viewData('page')['props']['data']['data'])->firstWhere('stock_code', $orgStocks[0]->code);

    expect((int) $row()['job_units'])->toBe(100)
        ->and((int) $row()['in_production'])->toBe(0)
        ->and((int) $row()['incoming'])->toBe(0);

    $supplier    = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($this->group, \App\Models\SupplyChain\Supplier::factory()->definition());
    $orgSupplier = \App\Models\Procurement\OrgSupplier::where('supplier_id', $supplier->id)->where('organisation_id', $this->organisation->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($this->organisation, $supplier);
    $delivery    = \App\Actions\GoodsIn\StockDelivery\StoreStockDelivery::make()->action($orgSupplier, ['reference' => 'SD-RESTOCK-'.uniqid(), 'date' => now()->toDateString()], strict: false);
    \App\Actions\GoodsIn\StockDeliveryItem\StoreStockDeliveryItem::make()->action($delivery, null, $orgStocks[0], ['unit_quantity' => 30], strict: false);

    expect((int) $row()['incoming'])->toBe(30)
        ->and((int) $row()['incoming_timely'])->toBe(0)
        ->and((int) $row()['job_units'])->toBe(100);

    $delivery->update(['data' => array_merge($delivery->data ?? [], ['estimated_receiving_date' => now()->addYear()->toDateString()])]);

    expect(collect($row()['incoming_lines'])->map(fn ($line) => [$line['kind'], $line['reference'], $line['eta'], $line['units']])->all())->toBe([['delivery', $delivery->reference, now()->addYear()->toDateString(), 30]])
        ->and((int) $row()['job_units'])->toBe(100);

    $delivery->update(['data' => array_merge($delivery->data ?? [], ['estimated_receiving_date' => now()->toDateString()])]);

    expect((int) $row()['incoming_timely'])->toBe(30)
        ->and((int) $row()['job_units'])->toBe(70);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'         => $this->group->id,
        'organisation_id'  => $this->organisation->id,
        'stock_id'         => $orgStocks[0]->stock_id,
        'org_stock_id'     => $orgStocks[0]->id,
        'quantity'         => 40,
        'priority'         => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemPriorityEnum::NORMAL,
        'state'            => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN,
    ]);

    expect((int) $row()['in_production'])->toBe(40)
        ->and((int) $row()['job_units'])->toBe(30);

    $line->update(['quantity' => 95]);

    expect($row())->toBeNull();
});

test('sending one product to the to produce board queues only that line', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0], $stocks[1]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->whereIn('org_stock_id', [$orgStocks[0]->id, $orgStocks[1]->id])
        ->update(['org_stock_id' => null]);
    \App\Models\Procurement\PartnerShoppingListItem::whereIn('stock_id', collect($orgStocks)->pluck('stock_id'))->forceDelete();

    $first  = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-ONE', 'name' => 'First', 'recommended_batch_size' => 10]);
    $second = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-TWO', 'name' => 'Second', 'recommended_batch_size' => 10]);
    $first->update(['org_stock_id' => $orgStocks[0]->id]);
    $second->update(['org_stock_id' => $orgStocks[1]->id]);

    $result = \App\Actions\Production\Restock\QueueArtefactsToProduce::make()
        ->action($this->organisation, $this->production, [['artefact_id' => $second->id, 'units' => 25]]);

    expect($result['queued'])->toBe(1)
        ->and(\App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->exists())->toBeFalse()
        ->and((float) \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[1]->id)->value('quantity'))->toBe(30.0 / max(1, (int) $orgStocks[1]->packed_in));

    $line = \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[1]->id)->first();
    expect($line->preparing_at)->not->toBeNull()
        ->and($result['artefact_ids'])->toBe([$second->id]);

    actingAs($this->guest->getUser());
    $page = get(route('grp.org.productions.show.to_restock.index', [$this->organisation->slug, $this->production->slug, 'sent' => $second->id]))->assertOk()->viewData('page');
    $partial = $this->withHeaders([
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'Org/Production/ToRestock',
        'X-Inertia-Partial-Data'      => 'sent',
    ])->get(route('grp.org.productions.show.to_restock.index', [$this->organisation->slug, $this->production->slug, 'sent' => $second->id]))->assertOk()->json('props.sent');

    expect($partial['cards'][$second->id]['id'])->toBe($line->id)
        ->and($partial['artisans'])->toBeArray();
});

test('to restock suggests and queues whole SKOs, never a fraction', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->update(['org_stock_id' => null]);
    \App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $orgStocks[0]->stock_id)->forceDelete();
    \DB::table('product_has_org_stocks')->where('org_stock_id', $orgStocks[0]->id)->delete();
    $orgStocks[0]->stats()->update(['top_customer_id' => null, 'top_customer_dispatch_share' => null]);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-WHOLE', 'name' => 'Whole SKOs']);
    $artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_available' => 0, 'packed_in' => 12]);
    $orgStocks[0]->stats()->update(['recommended_order_quantity' => 6.9167, 'days_of_cover' => 0]);

    actingAs($this->guest->getUser());
    $url = route('grp.org.productions.show.to_restock.index', [$this->organisation->slug, $this->production->slug, 'perPage' => 500]);
    $row = collect(get($url)->assertOk()->viewData('page')['props']['data']['data'])->firstWhere('stock_code', $orgStocks[0]->code);

    expect((int) $row['job_units'] % 12)->toBe(0)
        ->and((int) $row['quantum_units'])->toBe(12);

    \App\Actions\Production\Restock\QueueArtefactsToProduce::make()
        ->action($this->organisation, $this->production, [['artefact_id' => $artefact->id, 'units' => 83]]);

    $quantity = (float) \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->value('quantity');

    expect($quantity)->toBe(7.0);
});

test('sending a product over http redirects to a page whose sent prop carries its preparing card', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->update(['org_stock_id' => null]);
    \App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $orgStocks[0]->stock_id)->forceDelete();

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-HTTP', 'name' => 'Http product']);
    $artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['packed_in' => 12]);

    actingAs($this->guest->getUser());
    $parameters = [$this->organisation->slug, $this->production->slug];
    $page       = get(route('grp.org.productions.show.to_restock.index', $parameters))->assertOk()->viewData('page');
    $inertia    = fn (string $only) => [
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'Org/Production/ToRestock',
        'X-Inertia-Partial-Data'      => $only,
    ];

    $this->withHeaders($inertia('sent,flash') + ['Referer' => route('grp.org.productions.show.to_restock.index', $parameters)])
        ->post(route('grp.org.productions.show.to_restock.queue', $parameters), ['lines' => [['artefact_id' => $artefact->id, 'units' => 83]]])
        ->assertRedirect();

    $cards = $this->withHeaders($inertia('sent'))->get(route('grp.org.productions.show.to_restock.index', [...$parameters, 'sent' => $artefact->id]))->assertOk()->json('props.sent.cards');

    expect($cards)->toHaveKey((string) $artefact->id)
        ->and((float) $cards[$artefact->id]['quantity'])->toBe(7.0)
        ->and($cards[$artefact->id]['preparing_at'])->not->toBeNull();
});

test('queueing to produce rounds a per-line unit quantity up to whole batches', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->update(['org_stock_id' => null]);
    \App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $orgStocks[0]->stock_id)->forceDelete();

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'RES-UNITS', 'name' => 'Units product', 'recommended_batch_size' => 10]);
    $artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['packed_in' => 5]);

    $result = \App\Actions\Production\Restock\QueueArtefactsToProduce::make()
        ->action($this->organisation, $this->production, [['artefact_id' => $artefact->id, 'units' => 12]]);

    $line = \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->first();

    expect($result['queued'])->toBe(1)
        ->and((float) $line->quantity)->toBe(4.0);
});

test('units made become SKOs when the stock is packed in outers', function () {
    $stock = \App\Actions\Goods\Stock\StoreStock::make()->action(
        $this->group,
        array_merge(\App\Models\Goods\Stock::factory()->definition(), [
            'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE
        ])
    );
    $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['packed_in' => 10]);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'PACKEDART1',
        'name'                   => 'Artefact sold in tens',
        'org_stock_id'           => $orgStock->id,
        'recommended_batch_size' => 16,
    ]);
    $artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, [
        'code' => 'WH-PACK',
        'name' => 'Warehouse for packed receiving',
    ]);
    $area = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, [
        'code' => 'A-PACK',
        'name' => 'Area packed receiving',
    ]);
    $location = \App\Actions\Inventory\Location\StoreLocation::make()->action(
        $area,
        [
            'code' => 'L-PACK',
            'name' => 'Loc packed receiving',
        ] + \App\Models\Inventory\Location::factory()->definition()
    );

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, [
        'artefact_id' => $artefact->id,
        'quantity'    => 16,
    ]);

    ConfirmJobOrder::make()->action($jobOrder);

    $task = $jobOrderItem->tasks()->first();
    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $task);
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 16]);

    \App\Actions\Production\JobOrder\ReceiveJobOrderIntoStock::make()->action($jobOrder, [
        'location_id' => $location->id,
    ]);

    $movement = \App\Models\Inventory\OrgStockMovement::where('org_stock_id', $orgStock->id)
        ->where('type', \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PRODUCTION)
        ->first();

    expect((float) $movement->quantity)->toBe(1.6);
});

test('a job order is raised in whole batches of units for the SKOs asked for', function () {
    $units = \App\Actions\Production\JobOrder\BatchedUnitsForDemand::run(12, 10, 16);

    expect($units)->toBe(128)
        ->and(\App\Actions\Production\JobOrder\BatchedUnitsForDemand::run(1, 10, 16))->toBe(16)
        ->and(\App\Actions\Production\JobOrder\BatchedUnitsForDemand::run(2.5, 1, 16))->toBe(16)
        ->and(\App\Actions\Production\JobOrder\BatchedUnitsForDemand::run(3, 10, null))->toBe(30)
        ->and(\App\Actions\Production\JobOrder\BatchedUnitsForDemand::run(0, null, null))->toBe(1);
});

test('a job order is raised in whole outers, unless the batch itself is not whole outers', function () {
    $batched = \App\Actions\Production\JobOrder\BatchedUnitsForDemand::make();

    expect($batched->handle(62.5, 8, null))->toBe(504)
        ->and($batched->handle(21.813, 16, 352))->toBe(352)
        ->and($batched->handle(0, 8, null))->toBe(8)
        ->and($batched->wholeOuters(500, 8, null))->toBe(504)
        ->and($batched->wholeOuters(496, 8, null))->toBe(496)
        ->and($batched->wholeOuters(349, 16, 352))->toBe(352)
        ->and($batched->wholeOuters(430, 24, 215))->toBe(430)
        ->and($batched->wholeOuters(7, null, null))->toBe(7);
});

test('a job line below whole mixes is offered the pieces its mixes make, decided by the mix that makes fewest', function () {
    $batched = \App\Actions\Production\JobOrder\BatchedUnitsForDemand::make();
    $colours = [['kg_per_piece' => 0.0675, 'mix_kg' => 50.0], ['kg_per_piece' => 0.0675, 'mix_kg' => 50.0]];

    expect($batched->wholeMixes(200, 1, $colours))->toBe(['mix_kg' => 50.0, 'pieces_per_mix' => 740, 'suggested_quantity' => 740])
        ->and($batched->wholeMixes(740, 1, $colours)['suggested_quantity'])->toBeNull()
        ->and($batched->wholeMixes(900, 1, $colours)['suggested_quantity'])->toBe(1481)
        ->and($batched->wholeMixes(200, 12, $colours)['suggested_quantity'])->toBe(732)
        ->and($batched->wholeMixes(100, 1, [['kg_per_piece' => 0.1, 'mix_kg' => 50.0], ['kg_per_piece' => 0.1, 'mix_kg' => 20.0]]))
        ->toBe(['mix_kg' => 20.0, 'pieces_per_mix' => 200, 'suggested_quantity' => 200])
        ->and($batched->wholeMixes(200, 1, $colours, 740)['suggested_quantity'])->toBe(740)
        ->and($batched->wholeMixes(500, 1, $colours, 250)['suggested_quantity'])->toBeNull()
        ->and($batched->wholeMixes(200, 1, []))->toBeNull();
});

test('the partner order quantum is one batch of units rounded down to whole SKOs', function () {
    $quantum = fn (?int $packedIn, ?int $batchSize) => \App\Actions\Production\JobOrder\BatchedUnitsForDemand::make()->quantumInSkos($packedIn, $batchSize);

    expect($quantum(10, 16))->toBe(1)
        ->and($quantum(10, 20))->toBe(2)
        ->and($quantum(10, 10))->toBe(1)
        ->and($quantum(1, 16))->toBe(16)
        ->and($quantum(6, 4))->toBe(1)
        ->and($quantum(16, 277))->toBe(17)
        ->and($quantum(8, 625))->toBe(78)
        ->and($quantum(16, 272))->toBe(17)
        ->and($quantum(10, null))->toBe(1);
});

test('an order too small for a batch hitchhikes until something else fills the batch', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    $orgStock  = $orgStocks[0];

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStock->id)
        ->update(['org_stock_id' => null]);

    $orgStock->update(['packed_in' => 10, 'quantity_in_locations' => 0]);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'HITCH-01',
        'name'                   => 'Made in batches of eighty',
        'recommended_batch_size' => 80,
    ]);
    $artefact->update(['org_stock_id' => $orgStock->id]);

    \App\Models\Procurement\PartnerShoppingListItem::where('stock_id', $orgStock->stock_id)->forceDelete();

    $item = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $orgStock->stock_id,
        'org_stock_id'    => $orgStock->id,
        'quantity'        => 1,
    ]);

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];

    $props = fn (array $query = []) => get(route('grp.org.productions.show.to_produce.index', $routeParameters + $query))
        ->assertOk()->viewData('page')['props'];

    $backlogOf = fn (array $props) => collect($props['groups'])
        ->firstWhere('label', 'Backlog')['items'];

    $hidden = $props();
    expect($backlogOf($hidden))->toBe([])
        ->and($hidden['hitchhikers']['count'])->toBe(1)
        ->and($hidden['hitchhikers']['showing'])->toBeFalse();

    $shown = $props(['hitchhikers' => 1]);
    expect(collect($backlogOf($shown))->pluck('stock_code')->all())->toBe([$stocks[0]->code])
        ->and(collect($backlogOf($shown))->first()['is_hitchhiker'])->toBeTrue();

    /* Enough partners asking for the same thing fills the batch, so it stops hitchhiking. */
    $item->update(['quantity' => 8]);
    expect(collect($backlogOf($props()))->pluck('stock_code')->all())->toBe([$stocks[0]->code]);
});

test('a short day splits the made goods into whole destination trips and carries only what is still owed', function () {
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    $orgStock  = $orgStocks[0];
    $stock     = $stocks[0];
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStock->id)->forceDelete();
    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStock->id)
        ->where('id', '!=', $this->artefact->id)
        ->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStock->id]);
    $orgStock->update(['packed_in' => 5]);

    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-TRIP', 'name' => 'Trip warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-TRIP', 'name' => 'Trip area']);
    $bayFor    = fn (string $code) => \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => $code, 'name' => $code] + \App\Models\Inventory\Location::factory()->definition());

    $buyers = collect(['SKBUY', 'ESBUY'])->map(function (string $code) use ($bayFor) {
        $buyer = \App\Models\SysAdmin\Organisation::where('code', $code)->first()
            ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
                'code' => $code,
                'name' => $code,
                'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
            ] + \App\Models\SysAdmin\Organisation::factory()->definition());
        $bay        = $bayFor('BAY-'.$code);
        $orgPartner = \App\Models\Procurement\OrgPartner::firstOrCreate(
            ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $buyer->id],
            ['status' => true],
        );
        $orgPartner->update(['goods_out_location_id' => $bay->id]);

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

    /* Lines count SKOs, the job counts artefact units: 6 + 4 SKOs of five = 50 units. */
    $skLine = $lineFor($buyers[0], 6);
    $esLine = $lineFor($buyers[1], 4);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 50]);
    ConfirmJobOrder::make()->action($jobOrder);
    $skLine->update(['job_order_id' => $jobOrder->id]);
    $esLine->update(['job_order_id' => $jobOrder->id]);

    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first());
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 35, 'outcome' => 'carry_over']);

    /* The big destination is filled whole, only the leftover walk is short. */
    $allocation = collect(\App\Actions\Production\JobOrder\GetJobOrderDestinationAllocation::run($jobOrder->refresh()))
        ->map(fn (array $row) => [$row['location_id'], $row['quantity']]);
    expect($allocation->all())->toBe([
        [$buyers[0]['bay']->id, 30.0],
        [$buyers[1]['bay']->id, 5.0],
    ]);

    /* What is still owed follows the carried job, and only that. */
    $carried = \App\Models\Production\JobOrder::where('production_id', $this->production->id)->orderByDesc('id')->first();
    expect($carried->jobOrderItems()->first()->quantity)->toBe(15)
        ->and($skLine->refresh()->job_order_id)->toBe($jobOrder->id)
        ->and($esLine->refresh()->job_order_id)->toBe($jobOrder->id)
        ->and((float) $esLine->quantity_to_produce)->toBe(1.0)
        ->and((float) $esLine->quantity)->toBe(1.0)
        ->and(\App\Models\Procurement\PartnerShoppingListItem::where('job_order_id', $carried->id)->sum('quantity_to_produce'))->toEqual(3)
        ->and(\App\Models\Procurement\PartnerShoppingListItem::where('job_order_id', $carried->id)->sum('quantity'))->toEqual(3);

    /* The warehouse gets one walk per bay, not one per job order. */
    $tripsTo = fn () => collect(\App\Actions\Dispatching\ProductionOutput\GetFinishedProductionJobOrders::run($warehouse))
        ->filter(fn (array $trip) => str_starts_with((string) $trip['destination']['location_code'], 'BAY-'))
        ->values();
    $trips = $tripsTo();
    expect($trips->pluck('destination.location_code')->all())->toBe(['BAY-SKBUY', 'BAY-ESBUY'])
        ->and($trips->map(fn (array $trip) => $trip['jobs'][0]['items'][0]['quantity'])->all())->toBe([6.0, 1.0]);

    /* Nothing of this job is bound for plain stock, so a shelf code is refused, not silently ignored. */
    $bayFor('SHELF-CO');
    expect(fn () => \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, $trips[0]['job_order_ids'], 'SHELF-CO'))
        ->toThrow(ValidationException::class);

    \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, $trips[0]['job_order_ids'], 'BAY-SKBUY');

    expect($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::CONFIRMED)
        ->and((float) $item->refresh()->quantity_received)->toBe(30.0)
        ->and($tripsTo()->pluck('destination.location_code')->all())->toBe(['BAY-ESBUY']);

    \App\Actions\Dispatching\ProductionOutput\PutAwayFinishedJobOrder::make()->action($warehouse, $trips[1]['job_order_ids'], 'BAY-ESBUY');

    expect($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::RECEIVED)
        ->and((float) $item->refresh()->quantity_received)->toBe(35.0)
        ->and((float) \App\Models\Inventory\LocationOrgStock::where('location_id', $buyers[0]['bay']->id)->where('org_stock_id', $orgStock->id)->value('quantity'))->toBe(6.0)
        ->and((float) \App\Models\Inventory\LocationOrgStock::where('location_id', $buyers[1]['bay']->id)->where('org_stock_id', $orgStock->id)->value('quantity'))->toBe(1.0);
});

test('a batch rounded up over what the partner asked for sends only the asked quantity to the partner bay', function () {
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);

    $stocks   = createStocks($this->group);
    $stock    = $stocks[0];
    $orgStock = createOrgStocks($this->organisation, [$stock])[0];
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStock->id)->forceDelete();
    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStock->id)
        ->where('id', '!=', $this->artefact->id)
        ->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStock->id]);
    $orgStock->update(['packed_in' => 1]);

    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-BATCH', 'name' => 'Batch warehouse']);
    $area      = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-BATCH', 'name' => 'Batch area']);
    $bay       = \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => 'BAY-BATCH', 'name' => 'BAY-BATCH'] + \App\Models\Inventory\Location::factory()->definition());

    $buyer = \App\Models\SysAdmin\Organisation::where('code', 'ESBUY')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            'code' => 'ESBUY',
            'name' => 'ESBUY',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    \App\Models\Procurement\OrgPartner::firstOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $buyer->id],
        ['status' => true],
    )->update(['goods_out_location_id' => $bay->id]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 280]);
    ConfirmJobOrder::make()->action($jobOrder);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'                => $this->group->id,
        'organisation_id'         => $buyer->id,
        'partner_organisation_id' => $this->organisation->id,
        'stock_id'                => $stock->id,
        'org_stock_id'            => createOrgStocks($buyer, [$stock])[0]->id,
        'quantity'                => 50,
        'quantity_to_produce'     => 280,
        'job_order_id'            => $jobOrder->id,
    ]);

    $session = StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first());
    CloseManufactureTaskSession::make()->action($session, ['quantity_made' => 280]);

    $allocation = collect(\App\Actions\Production\JobOrder\GetJobOrderDestinationAllocation::run($jobOrder->refresh()))
        ->map(fn (array $row) => [$row['location_id'], $row['quantity']]);

    expect($line->claimedSkos())->toBe(50.0)
        ->and($allocation->all())->toBe([
            [$bay->id, 50.0],
            [null, 230.0],
        ]);
});

test('a batch size change flags open jobs raised with the old one and their quantity can be corrected', function () {
    $stocks   = createStocks($this->group);
    $orgStock = createOrgStocks($this->organisation, [$stocks[0]])[0];

    \App\Models\Production\Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStock->id)
        ->update(['org_stock_id' => null]);
    $orgStock->update(['packed_in' => 12]);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'OFFBATCH-01',
        'name'                   => 'Raised at three hundred and sixty',
        'recommended_batch_size' => 360,
    ]);
    $artefact->update(['org_stock_id' => $orgStock->id]);
    $artefact->refresh();

    $jobOrder = \App\Actions\Production\JobOrder\StoreJobOrdersGroupedByArtisan::run($this->production, [
        ['artefact' => $artefact, 'quantity' => 40, 'batch_code' => null, 'expiry_date' => null],
    ])[0];
    $item = $jobOrder->jobOrderItems()->first();

    expect($item->quantity)->toBe(720)
        ->and((float) $item->data['demand_skos'])->toBe(40.0)
        ->and(\App\Actions\Production\JobOrderItem\GetOpenJobOrderItemsOffBatch::run([$artefact->id]))->toBeEmpty();

    SetArtefactsBatchSize::make()->action($this->production, [
        'artefacts'              => [$artefact->id],
        'recommended_batch_size' => 480,
    ]);

    $offBatch = \App\Actions\Production\JobOrderItem\GetOpenJobOrderItemsOffBatch::run([$artefact->id]);

    expect($offBatch)->toHaveCount(1)
        ->and($offBatch[0]['id'])->toBe($item->id)
        ->and($offBatch[0]['suggested_quantity'])->toBe(480);

    actingAs($this->guest->getUser());
    $this->patch(route('grp.models.job-order-item.update', [$item->id]), ['quantity' => 480])->assertSessionHasNoErrors();

    expect($item->refresh()->quantity)->toBe(480)
        ->and((float) $item->tasks()->first()->quantity_required)->toBe(480.0)
        ->and(\App\Actions\Production\JobOrderItem\GetOpenJobOrderItemsOffBatch::run([$artefact->id]))->toBeEmpty();

    $item->tasks()->first()->update(['quantity_made' => 100]);

    $this->patch(route('grp.models.job-order-item.update', [$item->id]), ['quantity' => 50])->assertSessionHasErrors('quantity');

    expect($item->refresh()->quantity)->toBe(480);

    $this->patch(route('grp.models.job-order-item.update', [$item->id]), ['quantity' => 485])->assertSessionHasNoErrors();

    expect($item->refresh()->quantity)->toBe(492);

    $this->post(route('grp.models.job-order.item.store', [$item->job_order_id]), ['artefact_id' => $artefact->id, 'quantity' => 13])->assertSessionHasNoErrors();

    expect(JobOrderItem::where('job_order_id', $item->job_order_id)->where('id', '!=', $item->id)->value('quantity'))->toBe(24);
});

test('a discontinued SKO leaves the to produce board unless a job order already carries it', function () {
    $stocks    = [\App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]))];
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    $made = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'DISC-SKO-01', 'name' => 'Discontinued']);
    $made->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_in_locations' => 0, 'quantity_available' => 0]);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $orgStocks[0]->stock_id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 5,
    ]);

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $backlog = fn () => collect(collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))
        ->assertOk()->viewData('page')['props']['groups'])->firstWhere('label', 'Backlog')['items'] ?? [])->pluck('stock_code')->all();
    $listed = fn () => collect(get(route('grp.org.productions.show.to_produce.list', $routeParameters))
        ->assertOk()->viewData('page')['props']['data']['data'])->pluck('stock_code')->all();

    expect($backlog())->toContain($stocks[0]->code);

    $orgStocks[0]->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::DISCONTINUED]);
    expect($backlog())->not->toContain($stocks[0]->code)
        ->and($listed())->not->toContain($stocks[0]->code);

    $orgStocks[0]->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::ACTIVE]);
    \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$line->id]);
    $orgStocks[0]->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::DISCONTINUED]);
    expect($listed())->toContain($stocks[0]->code);
});

test('a discontinued duplicate SKO of the same stock never replaces the live one when making or sending back, and is made only when no SKO is live', function () {
    $stock = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
    $duplicate = createOrgStocks($this->organisation, [$stock])[0];
    $duplicate->update(['code' => $duplicate->code.'-error', 'state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::DISCONTINUED, 'quantity_available' => 0]);
    $live = $duplicate->replicate(['slug']);
    $live->fill(['code' => $stock->code.'-live', 'state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::ACTIVE, 'quantity_available' => 9])->save();

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'DUP-SKO-01', 'name' => 'Duplicate SKO']);
    $artefact->update(['org_stock_id' => $live->id]);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stock->id,
        'org_stock_id'    => $live->id,
        'quantity'        => 5,
    ]);

    $result = \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$line->id]);
    expect($result['skipped'])->toBe([])
        ->and($result['job_orders'])->toHaveCount(1)
        ->and($result['job_orders'][0]->jobOrderItems()->value('artefact_id'))->toBe($artefact->id)
        ->and(\App\Models\Inventory\OrgStock::where('organisation_id', $this->organisation->id)->where('stock_id', $stock->id)->liveFirst()->value('id'))->toBe($live->id);

    $live->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::DISCONTINUED]);
    \App\Actions\Production\PartnerShippingList\UnassignToProduceItems::make()->action($this->production, [$line->id]);
    expect($line->refresh()->job_order_id)->toBeNull()
        ->and($result['job_orders'][0]->jobOrderItems()->exists())->toBeFalse();

    $onlyDiscontinued = \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$line->id]);
    expect($onlyDiscontinued['skipped'])->toBe([])
        ->and($onlyDiscontinued['job_orders'][0]->jobOrderItems()->value('artefact_id'))->toBe($artefact->id);

    \App\Actions\Production\PartnerShippingList\UnassignToProduceItems::make()->action($this->production, [$line->id]);
    $live->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::ACTIVE]);
    $artefact->update(['org_stock_id' => $duplicate->id]);
    expect(\App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$line->id])['skipped'])->toHaveCount(1);
});

test('a job carried to another day is one row on the board, with the amount the whole job asks for', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $user      = $this->guest->getUser();
    $warehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-CRY', 'name' => 'Carry warehouse']);
    \App\Models\Production\ManufactureTaskSession::where('user_id', $user->id)
        ->where('state', \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN)->delete();

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 40]);
    ConfirmJobOrder::make()->action($jobOrder);

    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($user, $item->tasks()->first()),
        ['quantity_made' => 23, 'outcome' => 'carry_over']
    );

    $rowsOf = fn () => collect(\App\Actions\Dispatching\ProductionOutput\GetFinishedProductionJobOrders::run($warehouse))
        ->flatMap(fn (array $trip) => collect($trip['jobs'])->flatMap(fn (array $job) => $job['items']))
        ->filter(fn (array $row) => str_starts_with((string) $row['reference'], $jobOrder->reference))
        ->values();

    /* The board counts SKOs, the artisan artefact units; packed_in is whatever this fixture left. */
    $skos = fn (float $units) => round($units / max(1, (int) $this->artefact->orgStock?->packed_in), 3);

    $rows = $rowsOf();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['reference'])->toBe($jobOrder->reference)
        ->and($rows[0]['quantity'])->toEqual($skos(23))
        ->and($rows[0]['quantity_made'])->toEqual($skos(23))
        ->and($rows[0]['quantity_total'])->toEqual($skos(40))
        ->and($rows[0]['in_progress'])->toBeTrue();

    $carried = \App\Models\Production\JobOrder::where('production_id', $this->production->id)->orderByDesc('id')->first();
    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($user, $carried->jobOrderItems()->first()->tasks()->first()),
        ['quantity_made' => 17, 'outcome' => 'complete']
    );

    $rows = $rowsOf();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['reference'])->toBe($jobOrder->reference)
        ->and($rows[0]['item_ids'])->toHaveCount(2)
        ->and($rows[0]['job_order_ids'])->toHaveCount(2)
        ->and($rows[0]['quantity'])->toEqual($skos(40))
        ->and($rows[0]['quantity_made'])->toEqual($skos(40))
        ->and($rows[0]['quantity_total'])->toEqual($skos(40))
        ->and($rows[0]['in_progress'])->toBeFalse();
});

test('a job order planned by hand is one job with its lines on the board, even for a product already there', function () {
    $newEmployee = function () {
        $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
        $modelData['worker_number']   = 'W'.rand(1000, 9999);
        $modelData['alias']           = 'Alias '.rand(1000, 9999);
        $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
        $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
        $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;

        return StoreEmployee::make()->action($this->organisation, $modelData);
    };

    $newArtefact = function (string $code) {
        $stock = \App\Actions\Goods\Stock\StoreStock::make()->action(
            $this->group,
            array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE])
        );
        $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock);

        return StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code, 'name' => $code.' name', 'org_stock_id' => $orgStock->id]);
    };

    $first  = $newArtefact('MANUALJO1');
    $second = $newArtefact('MANUALJO2');
    AttachArtisan::make()->action($first, ['employee_id' => $newEmployee()->id]);
    AttachArtisan::make()->action($second, ['employee_id' => $newEmployee()->id]);

    $alreadyOnBoard = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->organisation->group_id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $first->orgStock->stock_id,
        'org_stock_id'    => $first->org_stock_id,
        'quantity'        => 3,
        'state'           => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN,
    ]);

    $jobOrder = \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, [
        'reason'    => 'partner',
        'notes'     => 'ELEMENTS - PO85',
        'needed_by' => '2026-10-06',
        'lines'     => [
            ['artefact_id' => $first->id, 'quantity' => 2],
            ['artefact_id' => $second->id, 'quantity' => 1],
        ],
    ]);

    $lines = \App\Models\Procurement\PartnerShoppingListItem::where('job_order_id', $jobOrder->id)->get();

    expect($jobOrder->state)->toBe(JobOrderStateEnum::IN_PROCESS)
        ->and($jobOrder->jobOrderItems()->count())->toBe(2)
        ->and($jobOrder->employee_id)->toBe($first->artisans()->first()->id)
        ->and($jobOrder->internal_notes)->toBe('Partner: ELEMENTS - PO85')
        ->and($jobOrder->data['reason'])->toBe('partner')
        ->and($lines)->toHaveCount(2)
        ->and($lines->every(fn ($line) => $line->needed_by->format('Y-m-d') === '2026-10-06' && $line->notes === 'Partner: ELEMENTS - PO85'))->toBeTrue()
        ->and($alreadyOnBoard->refresh()->job_order_id)->toBeNull();

    $reversed = \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, [
        'reason' => 'stock',
        'lines'  => [
            ['artefact_id' => $second->id, 'quantity' => 1],
            ['artefact_id' => $first->id, 'quantity' => 1],
        ],
    ]);
    expect($reversed->employee_id)->toBe($second->artisans()->first()->id);

    $second->update(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::DORMANT]);
    $woken = \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, [
        'reason' => 'stock',
        'lines'  => [['artefact_id' => $second->id, 'quantity' => 1]],
    ]);
    expect($woken->jobOrderItems()->count())->toBe(1)
        ->and($second->refresh()->state)->toBe(\App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE);

    expect(fn () => \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, [
        'reason' => 'stock',
        'lines'  => [],
    ]))->toThrow(ValidationException::class);
});

test('a job order planned by hand carries each line\'s batch code and expiry date or period after opening, and a label waits for them', function () {
    $newArtefact = function (string $code) {
        $stock = \App\Actions\Goods\Stock\StoreStock::make()->action(
            $this->group,
            array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE])
        );
        $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock);

        return StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code, 'name' => $code.' name', 'org_stock_id' => $orgStock->id]);
    };

    $dated  = $newArtefact('RUNTEXT1');
    $opened = $newArtefact('RUNTEXT2');

    \App\Models\Production\ArtefactLabel::create([
        'group_id'        => $opened->group_id,
        'organisation_id' => $opened->organisation_id,
        'artefact_id'     => $opened->id,
        'org_stock_id'    => $opened->org_stock_id,
        'name'            => 'Jar',
        'state'           => \App\Enums\Production\Artefact\ArtefactLabelStateEnum::PUBLISHED,
        'layout'          => ['fields' => [['source' => 'expiry_date', 'text' => ''], ['source' => 'batch_code', 'text' => 'EXAMPLE-1']]],
    ]);

    expect(fn () => \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, [
        'reason' => 'stock',
        'lines'  => [['artefact_id' => $opened->id, 'quantity' => 1]],
    ]))->toThrow(ValidationException::class);

    $jobOrder = \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, [
        'reason' => 'stock',
        'lines'  => [
            ['artefact_id' => $dated->id, 'quantity' => 1, 'batch_code' => 'MB-1', 'expiry_date' => '2027-05-01'],
            ['artefact_id' => $opened->id, 'quantity' => 1, 'batch_code' => 'MB-2', 'expiry_date' => '2027-05-01', 'period_after_opening' => 'pao_12m'],
        ],
    ]);

    $items      = $jobOrder->jobOrderItems()->get()->keyBy('artefact_id');
    $boardLines = \App\Models\Procurement\PartnerShoppingListItem::where('job_order_id', $jobOrder->id)->get()->keyBy('org_stock_id');

    expect($items[$dated->id]->data['batch_code'])->toBe('MB-1')
        ->and($items[$dated->id]->data['expiry_date'])->toBe('2027-05-01')
        ->and($items[$dated->id]->data)->not->toHaveKey('period_after_opening')
        ->and($items[$opened->id]->data['batch_code'])->toBe('MB-2')
        ->and($items[$opened->id]->data['expiry_date'])->toBeNull()
        ->and($items[$opened->id]->data['period_after_opening'])->toBe('pao_12m')
        ->and($boardLines[$dated->org_stock_id]->batch_code)->toBe('MB-1')
        ->and($boardLines[$dated->org_stock_id]->expiry_date->format('Y-m-d'))->toBe('2027-05-01')
        ->and($boardLines[$opened->org_stock_id]->period_after_opening)->toBe('pao_12m');

    $printed = \App\Actions\Production\Artefact\Label\DownloadArtefactLabelPdf::make()->applyRunTexts(
        ['fields' => [['source' => 'expiry_date', 'text' => '01/01/2026'], ['source' => 'batch_code', 'text' => 'EXAMPLE-1']]],
        ['batch_code' => 'MB-2', 'period_after_opening' => 'pao_12m']
    );
    expect($printed['fields'][0])->toMatchArray(['source' => 'period_after_opening', 'text' => 'pao_12m'])
        ->and($printed['fields'][1]['text'])->toBe('MB-2');

    $family = ['expiry_months' => 24];
    expect(\App\Models\Production\Artefact::resolveShelfLife([], $family, null))->toBe(['expiry_months' => 24, 'period_after_opening' => null])
        ->and(\App\Models\Production\Artefact::resolveShelfLife(['expiry_months' => 6], $family, null))->toBe(['expiry_months' => 6, 'period_after_opening' => null])
        ->and(\App\Models\Production\Artefact::resolveShelfLife([], $family, ['best_before' => 'pao_6m']))->toBe(['expiry_months' => null, 'period_after_opening' => 'pao_6m'])
        ->and(\App\Models\Production\Artefact::resolveShelfLife([], $family, ['best_before' => 'custom']))->toBe(['expiry_months' => 24, 'period_after_opening' => null]);

    \App\Actions\Production\Artefact\UpdateArtefact::make()->action($dated, ['expiry_months' => 18, 'period_after_opening' => null]);
    expect($dated->refresh()->runShelfLife())->toBe(['expiry_months' => 18, 'period_after_opening' => null]);
});

test('creating job orders from a click event payload is a validation error, not a database error', function () {
    actingAs($this->guest->getUser());

    \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.store', [$this->organisation->slug, $this->production->slug]), [
        'ids' => ['isTrusted' => true, '_vts' => 1792585086231],
    ])->assertSessionHasErrors('ids');
});

test('a job order stays on the to produce board once its line is ordered, until it is received', function () {
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->forceDelete();
    Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->where('id', '!=', $this->artefact->id)
        ->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['packed_in' => 1]);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stocks[0]->id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 4,
    ]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 4]);
    ConfirmJobOrder::make()->action($jobOrder);
    $line->update(['job_order_id' => $jobOrder->id]);

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $cardsOf = fn () => collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))->assertOk()->viewData('page')['props']['groups'])
        ->flatMap(fn (array $lane) => collect($lane['items'])->map(fn ($item) => ['lane' => $lane['label'], 'id' => data_get($item, 'id'), 'state' => data_get($item, 'state'), 'job_order_id' => data_get($item, 'job_order_id')]))
        ->where('job_order_id', $jobOrder->id)
        ->values();

    expect($cardsOf()->all())->toBe([['lane' => 'Assigned', 'id' => $line->id, 'state' => 'open', 'job_order_id' => $jobOrder->id]]);

    $line->update(['state' => \App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::ORDERED]);
    expect($cardsOf()->all())->toBe([['lane' => 'Assigned', 'id' => $line->id, 'state' => 'ordered', 'job_order_id' => $jobOrder->id]]);

    \App\Actions\Production\PartnerShippingList\UnassignToProduceItems::make()->action($this->production, [$line->id]);
    expect($line->refresh()->job_order_id)->toBe($jobOrder->id)
        ->and($jobOrder->refresh()->trashed())->toBeFalse();

    $jobOrder->update(['state' => JobOrderStateEnum::RECEIVED]);
    expect($cardsOf()->all())->toBe([]);
});

test('both job orders of a carried job keep a card on the to produce board, whichever of them the line stays with', function () {
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->forceDelete();
    Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->where('id', '!=', $this->artefact->id)
        ->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['packed_in' => 1]);

    /* The first part already makes the 2 SKOs asked for, so the line stays and the rest is made for stock. */
    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stocks[0]->id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 2,
    ]);
    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $item     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    ConfirmJobOrder::make()->action($jobOrder);
    $line->update(['job_order_id' => $jobOrder->id]);

    CloseManufactureTaskSession::make()->action(
        StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first()),
        ['quantity_made' => 6, 'outcome' => 'carry_over']
    );
    $carried = \App\Models\Production\JobOrder::where('data->carried_from', $jobOrder->id)->firstOrFail();
    expect($carried->date)->not->toBeNull();

    actingAs($this->guest->getUser());
    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $jobOrders = get(route('grp.org.productions.show.operations.job-orders.index', [...$routeParameters, 'filter' => ['global' => $this->artefact->code]]))->assertOk()->viewData('page')['props']['data']['data'];
    expect(collect($jobOrders)->pluck('products')->unique()->all())->toBe([$this->artefact->code])
        ->and(collect($jobOrders)->pluck('id')->sort()->values()->all())->toContain($jobOrder->id, $carried->id);
    $cardsOf = fn () => collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))->assertOk()->viewData('page')['props']['groups'])
        ->flatMap(fn (array $lane) => $lane['items'])
        ->filter(fn ($item) => in_array(data_get($item, 'job_order_id'), [$jobOrder->id, $carried->id]))
        ->map(fn ($item) => [data_get($item, 'job_order_id'), data_get($item, 'state'), (float) data_get($item, 'quantity'), data_get($item, 'notes')])
        ->sortBy(fn (array $card) => $card[0])
        ->values()
        ->all();

    expect($line->refresh()->job_order_id)->toBe($jobOrder->id)
        ->and($cardsOf())->toBe([
            [$jobOrder->id, 'open', 2.0, null],
            [$carried->id, 'stock', 4.0, 'For stock'],
        ]);

    /* A line that follows the carried job wholly leaves the first part for stock. */
    $line->update(['job_order_id' => $carried->id]);
    expect($cardsOf())->toBe([
        [$jobOrder->id, 'stock', 6.0, 'For stock'],
        [$carried->id, 'open', 2.0, null],
    ]);
});

test('a single job order line goes back to the backlog with a reason, keeping what is made and the demand the job still covers', function () {
    $this->artefact->manufactureTasks()->detach();
    $this->artefact->manufactureTasks()->sync([
        $this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1],
    ]);
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->forceDelete();
    Artefact::where('production_id', $this->production->id)
        ->where('org_stock_id', $orgStocks[0]->id)
        ->where('id', '!=', $this->artefact->id)
        ->update(['org_stock_id' => null]);
    $this->artefact->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['packed_in' => 1]);

    $jobOrder = StoreJobOrder::make()->action($this->production, []);
    $kept     = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 100]);
    $returned = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 100]);
    $partial  = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $this->artefact->id, 'quantity' => 50]);
    ConfirmJobOrder::make()->action($jobOrder);
    $demand = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stocks[0]->id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 200,
        'job_order_id'    => $jobOrder->id,
    ]);
    $backToProduce = fn () => (float) \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->whereNull('job_order_id')->sum('quantity');
    $taskIds       = $returned->tasks()->pluck('id');
    $backlogUrl    = fn (JobOrderItem $line) => route('grp.models.job-order-item.delete', [$line->id]);

    actingAs($this->guest->getUser());

    $this->delete($backlogUrl($returned), ['kind' => 'other'])->assertSessionHasErrors('reason');
    $this->delete($backlogUrl($returned), ['kind' => 'missing_materials', 'reason' => 'Out of sandalwood oil'])->assertSessionHasNoErrors();

    expect(JobOrderItem::find($returned->id))->toBeNull()
        ->and(\App\Models\Production\JobOrderItemTask::whereIn('id', $taskIds)->count())->toBe(0)
        ->and((float) $demand->refresh()->quantity)->toBe(150.0)
        ->and($demand->job_order_id)->toBe($jobOrder->id)
        ->and($backToProduce())->toBe(50.0)
        ->and($jobOrder->refresh()->data['line_returns'][0])->toMatchArray([
            'kind' => 'missing_materials', 'reason' => 'Out of sandalwood oil', 'units_kept' => 0, 'units_returned' => 100, 'lines_returned' => 1,
        ]);

    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $partial->tasks()->first()), ['quantity_made' => 20]);
    $this->delete($backlogUrl($partial), ['kind' => 'missing_materials'])->assertSessionHasNoErrors();

    expect((int) $partial->refresh()->quantity)->toBe(20)
        ->and($partial->tasks()->first()->state)->toBe(\App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::DONE)
        ->and((float) $demand->refresh()->quantity)->toBe(120.0)
        ->and($backToProduce())->toBe(80.0)
        ->and($jobOrder->refresh()->data['line_returns'][1])->toMatchArray(['units_kept' => 20, 'units_returned' => 30]);

    $this->delete($backlogUrl($partial), ['kind' => 'missing_materials'])->assertSessionHasErrors('line');

    $onlyLine = StoreJobOrderItem::make()->action(StoreJobOrder::make()->action($this->production, []), ['artefact_id' => $this->artefact->id, 'quantity' => 10]);
    $this->delete($backlogUrl($onlyLine), ['kind' => 'missing_materials'])->assertSessionHasErrors('line');
});

test('an order raises to produce lines for stock already promised to earlier orders, not only for what is missing from the shelf', function () {
    [, , $shop] = createShop();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    if (!Artefact::where('organisation_id', $shop->organisation_id)->where('org_stock_id', $orgStock->id)->exists()) {
        StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'PROMISED-01', 'name' => 'Promised'])
            ->update(['org_stock_id' => $orgStock->id]);
    }
    $customer = createCustomer($shop);
    $submit   = function () use ($customer, $product) {
        $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
            'reference'        => 'PROMISED-'.uniqid(),
            'date'             => date('Y-m-d'),
            'customer_id'      => $customer->id,
            'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
            'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        ]);
        \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 1]));

        return \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());
    };

    $orgStock->update(['quantity_in_locations' => 1, 'quantity_available' => 0]);
    $lines = $submit();
    expect($lines)->toHaveCount(1)
        ->and((float) $lines[0]->quantity)->toBe(1.0);

    $orgStock->update(['quantity_in_locations' => 1, 'quantity_available' => 1]);
    expect($submit())->toBe([]);
});

test('cancelling an order dismisses its untouched to produce lines and leaves the ones on a job as restock lines', function () {
    [, , $shop] = createShop();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    if (!Artefact::where('organisation_id', $shop->organisation_id)->where('org_stock_id', $orgStock->id)->exists()) {
        StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'CANCELLED-01', 'name' => 'Cancelled'])
            ->update(['org_stock_id' => $orgStock->id]);
    }
    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'CANCELLED-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 2]));
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED]);
    $orgStock->update(['quantity_in_locations' => 0, 'quantity_available' => 0]);

    [$untouched] = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());
    $onJob       = $untouched->replicate();
    $onJob->fill(['job_order_id' => StoreJobOrder::make()->action($this->production, [])->id])->save();

    \App\Actions\Ordering\Order\UpdateState\CancelOrder::make()->action($order->refresh());

    expect($untouched->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::DISMISSED)
        ->and($untouched->dismiss_reason)->toBe('order cancelled')
        ->and($onJob->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN)
        ->and($onJob->transaction_id)->toBeNull();
});

test('stock made for an order still waiting to be paid is not free for the next order, which raises its own to produce line', function () {
    [, , $shop] = createShop();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    if (!Artefact::where('organisation_id', $shop->organisation_id)->where('org_stock_id', $orgStock->id)->exists()) {
        StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNPAID-01', 'name' => 'Unpaid'])
            ->update(['org_stock_id' => $orgStock->id]);
    }
    $customer = createCustomer($shop);
    $order    = function () use ($customer, $product) {
        $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
            'reference'        => 'UNPAID-'.uniqid(),
            'date'             => date('Y-m-d'),
            'customer_id'      => $customer->id,
            'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
            'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        ]);
        \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 1]));
        $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED]);

        return $order->refresh();
    };

    $orgStock->update(['quantity_in_locations' => 0, 'quantity_available' => 0]);
    $unpaid      = $order();
    [$madeLine]  = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($unpaid);
    $job         = StoreJobOrder::make()->action($this->production, []);
    $madeLine->update(['job_order_id' => $job->id]);
    $orgStock->update(['quantity_in_locations' => 1, 'quantity_available' => 1]);

    $next = $order();
    expect(\App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($next))->toBe([]);

    $job->update(['state' => \App\Enums\Production\JobOrder\JobOrderStateEnum::RECEIVED]);
    $next->transactions()->first()->partnerShoppingListItems()->delete();
    $lines = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($next->refresh());
    expect($lines)->toHaveCount(1)
        ->and((float) $lines[0]->quantity)->toBe(1.0);

    $unpaid->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::IN_WAREHOUSE]);
    $next->transactions()->first()->partnerShoppingListItems()->delete();
    expect(\App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($next->refresh()))->toBe([]);

    $next->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::CANCELLED]);
    $unpaid->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::CANCELLED]);
});

test('a bottle filled to order puts a fill line on To Produce, holds the whole order and releases it once filled', function () {
    [, , $shop] = createShop();
    createWarehouse();
    $shop->update(['settings' => array_replace_recursive($shop->settings ?? [], ['orders' => ['send_before_filled' => false]])]);
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-10ml']);
    $product->refresh();

    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-10ML-'.uniqid(), 'name' => 'Fill 10ml']);
    $fill->update(['settings' => ['fills_size' => '10ml'], 'org_stock_id' => null]);
    $fill->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'FILL-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 3]));
    $orgStock->update(['quantity_in_locations' => 100, 'quantity_available' => 100]);

    expect(\App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::make()->handle($order->refresh(), fromPartnerPurchaseOrder: true))->toBe([]);

    $lines = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());
    expect($lines)->toHaveCount(1)
        ->and((float) $lines[0]->quantity)->toBe(3.0)
        ->and($lines[0]->org_stock_id)->toBe($orgStock->id);

    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED, 'pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);
    expect(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::make()->action($order->refresh(), []))->toBeNull()
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED)
        ->and($order->private_warehouse_note)->toContain($product->code)
        ->and(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::heldReason('Fragile — '.$order->private_warehouse_note))->toBe('waiting for filling: '.$product->code);

    $result = \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$lines[0]->id]);
    $jobOrder = $result['job_orders'][0];
    $item     = $jobOrder->jobOrderItems()->first();
    expect($item->artefact_id)->toBe($fill->id)
        ->and((int) $item->quantity)->toBe(3)
        ->and($item->displayName())->toContain($orgStock->code)->toContain($order->reference);

    \App\Actions\Production\PartnerShippingList\FulfilToProduceItemsFromSurplus::run($orgStock, 100);
    expect($lines[0]->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN)
        ->and((float) $lines[0]->quantity)->toBe(3.0);

    ConfirmJobOrder::make()->action($jobOrder);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first()), ['quantity_made' => 1, 'outcome' => 'carry_over']);

    expect($lines[0]->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN)
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED)
        ->and($jobOrder->refresh()->state)->toBe(\App\Enums\Production\JobOrder\JobOrderStateEnum::RECEIVED);

    $carried = JobOrderItem::where('job_order_id', $item->refresh()->data['carried_to'])->first();
    expect($carried->data['fill']['to_produce_id'])->toBe($lines[0]->id);
    $jobOrder = $carried->jobOrder;
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $carried->tasks()->first()), ['quantity_made' => 2]);

    expect($lines[0]->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::DISMISSED)
        ->and($jobOrder->refresh()->state)->toBe(\App\Enums\Production\JobOrder\JobOrderStateEnum::RECEIVED)
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::IN_WAREHOUSE)
        ->and((string) $order->private_warehouse_note)->not->toContain('waiting for filling')
        ->and((string) $order->private_warehouse_note)->toContain($product->code.' ×3 filled on '.$item->jobOrder->reference.', '.$jobOrder->reference);

    $filledSession = \App\Models\Production\ManufactureTaskSession::where('job_order_item_task_id', $carried->tasks()->first()->id)->latest('id')->first();
    expect(fn () => \App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession::make()->action($filledSession, $this->guest->getUser()))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'filled for order');
});

test('a decant that also lists its bottle and cap SKOs is still filled to order from its bulk SKO', function () {
    [, , $shop] = createShop();
    createWarehouse();
    [, $product] = createProduct($shop);
    [, $bottle]  = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $bottleStock = $bottle->orgStocks()->first();
    $product->orgStocks()->attach($bottleStock->id, ['quantity' => 1]);
    $product->update(['code' => $orgStock->code.'-10ml']);
    $product->refresh();

    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-10ML-'.uniqid(), 'name' => 'Fill 10ml']);
    $fill->update(['settings' => ['fills_size' => '10ml'], 'org_stock_id' => null]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'FILL-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 2]));
    $orgStock->update(['quantity_in_locations' => 100, 'quantity_available' => 100]);

    $lines = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());
    expect($product->orgStocks()->count())->toBe(2)
        ->and(\App\Actions\Production\JobOrder\FillToOrder::make()->artefactFor($product)?->settings['fills_size'])->toBe('10ml')
        ->and($lines)->toHaveCount(1)
        ->and((float) $lines[0]->quantity)->toBe(2.0)
        ->and($lines[0]->org_stock_id)->toBe($orgStock->id);
});

test('decants whose bulk oil can not cover the whole order also raise the missing oil as a restock line of the bulk, never tied to the order line', function () {
    [, , $shop] = createShop();
    createWarehouse();
    [, $product] = createProduct($shop);
    $bulk        = $product->orgStocks()->first();
    $perBottle   = (float) $bulk->pivot->quantity ?: 1.0;
    $product->update(['code' => $bulk->code.'-10ml']);

    StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-10ML-'.uniqid(), 'name' => 'Fill 10ml'])
        ->update(['settings' => ['fills_size' => '10ml'], 'org_stock_id' => null]);
    if (!Artefact::where('organisation_id', $shop->organisation_id)->where('org_stock_id', $bulk->id)->exists()) {
        StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BULK-'.uniqid(), 'name' => 'Bulk oil'])
            ->update(['org_stock_id' => $bulk->id]);
    }

    $customer = createCustomer($shop);
    $submit   = function () use ($customer, $product) {
        $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
            'reference'        => 'DECANT-'.uniqid(),
            'date'             => date('Y-m-d'),
            'customer_id'      => $customer->id,
            'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
            'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        ]);
        \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 4]));

        return [$order, collect(\App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh()))];
    };

    $bulk->update(['quantity_in_locations' => 3 * $perBottle, 'quantity_available' => 3 * $perBottle]);
    [$order, $lines] = $submit();
    $fills   = $lines->whereNotNull('transaction_id');
    $restock = $lines->whereNull('transaction_id');
    expect($fills->map(fn ($line) => (float) $line->quantity)->values()->all())->toBe([4.0])
        ->and($restock)->toHaveCount(1)
        ->and((float) $restock->first()->quantity)->toBe($perBottle)
        ->and($restock->first()->org_stock_id)->toBe($bulk->id)
        ->and(\App\Actions\Production\JobOrder\FillToOrder::make()->pendingLines($order)->pluck('id')->sort()->values()->all())->toBe($fills->pluck('id')->sort()->values()->all());

    $bulk->update(['quantity_in_locations' => 4 * $perBottle, 'quantity_available' => 4 * $perBottle]);
    [, $lines] = $submit();
    expect($lines)->toHaveCount(1)
        ->and($lines->whereNull('transaction_id'))->toHaveCount(0);
});

test('decants whose bought oil can not cover the order raise no oil line but tell the supervisors at submit the oil has to be bought', function () {
    [, , $shop] = createShop();
    createWarehouse();
    [, $product] = createProduct($shop);
    $bulk        = $product->orgStocks()->first();
    $perBottle   = (float) $bulk->pivot->quantity ?: 1.0;
    $product->update(['code' => $bulk->code.'-5ml']);
    $bulkArtefactIds = Artefact::where('org_stock_id', $bulk->id)->pluck('id')->all();
    Artefact::whereIn('id', $bulkArtefactIds)->update(['org_stock_id' => null]);
    StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-5ML-'.uniqid(), 'name' => 'Fill 5ml'])
        ->update(['settings' => ['fills_size' => '5ml'], 'org_stock_id' => null]);

    $production = $this->production;
    $employee   = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($production->organisation, array_merge(\App\Models\HumanResources\Employee::factory()->definition(), ['contact_name' => 'Oil Supervisor', 'state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING->value]));
    $employee->jobPositions()->attach($production->organisation->jobPositions()->where('code', 'prod-m')->first()->id, ['group_id' => $production->group_id, 'organisation_id' => $production->organisation_id]);
    $supervisor = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($production->group, array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();
    $supervisor->employees()->attach($employee->id, ['status' => true, 'group_id' => $production->group_id, 'organisation_id' => $production->organisation_id]);
    $supervisor->givePermissionTo("productions_operations.$production->id");
    $supervisor->refresh();

    $customer = createCustomer($shop);
    $submit   = function () use ($customer, $product) {
        $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
            'reference'        => 'BOUGHT-'.uniqid(),
            'date'             => date('Y-m-d'),
            'customer_id'      => $customer->id,
            'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
            'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        ]);
        \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 4]));
        \App\Actions\Ordering\Order\UpdateState\SubmitOrder::make()->action($order->refresh());

        return $order;
    };

    $short = rtrim(rtrim(number_format($perBottle, 3, '.', ''), '0'), '.');
    $bulk->update(['quantity_in_locations' => 3 * $perBottle, 'quantity_available' => 3 * $perBottle]);
    \Illuminate\Support\Facades\Notification::fake();
    $lastItemId = (int) \App\Models\Procurement\PartnerShoppingListItem::max('id');
    $order      = $submit();
    expect(\App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $bulk->id)->whereNull('transaction_id')->where('id', '>', $lastItemId)->count())->toBe(0);
    \Illuminate\Support\Facades\Notification::assertSentTo($supervisor, \App\Notifications\ProductionShortfallNotification::class, fn (\App\Notifications\ProductionShortfallNotification $notification) => $notification->order->is($order)
        && $notification->lines === []
        && $notification->toBuy === [$bulk->code.' '.$bulk->name.': '.$short]
        && str_contains($notification->title(), 'bought oil'));

    $bulk->update(['quantity_in_locations' => 4 * $perBottle, 'quantity_available' => 4 * $perBottle]);
    \Illuminate\Support\Facades\Notification::fake();
    $submit();
    \Illuminate\Support\Facades\Notification::assertNotSentTo($supervisor, \App\Notifications\ProductionShortfallNotification::class);

    Artefact::whereIn('id', $bulkArtefactIds)->update(['org_stock_id' => $bulk->id]);
});

test('a fill product given its SKO after the order was submitted gets its fill line when the order goes to the warehouse', function () {
    [, , $shop] = createShop();
    createWarehouse();
    $shop->update(['settings' => array_replace_recursive($shop->settings ?? [], ['orders' => ['send_before_filled' => false]])]);
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-10ml']);

    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-10ML-'.uniqid(), 'name' => 'Fill 10ml']);
    $fill->update(['settings' => ['fills_size' => '10ml'], 'org_stock_id' => null]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'FILLLATE-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 2]));

    $pivot = \Illuminate\Support\Facades\DB::table('product_has_org_stocks')->where('product_id', $product->id)->first();
    \Illuminate\Support\Facades\DB::table('product_has_org_stocks')->where('product_id', $product->id)->delete();
    expect(\App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh()))->toBe([]);
    \Illuminate\Support\Facades\DB::table('product_has_org_stocks')->insert((array) $pivot);

    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED, 'pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);
    expect(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::make()->action($order->refresh(), []))->toBeNull()
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED)
        ->and($order->private_warehouse_note)->toContain('waiting for filling');

    $line = \App\Models\Procurement\PartnerShoppingListItem::where('transaction_id', $transaction->id)->sole();
    expect((float) $line->quantity)->toBe(2.0)
        ->and($line->org_stock_id)->toBe($orgStock->id);

    $orgStock->update(['state' => \App\Enums\Inventory\OrgStock\OrgStockStateEnum::DISCONTINUING]);
    actingAs($this->guest->getUser());
    $listed = fn () => collect(get(route('grp.org.productions.show.to_produce.list', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()->viewData('page')['props']['data']['data'])->pluck('id')->all();
    expect($listed())->toContain($line->id);

    $transaction->update(['state' => \App\Enums\Ordering\Transaction\TransactionStateEnum::CANCELLED]);
    expect($listed())->not->toContain($line->id);
});

test('a fill line follows its order line: quantity changes, removal and cancelling the order', function () {
    createWarehouse();
    [, , $shop] = createShop();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-50ml']);
    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-50ML-'.uniqid(), 'name' => 'Fill 50ml']);
    $fill->update(['settings' => ['fills_size' => '50ml'], 'org_stock_id' => null]);
    $fill->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'FILLEDIT-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 2]));
    [$line] = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());

    \App\Actions\Ordering\Transaction\UpdateTransaction::make()->action($transaction->fresh(), ['quantity_ordered' => 5]);
    expect((float) $line->refresh()->quantity)->toBe(5.0);

    $jobOrder = \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$line->id])['job_orders'][0];
    $item     = $jobOrder->jobOrderItems()->first();
    ConfirmJobOrder::make()->action($jobOrder);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first()), ['quantity_made' => 2]);
    \App\Actions\Production\JobOrder\CancelJobOrder::make()->action($jobOrder->refresh(), ['mode' => 'cancel', 'kind' => 'other', 'reason' => 'out of bottles'], $this->guest->getUser());

    $rest = \App\Models\Procurement\PartnerShoppingListItem::where('parent_id', $line->id)->first();
    expect($line->refresh()->dismiss_reason)->toBe('filled')
        ->and((float) $line->quantity)->toBe(2.0)
        ->and((float) $rest->quantity)->toBe(3.0)
        ->and($rest->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN)
        ->and(\App\Actions\Production\JobOrder\FillToOrder::make()->pendingLines($order->refresh()))->toHaveCount(1);

    \App\Actions\Ordering\Transaction\UpdateTransaction::make()->action($transaction->fresh(), ['quantity_ordered' => 4]);
    expect((float) $rest->refresh()->quantity)->toBe(2.0);

    \App\Actions\Production\JobOrder\FillToOrder::make()->dismissForCancelledOrder($order->refresh());
    expect($rest->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::DISMISSED)
        ->and($rest->dismiss_reason)->toBe('order cancelled');
});

test('a fill line shows on the board as the bottles for its order and shop, and the job prints a packing slip per order', function () {
    [, , $shop] = createShop();
    createWarehouse();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-100ml']);

    $bulk = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BULK-'.uniqid(), 'name' => 'Bulk oil']);
    $bulk->update(['org_stock_id' => $orgStock->id, 'recommended_batch_size' => 50]);
    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-100ML-'.uniqid(), 'name' => 'Fill 100ml']);
    $fill->update(['settings' => ['fills_size' => '100ml'], 'org_stock_id' => null, 'recommended_batch_size' => 50]);
    $fill->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'SLIP-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 3]));
    [$line] = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());

    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $cardOf          = fn (array $query = []) => collect(get(route('grp.org.productions.show.to_produce.index', [...$routeParameters, ...$query]))->assertOk()->viewData('page')['props']['groups'])
        ->flatMap(fn ($lane) => $lane['items'])
        ->first(fn ($item) => data_get($item, 'id') === $line->id);

    $card = $cardOf();
    expect(data_get($card, 'artefact_id'))->toBe($fill->id)
        ->and(data_get($card, 'stock_code'))->toBe($product->code)
        ->and((bool) data_get($card, 'is_fill'))->toBeTrue()
        ->and(data_get($card, 'is_hitchhiker'))->toBeFalse()
        ->and(data_get($card, 'order_reference'))->toBe($order->reference)
        ->and(data_get($card, 'shop_name'))->toBe($shop->name)
        ->and(data_get($card, 'customer_name'))->toBe($customer->name)
        ->and($cardOf(['filter' => ['global' => $order->reference]]))->not->toBeNull();

    $order->update(['submitted_at' => now()->subDays(3)]);
    expect((int) data_get($cardOf(), 'order_waiting_days'))->toBe(3);

    $blocked = \App\Actions\Production\PartnerShippingList\GetOrdersBlockedByProduction::make();
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED, 'pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::UNPAID]);
    $unpaidCount = $blocked->handle($shop);
    $order->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);
    expect($blocked->handle($shop))->toBe($unpaidCount + 1)
        ->and($blocked->notice($this->organisation)['route']['parameters'])->toMatchArray(['production' => $this->production->slug, 'blocking' => '1']);
    $order->update(['submitted_at' => now()]);
    expect($blocked->handle($shop))->toBe($unpaidCount);
    $order->update(['submitted_at' => now()->subDays(3)]);

    $jobOrder = \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$line->id])['job_orders'][0];
    expect($jobOrder->jobOrderItems()->first()->displayName())->toContain($order->reference)->toContain($shop->name);

    if ($jobOrder->refresh()->state === \App\Enums\Production\JobOrder\JobOrderStateEnum::IN_PROCESS) {
        \App\Actions\Production\JobOrder\ConfirmJobOrder::make()->action($jobOrder);
    }
    $fillTaskId = $jobOrder->jobOrderItems()->first()->tasks()->value('id');
    $floorTask  = collect(get(route('grp.org.productions.show.floor', $routeParameters))->assertOk()->viewData('page')['props']['tasks'])->firstWhere('id', $fillTaskId);
    expect(data_get($floorTask, 'order_waiting_days'))->toBe(3);

    $slips = \App\Actions\Production\JobOrder\FillToOrder::make()->slips($jobOrder);
    expect($slips)->toHaveCount(1)
        ->and($slips[0]['order']->id)->toBe($order->id)
        ->and($slips[0]['lines']->all())->toBe([['code' => $product->code, 'name' => $product->name, 'quantity' => 3.0]]);

    $order->update(['company_name' => 'Slip Company Ltd', 'contact_name' => 'Slip Contact']);
    $slips = \App\Actions\Production\JobOrder\FillToOrder::make()->slips($jobOrder);
    expect($slips[0]['deliver_to'])->toBe('Slip Company Ltd, Slip Contact')
        ->and(view('production.fill-packing-slips', ['jobOrder' => $jobOrder, 'slips' => $slips, 'printedAt' => 'now'])->render())
        ->toContain('Deliver to')->toContain('Slip Company Ltd, Slip Contact');

    get(route('grp.org.productions.show.operations.job-orders.packing_slips', [...$routeParameters, $jobOrder->slug]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('job orders from to-produce refuse ids beyond the integer range', function () {
    expect(fn () => \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [1792585086231]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('an order line whose step is set to assign automatically goes straight to a job for that artisan, one job per order, and follows the order until started', function () {
    createWarehouse();
    [, , $shop] = createShop();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-333ml']);
    $step = stepTestManufactureTask($this->production, 'FILLH-'.uniqid(), 'Filling to order');
    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-333ML-'.uniqid(), 'name' => 'Fill 333ml']);
    $fill->update(['settings' => ['fills_size' => '333ml'], 'org_stock_id' => null]);
    $fill->manufactureTasks()->sync([$step->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $filler = dayPlanOperator($this->organisation);
    expect(fn () => \App\Actions\Production\ManufactureTask\UpdateManufactureTask::make()->action($step, ['auto_assign_to' => 'employee:999999999']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    \App\Actions\Production\ManufactureTask\UpdateManufactureTask::make()->action($step, ['auto_assign_to' => 'employee:'.$filler->id]);
    expect($step->refresh()->data['auto_assign'])->toEqual(['type' => 'employee', 'id' => $filler->id]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'AUTO-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 3]));
    [$line] = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());

    $jobOrders = \App\Actions\Production\PartnerShippingList\AssignToProduceLinesAutomatically::run($order);
    expect($jobOrders)->toHaveCount(1)
        ->and($jobOrders[0]->employee_id)->toBe($filler->id)
        ->and($jobOrders[0]->data['auto_assigned'])->toBeTrue()
        ->and($line->refresh()->job_order_id)->toBe($jobOrders[0]->id)
        ->and((int) $jobOrders[0]->jobOrderItems()->first()->quantity)->toBe(3)
        ->and(\App\Actions\Production\PartnerShippingList\AssignToProduceLinesAutomatically::run($order))->toBeEmpty();

    \App\Actions\Ordering\Transaction\UpdateTransaction::make()->action($transaction->fresh(), ['quantity_ordered' => 5]);
    $newJob = \App\Models\Production\JobOrder::where('employee_id', $filler->id)->where('id', '>', $jobOrders[0]->id)->where('data->auto_assigned', true)->latest('id')->first();
    expect($jobOrders[0]->refresh()->state)->toBe(\App\Enums\Production\JobOrder\JobOrderStateEnum::NOT_RECEIVED)
        ->and($newJob)->not->toBeNull()
        ->and((int) $newJob->jobOrderItems()->first()->quantity)->toBe(5)
        ->and(\Illuminate\Support\Carbon::parse($newJob->date)->equalTo(\Illuminate\Support\Carbon::parse($jobOrders[0]->refresh()->date)))->toBeTrue();

    ConfirmJobOrder::make()->action($newJob);
    StartManufactureTaskSession::make()->action($this->guest->getUser(), $newJob->jobOrderItems()->first()->tasks()->first());
    \App\Actions\Ordering\Transaction\UpdateTransaction::make()->action($transaction->fresh(), ['quantity_ordered' => 6]);
    $extraLine = \App\Models\Procurement\PartnerShoppingListItem::where('transaction_id', $transaction->id)->where('id', '!=', $line->id)->first();
    expect($newJob->refresh()->data)->not->toHaveKey('cancellation')
        ->and((float) $extraLine->quantity)->toBe(1.0)
        ->and($extraLine->job_order_id)->not->toBeNull()->not->toBe($newJob->id);

    $extraJob = \App\Models\Production\JobOrder::find($extraLine->job_order_id);
    \App\Actions\Production\JobOrder\CancelJobOrder::make()->action($extraJob, ['mode' => 'backlog', 'kind' => 'missing_label'], $this->guest->getUser());
    \App\Actions\Ordering\Transaction\UpdateTransaction::make()->action($transaction->fresh(), ['quantity_ordered' => 7]);
    expect((float) $extraLine->refresh()->quantity)->toBe(2.0)
        ->and($extraLine->job_order_id)->toBeNull();

    \App\Actions\Production\JobOrder\FillToOrder::make()->dismissForCancelledOrder($order->refresh());
    expect($extraJob->refresh()->state)->toBe(\App\Enums\Production\JobOrder\JobOrderStateEnum::NOT_RECEIVED)
        ->and($extraLine->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::DISMISSED)
        ->and($newJob->refresh()->data)->not->toHaveKey('cancellation');

    \App\Actions\Production\ManufactureTask\UpdateManufactureTask::make()->action($step, ['auto_assign_to' => null]);
    expect($step->refresh()->data)->not->toHaveKey('auto_assign');
});

test('a simple board has no preparing or assigned lane and gives a dragged card to whoever moved it', function () {
    $production = StoreProduction::make()->action($this->organisation, ['code' => 'SMPL'.rand(100, 999), 'name' => 'One person factory']);
    $production->update(['settings' => array_merge($production->settings ?? [], ['simple_board' => true])]);

    $stock = \App\Actions\Goods\Stock\StoreStock::make()->action(
        $this->group,
        array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE])
    );
    $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['quantity_in_locations' => 0]);
    StoreArtefact::make()->action($production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'SMPL-'.rand(1000, 9999), 'name' => 'Simple board tea', 'org_stock_id' => $orgStock->id]);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stock->id,
        'org_stock_id'    => $orgStock->id,
        'quantity'        => 5,
        'preparing_at'    => now(),
    ]);

    $user            = $this->guest->getUser();
    $routeParameters = [$this->organisation->slug, $production->slug];
    $lanes           = fn () => collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))->assertOk()->viewData('page')['props']['groups'])
        ->mapWithKeys(fn ($lane) => [$lane['label'] => collect($lane['items'])->pluck('id')->all()]);
    actingAs($user);

    expect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))->viewData('page')['props']['simpleBoard'])->toBeTrue()
        ->and($lanes()['Backlog'])->toBe([$line->id])
        ->and($lanes()['Preparing'])->toBe([]);

    \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.store', $routeParameters), ['ids' => [$line->id], 'assign_to_me' => true])
        ->assertSessionHasErrors('assign_to_me');
    expect($line->refresh()->job_order_id)->toBeNull();

    $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
    $modelData['worker_number']   = 'W'.rand(1000, 9999);
    $modelData['alias']           = 'Alias '.rand(1000, 9999);
    $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
    $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
    $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
    $mover = StoreEmployee::make()->action($this->organisation, $modelData);
    $user->employees()->attach($mover->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);

    try {
        \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.store', $routeParameters), ['ids' => [$line->id], 'assign_to_me' => true])
            ->assertSessionHasNoErrors();

        $jobOrder = \App\Models\Production\JobOrder::find($line->refresh()->job_order_id);
        expect($jobOrder->employee_id)->toBe($mover->id)
            ->and($lanes()['Producing'])->toBe([$line->id])
            ->and($lanes()['Assigned'])->toBe([]);

        $twoBatches = \App\Models\Procurement\PartnerShoppingListItem::create([
            'group_id'        => $this->group->id,
            'organisation_id' => $this->organisation->id,
            'stock_id'        => $stock->id,
            'org_stock_id'    => $orgStock->id,
            'quantity'        => 36,
        ]);
        \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.store', $routeParameters), ['ids' => [$twoBatches->id], 'assign_to_me' => true, 'runs' => [
            $twoBatches->id => [
                ['quantity' => 16, 'batch_code' => 'TEA-A', 'expiry_date' => '2027-06-30'],
                ['quantity' => 20, 'batch_code' => 'TEA-B', 'expiry_date' => '2027-09-30'],
            ],
        ]])->assertSessionHasNoErrors();

        $batches = \App\Models\Production\JobOrder::find($twoBatches->refresh()->job_order_id)->jobOrderItems()->orderBy('id')->get();
        expect($batches->map(fn ($jobLine) => [$jobLine->data['demand_skos'], $jobLine->data['batch_code'], $jobLine->data['expiry_date']])->all())
            ->toBe([[16, 'TEA-A', '2027-06-30'], [20, 'TEA-B', '2027-09-30']])
            ->and(\App\Models\Procurement\PartnerShoppingListItem::where('parent_id', $twoBatches->id)->exists())->toBeFalse();

        $short = \App\Models\Procurement\PartnerShoppingListItem::create([
            'group_id'        => $this->group->id,
            'organisation_id' => $this->organisation->id,
            'stock_id'        => $stock->id,
            'org_stock_id'    => $orgStock->id,
            'quantity'        => 36,
        ]);
        \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.store', $routeParameters), ['ids' => [$short->id], 'assign_to_me' => true, 'runs' => [
            $short->id => [['quantity' => 16, 'batch_code' => 'TEA-C'], ['quantity' => 10, 'batch_code' => 'TEA-D']],
        ]])->assertSessionHasNoErrors();

        $stillToMake = \App\Models\Procurement\PartnerShoppingListItem::where('parent_id', $short->id)->sole();
        expect((float) $short->refresh()->quantity)->toBe(26.0)
            ->and($short->job_order_id)->not->toBeNull()
            ->and((float) $stillToMake->quantity)->toBe(10.0)
            ->and($stillToMake->job_order_id)->toBeNull()
            ->and($lanes()['Backlog'])->toContain($stillToMake->id);

        $leftOverCard = collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))->viewData('page')['props']['groups'][0]['items'])
            ->firstWhere('id', $stillToMake->id);
        expect($leftOverCard)->not->toHaveKey('pipeline')
            ->and($leftOverCard['is_hitchhiker'])->toBeFalse();

        $production->update(['settings' => array_merge($production->settings, ['simple_board' => false])]);
        expect($lanes()['Assigned'])->toContain($line->id)
            ->and($lanes()['Producing'])->toBe([]);
    } finally {
        $user->employees()->detach($mover->id);
    }
});

test('a simple board finishes a producing card dropped on Done and receives it into the factory', function () {
    $production = StoreProduction::make()->action($this->organisation, ['code' => 'SMPD'.rand(100, 999), 'name' => 'One person factory done']);
    $production->update(['settings' => array_merge($production->settings ?? [], ['simple_board' => true])]);

    $stock = \App\Actions\Goods\Stock\StoreStock::make()->action(
        $this->group,
        array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE])
    );
    $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['quantity_in_locations' => 0]);
    $artefact = StoreArtefact::make()->action($production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'SMPD-'.rand(1000, 9999), 'name' => 'Simple board done tea', 'org_stock_id' => $orgStock->id]);
    $teaPouches = stepTestManufactureTask($production, 'TEA', 'Tea pouches');
    \App\Actions\Production\Artefact\AttachManufactureTaskToArtefact::make()->action($artefact, ['manufacture_task_id' => $teaPouches->id]);
    foreach (\App\Models\Production\ArtefactManufactureTask::where('artefact_id', $artefact->id)->get() as $step) {
        $step->manufactureTask->update(['is_piece_rate' => true]);
        \App\Actions\Production\Artefact\SetArtefactStepTarget::run($artefact, $step, 60);
    }

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stock->id,
        'org_stock_id'    => $orgStock->id,
        'quantity'        => 5,
    ]);

    $warehouse       = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'WH-SD'.rand(100, 999), 'name' => 'Simple board warehouse']);
    $area            = \App\Actions\Inventory\WarehouseArea\StoreWarehouseArea::make()->action($warehouse, ['code' => 'A-SD'.rand(100, 999), 'name' => 'Simple board area']);
    $factoryLocation = \App\Actions\Inventory\Location\StoreLocation::make()->action($area, ['code' => 'L-SD'.rand(100, 999), 'name' => 'Production room'] + \App\Models\Inventory\Location::factory()->definition());

    $user            = $this->guest->getUser();
    $routeParameters = [$this->organisation->slug, $production->slug];
    $lanes           = fn () => collect(get(route('grp.org.productions.show.to_produce.index', $routeParameters))->assertOk()->viewData('page')['props']['groups'])
        ->mapWithKeys(fn ($lane) => [$lane['label'] => collect($lane['items'])->pluck('id')->all()]);
    actingAs($user);

    $modelData = Employee::factory()->make(['organisation_id' => $this->organisation->id])->toArray();
    $modelData['worker_number']   = 'W'.rand(1000, 9999);
    $modelData['alias']           = 'Alias '.rand(1000, 9999);
    $modelData['type']            = \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE;
    $modelData['employment_type'] = \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME;
    $modelData['state']           = \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING;
    $mover = StoreEmployee::make()->action($this->organisation, $modelData);
    $user->employees()->attach($mover->id, ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id]);

    try {
        \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.store', $routeParameters), ['ids' => [$line->id], 'assign_to_me' => true])
            ->assertSessionHasNoErrors();
        $jobOrder = \App\Models\Production\JobOrder::find($line->refresh()->job_order_id);
        $cards    = ['cards' => [['job_order_id' => $jobOrder->id, 'artefact_id' => $artefact->id]]];

        \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.finish', $routeParameters), $cards)
            ->assertSessionHasErrors('job_order');
        expect($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::IN_PROCESS)
            ->and(ManufactureTaskSession::whereIn('job_order_item_task_id', $jobOrder->jobOrderItems()->first()->tasks()->pluck('id'))->exists())->toBeFalse();

        $production->update(['factory_location_id' => $factoryLocation->id]);
        \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.finish', $routeParameters), $cards)
            ->assertSessionHasNoErrors();

        $jobLine = $jobOrder->jobOrderItems()->with('tasks')->sole();
        expect($jobOrder->refresh()->state)->toBe(JobOrderStateEnum::RECEIVED)
            ->and($jobLine->isFinished())->toBeTrue()
            ->and((float) $jobLine->quantity_received)->toBe((float) $jobLine->quantity)
            ->and(ManufactureTaskSession::where('job_order_item_task_id', $jobLine->tasks->first()->id)->sole()->user_id)->toBe($user->id)
            ->and((float) ManufactureTaskSession::where('job_order_item_task_id', $jobLine->tasks->first()->id)->sole()->standard_rate)->toBe(60.0)
            ->and(ManufactureTaskSession::where('job_order_item_task_id', $jobLine->tasks->first()->id)->sole()->paidHours())->toEqual(0)
            ->and(\App\Models\Inventory\LocationOrgStock::where('location_id', $factoryLocation->id)->where('org_stock_id', $orgStock->id)->exists())->toBeTrue()
            ->and($lanes()['Done'])->not->toBeEmpty()
            ->and($lanes()['Producing'])->toBe([]);
        get(route('grp.org.productions.show.artisans.index', $routeParameters))->assertOk();

        $production->update(['settings' => array_merge($production->settings, ['simple_board' => false])]);
        \Pest\Laravel\post(route('grp.org.productions.show.to_produce.job_orders.finish', $routeParameters), $cards)
            ->assertSessionHasErrors('job_order');
    } finally {
        $user->employees()->detach($mover->id);
    }
});

test('a backlog card carries the sales forecast of its SKO', function () {
    $stocks    = [\App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]))];
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    \App\Models\Production\Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FCST-01', 'name' => 'Forecast line'])->update(['org_stock_id' => $orgStocks[0]->id]);
    $orgStocks[0]->update(['quantity_in_locations' => 0, 'quantity_available' => 0]);
    $orgStocks[0]->stats()->update(['predicted_daily_usage' => 2.5, 'days_of_cover' => 0]);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $stocks[0]->id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 5,
    ]);

    actingAs($this->guest->getUser());
    $card = collect(collect(get(route('grp.org.productions.show.to_produce.index', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()->viewData('page')['props']['groups'])
        ->firstWhere('label', 'Backlog')['items'])->firstWhere('id', $line->id);

    expect($card['stock_cover']['daily_usage'])->toBe(2.5)
        ->and($card['stock_cover']['days'])->toBe(0.0)
        ->and($card['quarterly_usage'])->toBeArray()
        ->and($card)->toHaveKey('stock_in_locations');
});

test('a backlog card and a job whose recipe uses a product made here flag what stock cannot cover, net of that product\'s surplus in production (HELP-4837)', function () {
    $newMade = function (string $code) {
        $stock    = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
        $orgStock = createOrgStocks($this->organisation, [$stock])[0];
        $orgStock->update(['packed_in' => 16, 'quantity_in_locations' => 0, 'quantity_available' => 0]);

        return StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => $code, 'name' => $code, 'org_stock_id' => $orgStock->id]);
    };
    $recipe = fn (\App\Models\Production\Artefact $artefact, int $rawMaterialId) => \App\Actions\Production\Artefact\SetArtefactsRecipe::make()->action($this->production, ['artefacts' => [$artefact->id], 'steps' => [
        ['manufacture_task_id' => $this->manufactureTask->id, 'position' => 1, 'units_per_artefact' => 1, 'waits_for' => [], 'raw_materials' => [['raw_material_id' => $rawMaterialId, 'quantity_per_unit' => 1]]],
    ]]);
    $suffix = (string) rand(1000, 9999);
    $bomb   = $newMade('JBBT'.$suffix);
    $puck   = $newMade('PUCKT'.$suffix);
    $bomb->orgStock->update(['quantity_available' => 1]);

    $bombMaterial = StoreRawMaterial::make()->action($this->production, [
        'type'         => RawMaterialTypeEnum::STOCK->value,
        'code'         => 'JBBT'.$suffix,
        'description'  => 'Jumbo bath bomb',
        'unit'         => RawMaterialUnitEnum::UNIT->value,
        'org_stock_id' => $bomb->org_stock_id,
    ]);
    $recipe($puck, $bombMaterial->id);

    $line = \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $puck->orgStock->stock_id,
        'org_stock_id'    => $puck->org_stock_id,
        'quantity'        => 3,
    ]);
    $card = fn () => collect(collect(get(route('grp.org.productions.show.to_produce.index', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()->viewData('page')['props']['groups'])
        ->firstWhere('label', 'Backlog')['items'])->firstWhere('id', $line->id);

    expect($card()['ingredient_shortfalls'])->toBe([]);

    $recipe($bomb, $this->rawMaterial->id);
    expect($card()['ingredient_shortfalls'])->toHaveCount(1)
        ->and($card()['ingredient_shortfalls'][0])->toMatchArray([
            'code'          => $bomb->orgStock->code,
            'artefact_id'   => $bomb->id,
            'is_made_here'  => true,
            'needed_pieces' => 48.0,
            'short_skos'    => 2,
            'waiting_for'   => [],
        ]);

    $bombJob = \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, ['reason' => 'stock', 'lines' => [['artefact_id' => $bomb->id, 'quantity' => 1]]]);
    expect($card()['ingredient_shortfalls'][0])->toMatchArray(['short_skos' => 1, 'not_in_stock_skos' => 2, 'waiting_for' => [$bombJob->reference]]);

    \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $bomb->orgStock->stock_id,
        'org_stock_id'    => $bomb->org_stock_id,
        'partner_organisation_id' => $this->organisation->id,
        'quantity'        => 1,
        'job_order_id'    => $bombJob->id,
    ]);
    expect($card()['ingredient_shortfalls'][0])->toMatchArray(['short_skos' => 2, 'waiting_for' => []]);

    $bomb->orgStock->update(['quantity_available' => 0]);
    $puckJob     = \App\Actions\Production\JobOrder\StoreManualJobOrder::make()->action($this->production, ['reason' => 'stock', 'lines' => [['artefact_id' => $puck->id, 'quantity' => 1]]]);
    $puckJobLine = $puckJob->jobOrderItems()->first();
    expect(\App\Actions\Production\JobOrder\GetMadeIngredientShortfalls::run($this->production)['job_items'][$puckJobLine->id][0])->toMatchArray(['short_skos' => 1]);

    $puckJobLine->tasks()->update(['state' => \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::DONE]);
    expect(\App\Actions\Production\JobOrder\GetMadeIngredientShortfalls::run($this->production)['job_items'])->not->toHaveKey($puckJobLine->id);
});

test('an order short of a product made in-house tells the floor supervisors, and nobody once the line is already on a job', function () {
    [, , $shop] = createShop();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-short']);
    if (!Artefact::where('organisation_id', $shop->organisation_id)->where('org_stock_id', $orgStock->id)->exists()) {
        StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'SHORT-01', 'name' => 'Short'])
            ->update(['org_stock_id' => $orgStock->id]);
    }
    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'SHORT-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 3]));
    $orgStock->update(['quantity_in_locations' => 2, 'quantity_available' => 2]);
    $lines = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());
    expect($lines)->toHaveCount(1);

    $production   = Artefact::where('org_stock_id', $orgStock->id)->first()->production;
    $staffOf      = function (string $name, ?string $positionCode) use ($production) {
        $employee = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($production->organisation, array_merge(\App\Models\HumanResources\Employee::factory()->definition(), ['contact_name' => $name, 'state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING->value]));
        if ($positionCode) {
            $employee->jobPositions()->attach($production->organisation->jobPositions()->where('code', $positionCode)->first()->id, ['group_id' => $production->group_id, 'organisation_id' => $production->organisation_id]);
        }
        $user = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($production->group, array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();
        $user->employees()->attach($employee->id, ['status' => true, 'group_id' => $production->group_id, 'organisation_id' => $production->organisation_id]);
        $user->givePermissionTo("productions_operations.$production->id");

        return $user->refresh();
    };
    $supervisor = $staffOf('Shortfall Supervisor', 'prod-m');
    $picker     = $staffOf('Shortfall Picker', null);

    \Illuminate\Support\Facades\Notification::fake();
    \App\Actions\Production\PartnerShippingList\NotifyProductionShortfall::run($order, [$lines[0]->id]);
    \Illuminate\Support\Facades\Notification::assertSentTo($supervisor, \App\Notifications\ProductionShortfallNotification::class, fn (\App\Notifications\ProductionShortfallNotification $notification) => $notification->lines === [$orgStock->code.' '.$orgStock->name.': 1']
        && str_contains($notification->url(), 'to-produce'));
    \Illuminate\Support\Facades\Notification::assertNotSentTo($picker, \App\Notifications\ProductionShortfallNotification::class);

    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-SHORT-'.uniqid(), 'name' => 'Fill short']);
    $fill->update(['settings' => ['fills_size' => 'short'], 'org_stock_id' => null]);
    \Illuminate\Support\Facades\Notification::fake();
    expect(\App\Actions\Production\PartnerShippingList\NotifyProductionShortfall::run($order, [$lines[0]->id]))->toBe(0);
    $fill->update(['settings' => []]);

    $lines[0]->update(['job_order_id' => \App\Actions\Production\JobOrder\StoreJobOrder::make()->action($production, [])->id]);
    \Illuminate\Support\Facades\Notification::fake();
    expect(\App\Actions\Production\PartnerShippingList\NotifyProductionShortfall::run($order, [$lines[0]->id]))->toBe(0);
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

test('an order held for filling tells staff why on its page, and staff can still send it anyway', function () {
    [, , $shop] = createShop();
    createWarehouse();
    $shop->update(['settings' => array_replace_recursive($shop->settings ?? [], ['orders' => ['send_before_filled' => false]])]);
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-10ml']);

    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-10ML-'.uniqid(), 'name' => 'Fill 10ml']);
    $fill->update(['settings' => ['fills_size' => '10ml'], 'org_stock_id' => null]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'FILLHOLD-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 2]));
    $orgStock->update(['quantity_in_locations' => 100, 'quantity_available' => 100]);
    \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED, 'pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);

    $sendToWarehouse = \App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::make();
    expect($sendToWarehouse->blockedReason($order->refresh()))->toBe('waiting for filling: '.$product->code);

    actingAs($this->guest->getUser());
    $this->patch(route('grp.models.order.state.in-warehouse', $order->id))->assertSessionHasNoErrors();
    expect($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED);

    $this->patch(route('grp.models.order.state.in-warehouse', $order->id), ['despite_hold' => true])->assertSessionHasNoErrors();
    expect($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::IN_WAREHOUSE)
        ->and($order->private_warehouse_note)->toContain(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::SENT_DESPITE_HOLD_MARKER.' (waiting for filling: '.$product->code.')')
        ->and(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::heldReason($order->private_warehouse_note))->toBeNull()
        ->and($sendToWarehouse->blockedReason($order))->toBeNull();
});

test('by default an order goes to the warehouse while its bottles are filled, and the filled note reaches its delivery note (HELP-4985)', function () {
    [, , $shop] = createShop();
    createWarehouse();
    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($shop, ['send_orders_before_filled' => true]);
    expect(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::sendsBeforeFilled($shop->refresh()))->toBeTrue();
    [, $product] = createProduct($shop);
    $orgStock    = $product->orgStocks()->first();
    $product->update(['code' => $orgStock->code.'-10ml']);

    $fill = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'FILL-10ML-'.uniqid(), 'name' => 'Fill 10ml']);
    $fill->update(['settings' => ['fills_size' => '10ml'], 'org_stock_id' => null]);
    $fill->manufactureTasks()->sync([$this->manufactureTask->id => ['position' => 1, 'units_per_artefact' => 1]]);

    $customer = createCustomer($shop);
    $order    = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'FILLSEND-'.uniqid(),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->refresh()->historicAsset, array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => 2]));
    $orgStock->update(['quantity_in_locations' => 100, 'quantity_available' => 100]);
    $lines = \App\Actions\Production\PartnerShippingList\StoreToProduceItemsFromOrder::run($order->refresh());
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::SUBMITTED, 'pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);

    expect(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::make()->blockedReason($order->refresh()))->toBeNull();
    $deliveryNote = \App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::make()->action($order, []);
    expect($deliveryNote)->not->toBeNull()
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::IN_WAREHOUSE)
        ->and($deliveryNote->private_warehouse_note)->toContain(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::TO_FILL_MARKER.' '.$product->code)
        ->and($lines[0]->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::OPEN);

    $jobOrder = \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$lines[0]->id])['job_orders'][0];
    $item     = $jobOrder->jobOrderItems()->first();
    ConfirmJobOrder::make()->action($jobOrder);
    CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $item->tasks()->first()), ['quantity_made' => 2]);

    expect($lines[0]->refresh()->state)->toBe(\App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum::DISMISSED)
        ->and($deliveryNote->refresh()->private_warehouse_note)->toContain($product->code.' ×2 filled on '.$jobOrder->reference);

    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($shop, ['send_orders_before_filled' => false]);
    expect(\App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse::sendsBeforeFilled($shop->refresh()))->toBeFalse();
    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($shop, ['send_orders_before_filled' => true]);
});

test('to produce board query count does not grow with its job cards', function () {
    $stocks    = createStocks($this->group);
    $orgStocks = createOrgStocks($this->organisation, [$stocks[0]]);
    Artefact::where('production_id', $this->production->id)->where('org_stock_id', $orgStocks[0]->id)->update(['org_stock_id' => null]);
    $made = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'QCOUNT-01', 'name' => 'Query count']);
    $made->update(['org_stock_id' => $orgStocks[0]->id]);

    $newLine = fn () => \App\Models\Procurement\PartnerShoppingListItem::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'stock_id'        => $orgStocks[0]->stock_id,
        'org_stock_id'    => $orgStocks[0]->id,
        'quantity'        => 5,
    ]);
    $newJobCard = function () use ($newLine) {
        $jobOrder = \App\Actions\Production\PartnerShippingList\StoreJobOrdersFromToProduceItems::make()->action($this->production, [$newLine()->id])['job_orders'][0];
        ConfirmJobOrder::make()->action($jobOrder);
        CloseManufactureTaskSession::make()->action(StartManufactureTaskSession::make()->action($this->guest->getUser(), $jobOrder->jobOrderItems()->first()->tasks()->first()), ['quantity_made' => 1]);

        return $jobOrder;
    };

    $newLine();
    $jobOrders = [$newJobCard()];
    actingAs($this->guest->getUser()->fresh());
    $routeParameters = [$this->organisation->slug, $this->production->slug];
    $boardQueries    = function () use ($routeParameters) {
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $props = get(route('grp.org.productions.show.to_produce.index', $routeParameters))->assertOk()->viewData('page')['props'];
        $count = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        return [$count, $props];
    };

    $boardQueries();
    [$queriesWithOne, $props] = $boardQueries();
    $jobCards = fn (array $props, array $jobOrders) => collect($props['groups'])->flatMap(fn ($lane) => $lane['items'])->whereIn('job_order_id', collect($jobOrders)->pluck('id'))->count();
    expect($jobCards($props, $jobOrders))->toBe(1)
        ->and($props['data'])->toBeNull();

    $jobOrders[] = $newJobCard();
    $jobOrders[] = $newJobCard();
    [$queriesWithThree, $props] = $boardQueries();

    expect($jobCards($props, $jobOrders))->toBe(3)
        ->and($queriesWithThree)->toBe($queriesWithOne);

    $made->update(['org_stock_id' => null]);
    \App\Models\Procurement\PartnerShoppingListItem::where('org_stock_id', $orgStocks[0]->id)->forceDelete();
    foreach ($jobOrders as $jobOrder) {
        $taskIds = \App\Models\Production\JobOrderItemTask::where('job_order_id', $jobOrder->id)->pluck('id');
        ManufactureTaskSession::whereIn('job_order_item_task_id', $taskIds)->delete();
        \App\Models\Production\JobOrderItemTask::whereIn('id', $taskIds)->delete();
        $jobOrder->jobOrderItems()->forceDelete();
        $jobOrder->forceDelete();
    }
});
