<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 29 Aug 2024 00:18:41 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts;
use App\Actions\Dispatching\DeliveryNote\SaveDeliveryNoteShippingFieldsAndRetryStoreShipping;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNotePackaging;
use App\Actions\Dispatching\DeliveryNoteLeaflet\PrintDeliveryNoteLeaflet;
use App\Actions\Dispatching\DeliveryNoteLeaflet\PrintDeliveryNoteLeafletInBrowser;
use App\Actions\Dispatching\DeliveryNoteLeaflet\PullDeliveryNoteLeafletMediaFromPreference;
use App\Actions\Dispatching\DeliveryNoteLeaflet\PrintDeliveryNoteLeaflets;
use App\Http\Middleware\EnsureDeliveryNoteNotCancelled;
use App\Http\Middleware\EnsureNotHandledInAurora;
use App\Actions\Dispatching\DeliveryNote\UI\ExportDeliveryNoteTariffCodes;
use App\Actions\Dispatching\DeliveryNote\CustomsExport\ExportDeliveryNoteCustomsItems;
use App\Actions\Dispatching\DeliveryNote\CustomsExport\PreviewDeliveryNoteCustomsItems;
use App\Actions\Dispatching\DeliveryNote\UndispatchDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNoteDeliveryAddress;
use App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseAndDispatchDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\PickDeliveryNoteAsEmployee;
use App\Actions\Dispatching\DeliveryNote\UpdateState\SetAsPickedWithPickingBaysDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartHandlingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartHandlingWithTrolleyDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UndoPackingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UndoSetAsPickedDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UndoWaitingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UnpackDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\AutoFinishWaitingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\SetDeliveryNoteCollection;
use App\Actions\Dispatching\DeliveryNote\SkipDeliveryNoteBoxPackingList;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToHandlingBlocked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToInQueue;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToUnassigned;
use App\Actions\Dispatching\PickedBay\ChangePickingBaysDeliveryNote;
use App\Actions\Dispatching\Shipment\StoreShipmentFromFaire;
use App\Actions\Dispatching\Shipment\UI\CreateShipmentInDeliveryNoteInWarehouse;
use App\Actions\Dispatching\Trolley\AttachTrolleyToDeliveryNote;
use App\Actions\Dispatching\Trolley\ChangeTrolleyDeliveryNote;
use App\Actions\Dispatching\Trolley\DetachTrolleyFromDeliveryNote;
use App\Actions\Dispatching\Trolley\SyncDeliveryNoteTrolleys;
use App\Actions\Dropshipping\Tiktok\Order\ProcessTiktokOrderShipment;
use App\Actions\GoodsIn\ReturnDeliveryNote\ProcessReturnDeliveryNote;
use Illuminate\Support\Facades\Route;

