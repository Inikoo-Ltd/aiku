<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 25 Nov 2024 11:48:10 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Production\Artefact\StoreArtefact;
use App\Actions\Production\Artefact\MoveArtefactsToDepartment;
use App\Actions\Production\ArtefactDepartment\StoreArtefactDepartment;
use App\Actions\Production\Artefact\MoveArtefactsToFamily;
use App\Actions\Production\Artefact\SetArtefactsState;
use App\Actions\Production\Artefact\SetArtefactState;
use App\Actions\Production\Artefact\SetArtefactsBatchSize;
use App\Actions\Production\Artefact\SetArtefactsRecipe;
use App\Actions\Production\ArtefactFamily\Hydrators\ArtefactFamilyHydrateArtefacts;
use App\Actions\Production\Artefact\UI\IndexArtefacts;
use App\Actions\Production\ArtefactFamily\AssignArtefactsToFamiliesFromOrgStockFamilies;
use App\Actions\Production\ArtefactFamily\DeleteArtefactFamily;
use App\Actions\Production\ArtefactFamily\MoveArtefactFamiliesToDepartment;
use App\Actions\Production\ArtefactFamily\StoreArtefactFamily;
use App\Models\Production\ArtefactFamily;
use App\Models\Production\ArtefactDepartment;
use App\Actions\Production\JobOrder\ConfirmJobOrder;
use App\Actions\Production\JobOrder\StoreJobOrder;
use App\Actions\Production\ManufactureTask\StoreManufactureTask;
use App\Actions\Production\Artefact\AttachManufactureTaskToArtefact;
use App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\RecipeStepRawMaterial;
use App\Actions\Production\JobOrderItem\StoreJobOrderItem;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Actions\Production\Production\StoreProduction;
use App\Actions\Production\RawMaterial\StoreRawMaterial;
use App\Enums\Production\ManufactureTask\ManufactureTaskOperativeRewardAllowanceTypeEnum;
use App\Enums\Production\ManufactureTask\ManufactureTaskOperativeRewardTermsEnum;
use App\Enums\Production\RawMaterial\RawMaterialStateEnum;
use App\Enums\Production\RawMaterial\RawMaterialTypeEnum;
use App\Enums\Production\RawMaterial\RawMaterialUnitEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Models\Production\Artefact;
use App\Enums\UI\Production\ArtefactsTabsEnum;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\ManufactureTask;
use App\Models\Production\Production;
use App\Models\Production\RawMaterial;
use Config;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\delete;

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

test('artefacts with nothing sold in three years go dormant and wake up when they sell again', function () {
    $repair = \App\Actions\Maintenance\Production\RepairDormantArtefacts::make();
    $since  = now()->subMonths(36)->toDateTimeString();

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'DORM-01', 'name' => 'Dormant candidate']);
    $artefact->update(['state' => ArtefactStateEnum::ACTIVE, 'created_at' => now()->subYears(4)]);
    expect($repair->toPark($this->production, $since)->pluck('id')->all())->toContain($artefact->id);

    $repair->handle($artefact, ArtefactStateEnum::DORMANT);
    expect($artefact->refresh()->state)->toBe(ArtefactStateEnum::DORMANT)
        ->and($repair->toWake($this->production, $since)->count())->toBe(0);

    $made = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'DORM-02', 'name' => 'Made but never sold']);
    $made->update(['state' => ArtefactStateEnum::ACTIVE]);
    StoreJobOrderItem::make()->action(StoreJobOrder::make()->action($this->production, []), ['artefact_id' => $made->id, 'quantity' => 1]);
    expect($repair->toPark($this->production, $since)->pluck('id')->all())->not->toContain($made->id);

    list($organisation, $user, $shop) = createShop();
    [$orgStocks, $product] = createProduct($shop);
    $orgStock = $product->orgStocks()->first();
    if (!$orgStock) {
        $orgStock = $orgStocks[0];
        $product->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
    }
    $artefact->update(['org_stock_id' => $orgStock->id]);

    $invoice = \App\Actions\Accounting\Invoice\StoreInvoice::make()->action(createCustomer($shop), \App\Models\Accounting\Invoice::factory()->definition());
    \App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 10,
        'net_amount'      => 10,
    ]);

    expect($repair->toWake($this->production, $since)->pluck('id')->all())->toBe([$artefact->id])
        ->and($repair->toPark($this->production, $since)->pluck('id')->all())->not->toContain($artefact->id);

    $this->artisan('repair:dormant_artefacts', ['production' => $this->production->slug, '--fix' => true])->assertExitCode(0);
    expect($artefact->refresh()->state)->toBe(ArtefactStateEnum::ACTIVE);
});

test('repair assigns artefacts to families mirroring their org stock family', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'FAMDEP', 'name' => 'Family department']);

    $stockFamily = \App\Actions\Goods\StockFamily\StoreStockFamily::make()->action(
        $this->group,
        \App\Models\Goods\StockFamily::factory()->definition()
    );
    $stock = \App\Actions\Goods\Stock\StoreStock::make()->action(
        $stockFamily,
        array_merge(\App\Models\Goods\Stock::factory()->definition(), [
            'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE
        ])
    );
    $orgStockFamily = \App\Actions\Inventory\OrgStockFamily\StoreOrgStockFamily::make()->action($this->organisation, $stockFamily, []);
    $orgStock       = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($orgStockFamily, $stock);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'FAMART1',
        'name'                   => 'Artefact with org stock family',
        'org_stock_id'           => $orgStock->id,
        'artefact_department_id' => $department->id,
    ]);

    $orphan = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'FAMART2',
        'name'                   => 'Artefact without org stock',
        'artefact_department_id' => $department->id,
    ]);

    $dryRun = AssignArtefactsToFamiliesFromOrgStockFamilies::make()->handle();
    expect($dryRun['families_created'])->toBe(1)
        ->and($artefact->refresh()->artefact_family_id)->toBeNull();

    $result = AssignArtefactsToFamiliesFromOrgStockFamilies::make()->handle(true);
    expect($result['families_created'])->toBe(1)
        ->and($result['artefacts_assigned'])->toBe(1);

    $family = ArtefactFamily::where('org_stock_family_id', $orgStockFamily->id)->first();
    expect($family)->not->toBeNull()
        ->and($family->artefact_department_id)->toBe($department->id)
        ->and($family->production_id)->toBe($this->production->id)
        ->and($family->code)->toBe($orgStockFamily->code)
        ->and($family->number_artefacts)->toBe(1)
        ->and($artefact->refresh()->artefact_family_id)->toBe($family->id)
        ->and($orphan->refresh()->artefact_family_id)->toBeNull();

    $rerun = AssignArtefactsToFamiliesFromOrgStockFamilies::make()->handle(true);
    expect($rerun['families_created'])->toBe(0)
        ->and($rerun['artefacts_assigned'])->toBe(0);
});

