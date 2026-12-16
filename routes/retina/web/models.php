<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 19 Feb 2024 23:54:37 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Accounting\Payment\PastPay\PayOrderWithPastpay;
use App\Actions\Accounting\TopUpPaymentApiPoint\StoreTopUpPaymentApiPoint;
use App\Actions\Dropshipping\Aiku\CloneMultipleManualPortfolios;
use App\Actions\Dropshipping\Aiku\StoreRetinaManualPlatform;
use App\Actions\Dropshipping\Allegro\Product\MatchRetinaPortfolioToCurrentAllegroProduct;
use App\Actions\Dropshipping\Allegro\Product\StoreRetinaNewProductToCurrentAllegro;
use App\Actions\Dropshipping\Wix\Product\MatchRetinaPortfolioToCurrentWixProduct;
use App\Actions\Dropshipping\Wix\Product\StoreRetinaNewProductToCurrentWix;
use App\Actions\Retina\Wix\GetRetinaOrdersFromWix;
use App\Actions\Dropshipping\Amazon\Orders\GetRetinaOrdersFromAmazon;
use App\Actions\Dropshipping\Amazon\Product\SyncronisePortfoliosToAmazon;
use App\Actions\Dropshipping\Amazon\Product\SyncronisePortfolioToAmazon;
use App\Actions\Dropshipping\CustomerSalesChannel\RetinaDeleteCustomerSalesChannel;
use App\Actions\Dropshipping\Ebay\Orders\FetchEbayUserOrders;
use App\Actions\Dropshipping\Ebay\Product\StoreNewProductToCurrentEbay;
use App\Actions\Dropshipping\Magento\Orders\GetRetinaOrdersFromMagento;
use App\Actions\Dropshipping\Magento\Product\SyncronisePortfoliosToMagento;
use App\Actions\Dropshipping\Magento\Product\SyncronisePortfolioToMagento;
use App\Actions\Dropshipping\Shopify\Product\CheckShopifyPortfolios;
use App\Actions\Dropshipping\Shopify\ResetShopifyChannel;
use App\Actions\Dropshipping\Tiktok\Product\GetProductsFromTiktokApi;
use App\Actions\Dropshipping\Tiktok\Product\MatchRetinaPortfolioToCurrentTiktokProduct;
use App\Actions\Dropshipping\Tiktok\Product\StoreRetinaNewProductToCurrentTiktok;
use App\Actions\Dropshipping\Tiktok\User\AuthCheckCreateTiktokChannel;
use App\Actions\Dropshipping\Tiktok\User\CheckTiktokChannel;
use App\Actions\Dropshipping\Tiktok\User\DeleteTiktokUser;
use App\Actions\Dropshipping\Tiktok\User\UpdateTiktokUser;
use App\Actions\Dropshipping\WooCommerce\CheckTemporaryWooUserApiKeys;
use App\Actions\Dropshipping\WooCommerce\Orders\CallbackFetchWooUserOrders;
use App\Actions\Dropshipping\WooCommerce\Product\CreateNewBulkPortfolioToWooCommerce;
use App\Actions\Dropshipping\WooCommerce\StoreTemporaryWooUser;
use App\Actions\Dropshipping\WooCommerce\TestConnectionWooCommerceUser;
use App\Actions\Helpers\Tag\AttachTagsToModel;
use App\Actions\Helpers\Tag\DetachTagFromModel;
use App\Actions\Retina\Accounting\MitSavedCard\DeleteMitSavedCard;
use App\Actions\Retina\Accounting\MitSavedCard\SetAsDefaultRetinaMitSavedCard;
use App\Actions\Retina\Accounting\Payment\PlaceOrderPayByBank;
use App\Actions\Retina\Accounting\Payment\PlaceOrderPayByCashOnDelivery;
use App\Actions\Retina\Accounting\TopUp\StoreRetinaTopUp;
use App\Actions\Retina\Allegro\CreateRetinaNewAllPortfoliosToAllegro;
use App\Actions\Retina\Allegro\CreateRetinaNewBulkPortfoliosToAllegro;
use App\Actions\Retina\Wix\CreateRetinaNewAllPortfoliosToWix;
use App\Actions\Retina\Wix\CreateRetinaNewBulkPortfoliosToWix;
use App\Actions\Retina\CRM\DeleteRetinaBackInStockReminder;
use App\Actions\Retina\CRM\DeleteRetinaCustomerDeliveryAddress;
use App\Actions\Retina\CRM\Appointment\CancelRetinaAppointment;
use App\Actions\Retina\CRM\Appointment\RescheduleRetinaAppointment;
use App\Actions\Retina\CRM\DeleteRetinaFavourite;
use App\Actions\Retina\CRM\StoreRetinaBackInStockReminder;
use App\Actions\Retina\CRM\StoreRetinaCustomerClient;
use App\Actions\Retina\CRM\StoreRetinaFavourite;
use App\Actions\Retina\CRM\UpdateRetinaCustomerAddress;
use App\Actions\Retina\CRM\UpdateRetinaCustomerComms;
use App\Actions\Retina\CRM\UpdateRetinaCustomerDeliveryAddress;
use App\Actions\Retina\CRM\WhatsappOptIn\DismissRetinaWhatsappOptIn;
use App\Actions\Retina\CRM\WhatsappOptIn\SubscribeRetinaCustomerToWhatsappNewsletter;
use App\Actions\Retina\CRM\UpdateRetinaCustomerSettings;
use App\Actions\Retina\Dropshipping\ApiToken\DeleteCustomerAccessToken;
use App\Actions\Retina\Dropshipping\ApiToken\StoreCustomerToken;
use App\Actions\Retina\Dropshipping\Basket\DeleteRetinaBasket;
use App\Actions\Retina\Dropshipping\Bundle\CalculateRetinaBundleItemPriceDetails;
use App\Actions\Retina\Dropshipping\Bundle\DeleteRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\DuplicateRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\GenerateRetinaProductBundleDescription;
use App\Actions\Retina\Dropshipping\Bundle\GenerateRetinaProductBundleTitle;
use App\Actions\Retina\Dropshipping\Bundle\GenerateRetinaProductImages;
use App\Actions\Retina\Dropshipping\Bundle\StoreOrUpdateRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\StoreRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\UpdateRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\UploadRetinaBundleProductImages;
use App\Actions\Retina\Dropshipping\Client\ImportRetinaClients;
use App\Actions\Retina\Dropshipping\Client\UpdateRetinaCustomerClient;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\ImportBulkCustomerSalesChannelPortfolios;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\FetchRetinaCustomerSalesChannelOrders;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\SyncRetinaCustomerSalesChannelPortfolioManually;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UnSuspendRetinaCustomerSalesChannel;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UpdateRetinaCustomerSalesChannel;
use App\Actions\Retina\Dropshipping\Portfolio\RetranslateRetinaPortfolios;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\DismissRetinaCustomerSalesChannelNotice;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\SetRetinaNewChannelLanguage;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UpdateRetinaEbayCustomerSalesChannel;
use App\Actions\Retina\Dropshipping\Orders\DeleteOrderAddressCollection;
use App\Actions\Retina\Dropshipping\Orders\ImportRetinaOrderTransaction;
use App\Actions\Retina\Dropshipping\Orders\PayRetinaOrderWithBalance;
use App\Actions\Retina\Dropshipping\Orders\PayRetinaOrderWithBalanceAfterSubmitted;
use App\Actions\Retina\Dropshipping\Orders\RemoveRetinaOrderVoucher;
use App\Actions\Retina\Dropshipping\Orders\StoreOrderAddressCollection;
use App\Actions\Retina\Dropshipping\Orders\StoreRetinaOrder;
use App\Actions\Retina\Dropshipping\Orders\StoreRetinaOrderVoucher;
use App\Actions\Retina\Dropshipping\Orders\SubmitRetinaOrder;
use App\Actions\Retina\Dropshipping\Orders\Transaction\DeleteRetinaTransaction;
use App\Actions\Retina\Dropshipping\Orders\Transaction\StoreRetinaEcomBasketTransaction;
use App\Actions\Retina\Dropshipping\Orders\UpdateOrderGrGift;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrder;
use App\Actions\Retina\Ecom\Basket\SelectRetinaOrderShipper;
use App\Actions\Retina\Ecom\Orders\RepeatRetinaEcomOrder;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderExtraPacking;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderGiftMessage;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderGiftMessagePdf;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderPackaging;
use App\Actions\Retina\Dropshipping\Orders\AcceptRetinaOrderPreOrderTerms;
use App\Actions\Retina\Ordering\StoreRetinaCustomerReturn;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderInsurance;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderPacketaPickupPoint;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderPremiumDispatch;
use App\Actions\Retina\Dropshipping\Portfolio\BatchDeleteRetinaPortfolio;
use App\Actions\Retina\Dropshipping\Portfolio\BulkUnlinkRetinaPortfolio;
use App\Actions\Retina\Dropshipping\Portfolio\DeleteRetinaPortfolio;
use App\Actions\Retina\Dropshipping\Portfolio\StoreRetinaPortfoliosFromProductCategory;
use App\Actions\Retina\Dropshipping\Portfolio\StoreRetinaPortfoliosFromProductCategoryToAllChannels;
use App\Actions\Retina\Dropshipping\Portfolio\StoreRetinaPortfolioToAllChannels;
use App\Actions\Retina\Dropshipping\Portfolio\StoreRetinaPortfolioToMultiChannels;
use App\Actions\Retina\Dropshipping\Portfolio\UnlinkAndDeleteBulkRetinaPortfolio;
use App\Actions\Retina\Dropshipping\Portfolio\UnlinkRetinaPortfolio;
use App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel;
use App\Actions\Retina\Dropshipping\Portfolio\UpdateAndUploadRetinaPortfolioToCurrentChannel;
use App\Actions\Retina\Dropshipping\Portfolio\UpdateRetinaPortfolio;
use App\Actions\Retina\Dropshipping\Product\StoreRetinaProductManual;
use App\Actions\Retina\Ebay\CreateRetinaNewAllPortfoliosToEbay;
use App\Actions\Retina\Ebay\CreateRetinaNewBulkPortfoliosToEbay;
use App\Actions\Retina\Dropshipping\Portfolio\MatchRetinaBulkPortfoliosToPlatform;
use App\Actions\Retina\Ebay\MatchRetinaBulkNewProductToCurrentEbay;
use App\Actions\Retina\Ebay\MatchRetinaPortfolioToCurrentEbayProduct;
use App\Actions\Retina\Ebay\PublishAllRetinaEbayDraftPortfolios;
use App\Actions\Retina\Ebay\PublishRetinaEbayPortfolio;
use App\Actions\Retina\Ebay\StoreRetinaNewProductToCurrentEbay;
use App\Actions\Retina\Ecom\Basket\RetinaDeleteBasketTransaction;
use App\Actions\Retina\Ecom\Basket\RetinaEcomUpdateTransaction;
use App\Actions\Retina\Ecom\Review\ReactRetinaReview;
use App\Actions\Retina\Ecom\Review\StoreRetinaReview;
use App\Actions\Retina\Ecom\Review\UpdateRetinaReview;
use App\Actions\Retina\Fulfilment\Dropshipping\Channel\Manual\StoreRetinaFulfilmentManualPlatform;
use App\Actions\Retina\Fulfilment\Dropshipping\Client\StoreRetinaFulfilmentCustomerClient;
use App\Actions\Retina\Fulfilment\Dropshipping\Client\StoreRetinaFulfilmentCustomerClientWithOrder;
use App\Actions\Retina\Fulfilment\Dropshipping\Portfolio\SyncAllRetinaStoredItemsToPortfolios;
use App\Actions\Retina\Fulfilment\Dropshipping\Portfolio\SyncRetinaStoredItemsFromApiProductsShopify;
use App\Actions\Retina\Fulfilment\Dropshipping\Portfolio\SyncRetinaStoredItemsFromApiProductsTiktok;
use App\Actions\Retina\Fulfilment\Dropshipping\Portfolio\SyncRetinaStoredItemsFromApiProductsWooCommerce;
use App\Actions\Retina\Fulfilment\FulfilmentTransaction\DeleteRetinaFulfilmentTransaction;
use App\Actions\Retina\Fulfilment\FulfilmentTransaction\StoreRetinaFulfilmentTransaction;
use App\Actions\Retina\Fulfilment\FulfilmentTransaction\UpdateRetinaFulfilmentTransaction;
use App\Actions\Retina\Fulfilment\Pallet\DeleteRetinaPallet;
use App\Actions\Retina\Fulfilment\Pallet\ImportRetinaPallet;
use App\Actions\Retina\Fulfilment\Pallet\ImportRetinaPalletsInPalletDeliveryWithStoredItems;
use App\Actions\Retina\Fulfilment\Pallet\StoreRetinaMultiplePalletsFromDelivery;
use App\Actions\Retina\Fulfilment\Pallet\StoreRetinaPalletFromDelivery;
use App\Actions\Retina\Fulfilment\Pallet\UpdateRetinaPallet;
use App\Actions\Retina\Fulfilment\PalletDelivery\DeleteRetinaPalletDelivery;
use App\Actions\Retina\Fulfilment\PalletDelivery\Pdf\PdfRetinaPalletDelivery;
use App\Actions\Retina\Fulfilment\PalletDelivery\StoreRetinaPalletDelivery;
use App\Actions\Retina\Fulfilment\PalletDelivery\SubmitRetinaPalletDelivery;
use App\Actions\Retina\Fulfilment\PalletDelivery\UpdateRetinaPalletDelivery;
use App\Actions\Retina\Fulfilment\PalletReturn\AddRetinaAddressToPalletReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\AttachRetinaPalletsToReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\AttachRetinaPalletToReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\CancelRetinaPalletReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\DeleteRetinaPalletReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\DeleteRetinaPalletReturnAddress;
use App\Actions\Retina\Fulfilment\PalletReturn\DetachRetinaPalletFromReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\ImportRetinaPalletReturnItem;
use App\Actions\Retina\Fulfilment\PalletReturn\StoreRetinaPalletReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\StoreRetinaPlatformPalletReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\StoreRetinaStoredItemsToReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\UploadRetinaFulfilmentOrders;
use App\Actions\Retina\Fulfilment\PalletReturn\SubmitRetinaPalletReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\SwitchRetinaPalletReturnDeliveryAddress;
use App\Actions\Retina\Fulfilment\PalletReturn\UpdateRetinaPalletReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\UpdateRetinaPalletReturnDeliveryAddress;
use App\Actions\Retina\Fulfilment\StoredItem\AttachRetinaStoredItemToReturn;
use App\Actions\Retina\Fulfilment\StoredItem\SetRetinaStoredItemQuantityInReturn;
use App\Actions\Retina\Fulfilment\StoredItem\StoreRetinaStoredItem;
use App\Actions\Retina\Fulfilment\StoredItem\SyncRetinaStoredItemToPallet;
use App\Actions\Retina\Fulfilment\StoredItem\UpdateRetinaStoredItem;
use App\Actions\Retina\Fulfilment\StoredItems\ImportRetinaStoredItem;
use App\Actions\Retina\Media\AttachRetinaAttachmentToModel;
use App\Actions\Retina\Media\DetachRetinaAttachmentFromModel;
use App\Actions\Retina\Media\DownloadRetinaAttachment;
use App\Actions\Retina\Ordering\AddRetinaProductToBasket;
use App\Actions\Retina\Ordering\StoreRetinaTransaction;
use App\Actions\Retina\Ordering\UpdateRetinaOrderDeliveryAddress;
use App\Actions\Retina\Ordering\ConfirmRetinaOrderDeliveryAddress;
use App\Actions\Retina\Ordering\UseRetinaOrderPreviousDeliveryAddress;
use App\Actions\Retina\Ordering\UpdateRetinaTransaction;
use App\Actions\Retina\Shopify\CreateRetinaNewAllPortfoliosToShopify;
use App\Actions\Retina\Shopify\CreateRetinaNewBulkPortfoliosToShopify;
use App\Actions\Retina\Shopify\MatchRetinaBulkPortfoliosToCurrentShopifyProduct;
use App\Actions\Retina\Shopify\SetRetinaShopifyPortfoliosPriceManagement;
use App\Actions\Retina\Shopify\MatchRetinaPortfolioToCurrentShopifyProduct;
use App\Actions\Retina\Shopify\StoreRetinaNewProductToCurrentShopify;
use App\Actions\Retina\Shopify\StoreRetinaProductShopify;
use App\Actions\Retina\Shopify\UpdateRetinaAllPortfoliosDimensionsToShopify;
use App\Actions\Retina\SysAdmin\AddRetinaDeliveryAddressToCustomer;
use App\Actions\Retina\SysAdmin\AddRetinaDeliveryAddressToFulfilmentCustomer;
use App\Actions\Retina\SysAdmin\DeleteRetinaWebUser;
use App\Actions\Retina\SysAdmin\StoreRetinaWebUser;
use App\Actions\Retina\SysAdmin\UpdateRetinaCustomer;
use App\Actions\Retina\SysAdmin\UpdateRetinaWebUser;
use App\Actions\Retina\TikTok\CreateRetinaNewAllPortfoliosToTiktok;
use App\Actions\Retina\TikTok\CreateRetinaNewBulkPortfoliosToTiktok;
use App\Actions\Retina\UI\Profile\UpdateRetinaProfile;
use App\Actions\Retina\Woo\CreateRetinaNewAllPortfoliosToWoo;
use App\Actions\Retina\Woo\CreateRetinaNewBulkPortfoliosToWoo;
use App\Actions\Retina\Woo\MatchRetinaBulkNewProductToCurrentWooCommerce;
use App\Actions\Retina\Woo\MatchRetinaPortfolioToCurrentWooProduct;
use App\Actions\Retina\Woo\StoreRetinaNewProductToCurrentWoo;
use App\Actions\Helpers\Ticket\RateTicket;
use App\Actions\Retina\Dropshipping\Ticket\StoreRetinaTicket;
use App\Actions\Retina\Dropshipping\Ticket\StoreRetinaTicketComment;
use Illuminate\Support\Facades\Route;

