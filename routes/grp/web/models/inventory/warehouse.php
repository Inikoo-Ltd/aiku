<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 02 Dec 2024 15:57:14 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Dispatching\BatchCode\DeleteBatchCode;
use App\Http\Middleware\EnsureNotHandledInAurora;
use App\Actions\Dispatching\BatchCode\ImportBatchCodes;
use App\Actions\Dispatching\BatchCode\StoreBatchCode;
use App\Actions\Dispatching\BatchCode\UpdateBatchCode;
use App\Actions\Dispatching\PickedBay\DeletePickedBay;
use App\Actions\Dispatching\PickedBay\StorePickedBay;
use App\Actions\Dispatching\PickedBay\UpdatePickedBay;
use App\Actions\Dispatching\PickingSession\AddDeliveryNotesToPickingSession;
use App\Actions\Dispatching\PickingSession\RemoveDeliveryNotesFromPickingSession;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\PickingSession\UndoWaitingPickingSession;
use App\Actions\Dispatching\PickingSession\UpdatePickingSession;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dispatching\Shipper\UpdateShipper;
use App\Actions\Dispatching\PackingBench\DeletePackingBench;
use App\Actions\Dispatching\PackingBench\StorePackingBench;
use App\Actions\Dispatching\PrintStation\StorePrintStation;
use App\Actions\Dispatching\PackingBench\UpdatePackingBench;
use App\Actions\Dispatching\Trolley\DeleteTrolley;
use App\Actions\Dispatching\Trolley\StoreTrolley;
use App\Actions\Fulfilment\PickingSession\StoreFulfilmentPickingSession;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturnsShipments;
use App\Actions\Fulfilment\PalletReturn\Json\GetPalletReturnsShipperPlan;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPalletReturnsBatchLabels;
use App\Actions\Dispatching\Trolley\AttachTrolleyToPickingSession;
use App\Actions\Dispatching\Trolley\DetachTrolleyFromPickingSession;
use App\Actions\Fulfilment\PickingSession\StartPickFulfilmentPickingSession;
use App\Actions\Fulfilment\PickingSession\AddPalletReturnsToPickingSession;
use App\Actions\Fulfilment\PickingSession\RemovePalletReturnsFromPickingSession;
use App\Actions\Fulfilment\Pallet\UpdatePalletLocation;
use App\Actions\GoodsIn\UnidentifiedReturn\StoreUnidentifiedReturn;
use App\Actions\Inventory\Location\ImportLocation;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\Warehouse\DeleteWarehouse;
use App\Actions\Inventory\Warehouse\StoreWarehouse;
use App\Actions\Inventory\Warehouse\UpdateWarehouse;
use App\Actions\Inventory\Warehouse\UpdateWarehouseLowStockThreshold;
use App\Actions\Inventory\Warehouse\UpdateWarehouseProductionMaterialSettings;
use App\Actions\Inventory\Warehouse\UpdateWarehouseAutoDisassociateEmptyLocations;
use App\Actions\Inventory\WarehouseArea\ImportWarehouseArea;
use App\Actions\Inventory\WarehouseArea\StoreWarehouseArea;
use App\Actions\Inventory\Location\BulkDeleteLocations;
use App\Http\Middleware\EnsurePrintStationsAreAvailable;
use Illuminate\Support\Facades\Route;

