<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Dispatching\DeliveryNoteItem\ApplyNewCompositionToDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\SyncDeliveryNoteItemsRequiredPickQuantity;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItems;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsStateHandling;
use App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNote\GetDeliveryNoteConsumables;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartHandlingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToInQueue;
use App\Actions\Dispatching\PickingSession\AutoFinishPackingPickingSession;
use App\Actions\Dispatching\PickingSession\CalculatePickingSessionPicks;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\PickingSession\UpdatePickingSession;
use App\Actions\Dispatching\Picking\DeletePicking;
use App\Actions\Dispatching\Picking\SetAsWaitingWarehouse;
use App\Actions\Dispatching\Picking\StoreNotPickPicking;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Picking\UpdatePicking;
use App\Actions\Dispatching\Trolley\AttachTrolleyToPickingSession;
use App\Actions\Dispatching\Trolley\StoreTrolley;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\Stock\UpdateStock;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Inventory\OrgStock\UpdateOrgStock;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\PickingSession\PickingSessionStateEnum;
use App\Enums\Dispatching\Picking\PickingTypeEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Http\Resources\Dispatching\DeliveryNoteItemsStateHandlingResource;
use App\Http\Resources\Dispatching\DeliveryNotesResource;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Dispatching\Picking;
use App\Models\Goods\Stock;
use App\Models\Helpers\Address;
use App\Models\Inventory\Location;
use App\Models\Inventory\PickingSession;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;

require_once __DIR__.'/../Support/DispatchingHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    setUpDispatchingTest($this);
});

test('over-picked item is trimmed back to required when picking is done', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $duplicate = $item->pickings()->where('type', PickingTypeEnum::PICK)->first()->replicate();
    $duplicate->save();
    \App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked::make()->action($item);
    $item->update(['is_dirty' => true]);

    expect((float)$item->fresh()->quantity_picked)->toBeGreaterThan((float)$item->quantity_required);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);

    $item = $item->fresh();
    expect((float)$item->quantity_picked)->toEqual((float)$item->quantity_required)
        ->and($item->is_dirty)->toBeFalse()
        ->and($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('picking route store and update', function () {
    $route = \App\Actions\Dispatching\PickingRoute\StorePickingRoute::make()->action($this->warehouse, ['name' => 'Route '.Str::random(4)]);
    $route = \App\Actions\Dispatching\PickingRoute\UpdatePickingRoute::make()->action($route, ['name' => 'Route upd '.Str::random(4)]);
    expect($route)->toBeInstanceOf(\App\Models\Dispatching\PickingRoute::class);
});

test('picking session add remove and undo finish packing', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);

    patch(route('grp.models.picking_session.remove_delivery_notes', [$pickingSession->id]), ['delivery_notes' => [$deliveryNote->id]]);
    patch(route('grp.models.picking_session.add_delivery_notes', [$pickingSession->id]), ['delivery_notes' => [$deliveryNote->id]]);
    \App\Actions\Dispatching\PickingSession\UndoFinishPackingPickingSession::make()->action($pickingSession);

    expect($pickingSession->fresh())->toBeInstanceOf(PickingSession::class);
});

test('a queued delivery note can be put in a picking session', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::QUEUED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ], true);

    expect($pickingSession->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$deliveryNote->id]);
});

test('a second picking session for the same delivery notes is refused and leaves the items on the first one', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $lockedQueries = [];
    DB::listen(function ($query) use (&$lockedQueries) {
        if (str_contains($query->sql, 'from "delivery_notes"') && str_contains($query->sql, 'for update')) {
            $lockedQueries[] = $query->sql;
        }
    });

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);

    expect($lockedQueries)->not->toBeEmpty();

    expect(fn () => StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect($deliveryNote->deliveryNoteItems()->pluck('picking_session_id')->unique()->values()->all())->toBe([$pickingSession->id])
        ->and($deliveryNote->pickingSessions()->count())->toBe(1);
});

test('picking upsert pick all split and delete', function () {
    [$deliveryNote, $item, $los] = handlingItemWithLocation($this);

    \App\Actions\Dispatching\Picking\UpsertPicking::run($item, $los, ['quantity' => 3]);
    expect($item->refresh()->pickings()->exists())->toBeTrue();

    $item->update(['locked_at' => null]);
    \App\Actions\Dispatching\Picking\PickAllItem::run($item->refresh(), ['location_org_stock_id' => $los->id]);
    expect(intval($item->refresh()->quantity_picked))->toBe(intval($item->quantity_required));

    expect(fn () => StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $los->id,
        'quantity'              => 2,
    ]))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    $item->update(['quantity_required' => $item->quantity_required + 2]);
    $picking = StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $los->id,
        'quantity'              => 5,
    ]);
    expect(floatval($picking->quantity))->toBe(2.0)
        ->and(floatval($item->refresh()->quantity_picked))->toBe(floatval($item->quantity_required));

    $split = \App\Actions\Dispatching\Picking\SplitPicking::run($picking, 1.0);
    expect(floatval($split->quantity))->toBe(1.0);

    $clamped = UpdatePicking::make()->action($split, ['quantity' => 99]);
    expect(floatval($clamped->quantity))->toBe(1.0);

    \App\Actions\Dispatching\Picking\DeletePicking::make()->action($picking->refresh(), $this->user);
    expect(Picking::find($picking->id))->toBeNull();
});

test('a pick cancelled after its location was taken off the SKO puts the stock back on that location, INI-637', function () {
    [$deliveryNote, $item, $los] = handlingItemWithLocation($this);
    $item->update(['locked_at' => null, 'quantity_required' => (float)$item->quantity_picked + (float)$item->quantity_waiting_warehouse + (float)$item->quantity_waiting_crm + 3]);

    $picking = StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $los->id,
        'quantity'              => 3,
    ]);
    $locationId = $los->location_id;
    $orgStockId = $los->org_stock_id;

    \App\Actions\Inventory\LocationOrgStock\DeleteLocationOrgStock::run($los->refresh());

    \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::run($los->orgStock, $los->location, [
        'quantity' => -1,
        'type'     => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PICKED,
        'date'     => $picking->refresh()->orgStockMovement->date,
    ]);
    \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::run($los->orgStock, $los->location, [
        'quantity' => -1,
        'type'     => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PICKED,
    ]);
    expect(\App\Models\Inventory\LocationOrgStock::where('location_id', $locationId)->where('org_stock_id', $orgStockId)->exists())->toBeFalse();

    \App\Actions\Dispatching\Picking\DeletePicking::make()->action($picking->refresh(), $this->user);

    $relinked = \App\Models\Inventory\LocationOrgStock::where('location_id', $locationId)->where('org_stock_id', $orgStockId)->first();
    $cancel   = \App\Models\Inventory\OrgStockMovement::where('location_id', $locationId)->where('org_stock_id', $orgStockId)
        ->where('type', \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::CANCEL_PICKED)->latest('id')->first();

    expect($relinked)->not->toBeNull()
        ->and((float)$relinked->quantity)->toBe(3.0)
        ->and((float)$cancel->running_quantity)->toBe(3.0)
        ->and(\App\Actions\Inventory\LocationOrgStock\SyncLocationOrgStockQuantityFromMovements::run($relinked))->toBe(3.0);
});

