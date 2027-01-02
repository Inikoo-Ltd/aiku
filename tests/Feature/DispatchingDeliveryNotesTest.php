<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Shop\External\Faire\GetSpecificFaireOrder;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateDeliveryNotesState;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItems;
use App\Actions\Dispatching\DeliveryNote\CalculateDeliveryNotePercentage;
use App\Actions\Dispatching\DeliveryNote\DeleteDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateDispatchTotals;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePacker;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePickedBays;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePicker;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateWaitingItems;
use App\Actions\Dispatching\DeliveryNote\SetScanToPickDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\SetTempPickerToDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartHandlingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToInQueue;
use App\Actions\Dispatching\Packing\StorePacking;
use App\Actions\Dispatching\PickingSession\AutoFinishPackingPickingSession;
use App\Actions\Dispatching\PickingSession\CalculatePickingSessionPicks;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\PickingSession\UpdatePickingSession;
use App\Actions\Dispatching\Picking\StoreNotPickPicking;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Picking\UpdatePicking;
use App\Actions\Dispatching\Shipment\FetchShipmentLabel;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipment\StoreShipmentFromFaire;
use App\Actions\Dispatching\Shipment\UpdateShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dispatching\Shipper\UpdateShipper;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\Stock\UpdateStock;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Ordering\Order\UI\ShowOrder;
use App\Actions\Ordering\Order\UpdateOrderPremiumDispatch;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Actions\SysAdmin\Organisation\UpdateOrganisation;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\PickingSession\PickingSessionStateEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Enums\UI\Dispatch\DeliveryNoteTabsEnum;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Catalogue\HistoricAsset;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Dispatching\Packing;
use App\Models\Dispatching\Picking;
use App\Models\Dispatching\Shipment;
use App\Models\Dispatching\Shipper;
use App\Models\Goods\Stock;
use App\Models\Helpers\Address;
use App\Models\Helpers\Country;
use App\Models\Inventory\Location;
use App\Models\Inventory\PickingSession;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

require_once __DIR__.'/../Support/DispatchingHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    setUpDispatchingTest($this);
});

test('create shipper', function () {
    $arrayData = [
        'code'     => 'ABC',
        'name'     => 'ABC Shipping',
        'trade_as' => 'abc'
    ];

    $createdShipper = StoreShipper::make()->action($this->organisation, $arrayData);
    expect($createdShipper->code)->toBe($arrayData['code']);

    return $createdShipper;
});

test('update shipper', function ($createdShipper) {
    $arrayData = [
        'code' => 'DEF',
        'name' => 'DEF Movers'
    ];

    $updatedShipper = UpdateShipper::make()->action($createdShipper, $arrayData);

    expect($updatedShipper->code)->toBe($arrayData['code']);
})->depends('create shipper');

test('set shipper api credentials from the command', function ($createdShipper) {
    $originalApiSettings = $createdShipper->only(['api_shipper', 'settings']);

    $this->artisan('shipper:api_credentials', ['shipper' => $createdShipper->slug, 'api_shipper' => 'dpd-gb'])
        ->expectsQuestion('Access token (paste the value, JSON for dpd-gb)', '{"username":"u","password":"p","account":"1"}')
        ->assertExitCode(0);

    $createdShipper->refresh();

    expect($createdShipper->api_shipper)->toBe('dpd-gb')
        ->and($createdShipper->settings['access_token'])->toEqual(['username' => 'u', 'password' => 'p', 'account' => '1']);

    $this->artisan('shipper:api_credentials', ['shipper' => $createdShipper->slug, 'api_shipper' => 'royal-mail-gb', '--service-code' => 'tpn24'])
        ->expectsQuestion('Access token (paste the value, JSON for dpd-gb)', 'rm-key')
        ->assertExitCode(0);

    expect($createdShipper->refresh()->api_shipper)->toBe('royal-mail-gb')
        ->and($createdShipper->settings['access_token'])->toBe('rm-key')
        ->and($createdShipper->settings['service_code'])->toBe('TPN24')
        ->and($createdShipper->settings)->not->toHaveKey('shipping_account_name');

    $createdShipper->update($originalApiSettings);
})->depends('create shipper');

test('create delivery note', function () {
    $arrayData = [
        'reference'        => 'A123456',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id
    ];

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, $arrayData);
    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($deliveryNote->reference)->toBe($arrayData['reference']);


    return $deliveryNote;
});

test('update delivery note', function ($lastDeliveryNote) {
    $arrayData = [
        'reference' => 'A2321321',
        'state'     => DeliveryNoteStateEnum::HANDLING,
        'email'     => 'test@email.com',
        'phone'     => '+62081353890000',
        'date'      => date('Y-m-d')
    ];

    $updatedDeliveryNote = UpdateDeliveryNote::make()->action($lastDeliveryNote, $arrayData);

    expect($updatedDeliveryNote->reference)->toBe($arrayData['reference']);
})->depends('create delivery note');

test('create delivery note item', function (DeliveryNote $deliveryNote) {
    /** @var HistoricAsset $historicAsset */
    $historicAsset = HistoricAsset::find(1);

    $stock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $stock    = UpdateStock::make()->action($stock, [
        'state' => StockStateEnum::ACTIVE
    ]);
    $orgStock = StoreOrgStock::make()->action($this->organisation, $stock);
    /** @var Transaction $transaction */
    $transaction = $this->order->transactions()->first();

    $deliveryNoteData = [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 10
    ];

    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, $deliveryNoteData);

    expect($deliveryNoteItem->delivery_note_id)->toBe($deliveryNoteData['delivery_note_id']);

    return $deliveryNoteItem;
})->depends('create delivery note');

test('remove delivery note', function ($deliveryNote) {
    $success = DeleteDeliveryNote::make()->handle($deliveryNote, []);

    $this->assertModelExists($deliveryNote);

    return $success;
})->depends('create delivery note', 'create delivery note item');

test('create second delivery note', function () {
    expect($this->order->state)->toBe(OrderStateEnum::SUBMITTED);


    $deliveryNote = SendOrderToWarehouse::make()->action($this->order, [
        'warehouse_id' => $this->warehouse->id,
    ]);
    $this->order->refresh();
    /** The tests below build this note's lines themselves */
    $deliveryNote->deliveryNoteItems()->delete();

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($deliveryNote->state)->toBe(DeliveryNoteStateEnum::UNASSIGNED)
        ->and($this->order->state)->toBe(OrderStateEnum::IN_WAREHOUSE);


    return $deliveryNote;
});

test('create second delivery note item', function (DeliveryNote $deliveryNote) {
    $stock       = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $stock       = UpdateStock::make()->action($stock, [
        'state' => StockStateEnum::ACTIVE
    ]);
    $orgStock    = StoreOrgStock::make()->action($this->organisation, $stock);
    $transaction = $this->order->transactions()->first();

    $deliveryNoteData = [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 10
    ];

    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, $deliveryNoteData);
    $deliveryNote->refresh();
    expect($deliveryNoteItem->delivery_note_id)->toBe($deliveryNoteData['delivery_note_id'])
        ->and($deliveryNote->deliveryNoteItems()->count())->toBe(1);

    return $deliveryNoteItem;
})->depends('create second delivery note');

test('create more delivery note item', function (DeliveryNote $deliveryNote) {

    $productData = array_merge(
        Product::factory()->definition(),
        [
            'trade_units' => [
                [
                    'id'       => $this->tradeUnit[1]->id,
                    'quantity' => 2
                ]
            ],
            'price'       => 200,
        ]
    );
    $product    = StoreProduct::make()->action(
        $this->product->family,
        $productData
    );



    $stock       = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $stock       = UpdateStock::make()->action($stock, [
        'state' => StockStateEnum::ACTIVE
    ]);
    $orgStock    = StoreOrgStock::make()->action($this->organisation, $stock);
    $transaction = StoreTransaction::make()->action($this->order, $product->currentHistoricProduct, Transaction::factory()->definition());

    $deliveryNoteData = [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 15
    ];

    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, $deliveryNoteData);
    $deliveryNote->refresh();
    expect($deliveryNoteItem->delivery_note_id)->toBe($deliveryNoteData['delivery_note_id'])
        ->and($deliveryNote->deliveryNoteItems()->count())->toBe(2);

    return $deliveryNoteItem;
})->depends('create second delivery note');

test('update second delivery note state to in queue', function (DeliveryNote $deliveryNote) {
    $order = $deliveryNote->orders()->first();
    expect($order->state)->toBe(OrderStateEnum::IN_WAREHOUSE);

    $deliveryNote = UpdateDeliveryNoteStateToInQueue::make()->action($deliveryNote, $this->user);

    $deliveryNote->refresh();

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($deliveryNote->picker_user_id)->toBe($this->user->id)
        ->and($deliveryNote->state)->toBe(DeliveryNoteStateEnum::QUEUED);

    return $deliveryNote;
})->depends('create second delivery note');

test('update second delivery note state to handling', function (DeliveryNote $deliveryNote) {
    $deliveryNote = StartHandlingDeliveryNote::make()->action($deliveryNote, $this->user);

    $deliveryNote->refresh();

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($deliveryNote->picker_user_id)->toBe($this->user->id)
        ->and($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING);

    return $deliveryNote;
})->depends('update second delivery note state to in queue');

test('store picking', function (DeliveryNote $deliveryNote) {
    $location         = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $deliveryNoteItem = $deliveryNote->deliveryNoteItems->first();
    $locationOrgStock = StoreLocationOrgStock::make()->action(orgStock: $deliveryNoteItem->orgStock, location: $location, modelData: [
        'quantity'   => 100,
        'type'       => LocationStockTypeEnum::PICKING,
        'fetched_at' => now(),
    ], strict: false);

    expect($deliveryNoteItem)->toBeInstanceOf(DeliveryNoteItem::class);

    $picking = StorePicking::make()->action(
        $deliveryNoteItem,
        $this->user,
        [
            'picker_user_id'        => $this->user->id,
            'location_org_stock_id' => $locationOrgStock->id,
            'quantity'              => 5,

        ]
    );

    expect($picking)->toBeInstanceOf(Picking::class)
        ->and(intval($picking->quantity))->toBe(5)
        ->and(intval($picking->deliveryNoteItem->quantity_picked))->toBe(5)
        ->and($picking->deliveryNoteItem->is_handled)->toBeFalse()
        ->and($picking->location_id)->toBe($locationOrgStock->location_id)
        ->and($picking->last_picked_at)->not->toBeNull();

    $picking->refresh();

    return $picking;
})->depends('update second delivery note state to in queue');

test('cannot pick from location without stock', function (Picking $picking) {
    $deliveryNoteItem  = $picking->deliveryNoteItem;
    $emptyLocation     = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $emptyLocationOrgStock = StoreLocationOrgStock::make()->action(
        orgStock: $deliveryNoteItem->orgStock,
        location: $emptyLocation,
        modelData: [
            'quantity'   => 0,
            'type'       => LocationStockTypeEnum::PICKING,
            'fetched_at' => now(),
        ],
        strict: false
    );

    expect(fn () => StorePicking::make()->action($deliveryNoteItem, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $emptyLocationOrgStock->id,
        'quantity'              => 5,
    ]))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    expect(intval($deliveryNoteItem->refresh()->quantity_picked))->toBe(5)
        ->and((float)$emptyLocationOrgStock->refresh()->quantity)->toBe(0.0);
})->depends('store picking');

test('update picking', function (Picking $picking) {
    $picking = UpdatePicking::make()->action($picking, [
        'quantity' => 10
    ]);

    $picking->refresh();

    expect($picking)->toBeInstanceOf(Picking::class)
        ->and(intval($picking->quantity))->toBe(10)
        ->and(intval($picking->deliveryNoteItem->quantity_picked))->toBe(10)
        ->and($picking->deliveryNoteItem->is_handled)->toBeTrue();

    $picking->refresh();

    return $picking;
})->depends('store picking');

test('pack item', function (Picking $picking) {
    $deliveryNoteItem = $picking->deliveryNoteItem;

    $packing = StorePacking::make()->action($deliveryNoteItem, $this->user, [
    ]);

    $packing->refresh();

    expect($packing)->toBeInstanceOf(Packing::class)
        ->and(intval($packing->quantity))->toBe(10)
        ->and(intval($packing->deliveryNoteItem->quantity_packed))->toBe(10)
        ->and($packing->deliveryNoteItem->is_packed)->toBeTrue()
        ->and($packing->queued_at)->not->toBeNull()
        ->and($packing->packing_at)->not->toBeNull()
        ->and($packing->done_at)->not->toBeNull()
        ->and($packing->done_at->gte($packing->packing_at))->toBeTrue()
        ->and($packing->packing_at->gte($packing->queued_at))->toBeTrue();

    $packing->refresh();

    return $packing;
})->depends('update picking');

