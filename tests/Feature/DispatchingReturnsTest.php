<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Accounting\Invoice\CalculateInvoiceTotals;
use App\Actions\Accounting\Invoice\PayInvoice;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProviderAccount;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\Packing\StorePacking;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderTypeEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\Accounting\PaymentServiceProvider;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Goods\Stock;
use App\Models\Helpers\Address;
use App\Models\Inventory\Location;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

test('printing the label of a packed replacement dispatches it', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    $deliveryNote->update(['type' => DeliveryNoteTypeEnum::REPLACEMENT]);
    $orderState = $deliveryNote->orders()->first()->state;

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote->refresh(), $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $deliveryNote->refresh();
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($deliveryNote->orders()->first()->state)->toBe($orderState)
        ->and($deliveryNote->orders()->first()->invoices()->count())->toBe(0);
});

test('store replacement delivery note route rejects empty payload', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order         = $deliveryNote->orders()->first();
    $notesBefore   = $order->deliveryNotes()->count();

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [])
        ->assertSessionHasErrors(['delivery_note_items']);

    expect($order->deliveryNotes()->count())->toBe($notesBefore);
});

test('cancel delivery note', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::run($deliveryNote, $this->user, true);
    expect($cancelled->state)->toBe(DeliveryNoteStateEnum::CANCELLED);
});

test('cancelling the delivery note of a finalised order rolls the order back unless it is invoiced (HELP-3920)', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order = $deliveryNote->orders->first();
    $order->update(['state' => OrderStateEnum::FINALISED]);

    \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::run($deliveryNote, $this->user, true);
    expect($order->refresh()->state)->toBe(OrderStateEnum::SUBMITTED);

    [$invoicedDeliveryNote] = handlingDeliveryNoteWithPicking($this);
    $invoicedOrder = $invoicedDeliveryNote->orders->first();
    \App\Actions\Ordering\Order\GenerateInvoiceFromOrder::make()->action($invoicedOrder);
    $invoicedOrder->update(['state' => OrderStateEnum::FINALISED]);

    \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::run($invoicedDeliveryNote, $this->user, true);
    expect($invoicedOrder->refresh()->state)->toBe(OrderStateEnum::FINALISED);
});

test('only dispatch supervisors can cancel a delivery note', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    $user = $this->adminGuest->getUser();
    setPermissionsTeamId($user->group_id);
    $originalRoles = $user->roles->pluck('name')->toArray();

    $user->syncRoles([RolesEnum::getRoleName('dispatch-clerk', $this->warehouse)]);
    Cache::tags('auth-user:'.$user->id)->flush();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    actingAs($user->refresh());
    patch(route('grp.models.delivery_note.state.cancel', $deliveryNote->id));
    expect($deliveryNote->refresh()->state)->not->toBe(DeliveryNoteStateEnum::CANCELLED);

    setPermissionsTeamId($user->group_id);
    $user->syncRoles([RolesEnum::getRoleName('dispatch-supervisor', $this->warehouse)]);
    Cache::tags('auth-user:'.$user->id)->flush();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    actingAs($user->refresh());
    patch(route('grp.models.delivery_note.state.cancel', $deliveryNote->id));
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::CANCELLED);

    setPermissionsTeamId($user->group_id);
    $user->syncRoles($originalRoles);
    actingAs($user->refresh());
});

test('cancelling an order cancels its delivery note', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order = $deliveryNote->orders->first();

    actingAs($this->adminGuest->getUser());
    patch(route('grp.models.order.state.cancelled', $order->id))->assertSessionHasNoErrors();

    expect($order->refresh()->state)->toBe(OrderStateEnum::CANCELLED)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::CANCELLED);
});

test('a claim is refunded to the customer balance in one call, the claimed share of each invoiced line', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);
    $order    = $deliveryNote->orders()->first();
    $customer = $order->customer;

    $invoice = \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($order, \App\Models\Accounting\Invoice::factory()->definition());
    \App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction::make()->action($invoice, $item->transaction, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => (float) $item->quantity_required,
        'gross_amount'    => 60,
        'net_amount'      => 60,
    ]);
    $invoice = CalculateInvoiceTotals::run($invoice->refresh());
    $cashAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        ['code' => 'CLM'.mt_rand(1000, 9999), 'name' => 'Claim cash account']
    );
    PayInvoice::make()->action($invoice, $cashAccount, [
        'amount' => $invoice->total_amount,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]);
    $balanceBefore = (float) $customer->fresh()->balance;

    $claimed = (float) $item->quantity_required / 3;

    post(route('grp.models.order.claim_refund_to_balance', [$order->id]), [
        'delivery_note_items' => [['id' => $item->id, 'quantity' => $claimed]],
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('amount', fn ($amount) => $amount > 0);

    $refund = $invoice->refresh()->refunds()->latest('id')->first();

    expect($refund->in_process)->toBeFalse()
        ->and((float) $refund->net_amount)->toBe(-20.0)
        ->and((float) $refund->payment_amount)->toBe((float) $refund->total_amount)
        ->and(round((float) $customer->fresh()->balance - $balanceBefore, 2))->toBe(round(abs((float) $refund->total_amount), 2));

    post(route('grp.models.order.claim_refund_to_balance', [$order->id]), [
        'delivery_note_items' => [['id' => $item->id, 'quantity' => (float) $item->quantity_required]],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    post(route('grp.models.order.claim_refund_to_balance', [$order->id]), [
        'delivery_note_items' => [['id' => $item->id, 'quantity' => (float) $item->quantity_required - $claimed]],
    ], ['Accept' => 'application/json'])->assertOk();

    expect(round((float) $invoice->refresh()->refunds()->sum('net_amount'), 2))->toBe(-60.0);

    $refundsBefore = $invoice->refunds()->count();
    post(route('grp.models.order.claim_refund_to_balance', [$order->id]), [
        'delivery_note_items' => [['id' => $item->id, 'quantity' => (float) $item->quantity_required]],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect($invoice->refunds()->count())->toBe($refundsBefore);
});

test('a short-shipped line is claimed on what was sent: a refund of all of it credits the whole invoiced line, nothing more is replaced, and an unsent line is refused', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_dispatched' => 6]);
    $item->transaction->update(['quantity_dispatched' => (float) $item->transaction->quantity_ordered * 0.6]);
    $order = $deliveryNote->orders()->first();

    $invoice = \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($order, \App\Models\Accounting\Invoice::factory()->definition());
    \App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction::make()->action($invoice, $item->transaction, [
        'date'            => now(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 6,
        'gross_amount'    => 60,
        'net_amount'      => 60,
    ]);
    $invoice     = CalculateInvoiceTotals::run($invoice->refresh());
    $cashAccount = StoreOrgPaymentServiceProviderAccount::make()->action(
        $this->organisation,
        PaymentServiceProvider::where('type', PaymentServiceProviderTypeEnum::CASH->value)->first(),
        ['code' => 'CLM'.mt_rand(1000, 9999), 'name' => 'Claim cash account']
    );
    PayInvoice::make()->action($invoice, $cashAccount, [
        'amount' => $invoice->total_amount,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value,
    ]);

    $replace = fn (float $quantity) => post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [['id' => $item->id, 'quantity' => $quantity, 'reason' => 'damaged_in_transit']],
    ]);

    $replace(7)->assertSessionHasErrors('delivery_note_items');

    post(route('grp.models.order.claim_refund_to_balance', [$order->id]), [
        'delivery_note_items' => [['id' => $item->id, 'quantity' => 6]],
    ], ['Accept' => 'application/json'])->assertOk();

    expect(round((float) $invoice->refresh()->refunds()->sum('net_amount'), 2))->toBe(-60.0)
        ->and(\App\Actions\Ordering\Order\CheckClaimCompensation::run($order)[$item->transaction_id])->toEqual(0.0);

    $item->update(['quantity_dispatched' => 0]);
    $replace(1)->assertSessionHasErrors('delivery_note_items');
});

test('a line billed in full but never marked as sent on the delivery note can still be claimed as missing', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_dispatched' => null]);
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);
    $order = $deliveryNote->orders()->first();

    expect(\App\Actions\Ordering\Order\CheckClaimCompensation::stockLineSent($item->refresh()))->toEqual((float) $item->quantity_required);

    $item->transaction->update(['quantity_dispatched' => (float) $item->transaction->quantity_ordered * 0.95]);
    expect(\App\Actions\Ordering\Order\CheckClaimCompensation::stockLineSent($item->refresh()->load('transaction')))->toEqual(floor((float) $item->quantity_required * 0.95));
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [['id' => $item->id, 'quantity' => 1, 'reason' => 'missing_from_parcel']],
    ])->assertSessionHasNoErrors();
});

