<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UndoWaitingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked;
use App\Actions\Dispatching\Packing\StorePacking;
use App\Actions\Dispatching\PickedBay\AttachDeliveryNoteToPickedBay;
use App\Actions\Dispatching\PickedBay\StorePickedBay;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\Picking\SendBackWaitingWarehouse;
use App\Actions\Dispatching\Picking\SetAsWaitingCrm;
use App\Actions\Dispatching\Picking\SetAsWaitingProduction;
use App\Actions\Dispatching\Picking\SetAsWaitingWarehouse;
use App\Actions\Dispatching\Picking\StoreNotPickPicking;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dispatching\WaitingItems\GetDispatchingWaitingBadgeData;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\PickingSession\PickingSessionStateEnum;
use App\Enums\Dispatching\Picking\PickingTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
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

test('change picking bay on delivery note', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $pickedBay = StorePickedBay::make()->handle($this->warehouse, ['code' => 'CPB'.Str::random(4)]);

    $dn = \App\Actions\Dispatching\PickedBay\ChangePickingBaysDeliveryNote::run($deliveryNote, ['picked_bay' => $pickedBay->id]);
    expect($dn)->toBeInstanceOf(DeliveryNote::class);
});

test('a delivery note waiting for the warehouse can be given a picked bay', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED]);
    $deliveryNote->deliveryNoteItems()->update(['quantity_waiting_warehouse' => 1]);
    $pickedBay = StorePickedBay::make()->handle($this->warehouse, ['code' => 'WPB'.Str::random(4)]);

    expect(ShowDeliveryNote::make()->getHandlingBlockedActions($deliveryNote))
        ->toBe([['type' => 'button', 'key' => 'trigger-set-as-picked-or-packed']]);

    \App\Actions\Dispatching\PickedBay\ChangePickingBaysDeliveryNote::run($deliveryNote, ['picked_bay' => $pickedBay->id]);
    \App\Actions\Dispatching\PickedBay\AttachDeliveryNoteToPickedBay::run($pickedBay, $deliveryNote);

    $deliveryNote->refresh();
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($pickedBay->refresh()->number_delivery_notes)->toBe(1)
        ->and($deliveryNote->pickedBays->pluck('id')->all())->toBe([$pickedBay->id])
        ->and($deliveryNote->sort_picked_bays)->toBe($pickedBay->code)
        ->and(ShowDeliveryNote::make()->getHandlingBlockedActions($deliveryNote))->toBe([]);
});

test('a delivery note leaves its picked bay when dispatched and can not be put in one once packing started (HELP-4200)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $pickedBay = StorePickedBay::make()->handle($this->warehouse, ['code' => 'DPB'.Str::random(4)]);

    AttachDeliveryNoteToPickedBay::run($pickedBay, $deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    expect($pickedBay->refresh()->number_delivery_notes)->toBe(0);

    expect(fn () => \App\Actions\Dispatching\PickedBay\ChangePickingBaysDeliveryNote::run($deliveryNote->refresh(), ['picked_bay' => $pickedBay->id]))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($pickedBay->refresh()->number_delivery_notes)->toBe(0);

    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    $shipper      = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());

    $pickedBay->deliveryNotes()->attach($deliveryNote->id, ['group_id' => $deliveryNote->group_id, 'organisation_id' => $deliveryNote->organisation_id]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($deliveryNote->pickedBays()->count())->toBe(0)
        ->and($pickedBay->refresh()->number_delivery_notes)->toBe(0);
});

test('releasing a blocked delivery note brings its order back to handling', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $order = $deliveryNote->orders->first();
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED, 'handling_blocked_at' => now()]);
    $order->update(['state' => OrderStateEnum::HANDLING_BLOCKED]);

    $transaction = $item->transaction;
    $product     = $transaction->model;
    $product->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 10]]);
    $transaction->update(['quantity_ordered' => 3, 'quantity_bonus' => 0]);

    $syncer = new class () {
        use \App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteQuantitySync;

        /** Releasing a blocked note dispatches the handling hydrators, which OrgAction delays. */
        public int $hydratorsDelay = 0;

        public function sync($deliveryNote, $transaction, $orgStocks): void
        {
            $this->syncDeliveryNote($deliveryNote, $transaction, $orgStocks, null);
        }
    };

    $syncer->sync($deliveryNote, $transaction->refresh(), $product->fresh()->orgStocks->keyBy('id'));

    /** The warehouse must never be picking a note whose order still reads as held. */
    expect($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($order->fresh()->state)->toBe(OrderStateEnum::HANDLING);
});

test('a line lowered by the marketplace keeps no more waiting than is left to pick, and a note with nothing left is released', function () {
    $syncer = new class () {
        use \App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteQuantitySync;

        public int $hydratorsDelay = 0;

        public function sync($deliveryNote, $transaction, $orgStocks): void
        {
            $this->syncDeliveryNote($deliveryNote, $transaction, $orgStocks, null);
        }
    };
    $lowerTo = function (float $quantity) use ($syncer): array {
        [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
        SetAsWaitingCrm::make()->action($item, $this->user, ['quantity' => 1]);

        $transaction = $item->transaction;
        $product     = $transaction->model;
        $product->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 1]]);
        $transaction->update(['quantity_ordered' => $quantity, 'quantity_bonus' => 0]);
        $syncer->sync($deliveryNote->refresh(), $transaction->refresh(), $product->fresh()->orgStocks->keyBy('id'));

        return [$deliveryNote->refresh(), $item->refresh()];
    };

    [, $item] = $lowerTo(8);
    expect((float)$item->quantity_waiting_warehouse)->toBe(1.0)
        ->and((float)$item->quantity_waiting_crm)->toBe(1.0);

    [$deliveryNote, $item] = $lowerTo(6);
    expect((float)$item->quantity_waiting_warehouse)->toBe(0.0)
        ->and((float)$item->quantity_waiting_crm)->toBe(0.0)
        ->and($item->is_handled)->toBeTrue()
        ->and($deliveryNote->fresh()->number_items_waiting_crm)->toBe(0)
        ->and($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('a waiting delivery note steps back to picking with its items waiting for the warehouse given back to the picker', function () {
    [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $order                 = $deliveryNote->orders->first();

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::HANDLING_BLOCKED);

    $deliveryNote = UndoWaitingDeliveryNote::make()->action($deliveryNote);
    $item->refresh();

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($deliveryNote->handling_blocked_at)->toBeNull()
        ->and($deliveryNote->picker_user_id)->toBe($this->user->id)
        ->and($deliveryNote->number_items_waiting_warehouse)->toBe(0)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::HANDLING)
        ->and($item->state)->toBe(DeliveryNoteItemStateEnum::HANDLING)
        ->and((float)$item->quantity_waiting_warehouse)->toBe(0.0)
        ->and((float)$item->quantity_picked)->toBe(6.0)
        ->and($item->is_handled)->toBeFalse()
        ->and($deliveryNote->deliveryNoteItems()->where('state', DeliveryNoteItemStateEnum::CANCELLED)->count())
        ->toBe($deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->count());

    StorePicking::make()->action($item, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 4,
    ]);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::PICKED);
});

