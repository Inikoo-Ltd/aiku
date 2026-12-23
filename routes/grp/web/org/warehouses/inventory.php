<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Aug 2024 15:32:58 Central Indonesia Time, Bali Office, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Dispatching\ProductionMaterials\DeliverProductionMaterialRequestItem;
use App\Actions\Inventory\PalletMovement\UI\ShowPalletLedger;
use App\Actions\Dispatching\ProductionMaterials\IndexProductionMaterialRequestItems;
use App\Actions\Dispatching\ProductionMaterials\SetProductionMaterialRequestItemShort;
use App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNotesInOrgStock;
use App\Actions\Fulfilment\Pallet\UI\EditPallet;
use App\Actions\Fulfilment\Pallet\UI\IndexDamagedPalletsInWarehouse;
use App\Actions\Fulfilment\Pallet\UI\IndexLostPalletsInWarehouse;
use App\Actions\Fulfilment\Pallet\UI\IndexPalletsInWarehouse;
use App\Actions\Fulfilment\Pallet\UI\IndexReturnedPalletsInWarehouse;
use App\Actions\Fulfilment\Pallet\UI\ShowPallet;
use App\Actions\Fulfilment\StoredItem\UI\EditStoredItem;
use App\Actions\Fulfilment\StoredItem\UI\IndexStoredItemsInWarehouse;
use App\Actions\Fulfilment\StoredItem\UI\ShowStoredItem;
use App\Actions\Fulfilment\StoredItemAudit\UI\CreateStoredItemAuditFromPalletInWarehouse;
use App\Actions\Fulfilment\StoredItemAudit\UI\ShowStoredItemAuditForPallet;
use App\Actions\Goods\Stock\UI\CreateStock;
use App\Actions\Goods\StockFamily\ExportStockFamilies;
use App\Actions\Goods\StockFamily\UI\CreateStockFamily;
use App\Actions\Goods\StockFamily\UI\EditStockFamily;
use App\Actions\Inventory\OrganisationStockHistory\UI\ExportShowOrganisationStockHistory;
use App\Actions\Inventory\OrganisationStockHistory\UI\ShowOrganisationStockHistory;
use App\Actions\Inventory\OrgStock\ExportOrgStocks;
use App\Actions\Inventory\OrgStock\UI\EditOrgStock;
use App\Actions\Inventory\OrgStock\UI\EditOrgStockComposition;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStocks;
use App\Actions\Inventory\OrganisationStockHistory\UI\ExportOrganisationStockHistories;
use App\Actions\Inventory\OrganisationStockHistory\UI\IndexOrganisationStockHistories;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStocksWithNoProducts;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStockReplenishments;
use App\Actions\Inventory\OrgStock\UI\IndexNegativeLocationOrgStocks;
use App\Actions\Inventory\UI\IndexWarehouseStaffTasks;
use App\Actions\Inventory\UI\IndexWarehousePhoneSyncIssues;
use App\Actions\Inventory\OrgStock\UI\IndexStockValueFindings;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStocksWithWrongWeight;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStockLowStockAudits;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStocksBelowMinimumStock;
use App\Actions\Inventory\OrgStock\UI\ShowOrgStock;
use App\Actions\Inventory\OrgStock\UI\ShowOrgStockLabels;
use App\Actions\Inventory\OrgStock\UI\ShowOrgStockProcurement;
use App\Actions\Inventory\OrgStock\UI\ShowOrgStockProducts;
use App\Actions\Inventory\OrgStock\UI\ShowOrgStockStockHistory;
use App\Actions\Inventory\OrgStock\ExportOrgStockFifoChanges;
use App\Actions\Inventory\OrgStock\UI\PdfOrgStockLabel;
use App\Actions\Inventory\OrgStock\UI\ShowSkoBarcodeScanner;
use App\Actions\Inventory\OrgStock\AssignSkoBarcodeToOrgStock;
use App\Actions\Inventory\OrgStock\DiscontinueOrgStocks;
use App\Actions\Inventory\OrgStock\GetOrgStockDiscontinuePreview;
use App\Actions\Inventory\OrgStock\UpdateOrgStock;
use App\Actions\Inventory\OrgStock\UpdateOrgStockEphemeralNote;
use App\Actions\Inventory\OrgStock\UpdateOrgStockUnitBarcode;
use App\Actions\Inventory\OrgStockFamily\UI\IndexInvoicesInOrgStockFamily;
use App\Actions\Inventory\OrgStockFamily\UpdateOrgStockFamilyGbPallet;
use App\Actions\Inventory\OrgStockFamily\UI\IndexOrgStockFamilies;
use App\Actions\Inventory\OrgStockFamily\UI\ShowOrgStockFamily;
use App\Actions\Dispatching\BatchCode\UI\CreateBatchCode;
use App\Actions\Dispatching\BatchCode\UI\EditBatchCode;
use App\Actions\Dispatching\BatchCode\UI\ExportBatchCodeDeliveryNotes;
use App\Actions\Dispatching\BatchCode\UI\IndexBatchCodes;
use App\Actions\Dispatching\BatchCode\UI\ShowBatchCode;
use App\Actions\Inventory\UI\ShowInventoryDashboard;
use Illuminate\Support\Facades\Route;