Route::post('place-order-pay-by-bank', PlaceOrderPayByBank::class)->name('place_order_pay_by_bank');
Route::post('place-order-pay-by-cash-on-delivery', PlaceOrderPayByCashOnDelivery::class)->name('place_order_pay_by_cash_on_delivery');
Route::post('orders/{order}/pay-by-pastpay', PayOrderWithPastpay::class)->name('place_order_pay_by_pastpay');

Route::post('top-up-payment-api-point', StoreTopUpPaymentApiPoint::class)->name('top_up_payment_api_point.store');

Route::patch('/profile', UpdateRetinaProfile::class)->name('profile.update');
Route::patch('/settings', UpdateRetinaCustomerSettings::class)->name('settings.update');

Route::name('fulfilment-transaction.')->prefix('fulfilment_transaction/{fulfilmentTransaction:id}')->whereNumber('fulfilmentTransaction')->group(function () {
    Route::patch('', UpdateRetinaFulfilmentTransaction::class)->name('update');
    Route::delete('', DeleteRetinaFulfilmentTransaction::class)->name('delete');
});

Route::prefix('customer-comms/{customerComms:id}')->name('customer_comms.')->whereNumber('customerComms')->group(function () {
    Route::patch('update', UpdateRetinaCustomerComms::class)->name('update');
});

