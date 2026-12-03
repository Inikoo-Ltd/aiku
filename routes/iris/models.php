<?php

/*
 * author Arya Permana - Kirin
 * created on 05-06-2025-14h-26m
 * GitHub: https://github.com/KirinZero0
 * copyright 2025
*/


use App\Actions\Iris\Appointment\CancelIrisAppointment;
use App\Actions\Iris\Appointment\RescheduleIrisAppointment;
use App\Actions\Iris\Appointment\StoreIrisAppointment;
use App\Actions\Iris\ProductionCalculator\StoreIrisProductionEnquiry;
use App\Actions\Iris\Reviews\StoreIrisOrderReview;
use App\Actions\Iris\Basket\StoreEcomBasketTransaction;
use App\Actions\Iris\Basket\StoreEcomBasketTransactions;
use App\Actions\Iris\Basket\UpdateEcomBasketTransaction;
use App\Actions\Iris\CRM\DeleteIrisBackInStockReminder;
use App\Actions\Iris\CRM\DeleteIrisPortfolioFavourites;
use App\Actions\Iris\CRM\StoreIrisBackInStockReminder;
use App\Actions\Iris\CRM\StoreIrisFavourites;
use App\Actions\Iris\CRM\UpdateIrisCustomer;
use App\Actions\Iris\Portfolio\DeleteIrisPortfolioFromMultiChannels;
use App\Actions\Iris\Portfolio\StoreIrisPortfolioToAllChannels;
use App\Actions\Iris\Portfolio\StoreIrisPortfolioToMultiChannels;
use App\Actions\Retina\Dropshipping\Bundle\CalculateRetinaBundleItemPriceDetails;
use App\Actions\Retina\Dropshipping\Bundle\DeleteRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\GenerateRetinaProductBundleDescription;
use App\Actions\Retina\Dropshipping\Bundle\GenerateRetinaProductBundleTitle;
use App\Actions\Retina\Dropshipping\Bundle\GenerateRetinaProductImages;
use App\Actions\Retina\Dropshipping\Bundle\StoreOrUpdateRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\StoreRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\UpdateRetinaBundle;
use App\Actions\Retina\Dropshipping\Bundle\UploadRetinaBundleProductImages;
use App\Actions\Retina\Dropshipping\Orders\RemoveRetinaOrderVoucher;
use App\Actions\Retina\Dropshipping\Orders\StoreRetinaOrderVoucher;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderExtraPacking;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrder;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderGiftMessage;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderGiftMessagePdf;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderGrGift;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderInsurance;
use App\Actions\Retina\Dropshipping\Orders\UpdateRetinaOrderPremiumDispatch;
use App\Actions\Retina\Ecom\Review\ReactRetinaReview;
use App\Actions\Comms\Unsubscribe\UnsubscribeFromAurora;
use Illuminate\Support\Facades\Route;

Route::post('unsubscribe-aurora', UnsubscribeFromAurora::class)->name('unsubscribe_aurora')->middleware('throttle:20,1');
Route::post('appointment', StoreIrisAppointment::class)->name('appointment.store')->middleware('throttle:iris-appointment-booking');
Route::post('production-enquiry', StoreIrisProductionEnquiry::class)->name('production_enquiry.store')->middleware('throttle:iris-appointment-booking');
Route::name('appointment.')->prefix('appointment/{appointment:id}/{token}')->whereNumber('appointment')->middleware('throttle:iris-appointment-booking')->group(function () {
    Route::post('cancel', CancelIrisAppointment::class)->name('cancel');
    Route::post('reschedule', RescheduleIrisAppointment::class)->name('reschedule');
});

Route::post('review/{order:id}/{token}', StoreIrisOrderReview::class)->name('order_review.store')->whereNumber('order')->middleware('throttle:20,1');

Route::post('portfolio-all-channels', StoreIrisPortfolioToAllChannels::class)->name('all_channels.portfolio.store');
Route::post('portfolio-multi-channels', StoreIrisPortfolioToMultiChannels::class)->name('multi_channels.portfolio.store');
Route::post('product-category/{productCategory:id}/portfolio-multi-channels', [StoreIrisPortfolioToMultiChannels::class, 'inProductCategory'])->name('multi_channels.product_category.portfolio.store')->whereNumber('productCategory');

