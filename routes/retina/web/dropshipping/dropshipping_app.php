<?php

/*
 * Author: Vika Aqordi <aqordivika@yahoo.co.id>
 * Created on: 19-08-2024, Bali, Indonesia
 * Github: https://github.com/aqordeon
 * Copyright: 2024
 *
*/

use App\Actions\Retina\Dropshipping\Ticket\UI\ShowRetinaTicketAttachment;
use App\Actions\Dropshipping\Allegro\User\AuthenticateAllegroAccount;
use App\Actions\Dropshipping\Amazon\AuthorizeRetinaAmazonUser;
use App\Actions\Dropshipping\Amazon\CallbackRetinaAmazonUser;
use App\Actions\Dropshipping\Ebay\AuthorizeRetinaEbayUser;
use App\Actions\Dropshipping\Ebay\CallbackRetinaEbayUser;
use App\Actions\Dropshipping\Ebay\CheckEbayUserAuthorized;
use App\Actions\Dropshipping\Ebay\CheckEbayUserCreating;
use App\Actions\Dropshipping\Ebay\IndexEbayUserPolicies;
use App\Actions\Dropshipping\Ebay\ShowCallbackSuccessRetinaEbayUser;
use App\Actions\Dropshipping\Magento\StoreMagentoUser;
use App\Actions\Dropshipping\ShopifyUser\ClaimShopifyUser;
use App\Actions\Dropshipping\ShopifyUser\DeleteShopifyUser;
use App\Actions\Dropshipping\ShopifyUser\StoreShopifyUser;
use App\Actions\Dropshipping\Tiktok\User\AuthenticateTiktokAccount;
use App\Actions\Dropshipping\WooCommerce\AuthorizeRetinaWooCommerceUser;
use App\Actions\Dropshipping\WooCommerce\Clients\GetRetinaCustomerClientFromWooCommerce;
use App\Actions\Dropshipping\WooCommerce\TestConnectionWooCommerceUser;
use App\Actions\Dropshipping\WooCommerce\CheckWooStatus;
use App\Actions\Fulfilment\Pallet\DownloadDropshippingClientTemplate;
use App\Actions\Ordering\Order\DownloadOrderTransactionsTemplate;
use App\Actions\Retina\Accounting\MitSavedCard\UI\CreateMitSavedCard;
use App\Actions\Retina\Accounting\MitSavedCard\UI\ShowRetinaMitSavedCardsDashboard;
use App\Actions\Retina\Billing\RetinaPdfInvoice;
use App\Actions\Retina\Billing\UI\IndexRetinaDropshippingInvoices;
use App\Actions\Retina\Billing\UI\ShowRetinaDropshippingInvoice;
use App\Actions\Retina\Dropshipping\ApiToken\UI\ShowRetinaApiDropshippingDashboard;
use App\Actions\Retina\Dropshipping\Basket\UI\IndexRetinaBaskets;
use App\Actions\Retina\Dropshipping\Basket\UI\IndexRetinaProductsForBasket;
use App\Actions\Retina\Dropshipping\Basket\UI\IndexRetinaProductsForEmptyBasket;
use App\Actions\Retina\Dropshipping\BackInStock\UI\IndexRetinaDropshippingBackInStocks;
use App\Actions\Retina\Dropshipping\Bundle\UI\IndexRetinaBulkProductImages;
use App\Actions\Retina\Dropshipping\Bundle\UI\ShowRetinaBundle;
use App\Actions\Retina\Dropshipping\Checkout\UI\ShowRetinaDropshippingCheckout;
use App\Actions\Retina\Dropshipping\Client\FetchRetinaCustomerClientFromShopify;
use App\Actions\Retina\Dropshipping\Client\UI\CreateRetinaCustomerClient;
use App\Actions\Retina\Dropshipping\Client\UI\EditRetinaCustomerClient;
use App\Actions\Retina\Dropshipping\Client\UI\IndexRetinaCustomerClients;
use App\Actions\Retina\Dropshipping\Client\UI\ShowRetinaCustomerClient;
use App\Actions\Retina\Dropshipping\CreateRetinaDropshippingCustomerSalesChannel;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\ExportTemplateRetinaPortfolios;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\ReconnectRetinaCustomerSalesChannel;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\RedirectRetinaCustomerSalesChannel;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UI\IndexRetinaDropshippingCustomerSalesChannels;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UI\IndexRetinaRecentCustomerSalesChannelPortfolioUploads;
use App\Actions\Retina\Dropshipping\Orders\ExportRetinaCustomerSalesChannelOrders;
use App\Actions\Retina\Dropshipping\Orders\IndexRetinaDropshippingOrders;
use App\Actions\Retina\Dropshipping\Orders\ShowRetinaDropshippingBasket;
use App\Actions\Retina\Dropshipping\Orders\ShowRetinaDropshippingOrder;
use App\Actions\Retina\Dropshipping\Orders\ShowRetinaDropshippingOrderReview;
use App\Actions\Retina\Dropshipping\Orders\UpdateCustomerOrderTaxCategory;
use App\Actions\Retina\Dropshipping\Portfolio\DownloadPortfoliosCSV;
use App\Actions\Retina\Dropshipping\Portfolio\IndexRetinaPortfolios;
use App\Actions\Retina\Dropshipping\Portfolio\ShowRetinaDropshippingPortfolio;
use App\Actions\Dropshipping\Shopify\Fulfilment\UI\SyncOrderCancellationToShopify;
use App\Actions\Retina\Dropshipping\Product\UI\IndexRetinaFilteredProducts;
use App\Actions\Retina\Ebay\StoreRetinaEbayUser;
use App\Actions\Retina\Ebay\UpdateRetinaEbayUser;
use App\Actions\Retina\Platform\EditRetinaCustomerSalesChannel;
use App\Actions\Retina\Platform\ShowRetinaCustomerSalesChannelDashboard;
use App\Actions\Retina\Dropshipping\Ticket\UI\CreateRetinaTicket;
use App\Actions\Retina\Dropshipping\Ticket\UI\IndexRetinaTickets;
use App\Actions\Retina\Dropshipping\Ticket\UI\ShowRetinaTicket;
use Illuminate\Support\Facades\Route;
use App\Actions\Accounting\Invoice\ExportDropshippingInvoicesByDate;
use App\Actions\Retina\Dropshipping\DeliveryNotes\UI\PdfRetinaDropshippingPackingList;