test('store second picking', function (DeliveryNote $deliveryNote) {
    $location         = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $deliveryNoteItem = $deliveryNote->deliveryNoteItems->skip(1)->first();
    $locationOrgStock = StoreLocationOrgStock::make()->action(
        orgStock: $deliveryNoteItem->orgStock,
        location: $location,
        modelData: [
            'quantity'   => 150,
            'type'       => LocationStockTypeEnum::PICKING,
            'fetched_at' => now(),
        ],
        strict: false
    );

    expect($deliveryNoteItem)->toBeInstanceOf(DeliveryNoteItem::class);
    $picking = StorePicking::make()->action($deliveryNoteItem, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => 5,

    ]);

    expect($picking)->toBeInstanceOf(Picking::class)
        ->and(intval($picking->quantity))->toBe(5)
        ->and(intval($picking->deliveryNoteItem->quantity_picked))->toBe(5)
        ->and($picking->deliveryNoteItem->is_handled)->toBeFalse()
        ->and($picking->location_id)->toBe($locationOrgStock->location_id);

    $picking->refresh();

    return $picking;
})->depends('update second delivery note state to in queue');

test('set remaining quantity to not picked (2nd picking)', function (Picking $picking) {
    $deliveryNoteItem = $picking->deliveryNoteItem;
    $picking          = StoreNotPickPicking::make()->action($deliveryNoteItem, $this->user, [
    ]);

    expect($picking)->toBeInstanceOf(Picking::class)
        ->and(intval($picking->quantity))->toBe(10)
        ->and(intval($picking->deliveryNoteItem->quantity_picked))->toBe(5)
        ->and(intval($picking->deliveryNoteItem->quantity_not_picked))->toBe(10)
        ->and($picking->deliveryNoteItem->is_handled)->toBeTrue();

    $order       = $picking->deliveryNote->orders()->first()->refresh();
    $transaction = $picking->deliveryNoteItem->transaction;
    $notPicked   = ShowOrder::make()->getOrderBoxStats($order)['products']['not_picked'];
    expect($order->state)->toBe(OrderStateEnum::HANDLING)
        ->and($notPicked['amount'])->toBe(round($transaction->net_amount * $picking->deliveryNoteItem->quantity_not_picked / $picking->deliveryNoteItem->quantity_required * (1 + $order->tax_amount / $order->net_amount), 2))
        ->and($notPicked['expected_return'])->toBe(round(min($notPicked['amount'], max(0, $order->payment_amount - ($order->total_amount - $notPicked['amount']))), 2));

    $picking->refresh();

    return $picking;
})->depends('store second picking');

test('packing blocked while an item waits for warehouse or crm', function (Picking $picking) {
    $deliveryNote     = $picking->deliveryNote;
    $deliveryNoteItem = $picking->deliveryNoteItem;

    $deliveryNoteItem->update(['quantity_waiting_warehouse' => 1]);

    expect(fn () => UpdateDeliveryNoteStatePacked::make()->action($deliveryNote, $this->user))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    $deliveryNoteItem->update(['quantity_waiting_warehouse' => 0]);
    expect($deliveryNote->refresh()->state)->not->toBe(DeliveryNoteStateEnum::PACKED);
})->depends('set remaining quantity to not picked (2nd picking)');

test('Set Delivery Note state to Packed', function (Picking $picking) {
    $deliveryNote = $picking->deliveryNote;

    $order = $deliveryNote->orders()->first();
    expect($order->state)->toBe(OrderStateEnum::HANDLING);

    $deliveryNoteItem = $picking->deliveryNoteItem;

    giveParcelDimensions($deliveryNote);
    $packedDeliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote, $this->user);

    $packedDeliveryNote->refresh();
    $deliveryNoteItem->refresh();

    expect($packedDeliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($packedDeliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKED)
        ->and($deliveryNoteItem->state)->toBe(DeliveryNoteItemStateEnum::PACKED)
        ->and(intval($deliveryNoteItem->quantity_packed))->toBe(5);

    return $packedDeliveryNote;
})->depends('set remaining quantity to not picked (2nd picking)');

test('create shipment', function ($deliveryNote, $shipper) {
    $arrayData = [
        'tracking' => 'AAA'
    ];

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, $arrayData);
    expect($shipment)->toBeInstanceOf(Shipment::class)
        ->and($shipment->tracking)->toBe($arrayData['tracking']);

    return $shipment;
})->depends('create delivery note', 'create shipper');

test('getting the shipment from faire before faire has one sets up nothing', function (DeliveryNote $deliveryNote) {
    GetSpecificFaireOrder::shouldRun()->andReturn(['id' => 'bo_test']);

    expect(StoreShipmentFromFaire::make()->handle($deliveryNote))->toBeNull();
})->depends('create second delivery note');

test('a faire shipment without a label bought on faire is recorded', function (DeliveryNote $deliveryNote) {
    GetSpecificFaireOrder::shouldRun()->andReturn(['id' => 'bo_test', 'shipments' => [
        ['id' => 'sh_test', 'carrier' => 'UPS', 'tracking_code' => '1Z999', 'shipping_label_url' => null],
    ]]);

    $shipment = StoreShipmentFromFaire::make()->handle($deliveryNote);
    expect($shipment->tracking)->toBe('1Z999')
        ->and($shipment->combined_label_url)->toBeNull();

    $deliveryNote->shipments()->detach($shipment->id);
    $shipment->delete();
    Shipper::where('code', 'UPS-faire')->delete();
})->depends('create second delivery note');

test('a faire shipment without a tracking code is left for later, HELP-4759', function (DeliveryNote $deliveryNote) {
    GetSpecificFaireOrder::shouldRun()->andReturn(['id' => 'bo_test', 'shipments' => [
        ['id' => 'sh_no_tracking', 'carrier' => 'UPS', 'tracking_code' => null, 'shipping_label_url' => 'https://faire.test/label.pdf'],
    ]]);

    expect(StoreShipmentFromFaire::make()->handle($deliveryNote))->toBeNull()
        ->and($deliveryNote->shipments()->count())->toBe(0);
})->depends('create second delivery note');

test('packing an externally shipped faire note is not undone when faire fails, HELP-4759', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote   = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote   = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    $deliveryNote->updateQuietly(['is_shipping_by_external' => true]);

    $originalEngine = $deliveryNote->shop->engine;
    $deliveryNote->shop->updateQuietly(['engine' => \App\Enums\Catalogue\Shop\ShopEngineEnum::FAIRE]);

    try {
        StoreShipmentFromFaire::shouldRun()->andThrow(new \RuntimeException('Faire is down'));

        giveParcelDimensions($deliveryNote);
        $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

        expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKED)
            ->and($deliveryNote->shipments()->count())->toBe(0);
    } finally {
        $deliveryNote->shop->updateQuietly(['engine' => $originalEngine]);
    }
});

test('a label the platform already bought is recorded even when a shipping rule locks another shipper', function (DeliveryNote $deliveryNote, Shipper $shipper) {
    $lockedShipper = StoreShipper::make()->action($this->organisation, ['code' => 'LOCK', 'name' => 'Locked Shipping', 'trade_as' => 'lock']);
    $rule          = \App\Models\Catalogue\PreferredShipping::create([
        'group_id'        => $deliveryNote->group_id,
        'organisation_id' => $deliveryNote->organisation_id,
        'shop_id'         => $deliveryNote->shop_id,
        'shipper_id'      => $lockedShipper->id,
        'trade_scope'     => StoreShipment::make()->tradeScopeForShopType($deliveryNote->shop->type),
        'important'       => true,
    ]);

    $user          = $this->adminGuest->getUser();
    $originalRoles = $user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($user, [RolesEnum::getRoleName('dispatch-clerk', $this->warehouse)]);

    request()->setUserResolver(fn () => $user);
    expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'BBB']))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'locked by the shipping rules');

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'CCC', 'combined_label_url' => 'https://example.com/label.pdf']);
    expect($shipment->shipper_id)->toBe($shipper->id);

    $deliveryNote->shipments()->detach($shipment->id);
    $shipment->delete();
    $rule->delete();
    $lockedShipper->delete();
    request()->setUserResolver(fn () => null);
    actingAsUserWithRoles($user, $originalRoles);
})->depends('create second delivery note', 'create shipper');

test('customer services can override a shipping rule lock to record the carrier the parcel left with', function (DeliveryNote $deliveryNote, Shipper $shipper) {
    $lockedShipper = StoreShipper::make()->action($this->organisation, ['code' => 'LCS', 'name' => 'Locked For CS', 'trade_as' => 'lcs']);
    $rule          = \App\Models\Catalogue\PreferredShipping::create([
        'group_id'        => $deliveryNote->group_id,
        'organisation_id' => $deliveryNote->organisation_id,
        'shop_id'         => $deliveryNote->shop_id,
        'shipper_id'      => $lockedShipper->id,
        'trade_scope'     => StoreShipment::make()->tradeScopeForShopType($deliveryNote->shop->type),
        'important'       => true,
    ]);

    $user          = $this->adminGuest->getUser();
    $originalRoles = $user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($user, [
        RolesEnum::getRoleName('dispatch-clerk', $this->warehouse),
        RolesEnum::getRoleName('customer-service-clerk', $deliveryNote->shop),
    ]);
    request()->setUserResolver(fn () => $user);

    expect($deliveryNote->canOverrideShipperRuleBy($user))->toBeTrue();

    $orderPageNote = collect(ShowOrder::make()->getOrderBoxStats($deliveryNote->orders()->first())['delivery_notes'])->firstWhere('id', $deliveryNote->id);
    expect($orderPageNote['shipper_directive']['locked_shipper_id'])->toBe($lockedShipper->id)
        ->and($orderPageNote['shipper_directive']['can_override_lock'])->toBeTrue();

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'DHL-IT-1']);
    expect($shipment->shipper_id)->toBe($shipper->id);

    $deliveryNote->shipments()->detach($shipment->id);
    $shipment->delete();
    $rule->delete();
    $lockedShipper->delete();
    request()->setUserResolver(fn () => null);
    actingAsUserWithRoles($user, $originalRoles);
})->depends('create second delivery note', 'create shipper');

test('a priority-only shipping rule applies only to priority delivery notes of its shop', function (DeliveryNote $deliveryNote) {
    $priorityShipper = StoreShipper::make()->action($this->organisation, ['code' => 'PRIO', 'name' => 'Priority Shipping', 'trade_as' => 'prio']);
    $rule            = \App\Models\Catalogue\PreferredShipping::create([
        'group_id'        => $deliveryNote->group_id,
        'organisation_id' => $deliveryNote->organisation_id,
        'shop_id'         => $deliveryNote->shop_id,
        'shipper_id'      => $priorityShipper->id,
        'trade_scope'     => StoreShipment::make()->tradeScopeForShopType($deliveryNote->shop->type),
        'important'       => true,
        'priority_only'   => true,
    ]);
    $wasPremium = $deliveryNote->is_premium_dispatch;

    $deliveryNote->update(['is_premium_dispatch' => false]);
    expect(StoreShipment::make()->findPreferredShippingRule($deliveryNote->refresh())?->id)->not->toBe($rule->id);

    $deliveryNote->update(['is_premium_dispatch' => true]);
    expect(StoreShipment::make()->findPreferredShippingRule($deliveryNote->refresh())?->id)->toBe($rule->id);

    $deliveryNote->update(['is_premium_dispatch' => $wasPremium]);
    $rule->delete();
    $priorityShipper->delete();
})->depends('create second delivery note');