test('a pick right after a not pick is applied, pick all leaves the not picked quantity, and a skipped waiting not pick keeps its waiting quantity, INI-290', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 4);
    $location              = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $los                   = StoreLocationOrgStock::make()->action(
        orgStock: $item->orgStock,
        location: $location,
        modelData: ['quantity' => 200, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );

    expect(StoreNotPickPicking::make()->action($item->refresh(), $this->user, ['quantity' => 1]))->not->toBeNull()
        ->and($item->refresh()->locked_at)->toBeNull();

    $this->actingAs($this->user);
    request()->setUserResolver(fn () => $this->user);
    expect(\App\Actions\Dispatching\Picking\UpsertPicking::run($item, $los, ['quantity' => 3, 'location_org_stock_id' => $los->id]))->toBeTrue()
        ->and((float) $item->refresh()->quantity_picked)->toBe(7.0);

    expect(\App\Actions\Dispatching\Picking\PickAllItem::run($item, ['location_org_stock_id' => $los->id, 'picker_user_id' => $this->user->id]))->not->toBeNull()
        ->and((float) $item->refresh()->quantity_picked)->toBe(9.0)
        ->and((float) $item->quantity_not_picked)->toBe(1.0);

    $item->update(['quantity_waiting_warehouse' => 2, 'locked_at' => now()]);
    expect(fn () => \App\Actions\Dispatching\Picking\StoreNotPickPickingFromWaitingWarehouse::make()->handle($item->refresh(), $this->user, ['quantity' => 2]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect((float) $item->refresh()->quantity_waiting_warehouse)->toBe(2.0);

    $item->update(['quantity_waiting_warehouse' => 0, 'quantity_waiting_crm' => 2, 'locked_at' => now()]);
    expect(fn () => \App\Actions\Dispatching\Picking\StoreNotPickPickingFromWaitingCrm::make()->handle($item->refresh(), $this->user, ['quantity' => 2]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect((float) $item->refresh()->quantity_waiting_crm)->toBe(2.0);
});

test('picking the last of a line in a picking session sets the line and its note as picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);

    // The shared order can bring lines of its own; this is about the one line being picked.
    $deliveryNote->deliveryNoteItems()->where('id', '!=', $item->id)->update(['state' => DeliveryNoteItemStateEnum::CANCELLED]);

    StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 3,
    ]);

    // Still one to go: nothing moves yet.
    expect($item->refresh()->state)->toBe(DeliveryNoteItemStateEnum::HANDLING)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);

    StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 1,
    ]);

    expect($item->refresh()->state)->toBe(DeliveryNoteItemStateEnum::PICKED)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::PICKING_FINISHED)
        ->and($pickingSession->is_waiting_ready)->toBeFalse();

    // Undoing that pick puts the line, the note and the session back to picking.
    \App\Actions\Dispatching\Picking\DeletePicking::make()->action($item->refresh()->pickings()->latest('id')->first(), $this->user);

    expect($item->refresh()->state)->toBe(DeliveryNoteItemStateEnum::HANDLING)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::HANDLING);
});

test('a wholesale note packed by scan in a picking session asks for parcel dimensions before it is packed', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED, 'parcels' => null]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);

    // The shared order can bring lines of its own; this is about the one line being packed.
    $deliveryNote->deliveryNoteItems()->where('id', '!=', $item->id)->update(['state' => DeliveryNoteItemStateEnum::CANCELLED]);

    StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 4,
    ]);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::PICKING_FINISHED);

    // Every line is in the box, but without parcel dimensions the note cannot be packed, and the scan says so.
    // The scan answers with the table row, which is named after the current route.
    request()->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', 'picking-session', []))->name('grp.org.warehouses.show.dispatching.picking_sessions.show'));
    $outcome = \App\Actions\Dispatching\PickingSession\PackPickingSessionItemByScan::make()->handle(
        $pickingSession,
        $this->user,
        ['barcode' => $item->orgStock->code]
    );

    expect($outcome['status'])->toBe('packed')
        ->and($outcome['message'])->toContain('Add the parcel dimensions of '.$deliveryNote->reference)
        ->and($deliveryNote->refresh()->state)->not->toBe(DeliveryNoteStateEnum::PACKED);

    // With the dimensions entered, 'Set as packed' goes through and the session finishes packing.
    giveParcelDimensions($deliveryNote);
    UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKED)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::PACKING_FINISHED);
});

test('picking session waits on a waiting note and is flagged once the wait is picked', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    // 6 of the 10 go in the tote, so there is something left for the warehouse to wait on.
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);

    // The shared order can bring lines of its own; this is about the one line that waits.
    $deliveryNote->deliveryNoteItems()->where('id', '!=', $item->id)->update(['state' => DeliveryNoteItemStateEnum::CANCELLED]);

    // Nobody sets a note as picked inside a session: parking the rest as waiting blocks it on its own.
    \App\Actions\Dispatching\Picking\SetAsWaitingWarehouse::make()->action($item->refresh(), $this->user, ['quantity' => 4]);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($deliveryNote->handling_blocked_at)->not->toBeNull()
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::HANDLING_BLOCKED)
        ->and($pickingSession->is_waiting_ready)->toBeFalse()
        ->and($deliveryNote->orders->first()->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::HANDLING_BLOCKED);

    // The stock turns up and the wait is picked: the note is released and the session goes to packing, flagged.
    // PickAllItem stores the pick as the request user.
    request()->setUserResolver(fn () => $this->user);
    $item->refresh()->update(['locked_at' => null]);
    \App\Actions\Dispatching\Picking\PickAllItemFromWaitingWarehouse::run(
        $item->refresh(),
        $this->user,
        ['location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id]
    );

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($item->refresh()->state)->toBe(DeliveryNoteItemStateEnum::PICKED)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::PICKING_FINISHED)
        ->and($pickingSession->is_waiting_ready)->toBeTrue();

    // The next action in the session clears the flag.
    CalculatePickingSessionPicks::run($pickingSession->refresh());

    expect($pickingSession->refresh()->is_waiting_ready)->toBeFalse()
        ->and($pickingSession->state)->toBe(PickingSessionStateEnum::PICKING_FINISHED);
});

test('a pick edited or deleted before its queued movement runs is taken off the shelf as it ends up', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $picking          = $item->pickings()->where('type', PickingTypeEnum::PICK)->first();
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('location_id', $picking->location_id)->where('org_stock_id', $picking->org_stock_id)->first();

    $movement = $picking->orgStockMovement;
    $picking->update(['org_stock_movement_id' => null]);
    \App\Actions\Inventory\OrgStockMovement\DeleteOrgStockMovement::make()->action($movement);
    expect((float)$locationOrgStock->refresh()->quantity)->toBe(100.0);

    \App\Actions\Dispatching\Picking\UpdatePicking::make()->action($picking->refresh(), ['quantity' => 4]);
    \App\Actions\Dispatching\Picking\StorePickingOrgStockMovement::run($picking->id, $this->user->id);
    \App\Actions\Dispatching\Picking\StorePickingOrgStockMovement::run($picking->id, $this->user->id);

    expect((float)$picking->refresh()->orgStockMovement->quantity)->toBe(-4.0)
        ->and($picking->orgStock->orgStockMovements()->where('type', \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PICKED)->count())->toBe(1)
        ->and((float)$locationOrgStock->refresh()->quantity)->toBe(96.0);

    $splitPicking = \App\Actions\Dispatching\Picking\SplitPicking::make()->handle($picking->refresh(), 1);
    expect((float)$locationOrgStock->refresh()->quantity)->toBe(96.0)
        ->and((float)$picking->refresh()->orgStockMovement->quantity)->toBe(-3.0)
        ->and($splitPicking->orgStockMovement->user_id)->toBe($this->user->id)
        ->and($splitPicking->orgStockMovement->parent_type)->toBe('DeliveryNote')
        ->and($splitPicking->orgStockMovement->parent_id)->toBe($deliveryNote->id)
        ->and($splitPicking->orgStockMovement->date->equalTo($picking->orgStockMovement->date))->toBeTrue();

    $pendingPickingId = $picking->id;
    $movement = $picking->orgStockMovement;
    $picking->update(['org_stock_movement_id' => null]);
    \App\Actions\Inventory\OrgStockMovement\DeleteOrgStockMovement::make()->action($movement);
    \App\Actions\Dispatching\Picking\DeletePicking::make()->action($picking->refresh(), $this->user);
    \App\Actions\Dispatching\Picking\StorePickingOrgStockMovement::run($pendingPickingId, $this->user->id);

    expect((float)$locationOrgStock->refresh()->quantity)->toBe(99.0);
});

test('the stock page names the delivery note a pick was for, in its latest movements and its stock history, HELP-4738', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $picking    = $item->pickings()->where('type', PickingTypeEnum::PICK)->first();
    $parameters = [$this->organisation->slug, $this->warehouse->slug, $picking->orgStock->slug];
    actingAs($this->user);

    get(route('grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show', $parameters))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($picking, $deliveryNote) {
            $movement = collect($page->toArray()['props']['showcase']['latest_movements'])->firstWhere('id', $picking->org_stock_movement_id);
            expect($movement['parent_reference'])->toBe($deliveryNote->reference);
        });

    get(route('grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show.stock_history', $parameters))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($picking, $deliveryNote) {
            $movement = collect($page->toArray()['props']['stock_history']['data'])->firstWhere('id', $picking->org_stock_movement_id);
            expect($movement['parent_type'])->toBe('DeliveryNote')
                ->and($movement['parent_reference'])->toBe($deliveryNote->reference);
        });

    get(route('grp.majordomo.redirect_org_stock_movement_parent', [$picking->org_stock_movement_id]))
        ->assertRedirect(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$this->organisation->slug, $this->warehouse->slug, $deliveryNote->slug]));
});

