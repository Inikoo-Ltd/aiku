<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 02 Dec 2024 15:01:28 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Inventory\Location\HydrateLocation;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\UI\IndexWarehouseStaffTasks;
use App\Actions\Inventory\LocationOrgStock\AuditLocationOrgStock;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\LocationOrgStock\UpdateLocationOrgStock;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateQuantityInLocations;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Inventory\Warehouse\Hydrators\WarehouseHydrateOrgStocksBelowMinimumStock;
use App\Actions\Inventory\WarehouseArea\HydrateWarehouseArea;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\UI\Inventory\LocationTabsEnum;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Goods\Stock;
use App\Models\Inventory\Location;
use App\Models\Inventory\Warehouse;
use App\Models\Inventory\WarehouseArea;
use App\Notifications\OrgStocksBelowMinimumStockNotification;
use Config;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

require_once __DIR__.'/../Support/InventoryHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(
    function () {
        $this->organisation = createOrganisation();
        $this->group        = group();
        setPermissionsTeamId($this->group->id);
        $this->guest = createAdminGuest($this->group);

        $this->artisan('warehouse:seed-permissions')->assertExitCode(0);

        Config::set("inertia.pages.paths", [resource_path("js/Pages/Grp")]);
        $this->user = $this->guest->getUser();
        actingAs($this->user);
        ensureWarehouseLayoutAndOrgStockFamily($this->organisation);
    }
);

test('hydrate warehouse areas', function () {
    HydrateWarehouseArea::run(WarehouseArea::first());
    $this->artisan('hydrate:warehouse_areas')->assertExitCode(0);
});

test('hydrate locations', function () {
    HydrateLocation::run(Location::first());
    $this->artisan('hydrate:locations')->assertExitCode(0);
});

test("UI Index locations", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.infrastructure.locations.index", [
            $this->organisation->slug,
            $warehouse->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Warehouse/Locations")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "Locations")->etc()
            )
            ->has("data");
    });
});

test("UI Create location", function () {
    $warehouse = Warehouse::first();
    $response  = get(
        route("grp.org.warehouses.show.infrastructure.locations.create", [
            $this->organisation->slug,
            $warehouse->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("CreateModel")
            ->has("title")
            ->has("breadcrumbs", 4)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "New location")->etc()
            )
            ->has("formData");
    });
});

test("UI Show location", function () {
    $warehouse = Warehouse::first();
    $location  = Location::first();
    $response  = get(
        route("grp.org.warehouses.show.infrastructure.locations.show", [
            $this->organisation->slug,
            $warehouse->slug,
            $location->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($location) {
        $page
            ->component("Org/Warehouse/Location")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $location->slug)->etc()
            )
            ->has("navigation")
            ->has("tabs");
    });
});

test("UI Show location (showcase tab)", function () {
    $warehouse = Warehouse::first();
    $location  = Location::first();
    $response  = get(
        route("grp.org.warehouses.show.infrastructure.locations.show", [
            $this->organisation->slug,
            $warehouse->slug,
            $location->slug,
            "tabs" => LocationTabsEnum::SHOWCASE->value,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($location) {
        $page
            ->component("Org/Warehouse/Location")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $location->slug)->etc()
            )
            ->has("navigation")
            ->has("tabs")
            ->has(LocationTabsEnum::SHOWCASE->value);
    });
});

test("UI Edit location", function () {
    $warehouse = Warehouse::first();
    $location  = Location::first();
    $response  = get(
        route("grp.org.warehouses.show.infrastructure.locations.edit", [
            $this->organisation->slug,
            $warehouse->slug,
            $location->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($location) {
        $page
            ->component("EditModel")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $location->code)->etc()
            )
            ->has("navigation")
            ->has("formData");
    });
});

test("UI Index warehouses", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.infrastructure.dashboard", [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($warehouse) {
        $page
            ->component("Org/Warehouse/Warehouse")
            ->has("title")
            ->has("breadcrumbs", 2)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $warehouse->name)->etc()
            )
            ->has("tabs");
    });
});

test("UI show org stock navigation follows the bucket and sort", function () {
    $warehouse = $this->organisation->warehouses->first() ?? createWarehouse();
    $this->withoutExceptionHandling();

    $makeOrgStock = function (string $code) {
        $stock = StoreStock::make()->action(
            $this->group,
            array_merge(Stock::factory()->definition(), ['code' => $code, 'state' => StockStateEnum::ACTIVE])
        );

        $orgStock = StoreOrgStock::make()->action($this->organisation, $stock);
        $orgStock->update(['state' => OrgStockStateEnum::ACTIVE]);

        return $orgStock->refresh();
    };

    $first  = $makeOrgStock('NAVSTOCKA');
    $middle = $makeOrgStock('NAVSTOCKB');
    $last   = $makeOrgStock('NAVSTOCKC');

    $showRoute = fn ($orgStock) => route("grp.org.warehouses.show.inventory.org_stocks.active_org_stocks.show", [
        $this->organisation->slug,
        $warehouse->slug,
        $orgStock->slug
    ]);

    get($showRoute($middle))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $first->name)
            ->where('navigation.next.label', $last->name)
            ->etc()
    );

    get($showRoute($middle).'?bucket_sort=-code')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $last->name)
            ->where('navigation.next.label', $first->name)
            ->etc()
    );
});

test("UI index org stocks all", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.index", [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Inventory/OrgStocks")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'SKOs')->etc()
            );
    });
});

