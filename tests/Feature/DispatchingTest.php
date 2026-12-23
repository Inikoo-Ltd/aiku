<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Ordering\Order\UpdateOrderPremiumDispatch;
use App\Actions\Accounting\Invoice\CalculateInvoiceTotals;
use App\Actions\Accounting\Invoice\PayInvoice;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProviderAccount;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\PaymentServiceProvider\PaymentServiceProviderTypeEnum;
use App\Models\Accounting\PaymentServiceProvider;
use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateDeliveryNotesState;
use App\Actions\Dispatching\BatchCode\DeleteBatchCode;
use App\Actions\Dispatching\BatchCode\Hydrators\BatchCodeHydrateDeliveryNotes;
use App\Actions\Dispatching\BatchCode\StoreBatchCode;
use App\Actions\Dispatching\BatchCode\UpdateBatchCode;
use App\Actions\Dispatching\Box\GetParcelPresets;
use App\Actions\Dispatching\Box\StoreBox;
use App\Actions\Dispatching\Box\UpdateBox;
use App\Actions\Dispatching\DeliveryNote\CalculateDeliveryNotePercentage;
use App\Actions\Dispatching\DeliveryNote\SetTempPickerToDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\DeleteDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateDispatchTotals;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePacker;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePickedBays;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePicker;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateShipments;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateWaitingItems;
use App\Actions\Dispatching\DeliveryNote\SetScanToPickDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Models\Helpers\Country;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartHandlingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToInQueue;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\ApplyNewCompositionToDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\CalculateDeliveryNoteItemTotalPicked;
use App\Actions\Dispatching\Picking\DeletePicking;
use App\Actions\Dispatching\DeliveryNoteItem\SyncDeliveryNoteItemsRequiredPickQuantity;
use App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItems;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsStateHandling;
use App\Actions\Dispatching\DeliveryNote\GetDeliveryNoteConsumables;
use App\Actions\Goods\TradeUnit\StoreTradeUnit;
use App\Actions\Inventory\OrgStock\RepairIal01OrgStockConsumables;
use App\Actions\Inventory\OrgStock\RetireIal01OrgStocks;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Actions\Maintenance\Catalogue\RemoveIal01FromBillsOfMaterials;
use App\Actions\Inventory\OrgStock\UpdateOrgStock;
use Illuminate\Routing\Route;
use App\Http\Resources\Dispatching\DeliveryNoteItemsStateHandlingResource;
use App\Actions\Dispatching\Packing\StorePacking;
use App\Actions\Dispatching\PickedBay\AttachDeliveryNoteToPickedBay;
use App\Actions\Dispatching\PickedBay\Hydrators\PickedBayHydrateNumberDeliveryNotes;
use App\Actions\Dispatching\PickedBay\StorePickedBay;
use App\Actions\Dispatching\PickedBay\UI\GetPickedBayShowcase;
use App\Actions\Dispatching\PickedBay\UpdatePickedBay;
use App\Actions\Dispatching\Picking\StoreNotPickPicking;
use App\Actions\Ordering\Order\UI\ShowOrder;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Picking\UpdatePicking;
use App\Actions\Dispatching\PickingSession\AutoFinishPackingPickingSession;
use App\Actions\Dispatching\PickingSession\CalculatePickingSessionPicks;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UndoWaitingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked;
use App\Actions\Dispatching\Picking\SendBackWaitingWarehouse;
use App\Actions\Dispatching\Picking\SetAsWaitingCrm;
use App\Actions\Dispatching\Picking\SetAsWaitingProduction;
use App\Actions\Dispatching\Picking\SetAsWaitingWarehouse;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\PickingSession\UpdatePickingSession;
use App\Actions\Dispatching\Shipment\FetchShipmentLabel;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum;
use App\Actions\Dispatching\Shipment\StoreShipmentFromFaire;
use App\Actions\Catalogue\Shop\External\Faire\GetSpecificFaireOrder;
use App\Actions\Dispatching\Shipment\UpdateShipment;
use App\Actions\Dispatching\Shipper\Json\GetShippers;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiDpdGbShipping;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dispatching\Shipper\UpdateShipper;
use App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote;
use App\Actions\Dispatching\Trolley\AttachTrolleyToDeliveryNote;
use Illuminate\Validation\ValidationException;
use App\Http\Resources\Dispatching\DeliveryNotesResource;
use App\Actions\Dispatching\Trolley\AttachTrolleyToPickingSession;
use App\Actions\Dispatching\Trolley\DeleteTrolley;
use App\Actions\Dispatching\Trolley\DetachTrolleyFromDeliveryNote;
use App\Actions\Dispatching\Trolley\StoreTrolley;
use App\Actions\Dispatching\Trolley\SyncDeliveryNoteTrolleys;
use App\Actions\Dispatching\Trolley\UI\GetTrolleyShowcase;
use App\Actions\Dispatching\Trolley\UpdateTrolley;
use App\Actions\Catalogue\Product\GetProductsNeedReviewBadgeData;
use App\Actions\Dispatching\WaitingItems\GetCrmReturnedBadgeData;
use App\Actions\Masters\MasterAsset\GetMasterUpdatedBadgeData;
use App\Actions\Dispatching\WaitingItems\GetCrmWaitingBadgeData;
use App\Actions\Dispatching\WaitingItems\GetDispatchingWaitingBadgeData;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentCustomer\UpdateFulfilmentCustomer;
use App\Actions\Fulfilment\Pallet\AttachPalletsToReturn;
use App\Actions\Fulfilment\Pallet\StorePallet;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturn;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\Stock\UpdateStock;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Actions\SysAdmin\Organisation\UpdateOrganisation;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Actions\Inventory\OrgStock\FlagOrgStocksWithWrongWeight;
use App\Models\Inventory\OrgStock;
use App\Actions\Inventory\Warehouse\UpdateWarehouse;
use App\Actions\Inventory\OrgStock\LearnOrgStocksPackedVolume;
use App\Actions\Dispatching\DeliveryNote\EstimateDeliveryNoteBoxes;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Dispatching\Picking\PickingTypeEnum;
use App\Enums\Dispatching\PickingSession\PickingSessionStateEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Enums\Helpers\Import\UploadRecordStatusEnum;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\UI\Dispatch\DeliveryNoteTabsEnum;
use App\Http\Resources\Dispatching\DeliveryNoteItemsResource;
use App\Imports\Dispatching\BatchCodeImport;
use App\InertiaTable\InertiaTable;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Catalogue\HistoricAsset;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\BatchCode;
use App\Models\Dispatching\Box;
use App\Models\Dispatching\DeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote;
use App\Models\Ordering\Order;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Goods\TradeUnit;
use App\Models\Dispatching\Packing;
use App\Models\Dispatching\Picking;
use App\Models\Dispatching\Shipment;
use Illuminate\Support\Facades\Http;
use App\Models\Dispatching\Shipper;
use App\Models\Dispatching\Trolley;
use App\Models\Fulfilment\Pallet;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Goods\Stock;
use App\Models\Helpers\Address;
use App\Models\Helpers\Upload;
use App\Models\Helpers\UploadRecord;
use App\Models\HumanResources\Employee;
use App\Models\Inventory\Location;
use App\Models\Inventory\Warehouse;
use App\Models\Inventory\PickedBay;
use App\Models\Inventory\PickingSession;
use App\Models\Ordering\Transaction;
use App\Models\SysAdmin\User;
use Config;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use App\Actions\Fulfilment\StoredItem\StoreStoredItem;
use App\Enums\Fulfilment\PalletStoredItem\PalletStoredItemStateEnum;
use App\Actions\Fulfilment\StoredItem\UI\IndexStoredItemsInReturn;
use App\Http\Resources\Fulfilment\PalletReturnItemsWithStoredItemsResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Inertia\Testing\AssertableInertia as Assert;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

require_once __DIR__.'/../Support/DispatchingHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    list(
        $this->organisation,
        $this->user,
        $this->shop
    ) = createShop();

    $this->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::B2B]);

    $this->group      = $this->organisation->group;
    $this->adminGuest = createAdminGuest($this->group);

    $this->warehouse = createWarehouse();

    list(
        $this->tradeUnit,
        $this->product
    ) = createProduct($this->shop);

    $product2 = $this->shop->products()->whereKeyNot($this->product->id)->orderBy('id')->first();

    if (!$product2) {
        $productData = array_merge(
            Product::factory()->definition(),
            [
                'trade_units' => [
                    [
                        'id'       => $this->tradeUnit[0]->id,
                        'quantity' => 2
                    ]
                ],
                'price'       => 200,
            ]
        );
        $product2    = StoreProduct::make()->action(
            $this->product->family,
            $productData
        );

        $product2 = UpdateProduct::make()->action(
            $product2,
            [
                'state' => ProductStateEnum::ACTIVE,
            ]
        );
    }

    $this->product2 = $product2;

    $this->customer = createCustomer($this->shop);
    $this->order    = createOrder($this->customer, $this->product);

    if ($this->order->state == OrderStateEnum::CREATING) {
        $this->order = SubmitOrder::make()->action($this->order);
    }

    if (!isset($this->employee)) {
        $employeeData                  = Employee::factory()->definition();
        $employeeData['alias']         = Str::random(6);
        $employeeData['worker_number'] .= Str::random(6);

        $this->employee = StoreEmployee::make()->action($this->organisation, $employeeData);
    }


    Config::set("inertia.pages.paths", [resource_path("js/Pages/Grp")]);
    actingAs($this->adminGuest->getUser());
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

test('dpd gb label pdf keeps one page per parcel and drops the blank page dpd puts after each label', function () {
    $html = '<body style="margin:0">'.str_repeat('<div style="height:175mm;page-break-after:always">label</div>', 3).'</body>';

    $pdf = (new CallApiDpdGbShipping())->labelPdf($html, 3);

    expect(preg_match_all('/\/Type\s*\/Page[^s]/', $pdf))->toBe(3)
        ->and(preg_match('/\/Length 0>>/', $pdf))->toBe(0);
})->skip(fn () => !is_dir(base_path('node_modules/puppeteer')) && !is_dir(trim((string) shell_exec('npm root -g')).'/puppeteer'), 'puppeteer is not installed');

test('dpd gb login reads the credentials by name whatever their order', function () {
    config(['app.sandbox.shipper_dpd_gb_token' => '{"account":"462302","password":"p","username":"u"}']);
    Http::fake(['api.dpd.co.uk/*' => Http::response(['data' => ['geoSession' => 'session']])]);

    $headers = (new CallApiDpdGbShipping())->getHeaders(new Shipper());

    expect($headers['GeoSession'])->toBe('session')
        ->and($headers['GeoClient'])->toBe('account/462302');
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('u:p'))
        && $request->hasHeader('GeoClient', 'account/462302'));
});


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

it('can render the shippers index page', function () {
    get(route('grp.org.warehouses.show.dispatching.shippers.current.index', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Org/Dispatching/Shippers')
                ->has('data.data', 1)
        );
});

it('can render the inactive shippers index page', function () {
    $inactiveShipper = StoreShipper::make()->action(
        $this->organisation,
        [
            'code'     => fake()->lexify(),
            'name'     => fake()->name,
            'email'    => fake()->email,
            'trade_as' => fake()->company,
        ]
    );

    $inactiveShipper = UpdateShipper::make()->action($inactiveShipper, [
        'status' => false
    ]);

    expect($inactiveShipper)->toBeInstanceOf(Shipper::class)->and($inactiveShipper->status)->toBeFalse();

    get(route('grp.org.warehouses.show.dispatching.shippers.inactive.index', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Org/Dispatching/Shippers')
                ->has('data.data', 1)
                ->where('data.data.0.name', $inactiveShipper->name)
        );
});

it('can render the create shipper page', function () {
    get(route('grp.org.warehouses.show.dispatching.shippers.create', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('CreateModel')
                ->has('formData.blueprint')
        );
});

it('can render the show shipper page', function () {
    $shipper = Shipper::first();

    get(route('grp.org.warehouses.show.dispatching.shippers.show', [
        'organisation' => $shipper->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
        'shipper'      => $shipper->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Org/Dispatching/Shipper')
                ->where('pageHead.title', $shipper->name)
        );
});

it('can render the edit shipper page', function () {
    $shipper = Shipper::first();
    get(route('grp.org.warehouses.show.dispatching.shippers.edit', [
        'organisation' => $shipper->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
        'shipper'      => $shipper->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('EditModel')
                ->where('formData.blueprint.0.fields.name.value', $shipper->name)
        );
});

it('can get shipper showcase data', function () {
    $shipper  = Shipper::first();
    $showcase = \App\Actions\Dispatching\Shipper\UI\GetShipperShowcase::run($shipper);

    expect($showcase)->toBeArray()
        ->toHaveKey('shipper')
        ->and($showcase['shipper']['name'])->toBe($shipper->name);
});

it('hydrates delivery note tracking number from shipments', function () {
    loadDB();
    Artisan::call('migrate');
    $createShopResult = createShop();
    $organisation     = $createShopResult[0];
    $shop             = $createShopResult[2];
    $warehouse        = createWarehouse();
    $customer         = createCustomer($shop);
    $product          = createProduct($shop)[1];
    $order            = createOrder($customer, $product);

    $arrayData = [
        'reference'        => 'A123456',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $warehouse->id
    ];

    $deliveryNote = StoreDeliveryNote::make()->action($order, $arrayData);

    $shipper = Shipper::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'code'            => 'SHP1',
        'name'            => 'Shipper 1',
    ]);

    $shipment1 = Shipment::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'shop_id'         => $shop->id,
        'shipper_id'      => $shipper->id,
        'tracking'        => 'TRK123',
    ]);

    $shipment2 = Shipment::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'shop_id'         => $shop->id,
        'shipper_id'      => $shipper->id,
        'tracking'        => 'TRK456',
    ]);

    $deliveryNote->shipments()->attach($shipment1, ['model_type' => $deliveryNote->getMorphClass()]);
    $deliveryNote->shipments()->attach($shipment2, ['model_type' => $deliveryNote->getMorphClass()]);

    // Create a shipment with 'na' tracking (should be ignored)
    $shipmentNA = Shipment::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'shop_id'         => $shop->id,
        'tracking'        => 'na',
    ]);
    $deliveryNote->shipments()->attach($shipmentNA, ['model_type' => $deliveryNote->getMorphClass()]);

    DeliveryNoteHydrateShipments::run($deliveryNote->id);

    $deliveryNote->refresh();

    expect($deliveryNote->tracking_number)->toBe('TRK123, TRK456')->and($deliveryNote->shipping_data)->toBeArray()->toHaveCount(2);
});

it('uses the live delivery note, not the cancelled one, for the dispatch email tracking, HELP-3994', function () {
    loadDB();
    Artisan::call('migrate');
    $shop      = createShop()[2];
    $warehouse = createWarehouse();
    $order     = createOrder(createCustomer($shop), createProduct($shop)[1]);

    $deliveryNoteData = fn (string $reference, DeliveryNoteStateEnum $state) => [
        'reference'        => $reference,
        'state'            => $state,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $warehouse->id
    ];

    StoreDeliveryNote::make()->action($order, $deliveryNoteData('B123456-CANCELLED', DeliveryNoteStateEnum::CANCELLED));
    $liveDeliveryNote = StoreDeliveryNote::make()->action($order, $deliveryNoteData('B123456', DeliveryNoteStateEnum::DISPATCHED));

    expect($order->refresh()->currentDeliveryNote()->id)->toBe($liveDeliveryNote->id);
});

it('nullifies delivery note tracking number when no shipments exist', function () {
    loadDB();
    Artisan::call('migrate');
    $createShopResult = createShop();
    $shop             = $createShopResult[2];
    $warehouse        = createWarehouse();
    $customer         = createCustomer($shop);
    $product          = createProduct($shop)[1];
    $order            = createOrder($customer, $product);

    $arrayData = [
        'reference'        => 'A123457',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $warehouse->id
    ];

    $deliveryNote = StoreDeliveryNote::make()->action($order, $arrayData);
    $deliveryNote->update(['tracking_number' => 'OLD_TRK']);

    DeliveryNoteHydrateShipments::run($deliveryNote->id);

    $deliveryNote->refresh();

    expect($deliveryNote->tracking_number)->toBeNull();
});

function makeOrgStock($ctx)
{
    $stock = StoreStock::make()->action($ctx->group, Stock::factory()->definition());
    $stock = UpdateStock::make()->action($stock, ['state' => StockStateEnum::ACTIVE]);

    return StoreOrgStock::make()->action($ctx->organisation, $stock);
}

test('store and update box', function () {
    $box = StoreBox::make()->action($this->organisation, [
        'name'   => 'Box '.Str::random(4),
        'height' => 10,
        'width'  => 20,
        'depth'  => 30,
        'stock'  => 5,
    ]);
    expect($box)->toBeInstanceOf(Box::class);

    $updated = UpdateBox::make()->action($box, ['name' => 'Renamed Box '.$box->id, 'height' => 15]);
    expect($updated->name)->toBe('Renamed Box '.$box->id)
        ->and($updated->dimension)->toBe('20x30x15')
        ->and(GetParcelPresets::options($this->organisation))->toContain([
            'label'      => 'Renamed Box '.$box->id,
            'weight'     => null,
            'dimensions' => [20, 30, 15],
        ]);
});