Route::get('/', ShowInventoryDashboard::class)->name('dashboard');
Route::get('tasks', IndexWarehouseStaffTasks::class)->name('staff_tasks.index');
Route::get('pallet-ledger', ShowPalletLedger::class)->name('pallet_ledger');
Route::get('phone-sync-issues', IndexWarehousePhoneSyncIssues::class)->name('phone_sync_issues.index');

Route::prefix('production-materials')->as('production_materials.')->group(function () {
    Route::get('/', IndexProductionMaterialRequestItems::class)->name('index');
    Route::get('/done', [IndexProductionMaterialRequestItems::class, 'done'])->name('done');
    Route::post('/{productionMaterialRequestItem:id}/deliver', DeliverProductionMaterialRequestItem::class)->name('deliver')->withoutScopedBindings();
    Route::post('/{productionMaterialRequestItem:id}/short', SetProductionMaterialRequestItemShort::class)->name('short')->withoutScopedBindings();
});

Route::prefix('stock-histories')->as('org_stock_histories.')->group(function () {
    Route::get('/', IndexOrganisationStockHistories::class)->name('index');
    Route::get('/export', ExportOrganisationStockHistories::class)->name('export');
    Route::get('/{organisationStockHistory}', ShowOrganisationStockHistory::class)->name('show');
    Route::get('/{organisationStockHistory}/export', ExportShowOrganisationStockHistory::class)->name('show.export');
});


