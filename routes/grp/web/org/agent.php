<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 09 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Procurement\OrgSupplierProducts\Json\GetOrgSupplierProductLabelsPlan;
use App\Actions\Procurement\OrgSupplierProducts\PdfOrgSupplierProductLabels;
use App\Actions\Chat\Whatsapp\GetWhatsappPhoneNumberStatus;
use App\Actions\Chat\Whatsapp\GetWhatsappSubscribedApps;
use App\Actions\Comms\Mailbox\ConnectProcurementMailbox;
use App\Actions\Comms\Mailbox\DisconnectProcurementMailbox;
use App\Actions\GoodsIn\StockDelivery\ExportStockDeliveries;
use App\Actions\GoodsIn\StockDelivery\PdfStockDelivery;
use App\Actions\GoodsIn\StockDelivery\ExportStockDeliveryItems;
use App\Actions\GoodsIn\StockDelivery\StoreAgentStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UI\CreateStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UI\IndexStockDeliveries;
use App\Actions\GoodsIn\StockDelivery\UI\ShowAgentContainersBoard;
use App\Actions\GoodsIn\StockDelivery\UI\EditStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UI\ShowStockDelivery;
use App\Actions\Procurement\AgentLabel\DownloadAgentArtefactLabelPdf;
use App\Actions\SupplyChain\SupplierProduct\UI\IndexRepairSupplierProducts;
use App\Actions\Procurement\AgentLabel\FetchAgentOrgStockBarcodeLabelOptions;
use App\Actions\Procurement\AgentLabel\PdfAgentOrgStockBarcodeLabels;
use App\Actions\Procurement\AgentLabel\PdfAgentOrgStockBarcodeLabel;
use App\Actions\Procurement\AgentLabel\CheckAgentOrgStockBarcodeLabels;
use App\Actions\Procurement\AgentLabel\UI\IndexAgentBarcodes;
use App\Actions\Procurement\AgentLabel\UI\IndexAgentLabels;
use App\Actions\Procurement\AgentGoodsReceipt\CancelAgentGoodsReceipt;
use App\Actions\Procurement\AgentGoodsReceipt\CheckAgentGoodsReceiptItem;
use App\Actions\Procurement\AgentGoodsReceipt\CheckAgentGoodsReceiptItems;
use App\Actions\Procurement\AgentGoodsReceipt\DeleteAgentGoodsReceiptAttachment;
use App\Actions\Procurement\AgentGoodsReceipt\PdfAgentGoodsReceiptNote;
use App\Actions\Procurement\AgentGoodsReceipt\StoreAgentGoodsReceipt;
use App\Actions\Procurement\AgentGoodsReceipt\UI\IndexAgentGoodsReceipts;
use App\Actions\Procurement\AgentGoodsReceipt\UI\ShowAgentGoodsReceipt;
use App\Actions\Procurement\AgentGoodsReceipt\UploadAgentGoodsReceiptAttachments;
use App\Actions\Procurement\AgentWarehouseStock\UI\GetAgentProductsInProductionToReceive;
use App\Actions\Procurement\AgentWarehouseStock\UI\IndexAgentProductsInProduction;
use App\Actions\Procurement\AgentWarehouseStock\UI\IndexAgentReceivedProducts;
use App\Actions\Procurement\AgentWarehouseStock\DeleteImportedAgentWarehouseStock;
use App\Actions\Procurement\AgentWarehouseStock\PackAgentWarehouseStock;
use App\Actions\Procurement\AgentWarehouseStock\PackAgentWarehouseStocks;
use App\Actions\Procurement\AgentWarehouseStock\UnpackAgentWarehouseStock;
use App\Actions\Procurement\AgentWarehouseStock\LinkAgentWarehouseStockToPurchaseOrderTransaction;
use App\Actions\Procurement\AgentWarehouseStock\UI\GetAgentWarehouseStockPurchaseOrderLines;
use App\Actions\Procurement\AgentWarehouseStock\UI\IndexAgentWarehouseStocks;
use App\Actions\Procurement\AgentWarehouseStock\UI\IndexAgentKeptAtAgent;
use App\Actions\Procurement\OrgSupplier\UI\EditOrgSupplier;
use App\Actions\Procurement\OrgSupplier\UI\IndexOrgSuppliers;
use App\Actions\Procurement\OrgSupplier\UI\ShowOrgSupplier;
use App\Actions\Procurement\OrgSupplierProducts\UI\EditOrgSupplierProduct;
use App\Actions\Procurement\OrgSupplierProducts\UI\IndexOrgSupplierProducts;
use App\Actions\Procurement\OrgSupplierProducts\UI\ShowOrgSupplierProduct;
use App\Actions\Procurement\PurchaseOrder\ExportPurchaseOrders;
use App\Actions\Procurement\PurchaseOrder\ExportPurchaseOrderTransactions;
use App\Actions\Procurement\PurchaseOrder\PdfPackingInstructions;
use App\Actions\Procurement\PurchaseOrder\OpenPurchaseOrderLabels;
use App\Actions\Procurement\PurchaseOrder\PdfPurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\PdfSelectedPurchaseOrders;
use App\Actions\Procurement\PurchaseOrder\UI\EditPurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UI\GetAgentIncomingPurchaseOrdersCount;
use App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderChasePanel;
use App\Actions\Procurement\PurchaseOrder\UI\IndexPurchaseOrders;
use App\Actions\Procurement\PurchaseOrder\UI\ShowAgentPurchaseOrdersBoard;
use App\Actions\Procurement\PurchaseOrder\UI\ShowAgentOrdersBacklog;
use App\Actions\Procurement\PurchaseOrder\UI\ShowAgentPurchaseOrdersOverview;
use App\Actions\Procurement\PurchaseOrder\UI\IndexAgentOrderLines;
use App\Actions\Procurement\PurchaseOrder\UI\ShowAgentPurchaseOrdersDashboard;
use App\Actions\Procurement\PurchaseOrder\UI\ShowAgentPurchaseOrdersReports;
use App\Actions\Procurement\PurchaseOrder\UI\ShowPurchaseOrder;
use App\Actions\Procurement\ShoppingListItem\CherryPickShoppingListItems;
use App\Actions\Procurement\ShoppingListItem\DeleteShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\ProposeDismissShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\ResolveDismissShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\StoreShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\StoreShoppingListItems;
use App\Actions\Procurement\ShoppingListItem\UI\IndexShoppingListItems;
use App\Actions\Procurement\ShoppingListItem\UI\ShowShoppingListBoard;
use App\Actions\Procurement\ShoppingListItem\UpdateShoppingListItem;
use App\Actions\Procurement\Settings\UI\EditProcurementSettings;
use App\Actions\Procurement\Settings\UpdateProcurementSettings;
use App\Actions\Procurement\SupplierMessage\AssignSupplierMessage;
use App\Actions\Procurement\SupplierMessage\AttachSupplierMessageAttachment;
use App\Actions\Procurement\SupplierMessage\DownloadSupplierMessageAttachment;
use App\Actions\Procurement\SupplierMessage\SendSupplierEmail;
use App\Actions\Procurement\SupplierMessage\UI\IndexSupplierMessages;
use App\Actions\Procurement\SupplierMessage\UI\ShowSupplierMessage;
use App\Actions\Procurement\SupplierMessage\Whatsapp\SendSupplierWhatsappMessage;
use App\Actions\SupplyChain\AgentSupplierPurchaseOrder\UI\ShowAgentSupplierPurchaseOrder;
use App\Actions\SupplyChain\AgentPayment\UI\IndexAgentLedger;
use App\Actions\SupplyChain\DepositRequest\UI\CreateAgentMoneyRequest;
use App\Actions\SupplyChain\DepositRequest\UI\IndexAgentMoneyRequests;
use App\Actions\SupplyChain\AgentPayment\UI\ShowAgentAccountingDashboard;
use App\Actions\SupplyChain\Supplier\UI\CreateSupplier;
use App\Actions\SupplyChain\SupplierShareLink\UI\ShowSupplierDirectLink;
use App\Actions\SupplyChain\SupplierShareLink\UI\ShowSupplierPortalAccess;
use App\Actions\SupplyChain\SupplierShareLink\UI\ShowSupplierPortalContact;
use App\Actions\Inventory\OrgStock\UI\IndexOrgStocks;
use App\Actions\Procurement\AgentOrder\ExportCombinedSupplierSheet;
use App\Actions\Procurement\AgentOrder\UI\IndexAgentSharedSuppliers;
use App\Actions\Procurement\OrgAgent\UI\IndexAgentSalesProducts;
use App\Actions\Procurement\OrgAgent\UI\IndexAgentSalesSuppliers;
use App\Actions\Procurement\OrgAgent\UI\ShowAgentSales;
use App\Actions\Procurement\OrgAgent\UI\ShowOrgAgent;
use App\Actions\Procurement\OrgAgent\UI\ShowAgentOrderPipeline;
use App\Actions\Procurement\OrgSupplier\UI\IndexOrgAgentSuppliers;
use App\Actions\SupplyChain\AgentInvoice\DeleteAgentInvoice;
use App\Actions\SupplyChain\AgentInvoice\PdfAgentInvoice;
use App\Actions\SupplyChain\AgentInvoice\StoreAgentInvoice;
use App\Actions\SupplyChain\AgentInvoice\UI\IndexAgentInvoiceCommission;
use App\Actions\SupplyChain\AgentInvoice\UI\IndexAgentInvoices;
use App\Actions\SupplyChain\AgentInvoice\UI\ShowAgentCommissionInvoice;
use App\Actions\SupplyChain\AgentMonthlyInvoice\PdfAgentMonthlyInvoice;
use App\Http\Middleware\ResolveAgentOrganisationSelection;
use Illuminate\Support\Facades\Route;

