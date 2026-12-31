<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 06 Apr 2024 12:33:52 Central Indonesia Time, Bali Office , Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Dispatching\Box\UI\CreateBox;
use App\Actions\Dispatching\Box\UI\EditBox;
use App\Actions\Dispatching\Box\UI\IndexBoxes;
use App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNotes;
use App\Actions\Dispatching\FulfilmentGate\StoreJobOrderFromShortfall;
use App\Actions\Dispatching\PartnerStaging\ReleasePartnerStagingTask;
use App\Actions\Dispatching\PartnerStaging\StagePartnerStock;
use App\Actions\Dispatching\FulfilmentGate\UI\IndexOrdersAtGate;
use App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingCrmDeliveryNoteItems;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingCrmDeliveryNoteItemsStillInPicking;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingDeliveryNoteItems;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexWaitingDeliveryNoteItemsStillInPicking;
use App\Actions\Dispatching\GoodsOut\UI\IndexWarehousePalletReturns;
use App\Actions\Dispatching\GoodsOut\UI\ShowWarehousePalletReturn;
use App\Actions\Dispatching\GoodsOut\UI\ShowWarehouseStoredItemReturn;
use App\Actions\Dispatching\PickedBay\UI\CreatePickedBay;
use App\Actions\Dispatching\PickedBay\UI\EditPickedBay;
use App\Actions\Dispatching\PickedBay\UI\IndexPickedBays;
use App\Actions\Dispatching\PickedBay\UI\ShowPickedBay;
use App\Actions\Dispatching\PickingSession\UI\IndexPickingSessions;
use App\Actions\Dispatching\PickingSession\UI\ShowPickingSession;
use App\Actions\Fulfilment\PickingSession\UI\ShowFulfilmentPickingSession;
use App\Actions\Dispatching\Shipper\UI\CreateShipper;
use App\Actions\Dispatching\Shipper\UI\EditShipper;
use App\Actions\Dispatching\Shipper\UI\IndexShippers;
use App\Actions\Dispatching\Shipper\UI\ShowShipper;
use App\Actions\Dispatching\PackingBench\UI\CreatePackingBench;
use App\Actions\Dispatching\PackingBench\UI\EditPackingBench;
use App\Actions\Dispatching\PackingBench\UI\IndexPackingBenches;
use App\Actions\Dispatching\PrintStation\UI\IndexPrintStations;
use App\Actions\Dispatching\Trolley\UI\CreateTrolley;
use App\Actions\Dispatching\Trolley\UI\EditTrolley;
use App\Actions\Dispatching\Trolley\UI\IndexTrolleys;
use App\Actions\Dispatching\Trolley\UI\ShowTrolley;
use App\Actions\Dispatching\PartnerShipment\ExportPartnerShipmentCustomsInvoice;
use App\Actions\Dispatching\PartnerShipment\StorePartnerShipment;
use App\Actions\Dispatching\PartnerShipment\UI\CreatePartnerShipment;
use App\Actions\Dispatching\PartnerShipment\DispatchPartnerShipment;
use App\Actions\Dispatching\PartnerShipment\ExportPartnerShipmentPackingList;
use App\Actions\Dispatching\PartnerShipment\PutDeliveryNotesOnPartnerShipment;
use App\Actions\Dispatching\PartnerShipment\StorePartnerCustomsInvoices;
use App\Actions\Dispatching\PartnerShipment\UI\IndexPartnerShipments;
use App\Actions\Dispatching\PartnerShipment\UI\ShowPartnerShipment;
use App\Actions\Dispatching\PartnerShipment\VoidPartnerShipment;
use App\Actions\UI\Dispatch\ShowDispatchHub;
use App\Actions\UI\Dispatch\ShowDispatchReports;
use App\Http\Middleware\EnsurePrintStationsAreAvailable;
use Illuminate\Support\Facades\Route;

Route::get('/', ShowDispatchHub::class)->name('backlog');
Route::get('/reports', ShowDispatchReports::class)->name('reports');

Route::prefix('consolidated')->as('partner_shipments.')->group(function () {
    Route::get('', IndexPartnerShipments::class)->name('index');
    Route::post('put-on', PutDeliveryNotesOnPartnerShipment::class)->name('put_on');
    Route::get('partner/{orgPartner}/create', CreatePartnerShipment::class)->name('create');
    Route::post('partner/{orgPartner}', StorePartnerShipment::class)->name('store');
    Route::get('{partnerShipment}', ShowPartnerShipment::class)->name('show');
    Route::get('{partnerShipment}/packing-list', ExportPartnerShipmentPackingList::class)->name('packing_list');
    Route::post('{partnerShipment}/customs-invoices', StorePartnerCustomsInvoices::class)->name('customs');
    Route::patch('{partnerShipment}/dispatch', DispatchPartnerShipment::class)->name('dispatch');
    Route::patch('{partnerShipment}/void', VoidPartnerShipment::class)->name('void');
});
Route::get('customs-invoices/{partnerCustomsInvoice}/xlsx', ExportPartnerShipmentCustomsInvoice::class)->name('customs_invoices.export');
Route::get('/gate', IndexOrdersAtGate::class)->name('gate');
Route::post('/partner-staging/stage', StagePartnerStock::class)->name('partner_staging.stage');
Route::post('/partner-staging/release', ReleasePartnerStagingTask::class)->name('partner_staging.release');
Route::post('/gate/job-order', StoreJobOrderFromShortfall::class)->name('gate.job_order');