test('store replacement delivery note action', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);
    $order = $deliveryNote->orders()->first();

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [
            ['id' => $item->id, 'quantity' => 2, 'reason' => 'damaged_in_transit'],
        ],
        'private_warehouse_note' => 'Double bubble wrap',
    ])->assertRedirect();

    expect($order->deliveryNotes()->latest('id')->first()->private_warehouse_note)->toBe('Double bubble wrap');

    $replacementItem = \App\Models\Dispatching\DeliveryNoteItem::where('transaction_id', $item->transaction_id)->where('id', '!=', $item->id)->latest('id')->first();

    expect($order->deliveryNotes()->count())->toBeGreaterThan(1)
        ->and($replacementItem->replacement_reason)->toBe(\App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemReplacementReasonEnum::DAMAGED_IN_TRANSIT);

    get(route('grp.org.shops.show.ordering.delivery-notes.show', [
        $this->organisation->slug, $this->shop->slug, $replacementItem->deliveryNote->slug,
    ]))->assertOk()->assertInertia(fn ($page) => $page->where('items.data.0.replacement_reason_label', 'Damaged by courier'));
});

test('store replacement delivery note ignores items of another order', function () {
    [$deliveryNote]     = handlingDeliveryNoteWithPicking($this);
    [, $otherOrderItem] = handlingDeliveryNoteWithPicking($this);
    $order = $deliveryNote->orders()->first();

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [
            ['id' => $otherOrderItem->id, 'quantity' => 2, 'reason' => 'damaged_in_transit'],
        ],
    ])->assertRedirect();

    expect($order->deliveryNotes()->latest('id')->first()->deliveryNoteItems()->count())->toBe(0);
});

test('a replacement line that was not picked can be claimed again once the replacement has left without it', function (?float $sent) {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);
    $order    = $deliveryNote->orders()->first();
    $quantity = (float) $item->quantity_required;
    $replace  = fn () => post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [['id' => $item->id, 'quantity' => $quantity, 'reason' => 'damaged_in_transit']],
    ]);
    $left = fn () => \App\Actions\Ordering\Order\CheckClaimCompensation::run($order->refresh())[$item->transaction_id];

    $replace()->assertSessionHasNoErrors();
    $replacement = $order->deliveryNotes()->where('type', \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT)->sole();
    $replacement->deliveryNoteItems()->update(['quantity_dispatched' => $sent, 'quantity_not_picked' => $quantity - (float) $sent]);

    expect($left())->toEqual(0.0);

    $replacement->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);

    expect($left())->toEqual(1.0);
    $replace()->assertSessionHasNoErrors();
    expect($left())->toEqual(0.0);
})->with(['nothing sent' => [null], 'part sent' => [1.0]]);

test('a claimed line is made good once, and a replacement that left the warehouse can be claimed again', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);
    $order    = $deliveryNote->orders()->first();
    $quantity = (float) $item->quantity_required;
    $replace  = fn () => post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [['id' => $item->id, 'quantity' => $quantity, 'reason' => 'damaged_in_transit']],
    ]);
    $addToNextOrder = fn () => \App\Actions\Ordering\UpcomingTransaction\StoreClaimFollowOns::make()->handle($order->refresh(), [['id' => $item->id, 'quantity' => $quantity]]);

    $replace()->assertRedirect();
    $replacement = $order->deliveryNotes()->where('type', \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT)->sole();

    $replace()->assertSessionHasErrors('delivery_note_items');
    expect($addToNextOrder)->toThrow(\Illuminate\Validation\ValidationException::class, 'left to claim')
        ->and(\App\Actions\Ordering\Order\CheckClaimCompensation::run($order)[$item->transaction_id])->toEqual(0.0);

    $replacement->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $replacement->deliveryNoteItems()->update(['quantity_dispatched' => $quantity]);

    $followOn = $addToNextOrder()->sole();
    expect($followOn->source_transaction_id)->toBe($item->transaction_id)
        ->and($addToNextOrder)->toThrow(\Illuminate\Validation\ValidationException::class, 'left to claim');

    $followOn->delete();
});

test('a claimed line can go free on the customer open order instead of a priority replacement', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);
    $order = $deliveryNote->orders()->first();
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::DISPATCHED, 'dispatched_at' => now()]);
    [$openNote] = handlingDeliveryNoteWithPicking($this);
    $openOrder  = $openNote->orders()->first();

    expect(\App\Actions\Ordering\UpcomingTransaction\StoreClaimFollowOns::ordersToSendWith($order)->pluck('id'))->toContain($openOrder->id)->not->toContain($order->id);
    $totalBefore = (float) $openOrder->total_amount;

    $followOn = \App\Actions\Ordering\UpcomingTransaction\StoreClaimFollowOns::make()->handle($order->refresh(), [['id' => $item->id, 'quantity' => 1]], 'damaged_in_transit', null, $openOrder, $this->user)->sole();

    $line = $followOn->refresh()->transaction;
    expect($followOn->state)->toBe(\App\Enums\Ordering\Transaction\UpcomingTransactionStateEnum::APPLIED)
        ->and($followOn->order_id)->toBe($openOrder->id)
        ->and($line->is_follow_on)->toBeTrue()
        ->and((float) $line->quantity_ordered)->toEqual(0.0)
        ->and($line->state)->toBe(\App\Enums\Ordering\Transaction\TransactionStateEnum::IN_WAREHOUSE->value)
        ->and($order->deliveryNotes()->where('type', \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT)->exists())->toBeFalse()
        ->and((float) $openOrder->refresh()->total_amount)->toEqual($totalBefore)
        ->and(collect($openOrder->post_submit_modification_data)->last()['data']['claim_of'])->toBe($order->reference);

    expect(fn () => \App\Actions\Ordering\UpcomingTransaction\StoreClaimFollowOns::make()->handle($order->refresh(), [['id' => $item->id, 'quantity' => 1]], null, null, $order))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'open order');

    $followOn->delete();
});

test('claims are not taken for orders dispatched over 60 days ago', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $order = $deliveryNote->orders()->first();
    $order->update(['dispatched_at' => now()->subDays(61)]);

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [['id' => $item->id, 'quantity' => 1, 'reason' => 'damaged_in_transit']],
    ])->assertSessionHasErrors('delivery_note_items');

    expect(fn () => \App\Actions\Ordering\UpcomingTransaction\StoreClaimFollowOns::make()->handle($order->refresh(), [['id' => $item->id, 'quantity' => 1]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class, '60 days');
});

test('store replacement delivery note requires a reason per item', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $order = $deliveryNote->orders()->first();

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [
            ['id' => $item->id, 'quantity' => 2],
        ],
    ])->assertSessionHasErrors('delivery_note_items.0.reason');
});

test('replacing a waiting gift keeps the replacement free', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $order = $deliveryNote->orders()->first();
    $item->transaction->update([
        'quantity_ordered' => 0,
        'quantity_bonus'   => 1,
        'is_gift'          => true,
        'gross_amount'     => 0,
        'net_amount'       => 0,
    ]);
    $item->update([
        'quantity_waiting_crm' => 1,
        'quantity_picked'      => 0,
        'locked_at'            => null,
    ]);

    \App\Actions\Ordering\WaitingCrmItem\ReplaceWaitingCrmItemProduct::run($item->refresh(), $this->user, [
        'quantity' => 1,
        'products' => [['id' => $this->product2->id, 'quantity' => 1]],
    ]);

    $replacement = $order->refresh()->transactions()->where('model_id', $this->product2->id)->first();

    expect($replacement)->not->toBeNull()
        ->and($replacement->is_gift)->toBeTrue()
        ->and((float)$replacement->net_amount)->toBe(0.0)
        ->and((float)$replacement->quantity_bonus)->toBe(1.0);
});

test('replacing a waiting item on a replacement note keeps it free', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $order = $deliveryNote->orders()->first();
    $deliveryNote->update(['type' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT]);
    $item->update([
        'quantity_waiting_crm' => 1,
        'quantity_picked'      => 0,
        'locked_at'            => null,
    ]);

    \App\Actions\Ordering\WaitingCrmItem\ReplaceWaitingCrmItemProduct::run($item->refresh(), $this->user, [
        'quantity' => 1,
        'products' => [['id' => $this->product2->id, 'quantity' => 1]],
    ]);

    $replacement = $order->refresh()->transactions()->where('model_id', $this->product2->id)->where('is_gift', true)->first();

    expect($replacement)->not->toBeNull()
        ->and((float)$replacement->net_amount)->toBe(0.0)
        ->and((float)$replacement->quantity_ordered)->toBe(0.0)
        ->and((float)$replacement->quantity_bonus)->toBe(1.0);
});