test('artefact family UI pages render', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'UIDEP', 'name' => 'UI department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'UIFAM', 'name' => 'UI family']);
    StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'UIFAMART',
        'name'                   => 'UI family artefact',
        'artefact_department_id' => $department->id,
        'artefact_family_id'     => $family->id,
    ]);

    $routeParameters = [$this->organisation->slug, $this->production->slug];

    get(route('grp.org.productions.show.crafts.artefact_families.index', $routeParameters))->assertOk();
    get(route('grp.org.productions.show.crafts.artefact_families.create', $routeParameters))->assertOk();
    get(route('grp.org.productions.show.crafts.artefact_families.show', array_merge($routeParameters, [$family->slug])))->assertOk();
    get(route('grp.org.productions.show.crafts.artefact_families.edit', array_merge($routeParameters, [$family->slug])))->assertOk();
    get(route('grp.org.productions.show.crafts.artefact_departments.show', array_merge($routeParameters, [$department->slug])).'?tab=families')->assertOk();
});

test('moving a family to another department takes its artefacts along', function () {
    $from = StoreArtefactDepartment::make()->action($this->production, ['code' => 'MVFROM', 'name' => 'From department']);
    $to   = StoreArtefactDepartment::make()->action($this->production, ['code' => 'MVTO', 'name' => 'To department']);

    $family   = StoreArtefactFamily::make()->action($from, ['code' => 'MVFAM', 'name' => 'Moving family']);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'MVART',
        'name'                   => 'Moving artefact',
        'artefact_department_id' => $from->id,
        'artefact_family_id'     => $family->id,
    ]);

    $moved = MoveArtefactFamiliesToDepartment::make()->action($this->production, [
        'families'               => [$family->id],
        'artefact_department_id' => $to->id,
    ]);

    expect($moved)->toBe(1)
        ->and($family->refresh()->artefact_department_id)->toBe($to->id)
        ->and($artefact->refresh()->artefact_department_id)->toBe($to->id)
        ->and($artefact->artefact_family_id)->toBe($family->id);

    /* Moving the artefact to a third department drops a family that does not live there. */
    $other = StoreArtefactDepartment::make()->action($this->production, ['code' => 'MVOTHER', 'name' => 'Other department']);
    MoveArtefactsToDepartment::make()->action($this->production, [
        'artefacts'              => [$artefact->id],
        'artefact_department_id' => $other->id,
    ]);

    expect($artefact->refresh()->artefact_family_id)->toBeNull()
        ->and($family->refresh()->number_artefacts)->toBe(0);
});

test('moving artefacts to a family moves them into the family department', function () {
    $home    = StoreArtefactDepartment::make()->action($this->production, ['code' => 'HOMEDEP', 'name' => 'Home department']);
    $elsewhere = StoreArtefactDepartment::make()->action($this->production, ['code' => 'AWAYDEP', 'name' => 'Away department']);

    $family   = StoreArtefactFamily::make()->action($home, ['code' => 'HOMEFAM', 'name' => 'Home family']);
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'STRAYART',
        'name'                   => 'Stray artefact',
        'artefact_department_id' => $elsewhere->id,
    ]);

    MoveArtefactsToFamily::make()->action($this->production, [
        'artefacts'          => [$artefact->id],
        'artefact_family_id' => $family->id,
    ]);

    expect($artefact->refresh()->artefact_family_id)->toBe($family->id)
        ->and($artefact->artefact_department_id)->toBe($home->id)
        ->and($family->refresh()->number_artefacts)->toBe(1);
});

test('deleting a family orphans its artefacts but keeps them in the department', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'DELDEP', 'name' => 'Delete department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'DELFAM', 'name' => 'Doomed family']);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'DELART',
        'name'                   => 'Orphan to be',
        'artefact_department_id' => $department->id,
        'artefact_family_id'     => $family->id,
    ]);

    $orphaned = DeleteArtefactFamily::make()->action($family);

    expect($orphaned)->toBe(1)
        ->and(ArtefactFamily::find($family->id))->toBeNull()
        ->and($artefact->refresh()->artefact_family_id)->toBeNull()
        ->and($artefact->artefact_department_id)->toBe($department->id);
});

test('UI delete artefact family', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'UIDELDEP', 'name' => 'UI delete department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'UIDELFAM', 'name' => 'UI doomed family']);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'UIDELART',
        'name'                   => 'UI orphan to be',
        'artefact_department_id' => $department->id,
        'artefact_family_id'     => $family->id,
    ]);

    $response = get(route('grp.org.productions.show.crafts.artefact_families.show', [$this->organisation->slug, $this->production->slug, $family->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Org/Production/ArtefactFamily')
            ->where('number_artefacts', 1)
            ->missing('delete_route');
    });

    /* Deleting is a thing you go into the edit screen for, not something to graze on the family page. */
    get(route('grp.org.productions.show.crafts.artefact_families.edit', [$this->organisation->slug, $this->production->slug, $family->slug]))
        ->assertInertia(function (AssertableInertia $page) {
            $page->component('Org/Production/EditArtefactFamily')
                ->where('number_artefacts', 1)
                ->has('delete_route');
        });

    delete(route('grp.models.artefact_family.delete', [$family->id]))
        ->assertRedirect(route('grp.org.productions.show.crafts.artefact_families.index', [$this->organisation->slug, $this->production->slug]));

    expect(ArtefactFamily::find($family->id))->toBeNull()
        ->and($artefact->refresh()->artefact_family_id)->toBeNull()
        ->and($artefact->artefact_department_id)->toBe($department->id);
});

test('UI crafts artefacts as org admin', function () {
    $this->withoutExceptionHandling();
    $user = $this->guest->getUser();
    $user->syncRoles(['org-admin-'.$this->organisation->id, 'production-orchestrator-'.$this->production->id]);
    actingAs($user->fresh());
    foreach (['dashboard', 'artefacts.index', 'raw_materials.index'] as $page) {
        get(route('grp.org.productions.show.crafts.'.$page, [$this->organisation->slug, $this->production->slug]))->assertOk();
    }
});