test('stepping a waiting delivery note back to picking leaves the items waiting for customer services with them', function () {
    [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);

    SetAsWaitingCrm::make()->action($item, $this->user, ['quantity' => 1]);
    $item->refresh();
    expect((float)$item->quantity_waiting_warehouse)->toBe(3.0)
        ->and((float)$item->quantity_waiting_crm)->toBe(1.0);

    UndoWaitingDeliveryNote::make()->action($deliveryNote->refresh());
    $item->refresh();

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and((float)$item->quantity_waiting_warehouse)->toBe(0.0)
        ->and((float)$item->quantity_waiting_crm)->toBe(1.0)
        ->and($item->state)->toBe(DeliveryNoteItemStateEnum::HANDLING_BLOCKED);

    StorePicking::make()->action($item, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 3,
    ]);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);
});

test('a waiting delivery note with only items waiting for customer services is not stepped back to picking', function () {
    [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);

    SetAsWaitingCrm::make()->action($item, $this->user, ['quantity' => 4]);
    $item->refresh();
    expect((float)$item->quantity_waiting_warehouse)->toBe(0.0)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    expect(fn () => UndoWaitingDeliveryNote::make()->action($deliveryNote))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and((float)$item->refresh()->quantity_waiting_crm)->toBe(4.0);
});

test('restockers move a waiting item to waiting for production and back, and passing it to customer services clears it', function () {
    [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $state = DeliveryNoteStateEnum::HANDLING_BLOCKED;
    $user  = $this->adminGuest->getUser();

    $listed = fn (string $waitingType) => \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingDeliveryNoteItemsItemized::make()
        ->handle($this->warehouse, $waitingType, $state)->getCollection()->pluck('id')->contains($item->id);

    $waitingBefore    = GetDispatchingWaitingBadgeData::make()->totalCount($user);
    $productionBefore = GetDispatchingWaitingBadgeData::make()->productionTotalCount($user);
    expect($listed('warehouse'))->toBeTrue()->and($listed('production'))->toBeFalse();

    $backlogCounts = fn () => \App\Models\Dispatching\DeliveryNoteItem::waitingCounts(
        $this->warehouse->deliveryNotes()
            ->join('delivery_note_items', 'delivery_notes.id', '=', 'delivery_note_items.delivery_note_id')
            ->where('delivery_note_items.has_waiting_warehouse', true)
            ->where('delivery_notes.state', $state)
    );
    $backlogBefore = $backlogCounts();

    $item->orgStock->update(['is_made_in_house' => false]);
    $this->post(route('grp.models.delivery_note_item.set_as_waiting_production', $item->id), ['waiting_production' => true])->assertStatus(422);
    expect($item->refresh()->waiting_production_at)->toBeNull();

    $item->orgStock->update(['is_made_in_house' => true]);
    $this->from(route('grp.org.warehouses.show.dispatching.waiting_items', [$this->organisation->slug, $this->warehouse->slug]))
        ->post(route('grp.models.delivery_note_item.set_as_waiting_production', $item->id), ['waiting_production' => true])
        ->assertRedirect(route('grp.org.warehouses.show.dispatching.waiting_items', [$this->organisation->slug, $this->warehouse->slug]));

    expect($item->refresh()->waiting_production_at)->not->toBeNull()
        ->and((float)$item->quantity_waiting_warehouse)->toBe(4.0)
        ->and($backlogCounts()['count'])->toBe($backlogBefore['count'] - 1)
        ->and($backlogCounts()['production'])->toBe($backlogBefore['production'] + 1)
        ->and($listed('warehouse'))->toBeFalse()
        ->and($listed('production'))->toBeTrue()
        ->and(GetDispatchingWaitingBadgeData::make()->totalCount($user))->toBe($waitingBefore - 1)
        ->and(GetDispatchingWaitingBadgeData::make()->productionTotalCount($user))->toBe($productionBefore + 1);

    get(route('grp.org.warehouses.show.dispatching.waiting_items', [$this->organisation->slug, $this->warehouse->slug, 'tab' => 'waiting_production']))->assertOk();

    SetAsWaitingProduction::make()->action($item, $this->user, ['waiting_production' => false]);
    expect($item->refresh()->waiting_production_at)->toBeNull()
        ->and($listed('warehouse'))->toBeTrue();

    SetAsWaitingProduction::make()->action($item, $this->user, ['waiting_production' => true]);
    SetAsWaitingCrm::make()->action($item->refresh(), $this->user, ['quantity' => 1]);
    expect($item->refresh()->waiting_production_at)->not->toBeNull();
    SendBackWaitingWarehouse::make()->action($item, $this->user, []);
    expect($item->refresh()->waiting_production_at)->toBeNull();

    SetAsWaitingProduction::make()->action($item, $this->user, ['waiting_production' => true]);
    SetAsWaitingCrm::make()->action($item->refresh(), $this->user, ['quantity' => 4]);
    expect($item->refresh()->waiting_production_at)->toBeNull();

    expect(fn () => SetAsWaitingProduction::make()->action($item, $this->user, ['waiting_production' => true]))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('only a waiting delivery note can be stepped back to picking', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this, 6);

    expect(fn () => UndoWaitingDeliveryNote::make()->action($deliveryNote))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);
});