test('the claim panel shows the product sent instead on a replacement, also after a second swap (INI-809)', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $order = $deliveryNote->orders()->first();
    $item->update(['quantity_dispatched' => $item->quantity_required]);
    $item->transaction->update(['quantity_dispatched' => $item->transaction->quantity_ordered]);
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::DISPATCHED, 'dispatched_at' => now()]);
    $this->product2->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 1]]);

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [
        'reference'           => 'R'.Str::random(6),
        'warehouse_id'        => $this->warehouse->id,
        'delivery_note_items' => [['id' => $item->id, 'quantity' => 2, 'reason' => 'damaged_in_transit']],
    ])->assertSessionHasNoErrors();
    $replacement = $order->deliveryNotes()->where('type', \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT)->sole();
    $replacement->update(['state' => DeliveryNoteStateEnum::HANDLING]);
    $waiting = $replacement->deliveryNoteItems()->sole();

    $session = \App\Models\Chat\ChatSession::create([
        'ulid'    => (string) Str::ulid(),
        'status'  => \App\Enums\CRM\Livechat\ChatSessionStatusEnum::WAITING,
        'channel' => \App\Enums\CRM\Livechat\ChatChannelEnum::WEBSITE,
        'shop_id' => $this->shop->id,
    ]);
    $claim = fn () => \App\Actions\Chat\ChatSession\GetChatClaimCase::run($session, $order->customer, $order->reference);
    $swap  = function (\App\Models\Dispatching\DeliveryNoteItem $line, float $quantity) use ($replacement) {
        $line->update(['quantity_waiting_crm' => $line->quantity_required, 'quantity_picked' => 0, 'locked_at' => null]);
        \App\Actions\Ordering\WaitingCrmItem\ReplaceWaitingCrmItemProduct::run($line->refresh(), $this->user, [
            'products' => [['id' => $this->product2->id, 'quantity' => $quantity]],
        ]);

        return $replacement->deliveryNoteItems()->latest('id')->first();
    };
    $shown = fn (float $quantity) => [['code' => $this->product2->code, 'quantity' => $quantity, 'reference' => $replacement->reference]];

    expect(collect($claim()['lines'])->firstWhere('id', $item->id)['substitutes'])->toBe([]);

    $substitute = $swap($waiting, 2);
    expect($substitute->substituteFor())->toBe($waiting->id)
        ->and(collect($claim()['lines'])->firstWhere('id', $item->id)['substitutes'])->toEqual($shown(2));

    $second = $swap($substitute, 3);
    $replacement->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $case = $claim();

    expect($second->substituteFor())->toBe($waiting->id)
        ->and(collect($case['lines'])->firstWhere('id', $item->id)['substitutes'])->toEqual($shown(3))
        ->and(collect($case['products'])->firstWhere('transaction_id', $item->transaction_id)['substitutes'])->toEqual($shown(3))
        ->and(collect($case['products'])->firstWhere('transaction_id', $item->transaction_id)['claimable'])->toBeGreaterThan(0);
});

test('a replacement added while the note is being picked is just another line to pick', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_waiting_crm' => 1, 'quantity_picked' => 0, 'locked_at' => null]);
    $this->product2->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 1]]);

    \App\Actions\Ordering\WaitingCrmItem\ReplaceWaitingCrmItemProduct::run($item->refresh(), $this->user, [
        'quantity' => 1,
        'products' => [['id' => $this->product2->id, 'quantity' => 1]],
    ]);

    $replacement = $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->orderByDesc('id')->first();

    expect($replacement->state)->toBe(DeliveryNoteItemStateEnum::HANDLING)
        ->and((float)$replacement->quantity_waiting_warehouse)->toBe(0.0)
        ->and($replacement->has_waiting_warehouse)->toBeFalse();
});

test('a replacement added to a note nobody is picking waits for the warehouse', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_waiting_crm' => 1, 'quantity_picked' => 0, 'locked_at' => null]);
    $this->product2->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 1]]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED]);

    \App\Actions\Ordering\WaitingCrmItem\ReplaceWaitingCrmItemProduct::run($item->refresh(), $this->user, [
        'quantity' => 1,
        'products' => [['id' => $this->product2->id, 'quantity' => 1]],
    ]);

    $replacement = $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->orderByDesc('id')->first();

    expect($replacement->state)->toBe(DeliveryNoteItemStateEnum::HANDLING_BLOCKED)
        ->and($replacement->has_waiting_warehouse)->toBeTrue();
});

test('a note stays ready to contact the customer after one of its missing items is replaced', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 0);
    $item->update(['quantity_waiting_crm' => 2, 'locked_at' => null]);
    $this->product2->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 1]]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED]);
    \App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateWaitingItems::run($deliveryNote->id);

    $isReady = function () use ($deliveryNote): bool {
        $query = \App\Models\Dispatching\DeliveryNote::whereKey($deliveryNote->id);
        \App\Actions\Ordering\UI\IndexWaitingCrmItemsGrouped::whereReadyToContactCustomer($query);

        return $query->exists();
    };

    expect($isReady())->toBeTrue();

    \App\Actions\Ordering\WaitingCrmItem\ReplaceWaitingCrmItemProduct::run($item->refresh(), $this->user, [
        'quantity' => 1,
        'products' => [['id' => $this->product2->id, 'quantity' => 1]],
    ]);

    $replacement = $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->orderByDesc('id')->first();

    expect($replacement->has_waiting_warehouse)->toBeTrue()
        ->and($replacement->waiting_warehouse_released_at)->not->toBeNull()
        ->and((float)$item->refresh()->quantity_waiting_crm)->toBe(1.0)
        ->and($isReady())->toBeTrue();

    $replacement->update(['waiting_warehouse_released_at' => null]);

    expect($isReady())->toBeFalse();
});

test('repair cancel leaves the old pickings and their stock alone', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $pickings = $deliveryNote->pickings()->count();
    expect($pickings)->toBeGreaterThan(0);

    $cancelledAt  = '2023-05-06 09:00:00';
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote->refresh(), null, false, true, $cancelledAt);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::CANCELLED)
        ->and($deliveryNote->cancelled_at->toDateTimeString())->toBe($cancelledAt)
        ->and($deliveryNote->pickings()->count())->toBe($pickings)
        ->and($deliveryNote->deliveryNoteItems()->where('state', '!=', DeliveryNoteItemStateEnum::CANCELLED->value)->count())->toBe(0);
});

test('a dispatched marketplace delivery note can be picked up for a return', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => $item->quantity_picked]);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'is_returned' => false]);
    $this->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::EXTERNAL, 'is_aiku' => true]);

    $response = get(route('grp.json.delivery_note_valid_for_return', [
        'warehouse' => $this->warehouse->slug,
    ]));

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('id'))->toContain($deliveryNote->id);
});

test('a return delivery note lookup finds the note from what the box carries', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => $item->quantity_picked]);

    $order = $deliveryNote->orders()->first();
    $order->update([
        'customer_reference' => 'PO-BOXSCRAP-9911',
        'external_id'        => 'bo_zzq7tmarketplace',
    ]);

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'SHIPPERTRK7781234']);

    $deliveryNote->address()->update(['address_line_1' => '14 Mill Lane', 'postal_code' => 'CB1 2AB']);

    $deliveryNote->update([
        'state'           => DeliveryNoteStateEnum::DISPATCHED,
        'is_returned'     => false,
        'tracking_number' => null,
        'contact_name'    => null,
        'company_name'    => null,
    ]);
    $this->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::EXTERNAL, 'is_aiku' => true]);
    $this->customer->update(['name' => 'Bluebell Would Emporium', 'reference' => 'r_boxlabel22']);

    $findBy = function (string $term) use ($deliveryNote) {
        $response = getJson(route('grp.json.delivery_note_valid_for_return', [
            'warehouse' => $this->warehouse->slug,
            'filter'    => ['global' => $term],
        ]));
        $response->assertOk();

        return collect($response->json('data'))->pluck('id')->contains($deliveryNote->id);
    };

    expect($findBy($deliveryNote->reference))->toBeTrue()
        ->and($findBy('TRK7781'))->toBeTrue()
        ->and($findBy($order->reference))->toBeTrue()
        ->and($findBy('BOXSCRAP'))->toBeTrue()
        ->and($findBy('bo_zzq7tmarketplace'))->toBeTrue()
        ->and($findBy('bluebell would'))->toBeTrue()
        ->and($findBy('r_boxlabel22'))->toBeTrue()
        ->and($findBy('CB1 2AB'))->toBeTrue()
        ->and($findBy('Mill Lane'))->toBeTrue()
        ->and($findBy('nothing on this box'))->toBeFalse();
});