Route::post('organisation/{organisation:id}/warehouse', StoreWarehouse::class)->name('warehouse.store');
Route::name('warehouse.')->prefix('warehouse/{warehouse:id}')->group(function () {
    Route::patch('', UpdateWarehouse::class)->name('update');
    Route::patch('low-stock-threshold', UpdateWarehouseLowStockThreshold::class)->name('low_stock_threshold.update');
    Route::patch('production-material-settings', UpdateWarehouseProductionMaterialSettings::class)->name('production_material_settings.update');
    Route::patch('auto-disassociate-empty-locations', UpdateWarehouseAutoDisassociateEmptyLocations::class)->name('auto_disassociate_empty_locations.update');
    Route::post('area', StoreWarehouseArea::class)->name('warehouse_area.store');
    Route::post('area/upload', [ImportWarehouseArea::class, 'inWarehouse'])->name('warehouse-areas.upload');
    Route::post('location/upload', [ImportLocation::class, 'inWarehouse'])->name('location.upload');
    Route::post('location', [StoreLocation::class, 'inWarehouse'])->name('location.store');
    Route::delete('locations', BulkDeleteLocations::class)->name('locations.bulk_delete');
    Route::patch('location/{pallet:id}', [UpdatePalletLocation::class, 'inWarehouse'])->name('pallets.location.update');
    Route::delete('', DeleteWarehouse::class)->name('delete');
    Route::post('picking-session', StorePickingSession::class)->name('picking_session.store')->middleware(EnsureNotHandledInAurora::class);
    Route::post('queued-picking-session', [StorePickingSession::class, 'inQueued'])->name('queued_picking_session.store')->middleware(EnsureNotHandledInAurora::class);
    Route::post('fulfilment-picking-session', StoreFulfilmentPickingSession::class)->name('fulfilment_picking_session.store');
    Route::patch('fulfilment-picking-session/{pickingSession:id}/start-picking', StartPickFulfilmentPickingSession::class)->name('fulfilment_picking_session.start_picking')->withoutScopedBindings();
    Route::post('pallet-returns/shipments', StorePalletReturnsShipments::class)->name('pallet_returns.shipments.store');
    Route::get('pallet-returns/shipper-plan', GetPalletReturnsShipperPlan::class)->name('pallet_returns.shipper_plan');
    Route::get('pallet-returns/labels-pdf', PdfPalletReturnsBatchLabels::class)->name('pallet_returns.labels.pdf');

    Route::post('trolleys', StoreTrolley::class)->name('trolleys.store');

    Route::post('unidentified-return', StoreUnidentifiedReturn::class)->name('unidentified_return.store');

    Route::post('picked-bays', [StorePickedBay::class, 'inWarehouse'])->name('picked_bays.store');
    Route::patch('picked-bays/{pickedBay:id}', UpdatePickedBay::class)->name('picked_bays.update')->withoutScopedBindings();
    Route::post('print-stations', StorePrintStation::class)->name('print_stations.store')->middleware(EnsurePrintStationsAreAvailable::class);
    Route::post('packing-benches', [StorePackingBench::class, 'inWarehouse'])->name('packing_benches.store');
    Route::patch('packing-benches/{packingBench:id}', UpdatePackingBench::class)->name('packing_benches.update')->withoutScopedBindings();
});

Route::delete('picked-bays/{pickedBay:id}', DeletePickedBay::class)->name('picked_bays.delete');
Route::delete('trolleys/{trolley:id}', DeleteTrolley::class)->name('trolleys.delete');
Route::delete('packing-benches/{packingBench:id}', DeletePackingBench::class)->name('packing_benches.delete');

Route::patch('picking-session/{pickingSession:id}', UpdatePickingSession::class)->name('picking_session.update')->withoutScopedBindings();
Route::patch('picking-session/{pickingSession:id}/start-picking', StartPickPickingSession::class)->name('picking_session.start_picking')->withoutScopedBindings();
Route::patch('picking-session/{pickingSession:id}/undo-waiting', UndoWaitingPickingSession::class)->name('picking_session.undo_waiting')->withoutScopedBindings();
Route::patch('picking-session/{pickingSession:id}/add-delivery-notes', AddDeliveryNotesToPickingSession::class)->name('picking_session.add_delivery_notes')->withoutScopedBindings()->middleware(EnsureNotHandledInAurora::class);
Route::patch('picking-session/{pickingSession:id}/remove-delivery-notes', RemoveDeliveryNotesFromPickingSession::class)->name('picking_session.remove_delivery_notes')->withoutScopedBindings();
Route::patch('picking-session/{pickingSession:id}/add-pallet-returns', AddPalletReturnsToPickingSession::class)->name('picking_session.add_pallet_returns')->withoutScopedBindings();
Route::patch('picking-session/{pickingSession:id}/remove-pallet-returns', RemovePalletReturnsFromPickingSession::class)->name('picking_session.remove_pallet_returns')->withoutScopedBindings();
Route::patch('picking-session/{pickingSession:id}/attach-trolley/{trolley:id}', AttachTrolleyToPickingSession::class)->name('picking_session.trolleys.attach')->withoutScopedBindings();
Route::patch('picking-session/{pickingSession:id}/detach-trolley/{trolley:id}', DetachTrolleyFromPickingSession::class)->name('picking_session.trolleys.detach')->withoutScopedBindings();

Route::post('warehouse/{warehouse:id}/batch-code', StoreBatchCode::class)->name('warehouse.batch_code.store');
Route::post('warehouse/{warehouse:id}/batch-code/upload', [ImportBatchCodes::class, 'inWarehouse'])->name('warehouse.batch_codes.upload')->withoutScopedBindings();
Route::patch('batch-code/{batchCode:id}', UpdateBatchCode::class)->name('batch_code.update')->withoutScopedBindings();
Route::delete('batch-code/{batchCode:id}', DeleteBatchCode::class)->name('batch_code.delete')->withoutScopedBindings();

Route::post('organisation/{organisation:id}/shipper', StoreShipper::class)->name('shipper.store');
Route::patch('organisation/{organisation:id}/shipper/{shipper}', UpdateShipper::class)->name('shipper.update');