Route::post('whatsapp-newsletter/subscribe', SubscribeRetinaCustomerToWhatsappNewsletter::class)->name('whatsapp_newsletter.subscribe')->middleware('throttle:10,1');
Route::post('whatsapp-newsletter/dismiss', DismissRetinaWhatsappOptIn::class)->name('whatsapp_newsletter.dismiss')->middleware('throttle:10,1');


Route::name('appointment.')->prefix('appointment/{appointment:id}')->whereNumber('appointment')->group(function () {
    Route::post('cancel', CancelRetinaAppointment::class)->name('cancel');
    Route::post('reschedule', RescheduleRetinaAppointment::class)->name('reschedule');
});

Route::post('favourite/{product:id}', StoreRetinaFavourite::class)->name('favourites.store')->whereNumber('product');
Route::delete('un-favourite/{product:id}', DeleteRetinaFavourite::class)->name('favourites.delete')->whereNumber('product');

Route::post('review/{order:id}/store', StoreRetinaReview::class)->name('review.store');
Route::patch('review/{review:id}/update', UpdateRetinaReview::class)->name('review.update');
Route::post('review/{review:id}/react', ReactRetinaReview::class)->name('review.react');

Route::post('remind-back-in-stock/{product:id}', StoreRetinaBackInStockReminder::class)->name('remind_back_in_stock.store')->withoutScopedBindings()->whereNumber('product');
Route::delete('remind-back-in-stock/{product:id}', DeleteRetinaBackInStockReminder::class)->name('remind_back_in_stock.delete')->withoutScopedBindings()->whereNumber('product');


