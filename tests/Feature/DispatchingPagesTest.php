<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Catalogue\Product\GetProductsNeedReviewBadgeData;
use App\Actions\Dispatching\BatchCode\StoreBatchCode;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\Packing\StorePacking;
use App\Actions\Dispatching\PickedBay\AttachDeliveryNoteToPickedBay;
use App\Actions\Dispatching\PickedBay\Hydrators\PickedBayHydrateNumberDeliveryNotes;
use App\Actions\Dispatching\PickedBay\StorePickedBay;
use App\Actions\Dispatching\PickedBay\UI\GetPickedBayShowcase;
use App\Actions\Dispatching\PickedBay\UpdatePickedBay;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipper\Json\GetShippers;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dispatching\Trolley\AttachTrolleyToDeliveryNote;
use App\Actions\Dispatching\Trolley\DeleteTrolley;
use App\Actions\Dispatching\Trolley\DetachTrolleyFromDeliveryNote;
use App\Actions\Dispatching\Trolley\StoreTrolley;
use App\Actions\Dispatching\Trolley\SyncDeliveryNoteTrolleys;
use App\Actions\Dispatching\Trolley\UI\GetTrolleyShowcase;
use App\Actions\Dispatching\Trolley\UpdateTrolley;
use App\Actions\Dispatching\WaitingItems\GetCrmReturnedBadgeData;
use App\Actions\Dispatching\WaitingItems\GetCrmWaitingBadgeData;
use App\Actions\Dispatching\WaitingItems\GetDispatchingWaitingBadgeData;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentCustomer\UpdateFulfilmentCustomer;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturn;
use App\Actions\Fulfilment\Pallet\AttachPalletsToReturn;
use App\Actions\Fulfilment\Pallet\StorePallet;
use App\Actions\Fulfilment\StoredItem\StoreStoredItem;
use App\Actions\Fulfilment\StoredItem\UI\IndexStoredItemsInReturn;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Masters\MasterAsset\GetMasterUpdatedBadgeData;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletStoredItem\PalletStoredItemStateEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Http\Resources\Fulfilment\PalletReturnItemsWithStoredItemsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Dispatching\Trolley;
use App\Models\Fulfilment\Pallet;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Helpers\Address;
use App\Models\Helpers\Country;
use App\Models\Inventory\Location;
use App\Models\Inventory\PickedBay;
use App\Models\Inventory\Warehouse;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

require_once __DIR__.'/../Support/DispatchingHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    setUpDispatchingTest($this);
});

test('trolley crud and json and showcase', function () {
    $trolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'trolley_'.Str::random(4)]);
    expect($trolley)->toBeInstanceOf(Trolley::class);

    $trolley = UpdateTrolley::make()->action($trolley, ['name' => 'trolley_upd_'.Str::random(4)]);

    $showcase = GetTrolleyShowcase::run($trolley);
    expect($showcase)->toBeArray();

    get(route('grp.json.available_trolleys.list', [$this->warehouse->slug]))->assertOk();
    get(route('grp.json.unavailable_trolleys.list', [$this->warehouse->slug]))->assertOk();

    $deliveryNote = makeDeliveryNote($this);
    AttachTrolleyToDeliveryNote::make()->handle($trolley, $deliveryNote);
    expect(GetTrolleyShowcase::run($trolley->refresh())['delivery_note'])->toBe($deliveryNote->reference);
    DetachTrolleyFromDeliveryNote::make()->handle($trolley, $deliveryNote);

    SyncDeliveryNoteTrolleys::make()->handle($deliveryNote, ['trolleys' => [$trolley->id]]);

    return $trolley;
});