test('the return delivery note dropdown label shows what the operator can check against the box', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => $item->quantity_picked]);

    $deliveryNote->update([
        'state'           => DeliveryNoteStateEnum::DISPATCHED,
        'is_returned'     => false,
        'tracking_number' => 'TRACK-99001',
        'company_name'    => 'Woodhouse Stores',
    ]);
    $this->shop->update(['is_aiku' => true]);
    $this->customer->update(['reference' => 'r_labelcheck']);

    $response = getJson(route('grp.json.delivery_note_valid_for_return', [
        'warehouse' => $this->warehouse->slug,
        'filter'    => ['global' => $deliveryNote->reference],
    ]));
    $response->assertOk();

    $row   = collect($response->json("data"))->firstWhere('id', $deliveryNote->id);
    expect($row)->not->toBeNull();
    $label = $row['label'];

    expect($label)->toContain($deliveryNote->reference)
        ->and($label)->toContain('Woodhouse Stores')
        ->and($label)->toContain('r_labelcheck')
        ->and($label)->toContain('TRACK-99001')
        ->and($row['reference'])->toBe($deliveryNote->reference)
        ->and($row['customer_name'])->toBe('Woodhouse Stores')
        ->and($row['customer_reference'])->toBe('r_labelcheck')
        ->and($row['tracking_number'])->toBe('TRACK-99001')
        ->and($row['date'])->toBe($deliveryNote->date->format('Y-m-d'));
});

test('the return delivery note lookup leads with the search index hits and still falls back to sql', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => $item->quantity_picked]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'is_returned' => false]);
    $this->shop->update(['is_aiku' => true]);

    $action = new \App\Actions\Dispatching\DeliveryNote\Json\GetDeliveryNoteValidForReturn();

    expect($action->indexHits($deliveryNote->reference, $this->organisation->id))->toBe([]);

    $parameters = $action::searchParameters('GB58630', $this->organisation->id);
    expect($parameters['filter_by'])->toBe('organisation_id:='.$this->organisation->id.' && state:=dispatched')
        ->and($parameters['query_by'])->toContain('tracking', 'order_references', 'address')
        ->and($parameters['num_typos'])->toBe(2);

    $document = $deliveryNote->refresh()->toSearchableArray();
    expect($document['order_references'])->toContain($deliveryNote->orders()->first()->reference)
        ->and($document['customer_name'])->toBe($this->customer->name)
        ->and($document)->toHaveKeys(['tracking', 'customer_reference', 'address']);

    $response = getJson(route('grp.json.delivery_note_valid_for_return', [
        'warehouse' => $this->warehouse->slug,
        'filter'    => ['global' => $deliveryNote->reference],
    ]));
    $response->assertOk();
    expect(collect($response->json('data'))->pluck('id'))->toContain($deliveryNote->id);
});

test('the return delivery note lookup never counts every dispatched note and matches text before the returnable checks', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => $item->quantity_picked]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'is_returned' => false]);
    $this->shop->update(['is_aiku' => true]);

    $lookup = function (array $filter) {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $response = getJson(route('grp.json.delivery_note_valid_for_return', ['warehouse' => $this->warehouse->slug, ...$filter]));
        $response->assertOk();

        $lookupQueries = collect($queries)->filter(fn ($sql) => str_contains($sql, 'return_delivery_notes'));

        return [$response, $lookupQueries];
    };

    [$response, $lookupQueries] = $lookup(['filter' => ['global' => $deliveryNote->reference]]);
    expect(collect($response->json('data'))->pluck('id'))->toContain($deliveryNote->id)
        ->and($response->json())->not->toHaveKey('meta.total')
        ->and($lookupQueries)->toHaveCount(1)
        ->and($lookupQueries->first())->not->toContain('count(*)')
        ->and($lookupQueries->first())->toContain('union')
        ->and($lookupQueries->first())->not->toContain('left join "addresses"');

    [, $lookupQueries] = $lookup(['filter' => ['global' => 'GB']]);
    expect($lookupQueries)->toHaveCount(1)
        ->and($lookupQueries->first())->not->toContain('ILIKE');

    [, $lookupQueries] = $lookup([]);
    expect($lookupQueries)->toHaveCount(1)
        ->and($lookupQueries->first())->not->toContain('count(*)');
});

test('a box with no findable delivery note is logged to identify and later identified into a return', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => $item->quantity_picked]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'is_returned' => false]);
    $this->shop->update(['is_aiku' => true]);

    post(route('grp.models.warehouse.unidentified_return.store', [$this->warehouse->id]), [
        'notes' => "handwritten: B. Winder, tracking starts XQ57",
    ])->assertRedirect();

    $unidentifiedReturn = \App\Models\GoodsIn\UnidentifiedReturn::latest('id')->first();
    expect($unidentifiedReturn->warehouse_id)->toBe($this->warehouse->id)
        ->and($unidentifiedReturn->notes)->toContain('B. Winder')
        ->and($unidentifiedReturn->identified_at)->toBeNull();

    post(route('grp.models.warehouse.unidentified_return.store', [$this->warehouse->id]), [])
        ->assertSessionHasErrors(['notes', 'image']);

    $indexResponse = get(route('grp.org.warehouses.show.incoming.return_delivery_notes.index', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]));
    $indexResponse->assertOk();
    $indexResponse->assertInertia(
        fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('warehouseId', $this->warehouse->id)
            ->where('unidentifiedReturns.data.0.id', $unidentifiedReturn->id)
            ->etc()
    );

    patch(route('grp.models.delivery_note.return.process', [$deliveryNote->id]), [
        'unidentified_return_id' => $unidentifiedReturn->id,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $unidentifiedReturn->refresh();
    expect($unidentifiedReturn->identified_at)->not->toBeNull()
        ->and($unidentifiedReturn->delivery_note_id)->toBe($deliveryNote->id)
        ->and($unidentifiedReturn->returnDeliveryNote->delivery_note_id)->toBe($deliveryNote->id)
        ->and($deliveryNote->refresh()->is_returned)->toBeTrue();

    patch(route('grp.models.delivery_note.return.process', [$deliveryNote->id]), [
        'unidentified_return_id' => $unidentifiedReturn->id,
    ])->assertSessionHasErrors(['unidentified_return_id']);
});

test('a dispatched delivery note offers create return until a return is in progress', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => $item->quantity_picked]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'is_returned' => false]);

    $returnKeys = fn () => collect(get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [
        $deliveryNote->organisation->slug,
        $deliveryNote->warehouse->slug,
        $deliveryNote->slug,
    ]))->assertOk()->viewData('page')['props']['pageHead']['wrapped_actions'])->pluck('key');

    $order          = $deliveryNote->orders()->first();
    $orderReturnRoutes = fn () => collect(get(route('grp.org.shops.show.ordering.orders.show', [
        $order->organisation->slug,
        $order->shop->slug,
        $order->slug,
    ]))->assertOk()->viewData('page')['props']['pageHead']['wrapped_actions'])->where('key', 'return')->pluck('route.parameters.deliveryNote');

    expect($returnKeys())->toContain('return')
        ->and($orderReturnRoutes()->all())->toBe([$deliveryNote->id]);

    patch(route('grp.models.delivery_note.return.process', [$deliveryNote->id]))->assertSessionHasNoErrors()->assertRedirect();

    expect($returnKeys())->not->toContain('return')
        ->and($orderReturnRoutes())->toBeEmpty();

    $deliveryNote->returnedDeliveryNote()->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::DONE]);
    $item->update(['quantity_returned' => $item->quantity_dispatched]);

    expect($returnKeys())->not->toContain('return')
        ->and($orderReturnRoutes())->toBeEmpty();
});