Route::post('pallet-return', StoreRetinaPalletReturn::class)->name('pallet-return.store');
Route::post('pallet-return/stored-items', [StoreRetinaPalletReturn::class, 'withStoredItems'])->name('pallet-return-stored-items.store');
Route::post('fulfilment-orders/upload', UploadRetinaFulfilmentOrders::class)->name('fulfilment-orders.upload');
Route::get('fulfilment-orders/template', [UploadRetinaFulfilmentOrders::class, 'template'])->name('fulfilment-orders.template');
Route::name('pallet-return.')->prefix('pallet-return/{palletReturn:id}')->whereNumber('palletReturn')->group(function () {
    Route::post('attachment/attach', [AttachRetinaAttachmentToModel::class, 'inPalletReturn'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', [DetachRetinaAttachmentFromModel::class, 'inPalletReturn'])->name('attachment.detach')->withoutScopedBindings()->whereNumber('attachment');

    Route::post('address', AddRetinaAddressToPalletReturn::class)->name('address.store');
    Route::patch('address/switch', SwitchRetinaPalletReturnDeliveryAddress::class)->name('address.switch');
    Route::patch('address/update', UpdateRetinaPalletReturnDeliveryAddress::class)->name('address.update');
    Route::delete('address/delete', DeleteRetinaPalletReturnAddress::class)->name('address.delete');

    Route::post('pallet-return-item-upload', ImportRetinaPalletReturnItem::class)->name('pallet-return-item.upload');
    Route::post('stored-item', StoreRetinaStoredItemsToReturn::class)->name('stored_item.store');

    Route::patch('update', UpdateRetinaPalletReturn::class)->name('update');
    Route::post('submit', SubmitRetinaPalletReturn::class)->name('submit');
    Route::post('cancel', CancelRetinaPalletReturn::class)->name('cancel');
    Route::post('pallet-stored-item/{palletStoredItem:id}/attach', AttachRetinaStoredItemToReturn::class)->name('stored_item.attach')->withoutScopedBindings()->whereNumber('palletStoredItem');
    Route::post('stored-item/{storedItem:id}/quantity', SetRetinaStoredItemQuantityInReturn::class)->name('stored_item.quantity')->withoutScopedBindings()->whereNumber('storedItem');
    Route::post('pallet', AttachRetinaPalletsToReturn::class)->name('pallet.store');
    Route::post('pallet/{pallet:id}/attach', AttachRetinaPalletToReturn::class)->name('pallet.attach')->withoutScopedBindings()->whereNumber('pallet');
    Route::delete('pallet/{pallet:id}/detach', DetachRetinaPalletFromReturn::class)->name('pallet.delete')->withoutScopedBindings()->whereNumber('pallet');
    Route::post('transaction', [StoreRetinaFulfilmentTransaction::class, 'fromRetinaInPalletReturn'])->name('transaction.store');
    Route::patch('/', DeleteRetinaPalletReturn::class)->name('delete');
});

Route::post('pallet-delivery', StoreRetinaPalletDelivery::class)->name('pallet-delivery.store');
Route::name('pallet-delivery.')->prefix('pallet-delivery/{palletDelivery:id}')->whereNumber('palletDelivery')->group(function () {
    Route::post('attachment/attach', [AttachRetinaAttachmentToModel::class, 'inPalletDelivery'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', [DetachRetinaAttachmentFromModel::class, 'inPalletDelivery'])->name('attachment.detach')->withoutScopedBindings()->whereNumber('attachment');

    Route::post('pallet-upload', ImportRetinaPallet::class)->name('pallet.upload');
    Route::post('pallet-upload-with-stored-items', ImportRetinaPalletsInPalletDeliveryWithStoredItems::class)->name('pallet.upload.with-stored-items');
    Route::post('pallet', StoreRetinaPalletFromDelivery::class)->name('pallet.store');
    Route::post('multiple-pallet', StoreRetinaMultiplePalletsFromDelivery::class)->name('multiple-pallets.store');
    Route::patch('update', UpdateRetinaPalletDelivery::class)->name('update');
    Route::post('transaction', [StoreRetinaFulfilmentTransaction::class, 'fromRetinaInPalletDelivery'])->name('transaction.store');
    Route::post('submit', SubmitRetinaPalletDelivery::class)->name('submit');
    Route::get('pdf', PdfRetinaPalletDelivery::class)->name('pdf');
    Route::patch('/', DeleteRetinaPalletDelivery::class)->name('delete');
});

Route::name('pallet.')->prefix('pallet/{pallet:id}')->whereNumber('pallet')->group(function () {
    Route::post('stored-items', SyncRetinaStoredItemToPallet::class)->name('stored-items.update');
    Route::delete('', DeleteRetinaPallet::class)->name('delete');
    Route::patch('', UpdateRetinaPallet::class)->name('update');
});

Route::post('stored-items', StoreRetinaStoredItem::class)->name('stored-items.store');
Route::patch('stored-items/{storedItem:id}', UpdateRetinaStoredItem::class)->name('stored-items.update')->whereNumber('storedItem');
Route::post('stored-items/{storedItem:id}/attachment/attach', [AttachRetinaAttachmentToModel::class, 'inStoredItem'])->name('stored-items.attachment.attach')->whereNumber('storedItem');
Route::delete('stored-items/{storedItem:id}/attachment/{attachment:id}/detach', [DetachRetinaAttachmentFromModel::class, 'inStoredItem'])->name('stored-items.attachment.detach')->withoutScopedBindings()->whereNumber(['storedItem', 'attachment']);
Route::post('stored-items/bulk-edit/import', ImportRetinaStoredItem::class)->name('stored-items.bulk_edit.import');

Route::name('customer.')->prefix('customer/{customer:id}')->whereNumber('customer')->group(function () {
    Route::patch('update', UpdateRetinaCustomer::class)->name('update');

    Route::patch('address/update', UpdateRetinaCustomerAddress::class)->name('address.update');
    Route::post('delivery-address/store', AddRetinaDeliveryAddressToCustomer::class)->name('delivery-address.store');
    Route::patch('delivery-address/update', UpdateRetinaCustomerDeliveryAddress::class)->name('delivery-address.update');
    Route::delete('delivery-address/{address:id}/delete', DeleteRetinaCustomerDeliveryAddress::class)->name('delivery-address.delete')->whereNumber('address');

    Route::post('tags/attach', [AttachTagsToModel::class, 'inRetina'])->name('tags.attach');
    Route::delete('tags/{tag:id}/detach', [DetachTagFromModel::class, 'inRetina'])->name('tags.detach')->whereNumber('tag');
});

Route::name('ticket.')->prefix('ticket')->group(function () {
    Route::post('/', StoreRetinaTicket::class)->name('store');
    Route::post('{ticket:id}/comment', StoreRetinaTicketComment::class)->name('comment.store')->whereNumber('ticket');
    Route::post('{ticket:id}/rate', RateTicket::class)->name('rate')->whereNumber('ticket');
});

Route::name('order.')->prefix('order/{order:id}')->whereNumber('order')->group(function () {
    Route::patch('/', UpdateRetinaOrder::class)->name('update');
    Route::patch('update-gr-gift', UpdateOrderGrGift::class)->name('update_gr_gift');
    Route::patch('update-premium-dispatch', UpdateRetinaOrderPremiumDispatch::class)->name('update_premium_dispatch');
    Route::patch('select-shipper', SelectRetinaOrderShipper::class)->name('select_shipper');
    Route::patch('update-extra-packing', UpdateRetinaOrderExtraPacking::class)->name('update_extra_packing');
    Route::patch('update-gift-message', UpdateRetinaOrderGiftMessage::class)->name('update_gift_message');
    Route::post('update-gift-message-pdf', UpdateRetinaOrderGiftMessagePdf::class)->name('update_gift_message_pdf');
    Route::patch('update-insurance', UpdateRetinaOrderInsurance::class)->name('update_insurance');
    Route::patch('update-packeta-pickup-point', UpdateRetinaOrderPacketaPickupPoint::class)->name('update_packeta_pickup_point');
    Route::patch('accept-pre-order-terms', AcceptRetinaOrderPreOrderTerms::class)->name('accept_pre_order_terms');
    Route::post('customer-return', StoreRetinaCustomerReturn::class)->name('customer_return.store')->middleware('throttle:10,1');
    Route::patch('update-packaging', UpdateRetinaOrderPackaging::class)->name('update_packaging');
    Route::post('store-voucher', StoreRetinaOrderVoucher::class)->name('store_voucher');
    Route::post('remove-voucher', RemoveRetinaOrderVoucher::class)->name('remove_voucher');
    Route::delete('delete-basket', DeleteRetinaBasket::class)->name('delete_basket');
    Route::patch('submit', SubmitRetinaOrder::class)->name('submit');
    Route::post('repeat', RepeatRetinaEcomOrder::class)->name('repeat');
    Route::patch('pay-with-balance', PayRetinaOrderWithBalance::class)->name('pay_with_balance');
    Route::post('pay-with-balance-after-submitted', PayRetinaOrderWithBalanceAfterSubmitted::class)->name('pay_with_balance_after_submitted');

    Route::patch('delivery-address-update', UpdateRetinaOrderDeliveryAddress::class)->name('delivery_address_update');
    Route::patch('delivery-address-confirm', ConfirmRetinaOrderDeliveryAddress::class)->name('delivery_address_confirm');
    Route::patch('delivery-address-use-previous', UseRetinaOrderPreviousDeliveryAddress::class)->name('delivery_address_use_previous');

    Route::post('add-collection', StoreOrderAddressCollection::class)->name('basket.collection.store');
    Route::delete('delete-collection', DeleteOrderAddressCollection::class)->name('basket.collection.delete');

    Route::name('transaction.')->prefix('transaction')->group(function () {
        Route::post('upload', ImportRetinaOrderTransaction::class)->name('upload');
        Route::post('add', AddRetinaProductToBasket::class)->name('add');
        Route::post('', StoreRetinaTransaction::class)->name('store');
    });
});

Route::name('transaction.')->prefix('transaction/{transaction:id}')->whereNumber('transaction')->group(function () {
    Route::delete('', DeleteRetinaTransaction::class)->name('delete')->withoutScopedBindings();
    Route::patch('', UpdateRetinaTransaction::class)->name('update')->withoutScopedBindings();
});

Route::name('fulfilment_customer.')->prefix('fulfilment-customer/{fulfilmentCustomer:id}')->whereNumber('fulfilmentCustomer')->group(function () {
    Route::post('delivery-address/store', AddRetinaDeliveryAddressToFulfilmentCustomer::class)->name('delivery_address.store');
});

Route::name('customer-client.')->prefix('customer-client')->group(function () {
    Route::patch('{customerClient:id}/update', UpdateRetinaCustomerClient::class)->name('update')->withoutScopedBindings()->whereNumber('customerClient');
    Route::post('{customerClient:id}/order', StoreRetinaOrder::class)->name('order.store')->withoutScopedBindings()->whereNumber('customerClient');
    Route::post('{customerClient:id}/dashboard/order', StoreRetinaOrder::class)->name('dashboard-order.store')->withoutScopedBindings()->whereNumber('customerClient');
    Route::post('{customerClient:id}/fulfilment/order', StoreRetinaPlatformPalletReturn::class)->name('fulfilment_order.store')->withoutScopedBindings()->whereNumber('customerClient');
});

Route::post('fulfilment-customer-sales-channel-manual', StoreRetinaFulfilmentManualPlatform::class)->name('fulfilment.customer_sales_channel.manual.store')->withoutScopedBindings();
Route::post('customer-sales-channel-manual', StoreRetinaManualPlatform::class)->name('customer_sales_channel.manual.store')->withoutScopedBindings();
Route::post('new-customer-sales-channel-language', SetRetinaNewChannelLanguage::class)->name('customer_sales_channel.new_language');


Route::name('customer_sales_channel.')->prefix('customer-sales-channel/{customerSalesChannel:id}')->whereNumber('customerSalesChannel')->group(function () {
    Route::post('portfolios-bulk-import', ImportBulkCustomerSalesChannelPortfolios::class)->name('portfolios.bulk_import');

    Route::patch('unsuspend', UnSuspendRetinaCustomerSalesChannel::class)->name('unsuspend');
    Route::patch('sync-portfolios-manually', SyncRetinaCustomerSalesChannelPortfolioManually::class)->name('sync_portfolios_manual');
    Route::post('fetch-orders', FetchRetinaCustomerSalesChannelOrders::class)->name('fetch_orders');
    Route::patch('test-connection', TestConnectionWooCommerceUser::class)->name('test_connection');
    Route::patch('reset-shopify', [ResetShopifyChannel::class, 'inRetina'])->name('shopify_reset');
    Route::post('sync-shopify-portfolio', CheckShopifyPortfolios::class)->name('portfolio_shopify_sync');

    Route::patch('update', UpdateRetinaCustomerSalesChannel::class)->name('update');
    Route::patch('update-ebay', UpdateRetinaEbayCustomerSalesChannel::class)->name('ebay_update');
    Route::patch('dismiss-notice', DismissRetinaCustomerSalesChannelNotice::class)->name('dismiss_notice');
    Route::post('client', StoreRetinaCustomerClient::class)->name('customer-client.store');
    Route::post('fulfilment', StoreRetinaFulfilmentCustomerClient::class)->name('fulfilment.customer-client.store');
    Route::post('fulfilment-client-with-order', StoreRetinaFulfilmentCustomerClientWithOrder::class)->name('fulfilment.customer-client-with-order.store');
    Route::post('sync-all-stored-items', SyncAllRetinaStoredItemsToPortfolios::class)->name('sync_all_stored_items');
    Route::post('woo-sync-all-stored-items', SyncRetinaStoredItemsFromApiProductsWooCommerce::class)->name('woo_sync_all_stored_items');
    Route::post('tiktok-sync-all-stored-items', SyncRetinaStoredItemsFromApiProductsTiktok::class)->name('tiktok_sync_all_stored_items');
    Route::post('shopify-sync-all-stored-items', SyncRetinaStoredItemsFromApiProductsShopify::class)->name('shopify_sync_all_stored_items');
    Route::post('upload', ImportRetinaClients::class)->name('clients.upload');
    Route::post('products', StoreRetinaProductManual::class)->name('customer.product.store')->withoutScopedBindings();
    Route::post('portfolio-clone-manual/{targetCustomerSalesChannel:id}', CloneMultipleManualPortfolios::class)->name('portfolio.clone_manual')->withoutScopedBindings()->whereNumber('targetCustomerSalesChannel');
    Route::post('product-category/{productCategory:id}/store', StoreRetinaPortfoliosFromProductCategory::class)->name('portfolio.store_from_product_category')->withoutScopedBindings()->whereNumber('productCategory');
    Route::delete('delete', RetinaDeleteCustomerSalesChannel::class)->name('delete');
    Route::delete('products/{portfolio:id}', DeleteRetinaPortfolio::class)->name('product.delete')->withoutScopedBindings()->whereNumber('portfolio');
    Route::post('portfolio-batch-delete', BatchDeleteRetinaPortfolio::class)->name('portfolio.batch.delete');
    Route::post('access-token', StoreCustomerToken::class)->name('access_token.create');
});


Route::delete('{token}/access-token', DeleteCustomerAccessToken::class)->name('access_token.delete');


Route::name('dropshipping.')->prefix('dropshipping')->group(function () {
    Route::prefix('bundles')->name('bundles.')->group(function () {
        Route::post('title-generator', GenerateRetinaProductBundleTitle::class)->name('title.generate');
        Route::post('description-generator', GenerateRetinaProductBundleDescription::class)->name('description.generate');
    });

    Route::prefix('{customerSalesChannel:id}/bundles')->name('bundles.')->whereNumber('customerSalesChannel')->group(function () {
        Route::post('/', StoreRetinaBundle::class)->name('store');
        Route::post('store-or-update', StoreOrUpdateRetinaBundle::class)->name('store_or_update');
        Route::patch('{bundle:id}', UpdateRetinaBundle::class)->name('update')->withoutScopedBindings()->whereNumber('bundle');
        Route::delete('{bundle:id}', DeleteRetinaBundle::class)->name('delete')->withoutScopedBindings()->whereNumber('bundle');
        Route::post('{bundle:id}/duplicate', DuplicateRetinaBundle::class)->name('duplicate')->withoutScopedBindings()->whereNumber('bundle');
        Route::post('products/{product:id}/images-generator', GenerateRetinaProductImages::class)->name('products.images.generate')->withoutScopedBindings()->whereNumber('product');
        Route::post('products/{product:id}/images', UploadRetinaBundleProductImages::class)->name('products.images.store')->withoutScopedBindings()->whereNumber('product');
        Route::post('calculate-bundle-product', CalculateRetinaBundleItemPriceDetails::class)->name('products.calculate');
    });

    Route::post('{customerSalesChannel:id}/bulk-unlink', UnlinkAndDeleteBulkRetinaPortfolio::class)->name('bulk.unlink')->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/bulk-unlink-only', BulkUnlinkRetinaPortfolio::class)->name('bulk.unlink_only')->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/bulk-retranslate', RetranslateRetinaPortfolios::class)->name('bulk.retranslate')->whereNumber('customerSalesChannel');

    Route::post('shopify-user/{shopifyUser:id}/products', StoreRetinaProductShopify::class)->name('shopify_user.product.store')->withoutScopedBindings()->whereNumber('shopifyUser');

    Route::post('{customerSalesChannel:id}/shopify-batch-upload', CreateRetinaNewBulkPortfoliosToShopify::class)->name('shopify.batch_upload')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/shopify-batch-match', MatchRetinaBulkPortfoliosToCurrentShopifyProduct::class)->name('shopify.batch_match')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/shopify-price-management', SetRetinaShopifyPortfoliosPriceManagement::class)->name('shopify.price_management')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/shopify-batch-all', CreateRetinaNewAllPortfoliosToShopify::class)->name('shopify.batch_all')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/shopify-dimensions-all', UpdateRetinaAllPortfoliosDimensionsToShopify::class)->name('shopify.batch_all_dimensions_update')->withoutScopedBindings()->whereNumber('customerSalesChannel');

    Route::post('{customerSalesChannel:id}/woo-batch-upload', CreateRetinaNewBulkPortfoliosToWoo::class)->name('woo.batch_upload')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/woo-batch-match', MatchRetinaBulkNewProductToCurrentWooCommerce::class)->name('woo.batch_match')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/woo-batch-all', CreateRetinaNewAllPortfoliosToWoo::class)->name('woo.batch_all')->withoutScopedBindings()->whereNumber('customerSalesChannel');

    Route::post('{customerSalesChannel:id}/ebay-batch-upload', CreateRetinaNewBulkPortfoliosToEbay::class)->name('ebay.batch_upload')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/ebay-batch-match', MatchRetinaBulkNewProductToCurrentEbay::class)->name('ebay.batch_match')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/ebay-batch-all', CreateRetinaNewAllPortfoliosToEbay::class)->name('ebay.batch_all')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/ebay-publish-drafts', PublishAllRetinaEbayDraftPortfolios::class)->name('ebay.publish_drafts')->withoutScopedBindings()->whereNumber('customerSalesChannel');

    Route::post('{wooCommerceUser:id}/woo-batch-upload', CreateNewBulkPortfolioToWooCommerce::class)->name('woo.batch_upload_legacy')->withoutScopedBindings()->whereNumber('wooCommerceUser');
    Route::post('{wooCommerceUser:id}/woo-single-upload/{portfolio:id}', [StoreNewProductToCurrentEbay::class, 'inRetina'])->name('woo.single_upload')->withoutScopedBindings()->whereNumber(['wooCommerceUser', 'portfolio']);

    Route::post('{customerSalesChannel:id}/tiktok-batch-upload', CreateRetinaNewBulkPortfoliosToTiktok::class)->name('tiktok.batch_upload')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/tiktok-batch-all', CreateRetinaNewAllPortfoliosToTiktok::class)->name('tiktok.batch_all')->withoutScopedBindings()->whereNumber('customerSalesChannel');

    Route::post('{customerSalesChannel:id}/batch-match', MatchRetinaBulkPortfoliosToPlatform::class)->name('platform.batch_match')->withoutScopedBindings()->whereNumber('customerSalesChannel');

    Route::post('{customerSalesChannel:id}/allegro-batch-upload', CreateRetinaNewBulkPortfoliosToAllegro::class)->name('allegro.batch_upload')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/allegro-batch-all', CreateRetinaNewAllPortfoliosToAllegro::class)->name('allegro.batch_all')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/wix-batch-upload', CreateRetinaNewBulkPortfoliosToWix::class)->name('wix.batch_upload')->withoutScopedBindings()->whereNumber('customerSalesChannel');
    Route::post('{customerSalesChannel:id}/wix-batch-all', CreateRetinaNewAllPortfoliosToWix::class)->name('wix.batch_all')->withoutScopedBindings()->whereNumber('customerSalesChannel');

    Route::post('{amazonUser:id}/amazon-batch-upload', SyncronisePortfoliosToAmazon::class)->name('amazon.batch_upload')->withoutScopedBindings()->whereNumber('amazonUser');
    Route::post('{amazonUser:id}/amazon-single-upload/{portfolio:id}', SyncronisePortfolioToAmazon::class)->name('amazon.single_upload')->withoutScopedBindings()->whereNumber(['amazonUser', 'portfolio']);

    Route::post('{magentoUser:id}/magento-batch-upload', SyncronisePortfoliosToMagento::class)->name('magento.batch_upload')->withoutScopedBindings()->whereNumber('magentoUser');
    Route::post('{magentoUser:id}/magento-single-upload/{portfolio:id}', SyncronisePortfolioToMagento::class)->name('magento.single_upload')->withoutScopedBindings()->whereNumber(['magentoUser', 'portfolio']);

    Route::get('tiktok/create-new-check', AuthCheckCreateTiktokChannel::class)->name('tiktok.auth_new_check')->withoutScopedBindings();
    Route::get('tiktok/{tiktokUser:id}/check', CheckTiktokChannel::class)->name('tiktok.check')->withoutScopedBindings()->whereNumber('tiktokUser');
    Route::patch('tiktok/{tiktokUser:id}', UpdateTiktokUser::class)->name('tiktok.update')->withoutScopedBindings()->whereNumber('tiktokUser');
    Route::delete('tiktok/{tiktokUser:id}', DeleteTiktokUser::class)->name('tiktok.delete')->withoutScopedBindings()->whereNumber('tiktokUser');
    Route::get('tiktok/{tiktokUser:id}/sync-products', GetProductsFromTiktokApi::class)->name('tiktok.product.sync')->withoutScopedBindings()->whereNumber('tiktokUser');

    Route::post('woocommerce/tmp-user', StoreTemporaryWooUser::class)->name('woocommerce.tmp_user.store')->withoutScopedBindings();
    Route::get('woocommerce/tmp-user-keys', CheckTemporaryWooUserApiKeys::class)->name('woocommerce.tmp_user_keys_check')->withoutScopedBindings();

    Route::get('woocommerce/{wooCommerceUser:id}/catch-orders', [CallbackFetchWooUserOrders::class, 'inRetina'])->name('woocommerce.orders.catch')->withoutScopedBindings()->whereNumber('wooCommerceUser');
    Route::get('ebay/{ebayUser:id}/catch-orders', FetchEbayUserOrders::class)->name('ebay.orders.catch')->withoutScopedBindings()->whereNumber('ebayUser');
    Route::get('amazon/{amazonUser:id}/catch-orders', GetRetinaOrdersFromAmazon::class)->name('amazon.orders.catch')->withoutScopedBindings()->whereNumber('amazonUser');
    Route::get('magento/{magentoUser:id}/catch-orders', GetRetinaOrdersFromMagento::class)->name('magento.orders.catch')->withoutScopedBindings()->whereNumber('magentoUser');
    Route::get('wix/{wixUser:id}/catch-orders', GetRetinaOrdersFromWix::class)->name('wix.orders.catch')->withoutScopedBindings()->whereNumber('wixUser');
});