Route::prefix('stocks')->as('org_stocks.')->group(function () {
    Route::get('barcode-scanner', ShowSkoBarcodeScanner::class)->name('barcode_scanner');
    Route::get('discontinue-preview', GetOrgStockDiscontinuePreview::class)->name('discontinue_preview');
    Route::post('discontinue', DiscontinueOrgStocks::class)->name('discontinue');
    Route::patch('{orgStock}/update', UpdateOrgStock::class)->name('update');
    Route::patch('{orgStock}/ephemeral-note', UpdateOrgStockEphemeralNote::class)->name('ephemeral_note');
    Route::patch('{orgStock}/assign-sko-barcode', AssignSkoBarcodeToOrgStock::class)->name('assign_sko_barcode');
    Route::patch('{orgStock}/update-unit-barcode', UpdateOrgStockUnitBarcode::class)->name('update_unit_barcode');
    Route::get('{orgStock}/label', PdfOrgStockLabel::class)->name('label');

    Route::prefix('replenishments')->as('replenishments.')->group(function () {
        Route::get('/', IndexOrgStockReplenishments::class)->name('index');
        Route::get('/dropshipping', [IndexOrgStockReplenishments::class, 'dropshipping'])->name('dropshipping');
    });

    Route::prefix('low-stock-audits')->as('low_stock_audits.')->group(function () {
        Route::get('/', IndexOrgStockLowStockAudits::class)->name('index');
    });

    Route::prefix('below-minimum-stock')->as('below_minimum_stock.')->group(function () {
        Route::get('/', IndexOrgStocksBelowMinimumStock::class)->name('index');
        Route::get('/levels', [IndexOrgStocksBelowMinimumStock::class, 'levels'])->name('levels');
    });

    Route::prefix('suspicious-values')->as('suspicious_values.')->group(function () {
        Route::get('/', IndexStockValueFindings::class)->name('index');
    });

    Route::prefix('negative-stocks')->as('negative_stocks.')->group(function () {
        Route::get('/', IndexNegativeLocationOrgStocks::class)->name('index');
    });

    Route::prefix('wrong-weights')->as('wrong_weights.')->group(function () {
        Route::get('/', IndexOrgStocksWithWrongWeight::class)->name('index');
    });

    Route::prefix('orphans-from-product')->as('orphan-product.')->group(function () {
        Route::get('/all', IndexOrgStocksWithNoProducts::class)->name('index');
        Route::get('/current', [IndexOrgStocksWithNoProducts::class, 'current'])->name('current');
        Route::get('/active', [IndexOrgStocksWithNoProducts::class, 'active'])->name('active');
        Route::get('/in-process', [IndexOrgStocksWithNoProducts::class, 'inProcess'])->name('inProcess');
        Route::get('/discontinuing', [IndexOrgStocksWithNoProducts::class, 'discontinuing'])->name('discontinuing');
        Route::get('/discontinued', [IndexOrgStocksWithNoProducts::class, 'discontinued'])->name('discontinued');
        Route::get('/abnormality', [IndexOrgStocksWithNoProducts::class, 'abnormality'])->name('abnormality');
    });

    Route::prefix('all')->as('all_org_stocks.')->group(function () {
        Route::get('/', IndexOrgStocks::class)->name('index');
        Route::get('/export', ExportOrgStocks::class)->name('export');

        Route::prefix('{orgStock}')->group(function () {
            Route::get('', ShowOrgStock::class)->name('show');
            Route::get('/edit', EditOrgStock::class)->name('edit');
            Route::get('/stock-history', ShowOrgStockStockHistory::class)->name('show.stock_history');
            Route::get('/stock-history/export', ExportOrgStockFifoChanges::class)->name('show.stock_history.export');
            Route::get('/procurement', ShowOrgStockProcurement::class)->name('show.procurement');
            Route::get('/labels', ShowOrgStockLabels::class)->name('show.labels');
            Route::get('/products', ShowOrgStockProducts::class)->name('show.products');
            Route::get('/delivery_notes', IndexDeliveryNotesInOrgStock::class)->name('show.delivery_notes');
            Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
            Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
        });
    });

    Route::prefix('current')->as('current_org_stocks.')->group(function () {
        Route::get('/', [IndexOrgStocks::class, 'current'])->name('index');
        Route::prefix('{orgStock}')->group(function () {
            Route::get('', ShowOrgStock::class)->name('show');
            Route::get('/edit', EditOrgStock::class)->name('edit');
            Route::get('/composition', EditOrgStockComposition::class)->name('composition');
            Route::get('/stock-history', ShowOrgStockStockHistory::class)->name('show.stock_history');
            Route::get('/stock-history/export', ExportOrgStockFifoChanges::class)->name('show.stock_history.export');
            Route::get('/procurement', ShowOrgStockProcurement::class)->name('show.procurement');
            Route::get('/labels', ShowOrgStockLabels::class)->name('show.labels');
            Route::get('/products', ShowOrgStockProducts::class)->name('show.products');
            Route::get('/delivery_notes', IndexDeliveryNotesInOrgStock::class)->name('show.delivery_notes');
            Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
            Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
        });
    });

    Route::prefix('active')->as('active_org_stocks.')->group(function () {
        Route::get('/', [IndexOrgStocks::class, 'active'])->name('index');
        Route::prefix('{orgStock}')->group(function () {
            Route::get('', ShowOrgStock::class)->name('show');
            Route::get('/edit', EditOrgStock::class)->name('edit');
            Route::get('/stock-history', ShowOrgStockStockHistory::class)->name('show.stock_history');
            Route::get('/stock-history/export', ExportOrgStockFifoChanges::class)->name('show.stock_history.export');
            Route::get('/procurement', ShowOrgStockProcurement::class)->name('show.procurement');
            Route::get('/labels', ShowOrgStockLabels::class)->name('show.labels');
            Route::get('/products', ShowOrgStockProducts::class)->name('show.products');
            Route::get('/delivery_notes', IndexDeliveryNotesInOrgStock::class)->name('show.delivery_notes');
            Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
            Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
        });
    });

    Route::prefix('in-process')->as('in_process_org_stocks.')->group(function () {
        Route::get('/', [IndexOrgStocks::class, 'inProcess'])->name('index');
        Route::prefix('{orgStock}')->group(function () {
            Route::get('', ShowOrgStock::class)->name('show');
            Route::get('/edit', EditOrgStock::class)->name('edit');
            Route::get('/stock-history', ShowOrgStockStockHistory::class)->name('show.stock_history');
            Route::get('/stock-history/export', ExportOrgStockFifoChanges::class)->name('show.stock_history.export');
            Route::get('/procurement', ShowOrgStockProcurement::class)->name('show.procurement');
            Route::get('/labels', ShowOrgStockLabels::class)->name('show.labels');
            Route::get('/products', ShowOrgStockProducts::class)->name('show.products');
            Route::get('/delivery_notes', IndexDeliveryNotesInOrgStock::class)->name('show.delivery_notes');
            Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
            Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
        });
    });

    Route::prefix('discontinuing')->as('discontinuing_org_stocks.')->group(function () {
        Route::get('/', [IndexOrgStocks::class, 'discontinuing'])->name('index');
        Route::prefix('{orgStock}')->group(function () {
            Route::get('', ShowOrgStock::class)->name('show');
            Route::get('/edit', EditOrgStock::class)->name('edit');
            Route::get('/stock-history', ShowOrgStockStockHistory::class)->name('show.stock_history');
            Route::get('/stock-history/export', ExportOrgStockFifoChanges::class)->name('show.stock_history.export');
            Route::get('/procurement', ShowOrgStockProcurement::class)->name('show.procurement');
            Route::get('/labels', ShowOrgStockLabels::class)->name('show.labels');
            Route::get('/products', ShowOrgStockProducts::class)->name('show.products');
            Route::get('/delivery_notes', IndexDeliveryNotesInOrgStock::class)->name('show.delivery_notes');
            Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
            Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
        });
    });

    Route::prefix('discontinued')->as('discontinued_org_stocks.')->group(function () {
        Route::get('/', [IndexOrgStocks::class, 'discontinued'])->name('index');
        Route::prefix('{orgStock}')->group(function () {
            Route::get('', ShowOrgStock::class)->name('show');
            Route::get('/edit', EditOrgStock::class)->name('edit');
            Route::get('/stock-history', ShowOrgStockStockHistory::class)->name('show.stock_history');
            Route::get('/stock-history/export', ExportOrgStockFifoChanges::class)->name('show.stock_history.export');
            Route::get('/procurement', ShowOrgStockProcurement::class)->name('show.procurement');
            Route::get('/labels', ShowOrgStockLabels::class)->name('show.labels');
            Route::get('/products', ShowOrgStockProducts::class)->name('show.products');
            Route::get('/delivery_notes', IndexDeliveryNotesInOrgStock::class)->name('show.delivery_notes');
            Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
            Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
        });
    });

    Route::prefix('abnormality')->as('abnormality_org_stocks.')->group(function () {
        Route::get('/', [IndexOrgStocks::class, 'abnormality'])->name('index');
        Route::prefix('{orgStock}')->group(function () {
            Route::get('', ShowOrgStock::class)->name('show');
            Route::get('/edit', EditOrgStock::class)->name('edit');
            Route::get('/stock-history', ShowOrgStockStockHistory::class)->name('show.stock_history');
            Route::get('/stock-history/export', ExportOrgStockFifoChanges::class)->name('show.stock_history.export');
            Route::get('/procurement', ShowOrgStockProcurement::class)->name('show.procurement');
            Route::get('/labels', ShowOrgStockLabels::class)->name('show.labels');
            Route::get('/products', ShowOrgStockProducts::class)->name('show.products');
            Route::get('/delivery_notes', IndexDeliveryNotesInOrgStock::class)->name('show.delivery_notes');
            Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
            Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
        });
    });
});