test('UI trolley pages', function () {
    $trolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'trolley_ui_'.Str::random(4)]);
    get(route('grp.org.warehouses.show.dispatching.trolleys.index', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.trolleys.create', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.trolleys.show', [$this->organisation->slug, $this->warehouse->slug, $trolley->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.trolleys.edit', [$this->organisation->slug, $this->warehouse->slug, $trolley->slug]))->assertOk();

    DeleteTrolley::make()->handle($trolley);
});

test('picked bay crud json showcase hydrator', function () {
    $pickedBay = StorePickedBay::make()->handle($this->warehouse, ['code' => 'BAY'.Str::random(4)]);
    expect($pickedBay)->toBeInstanceOf(PickedBay::class);

    $pickedBay = UpdatePickedBay::make()->handle($pickedBay, ['code' => 'BAYU'.Str::random(4)]);

    expect(GetPickedBayShowcase::run($pickedBay))->toBeArray();

    $deliveryNote = makeDeliveryNote($this);
    AttachDeliveryNoteToPickedBay::make()->handle($pickedBay, $deliveryNote);
    expect(GetPickedBayShowcase::run($pickedBay))->toMatchArray(['name' => $pickedBay->code, 'delivery_note' => $deliveryNote->reference]);

    PickedBayHydrateNumberDeliveryNotes::run($pickedBay->id);
});

test('UI picked bay pages', function () {
    $pickedBay = StorePickedBay::make()->handle($this->warehouse, ['code' => 'BAYUI'.Str::random(4)]);
    get(route('grp.org.warehouses.show.dispatching.picked_bays.index', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.picked_bays.create', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.picked_bays.show', [$this->organisation->slug, $this->warehouse->slug, $pickedBay->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.picked_bays.edit', [$this->organisation->slug, $this->warehouse->slug, $pickedBay->slug]))->assertOk();
});

test('dispatch clerk can view trolleys and picked bays but not create them', function () {
    $user = $this->adminGuest->getUser();
    setPermissionsTeamId($user->group_id);
    $originalRoles = $user->roles->pluck('name')->toArray();

    $user->syncRoles([RolesEnum::getRoleName('dispatch-clerk', $this->warehouse)]);
    Cache::tags('auth-user:'.$user->id)->flush();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    actingAs($user->refresh());

    $parameters = [$this->organisation->slug, $this->warehouse->slug];
    $headingActions = fn (string $routeName): array => array_values(array_filter(
        get(route($routeName, $parameters))->assertOk()->viewData('page')['props']['pageHead']['actions']
    ));

    expect($headingActions('grp.org.warehouses.show.dispatching.trolleys.index'))->toBe([])
        ->and($headingActions('grp.org.warehouses.show.dispatching.picked_bays.index'))->toBe([]);

    $trolley   = StoreTrolley::make()->handle($this->warehouse, ['name' => 'trolley_clerk_'.Str::random(4)]);
    $pickedBay = StorePickedBay::make()->handle($this->warehouse, ['code' => 'BAYC'.Str::random(4)]);
    expect(get(route('grp.org.warehouses.show.dispatching.trolleys.show', [...$parameters, $trolley->slug]))->assertOk()->viewData('page')['props']['pageHead']['actions'])->toBe([])
        ->and(get(route('grp.org.warehouses.show.dispatching.picked_bays.show', [...$parameters, $pickedBay->slug]))->assertOk()->viewData('page')['props']['pageHead']['actions'])->toBe([]);
    get(route('grp.org.warehouses.show.dispatching.trolleys.create', $parameters))->assertForbidden();
    get(route('grp.org.warehouses.show.dispatching.picked_bays.create', $parameters))->assertForbidden();

    setPermissionsTeamId($user->group_id);
    $user->syncRoles($originalRoles);
    Cache::tags('auth-user:'.$user->id)->flush();
    actingAs($user->refresh());
});

test('shippers json and waiting badges', function () {
    expect(GetShippers::run($this->organisation))->not->toBeNull();

    $user = $this->adminGuest->getUser();
    expect(GetDispatchingWaitingBadgeData::run($user))->toBeArray()
        ->and(GetCrmWaitingBadgeData::run($user))->toBeArray()
        ->and(GetCrmReturnedBadgeData::run($user))->toBeArray();
});

test('layout badge totals match the sum of their per shop breakdown', function () {
    $user = $this->adminGuest->getUser();

    $sumOf = fn (array $organisations, string $key) => collect($organisations)->flatMap(fn (array $organisation) => $organisation['shops'])->sum("$key.count");

    expect(GetCrmReturnedBadgeData::make()->totalCount($user))->toBe($sumOf(GetCrmReturnedBadgeData::run($user), 'return_crm_items'))
        ->and(GetMasterUpdatedBadgeData::make()->totalCount($user))->toBe($sumOf(GetMasterUpdatedBadgeData::run($user), 'master_updated_items'))
        ->and(GetProductsNeedReviewBadgeData::make()->totalCount($user))->toBe($sumOf(GetProductsNeedReviewBadgeData::run($user), 'needs_review_items'));
});

test('UI dispatching item and courier index pages', function () {
    get(route('grp.org.warehouses.show.dispatching.waiting_items_still_picking', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.waiting_crm_items', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.dispatching.waiting_crm_items_still_picking', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.shops.show.ordering.couriers.index', [$this->organisation->slug, $this->shop->slug]))->assertOk();
    get(route('grp.org.shops.show.ordering.delivery-notes.index', [$this->organisation->slug, $this->shop->slug]))->assertOk();
});

test('waiting items list premium dispatch delivery notes first', function () {
    $state = \App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum::HANDLING;

    foreach (['warehouse', 'crm'] as $waitingType) {
        $byDeliveryNote = \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingDeliveryNoteItemsGroupedByDeliveryNote::make()->handle($this->warehouse, $waitingType, $state)
            ->getCollection()->pluck('delivery_note_is_premium_dispatch')->map(fn ($isPremium) => (bool)$isPremium)->all();
        $itemized = \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingDeliveryNoteItemsItemized::make()->handle($this->warehouse, $waitingType, $state)
            ->getCollection()->pluck('delivery_note_is_premium_dispatch')->map(fn ($isPremium) => (bool)$isPremium)->all();
        $byItem = \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingDeliveryNoteItemsGroupedByItem::make()->handle($this->warehouse, $waitingType, $state)
            ->getCollection()->pluck('has_premium_dispatch')->map(fn ($isPremium) => (bool)$isPremium)->all();

        foreach ([$byDeliveryNote, $itemized, $byItem] as $flags) {
            $premiumFirst = $flags;
            rsort($premiumFirst);
            expect($flags)->toBe($premiumFirst);
        }
    }
});

test('json badges and picker packer lists', function () {
    get(route('grp.json.dispatching_waiting_badge'))->assertOk();
    get(route('grp.json.crm_waiting_badge'))->assertOk();
    get(route('grp.json.crm_return_badge'))->assertOk();
    get(route('grp.json.employees.packers', [$this->organisation->slug]))->assertOk();
    get(route('grp.json.employees.pickers', [$this->organisation->slug]))->assertOk();
});

test('json mini delivery note and valid for return', function () {
    $deliveryNote = makeDeliveryNote($this);
    getJson(route('grp.json.mini_delivery_note', [$deliveryNote->id]))->assertOk()->assertJsonPath('delivery_note.is_collection', false);
    get(route('grp.json.mini_delivery_note_shipments', [$deliveryNote->id]))->assertOk();

    $deliveryNote->updateQuietly(['collection_address_id' => $deliveryNote->shop->address_id]);
    getJson(route('grp.json.mini_delivery_note', [$deliveryNote->id]))->assertOk()->assertJsonPath('delivery_note.is_collection', true);
    get(route('grp.json.delivery_note_valid_for_return', [$this->warehouse->slug]))->assertOk();
});

test('a delivery note shipped by external on an order without a platform still opens, HELP-4089', function () {
    $deliveryNote = makeDeliveryNote($this);
    $deliveryNote->updateQuietly(['is_shipping_by_external' => true]);
    $this->order->updateQuietly(['platform_id' => null]);

    get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$deliveryNote->organisation->slug, $deliveryNote->warehouse->slug, $deliveryNote->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('box_stats.shipments_routes.submit_route.name', 'grp.models.delivery_note.shipment.store')->etc());
    getJson(route('grp.json.mini_delivery_note_shipments', [$deliveryNote->id]))
        ->assertOk()
        ->assertJsonPath('shipment.shipments_routes.submit_route.name', 'grp.models.delivery_note.shipment.store');
});

test('the delivery note page links PDF labels instead of sending them, and row reloads only build what they ask for', function () {
    $deliveryNote = makeDeliveryNote($this);
    $shipper      = StoreShipper::make()->action($this->organisation, ['code' => 'PDF'.Str::random(4), 'name' => 'Pdf label shipper', 'trade_as' => 'pdf'.Str::random(4)]);
    $shipment     = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'PDF'.Str::random(6)]);
    $shipment->updateQuietly(['label' => base64_encode('%PDF-label'), 'label_type' => ShipmentLabelTypeEnum::PDF]);

    $url  = route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$deliveryNote->organisation->slug, $deliveryNote->warehouse->slug, $deliveryNote->slug]);
    $page = get($url)->assertOk()->viewData('page');

    $shipmentProp = collect($page['props']['box_stats']['shipments'])->firstWhere('id', $shipment->id);
    expect($shipmentProp['label'])->toBeNull()
        ->and($shipmentProp['label_url'])->toBe(route('grp.pdfs.shipment-label', $shipment->id))
        ->and($page['props']['box_stats']['customer'])->toHaveKeys(['name', 'reference', 'email', 'phone', 'route'])
        ->and($page['props']['box_stats']['customer'])->not->toHaveKey('comms');

    $download = get($shipmentProp['label_url'])->assertOk();
    expect($download->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($download->getContent())->toBe('%PDF-label');

    $partial = get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $page['version'], 'X-Inertia-Partial-Component' => $page['component'], 'X-Inertia-Partial-Data' => 'box_stats,tab_counts'])
        ->assertOk()->json('props');
    expect($partial)->toHaveKeys(['box_stats', 'tab_counts'])
        ->and($partial)->not->toHaveKeys(['breadcrumbs', 'navigation', 'staff_chat', 'quick_pickers', 'consumables', 'pageHead']);

    $otherWarehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, ['code' => 'W'.substr(uniqid(), -6), 'name' => 'Neighbour warehouse']);
    $outside        = makeDeliveryNote($this);
    $outside->updateQuietly(['warehouse_id' => $otherWarehouse->id, 'reference' => $deliveryNote->reference.'0']);

    $next = get($url)->viewData('page')['props']['navigation']['next'];
    expect($next['route']['parameters']['deliveryNote'] ?? null)->not->toBe($outside->slug);

    $deliveryNote->shipments()->detach($shipment->id);
    $shipment->delete();
});