Route::name('web-users.')->prefix('web-users')->group(function () {
    Route::post('', StoreRetinaWebUser::class)->name('store');
    Route::patch('{webUser:id}/update', UpdateRetinaWebUser::class)->name('update')->whereNumber('webUser');
    Route::delete('{webUser:id}/delete', DeleteRetinaWebUser::class)->name('delete')->whereNumber('webUser');
});

Route::get('attachment/{media:ulid}', DownloadRetinaAttachment::class)->name('attachment.download');


Route::name('transaction.')->prefix('transaction')->group(function () {
    Route::delete('{transaction:id}', RetinaDeleteBasketTransaction::class)->name('delete')->whereNumber('transaction');
    Route::patch('{transaction:id}', RetinaEcomUpdateTransaction::class)->name('update')->whereNumber('transaction');
});

Route::name('top-up.')->prefix('top-up')->group(function () {
    Route::post('{paymentAccount:id}', StoreRetinaTopUp::class)->name('store')->withoutScopedBindings()->whereNumber('paymentAccount');
});

Route::delete('portfolio/{portfolio:id}', DeleteRetinaPortfolio::class)->name('portfolio.delete')->whereNumber('portfolio');
Route::delete('portfolio/{portfolio:id}/unlink', UnlinkRetinaPortfolio::class)->name('portfolio.unlink')->whereNumber('portfolio');
Route::patch('portfolio/{portfolio:id}', UpdateRetinaPortfolio::class)->name('portfolio.update')->whereNumber('portfolio');