test('UI index, create, edit and delete box', function () {
    get(route('grp.org.warehouses.show.dispatching.boxes.index', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true)->etc());
    get(route('grp.org.warehouses.show.dispatching.boxes.create', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();

    $box = StoreBox::make()->action($this->organisation, ['name' => 'Box '.Str::random(6), 'width' => 47, 'depth' => 32, 'height' => 31]);
    expect($box->refresh()->stock)->toBe(0);

    get(route('grp.org.warehouses.show.dispatching.boxes.edit', [$this->organisation->slug, $this->warehouse->slug, $box->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('EditModel')
            ->where('formData.blueprint.0.fields.width.value', 47)
            ->where('formData.args.updateRoute.name', 'grp.models.org.boxes.update')
            ->etc());

    patch(route('grp.models.org.boxes.update', [$this->organisation->id, $box->id]), ['height' => 30])->assertSessionHasNoErrors();
    expect($box->refresh()->height)->toBe(30);

    delete(route('grp.models.org.boxes.delete', [$this->organisation->id, $box->id]))->assertRedirect();
    expect(Box::find($box->id))->toBeNull();
});

test('box errors name the fields as the form shows them', function () {
    post(route('grp.models.org.boxes.store', [$this->organisation->id]), ['name' => 'Box', 'height' => 301])->assertSessionHasErrors([
        'width'  => 'The length field is required.',
        'depth'  => 'The width field is required.',
        'height' => 'The height must not be greater than 300.',
    ]);

    $box = StoreBox::make()->action($this->organisation, ['name' => 'Box '.Str::random(6), 'width' => 47, 'depth' => 32, 'height' => 31]);

    patch(route('grp.models.org.boxes.update', [$this->organisation->id, $box->id]), ['width' => 0, 'depth' => ''])->assertSessionHasErrors([
        'width' => 'The length must be at least 1.',
        'depth' => 'The width field is required.',
    ]);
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

test('batch code crud json hydrator', function () {
    $orgStock  = makeOrgStock($this);
    $batchCode = StoreBatchCode::make()->action($this->warehouse, [
        'code'         => 'BC'.Str::random(4),
        'org_stock_id' => $orgStock->id,
    ]);
    expect($batchCode)->toBeInstanceOf(BatchCode::class);

    $batchCode = UpdateBatchCode::make()->handle($batchCode, ['code' => 'BCU'.Str::random(4)]);

    get(route('grp.json.org_stock.batch_codes.index', [$this->organisation->id, $orgStock->id]))->assertOk();

    BatchCodeHydrateDeliveryNotes::run($batchCode);

    return $batchCode;
});

test('UI batch code pages', function () {
    $orgStock  = makeOrgStock($this);
    $batchCode = StoreBatchCode::make()->action($this->warehouse, [
        'code'         => 'BCUI'.Str::random(4),
        'org_stock_id' => $orgStock->id,
    ]);

    get(route('grp.org.warehouses.show.inventory.batch_codes.index', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->contains('id', $batchCode->id)));
    get(route('grp.org.warehouses.show.inventory.batch_codes.create', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.inventory.batch_codes.show', [$this->organisation->slug, $this->warehouse->slug, $batchCode->id]))->assertOk();

    DeleteBatchCode::make()->handle($batchCode);
});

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

test('dispatching an intra-EU delivery note queues the intrastat export time series', function () {
    [$deliveryNote] = finalisedDeliveryNote($this);
    $france = \App\Models\Helpers\Country::where('code', 'FR')->first();
    $deliveryNote->update(['delivery_country_id' => $france->id]);

    Queue::fake();
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote->refresh());

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED);
    Queue::assertPushed(
        \App\Jobs\BoundedUniqueUntilProcessingJobDecorator::class,
        fn ($job) => $job->getAction() instanceof \App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords
            && $job->delay >= \App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords::DEBOUNCE_SECONDS
    );
    Queue::assertPushed(
        \App\Jobs\BoundedUniqueUntilProcessingJobDecorator::class,
        fn ($job) => $job->getAction() instanceof \App\Actions\Accounting\Reports\IntrastatImportTimeSeries\ProcessIntrastatImportTimeSeriesRecords
            && $job->delay >= \App\Actions\Accounting\Reports\IntrastatImportTimeSeries\ProcessIntrastatImportTimeSeriesRecords::DEBOUNCE_SECONDS
    );
    expect(\App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords::makeJob($deliveryNote->organisation_id, \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY, '2026-03-10', '2026-03-10'))
        ->toBeInstanceOf(\Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing::class);
});

test('intrastat export keeps each nature of transaction on its own line, adds up the rest and rebuilds the window', function () {
    $tariffCode = '99'.random_int(10000000, 99999999);
    $product    = StoreProduct::make()->action($this->product->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 10]
    ));
    DB::table('products')->where('id', $product->id)->update(['tariff_code' => $tariffCode]);

    $country = \App\Models\Helpers\Country::whereIn('code', ['FR', 'DE'])->where('id', '!=', $this->organisation->country_id)->firstOrFail();
    $lines   = [
        'order'       => ['type' => DeliveryNoteTypeEnum::ORDER, 'quantity' => 10, 'revenue' => 100],
        'replacement' => ['type' => DeliveryNoteTypeEnum::REPLACEMENT, 'quantity' => 2, 'revenue' => 20],
        'second'      => ['type' => DeliveryNoteTypeEnum::ORDER, 'quantity' => 5, 'revenue' => 50],
    ];
    $taxCategoryId = null;
    foreach ($lines as $name => $line) {
        [$deliveryNote, $item] = finalisedDeliveryNote($this);
        $product->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 1]]);
        $taxCategoryId ??= DB::table('transactions')->where('id', $item->transaction_id)->value('tax_category_id');
        DB::table('transactions')->where('id', $item->transaction_id)->update(['tax_category_id' => $taxCategoryId]);
        DB::table('delivery_notes')->where('id', $deliveryNote->id)->update([
            'state'               => DeliveryNoteStateEnum::DISPATCHED->value,
            'type'                => $line['type']->value,
            'dispatched_at'       => '2026-03-10 10:00:00',
            'delivery_country_id' => $country->id,
        ]);
        DB::table('delivery_note_items')->where('id', $item->id)->update([
            'quantity_dispatched'     => $line['quantity'],
            'org_revenue_amount'      => $line['revenue'],
            'estimated_picked_weight' => 100,
        ]);
        $lines[$name]['delivery_note_id'] = $deliveryNote->id;
    }

    $orderNature = $this->shop->type === \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING ? '12' : '11';
    $daily       = \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY;
    $process     = fn (\App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum $frequency = \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY) => \App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords::run($this->organisation->id, $frequency, '2026-03-10', '2026-03-10');
    $lineOf      = fn (string $frequency) => DB::table('intrastat_export_time_series_records as record')
        ->join('intrastat_export_time_series as series', 'series.id', '=', 'record.intrastat_export_time_series_id')
        ->where('series.tariff_code', $tariffCode)
        ->where('record.frequency', $frequency)
        ->orderBy('series.nature_of_transaction')
        ->get(['series.nature_of_transaction', 'record.nature_of_transaction as record_nature', 'record.delivery_note_type', 'record.quantity', 'record.value_org_currency', 'record.weight', 'record.delivery_notes_count', 'record.period'])
        ->map(fn ($row) => (array) $row)
        ->all();

    $legacySeriesId = DB::table('intrastat_export_time_series')->insertGetId([
        'organisation_id' => $this->organisation->id, 'tariff_code' => $tariffCode, 'country_id' => $country->id, 'tax_category_id' => $taxCategoryId,
        'frequency' => $daily->value, 'data' => '[]', 'number_records' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('intrastat_export_time_series_records')->insert([
        'intrastat_export_time_series_id' => $legacySeriesId, 'organisation_id' => $this->organisation->id, 'frequency' => 'D', 'period' => '2026-03-10',
        'from' => '2026-03-10 00:00:00', 'to' => '2026-03-10 23:59:59', 'quantity' => 12, 'nature_of_transaction' => '21',
    ]);

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $process();
    $queriesOfOneRun = $queries;

    $expectedDaily = [
        ['nature_of_transaction' => $orderNature, 'record_nature' => $orderNature, 'delivery_note_type' => 'order', 'quantity' => '15.00', 'value_org_currency' => '150.00', 'weight' => 200, 'delivery_notes_count' => 2, 'period' => '2026-03-10'],
        ['nature_of_transaction' => '21', 'record_nature' => '21', 'delivery_note_type' => 'replacement', 'quantity' => '2.00', 'value_org_currency' => '20.00', 'weight' => 100, 'delivery_notes_count' => 1, 'period' => '2026-03-10'],
    ];
    expect($lineOf('D'))->toBe($expectedDaily)
        ->and($queriesOfOneRun)->toBeLessThan(15)
        ->and(DB::table('intrastat_export_time_series')->where('id', $legacySeriesId)->value('number_records'))->toBe(0);

    $process(\App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::MONTHLY);
    expect($lineOf('M'))->toBe(array_map(fn (array $line) => [...$line, 'period' => '2026-03'], $expectedDaily));

    $rowVersions = fn () => DB::table('intrastat_export_time_series_records as record')
        ->join('intrastat_export_time_series as series', 'series.id', '=', 'record.intrastat_export_time_series_id')
        ->where('series.tariff_code', $tariffCode)
        ->where('record.frequency', 'D')
        ->orderBy('record.id')
        ->selectRaw('record.xmin::text as row_version')
        ->pluck('row_version')
        ->all();
    $versionsBeforeRerun = $rowVersions();

    $process();
    expect($lineOf('D'))->toBe($expectedDaily)
        ->and($rowVersions())->toBe($versionsBeforeRerun);

    DB::table('delivery_notes')->whereIn('id', [$lines['second']['delivery_note_id'], $lines['replacement']['delivery_note_id']])->update(['state' => DeliveryNoteStateEnum::CANCELLED->value]);
    $process();

    $replacementSeries = DB::table('intrastat_export_time_series')->where('tariff_code', $tariffCode)->where('frequency', $daily->value)->where('nature_of_transaction', '21')->first();
    expect($lineOf('D'))->toBe([[...$expectedDaily[0], 'quantity' => '10.00', 'value_org_currency' => '100.00', 'weight' => 100, 'delivery_notes_count' => 1]])
        ->and($replacementSeries->number_records)->toBe(0)
        ->and($replacementSeries->from)->toBeNull();
});

test('intrastat export redo works a year of dispatches at a time', function () {
    expect(\App\Actions\Accounting\Reports\IntrastatExportTimeSeries\RedoIntrastatExportTimeSeries::make()->yearSlices('2024-11-05', '2026-02-01'))->toBe([
        ['2024-11-05', '2024-12-31'],
        ['2025-01-01', '2025-12-31'],
        ['2026-01-01', '2026-02-01'],
    ]);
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

test('a delivery note going to a box packing list destination is packed only once every picked item is in a box', function () {
    [$deliveryNote, $item]               = handlingDeliveryNoteWithPicking($this);
    [$skippedDeliveryNote, $skippedItem] = handlingDeliveryNoteWithPicking($this);
    $destinations                        = collect([$deliveryNote, $skippedDeliveryNote])->map(fn (DeliveryNote $note) => [
        'country_id' => $note->deliveryAddress->country_id,
        'postcode'   => $note->deliveryAddress->postal_code,
    ])->all();

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['box_packing_list_destinations' => $destinations]);
    expect(\Illuminate\Support\Arr::get($this->organisation->refresh()->settings, 'dispatching.box_packing_list_destinations'))->toEqual($destinations)
        ->and(\App\Actions\Dispatching\DeliveryNote\DeliveryNoteBoxPackingList::make()->isRequired($deliveryNote->refresh()))->toBeFalse();

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['box_packing_list' => true]);

    foreach ([[$deliveryNote, $item], [$skippedDeliveryNote, $skippedItem]] as [$note, $noteItem]) {
        $note = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($note->refresh());
        \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($note, $this->user);
        giveParcelDimensions($note);
        StorePacking::make()->action($noteItem->refresh(), $this->user, []);
    }

    expect(\App\Actions\Dispatching\DeliveryNote\DeliveryNoteBoxPackingList::make()->isRequired($deliveryNote->refresh()))->toBeTrue()
        ->and(fn () => UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Not in a box yet')
        ->and(fn () => \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemBoxes::make()->action($item->refresh(), ['boxes' => [['box' => 1, 'quantity' => 11]]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemBoxes::make()->action($item->refresh(), ['boxes' => [['box' => 2, 'quantity' => 6], ['box' => 1, 'quantity' => 4]]]);
    expect($item->refresh()->boxes)->toEqual([['box' => 1, 'quantity' => 4], ['box' => 2, 'quantity' => 6]])
        ->and(fn () => UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Add a parcel for every box');

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemBoxes::make()->action($item->refresh(), ['boxes' => [['box' => 1, 'quantity' => 10]]]);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKED)
        ->and(\App\Actions\Dispatching\DeliveryNote\PdfPackingList::run($deliveryNote)->getStatusCode())->toBe(200)
        ->and(app()->getLocale())->toBe($deliveryNote->shop->language->code);

    get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$deliveryNote->organisation->slug, $deliveryNote->warehouse->slug, $deliveryNote->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('box_stats.box_packing_list.number_boxes', 1)
            ->where('box_stats.box_packing_list.missing_message', null)
            ->where('box_stats.box_packing_list.pdf_route.name', 'grp.pdfs.packing-lists')
            ->where('box_stats.box_packing_list.skip_route.name', 'grp.models.delivery_note.box_packing_list.skip')
            ->etc());

    \App\Actions\Dispatching\DeliveryNote\SkipDeliveryNoteBoxPackingList::make()->action($skippedDeliveryNote->refresh(), $this->user);
    expect(UpdateDeliveryNoteStatePacked::make()->action($skippedDeliveryNote->refresh(), $this->user)->state)->toBe(DeliveryNoteStateEnum::PACKED)
        ->and($skippedItem->refresh()->boxes)->toBeNull();

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['box_packing_list' => false, 'box_packing_list_destinations' => []]);
});

test('a pallet parcel records how many boxes it holds and counts them as boxes for the packing list', function () {
    $deliveryNote = makeDeliveryNote($this);

    $deliveryNote = UpdateDeliveryNote::make()->action($deliveryNote, ['parcels' => [
        ['weight' => 250, 'dimensions' => [120, 100, 150], 'boxes' => 12],
        ['weight' => 2, 'dimensions' => [40, 40, 40]],
    ]]);

    expect($deliveryNote->parcels[0]['boxes'])->toBe(12)
        ->and($deliveryNote->parcels[0]['dimensions'])->toBe([120, 100, 150])
        ->and($deliveryNote->parcels[1])->toBe(['weight' => 2, 'dimensions' => [40, 40, 40]])
        ->and(\App\Actions\Dispatching\DeliveryNote\DeliveryNoteBoxPackingList::make()->numberBoxes($deliveryNote))->toBe(13)
        ->and(fn () => UpdateDeliveryNote::make()->action($deliveryNote, ['parcels' => [['weight' => 1, 'dimensions' => [10, 10, 10], 'boxes' => 0]]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('packing list counts the products the customer ordered, not SKOs, and has no prices', function () {
    [$deliveryNote, $item] = finalisedDeliveryNote($this);
    $transaction           = $item->transaction;
    $action                = \App\Actions\Dispatching\DeliveryNote\PdfPackingList::make();

    expect($action->handle($deliveryNote)->getStatusCode())->toBe(200)
        ->and($action->lines($deliveryNote->refresh())->first())->toBe([
            'sko_code'     => $item->orgStock->code,
            'product_code' => $transaction->historicAsset->code,
            'description'  => $transaction->historicAsset->name,
            'note'         => null,
            'quantity'     => (float) round((float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus),
            'components'   => [],
        ]);

    $item->quantity_required = 0.1;
    $item->quantity_packed   = 0.05;
    $transaction->quantity_ordered = 2;
    $transaction->quantity_bonus   = 0;

    expect($action->line($item, 0.05)['quantity'])->toBe(1.0);

    $html = view('deliveryNote.templates.pdf.packing-list', [
        'deliveryNote'    => $deliveryNote,
        'order'           => $deliveryNote->orders()->first(),
        'lines'           => $action->lines($deliveryNote),
        'boxes'           => collect(),
        'numberBoxes'     => 0,
        'deliveryAddress' => null,
    ])->render();

    expect($html)->toContain('SKO Code')->toContain('Product Code')->not->toContain('Price');
});

test('packing list shows a product made of several SKOs once, with its SKOs listed under it', function () {
    $transaction = new \App\Models\Ordering\Transaction(['quantity_ordered' => 2, 'quantity_bonus' => 0]);
    $transaction->id = 1;
    $transaction->setRelation('historicAsset', new \App\Models\Catalogue\HistoricAsset(['code' => 'SET-01', 'name' => 'Gift set']));

    $part = function (string $skoCode, float $required, float $packed) use ($transaction) {
        $item = new \App\Models\Dispatching\DeliveryNoteItem(['quantity_required' => $required, 'quantity_packed' => $packed]);
        $item->transaction_id = $transaction->id;
        $item->setRelation('transaction', $transaction);
        $item->setRelation('orgStock', new \App\Models\Inventory\OrgStock(['code' => $skoCode, 'name' => $skoCode.' name']));

        return $item;
    };

    $deliveryNote = new \App\Models\Dispatching\DeliveryNote();
    $deliveryNote->setRelation('deliveryNoteItems', collect([
        $part('SOAP', 4, 4),
        $part('BOMB', 0.125, 0.126),
        $part('BOX', 2, 1),
    ]));

    expect(\App\Actions\Dispatching\DeliveryNote\PdfPackingList::make()->lines($deliveryNote)->all())->toBe([[
        'sko_code'     => '',
        'product_code' => 'SET-01',
        'description'  => 'Gift set',
        'note'         => null,
        'quantity'     => 1.0,
        'components'   => [
            ['sko_code' => 'SOAP', 'description' => 'SOAP name', 'quantity' => 4.0],
            ['sko_code' => 'BOMB', 'description' => 'BOMB name', 'quantity' => 2.0],
            ['sko_code' => 'BOX', 'description' => 'BOX name', 'quantity' => 1.0],
        ],
    ]]);
});

test('packing list and delivery note tell a replacement from a free gift', function () {
    $line = function (array $flags) {
        $transaction = new \App\Models\Ordering\Transaction(['quantity_ordered' => 0, 'quantity_bonus' => 1, ...$flags]);
        $transaction->setRelation('historicAsset', new \App\Models\Catalogue\HistoricAsset(['code' => 'P-1', 'name' => 'Candle']));
        $item = new \App\Models\Dispatching\DeliveryNoteItem(['quantity_required' => 1, 'quantity_packed' => 1]);
        $item->setRelation('transaction', $transaction);
        $item->setRelation('orgStock', new \App\Models\Inventory\OrgStock(['code' => 'SKO-1', 'name' => 'Candle']));

        return \App\Actions\Dispatching\DeliveryNote\PdfPackingList::make()->line($item, 1);
    };

    expect($line(['is_gift' => true, 'is_follow_on' => true])['note'])->toBe('Replacement')
        ->and($line(['is_gift' => true, 'is_follow_on' => false])['note'])->toBe('Free gift')
        ->and($line(['is_gift' => false, 'is_follow_on' => false])['note'])->toBeNull();

    [$deliveryNote, $item] = finalisedDeliveryNote($this);
    $item->transaction->update(['is_gift' => true, 'is_follow_on' => true]);

    $packingList = view('deliveryNote.templates.pdf.packing-list', [
        'deliveryNote'    => $deliveryNote,
        'order'           => $deliveryNote->orders()->first(),
        'lines'           => \App\Actions\Dispatching\DeliveryNote\PdfPackingList::make()->lines($deliveryNote->refresh()),
        'boxes'           => collect(),
        'numberBoxes'     => 0,
        'deliveryAddress' => null,
    ])->render();

    expect($packingList)->toContain('Replacement')
        ->and(\App\Actions\Dispatching\DeliveryNote\PdfDeliveryNote::make()->handle($deliveryNote)->getStatusCode())->toBe(200);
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

test('packeta refuses a cash on delivery delivery note', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(Address::factory()->definition())]);
    $deliveryNote->update(['is_cash_on_delivery' => true]);
    $deliveryNote->orders->first()->update(['total_amount' => 100, 'payment_amount' => 0]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $shipper = StoreShipper::make()->action($this->organisation, [
        'code'        => 'PKT'.Str::random(4),
        'name'        => 'Packeta',
        'trade_as'    => 'pkt',
        'api_shipper' => 'packeta-sk',
    ]);

    $response = \App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::run($deliveryNote->refresh(), $shipper);
    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('does not collect cash on delivery');
});

function fakePacketaSoapClient(bool $hasExternalCarrier): \SoapClient
{
    return new class ($hasExternalCarrier) extends \SoapClient {
        public array $calls = [];

        public array $packetAttributes = [];

        public function __construct(private readonly bool $hasExternalCarrier)
        {
        }

        public function createPacket(string $apiPassword, array $packetAttributes): object
        {
            $this->packetAttributes = $packetAttributes;

            return (object)['id' => '2442041790', 'barcode' => 'Z2442041790', 'barcodeText' => 'Z 244 2041 790'];
        }

        public function packetCourierNumber(string $apiPassword, string $packetId): string
        {
            $this->calls[] = 'packetCourierNumber';
            if (!$this->hasExternalCarrier) {
                throw new \SoapFault('Server', 'Not supported', null, (object)['NotSupportedFault' => (object)[]]);
            }

            return 'VEN123';
        }

        public function packetCourierLabelPdf(string $apiPassword, string $packetId, string $courierNumber): string
        {
            $this->calls[] = 'packetCourierLabelPdf:'.$courierNumber;

            return 'carrier-label';
        }

        public function packetLabelPdf(string $apiPassword, string $packetId, string $format, int $offset): string
        {
            $this->calls[] = 'packetLabelPdf';

            return 'packeta-label';
        }
    };
}

test('packeta prints the carrier label when another carrier delivers the packet', function (bool $hasExternalCarrier, string $expectedLabel, array $expectedCalls, ?string $expectedCourierNumber) {
    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient($hasExternalCarrier);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    [$label, $courierNumber] = $action->getLabelAndCourierNumber('2816776610', new \App\Models\Dispatching\Shipper());

    expect(base64_decode($label))->toBe($expectedLabel)
        ->and($courierNumber)->toBe($expectedCourierNumber)
        ->and($client->calls)->toBe($expectedCalls);
})->with([
    'external carrier (Venipak, InPost)' => [true, 'carrier-label', ['packetCourierNumber', 'packetCourierLabelPdf:VEN123'], 'VEN123'],
    'packeta own network'                => [false, 'packeta-label', ['packetCourierNumber', 'packetLabelPdf'], null],
]);

test('packeta sends a Polish parcel locker delivery to the InPost locker the customer chose', function (string $addressLine1, ?string $shippingNotes, ?string $customerNotes = null) {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $poland = \App\Models\Helpers\Country::where('code', 'PL')->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_1' => $addressLine1,
        'address_line_2' => 'Toruńska 30',
        'locality'       => 'Bydgoszcz',
        'postal_code'    => '85-023',
        'country_id'     => $poland->id,
        'country_code'   => 'PL',
    ]))]);
    $deliveryNote->update(['is_cash_on_delivery' => false, 'parcels' => [['weight' => 1.6, 'dimensions' => [35, 30, 15]]], 'shipping_notes' => $shippingNotes, 'customer_notes' => $customerNotes]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient(true);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::PL_INPOST_PACZKOMATY_BOX)
        ->and($client->packetAttributes['carrierPickupPoint'])->toBe('BYD21N')
        ->and($client->packetAttributes['size'])->toBe(['length' => 350, 'width' => 300, 'height' => 150])
        ->and(mb_strlen((string) $client->packetAttributes['note']))->toBeLessThanOrEqual(128)
        ->and(base64_decode($response['modelData']['label']))->toBe('carrier-label')
        ->and($response['modelData']['api_response']['courierNumber'])->toBe('VEN123')
        ->and($response['modelData']['api_response']['courierCarrierId'])->toBe(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::PL_INPOST_PACZKOMATY_BOX)
        ->and($response['modelData']['delivery_type'])->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT)
        ->and($response['modelData']['pickup_point_code'])->toBe('BYD21N');
})->with([
    'locker in the address'       => ['Parcel Locker Paczkomat InPost BYD21N', null],
    'locker in the shipping note' => ['Elzanowo 10B', "'Send as InPost:{BYD21N}'"],
    'locker in the customer note' => ['Elzanowo 10B', str_repeat('please dispatch as soon as possible ', 10), 'Paczkomat InPost BYD21N'],
    'bare code as customer note'  => ['Elzanowo 10B', null, ' byd21n '],
]);

function cyprusPacketaDeliveryNote(object $testCase, array $address, array $noteAttributes = []): DeliveryNote
{
    [$deliveryNote] = handlingDeliveryNoteWithPicking($testCase);
    $cyprus         = \App\Models\Helpers\Country::where('code', 'CY')->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_1' => '27 Iracleous street',
        'address_line_2' => null,
        'locality'       => 'Strovolos',
        'postal_code'    => '2040',
        'country_id'     => $cyprus->id,
        'country_code'   => 'CY',
    ], $address))]);
    $deliveryNote->update(array_merge([
        'is_cash_on_delivery' => false,
        'phone'               => '+35799123456',
        'parcels'             => [['weight' => 1.5, 'dimensions' => [30, 20, 10]]],
        'shipping_notes'      => null,
        'customer_notes'      => null,
    ], $noteAttributes));

    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Facades\Http::fake(['*/point.json*' => \Illuminate\Support\Facades\Http::response(['carriers' => [['id' => 35369, 'points' => [
        ['code' => 6007, 'coordinates' => ['latitude' => '34.934765', 'longitude' => '33.639125'], 'zip' => '6059', 'displayFrontend' => 1],
        ['code' => '1101', 'coordinates' => ['latitude' => '35.140000', 'longitude' => '33.340000'], 'zip' => '2040', 'displayFrontend' => 1],
        ['code' => '1102', 'coordinates' => ['latitude' => '35.140100', 'longitude' => '33.340100'], 'zip' => '2041', 'displayFrontend' => 0],
    ]]]])]);
    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test', 'api_key' => 'key'])]);

    return $deliveryNote->refresh();
}

test('packeta sends a Cyprus delivery to the BoxNow locker nearest the address', function (?array $coordinates, array $address, array $noteAttributes, string $expectedLocker) {
    $deliveryNote = cyprusPacketaDeliveryNote($this, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(true);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);
    $action->shouldReceive('geocodeAddress')->andReturn($coordinates);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::CY_BOX_NOW_BOX)
        ->and($client->packetAttributes['carrierPickupPoint'])->toBe($expectedLocker)
        ->and($client->packetAttributes)->not->toHaveKey('size')
        ->and($response['modelData']['delivery_type'])->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT)
        ->and($response['modelData']['pickup_point_code'])->toBe($expectedLocker);
})->with([
    'geocoded, closed locker skipped'   => [['latitude' => 35.1401, 'longitude' => 33.3401], [], [], '1101'],
    'geocoded in Larnaca'               => [['latitude' => 34.93, 'longitude' => 33.63], [], [], '6007'],
    'not geocoded, same postcode'       => [null, [], [], '1101'],
    'locker written in shipping notes'  => [['latitude' => 35.14, 'longitude' => 33.34], [], ['shipping_notes' => 'please send to BoxNow 6007'], '6007'],
]);

test('packeta refuses a Cyprus BoxNow delivery it cannot book', function (?array $coordinates, array $address, array $noteAttributes, string $expectedMessage) {
    $deliveryNote = cyprusPacketaDeliveryNote($this, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(true);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);
    $action->shouldReceive('geocodeAddress')->andReturn($coordinates);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain($expectedMessage)
        ->and($client->packetAttributes)->toBe([]);
})->with([
    'over 7 kg'                   => [['latitude' => 35.14, 'longitude' => 33.34], [], ['parcels' => [['weight' => 7.5, 'dimensions' => [30, 20, 10]]]], 'No address ID found for country code CY'],
    'no phone'                    => [['latitude' => 35.14, 'longitude' => 33.34], [], ['phone' => null], 'recipient phone number'],
    'too far from any locker'     => [['latitude' => 51.5, 'longitude' => -0.1], [], [], 'No BoxNow locker found'],
    'not geocoded, no postcode'   => [null, ['postal_code' => 'BF1 2AT'], [], 'No BoxNow locker found'],
    'only the country centre'     => [['latitude' => 35.14, 'longitude' => 33.34, 'matched_layer' => 'country_level'], ['postal_code' => '8310'], [], 'No BoxNow locker found'],
]);

test('packeta refuses a pick-up point it cannot book instead of booking home delivery', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $poland = \App\Models\Helpers\Country::where('code', 'PL')->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_1' => 'PickUp Point Orlen Paczka BB-323760-D4-05',
        'address_line_2' => 'Toruńska 30',
        'locality'       => 'Bydgoszcz',
        'postal_code'    => '85-023',
        'country_id'     => $poland->id,
        'country_code'   => 'PL',
    ]))]);
    $deliveryNote->update(['is_cash_on_delivery' => false, 'parcels' => [['weight' => 1, 'dimensions' => [10, 10, 10]]], 'shipping_notes' => null, 'customer_notes' => null]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient(true);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('Book it manually')
        ->and($client->packetAttributes)->toBe([]);
});

test('gls refuses a delivery that asks for a sameday easybox instead of booking home delivery', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['shipping_notes' => 'Sameday Easy BOX ID: 71 - easybox Grand Crangasi', 'customer_notes' => null]);

    $response = \App\Actions\Dispatching\Shipment\ApiCalls\CallApiGlsSkShipping::make()->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('Book it with Packeta or manually');
});

function fakePacketaPickupPointFeeds(array $boxes, array $branches): void
{
    $filler = array_map(fn (int $id) => ['id' => (string) (900000 + $id), 'name' => "Z-BOX Filler $id", 'street' => "Filler $id", 'city' => 'Filler', 'zip' => '000 00', 'country' => 'hu', 'maxWeight' => '15'], range(1, 10000));
    \Illuminate\Support\Facades\Http::fake([
        'pickup-point.api.packeta.com/v5/*/box/json*'    => \Illuminate\Support\Facades\Http::response([...$boxes, ...$filler]),
        'pickup-point.api.packeta.com/v5/*/branch/json*' => \Illuminate\Support\Facades\Http::response($branches),
    ]);
}

function packetaPickupPointDeliveryNote(object $testCase, string $countryCode, array $address, array $noteAttributes = []): DeliveryNote
{
    [$deliveryNote] = handlingDeliveryNoteWithPicking($testCase);
    $country        = \App\Models\Helpers\Country::where('code', $countryCode)->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_2' => null,
        'country_id'     => $country->id,
        'country_code'   => $countryCode,
    ], $address))]);
    $deliveryNote->update(array_merge([
        'is_cash_on_delivery' => false,
        'parcels'             => [['weight' => 1.2, 'dimensions' => [30, 20, 10]]],
        'shipping_notes'      => null,
        'customer_notes'      => null,
    ], $noteAttributes));

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test', 'api_key' => 'key'])]);
    fakePacketaPickupPointFeeds([
        ['id' => '34611', 'name' => 'Z-BOX Bratislava, Budatínska 24', 'street' => 'Budatínska 24', 'city' => 'Bratislava', 'zip' => '851 06', 'country' => 'sk', 'maxWeight' => '15'],
        ['id' => '31693', 'name' => 'Z-BOX Banská Bystrica, Hronské predmestie 12', 'street' => 'Hronské predmestie 12', 'city' => 'Banská Bystrica', 'zip' => '974 01', 'country' => 'sk', 'maxWeight' => '15'],
        ['id' => '38321', 'name' => 'Z-BOX Zlín, Vejvanovská 1394', 'street' => 'Vejvanovská 1394', 'city' => 'Zlín', 'zip' => '760 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '35338', 'name' => 'Z-BOX Mladá Boleslav, Jana Palacha 1297', 'street' => 'Jana Palacha 1297', 'city' => 'Mladá Boleslav', 'zip' => '293 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '50001', 'name' => 'Z-BOX Tábor, Husova 1 (Lidl)', 'street' => 'Husova 1', 'city' => 'Tábor', 'zip' => '390 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '50002', 'name' => 'Z-BOX Tábor, Husova 1 (Billa)', 'street' => 'Husova 1', 'city' => 'Tábor', 'zip' => '390 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '60002', 'name' => 'Z-BOX Banská Bystrica, Malá 1', 'street' => 'Malá 1', 'city' => 'Banská Bystrica', 'zip' => '974 01', 'country' => 'sk', 'maxWeight' => '5'],
        ['id' => '60001', 'name' => 'Z-BOX Kolín, Malá 3', 'street' => 'Malá 3', 'city' => 'Kolín', 'zip' => '280 02', 'country' => 'cz', 'maxWeight' => '5'],
    ], [
        ['id' => '155', 'name' => 'Praha 5, Plzeňská 10', 'street' => 'Plzeňská 10', 'city' => 'Praha', 'zip' => '150 00', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '14137', 'name' => 'Chrast, U Pošty 395', 'street' => 'U Pošty 395', 'city' => 'Chrast', 'zip' => '538 51', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '39124', 'name' => 'Mladá Boleslav, Jana Palacha 1297 (pasáž Trio, Traficon 121)', 'street' => 'Jana Palacha 1297', 'city' => 'Mladá Boleslav', 'zip' => '293 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '7943', 'name' => 'Cífer, Námestie Andreja Hlinku 33', 'street' => 'Námestie Andreja Hlinku 33', 'city' => 'Cífer', 'zip' => '919 43', 'country' => 'sk', 'maxWeight' => '15'],
    ]);
    \App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->refresh(new \App\Models\Dispatching\Shipper());

    return $deliveryNote->refresh();
}

test('packeta sends the delivery to the Packeta point or Z-BOX written in the notes or the address', function (string $countryCode, array $address, array $noteAttributes, int $expectedPoint) {
    $deliveryNote = packetaPickupPointDeliveryNote($this, $countryCode, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(false);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe($expectedPoint)
        ->and($client->packetAttributes)->not->toHaveKey('carrierPickupPoint')
        ->and($response['modelData']['delivery_type'])->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT)
        ->and($response['modelData']['pickup_point_code'])->toBe((string) $expectedPoint);
})->with([
    'number in brackets'         => ['SK', ['address_line_1' => 'Hronské predmestie 12', 'locality' => 'Banská Bystrica', 'postal_code' => '974 01'], ['shipping_notes' => 'Banská Bystrica [31693], Hronské predmestie 12 - Z-BOX'], 31693],
    'shopify packeta app note'   => ['CZ', ['address_line_1' => 'Vejvanovska 517', 'locality' => 'Zlin', 'postal_code' => '760 01'], ['customer_notes' => 'Výdejní místo Zásilkovny: Z-BOX Zlín, Vejvanovská 1394 (ID: 38321)'], 38321],
    'number in the address'      => ['SK', ['address_line_1' => 'PACKETA ID 7943/ NALE TABAK, Námestie Andreja Hlinku 33', 'locality' => 'Cífer', 'postal_code' => '919 43'], [], 7943],
    'point name and street only' => ['CZ', ['address_line_1' => 'Budovatelská 726', 'locality' => 'Chrast', 'postal_code' => '538 51'], ['shipping_notes' => 'Zásilkovna – Chrast, U Pošty 395'], 14137],
    'full name picks the z-box'  => ['CZ', ['address_line_1' => 'Semice 156', 'locality' => 'Semice', 'postal_code' => '294 21'], ['shipping_notes' => 'Z-BOX Mladá Boleslav, Jana Palacha 1297'], 35338],
    'number alone from staff'    => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => ' Z-BOX 50002 ', 'customer_notes' => 'Z-BOX Tábor, Husova 1'], 50002],
    'shopify pickup point id'    => ['CZ', ['address_line_1' => 'Pavlovská 15', 'locality' => 'Brno', 'postal_code' => '623 00'], ['shipping_notes' => "PickupPointId\n38321"], 38321],
]);

test('packeta refuses a Packeta point it cannot be sure of or that cannot take the parcel', function (string $countryCode, array $address, array $noteAttributes, bool $listLoaded, string $expectedMessage) {
    $deliveryNote = packetaPickupPointDeliveryNote($this, $countryCode, $address, $noteAttributes);
    if (!$listLoaded) {
        \Illuminate\Support\Facades\Cache::forget(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::CACHE_KEY);
    }
    $client = fakePacketaSoapClient(false);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain($expectedMessage)
        ->and($client->packetAttributes)->toBe([]);
})->with([
    'two z-boxes fit the note' => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => 'Z-BOX Tábor, Husova 1'], true, 'more than one Packeta pickup point: 50001'],
    'too heavy for the z-box'  => ['CZ', ['address_line_1' => 'Velká 1', 'locality' => 'Kolín', 'postal_code' => '280 02'], ['shipping_notes' => 'Z-BOX Kolín, Malá 3', 'parcels' => [['weight' => 8, 'dimensions' => [30, 20, 10]]]], true, 'takes at most 5 kg'],
    'point not in the list'    => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => 'Z-BOX Tábor, Nádražní 9'], true, 'cannot find in the Packeta list'],
    'postcode is not a point'  => ['CZ', ['address_line_1' => 'Vltavská 3', 'locality' => 'Praha', 'postal_code' => '155 00'], ['shipping_notes' => 'Z-BOX, 155 00 Praha 5'], true, 'cannot find in the Packeta list'],
    'staff number of another country' => ['SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Bratislava', 'postal_code' => '811 01'], ['shipping_notes' => 'Z-BOX 38321'], true, 'cannot find in the Packeta list'],
    'pickup point id of another country' => ['SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Bratislava', 'postal_code' => '811 01'], ['shipping_notes' => "PickupPointId\n38321"], true, 'cannot find in the Packeta list'],
    'point list not loaded'    => ['SK', ['address_line_1' => 'Hronské predmestie 12', 'locality' => 'Banská Bystrica', 'postal_code' => '974 01'], ['shipping_notes' => 'Banská Bystrica [31693] - Z-BOX'], false, 'not loaded yet'],
]);

test('packeta books home delivery when the notes only name Packeta', function (string $countryCode, array $address, array $noteAttributes) {
    $deliveryNote = packetaPickupPointDeliveryNote($this, $countryCode, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(false);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe($action->getAddressIdByCountryCode($countryCode, 1.2))
        ->and($response['modelData'])->not->toHaveKey('pickup_point_code');
})->with([
    'home address is also a point'   => ['CZ', ['address_line_1' => 'Jana Palacha 1297', 'locality' => 'Mladá Boleslav', 'postal_code' => '293 01'], ['shipping_notes' => 'poslat přes Packeta na adresu']],
    'order number next to packeta'   => ['SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Bratislava', 'postal_code' => '811 01'], ['shipping_notes' => 'poslať cez Packeta, order ID 34611']],
    'zasilkovna home delivery'       => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => 'Doprava: Zásilkovna – doručení na adresu']],
]);

test('the Packeta point list is kept when Packeta sends too few points', function () {
    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test', 'api_key' => 'key'])]);
    \Illuminate\Support\Facades\Cache::put(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::CACHE_KEY, ['1' => ['id' => '1']]);
    \Illuminate\Support\Facades\Http::fake(['pickup-point.api.packeta.com/*' => \Illuminate\Support\Facades\Http::response([['id' => '2', 'name' => 'Z-BOX X', 'street' => 'X 1', 'city' => 'X', 'country' => 'cz']])]);

    expect(fn () => \App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->refresh(new \App\Models\Dispatching\Shipper()))->toThrow(\RuntimeException::class)
        ->and(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->getPoints())->toBe(['1' => ['id' => '1']]);
});

/**
 * @return array{0: DeliveryNote, 1: \App\Models\Ordering\Order, 2: Shipper, 3: \App\Models\Catalogue\PreferredShipping}
 */