test("export org stocks lists only this organisation's skos", function () {
    $export = new \App\Exports\Inventory\OrgStocksExport($this->organisation);
    $rows   = $export->query()->get();

    expect($rows)->not->toBeEmpty()
        ->and($rows->pluck('organisation_id')->unique()->all())->toBe([$this->organisation->id])
        ->and(count($export->map($rows->first())))->toBe(count($export->headings()));
});

test("UI index org stocks discontinued", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.inventory.org_stocks.discontinued_org_stocks.index", [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Inventory/OrgStocks")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'SKOs')->etc()
            );
    });
});

test("UI index org stocks abnormally", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.inventory.org_stocks.abnormality_org_stocks.index", [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Inventory/OrgStocks")
            ->has("title")
            ->has("breadcrumbs")
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'SKOs')->etc()
            );
    });
});

test("UI Index warehouse areas", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.infrastructure.warehouse_areas.index", [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Warehouse/WarehouseAreas")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'warehouse areas')->etc()
            );
    });
});

test("UI Index warehouse areas only lets location editors change the picking order", function () {
    $warehouse = Warehouse::first();
    $route     = route("grp.org.warehouses.show.infrastructure.warehouse_areas.index", [
        $this->organisation->slug,
        $warehouse->slug
    ]);

    $user = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    )->getUser();
    $user->givePermissionTo("locations.{$warehouse->id}.view");
    actingAs($user->fresh());

    get($route)->assertInertia(fn (AssertableInertia $page) => $page->where("canEditPickingPosition", false));

    $user->givePermissionTo("locations.{$warehouse->id}.edit");
    actingAs($user->fresh());

    get($route)->assertInertia(fn (AssertableInertia $page) => $page->where("canEditPickingPosition", true));
});

test("UI Show warehouse area", function () {
    $warehouse     = Warehouse::first();
    $warehouseArea = $warehouse->warehouseAreas->first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.infrastructure.warehouse_areas.show", [
            $this->organisation->slug,
            $warehouse->slug,
            $warehouseArea->slug

        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($warehouseArea) {
        $page
            ->component("Org/Warehouse/WarehouseArea")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has('navigation')
            ->has('tabs')
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $warehouseArea->name)->etc()
            );
    });
});

test("UI Index Org Stocks", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.index", [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Inventory/OrgStocks")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'Current SKOs')->etc()
            );
    });
});

test("UI Index Org Stock Families", function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.inventory.org_stock_families.index", [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Inventory/OrgStockFamilies")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'SKO Families')->etc()
            );
    });
});

test("UI Index Stock Families", function () {
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.goods.stock-families.index")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Goods/StockFamilies")
            ->has("title")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'Master SKO Families')->etc()
            );
    });
});

test("UI Create stock family", function () {
    $response = get(
        route("grp.goods.stock-families.create")
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("CreateModel")
            ->has("title")
            ->has("breadcrumbs", 4)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "New SKO family")->etc()
            )
            ->has("formData");
    });
});

test("UI index inventory stored item", function () {
    $response = get(
        route("grp.org.warehouses.show.inventory.stored_items.current.index", [
            $this->organisation->slug,
            Warehouse::first()->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Fulfilment/StoredItems")
            ->has("title")
            ->has("breadcrumbs", 4)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "Customer's SKOs")->etc()
            )
            ->has("tabs");
    });
});

test('UI get section route inventory dashboard', function () {
    $warehouse    = Warehouse::first();
    $sectionScope = GetSectionRoute::make()->handle('grp.org.warehouses.show.inventory.dashboard', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $warehouse->slug
    ]);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::INVENTORY->value)
        ->and($sectionScope->model_slug)->toBe($warehouse->slug);
});

test('UI get section route infrastructure index', function () {
    $warehouse    = Warehouse::first();
    $sectionScope = GetSectionRoute::make()->handle("grp.org.warehouses.show.infrastructure.locations.index", [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $warehouse->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::INVENTORY_INFRASTRUCTURE->value)
        ->and($sectionScope->model_slug)->toBe($warehouse->slug);
});

test('UI show incoming hub', function () {
    $warehouse = Warehouse::first();
    $this->withoutExceptionHandling();
    $response = get(
        route('grp.org.warehouses.show.incoming.backlog', [
            $this->organisation->slug,
            $warehouse->slug
        ])
    );
    $hasFulfilment = $this->organisation->fulfilments()->exists();
    $response->assertInertia(function (AssertableInertia $page) use ($hasFulfilment) {
        $page
            ->component('Org/Incoming/IncomingHub')
            ->has('dashboard.dimension.items', $hasFulfilment ? 5 : 4)
            ->where('dashboard.dimension.items', fn ($items) => collect($items)->contains('key', 'pallet_deliveries') === $hasFulfilment)
            ->where('dashboard.dimension.items.1.key', 'partner_stock_deliveries')
            ->where('dashboard.dimension.items.2.key', 'agent_stock_deliveries')
            ->where('dashboard.metrics.0.key', 'arriving')
            ->has('dashboard.data.agent_stock_deliveries.booked_in');
    });
});

test('UI get section route incoming backlog', function () {
    $warehouse    = Warehouse::first();
    $sectionScope = GetSectionRoute::make()->handle("grp.org.warehouses.show.incoming.backlog", [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $warehouse->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::INVENTORY_INCOMING->value)
        ->and($sectionScope->model_slug)->toBe($warehouse->slug);
});

test('UI get section route org warehouses index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.warehouses.index', [
        'organisation' => $this->organisation->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_WAREHOUSE->value)
        ->and($sectionScope->model_slug)->toBe($this->organisation->slug);
});

test('UI Create warehouse', function () {
    $this->withoutExceptionHandling();
    get(route('grp.org.warehouses.create', [$this->organisation->slug]))
        ->assertInertia(function (AssertableInertia $page) {
            $page->component('CreateModel')->has('formData');
        });
});

test('UI low stock audits sorts locations ascending and descending', function () {
    $warehouse = createWarehouse();
    $stock     = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE]));
    $orgStock  = StoreOrgStock::make()->action($this->organisation, $stock);

    foreach (['LSA-A1', 'LSA-Z9'] as $locationCode) {
        $location         = StoreLocation::make()->action($warehouse, array_merge(Location::factory()->definition(), ['code' => $locationCode]));
        $locationOrgStock = StoreLocationOrgStock::make()->action($orgStock, $location, []);
        UpdateLocationOrgStock::make()->action($locationOrgStock, ['quantity' => 1]);
    }
    OrgStockHydrateQuantityInLocations::run($orgStock->id);

    $this->withoutExceptionHandling();

    $locationCodesFor = function (string $sort) use ($warehouse, $orgStock) {
        $response = get(route('grp.org.warehouses.show.inventory.org_stocks.low_stock_audits.index', [
            $this->organisation->slug,
            $warehouse->slug,
            'low_stock_audits_sort' => $sort,
        ]));

        $row = collect($response->viewData('page')['props']['lowStockAudits']['data'])->firstWhere('id', $orgStock->id);

        return collect($row['locations'])->pluck('code')->all();
    };

    expect($locationCodesFor('locations'))->toBe(['LSA-A1', 'LSA-Z9'])
        ->and($locationCodesFor('-locations'))->toBe(['LSA-Z9', 'LSA-A1']);
});