Route::get('select-products-for-empty-basket', IndexRetinaProductsForEmptyBasket::class)->name('select_products_for_empty_basket');
Route::get('select-products-for-basket/{order:id}', IndexRetinaProductsForBasket::class)->name('select_products_for_basket')->whereNumber('order');

Route::get('bulk-products-images', IndexRetinaBulkProductImages::class)->name('products.images.index');

Route::get('export-template-portfolios', ExportTemplateRetinaPortfolios::class)->name('portfolio_template.export');

Route::prefix('sale-channels')->as('customer_sales_channels.')->group(function () {
    Route::get('{customerSalesChannel}/upload-portfolio-history', IndexRetinaRecentCustomerSalesChannelPortfolioUploads::class)
        ->name('portfolios.bulk_import_history');

    Route::get('/', IndexRetinaDropshippingCustomerSalesChannels::class)->name('index');
    Route::get('/create', CreateRetinaDropshippingCustomerSalesChannel::class)->name('create');

    Route::get('/{customerSalesChannel:id}/redirect', RedirectRetinaCustomerSalesChannel::class)->name('redirect')->whereNumber('customerSalesChannel');

    Route::post('ebay-user', StoreRetinaEbayUser::class)->name('ebay.store');
    Route::patch('ebay-user/{ebayUser}', UpdateRetinaEbayUser::class)->name('ebay.update')->withoutScopedBindings();
    Route::get('ebay-user/{ebayUser}/auth-check', CheckEbayUserAuthorized::class)->name('ebay.auth_check')->withoutScopedBindings();
    Route::get('ebay-user/creating-check', CheckEbayUserCreating::class)->name('ebay.creating_check')->withoutScopedBindings();
    Route::get('ebay-user/{ebayUser}/policies', IndexEbayUserPolicies::class)->name('ebay_policies.index')->withoutScopedBindings();
});

Route::prefix('support')->as('tickets.')->group(function () {
    Route::get('/', IndexRetinaTickets::class)->name('index');
    Route::get('/create', CreateRetinaTicket::class)->name('create');
    Route::get('/{ticket:reference}', ShowRetinaTicket::class)->name('show');
    Route::get('/{ticket:reference}/attachments/{media:ulid}', ShowRetinaTicketAttachment::class)->name('attachments.show')->withoutScopedBindings();
});

Route::prefix('platform')->as('platform.')->group(function () {
    Route::post('shopify-user', StoreShopifyUser::class)->name('shopify_user.store');
    Route::get('shopify-user/claim', ClaimShopifyUser::class)->name('shopify_user.claim');
    Route::delete('shopify-user', DeleteShopifyUser::class)->name('shopify_user.delete');
    Route::patch('shopify-user/{order:id}/sync-cancelled-status', SyncOrderCancellationToShopify::class)->name('shopify_user.order.sync-cancellation')->whereNumber('order');


    Route::post('wc-user/authorize', AuthorizeRetinaWooCommerceUser::class)->name('wc.authorize');
    Route::post('wc-user/{customerSalesChannel}/test-connection', TestConnectionWooCommerceUser::class)->name('wc.test_connection');
    Route::delete('wc-user', DeleteShopifyUser::class)->name('wc.delete');
    Route::post('wc-user/{customerSalesChannel}/check-status', CheckWooStatus::class)->name('wc.check_status');

    Route::post('ebay-user/authorize', AuthorizeRetinaEbayUser::class)->name('ebay.authorize');
    Route::get('ebay-user-callback', CallbackRetinaEbayUser::class)->name('ebay.callback');
    Route::get('ebay-user-callback/success', ShowCallbackSuccessRetinaEbayUser::class)->name('ebay_callback.success');
    Route::get('woo-user-callback/success', ShowCallbackSuccessRetinaEbayUser::class)->name('woo_callback.success');

    Route::post('amazon-user/authorize', AuthorizeRetinaAmazonUser::class)->name('amazon.authorize');
    Route::get('amazon-user-callback', CallbackRetinaAmazonUser::class)->name('amazon.callback');

    Route::post('magento/authorize', StoreMagentoUser::class)->name('magento.store');
});