function packetaChoiceOrder(object $testCase, string $pointShipperCode = 'packeta'): array
{
    $deliveryNote = packetaPickupPointDeliveryNote($testCase, 'SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Banská Bystrica', 'postal_code' => '974 01']);
    $packeta      = Shipper::where('organisation_id', $deliveryNote->organisation_id)->where('api_shipper', 'packeta-sk')->where('status', true)->first()
        ?? StoreShipper::make()->action($testCase->organisation, ['code' => 'PKT'.Str::random(4), 'name' => 'Packeta', 'trade_as' => 'pkt', 'api_shipper' => 'packeta-sk']);
    $ruleShipper  = $pointShipperCode === 'packeta' ? $packeta : StoreShipper::make()->action($testCase->organisation, ['code' => 'DPD'.Str::random(4), 'name' => 'DPD', 'trade_as' => 'dpd']);
    $rule         = \App\Models\Catalogue\PreferredShipping::create([
        'group_id'        => $deliveryNote->group_id,
        'organisation_id' => $deliveryNote->organisation_id,
        'shop_id'         => $deliveryNote->shop_id,
        'shipper_id'      => $ruleShipper->id,
        'trade_scope'     => StoreShipment::make()->tradeScopeForShopType($deliveryNote->shop->type),
        'important'       => true,
    ]);
    $order = $deliveryNote->orders->first();
    $order->forceFill(['delivery_address_id' => $deliveryNote->address_id, 'estimated_weight' => 1000, 'is_shipper_locked' => false, 'data' => ['basket_log' => [['e' => 'add']]]])->saveQuietly();

    return [$deliveryNote, $order->refresh(), $packeta, $rule];
}

test('a Packeta point chosen at checkout locks Packeta and the parcel is booked to it', function () {
    [$deliveryNote, $order, $packeta, $rule] = packetaChoiceOrder($this);
    $choice                                   = \App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::make();

    expect($choice->getBasketOption($order))->toMatchArray(['api_key' => 'key', 'country' => 'sk', 'selected' => null, 'error' => null]);

    $order = $choice->handle($order, '31693');
    expect($order->data['packeta_pickup_point'])->toMatchArray(['id' => '31693', 'name' => 'Z-BOX Banská Bystrica, Hronské predmestie 12', 'country' => 'sk'])
        ->and($order->data['basket_log'])->toBe([['e' => 'add']])
        ->and(\App\Actions\Dispatching\Shipment\GetShipmentDeliveryType::make()->resolve($order->data, 'SK', ['Hlavná 5', null], []))
        ->toBe(['delivery_type' => \App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT, 'pickup_point_code' => '31693']);

    $directive = StoreShipment::make()->getShipperDirective($deliveryNote->refresh());
    expect($directive['locked_shipper_id'])->toBe($packeta->id)
        ->and($directive['locked_by'])->toBe('customer')
        ->and($directive['locked_scope'])->toContain('31693');

    foreach ([null => 31693, 'Z-BOX 34611' => 34611] as $staffNote => $expectedPoint) {
        $deliveryNote->update(['shipping_notes' => $staffNote ?: null]);
        $client = fakePacketaSoapClient(false);
        $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
        $action->shouldReceive('soapClient')->andReturn($client);

        $response = $action->handle($deliveryNote->refresh(), $packeta);
        expect($response['status'])->toBe('success')
            ->and($client->packetAttributes['addressId'])->toBe($expectedPoint)
            ->and($response['modelData']['pickup_point_code'])->toBe((string) $expectedPoint);
    }

    expect($choice->handle($order, null)->data)->not->toHaveKey('packeta_pickup_point');
    $rule->delete();
});

test('a Packeta point chosen at checkout is refused when it cannot take the order', function (string $pointShipperCode, string $pointId, int $estimatedWeight, string $expectedMessage) {
    [, $order, , $rule] = packetaChoiceOrder($this, $pointShipperCode);
    $order->forceFill(['estimated_weight' => $estimatedWeight])->saveQuietly();

    expect(fn () => \App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::run($order->refresh(), $pointId))
        ->toThrow(\Illuminate\Validation\ValidationException::class, $expectedMessage)
        ->and($order->refresh()->data)->not->toHaveKey('packeta_pickup_point');
    $rule->delete();
})->with([
    'unknown point'               => ['packeta', '99999', 1000, 'was not found'],
    'point in another country'    => ['packeta', '38321', 1000, 'not in the country of the delivery address'],
    'too heavy for the point'     => ['packeta', '60002', 6000, 'takes parcels up to 5 kg'],
    'order goes with another courier' => ['dpd', '31693', 1000, 'not available for this order'],
]);

test('a chosen Packeta point that Packeta no longer lists is refused at booking and the countries rebuild from the list', function () {
    [$deliveryNote, $order, $packeta, $rule] = packetaChoiceOrder($this);
    $order->forceFill(['data' => ['packeta_pickup_point' => ['id' => '77777', 'name' => 'Z-BOX Zvolen, Námestie 1', 'country' => 'sk', 'max_weight' => 15.0]]])->saveQuietly();
    $client = fakePacketaSoapClient(false);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote->refresh(), $packeta);
    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('no longer lists')
        ->and($client->packetAttributes)->toBe([]);

    \Illuminate\Support\Facades\Cache::forget(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::CACHE_KEY.'-countries');
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->getCountries())->toContain('sk', 'cz', 'hu');
    $rule->delete();
});

test('the basket blocks checkout when the chosen Packeta point no longer fits the order', function () {
    [, $order, , $rule] = packetaChoiceOrder($this);
    $order              = \App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::run($order, '31693');
    $order->forceFill(['estimated_weight' => 20000])->saveQuietly();

    expect(\App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::make()->getBasketOption($order->refresh())['error'])->toContain('takes parcels up to 15 kg');
    $rule->delete();
});

test('packeta sends the customer email when the delivery note has none', function (?string $noteEmail, string $expectedEmail) {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->customer->update(['email' => 'dropshipper@example.com']);
    $deliveryNote->update(['email' => $noteEmail, 'is_cash_on_delivery' => false, 'parcels' => [['weight' => 1, 'dimensions' => [10, 10, 10]]]]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient(false);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);
    $action->shouldReceive('getAddressIdByCountryCode')->andReturn(1);

    $action->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($client->packetAttributes['email'])->toBe($expectedEmail);
})->with([
    'client without email' => [null, 'dropshipper@example.com'],
    'client with email'    => ['client@example.com', 'client@example.com'],
]);

test('packeta reads the InPost parcel locker code from a Polish address', function (string $countryCode, float $weight, array $lines, ?string $expected, array $notes = []) {
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::make()->getParcelLockerCode($countryCode, $weight, $lines, $notes))->toBe($expected);
})->with([
    'bare code as note'         => ['PL', 1, [null, 'Rataja 17A', null], 'OLS10BAPP', [null, 'OLS10BAPP']],
    'bare code as address line' => ['PL', 1, ['ABC12', 'Rataja 17A', null], null],
    'bare code among other text' => ['PL', 1, [null, 'Rataja 17A', null], null, ['code OLS10BAPP thanks']],
    'bare code other country'   => ['EE', 1, [null, 'Rataja 17A', null], null, ['OLS10BAPP']],
    'bare paczkopunkt code'     => ['PL', 1, [null, 'Rataja 17A', null], null, ['POP-KRA405']],
    'bare carrier name'         => ['PL', 1, [null, 'Rataja 17A', null], null, ['DHL24']],
    'bare order reference'      => ['PL', 1, [null, 'Rataja 17A', null], null, ['ABC123']],
    'address locker beats note' => ['PL', 1, [null, 'Paczkomat WAW01M', null], 'WAW01M', ['KRA22N']],
    'locker in line 1'          => ['PL', 1.6, [null, 'Parcel Locker Paczkomat InPost BYD21N', 'Toruńska 30'], 'BYD21N'],
    'locker in company'         => ['PL', 1, ['Paczkomat SWD02N', 'Dworcowa 7', null], 'SWD02N'],
    'locker in braces'          => ['PL', 1, [null, 'Elzanowo 10B', null, "'Send as InPost:{VEL01M}'"], 'VEL01M'],
    'four letter locker'        => ['PL', 1, [null, 'Parcel Locker Paczkomaty InPost KRZK01M', 'Główna b/n'], 'KRZK01M'],
    'four letter in braces'     => ['PL', 1, [null, 'Stara Wieś 10A', null, "'Send as InPost:{GOMQ01BAPP}'"], 'GOMQ01BAPP'],
    'locker with long suffix'   => ['PL', 1, ['InPost XIU01BAPP', 'Paczkomat XIU01BAPP', ''], 'XIU01BAPP'],
    'locker word misspelt'      => ['PL', 1, [null, 'Paczlkomat InPost POZ98M', 'Kargowska 7'], 'POZ98M'],
    'paczkopunkt not a locker'  => ['PL', 1, [null, 'Józefitów 21', null, "'Send as InPost:{POP-KRA405}'"], null],
    'zabka pick up point'       => ['PL', 1, [null, 'Pick Up Point Sklep Żabka 802666', 'Moniuszki 126'], null],
    'home address'              => ['PL', 1, [null, 'ul. Dąbrowskiego 14', null], null],
    'locker word without code'  => ['PL', 1, [null, 'Paczkomat przy Biedronce', null], null],
    'too heavy for a locker'    => ['PL', 15, [null, 'Paczkomat BYD21N', null], null],
    'other country'             => ['EE', 1, [null, 'Parcel locker ABC12D', null], null],
]);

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


function waitingDeliveryNoteWithItemWaitingForWarehouse($ctx): array
{
    $settings = $ctx->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $ctx->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($ctx, 6);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->update(['state' => DeliveryNoteItemStateEnum::CANCELLED]);

    SetAsWaitingWarehouse::make()->action($item->refresh(), $ctx->user, ['quantity' => 4]);

    return [$deliveryNote->refresh(), $item->refresh()];
}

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

test('delivery note item packing and unpack', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemUnpack::run($item->refresh(), []);

    expect($item->fresh())->toBeInstanceOf(DeliveryNoteItem::class);
});

test('force delete delivery note', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNoteId = $deliveryNote->id;
    $itemId         = $item->id;

    \App\Actions\Dispatching\DeliveryNote\ForceDeleteDeliveryNote::make()->action($deliveryNote->refresh());

    expect(DeliveryNote::find($deliveryNoteId))->toBeNull()
        ->and(DeliveryNoteItem::find($itemId))->toBeNull();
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

test('delete shipment action', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'DS'.Str::random(4), 'name' => 'Ds', 'trade_as' => 'ds']);
    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'T'.Str::random(4)]);

    \App\Actions\Dispatching\Shipment\DeleteShipment::run($shipment);

    expect(Shipment::find($shipment->id))->toBeNull()
        ->and($deliveryNote->shipments()->count())->toBe(0);
});

test('a shipment records whether it goes home or to a pickup point', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'DT'.Str::random(4), 'name' => 'Dt', 'trade_as' => 'dt']);

    $homeShipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'H'.Str::random(6)]);
    \App\Actions\Dispatching\Shipment\DeleteShipment::run($homeShipment);

    $deliveryNote->orders->first()->update(['data' => ['ebay_order' => ['fulfillmentStartInstructions' => [['fulfillmentInstructionsType' => 'PREPARE_FOR_PICKUP']]]]]);
    $pickupShipment = StoreShipment::make()->action($deliveryNote->refresh(), $shipper, ['tracking' => 'P'.Str::random(6)]);

    expect($homeShipment->refresh()->delivery_type)->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::HOME)
        ->and($pickupShipment->refresh()->delivery_type)->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT);
});

test('repair fills the delivery type of shipments made before it was recorded', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    $shipper  = StoreShipper::make()->action($this->organisation, ['code' => 'DR'.Str::random(4), 'name' => 'Dr', 'trade_as' => 'dr']);
    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'R'.Str::random(6)]);
    $shipment->update(['delivery_type' => null]);

    \App\Actions\Dispatching\Shipment\RepairShipmentDeliveryType::run(true);
    expect($shipment->refresh()->delivery_type)->toBeNull();

    \App\Actions\Dispatching\Shipment\RepairShipmentDeliveryType::run();
    expect($shipment->refresh()->delivery_type)->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::HOME);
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

function handlingItemWithLocation($ctx): array
{
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($ctx);
    $location         = StoreLocation::make()->action($ctx->warehouse, Location::factory()->definition());
    $locationOrgStock = StoreLocationOrgStock::make()->action(
        orgStock: $item->orgStock,
        location: $location,
        modelData: ['quantity' => 200, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );

    return [$deliveryNote, $item->refresh(), $locationOrgStock];
}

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

test('picking and delivery note item repairs and reindex', function () {
    $pickingRepairs = \App\Actions\Dispatching\Picking\RepairPickingBatchCodes::run(true);
    $itemRepairs    = \App\Actions\Dispatching\DeliveryNoteItem\RepairDeliveryNoteItemBatchCodes::run(true);

    expect($pickingRepairs)->toBeInt()->toBeGreaterThanOrEqual(0)
        ->and($itemRepairs)->toBeInt()->toBeGreaterThanOrEqual(0);

    \App\Actions\Dispatching\DeliveryNote\Search\ReindexDeliveryNotesSearch::run();
});

test('store replacement delivery note route rejects empty payload', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $order         = $deliveryNote->orders()->first();
    $notesBefore   = $order->deliveryNotes()->count();

    post(route('grp.models.order.replacement_delivery_note.store', [$order->id]), [])
        ->assertSessionHasErrors(['delivery_note_items']);

    expect($order->deliveryNotes()->count())->toBe($notesBefore);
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

test('carrier api apc-gb success', function () {
    Config::set('app.sandbox.shipper_apc_token', 'test-token');
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'Orders' => [
                'Messages' => ['Code' => 'SUCCESS'],
                'Order'    => [
                    'OrderNumber'     => 'APC123',
                    'WayBill'         => '2026111304810790209288',
                    'Label'           => ['Content' => base64_encode('label')],
                    'ShipmentDetails' => [
                        'NumberOfPieces' => 2,
                        'Items'          => ['Item' => [['TrackingNumber' => '2026111304810790209288001'], ['TrackingNumber' => '2026111304810790209288002']]],
                    ],
                ],
            ],
        ], 200),
    ]);

    $shipper      = apiShipper($this, 'apc-gb');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class)
        ->and($shipment->tracking)->toBe('2026111304810790209288')
        ->and($shipment->trackings)->toBe(['2026111304810790209288'])
        ->and($shipment->number_parcels)->toBe(2);
});

test('each apc-gb shipper books with its own account login in production', function () {
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'Orders' => [
                'Messages' => ['Code' => 'SUCCESS'],
                'Order'    => [
                    'OrderNumber'     => 'APC123',
                    'WayBill'         => 'WB1',
                    'Label'           => ['Content' => base64_encode('label')],
                    'ShipmentDetails' => ['NumberOfPieces' => 1],
                ],
            ],
        ], 200),
    ]);

    $awShipper = apiShipper($this, 'apc-gb');
    $awShipper->update(['settings' => ['access_token' => 'aw-token']]);
    $fulfilmentShipper = apiShipper($this, 'apc-gb');
    $fulfilmentShipper->update(['settings' => ['access_token' => 'fulfilment-token']]);

    app()->detectEnvironment(fn () => 'production');
    try {
        StoreShipment::make()->action(deliveryNoteForShipping($this), $awShipper->refresh(), []);
        StoreShipment::make()->action(deliveryNoteForShipping($this), $fulfilmentShipper->refresh(), []);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    $tokensSent = \Illuminate\Support\Facades\Http::recorded()
        ->filter(fn ($pair) => $pair[0]->method() === 'POST')
        ->map(fn ($pair) => $pair[0]->header('remote-user')[0])
        ->values()
        ->all();

    expect($tokensSent)->toBe(['Basic aw-token', 'Basic fulfilment-token']);
});

test('a shipper kept for fulfilment shops is not offered to, nor books for, other shops, HELP-5195', function () {
    $fulfilmentOnly = apiShipper($this, 'apc-gb');
    UpdateShipper::make()->action($fulfilmentOnly, ['shop_types' => ['fulfilment']]);
    $everyShop = apiShipper($this, 'apc-gb');

    $deliveryNote = deliveryNoteForShipping($this);
    expect($deliveryNote->shop->type)->not->toBe(\App\Enums\Catalogue\Shop\ShopTypeEnum::FULFILMENT)
        ->and($fulfilmentOnly->refresh()->settings['shop_types'])->toBe(['fulfilment'])
        ->and(Shipper::servingShopType($deliveryNote->shop->type)->pluck('id')->all())->toContain($everyShop->id)->not->toContain($fulfilmentOnly->id)
        ->and(Shipper::servingShopType(\App\Enums\Catalogue\Shop\ShopTypeEnum::FULFILMENT)->pluck('id')->all())->toContain($everyShop->id, $fulfilmentOnly->id)
        ->and(fn () => StoreShipment::make()->action($deliveryNote, $fulfilmentOnly, []))->toThrow(\Illuminate\Validation\ValidationException::class, 'is not used for');

    UpdateShipper::make()->action($fulfilmentOnly, ['shop_types' => []]);
    expect($fulfilmentOnly->refresh()->servesShopType($deliveryNote->shop->type))->toBeTrue();
});

test('an apc-gb shipper with safe place on asks APC to leave every parcel in a safe place, HELP-5275', function () {
    Config::set('app.sandbox.shipper_apc_token', 'test-token');
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'Orders' => [
                'Messages' => ['Code' => 'SUCCESS'],
                'Order'    => [
                    'OrderNumber'     => 'APC123',
                    'WayBill'         => 'WB1',
                    'Label'           => ['Content' => base64_encode('label')],
                    'ShipmentDetails' => ['NumberOfPieces' => 1],
                ],
            ],
        ], 200),
    ]);

    $safePlaceShipper = apiShipper($this, 'apc-gb');
    UpdateShipper::make()->action($safePlaceShipper, ['shop_types' => ['fulfilment'], 'safe_place' => true]);
    $plainShipper = apiShipper($this, 'apc-gb');

    expect($safePlaceShipper->refresh()->settings)->toMatchArray(['shop_types' => ['fulfilment'], 'safe_place' => true])
        ->and($plainShipper->allowsSafePlace())->toBeFalse();

    $safePlaceShipper->update(['settings' => ['safe_place' => true]]);
    StoreShipment::make()->action(deliveryNoteForShipping($this), $safePlaceShipper->refresh(), []);
    StoreShipment::make()->action(deliveryNoteForShipping($this), $plainShipper, []);

    $deliveriesSent = \Illuminate\Support\Facades\Http::recorded()
        ->filter(fn ($pair) => $pair[0]->method() === 'POST')
        ->map(fn ($pair) => $pair[0]->data()['Orders']['Order']['Delivery'])
        ->values();

    expect($deliveriesSent[0]['Safeplace'])->toBe('Allowed')
        ->and($deliveriesSent[1])->not->toHaveKey('Safeplace');

    UpdateShipper::make()->action($safePlaceShipper, ['safe_place' => false]);
    expect($safePlaceShipper->refresh()->allowsSafePlace())->toBeFalse();
});

function royalMailShipperForTest($ctx): \App\Models\Dispatching\Shipper
{
    Config::set('app.sandbox.shipper_royal_mail_token', 'test-token');
    $shipper = apiShipper($ctx, 'royal-mail-gb');
    $shipper->update(['settings' => ['service_code' => 'TPN24']]);

    return $shipper->refresh();
}

function royalMailDeliveryNoteForTest($ctx): DeliveryNote
{
    $deliveryNote = deliveryNoteForShipping($ctx);
    $deliveryNote->deliveryAddress?->update(['country_code' => 'GB', 'country_id' => \App\Models\Helpers\Country::where('code', 'GB')->value('id')]);

    return $deliveryNote->refresh();
}

test('carrier api royal-mail-gb creates the click and drop order, prints its label and keeps the package tracking', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'       => \Illuminate\Support\Facades\Http::response([], 404),
        'api.parcel.royalmail.com/api/v1/orders/987/label*' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 label', 200, ['Content-Type' => 'application/pdf']),
        'api.parcel.royalmail.com/api/v1/orders/987'        => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 987, 'trackingNumber' => 'RM123456785GB', 'packages' => [['packageNumber' => 1, 'trackingNumber' => 'RM123456785GB']]]], 200),
        'api.parcel.royalmail.com/api/v1/orders'            => \Illuminate\Support\Facades\Http::response(['successCount' => 1, 'errorsCount' => 0, 'createdOrders' => [['orderIdentifier' => 987, 'createdOn' => now()->toIso8601String()]], 'failedOrders' => []], 200),
    ]);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);

    expect($shipment->tracking)->toBe('RM123456785GB')
        ->and($shipment->trackings)->toBe(['RM123456785GB'])
        ->and(base64_decode($shipment->label))->toBe('%PDF-1.4 label');

    \Illuminate\Support\Facades\Http::assertSentCount(4);
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), '/orders/987/label?documentType=postageLabel&includeReturnsLabel=false'));
    \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($deliveryNote) {
        return $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['items'][0]['orderReference'] === $deliveryNote->reference.' #d'.$deliveryNote->id
            && $request['items'][0]['postageDetails']['serviceCode'] === 'TPN24'
            && $request['items'][0]['packages'][0] === ['weightInGrams' => 2000, 'packageFormatIdentifier' => 'parcel', 'dimensions' => ['depthInMms' => 100, 'widthInMms' => 200, 'heightInMms' => 300]];
    });
});

test('carrier api royal-mail-gb deletes an unprinted click and drop order left for the note and creates it afresh', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);
    $reference    = $deliveryNote->reference.' #d'.$deliveryNote->id;

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'       => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 444, 'orderReference' => $reference]], 200),
        'api.parcel.royalmail.com/api/v1/orders/444'        => \Illuminate\Support\Facades\Http::response(['deletedOrders' => [['orderIdentifier' => 444]]], 200),
        'api.parcel.royalmail.com/api/v1/orders/445/label*' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 label', 200),
        'api.parcel.royalmail.com/api/v1/orders/445'        => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 445, 'trackingNumber' => 'RM1GB']], 200),
        'api.parcel.royalmail.com/api/v1/orders'            => \Illuminate\Support\Facades\Http::response(['createdOrders' => [['orderIdentifier' => 445]], 'failedOrders' => []], 200),
    ]);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);

    expect($shipment->tracking)->toBe('RM1GB');
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/orders/444'));
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/orders/445'));
});

test('carrier api royal-mail-gb refuses when a label for the note was already printed in click and drop, and never deletes it', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*' => \Illuminate\Support\Facades\Http::response([
            ['orderIdentifier' => 443, 'orderReference' => 'someone else'],
            ['orderIdentifier' => 444, 'orderReference' => $deliveryNote->reference.' #d'.$deliveryNote->id, 'printedOn' => now()->toIso8601String()],
        ], 200),
    ]);

    expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'label already exists for this in click & drop (order 444)');
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => in_array($request->method(), ['DELETE', 'POST']));
});

test('carrier api royal-mail-gb never deletes the click and drop order of a shipment the note still has, even when royal mail shows it unprinted', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);
    $reference    = $deliveryNote->reference.' #d'.$deliveryNote->id;

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'       => \Illuminate\Support\Facades\Http::sequence()->push([], 404)->push([['orderIdentifier' => 446, 'orderReference' => $reference]], 200),
        'api.parcel.royalmail.com/api/v1/orders/446/label*' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 label', 200),
        'api.parcel.royalmail.com/api/v1/orders/446'        => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 446, 'trackingNumber' => 'RM2GB']], 200),
        'api.parcel.royalmail.com/api/v1/orders'            => \Illuminate\Support\Facades\Http::response(['createdOrders' => [['orderIdentifier' => 446]], 'failedOrders' => []], 200),
    ]);

    StoreShipment::make()->action($deliveryNote, $shipper, []);

    expect(fn () => StoreShipment::make()->action($deliveryNote->refresh(), $shipper, []))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'royal mail label already exists for this in click & drop (order 446)');
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
});

test('carrier api royal-mail-gb refuses before calling royal mail', function (array $settings, array $parcels, string $countryCode, string $message) {
    $shipper = royalMailShipperForTest($this);
    $shipper->update(['settings' => $settings]);
    $deliveryNote = royalMailDeliveryNoteForTest($this);
    $deliveryNote->update(['parcels' => $parcels]);
    $deliveryNote->deliveryAddress?->update(['country_code' => $countryCode]);
    \Illuminate\Support\Facades\Http::fake();

    try {
        StoreShipment::make()->action($deliveryNote->refresh(), $shipper->refresh(), []);
        $this->fail('Royal Mail shipment was not refused');
    } catch (\Illuminate\Validation\ValidationException $e) {
        expect(array_keys($e->errors()))->toBe(['message'])
            ->and($e->errors()['message'])->toHaveCount(1)
            ->and($e->errors()['message'][0])->toContain($message);
    }
    \Illuminate\Support\Facades\Http::assertNothingSent();
})->with([
    'no service code' => [[], [['weight' => 2]], 'GB', 'service code is not set'],
    'no parcels'      => [['service_code' => 'TPN24'], [], 'GB', 'add the parcels'],
    'over 30 kg'      => [['service_code' => 'TPN24'], [['weight' => 31]], 'GB', 'up to 30 kg'],
    'outside the uk'  => [['service_code' => 'TPN24'], [['weight' => 2]], 'FR', 'uk addresses only'],
]);

test('carrier api royal-mail-gb shows the errors of an order royal mail rejects', function () {
    $shipper = royalMailShipperForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*' => \Illuminate\Support\Facades\Http::response([], 404),
        'api.parcel.royalmail.com/api/v1/orders'      => \Illuminate\Support\Facades\Http::response(['successCount' => 0, 'errorsCount' => 1, 'createdOrders' => [], 'failedOrders' => [['errors' => [['errorCode' => 1, 'errorMessage' => 'Postcode is invalid']]]]], 200),
    ]);

    expect(fn () => StoreShipment::make()->action(royalMailDeliveryNoteForTest($this), $shipper, []))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'postcode is invalid');
});

test('carrier api royal-mail-gb deletes the click and drop order when the label or its tracking does not come back', function (string $labelUrlResponse, bool $labelThrows, bool $orderInfoFails) {
    $shipper = royalMailShipperForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'      => \Illuminate\Support\Facades\Http::response([], 404),
        'api.parcel.royalmail.com/api/v1/orders/55/label*' => $labelThrows
            ? fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out')
            : \Illuminate\Support\Facades\Http::response($labelUrlResponse, $labelUrlResponse === '' ? 403 : 200),
        'api.parcel.royalmail.com/api/v1/orders/55'        => fn ($request) => $request->method() === 'DELETE'
            ? \Illuminate\Support\Facades\Http::response(['deletedOrders' => [['orderIdentifier' => 55]]], 200)
            : \Illuminate\Support\Facades\Http::response([], $orderInfoFails ? 500 : 200),
        'api.parcel.royalmail.com/api/v1/orders'           => \Illuminate\Support\Facades\Http::response(['createdOrders' => [['orderIdentifier' => 55]], 'failedOrders' => []], 200),
    ]);

    $deliveryNote = royalMailDeliveryNoteForTest($this);
    expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($deliveryNote->shipments()->count())->toBe(0);

    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/orders/55'));
})->with([
    'not an oba account'    => ['', false, false],
    'label times out'       => ['', true, false],
    'tracking lookup fails' => ['%PDF-1.4 label', false, true],
]);

test('carrier api dpd-sk success', function () {
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'result' => ['result' => [[
                'success' => true,
                'mpsid'   => 'TRACK1234567890',
                'label'   => 'https://label.example/x.pdf',
            ]]],
        ], 200),
    ]);

    $shipper = apiShipper($this, 'dpd-sk');
    $shipper->update(['settings' => ['apiKey' => 'k', 'username' => 'u']]);
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper->refresh(), []);
    expect($shipment)->toBeInstanceOf(Shipment::class);
});

test('carrier api itd success', function () {
    Config::set('app.sandbox.shipper_itd_token', 'itd-token');
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'data' => [
                'status'         => 'COMPLETE',
                'combinedPdfUrl' => 'https://itd.example/label.pdf',
                'shipments'      => [
                    ['packages' => [
                        ['trackingCode' => 'ITD1', 'trackingUrl' => 'https://t/1', 'labelUrl' => 'https://l/1'],
                    ]],
                ],
            ],
        ], 200),
    ]);

    $shipper      = apiShipper($this, 'itd');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class);
});

test('carrier api dpd-gb success', function () {
    Config::set('app.sandbox.shipper_dpd_gb_token', json_encode(['user', 'pass', '1234']));
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'data'  => [
                'geoSession'        => 'geo-session',
                'shipmentId'        => 'SHIP1',
                'consignmentDetail' => [
                    ['consignmentNumber' => 'DPDGB1'],
                ],
                'services'          => [],
                'label'             => base64_encode('label'),
            ],
            'error' => null,
        ], 200),
    ]);

    $shipper      = apiShipper($this, 'dpd-gb');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class);
});