Route::post('portfolio/{portfolio:id}/match-to-existing-shopify-product', MatchRetinaPortfolioToCurrentShopifyProduct::class)->name('portfolio.match_to_existing_shopify_product')->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/store-new-shopify-product', StoreRetinaNewProductToCurrentShopify::class)->name('portfolio.store_new_shopify_product')->whereNumber('portfolio');

Route::post('portfolio/{portfolio:id}/match-to-existing-woo-product', MatchRetinaPortfolioToCurrentWooProduct::class)->name('portfolio.match_to_existing_woo_product')->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/store-new-woo-product', StoreRetinaNewProductToCurrentWoo::class)->name('portfolio.store_new_woo_product')->whereNumber('portfolio');

Route::post('portfolio/{portfolio:id}/match-to-existing-ebay-product', MatchRetinaPortfolioToCurrentEbayProduct::class)->name('portfolio.match_to_existing_ebay_product')->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/store-new-ebay-product', StoreRetinaNewProductToCurrentEbay::class)->name('portfolio.store_new_ebay_product')->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/publish-ebay-product', PublishRetinaEbayPortfolio::class)->name('portfolio.publish_ebay_product')->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/update-new-product', UpdateAndUploadRetinaPortfolioToCurrentChannel::class)->name('portfolio.update_new_product.publish')->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/update-new-product/draft', [UpdateAndUploadRetinaPortfolioToCurrentChannel::class, 'asDraft'])->name('portfolio.update_new_product.draft')->whereNumber('portfolio');