test('a pick edited after its location was counted is given back and picked again after the count', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $picking          = $item->pickings()->where('type', PickingTypeEnum::PICK)->first();
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('location_id', $picking->location_id)->where('org_stock_id', $picking->org_stock_id)->first();
    $originalMovement = $picking->orgStockMovement;
    $originalMovement->update(['date' => now()->subMinute()]);

    \App\Actions\Inventory\LocationOrgStock\AuditLocationOrgStock::run($locationOrgStock, ['quantity' => 94]);

    \App\Actions\Dispatching\Picking\UpdatePicking::make()->action($picking->refresh(), ['quantity' => 4]);

    $ledger = \App\Actions\Inventory\LocationOrgStock\GetLocationOrgStockQuantity::run($picking->orgStock, $picking->location, inCurrentTransaction: true);
    expect((float)$locationOrgStock->refresh()->quantity)->toBe(96.0)
        ->and($ledger)->toBe(96.0)
        ->and((float)$originalMovement->refresh()->quantity)->toBe(-6.0)
        ->and($picking->refresh()->org_stock_movement_id)->not->toBe($originalMovement->id)
        ->and((float)$picking->orgStockMovement->quantity)->toBe(-4.0);
});

test('a pick edited after its queued movement skipped it is still taken off the shelf', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $picking          = $item->pickings()->where('type', PickingTypeEnum::PICK)->first();
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('location_id', $picking->location_id)->where('org_stock_id', $picking->org_stock_id)->first();

    $movement = $picking->orgStockMovement;
    $picking->update(['org_stock_movement_id' => null]);
    \App\Actions\Inventory\OrgStockMovement\DeleteOrgStockMovement::make()->action($movement);
    expect((float)$locationOrgStock->refresh()->quantity)->toBe(100.0);

    \App\Actions\Dispatching\Picking\UpdatePicking::make()->action($picking->refresh(), ['quantity' => 5]);

    expect((float)$picking->refresh()->orgStockMovement?->quantity)->toBe(-5.0)
        ->and((float)$locationOrgStock->refresh()->quantity)->toBe(95.0);
});

test('picking session delivery notes json and change trolley and item packing route', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);

    get(route('grp.json.picking_session.delivery_notes.index', [$pickingSession->id]))->assertOk();

    $trolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'ct_'.Str::random(4)]);
    patch(route('grp.models.delivery_note.state.change_trolley', [$deliveryNote->id]), ['trolley' => $trolley->id]);
    expect($deliveryNote->refresh()->trolleys()->count())->toBeGreaterThan(0);

    $packedBefore = intval($item->refresh()->quantity_packed);
    patch(route('grp.models.delivery_note_item.packing.store', [$item->id]), ['quantity' => 1]);
    expect(intval($item->refresh()->quantity_packed))->toBeGreaterThanOrEqual($packedBefore);
});

test('a trolley given to a picking session shows on its delivery notes and is freed when the session is packed, HELP-4559', function () {
    $deliveryNote   = makeDeliveryNote($this);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $trolley      = StoreTrolley::make()->handle($this->warehouse, ['name' => 'ps_'.Str::random(4)]);
    $otherTrolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'ps_'.Str::random(4)]);

    patch(route('grp.models.picking_session.trolleys.attach', [$pickingSession->id, $trolley->id]))->assertRedirect();

    expect($trolley->refresh()->picking_session_id)->toBe($pickingSession->id)
        ->and($pickingSession->refresh()->number_trolleys)->toBe(1);

    $deliveryNote->refresh();
    expect($deliveryNote->trolleysInUseForDisplay())->toBe([[
        'id'                         => $trolley->id,
        'slug'                       => $trolley->slug,
        'name'                       => $trolley->name,
        'is_picking_session_trolley' => true,
    ]])
        ->and(DeliveryNotesResource::make($deliveryNote)->resolve()['trolleys'][0]['name'])->toBe($trolley->name);

    $availableIds = collect(get(route('grp.json.available_trolleys.list', [$this->warehouse->slug]))->json('data'))->pluck('id');
    expect($availableIds)->not->toContain($trolley->id)->toContain($otherTrolley->id);

    $secondDeliveryNote = makeDeliveryNote($this);
    patch(route('grp.models.delivery_note.trolleys.attach', [$secondDeliveryNote->id, $trolley->id]))->assertSessionHasErrors('trolley');
    expect($secondDeliveryNote->trolleys()->count())->toBe(0);

    $otherSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$secondDeliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    expect(fn () => AttachTrolleyToPickingSession::make()->handle($trolley, $otherSession))->toThrow(ValidationException::class);

    get(route('grp.org.warehouses.show.dispatching.picking_sessions.show', [$this->organisation->slug, $this->warehouse->slug, $pickingSession->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('trolleys.0.id', $trolley->id)
            ->where('can_change_trolleys', true)
            ->etc());

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKED]);
    AutoFinishPackingPickingSession::run($pickingSession->fresh());

    expect($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::PACKING_FINISHED)
        ->and($pickingSession->number_trolleys)->toBe(0)
        ->and($trolley->refresh()->picking_session_id)->toBeNull();

    AttachTrolleyToPickingSession::make()->handle($trolley, $otherSession);
    patch(route('grp.models.picking_session.trolleys.detach', [$otherSession->id, $trolley->id]))->assertRedirect();
    expect($trolley->refresh()->picking_session_id)->toBeNull();
});

test('cancelling the last unpacked note of a picking session finishes it and frees its trolley, HELP-4559', function () {
    $packedDeliveryNote    = makeDeliveryNote($this);
    $cancelledDeliveryNote = makeDeliveryNote($this);
    $pickingSession        = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$packedDeliveryNote->id, $cancelledDeliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $trolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'pc_'.Str::random(4)]);
    AttachTrolleyToPickingSession::make()->handle($trolley, $pickingSession);

    $packedDeliveryNote->update(['state' => DeliveryNoteStateEnum::PACKED]);
    expect($trolley->refresh()->picking_session_id)->toBe($pickingSession->id);

    CancelDeliveryNote::run($cancelledDeliveryNote->refresh(), $this->user, false);

    expect($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::PACKING_FINISHED)
        ->and($trolley->refresh()->picking_session_id)->toBeNull();
});