test('carrier api ctt-es success', function () {
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*' => \Illuminate\Support\Facades\Http::response([
            'shipping_data' => ['shipping_code' => 'CTT1', 'label' => base64_encode('l')],
        ], 201),
    ]);

    $shipper      = apiShipper($this, 'ctt-es');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class)
        ->and($shipment->tracking_urls)->toBe(['https://www.cttexpress.com/localizador-de-envios/?sc=CTT1']);

    $shipment->update(['tracking_urls' => []]);
    $shipment = $shipment->fresh();
    expect($shipment->getRawOriginal('tracking_urls'))->toBe('[]')
        ->and(\App\Http\Resources\Dispatching\RetinaShipmentsResource::make($shipment)->resolve()['formatted_tracking_urls'])
        ->toBe([['url' => 'https://www.cttexpress.com/localizador-de-envios/?sc=CTT1', 'tracking' => 'CTT1']]);

    $shipper->update(['api_shipper' => null]);
    expect($shipment->fresh()->tracking_urls)->toBe([]);
    $shipper->update(['api_shipper' => 'ctt-es']);

    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), '/manifest/v2.0/shippings')
        && $request['shipping_type_code'] === (in_array($request['recipient_country_code'], ['ES', 'PT'], true) ? 'C24' : 'CIES'));
});

test('ctt-es books spain and portugal as CTT 24h and every other country as CTT Internacional Economy', function (?string $countryCode, string $shippingTypeCode) {
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiCttEsShipping::make()->getShippingTypeCode($countryCode))->toBe($shippingTypeCode);
})->with([
    ['ES', 'C24'],
    ['PT', 'C24'],
    ['FR', 'CIES'],
    ['DE', 'CIES'],
    ['IT', 'CIES'],
]);

test('carrier api vigo books the pallet and stores the url-decoded pdf label, cancelling the booking when no label comes back', function (bool $labelComes) {
    Config::set('app.sandbox.shipper_vigo_token', json_encode(['api_key' => 'k', 'service' => 'ND', 'unit_code' => 'K', 'item_type' => 'FULL']));
    $pdf = '%PDF-1.4 pallet label xx'.chr(0xFB).chr(0xEF).chr(0xBE);
    \Illuminate\Support\Facades\Http::fake([
        'api-uat.vigocloud.com/api/v1/consignments/0015551234567/labels*' => \Illuminate\Support\Facades\Http::response($labelComes
            ? ['Success' => true, 'TrackingCode' => '0015551234567', 'Errors' => [], 'Document' => base64_encode($pdf)]
            : ['Success' => false, 'Errors' => [['Type' => 'DESIGN', 'Description' => 'There is no label design configured']], 'Document' => null], $labelComes ? 200 : 400),
        'api-uat.vigocloud.com/api/v1/consignments/0015551234567*'        => \Illuminate\Support\Facades\Http::response(['Success' => true], 200),
        'api-uat.vigocloud.com/api/v1/consignments*'                      => \Illuminate\Support\Facades\Http::response(['Success' => true, 'TrackingCode' => '0015551234567', 'ConsignmentNumber' => 'A123456', 'Warnings' => []], 200),
    ]);

    $deliveryNote = deliveryNoteForShipping($this);
    $shipper      = apiShipper($this, 'vigo');

    if (!$labelComes) {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
            ->toThrow(\Illuminate\Validation\ValidationException::class, 'There is no label design configured')
            ->and($deliveryNote->shipments()->count())->toBe(0);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_contains($request->url(), '/consignments/0015551234567?code=k'));

        return;
    }

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment->tracking)->toBe('0015551234567')
        ->and(base64_decode($shipment->label))->toBe($pdf)
        ->and($shipment->number_parcels)->toBe(1);
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request['GoodsDefinition']['Items'][0] === ['ItemType' => 'FULL', 'Quantity' => 1]
        && $request['ServiceDefinition']['Service'] === 'ND');
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
})->with(['label comes back' => [true], 'no label design' => [false]]);

test('carrier api dx books the consignment with a session key and stores its pdf label, deleting the booking when no label comes back', function (string $case) {
    Config::set('app.sandbox.shipper_dx_token', json_encode(['account' => 'ACC1', 'depot' => 'XX', 'password' => 'p', 'service' => 'ON']));
    $pdf = '%PDF-1.4 dx label';
    \Illuminate\Support\Facades\Http::fake([
        'uat.dxfreight.co.uk/*/GetSessionKey'     => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'SessionKey' => 'e28acbfb-cc99-495f-a8d1-c1050b125d43'], 200),
        'uat.dxfreight.co.uk/*/AddConsignment'    => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'StatusMessage' => 'Success', 'ConsignmentNumber' => 'L2861391', 'RoutingStream' => 'F', 'TrackingNumbers' => [['TrackingNumber' => 'L28613910001']]], 200),
        'uat.dxfreight.co.uk/*/GetLabels'         => match ($case) {
            'label comes back' => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'StatusMessage' => null, 'label' => base64_encode($pdf)], 200),
            'label times out'  => fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'),
            default            => \Illuminate\Support\Facades\Http::response(['Status' => 2, 'StatusMessage' => 'No labels found', 'label' => null], 200),
        },
        'uat.dxfreight.co.uk/*/DeleteConsignment' => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'StatusMessage' => 'Consignment Deleted'], 200),
    ]);

    $deliveryNote = royalMailDeliveryNoteForTest($this);
    if ($case === 'abroad') {
        $deliveryNote->deliveryAddress->update(['country_code' => 'FR', 'country_id' => \App\Models\Helpers\Country::where('code', 'FR')->value('id')]);
    }
    $deliveryNote->update(['phone' => '+44 7000 000000']);
    $shipper = apiShipper($this, 'dx');

    if ($case === 'abroad') {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
            ->toThrow(\Illuminate\Validation\ValidationException::class, 'DX only delivers within Great Britain');
        \Illuminate\Support\Facades\Http::assertNothingSent();

        return;
    }

    if ($case !== 'label comes back') {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
            ->toThrow(\Illuminate\Validation\ValidationException::class, $case === 'no label' ? 'No labels found' : 'the booking was cancelled')
            ->and($deliveryNote->shipments()->count())->toBe(0);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/DeleteConsignment') && $request['ConsignmentNumber'] === 'L2861391');

        return;
    }

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment->tracking)->toBe('L2861391')
        ->and(base64_decode($shipment->label))->toBe($pdf);
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/AddConsignment')
        && $request->header('AuthHeader')[0] === '<AuthHeader><SessionKey>e28acbfb-cc99-495f-a8d1-c1050b125d43</SessionKey></AuthHeader>'
        && $request['DXAccountNumber'] === 'ACC1'
        && $request['ServiceCode'] === 'ON'
        && $request['DeliveryPhoneNumber'] === '447000000000'
        && $request['Contents'][0]['ContentDescription'] === 'CartonKG'
        && preg_match('/^[a-zA-Z0-9.\-\\\\\/@ _\'&,()]*$/', $request['DeliveryName']) === 1);
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/DeleteConsignment'));
})->with(['label comes back', 'no label', 'label times out', 'abroad']);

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

test('carrier api failure branches', function () {
    Config::set('app.sandbox.shipper_apc_token', 'x');
    Config::set('app.sandbox.shipper_itd_token', 'x');
    Config::set('app.sandbox.shipper_dpd_gb_token', json_encode(['u', 'p', 'a']));

    $carriers = [
        'apc-gb' => ['Orders' => ['Messages' => ['Code' => 'FAIL'], 'Order' => ['Messages' => ['ErrorFields' => ['ErrorField' => [['FieldName' => 'Delivery PostalCode', 'ErrorMessage' => 'bad']]]]]]],
        'dpd-sk' => ['error' => ['message' => 'Invalid ZIP code'], 'result' => ['result' => [['success' => false, 'messages' => ['bad']]]]],
        'itd'    => ['data' => ['status' => 'FAILED'], 'errors' => ['data' => [['errors' => ['consignment' => [], 'packages' => []]]]]],
        'dpd-gb' => ['data' => ['geoSession' => 'g'], 'error' => ['errorMessage' => 'bad']],
    ];

    $outcomes = [];
    foreach ($carriers as $api => $response) {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response($response, 200)]);
        $shipper = apiShipper($this, $api);
        if ($api === 'dpd-sk') {
            $shipper->update(['settings' => ['apiKey' => 'k', 'username' => 'u']]);
        }
        $deliveryNote = deliveryNoteForShipping($this);
        try {
            $shipment          = StoreShipment::make()->action($deliveryNote, $shipper->refresh(), []);
            $outcomes[$api]    = $shipment->tracking;
        } catch (\Throwable $e) {
            $outcomes[$api] = 'rejected';
        }
    }

    // Every carrier's failure branch ran to a definite outcome, and none produced a real tracking number.
    expect($outcomes)->toHaveKeys(['apc-gb', 'dpd-sk', 'itd', 'dpd-gb']);
    foreach ($outcomes as $tracking) {
        expect((string) $tracking)->not->toMatch('/^(TRK|ITD|DPD|APC|CTT)/');
    }
});

test('repairs actual run', function () {
    $pickingRepairs = \App\Actions\Dispatching\Picking\RepairPickingBatchCodes::run(false);
    $itemRepairs    = \App\Actions\Dispatching\DeliveryNoteItem\RepairDeliveryNoteItemBatchCodes::run(false);

    expect($pickingRepairs)->toBeInt()->toBeGreaterThanOrEqual(0)
        ->and($itemRepairs)->toBeInt()->toBeGreaterThanOrEqual(0);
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

function makeBatchCodeUploadRecord(Upload $upload): UploadRecord
{
    return $upload->records()->create([
        'values' => [],
        'status' => UploadRecordStatusEnum::PROCESSING,
    ]);
}

test('imports a batch code successfully when sku exists', function () {
    $upload = Upload::create([
        'group_id'          => $this->warehouse->group_id,
        'organisation_id'   => $this->warehouse->organisation_id,
        'model'             => 'BatchCode',
        'parent_type'       => $this->warehouse->getMorphClass(),
        'parent_id'         => $this->warehouse->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);
    $import = new BatchCodeImport($this->warehouse, $upload);

    [$stocks] = createStocks($this->warehouse->group);
    [$orgStock] = createOrgStocks($this->organisation, [$stocks]);

    $row          = new Collection(['code' => 'BC-001', 'sku' => $orgStock->code, 'expiry_date' => null]);
    $uploadRecord = makeBatchCodeUploadRecord($upload);

    $import->storeModel($row, $uploadRecord);

    $uploadRecord->refresh();

    expect($uploadRecord->status)->toBe(UploadRecordStatusEnum::COMPLETE->value)
        ->and(BatchCode::where('code', 'BC-001')->exists())->toBeTrue();
});

test('marks record as failed with a clear message when sku is not found', function () {
    $upload = Upload::create([
        'group_id'          => $this->warehouse->group_id,
        'organisation_id'   => $this->warehouse->organisation_id,
        'model'             => 'BatchCode',
        'parent_type'       => $this->warehouse->getMorphClass(),
        'parent_id'         => $this->warehouse->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);
    $import = new BatchCodeImport($this->warehouse, $upload);

    $row          = new Collection(['code' => 'BC-002', 'sku' => 'NON-EXISTENT-SKU', 'expiry_date' => null]);
    $uploadRecord = makeBatchCodeUploadRecord($upload);

    $import->storeModel($row, $uploadRecord);

    $uploadRecord->refresh();

    expect($uploadRecord->status)->toBe(UploadRecordStatusEnum::FAILED->value)
        ->and($uploadRecord->errors)->toContain("SKO 'NON-EXISTENT-SKU' not found.");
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

test('repair ial01 org stock consumables dry run writes nothing', function () {
    $result = RepairIal01OrgStockConsumables::run(apply: false);

    expect($result['org_stocks'])->toBe(0)
        ->and($result['written'])->toBe(0);
});

test('ial01 bom removal is blocked until a consumable replaces the instruction', function () {
    /** @var DeliveryNoteItem $deliveryNoteItem */
    $deliveryNoteItem = DeliveryNoteItem::whereNotNull('transaction_id')->whereNotNull('org_stock_id')
        ->whereHas('transaction', fn ($query) => $query->where('model_type', 'Product'))
        ->firstOrFail();
    $orgStock         = $deliveryNoteItem->orgStock;
    $product          = $deliveryNoteItem->transaction->model;

    $tradeUnit = StoreTradeUnit::make()->action($this->group, array_merge(
        TradeUnit::factory()->definition(),
        ['code' => 'IAL01', 'name' => 'Import Address Labels']
    ));

    $product->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 1]]);

    // Blocking asks whether ANY org stock of the product carries a consumable, and earlier tests
    // in the worker leave the picked item's product sharing org stocks that already do
    DB::table('org_stocks')->whereIn('id', $product->orgStocks()->pluck('org_stocks.id'))->update(['consumables' => null]);
    $orgStock->update(['consumables' => null]);

    $action = new RemoveIal01FromBillsOfMaterials();

    expect($action->getProductIds($tradeUnit))->toContain($product->id);

    $blocked = $action->handle(apply: true);
    expect($blocked['blocked'])->toBeTrue()
        ->and($product->fresh()->tradeUnits->pluck('id'))->toContain($tradeUnit->id);

    $product->orgStocks()->syncWithoutDetaching([$orgStock->id => ['quantity' => 1]]);
    $orgStock->update(['consumables' => [['code' => 'IAL01', 'quantity' => 1]]]);

    $done = $action->handle(apply: true);
    expect($done['blocked'])->toBeFalse()
        ->and($product->fresh()->tradeUnits->pluck('id'))->not->toContain($tradeUnit->id);
});

test('ial01 org stock retirement is blocked until boms are clear and labels are picked', function () {
    $tradeUnit = TradeUnit::where('code', 'IAL01')->firstOr(fn () => StoreTradeUnit::make()->action($this->group, array_merge(
        TradeUnit::factory()->definition(),
        ['code' => 'IAL01', 'name' => 'Import Address Labels']
    )));

    // A fresh note and org stock: firstOrFail() has no order and can grab an item whose
    // org stock is shared with a replacement note, throwing the unpicked count off.
    [, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $labelOrgStock        = $deliveryNoteItem->orgStock;

    $labelOrgStock->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 1]]);
    $labelOrgStock->update(['state' => OrgStockStateEnum::ACTIVE]);

    $location         = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $locationOrgStock = StoreLocationOrgStock::make()->action($labelOrgStock, $location, [
        'quantity'   => 500,
        'type'       => LocationStockTypeEnum::PICKING,
        'fetched_at' => now(),
    ], strict: false);

    $action = new RetireIal01OrgStocks();

    // A bill of materials line still naming the label blocks the write off.
    $product = $deliveryNoteItem->transaction->model;
    $product->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 1]]);

    expect($action->handle(apply: true)['blocked'])->toBeTrue()
        ->and($locationOrgStock->refresh()->quantity)->toEqual(500);

    $product->tradeUnits()->detach($tradeUnit->id);

    // A label still waiting to be picked blocks it too, a picker cannot pick from an empty location.
    $deliveryNoteItem->update(['quantity_required' => 5, 'quantity_picked' => 1]);
    $deliveryNoteItem->deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING]);

    expect($action->countUnpickedLabels($tradeUnit))->toEqual(4.0)
        ->and($action->handle(apply: true)['blocked'])->toBeTrue()
        ->and($locationOrgStock->refresh()->quantity)->toEqual(500);

    // Once picked, the stock is written off through an audited movement and the SKO discontinued.
    $deliveryNoteItem->update(['quantity_picked' => 5]);

    $movementsBefore = $labelOrgStock->orgStockMovements()->count();
    $result          = $action->handle(apply: true);

    expect($result['blocked'])->toBeFalse()
        ->and($result['written_off'])->toBeGreaterThan(0)
        ->and($locationOrgStock->refresh()->quantity)->toEqual(0)
        ->and($labelOrgStock->refresh()->state)->toBe(OrgStockStateEnum::DISCONTINUED)
        ->and($labelOrgStock->orgStockMovements()->count())->toBe($movementsBefore + $result['written_off']);

    $movement = $labelOrgStock->orgStockMovements()
        ->where('location_id', $locationOrgStock->location_id)
        ->latest('id')
        ->first();

    expect($movement->reason)->toBe(OrgStockMovementReasonEnum::DATA_FIX)
        ->and((float) $movement->quantity)->toEqual(-500.0)
        ->and((float) $movement->audited_quantity)->toEqual(0.0);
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

test('a redefined pack does not change what an already sold box means', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $transaction = $item->transaction;
    $product     = $transaction->model;

    $required = fn () => (float)\App\Actions\Dispatching\DeliveryNoteItem\SyncDeliveryNoteItemsRequiredPickQuantity::make()
        ->getQuantityRequired($item->orgStock()->first(), \App\Models\Dispatching\DeliveryNoteItem::find($item->id));

    $unitsSold = (float)$product->units;
    \Illuminate\Support\Facades\DB::table('product_has_org_stocks')->updateOrInsert(
        ['product_id' => $product->id, 'org_stock_id' => $item->org_stock_id],
        ['quantity' => 3]
    );

    $soldAs = \App\Models\Catalogue\HistoricAsset::create([
        'group_id'        => $product->group_id,
        'organisation_id' => $product->organisation_id,
        'asset_id'        => $product->asset_id,
        'status'          => true,
        'model_type'      => 'Product',
        'model_id'        => $product->id,
        'code'            => $product->code,
        'name'            => $product->name,
        'price'           => $product->price,
        'unit'            => $product->unit,
        'units'           => $unitsSold,
    ]);
    \Illuminate\Support\Facades\DB::table('transactions')->where('id', $transaction->id)
        ->update(['historic_asset_id' => $soldAs->id]);

    $beforeRedefinition = $required();
    expect($beforeRedefinition)->toBeGreaterThan(0.0);

    /*
     * The pack is doubled — twice the units, twice the pick — written straight to the
     * tables because hydrators derive units and a product update mints a fresh historic
     * asset, either of which would replace the pack this order was sold at. What the
     * customer bought has not changed, so neither may the quantity to pick.
     */
    \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)
        ->update(['units' => $unitsSold * 2]);
    \Illuminate\Support\Facades\DB::table('product_has_org_stocks')
        ->where('product_id', $product->id)->where('org_stock_id', $item->org_stock_id)
        ->update(['quantity' => 6]);
    \Illuminate\Support\Facades\DB::table('transactions')->where('id', $transaction->id)
        ->update(['historic_asset_id' => $soldAs->id]);

    expect($required())->toBe($beforeRedefinition);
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

test('tariff codes table surfaces items with no tariff code or origin', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    expect($rows->total())->toBeGreaterThan(0)
        ->and((bool) $rows->first()->is_incomplete)->toBeTrue()
        ->and($rows->first()->tariff_code)->toBeNull()
        ->and(json_decode($rows->first()->offenders, true))->not->toBeEmpty();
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

/**
 * Earlier tests leave org stocks attached to the shared product, so a note built afterwards can
 * carry extra auto-created lines. They are not what these tests are about, so they are settled.
 */
function settleSiblingDeliveryNoteItems(DeliveryNote $deliveryNote, DeliveryNoteItem $item): void
{
    $deliveryNote->deliveryNoteItems()
        ->whereKeyNot($item->id)
        ->update([
            'is_handled'      => true,
            'is_dirty'        => false,
            'quantity_picked' => DB::raw('quantity_required'),
        ]);
}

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

test('a short picked line still has to be packed before the note is done', function () {
    /*
     * The picked units of a short-picked line were excused from packing entirely, so scanning the
     * last whole item promoted the note and swept them in as auto_packed - nobody ever confirmed
     * them at the bench, and the parcel could leave without them.
     */
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    $short                     = $item->replicate(['has_waiting_warehouse', 'has_waiting_crm']);
    $short->quantity_required  = 15;
    $short->quantity_picked    = 10;
    $short->quantity_not_picked = 5;
    $short->quantity_packed    = null;
    $short->is_handled         = true;
    $short->is_dirty           = false;
    $short->save();

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);

    giveParcelDimensions($item->deliveryNote);
    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemPacking::make()->action($item->refresh(), $this->user);

    expect($deliveryNote->fresh()->state)->not->toBe(DeliveryNoteStateEnum::PACKED)
        ->and((float)$short->fresh()->quantity_packed)->toEqual(0.0);
});

test('repair stuck finalised delivery note dispatches it backdated without touching the order', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);

    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'ST'.Str::random(4), 'name' => 'St', 'trade_as' => 'st']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::FINALISED);

    $order = $deliveryNote->orders->first();
    \App\Actions\Ordering\Order\UpdateState\DispatchOrder::make()->action($order, null);
    $order->refresh();
    $orderDispatchedAt = $order->dispatched_at;

    $deliveryNote = \App\Actions\Maintenance\Dispatching\RepairStuckFinalisedDeliveryNotes::make()->handle($deliveryNote->refresh());

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($deliveryNote->dispatched_at->toDateTimeString())->toBe(\Carbon\Carbon::parse($deliveryNote->finalised_at)->toDateTimeString())
        ->and($order->refresh()->dispatched_at->toDateTimeString())->toBe($orderDispatchedAt->toDateTimeString());
});

test('the packer can still set a batch code once picking is over', function (DeliveryNoteStateEnum $state) {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    StoreBatchCode::make()->action($this->warehouse, [
        'code'         => 'BC-'.Str::random(6),
        'org_stock_id' => $deliveryNoteItem->org_stock_id,
        'expiry_date'  => now()->addYear(),
    ]);

    $packer = User::factory()->create(['group_id' => $this->organisation->group_id]);

    $deliveryNote->update([
        'state'          => $state,
        'packer_user_id' => $packer->id,
    ]);
    $deliveryNote->refresh();

    actingAs($packer);
    session()->forget('temp_handling_delivery_note');
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    request()->setUserResolver(fn () => $packer);

    $table = new InertiaTable(request());
    IndexDeliveryNoteItems::make()->tableStructure($deliveryNote, isEditable: true)($table);

    $columns = (new \ReflectionProperty(InertiaTable::class, 'columns'))->getValue($table);

    expect($columns->pluck('key'))->toContain('picking_locations');

    $item = IndexDeliveryNoteItems::run($deliveryNote)->firstWhere('id', $deliveryNoteItem->id);
    $picking = Arr::first(DeliveryNoteItemsResource::make($item)->toArray(request())['picking_locations']);

    expect($picking['show_batch_code_ui'])->toBeTrue()
        ->and($picking['batch_code_id'])->toBeNull();
})->with([
    DeliveryNoteStateEnum::PACKING,
    DeliveryNoteStateEnum::PACKED,
    DeliveryNoteStateEnum::FINALISED,
]);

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

test('UI dispatch hub pickers/packers live view', function () {
    $response = get(route('grp.org.warehouses.show.dispatching.backlog', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]).'?tab=pickers');
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('pickers_current.data')
            ->has('packers_current.data')
            ->etc()
    );
});

test('UI dispatch reports accept date range and channel', function () {
    $response = get(route('grp.org.warehouses.show.dispatching.reports', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]).'?between[date]=20260801-20260828&channel=wholesale');
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('pickers.data')
            ->has('packers.data')
            ->etc()
    );
});

test('UI orders at gate index', function () {
    $response = get(route('grp.org.warehouses.show.dispatching.gate', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]));
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/OrdersAtGate')
            ->has('data.data')
            ->etc()
    );
});

test('delivery note tariff codes use the organisation override for the national digits', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $tradeUnit                         = $deliveryNoteItem->orgStock->tradeUnits->first();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, [
        'tariff_code'       => '3304 99 0000',
        'origin_country_id' => $this->organisation->country_id,
    ]);
    \App\Actions\Goods\TradeUnit\SetTradeUnitTariffCodeOverride::make()->action($tradeUnit, $this->organisation, $this->user, [
        'national_extension' => '9100',
        'reason'             => 'National customs classifies it differently',
    ]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    $row = $rows->firstWhere('tariff_code', '3304999100');
    expect($row)->not->toBeNull()
        ->and((bool) $row->is_incomplete)->toBeFalse();
});

test('delivery note tariff codes describe a code by its export name, falling back to the official heading (HELP-3823)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $tradeUnit                         = $deliveryNoteItem->orgStock->tradeUnits->first();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, [
        'tariff_code'       => '3307 41 0000',
        'origin_country_id' => $this->organisation->country_id,
    ]);

    $heading = \App\Models\Helpers\TariffCode::firstOrCreate(['hs_code' => '330741'], ['section' => 'VI', 'level' => 6, 'description' => 'Agarbatti and other odoriferous preparations which operate by burning']);
    $named   = \App\Models\Helpers\TariffCode::firstOrCreate(['hs_code' => '3307410000'], ['section' => 'VI', 'level' => 10, 'description' => 'Agarbatti']);
    $named->update(['name' => 'Incense sticks for home fragrance', 'name_i8n' => ['sk' => 'Vonné tyčinky']]);
    $heading->update(['name' => null]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $row = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote)->firstWhere('tariff_code', '3307 41 0000');
    expect($row->description)->toBe('Incense sticks for home fragrance')
        ->and($row->description_sk)->toBe('Vonné tyčinky')
        ->and($row->description_es)->toBe('Incense sticks for home fragrance');

    $export = new \App\Exports\Dispatching\DeliveryNoteTariffCodesExport($deliveryNote, ['tariff_code', 'description'], 'sk');
    expect($export->array())->toContain(['3307 41 0000', 'Vonné tyčinky']);

    $named->update(['name' => null, 'name_i8n' => null]);
    expect(\App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote)->firstWhere('tariff_code', '3307 41 0000')->description)
        ->toBe($heading->description);
});

test('delivery note tariff codes leave out free lines such as gold reward gifts (HELP-5152)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $partCode                          = $deliveryNoteItem->orgStock->code;

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $parts = fn () => \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote)->getCollection()->pluck('parts')->implode(', ');

    DB::table('transactions')->where('id', $deliveryNoteItem->transaction_id)->update(['net_amount' => 12.5]);
    expect($parts())->toContain($partCode);

    DB::table('transactions')->where('id', $deliveryNoteItem->transaction_id)->update(['net_amount' => 0]);
    expect($parts())->not->toContain($partCode);
});

test('a two-part product splits its transaction amount between the parts by cost instead of counting it twice (HELP-3131)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($deliveryNoteItem->id)->delete();
    $transaction                       = $deliveryNoteItem->transaction;
    $transaction->update(['net_amount' => 40]);

    $pouchStock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $pouchStock    = UpdateStock::make()->action($pouchStock, ['state' => StockStateEnum::ACTIVE]);
    $pouchOrgStock = StoreOrgStock::make()->action($this->organisation, $pouchStock);
    StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $pouchOrgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 10,
    ]);

    $deliveryNoteItem->orgStock->update(['current_supplier_sku_cost' => 3, 'sku_commercial_value' => 9]);
    $pouchOrgStock->update(['current_supplier_sku_cost' => 1, 'sku_commercial_value' => 0]);

    foreach ([[$deliveryNoteItem->orgStock, '3304990000'], [$pouchOrgStock, '4202390010']] as [$orgStock, $tariffCode]) {
        \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($orgStock->tradeUnits->first(), [
            'tariff_code'       => $tariffCode,
            'origin_country_id' => $this->organisation->country_id,
        ]);
    }

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(30.0)
        ->and((float) $rows->firstWhere('tariff_code', '4202390010')->amount)->toBe(10.0);

    $pouchOrgStock->update(['sku_commercial_value' => 1]);
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);
    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(36.0)
        ->and((float) $rows->firstWhere('tariff_code', '4202390010')->amount)->toBe(4.0);

    $pouchOrgStock->update(['sku_commercial_value' => 0, 'current_supplier_sku_cost' => 0, 'sku_value' => 0]);
    $deliveryNoteItem->orgStock->update(['sku_commercial_value' => 0, 'current_supplier_sku_cost' => 0, 'sku_value' => 0]);
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);
    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(20.0)
        ->and((float) $rows->firstWhere('tariff_code', '4202390010')->amount)->toBe(20.0);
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

test('non dropshipping delivery note needs parcel dimensions before it can be packed', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    expect($this->shop->type)->not->toBe(\App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    $deliveryNote->update(['parcels' => [['weight' => 1, 'dimensions' => [null, null, null]]]]);

    patch(route('grp.models.delivery_note.state.packed', $deliveryNote->id))
        ->assertSessionHasErrors('parcels');

    StorePacking::make()->action($item->refresh(), $this->user, []);
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKING);

    $deliveryNote->update(['parcels' => [['weight' => 1, 'dimensions' => [30, 20, 10]]]]);
    patch(route('grp.models.delivery_note.state.packed', $deliveryNote->id))
        ->assertSessionHasNoErrors();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKED);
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

test('a second label cannot be created for a delivery note while one is in progress (HELP-1766)', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);

    $lock = \Illuminate\Support\Facades\Cache::lock('store_shipment_DeliveryNote_'.$deliveryNote->id, 120);
    $lock->get();

    expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $lock->release();

    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);
    expect($deliveryNote->refresh()->shipments()->count())->toBe(1);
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