test('each destination of a shop priority set can have its own locked shipping rule', function (DeliveryNote $deliveryNote) {
    $organisation  = $deliveryNote->organisation;
    $lockedShipper = StoreShipper::make()->action($organisation, ['code' => 'LCK2', 'name' => 'Locked Destinations', 'trade_as' => 'lck2']);
    $countryIds    = Country::where('status', true)->orderBy('id')->limit(2)->pluck('id');
    $existingRows  = $organisation->preferredShippings()->get()->map(fn ($rule) => $rule->only(['id', 'shipper_id', 'shop_id', 'country_id', 'postcode', 'important', 'priority_only', 'trade_scope', 'min_weight', 'max_weight']))->all();

    $lockedRule = fn (int $countryId) => [
        'shipper_id'    => $lockedShipper->id,
        'shop_id'       => $deliveryNote->shop_id,
        'country_id'    => $countryId,
        'important'     => true,
        'priority_only' => true,
        'trade_scope'   => 'b2b',
    ];

    UpdateOrganisation::make()->action($organisation, ['preferred_shipping' => [...$existingRows, $lockedRule($countryIds[0]), $lockedRule($countryIds[1])]]);
    expect($organisation->preferredShippings()->where('shipper_id', $lockedShipper->id)->where('important', true)->count())->toBe(2);

    expect(fn () => UpdateOrganisation::make()->action($organisation, ['preferred_shipping' => [...$existingRows, $lockedRule($countryIds[0]), $lockedRule($countryIds[0])]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Only one rule per destination');

    UpdateOrganisation::make()->action($organisation, ['preferred_shipping' => $existingRows]);
    $lockedShipper->delete();
})->depends('create second delivery note');

test('a shipping rule with a volumetric number counts a light parcel in a big box at its size', function (DeliveryNote $deliveryNote) {
    $organisation = $deliveryNote->organisation;
    $sizeShipper  = StoreShipper::make()->action($organisation, ['code' => 'VOLU', 'name' => 'Charges By Size', 'trade_as' => 'volu']);
    $existingRows = $organisation->preferredShippings()->get()->map(fn ($rule) => $rule->only(['id', 'shipper_id', 'shop_id', 'country_id', 'postcode', 'important', 'priority_only', 'trade_scope', 'min_weight', 'max_weight', 'volumetric_divisor']))->all();
    $before       = $deliveryNote->only(['weight', 'parcels']);

    $sizeRule = fn (int $volumetricDivisor) => [
        'shipper_id'         => $sizeShipper->id,
        'shop_id'            => $deliveryNote->shop_id,
        'important'          => true,
        'trade_scope'        => StoreShipment::make()->tradeScopeForShopType($deliveryNote->shop->type),
        'max_weight'         => 2000,
        'volumetric_divisor' => $volumetricDivisor,
    ];

    UpdateOrganisation::make()->action($organisation, ['preferred_shipping' => [...$existingRows, $sizeRule(6000)]]);
    expect($organisation->preferredShippings()->where('shipper_id', $sizeShipper->id)->value('volumetric_divisor'))->toBe(6000);

    $deliveryNote->update(['weight' => 1140, 'parcels' => [['weight' => null, 'dimensions' => [20, 15, 15]]]]);
    expect(StoreShipment::make()->findPreferredShipperId($deliveryNote->refresh()))->toBe($sizeShipper->id);

    $deliveryNote->update(['parcels' => [['weight' => null, 'dimensions' => [5, 5, 5]]]]);
    expect(StoreShipment::make()->findPreferredShipperId($deliveryNote->refresh()))->toBe($sizeShipper->id);

    $deliveryNote->update(['parcels' => [['weight' => null, 'dimensions' => [47, 32, 31]]]]);
    expect(StoreShipment::make()->findPreferredShipperId($deliveryNote->refresh()))->not->toBe($sizeShipper->id);

    expect(fn () => UpdateOrganisation::make()->action($organisation, ['preferred_shipping' => [...$existingRows, $sizeRule(6)]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    UpdateOrganisation::make()->action($organisation, ['preferred_shipping' => $existingRows]);
    $deliveryNote->update($before);
    $sizeShipper->delete();
})->depends('create second delivery note');

test('update shipment', function ($lastShipment) {
    $arrayData = [
        'reference' => 'BBB'
    ];

    $shipment = UpdateShipment::make()->action($lastShipment, $arrayData);

    expect($shipment->reference)->toBe($arrayData['reference']);
})->depends('create shipment');

test('fetch shipment label refills an empty apc label', function ($lastShipment) {
    $lastShipment->shipper->update(['api_shipper' => 'apc-gb']);
    $lastShipment->update([
        'label'        => '',
        'api_response' => ['Orders' => ['Order' => ['OrderNumber' => '000000003884234503']]],
    ]);

    config(['app.sandbox.shipper_apc_token' => 'token']);

    Http::fake([
        '*/Orders/000000003884234503.json' => Http::response(['Orders' => ['Order' => ['Label' => ['Content' => 'TEST-LABEL']]]]),
    ]);

    $shipment = FetchShipmentLabel::run($lastShipment);

    expect($shipment->refresh()->label)->toBe('TEST-LABEL');
})->depends('create shipment');

test("UI Index dispatching delivery-notes", function () {
    $this->withoutExceptionHandling();

    $response = get(
        route("grp.org.warehouses.show.dispatching.delivery-notes", [
            $this->organisation->slug,
            $this->warehouse->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Dispatching/DeliveryNotes")
            ->where("title", 'Delivery notes')
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page
                    ->where("title", "Delivery notes")
                    ->etc()
            )
            ->has("data");
    });
});

test("UI Index dispatching waiting items", function () {
    $this->withoutExceptionHandling();

    $response = get(
        route("grp.org.warehouses.show.dispatching.waiting_items", [
            $this->organisation->slug,
            $this->warehouse->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Dispatching/WaitingDeliveryNoteItems")
            ->where("title", 'Waiting items acme')
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page
                    ->where("title", "Waiting items")
                    ->etc()
            )
            ->has("tabs");
    });
});

test("UI Index dispatching show delivery-notes", function (DeliveryNote $deliveryNote) {
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.dispatching.delivery_notes.show", [
            $deliveryNote->organisation->slug,
            $deliveryNote->warehouse->slug,
            $deliveryNote->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($deliveryNote) {
        $page
            ->component("Org/Dispatching/DeliveryNote")
            ->where("title", 'Delivery note 123456')
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page
                    ->where("title", $deliveryNote->reference)
                    ->where("model", 'Delivery Note')
                    ->etc()
            )
            ->has('delivery_note')
            ->has("timelines")
            ->has("box_stats")
            ->missing("box_stats.address.options.countriesAddressData")
            ->missing("box_stats.shipping_fields.address.options")
            ->has("address.delivery")
            ->missing("address.options")
            ->has("routes")
            ->has(DeliveryNoteTabsEnum::ITEMS->value)
            ->has("tabs");
    });
})->depends('create second delivery note');

test('UI get section route dispatching show', function () {
    $deliveryNote = DeliveryNote::first();

    $sectionScope = GetSectionRoute::make()->handle('grp.org.warehouses.show.dispatching.delivery_notes.show', [
        'organisation' => $deliveryNote->organisation->slug,
        'warehouse'    => $deliveryNote->warehouse->slug,
        'deliveryNote' => $deliveryNote->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::INVENTORY_DISPATCHING->value)
        ->and($sectionScope->model_slug)->toBe($deliveryNote->warehouse->slug);
});

test('UI Create Replacement Delivery Note', function () {
    $this->withoutExceptionHandling();
    $deliveryNote = $this->order->deliveryNotes()->first();


    $response = get(
        route(
            'grp.org.shops.show.ordering.orders.show.replacement.create',
            [
                'organisation' => $this->organisation->slug,
                'shop'         => $this->shop->slug,
                'order'        => $this->order->slug,
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($deliveryNote) {
        $page
            ->component('Org/Dispatching/CreateReplacement')
            ->where('title', __('Replacement'))
            ->has('breadcrumbs')
            ->has('pageHead', function (AssertableInertia $head) {
                $head->where('model', __('Replacement'))
                    ->has('title')
                    ->has('actions')
                    ->etc();
            })
            ->has('tabs', function (AssertableInertia $tabs) {
                $tabs->has('current')
                    ->has('navigation');
            })
            ->has('delivery_note', function (AssertableInertia $dn) use ($deliveryNote) {
                $dn->where('id', $deliveryNote->id)->etc();
            })
            ->has('routes', function (AssertableInertia $routes) use ($deliveryNote) {
                $routes->where('update.name', 'grp.models.delivery_note.update')
                    ->where('update.parameters.deliveryNote', $deliveryNote->id)
                    ->etc();
            })
            ->has('address')
            ->has('box_stats')
            ->has('notes');
    });
});

test('store picking session', function () {
    $deliveryNote = $this->order->deliveryNotes()->first();
    if (!$deliveryNote) {
        $deliveryNote = SendOrderToWarehouse::make()->action($this->order, ['warehouse_id' => $this->warehouse->id]);
    }
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $modelData = [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id
    ];

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, $modelData);

    expect($pickingSession)->toBeInstanceOf(PickingSession::class)
        ->and($pickingSession->warehouse_id)->toBe($this->warehouse->id)
        ->and($pickingSession->deliveryNotes->pluck('id'))->toContain($deliveryNote->id);

    $deliveryNote->refresh();
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::QUEUED);

    foreach ($deliveryNote->deliveryNoteItems as $item) {
        expect($item->picking_session_id)->toBe($pickingSession->id);
    }

    return $pickingSession;
});

test('update picking session', function () {
    $pickingSession = PickingSession::first();

    $updateData = [
        'state' => PickingSessionStateEnum::HANDLING
    ];

    $updatedPickingSession = UpdatePickingSession::make()->action($pickingSession, $updateData);

    expect($updatedPickingSession->state)->toBe(PickingSessionStateEnum::HANDLING);

    $updateData = [
        'state' => PickingSessionStateEnum::IN_PROCESS
    ];

    UpdatePickingSession::make()->action($pickingSession, $updateData);
    expect($updatedPickingSession->state)->toBe(PickingSessionStateEnum::IN_PROCESS);
});

test('start picking a picking session', function () {
    $pickingSession = PickingSession::first();

    $pickingSession = StartPickPickingSession::run($pickingSession, []);

    expect($pickingSession->state)->toBe(PickingSessionStateEnum::HANDLING);
});

test('picking session calculate picks', function (PickingSession $pickingSession) {
    /** @var DeliveryNote $deliveryNote */
    $deliveryNote = $pickingSession->deliveryNotes()->first();
    if (!$deliveryNote->deliveryNoteItems()->exists()) {
        $historicAsset = HistoricAsset::find(1);
        $stock         = StoreStock::make()->action($this->group, Stock::factory()->definition());
        $stock         = UpdateStock::make()->action($stock, [
            'state' => StockStateEnum::ACTIVE,
        ]);
        $orgStock      = StoreOrgStock::make()->action($this->organisation, $stock);
        $transaction   = StoreTransaction::make()->action($this->order, $historicAsset, Transaction::factory()->definition());

        $deliveryNoteData = [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $transaction->id,
            'quantity_required' => 10,
        ];

        StoreDeliveryNoteItem::make()->action($deliveryNote, $deliveryNoteData);
    }
    CalculateDeliveryNotePercentage::make()->action($deliveryNote);

    $pickingSession->deliveryNotesItems()->update([
        'quantity_required' => 0,
        'quantity_picked'   => 0,
        'quantity_packed'   => 0,
    ]);

    /** @var DeliveryNoteItem $deliveryNoteItem */
    $deliveryNoteItem = $deliveryNote->deliveryNoteItems()->first();
    $deliveryNoteItem->update([
        'picking_session_id' => $pickingSession->id,
        'quantity_required'  => 10,
        'quantity_picked'    => 5,
        'quantity_packed'    => 2,
    ]);

    $pickingSession = CalculatePickingSessionPicks::make()->action($pickingSession);

    expect(floatval($pickingSession->quantity_picked))->toBe(5.0)
        ->and(floatval($pickingSession->quantity_packed))->toBe(2.0)
        ->and(floatval($pickingSession->picking_percentage))->toBe(50.0)
        ->and(floatval($pickingSession->packing_percentage))->toBe(40.0);
})->depends('store picking session');

test('auto finish packing picking session', function (PickingSession $pickingSession) {
    $deliveryNote = $pickingSession->deliveryNotes()->first();
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKED]);

    $pickingSession->update(['number_delivery_notes' => 1]);

    $pickingSession = AutoFinishPackingPickingSession::run($pickingSession->fresh());

    expect($pickingSession->state)->toBe(PickingSessionStateEnum::PACKING_FINISHED)
        ->and($pickingSession->end_at)->not->toBeNull();
})->depends('store picking session');

test("UI Index dispatching picking sessions", function () {
    $this->withoutExceptionHandling();

    $response = get(
        route("grp.org.warehouses.show.dispatching.picking_sessions.index", [
            $this->organisation->slug,
            $this->warehouse->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component("Org/Inventory/PickingSessions")
            ->where("title", 'Picking Sessions')
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page
                    ->where("title", "Picking Sessions")
                    ->etc()
            )
            ->has("data");
    });
});

test("UI Index dispatching show picking session", function (PickingSession $pickingSession) {
    $this->withoutExceptionHandling();
    $response = get(
        route("grp.org.warehouses.show.dispatching.picking_sessions.show", [
            $this->organisation->slug,
            $this->warehouse->slug,
            $pickingSession->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($pickingSession) {
        $page
            ->component("Org/Inventory/PickingSession")
            ->has("breadcrumbs", 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page
                    ->where("title", $pickingSession->reference)
                    ->where("model", 'Picking Session')
                    ->etc()
            )
            ->has('data')
            ->has("timelines")
            ->has("tabs");
    });
})->depends('store picking session');

test('delivery note hydrators run', function () {
    $deliveryNote = makeDeliveryNote($this);

    DeliveryNoteHydratePacker::run($deliveryNote->id);
    DeliveryNoteHydratePickedBays::run($deliveryNote->id);
    DeliveryNoteHydrateWaitingItems::run($deliveryNote->id);
    DeliveryNoteHydrateDispatchTotals::run($deliveryNote);

    expect($deliveryNote->fresh())->toBeInstanceOf(DeliveryNote::class);
});

test('delivery note data hydrators only write their own key (HELP-4439)', function () {
    $deliveryNote = makeDeliveryNote($this);
    $user         = $this->adminGuest->getUser();
    DeliveryNote::where('id', $deliveryNote->id)->update(['data' => json_encode(['trolleys' => [['id' => 1, 'slug' => 't1', 'name' => 'T1']]])]);
    $deliveryNote->update(['picker_user_id' => $user->id]);

    DeliveryNoteHydratePicker::run($deliveryNote->id);
    SetScanToPickDeliveryNote::make()->handle($deliveryNote, ['scan_to_pick' => true]);

    $data = $deliveryNote->refresh()->data;
    expect($data['picker']['id'])->toBe($user->id)
        ->and($data['trolleys'][0]['name'])->toBe('T1')
        ->and($data['scan_to_pick'])->toBeTrue()
        ->and($deliveryNote->sort_picker)->not->toBe('');

    $deliveryNote->update(['picker_user_id' => null]);
    DeliveryNoteHydratePicker::run($deliveryNote->id);

    expect($deliveryNote->refresh()->data['picker'])->toBeNull()
        ->and($deliveryNote->data['trolleys'][0]['name'])->toBe('T1');
});

test('delivery note lifecycle to picked and packing and finalise dispatch', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKING);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UnpackDeliveryNote::make()->action($deliveryNote, $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKING);
});

test('packer records the bench they pack on and it stays on the delivery note', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote   = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);

    $code  = 'B'.uniqid();
    $bench = \App\Actions\Dispatching\PackingBench\StorePackingBench::make()->action($deliveryNote->warehouse, ['code' => $code]);

    $otherWarehouse = \App\Actions\Inventory\Warehouse\StoreWarehouse::make()->action($this->organisation, [
        'code' => 'W'.substr(uniqid(), -6),
        'name' => 'Other packing bench warehouse',
    ]);
    $otherBench = \App\Actions\Dispatching\PackingBench\StorePackingBench::make()->action($otherWarehouse, ['code' => $code]);

    expect(fn () => \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user, ['packing_bench' => $otherBench->id]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $this->patch(route('grp.models.delivery_note.state.packing', $deliveryNote->id), [])->assertSessionHasErrors('packing_bench');
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED);

    $startPacking = collect(\App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote::make()->getPickedActions($deliveryNote->refresh()))->firstWhere('key', 'start-packing');
    expect(collect($startPacking['packing_benches'])->pluck('id'))->toContain($bench->id)->not->toContain($otherBench->id);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote->refresh(), $this->user, ['packing_bench' => $bench->id]);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKING)
        ->and($deliveryNote->packing_bench_id)->toBe($bench->id);

    \App\Actions\Dispatching\PackingBench\DeletePackingBench::make()->handle($bench);
    expect($deliveryNote->refresh()->packingBench?->code)->toBe($code);
});