Route::prefix('families')->as('org_stock_families.')->group(function () {
    Route::get('', IndexOrgStockFamilies::class)->name('index');
    Route::get('/active', [IndexOrgStockFamilies::class, 'active'])->name('active.index');
    Route::get('/in-process', [IndexOrgStockFamilies::class, 'inProcess'])->name('in-process.index');
    Route::get('/discontinuing', [IndexOrgStockFamilies::class, 'discontinuing'])->name('discontinuing.index');
    Route::get('/discontinued', [IndexOrgStockFamilies::class, 'discontinued'])->name('discontinued.index');
    Route::get('/gb-pallet', [IndexOrgStockFamilies::class, 'gbPallet'])->name('gb_pallet.index');
    Route::get('/export', [ExportStockFamilies::class, 'inOrganisation'])->name('export');
    Route::get('/create', CreateStockFamily::class)->name('create');

    Route::prefix('{orgStockFamily}')->group(function () {
        Route::get('', ShowOrgStockFamily::class)->name('show');
        Route::get('/edit', EditStockFamily::class)->name('edit');
        Route::get('/invoices', IndexInvoicesInOrgStockFamily::class)->name('invoices');
        Route::patch('/gb-pallet', UpdateOrgStockFamilyGbPallet::class)->name('gb_pallet.update');

        Route::name('show.')->group(function () {
            Route::prefix('stocks')->as('org_stocks.')->group(function () {
                Route::get('/', [IndexOrgStocks::class, 'inStockFamily'])->name('index');
                Route::get('/export', [ExportOrgStocks::class, 'inStockFamily'])->name('export');
                Route::get('/create', [CreateStock::class, 'inStockFamily'])->name('create');

                Route::prefix('{orgStock}')->group(function () {
                    Route::get('', [ShowOrgStock::class, 'inStockFamily'])->name('show');
                    Route::get('/stock-history', [ShowOrgStockStockHistory::class, 'inStockFamily'])->name('show.stock_history');
                    Route::get('/stock-history/export', [ExportOrgStockFifoChanges::class, 'inStockFamily'])->name('show.stock_history.export');
                    Route::get('/procurement', [ShowOrgStockProcurement::class, 'inStockFamily'])->name('show.procurement');
                    Route::get('/labels', [ShowOrgStockLabels::class, 'inStockFamily'])->name('show.labels');
                    Route::get('/products', [ShowOrgStockProducts::class, 'inStockFamily'])->name('show.products');
                    Route::get('/delivery_notes', [IndexDeliveryNotesInOrgStock::class, 'inStockFamily'])->name('show.delivery_notes');
                    Route::get('/batch-codes', [IndexBatchCodes::class, 'inOrgStock'])->name('show.batch_codes');
                    Route::get('/batch-codes/create', [CreateBatchCode::class, 'inOrgStock'])->name('show.batch_codes.create');
                });
            });
        });
    });
});