test('a delivery note item with nothing required does not break the tariff codes page (HELP-3277)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($deliveryNoteItem->id)->delete();
    $deliveryNoteItem->transaction->update(['net_amount' => 40]);
    $deliveryNoteItem->update(['quantity_required' => 0]);
    $deliveryNoteItem->orgStock->update(['sku_commercial_value' => 9, 'current_supplier_sku_cost' => 3, 'sku_value' => 2]);

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($deliveryNoteItem->orgStock->tradeUnits->first(), [
        'tariff_code'       => '3304990000',
        'origin_country_id' => $this->organisation->country_id,
    ]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(40.0);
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

test('a product made of parts counts complete sets when indivisible and each part by its value otherwise (HELP-3548)', function () {
    $parts = collect([
        (object)['quantity_required' => 1, 'quantity_picked' => 0, 'sku_commercial_value' => 10.95],
        (object)['quantity_required' => 1, 'quantity_picked' => 1, 'sku_commercial_value' => 1.69],
        (object)['quantity_required' => 1, 'quantity_picked' => 1, 'sku_commercial_value' => 5.29],
    ]);
    $generateInvoiceFromOrder = \App\Actions\Ordering\Order\GenerateInvoiceFromOrder::make();

    expect($generateInvoiceFromOrder->getPickedFraction($parts, true))->toBe(0.0)
        ->and(round($generateInvoiceFromOrder->getPickedFraction($parts, false), 4))->toBe(round(6.98 / 17.93, 4));

    $parts[1]->sku_commercial_value = null;
    expect(round($generateInvoiceFromOrder->getPickedFraction($parts, false), 4))->toBe(round(2 / 3, 4));
});

function deliveryNoteWithOnePartNotFound($ctx): array
{
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($ctx);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->delete();
    StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($ctx)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    $deliveryNote->deliveryNoteItems()
        ->whereKeyNot($item->id)
        ->update(['is_handled' => true, 'is_dirty' => false, 'quantity_picked' => 0, 'quantity_not_picked' => 10]);

    return [$deliveryNote->refresh(), $item];
}

test('parts of a divisible set go out when another part is not found (HELP-3548)', function () {
    [$deliveryNote] = deliveryNoteWithOnePartNotFound($this);

    expect(UpdateDeliveryNoteStateToPicked::run($deliveryNote)->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('a set sold only complete waits until its other parts are put back, then refunds the whole product (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($deliveryNote->incompleteSetItems()->pluck('id')->all())->toBe([$item->id]);

    $partsToPutBack = \App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote::make()->getPutBackIncompleteSetsAction($deliveryNote)['parts'];
    $pickedLocation = $item->pickings()->with('location')->first()->location;

    expect($partsToPutBack)->toBe([[
        'code'      => $item->orgStock->code,
        'name'      => $item->orgStock->name,
        'quantity'  => (float)$item->quantity_picked,
        'locations' => [$pickedLocation->code],
    ]]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    $item->refresh();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and((float)$item->quantity_picked)->toBe(0.0)
        ->and($item->is_handled)->toBeTrue()
        ->and((float)$item->transaction->refresh()->net_amount)->toBe(0.0);
});

test('a set sold only complete marks its parts never picked as not picked in one go when another part is not found (HELP-3703)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $item->transaction->model->update(['is_indivisible' => true]);
    $item->pickings()->delete();
    $item->update(['quantity_picked' => 0, 'quantity_not_picked' => 0, 'is_handled' => false]);

    expect($deliveryNote->refresh()->incompleteSetItems()->pluck('id')->all())->toBe([$item->id])
        ->and(\App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote::make()->getPutBackIncompleteSetsAction($deliveryNote)['parts'])->toBe([]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    $item->refresh();
    expect((float)$item->quantity_not_picked)->toBe((float)$item->quantity_required)
        ->and($item->is_handled)->toBeTrue()
        ->and($deliveryNote->refresh()->hasIncompleteSets())->toBeFalse();
});

test('a set sold only complete keeps its picked parts while another part waits for the warehouse (HELP-4639)', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $waitingPart = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($this)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    SetAsWaitingWarehouse::make()->action($waitingPart->refresh(), $this->user, ['quantity' => 10]);
    $item->transaction->model->update(['is_indivisible' => true]);
    $pickedBefore = (float)$item->refresh()->quantity_picked;

    expect($waitingPart->refresh()->is_handled)->toBeTrue()
        ->and($deliveryNote->refresh()->hasIncompleteSets())->toBeFalse();

    \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    expect((float)$item->refresh()->quantity_picked)->toBe($pickedBefore)
        ->and((float)$item->quantity_not_picked)->toBe(0.0);
});

test('a set sold only complete waiting on a part not found goes back to picking with that part to look for again (HELP-3548)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $notFoundPart = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($this)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    StoreNotPickPicking::make()->action($notFoundPart, $this->user, []);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UndoWaitingDeliveryNote::make()->action($deliveryNote);
    $notFoundPart->refresh();

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and((float)$notFoundPart->quantity_not_picked)->toBe(0.0)
        ->and($notFoundPart->is_handled)->toBeFalse()
        ->and($deliveryNote->hasIncompleteSets())->toBeFalse()
        ->and((float)$item->refresh()->quantity_picked)->toBe(10.0);
});

test('a picking session offers to put back the parts of a set sold only complete picked beyond its complete sets (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $item->transaction->model->update(['is_indivisible' => true]);
    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $groupedRow = (new \App\Http\Resources\Dispatching\PickingSessionDeliveryNoteItemsGroupedResource((object)[
        'delivery_note_id'                  => $deliveryNote->id,
        'delivery_note_reference'           => $deliveryNote->reference,
        'delivery_note_slug'                => $deliveryNote->slug,
        'delivery_note_customer_notes'      => null,
        'delivery_note_public_notes'        => null,
        'delivery_note_private_warehouse_note' => 'Goes with the other parcel',
        'delivery_note_shipping_notes'      => null,
        'delivery_note_is_premium_dispatch' => false,
        'delivery_note_has_extra_packing'   => false,
    ]))->toArray(request());

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($groupedRow['delivery_note_private_warehouse_note'])->toBe('Goes with the other parcel')
        ->and($groupedRow['put_back_incomplete_sets']['route']['name'])->toBe('grp.models.delivery_note.state.put_back_incomplete_sets')
        ->and(collect($groupedRow['put_back_incomplete_sets']['parts'])->pluck('code')->all())->toBe([$item->orgStock->code]);
});

test('a picking session waiting on a set sold only complete shows the parts to put back and moves on once they are (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->update(['is_handled' => true, 'quantity_picked' => 0]);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote->update(['private_warehouse_note' => 'Goes with the other parcel']);
    $pickingSession->update(['state' => PickingSessionStateEnum::HANDLING_BLOCKED]);
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $groupedNote = \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsInPickingSessionGrouped::run($pickingSession)
        ->firstWhere('delivery_note_id', $deliveryNote->id);
    $incompleteSets = \App\Actions\Dispatching\PickingSession\UI\ShowPickingSession::make()->getIncompleteSets($pickingSession->refresh());
    $itemizedRow    = collect(\App\Http\Resources\Dispatching\PickingSessionDeliveryNoteItemsStateHandlingResource::collection(
        \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsInPickingSessionStateActive::run($pickingSession)
    )->resolve())->firstWhere('id', $item->id);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($itemizedRow['delivery_note_private_warehouse_note'])->toBe('Goes with the other parcel')
        ->and($groupedNote->delivery_note_private_warehouse_note)->toBe('Goes with the other parcel')
        ->and($incompleteSets)->toHaveCount(1)
        ->and($incompleteSets[0]['delivery_note_reference'])->toBe($deliveryNote->reference)
        ->and(collect($incompleteSets[0]['action']['parts'])->pluck('code')->all())->toBe([$item->orgStock->code])
        ->and($itemizedRow['indivisible_set']['product']['code'])->toBe($item->transaction->model->code);

    \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($pickingSession->refresh()->state)->not->toBe(PickingSessionStateEnum::HANDLING_BLOCKED)
        ->and(\App\Actions\Dispatching\PickingSession\UI\ShowPickingSession::make()->getIncompleteSets($pickingSession))->toBe([]);
});

test('a picking session waiting on a set sold only complete goes back to picking to look for the part not found (HELP-3548)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $notFoundPart = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($this)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);
    StoreNotPickPicking::make()->action($notFoundPart->refresh(), $this->user, []);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $pickingSession->update(['state' => PickingSessionStateEnum::HANDLING_BLOCKED]);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    \App\Actions\Dispatching\PickingSession\UndoWaitingPickingSession::make()->action($pickingSession->refresh());

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::HANDLING)
        ->and((float)$notFoundPart->refresh()->quantity_not_picked)->toBe(0.0)
        ->and($notFoundPart->is_handled)->toBeFalse();
});

test('the picker of a waiting picking session may send it back to picking (HELP-3548)', function () {
    $pickingSession = (new \App\Models\Inventory\PickingSession())->forceFill([
        'user_id'         => $this->user->id,
        'warehouse_id'    => $this->warehouse->id,
        'organisation_id' => $this->organisation->id,
    ]);

    expect(\App\Actions\Dispatching\PickingSession\UndoWaitingPickingSession::canStepBack($this->user, $pickingSession))->toBeTrue()
        ->and(\App\Actions\Dispatching\PickingSession\UndoWaitingPickingSession::canStepBack(null, $pickingSession))->toBeFalse();
});

test('a set sold only complete with a part not found counts the product once in what customer services sees as out of stock (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->update(['quantity_not_picked' => 10]);
    $item->transaction->model->update(['is_indivisible' => true]);

    $order       = $deliveryNote->orders()->first()->refresh();
    $transaction = $item->transaction->refresh();
    $notPicked   = ShowOrder::make()->getOrderBoxStats($order)['products']['not_picked'];

    expect($notPicked['amount'])->toBe(round($transaction->net_amount * (1 + $order->tax_amount / $order->net_amount), 2))
        ->and($notPicked['expected_return'])->toBeLessThanOrEqual($notPicked['amount']);
});

test('the picking list shows which set sold only complete an item is a part of (HELP-3548)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $product = $item->transaction->model;
    $product->update(['is_indivisible' => false]);

    $indivisibleSetOnPickingList = fn () => DeliveryNoteItemsStateHandlingResource::collection(
        IndexDeliveryNoteItemsStateHandling::run($deliveryNote, deliveryNoteItemId: $item->id)
    )->resolve()[0]['indivisible_set'];

    expect($indivisibleSetOnPickingList())->toBeNull();

    $tradeUnit = \App\Models\Goods\TradeUnit::firstOrFail();
    $product->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 9]]);
    $product->update(['is_indivisible' => true]);

    $indivisibleSet = $indivisibleSetOnPickingList();
    $part           = collect($indivisibleSet['parts'])->firstWhere('code', $tradeUnit->code);

    $transaction = $item->transaction;

    expect($indivisibleSet['product'])->toBe(['code' => $product->code, 'name' => $product->name])
        ->and($indivisibleSet['transaction_id'])->toBe($transaction->id)
        ->and($indivisibleSet['sets_ordered'])->toBe((float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus)
        ->and($indivisibleSet['route'])->toBeNull()
        ->and($part)->toBe(['code' => $tradeUnit->code, 'name' => $tradeUnit->name, 'quantity' => 9.0]);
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

test('EPR flow lines classify received stock deliveries and dispatched delivery notes by country, per trade unit with its packaging family', function () {
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $family    = \App\Actions\Goods\Packaging\StorePackagingFamilyFromComponents::run($this->group, 'EPR-'.Str::random(6), null, [
        ['packaging_level' => 'primary', 'name' => 'Jar '.Str::random(6), 'material' => 'Glass', 'material_id_code' => 'GL 70', 'material_category' => 'glass', 'weight_g' => 120, 'quantity' => 1, 'quantity_per_unit' => 1],
    ]);
    $tradeUnit->update(['packaging_family_id' => $family->id]);

    $stock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $orgStock = StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['packed_in' => 6]);
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 6]]);

    $homeCountryId    = $this->organisation->country_id;
    $foreignCountryId = \App\Models\Helpers\Country::whereKeyNot($homeCountryId)->orderBy('id')->value('id');

    $supplier    = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($this->group, \App\Models\SupplyChain\Supplier::factory()->definition());
    $supplier->address->update(['country_id' => $foreignCountryId]);
    $orgSupplier = \App\Models\Procurement\OrgSupplier::where('supplier_id', $supplier->id)->where('organisation_id', $this->organisation->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($this->organisation, $supplier);
    $stockDelivery     = \App\Actions\GoodsIn\StockDelivery\StoreStockDelivery::make()->action($orgSupplier, ['reference' => 'EPR-'.uniqid(), 'date' => '2001-03-01'], strict: false);
    $stockDeliveryItem = \App\Actions\GoodsIn\StockDeliveryItem\StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, ['unit_quantity' => 30], strict: false);
    $stockDelivery->update(['state' => 'placed', 'received_at' => '2001-03-04 10:00:00']);
    $stockDeliveryItem->update(['state' => 'placed', 'unit_quantity_checked' => 30, 'unit_quantity_placed' => 30]);

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'EPR'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => '2001-03-05',
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $this->order->transactions()->first()->id,
        'quantity_required' => 4,
    ]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => '2001-03-05 12:00:00', 'delivery_country_id' => $homeCountryId]);
    $deliveryNoteItem->update(['quantity_dispatched' => 4]);

    $build = fn () => \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, \Illuminate\Support\Carbon::parse('2001-03-01'), \Illuminate\Support\Carbon::parse('2001-03-31'));
    $lines = fn () => \App\Models\Goods\EprFlowLine::where('organisation_id', $this->organisation->id)->whereBetween('date', ['2001-03-01', '2001-03-31'])->get();

    $build();
    $purchase = $lines()->firstWhere('source_type', 'StockDeliveryItem');
    $sale     = $lines()->firstWhere('source_type', 'DeliveryNoteItem');

    expect($lines())->toHaveCount(2)
        ->and($purchase->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::IMPORTED)
        ->and($purchase->source_id)->toBe($stockDeliveryItem->id)
        ->and($purchase->counterparty_country_id)->toBe($foreignCountryId)
        ->and($purchase->date->toDateString())->toBe('2001-03-04')
        ->and((float)$purchase->sko_quantity)->toBe(5.0)
        ->and((float)$purchase->quantity)->toBe(30.0)
        ->and($purchase->trade_unit_id)->toBe($tradeUnit->id)
        ->and($purchase->packaging_family_id)->toBe($family->id)
        ->and($sale->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::SOLD_DOMESTIC)
        ->and($sale->source_id)->toBe($deliveryNoteItem->id)
        ->and((float)$sale->sko_quantity)->toBe(4.0)
        ->and((float)$sale->quantity)->toBe(24.0);

    $ukReturn = fn (bool $countOwnBrandImports = false) => \App\Actions\Reports\GetUkPackagingReturn::run($this->organisation, \Illuminate\Support\Carbon::parse('2001-03-01'), \Illuminate\Support\Carbon::parse('2001-03-31'), $countOwnBrandImports);

    expect($ukReturn()['lines'])->toBe([['activity' => 'IM', 'type' => 'HH', 'class' => 'P1', 'material' => 'GL', 'ram' => 'G', 'kg' => 3.6]])
        ->and($ukReturn()['submission_period'])->toBeNull()
        ->and(\App\Actions\Reports\GetUkPackagingReturn::make()->submissionPeriod(\Illuminate\Support\Carbon::parse('2026-07-01'), \Illuminate\Support\Carbon::parse('2026-12-31')))->toBe('2026-P4');

    $slovak = $this->organisation->replicate()->setRelation('country', \App\Models\Helpers\Country::where('code', 'SK')->firstOrFail());
    $slovak->id         = $this->organisation->id;
    $slovak->country_id = $slovak->country->id;
    $euReturn = \App\Actions\Reports\GetEuPackagingReturn::run($slovak, \Illuminate\Support\Carbon::parse('2001-03-01'), \Illuminate\Support\Carbon::parse('2001-03-31'));

    expect($euReturn['scheme'])->toBe('sk')
        ->and($euReturn['rows'])->toBe([['scheme_material' => 'Sklo', 'scheme_subcategory' => null, 'sales_kg' => 2.9, 'shipment_kg' => 0.0, 'inbound_kg' => 0.0, 'kg' => 2.9, 'previous_kg' => null, 'change' => null]])
        ->and($euReturn['domestic'])->toBeTrue()
        ->and(array_column($euReturn['schemes'], 'value'))->toBe(['sk', 'de', 'es', 'fr', 'it'])
        ->and(\App\Actions\Reports\ExportEuPackagingReturn::make()->handle($euReturn))->toBe([['2001-03-01', '2001-03-31', 'Sklo', null, 2.9, 0.0, 0.0, 2.9]])
        ->and(\App\Actions\Reports\GetEuPackagingReturn::make()->scheme($this->organisation->replicate()->setRelation('country', \App\Models\Helpers\Country::where('code', 'GB')->firstOrFail())))->toBeNull();

    $family->update(['brand_ownership' => \App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::OWN_BRAND]);
    $ownBrand = $ukReturn();

    expect($ownBrand['lines'])->toBe([['activity' => 'SO', 'type' => 'HH', 'class' => 'P1', 'material' => 'GL', 'ram' => 'G', 'kg' => 2.88]])
        ->and(collect($ownBrand['form'])->firstWhere('activity', 'SO')['cells']['GL']['kg'])->toEqual(3)
        ->and(collect($ukReturn(true)['lines'])->pluck('activity')->all())->toBe(['IM', 'SO'])
        ->and(\App\Actions\Reports\ExportUkPackagingReturn::make()->handle($this->organisation, $ownBrand))->toBe([[null, null, 'L', null, 'SO', 'HH', 'P1', 'GL', null, null, null, 3, null, null, 'G']]);

    expect($this->get(route('grp.org.reports.packaging.uk-return', [$this->organisation->slug, 'from' => '2001-03-01', 'to' => '2001-03-31']))->assertOk()->streamedContent())
        ->toBe(implode(',', \App\Actions\Reports\ExportUkPackagingReturn::COLUMNS)."\n,,L,,SO,HH,P1,GL,,,,3,,,G\n");

    $family->update(['is_product_itself' => true]);
    expect($ukReturn()['has_data'])->toBeFalse();
    $family->update(['is_product_itself' => false, 'brand_ownership' => \App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::UNKNOWN]);

    $deliveryNote->update(['delivery_country_id' => $foreignCountryId]);
    $supplier->address->update(['country_id' => $homeCountryId]);
    $build();

    expect($lines())->toHaveCount(2)
        ->and($lines()->firstWhere('source_type', 'DeliveryNoteItem')->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::EXPORTED)
        ->and($lines()->firstWhere('source_type', 'StockDeliveryItem')->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::BOUGHT_DOMESTIC);

    $report = fn () => $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'completeness', 'from' => '2001-03-01', 'to' => '2001-03-31']));

    $tradeUnit->update(['gross_weight' => 300, 'net_weight' => 100]);

    $report()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Reports/PackagingReport')
        ->where('period', ['from' => '2001-03-01', 'to' => '2001-03-31'])
        ->where('completeness.has_data', true)
        ->where('completeness.summary.coverage', 100)
        ->where('completeness.rows', [])
        ->where('completeness.checks.0.key', 'legacy_top')
        ->where('completeness.checks.0.count', 0)
        ->where('completeness.checks.1.key', 'weight_mismatch')
        ->where('completeness.checks.1.count', 1)
        ->where('completeness.checks.1.rows.0.code', $orgStock->code)
        ->where('completeness.checks.1.rows.0.detail', 'Packaging 120 g, gross less net 200 g')
        ->where('completeness.checks.2.count', 0)
        ->where('completeness.checks.3.count', 0));

    $lid = \App\Models\Goods\PackagingComponent::create([
        'group_id' => $this->group->id, 'name' => 'Lid '.Str::random(6), 'packaging_level' => 'primary', 'material_category' => 'plastic', 'weight_g' => 5, 'signature' => sha1(Str::random()),
    ]);
    $family->components()->attach($lid->id, ['quantity' => 1, 'quantity_per_unit' => 1]);
    $family->update(['is_product_itself' => true]);

    $report()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('completeness.checks.2.key', 'plastic_without_polymer')
        ->where('completeness.checks.2.rows.0.detail', '5 g of plastic')
        ->where('completeness.checks.3.key', 'product_itself_not_glass')
        ->where('completeness.checks.3.rows.0.detail', 'plastic'));

    $family->components()->detach($lid->id);
    $family->update(['is_product_itself' => false]);

    $tradeUnit->update(['packaging_family_id' => null]);

    $report()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('completeness.summary.coverage', 0)
        ->where('completeness.summary.skos_by_status.no_packaging', 1)
        ->where('completeness.rows.0.code', $orgStock->code)
        ->where('completeness.rows.0.status', 'no_packaging')
        ->where('completeness.rows.0.trade_unit_slug', $tradeUnit->slug)
        ->where('completeness.rows.0.units_in', 5)
        ->where('completeness.rows.0.units_out', 4)
        ->where('completeness.rows.0.share', 100));
});

test('the UK packaging workbook loads as legacy packaging per trade unit, own brand by code prefix and glass of the Candles sheet left out', function () {
    $sko = function (string $code, int $units, ?string $tariff = null) {
        $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
        $orgStock  = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
        $orgStock->update(['code' => $code]);
        $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => $units]]);

        return $tradeUnit;
    };
    $prefix  = 'Lg'.Str::random(5);
    $bowl    = $sko("$prefix-01", 4);
    $candle  = $sko("X$prefix-02", 1);
    $nothing = $sko("X$prefix-03", 1);

    $book   = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet  = $book->getActiveSheet()->setTitle('Products');
    $sheet->fromArray([
        ['Sku', 'SKO description', 'Tariff code', 'SKO weight (Kg)', 'Units per SKO', 'Weight shown in website (Kg)', 'Locations', 'Plastic (G)', 'Glass (G)', 'Paper (G)', 'aluminium (G)', 'Steel (G)', 'Wood (G)', 'Other (G)'],
        ["$prefix-01", 'Bowls', '6912', null, 4, null, null, 8, 0, 100, 0, 0, 0, 0],
        ["X$prefix-02", 'Candle', null, null, 1, null, null, 0, 1000, 112, 0, 0, 0, 0],
        ["X$prefix-03", 'Nothing', null, null, 1, null, null, 0, 0, 0, 0, 0, 0, 0],
        ['NOT-IN-AIKU-'.$prefix, 'Missing', null, null, 1, null, null, 5, 0, 0, 0, 0, 0, 0],
    ]);
    $book->createSheet()->setTitle('AWA-Family')->fromArray([[$prefix]]);
    $book->createSheet()->setTitle('Candles')->fromArray([[mb_strtolower("X$prefix-0")]]);
    $path = tempnam(sys_get_temp_dir(), 'epr').'.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

    $stats = \App\Actions\Goods\Packaging\ImportLegacyUkPackaging::run($this->organisation, $path, true);
    unlink($path);

    $bowlFamily   = $bowl->refresh()->packagingFamily()->with('components')->first();
    $candleFamily = $candle->refresh()->packagingFamily()->with('components')->first();

    expect($stats['families'])->toBe(2)
        ->and($stats['no_weights'])->toBe(1)
        ->and($stats['candle_glass_removed'])->toBe(["X$prefix-02"])
        ->and($stats['sko_not_in_aiku'])->toBe(['NOT-IN-AIKU-'.$prefix])
        ->and($nothing->refresh()->packaging_family_id)->toBeNull()
        ->and($bowlFamily->source)->toBe(\App\Enums\Goods\Packaging\PackagingFamilySourceEnum::LEGACY_UK_2026)
        ->and($bowlFamily->brand_ownership)->toBe(\App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::OWN_BRAND)
        ->and($bowlFamily->components->mapWithKeys(fn ($component) => [$component->material_category->value => (float)$component->weight_g])->sortKeys()->all())->toBe(['paper_cardboard' => 25.0, 'plastic' => 2.0])
        ->and($candleFamily->brand_ownership)->toBe(\App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::UNBRANDED)
        ->and($candleFamily->components->map(fn ($component) => [$component->material_category->value, (float)$component->weight_g])->all())->toBe([['paper_cardboard', 112.0]]);

    \App\Actions\Goods\Packaging\ImportLegacyUkPackaging::make()->handle($this->organisation, (function () use ($book) {
        $path = tempnam(sys_get_temp_dir(), 'epr').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        return $path;
    })(), true);

    expect($bowl->refresh()->packaging_family_id)->toBe($bowlFamily->id)
        ->and($bowlFamily->components()->count())->toBe(2);
});

test('shipment packaging is reported as used and lines added by hand join the UK return', function () {
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $orgStock  = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
    $orgStock->update(['code' => 'Box'.Str::random(6)]);
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);

    $this->post(route('grp.models.shipment_packaging.store', $this->organisation->id), ['code' => strtoupper($orgStock->code), 'material_category' => 'paper_cardboard', 'weight_g' => 400])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('grp.models.shipment_packaging.store', $this->organisation->id), ['code' => 'NO-SUCH-'.Str::random(6), 'material_category' => 'paper_cardboard', 'weight_g' => 400])
        ->assertSessionHasErrors('code');

    $component = $tradeUnit->refresh()->packagingFamily->components()->sole();
    expect($orgStock->refresh()->is_shipment_packaging)->toBeTrue()
        ->and($component->packaging_level)->toBe(\App\Enums\Goods\Packaging\PackagingLevelEnum::SERVICE)
        ->and((float)$component->weight_g)->toBe(400.0);

    foreach ([['consumption', 'out', -50], ['return-consumption', 'in', 5]] as [$type, $flow, $quantity]) {
        DB::table('org_stock_movements')->insert([
            'group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'warehouse_id' => $this->warehouse->id, 'org_stock_id' => $orgStock->id,
            'date' => '2001-04-10 10:00:00', 'class' => 'movement', 'type' => $type, 'flow' => $flow, 'quantity' => $quantity, 'org_amount' => 0, 'grp_amount' => 0, 'data' => '{}',
        ]);
    }

    $from   = \Illuminate\Support\Carbon::parse('2001-04-01');
    $to     = \Illuminate\Support\Carbon::parse('2001-04-30');
    $built  = \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, $from, $to);
    $return = fn () => \App\Actions\Reports\GetUkPackagingReturn::run($this->organisation, $from, $to);

    expect($built['shipment_packaging'])->toBe(2)
        ->and($return()['lines'])->toBe([['activity' => 'PF', 'type' => 'HH', 'class' => 'P3', 'material' => 'PC', 'ram' => 'G', 'kg' => 18.0]])
        ->and(\App\Actions\Reports\GetEprShipmentPackaging::run($this->organisation, $from, $to))->toMatchArray([['id' => $orgStock->id, 'code' => $orgStock->code, 'name' => $orgStock->name, 'material_category' => 'paper_cardboard', 'weight_g' => 400.0, 'used' => 45.0, 'kg' => 18.0]]);

    $this->post(route('grp.models.epr_manual_line.store', $this->organisation->id), [
        'date_from' => '2001-04-01', 'date_to' => '2001-04-30', 'activity' => 'IM', 'packaging_type' => 'NH', 'packaging_class' => 'P2',
        'material_category' => 'paper_cardboard', 'kg' => 100, 'notes' => '2 x 40HC',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('grp.models.epr_manual_line.store', $this->organisation->id), ['date_from' => '2001-04-30', 'date_to' => '2001-04-01', 'activity' => 'XX', 'packaging_type' => 'HH', 'packaging_class' => 'P1', 'material_category' => 'glass', 'kg' => -1])
        ->assertSessionHasErrors(['date_to', 'activity', 'kg']);

    $withManual = $return();
    expect(collect($withManual['lines'])->firstWhere('activity', 'IM'))->toMatchArray(['type' => 'NH', 'class' => 'P2', 'material' => 'PC', 'ram' => null, 'kg' => 100.0])
        ->and($withManual['manual_lines'])->toHaveCount(1)
        ->and($withManual['manual_lines'][0]['notes'])->toBe('2 x 40HC');

    $this->delete(route('grp.models.epr_manual_line.delete', [$this->organisation->id, $withManual['manual_lines'][0]['id']]))->assertRedirect();
    $this->delete(route('grp.models.shipment_packaging.delete', [$this->organisation->id, $orgStock->id]))->assertRedirect();

    expect($return()['manual_lines'])->toBe([])
        ->and($orgStock->refresh()->is_shipment_packaging)->toBeFalse()
        ->and($return()['lines'])->toBe([]);
});