test('UI low stock audits keeps a SKO listed until its empty location is counted too', function () {
    $warehouse = createWarehouse();
    $stock     = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE]));
    $orgStock  = StoreOrgStock::make()->action($this->organisation, $stock);

    $withStock = StoreLocationOrgStock::make()->action($orgStock, StoreLocation::make()->action($warehouse, array_merge(Location::factory()->definition(), ['code' => 'LSA-FULL'])), []);
    UpdateLocationOrgStock::make()->action($withStock, ['quantity' => 2]);
    $empty = StoreLocationOrgStock::make()->action($orgStock, StoreLocation::make()->action($warehouse, array_merge(Location::factory()->definition(), ['code' => 'LSA-EMPTY'])), []);
    OrgStockHydrateQuantityInLocations::run($orgStock->id);

    $this->withoutExceptionHandling();

    $listedRow = function () use ($warehouse, $orgStock) {
        $response = get(route('grp.org.warehouses.show.inventory.org_stocks.low_stock_audits.index', [$this->organisation->slug, $warehouse->slug]));

        return collect($response->viewData('page')['props']['lowStockAudits']['data'])->firstWhere('id', $orgStock->id);
    };

    AuditLocationOrgStock::make()->action($withStock->refresh(), []);

    expect(collect($listedRow()['locations'])->pluck('is_low_stock_checked', 'code')->all())->toBe(['LSA-EMPTY' => false, 'LSA-FULL' => true]);

    AuditLocationOrgStock::make()->action($empty->refresh(), ['quantity' => 0]);

    expect($listedRow())->toBeNull();
});

test('the skos tab of a location filters by its search box and sorts by reference', function () {
    $warehouse = createWarehouse();
    $location  = StoreLocation::make()->action($warehouse, Location::factory()->definition());
    $orgStocks = createOrgStocks($this->organisation, array_slice(createStocks($this->group), 0, 2));

    foreach ($orgStocks as $orgStock) {
        StoreLocationOrgStock::make()->action($orgStock, $location, ['type' => LocationStockTypeEnum::PICKING]);
    }

    [$wanted, $other] = $orgStocks;
    expect($wanted->code)->not->toBe($other->code);

    $codesShown = fn (array $query): array => collect(
        $this->withoutVite()->get(route('grp.org.warehouses.show.infrastructure.locations.show', array_merge(
            [$this->organisation->slug, $warehouse->slug, $location->slug, 'tab' => 'org_stocks'],
            $query
        )))->assertOk()->viewData('page')['props']['org_stocks']['data']
    )->pluck('code')->all();

    expect($codesShown([]))->toContain($wanted->code, $other->code)
        ->and($codesShown(['org_stocks_filter' => ['global' => $wanted->code]]))->toBe([$wanted->code]);

    $ascending = $codesShown(['org_stocks_sort' => 'code']);
    expect($codesShown(['org_stocks_sort' => '-code']))->toBe(array_reverse($ascending));
});