test('a queued delivery note with no picker still opens, INI-290', function () {
    $deliveryNote = makeDeliveryNote($this);
    $deliveryNote->updateQuietly(['state' => DeliveryNoteStateEnum::QUEUED, 'picker_user_id' => null, 'picker_id' => null]);

    get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$deliveryNote->organisation->slug, $deliveryNote->warehouse->slug, $deliveryNote->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('pageHead.actions.1.label', __('I will pick this'))->etc());
});

test('UI delivery notes in customer group and org stock', function () {
    $orgStock = makeOrgStock($this);
    get(route('grp.org.shops.show.crm.customers.show.delivery_notes.index', [$this->organisation->slug, $this->shop->slug, $this->customer->slug]))->assertOk();
    get(route('grp.org.shops.show.crm.customers.show.replacements.index', [$this->organisation->slug, $this->shop->slug, $this->customer->slug]))->assertOk();
    get(route('grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show.delivery_notes', [$this->organisation->slug, $this->warehouse->slug, $orgStock->slug]))->assertOk();
    get(route('grp.overview.ordering.delivery_notes.index'))->assertOk();
});

test('delivery note steps need dispatching, and undispatching needs a supervisor', function () {
    [$deliveryNote] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);

    $user          = $this->adminGuest->getUser();
    $originalRoles = $user->roles->pluck('name')->toArray();
    $can           = fn () => [
        $deliveryNote->canBeWorkedOnBy($user),
        $deliveryNote->canBeCancelledBy($user),
        \App\Actions\Dispatching\FulfilmentGate\StoreJobOrderFromShortfall::userCanCreateIn($user, $this->warehouse),
    ];

    actingAsUserWithRoles($user, [RolesEnum::getRoleName('warehouse-viewer', $this->warehouse)]);
    expect($can())->toBe([false, false, false]);
    patch(route('grp.models.delivery_note.update', $deliveryNote->id), [])->assertForbidden();
    patch(route('grp.models.delivery_note.state.auto_finish_waiting', $deliveryNote->id))->assertForbidden();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    actingAsUserWithRoles($user, [RolesEnum::getRoleName(RolesEnum::CUSTOMER_SERVICE_CLERK->value, $deliveryNote->shop)]);
    $stateBefore = $deliveryNote->refresh()->state;
    expect($deliveryNote->canBeWorkedOnBy($user))->toBeFalse()
        ->and($deliveryNote->canBeNotedBy($user))->toBeTrue();
    patch(route('grp.models.delivery_note.update', $deliveryNote->id), [])->assertForbidden();
    patch(route('grp.models.delivery_note.update', $deliveryNote->id), ['private_warehouse_note' => 'Check the seal', 'state' => DeliveryNoteStateEnum::DISPATCHED->value])->assertForbidden();
    patch(route('grp.models.delivery_note.update', $deliveryNote->id), ['private_warehouse_note' => 'Check the seal'])->assertSessionHasNoErrors();
    expect($deliveryNote->refresh()->private_warehouse_note)->toBe('Check the seal')
        ->and($deliveryNote->state)->toBe($stateBefore);

    actingAsUserWithRoles($user, [RolesEnum::getRoleName('dispatch-clerk', $this->warehouse)]);
    expect($can())->toBe([true, false, true]);
    patch(route('grp.models.delivery_note.state.rollback', $deliveryNote->id))->assertForbidden();

    actingAsUserWithRoles($user, [RolesEnum::getRoleName('dispatch-supervisor', $this->warehouse)]);
    expect($can())->toBe([true, true, true]);

    actingAsUserWithRoles($user, $originalRoles);
});

test('UI reports and batch code edit', function () {
    get(route('grp.org.reports.packer-performance', [$this->organisation->slug]))->assertOk();
    get(route('grp.org.reports.shipment-delivery-type', [$this->organisation->slug, 'between' => ['created_at' => now()->subMonth()->format('Ymd').'-'.now()->format('Ymd')]]))
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->component('Org/Reports/ShipmentDeliveryTypeReport')->has('data'));
    get(route('grp.org.reports.picker-performance', [$this->organisation->slug]))->assertOk();

    $orgStock  = makeOrgStock($this);
    $batchCode = StoreBatchCode::make()->action($this->warehouse, ['code' => 'BE'.Str::random(4), 'org_stock_id' => $orgStock->id]);
    get(route('grp.org.warehouses.show.inventory.batch_codes.edit', [$this->organisation->slug, $this->warehouse->slug, $batchCode->id]))->assertOk();
});

test('UI delivery note index tab variants', function () {
    $tabs = ['dispatched', 'finalised', 'handling', 'handling-blocked', 'in_warehouse', 'packed', 'packing', 'picked', 'queued', 'unassigned'];
    foreach ($tabs as $tab) {
        get(route('grp.org.warehouses.show.dispatching.'.$tab.'.delivery-notes', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    }
});

test('UI picking session tab variants', function () {
    $tabs = ['in_process', 'packed', 'picked', 'picking', 'waiting'];
    foreach ($tabs as $tab) {
        get(route('grp.org.warehouses.show.dispatching.picking_sessions.'.$tab, [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    }
});

test('UI pallet returns index tab variants', function () {
    $routes = [
        'grp.org.warehouses.show.dispatching.pallet-returns.index',
        'grp.org.warehouses.show.dispatching.pallet-returns.cancelled.index',
        'grp.org.warehouses.show.dispatching.pallet-returns.confirmed.index',
        'grp.org.warehouses.show.dispatching.pallet-returns.dispatched.index',
        'grp.org.warehouses.show.dispatching.pallet-returns.picked.index',
        'grp.org.warehouses.show.dispatching.pallet-returns.picking.index',
    ];
    foreach ($routes as $r) {
        get(route($r, [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    }
});

test('UI show delivery note richer states and tabs', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SD'.Str::random(4), 'name' => 'Sd', 'trade_as' => 'sd']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'T'.Str::random(4)]);
    $trolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'sd_'.Str::random(4)]);
    AttachTrolleyToDeliveryNote::make()->handle($trolley, $deliveryNote);

    foreach (['items', 'pending_items', 'done_items', 'history'] as $tab) {
        get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [
            $this->organisation->slug, $this->warehouse->slug, $deliveryNote->slug,
        ]).'?tab='.$tab)->assertOk();
    }

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote);
    get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [
        $this->organisation->slug, $this->warehouse->slug, $deliveryNote->slug,
    ]))->assertOk();
});

test('json mini delivery note with shipment', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'MN'.Str::random(4), 'name' => 'Mn', 'trade_as' => 'mn']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'T'.Str::random(4)]);

    get(route('grp.json.mini_delivery_note', [$deliveryNote->id]))->assertOk();
    get(route('grp.json.mini_delivery_note_shipments', [$deliveryNote->id]))->assertOk();
});