Route::post('delete-portfolio-multi-channels', DeleteIrisPortfolioFromMultiChannels::class)->name('multi_channels.portfolio.delete');

Route::post('favourite/{product:id}', StoreIrisFavourites::class)->name('favourites.store')->whereNumber('product');
Route::delete('un-favourite/{product:id}', DeleteIrisPortfolioFavourites::class)->name('favourites.delete')->whereNumber('product');

Route::patch('customer/update', UpdateIrisCustomer::class)->name('customer.update');

Route::post('{product:id}/store-transaction', StoreEcomBasketTransaction::class)->name('transaction.store')->withoutScopedBindings()->whereNumber('product');
Route::post('store-transactions', StoreEcomBasketTransactions::class)->name('transactions.store');
Route::post('{transaction:id}/update-transaction', UpdateEcomBasketTransaction::class)->name('transaction.update')->withoutScopedBindings()->withTrashed()->whereNumber('transaction');

Route::post('remind-back-in-stock/{product:id}', StoreIrisBackInStockReminder::class)->name('remind_back_in_stock.store')->withoutScopedBindings()->whereNumber('product');
Route::delete('remind-back-in-stock/{product:id}', DeleteIrisBackInStockReminder::class)->name('remind_back_in_stock.delete')->withoutScopedBindings()->whereNumber('product');

Route::post('review/{review:id}/react', ReactRetinaReview::class)->name('review.react')->whereNumber('review');

Route::name('order.')->prefix('order/{order:id}')->whereNumber('order')->group(function () {
    Route::patch('update', UpdateRetinaOrder::class)->name('update');
    Route::patch('update-gr-gift', UpdateRetinaOrderGrGift::class)->name('update_gr_gift');
    Route::patch('update-premium-dispatch', UpdateRetinaOrderPremiumDispatch::class)->name('update_premium_dispatch');
    Route::patch('update-extra-packing', UpdateRetinaOrderExtraPacking::class)->name('update_extra_packing');
    Route::patch('update-gift-message', UpdateRetinaOrderGiftMessage::class)->name('update_gift_message');
    Route::patch('update-gift-message-text', UpdateRetinaOrder::class)->name('update_gift_message_text');
    Route::post('update-gift-message-pdf', UpdateRetinaOrderGiftMessagePdf::class)->name('update_gift_message_pdf');
    Route::patch('update-insurance', UpdateRetinaOrderInsurance::class)->name('update_insurance');
    Route::post('store-voucher', StoreRetinaOrderVoucher::class)->name('store_voucher');
    Route::post('remove-voucher', RemoveRetinaOrderVoucher::class)->name('remove_voucher');
});

Route::name('dropshipping.')->prefix('dropshipping')->group(function () {
    Route::prefix('bundles')->name('bundles.')->group(function () {
        Route::post('title-generator', GenerateRetinaProductBundleTitle::class)->name('title.generate');
        Route::post('description-generator', GenerateRetinaProductBundleDescription::class)->name('description.generate');
    });

    Route::prefix('{customerSalesChannel:id}/bundles')->name('bundles.')->whereNumber('customerSalesChannel')->group(function () {
        Route::post('/', StoreRetinaBundle::class)->name('store');
        Route::post('store-or-update', StoreOrUpdateRetinaBundle::class)->name('store_or_update');
        Route::patch('{bundle:id}', UpdateRetinaBundle::class)->name('update')->withoutScopedBindings()->whereNumber('bundle');
        Route::post('products/{product:id}/images-generator', GenerateRetinaProductImages::class)->name('products.images.generate')->withoutScopedBindings()->whereNumber('product');
        Route::post('products/{product:id}/images', UploadRetinaBundleProductImages::class)->name('products.images.store')->withoutScopedBindings()->whereNumber('product');
        Route::post('calculate-bundle-product', CalculateRetinaBundleItemPriceDetails::class)->name('products.calculate');

        Route::delete('{bundle:id}', DeleteRetinaBundle::class)->name('delete')->withoutScopedBindings()->whereNumber('bundle');
    });
});