Route::prefix('suppliers')->as('org_suppliers.')->group(function () {
    Route::get('', IndexOrgSuppliers::class)->name('index');
    Route::get('create-new', [CreateSupplier::class, 'inOrganisation'])->name('create_new');
    Route::get('{supplier}', ShowOrgSupplier::class)->middleware(ResolveAgentOrganisationSelection::class)->name('show');
    Route::get('{supplier}/edit', EditOrgSupplier::class)->middleware(ResolveAgentOrganisationSelection::class)->name('edit');
    Route::get('{supplier}/purchase-order/{purchaseOrder}', [ShowPurchaseOrder::class, 'inOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.purchase-orders.show');
    Route::get('{supplier}/supplier-products', [IndexOrgSupplierProducts::class, 'inOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.supplier_products.index');
    Route::get('{supplier}/supplier-products/{supplierProduct}', [ShowOrgSupplierProduct::class, 'inOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.supplier_products.show');
    Route::get('{supplier}/purchase-orders', [IndexPurchaseOrders::class, 'inOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.purchase_orders.index');
    Route::get('{supplier}/containers', [IndexStockDeliveries::class, 'inOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.stock_deliveries.index');
    Route::get('{supplier}/repair', IndexRepairSupplierProducts::class)->middleware(ResolveAgentOrganisationSelection::class)->name('show.repair_supplier_products.index');
    Route::get('{supplier}/supplier-portal', [ShowSupplierPortalAccess::class, 'inAgentOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.supplier_portal');
    Route::get('{supplier}/supplier-portal/links/{supplierShareLink}', [ShowSupplierDirectLink::class, 'inAgentOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.supplier_portal.links.show')->withoutScopedBindings();
    Route::get('{supplier}/supplier-portal/emails/{supplierPortalContact}', [ShowSupplierPortalContact::class, 'inAgentOrgSupplier'])->middleware(ResolveAgentOrganisationSelection::class)->name('show.supplier_portal.emails.show')->withoutScopedBindings();
});

Route::prefix('supplier-products')->as('org_supplier_products.')->group(function () {
    Route::get('', IndexOrgSupplierProducts::class)->name('index');
    Route::get('labels', PdfOrgSupplierProductLabels::class)->name('labels');
    Route::get('labels/plan', GetOrgSupplierProductLabelsPlan::class)->name('labels.plan');
    Route::get('{supplierProduct}', ShowOrgSupplierProduct::class)->middleware(ResolveAgentOrganisationSelection::class)->name('show');
    Route::get('{supplierProduct}/edit', EditOrgSupplierProduct::class)->middleware(ResolveAgentOrganisationSelection::class)->name('edit');
});

Route::get('sales', ShowAgentSales::class)->name('sales.dashboard');
Route::get('sales/suppliers', IndexAgentSalesSuppliers::class)->name('sales.suppliers.index');
Route::get('sales/suppliers/{supplier}', [ShowAgentSales::class, 'inSupplier'])->name('sales.suppliers.show');
Route::get('sales/products', IndexAgentSalesProducts::class)->name('sales.products.index');

Route::prefix('purchase-orders')->as('purchase_orders.')->group(function () {
    Route::get('', ShowAgentPurchaseOrdersDashboard::class)->name('dashboard');
    Route::get('list', IndexPurchaseOrders::class)->name('index');
    Route::get('shared-suppliers', IndexAgentSharedSuppliers::class)->name('shared_suppliers');
    Route::get('shared-suppliers/{supplier}/sheet', ExportCombinedSupplierSheet::class)->name('shared_suppliers.sheet');
    Route::get('board', ShowAgentPurchaseOrdersBoard::class)->name('board');
    Route::get('overview', ShowAgentPurchaseOrdersOverview::class)->name('overview');
    Route::get('reports', ShowAgentPurchaseOrdersReports::class)->name('reports');
    Route::get('export', ExportPurchaseOrders::class)->name('export');
    Route::get('selected-pdf/{filename?}', PdfSelectedPurchaseOrders::class)->name('selected_pdf');
    Route::get('{purchaseOrder:id}/chase-panel', GetPurchaseOrderChasePanel::class)->name('chase_panel')->withoutScopedBindings();
    Route::get('{purchaseOrder}', ShowPurchaseOrder::class)->name('show');
    Route::get('{purchaseOrder}/edit', EditPurchaseOrder::class)->name('edit');
    Route::get('{purchaseOrder}/pdf/{filename?}', PdfPurchaseOrder::class)->name('pdf');
    Route::get('{purchaseOrder}/packing-instructions/{filename?}', PdfPackingInstructions::class)->name('packing_instructions');
    Route::get('{purchaseOrder}/labels', OpenPurchaseOrderLabels::class)->name('labels');
    Route::get('{purchaseOrder}/transactions-export', ExportPurchaseOrderTransactions::class)->name('transactions.export');
});

Route::get('orders', ShowAgentOrdersBacklog::class)->name('orders.index');
Route::get('orders/lines', IndexAgentOrderLines::class)->name('orders.lines');

Route::get('incoming-purchase-orders', [IndexPurchaseOrders::class, 'inAgentIncoming'])->name('incoming_purchase_orders.index');
Route::get('incoming-purchase-orders/count', GetAgentIncomingPurchaseOrdersCount::class)->name('incoming_purchase_orders.count');
Route::get('incoming-purchase-orders/{purchaseOrder}', ShowPurchaseOrder::class)->name('incoming_purchase_orders.show');

Route::prefix('client-orders')->as('agent_supplier_purchase_orders.')->group(function () {
    Route::get('{agentSupplierPurchaseOrder}', [ShowAgentSupplierPurchaseOrder::class, 'inOrganisation'])->name('show');
});

Route::prefix('containers')->as('stock_deliveries.')->group(function () {
    Route::get('', IndexStockDeliveries::class)->name('index');
    Route::post('', StoreAgentStockDelivery::class)->name('store');
    Route::get('create', [CreateStockDelivery::class, 'inAgent'])->name('create');
    Route::get('current', [IndexStockDeliveries::class, 'inAgentCurrent'])->name('current');
    Route::get('past', [IndexStockDeliveries::class, 'inAgentPast'])->name('past');
    Route::get('board', ShowAgentContainersBoard::class)->name('board');
    Route::get('export', ExportStockDeliveries::class)->name('export');
    Route::get('{stockDelivery}', ShowStockDelivery::class)->name('show');
    Route::get('{stockDelivery}/edit', [EditStockDelivery::class, 'inAgent'])->name('edit');
    Route::get('{stockDelivery}/pdf/{filename?}', PdfStockDelivery::class)->name('pdf');
    Route::get('{stockDelivery}/csv', ExportStockDeliveryItems::class)->name('csv');
});

Route::get('warehouse', IndexAgentWarehouseStocks::class)->name('warehouse.index');
Route::get('warehouse/kept-at-agent', IndexAgentKeptAtAgent::class)->name('warehouse.kept_at_agent');
Route::patch('warehouse/pack', PackAgentWarehouseStocks::class)->name('warehouse.pack_many');
Route::patch('warehouse/{agentWarehouseStock:id}/pack', PackAgentWarehouseStock::class)->name('warehouse.pack')->withoutScopedBindings();
Route::patch('warehouse/{agentWarehouseStock:id}/unpack', UnpackAgentWarehouseStock::class)->name('warehouse.unpack')->withoutScopedBindings();
Route::get('warehouse/{agentWarehouseStock:id}/purchase-order-lines', GetAgentWarehouseStockPurchaseOrderLines::class)->name('warehouse.purchase_order_lines')->withoutScopedBindings();
Route::patch('warehouse/{agentWarehouseStock:id}/link-purchase-order', LinkAgentWarehouseStockToPurchaseOrderTransaction::class)->name('warehouse.link_purchase_order')->withoutScopedBindings();
Route::delete('warehouse/{agentWarehouseStock:id}/imported', DeleteImportedAgentWarehouseStock::class)->name('warehouse.delete_imported')->withoutScopedBindings();
Route::get('warehouse/in-production', IndexAgentProductsInProduction::class)->name('warehouse.in_production');
Route::get('warehouse/in-production/to-receive', GetAgentProductsInProductionToReceive::class)->name('warehouse.in_production.to_receive');
Route::post('warehouse/in-production/receive', StoreAgentGoodsReceipt::class)->name('warehouse.in_production.receive');

Route::prefix('warehouse/received')->as('warehouse.received.')->group(function () {
    Route::get('', IndexAgentReceivedProducts::class)->name('index');
    Route::get('goods-receipts', IndexAgentGoodsReceipts::class)->name('goods_receipts.index');
    Route::post('goods-receipts/items/check', CheckAgentGoodsReceiptItems::class)->name('goods_receipts.items.check_many');
    Route::get('goods-receipts/{agentGoodsReceipt}', ShowAgentGoodsReceipt::class)->name('goods_receipts.show');
    Route::post('goods-receipts/{agentGoodsReceipt}/cancel', CancelAgentGoodsReceipt::class)->name('goods_receipts.cancel');
    Route::post('goods-receipts/{agentGoodsReceipt}/photos', UploadAgentGoodsReceiptAttachments::class)->name('goods_receipts.photos.store');
    Route::delete('goods-receipts/{agentGoodsReceipt}/photos/{media:id}', DeleteAgentGoodsReceiptAttachment::class)->name('goods_receipts.photos.destroy')->withoutScopedBindings();
    Route::get('goods-receipts/{agentGoodsReceipt}/receipt-note', PdfAgentGoodsReceiptNote::class)->name('goods_receipts.receipt_note');
    Route::post('goods-receipts/{agentGoodsReceipt}/items/{agentGoodsReceiptItem:id}/check', CheckAgentGoodsReceiptItem::class)->name('goods_receipts.items.check')->withoutScopedBindings();
});

Route::get('barcodes', IndexAgentBarcodes::class)->name('agent_barcodes.index');

Route::prefix('agent-accounting')->as('accounting.')->group(function () {
    Route::get('', ShowAgentAccountingDashboard::class)->name('dashboard');
    Route::get('deposit-requests', IndexAgentMoneyRequests::class)->name('deposit_requests.index');
    Route::get('deposit-requests/create', CreateAgentMoneyRequest::class)->name('deposit_requests.create');
    Route::get('invoices', IndexAgentInvoices::class)->name('invoices.index');
    Route::get('invoice-commission', IndexAgentInvoiceCommission::class)->name('invoice_commission.index');
    Route::get('commission', ShowAgentCommissionInvoice::class)->name('commission.index');
    Route::get('monthly-invoices/{agentMonthlyInvoice:id}/pdf', PdfAgentMonthlyInvoice::class)->name('monthly_invoices.pdf')->withoutScopedBindings();
    Route::get('ledger', IndexAgentLedger::class)->name('ledger.index');
});

Route::prefix('labels')->as('agent_labels.')->group(function () {
    Route::get('', IndexAgentLabels::class)->name('index');
    Route::get('{orgStock:id}/{label:id}/pdf', DownloadAgentArtefactLabelPdf::class)->name('pdf')->withoutScopedBindings();
    Route::get('barcode-labels', PdfAgentOrgStockBarcodeLabels::class)->name('barcode_labels');
    Route::get('barcode-labels/check', CheckAgentOrgStockBarcodeLabels::class)->name('barcode_labels.check');
    Route::get('{orgStock:id}/barcode-label', PdfAgentOrgStockBarcodeLabel::class)->name('barcode_label')->withoutScopedBindings();
    Route::get('{orgStock:id}/barcode-label-options', FetchAgentOrgStockBarcodeLabelOptions::class)->name('barcode_label_options')->withoutScopedBindings();
});

Route::prefix('inbox')->as('supplier_messages.')->group(function () {
    Route::get('', IndexSupplierMessages::class)->name('index');
    Route::post('send', SendSupplierEmail::class)->name('send');
    Route::post('whatsapp', SendSupplierWhatsappMessage::class)->name('whatsapp');
    Route::post('{supplierMessage}/reply', [SendSupplierEmail::class, 'inReply'])->name('reply')->withoutScopedBindings();
    Route::get('{supplierMessage}', ShowSupplierMessage::class)->name('show')->withoutScopedBindings();
    Route::post('{supplierMessage}/assign', AssignSupplierMessage::class)->name('assign')->withoutScopedBindings();
    Route::get('{supplierMessage}/attachments/{index}', DownloadSupplierMessageAttachment::class)->name('attachment')->whereNumber('index')->withoutScopedBindings();
    Route::post('{supplierMessage}/attachments/{index}/attach', AttachSupplierMessageAttachment::class)->name('attachment.attach')->whereNumber('index')->withoutScopedBindings();
});

Route::prefix('agent-settings')->as('settings.')->group(function () {
    Route::get('', EditProcurementSettings::class)->name('edit');
    Route::patch('', UpdateProcurementSettings::class)->name('update');
    Route::get('mailbox/connect', ConnectProcurementMailbox::class)->name('mailbox.connect');
    Route::post('mailbox/disconnect', DisconnectProcurementMailbox::class)->name('mailbox.disconnect');
    Route::post('whatsapp-phone/status', [GetWhatsappPhoneNumberStatus::class, 'inProcurement'])->name('whatsapp_phone.status');
    Route::post('whatsapp-app/subscribed', [GetWhatsappSubscribedApps::class, 'inProcurement'])->name('whatsapp_app.subscribed');
});

Route::prefix('shopping-list')->as('shopping_list.')->group(function () {
    Route::get('', IndexShoppingListItems::class)->name('index');
    Route::post('bulk', StoreShoppingListItems::class)->name('bulk_store');
    Route::get('board', ShowShoppingListBoard::class)->name('board');
    Route::post('cherry-pick', [CherryPickShoppingListItems::class, 'inOrganisation'])->name('cherry_pick');
    Route::post('{orgSupplierProduct}', StoreShoppingListItem::class)->name('store');
    Route::patch('{shoppingListItem}', UpdateShoppingListItem::class)->name('update');
    Route::delete('{shoppingListItem}', DeleteShoppingListItem::class)->name('destroy');
    Route::post('{shoppingListItem}/propose-dismiss', ProposeDismissShoppingListItem::class)->name('propose_dismiss');
    Route::post('{shoppingListItem}/resolve-dismiss', ResolveDismissShoppingListItem::class)->name('resolve_dismiss');
});

Route::prefix('agents/{orgAgent}')->as('org_agents.show')->group(function () {
    Route::get('', ShowOrgAgent::class);
    Route::get('suppliers', [IndexOrgAgentSuppliers::class, 'inOrgAgent'])->name('.suppliers.index');
    Route::get('purchase-orders', [IndexPurchaseOrders::class, 'inOrgAgent'])->name('.purchase-orders.index');
    Route::get('purchase-order/{purchaseOrder}', [ShowPurchaseOrder::class, 'inOrgAgent'])->name('.purchase-orders.show');
    Route::get('order-pipeline', ShowAgentOrderPipeline::class)->name('.order_pipeline');
    Route::get('org-stocks', [IndexOrgStocks::class, 'inOrgAgent'])->name('.org-stocks.index');
    Route::get('containers', [IndexStockDeliveries::class, 'inOrgAgent'])->name('.stock-deliveries.index');
    Route::get('suppliers/{orgSupplier}', [ShowOrgSupplier::class, 'inOrgAgent'])->name('.suppliers.show');
    Route::get('suppliers/{orgSupplier}/edit', [EditOrgSupplier::class, 'inOrgAgent'])->name('.suppliers.edit');
    Route::get('supplier-products', [IndexOrgSupplierProducts::class, 'inOrgAgent'])->name('.supplier_products.index');
    Route::get('supplier-products/{orgSupplierProduct}', [ShowOrgSupplierProduct::class, 'inOrgAgent'])->name('.supplier_products.show');
});

Route::post('containers/{stockDelivery}/invoice', StoreAgentInvoice::class)->name('agent_invoices.store');
Route::prefix('agent-invoices/{agentInvoice}')->as('agent_invoices.')->group(function () {
    Route::get('pdf', PdfAgentInvoice::class)->name('pdf');
    Route::delete('', DeleteAgentInvoice::class)->name('delete');
});