test('HELP-4818 a floor supervisor reads artefacts, families, departments and labels but cannot create or edit them', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'FLOORDEP', 'name' => 'Floor department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'FLOORFAM', 'name' => 'Floor family']);
    $artefact   = StoreArtefact::make()->action($this->production, ['state' => ArtefactStateEnum::ACTIVE->value, 'code' => 'FLOOR-01', 'name' => 'Floor artefact', 'artefact_family_id' => $family->id]);

    $floorSupervisor = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
    $floorSupervisor->assignRole('production-orchestrator-'.$this->production->id);
    $parameters = [$this->organisation->slug, $this->production->slug];

    actingAs($floorSupervisor);
    foreach (['artefacts.index', 'artefact_families.index', 'artefact_departments.index', 'labels.index'] as $page) {
        get(route('grp.org.productions.show.crafts.'.$page, $parameters))->assertOk();
    }
    get(route('grp.org.productions.show.crafts.artefacts.show', [...$parameters, $artefact->slug]))->assertOk();
    get(route('grp.org.productions.show.crafts.artefact_families.show', [...$parameters, $family->slug]))->assertOk();
    get(route('grp.org.productions.show.crafts.artefact_departments.show', [...$parameters, $department->slug]))->assertOk();
    get(route('grp.org.productions.show.crafts.artefacts.index', $parameters))->assertInertia(fn ($page) => $page->where('upload_artefacts', null));
    get(route('grp.org.productions.show.crafts.artefacts.create', $parameters))->assertForbidden();
    get(route('grp.org.productions.show.crafts.artefact_families.create', $parameters))->assertForbidden();
    get(route('grp.org.productions.show.crafts.artefact_families.edit', [...$parameters, $family->slug]))->assertForbidden();

    actingAs($this->guest->getUser());
});

test('HELP-4818 the crafts menu and dashboard link only to the pages each production role can open', function () {
    $parameters = [$this->organisation->slug, $this->production->slug];
    $userWithRole = function (string $role) {
        $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]);
        $user->assignRole($role.'-'.$this->production->id);

        return $user;
    };
    $craftsMenu = fn ($user) => collect(\App\Actions\UI\Grp\Layout\GetProductionNavigation::run($this->production, $user)['crafts']['topMenu']['subSections'])->pluck('route.name')->all();
    $linkedFromDashboard = function ($user) use ($parameters) {
        $routes = [];
        actingAs($user);
        get(route('grp.org.productions.show.crafts.dashboard', $parameters))->assertOk()->assertInertia(function ($page) use (&$routes) {
            $routes = collect([...$page->toArray()['props']['stats'], ...$page->toArray()['props']['statsBoxNegative']])
                ->flatMap(fn ($box) => [data_get($box, 'route.name'), ...collect($box['metas'] ?? [])->pluck('route.name')])
                ->filter()->unique()->values()->all();
        });

        return $routes;
    };

    $floorSupervisor = $userWithRole('production-orchestrator');
    expect($craftsMenu($floorSupervisor))->toBe(['grp.org.productions.show.crafts.dashboard', 'grp.org.productions.show.crafts.raw_materials.index', 'grp.org.productions.show.crafts.artefacts.index'])
        ->and($linkedFromDashboard($floorSupervisor))->not->toContain('grp.org.productions.show.crafts.development')
        ->and($linkedFromDashboard($floorSupervisor))->toContain('grp.org.productions.show.crafts.artefacts.index');

    foreach (['production-line-manager', 'production-preparer'] as $role) {
        $user = $userWithRole($role);
        expect($craftsMenu($user))->toBe(['grp.org.productions.show.crafts.dashboard'])
            ->and($linkedFromDashboard($user))->toBe([]);
        get(route('grp.org.productions.show.crafts.artefacts.index', $parameters))->assertForbidden();
    }

    actingAs($this->guest->getUser());
});

test('artefact family state follows the liveliest of its artefacts', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'STATEDEP', 'name' => 'State department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'STATEFAM', 'name' => 'State family']);

    $one = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'               => 'STATE-01',
        'name'               => 'First',
        'artefact_family_id' => $family->id,
    ]);
    $two = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'               => 'STATE-02',
        'name'               => 'Second',
        'artefact_family_id' => $family->id,
    ]);

    SetArtefactState::make()->action($one, ArtefactStateEnum::ACTIVE);
    SetArtefactState::make()->action($two, ArtefactStateEnum::DORMANT);

    expect($family->refresh()->state)->toBe(ArtefactStateEnum::ACTIVE)
        ->and($family->number_artefacts)->toBe(2);

    SetArtefactState::make()->action($one, ArtefactStateEnum::DORMANT);
    expect($family->refresh()->state)->toBe(ArtefactStateEnum::DORMANT);

    SetArtefactState::make()->action($one, ArtefactStateEnum::DISCONTINUED);
    SetArtefactState::make()->action($two, ArtefactStateEnum::DISCONTINUED);
    expect($family->refresh()->state)->toBe(ArtefactStateEnum::DISCONTINUED);
});

test('artefact families index hides dormant and discontinued families by default', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'HIDEDEP', 'name' => 'Hide department']);
    $live       = StoreArtefactFamily::make()->action($department, ['code' => 'HIDELIVE', 'name' => 'Live family']);
    $parked     = StoreArtefactFamily::make()->action($department, ['code' => 'HIDEPARK', 'name' => 'Parked family']);

    $liveArtefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'HIDE-01', 'name' => 'Live', 'artefact_family_id' => $live->id]);
    $deadArtefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'HIDE-02', 'name' => 'Dead', 'artefact_family_id' => $parked->id]);

    SetArtefactState::make()->action($liveArtefact, ArtefactStateEnum::ACTIVE);
    SetArtefactState::make()->action($deadArtefact, ArtefactStateEnum::DISCONTINUED);

    expect($parked->refresh()->state)->toBe(ArtefactStateEnum::DISCONTINUED);

    $response = get(route('grp.org.productions.show.crafts.artefact_families.index', [$this->organisation->slug, $this->production->slug]));

    $response->assertOk();
    expect($response->content())->toContain('HIDELIVE')
        ->and($response->content())->not->toContain('HIDEPARK');
});

test('artefact family counts artefacts missing a recipe and a batch size', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'GAPDEP', 'name' => 'Gap department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'GAPFAM', 'name' => 'Gap family']);

    $complete = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'GAP-01',
        'name'                   => 'Complete',
        'artefact_family_id'     => $family->id,
        'recommended_batch_size' => 40,
    ]);
    StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'               => 'GAP-02',
        'name'               => 'No batch size, no recipe',
        'artefact_family_id' => $family->id,
    ]);

    expect($family->refresh()->number_artefacts_without_batch_size)->toBe(1)
        ->and($family->number_artefacts_without_recipe)->toBe(2);

    $task = StoreManufactureTask::make()->action($this->production, [
        'code'                            => 'GAPTASK',
        'name'                            => 'Gap task',
        'task_materials_cost'             => 1.0,
        'task_energy_cost'                => 1.0,
        'task_other_cost'                 => 1.0,
        'task_work_cost'                  => 1.0,
        'task_lower_target'               => 10,
        'task_upper_target'               => 20,
        'operative_reward_terms'          => ManufactureTaskOperativeRewardTermsEnum::ABOVE_LOWER_LIMIT,
        'operative_reward_allowance_type' => ManufactureTaskOperativeRewardAllowanceTypeEnum::OFFSET_SALARY,
        'operative_reward_amount'         => 1.0,
    ]);
    AttachManufactureTaskToArtefact::make()->action($complete, ['manufacture_task_id' => $task->id]);
    AttachRawMaterialToRecipeStep::make()->action(
        ArtefactManufactureTask::where('artefact_id', $complete->id)->where('manufacture_task_id', $task->id)->first(),
        ['raw_material_id' => $this->rawMaterial->id, 'quantity_per_unit' => 1]
    );

    ArtefactFamilyHydrateArtefacts::run($family);

    expect($family->refresh()->number_artefacts_without_recipe)->toBe(1)
        ->and($family->number_artefacts_without_batch_size)->toBe(1);
});