test('a SKO whose stock falls below its minimum shows on the below minimum stock list and dashboard until restocked', function () {
    $warehouse        = createWarehouse();
    $stock            = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE]));
    $orgStock         = StoreOrgStock::make()->action($this->organisation, $stock);
    $location         = StoreLocation::make()->action($warehouse, array_merge(Location::factory()->definition(), ['code' => 'BMS-A1']));
    $locationOrgStock = StoreLocationOrgStock::make()->action($orgStock, $location, []);
    UpdateLocationOrgStock::make()->action($locationOrgStock, ['quantity' => 3]);
    OrgStockHydrateQuantityInLocations::run($orgStock->id);

    $this->withoutExceptionHandling();

    $listedRow = function (string $routeName) use ($warehouse, $orgStock) {
        $response = get(route($routeName, [$this->organisation->slug, $warehouse->slug, 'minimum_stocks_filter' => ['global' => $orgStock->code]]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Inventory/OrgStocksBelowMinimumStock'));

        return collect($response->viewData('page')['props']['orgStocks']['data'])->firstWhere('id', $orgStock->id);
    };
    $belowMinimumCount = function () use ($warehouse) {
        WarehouseHydrateOrgStocksBelowMinimumStock::run($warehouse);

        return $warehouse->stats->refresh()->number_org_stocks_below_minimum_stock;
    };

    $baseline = $belowMinimumCount();
    expect($listedRow('grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock.index'))->toBeNull()
        ->and($listedRow('grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock.levels'))->toMatchArray(['minimum_stock' => null, 'stock' => 3.0]);

    patch(route('grp.org.warehouses.show.inventory.org_stocks.update', [$this->organisation->slug, $warehouse->slug, $orgStock->slug]), ['minimum_stock' => 10])
        ->assertSessionHasNoErrors();

    expect((float) $orgStock->refresh()->minimum_stock)->toBe(10.0)
        ->and($belowMinimumCount())->toBe($baseline + 1)
        ->and($listedRow('grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock.index'))->toMatchArray(['minimum_stock' => 10.0, 'stock' => 3.0, 'shortfall' => 7.0]);

    $card = collect(get(route('grp.org.warehouses.show.inventory.dashboard', [$this->organisation->slug, $warehouse->slug]))
        ->assertOk()
        ->inertiaProps()['statsBox'])->firstWhere('key', 'below_minimum_stock');
    expect($card['value'])->toBe($baseline + 1);

    $procurementRow = collect(get(route('grp.org.procurement.below_minimum_stock.index', [$this->organisation->slug, 'minimum_stocks_filter' => ['global' => $orgStock->code]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Inventory/OrgStocksBelowMinimumStock')->where('warehouse', $this->organisation->warehouses()->orderBy('id')->first()->slug))
        ->viewData('page')['props']['orgStocks']['data'])->firstWhere('id', $orgStock->id);
    expect($procurementRow)->toMatchArray(['minimum_stock' => 10.0, 'shortfall' => 7.0, 'on_order' => 0.0]);

    get(route('grp.org.procurement.below_minimum_stock.levels', [$this->organisation->slug]))->assertOk();

    $procurementCard = collect(get(route('grp.org.procurement.dashboard', [$this->organisation->slug]))
        ->assertOk()
        ->inertiaProps()['dashboardCards'])->firstWhere('label', 'Below minimum stock');
    expect($procurementCard['value'])->toBe($baseline + 1)
        ->and($procurementCard['attention'])->toBeTrue();

    UpdateLocationOrgStock::make()->action($locationOrgStock->refresh(), ['quantity' => 12]);
    OrgStockHydrateQuantityInLocations::run($orgStock->id);

    expect($belowMinimumCount())->toBe($baseline)
        ->and($listedRow('grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock.index'))->toBeNull();
});

test('the stock supervisors are notified once when a SKO falls below its minimum, and again only after it was restocked', function () {
    Notification::fake();

    $warehouse        = createWarehouse();
    $stock            = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE]));
    $orgStock         = StoreOrgStock::make()->action($this->organisation, $stock);
    $location         = StoreLocation::make()->action($warehouse, array_merge(Location::factory()->definition(), ['code' => 'BMS-N1']));
    $locationOrgStock = StoreLocationOrgStock::make()->action($orgStock, $location, []);
    UpdateLocationOrgStock::make()->action($locationOrgStock, ['quantity' => 3]);
    OrgStockHydrateQuantityInLocations::run($orgStock->id);

    $this->user->givePermissionTo("supervisor-stocks.$warehouse->id");

    $alertsAboutOrgStock = function () use ($orgStock): int {
        return Notification::sent($this->user, OrgStocksBelowMinimumStockNotification::class)
            ->filter(fn (OrgStocksBelowMinimumStockNotification $notification) => in_array($orgStock->code, $notification->codes))
            ->count();
    };

    $orgStock->update(['minimum_stock' => 10]);
    WarehouseHydrateOrgStocksBelowMinimumStock::run($warehouse);

    expect($alertsAboutOrgStock())->toBe(1)
        ->and($orgStock->refresh()->minimum_stock_alerted_at)->not->toBeNull();

    $notification = Notification::sent($this->user, OrgStocksBelowMinimumStockNotification::class)->last();
    expect($notification->toArray($this->user)['route'])->toBe([
        'name'       => 'grp.org.warehouses.show.inventory.org_stocks.below_minimum_stock.index',
        'parameters' => [$this->organisation->slug, $warehouse->slug],
    ]);

    WarehouseHydrateOrgStocksBelowMinimumStock::run($warehouse);
    expect($alertsAboutOrgStock())->toBe(1);

    UpdateLocationOrgStock::make()->action($locationOrgStock->refresh(), ['quantity' => 12]);
    OrgStockHydrateQuantityInLocations::run($orgStock->id);
    WarehouseHydrateOrgStocksBelowMinimumStock::run($warehouse);

    expect($alertsAboutOrgStock())->toBe(1)
        ->and($orgStock->refresh()->minimum_stock_alerted_at)->toBeNull();

    UpdateLocationOrgStock::make()->action($locationOrgStock->refresh(), ['quantity' => 4]);
    OrgStockHydrateQuantityInLocations::run($orgStock->id);
    WarehouseHydrateOrgStocksBelowMinimumStock::run($warehouse);

    expect($alertsAboutOrgStock())->toBe(2);

    $orgStock->update(['minimum_stock' => null]);
    WarehouseHydrateOrgStocksBelowMinimumStock::run($warehouse);

    expect($orgStock->refresh()->minimum_stock_alerted_at)->toBeNull();
});