test('stepping a waiting delivery note back to picking puts its picking session back to picking', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->update(['state' => DeliveryNoteItemStateEnum::CANCELLED]);

    SetAsWaitingWarehouse::make()->action($item->refresh(), $this->user, ['quantity' => 4]);
    $pickingSession->update(['state' => PickingSessionStateEnum::HANDLING_BLOCKED]);
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    UndoWaitingDeliveryNote::make()->action($deliveryNote);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($item->refresh()->state)->toBe(DeliveryNoteItemStateEnum::HANDLING)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::HANDLING);

    StorePicking::make()->action($item, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 4,
    ]);

    expect($item->refresh()->state)->toBe(DeliveryNoteItemStateEnum::PICKED)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('a waiting page left open after the delivery note stepped back to picking does not put the items back to waiting', function () {
    [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $itemOnWaitingPage     = $item->replicate();
    $itemOnWaitingPage->id = $item->id;
    $itemOnWaitingPage->exists = true;

    UndoWaitingDeliveryNote::make()->action($deliveryNote);

    expect(fn () => \App\Actions\Dispatching\Picking\UpsertPickingFromWaitingWarehouse::make()->handle($itemOnWaitingPage, $this->user, [
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 2,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(fn () => \App\Actions\Dispatching\Picking\PickAllItemFromWaitingWarehouse::make()->handle($itemOnWaitingPage, $this->user, [
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(\App\Actions\Dispatching\Picking\StoreNotPickPickingFromWaitingWarehouse::make()->handle($itemOnWaitingPage, $this->user, ['quantity' => 2]))->toBeNull();

    $item->refresh();
    expect((float)$item->quantity_waiting_warehouse)->toBe(0.0)
        ->and((float)$item->quantity_picked)->toBe(6.0)
        ->and((float)$item->quantity_not_picked)->toBe(0.0)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);
});

test('a delivery note stepped back to picking can be picked while another note of its picking session is still waiting', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item]           = handlingDeliveryNoteWithPicking($this, 6);
    [$otherDeliveryNote, $otherItem] = handlingDeliveryNoteWithPicking($this, 6);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $otherDeliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id, $otherDeliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->update(['state' => DeliveryNoteItemStateEnum::CANCELLED]);
    $otherDeliveryNote->deliveryNoteItems()->whereKeyNot($otherItem->id)->update(['state' => DeliveryNoteItemStateEnum::CANCELLED]);

    SetAsWaitingWarehouse::make()->action($item->refresh(), $this->user, ['quantity' => 4]);
    SetAsWaitingWarehouse::make()->action($otherItem->refresh(), $this->user, ['quantity' => 4]);
    $pickingSession->update(['state' => PickingSessionStateEnum::HANDLING_BLOCKED]);

    UndoWaitingDeliveryNote::make()->action($deliveryNote->refresh());

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($otherDeliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::HANDLING);

    StorePicking::make()->action($item->refresh(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
        'quantity'              => 4,
    ]);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::HANDLING_BLOCKED);
});

test('only a dispatch supervisor can step a waiting delivery note back to picking', function () {
    [$deliveryNote] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);

    $user = $this->adminGuest->getUser();
    setPermissionsTeamId($user->group_id);
    $originalRoles = $user->roles->pluck('name')->toArray();

    $actAs = function (string $role) use ($user) {
        setPermissionsTeamId($user->group_id);
        $user->syncRoles([RolesEnum::getRoleName($role, $this->warehouse)]);
        Cache::tags('auth-user:'.$user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        actingAs($user->refresh());
    };

    $actAs('dispatch-clerk');
    patch(route('grp.models.delivery_note.state.undo_waiting', $deliveryNote->id))->assertForbidden();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    $actAs('dispatch-supervisor');
    patch(route('grp.models.delivery_note.state.undo_waiting', $deliveryNote->id))->assertSessionHasNoErrors();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);

    setPermissionsTeamId($user->group_id);
    $user->syncRoles($originalRoles);
    Cache::tags('auth-user:'.$user->id)->flush();
    actingAs($user->refresh());
});

test('picking waiting warehouse and crm flow', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    // The helper picks all 10 of 10; waiting only applies to unpicked quantity, so free some up.
    $item->update(['quantity_picked' => 6]);

    $waiting = \App\Actions\Dispatching\Picking\SetAsWaitingWarehouse::make()->action($item->refresh(), $this->user, ['quantity' => 2]);
    expect($waiting->has_waiting_warehouse)->toBeTrue()
        ->and(intval($waiting->quantity_waiting_warehouse))->toBe(2);

    \App\Actions\Dispatching\Picking\StoreNotPickPickingFromWaitingWarehouse::run($item->refresh(), $this->user, ['quantity' => 1]);

    expect($item->refresh()->getRawOriginal('waiting_warehouse_cleared_at'))->toBeNull();

    $item->update(['locked_at' => null]);
    \App\Actions\Dispatching\Picking\StoreNotPickPickingFromWaitingWarehouse::run($item->refresh(), $this->user, ['quantity' => 1]);
    expect($item->refresh()->getRawOriginal('waiting_warehouse_cleared_at'))->not->toBeNull();

    $item->update(['quantity_waiting_warehouse' => 2, 'waiting_warehouse_cleared_at' => null, 'locked_at' => null]);
    \App\Actions\Dispatching\Picking\PickAllItemFromWaitingWarehouse::run($item->refresh(), $this->user, [
        'quantity'              => 1,
        'location_org_stock_id' => $item->orgStock->locationOrgStocks()->first()->id,
    ]);
    expect($item->refresh()->getRawOriginal('waiting_warehouse_cleared_at'))->not->toBeNull();

    $item->update(['quantity_waiting_warehouse' => 2, 'locked_at' => null]);
    $undone = \App\Actions\Dispatching\Picking\UndoSetAsWaitingWarehouse::run($item->refresh());
    expect($undone->has_waiting_warehouse)->toBeFalse();

    // Waiting is only possible for what is not yet in the tote, so free some quantity up first.
    $item->update(['quantity_picked' => 5, 'quantity_waiting_crm' => 0]);
    $crm = \App\Actions\Dispatching\Picking\SetAsWaitingCrm::make()->action($item->refresh(), $this->user, ['quantity' => 2]);
    expect($crm->has_waiting_crm)->toBeTrue()
        ->and(intval($crm->quantity_waiting_crm))->toBe(2);

    \App\Actions\Dispatching\Picking\StoreNotPickPickingFromWaitingCrm::run($item->refresh(), $this->user, ['quantity' => 1]);

    $item->update(['quantity_waiting_crm' => 2]);
    $sentBack = \App\Actions\Dispatching\Picking\SendBackWaitingWarehouse::make()->action($item->refresh(), $this->user, []);
    expect($sentBack->has_waiting_crm)->toBeFalse()
        ->and($sentBack->waiting_warehouse_released_at)->not->toBeNull();

    $sentBack->update(['quantity_picked' => 5, 'quantity_waiting_crm' => 0, 'quantity_waiting_warehouse' => 2, 'locked_at' => null]);
    $partlyHeld = \App\Actions\Dispatching\Picking\SetAsWaitingCrm::make()->action($sentBack->refresh(), $this->user, ['quantity' => 1]);
    expect((float)$partlyHeld->quantity_waiting_warehouse)->toBe(1.0)
        ->and($partlyHeld->waiting_warehouse_released_at)->not->toBeNull();

    $sentBack->update(['quantity_picked' => 5, 'quantity_waiting_crm' => 0, 'quantity_waiting_warehouse' => 0, 'locked_at' => null]);
    $heldAgain = \App\Actions\Dispatching\Picking\SetAsWaitingCrm::make()->action($sentBack->refresh(), $this->user, ['quantity' => 1]);
    expect($heldAgain->waiting_warehouse_released_at)->toBeNull();
});

test('delete picking on blocked line partly waiting with crm does not abort', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    /** The Faire resync shape: the pick in the tote plus what CRM holds covers the line. */
    $item->update([
        'state'                => DeliveryNoteItemStateEnum::HANDLING_BLOCKED,
        'quantity_required'    => 13,
        'quantity_waiting_crm' => 3,
    ]);

    $picking = $item->pickings()->first();
    \App\Actions\Dispatching\Picking\DeletePicking::make()->action($picking, $this->user);

    $item->refresh();
    expect($item->pickings()->count())->toBe(0)
        ->and((float)$item->quantity_picked)->toBe(0.0)
        ->and((float)$item->quantity_waiting_warehouse)->toBe(10.0);
});