test('org stock notes and consumables reach the picking screen', function () {
    /** @var DeliveryNoteItem $deliveryNoteItem */
    $deliveryNoteItem = DeliveryNoteItem::whereNotNull('transaction_id')->whereNotNull('org_stock_id')
        ->where('quantity_required', '>', 0)
        ->whereHas('transaction', fn ($query) => $query->where('quantity_ordered', '>', 0))
        ->whereHas('deliveryNote', fn ($query) => $query->has('deliveryNoteItems', '=', 1))
        ->firstOrFail();

    UpdateOrgStock::make()->action(
        orgStock: $deliveryNoteItem->orgStock,
        modelData: [
            'note_to_pickers' => 'Include :qty import address label(s)',
            'note_to_packers' => 'Fold the label inside the box',
            'consumables'     => "IAL01 x 1\nLEAF-02 x 2",
        ]
    );

    expect($deliveryNoteItem->orgStock->refresh()->consumables)->toEqual([
        ['code' => 'IAL01', 'quantity' => 1.0],
        ['code' => 'LEAF-02', 'quantity' => 2.0],
    ]);

    $deliveryNoteItem->update(['quantity_picked' => $deliveryNoteItem->quantity_required]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $items = IndexDeliveryNoteItemsStateHandling::run(
        $deliveryNoteItem->deliveryNote,
        deliveryNoteItemId: $deliveryNoteItem->id
    );

    $item = DeliveryNoteItemsStateHandlingResource::collection($items)->resolve()[0];

    $quantityOrdered = (int) $deliveryNoteItem->transaction->quantity_ordered;

    expect($item['note_to_pickers'])->toBe("Include $quantityOrdered import address label(s)")
        ->and($item['note_to_packers'])->toBe('Fold the label inside the box')
        ->and($item)->toHaveKeys(['picking_all_route', 'upsert_picking_route', 'not_picking_route', 'batch_codes_fetch_route', 'pickings', 'locations'])
        ->and($item)->not->toHaveKeys(['picking_route', 'packing_route', 'pickers_list_route', 'packers_list_route', 'packings'])
        ->and(GetDeliveryNoteConsumables::run($deliveryNoteItem->deliveryNote))->toEqual([
            ['code' => 'IAL01', 'quantity' => (float) $quantityOrdered],
            ['code' => 'LEAF-02', 'quantity' => 2.0 * $quantityOrdered],
        ]);

    $deliveryNoteItem->update(['quantity_picked' => 0]);

    expect(GetDeliveryNoteConsumables::run($deliveryNoteItem->deliveryNote))
        ->toBe([]);
});

test('picking rows sharing a location keep a stable order by code then id', function () {
    /** @var DeliveryNote $deliveryNote */
    $deliveryNote = DeliveryNote::has('deliveryNoteItems')->firstOrFail();

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    request()->query->set('sort', 'picking_position');

    DB::flushQueryLog();
    DB::enableQueryLog();
    IndexDeliveryNoteItemsStateHandling::run($deliveryNote, ignoreParentPagination: true);
    $itemsQuery = collect(DB::getQueryLog())->pluck('query')->last(fn ($sql) => str_contains($sql, 'order by'));
    DB::disableQueryLog();

    request()->query->remove('sort');

    expect($itemsQuery)->toContain('order by "picking_position" asc, "org_stocks"."code" asc, "delivery_note_items"."id" asc');
});

test('sync required pick quantity updates delivery note items in place', function () {
    $stock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $stock    = UpdateStock::make()->action($stock, ['state' => StockStateEnum::ACTIVE]);
    $orgStock = StoreOrgStock::make()->action($this->organisation, $stock);

    $transaction = $this->order->transactions()->where('model_type', 'Product')->first();
    $transaction->updateQuietly(['quantity_ordered' => 4, 'quantity_bonus' => 0]);

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'SYNC-'.$orgStock->id,
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id
    ]);

    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 10
    ]);

    DB::table('product_has_org_stocks')->updateOrInsert(
        ['product_id' => $transaction->model_id, 'org_stock_id' => $orgStock->id],
        ['quantity' => 3]
    );

    SyncDeliveryNoteItemsRequiredPickQuantity::run($orgStock);

    $deliveryNoteItem->refresh();

    expect((float) $deliveryNoteItem->quantity_required)->toBe(12.0)
        ->and((float) $deliveryNoteItem->original_quantity_required)->toBe(12.0)
        ->and(DeliveryNoteItem::find($deliveryNoteItem->id))->not->toBeNull();

    return $deliveryNoteItem;
});

test('sync required pick quantity skips non product transactions', function (DeliveryNoteItem $deliveryNoteItem) {
    $deliveryNoteItem->transaction->updateQuietly(['model_type' => 'Service']);

    DB::table('product_has_org_stocks')
        ->where('org_stock_id', $deliveryNoteItem->org_stock_id)
        ->update(['quantity' => 5]);

    SyncDeliveryNoteItemsRequiredPickQuantity::run($deliveryNoteItem->orgStock);

    expect((float) $deliveryNoteItem->refresh()->quantity_required)->toBe(12.0);
})->depends('sync required pick quantity updates delivery note items in place');

test('quantity required cannot be set through the strict update path the picking UI uses', function (DeliveryNoteItem $deliveryNoteItem) {
    UpdateDeliveryNoteItem::make()->action($deliveryNoteItem, [
        'quantity_required'          => 999,
        'original_quantity_required' => 999,
    ]);

    expect((float) $deliveryNoteItem->refresh()->quantity_required)->toBe(12.0);
})->depends('sync required pick quantity updates delivery note items in place');

test('composition change flags packed items dirty instead of rewriting them', function (DeliveryNoteItem $deliveryNoteItem) {
    $deliveryNoteItem->transaction->updateQuietly(['model_type' => 'Product']);
    $deliveryNoteItem->updateQuietly(['state' => DeliveryNoteItemStateEnum::PACKED]);

    DB::table('product_has_org_stocks')
        ->where('org_stock_id', $deliveryNoteItem->org_stock_id)
        ->update(['quantity' => 7]);

    SyncDeliveryNoteItemsRequiredPickQuantity::run($deliveryNoteItem->orgStock);
    $deliveryNoteItem->refresh();

    expect((float) $deliveryNoteItem->quantity_required)->toBe(12.0)
        ->and($deliveryNoteItem->composition_dirty_at)->not->toBeNull()
        ->and((float) $deliveryNoteItem->composition_dirty_quantity_required)->toBe(28.0);

    return $deliveryNoteItem;
})->depends('sync required pick quantity updates delivery note items in place');

test('applying the new composition is refused while the physical work stands', function (DeliveryNoteItem $deliveryNoteItem) {
    expect(fn () => ApplyNewCompositionToDeliveryNoteItem::make()->handle($deliveryNoteItem))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    return $deliveryNoteItem;
})->depends('composition change flags packed items dirty instead of rewriting them');

test('after rolling back the picking the new composition can be applied and the flag clears', function (DeliveryNoteItem $deliveryNoteItem) {
    $deliveryNoteItem->updateQuietly(['state' => DeliveryNoteItemStateEnum::HANDLING]);

    ApplyNewCompositionToDeliveryNoteItem::make()->handle($deliveryNoteItem->refresh());
    $deliveryNoteItem->refresh();

    expect((float) $deliveryNoteItem->quantity_required)->toBe(28.0)
        ->and($deliveryNoteItem->composition_dirty_at)->toBeNull()
        ->and($deliveryNoteItem->composition_dirty_quantity_required)->toBeNull();
})->depends('composition change flags packed items dirty instead of rewriting them');

test('composition change flags items with picks dirty even in a synced state', function (DeliveryNoteItem $deliveryNoteItem) {
    $deliveryNoteItem->updateQuietly([
        'state'           => DeliveryNoteItemStateEnum::HANDLING,
        'quantity_picked' => 5,
    ]);

    DB::table('product_has_org_stocks')
        ->where('org_stock_id', $deliveryNoteItem->org_stock_id)
        ->update(['quantity' => 9]);

    SyncDeliveryNoteItemsRequiredPickQuantity::run($deliveryNoteItem->orgStock);
    $deliveryNoteItem->refresh();

    expect((float) $deliveryNoteItem->quantity_required)->toBe(28.0)
        ->and($deliveryNoteItem->composition_dirty_at)->not->toBeNull()
        ->and((float) $deliveryNoteItem->composition_dirty_quantity_required)->toBe(36.0);

    expect(fn () => ApplyNewCompositionToDeliveryNoteItem::make()->handle($deliveryNoteItem))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    return $deliveryNoteItem;
})->depends('composition change flags packed items dirty instead of rewriting them');