test('a SKO minimum stock can be cleared but never negative', function () {
    $warehouse = createWarehouse();
    $stock     = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE]));
    $orgStock  = StoreOrgStock::make()->action($this->organisation, $stock);
    $updateUrl = route('grp.org.warehouses.show.inventory.org_stocks.update', [$this->organisation->slug, $warehouse->slug, $orgStock->slug]);

    patch($updateUrl, ['minimum_stock' => -1])->assertSessionHasErrors('minimum_stock');
    expect($orgStock->refresh()->minimum_stock)->toBeNull();

    patch($updateUrl, ['minimum_stock' => 5])->assertSessionHasNoErrors();
    patch($updateUrl, ['minimum_stock' => null])->assertSessionHasNoErrors();
    expect($orgStock->refresh()->minimum_stock)->toBeNull();
});

test('tasks asked of the warehouse stay on its inventory page with how long they have waited', function () {
    $warehouse      = createWarehouse();
    $otherWarehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::run($this->organisation, \App\Models\Inventory\Warehouse::factory()->definition());
    $location       = StoreLocation::make()->action($warehouse, Location::factory()->definition());
    $otherLocation  = StoreLocation::make()->action($otherWarehouse, Location::factory()->definition());
    $baseline       = IndexWarehouseStaffTasks::openSummary($warehouse)['open'];

    $task = fn (Location $location, string $subject) => \App\Actions\Tasks\StoreStaffTask::make()->action($this->user, [
        'subject'    => $subject,
        'department' => 'warehouse',
        'model_type' => 'Location',
        'model_id'   => $location->id,
    ]);

    $waiting = $task($location, 'Count this location');
    $waiting->update(['created_at' => now()->subDays(40), 'due_at' => now()->subDays(30)]);
    $task($location, 'Already counted')->update(['status' => \App\Enums\Tasks\StaffTaskStatusEnum::DONE, 'closed_at' => now()]);
    $task($otherLocation, 'Another warehouse');

    $summary = IndexWarehouseStaffTasks::openSummary($warehouse);
    expect($summary['open'])->toBe($baseline + 1)
        ->and($summary['overdue'])->toBeGreaterThanOrEqual(1)
        ->and($summary['oldest_days'])->toBeGreaterThanOrEqual(40);

    $rows = collect(get(route('grp.org.warehouses.show.inventory.staff_tasks.index', [$this->organisation->slug, $warehouse->slug]))
        ->assertOk()
        ->inertiaProps()['tasks']['data']);

    expect($rows->pluck('subject')->all())->toContain('Count this location')
        ->not->toContain('Already counted')
        ->not->toContain('Another warehouse')
        ->and($rows->firstWhere('reference', $waiting->reference))->toMatchArray(['days_waiting' => 40, 'is_overdue' => true, 'linked' => $location->code]);

    $gauge = collect(get(route('grp.org.warehouses.show.inventory.dashboard', [$this->organisation->slug, $warehouse->slug]))
        ->assertOk()
        ->inertiaProps()['actionGauges'])->firstWhere('key', 'warehouse_tasks');
    expect($gauge['value'])->toBe($baseline + 1)
        ->and($gauge['secondary']['value'])->toBeGreaterThanOrEqual(1)
        ->and($gauge['route']['name'])->toBe('grp.org.warehouses.show.inventory.staff_tasks.index');
});