function createPalletReturnWithPallet($ctx): PalletReturn
{
    $fulfilment         = createFulfilment($ctx->organisation);
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::ACTIVE,
            'status'          => CustomerStatusEnum::APPROVED,
            'contact_name'    => 'PR '.Str::random(4),
            'company_name'    => 'PR '.Str::random(4),
            'interest'        => ['pallets_storage', 'items_storage', 'dropshipping'],
            'contact_address' => Address::factory()->definition(),
        ]
    );
    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, [
        'pallets_storage' => true,
        'items_storage'   => true,
    ]);

    $pallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge(['warehouse_id' => $ctx->warehouse->id], Pallet::factory()->definition())
    );

    $palletReturn = StorePalletReturn::make()->action(
        $fulfilmentCustomer->refresh(),
        ['warehouse_id' => $ctx->warehouse->id]
    );

    AttachPalletsToReturn::make()->action($palletReturn, ['pallets' => [$pallet->id]]);

    return $palletReturn->refresh();
}

test('stored item return rows do not add queries as they grow', function () {
    $palletReturn = createPalletReturnWithPallet($this);
    $pallet       = $palletReturn->pallets()->first();

    $addStoredItems = function (int $count) use ($palletReturn, $pallet) {
        foreach (range(1, $count) as $index) {
            $storedItem = StoreStoredItem::make()->action(
                $palletReturn->fulfilmentCustomer,
                ['reference' => 'NQ'.Str::random(6)]
            );

            $pallet->storedItems()->attach($storedItem->id, [
                'quantity' => 1,
                'state'    => PalletStoredItemStateEnum::ACTIVE,
            ]);

            $storedItem->update(['total_quantity' => 1]);
        }

        $pallet->update(['state' => \App\Enums\Fulfilment\Pallet\PalletStateEnum::STORING]);
    };

    $route = (new \Illuminate\Routing\Route(['GET'], 'x', []))->name('grp.org.warehouses.show.dispatching.pallet-returns.show');
    request()->setRouteResolver(fn () => $route);

    $countQueries = function () use ($palletReturn) {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        PalletReturnItemsWithStoredItemsResource::collection(
            IndexStoredItemsInReturn::run($palletReturn->refresh(), 'stored_items')
        )->toArray(request());

        return $queries;
    };

    $addStoredItems(2);
    $withTwo = $countQueries();

    $addStoredItems(6);
    $withEight = $countQueries();

    expect($withEight)->toBe($withTwo);
});

test('UI goods out pallet return show pages', function () {
    $palletReturn = createPalletReturnWithPallet($this);

    get(route('grp.org.warehouses.show.dispatching.pallet-returns.show', [
        $this->organisation->slug, $this->warehouse->slug, $palletReturn->slug,
    ]))->assertOk();

    get(route('grp.org.warehouses.show.dispatching.pallet-return-with-stored-items.show', [
        $this->organisation->slug, $this->warehouse->slug, $palletReturn->slug,
    ]))->assertOk();
});

test('UI show delivery note in ordering and customer scopes', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order    = $deliveryNote->orders()->first();
    $customer = $order->customer;

    get(route('grp.org.shops.show.ordering.delivery-notes.show', [
        $this->organisation->slug, $this->shop->slug, $deliveryNote->slug,
    ]))->assertOk();

    get(route('grp.org.shops.show.crm.customers.show.delivery_notes.show', [
        $this->organisation->slug, $this->shop->slug, $customer->slug, $deliveryNote->slug,
    ]))->assertOk();

    get(route('grp.org.shops.show.crm.customers.show.orders.show.delivery-note.show', [
        $this->organisation->slug, $this->shop->slug, $customer->slug, $order->slug, $deliveryNote->slug,
    ]))->assertOk();
});

test('UI show picking session with active items', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $deliveryNote->deliveryNoteItems()->update(['replacement_reason' => 'faulty_product']);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    StartPickPickingSession::run($pickingSession, []);
    $pickingSession->refresh();

    get(route('grp.org.warehouses.show.dispatching.picking_sessions.show', [
        $this->organisation->slug, $this->warehouse->slug, $pickingSession->slug,
    ]))->assertOk();

    get(route('grp.org.warehouses.show.dispatching.picking_sessions.show', [
        $this->organisation->slug, $this->warehouse->slug, $pickingSession->slug, 'tab' => 'itemized',
    ]))->assertOk()->assertInertia(fn ($page) => $page->where('itemized.data.0.replacement_reason_label', 'Faulty product'));
});

test('UI show unassigned delivery note with items', function () {
    $deliveryNote = makeDeliveryNote($this);
    $orgStock     = makeOrgStock($this);
    $transaction  = $this->order->transactions()->first();
    StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 5,
    ]);

    get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [
        $this->organisation->slug, $this->warehouse->slug, $deliveryNote->slug,
    ]))->assertOk();
});

test('update delivery note various fields and index with data', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    UpdateDeliveryNote::make()->action($deliveryNote, ['picker_user_id' => $this->user->id]);
    UpdateDeliveryNote::make()->action($deliveryNote, ['packer_user_id' => $this->user->id]);
    UpdateDeliveryNote::make()->action($deliveryNote, ['weight' => 100, 'email' => 'x@y.com', 'phone' => '+62811']);
    UpdateDeliveryNote::make()->action($deliveryNote, ['customer_notes' => 'note', 'shipping_notes' => 'ship']);

    expect($deliveryNote->fresh())->toBeInstanceOf(DeliveryNote::class);
});

test('UI pallet returns index with real data', function () {
    createPalletReturnWithPallet($this);

    foreach ([
        'grp.org.warehouses.show.dispatching.pallet-returns.index',
        'grp.org.warehouses.show.dispatching.pallet-returns.confirmed.index',
        'grp.org.warehouses.show.dispatching.pallet-returns.picking.index',
    ] as $r) {
        get(route($r, [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    }
});

test('fetch single delivery note item with pickings', function () {
    [$deliveryNote, $item, $los] = handlingItemWithLocation($this);
    $item->update(['quantity_required' => 13]);
    StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $los->id,
        'quantity'              => 3,
    ]);

    $fetched = \App\Actions\Dispatching\DeliveryNoteItem\FetchSingleDeliveryNoteItem::run($item->refresh());
    expect($fetched)->toBeInstanceOf(DeliveryNoteItem::class);
});

test('UI show delivery note navigation follows the bucket it was opened from', function () {
    $this->withoutExceptionHandling();

    $makeNoteOn = function (string $date, bool $isPremiumDispatch = false) {
        $deliveryNote = makeDeliveryNote($this);
        $deliveryNote->update([
            'state'               => DeliveryNoteStateEnum::UNASSIGNED,
            'date'                => $date,
            'is_premium_dispatch' => $isPremiumDispatch,
        ]);

        return $deliveryNote->refresh();
    };

    DeliveryNote::query()->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);

    $oldest  = $makeNoteOn('2026-07-18 10:00:00');
    $middle  = $makeNoteOn('2026-07-19 10:00:00');
    $premium = $makeNoteOn('2026-07-20 10:00:00', isPremiumDispatch: true);

    $showRoute = fn (DeliveryNote $deliveryNote) => route('grp.org.warehouses.show.dispatching.delivery_notes.show', [
        $this->organisation->slug, $this->warehouse->slug, $deliveryNote->slug,
    ]);

    get($showRoute($oldest).'?bucket=unassigned')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $premium->reference)
            ->where('navigation.next.label', $middle->reference)
            ->etc()
    );

    get($showRoute($middle).'?bucket=unassigned&bucket_sort=-reference')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('navigation.previous')
            ->has('navigation.next')
            ->etc()
    );

    get($showRoute($middle))->assertInertia(
        fn (AssertableInertia $page) => $page->has('navigation')->etc()
    );

});