test('a customer return waits as expected until the warehouse receives it, HELP-5299', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['state' => DeliveryNoteItemStateEnum::DISPATCHED, 'quantity_dispatched' => 10, 'quantity_returned' => 0]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'is_returned' => false]);
    $order = $deliveryNote->orders()->first();
    $order->update(['dispatched_at' => now()->subDays(3)]);
    $item->transaction->update(['quantity_dispatched' => 5]);
    $shop = $order->shop;
    $deliveryNote->warehouse->update(['address_id' => null]);

    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($shop, ['customer_returns_enabled' => true]);
    expect(\App\Actions\GoodsIn\ReturnDeliveryNote\GetCustomerReturnForm::forOrder($order->refresh()))->toBeNull();
    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($shop, ['customer_returns_enabled' => false]);
    $deliveryNote->warehouse->update(['address_id' => \App\Models\Helpers\Address::factory()->create(['group_id' => $this->group->id])->id]);

    expect(\App\Actions\GoodsIn\ReturnDeliveryNote\GetCustomerReturnForm::forOrder($order->refresh()))->toBeNull();

    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($shop, ['customer_returns_enabled' => true, 'customer_returns_window_days' => 14]);
    expect($shop->refresh()->acceptsCustomerReturns())->toBeTrue()
        ->and($shop->customerReturnSetting('window_days'))->toBe(14);

    $form = \App\Actions\GoodsIn\ReturnDeliveryNote\GetCustomerReturnForm::forOrder($order->refresh());
    expect($form['can_return'])->toBeTrue()
        ->and($form['lines'])->toHaveCount(1)
        ->and($form['lines'][0]['transaction_id'])->toBe($item->transaction_id)
        ->and($form['lines'][0]['returnable'])->toBe(5);

    $item->update(['quantity_returned' => 4.0004]);
    expect(\App\Actions\GoodsIn\ReturnDeliveryNote\GetCustomerReturnForm::forOrder($order->refresh())['lines'][0]['returnable'])->toBe(3);
    $item->update(['quantity_returned' => 0]);

    expect(fn () => \App\Actions\GoodsIn\ReturnDeliveryNote\StoreCustomerReturnDeliveryNotes::make()->action($order, ['quantities' => [$item->transaction_id => 6], 'reason' => 'Too many']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $website = createWebsite($shop);
    if ($website->state != \App\Enums\Web\Website\WebsiteStateEnum::LIVE) {
        \App\Actions\Web\Website\LaunchWebsite::make()->action($website);
    }
    \App\Actions\Web\Website\UI\DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($website);
    $otherCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action($shop, \App\Models\CRM\Customer::factory()->definition());
    $otherCustomer->update(['status' => \App\Enums\CRM\Customer\CustomerStatusEnum::APPROVED]);
    \Pest\Laravel\actingAs(\App\Actions\CRM\WebUser\StoreWebUser::make()->action($otherCustomer, \App\Models\CRM\WebUser::factory()->definition()), 'retina');
    post(route('retina.models.order.customer_return.store', [$order->id]), ['quantities' => [$item->transaction_id => 2], 'reason' => 'Not mine'])->assertForbidden();
    expect($deliveryNote->returnedDeliveryNote()->count())->toBe(0);

    $order->customer->update(['status' => \App\Enums\CRM\Customer\CustomerStatusEnum::APPROVED]);
    \Pest\Laravel\actingAs(createWebUser($order->customer), 'retina');
    post(route('retina.models.order.customer_return.store', [$order->id]), ['quantities' => [$item->transaction_id => 2], 'reason' => ''])->assertSessionHasErrors('reason');
    post(route('retina.models.order.customer_return.store', [$order->id]), ['quantities' => [$item->transaction_id => 2], 'reason' => 'Customers did not like the scent'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Retina')]);
    get(route('retina.ecom.orders.show', [$order->slug]))
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('customer_return.can_return', false)->where('customer_return.returns.0.state', 'expected')->etc());
    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    \Pest\Laravel\actingAs($this->user);

    $return = $deliveryNote->returnedDeliveryNote()->sole();

    expect($return->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::EXPECTED)
        ->and($return->expected_at)->not->toBeNull()
        ->and($return->customer_notes)->toBe('Customers did not like the scent')
        ->and((float) $return->returnDeliveryNoteItem()->sole()->total_expected_qty)->toBe(4.0)
        ->and($deliveryNote->refresh()->is_returned)->toBeFalse();

    $form = \App\Actions\GoodsIn\ReturnDeliveryNote\GetCustomerReturnForm::forOrder($order->refresh());
    expect($form['can_return'])->toBeFalse()
        ->and($form['returns'][0]['reference'])->toBe($return->reference)
        ->and($form['returns'][0]['state'])->toBe('expected')
        ->and($form['returns'][0]['address'])->not->toBe('');

    get(route('grp.org.warehouses.show.incoming.return_delivery_notes.show', [$this->organisation->slug, $this->warehouse->slug, $return->slug]))
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('timelines.expected')->where('notes.note_list.1.note', 'Customers did not like the scent')->etc());
    get(route('grp.org.shops.show.settings.edit', [$this->organisation->slug, $shop->slug]))->assertOk();

    patch(route('grp.models.return_delivery_note.state.received', [$return->id]))->assertSessionHasNoErrors()->assertRedirect();

    $return->refresh();
    expect($return->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RECEIVED)
        ->and($return->received_at)->not->toBeNull()
        ->and($deliveryNote->refresh()->is_returned)->toBeTrue();
    patch(route('grp.models.return_delivery_note.state.received', [$return->id]))->assertSessionHasErrors();

    $return->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::CANCELLED]);
    $deliveryNote->update(['is_returned' => false]);
    $secondReturn = \App\Actions\GoodsIn\ReturnDeliveryNote\StoreCustomerReturnDeliveryNotes::make()->action($order, ['quantities' => [$item->transaction_id => 1], 'reason' => 'One more'])->sole();

    patch(route('grp.models.delivery_note.return.process', [$deliveryNote->id]))->assertSessionHasNoErrors()->assertRedirect();

    expect($deliveryNote->returnedDeliveryNote()->where('state', '!=', \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::CANCELLED)->count())->toBe(1)
        ->and($secondReturn->refresh()->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RECEIVED)
        ->and($deliveryNote->refresh()->is_returned)->toBeTrue();

    get(route('grp.org.warehouses.show.incoming.return_delivery_notes.state.expected', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();

    $order->update(['dispatched_at' => now()->subDays(30)]);
    $secondReturn->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::CANCELLED]);
    expect(\App\Actions\GoodsIn\ReturnDeliveryNote\GetCustomerReturnForm::forOrder($order->refresh()))->toBeNull();
});

test('replacing one single of a 3-pack orders a third of a pack, not a whole pack (HELP-3083)', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_waiting_crm' => 1, 'quantity_picked' => 0, 'locked_at' => null]);
    $this->product2->update(['units' => 3]);
    $this->product2->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 3]]);

    \App\Actions\Ordering\WaitingCrmItem\ReplaceWaitingCrmItemProduct::run($item->refresh(), $this->user, [
        'units'    => 1,
        'products' => [['id' => $this->product2->id, 'units' => 1]],
    ]);

    $order       = $deliveryNote->orders()->first();
    $replacement = $order->refresh()->transactions()->orderByDesc('id')->first();
    $replacementItem = $deliveryNote->deliveryNoteItems()->where('transaction_id', $replacement->id)->where('org_stock_id', $item->org_stock_id)->first();

    expect((float)$replacement->quantity_ordered)->toBe(0.333333)
        ->and((float)$replacementItem->quantity_required)->toEqualWithDelta(1.0, 0.00001)
        ->and((float)$item->refresh()->quantity_waiting_crm)->toBe(0.0);
});

test('returned delivery notes are listed first whatever the sort asked for (HELP-2763)', function () {
    $this->shop->update(['is_aiku' => true]);

    $returned = SendOrderToWarehouse::make()->action(freshSubmittedOrder($this), ['warehouse_id' => $this->warehouse->id]);
    $plain    = SendOrderToWarehouse::make()->action(freshSubmittedOrder($this), ['warehouse_id' => $this->warehouse->id]);

    // The return is the older note and its reference sorts last, so only the forced sort can lift it
    $token = Str::random(8);
    $returned->update(['is_returned' => true, 'date' => now()->subWeek(), 'reference' => 'ZZ-RETURNED-'.$token]);
    $plain->update(['is_returned' => false, 'date' => now(), 'reference' => 'AA-PLAIN-'.$token]);

    $positions = function (array $query) use ($returned, $plain, $token) {
        $response = get(route('grp.org.warehouses.show.dispatching.delivery-notes', [
            $this->organisation->slug,
            $this->warehouse->slug,
            ...$query,
            'filter' => ['global' => $token],
        ]));
        $response->assertOk();

        $ids = collect($response->viewData('page')['props']['data']['data'])->pluck('id');

        return [$ids->search($returned->id), $ids->search($plain->id)];
    };

    foreach ([[], ['sort' => 'reference'], ['sort' => '-date'], ['sort' => 'customer_name']] as $query) {
        [$returnedPosition, $plainPosition] = $positions($query);

        expect($returnedPosition)->not->toBeFalse()
            ->and($plainPosition)->not->toBeFalse()
            ->and($returnedPosition)->toBeLessThan($plainPosition);
    }
});

test('replacement delivery notes are listed first like premium dispatch (HELP-3184)', function () {
    $this->shop->update(['is_aiku' => true]);

    $replacement = SendOrderToWarehouse::make()->action(freshSubmittedOrder($this), ['warehouse_id' => $this->warehouse->id]);
    $plain       = SendOrderToWarehouse::make()->action(freshSubmittedOrder($this), ['warehouse_id' => $this->warehouse->id]);

    $replacement->update(['type' => DeliveryNoteTypeEnum::REPLACEMENT, 'is_premium_dispatch' => false, 'is_returned' => false, 'date' => now(), 'reference' => 'ZZ-REPLACEMENT']);
    $plain->update(['type' => DeliveryNoteTypeEnum::ORDER, 'is_premium_dispatch' => false, 'is_returned' => false, 'date' => now()->subWeek(), 'reference' => 'AA-PLAIN']);

    foreach ([[], ['sort' => 'reference'], ['sort' => 'date'], ['sort' => 'customer_name']] as $query) {
        $response = get(route('grp.org.warehouses.show.dispatching.unassigned.delivery-notes', [
            $this->organisation->slug,
            $this->warehouse->slug,
            ...$query,
        ]));
        $response->assertOk();

        $ids = collect($response->viewData('page')['props']['data']['data'])->pluck('id');

        expect($ids->search($replacement->id))->not->toBeFalse()
            ->and($ids->search($replacement->id))->toBeLessThan($ids->search($plain->id));
    }
});