test('picking upsert from waiting warehouse', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item, $los] = handlingItemWithLocation($this);
    // Helper already picked 10 of 10, so give the waiting quantity real headroom.
    $item->update(['quantity_required' => 15, 'quantity_waiting_warehouse' => 3, 'locked_at' => null]);

    \App\Actions\Dispatching\Picking\UpsertPickingFromWaitingWarehouse::run($item->refresh(), $this->user, ['quantity' => 1, 'location_org_stock_id' => $los->id]);
    expect($item->refresh()->pickings()->exists())->toBeTrue();
});

test('replenishing a waiting line asks to confirm the picked bay of its delivery note', function () {
    [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $pickedBay             = StorePickedBay::make()->handle($this->warehouse, ['code' => 'BAY'.Str::random(4)]);
    AttachDeliveryNoteToPickedBay::make()->handle($pickedBay, $deliveryNote);
    $locationOrgStock = $item->orgStock->locationOrgStocks()->where('quantity', '>=', 4)->first();

    expect(\App\Actions\Dispatching\Picking\PickAllItemFromWaitingWarehouse::pickedBayPrompt($item))->toBeNull();

    $item->update(['locked_at' => null]);
    actingAs($this->user);
    post(route('grp.models.delivery_note_item.picking_all_from_waiting_warehouse.store', $item->id), [
        'location_org_stock_id' => $locationOrgStock->id,
    ])->assertRedirect()->assertSessionHas('inertia.flash_data.picked_bay_prompt', [
        'delivery_note'  => [
            'id'        => $deliveryNote->id,
            'slug'      => $deliveryNote->slug,
            'reference' => $deliveryNote->reference,
            'is_ready'  => true,
        ],
        'org_stock_code' => $item->orgStock->code,
        'picked_bays'    => [['id' => $pickedBay->id, 'code' => $pickedBay->code]],
    ]);

    expect((float)$item->refresh()->quantity_waiting_warehouse)->toBe(0.0)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('typing a waiting quantity asks for the picked bay only once nothing is left waiting', function () {
    [$deliveryNote, $item] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $locationOrgStock      = $item->orgStock->locationOrgStocks()->where('quantity', '>=', 4)->first();
    $item->update(['locked_at' => null]);
    actingAs($this->user);

    post(route('grp.models.delivery_note_item.picking.upsert_from_waiting_warehouse', $item->id), [
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => 1,
    ])->assertRedirect()->assertSessionMissing('inertia.flash_data.picked_bay_prompt');

    $picking = $item->refresh()->pickings()->latest('id')->first();

    post(route('grp.models.delivery_note_item.picking.upsert_from_waiting_warehouse', $item->id), [
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => 4,
        'picking_id'            => $picking->id,
    ])->assertRedirect()->assertSessionHas('inertia.flash_data.picked_bay_prompt.picked_bays', []);

    expect((float)$item->refresh()->quantity_waiting_warehouse)->toBe(0.0);
});

test('the picked bays list gives each bay its code and searches by it, HELP-4229', function () {
    $pickedBay      = StorePickedBay::make()->handle($this->warehouse, ['code' => 'zona_'.Str::random(4)]);
    $otherPickedBay = StorePickedBay::make()->handle($this->warehouse, ['code' => 'other_'.Str::random(4)]);
    actingAs($this->user);

    getJson(route('grp.json.picked_bays.list', $this->warehouse))
        ->assertOk()
        ->assertJsonFragment(['id' => $pickedBay->id, 'code' => $pickedBay->code]);

    getJson(route('grp.json.picked_bays.list', [$this->warehouse, 'filter[global]' => $pickedBay->code]))
        ->assertOk()
        ->assertJsonFragment(['code' => $pickedBay->code])
        ->assertJsonMissing(['code' => $otherPickedBay->code]);
});

test('lowering a pick from the waiting warehouse panel puts the difference back on the shelf', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 6);
    $picking          = $item->pickings()->where('type', PickingTypeEnum::PICK)->first();
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('location_id', $picking->location_id)->where('org_stock_id', $picking->org_stock_id)->first();

    expect((float)$locationOrgStock->quantity)->toBe(94.0);

    $item->update(['state' => DeliveryNoteItemStateEnum::HANDLING_BLOCKED, 'quantity_waiting_warehouse' => 4, 'locked_at' => null]);

    \App\Actions\Dispatching\Picking\UpsertPickingFromWaitingWarehouse::run($item->refresh(), $this->user, [
        'quantity'              => 2,
        'location_org_stock_id' => $locationOrgStock->id,
        'picking_id'            => $picking->id,
    ]);

    $locationOrgStock->refresh();
    expect((float)$picking->refresh()->quantity)->toBe(2.0)
        ->and((float)$picking->orgStockMovement->quantity)->toBe(-2.0)
        ->and((float)$locationOrgStock->quantity)->toBe(98.0);
});

test('waiting quantities never exceed what is still unpicked', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    // 10 required, 4 already in the tote: only 6 can wait, however much the caller asks for.
    $item->update(['quantity_picked' => 4, 'quantity_waiting_crm' => 0, 'quantity_waiting_warehouse' => 0]);

    $crm = \App\Actions\Dispatching\Picking\SetAsWaitingCrm::make()->action($item->refresh(), $this->user, ['quantity' => 10]);

    expect(floatval($crm->quantity_waiting_crm))->toBe(6.0)
        ->and(floatval($crm->quantity_waiting_warehouse))->toBeGreaterThanOrEqual(0.0);

    // Everything is now picked or with CRM: nothing left to park anywhere.
    expect(fn () => \App\Actions\Dispatching\Picking\SetAsWaitingWarehouse::make()->action($item->refresh(), $this->user, ['quantity' => 5]))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('lines waiting for customer service show the order CRM note and the warehouse note', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $item->update(['quantity_picked' => 0, 'quantity_waiting_crm' => 1]);
    $deliveryNote->update(['number_items_waiting_crm' => 1, 'private_warehouse_note' => 'shelf empty']);
    $deliveryNote->orders()->first()->update(['internal_notes' => '30/9 emailed re oos']);

    $rows = get(route('grp.org.shops.show.ordering.backlog.waiting_items', [$this->organisation->slug, $deliveryNote->shop->slug, 'radioFilter' => 'with_warehouse']))
        ->assertOk()
        ->viewData('page')['props']['waiting_crm_items']['data'];

    $row = collect($rows)->firstWhere('delivery_note_id', $deliveryNote->id);

    expect($row['delivery_note_internal_notes'])->toBe('30/9 emailed re oos')
        ->and($row['delivery_note_private_warehouse_note'])->toBe('shelf empty');
});

test('lines waiting for customer service flag other items still waiting in the warehouse or not picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $item->update(['quantity_picked' => 0, 'quantity_waiting_crm' => 1, 'quantity_not_picked' => 1]);
    $deliveryNote->update(['number_items_waiting_crm' => 1, 'number_items_waiting_warehouse' => 2]);

    $rows = get(route('grp.org.shops.show.ordering.backlog.waiting_items', [$this->organisation->slug, $deliveryNote->shop->slug, 'radioFilter' => 'with_warehouse']))
        ->assertOk()
        ->viewData('page')['props']['waiting_crm_items']['data'];

    $row = collect($rows)->firstWhere('delivery_note_id', $deliveryNote->id);

    expect($row['delivery_note_number_items_waiting_warehouse'])->toBe(2)
        ->and($row['delivery_note_number_items_not_picked'])->toBe($deliveryNote->deliveryNoteItems()->where('quantity_not_picked', '>', 0)->count())
        ->and($row['delivery_note_number_items_not_picked'])->toBeGreaterThanOrEqual(1);
});