test('crafts dashboard families card carries the family state counts', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'CARDDEP', 'name' => 'Card department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'CARDFAM', 'name' => 'Card family']);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'               => 'CARD-01',
        'name'               => 'Card artefact',
        'artefact_family_id' => $family->id,
    ]);
    SetArtefactState::make()->action($artefact, ArtefactStateEnum::DISCONTINUED);

    $response = get(route('grp.org.productions.show.crafts.dashboard', [$this->organisation->slug, $this->production->slug]));

    $response->assertOk();
    $response->assertInertia(function (AssertableInertia $page) {
        $stats   = collect($page->toArray()['props']['stats']);
        $card    = $stats->firstWhere('label', 'Families');
        $tooltips = collect($card['metas'])->pluck('tooltip');

        expect($tooltips)->toContain('Active families')
            ->and($tooltips)->toContain('Discontinued')
            ->and(collect($card['metas'])->firstWhere('tooltip', 'Discontinued')['count'])->toBeGreaterThanOrEqual(1);
    });
});

test('cost completeness puts each active artefact in its first gap and the artefacts list filters by it', function () {
    $completeness = fn () => \App\Actions\Production\Artefact\GetArtefactsCostCompleteness::run('production_id', $this->production->id)['counts'];
    $before       = $completeness();

    $material = fn (float $unitCost) => StoreRawMaterial::make()->action($this->production, [
        'type'        => RawMaterialTypeEnum::CONSUMABLE->value,
        'state'       => RawMaterialStateEnum::ORPHAN->value,
        'code'        => 'CC-'.strtoupper(substr(uniqid(), -6)),
        'description' => 'Cost completeness material',
        'unit'        => RawMaterialUnitEnum::KILOGRAM->value,
        'unit_cost'   => $unitCost,
    ]);
    $artefact = function (string $status, ?float $unitCost, ?float $standardRate) use ($material) {
        $artefact = StoreArtefact::make()->action($this->production, [
            'state' => ArtefactStateEnum::ACTIVE->value,
            'code'  => 'CC-'.$status.'-'.strtoupper(substr(uniqid(), -5)),
            'name'  => 'Cost completeness '.$status,
        ]);
        if ($unitCost !== null) {
            $step = ArtefactManufactureTask::where('artefact_id', $artefact->id)->first();
            $step->update(['standard_rate' => $standardRate]);
            RecipeStepRawMaterial::create([
                'group_id'                     => $this->production->group_id,
                'organisation_id'              => $this->production->organisation_id,
                'artefact_manufacture_task_id' => $step->id,
                'raw_material_id'              => $material($unitCost)->id,
                'quantity_per_unit'            => 1,
            ]);
        }

        return $artefact;
    };

    $made = [
        'complete'          => $artefact('complete', 2.5, 30),
        'no_labour'         => $artefact('no_labour', 2.5, null),
        'unpriced_material' => $artefact('unpriced_material', 0, 30),
        'no_recipe'         => $artefact('no_recipe', null, null),
    ];

    $after = $completeness();
    expect(array_map(fn (string $status) => $after[$status] - $before[$status], array_combine(array_keys($made), array_keys($made))))
        ->toBe(['complete' => 1, 'no_labour' => 1, 'unpriced_material' => 1, 'no_recipe' => 1]);

    foreach ($made as $status => $madeArtefact) {
        $listed = get(route('grp.org.productions.show.crafts.artefacts.index', [
            $this->organisation->slug, $this->production->slug, 'artefacts_elements[costing]' => $status, 'per_page' => 1000,
        ]))->assertOk()->viewData('page')['props'][ArtefactsTabsEnum::ARTEFACTS->value]['data'];

        expect(collect($listed)->pluck('code'))->toContain($madeArtefact->code);
    }

    get(route('grp.org.productions.show.crafts.dashboard', [$this->organisation->slug, $this->production->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('costCompleteness.counts', $after)
            ->where('costCompleteness.total', array_sum($after)));
});

test('artefact unit cost is materials plus labour as paid or at target, and none while the recipe has a gap', function () {
    $suffix     = strtoupper(substr(uniqid(), -5));
    $production = StoreProduction::make()->action($this->organisation, ['code' => 'UC'.$suffix, 'name' => 'Unit cost production']);
    $task       = stepTestManufactureTask($production, 'UCBOX-'.$suffix, 'Unit cost boxing');
    $tradeUnit  = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $material   = StoreRawMaterial::make()->action($production, [
        'type'        => RawMaterialTypeEnum::CONSUMABLE->value,
        'state'       => RawMaterialStateEnum::ORPHAN->value,
        'code'        => 'UCM-'.$suffix,
        'description' => 'Unit cost material',
        'unit'        => RawMaterialUnitEnum::KILOGRAM->value,
        'unit_cost'   => 2.5,
    ]);
    $make = function (string $code) use ($production, $task) {
        $artefact = StoreArtefact::make()->action($production, ['state' => ArtefactStateEnum::ACTIVE->value, 'code' => $code, 'name' => 'Unit cost '.$code]);
        $artefact->manufactureTasks()->sync([$task->id => ['position' => 1, 'units_per_artefact' => 1, 'standard_rate' => 30]]);

        return $artefact->refresh();
    };
    $artefact = $make('UCA-'.$suffix);
    $other    = $make('UCB-'.$suffix);
    $artefact->updateQuietly(['trade_unit_id' => $tradeUnit->id]);
    RecipeStepRawMaterial::create([
        'group_id'                     => $production->group_id,
        'organisation_id'              => $production->organisation_id,
        'artefact_manufacture_task_id' => ArtefactManufactureTask::where('artefact_id', $artefact->id)->value('id'),
        'raw_material_id'              => $material->id,
        'quantity_per_unit'            => 1,
    ]);
    $cost = fn () => \App\Actions\Production\Artefact\GetArtefactUnitCost::run(Artefact::find($artefact->id));

    expect($cost()['steps'])->toBe([])
        ->and($cost()['as_paid']['cost'])->toBe(2.5);

    ensurePayBandZero($production);
    $atTarget = round(2.5 + 12.71 / 30, 6);

    expect($cost()['at_target']['cost'])->toBe($atTarget)
        ->and($cost()['as_paid']['cost'])->toBe($atTarget)
        ->and(round(\App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateEffectiveCost::make()->productionUnitCost($production->organisation_id, $tradeUnit->id), 6))->toBe($atTarget);

    $stepOf = fn (Artefact $of) => StoreJobOrderItem::make()->action(StoreJobOrder::make()->action($production, []), ['artefact_id' => $of->id, 'quantity' => 100])->tasks()->first();
    $step      = $stepOf($artefact);
    $otherStep = $stepOf($other);
    $employee  = dayPlanOperator($this->organisation);
    $record    = fn (JobOrderItemTask $on, float $quantity, float $pay, array $extra = []) => ManufactureTaskSession::create([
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
        'ended_at'               => now()->subDays(2)->addHour(),
        'quantity_made'          => $quantity,
        'pay'                    => $pay,
        ...$extra,
    ]);

    $record($step, 40, 6);
    $record($step, 1, 100, ['left_open_after_shift_at' => now()->subDay()]);
    $record($step, 1, 100, ['ended_at' => now()->subDays(\App\Actions\Production\Artefact\GetArtefactUnitCost::PAID_LOOK_BACK_DAYS + 5), 'started_at' => now()->subDays(\App\Actions\Production\Artefact\GetArtefactUnitCost::PAID_LOOK_BACK_DAYS + 6)]);
    $combined = $record($otherStep, 40, 10, ['is_combined' => true]);
    foreach ([[$step, 10], [$otherStep, 30]] as [$line, $quantity]) {
        \App\Models\Production\ManufactureTaskSessionShare::create([
            'manufacture_task_session_id' => $combined->id,
            'job_order_item_task_id'      => $line->id,
            'share'                       => 0.5,
            'quantity_made'               => $quantity,
            'quantity_rejected'           => 0,
        ]);
    }

    expect($cost()['steps'][0]['paid'])->toBe(0.22)
        ->and($cost()['steps'][0]['paid_quantity'])->toBe(50.0)
        ->and($cost()['as_paid']['cost'])->toBe(2.72)
        ->and($cost()['at_target']['cost'])->toBe($atTarget)
        ->and(\App\Actions\Production\Artefact\GetArtefactUnitCost::run(Artefact::find($other->id))['steps'][0]['paid'])->toBe(round(5 / 30, 6));

    $mixing = stepTestManufactureTask($production, 'UCMIX-'.$suffix, 'Unit cost mixing');
    $mixing->update(['is_recorded_in_kg' => true]);
    ArtefactManufactureTask::create(['artefact_id' => $artefact->id, 'manufacture_task_id' => $mixing->id, 'position' => 2, 'units_per_artefact' => 0.075]);

    expect($cost()['as_paid']['cost'])->toBeNull()
        ->and($cost()['at_target']['cost'])->toBeNull()
        ->and($cost()['as_paid']['gaps'][0])->toBe('No ingredients on: Unit cost mixing')
        ->and($cost()['materials'])->toBe(2.5);

    $showcase = get(route('grp.org.productions.show.crafts.artefacts.show', [$this->organisation->slug, $production->slug, $artefact->slug]))
        ->assertOk()->viewData('page')['props']['showcase']['cost'];

    expect($showcase['materials'])->toBe(2.5)
        ->and($showcase['as_paid']['cost'])->toBeNull()
        ->and($showcase['with_pay'])->toBeTrue()
        ->and($showcase['steps'][0]['paid'])->toBe(0.22);

    actingAs(\App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id]));
    $withoutPay = \App\Actions\Production\Artefact\UI\GetArtefactShowcase::run(Artefact::find($artefact->id))['cost'];

    expect($withoutPay['with_pay'])->toBeFalse()
        ->and($withoutPay['steps'][0]['paid'])->toBeNull()
        ->and($withoutPay['steps'][0]['paid_quantity'])->toBeNull()
        ->and($withoutPay['steps'][0]['target'])->toBe($showcase['steps'][0]['target'])
        ->and($withoutPay['as_paid']['labour'])->toBe($showcase['as_paid']['labour']);
});