test('finishing a return only marks the still unhandled quantity as not returned (HELP-3194)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnItem         = $returnDeliveryNote->returnDeliveryNoteItem()->first();
    $returnItem->update(['total_expected_qty' => 2]);

    \App\Actions\GoodsIn\ReturnDeliveryNoteItem\UpsertReturnDeliveryNoteItemNotReturned::make()->action($returnItem, ['quantity' => 1]);
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNING]);

    request()->setUserResolver(fn () => $this->user);
    \App\Actions\GoodsIn\ReturnDeliveryNote\SetReturnedReturnDeliveryNote::make()->handle($returnDeliveryNote->refresh());

    expect((float) $returnItem->refresh()->total_item_not_returned)->toBe(2.0);
});

test('a return that needs no action can be finished without a refund or a replacement (HELP-3569)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);
    $order = $deliveryNote->orders()->first();
    \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($order, array_merge(\App\Models\Accounting\Invoice::factory()->definition(), [
        'billing_address' => new Address(Address::factory()->definition()),
    ]), strict: false);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);

    request()->setUserResolver(fn () => $this->user);
    $finished = \App\Actions\GoodsIn\ReturnDeliveryNote\SetDoneReturnDeliveryNote::make()->handle($returnDeliveryNote->refresh(), [
        'createRefund'      => false,
        'createReplacement' => false,
    ]);

    expect($finished->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::DONE)
        ->and($finished->refund_id)->toBeNull()
        ->and($finished->replacement_id)->toBeNull();
});

test('the returned returns list filters by date (AIKU-1AAC)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);
    $deliveryNote->shop->update(['is_aiku' => true]);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);

    $listedFor = function (string $between) use ($returnDeliveryNote) {
        $response = get(route('grp.org.warehouses.show.incoming.return_delivery_notes.state.returned', [
            $returnDeliveryNote->organisation->slug,
            $returnDeliveryNote->warehouse->slug,
        ]).'?between[date]='.$between);
        $response->assertOk();

        return collect($response->viewData('page')['props']['data']['data'])->pluck('reference')->contains($returnDeliveryNote->reference);
    };

    $today = now()->format('Ymd');
    expect($listedFor($today.'-'.$today))->toBeTrue()
        ->and($listedFor('20200101-20200102'))->toBeFalse();
});

test('finishing a return with a replacement needs a reason per replaced item and gives it to the replacement (HELP-4079)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);
    $deliveryNoteItem->transaction->update(['quantity_dispatched' => $deliveryNoteItem->transaction->quantity_ordered]);
    $order = $deliveryNote->orders()->first();
    \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($order, array_merge(\App\Models\Accounting\Invoice::factory()->definition(), [
        'billing_address' => new Address(Address::factory()->definition()),
    ]), strict: false);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);

    request()->setUserResolver(fn () => $this->user);
    $finishWithReason = fn (?string $reason) => \App\Actions\GoodsIn\ReturnDeliveryNote\SetDoneReturnDeliveryNote::make()->handle($returnDeliveryNote->refresh(), [
        'createRefund'      => false,
        'createReplacement' => true,
        'refundedData'      => [
            $deliveryNoteItem->transaction_id => [
                'delivery_note_items_id' => $deliveryNoteItem->id,
                'replaced_quantity'      => 1,
                'reason'                 => $reason,
            ],
        ],
    ]);

    expect(fn () => $finishWithReason(null))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($returnDeliveryNote->refresh()->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED);

    $finished = $finishWithReason(\App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemReplacementReasonEnum::DAMAGED_IN_TRANSIT->value);

    expect($finished->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::DONE)
        ->and($finished->replacement_id)->not->toBeNull()
        ->and(DeliveryNote::find($finished->replacement_id)->deliveryNoteItems()->first()->replacement_reason?->value)
        ->toBe(\App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemReplacementReasonEnum::DAMAGED_IN_TRANSIT->value);
});

test('a marketplace return is finished without a refund or a replacement, both are made on the marketplace (HELP-4270)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);
    $order = $deliveryNote->orders()->first();
    \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($order, array_merge(\App\Models\Accounting\Invoice::factory()->definition(), [
        'billing_address' => new Address(Address::factory()->definition()),
    ]), strict: false);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);
    $originalShopType = $order->shop->type;
    $order->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::EXTERNAL]);

    request()->setUserResolver(fn () => $this->user);
    $finish = fn (bool $refund, bool $replacement) => \App\Actions\GoodsIn\ReturnDeliveryNote\SetDoneReturnDeliveryNote::make()->handle($returnDeliveryNote->refresh(), [
        'createRefund'      => $refund,
        'createReplacement' => $replacement,
        'refundedData'      => [
            $deliveryNoteItem->transaction_id => [
                'delivery_note_items_id' => $deliveryNoteItem->id,
                'refund_amount'          => 1,
                'replaced_quantity'      => 1,
                'reason'                 => \App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemReplacementReasonEnum::DAMAGED_IN_TRANSIT->value,
            ],
        ],
    ]);

    expect(fn () => $finish(false, true))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $finish(true, false))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($returnDeliveryNote->refresh()->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED);

    $finished = $finish(false, false);
    $order->shop->update(['type' => $originalShopType]);

    expect($finished->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::DONE)
        ->and($finished->refund_id)->toBeNull()
        ->and($finished->replacement_id)->toBeNull();
});

test('customer services finish a return from the order shop without warehouse returns permissions (HELP-3569)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);
    $order = $deliveryNote->orders()->first();
    \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($order, array_merge(\App\Models\Accounting\Invoice::factory()->definition(), [
        'billing_address' => new Address(Address::factory()->definition()),
    ]), strict: false);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);

    $user = $this->adminGuest->getUser();
    setPermissionsTeamId($user->group_id);
    $originalRoles = $user->roles->pluck('name')->toArray();
    $finishReturn  = function () use ($user, $returnDeliveryNote) {
        Cache::tags('auth-user:'.$user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        actingAs($user->refresh());

        return $this->patch(route('grp.models.return_delivery_note.state.done', $returnDeliveryNote->id), [
            'createRefund'      => false,
            'createReplacement' => false,
        ]);
    };

    $user->syncRoles([]);
    $finishReturn()->assertForbidden();
    expect($returnDeliveryNote->refresh()->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED);

    $user->syncRoles([RolesEnum::getRoleName(RolesEnum::CUSTOMER_SERVICE_CLERK->value, $order->shop)]);
    $finishReturn()->assertSessionHasNoErrors();
    expect($returnDeliveryNote->refresh()->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::DONE);

    setPermissionsTeamId($user->group_id);
    $user->syncRoles($originalRoles);
    Cache::tags('auth-user:'.$user->id)->flush();
    actingAs($user->refresh());
});

test('a second return only covers what was not returned yet and waits for the first to finish (HELP-3194)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 3, 'quantity_returned' => 0]);
    $processReturn = fn () => \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote->refresh(), []);

    $firstReturn = $processReturn();
    expect($firstReturn->reference)->toBe($deliveryNote->reference.'-ret')
        ->and($processReturn)->toThrow(\Illuminate\Validation\ValidationException::class);

    $firstReturn->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);
    $deliveryNoteItem->update(['quantity_returned' => 2]);

    $secondReturn = $processReturn();
    expect($secondReturn->reference)->toBe($deliveryNote->reference.'-ret2')
        ->and((float) $secondReturn->returnDeliveryNoteItem()->first()->total_expected_qty)->toBe(1.0);

    $secondReturn->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);
    $deliveryNoteItem->update(['quantity_returned' => 3]);

    expect($processReturn)->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('cancelling with create return raises a cancellation return and leaves the picked stock off the shelf (HELP-2693)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    $pickingId         = $deliveryNoteItem->pickings()->first()->id;
    $originalReference = $deliveryNote->reference;

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote, $this->user, true, false, null, true);

    expect($cancelled->state)->toBe(DeliveryNoteStateEnum::CANCELLED)
        ->and($cancelled->is_returned)->toBeFalsy()
        ->and(\App\Models\Dispatching\Picking::find($pickingId))->not->toBeNull();

    $returnDeliveryNote = $cancelled->returnedDeliveryNote()->first();

    expect($returnDeliveryNote)->not->toBeNull()
        ->and($returnDeliveryNote->reference)->toBe($originalReference.'-cancel-pick')
        ->and($returnDeliveryNote->reference)->not->toContain('CANCELLED')
        ->and($returnDeliveryNote->type)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteTypeEnum::CANCELLATION)
        ->and($returnDeliveryNote->state)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RECEIVED)
        ->and((float)$returnDeliveryNote->returnDeliveryNoteItem()->first()->total_expected_qty)
        ->toBe((float)$deliveryNoteItem->refresh()->quantity_picked);
});