test('waiting items for customer service show since when each delivery note waits, oldest first', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $item->update(['quantity_picked' => 0, 'quantity_waiting_crm' => 1]);
    $deliveryNote->update(['number_items_waiting_crm' => 1, 'handling_blocked_at' => now()->subDays(3)]);

    $newerNote = $deliveryNote->replicate(['slug', 'reference']);
    $newerNote->slug = $deliveryNote->slug.'-newer';
    $newerNote->reference = $deliveryNote->reference.'-newer';
    $newerNote->handling_blocked_at = now()->subDay();
    $newerNote->save();

    $rows = function (array $extra = []) use ($deliveryNote, $newerNote) {
        return collect(get(route('grp.org.shops.show.ordering.backlog.waiting_items', array_merge([$this->organisation->slug, $deliveryNote->shop->slug, 'radioFilter' => 'with_warehouse'], $extra)))
            ->assertOk()
            ->viewData('page')['props']['waiting_crm_items']['data'])
            ->whereIn('delivery_note_id', [$deliveryNote->id, $newerNote->id])
            ->values();
    };

    $oldestFirst = $rows();
    expect($oldestFirst->pluck('delivery_note_id')->all())->toBe([$deliveryNote->id, $newerNote->id])
        ->and($oldestFirst[0]['waiting_since'])->toBe(\Illuminate\Support\Carbon::parse($deliveryNote->refresh()->handling_blocked_at)->toIso8601String());

    expect($rows(['sort' => '-waiting_since'])->pluck('delivery_note_id')->all())->toBe([$newerNote->id, $deliveryNote->id]);
});