test('phone sync issues of the warehouse are listed read only for its stock supervisors, with a tile on the inventory page', function () {
    $warehouse = createWarehouse();
    $issue     = fn (string $state, array $attributes = []) => \App\Models\SysAdmin\MobileOfflineOperation::create(array_merge([
        'group_id'        => $warehouse->group_id,
        'organisation_id' => $warehouse->organisation_id,
        'warehouse_id'    => $warehouse->id,
        'user_id'         => $this->user->id,
        'platform'        => 'android',
        'app_version'     => '0.1.0 (12)',
        'operation'       => 'audit_location',
        'payload'         => [],
        'synced_at'       => now(),
        'performed_at'    => now()->subMinutes(5),
        'state'           => $state,
        'outcome_reason'  => 'other_change',
        'server_snapshot' => ['answer' => ['message' => 'Counted 4 on the shelf, Aiku had 6']],
    ], $attributes));

    $open = $issue(\App\Models\SysAdmin\MobileOfflineOperation::STATE_CONFLICT);
    $issue(\App\Models\SysAdmin\MobileOfflineOperation::STATE_RESOLVED, ['resolved_at' => now()]);
    $issue(\App\Models\SysAdmin\MobileOfflineOperation::STATE_APPLIED);
    $route = route('grp.org.warehouses.show.inventory.phone_sync_issues.index', [$this->organisation->slug, $warehouse->slug]);

    $rows = collect(get($route)->assertOk()->inertiaProps()['issues']['data']);
    expect($rows->pluck('id')->all())->toBe([$open->id])
        ->and($rows->first())->toMatchArray([
            'action'      => 'Location audit',
            'reason'      => 'Counted 4 on the shelf, Aiku had 6',
            'code'        => 'AIKU-SYNC-004',
            'code_url'    => 'https://aiku.io/docs/aiku-sync-004',
            'device'      => 'android · 0.1.0 (12)',
            'state_label' => 'Conflict',
            'is_open'     => true,
        ]);

    $gauge = collect(get(route('grp.org.warehouses.show.inventory.dashboard', [$this->organisation->slug, $warehouse->slug]))->assertOk()->inertiaProps()['actionGauges'])
        ->firstWhere('key', 'phone_sync_issues');
    expect($gauge['value'])->toBe(1)
        ->and($gauge['total'])->toBe(2)
        ->and($gauge['route']['name'])->toBe('grp.org.warehouses.show.inventory.phone_sync_issues.index');

    $oldest = $issue(\App\Models\SysAdmin\MobileOfflineOperation::STATE_REFUSED, ['operation' => 'pick', 'synced_at' => now()->subDays(2)]);
    $middle = $issue(\App\Models\SysAdmin\MobileOfflineOperation::STATE_BLOCKED, ['operation' => 'move_stock', 'synced_at' => now()->subDay()]);
    $sorted = fn (?string $sort) => collect(get($route.($sort ? '?phone_sync_issues_sort='.$sort : ''))->assertOk()->inertiaProps()['issues']['data'])->pluck('id')->intersect([$open->id, $middle->id, $oldest->id])->values()->all();

    expect($sorted(null))->toBe([$open->id, $middle->id, $oldest->id])
        ->and($sorted('-since'))->toBe([$open->id, $middle->id, $oldest->id])
        ->and($sorted('since'))->toBe([$oldest->id, $middle->id, $open->id])
        ->and($sorted('action'))->toBe([$open->id, $middle->id, $oldest->id])
        ->and($sorted('-action'))->toBe([$oldest->id, $middle->id, $open->id])
        ->and($sorted('state'))->toBe([$middle->id, $open->id, $oldest->id])
        ->and($sorted('-state'))->toBe([$oldest->id, $open->id, $middle->id]);

    $clerk = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->group,
        array_merge(\App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []])
    )->getUser();
    $clerk->givePermissionTo("stocks.$warehouse->id.view");
    actingAs($clerk->fresh());

    get($route)->assertForbidden();
    expect(collect(get(route('grp.org.warehouses.show.inventory.dashboard', [$this->organisation->slug, $warehouse->slug]))->assertOk()->inertiaProps()['actionGauges'])->pluck('key'))
        ->not->toContain('phone_sync_issues');
});

test('stock families export has the families of the organisation in inventory and every family in goods', function () {
    $otherOrganisation = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        ...\App\Models\SysAdmin\Organisation::factory()->definition(),
        'code' => 'fx'.rand(1000, 9999),
        'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
    ]);
    $storeStockFamily = fn (string $code) => \App\Actions\Goods\StockFamily\StoreStockFamily::make()->action(
        $this->group,
        [...\App\Models\Goods\StockFamily::factory()->definition(), 'code' => $code.rand(100000, 999999)]
    );

    $stockFamily      = $storeStockFamily('FXOWN');
    $otherStockFamily = $storeStockFamily('FXOTHER');
    \App\Actions\Inventory\OrgStockFamily\StoreOrgStockFamily::make()->action($this->organisation, $stockFamily, []);
    \App\Actions\Inventory\OrgStockFamily\StoreOrgStockFamily::make()->action($otherOrganisation, $otherStockFamily, []);

    $csv = get(route('grp.org.warehouses.show.inventory.org_stock_families.export', [$this->organisation->slug, createWarehouse()->slug, 'type' => 'csv']))->assertOk()->getFile()->getContent();

    expect($csv)->toContain('"#","Code","Status","Name","Created At"')
        ->toContain('"'.$stockFamily->code.'"')
        ->not->toContain('"'.$stockFamily->slug.'"')
        ->not->toContain('"'.$otherStockFamily->code.'"');

    $groupCsv = get(route('grp.goods.stock-families.export', ['type' => 'csv']))->assertOk()->getFile()->getContent();

    expect($groupCsv)->toContain('"'.$stockFamily->code.'"')
        ->toContain('"'.$otherStockFamily->code.'"');
});