test('cancelling without create return keeps the legacy credit back (HELP-2693)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    $pickingId = $deliveryNoteItem->pickings()->first()->id;

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote, $this->user);

    expect($cancelled->state)->toBe(DeliveryNoteStateEnum::CANCELLED)
        ->and(\App\Models\Dispatching\Picking::find($pickingId))->toBeNull()
        ->and($cancelled->returnedDeliveryNote()->count())->toBe(0);
});

test('cancelling with nothing picked does not raise a return and still cancels (HELP-2693)', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this, 0);

    $deliveryNote->deliveryNoteItems()->update(['quantity_picked' => 0]);

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote->refresh(), $this->user, true, false, null, true);

    expect($cancelled->state)->toBe(DeliveryNoteStateEnum::CANCELLED)
        ->and($cancelled->returnedDeliveryNote()->count())->toBe(0);
});

test('putting away a cancellation return writes cancel picked, a real return writes return picked (HELP-2693)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $deliveryNoteItem->org_stock_id)->first();

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote, $this->user, true, false, null, true);

    $returnItem = $cancelled->returnedDeliveryNote()->first()->returnDeliveryNoteItem()->first();

    $sowing = \App\Actions\GoodsIn\Sowing\StoreSowing::make()->action($returnItem, $this->user, [
        'quantity'              => 1,
        'location_org_stock_id' => $locationOrgStock->id,
    ]);

    expect($sowing->orgStockMovement->type)
        ->toBe(\App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::CANCEL_PICKED);

    \App\Actions\GoodsIn\Sowing\DeleteSowing::make()->handle($sowing, $this->user);

    $reversal = \App\Models\Inventory\OrgStockMovement::where('org_stock_id', $deliveryNoteItem->org_stock_id)
        ->orderByDesc('id')->first();

    expect($reversal->type)->toBe(\App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::PICKED);
});

test('pickings only read as returned once the cancellation return is walked back (HELP-2693)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote, $this->user, true, false, null, true);

    $returnDeliveryNote = $cancelled->returnedDeliveryNote()->first();

    $isReturned = fn () => \App\Models\GoodsIn\ReturnDeliveryNoteItem::query()
        ->where('delivery_note_items_id', $deliveryNoteItem->id)
        ->whereHas(
            'returnDeliveryNote',
            fn ($query) => $query
                ->where('type', \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteTypeEnum::CANCELLATION)
                ->whereIn('state', [
                    \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED,
                    \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::DONE,
                ])
        )
        ->exists();

    expect($isReturned())->toBeFalse();

    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);

    expect($isReturned())->toBeTrue();
});

test('a cancelled delivery note row reports its pickings as returned to location (HELP-2693)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($deliveryNoteItem->id)->delete();

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote, $this->user, true, false, null, true);

    request()->setRouteResolver(fn () => (new Route('GET', 'test', []))->name('test'));

    $row = fn () => \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItems::make()
        ->handle($cancelled->refresh())
        ->first();

    expect((bool)$row()->is_returned_to_location)->toBeFalse();

    $cancelled->returnedDeliveryNote()->first()
        ->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNED]);

    expect((bool)$row()->is_returned_to_location)->toBeTrue();
});

test('sending the order again reuses the goods left on its cancellation return instead of taking them off the shelf twice (HELP-3329)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $deliveryNoteItem->org_stock_id)->first();
    $shelfAfterFirstPick = (float)$locationOrgStock->refresh()->quantity;
    expect($shelfAfterFirstPick)->toBe(90.0);

    $cancelled = \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()
        ->action($deliveryNote, $this->user, true, false, null, true);
    $returnItem = $cancelled->returnedDeliveryNote()->first()->returnDeliveryNoteItem()->first();

    $order           = $cancelled->orders()->first()->refresh();
    $newDeliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
    $newItem         = StoreDeliveryNoteItem::make()->action($newDeliveryNote, [
        'delivery_note_id'  => $newDeliveryNote->id,
        'org_stock_id'      => $deliveryNoteItem->org_stock_id,
        'transaction_id'    => $deliveryNoteItem->transaction_id,
        'quantity_required' => 6,
    ]);

    \App\Actions\Dispatching\DeliveryNote\ReusePicksFromCancelledDeliveryNote::make()->action($order, $newDeliveryNote);

    expect((float)$newItem->refresh()->quantity_picked)->toBe(6.0)
        ->and((float)$returnItem->refresh()->total_item_returned)->toBe(6.0)
        ->and($returnItem->is_handled)->toBeFalse()
        ->and((float)$locationOrgStock->refresh()->quantity)->toBe($shelfAfterFirstPick);
});

test('a return cannot be put back without a location, so no stock goes missing (HELP-3398)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 1]);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnItem         = $returnDeliveryNote->returnDeliveryNoteItem()->first();
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNING]);

    actingAs($this->user);

    $this->patchJson(route('grp.models.return_delivery_note_item.upsert_returned', $returnItem->id), ['quantity' => 1])
        ->assertJsonValidationErrors('message');
    $this->patchJson(route('grp.models.return_delivery_note_item.set_all_returned', $returnItem->id))
        ->assertJsonValidationErrors('message');

    expect($returnItem->sowings()->count())->toBe(0);
});

test('an open pack goes back into stock as the packets that came back (HELP-3449)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnItem         = $returnDeliveryNote->returnDeliveryNoteItem()->first();
    $returnItem->update(['total_expected_qty' => 2]);

    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $deliveryNoteItem->org_stock_id)->first();
    $returnDeliveryNote->update(['state' => \App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum::RETURNING]);

    actingAs($this->user);

    $this->patchJson(route('grp.models.return_delivery_note_item.upsert_returned', $returnItem->id), [
        'quantity'              => 23 / 12,
        'location_org_stock_id' => $locationOrgStock->id,
    ])->assertSessionHasNoErrors();

    request()->setUserResolver(fn () => $this->user);
    \App\Actions\GoodsIn\ReturnDeliveryNote\SetReturnedReturnDeliveryNote::make()->handle($returnDeliveryNote->refresh());

    $returnItem->refresh();

    expect(round((float) $returnItem->total_item_returned * 12))->toBe(23.0)
        ->and(round((float) $returnItem->total_item_not_returned * 12))->toBe(1.0)
        ->and(round((float) $returnItem->sowings()->first()->orgStockMovement->quantity * 12))->toBe(23.0);
});

test('web return items are handled only while the return is being returned, into a location of the same SKO, and a finished return is neither undone nor cancelled', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnItem         = $returnDeliveryNote->returnDeliveryNoteItem()->first();
    $returnItem->update(['total_expected_qty' => 2]);

    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $deliveryNoteItem->org_stock_id)->first();
    $otherOrgStock    = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE])));
    $otherSkoLink     = StoreLocationOrgStock::make()->action($otherOrgStock, $locationOrgStock->location, ['type' => LocationStockTypeEnum::STORING]);
    $item             = fn (string $action) => route("grp.models.return_delivery_note_item.$action", $returnItem->id);

    actingAs($this->user);

    $this->patchJson($item('upsert_returned'), ['quantity' => 1, 'location_org_stock_id' => $locationOrgStock->id])->assertJsonValidationErrors('message');
    $this->patchJson($item('set_all_damaged'))->assertJsonValidationErrors('message');
    expect($returnItem->sowings()->count())->toBe(0);

    $returnDeliveryNote->update(['state' => ReturnDeliveryNoteStateEnum::RETURNING]);

    $this->patchJson($item('upsert_returned'), ['quantity' => 1, 'location_org_stock_id' => $otherSkoLink->id])->assertJsonValidationErrors('message');
    $this->patchJson($item('upsert_returned'), ['quantity' => 3, 'location_org_stock_id' => $locationOrgStock->id])->assertJsonValidationErrors('message');
    expect($returnItem->sowings()->count())->toBe(0);

    $this->patchJson($item('upsert_returned'), ['quantity' => 1, 'location_org_stock_id' => $locationOrgStock->id])->assertSessionHasNoErrors();
    $this->patchJson($item('upsert_damaged'), ['quantity' => 1])->assertSessionHasNoErrors();
    expect((float) $returnItem->refresh()->total_item_returned)->toBe(1.0)
        ->and((float) $returnItem->total_item_damaged)->toBe(1.0);

    $put = $returnItem->sowings()->where('type', 'sow')->firstOrFail();
    $returnDeliveryNote->update(['state' => ReturnDeliveryNoteStateEnum::DONE]);

    $this->deleteJson(route('grp.models.sowing.delete', $put->id))->assertJsonValidationErrors('sowing');
    $this->patchJson(route('grp.models.return_delivery_note.state.cancel', $returnDeliveryNote->id))->assertJsonValidationErrors('message');
    expect($returnItem->sowings()->whereKey($put->id)->exists())->toBeTrue()
        ->and($returnDeliveryNote->refresh()->state)->toBe(ReturnDeliveryNoteStateEnum::DONE);

    $this->patchJson(route('grp.models.return_delivery_note.update', $returnDeliveryNote->id), ['handler_user_id' => 999999999])->assertJsonValidationErrors('handler_user_id');
    $this->patchJson(route('grp.models.return_delivery_note.update', $returnDeliveryNote->id), ['handler_user_id' => $this->user->id, 'state' => 'received', 'reference' => 'CHANGED'])
        ->assertSessionHasNoErrors();
    expect($returnDeliveryNote->refresh()->handler_user_id)->toBe($this->user->id)
        ->and($returnDeliveryNote->state)->toBe(ReturnDeliveryNoteStateEnum::DONE)
        ->and($returnDeliveryNote->reference)->not->toBe('CHANGED');
});

