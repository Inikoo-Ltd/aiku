<?php

/*
 * Author Louis Perez
 * Created on 05-11-2026-15h-29m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

use App\Actions\Api\Group\Auth\GetMobilePermissions;
use App\Actions\Api\Group\Auth\DeleteMobilePushToken;
use App\Actions\Api\Group\Auth\UpdateMobilePushToken;
use App\Actions\Api\Group\Inbox\GetMobileInboxUnreadCount;
use App\Actions\Api\Group\Inbox\IndexMobileInbox;
use App\Actions\Api\Group\Inbox\MarkAllMobileInboxNotificationsAsRead;
use App\Actions\Api\Group\Inbox\MarkMobileInboxNotificationAsRead;
use App\Actions\Api\Group\Inbox\MarkMobileInboxNotificationAsUnread;
use App\Actions\Api\Group\Chat\IndexMobileStaffMessages;
use App\Actions\Api\Group\Chat\OpenMobileDeliveryNoteChat;
use App\Actions\Api\Group\Chat\OpenMobilePickingSessionChat;
use App\Actions\Api\Group\Chat\SendMobileStaffMessage;
use App\Actions\Api\Group\Verba\GetMobileVerbaSettings;
use App\Actions\Api\Group\Verba\IndexMobileVerbaSlackChannels;
use App\Actions\Api\Group\Verba\IndexMobileVerbaSlackMessages;
use App\Actions\Api\Group\Verba\UpdateMobileVerbaPresence;
use App\Actions\Api\Group\Verba\UpdateMobileVerbaSettings;
use App\Actions\Chat\Staff\Meeting\JoinStaffMeeting;
use App\Actions\Helpers\Ticket\Json\SearchTicketsToLink;
use App\Actions\Helpers\WritingQuality\PolishWriting;
use App\Actions\Tasks\Json\GetStaffTaskOptions;
use App\Actions\Tasks\StoreStaffTask;
use App\Actions\Api\Group\Auth\GetMobileAppVersion;
use App\Actions\Api\Group\Auth\LoginMobileApp;
use App\Actions\Api\Group\Auth\LogoutMobileApp;
use App\Actions\Api\Group\Auth\ResetMobilePassword;
use App\Actions\Api\Group\Auth\SendMobilePasswordResetCode;
use App\Actions\Api\Group\Auth\UpdateMobilePassword;
use App\Actions\Api\Group\Clocking\CancelMobileAttendanceAdjustment;
use App\Actions\Api\Group\Clocking\DownloadMobileClockingAttachment;
use App\Actions\Api\Group\Clocking\GetMobileAttendanceAdjustments;
use App\Actions\Api\Group\Clocking\GetMobileClocking;
use App\Actions\Api\Group\Clocking\GetMobileClockingCalendar;
use App\Actions\Api\Group\Clocking\GetMobileLeaves;
use App\Actions\Api\Group\Clocking\GetMobileOvertimeRequests;
use App\Actions\Api\Group\Clocking\GetMobileTimesheets;
use App\Actions\Api\Group\Clocking\StoreMobileAttendanceAdjustment;
use App\Actions\Api\Group\Clocking\StoreMobileLeave;
use App\Actions\Api\Group\Clocking\StoreMobileOvertimeRequest;
use App\Actions\Api\Group\Clocking\UpdateMobileClockingNotes;
use App\Actions\Api\Group\Clocking\UpdateMobileLeave;
use App\Actions\Api\Group\Clocking\UpdateMobileOvertimeRequest;
use App\Actions\Api\Group\GetMobileProfile;
use App\Actions\Api\Group\StoreMobileTicket;
use App\Actions\Api\Group\GetMobileRealtime;
use App\Actions\Api\Group\AuthorizeMobileBroadcastChannel;
use App\Actions\Api\Group\UpdateMobileProfileLanguage;
use App\Actions\Api\Group\GetMobileWarehouses;
use App\Actions\Api\Group\GoodsIn\CheckAllMobileStockDeliveryItems;
use App\Actions\Api\Group\GoodsIn\CheckMobileStockDeliveryItem;
use App\Actions\Api\Group\GoodsIn\DamageMobileReturnItem;
use App\Actions\Api\Group\GoodsIn\DeleteMobileReturnPut;
use App\Actions\Api\Group\GoodsIn\DeleteMobileStockDeliveryPlacement;
use App\Actions\Api\Group\GoodsIn\GetMobileGoodsInHub;
use App\Actions\Api\Group\GoodsIn\IndexMobileReturns;
use App\Actions\Api\Group\GoodsIn\IndexMobileStockDeliveries;
use App\Actions\Api\Group\GoodsIn\NotReturnMobileReturnItem;
use App\Actions\Api\Group\GoodsIn\PlaceAllMobileStockDeliveryItem;
use App\Actions\Api\Group\GoodsIn\PlaceMobileStockDeliveryItem;
use App\Actions\Api\Group\GoodsIn\ReceiveMobileStockDelivery;
use App\Actions\Api\Group\GoodsIn\RecordMobileStockDeliveryGoodsInCheck;
use App\Actions\Api\Group\GoodsIn\ReturnAllMobileReturnItems;
use App\Actions\Api\Group\GoodsIn\ReturnMobileReturnItem;
use App\Actions\Api\Group\GoodsIn\SetMobileReturnAsReturned;
use App\Actions\Api\Group\GoodsIn\ShowMobileReturn;
use App\Actions\Api\Group\GoodsIn\ShowMobileStockDelivery;
use App\Actions\Api\Group\GoodsIn\StartMobileReturn;
use App\Actions\Api\Group\GoodsIn\StoreMobileStockDeliveryFeedback;
use App\Actions\Api\Group\GoodsIn\CancelMobileStockDelivery;
use App\Actions\Api\Group\GoodsIn\CloseMobileStockDelivery;
use App\Actions\Api\Group\GoodsIn\AddMobileStockDeliveryItem;
use App\Actions\Api\Group\GoodsIn\IndexMobileStockDeliveryAddableItems;
use App\Actions\Api\Group\GoodsIn\UnreceiveMobileStockDelivery;
use App\Actions\Api\Group\GoodsOut\AddMobilePickingSessionDeliveryNotes;
use App\Actions\Api\Group\GoodsOut\AttachMobilePickingSessionTrolley;
use App\Actions\Api\Group\GoodsOut\AutoFinishMobileWaitingDeliveryNote;
use App\Actions\Api\Group\GoodsOut\CancelMobileDeliveryNote;
use App\Actions\Api\Group\GoodsOut\ChangeMobileDeliveryNotePickedBay;
use App\Actions\Api\Group\GoodsOut\ChangeMobileDeliveryNoteTrolley;
use App\Actions\Api\Group\GoodsOut\DeleteMobilePicking;
use App\Actions\Api\Group\GoodsOut\DeleteMobileShipment;
use App\Actions\Api\Group\GoodsOut\DetachMobilePickingSessionTrolley;
use App\Actions\Api\Group\GoodsOut\DispatchMobileDeliveryNote;
use App\Actions\Api\Group\GoodsOut\DownloadMobileDeliveryNoteInsertPdf;
use App\Actions\Api\Group\GoodsOut\DownloadMobileDeliveryNotePdf;
use App\Actions\Api\Group\GoodsOut\DownloadMobileGiftMessagePdf;
use App\Actions\Api\Group\GoodsOut\DownloadMobilePackingListPdf;
use App\Actions\Api\Group\GoodsOut\DownloadMobileShipmentLabel;
use App\Actions\Api\Group\GoodsOut\FinaliseAndDispatchMobileDeliveryNote;
use App\Actions\Api\Group\GoodsOut\FinaliseMobileDeliveryNote;
use App\Actions\Api\Group\GoodsOut\GetMobileDeliveryNote;
use App\Actions\Api\Group\GoodsOut\GetMobileDeliveryNoteCounts;
use App\Actions\Api\Group\GoodsOut\GetMobileDeliveryNotes;
use App\Actions\Api\Group\GoodsOut\GetMobilePickingSession;
use App\Actions\Api\Group\GoodsOut\GetMobileScan;
use App\Actions\Api\Group\GoodsOut\IndexMobileDispatchPersonnel;
use App\Actions\Api\Group\GoodsOut\IndexMobilePickedBays;
use App\Actions\Api\Group\GoodsOut\IndexMobilePickers;
use App\Actions\Api\Group\GoodsOut\IndexMobilePickingSessions;
use App\Actions\Api\Group\GoodsOut\IndexMobileShippers;
use App\Actions\Api\Group\GoodsOut\IndexMobileTrolleys;
use App\Actions\Api\Group\GoodsOut\PackMobileDeliveryNoteItem;
use App\Actions\Api\Group\GoodsOut\PackMobileDeliveryNoteItemByScan;
use App\Actions\Api\Group\GoodsOut\PackMobilePickingSessionItemByScan;
use App\Actions\Api\Group\GoodsOut\PickAllMobileDeliveryNoteItem;
use App\Actions\Api\Group\GoodsOut\PickMobileDeliveryNoteItem;
use App\Actions\Api\Group\GoodsOut\PickMobileDeliveryNoteItemByScan;
use App\Actions\Api\Group\GoodsOut\PickMobilePickingSessionItemByScan;
use App\Actions\Api\Group\GoodsOut\PrintMobileDeliveryNoteInserts;
use App\Actions\Api\Group\GoodsOut\PrintMobileShipmentLabel;
use App\Actions\Api\Group\GoodsOut\PutBackMobileIncompleteSetParts;
use App\Actions\Api\Group\GoodsOut\RemoveMobilePickingSessionDeliveryNotes;
use App\Actions\Api\Group\GoodsOut\RetryMobileShipmentWithAddress;
use App\Actions\Api\Group\GoodsOut\SetMobileDeliveryNoteAsPacked;
use App\Actions\Api\Group\GoodsOut\SetMobileDeliveryNoteAsPicked;
use App\Actions\Api\Group\GoodsOut\SetMobileDeliveryNoteItemAsWaiting;
use App\Actions\Api\Group\GoodsOut\StartMobilePacking;
use App\Actions\Api\Group\GoodsOut\StartMobilePicking;
use App\Actions\Api\Group\GoodsOut\StartMobilePickingSession;
use App\Actions\Api\Group\GoodsOut\StoreMobileExternalShipment;
use App\Actions\Api\Group\GoodsOut\StoreMobileNotPickedPicking;
use App\Actions\Api\Group\GoodsOut\StoreMobilePickingSession;
use App\Actions\Api\Group\GoodsOut\StoreMobileShipment;
use App\Actions\Api\Group\GoodsOut\TakeOverMobileDeliveryNote;
use App\Actions\Api\Group\GoodsOut\UndoMobileDeliveryNoteItemWaiting;
use App\Actions\Api\Group\GoodsOut\UndoMobilePackingDeliveryNote;
use App\Actions\Api\Group\GoodsOut\UndoMobileSetAsPickedDeliveryNote;
use App\Actions\Api\Group\GoodsOut\UndoMobileWaitingDeliveryNote;
use App\Actions\Api\Group\GoodsOut\UndoMobileWaitingPickingSession;
use App\Actions\Api\Group\GoodsOut\UnpackMobileDeliveryNote;
use App\Actions\Api\Group\GoodsOut\UnpackMobileDeliveryNoteItem;
use App\Actions\Api\Group\GoodsOut\UpdateMobileDeliveryNoteDeliveryAddress;
use App\Actions\Api\Group\GoodsOut\UpdateMobileDeliveryNoteItemBoxes;
use App\Actions\Api\Group\GoodsOut\UpdateMobileDeliveryNoteNotes;
use App\Actions\Api\Group\GoodsOut\UpdateMobileDeliveryNotePacker;
use App\Actions\Api\Group\GoodsOut\UpdateMobileDeliveryNoteParcels;
use App\Actions\Api\Group\GoodsOut\UpdateMobileDeliveryNotePicker;
use App\Actions\HumanResources\ClockingMachine\ValidateClockingMachineQrCode;
use App\Actions\HumanResources\WorkSchedule\IndexShiftSchedules;
use App\Actions\Api\Group\Inventory\AuditMobileOrgStock;
use App\Actions\Api\Group\Inventory\ConsumeMobileLocationOrgStock;
use App\Actions\Api\Group\Inventory\GetMobileInventoryDashboard;
use App\Actions\Api\Group\Inventory\IndexMobileOrgStockFamilies;
use App\Actions\Api\Group\Inventory\IndexMobileOrgStockFamilySkos;
use App\Actions\Api\Group\Inventory\IndexMobileOrgStockMovements;
use App\Actions\Api\Group\Inventory\IndexMobileOrgStocks;
use App\Actions\Api\Group\Inventory\MoveMobileLocationOrgStock;
use App\Actions\Api\Group\Inventory\RemoveMobileOrgStockLocations;
use App\Actions\Api\Group\Inventory\ShowMobileOrgStock;
use App\Actions\Api\Group\Inventory\StoreMobileOrgStockLocation;
use App\Actions\Api\Group\Locations\AuditMobileLocation;
use App\Actions\Api\Group\Locations\GetMobileLocationsOverview;
use App\Actions\Api\Group\Locations\GetMobileStockMovementReasons;
use App\Actions\Api\Group\Locations\MoveAllMobileLocationOrgStocks;
use App\Actions\Api\Group\Locations\MoveSomeMobileLocationOrgStocks;
use App\Actions\Api\Group\Locations\RemoveMobileLocationOrgStocks;
use App\Actions\Api\Group\Locations\UpdateMobileLocationOrgStock;
use App\Actions\Api\Group\Locations\IndexMobileEmptyLocationOrgStocks;
use App\Actions\Api\Group\Locations\IndexMobileLocations;
use App\Actions\Api\Group\Locations\IndexMobileLocationStockMovements;
use App\Actions\Api\Group\Locations\IndexMobileRemovedEmptyLocationOrgStocks;
use App\Actions\Api\Group\Locations\IndexMobileWarehouseAreas;
use App\Actions\Api\Group\Locations\ShowMobileLocation;
use App\Actions\Api\Group\Locations\UpdateMobileEmptyLocationsRemoval;
use App\Actions\Api\Group\MyWork\GetMobileWarehouseBadges;
use App\Actions\Api\Group\MyWork\IndexMobileMyWork;
use App\Actions\Api\Group\Offline\IndexMobileOfflineOperations;
use App\Actions\Api\Group\Offline\ResolveMobileOfflineOperation;
use App\Actions\Api\Group\Offline\RollbackMobileOfflineOperation;
use App\Actions\Api\Group\Offline\StoreMobileOfflineWaitingNotice;
use App\Actions\Api\Group\Offline\SyncMobileOfflineActions;
use App\Actions\Api\Group\Search\GetMobileSearch;
use App\Actions\Api\Group\Dashboard\GetMobileWarehouseDashboard;
use App\Actions\SysAdmin\User\PasswordResetLink;
use App\Http\Middleware\SetMobileApiLocale;
use App\Http\Middleware\VerifyMobileAppKey;
use Illuminate\Support\Facades\Route;

Route::middleware([VerifyMobileAppKey::class, SetMobileApiLocale::class])->group(function () {
    Route::get('/ping', function () {
        return 'pong';
    })->name('ping');

    Route::get('/app-version', GetMobileAppVersion::class)->name('app_version');
    Route::post('/login', LoginMobileApp::class)->name('login')->middleware('throttle:mobile-login');
    Route::post('/verba/desktop-sign-in', \App\Actions\Chat\Staff\Desktop\StartVerbaDesktopBrowserSignIn::class)->name('verba.desktop_sign_in.store')->middleware('throttle:10,1,verba-desktop-sign-in');
    Route::post('/verba/desktop-sign-in/claim', \App\Actions\Chat\Staff\Desktop\ClaimVerbaDesktopBrowserSignIn::class)->name('verba.desktop_sign_in.claim')->middleware('throttle:180,1,verba-desktop-sign-in-claim');
    Route::post('/password/reset-link', PasswordResetLink::class)->name('password.reset_link')->middleware('throttle:6,1');
    Route::post('/password/reset-code', SendMobilePasswordResetCode::class)->name('password.reset_code')->middleware('throttle:mobile-password-reset');
    Route::post('/password/reset', ResetMobilePassword::class)->name('password.reset')->middleware('throttle:mobile-password-reset');

    Route::middleware(['auth:sanctum', 'ability:mobile', \App\Http\Middleware\RecordStaffAppDeviceMiddleware::class])->group(function () {
        Route::post('/logout', LogoutMobileApp::class)->name('logout');
        Route::post('/password', UpdateMobilePassword::class)->name('password.update')->middleware('throttle:mobile-password-change');
        Route::get('/warehouses', GetMobileWarehouses::class)->name('warehouses');
        Route::get('/permissions', GetMobilePermissions::class)->name('permissions');
        Route::get('/warehouses/{warehouse:id}/badges', GetMobileWarehouseBadges::class)->name('warehouses.badges');
        Route::get('/warehouses/{warehouse:id}/my-work', IndexMobileMyWork::class)->name('warehouses.my_work');
        Route::get('/warehouses/{warehouse:id}/search', GetMobileSearch::class)->name('warehouses.search');
        Route::get('/warehouses/{warehouse:id}/dashboard', GetMobileWarehouseDashboard::class)->name('warehouses.dashboard');
        Route::get('/profile', GetMobileProfile::class)->name('profile');
        Route::patch('/profile/language', UpdateMobileProfileLanguage::class)->name('profile.language');
        Route::post('/tickets', StoreMobileTicket::class)->name('tickets.store')->middleware('throttle:10,10');
        Route::get('/realtime', GetMobileRealtime::class)->name('realtime');
        Route::post('/broadcasting/auth', AuthorizeMobileBroadcastChannel::class)->name('broadcasting.auth');
        Route::put('/push-token', UpdateMobilePushToken::class)->name('push_token.update');
        Route::delete('/push-token', DeleteMobilePushToken::class)->name('push_token.delete');

        Route::post('/warehouses/{warehouse:id}/offline/sync', SyncMobileOfflineActions::class)->name('warehouses.offline.sync');
        Route::prefix('offline')->name('offline.')->group(function () {
            Route::get('/operations', IndexMobileOfflineOperations::class)->name('operations.index');
            Route::post('/operations/{operation:id}/resolve', ResolveMobileOfflineOperation::class)->name('operations.resolve');
            Route::post('/operations/{operation:id}/rollback', RollbackMobileOfflineOperation::class)->name('operations.rollback');
            Route::post('/waiting-notice', StoreMobileOfflineWaitingNotice::class)->name('waiting_notice');
        });

        Route::prefix('inbox')->name('inbox.')->group(function () {
            Route::get('/', IndexMobileInbox::class)->name('index');
            Route::get('/unread-count', GetMobileInboxUnreadCount::class)->name('unread_count');
            Route::post('/read-all', MarkAllMobileInboxNotificationsAsRead::class)->name('read_all');
            Route::post('/{notification}/read', MarkMobileInboxNotificationAsRead::class)->name('read')->whereUuid('notification');
            Route::post('/{notification}/unread', MarkMobileInboxNotificationAsUnread::class)->name('unread')->whereUuid('notification');
        });

        Route::prefix('clocking')->name('clocking.')->group(function () {
            Route::get('/', GetMobileClocking::class)->name('show');
            Route::get('/timesheets', GetMobileTimesheets::class)->name('timesheets');
            Route::get('/shifts', IndexShiftSchedules::class)->name('shifts');
            Route::post('/qr', ValidateClockingMachineQrCode::class)->name('qr');
            Route::patch('/{clocking:id}/notes', UpdateMobileClockingNotes::class)->name('notes');

            Route::get('/leaves', GetMobileLeaves::class)->name('leaves.index');
            Route::post('/leaves', StoreMobileLeave::class)->name('leaves.store');
            Route::post('/leaves/{leave:id}', UpdateMobileLeave::class)->name('leaves.update');

            Route::get('/adjustments', GetMobileAttendanceAdjustments::class)->name('adjustments.index');
            Route::post('/adjustments', StoreMobileAttendanceAdjustment::class)->name('adjustments.store');
            Route::delete('/adjustments/{adjustment:id}', CancelMobileAttendanceAdjustment::class)->name('adjustments.cancel');

            Route::get('/overtime-requests', GetMobileOvertimeRequests::class)->name('overtime_requests.index');
            Route::post('/overtime-requests', StoreMobileOvertimeRequest::class)->name('overtime_requests.store');
            Route::patch('/overtime-requests/{overtimeRequest:id}', UpdateMobileOvertimeRequest::class)->name('overtime_requests.update');

            Route::get('/calendar', GetMobileClockingCalendar::class)->name('calendar');
            Route::get('/attachments/{media:ulid}', DownloadMobileClockingAttachment::class)->name('attachments.download');
        });
        Route::get('/warehouses/{warehouse:id}/locations-overview', GetMobileLocationsOverview::class)->name('warehouses.locations_overview');
        Route::get('/warehouses/{warehouse:id}/areas', IndexMobileWarehouseAreas::class)->name('warehouses.areas');
        Route::get('/warehouses/{warehouse:id}/org-stock-families', IndexMobileOrgStockFamilies::class)->name('warehouses.org_stock_families');
        Route::get('/warehouses/{warehouse:id}/org-stock-families/{orgStockFamily:id}/skos', IndexMobileOrgStockFamilySkos::class)->name('warehouses.org_stock_families.skos')->withoutScopedBindings();
        Route::get('/warehouses/{warehouse:id}/locations', IndexMobileLocations::class)->name('warehouses.locations');
        Route::get('/warehouses/{warehouse:id}/empty-location-org-stocks', IndexMobileEmptyLocationOrgStocks::class)->name('warehouses.empty_location_org_stocks');
        Route::get('/warehouses/{warehouse:id}/removed-empty-location-org-stocks', IndexMobileRemovedEmptyLocationOrgStocks::class)->name('warehouses.removed_empty_location_org_stocks');
        Route::patch('/warehouses/{warehouse:id}/empty-locations-removal', UpdateMobileEmptyLocationsRemoval::class)->name('warehouses.empty_locations_removal.update');
        Route::get('/locations/{location:id}', ShowMobileLocation::class)->name('locations.show');
        Route::get('/locations/{location:id}/stock-movements', IndexMobileLocationStockMovements::class)->name('locations.stock_movements');
        Route::post('/locations/{location:id}/audit', AuditMobileLocation::class)->name('locations.audit');
        Route::post('/locations/{location:id}/move-all', MoveAllMobileLocationOrgStocks::class)->name('locations.move_all');
        Route::post('/locations/{location:id}/move-some', MoveSomeMobileLocationOrgStocks::class)->name('locations.move_some');
        Route::post('/locations/{location:id}/remove-org-stocks', RemoveMobileLocationOrgStocks::class)->name('locations.remove_org_stocks');
        Route::patch('/location-org-stocks/{locationOrgStock:id}', UpdateMobileLocationOrgStock::class)->name('location_org_stocks.update');
        Route::get('/stock-movement-reasons', GetMobileStockMovementReasons::class)->name('stock_movement_reasons');

        Route::get('/warehouses/{warehouse:id}/inventory-dashboard', GetMobileInventoryDashboard::class)->name('warehouses.inventory_dashboard');
        Route::get('/warehouses/{warehouse:id}/org-stocks', IndexMobileOrgStocks::class)->name('warehouses.org_stocks');
        Route::prefix('warehouses/{warehouse:id}/org-stocks/{orgStock:id}')->name('warehouses.org_stocks.')->withoutScopedBindings()->group(function () {
            Route::get('/', ShowMobileOrgStock::class)->name('show');
            Route::get('/stock-movements', IndexMobileOrgStockMovements::class)->name('stock_movements');
            Route::post('/audit', AuditMobileOrgStock::class)->name('audit');
            Route::post('/locations', StoreMobileOrgStockLocation::class)->name('locations.store');
            Route::post('/remove-locations', RemoveMobileOrgStockLocations::class)->name('remove_locations');
        });
        Route::post('/location-org-stocks/{locationOrgStock:id}/move', MoveMobileLocationOrgStock::class)->name('location_org_stocks.move');
        Route::post('/location-org-stocks/{locationOrgStock:id}/consume', ConsumeMobileLocationOrgStock::class)->name('location_org_stocks.consume');

        Route::get('/warehouses/{warehouse:id}/goods-in-hub', GetMobileGoodsInHub::class)->name('warehouses.goods_in_hub');
        Route::get('/warehouses/{warehouse:id}/stock-deliveries', IndexMobileStockDeliveries::class)->name('warehouses.stock_deliveries');
        Route::prefix('warehouses/{warehouse:id}/stock-deliveries/{stockDelivery:id}')->name('warehouses.stock_deliveries.')->withoutScopedBindings()->group(function () {
            Route::get('/', ShowMobileStockDelivery::class)->name('show');
            Route::post('/receive', ReceiveMobileStockDelivery::class)->name('receive');
            Route::post('/unreceive', UnreceiveMobileStockDelivery::class)->name('unreceive');
            Route::post('/cancel', CancelMobileStockDelivery::class)->name('cancel');
            Route::get('/addable-items', IndexMobileStockDeliveryAddableItems::class)->name('addable_items');
            Route::post('/items', AddMobileStockDeliveryItem::class)->name('items.add');
            Route::post('/close', CloseMobileStockDelivery::class)->name('close');
            Route::post('/check-all', CheckAllMobileStockDeliveryItems::class)->name('check_all');
            Route::post('/checklist', RecordMobileStockDeliveryGoodsInCheck::class)->name('checklist');
            Route::post('/feedback', StoreMobileStockDeliveryFeedback::class)->name('feedback');
            Route::post('/items/{stockDeliveryItem:id}/check', CheckMobileStockDeliveryItem::class)->name('items.check');
            Route::post('/items/{stockDeliveryItem:id}/place', PlaceMobileStockDeliveryItem::class)->name('items.place');
            Route::post('/items/{stockDeliveryItem:id}/place-all', PlaceAllMobileStockDeliveryItem::class)->name('items.place_all');
            Route::delete('/placements/{sowing:id}', DeleteMobileStockDeliveryPlacement::class)->name('placements.delete');
        });
        Route::get('/warehouses/{warehouse:id}/returns', IndexMobileReturns::class)->name('warehouses.returns');
        Route::prefix('warehouses/{warehouse:id}/returns/{returnDeliveryNote:id}')->name('warehouses.returns.')->withoutScopedBindings()->group(function () {
            Route::get('/', ShowMobileReturn::class)->name('show');
            Route::post('/start', StartMobileReturn::class)->name('start');
            Route::post('/items/{returnDeliveryNoteItem:id}/returned', ReturnMobileReturnItem::class)->name('items.returned');
            Route::post('/items/{returnDeliveryNoteItem:id}/damaged', DamageMobileReturnItem::class)->name('items.damaged');
            Route::post('/items/{returnDeliveryNoteItem:id}/not-returned', NotReturnMobileReturnItem::class)->name('items.not_returned');
            Route::delete('/puts/{sowing:id}', DeleteMobileReturnPut::class)->name('puts.delete');
            Route::post('/return-all', ReturnAllMobileReturnItems::class)->name('return_all');
            Route::post('/set-as-returned', SetMobileReturnAsReturned::class)->name('set_as_returned');
        });

        Route::get('/warehouses/{warehouse:id}/delivery-notes', GetMobileDeliveryNotes::class)->name('warehouses.delivery_notes');
        Route::get('/warehouses/{warehouse:id}/delivery-notes/counts', GetMobileDeliveryNoteCounts::class)->name('warehouses.delivery_notes.counts');
        Route::get('/warehouses/{warehouse:id}/scan', GetMobileScan::class)->name('warehouses.scan');
        Route::get('/delivery-notes/{deliveryNote:id}', GetMobileDeliveryNote::class)->name('delivery_notes.show');
        Route::get('/warehouses/{warehouse:id}/trolleys', IndexMobileTrolleys::class)->name('warehouses.trolleys');
        Route::get('/warehouses/{warehouse:id}/picked-bays', IndexMobilePickedBays::class)->name('warehouses.picked_bays');
        Route::get('/warehouses/{warehouse:id}/pickers', IndexMobilePickers::class)->name('warehouses.pickers');
        Route::get('/warehouses/{warehouse:id}/dispatch-personnel', IndexMobileDispatchPersonnel::class)->name('warehouses.dispatch_personnel');
        Route::get('/warehouses/{warehouse:id}/picking-sessions', IndexMobilePickingSessions::class)->name('warehouses.picking_sessions');
        Route::post('/warehouses/{warehouse:id}/picking-sessions', StoreMobilePickingSession::class)->name('warehouses.picking_sessions.store');
        Route::get('/picking-sessions/{pickingSession:id}', GetMobilePickingSession::class)->name('picking_sessions.show');

        Route::prefix('warehouses/{warehouse:id}')->name('warehouses.')->withoutScopedBindings()->group(__DIR__.'/mobile_fulfilment_inbound.php');
        Route::prefix('warehouses/{warehouse:id}')->name('warehouses.')->withoutScopedBindings()->group(__DIR__.'/mobile_fulfilment_outbound.php');

        Route::prefix('picking-sessions/{pickingSession:id}')->name('picking_sessions.')->group(function () {
            Route::post('/start-picking', StartMobilePickingSession::class)->name('start_picking');
            Route::post('/back-to-picking', UndoMobileWaitingPickingSession::class)->name('back_to_picking');
            Route::post('/trolleys', AttachMobilePickingSessionTrolley::class)->name('trolleys.attach');
            Route::delete('/trolleys/{trolley:id}', DetachMobilePickingSessionTrolley::class)->name('trolleys.detach')->withoutScopedBindings();
            Route::post('/delivery-notes', AddMobilePickingSessionDeliveryNotes::class)->name('delivery_notes.add');
            Route::post('/delivery-notes/remove', RemoveMobilePickingSessionDeliveryNotes::class)->name('delivery_notes.remove');
            Route::post('/scan-pick', PickMobilePickingSessionItemByScan::class)->name('scan_pick');
            Route::post('/scan-pack', PackMobilePickingSessionItemByScan::class)->name('scan_pack');
            Route::post('/chat', OpenMobilePickingSessionChat::class)->name('chat');
        });

        Route::prefix('verba')->name('verba.')->group(function () {
            Route::get('/settings', GetMobileVerbaSettings::class)->name('settings.show');
            Route::patch('/settings', UpdateMobileVerbaSettings::class)->name('settings.update');
            Route::patch('/presence', UpdateMobileVerbaPresence::class)->name('presence.update');
            Route::post('/meetings/{staffMeeting}/join', JoinStaffMeeting::class)->where('staffMeeting', '[A-Za-z0-9]{24}')->middleware('throttle:staff-meeting')->name('meetings.join');
            Route::get('/slack-desks', IndexMobileVerbaSlackChannels::class)->name('slack_desks.index');
            Route::get('/slack/{slackChannel}/messages', IndexMobileVerbaSlackMessages::class)->name('slack.messages.index');
            Route::post('/polish', PolishWriting::class)->name('polish');
            Route::get('/tasks/options', GetStaffTaskOptions::class)->name('tasks.options');
            Route::post('/tasks', StoreStaffTask::class)->middleware(\App\Http\Middleware\RefuseOpsClosedStaffTaskWrites::class)->name('tasks.store');
            Route::get('/tickets/search', [SearchTicketsToLink::class, 'inGroup'])->name('tickets.search');
            require base_path('routes/grp/web/verba_json.php');
        });

        Route::get('/chat/{staffConversation:ulid}/messages', IndexMobileStaffMessages::class)->name('chat.messages.index');
        Route::post('/chat/{staffConversation:ulid}/messages', SendMobileStaffMessage::class)->name('chat.messages.store');

        Route::prefix('delivery-notes/{deliveryNote:id}')->name('delivery_notes.')->group(function () {
            Route::post('/start-picking', StartMobilePicking::class)->name('start_picking');
            Route::post('/take-over', TakeOverMobileDeliveryNote::class)->name('take_over');
            Route::post('/set-as-picked', SetMobileDeliveryNoteAsPicked::class)->name('set_as_picked');
            Route::post('/set-as-packed', SetMobileDeliveryNoteAsPacked::class)->name('set_as_packed');
            Route::post('/put-back-incomplete-sets', PutBackMobileIncompleteSetParts::class)->name('put_back_incomplete_sets');
            Route::post('/auto-finish-waiting', AutoFinishMobileWaitingDeliveryNote::class)->name('auto_finish_waiting');
            Route::post('/back-to-picking', UndoMobileWaitingDeliveryNote::class)->name('back_to_picking');
            Route::post('/undo-set-as-picked', UndoMobileSetAsPickedDeliveryNote::class)->name('undo_set_as_picked');
            Route::post('/trolley', ChangeMobileDeliveryNoteTrolley::class)->name('trolley');
            Route::post('/picked-bay', ChangeMobileDeliveryNotePickedBay::class)->name('picked_bay');
            Route::post('/picker', UpdateMobileDeliveryNotePicker::class)->name('picker');
            Route::post('/scan-pick', PickMobileDeliveryNoteItemByScan::class)->name('scan_pick');
            Route::post('/start-packing', StartMobilePacking::class)->name('start_packing');
            Route::post('/undo-packing', UndoMobilePackingDeliveryNote::class)->name('undo_packing');
            Route::post('/unpack', UnpackMobileDeliveryNote::class)->name('unpack');
            Route::post('/parcels', UpdateMobileDeliveryNoteParcels::class)->name('parcels');
            Route::post('/scan-pack', PackMobileDeliveryNoteItemByScan::class)->name('scan_pack');
            Route::post('/finalise-and-dispatch', FinaliseAndDispatchMobileDeliveryNote::class)->name('finalise_and_dispatch');
            Route::post('/finalise', FinaliseMobileDeliveryNote::class)->name('finalise');
            Route::post('/dispatch', DispatchMobileDeliveryNote::class)->name('dispatch');
            Route::get('/shippers', IndexMobileShippers::class)->name('shippers');
            Route::post('/shipments', StoreMobileShipment::class)->name('shipments.store');
            Route::post('/shipments/retry-with-address', RetryMobileShipmentWithAddress::class)->name('shipments.retry_with_address');
            Route::post('/external-shipment', StoreMobileExternalShipment::class)->name('external_shipment');
            Route::post('/inserts/print', PrintMobileDeliveryNoteInserts::class)->name('inserts.print');
            Route::post('/inserts/{deliveryNoteLeaflet:id}/pdf', DownloadMobileDeliveryNoteInsertPdf::class)->name('inserts.pdf')->withoutScopedBindings();
            Route::get('/pdf', DownloadMobileDeliveryNotePdf::class)->name('pdf');
            Route::get('/packing-list.pdf', DownloadMobilePackingListPdf::class)->name('packing_list_pdf');
            Route::get('/gift-message.pdf', DownloadMobileGiftMessagePdf::class)->name('gift_message_pdf');
            Route::post('/cancel', CancelMobileDeliveryNote::class)->name('cancel');
            Route::post('/notes', UpdateMobileDeliveryNoteNotes::class)->name('notes');
            Route::post('/packer', UpdateMobileDeliveryNotePacker::class)->name('packer');
            Route::post('/delivery-address', UpdateMobileDeliveryNoteDeliveryAddress::class)->name('delivery_address');
            Route::post('/chat', OpenMobileDeliveryNoteChat::class)->name('chat');

            Route::prefix('shipments/{shipment:id}')->name('shipments.')->withoutScopedBindings()->group(function () {
                Route::delete('/', DeleteMobileShipment::class)->name('delete');
                Route::post('/print-label', PrintMobileShipmentLabel::class)->name('print_label');
                Route::get('/label', DownloadMobileShipmentLabel::class)->name('label');
            });

            Route::prefix('lines/{deliveryNoteItem:id}')->name('lines.')->withoutScopedBindings()->group(function () {
                Route::post('/pick', PickMobileDeliveryNoteItem::class)->name('pick');
                Route::post('/pick-all', PickAllMobileDeliveryNoteItem::class)->name('pick_all');
                Route::post('/not-picked', StoreMobileNotPickedPicking::class)->name('not_picked');
                Route::post('/waiting', SetMobileDeliveryNoteItemAsWaiting::class)->name('waiting');
                Route::post('/undo-waiting', UndoMobileDeliveryNoteItemWaiting::class)->name('undo_waiting');
                Route::delete('/pickings/{picking:id}', DeleteMobilePicking::class)->name('pickings.delete');
                Route::post('/pack', PackMobileDeliveryNoteItem::class)->name('pack');
                Route::post('/unpack', UnpackMobileDeliveryNoteItem::class)->name('unpack');
                Route::post('/boxes', UpdateMobileDeliveryNoteItemBoxes::class)->name('boxes');
            });
        });
    });
});