test('delivery note undo picked and undo packing', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UndoSetAsPickedDeliveryNote::make()->action($deliveryNote, $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UndoPackingDeliveryNote::make()->action($deliveryNote->refresh(), $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('delivery note state to picking handling blocked and unassigned', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    /** Blocked is a fact about the lines: one has to be waiting before the note can be. */
    $item->update(['quantity_waiting_warehouse' => 1]);
    $dn = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToHandlingBlocked::make()->action($deliveryNote);
    expect($dn->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);
    $item->update(['quantity_waiting_warehouse' => 0]);

    $dn = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToUnassigned::make()->action($deliveryNote);
    expect($dn->state)->toBe(DeliveryNoteStateEnum::UNASSIGNED);
});

test('short pick keeps submitted order amounts until the note is picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 4);
    $order        = $deliveryNote->orders()->first();
    $transaction  = $order->transactions()->first();
    $submittedNet = (float) $transaction->net_amount;
    expect($submittedNet)->toBeGreaterThan(0);

    $item->update(['quantity_waiting_warehouse' => 6]);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);
    $order->refresh();
    $transaction->refresh();

    expect($order->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::HANDLING_BLOCKED)
        ->and((float) $transaction->net_amount)->toBe($submittedNet)
        ->and((float) $order->net_amount)->toBe($submittedNet)
        ->and((float) $transaction->quantity_picked)->toBe(round(((float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus) * 0.4, 2));

    $item->update(['quantity_waiting_warehouse' => 0]);
    StoreNotPickPicking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);
    $order->refresh();
    $transaction->refresh();

    expect($order->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::PICKED)
        ->and((float) $transaction->net_amount)->toBeLessThan($submittedNet)
        ->and((float) $transaction->net_amount)->toBe(round($submittedNet / ((float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus) * (float) $transaction->quantity_picked, 2))
        ->and((float) $order->net_amount)->toBe((float) $transaction->net_amount);
});

test('a picked order sent back to handling or waiting gets its submitted amounts back', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 4);
    $order        = $deliveryNote->orders()->first();
    $transaction  = $order->transactions()->first();
    $submittedNet = (float) $transaction->net_amount;

    StoreNotPickPicking::make()->action($item, $this->user, []);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect((float) $transaction->refresh()->net_amount)->toBeLessThan($submittedNet);

    \App\Actions\Ordering\Order\UpdateState\UpdateOrderStateToHandlingBlocked::make()->action($order->refresh(), $deliveryNote);
    expect((float) $transaction->refresh()->net_amount)->toBe($submittedNet)
        ->and((float) $order->refresh()->net_amount)->toBe($submittedNet);

    \App\Actions\Ordering\Order\UpdateState\UpdateOrderStateToPicked::make()->action($order, $deliveryNote);
    expect((float) $transaction->refresh()->net_amount)->toBeLessThan($submittedNet);

    \App\Actions\Ordering\Order\UpdateState\UpdateOrderStateToHandling::make()->action($order->refresh());
    expect((float) $transaction->refresh()->net_amount)->toBe($submittedNet)
        ->and((float) $order->refresh()->net_amount)->toBe($submittedNet);
});

test('delivery note finalise and dispatch', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::FINALISED);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED);
});

test('a delivery note with nothing picked cannot be finalised into a zero invoice', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $item->update(['quantity_picked' => 0]);
    $order = $deliveryNote->orders->first();

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    expect($deliveryNote->refresh()->hasNothingPicked())->toBeTrue()
        ->and(fn () => \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote->refresh(), $this->user))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and(fn () => \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh()))
        ->toThrow(ValidationException::class)
        ->and($deliveryNote->refresh()->state)->not->toBe(DeliveryNoteStateEnum::FINALISED)
        ->and($order->invoices()->exists())->toBeFalse();
});

test('delivery note page lists the emails sent for it in the dispatched emails tab', function () {
    [$deliveryNote] = finalisedDeliveryNote($this);
    $customer       = $deliveryNote->customer;
    $outbox         = \App\Models\Comms\Outbox::where('shop_id', $deliveryNote->shop_id)->where('code', \App\Enums\Comms\Outbox\OutboxCodeEnum::DELIVERY_CONFIRMATION)->firstOrFail();

    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::run($outbox->emailOngoingRun, $customer, ['email_address' => 'replacement-tracking@example.com']);
    $deliveryNote->dispatchedEmails()->attach($dispatchedEmail, ['outbox_id' => $outbox->id]);

    $this->withoutExceptionHandling();
    get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [
        $deliveryNote->organisation->slug,
        $deliveryNote->warehouse->slug,
        $deliveryNote->slug,
        'tab' => DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value,
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('tabs.navigation.'.DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value)
        ->has(DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value.'.data', 1)
        ->where(DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value.'.data.0.id', $dispatchedEmail->id)
        ->where(DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value.'.data.0.email_address', 'replacement-tracking@example.com'));
});

test('repacking a finalised delivery note returns it and its order to finalised without a second invoice', function () {
    [$deliveryNote] = finalisedDeliveryNote($this);
    $order          = $deliveryNote->orders()->first();
    $netAmount      = (float) $order->net_amount;
    $shipmentCount  = $deliveryNote->shipments()->count();
    expect($order->invoices()->count())->toBe(1);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UnpackDeliveryNote::make()->action($deliveryNote, $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKING)
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::PACKING);

    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    $order->refresh();

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::FINALISED)
        ->and($order->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::FINALISED)
        ->and($order->invoices()->count())->toBe(1)
        ->and((float) $order->net_amount)->toBe($netAmount)
        ->and($deliveryNote->shipments()->count())->toBe($shipmentCount);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::DISPATCHED);
});

test('repacking a finalised delivery note is refused when the picks no longer match the invoice', function () {
    [$deliveryNote, $item] = finalisedDeliveryNote($this);
    $order                 = $deliveryNote->orders()->first();

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UnpackDeliveryNote::make()->action($deliveryNote, $this->user);
    $item->refresh()->update(['quantity_picked' => 5]);

    expect(fn () => UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'repacking-a-finalised-delivery-note');

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKING)
        ->and($order->refresh()->invoices()->count())->toBe(1);
});

test('tax only and in process refund lines do not block repacking a finalised delivery note', function () {
    [$deliveryNote, $item] = finalisedDeliveryNote($this);
    $order                 = $deliveryNote->orders()->first();
    $invoiceLine           = \App\Models\Accounting\InvoiceTransaction::where('transaction_id', $item->transaction_id)->firstOrFail();

    $invoiceLine->replicate()->fill(['original_invoice_transaction_id' => $invoiceLine->id, 'transaction_id' => null, 'quantity' => 1, 'net_amount' => 0, 'is_tax_only' => true])->save();
    $invoiceLine->replicate()->fill(['original_invoice_transaction_id' => $invoiceLine->id, 'transaction_id' => null, 'quantity' => -2, 'in_process' => true])->save();

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UnpackDeliveryNote::make()->action($deliveryNote, $this->user);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::FINALISED)
        ->and($order->refresh()->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::FINALISED);
});

test('mixed order with service picks and invoices', function () {
    $service = \App\Actions\Billables\Service\StoreService::make()->action($this->shop, [
        'code'  => 'SVC'.Str::random(6),
        'name'  => 'Handling service',
        'price' => 10,
        'unit'  => 'each',
        'state' => \App\Enums\Billables\Service\ServiceStateEnum::ACTIVE,
    ]);

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($this->customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $this->customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ]);
    StoreTransaction::make()->action($order, $this->product->historicAsset, Transaction::factory()->definition());
    $serviceTransaction = StoreTransaction::make()->action($order, $service->historicAsset, ['quantity_ordered' => 2]);
    $order = SubmitOrder::make()->action($order);

    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
    expect($deliveryNote->deliveryNoteItems()->where('transaction_id', $serviceTransaction->id)->exists())->toBeFalse();

    $stock            = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $stock            = UpdateStock::make()->action($stock, ['state' => StockStateEnum::ACTIVE]);
    $orgStock         = StoreOrgStock::make()->action($this->organisation, $stock);
    $productTransaction = $order->transactions()->where('model_type', 'Product')->first();

    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $productTransaction->id,
        'quantity_required' => 10,
    ]);

    $deliveryNote = UpdateDeliveryNoteStateToInQueue::make()->action($deliveryNote, $this->user);
    $deliveryNote = StartHandlingDeliveryNote::make()->action($deliveryNote, $this->user);

    $location         = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $locationOrgStock = StoreLocationOrgStock::make()->action(
        orgStock: $deliveryNoteItem->orgStock,
        location: $location,
        modelData: ['quantity' => 100, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );

    StorePicking::make()->action($deliveryNoteItem, $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => 10,
    ]);

    $deliveryNote = $deliveryNote->refresh();
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($deliveryNoteItem->deliveryNote);
    StorePacking::make()->action($deliveryNoteItem->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SM'.Str::random(4), 'name' => 'Sm', 'trade_as' => 'sm']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::FINALISED);

    $order->refresh();
    expect($order->invoices()->where('type', \App\Enums\Accounting\Invoice\InvoiceTypeEnum::INVOICE)->count())->toBe(1);

    $invoice = $order->invoices()->where('type', \App\Enums\Accounting\Invoice\InvoiceTypeEnum::INVOICE)->first();
    $serviceInvoiceTransaction = $invoice->invoiceTransactions()->where('model_type', 'Service')->first();
    expect($serviceInvoiceTransaction)->not->toBeNull();
    expect((float)$serviceInvoiceTransaction->net_amount)->toBe(20.0);
    expect((float)$serviceInvoiceTransaction->quantity)->toBe(2.0);

    $productNetAmount = (float)$invoice->invoiceTransactions()->where('model_type', 'Product')->sum('net_amount');
    expect((float)$invoice->net_amount)->toBe(round($productNetAmount + 20.0, 2));

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED);

    $serviceTransaction->refresh();
    expect($serviceTransaction->state)->toBe(\App\Enums\Ordering\Transaction\TransactionStateEnum::DISPATCHED->value);
    expect((float)$serviceTransaction->quantity_dispatched)->toBe(2.0);

    $order->refresh();
    expect($order->state)->toBe(\App\Enums\Ordering\Order\OrderStateEnum::DISPATCHED);

    return $order;
});

