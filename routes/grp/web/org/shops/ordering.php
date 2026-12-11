<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 11 Jan 2024 03:24:21 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Accounting\Invoice\UI\ShowInvoice;
use App\Actions\Accounting\Invoice\UI\ShowRefund;
use App\Actions\Dispatching\DeliveryNote\SetTempPickerToDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UI\CreateReplacementDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNotesInOrdering;
use App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote;
use App\Actions\Dispatching\Shipper\UI\IndexCouriersInShop;
use App\Actions\GoodsIn\ReturnDeliveryNote\UI\IndexReturnDeliveryNotes;
use App\Actions\GoodsIn\ReturnDeliveryNote\UI\ShowReturnDeliveryNote;
use App\Actions\Ordering\CheckoutAbandonment\UI\IndexCheckoutAbandonments;
use App\Actions\Ordering\Invoice\UI\IndexInvoices;
use App\Actions\Ordering\Order\DownloadOrderTransactionsTemplate;
use App\Actions\Ordering\Order\PdfProformaInvoice;
use App\Actions\Ordering\Order\UI\EditOrder;
use App\Actions\Ordering\Order\UI\IndexOrderChannels;
use App\Actions\Ordering\Order\UI\IndexOrders;
use App\Actions\Ordering\Order\UI\ShowOrder;
use App\Actions\Ordering\Purge\UI\CreatePurge;
use App\Actions\Ordering\Purge\UI\EditPurge;
use App\Actions\Ordering\Purge\UI\IndexPurges;
use App\Actions\Ordering\Purge\UI\ShowPurge;
use App\Actions\Ordering\UI\IndexTopCountriesInShop;
use App\Actions\Ordering\UI\IndexWaitingCrmItemsGrouped;
use App\Actions\Ordering\UI\ShowOrderingDashboard;
use App\Actions\Ordering\UI\ShowOrdersBacklog;
use App\Actions\Catalogue\Shop\External\Shopify\GetShopifyOrdersInShop;
use Illuminate\Support\Facades\Route;

Route::get('', ShowOrderingDashboard::class)->name('dashboard');


Route::get('/backlog', ShowOrdersBacklog::class)->name('backlog');
Route::get('/backlog/waiting_items', IndexWaitingCrmItemsGrouped::class)->name('backlog.waiting_items');
Route::get('/bank-payments', [\App\Actions\Accounting\BankTransaction\UI\IndexBankIncoming::class, 'inShop'])->name('bank_payments');


Route::get('/orders/', IndexOrders::class)->name('orders.index');
Route::post('/orders/fetch-shopify-orders', GetShopifyOrdersInShop::class)->name('orders.fetch_shopify_orders');
Route::get('/channels', [IndexOrderChannels::class, 'inShop'])->name('channels.index');
Route::get('/invoices/', IndexInvoices::class)->name('invoices.index');
Route::get('/exports-without-proof', App\Actions\Dispatching\ExportProof\UI\IndexExportsWithoutOurShipment::class)->name('export_proof.index');
Route::get('/checkout-abandonments', IndexCheckoutAbandonments::class)->name('checkout_abandonments.index');


Route::get('/orders/delivery_notes', IndexDeliveryNotesInOrdering::class)->name('delivery-notes.index');
Route::get('/orders/couriers', IndexCouriersInShop::class)->name('couriers.index');
Route::get('/orders/countries', IndexTopCountriesInShop::class)->name('countries.index');
Route::get('/orders/delivery_notes/{deliveryNote}', [ShowDeliveryNote::class, 'inOrderingInShop'])->name('delivery-notes.show');
Route::patch('delivery-note/{deliveryNote}/set-temp-picker', SetTempPickerToDeliveryNote::class)->name('orders.show.delivery-note.temp-picker');

Route::prefix('orders/{order}')->group(function () {
    Route::get('', ShowOrder::class)->name('orders.show');
    Route::get('edit', EditOrder::class)->name('orders.edit');
    Route::get('invoices/{invoice}', [ShowInvoice::class, 'inOrderShop'])->name('orders.show.invoices.show');
    Route::get('invoices/{invoice}/refunds/{refund}', [ShowRefund::class, 'inInvoiceInOrderInShop'])->name('orders.show.invoices.show.refunds.show');
    Route::get('refunds/{refund}', [ShowRefund::class, 'inOrderShop'])->name('orders.show.refunds.show');


    Route::get('delivery-note/{deliveryNote}', [ShowDeliveryNote::class, 'inOrderInShop'])->name('orders.show.delivery-note');
    Route::get('replacement', CreateReplacementDeliveryNote::class)->name('orders.show.replacement.create');
    Route::get('order-transaction-templates', DownloadOrderTransactionsTemplate::class)->name('order.uploads.templates');
    Route::get('proforma-invoice', PdfProformaInvoice::class)->name('proforma_invoice.download');
});

Route::get('/purges/', IndexPurges::class)->name('purges.index');
Route::get('/purges/create', CreatePurge::class)->name('purges.create');

Route::prefix('purges/{purge:id}')->group(function () {
    Route::get('', ShowPurge::class)->name('purges.show');
    Route::get('edit', EditPurge::class)->name('purges.edit');
    Route::get('order/{order}', [ShowOrder::class, 'inPurge'])->name('purges.order')->withoutScopedBindings();
});

Route::name('return_delivery_notes.')->prefix('returns-dn')->group(function () {
    Route::get('/', [IndexReturnDeliveryNotes::class, 'inShop'])->name('index');
    Route::get('/{returnDeliveryNote}', [ShowReturnDeliveryNote::class, 'inShop'])->name('show');
});