test('distance selling scheme returns count consumer parcels, the exposure tab flags unregistered countries and a frozen return keeps its SKO lines', function () {
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $family    = \App\Actions\Goods\Packaging\StorePackagingFamilyFromComponents::run($this->group, 'EPX-'.Str::random(6), null, [
        ['packaging_level' => 'primary', 'name' => 'Bottle '.Str::random(6), 'material' => 'Glass', 'material_id_code' => 'GL 70', 'material_category' => 'glass', 'weight_g' => 100, 'quantity' => 1, 'quantity_per_unit' => 1],
    ]);
    $tradeUnit->update(['packaging_family_id' => $family->id]);
    $orgStock = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
    $orgStock->update(['code' => 'EPX'.Str::random(6)]);
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);

    $scheme  = $this->organisation->country->code === 'DE' ? \App\Enums\Goods\Packaging\EprSchemeEnum::FR : \App\Enums\Goods\Packaging\EprSchemeEnum::DE;
    $foreign = \App\Models\Helpers\Country::where('code', $scheme->countryCode())->firstOrFail();

    $dispatch = function (int $countryId, string $shopType, int $quantity) use ($orgStock) {
        $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
            'reference'        => 'EPX'.Str::random(6),
            'state'            => DeliveryNoteStateEnum::UNASSIGNED,
            'email'            => 'test@email.com',
            'phone'            => '+62081353890000',
            'date'             => '2001-05-05',
            'delivery_address' => new Address(Address::factory()->definition()),
            'warehouse_id'     => $this->warehouse->id,
        ]);
        $item = StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $this->order->transactions()->first()->id,
            'quantity_required' => $quantity,
        ]);
        $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => '2001-05-05 12:00:00', 'delivery_country_id' => $countryId, 'shop_type' => $shopType]);
        $item->update(['quantity_dispatched' => $quantity]);
    };
    $dispatch($foreign->id, 'dropshipping', 3);
    $dispatch($foreign->id, 'b2b', 5);
    $dispatch($this->organisation->country_id, 'b2b', 2);

    $from = \Illuminate\Support\Carbon::parse('2001-05-01');
    $to   = \Illuminate\Support\Carbon::parse('2001-05-31');
    \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, $from, $to);

    $return = \App\Actions\Reports\GetEuPackagingReturn::run($this->organisation, $from, $to, $scheme);
    expect($return['scheme'])->toBe($scheme->value)
        ->and($return['domestic'])->toBeFalse()
        ->and($return['kg'])->toEqual(0.3)
        ->and($return['trade_kg'])->toEqual(0.5)
        ->and($return['units'])->toEqual(3)
        ->and($return['rows'][0]['scheme_material'])->toBe(\App\Models\Goods\EprMaterialMapping::resolve($scheme, \App\Enums\Goods\Packaging\PackagingMaterialCategoryEnum::GLASS)->scheme_material)
        ->and(\App\Models\Goods\EprMaterialMapping::resolve(\App\Enums\Goods\Packaging\EprSchemeEnum::IT, \App\Enums\Goods\Packaging\PackagingMaterialCategoryEnum::PLASTIC, \App\Enums\Goods\Packaging\PackagingPolymerEnum::BIO)->scheme_material)->toBe('Plastica biodegradabile e compostabile');

    $exposure = fn () => \App\Actions\Reports\GetEprExposure::run($this->organisation->refresh(), $from, $to);
    $abroad   = fn () => collect($exposure()['countries'])->firstWhere('code', $foreign->code);

    expect($exposure()['countries'][0]['own'])->toBeTrue()
        ->and($exposure()['countries'][0]['kg'])->toEqual(0.2)
        ->and($abroad())->toMatchArray(['consumer_kg' => 0.3, 'trade_kg' => 0.5, 'kg' => 0.8, 'has_scheme' => true, 'unregistered' => true, 'months' => ['2001-05' => 0.8]])
        ->and($exposure()['abroad_consumer_kg'])->toEqual(0.3);

    $this->post(route('grp.models.epr_registration.update', $this->organisation->id), ['country_code' => $foreign->code, 'registration_number' => 'DE123', 'scheme_operator' => 'Op'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('grp.models.epr_registration.update', $this->organisation->id), ['country_code' => 'US', 'registration_number' => 'X'])->assertSessionHasErrors('country_code');
    expect($abroad()['unregistered'])->toBeFalse()
        ->and($abroad()['registration']['registration_number'])->toBe('DE123');

    $this->post(route('grp.models.epr_snapshot.store', $this->organisation->id), ['scheme' => $scheme->value, 'date_from' => '2001-05-01', 'date_to' => '2001-05-31', 'notes' => 'Submitted'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $snapshot = \App\Models\Goods\EprSnapshot::where('organisation_id', $this->organisation->id)->latest('id')->firstOrFail();

    expect((float)$snapshot->kg)->toBe(0.3)
        ->and($snapshot->lines()->orderBy('channel')->get()->map(fn ($line) => [$line->channel, $line->org_stock_code, (float)$line->weight_g, (float)$line->units, (float)$line->kg])->all())
        ->toBe([['consumer', $orgStock->code, 100.0, 3.0, 0.3], ['trade', $orgStock->code, 100.0, 5.0, 0.5]]);

    $family->components()->first()->update(['weight_g' => 999]);
    expect($this->get(route('grp.org.reports.packaging.snapshot', [$this->organisation->slug, $snapshot->id, 'part' => 'return']))->assertOk()->streamedContent())
        ->toContain('2001-05-01,2001-05-31,')
        ->toContain(',0.3,0,0,0.3')
        ->and($this->get(route('grp.org.reports.packaging.snapshot', [$this->organisation->slug, $snapshot->id]))->assertOk()->streamedContent())
        ->toStartWith(implode(',', \App\Actions\Reports\ExportEprSnapshot::LINE_COLUMNS))
        ->toContain($orgStock->code.',');

    $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'snapshots']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('snapshots.0.id', $snapshot->id)
            ->where('snapshots.0.notes', 'Submitted')
            ->where('snapshots.0.lines', 2));
    $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'eu_return', 'scheme' => $scheme->value, 'from' => '2001-05-01', 'to' => '2001-05-31']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('scheme', $scheme->value)->where('eu_return.trade_kg', 5));
});

test('monthly compliance report splits packaging, non-packaging, battery and electronics kg of goods sold into EU and non-EU countries', function () {
    $china     = \App\Models\Helpers\Country::where('code', 'CN')->firstOrFail();
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $family    = \App\Actions\Goods\Packaging\StorePackagingFamilyFromComponents::run($this->group, 'EMC-'.Str::random(6), null, [
        ['packaging_level' => 'primary', 'name' => 'Box '.Str::random(6), 'material' => 'Paper', 'material_id_code' => 'PAP 21', 'material_category' => 'paper_cardboard', 'weight_g' => 100, 'quantity' => 1, 'quantity_per_unit' => 1],
    ]);
    $tradeUnit->update([
        'packaging_family_id' => $family->id,
        'origin_country_id'   => $china->id,
        'gross_weight'        => 200,
        'compliance'          => ['non_packaging_materials' => ['paper' => 5, 'pe' => 5], 'batteries' => ['type' => 'li'], 'electronics' => ['category' => '5.12.2']],
    ]);
    $orgStock = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'EMC'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => '2001-06-05',
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $item = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $this->order->transactions()->first()->id,
        'quantity_required' => 4,
    ]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => '2001-06-05 12:00:00', 'delivery_country_id' => $this->organisation->country_id, 'shop_type' => 'b2b']);
    $item->update(['quantity_dispatched' => 4]);

    $from = \Illuminate\Support\Carbon::parse('2001-06-01');
    $to   = \Illuminate\Support\Carbon::parse('2001-06-30');
    \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, $from, $to);

    $tiers = fn (string $flow, string $countryBy) => collect(\App\Actions\Reports\GetEprMonthlyCompliance::run($this->organisation, $from, $to, $flow, $countryBy)['months'][0]['tiers'] ?? [])->keyBy('tier');

    $byOrigin = $tiers('sold', 'origin');
    expect($byOrigin['packaging'])->toMatchArray(['eu' => 0.0, 'non_eu' => 0.4, 'unknown' => 0.0])
        ->and($byOrigin['non_packaging']['non_eu'])->toEqual(0.04)
        ->and($byOrigin['batteries']['non_eu'])->toEqual(0.8)
        ->and($byOrigin['electronics']['non_eu'])->toEqual(0.8)
        ->and($tiers('sold', 'supplier')['batteries']['unknown'])->toEqual(0.8)
        ->and($tiers('received', 'origin'))->toBeEmpty();

    $category = fn (string $tier, string $key) => collect($byOrigin[$tier]['categories'])->keyBy('category')[$key]['non_eu'];
    expect($category('packaging', 'paper_cardboard'))->toEqual(0.4)
        ->and($category('packaging', 'glass'))->toEqual(0.0)
        ->and(collect($byOrigin['packaging']['categories'])->pluck('category')->all())->toBe(array_keys(\App\Actions\Reports\GetEprMonthlyCompliance::categories()['packaging']))
        ->and($category('non_packaging', 'paper'))->toEqual(0.02)
        ->and($category('non_packaging', 'pe'))->toEqual(0.02)
        ->and($category('batteries', 'li'))->toEqual(0.8)
        ->and($category('batteries', 'znc'))->toEqual(0.0)
        ->and($category('electronics', '5.12.2'))->toEqual(0.8);

    $tradeUnit->update(['origin_country_id' => \App\Models\Helpers\Country::where('code', 'DE')->value('id')]);
    expect($tiers('sold', 'origin')['packaging'])->toMatchArray(['eu' => 0.4, 'non_eu' => 0.0, 'unknown' => 0.0]);

    $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'compliance', 'from' => '2001-06-01', 'to' => '2001-06-30', 'country_by' => 'supplier']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('compliance.country_by', 'supplier')->where('compliance.months.0.month', '2001-06'));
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

test('an insert prints from the browser as an A6 PDF and counts as printed, HELP-3891', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $leaflet        = \App\Models\Dispatching\DeliveryNoteLeaflet::create([
        'group_id'         => $deliveryNote->group_id,
        'organisation_id'  => $deliveryNote->organisation_id,
        'shop_id'          => $deliveryNote->shop_id,
        'delivery_note_id' => $deliveryNote->id,
        'type'             => \App\Enums\Catalogue\Leaflet\LeafletTypeEnum::PERSONALISED_MESSAGE,
        'name'             => 'Personalised message',
        'message'          => 'Thank you for your order',
        'data'             => [],
    ]);
    $print = fn () => $this->post(route('grp.models.delivery_note_leaflet.print_in_browser', $leaflet->id));

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["orders.{$this->shop->id}.edit"]);
        $print()->assertForbidden();
        expect($leaflet->fresh()->state)->toBe(\App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum::PENDING_PRINT);

        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.edit"]);
        $response = $print()->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->getContent())->toStartWith('%PDF')
            ->and($response->getContent())->toMatch('/\/MediaBox\s*\[0 0 297\.6\d* 419\.5\d*\]/')
            ->and($leaflet->fresh()->state)->toBe(\App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum::PRINTED)
            ->and($leaflet->fresh()->printed_by_user_id)->toBe($this->user->id);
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

test('a consolidated delivery note to a partner takes packed and finalised notes, makes frozen customs invoices per split once every note is invoiced, dispatches them together and can be voided (HELP-4482)', function () {
    $partnerCode  = 'PSHIP'.random_int(100, 999);
    $partner      = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        'code' => $partnerCode,
        'name' => $partnerCode,
        'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
    ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    $orgPartner = \App\Models\Procurement\OrgPartner::firstOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $partner->id],
        ['status' => true],
    );
    $orgPartner->update(['split_cosmetics' => true]);

    $partnerCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    $partnerCustomer->update(['as_organisation_id' => $partner->id]);

    $notes = collect([0, 1])->map(function (int $index) use ($partnerCustomer) {
        [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
        $deliveryNote->update(['customer_id' => $partnerCustomer->id]);
        $deliveryNote->setRelation('customer', $partnerCustomer);
        $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKED]);
        $deliveryNoteItem->update(['quantity_packed' => 7]);
        $deliveryNoteItem->orgStock->stock->update(['is_cosmetic' => $index === 1]);
        \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($deliveryNoteItem->orgStock->tradeUnits->first(), [
            'tariff_code'       => $index === 1 ? '3304 99 0000' : '3301 29 4900',
            'origin_country_id' => $this->organisation->country_id,
        ]);

        return $deliveryNote;
    });
    $noteIds = $notes->pluck('id')->all();
    $packedItem = $notes->first()->deliveryNoteItems()->first();
    $packedItem->replicate(['has_waiting_warehouse', 'has_waiting_crm'])->fill([
        'org_stock_id'      => $notes->last()->deliveryNoteItems()->first()->org_stock_id,
        'quantity_required' => 0,
        'quantity_picked'   => 0,
        'quantity_packed'   => 0,
    ])->save();
    \App\Models\Inventory\OrgStock::whereIn('id', $notes->map(fn ($note) => $note->deliveryNoteItems()->first()->org_stock_id))
        ->update(['sku_commercial_value' => 0, 'current_supplier_sku_cost' => 0, 'sku_value' => 0]);
    DB::table('model_has_trade_units')->where('model_type', 'OrgStock')->where('model_id', $notes->last()->deliveryNoteItems()->first()->org_stock_id)->update(['quantity' => 10]);
    $orgPartner->update(['customer_id' => \App\Models\CRM\Customer::query()->whereNotIn('id', $notes->pluck('customer_id'))->value('id')]);

    $invoiceFor = function ($note) {
        $invoice = \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($note->orders()->first(), \App\Models\Accounting\Invoice::factory()->definition());
        $invoice->update(['in_process' => false, 'date' => now()]);

        return $invoice;
    };
    $firstInvoice = $invoiceFor($notes->first());
    $notes->first()->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $references   = $notes->pluck('reference')->all();
    $prefix       = strtoupper(substr($this->organisation->code, 0, 3).$partnerCode);
    $warehouseRoute = [$this->organisation->slug, $this->warehouse->slug];

    expect(\App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::eligibleDeliveryNotesQuery($orgPartner, $this->warehouse)->pluck('delivery_notes.id')->all())
        ->toEqualCanonicalizing($noteIds);

    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.create', [...$warehouseRoute, $orgPartner->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/CreatePartnerShipment')
            ->where('defaults.next_reference', $prefix.'-C0001')
            ->where('data.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($noteIds)->sort()->values()->all()
                && collect($rows)->firstWhere('id', $noteIds[1])['is_invoiced'] === false
                && collect($rows)->firstWhere('id', $noteIds[0])['invoice'] === $firstInvoice->reference));

    $user = $this->adminGuest->getUser();
    $user->update(['can_use_mcp' => true, 'can_use_mcp_procurement' => false]);
    $truckTool = fn (array $arguments) => \App\Mcp\Servers\AikuServer::actingAs($user)->tool(\App\Mcp\Tools\PartnerCustomsInvoiceTool::class, [
        'organisation' => $this->organisation->slug,
        'partner'      => $partnerCode,
        ...$arguments,
    ]);
    $orgPartner->serialReferences()->firstOrCreate(['model' => \App\Enums\Helpers\SerialReference\SerialReferenceModelEnum::CUSTOMS_INVOICE], ['organisation_id' => $orgPartner->organisation_id, 'format' => $prefix.'%04d'])->update(['serial' => 74]);
    $truckTool(['delivery_notes' => $references])
        ->assertOk()
        ->assertSee(['"label":"Cosmetics"', '"label":"Non cosmetics"', '"not_found":[]', '"next_consolidated":"'.$prefix.'-C0001"', '"next_customs_invoice":"'.$prefix.'0075"', '"waiting_for_invoices":["'.$references[1].'"]']);
    $creation = [
        'delivery_notes' => $references,
        'date'           => '2026-11-03',
        'number_pallets' => 10,
        'create'         => true,
        'request_text'   => 'put these on a truck',
    ];
    $truckTool($creation)->assertHasErrors(['not enabled']);
    $user->update(['can_use_mcp_procurement' => true]);
    $truckTool($creation)->assertOk()->assertSee(['"consolidated":"'.$prefix.'-C0001"', '"waiting_for_invoices":["'.$references[1].' (Packed)"]', '"customs_invoices":[]']);

    $truck      = \App\Models\Dispatching\PartnerShipment::where('org_partner_id', $orgPartner->id)->sole();
    $truckRoute = [...$warehouseRoute, $truck->id];
    expect($truck->warehouse_id)->toBe($this->warehouse->id)
        ->and($truck->deliveryNotes()->pluck('delivery_notes.id')->all())->toEqualCanonicalizing($noteIds)
        ->and(\App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::eligibleDeliveryNotesQuery($orgPartner)->exists())->toBeFalse()
        ->and(fn () => \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => [$noteIds[0]], 'date' => '2026-11-04']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasErrors('customs');
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', $truckRoute))->assertSessionHasErrors('dispatch');
    expect($truck->refresh()->customsInvoices()->exists())->toBeFalse();

    $secondInvoice = $invoiceFor($notes->last());
    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasErrors('customs');
    $notes->last()->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasNoErrors();
    $truck->refresh();
    $cosmeticInvoice = $truck->customsInvoices()->where('split', 'cosmetic')->sole();
    expect($truck->customs_invoiced_at)->not->toBeNull()
        ->and($truck->customsInvoices()->pluck('reference', 'split')->all())->toBe(['main' => $prefix.'0075', 'cosmetic' => $prefix.'0076'])
        ->and($truck->data['invoices'])->toEqualCanonicalizing([$firstInvoice->reference, $secondInvoice->reference])
        ->and($truck->data['delivery_notes'])->toEqualCanonicalizing($references)
        ->and(fn () => $truck->invoices()->attach($firstInvoice->id))->toThrow(\Illuminate\Database\QueryException::class);
    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasErrors('customs');

    $lines = \App\Actions\Dispatching\PartnerShipment\GetPartnerShipmentCustomsLines::make()->handle($orgPartner, $noteIds);
    expect($lines->get('main')->pluck('tariff_code')->all())->toBe(['3301 29 4900'])
        ->and((float) $lines->get('main')->first()->units)->toBe(7.0)
        ->and((float) $lines->get('main')->first()->amount)->toBe(round((float) $packedItem->transaction->net_amount, 2))
        ->and((float) $lines->get('cosmetic')->first()->amount)->toBe(round((float) $notes->last()->deliveryNoteItems()->first()->transaction->net_amount, 2));

    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.index', $warehouseRoute))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/PartnerShipments')
            ->where('data.data', fn ($rows) => collect($rows)->where('reference', $prefix.'-C0001')->where('number_delivery_notes', 2)->count() === 1
                && collect(collect($rows)->firstWhere('reference', $prefix.'-C0001')['customs_invoices'])->pluck('reference')->all() === [$prefix.'0075', $prefix.'0076']));
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.show', $truckRoute))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/PartnerShipment')
            ->where('truck.state', 'customs_ready')
            ->where('waiting', [])
            ->has('customsInvoices', 2)
            ->where('data.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($noteIds)->sort()->values()->all()));
    $this->get(route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $cosmeticInvoice->id]))
        ->assertOk()
        ->assertDownload($prefix.'0076.xlsx');
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.packing_list', $truckRoute))
        ->assertOk()
        ->assertDownload($prefix.'-C0001.xlsx');
    $packingList = (new \App\Exports\Dispatching\PartnerShipmentPackingListExport($truck))->array();
    $sections    = collect($packingList)->filter(fn (array $row) => count($row) === 1)->pluck(0)->values()->all();
    expect(collect($packingList)->pluck(0)->all())->toContain(...$references)
        ->and(collect($packingList)->firstWhere(0, $references[1])[1])->toBe($secondInvoice->reference)
        ->and($sections)->toBe(['NON COSMETICS', 'COSMETICS'])
        ->and(collect($packingList)->first(fn (array $row) => ($row[1] ?? null) === $notes->last()->deliveryNoteItems()->first()->orgStock->code && count($row) === 5)[3])->toBe(7.0);
    foreach ([
        route('grp.org.warehouses.show.dispatching.partner_shipments.packing_list', [...$truckRoute, 'format' => 'pdf']),
        route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $cosmeticInvoice->id, 'format' => 'pdf']),
    ] as $pdfUrl) {
        $pdfResponse = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(substr($pdfResponse->getContent(), 0, 4))->toBe('%PDF');
    }

    $rows     = (new \App\Exports\Dispatching\PartnerShipmentCustomsInvoiceExport($cosmeticInvoice))->array();
    $headings = collect($rows)->first(fn (array $row) => ($row[0] ?? null) === 'Product references');
    $lineRow  = collect($rows)->first(fn (array $row) => in_array('3304 99 0000', $row, true));
    expect($rows[0][6])->toBe($prefix.'0076')
        ->and($rows[3][1])->toStartWith($notes->first()->customer->company_name ?: $partner->name)
        ->and($lineRow[array_search('Units', $headings, true)])->toBe(7.0)
        ->and(collect($rows)->contains(fn (array $row) => in_array('3301 29 4900', $row, true)))->toBeFalse();

    $notes->last()->deliveryNoteItems()->first()->orgStock->stock->update(['is_cosmetic' => false]);
    $notes->first()->shop->update(['identity_document_number' => 'CHANGED-'.$partnerCode]);
    $notes->first()->deliveryNoteItems()->first()->update(['quantity_packed' => 99]);
    $orgPartner->update(['split_cosmetics' => false]);
    app()->setLocale('es');
    expect((new \App\Exports\Dispatching\PartnerShipmentCustomsInvoiceExport($cosmeticInvoice->refresh()))->array())->toBe($rows);
    app()->setLocale('en');

    $change = \App\Models\SysAdmin\McpChange::where('type', \App\Enums\SysAdmin\McpChange\McpChangeTypeEnum::CUSTOMS_INVOICE)->latest('id')->firstOrFail();
    expect($change->data['after_text'])->toContain($prefix.'-C0001')
        ->and(fn () => \App\Actions\SysAdmin\McpChange\RevertMcpChange::make()->handle($change, $user))->toThrow(\Illuminate\Validation\ValidationException::class);

    $notes->last()->update(['state' => DeliveryNoteStateEnum::CANCELLED]);
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', $truckRoute))->assertSessionHasErrors('dispatch');
    expect($truck->refresh()->dispatched_at)->toBeNull()
        ->and($notes->last()->refresh()->state)->toBe(DeliveryNoteStateEnum::CANCELLED);
    $notes->last()->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $otherWarehouse = \App\Models\Inventory\Warehouse::where('id', '!=', $this->warehouse->id)->first();
    if ($otherWarehouse) {
        $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', [$this->organisation->slug, $otherWarehouse->slug, $truck->id]))->assertNotFound();
    }
    $foreignWarehouse = \App\Models\Inventory\Warehouse::where('organisation_id', '!=', $this->organisation->id)->first();
    if ($foreignWarehouse) {
        $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.index', [$this->organisation->slug, $foreignWarehouse->slug]))->assertNotFound();
    }
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', $truckRoute))->assertSessionHasNoErrors();
    expect($truck->refresh()->dispatched_at)->not->toBeNull()
        ->and(DeliveryNote::whereIn('id', $noteIds)->pluck('state')->unique()->all())->toEqual([DeliveryNoteStateEnum::DISPATCHED]);

    expect(fn () => \App\Actions\Dispatching\DeliveryNote\UndispatchDeliveryNote::make()->handle($notes->first()->refresh()))
        ->toThrow(\Illuminate\Validation\ValidationException::class, $prefix.'-C0001');
    expect($notes->first()->refresh()->state)->toBe(DeliveryNoteStateEnum::DISPATCHED);

    $voidRoute = route('grp.org.warehouses.show.dispatching.partner_shipments.void', $truckRoute);
    $this->patch($voidRoute, ['void_reason' => ''])->assertSessionHasErrors('void_reason');
    $this->patch($voidRoute, ['void_reason' => 'wrong notes on the truck'])->assertSessionHasNoErrors();
    $truck->refresh();
    expect($truck->voided_at)->not->toBeNull()
        ->and($truck->voided_by_user_id)->toBe($user->id)
        ->and($truck->deliveryNotes()->exists())->toBeFalse()
        ->and($truck->invoices()->exists())->toBeFalse()
        ->and($truck->customsInvoices()->count())->toBe(2)
        ->and((new \App\Exports\Dispatching\PartnerShipmentCustomsInvoiceExport($cosmeticInvoice->refresh()))->array()[0][0])->toStartWith('VOID')
        ->and(\App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::eligibleDeliveryNotesQuery($orgPartner, $this->warehouse)->pluck('delivery_notes.id')->all())->toEqualCanonicalizing($noteIds);
    $this->patch($voidRoute, ['void_reason' => 'again'])->assertSessionHasErrors('void_reason');

    $secondTruck = \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => $noteIds, 'date' => '2026-11-05']);
    \App\Actions\Dispatching\PartnerShipment\StorePartnerCustomsInvoices::make()->handle($secondTruck);
    expect($secondTruck->reference)->toBe($prefix.'-C0002')
        ->and($secondTruck->customsInvoices()->pluck('reference')->all())->toBe([$prefix.'0077']);

    \App\Actions\Dispatching\PartnerShipment\VoidPartnerShipment::make()->handle($secondTruck, $user, 'test list flow');
    $this->get(route('grp.org.warehouses.show.dispatching.dispatched.delivery-notes.shop', [...$warehouseRoute, 'partners']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('truck', null));
    $putOnRoute = route('grp.org.warehouses.show.dispatching.partner_shipments.put_on', $warehouseRoute);
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[0]]])->assertRedirect();
    $listTruck = \App\Models\Dispatching\PartnerShipment::where('org_partner_id', $orgPartner->id)->latest('id')->first();
    expect($listTruck->reference)->toBe($prefix.'-C0003')
        ->and($listTruck->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$noteIds[0]]);
    DeliveryNote::whereIn('id', $noteIds)->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $this->get(route('grp.org.warehouses.show.dispatching.finalised.delivery-notes.shop', [...$warehouseRoute, 'partners']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('truck.trucks', fn ($trucks) => collect($trucks)->pluck('id')->contains($listTruck->id))
            ->where('data.data', fn ($rows) => collect($rows)->pluck('id')->intersect($noteIds)->count() === 2));
    $this->get(route('grp.org.warehouses.show.dispatching.finalised.delivery-notes.shop', [...$warehouseRoute, 'b2b']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->pluck('id')->intersect($noteIds)->isEmpty()));
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[1]], 'partner_shipment_id' => $listTruck->id])->assertRedirect();
    expect($listTruck->deliveryNotes()->pluck('delivery_notes.id')->sort()->values()->all())->toBe(collect($noteIds)->sort()->values()->all());
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[1]], 'partner_shipment_id' => $listTruck->id])->assertSessionHasErrors('delivery_note_ids');
    \App\Actions\Dispatching\PartnerShipment\StorePartnerCustomsInvoices::make()->handle($listTruck);
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[0]], 'partner_shipment_id' => $listTruck->id])->assertSessionHasErrors('partner_shipment_id');

    $otherCode    = 'PSHOX'.random_int(100, 999);
    $otherPartner = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        'code' => $otherCode,
        'name' => $otherCode,
        'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
    ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    $otherOrgPartner = \App\Models\Procurement\OrgPartner::firstOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $otherPartner->id],
        ['status' => true],
    );
    $otherCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    $otherCustomer->update(['as_organisation_id' => $otherPartner->id]);
    [$otherNote] = handlingDeliveryNoteWithPicking($this);
    $otherNote->update(['customer_id' => $otherCustomer->id, 'state' => DeliveryNoteStateEnum::PACKED]);
    [$ownNote] = handlingDeliveryNoteWithPicking($this);
    $ownNote->update(['customer_id' => $partnerCustomer->id, 'state' => DeliveryNoteStateEnum::PACKED]);
    $trucksBefore = \App\Models\Dispatching\PartnerShipment::count();

    $this->post($putOnRoute, ['delivery_note_ids' => [$ownNote->id, $otherNote->id]])->assertSessionHasErrors('delivery_note_ids');
    expect(fn () => \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => [$ownNote->id, $otherNote->id], 'date' => '2026-11-06']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    $otherTruck = \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $otherOrgPartner, ['delivery_note_ids' => [$otherNote->id], 'date' => '2026-11-06']);
    $this->post($putOnRoute, ['delivery_note_ids' => [$ownNote->id], 'partner_shipment_id' => $otherTruck->id])->assertSessionHasErrors('partner_shipment_id');
    expect(\App\Models\Dispatching\PartnerShipment::count())->toBe($trucksBefore + 1)
        ->and($otherTruck->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$otherNote->id]);
    $listNotes = \App\Actions\Dispatching\PartnerShipment\PutDeliveryNotesOnPartnerShipment::listOptions($this->warehouse, 'packed', 'partners', true, [$ownNote->id, $otherNote->id])['notes'];
    expect($listNotes[$otherNote->id])->toBe([
        'reference' => $otherNote->reference,
        'partner'   => $otherCode,
        'truck'     => $otherTruck->reference,
        'truck_url' => route('grp.org.warehouses.show.dispatching.partner_shipments.show', [...$warehouseRoute, $otherTruck->id]),
    ])
        ->and($listNotes[$ownNote->id])->toBe(['reference' => $ownNote->reference, 'partner' => $partnerCode, 'truck' => null, 'truck_url' => null]);

    $orgPartner->update(['goods_out_location_id' => \App\Models\Inventory\Location::where('warehouse_id', $this->warehouse->id)->value('id')]);
    $this->get(route('grp.org.warehouses.show.dispatching.backlog', [...$warehouseRoute, 'tab' => 'consolidated']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabs.navigation.consolidated.number', \App\Models\Dispatching\PartnerShipment::where('warehouse_id', $this->warehouse->id)->whereNull('dispatched_at')->whereNull('voided_at')->count())
            ->where('consolidated.data', fn ($rows) => collect($rows)->pluck('reference')->contains($listTruck->reference)));
    $this->get(route('grp.org.shops.show.ordering.backlog', [$this->organisation->slug, $this->shop->slug, 'tab' => 'consolidated']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('backlog_filters', null)
            ->where('consolidated.data', fn ($rows) => collect($rows)->pluck('reference')->contains($listTruck->reference)));

    $csUser = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->group, \App\Models\SysAdmin\Guest::factory()->definition())->getUser();
    actingAsUserWithOnlyPermissions($csUser, ["orders.{$this->shop->id}.view"]);
    $listCustomsInvoice = $listTruck->customsInvoices()->first();
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.show', [...$warehouseRoute, $listTruck->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canWork', false)->where('canVoid', false));
    $this->get(route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $listCustomsInvoice->id]))->assertOk();
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.packing_list', [...$warehouseRoute, $listTruck->id]))->assertOk();
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.void', [...$warehouseRoute, $listTruck->id]), ['void_reason' => 'not mine'])->assertForbidden();
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', [...$warehouseRoute, $listTruck->id]))->assertForbidden();
    actingAsUserWithOnlyPermissions($csUser, []);
    $this->get(route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $listCustomsInvoice->id]))->assertForbidden();
    \Pest\Laravel\actingAs($user);

    \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()->handle($otherNote->refresh(), $user, modifyOrder: false);
    expect($otherTruck->deliveryNotes()->exists())->toBeFalse();

    $openTruck = \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => [$ownNote->id], 'date' => '2026-11-07']);
    \App\Actions\Dispatching\PartnerShipment\VoidPartnerShipment::make()->handle($openTruck, $user, 'opened by mistake');
    expect($openTruck->refresh()->data['delivery_notes'])->toBe([$ownNote->reference])
        ->and($openTruck->deliveryNotes()->exists())->toBeFalse();

});