Route::prefix('pallets')->as('pallets.')->group(function () {
    Route::prefix('current')->as('current.')->group(function () {
        Route::get('', IndexPalletsInWarehouse::class)->name('index');
        Route::get('{pallet}', [ShowPallet::class, 'inWarehouse'])->name('show');
        Route::get('{pallet}/edit', [EditPallet::class, 'inWarehouse'])->name('edit');
    });

    Route::prefix('returned')->as('returned.')->group(function () {
        Route::get('', IndexReturnedPalletsInWarehouse::class)->name('index');
        Route::get('{pallet}', [ShowPallet::class, 'inWarehouse'])->name('show');
    });

    Route::prefix('damaged')->as('damaged.')->group(function () {
        Route::get('', IndexDamagedPalletsInWarehouse::class)->name('index');
        Route::get('{pallet}', [ShowPallet::class, 'inWarehouse'])->name('show');
    });

    Route::prefix('lost')->as('lost.')->group(function () {
        Route::get('', IndexLostPalletsInWarehouse::class)->name('index');
        Route::get('{pallet}', [ShowPallet::class, 'inWarehouse'])->name('show');
    });
    Route::post('{pallet}/stored-item-audits/create', CreateStoredItemAuditFromPalletInWarehouse::class)->name('show.stored-item-audit.create');
    Route::get('{pallet}/stored-item-audit/{storedItemAudit}', [ShowStoredItemAuditForPallet::class, 'inWarehouse'])->name('show.stored-item-audit.show');
});

Route::prefix('batch-codes')->as('batch_codes.')->group(function () {
    Route::get('', IndexBatchCodes::class)->name('index');
    Route::get('create', CreateBatchCode::class)->name('create');
    Route::prefix('{batchCode:id}')->withoutScopedBindings()->group(function () {
        Route::get('', ShowBatchCode::class)->name('show');
        Route::get('edit', EditBatchCode::class)->name('edit');
        Route::get('delivery-notes/export', ExportBatchCodeDeliveryNotes::class)->name('delivery_notes.export');
    });
});

Route::prefix('stored-items')->as('stored_items.')->group(function () {
    Route::prefix('current')->as('current.')->group(function () {
        Route::get('', IndexStoredItemsInWarehouse::class)->name('index');
        Route::get('{storedItem}', ShowStoredItem::class)->name('show');
        Route::get('{storedItem}/edit', EditStoredItem::class)->name('edit');
    });
});