test('set artefacts batch size in bulk and rehydrate the family', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'BULKDEP', 'name' => 'Bulk department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'BULKFAM', 'name' => 'Bulk family']);

    $one = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BULK-01', 'name' => 'One', 'artefact_family_id' => $family->id]);
    $two = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BULK-02', 'name' => 'Two', 'artefact_family_id' => $family->id]);

    expect($family->refresh()->number_artefacts_without_batch_size)->toBe(2);

    $changed = SetArtefactsBatchSize::make()->action($this->production, [
        'artefacts'              => [$one->id, $two->id],
        'recommended_batch_size' => 200,
    ]);

    expect($changed)->toBe(2)
        ->and($one->refresh()->recommended_batch_size)->toBe(200)
        ->and($two->refresh()->recommended_batch_size)->toBe(200)
        ->and($family->refresh()->number_artefacts_without_batch_size)->toBe(0)
        ->and($one->audits()->where('event', 'updated')->latest('id')->first()->new_values)->toBe(['recommended_batch_size' => 200]);
});

test('bulk batch size leaves artefacts of another production alone', function () {
    $mine = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'SCOPE-01', 'name' => 'Mine']);

    $otherProduction = StoreProduction::make()->action($this->organisation, [
        'code' => 'SCOPEPROD',
        'name' => 'Scope production',
    ]);
    $theirs = StoreArtefact::make()->action($otherProduction, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'SCOPE-02', 'name' => 'Theirs']);

    $changed = SetArtefactsBatchSize::make()->action($this->production, [
        'artefacts'              => [$mine->id, $theirs->id],
        'recommended_batch_size' => 50,
    ]);

    expect($changed)->toBe(1)
        ->and($mine->refresh()->recommended_batch_size)->toBe(50)
        ->and($theirs->refresh()->recommended_batch_size)->toBeNull();
});