/** Deleting an invoice is for accountants (HELP-3106); undoing a dispatch from the order page follows the delivery note rule, dispatching supervisor or organisation admin (INI-073). */
test('only accounting staff can delete an invoice and only a dispatching supervisor can undispatch its order', function (\App\Models\Ordering\Order $order) {
    $invoice = $order->invoices()->first();
    $user    = $this->adminGuest->getUser();
    setPermissionsTeamId($user->group_id);
    $originalRoles = $user->roles->pluck('name')->toArray();

    $actAs = function (string $role, $scope) use ($user) {
        setPermissionsTeamId($user->group_id);
        $user->syncRoles([RolesEnum::getRoleName($role, $scope)]);
        Cache::tags('auth-user:'.$user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        actingAs($user->refresh());
    };

    $actAs('dispatch-clerk', $this->warehouse);
    post(route('grp.models.invoice.delete', $invoice->id), ['deleted_note' => 'no'])->assertForbidden();
    patch(route('grp.models.order.rollback_dispatch', $order->id))->assertForbidden();
    expect($invoice->refresh()->trashed())->toBeFalse()
        ->and($order->refresh()->state)->toBe(OrderStateEnum::DISPATCHED);

    $actAs('accounting-clerk', $this->organisation);
    patch(route('grp.models.order.rollback_dispatch', $order->id))->assertForbidden();
    expect($order->refresh()->state)->toBe(OrderStateEnum::DISPATCHED);

    $actAs('dispatch-supervisor', $this->warehouse);
    patch(route('grp.models.order.rollback_dispatch', $order->id))->assertSessionHasNoErrors();

    $actAs('accounting-clerk', $this->organisation);
    post(route('grp.models.invoice.delete', $invoice->id), ['deleted_note' => 'yes'])->assertSessionHasNoErrors();
    expect($order->refresh()->state)->not->toBe(OrderStateEnum::DISPATCHED)
        ->and($invoice->refresh()->trashed())->toBeTrue();

    setPermissionsTeamId($user->group_id);
    $user->syncRoles($originalRoles);
    actingAs($user->refresh());
})->depends('mixed order with service picks and invoices');

test('delivery note finalise and dispatch combined and pick as employee', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $shop             = $deliveryNote->shop;
    $originalMasterId = $shop->master_shop_id;
    $masterShop       = \App\Actions\Masters\MasterShop\StoreMasterShop::make()->action($this->group, [
        'type' => $shop->type,
        'code' => 'FDM'.Str::random(6),
        'name' => 'Finalise dispatch master',
    ]);
    $shop->update(['master_shop_id' => $masterShop->id]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseAndDispatchDeliveryNote::make()->action($deliveryNote->refresh());

    $shop->update(['master_shop_id' => $originalMasterId]);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($deliveryNote->orders->first()->state)->toBe(OrderStateEnum::DISPATCHED)
        ->and($masterShop->orderingStats->refresh()->last_order_dispatched_at)->not->toBeNull();
});

test('a staging test order is dispatched with a test tracking on a shipper without carrier api', function () {
    $order        = freshSubmittedOrder($this);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
    $deliveryNote->deliveryNoteItems()->delete();

    $orgStock = makeOrgStock($this);
    StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $order->transactions()->first()->id,
        'quantity_required' => 3,
    ]);
    foreach ([1, 5] as $quantity) {
        StoreLocationOrgStock::make()->action(
            orgStock: $orgStock,
            location: StoreLocation::make()->action($this->warehouse, Location::factory()->definition()),
            modelData: ['quantity' => $quantity, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
            strict: false
        );
    }
    StoreShipper::make()->action($this->organisation, ['code' => 'TS'.Str::random(4), 'name' => 'Test manual', 'trade_as' => 'tm']);

    $dispatchTestOrder = fn () => \App\Actions\Dispatching\DeliveryNote\DispatchTestOrder::run($order->refresh(), $this->user, 'TEST-PRE88');

    expect($dispatchTestOrder)->toThrow(\RuntimeException::class, 'Only dropshipping');
    $this->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    $order->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::UNPAID]);
    expect($dispatchTestOrder)->toThrow(\RuntimeException::class, 'not paid')
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::UNASSIGNED);

    $channel = \App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel::make()->action(
        $this->customer,
        \App\Models\Dropshipping\Platform::where('type', \App\Enums\Ordering\Platform\PlatformTypeEnum::MANUAL)->first(),
        []
    );
    $order->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID, 'customer_sales_channel_id' => $channel->id]);
    \Laravel\Sanctum\Sanctum::actingAs($channel, ['retina', 'retina:read', 'retina:write']);

    \App\Actions\Dispatching\Shipment\StoreShipment::mock()->shouldReceive('action')->andReturnUsing(function () {
        expect(request()->user())->toBeNull();
        throw new \RuntimeException('Shipment refused');
    });
    \Pest\Laravel\patchJson(route('retina.api.dropshipping.order.dispatch_test', $order))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Shipment refused');
    \App\Actions\Dispatching\Shipment\StoreShipment::clearFake();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::UNASSIGNED)
        ->and((float)$deliveryNote->deliveryNoteItems()->first()->quantity_picked)->toBe(0.0)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::IN_WAREHOUSE);

    \Pest\Laravel\patchJson(route('retina.api.dropshipping.order.dispatch_test', $order))
        ->assertOk()
        ->assertJsonPath('data.state', OrderStateEnum::DISPATCHED->value)
        ->assertJsonPath('data.shipments.0.tracking_number', 'TEST-'.$order->reference);
    $order = $order->refresh();

    expect($order->state)->toBe(OrderStateEnum::DISPATCHED)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and((float)$deliveryNote->deliveryNoteItems()->first()->quantity_picked)->toBe(3.0)
        ->and($deliveryNote->shipments()->count())->toBe(1)
        ->and($deliveryNote->shipments()->first()->shipper->api_shipper)->toBeNull()
        ->and($order->tracking_number)->toBe('TEST-'.$order->reference);

    app()->detectEnvironment(fn () => 'production');
    try {
        expect($dispatchTestOrder)->toThrow(\RuntimeException::class, 'only dispatched outside production');
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

test('a staging test order can come back partly dispatched or cancelled, CUS-1831', function () {
    $this->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    StoreShipper::make()->action($this->organisation, ['code' => 'TS'.Str::random(4), 'name' => 'Test manual', 'trade_as' => 'tm']);
    $channel = \App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel::make()->action(
        $this->customer,
        \App\Models\Dropshipping\Platform::where('type', \App\Enums\Ordering\Platform\PlatformTypeEnum::MANUAL)->first(),
        []
    );
    \Laravel\Sanctum\Sanctum::actingAs($channel, ['retina', 'retina:read', 'retina:write']);

    $testOrder = function (int $lines) use ($channel) {
        $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($this->customer, [
            'reference'        => 'O'.Str::random(8),
            'date'             => date('Y-m-d'),
            'customer_id'      => $this->customer->id,
            'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
            'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        ]);
        $orgStocks = [];
        foreach (array_slice([$this->product, $this->product2], 0, $lines) as $product) {
            $orgStocks[$product->id] = makeOrgStock($this);
            $product->orgStocks()->syncWithoutDetaching([$orgStocks[$product->id]->id => ['quantity' => 1]]);
            StoreTransaction::make()->action($order, $product->historicAsset, Transaction::factory()->definition());
        }
        $order        = SubmitOrder::make()->action($order);
        $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
        $deliveryNote->deliveryNoteItems()->delete();
        foreach ($order->transactions()->where('model_type', 'Product')->orderBy('id')->get() as $transaction) {
            $orgStock = $orgStocks[$transaction->model_id];
            StoreDeliveryNoteItem::make()->action($deliveryNote, [
                'delivery_note_id'  => $deliveryNote->id,
                'org_stock_id'      => $orgStock->id,
                'transaction_id'    => $transaction->id,
                'quantity_required' => 3,
            ]);
            StoreLocationOrgStock::make()->action(
                orgStock: $orgStock,
                location: StoreLocation::make()->action($this->warehouse, Location::factory()->definition()),
                modelData: ['quantity' => 5, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
                strict: false
            );
        }
        $order->update([
            'pay_status'                => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID,
            'payment_amount'            => $order->total_amount,
            'customer_sales_channel_id' => $channel->id,
        ]);

        return [$order, $deliveryNote];
    };

    [$order, $deliveryNote] = $testOrder(1);
    \Pest\Laravel\patchJson(route('retina.api.dropshipping.order.dispatch_test', $order), ['outcome' => 'partial'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'A partial dispatch needs an order with at least two lines left to pick');
    \Pest\Laravel\patchJson(route('retina.api.dropshipping.order.dispatch_test', $order), ['outcome' => 'lost'])
        ->assertUnprocessable();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::UNASSIGNED);

    $balanceBefore = (float)$this->customer->refresh()->balance;
    \Pest\Laravel\patchJson(route('retina.api.dropshipping.order.dispatch_test', $order), ['outcome' => 'cancelled'])
        ->assertOk()
        ->assertJsonPath('data.state', OrderStateEnum::CANCELLED->value)
        ->assertJsonPath('data.transactions.0.state', \App\Enums\Ordering\Transaction\TransactionStateEnum::CANCELLED->value);
    expect($order->refresh()->state)->toBe(OrderStateEnum::CANCELLED)
        ->and((float)$order->total_amount)->toBeGreaterThan(0.0)
        ->and((float)$this->customer->refresh()->balance)->toBe(round($balanceBefore + (float)$order->total_amount, 2))
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::CANCELLED)
        ->and((float)$order->transactions()->first()->quantity_cancelled)->toBe((float)$order->transactions()->first()->quantity_ordered);

    [$order, $deliveryNote] = $testOrder(2);
    $response = \Pest\Laravel\patchJson(route('retina.api.dropshipping.order.dispatch_test', $order), ['outcome' => 'partial'])
        ->assertOk()
        ->assertJsonPath('data.state', OrderStateEnum::DISPATCHED->value)
        ->assertJsonPath('data.shipments.0.tracking_number', 'TEST-'.$order->reference);
    $lines = collect($response->json('data.transactions'))->sortBy('id')->values();
    expect($lines)->toHaveCount(2)
        ->and($lines[0]['state'])->toBe('dispatched')
        ->and($lines[0]['quantity_dispatched'])->toBe(0)
        ->and($lines[0]['quantity_fail'])->toBe(0)
        ->and($lines[1]['quantity_dispatched'])->toBe($lines[1]['quantity_ordered']);
    [$notPicked, $picked] = $deliveryNote->deliveryNoteItems()->orderBy('id')->get()->all();

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and((float)$notPicked->quantity_not_picked)->toBe(3.0)
        ->and((float)$notPicked->quantity_picked)->toBe(0.0)
        ->and((float)$picked->quantity_picked)->toBe(3.0);
});

test('a shipping update the sales channel keeps refusing is noted on the order and given to customer services', function () {
    $order = freshSubmittedOrder($this);
    $order->update(['shipping_notes' => 'Leave at the back door']);

    \App\Actions\Dropshipping\Shopify\Fulfilment\FulfillOrderToShopify::make()->jobFailed(new \Exception('Fulfillment order is closed'), $order);

    $task = \App\Models\Tasks\StaffTask::where('model_type', 'Order')->where('model_id', $order->id)->latest('id')->first();

    expect($order->refresh()->shipping_notes)->toStartWith("Leave at the back door\n\n")
        ->toContain('could not mark it as shipped')
        ->and($task)->not->toBeNull()
        ->and($task->department)->toBe('customer-services')
        ->and($task->description)->toContain('Fulfillment order is closed')->toContain($order->reference);
});

test('pick delivery note as employee', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    $picked = \App\Actions\Dispatching\DeliveryNote\UpdateState\PickDeliveryNoteAsEmployee::make()->action($deliveryNote, $this->user);
    expect($picked)->toBeInstanceOf(DeliveryNote::class);
});

test('delivery note address actions and temp picker and shipping data', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(Address::factory()->definition())]);
    \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNoteFixedAddress::make()->action($deliveryNote, ['address' => new Address(Address::factory()->definition())]);
    \App\Actions\Dispatching\DeliveryNote\SetTempPickerToDeliveryNote::run($deliveryNote, ['picker_user_id' => $this->user->id]);

    expect(\App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData::run($deliveryNote))->toBeArray();

    $deliveryNote->update(['is_cash_on_delivery' => true]);
    $order = $deliveryNote->orders->first();
    $order->update(['total_amount' => 2695.42, 'payment_amount' => 0.32]);

    $shippingData = \App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData::run($deliveryNote->refresh());
    expect($shippingData['cash_on_delivery']['amount'])->toBe(2695.10);

    $order->update(['payment_amount' => 2695.42]);
    $shippingData = \App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData::run($deliveryNote->refresh());
    expect($shippingData['cash_on_delivery'])->toBeNull();

    $deliveryNote->update(['contact_name' => 'Corrected Name']);
    $deliveryNote->setRelation('customerClient', new \App\Models\Dropshipping\CustomerClient(['contact_name' => 'Wrong Name']));
    $shippingData = \App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData::run($deliveryNote);
    expect($shippingData['to_first_name'])->toBe('Corrected')
        ->and($shippingData['to_last_name'])->toBe('Name');

    $deliveryNote->contact_name = null;
    expect(\App\Actions\Dispatching\Shipment\GetShippingDeliveryNoteData::run($deliveryNote)['to_contact_name'])->toBe('Wrong Name');
});