test('warehouse waiting lists show since when each delivery note waits: grouped by note oldest first, itemized keeps the picking walk unless sorted by it', function () {
    $blockedNote = function (int $daysWaiting) {
        [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
        $item->update(['quantity_picked' => 0, 'quantity_waiting_crm' => 1, 'quantity_waiting_warehouse' => 0]);
        $deliveryNote->update([
            'state'                    => DeliveryNoteStateEnum::HANDLING_BLOCKED,
            'number_items_waiting_crm' => 1,
            'handling_blocked_at'      => now()->subDays($daysWaiting),
        ]);

        return $deliveryNote;
    };

    $olderNote = $blockedNote(3);
    $newerNote = $blockedNote(1);
    $ours      = [$olderNote->id, $newerNote->id];

    $tabRows = function (string $tab, array $extra = []) use ($ours) {
        return collect(get(route('grp.org.warehouses.show.dispatching.waiting_crm_items', array_merge([$this->organisation->slug, $this->warehouse->slug, 'tab' => $tab], $extra)))
            ->assertOk()
            ->viewData('page')['props'][$tab]['data'])
            ->whereIn('delivery_note_id', $ours)
            ->values();
    };

    $grouped = $tabRows('grouped_by_delivery_note');
    expect($grouped->pluck('delivery_note_id')->all())->toBe([$olderNote->id, $newerNote->id])
        ->and($grouped[0]['waiting_since'])->toBe(\Illuminate\Support\Carbon::parse($olderNote->refresh()->handling_blocked_at)->toIso8601String())
        ->and($tabRows('grouped_by_delivery_note', ['grouped_by_delivery_note_sort' => '-waiting_since'])->pluck('delivery_note_id')->all())->toBe([$newerNote->id, $olderNote->id]);

    $itemized = $tabRows('itemized', ['itemized_sort' => 'waiting_since']);
    expect($itemized->pluck('delivery_note_id')->all())->toBe([$olderNote->id, $newerNote->id])
        ->and($itemized[1]['waiting_since'])->toBe(\Illuminate\Support\Carbon::parse($newerNote->refresh()->handling_blocked_at)->toIso8601String())
        ->and($tabRows('itemized', ['itemized_sort' => '-waiting_since'])->pluck('delivery_note_id')->all())->toBe([$newerNote->id, $olderNote->id]);
});

test('pending orders waiting items list only orders the warehouse has finished by default, the rest under still with warehouse', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $item->update(['quantity_picked' => 0, 'quantity_waiting_crm' => 1]);

    $waitingDeliveryNoteIds = function (?string $radio) use ($deliveryNote) {
        $parameters = [$this->organisation->slug, $deliveryNote->shop->slug];
        if ($radio) {
            $parameters['radioFilter'] = $radio;
        }

        return collect(get(route('grp.org.shops.show.ordering.backlog.waiting_items', $parameters))
            ->assertOk()
            ->viewData('page')['props']['waiting_crm_items']['data'])->pluck('delivery_note_id');
    };

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING, 'number_items_waiting_crm' => 1, 'number_items_waiting_warehouse' => 0]);
    expect($waitingDeliveryNoteIds(null))->not->toContain($deliveryNote->id)
        ->and($waitingDeliveryNoteIds('with_warehouse'))->toContain($deliveryNote->id);

    $item->update(['quantity_waiting_warehouse' => 1, 'waiting_warehouse_released_at' => null]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED, 'number_items_waiting_warehouse' => 1]);
    expect($waitingDeliveryNoteIds(null))->not->toContain($deliveryNote->id)
        ->and($waitingDeliveryNoteIds('with_warehouse'))->toContain($deliveryNote->id);

    $item->update(['waiting_warehouse_released_at' => now()]);
    expect($waitingDeliveryNoteIds(null))->toContain($deliveryNote->id)
        ->and($waitingDeliveryNoteIds('with_warehouse'))->not->toContain($deliveryNote->id);

    $item->update(['quantity_waiting_warehouse' => 0, 'waiting_warehouse_released_at' => null]);
    $deliveryNote->update(['number_items_waiting_warehouse' => 0]);
    expect($waitingDeliveryNoteIds(null))->toContain($deliveryNote->id)
        ->and($waitingDeliveryNoteIds('ready'))->toContain($deliveryNote->id)
        ->and($waitingDeliveryNoteIds('with_warehouse'))->not->toContain($deliveryNote->id);
});

test('lines waiting for customer service carry the product order line net and tax inclusive amounts', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $item->update(['quantity_picked' => 0, 'quantity_waiting_crm' => 1]);
    $deliveryNote->update(['number_items_waiting_crm' => 1]);
    $transaction = $item->transaction;
    $transaction->update(['net_amount' => 10]);

    $rows = get(route('grp.org.shops.show.ordering.backlog.waiting_items', [$this->organisation->slug, $deliveryNote->shop->slug, 'radioFilter' => 'with_warehouse']))
        ->assertOk()
        ->viewData('page')['props']['waiting_crm_items']['data'];

    $line = collect($rows)->pluck('items')->flatten(1)->firstWhere('id', $item->id);

    $rate = (float) ($transaction->taxCategory?->rate ?? 0);

    expect((float) $line['net_amount'])->toBe(10.0)
        ->and((float) $line['net_amount_with_tax'])->toBe(round(10 * (1 + $rate), 2))
        ->and($line['product_code'])->toBe($transaction->historicAsset->code)
        ->and($line['number_skos_in_product'])->toBeGreaterThanOrEqual(1);

    if ((int) $line['number_skos_in_product'] === 1) {
        $waitingNet = round(10 / (float) $item->quantity_required, 2);
        expect((float) $line['waiting_net_amount'])->toBe($waitingNet)
            ->and((float) $line['waiting_net_amount_with_tax'])->toBe(round($waitingNet * (1 + $rate), 2));
    }
});

test('picking from waiting keeps the line at its discounted price', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item, $los] = handlingItemWithLocation($this);
    $item->update(['quantity_required' => 15, 'quantity_waiting_warehouse' => 3, 'locked_at' => null]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::PICKED]);

    $item = $item->refresh();
    $item->load('transaction');

    /** The row is discounted, but the model in hand still holds the factor of 1 a concurrent
     * discount recalculation wiped it to - the shape that billed GB584541 an extra 60p. */
    \Illuminate\Support\Facades\DB::table('transactions')
        ->where('id', $item->transaction->id)
        ->update(['current_discount_factor' => 0.9]);
    $item->transaction->current_discount_factor = 1;

    \App\Actions\Dispatching\Picking\UpsertPickingFromWaitingWarehouse::run($item, $this->user, [
        'quantity'              => 1,
        'location_org_stock_id' => $los->id,
    ]);

    $transaction = $item->transaction->refresh();

    /** Priced the way CalculateOrderDiscounts prices: the discount taken off the gross. */
    expect((float)$transaction->net_amount)
        ->toBe(round((float)$transaction->gross_amount - round((float)$transaction->gross_amount * 0.1, 2), 2));
});