test('UI show pallet return navigation follows the bucket it was opened from', function () {
    $this->withoutExceptionHandling();

    $makeReturnOn = function (string $confirmedAt) {
        $palletReturn = createPalletReturnWithPallet($this);
        $palletReturn->update([
            'state'        => PalletReturnStateEnum::CONFIRMED,
            'confirmed_at' => $confirmedAt,
            'date'         => $confirmedAt,
        ]);

        return $palletReturn->refresh();
    };

    PalletReturn::query()->update(['state' => PalletReturnStateEnum::DISPATCHED]);

    $oldest = $makeReturnOn('2026-07-18 10:00:00');
    $middle = $makeReturnOn('2026-07-19 10:00:00');
    $newest = $makeReturnOn('2026-07-20 10:00:00');

    $showRoute = fn (PalletReturn $palletReturn) => route('grp.org.warehouses.show.dispatching.pallet-returns.show', [
        $this->organisation->slug, $this->warehouse->slug, $palletReturn->slug,
    ]);

    get($showRoute($middle).'?bucket=confirmed')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $newest->reference)
            ->where('navigation.next.label', $oldest->reference)
            ->etc()
    );

    get($showRoute($middle).'?bucket=confirmed&bucket_sort=date')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $oldest->reference)
            ->where('navigation.next.label', $newest->reference)
            ->etc()
    );

    get($showRoute($middle))->assertInertia(
        fn (AssertableInertia $page) => $page->has('navigation')->etc()
    );

    PalletReturn::whereIn('id', [$oldest->id, $middle->id, $newest->id])->update(['confirmed_at' => null, 'date' => null]);

    get($showRoute($middle).'?bucket=confirmed')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $newest->reference)
            ->where('navigation.next.label', $oldest->reference)
            ->etc()
    );
});

test('UI show pallet return navigation orders the new bucket by its latest activity', function () {
    $this->withoutExceptionHandling();

    PalletReturn::query()->update(['state' => PalletReturnStateEnum::DISPATCHED]);

    $makeReturn = function (PalletReturnStateEnum $state, array $timestamps) {
        $palletReturn = createPalletReturnWithPallet($this);
        $palletReturn->update(array_merge(['state' => $state, 'date' => null], $timestamps));

        return $palletReturn->refresh();
    };

    $confirmed = $makeReturn(PalletReturnStateEnum::CONFIRMED, [
        'confirmed_at' => '2026-07-20 10:00:00',
        'submitted_at' => '2026-07-14 10:00:00',
    ]);

    $submitted = $makeReturn(PalletReturnStateEnum::SUBMITTED, [
        'confirmed_at' => null,
        'submitted_at' => '2026-07-19 10:00:00',
    ]);

    $inProcess = $makeReturn(PalletReturnStateEnum::IN_PROCESS, [
        'confirmed_at' => null,
        'submitted_at' => null,
    ]);
    $inProcess->forceFill(['created_at' => '2026-07-18 10:00:00'])->saveQuietly();

    $showRoute = fn (PalletReturn $palletReturn) => route('grp.org.warehouses.show.dispatching.pallet-returns.show', [
        $this->organisation->slug, $this->warehouse->slug, $palletReturn->slug,
    ]);

    get($showRoute($submitted).'?bucket=new')->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('navigation.previous.label', $confirmed->reference)
            ->where('navigation.next.label', $inProcess->reference)
            ->etc()
    );
});

test('order transactions only show the batch code column once a picking carries one', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $order = $deliveryNote->orders->first();

    $columnKeys = function () use ($order) {
        request()->setRouteResolver(fn () => new Route('GET', 'test', []));
        $table = new InertiaTable(request());
        \App\Actions\Ordering\Transaction\UI\IndexTransactions::make()->tableStructure($order)($table);

        return (new \ReflectionProperty(InertiaTable::class, 'columns'))->getValue($table)->pluck('key');
    };

    expect($columnKeys())->not->toContain('batch_codes');

    $batchCode = StoreBatchCode::make()->action($this->warehouse, [
        'code'         => 'BC-'.Str::random(6),
        'org_stock_id' => $deliveryNoteItem->org_stock_id,
        'expiry_date'  => now()->addYear(),
    ]);
    $deliveryNoteItem->pickings()->update(['batch_code_id' => $batchCode->id]);

    expect($columnKeys())->toContain('batch_codes');
});

test('order transactions show the UN number of dangerous goods (HELP-3658)', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order       = $deliveryNote->orders->first();
    $transaction = $order->transactions()->where('model_type', 'Product')->first();
    $tradeUnit   = $transaction->model->tradeUnits()->first();
    $tradeUnit->update(['un_number' => '1197', 'proper_shipping_name' => 'EXTRACTS, LIQUID']);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $row = \App\Http\Resources\Ordering\TransactionsResource::collection(\App\Actions\Ordering\Transaction\UI\IndexTransactions::make()->handle($order))
        ->resolve()[0];

    expect(collect($row['un_numbers'])->first())->toMatchArray(['number' => '1197', 'shipping_name' => 'EXTRACTS, LIQUID']);
});

test('staff order lines show what is on the shelf of an on-demand product, not its storefront quantity (HELP-4114)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $order       = $deliveryNote->orders->first();
    $transaction = $order->transactions()->where('model_type', 'Product')->first();
    $product     = $transaction->model;
    $orgStock    = $deliveryNoteItem->orgStock;

    $product->orgStocks()->sync([$orgStock->id => ['quantity' => 2]]);
    $orgStock->update(['is_on_demand' => true, 'quantity_available' => 11]);
    $product->update(['is_on_demand' => true, 'available_quantity' => \App\Actions\Catalogue\Product\Hydrators\ProductHydrateAvailableQuantity::ON_DEMAND_QUANTITY]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $lineFor = fn (bool $withShelfQuantity) => collect(\App\Http\Resources\Ordering\TransactionsResource::collection(
        \App\Actions\Ordering\Transaction\UI\IndexTransactions::make()->handle($order, withShelfQuantity: $withShelfQuantity)
    )->resolve())->firstWhere('id', $transaction->id);

    expect($lineFor(true))->toMatchArray(['is_on_demand' => true, 'shelf_quantity' => 5])
        ->and($lineFor(false)['shelf_quantity'])->toBeNull();
});

test('a picking session is closed to staff without dispatching or fulfilment in its warehouse', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $url = route('grp.org.warehouses.show.dispatching.picking_sessions.show', [$this->organisation->slug, $this->warehouse->slug, $pickingSession->slug]);
    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["crm.{$this->shop->id}.view", "orders.{$this->shop->id}.edit"]);
        get($url)->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.view"]);
        get($url)->assertOk();
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

