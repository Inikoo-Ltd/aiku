<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 10 Jan 2024 12:27:04 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Accounting\Payment\CheckoutCom\ReceiveCheckoutComPaymentWebhook;
use App\Actions\Catalogue\Shop\External\Shopify\CallbackShopifyExternalShopFetchStock;
use App\Actions\Catalogue\Shop\External\Shopify\CallbackShopifyExternalShopFulfillmentNotification;
use App\Actions\Chat\Whatsapp\HandleWhatsappWebhook;
use App\Actions\Chat\Whatsapp\VerifyWhatsappWebhook;
use App\Actions\Comms\Notifications\GetSnsNotification;
use App\Actions\CRM\Customer\GoogleAds\CallbackShopGoogleAds;
use App\Actions\CRM\TrafficSource\ReceiveTrafficSourceCostWebhook;
use App\Actions\Dropshipping\Allegro\User\AuthenticateAllegroAccount;
use App\Actions\Dropshipping\Wix\Webhooks\HandleWixAppInstanceInstalled;
use App\Actions\Dropshipping\Wix\Webhooks\HandleWixOrderApproved;
use App\Actions\Dropshipping\Wix\Webhooks\HandleWixOrderCanceled;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackFetchStock;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackFulfillmentOrderNotification;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackProductChanged;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\CallbackProductDelete;
use App\Actions\Dropshipping\Shopify\Webhook\CustomerDataRedactWebhookShopify;
use App\Actions\Dropshipping\Shopify\Webhook\CustomerDataRequestWebhookShopify;
use App\Actions\Dropshipping\Shopify\Webhook\ShopRedactWebhookShopify;
use App\Actions\Dropshipping\ShopifyUser\WebhookUninstalledShopifyUser;
use App\Actions\Dropshipping\Tiktok\User\AuthenticateTiktokAccount;
use App\Actions\Dropshipping\Tiktok\Webhooks\HandleOrderIncomingTiktok;
use App\Actions\Dropshipping\WooCommerce\CallbackRetinaWooCommerceUser;
use App\Actions\Dropshipping\WooCommerce\Orders\CallbackFetchWooUserOrders;
use App\Actions\Dropshipping\WooCommerce\Webhook\DeleteProductWebhooksWooCommerce;
use App\Actions\Helpers\Ticket\ReceiveSlackInteraction;
use App\Actions\Helpers\Ticket\ReceiveSlackTicketCommand;
use App\Actions\Helpers\Ticket\ReceiveSlackTicketReaction;
use App\Actions\DevOps\CiRun\ReceiveGitHubWorkflowWebhook;
use App\Actions\Web\GoogleTagManager\CallbackGoogleTagManager;
use Laravel\Nightwatch\Http\Middleware\Sample;

Route::name('webhooks.')->group(function () {
    Route::post('sns', GetSnsNotification::class)->name('sns')->middleware(Sample::never());
    Route::post('github', ReceiveGitHubWorkflowWebhook::class)->name('github')->middleware(Sample::rate(0.1));
    Route::post('slack-ticket', ReceiveSlackTicketCommand::class)->name('slack_ticket');
    Route::post('slack-events', ReceiveSlackTicketReaction::class)->name('slack_events');
    Route::post('slack-interactivity', ReceiveSlackInteraction::class)->name('slack_interactivity');
    Route::any('checkout-com-payment', ReceiveCheckoutComPaymentWebhook::class)->name('checkout_com_payment');
    Route::post('traffic-source-costs', ReceiveTrafficSourceCostWebhook::class)->name('traffic_source_costs');
    Route::post('livekit', \App\Actions\Chat\Staff\Call\ReceiveLiveKitWebhook::class)->name('livekit');
    Route::post('server-alerts', \App\Actions\Chat\Staff\Alert\ReceiveServerAlert::class)->middleware('throttle:60,1,server-alerts')->name('server_alerts');

    Route::prefix('whatsapp')->name('whatsapp.')->group(function () {
        Route::get('/', VerifyWhatsappWebhook::class)->name('verify');
        Route::post('/', HandleWhatsappWebhook::class)->name('handle');
    });
});

Route::get('google-ads/callback', CallbackShopGoogleAds::class)->name('google_ads.callback');
Route::get('google-tag-manager/callback', CallbackGoogleTagManager::class)->name('google_tag_manager.callback');

Route::middleware('verify.shopify.webhook')->prefix('shopify/{shopifyUser:id}')->name('webhooks.shopify.')->group(function () {
    Route::any('fulfillment_order_notification', CallbackFulfillmentOrderNotification::class)->name('fulfillment_order_notification');
    Route::get('fetch_stock.json', CallbackFetchStock::class)->name('fetch_stock');
    Route::post('app-uninstalled', WebhookUninstalledShopifyUser::class)->name('app_uninstalled');
    Route::any('products-deleted', CallbackProductDelete::class)->name('products_deleted')->withTrashed()->missing(fn () => response()->noContent(200));
    Route::any('products-updated', CallbackProductChanged::class)->name('products_updated');
});


Route::prefix('shopify-external-shop/{shopifyUser:id}')->name('webhooks.shopify_external_shop.')->group(function () {
    Route::any('fulfillment_order_notification', CallbackShopifyExternalShopFulfillmentNotification::class)->middleware('verify.shopify.webhook')->name('fulfillment_order_notification');
    Route::get('fetch_stock.json', CallbackShopifyExternalShopFetchStock::class)->name('fetch_stock');
});

Route::prefix('woocommerce')->name('webhooks.woo.')->group(function () {
    Route::post('wc-user-callback', CallbackRetinaWooCommerceUser::class)->name('callback');

    Route::prefix('{wooCommerceUser:id}')->group(function () {
        Route::prefix('products')->as('products.')->group(function () {
            Route::post('delete', DeleteProductWebhooksWooCommerce::class)->name('delete');
        });

        Route::prefix('orders')->as('orders.')->group(function () {
            Route::post('catch', CallbackFetchWooUserOrders::class)->name('catch');
        });
    });
});

Route::middleware('verify.shopify.webhook')->group(function () {
    Route::prefix('customers')->as('customers.')->group(function () {
        Route::post('data_request', CustomerDataRequestWebhookShopify::class)->name('data_request');
        Route::post('redact', CustomerDataRedactWebhookShopify::class)->name('redact');
    });

    Route::prefix('shop')->as('shop.')->group(function () {
        Route::post('redact', ShopRedactWebhookShopify::class)->name('redact');
    });
});

Route::prefix('tiktok')->as('webhooks.tiktok.')->group(function () {
    Route::post('orders', HandleOrderIncomingTiktok::class)->name('orders.create');
    Route::get('callback', AuthenticateTiktokAccount::class)->name('callback');
});

Route::prefix('allegro')->as('allegro.')->group(function () {
    Route::get('callback', AuthenticateAllegroAccount::class)->name('callback');
});

Route::prefix('wix')->as('webhooks.wix.')->group(function () {
    Route::post('app-instance-installed', HandleWixAppInstanceInstalled::class)->name('app_instance_installed');

    Route::prefix('orders')->as('orders.')->group(function () {
        Route::post('approved', HandleWixOrderApproved::class)->name('approved');
        Route::post('canceled', HandleWixOrderCanceled::class)->name('canceled');
    });
});