test('a dirty line takes the new composition once its picks are undone or its waiting is cleared', function () {
    $stock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $stock    = UpdateStock::make()->action($stock, ['state' => StockStateEnum::ACTIVE]);
    $orgStock = StoreOrgStock::make()->action($this->organisation, $stock);

    $transaction = $this->order->transactions()->where('model_type', 'Product')->first();
    $transaction->updateQuietly(['quantity_ordered' => 1, 'quantity_bonus' => 0]);
    $link = fn (float $quantity) => DB::table('product_has_org_stocks')->updateOrInsert(
        ['product_id' => $transaction->model_id, 'org_stock_id' => $orgStock->id],
        ['quantity' => $quantity]
    );
    $link(0.333333);

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'H4882-'.$orgStock->id,
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id
    ]);
    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 0.333333
    ]);
    $deliveryNote = UpdateDeliveryNoteStateToInQueue::make()->action($deliveryNote, $this->user);
    StartHandlingDeliveryNote::make()->action($deliveryNote, $this->user);

    $location         = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $locationOrgStock = StoreLocationOrgStock::make()->action(
        orgStock: $orgStock,
        location: $location,
        modelData: ['quantity' => 100, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );
    $picking = StorePicking::make()->action($deliveryNoteItem->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => 0.333333,
    ]);

    $link(1);
    SyncDeliveryNoteItemsRequiredPickQuantity::run($orgStock);

    expect((float) $deliveryNoteItem->refresh()->quantity_required)->toBe(0.333333)
        ->and($deliveryNoteItem->composition_dirty_at)->not->toBeNull();

    DeletePicking::make()->action($picking, $this->user);
    $deliveryNoteItem->refresh();

    expect((float) $deliveryNoteItem->quantity_required)->toBe(1.0)
        ->and((float) $deliveryNoteItem->quantity_picked)->toBe(0.0)
        ->and($deliveryNoteItem->composition_dirty_at)->toBeNull();

    $deliveryNoteItem->updateQuietly(['state' => DeliveryNoteItemStateEnum::HANDLING_BLOCKED, 'quantity_waiting_warehouse' => 1]);
    $link(2);
    SyncDeliveryNoteItemsRequiredPickQuantity::run($orgStock);

    expect((float) $deliveryNoteItem->refresh()->quantity_required)->toBe(1.0)
        ->and($deliveryNoteItem->composition_dirty_at)->not->toBeNull();

    $deliveryNoteItem->updateQuietly(['quantity_waiting_warehouse' => 0]);
    CalculateDeliveryNoteItemTotalPicked::make()->action($deliveryNoteItem->refresh());
    $deliveryNoteItem->refresh();

    expect($deliveryNoteItem->state)->toBe(DeliveryNoteItemStateEnum::HANDLING)
        ->and((float) $deliveryNoteItem->quantity_required)->toBe(2.0)
        ->and($deliveryNoteItem->composition_dirty_at)->toBeNull();

    $deliveryNoteItem->updateQuietly(['state' => DeliveryNoteItemStateEnum::HANDLING_BLOCKED, 'quantity_waiting_warehouse' => 1]);
    $link(0.08333333);
    SyncDeliveryNoteItemsRequiredPickQuantity::run($orgStock);

    $deliveryNoteItem->updateQuietly(['quantity_waiting_warehouse' => 0]);
    CalculateDeliveryNoteItemTotalPicked::make()->action($deliveryNoteItem->refresh());
    $deliveryNoteItem->refresh();

    expect((float) $deliveryNoteItem->quantity_required)->toBe(0.083333)
        ->and($deliveryNoteItem->composition_dirty_at)->toBeNull();
});

test('picking an item auto ignores zero quantity items and hides them from the index', function () {
    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'ZQ123456',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id
    ]);

    $transaction = $this->order->transactions()->first();

    $items = [];
    foreach ([10, 0] as $quantityRequired) {
        $stock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
        $stock    = UpdateStock::make()->action($stock, [
            'state' => StockStateEnum::ACTIVE
        ]);
        $orgStock = StoreOrgStock::make()->action($this->organisation, $stock);

        $items[] = StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $transaction->id,
            'quantity_required' => $quantityRequired
        ]);
    }

    [$normalItem, $zeroItem] = $items;

    $location         = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $locationOrgStock = StoreLocationOrgStock::make()->action(orgStock: $normalItem->orgStock, location: $location, modelData: [
        'quantity'   => 100,
        'type'       => LocationStockTypeEnum::PICKING,
        'fetched_at' => now(),
    ], strict: false);

    StorePicking::make()->action($normalItem, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => 5,
    ]);

    $zeroItem->refresh();

    expect($zeroItem->pickings()->where('type', PickingTypeEnum::NOT_PICK)->count())->toBe(1)
        ->and((float) $zeroItem->quantity_picked)->toBe(0.0);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $visibleItemIds = IndexDeliveryNoteItems::run($deliveryNote)->pluck('id');

    expect($visibleItemIds)->toContain($normalItem->id)
        ->not->toContain($zeroItem->id);
});

test('scan matches only the sko barcode, never the unit ean, and never a dropshipping item', function () {
    $matcher = new class () {
        use \App\Actions\Dispatching\DeliveryNoteItem\WithScannedDeliveryNoteItemMatching;

        public function match($items, $scanned)
        {
            return $this->matchItems($items, $scanned);
        }

        public function dropshipping($items, $scanned)
        {
            return $this->dropshippingMatches($items, $scanned);
        }

        public function scannableNote($deliveryNote): bool
        {
            return $this->isScannableDeliveryNote($deliveryNote);
        }
    };

    $orgStock = new \App\Models\Inventory\OrgStock();
    $orgStock->forceFill([
        'code'         => 'ABC-1',
        'barcode'      => 'SKO123',
        'unit_barcode' => '5055796528387',
        'packed_in'    => 6,
    ]);

    $dropshippingShop = new \App\Models\Catalogue\Shop();
    $dropshippingShop->forceFill(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);

    $b2cShop = new \App\Models\Catalogue\Shop();
    $b2cShop->forceFill(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::B2C]);

    $item = new \App\Models\Dispatching\DeliveryNoteItem();
    $item->setRelation('orgStock', $orgStock);
    $item->setRelation('shop', $b2cShop);

    $items = collect([$item]);

    expect($matcher->match($items, 'SKO123'))->toHaveCount(1)
        ->and($matcher->match($items, 'ABC-1'))->toHaveCount(1)
        ->and($matcher->match($items, '5055796528387'))->toBeEmpty()
        ->and($matcher->dropshipping($items, 'SKO123'))->toBeEmpty();

    $item->setRelation('shop', $dropshippingShop);

    expect($matcher->match($items, 'SKO123'))->toBeEmpty()
        ->and($matcher->match($items, 'ABC-1'))->toBeEmpty()
        ->and($matcher->dropshipping($items, 'SKO123'))->toHaveCount(1);

    $dropshippingNote = new \App\Models\Dispatching\DeliveryNote();
    $dropshippingNote->setRelation('shop', $dropshippingShop);

    $wholesaleNote = new \App\Models\Dispatching\DeliveryNote();
    $wholesaleNote->setRelation('shop', $b2cShop);

    expect($matcher->scannableNote($dropshippingNote))->toBeFalse()
        ->and($matcher->scannableNote($wholesaleNote))->toBeTrue();
});

test('raising a pick cannot take more than the location holds', function () {
    /** @var Picking $picking */
    $picking = Picking::where('type', PickingTypeEnum::PICK)
        ->whereNotNull('location_id')
        ->whereNotNull('org_stock_id')
        ->firstOrFail();

    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('location_id', $picking->location_id)
        ->where('org_stock_id', $picking->org_stock_id)
        ->firstOrFail();

    $deliveryNoteItem = $picking->deliveryNoteItem;
    $deliveryNoteItem->updateQuietly(['quantity_required' => 10000]);

    /* Audited, not updateQuietly: the movement ledger is what the location quantity is recomputed from */
    \App\Actions\Inventory\LocationOrgStock\AuditLocationOrgStock::make()->action($locationOrgStock, [
        'quantity' => 7,
        'reason'   => 'data_fix',
    ]);

    $cap = 7 + (float)$picking->quantity;

    UpdatePicking::make()->action($picking->refresh(), ['quantity' => 9999]);

    expect((float)$picking->refresh()->quantity)->toBe($cap)
        ->and((float)$locationOrgStock->refresh()->quantity)->toBeGreaterThanOrEqual(0.0);
});

test('a bonus line submitted at zero is not priced at list when it is picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $transaction = $item->transaction;
    $transaction->update([
        'quantity_ordered'           => 0,
        'quantity_bonus'             => 1,
        'is_gift'                    => false,
        'submitted_quantity_ordered' => 0,
        'submitted_net_amount'       => 0,
        'submitted_discount_factor'  => 1,
        'current_discount_factor'    => 1,
    ]);

    $totals = \App\Actions\Ordering\Order\GenerateInvoiceFromOrder::make()
        ->recalculateTransactionTotals($transaction->refresh(), $deliveryNote);

    expect((float)$totals['net_amount'])->toBe(0.0)
        ->and((float)$totals['quantity'])->toBeGreaterThan(0.0);
});

test('a pick that moves no state still tells the order transaction what was picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->delete();

    $transaction = $item->transaction;
    $transaction->update(['quantity_picked' => 0]);

    \App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked::make()->action($item->refresh());

    expect((float)$transaction->refresh()->quantity_picked)
        ->toBe((float)$transaction->quantity_ordered + (float)$transaction->quantity_bonus);
});

test('a late pick on a blocked note tells the order transaction what was picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->delete();

    $transaction = $item->transaction;
    $transaction->update(['quantity_picked' => 0]);
    $transaction->order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::HANDLING_BLOCKED]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED]);

    \App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked::make()->action($item->refresh());

    expect((float)$transaction->refresh()->quantity_picked)
        ->toBe((float)$transaction->quantity_ordered + (float)$transaction->quantity_bonus);
});