test('inventory pages and exports only open records of the organisation of the warehouse in the address', function () {
    $warehouse         = createWarehouse();
    $otherOrganisation = \App\Models\SysAdmin\Organisation::where('code', 'other')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            ...\App\Models\SysAdmin\Organisation::factory()->definition(),
            'code' => 'other',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ]);

    $statuses = function (\App\Models\SysAdmin\Organisation $recordOrganisation) use ($warehouse) {
        $stockFamily = \App\Actions\Goods\StockFamily\StoreStockFamily::make()->action($this->group, \App\Models\Goods\StockFamily::factory()->definition());
        $stock       = StoreStock::make()->action($stockFamily, [...Stock::factory()->definition(), 'state' => StockStateEnum::ACTIVE]);

        $orgStockFamily = \App\Actions\Inventory\OrgStockFamily\StoreOrgStockFamily::make()->action($recordOrganisation, $stockFamily, []);
        $orgStock       = StoreOrgStock::make()->action($recordOrganisation, $stock);
        $orgStock->update(['org_stock_family_id' => $orgStockFamily->id]);

        $batchCode = \App\Actions\Dispatching\BatchCode\StoreBatchCode::make()->inOrganisation($recordOrganisation, [
            'code'         => 'SCOPE'.$recordOrganisation->id,
            'org_stock_id' => $orgStock->id,
        ]);
        $history = \App\Models\Inventory\OrganisationStockHistory::firstOrCreate(
            ['organisation_id' => $recordOrganisation->id, 'date' => now()->format('Y-m-d')],
            [
                'group_id'                       => $this->group->id,
                'number_org_stocks'              => 0,
                'number_out_of_stock_org_stocks' => 0,
                'number_location_org_stocks'     => 0,
            ]
        );

        $inStock  = ['orgStock' => $orgStock->slug];
        $inFamily = ['orgStockFamily' => $orgStockFamily->slug, 'orgStock' => $orgStock->slug];

        return collect([
            'org_stock_histories.show'                                         => ['organisationStockHistory' => $history->id],
            'org_stock_histories.show.export'                                  => ['organisationStockHistory' => $history->id],
            'batch_codes.show'                                                 => ['batchCode' => $batchCode->id],
            'batch_codes.edit'                                                 => ['batchCode' => $batchCode->id],
            'batch_codes.delivery_notes.export'                                => ['batchCode' => $batchCode->id],
            'org_stocks.all_org_stocks.show'                                   => $inStock,
            'org_stocks.all_org_stocks.edit'                                   => $inStock,
            'org_stocks.current_org_stocks.composition'                        => $inStock,
            'org_stocks.all_org_stocks.show.stock_history'                     => $inStock,
            'org_stocks.all_org_stocks.show.stock_history.export'              => $inStock,
            'org_stocks.all_org_stocks.show.procurement'                       => $inStock,
            'org_stocks.all_org_stocks.show.labels'                            => $inStock,
            'org_stocks.all_org_stocks.show.products'                          => $inStock,
            'org_stocks.all_org_stocks.show.delivery_notes'                    => $inStock,
            'org_stocks.all_org_stocks.show.batch_codes'                       => $inStock,
            'org_stocks.all_org_stocks.show.batch_codes.create'                => $inStock,
            'org_stock_families.show'                                          => ['orgStockFamily' => $orgStockFamily->slug],
            'org_stock_families.invoices'                                      => ['orgStockFamily' => $orgStockFamily->slug],
            'org_stock_families.show.org_stocks.index'                         => ['orgStockFamily' => $orgStockFamily->slug],
            'org_stock_families.show.org_stocks.export'                        => ['orgStockFamily' => $orgStockFamily->slug],
            'org_stock_families.show.org_stocks.show'                          => $inFamily,
            'org_stock_families.show.org_stocks.edit'                          => $inFamily,
            'org_stock_families.show.org_stocks.show.stock_history'            => $inFamily,
            'org_stock_families.show.org_stocks.show.stock_history.export'     => $inFamily,
            'org_stock_families.show.org_stocks.show.procurement'              => $inFamily,
            'org_stock_families.show.org_stocks.show.labels'                   => $inFamily,
            'org_stock_families.show.org_stocks.show.products'                 => $inFamily,
            'org_stock_families.show.org_stocks.show.delivery_notes'           => $inFamily,
            'org_stock_families.show.org_stocks.show.batch_codes'              => $inFamily,
            'org_stock_families.show.org_stocks.show.batch_codes.create'       => $inFamily,
        ])->map(fn (array $record, string $name) => get(route('grp.org.warehouses.show.inventory.'.$name, [
            'organisation' => $this->organisation->slug,
            'warehouse'    => $warehouse->slug,
            ...$record,
            ...(str_ends_with($name, 'export') ? ['type' => 'csv'] : []),
        ]))->getStatusCode());
    };

    expect($statuses($this->organisation)->reject(fn (int $status) => $status === 200)->all())->toBe([])
        ->and($statuses($otherOrganisation)->reject(fn (int $status) => $status === 404)->all())->toBe([]);
});

test('a SKO is only changed through a warehouse of its own organisation', function () {
    $warehouse         = createWarehouse();
    $otherOrganisation = \App\Models\SysAdmin\Organisation::where('code', 'other')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            ...\App\Models\SysAdmin\Organisation::factory()->definition(),
            'code' => 'other',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ]);

    $save = function (\App\Models\SysAdmin\Organisation $recordOrganisation) use ($warehouse) {
        $stock     = StoreStock::make()->action($this->group, [...Stock::factory()->definition(), 'state' => StockStateEnum::ACTIVE]);
        $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
        $orgStock  = StoreOrgStock::make()->action($recordOrganisation, $stock);
        $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);
        $orgStock->update(['is_single_trade_unit' => true, 'minimum_stock' => null, 'barcode' => null]);

        $skoBarcode  = 'SCOPE-'.$orgStock->id;
        $unitBarcode = '50'.substr((string) hrtime(true), -11);

        $statuses = collect([
            'update'              => ['minimum_stock' => 7],
            'ephemeral_note'      => ['note' => 'Fragile this week', 'expires_in_days' => 7],
            'assign_sko_barcode'  => ['barcode' => $skoBarcode],
            'update_unit_barcode' => ['unit_barcode' => $unitBarcode],
        ])->map(fn (array $data, string $name) => patch(route('grp.org.warehouses.show.inventory.org_stocks.'.$name, [
            $this->organisation->slug,
            $warehouse->slug,
            $orgStock->slug,
        ]), $data)->assertSessionHasNoErrors()->getStatusCode())->unique()->values()->all();

        $orgStock->refresh();

        return [
            'statuses' => $statuses,
            'saved'    => [
                (float) $orgStock->minimum_stock === 7.0,
                $orgStock->ephemeral_note === 'Fragile this week',
                $orgStock->barcode === $skoBarcode,
                $tradeUnit->refresh()->barcode === $unitBarcode,
            ],
        ];
    };

    expect($save($this->organisation)['saved'])->toBe([true, true, true, true])
        ->and($save($otherOrganisation))->toBe(['statuses' => [404], 'saved' => [false, false, false, false]]);
});