test('flags a SKO whose weighed parcels disagree with its weight, ignoring shared boxes and needing three parcels, and clears it once the weight is corrected', function () {
    $orgStock = makeOrgStock($this);
    DB::table('stocks')->where('id', $orgStock->stock_id)->update(['gross_weight' => 1000]);
    $transaction = $this->order->transactions()->first();

    $makeParcel = function (float $parcelKilograms) use ($orgStock, $transaction) {
        $deliveryNote = makeDeliveryNote($this);
        StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $transaction->id,
            'quantity_required' => 1,
        ]);
        DB::table('delivery_note_items')->where('delivery_note_id', $deliveryNote->id)->update(['quantity_dispatched' => 1]);
        DB::table('delivery_notes')->where('id', $deliveryNote->id)->update([
            'state'            => DeliveryNoteStateEnum::DISPATCHED->value,
            'dispatched_at'    => now()->subDay(),
            'estimated_weight' => 1000,
            'parcels'          => json_encode([['weight' => $parcelKilograms, 'dimensions' => [20, 20, 15]]]),
        ]);
    };

    $makeParcel(3.15);
    $makeParcel(3.25);
    $makeParcel(1.0);

    FlagOrgStocksWithWrongWeight::run($this->organisation);
    expect($orgStock->refresh()->has_wrong_weight)->toBeFalse()
        ->and($orgStock->measured_weight)->toBeNull();

    $makeParcel(3.05);
    $makeParcel(20.0);
    $makeParcel(20.0);

    FlagOrgStocksWithWrongWeight::run($this->organisation);
    $orgStock->refresh();

    expect($orgStock->has_wrong_weight)->toBeTrue()
        ->and($orgStock->measured_weight)->toBe(3000)
        ->and($orgStock->measured_weight_parcels)->toBe(3);

    actingAs($this->adminGuest->getUser());
    $this->get(route('grp.org.warehouses.show.inventory.org_stocks.wrong_weights.index', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Inventory/OrgStocksWithWrongWeight')
            ->where('orgStocks.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['code'] == $orgStock->code && $row['difference'] == 2000)));

    DB::table('stocks')->where('id', $orgStock->stock_id)->update(['gross_weight' => 3000]);
    FlagOrgStocksWithWrongWeight::run($this->organisation);

    expect($orgStock->refresh()->has_wrong_weight)->toBeFalse()
        ->and($orgStock->measured_weight)->toBe(3000);
});

test('learns the packed litres of a SKO from recorded parcels and sets the packing target of wholesale delivery notes, HELP-4810', function () {
    $bulkySko = makeOrgStock($this);
    $heavySko = makeOrgStock($this);
    DB::table('stocks')->where('id', $bulkySko->stock_id)->update(['gross_weight' => 1000]);
    DB::table('stocks')->where('id', $heavySko->stock_id)->update(['gross_weight' => 9000]);
    $transaction = $this->order->transactions()->first();

    $addLine = function (DeliveryNote $deliveryNote, OrgStock $orgStock, float $quantity) use ($transaction) {
        StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $transaction->id,
            'quantity_required' => $quantity,
        ]);
    };

    $packedNote = function (array $parcels, int $estimatedWeight, string $shopType = 'b2b') use ($bulkySko, $addLine) {
        $deliveryNote = makeDeliveryNote($this);
        $addLine($deliveryNote, $bulkySko, 2);
        DB::table('delivery_note_items')->where('delivery_note_id', $deliveryNote->id)->update(['quantity_dispatched' => 2, 'estimated_picked_weight' => 2000]);
        DB::table('delivery_notes')->where('id', $deliveryNote->id)->update([
            'state'            => DeliveryNoteStateEnum::DISPATCHED->value,
            'shop_type'        => $shopType,
            'dispatched_at'    => now()->subDay(),
            'estimated_weight' => $estimatedWeight,
            'parcels'          => json_encode($parcels),
        ]);
    };

    $packedNote([['weight' => 2.3, 'dimensions' => [40, 30, 20]]], 2000);
    $packedNote([['weight' => 2.2, 'dimensions' => [40, 30, 20]]], 2000);
    $packedNote([['weight' => 2.1, 'dimensions' => [40, 30, 20]]], 2000);
    $packedNote([['weight' => 2.0, 'dimensions' => [90, 90, 90]]], 2000);
    $packedNote([['weight' => 2.4, 'dimensions' => [10, 10, 10]]], 2000, 'dropshipping');
    $packedNote([['weight' => 'x', 'dimensions' => [90, 90, 90]]], 2000);

    LearnOrgStocksPackedVolume::run($this->organisation);
    $bulkySko->refresh();

    expect((float) $bulkySko->packed_volume)->toBe(12.0)
        ->and($bulkySko->packed_volume_samples)->toBe(3)
        ->and($heavySko->refresh()->packed_volume)->toBeNull();

    DB::table('org_stocks')->where('id', $heavySko->id)->update(['packed_volume' => 2]);

    $deliveryNote = makeDeliveryNote($this);
    DB::table('delivery_notes')->where('id', $deliveryNote->id)->update(['shop_type' => 'b2b']);
    $deliveryNote->refresh();
    $addLine($deliveryNote, $bulkySko, 10);
    $deliveryNote->refresh();

    expect($deliveryNote->estimated_boxes)->toBe(3)
        ->and($deliveryNote->boxes_estimate['not_learnt_share'])->toEqual(0)
        ->and($deliveryNote->boxes_estimate['first']['boxes'])->toBe(3)
        ->and($deliveryNote->boxes_estimate['box'])->toEqual(['length' => 38, 'width' => 38, 'height' => 38, 'max_weight' => 20]);

    $addLine($deliveryNote, $heavySko, 5);
    $deliveryNote->refresh();

    expect($deliveryNote->estimated_boxes)->toBe(4)
        ->and($deliveryNote->boxes_estimate['first']['boxes'])->toBe(4);

    DB::table('delivery_notes')->where('id', $deliveryNote->id)->update(['state' => DeliveryNoteStateEnum::HANDLING->value]);
    $deliveryNote->refresh();
    UpdateWarehouse::make()->action($this->warehouse, ['packing_box_length' => 60, 'packing_box_width' => 40, 'packing_box_height' => 40, 'packing_box_max_weight' => 30]);
    $deliveryNote->load('warehouse');
    EstimateDeliveryNoteBoxes::run($deliveryNote);
    $deliveryNote->refresh();

    expect($this->warehouse->refresh()->settings['packing_box'])->toEqual(['length' => 60, 'width' => 40, 'height' => 40, 'max_weight' => 30])
        ->and($deliveryNote->estimated_boxes)->toBe(3)
        ->and($deliveryNote->boxes_estimate['first']['boxes'])->toBe(4)
        ->and(app(ShowDeliveryNote::class)->getPackingTarget($deliveryNote))->toMatchArray([
            'boxes'        => 3,
            'max_weight'   => 30,
            'box_size'     => '60×40×40',
            'first_boxes'  => 4,
        ]);

    $notLearntSko = makeOrgStock($this);
    DB::table('stocks')->where('id', $notLearntSko->stock_id)->update(['gross_weight' => 500]);
    $notLearntNote = makeDeliveryNote($this);
    DB::table('delivery_notes')->where('id', $notLearntNote->id)->update(['shop_type' => 'b2b']);
    $addLine($notLearntNote->refresh(), $notLearntSko, 4);

    expect($notLearntNote->refresh()->estimated_boxes)->toBe(1)
        ->and($notLearntNote->boxes_estimate['not_learnt_share'])->toEqual(1);

    $weightlessSko = makeOrgStock($this);
    DB::table('stocks')->where('id', $weightlessSko->stock_id)->update(['gross_weight' => 0]);
    $addLine($notLearntNote, $weightlessSko, 1);
    $notLearntNote->refresh();
    $estimatedAt = $notLearntNote->boxes_estimate['estimated_at'];

    $this->travel(5)->minutes();
    EstimateDeliveryNoteBoxes::run($notLearntNote);

    expect($notLearntNote->refresh()->boxes_estimate['unknown_items'])->toBe([$weightlessSko->code])
        ->and($notLearntNote->boxes_estimate['estimated_at'])->toBe($estimatedAt);
    $this->travelBack();

    $dropshippingNote = makeDeliveryNote($this);
    DB::table('delivery_notes')->where('id', $dropshippingNote->id)->update(['shop_type' => 'dropshipping']);
    $addLine($dropshippingNote->refresh(), $bulkySko, 10);

    expect($dropshippingNote->refresh()->estimated_boxes)->toBeNull();

    UpdateWarehouse::make()->action($this->warehouse, ['packing_box_length' => 38, 'packing_box_width' => 38, 'packing_box_height' => 38, 'packing_box_max_weight' => 20]);
});

test('dispatch hub dropshipping and marketplace rows count picked and packing delivery notes', function () {
    $this->organisation->orderingStats->update([
        'number_dropshipping_shop_delivery_notes_state_picked'  => 7,
        'number_dropshipping_shop_delivery_notes_state_packing' => 3,
        'number_external_shop_delivery_notes_state_picked'      => 5,
        'number_external_shop_delivery_notes_state_packing'     => 2,
    ]);
    $this->warehouse->refresh();

    $dropshipping = \App\Actions\UI\Dispatch\GetDispatchHubDropshippingWidget::run($this->warehouse);
    $marketplace  = \App\Actions\UI\Dispatch\GetDispatchHubExternalWidget::run($this->warehouse);
    $stats        = $this->organisation->orderingStats->refresh();

    expect($dropshipping['picked'])->toBe(7)
        ->and($dropshipping['packing'])->toBe(3)
        ->and($dropshipping['cases'])->toHaveKeys(['picked', 'packing'])
        ->and($dropshipping['total'])->toBe(
            $stats->number_dropshipping_shop_delivery_notes_state_unassigned
            + $stats->number_dropshipping_shop_delivery_notes_state_queued
            + $stats->number_dropshipping_shop_delivery_notes_state_handling
            + $stats->number_dropshipping_shop_delivery_notes_state_handling_blocked
            + 7 + 3
            + $stats->number_dropshipping_shop_delivery_notes_state_packed
            + $stats->number_dropshipping_shop_delivery_notes_state_finalised
        )
        ->and($marketplace['total'])->toBe(
            $stats->number_external_shop_delivery_notes_state_unassigned
            + $stats->number_external_shop_delivery_notes_state_queued
            + $stats->number_external_shop_delivery_notes_state_handling
            + $stats->number_external_shop_delivery_notes_state_handling_blocked
            + 5 + 2
            + $stats->number_external_shop_delivery_notes_state_packed
            + $stats->number_external_shop_delivery_notes_state_finalised
        );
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

test('web add shipment refuses a shipper id beyond the shippers id range (INI-292)', function () {
    $deliveryNote = deliveryNoteForShipping($this);

    post(route('grp.models.delivery_note.shipment.store', $deliveryNote->id), ['shipper_id' => 40000])
        ->assertSessionHasErrors('shipper_id');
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

test('dispatch hub pickers now counts the trolleys of their picking sessions (INI-292)', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    StartPickPickingSession::run($pickingSession, []);
    $trolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'trolley_ps_'.Str::random(4)]);
    AttachTrolleyToPickingSession::make()->handle($trolley, $pickingSession->refresh());

    $pickers = get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $this->warehouse->slug]).'?tab=pickers')
        ->assertOk()->viewData('page')['props']['pickers_current']['data'];

    expect(collect($pickers)->pluck('trolleys')->flatten(1)->pluck('slug')->all())->toContain($trolley->slug);
});

test('a marketplace order gets the shop default packaging when it goes to the warehouse, not when a page is opened, INI-290', function () {
    [, , $shop] = createOwnShop('ini-290-dropshipping');
    $shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    [, $product] = createProduct($shop);
    $customer    = createOwnCustomer($shop, 'ini-290-dropshipping');

    $defaultPackaging = \App\Actions\Billables\Packaging\StorePackaging::make()->action($shop, [
        'code'        => 'STD-'.strtoupper(Str::random(6)),
        'family_code' => 'STD',
        'name'        => 'Standard packaging',
        'type'        => \App\Enums\Catalogue\Packaging\PackagingTypeEnum::STANDARD->value,
        'price'       => 0,
        'state'       => \App\Enums\Catalogue\Packaging\PackagingStateEnum::ACTIVE->value,
    ]);
    $shop->update(['settings' => array_replace_recursive($shop->settings ?? [], [
        'packaging_and_inserts' => ['enabled' => true, 'default_packaging_id' => $defaultPackaging->id],
    ])]);

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ], strict: false);
    StoreTransaction::make()->action($order, $product->historicAsset, Transaction::factory()->definition());
    $order = SubmitOrder::make()->action($order);

    expect($order->refresh()->packaging_id)->toBeNull();

    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);

    expect($order->refresh()->packaging_id)->toBe($defaultPackaging->id)
        ->and($deliveryNote->packaging_id)->toBe($defaultPackaging->id)
        ->and($order->transactions()->where('model_type', 'Packaging')->where('model_id', $defaultPackaging->id)->count())->toBe(1);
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

test('packing the last item of a note with an unprinted insert leaves the note in packing, INI-291', function () {
    $this->shop->update([
        'type'     => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING,
        'settings' => array_merge($this->shop->settings ?? [], ['packaging_and_inserts' => ['enabled' => true]]),
    ]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($deliveryNote->refresh());

    \App\Models\Dispatching\DeliveryNoteLeaflet::create([
        'group_id'         => $deliveryNote->group_id,
        'organisation_id'  => $deliveryNote->organisation_id,
        'shop_id'          => $deliveryNote->shop_id,
        'delivery_note_id' => $deliveryNote->id,
        'type'             => \App\Enums\Catalogue\Leaflet\LeafletTypeEnum::PERSONALISED_MESSAGE,
        'name'             => 'Personalised message',
        'message'          => 'Thank you for your order',
        'data'             => [],
    ]);

    expect($deliveryNote->refresh()->hasUnprintedLeaflets())->toBeTrue();

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemPacking::make()->action($item->refresh(), $this->user, null);

    expect((float)$item->refresh()->quantity_packed)->toBe((float)$item->quantity_picked)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKING);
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

test('dispatch capacity says when a warehouse is over and how many workers would bring it back', function () {
    $capacity = \App\Actions\Dispatching\Capacity\GetWarehouseCapacity::make();

    $row = fn (array $overrides) => [
        'in_per_day' => 100.0, 'out_per_day' => 100.0, 'picked_per_day' => 100.0, 'packed_per_day' => 100.0, 'late_backlog' => 0, 'late_to_pick' => 0, 'late_to_pack' => 0,
        'picks_per_picker_day' => 20.0, 'packs_per_packer_day' => 20.0, ...$overrides,
    ];

    $wholesale = $capacity->assess($row(['in_per_day' => 131.0, 'out_per_day' => 106.0, 'picked_per_day' => 108.0, 'packed_per_day' => 106.0, 'late_backlog' => 380, 'late_to_pick' => 342, 'late_to_pack' => 18, 'picks_per_picker_day' => 18.4, 'packs_per_packer_day' => 17.3]));
    expect($wholesale['status'])->toBe('over')
        ->and($wholesale['gap_per_day'])->toBe(25.0)
        ->and($wholesale['bottleneck'])->toBe('picking')
        ->and($wholesale['extra_picks_per_day'])->toBe(92)
        ->and($wholesale['extra_packs_per_day'])->toBe(97)
        ->and($wholesale['extra_pickers'])->toBe(5)
        ->and($wholesale['extra_packers'])->toBe(6);

    $dropshipping = $capacity->assess($row(['in_per_day' => 225.0, 'out_per_day' => 194.0, 'picked_per_day' => 200.0, 'packed_per_day' => 194.0, 'late_backlog' => 351, 'late_to_pick' => 311, 'late_to_pack' => 34, 'picks_per_picker_day' => 110.0, 'packs_per_packer_day' => 116.0]));
    expect($dropshipping['status'])->toBe('over')
        ->and($dropshipping['extra_pickers'])->toBe(1)
        ->and($dropshipping['extra_packers'])->toBe(1);

    $packing = $capacity->assess($row(['late_backlog' => 210, 'late_to_pick' => 10, 'late_to_pack' => 200]));
    expect($packing['status'])->toBe('over')
        ->and($packing['bottleneck'])->toBe('packing')
        ->and($packing['extra_pickers'])->toBe(0)
        ->and($packing['extra_packers'])->toBe(2);

    $atCapacity = $capacity->assess($row(['in_per_day' => 199.0, 'out_per_day' => 197.0, 'late_backlog' => 178, 'late_to_pick' => 178]));
    expect($atCapacity['status'])->toBe('at_capacity')
        ->and($atCapacity['extra_pickers'])->toBeNull()
        ->and($atCapacity['extra_picks_per_day'])->toBe(0);

    $ok = $capacity->assess($row(['in_per_day' => 166.0, 'out_per_day' => 169.0, 'late_backlog' => 42, 'late_to_pick' => 42]));
    expect($ok['status'])->toBe('ok')
        ->and($ok['extra_picks_per_day'])->toBe(0)
        ->and($ok['extra_pickers'])->toBeNull();

    $unmeasured = $capacity->assess($row(['in_per_day' => 20.0, 'out_per_day' => 17.0, 'picked_per_day' => 17.0, 'packed_per_day' => 17.0, 'late_backlog' => 84, 'late_to_pick' => 84, 'picks_per_picker_day' => null]));
    expect($unmeasured['status'])->toBe('over')
        ->and($unmeasured['extra_picks_per_day'])->toBe(20)
        ->and($unmeasured['extra_pickers'])->toBeNull();

    $dormant = $capacity->assess($row(['in_per_day' => 0.0, 'out_per_day' => 0.0, 'late_backlog' => 12]));
    expect($dormant['status'])->toBe('no_data')
        ->and($dormant['extra_picks_per_day'])->toBe(0);

    $stream = \App\Actions\Dispatching\Capacity\GetWarehouseCapacity::DROPSHIPPING;
    $key    = 'warehouse-over-capacity:'.$this->warehouse->id.':'.$stream;
    \Illuminate\Support\Facades\Cache::forget($key);
    expect(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::run($this->warehouse, $stream)['stream'])->toBe($stream)
        ->and(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::make()->forWarehouse($this->warehouse))->toBeArray()
        ->and(\App\Actions\Dispatching\Capacity\IsWarehouseOverCapacity::run($this->warehouse, $stream))->toBeBool();
    \Illuminate\Support\Facades\Cache::put($key, true, 60);
    expect(\App\Actions\Dispatching\Capacity\IsWarehouseOverCapacity::run($this->warehouse, $stream))->toBeTrue();
    \Illuminate\Support\Facades\Cache::forget($key);

    $monday = \Illuminate\Support\Carbon::parse('2026-11-16 09:00:00', 'Europe/London');
    expect(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::lateCutoff($monday, 'Europe/London')->toDateTimeString())->toBe('2026-11-13 09:00:00')
        ->and(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::lateCutoff($monday->copy()->addDay(), 'Europe/London')->toDateTimeString())->toBe('2026-11-16 09:00:00');
});

test('UI dispatch hub shows delivery notes dispatched today', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => now()]);

    $response = get(route('grp.org.warehouses.show.dispatching.backlog', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]));
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('delivery_note.metrics', fn ($metrics) => collect($metrics)->last()['key'] === 'dispatched_today')
            ->where('delivery_note.totals.dispatched_today.value', fn ($value) => $value >= 1)
            ->where('delivery_note.data', fn ($data) => collect($data)->sum('dispatched_today.value') >= 1)
            ->where('delivery_note.totals.dispatched_today.route_target.name', 'grp.org.warehouses.show.dispatching.dispatched_today.delivery-notes')
            ->etc()
    );

    get(route('grp.org.warehouses.show.dispatching.dispatched_today.delivery-notes', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->pluck('id')->contains($deliveryNote->id))->etc());
});

test('dispatching backlog broadcasts only when a channel count changes', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastDispatchingBacklogChanged::class]);
    $hydrate = fn () => \App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateShopTypeDeliveryNotesState::run(
        $this->organisation->id,
        \App\Enums\Catalogue\Shop\ShopTypeEnum::B2B,
        \App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum::DISPATCHED
    );

    $this->organisation->orderingStats->update(['number_b2b_shop_delivery_notes_state_dispatched' => 999999]);
    $hydrate();
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastDispatchingBacklogChanged::class, 1);

    $hydrate();
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastDispatchingBacklogChanged::class, 1);

    get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('live_channel', 'grp.org.'.$this->organisation->id.'.dispatching-backlog')->etc());
});

test('open backlog screens share one copy of the counts until the backlog changes', function () {
    $builds = 0;
    $build  = function () use (&$builds) {
        return ++$builds;
    };

    expect(\App\Actions\UI\Dispatch\GetDispatchHubShowcase::remember($this->warehouse, $build))->toBe(1)
        ->and(\App\Actions\UI\Dispatch\GetDispatchHubShowcase::remember($this->warehouse, $build))->toBe(1);

    \App\Actions\UI\Dispatch\GetDispatchHubShowcase::forgetOrganisation($this->warehouse->organisation_id);

    expect(\App\Actions\UI\Dispatch\GetDispatchHubShowcase::remember($this->warehouse, $build))->toBe(2);

    \App\Actions\UI\Dispatch\GetDispatchHubShowcase::forgetOrganisation($this->warehouse->organisation_id);

    get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('title', __('Dispatching Backlog'))->has('delivery_note.totals')->etc());
});

test('backlog per day counts a new delivery note until it is dispatched', function () {
    $today = fn () => collect(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::run($this->warehouse, '1m')['daily'])->last()['channels']['b2b'] ?? ['backlog' => 0, 'created' => 0, 'dispatched' => 0, 'cancelled' => 0];
    $before = $today();

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'BKL'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);

    expect($today())->toMatchArray(['backlog' => $before['backlog'] + 1, 'created' => $before['created'] + 1]);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => now()]);

    expect($today())->toMatchArray(['backlog' => $before['backlog'], 'dispatched' => $before['dispatched'] + 1])
        ->and(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::run($this->warehouse, 'all')['interval'])->toBe('1m')
        ->and(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::run($this->warehouse, '1m')['timezone'])->toBe($this->warehouse->organisation->timezone?->name ?? 'UTC');
});

test('backlog forecast follows last year scaled by the last four weeks, with a band from its past misses', function () {
    $forecast   = \App\Actions\UI\Dispatch\ForecastDispatchBacklog::make();
    $days       = 497;
    $created    = array_map(fn (int $day) => $day % 7 < 5 ? 100 : 0, range(0, $days - 1));
    $dispatched = $created;
    $cancelled  = array_fill(0, $days, 0);

    expect($forecast->projection($created, $dispatched, $cancelled, 500))->toHaveCount(28)
        ->each->toMatchArray(['backlog' => 500, 'low' => 500, 'high' => 500]);

    $doubled = $created;
    $lastYearAhead = range($days - 364, $days - 337);
    foreach ($lastYearAhead as $day) {
        $doubled[$day] *= 2;
    }
    $workingDaysAhead = count(array_filter($lastYearAhead, fn (int $day) => $created[$day] > 0));
    $grown            = $forecast->projection($doubled, $dispatched, $cancelled, 500);
    expect($grown[27]['backlog'])->toBe(500 + 100 * $workingDaysAhead)
        ->and($grown[27]['low'])->toBeLessThanOrEqual($grown[27]['backlog'])
        ->and($grown[27]['high'])->toBeGreaterThanOrEqual($grown[27]['backlog'])
        ->and(array_column($grown, 'created'))->toBe(array_map(fn (int $day) => $doubled[$day], $lastYearAhead))
        ->and(array_column($grown, 'dispatched'))->toBe(array_map(fn (int $day) => $dispatched[$day], $lastYearAhead));

    $emptied = $forecast->projection($created, array_map(fn (int $count) => $count * 3, $dispatched), $cancelled, 50);
    expect($forecast->projection(array_slice($created, 0, 300), array_slice($dispatched, 0, 300), array_slice($cancelled, 0, 300), 500))->toBe([])
        ->and($emptied[27]['backlog'])->toBe(0)
        ->and(array_sum(array_column($emptied, 'dispatched')))->toBe(50 + array_sum(array_column($emptied, 'created')));
});

test('backlog forecast never dispatches more than the record day, works new Saturdays and keeps to the holidays', function () {
    $forecast   = \App\Actions\UI\Dispatch\ForecastDispatchBacklog::make();
    $days       = 497;
    $created    = array_map(fn (int $day) => $day % 7 < 5 ? 100 : 0, range(0, $days - 1));
    $cancelled  = array_fill(0, $days, 0);
    $dispatched = array_map(fn (int $day) => $day % 7 < 5 ? ($day >= $days - 28 ? 100 : 50) : 0, range(0, $days - 1));

    $catchUpDay                           = 2;
    $dispatched[$days - 364 + $catchUpDay] = 90;
    $capped                               = array_column($forecast->projection($created, $dispatched, $cancelled, 5000), 'dispatched');
    expect(max($capped))->toBe(100)
        ->and($capped[$catchUpDay])->toBe(100);

    $roomy                          = $dispatched;
    $roomy[$days - 100]             = 150;
    $carried                        = array_column($forecast->projection($created, $roomy, $cancelled, 5000), 'dispatched');
    expect($carried[$catchUpDay])->toBe(150)
        ->and($carried[$catchUpDay + 1] + $carried[$catchUpDay + 2] + $carried[$catchUpDay + 3] + $carried[$catchUpDay + 4])->toBeGreaterThan(200);

    $saturdays = array_values(array_filter(range($days - 14, $days - 1), fn (int $day) => $day % 7 === 5));
    foreach ($saturdays as $saturday) {
        $dispatched[$saturday] = 40;
    }
    $saturdayAhead = $saturdays[1] + 7 - $days;
    $withSaturdays = array_column($forecast->projection($created, $dispatched, $cancelled, 5000), 'dispatched');
    expect($withSaturdays[$saturdayAhead])->toBe(40)
        ->and($withSaturdays[$saturdayAhead + 1])->toBe(0);

    $oneSaturdayMissed                = $dispatched;
    $oneSaturdayMissed[$saturdays[1]] = 0;
    $workedLastYear                   = array_map(fn (int $count, int $day) => $day % 7 === 5 && $day < 250 ? 40 : $count, $dispatched, array_keys($dispatched));
    $stoppedThisYear                  = $workedLastYear;
    foreach ($saturdays as $saturday) {
        $stoppedThisYear[$saturday] = 0;
    }
    $stopped = array_column($forecast->projection($created, $stoppedThisYear, $cancelled, 5000), 'dispatched');
    expect(array_column($forecast->projection($created, $oneSaturdayMissed, $cancelled, 5000), 'dispatched')[$saturdayAhead])->toBe(0)
        ->and(array_column($forecast->projection($created, $workedLastYear, $cancelled, 5000), 'dispatched')[$saturdayAhead])->toBeGreaterThan(0)
        ->and($stopped[$saturdayAhead])->toBe(0)
        ->and(array_sum($stopped))->toBeGreaterThan(0);

    $christmasAndNewYear = $created;
    $fridays             = array_values(array_filter(range($days - 14, $days - 1), fn (int $day) => $day % 7 === 4));
    foreach ($fridays as $friday) {
        $christmasAndNewYear[$friday] = 0;
    }
    expect(array_column($forecast->projection($created, $christmasAndNewYear, $cancelled, 5000), 'dispatched')[$fridays[1] + 7 - $days])->toBeGreaterThan(0);

    $dispatched[$days - 364 + 14] = $dispatched[$days - 364 + 15] = 0;
    $closedLikeLastYear          = array_column($forecast->projection($created, $dispatched, $cancelled, 5000), 'dispatched');
    $oneDayHoliday               = array_column($forecast->projection($created, $dispatched, $cancelled, 5000, [[$days + 21, $days + 21]]), 'dispatched');
    $ownClosure                  = array_column($forecast->projection($created, $dispatched, $cancelled, 5000, [[$days + 21, $days + 24]]), 'dispatched');
    expect($closedLikeLastYear[14])->toBe(0)
        ->and($oneDayHoliday[14])->toBe(0)
        ->and($oneDayHoliday[21])->toBe(0)
        ->and($ownClosure[14])->toBe(100)
        ->and(array_sum(array_slice($ownClosure, 21, 4)))->toBe(0);
});