Route::post('portfolio/{portfolio:id}/store-new-tiktok-product', StoreRetinaNewProductToCurrentTiktok::class)->name('portfolio.store_new_tiktok_product')->withoutScopedBindings()->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/match-to-existing-tiktok-product', MatchRetinaPortfolioToCurrentTiktokProduct::class)->name('portfolio.match_to_existing_tiktok_product')->whereNumber('portfolio');

Route::post('portfolio/{portfolio:id}/store-new-allegro-product', StoreRetinaNewProductToCurrentAllegro::class)->name('portfolio.store_new_allegro_product')->withoutScopedBindings()->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/match-to-existing-allegro-product', MatchRetinaPortfolioToCurrentAllegroProduct::class)->name('portfolio.match_to_existing_allegro_product')->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/store-new-wix-product', StoreRetinaNewProductToCurrentWix::class)->name('portfolio.store_new_wix_product')->withoutScopedBindings()->whereNumber('portfolio');
Route::post('portfolio/{portfolio:id}/match-to-existing-wix-product', MatchRetinaPortfolioToCurrentWixProduct::class)->name('portfolio.match_to_existing_wix_product')->withoutScopedBindings()->whereNumber('portfolio');

Route::post('portfolios/update-new-product-price/publish', UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel::class)->name('portfolios.update_new_product_price.publish');
Route::post('portfolios/update-new-product-price/draft', [UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel::class, 'asDraft'])->name('portfolios.update_new_product_price.draft');