test('delivery note item delete and fetch', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $fetched = \App\Actions\Dispatching\DeliveryNoteItem\FetchSingleDeliveryNoteItem::run($item);
    expect($fetched)->toBeInstanceOf(DeliveryNoteItem::class);

    $item->update([
        'quantity_waiting_crm'       => 1,
        'quantity_waiting_warehouse' => 1,
    ]);
    DeliveryNoteHydrateWaitingItems::run($deliveryNote->id);
    $itemsBefore = $deliveryNote->refresh()->number_items;
    expect($deliveryNote->number_items_waiting_crm)->toBe(1)
        ->and($deliveryNote->number_items_waiting_warehouse)->toBe(1);

    \App\Actions\Dispatching\DeliveryNoteItem\DeleteDeliveryNoteItem::run($item);

    expect($deliveryNote->refresh()->number_items_waiting_crm)->toBe(0)
        ->and($deliveryNote->number_items_waiting_warehouse)->toBe(0)
        ->and($deliveryNote->number_items)->toBe($itemsBefore - 1)
        ->and($deliveryNote->number_items)->toBe($deliveryNote->deliveryNoteItems()->count());
});

test('quantity change reaches a delivery note that is already picked', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);

    $transaction = $item->transaction;
    $product     = $transaction->model;
    $product->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 10]]);
    $transaction->update(['quantity_ordered' => 2, 'quantity_bonus' => 0]);

    $syncer = new class () {
        use \App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteQuantitySync;

        public function sync($deliveryNote, $transaction, $orgStocks): void
        {
            $this->syncDeliveryNote($deliveryNote, $transaction, $orgStocks, null);
        }
    };

    $syncer->sync($deliveryNote, $transaction->refresh(), $product->fresh()->orgStocks->keyBy('id'));

    expect($item->fresh()->quantity_required)->toEqual(20)
        ->and($item->fresh()->is_dirty)->toBeTrue()
        ->and($item->fresh()->original_quantity_required)->toEqual(10)
        ->and($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);
});

test('lowering a quantity on a packed delivery note unpacks it', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);

    $transaction = $item->transaction;
    $product     = $transaction->model;
    $product->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 5]]);
    $transaction->update(['quantity_ordered' => 1, 'quantity_bonus' => 0]);

    $syncer = new class () {
        use \App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteQuantitySync;

        /** Undoing the packing can find a dirty sibling line blocking, and releasing it dispatches the handling hydrators. */
        public int $hydratorsDelay = 0;

        public function sync($deliveryNote, $transaction, $orgStocks): void
        {
            $this->syncDeliveryNote($deliveryNote, $transaction, $orgStocks, null);
        }
    };

    $syncer->sync($deliveryNote, $transaction->refresh(), $product->fresh()->orgStocks->keyBy('id'));

    expect($item->fresh()->quantity_required)->toEqual(5)
        ->and($item->fresh()->is_dirty)->toBeTrue()
        ->and($deliveryNote->fresh()->state)->not->toBe(DeliveryNoteStateEnum::PACKED);
});

test('lowering a short picked line to what was picked keeps a packed delivery note packed', function () {
    /*
     * HELP-3746, vrps5avapg: a line of 3 was short picked at 2, the note was packed, and Faire then
     * lowered the line to 2. Nothing left the tote, yet the refresh unpacked the note back to packing.
     */
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    DeliveryNoteItem::where('delivery_note_id', $deliveryNote->id)->whereKeyNot($item->id)->delete();

    $item->update(['quantity_required' => 15]);
    StoreNotPickPicking::run($item->refresh(), $this->user, ['quantity' => 5]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKED);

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
        ->and((float)$item->fresh()->quantity_packed)->toEqual(10.0)
        ->and($item->fresh()->is_dirty)->toBeFalse()
        ->and($deliveryNote->fresh()->state)->toBe(DeliveryNoteStateEnum::PACKED);
});

test('force delete delivery note', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNoteId = $deliveryNote->id;
    $itemId         = $item->id;

    \App\Actions\Dispatching\DeliveryNote\ForceDeleteDeliveryNote::make()->action($deliveryNote->refresh());

    expect(DeliveryNote::find($deliveryNoteId))->toBeNull()
        ->and(DeliveryNoteItem::find($itemId))->toBeNull();
});

test('picking and delivery note item repairs and reindex', function () {
    $pickingRepairs = \App\Actions\Dispatching\Picking\RepairPickingBatchCodes::run(true);
    $itemRepairs    = \App\Actions\Dispatching\DeliveryNoteItem\RepairDeliveryNoteItemBatchCodes::run(true);

    expect($pickingRepairs)->toBeInt()->toBeGreaterThanOrEqual(0)
        ->and($itemRepairs)->toBeInt()->toBeGreaterThanOrEqual(0);

    \App\Actions\Dispatching\DeliveryNote\Search\ReindexDeliveryNotesSearch::run();
});

test('repairs actual run', function () {
    $pickingRepairs = \App\Actions\Dispatching\Picking\RepairPickingBatchCodes::run(false);
    $itemRepairs    = \App\Actions\Dispatching\DeliveryNoteItem\RepairDeliveryNoteItemBatchCodes::run(false);

    expect($pickingRepairs)->toBeInt()->toBeGreaterThanOrEqual(0)
        ->and($itemRepairs)->toBeInt()->toBeGreaterThanOrEqual(0);
});

test('a temporary claim on a delivery note slides forward while it is being used', function () {
    $deliveryNote = new DeliveryNote();
    $deliveryNote->forceFill([
        'id'             => 999999,
        'state'          => DeliveryNoteStateEnum::HANDLING,
        'picker_user_id' => null,
        'packer_user_id' => null,
    ]);

    $checker = new class () {
        use \App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteHandler;

        public function check(DeliveryNote $deliveryNote): bool
        {
            return $this->canHandleDeliveryNote($deliveryNote);
        }
    };

    // Nobody is assigned and nothing has been claimed
    expect($checker->check($deliveryNote))->toBeFalse();

    SetTempPickerToDeliveryNote::claimDeliveryNoteHandling($deliveryNote);
    $claimedUntil = session('temp_handling_delivery_note.expires_at');

    // Picking a real note runs long; using the claim has to push its expiry out
    $this->travel(30)->minutes();
    expect($checker->check($deliveryNote))->toBeTrue()
        ->and(session('temp_handling_delivery_note.expires_at')->gt($claimedUntil))->toBeTrue();

    // Left alone for longer than the window, it lapses
    $this->travel(120)->minutes();
    expect($checker->check($deliveryNote))->toBeFalse();

    $this->travelBack();
});

test('resuming a blocked delivery note also brings its order out of blocked', function () {
    $deliveryNote = makeDeliveryNote($this);

    // The state P9KXCX8FAB was left in: both note and order blocked, nothing actually waiting
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED]);
    $this->order->update(['state' => OrderStateEnum::HANDLING_BLOCKED]);

    $deliveryNote = StartHandlingDeliveryNote::make()->action($deliveryNote->refresh(), $this->user);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($this->order->refresh()->state)->toBe(OrderStateEnum::HANDLING);
});

test('repair dispatches an order left stuck in finalised, backdated and silent', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SO'.Str::random(4), 'name' => 'So', 'trade_as' => 'so']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());
    $order        = $deliveryNote->orders->first();
    expect($order->state)->toBe(OrderStateEnum::FINALISED);

    Queue::fake();
    $backdate     = '2024-03-04 10:00:00';
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote->refresh(), $backdate, true);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($deliveryNote->dispatched_at->toDateTimeString())->toBe($backdate)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::DISPATCHED)
        ->and($order->dispatched_at->toDateTimeString())->toBe($backdate);

    Queue::assertNotPushed(\App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::class);
    Queue::assertNotPushed(\App\Actions\Comms\Email\SendDispatchedOrderEmailToSubscribers::class);
});

test('finalising or dispatching an already dispatched delivery note again changes nothing and sends nothing, PRE-119', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SD'.Str::random(4), 'name' => 'Sd', 'trade_as' => 'sd']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $stalePackedNote = DeliveryNote::find($deliveryNote->id);

    Queue::fake();
    $this->travelTo(now()->subMinutes(15));
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseAndDispatchDeliveryNote::make()->action($deliveryNote->refresh());
    $this->travelBack();

    $order             = $deliveryNote->orders->first();
    $firstDispatchedAt = $deliveryNote->dispatched_at->toDateTimeString();
    $firstFinalisedAt  = $deliveryNote->refresh()->finalised_at;
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertPushed(1);

    \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseAndDispatchDeliveryNote::make()->action($deliveryNote->refresh());
    \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());
    \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote->refresh());
    \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseAndDispatchDeliveryNote::make()->action($stalePackedNote);
    \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($stalePackedNote);

    $deliveryNote->refresh();
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($deliveryNote->dispatched_at->toDateTimeString())->toBe($firstDispatchedAt)
        ->and($deliveryNote->finalised_at)->toBe($firstFinalisedAt)
        ->and($deliveryNote->deliveryNoteItems->every(fn ($noteItem) => $noteItem->dispatched_at->toDateTimeString() === $firstDispatchedAt))->toBeTrue()
        ->and($order->refresh()->dispatched_at->toDateTimeString())->toBe($firstDispatchedAt);

    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertPushed(1);
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToSubscribers::assertPushed(1);

    $backdate = '2024-03-04 10:00:00';
    \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote->refresh(), $backdate, true);
    expect($deliveryNote->refresh()->dispatched_at->toDateTimeString())->toBe($backdate);
});

test('a packed note shipped by the sales channel waits for the carrier label, then finalises and dispatches in one step (HELP-3145)', function () {
    $order = new Order();
    $order->setRelation('invoices', new Collection());

    $deliveryNote = new DeliveryNote(['is_shipping_by_external' => true]);
    $deliveryNote->id = 1;
    $deliveryNote->setRelation('orders', new Collection([$order]));
    $deliveryNote->setRelation('shipments', new Collection());

    expect(ShowDeliveryNote::make()->getPackedActions($deliveryNote))->toBe([]);

    $deliveryNote->setRelation('shipments', new Collection([new Shipment()]));
    expect(ShowDeliveryNote::make()->getPackedActions($deliveryNote))
        ->key->toBe('finalise-and-dispatch')
        ->and(ShowDeliveryNote::make()->getPackedActions($deliveryNote)['route']['name'])->toBe('grp.models.delivery_note.state.finalise_and_dispatch');

    $order->setRelation('invoices', new Collection([1]));
    expect(ShowDeliveryNote::make()->getPackedActions($deliveryNote)['route']['name'])->toBe('grp.models.delivery_note.state.dispatched');
});