test('a second worker reaching picked with a stale note leaves the already picked note alone', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $staleDeliveryNote = DeliveryNote::find($deliveryNote->id);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);
    $pickedAt = $deliveryNote->picked_at;

    $this->travel(5)->minutes();
    \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($staleDeliveryNote);
    $this->travelBack();

    expect($deliveryNote->fresh()->picked_at->equalTo($pickedAt))->toBeTrue();
});

test('a pick taken from two batches is cut into one line per batch and a deleted pick gives its batch back', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $picking          = $item->pickings()->where('type', PickingTypeEnum::PICK)->first();
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('location_id', $picking->location_id)->where('org_stock_id', $picking->org_stock_id)->first();
    $warehouse        = $locationOrgStock->location->warehouse;

    $movement = $picking->orgStockMovement;
    $picking->update(['org_stock_movement_id' => null]);
    \App\Actions\Inventory\OrgStockMovement\DeleteOrgStockMovement::make()->action($movement);

    $move = fn (float $quantity, ?int $batchCodeId = null) => \App\Actions\Inventory\OrgStockMovement\StoreOrgStockMovement::make()->action(
        $picking->orgStock,
        $locationOrgStock->location,
        ['type' => \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::ADJUSTMENT, 'quantity' => $quantity, 'batches' => $batchCodeId ? [['batch_code_id' => $batchCodeId, 'quantity' => $quantity]] : []]
    );
    $batch = fn (string $code, string $bestBefore) => \App\Actions\Dispatching\BatchCode\StoreBatchCode::make()->action($warehouse, [
        'code' => $code.'-'.uniqid(), 'expiry_date' => $bestBefore, 'org_stock_id' => $picking->org_stock_id,
    ]);
    $onShelf = fn () => DB::table('org_stock_movement_batches')->where('location_id', $picking->location_id)->where('org_stock_id', $picking->org_stock_id)
        ->groupBy('batch_code_id')->selectRaw('batch_code_id, sum(quantity)::float as quantity')->pluck('quantity', 'batch_code_id')->all();

    $move(-(float) $locationOrgStock->refresh()->quantity);
    $early = $batch('EARLY', '2027-01-01');
    $late  = $batch('LATE', '2027-06-01');
    $move(4, $early->id);
    $move(10, $late->id);

    \App\Actions\Dispatching\Picking\StorePickingOrgStockMovement::run($picking->id, $this->user->id);

    $lines = $item->pickings()->where('type', PickingTypeEnum::PICK)->orderBy('id')->get();
    expect($lines->map(fn ($line) => [$line->batch_code_id, (float) $line->quantity])->all())->toBe([[$early->id, 4.0], [$late->id, 2.0]])
        ->and($onShelf())->toEqual([$early->id => 0.0, $late->id => 8.0])
        ->and((float) $locationOrgStock->refresh()->quantity)->toBe(8.0)
        ->and($item->refresh()->pickedBatches())->toBe([['batch_code_id' => $early->id, 'quantity' => 4.0], ['batch_code_id' => $late->id, 'quantity' => 2.0]]);

    \App\Actions\Dispatching\Picking\UpdatePicking::make()->action($lines[1], ['batch_code_id' => $early->id]);
    expect($onShelf())->toEqual([$early->id => -2.0, $late->id => 10.0]);

    \App\Actions\Dispatching\Picking\DeletePicking::make()->action($lines[0]->refresh(), $this->user);
    expect($onShelf())->toEqual([$early->id => 2.0, $late->id => 10.0]);
});