test('unified manufacture task replaces the steps of every selected artefact', function () {
    $pouring = stepTestManufactureTask($this->production, 'POUR', 'Pouring');
    $boxing  = stepTestManufactureTask($this->production, 'BOX', 'Boxing');
    $oil     = RawMaterial::where('code', 'UNI-OIL')->first() ?? StoreRawMaterial::make()->action($this->production, [
        'type'        => RawMaterialTypeEnum::CONSUMABLE->value,
        'state'       => RawMaterialStateEnum::ORPHAN->value,
        'code'        => 'UNI-OIL',
        'description' => 'Unified oil',
        'unit'        => RawMaterialUnitEnum::KILOGRAM->value,
        'unit_cost'   => 4,
    ]);

    $one = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-01', 'name' => 'One']);
    $two = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-02', 'name' => 'Two']);

    $removedStep = ArtefactManufactureTask::where('artefact_id', $one->id)->first();
    AttachRawMaterialToRecipeStep::make()->action($removedStep, ['raw_material_id' => $this->rawMaterial->id, 'quantity_per_unit' => 1]);

    AttachManufactureTaskToArtefact::make()->action($two, ['manufacture_task_id' => $boxing->id, 'position' => 5]);
    $keptStep = ArtefactManufactureTask::where('artefact_id', $two->id)->where('manufacture_task_id', $boxing->id)->first();
    AttachRawMaterialToRecipeStep::make()->action($keptStep, ['raw_material_id' => $this->rawMaterial->id, 'quantity_per_unit' => 0.3]);

    $changed = SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$one->id, $two->id],
        'steps'     => [
            ['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 2, 'raw_materials' => [['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.5]]],
            ['manufacture_task_id' => $boxing->id, 'position' => 2, 'units_per_artefact' => 1],
        ],
    ]);

    $expected = [
        ['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 2.0, 'raw_materials' => [$oil->id => 0.5]],
        ['manufacture_task_id' => $boxing->id, 'position' => 2, 'units_per_artefact' => 1.0, 'raw_materials' => []],
    ];

    expect($changed)->toBe(2)
        ->and(unifiedRecipeSteps($one))->toBe($expected)
        ->and(unifiedRecipeSteps($two))->toBe($expected)
        ->and(ArtefactManufactureTask::find($removedStep->id))->toBeNull()
        ->and(RecipeStepRawMaterial::where('artefact_manufacture_task_id', $removedStep->id)->exists())->toBeFalse()
        ->and(ArtefactManufactureTask::find($keptStep->id))->not->toBeNull();
});

test('unified manufacture task can give an artefact its own raw materials on a step', function () {
    $pouring = stepTestManufactureTask($this->production, 'POUR', 'Pouring');
    $oil     = RawMaterial::where('code', 'UNI-OIL')->first();

    $shared = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-07', 'name' => 'Shared']);
    $own    = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-08', 'name' => 'Own']);
    $none   = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-09', 'name' => 'None']);

    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$shared->id, $own->id, $none->id],
        'steps'     => [[
            'manufacture_task_id'    => $pouring->id,
            'position'               => 1,
            'units_per_artefact'     => 1,
            'raw_materials'          => [['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.5]],
            'artefact_raw_materials' => [
                ['artefact_id' => $own->id, 'raw_materials' => [['raw_material_id' => $this->rawMaterial->id, 'quantity_per_unit' => 2]]],
                ['artefact_id' => $none->id, 'raw_materials' => []],
            ],
        ]],
    ]);

    expect(unifiedRecipeSteps($shared)[0]['raw_materials'])->toBe([$oil->id => 0.5])
        ->and(unifiedRecipeSteps($own)[0]['raw_materials'])->toBe([$this->rawMaterial->id => 2.0])
        ->and(unifiedRecipeSteps($none)[0]['raw_materials'])->toBe([]);
});

test('unified manufacture task swaps the steps nobody has started on open job orders', function () {
    $pouring  = stepTestManufactureTask($this->production, 'POUR', 'Pouring');
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-03', 'name' => 'Three']);

    $jobOrder     = StoreJobOrder::make()->action($this->production, []);
    $jobOrderItem = StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 4]);
    ConfirmJobOrder::make()->action($jobOrder);
    $defaultStep = $jobOrderItem->tasks()->first();

    SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$artefact->id],
        'steps'     => [['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 3]],
    ]);

    $tasks = $jobOrderItem->refresh()->tasks()->get();

    expect(JobOrderItemTask::find($defaultStep->id))->toBeNull()
        ->and($tasks->pluck('manufacture_task_id')->all())->toBe([$pouring->id])
        ->and((float) $tasks->first()->quantity_required)->toBe(12.0);
});