test('a packed collection is finalised first and set as collected in a second step, a replacement stays one step (HELP-3886)', function () {
    $deliveryNote = new DeliveryNote(['collection_address_id' => 1, 'parcels' => [['weight' => 1]], 'type' => DeliveryNoteTypeEnum::ORDER]);
    $deliveryNote->id = 1;

    expect(ShowDeliveryNote::make()->getPackedActions($deliveryNote)['route']['name'])->toBe('grp.models.delivery_note.state.finalised');

    $deliveryNote->type = DeliveryNoteTypeEnum::REPLACEMENT;
    expect(ShowDeliveryNote::make()->getPackedActions($deliveryNote)['route']['name'])->toBe('grp.models.delivery_note.state.finalise_and_dispatch');

    $deliveryNote->type = DeliveryNoteTypeEnum::ORDER;
    $deliveryNote->collection_address_id = null;
    expect(ShowDeliveryNote::make()->getPackedActions($deliveryNote))
        ->key->toBe('finalise-and-dispatch')
        ->and(ShowDeliveryNote::make()->getPackedActions($deliveryNote)['route']['name'])->toBe('grp.models.delivery_note.state.finalise_and_dispatch');
});

test('orders still in process in Aurora are locked against staff routes until Aurora dispatches or cancels them', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order          = $deliveryNote->orders()->first();
    $untouched      = freshSubmittedOrder($this);

    $order->update(['source_id' => '4:990001']);
    $deliveryNote->update(['source_id' => '4:990001']);

    expect(\App\Actions\Maintenance\Ordering\LockAromaOrdersInProcessInAurora::run($this->shop, false))->toBe([1, 1])
        ->and($order->refresh()->handled_in_aurora)->toBeFalse();

    expect(\App\Actions\Maintenance\Ordering\LockAromaOrdersInProcessInAurora::run($this->shop, true))->toBe([1, 1])
        ->and($order->refresh()->handled_in_aurora)->toBeTrue()
        ->and($deliveryNote->refresh()->handled_in_aurora)->toBeTrue()
        ->and($untouched->refresh()->handled_in_aurora)->toBeFalse();

    patch(route('grp.models.delivery_note.state.cancel', $deliveryNote->id))->assertSessionHasErrors('message');
    patch(route('grp.models.order.state.cancelled', $order->id))->assertSessionHasErrors('message');
    post(route('grp.models.warehouse.picking_session.store', $this->warehouse->id), ['delivery_notes' => [$deliveryNote->id]])
        ->assertSessionHasErrors('message');
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($order->refresh()->state)->not->toBe(OrderStateEnum::CANCELLED);

    patch(route('grp.models.order.state.cancelled', $untouched->id))->assertSessionDoesntHaveErrors('message');

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    $order->update(['state' => OrderStateEnum::DISPATCHED]);
    expect($deliveryNote->refresh()->isLockedInAurora())->toBeFalse()
        ->and($order->refresh()->isLockedInAurora())->toBeFalse();
    patch(route('grp.models.order.rollback_dispatch', $order->id))->assertSessionDoesntHaveErrors('message');
});

test('shop delivery note state hydrator does not query delivery note items', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    ShopHydrateDeliveryNotesState::run($this->shop->id, DeliveryNoteStateEnum::HANDLING);

    expect(collect($queries)->filter(fn ($sql) => str_contains($sql, 'delivery_note_items')))->toBeEmpty()
        ->and($this->shop->orderHandlingStats()->first())->not->toBeNull();
});

test('delivery note items list only aggregates packings of its own delivery note', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    [$otherDeliveryNote, $otherDeliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    StorePacking::make()->action($deliveryNoteItem, $this->user, ['quantity' => 4]);
    StorePacking::make()->action($otherDeliveryNoteItem, $this->user, ['quantity' => 3]);
    StorePacking::make()->action($otherDeliveryNoteItem, $this->user, ['quantity' => 2]);

    request()->setRouteResolver(fn () => (new Route('GET', 'test', []))->name('test'));
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $row = IndexDeliveryNoteItems::make()->handle($deliveryNote->refresh())->firstWhere('id', $deliveryNoteItem->id);
    $otherRow = IndexDeliveryNoteItems::make()->handle($otherDeliveryNote->refresh())->firstWhere('id', $otherDeliveryNoteItem->id);

    expect((float) $row->packings_quantity)->toBe(4.0)
        ->and($row->packings_count)->toBe(1)
        ->and((float) $otherRow->packings_quantity)->toBe(5.0)
        ->and($otherRow->packings_count)->toBe(2)
        ->and(collect($queries)->filter(fn ($sql) => str_contains($sql, 'from "packings" where "delivery_note_id" = ?')))->not->toBeEmpty();
});

test('a picking session tells its page whether the user can work the warehouse, INI-076', function (PickingSession $pickingSession) {
    $url = route('grp.org.warehouses.show.dispatching.picking_sessions.show', [$this->organisation->slug, $this->warehouse->slug, $pickingSession->slug]);

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.view"]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('can_work', false));

        $this->user->syncPermissions([]);
        actingAsUserWithRoles($this->user, [RolesEnum::getRoleName(RolesEnum::DISPATCH_CLERK->value, $this->warehouse)]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('can_work', true));
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
})->depends('store picking session');

test('premium dispatch added to an order after its delivery note was created reaches the open delivery note', function () {
    $deliveryNote = makeDeliveryNote($this);
    $this->order->update(['is_premium_dispatch' => false]);
    $deliveryNote->update(['is_premium_dispatch' => false]);

    UpdateOrderPremiumDispatch::make()->action($this->order, ['is_premium_dispatch' => true]);

    expect($deliveryNote->refresh()->is_premium_dispatch)->toBeTrue();
});

test('customer services give priority dispatch free of charge from the order page (HELP-4920)', function () {
    $deliveryNote = makeDeliveryNote($this);
    $this->order->update(['is_premium_dispatch' => false]);
    $deliveryNote->update(['is_premium_dispatch' => false]);

    $premiumCharge = $this->order->shop->charges()
        ->where('type', \App\Enums\Catalogue\Charge\ChargeTypeEnum::PREMIUM)
        ->where('state', \App\Enums\Catalogue\Charge\ChargeStateEnum::ACTIVE)
        ->first()
        ?? \App\Actions\Billables\Charge\StoreCharge::make()->action($this->order->shop, [
            'code'        => 'PREM-'.Str::random(4),
            'name'        => 'Priority dispatch',
            'description' => 'priority dispatch',
            'state'       => \App\Enums\Catalogue\Charge\ChargeStateEnum::ACTIVE,
            'type'        => \App\Enums\Catalogue\Charge\ChargeTypeEnum::PREMIUM,
            'settings'    => ['amount' => 7.5],
        ]);

    $premiumLines = fn () => \App\Models\Ordering\Transaction::where('order_id', $this->order->id)
        ->where('model_type', 'Charge')
        ->where('model_id', $premiumCharge->id)
        ->count();

    patch(route('grp.models.order.update_premium_dispatch', $this->order->id), ['is_premium_dispatch' => true, 'free' => true])
        ->assertSessionHasNoErrors();

    expect($this->order->refresh()->is_premium_dispatch)->toBeTrue()
        ->and($deliveryNote->refresh()->is_premium_dispatch)->toBeTrue()
        ->and($premiumLines())->toBe(0);

    patch(route('grp.models.order.update_premium_dispatch', $this->order->id), ['is_premium_dispatch' => false])
        ->assertSessionHasNoErrors();
    patch(route('grp.models.order.update_premium_dispatch', $this->order->id), ['is_premium_dispatch' => true])
        ->assertSessionHasNoErrors();

    expect($premiumLines())->toBe(1);
});

test('a label cannot be created while the order shipping cost is to be confirmed', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order          = $deliveryNote->orders->first();

    $schema = \App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema::make()->action($order->shop, \App\Models\Billables\ShippingZoneSchema::factory()->definition());
    $zone   = \App\Actions\Billables\ShippingZone\StoreShippingZone::make()->action($schema, array_merge(\App\Models\Billables\ShippingZone::factory()->definition(), ['price' => ['type' => 'TBC']]));
    $order->update([
        'shipping_engine'     => \App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO,
        'shipping_zone_id'    => $zone->id,
        'shipping_tbc_amount' => null,
    ]);

    $shipper   = StoreShipper::make()->action($this->organisation, ['code' => 'TB'.Str::random(4), 'name' => 'Tbc', 'trade_as' => 'tbc']);
    $directive = fn () => \App\Actions\Dispatching\DeliveryNote\Json\GetMiniDeliveryNoteShipments::make()->getShipperDirective($deliveryNote->refresh());

    expect($directive()['unconfirmed_shipping_order'])->toBe($order->reference);

    post(route('grp.models.delivery_note.shipment.store', $deliveryNote->id), ['shipper_id' => $shipper->id, 'tracking' => 'TRK'.Str::random(4)])
        ->assertSessionHasErrors('shipper');
    expect($deliveryNote->refresh()->shipments()->count())->toBe(0);

    $deliveryNote->update(['type' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT]);
    expect($directive()['unconfirmed_shipping_order'])->toBeNull();
    $deliveryNote->update(['type' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::ORDER]);

    $order->update(['shipping_tbc_amount' => 0]);

    expect($directive()['unconfirmed_shipping_order'])->toBeNull();
    post(route('grp.models.delivery_note.shipment.store', $deliveryNote->id), ['shipper_id' => $shipper->id, 'tracking' => 'TRK'.Str::random(4)])
        ->assertSessionHasNoErrors();
    expect($deliveryNote->refresh()->shipments()->count())->toBe(1);
});

test('an order cannot be invoiced while its shipping cost is to be confirmed', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order          = $deliveryNote->orders->first();

    $schema = \App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema::make()->action($order->shop, \App\Models\Billables\ShippingZoneSchema::factory()->definition());
    $zone   = \App\Actions\Billables\ShippingZone\StoreShippingZone::make()->action($schema, array_merge(\App\Models\Billables\ShippingZone::factory()->definition(), ['price' => ['type' => 'TBC']]));
    $order->update([
        'state'               => \App\Enums\Ordering\Order\OrderStateEnum::FINALISED,
        'shipping_engine'     => \App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO,
        'shipping_zone_id'    => $zone->id,
        'shipping_tbc_amount' => null,
    ]);

    $invoiceButtonKeys = fn () => collect(\App\Actions\Ordering\Order\UI\GetEcomOrderActions::make()->handle($order->refresh(), true))->pluck('key');

    expect($invoiceButtonKeys())->toContain('invoice-shipping-tbc')
        ->and(fn () => \App\Actions\Ordering\Order\GenerateInvoiceFromOrder::make()->action($order))
        ->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($order->invoices()->count())->toBe(0);

    $order->update(['shipping_tbc_amount' => 0]);

    expect($invoiceButtonKeys())->not->toContain('invoice-shipping-tbc')
        ->and(\App\Actions\Ordering\Order\GenerateInvoiceFromOrder::make()->action($order->refresh()))->toBeInstanceOf(\App\Models\Accounting\Invoice::class);
});

test('an order whose shipping is to be confirmed waits for the shipping to be entered and paid before the warehouse, HELP-5224', function () {
    $order = freshSubmittedOrder($this);
    expect(SendOrderToWarehouse::holdsUntilShippingPaid($order->shop))->toBeFalse();
    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($order->shop, ['hold_orders_until_shipping_paid' => true]);
    $order->unsetRelation('shop');
    expect(SendOrderToWarehouse::holdsUntilShippingPaid($order->shop))->toBeTrue();

    $schema = \App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema::make()->action($order->shop, \App\Models\Billables\ShippingZoneSchema::factory()->definition());
    $zone   = \App\Actions\Billables\ShippingZone\StoreShippingZone::make()->action($schema, array_merge(\App\Models\Billables\ShippingZone::factory()->definition(), ['price' => ['type' => 'TBC']]));
    $order->refresh()->deliveryNotes()->each(fn ($note) => $note->delete());
    $order->update([
        'state'               => OrderStateEnum::SUBMITTED,
        'shipping_engine'     => \App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO,
        'shipping_zone_id'    => $zone->id,
        'shipping_tbc_amount' => null,
        'pay_status'          => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID,
    ]);

    expect(SendOrderToWarehouse::make()->action($order->refresh(), ['warehouse_id' => $this->warehouse->id]))->toBeNull()
        ->and($order->refresh()->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and(SendOrderToWarehouse::heldReason($order->private_warehouse_note))->toContain('shipping to be confirmed')
        ->and(SendOrderToWarehouse::make()->blockedReason($order))->toContain('shipping to be confirmed');

    /** The quote turns the goods-only payment into a part payment; the test shop's zones do not cover the address, so the recalculation is left out */
    $order->update(['shipping_tbc_amount' => 40, 'pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::UNPAID]);

    expect(SendOrderToWarehouse::make()->action($order->refresh(), ['warehouse_id' => $this->warehouse->id]))->toBeNull()
        ->and($order->refresh()->state)->toBe(OrderStateEnum::SUBMITTED)
        ->and(SendOrderToWarehouse::heldReason($order->private_warehouse_note))->toBe('waiting for the customer to pay the shipping')
        ->and(SendOrderToWarehouse::make()->blockedReason($order))->toBe('waiting for the customer to pay the shipping');

    $order->update(['pay_status' => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID]);

    expect(SendOrderToWarehouse::make()->blockedReason($order->refresh()))->toBeNull()
        ->and(SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]))->toBeInstanceOf(DeliveryNote::class)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::IN_WAREHOUSE)
        ->and(SendOrderToWarehouse::heldReason($order->private_warehouse_note))->toBeNull();

    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($order->shop, ['hold_orders_until_shipping_paid' => false]);
});