test('picking screen rows load pickings with their locations and batch codes up front, and never packings, which they no longer show', function () {
    /** @var DeliveryNoteItem $deliveryNoteItem */
    $deliveryNoteItem = DeliveryNoteItem::whereNotNull('org_stock_id')
        ->whereColumn('quantity_required', '>=', DB::raw('coalesce(quantity_picked, 0) + 1'))
        ->latest('id')
        ->firstOrFail();
    $locationOrgStock = StoreLocationOrgStock::make()->action(
        orgStock: $deliveryNoteItem->orgStock,
        location: StoreLocation::make()->action($this->warehouse, Location::factory()->definition()),
        modelData: ['quantity' => 150, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );
    $picking = StorePicking::make()->action($deliveryNoteItem, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => 1,
    ]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $items = IndexDeliveryNoteItemsStateHandling::run($deliveryNoteItem->deliveryNote, ignoreParentPagination: true, deliveryNoteItemId: $deliveryNoteItem->id);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $rows = DeliveryNoteItemsStateHandlingResource::collection($items)->resolve();
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $pickingRow = collect($rows[0]['pickings']->resolve())->firstWhere('id', $picking->id);

    expect($queries->filter(fn (string $query) => str_contains($query, 'from "pickings"'))->count())->toBeLessThanOrEqual(1)
        ->and($queries->filter(fn (string $query) => str_contains($query, 'from "packings"'))->count())->toBe(0)
        ->and($pickingRow['location_code'])->toBe($picking->location->code)
        ->and($pickingRow['batch_code_id'])->toBe($picking->batch_code_id ?? (string) $picking->orgStock->main_batch_code_id);
});

test('the grouped tab of a picking session loads every delivery note in one go and shows each row exactly as its single row fetch does, INI-254', function () {
    $originalOrganisationSettings = $this->organisation->settings;
    $originalIsIndivisible        = $this->product->is_indivisible;
    $settings                     = $originalOrganisationSettings;
    data_set($settings, 'orders.allow_waiting', true);

    try {
        $this->organisation->update(['settings' => $settings]);

        [, , $dropshippingShop] = createOwnShop('ini-254-dropshipping');
        $dropshippingShop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
        [, $dropshippingProduct] = createProduct($dropshippingShop);
        $dropshippingContext     = (object) [
            'group'        => $this->group,
            'organisation' => $this->organisation,
            'warehouse'    => $this->warehouse,
            'user'         => $this->user,
            'customer'     => createOwnCustomer($dropshippingShop, 'ini-254-dropshipping'),
            'product'      => $dropshippingProduct,
        ];

        $suffix         = strtoupper(Str::random(6));
        $storePackaging = fn (string $code, string $family, float $price) => \App\Actions\Billables\Packaging\StorePackaging::make()->action($dropshippingShop, [
            'code'        => $code.'-'.$suffix,
            'family_code' => $family.$suffix,
            'name'        => $code.' box',
            'type'        => \App\Enums\Catalogue\Packaging\PackagingTypeEnum::STANDARD->value,
            'price'       => $price,
            'state'       => \App\Enums\Catalogue\Packaging\PackagingStateEnum::ACTIVE->value,
        ]);
        $smallPackaging   = $storePackaging('SMALL', 'GIFT', 1);
        $largePackaging   = $storePackaging('LARGE', 'GIFT', 3);
        $defaultPackaging = $storePackaging('PLAIN', 'PLAIN', 0);
        $dropshippingShop->update(['settings' => array_replace_recursive($dropshippingShop->settings ?? [], [
            'packaging_and_inserts' => ['enabled' => true, 'default_packaging_id' => $defaultPackaging->id],
        ])]);

        [$plainNote, $plainItem]             = handlingDeliveryNoteWithPicking($this, 6);
        [$waitingNote, $waitingItem]         = handlingDeliveryNoteWithPicking($this, 6);
        [$blockedNote, $blockedItem]         = handlingDeliveryNoteWithPicking($this);
        [$longNote, $longItem]               = handlingDeliveryNoteWithPicking($this, 6);
        [$packagedNote, $packagedItem]       = handlingDeliveryNoteWithPicking($dropshippingContext, 6);
        [$orderPackagedNote, $orderPackaged] = handlingDeliveryNoteWithPicking($dropshippingContext, 6);

        $notes = collect([$plainNote, $waitingNote, $blockedNote, $longNote, $packagedNote, $orderPackagedNote]);
        $notes->each(fn (DeliveryNote $deliveryNote) => $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]));

        $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
            'delivery_notes' => $notes->pluck('id')->all(),
            'user_id'        => $this->user->id,
        ]);
        $pickingSession = StartPickPickingSession::run($pickingSession, []);

        foreach ([[$plainNote, $plainItem], [$waitingNote, $waitingItem], [$blockedNote, $blockedItem], [$longNote, $longItem], [$packagedNote, $packagedItem], [$orderPackagedNote, $orderPackaged]] as [$deliveryNote, $item]) {
            $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->delete();
        }

        SetAsWaitingWarehouse::make()->action($waitingItem->refresh(), $this->user, ['quantity' => 4]);

        StoreDeliveryNoteItem::make()->action($blockedNote, [
            'delivery_note_id'  => $blockedNote->id,
            'org_stock_id'      => makeOrgStock($this)->id,
            'transaction_id'    => $blockedItem->transaction_id,
            'quantity_required' => 10,
        ]);
        $blockedNote->deliveryNoteItems()
            ->whereKeyNot($blockedItem->id)
            ->update(['is_handled' => true, 'is_dirty' => false, 'quantity_picked' => 0, 'quantity_not_picked' => 10]);
        expect($blockedItem->transaction->model->id)->toBe($this->product->id);
        $this->product->update(['is_indivisible' => true]);
        $blockedNote->refresh()->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED]);

        foreach (range(1, 11) as $ignored) {
            StoreDeliveryNoteItem::make()->action($longNote, [
                'delivery_note_id'  => $longNote->id,
                'org_stock_id'      => makeOrgStock($this)->id,
                'transaction_id'    => $longItem->transaction_id,
                'quantity_required' => 2,
            ]);
        }

        $packagedOrder = \App\Actions\Ordering\Order\UpdateOrderPackaging::make()->action($packagedNote->orders()->first(), ['packaging_id' => $smallPackaging->id]);
        $packagedOrder->transactions()->where('model_type', 'Packaging')->update(['net_amount' => 2]);
        $packagedOrder->update(['data' => ['ordered_packaging_id' => $largePackaging->id]]);
        $packagedNote->update(['packaging_id' => $smallPackaging->id]);
        $orderPackagedNote->orders()->first()->transactions()->where('model_type', 'Packaging')->delete();
        $orderPackagedNote->orders()->first()->update(['packaging_id' => $largePackaging->id]);
        $orderPackagedNote->update(['packaging_id' => null]);

        $storeLeaflet = fn (DeliveryNote $deliveryNote, ?string $message) => \App\Models\Dispatching\DeliveryNoteLeaflet::create([
            'group_id'         => $deliveryNote->group_id,
            'organisation_id'  => $deliveryNote->organisation_id,
            'shop_id'          => $deliveryNote->shop_id,
            'delivery_note_id' => $deliveryNote->id,
            'type'             => \App\Enums\Catalogue\Leaflet\LeafletTypeEnum::PERSONALISED_MESSAGE,
            'name'             => 'Personalised message',
            'message'          => $message,
            'data'             => [],
        ]);
        $storeLeaflet($packagedNote, 'Thank you for your order');
        $storeLeaflet($packagedNote, null);
        $storeLeaflet($orderPackagedNote, 'Enjoy');

        $pickingSession->refresh();
        $parameters = ['tab' => 'grouped', 'deliveryNoteItems_perPage' => 10];

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = get(route('grp.org.warehouses.show.dispatching.picking_sessions.show', [
            $this->organisation->slug,
            $this->warehouse->slug,
            $pickingSession->slug,
            ...$parameters,
        ]))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $rows = collect($response->inertiaProps('grouped.data'))->keyBy('id');

        expect($rows->keys()->sort()->values()->all())->toBe($notes->pluck('id')->sort()->values()->all())
            ->and($rows[$waitingNote->id]['delivery_note_has_waiting_items'])->toBeTrue()
            ->and($rows[$plainNote->id]['delivery_note_has_waiting_items'])->toBeFalse()
            ->and($rows[$blockedNote->id]['put_back_incomplete_sets'])->not->toBeNull()
            ->and($rows[$plainNote->id]['put_back_incomplete_sets'])->toBeNull()
            ->and($rows[$longNote->id]['items'])->toHaveCount(10)
            ->and($rows[$packagedNote->id]['packaging']['id'])->toBe($smallPackaging->id)
            ->and(collect($rows[$packagedNote->id]['packaging_options'])->pluck('id')->sort()->values()->all())->toBe(collect([$smallPackaging->id, $largePackaging->id, $defaultPackaging->id])->sort()->values()->all())
            ->and($rows[$orderPackagedNote->id]['packaging']['id'])->toBe($largePackaging->id)
            ->and($rows[$packagedNote->id]['leaflets'])->toHaveCount(2)
            ->and($rows[$packagedNote->id]['print_status']['total'])->toBe(1)
            ->and(collect($rows[$packagedNote->id]['packaging_options'])->where('is_downgrade', true)->pluck('id')->sort()->values()->all())->toBe(collect([$smallPackaging->id, $defaultPackaging->id])->sort()->values()->all())
            ->and(collect($rows[$orderPackagedNote->id]['packaging_options'])->where('is_downgrade', true)->pluck('id')->sort()->values()->all())->toBe(collect([$smallPackaging->id, $defaultPackaging->id])->sort()->values()->all())
            ->and($rows[$plainNote->id]['packaging_options'])->toBe([])
            ->and($queries->filter(fn (string $query) => str_contains($query, 'jsonb_agg') && str_contains($query, 'from "delivery_note_items"'))->count())->toBe(1)
            ->and($queries->filter(fn (string $query) => str_starts_with($query, 'select * from "delivery_notes" where "delivery_notes"."id" = ?'))->count())->toBe(0);

        foreach ($rows as $deliveryNoteId => $row) {
            $singleRow = getJson(route('grp.json.picking_session_item_row', [$pickingSession->id, ...$parameters, 'row_id' => $deliveryNoteId]))->assertOk()->json('data');

            expect(json_encode($row))->toBe(json_encode($singleRow));
        }
    } finally {
        $this->product->update(['is_indivisible' => $originalIsIndivisible]);
        $this->organisation->update(['settings' => $originalOrganisationSettings]);
    }
});

test('picking line locations only list the delivery note warehouse and keep the picked quantity (INI-292)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 4);
    $sameWarehouseIds      = $item->orgStock->locationOrgStocks()->pluck('id')->all();

    $otherWarehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, [
        'code' => 'W'.substr(uniqid(), -6),
        'name' => 'Other picking warehouse',
    ]);
    StoreLocationOrgStock::make()->action(
        orgStock: $item->orgStock,
        location: StoreLocation::make()->action($otherWarehouse, Location::factory()->definition()),
        modelData: ['quantity' => 50, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );

    $locations = collect(\App\Http\Resources\Dispatching\WaitingDeliveryNoteItemsGroupedByItemDeliveryNoteResource::make($item)->toArray(request())['locations']->resolve());
    expect($locations->pluck('id')->all())->toBe($sameWarehouseIds)
        ->and((float)$locations->first()['quantity_picked'])->toBe(4.0)
        ->and($locations->first())->not->toHaveKey('picking_id');

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $row = IndexDeliveryNoteItemsStateHandling::run($deliveryNote, ignoreParentPagination: true, deliveryNoteItemId: $item->id)->first();
    $stateHandlingLocations = collect(json_decode($row->location_org_stocks, true));
    expect($stateHandlingLocations->pluck('id')->all())->toBe($sameWarehouseIds)
        ->and($stateHandlingLocations->first()['pickings_data'])->toStartWith('4')->toEndWith(';');
});

test('changing the user of a picking session gives the notes being handled to the new picker and leaves the others, INI-291', function () {
    [$handlingNote]  = handlingDeliveryNoteWithPicking($this);
    [$blockedNote]   = handlingDeliveryNoteWithPicking($this);
    [$pickedNote]    = handlingDeliveryNoteWithPicking($this);
    $newPicker       = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    $notes = [$handlingNote, $blockedNote, $pickedNote];
    collect($notes)->each->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => collect($notes)->pluck('id')->all(),
        'user_id'        => $this->user->id,
    ]);
    collect($notes)->each->updateQuietly(['picker_user_id' => $this->user->id]);
    $handlingNote->updateQuietly(['state' => DeliveryNoteStateEnum::HANDLING]);
    $blockedNote->updateQuietly(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED]);
    $pickedNote->updateQuietly(['state' => DeliveryNoteStateEnum::PICKED]);

    UpdatePickingSession::make()->action($pickingSession, ['user_id' => $newPicker->id]);

    expect($handlingNote->refresh()->picker_user_id)->toBe($newPicker->id)
        ->and($blockedNote->refresh()->picker_user_id)->toBe($newPicker->id)
        ->and($pickedNote->refresh()->picker_user_id)->toBe($this->user->id);
});