Route::get('/waiting_items', IndexWaitingDeliveryNoteItems::class)->name('waiting_items');
Route::get('/waiting_items/shop/{shopType}', [IndexWaitingDeliveryNoteItems::class, 'inShopTypes'])->name('waiting_items.shop');

Route::get('/waiting_items_still_picking', IndexWaitingDeliveryNoteItemsStillInPicking::class)->name('waiting_items_still_picking');
Route::get('/waiting_items_still_picking/shop/{shopType}', [IndexWaitingDeliveryNoteItemsStillInPicking::class, 'inShopTypes'])->name('waiting_items_still_picking.shop');

Route::get('/waiting_crm_items', IndexWaitingCrmDeliveryNoteItems::class)->name('waiting_crm_items');
Route::get('/waiting_crm_items/shop/{shopType}', [IndexWaitingCrmDeliveryNoteItems::class, 'inShopTypes'])->name('waiting_crm_items.shop');

Route::get('/waiting_crm_items_still_picking', IndexWaitingCrmDeliveryNoteItemsStillInPicking::class)->name('waiting_crm_items_still_picking');
Route::get('/waiting_crm_items_still_picking/shop/{shopType}', [IndexWaitingCrmDeliveryNoteItemsStillInPicking::class, 'inShopTypes'])->name('waiting_crm_items_still_picking.shop');

Route::get('/delivery-notes', IndexDeliveryNotes::class)->name('delivery-notes');
Route::get('/delivery-notes/shop/{shopType}', [IndexDeliveryNotes::class, 'inShopTypes'])->name('delivery-notes.shop');

Route::get('/delivery-notes/unassigned', [IndexDeliveryNotes::class, 'unassigned'])->name('unassigned.delivery-notes');
Route::get('/delivery-notes/unassigned/shop/{shopType}', [IndexDeliveryNotes::class, 'unassignedShopTypes'])->name('unassigned.delivery-notes.shop');

Route::get('/delivery-notes/queued', [IndexDeliveryNotes::class, 'queued'])->name('queued.delivery-notes');
Route::get('/delivery-notes/queued/shop/{shopType}', [IndexDeliveryNotes::class, 'queuedShopTypes'])->name('queued.delivery-notes.shop');

Route::get('/delivery-notes/handling', [IndexDeliveryNotes::class, 'handling'])->name('handling.delivery-notes');
Route::get('/delivery-notes/handling/shop/{shopType}', [IndexDeliveryNotes::class, 'handlingShopTypes'])->name('handling.delivery-notes.shop');

Route::get('/delivery-notes/handling-blocked', [IndexDeliveryNotes::class, 'handlingBlocked'])->name('handling-blocked.delivery-notes');
Route::get('/delivery-notes/handling-blocked/shop/{shopType}', [IndexDeliveryNotes::class, 'handlingBlockedShopTypes'])->name('handling-blocked.delivery-notes.shop');

Route::get('/delivery-notes/picked', [IndexDeliveryNotes::class, 'picked'])->name('picked.delivery-notes');
Route::get('/delivery-notes/picked/shop/{shopType}', [IndexDeliveryNotes::class, 'pickedShopTypes'])->name('picked.delivery-notes.shop');

Route::get('/delivery-notes/packing', [IndexDeliveryNotes::class, 'packing'])->name('packing.delivery-notes');
Route::get('/delivery-notes/packing/shop/{shopType}', [IndexDeliveryNotes::class, 'packingShopTypes'])->name('packing.delivery-notes.shop');

Route::get('/delivery-notes/packed', [IndexDeliveryNotes::class, 'packed'])->name('packed.delivery-notes');
Route::get('/delivery-notes/packed/shop/{shopType}', [IndexDeliveryNotes::class, 'packedShopTypes'])->name('packed.delivery-notes.shop');

Route::get('/delivery-notes/finalised', [IndexDeliveryNotes::class, 'finalised'])->name('finalised.delivery-notes');
Route::get('/delivery-notes/finalised/shop/{shopType}', [IndexDeliveryNotes::class, 'finalisedShopTypes'])->name('finalised.delivery-notes.shop');

Route::get('/delivery-notes/in-warehouse', [IndexDeliveryNotes::class, 'inWarehouse'])->name('in_warehouse.delivery-notes');
Route::get('/delivery-notes/in-warehouse/shop/{shopType}', [IndexDeliveryNotes::class, 'inWarehouseShopTypes'])->name('in_warehouse.delivery-notes.shop');