test('cancelling a picked line of a replacement takes its picks back and leaves the rest of the note alive (HELP-4265)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['type' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT]);

    $otherItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $deliveryNoteItem->org_stock_id,
        'transaction_id'    => $deliveryNoteItem->transaction_id,
        'quantity_required' => 5,
    ]);
    $pickingId = $deliveryNoteItem->pickings()->first()->id;

    actingAs($this->user);
    post(route('grp.models.delivery_note_item.cancel_from_replacement', $deliveryNoteItem->id))->assertSessionHasNoErrors()->assertRedirect();

    $deliveryNoteItem->refresh();

    expect(\App\Models\Dispatching\Picking::find($pickingId))->toBeNull()
        ->and((float)$deliveryNoteItem->quantity_picked)->toBe(0.0)
        ->and((float)$deliveryNoteItem->quantity_not_picked)->toBe((float)$deliveryNoteItem->quantity_required)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($otherItem->refresh()->pickings()->where('type', \App\Enums\Dispatching\Picking\PickingTypeEnum::NOT_PICK)->exists())->toBeFalse();

    $deliveryNote->deliveryNoteItems()->whereKeyNot($otherItem->id)->update(['quantity_not_picked' => DB::raw('quantity_required')]);

    expect(fn () => \App\Actions\Dispatching\DeliveryNoteItem\CancelReplacementDeliveryNoteItem::make()->handle($otherItem->refresh(), $this->user))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('lines of an order delivery note cannot be cancelled one by one (HELP-4265)', function () {
    [, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    actingAs($this->user);
    post(route('grp.models.delivery_note_item.cancel_from_replacement', $deliveryNoteItem->id))->assertForbidden();
});

test('cancelling a line of a picked replacement keeps the note picked and credits the picked stock back (HELP-4265)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['type' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT]);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($deliveryNoteItem->id)->delete();

    $otherItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $deliveryNoteItem->org_stock_id,
        'transaction_id'    => $deliveryNoteItem->transaction_id,
        'quantity_required' => 5,
    ]);
    StorePicking::make()->action($otherItem, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $deliveryNoteItem->org_stock_id)->first()->id,
        'quantity'              => 5,
    ]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);

    \App\Actions\Dispatching\DeliveryNoteItem\CancelReplacementDeliveryNoteItem::make()->handle($deliveryNoteItem, $this->user);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and((float)$deliveryNoteItem->refresh()->quantity_not_picked)->toBe(10.0)
        ->and((float)$otherItem->refresh()->quantity_picked)->toBe(5.0)
        ->and(\App\Models\Inventory\OrgStockMovement::where('parent_type', 'DeliveryNote')->where('parent_id', $deliveryNote->id)
            ->where('type', \App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum::CANCEL_PICKED)->exists())->toBeTrue();
});

test('cancelling a packed order raises a cancellation return instead of crediting the shelf (HELP-4734)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($deliveryNote);
    StorePacking::make()->action($deliveryNoteItem->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $pickingId        = $deliveryNoteItem->pickings()->where('type', \App\Enums\Dispatching\Picking\PickingTypeEnum::PICK)->first()->id;
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $deliveryNoteItem->org_stock_id)->first();
    $shelfQuantity    = (float)$locationOrgStock->quantity;

    \App\Actions\Ordering\Order\UpdateState\CancelOrder::make()->action($deliveryNote->orders()->first());

    $deliveryNote       = $deliveryNote->refresh();
    $returnDeliveryNote = $deliveryNote->returnedDeliveryNote()->first();

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::CANCELLED)
        ->and(\App\Models\Dispatching\Picking::find($pickingId))->not->toBeNull()
        ->and((float)$locationOrgStock->refresh()->quantity)->toBe($shelfQuantity)
        ->and($returnDeliveryNote)->not->toBeNull()
        ->and($returnDeliveryNote->type)->toBe(\App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteTypeEnum::CANCELLATION)
        ->and((float)$returnDeliveryNote->returnDeliveryNoteItem()->first()->total_expected_qty)
        ->toBe((float)$deliveryNoteItem->refresh()->quantity_picked);
});

test('cancelling a return numbers the reference after the cancelled returns already there (INI-292)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $item->update(['quantity_dispatched' => 2]);

    $first     = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $reference = $first->reference;
    expect(\App\Actions\GoodsIn\ReturnDeliveryNote\CancelReturnDeliveryNote::make()->handle($first)->reference)->toBe($reference.'-CANCELLED');

    [$otherDeliveryNote, $otherItem] = handlingDeliveryNoteWithPicking($this);
    $otherDeliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $otherItem->update(['quantity_dispatched' => 2]);
    $second = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($otherDeliveryNote, []);
    $second->update(['reference' => $reference]);
    expect(\App\Actions\GoodsIn\ReturnDeliveryNote\CancelReturnDeliveryNote::make()->handle($second->refresh())->reference)->toBe($reference.'-CANCELLED-2');
});

test('return item locations list the SKO locations of the return warehouse only (INI-292)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $item->update(['quantity_dispatched' => 2]);
    $sameWarehouseIds = $item->orgStock->locationOrgStocks()->pluck('id')->all();

    $otherWarehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, [
        'code' => 'W'.substr(uniqid(), -6),
        'name' => 'Other return warehouse',
    ]);
    StoreLocationOrgStock::make()->action(
        orgStock: $item->orgStock,
        location: StoreLocation::make()->action($otherWarehouse, Location::factory()->definition()),
        modelData: ['quantity' => 50, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $rows = \App\Http\Resources\Procurement\ReturnDeliveryNoteItemsResource::collection(
        \App\Actions\GoodsIn\ReturnDeliveryNoteItem\IndexReturnDeliveryNoteItems::run($returnDeliveryNote)
    )->resolve();

    expect(collect($rows[0]['locations'])->pluck('id')->all())->toBe($sameWarehouseIds);
});

test('cancelling with create return writes no not pick for a fully picked line and one for the remainder of a partly picked line (INI-291)', function () {
    [$fullNote, $fullItem]       = handlingDeliveryNoteWithPicking($this);
    [$partialNote, $partialItem] = handlingDeliveryNoteWithPicking($this, 4);

    CancelDeliveryNote::make()->action($fullNote, $this->user, true, false, null, true);
    CancelDeliveryNote::make()->action($partialNote, $this->user, true, false, null, true);

    $notPicks = fn (DeliveryNoteItem $item) => $item->pickings()->where('type', \App\Enums\Dispatching\Picking\PickingTypeEnum::NOT_PICK)->get();

    $partialNotPicks = $notPicks($partialItem);

    expect($notPicks($fullItem))->toHaveCount(0)
        ->and($partialNotPicks)->toHaveCount(1)
        ->and((float)$partialNotPicks->first()->quantity)->toBe(6.0)
        ->and($partialNotPicks->first()->not_picked_reason)->toBe(\App\Enums\Dispatching\Picking\PickingNotPickedReasonEnum::CANCELLED_BY_CUSTOMER);
});

test('return all puts every item still to do back into its default location (HELP-4957)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $deliveryNoteItem->update(['quantity_dispatched' => 2]);

    $returnDeliveryNote = \App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote::make()->handle($deliveryNote, []);
    $returnItem         = $returnDeliveryNote->returnDeliveryNoteItem()->first();
    $returnItem->update(['total_expected_qty' => 2]);
    $locationOrgStock = \App\Models\Inventory\LocationOrgStock::where('org_stock_id', $deliveryNoteItem->org_stock_id)->first();
    $route            = route('grp.models.return_delivery_note.return_all_items', $returnDeliveryNote->id);

    actingAs($this->user);

    $this->patchJson($route)->assertJsonValidationErrors('message');
    expect($returnItem->sowings()->count())->toBe(0);

    $returnDeliveryNote->update(['state' => ReturnDeliveryNoteStateEnum::RETURNING]);
    $this->patch($route, [], ['X-Inertia' => 'true'])->assertRedirect()->assertSessionHasNoErrors();

    $returnItem->refresh();
    expect((float) $returnItem->total_item_returned)->toBe(2.0)
        ->and($returnItem->is_handled)->toBeTrue()
        ->and($returnItem->sowings()->first()->location_id)->toBe($locationOrgStock->location_id);
});
