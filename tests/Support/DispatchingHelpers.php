<?php

/*
 * Author Louis Perez
 * Created on 13-11-2026-15h-05m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace Tests\Feature;

use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartHandlingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToInQueue;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\Packing\StorePacking;
use App\Actions\Dispatching\Picking\SetAsWaitingWarehouse;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\Stock\UpdateStock;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Goods\Stock;
use App\Models\Helpers\Address;
use App\Models\HumanResources\Employee;
use App\Models\Inventory\Location;
use App\Models\Ordering\Transaction;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/HeldStatisticsQueue.php';

function makeDeliveryNote($ctx): DeliveryNote
{
    return StoreDeliveryNote::make()->action($ctx->order, [
        'reference'        => 'DN'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $ctx->warehouse->id,
    ]);
}

function freshSubmittedOrder($ctx)
{
    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($ctx->customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $ctx->customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ]);
    StoreTransaction::make()->action($order, $ctx->product->historicAsset, Transaction::factory()->definition());

    return SubmitOrder::make()->action($order);
}

function giveParcelDimensions(DeliveryNote $deliveryNote): void
{
    $deliveryNote->update(['parcels' => [['weight' => 1, 'dimensions' => [30, 20, 10]]]]);
}

function handlingDeliveryNoteWithPicking($ctx, int $pickedQuantity = 10): array
{
    $order        = freshSubmittedOrder($ctx);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $ctx->warehouse->id]);
    $deliveryNote->deliveryNoteItems()->delete();

    $stock       = StoreStock::make()->action($ctx->group, Stock::factory()->definition());
    $stock       = UpdateStock::make()->action($stock, ['state' => StockStateEnum::ACTIVE]);
    $orgStock    = StoreOrgStock::make()->action($ctx->organisation, $stock);
    $transaction = $order->transactions()->where('is_follow_on', false)->orderBy('id')->first();

    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 10,
    ]);

    $deliveryNote = UpdateDeliveryNoteStateToInQueue::make()->action($deliveryNote, $ctx->user);
    $deliveryNote = StartHandlingDeliveryNote::make()->action($deliveryNote, $ctx->user);

    $location         = StoreLocation::make()->action($ctx->warehouse, Location::factory()->definition());
    $locationOrgStock = StoreLocationOrgStock::make()->action(
        orgStock: $deliveryNoteItem->orgStock,
        location: $location,
        modelData: ['quantity' => 100, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );

    StorePicking::make()->action($deliveryNoteItem, $ctx->user, [
        'picker_user_id'        => $ctx->user->id,
        'location_org_stock_id' => $locationOrgStock->id,
        'quantity'              => $pickedQuantity,
    ]);

    return [$deliveryNote->refresh(), $deliveryNoteItem->refresh()];
}

function finalisedDeliveryNote($ctx): array
{
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($ctx);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $ctx->user);
    giveParcelDimensions($item->deliveryNote);
    StorePacking::make()->action($item->refresh(), $ctx->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $ctx->user);

    $shipper = StoreShipper::make()->action($ctx->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());

    return [$deliveryNote->refresh(), $item->refresh()];
}

function apiShipper($ctx, string $apiShipper)
{
    return StoreShipper::make()->action($ctx->organisation, [
        'code'        => strtoupper(Str::random(5)),
        'name'        => $apiShipper.' carrier',
        'trade_as'    => $apiShipper,
        'api_shipper' => $apiShipper,
    ]);
}

function deliveryNoteForShipping($ctx): DeliveryNote
{
    $deliveryNote = makeDeliveryNote($ctx);
    $deliveryNote->update([
        'parcels' => [
            ['weight' => 2, 'dimensions' => [10, 20, 30]],
        ],
    ]);

    return $deliveryNote->refresh();
}

function setUpDispatchingTest($ctx): void
{
    holdStatisticsUntilTheTestEnds($ctx);

    list(
        $ctx->organisation,
        $ctx->user,
        $ctx->shop
    ) = createShop();

    $ctx->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::B2B]);

    $ctx->group      = $ctx->organisation->group;
    $ctx->adminGuest = createAdminGuest($ctx->group);

    $ctx->warehouse = createWarehouse();

    list(
        $ctx->tradeUnit,
        $ctx->product
    ) = createProduct($ctx->shop);

    $product2 = $ctx->shop->products()->whereKeyNot($ctx->product->id)->orderBy('id')->first();

    if (!$product2) {
        $productData = array_merge(
            Product::factory()->definition(),
            [
                'trade_units' => [
                    [
                        'id'       => $ctx->tradeUnit[0]->id,
                        'quantity' => 2
                    ]
                ],
                'price'       => 200,
            ]
        );
        $product2    = StoreProduct::make()->action(
            $ctx->product->family,
            $productData
        );

        $product2 = UpdateProduct::make()->action(
            $product2,
            [
                'state' => ProductStateEnum::ACTIVE,
            ]
        );
    }

    $ctx->product2 = $product2;

    $ctx->customer = createCustomer($ctx->shop);
    $ctx->order    = createOrder($ctx->customer, $ctx->product);

    if ($ctx->order->state == OrderStateEnum::CREATING) {
        $ctx->order = SubmitOrder::make()->action($ctx->order);
    }

    if (!isset($ctx->employee)) {
        $employeeData                  = Employee::factory()->definition();
        $employeeData['alias']         = Str::random(6);
        $employeeData['worker_number'] .= Str::random(6);

        $ctx->employee = StoreEmployee::make()->action($ctx->organisation, $employeeData);
    }

    Config::set("inertia.pages.paths", [resource_path("js/Pages/Grp")]);
    actingAs($ctx->adminGuest->getUser());
}

function makeOrgStock($ctx)
{
    $stock = StoreStock::make()->action($ctx->group, Stock::factory()->definition());
    $stock = UpdateStock::make()->action($stock, ['state' => StockStateEnum::ACTIVE]);

    return StoreOrgStock::make()->action($ctx->organisation, $stock);
}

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