Route::prefix('channels/{customerSalesChannel}')->as('customer_sales_channels.')->group(function () {
    Route::get('/', ShowRetinaCustomerSalesChannelDashboard::class)->name('show');
    Route::get('/edit', EditRetinaCustomerSalesChannel::class)->name('edit');
    Route::get('filtered-products', IndexRetinaFilteredProducts::class)->name('filtered_products.index');

    Route::get('bundles/{bundle:id}', ShowRetinaBundle::class)->name('bundles.show')->withoutScopedBindings()->whereNumber('bundle');

    Route::prefix('basket')->as('basket.')->group(function () {
        Route::get('/', IndexRetinaBaskets::class)->name('index');
        Route::get('{order}', ShowRetinaDropshippingBasket::class)->name('show');
        Route::patch('{order}/vatCheck', UpdateCustomerOrderTaxCategory::class)->name('vatCheck');
    });

    Route::prefix('client')->as('client.')->group(function () {
        Route::get('create', CreateRetinaCustomerClient::class)->name('create');
        Route::get('fetch', FetchRetinaCustomerClientFromShopify::class)->name('fetch');
        Route::get('wc-fetch', GetRetinaCustomerClientFromWooCommerce::class)->name('wc-fetch');
        Route::get('/', IndexRetinaCustomerClients::class)->name('index');
        Route::get('/client-upload-templates', DownloadDropshippingClientTemplate::class)->name('upload_templates');
        Route::get('/{customerClient}/edit', EditRetinaCustomerClient::class)->name('edit');
        Route::get('{customerClient}', ShowRetinaCustomerClient::class)->name('show');
    });

    Route::prefix('my-products')->as('portfolios.')->group(function () {
        Route::get('', IndexRetinaPortfolios::class)->name('index');
        Route::get('download', DownloadPortfoliosCSV::class)->name('download');
        Route::get('{portfolio}', ShowRetinaDropshippingPortfolio::class)->name('show')->whereNumber('portfolio');
    });

    Route::prefix('orders')->as('orders.')->group(function () {
        Route::get('/', IndexRetinaDropshippingOrders::class)->name('index');
        Route::get('/export', ExportRetinaCustomerSalesChannelOrders::class)->name('export');
        Route::get('/{order}', ShowRetinaDropshippingOrder::class)->name('show');
        Route::get('/{order}/review', ShowRetinaDropshippingOrderReview::class)->name('review');
    });

    Route::prefix('api')->as('api.')->group(function () {
        Route::get('/', ShowRetinaApiDropshippingDashboard::class)->name('dashboard');
    });

    Route::get('reconnect', ReconnectRetinaCustomerSalesChannel::class)->name('reconnect');
});

Route::get('order-transaction-templates', DownloadOrderTransactionsTemplate::class)->name('order_upload_templates');

Route::prefix('invoices')->name('invoices.')->group(function () {
    Route::get('', IndexRetinaDropshippingInvoices::class)->name('index');
    Route::get('export', ExportDropshippingInvoicesByDate::class)->name('export');
    Route::get('{invoice}', ShowRetinaDropshippingInvoice::class)->name('show');
    Route::get('{invoice}/pdf', RetinaPdfInvoice::class)->name('pdf');
});

Route::prefix('packing-lists')->name('packing_lists.')->group(function () {
    Route::get('{deliveryNote}/pdf', PdfRetinaDropshippingPackingList::class)->name('pdf');
});

Route::prefix('saved-credit-cards')->name('mit_saved_cards.')->group(function () {
    Route::get('', ShowRetinaMitSavedCardsDashboard::class)->name('dashboard');
    Route::get('create', CreateMitSavedCard::class)->name('create');
});

Route::prefix('checkout')->name('checkout.')->group(function () {
    Route::get('{order}', ShowRetinaDropshippingCheckout::class)->name('show');
});

Route::prefix('back-in-stocks')->as('back_in_stock.')->group(function () {
    Route::get('/', IndexRetinaDropshippingBackInStocks::class)->name('index');
});

Route::prefix('tiktok')->as('tiktok.')->group(function () {
    Route::get('callback', AuthenticateTiktokAccount::class)->name('callback');
});

Route::prefix('allegro')->as('allegro.')->group(function () {
    Route::get('callback', AuthenticateAllegroAccount::class)->name('callback');
});