test('the batch codes and the edit page of a SKO opened from its family stay on the family path', function () {
    $warehouse   = createWarehouse();
    $stockFamily = \App\Actions\Goods\StockFamily\StoreStockFamily::make()->action($this->group, \App\Models\Goods\StockFamily::factory()->definition());
    $stock       = StoreStock::make()->action($stockFamily, [...Stock::factory()->definition(), 'state' => StockStateEnum::ACTIVE]);

    $orgStockFamily = \App\Actions\Inventory\OrgStockFamily\StoreOrgStockFamily::make()->action($this->organisation, $stockFamily, []);
    $orgStock       = StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['org_stock_family_id' => $orgStockFamily->id]);

    $batchCode = \App\Actions\Dispatching\BatchCode\StoreBatchCode::make()->action($warehouse, [
        'code'         => 'FAMILYPATH'.$orgStock->id,
        'org_stock_id' => $orgStock->id,
    ]);

    $skoRoute   = 'grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.show';
    $parameters = [
        'organisation'   => $this->organisation->slug,
        'warehouse'      => $warehouse->slug,
        'orgStockFamily' => $orgStockFamily->slug,
        'orgStock'       => $orgStock->slug,
    ];
    $crumbLabels = fn (array $breadcrumbs) => collect($breadcrumbs)->pluck('modelWithIndex.model.label')->filter()->values()->all();
    $skoCrumb    = fn (array $breadcrumbs) => collect($breadcrumbs)->firstWhere('modelWithIndex.model.label', $orgStock->code)['modelWithIndex']['model']['route'];

    $index = get(route($skoRoute.'.batch_codes', $parameters))->assertOk()->viewData('page')['props'];
    expect(collect($index['data']['data'])->pluck('id')->all())->toBe([$batchCode->id])
        ->and($crumbLabels($index['breadcrumbs']))->toBe([$orgStockFamily->code, $orgStock->code])
        ->and($skoCrumb($index['breadcrumbs']))->toBe(['name' => $skoRoute, 'parameters' => $parameters])
        ->and($index['pageHead']['actions'][0]['route'])->toBe(['name' => $skoRoute.'.batch_codes.create', 'parameters' => $parameters]);

    $create = get(route($skoRoute.'.batch_codes.create', $parameters))->assertOk()->viewData('page')['props'];
    expect($crumbLabels($create['breadcrumbs']))->toBe([$orgStockFamily->code, $orgStock->code])
        ->and($skoCrumb($create['breadcrumbs']))->toBe(['name' => $skoRoute, 'parameters' => $parameters])
        ->and($create['pageHead']['actions'][0]['route'])->toBe(['name' => $skoRoute.'.batch_codes', 'parameters' => $parameters])
        ->and($create['formData']['route']['body']['org_stock_id'])->toBe($orgStock->id);

    \Pest\Laravel\post(route($create['formData']['route']['name'], $create['formData']['route']['parameters']), [
        'code' => 'FAMILYPATHNEW'.$orgStock->id,
        ...$create['formData']['route']['body'],
    ])->assertRedirect(route($skoRoute.'.batch_codes', $parameters));

    $editRoute  = preg_replace('/\.show$/', '.edit', $skoRoute);
    $sko        = get(route($skoRoute, $parameters))->assertOk()->viewData('page')['props'];
    $editButton = collect($sko['pageHead']['actions'])->firstWhere('label', 'Edit SKO');
    expect($editButton['route'])->toBe(['name' => $editRoute, 'parameters' => $parameters]);

    $edit        = get(route($editButton['route']['name'], $editButton['route']['parameters']))->assertOk()->viewData('page')['props'];
    $exitRoute   = $edit['pageHead']['actions'][0]['route'];
    $updateRoute = $edit['formData']['args']['updateRoute'];
    expect($crumbLabels($edit['breadcrumbs']))->toBe([$orgStockFamily->code, $orgStock->code])
        ->and($skoCrumb($edit['breadcrumbs']))->toBe(['name' => $skoRoute, 'parameters' => $parameters])
        ->and(route($exitRoute['name'], $exitRoute['parameters']))->toBe(route($skoRoute, $parameters))
        ->and($updateRoute['parameters'])->not->toHaveKey('orgStockFamily');

    patch(route($updateRoute['name'], $updateRoute['parameters']), ['minimum_stock' => 7])->assertSessionHasNoErrors();
    expect((float) $orgStock->refresh()->minimum_stock)->toBe(7.0);
});

test('a SKO still linked to a deleted location opens and shows only its other locations', function () {
    [$orgStock, $deletedLocation] = costFixStockInLocation($this->group, $this->organisation, 'GONELOC');
    $keptLocation                 = \App\Actions\Inventory\Location\StoreLocation::make()->action($deletedLocation->warehouse, array_merge(Location::factory()->definition(), ['code' => 'CF-GONELOC2']));
    \App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock::make()->action($orgStock, $keptLocation, ['type' => \App\Enums\Inventory\LocationStock\LocationStockTypeEnum::STORING]);
    $deletedLocation->delete();

    $page = get(route('grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $deletedLocation->warehouse->slug,
        'orgStock'     => $orgStock->slug,
    ]))->assertOk()->viewData('page');

    expect(json_encode($page['props']['showcase']))->toContain('"CF-GONELOC2"')->not->toContain('"CF-GONELOC"');
});