Route::name('delivery_note.')->prefix('delivery-note/{deliveryNote:id}')->middleware([EnsureNotHandledInAurora::class, EnsureDeliveryNoteNotCancelled::class])->group(function () {
    Route::name('return.')->prefix('return')->group(function () {
        Route::patch('process', ProcessReturnDeliveryNote::class)->name('process');
    });

    Route::get('tariff-codes/export', ExportDeliveryNoteTariffCodes::class)->name('tariff_codes.export');
    Route::post('customs-items/export', ExportDeliveryNoteCustomsItems::class)->name('customs_items.export');
    Route::post('customs-items/preview', PreviewDeliveryNoteCustomsItems::class)->name('customs_items.preview');

    Route::patch('update', UpdateDeliveryNote::class)->name('update');
    Route::patch('update-packaging', UpdateDeliveryNotePackaging::class)->name('update_packaging');
    Route::post('print-leaflets', PrintDeliveryNoteLeaflets::class)->name('leaflets.print');
    Route::patch('update-address', UpdateDeliveryNoteDeliveryAddress::class)->name('update_address');
    Route::patch('update-shipping-fields-retry-store-shipping/{shipper:id}', SaveDeliveryNoteShippingFieldsAndRetryStoreShipping::class)
        ->name('update_shipping_fields_retry_store_shipping')->withoutScopedBindings();

    Route::post('shipment-from-warehouse', CreateShipmentInDeliveryNoteInWarehouse::class)->name('shipment.store');
    Route::post('shipment-from-tiktok', ProcessTiktokOrderShipment::class)->name('shipment.store_tiktok');
    Route::post('shipment-from-faire', StoreShipmentFromFaire::class)->name('shipment.store_faire');
    Route::patch('employee-pick', PickDeliveryNoteAsEmployee::class)->name('employee.pick');
    Route::patch('trolleys', SyncDeliveryNoteTrolleys::class)->name('trolleys.sync');

    Route::patch('attach-trolley/{trolley:id}', AttachTrolleyToDeliveryNote::class)->name('trolleys.attach')->withoutScopedBindings();
    Route::patch('detach-trolley/{trolley:id}', DetachTrolleyFromDeliveryNote::class)->name('trolleys.detach');
    Route::patch('skip-box-packing-list', SkipDeliveryNoteBoxPackingList::class)->name('box_packing_list.skip');
    Route::patch('collection', SetDeliveryNoteCollection::class)->name('collection.set');


    Route::name('state.')->prefix('state')->group(function () {
        Route::patch('in-queue/{user:id}', UpdateDeliveryNoteStateToInQueue::class)->name('in_queue')->withoutScopedBindings();
        Route::patch('remove-picker', UpdateDeliveryNoteStateToUnassigned::class)->name('remove-picker');
        Route::patch('handling', StartHandlingDeliveryNote::class)->name('handling');
        Route::patch('handling-with-trolley', StartHandlingWithTrolleyDeliveryNote::class)->name('handling_with_trolley');
        Route::patch('change-trolley', ChangeTrolleyDeliveryNote::class)->name('change_trolley');
        Route::patch('handling-blocked', UpdateDeliveryNoteStateToHandlingBlocked::class)->name('handling_blocked');
        Route::patch('packing', StartPackingDeliveryNote::class)->name('packing');
        Route::patch('unpacked', UnpackDeliveryNote::class)->name('unpacked');
        Route::patch('undo-packing', UndoPackingDeliveryNote::class)->name('undo_packing');
        Route::patch('undo-set-as-picked', UndoSetAsPickedDeliveryNote::class)->name('undo_set_as_picked');
        Route::patch('auto-finish-waiting', AutoFinishWaitingDeliveryNote::class)->name('auto_finish_waiting');
        Route::patch('undo-waiting', UndoWaitingDeliveryNote::class)->name('undo_waiting');
        Route::patch('put-back-incomplete-sets', PutBackIncompleteSetParts::class)->name('put_back_incomplete_sets');

        Route::patch('packed', UpdateDeliveryNoteStatePacked::class)->name('packed');
        Route::patch('set-as-picked-with-picked-bay', SetAsPickedWithPickingBaysDeliveryNote::class)->name('set_as_picked_with_picked_bay');
        Route::patch('change-picked-bay', ChangePickingBaysDeliveryNote::class)->name('change_picked_bay');
        Route::patch('finalised', FinaliseDeliveryNote::class)->name('finalised');
        Route::patch('dispatched', DispatchDeliveryNote::class)->name('dispatched');
        Route::patch('rollback', UndispatchDeliveryNote::class)->name('rollback');
        Route::patch('finalise-and-dispatch', FinaliseAndDispatchDeliveryNote::class)->name('finalise_and_dispatch');
        Route::patch('cancel', CancelDeliveryNote::class)->name('cancel');
    });
});

Route::post('delivery-note-leaflet/{deliveryNoteLeaflet:id}/print', PrintDeliveryNoteLeaflet::class)->name('delivery_note_leaflet.print');
Route::post('delivery-note-leaflet/{deliveryNoteLeaflet:id}/print-in-browser', PrintDeliveryNoteLeafletInBrowser::class)->name('delivery_note_leaflet.print_in_browser');
Route::patch('delivery-note-leaflet/{deliveryNoteLeaflet:id}/pull-media', PullDeliveryNoteLeafletMediaFromPreference::class)->name('delivery_note_leaflet.pull_media');