test('unified manufacture task rejects a task used twice and leaves other productions alone', function () {
    $pouring  = stepTestManufactureTask($this->production, 'POUR', 'Pouring');
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-04', 'name' => 'Four']);

    expect(fn () => SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$artefact->id],
        'steps'     => [
            ['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 1],
            ['manufacture_task_id' => $pouring->id, 'position' => 2, 'units_per_artefact' => 1],
        ],
    ]))->toThrow(ValidationException::class);

    $otherProduction = Production::where('code', 'UNIPROD')->first() ?? StoreProduction::make()->action($this->organisation, [
        'code' => 'UNIPROD',
        'name' => 'Unified scope production',
    ]);
    $theirs      = StoreArtefact::make()->action($otherProduction, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-05', 'name' => 'Theirs']);
    $theirRecipe = unifiedRecipeSteps($theirs);

    $changed = SetArtefactsRecipe::make()->action($this->production, [
        'artefacts' => [$artefact->id, $theirs->id],
        'steps'     => [['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 1]],
    ]);

    expect($changed)->toBe(1)
        ->and(unifiedRecipeSteps($theirs))->toBe($theirRecipe);
});

test('unified manufacture task is offered on the artefacts page and saves through its route', function () {
    $pouring  = stepTestManufactureTask($this->production, 'POUR', 'Pouring');
    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'UNI-06', 'name' => 'Six']);

    $this->get(route('grp.org.productions.show.crafts.artefacts.index', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('set_recipe.set_route.name', 'grp.models.production.artefacts.set_recipe')
            ->where('set_recipe.task_options.name', 'grp.json.production.manufacture_tasks.index'));

    $department = ArtefactDepartment::where('code', 'UNIDEP')->first()
        ?? StoreArtefactDepartment::make()->action($this->production, ['code' => 'UNIDEP', 'name' => 'Unified department']);
    $family = ArtefactFamily::where('code', 'UNIFAM')->first()
        ?? StoreArtefactFamily::make()->action($department, ['code' => 'UNIFAM', 'name' => 'Unified family']);

    $this->get(route('grp.org.productions.show.crafts.artefact_families.show', [$this->organisation->slug, $this->production->slug, $family->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('set_recipe.set_route.name', 'grp.models.production.artefacts.set_recipe'));
    $this->get(route('grp.org.productions.show.crafts.artefact_departments.show', [$this->organisation->slug, $this->production->slug, $department->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('set_recipe.set_route.name', 'grp.models.production.artefacts.set_recipe'));

    $this->post(route('grp.models.production.artefacts.set_recipe', [$this->production->id]), [
        'artefacts' => [$artefact->id],
        'steps'     => [['manufacture_task_id' => $pouring->id, 'position' => 1, 'units_per_artefact' => 1]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(collect(unifiedRecipeSteps($artefact))->pluck('manufacture_task_id')->all())->toBe([$pouring->id]);
});

test('discontinue artefacts in bulk and take the family down with them', function () {
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'DISCDEP', 'name' => 'Disc department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'DISCFAM', 'name' => 'Disc family']);

    $one = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'DISC-01', 'name' => 'One', 'artefact_family_id' => $family->id]);
    $two = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'DISC-02', 'name' => 'Two', 'artefact_family_id' => $family->id]);
    SetArtefactState::make()->action($one, ArtefactStateEnum::ACTIVE);
    SetArtefactState::make()->action($two, ArtefactStateEnum::ACTIVE);

    expect($family->refresh()->state)->toBe(ArtefactStateEnum::ACTIVE);

    $changed = SetArtefactsState::make()->action($this->production, ['artefacts' => [$one->id, $two->id], 'state' => ArtefactStateEnum::DISCONTINUED->value]);

    expect($changed)->toBe(2)
        ->and($one->refresh()->state)->toBe(ArtefactStateEnum::DISCONTINUED)
        ->and($two->refresh()->state)->toBe(ArtefactStateEnum::DISCONTINUED)
        ->and($family->refresh()->state)->toBe(ArtefactStateEnum::DISCONTINUED);

    $again = SetArtefactsState::make()->action($this->production, ['artefacts' => [$one->id, $two->id], 'state' => ArtefactStateEnum::DISCONTINUED->value]);
    expect($again)->toBe(0);

    /* Discontinuing has to be undoable, otherwise one wrong click needs a developer. */
    $revived = SetArtefactsState::make()->action($this->production, ['artefacts' => [$one->id, $two->id], 'state' => ArtefactStateEnum::ACTIVE->value]);

    expect($revived)->toBe(2)
        ->and($one->refresh()->state)->toBe(ArtefactStateEnum::ACTIVE)
        ->and($family->refresh()->state)->toBe(ArtefactStateEnum::ACTIVE);
});

test('artefact index reports the batch size in SKOs', function () {
    $stock = \App\Actions\Goods\Stock\StoreStock::make()->action(
        $this->group,
        array_merge(\App\Models\Goods\Stock::factory()->definition(), [
            'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE
        ])
    );
    $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['packed_in' => 10]);

    $artefact = StoreArtefact::make()->action($this->production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value,
        'code'                   => 'SKOMISMATCH',
        'name'                   => 'Batch that does not fit the pack',
        'org_stock_id'           => $orgStock->id,
        'recommended_batch_size' => 16,
    ]);

    $this->get(route('grp.org.productions.show.crafts.artefacts.index', [$this->organisation->slug, $this->production->slug]));

    $row = IndexArtefacts::make()->handle($this->production)
        ->firstWhere('id', $artefact->id);

    expect($row)->not->toBeNull()
        ->and((int) $row->packed_in)->toBe(10);

    $resource = \App\Http\Resources\Production\ArtefactsResource::make($row)->resolve();
    expect($resource['batch_in_skos'])->toBe(1.6)
        ->and($resource['suggested_batch_size'])->toBe(20);

    $showcase = \App\Actions\Production\Artefact\UI\GetArtefactShowcase::run($artefact->refresh());
    expect($showcase['batch_pack'])->toBe([
        'packed_in'            => 10,
        'batch_in_skos'        => 1.6,
        'suggested_batch_size' => 20,
    ]);
});

test('the production manager sets work areas linked to departments, artisans are put in areas, shown and filtered on the artisans pages, and listed first when assigning products made there', function () {
    actingAs($this->guest->getUser());
    $bathBombs = StoreArtefactDepartment::make()->action($this->production, ['code' => 'ARTDEPBB', 'name' => 'Artisan dept bath bombs']);
    $oils      = StoreArtefactDepartment::make()->action($this->production, ['code' => 'ARTDEPOIL', 'name' => 'Artisan dept oils']);
    $artefact  = StoreArtefact::make()->action($this->production, ['state' => ArtefactStateEnum::ACTIVE->value, 'code' => 'ARTDEP-1', 'name' => 'Bath bomb', 'artefact_department_id' => $bathBombs->id]);
    $maker     = dayPlanOperator($this->organisation);
    $helper    = dayPlanOperator($this->organisation);
    $outsider  = dayPlanOperator($this->organisation);

    $areasRoute = fn (string $name, array $extra = []) => route("grp.org.productions.show.artisans.work_areas.$name", [$this->organisation->slug, $this->production->slug, ...$extra]);
    $this->post($areasRoute('store'), ['name' => 'Bath Bombs Areax'])->assertRedirect();
    $this->post($areasRoute('store'), ['name' => 'Oils Area'])->assertRedirect();
    $this->post($areasRoute('store'), ['name' => 'oils area'])->assertSessionHasErrors('name');
    $bathBombsArea = $this->production->workAreas()->where('name', 'Bath Bombs Areax')->first();
    $oilsArea      = $this->production->workAreas()->where('name', 'Oils Area')->first();

    $this->patch($areasRoute('patch', ['workArea' => $bathBombsArea->id]), ['name' => 'Bath Bombs Area', 'artefact_department_ids' => [$bathBombs->id, $oils->id]])->assertRedirect();
    $this->patch($areasRoute('patch', ['workArea' => $oilsArea->id]), ['artefact_department_ids' => [$oils->id]])->assertRedirect();
    expect($bathBombsArea->refresh()->name)->toBe('Bath Bombs Area')
        ->and($bathBombs->refresh()->work_area_id)->toBe($bathBombsArea->id)
        ->and($oils->refresh()->work_area_id)->toBe($oilsArea->id);
    $this->patch($areasRoute('patch', ['workArea' => $oilsArea->id]), ['artefact_department_ids' => [999999]])->assertSessionHasErrors('artefact_department_ids.0');

    $route = fn ($employee) => route('grp.org.productions.show.artisans.work_areas.update', [$this->organisation->slug, $this->production->slug, $employee->id]);
    $this->patch($route($maker), ['work_area_ids' => [$bathBombsArea->id, $oilsArea->id]])->assertRedirect();
    expect($maker->workAreas()->pluck('work_areas.id')->all())->toBe([$bathBombsArea->id, $oilsArea->id]);

    $this->patch($route($maker), ['work_area_ids' => [$bathBombsArea->id]])->assertRedirect();
    $this->patch($route($helper), ['work_area_ids' => [$bathBombsArea->id]])->assertRedirect();
    expect($oilsArea->artisans()->count())->toBe(0)
        ->and($bathBombsArea->artisans()->pluck('employees.id')->all())->toBe([$maker->id, $helper->id]);

    $this->patch($route($helper), ['work_area_ids' => [999999]])->assertSessionHasErrors('work_area_ids.0');

    $pick     = fn () => \App\Actions\Production\Artisan\PickDepartmentArtisans::run($this->production->refresh())[$bathBombs->id] ?? null;
    $pickSql  = fn () => \Illuminate\Support\Facades\DB::table('artefact_departments')->where('id', $bathBombs->id)->value(\Illuminate\Support\Facades\DB::raw(\App\Actions\Production\Artisan\PickDepartmentArtisans::sql(\App\Actions\Production\Artisan\PickDepartmentArtisans::run($this->production->refresh()))));
    $today    = now($this->organisation->timezone?->name ?? config('app.timezone'))->toDateString();
    expect($pick())->toBeNull();

    clockedTimesheet($maker, $today, 60);
    clockedTimesheet($helper, $today, 60);
    expect($pick())->toBeIn([$maker->id, $helper->id]);
    StoreJobOrder::make()->action($this->production, ['date' => now(), 'employee_id' => $maker->id]);
    expect($pick())->toBe($helper->id)
        ->and((int) $pickSql())->toBe($helper->id);

    $helper->update(['state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::LEFT]);
    expect($pick())->toBe($maker->id);
    $this->patch($route($helper), ['work_area_ids' => [$bathBombsArea->id, $oilsArea->id]])->assertRedirect();
    expect($oilsArea->artisans()->count())->toBe(0);
    $helper->update(['state' => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING]);

    $options = [['id' => $outsider->id], ['id' => $maker->id], ['id' => $helper->id]];
    expect(array_column(\App\Actions\Production\Artisan\GetArtisanDepartments::make()->departmentFirst($this->production, $options, [$artefact->artefact_department_id]), 'id'))->toBe([$maker->id, $helper->id, $outsider->id])
        ->and(collect(\App\Actions\Production\JobOrder\UI\IndexJobOrderPlan::make()->getOperators($this->production))->firstWhere('id', $maker->id)['department_ids'])->toBe([$bathBombs->id]);

    $this->get(route('grp.org.productions.show.artisans.dashboard', [$this->organisation->slug, $this->production->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('artisans', fn ($artisans) => collect($artisans)->firstWhere('id', $maker->id)['work_areas'] == [['id' => $bathBombsArea->id, 'name' => 'Bath Bombs Area']]
                && collect($artisans)->firstWhere('id', $maker->id)['work_areas_route'] !== null)
            ->where('work_areas', fn ($areas) => collect($areas)->contains('id', $oilsArea->id))
            ->where('work_areas_manager.can_edit', true)
            ->where('work_areas_manager.areas', fn ($areas) => collect($areas)->firstWhere('id', $bathBombsArea->id)['artefact_department_ids'] == [$bathBombs->id]
                && collect($areas)->firstWhere('id', $bathBombsArea->id)['number_artisans'] == 2));

    $performance = $this->get(route('grp.org.productions.show.artisans.index', [$this->organisation->slug, $this->production->slug, 'work_area_id' => $oilsArea->id]));
    $performance->assertInertia(fn (AssertableInertia $page) => $page->where('work_area_id', $oilsArea->id)->where('artisans', fn ($artisans) => collect($artisans)->isEmpty()));

    ensurePayBandZero($this->production);
    $this->get(route('grp.org.productions.show.artisans.payroll', [$this->organisation->slug, $this->production->slug, 'work_area_id' => $oilsArea->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('work_area_id', $oilsArea->id)->has('work_areas')->where('data.data', fn ($rows) => collect($rows)->isEmpty()));

    $this->delete($areasRoute('delete', ['workArea' => $bathBombsArea->id]))->assertRedirect();
    expect($bathBombs->refresh()->work_area_id)->toBeNull()
        ->and($maker->workAreas()->count())->toBe(0)
        ->and(\App\Actions\Production\Artisan\PickDepartmentArtisans::run($this->production->refresh())[$bathBombs->id] ?? null)->toBeNull();
});

test('artefact page steps through the list it was opened from', function () {
    $suffix     = strtoupper(\Illuminate\Support\Str::random(5));
    $department = StoreArtefactDepartment::make()->action($this->production, ['code' => 'NAVDEP'.$suffix, 'name' => 'Navigation department']);
    $family     = StoreArtefactFamily::make()->action($department, ['code' => 'NAVFAM'.$suffix, 'name' => 'Navigation family']);
    $artefacts  = collect(['1' => 'Lavender', '2' => 'Rose', '3' => 'Lavender'])->map(fn (string $scent, string $number) => StoreArtefact::make()->action($this->production, [
        'state'                  => ArtefactStateEnum::ACTIVE->value,
        'code'                   => "NAV$suffix-0$number",
        'name'                   => "Guest soap $scent",
        'artefact_department_id' => $department->id,
        'artefact_family_id'     => $family->id,
    ]));
    [$first, $second, $third] = $artefacts->values()->all();

    $show = fn (Artefact $artefact, array $query = []) => get(route('grp.org.productions.show.crafts.artefacts.show', array_merge([$this->organisation->slug, $this->production->slug, $artefact->slug], $query)));

    $show($second, ['tab' => 'manufacture_tasks'])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('navigation.previous.route.parameters.artefact', $first->slug)
        ->where('navigation.next.route.parameters.artefact', $third->slug)
        ->where('navigation.position', '2 of 3'));

    $show($second, ['list' => "family:$family->slug", 'list_query' => 'artefacts_sort=-code'])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('navigation.previous.route.parameters.artefact', $third->slug)
        ->where('navigation.next.route.parameters.artefact', $first->slug));

    $show($first, ['list' => 'production', 'list_query' => http_build_query(['artefacts_filter' => ['global' => "NAV$suffix"], 'artefacts_sort' => 'name'])])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('navigation.previous', null)
        ->where('navigation.next.route.parameters.artefact', $third->slug)
        ->where('navigation.position', '1 of 3'));

    $show($second, ['list' => 'family:not-a-family', 'list_query' => http_build_query(['artefacts_filter' => ['global' => 'Lavender']])])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('navigation.position', '2 of 3'));

    $third->update(['state' => ArtefactStateEnum::DISCONTINUED]);

    $show($third)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('navigation.previous', null)
        ->where('navigation.position', '1 of 1'));
    $show($second)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('navigation.next', null)
        ->where('navigation.position', '2 of 2'));
});

test('moving a family into a department that already has its code is a validation error', function () {
    $from = StoreArtefactDepartment::make()->action($this->production, ['code' => 'DUPFROM', 'name' => 'Dup from']);
    $to   = StoreArtefactDepartment::make()->action($this->production, ['code' => 'DUPTO', 'name' => 'Dup to']);
    StoreArtefactFamily::make()->action($to, ['code' => 'DUPCLAY', 'name' => 'Clay there']);
    $family = StoreArtefactFamily::make()->action($from, ['code' => 'DUPCLAY', 'name' => 'Clay here']);

    expect(fn () => \App\Actions\Production\ArtefactFamily\UpdateArtefactFamily::make()->action($family, ['artefact_department_id' => $to->id]))
        ->toThrow(ValidationException::class)
        ->and(fn () => \App\Actions\Production\ArtefactFamily\UpdateArtefactFamily::make()->action($family, ['code' => 'dupclay', 'artefact_department_id' => $to->id]))
        ->toThrow(ValidationException::class)
        ->and($family->refresh()->artefact_department_id)->toBe($from->id);
});