test('picking and packing are warehouse work, the order page shipment and dispatch buttons stay with the shop orders permission, INI-073', function () {
    $unguarded = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'grp.') && is_string($route->getAction('uses')) && !in_array('GET', $route->methods()))
        ->map(fn ($route) => \Illuminate\Support\Str::before($route->getAction('uses'), '@'))
        ->filter(fn (string $action) => \Illuminate\Support\Str::startsWith($action, [
            'App\\Actions\\Dispatching\\Picking\\',
            'App\\Actions\\Dispatching\\DeliveryNoteItem\\',
            'App\\Actions\\Dispatching\\PickingSession\\',
            'App\\Actions\\Dispatching\\Shipment\\DeleteShipment',
            'App\\Actions\\Dispatching\\Printer\\PrintShipmentLabel',
            'App\\Actions\\Dispatching\\DeliveryNote\\SetTempPickerToDeliveryNote',
            'App\\Actions\\Ordering\\WaitingCrmItem\\ReplaceWaitingCrmItemProduct',
        ]) && !method_exists($action, 'authorize'))
        ->unique()->values()->all();
    expect($unguarded)->toBe([]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 4);
    $picking               = $item->pickings()->firstOrFail();

    $packing     = fn () => $this->patch(route('grp.models.delivery_note_item.packing.store', $item->id), []);
    $unlock      = fn () => $this->patch(route('grp.org.shops.show.ordering.orders.show.delivery-note.temp-picker', [$this->organisation->slug, $this->shop->slug, $deliveryNote->slug]));
    $unpick      = fn () => $this->delete(route('grp.models.picking.delete', $picking->id));
    $doNotPick   = fn () => $this->post(route('grp.models.delivery_note_item.not_picking_from_waiting_crm.store', $item->id), []);
    $tariffCodes = fn () => $this->get(route('grp.models.delivery_note.tariff_codes.export', $deliveryNote->id));

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["crm.{$this->shop->id}.view", "orders.{$this->shop->id}.edit"]);
        $packing()->assertForbidden();
        $unlock()->assertForbidden();
        $unpick()->assertForbidden();
        $this->patch(route('grp.models.delivery_note.state.packing', $deliveryNote->id))->assertForbidden();
        expect($picking->fresh())->not->toBeNull()
            ->and($deliveryNote->canBeWorkedOnBy($this->user))->toBeFalse()
            ->and($deliveryNote->canBeShippedBy($this->user))->toBeTrue()
            ->and($this->patch(route('grp.models.delivery_note.state.dispatched', $deliveryNote->id))->status())->not->toBe(403)
            ->and($doNotPick()->status())->not->toBe(403)
            ->and($tariffCodes()->status())->not->toBe(403);

        $warehousePage = fn (string $page) => $this->get(route("grp.org.warehouses.show.dispatching.$page.index", [$this->organisation->slug, $this->warehouse->slug]));
        $warehousePage('picking_sessions')->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["inventory.{$this->organisation->id}.edit", "warehouses-view.{$this->organisation->id}"]);
        $warehousePage('trolleys')->assertForbidden();
        $warehousePage('picked_bays')->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["fulfilment.{$this->warehouse->id}.edit"]);
        expect($deliveryNote->canBeWorkedOnBy($this->user))->toBeTrue()
            ->and($packing()->status())->not->toBe(403);

        actingAsUserWithOnlyPermissions($this->user, ["crm.{$this->shop->id}.view"]);
        $this->patch(route('grp.models.delivery_note.state.dispatched', $deliveryNote->id))->assertForbidden();
        $doNotPick()->assertForbidden();
        $tariffCodes()->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.view"]);
        $packing()->assertForbidden();
        $warehousePage('picking_sessions')->assertOk();
        $warehousePage('trolleys')->assertOk();
        $warehousePage('picked_bays')->assertOk();

        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.edit"]);
        expect($unlock()->status())->not->toBe(403)
            ->and($packing()->status())->not->toBe(403)
            ->and($doNotPick()->status())->not->toBe(403);
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

test('a dispatch clerk packs a delivery note item of their warehouse, and a dispatching viewer is told why the delivery note is read only, INI-076', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 4);
    $page                  = fn () => $this->get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$this->organisation->slug, $this->warehouse->slug, $deliveryNote->slug]));

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.view"]);
        $page()->assertInertia(fn (AssertableInertia $inertia) => $inertia->whereType('read_only_notice', 'string'));

        $this->user->syncPermissions([]);
        actingAsUserWithRoles($this->user, [RolesEnum::getRoleName(RolesEnum::DISPATCH_CLERK->value, $this->warehouse)]);
        $page()->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('read_only_notice', null));
        $this->patch(route('grp.models.delivery_note_item.packing.store', $item->id), ['packer_user_id' => $this->user->id, 'quantity' => 4])
            ->assertSessionHasNoErrors();

        expect((float) $item->refresh()->quantity_packed)->toBe(4.0);
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

test('boxes and shippers need dispatching edit in the organisation and batch codes its stock edit, INI-076', function () {
    $organisation = $this->warehouse->organisation;
    $warehouse    = $this->warehouse;
    $user         = $this->adminGuest->getUser();

    $originalRoles       = $user->roles->pluck('name')->toArray();
    $originalPermissions = $user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($user, ["dispatching.$warehouse->id.view", "inventory.$organisation->id.view"]);
        $this->post(route('grp.models.org.boxes.store', $organisation->id), [])->assertForbidden();
        $this->post(route('grp.models.shipper.store', $organisation->id), [])->assertForbidden();
        $this->post(route('grp.models.warehouse.batch_code.store', $warehouse->id), [])->assertForbidden();
        $this->post(route('grp.models.warehouse.batch_codes.upload', $warehouse->id), [])->assertForbidden();
        $this->get(route('grp.org.warehouses.show.dispatching.boxes.create', [$organisation->slug, $warehouse->slug]))->assertForbidden();
        $this->get(route('grp.org.warehouses.show.inventory.batch_codes.create', [$organisation->slug, $warehouse->slug]))->assertForbidden();

        actingAsUserWithOnlyPermissions($user, ["dispatching.$warehouse->id.edit"]);
        expect($this->post(route('grp.models.org.boxes.store', $organisation->id), [])->status())->not->toBe(403);
        $this->post(route('grp.models.warehouse.batch_code.store', $warehouse->id), [])->assertForbidden();

        actingAsUserWithOnlyPermissions($user, ["stocks.$warehouse->id.edit"]);
        expect($this->post(route('grp.models.warehouse.batch_code.store', $warehouse->id), [])->status())->not->toBe(403);
        $this->post(route('grp.models.shipper.store', $organisation->id), [])->assertForbidden();
    } finally {
        setPermissionsTeamId($user->group_id);
        $user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($user, $originalRoles);
    }

    expect(\Illuminate\Support\Facades\Route::has('grp.models.order.state.dispatched'))->toBeFalse();
});