test('a shop that does not hold orders for the shipping sends a paid to be confirmed order to the warehouse as before, HELP-5224', function () {
    $order  = freshSubmittedOrder($this);
    $schema = \App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema::make()->action($order->shop, \App\Models\Billables\ShippingZoneSchema::factory()->definition());
    $zone   = \App\Actions\Billables\ShippingZone\StoreShippingZone::make()->action($schema, array_merge(\App\Models\Billables\ShippingZone::factory()->definition(), ['price' => ['type' => 'TBC']]));
    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($order->shop, ['hold_orders_until_shipping_paid' => false]);
    $order->refresh()->deliveryNotes()->each(fn ($note) => $note->delete());
    $order->update([
        'state'               => OrderStateEnum::SUBMITTED,
        'shipping_engine'     => \App\Enums\Ordering\Order\OrderShippingEngineEnum::AUTO,
        'shipping_zone_id'    => $zone->id,
        'shipping_tbc_amount' => null,
        'pay_status'          => \App\Enums\Ordering\Order\OrderPayStatusEnum::PAID,
    ]);

    expect(SendOrderToWarehouse::make()->blockedReason($order->refresh()))->toBeNull()
        ->and(SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]))->toBeInstanceOf(DeliveryNote::class)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::IN_WAREHOUSE);
});

test('a packed order whose first delivery note was cancelled can still be invoiced, HELP-4488', function () {
    [$cancelledDeliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order                   = $cancelledDeliveryNote->orders->first();

    $liveDeliveryNote = $cancelledDeliveryNote->replicate();
    $liveDeliveryNote->fill([
        'reference' => $cancelledDeliveryNote->reference.'-B',
        'slug'      => $cancelledDeliveryNote->slug.'-b',
        'state'     => DeliveryNoteStateEnum::PACKED,
        'parcels'   => [['weight' => 13.6, 'dimensions' => [40, 40, 40]]],
    ])->save();
    $order->deliveryNotes()->attach($liveDeliveryNote->id);

    $cancelledDeliveryNote->update(['state' => DeliveryNoteStateEnum::CANCELLED, 'parcels' => []]);
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::PACKED, 'is_shipping_by_external' => false]);

    $finaliseRoutes = collect(\App\Actions\Ordering\Order\UI\GetEcomOrderActions::make()->handle($order->refresh(), true))->pluck('route.name');

    expect($finaliseRoutes)->toContain('grp.models.order.state.finalise');
});

test('customer service can change the delivery address of a delivery note before it has a shipment, PRE-77', function () {
    [$deliveryNote] = waitingDeliveryNoteWithItemWaitingForWarehouse($this);

    $user          = $this->adminGuest->getUser();
    $originalRoles = $user->roles->pluck('name')->toArray();
    $oldAddress    = $deliveryNote->deliveryAddress;
    $oldLine       = $oldAddress->address_line_1;
    $countryId     = $oldAddress->country_id;
    $newAddress    = [
        'address_line_1'      => 'Via Nuova 7',
        'locality'            => 'Torino',
        'postal_code'         => '10121',
        'administrative_area' => 'TO',
        'country_id'          => $countryId,
    ];

    actingAsUserWithRoles($user, [RolesEnum::getRoleName('warehouse-viewer', $this->warehouse)]);
    patch(route('grp.models.delivery_note.update_address', $deliveryNote->id), ['address' => $newAddress])->assertForbidden();

    actingAsUserWithRoles($user, [RolesEnum::getRoleName(RolesEnum::CUSTOMER_SERVICE_CLERK->value, $deliveryNote->shop)]);
    patch(route('grp.models.delivery_note.update_address', $deliveryNote->id), ['address' => $newAddress])->assertSessionHasNoErrors();

    $deliveryNote->refresh();
    expect($deliveryNote->deliveryAddress->address_line_1)->toBe('Via Nuova 7')
        ->and($deliveryNote->address_id)->not->toBe($oldAddress->id)
        ->and($oldAddress->refresh()->address_line_1)->toBe($oldLine)
        ->and($deliveryNote->delivery_country_id)->toBe($countryId);

    $deliveryNote->updateQuietly(['delivery_locked' => false]);
    patch(route('grp.models.delivery_note.update_address', $deliveryNote->id), ['address' => [...$newAddress, 'address_line_1' => 'Via Unlocked 1']])->assertSessionHasNoErrors();
    expect($deliveryNote->refresh()->deliveryAddress->address_line_1)->toBe('Via Unlocked 1')
        ->and($deliveryNote->deliveryAddress->is_fixed)->toBeFalse();
    $deliveryNote->updateQuietly(['delivery_locked' => true]);

    $state = $deliveryNote->state;
    $deliveryNote->updateQuietly(['state' => DeliveryNoteStateEnum::DISPATCHED]);
    patch(route('grp.models.delivery_note.update_address', $deliveryNote->id), ['address' => [...$newAddress, 'address_line_1' => 'Too late']])->assertSessionHasErrors('address');
    expect($deliveryNote->refresh()->deliveryAddress->address_line_1)->toBe('Via Unlocked 1');
    $deliveryNote->updateQuietly(['state' => $state]);

    actingAsUserWithRoles($user, $originalRoles);
});

test('a delivery note whose order number another shop of the company already used carries the shop code', function () {
    $otherShop     = \App\Actions\Catalogue\Shop\StoreShop::run($this->organisation, \App\Models\Catalogue\Shop::factory()->definition());
    $otherCustomer = createOwnCustomer($otherShop, 'delivery-note-reference-clash-other');
    $otherOrder    = \App\Actions\Ordering\Order\StoreOrder::make()->action($otherCustomer, [
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ]);

    $customer = createOwnCustomer($this->shop, 'delivery-note-reference-clash');
    $order    = createOrder($customer, $this->product);
    if ($order->state == OrderStateEnum::CREATING) {
        $order = SubmitOrder::make()->action($order);
    }

    StoreDeliveryNote::make()->action($otherOrder, [
        'reference'        => $order->reference,
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);

    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);

    expect($deliveryNote)->toBeInstanceOf(DeliveryNote::class)
        ->and($deliveryNote->reference)->toBe(Str::upper($this->shop->code).'-'.$order->reference);
});

test('an external shop is told what was picked when the label is made and what was dispatched afterwards', function (string $platform) {
    Queue::fake();
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this, 7);
    $order = $deliveryNote->orders()->first();
    $item->transaction->updateQuietly(['quantity_ordered' => 10, 'quantity_bonus' => 0, 'marketplace_id' => 'order:line-1']);
    $order->updateQuietly(['external_id' => 'ext-1', 'marketplace_id' => 'gid://shopify/Order/1']);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $notPicked    = $item->transaction->refresh()->replicate();
    $notPicked->fill(['marketplace_id' => 'order:line-2', 'quantity_picked' => 0])->saveQuietly();

    $original = $this->shop->only(['type', 'engine']);
    $this->shop->updateQuietly(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::EXTERNAL, 'engine' => $platform]);

    $sent = [];
    if ($platform === 'shopify') {
        $action = \App\Actions\Catalogue\Shop\External\Shopify\UpdateShippingShopifyOrder::partialMock();
        $action->shouldReceive('isShopifyPushAllowed')->andReturnTrue();
        $action->shouldReceive('getShopifyExternalShopUser')->andReturn(new \App\Models\Dropshipping\ShopifyUser());
        $action->shouldReceive('getShopifyExternalShopBlockedReason')->andReturnNull();
        $action->shouldReceive('getShopifyExternalShopOrderFulfillmentOrders')->andReturn(['order' => ['fulfillmentOrders' => ['nodes' => [[
            'id'               => 'fo-1',
            'status'           => 'IN_PROGRESS',
            'supportedActions' => [['action' => 'CREATE_FULFILLMENT']],
            'lineItems'        => ['nodes' => [
                ['id' => 'line-1', 'remainingQuantity' => 10, 'lineItem' => ['id' => 'order:line-1']],
                ['id' => 'line-2', 'remainingQuantity' => 10, 'lineItem' => ['id' => 'order:line-2']],
            ]],
        ]]]]]);
        $action->shouldReceive('createShopifyExternalShopFulfillment')->andReturnUsing(function ($user, array $fulfillment) use (&$sent) {
            $sent[] = $fulfillment['lineItemsByFulfillmentOrder'][0]['fulfillmentOrderLineItems'];

            return ['fulfillmentCreate' => ['fulfillment' => ['id' => 'f-1']]];
        });
    } else {
        \App\Models\Dropshipping\WixUser::create([
            'group_id'         => $this->group->id,
            'organisation_id'  => $this->organisation->id,
            'external_shop_id' => $this->shop->id,
            'wix_instance_id'  => Str::random(8),
            'name'             => 'wix external',
        ]);
        $action = \App\Actions\Catalogue\Shop\External\Wix\UpdateShippingWixOrder::partialMock();
        $action->shouldReceive('createWixOrderFulfillment')->andReturnUsing(function ($user, $orderId, array $fulfillment) use (&$sent) {
            $sent[] = $fulfillment['lineItems'];

            return [];
        });
    }

    app()->detectEnvironment(fn () => 'production');
    try {
        expect((float) $item->transaction->refresh()->quantity_dispatched)->toBe(0.0);
        $atLabel = $action->handle($deliveryNote->refresh());

        $item->transaction->updateQuietly(['state' => 'dispatched', 'quantity_picked' => 7, 'quantity_dispatched' => 5]);
        $notPicked->updateQuietly(['state' => 'dispatched', 'quantity_dispatched' => 0]);
        $order->refresh()->updateQuietly(['data' => []]);
        $afterDispatch = $action->handle($deliveryNote->refresh());

        $item->transaction->updateQuietly(['quantity_dispatched' => 0]);
        $order->refresh()->updateQuietly(['data' => []]);
        $nothingShipped = $action->handle($deliveryNote->refresh());
    } finally {
        app()->detectEnvironment(fn () => 'testing');
        $this->shop->updateQuietly($original);
        $action::clearFake();
    }

    expect($atLabel['status'])->toBe('success')
        ->and($afterDispatch['status'])->toBe('success')
        ->and($nothingShipped['status'])->toBe('fail')
        ->and($sent)->toBe([
            [['id' => 'line-1', 'quantity' => 7]],
            [['id' => 'line-1', 'quantity' => 5]],
        ]);
})->with(['shopify', 'wix']);

test('a dispatched wix channel order reports only the quantities that were shipped', function () {
    $sent    = [];
    $wixUser = \Mockery::mock(\App\Models\Dropshipping\WixUser::class)->makePartial();
    $wixUser->shouldReceive('createOrderFulfillment')->andReturnUsing(function ($orderId, array $fulfillment) use (&$sent) {
        $sent[] = $fulfillment['lineItems'];

        return [];
    });
    $line = fn (string $id, int $dispatched) => (new Transaction())->forceFill([
        'platform_transaction_id' => $id,
        'state'                   => 'dispatched',
        'quantity_ordered'        => 10,
        'quantity_dispatched'     => $dispatched,
    ]);
    $order = (new Order())->forceFill(['platform_order_id' => 'wix-order'])
        ->setRelation('customerSalesChannel', (new \App\Models\Dropshipping\CustomerSalesChannel())->setRelation('user', $wixUser));

    $order->setRelation('transactions', collect([$line('shipped', 7), $line('missing', 0)]));
    \App\Actions\Dropshipping\Wix\Order\FulfilOrderToWix::run($order);

    $order->setRelation('transactions', collect([$line('missing', 0)]));
    \App\Actions\Dropshipping\Wix\Order\FulfilOrderToWix::run($order);

    expect($sent)->toBe([[['id' => 'shipped', 'quantity' => 7]]]);
});