Route::get('/delivery-notes/dispatched', [IndexDeliveryNotes::class, 'dispatched'])->name('dispatched.delivery-notes');
Route::get('/delivery-notes/dispatched/shop/{shopType}', [IndexDeliveryNotes::class, 'dispatchedShopTypes'])->name('dispatched.delivery-notes.shop');

Route::get('/delivery-notes/dispatched-today', [IndexDeliveryNotes::class, 'dispatchedToday'])->name('dispatched_today.delivery-notes');
Route::get('/delivery-notes/dispatched-today/shop/{shopType}', [IndexDeliveryNotes::class, 'dispatchedTodayShopTypes'])->name('dispatched_today.delivery-notes.shop');

Route::get('/delivery-notes/{deliveryNote}', [ShowDeliveryNote::class, 'inWarehouse'])->name('delivery_notes.show');

Route::get('returns', IndexWarehousePalletReturns::class)->name('pallet-returns.index');
Route::get('returns/confirmed', [IndexWarehousePalletReturns::class, 'inWarehouseConfirmed'])->name('pallet-returns.confirmed.index');
Route::get('returns/picking', [IndexWarehousePalletReturns::class, 'inWarehousePicking'])->name('pallet-returns.picking.index');
Route::get('returns/picked', [IndexWarehousePalletReturns::class, 'inWarehousePicked'])->name('pallet-returns.picked.index');
Route::get('returns/dispatched', [IndexWarehousePalletReturns::class, 'inWarehouseDispatched'])->name('pallet-returns.dispatched.index');
Route::get('returns/cancelled', [IndexWarehousePalletReturns::class, 'inWarehouseCancelled'])->name('pallet-returns.cancelled.index');
Route::get('returns/{palletReturn}', ShowWarehousePalletReturn::class)->name('pallet-returns.show');
Route::get('return-stored-items/{palletReturn}', ShowWarehouseStoredItemReturn::class)->name('pallet-return-with-stored-items.show');

Route::get('shippers/current', IndexShippers::class)->name('shippers.current.index');
Route::get('shippers/inactive', [IndexShippers::class, 'inInactive'])->name('shippers.inactive.index');
Route::get('shippers/create', CreateShipper::class)->name('shippers.create');
Route::get('shippers/{shipper}', ShowShipper::class)->name('shippers.show');
Route::get('shippers/{shipper}/edit', EditShipper::class)->name('shippers.edit');

Route::get('boxes', IndexBoxes::class)->name('boxes.index');
Route::get('boxes/create', CreateBox::class)->name('boxes.create');
Route::get('boxes/{box}/edit', EditBox::class)->name('boxes.edit')->withoutScopedBindings();
Route::get('picking-sessions', IndexPickingSessions::class)->name('picking_sessions.index');
Route::get('picking-sessions/in-process', [IndexPickingSessions::class, 'InProcess'])->name('picking_sessions.in_process');
Route::get('picking-sessions/picking', [IndexPickingSessions::class, 'Picking'])->name('picking_sessions.picking');
Route::get('picking-sessions/waiting', [IndexPickingSessions::class, 'Waiting'])->name('picking_sessions.waiting');
Route::get('picking-sessions/picked', [IndexPickingSessions::class, 'Picked'])->name('picking_sessions.picked');
Route::get('picking-sessions/packed', [IndexPickingSessions::class, 'Packed'])->name('picking_sessions.packed');
Route::get('picking-sessions/fulfilment/{pickingSession}', ShowFulfilmentPickingSession::class)->name('picking_sessions.fulfilment.show');
Route::get('picking-sessions/{pickingSession}', ShowPickingSession::class)->name('picking_sessions.show');

Route::prefix('trolleys')->as('trolleys.')->group(function () {
    Route::get('', IndexTrolleys::class)->name('index');
    Route::get('create', CreateTrolley::class)->name('create');
    Route::get('{trolley}', ShowTrolley::class)->name('show');
    Route::get('{trolley}/edit', EditTrolley::class)->name('edit');
});

Route::prefix('picked-bays')->as('picked_bays.')->group(function () {
    Route::get('', IndexPickedBays::class)->name('index');
    Route::get('create', CreatePickedBay::class)->name('create');
    Route::get('{pickedBay}', ShowPickedBay::class)->name('show');
    Route::get('{pickedBay}/edit', EditPickedBay::class)->name('edit');
});

Route::prefix('packing-benches')->as('packing_benches.')->group(function () {
    Route::get('', IndexPackingBenches::class)->name('index');
    Route::get('create', CreatePackingBench::class)->name('create');
    Route::get('{packingBench}/edit', EditPackingBench::class)->name('edit');
});

Route::get('print-stations', IndexPrintStations::class)->name('print_stations.index')->middleware(EnsurePrintStationsAreAvailable::class);