test('order returns are received only by incoming editors or returns staff of the return warehouse', function () {
    $orderReturn = \App\Models\GoodsIn\OrderReturn::create([
        'group_id'        => $this->order->group_id,
        'organisation_id' => $this->order->organisation_id,
        'shop_id'         => $this->order->shop_id,
        'customer_id'     => $this->order->customer_id,
        'warehouse_id'    => $this->warehouse->id,
        'reference'       => 'perm-'.Str::random(8),
        'date'            => now(),
        'state'           => \App\Enums\GoodsIn\Return\ReturnStateEnum::WAITING_TO_RECEIVE,
    ]);
    $warehouseId = $orderReturn->warehouse_id;

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
    actingAsUserWithOnlyPermissions($user, ["incoming.$warehouseId.view"]);

    \Pest\Laravel\patch(route('grp.models.return.receive', ['return' => $orderReturn->id]))->assertForbidden();

    expect($orderReturn->refresh()->state)->toBe(\App\Enums\GoodsIn\Return\ReturnStateEnum::WAITING_TO_RECEIVE);

    actingAsUserWithOnlyPermissions($user, ["returns.$warehouseId"]);

    \Pest\Laravel\patch(route('grp.models.return.receive', ['return' => $orderReturn->id]))->assertSessionHasNoErrors();

    expect($orderReturn->refresh()->state)->toBe(\App\Enums\GoodsIn\Return\ReturnStateEnum::RECEIVED);
});

test('mini delivery note and returnable delivery notes json refuse staff without the warehouse rule', function () {
    $deliveryNote = makeDeliveryNote($this);
    $warehouse    = $deliveryNote->warehouse;

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.view"]);
    getJson(route('grp.json.mini_delivery_note', $deliveryNote->id))->assertForbidden();
    getJson(route('grp.json.mini_delivery_note_shipments', $deliveryNote->id))->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["dispatching.$warehouse->id.view"]);
    getJson(route('grp.json.mini_delivery_note', $deliveryNote->id))->assertOk();
    getJson(route('grp.json.mini_delivery_note_shipments', $deliveryNote->id))->assertOk();
    getJson(route('grp.json.delivery_note_valid_for_return', $warehouse))->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["returns.$warehouse->id"]);
    getJson(route('grp.json.delivery_note_valid_for_return', $warehouse))->assertOk();
});

test('dispatching json lookups refuse staff without warehouse or shop rights, INI-076', function () {
    $organisation = $this->organisation;
    $warehouse    = $this->warehouse;
    expect($warehouse->organisation_id)->toBe($organisation->id)
        ->and($this->shop->organisation_id)->toBe($organisation->id);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $pickingSession = StorePickingSession::make()->handle($warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);

    $orgData = \App\Models\SysAdmin\Organisation::factory()->definition();
    data_set($orgData, 'code', 'acm2');
    data_set($orgData, 'type', \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP);
    $otherOrganisation = \App\Models\SysAdmin\Organisation::where('code', 'acm2')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, $orgData);
    $otherOrgStock = \App\Models\Inventory\OrgStock::where('organisation_id', $otherOrganisation->id)->where('stock_id', $item->orgStock->stock_id)->first()
        ?? StoreOrgStock::make()->action($otherOrganisation, $item->orgStock->stock);

    $deliveryNoteItemRoutes = [
        route('grp.json.delivery_note_item_row', $item->id),
        route('grp.json.fetch_single_delivery_note_item', $item->id),
        route('grp.json.fetch_single_delivery_note_item.image', $item->id),
    ];
    $equipmentRoutes = [
        route('grp.json.available_trolleys.list', $warehouse),
        route('grp.json.unavailable_trolleys.list', $warehouse),
        route('grp.json.picked_bays.list', $warehouse),
    ];
    $pickingSessionRoutes = [
        route('grp.json.picking_session_item_row', [$pickingSession->id, 'tab' => 'items', 'row_id' => $item->id]),
        route('grp.json.picking_session.delivery_notes.index', $pickingSession->id),
    ];
    $organisationRoutes = [
        route('grp.json.employees.picker_users', $organisation),
        route('grp.json.employees.packers', $organisation),
        route('grp.json.shippers.index', $organisation),
    ];
    $batchCodesRoute = route('grp.json.org_stock.batch_codes.index', [$organisation->id, $item->org_stock_id]);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.$item->shop_id.view"]);
    foreach ([...$deliveryNoteItemRoutes, ...$equipmentRoutes, ...$organisationRoutes, $batchCodesRoute] as $url) {
        getJson($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["orders.$item->shop_id.view"]);
    foreach ($deliveryNoteItemRoutes as $url) {
        getJson($url)->assertOk();
    }
    foreach ($pickingSessionRoutes as $url) {
        getJson($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["dispatching.$deliveryNote->warehouse_id.view"]);
    foreach ([...$deliveryNoteItemRoutes, ...$pickingSessionRoutes, ...$organisationRoutes] as $url) {
        getJson($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["locations.$warehouse->id.view"]);
    foreach ($equipmentRoutes as $url) {
        getJson($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["orders.{$this->shop->id}.edit"]);
    getJson(route('grp.json.shippers.index', $organisation))->assertOk();
    getJson(route('grp.json.employees.packers', $organisation))->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["stocks.$warehouse->id.view"]);
    getJson($batchCodesRoute)->assertOk();
    getJson(route('grp.json.org_stock.batch_codes.index', [$organisation->id, $otherOrgStock->id]))->assertNotFound();

    actingAsUserWithOnlyPermissions($user, ["returns.$warehouse->id"]);
    foreach ([...$deliveryNoteItemRoutes, ...$organisationRoutes, $batchCodesRoute] as $url) {
        getJson($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["org-admin.$organisation->id"]);
    foreach ([...$deliveryNoteItemRoutes, ...$equipmentRoutes, ...$organisationRoutes, $batchCodesRoute] as $url) {
        getJson($url)->assertOk();
    }
});

test('delivery note page, its pdfs and the proforma invoice answer only warehouse, order or crm staff, INI-076', function () {
    $deliveryNote = makeDeliveryNote($this);
    $order        = $this->order;

    $warehousePage = route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$deliveryNote->organisation->slug, $deliveryNote->warehouse->slug, $deliveryNote->slug]);
    $shopPage      = route('grp.org.shops.show.ordering.delivery-notes.show', [$deliveryNote->organisation->slug, $deliveryNote->shop->slug, $deliveryNote->slug]);
    $pdfs          = [
        route('grp.pdfs.delivery-notes', $deliveryNote->slug),
        route('grp.pdfs.packing-lists', $deliveryNote->slug),
        route('grp.pdfs.order-gift-message', $order->slug),
    ];
    $proforma = route('grp.org.shops.show.ordering.proforma_invoice.download', [$order->organisation->slug, $order->shop->slug, $order->slug]);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.$deliveryNote->shop_id.view"]);
    foreach ([$warehousePage, $shopPage, ...$pdfs, $proforma] as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["dispatching.$deliveryNote->warehouse_id.view"]);
    foreach ([$warehousePage, ...$pdfs] as $url) {
        get($url)->assertOk();
    }
    get($proforma)->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["orders.$deliveryNote->shop_id.view"]);
    foreach ([$warehousePage, $shopPage, ...$pdfs, $proforma] as $url) {
        get($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["accounting.$deliveryNote->organisation_id.view"]);
    foreach ([$warehousePage, $shopPage, ...$pdfs, $proforma] as $url) {
        get($url)->assertOk();
    }

    $otherShop = \App\Models\Catalogue\Shop::where('organisation_id', $deliveryNote->organisation_id)->where('id', '!=', $deliveryNote->shop_id)->first()
        ?? \App\Actions\Catalogue\Shop\StoreShop::run($deliveryNote->organisation, \App\Models\Catalogue\Shop::factory()->definition());
    get(route('grp.org.shops.show.ordering.delivery-notes.show', [$deliveryNote->organisation->slug, $otherShop->slug, $deliveryNote->slug]))->assertNotFound();
    get(route('grp.org.shops.show.ordering.proforma_invoice.download', [$order->organisation->slug, $otherShop->slug, $order->slug]))->assertNotFound();
});

test('shippers lists answer dispatching staff of the warehouse and the locations download its location staff, INI-076', function () {
    $params    = ['organisation' => $this->organisation->slug, 'warehouse' => $this->warehouse->slug];
    $shippers  = [
        route('grp.org.warehouses.show.dispatching.shippers.current.index', $params),
        route('grp.org.warehouses.show.dispatching.shippers.inactive.index', $params),
    ];
    $locations = route('grp.org.warehouses.locations.download', [...$params, 'columns' => 'code']);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.{$this->organisation->id}.view"]);
    foreach ([...$shippers, $locations] as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["dispatching.{$this->warehouse->id}.view"]);
    foreach ($shippers as $url) {
        get($url)->assertOk();
    }
    get($locations)->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["locations.{$this->warehouse->id}.view"]);
    get($locations)->assertOk();
});