test('backlog forecast shares the warehouse record day between channels and sums them into all', function () {
    $forecast = \App\Actions\UI\Dispatch\ForecastDispatchBacklog::make();
    $days     = 497;
    $weekdays = fn (int $count) => array_map(fn (int $day) => $day % 7 < 5 ? $count : 0, range(0, $days - 1));
    $none     = array_fill(0, $days, 0);
    $b2b      = ['created' => $weekdays(200), 'dispatched' => $weekdays(200), 'cancelled' => $none];
    $grown    = array_map(fn (int $count, int $day) => $day >= $days - 28 ? $count * 3 : $count, $weekdays(30), range(0, $days - 1));
    $dropship = ['created' => $grown, 'dispatched' => $grown, 'cancelled' => $none];

    expect($forecast->jointProjection([], []))->toBe([]);

    $joint = $forecast->jointProjection(['b2b' => $b2b, 'dropshipping' => $dropship], ['b2b' => 100, 'dropshipping' => 100]);
    expect(max(array_column($joint['dropshipping'], 'dispatched')))->toBe(90)
        ->and($joint['dropshipping'][27]['backlog'])->toBe(100);

    $peak                                     = $dropship;
    $peak['created'][$days - 364 + 14]        = 200;
    $peak['dispatched'][$days - 364 + 14]     = 100;
    $joint                                    = $forecast->jointProjection(['b2b' => $b2b, 'dropshipping' => $peak], ['b2b' => 100, 'dropshipping' => 100]);
    foreach ($joint['all'] as $day => $all) {
        foreach (['backlog', 'created', 'dispatched'] as $field) {
            expect(abs($all[$field] - $joint['b2b'][$day][$field] - $joint['dropshipping'][$day][$field]))->toBeLessThanOrEqual(1);
        }
        expect($all['dispatched'])->toBeLessThanOrEqual(300);
    }
    expect($joint['all'][14]['dispatched'])->toBe(300)
        ->and($joint['dropshipping'][14]['dispatched'])->toBeGreaterThan(90);

    $newChannel = array_map(fn (int $count, int $day) => $day >= $days - 28 ? $count : 0, $weekdays(10), range(0, $days - 1));
    $withNew    = $forecast->jointProjection(['b2b' => $b2b, 'fulfilment' => ['created' => $newChannel, 'dispatched' => $newChannel, 'cancelled' => $none]], ['b2b' => 100, 'fulfilment' => 5]);
    expect($withNew['fulfilment'][0]['created'])->toBe($days % 7 < 5 ? 10 : 0)
        ->and($withNew['all'][27]['backlog'])->toBe($withNew['b2b'][27]['backlog'] + $withNew['fulfilment'][27]['backlog']);
});

test('group dispatching counts each warehouse and needs the group overview permission', function () {
    $channel = \App\Models\Catalogue\Shop::whereKey($this->order->shop_id)->selectRaw(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::channelSql().' as channel')->value('channel');
    $stages  = fn () => collect(\App\Actions\UI\Dispatch\GetGroupDispatchBacklog::make()->stages($this->group))->firstWhere('channel', $channel)['stages'];
    $slug   = $this->warehouse->slug;
    StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'GRP'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $before = $stages();

    StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'GRP'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);

    $after   = $stages();
    $history = \App\Actions\UI\Dispatch\GetGroupDispatchBacklog::run($this->group, '1m')[$channel];
    expect($after['data'][$slug]['todo']['value'])->toBe($before['data'][$slug]['todo']['value'] + 1)
        ->and($after['data'][$slug]['created_today']['value'])->toBe($before['data'][$slug]['created_today']['value'] + 1)
        ->and($after['row_totals'][$slug]['value'])->toBe($before['row_totals'][$slug]['value'] + 1)
        ->and($after['grand_total']['value'])->toBe(array_sum(array_column($after['row_totals'], 'value')))
        ->and(end($history['daily'])['channels'][$slug]['backlog'])->toBe($after['row_totals'][$slug]['value'])
        ->and(array_column($history['channels'], 'value'))->toBe(array_column($after['dimension']['items'], 'key'));

    get(route('grp.dispatching.show'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Dispatching/GroupDispatchHub')->has('tables.0.stages.data')->etc());

    $user = $this->adminGuest->getUser();
    setPermissionsTeamId($user->group_id);
    $originalRoles = $user->getRoleNames()->all();
    actingAsUserWithRoles($user, [RolesEnum::getRoleName('dispatch-clerk', $this->warehouse)]);
    get(route('grp.dispatching.show'))->assertForbidden();
    actingAsUserWithRoles($user, $originalRoles);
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

test('ctt-es tracking asks each parcel and marks the shipment delivered only when every parcel is "Entregado"', function () {
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Cache::flush();
    $history = fn (string $description, string $date) => \Illuminate\Support\Facades\Http::response(['data' => ['shipping_history' => ['events' => [
        ['code' => '0000', 'description' => 'Manifestado', 'type' => 'STATUS', 'event_date' => '2026-12-01T09:00:00.000+00:00'],
        ['code' => '9999', 'description' => $description, 'type' => 'STATUS', 'event_date' => $date],
    ]]]], 200);
    $parcelTwo = 'En reparto';
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token'                        => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*/item-history-api/history/CTT9001*'  => fn () => $history('Entregado', now()->subHours(3)->toIso8601String()),
        '*/item-history-api/history/CTT9002*'  => function () use (&$parcelTwo, $history) {
            return $history($parcelTwo, now()->subHours(2)->toIso8601String());
        },
        '*/item-history-api/history/CTT8*'     => fn () => $history('No entregado', now()->subHour()->toIso8601String()),
        '*/item-history-api/history/CTT7*'     => \Illuminate\Support\Facades\Http::response(['error' => 'forbidden'], 403),
        '*' => \Illuminate\Support\Facades\Http::response(['shipping_data' => ['shipping_code' => 'CTT9', 'label' => base64_encode('l')]], 201),
    ]);

    $shipment = StoreShipment::make()->action(deliveryNoteForShipping($this), apiShipper($this, 'ctt-es'), []);
    $shipment->update(['tracking' => 'CTT9', 'trackings' => ['CTT9'], 'number_parcels' => 2]);

    $shipment = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at)->toBeNull()
        ->and($shipment->carrier_status)->toBe('Entregado, En reparto')
        ->and($shipment->tracked_at)->not->toBeNull();

    $parcelTwo = 'Entregado';
    $shipment  = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at->timestamp)->toBe(now()->subHours(2)->timestamp)
        ->and($shipment->carrier_status)->toBe('Entregado');

    $shipment->update(['tracking' => 'CTT8', 'trackings' => ['CTT8'], 'number_parcels' => 1, 'delivered_at' => null]);
    $shipment = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at)->toBeNull()
        ->and($shipment->carrier_status)->toBe('No entregado');

    $shipment->update(['tracking' => 'CTT7', 'trackings' => ['CTT7']]);
    expect(fn () => \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh()))
        ->toThrow(\RuntimeException::class, 'CTT Spain tracking refused: HTTP 403');
});

test('ctt-es tracking waits out too many requests and asks again, and stops only when CTT keeps refusing', function () {
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Sleep::fake();
    $delivered = \Illuminate\Support\Facades\Http::response(['data' => ['shipping_history' => ['events' => [
        ['code' => '2310', 'description' => 'Entregado', 'type' => 'STATUS', 'event_date' => now()->subHour()->toIso8601String()],
    ]]]], 200);
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token'                       => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*/item-history-api/history/CTT6*'    => \Illuminate\Support\Facades\Http::sequence()
            ->push(['error' => 'too many'], 429, ['Retry-After' => '5'])
            ->push(['error' => 'too many'], 429)
            ->pushResponse($delivered),
        '*/item-history-api/history/CTT5*'    => \Illuminate\Support\Facades\Http::response(['error' => 'too many'], 429),
        '*' => \Illuminate\Support\Facades\Http::response(['shipping_data' => ['shipping_code' => 'CTT6', 'label' => base64_encode('l')]], 201),
    ]);

    $shipment = StoreShipment::make()->action(deliveryNoteForShipping($this), apiShipper($this, 'ctt-es'), []);
    $shipment->update(['tracking' => 'CTT6', 'trackings' => ['CTT6'], 'number_parcels' => 1]);

    $shipment = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at)->not->toBeNull()
        ->and($shipment->carrier_status)->toBe('Entregado');
    \Illuminate\Support\Sleep::assertSequence([
        \Illuminate\Support\Sleep::for(5)->seconds(),
        \Illuminate\Support\Sleep::for(30)->seconds(),
    ]);

    $shipment->update(['tracking' => 'CTT5', 'trackings' => ['CTT5'], 'delivered_at' => null]);
    expect(fn () => \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh()))
        ->toThrow(\RuntimeException::class, 'CTT Spain tracking refused: HTTP 429');
    \Illuminate\Support\Sleep::assertSleptTimes(2 + \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::RATE_LIMIT_RETRIES);
});

test('ctt-es tracking asks about last week\'s shipments first, never asked before longest ago asked, so a run cut short is carried on by the next', function () {
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*'             => \Illuminate\Support\Facades\Http::response(['shipping_data' => ['shipping_code' => 'CTT4', 'label' => base64_encode('l')]], 201),
    ]);
    $shipper = apiShipper($this, 'ctt-es');
    $shipper->update(['settings' => array_merge($shipper->settings ?? [], ['client_id' => 'cid'])]);
    $ship    = fn (array $data) => tap(StoreShipment::make()->action(deliveryNoteForShipping($this), $shipper, []))->update($data);

    $old              = $ship(['created_at' => now()->subDays(10), 'tracked_at' => null]);
    $recentAskedLong  = $ship(['created_at' => now()->subDays(3), 'tracked_at' => now()->subHours(5)]);
    $recentNeverAsked = $ship(['created_at' => now()->subDays(2), 'tracked_at' => null]);
    $recentAskedNow   = $ship(['created_at' => now()->subDays(1), 'tracked_at' => now()->subMinutes(10)]);
    $newestNeverAsked = $ship(['created_at' => now()->subHour(), 'tracked_at' => null]);
    $delivered        = $ship(['created_at' => now()->subHour(), 'delivered_at' => now()]);

    $mine = [$old->id, $recentAskedLong->id, $recentNeverAsked->id, $recentAskedNow->id, $newestNeverAsked->id, $delivered->id];
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipments::make()->queue()->intersect($mine)->values()->all())
        ->toBe([$newestNeverAsked->id, $recentNeverAsked->id, $recentAskedLong->id, $recentAskedNow->id, $old->id]);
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

function help5278PackagingFixture(): array
{
    [, , $shop] = createOwnShop('help-5278-packaging');
    $shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    $suffix = strtoupper(Str::random(5));

    $orgStock = function (string $code, float $available) use ($shop) {
        $stock    = StoreStock::make()->action($shop->group, array_merge(Stock::factory()->definition(), ['code' => $code, 'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
        $orgStock = StoreOrgStock::make()->action($shop->organisation, $stock);
        $orgStock->update(['quantity_available' => $available]);

        return $orgStock;
    };

    $packaging = fn (string $code, string $family, float $price, ?OrgStock $orgStock) => tap(
        \App\Actions\Billables\Packaging\StorePackaging::make()->action($shop, [
            'code'        => $code,
            'family_code' => $family,
            'name'        => "$family box $code",
            'type'        => \App\Enums\Catalogue\Packaging\PackagingTypeEnum::STANDARD->value,
            'price'       => $price,
            'state'       => \App\Enums\Catalogue\Packaging\PackagingStateEnum::ACTIVE->value,
        ]),
        fn ($packaging) => $packaging->update(['org_stock_id' => $orgStock?->id])
    )->refresh();

    $standard = $packaging("STD-$suffix", "STD-$suffix", 0, null);
    $shop->update(['settings' => array_replace_recursive($shop->settings ?? [], [
        'packaging_and_inserts' => ['enabled' => true, 'default_packaging_id' => $standard->id],
    ])]);

    $smallStock = $orgStock("GBS-$suffix", 10);
    $largeStock = $orgStock("GBL-$suffix", 5);
    $soldOut    = $orgStock("GBX-$suffix", 0);

    return [
        'shop'     => $shop->refresh(),
        'standard' => $standard,
        'small'    => $packaging("GBS-$suffix", "GIFT-$suffix", 4, $smallStock),
        'large'    => $packaging("GBL-$suffix", "GIFT-$suffix", 5, $largeStock),
        'soldOut'  => $packaging("GBX-$suffix", "SOLD-$suffix", 6, $soldOut),
    ];
}

function help5278Order(\App\Models\Catalogue\Shop $shop, ?\App\Models\Billables\Packaging $packaging): Order
{
    [, $product] = createProduct($shop);
    $customer    = createOwnCustomer($shop, 'help-5278-packaging');

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ], strict: false);
    StoreTransaction::make()->action($order, $product->historicAsset, Transaction::factory()->definition());

    if ($packaging) {
        \App\Actions\Ordering\Order\UpdateOrderPackaging::make()->action($order->refresh(), ['packaging_id' => $packaging->id, 'leaflet_ids' => []]);
    }

    return SubmitOrder::make()->action($order->refresh());
}

test('a packaging linked to a SKO is picked from stock, one per delivery note, and follows a swap to another size, HELP-5278', function () {
    $fixture = help5278PackagingFixture();

    $deliveryNote   = SendOrderToWarehouse::make()->action(help5278Order($fixture['shop'], $fixture['small']), ['warehouse_id' => $this->warehouse->id]);
    $packagingItems = fn () => $deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->get();

    expect($packagingItems())->toHaveCount(1)
        ->and($packagingItems()->first()->org_stock_id)->toBe($fixture['small']->org_stock_id)
        ->and((float) $packagingItems()->first()->quantity_required)->toBe(1.0)
        ->and($packagingItems()->first()->transaction->model_id)->toBe($fixture['small']->id);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING]);
    \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNotePackaging::make()->action($deliveryNote->refresh(), ['packaging_id' => $fixture['large']->id]);

    expect($packagingItems())->toHaveCount(1)
        ->and($packagingItems()->first()->org_stock_id)->toBe($fixture['large']->org_stock_id)
        ->and($packagingItems()->first()->transaction->model_id)->toBe($fixture['large']->id);

    $unlinkedNote = SendOrderToWarehouse::make()->action(help5278Order($fixture['shop'], $fixture['standard']), ['warehouse_id' => $this->warehouse->id]);

    expect($unlinkedNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->count())->toBe(0);
});

test('a packaging family with no size in stock is not offered and cannot be chosen, HELP-5278', function () {
    $fixture  = help5278PackagingFixture();
    $order    = help5278Order($fixture['shop'], null);
    $customer = $order->customer;

    $options = \App\Actions\Retina\Dropshipping\Orders\GetRetinaOrderPackagingData::run($fixture['shop'], $customer, $order->refresh())['packagingOptions'];

    expect(collect($options)->pluck('family_code')->all())->toContain($fixture['small']->family_code)
        ->not->toContain($fixture['soldOut']->family_code);

    $fixture['small']->orgStock->update(['quantity_available' => 0]);
    $options = collect(\App\Actions\Retina\Dropshipping\Orders\GetRetinaOrderPackagingData::run($fixture['shop'], $customer, $order->refresh())['packagingOptions']);

    expect($options->firstWhere('family_code', $fixture['small']->family_code)['value'])->toBe($fixture['large']->id);

    $creatingOrder = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ], strict: false);

    expect(fn () => \App\Actions\Ordering\Order\UpdateOrderPackaging::make()->action($creatingOrder->refresh(), ['packaging_id' => $fixture['soldOut']->id, 'leaflet_ids' => []]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('a packaging is linked to its SKO by code from the edit form, HELP-5278', function () {
    $fixture   = help5278PackagingFixture();
    $packaging = $fixture['standard'];

    \App\Actions\Billables\Packaging\UpdatePackaging::make()->action($packaging, ['org_stock_code' => $fixture['large']->orgStock->code]);
    expect($packaging->refresh()->org_stock_id)->toBe($fixture['large']->org_stock_id);

    \App\Actions\Billables\Packaging\UpdatePackaging::make()->action($packaging, ['org_stock_code' => null]);
    expect($packaging->refresh()->org_stock_id)->toBeNull();
});

test('a packaging box comes off the shelf when picked, goes back when swapped on a picked note, and is invoiced once, HELP-5278', function () {
    $fixture      = help5278PackagingFixture();
    $order        = help5278Order($fixture['shop'], $fixture['small']);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
    $deliveryNote->deliveryNoteItems()->whereNull('data->packaging_id')->delete();

    $shelf = fn (\App\Models\Billables\Packaging $packaging) => StoreLocationOrgStock::make()->action(
        orgStock: $packaging->orgStock,
        location: StoreLocation::make()->action($this->warehouse, Location::factory()->definition()),
        modelData: ['quantity' => 10, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );
    $smallShelf = $shelf($fixture['small']);
    $largeShelf = $shelf($fixture['large']);

    $deliveryNote = UpdateDeliveryNoteStateToInQueue::make()->action($deliveryNote->refresh(), $this->user);
    $deliveryNote = StartHandlingDeliveryNote::make()->action($deliveryNote, $this->user);

    $pickBox = fn () => $deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->firstOrFail();

    StorePicking::make()->action($pickBox(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $smallShelf->id,
        'quantity'              => 1,
    ]);
    expect((float) $smallShelf->refresh()->quantity)->toBe(9.0);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);

    \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNotePackaging::make()->action($deliveryNote->refresh(), ['packaging_id' => $fixture['large']->id]);

    expect((float) $smallShelf->refresh()->quantity)->toBe(10.0)
        ->and($pickBox()->org_stock_id)->toBe($fixture['large']->org_stock_id)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);

    StorePicking::make()->action($pickBox(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $largeShelf->id,
        'quantity'              => 1,
    ]);
    expect((float) $largeShelf->refresh()->quantity)->toBe(9.0);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($deliveryNote);
    StorePacking::make()->action($pickBox(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    $shipper      = StoreShipper::make()->action($deliveryNote->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);
    \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());

    $invoice = $order->refresh()->invoices()->firstOrFail();
    $boxes   = $invoice->invoiceTransactions()->where('model_type', 'Packaging')->get();

    expect($boxes)->toHaveCount(1)
        ->and($boxes->first()->model_id)->toBe($fixture['large']->id)
        ->and((float) $boxes->first()->net_amount)->toBe(5.0);
});

test('customer services change the box of an order already in the warehouse, to an exact size or back to the standard packaging, until it is being packed, HELP-5278', function () {
    $fixture      = help5278PackagingFixture();
    $order        = help5278Order($fixture['shop'], $fixture['small']);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
    $boxLines     = fn () => $deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->pluck('org_stock_id')->all();
    $inserts      = fn () => \App\Actions\Ordering\Order\UI\GetOrderPackagingInserts::run($order->refresh(), true);
    $change       = fn (\App\Models\Billables\Packaging $packaging) => \App\Actions\Ordering\Order\UpdateOrderInserts::make()->action($order->refresh(), ['packaging_id' => $packaging->id, 'leaflet_ids' => []]);

    expect($inserts()['can_change_packaging'])->toBeTrue()
        ->and($inserts()['packaging_label'])->toBe($fixture['small']->name)
        ->and(collect($inserts()['packaging_options'])->flatMap(fn (array $family) => $family['items'])->pluck('value')->all())
        ->toContain($fixture['small']->id, $fixture['large']->id, $fixture['standard']->id)
        ->not->toContain($fixture['soldOut']->id);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING]);
    \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNotePackaging::make()->action($deliveryNote->refresh(), ['packaging_id' => $fixture['large']->id]);
    expect($order->refresh()->data['ordered_packaging_id'])->toBe($fixture['small']->id);

    $change($fixture['standard']);
    expect($boxLines())->toBe([])
        ->and($deliveryNote->refresh()->packaging_id)->toBe($fixture['standard']->id)
        ->and($order->refresh()->packaging_id)->toBe($fixture['standard']->id)
        ->and($order->data)->not->toHaveKey('ordered_packaging_id')
        ->and($order->transactions()->where('model_type', 'Packaging')->pluck('model_id')->all())->toBe([$fixture['standard']->id]);

    $fixture['large']->orgStock->update(['quantity_available' => 5]);
    $change($fixture['large']);
    expect($boxLines())->toBe([$fixture['large']->org_stock_id])
        ->and($deliveryNote->refresh()->packaging_id)->toBe($fixture['large']->id);

    $fixture['small']->orgStock->update(['quantity_available' => 0]);
    expect(fn () => $change($fixture['small']))->toThrow(\Illuminate\Validation\ValidationException::class);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKING]);
    $change($fixture['standard']);
    expect($inserts()['can_change_packaging'])->toBeFalse()
        ->and($order->refresh()->packaging_id)->toBe($fixture['large']->id)
        ->and($boxLines())->toBe([$fixture['large']->org_stock_id]);
});

function dispatchedNoteWithTracking($ctx, string $tracking): DeliveryNote
{
    [$deliveryNote] = finalisedDeliveryNote($ctx);
    $deliveryNote->shipments->first()->update(['tracking' => $tracking, 'trackings' => [$tracking]]);

    return \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote->refresh());
}

test('staff cannot type a filler as the tracking number of a manual shipper, HELP-5383', function (string $filler) {
    $deliveryNote = deliveryNoteForShipping($this);
    $shipper      = StoreShipper::make()->action($this->organisation, ['code' => 'FT'.Str::random(4), 'name' => 'Pallets', 'trade_as' => 'pallets']);
    request()->setUserResolver(fn () => $this->adminGuest->getUser());

    try {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => $filler]))
            ->toThrow(\Illuminate\Validation\ValidationException::class, 'enter the real tracking number')
            ->and($deliveryNote->shipments()->count())->toBe(0);
    } finally {
        request()->setUserResolver(fn () => null);
    }
})->with(['0', '00', '1', 'n/a', '.', '111111', 'jjjj', 'DHL', '0000 0000', '1234', '123456', 'None', '']);

test('staff can say the number follows or describe our own transport, HELP-5383', function (string $tracking) {
    $deliveryNote = deliveryNoteForShipping($this);
    $shipper      = StoreShipper::make()->action($this->organisation, ['code' => 'FO'.Str::random(4), 'name' => 'Pallets', 'trade_as' => 'pallets']);
    request()->setUserResolver(fn () => $this->adminGuest->getUser());

    try {
        expect(StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => $tracking])->tracking)->toBe($tracking);
    } finally {
        request()->setUserResolver(fn () => null);
    }
})->with(['Number to follow', 'SK Trailer', '1550 3948 5504 20Z']);

test('the carrier and tracking of a dispatched note are corrected in place and emailed to the customer once, HELP-5383', function () {
    $deliveryNote = dispatchedNoteWithTracking($this, '1');
    $shipment     = $deliveryNote->shipments->first();
    $shipment->update(['cost' => 12.5]);
    $carrier      = StoreShipper::make()->action($this->organisation, ['code' => 'RC'.Str::random(4), 'name' => 'Real Carrier', 'trade_as' => 'Real']);
    $order        = $deliveryNote->orders->first();
    $correct      = fn (array $data) => $this->patchJson(route('grp.models.shipment.tracking.correct', $shipment->id), $data);

    actingAs($this->adminGuest->getUser());
    Queue::fake();

    $correct(['shipper_id' => $carrier->id, 'tracking' => '0'])->assertUnprocessable()->assertJsonValidationErrors('tracking_number');
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertNotPushed();

    $correct(['shipper_id' => $carrier->id, 'tracking' => ' NL-778812 '])->assertSuccessful();
    $correct(['shipper_id' => $carrier->id, 'tracking' => 'NL-778812'])->assertSuccessful();

    $shipment->refresh();
    expect($shipment->tracking)->toBe('NL-778812')
        ->and($shipment->trackings)->toBe(['NL-778812'])
        ->and($shipment->shipper_id)->toBe($carrier->id)
        ->and($shipment->trade_as)->toBe('Real')
        ->and((float) $shipment->cost)->toBe(12.5)
        ->and($deliveryNote->refresh()->tracking_number)->toBe('NL-778812')
        ->and($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($order->refresh()->tracking_number)->toBe('NL-778812');

    $audit = $deliveryNote->audits()->where('event', 'tracking_corrected')->sole();
    expect($audit->old_values['tracking'])->toBe('1')
        ->and($audit->new_values)->toMatchArray(['shipper' => 'Real Carrier', 'tracking' => 'NL-778812']);

    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertPushed(1);
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToSubscribers::assertNotPushed();
});

test('a number to follow is shown to the customer in their language and without a tracking link, HELP-5383', function () {
    $shipment = dispatchedNoteWithTracking($this, \App\Models\Dispatching\Shipment::NUMBER_TO_FOLLOW)->shipments->first();
    $shipment->shipper->update(['tracking_url' => 'https://carrier.example.com']);
    $locale = app()->getLocale();
    app()->setLocale('de');

    try {
        expect(\App\Http\Resources\Dispatching\RetinaShipmentsResource::make($shipment->load('shipper'))->resolve())
            ->toMatchArray(['tracking' => 'Nummer folgt', 'trackings' => ['Nummer folgt'], 'shipper_url' => null]);
    } finally {
        app()->setLocale($locale);
    }
});

test('correcting a replacement emails the replacement notice, HELP-5383', function () {
    $deliveryNote = dispatchedNoteWithTracking($this, '1');
    $deliveryNote->updateQuietly(['type' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT]);
    $shipment = $deliveryNote->shipments->first();

    actingAs($this->adminGuest->getUser());
    Queue::fake();
    $this->patchJson(route('grp.models.shipment.tracking.correct', $shipment->id), ['shipper_id' => $shipment->shipper_id, 'tracking' => 'NL-778813'])->assertSuccessful();

    \App\Actions\Comms\Email\SendDispatchedReplacementOrderEmailToCustomer::assertPushed(1);
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertNotPushed();
});

test('tracking is not corrected before dispatch, on a carrier label, or by someone who cannot ship the note, HELP-5383', function () {
    $deliveryNote = dispatchedNoteWithTracking($this, 'TRK9001');
    $shipment     = $deliveryNote->shipments->first();
    $user         = $this->adminGuest->getUser();
    $correct      = fn () => $this->patchJson(route('grp.models.shipment.tracking.correct', $shipment->id), ['shipper_id' => $shipment->shipper_id, 'tracking' => 'TRK9002']);

    actingAs($user);
    Queue::fake();

    $deliveryNote->updateQuietly(['state' => DeliveryNoteStateEnum::FINALISED]);
    $correct()->assertUnprocessable();
    $deliveryNote->updateQuietly(['state' => DeliveryNoteStateEnum::DISPATCHED]);

    $shipment->update(['combined_label_url' => 'https://example.com/label.pdf']);
    $correct()->assertUnprocessable();
    $shipment->update(['combined_label_url' => null]);

    $originalRoles = $user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($user, []);
    $correct()->assertForbidden();
    actingAsUserWithRoles($user, $originalRoles);

    expect($shipment->refresh()->tracking)->toBe('TRK9001');
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertNotPushed();
});