test('a picking session that already started cannot be started again, nor have notes removed or added, INI-291', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);

    $pickingSession = StartPickPickingSession::run($pickingSession, []);
    $startAt        = (string)$pickingSession->refresh()->start_at;

    expect($pickingSession->state)->toBe(PickingSessionStateEnum::HANDLING);

    foreach ([PickingSessionStateEnum::HANDLING, PickingSessionStateEnum::PICKING_FINISHED] as $state) {
        $pickingSession->updateQuietly(['state' => $state]);

        expect(fn () => StartPickPickingSession::run($pickingSession->refresh(), []))->toThrow(\Illuminate\Validation\ValidationException::class)
            ->and(fn () => \App\Actions\Dispatching\PickingSession\RemoveDeliveryNotesFromPickingSession::make()->handle($pickingSession->refresh(), [$deliveryNote->id]))->toThrow(\Illuminate\Validation\ValidationException::class)
            ->and(fn () => \App\Actions\Dispatching\PickingSession\AddDeliveryNotesToPickingSession::make()->handle($pickingSession->refresh(), [$deliveryNote->id]))->toThrow(\Illuminate\Validation\ValidationException::class);

        $pickingSession->refresh();
        expect($pickingSession->state)->toBe($state)
            ->and((string)$pickingSession->start_at)->toBe($startAt)
            ->and($pickingSession->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$deliveryNote->id]);
    }
});

test('a delivery note refuses a picker that is not a user of the group, INI-291', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $unknownUserId  = \App\Models\SysAdmin\User::max('id') + 1000;

    expect(fn () => \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote::make()->action($deliveryNote, ['picker_user_id' => $unknownUserId]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote::make()->action($deliveryNote->refresh(), ['picker_user_id' => $this->user->id]);
    expect($deliveryNote->picker_user_id)->toBe($this->user->id);
});

test('a new picking session gets the same slug as trying every number, in a few lookups', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $slugTryingEveryNumber = function (string $reference): string {
        $pickingSession = new PickingSession(['reference' => $reference]);
        (new \App\Support\GenerateSlugWithIndexLookups())->onCreate($pickingSession, $pickingSession->getSlugOptions());

        return $pickingSession->slug;
    };
    $storeSession = fn (string $reference): PickingSession => $this->warehouse->pickingSessions()->create([
        'group_id'        => $this->warehouse->group_id,
        'organisation_id' => $this->warehouse->organisation_id,
        'user_id'         => $this->user->id,
        'reference'       => $reference,
        'state'           => PickingSessionStateEnum::IN_PROCESS,
        'type'            => \App\Enums\Dispatching\PickingSession\PickingSessionTypeEnum::DROPSHIPPING,
    ]);
    $slugLookups = function (\Closure $work): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        $lookups = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, 'from "picking_sessions" where "slug" = ?'))->count();
        DB::disableQueryLog();

        return $lookups;
    };

    DB::beginTransaction();
    try {
        PickingSession::query()->update(['slug' => DB::raw("'earlier-' || id")]);

        foreach (range(0, 39) as $existing) {
            $expected = $slugTryingEveryNumber("PSacme-$existing");

            expect($expected)->toBe($existing === 0 ? 'ps' : "ps-$existing")
                ->and($storeSession("PSacme-$existing")->slug)->toBe($expected);
        }

        $expected         = null;
        $lookupsOneByOne  = $slugLookups(function () use ($slugTryingEveryNumber, &$expected) {
            $expected = $slugTryingEveryNumber('PSacme-40');
        });
        $pickingSession   = null;
        $lookupsOnStoring = $slugLookups(function () use ($deliveryNote, &$pickingSession) {
            $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
                'delivery_notes' => [$deliveryNote->id],
                'user_id'        => $this->user->id,
            ]);
        });

        expect($pickingSession->reference)->toStartWith('PS')
            ->and($expected)->toBe('ps-40')
            ->and($pickingSession->slug)->toBe($expected)
            ->and($lookupsOneByOne)->toBe(41)
            ->and($lookupsOnStoring)->toBeGreaterThan(0)->toBeLessThan(15);

        foreach (['zulu', 'zulu-1', 'zulu-2', 'zulu-3'] as $slug) {
            expect($slugTryingEveryNumber('Zulu'))->toBe($slug)
                ->and($storeSession('Zulu')->slug)->toBe($slug);
        }

        PickingSession::where('slug', 'ps-5')->update(['slug' => 'moved-away']);
        $slugAfterGap = $storeSession('PSacme-41')->slug;

        expect(PickingSession::where('slug', $slugAfterGap)->count())->toBe(1)
            ->and($slugAfterGap)->toStartWith('ps-');
    } finally {
        DB::rollBack();
    }
});

test('the grouped picking session reads the pickings of all its delivery notes at once, with the same rows', function () {
    [$twoLocationsNote, $twoLocationsItem] = handlingDeliveryNoteWithPicking($this, 4);
    [$batchNote, $batchItem]               = handlingDeliveryNoteWithPicking($this, 6);
    [$unpickedNote, $unpickedItem]         = handlingDeliveryNoteWithPicking($this, 6);
    $notes = collect([$twoLocationsNote, $batchNote, $unpickedNote]);

    $secondLocation = StoreLocationOrgStock::make()->action(
        orgStock: $twoLocationsItem->orgStock,
        location: StoreLocation::make()->action($this->warehouse, Location::factory()->definition()),
        modelData: ['quantity' => 100, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );
    StorePicking::make()->action($twoLocationsItem->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $secondLocation->id,
        'quantity'              => 3,
    ]);

    $batchCode = \App\Actions\Dispatching\BatchCode\StoreBatchCode::make()->inOrganisation($this->organisation, [
        'code'         => 'B'.Str::random(8),
        'org_stock_id' => $batchItem->org_stock_id,
    ]);
    $batchItem->pickings()->first()->update(['batch_code_id' => $batchCode->id]);

    $itemWithoutPickings = StoreDeliveryNoteItem::make()->action($unpickedNote, [
        'delivery_note_id'  => $unpickedNote->id,
        'org_stock_id'      => makeOrgStock($this)->id,
        'transaction_id'    => $unpickedItem->transaction_id,
        'quantity_required' => 5,
    ]);

    $notes->each(fn (DeliveryNote $deliveryNote) => $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]));
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => $notes->pluck('id')->all(),
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = get(route('grp.org.warehouses.show.dispatching.picking_sessions.show', [
        $this->organisation->slug,
        $this->warehouse->slug,
        $pickingSession->slug,
        'tab' => 'grouped',
    ]))->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $rows  = collect($response->inertiaProps('grouped.data'))->keyBy('id');
    $items = $rows->flatMap(fn (array $row) => $row['items'])->keyBy('id');

    expect($rows->keys()->sort()->values()->all())->toBe($notes->pluck('id')->sort()->values()->all())
        ->and(collect($items[$twoLocationsItem->id]['pickings'])->pluck('location_id')->sort()->values()->all())->toBe($twoLocationsItem->pickings()->pluck('location_id')->sort()->values()->all())
        ->and($items[$twoLocationsItem->id]['pickings'])->toHaveCount(2)
        ->and($items[$batchItem->id]['pickings'][0]['batch_code'])->toBe($batchCode->code)
        ->and($items[$itemWithoutPickings->id]['pickings'])->toBe([])
        ->and($queries->filter(fn (string $query) => str_starts_with($query, 'select * from "pickings" where "pickings"."delivery_note_item_id" in'))->count())->toBe(1)
        ->and($queries->filter(fn (string $query) => str_starts_with($query, 'select * from "locations" where "locations"."id" in'))->count())->toBe(1)
        ->and($queries->filter(fn (string $query) => str_starts_with($query, 'select * from "batch_codes" where "batch_codes"."id" in'))->count())->toBe(1);

    foreach ($notes as $deliveryNote) {
        $itemsReadForThisNoteAlone = IndexDeliveryNoteItemsStateHandling::run($deliveryNote->refresh(), ignoreParentPagination: true);

        expect($itemsReadForThisNoteAlone->getCollection()->contains(fn (DeliveryNoteItem $item) => $item->relationLoaded('pickings')))->toBeFalse()
            ->and(json_encode($rows[$deliveryNote->id]['items']))->toBe(json_encode(DeliveryNoteItemsStateHandlingResource::collection($itemsReadForThisNoteAlone)->resolve()));
    }
});