Route::post('portfolio/product-category/{productCategory:id}/store', StoreRetinaPortfoliosFromProductCategoryToAllChannels::class)->name('portfolio.store_from_product_category')->withoutScopedBindings()->whereNumber('productCategory');
Route::post('portfolio/all-channels/store', StoreRetinaPortfolioToAllChannels::class)->name('portfolio.store_to_all_channels');
Route::post('portfolio/product-category/{productCategory:id}/multi-channels/store', [StoreRetinaPortfolioToMultiChannels::class, 'inProductCategory'])->name('portfolio.store_to_multi_channels')->whereNumber('productCategory');

Route::name('mit_saved_card.')->prefix('mit-saved-card')->group(function () {
    Route::delete('{mitSavedCard:id}/delete', DeleteMitSavedCard::class)->name('delete')->whereNumber('mitSavedCard');
    Route::patch('{mitSavedCard:id}/set-to-default', SetAsDefaultRetinaMitSavedCard::class)->name('set_to_default')->whereNumber('mitSavedCard');
});

Route::name('product.')->prefix('product')->group(function () {
    Route::post('{product:id}/favourite', StoreRetinaFavourite::class)->name('favourite')->whereNumber('product');
    Route::delete('{product:id}/unfavourite', DeleteRetinaFavourite::class)->name('unfavourite')->whereNumber('product');
    Route::post('{product:id}/add-to-basket', StoreRetinaEcomBasketTransaction::class)->name('add-to-basket')->whereNumber('product');
});