test('a blocked delivery note is released once its dirty line is re-picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    $item->update(['is_dirty' => true, 'is_handled' => false, 'quantity_required' => (float)$item->quantity_picked + 1]);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    $locationOrgStock = $item->orgStock->locationOrgStocks()->first();
    StorePicking::make()->action($item->refresh(), $this->user, [
        'quantity'              => 1,
        'location_org_stock_id' => $locationOrgStock->id,
        'picker_user_id'        => $this->user->id,
    ]);

    expect($item->fresh()->is_dirty)->toBeFalse()
        ->and($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('editing the existing pick to cover a raised quantity clears the dirty flag', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    /** Faire raises the quantity under the picker, who covers it by editing the pick already there. */
    $item->update(['is_dirty' => true, 'quantity_required' => 15]);
    \App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked::run($item->refresh());
    expect($item->fresh()->is_dirty)->toBeTrue();

    $picking = $item->pickings()->where('type', PickingTypeEnum::PICK)->first();
    \App\Actions\Dispatching\Picking\UpdatePicking::run($picking, ['quantity' => 15], $this->user);

    expect((float)$item->fresh()->quantity_picked)->toEqual(15.0)
        ->and($item->fresh()->is_dirty)->toBeFalse();

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('a quantity lowered to what is already picked does not leave the note blocked', function () {
    /*
     * mxdpk8yece: Faire lowered a line from 8 to 7 when 7 was already in the tote. The line went
     * dirty with nothing left for anyone to do, and because the quantity only went down the
     * walk-back never releases a blocked note, so it re-blocked on every attempt to finish.
     */
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    $item->update(['quantity_required' => 15, 'is_dirty' => true, 'is_handled' => false]);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    $transaction = $item->transaction;
    $product     = $transaction->model;
    $product->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 10]]);
    $transaction->update(['quantity_ordered' => 1, 'quantity_bonus' => 0]);

    $syncer = new class () {
        use \App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteQuantitySync;

        public int $hydratorsDelay = 0;

        public function sync($deliveryNote, $transaction, $orgStocks): void
        {
            $this->syncDeliveryNote($deliveryNote, $transaction, $orgStocks, null);
        }
    };

    $syncer->sync($deliveryNote, $transaction->refresh(), $product->fresh()->orgStocks->keyBy('id'));

    expect((float)$item->fresh()->quantity_required)->toEqual(10.0)
        ->and($item->fresh()->is_dirty)->toBeFalse()
        ->and($deliveryNote->fresh()->state)->not->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);
});

test('a dirty line with no work left on it does not strand the delivery note', function () {
    /*
     * DES016959: the picker recorded the line as not picked, the shop then took the quantity to
     * zero, and the line was left flagged dirty with nothing anybody could ever pick against it.
     * No pick, edit or sync was going to run again to take the flag off, so the note kept the
     * warehouse out with no button to press and no reason given.
     */
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    StoreNotPickPicking::run($item->refresh(), $this->user, ['quantity' => 10]);
    $item->update(['quantity_required' => 0, 'quantity_picked' => 0, 'is_dirty' => true, 'is_handled' => true]);

    expect(\App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::isBlocked($deliveryNote))->toBeFalse();

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('raising the required quantity through UpdateDeliveryNoteItem re-derives is_handled', function () {
    /** The composition syncs change the quantity this way; the line must not keep describing the old one. */
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    expect($item->is_handled)->toBeTrue();

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItem::make()->action($item, ['quantity_required' => 15], strict: false);

    expect($item->fresh()->is_handled)->toBeFalse();
});

test('packing cannot start while a line blocks the delivery note', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);
    $item->update(['quantity_waiting_warehouse' => 2]);

    expect($item->fresh()->has_waiting_warehouse)->toBeTrue()
        ->and(fn () => \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('a delivery note cannot be put into handling blocked with nothing blocking it', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToHandlingBlocked::make()->action($deliveryNote);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING);
});

test('the stranded sweep releases a blocked note whose flags outlived their reason', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    /** The sweep re-derives every line from its pickings, so fake-settled siblings cannot stay. */
    DeliveryNoteItem::where('delivery_note_id', $deliveryNote->id)->whereKeyNot($item->id)->delete();

    $item->update(['is_dirty' => true]);
    DeliveryNote::whereKey($deliveryNote->id)->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED->value, 'updated_at' => now()->subHour()]);

    $stats = \App\Actions\Dispatching\DeliveryNote\SweepStrandedDeliveryNotes::run();

    expect($stats['stranded'])->toContain($deliveryNote->reference)
        ->and($stats['released'])->toContain($deliveryNote->reference)
        ->and($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($item->fresh()->is_dirty)->toBeFalse();
});