test('the boxes list answers dispatching staff of the organisation, INI-076', function () {
    $url  = route('grp.org.warehouses.show.dispatching.boxes.index', [$this->organisation->slug, $this->warehouse->slug]);
    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.{$this->organisation->id}.view"]);
    get($url)->assertForbidden();

    foreach (["dispatching.{$this->warehouse->id}.view", "warehouses-view.{$this->organisation->id}"] as $permission) {
        actingAsUserWithOnlyPermissions($user, [$permission]);
        get($url)->assertOk();
    }
});

test('delivery notes index flags export orders of uk organisations, HELP-4446', function () {
    $listed = fn () => collect(get(route('grp.org.warehouses.show.dispatching.delivery-notes', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]))->viewData('page')['props']['data']['data']);

    $deliveryNote = DeliveryNote::find($listed()->first()['id'] ?? null);
    expect($deliveryNote)->not->toBeNull();
    $deliveryNote->order?->update(['collection_address_id' => null]);

    $originalOrganisationCountryId = $this->organisation->country_id;
    $originalDeliveryCountryId     = $deliveryNote->delivery_country_id;
    $this->organisation->update(['country_id' => Country::where('code', 'GB')->value('id')]);

    $isExport = function (string $deliveryCountryCode) use ($deliveryNote, $listed): bool {
        $deliveryNote->update(['delivery_country_id' => Country::where('code', $deliveryCountryCode)->value('id')]);

        return $listed()->firstWhere('id', $deliveryNote->id)['is_export'];
    };

    expect($isExport('JE'))->toBeTrue()
        ->and($isExport('FR'))->toBeTrue()
        ->and($isExport('GB'))->toBeFalse()
        ->and($isExport('IM'))->toBeFalse();

    $this->organisation->update(['country_id' => Country::where('code', 'ES')->value('id')]);
    expect($isExport('FR'))->toBeFalse();

    $this->organisation->update(['country_id' => $originalOrganisationCountryId]);
    $deliveryNote->update(['delivery_country_id' => $originalDeliveryCountryId]);
});

test('a warehouse lists and opens only its own organisation stored items and only its own pallets, INI-290', function () {
    $palletReturn       = createPalletReturnWithPallet($this);
    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;
    $ownPallet          = $palletReturn->pallets()->first();

    $orgData = \App\Models\SysAdmin\Organisation::factory()->definition();
    data_set($orgData, 'code', 'acm2');
    data_set($orgData, 'type', \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP);
    $otherOrganisation = \App\Models\SysAdmin\Organisation::where('code', 'acm2')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, $orgData);
    $otherWarehouse = Warehouse::where('organisation_id', $otherOrganisation->id)->first()
        ?? \App\Actions\Inventory\Warehouse\StoreWarehouse::run($otherOrganisation, Warehouse::factory()->definition());

    $foreignPallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $location      = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $foreignPallet->updateQuietly(['warehouse_id' => $otherWarehouse->id, 'location_id' => $location->id, 'slug' => 'for-'.Str::lower(Str::random(8))]);
    $ownPallet->updateQuietly(['location_id' => $location->id, 'slug' => $ownPallet->slug ?? 'own-'.Str::lower(Str::random(8))]);

    $ownStoredItem     = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'OWN'.Str::random(6)]);
    $foreignStoredItem = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'FOR'.Str::random(6)]);
    $foreignStoredItem->updateQuietly(['organisation_id' => $otherOrganisation->id]);

    $ownPallet->storedItems()->attach($ownStoredItem->id, ['quantity' => 1, 'state' => PalletStoredItemStateEnum::ACTIVE]);
    $foreignPallet->storedItems()->attach($foreignStoredItem->id, ['quantity' => 1, 'state' => PalletStoredItemStateEnum::ACTIVE]);

    $page = fn (string $tab) => get(route('grp.org.warehouses.show.inventory.stored_items.current.index', [
        $this->organisation->slug,
        $this->warehouse->slug,
        'tab'                      => $tab,
        'stored_items_perPage'     => 1000,
        'pallet_stored_items_perPage' => 1000,
    ]))->assertOk()->inertiaProps($tab.'.data');

    $storedItemIds = collect($page('stored_items'))->pluck('id');
    $palletRows    = collect($page('pallet_stored_items'))->pluck('stored_item_id');

    expect($storedItemIds)->toContain($ownStoredItem->id)->not->toContain($foreignStoredItem->id)
        ->and($palletRows)->toContain($ownStoredItem->id)->not->toContain($foreignStoredItem->id);

    foreach (['show', 'edit'] as $page) {
        get(route("grp.org.warehouses.show.inventory.stored_items.current.$page", [$this->organisation->slug, $this->warehouse->slug, $ownStoredItem->slug]))->assertOk();
        get(route("grp.org.warehouses.show.inventory.stored_items.current.$page", [$this->organisation->slug, $this->warehouse->slug, $foreignStoredItem->slug]))->assertNotFound();
    }

    foreach (['show', 'edit'] as $page) {
        get(route("grp.org.warehouses.show.inventory.pallets.current.$page", [$this->organisation->slug, $this->warehouse->slug, $ownPallet->slug]))->assertOk();
        get(route("grp.org.warehouses.show.inventory.pallets.current.$page", [$this->organisation->slug, $this->warehouse->slug, $foreignPallet->slug]))->assertNotFound();
    }
    post(route('grp.org.warehouses.show.inventory.pallets.show.stored-item-audit.create', [$this->organisation->slug, $this->warehouse->slug, $foreignPallet->slug]))->assertNotFound();
});