test('the stranded sweep does not report a note the warehouse released after the sweep loaded it', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);
    DeliveryNote::whereKey($deliveryNote->id)->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED->value, 'updated_at' => now()->subHour()]);

    $releasedByWarehouse = false;
    DeliveryNote::retrieved(function (DeliveryNote $retrieved) use ($deliveryNote, &$releasedByWarehouse) {
        if (!$releasedByWarehouse && $retrieved->id === $deliveryNote->id) {
            $releasedByWarehouse = true;
            DeliveryNote::whereKey($deliveryNote->id)->update(['state' => DeliveryNoteStateEnum::PICKED->value, 'updated_at' => now()]);
        }
    });

    $stats = \App\Actions\Dispatching\DeliveryNote\SweepStrandedDeliveryNotes::run();

    expect($releasedByWarehouse)->toBeTrue()
        ->and($stats['stranded'])->not->toContain($deliveryNote->reference)
        ->and($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('deleting the last blocking line releases the delivery note', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    $extra = $item->replicate(['has_waiting_warehouse', 'has_waiting_crm']);
    $extra->is_dirty = true;
    $extra->quantity_picked = 0;
    $extra->quantity_packed = null;
    $extra->is_handled = false;
    $extra->save();

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    \App\Actions\Dispatching\DeliveryNoteItem\DeleteDeliveryNoteItem::run($extra->refresh());

    expect($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('waiting items grouped by delivery note show the picked bays of each delivery note', function () {
    [$deliveryNote] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $pickedBay      = StorePickedBay::make()->handle($this->warehouse, ['code' => 'BAY'.Str::random(4)]);
    AttachDeliveryNoteToPickedBay::make()->handle($pickedBay, $deliveryNote);

    actingAs($this->user);
    get(route('grp.org.warehouses.show.dispatching.waiting_items', [$this->organisation->slug, $this->warehouse->slug, 'tab' => 'grouped_by_delivery_note']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where(
            'grouped_by_delivery_note.data',
            fn ($rows) => collect($rows)->firstWhere('delivery_note_id', $deliveryNote->id)['picked_bays']
                == [['id' => $pickedBay->id, 'slug' => $pickedBay->slug, 'name' => $pickedBay->code]]
        )->etc());
});

test('handling blocked delivery notes list shows the picked bays column', function () {
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    request()->setUserResolver(fn () => $this->user);

    $table = new InertiaTable(request());
    \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNotes::make()->tableStructure($this->warehouse, bucket: 'handling_blocked')($table);

    $columns = (new \ReflectionProperty(InertiaTable::class, 'columns'))->getValue($table);

    expect($columns->pluck('key'))->toContain('sort_picked_bays');
});

test('a waiting delivery note shows how many waiting items now have stock on a shelf, and can be filtered by it (HELP-4985)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED, 'handling_blocked_at' => now()]);
    $item->updateQuietly(['quantity_waiting_warehouse' => 5]);
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $item->org_stock_id)->sole();

    $listed = function (?string $readyToPick) use ($deliveryNote) {
        $rows = get(route('grp.org.warehouses.show.dispatching.handling-blocked.delivery-notes', [
            $this->organisation->slug,
            $this->warehouse->slug,
            ...($readyToPick ? ['filter' => ['ready_to_pick' => $readyToPick]] : []),
        ]))->assertOk()->viewData('page')['props']['data']['data'];

        return collect($rows)->firstWhere('id', $deliveryNote->id);
    };

    $locationOrgStock->updateQuietly(['quantity' => 100]);
    expect($listed(null)['ready_to_pick_count'])->toBe(1)
        ->and($listed(null)['items_count'])->toBe(1)
        ->and($listed('all'))->not->toBeNull()
        ->and($listed('some'))->not->toBeNull()
        ->and($listed('not_all'))->toBeNull();

    $locationOrgStock->updateQuietly(['quantity' => 4]);
    expect($listed(null)['ready_to_pick_count'])->toBe(0)
        ->and($listed('some'))->toBeNull()
        ->and($listed('not_all'))->not->toBeNull();

    $locationOrgStock->updateQuietly(['quantity' => 100]);
    \App\Models\Production\Production::where('organisation_id', $this->organisation->id)->orderBy('id')->first()
        ?->update(['factory_location_id' => $locationOrgStock->location_id]);
    if (\App\Models\Production\Production::where('factory_location_id', $locationOrgStock->location_id)->exists()) {
        expect($listed(null)['ready_to_pick_count'])->toBe(0);
    }

    \App\Models\Production\Production::where('factory_location_id', $locationOrgStock->location_id)->update(['factory_location_id' => null]);
    get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('delivery_note.totals.handling_blocked.ready.value', fn ($value) => $value >= 1)
            ->where('delivery_note.totals.handling_blocked.ready.route_target.parameters.filter.ready_to_pick', 'all')
            ->where('delivery_note.totals.handling_blocked.not_ready.route_target.parameters.filter.ready_to_pick', 'not_all')
            ->etc());
});

test('the itemized waiting list gives every line the pickings and packings it has, read once for the whole page', function () {
    [, $itemPickedTwice] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $itemPickedTwice->pickings()->sole()->replicate()->fill(['quantity' => 2])->save();

    [, $itemPacked] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    StorePacking::make()->action($itemPacked, $this->user, []);

    [, $itemUntouched] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);
    $itemUntouched->pickings()->delete();

    get(route('grp.org.warehouses.show.dispatching.waiting_items', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();

    $ours = [$itemPickedTwice->id, $itemPacked->id, $itemUntouched->id];
    $rows = fn () => collect(\App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingDeliveryNoteItemsItemized::make()
        ->handle($this->warehouse, 'warehouse', DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->items())->whereIn('id', $ours)->values();

    $read = function (\Closure $payload) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $lines   = collect(json_decode(json_encode($payload()), true));
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        return [$lines, collect(['delivery_note_items', 'pickings', 'packings'])
            ->mapWithKeys(fn (string $table) => [$table => $queries->filter(fn (string $sql) => str_starts_with($sql, 'select * from "'.$table.'"'))->count()])
            ->all()];
    };

    $resource     = \App\Http\Resources\Dispatching\WaitingDNItemsTabsItemizedResource::class;
    $rowsForBatch = $rows();
    $rowsOneByOne = $rows();
    expect($rowsOneByOne)->toHaveCount(3);

    [$lines, $queries]                 = $read(fn () => $resource::collection($rowsForBatch)->resolve());
    [$linesOneByOne, $queriesOneByOne] = $read(fn () => $rowsOneByOne->map(fn ($row) => $resource::make($row)->resolve())->all());

    $lines = $lines->keyBy('id');
    expect($lines->all())->toBe($linesOneByOne->keyBy('id')->all())
        ->and($lines[$itemPickedTwice->id]['pickings'])->toHaveCount(2)
        ->and($lines[$itemPickedTwice->id]['packings'])->toBe([])
        ->and($lines[$itemPacked->id]['pickings'])->toHaveCount(1)
        ->and($lines[$itemPacked->id]['packings'])->toHaveCount(1)
        ->and($lines[$itemUntouched->id]['pickings'])->toBe([])
        ->and($lines[$itemUntouched->id]['packings'])->toBe([]);

    expect($queriesOneByOne['delivery_note_items'])->toBe(3)
        ->and($queries['delivery_note_items'])->toBe(1);

    expect($queriesOneByOne['pickings'])->toBe(3)
        ->and($queriesOneByOne['packings'])->toBe(3)
        ->and($queries['pickings'])->toBe(1)
        ->and($queries['packings'])->toBe(1);
});

test('a note blocked with a line short by a rounding remainder is released once nothing waits', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    DeliveryNoteItem::where('delivery_note_id', $deliveryNote->id)->whereKeyNot($item->id)->delete();

    $waitingItem = $item->replicate(['has_waiting_warehouse', 'has_waiting_crm'])->fill([
        'quantity_required' => 1,
        'quantity_picked'   => 0,
        'is_handled'        => false,
    ]);
    $waitingItem->save();

    \App\Actions\Dispatching\Picking\UpdatePicking::run($item->pickings()->sole(), ['quantity' => 9.9996], $this->user);

    $this->organisation->update(['settings' => array_replace_recursive($this->organisation->settings, ['orders' => ['allow_waiting' => true]])]);
    SetAsWaitingWarehouse::make()->action($waitingItem->refresh(), $this->user, ['quantity' => 1]);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    \App\Actions\Dispatching\Picking\StoreNotPickPickingFromWaitingWarehouse::make()->handle($waitingItem->refresh(), $this->user, ['quantity' => 1]);

    expect((float)$item->refresh()->quantity_picked)->toEqual(9.9996)
        ->and($item->is_handled)->toBeTrue()
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('a line with a real remainder, or a tiny line with nothing picked, is not handled', function () {
    [, $item] = handlingDeliveryNoteWithPicking($this);

    \App\Actions\Dispatching\Picking\UpdatePicking::run($item->pickings()->sole(), ['quantity' => 9.999], $this->user);
    expect($item->refresh()->is_handled)->toBeFalse();

    $item->pickings()->delete();
    $item->update(['quantity_required' => 0.0004]);
    \App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked::run($item->refresh());
    expect($item->refresh()->is_handled)->toBeFalse();
});
